<x-layouts.app title="My profile">
    <x-page-header title="My profile" />

    <div class="grid max-w-3xl gap-5">
        <form method="POST" action="{{ route('profile.update') }}" class="card card-body space-y-4">
            @csrf @method('PATCH')
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2"><label class="label" for="name">Full name</label><input id="name" name="name" class="input" required value="{{ old('name', $user->name) }}"></div>
                <div><label class="label" for="email">Email</label><input id="email" name="email" type="email" class="input" required value="{{ old('email', $user->email) }}"></div>
                <div><label class="label" for="phone">Phone</label><input id="phone" name="phone" class="input" value="{{ old('phone', $user->phone) }}"></div>
            </div>
            <p class="text-xs text-muted">Role: <b>{{ $user->roleLabel() }}</b> — roles are managed by the PRS admin.</p>
            <button class="btn-primary">Save profile</button>
        </form>

        <div class="card card-body space-y-3" x-data="passkeySetup(@js(['options' => route('webauthn.register.options'), 'register' => route('webauthn.register'), 'after' => route('profile.edit')]))">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <p class="card-title">Fingerprint / Face ID login</p>
                    <p class="text-xs text-muted">Devices that can log in to your account with one touch.</p>
                </div>
                @if (\App\Support\Device::isMobile(request()))
                    <button type="button" class="btn-secondary btn-sm shrink-0" x-show="state === 'ready' || state === 'unavailable'" @click="enroll()" :disabled="busy">
                        <x-icon name="plus" class="size-4" /> Add this device
                    </button>
                @endif
            </div>
            <template x-if="error"><p class="text-xs font-medium text-red-600" x-text="error"></p></template>
            @forelse ($passkeys as $passkey)
                <div class="flex items-center justify-between gap-3 rounded-lg border border-line px-3 py-2">
                    <div class="flex items-center gap-2 text-sm">
                        <x-icon name="fingerprint" class="size-4 text-brand-700" />
                        <span>{{ $passkey->alias ?? 'Device' }}</span>
                    </div>
                    <form method="POST" action="{{ route('passkeys.destroy', $passkey->id) }}" onsubmit="return confirm('Remove this device? It will need the password next time.')">
                        @csrf @method('DELETE')
                        <button class="btn-ghost btn-sm text-red-600" title="Remove"><x-icon name="trash" class="size-4" /></button>
                    </form>
                </div>
            @empty
                <p class="text-sm text-muted">No devices yet.</p>
            @endforelse
        </div>

        <div class="card card-body space-y-4">
            <p class="card-title">Notifications on this device</p>
            @include('attendance.partials.push-toggle', ['pushKey' => $pushKey])
        </div>

        <div class="card card-body flex items-center justify-between gap-4">
            <div class="min-w-0">
                <p class="card-title">Password</p>
                <p class="text-xs text-muted">Change the password you use to log in.</p>
            </div>
            <a href="{{ route('password.change') }}" class="btn-secondary btn-sm">Change password</a>
        </div>
    </div>
</x-layouts.app>
