<?php

namespace Tests\Feature;

use App\Events\BusPositionUpdated;
use App\Models\AppNotification;
use App\Models\Bus;
use App\Models\GpsReport;
use App\Models\LiveBusPosition;
use App\Models\LostFoundItem;
use App\Models\Route;
use App\Models\RouteStop;
use App\Models\Stop;
use App\Models\User;
use App\Services\BusPositionAggregatorService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class ProductionReadinessAuditTest extends TestCase
{
    use RefreshDatabase;

    private Bus $bus;
    private Route $route;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        $s1 = Stop::create(['code' => 'AUD-1', 'name' => 'Mirpur 10', 'latitude' => 23.806924, 'longitude' => 90.368698]);
        $s2 = Stop::create(['code' => 'AUD-2', 'name' => 'DSC Gate', 'latitude' => 23.876895, 'longitude' => 90.320159]);

        $this->route = Route::create([
            'code' => 'AUD-R1',
            'name' => 'Audit Corridor',
            'slug' => 'audit-corridor',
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
            'bus_number' => 'AUD-BUS-01',
            'registration_number' => 'AUD-REG-01',
            'operational_status' => 'active',
        ]);
        $this->bus->routes()->attach($this->route->id, ['is_primary' => true]);
    }

    private function makeUser(string $role): User
    {
        $u = User::factory()->create(['status' => 'active']);
        $u->assignRole($role);

        return $u;
    }

    public function test_all_six_roles_have_correct_access_boundaries(): void
    {
        foreach (['student', 'teacher', 'staff', 'passenger'] as $nonAdminRole) {
            $u = $this->makeUser($nonAdminRole);
            $this->actingAs($u, 'sanctum')->getJson('/api/auth/me')->assertOk();
            $this->actingAs($u, 'sanctum')->getJson('/api/admin/dashboard')->assertForbidden();
        }

        foreach (['transport_admin', 'super_admin'] as $adminRole) {
            $u = $this->makeUser($adminRole);
            $this->actingAs($u, 'sanctum')->getJson('/api/admin/dashboard')->assertOk();
        }
    }

    public function test_poor_gps_accuracy_is_rejected(): void
    {
        $student = $this->makeUser('student');
        $sid = $this->actingAs($student, 'sanctum')->postJson('/api/gps/start-session', [
            'bus_id' => $this->bus->id,
            'confirmed_on_bus' => true,
            'privacy_consent_accepted' => true,
            'device_fingerprint' => 'poor-acc-dev',
        ])->assertCreated()->json('data.session.id');

        $res = $this->actingAs($student, 'sanctum')->postJson('/api/gps/contribute', [
            'contribution_id' => $sid,
            'bus_id' => $this->bus->id,
            'latitude' => 23.8419,
            'longitude' => 90.3444,
            'accuracy' => 350.0, // exceeds 120m threshold
            'speed' => 25,
        ])->assertOk();

        $res->assertJsonPath('data.verification.is_valid', false);
        $this->assertContains('poor_gps_accuracy', $res->json('data.verification.rejection_reasons'));
    }

    public function test_conflicting_two_contributors_downgrade_from_live_to_estimated(): void
    {
        $s1 = $this->makeUser('student');
        $s2 = $this->makeUser('student');

        $sid1 = $this->actingAs($s1, 'sanctum')->postJson('/api/gps/start-session', [
            'bus_id' => $this->bus->id,
            'confirmed_on_bus' => true,
            'privacy_consent_accepted' => true,
            'device_fingerprint' => 'conflict-1',
        ])->json('data.session.id');

        $sid2 = $this->actingAs($s2, 'sanctum')->postJson('/api/gps/start-session', [
            'bus_id' => $this->bus->id,
            'confirmed_on_bus' => true,
            'privacy_consent_accepted' => true,
            'device_fingerprint' => 'conflict-2',
        ])->json('data.session.id');

        // Contributor 1 near start of route
        $this->actingAs($s1, 'sanctum')->postJson('/api/gps/contribute', [
            'contribution_id' => $sid1,
            'bus_id' => $this->bus->id,
            'latitude' => 23.8100,
            'longitude' => 90.3665,
            'accuracy' => 10,
            'speed' => 25,
        ])->assertOk();

        // Contributor 2 ~7 km away at end of route -> severe spatial conflict
        $res = $this->actingAs($s2, 'sanctum')->postJson('/api/gps/contribute', [
            'contribution_id' => $sid2,
            'bus_id' => $this->bus->id,
            'latitude' => 23.8730,
            'longitude' => 90.3228,
            'accuracy' => 10,
            'speed' => 25,
        ])->assertOk();

        $res->assertJsonPath('data.bus_live_status.tracking_status', 'estimated');
        $this->assertLessThan(55.0, $res->json('data.bus_live_status.confidence_score'));
    }

    public function test_bus_stopped_vs_moving_and_live_estimated_offline_transitions(): void
    {
        $student = $this->makeUser('student');
        $sid = $this->actingAs($student, 'sanctum')->postJson('/api/gps/start-session', [
            'bus_id' => $this->bus->id,
            'confirmed_on_bus' => true,
            'privacy_consent_accepted' => true,
            'device_fingerprint' => 'state-dev',
        ])->json('data.session.id');

        // 1. Stopped at station (speed 0.5 km/h) -> LIVE + is_stopped=true
        $this->actingAs($student, 'sanctum')->postJson('/api/gps/contribute', [
            'contribution_id' => $sid,
            'bus_id' => $this->bus->id,
            'latitude' => 23.806924,
            'longitude' => 90.368698,
            'accuracy' => 10,
            'speed' => 0.5,
        ])->assertOk();

        $pos = LiveBusPosition::where('bus_id', $this->bus->id)->firstOrFail();
        $this->assertSame('live', $pos->tracking_status);
        $this->assertTrue($pos->is_stopped);

        // 2. Moving between stops -> is_stopped=false
        $this->actingAs($student, 'sanctum')->postJson('/api/gps/contribute', [
            'contribution_id' => $sid,
            'bus_id' => $this->bus->id,
            'latitude' => 23.8075,
            'longitude' => 90.3683,
            'accuracy' => 10,
            'speed' => 30.0,
            'timestamp' => now()->addSeconds(10)->toIso8601String(),
        ])->assertOk();

        $pos->refresh();
        $this->assertFalse($pos->is_stopped);

        // 3. Stale GPS (5 minutes old) -> ESTIMATED
        GpsReport::where('bus_id', $this->bus->id)->update(['reported_at' => now()->subMinutes(5)]);
        $pos->update(['last_gps_at' => now()->subMinutes(5)]);
        app(BusPositionAggregatorService::class)->recalculateForBus($this->bus);
        $this->assertSame('estimated', $pos->fresh()->tracking_status);

        // 4. Outdated GPS (20 minutes old) -> OFFLINE
        GpsReport::where('bus_id', $this->bus->id)->update(['reported_at' => now()->subMinutes(20)]);
        $pos->update(['last_gps_at' => now()->subMinutes(20)]);
        app(BusPositionAggregatorService::class)->recalculateForBus($this->bus);
        $this->assertSame('offline', $pos->fresh()->tracking_status);
    }

    public function test_disconnect_reconnect_and_five_concurrent_contributors_broadcast_reverb(): void
    {
        Event::fake([BusPositionUpdated::class]);

        $s1 = $this->makeUser('student');
        $sid1 = $this->actingAs($s1, 'sanctum')->postJson('/api/gps/start-session', [
            'bus_id' => $this->bus->id,
            'confirmed_on_bus' => true,
            'privacy_consent_accepted' => true,
            'device_fingerprint' => 'reconn-1',
        ])->assertCreated()->json('data.session.id');

        // Stop (disconnect)
        $this->actingAs($s1, 'sanctum')->postJson('/api/gps/stop-session', [
            'contribution_id' => $sid1,
        ])->assertOk();

        // Trying to contribute after stop fails with 409
        $this->actingAs($s1, 'sanctum')->postJson('/api/gps/contribute', [
            'contribution_id' => $sid1,
            'bus_id' => $this->bus->id,
            'latitude' => 23.8419,
            'longitude' => 90.3444,
            'accuracy' => 10,
        ])->assertStatus(409);

        // Reconnect + 4 more independent contributors = 5 concurrent contributors
        for ($i = 0; $i < 5; $i++) {
            $u = $i === 0 ? $s1 : $this->makeUser('student');
            $sid = $this->actingAs($u, 'sanctum')->postJson('/api/gps/start-session', [
                'bus_id' => $this->bus->id,
                'confirmed_on_bus' => true,
                'privacy_consent_accepted' => true,
                'device_fingerprint' => "burst-dev-{$i}",
            ])->assertCreated()->json('data.session.id');

            $last = $this->actingAs($u, 'sanctum')->postJson('/api/gps/contribute', [
                'contribution_id' => $sid,
                'bus_id' => $this->bus->id,
                'latitude' => 23.8419 + ($i * 0.00005),
                'longitude' => 90.3444 - ($i * 0.00005),
                'accuracy' => 10,
                'speed' => 28,
            ])->assertOk();
        }

        $last->assertJsonPath('data.bus_live_status.active_contributors_count', 5)
            ->assertJsonPath('data.bus_live_status.tracking_status', 'live');
        Event::assertDispatched(BusPositionUpdated::class);

        // Privacy check: raw_latitude and raw_longitude must NEVER appear in public JSON
        $liveJson = $this->getJson("/api/buses/{$this->bus->id}/live")->assertOk()->getContent();
        $mapJson = $this->getJson('/api/live/map')->assertOk()->getContent();
        $this->assertStringNotContainsString('raw_latitude', $liveJson);
        $this->assertStringNotContainsString('raw_longitude', $liveJson);
        $this->assertStringNotContainsString('raw_latitude', $mapJson);
    }

    public function test_idor_protection_and_suspension_token_revocation(): void
    {
        $userA = $this->makeUser('student');
        $userB = $this->makeUser('student');
        $transportAdmin = $this->makeUser('transport_admin');
        $superAdmin = $this->makeUser('super_admin');

        // User B cannot mark User A's notification read
        $notif = AppNotification::create([
            'user_id' => $userA->id,
            'type' => 'delay',
            'title' => 'Private Alert',
            'body' => 'Delayed by 5 min',
        ]);
        $this->actingAs($userB, 'sanctum')
            ->postJson("/api/notifications/{$notif->id}/read")
            ->assertForbidden();

        // User B cannot modify User A's lost & found item
        $item = LostFoundItem::create([
            'user_id' => $userA->id,
            'type' => 'lost',
            'item_name' => 'ID Card',
            'description' => 'Lost on bus',
            'status' => 'open',
        ]);
        $this->actingAs($userB, 'sanctum')
            ->patchJson("/api/lost-found/{$item->id}", ['status' => 'closed'])
            ->assertForbidden();

        // Transport admin cannot suspend Super Admin
        $this->actingAs($transportAdmin, 'sanctum')
            ->patchJson("/api/admin/users/{$superAdmin->id}", ['status' => 'suspended'])
            ->assertForbidden();

        // Suspending a student immediately revokes their Sanctum tokens
        $token = $userA->createToken('mobile')->plainTextToken;
        $this->assertDatabaseCount('personal_access_tokens', 1);

        $this->actingAs($transportAdmin, 'sanctum')
            ->patchJson("/api/admin/users/{$userA->id}", ['status' => 'suspended'])
            ->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/auth/me')->assertUnauthorized();

        // Maintenance bus rejects GPS session
        $maintBus = Bus::create([
            'bus_number' => 'MAINT-01',
            'registration_number' => 'MAINT-REG-01',
            'operational_status' => 'maintenance',
        ]);
        $this->actingAs($userB, 'sanctum')->postJson('/api/gps/start-session', [
            'bus_id' => $maintBus->id,
            'confirmed_on_bus' => true,
            'privacy_consent_accepted' => true,
        ])->assertStatus(422);
    }
}
