<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Exam extends Model
{
    use HasFactory;

    protected $fillable = [
        'category_id',
        'created_by',
        'title',
        'slug',
        'description',
        'type',
        'duration_minutes',
        'has_negative_marking',
        'default_negative_mark',
        'max_attempts',
        'randomization_mode',
        'shuffle_questions',
        'shuffle_options',
        'available_from',
        'available_to',
        'is_published',
        'price',
        'metadata',
    ];

    protected $casts = [
        'has_negative_marking' => 'boolean',
        'shuffle_questions' => 'boolean',
        'shuffle_options' => 'boolean',
        'is_published' => 'boolean',
        'available_from' => 'datetime',
        'available_to' => 'datetime',
        'metadata' => 'array',
        'price' => 'decimal:2',
        'default_negative_mark' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::creating(function (Exam $exam): void {
            if (empty($exam->slug)) {
                $exam->slug = Str::slug($exam->title . '-' . Str::random(6));
            }
        });
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function blueprintRules(): HasMany
    {
        return $this->hasMany(ExamBlueprintRule::class)->orderBy('position');
    }

    public function questions(): BelongsToMany
    {
        return $this->belongsToMany(Question::class, 'exam_question')
            ->withPivot(['position', 'marks_override', 'negative_mark_override', 'metadata'])
            ->withTimestamps()
            ->orderBy('exam_question.position');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(ExamEnrollment::class);
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(ExamAttempt::class);
    }

    public function scopePublished($query)
    {
        return $query->where('is_published', true);
    }

    public function isMock(): bool
    {
        return $this->type === 'mock';
    }

    public function isGrand(): bool
    {
        return $this->type === 'grand';
    }
}
