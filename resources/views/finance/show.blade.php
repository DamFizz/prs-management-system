<x-layouts.app title="Payment #{{ $submission->id }}">
    @php($canVerify = auth()->user()->can('payments.verify'))
    @php($lockedByRank = $submission->status !== 'pending' && (int) $submission->verifier_level > auth()->user()->level())
    <x-page-header :title="$submission->user->name.' — '.$submission->category->name" :back="route('finance.index')" />

    <div class="grid gap-5 lg:grid-cols-5">
        <div class="card overflow-hidden lg:col-span-3">
            <div class="flex items-center justify-between border-b border-line px-5 py-3">
                <p class="card-title">{{ $submission->isOnline() ? 'Paid online' : 'Uploaded receipt' }}</p>
                @if ($submission->receipt)
                    <a href="{{ route('payments.receipt', [$submission, 'download' => 1]) }}" class="btn-ghost btn-sm"><x-icon name="download" class="size-4" /> Download</a>
                @endif
            </div>
            @if (! $submission->receipt)
                <div class="flex flex-col items-center gap-2 px-5 py-12 text-center">
                    <span class="grid size-12 place-items-center rounded-full bg-emerald-50 text-emerald-700"><x-icon name="check" class="size-6" /></span>
                    <p class="font-medium text-ink">Paid online through {{ $submission->gatewayLabel() }}</p>
                    <p class="max-w-sm text-sm text-muted">The bank confirmed this payment, so it was approved automatically. No receipt is needed. Reference: {{ $submission->reference }}</p>
                </div>
            @elseif ($submission->receipt->isImage())
                <a href="{{ route('payments.receipt', $submission) }}" target="_blank" class="block bg-surface p-3">
                    <img src="{{ route('payments.receipt', $submission) }}" alt="Receipt" class="mx-auto max-h-[70vh] rounded-md">
                </a>
            @else
                <iframe src="{{ route('payments.receipt', $submission) }}" class="h-[70vh] w-full bg-surface" title="Receipt PDF"></iframe>
            @endif
        </div>

        <div class="space-y-5 lg:col-span-2">
            <div class="card card-body">
                <dl class="space-y-3 text-sm">
                    <div class="flex justify-between gap-4"><dt class="text-muted">Status</dt><dd><x-badge :tone="$submission->statusTone()">{{ $submission->statusLabel() }}</x-badge></dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-muted">Facilitator</dt><dd class="text-right font-medium">{{ $submission->user->name }}<br><span class="text-xs font-normal text-muted">{{ $submission->user->email }}</span></dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-muted">Category</dt><dd class="font-medium">{{ $submission->category->name }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-muted">Amount</dt><dd class="font-semibold text-brand-900">RM {{ number_format((float) $submission->amount, 2) }}</dd></div>
                    @if ($submission->items)
                        <div><dt class="mb-1 text-muted">Order</dt><dd>@include('payments.partials.items', ['items' => $submission->items])</dd></div>
                    @endif
                    <div class="flex justify-between gap-4"><dt class="text-muted">Reference</dt><dd>{{ $submission->reference ?: '—' }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-muted">Submitted</dt><dd>{{ $submission->submitted_at->format('j M Y, g:i A') }}</dd></div>
                    @if ($submission->verifier)
                        <div class="flex justify-between gap-4"><dt class="text-muted">Verified by</dt><dd class="text-right">{{ $submission->verifier->name }}<br><span class="text-xs text-muted">{{ $submission->verified_at?->format('j M Y, g:i A') }}</span></dd></div>
                    @endif
                    @if ($submission->rejection_reason)
                        <div><dt class="text-muted">Rejection reason</dt><dd class="mt-1 rounded-md bg-red-50 p-2 text-red-800">{{ $submission->rejection_reason }}</dd></div>
                    @endif
                </dl>
            </div>

            @if ($canVerify)
                @if ($lockedByRank)
                    <div class="rounded-lg border border-line bg-surface p-4 text-sm text-muted">
                        <x-icon name="lock" class="mr-1 inline size-4" /> Verified by {{ $submission->verifier?->name }}. Only someone of the same or higher level can change this decision.
                    </div>
                @else
                    <form method="POST" action="{{ route('finance.submissions.review', $submission) }}" class="card card-body space-y-3" x-data="{ decision: '' }">
                        @csrf
                        <p class="card-title">{{ $submission->status === 'pending' ? 'Verify payment' : 'Change decision' }}</p>
                        <div>
                            <label class="label" for="internal_remarks">Internal remarks <span class="font-normal text-muted">(staff only)</span></label>
                            <textarea id="internal_remarks" name="internal_remarks" rows="2" class="input">{{ old('internal_remarks', $submission->internal_remarks) }}</textarea>
                        </div>
                        <div x-show="decision === 'rejected'" x-cloak>
                            <label class="label" for="rejection_reason">Reason for rejection <span class="font-normal text-muted">(shown to facilitator)</span></label>
                            <textarea id="rejection_reason" name="rejection_reason" rows="2" class="input" :required="decision === 'rejected'" placeholder="e.g. Amount does not match, receipt unclear…">{{ old('rejection_reason') }}</textarea>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <button name="decision" value="approved" class="btn-primary" @click="decision = 'approved'" onclick="return confirm('Approve this payment?')">
                                <x-icon name="check" class="size-4" /> Approve
                            </button>
                            <button type="button" x-show="decision !== 'rejected'" class="btn-secondary text-red-600" @click="decision = 'rejected'">Reject…</button>
                            <button x-cloak x-show="decision === 'rejected'" name="decision" value="rejected" class="btn-danger">Confirm reject</button>
                        </div>
                        <button formaction="{{ route('finance.submissions.remarks', $submission) }}" formnovalidate class="btn-ghost btn-sm w-full">Save remarks only</button>
                    </form>
                @endif
            @elseif ($submission->internal_remarks)
                <div class="card card-body text-sm"><p class="stat-label mb-1">Internal remarks</p>{{ $submission->internal_remarks }}</div>
            @endif

            @if (auth()->user()->can('payments.manage') && ! $lockedByRank)
                <form method="POST" action="{{ route('finance.submissions.destroy', $submission) }}"
                      onsubmit="return confirm('Delete this payment permanently? The receipt is erased too and it cannot be undone.{{ $submission->status === 'approved' ? ' It will no longer count as paid.' : '' }}')">
                    @csrf @method('DELETE')
                    <button class="btn-danger w-full"><x-icon name="trash" class="size-4" /> Delete this payment</button>
                    <p class="mt-1.5 text-center text-xs text-muted">For a wrong upload, a test or a duplicate.{{ $submission->status === 'approved' ? ' The person will show as not paid again.' : '' }}</p>
                </form>
            @endif

            @if ($history->isNotEmpty())
                <div class="card card-body">
                    <p class="card-title mb-2">Earlier submissions for this category</p>
                    @foreach ($history as $h)
                        <a href="{{ route('finance.submissions.show', $h) }}" class="flex items-center justify-between py-1.5 text-sm hover:text-brand-700">
                            <span>{{ $h->submitted_at->format('j M Y') }}</span>
                            <x-badge :tone="$h->statusTone()">{{ $h->statusLabel() }}</x-badge>
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</x-layouts.app>
