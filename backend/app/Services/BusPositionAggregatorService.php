<?php

namespace App\Services;

use App\Events\BusPositionUpdated;
use App\Models\Bus;
use App\Models\GpsReport;
use App\Models\GpsVerificationResult;
use App\Models\LiveBusPosition;
use App\Models\Route;
use App\Models\Trip;
use Illuminate\Support\Collection;

class BusPositionAggregatorService
{
    public function __construct(
        private readonly GeoService $geo,
        private readonly EtaService $eta,
    ) {}

    public function recalculateForBus(Bus $bus): LiveBusPosition
    {
        $cfg = config('utransit.gps');
        $windowCutoff = now()->subSeconds($cfg['aggregation_window_seconds']);

        $activeTrip = $bus->activeTrip()->first();
        $route = $activeTrip?->route ?? $bus->routes()->with('stops')->first();

        // Fetch recent valid verified reports within the aggregation window
        $recentReports = GpsReport::query()
            ->with('verification')
            ->where('bus_id', $bus->id)
            ->where('reported_at', '>=', $windowCutoff)
            ->whereHas('verification', fn ($q) => $q->where('is_valid', true)->where('is_suspicious', false))
            ->orderByDesc('reported_at')
            ->get();

        // Deduplicate by independent device_hash AND user_id so one device cannot fake multi-contributor consensus
        $independent = $this->deduplicateContributors($recentReports);

        if ($independent->isEmpty()) {
            return $this->handleNoFreshReports($bus, $route, $activeTrip);
        }

        // Outlier detection when >= 3 independent contributors exist
        $filtered = $this->filterOutliers($independent, (float) $cfg['outlier_distance_meters']);
        if ($filtered->isEmpty()) {
            $filtered = $independent;
        }

        // Weighted aggregation of snapped coordinates
        $weightSum = 0.0;
        $weightedLat = 0.0;
        $weightedLng = 0.0;
        $rawLatSum = 0.0;
        $rawLngSum = 0.0;
        $speedValues = [];
        $headingSin = 0.0;
        $headingCos = 0.0;
        $hasHeading = false;
        $accScores = [];
        $routeScores = [];
        $speedScores = [];

        foreach ($filtered as $report) {
            /** @var GpsVerificationResult $v */
            $v = $report->verification;
            $ageSec = max(0, abs(now()->diffInSeconds($report->reported_at, false)));
            $freshnessWeight = max(0.25, 1.0 - ($ageSec / max(1, $cfg['aggregation_window_seconds'])));
            $weight = max(0.1, ($v->overall_report_score / 100.0) * $freshnessWeight);

            $sLat = $v->snapped_latitude ?? $report->latitude;
            $sLng = $v->snapped_longitude ?? $report->longitude;

            $weightedLat += $sLat * $weight;
            $weightedLng += $sLng * $weight;
            $rawLatSum += $report->latitude * $weight;
            $rawLngSum += $report->longitude * $weight;
            $weightSum += $weight;

            $accScores[] = $v->accuracy_score;
            $routeScores[] = $v->route_match_score;
            $speedScores[] = $v->speed_score;

            if ($v->computed_speed_kmh !== null) {
                $speedValues[] = $v->computed_speed_kmh;
            } elseif ($report->speed_kmh !== null) {
                $speedValues[] = $report->speed_kmh;
            }

            if ($report->heading_deg !== null) {
                $rad = deg2rad((float) $report->heading_deg);
                $headingSin += sin($rad) * $weight;
                $headingCos += cos($rad) * $weight;
                $hasHeading = true;
            }
        }

        $aggLat = $weightedLat / max(1e-6, $weightSum);
        $aggLng = $weightedLng / max(1e-6, $weightSum);
        $rawLat = $rawLatSum / max(1e-6, $weightSum);
        $rawLng = $rawLngSum / max(1e-6, $weightSum);

        // Re-snap aggregated position to route polyline for route-constrained accuracy
        $finalSnap = $this->geo->snapToRoute($aggLat, $aggLng, $route);
        $finalLat = $finalSnap['snapped_lat'];
        $finalLng = $finalSnap['snapped_lng'];

        $avgSpeed = count($speedValues) > 0 ? round(array_sum($speedValues) / count($speedValues), 1) : null;
        $avgHeading = $hasHeading ? round(fmod(rad2deg(atan2($headingSin, $headingCos)) + 360.0, 360.0), 1) : $finalSnap['segment_heading_deg'];

        // Inter-contributor spatial agreement score (0-100)
        $contributorCount = $filtered->count();
        $agreementScore = $this->computeAgreementScore($filtered, $finalLat, $finalLng);

        $latestReportAt = $filtered->max('reported_at');
        $ageSeconds = abs(now()->diffInSeconds($latestReportAt, false));
        $freshnessScore = round(max(0.0, 100.0 * (1.0 - ($ageSeconds / max(1, $cfg['live_freshness_seconds'])))), 2);

        $avgAccuracyScore = round(array_sum($accScores) / max(1, count($accScores)), 2);
        $avgRouteScore = round(array_sum($routeScores) / max(1, count($routeScores)), 2);
        $avgMovementScore = round(array_sum($speedScores) / max(1, count($speedScores)), 2);

        // Contributor count sub-score: 1 -> 55, 2 -> 80, 3 -> 92, 4+ -> 100
        $contributorScore = match (true) {
            $contributorCount >= 4 => 100.0,
            $contributorCount === 3 => 92.0,
            $contributorCount === 2 => 80.0,
            default => 55.0,
        };

        $confidence = round(
            ($avgAccuracyScore * 0.22)
            + ($contributorScore * 0.23)
            + ($agreementScore * 0.15)
            + ($freshnessScore * 0.18)
            + ($avgRouteScore * 0.14)
            + ($avgMovementScore * 0.08),
            2
        );

        // Cap single-contributor confidence so multi-contributor verification always ranks higher
        if ($contributorCount === 1) {
            $confidence = min($confidence, (float) $cfg['single_contributor_max_confidence']);
        }

        // If multiple contributors strongly conflict spatially (agreementScore <= 30), downgrade below LIVE threshold
        $hasSpatialConflict = $contributorCount >= 2 && $agreementScore <= 30.0;
        if ($hasSpatialConflict) {
            $confidence = min($confidence, max(25.0, (float) $cfg['live_min_confidence'] - 5.0));
        }

        $trackingStatus = ($ageSeconds <= $cfg['live_freshness_seconds'] && $confidence >= $cfg['live_min_confidence'])
            ? 'live'
            : 'estimated';

        $routeDeviation = $route !== null && $finalSnap['distance_meters'] > $cfg['route_deviation_meters'];
        $isStopped = $avgSpeed !== null && $avgSpeed <= $cfg['stopped_speed_kmh'];

        $etaResult = $this->eta->estimate($route, $finalLat, $finalLng, $avgSpeed, $trackingStatus, $activeTrip);

        $locationLabel = $etaResult['next_stop_name']
            ? ($isStopped ? 'Stopped near '.$etaResult['next_stop_name'] : 'Heading toward '.$etaResult['next_stop_name'])
            : ($route ? 'On '.$route->name : 'Active on campus network');

        $position = LiveBusPosition::updateOrCreate(
            ['bus_id' => $bus->id],
            [
                'route_id' => $route?->id,
                'trip_id' => $activeTrip?->id,
                'tracking_status' => $trackingStatus,
                'latitude' => $finalLat,
                'longitude' => $finalLng,
                'raw_latitude' => round($rawLat, 7),
                'raw_longitude' => round($rawLng, 7),
                'speed_kmh' => $avgSpeed,
                'heading_deg' => $avgHeading,
                'confidence_score' => $confidence,
                'confidence_breakdown' => [
                    'accuracy_score' => $avgAccuracyScore,
                    'contributor_score' => $contributorScore,
                    'agreement_score' => $agreementScore,
                    'freshness_score' => $freshnessScore,
                    'route_consistency_score' => $avgRouteScore,
                    'movement_consistency_score' => $avgMovementScore,
                    'independent_contributors' => $contributorCount,
                ],
                'active_contributors_count' => $contributorCount,
                'next_stop_id' => $etaResult['next_stop_id'],
                'next_stop_eta_minutes' => $etaResult['next_stop_eta_minutes'],
                'destination_eta_minutes' => $etaResult['destination_eta_minutes'],
                'delay_minutes' => $etaResult['delay_minutes'],
                'eta_confidence' => $etaResult['eta_confidence'],
                'eta_basis' => $etaResult['eta_basis'],
                'is_stopped' => $isStopped,
                'route_deviation_detected' => $routeDeviation,
                'current_location_label' => $locationLabel,
                'last_gps_at' => $latestReportAt,
                'calculated_at' => now(),
            ]
        );

        try {
            event(new BusPositionUpdated($position));
        } catch (\Throwable) {
            // Never fail GPS ingestion if broadcast driver is temporarily unavailable
        }

        return $position;
    }

