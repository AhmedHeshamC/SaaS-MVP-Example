<?php

namespace Tests\Feature\Security;

use App\Models\Comment;
use App\Models\Conference;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommentMassAssignmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_cannot_modify_is_deleted_via_update(): void
    {
        $user = User::factory()->create();
        $conference = Conference::factory()->published()->create();

        $comment = Comment::factory()->for($conference)->for($user)->create([
            'content' => 'Original comment',
            'is_deleted' => false,
        ]);

        // Try to maliciously set is_deleted to false via update
        $response = $this->actingAs($user, 'sanctum')
            ->putJson("/api/v1/comments/{$comment->id}", [
                'content' => 'Updated comment',
                'is_deleted' => false,
            ]);

        $response->assertStatus(200);

        // Verify is_deleted cannot be mass assigned (should remain false)
        $comment->refresh();
        $this->assertFalse($comment->is_deleted);
    }

    public function test_user_cannot_modify_deleted_by_via_update(): void
    {
        $user = User::factory()->create();
        $conference = Conference::factory()->published()->create();

        $comment = Comment::factory()->for($conference)->for($user)->create([
            'content' => 'Original comment',
            'deleted_by' => null,
        ]);

        // Try to maliciously set deleted_by via update
        $anotherUser = User::factory()->create();
        $response = $this->actingAs($user, 'sanctum')
            ->putJson("/api/v1/comments/{$comment->id}", [
                'content' => 'Updated comment',
                'deleted_by' => $anotherUser->id,
            ]);

        $response->assertStatus(200);

        // deleted_by should still be null (cannot be mass assigned)
        $comment->refresh();
        $this->assertNull($comment->deleted_by);
    }

    public function test_user_cannot_modify_edit_count(): void
    {
        $user = User::factory()->create();
        $conference = Conference::factory()->published()->create();
        
        $comment = Comment::factory()->for($conference)->for($user)->create([
            'content' => 'Original comment',
            'edit_count' => 5,
        ]);

        $response = $this->actingAs($user, 'sanctum')
            ->putJson("/api/v1/comments/{$comment->id}", [
                'content' => 'Updated comment',
                'edit_count' => 0,
            ]);

        $response->assertStatus(200);

        // edit_count should be incremented, not set to 0
        $comment->refresh();
        $this->assertEquals(6, $comment->edit_count);
    }
}
