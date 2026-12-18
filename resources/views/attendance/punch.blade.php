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
            <div class="mb-4 flex gap-3 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
                <x-icon name="alert" class="mt-0.5 size-4 shrink-0" /><p x-text="error"></p>
            </div>
        </template>
        <template x-if="message">
            <div class="mb-4 flex gap-3 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">
                <x-icon name="check" class="mt-0.5 size-4 shrink-0" /><p x-text="message"></p>
            </div>
        </template>

        {{-- Roll call --}}
        <template x-if="status.roll_call">
            <div class="mb-4 rounded-xl border-2 border-accent-600 bg-accent-50 p-4">
                <p class="font-semibold text-accent-700">Roll call — confirm your location</p>
                <p class="mt-1 text-sm text-accent-700/80">Tap the button before <span class="font-semibold" x-text="status.roll_call.deadline"></span>.</p>
                <button type="button" class="btn-accent mt-3 w-full" @click="confirmRollCall()" :disabled="busy">
                    <span x-text="busy ? 'Getting your location…' : 'Confirm location'"></span>
                </button>
            </div>
        </template>

        {{-- No session --}}
        <template x-if="!session">
            <div class="card card-body text-center">
                <div class="mx-auto mb-3 grid size-14 place-items-center rounded-full bg-surface text-muted"><x-icon name="fingerprint" class="size-7" /></div>
                <p class="font-semibold text-ink">Punch card inactive</p>
                <p class="muted mt-1">A teacher or MT will activate attendance when the program starts. This page updates automatically.</p>
            </div>
        </template>

        <template x-if="session">
            <div class="space-y-4">
                {{-- Session --}}
                <div class="card card-body">
                    <div class="flex items-start gap-3">
                        <span class="relative mt-1.5 flex size-2.5 shrink-0">
                            <span class="absolute inline-flex size-full animate-ping rounded-full bg-emerald-400 opacity-60"></span>
                            <span class="relative inline-flex size-2.5 rounded-full bg-emerald-500"></span>
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="font-semibold text-ink" x-text="session.title"></p>
                            <p class="text-sm text-muted"><span x-text="session.location"></span> · active since <span x-text="session.started_at"></span></p>
                        </div>
                    </div>
                </div>

                {{-- Main action --}}
                <div class="card overflow-hidden">
                    <div class="p-5 text-center">
                        <template x-if="!record">
                            <div>
                                <p class="text-sm text-muted">You are not clocked in yet.</p>
                                @if (\App\Models\Setting::get('attendance.require_selfie'))
                                    {{-- Step 1: a selfie (front camera). Step 2: clock in. --}}
                                    <label class="mx-auto mt-4 flex w-fit cursor-pointer items-center gap-3 rounded-[14px] bg-fill px-3 py-2 text-left transition active:scale-[0.98]">
                                        <input type="file" accept="image/*" capture="user" class="sr-only" @change="takeSelfie($event)">
                                        <template x-if="selfie"><img :src="selfie" alt="Your selfie" class="size-12 rounded-full object-cover ring-2 ring-primary"></template>
                                        <template x-if="!selfie"><span class="grid size-12 place-items-center rounded-full bg-card text-brand-700"><x-icon name="user" class="size-6" /></span></template>
                                        <span>
                                            <span class="block text-sm font-semibold text-ink" x-text="selfie ? 'Selfie ready' : '1. Take a selfie'"></span>
                                            <span class="block text-xs text-muted" x-text="selfie ? 'Tap to take it again' : 'Needed before you clock in'"></span>
                                        </span>
                                    </label>
                                @endif
                                <button type="button" @click="clockIn()" :disabled="busy"
                                        class="mx-auto mt-4 grid size-36 place-items-center rounded-full bg-primary text-on-primary shadow-lg shadow-black/20 transition hover:bg-primary-hover disabled:opacity-60">
                                    <span class="flex flex-col items-center gap-1">
                                        <x-icon name="fingerprint" class="size-10" />
                                        <span class="text-base font-semibold" x-text="busy ? (locating ? 'Locating…' : 'Saving…') : 'Clock In'"></span>
                                    </span>
                                </button>
                                <p class="mt-4 text-xs text-muted">You must be within <span x-text="session.radius"></span> m of <span x-text="session.location"></span>.</p>
                                <p x-show="fix" class="mt-1 text-xs" :class="insideNow ? 'text-emerald-700' : 'text-muted'">Your phone says you are about <span class="font-medium" x-text="distanceToHall"></span> m away (GPS ±<span x-text="fix ? Math.round(fix.accuracy) : ''"></span> m).</p>
                            </div>
                        </template>

                        <template x-if="record && record.open">
                            <div>
                                <p class="text-sm text-muted">Clocked in at <span class="font-medium text-ink" x-text="record.clock_in_at"></span></p>
                                <p class="mt-2">
                                    <span :class="'badge-' + record.tone" class="!text-sm" x-text="record.state_label"></span>
                                </p>
                                <div class="mt-4 grid grid-cols-2 gap-3 text-left">
                                    <div class="rounded-lg bg-surface p-3">
                                        <p class="stat-label">Distance from location</p>
                                        <p class="text-lg font-semibold text-ink"><span x-text="distanceToHall ?? record.last_distance ?? '—'"></span> m</p>
                                    </div>
                                    <div class="rounded-lg bg-surface p-3">
                                        <p class="stat-label">Time outside</p>
                                        <p class="text-lg font-semibold" :class="record.outside_minutes >= session.threshold ? 'text-red-600' : 'text-ink'"><span x-text="record.outside_minutes"></span> / <span x-text="session.threshold"></span> min</p>
                                    </div>
                                </div>
                                <button type="button" @click="clockOut()" :disabled="busy" class="btn-secondary mt-5 w-full py-2.5">
                                    <span x-text="busy ? 'Saving…' : 'Clock Out'"></span>
                                </button>
                            </div>
                        </template>

                        <template x-if="record && !record.open">
                            <div class="py-4">
                                <div class="mx-auto mb-2 grid size-10 place-items-center text-emerald-600"><x-icon name="check" class="size-7" /></div>
                                <p class="font-semibold text-ink">You have clocked out</p>
                                <p class="muted">In <span x-text="record.clock_in_at"></span> · Out <span x-text="record.clock_out_at"></span></p>
                            </div>
                        </template>
                    </div>

                    {{-- Live GPS readout --}}
                    <div class="border-t border-line bg-surface/60 px-5 py-3 text-xs text-muted">
                        <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
                            <span class="inline-flex items-center gap-1">
                                <x-icon name="pin" class="size-3.5" />
                                <template x-if="fix"><span>GPS ±<span x-text="Math.round(fix.accuracy)"></span> m <span x-show="!accuracyOk" class="text-amber-600">(weak)</span></span></template>
                                <template x-if="!fix"><span x-text="locating ? 'Getting GPS…' : 'GPS not read yet'"></span></template>
                            </span>
                            <span class="inline-flex items-center gap-1" :class="online ? '' : 'text-amber-600'">
                                <x-icon :name="'signal-off'" class="size-3.5" x-show="!online" />
                                <span x-text="online ? 'Online' : 'Offline — readings saved on this phone'"></span>
                            </span>
                            <span x-show="queued > 0" class="text-amber-600"><span x-text="queued"></span> waiting to sync</span>
                            <span x-show="lastSync">Synced <span x-text="lastSync"></span></span>
                        </div>
                    </div>
                </div>

                {{-- Permission problems --}}
                <template x-if="permission === 'denied'">
                    <div class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800">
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
                    <div class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800">This browser cannot use GPS. Please use Chrome (Android) or Safari (iPhone).</div>
                </template>

                {{-- Tracking tips --}}
                <template x-if="record && record.open">
                    <div class="card card-body space-y-3">
                        <div class="flex items-center justify-between gap-3">
                            <div>
                                <p class="text-sm font-medium text-ink">Keep screen on</p>
                                <p class="text-xs text-muted">Stops the phone sleeping so your attendance keeps updating.</p>
                            </div>
                            <button type="button" @click="toggleKeepAwake()" role="switch" :aria-checked="keepAwake"
                                    class="relative h-6 w-11 shrink-0 rounded-full transition" :class="keepAwake ? 'bg-brand-700' : 'bg-gray-300'">
                                <span class="absolute top-0.5 size-5 rounded-full bg-white shadow transition" :class="keepAwake ? 'left-[22px]' : 'left-0.5'"></span>
                            </button>
                        </div>
                        @include('attendance.partials.push-toggle')
                    </div>
                </template>

                <details class="card card-body text-sm text-muted">
                    <summary class="cursor-pointer font-medium text-ink">How attendance monitoring works (privacy)</summary>
                    <ul class="mt-3 list-disc space-y-1.5 pl-5">
                        <li>Your location is collected <b>only while you are clocked in to an active session</b>, and stops when you clock out or the session ends.</li>
                        <li>GPS works without Wi-Fi. Mobile data or any internet is only needed to send your location; if you're offline, readings are saved on your phone and sent later.</li>
                        <li>Browsers only share GPS while this page is open. If your phone is locked, PRS sees "signal lost" — this is <b>not</b> counted as ponteng, but teachers can see how long it lasted and may send a roll call.</li>
                        <li>Leaving the location briefly is fine. Only when your total time outside reaches <span x-text="session?.threshold ?? 20"></span> minutes in this session is it flagged as suspected ponteng for teachers/MT to review.</li>
                        <li>Readings are visible to teachers, MT and admin only, and raw location logs are deleted automatically after a set period.</li>
                    </ul>
                </details>
            </div>
        </template>
    </div>
</x-layouts.app>
