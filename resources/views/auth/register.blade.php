<x-layouts.guest title="Register">
    <h1 class="text-xl font-semibold tracking-tight text-ink">Create a facilitator account</h1>
    <p class="muted mt-1">For PRS members without a position. Teachers and MT get their accounts from the admin.</p>

    <form method="POST" action="{{ route('register') }}" class="mt-6 space-y-4" x-data="{ show: false }">
        @csrf
        <div>
            <label for="name" class="label">Full name</label>
            <input id="name" name="name" type="text" value="{{ old('name') }}" required autofocus autocomplete="name" class="input" placeholder="As in your IC / student card">
            @error('name') <p class="error">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="email" class="label">Email</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="email" class="input">
            @error('email') <p class="error">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="password" class="label">Password</label>
            <input id="password" name="password" :type="show ? 'text' : 'password'" required autocomplete="new-password" class="input">
            <p class="hint">At least 8 characters with letters and numbers.</p>
            @error('password') <p class="error">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="password_confirmation" class="label">Confirm password</label>
            <input id="password_confirmation" name="password_confirmation" :type="show ? 'text' : 'password'" required autocomplete="new-password" class="input">
        </div>
        <label class="flex items-center gap-2 text-sm text-muted">
            <input type="checkbox" x-model="show" class="checkbox"> Show passwords
        </label>
        <button class="btn-primary w-full py-2.5">Create account</button>
    </form>

    <p class="mt-6 text-center text-sm text-muted">
        Already registered? <a href="{{ route('login') }}" class="font-medium text-brand-700 hover:text-accent-600">Log in</a>
    </p>
</x-layouts.guest>
