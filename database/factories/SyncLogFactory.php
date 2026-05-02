<?php

namespace Database\Factories;

use App\Models\ApiSource;
use App\Models\SyncLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\SyncLog>
 */
class SyncLogFactory extends Factory
{
    protected $model = SyncLog::class;

    public function definition(): array
    {
        return [
            'api_source_id' => ApiSource::factory(),
            'status' => fake()->randomElement(['success', 'partial', 'failed', 'cancelled']),
            'records_total' => fake()->numberBetween(0, 1000),
            'records_processed' => fake()->numberBetween(0, 1000),
            'records_created' => fake()->numberBetween(0, 100),
            'records_updated' => fake()->numberBetween(0, 100),
            'records_skipped' => fake()->numberBetween(0, 50),
            'records_failed' => fake()->numberBetween(0, 10),
            'errors' => fn (array $attributes) => $attributes['records_failed'] > 0
                ? [fake()->sentence()]
                : null,
            'started_at' => fake()->dateTimeBetween('-1 month', 'now'),
            'completed_at' => fake()->dateTimeBetween('-1 month', 'now'),
            'triggered_by' => fake()->randomElement(['manual', 'scheduled', 'webhook']),
            'triggered_by_user_id' => User::factory()->admin(),
            'metadata' => [
                'source_version' => 'v1',
                'client_ip' => fake()->ipv4(),
            ],
        ];
    }

    public function success(): self
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'success',
            'records_failed' => 0,
            'errors' => null,
        ]);
    }

    public function failed(): self
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'failed',
            'records_processed' => 0,
            'records_failed' => fake()->numberBetween(1, 100),
            'errors' => [fake()->sentence()],
        ]);
    }

    public function running(): self
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'running',
            'completed_at' => null,
        ]);
    }
}
