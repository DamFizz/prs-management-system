<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Controller;
use App\Models\AttendanceLocation;
use App\Models\AuditLog;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        AuditLog::record('location_created', 'attendance', "Created attendance location {$location->name} (radius {$location->radius_m} m)");

        return back()->with('success', "Location \"{$location->name}\" saved.");
    }

    public function update(Request $request, AttendanceLocation $location): RedirectResponse
    {
        $location->update($this->validated($request));
        AuditLog::record('location_updated', 'attendance', "Updated attendance location {$location->name} (radius {$location->radius_m} m)");

        return back()->with('success', "Location \"{$location->name}\" updated. Running sessions keep the settings they started with.");
    }

    public function destroy(AttendanceLocation $location): RedirectResponse
    {
        if ($location->sessions()->where('status', 'active')->exists()) {
            return back()->with('error', 'This location is being used by the active punch card session.');
        }

        $location->delete();
        AuditLog::record('location_deleted', 'attendance', "Removed attendance location {$location->name}");

        return back()->with('success', 'Location removed.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'radius_m' => ['required', 'integer', 'min:15', 'max:2000'],
            'max_accuracy_m' => ['required', 'integer', 'min:10', 'max:150'],
        ]);
    }
}
