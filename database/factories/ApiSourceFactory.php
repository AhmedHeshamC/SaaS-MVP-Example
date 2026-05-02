<?php

namespace Database\Factories;

use App\Models\ApiSource;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\ApiSource>
 */
class ApiSourceFactory extends Factory
{
    protected $model = ApiSource::class;

    public function definition(): array
    {
        return [
            'name' => fake()->company() . ' API',
            'base_url' => 'https://api.' . fake()->domainName() . '/v1',
            'auth_type' => fake()->randomElement(['bearer', 'api_key', 'oauth2', 'none']),
            'auth_credentials' => ['token' => fake()->uuid()],
            'mapping_config' => [
                'title' => 'event.name',
                'description' => 'event.description',
                'start_date' => 'event.start_date',
                'end_date' => 'event.end_date',
                'location' => 'event.venue.name',
                'website_url' => 'event.url',
            ],
            'sync_frequency' => fake()->randomElement(['manual', 'hourly', 'daily', 'weekly', 'custom']),
            'sync_cron' => null,
            'sync_timezone' => fake()->timezone(),
            'last_sync_at' => null,
            'last_sync_status' => null,
            'is_active' => true,
            'created_by' => User::factory()->admin(),
        ];
    }

    public function inactive(): self
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }

    public function bearerAuth(): self
    {
        return $this->state(fn (array $attributes) => [
            'auth_type' => 'bearer',
            'auth_credentials' => ['token' => fake()->uuid()],
        ]);
    }

    public function apiKeyAuth(): self
    {
        return $this->state(fn (array $attributes) => [
            'auth_type' => 'api_key',
            'auth_credentials' => [
                'key_name' => 'X-API-Key',
                'key_value' => fake()->uuid(),
            ],
        ]);
    }
}
