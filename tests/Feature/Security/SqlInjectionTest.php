<?php

namespace Tests\Feature\Security;

use App\Models\Conference;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SqlInjectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_my_conferences_search_validates_input(): void
    {
        $user = User::factory()->create();
        Conference::factory()->for($user, 'creator')->create(['title' => 'Test Conference']);

        // Test missing validation on search - should reject SQL wildcards
        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/my-conferences?search=%');

        // Should validate and reject wildcard-only searches
        $response->assertStatus(422);
    }

    public function test_my_conferences_search_escapes_like_wildcards(): void
    {
        $user = User::factory()->create();
        Conference::factory()->for($user, 'creator')->create(['title' => 'Test Conference']);
        Conference::factory()->for($user, 'creator')->create(['title' => 'Other Conference']);

        // Wildcards should be escaped, not treated as SQL wildcards
        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/my-conferences?search=test_%');

        $response->assertStatus(200);
        
        // Should only match literal "test_%" not everything starting with "test"
        $data = $response->json('data');
        $this->assertCount(0, $data); // No conferences have "test_%" in title
    }

    public function test_my_conferences_category_id_validates_uuid(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/my-conferences?category_id=invalid');

        $response->assertStatus(422);
    }

    public function test_my_conferences_sort_by_validates_allowed_values(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/my-conferences?sort_by=dangerous_field');

        $response->assertStatus(422);
    }

    public function test_my_conferences_search_enforces_max_length(): void
    {
        $user = User::factory()->create();

        $longSearch = str_repeat('a', 101);

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/my-conferences?search=' . $longSearch);

        $response->assertStatus(422);
    }
}
