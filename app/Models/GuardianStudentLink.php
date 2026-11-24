<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GuardianStudentLink extends Model
{
    protected $guarded = ['id'];
    protected $dateFormat = 'Y-m-d H:i:sP';
    protected $casts = ['revoked_at' => 'datetime'];

    public function student()
    {
        return $this->belongsTo(User::class, 'student_id');
    }
}
