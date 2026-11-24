<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Grade extends Model
{
    use HasFactory;

    protected $fillable = [
        'assessment_id', 'student_id', 'score', 'graded_at', 'graded_by',
    ];

    protected $casts = [
        'score' => 'integer',
        'graded_at' => 'datetime',
    ];

    // ---- Relationships ----

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class, 'assessment_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function grader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'graded_by');
    }

    // ---- Business methods ----

    public function isPublished(): bool
    {
        return $this->assessment->status === 'published';
    }

    public function canBeModified(): bool
    {
        return $this->assessment->status !== 'published';
    }
}
