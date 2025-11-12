<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Chat;
use App\Models\ExamAttempt;
use App\Models\ExamEnrollment;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'role',
        'phone',
        'avatar_path',
        'metadata',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'metadata' => 'array',
            'role' => UserRole::class,
        ];
    }

    /**
     * Categories managed by the instructor.
     */
    public function categoriesManaged(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'category_instructor', 'instructor_id', 'category_id')
            ->withPivot(['assigned_by', 'assigned_at', 'metadata'])
            ->withTimestamps();
    }

    /**
     * Students assigned to the instructor.
     */
    public function studentsAssigned(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'instructor_student', 'instructor_id', 'student_id')
            ->withPivot(['category_id', 'assigned_by', 'assigned_at', 'metadata'])
            ->withTimestamps();
    }

    /**
     * Instructors assigned to the student.
     */
    public function instructors(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'instructor_student', 'student_id', 'instructor_id')
            ->withPivot(['category_id', 'assigned_by', 'assigned_at', 'metadata'])
            ->withTimestamps();
    }

    /**
     * Enrollments purchased by the student.
     */
    public function examEnrollments(): HasMany
    {
        return $this->hasMany(ExamEnrollment::class);
    }

    /**
     * Attempts by the user.
     */
    public function examAttempts(): HasMany
    {
        return $this->hasMany(ExamAttempt::class);
    }

    /**
     * Chats created by the student.
     */
    public function chatsAsStudent(): HasMany
    {
        return $this->hasMany(Chat::class, 'student_id');
    }

    /**
     * Chats handled by the instructor.
     */
    public function chatsAsInstructor(): HasMany
    {
        return $this->hasMany(Chat::class, 'instructor_id');
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    public function isInstructor(): bool
    {
        return $this->role === UserRole::Instructor;
    }

    public function isStudent(): bool
    {
        return $this->role === UserRole::Student;
    }
}
