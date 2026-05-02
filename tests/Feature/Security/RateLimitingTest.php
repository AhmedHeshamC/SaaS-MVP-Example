<?php

namespace Tests\Feature\Security;

use App\Models\ApiSource;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RateLimitingTest extends TestCase
{
    use RefreshDatabase;

    public function test_sync_endpoint_has_rate_limiting(): void
    {
        $admin = User::factory()->admin()->create();
        $apiSource = ApiSource::factory()->create();

        // Mock the HTTP client to avoid actual API calls
        \Illuminate\Support\Facades\Http::fake([
            '*' => \Illuminate\Support\Facades\Http::response([], 200),
        ]);

        // Make 6 requests (assuming limit is 5)
        for ($i = 0; $i < 6; $i++) {
            $response = $this->actingAs($admin)
                ->postJson("/api/v1/admin/api-sources/{$apiSource->id}/sync");
        }

        // Last request should be rate limited
        $response->assertStatus(429);
    }

    public function test_api_source_creation_has_rate_limiting(): void
    {
        $admin = User::factory()->admin()->create();

        $attempts = 0;
        $rateLimited = false;

        // Try creating multiple API sources rapidly
        for ($i = 0; $i < 20; $i++) {
            $response = $this->actingAs($admin)
                ->postJson('/api/v1/admin/api-sources', [
                    'name' => "Test API {$i}",
                    'base_url' => 'https://api.example.com',
                    'auth_type' => 'none',
                    'sync_frequency' => 'manual',
                ]);

            if ($response->status() === 429) {
                $rateLimited = true;
                break;
            }
            $attempts++;
        }

        // Should eventually be rate limited
        $this->assertTrue($rateLimited || $attempts < 20, 'Should be rate limited before 20 attempts');
    }
}
