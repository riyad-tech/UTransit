<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\Bus;
use App\Models\Conversation;
use App\Models\LiveBusPosition;
use App\Models\Route;
use App\Models\RouteStop;
use App\Models\Schedule;
use App\Models\Stop;
use App\Models\Trip;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AdminDataImportController extends Controller
{
    use ApiResponse;

    /**
     * Returns REAL vs DEMO counts and operational data quality warnings
     * (missing schedules, routes without stops, unassigned buses).
     */
    public function dataHealth(): JsonResponse
    {
        $routesWithoutSchedules = Route::where('is_active', true)
            ->whereDoesntHave('schedules')
            ->get(['id', 'code', 'name', 'is_demo']);

        $routesWithoutStops = Route::where('is_active', true)
            ->whereDoesntHave('routeStops')
            ->get(['id', 'code', 'name', 'is_demo']);

        $unassignedBuses = Bus::where('operational_status', 'active')
            ->whereDoesntHave('routes')
            ->get(['id', 'bus_number', 'is_demo']);

        return $this->success([
            'demo_mode_enabled' => (bool) config('utransit.demo_mode', true),
            'counts' => [
                'real' => [
                    'buses' => Bus::where('is_demo', false)->count(),
                    'routes' => Route::where('is_demo', false)->count(),
                    'stops' => Stop::where('is_demo', false)->count(),
                    'schedules' => Schedule::where('is_demo', false)->count(),
                ],
                'demo' => [
                    'buses' => Bus::where('is_demo', true)->count(),
                    'routes' => Route::where('is_demo', true)->count(),
                    'stops' => Stop::where('is_demo', true)->count(),
                    'schedules' => Schedule::where('is_demo', true)->count(),
                ],
            ],
            'warnings' => [
                'routes_missing_schedules' => $routesWithoutSchedules,
                'routes_missing_stops' => $routesWithoutStops,
                'buses_without_routes' => $unassignedBuses,
            ],
        ]);
    }

    /**
     * Validated CSV import for real DIU transport data (`buses`, `routes`, `stops`, `route_stops`, `schedules`).
     * Supports `dry_run: true` for pre-save validation & duplicate/coordinate checking.
     */
    public function importCsv(Request $request, string $entity): JsonResponse
    {
        if (! in_array($entity, ['buses', 'routes', 'stops', 'route_stops', 'schedules'], true)) {
            return $this->error('Unsupported import entity. Allowed: buses, routes, stops, route_stops, schedules.', 422);
        }

        $validated = $request->validate([
            'csv' => ['required_without:file', 'string', 'max:500000'],
            'file' => ['required_without:csv', 'file', 'mimes:csv,txt', 'max:2048'],
            'dry_run' => ['sometimes', 'boolean'],
        ]);

        $rawCsv = isset($validated['file'])
            ? (string) file_get_contents($validated['file']->getRealPath())
            : (string) $validated['csv'];

        $dryRun = (bool) ($validated['dry_run'] ?? false);
        $rows = $this->parseCsv($rawCsv);

        if (empty($rows)) {
            return $this->error('CSV contains no data rows.', 422);
        }

        $result = match ($entity) {
            'buses' => $this->processBuses($rows, $dryRun),
            'routes' => $this->processRoutes($rows, $dryRun),
            'stops' => $this->processStops($rows, $dryRun),
            'route_stops' => $this->processRouteStops($rows, $dryRun),
            'schedules' => $this->processSchedules($rows, $dryRun),
        };

        if (! $dryRun && $result['imported_count'] > 0) {
            AuditService::log("admin.csv_import.{$entity}", $request->user(), null, null, null, [
                'imported_count' => $result['imported_count'],
                'error_count' => count($result['errors']),
            ], $request);
        }

        $status = ($result['imported_count'] === 0 && ! empty($result['errors'])) ? 422 : 200;

        return $this->success($result, $dryRun ? 'CSV dry-run validation complete.' : 'CSV import processed.', $status);
    }

    /**
     * Purges all clearly labeled `is_demo = true` records when preparing for real DIU data.
     */
    public function purgeDemoData(Request $request): JsonResponse
    {
        $request->validate([
            'confirm' => ['required', 'accepted'],
        ]);

        $deleted = DB::transaction(function (): array {
            $trips = Trip::where('is_demo', true)->delete();
            $schedules = Schedule::where('is_demo', true)->delete();
            $announcements = Announcement::where('is_demo', true)->delete();

            $demoBusIds = Bus::withTrashed()->where('is_demo', true)->pluck('id');
            LiveBusPosition::whereIn('bus_id', $demoBusIds)->delete();
            $buses = Bus::withTrashed()->where('is_demo', true)->forceDelete();

            $demoRouteIds = Route::withTrashed()->where('is_demo', true)->pluck('id');
            RouteStop::whereIn('route_id', $demoRouteIds)->delete();
            $routes = Route::withTrashed()->where('is_demo', true)->forceDelete();

            $stops = Stop::where('is_demo', true)->delete();

            return compact('buses', 'routes', 'stops', 'schedules', 'trips', 'announcements');
        });

        AuditService::log('admin.demo_data.purged', $request->user(), null, null, null, $deleted, $request);

        return $this->success($deleted, 'All demo transport records have been purged.');
    }

    private function parseCsv(string $raw): array
    {
        $lines = preg_split('/\r\n|\r|\n/', trim($raw)) ?: [];
        if (count($lines) < 2) {
            return [];
        }

        $headers = array_map(fn ($h) => strtolower(trim((string) $h)), str_getcsv((string) array_shift($lines)));
        $rows = [];

        foreach ($lines as $idx => $line) {
            if (trim($line) === '') {
                continue;
            }
            $values = str_getcsv($line);
            $assoc = ['_line' => $idx + 2];
            foreach ($headers as $colIdx => $header) {
                $assoc[$header] = isset($values[$colIdx]) ? trim((string) $values[$colIdx]) : '';
            }
            $rows[] = $assoc;
        }

        return $rows;
    }

    private function processBuses(array $rows, bool $dryRun): array
    {
        $errors = [];
        $warnings = [];
        $seenNumbers = [];
        $seenRegs = [];
        $imported = 0;

        foreach ($rows as $row) {
            $line = $row['_line'];
            $busNum = $row['bus_number'] ?? '';
            $regNum = $row['registration_number'] ?? '';

            if ($busNum === '' || $regNum === '') {
                $errors[] = "Line {$line}: bus_number and registration_number are required.";
                continue;
            }
            if (isset($seenNumbers[strtolower($busNum)]) || Bus::where('bus_number', $busNum)->exists()) {
                $errors[] = "Line {$line}: Duplicate bus_number '{$busNum}' detected.";
                continue;
            }
            if (isset($seenRegs[strtolower($regNum)]) || Bus::where('registration_number', $regNum)->exists()) {
                $errors[] = "Line {$line}: Duplicate registration_number '{$regNum}' detected.";
                continue;
            }

            $seenNumbers[strtolower($busNum)] = true;
            $seenRegs[strtolower($regNum)] = true;

            $route = null;
            if (! empty($row['primary_route_code'])) {
                $route = Route::where('code', strtoupper($row['primary_route_code']))->first();
                if (! $route) {
                    $warnings[] = "Line {$line}: Route code '{$row['primary_route_code']}' not found; bus will be unassigned.";
                }
            } else {
                $warnings[] = "Line {$line}: Bus '{$busNum}' has no primary_route_code assigned.";
            }

            if (! $dryRun) {
                $bus = Bus::create([
                    'bus_number' => $busNum,
                    'registration_number' => $regNum,
                    'name' => $row['name'] ?: null,
                    'bus_type' => in_array($row['bus_type'] ?? '', ['standard', 'ac', 'shuttle', 'minibus'], true) ? $row['bus_type'] : 'standard',
                    'capacity' => max(10, min(120, (int) ($row['capacity'] ?: 45))),
                    'operational_status' => in_array($row['operational_status'] ?? '', ['active', 'maintenance', 'inactive'], true) ? $row['operational_status'] : 'active',
                    'notes' => $row['notes'] ?: null,
                    'is_demo' => false,
                ]);
                if ($route) {
                    $bus->routes()->sync([$route->id => ['is_primary' => true]]);
                }
                LiveBusPosition::create([
                    'bus_id' => $bus->id,
                    'route_id' => $route?->id,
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
            }
            $imported++;
        }

        return ['entity' => 'buses', 'dry_run' => $dryRun, 'imported_count' => $imported, 'errors' => $errors, 'warnings' => $warnings];
    }

    private function processRoutes(array $rows, bool $dryRun): array
    {
        $errors = [];
        $warnings = [];
        $seenCodes = [];
        $imported = 0;

        foreach ($rows as $row) {
            $line = $row['_line'];
            $code = strtoupper($row['code'] ?? '');
            $name = $row['name'] ?? '';

            if ($code === '' || $name === '' || empty($row['origin_name']) || empty($row['destination_name'])) {
                $errors[] = "Line {$line}: code, name, origin_name, and destination_name are required.";
                continue;
            }
            if (isset($seenCodes[$code]) || Route::where('code', $code)->exists()) {
                $errors[] = "Line {$line}: Duplicate route code '{$code}' detected.";
                continue;
            }
            $seenCodes[$code] = true;

            $color = ! empty($row['color_hex']) && preg_match('/^#[0-9A-Fa-f]{6}$/', $row['color_hex'])
                ? $row['color_hex']
                : '#2563EB';

            if (! $dryRun) {
                $route = Route::create([
                    'code' => $code,
                    'name' => $name,
                    'slug' => Str::slug($code.'-'.$name),
                    'origin_name' => $row['origin_name'],
                    'destination_name' => $row['destination_name'],
                    'color_hex' => $color,
                    'distance_km' => max(0, (float) ($row['distance_km'] ?: 0)),
                    'estimated_duration_min' => max(1, (int) ($row['estimated_duration_min'] ?: 45)),
                    'description' => $row['description'] ?: null,
                    'is_active' => strtolower($row['is_active'] ?? 'true') !== 'false',
                    'is_demo' => false,
                ]);
                Conversation::firstOrCreate(
                    ['type' => 'route', 'route_id' => $route->id],
                    ['title' => $route->name.' Chat', 'is_locked' => false]
                );
            }
            $warnings[] = "Line {$line}: Remember to import stops and schedules for route '{$code}'.";
            $imported++;
        }

        return ['entity' => 'routes', 'dry_run' => $dryRun, 'imported_count' => $imported, 'errors' => $errors, 'warnings' => $warnings];
    }

    private function processStops(array $rows, bool $dryRun): array
    {
        $errors = [];
        $warnings = [];
        $seenCodes = [];
        $imported = 0;

        foreach ($rows as $row) {
            $line = $row['_line'];
            $code = strtoupper($row['code'] ?? '');
            $name = $row['name'] ?? '';
            $lat = $row['latitude'] ?? '';
            $lng = $row['longitude'] ?? '';

            if ($code === '' || $name === '' || ! is_numeric($lat) || ! is_numeric($lng)) {
                $errors[] = "Line {$line}: code, name, numeric latitude, and numeric longitude are required.";
                continue;
            }
            $latF = (float) $lat;
            $lngF = (float) $lng;
            if ($latF < -90 || $latF > 90 || $lngF < -180 || $lngF > 180 || ($latF == 0.0 && $lngF == 0.0)) {
                $errors[] = "Line {$line}: Invalid GPS coordinates ({$lat}, {$lng}).";
                continue;
            }
            if (isset($seenCodes[$code]) || Stop::where('code', $code)->exists()) {
                $errors[] = "Line {$line}: Duplicate stop code '{$code}' detected.";
                continue;
            }
            $seenCodes[$code] = true;

            if (! $dryRun) {
                Stop::create([
                    'code' => $code,
                    'name' => $name,
                    'landmark' => $row['landmark'] ?: null,
                    'latitude' => $latF,
                    'longitude' => $lngF,
                    'is_campus_stop' => strtolower($row['is_campus_stop'] ?? 'false') === 'true',
                    'is_active' => strtolower($row['is_active'] ?? 'true') !== 'false',
                    'is_demo' => false,
                ]);
            }
            $imported++;
        }

        return ['entity' => 'stops', 'dry_run' => $dryRun, 'imported_count' => $imported, 'errors' => $errors, 'warnings' => $warnings];
    }

    private function processRouteStops(array $rows, bool $dryRun): array
    {
        $errors = [];
        $warnings = [];
        $imported = 0;
        $touchedRouteIds = [];

        foreach ($rows as $row) {
            $line = $row['_line'];
            $route = Route::where('code', strtoupper($row['route_code'] ?? ''))->first();
            $stop = Stop::where('code', strtoupper($row['stop_code'] ?? ''))->first();

            if (! $route || ! $stop) {
                $errors[] = "Line {$line}: route_code or stop_code not found.";
                continue;
            }
            $order = (int) ($row['stop_order'] ?? 0);
            if ($order < 1) {
                $errors[] = "Line {$line}: stop_order must be >= 1.";
                continue;
            }
            $direction = in_array($row['direction'] ?? 'outbound', ['outbound', 'return'], true) ? ($row['direction'] ?: 'outbound') : 'outbound';

            if (! $dryRun) {
                RouteStop::updateOrCreate(
                    ['route_id' => $route->id, 'stop_id' => $stop->id, 'direction' => $direction],
                    [
                        'stop_order' => $order,
                        'distance_from_start_km' => max(0, (float) ($row['distance_from_start_km'] ?: 0)),
                        'estimated_minutes_from_start' => max(0, (int) ($row['estimated_minutes_from_start'] ?: 0)),
                        'average_dwell_seconds' => max(10, (int) ($row['average_dwell_seconds'] ?: 45)),
                    ]
                );
                $touchedRouteIds[$route->id] = $route;
            }
            $imported++;
        }

        // Rebuild GeoJSON LineString geometry for updated routes
        if (! $dryRun) {
            foreach ($touchedRouteIds as $route) {
                $orderedStops = $route->stops()->wherePivot('direction', 'outbound')->orderBy('route_stops.stop_order')->get();
                if ($orderedStops->count() >= 2) {
                    $route->update([
                        'geometry_geojson' => [
                            'type' => 'LineString',
                            'coordinates' => $orderedStops->map(fn ($s) => [(float) $s->longitude, (float) $s->latitude])->values()->all(),
                        ],
                    ]);
                }
            }
        }

        return ['entity' => 'route_stops', 'dry_run' => $dryRun, 'imported_count' => $imported, 'errors' => $errors, 'warnings' => $warnings];
    }

    private function processSchedules(array $rows, bool $dryRun): array
    {
        $errors = [];
        $warnings = [];
        $imported = 0;

        foreach ($rows as $row) {
            $line = $row['_line'];
            $route = Route::where('code', strtoupper($row['route_code'] ?? ''))->first();
            if (! $route) {
                $errors[] = "Line {$line}: route_code '{$row['route_code']}' not found.";
                continue;
            }
            $dep = $row['departure_time'] ?? '';
            if (! preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $dep)) {
                $errors[] = "Line {$line}: Invalid departure_time '{$dep}' (use HH:MM).";
                continue;
            }
            $bus = ! empty($row['bus_number']) ? Bus::where('bus_number', $row['bus_number'])->first() : null;
            if (! empty($row['bus_number']) && ! $bus) {
                $warnings[] = "Line {$line}: bus_number '{$row['bus_number']}' not found; schedule saved without bus binding.";
            }

            if (! $dryRun) {
                $days = ! empty($row['days_of_week'])
                    ? array_values(array_filter(array_map('trim', explode('|', strtolower($row['days_of_week'])))))
                    : ['sat', 'sun', 'mon', 'tue', 'wed', 'thu'];

                Schedule::create([
                    'route_id' => $route->id,
                    'bus_id' => $bus?->id,
                    'direction' => in_array($row['direction'] ?? 'outbound', ['outbound', 'return'], true) ? ($row['direction'] ?: 'outbound') : 'outbound',
                    'departure_time' => strlen($dep) === 5 ? $dep.':00' : $dep,
                    'arrival_time' => ! empty($row['arrival_time']) ? (strlen($row['arrival_time']) === 5 ? $row['arrival_time'].':00' : $row['arrival_time']) : null,
                    'days_of_week' => $days,
                    'is_holiday_schedule' => strtolower($row['is_holiday_schedule'] ?? 'false') === 'true',
                    'is_active' => strtolower($row['is_active'] ?? 'true') !== 'false',
                    'is_demo' => false,
                    'notes' => $row['notes'] ?: null,
                ]);
            }
            $imported++;
        }

        return ['entity' => 'schedules', 'dry_run' => $dryRun, 'imported_count' => $imported, 'errors' => $errors, 'warnings' => $warnings];
    }
}
