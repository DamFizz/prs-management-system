<x-layouts.app :title="$session->title">
    @php($now = now())
    <x-page-header :title="$session->title" :back="route('attendance.sessions.index')"
        :subtitle="(($session->location?->name) ?? 'Deleted location').' · '.$session->started_at->format('j M Y, g:i A').' – '.($session->ended_at?->format('g:i A') ?? 'now')">
        <x-slot:actions>
            @if ($session->isActive())
                <a href="{{ route('attendance.monitor') }}" class="btn-secondary btn-sm"><x-icon name="radar" class="size-4" /> Attendance live monitor</a>
            @endif
            <a href="{{ route('attendance.sessions.export', $session) }}" class="btn-primary btn-sm"><x-icon name="download" class="size-4" /> Export CSV</a>
        </x-slot:actions>
    </x-page-header>

    <div class="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-stat label="Attended" :value="$records->count()" />
        <x-stat label="Did not clock in" :value="$absent->count()" tone="amber" />
        <x-stat label="Suspected ponteng" :value="$records->whereNotNull('ponteng_flagged_at')->count()" tone="red" />
        <x-stat label="Rules" :value="$session->absence_threshold_min.' min'" :hint="'radius '.$session->radius_m.' m · started by '.($session->starter?->name ?? '—')" />
    </div>

    <div class="card mb-5">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Facilitator</th><th>In</th><th>Out</th><th>Outside</th><th>Unverified</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @forelse ($records as $r)
                        <tr>
                            <td class="font-medium text-ink">{{ $r->user->name }}</td>
                            <td class="whitespace-nowrap">{{ $r->clock_in_at->format('g:i A') }}</td>
                            <td class="whitespace-nowrap">{{ $r->clock_out_at?->format('g:i A') ?? '—' }} @if ($r->auto_clocked_out) <span class="text-xs text-muted">(auto)</span> @endif</td>
                            <td>{{ intdiv($r->isOpen() ? $r->outsideSecondsAt($now) : $r->outside_seconds, 60) }} min</td>
                            <td class="text-muted">{{ intdiv($r->isOpen() ? $r->unverifiedSecondsAt($now) : $r->unverified_seconds, 60) }} min</td>
                            <td>
                                <x-badge :tone="$r->stateTone()">{{ $r->stateLabel() }}</x-badge>
                                @if ($r->ponteng_flagged_at) <x-badge tone="red">Ponteng</x-badge> @endif
                                @if ($r->incidents_count) <x-badge tone="amber">{{ $r->incidents_count }} alert(s)</x-badge> @endif
                            </td>
                            <td class="text-right"><a href="{{ route('attendance.records.show', $r) }}" class="btn-ghost btn-sm">Timeline</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><x-empty icon="users" title="Nobody clocked in" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="grid gap-5 lg:grid-cols-2">
        <div class="card card-body">
            <p class="card-title">Did not clock in ({{ $absent->count() }})</p>
            <p class="mt-2 text-sm text-muted">{{ $absent->pluck('name')->implode(', ') ?: 'Everyone clocked in.' }}</p>
        </div>
        <div class="card card-body">
            <p class="card-title">Roll calls</p>
            @forelse ($rollCalls as $rc)
                <p class="mt-2 text-sm text-muted">{{ $rc->issued_at->format('g:i A') }} by {{ $rc->issuer?->name }} — {{ $rc->answered_count }} / {{ $rc->responses_count }} confirmed inside</p>
            @empty
                <p class="mt-2 text-sm text-muted">No roll calls in this session.</p>
            @endforelse
        </div>
    </div>
</x-layouts.app>
