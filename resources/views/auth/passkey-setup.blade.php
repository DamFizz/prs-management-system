<x-layouts.guest title="Set up fingerprint / Face ID">
    <div x-data="passkeySetup(@js(['options' => route('webauthn.register.options'), 'register' => route('webauthn.register')]))" class="text-center">
        <div class="mx-auto mb-4 grid size-14 place-items-center rounded-2xl bg-brand-50 text-brand-700">
            <x-icon name="fingerprint" class="size-8" />
        </div>
        <h1 class="text-xl font-semibold tracking-tight text-ink">Set up fingerprint / Face ID</h1>
        <p class="muted mt-1">Hi {{ auth()->user()->name }}! Next time, log in with one touch — no email or password.</p>

        <template x-if="error">
            <p class="mt-4 rounded-lg bg-red-50 px-3 py-2 text-left text-sm text-red-700" x-text="error"></p>
        </template>

        <div class="mt-6" x-show="state === 'checking'"><p class="text-sm text-muted">Checking this device…</p></div>

        <div class="mt-6 space-y-3" x-show="state === 'ready'" x-cloak>
            <template x-if="!done">
                <button type="button" class="btn-primary w-full py-2.5" @click="enroll()" :disabled="busy">
                    <x-icon name="fingerprint" class="size-4" />
                    <span x-text="busy ? 'Waiting for your fingerprint / face…' : 'Set up now'"></span>
                </button>
            </template>
            <template x-if="done">
                <p class="rounded-lg bg-emerald-50 px-3 py-2 text-sm font-medium text-emerald-700">✓ Done! Taking you to PRS…</p>
            </template>
            <p class="text-xs text-muted">Your phone will ask for your fingerprint, face or screen lock. Your fingerprint never leaves your phone — PRS only stores a secure key.</p>
            <template x-if="!done">
                <div class="rounded-lg bg-surface p-3 text-left text-xs text-muted">
                    <p class="font-medium text-ink">Fingerprint sensor not responding?</p>
                    <p class="mt-1">Some phones (often with an under-screen sensor) don't allow the fingerprint for websites. In the prompt, choose <b>Use screen lock</b> / <b>PIN</b> instead — it works the same. Or just carry on with your password:</p>
                    <form method="POST" action="{{ route('passkeys.skip') }}" class="mt-2">
                        @csrf
                        <button class="btn-secondary btn-sm w-full">Skip — use my password on this phone</button>
                    </form>
                </div>
            </template>
        </div>

        <div class="mt-6 space-y-3 text-left" x-show="state === 'unavailable' || state === 'unsupported'" x-cloak>
            <div class="rounded-lg bg-surface p-3 text-sm text-muted">
                <span x-show="state === 'unavailable'">This device doesn't have fingerprint or face unlock turned on.</span>
                <span x-show="state === 'unsupported'">This browser can't use fingerprint / Face ID. Try Chrome (Android) or Safari (iPhone).</span>
                You can keep using your password on this device.
            </div>
            <form method="POST" action="{{ route('passkeys.skip') }}">
                @csrf
                <button class="btn-primary w-full py-2.5">Continue with password</button>
            </form>
            <button type="button" class="btn-ghost btn-sm w-full" x-show="state === 'unavailable'" @click="enroll()" :disabled="busy">Try setting it up anyway</button>
        </div>

        <form method="POST" action="{{ route('logout') }}" class="mt-6">
            @csrf
            <button class="text-xs font-medium text-muted hover:text-ink">Log out</button>
        </form>
    </div>
</x-layouts.guest>
