<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamAttemptAnswer extends Model
{
    use HasFactory;

    protected $fillable = [
        'exam_attempt_id',
        'question_id',
        'question_option_id',
        'selected_option_ids',
        'answer_text',
        'is_marked_for_review',
        'is_correct',
        'time_spent_seconds',
        'marks_awarded',
        'metadata',
    ];

    protected $casts = [
        'selected_option_ids' => 'array',
        'is_marked_for_review' => 'boolean',
        'is_correct' => 'boolean',
        'metadata' => 'array',
        'marks_awarded' => 'decimal:2',
    ];

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(ExamAttempt::class, 'exam_attempt_id');
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }

    public function option(): BelongsTo
    {
        return $this->belongsTo(QuestionOption::class, 'question_option_id');
    }
}
