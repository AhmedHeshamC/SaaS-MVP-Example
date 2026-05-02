<?php

namespace Tests\Unit\Models;

use App\Models\Category;
use App\Models\Conference;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RsvpTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_rsvp_going_to_conference(): void
    {
        $user = User::factory()->create();
        $conference = Conference::factory()->create();

        $conference->users()->attach($user->id, ['rsvp_status' => 'going']);

        $this->assertDatabaseHas('user_conferences', [
            'user_id' => $user->id,
            'conference_id' => $conference->id,
            'rsvp_status' => 'going',
        ]);
    }

    public function test_user_can_rsvp_interested_to_conference(): void
    {
        $user = User::factory()->create();
        $conference = Conference::factory()->create();

        $conference->users()->attach($user->id, ['rsvp_status' => 'interested']);

        $this->assertEquals('interested', $conference->users()->first()->pivot->rsvp_status);
    }

    public function test_user_can_rsvp_not_going_to_conference(): void
    {
        $user = User::factory()->create();
        $conference = Conference::factory()->create();

        $conference->users()->attach($user->id, ['rsvp_status' => 'not_going']);

        $this->assertEquals('not_going', $conference->users()->first()->pivot->rsvp_status);
    }

    public function test_user_can_change_their_rsvp_status(): void
    {
        $user = User::factory()->create();
        $conference = Conference::factory()->create();

        $conference->users()->attach($user->id, ['rsvp_status' => 'interested']);

        $conference->users()->updateExistingPivot($user->id, ['rsvp_status' => 'going']);

        $conference->refresh();
        $this->assertEquals('going', $conference->users()->first()->pivot->rsvp_status);
    }

    public function test_user_can_cancel_their_rsvp(): void
    {
        $user = User::factory()->create();
        $conference = Conference::factory()->create();

        $conference->users()->attach($user->id, ['rsvp_status' => 'going']);
        $conference->users()->detach($user->id);

        $this->assertDatabaseMissing('user_conferences', [
            'user_id' => $user->id,
            'conference_id' => $conference->id,
        ]);
    }

    public function test_rsvp_counts_are_calculated_correctly(): void
    {
        $conference = Conference::factory()->create();

        $goingUsers = User::factory()->count(5)->create();
        $interestedUsers = User::factory()->count(3)->create();
        $notGoingUsers = User::factory()->count(2)->create();

        foreach ($goingUsers as $user) {
            $conference->users()->attach($user->id, ['rsvp_status' => 'going']);
        }

        foreach ($interestedUsers as $user) {
            $conference->users()->attach($user->id, ['rsvp_status' => 'interested']);
        }

        foreach ($notGoingUsers as $user) {
            $conference->users()->attach($user->id, ['rsvp_status' => 'not_going']);
        }

        $goingCount = $conference->users()->wherePivot('rsvp_status', 'going')->count();
        $interestedCount = $conference->users()->wherePivot('rsvp_status', 'interested')->count();
        $notGoingCount = $conference->users()->wherePivot('rsvp_status', 'not_going')->count();

        $this->assertEquals(5, $goingCount);
        $this->assertEquals(3, $interestedCount);
        $this->assertEquals(2, $notGoingCount);
    }

    public function test_conference_can_have_many_users(): void
    {
        $conference = Conference::factory()->create();
        $users = User::factory()->count(3)->create();

        foreach ($users as $user) {
            $conference->users()->attach($user->id, ['rsvp_status' => 'going']);
        }

        $this->assertCount(3, $conference->users);
    }

    public function test_user_can_have_many_conferences(): void
    {
        $user = User::factory()->create();
        $conferences = Conference::factory()->count(3)->create();

        foreach ($conferences as $conference) {
            $conference->users()->attach($user->id, ['rsvp_status' => 'going']);
        }

        $this->assertCount(3, $user->conferences);
    }

    public function test_rsvp_status_can_be_null(): void
    {
        $user = User::factory()->create();
        $conference = Conference::factory()->create();

        $conference->users()->attach($user->id, ['rsvp_status' => null]);

        $this->assertNull($conference->users()->first()->pivot->rsvp_status);
    }

    public function test_personal_notes_can_be_stored(): void
    {
        $user = User::factory()->create();
        $conference = Conference::factory()->create();

        $conference->users()->attach($user->id, [
            'rsvp_status' => 'going',
            'personal_notes' => 'Looking forward to this conference!',
        ]);

        $this->assertEquals('Looking forward to this conference!', $conference->users()->first()->pivot->personal_notes);
    }
}
