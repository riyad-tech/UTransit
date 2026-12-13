<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\Schedule;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ScheduleController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $query = Schedule::query()->with(['route:id,code,name,color_hex', 'bus:id,bus_number,name']);

        if ($routeId = $request->query('route_id')) {
            $query->where('route_id', $routeId);
        }

        if ($direction = $request->query('direction')) {
            $query->where('direction', $direction);
        }

        return $this->success($query->orderBy('departure_time')->get());
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'route_id' => ['required', 'integer', 'exists:routes,id'],
            'bus_id' => ['nullable', 'integer', 'exists:buses,id'],
            'direction' => ['required', 'string', Rule::in(['outbound', 'return'])],
            'departure_time' => ['required', 'string', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
            'arrival_time' => ['nullable', 'string', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
            'days_of_week' => ['nullable', 'array'],
            'is_holiday_schedule' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $schedule = Schedule::create($validated);

        AuditService::log('schedule.created', $request->user(), Schedule::class, $schedule->id, null, $schedule->toArray(), $request);

        return $this->success($schedule->load('route', 'bus'), 'Schedule created successfully.', 201);
    }

    public function update(Request $request, Schedule $schedule): JsonResponse
    {
        $validated = $request->validate([
            'route_id' => ['sometimes', 'integer', 'exists:routes,id'],
            'bus_id' => ['nullable', 'integer', 'exists:buses,id'],
            'direction' => ['sometimes', 'string', Rule::in(['outbound', 'return'])],
            'departure_time' => ['sometimes', 'string', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
            'arrival_time' => ['nullable', 'string', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
            'days_of_week' => ['nullable', 'array'],
            'is_holiday_schedule' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $old = $schedule->toArray();
        $schedule->fill($validated)->save();

        AuditService::log('schedule.updated', $request->user(), Schedule::class, $schedule->id, $old, $schedule->fresh()->toArray(), $request);

        return $this->success($schedule->load('route', 'bus'), 'Schedule updated successfully.');
    }

    public function destroy(Request $request, Schedule $schedule): JsonResponse
    {
        $old = $schedule->toArray();
        $schedule->delete();

        AuditService::log('schedule.deleted', $request->user(), Schedule::class, $schedule->id, $old, null, $request);

        return $this->success(null, 'Schedule deleted successfully.');
    }
}
