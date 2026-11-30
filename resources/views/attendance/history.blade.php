<x-layouts.app title="My attendance">
    <x-page-header title="My attendance history" :back="route('attendance.index')" />

    <div class="card">
        @if ($records->isEmpty())
            <x-empty icon="history" title="No attendance yet" text="Your clock-ins will be listed here." />
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Session</th><th>Clock in</th><th>Clock out</th><th>Time outside</th><th>Status</th></tr></thead>
                    <tbody>
                        @foreach ($records as $record)
                            <tr>
                                <td>
                                    <p class="font-medium text-ink">{{ $record->session->title }}</p>
                                    <p class="text-xs text-muted">{{ (($record->session->location?->name) ?? 'Deleted location') }}</p>
                                </td>
                                <td class="whitespace-nowrap">{{ $record->clock_in_at->format('j M, g:i A') }}</td>
                                <td class="whitespace-nowrap">{{ $record->clock_out_at?->format('g:i A') ?? '—' }} @if ($record->auto_clocked_out) <span class="text-xs text-muted">(auto)</span> @endif</td>
                                <td>{{ intdiv($record->outside_seconds, 60) }} min</td>
                                <td>
                                    <x-badge :tone="$record->stateTone()">{{ $record->stateLabel() }}</x-badge>
                                    @if ($record->ponteng_flagged_at) <x-badge tone="red">Flagged</x-badge> @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-line p-4">{{ $records->links() }}</div>
        @endif
    </div>
</x-layouts.app>
