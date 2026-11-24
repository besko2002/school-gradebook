<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Guardian extends Model
{
    protected $guarded = ['id'];
    protected $hidden = ['access_token_hash'];
    protected $dateFormat = 'Y-m-d H:i:sP';
    protected $casts = ['access_version' => 'integer', 'access_expires_at' => 'datetime', 'redeemed_at' => 'datetime', 'revoked_at' => 'datetime'];

    public function links()
    {
        return $this->hasMany(GuardianStudentLink::class);
    }

    public function accessIsActive(): bool
    {
        return !$this->revoked_at && $this->access_expires_at && now()->lessThan($this->access_expires_at);
    }
}
