<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CredentialValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_rejects_empty_bearer_token(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)
            ->postJson('/api/v1/admin/api-sources', [
                'name' => 'Test API',
                'base_url' => 'https://api.example.com',
                'auth_type' => 'bearer',
                'auth_credentials' => ['token' => ''],
                'sync_frequency' => 'manual',
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['auth_credentials.token']);
    }

    public function test_rejects_empty_api_key_value(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)
            ->postJson('/api/v1/admin/api-sources', [
                'name' => 'Test API',
                'base_url' => 'https://api.example.com',
                'auth_type' => 'api_key',
                'auth_credentials' => [
                    'key_name' => 'X-API-Key',
                    'key_value' => '',
                ],
                'sync_frequency' => 'manual',
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['auth_credentials.key_value']);
    }

    public function test_rejects_missing_bearer_token(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)
            ->postJson('/api/v1/admin/api-sources', [
                'name' => 'Test API',
                'base_url' => 'https://api.example.com',
                'auth_type' => 'bearer',
                'auth_credentials' => [],
                'sync_frequency' => 'manual',
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['auth_credentials.token']);
    }

    public function test_accepts_valid_bearer_token(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)
            ->postJson('/api/v1/admin/api-sources', [
                'name' => 'Test API',
                'base_url' => 'https://api.eventbrite.com/v3',
                'auth_type' => 'bearer',
                'auth_credentials' => ['token' => 'valid-token-12345'],
                'sync_frequency' => 'manual',
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.auth_type', 'bearer');
    }
}
