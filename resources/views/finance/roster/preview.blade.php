<x-layouts.app title="Check the list">
    @php
        $by = collect($rows)->groupBy('status');
        $meta = \App\Models\PaymentRosterEntry::STATUSES;
    @endphp
    <x-page-header title="Check before importing" :subtitle="count($rows).' people found. Untick anyone you don\'t want to import.'" :back="route('finance.roster.import')" />

    <form method="POST" action="{{ route('finance.roster.store') }}" class="space-y-5" x-data="{ cat: '{{ $category?->id }}' }">
        @csrf
        <textarea name="text" class="hidden">{{ $text }}</textarea>

        <div class="grid grid-cols-3 gap-3">
            @foreach (['paid', 'partial', 'unpaid'] as $s)
                <div class="card card-body">
                    <p class="stat-label">{{ $meta[$s]['label'] }}</p>
                    <p class="stat-value {{ ['paid' => 'text-emerald-700', 'partial' => 'text-amber-700', 'unpaid' => 'text-red-700'][$s] }}">{{ $by->get($s)?->count() ?? 0 }}</p>
                </div>
            @endforeach
        </div>

        <div class="card card-body grid gap-4 sm:grid-cols-3 sm:items-end">
            <div class="sm:col-span-3">
                <label class="label" for="category_id">Import into</label>
                <select id="category_id" name="category_id" class="input" x-model="cat">
                    <option value="">New category…</option>
                    @foreach ($categories as $c)
                        <option value="{{ $c->id }}">{{ $c->name }} — {{ $c->priceLabel() }}</option>
                    @endforeach
                </select>
            </div>
            <template x-if="!cat">
                <div class="contents">
                    <div class="sm:col-span-2">
                        <label class="label" for="new_name">New category name</label>
                        <input id="new_name" name="new_name" class="input" value="{{ old('new_name', $parsed['title']) }}" placeholder="e.g. Yuran PRS 2026">
                    </div>
                    <div>
                        <label class="label" for="new_amount">Amount per person (RM)</label>
                        <input id="new_amount" name="new_amount" type="number" step="0.01" min="0" class="input" value="{{ old('new_amount', $parsed['amount']) }}">
                    </div>
                    <p class="text-xs text-muted sm:col-span-3">The new category starts closed, so nobody is asked to pay in PRS until you open it and add a QR.</p>
                </div>
            </template>
            @error('new_name') <p class="error sm:col-span-3">{{ $message }}</p> @enderror
            @if (! $category)
                <p class="text-xs text-amber-700 sm:col-span-3">Paid / partly paid below are worked out with RM {{ number_format((float) $parsed['amount'], 2) }} per person{{ $parsed['amount'] ? '' : ' (no amount found in the list)' }}. Choosing an existing category re-checks them on import.</p>
            @endif
        </div>

        @foreach (['paid', 'partial', 'unpaid'] as $s)
            @continue(! $by->has($s))
            <div class="card">
                <div class="flex items-center justify-between border-b border-line px-4 py-3">
                    <p class="card-title">{{ $meta[$s]['label'] }} <span class="font-normal text-muted">({{ $by[$s]->count() }})</span></p>
                </div>
                <ul class="divide-y divide-line">
                    @foreach ($by[$s] as $row)
                        <li class="flex items-start gap-3 px-4 py-2.5">
                            <input type="checkbox" class="checkbox mt-1" checked onchange="this.nextElementSibling.disabled = this.checked">
                            <input type="hidden" name="skip[]" value="{{ $row['key'] }}" disabled>
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-medium text-ink">{{ $row['name'] }}</p>
                                <p class="truncate text-xs text-muted">{{ $row['group'] ?? 'No group' }}@if ($row['user']) · account: {{ $row['user']->name }}@endif</p>
                            </div>
                            <p class="shrink-0 text-sm font-medium {{ $s === 'unpaid' ? 'text-muted' : 'text-ink' }}">{{ $row['amount'] > 0 ? 'RM '.number_format($row['amount'], 2) : '—' }}</p>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endforeach

        <div class="flex flex-wrap items-center gap-3">
            <button class="btn-primary">Import {{ count($rows) }} people</button>
            <a href="{{ route('finance.roster.import') }}" class="btn-ghost">Back</a>
        </div>
    </form>
</x-layouts.app>
