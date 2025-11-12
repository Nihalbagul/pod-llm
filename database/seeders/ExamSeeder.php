<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Exam;
use App\Models\Question;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class ExamSeeder extends Seeder
{
    public function run(): void
    {
        $adminId = config('seed.admin_id');

        $gsCategory = Category::where('slug', 'general-studies')->first();
        $qaCategory = Category::where('slug', 'quantitative-aptitude')->first();

        if (! $gsCategory || ! $qaCategory) {
            return;
        }

        $exam = Exam::updateOrCreate(
            ['slug' => 'grand-all-india-sampler'],
            [
                'category_id' => $gsCategory->id,
                'created_by' => $adminId,
                'title' => 'Grand All-India Sampler Test',
                'description' => 'Sample 120-minute grand test combining GS, Quant, and Reasoning sections.',
                'type' => 'grand',
                'duration_minutes' => 120,
                'has_negative_marking' => true,
                'default_negative_mark' => 0.5,
                'max_attempts' => 1,
                'randomization_mode' => 'blueprint',
                'shuffle_questions' => true,
                'shuffle_options' => true,
                'available_from' => Carbon::now()->subDay(),
                'available_to' => Carbon::now()->addWeek(),
                'is_published' => true,
                'price' => 0,
            ]
        );

        $exam->blueprintRules()->delete();

        $exam->blueprintRules()->createMany([
            [
                'category_id' => $gsCategory->id,
                'difficulty' => 'medium',
                'question_count' => 2,
                'filters' => ['tags' => ['constitution', 'polity']],
                'position' => 0,
            ],
            [
                'category_id' => $qaCategory->id,
                'difficulty' => 'easy',
                'question_count' => 2,
                'filters' => ['tags' => ['multiplication']],
                'position' => 1,
            ],
        ]);

        $questionIds = Question::whereIn('category_id', [$gsCategory->id, $qaCategory->id])->pluck('id');

        $syncPayload = [];
        foreach ($questionIds as $index => $id) {
            $syncPayload[$id] = [
                'position' => $index,
                'marks_override' => null,
                'negative_mark_override' => null,
                'metadata' => null,
            ];
        }

        $exam->questions()->sync($syncPayload);
    }
}
