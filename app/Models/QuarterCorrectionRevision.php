<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuarterCorrectionRevision extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $hidden = ['snapshot'];

    protected $casts = [
        'previous_result' => 'array',
        'result' => 'array',
        'changes' => 'array',
        'snapshot' => 'array',
        'corrected_at' => 'datetime',
    ];

    public function publication(): BelongsTo
    {
        return $this->belongsTo(QuarterPublication::class, 'quarter_publication_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function correctedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'corrected_by');
    }
}
