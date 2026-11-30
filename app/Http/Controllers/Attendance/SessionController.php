<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Services\Attendance\AttendanceService;
use App\Services\Attendance\Flags;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SessionController extends Controller
{
    public function __construct(private readonly AttendanceService $attendance) {}

    public function index(): View
    {
        return view('attendance.sessions.index', [
            'sessions' => AttendanceSession::with('location', 'starter')
                ->withCount(['records', 'incidents'])
                ->latest('started_at')
                ->paginate(15),
        ]);
    }

    public function show(AttendanceSession $session): View
    {
        if ($session->isActive()) {
            $this->attendance->sweep($session);
        }

        $records = $session->records()->with('user')->withCount('incidents')->get()->sortBy('user.name')->values();
        $absent = $session->expectedPeople()->whereNotIn('id', $records->pluck('user_id'))->orderBy('name')->get();

        return view('attendance.sessions.show', [
            'session' => $session->load('location', 'starter', 'ender', 'program'),
            'records' => $records,
            'absent' => $absent,
            'rollCalls' => $session->rollCalls()->with('issuer')->withCount(['responses', 'responses as answered_count' => fn ($q) => $q->where('result', 'inside')])->latest('issued_at')->get(),
        ]);
    }

    public function export(AttendanceSession $session): StreamedResponse
    {
        $records = $session->records()->with('user')->withCount('incidents')->get()->sortBy('user.name');
        $now = now();
        $filename = 'attendance-'.str($session->title)->slug().'-'.$session->started_at->format('Ymd').'.csv';

        return response()->streamDownload(function () use ($records, $now) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Name', 'Email', 'Clock in', 'Clock out', 'Minutes recorded', 'Minutes outside', 'Minutes unverified', 'Suspected ponteng', 'Incidents', 'Final status', 'Flags']);

            foreach ($records as $r) {
                fputcsv($out, [
                    $r->user->name, $r->user->email,
                    $r->clock_in_at->format('Y-m-d H:i'), $r->clock_out_at?->format('Y-m-d H:i') ?? '',
                    $r->workedMinutes(),
                    intdiv($r->isOpen() ? $r->outsideSecondsAt($now) : $r->outside_seconds, 60),
                    intdiv($r->isOpen() ? $r->unverifiedSecondsAt($now) : $r->unverified_seconds, 60),
                    $r->ponteng_flagged_at ? 'Yes' : 'No',
                    $r->incidents_count,
                    $r->stateLabel().($r->auto_clocked_out ? ' (auto)' : ''),
                    implode('; ', array_map([Flags::class, 'label'], $r->flag_reasons ?? [])),
                ]);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function record(AttendanceRecord $record): View
    {
        $record->load('user', 'session.location', 'incidents.reviewer');

        return view('attendance.record', [
            'record' => $record,
            'absences' => $record->absences()->orderBy('started_at')->get(),
            'pings' => $record->pings()->latest('recorded_at')->limit(300)->get(),
            'now' => now(),
        ]);
    }
}
