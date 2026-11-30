{{-- Line items of an order-style payment. --}}
<ul class="divide-y divide-line text-sm">
    @foreach ($items as $item)
        <li class="flex items-center justify-between gap-3 py-1.5">
            <span class="min-w-0 text-ink">{{ $item['label'] }} @if ((int) $item['qty'] > 1)<span class="text-muted">× {{ $item['qty'] }}</span>@endif</span>
            <span class="shrink-0 font-medium text-ink">RM {{ number_format((float) $item['subtotal'], 2) }}</span>
        </li>
    @endforeach
</ul>
