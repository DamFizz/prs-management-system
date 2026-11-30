<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Logs out accounts that were suspended/deactivated while signed in, keeps pending accounts on the
 * waiting page, and forces seeded/reset accounts to choose their own password first.
 */
class EnsureAccountIsUsable
{
    private const PASSWORD_ROUTES = ['password.change', 'password.change.update', 'logout'];

    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        if (in_array($user->status, [User::STATUS_SUSPENDED, User::STATUS_DEACTIVATED], true)) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => 'Your account is '.strtolower(User::STATUSES[$user->status]).'. Please contact the PRS admin.']);
        }

        if ($user->status === User::STATUS_PENDING && ! $request->routeIs('account.pending', 'logout')) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Your account is waiting for approval.'], 403)
                : redirect()->route('account.pending');
        }

        if ($user->must_change_password && ! $request->routeIs(...self::PASSWORD_ROUTES)) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Please change your password first.'], 403)
                : redirect()->route('password.change');
        }

        return $next($request);
    }
}
