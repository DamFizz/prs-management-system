@php
    $hour = (int) now()->format('G');
    $greeting = $hour < 12 ? 'Selamat pagi' : ($hour < 15 ? 'Selamat tengah hari' : ($hour < 19 ? 'Selamat petang' : 'Selamat malam'));
    $toPay = $payments->filter(fn ($row) => $row['due'] > 0 || $row['status'] === 'rejected');
    $checking = $payments->where('status', 'pending')->count();
    $firstName = \Illuminate\Support\Str::before(trim($user->name).' ', ' ');
@endphp
<x-layouts.app title="Home">
    <div class="mb-5">
        <p class="text-sm font-medium text-muted">{{ now()->format('l, j F') }}</p>
        <h1 class="page-title mt-0.5">{{ $greeting }}, {{ $firstName }}</h1>
    </div>

    {{-- Attendance: only while a punch card session is active --}}
    @php($closedParts = \App\Support\Maintenance::active())
    @if ($closedParts)
        <div class="mb-4 space-y-2">
            @foreach ($closedParts as $part)
                <div class="flex items-start gap-3 rounded-[14px] bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-200">
                    <x-icon name="clock" class="mt-0.5 size-4 shrink-0" />
                    <p class="flex-1"><b>{{ $part['key'] === 'everything' ? 'PRS' : $part['label'] }}</b> is under maintenance{{ $part['until'] && $part['until']->isFuture() ? ' until about '.$part['until']->format($part['until']->isToday() ? 'g:i A' : 'D j M, g:i A') : '' }}.@if ($part['alternative']) <span class="block text-amber-800">{{ $part['alternative'] }}</span>@endif</p>
                </div>
            @endforeach
        </div>
    @endif
    @if ($session)
    <div class="card mb-5 overflow-hidden">
        <div class="flex flex-col gap-4 p-5 sm:flex-row sm:items-center">
            <div class="grid size-8 shrink-0 place-items-center text-brand-700">
                <x-icon name="fingerprint" class="size-6" />
            </div>
            <div class="flex-1">
                @if (! $record)
                    <p class="font-semibold text-ink">{{ $session->title }} has started</p>
                    <p class="muted">{{ (($session->location?->name) ?? 'Deleted location') }} · Clock in when you arrive.</p>
                @elseif ($record->isOpen())
                    <p class="font-semibold text-ink">Clocked in at {{ $record->clock_in_at->format('g:i A') }}</p>
                    <p class="muted">Status: <x-badge :tone="$record->stateTone()">{{ $record->stateLabel() }}</x-badge></p>
                @else
                    <p class="font-semibold text-ink">Clocked out at {{ $record->clock_out_at->format('g:i A') }}</p>
                    <p class="muted">Thank you for your attendance today.</p>
                @endif
            </div>
            @if (! $record || $record->isOpen())
                <a href="{{ route('attendance.index') }}" class="{{ $record ? 'btn-secondary' : 'btn-accent' }} btn-lg w-full sm:w-auto">
                    {{ $record ? 'Clock out / view' : 'Clock in' }}
                </a>
            @endif
        </div>
    </div>
    @endif

    <div class="grid gap-4 lg:grid-cols-5 lg:gap-5">
        {{-- My payments: what is left to pay comes first, in plain words --}}
        <div class="card overflow-hidden lg:order-2 lg:col-span-2">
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

        <div class="lg:order-1 lg:col-span-3">
            @include('dashboard.partials.agenda')
        </div>

        <div class="lg:order-3 lg:col-span-3">
            @include('dashboard.partials.announcements')
        </div>

        <div class="card overflow-hidden lg:order-4 lg:col-span-2">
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
</x-layouts.app>
