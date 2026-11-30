<x-layouts.app title="Members">
    <x-page-header title="Members" subtitle="Everyone with a PRS account.">
        <x-slot:actions>
            <a href="{{ route('members.check') }}" class="btn-secondary btn-sm"><x-icon name="list" class="size-4" /> Who hasn't registered?</a>
            @if ($canManage)
                <a href="{{ route('members.create') }}" class="btn-primary btn-sm"><x-icon name="plus" class="size-4" /> New account</a>
            @endif
        </x-slot:actions>
    </x-page-header>

    @if ($canManage && $pendingCount)
        <a href="{{ route('members.index', ['status' => 'pending']) }}" class="mb-4 flex items-center gap-3 rounded-lg border border-accent-200 bg-accent-50 px-4 py-3 text-sm text-accent-700">
            <x-icon name="clock" class="size-4" /> {{ $pendingCount }} new registration(s) waiting for approval
        </a>
    @endif

    @if ($duplicateCount)
        <a href="{{ route('members.duplicates') }}" class="mb-4 flex items-center gap-3 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            <x-icon name="users" class="size-4" /> {{ $duplicateCount }} {{ $duplicateCount === 1 ? 'person seems' : 'people seem' }} to have registered more than once — review
        </a>
    @endif

    @php($bulk = $canManage && ! $showDeleted)
    <div class="card" x-data="{ picked: 0, recount() { this.picked = this.$root.querySelectorAll('[data-pick]:checked').length } }">
        @if ($bulk)
            <form id="bulk-delete" method="POST" action="{{ route('members.bulk-destroy') }}" onsubmit="return confirm('Delete the ticked accounts? Their history is kept and they can be restored from the Deleted filter.')">@csrf</form>
        @endif
        <form class="flex flex-col gap-3 border-b border-line p-4 lg:flex-row lg:items-center">
            <div class="-mx-1 flex gap-1 overflow-x-auto px-1 whitespace-nowrap lg:flex-wrap">
                <a href="{{ route('members.index', request()->except('role', 'page')) }}" class="tab {{ ! request('role') ? 'tab-active' : '' }}">All</a>
                @foreach (\App\Support\Access::roles() as $key => $role)
                    <a href="{{ route('members.index', array_merge(request()->except('page'), ['role' => $key])) }}" class="tab {{ request('role') === $key ? 'tab-active' : '' }}">{{ $role['label'] }} <span class="text-xs">{{ $counts[$key] }}</span></a>
                @endforeach
            </div>
            @if (request('role')) <input type="hidden" name="role" value="{{ request('role') }}"> @endif
            <div class="grid flex-1 grid-cols-2 gap-2 sm:flex sm:justify-end">
                <select name="status" class="input py-1.5 sm:w-auto" onchange="this.form.submit()">
                    <option value="">Any status</option>
                    @foreach (\App\Models\User::STATUSES as $key => $label)
                        <option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>
                    @endforeach
                    @if ($canManage)
                        <option value="deleted" @selected(request('status') === 'deleted')>Deleted ({{ $deletedCount }})</option>
                    @endif
                </select>
                <input name="q" value="{{ request('q') }}" placeholder="Search" class="input py-1.5 sm:w-56">
            </div>
        </form>

        @if ($members->isEmpty())
            <x-empty icon="users" title="No members found" />
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead><tr>@if ($bulk)<th class="w-8 !pr-0"><input type="checkbox" class="checkbox" aria-label="Tick everyone on this page" @change="$root.querySelectorAll('[data-pick]').forEach(c => c.checked = $event.target.checked); recount()"></th>@endif<th>Name</th><th class="hidden sm:table-cell">Email</th><th class="hidden md:table-cell">Role</th><th class="hidden sm:table-cell">Status</th><th class="hidden md:table-cell">Last login</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($members as $m)
                            <tr>
                                @if ($bulk)
                                    <td class="w-8 !pr-0">
                                        @if (! $m->is(auth()->user()) && $m->level() <= auth()->user()->level())
                                            <input type="checkbox" form="bulk-delete" name="ids[]" value="{{ $m->id }}" data-pick class="checkbox" aria-label="Tick {{ $m->name }}" @change="recount()">
                                        @endif
                                    </td>
                                @endif
                                <td>
                                    <div class="flex items-center gap-3">
                                        <span class="{{ $bulk ? 'hidden sm:grid' : 'grid' }} size-8 shrink-0 place-items-center rounded-full bg-brand-50 text-xs font-semibold text-brand-700">{{ $m->initials() }}</span>
                                        <div class="min-w-0">
                                            <p class="truncate font-medium text-ink">{{ $m->name }}</p>
                                            <p class="truncate text-xs text-muted sm:hidden">{{ $m->roleLabel() }} · {{ $m->trashed() ? 'Deleted' : (\App\Models\User::STATUSES[$m->status] ?? $m->status) }}</p>
                                            <p class="hidden truncate text-xs text-muted sm:block md:hidden">{{ $m->roleLabel() }}</p>
                                        </div>
                                    </div>
                                </td>
                                <td class="hidden text-muted sm:table-cell">{{ $showDeleted ? \Illuminate\Support\Str::after($m->email, '__') : $m->email }}</td>
                                <td class="hidden md:table-cell">
                                    @foreach ($m->roleKeys() as $r) <x-badge tone="purple">{{ \App\Support\Access::roleLabel($r) }}</x-badge> @endforeach
                                    @if ($m->getDirectPermissions()->isNotEmpty()) <x-badge tone="pink" title="Has extra permissions">+</x-badge> @endif
                                </td>
                                <td class="hidden sm:table-cell">
                                    @if ($m->trashed())
                                        <x-badge tone="red">Deleted {{ $m->deleted_at->diffForHumans() }}</x-badge>
                                    @else
                                        <x-badge :tone="['active' => 'green', 'pending' => 'amber', 'suspended' => 'red', 'deactivated' => 'slate'][$m->status] ?? 'gray'">{{ \App\Models\User::STATUSES[$m->status] ?? $m->status }}</x-badge>
                                    @endif
                                </td>
                                <td class="hidden whitespace-nowrap text-muted md:table-cell">{{ $m->last_login_at?->diffForHumans() ?? 'Never' }}</td>
                                <td class="whitespace-nowrap text-right">
                                    @php($canTouch = $canManage && $m->level() <= auth()->user()->level())
                                    @if ($m->trashed())
                                        @if ($canTouch)
                                            <form method="POST" action="{{ route('members.restore', $m->id) }}" class="inline">
                                                @csrf
                                                <button class="btn-secondary btn-sm"><x-icon name="refresh" class="size-4" /> Restore</button>
                                            </form>
                                        @endif
                                    @else
                                        @if ($canManage && $m->status === 'pending')
                                            <form method="POST" action="{{ route('members.status', $m) }}" class="inline">
                                                @csrf <input type="hidden" name="status" value="active">
                                                <button class="btn-primary btn-sm">Approve</button>
                                            </form>
                                        @endif
                                        <a href="{{ route('members.show', $m) }}" class="btn-ghost btn-sm !px-2 sm:!px-3" title="View"><x-icon name="eye" class="size-4" /><span class="hidden lg:inline">View</span></a>
                                        @if ($canTouch)
                                            <a href="{{ route('members.edit', $m) }}" class="btn-ghost btn-sm !px-2 sm:!px-3" title="Edit"><x-icon name="edit" class="size-4" /><span class="hidden lg:inline">Edit</span></a>
                                            @unless ($m->is(auth()->user()))
                                                <form method="POST" action="{{ route('members.destroy', $m) }}" class="inline" onsubmit="return confirm('Delete {{ addslashes($m->name) }}\'s account? Their attendance and payment history will be kept, and you can restore the account later.')">
                                                    @csrf @method('DELETE')
                                                    <button class="btn-ghost btn-sm !px-2 text-red-600 hover:bg-red-50 sm:!px-3 {{ $bulk ? '!hidden sm:!inline-flex' : '' }}" title="Delete"><x-icon name="trash" class="size-4" /><span class="hidden lg:inline">Delete</span></button>
                                                </form>
                                            @endunless
                                        @endif
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-line p-4">{{ $members->links() }}</div>
            @if ($bulk)
                <div x-cloak x-show="picked > 0" x-transition.opacity class="fixed inset-x-0 bottom-16 z-30 px-4 lg:bottom-6 lg:left-64">
                    <div class="mx-auto flex max-w-md items-center justify-between gap-3 rounded-xl border border-line bg-card px-4 py-3 shadow-lg">
                        <p class="text-sm font-medium text-ink"><span x-text="picked"></span> selected</p>
                        <div class="flex items-center gap-2">
                            <button type="button" class="btn-ghost btn-sm" @click="$root.querySelectorAll('[data-pick]').forEach(c => c.checked = false); recount()">Cancel</button>
                            <button form="bulk-delete" class="btn-danger btn-sm"><x-icon name="trash" class="size-4" /> Delete</button>
                        </div>
                    </div>
                </div>
            @endif
        @endif
    </div>
</x-layouts.app>
