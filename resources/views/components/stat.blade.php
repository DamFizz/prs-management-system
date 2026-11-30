@props(['label', 'value', 'hint' => null, 'href' => null, 'tone' => null])
@php
    $toneClass = match ($tone) {
        'red' => 'text-red-600',
        'amber' => 'text-amber-600',
        'green' => 'text-emerald-600',
        'accent' => 'text-amber-600',
        default => 'text-ink',
    };
@endphp
<{{ $href ? 'a' : 'div' }} @if ($href) href="{{ $href }}" @endif {{ $attributes->merge(['class' => 'card card-body block'.($href ? ' transition-colors hover:border-brand-500/30 hover:bg-surface/40' : '')]) }}>
    <p class="stat-label">{{ $label }}</p>
    <p class="stat-value mt-1 {{ $toneClass }}">{{ $value }}</p>
    @if ($hint)
        <p class="mt-0.5 text-xs text-muted">{{ $hint }}</p>
    @endif
</{{ $href ? 'a' : 'div' }}>
