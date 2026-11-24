<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QuarterGradebook extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['weights' => 'array', 'roster' => 'array'];

    public function classroom() { return $this->belongsTo(Classroom::class, 'class_id'); }
    public function quarter() { return $this->belongsTo(Quarter::class); }
    public function assessments() { return $this->hasMany(Assessment::class); }
    public function publication() { return $this->hasOne(QuarterPublication::class); }
}
