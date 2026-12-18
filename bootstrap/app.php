<?php

use App\Http\Controllers\CronController;
use App\Http\Middleware\CheckMaintenance;
use App\Http\Middleware\EnsureAccountIsUsable;
use App\Http\Middleware\EnsurePasskeyEnrolled;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // Machine pings (cron-job.org): outside the "web" group, so no cookies or session — the free
        // cron service fails a job whose reply is more than a few bytes.
        then: function () {
            Route::get('/ping', fn () => response('ok', 200, ['Content-Type' => 'text/plain']))->name('ping');
            Route::match(['get', 'post'], '/cron/tick', CronController::class)->middleware('throttle:30,1')->name('cron.tick');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Free hosts (Render) terminate HTTPS at their proxy.
        $middleware->trustProxies(at: '*');

        // WebAuthn ceremonies are protected by their own signed, single-use challenge.
        $middleware->validateCsrfTokens(except: ['telegram/webhook', 'billplz/callback', 'toyyibpay/callback', 'cron/tick', 'webauthn/*']);

        $middleware->web(append: [EnsureAccountIsUsable::class, EnsurePasskeyEnrolled::class, CheckMaintenance::class]);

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

        // Database down (e.g. the free Neon database reached its monthly limit): a calm page, not a crash.
        $exceptions->render(function (Throwable $e, Request $request) {
            $pdo = $e instanceof PDOException ? $e : ($e->getPrevious() instanceof PDOException ? $e->getPrevious() : null);
            $state = $pdo ? (string) ($pdo->errorInfo[0] ?? $pdo->getCode()) : '';
            if ($pdo === null || ! (str_starts_with($state, '08') || str_contains($pdo->getMessage(), 'exceeded the quota') || str_contains($pdo->getMessage(), 'Connection refused'))) {
                return null;
            }

            return $request->expectsJson()
                ? response()->json(['message' => 'The database is not reachable right now. Please try again later.'], 503)
                : response()->view('errors.database', [], 503);
        });
    })->create();
