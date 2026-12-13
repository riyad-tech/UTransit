<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\LiveBusPosition;
use App\Models\Trip;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TripController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $query = Trip::query()
            ->with(['bus:id,bus_number,name', 'route:id,code,name,color_hex', 'schedule:id,departure_time,direction']);

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($busId = $request->query('bus_id')) {
            $query->where('bus_id', $busId);
        }
        if ($routeId = $request->query('route_id')) {
            $query->where('route_id', $routeId);
        }

        return $this->success($query->latest('started_at')->limit(100)->get());
    }

    public function show(Trip $trip): JsonResponse
    {
        $trip->load(['bus.livePosition', 'route.stops', 'schedule']);

        return $this->success($trip);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'bus_id' => ['required', 'integer', 'exists:buses,id'],
            'route_id' => ['required', 'integer', 'exists:routes,id'],
            'schedule_id' => ['nullable', 'integer', 'exists:schedules,id'],
            'direction' => ['sometimes', 'string', Rule::in(['outbound', 'return'])],
            'status' => ['sometimes', 'string', Rule::in(['scheduled', 'in_progress'])],
            'scheduled_departure_at' => ['nullable', 'date'],
        ]);

        $status = $validated['status'] ?? 'in_progress';

        $trip = Trip::create([
            'bus_id' => $validated['bus_id'],
            'route_id' => $validated['route_id'],
            'schedule_id' => $validated['schedule_id'] ?? null,
            'direction' => $validated['direction'] ?? 'outbound',
            'status' => $status,
            'scheduled_departure_at' => $validated['scheduled_departure_at'] ?? now(),
            'actual_departure_at' => $status === 'in_progress' ? now() : null,
            'started_at' => $status === 'in_progress' ? now() : null,
        ]);

        if ($status === 'in_progress') {
            LiveBusPosition::updateOrCreate(
                ['bus_id' => $trip->bus_id],
                [
                    'route_id' => $trip->route_id,
                    'trip_id' => $trip->id,
                    'calculated_at' => now(),
                ]
            );
        }

        AuditService::log('trip.created', $request->user(), Trip::class, $trip->id, null, $trip->toArray(), $request);

        return $this->success($trip->load('bus', 'route'), 'Trip started successfully.', 201);
    }

    public function end(Request $request, Trip $trip): JsonResponse
    {
        $old = $trip->toArray();
        $trip->update([
            'status' => 'completed',
            'ended_at' => now(),
        ]);

        LiveBusPosition::where('bus_id', $trip->bus_id)
            ->where('trip_id', $trip->id)
            ->update([
                'tracking_status' => 'offline',
                'active_contributors_count' => 0,
                'speed_kmh' => null,
                'current_location_label' => 'Trip completed',
                'calculated_at' => now(),
            ]);

        AuditService::log('trip.ended', $request->user(), Trip::class, $trip->id, $old, $trip->fresh()->toArray(), $request);

        return $this->success($trip->fresh('bus', 'route'), 'Trip completed.');
    }
}
