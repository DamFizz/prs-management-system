<x-layouts.app title="Notifications">
    <x-page-header title="Notifications">
        @if (auth()->user()->unreadNotifications()->exists())
            <x-slot:actions>
                <form method="POST" action="{{ route('notifications.read-all') }}">@csrf <button class="btn-secondary btn-sm">Mark all as read</button></form>
            </x-slot:actions>
        @endif
    </x-page-header>

    <div class="card">
        @forelse ($notifications as $n)
            <a href="{{ route('notifications.open', $n->id) }}" class="flex gap-3 border-b border-line px-5 py-4 last:border-0 hover:bg-surface/60">
                <span class="mt-1.5 size-2 shrink-0 rounded-full {{ $n->read_at ? 'bg-transparent' : 'bg-primary' }}"></span>
                <div class="min-w-0 flex-1">
                    <p class="text-sm {{ $n->read_at ? 'text-ink' : 'font-semibold text-brand-900' }}">{{ $n->data['title'] ?? 'Notification' }}</p>
                    <p class="text-sm text-muted">{{ $n->data['message'] ?? '' }}</p>
                    <p class="mt-1 text-xs text-muted/80">{{ $n->created_at->diffForHumans() }}</p>
                </div>
            </a>
        @empty
            <x-empty icon="bell" title="No notifications yet" />
        @endforelse
    </div>
    <div class="mt-4">{{ $notifications->links() }}</div>
</x-layouts.app>
