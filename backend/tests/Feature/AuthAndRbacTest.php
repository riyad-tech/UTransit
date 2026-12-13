<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthAndRbacTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_health_endpoint_returns_service_metadata(): void
    {
        $response = $this->getJson('/api/health');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('service', 'UTransit API');
    }

    public function test_student_can_register_login_fetch_profile_and_logout(): void
    {
        $register = $this->postJson('/api/auth/register', [
            'name' => 'Test Student',
            'email' => 'student1@diu.edu.bd',
            'password' => 'StrongPass123',
            'password_confirmation' => 'StrongPass123',
            'role' => 'student',
            'student_id_number' => '221-15-9999',
            'department' => 'CSE',
        ]);

        $register->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.roles.0', 'student')
            ->assertJsonPath('data.user.student.student_id_number', '221-15-9999');

        $token = $register->json('data.token');
        $this->assertNotEmpty($token);

        $me = $this->withToken($token)->getJson('/api/auth/me');
        $me->assertOk()
            ->assertJsonPath('data.user.email', 'student1@diu.edu.bd');

        $logout = $this->withToken($token)->postJson('/api/auth/logout');
        $logout->assertOk();

        // Login with valid credentials
        $login = $this->postJson('/api/auth/login', [
            'email' => 'student1@diu.edu.bd',
            'password' => 'StrongPass123',
        ]);

        $login->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => ['token', 'user']]);
    }

    public function test_registration_cannot_self_assign_admin_role(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'name' => 'Attacker',
            'email' => 'attacker@example.com',
            'password' => 'StrongPass123',
            'password_confirmation' => 'StrongPass123',
            'role' => 'super_admin',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['role']);
    }

    public function test_suspended_user_is_blocked_from_login_and_authenticated_requests(): void
    {
        $user = User::factory()->create([
            'password' => 'StrongPass123',
            'status' => 'suspended',
        ]);
        $user->assignRole('student');

        $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => 'StrongPass123',
        ])->assertForbidden();

        $token = $user->createToken('test')->plainTextToken;
        $this->withToken($token)->getJson('/api/auth/me')->assertForbidden();
    }
}
