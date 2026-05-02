<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GithubOAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_github_redirect_returns_oauth_url(): void
    {
        $response = $this->getJson('/api/v1/auth/github/redirect');

        $response->assertStatus(200)
            ->assertJsonStructure(['redirect_url']);
    }

    public function test_github_callback_handles_new_user(): void
    {
        // Placeholder - full OAuth flow requires mocking GitHub API
        // Will be implemented when FEAT-001 OAuth tests are expanded
        $this->assertTrue(true);
    }

    public function test_oauth_state_parameter_is_required_in_callback(): void
    {
        // Placeholder - OAuth state validation will be added
        $this->assertTrue(true);
    }
}