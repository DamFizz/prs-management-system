<x-layouts.app title="Tentative">
    <x-page-header title="Program tentative" subtitle="Schedules for orientation and other PRS programs.">
        @if ($canManage)
            <x-slot:actions>
                <a href="{{ route('tentative.create') }}" class="btn-primary btn-sm"><x-icon name="plus" class="size-4" /> New program</a>
            </x-slot:actions>
        @endif
    </x-page-header>

    <div class="grid gap-4 sm:grid-cols-2">
        @forelse ($programs as $program)
            <a href="{{ route('tentative.show', $program) }}" class="card card-body block transition-colors hover:border-brand-500/40">
                <div class="flex items-start justify-between gap-3">
                    <p class="font-semibold text-ink">{{ $program->title }}</p>
                    @if ($program->status === 'draft')
                        <x-badge tone="gray">Draft</x-badge>
                    @elseif ($program->isRunning())
                        <x-badge tone="pink">Happening now</x-badge>
                    @elseif ($program->end_date->isPast())
                        <x-badge tone="slate">Finished</x-badge>
                    @else
                        <x-badge tone="purple">Upcoming</x-badge>
                    @endif
                </div>
                <p class="mt-1 text-sm text-muted">
                    {{ $program->start_date->format('j M') }}{{ $program->start_date->ne($program->end_date) ? ' – '.$program->end_date->format('j M Y') : ' '.$program->start_date->format('Y') }}
                    @if ($program->venue) · {{ $program->venue }} @endif
                </p>
                <p class="mt-3 text-xs text-muted">{{ $program->activities_count }} activities</p>
            </a>
        @empty
            <div class="card sm:col-span-2"><x-empty icon="calendar" title="No programs yet" :text="$canManage ? 'Create the orientation program and add its activities.' : 'The tentative will appear here once published.'" /></div>
        @endforelse
    </div>
</x-layouts.app>
