<?php

namespace Database\Factories;

use App\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Category>
 */
class CategoryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->word(),
            'slug' => fake()->unique()->slug(),
            'description' => fake()->optional()->sentence(),
            'color' => fake()->hexColor(),
            'is_active' => true,
            'display_order' => 0,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }

    public function technology(): static
    {
        return $this->state(fn (array $attributes) => [
            'name' => 'Technology',
            'slug' => 'technology',
            'color' => '#3B82F6',
        ]);
    }

    public function business(): static
    {
        return $this->state(fn (array $attributes) => [
            'name' => 'Business',
            'slug' => 'business',
            'color' => '#10B981',
        ]);
    }

    public function design(): static
    {
        return $this->state(fn (array $attributes) => [
            'name' => 'Design',
            'slug' => 'design',
            'color' => '#F59E0B',
        ]);
    }
}