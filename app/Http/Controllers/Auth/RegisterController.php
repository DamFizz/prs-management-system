<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\User;
use App\Support\Access;
use App\Support\NameMatch;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RegisterController extends Controller
{
    public function create(): View
    {
        return view('auth.register');
    }

    /**
     * Self-registration always creates a Facilitator. Only name, email and password are read from
     * the request — any "role", "status" or permission field sent by the browser is ignored.
     */
    public function store(Request $request): RedirectResponse
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);

        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ], [
            'email.unique' => 'An account with this email already exists. Try logging in or reset your password.',
        ]);

        // People often register again with another email. One person, one account.
        if ($existing = NameMatch::existingAccount($data['name'])) {
            throw ValidationException::withMessages(['name' => 'An account for "'.$existing->name.'" already exists (registered '
                .$existing->created_at->format('j M Y').' with '.NameMatch::maskEmail($existing->email).'). '
                .'Log in with that account, or use "Forgot password". If you are a different person with the same name, ask a teacher or MT to create your account.']);
        }

        $needsApproval = (bool) Setting::get('registration.require_approval');

        $user = DB::transaction(function () use ($data, $needsApproval) {
            $user = User::create([
                'name' => trim($data['name']),
                'email' => $data['email'],
                'password' => $data['password'],
                'status' => $needsApproval ? User::STATUS_PENDING : User::STATUS_ACTIVE,
            ]);
            $user->assignRole(Access::FACILITATOR);

            return $user;
        });

        event(new Registered($user));
        AuditLog::record('register', 'auth', "{$user->name} registered as facilitator", null, $user->id);

        Auth::login($user);
        $request->session()->regenerate();

        return $needsApproval
            ? redirect()->route('account.pending')
            : redirect()->route('dashboard')->with('success', 'Welcome to PRS, '.$user->name.'!');
    }

    public function pending(Request $request): View|RedirectResponse
    {
        if ($request->user()->status !== User::STATUS_PENDING) {
            return redirect()->route('dashboard');
        }

        return view('auth.pending');
    }
}
