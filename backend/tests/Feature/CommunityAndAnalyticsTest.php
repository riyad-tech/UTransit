<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommunityAndAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private User $student;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->student = User::where('email', 'student@demo.utransit.edu')->firstOrFail();
        $this->admin = User::where('email', 'admin@demo.utransit.edu')->firstOrFail();
    }

    public function test_student_can_chat_react_submit_report_and_post_lost_found(): void
    {
        $conv = Conversation::firstOrFail();

        $msgId = $this->actingAs($this->student, 'sanctum')
            ->postJson("/api/conversations/{$conv->id}/messages", [
                'body' => 'Bus just crossed Mirpur 10!',
            ])->assertCreated()->json('data.id');

        $this->actingAs($this->student, 'sanctum')
            ->postJson("/api/messages/{$msgId}/react", ['emoji' => '👍'])
            ->assertOk()
            ->assertJsonPath('data.reactions.👍', 1);

        $this->actingAs($this->student, 'sanctum')
            ->postJson('/api/reports', [
                'category' => 'delay',
                'severity' => 'medium',
                'title' => 'Heavy traffic near Gabtoli',
                'description' => '15 minute slowdown at Gabtoli bridge.',
            ])->assertCreated();

        $this->actingAs($this->student, 'sanctum')
            ->postJson('/api/lost-found', [
                'type' => 'found',
                'item_name' => 'Black Umbrella',
                'description' => 'Found near back seat.',
            ])->assertCreated();

        // Admin moderation & analytics export
        $this->actingAs($this->admin, 'sanctum')
            ->deleteJson("/api/admin/messages/{$msgId}")
            ->assertOk();

        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/admin/analytics?period=weekly')
            ->assertOk()
            ->assertJsonStructure(['data' => ['summary', 'route_performance', 'bus_utilization']]);

        $this->actingAs($this->admin, 'sanctum')
            ->get('/api/admin/analytics/export?period=weekly')
            ->assertOk();
    }
}
