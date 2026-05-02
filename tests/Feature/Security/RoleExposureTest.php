<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleExposureTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_response_does_not_expose_role(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'SecurePass123!',
            'password_confirmation' => 'SecurePass123!',
        ]);

        $response->assertStatus(201);
        
        // Role should not be in response
        $response->assertJsonMissing(['data' => ['role']]);
        $response->assertJsonMissingPath('data.role');
    }

    public function test_update_profile_response_does_not_expose_role(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')
            ->putJson('/api/v1/auth/me', [
                'name' => 'Updated Name',
            ]);

        $response->assertStatus(200);
        
        // Role should not be in response
        $response->assertJsonMissing(['data' => ['role']]);
        $response->assertJsonMissingPath('data.role');
    }

    public function test_me_response_does_not_expose_role(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/auth/me');

        $response->assertStatus(200);
        
        // Role should not be in response
        $response->assertJsonMissing(['data' => ['role']]);
        $response->assertJsonMissingPath('data.role');
    }

    public function test_login_response_does_not_expose_role(): void
    {
        $user = User::factory()->create([
            'email' => 'test@example.com',
            'password' => bcrypt('SecurePass123!'),
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'test@example.com',
            'password' => 'SecurePass123!',
        ]);

        $response->assertStatus(200);
        
        // Role should not be in response user object
        $response->assertJsonMissingPath('data.user.role');
    }
}
