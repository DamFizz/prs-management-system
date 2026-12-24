@php
    $toPay = $payments->filter(fn ($row) => $row['due'] > 0 || $row['status'] === 'rejected');
    $checking = $payments->where('status', 'pending')->count();
@endphp
<x-layouts.app title="Home">
    {{-- Who, when, and the punch card while a session is running --}}
    <section class="hero">
        <p class="hero-sub">{{ now()->format('l, j F') }}</p>
        <h1 class="hero-title mt-0.5">{{ \App\Support\Greeting::now() }}, {{ $user->shortName() }}</h1>

        @if ($session)
            @php($place = $session->location?->name ?? 'Deleted location')
            @if (! $record)
                <p class="mt-5 text-[15px] font-semibold">{{ $session->title }} has started</p>
                <p class="hero-sub">Clock in when you arrive at {{ $place }}.</p>
                <a href="{{ route('attendance.index') }}" class="hero-btn mt-4"><x-icon name="fingerprint" class="size-5" /> Clock in</a>
            @elseif ($record->isOpen())
                <a href="{{ route('attendance.index') }}" class="hero-block flex items-center gap-3">
                    <x-icon name="fingerprint" class="size-6 shrink-0" />
                    <span class="min-w-0 flex-1"><span class="block text-[15px] font-semibold">Clocked in at {{ $record->clock_in_at->format('g:i A') }}</span><span class="hero-sub block">{{ $record->stateLabel() }} · {{ $place }}</span></span>
                    <span class="shrink-0 text-sm font-semibold">Clock out</span>
                    <x-icon name="chevron-right" class="size-4 shrink-0 text-white/70" />
                </a>
            @else
                <div class="hero-block active:scale-100">
                    <p class="text-[15px] font-semibold">Clocked out at {{ $record->clock_out_at->format('g:i A') }}</p>
                    <p class="hero-sub">Done for today. Thank you for coming.</p>
                </div>
            @endif
        @endif
    </section>

    @include('dashboard.partials.closed')

    {{-- Phones: one list, money first. Computers: two columns that each stack on their own. --}}
    <div class="flex flex-col gap-4 lg:grid lg:grid-cols-5 lg:items-start lg:gap-5">
        <div class="contents lg:order-2 lg:col-span-2 lg:flex lg:flex-col lg:gap-5">
            {{-- My payments: what is left to pay comes first, in plain words --}}
            <div class="card order-1 overflow-hidden">
                <a href="{{ route('payments.index') }}" class="flex items-center gap-3 px-4 py-4 sm:px-5">
                    @if ($toPay->isNotEmpty())
                        <span class="icon-chip bg-brand-50 text-brand-700"><x-icon name="wallet" /></span>
                        <div class="min-w-0 flex-1">
                            <p class="text-xs font-medium text-muted">Left to pay</p>
                            <p class="text-2xl font-bold tracking-tight text-ink tabular-nums">RM {{ number_format($toPay->sum('due'), 2) }}</p>
                            <p class="text-xs text-muted">{{ $toPay->count() }} {{ \Illuminate\Support\Str::plural('item', $toPay->count()) }}@if ($checking) · {{ $checking }} being checked @endif</p>
                        </div>
                        <span class="btn-primary btn-sm shrink-0 px-4">Pay</span>
                    @else
                        <span class="icon-chip bg-emerald-50 text-emerald-700"><x-icon name="check" /></span>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-semibold text-ink">{{ $payments->isEmpty() ? 'No payments right now' : 'Nothing left to pay' }}</p>
                            <p class="text-xs text-muted">{{ $checking ? $checking.' '.\Illuminate\Support\Str::plural('receipt', $checking).' being checked by the finance team.' : 'You are all settled.' }}</p>
                        </div>
                        <x-icon name="chevron-right" class="size-4 shrink-0 text-muted" />
                    @endif
                </a>
                @if ($payments->isNotEmpty())
                    <ul class="divide-y divide-line border-t border-line">
                        @foreach ($payments as $row)
                            @php($meta = \App\Models\PaymentSubmission::FOR_PAYER[$row['status']])
                            <li>
                                <a href="{{ route('payments.show', $row['category']) }}" class="flex min-h-14 items-center gap-3 px-4 py-2.5 transition-colors active:bg-fill sm:px-5">
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate text-sm font-medium text-ink">{{ $row['category']->name }}</p>
                                        <p class="text-xs text-muted tabular-nums">{{ $row['due'] > 0 ? ($row['recorded'] ? 'RM '.number_format($row['due'], 2).' left' : $row['category']->priceLabel()) : ($row['submission'] ? 'RM '.number_format((float) $row['submission']->amount, 2) : $row['category']->priceLabel()) }}</p>
                                    </div>
                                    <x-badge :tone="$meta['tone']" class="shrink-0">{{ $meta['label'] }}</x-badge>
                                    <x-icon name="chevron-right" class="size-4 shrink-0 text-muted/70" />
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>

            <div class="card order-4 overflow-hidden">
                <div class="flex items-center justify-between border-b border-line px-4 py-3 sm:px-5">
                    <p class="card-title">Notifications</p>
                    <a href="{{ route('notifications.index') }}" class="btn-ghost btn-sm">All</a>
                </div>
                @forelse ($notifications as $notification)
                    <a href="{{ route('notifications.open', $notification->id) }}" class="flex gap-3 border-b border-line px-4 py-3 last:border-0 active:bg-fill sm:px-5">
                        <span class="mt-1.5 size-2 shrink-0 rounded-full {{ $notification->read_at ? 'bg-transparent' : 'bg-brand-600' }}"></span>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm {{ $notification->read_at ? 'text-ink' : 'font-semibold text-ink' }}">{{ $notification->data['title'] ?? '' }}</p>
                            <p class="line-clamp-2 text-xs text-muted">{{ $notification->data['message'] ?? '' }}</p>
                            <p class="mt-0.5 text-[11px] text-muted/80">{{ $notification->created_at->diffForHumans() }}</p>
                        </div>
                    </a>
                @empty
                    <x-empty compact icon="bell" title="You're all caught up" />
                @endforelse
            </div>
        </div>

        <div class="contents lg:order-1 lg:col-span-3 lg:flex lg:flex-col lg:gap-5">
            <div class="order-2">
                @include('dashboard.partials.agenda')
            </div>

            <div class="order-3">
                @include('dashboard.partials.announcements')
            </div>
        </div>
    </div>
</x-layouts.app>
