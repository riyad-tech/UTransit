<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\Bus;
use App\Models\Conversation;
use App\Models\LiveBusPosition;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class BusController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $includeDemo = $request->has('include_demo')
            ? filter_var($request->query('include_demo'), FILTER_VALIDATE_BOOLEAN)
            : (bool) config('utransit.demo_mode', true);

        $query = Bus::query()
            ->with(['routes:id,code,name,origin_name,destination_name,color_hex', 'livePosition.nextStop:id,code,name']);

        if (! $includeDemo) {
            $query->where('is_demo', false);
        }

        if ($search = trim((string) $request->query('q', ''))) {
            $like = '%'.strtolower($search).'%';
            $query->where(function ($q) use ($like): void {
                $q->whereRaw('LOWER(bus_number) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(name, \'\')) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(registration_number) LIKE ?', [$like])
                    ->orWhereHas('routes', function ($rq) use ($like): void {
                        $rq->whereRaw('LOWER(name) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(origin_name) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(destination_name) LIKE ?', [$like])
                            ->orWhereHas('stops', fn ($sq) => $sq->whereRaw('LOWER(name) LIKE ?', [$like]));
                    });
            });
        }

        if ($status = $request->query('operational_status')) {
            $query->where('operational_status', $status);
        }

        if ($routeId = $request->query('route_id')) {
            $query->whereHas('routes', fn ($q) => $q->where('routes.id', $routeId));
        }

        $buses = $query->orderBy('bus_number')->get();

        return $this->success($buses, 'Buses retrieved.', 200, ['total' => $buses->count()]);
    }

    public function show(Bus $bus): JsonResponse
    {
        $bus->load([
            'routes.stops',
            'livePosition.nextStop',
            'schedules' => fn ($q) => $q->where('is_active', true)->orderBy('departure_time'),
            'activeTrip',
        ]);

        return $this->success($bus);
    }

    public function live(Bus $bus): JsonResponse
    {
        $position = $bus->livePosition()->with(['route:id,code,name,color_hex', 'nextStop:id,code,name,latitude,longitude', 'trip'])->first();

        return $this->success([
            'bus' => [
                'id' => $bus->id,
                'bus_number' => $bus->bus_number,
                'name' => $bus->name,
                'operational_status' => $bus->operational_status,
                'is_demo' => $bus->is_demo,
            ],
            'live_position' => $position,
        ]);
    }

    public function route(Bus $bus): JsonResponse
    {
        $routes = $bus->routes()->with(['stops', 'schedules' => fn ($q) => $q->where('is_active', true)])->get();

        return $this->success([
            'bus_id' => $bus->id,
            'bus_number' => $bus->bus_number,
            'routes' => $routes,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'bus_number' => ['required', 'string', 'max:50', 'unique:buses,bus_number'],
            'registration_number' => ['required', 'string', 'max:60', 'unique:buses,registration_number'],
            'name' => ['nullable', 'string', 'max:120'],
            'bus_type' => ['sometimes', 'string', Rule::in(['standard', 'ac', 'shuttle', 'minibus'])],
            'capacity' => ['sometimes', 'integer', 'min:10', 'max:120'],
            'operational_status' => ['sometimes', 'string', Rule::in(['active', 'maintenance', 'inactive'])],
            'notes' => ['nullable', 'string', 'max:1000'],
            'route_ids' => ['sometimes', 'array'],
            'route_ids.*' => ['integer', 'exists:routes,id'],
            'is_demo' => ['sometimes', 'boolean'],
        ]);

        $bus = DB::transaction(function () use ($validated): Bus {
            $bus = Bus::create([
                'bus_number' => $validated['bus_number'],
                'registration_number' => $validated['registration_number'],
                'name' => $validated['name'] ?? null,
                'bus_type' => $validated['bus_type'] ?? 'standard',
                'capacity' => $validated['capacity'] ?? 45,
                'operational_status' => $validated['operational_status'] ?? 'active',
                'notes' => $validated['notes'] ?? null,
                'is_demo' => $validated['is_demo'] ?? false,
            ]);

            if (! empty($validated['route_ids'])) {
                $sync = [];
                foreach ($validated['route_ids'] as $idx => $rid) {
                    $sync[$rid] = ['is_primary' => $idx === 0];
                }
                $bus->routes()->sync($sync);
            }

            LiveBusPosition::create([
                'bus_id' => $bus->id,
                'route_id' => $validated['route_ids'][0] ?? null,
                'tracking_status' => 'offline',
                'confidence_score' => 0,
                'active_contributors_count' => 0,
                'current_location_label' => 'Awaiting GPS contributors',
                'calculated_at' => now(),
            ]);

            Conversation::firstOrCreate(
                ['type' => 'bus', 'bus_id' => $bus->id],
                ['title' => $bus->bus_number.' Passenger Room', 'is_locked' => false]
            );

            return $bus;
        });

        AuditService::log('bus.created', $request->user(), Bus::class, $bus->id, null, $bus->toArray(), $request);

        return $this->success($bus->load('routes', 'livePosition'), 'Bus created successfully.', 201);
    }

    public function update(Request $request, Bus $bus): JsonResponse
    {
        $validated = $request->validate([
            'bus_number' => ['sometimes', 'string', 'max:50', Rule::unique('buses', 'bus_number')->ignore($bus->id)],
            'registration_number' => ['sometimes', 'string', 'max:60', Rule::unique('buses', 'registration_number')->ignore($bus->id)],
            'name' => ['nullable', 'string', 'max:120'],
            'bus_type' => ['sometimes', 'string', Rule::in(['standard', 'ac', 'shuttle', 'minibus'])],
            'capacity' => ['sometimes', 'integer', 'min:10', 'max:120'],
            'operational_status' => ['sometimes', 'string', Rule::in(['active', 'maintenance', 'inactive'])],
            'notes' => ['nullable', 'string', 'max:1000'],
            'route_ids' => ['sometimes', 'array'],
            'route_ids.*' => ['integer', 'exists:routes,id'],
        ]);

        $old = $bus->toArray();

        $bus->fill(collect($validated)->except('route_ids')->all())->save();

        if (array_key_exists('route_ids', $validated)) {
            $sync = [];
            foreach ($validated['route_ids'] as $idx => $rid) {
                $sync[$rid] = ['is_primary' => $idx === 0];
            }
            $bus->routes()->sync($sync);
        }

        AuditService::log('bus.updated', $request->user(), Bus::class, $bus->id, $old, $bus->fresh()->toArray(), $request);

        return $this->success($bus->load('routes', 'livePosition'), 'Bus updated successfully.');
    }

    public function destroy(Request $request, Bus $bus): JsonResponse
    {
        $old = $bus->toArray();
        $bus->delete();

        AuditService::log('bus.deleted', $request->user(), Bus::class, $bus->id, $old, null, $request);

        return $this->success(null, 'Bus deleted successfully.');
    }
}
