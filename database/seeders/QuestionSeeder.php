<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Question;
use Illuminate\Database\Seeder;

class QuestionSeeder extends Seeder
{
    public function run(): void
    {
        $adminId = config('seed.admin_id');

        $questions = [
            [
                'category_slug' => 'general-studies',
                'title' => 'Which Article of the Indian Constitution deals with Fundamental Duties?',
                'body' => null,
                'type' => 'mcq_single',
                'marks' => 2,
                'negative_marks' => 0.5,
                'difficulty' => 'medium',
                'tags' => ['constitution', 'polity'],
                'options' => [
                    ['value' => 'Article 12', 'is_correct' => false],
                    ['value' => 'Article 32', 'is_correct' => false],
                    ['value' => 'Article 51A', 'is_correct' => true],
                    ['value' => 'Article 368', 'is_correct' => false],
                ],
            ],
            [
                'category_slug' => 'quantitative-aptitude',
                'title' => 'Solve: 27 × 18 = ?',
                'body' => null,
                'type' => 'mcq_single',
                'marks' => 2,
                'negative_marks' => 0.5,
                'difficulty' => 'easy',
                'tags' => ['multiplication', 'arithmetic'],
                'options' => [
                    ['value' => '486', 'is_correct' => true],
                    ['value' => '496', 'is_correct' => false],
                    ['value' => '476', 'is_correct' => false],
                    ['value' => '506', 'is_correct' => false],
                ],
            ],
            [
                'category_slug' => 'logical-reasoning',
                'title' => 'Select the option which best completes the series: 5, 9, 17, 33, ?',
                'body' => null,
                'type' => 'mcq_single',
                'marks' => 2,
                'negative_marks' => 0.5,
                'difficulty' => 'medium',
                'tags' => ['series'],
                'options' => [
                    ['value' => '57', 'is_correct' => false],
                    ['value' => '65', 'is_correct' => true],
                    ['value' => '69', 'is_correct' => false],
                    ['value' => '73', 'is_correct' => false],
                ],
            ],
            [
                'category_slug' => 'english-language',
                'title' => 'Identify the correctly spelled word.',
                'body' => null,
                'type' => 'mcq_single',
                'marks' => 1,
                'negative_marks' => 0.25,
                'difficulty' => 'easy',
                'tags' => ['spelling'],
                'options' => [
                    ['value' => 'Accomodate', 'is_correct' => false],
                    ['value' => 'Accommodate', 'is_correct' => true],
                    ['value' => 'Acommodate', 'is_correct' => false],
                    ['value' => 'Accommodete', 'is_correct' => false],
                ],
            ],
        ];

        foreach ($questions as $payload) {
            $category = Category::firstOrCreate(
                ['slug' => $payload['category_slug']],
                ['name' => \Str::headline($payload['category_slug']), 'is_active' => true]
            );

            $question = Question::updateOrCreate(
                ['title' => $payload['title']],
                [
                    'category_id' => $category->id,
                    'created_by' => $adminId,
                    'body' => $payload['body'],
                    'type' => $payload['type'],
                    'marks' => $payload['marks'],
                    'negative_marks' => $payload['negative_marks'],
                    'difficulty' => $payload['difficulty'],
                    'tags' => $payload['tags'],
                    'metadata' => null,
                    'is_active' => true,
                ]
            );

            $question->options()->delete();

            foreach ($payload['options'] as $index => $option) {
                $question->options()->create([
                    'label' => 'Option ' . chr(65 + $index),
                    'value' => $option['value'],
                    'is_correct' => $option['is_correct'],
                    'position' => $index,
                ]);
            }
        }
    }
}
