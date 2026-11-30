<x-layouts.app title="Locations">
    <x-page-header title="Attendance locations" subtitle="Where people must be to clock in. Search for the place, then mark the hall on the map." />

    <div class="grid gap-5 lg:grid-cols-5">
        <form method="POST" action="{{ route('attendance.locations.store') }}" class="card card-body space-y-4 lg:col-span-3"
              x-data="locationPicker({ radius: {{ old('radius_m', $defaults['radius']) }}, lat: @js(old('latitude')), lng: @js(old('longitude')), shape: @js(old('shape', 'circle')), points: @js(json_decode((string) old('boundary', '[]'), true) ?: []) })"
              @submit="if (!hasPoint) { $event.preventDefault(); error = shape === 'outline' ? 'Tap at least 3 corners of the hall on the map.' : 'Search for the place or tap the map to put the pin first.' }">
            @csrf
            <p class="card-title">Add a location</p>

            {{-- Shape: circle for a square-ish place, outline for a long hall --}}
            <div class="grid grid-cols-2 gap-2 rounded-2xl bg-surface p-1">
                <button type="button" @click="shape = 'circle'" class="flex items-center justify-center gap-2 rounded-xl px-3 py-2 text-sm font-semibold transition active:scale-95" :class="shape === 'circle' ? 'bg-card text-brand-900 shadow-sm' : 'text-muted'">
                    <span class="size-3.5 rounded-full border-2 border-current"></span> Circle
                </button>
                <button type="button" @click="shape = 'outline'" class="flex items-center justify-center gap-2 rounded-xl px-3 py-2 text-sm font-semibold transition active:scale-95" :class="shape === 'outline' ? 'bg-card text-brand-900 shadow-sm' : 'text-muted'">
                    <span class="h-2.5 w-4 rounded-[3px] border-2 border-current"></span> Draw the hall
                </button>
            </div>
            <input type="hidden" name="shape" :value="shape">
            <input type="hidden" name="boundary" :value="boundaryJson">
            @error('boundary') <p class="error">{{ $message }}</p> @enderror

            {{-- Search like a maps app --}}
            <div class="relative">
                <div class="flex gap-2">
                    <div class="relative min-w-0 flex-1">
                        <x-icon name="pin" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted" />
                        <input type="search" x-model="query" @keydown.enter.prevent="search()" class="input pl-9" placeholder="Search a place, e.g. Kolej Vokasional Balik Pulau" autocomplete="off" enterkeyhint="search">
                    </div>
                    <button type="button" class="btn-primary shrink-0" @click="search()" :disabled="searching || query.trim().length < 3">
                        <span x-text="searching ? 'Searching…' : 'Search'"></span>
                    </button>
                </div>
                <div x-cloak x-show="searched" x-transition.origin.top @click.outside="searched = false"
                     class="absolute inset-x-0 top-full z-[500] mt-2 max-h-72 overflow-y-auto rounded-2xl border border-line bg-card py-1 shadow-xl">
                    <template x-for="r in results" :key="r.lat + ',' + r.lng">
                        <button type="button" class="flex w-full items-start gap-3 px-4 py-2.5 text-left text-sm hover:bg-surface" @click="pick(r)">
                            <x-icon name="pin" class="mt-0.5 size-4 text-brand-700" />
                            <span class="min-w-0 text-ink" x-text="r.name"></span>
                        </button>
                    </template>
                    <p x-show="!results.length" class="px-4 py-3 text-sm text-muted">No place found. Try a shorter name, or tap the map.</p>
                </div>
            </div>

            <div class="relative">
                <div x-ref="map" class="h-80 w-full overflow-hidden rounded-2xl border border-line sm:h-96"></div>
                <button type="button" class="btn-secondary btn-sm absolute bottom-3 left-3 z-[400] shadow-md" @click="useCurrent()" :disabled="locating">
                    <x-icon name="radar" class="size-4" /> <span x-text="locating ? 'Locating…' : 'I am here'"></span>
                </button>
            </div>
            <div x-show="shape === 'outline'" x-cloak class="flex flex-wrap items-center gap-2">
                <p class="flex-1 text-xs text-muted">
                    <span x-show="points.length < 3">Zoom in, then tap each corner of the hall (<span x-text="points.length"></span>/3 or more).</span>
                    <span x-show="points.length >= 3" class="font-medium text-emerald-700"><span x-text="points.length"></span> corners — drag a corner to adjust.</span>
                </p>
                <button type="button" class="btn-ghost btn-sm" @click="undoCorner()" :disabled="!points.length">Undo</button>
                <button type="button" class="btn-ghost btn-sm text-red-600" @click="clearCorners()" :disabled="!points.length">Clear</button>
            </div>
            <p class="text-xs text-muted">
                <template x-if="shape === 'circle'">
                    <span>
                        <span x-show="!hasPoint">Tap the map to drop the pin, then drag it onto the hall.</span>
                        <span x-show="hasPoint">Pin set<span x-show="accuracy"> (GPS ±<span x-text="accuracy"></span> m)</span>. Drag it to adjust.</span>
                    </span>
                </template>
                <span class="font-medium text-red-600" x-text="error"></span>
            </p>
            <input type="hidden" name="latitude" :value="lat">
            <input type="hidden" name="longitude" :value="lng">

            <div>
                <label class="label" for="name">Name</label>
                <input id="name" name="name" class="input" required placeholder="e.g. Dewan Utama" value="{{ old('name') }}">
            </div>

            <div>
                <div class="flex items-center justify-between">
                    <label class="label !mb-0" for="radius_m" x-text="shape === 'outline' ? 'Extra space around the hall' : 'How far around the pin counts as inside'"></label>
                    <span class="rounded-full bg-brand-50 px-2.5 py-0.5 text-sm font-semibold text-brand-700"><span x-text="radius"></span> m</span>
                </div>
                <input id="radius_m" name="radius_m" type="range" :min="shape === 'outline' ? 0 : 20" :max="shape === 'outline' ? 60 : 300" step="5" x-model="radius" class="mt-3 w-full accent-[var(--color-primary)]">
                <p class="hint" x-text="shape === 'outline' ? 'A little space for doors and the corridor. 5–15 m is usually enough (GPS slack is added on top).' : 'Hall size plus a little margin. 40–80 m suits most halls. Long hall? Use Draw the hall.'"></p>
            </div>

            <details class="group rounded-xl bg-surface/60 px-3 py-2">
                <summary class="flex cursor-pointer list-none items-center gap-2 text-sm font-medium text-muted">
                    <x-icon name="chevron-right" class="size-4 transition group-open:rotate-90" /> More options
                </summary>
                <div class="mt-3 grid gap-4 pb-2 sm:grid-cols-2">
                    <div>
                        <label class="label" for="max_accuracy_m">Weakest GPS accepted (m)</label>
                        <input id="max_accuracy_m" name="max_accuracy_m" type="number" min="10" max="150" class="input" required value="{{ old('max_accuracy_m', $defaults['accuracy']) }}">
                        <p class="hint">Clock-in is refused when the phone's GPS is worse than this.</p>
                    </div>
                    <div>
                        <label class="label">Coordinates</label>
                        <div class="grid grid-cols-2 gap-2">
                            <input x-model="lat" class="input font-mono text-xs" inputmode="decimal" placeholder="Latitude" aria-label="Latitude">
                            <input x-model="lng" class="input font-mono text-xs" inputmode="decimal" placeholder="Longitude" aria-label="Longitude">
                        </div>
                        <p class="hint">Only if you have them from Google Maps (long-press → copy).</p>
                    </div>
                </div>
            </details>

            <button class="btn-primary w-full sm:w-auto">Save location</button>
        </form>

        <div class="space-y-3 lg:col-span-2">
            @forelse ($locations as $location)
                <div class="card card-body" x-data="{ edit: false }">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="font-medium text-ink">{{ $location->name }}</p>
                            <p class="text-xs text-muted">{{ $location->isOutline() ? 'Hall outline ('.count($location->boundary).' corners) + '.$location->radius_m.' m' : 'Circle, radius '.$location->radius_m.' m' }} · accuracy ≤ {{ $location->max_accuracy_m }} m · used in {{ $location->sessions_count }} session(s)</p>
                            <a target="_blank" rel="noopener" class="text-xs text-brand-700 hover:underline" href="https://www.openstreetmap.org/?mlat={{ $location->latitude }}&mlon={{ $location->longitude }}#map=18/{{ $location->latitude }}/{{ $location->longitude }}">{{ number_format($location->latitude, 6) }}, {{ number_format($location->longitude, 6) }}</a>
                        </div>
                        <button type="button" class="btn-ghost btn-sm" @click="edit = !edit"><x-icon name="edit" class="size-4" /></button>
                    </div>
                    <div x-cloak x-show="edit" class="mt-4 border-t border-line pt-4">
                        <form method="POST" action="{{ route('attendance.locations.update', $location) }}" class="grid grid-cols-2 gap-3">
                            @csrf @method('PUT')
                            <div class="col-span-2"><label class="label">Name</label><input name="name" class="input" value="{{ $location->name }}" required></div>
                            <div><label class="label">Latitude</label><input name="latitude" class="input" value="{{ $location->latitude }}" required></div>
                            <div><label class="label">Longitude</label><input name="longitude" class="input" value="{{ $location->longitude }}" required></div>
                            <div><label class="label">{{ $location->isOutline() ? 'Extra space (m)' : 'Radius (m)' }}</label><input name="radius_m" type="number" class="input" value="{{ $location->radius_m }}" required></div>
                            <div><label class="label">Accuracy (m)</label><input name="max_accuracy_m" type="number" class="input" value="{{ $location->max_accuracy_m }}" required></div>
                            <div class="col-span-2 flex justify-between">
                                <button class="btn-primary btn-sm">Save</button>
                            </div>
                        </form>
                        <form method="POST" action="{{ route('attendance.locations.destroy', $location) }}" class="mt-2" onsubmit="return confirm('Delete this location permanently? Past sessions keep their attendance.')">
                            @csrf @method('DELETE')
                            <button class="btn-ghost btn-sm text-red-600"><x-icon name="trash" class="size-4" /> Remove</button>
                        </form>
                    </div>
                </div>
            @empty
                <div class="card"><x-empty icon="pin" title="No locations yet" text="Add the hall where the program takes place." /></div>
            @endforelse
        </div>
    </div>
</x-layouts.app>
