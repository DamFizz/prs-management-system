<div class="card">
    <div class="flex items-center justify-between border-b border-line px-4 py-3 sm:px-5">
        <p class="card-title">Announcements</p>
        <a href="{{ route('announcements.index') }}" class="btn-ghost btn-sm">All</a>
    </div>
    @forelse ($announcements as $announcement)
        <div class="border-b border-line px-4 py-3 last:border-0 sm:px-5">
            <p class="text-sm font-medium text-ink">
                @if ($announcement->is_pinned) <x-icon name="pin" class="mr-1 inline size-3.5 text-accent-600" /> @endif
                {{ $announcement->title }}
            </p>
            <p class="mt-0.5 line-clamp-2 text-sm text-muted">{{ $announcement->body }}</p>
            <p class="mt-1 text-xs text-muted/80">{{ $announcement->author?->name }} · {{ $announcement->created_at->diffForHumans() }}</p>
        </div>
    @empty
        <x-empty compact icon="megaphone" title="No announcements yet" />
    @endforelse
</div>
