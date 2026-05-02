<?php

namespace Tests\Feature\Security;

use App\Models\ApiSource;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class InformationDisclosureTest extends TestCase
{
    use RefreshDatabase;

    public function test_test_connection_does_not_leak_sensitive_errors(): void
    {
        $admin = User::factory()->admin()->create();
        $apiSource = ApiSource::factory()->create([
            'base_url' => 'https://invalid-domain-that-does-not-exist-12345.com',
        ]);

        $response = $this->actingAs($admin)
            ->postJson("/api/v1/admin/api-sources/{$apiSource->id}/test");

        $response->assertStatus(400)
            ->assertJsonMissingPath('data.exception')
            ->assertJsonMissingPath('data.trace')
            ->assertJsonMissingPath('data.file');
    }

    public function test_sync_logs_do_not_contain_sensitive_credentials(): void
    {
        $admin = User::factory()->admin()->create();
        $apiSource = ApiSource::factory()->create([
            'auth_credentials' => ['token' => 'secret-token-123'],
        ]);

        $response = $this->actingAs($admin)
            ->getJson("/api/v1/admin/api-sources/{$apiSource->id}");

        $response->assertStatus(200)
            ->assertJsonMissingPath('data.auth_credentials')
            ->assertJsonMissingExact(['auth_credentials' => ['token' => 'secret-token-123']]);
    }

    public function test_api_source_list_never_exposes_credentials(): void
    {
        $admin = User::factory()->admin()->create();
        ApiSource::factory()->create([
            'auth_credentials' => ['api_key' => 'super-secret-key'],
        ]);

        $response = $this->actingAs($admin)
            ->getJson('/api/v1/admin/api-sources');

        $response->assertStatus(200);
        $json = $response->json();

        // Check credentials are not exposed anywhere in response
        $this->assertStringNotContainsString('super-secret-key', json_encode($json));
        $this->assertArrayNotHasKey('auth_credentials', $json['data'][0] ?? []);
    }

    public function test_error_messages_are_sanitized(): void
    {
        $admin = User::factory()->admin()->create();

        // Try to create with invalid URL
        $response = $this->actingAs($admin)
            ->postJson('/api/v1/admin/api-sources', [
                'name' => 'Invalid API',
                'base_url' => 'http://127.0.0.1',
                'auth_type' => 'none',
                'sync_frequency' => 'manual',
            ]);

        $response->assertStatus(422);
        // Error should be generic, not reveal internal paths
        $error = $response->json('errors.base_url.0');
        $this->assertStringNotContainsString('app/Services', $error);
        $this->assertStringNotContainsString('SecureHttpClient', $error);
    }
}
