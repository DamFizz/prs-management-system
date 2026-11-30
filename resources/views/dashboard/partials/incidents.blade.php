<div class="card">
    <div class="flex items-center justify-between border-b border-line px-4 py-3 sm:px-5">
        <p class="card-title">Attendance violations to review</p>
        <a href="{{ route('attendance.incidents.index') }}" class="btn-ghost btn-sm">Review</a>
    </div>
    @forelse ($incidents as $incident)
        <a href="{{ route('attendance.records.show', $incident->record_id) }}" class="flex items-center gap-3 border-b border-line px-4 py-3 last:border-0 hover:bg-surface/60 sm:px-5">
            <span class="grid size-8 shrink-0 place-items-center rounded-full {{ $incident->type === 'suspected_ponteng' ? 'bg-red-50 text-red-600' : 'bg-amber-50 text-amber-600' }}"><x-icon name="alert" class="size-4" /></span>
            <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-medium text-ink">{{ $incident->user->name }}</p>
                <p class="truncate text-xs text-muted">{{ $incident->typeLabel() }} · {{ $incident->session->title }}</p>
            </div>
            <span class="text-xs text-muted">{{ $incident->detected_at->diffForHumans(short: true) }}</span>
        </a>
    @empty
        <x-empty icon="check" title="No open incidents" text="Suspected ponteng and suspicious GPS data will appear here." />
    @endforelse
</div>
