<x-layouts.app title="Dashboard">
    <x-page-header title="System overview" :subtitle="now()->format('l, j F Y')">
        <x-slot:actions>
            <a href="{{ route('members.create') }}" class="btn-primary btn-sm"><x-icon name="plus" class="size-4" /> New account</a>
            <a href="{{ route('admin.settings.index') }}" class="btn-secondary btn-sm"><x-icon name="settings" class="size-4" /> Settings</a>
        </x-slot:actions>
    </x-page-header>

    @include('dashboard.partials.session-banner')

    <div class="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-stat label="Facilitators" :value="$people['facilitators']" :hint="$people['newThisWeek'].' new this week'" :href="route('members.index', ['role' => 'facilitator'])" />
        <x-stat label="Teachers & MT" :value="$people['teachers'] + $people['mt']" hint="staff accounts" :href="route('members.index')" />
        <x-stat label="Waiting approval" :value="$people['pending']" hint="new registrations" :tone="$people['pending'] ? 'accent' : null" :href="route('members.index', ['status' => 'pending'])" />
        <x-stat label="Open incidents" :value="$openIncidentCount ?? 0" hint="attendance" :tone="($openIncidentCount ?? 0) ? 'red' : null" :href="route('attendance.incidents.index')" />
    </div>

    @if ($session && isset($attendance))
        @include('dashboard.partials.attendance', ['compact' => true])
    @endif

    <div class="mt-5 grid gap-5 lg:grid-cols-2">
        @isset($finance)
            <div class="lg:col-span-2">@include('dashboard.partials.finance')</div>
        @endisset
        @include('dashboard.partials.agenda')
        <div class="card">
            <div class="flex items-center justify-between border-b border-line px-4 py-3 sm:px-5">
                <p class="card-title">Recent activity</p>
                <a href="{{ route('admin.audit-logs.index') }}" class="btn-ghost btn-sm">Audit log</a>
            </div>
            <ul class="divide-y divide-line">
                @forelse ($activity ?? [] as $log)
                    <li class="px-4 py-2.5 sm:px-5">
                        <p class="truncate text-sm text-ink">{{ $log->description }}</p>
                        <p class="text-xs text-muted">{{ $log->module }} · {{ $log->created_at->diffForHumans() }}</p>
                    </li>
                @empty
                    <li><x-empty icon="history" title="No activity yet" /></li>
                @endforelse
            </ul>
        </div>
    </div>
</x-layouts.app>
