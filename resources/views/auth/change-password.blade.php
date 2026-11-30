<x-layouts.app title="Change password">
    <x-page-header title="Change password" :subtitle="$forced ? 'Please choose your own password before continuing.' : 'Use a password you don\'t use anywhere else.'" />

    <div class="card card-body max-w-lg">
        @if ($forced)
            <div class="mb-5 flex gap-3 rounded-lg bg-accent-50 p-3 text-sm text-accent-700">
                <x-icon name="lock" class="mt-0.5 size-4 shrink-0" />
                <p>You signed in with a temporary password. Set a new one to continue.</p>
            </div>
        @endif
        <form method="POST" action="{{ route('password.change.update') }}" class="space-y-4">
            @csrf
            @method('PUT')
            <div>
                <label class="label" for="current_password">{{ $forced ? 'Temporary password' : 'Current password' }}</label>
                <input id="current_password" name="current_password" type="password" required autocomplete="current-password" class="input">
                @error('current_password') <p class="error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="label" for="password">New password</label>
                <input id="password" name="password" type="password" required autocomplete="new-password" class="input">
                <p class="hint">At least 8 characters with letters and numbers.</p>
                @error('password') <p class="error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="label" for="password_confirmation">Confirm new password</label>
                <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password" class="input">
            </div>
            <button class="btn-primary">Save password</button>
        </form>
    </div>
</x-layouts.app>
