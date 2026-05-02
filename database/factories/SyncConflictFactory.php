<?php

namespace Database\Factories;

use App\Models\SyncConflict;
use App\Models\SyncLog;
use App\Models\Conference;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\SyncConflict>
 */
class SyncConflictFactory extends Factory
{
    protected $model = SyncConflict::class;

    public function definition(): array
    {
        return [
            'sync_log_id' => SyncLog::factory(),
            'external_id' => fake()->uuid(),
            'external_data' => [
                'title' => fake()->sentence(),
                'description' => fake()->paragraph(),
                'start_date' => fake()->date(),
                'end_date' => fake()->date(),
                'location' => fake()->city(),
            ],
            'existing_conference_id' => Conference::factory(),
            'conflict_type' => fake()->randomElement(['duplicate', 'conflicting_data', 'missing_data', 'validation_error']),
            'resolution' => fake()->randomElement(['pending', 'created', 'updated', 'skipped', 'failed']),
            'resolution_notes' => fn (array $attributes) => $attributes['resolution'] !== 'pending'
                ? fake()->sentence()
                : null,
            'resolved_by' => fn (array $attributes) => $attributes['resolution'] !== 'pending'
                ? User::factory()->admin()
                : null,
            'resolved_at' => fn (array $attributes) => $attributes['resolution'] !== 'pending'
                ? fake()->dateTimeBetween('-1 month', 'now')
                : null,
        ];
    }

    public function pending(): self
    {
        return $this->state(fn (array $attributes) => [
            'resolution' => 'pending',
            'resolution_notes' => null,
            'resolved_by' => null,
            'resolved_at' => null,
        ]);
    }

    public function duplicate(): self
    {
        return $this->state(fn (array $attributes) => [
            'conflict_type' => 'duplicate',
        ]);
    }

    public function resolved(): self
    {
        return $this->state(fn (array $attributes) => [
            'resolution' => fake()->randomElement(['created', 'updated', 'skipped']),
            'resolved_at' => fake()->dateTimeBetween('-1 month', 'now'),
        ]);
    }
}
