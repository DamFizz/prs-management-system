<x-layouts.app title="Payment verification">
    @php($canManage = auth()->user()->can('payments.manage'))
    <x-page-header title="Payment verification" subtitle="Check the receipts people uploaded, then approve or reject them.">
        @if ($canManage)
            <x-slot:actions>
                <a href="{{ route('finance.export', request()->query()) }}" class="btn-secondary btn-sm"><x-icon name="download" class="size-4" /> Export CSV</a>
            </x-slot:actions>
        @endif
    </x-page-header>

    {{-- What needs doing, in one glance --}}
    <div class="mb-4 grid gap-3 sm:grid-cols-2">
        @if ($totals['pending'] > 0 && $status !== 'pending')
            <a href="{{ route('finance.index', ['status' => 'pending']) }}" class="card row-link flex items-center gap-3 !bg-amber-50 ring-1 ring-amber-200">
                <span class="icon-chip bg-amber-100 text-amber-700"><x-icon name="clock" class="size-5" /></span>
                <span class="min-w-0 flex-1"><span class="block font-semibold text-amber-900">{{ $totals['pending'] }} waiting for you</span><span class="block text-xs text-amber-800">Tap to check them</span></span>
                <x-icon name="chevron-right" class="size-5 text-amber-700" />
            </a>
        @else
            <div class="card card-body flex items-center gap-3">
                <span class="icon-chip bg-emerald-50 text-emerald-600"><x-icon name="check" class="size-5" /></span>
                <span class="min-w-0 flex-1"><span class="block font-semibold text-ink">{{ $totals['pending'] > 0 ? $totals['pending'].' waiting — listed below' : 'All checked' }}</span><span class="block text-xs text-muted">{{ $totals['pending'] > 0 ? 'Tap Review on each one' : 'No receipts waiting right now' }}</span></span>
            </div>
        @endif
        <div class="card card-body flex items-center gap-3">
            <span class="icon-chip bg-brand-50 text-brand-700"><x-icon name="wallet" class="size-5" /></span>
            <span class="min-w-0 flex-1"><span class="block text-xs text-muted">Money approved so far</span><span class="block text-xl font-semibold text-ink">RM {{ number_format($totals['collected'], 2) }}</span></span>
        </div>
    </div>

    @if ($canManage)
        <a href="{{ route('finance.categories.index') }}" class="card row-link mb-4 flex items-center gap-3">
            <span class="icon-chip bg-surface text-ink"><x-icon name="tag" class="size-5" /></span>
            <span class="min-w-0 flex-1"><span class="block font-semibold text-ink">Set up what people pay for</span><span class="block text-xs text-muted">Add a payment (fee, shirt …), its price and QR, or close one</span></span>
            <x-icon name="chevron-right" class="size-5 text-muted" />
        </a>
    @endif

    <div class="card">
        <form class="flex flex-col gap-3 border-b border-line p-4">
            {{-- One clear filter: tap a status to see those receipts --}}
            <div class="segmented" role="tablist" aria-label="Show receipts">
                @foreach (['pending' => 'Waiting', 'approved' => 'Approved', 'rejected' => 'Rejected', 'all' => 'All'] as $key => $label)
                    <a href="{{ route('finance.index', array_merge(request()->except('page'), ['status' => $key])) }}" role="tab" aria-selected="{{ $status === $key ? 'true' : 'false' }}" class="segmented-item {{ $status === $key ? 'is-active' : '' }}">
                        {{ $label }} <span class="segmented-count {{ $key === 'pending' && $totals['pending'] ? 'is-alert' : '' }}">{{ $key === 'all' ? $totals['all'] : $totals[$key] }}</span>
                    </a>
                @endforeach
            </div>
            <input type="hidden" name="status" value="{{ $status }}">
            <div class="grid grid-cols-2 gap-2 sm:flex sm:justify-end">
                <select name="category" class="input py-1.5 sm:w-auto" onchange="this.form.submit()" aria-label="Category">
                    <option value="">All categories</option>
                    @foreach ($categories as $c)
                        <option value="{{ $c->id }}" @selected((string) request('category') === (string) $c->id)>{{ $c->name }}</option>
                    @endforeach
                </select>
                <input name="q" value="{{ request('q') }}" placeholder="Search name" class="input py-1.5 sm:w-48" aria-label="Search name">
            </div>
        </form>
        @if ($submissions->isEmpty())
            <x-empty icon="check" title="Nothing here" :text="$status === 'pending' ? 'No payments waiting for verification.' : null" />
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Facilitator</th><th>Category</th><th>Amount</th><th class="hidden sm:table-cell">Submitted</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($submissions as $s)
                            <tr>
                                <td><p class="font-medium text-ink">{{ $s->user->name }} @if ($s->isOnline())<x-badge tone="green">Online</x-badge>@endif</p><p class="text-xs text-muted">{{ $s->reference ? 'Ref: '.$s->reference : '' }}</p></td>
                                <td>{{ $s->category->name }}@if ($s->items)<p class="max-w-56 truncate text-xs text-muted">{{ $s->itemsSummary() }}</p>@endif</td>
                                <td class="whitespace-nowrap">RM {{ number_format((float) $s->amount, 2) }}</td>
                                <td class="hidden whitespace-nowrap sm:table-cell">{{ $s->submitted_at->format('j M, g:i A') }}</td>
                                <td><x-badge :tone="$s->statusTone()">{{ $s->statusLabel() }}</x-badge></td>
                                <td class="text-right">@if ($s->status === 'pending' && auth()->user()->can('payments.verify'))<a href="{{ route('finance.submissions.show', $s) }}" class="btn-primary btn-sm">Review</a>@else<a href="{{ route('finance.submissions.show', $s) }}" class="btn-ghost btn-sm">View</a>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-line p-4">{{ $submissions->links() }}</div>
        @endif
    </div>

    @if ($summary->isNotEmpty())
        <h2 class="mb-3 mt-8 text-base font-semibold text-ink">Collection summary by category</h2>
        <div class="card">
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Category</th><th>Approved</th><th>Pending</th><th>Not paid</th><th>Collected</th><th>Expected</th></tr></thead>
                    <tbody>
                        @foreach ($summary as $row)
                            <tr>
                                <td class="font-medium text-ink">{{ $row['category']->name }} @unless ($row['category']->is_active) <x-badge tone="slate">Closed</x-badge> @endunless</td>
                                <td>{{ $row['approved'] }}</td>
                                <td>{{ $row['pending'] }}</td>
                                <td>{{ $row['unpaid'] }}</td>
                                <td class="whitespace-nowrap font-medium">RM {{ number_format($row['collected'], 2) }}</td>
                                <td class="whitespace-nowrap text-muted">{{ $row['expected'] === null ? '—' : 'RM '.number_format($row['expected'], 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</x-layouts.app>
