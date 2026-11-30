<x-layouts.guest title="Log in">
    <h1 class="text-xl font-semibold tracking-tight text-ink">Log in</h1>
    <p class="muted mt-1">Use your PRS account email and password.</p>

    @if (\App\Support\Device::isMobile(request()))
    <div x-data="passkeyLogin(@js(['options' => route('webauthn.login.options'), 'login' => route('webauthn.login'), 'skipAuto' => (bool) session('logged_out')]))" x-show="supported" x-cloak class="mt-6">
        <button type="button" class="btn-primary w-full py-2.5" @click="login()" :disabled="busy">
            <x-icon name="fingerprint" class="size-4" />
            <span x-text="busy ? 'Waiting…' : 'Log in with fingerprint / Face ID'"></span>
        </button>
        <template x-if="error"><p class="mt-2 text-xs font-medium text-red-600" x-text="error"></p></template>
        <div class="my-5 flex items-center gap-3 text-xs text-muted">
            <span class="h-px flex-1 bg-line"></span> or use email <span class="h-px flex-1 bg-line"></span>
        </div>
    </div>
    @endif

    <form method="POST" action="{{ route('login') }}" class="mt-6 space-y-4" onsubmit="window.prsRememberEmail && window.prsRememberEmail(this.email.value)">
        @csrf
        <div>
            <label for="email" class="label">Email</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username" class="input">
        </div>
        <div>
            <div class="flex items-center justify-between">
                <label for="password" class="label">Password</label>
                <a href="{{ route('password.request') }}" class="mb-1 text-xs font-medium text-brand-700 hover:text-accent-600">Forgot password?</a>
            </div>
            <input id="password" name="password" type="password" required autocomplete="current-password" class="input">
        </div>
        <label class="flex items-center gap-2 text-sm text-muted">
            <input type="checkbox" name="remember" class="checkbox"> Keep me logged in on this device
        </label>
        <button class="btn-primary w-full py-2.5">Log in</button>
    </form>

    <p class="mt-6 text-center text-sm text-muted">
        New facilitator? <a href="{{ route('register') }}" class="font-medium text-brand-700 hover:text-accent-600">Create an account</a>
    </p>
</x-layouts.guest>
