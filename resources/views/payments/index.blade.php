<x-layouts.app title="Payments">
    <x-page-header title="Payments" subtitle="Pay by scanning the QR with your banking app, then upload your receipt." />

    <div class="grid gap-4 sm:grid-cols-2">
        @forelse ($categories as $row)
            @php($c = $row['category'])
            @php($meta = \App\Models\PaymentSubmission::STATUSES[$row['status']])
            <div class="card card-body flex flex-col">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="font-semibold text-ink">{{ $c->name }}</p>
                        @if ($c->description) <p class="text-sm text-muted">{{ $c->description }}</p> @endif
                    </div>
                    <x-badge :tone="$meta['tone']">{{ $meta['label'] }}</x-badge>
                </div>
                <p class="mt-4 text-2xl font-semibold text-brand-900">{{ $row['submission'] && ! in_array($row['status'], ['unpaid', 'rejected'], true) ? 'RM '.number_format((float) $row['submission']->amount, 2) : ($row['recorded'] && $row['outstanding'] > 0 ? 'RM '.number_format($row['outstanding'], 2) : $c->priceLabel()) }}</p>
                @if ($row['recorded'])
                    <p class="text-xs text-muted">{{ $row['outstanding'] > 0 ? 'Balance — RM '.number_format((float) $c->amount - $row['outstanding'], 2).' already recorded by the finance team' : 'Recorded as paid by the finance team' }}</p>
                @endif
                @if ($row['submission']?->items && ! in_array($row['status'], ['unpaid', 'rejected'], true)) <p class="text-xs text-muted">{{ $row['submission']->itemsSummary() }}</p> @endif
                @if ($c->due_date) <p class="text-xs text-muted">Due {{ $c->due_date->format('j M Y') }}</p> @endif
                @if ($row['status'] === 'rejected' && $row['submission']?->rejection_reason)
                    <p class="mt-3 rounded-md bg-red-50 px-3 py-2 text-xs text-red-700">Rejected: {{ $row['submission']->rejection_reason }}</p>
                @endif
                <div class="mt-auto pt-4">
                    @if (in_array($row['status'], ['unpaid', 'rejected'], true))
                        <a href="{{ route('payments.show', $c) }}" class="btn-accent w-full">{{ $row['status'] === 'rejected' ? 'Pay again' : 'Pay Now' }}</a>
                    @else
                        <a href="{{ route('payments.show', $c) }}" class="btn-secondary w-full">View</a>
                    @endif
                </div>
            </div>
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
