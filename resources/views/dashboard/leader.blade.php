@php
    $todo = collect([
        ['show' => isset($finance), 'count' => $finance['pending'] ?? 0, 'label' => ($finance['pending'] ?? 0) === 1 ? 'payment to check' : 'payments to check', 'icon' => 'wallet', 'tone' => 'bg-amber-50 text-amber-700', 'href' => route('finance.index', ['status' => 'pending'])],
        ['show' => isset($openIncidentCount), 'count' => $openIncidentCount ?? 0, 'label' => ($openIncidentCount ?? 0) === 1 ? 'attendance alert to look at' : 'attendance alerts to look at', 'icon' => 'alert', 'tone' => 'bg-red-50 text-red-700', 'href' => route('attendance.incidents.index')],
        ['show' => $user->can('users.manage'), 'count' => $people['pending'], 'label' => $people['pending'] === 1 ? 'new sign-up to approve' : 'new sign-ups to approve', 'icon' => 'users', 'tone' => 'bg-brand-50 text-brand-700', 'href' => route('members.index', ['status' => 'pending'])],
    ])->filter(fn ($t) => $t['show'] && $t['count'] > 0);

    $actions = collect([
        ['can' => $user->can('attendance.toggle') || $user->can('attendance.monitor'), 'label' => $session ? 'Live monitor' : 'Punch card', 'icon' => 'fingerprint', 'href' => route('attendance.monitor')],
        ['can' => $user->can('payments.verify') || $user->can('payments.view'), 'label' => 'Check payments', 'icon' => 'check', 'href' => route('finance.index')],
        ['can' => true, 'label' => 'Tentative', 'icon' => 'calendar', 'href' => route('tentative.index')],
        ['can' => $user->can('users.view') || $user->can('users.manage'), 'label' => 'Members', 'icon' => 'users', 'href' => route('members.index')],
        ['can' => $user->can('announcements.manage'), 'label' => 'Announce', 'icon' => 'megaphone', 'href' => route('announcements.index')],
        ['can' => $user->can('payments.manage'), 'label' => 'Payment items', 'icon' => 'tag', 'href' => route('finance.categories.index')],
        ['can' => $user->can('reports.attendance') || $user->can('reports.finance'), 'label' => 'Reports', 'icon' => 'chart', 'href' => route('reports.index')],
        ['can' => $user->can('settings.manage'), 'label' => 'Settings', 'icon' => 'settings', 'href' => route('admin.settings.index')],
    ])->filter(fn ($a) => $a['can'])->values();
