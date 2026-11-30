<x-layouts.app title="Payment verification">
    @php($canManage = auth()->user()->can('payments.manage'))
    <x-page-header title="Payment verification" subtitle="Review receipts submitted by facilitators.">
        @if ($canManage)
            <x-slot:actions>
                <a href="{{ route('finance.categories.index') }}" class="btn-secondary btn-sm"><x-icon name="tag" class="size-4" /> Categories & QR</a>
                <a href="{{ route('finance.export', request()->query()) }}" class="btn-primary btn-sm"><x-icon name="download" class="size-4" /> Export CSV</a>
            </x-slot:actions>
        @endif
    </x-page-header>

    <div class="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-5">
        <x-stat label="Total received" :value="$totals['all']" hint="submissions" />
        <x-stat label="Pending" :value="$totals['pending']" tone="amber" :href="route('finance.index', ['status' => 'pending'])" />
        <x-stat label="Approved" :value="$totals['approved']" tone="green" :href="route('finance.index', ['status' => 'approved'])" />
        <x-stat label="Rejected" :value="$totals['rejected']" :href="route('finance.index', ['status' => 'rejected'])" />
        <x-stat label="Verified collection" :value="'RM '.number_format($totals['collected'], 2)" class="col-span-2 lg:col-span-1" />
    </div>

    <div class="card">
        <form class="flex flex-col gap-3 border-b border-line p-4 sm:flex-row sm:items-center">
            <div class="flex flex-wrap gap-1">
                @foreach (['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'all' => 'All'] as $key => $label)
                    <a href="{{ route('finance.index', array_merge(request()->except('page'), ['status' => $key])) }}" class="tab {{ $status === $key ? 'tab-active' : '' }}">{{ $label }}</a>
                @endforeach
            </div>
            <input type="hidden" name="status" value="{{ $status }}">
            <div class="flex flex-1 gap-2 sm:justify-end">
                <select name="category" class="input w-auto py-1.5" onchange="this.form.submit()">
                    <option value="">All categories</option>
                    @foreach ($categories as $c)
                        <option value="{{ $c->id }}" @selected((string) request('category') === (string) $c->id)>{{ $c->name }}</option>
                    @endforeach
                </select>
                <input name="q" value="{{ request('q') }}" placeholder="Search name" class="input w-40 py-1.5">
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
                                <td class="text-right"><a href="{{ route('finance.submissions.show', $s) }}" class="btn-ghost btn-sm">{{ $s->status === 'pending' && auth()->user()->can('payments.verify') ? 'Review' : 'View' }}</a></td>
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
