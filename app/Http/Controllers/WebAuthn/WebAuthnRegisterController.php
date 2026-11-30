<?php

namespace App\Http\Controllers\WebAuthn;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laragear\WebAuthn\Http\Requests\AttestationRequest;
use Laragear\WebAuthn\Http\Requests\AttestedRequest;

/**
 * Registers the phone/computer's built-in fingerprint or face unlock (a passkey) for the
 * signed-in user. The passkey is stored on the device as a "resident key", so later logins
 * need no email or password — just the fingerprint/face.
 */
class WebAuthnRegisterController extends Controller
{
    public function options(AttestationRequest $request): Responsable
    {
        return $request->secureRegistration()->userless()->toCreate();
    }

    public function register(AttestedRequest $request): JsonResponse
    {
        $alias = self::deviceName((string) $request->userAgent());
        $request->save(['alias' => $alias]);

        $request->session()->forget('passkey_skipped');
        AuditLog::record('passkey_added', 'auth', "{$request->user()->name} set up fingerprint / Face ID login on {$alias}");

        return response()->json(['ok' => true, 'email' => $request->user()->email, 'redirect' => session()->pull('url.intended', route('dashboard'))]);
    }

    /**
     * A friendly name like "Android phone" or "iPhone" so people can tell their devices apart.
     */
    public static function deviceName(string $userAgent): string
    {
        return match (true) {
            str_contains($userAgent, 'iPhone') => 'iPhone',
            str_contains($userAgent, 'iPad') => 'iPad',
            str_contains($userAgent, 'Android') => 'Android phone',
            str_contains($userAgent, 'Windows') => 'Windows PC',
            str_contains($userAgent, 'Macintosh') => 'Mac',
            str_contains($userAgent, 'Linux') => 'Linux PC',
            default => 'Device',
        }.' · '.now()->format('j M Y');
    }

    public function destroy(Request $request, string $credential): RedirectResponse
    {
        $deleted = $request->user()->webAuthnCredentials()->whereKey($credential)->first();

        if ($deleted) {
            $deleted->delete();
            AuditLog::record('passkey_removed', 'auth', "{$request->user()->name} removed fingerprint / Face ID login for {$deleted->alias}");
        }

        return back()->with('success', 'Device removed. It can no longer log in with fingerprint / Face ID.');
    }
}
