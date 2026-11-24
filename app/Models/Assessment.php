<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Assessment extends Model
{
    use HasFactory;

    public const CATEGORIES = [
        'general' => 'General',
        'quiz' => 'Quizzes',
        'project' => 'Projects',
        'exam' => 'Exams',
    ];

    protected $fillable = [
        'class_id', 'teacher_id', 'title', 'max_score', 'category', 'status', 'published_at', 'published_by', 'quarter_gradebook_id', 'source_quiz_id',
    ];

    protected $casts = [
        'max_score' => 'integer',
        'published_at' => 'datetime',
    ];

    // ---- Relationships ----

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class, 'class_id');
    }

    public function quarterGradebook(): BelongsTo
    {
        return $this->belongsTo(QuarterGradebook::class);
    }

    public function sourceQuiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class, 'source_quiz_id');
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    public function grades(): HasMany
    {
        return $this->hasMany(Grade::class, 'assessment_id');
    }

    // ---- Business methods ----

    public function canBePublishedBy(User $teacher): bool
    {
        return $this->classroom->teacher_id === $teacher->id;
    }

    public function hasUngradedStudents(): bool
    {
        // Snapshot roster is the grades rows created at assessment creation time
        if ($this->grades()->count() === 0) {
            return true;
        }

        return $this->grades()->whereNull('score')->exists();
    }
}
