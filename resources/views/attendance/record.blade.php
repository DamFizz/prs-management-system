<x-layouts.app :title="$record->user->name">
    <x-page-header :title="$record->user->name" :back="route('attendance.sessions.show', $record->session_id)"
        :subtitle="$record->session->title.' · '.(($record->session->location?->name) ?? 'Deleted location')" />

    <div class="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-stat label="Status" :value="$record->stateLabel()" />
        <x-stat label="Clock in / out" :value="$record->clock_in_at->format('g:i A').' – '.($record->clock_out_at?->format('g:i A') ?? 'now')" :hint="$record->clock_in_distance_m.' m from location at clock-in (±'.$record->clock_in_accuracy_m.' m)'" />
        <x-stat label="Total outside" :value="intdiv($record->isOpen() ? $record->outsideSecondsAt($now) : $record->outside_seconds, 60).' min'" :hint="'limit '.$record->session->absence_threshold_min.' min'" :tone="$record->ponteng_flagged_at ? 'red' : null" />
        <x-stat label="Unverified (signal lost)" :value="intdiv($record->isOpen() ? $record->unverifiedSecondsAt($now) : $record->unverified_seconds, 60).' min'" hint="not counted as ponteng" />
    </div>

    @if ($record->flag_reasons)
        <div class="mb-5 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
            <p class="font-semibold">Flags for review</p>
            <ul class="mt-1 list-disc pl-5">
                @foreach ($record->flag_reasons as $flag)
                    <li>{{ \App\Services\Attendance\Flags::label($flag) }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="grid gap-5 lg:grid-cols-2">
        <div class="card">
            <div class="border-b border-line px-5 py-3"><p class="card-title">Absence periods</p></div>
            @forelse ($absences as $period)
                <div class="flex items-center justify-between border-b border-line px-5 py-3 last:border-0">
                    <div>
                        <p class="text-sm font-medium text-ink">{{ $period->kind === 'outside' ? 'Outside location' : 'Signal lost' }}</p>
                        <p class="text-xs text-muted">Left {{ $period->started_at->format('g:i:s A') }} · {{ $period->ended_at ? 'returned '.$period->ended_at->format('g:i:s A') : 'still ongoing' }}</p>
                    </div>
                    <x-badge :tone="$period->kind === 'outside' ? 'amber' : 'gray'">{{ intdiv($period->ended_at ? $period->seconds : (int) $period->started_at->diffInSeconds($now), 60) }} min</x-badge>
                </div>
            @empty
                <x-empty icon="check" title="No absences recorded" />
            @endforelse
        </div>

        <div class="card">
            <div class="border-b border-line px-5 py-3"><p class="card-title">Alerts</p></div>
            @forelse ($record->incidents as $incident)
                <div class="border-b border-line px-5 py-3 last:border-0">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-sm font-medium text-ink">{{ $incident->typeLabel() }}</p>
                        <x-badge :tone="['open' => 'amber', 'confirmed' => 'red', 'dismissed' => 'slate'][$incident->status]">{{ ucfirst($incident->status) }}</x-badge>
                    </div>
                    <p class="mt-1 text-xs text-muted">{{ $incident->details }}</p>
                    @if ($incident->reviewer)
                        <p class="mt-1 text-xs text-muted">Reviewed by {{ $incident->reviewer->name }}{{ $incident->review_note ? ': '.$incident->review_note : '' }}</p>
                    @endif
                </div>
            @empty
                <x-empty icon="check" title="No incidents" />
            @endforelse
        </div>
    </div>

    <div class="card mt-5">
        <div class="flex items-center justify-between border-b border-line px-5 py-3">
            <p class="card-title">Location verification log</p>
            <span class="text-xs text-muted">latest {{ $pings->count() }} readings</span>
        </div>
        <div class="table-wrap max-h-[28rem] overflow-y-auto">
            <table class="table">
                <thead class="sticky top-0 bg-card"><tr><th>Time</th><th>Zone</th><th>Distance</th><th>Accuracy</th><th>Source</th><th>Map</th></tr></thead>
                <tbody>
                    @foreach ($pings as $ping)
                        <tr>
                            <td class="whitespace-nowrap">{{ $ping->recorded_at->format('g:i:s A') }}</td>
                            <td><x-badge :tone="['inside' => 'green', 'outside' => 'red', 'uncertain' => 'gray', 'no_fix' => 'slate'][$ping->zone] ?? 'gray'">{{ str_replace('_', ' ', $ping->zone) }}</x-badge>
                                @if ($ping->flags) <span class="text-xs text-amber-600" title="{{ collect($ping->flags)->map(fn ($f) => \App\Services\Attendance\Flags::label($f))->implode('; ') }}">⚑</span> @endif
                            </td>
                            <td>{{ $ping->distance_m !== null ? $ping->distance_m.' m' : '—' }}</td>
                            <td>{{ $ping->accuracy_m !== null ? '±'.$ping->accuracy_m.' m' : '—' }}</td>
                            <td class="text-muted">{{ str_replace('_', ' ', $ping->source) }}</td>
                            <td>
                                @if ($ping->latitude)
                                    <a class="text-brand-700 hover:underline" target="_blank" rel="noopener" href="https://www.openstreetmap.org/?mlat={{ $ping->latitude }}&mlon={{ $ping->longitude }}#map=19/{{ $ping->latitude }}/{{ $ping->longitude }}">View</a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</x-layouts.app>