@endphp
<x-layouts.app title="Home">
    {{-- Who, when, and the punch card at a glance --}}
    @php($a = $attendance ?? null)
    <section class="hero">
        <p class="hero-sub">{{ now()->format('l, j F') }}</p>
        <h1 class="hero-title mt-0.5">{{ \App\Support\Greeting::now() }}, {{ $user->shortName() }}</h1>

        @if ($session)
            <a href="{{ route('attendance.monitor') }}" class="hero-block">
                <span class="flex items-center gap-2.5">
                    <span class="size-2.5 shrink-0 rounded-full bg-[#4ade80] ring-4 ring-[#4ade80]/20"></span>
                    <span class="min-w-0 flex-1"><span class="block truncate text-[15px] font-semibold">{{ $session->title }}</span><span class="hero-sub block">On since {{ $session->started_at->format($session->started_at->isToday() ? 'g:i A' : 'j M, g:i A') }}</span></span>
                    <x-icon name="chevron-right" class="size-4 shrink-0 text-white/70" />
                </span>
                @if ($a)
                    <span class="mt-4 grid grid-cols-4 gap-2 border-t border-white/15 pt-3.5">
                        @foreach ([['Inside', $a['byState']['present'] ?? 0], ['Outside', $a['byState']['away'] ?? 0], ['Ponteng?', $a['byState']['ponteng'] ?? 0], ['Not in yet', $a['notIn']]] as [$label, $n])
                            <span class="block"><span class="block text-[26px] font-semibold leading-none tracking-tight tabular-nums">{{ $n }}</span><span class="mt-1.5 block text-[12px] font-medium leading-tight text-white/75">{{ $label }}</span></span>
                        @endforeach
                    </span>
                @endif
            </a>
        @elseif ($user->can('attendance.toggle'))
            <p class="hero-sub mt-5">The punch card is off.</p>
            <a href="{{ route('attendance.monitor') }}" class="hero-btn mt-3"><x-icon name="fingerprint" class="size-5" /> Start punch card</a>
        @endif
    </section>

    @include('dashboard.partials.closed')

    {{-- What needs attention --}}
    <div class="card mb-4 overflow-hidden">
        @forelse ($todo as $t)
            <a href="{{ $t['href'] }}" class="row-link border-b border-line last:border-0">
                <span class="icon-chip {{ $t['tone'] }}"><x-icon :name="$t['icon']" /></span>
                <p class="min-w-0 flex-1 text-sm text-ink"><span class="text-base font-bold">{{ $t['count'] }}</span> {{ $t['label'] }}</p>
                <x-icon name="chevron-right" class="size-4 text-muted" />
            </a>
        @empty
            <div class="flex items-center gap-3 px-4 py-4 sm:px-5">
                <span class="icon-chip bg-emerald-50 text-emerald-700"><x-icon name="check" /></span>
                <div>
                    <p class="text-sm font-semibold text-ink">All clear</p>
                    <p class="text-xs text-muted">Nothing is waiting for you right now.</p>
                </div>
            </div>
        @endforelse
    </div>

    {{-- Shortcuts: one quiet panel, one-colour icons --}}
    <div class="card mb-4 grid grid-cols-4 gap-y-1 p-2 lg:grid-cols-8">
        @foreach ($actions as $action)
            <a href="{{ $action['href'] }}" class="flex flex-col items-center gap-1.5 rounded-xl px-1 py-3 text-center text-[12px] font-medium leading-tight text-ink transition-colors active:bg-fill sm:text-[13px]">
                <x-icon :name="$action['icon']" class="size-6 text-ink/70" />
                {{ $action['label'] }}
            </a>
        @endforeach
    </div>

    {{-- Money collected --}}
    @isset($money)
        <div class="card mb-4 overflow-hidden">
            <div class="flex items-end justify-between gap-3 p-4 sm:p-5">
                <div class="min-w-0">
                    <p class="text-xs font-medium text-muted">Money collected</p>
                    <p class="mt-0.5 text-3xl font-semibold tracking-tight text-ink tabular-nums">RM {{ number_format($money['total'], 2) }}</p>
                    @if ($money['pendingCount'] > 0)
                        <a href="{{ route('finance.index', ['status' => 'pending']) }}" class="mt-1 inline-block text-xs font-medium text-brand-700 hover:underline">+ RM {{ number_format($money['pending'], 2) }} waiting to be checked ({{ $money['pendingCount'] }})</a>
                    @endif
                </div>
                <a href="{{ route('finance.index') }}" class="btn-ghost btn-sm shrink-0">Details</a>
            </div>
            @if ($money['categories'])
                <ul class="divide-y divide-line border-t border-line">
                    @foreach ($money['categories'] as $row)
                        @php($pct = $row['expected'] ? min(100, round($row['collected'] / $row['expected'] * 100)) : null)
                        <li class="px-4 py-3 sm:px-5">
                            <div class="flex items-baseline justify-between gap-3">
                                <p class="min-w-0 truncate text-sm font-medium text-ink">{{ $row['category']->name }} @unless ($row['category']->is_active) <span class="text-xs font-normal text-muted">(closed)</span> @endunless</p>
                                <p class="shrink-0 text-sm font-semibold text-ink">RM {{ number_format($row['collected'], 2) }}@if ($row['expected']) <span class="text-xs font-normal text-muted">/ {{ number_format($row['expected'], 0) }}</span>@endif</p>
                            </div>
                            @if ($pct !== null)
                                <div class="mt-2 h-2 overflow-hidden rounded-full bg-surface">
                                    <div class="h-full rounded-full bg-emerald-500" style="width: {{ $pct }}%"></div>
                                </div>
                            @endif
                            <p class="mt-1 text-xs text-muted">
                                @if ($row['paid'] === 0 && ! $row['listCount'])
                                    No one has paid yet
                                @else
                                    {{ $row['paid'] }} paid{{ $row['listCount'] ? ' of '.$row['listCount'].' on the list' : '' }}@if ($pct !== null) · {{ $pct }}%@endif
                                @endif
                            </p>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endisset

    <div class="grid gap-4 lg:grid-cols-2">
        @include('dashboard.partials.agenda')
        @include('dashboard.partials.announcements')
    </div>
</x-layouts.app>
