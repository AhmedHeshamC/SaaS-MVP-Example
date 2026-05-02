<?php

namespace Database\Factories;

use App\Models\Comment;
use App\Models\Conference;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Comment>
 */
class CommentFactory extends Factory
{
    protected $model = Comment::class;

    public function definition(): array
    {
        $user = User::inRandomOrder()->first() ?? User::factory();
        $conference = Conference::inRandomOrder()->first() ?? Conference::factory();

        return [
            'content' => fake()->sentence(),
            'conference_id' => $conference->id,
            'user_id' => $user->id,
            'parent_id' => null,
            'is_deleted' => false,
        ];
    }

    public function forConference(Conference $conference): static
    {
        return $this->state(fn (array $attributes) => [
            'conference_id' => $conference->id,
        ]);
    }

    public function byUser(User $user): static
    {
        return $this->state(fn (array $attributes) => [
            'user_id' => $user->id,
        ]);
    }

    public function deleted(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_deleted' => true,
            'deleted_at' => now(),
        ]);
    }

    public function edited(): static
    {
        return $this->state(fn (array $attributes) => [
            'edited_at' => fake()->dateTimeBetween('-1 hour', 'now'),
            'edit_count' => fake()->numberBetween(1, 5),
        ]);
    }
}
