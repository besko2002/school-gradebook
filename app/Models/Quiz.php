<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Quiz extends Model
{
    protected $dateFormat = 'Y-m-d H:i:sP';
    protected $guarded = ['id'];
    protected $hidden = ['questions'];
    protected $casts = ['questions' => 'array', 'published_at' => 'datetime'];

    public function classroom()
    {
        return $this->belongsTo(Classroom::class, 'class_id');
    }

    public function attempts()
    {
        return $this->hasMany(QuizAttempt::class);
    }

    public function studentQuestions(): array
    {
        return array_map(fn ($question) => ['prompt' => $question['prompt'], 'choices' => $question['choices']], $this->questions);
    }
}
