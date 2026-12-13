<?php

namespace App\Services;

use App\Models\Route;
use App\Models\RouteStop;
use App\Models\Trip;

class EtaService
{
    public function __construct(private readonly GeoService $geo) {}

    /**
     * Calculates honest, transparent ETA metrics using route distance, verified speed,
     * stop dwell times, and schedule/delay patterns. Never invents live traffic data.
     *
     * @return array{
     *   next_stop_id: int|null,
     *   next_stop_name: string|null,
     *   next_stop_eta_minutes: int|null,
     *   destination_eta_minutes: int|null,
     *   delay_minutes: int,
     *   eta_confidence: float,
     *   eta_basis: string,
     *   stop_etas: array<int, array<string, mixed>>
     * }
     */
    public function estimate(
        ?Route $route,
        ?float $lat,
        ?float $lng,
        ?float $speedKmh,
        string $trackingStatus,
        ?Trip $trip = null,
    ): array {
        $direction = $trip?->direction ?? 'outbound';
        $delayMinutes = $trip?->delay_minutes ?? 0;

        if (! $route) {
            return [
                'next_stop_id' => null,
                'next_stop_name' => null,
                'next_stop_eta_minutes' => null,
                'destination_eta_minutes' => null,
                'delay_minutes' => $delayMinutes,
                'eta_confidence' => 0.0,
                'eta_basis' => 'insufficient_data',
                'stop_etas' => [],
            ];
        }

        $routeStops = RouteStop::with('stop')
            ->where('route_id', $route->id)
            ->where('direction', $direction)
            ->orderBy('stop_order')
            ->get();

        if ($routeStops->isEmpty()) {
            return [
                'next_stop_id' => null,
                'next_stop_name' => null,
                'next_stop_eta_minutes' => null,
                'destination_eta_minutes' => null,
                'delay_minutes' => $delayMinutes,
                'eta_confidence' => 25.0,
                'eta_basis' => 'schedule_only',
                'stop_etas' => [],
            ];
        }

        $cfg = config('utransit.eta');
        $effectiveSpeed = ($speedKmh !== null && $speedKmh >= $cfg['min_speed_kmh'])
            ? min(70.0, $speedKmh)
            : $cfg['default_speed_kmh'];

        // Find current progress along route
        $progressKm = 0.0;
        if ($lat !== null && $lng !== null) {
            $snap = $this->geo->snapToRoute($lat, $lng, $route);
            $progressKm = $snap['progress_km'];
        }

        // Determine upcoming stops ahead of current progress
        $upcoming = $routeStops->filter(fn (RouteStop $rs) => $rs->distance_from_start_km >= max(0.0, $progressKm - 0.15))->values();
        if ($upcoming->isEmpty()) {
            $upcoming = collect([$routeStops->last()]);
        }

        $stopEtas = [];
        $cumulativeDwellMin = 0.0;

        foreach ($upcoming as $idx => $rs) {
            $remainingKm = max(0.0, (float) $rs->distance_from_start_km - $progressKm);
            if ($remainingKm === 0.0 && $lat !== null && $lng !== null && $rs->stop) {
                $remainingKm = $this->geo->haversineMeters($lat, $lng, (float) $rs->stop->latitude, (float) $rs->stop->longitude) / 1000.0;
            }

            $travelMin = ($remainingKm / $effectiveSpeed) * 60.0;
            $etaMin = max(1, (int) round($travelMin + $cumulativeDwellMin));
            $cumulativeDwellMin += ($rs->average_dwell_seconds ?: $cfg['default_dwell_seconds']) / 60.0;

            $stopEtas[] = [
                'stop_id' => $rs->stop_id,
                'stop_name' => $rs->stop?->name,
                'stop_order' => $rs->stop_order,
                'remaining_km' => round($remainingKm, 2),
                'eta_minutes' => $etaMin,
                'estimated_arrival_at' => now()->addMinutes($etaMin)->toIso8601String(),
            ];
        }

        $first = $stopEtas[0] ?? null;
        $last = $stopEtas[count($stopEtas) - 1] ?? null;

        // Honest basis & confidence (never claim external live traffic when unavailable)
        if ($trackingStatus === 'live' && $speedKmh !== null && $speedKmh >= $cfg['min_speed_kmh']) {
            $basis = 'live_gps_and_route';
            $confidence = 82.0;
        } elseif ($trackingStatus === 'live') {
            $basis = 'live_gps_and_schedule_speed';
            $confidence = 70.0;
        } elseif ($trackingStatus === 'estimated') {
            $basis = 'last_known_and_schedule';
            $confidence = 48.0;
        } else {
            $basis = 'schedule_only';
            $confidence = 30.0;
        }

        return [
            'next_stop_id' => $first['stop_id'] ?? null,
            'next_stop_name' => $first['stop_name'] ?? null,
            'next_stop_eta_minutes' => $first['eta_minutes'] ?? null,
            'destination_eta_minutes' => $last['eta_minutes'] ?? null,
            'delay_minutes' => $delayMinutes,
            'eta_confidence' => $confidence,
            'eta_basis' => $basis,
            'stop_etas' => $stopEtas,
        ];
    }
}
