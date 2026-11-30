<x-layouts.app title="Locations">
    <x-page-header title="Attendance locations" subtitle="Where facilitators must be to clock in. Stand in the hall and tap “Use my current location” for the most accurate point." />

    <div class="grid gap-5 lg:grid-cols-5">
        <form method="POST" action="{{ route('attendance.locations.store') }}" class="card card-body space-y-4 lg:col-span-3"
              x-data="locationPicker({ radius: {{ old('radius_m', $defaults['radius']) }}, lat: @js(old('latitude')), lng: @js(old('longitude')) })">
            @csrf
            <p class="card-title">Add a location</p>
            <div x-ref="map" class="h-72 w-full overflow-hidden rounded-lg border border-line"></div>
            <div class="flex flex-wrap items-center gap-3">
                <button type="button" class="btn-secondary btn-sm" @click="useCurrent()" :disabled="locating">
                    <x-icon name="pin" class="size-4" /> <span x-text="locating ? 'Locating…' : 'Use my current location'"></span>
                </button>
                <span class="text-xs text-muted" x-show="accuracy">GPS accuracy ±<span x-text="accuracy"></span> m</span>
                <span class="text-xs text-red-600" x-text="error"></span>
                <span class="text-xs text-muted">or tap the map</span>
            </div>
            <div>
                <label class="label" for="name">Name</label>
                <input id="name" name="name" class="input" required placeholder="e.g. Dewan Utama" value="{{ old('name') }}">
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div><label class="label" for="latitude">Latitude</label><input id="latitude" name="latitude" x-model="lat" class="input" required inputmode="decimal"></div>
                <div><label class="label" for="longitude">Longitude</label><input id="longitude" name="longitude" x-model="lng" class="input" required inputmode="decimal"></div>
                <div>
                    <label class="label" for="radius_m">Geofence radius (m)</label>
                    <input id="radius_m" name="radius_m" type="number" min="15" max="2000" x-model="radius" class="input" required>
                    <p class="hint">Hall size plus a margin. 40–80 m suits most halls.</p>
                </div>
                <div>
                    <label class="label" for="max_accuracy_m">Required GPS accuracy (m)</label>
                    <input id="max_accuracy_m" name="max_accuracy_m" type="number" min="10" max="150" class="input" required value="{{ old('max_accuracy_m', $defaults['accuracy']) }}">
                    <p class="hint">Clock-in is refused if the phone's GPS is less precise.</p>
                </div>
            </div>
            <button class="btn-primary">Save location</button>
        </form>

        <div class="space-y-3 lg:col-span-2">
            @forelse ($locations as $location)
                <div class="card card-body" x-data="{ edit: false }">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="font-medium text-ink">{{ $location->name }}</p>
                            <p class="text-xs text-muted">Radius {{ $location->radius_m }} m · accuracy ≤ {{ $location->max_accuracy_m }} m · used in {{ $location->sessions_count }} session(s)</p>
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
                            <div><label class="label">Radius (m)</label><input name="radius_m" type="number" class="input" value="{{ $location->radius_m }}" required></div>
                            <div><label class="label">Accuracy (m)</label><input name="max_accuracy_m" type="number" class="input" value="{{ $location->max_accuracy_m }}" required></div>
                            <div class="col-span-2 flex justify-between">
                                <button class="btn-primary btn-sm">Save</button>
                            </div>
                        </form>
                        <form method="POST" action="{{ route('attendance.locations.destroy', $location) }}" class="mt-2" onsubmit="return confirm('Remove this location?')">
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
