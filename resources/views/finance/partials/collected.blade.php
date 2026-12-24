{{-- What each payment category has brought in. Expects $rows from PaymentService::categorySummary(). --}}
@if ($rows->isEmpty())
    <x-empty compact icon="wallet" title="No payment categories yet" />
@else
    <div class="flex items-baseline justify-between gap-3 border-b border-line px-4 py-4 sm:px-5">
        <p class="text-sm text-muted">Money collected</p>
        <p class="text-2xl font-semibold tracking-tight text-ink tabular-nums">RM {{ number_format($rows->sum('collected'), 2) }}</p>
    </div>
    <div class="list">
        @foreach ($rows as $row)
            <div class="flex items-start justify-between gap-4 px-4 py-3 sm:px-5">
                <div class="min-w-0">
                    <p class="row-title">{{ $row['category']->name }}@unless ($row['category']->is_active) <span class="text-[13px] font-normal text-muted">closed</span>@endunless</p>
                    <p class="row-sub">{{ $row['approved'] }} paid{{ $row['pending'] ? ' · '.$row['pending'].' being checked' : '' }} · {{ $row['unpaid'] }} still to pay</p>
                </div>
                <p class="shrink-0 text-right text-[15px] font-semibold text-ink tabular-nums">RM {{ number_format($row['collected'], 2) }}@if (($row['expected'] ?? null) !== null)<span class="block text-[13px] font-normal text-muted">of {{ number_format($row['expected'], 2) }}</span>@endif</p>
            </div>
        @endforeach
    </div>
@endif
