<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\Bus;
use App\Models\GpsReport;
use App\Models\GpsVerificationResult;
use App\Models\Route;
use App\Models\Trip;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportExportController extends Controller
{
    use ApiResponse;

    public function analytics(Request $request): JsonResponse
    {
        $period = $request->query('period', 'weekly');
        $since = match ($period) {
            'daily' => now()->subDay(),
            'monthly' => now()->subDays(30),
            default => now()->subDays(7),
        };

        $trips = Trip::where('created_at', '>=', $since)->get();
        $totalGps = GpsReport::where('received_at', '>=', $since)->count();
        $validGps = GpsVerificationResult::where('verified_at', '>=', $since)->where('is_valid', true)->count();
        $suspiciousGps = GpsVerificationResult::where('verified_at', '>=', $since)->where('is_suspicious', true)->count();

        $routeDelays = Trip::query()
            ->where('created_at', '>=', $since)
            ->selectRaw('route_id, AVG(delay_minutes) as avg_delay')
            ->groupBy('route_id')
            ->pluck('avg_delay', 'route_id');

        $routePerformance = Route::withCount(['trips' => fn ($q) => $q->where('created_at', '>=', $since)])
            ->get()
            ->map(fn (Route $r) => [
                'route_code' => $r->code,
                'route_name' => $r->name,
                'trips_count' => $r->trips_count,
                'avg_delay_minutes' => round((float) ($routeDelays[$r->id] ?? 0), 1),
            ]);

        $busUtilization = Bus::withCount(['trips' => fn ($q) => $q->where('created_at', '>=', $since)])
            ->get()
            ->map(fn (Bus $b) => [
                'bus_number' => $b->bus_number,
                'operational_status' => $b->operational_status,
                'trips_count' => $b->trips_count,
                'capacity' => $b->capacity,
            ]);

        return $this->success([
            'period' => $period,
            'since' => $since->toIso8601String(),
            'summary' => [
                'total_trips' => $trips->count(),
                'completed_trips' => $trips->where('status', 'completed')->count(),
                'average_delay_minutes' => round((float) ($trips->avg('delay_minutes') ?? 0), 1),
                'total_gps_reports' => $totalGps,
                'valid_gps_reports' => $validGps,
                'suspicious_gps_reports' => $suspiciousGps,
            ],
            'route_performance' => $routePerformance,
            'bus_utilization' => $busUtilization,
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $period = $request->query('period', 'weekly');
        $since = match ($period) {
            'daily' => now()->subDay(),
            'monthly' => now()->subDays(30),
            default => now()->subDays(7),
        };

        $filename = "utransit-transport-report-{$period}-".now()->format('Ymd').'.csv';

        return response()->streamDownload(function () use ($since): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Trip ID', 'Bus Number', 'Route Code', 'Route Name', 'Direction', 'Status', 'Delay (min)', 'Started At', 'Ended At']);

            Trip::with(['bus:id,bus_number', 'route:id,code,name'])
                ->where('created_at', '>=', $since)
                ->orderByDesc('created_at')
                ->chunk(200, function ($trips) use ($out): void {
                    foreach ($trips as $t) {
                        fputcsv($out, [
                            $t->id,
                            $t->bus?->bus_number,
                            $t->route?->code,
                            $t->route?->name,
                            $t->direction,
                            $t->status,
                            $t->delay_minutes,
                            $t->started_at?->toIso8601String(),
                            $t->ended_at?->toIso8601String(),
                        ]);
                    }
                });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }
}
