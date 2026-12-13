<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityAndPrivacyAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_unauthenticated_requests_to_protected_endpoints_return_401(): void
    {
        $this->getJson('/api/auth/me')->assertUnauthorized();
        $this->postJson('/api/gps/start-session', [])->assertUnauthorized();
        $this->getJson('/api/favourites')->assertUnauthorized();
        $this->getJson('/api/notifications')->assertUnauthorized();
        $this->getJson('/api/admin/dashboard')->assertUnauthorized();
    }

    public function test_transport_admin_cannot_promote_user_to_super_admin(): void
    {
        $transportAdmin = User::where('email', 'admin@demo.utransit.edu')->firstOrFail();
        $student = User::where('email', 'student@demo.utransit.edu')->firstOrFail();

        $this->actingAs($transportAdmin, 'sanctum')
            ->patchJson("/api/admin/users/{$student->id}", [
                'roles' => ['super_admin'],
            ])
            ->assertForbidden();
    }

    public function test_prune_gps_command_executes_cleanly(): void
    {
        $this->artisan('utransit:prune-gps')->assertExitCode(0);
    }
}
