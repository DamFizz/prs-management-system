<x-layouts.app title="Duplicate accounts">
    <x-page-header title="Registered more than once" subtitle="Accounts with the same name. Keep the one the person actually uses (usually the one they last logged in with) and delete the extras — deleted accounts keep their history and can be restored." :back="route('members.index')" />

    @if ($groups->isEmpty())
        <div class="card"><x-empty icon="check" title="No duplicates" text="Nobody seems to have registered twice." /></div>
    @else
        <div class="space-y-4">
            @foreach ($groups as $group)
                @php($keep = $group->sortByDesc(fn ($u) => [$u->last_login_at?->timestamp ?? 0, $u->created_at->timestamp])->first())
                <div class="card">
                    <div class="border-b border-line px-4 py-3">
                        <p class="card-title">{{ $group->first()->name }} <span class="font-normal text-muted">· {{ $group->count() }} accounts</span></p>
                    </div>
                    <ul class="divide-y divide-line">
                        @foreach ($group as $u)
                            <li class="flex flex-wrap items-center gap-x-3 gap-y-2 px-4 py-3">
                                <div class="min-w-0 flex-1">
                                    <p class="text-sm font-medium text-ink">{{ $u->name }} @if ($u->is($keep)) <x-badge tone="green">Likely the one in use</x-badge> @endif</p>
                                    <p class="break-all text-xs text-muted">{{ $u->email }}</p>
                                    <p class="text-xs text-muted">Registered {{ $u->created_at->format('j M Y, g:i A') }} · last login {{ $u->last_login_at?->diffForHumans() ?? 'never' }} · {{ $u->roleLabel() }}</p>
                                </div>
                                <div class="flex items-center gap-2">
                                    <a href="{{ route('members.show', $u) }}" class="btn-ghost btn-sm">View</a>
                                    @if (! $u->is(auth()->user()) && $u->level() <= auth()->user()->level())
                                        <form method="POST" action="{{ route('members.destroy', $u) }}" onsubmit="return confirm('Delete this extra account ({{ addslashes($u->email) }})? Its history is kept and it can be restored.')">
                                            @csrf @method('DELETE')
                                            <button class="btn-ghost btn-sm text-red-600"><x-icon name="trash" class="size-4" /> Delete</button>
                                        </form>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>
    @endif
</x-layouts.app>
