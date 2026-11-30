<?php

namespace App\Http\Controllers;

use App\Models\AttendanceIncident;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\User;
use App\Services\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(Request $request, PaymentService $payments): View
    {
        $user = $request->user();

        return view('reports.index', [
            'attendance' => $user->can('reports.attendance') ? $this->attendanceRows() : null,
            'sessionCount' => AttendanceSession::count(),
            'incidentsByType' => $user->can('reports.attendance')
                ? AttendanceIncident::where('status', '!=', AttendanceIncident::STATUS_CLEARED)->selectRaw('type, count(*) as total')->groupBy('type')->pluck('total', 'type')
                : collect(),
            'finance' => $user->can('reports.finance') ? $payments->categorySummary() : null,
        ]);
    }

    public function attendanceCsv(): StreamedResponse
    {
        $rows = $this->attendanceRows();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Name', 'Email', 'Sessions attended', 'Sessions missed', 'Total minutes outside', 'Suspected ponteng', 'Confirmed incidents']);

            foreach ($rows as $row) {
                fputcsv($out, [$row['user']->name, $row['user']->email, $row['attended'], $row['missed'], $row['outside_min'], $row['ponteng'], $row['confirmed']]);
            }

            fclose($out);
        }, 'prs-attendance-summary-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv']);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function attendanceRows(): Collection
    {
        $sessions = AttendanceSession::count();
        $records = AttendanceRecord::query()->get(['user_id', 'outside_seconds', 'ponteng_flagged_at'])->groupBy('user_id');
        $confirmed = AttendanceIncident::where('status', AttendanceIncident::STATUS_CONFIRMED)->selectRaw('user_id, count(*) as total')->groupBy('user_id')->pluck('total', 'user_id');

        return User::facilitators()->orderBy('name')->get()->map(function (User $user) use ($records, $sessions, $confirmed) {
            $mine = $records->get($user->id, collect());

            return [
                'user' => $user,
                'attended' => $mine->count(),
                'missed' => max(0, $sessions - $mine->count()),
                'outside_min' => intdiv((int) $mine->sum('outside_seconds'), 60),
                'ponteng' => $mine->whereNotNull('ponteng_flagged_at')->count(),
                'confirmed' => (int) ($confirmed[$user->id] ?? 0),
            ];
        });
    }
}
