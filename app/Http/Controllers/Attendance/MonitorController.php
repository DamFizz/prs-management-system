<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Controller;
use App\Models\AttendanceLocation;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Program;
use App\Models\RollCall;
use App\Models\Setting;
use App\Models\User;
use App\Services\Attendance\AttendanceService;
use App\Services\Attendance\Flags;
use App\Support\Duration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MonitorController extends Controller
{
    public function __construct(private readonly AttendanceService $attendance) {}

    public function index(): View
    {
        return view('attendance.monitor', [
            'session' => AttendanceSession::current()?->load('location', 'starter'),
            'locations' => AttendanceLocation::orderBy('name')->get(),
            'programs' => Program::whereDate('end_date', '>=', today()->subDays(7))->orderBy('start_date')->get(),
            'defaultThreshold' => Setting::int('attendance.absence_threshold_min'),
            'people' => User::permission('attendance.punch')->where('status', User::STATUS_ACTIVE)->orderBy('name')->get(['id', 'name']),
            'onDuty' => AttendanceSession::current()?->duty()->pluck('users.id')->all() ?? [],
        ]);
    }

    public function duty(Request $request, AttendanceSession $session): RedirectResponse
    {
        $data = $request->validate([
            'duty_mode' => ['required', 'in:all,some'],
            'duty' => ['nullable', 'array'],
            'duty.*' => ['integer', 'exists:users,id'],
        ]);

        $ids = $data['duty_mode'] === 'some' ? array_map('intval', $data['duty'] ?? []) : [];

        if ($data['duty_mode'] === 'some' && $ids === []) {
            return back()->with('error', 'Tick at least one person, or choose "Everyone".');
        }

        $this->attendance->updateDuty($session, $ids, $request->user());

        return back()->with('success', $ids ? count($ids).' people are on duty.' : 'Everyone can clock in.');
    }

    /**
     * Polled by the live board every 15 seconds. Running the sweep here means suspected ponteng is
     * detected even while the facilitator's phone is asleep.
     */
    public function data(Request $request): JsonResponse
    {
        $canMap = $request->user()->can('attendance.map');
        $session = AttendanceSession::current();

        if (! $session) {
            return response()->json(['session' => null]);
        }

        $now = now();
        $this->attendance->sweep($session, $now);

        $records = $session->records()->with('user:id,name,email')->get();
        $clockedInIds = $records->pluck('user_id');
        $notIn = $session->expectedPeople()->whereNotIn('id', $clockedInIds)->orderBy('name')->get(['id', 'name']);
        $rollCall = $session->rollCalls()->withCount(['responses', 'responses as answered_count' => fn ($q) => $q->whereNotNull('responded_at')])->latest('issued_at')->first();

        $order = array_flip([AttendanceRecord::SUSPECTED_PONTENG, AttendanceRecord::TEMPORARY_ABSENCE, AttendanceRecord::OUTSIDE, AttendanceRecord::SIGNAL_LOST, AttendanceRecord::RETURNED, AttendanceRecord::PRESENT, AttendanceRecord::CLOCKED_OUT]);

        return response()->json([
            'session' => ['id' => $session->id, 'title' => $session->title, 'threshold' => $session->absence_threshold_min],
            'map' => $canMap ? ['lat' => (float) $session->latitude, 'lng' => (float) $session->longitude, 'radius' => (int) $session->radius_m, 'boundary' => $session->boundary] : null,
            'counts' => [
                'present' => $records->whereIn('state', [AttendanceRecord::PRESENT, AttendanceRecord::RETURNED])->count(),
                'away' => $records->whereIn('state', [AttendanceRecord::OUTSIDE, AttendanceRecord::TEMPORARY_ABSENCE])->count(),
                'ponteng' => $records->where('state', AttendanceRecord::SUSPECTED_PONTENG)->count(),
                'signal' => $records->where('state', AttendanceRecord::SIGNAL_LOST)->count(),
                'out' => $records->where('state', AttendanceRecord::CLOCKED_OUT)->count(),
                'not_in' => $notIn->count(),
            ],
            'records' => $records->sortBy(fn (AttendanceRecord $r) => [$order[$r->state] ?? 99, $r->user->name])->values()->map(fn (AttendanceRecord $r) => [
                'id' => $r->id,
                'name' => $r->user->name,
                'short' => $r->user->shortName(),
                'initials' => $r->user->initials(),
                'state' => $r->state,
                'state_label' => $r->stateLabel(),
                'tone' => $r->stateTone(),
                'flagged_ponteng' => $r->ponteng_flagged_at !== null,
                'clock_in' => $r->clock_in_at->format('g:i A'),
                'clock_out' => $r->clock_out_at?->format('g:i A'),
                'distance' => $r->last_distance_m,
                'accuracy' => $r->last_accuracy_m,
                'last_seen' => $r->last_ping_at ? $r->last_ping_at->diffForHumans(short: true) : '—',
                'outside_min' => $outside = intdiv($r->isOpen() ? $r->outsideSecondsAt($now) : $r->outside_seconds, 60),
                'outside_text' => Duration::minutes($outside),
                'unverified_min' => intdiv($r->isOpen() ? $r->unverifiedSecondsAt($now) : $r->unverified_seconds, 60),
                'permission_lost' => $r->location_permission_lost,
                'flags' => array_map([Flags::class, 'label'], $r->flag_reasons ?? []),
                'url' => route('attendance.records.show', $r),
                'selfie' => $r->selfie_file_id ? route('attendance.records.selfie', $r) : null,
                // Only while clocked in: once they clock out (or the session ends) there's no dot.
                'lat' => $canMap && $r->isOpen() && $r->last_lat !== null ? (float) $r->last_lat : null,
                'lng' => $canMap && $r->isOpen() && $r->last_lng !== null ? (float) $r->last_lng : null,
            ]),
            'not_in' => $notIn->pluck('name'),
            'roll_call' => $rollCall ? [
                'issued_at' => $rollCall->issued_at->format('g:i A'),
                'deadline' => $rollCall->deadline_at->format('g:i A'),
                'open' => $rollCall->isOpen(),
                'answered' => $rollCall->answered_count,
                'total' => $rollCall->responses_count,
            ] : null,
            'updated_at' => $now->format('g:i:s A'),
        ]);
    }

    public function start(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'location_id' => ['required', 'exists:attendance_locations,id'],
            'program_id' => ['nullable', 'exists:programs,id'],
            'absence_threshold_min' => ['nullable', 'integer', 'min:5', 'max:240'],
            'duty_mode' => ['nullable', 'in:all,some'],
            'duty' => ['nullable', 'array'],
            'duty.*' => ['integer', 'exists:users,id'],
        ]);

        $dutyIds = ($data['duty_mode'] ?? 'all') === 'some' ? array_map('intval', $data['duty'] ?? []) : null;

        if ($dutyIds === []) {
            return back()->withInput()->with('error', 'Tick at least one person on duty, or choose "Everyone".');
        }

        $this->attendance->startSession(
            $request->user(),
            AttendanceLocation::findOrFail($data['location_id']),
            $data['title'],
            $data['program_id'] ?? null,
            $data['absence_threshold_min'] ?? null,
            $dutyIds,
        );

        return redirect()->route('attendance.monitor')->with('success', $dutyIds
            ? 'Punch card activated for '.count($dutyIds).' people on duty. They can clock in now.'
            : 'Punch card activated. Facilitators can clock in now.');
    }

    public function end(Request $request, AttendanceSession $session): RedirectResponse
    {
        $this->attendance->endSession($session, $request->user());

        return redirect()->route('attendance.sessions.show', $session)->with('success', 'Punch card ended. Everyone still clocked in was clocked out automatically.');
    }

    public function rollCall(Request $request, AttendanceSession $session): RedirectResponse
    {
        $recent = RollCall::where('session_id', $session->id)->where('deadline_at', '>', now())->exists();

        if ($recent) {
            return back()->with('error', 'A roll call is already running.');
        }

        $rollCall = $this->attendance->issueRollCall($session, $request->user());

        return back()->with('success', 'Roll call sent. Facilitators must confirm their location before '.$rollCall->deadline_at->format('g:i A').'.');
    }
}
