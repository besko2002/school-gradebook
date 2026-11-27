<?php

use App\Http\Middleware\ProtectGradebookSession;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $trustedProxy = env('GRADEBOOK_TRUSTED_PROXY');
        if (is_string($trustedProxy) && filter_var($trustedProxy, FILTER_VALIDATE_IP)) {
            $middleware->trustProxies(at: [$trustedProxy], headers: \Illuminate\Http\Request::HEADER_X_FORWARDED_PROTO);
        }
        $middleware->web(append: [ProtectGradebookSession::class]);
        $middleware->alias([
            'role' => \App\Http\Middleware\EnsureUserHasRole::class,
            'csrf' => \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
