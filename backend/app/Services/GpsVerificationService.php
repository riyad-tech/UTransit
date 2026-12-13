<?php

namespace App\Services;

use App\Models\GpsReport;
use App\Models\GpsVerificationResult;
use App\Models\Route;

class GpsVerificationService
{
    public function __construct(private readonly GeoService $geo) {}

    public function verify(GpsReport $report, ?Route $route): GpsVerificationResult
    {
        $cfg = config('utransit.gps');
        $reasons = [];
        $isSuspicious = false;

        // 1. Timestamp / clock skew validation
        $skewSeconds = abs(now()->diffInSeconds($report->reported_at, false));
        if ($skewSeconds > $cfg['max_clock_skew_seconds']) {
            $reasons[] = 'timestamp_skew_exceeded';
            $isSuspicious = true;
        }

        // 2. GPS accuracy validation & score (0-100)
        $accuracy = (float) $report->accuracy_meters;
        if ($accuracy > $cfg['max_accuracy_meters']) {
            $reasons[] = 'poor_gps_accuracy';
            $accuracyScore = 0.0;
        } elseif ($accuracy <= $cfg['ideal_accuracy_meters']) {
            $accuracyScore = 100.0;
        } else {
            $ratio = ($accuracy - $cfg['ideal_accuracy_meters']) / max(1.0, $cfg['max_accuracy_meters'] - $cfg['ideal_accuracy_meters']);
            $accuracyScore = round(max(10.0, 100.0 * (1.0 - $ratio)), 2);
        }

        // 3. Route matching via PostGIS / polyline projection
        $snapped = $this->geo->snapToRoute((float) $report->latitude, (float) $report->longitude, $route);
        $distToRoute = $snapped['distance_meters'];

        if ($route) {
            if ($distToRoute <= 50.0) {
                $routeMatchScore = 100.0;
            } elseif ($distToRoute <= $cfg['route_corridor_meters']) {
                $routeMatchScore = round(100.0 - (($distToRoute - 50.0) / max(1.0, $cfg['route_corridor_meters'] - 50.0)) * 45.0, 2);
            } elseif ($distToRoute <= $cfg['route_deviation_meters']) {
                $routeMatchScore = round(max(15.0, 55.0 - (($distToRoute - $cfg['route_corridor_meters']) / max(1.0, $cfg['route_deviation_meters'] - $cfg['route_corridor_meters'])) * 40.0), 2);
                $reasons[] = 'off_route_corridor';
            } else {
                $routeMatchScore = 0.0;
                $reasons[] = 'far_from_route';
                $isSuspicious = true;
            }
        } else {
            $routeMatchScore = 70.0;
        }

        // 4. Speed & teleportation check against previous report from same device
        $previous = GpsReport::where('device_hash', $report->device_hash)
            ->where('bus_id', $report->bus_id)
            ->where('id', '<', $report->id)
            ->latest('reported_at')
            ->first();

        $computedSpeedKmh = $report->speed_kmh;
        $speedScore = 100.0;

        if ($previous) {
            $elapsedSec = max(1, abs($report->reported_at->diffInSeconds($previous->reported_at, false)));
            $movedMeters = $this->geo->haversineMeters(
                (float) $previous->latitude,
                (float) $previous->longitude,
                (float) $report->latitude,
                (float) $report->longitude
            );
            $derivedSpeed = ($movedMeters / $elapsedSec) * 3.6;
            $computedSpeedKmh = round($derivedSpeed, 2);

            if ($derivedSpeed > $cfg['max_speed_kmh']) {
                $reasons[] = 'implausible_speed_or_teleport';
                $isSuspicious = true;
                $speedScore = 0.0;
            } elseif ($derivedSpeed > 80.0) {
                $speedScore = 60.0;
            }
        } elseif ($report->speed_kmh !== null && $report->speed_kmh > $cfg['max_speed_kmh']) {
            $reasons[] = 'reported_speed_exceeds_limit';
            $isSuspicious = true;
            $speedScore = 0.0;
        }

        // 5. Heading validation against route segment direction (allow either outbound or return along polyline)
        $headingScore = 85.0;
        if ($report->heading_deg !== null && $snapped['segment_heading_deg'] !== null && ($computedSpeedKmh ?? 0) > 8.0) {
            $diffForward = $this->geo->angularDifference((float) $report->heading_deg, $snapped['segment_heading_deg']);
            $diffReverse = $this->geo->angularDifference((float) $report->heading_deg, fmod($snapped['segment_heading_deg'] + 180.0, 360.0));
            $minDiff = min($diffForward, $diffReverse);

            if ($minDiff <= 35.0) {
                $headingScore = 100.0;
            } elseif ($minDiff <= 70.0) {
                $headingScore = 70.0;
            } else {
                $headingScore = 30.0;
                $reasons[] = 'heading_mismatch';
            }
        }

        // Weighted overall report score
        $overall = round(
            ($accuracyScore * 0.30)
            + ($routeMatchScore * 0.35)
            + ($speedScore * 0.25)
            + ($headingScore * 0.10),
            2
        );

        $isValid = ! $isSuspicious
            && ! in_array('poor_gps_accuracy', $reasons, true)
            && ! in_array('far_from_route', $reasons, true)
            && $overall >= 40.0;

        $result = GpsVerificationResult::create([
            'gps_report_id' => $report->id,
            'bus_id' => $report->bus_id,
            'is_valid' => $isValid,
            'is_outlier' => false,
            'is_suspicious' => $isSuspicious,
            'distance_to_route_meters' => $distToRoute,
            'snapped_latitude' => $snapped['snapped_lat'],
            'snapped_longitude' => $snapped['snapped_lng'],
            'computed_speed_kmh' => $computedSpeedKmh,
            'accuracy_score' => $accuracyScore,
            'route_match_score' => $routeMatchScore,
            'speed_score' => $speedScore,
            'heading_score' => $headingScore,
            'overall_report_score' => $overall,
            'rejection_reasons' => empty($reasons) ? null : $reasons,
            'verified_at' => now(),
        ]);

        $report->forceFill(['is_processed' => true])->save();

        return $result;
    }
}
