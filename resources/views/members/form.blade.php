<x-layouts.app :title="$member->exists ? 'Edit account' : 'New account'">
    <x-page-header :title="$member->exists ? 'Edit '.$member->name : 'New account'" :back="$member->exists ? route('members.show', $member) : route('members.index')"
        :subtitle="$member->exists ? null : 'A temporary password will be generated. The person must change it at first login.'" />

    @php($me = auth()->user())
    <form method="POST" action="{{ $member->exists ? route('members.update', $member) : route('members.store') }}" class="grid gap-5 lg:grid-cols-3">
        @csrf
        @if ($member->exists) @method('PUT') @endif
        <div class="card card-body space-y-4 lg:col-span-2">
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2"><label class="label" for="name">Full name</label><input id="name" name="name" class="input" required value="{{ old('name', $member->name) }}"></div>
                <div><label class="label" for="email">Email</label><input id="email" type="email" name="email" class="input" required value="{{ old('email', $member->email) }}"></div>
                <div><label class="label" for="phone">Phone</label><input id="phone" name="phone" class="input" value="{{ old('phone', $member->phone) }}"></div>
                <div class="sm:col-span-2">
                    <p class="label">Roles <span class="font-normal text-muted">— tick one or more (e.g. MT + Bendahari)</span></p>
                    @php($picked = old('roles', $roles))
                    <div class="flex flex-wrap gap-2">
                        @foreach (\App\Support\Access::roles() as $key => $r)
                            @if ($r['level'] <= $me->level())
                                <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-line px-3 py-2 text-sm has-[:checked]:border-primary has-[:checked]:bg-brand-100 has-[:checked]:text-brand-900 has-[:checked]:ring-1 has-[:checked]:ring-primary">
                                    <input type="checkbox" name="roles[]" value="{{ $key }}" class="checkbox" @checked(in_array($key, $picked, true))>
                                    {{ $r['label'] }}
                                </label>
                            @endif
                        @endforeach
                    </div>
                    @error('roles') <p class="error">Choose at least one role.</p> @enderror
                </div>
                <div>
                    <label class="label" for="status">Status</label>
                    <select id="status" name="status" class="input" required>
                        @foreach (\App\Models\User::STATUSES as $key => $label)
                            <option value="{{ $key }}" @selected(old('status', $member->status) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            @unless ($member->exists && $member->is(auth()->user()))
            <div class="space-y-3 border-t border-line pt-4">
                <div class="sm:w-1/2">
                    <label class="label" for="new_password">{{ $member->exists ? 'Set a new password' : 'Password' }} <span class="font-normal text-muted">(optional)</span></label>
                    <input id="new_password" name="new_password" type="text" autocomplete="off" class="input" placeholder="e.g. amzar123">
                    <p class="hint">{{ $member->exists ? 'Leave empty to keep the current password.' : 'Leave empty to generate a random temporary password.' }} At least 8 characters with letters and numbers.</p>
                    @error('new_password') <p class="error">{{ $message }}</p> @enderror
                </div>
                <label class="flex items-center gap-2 text-sm">
                    <input type="hidden" name="must_change_password" value="0">
                    <input type="checkbox" name="must_change_password" value="1" class="checkbox" checked>
                    Must change this password at next login
                </label>
            </div>
            @endunless
            <div class="border-t border-line pt-4">
                <button class="btn-primary">{{ $member->exists ? 'Save changes' : 'Create account' }}</button>
            </div>
        </div>

        <div class="card card-body">
            <p class="card-title">Extra permissions</p>
            <p class="mb-3 text-xs text-muted">On top of the role. Use this for e.g. the MT finance team (payments + Telegram).</p>
            @php($selected = old('permissions', $direct))
            <div class="space-y-4">
                @foreach (\App\Support\Access::PERMISSIONS as $group => $permissions)
                    <div>
                        <p class="stat-label mb-1.5">{{ $group }}</p>
                        @foreach ($permissions as $key => $label)
                            @php($allowed = $me->can($key) || in_array($key, \App\Support\Access::PARTICIPANT_ONLY, true))
                            <label class="flex items-start gap-2 py-1 text-sm {{ $allowed ? '' : 'opacity-50' }}">
                                <input type="checkbox" name="permissions[]" value="{{ $key }}" class="checkbox mt-0.5" @checked(in_array($key, $selected, true)) @disabled(! $allowed)>
                                <span>{{ $label }}</span>
                            </label>
                            @if (! $allowed && in_array($key, $selected, true))
                                <input type="hidden" name="permissions[]" value="{{ $key }}">
                            @endif
                        @endforeach
                    </div>
                @endforeach
            </div>
        </div>
    </form>
</x-layouts.app>
