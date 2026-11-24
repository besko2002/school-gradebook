<?php

namespace App\Actions;

use App\Models\{Guardian, GuardianSession};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GuardianAccess
{
    public const COOKIE = 'school_gradebook_guardian';

    public function issue(Guardian $guardian, int $days, int $adminId): string
    {
        return DB::transaction(function () use ($guardian, $days, $adminId) {
            $locked = Guardian::whereKey($guardian->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->links()->whereNull('revoked_at')->exists(), 422, 'Link at least one student before issuing access.');
            abort_unless($days >= 1 && $days <= 90, 422);
            $token = Str::random(64);
            $locked->update([
                'access_token_hash' => hash('sha256', $token), 'access_version' => $locked->access_version + 1,
                'access_expires_at' => now()->addDays($days), 'redeemed_at' => null, 'revoked_at' => null, 'issued_by' => $adminId,
            ]);
            return $token;
        });
    }

    public function revoke(Guardian $guardian): void
    {
        DB::transaction(function () use ($guardian) {
            $locked = Guardian::whereKey($guardian->id)->lockForUpdate()->firstOrFail();
            $locked->update(['access_token_hash' => null, 'revoked_at' => now(), 'access_version' => $locked->access_version + 1]);
        });
    }

    public function available(string $token): bool
    {
        $guardian = Guardian::where('access_token_hash', hash('sha256', $token))->first();
        return $guardian && $guardian->accessIsActive() && !$guardian->redeemed_at;
    }

    public function redeem(string $token): array
    {
        return DB::transaction(function () use ($token) {
            $guardian = Guardian::where('access_token_hash', hash('sha256', $token))->lockForUpdate()->first();
            abort_unless($guardian && $guardian->accessIsActive() && !$guardian->redeemed_at, 404, 'This guardian link is unavailable. Ask the school for a new link.');
            abort_unless($guardian->links()->whereNull('revoked_at')->exists(), 403);
            $rawSession = Str::random(64);
            $session = GuardianSession::create([
                'guardian_id' => $guardian->id, 'session_hash' => hash('sha256', $rawSession),
                'access_version' => $guardian->access_version, 'expires_at' => $guardian->access_expires_at,
                'created_at' => now(),
            ]);
            // One-use exchange. The access-link token never authenticates subsequent requests.
            $guardian->update(['access_token_hash' => null, 'redeemed_at' => now()]);
            return [$rawSession, $session];
        });
    }

    public function session(?string $raw): ?GuardianSession
    {
        if (!$raw || strlen($raw) !== 64) return null;
        $session = GuardianSession::where('session_hash', hash('sha256', $raw))->with('guardian')->first();
        if (!$session || !$session->guardian->accessIsActive()
            || now()->greaterThanOrEqualTo($session->expires_at)
            || $session->access_version !== $session->guardian->access_version) return null;
        return $session;
    }
}
