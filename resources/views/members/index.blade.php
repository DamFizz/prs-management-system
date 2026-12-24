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
        <a href="{{ route('members.index', ['status' => 'pending']) }}" class="card mb-4 flex items-center gap-3 px-4 py-3.5 text-sm font-medium text-brand-700">
            <x-icon name="clock" class="size-4" /> {{ $pendingCount }} new {{ \Illuminate\Support\Str::plural('sign-up', $pendingCount) }} to approve
        </a>
    @endif

    @if ($duplicateCount)
        <a href="{{ route('members.duplicates') }}" class="card mb-4 flex items-center gap-3 px-4 py-3.5 text-sm font-medium text-brand-700">
            <x-icon name="users" class="size-4" /> {{ $duplicateCount }} {{ $duplicateCount === 1 ? 'person seems' : 'people seem' }} to have registered more than once. Review
        </a>
    @endif

    @php($bulk = $canManage)
    @php($roles = \App\Support\Access::roles())
    <div class="card" x-data="{ picking: false, picked: 0, ticks() { return this.$root.querySelectorAll('[data-pick]') }, recount() { this.picked = [...this.ticks()].filter(c => c.checked).length }, tickAll(on) { this.ticks().forEach(c => c.checked = on); this.recount() }, stop() { this.tickAll(false); this.picking = false } }">
        @if ($bulk)
            <form id="bulk-delete" method="POST" action="{{ route('members.bulk-destroy') }}" data-confirm="Delete the ticked accounts permanently? Their attendance and payments are erased too. This cannot be undone.">@csrf</form>
        @endif
        <form class="flex flex-col gap-2.5 border-b border-line p-4 sm:px-5">
            <input name="q" type="search" value="{{ request('q') }}" placeholder="Search name or email" class="input" aria-label="Search name or email">
            <div class="hidden flex-wrap gap-2 sm:flex">
                <a href="{{ route('members.index', request()->except('role', 'page')) }}" class="tab {{ ! request('role') ? 'tab-active' : '' }}">All</a>
                @foreach ($roles as $key => $role)
                    <a href="{{ route('members.index', array_merge(request()->except('page'), ['role' => $key])) }}" class="tab {{ request('role') === $key ? 'tab-active' : '' }}">{{ $role['label'] }}&nbsp;<span class="text-xs opacity-70">{{ $counts[$key] }}</span></a>
                @endforeach
            </div>
            @if (request('role')) <input type="hidden" name="role" value="{{ request('role') }}"> @endif
            <div class="grid grid-cols-2 gap-2 sm:flex sm:items-center sm:justify-between">
                {{-- Phones: one role list instead of three rows of buttons --}}
                <select class="input sm:hidden" aria-label="Role" onchange="location.href = this.value">
                    <option value="{{ route('members.index', request()->except('role', 'page')) }}">All roles</option>
                    @foreach ($roles as $key => $role)
                        <option value="{{ route('members.index', array_merge(request()->except('page'), ['role' => $key])) }}" @selected(request('role') === $key)>{{ $role['label'] }} ({{ $counts[$key] }})</option>
                    @endforeach
                </select>
                <select name="status" class="input sm:w-44" aria-label="Status" onchange="this.form.submit()">
                    <option value="">Any status</option>
                    @foreach (\App\Models\User::STATUSES as $key => $label)
                        <option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </form>

        @if ($members->isEmpty())
            <x-empty icon="users" title="No members found" text="Try another name, role or status." />
        @else
            <div class="flex min-h-12 items-center justify-between gap-3 px-4 pt-1 text-[13px] text-muted sm:px-5">
                <p>{{ $members->total() }} {{ \Illuminate\Support\Str::plural('person', $members->total()) }}</p>
                @if ($bulk)
                    <button type="button" class="btn-ghost btn-sm -mr-3" x-show="!picking" @click="picking = true">Select</button>
                    <span class="-mr-3 flex" x-cloak x-show="picking">
                        <button type="button" class="btn-ghost btn-sm" @click="tickAll(true)">Tick all</button>
                        <button type="button" class="btn-ghost btn-sm" @click="stop()">Done</button>
                    </span>
                @endif
            </div>
            <div class="list border-t border-line/70">
                @foreach ($members as $m)
                    @php($canTouch = $canManage && $m->level() <= auth()->user()->level())
                    @php($canTick = $bulk && $canTouch && ! $m->is(auth()->user()))
                    <div class="list-row">
                        <a href="{{ route('members.show', $m) }}" class="row-cover" aria-label="Open {{ $m->name }}" @if ($canTick) @click="if (picking) { $event.preventDefault(); const t = $el.parentElement.querySelector('[data-pick]'); t.checked = !t.checked; recount() }" @endif></a>
                        @if ($canTick)
                            <input type="checkbox" x-cloak x-show="picking" form="bulk-delete" name="ids[]" value="{{ $m->id }}" data-pick class="checkbox row-act" aria-label="Tick {{ $m->name }}" @change="recount()">
                        @endif
                        <x-avatar :name="$m->name" />
                        <div class="min-w-0 flex-1">
                            <p class="row-title">{{ $m->name }}</p>
                            <p class="row-sub truncate">{{ $m->roleLabel() }}@if ($m->getDirectPermissions()->isNotEmpty()) <span title="Has extra permissions">+ extra access</span>@endif<span class="hidden md:inline"> · {{ $m->email }}</span></p>
                        </div>
                        @if ($m->status !== 'active')
                            <x-badge :tone="['pending' => 'purple', 'suspended' => 'red', 'deactivated' => 'slate'][$m->status] ?? 'gray'" class="shrink-0">{{ \App\Models\User::STATUSES[$m->status] ?? $m->status }}</x-badge>
                        @endif
                        <span class="hidden w-32 shrink-0 text-right text-[13px] text-muted lg:block">{{ $m->last_login_at ? 'Seen '.$m->last_login_at->diffForHumans(short: true) : 'Never logged in' }}</span>
                        @if ($canManage && $m->status === 'pending')
                            <form method="POST" action="{{ route('members.status', $m) }}" class="row-act" x-show="!picking">
                                @csrf <input type="hidden" name="status" value="active">
                                <button class="btn-primary btn-sm">Approve</button>
                            </form>
                        @endif
                        @if ($canTouch)
                            <a href="{{ route('members.edit', $m) }}" class="row-act hidden size-9 shrink-0 place-items-center rounded-lg text-muted transition hover:bg-fill hover:text-ink sm:grid" title="Edit" aria-label="Edit {{ $m->name }}"><x-icon name="edit" class="size-[18px]" /></a>
                        @endif
                        <x-icon name="chevron-right" class="size-4 shrink-0 text-muted/60" />
                    </div>
                @endforeach
            </div>
            @if ($members->hasPages()) <div class="border-t border-line p-4">{{ $members->links() }}</div> @endif
            @if ($bulk)
                <div x-cloak x-show="picked > 0" x-transition:enter="transition duration-200 ease-[cubic-bezier(0.23,1,0.32,1)]" x-transition:enter-start="translate-y-3 opacity-0" x-transition:leave="transition duration-150" x-transition:leave-end="opacity-0" class="fixed inset-x-0 bottom-24 z-30 px-3 lg:bottom-6 lg:left-64">
                    <div class="glass-panel mx-auto flex max-w-md items-center justify-between gap-3 rounded-2xl py-2.5 pl-4 pr-2.5">
                        <p class="text-sm font-semibold text-ink"><span x-text="picked"></span> selected</p>
                        <button form="bulk-delete" class="btn-danger btn-sm"><x-icon name="trash" class="size-4" /> Delete</button>
                    </div>
                </div>
            @endif
        @endif
    </div>
</x-layouts.app>
