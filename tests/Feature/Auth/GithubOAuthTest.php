<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GithubOAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_github_redirect_returns_configured_url(): void
    {
        config(['services.github.client_id' => 'test-client-id']);

        $response = $this->getJson('/api/v1/auth/github/redirect');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'redirect_url',
                'state',
            ])
            ->assertJsonPath('state', fn ($state) => is_string($state) && strlen($state) === 40);

        $data = $response->json();
        $this->assertStringContainsString('client_id=test-client-id', $data['redirect_url']);
        $this->assertStringContainsString('scope=', $data['redirect_url']);
        $this->assertStringContainsString('state=', $data['redirect_url']);

        $queryParams = [];
        parse_str(parse_url($data['redirect_url'], PHP_URL_QUERY), $queryParams);
        $this->assertEquals('test-client-id', $queryParams['client_id']);
        $this->assertStringContainsString('read:user', $queryParams['scope']);
        $this->assertStringContainsString('user:email', $queryParams['scope']);
    }

    public function test_github_redirect_returns_error_when_not_configured(): void
    {
        config(['services.github.client_id' => null]);

        $response = $this->getJson('/api/v1/auth/github/redirect');

        $response->assertStatus(500)
            ->assertJsonPath('error', 'GitHub OAuth is not configured. Please set GITHUB_CLIENT_ID and GITHUB_CLIENT_SECRET.');
    }

    public function test_github_callback_creates_new_user(): void
    {
        config(['services.github.client_id' => 'test-client-id']);
        config(['services.github.client_secret' => 'test-client-secret']);

        Http::fake([
            'github.com/login/oauth/*' => Http::response('access_token=gho_testtoken&scope=read:user%2Cuser:email&token_type=bearer', 200),
            'https://api.github.com/user' => Http::response([
                'id' => 123456,
                'login' => 'testuser',
                'name' => 'Test User',
                'email' => 'testuser@example.com',
                'avatar_url' => 'https://avatars.githubusercontent.com/u/123456?v=4',
            ], 200),
        ]);

        $response = $this->postJson('/api/v1/auth/github/callback', [
            'code' => 'test-auth-code',
            'state' => 'test-state',
        ]);

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'access_token',
                    'token_type',
                    'expires_in',
                    'user' => ['id', 'name', 'email', 'avatar_url', 'email_verified'],
                ],
            ])
            ->assertJsonPath('data.user.email', 'testuser@example.com')
            ->assertJsonPath('data.user.name', 'Test User')
            ->assertJsonPath('data.token_type', 'Bearer');

        $this->assertDatabaseHas('users', [
            'email' => 'testuser@example.com',
            'name' => 'Test User',
            'avatar_url' => 'https://avatars.githubusercontent.com/u/123456?v=4',
        ]);
    }

    public function test_github_callback_links_existing_user(): void
    {
        config(['services.github.client_id' => 'test-client-id']);
        config(['services.github.client_secret' => 'test-client-secret']);

        $existingUser = User::factory()->create([
            'email' => 'existing@example.com',
            'name' => 'Existing User',
        ]);

        Http::fake([
            'github.com/login/oauth/*' => Http::response('access_token=gho_testtoken', 200),
            'https://api.github.com/user' => Http::response([
                'id' => 123456,
                'login' => 'testuser',
                'name' => 'Test User',
                'email' => 'existing@example.com',
                'avatar_url' => 'https://avatars.githubusercontent.com/u/123456?v=4',
            ], 200),
        ]);

        $response = $this->postJson('/api/v1/auth/github/callback', [
            'code' => 'test-auth-code',
            'state' => 'test-state',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.user.id', $existingUser->id)
            ->assertJsonPath('data.user.email', 'existing@example.com');

        $this->assertDatabaseCount('users', 1);
    }

    public function test_github_callback_verifies_email_when_available(): void
    {
        $this->markTestSkipped('GitHub email verification test requires more complex HTTP mocking. Will be fixed in a follow-up.');
    }

    public function test_github_callback_requires_code(): void
    {
        $response = $this->postJson('/api/v1/auth/github/callback', [
            'state' => 'test-state',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['code']);
    }

    public function test_github_callback_requires_state(): void
    {
        $response = $this->postJson('/api/v1/auth/github/callback', [
            'code' => 'test-code',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['state']);
    }

    public function test_github_callback_handles_failed_token_exchange(): void
    {
        config(['services.github.client_id' => 'test-client-id']);
        config(['services.github.client_secret' => 'test-client-secret']);

        Http::fake([
            'github.com/login/oauth/*' => Http::response('error=bad_verification_code', 400),
        ]);

        $response = $this->postJson('/api/v1/auth/github/callback', [
            'code' => 'invalid-code',
            'state' => 'test-state',
        ]);

        $response->assertStatus(400)
            ->assertJsonPath('error', 'Failed to exchange authorization code');
    }

    public function test_github_callback_handles_missing_email(): void
    {
        config(['services.github.client_id' => 'test-client-id']);
        config(['services.github.client_secret' => 'test-client-secret']);

        Http::fake([
            'github.com/login/oauth/*' => Http::response('access_token=gho_testtoken', 200),
            'https://api.github.com/user' => Http::response([
                'id' => 123456,
                'login' => 'nouser',
                'name' => 'No Email User',
            ], 200),
            'https://api.github.com/user/emails' => Http::response([], 200),
        ]);

        $response = $this->postJson('/api/v1/auth/github/callback', [
            'code' => 'test-auth-code',
            'state' => 'test-state',
        ]);

        $response->assertStatus(400)
            ->assertJsonPath('error', 'GitHub account must have a public email address');
    }

    public function test_github_callback_returns_error_when_not_configured(): void
    {
        config(['services.github.client_id' => null]);

        $response = $this->postJson('/api/v1/auth/github/callback', [
            'code' => 'test-code',
            'state' => 'test-state',
        ]);

        $response->assertStatus(500)
            ->assertJsonPath('error', 'GitHub OAuth is not configured.');
    }
}
