<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    use ApiResponse;

    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:160', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
            'phone' => ['nullable', 'string', 'max:30'],
            'role' => ['sometimes', 'string', Rule::in(['student', 'teacher', 'staff', 'passenger'])],
            'student_id_number' => ['nullable', 'string', 'max:50', 'unique:students,student_id_number'],
            'department' => ['nullable', 'string', 'max:120'],
            'batch' => ['nullable', 'string', 'max:40'],
            'campus' => ['nullable', 'string', 'max:120'],
        ]);

        $roleName = $validated['role'] ?? 'student';

        $user = DB::transaction(function () use ($validated, $roleName): User {
            $user = User::create([
                'name' => $validated['name'],
                'email' => strtolower($validated['email']),
                'password' => $validated['password'],
                'phone' => $validated['phone'] ?? null,
                'status' => 'active',
                'is_verified' => false,
                'last_active_at' => now(),
            ]);

            $user->assignRole($roleName);

            if ($roleName === 'student') {
                Student::create([
                    'user_id' => $user->id,
                    'student_id_number' => $validated['student_id_number'] ?? null,
                    'department' => $validated['department'] ?? null,
                    'batch' => $validated['batch'] ?? null,
                    'campus' => $validated['campus'] ?? 'Daffodil Smart City (DSC)',
                ]);
            }

            return $user;
        });

        $token = $user->createToken('utransit-auth')->plainTextToken;
        $user->load(['roles.permissions', 'student']);

        AuditService::log('auth.register', $user, User::class, $user->id, null, [
            'role' => $roleName,
        ], $request);

        return $this->success([
            'user' => $this->formatUser($user),
            'token' => $token,
            'token_type' => 'Bearer',
        ], 'Account created successfully.', 201);
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $user = User::where('email', strtolower($validated['email']))->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            return $this->error('Invalid email or password.', 401);
        }

        if ($user->status === 'suspended') {
            return $this->error('Your account has been suspended. Please contact DIU Transport Administration.', 403);
        }

        $user->forceFill(['last_active_at' => now()])->save();
        $token = $user->createToken($validated['device_name'] ?? 'utransit-web')->plainTextToken;
        $user->load(['roles.permissions', 'student']);

        AuditService::log('auth.login', $user, User::class, $user->id, null, [
            'device_name' => $validated['device_name'] ?? 'utransit-web',
        ], $request);

        return $this->success([
            'user' => $this->formatUser($user),
            'token' => $token,
            'token_type' => 'Bearer',
        ], 'Signed in successfully.');
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $user?->currentAccessToken()?->delete();

        AuditService::log('auth.logout', $user, User::class, $user?->id, null, null, $request);

        return $this->success(null, 'Signed out successfully.');
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load(['roles.permissions', 'student']);

        return $this->success([
            'user' => $this->formatUser($user),
        ]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'department' => ['nullable', 'string', 'max:120'],
            'batch' => ['nullable', 'string', 'max:40'],
            'campus' => ['nullable', 'string', 'max:120'],
            'emergency_contact' => ['nullable', 'string', 'max:40'],
        ]);

        $user->fill(array_intersect_key($validated, array_flip(['name', 'phone'])))->save();

        if ($user->student) {
            $user->student->fill(array_intersect_key(
                $validated,
                array_flip(['department', 'batch', 'campus', 'emergency_contact'])
            ))->save();
        }

        $user->load(['roles.permissions', 'student']);

        return $this->success([
            'user' => $this->formatUser($user),
        ], 'Profile updated successfully.');
    }

    public function updateFcmToken(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'fcm_token' => ['required', 'string', 'max:512'],
        ]);

        $request->user()->forceFill(['fcm_token' => $validated['fcm_token']])->save();

        return $this->success(null, 'Notification token registered.');
    }

    private function formatUser(User $user): array
    {
        $roles = $user->roles->pluck('name')->values()->all();
        $permissions = $user->roles
            ->flatMap(fn ($role) => $role->permissions->pluck('name'))
            ->unique()
            ->values()
            ->all();

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'avatar_url' => $user->avatar_url,
            'status' => $user->status,
            'is_verified' => $user->is_verified,
            'roles' => $roles,
            'permissions' => $permissions,
            'is_admin' => $user->isAdmin(),
            'last_active_at' => $user->last_active_at?->toIso8601String(),
            'student' => $user->student ? [
                'student_id_number' => $user->student->student_id_number,
                'department' => $user->student->department,
                'batch' => $user->student->batch,
                'campus' => $user->student->campus,
                'gps_contribution_opt_in' => $user->student->gps_contribution_opt_in,
                'trust_score' => $user->student->trust_score,
                'total_contributions' => $user->student->total_contributions,
            ] : null,
        ];
    }
}
