<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Conference;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommentTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private User $admin;

    private Conference $conference;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->admin = User::factory()->admin()->create();

        // Seed categories
        $this->seed(\Database\Seeders\CategorySeeder::class);

        $this->conference = Conference::factory()->published()->create();
    }

    public function test_authenticated_user_can_create_comment(): void
    {
        $response = $this->actingAs($this->user, 'sanctum')
            ->postJson("/api/v1/conferences/{$this->conference->id}/comments", [
                'content' => 'This conference looks great!',
            ]);

        $response->assertStatus(201)
            ->assertJsonStructure([
                'data' => ['id', 'content', 'user', 'edited', 'created_at'],
            ])
            ->assertJsonPath('data.content', 'This conference looks great!');

        $this->assertDatabaseHas('comments', [
            'conference_id' => $this->conference->id,
            'user_id' => $this->user->id,
        ]);
    }

    public function test_comment_appears_in_conference_comments_list(): void
    {
        Comment::factory()->byUser($this->user)->forConference($this->conference)->create([
            'content' => 'First comment',
        ]);

        $response = $this->actingAs($this->user, 'sanctum')
            ->getJson("/api/v1/conferences/{$this->conference->id}/comments");

        $response->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.content', 'First comment');
    }

    public function test_user_can_edit_own_comment_within_24_hours(): void
    {
        $comment = Comment::factory()
            ->byUser($this->user)
            ->forConference($this->conference)
            ->create([
                'content' => 'Original content',
                'created_at' => now()->subHours(12),
            ]);

        $response = $this->actingAs($this->user, 'sanctum')
            ->putJson("/api/v1/comments/{$comment->id}", [
                'content' => 'Updated content',
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.content', 'Updated content')
            ->assertJsonPath('data.edited', true);

        $this->assertDatabaseHas('comments', [
            'id' => $comment->id,
            'content' => 'Updated content',
        ]);
    }

    public function test_user_cannot_edit_own_comment_after_24_hours(): void
    {
        $comment = Comment::factory()
            ->byUser($this->user)
            ->forConference($this->conference)
            ->create([
                'content' => 'Old content',
                'created_at' => now()->subHours(25),
            ]);

        $response = $this->actingAs($this->user, 'sanctum')
            ->putJson("/api/v1/comments/{$comment->id}", [
                'content' => 'Updated content',
            ]);

        $response->assertStatus(403)
            ->assertJsonPath('error', 'Comment can no longer be edited');
    }

    public function test_user_cannot_edit_another_users_comment(): void
    {
        $otherUser = User::factory()->create();
        $comment = Comment::factory()
            ->byUser($otherUser)
            ->forConference($this->conference)
            ->create();

        $response = $this->actingAs($this->user, 'sanctum')
            ->putJson("/api/v1/comments/{$comment->id}", [
                'content' => 'Hacked content',
            ]);

        $response->assertStatus(403);

        $this->assertDatabaseMissing('comments', [
            'id' => $comment->id,
            'content' => 'Hacked content',
        ]);
    }

    public function test_user_can_delete_own_comment(): void
    {
        $comment = Comment::factory()
            ->byUser($this->user)
            ->forConference($this->conference)
            ->create();

        $response = $this->actingAs($this->user, 'sanctum')
            ->deleteJson("/api/v1/comments/{$comment->id}");

        $response->assertStatus(204);

        $this->assertDatabaseHas('comments', [
            'id' => $comment->id,
            'is_deleted' => true,
        ]);
    }

    public function test_user_cannot_delete_another_users_comment(): void
    {
        $otherUser = User::factory()->create();
        $comment = Comment::factory()
            ->byUser($otherUser)
            ->forConference($this->conference)
            ->create();

        $response = $this->actingAs($this->user, 'sanctum')
            ->deleteJson("/api/v1/comments/{$comment->id}");

        $response->assertStatus(403);
    }

    public function test_deleted_comments_are_not_shown_in_list(): void
    {
        $comment = Comment::factory()
            ->byUser($this->user)
            ->forConference($this->conference)
            ->create();

        $comment->is_deleted = true;
        $comment->save();

        $response = $this->actingAs($this->user, 'sanctum')
            ->getJson("/api/v1/conferences/{$this->conference->id}/comments");

        $response->assertStatus(200)
            ->assertJsonCount(0, 'data');
    }

    public function test_admin_can_edit_any_comment(): void
    {
        $comment = Comment::factory()
            ->byUser($this->user)
            ->forConference($this->conference)
            ->create();

        $response = $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/v1/admin/comments/{$comment->id}", [
                'content' => 'Admin edited content',
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.content', 'Admin edited content');
    }

    public function test_admin_can_delete_any_comment(): void
    {
        $comment = Comment::factory()
            ->byUser($this->user)
            ->forConference($this->conference)
            ->create();

        $response = $this->actingAs($this->admin, 'sanctum')
            ->deleteJson("/api/v1/admin/comments/{$comment->id}");

        $response->assertStatus(204);
    }

    public function test_admin_delete_is_logged_in_moderation_logs(): void
    {
        $comment = Comment::factory()
            ->byUser($this->user)
            ->forConference($this->conference)
            ->create();

        $this->actingAs($this->admin, 'sanctum')
            ->deleteJson("/api/v1/admin/comments/{$comment->id}");

        $this->assertDatabaseHas('comment_moderation_logs', [
            'comment_id' => $comment->id,
            'action' => 'deleted',
            'performed_by' => $this->admin->id,
        ]);
    }

    public function test_unauthenticated_user_cannot_create_comment(): void
    {
        $response = $this->postJson("/api/v1/conferences/{$this->conference->id}/comments", [
            'content' => 'Test comment',
        ]);

        $response->assertStatus(401);
    }

    public function test_comment_requires_content(): void
    {
        $response = $this->actingAs($this->user, 'sanctum')
            ->postJson("/api/v1/conferences/{$this->conference->id}/comments", [
                'content' => '',
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['content']);
    }

    public function test_comment_content_max_2000_characters(): void
    {
        $response = $this->actingAs($this->user, 'sanctum')
            ->postJson("/api/v1/conferences/{$this->conference->id}/comments", [
                'content' => str_repeat('a', 2001),
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['content']);
    }

    public function test_pagination_works_on_comments_list(): void
    {
        Comment::factory()
            ->byUser($this->user)
            ->forConference($this->conference)
            ->createMany(25);

        $response = $this->actingAs($this->user, 'sanctum')
            ->getJson("/api/v1/conferences/{$this->conference->id}/comments?per_page=10");

        $response->assertStatus(200)
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('meta.total', 25);
    }

    public function test_comments_ordered_by_created_at_ascending(): void
    {
        $comment1 = Comment::factory()
            ->byUser($this->user)
            ->forConference($this->conference)
            ->create(['created_at' => now()->subHours(3)]);

        $comment2 = Comment::factory()
            ->byUser($this->user)
            ->forConference($this->conference)
            ->create(['created_at' => now()->subHours(1)]);

        $response = $this->actingAs($this->user, 'sanctum')
            ->getJson("/api/v1/conferences/{$this->conference->id}/comments");

        $response->assertStatus(200);
        $comments = $response->json('data');

        // Should be ordered oldest first (ascending)
        $this->assertEquals($comment1->id, $comments[0]['id']);
    }
}
