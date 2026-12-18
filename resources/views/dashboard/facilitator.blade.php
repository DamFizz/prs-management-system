<x-layouts.app title="Dashboard">
    <div class="mb-6">
        <p class="text-sm text-muted">{{ now()->format('l, j F Y') }}</p>
        <h1 class="page-title">Hi, {{ $user->name }}</h1>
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

    <div class="grid gap-5 lg:grid-cols-5">
        <div class="space-y-5 lg:col-span-3">
            @include('dashboard.partials.agenda')
            @include('dashboard.partials.announcements')
        </div>
        <div class="space-y-5 lg:col-span-2">
            <div class="card">
                <div class="flex items-center justify-between border-b border-line px-4 py-3">
                    <p class="card-title">My payments</p>
                    <a href="{{ route('payments.index') }}" class="btn-ghost btn-sm">Pay</a>
                </div>
                @forelse ($payments as $row)
                    @php($meta = \App\Models\PaymentSubmission::STATUSES[$row['status']])
                    <a href="{{ route('payments.show', $row['category']) }}" class="flex items-center justify-between gap-3 border-b border-line px-4 py-3 last:border-0 hover:bg-surface/60">
                        <div class="min-w-0">
                            <p class="truncate text-sm font-medium text-ink">{{ $row['category']->name }}</p>
                            <p class="text-xs text-muted">RM {{ number_format((float) $row['category']->amount, 2) }}</p>
                        </div>
                        <x-badge :tone="$meta['tone']">{{ $meta['label'] }}</x-badge>
                    </a>
                @empty
                    <x-empty icon="wallet" title="No payments required" />
                @endforelse
            </div>

            <div class="card">
                <div class="flex items-center justify-between border-b border-line px-4 py-3">
                    <p class="card-title">Notifications</p>
                    <a href="{{ route('notifications.index') }}" class="btn-ghost btn-sm">All</a>
                </div>
                @forelse ($notifications as $notification)
                    <a href="{{ route('notifications.open', $notification->id) }}" class="block border-b border-line px-4 py-3 last:border-0 hover:bg-surface/60">
                        <p class="text-sm {{ $notification->read_at ? 'text-ink' : 'font-semibold text-brand-900' }}">{{ $notification->data['title'] ?? '' }}</p>
                        <p class="line-clamp-2 text-xs text-muted">{{ $notification->data['message'] ?? '' }}</p>
                    </a>
                @empty
                    <x-empty icon="bell" title="You're all caught up" />
                @endforelse
            </div>
        </div>
    </div>
</x-layouts.app>
