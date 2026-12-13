<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\Bus;
use App\Models\GpsContribution;
use App\Models\GpsReport;
use App\Services\AuditService;
use App\Services\BusPositionAggregatorService;
use App\Services\GpsVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class GpsContributionController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly GpsVerificationService $verifier,
        private readonly BusPositionAggregatorService $aggregator,
    ) {}

    public function activeSession(Request $request): JsonResponse
    {
        $session = GpsContribution::with(['bus:id,bus_number,name', 'trip:id,route_id,direction,status'])
            ->where('user_id', $request->user()->id)
            ->where('status', 'active')
            ->latest('started_at')
            ->first();

        return $this->success($session);
    }

    public function startSession(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'bus_id' => ['required', 'integer', 'exists:buses,id'],
            'trip_id' => ['nullable', 'integer', 'exists:trips,id'],
            'confirmed_on_bus' => ['required', 'accepted'],
            'privacy_consent_accepted' => ['required', 'accepted'],
            'platform' => ['sometimes', 'string', Rule::in(['web', 'pwa', 'android', 'ios'])],
            'device_fingerprint' => ['nullable', 'string', 'max:128'],
        ]);

        $user = $request->user();
        $bus = Bus::with('activeTrip')->findOrFail($validated['bus_id']);

        if ($bus->operational_status !== 'active') {
            return $this->error('Cannot start GPS contribution on a bus that is not currently active.', 422);
        }

        // Stop any existing active session for this user
        GpsContribution::where('user_id', $user->id)
            ->where('status', 'active')
            ->update([
                'status' => 'stopped',
                'stopped_at' => now(),
                'stop_reason' => 'replaced_by_new_session',
            ]);

        $deviceHash = hash(
            'sha256',
            ($validated['device_fingerprint'] ?? $request->userAgent() ?? 'unknown').'|'.$user->id.'|'.config('app.key')
        );

        $session = GpsContribution::create([
            'user_id' => $user->id,
            'bus_id' => $bus->id,
            'trip_id' => $validated['trip_id'] ?? $bus->activeTrip?->id,
            'device_hash' => $deviceHash,
            'platform' => $validated['platform'] ?? 'web',
            'status' => 'active',
            'confirmed_on_bus' => true,
            'consent_accepted_at' => now(),
            'started_at' => now(),
        ]);

        if ($user->student) {
            $user->student->update([
                'gps_contribution_opt_in' => true,
                'gps_consent_at' => now(),
            ]);
        }

        AuditService::log('gps.session.started', $user, GpsContribution::class, $session->id, null, [
            'bus_id' => $bus->id,
            'platform' => $session->platform,
        ], $request);

        return $this->success([
            'session' => $session->load('bus:id,bus_number,name', 'trip:id,route_id,status'),
            'privacy_notice' => 'Your personal GPS coordinates are never shared publicly. Only verified aggregate bus-level location is published.',
            'recommended_interval_seconds' => 10,
        ], 'GPS contribution session started.', 201);
    }

    public function contribute(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'contribution_id' => ['nullable', 'integer', 'exists:gps_contributions,id'],
            'bus_id' => ['required', 'integer', 'exists:buses,id'],
            'trip_id' => ['nullable', 'integer', 'exists:trips,id'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['required', 'numeric', 'min:0', 'max:5000'],
            'speed' => ['nullable', 'numeric', 'min:0', 'max:300'],
            'heading' => ['nullable', 'numeric', 'min:0', 'max:360'],
            'battery_level' => ['nullable', 'integer', 'min:0', 'max:100'],
            'timestamp' => ['nullable', 'date'],
        ]);

        $user = $request->user();

        $sessionQuery = GpsContribution::where('user_id', $user->id)
            ->where('bus_id', $validated['bus_id'])
            ->where('status', 'active');

        if (! empty($validated['contribution_id'])) {
            $sessionQuery->where('id', $validated['contribution_id']);
        }

        $session = $sessionQuery->latest('started_at')->first();

        if (! $session) {
            return $this->error('No active GPS contribution session found for this bus. Please start a session with explicit consent first.', 409);
        }

        $bus = Bus::with(['activeTrip.route.stops', 'routes.stops'])->findOrFail($validated['bus_id']);
        $route = $bus->activeTrip?->route ?? $bus->routes->first();

        $reportedAt = ! empty($validated['timestamp']) ? Carbon::parse($validated['timestamp']) : now();

        $report = GpsReport::create([
            'contribution_id' => $session->id,
            'user_id' => $user->id,
            'bus_id' => $bus->id,
            'trip_id' => $validated['trip_id'] ?? $session->trip_id ?? $bus->activeTrip?->id,
            'device_hash' => $session->device_hash,
            'latitude' => $validated['latitude'],
            'longitude' => $validated['longitude'],
            'accuracy_meters' => $validated['accuracy'],
            'speed_kmh' => $validated['speed'] ?? null,
            'heading_deg' => $validated['heading'] ?? null,
            'battery_level' => $validated['battery_level'] ?? null,
            'reported_at' => $reportedAt,
            'received_at' => now(),
            'is_processed' => false,
        ]);

        $session->increment('reports_count');
        $session->forceFill(['last_report_at' => now()])->save();

        if ($user->student) {
            $user->student->increment('total_contributions');
        }

        // Verify report and recalculate aggregate live bus position
        $verification = $this->verifier->verify($report, $route);
        $livePosition = $this->aggregator->recalculateForBus($bus);

        // Adaptive interval recommendation based on speed and battery
        $recommendedInterval = $this->recommendedIntervalSeconds(
            $validated['speed'] ?? $verification->computed_speed_kmh,
            $validated['battery_level'] ?? null
        );

        return $this->success([
            'verification' => [
                'is_valid' => $verification->is_valid,
                'is_suspicious' => $verification->is_suspicious,
                'distance_to_route_meters' => $verification->distance_to_route_meters,
                'overall_report_score' => $verification->overall_report_score,
                'rejection_reasons' => $verification->rejection_reasons,
            ],
            'bus_live_status' => [
                'bus_id' => $livePosition->bus_id,
                'tracking_status' => $livePosition->tracking_status,
                'confidence_score' => $livePosition->confidence_score,
                'active_contributors_count' => $livePosition->active_contributors_count,
                'next_stop_eta_minutes' => $livePosition->next_stop_eta_minutes,
            ],
            'recommended_interval_seconds' => $recommendedInterval,
        ], $verification->is_valid ? 'GPS report verified and aggregated.' : 'GPS report received but did not pass verification.');
    }

    public function stopSession(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'contribution_id' => ['nullable', 'integer', 'exists:gps_contributions,id'],
            'reason' => ['nullable', 'string', 'max:100'],
        ]);

        $query = GpsContribution::where('user_id', $request->user()->id)
            ->where('status', 'active');

        if (! empty($validated['contribution_id'])) {
            $query->where('id', $validated['contribution_id']);
        }

        $sessions = $query->get();

        foreach ($sessions as $session) {
            $session->update([
                'status' => 'stopped',
                'stopped_at' => now(),
                'stop_reason' => $validated['reason'] ?? 'user_stopped',
            ]);
        }

        AuditService::log('gps.session.stopped', $request->user(), null, null, null, [
            'stopped_count' => $sessions->count(),
            'reason' => $validated['reason'] ?? 'user_stopped',
        ], $request);

        return $this->success([
            'stopped_count' => $sessions->count(),
        ], 'Location sharing stopped.');
    }

    private function recommendedIntervalSeconds(?float $speedKmh, ?int $batteryLevel): int
    {
        if ($batteryLevel !== null && $batteryLevel <= 20) {
            return 25;
        }
        if ($speedKmh !== null && $speedKmh <= 3.0) {
            return 20;
        }
        if ($speedKmh !== null && $speedKmh >= 35.0) {
            return 8;
        }

        return 12;
    }
}
