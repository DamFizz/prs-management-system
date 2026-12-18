<x-layouts.app title="Attendance Live Monitor">
    @if (! $session)
        <x-page-header title="Attendance" subtitle="The punch card is inactive. Activate it when the program starts." />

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
                    <p class="card-title">Activate punch card</p>
                    <div>
                        <label class="label" for="title">Session name</label>
                        <input id="title" name="title" class="input" required value="{{ old('title', 'Orientasi — '.now()->format('j M Y')) }}">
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
                        <label class="label" for="absence_threshold_min">Ponteng threshold (minutes, cumulative)</label>
                        <input id="absence_threshold_min" name="absence_threshold_min" type="number" min="5" max="240" class="input" value="{{ old('absence_threshold_min', $defaultThreshold) }}">
                    </div>
                    <div class="border-t border-line pt-4">
                        @include('attendance.partials.duty-picker', ['selected' => []])
                    </div>
                    <div class="flex items-center gap-3 border-t border-line pt-4">
                        <button class="btn-primary"><x-icon name="fingerprint" class="size-4" /> Activate now</button>
                        <p class="text-xs text-muted">Facilitators will be notified and can clock in immediately.</p>
                    </div>
                </form>
            @endif
        @else
            <div class="card"><x-empty icon="fingerprint" title="Punch card inactive" /></div>
        @endcan
    @else
        <div x-data="liveMonitor(@js(route('attendance.monitor.data')))">
            <x-page-header :title="$session->title" :subtitle="(($session->location?->name) ?? 'Deleted location').' · started '.$session->started_at->format('g:i A').' by '.($session->starter?->name ?? '—')">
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

            @can('attendance.toggle')
                <details class="card mb-4" @if ($errors->any()) open @endif>
                    <summary class="flex cursor-pointer items-center justify-between gap-3 px-4 py-3 text-sm">
                        <span class="font-medium text-ink">On duty: {{ $onDuty ? count($onDuty).' people' : 'everyone' }}</span>
                        <span class="text-xs font-medium text-brand-700">Change</span>
                    </summary>
                    <form method="POST" action="{{ route('attendance.sessions.duty', $session) }}" class="space-y-3 border-t border-line p-4">
                        @csrf @method('PUT')
                        @include('attendance.partials.duty-picker', ['selected' => $onDuty])
                        <button class="btn-primary btn-sm">Save who is on duty</button>
                    </form>
                </details>
            @endcan

            {{-- Live indicator --}}
            <div class="mb-4 flex items-center gap-2 text-xs text-muted">
                <span class="relative flex size-2.5">
                    <span class="absolute inline-flex size-full rounded-full opacity-70" :class="error ? 'bg-red-400' : 'animate-ping bg-emerald-400'"></span>
                    <span class="relative inline-flex size-2.5 rounded-full" :class="error ? 'bg-red-500' : 'bg-emerald-500'"></span>
                </span>
                <span class="font-semibold" :class="error ? 'text-red-600' : 'text-emerald-700'" x-text="error ? 'Reconnecting…' : 'Live'"></span>
                <span>· updated <span x-text="data?.updated_at ?? '—'"></span></span>
            </div>

            <template x-if="error"><p class="mb-3 text-sm text-red-600" x-text="error"></p></template>

            @can('attendance.map')
                <div class="card mb-4 overflow-hidden" x-data="liveMap">
                    <div class="flex items-center justify-between gap-3 px-4 py-3">
                        <p class="text-sm"><span class="font-semibold text-ink">Live map</span> <span class="text-muted">· <span x-text="shown"></span> clocked in</span></p>
                        <button type="button" class="btn-secondary btn-sm" @click="recenter()"><x-icon name="pin" class="size-4" /> Show all</button>
                    </div>
                    <div x-ref="map" class="h-80 w-full sm:h-[26rem]"></div>
                    <p class="px-4 py-2 text-xs text-muted">Only people clocked in right now. Nobody is tracked before clock-in or after clock-out. <span class="whitespace-nowrap"><span class="inline-block size-2 rounded-full bg-[#16a34a]"></span> inside</span> · <span class="whitespace-nowrap"><span class="inline-block size-2 rounded-full bg-[#f59e0b]"></span> outside</span> · <span class="whitespace-nowrap"><span class="inline-block size-2 rounded-full bg-[#e5484d]"></span> ponteng?</span> · <span class="whitespace-nowrap"><span class="inline-block size-2 rounded-full bg-[#8b8799]"></span> no signal</span></p>
                </div>
            @endcan

            <div class="mb-4 flex flex-wrap gap-2">
                @foreach (['all' => 'All', 'present' => 'Present', 'away' => 'Outside', 'ponteng' => 'Suspected ponteng', 'signal' => 'Signal lost', 'out' => 'Clocked out'] as $key => $label)
                    <button type="button" @click="filter = '{{ $key }}'" class="tab" :class="filter === '{{ $key }}' && 'tab-active'">
                        {{ $label }}
                        @if ($key !== 'all')
                            <span class="ml-1 text-xs" x-text="data?.counts?.{{ $key }} ?? 0"></span>
                        @endif
                    </button>
                @endforeach
            </div>

            <template x-if="data?.roll_call">
                <div class="mb-4 rounded-lg border border-line bg-card px-4 py-2.5 text-sm">
                    Roll call at <b x-text="data.roll_call.issued_at"></b>:
                    <b x-text="data.roll_call.answered"></b> / <span x-text="data.roll_call.total"></span> answered
                    <span x-show="data.roll_call.open" class="text-muted">(open until <span x-text="data.roll_call.deadline"></span>)</span>
                </div>
            </template>

            <div class="card">
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr><th>Facilitator</th><th>Status</th><th class="hidden sm:table-cell">Clock in</th><th>Distance</th><th class="hidden md:table-cell">Last update</th><th>Outside</th><th class="hidden md:table-cell">Unverified</th><th></th></tr>
                        </thead>
                        <tbody>
                            <template x-for="r in rows" :key="r.id">
                                <tr>
                                    <td>
                                        <p class="font-medium text-ink" x-text="r.name"></p>
                                        <p class="text-xs text-red-600" x-show="r.permission_lost">Location turned off</p>
                                        <p class="text-xs text-amber-600" x-show="r.flags.length" x-text="r.flags.length + ' flag(s)'"></p>
                                    </td>
                                    <td>
                                        <span :class="'badge-' + r.tone" x-text="r.state_label"></span>
                                        <span class="badge-red ml-1" x-show="r.flagged_ponteng && r.state !== 'suspected_ponteng'">Flagged</span>
                                    </td>
                                    <td class="hidden whitespace-nowrap sm:table-cell" x-text="r.clock_in"></td>
                                    <td class="whitespace-nowrap"><span x-text="r.distance ?? '—'"></span><span x-show="r.distance !== null"> m</span></td>
                                    <td class="hidden whitespace-nowrap text-muted md:table-cell" x-text="r.last_seen"></td>
                                    <td class="whitespace-nowrap" :class="r.outside_min >= data.session.threshold ? 'font-semibold text-red-600' : ''"><span x-text="r.outside_min"></span> min</td>
                                    <td class="hidden whitespace-nowrap text-muted md:table-cell"><span x-text="r.unverified_min"></span> min</td>
                                    <td class="text-right"><a :href="r.url" class="btn-ghost btn-sm">Details</a></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
                <template x-if="data && rows.length === 0">
                    <x-empty icon="users" title="Nobody here yet" text="Facilitators appear as soon as they clock in." />
                </template>
                <template x-if="!data"><p class="p-6 text-center text-sm text-muted">Loading…</p></template>
            </div>

            <div class="card card-body mt-4">
                <p class="card-title">Not clocked in (<span x-text="data?.not_in?.length ?? 0"></span>)</p>
                <p class="mt-2 text-sm text-muted" x-text="(data?.not_in ?? []).join(', ') || 'Everyone has clocked in.'"></p>
            </div>
            <p class="mt-3 flex items-start gap-1.5 px-1 text-xs text-muted">
                <x-icon name="info" class="mt-px size-3.5" />
                <span>"Signal lost" = the phone stopped sending its location (locked, offline or closed). It is never counted as ponteng by itself.</span>
            </p>
        </div>
    @endif
</x-layouts.app>
