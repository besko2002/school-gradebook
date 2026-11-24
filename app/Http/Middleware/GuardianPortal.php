<?php

namespace App\Http\Middleware;

use App\Actions\GuardianAccess;
use Closure;
use Illuminate\Http\Request;

class GuardianPortal
{
    public function handle(Request $request, Closure $next)
    {
        $session = app(GuardianAccess::class)->session($request->cookie(GuardianAccess::COOKIE));
        if (!$session) {
            return response()->view('guardian.unavailable', [], 403)
                ->withCookie(cookie()->forget(GuardianAccess::COOKIE, '/guardian'));
        }
        $request->attributes->set('guardian_profile', $session->guardian);
        $request->attributes->set('guardian_session', $session);
        return $next($request);
    }
}
