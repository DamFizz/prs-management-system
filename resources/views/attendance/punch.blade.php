<x-layouts.app title="Punch Card">
    <div x-data="punchCard(@js($initial), @js([
            'status' => route('attendance.status'),
            'begin' => route('attendance.begin'),
            'clockIn' => route('attendance.clock-in'),
            'clockOut' => route('attendance.clock-out'),
            'ping' => route('attendance.ping'),
            'requireSelfie' => (bool) \App\Models\Setting::get('attendance.require_selfie'),
        ]))" class="mx-auto max-w-xl">

        <x-page-header title="Punch Card">
            <x-slot:actions>
                <a href="{{ route('attendance.history') }}" class="btn-secondary btn-sm"><x-icon name="history" class="size-4" /> My history</a>
            </x-slot:actions>
        </x-page-header>

        {{-- Messages --}}
        <template x-if="error">
            <div class="arrive mb-4 flex gap-3 rounded-[14px] bg-red-50 px-4 py-3 text-sm text-red-800 ring-1 ring-red-200" role="alert">
                <x-icon name="alert" class="mt-0.5 size-4 shrink-0" /><p x-text="error"></p>
            </div>
        </template>
        <template x-if="message">
            <div class="arrive mb-4 flex gap-3 rounded-[14px] bg-emerald-50 px-4 py-3 text-sm text-emerald-800 ring-1 ring-emerald-200" role="status">
                <x-icon name="check" class="mt-0.5 size-4 shrink-0" /><p x-text="message"></p>
            </div>
        </template>

        {{-- Roll call --}}
        <template x-if="status.roll_call">
            <div class="arrive mb-4 rounded-[18px] bg-card p-4 ring-2 ring-pop" role="alert">
                <p class="text-[17px] font-semibold text-ink">Roll call: show you are here</p>
                <p class="mt-1 text-sm text-muted">Tap before <span class="font-semibold text-ink" x-text="status.roll_call.deadline"></span>. Your phone sends its location once.</p>
                <button type="button" class="btn-primary btn-lg mt-3 w-full" @click="confirmRollCall()" :disabled="busy">
                    <span x-text="busy ? 'Getting your location…' : 'Confirm location'"></span>
                </button>
            </div>
        </template>

        {{-- No session --}}
        <template x-if="!session">
            <div class="card px-5 py-10 text-center">
                <x-icon name="fingerprint" class="mx-auto size-8 text-muted" />
                <p class="mt-3 text-[17px] font-semibold text-ink">Punch card inactive</p>
                <p class="mx-auto mt-1 max-w-xs text-sm text-muted">A teacher or MT turns it on when the program starts. This page updates by itself.</p>
            </div>
        </template>

        <template x-if="session">
            <div class="flex flex-col gap-4">
                <section class="hero mb-0!">
                    <div class="flex items-start gap-3">
                        <span class="relative mt-[7px] flex size-2.5 shrink-0" aria-hidden="true">
                            <span class="absolute inline-flex size-full animate-ping rounded-full bg-emerald-400 opacity-60"></span>
                            <span class="relative inline-flex size-2.5 rounded-full bg-[#4ade9b]"></span>
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="text-[17px] font-semibold leading-snug" x-text="session.title"></p>
                            <p class="hero-sub"><span x-text="session.location"></span> · since <span x-text="session.started_at"></span></p>
                        </div>
                    </div>

                    {{-- Not clocked in: selfie, then the button --}}
                    <template x-if="!record">
                        <div class="mt-5">
                            @if (\App\Models\Setting::get('attendance.require_selfie'))
                                <label class="flex min-h-16 cursor-pointer items-center gap-3 rounded-2xl bg-white/10 px-3 py-2.5 transition active:scale-[0.98]">
                                    <input type="file" accept="image/*" capture="user" class="sr-only" @change="takeSelfie($event)">
                                    <template x-if="selfie"><img :src="selfie" alt="Your selfie" class="arrive-mark size-12 shrink-0 rounded-full object-cover ring-2 ring-white"></template>
                                    <template x-if="!selfie"><span class="grid size-12 shrink-0 place-items-center rounded-full bg-white" style="color:#2b0f6b"><x-icon name="user" class="size-6" /></span></template>
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-[15px] font-semibold" x-text="selfie ? 'Selfie ready' : '1. Take a selfie'"></span>
                                        <span class="hero-sub block" x-text="selfie ? 'Tap to take it again' : 'Opens your front camera'"></span>
                                    </span>
                                    <x-icon name="chevron-right" class="size-4 shrink-0 text-white/70" />
                                </label>
                            @endif
                            <div class="pb-2 pt-8 text-center">
                                <button type="button" @click="clockIn()" :disabled="busy" class="punch" :class="waiting && 'is-waiting'">
                                    <span class="flex flex-col items-center gap-1.5">
                                        <x-icon name="fingerprint" class="size-11" />
                                        <span class="text-[17px] font-semibold" x-text="busy ? (locating ? 'Locating…' : 'Saving…') : (waiting ? '2. Clock In' : 'Clock In')">Clock In</span>
                                    </span>
                                </button>
                                <p class="hero-sub mt-7">Be within <span x-text="session.radius"></span> m of <span x-text="session.location"></span>.</p>
                                <p x-show="fix" class="mt-1 text-[14px] font-medium" x-text="insideNow ? 'You are close enough to clock in.' : `You are about ${distanceToHall} m away.`"></p>
                            </div>
                        </div>
                    </template>

                    {{-- Clocked in --}}
                    <template x-if="record && record.open">
                        <div class="arrive mt-6">
                            <div class="flex items-center gap-3">
                                <span class="arrive-mark grid size-12 shrink-0 place-items-center rounded-full bg-[#4ade9b]" style="color:#0b3b25"><x-icon name="check" class="size-6" /></span>
                                <div class="min-w-0">
                                    <p class="text-[22px] font-semibold leading-tight tracking-tight">You're clocked in</p>
                                    <p class="hero-sub">Since <span x-text="record.clock_in_at"></span> · <span x-text="record.state_label"></span></p>
                                </div>
                            </div>
                            <dl class="mt-5 grid grid-cols-2 gap-2">
                                <div class="rounded-2xl bg-white/10 px-4 py-3">
                                    <dt class="hero-sub">From the hall</dt>
                                    <dd class="text-[22px] font-semibold tabular-nums"><span x-text="distanceToHall ?? record.last_distance ?? '—'"></span> m</dd>
                                </div>
                                <div class="rounded-2xl px-4 py-3" :class="record.outside_minutes >= session.threshold ? 'bg-[#c1121f]' : 'bg-white/10'">
                                    <dt class="hero-sub">Time outside</dt>
                                    <dd class="text-[22px] font-semibold tabular-nums"><span x-text="record.outside_minutes"></span> <span class="text-[14px] font-normal text-white/75">of <span x-text="session.threshold"></span> min</span></dd>
                                </div>
                            </dl>
                            <button type="button" @click="clockOut()" :disabled="busy" class="mt-3 flex min-h-12 w-full items-center justify-center rounded-xl bg-white/15 text-base font-semibold transition duration-150 active:scale-[0.98] disabled:opacity-60">
                                <span x-text="busy ? 'Saving…' : 'Clock Out'"></span>
                            </button>
                        </div>
                    </template>

                    {{-- Clocked out --}}
                    <template x-if="record && !record.open">
                        <div class="arrive mt-6">
                            <p class="text-[22px] font-semibold leading-tight tracking-tight">You have clocked out</p>
                            <p class="hero-sub mt-1">In <span x-text="record.clock_in_at"></span> · Out <span x-text="record.clock_out_at"></span></p>
                        </div>
                    </template>
                </section>

                {{-- GPS and connection, in one quiet line --}}
                <div class="flex flex-wrap items-center gap-x-4 gap-y-1 px-1 text-[13px] text-muted" x-show="!record || record.open">
                    <span class="inline-flex items-center gap-1.5">
                        <x-icon name="pin" class="size-3.5" />
                        <template x-if="fix"><span>GPS ±<span x-text="Math.round(fix.accuracy)"></span> m<span x-show="!accuracyOk" class="font-medium text-amber-700">, weak. Move near a window.</span></span></template>
                        <template x-if="!fix"><span x-text="locating ? 'Getting GPS…' : 'GPS not read yet'"></span></template>
                    </span>
                    <span class="inline-flex items-center gap-1.5" :class="online ? '' : 'font-medium text-amber-700'">
                        <x-icon name="signal-off" class="size-3.5" x-show="!online" />
                        <span x-text="online ? 'Online' : 'Offline. Readings are saved on this phone.'"></span>
                    </span>
                    <span x-show="queued > 0" class="font-medium text-amber-700"><span x-text="queued"></span> waiting to send</span>
                    <span x-show="lastSync">Sent <span x-text="lastSync"></span></span>
                </div>

                {{-- Permission problems --}}
                <template x-if="permission === 'denied'">
                    <div class="rounded-[14px] bg-red-50 p-4 text-sm text-red-800 ring-1 ring-red-200">
                        <p class="font-semibold">Location permission is blocked</p>
                        <template x-if="isIOS">
                            <ol class="mt-2 list-decimal space-y-1 pl-5">
                                <li>Open <b>Settings → Privacy &amp; Security → Location Services</b> and make sure it is <b>ON</b>.</li>
                                <li>In the same list tap <b>Safari Websites</b> → choose <b>While Using the App</b> and turn on <b>Precise Location</b>.</li>
                                <li>Back in Safari, tap <b>aA</b> in the address bar → <b>Website Settings</b> → <b>Location</b> → <b>Allow</b>.</li>
                                <li>Reload this page and tap Clock In again.</li>
                            </ol>
                        </template>
                        <template x-if="!isIOS">
                            <ol class="mt-2 list-decimal space-y-1 pl-5">
                                <li>Turn on <b>Location</b> in your phone's quick settings.</li>
                                <li>Tap the lock / settings icon next to the web address → <b>Permissions</b> → <b>Location</b> → <b>Allow</b>.</li>
                                <li>Reload this page and tap Clock In again.</li>
                            </ol>
                        </template>
                    </div>
                </template>
                <template x-if="!geoSupported">
                    <div class="rounded-[14px] bg-red-50 p-4 text-sm text-red-800 ring-1 ring-red-200">This browser cannot use GPS. Please use Chrome (Android) or Safari (iPhone).</div>
                </template>

                {{-- Tracking tips --}}
                <template x-if="record && record.open">
                    <div class="card card-body space-y-3">
                        <div class="flex items-center justify-between gap-3">
                            <div>
                                <p class="text-sm font-medium text-ink">Keep screen on</p>
                                <p class="text-xs text-muted">Stops the phone sleeping so your attendance keeps updating.</p>
                            </div>
                            <input type="checkbox" role="switch" class="switch" aria-label="Keep screen on" :checked="keepAwake" @change="toggleKeepAwake()">
                        </div>
                        @include('attendance.partials.push-toggle')
                    </div>
                </template>

                <details class="card group px-4 text-sm text-muted sm:px-5">
                    <summary class="flex min-h-14 cursor-pointer list-none items-center gap-3 text-[15px] font-medium text-ink"><span class="flex-1">When PRS can see your location</span><x-icon name="chevron-right" class="size-4 shrink-0 text-muted transition-transform duration-150 group-open:rotate-90" /></summary>
                    <ul class="list-disc space-y-1.5 pb-4 pl-5">
                        <li>Your location is collected <b>only while you are clocked in to an active session</b>, and stops when you clock out or the session ends.</li>
                        <li>GPS works without Wi-Fi. Mobile data or any internet is only needed to send your location; if you're offline, readings are saved on your phone and sent later.</li>
                        <li>Browsers only share GPS while this page is open. If your phone is locked, PRS sees "signal lost". This is <b>not</b> counted as ponteng, but teachers can see how long it lasted and may send a roll call.</li>
                        <li>Leaving the location briefly is fine. Only when your total time outside reaches <span x-text="session?.threshold ?? 20"></span> minutes in this session is it flagged as suspected ponteng for teachers/MT to review.</li>
                        <li>Readings are visible to teachers, MT and admin only, and raw location logs and your clock-in selfie are deleted automatically after a set period.</li>
                    </ul>
                </details>
            </div>
        </template>
    </div>
</x-layouts.app>
