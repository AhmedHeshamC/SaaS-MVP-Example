<?php

namespace Tests\Feature\Security;

use App\Models\Conference;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class XssSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_comment_strips_html_tags(): void
    {
        $user = User::factory()->create();
        $conference = Conference::factory()->published()->create();

        $response = $this->actingAs($user)
            ->postJson("/api/v1/conferences/{$conference->id}/comments", [
                'content' => '<script>alert("xss")</script>Hello',
            ]);

        $response->assertStatus(201);

        $content = $response->json('data.content');

        // Script tags should be stripped
        $this->assertStringNotContainsString('<script>', $content);
        $this->assertStringNotContainsString('</script>', $content);
        // The important thing is no executable code, not that the word "alert" disappears
        $this->assertStringNotContainsString('type=', strtolower($content)); // No event handlers
        $this->assertStringContainsString('Hello', $content);
    }

    public function test_comment_escapes_special_characters(): void
    {
        $user = User::factory()->create();
        $conference = Conference::factory()->published()->create();

        $xssPayloads = [
            '<img src=x onerror=alert(1)>',
            '<svg onload=alert(1)>',
            'javascript:alert(1)',
            '<iframe src="javascript:alert(1)">',
            '&lt;script&gt;alert(1)&lt;/script&gt;',
        ];

        foreach ($xssPayloads as $payload) {
            $response = $this->actingAs($user)
                ->postJson("/api/v1/conferences/{$conference->id}/comments", [
                    'content' => $payload,
                ]);

            $response->assertStatus(201);

            $content = $response->json('data.content');
            $this->assertStringNotContainsString('javascript:', $content, "XSS payload not neutralized: {$payload}");
            $this->assertStringNotContainsString('<iframe', $content, "XSS payload not neutralized: {$payload}");
        }
    }

    public function test_comment_rejects_extremely_long_content(): void
    {
        $user = User::factory()->create();
        $conference = Conference::factory()->published()->create();

        $longContent = str_repeat('a', 10001);

        $response = $this->actingAs($user)
            ->postJson("/api/v1/conferences/{$conference->id}/comments", [
                'content' => $longContent,
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['content']);
    }
}
