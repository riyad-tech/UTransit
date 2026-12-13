<?php

namespace Tests\Feature;

use App\Models\Trip;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LiveMapAndEtaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_live_map_returns_buses_routes_stops_and_honest_demo_status(): void
    {
        $res = $this->getJson('/api/live/map')->assertOk();

        $res->assertJsonPath('success', true)
            ->assertJsonPath('data.summary.demo_data_present', true)
            ->assertJsonPath('data.summary.live_buses', 0)
            ->assertJsonStructure([
                'data' => [
                    'summary',
                    'buses',
                    'routes',
                    'stops',
                    'generated_at',
                ],
            ]);
    }

    public function test_trip_eta_endpoint_returns_stop_etas_without_fabricating_live_traffic(): void
    {
        $trip = Trip::firstOrFail();

        $res = $this->getJson("/api/trips/{$trip->id}/eta")->assertOk();

        $res->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => [
                    'trip_id',
                    'tracking_status',
                    'eta' => [
                        'next_stop_id',
                        'next_stop_eta_minutes',
                        'destination_eta_minutes',
                        'eta_confidence',
                        'eta_basis',
                        'stop_etas',
                    ],
                    'traffic_note',
                ],
            ]);
    }
}
