<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Controller;
use App\Models\AttendanceIncident;
use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class IncidentController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->query('status', AttendanceIncident::STATUS_OPEN);
        $type = $request->query('type');

        $incidents = $this->filtered($status, $type)->with('user', 'session', 'reviewer', 'record')
            ->latest('detected_at')
            ->paginate(20)
            ->withQueryString();

        return view('attendance.incidents', [
            'incidents' => $incidents,
            'status' => $status,
            'type' => $type,
            'counts' => AttendanceIncident::where('status', '!=', AttendanceIncident::STATUS_CLEARED)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }

    /**
     * Confirm or dismiss. A decision can only be changed by someone of the same or higher rank.
     */
    public function review(Request $request, AttendanceIncident $incident): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:confirmed,dismissed,open'],
            'review_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $reviewer = $request->user();

        if ($incident->reviewer_level !== null && $incident->reviewer_level > $reviewer->level()) {
            return back()->with('error', 'This incident was reviewed by '.($incident->reviewer?->name ?? 'a higher-level user').'. You cannot change that decision.');
        }

        $incident->update([
            'status' => $data['decision'],
            'review_note' => $data['review_note'] ?? null,
            'reviewed_by' => $data['decision'] === 'open' ? null : $reviewer->id,
            'reviewer_level' => $data['decision'] === 'open' ? null : $reviewer->level(),
            'reviewed_at' => $data['decision'] === 'open' ? null : now(),
        ]);

        AuditLog::record('incident_'.$data['decision'], 'attendance', "{$reviewer->name} marked {$incident->typeLabel()} for {$incident->user->name} as {$data['decision']}");

        return back()->with('success', 'Incident updated.');
    }

    /**
     * Remove an incident from the lists because it isn't needed.
     */
    public function clear(Request $request, AttendanceIncident $incident): RedirectResponse
    {
        if (! $this->canTouch($request, $incident)) {
            return back()->with('error', 'This incident was reviewed by '.($incident->reviewer?->name ?? 'a higher-level user').'. You cannot clear it.');
        }

        $incident->update(['status' => AttendanceIncident::STATUS_CLEARED]);
        AuditLog::record('incident_cleared', 'attendance', "{$request->user()->name} cleared {$incident->typeLabel()} for {$incident->user->name}");

        return back()->with('success', 'Incident cleared.');
    }

    /**
     * Clear every incident in the current view (tab + type filter) in one go.
     */
    public function clearAll(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:open,confirmed,dismissed,all'],
            'type' => ['nullable', 'in:'.implode(',', array_keys(AttendanceIncident::TYPES))],
        ]);

        $incidents = $this->filtered($data['status'], $data['type'] ?? null)->get()
            ->filter(fn (AttendanceIncident $i) => $this->canTouch($request, $i));

        AttendanceIncident::whereKey($incidents->modelKeys())->update(['status' => AttendanceIncident::STATUS_CLEARED]);
        AuditLog::record('incidents_cleared', 'attendance', "{$request->user()->name} cleared {$incidents->count()} incident(s) ({$data['status']}".(! empty($data['type']) ? ', '.AttendanceIncident::TYPES[$data['type']] : '').')');

        return redirect()->route('attendance.incidents.index', ['status' => $data['status'], 'type' => $data['type'] ?? null])
            ->with('success', $incidents->count().' incident(s) cleared.');
    }

    private function filtered(string $status, ?string $type): Builder
    {
        return AttendanceIncident::query()
            ->where('status', '!=', AttendanceIncident::STATUS_CLEARED)
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($type, fn ($q) => $q->where('type', $type));
    }

    /** Someone of lower rank can't undo what a higher rank decided. */
    private function canTouch(Request $request, AttendanceIncident $incident): bool
    {
        return $incident->reviewer_level === null || $incident->reviewer_level <= $request->user()->level();
    }
}
