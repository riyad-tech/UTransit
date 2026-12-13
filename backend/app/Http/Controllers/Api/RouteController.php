<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\Route;
use App\Models\RouteStop;
use App\Models\Stop;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class RouteController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $includeDemo = $request->has('include_demo')
            ? filter_var($request->query('include_demo'), FILTER_VALIDATE_BOOLEAN)
            : (bool) config('utransit.demo_mode', true);

        $query = Route::query()
            ->with([
                'stops' => fn ($q) => $q->wherePivot('direction', 'outbound')->orderBy('route_stops.stop_order'),
                'buses.livePosition',
            ]);

        if (! $includeDemo) {
            $query->where('is_demo', false);
        }

        if ($search = trim((string) $request->query('q', ''))) {
            $like = '%'.strtolower($search).'%';
            $query->where(function ($q) use ($like): void {
                $q->whereRaw('LOWER(name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(code) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(origin_name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(destination_name) LIKE ?', [$like])
                    ->orWhereHas('stops', fn ($sq) => $sq->whereRaw('LOWER(name) LIKE ?', [$like]));
            });
        }

        if ($request->has('is_active')) {
            $query->where('is_active', filter_var($request->query('is_active'), FILTER_VALIDATE_BOOLEAN));
        }

        $routes = $query->orderBy('code')->get();

        return $this->success($routes, 'Routes retrieved.', 200, ['total' => $routes->count()]);
    }

    public function show(Route $route): JsonResponse
    {
        $route->load([
            'stops',
            'buses.livePosition.nextStop',
            'schedules' => fn ($q) => $q->where('is_active', true)->orderBy('departure_time'),
            'schedules.bus:id,bus_number,name',
        ]);

        return $this->success($route);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', 'unique:routes,code'],
            'name' => ['required', 'string', 'max:150'],
            'origin_name' => ['required', 'string', 'max:120'],
            'destination_name' => ['required', 'string', 'max:120'],
            'color_hex' => ['sometimes', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'distance_km' => ['sometimes', 'numeric', 'min:0', 'max:500'],
            'estimated_duration_min' => ['sometimes', 'integer', 'min:1', 'max:600'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
            'is_demo' => ['sometimes', 'boolean'],
            'geometry_geojson' => ['nullable', 'array'],
            'stops' => ['sometimes', 'array'],
            'stops.*.stop_id' => ['required_with:stops', 'integer', 'exists:stops,id'],
            'stops.*.stop_order' => ['required_with:stops', 'integer', 'min:1'],
            'stops.*.direction' => ['sometimes', 'string', Rule::in(['outbound', 'return'])],
            'stops.*.distance_from_start_km' => ['sometimes', 'numeric', 'min:0'],
            'stops.*.estimated_minutes_from_start' => ['sometimes', 'integer', 'min:0'],
        ]);

        $route = DB::transaction(function () use ($validated): Route {
            $geometry = $validated['geometry_geojson'] ?? null;

            if (! $geometry && ! empty($validated['stops'])) {
                $stopIds = collect($validated['stops'])
                    ->filter(fn ($s) => ($s['direction'] ?? 'outbound') === 'outbound')
                    ->sortBy('stop_order')
                    ->pluck('stop_id')
                    ->all();

                $stopModels = Stop::whereIn('id', $stopIds)->get()->keyBy('id');
                $coords = [];
                foreach ($stopIds as $sid) {
                    if (isset($stopModels[$sid])) {
                        $coords[] = [(float) $stopModels[$sid]->longitude, (float) $stopModels[$sid]->latitude];
                    }
                }
                if (count($coords) >= 2) {
                    $geometry = ['type' => 'LineString', 'coordinates' => $coords];
                }
            }

            $route = Route::create([
                'code' => strtoupper($validated['code']),
                'name' => $validated['name'],
                'slug' => Str::slug($validated['code'].'-'.$validated['name']),
                'origin_name' => $validated['origin_name'],
                'destination_name' => $validated['destination_name'],
                'color_hex' => $validated['color_hex'] ?? '#2563EB',
                'distance_km' => $validated['distance_km'] ?? 0,
                'estimated_duration_min' => $validated['estimated_duration_min'] ?? 45,
                'description' => $validated['description'] ?? null,
                'geometry_geojson' => $geometry,
                'is_active' => $validated['is_active'] ?? true,
                'is_demo' => $validated['is_demo'] ?? false,
            ]);

            if (! empty($validated['stops'])) {
                foreach ($validated['stops'] as $stop) {
                    RouteStop::create([
                        'route_id' => $route->id,
                        'stop_id' => $stop['stop_id'],
                        'stop_order' => $stop['stop_order'],
                        'direction' => $stop['direction'] ?? 'outbound',
                        'distance_from_start_km' => $stop['distance_from_start_km'] ?? 0,
                        'estimated_minutes_from_start' => $stop['estimated_minutes_from_start'] ?? 0,
                    ]);
                }
            }

            Conversation::firstOrCreate(
                ['type' => 'route', 'route_id' => $route->id],
                ['title' => $route->name.' Chat', 'is_locked' => false]
            );

            return $route;
        });

        AuditService::log('route.created', $request->user(), Route::class, $route->id, null, $route->toArray(), $request);

        return $this->success($route->load('stops'), 'Route created successfully.', 201);
    }

    public function update(Request $request, Route $route): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['sometimes', 'string', 'max:30', Rule::unique('routes', 'code')->ignore($route->id)],
            'name' => ['sometimes', 'string', 'max:150'],
            'origin_name' => ['sometimes', 'string', 'max:120'],
            'destination_name' => ['sometimes', 'string', 'max:120'],
            'color_hex' => ['sometimes', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'distance_km' => ['sometimes', 'numeric', 'min:0', 'max:500'],
            'estimated_duration_min' => ['sometimes', 'integer', 'min:1', 'max:600'],
            'description' => ['nullable', 'string', 'max:1000'],
            'geometry_geojson' => ['nullable', 'array'],
            'is_active' => ['sometimes', 'boolean'],
            'stops' => ['sometimes', 'array'],
            'stops.*.stop_id' => ['required_with:stops', 'integer', 'exists:stops,id'],
            'stops.*.stop_order' => ['required_with:stops', 'integer', 'min:1'],
            'stops.*.direction' => ['sometimes', 'string', Rule::in(['outbound', 'return'])],
            'stops.*.distance_from_start_km' => ['sometimes', 'numeric', 'min:0'],
            'stops.*.estimated_minutes_from_start' => ['sometimes', 'integer', 'min:0'],
        ]);

        $old = $route->toArray();

        DB::transaction(function () use ($route, $validated): void {
            $route->fill(collect($validated)->except('stops')->all())->save();

            if (array_key_exists('stops', $validated)) {
                $route->routeStops()->delete();
                foreach ($validated['stops'] as $stop) {
                    RouteStop::create([
                        'route_id' => $route->id,
                        'stop_id' => $stop['stop_id'],
                        'stop_order' => $stop['stop_order'],
                        'direction' => $stop['direction'] ?? 'outbound',
                        'distance_from_start_km' => $stop['distance_from_start_km'] ?? 0,
                        'estimated_minutes_from_start' => $stop['estimated_minutes_from_start'] ?? 0,
                    ]);
                }
            }
        });

        AuditService::log('route.updated', $request->user(), Route::class, $route->id, $old, $route->fresh()->toArray(), $request);

        return $this->success($route->load('stops'), 'Route updated successfully.');
    }

    public function destroy(Request $request, Route $route): JsonResponse
    {
        $old = $route->toArray();
        $route->delete();

        AuditService::log('route.deleted', $request->user(), Route::class, $route->id, $old, null, $request);

        return $this->success(null, 'Route deleted successfully.');
    }
}
