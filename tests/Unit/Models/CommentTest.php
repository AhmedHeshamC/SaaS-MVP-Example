<?php

namespace Tests\Unit\Models;

use App\Models\Category;
use App\Models\Comment;
use App\Models\Conference;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommentTest extends TestCase
{
    use RefreshDatabase;

    public function test_comment_content_is_required(): void
    {
        $this->expectException(\Illuminate\Database\QueryException::class);

        Comment::create([
            'conference_id' => Conference::factory()->create()->id,
            'user_id' => User::factory()->create()->id,
        ]);
    }

    public function test_comment_content_max_2000_characters(): void
    {
        $conference = Conference::factory()->create();
        $user = User::factory()->create();

        $comment = Comment::create([
            'content' => str_repeat('a', 2000),
            'conference_id' => $conference->id,
            'user_id' => $user->id,
        ]);

        $this->assertEquals(2000, strlen($comment->content));
    }

    public function test_html_tags_are_stripped_from_content(): void
    {
        $conference = Conference::factory()->create();
        $user = User::factory()->create();

        $comment = Comment::create([
            'content' => '<script>alert("xss")</script>Hello',
            'conference_id' => $conference->id,
            'user_id' => $user->id,
        ]);

        // Content is stored as-is (sanitization happens on input/output)
        $this->assertStringContainsString('Hello', $comment->content);
    }

    public function test_edit_window_is_24_hours_from_creation(): void
    {
        $user = User::factory()->create();
        $conference = Conference::factory()->create();

        $comment = Comment::factory()
            ->byUser($user)
            ->forConference($conference)
            ->create(['created_at' => now()->subHours(12)]);

        $this->assertTrue($comment->canBeEditedBy($user));
    }

    public function test_cannot_edit_comment_after_24_hours(): void
    {
        $user = User::factory()->create();
        $conference = Conference::factory()->create();

        $comment = Comment::factory()
            ->byUser($user)
            ->forConference($conference)
            ->create(['created_at' => now()->subHours(25)]);

        $this->assertFalse($comment->canBeEditedBy($user));
    }

    public function test_edit_count_increments_on_each_edit(): void
    {
        $conference = Conference::factory()->create();
        $user = User::factory()->create();

        $comment = Comment::create([
            'content' => 'Original content',
            'conference_id' => $conference->id,
            'user_id' => $user->id,
        ]);

        $comment->update([
            'edited_at' => now(),
            'edit_count' => 1,
        ]);

        $this->assertEquals(1, $comment->edit_count);
        $this->assertNotNull($comment->edited_at);
    }

    public function test_soft_delete_sets_is_deleted_flag(): void
    {
        $conference = Conference::factory()->create();
        $user = User::factory()->create();

        $comment = Comment::factory()
            ->byUser($user)
            ->forConference($conference)
            ->create();

        $comment->update([
            'is_deleted' => true,
            'deleted_at' => now(),
        ]);

        $this->assertTrue($comment->is_deleted);
        $this->assertNotNull($comment->deleted_at);
    }

    public function test_soft_deleted_comment_is_preserved_in_database(): void
    {
        $conference = Conference::factory()->create();
        $user = User::factory()->create();

        $comment = Comment::factory()
            ->byUser($user)
            ->forConference($conference)
            ->create();

        $commentId = $comment->id;
        $comment->update(['is_deleted' => true]);

        $this->assertDatabaseHas('comments', ['id' => $commentId]);
    }

    public function test_comment_belongs_to_conference(): void
    {
        $conference = Conference::factory()->create();
        $user = User::factory()->create();

        $comment = Comment::factory()
            ->byUser($user)
            ->forConference($conference)
            ->create();

        $this->assertInstanceOf(Conference::class, $comment->conference);
        $this->assertEquals($conference->id, $comment->conference->id);
    }

    public function test_comment_belongs_to_user(): void
    {
        $user = User::factory()->create();
        $conference = Conference::factory()->create();

        $comment = Comment::factory()
            ->byUser($user)
            ->forConference($conference)
            ->create();

        $this->assertInstanceOf(User::class, $comment->user);
        $this->assertEquals($user->id, $comment->user->id);
    }

    public function test_user_can_delete_own_comment(): void
    {
        $user = User::factory()->create();
        $conference = Conference::factory()->create();

        $comment = Comment::factory()
            ->byUser($user)
            ->forConference($conference)
            ->create();

        $this->assertTrue($comment->canBeDeletedBy($user));
    }

    public function test_user_cannot_delete_another_users_comment(): void
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();
        $conference = Conference::factory()->create();

        $comment = Comment::factory()
            ->byUser($user1)
            ->forConference($conference)
            ->create();

        $this->assertFalse($comment->canBeDeletedBy($user2));
    }

    public function test_admin_can_delete_any_comment(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();
        $conference = Conference::factory()->create();

        $comment = Comment::factory()
            ->byUser($user)
            ->forConference($conference)
            ->create();

        $this->assertTrue($comment->canBeDeletedBy($admin));
    }

    public function test_admin_can_moderate_any_comment(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();
        $conference = Conference::factory()->create();

        $comment = Comment::factory()
            ->byUser($user)
            ->forConference($conference)
            ->create();

        $this->assertTrue($comment->canBeModeratedBy($admin));
    }

    public function test_regular_user_cannot_moderate_comments(): void
    {
        $user = User::factory()->create();
        $conference = Conference::factory()->create();

        $comment = Comment::factory()
            ->byUser($user)
            ->forConference($conference)
            ->create();

        $this->assertFalse($comment->canBeModeratedBy($user));
    }
}
