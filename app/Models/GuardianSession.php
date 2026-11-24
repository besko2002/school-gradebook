<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GuardianSession extends Model
{
    public $timestamps = false;
    protected $guarded = ['id'];
    protected $hidden = ['session_hash'];
    protected $dateFormat = 'Y-m-d H:i:sP';
    protected $casts = ['access_version' => 'integer', 'expires_at' => 'datetime', 'created_at' => 'datetime'];

    public function guardian()
    {
        return $this->belongsTo(Guardian::class);
    }
}
