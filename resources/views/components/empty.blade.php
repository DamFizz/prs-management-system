@props(['icon' => 'info', 'title', 'text' => null])
<div {{ $attributes->merge(['class' => 'flex flex-col items-center px-6 py-10 text-center']) }}>
    <x-icon :name="$icon" class="mb-2 size-7 text-muted/70" />
    <p class="text-[17px] font-semibold text-ink">{{ $title }}</p>
    @if ($text)
        <p class="muted mt-1 max-w-sm">{{ $text }}</p>
    @endif
    {{ $slot }}
</div>
