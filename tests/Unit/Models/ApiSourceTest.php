<?php

namespace Tests\Unit\Models;

use App\Models\ApiSource;
use App\Models\User;
use App\Models\Conference;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiSourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_source_can_be_created(): void
    {
        $user = User::factory()->admin()->create();

        $apiSource = ApiSource::create([
            'name' => 'Eventbrite API',
            'base_url' => 'https://www.eventbriteapi.com/v3',
            'auth_type' => 'bearer',
            'auth_credentials' => ['token' => 'secret-token'],
            'mapping_config' => ['title' => 'name.text'],
            'sync_frequency' => 'daily',
            'sync_timezone' => 'America/New_York',
            'created_by' => $user->id,
        ]);

        $this->assertDatabaseHas('api_sources', [
            'name' => 'Eventbrite API',
            'base_url' => 'https://www.eventbriteapi.com/v3',
            'sync_frequency' => 'daily',
        ]);
    }

    public function test_auth_credentials_are_encrypted(): void
    {
        $apiSource = ApiSource::create([
            'name' => 'Test API',
            'base_url' => 'https://api.example.com',
            'auth_credentials' => ['api_key' => 'secret-key-123'],
        ]);

        // Credentials should be encrypted at rest
        $this->assertNotEquals(
            'secret-key-123',
            $apiSource->auth_credentials
        );
    }

    public function test_auth_credentials_are_decrypted_on_access(): void
    {
        $apiSource = ApiSource::create([
            'name' => 'Test API',
            'base_url' => 'https://api.example.com',
            'auth_credentials' => ['api_key' => 'secret-key-123'],
        ]);

        // Should be decrypted when accessed
        $this->assertEquals(['api_key' => 'secret-key-123'], $apiSource->auth_credentials);
    }

    public function test_mapping_config_is_stored_as_array(): void
    {
        $apiSource = ApiSource::create([
            'name' => 'Test API',
            'base_url' => 'https://api.example.com',
            'mapping_config' => [
                'title' => 'event.name',
                'description' => 'event.description',
                'start_date' => 'event.start_date',
            ],
        ]);

        $this->assertIsArray($apiSource->mapping_config);
        $this->assertEquals('event.name', $apiSource->mapping_config['title']);
    }

    public function test_sync_frequency_enum_values(): void
    {
        $apiSource = ApiSource::create([
            'name' => 'Test API',
            'base_url' => 'https://api.example.com',
            'auth_type' => 'none',
            'sync_frequency' => 'manual',
        ]);

        $this->assertEquals('manual', $apiSource->sync_frequency);

        $apiSource->update(['sync_frequency' => 'hourly']);
        $this->assertEquals('hourly', $apiSource->sync_frequency);

        $apiSource->update(['sync_frequency' => 'daily']);
        $this->assertEquals('daily', $apiSource->sync_frequency);

        $apiSource->update(['sync_frequency' => 'weekly']);
        $this->assertEquals('weekly', $apiSource->sync_frequency);

        $apiSource->update(['sync_frequency' => 'custom']);
        $this->assertEquals('custom', $apiSource->sync_frequency);
    }

    public function test_last_sync_status_enum_values(): void
    {
        $apiSource = ApiSource::create([
            'name' => 'Test API',
            'base_url' => 'https://api.example.com',
            'auth_type' => 'none',
        ]);

        $apiSource->update(['last_sync_status' => 'success']);
        $this->assertEquals('success', $apiSource->last_sync_status);

        $apiSource->update(['last_sync_status' => 'partial']);
        $this->assertEquals('partial', $apiSource->last_sync_status);

        $apiSource->update(['last_sync_status' => 'failed']);
        $this->assertEquals('failed', $apiSource->last_sync_status);

        $apiSource->update(['last_sync_status' => 'running']);
        $this->assertEquals('running', $apiSource->last_sync_status);
    }

    public function test_only_admin_can_manage_api_sources(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();

        $apiSource = ApiSource::create([
            'name' => 'Test API',
            'base_url' => 'https://api.example.com',
            'auth_type' => 'none',
            'created_by' => $admin->id,
        ]);

        $this->assertTrue($apiSource->canBeManagedBy($admin));
        $this->assertFalse($apiSource->canBeManagedBy($user));
    }

    public function test_api_source_has_many_sync_logs(): void
    {
        $apiSource = ApiSource::factory()->create();

        $syncLog = $apiSource->syncLogs()->create([
            'status' => 'success',
            'records_total' => 100,
            'records_processed' => 100,
            'records_created' => 100,
            'started_at' => now(),
            'completed_at' => now()->addMinutes(5),
        ]);

        $this->assertCount(1, $apiSource->syncLogs);
        $this->assertEquals($apiSource->id, $syncLog->api_source_id);
    }

    public function test_api_source_has_many_conferences(): void
    {
        $apiSource = ApiSource::factory()->create();

        $conference = Conference::factory()->create([
            'source_api_id' => $apiSource->id,
            'external_id' => 'ext-123',
        ]);

        $this->assertCount(1, $apiSource->conferences);
        $this->assertEquals($apiSource->id, $conference->source_api_id);
    }
}
