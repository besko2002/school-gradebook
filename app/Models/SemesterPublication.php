<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SemesterPublication extends Model
{
    public $timestamps = false;
    protected $guarded = ['id'];
    protected $hidden = ['snapshot'];
    protected $dateFormat = 'Y-m-d H:i:sP';
    protected $casts = ['snapshot' => 'array', 'published_at' => 'datetime'];
    public function classroom() { return $this->belongsTo(Classroom::class, 'class_id'); }
    public function corrections() { return $this->hasMany(SemesterCorrectionRevision::class); }
}
