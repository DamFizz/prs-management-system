<div class="card">
    <div class="flex items-center justify-between border-b border-line px-4 py-3 sm:px-5">
        <div>
            <p class="card-title">Program tentative</p>
            <p class="text-xs text-muted">
                @if ($program)
                    {{ $program->title }} · {{ $program->isRunning() ? 'Today' : $program->start_date->format('j M Y') }}
                @else
                    No upcoming program
                @endif
            </p>
        </div>
        @if ($program)
            <a href="{{ route('tentative.show', $program) }}" class="btn-ghost btn-sm">Full schedule</a>
        @endif
    </div>
    @if ($agenda->isEmpty())
        <x-empty icon="calendar" title="Nothing scheduled" :text="$program ? 'No more activities for today.' : 'The tentative will appear here once it is published.'" />
    @else
        <ol class="divide-y divide-line">
            @foreach ($agenda as $activity)
                <li class="flex gap-4 px-4 py-3 sm:px-5">
                    <div class="w-20 shrink-0 text-xs font-medium {{ $activity->isNow() ? 'text-accent-600' : 'text-muted' }}">
                        {{ \Illuminate\Support\Carbon::parse($activity->start_time)->format('g:i A') }}
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-medium text-ink">{{ $activity->name }}
                            @if ($activity->isNow()) <x-badge tone="pink" class="ml-1">Now</x-badge> @endif
                        </p>
                        <p class="truncate text-xs text-muted">{{ collect([$activity->venue, $activity->person_in_charge])->filter()->implode(' · ') }}</p>
                    </div>
                </li>
            @endforeach
        </ol>
    @endif
</div>
