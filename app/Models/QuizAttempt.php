<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QuizAttempt extends Model
{
    protected $dateFormat = 'Y-m-d H:i:sP';
    protected $guarded = ['id'];
    protected $hidden = ['score'];
    protected $casts = [
        'answers' => 'array', 'started_at' => 'datetime', 'deadline_at' => 'datetime',
        'submitted_at' => 'datetime', 'released_at' => 'datetime',
    ];

    public function quiz()
    {
        return $this->belongsTo(Quiz::class);
    }

    public function student()
    {
        return $this->belongsTo(User::class, 'student_id');
    }
}
