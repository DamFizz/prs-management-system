<x-layouts.app title="Announcements">
    <x-page-header title="Announcements" />

    <div class="grid gap-5 lg:grid-cols-3">
        <div class="space-y-3 {{ $canManage ? 'lg:col-span-2' : 'lg:col-span-3' }}">
            @forelse ($announcements as $a)
                <article class="card card-body">
                    <div class="flex items-start justify-between gap-3">
                        <h2 class="font-semibold text-ink">
                            @if ($a->is_pinned) <x-icon name="pin" class="mr-1 inline size-4 text-accent-600" /> @endif
                            {{ $a->title }}
                        </h2>
                        @if ($canManage)
                            <form method="POST" action="{{ route('announcements.destroy', $a) }}" onsubmit="return confirm('Delete this announcement?')">
                                @csrf @method('DELETE')
                                <button class="rounded p-1 text-muted hover:bg-surface hover:text-red-600" aria-label="Delete"><x-icon name="trash" class="size-4" /></button>
                            </form>
                        @endif
                    </div>
                    <p class="mt-2 whitespace-pre-line text-sm text-ink/90">{{ $a->body }}</p>
                    <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
                        <p class="text-xs text-muted">{{ $a->author?->name }} · {{ $a->created_at->format('j M Y, g:i A') }}</p>
                        <a href="{{ \App\Support\WhatsApp::chatUrl(null, '*'.$a->title."*\n\n".$a->body."\n\n— PRS: ".route('announcements.index')) }}" target="_blank" rel="noopener"
                           class="btn-ghost btn-sm text-emerald-600"><x-icon name="chat" class="size-4" /> Share to WhatsApp</a>
                    </div>
                </article>
            @empty
                <div class="card"><x-empty icon="megaphone" title="No announcements yet" /></div>
            @endforelse
            <div>{{ $announcements->links() }}</div>
        </div>

        @if ($canManage)
            <form method="POST" action="{{ route('announcements.store') }}" class="card card-body h-fit space-y-3">
                @csrf
                <p class="card-title">Post an announcement</p>
                <input name="title" class="input" placeholder="Title" required maxlength="150" value="{{ old('title') }}">
                <textarea name="body" rows="5" class="input" placeholder="Message" required maxlength="3000">{{ old('body') }}</textarea>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_pinned" value="1" class="checkbox"> Pin to top</label>
                <button class="btn-primary w-full">Post</button>
            </form>
        @endif
    </div>
</x-layouts.app>
