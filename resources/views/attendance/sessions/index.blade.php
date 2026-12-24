<x-layouts.app title="Sessions">
    <x-page-header title="Sessions & records" subtitle="Every punch card session. Tap one for its attendance report." />

    <div class="card overflow-hidden">
        @if ($sessions->isEmpty())
            <x-empty icon="list" title="No sessions yet" text="Sessions appear here once the punch card has been started." />
        @else
            <div class="list">
                @foreach ($sessions as $s)
                    <div class="list-row">
                        <a href="{{ route('attendance.sessions.show', $s) }}" class="row-cover" aria-label="Report for {{ $s->title }}"></a>
                        <div class="w-11 shrink-0 text-center leading-none">
                            <p class="text-[22px] font-semibold tracking-tight text-ink tabular-nums">{{ $s->started_at->format('j') }}</p>
                            <p class="mt-1 text-[12px] font-medium text-muted">{{ $s->started_at->format('M') }}</p>
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="row-title">{{ $s->title }}</p>
                            <p class="row-sub">{{ $s->started_at->format('g:i A') }} · {{ $s->location?->name ?? 'Deleted location' }}</p>
                            <p class="row-sub">{{ $s->records_count }} came{!! $s->incidents_count ? ' · <span class="font-medium text-red-600">'.$s->incidents_count.' '.\Illuminate\Support\Str::plural('alert', $s->incidents_count).'</span>' : '' !!}</p>
                        </div>
                        @if ($s->isActive()) <x-badge tone="green" class="shrink-0">Running</x-badge> @endif
                        <x-icon name="chevron-right" class="size-4 shrink-0 text-muted/60" />
                    </div>
                @endforeach
            </div>
            @if ($sessions->hasPages()) <div class="border-t border-line p-4">{{ $sessions->links() }}</div> @endif
        @endif
    </div>
</x-layouts.app>
