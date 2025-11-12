<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\ExamBlueprintRule;
use App\Models\Question;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades.DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;

class ExamController extends Controller
{
    public function index(Request $request)
    {
        $query = Exam::query()
            ->with($this->resolveIncludes($request))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->input('type')))
            ->when($request->filled('category_id'), fn ($q) => $q->where('category_id', $request->integer('category_id')))
            ->when($request->boolean('only_published', true), fn ($q) => $q->where('is_published', true))
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%' . $request->input('search') . '%';
                $q->where(function ($inner) use ($term) {
                    $inner->where('title', 'like', $term)
                        ->orWhere('description', 'like', $term);
                });
            })
            ->orderBy('available_from', 'desc')
            ->orderBy('created_at', 'desc');

        $exams = $query->paginate($request->integer('per_page', 20));

        return response()->json($exams);
    }

    public function store(Request $request)
    {
        $this->ensureAdmin($request->user());

        $validated = $this->validateExamPayload($request);

        $exam = DB::transaction(function () use ($validated, $request) {
            /** @var \App\Models\Exam $exam */
            $exam = Exam::create([
                'category_id' => $validated['category_id'] ?? null,
                'created_by' => $request->user()->id,
                'title' => $validated['title'],
                'slug' => $validated['slug'] ?? null,
                'description' => $validated['description'] ?? null,
                'type' => $validated['type'],
                'duration_minutes' => $validated['duration_minutes'],
                'has_negative_marking' => $validated['has_negative_marking'] ?? true,
                'default_negative_mark' => $validated['default_negative_mark'] ?? 0,
                'max_attempts' => $validated['max_attempts'] ?? 1,
                'randomization_mode' => $validated['randomization_mode'] ?? 'blueprint',
                'shuffle_questions' => $validated['shuffle_questions'] ?? true,
                'shuffle_options' => $validated['shuffle_options'] ?? true,
                'available_from' => isset($validated['available_from']) ? Carbon::parse($validated['available_from']) : null,
                'available_to' => isset($validated['available_to']) ? Carbon::parse($validated['available_to']) : null,
                'is_published' => $validated['is_published'] ?? false,
                'price' => $validated['price'] ?? 0,
                'metadata' => $validated['metadata'] ?? null,
            ]);

            $this->syncBlueprintRules($exam, $validated['blueprint_rules'] ?? []);
            $this->syncQuestions($exam, $validated['questions'] ?? []);

            return $exam->load(['blueprintRules', 'questions']);
        });

        return response()->json($exam, Response::HTTP_CREATED);
    }

    public function show(Request $request, Exam $exam)
    {
        $exam->load($this->resolveIncludes($request));

        return response()->json($exam);
    }

    public function update(Request $request, Exam $exam)
    {
        $this->ensureAdmin($request->user());

        $validated = $this->validateExamPayload($request, true);

        $exam = DB::transaction(function () use ($exam, $validated) {
            $exam->fill([
                'category_id' => $validated['category_id'] ?? $exam->category_id,
                'title' => $validated['title'] ?? $exam->title,
                'slug' => $validated['slug'] ?? $exam->slug,
                'description' => $validated['description'] ?? $exam->description,
                'type' => $validated['type'] ?? $exam->type,
                'duration_minutes' => $validated['duration_minutes'] ?? $exam->duration_minutes,
                'has_negative_marking' => $validated['has_negative_marking'] ?? $exam->has_negative_marking,
                'default_negative_mark' => $validated['default_negative_mark'] ?? $exam->default_negative_mark,
                'max_attempts' => $validated['max_attempts'] ?? $exam->max_attempts,
                'randomization_mode' => $validated['randomization_mode'] ?? $exam->randomization_mode,
                'shuffle_questions' => $validated['shuffle_questions'] ?? $exam->shuffle_questions,
                'shuffle_options' => $validated['shuffle_options'] ?? $exam->shuffle_options,
                'available_from' => $validated['available_from'] ?? $exam->available_from,
                'available_to' => $validated['available_to'] ?? $exam->available_to,
                'is_published' => $validated['is_published'] ?? $exam->is_published,
                'price' => $validated['price'] ?? $exam->price,
                'metadata' => $validated['metadata'] ?? $exam->metadata,
            ]);

            $exam->save();

            if (array_key_exists('blueprint_rules', $validated)) {
                $this->syncBlueprintRules($exam, $validated['blueprint_rules'] ?? []);
            }

            if (array_key_exists('questions', $validated)) {
                $this->syncQuestions($exam, $validated['questions'] ?? []);
            }

            return $exam->load(['blueprintRules', 'questions']);
        });

        return response()->json($exam);
    }

    public function publish(Request $request, Exam $exam)
    {
        $this->ensureAdmin($request->user());

        $exam->update(['is_published' => true]);

        return response()->json([
            'message' => 'Exam published.',
            'exam' => $exam->fresh(),
        ]);
    }

    public function unpublish(Request $request, Exam $exam)
    {
        $this->ensureAdmin($request->user());

        $exam->update(['is_published' => false]);

        return response()->json([
            'message' => 'Exam unpublished.',
            'exam' => $exam->fresh(),
        ]);
    }

    public function destroy(Request $request, Exam $exam)
    {
        $this->ensureAdmin($request->user());

        $exam->delete();

        return response()->json([
            'message' => 'Exam deleted.',
        ]);
    }

    protected function validateExamPayload(Request $request, bool $isUpdate = false): array
    {
        $rules = [
            'category_id' => ['nullable', 'exists:categories,id'],
            'title' => [$isUpdate ? 'sometimes' : 'required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', Rule::unique('exams', 'slug')->ignore($request->route('exam')?->id ?? null)],
            'description' => ['nullable', 'string'],
            'type' => [$isUpdate ? 'sometimes' : 'required', 'in:mock,grand'],
            'duration_minutes' => [$isUpdate ? 'sometimes' : 'required', 'integer', 'min:10', 'max:600'],
            'has_negative_marking' => ['nullable', 'boolean'],
            'default_negative_mark' => ['nullable', 'numeric', 'min:0', 'max:10'],
            'max_attempts' => ['nullable', 'integer', 'min:1', 'max:10'],
            'randomization_mode' => ['nullable', 'in:none,blueprint,per_student'],
            'shuffle_questions' => ['nullable', 'boolean'],
            'shuffle_options' => ['nullable', 'boolean'],
            'available_from' => ['nullable', 'date'],
            'available_to' => ['nullable', 'date', 'after_or_equal:available_from'],
            'is_published' => ['nullable', 'boolean'],
            'price' => ['nullable', 'numeric', 'min:0'],
            'metadata' => ['nullable', 'array'],
            'blueprint_rules' => ['nullable', 'array'],
            'blueprint_rules.*.category_id' => ['nullable', 'exists:categories,id'],
            'blueprint_rules.*.difficulty' => ['nullable', 'in:easy,medium,hard'],
            'blueprint_rules.*.question_count' => ['required_with:blueprint_rules', 'integer', 'min:1'],
            'blueprint_rules.*.filters' => ['nullable', 'array'],
            'blueprint_rules.*.position' => ['nullable', 'integer', 'min:0'],
            'questions' => ['nullable', 'array'],
            'questions.*.question_id' => ['required_with:questions', 'exists:questions,id'],
            'questions.*.position' => ['nullable', 'integer', 'min:0'],
            'questions.*.marks_override' => ['nullable', 'integer', 'min:0'],
            'questions.*.negative_mark_override' => ['nullable', 'numeric', 'min:0'],
            'questions.*.metadata' => ['nullable', 'array'],
        ];

        $validated = $request->validate($rules);

        $mode = $validated['randomization_mode'] ?? $request->input('randomization_mode');

        if (($mode === 'none') && empty($validated['questions'] ?? [])) {
            throw ValidationException::withMessages([
                'questions' => 'Manual question selection is required when randomization mode is none.',
            ]);
        }

        if (($mode === 'blueprint' || $mode === 'per_student') && empty($validated['blueprint_rules'] ?? [])) {
            throw ValidationException::withMessages([
                'blueprint_rules' => 'At least one blueprint rule is required for randomization.',
            ]);
        }

        return $validated;
    }

    protected function syncBlueprintRules(Exam $exam, array $rules): void
    {
        $exam->blueprintRules()->delete();

        foreach ($rules as $index => $rule) {
            $exam->blueprintRules()->create([
                'category_id' => $rule['category_id'] ?? null,
                'difficulty' => $rule['difficulty'] ?? null,
                'question_count' => $rule['question_count'],
                'filters' => $rule['filters'] ?? null,
                'position' => $rule['position'] ?? $index,
            ]);
        }
    }

    protected function syncQuestions(Exam $exam, array $questions): void
    {
        $syncPayload = [];

        foreach ($questions as $index => $payload) {
            $questionId = $payload['question_id'];
            $question = Question::find($questionId);

            if (! $question) {
                throw ValidationException::withMessages([
                    'questions' => "Question ID {$questionId} not found.",
                ]);
            }

            $syncPayload[$questionId] = [
                'position' => $payload['position'] ?? $index,
                'marks_override' => $payload['marks_override'] ?? null,
                'negative_mark_override' => $payload['negative_mark_override'] ?? null,
                'metadata' => $payload['metadata'] ?? null,
            ];
        }

        $exam->questions()->sync($syncPayload);
    }

    protected function ensureAdmin(?User $user): void
    {
        abort_unless($user && $user->isAdmin(), Response::HTTP_FORBIDDEN, 'Admin privileges required.');
    }

    protected function resolveIncludes(Request $request): array
    {
        $includes = array_filter(explode(',', $request->query('include', '')));

        $allowed = [
            'category',
            'blueprintRules',
            'questions',
            'questions.options',
        ];

        return array_values(array_intersect($includes, $allowed));
    }
}
