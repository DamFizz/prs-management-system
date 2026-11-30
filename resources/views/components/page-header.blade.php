@props(['title', 'subtitle' => null, 'back' => null])
<div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
    <div class="min-w-0">
        @if ($back)
            <a href="{{ $back }}" class="-ml-1.5 mb-1 inline-flex items-center gap-0.5 text-[17px] text-brand-700 transition active:opacity-50"><x-icon name="chevron-left" class="size-6" /> Back</a>
        @endif
        <h1 class="page-title">{{ $title }}</h1>
        @if ($subtitle)
            <p class="muted mt-1">{{ $subtitle }}</p>
        @endif
    </div>
    @isset($actions)
        <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
    @endisset
</div>
