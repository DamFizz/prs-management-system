<?php

namespace App\Http\Controllers\WebAuthn;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\JsonResponse;
use Laragear\WebAuthn\Http\Requests\AssertedRequest;
use Laragear\WebAuthn\Http\Requests\AssertionRequest;

/**
 * One-tap login with the fingerprint / face unlock registered on this device.
 */
class WebAuthnLoginController extends Controller
{
    /**
     * When the phone remembers the account's email we send the matching key IDs ("allowCredentials").
     * Some Android phones store keys that can only be found this way — without it they report
     * "No passkeys available".
     */
    public function options(AssertionRequest $request): Responsable
    {
        $request->validate(['email' => ['nullable', 'email', 'max:190']]);

        return $request->secureLogin()->toVerify(
            $request->filled('email') ? ['email' => strtolower(trim((string) $request->input('email')))] : []
        );
    }

    public function login(AssertedRequest $request): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->login(remember: true, callbacks: fn (User $user) => ! in_array($user->status, [User::STATUS_SUSPENDED, User::STATUS_DEACTIVATED], true));

        if (! $user) {
            return response()->json(['message' => 'This fingerprint / Face ID is not linked to an active PRS account. Log in with your email and password.'], 422);
        }

        $user->forceFill(['last_login_at' => now()])->save();
        AuditLog::record('login', 'auth', "{$user->name} signed in with fingerprint / Face ID");

        return response()->json(['ok' => true, 'email' => $user->email, 'redirect' => session()->pull('url.intended', route('dashboard'))]);
    }
}
