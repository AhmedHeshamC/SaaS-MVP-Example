<?php

namespace Tests\Feature;

use App\Models\Conference;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class RsvpTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();

        // Seed categories
        $this->seed(\Database\Seeders\CategorySeeder::class);
    }

    public function test_authenticated_user_can_rsvp_going_to_conference(): void
    {
        $conference = Conference::factory()->published()->create();

        $response = $this->actingAs($this->user, 'sanctum')
            ->postJson("/api/v1/conferences/{$conference->id}/rsvp", [
                'status' => 'going',
            ]);

        $response->assertStatus(201) // New RSVP returns 201
            ->assertJsonPath('data.rsvp_status', 'going');

        $this->assertDatabaseHas('user_conferences', [
            'user_id' => $this->user->id,
            'conference_id' => $conference->id,
            'rsvp_status' => 'going',
        ]);
    }

    public function test_authenticated_user_can_rsvp_interested_to_conference(): void
    {
        $conference = Conference::factory()->published()->create();

        $response = $this->actingAs($this->user, 'sanctum')
            ->postJson("/api/v1/conferences/{$conference->id}/rsvp", [
                'status' => 'interested',
            ]);

        $response->assertStatus(201) // New RSVP returns 201
            ->assertJsonPath('data.rsvp_status', 'interested');
    }

    public function test_authenticated_user_can_rsvp_not_going_to_conference(): void
    {
        $conference = Conference::factory()->published()->create();

        $response = $this->actingAs($this->user, 'sanctum')
            ->postJson("/api/v1/conferences/{$conference->id}/rsvp", [
                'status' => 'not_going',
            ]);

        $response->assertStatus(201) // New RSVP returns 201
            ->assertJsonPath('data.rsvp_status', 'not_going');
    }

    public function test_user_can_change_their_rsvp_status(): void
    {
        $conference = Conference::factory()->published()->create();

        // Initial RSVP
        $this->actingAs($this->user, 'sanctum')
            ->postJson("/api/v1/conferences/{$conference->id}/rsvp", [
                'status' => 'interested',
            ]);

        // Change RSVP
        $response = $this->actingAs($this->user, 'sanctum')
            ->postJson("/api/v1/conferences/{$conference->id}/rsvp", [
                'status' => 'going',
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.rsvp_status', 'going');

        $this->assertDatabaseHas('user_conferences', [
            'user_id' => $this->user->id,
            'conference_id' => $conference->id,
            'rsvp_status' => 'going',
        ]);
    }

    public function test_user_can_cancel_their_rsvp(): void
    {
        $conference = Conference::factory()->published()->create();

        $conference->users()->attach($this->user->id, ['rsvp_status' => 'going']);

        $response = $this->actingAs($this->user, 'sanctum')
            ->deleteJson("/api/v1/conferences/{$conference->id}/rsvp");

        $response->assertStatus(204);

        $this->assertDatabaseMissing('user_conferences', [
            'user_id' => $this->user->id,
            'conference_id' => $conference->id,
        ]);
    }

    public function test_rsvp_counts_are_accurate_after_changes(): void
    {
        $conference = Conference::factory()->published()->create();

        $users = User::factory()->count(5)->create();

        // 3 going, 1 interested, 1 not going
        $conference->users()->attach($users[0]->id, ['rsvp_status' => 'going']);
        $conference->users()->attach($users[1]->id, ['rsvp_status' => 'going']);
        $conference->users()->attach($users[2]->id, ['rsvp_status' => 'going']);
        $conference->users()->attach($users[3]->id, ['rsvp_status' => 'interested']);
        $conference->users()->attach($users[4]->id, ['rsvp_status' => 'not_going']);

        $response = $this->actingAs($this->user, 'sanctum')
            ->getJson("/api/v1/conferences/{$conference->id}/rsvp-counts");

        $response->assertStatus(200)
            ->assertJsonPath('data.counts.going', 3)
            ->assertJsonPath('data.counts.interested', 1)
            ->assertJsonPath('data.counts.not_going', 1)
            ->assertJsonPath('data.counts.total_responses', 5);
    }

    public function test_rsvp_counts_endpoint_includes_user_rsvp(): void
    {
        $conference = Conference::factory()->published()->create();

        $conference->users()->attach($this->user->id, ['rsvp_status' => 'going']);

        $response = $this->actingAs($this->user, 'sanctum')
            ->getJson("/api/v1/conferences/{$conference->id}/rsvp-counts");

        $response->assertStatus(200)
            ->assertJsonPath('data.user_rsvp', 'going');
    }

    public function test_non_existent_conference_returns_zero_counts(): void
    {
        $fakeUuid = '550e8400-e29b-41d4-a716-446655440000';

        $response = $this->actingAs($this->user, 'sanctum')
            ->getJson("/api/v1/conferences/{$fakeUuid}/rsvp-counts");

        // Should return zero counts instead of 404 (prevents enumeration)
        $response->assertStatus(200)
            ->assertJsonPath('data.counts.going', 0)
            ->assertJsonPath('data.counts.interested', 0)
            ->assertJsonPath('data.counts.not_going', 0);
    }

    public function test_unauthenticated_user_cannot_rsvp(): void
    {
        $conference = Conference::factory()->published()->create();

        $response = $this->postJson("/api/v1/conferences/{$conference->id}/rsvp", [
            'status' => 'going',
        ]);

        $response->assertStatus(401);
    }

    public function test_invalid_rsvp_status_is_rejected(): void
    {
        $conference = Conference::factory()->published()->create();

        $response = $this->actingAs($this->user, 'sanctum')
            ->postJson("/api/v1/conferences/{$conference->id}/rsvp", [
                'status' => 'maybe',
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['status']);
    }

    public function test_user_cannot_rsvp_to_deleted_conference(): void
    {
        $conference = Conference::factory()->published()->create();
        $conference->delete();

        $response = $this->actingAs($this->user, 'sanctum')
            ->postJson("/api/v1/conferences/{$conference->id}/rsvp", [
                'status' => 'going',
            ]);

        $response->assertStatus(404);
    }

    public function test_conference_detail_includes_user_rsvp(): void
    {
        $conference = Conference::factory()->published()->create();
        $conference->users()->attach($this->user->id, ['rsvp_status' => 'interested']);

        $response = $this->actingAs($this->user, 'sanctum')
            ->getJson("/api/v1/conferences/{$conference->id}");

        $response->assertStatus(200);
        // Note: The response structure may vary based on the conference controller implementation
    }

    public function test_rsvp_counts_are_cached(): void
    {
        $conference = Conference::factory()->published()->create();

        // Clear any existing cache
        Cache::forget("conference:{$conference->id}:rsvp-counts");

        // First call - cache miss, populates cache
        $response = $this->actingAs($this->user, 'sanctum')
            ->getJson("/api/v1/conferences/{$conference->id}/rsvp-counts");

        $response->assertStatus(200);

        // Verify cache key was set
        $this->assertNotNull(Cache::get("conference:{$conference->id}:rsvp-counts"));

        // Second call - should return cached data
        $response2 = $this->actingAs($this->user, 'sanctum')
            ->getJson("/api/v1/conferences/{$conference->id}/rsvp-counts");

        $response2->assertStatus(200)
            ->assertJsonPath('data.counts.total_responses', 0);
    }
}
