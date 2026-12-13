<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Bus;
use App\Models\GpsContribution;
use App\Models\GpsVerificationResult;
use App\Models\LiveBusPosition;
use App\Models\Role;
use App\Models\Route;
use App\Models\Trip;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminDashboardController extends Controller
{
    use ApiResponse;

    public function overview(): JsonResponse
    {
        $totalUsers = User::count();
        $activeUsers = User::where('last_active_at', '>=', now()->subDay())->count();
        $totalBuses = Bus::count();
        $liveBuses = LiveBusPosition::where('tracking_status', 'live')->count();
        $estimatedBuses = LiveBusPosition::where('tracking_status', 'estimated')->count();
        $offlineBuses = max(0, $totalBuses - $liveBuses - $estimatedBuses);
        $activeRoutes = Route::where('is_active', true)->count();
        $activeContributors = GpsContribution::where('status', 'active')->count();
        $activeTrips = Trip::where('status', 'in_progress')->count();
        $avgDelay = round((float) (LiveBusPosition::whereIn('tracking_status', ['live', 'estimated'])->avg('delay_minutes') ?? 0), 1);

        $recentVerifications = GpsVerificationResult::where('verified_at', '>=', now()->subHours(6));
        $totalRecent = (clone $recentVerifications)->count();
        $validRecent = (clone $recentVerifications)->where('is_valid', true)->count();
        $suspiciousRecent = (clone $recentVerifications)->where('is_suspicious', true)->count();
        $gpsHealthPercent = $totalRecent > 0 ? round(($validRecent / $totalRecent) * 100, 1) : 100.0;

        return $this->success([
            'kpis' => [
                'total_users' => $totalUsers,
                'active_users_24h' => $activeUsers,
                'total_buses' => $totalBuses,
                'live_buses' => $liveBuses,
                'estimated_buses' => $estimatedBuses,
                'offline_buses' => $offlineBuses,
                'active_routes' => $activeRoutes,
                'active_gps_contributors' => $activeContributors,
                'active_trips' => $activeTrips,
                'average_delay_minutes' => $avgDelay,
                'gps_health_percent' => $gpsHealthPercent,
                'suspicious_reports_6h' => $suspiciousRecent,
            ],
            'demo_data_present' => Bus::where('is_demo', true)->exists(),
        ]);
    }

    public function gpsMonitoring(): JsonResponse
    {
        $positions = LiveBusPosition::query()
            ->with(['bus:id,bus_number,name,operational_status,is_demo', 'route:id,code,name,color_hex', 'nextStop:id,code,name'])
            ->orderByDesc('confidence_score')
            ->get();

        $suspiciousReports = GpsVerificationResult::query()
            ->with(['bus:id,bus_number,name'])
            ->where(fn ($q) => $q->where('is_suspicious', true)->orWhere('is_outlier', true))
            ->latest('verified_at')
            ->limit(30)
            ->get()
            ->map(fn (GpsVerificationResult $v) => [
                'id' => $v->id,
                'bus' => $v->bus,
                'is_suspicious' => $v->is_suspicious,
                'is_outlier' => $v->is_outlier,
                'distance_to_route_meters' => $v->distance_to_route_meters,
                'computed_speed_kmh' => $v->computed_speed_kmh,
                'overall_report_score' => $v->overall_report_score,
                'rejection_reasons' => $v->rejection_reasons,
                'verified_at' => $v->verified_at?->toIso8601String(),
            ]);

        return $this->success([
            'bus_positions' => $positions,
            'suspicious_reports' => $suspiciousReports,
        ]);
    }

    public function users(Request $request): JsonResponse
    {
        $query = User::query()->with(['roles:id,name,display_name', 'student']);

        if ($search = trim((string) $request->query('q', ''))) {
            $like = '%'.strtolower($search).'%';
            $query->where(function ($q) use ($like): void {
                $q->whereRaw('LOWER(name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(email) LIKE ?', [$like]);
            });
        }

        if ($role = $request->query('role')) {
            $query->whereHas('roles', fn ($q) => $q->where('name', $role));
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $users = $query->latest()->limit(100)->get();

        return $this->success([
            'users' => $users,
            'available_roles' => Role::all(['id', 'name', 'display_name']),
        ]);
    }

    public function updateUser(Request $request, User $user): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['sometimes', 'string', Rule::in(['active', 'suspended', 'pending'])],
            'is_verified' => ['sometimes', 'boolean'],
            'roles' => ['sometimes', 'array', 'min:1'],
            'roles.*' => ['string', 'exists:roles,name'],
        ]);

        // Prevent transport_admin from modifying a super_admin account
        if ($user->hasRole('super_admin') && ! $request->user()->hasRole('super_admin')) {
            return $this->error('Only a Super Administrator can modify a Super Administrator account.', 403);
        }

        // Only super_admin may assign super_admin or transport_admin roles
        if (! empty($validated['roles']) && ! $request->user()->hasRole('super_admin')) {
            if (array_intersect($validated['roles'], ['super_admin', 'transport_admin'])) {
                return $this->error('Only a Super Administrator can assign administrative roles.', 403);
            }
        }

        $old = [
            'status' => $user->status,
            'is_verified' => $user->is_verified,
            'roles' => $user->roles()->pluck('name')->all(),
        ];

        $user->fill(collect($validated)->except('roles')->all())->save();

        // Immediately revoke active API tokens when suspending a user
        if (($validated['status'] ?? null) === 'suspended') {
            $user->tokens()->delete();
        }

        if (! empty($validated['roles'])) {
            $roleIds = Role::whereIn('name', $validated['roles'])->pluck('id')->all();
            $user->roles()->sync($roleIds);
        }

        AuditService::log('admin.user.updated', $request->user(), User::class, $user->id, $old, [
            'status' => $user->status,
            'is_verified' => $user->is_verified,
            'roles' => $user->roles()->pluck('name')->all(),
        ], $request);

        return $this->success($user->load('roles', 'student'), 'User updated successfully.');
    }

    public function auditLogs(): JsonResponse
    {
        $logs = AuditLog::with('user:id,name,email')
            ->latest('created_at')
            ->limit(100)
            ->get();

        return $this->success($logs);
    }
}
