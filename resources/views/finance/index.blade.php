<x-layouts.app title="Payment verification">
    @php($canManage = auth()->user()->can('payments.manage'))
    <x-page-header title="Payment verification" subtitle="Check the receipts people uploaded, then approve or reject them.">
        @if ($canManage)
            <x-slot:actions>
                <a href="{{ route('finance.export', request()->query()) }}" class="btn-secondary btn-sm"><x-icon name="download" class="size-4" /> Export CSV</a>
            </x-slot:actions>
        @endif
    </x-page-header>

    {{-- Admins and teachers: nudge the reviewers --}}
    @if ($totals['pending'] > 0 && $reviewers->isNotEmpty())
        <form method="POST" action="{{ route('finance.remind') }}" class="card mb-4" x-data="{ open: false }">
            @csrf
            <button type="button" class="row-link w-full text-left" @click="open = !open" :aria-expanded="open">
                <x-icon name="bell" class="size-5 shrink-0 text-brand-700" />
                <span class="min-w-0 flex-1">
                    <span class="block font-semibold text-ink">Remind the reviewers</span>
                    <span class="block text-xs text-muted">
                        {{ $totals['pending'] }} {{ str('payment')->plural($totals['pending']) }} waiting.
                        @if ($lastReminder) Last reminder {{ \Illuminate\Support\Carbon::parse($lastReminder['at'])->diffForHumans() }} by {{ $lastReminder['by'] }}. @endif
                    </span>
                </span>
                <x-icon name="chevron-down" class="size-4 text-muted transition-transform duration-200" ::class="open && 'rotate-180'" />
            </button>
            <div x-show="open" x-collapse x-cloak>
                <div class="space-y-3 border-t border-line p-4">
                    <div>
                        <p class="label">Who gets it <span class="font-normal">· tap to add or remove</span></p>
                        <div class="flex flex-wrap gap-1.5">
                            @foreach ($reviewers as $r)
                                <label class="inline-flex max-w-full cursor-pointer items-center gap-1.5 rounded-[10px] bg-fill px-3 py-1.5 text-sm font-medium text-ink transition-colors active:scale-[0.97] has-checked:bg-primary has-checked:text-on-primary">
                                    <input type="checkbox" name="recipients[]" value="{{ $r->id }}" class="sr-only" @checked(in_array($r->id, $usualReviewers))>
                                    <span class="truncate">{{ $r->name }}</span>
                                    @if ($r->telegramLink) <x-icon name="send" class="size-3.5 opacity-70" title="Telegram" /> @endif
                                    @if ($r->whatsappLink) <x-icon name="chat" class="size-3.5 opacity-70" title="WhatsApp" /> @endif
                                </label>
                            @endforeach
                        </div>
                        <p class="hint">Ticked: the finance team and whoever checked payments lately. <x-icon name="send" class="inline size-3" /> Telegram · <x-icon name="chat" class="inline size-3" /> WhatsApp; everyone also gets it in PRS and as a phone alert.</p>
                    </div>
                    <div>
                        <label class="label" for="remind-note">Add a note (optional)</label>
                        <input id="remind-note" name="note" class="input" maxlength="300" placeholder="Tolong semak sebelum mesyuarat esok">
                        <p class="hint">They get: "Hai [name], anda masih ada {{ $totals['pending'] }} bayaran yang belum disemak…" with your note and a link to check them.</p>
                    </div>
                    <button class="btn-primary w-full sm:w-auto"><x-icon name="send" class="size-4" /> Send reminder</button>
                </div>
            </div>
        </form>
    @endif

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
