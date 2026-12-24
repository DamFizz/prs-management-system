<x-layouts.app title="Audit log">
    @php($part = fn (string $module) => ['auth' => 'Sign-in'][$module] ?? ucfirst(str_replace('_', ' ', $module)))
    <x-page-header title="Audit log" subtitle="Who did what, and when." />

    <form class="mb-4 grid grid-cols-[minmax(0,9rem)_minmax(0,1fr)] gap-2 sm:max-w-lg">
        <select name="module" class="input bg-card ring-1 ring-line/60" aria-label="Part of PRS" onchange="this.form.submit()">
            <option value="">Everything</option>
            @foreach ($modules as $m) <option value="{{ $m }}" @selected(request('module') === $m)>{{ $part($m) }}</option> @endforeach
        </select>
        <input name="q" type="search" value="{{ request('q') }}" placeholder="Search" class="input bg-card ring-1 ring-line/60" aria-label="Search what happened">
    </form>

    @forelse ($logs->groupBy(fn ($log) => $log->created_at->format('Y-m-d')) as $entries)
        @php($day = $entries->first()->created_at)
        <h2 class="mb-2 mt-6 px-1 text-sm font-semibold text-ink first-of-type:mt-0">{{ $day->isToday() ? 'Today' : ($day->isYesterday() ? 'Yesterday' : $day->format('l, j M Y')) }}</h2>
        <div class="card list overflow-hidden">
            @foreach ($entries as $log)
                <div class="flex gap-3 px-4 py-3 sm:px-5">
                    <time class="w-[4.25rem] shrink-0 pt-px text-[13px] text-muted tabular-nums" datetime="{{ $log->created_at->toIso8601String() }}">{{ $log->created_at->format('g:i A') }}</time>
                    <div class="min-w-0 flex-1">
                        <p class="text-[15px] leading-snug text-ink">{{ $log->description }}</p>
                        <p class="row-sub">{{ $log->user && ! str_contains((string) $log->description, $log->user->name) ? $log->user->name.' · ' : ($log->user ? '' : 'System · ') }}{{ $part($log->module) }}@if ($log->ip_address)<span class="hidden sm:inline"> · {{ $log->ip_address }}</span>@endif</p>
                    </div>
                </div>
            @endforeach
        </div>
    @empty
        <div class="card"><x-empty icon="history" title="Nothing found" text="Try another word, or show everything." /></div>
    @endforelse
    <div class="mt-4">{{ $logs->links() }}</div>
</x-layouts.app>
