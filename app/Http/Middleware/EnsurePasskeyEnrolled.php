<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Auth\PasskeySetupController;
use App\Models\Setting;
use App\Models\User;
use App\Support\Device;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * After signing in on a phone or tablet, everyone must set up fingerprint / Face ID before using
 * PRS. PCs and laptops are never asked. Phones without fingerprint or face unlock can continue
 * with password only (for that session).
 */
class EnsurePasskeyEnrolled
{
    private const ALLOWED_ROUTES = [
        'passkeys.setup', 'passkeys.skip', 'webauthn.register.options', 'webauthn.register',
        'logout', 'password.change', 'password.change.update', 'account.pending',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        if (! $user
            || $request->routeIs(...self::ALLOWED_ROUTES)
            || $user->must_change_password
            || $user->status !== User::STATUS_ACTIVE
            || $request->session()->get('passkey_skipped')
            || (string) $request->cookie(PasskeySetupController::SKIP_COOKIE) === (string) $user->id
            || ! Device::isMobile($request)
            || ! Setting::get('auth.require_passkey')
            || $user->hasPasskey()) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Set up fingerprint / Face ID first.'], 403);
        }

        if ($request->isMethod('GET')) {
            $request->session()->put('url.intended', $request->fullUrl());
        }

        return redirect()->route('passkeys.setup');
    }
}
