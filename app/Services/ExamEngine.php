<?php

namespace App\Services;

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamAttemptAnswer;
use App\Models\ExamEnrollment;
use App\Models\ExamBlueprintRule;
use App\Models\Question;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ExamEngine
{
    /**
     * Prepare a new exam attempt for the user and seed answer placeholders.
     */
    public function prepareAttempt(Exam $exam, User $user, ?ExamEnrollment $enrollment = null): ExamAttempt
    {
        return DB::transaction(function () use ($exam, $user, $enrollment) {
            $now = Carbon::now();

            $questions = $this->generateQuestionPaper($exam, $user);

            if ($questions->isEmpty()) {
                throw ValidationException::withMessages([
                    'exam' => 'Unable to generate question paper. Please check blueprint rules.',
                ]);
            }

            $durationSeconds = $exam->duration_minutes * 60;

            $attempt = ExamAttempt::create([
                'exam_id' => $exam->id,
                'user_id' => $user->id,
                'exam_enrollment_id' => $enrollment?->id,
                'status' => 'in_progress',
                'started_at' => $now,
                'expires_at' => $now->copy()->addSeconds($durationSeconds),
                'max_score' => $this->calculateMaxScore($exam, $questions),
                'metadata' => [
                    'question_ids' => $questions->pluck('id'),
                ],
            ]);

            $questions->each(function (Question $question, int $index) use ($attempt) {
                $attempt->answers()->create([
                    'question_id' => $question->id,
                    'is_marked_for_review' => false,
                    'time_spent_seconds' => 0,
                    'metadata' => [
                        'position' => $index,
                    ],
                ]);
            });

            return $attempt->load(['answers.question.options']);
        });
    }

    /**
     * Grade an attempt given submitted answers.
     *
     * @param  array<int, array<string, mixed>>  $answersPayload
     */
    public function gradeAttempt(ExamAttempt $attempt, array $answersPayload): ExamAttempt
    {
        return DB::transaction(function () use ($attempt, $answersPayload) {
            $exam = $attempt->exam()->with('questions')->first();
            $examQuestions = $exam->questions->keyBy('id');

            $answers = collect($answersPayload)->keyBy('question_id');

            $totalScore = 0;
            $correct = 0;
            $incorrect = 0;
            $unanswered = 0;
            $timeSpent = 0;

            /** @var Collection<int, ExamAttemptAnswer> $existingAnswers */
            $existingAnswers = $attempt->answers()->with('question.options')->get()->keyBy('question_id');

            foreach ($existingAnswers as $questionId => $attemptAnswer) {
                $question = $attemptAnswer->question;
                $answerData = $answers->get($questionId, []);

                $result = $this->evaluateAnswer(
                    $exam,
                    $question,
                    $answerData,
                    $examQuestions->get($questionId)?->pivot?->marks_override,
                    $examQuestions->get($questionId)?->pivot?->negative_mark_override
                );

                $attemptAnswer->fill([
                    'question_option_id' => $result['question_option_id'],
                    'selected_option_ids' => $result['selected_option_ids'],
                    'answer_text' => $result['answer_text'],
                    'is_marked_for_review' => (bool) Arr::get($answerData, 'is_marked_for_review', false),
                    'is_correct' => $result['is_correct'],
                    'time_spent_seconds' => (int) Arr::get($answerData, 'time_spent_seconds', 0),
                    'marks_awarded' => $result['marks_awarded'],
                ]);

                $attemptAnswer->save();

                $timeSpent += $attemptAnswer->time_spent_seconds;

                if ($result['is_correct'] === true) {
                    $totalScore += $result['marks_awarded'];
                    $correct++;
                } elseif ($result['is_correct'] === false) {
                    $totalScore += $result['marks_awarded'];
                    $incorrect++;
                } else {
                    $unanswered++;
                }
            }

            $attempt->fill([
                'score' => round($totalScore, 2),
                'correct_count' => $correct,
                'incorrect_count' => $incorrect,
                'unanswered_count' => $unanswered,
                'time_spent_seconds' => $timeSpent,
                'status' => 'submitted',
                'submitted_at' => Carbon::now(),
            ]);

            $attempt->save();

            return $attempt->fresh(['answers.question.options']);
        });
    }

    public function updateGrandRanking(Exam $exam): void
    {
        if (! $exam->isGrand()) {
            return;
        }

        $attempts = $exam->attempts()
            ->where('status', 'submitted')
            ->orderByDesc('score')
            ->orderBy('time_spent_seconds')
            ->orderBy('submitted_at')
            ->get();

        $rank = 1;
        foreach ($attempts as $attempt) {
            $attempt->update(['rank' => $rank++]);
        }
    }

    /**
     * Generate the list of questions for the attempt based on exam configuration.
     *
     * @return Collection<int, Question>
     */
    protected function generateQuestionPaper(Exam $exam, User $user): Collection
    {
        if ($exam->randomization_mode === 'none') {
            return $exam->questions()
                ->with('options')
                ->orderBy('exam_question.position')
                ->get();
        }

        $querySets = collect();

        $rules = $exam->blueprintRules()
            ->orderBy('position')
            ->get();

        foreach ($rules as $rule) {
            $querySets->push($this->sampleQuestionsForRule($rule));
        }

        $questions = $querySets->flatten(1)->unique('id');

        if ($exam->shuffle_questions) {
            $questions = $questions->shuffle();
        }

        return $questions->values();
    }

    /**
     * @return Collection<int, Question>
     */
    protected function sampleQuestionsForRule(ExamBlueprintRule $rule): Collection
    {
        $query = Question::query()->where('is_active', true);

        if ($rule->category_id) {
            $query->where('category_id', $rule->category_id);
        }

        if ($rule->difficulty) {
            $query->where('difficulty', $rule->difficulty);
        }

        if (! empty($rule->filters['tags'])) {
            $tags = Arr::wrap($rule->filters['tags']);
            $query->where(function ($inner) use ($tags) {
                foreach ($tags as $tag) {
                    $inner->orWhereJsonContains('tags', $tag);
                }
            });
        }

        if (! empty($rule->filters['question_ids'])) {
            $query->whereIn('id', $rule->filters['question_ids']);
        }

        $size = max(1, (int) $rule->question_count);

        return $query->inRandomOrder()->limit($size)->get()->load('options');
    }

    /**
     * @return array{
     *     question_option_id: ?int,
     *     selected_option_ids: ?array,
     *     answer_text: ?string,
     *     is_correct: ?bool,
     *     marks_awarded: float
     * }
     */
    protected function evaluateAnswer(
        Exam $exam,
        Question $question,
        array $answerData,
        ?int $marksOverride,
        ?float $negativeOverride
    ): array {
        $questionMarks = $marksOverride ?? $question->marks;
        $negativeMark = $negativeOverride ?? ($question->negative_marks ?? $exam->default_negative_mark);

        $type = $question->type;
        $result = [
            'question_option_id' => null,
            'selected_option_ids' => null,
            'answer_text' => null,
            'is_correct' => null,
            'marks_awarded' => 0.0,
        ];

        if ($type === 'mcq_single') {
            $selectedId = Arr::get($answerData, 'question_option_id');
            $result['question_option_id'] = $selectedId ? (int) $selectedId : null;

            if ($selectedId) {
                $correctOption = $question->options->firstWhere('is_correct', true);
                $isCorrect = $correctOption && (int) $correctOption->id === (int) $selectedId;
                $result['is_correct'] = $isCorrect;
                $result['marks_awarded'] = $isCorrect ? $questionMarks : ($exam->has_negative_marking ? -$negativeMark : 0);
            }
        } elseif ($type === 'mcq_multi') {
            $selectedIds = collect(Arr::get($answerData, 'selected_option_ids', []))
                ->map(fn ($id) => (int) $id)
                ->sort()
                ->values()
                ->all();

            $result['selected_option_ids'] = $selectedIds;

            if (! empty($selectedIds)) {
                $correctIds = $question->options->where('is_correct', true)->pluck('id')->sort()->values()->all();
                $isCorrect = $correctIds === $selectedIds;
                $result['is_correct'] = $isCorrect;
                $result['marks_awarded'] = $isCorrect ? $questionMarks : ($exam->has_negative_marking ? -$negativeMark : 0);
            }
        } elseif ($type === 'integer') {
            $answerText = trim((string) Arr::get($answerData, 'answer_text', ''));
            $result['answer_text'] = $answerText;

            $expected = Arr::get($question->metadata, 'correct_answer');
            if ($answerText !== '' && $expected !== null) {
                $isCorrect = (string) $expected === $answerText;
                $result['is_correct'] = $isCorrect;
                $result['marks_awarded'] = $isCorrect ? $questionMarks : ($exam->has_negative_marking ? -$negativeMark : 0);
            }
        } else {
            // Descriptive questions are not auto-graded.
            $result['answer_text'] = Arr::get($answerData, 'answer_text');
            $result['marks_awarded'] = 0.0;
        }

        return $result;
    }

    /**
     * @param  Collection<int, Question>  $questions
     */
    protected function calculateMaxScore(Exam $exam, Collection $questions): float
    {
        $total = 0;
        $overrides = $exam->questions()
            ->pluck('exam_question.marks_override', 'questions.id');

        foreach ($questions as $question) {
            $total += $overrides[$question->id] ?? $question->marks;
        }

        return $total;
    }
}

