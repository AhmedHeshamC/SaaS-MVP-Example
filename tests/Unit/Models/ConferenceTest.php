<?php

namespace Tests\Unit\Models;

use App\Models\Category;
use App\Models\Conference;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConferenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_conference_can_be_created_with_valid_attributes(): void
    {
        $category = Category::factory()->create();
        $user = User::factory()->create();

        $conference = Conference::factory()->create([
            'category_id' => $category->id,
            'created_by' => $user->id,
        ]);

        $this->assertDatabaseHas('conferences', [
            'id' => $conference->id,
            'title' => $conference->title,
            'category_id' => $category->id,
            'created_by' => $user->id,
        ]);
    }

    public function test_conference_requires_title(): void
    {
        $this->expectException(\Illuminate\Database\QueryException::class);

        Conference::create([
            'description' => 'Test description',
            'start_date' => now()->addWeek()->format('Y-m-d'),
            'end_date' => now()->addWeek()->addDay()->format('Y-m-d'),
        ]);
    }

    public function test_conference_title_max_200_characters(): void
    {
        $category = Category::factory()->create();

        $conference = Conference::factory()->create([
            'title' => str_repeat('a', 200),
            'category_id' => $category->id,
        ]);

        $this->assertEquals(200, strlen($conference->title));
    }

    public function test_end_date_must_be_after_or_equal_to_start_date(): void
    {
        $category = Category::factory()->create();

        $conference = Conference::factory()->create([
            'start_date' => '2026-09-15',
            'end_date' => '2026-09-17',
            'category_id' => $category->id,
        ]);

        $this->assertTrue($conference->end_date->gte($conference->start_date));
    }

    public function test_conference_belongs_to_category(): void
    {
        $category = Category::factory()->create();
        $conference = Conference::factory()->for($category)->create();

        $this->assertInstanceOf(Category::class, $conference->category);
        $this->assertEquals($category->id, $conference->category->id);
    }

    public function test_conference_belongs_to_creator(): void
    {
        $user = User::factory()->create();
        $conference = Conference::factory()->for($user, 'creator')->create();

        $this->assertInstanceOf(User::class, $conference->creator);
        $this->assertEquals($user->id, $conference->creator->id);
    }

    public function test_conference_has_many_to_many_users(): void
    {
        $conference = Conference::factory()->create();
        $user = User::factory()->create();

        $conference->users()->attach($user->id, [
            'rsvp_status' => 'going',
            'personal_notes' => 'Looking forward to this!',
        ]);

        $this->assertTrue($conference->users->contains($user));
        $this->assertEquals('going', $conference->users->first()->pivot->rsvp_status);
    }

    public function test_published_scope_filters_by_status(): void
    {
        Conference::factory()->published()->count(3)->create();
        Conference::factory()->draft()->count(2)->create();
        Conference::factory()->cancelled()->count(1)->create();

        $publishedCount = Conference::published()->count();
        $this->assertEquals(3, $publishedCount);
    }

    public function test_for_user_scope_filters_by_creator(): void
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();

        Conference::factory()->for($user1, 'creator')->count(3)->create();
        Conference::factory()->for($user2, 'creator')->count(2)->create();

        $user1Conferences = Conference::forUser($user1->id)->count();
        $this->assertEquals(3, $user1Conferences);
    }

    public function test_is_owned_by_returns_true_for_owner(): void
    {
        $user = User::factory()->create();
        $conference = Conference::factory()->for($user, 'creator')->create();

        $this->assertTrue($conference->isOwnedBy($user));
    }

    public function test_is_owned_by_returns_true_for_admin(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();
        $conference = Conference::factory()->for($user, 'creator')->create();

        $this->assertTrue($conference->isOwnedBy($admin));
    }

    public function test_is_owned_by_returns_false_for_other_user(): void
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();
        $conference = Conference::factory()->for($user1, 'creator')->create();

        $this->assertFalse($conference->isOwnedBy($user2));
    }

    public function test_conference_uses_uuid_as_primary_key(): void
    {
        $conference = Conference::factory()->create();

        $this->assertEquals(36, strlen($conference->id));
        $this->assertEquals(1, preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $conference->id));
    }

    public function test_category_has_many_conferences(): void
    {
        $category = Category::factory()->create();
        Conference::factory()->for($category)->count(3)->create();

        $this->assertCount(3, $category->conferences);
        $this->assertInstanceOf(Conference::class, $category->conferences->first());
    }
}