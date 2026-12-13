<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\LiveBusPosition;
use App\Models\Stop;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StopController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $query = Stop::query()->with('routes:id,code,name,color_hex');

        if ($search = trim((string) $request->query('q', ''))) {
            $like = '%'.strtolower($search).'%';
            $query->where(function ($q) use ($like): void {
                $q->whereRaw('LOWER(name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(code) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(landmark, \'\')) LIKE ?', [$like]);
            });
        }

        return $this->success($query->orderBy('name')->get());
    }

    public function arrivals(Stop $stop): JsonResponse
    {
        $routeIds = $stop->routes()->pluck('routes.id')->all();

        $arrivals = LiveBusPosition::query()
            ->with(['bus:id,bus_number,name,bus_type,is_demo', 'route:id,code,name,color_hex', 'nextStop:id,code,name'])
            ->whereIn('route_id', $routeIds)
            ->orderByRaw('CASE WHEN tracking_status = \'live\' THEN 0 WHEN tracking_status = \'estimated\' THEN 1 ELSE 2 END')
            ->orderBy('next_stop_eta_minutes')
            ->get()
            ->map(fn (LiveBusPosition $pos) => [
                'bus' => $pos->bus,
                'route' => $pos->route,
                'tracking_status' => $pos->tracking_status,
                'eta_minutes' => $pos->next_stop_id === $stop->id ? $pos->next_stop_eta_minutes : $pos->destination_eta_minutes,
                'eta_confidence' => $pos->eta_confidence,
                'eta_basis' => $pos->eta_basis,
                'delay_minutes' => $pos->delay_minutes,
                'confidence_score' => $pos->confidence_score,
                'active_contributors_count' => $pos->active_contributors_count,
                'last_gps_at' => $pos->last_gps_at?->toIso8601String(),
            ]);

        return $this->success([
            'stop' => $stop,
            'arrivals' => $arrivals,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', 'unique:stops,code'],
            'name' => ['required', 'string', 'max:150'],
            'landmark' => ['nullable', 'string', 'max:200'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'is_campus_stop' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'is_demo' => ['sometimes', 'boolean'],
        ]);

        $stop = Stop::create(array_merge($validated, [
            'code' => strtoupper($validated['code']),
        ]));

        AuditService::log('stop.created', $request->user(), Stop::class, $stop->id, null, $stop->toArray(), $request);

        return $this->success($stop, 'Stop created successfully.', 201);
    }

    public function update(Request $request, Stop $stop): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['sometimes', 'string', 'max:30', Rule::unique('stops', 'code')->ignore($stop->id)],
            'name' => ['sometimes', 'string', 'max:150'],
            'landmark' => ['nullable', 'string', 'max:200'],
            'latitude' => ['sometimes', 'numeric', 'between:-90,90'],
            'longitude' => ['sometimes', 'numeric', 'between:-180,180'],
            'is_campus_stop' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $old = $stop->toArray();
        $stop->fill($validated)->save();

        AuditService::log('stop.updated', $request->user(), Stop::class, $stop->id, $old, $stop->fresh()->toArray(), $request);

        return $this->success($stop, 'Stop updated successfully.');
    }

    public function destroy(Request $request, Stop $stop): JsonResponse
    {
        $old = $stop->toArray();
        $stop->delete();

        AuditService::log('stop.deleted', $request->user(), Stop::class, $stop->id, $old, null, $request);

        return $this->success(null, 'Stop deleted successfully.');
    }
}
