<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['name' => 'Technology', 'slug' => 'technology', 'color' => '#3B82F6'],
            ['name' => 'Business', 'slug' => 'business', 'color' => '#10B981'],
            ['name' => 'Design', 'slug' => 'design', 'color' => '#F59E0B'],
            ['name' => 'Marketing', 'slug' => 'marketing', 'color' => '#EF4444'],
            ['name' => 'Healthcare', 'slug' => 'healthcare', 'color' => '#8B5CF6'],
            ['name' => 'Education', 'slug' => 'education', 'color' => '#EC4899'],
            ['name' => 'Other', 'slug' => 'other', 'color' => '#6B7280'],
        ];

        foreach ($categories as $category) {
            Category::firstOrCreate(
                ['slug' => $category['slug']],
                [
                    'name' => $category['name'],
                    'color' => $category['color'],
                    'description' => ucfirst($category['name']) . ' conferences and events',
                    'is_active' => true,
                ]
            );
        }
    }
}