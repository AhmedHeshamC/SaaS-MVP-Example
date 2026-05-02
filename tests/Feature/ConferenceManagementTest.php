<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Conference;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConferenceManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->admin = User::factory()->admin()->create();

        // Seed categories
        $this->seed(\Database\Seeders\CategorySeeder::class);
    }

    public function test_authenticated_user_can_create_conference(): void
    {
        $category = Category::where('slug', 'technology')->first();

        $response = $this->actingAs($this->user, 'sanctum')
            ->postJson('/api/v1/my-conferences', [
                'title' => 'LaravelCon 2026',
                'description' => 'The biggest Laravel conference of the year',
                'location' => 'Amsterdam, Netherlands',
                'start_date' => '2026-09-15',
                'end_date' => '2026-09-17',
                'website_url' => 'https://laravelcon.com',
                'category_id' => $category->id,
            ]);

        $response->assertStatus(201)
            ->assertJsonStructure([
                'data' => ['id', 'title', 'start_date', 'end_date', 'location', 'category', 'rsvp_status'],
            ])
            ->assertJsonPath('data.title', 'LaravelCon 2026')
            ->assertJsonPath('data.category.name', 'Technology');

        $this->assertDatabaseHas('conferences', [
            'title' => 'LaravelCon 2026',
            'created_by' => $this->user->id,
        ]);
    }

    public function test_unauthenticated_user_cannot_create_conference(): void
    {
        $response = $this->postJson('/api/v1/my-conferences', [
            'title' => 'Test Conference',
            'start_date' => '2026-09-15',
            'end_date' => '2026-09-17',
        ]);

        $response->assertStatus(401);
    }

    public function test_user_cannot_create_conference_with_invalid_dates(): void
    {
        $response = $this->actingAs($this->user, 'sanctum')
            ->postJson('/api/v1/my-conferences', [
                'title' => 'Test Conference',
                'start_date' => '2026-09-20',
                'end_date' => '2026-09-15', // End before start
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['end_date']);
    }

    public function test_user_can_view_their_conferences(): void
    {
        $otherUser = User::factory()->create();

        Conference::factory()->for($this->user, 'creator')->count(3)->create();
        Conference::factory()->for($otherUser, 'creator')->count(2)->create(); // Other user's conferences

        $response = $this->actingAs($this->user, 'sanctum')
            ->getJson('/api/v1/my-conferences');

        $response->assertStatus(200)
            ->assertJsonCount(3, 'data')
            ->assertJsonStructure([
                'data' => [
                    ['id', 'title', 'start_date', 'end_date', 'category', 'rsvp_status'],
                ],
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
                'links',
            ]);
    }

    public function test_user_can_filter_conferences_by_category(): void
    {
        $category1 = Category::where('slug', 'technology')->first();
        $category2 = Category::where('slug', 'business')->first();

        Conference::factory()->for($this->user, 'creator')
            ->for($category1)
            ->count(3)
            ->create();

        Conference::factory()->for($this->user, 'creator')
            ->for($category2)
            ->count(2)
            ->create();

        $response = $this->actingAs($this->user, 'sanctum')
            ->getJson("/api/v1/my-conferences?category_id={$category1->id}");

        $response->assertStatus(200)
            ->assertJsonCount(3, 'data');
    }

    public function test_user_can_search_conferences_by_title(): void
    {
        Conference::factory()->for($this->user, 'creator')->create([
            'title' => 'Laravel Conference 2026',
        ]);

        Conference::factory()->for($this->user, 'creator')->create([
            'title' => 'Python Conference 2026',
        ]);

        $response = $this->actingAs($this->user, 'sanctum')
            ->getJson('/api/v1/my-conferences?search=laravel');

        $response->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Laravel Conference 2026');
    }

    public function test_user_can_update_own_conference(): void
    {
        $conference = Conference::factory()->for($this->user, 'creator')->create();

        $response = $this->actingAs($this->user, 'sanctum')
            ->putJson("/api/v1/my-conferences/{$conference->id}", [
                'title' => 'Updated Conference Title',
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.title', 'Updated Conference Title');

        $this->assertDatabaseHas('conferences', [
            'id' => $conference->id,
            'title' => 'Updated Conference Title',
        ]);
    }

    public function test_user_cannot_update_another_users_conference(): void
    {
        $otherUser = User::factory()->create();
        $conference = Conference::factory()->for($otherUser, 'creator')->create();

        $response = $this->actingAs($this->user, 'sanctum')
            ->putJson("/api/v1/my-conferences/{$conference->id}", [
                'title' => 'Hacked Title',
            ]);

        $response->assertStatus(403);

        $this->assertDatabaseMissing('conferences', [
            'id' => $conference->id,
            'title' => 'Hacked Title',
        ]);
    }

    public function test_user_can_soft_delete_own_conference(): void
    {
        $conference = Conference::factory()->for($this->user, 'creator')->create();

        $response = $this->actingAs($this->user, 'sanctum')
            ->deleteJson("/api/v1/my-conferences/{$conference->id}");

        $response->assertStatus(204);

        $this->assertSoftDeleted('conferences', [
            'id' => $conference->id,
        ]);
    }

    public function test_user_cannot_delete_another_users_conference(): void
    {
        $otherUser = User::factory()->create();
        $conference = Conference::factory()->for($otherUser, 'creator')->create();

        $response = $this->actingAs($this->user, 'sanctum')
            ->deleteJson("/api/v1/my-conferences/{$conference->id}");

        $response->assertStatus(403);

        $this->assertDatabaseHas('conferences', [
            'id' => $conference->id,
        ]);
    }

    public function test_any_authenticated_user_can_view_public_conferences(): void
    {
        Conference::factory()->published()->count(5)->create();
        Conference::factory()->draft()->count(2)->create();

        $response = $this->actingAs($this->user, 'sanctum')
            ->getJson('/api/v1/conferences');

        $response->assertStatus(200)
            ->assertJsonCount(5, 'data');
    }

    public function test_user_can_view_public_conference_details(): void
    {
        $conference = Conference::factory()->published()->create();

        $response = $this->actingAs($this->user, 'sanctum')
            ->getJson("/api/v1/conferences/{$conference->id}");

        $response->assertStatus(200)
            ->assertJsonPath('data.id', $conference->id)
            ->assertJsonPath('data.title', $conference->title);
    }

    public function test_categories_list_is_accessible(): void
    {
        $response = $this->actingAs($this->user, 'sanctum')
            ->getJson('/api/v1/categories');

        $response->assertStatus(200)
            ->assertJsonCount(7, 'data')
            ->assertJsonStructure([
                'data' => [
                    ['id', 'name', 'slug', 'color', 'description'],
                ],
            ]);
    }

    public function test_soft_deleted_conference_is_not_visible_in_list(): void
    {
        $conference = Conference::factory()->for($this->user, 'creator')->create();

        $this->actingAs($this->user, 'sanctum')
            ->deleteJson("/api/v1/my-conferences/{$conference->id}");

        $response = $this->actingAs($this->user, 'sanctum')
            ->getJson('/api/v1/my-conferences');

        $response->assertStatus(200)
            ->assertJsonCount(0, 'data');
    }
}
