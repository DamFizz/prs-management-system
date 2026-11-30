<x-layouts.app title="Roles & permissions">
    <x-page-header title="Roles & permissions" subtitle="What each role can do. Individual people can also get extra permissions from their member page." />

    <form method="POST" action="{{ route('admin.roles.store') }}" class="card card-body mb-5 grid gap-3 sm:grid-cols-4 sm:items-end">
        @csrf
        <div class="sm:col-span-4"><p class="card-title">Add a role</p><p class="text-xs text-muted">e.g. Bendahari, AJK Media, Setiausaha. Then tick its permissions below and assign it in Members.</p></div>
        <div>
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
            <label class="label" for="copy_from">Start with access of</label>
            <select id="copy_from" name="copy_from" class="input">
                <option value="">Nothing (tick below)</option>
                @foreach ($roles as $r)
                    <option value="{{ $r->name }}" @selected($r->name === 'mt')>{{ \App\Support\Access::roleLabel($r->name) }}</option>
                @endforeach
            </select>
        </div>
        <button class="btn-primary"><x-icon name="plus" class="size-4" /> Add role</button>
    </form>

    <form method="POST" action="{{ route('admin.roles.update') }}">
        @csrf @method('PUT')
        <div class="card">
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th class="sticky left-0 z-10 w-1/2 min-w-40 bg-card">Permission</th>
                            @foreach ($roles as $role)
                                <th class="text-center">
                                    {{ \App\Support\Access::roleLabel($role->name) }}
                                    <span class="block text-[10px] font-normal normal-case text-muted">{{ $role->users_count }} people</span>
                                    @unless (in_array($role->name, \App\Support\Access::CORE, true))
                                        <button type="submit" form="delete-role-{{ $role->id }}" class="mt-1 text-[10px] font-medium normal-case text-red-600 hover:underline" onclick="return confirm('Delete this role?')">Delete</button>
                                    @endunless
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($groups as $group => $permissions)
                            <tr><td colspan="{{ $roles->count() + 1 }}" class="bg-surface/70 !py-2 text-xs font-semibold uppercase tracking-wide text-muted">{{ $group }}</td></tr>
                            @foreach ($permissions as $key => $label)
                                <tr>
                                    <td class="sticky left-0 z-10 min-w-40 bg-card"><p class="text-sm text-ink">{{ $label }}</p><p class="font-mono text-[11px] text-muted">{{ $key }}</p></td>
                                    @foreach ($roles as $role)
                                        <td class="text-center">
                                            @if ($role->name === 'admin')
                                                <input type="checkbox" class="checkbox" disabled @checked($role->permissions->contains('name', $key)) title="The admin role is locked">
                                            @else
                                                <input type="checkbox" name="permissions[{{ $role->name }}][]" value="{{ $key }}" class="checkbox" @checked($role->permissions->contains('name', $key))>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        <div class="mt-4 flex items-center gap-3">
            <button class="btn-primary">Save permissions</button>
            <p class="text-xs text-muted">The admin role is locked so the system can never be left without an administrator.</p>
        </div>
    </form>
    @foreach ($roles as $role)
        @unless (in_array($role->name, \App\Support\Access::CORE, true))
            <form id="delete-role-{{ $role->id }}" method="POST" action="{{ route('admin.roles.destroy', $role) }}" class="hidden">@csrf @method('DELETE')</form>
        @endunless
    @endforeach
</x-layouts.app>
