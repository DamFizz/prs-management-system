<x-layouts.app title="Registration checker">
    <x-page-header title="Who hasn't registered?" subtitle="Paste the list of PRS members. PRS shows who already has an account and who still needs to register. Nothing is saved." :back="route('members.index')" />

    <div class="grid gap-5 lg:grid-cols-3">
        <form method="POST" action="{{ route('members.check.run') }}" class="card card-body space-y-3 {{ $result ? '' : 'lg:col-span-2' }}">
            @csrf
            <label class="label" for="text">Member list</label>
            <textarea id="text" name="text" rows="{{ $result ? 10 : 16 }}" class="input font-mono text-xs" required placeholder="TAHUN 2 SVM
1. AHMAD ALI
2. SITI AMINAH BINTI RAZAK

(or simply one name per line)">{{ old('text', $text) }}</textarea>
            @error('text') <p class="error">{{ $message }}</p> @enderror
            <button class="btn-primary w-full sm:w-auto">Check</button>
            <p class="text-xs text-muted">Payment lists work too. The amounts are ignored. Names are matched without caring about capitals, punctuation or "bin / binti".</p>
        </form>

        @if ($result)
            @php
                $missingText = collect($result['missing'])->groupBy(fn ($r) => $r['group'] ?? '')->map(fn ($rows, $group) => ($group !== '' ? $group."\n" : '').$rows->values()->map(fn ($r, $i) => ($i + 1).'. '.mb_strtoupper($r['name']))->implode("\n"))->implode("\n\n");
            @endphp
            <div class="space-y-5 lg:col-span-2">
                <div class="grid grid-cols-3 gap-3">
                    <div class="card card-body"><p class="stat-label">Registered</p><p class="stat-value text-emerald-700">{{ count($result['registered']) }}</p></div>
                    <div class="card card-body"><p class="stat-label">Check</p><p class="stat-value text-amber-700">{{ count($result['maybe']) }}</p></div>
                    <div class="card card-body"><p class="stat-label">Not registered</p><p class="stat-value text-red-700">{{ count($result['missing']) }}</p></div>
                </div>

                @if ($result['missing'])
                    <div class="card" x-data="{ copied: false }">
                        <div class="flex items-center justify-between gap-3 border-b border-line px-4 py-3">
                            <p class="card-title">Not registered yet <span class="font-normal text-muted">({{ count($result['missing']) }})</span></p>
                            <button type="button" class="btn-secondary btn-sm" @click="navigator.clipboard?.writeText($refs.copy.value).then(() => { copied = true; setTimeout(() => copied = false, 2000) }).catch(() => { $refs.copy.select(); document.execCommand('copy'); copied = true })">
                                <x-icon name="check" class="size-4" x-show="copied" /><span x-text="copied ? 'Copied' : 'Copy names'"></span>
                            </button>
                        </div>
                        <textarea x-ref="copy" class="sr-only" readonly tabindex="-1">{{ $missingText }}</textarea>
                        <ul class="divide-y divide-line">
                            @foreach ($result['missing'] as $r)
                                <li class="px-4 py-2.5"><p class="text-sm font-medium text-ink">{{ $r['name'] }}</p>@if ($r['group'])<p class="text-xs text-muted">{{ $r['group'] }}</p>@endif</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if ($result['maybe'])
                    <div class="card">
                        <div class="border-b border-line px-4 py-3">
                            <p class="card-title">Probably registered, please check <span class="font-normal text-muted">({{ count($result['maybe']) }})</span></p>
                            <p class="text-xs text-muted">The name is spelled a little differently from the account.</p>
                        </div>
                        <ul class="divide-y divide-line">
                            @foreach ($result['maybe'] as $r)
                                <li class="flex items-center justify-between gap-3 px-4 py-2.5">
                                    <div class="min-w-0"><p class="truncate text-sm font-medium text-ink">{{ $r['name'] }}</p><p class="truncate text-xs text-muted">{{ $r['group'] ?? '' }}</p></div>
                                    <a href="{{ route('members.show', $r['user']) }}" class="shrink-0 text-right text-xs text-brand-700 hover:underline">account:<br>{{ $r['user']->name }}</a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if ($result['registered'])
                    <details class="card group">
                        <summary class="flex min-h-12 cursor-pointer list-none items-center gap-3 px-4 py-3 text-sm font-semibold text-ink"><span class="flex-1">Registered <span class="font-normal text-muted">{{ count($result['registered']) }}</span></span><x-icon name="chevron-right" class="size-4 shrink-0 text-muted transition-transform duration-150 group-open:rotate-90" /></summary>
                        <ul class="divide-y divide-line border-t border-line">
                            @foreach ($result['registered'] as $r)
                                <li class="flex items-center justify-between gap-3 px-4 py-2.5">
                                    <div class="min-w-0"><p class="truncate text-sm text-ink">{{ $r['name'] }}</p><p class="truncate text-xs text-muted">{{ $r['group'] ?? '' }}</p></div>
                                    <div class="flex shrink-0 items-center gap-2">
                                        @if ($r['user']->status !== 'active') <x-badge tone="amber">{{ \App\Models\User::STATUSES[$r['user']->status] ?? $r['user']->status }}</x-badge> @endif
                                        <a href="{{ route('members.show', $r['user']) }}" class="text-xs text-brand-700 hover:underline">View</a>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    </details>
                @endif
            </div>
        @else
            <div class="card card-body space-y-2 text-sm text-muted">
                <p class="card-title">How it works</p>
                <p>Paste the PRS member list (numbered like in WhatsApp, or one name per line). You get three lists:</p>
                <ul class="list-disc space-y-1 pl-5">
                    <li><b class="text-ink">Not registered</b>: tap <b>Copy names</b> and send them in the group.</li>
                    <li><b class="text-ink">Check</b>: an account with a similar name exists.</li>
                    <li><b class="text-ink">Registered</b>: already have an account.</li>
                </ul>
            </div>
        @endif
    </div>
</x-layouts.app>
