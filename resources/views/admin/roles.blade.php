@php($A = \App\Support\Access::class)
<x-layouts.app title="Roles & permissions">
    <x-page-header title="Roles & permissions" subtitle="Pick a role, then switch on what it can do. People can also get extra permissions on their own member page." />

    {{-- Role picker --}}
    <div class="mb-4 flex flex-wrap gap-2">
        @foreach ($roles as $role)
            @if ($role->name === $A::ADMIN)
                <span class="inline-flex items-center gap-1.5 rounded-full border border-line bg-card px-3.5 py-2 text-sm font-medium text-muted" title="The admin role can do everything and is locked">
                    <x-icon name="lock" class="size-3.5" /> {{ $A::roleLabel($role->name) }}
                </span>
            @else
                <a href="{{ route('admin.roles.index', ['role' => $role->name]) }}"
                   class="inline-flex items-center gap-1.5 rounded-full px-3.5 py-2 text-sm font-semibold transition active:scale-95 {{ $selected?->is($role) ? 'bg-primary text-on-primary shadow-sm shadow-primary/20' : 'border border-line bg-card text-ink hover:bg-surface' }}">
                    {{ $A::roleLabel($role->name) }}
                    <span class="text-xs font-medium opacity-70">{{ $role->users_count }}</span>
                </a>
            @endif
        @endforeach
    </div>

    @if ($selected)
        @php($has = $selected->permissions->pluck('name')->all())
        <form method="POST" action="{{ route('admin.roles.update') }}" class="card divide-y divide-line" x-data="{ dirty: false }" @change="dirty = true">
            @csrf @method('PUT')
            <input type="hidden" name="role" value="{{ $selected->name }}">

            <div class="flex flex-wrap items-center gap-3 p-4 sm:px-5">
                <div class="min-w-0 flex-1">
                    <p class="card-title">{{ $A::roleLabel($selected->name) }}</p>
                    <p class="text-xs text-muted">{{ $selected->users_count }} {{ \Illuminate\Support\Str::plural('person', $selected->users_count) }} · {{ count($has) }} of {{ count($A::allPermissions()) }} permissions on</p>
                </div>
                @unless (in_array($selected->name, $A::CORE, true))
                    <button type="submit" form="delete-role" class="btn-ghost btn-sm text-red-600 hover:bg-red-50" onclick="return confirm('Delete this role permanently?')"><x-icon name="trash" class="size-4" /> Delete role</button>
                @endunless
            </div>

            @foreach ($groups as $group => $permissions)
                <div class="p-4 sm:px-5">
                    <p class="mb-1 text-xs font-semibold text-muted">{{ $group }}</p>
                    <div class="divide-y divide-line/70">
                        @foreach ($permissions as $key => $label)
                            @php($danger = in_array($key, $A::DANGEROUS, true))
                            <label class="flex cursor-pointer items-center justify-between gap-4 py-3">
                                <span class="min-w-0">
                                    <span class="block text-sm text-ink">{{ $label }}</span>
                                    @if ($danger)
                                        <span class="mt-0.5 inline-flex items-center gap-1 text-[11px] font-medium text-amber-700"><x-icon name="alert" class="size-3.5" /> Powerful — give with care</span>
                                    @endif
                                </span>
                                <input type="checkbox" name="permissions[]" value="{{ $key }}" class="switch" @checked(in_array($key, $has, true))>
                            </label>
                        @endforeach
                    </div>
                </div>
            @endforeach

            <div class="sticky bottom-20 z-10 flex flex-wrap items-center gap-2 rounded-b-2xl bg-card/95 p-4 backdrop-blur sm:px-5 lg:bottom-0">
                <button class="btn-primary flex-1 sm:flex-none" :class="dirty && 'animate-pop'">Save {{ $A::roleLabel($selected->name) }}</button>
                @if (isset($defaults[$selected->name]))
                    <button name="reset" value="1" class="btn-ghost" onclick="return confirm('Put this role back to the standard permissions?')">Reset to standard</button>
                @endif
            </div>
        </form>

        @unless (in_array($selected->name, $A::CORE, true))
            <form id="delete-role" method="POST" action="{{ route('admin.roles.destroy', $selected) }}" class="hidden">@csrf @method('DELETE')</form>
        @endunless
    @endif

    {{-- New role --}}
    <details class="card mt-5 group">
        <summary class="flex cursor-pointer list-none items-center gap-3 p-4 sm:px-5">
            <span class="icon-chip bg-brand-50 text-brand-700"><x-icon name="plus" /></span>
            <span class="flex-1">
                <span class="card-title block">Add a role</span>
                <span class="block text-xs text-muted">e.g. Setiausaha or AJK Media</span>
            </span>
            <x-icon name="chevron-right" class="size-4 text-muted transition group-open:rotate-90" />
        </summary>
        <form method="POST" action="{{ route('admin.roles.store') }}" class="grid gap-3 border-t border-line p-4 sm:grid-cols-3 sm:px-5">
            @csrf
            <div class="sm:col-span-3">
                <label class="label" for="label">Role name</label>
                <input id="label" name="label" class="input" required maxlength="60" value="{{ old('label') }}" placeholder="e.g. Setiausaha">
            </div>
            <div>
                <label class="label" for="level">Rank</label>
                <select id="level" name="level" class="input">
                    <option value="50">Same as MT</option>
                    <option value="10">Same as Facilitator</option>
                    <option value="80">Same as Teacher</option>
                </select>
            </div>
            <div>
                <label class="label" for="copy_from">Start with the access of</label>
                <select id="copy_from" name="copy_from" class="input">
                    <option value="">Nothing</option>
                    @foreach ($editable as $r)
                        <option value="{{ $r->name }}" @selected($r->name === 'mt')>{{ $A::roleLabel($r->name) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex items-end"><button class="btn-primary w-full"><x-icon name="plus" class="size-4" /> Add role</button></div>
        </form>
    </details>
</x-layouts.app>
