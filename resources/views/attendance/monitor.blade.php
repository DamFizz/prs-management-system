<x-layouts.app title="Attendance Live Monitor">
    @if (! $session)
        <x-page-header title="Attendance" subtitle="The punch card is off. Turn it on when the program starts." />

        @can('attendance.toggle')
            @if ($locations->isEmpty())
                <div class="card">
                    <x-empty icon="pin" title="No attendance location yet" text="Set the hall's location and geofence radius first.">
                        @can('attendance.locations.manage')
                            <a href="{{ route('attendance.locations.index') }}" class="btn-primary mt-4">Add a location</a>
                        @else
                            <p class="muted mt-3">Ask a teacher or admin to add the location.</p>
                        @endcan
                    </x-empty>
                </div>
            @else
                <form method="POST" action="{{ route('attendance.sessions.start') }}" class="card card-body max-w-2xl space-y-4">
                    @csrf
                    <p class="card-title">Start the punch card</p>
                    <div>
                        <label class="label" for="title">Session name</label>
                        <input id="title" name="title" class="input" required value="{{ old('title', 'Orientasi '.now()->format('j M Y')) }}">
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="label" for="location_id">Attendance location</label>
                            <select id="location_id" name="location_id" class="input" required>
                                @foreach ($locations as $location)
                                    <option value="{{ $location->id }}">{{ $location->name }} ({{ $location->radius_m }} m)</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="label" for="program_id">Program <span class="font-normal text-muted">(optional)</span></label>
                            <select id="program_id" name="program_id" class="input">
                                <option value="">—</option>
                                @foreach ($programs as $program)
                                    <option value="{{ $program->id }}">{{ $program->title }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="sm:w-1/2">
                        <label class="label" for="absence_threshold_min">Suspect ponteng after this many minutes outside</label>
                        <input id="absence_threshold_min" name="absence_threshold_min" type="number" min="5" max="240" class="input" value="{{ old('absence_threshold_min', $defaultThreshold) }}">
                    </div>
                    <div class="border-t border-line pt-4">
                        @include('attendance.partials.duty-picker', ['selected' => []])
                    </div>
                    <div class="flex flex-col gap-2.5 border-t border-line pt-4 sm:flex-row sm:items-center sm:gap-4">
                        <button class="btn-primary btn-lg"><x-icon name="fingerprint" class="size-5" /> Start now</button>
                        <p class="text-[13px] text-muted">Facilitators get an alert and can clock in right away.</p>
                    </div>
                </form>
            @endif
        @else
            <div class="card"><x-empty icon="fingerprint" title="Punch card inactive" /></div>
        @endcan
    @else
        <div x-data="liveMonitor(@js(route('attendance.monitor.data')))">
            <x-page-header :title="$session->title" :subtitle="(($session->location?->name) ?? 'Deleted location').' · since '.$session->started_at->format($session->started_at->isToday() ? 'g:i A' : 'j M, g:i A').' · started by '.($session->starter?->shortName() ?? '—')">
                <x-slot:actions>
                    @can('attendance.toggle')
                        <form method="POST" action="{{ route('attendance.sessions.roll-call', $session) }}">
                            @csrf
                            <button class="btn-secondary btn-sm" data-confirm="Send a roll call to every clocked-in facilitator?"><x-icon name="bell" class="size-4" /> Roll call</button>
                        </form>
                        <form method="POST" action="{{ route('attendance.sessions.end', $session) }}">
                            @csrf
                            <button class="btn-danger btn-sm" data-confirm="End the punch card? Everyone still clocked in will be clocked out.">End session</button>
                        </form>
                    @endcan
                </x-slot:actions>
            </x-page-header>

            {{-- The answer first: how many are where. Tap a number to see who. --}}
            <div class="mb-3 grid grid-cols-3 gap-2 lg:grid-cols-6">
                @foreach ([
                    'present' => ['Inside', '#16a34a'],
                    'away' => ['Outside', '#f59e0b'],
                    'ponteng' => ['Ponteng?', '#e5484d'],
                    'signal' => ['No signal', '#8b8799'],
                    'not_in' => ['Not in yet', '#8a4be8'],
                    'out' => ['Clocked out', '#c9c5d6'],
                ] as $key => [$label, $dot])
                    <button type="button" class="count-tile" @click="pick('{{ $key }}')" :class="filter === '{{ $key }}' && 'is-on'" :aria-pressed="filter === '{{ $key }}'">
                        <b @if ($key === 'ponteng') :class="(data?.counts?.ponteng ?? 0) > 0 && 'text-red-600!'" @endif x-text="data?.counts?.{{ $key }} ?? '–'">–</b>
                        <span><i class="state-dot" style="--dot: {{ $dot }}"></i>{{ $label }}</span>
                    </button>
                @endforeach
            </div>

            <div class="mb-4 flex min-h-8 flex-wrap items-center justify-between gap-x-3 gap-y-1 px-1 text-[13px] text-muted">
                <p class="flex items-center gap-2">
                    <span class="relative flex size-2.5">
                        <span class="absolute inline-flex size-full rounded-full opacity-70" :class="error ? 'bg-red-400' : 'animate-ping bg-emerald-400'"></span>
                        <span class="relative inline-flex size-2.5 rounded-full" :class="error ? 'bg-red-500' : 'bg-emerald-500'"></span>
                    </span>
                    <span class="font-semibold" :class="error ? 'text-red-600' : 'text-emerald-700'" x-text="error ? 'Reconnecting…' : 'Live'"></span>
                    <span>updated <span class="tabular-nums" x-text="data?.updated_at ?? '—'"></span></span>
                </p>
                <button type="button" x-cloak x-show="filter !== 'all'" class="btn-ghost btn-sm" @click="filter = 'all'">Show everyone</button>
            </div>

            <template x-if="error"><p class="mb-3 px-1 text-sm text-red-600" x-text="error"></p></template>

            <template x-if="data?.roll_call">
                <div class="card mb-4 flex items-center gap-3 px-4 py-3 text-sm">
                    <x-icon name="bell" class="size-5 shrink-0 text-brand-700" />
                    <p class="min-w-0 flex-1 text-muted"><b class="font-semibold text-ink"><span x-text="data.roll_call.answered"></span> of <span x-text="data.roll_call.total"></span></b> answered the <span x-text="data.roll_call.issued_at"></span> roll call<span x-show="data.roll_call.open"> · open until <span x-text="data.roll_call.deadline"></span></span></p>
                </div>
            </template>

            <div class="grid items-start gap-4 @can('attendance.map') lg:grid-cols-5 @endcan">
                @can('attendance.map')
                    <div class="card overflow-hidden lg:sticky lg:top-20 lg:order-2 lg:col-span-3" x-data="liveMap" id="live-map">
                        <div class="flex items-center justify-between gap-3 py-2.5 pl-4 pr-2.5">
                            <p class="card-title">Live map <span class="text-sm font-normal text-muted"><span x-text="shown"></span> on it</span></p>
                            <button type="button" class="btn-secondary btn-sm" @click="recenter()"><x-icon name="pin" class="size-4" /> Show all</button>
                        </div>
                        <div x-ref="map" class="h-72 w-full lg:h-[30rem]"></div>
                        <p class="flex items-start gap-1.5 px-4 py-2.5 text-xs text-muted"><x-icon name="lock" class="mt-px size-3.5 shrink-0" /> Shows people only while they are clocked in. Never before, never after.</p>
                    </div>
                @endcan

                <div class="space-y-4 lg:order-1 lg:col-span-2">
                    <div class="card overflow-hidden" x-show="filter !== 'not_in'">
                        <p class="card-title px-4 pb-1 pt-3.5 sm:px-5" x-text="heading"></p>
                        <div class="list">
                            <template x-for="r in rows" :key="r.id">
                                <div class="list-row">
                                    <a class="row-cover" :href="r.url" :aria-label="'Details of ' + r.name"></a>
                                    <span class="avatar ring-2 ring-offset-2 ring-offset-card" :style="`--tw-ring-color: ${ring(r)}`">
                                        <template x-if="r.selfie"><img :src="r.selfie" alt="" loading="lazy"></template>
                                        <template x-if="!r.selfie"><span x-text="r.initials"></span></template>
                                    </span>
                                    <div class="min-w-0 flex-1 pl-0.5">
                                        <p class="row-title" x-text="r.name"></p>
                                        <p class="row-sub"><span :class="r.state === 'suspected_ponteng' && 'font-medium text-red-600'" x-text="r.state_label"></span><span x-show="line(r)" x-text="' · ' + line(r)"></span></p>
                                        <p class="row-sub text-red-600" x-show="r.permission_lost">Turned their location off</p>
                                        <p class="row-sub" x-show="r.flags.length" x-text="r.flags.join(', ')"></p>
                                    </div>
                                    @can('attendance.map')
                                        <button type="button" x-show="r.lat !== null" class="row-act grid size-10 shrink-0 place-items-center rounded-full text-brand-700 transition hover:bg-fill active:scale-90" @click="$dispatch('prs:focus', { id: r.id })" :aria-label="'Show ' + r.name + ' on the map'"><x-icon name="pin" class="size-5" /></button>
                                    @endcan
                                    <x-icon name="chevron-right" class="size-4 shrink-0 text-muted/60" />
                                </div>
                            </template>
                        </div>
                        <template x-if="data && rows.length === 0">
                            <x-empty compact icon="users" title="Nobody here" text="People show up as soon as they clock in." />
                        </template>
                        <template x-if="!data"><p class="px-4 pb-5 pt-2 text-sm text-muted sm:px-5">Loading…</p></template>
                    </div>

                    <div class="card overflow-hidden" x-data="{ all: false }" x-show="filter === 'all' || filter === 'not_in'">
                        <p class="card-title px-4 pb-1 pt-3.5 sm:px-5">Not clocked in yet <span class="text-sm font-normal text-muted" x-text="data?.not_in?.length ?? 0"></span></p>
                        <ul class="px-4 pb-2 sm:px-5">
                            <template x-for="(name, i) in (all || filter === 'not_in' || (data?.not_in?.length ?? 0) < 8 ? data?.not_in ?? [] : data.not_in.slice(0, 5))" :key="i">
                                <li class="border-b border-line/70 py-2.5 text-[15px] text-ink last:border-0" x-text="name"></li>
                            </template>
                        </ul>
                        <button type="button" class="btn-ghost btn-sm mb-3 ml-1.5 sm:ml-2.5" x-show="filter === 'all' && !all && (data?.not_in?.length ?? 0) > 7" @click="all = true">Show all <span x-text="data?.not_in?.length"></span></button>
                        <p class="px-4 pb-4 text-sm text-muted sm:px-5" x-show="data && !data.not_in?.length">Everyone has clocked in.</p>
                    </div>

                    @can('attendance.toggle')
                        <details class="card group" @if ($errors->any()) open @endif>
                            <summary class="flex min-h-14 cursor-pointer list-none items-center gap-3 px-4 py-3 sm:px-5">
                                <span class="min-w-0 flex-1"><span class="row-title block">Who is on duty</span><span class="row-sub block">{{ $onDuty ? count($onDuty).' '.\Illuminate\Support\Str::plural('person', count($onDuty)) : 'Everyone' }}</span></span>
                                <span class="text-[13px] font-semibold text-brand-700">Change</span>
                                <x-icon name="chevron-down" class="size-4 text-muted transition-transform duration-200 group-open:rotate-180" />
                            </summary>
                            <form method="POST" action="{{ route('attendance.sessions.duty', $session) }}" class="space-y-3 border-t border-line p-4 sm:px-5">
                                @csrf @method('PUT')
                                @include('attendance.partials.duty-picker', ['selected' => $onDuty])
                                <button class="btn-primary btn-sm">Save who is on duty</button>
                            </form>
                        </details>
                    @endcan

                    <p class="px-1 text-xs text-muted">"No signal" means the phone stopped sending its location (locked, offline or closed). That alone is never counted as ponteng.</p>
                </div>
            </div>
        </div>
    @endif
</x-layouts.app>
