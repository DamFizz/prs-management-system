<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PasskeySetupController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        if ($request->user()->hasPasskey()) {
            return redirect()->route('dashboard');
        }

        return view('auth.passkey-setup');
    }

    /** Remembers on this phone that fingerprint setup was skipped, so it isn't asked every login. */
    public const SKIP_COOKIE = 'prs_passkey_skip';

    /**
     * For phones without working fingerprint / face unlock (some under-screen sensors refuse
     * websites): continue with password. This phone won't be asked again for a year; the person
     * can still set it up any time from their profile.
     */
    public function skip(Request $request): RedirectResponse
    {
        $request->session()->put('passkey_skipped', true);
        AuditLog::record('passkey_skipped', 'auth', "{$request->user()->name} chose to use password on this phone (no fingerprint / Face ID)");

        return redirect()->intended(route('dashboard'))
            ->withCookie(cookie(self::SKIP_COOKIE, (string) $request->user()->id, 60 * 24 * 365));
    }
}
