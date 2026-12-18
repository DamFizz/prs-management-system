<div class="flex h-16 shrink-0 items-center gap-3 px-5">
    <img src="/icons/prs-crest.png" alt="" width="133" height="160" class="h-10 w-auto">
    <div class="leading-tight">
        <p class="text-sm font-semibold text-ink">PRS</p>
        <p class="text-[11px] text-muted">Management System</p>
    </div>
</div>
<nav class="flex-1 space-y-4 overflow-y-auto px-3 pb-3 pt-1 [scrollbar-width:thin] [scrollbar-color:var(--color-line)_transparent]">
    @foreach ($groups as $heading => $items)
        <div>
            @if ($heading !== '')
                <p class="mb-1 px-3 text-[13px] font-semibold text-ink">{{ $heading }}</p>
            @endif
            <div class="space-y-0.5">
                @foreach ($items as $item)
                    @php($active = $isActive($item['active']))
                    <a href="{{ route($item['route']) }}" class="nav-link {{ $active ? 'nav-link-active' : '' }}" @if ($active) aria-current="page" @endif>
                        <x-icon :name="$item['icon']" class="size-[19px] {{ $active ? '' : 'text-muted' }}" />
                        <span class="flex-1">{{ $item['label'] }}</span>
                        @if (isset($item['badge']) && ($badges[$item['badge']] ?? 0) > 0)
                            <span class="rounded-full px-1.5 text-[12px] font-semibold leading-5 {{ $active ? 'bg-white/25 text-on-primary' : 'text-muted' }}">{{ $badges[$item['badge']] }}</span>
                        @endif
                    </a>
                @endforeach
            </div>
        </div>
    @endforeach
</nav>
<div class="border-t border-line p-3">
    <div class="flex items-center gap-3 rounded-xl px-2 py-2">
        <span class="grid size-8 place-items-center rounded-full bg-brand-50 text-xs font-semibold text-brand-700">{{ $user->initials() }}</span>
        <div class="min-w-0 flex-1">
            <p class="truncate text-sm font-medium text-ink">{{ $user->name }}</p>
            <p class="truncate text-[11px] text-muted">{{ $user->roleLabel() }}</p>
        </div>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button class="rounded-lg p-1.5 text-muted hover:bg-surface hover:text-ink" title="Log out" aria-label="Log out"><x-icon name="logout" class="size-4" /></button>
        </form>
    </div>
</div>
