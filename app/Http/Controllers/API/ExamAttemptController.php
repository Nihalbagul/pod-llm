<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamEnrollment;
use App\Models\User;
use App\Services\ExamEngine;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ExamAttemptController extends Controller
{
    public function __construct(private readonly ExamEngine $engine)
    {
    }

    public function availability(Request $request, Exam $exam)
    {
        $user = $request->user();

        $response = [
            'exam' => $exam->load('category'),
            'status' => [
                'is_published' => $exam->is_published,
                'is_within_window' => $this->isWithinWindow($exam),
                'available_from' => $exam->available_from,
                'available_to' => $exam->available_to,
            ],
        ];

        if ($user) {
            $attemptsCount = $exam->attempts()->where('user_id', $user->id)->count();
            $response['status']['attempts_used'] = $attemptsCount;
            $response['status']['attempts_remaining'] = max(0, $exam->max_attempts - $attemptsCount);
        }

        return response()->json($response);
    }

    public function start(Request $request, Exam $exam)
    {
        $user = $this->ensureStudent($request->user());

        abort_unless($exam->is_published, Response::HTTP_FORBIDDEN, 'Exam not published yet.');
        abort_unless($this->isWithinWindow($exam), Response::HTTP_FORBIDDEN, 'Exam not currently available.');

        $existing = $exam->attempts()
            ->where('user_id', $user->id)
            ->where('status', 'in_progress')
            ->latest('started_at')
            ->first();

        if ($existing && $existing->expires_at && Carbon::now()->lessThan($existing->expires_at)) {
            return response()->json($existing->load(['answers.question.options']));
        }

        if ($existing && $existing->expires_at && Carbon::now()->greaterThanOrEqualTo($existing->expires_at)) {
            $existing->update(['status' => 'expired']);
        }

        $submittedCount = $exam->attempts()
            ->where('user_id', $user->id)
            ->where('status', 'submitted')
            ->count();

        abort_if($submittedCount >= $exam->max_attempts, Response::HTTP_FORBIDDEN, 'Maximum attempts reached.');

        $enrollment = $this->ensureEnrollment($exam, $user);

        $attempt = $this->engine->prepareAttempt($exam, $user, $enrollment);

        return response()->json($attempt);
    }

    public function submit(Request $request, ExamAttempt $attempt)
    {
        $user = $request->user();
        abort_unless($user && ($user->isAdmin() || $attempt->user_id === $user->id), Response::HTTP_FORBIDDEN);

        abort_unless($attempt->status === 'in_progress', Response::HTTP_BAD_REQUEST, 'Attempt already submitted.');

        if ($attempt->expires_at && Carbon::now()->greaterThan($attempt->expires_at)) {
            $attempt->update(['status' => 'expired']);

            return response()->json([
                'message' => 'Attempt expired before submission.',
                'attempt' => $attempt->fresh(),
            ], Response::HTTP_GONE);
        }

        $validated = $request->validate([
            'answers' => ['required', 'array'],
            'answers.*.question_id' => ['required', 'integer'],
            'answers.*.question_option_id' => ['nullable', 'integer'],
            'answers.*.selected_option_ids' => ['nullable', 'array'],
            'answers.*.selected_option_ids.*' => ['integer'],
            'answers.*.answer_text' => ['nullable', 'string'],
            'answers.*.time_spent_seconds' => ['nullable', 'integer', 'min:0'],
            'answers.*.is_marked_for_review' => ['nullable', 'boolean'],
        ]);

        $gradedAttempt = $this->engine->gradeAttempt($attempt, $validated['answers']);

        $this->engine->updateGrandRanking($attempt->exam);

        return response()->json([
            'message' => 'Attempt submitted successfully.',
            'attempt' => $gradedAttempt,
        ]);
    }

    public function show(Request $request, ExamAttempt $attempt)
    {
        $user = $request->user();
        abort_unless($user && ($user->isAdmin() || $attempt->user_id === $user->id), Response::HTTP_FORBIDDEN);

        return response()->json($attempt->load(['exam', 'answers.question.options']));
    }

    public function ranking(Request $request, Exam $exam)
    {
        abort_unless($exam->isGrand(), Response::HTTP_FORBIDDEN, 'Rankings available only for Grand tests.');

        $perPage = $request->integer('per_page', 20);

        $this->engine->updateGrandRanking($exam);

        $attempts = $exam->attempts()
            ->where('status', 'submitted')
            ->orderBy('rank')
            ->orderByDesc('score')
            ->paginate($perPage);

        return response()->json($attempts);
    }

    protected function ensureStudent(?User $user): User
    {
        abort_unless($user && $user->isStudent(), Response::HTTP_FORBIDDEN, 'Only students can start exams.');

        return $user;
    }

    protected function isWithinWindow(Exam $exam): bool
    {
        $now = Carbon::now();

        if ($exam->available_from && $now->lt($exam->available_from)) {
            return false;
        }

        if ($exam->available_to && $now->gt($exam->available_to)) {
            return false;
        }

        return true;
    }

    protected function ensureEnrollment(Exam $exam, User $user): ExamEnrollment
    {
        return DB::transaction(function () use ($exam, $user) {
            $enrollment = ExamEnrollment::firstOrCreate(
                [
                    'exam_id' => $exam->id,
                    'user_id' => $user->id,
                ],
                [
                    'status' => 'active',
                    'purchased_at' => Carbon::now(),
                    'activated_at' => Carbon::now(),
                    'expires_at' => $exam->available_to,
                    'price_paid' => $exam->price ?? 0,
                ]
            );

            if ($enrollment->status !== 'active') {
                $enrollment->update([
                    'status' => 'active',
                    'activated_at' => Carbon::now(),
                ]);
            }

            return $enrollment;
        });
    }
}
