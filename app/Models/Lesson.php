<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Lesson extends Model
{
    protected $dateFormat = 'Y-m-d H:i:sP';
    protected $guarded = ['id'];
    protected $hidden = ['attachment_path'];
    protected $casts = ['published_at' => 'datetime'];

    public function classroom()
    {
        return $this->belongsTo(Classroom::class, 'class_id');
    }
}
