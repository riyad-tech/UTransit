<?php

namespace App\Console\Commands;

use App\Models\Bus;
use App\Models\GpsContribution;
use App\Models\GpsReport;
use App\Models\LiveBusPosition;
use App\Services\BusPositionAggregatorService;
use Illuminate\Console\Command;

class PruneExpiredGpsData extends Command
{
    protected $signature = 'utransit:prune-gps';

    protected $description = 'Prune raw GPS reports past retention policy and refresh stale live bus statuses.';

    public function handle(BusPositionAggregatorService $aggregator): int
    {
        $retentionDays = (int) config('utransit.gps.raw_report_retention_days', 14);
        $deleted = GpsReport::where('received_at', '<', now()->subDays($retentionDays))->delete();

        // Auto-stop abandoned contribution sessions with no report for 20 minutes
        $autoStopped = GpsContribution::where('status', 'active')
            ->where(function ($q): void {
                $q->where('last_report_at', '<', now()->subMinutes(20))
                    ->orWhere(fn ($sq) => $sq->whereNull('last_report_at')->where('started_at', '<', now()->subMinutes(20)));
            })
            ->update([
                'status' => 'auto_stopped',
                'stopped_at' => now(),
                'stop_reason' => 'inactivity_timeout',
            ]);

        // Refresh stale LIVE or ESTIMATED buses
        $staleBusIds = LiveBusPosition::whereIn('tracking_status', ['live', 'estimated'])
            ->where('last_gps_at', '<', now()->subSeconds(config('utransit.gps.live_freshness_seconds')))
            ->pluck('bus_id');

        foreach (Bus::whereIn('id', $staleBusIds)->get() as $bus) {
            $aggregator->recalculateForBus($bus);
        }

        $this->info("Pruned {$deleted} expired raw GPS reports, auto-stopped {$autoStopped} inactive sessions, refreshed {$staleBusIds->count()} stale buses.");

        return self::SUCCESS;
    }
}
