<x-layouts.app title="Payments">
    <x-page-header title="Payments" subtitle="Tap an item to pay. Items that need you are at the top." />

    @php($due = $categories->sum('due'))
    @if ($due > 0)
        @php($n = $categories->filter(fn ($r) => $r['due'] > 0)->count())
        <div class="card mb-4 flex items-center gap-3 px-4 py-3.5 sm:px-5">
            <span class="icon-chip bg-brand-50 text-brand-700"><x-icon name="wallet" /></span>
            <p class="min-w-0 flex-1 text-sm text-muted"><span class="block text-xl font-bold tracking-tight text-ink tabular-nums">RM {{ number_format($due, 2) }}</span>left to pay for {{ $n }} {{ \Illuminate\Support\Str::plural('item', $n) }}</p>
        </div>
    @endif

    <div class="grid gap-4 sm:grid-cols-2">
        @forelse ($categories as $row)
            @php($c = $row['category'])
            @php($meta = \App\Models\PaymentSubmission::FOR_PAYER[$row['status']])
            @php($open = in_array($row['status'], ['unpaid', 'rejected'], true))
            @php($groups = $c->optionGroups())
            @php([$priceLabel, $price] = match (true) {
                $row['submission'] && ! $open => ['Paid', (float) $row['submission']->amount],
                $row['recorded'] && $row['outstanding'] > 0 => ['Balance to pay', (float) $row['outstanding']],
                $groups !== [] => ['From', $c->startingPrice()],
                default => ['Amount', (float) $c->amount],
            })
            <a href="{{ route('payments.show', $c) }}" class="card flex flex-col p-4 transition active:scale-[0.99] sm:p-5">
                <div class="flex items-start gap-3">
                    <div class="min-w-0 flex-1">
                        <p class="text-[17px] font-semibold leading-snug text-ink">{{ $c->name }}</p>
                        @if ($c->description)
                            <p class="mt-1 line-clamp-2 whitespace-pre-line text-sm text-muted">{{ $c->description }}</p>
                        @endif
                    </div>
                    <x-badge :tone="$meta['tone']" class="mt-0.5 shrink-0">{{ $meta['label'] }}</x-badge>
                </div>

                @if ($open && $groups !== [])
                    {{-- The choices people pick from, at a glance --}}
                    <div class="mt-3 flex flex-wrap gap-1.5">
                        @foreach (array_slice($groups[0]['choices'], 0, 4) as $choice)
                            <span class="rounded-lg bg-fill px-2.5 py-1 text-[13px] text-ink">{{ $choice['label'] }} <span class="text-muted tabular-nums">RM {{ number_format((float) $c->amount + (float) $choice['price'], 0) }}</span></span>
                        @endforeach
                        @if (count($groups[0]['choices']) > 4 || count($groups) > 1)
                            <span class="rounded-lg px-1 py-1 text-[13px] text-muted">+ {{ count($groups) > 1 ? strtolower($groups[1]['name']) : 'more' }}</span>
                        @endif
                    </div>
                @endif

                @if ($row['status'] === 'rejected' && $row['submission']?->rejection_reason)
                    <p class="mt-3 rounded-xl bg-red-50 px-3 py-2 text-[13px] text-red-700"><b class="font-semibold">Why it was sent back:</b> {{ $row['submission']->rejection_reason }}</p>
                @endif
                @if ($row['submission']?->items && ! $open)
                    <p class="mt-2 text-[13px] text-muted">{{ $row['submission']->itemsSummary() }}</p>
                @endif

                <div class="mt-auto flex items-end justify-between gap-3 pt-4">
                    <div class="min-w-0">
                        <p class="text-xs text-muted">{{ $priceLabel }}@if ($c->due_date && $open) · due {{ $c->due_date->format('j M') }}@endif</p>
                        <p class="text-[22px] font-semibold leading-tight text-ink tabular-nums">RM {{ number_format($price, 2) }}</p>
                        @if ($row['recorded'])
                            <p class="text-xs text-muted">{{ $row['outstanding'] > 0 ? 'RM '.number_format((float) $c->amount - $row['outstanding'], 2).' already recorded' : 'Recorded as paid by the finance team' }}</p>
                        @endif
                    </div>
                    <span class="{{ $open ? 'btn-primary' : 'btn-secondary' }} btn-sm px-4">{{ $open ? ($row['status'] === 'rejected' ? 'Pay again' : 'Pay') : 'View' }}</span>
                </div>
            </a>
        @empty
            <div class="card sm:col-span-2"><x-empty icon="wallet" title="No payments at the moment" text="Payments set by the finance team will appear here." /></div>
        @endforelse
    </div>

    @if ($history->isNotEmpty())
        <h2 class="mb-3 mt-8 text-base font-semibold text-ink">Submission history</h2>
        <div class="card">
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Category</th><th>Amount</th><th>Submitted</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($history as $s)
                            <tr>
                                <td><p class="font-medium text-ink">{{ $s->category->name }}</p>@if ($s->items)<p class="text-xs text-muted">{{ $s->itemsSummary() }}</p>@endif</td>
                                <td>RM {{ number_format((float) $s->amount, 2) }}</td>
                                <td class="whitespace-nowrap">{{ $s->submitted_at->format('j M Y, g:i A') }}</td>
                                <td><x-badge :tone="$s->statusTone()">{{ $s->statusLabel() }}</x-badge></td>
                                <td class="text-right">@if ($s->receipt_file_id)<a href="{{ route('payments.receipt', $s) }}" target="_blank" class="btn-ghost btn-sm">Receipt</a>@else<span class="text-xs text-muted">Paid online</span>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</x-layouts.app>