    /**
     * Keeps only the latest valid report per unique device_hash and user_id.
     *
     * @param  Collection<int, GpsReport>  $reports
     * @return Collection<int, GpsReport>
     */
    private function deduplicateContributors(Collection $reports): Collection
    {
        $seenDevices = [];
        $seenUsers = [];
        $unique = collect();

        foreach ($reports as $report) {
            if (isset($seenDevices[$report->device_hash]) || isset($seenUsers[$report->user_id])) {
                continue;
            }
            $seenDevices[$report->device_hash] = true;
            $seenUsers[$report->user_id] = true;
            $unique->push($report);
        }

        return $unique;
    }

    /**
     * When >= 3 independent contributors exist, flags and removes reports far from the spatial median.
     *
     * @param  Collection<int, GpsReport>  $reports
     * @return Collection<int, GpsReport>
     */
    private function filterOutliers(Collection $reports, float $outlierThresholdMeters): Collection
    {
        if ($reports->count() < 3) {
            return $reports;
        }

        $lats = $reports->pluck('latitude')->sort()->values();
        $lngs = $reports->pluck('longitude')->sort()->values();
        $mid = intdiv($reports->count(), 2);
        $medianLat = (float) $lats[$mid];
        $medianLng = (float) $lngs[$mid];

        return $reports->filter(function (GpsReport $report) use ($medianLat, $medianLng, $outlierThresholdMeters): bool {
            $dist = $this->geo->haversineMeters($medianLat, $medianLng, (float) $report->latitude, (float) $report->longitude);
            if ($dist > $outlierThresholdMeters) {
                if ($report->verification) {
                    $reasons = $report->verification->rejection_reasons ?? [];
                    $reasons[] = 'spatial_outlier';
                    $report->verification->update([
                        'is_outlier' => true,
                        'rejection_reasons' => array_values(array_unique($reasons)),
                    ]);
                }

                return false;
            }

            return true;
        })->values();
    }

