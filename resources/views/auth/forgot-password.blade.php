<x-layouts.guest title="Forgot password">
    <h1 class="text-xl font-semibold tracking-tight text-ink">Reset your password</h1>
    <p class="muted mt-1">Enter your email and we'll send you a reset link. If you don't receive it, ask the PRS admin to reset your password.</p>

    <form method="POST" action="{{ route('password.email') }}" class="mt-6 space-y-4">
        @csrf
        <div>
            <label for="email" class="label">Email</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus class="input">
        </div>
        <button class="btn-primary w-full py-2.5">Send reset link</button>
    </form>

    <p class="mt-6 text-center text-sm"><a href="{{ route('login') }}" class="font-medium text-brand-700 hover:text-accent-600">Back to log in</a></p>
</x-layouts.guest>
