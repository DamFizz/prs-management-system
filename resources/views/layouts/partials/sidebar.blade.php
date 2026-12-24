<div class="flex h-16 shrink-0 items-center gap-3 px-5">
    <img src="/icons/prs-crest.png" alt="" width="133" height="160" class="h-10 w-auto">
    <div class="leading-tight">
        <p class="text-sm font-semibold text-ink">PRS</p>
        <p class="text-[11px] text-muted">Management System</p>
    </div>
</div>
<nav class="flex-1 space-y-4 overflow-y-auto px-3 pb-6 pt-1 [scrollbar-width:thin] [scrollbar-color:var(--color-line)_transparent]">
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
                            <span class="grid min-w-5 place-items-center rounded-full bg-pop px-1.5 text-[11px] font-bold leading-5 text-white tabular-nums">{{ $badges[$item['badge']] }}</span>
                        @endif
                    </a>
                @endforeach
            </div>
        </div>
    @endforeach
</nav>
