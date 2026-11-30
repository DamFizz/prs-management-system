<?php

use App\Http\Middleware\EnsureAccountIsUsable;
use App\Http\Middleware\EnsurePasskeyEnrolled;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Free hosts (Render) terminate HTTPS at their proxy.
        $middleware->trustProxies(at: '*');

        // WebAuthn ceremonies are protected by their own signed, single-use challenge.
        $middleware->validateCsrfTokens(except: ['telegram/webhook', 'billplz/callback', 'toyyibpay/callback', 'cron/tick', 'webauthn/*']);

        $middleware->web(append: [EnsureAccountIsUsable::class, EnsurePasskeyEnrolled::class]);

        $middleware->alias([
            'permission' => PermissionMiddleware::class,
            'role' => RoleMiddleware::class,
        ]);

        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
