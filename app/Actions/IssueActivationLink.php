<?php

namespace App\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class IssueActivationLink
{
    /**
     * Issue a fresh single-use activation link for an account.
     *
     * The raw token is returned to the caller exactly once. Only its SHA-256
     * hash is persisted, so the link cannot be recovered from the database.
     *
     * @return string raw activation token
     */
    public function execute(User $user, int $ttlHours = 48): string
    {
        $token = Str::random(64);

        $user->forceFill([
            'activation_token_hash' => hash('sha256', $token),
            'activation_expires_at' => now()->addHours($ttlHours),
            'is_active' => false,
        ])->save();

        return $token;
    }
}
