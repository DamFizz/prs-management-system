@props(['icon' => 'info', 'title', 'text' => null, 'compact' => false])
@if ($compact)
    {{-- One quiet line: for cards on the home page that are empty --}}
    <div {{ $attributes->merge(['class' => 'flex items-center gap-3 px-4 py-4 sm:px-5']) }}>
        <x-icon :name="$icon" class="size-5 shrink-0 text-muted/70" />
        <div class="min-w-0">
            <p class="text-sm font-medium text-ink">{{ $title }}</p>
            @if ($text)
                <p class="text-xs text-muted">{{ $text }}</p>
            @endif
        </div>
        {{ $slot }}
    </div>
@else
    <div {{ $attributes->merge(['class' => 'flex flex-col items-center px-6 py-10 text-center']) }}>
        <x-icon :name="$icon" class="mb-2 size-7 text-muted/70" />
        <p class="text-[17px] font-semibold text-ink">{{ $title }}</p>
        @if ($text)
            <p class="muted mt-1 max-w-sm">{{ $text }}</p>
        @endif
        {{ $slot }}
    </div>
@endif
