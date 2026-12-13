<?php

namespace App\Services;

use App\Models\Route;
use Illuminate\Support\Facades\DB;

class GeoService
{
    public const EARTH_RADIUS_M = 6371000.0;

    public function haversineMeters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * self::EARTH_RADIUS_M * atan2(sqrt($a), sqrt(max(0.0, 1.0 - $a)));
    }

    public function bearingDegrees(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $phi1 = deg2rad($lat1);
        $phi2 = deg2rad($lat2);
        $dLambda = deg2rad($lng2 - $lng1);

        $y = sin($dLambda) * cos($phi2);
        $x = cos($phi1) * sin($phi2) - sin($phi1) * cos($phi2) * cos($dLambda);

        return fmod(rad2deg(atan2($y, $x)) + 360.0, 360.0);
    }

    public function angularDifference(float $deg1, float $deg2): float
    {
        $diff = abs(fmod($deg1 - $deg2 + 540.0, 360.0) - 180.0);

        return $diff;
    }

    /**
     * Snaps a coordinate onto a route polyline.
     * Uses PostGIS ST_ClosestPoint/ST_Distance when available on PostgreSQL,
     * with an exact segment-projection fallback on GeoJSON coordinates.
     *
     * @return array{snapped_lat: float, snapped_lng: float, distance_meters: float, segment_heading_deg: float|null, progress_km: float}
     */
    public function snapToRoute(float $lat, float $lng, ?Route $route): array
    {
        if (! $route) {
            return [
                'snapped_lat' => $lat,
                'snapped_lng' => $lng,
                'distance_meters' => 0.0,
                'segment_heading_deg' => null,
                'progress_km' => 0.0,
            ];
        }

        // Native PostGIS path when running on PostgreSQL with populated geom
        if (DB::getDriverName() === 'pgsql') {
            try {
                $row = DB::selectOne(
                    'SELECT
                        ST_Y(ST_ClosestPoint(geom, ST_SetSRID(ST_MakePoint(?, ?), 4326))) AS snapped_lat,
                        ST_X(ST_ClosestPoint(geom, ST_SetSRID(ST_MakePoint(?, ?), 4326))) AS snapped_lng,
                        ST_Distance(geom::geography, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography) AS distance_meters
                     FROM routes WHERE id = ? AND geom IS NOT NULL',
                    [$lng, $lat, $lng, $lat, $lng, $lat, $route->id]
                );

                if ($row && $row->snapped_lat !== null) {
                    return [
                        'snapped_lat' => (float) $row->snapped_lat,
                        'snapped_lng' => (float) $row->snapped_lng,
                        'distance_meters' => (float) $row->distance_meters,
                        'segment_heading_deg' => null,
                        'progress_km' => 0.0,
                    ];
                }
            } catch (\Throwable) {
                // Fall back to GeoJSON segment projection
            }
        }

        $coords = $route->geometry_geojson['coordinates'] ?? [];
        if (count($coords) < 2) {
            // Try building from stops if geometry_geojson is empty
            $stops = $route->relationLoaded('stops') ? $route->stops : $route->stops()->get();
            $coords = $stops->map(fn ($s) => [(float) $s->longitude, (float) $s->latitude])->values()->all();
        }

        if (count($coords) < 2) {
            return [
                'snapped_lat' => $lat,
                'snapped_lng' => $lng,
                'distance_meters' => 0.0,
                'segment_heading_deg' => null,
                'progress_km' => 0.0,
            ];
        }

        $bestDist = INF;
        $bestLat = $lat;
        $bestLng = $lng;
        $bestHeading = null;
        $bestProgressM = 0.0;
        $cumulativeM = 0.0;

        $cosLat = cos(deg2rad($lat));

        for ($i = 0; $i < count($coords) - 1; $i++) {
            [$lngA, $latA] = [(float) $coords[$i][0], (float) $coords[$i][1]];
            [$lngB, $latB] = [(float) $coords[$i + 1][0], (float) $coords[$i + 1][1]];

            $segLenM = $this->haversineMeters($latA, $lngA, $latB, $lngB);

            // Local tangent plane projection
            $ax = $lngA * $cosLat;
            $ay = $latA;
            $bx = $lngB * $cosLat;
            $by = $latB;
            $px = $lng * $cosLat;
            $py = $lat;

            $dx = $bx - $ax;
            $dy = $by - $ay;
            $lenSq = $dx * $dx + $dy * $dy;

            $t = $lenSq > 1e-12 ? (($px - $ax) * $dx + ($py - $ay) * $dy) / $lenSq : 0.0;
            $t = max(0.0, min(1.0, $t));

            $projLat = $latA + $t * ($latB - $latA);
            $projLng = $lngA + $t * ($lngB - $lngA);
            $dist = $this->haversineMeters($lat, $lng, $projLat, $projLng);

            if ($dist < $bestDist) {
                $bestDist = $dist;
                $bestLat = $projLat;
                $bestLng = $projLng;
                $bestHeading = $this->bearingDegrees($latA, $lngA, $latB, $lngB);
                $bestProgressM = $cumulativeM + $t * $segLenM;
            }

            $cumulativeM += $segLenM;
        }

        return [
            'snapped_lat' => round($bestLat, 7),
            'snapped_lng' => round($bestLng, 7),
            'distance_meters' => round($bestDist, 2),
            'segment_heading_deg' => $bestHeading !== null ? round($bestHeading, 1) : null,
            'progress_km' => round($bestProgressM / 1000.0, 3),
        ];
    }
}
