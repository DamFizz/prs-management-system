@props(['icon' => 'info', 'title', 'text' => null])
<div {{ $attributes->merge(['class' => 'flex flex-col items-center px-6 py-10 text-center']) }}>
    <div class="mb-3 grid size-11 place-items-center rounded-full bg-brand-50 text-brand-700"><x-icon :name="$icon" /></div>
    <p class="text-sm font-medium text-ink">{{ $title }}</p>
    @if ($text)
        <p class="muted mt-1 max-w-sm">{{ $text }}</p>
    @endif
    {{ $slot }}
</div>
