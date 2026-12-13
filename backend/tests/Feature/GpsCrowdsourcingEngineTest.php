<?php

namespace Tests\Feature;

use App\Models\Bus;
use App\Models\GpsVerificationResult;
use App\Models\Route;
use App\Models\RouteStop;
use App\Models\Stop;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GpsCrowdsourcingEngineTest extends TestCase
{
    use RefreshDatabase;

    private Bus $bus;
    private Route $route;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        $s1 = Stop::create(['code' => 'S1', 'name' => 'Mirpur 10', 'latitude' => 23.806924, 'longitude' => 90.368698]);
        $s2 = Stop::create(['code' => 'S2', 'name' => 'DSC Gate', 'latitude' => 23.876895, 'longitude' => 90.320159]);

        $this->route = Route::create([
            'code' => 'R1',
            'name' => 'Mirpur to DSC',
            'slug' => 'r1-mirpur-to-dsc',
            'origin_name' => 'Mirpur 10',
            'destination_name' => 'DSC Gate',
            'color_hex' => '#2563EB',
            'distance_km' => 10.0,
            'estimated_duration_min' => 30,
            'geometry_geojson' => [
                'type' => 'LineString',
                'coordinates' => [
                    [90.368698, 23.806924],
                    [90.320159, 23.876895],
                ],
            ],
        ]);

        RouteStop::create(['route_id' => $this->route->id, 'stop_id' => $s1->id, 'stop_order' => 1, 'direction' => 'outbound', 'distance_from_start_km' => 0]);
        RouteStop::create(['route_id' => $this->route->id, 'stop_id' => $s2->id, 'stop_order' => 2, 'direction' => 'outbound', 'distance_from_start_km' => 10.0]);

        $this->bus = Bus::create([
            'bus_number' => 'BUS-01',
            'registration_number' => 'REG-001',
            'operational_status' => 'active',
        ]);
        $this->bus->routes()->attach($this->route->id, ['is_primary' => true]);
    }

    private function createStudent(): User
    {
        $u = User::factory()->create(['status' => 'active']);
        $u->assignRole('student');

        return $u;
    }

    public function test_session_requires_explicit_consent_and_bus_confirmation(): void
    {
        $student = $this->createStudent();

        $this->actingAs($student, 'sanctum')->postJson('/api/gps/start-session', [
            'bus_id' => $this->bus->id,
            'confirmed_on_bus' => false,
            'privacy_consent_accepted' => true,
        ])->assertStatus(422);
    }

    public function test_same_device_multiple_reports_do_not_inflate_contributor_count(): void
    {
        $student = $this->createStudent();

        $sessionId = $this->actingAs($student, 'sanctum')->postJson('/api/gps/start-session', [
            'bus_id' => $this->bus->id,
            'confirmed_on_bus' => true,
            'privacy_consent_accepted' => true,
            'device_fingerprint' => 'device-alpha',
        ])->assertCreated()->json('data.session.id');

        // Send 3 reports from the exact same device along the route
        for ($i = 0; $i < 3; $i++) {
            $res = $this->actingAs($student, 'sanctum')->postJson('/api/gps/contribute', [
                'contribution_id' => $sessionId,
                'bus_id' => $this->bus->id,
                'latitude' => 23.8200 + ($i * 0.0002),
                'longitude' => 90.3596 - ($i * 0.0001),
                'accuracy' => 12,
                'speed' => 28,
                'heading' => 328,
            ])->assertOk();
        }

        $res->assertJsonPath('data.bus_live_status.tracking_status', 'live')
            ->assertJsonPath('data.bus_live_status.active_contributors_count', 1);

        $this->assertLessThanOrEqual(76.0, $res->json('data.bus_live_status.confidence_score'));

        // Public live endpoint must NOT leak student ID, email, or device hash
        $publicLive = $this->getJson("/api/buses/{$this->bus->id}/live")->assertOk();
        $json = $publicLive->getContent();
        $this->assertStringNotContainsString($student->email, $json);
        $this->assertStringNotContainsString('device-alpha', $json);
    }

    public function test_multiple_independent_contributors_increase_confidence_and_filter_outlier(): void
    {
        $s1 = $this->createStudent();
        $s2 = $this->createStudent();
        $s3 = $this->createStudent();

        $students = [$s1, $s2, $s3];
        $sessions = [];
        foreach ($students as $i => $st) {
            $sessions[$i] = $this->actingAs($st, 'sanctum')->postJson('/api/gps/start-session', [
                'bus_id' => $this->bus->id,
                'confirmed_on_bus' => true,
                'privacy_consent_accepted' => true,
                'device_fingerprint' => "dev-{$i}",
            ])->assertCreated()->json('data.session.id');
        }

        // Student 1 & 2 agree near midpoint of route (23.8419, 90.3444)
        $this->actingAs($s1, 'sanctum')->postJson('/api/gps/contribute', [
            'contribution_id' => $sessions[0],
            'bus_id' => $this->bus->id,
            'latitude' => 23.8419,
            'longitude' => 90.3444,
            'accuracy' => 10,
            'speed' => 30,
        ])->assertOk();

        $twoRes = $this->actingAs($s2, 'sanctum')->postJson('/api/gps/contribute', [
            'contribution_id' => $sessions[1],
            'bus_id' => $this->bus->id,
            'latitude' => 23.8420,
            'longitude' => 90.3443,
            'accuracy' => 12,
            'speed' => 31,
        ])->assertOk();

        $twoRes->assertJsonPath('data.bus_live_status.active_contributors_count', 2);
        $this->assertGreaterThan(76.0, $twoRes->json('data.bus_live_status.confidence_score'));

        // Student 3 sends an outlier 2 km further along the route
        $threeRes = $this->actingAs($s3, 'sanctum')->postJson('/api/gps/contribute', [
            'contribution_id' => $sessions[2],
            'bus_id' => $this->bus->id,
            'latitude' => 23.8600,
            'longitude' => 90.3318,
            'accuracy' => 15,
            'speed' => 30,
        ])->assertOk();

        $this->assertTrue(GpsVerificationResult::where('is_outlier', true)->exists());
        $threeRes->assertJsonPath('data.bus_live_status.active_contributors_count', 2);
    }

    public function test_teleportation_spoof_is_flagged_suspicious(): void
    {
        $student = $this->createStudent();

        $sessionId = $this->actingAs($student, 'sanctum')->postJson('/api/gps/start-session', [
            'bus_id' => $this->bus->id,
            'confirmed_on_bus' => true,
            'privacy_consent_accepted' => true,
            'device_fingerprint' => 'spoofer-dev',
        ])->assertCreated()->json('data.session.id');

        // First valid report at start of route
        $this->actingAs($student, 'sanctum')->postJson('/api/gps/contribute', [
            'contribution_id' => $sessionId,
            'bus_id' => $this->bus->id,
            'latitude' => 23.806924,
            'longitude' => 90.368698,
            'accuracy' => 10,
            'timestamp' => now()->subSeconds(5)->toIso8601String(),
        ])->assertOk();

        // 5 seconds later, jumps 9 km to end of route (~6480 km/h)
        $spoof = $this->actingAs($student, 'sanctum')->postJson('/api/gps/contribute', [
            'contribution_id' => $sessionId,
            'bus_id' => $this->bus->id,
            'latitude' => 23.876895,
            'longitude' => 90.320159,
            'accuracy' => 10,
            'timestamp' => now()->toIso8601String(),
        ])->assertOk();

        $spoof->assertJsonPath('data.verification.is_valid', false)
            ->assertJsonPath('data.verification.is_suspicious', true);
    }
}
