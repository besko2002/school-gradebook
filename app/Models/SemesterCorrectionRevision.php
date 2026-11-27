<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SemesterCorrectionRevision extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $hidden = ['snapshot'];

    protected $casts = [
        'previous_result' => 'array',
        'result' => 'array',
        'snapshot' => 'array',
        'corrected_at' => 'datetime',
    ];

    public function publication(): BelongsTo
    {
        return $this->belongsTo(SemesterPublication::class, 'semester_publication_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function quarterRevision(): BelongsTo
    {
        return $this->belongsTo(QuarterCorrectionRevision::class, 'quarter_correction_revision_id');
    }
}
