<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['name' => 'General Studies', 'description' => 'Core GS syllabus with history, polity, and current affairs.'],
            ['name' => 'Quantitative Aptitude', 'description' => 'Mathematics practice for prelims and aptitude driven exams.'],
            ['name' => 'Logical Reasoning', 'description' => 'Reasoning and analytical ability drills.'],
            ['name' => 'English Language', 'description' => 'Reading comprehension, grammar, and vocabulary improvement.'],
            ['name' => 'Mock Interviews', 'description' => 'Soft skills and interview preparation guidance.'],
        ];

        foreach ($categories as $payload) {
            Category::updateOrCreate(
                ['slug' => \Str::slug($payload['name'])],
                [
                    'name' => $payload['name'],
                    'description' => $payload['description'],
                    'is_active' => true,
                ]
            );
        }
    }
}
