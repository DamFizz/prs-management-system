<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Services\WebPushService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
            'passkeys' => $request->user()->webAuthnCredentials()->whereEnabled()->latest()->get(),
            'pushKey' => app(WebPushService::class)->isConfigured() ? config('services.webpush.public_key') : null,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);

        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:30'],
        ]);

        $user->update($data);
        AuditLog::record('profile_updated', 'members', "{$user->name} updated their profile");

        return back()->with('success', 'Profile saved.');
    }
}
