<?php

namespace Tests\Feature;

use App\Models\ApiSource;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ApiSourceManagementTest extends TestCase
{
    use RefreshDatabase, WithFaker;

    public function test_admin_can_create_api_source(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)
            ->postJson('/api/v1/admin/api-sources', [
                'name' => 'Eventbrite API',
                'base_url' => 'https://www.eventbriteapi.com/v3',
                'auth_type' => 'bearer',
                'auth_credentials' => ['token' => 'test-token-123'],
                'mapping_config' => [
                    'title' => 'name.text',
                    'description' => 'description.text',
                ],
                'sync_frequency' => 'daily',
                'sync_timezone' => 'America/New_York',
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.name', 'Eventbrite API')
            ->assertJsonPath('data.base_url', 'https://www.eventbriteapi.com/v3')
            ->assertJsonPath('data.auth_type', 'bearer')
            ->assertJsonMissingPath('data.auth_credentials'); // Never expose credentials

        $this->assertDatabaseHas('api_sources', [
            'name' => 'Eventbrite API',
            'base_url' => 'https://www.eventbriteapi.com/v3',
        ]);
    }

    public function test_non_admin_cannot_create_api_source(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->postJson('/api/v1/admin/api-sources', [
                'name' => 'Test API',
                'base_url' => 'https://api.example.com',
                'auth_type' => 'none',
                'sync_frequency' => 'manual',
            ]);

        $response->assertStatus(403);
    }

    public function test_unauthenticated_user_cannot_create_api_source(): void
    {
        $response = $this->postJson('/api/v1/admin/api-sources', [
            'name' => 'Test API',
            'base_url' => 'https://api.example.com',
        ]);

        $response->assertStatus(401);
    }

    public function test_create_api_source_validates_url(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)
            ->postJson('/api/v1/admin/api-sources', [
                'name' => 'Invalid URL API',
                'base_url' => 'not-a-valid-url',
                'auth_type' => 'none',
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['base_url']);
    }

    public function test_create_api_source_rejects_private_ip_addresses(): void
    {
        $admin = User::factory()->admin()->create();

        $privateUrls = [
            'http://localhost:8080',
            'http://127.0.0.1',
            'http://192.168.1.1',
            'http://10.0.0.1',
            'http://172.16.0.1',
            'http://[::1]',
            'http://169.254.169.254', // AWS metadata
        ];

        foreach ($privateUrls as $url) {
            $response = $this->actingAs($admin)
                ->postJson('/api/v1/admin/api-sources', [
                    'name' => 'Private IP API',
                    'base_url' => $url,
                    'auth_type' => 'none',
                    'sync_frequency' => 'manual',
                ]);

            $response->assertStatus(422)
                ->assertJsonValidationErrors(['base_url']);
        }
    }

    public function test_admin_can_view_api_sources(): void
    {
        $admin = User::factory()->admin()->create();
        ApiSource::factory()->count(3)->create();

        $response = $this->actingAs($admin)
            ->getJson('/api/v1/admin/api-sources');

        $response->assertStatus(200)
            ->assertJsonCount(3, 'data');
    }

    public function test_admin_can_view_single_api_source(): void
    {
        $admin = User::factory()->admin()->create();
        $apiSource = ApiSource::factory()->create([
            'name' => 'Test API',
            'base_url' => 'https://api.example.com',
        ]);

        $response = $this->actingAs($admin)
            ->getJson("/api/v1/admin/api-sources/{$apiSource->id}");

        $response->assertStatus(200)
            ->assertJsonPath('data.id', $apiSource->id)
            ->assertJsonPath('data.name', 'Test API')
            ->assertJsonMissingPath('data.auth_credentials');
    }

    public function test_admin_can_update_api_source(): void
    {
        $admin = User::factory()->admin()->create();
        $apiSource = ApiSource::factory()->create();

        $response = $this->actingAs($admin)
            ->putJson("/api/v1/admin/api-sources/{$apiSource->id}", [
                'name' => 'Updated API Name',
                'sync_frequency' => 'hourly',
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.name', 'Updated API Name')
            ->assertJsonPath('data.sync_frequency', 'hourly');

        $this->assertDatabaseHas('api_sources', [
            'id' => $apiSource->id,
            'name' => 'Updated API Name',
        ]);
    }

    public function test_admin_can_update_credentials(): void
    {
        $admin = User::factory()->admin()->create();
        $apiSource = ApiSource::factory()->create([
            'auth_credentials' => ['token' => 'old-token'],
        ]);

        $response = $this->actingAs($admin)
            ->putJson("/api/v1/admin/api-sources/{$apiSource->id}", [
                'auth_type' => 'bearer',
                'auth_credentials' => ['token' => 'new-token-456'],
            ]);

        $response->assertStatus(200);

        // Refresh and verify credentials were updated
        $apiSource->refresh();
        $this->assertEquals(['token' => 'new-token-456'], $apiSource->auth_credentials);
    }

    public function test_admin_can_delete_api_source(): void
    {
        $admin = User::factory()->admin()->create();
        $apiSource = ApiSource::factory()->create();

        $response = $this->actingAs($admin)
            ->deleteJson("/api/v1/admin/api-sources/{$apiSource->id}");

        $response->assertStatus(204);

        $this->assertSoftDeleted('api_sources', [
            'id' => $apiSource->id,
        ]);
    }

    public function test_admin_can_trigger_manual_sync(): void
    {
        $admin = User::factory()->admin()->create();
        $apiSource = ApiSource::factory()->create();

        // Mock the external API response
        Http::fake([
            $apiSource->base_url => Http::response([
                'events' => [],
            ], 200),
        ]);

        $response = $this->actingAs($admin)
            ->postJson("/api/v1/admin/api-sources/{$apiSource->id}/sync");

        $response->assertStatus(202)
            ->assertJsonPath('message', 'Sync job dispatched');

        // Verify a sync log was created with 'running' status
        $this->assertDatabaseHas('sync_logs', [
            'api_source_id' => $apiSource->id,
            'status' => 'running', // Job is dispatched, runs asynchronously
            'triggered_by' => 'manual',
            'triggered_by_user_id' => $admin->id,
        ]);
    }

    public function test_api_source_filters_work(): void
    {
        $admin = User::factory()->admin()->create();
        ApiSource::factory()->create(['name' => 'Active Eventbrite', 'is_active' => true]);
        ApiSource::factory()->create(['name' => 'Active Meetup', 'is_active' => true]);
        ApiSource::factory()->create(['name' => 'Inactive API', 'is_active' => false]);

        // Filter by active status
        $response = $this->actingAs($admin)
            ->getJson('/api/v1/admin/api-sources?filter[is_active]=true');

        $response->assertStatus(200)
            ->assertJsonCount(2, 'data');

        // Search by name
        $response = $this->actingAs($admin)
            ->getJson('/api/v1/admin/api-sources?filter[name]=Eventbrite');

        $response->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Active Eventbrite');
    }

    public function test_sync_frequency_validation(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)
            ->postJson('/api/v1/admin/api-sources', [
                'name' => 'Test API',
                'base_url' => 'https://api.example.com',
                'auth_type' => 'none',
                'sync_frequency' => 'invalid-frequency',
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['sync_frequency']);
    }

    public function test_auth_type_validation(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)
            ->postJson('/api/v1/admin/api-sources', [
                'name' => 'Test API',
                'base_url' => 'https://api.example.com',
                'auth_type' => 'basic_auth', // Not in enum
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['auth_type']);
    }
}
