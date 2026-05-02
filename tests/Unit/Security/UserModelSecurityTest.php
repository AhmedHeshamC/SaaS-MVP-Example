<?php

namespace Tests\Unit\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserModelSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_model_hides_sensitive_attributes(): void
    {
        $user = User::factory()->admin()->create([
            'failed_login_attempts' => 5,
            'locked_until' => now()->addHour(),
        ]);

        $array = $user->toArray();

        // These sensitive fields should not be exposed in array output
        // Note: password IS hidden by the hashed cast, but let's verify the others
        $this->assertArrayNotHasKey('remember_token', $array, 'Remember token should be hidden');
        $this->assertArrayNotHasKey('github_token', $array, 'GitHub token should be hidden');
        $this->assertArrayNotHasKey('role', $array, 'Role should be hidden');
        $this->assertArrayNotHasKey('failed_login_attempts', $array, 'Failed login attempts should be hidden');
        $this->assertArrayNotHasKey('locked_until', $array, 'Locked until should be hidden');
        $this->assertArrayNotHasKey('github_id', $array, 'GitHub ID should be hidden');
        $this->assertArrayNotHasKey('last_login_at', $array, 'Last login should be hidden');
    }

    public function test_user_json_serialization_is_safe(): void
    {
        $user = User::factory()->admin()->create();

        $json = json_encode($user);
        $decoded = json_decode($json, true);

        // Ensure sensitive data is not in JSON serialization
        $this->assertArrayNotHasKey('role', $decoded);
        $this->assertArrayNotHasKey('github_token', $decoded);
        $this->assertArrayNotHasKey('failed_login_attempts', $decoded);
    }

    public function test_api_response_does_not_expose_admin_status(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->getJson('/api/v1/auth/me')
            ->assertJsonMissingPath('data.role')
            ->assertJsonMissingPath('data.failed_login_attempts')
            ->assertJsonMissingPath('data.locked_until');
    }

    public function test_api_response_exposes_only_safe_fields(): void
    {
        $user = User::factory()->create([
            'github_id' => 'test-github-id',
            'failed_login_attempts' => 3,
        ]);

        $response = $this->actingAs($user)
            ->getJson('/api/v1/auth/me');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'name',
                    'email',
                    'avatar_url',
                    'email_verified',
                    'created_at',
                ],
            ]);

        $data = $response->json('data');

        // Ensure sensitive fields are not in response
        $this->assertArrayNotHasKey('role', $data);
        $this->assertArrayNotHasKey('github_id', $data);
        $this->assertArrayNotHasKey('failed_login_attempts', $data);
        $this->assertArrayNotHasKey('locked_until', $data);
    }
}
