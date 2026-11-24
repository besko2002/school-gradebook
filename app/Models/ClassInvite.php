<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClassInvite extends Model
{
    protected $fillable = ['class_id', 'teacher_id', 'token_hash', 'expires_at', 'revoked_at', 'accepted_at'];

    protected $casts = [
        'expires_at' => 'datetime',
        'revoked_at' => 'datetime',
        'accepted_at' => 'datetime',
    ];

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class, 'class_id');
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function isUsable(): bool
    {
        return !$this->revoked_at && !$this->accepted_at && $this->expires_at->isFuture();
    }
}
