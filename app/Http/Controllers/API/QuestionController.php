<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Question;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class QuestionController extends Controller
{
    private const IMPORT_HEADERS = [
        'category_slug',
        'title',
        'body',
        'type',
        'marks',
        'negative_marks',
        'difficulty',
        'tags',
        'options',
    ];

    public function index(Request $request)
    {
        $this->ensureAdmin($request->user());

        $query = Question::query()
            ->with('options')
            ->when($request->boolean('only_active', true), fn ($q) => $q->where('is_active', true))
            ->when($request->filled('category_id'), fn ($q) => $q->where('category_id', $request->integer('category_id')))
            ->when($request->filled('difficulty'), fn ($q) => $q->where('difficulty', $request->input('difficulty')))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->input('type')))
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%' . $request->input('search') . '%';
                $q->where(function ($inner) use ($term) {
                    $inner->where('title', 'like', $term)
                        ->orWhere('body', 'like', $term);
                });
            })
            ->latest();

        $questions = $query->paginate($request->integer('per_page', 25));

        return response()->json($questions);
    }

    public function store(Request $request)
    {
        $this->ensureAdmin($request->user());

        $validated = $this->validateQuestionPayload($request);

        $question = DB::transaction(function () use ($validated, $request) {
            $question = Question::create([
                'category_id' => $validated['category_id'] ?? null,
                'created_by' => $request->user()->id,
                'title' => $validated['title'],
                'body' => $validated['body'] ?? null,
                'type' => $validated['type'],
                'marks' => $validated['marks'],
                'negative_marks' => $validated['negative_marks'] ?? 0,
                'difficulty' => $validated['difficulty'] ?? 'easy',
                'tags' => $validated['tags'] ?? [],
                'metadata' => $validated['metadata'] ?? null,
                'is_active' => $validated['is_active'] ?? true,
            ]);

            $this->syncOptions($question, $validated['options'] ?? [], true);

            return $question->load('options');
        });

        return response()->json($question, Response::HTTP_CREATED);
    }

    public function show(Request $request, Question $question)
    {
        $this->ensureAdmin($request->user());

        return response()->json($question->load('options'));
    }

    public function update(Request $request, Question $question)
    {
        $this->ensureAdmin($request->user());

        $validated = $this->validateQuestionPayload($request, $question->id, true);

        $question = DB::transaction(function () use ($question, $validated) {
            $question->fill([
                'category_id' => $validated['category_id'] ?? $question->category_id,
                'title' => $validated['title'] ?? $question->title,
                'body' => $validated['body'] ?? $question->body,
                'type' => $validated['type'] ?? $question->type,
                'marks' => $validated['marks'] ?? $question->marks,
                'negative_marks' => $validated['negative_marks'] ?? $question->negative_marks,
                'difficulty' => $validated['difficulty'] ?? $question->difficulty,
                'tags' => $validated['tags'] ?? $question->tags,
                'metadata' => $validated['metadata'] ?? $question->metadata,
                'is_active' => $validated['is_active'] ?? $question->is_active,
            ]);

            $question->save();

            if (array_key_exists('options', $validated)) {
                $this->syncOptions($question, $validated['options'] ?? [], false);
            }

            return $question->load('options');
        });

        return response()->json($question);
    }

    public function destroy(Request $request, Question $question)
    {
        $this->ensureAdmin($request->user());

        $question->delete();

        return response()->json([
            'message' => 'Question deleted.',
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $this->ensureAdmin($request->user());

        $questions = Question::with(['category', 'options'])
            ->orderBy('created_at')
            ->get();

        $headers = self::IMPORT_HEADERS;

        $callback = static function () use ($questions, $headers): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, $headers);

            foreach ($questions as $question) {
                fputcsv($handle, [
                    optional($question->category)->slug,
                    $question->title,
                    $question->body,
                    $question->type,
                    $question->marks,
                    $question->negative_marks,
                    $question->difficulty,
                    implode('|', $question->tags ?? []),
                    $question->options->map(fn ($option) => [
                        'value' => $option->value,
                        'is_correct' => (bool) $option->is_correct,
                        'label' => $option->label,
                        'position' => $option->position,
                    ])->values()->toJson(),
                ]);
            }

            fclose($handle);
        };

        $fileName = 'questions_export_' . now()->format('Ymd_His') . '.csv';

        return response()->streamDownload($callback, $fileName, [
            'Content-Type' => 'text/csv',
        ]);
    }

    public function template(Request $request): StreamedResponse
    {
        $this->ensureAdmin($request->user());

        $headers = self::IMPORT_HEADERS;
        $sample = [
            'category_slug' => 'general-studies',
            'title' => 'Sample Question Title',
            'body' => 'Optional question stem or passage.',
            'type' => 'mcq_single',
            'marks' => 2,
            'negative_marks' => 0.5,
            'difficulty' => 'medium',
            'tags' => 'constitution|polity',
            'options' => json_encode([
                ['value' => 'Option A', 'is_correct' => false],
                ['value' => 'Option B', 'is_correct' => true],
                ['value' => 'Option C', 'is_correct' => false],
                ['value' => 'Option D', 'is_correct' => false],
            ]),
        ];

        $callback = static function () use ($headers, $sample): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, $headers);
            fputcsv($handle, array_map(fn ($key) => $sample[$key] ?? '', $headers));
            fclose($handle);
        };

        return response()->streamDownload($callback, 'questions_template.csv', [
            'Content-Type' => 'text/csv',
        ]);
    }

    public function import(Request $request)
    {
        $this->ensureAdmin($request->user());

        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt'],
        ]);

        $path = $request->file('file')->getRealPath();
        $handle = fopen($path, 'r');

        if (! $handle) {
            abort(Response::HTTP_BAD_REQUEST, 'Unable to open uploaded file.');
        }

        $header = fgetcsv($handle);
        if (! $header || $this->normaliseHeader($header) !== self::IMPORT_HEADERS) {
            fclose($handle);

            throw ValidationException::withMessages([
                'file' => 'Invalid header row. Expected: ' . implode(', ', self::IMPORT_HEADERS),
            ]);
        }

        $created = 0;
        $updated = 0;
        $errors = [];
        $rowNumber = 1;

        while (($row = fgetcsv($handle)) !== false) {
            $rowNumber++;

            if ($this->rowIsEmpty($row)) {
                continue;
            }

            $data = array_combine(self::IMPORT_HEADERS, $row);

            try {
                [$question, $wasCreated] = $this->upsertFromImportRow($data, $request->user()?->id);
                $wasCreated ? $created++ : $updated++;
            } catch (\Throwable $exception) {
                $errors[] = [
                    'row' => $rowNumber,
                    'title' => $data['title'] ?? null,
                    'message' => $exception->getMessage(),
                ];
            }
        }

        fclose($handle);

        return response()->json([
            'created' => $created,
            'updated' => $updated,
            'errors' => $errors,
        ]);
    }

    protected function validateQuestionPayload(Request $request, ?int $questionId = null, bool $isUpdate = false): array
    {
        $rules = [
            'category_id' => ['nullable', 'exists:categories,id'],
            'title' => [$isUpdate ? 'sometimes' : 'required', 'string', 'max:500'],
            'body' => ['nullable', 'string'],
            'type' => [$isUpdate ? 'sometimes' : 'required', 'in:mcq_single,mcq_multi,integer,descriptive'],
            'marks' => [$isUpdate ? 'sometimes' : 'required', 'integer', 'min:0'],
            'negative_marks' => ['nullable', 'numeric', 'min:0'],
            'difficulty' => ['nullable', 'in:easy,medium,hard'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string'],
            'metadata' => ['nullable', 'array'],
            'is_active' => ['nullable', 'boolean'],
            'options' => ['nullable', 'array'],
            'options.*.id' => ['sometimes', 'integer', 'exists:question_options,id'],
            'options.*.label' => ['nullable', 'string', 'max:255'],
            'options.*.value' => ['required_with:options', 'string'],
            'options.*.is_correct' => ['boolean'],
            'options.*.position' => ['nullable', 'integer', 'min:0'],
        ];

        $validated = $request->validate($rules);

        $type = $validated['type'] ?? $request->input('type') ?? $questionId ? Question::find($questionId)?->type : null;

        if (in_array($type, ['mcq_single', 'mcq_multi'], true)) {
            $options = $validated['options'] ?? $request->input('options', []);

            if (empty($options) && ! $isUpdate) {
                throw ValidationException::withMessages([
                    'options' => 'Options are required for MCQ type questions.',
                ]);
            }

            $correctCount = collect($options)->where('is_correct', true)->count();

            if ($type === 'mcq_single' && $correctCount > 1) {
                throw ValidationException::withMessages([
                    'options' => 'Only one option can be marked correct for single answer MCQ.',
                ]);
            }

            if ($correctCount === 0) {
                throw ValidationException::withMessages([
                    'options' => 'At least one option must be marked correct.',
                ]);
            }
        }

        return $validated;
    }

    protected function syncOptions(Question $question, array $options, bool $forceCreate = false): void
    {
        if ($forceCreate) {
            $question->options()->delete();
        }

        $optionIds = [];

        foreach ($options as $index => $payload) {
            $data = [
                'label' => $payload['label'] ?? null,
                'value' => $payload['value'],
                'is_correct' => (bool) ($payload['is_correct'] ?? false),
                'position' => $payload['position'] ?? $index,
                'metadata' => $payload['metadata'] ?? null,
            ];

            if (isset($payload['id'])) {
                $option = $question->options()->whereKey($payload['id'])->first();
                if ($option) {
                    $option->update($data);
                    $optionIds[] = $option->id;
                    continue;
                }
            }

            $optionIds[] = $question->options()->create($data)->id;
        }

        if (! empty($optionIds)) {
            $question->options()->whereNotIn('id', $optionIds)->delete();
        } elseif (! $forceCreate) {
            $question->options()->delete();
        }
    }

    protected function ensureAdmin(?User $user): void
    {
        abort_unless($user && $user->isAdmin(), Response::HTTP_FORBIDDEN, 'Admin privileges required.');
    }

    /**
     * @return array<int, string>
     */
    private function normaliseHeader(array $header): array
    {
        return array_map(fn ($value) => Str::of($value)->trim()->lower()->replace(' ', '_')->value(), $header);
    }

    private function rowIsEmpty(array $row): bool
    {
        return empty(array_filter($row, fn ($value) => trim((string) $value) !== ''));
    }

    /**
     * @return array{0: Question, 1: bool}
     */
    private function upsertFromImportRow(array $row, ?int $userId): array
    {
        $categorySlug = Str::of($row['category_slug'] ?? 'general-studies')->slug()->value();
        $category = Category::firstOrCreate(
            ['slug' => $categorySlug],
            ['name' => Str::headline($categorySlug), 'is_active' => true]
        );

        $type = $row['type'] ?: 'mcq_single';
        if (! in_array($type, ['mcq_single', 'mcq_multi', 'integer', 'descriptive'], true)) {
            throw new \RuntimeException("Unsupported question type [{$type}]");
        }

        $options = $this->decodeOptions($row['options'] ?? '[]', $type);

        $payload = [
            'category_id' => $category->id,
            'created_by' => $userId,
            'body' => $row['body'] ?: null,
            'type' => $type,
            'marks' => (int) ($row['marks'] ?: 1),
            'negative_marks' => (float) ($row['negative_marks'] ?: 0),
            'difficulty' => in_array($row['difficulty'], ['easy', 'medium', 'hard'], true)
                ? $row['difficulty']
                : 'easy',
            'tags' => $this->parseTags($row['tags'] ?? ''),
            'metadata' => null,
            'is_active' => true,
        ];

        return DB::transaction(function () use ($row, $payload, $options) {
            $question = Question::updateOrCreate(
                ['title' => $row['title']],
                $payload
            );

            $this->syncOptions($question, $options, true);

            return [$question, $question->wasRecentlyCreated];
        });
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function decodeOptions(string $json, string $type): array
    {
        $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        if (! is_array($decoded)) {
            throw new \RuntimeException('Options column must contain a JSON array.');
        }

        $options = collect($decoded)->map(function ($option, $index) {
            return [
                'label' => $option['label'] ?? ('Option ' . chr(65 + $index)),
                'value' => $option['value'] ?? null,
                'is_correct' => (bool) ($option['is_correct'] ?? false),
                'position' => $option['position'] ?? $index,
            ];
        })->filter(fn ($option) => $option['value'] !== null)->values()->all();

        if (in_array($type, ['mcq_single', 'mcq_multi'], true)) {
            $correct = collect($options)->where('is_correct', true)->count();

            if ($correct === 0) {
                throw new \RuntimeException('At least one correct option is required for MCQ types.');
            }

            if ($type === 'mcq_single' && $correct > 1) {
                throw new \RuntimeException('Only one option can be correct for mcq_single type.');
            }
        }

        return $options;
    }

    /**
     * @return array<int, string>
     */
    private function parseTags(string $raw): array
    {
        return collect(explode('|', $raw))
            ->map(fn ($segment) => trim($segment))
            ->filter()
            ->values()
            ->all();
    }
}
