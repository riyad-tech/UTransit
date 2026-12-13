<?php

namespace Tests\Feature;

use App\Events\BusPositionUpdated;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class Phase9RealDataAndE2eTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_complete_12_step_local_end_to_end_workflow(): void
    {
        Event::fake([BusPositionUpdated::class]);

        // Step 1: Student registration and login
        $reg1 = $this->postJson('/api/auth/register', [
            'name' => 'E2E Student One',
            'email' => 'e2e.student1@test.diu.edu',
            'password' => 'StrongPass123',
            'password_confirmation' => 'StrongPass123',
            'role' => 'student',
            'student_id_number' => 'E2E-001',
        ])->assertCreated();
        $student1Token = $reg1->json('data.token');

        $reg2 = $this->postJson('/api/auth/register', [
            'name' => 'E2E Student Two',
            'email' => 'e2e.student2@test.diu.edu',
            'password' => 'StrongPass123',
            'password_confirmation' => 'StrongPass123',
            'role' => 'student',
            'student_id_number' => 'E2E-002',
        ])->assertCreated();
        $student2Token = $reg2->json('data.token');

        // Step 2: Admin login and permissions check
        $adminLogin = $this->postJson('/api/auth/login', [
            'email' => 'admin@demo.utransit.edu',
            'password' => 'DemoPass123!',
        ])->assertOk();
        $adminToken = $adminLogin->json('data.token');

        // Student blocked from admin endpoints
        $this->withToken($student1Token)->getJson('/api/admin/data-health')->assertForbidden();

        // Step 3 & 4: Admin creates REAL stops, route, bus assigned to route, and schedule
        $this->app['auth']->forgetGuards();
        $stopA = $this->withToken($adminToken)->postJson('/api/admin/stops', [
            'code' => 'E2E-A',
            'name' => 'E2E Origin Stop',
            'latitude' => 23.810000,
            'longitude' => 90.365000,
            'is_demo' => false,
        ])->assertCreated()->json('data.id');

        $stopB = $this->withToken($adminToken)->postJson('/api/admin/stops', [
            'code' => 'E2E-B',
            'name' => 'E2E Campus Stop',
            'latitude' => 23.876895,
            'longitude' => 90.320159,
            'is_campus_stop' => true,
            'is_demo' => false,
        ])->assertCreated()->json('data.id');

        $routeId = $this->withToken($adminToken)->postJson('/api/admin/routes', [
            'code' => 'E2E-R1',
            'name' => 'E2E Real Test Corridor',
            'origin_name' => 'E2E Origin Stop',
            'destination_name' => 'E2E Campus Stop',
            'color_hex' => '#2563EB',
            'distance_km' => 11.2,
            'estimated_duration_min' => 35,
            'is_demo' => false,
            'stops' => [
                ['stop_id' => $stopA, 'stop_order' => 1, 'direction' => 'outbound', 'distance_from_start_km' => 0, 'estimated_minutes_from_start' => 0],
                ['stop_id' => $stopB, 'stop_order' => 2, 'direction' => 'outbound', 'distance_from_start_km' => 11.2, 'estimated_minutes_from_start' => 35],
            ],
        ])->assertCreated()->json('data.id');

        $busId = $this->withToken($adminToken)->postJson('/api/admin/buses', [
            'bus_number' => 'E2E-REAL-01',
            'registration_number' => 'E2E-REG-1001',
            'capacity' => 52,
            'route_ids' => [$routeId],
            'is_demo' => false,
        ])->assertCreated()->json('data.id');

        $this->withToken($adminToken)->postJson('/api/admin/schedules', [
            'route_id' => $routeId,
            'bus_id' => $busId,
            'direction' => 'outbound',
            'departure_time' => '07:45',
            'arrival_time' => '08:20',
        ])->assertCreated();

        // Confirm DEMO vs REAL separation (?include_demo=false returns ONLY the REAL bus)
        $realMap = $this->getJson('/api/live/map?include_demo=false')->assertOk();
        $realMap->assertJsonPath('data.summary.real_buses_count', 1)
            ->assertJsonPath('data.summary.demo_buses_count', 0);

        // Step 5 & 6: Two students start GPS contributions and submit coordinates
        $this->app['auth']->forgetGuards();
        $s1Session = $this->withToken($student1Token)->postJson('/api/gps/start-session', [
            'bus_id' => $busId,
            'confirmed_on_bus' => true,
            'privacy_consent_accepted' => true,
            'device_fingerprint' => 'e2e-phone-1',
        ])->assertCreated()->json('data.session.id');

        $fix1 = $this->withToken($student1Token)->postJson('/api/gps/contribute', [
            'contribution_id' => $s1Session,
            'bus_id' => $busId,
            'latitude' => 23.8434,
            'longitude' => 90.3426,
            'accuracy' => 12,
            'speed' => 30,
        ])->assertOk();
        $fix1->assertJsonPath('data.verification.is_valid', true);

        $this->app['auth']->forgetGuards();
        $s2Session = $this->withToken($student2Token)->postJson('/api/gps/start-session', [
            'bus_id' => $busId,
            'confirmed_on_bus' => true,
            'privacy_consent_accepted' => true,
            'device_fingerprint' => 'e2e-phone-2',
        ])->assertCreated()->json('data.session.id');

        // Step 7, 8, 9, 10: Verify, aggregate 2 contributors, update live position & broadcast Reverb
        $fix2 = $this->withToken($student2Token)->postJson('/api/gps/contribute', [
            'contribution_id' => $s2Session,
            'bus_id' => $busId,
            'latitude' => 23.8435,
            'longitude' => 90.3425,
            'accuracy' => 10,
            'speed' => 32,
        ])->assertOk();

        $fix2->assertJsonPath('data.bus_live_status.tracking_status', 'live')
            ->assertJsonPath('data.bus_live_status.active_contributors_count', 2);
        $this->assertGreaterThan(76.0, $fix2->json('data.bus_live_status.confidence_score'));
        Event::assertDispatched(BusPositionUpdated::class);

        // Step 11: Stop GPS contribution
        $this->withToken($student2Token)->postJson('/api/gps/stop-session', [
            'contribution_id' => $s2Session,
        ])->assertOk();

        // Step 12: Verify privacy & access restrictions on live map
        $liveJson = $this->getJson("/api/buses/{$busId}/live")->assertOk()->getContent();
        $this->assertStringNotContainsString('e2e.student1@test.diu.edu', $liveJson);
        $this->assertStringNotContainsString('e2e-phone-1', $liveJson);
        $this->assertStringNotContainsString('raw_latitude', $liveJson);
    }

    public function test_csv_import_validation_duplicate_bus_invalid_coords_and_demo_purge(): void
    {
        $admin = User::where('email', 'admin@demo.utransit.edu')->firstOrFail();

        // Invalid coordinates rejected in dry-run
        $badStopsCsv = "code,name,landmark,latitude,longitude,is_campus_stop,is_active\nBAD-1,Bad Stop,Nowhere,199.5,90.3,false,true\nGOOD-1,Good Stop,Gate,23.8768,90.3201,true,true";
        $dryStop = $this->actingAs($admin, 'sanctum')->postJson('/api/admin/import/stops', [
            'csv' => $badStopsCsv,
            'dry_run' => true,
        ])->assertOk();
        $dryStop->assertJsonPath('data.imported_count', 1);
        $this->assertNotEmpty($dryStop->json('data.errors'));

        // Import valid stop & route, then duplicate bus detection
        $this->actingAs($admin, 'sanctum')->postJson('/api/admin/import/stops', [
            'csv' => "code,name,landmark,latitude,longitude,is_campus_stop,is_active\nIMP-S1,Stop 1,L1,23.8100,90.3650,false,true\nIMP-S2,Stop 2,L2,23.8768,90.3201,true,true",
        ])->assertOk()->assertJsonPath('data.imported_count', 2);

        $this->actingAs($admin, 'sanctum')->postJson('/api/admin/import/routes', [
            'csv' => "code,name,origin_name,destination_name,color_hex,distance_km,estimated_duration_min,description,is_active\nIMP-R1,Imported Route,Stop 1,Stop 2,#0D9488,12,35,Desc,true",
        ])->assertOk()->assertJsonPath('data.imported_count', 1);

        $this->actingAs($admin, 'sanctum')->postJson('/api/admin/import/buses', [
            'csv' => "bus_number,registration_number,name,bus_type,capacity,operational_status,primary_route_code,notes\nIMP-B1,IMP-REG-1,Bus 1,standard,50,active,IMP-R1,Note\nIMP-B1,IMP-REG-2,Dup Bus,standard,50,active,IMP-R1,Dup",
        ])->assertOk()
            ->assertJsonPath('data.imported_count', 1)
            ->assertJsonCount(1, 'data.errors');

        // Data health reports missing schedule warning for IMP-R1
        $health = $this->actingAs($admin, 'sanctum')->getJson('/api/admin/data-health')->assertOk();
        $this->assertNotEmpty($health->json('data.warnings.routes_missing_schedules'));

        // Purge demo data preserves REAL imported records
        $this->actingAs($admin, 'sanctum')->deleteJson('/api/admin/demo-data', ['confirm' => true])->assertOk();
        $afterHealth = $this->actingAs($admin, 'sanctum')->getJson('/api/admin/data-health')->assertOk();
        $afterHealth->assertJsonPath('data.counts.demo.buses', 0)
            ->assertJsonPath('data.counts.real.buses', 1);
    }
}