    private function computeAgreementScore(Collection $reports, float $centerLat, float $centerLng): float
    {
        if ($reports->count() <= 1) {
            return 65.0; // Single contributor has no peer cross-check
        }

        $distances = $reports->map(fn (GpsReport $r) => $this->geo->haversineMeters($centerLat, $centerLng, (float) $r->latitude, (float) $r->longitude));
        $avgSpread = (float) $distances->avg();

        if ($avgSpread <= 30.0) {
            return 100.0;
        }
        if ($avgSpread >= 300.0) {
            return 25.0;
        }

        return round(100.0 - (($avgSpread - 30.0) / 270.0) * 75.0, 2);
    }

    private function handleNoFreshReports(Bus $bus, ?Route $route, ?Trip $activeTrip): LiveBusPosition
    {
        $cfg = config('utransit.gps');
        $existing = LiveBusPosition::firstOrNew(['bus_id' => $bus->id]);

        if ($existing->exists && $existing->last_gps_at && abs(now()->diffInSeconds($existing->last_gps_at, false)) <= $cfg['estimated_window_seconds']) {
            $existing->fill([
                'tracking_status' => 'estimated',
                'active_contributors_count' => 0,
                'confidence_score' => min(45.0, max(20.0, (float) $existing->confidence_score * 0.5)),
                'eta_basis' => 'last_known_and_schedule',
                'calculated_at' => now(),
            ])->save();

            return $existing;
        }

        $existing->fill([
            'route_id' => $route?->id ?? $existing->route_id,
            'trip_id' => $activeTrip?->id ?? $existing->trip_id,
            'tracking_status' => 'offline',
            'active_contributors_count' => 0,
            'confidence_score' => 0.0,
            'speed_kmh' => null,
            'current_location_label' => 'Insufficient or outdated GPS data',
            'calculated_at' => now(),
        ])->save();

        return $existing;
    }
}
