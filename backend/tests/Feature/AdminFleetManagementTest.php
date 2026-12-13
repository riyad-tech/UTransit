<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminFleetManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        $this->admin = User::factory()->create(['status' => 'active']);
        $this->admin->assignRole('transport_admin');

        $this->student = User::factory()->create(['status' => 'active']);
        $this->student->assignRole('student');
    }

    public function test_student_cannot_access_admin_endpoints(): void
    {
        $this->actingAs($this->student, 'sanctum')
            ->getJson('/api/admin/dashboard')
            ->assertForbidden();

        $this->actingAs($this->student, 'sanctum')
            ->postJson('/api/admin/buses', [
                'bus_number' => 'B-99',
                'registration_number' => 'REG-99',
            ])->assertForbidden();
    }

    public function test_transport_admin_can_crud_stops_routes_buses_schedules_and_trips(): void
    {
        $s1 = $this->actingAs($this->admin, 'sanctum')->postJson('/api/admin/stops', [
            'code' => 'STP-1',
            'name' => 'Test Stop A',
            'latitude' => 23.8069,
            'longitude' => 90.3687,
        ])->assertCreated()->json('data.id');

        $s2 = $this->actingAs($this->admin, 'sanctum')->postJson('/api/admin/stops', [
            'code' => 'STP-2',
            'name' => 'Test Stop B',
            'latitude' => 23.8768,
            'longitude' => 90.3201,
        ])->assertCreated()->json('data.id');

        $routeId = $this->actingAs($this->admin, 'sanctum')->postJson('/api/admin/routes', [
            'code' => 'TST-R1',
            'name' => 'Test Route 1',
            'origin_name' => 'Test Stop A',
            'destination_name' => 'Test Stop B',
            'color_hex' => '#2563EB',
            'stops' => [
                ['stop_id' => $s1, 'stop_order' => 1, 'direction' => 'outbound', 'distance_from_start_km' => 0, 'estimated_minutes_from_start' => 0],
                ['stop_id' => $s2, 'stop_order' => 2, 'direction' => 'outbound', 'distance_from_start_km' => 10.5, 'estimated_minutes_from_start' => 30],
            ],
        ])->assertCreated()->json('data.id');

        $busId = $this->actingAs($this->admin, 'sanctum')->postJson('/api/admin/buses', [
            'bus_number' => 'TST-BUS-01',
            'registration_number' => 'TST-REG-01',
            'capacity' => 50,
            'route_ids' => [$routeId],
        ])->assertCreated()->json('data.id');

        $this->actingAs($this->admin, 'sanctum')->postJson('/api/admin/schedules', [
            'route_id' => $routeId,
            'bus_id' => $busId,
            'direction' => 'outbound',
            'departure_time' => '08:00',
        ])->assertCreated();

        $tripId = $this->actingAs($this->admin, 'sanctum')->postJson('/api/admin/trips', [
            'bus_id' => $busId,
            'route_id' => $routeId,
        ])->assertCreated()->json('data.id');

        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/admin/trips/{$tripId}/end")
            ->assertOk()
            ->assertJsonPath('data.status', 'completed');

        // Public search finds bus by stop name
        $this->getJson('/api/buses?q=Test Stop A')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        // Dashboard KPIs
        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.kpis.total_buses', 1)
            ->assertJsonPath('data.kpis.active_routes', 1);
    }
}
