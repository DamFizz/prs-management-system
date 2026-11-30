<x-layouts.app title="Sessions">
    <x-page-header title="Sessions & records" subtitle="Every punch card session and its attendance report." />

    <div class="card">
        @if ($sessions->isEmpty())
            <x-empty icon="list" title="No sessions yet" text="Sessions appear here once the punch card has been activated." />
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Session</th><th>Date</th><th>Location</th><th>Attended</th><th>Alerts</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($sessions as $s)
                            <tr>
                                <td class="font-medium text-ink">{{ $s->title }}</td>
                                <td class="whitespace-nowrap">{{ $s->started_at->format('j M Y, g:i A') }}</td>
                                <td>{{ (($s->location?->name) ?? 'Deleted location') }}</td>
                                <td>{{ $s->records_count }}</td>
                                <td>@if ($s->incidents_count) <x-badge tone="red">{{ $s->incidents_count }}</x-badge> @else 0 @endif</td>
                                <td>@if ($s->isActive()) <x-badge tone="green">Active</x-badge> @else <x-badge tone="slate">Ended</x-badge> @endif</td>
                                <td class="text-right"><a href="{{ route('attendance.sessions.show', $s) }}" class="btn-ghost btn-sm">Report</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-line p-4">{{ $sessions->links() }}</div>
        @endif
    </div>
</x-layouts.app>
