<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Controller;
use App\Models\AttendanceLocation;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Services\DataEraser;
use App\Support\Geo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LocationController extends Controller
{
    public function index(): View
    {
        return view('attendance.locations', [
            'locations' => AttendanceLocation::withCount('sessions')->orderBy('name')->get(),
            'defaults' => ['radius' => Setting::int('attendance.radius_m'), 'accuracy' => Setting::int('attendance.max_accuracy_m')],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $location = AttendanceLocation::create($this->validated($request) + ['created_by' => $request->user()->id]);
        AuditLog::record('location_created', 'attendance', "Created attendance location {$location->name} (".($location->isOutline() ? "hall outline +{$location->radius_m} m" : "radius {$location->radius_m} m").')');

        return back()->with('success', "Location \"{$location->name}\" saved.");
    }

    public function update(Request $request, AttendanceLocation $location): RedirectResponse
    {
        $location->update($this->validated($request, $location));
        AuditLog::record('location_updated', 'attendance', "Updated attendance location {$location->name} (radius {$location->radius_m} m)");

        return back()->with('success', "Location \"{$location->name}\" updated. Running sessions keep the settings they started with.");
    }

    public function destroy(AttendanceLocation $location): RedirectResponse
    {
        if ($location->sessions()->where('status', 'active')->exists()) {
            return back()->with('error', 'This location is being used by the active punch card session.');
        }

        app(DataEraser::class)->deleteLocation($location);
        AuditLog::record('location_deleted', 'attendance', "Permanently deleted attendance location {$location->name}");

        return back()->with('success', 'Location deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?AttendanceLocation $existing = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'radius_m' => ['required', 'integer', 'min:0', 'max:2000'],
            'max_accuracy_m' => ['required', 'integer', 'min:10', 'max:150'],
            'shape' => ['nullable', 'in:circle,outline'],
            'boundary' => ['nullable', 'string', 'max:5000'],
        ]);

        $shape = $data['shape'] ?? null;
        unset($data['shape']);

        if ($shape === 'outline') {
            $points = json_decode((string) ($data['boundary'] ?? ''), true);
            $valid = is_array($points) && count($points) >= 3 && count($points) <= 20
                && collect($points)->every(fn ($p) => is_array($p) && count($p) === 2 && is_numeric($p[0]) && is_numeric($p[1]) && abs((float) $p[0]) <= 90 && abs((float) $p[1]) <= 180);

            if (! $valid) {
                throw ValidationException::withMessages(['boundary' => 'Tap at least 3 corners of the hall on the map.']);
            }

            $data['boundary'] = array_map(fn ($p) => [round((float) $p[0], 7), round((float) $p[1], 7)], $points);
            [$data['latitude'], $data['longitude']] = Geo::centre($data['boundary']);

            if ($data['radius_m'] > 200) {
                throw ValidationException::withMessages(['radius_m' => 'Keep the extra space around the hall under 200 m.']);
            }
        } elseif ($shape === 'circle') {
            $data['boundary'] = null;
        } else {
            unset($data['boundary']); // quick edit: keep whatever shape it has
        }

        $outline = array_key_exists('boundary', $data) ? ! empty($data['boundary']) : (bool) $existing?->isOutline();

        if (! $outline && $data['radius_m'] < 15) {
            throw ValidationException::withMessages(['radius_m' => 'A circle needs a radius of at least 15 m.']);
        }

        return $data;
    }
}
