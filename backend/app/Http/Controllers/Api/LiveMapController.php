<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\Bus;
use App\Models\Route;
use App\Models\Stop;
use App\Models\Trip;
use App\Services\EtaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LiveMapController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly EtaService $eta) {}

    public function index(Request $request): JsonResponse
    {
        $includeDemo = $request->has('include_demo')
            ? filter_var($request->query('include_demo'), FILTER_VALIDATE_BOOLEAN)
            : (bool) config('utransit.demo_mode', true);

        $busesQuery = Bus::query()
            ->where('operational_status', 'active')
            ->with([
                'routes:id,code,name,color_hex,origin_name,destination_name',
                'livePosition.nextStop:id,code,name,latitude,longitude',
                'livePosition.route:id,code,name,color_hex',
            ])
            ->orderBy('bus_number');

        $routesQuery = Route::query()
            ->where('is_active', true)
            ->with(['stops' => fn ($q) => $q->wherePivot('direction', 'outbound')->orderBy('route_stops.stop_order')])
            ->orderBy('code');

        $stopsQuery = Stop::query()->where('is_active', true)->orderBy('name');

        if (! $includeDemo) {
            $busesQuery->where('is_demo', false);
            $routesQuery->where('is_demo', false);
            $stopsQuery->where('is_demo', false);
        }

        $buses = $busesQuery->get();
        $routes = $routesQuery->get();
        $stops = $stopsQuery->get();

        $liveCount = $buses->filter(fn ($b) => $b->livePosition?->tracking_status === 'live')->count();
        $estimatedCount = $buses->filter(fn ($b) => $b->livePosition?->tracking_status === 'estimated')->count();
        $offlineCount = $buses->count() - $liveCount - $estimatedCount;
        $contributorsCount = (int) $buses->sum(fn ($b) => $b->livePosition?->active_contributors_count ?? 0);
        $realBusesCount = $buses->where('is_demo', false)->count();
        $demoBusesCount = $buses->where('is_demo', true)->count();

        return $this->success([
            'summary' => [
                'total_active_buses' => $buses->count(),
                'real_buses_count' => $realBusesCount,
                'demo_buses_count' => $demoBusesCount,
                'live_buses' => $liveCount,
                'estimated_buses' => $estimatedCount,
                'offline_buses' => $offlineCount,
                'active_contributors' => $contributorsCount,
                'active_routes' => $routes->count(),
                'demo_mode_enabled' => $includeDemo,
                'demo_data_present' => $demoBusesCount > 0,
            ],
            'buses' => $buses,
            'routes' => $routes,
            'stops' => $stops,
            'generated_at' => now()->toIso8601String(),
        ]);
    }

    public function tripEta(Trip $trip): JsonResponse
    {
        $trip->load(['bus.livePosition', 'route.stops', 'schedule']);
        $pos = $trip->bus?->livePosition;

        $estimate = $this->eta->estimate(
            $trip->route,
            $pos?->latitude,
            $pos?->longitude,
            $pos?->speed_kmh,
            $pos?->tracking_status ?? 'offline',
            $trip
        );

        return $this->success([
            'trip_id' => $trip->id,
            'bus_number' => $trip->bus?->bus_number,
            'route_name' => $trip->route?->name,
            'tracking_status' => $pos?->tracking_status ?? 'offline',
            'scheduled_departure_at' => $trip->scheduled_departure_at?->toIso8601String(),
            'actual_departure_at' => $trip->actual_departure_at?->toIso8601String(),
            'eta' => $estimate,
            'traffic_note' => 'ETAs are calculated from verified passenger GPS speed, route distance, stop dwell times, and schedule patterns. External live traffic feeds are not fabricated.',
        ]);
    }
}
