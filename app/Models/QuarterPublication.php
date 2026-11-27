<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QuarterPublication extends Model
{
    public $timestamps = false;
    protected $guarded = ['id'];
    protected $hidden = ['snapshot'];
    protected $dateFormat = 'Y-m-d H:i:sP';
    protected $casts = ['snapshot' => 'array', 'published_at' => 'datetime'];
    public function gradebook() { return $this->belongsTo(QuarterGradebook::class, 'quarter_gradebook_id'); }
    public function corrections() { return $this->hasMany(QuarterCorrectionRevision::class); }
}
