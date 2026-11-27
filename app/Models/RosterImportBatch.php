<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RosterImportBatch extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'previewed_at' => 'datetime',
        'committed_at' => 'datetime',
    ];

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    public function rows(): HasMany
    {
        return $this->hasMany(RosterImportRow::class, 'batch_id');
    }
}
