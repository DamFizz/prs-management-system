<x-layouts.app title="Payment verification">
    @php($canManage = auth()->user()->can('payments.manage'))
    <x-page-header title="Payment verification" subtitle="Check each receipt, then approve it or send it back.">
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

    <div class="card overflow-hidden">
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
            <x-empty icon="check" :title="$status === 'pending' ? 'All checked' : 'Nothing here'" :text="$status === 'pending' ? 'No receipts are waiting right now.' : 'Try another filter or name.'" />
        @else
            <div class="list">
                @foreach ($submissions as $s)
                    @php($review = $s->status === 'pending' && auth()->user()->can('payments.verify'))
                    <div class="list-row">
                        <a href="{{ route('finance.submissions.show', $s) }}" class="row-cover" aria-label="{{ $review ? 'Review' : 'View' }} {{ $s->user->name }}, {{ $s->category->name }}"></a>
                        <x-avatar :name="$s->user->name" />
                        <div class="min-w-0 flex-1">
                            <p class="row-title">{{ $s->user->name }}</p>
                            <p class="row-sub">{{ $s->category->name }}@if ($s->items) · {{ $s->itemsSummary() }}@endif</p>
                            <p class="row-sub">{{ $s->submitted_at->diffForHumans() }}{{ $s->isOnline() ? ' · paid online' : '' }}{{ $s->reference ? ' · ref '.$s->reference : '' }}</p>
                        </div>
                        <div class="flex shrink-0 flex-col items-end gap-1.5">
                            <p class="text-[15px] font-semibold text-ink tabular-nums">RM {{ number_format((float) $s->amount, 2) }}</p>
                            @if ($review)
                                <span class="btn-primary btn-sm pointer-events-none">Review</span>
                            @else
                                <x-badge :tone="$s->statusTone()">{{ $s->status === 'pending' ? 'Waiting' : $s->statusLabel() }}</x-badge>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
            @if ($submissions->hasPages()) <div class="border-t border-line p-4">{{ $submissions->links() }}</div> @endif
        @endif
    </div>

    @if ($canManage || $summary->isNotEmpty())
    <h2 class="section-title mb-3 mt-9">Money</h2>
    <div class="card overflow-hidden">
        @if ($summary->isNotEmpty())
            @include('finance.partials.collected', ['rows' => $summary])
        @endif
        @if ($canManage)
            <a href="{{ route('finance.categories.index') }}" class="row-link {{ $summary->isNotEmpty() ? 'border-t border-line' : '' }}">
                <x-icon name="tag" class="size-5 shrink-0 text-brand-700" />
                <span class="min-w-0 flex-1"><span class="row-title block">Set up what people pay for</span><span class="row-sub block">Prices, QR codes, open or close a payment</span></span>
                <x-icon name="chevron-right" class="size-4 text-muted/60" />
            </a>
        @endif
    </div>
    @endif
</x-layouts.app>
