<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\AttendanceIncident;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AuditLog;
use App\Models\PaymentCategory;
use App\Models\PaymentSubmission;
use App\Models\Program;
use App\Models\User;
use App\Services\Attendance\AttendanceService;
use App\Services\PaymentService;
use App\Support\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        private readonly AttendanceService $attendance,
        private readonly PaymentService $payments,
    ) {}

    public function __invoke(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $role = $user->primaryRole() ?? Access::FACILITATOR;
        $session = AttendanceSession::current()?->load('location');
        $program = Program::current();

        $data = [
            'user' => $user,
            'session' => $session,
            'program' => $program,
            'agenda' => $this->agenda($program),
            'announcements' => Announcement::with('author')->orderByDesc('is_pinned')->latest()->limit(3)->get(),
        ];

        if ($role === Access::FACILITATOR) {
            // Not on today's duty list: the punch card doesn't concern them.
            if ($session && ! $session->isOnDuty($user)) {
                $data['session'] = $session = null;
            }

            $data['record'] = $this->attendance->recordFor($user, $session);
            $latest = $this->payments->latestSubmissions($user);
            $data['payments'] = PaymentCategory::active()->orderBy('name')->get()->map(fn (PaymentCategory $c) => [
                'category' => $c,
                'status' => $latest->get($c->id)?->status ?? PaymentSubmission::UNPAID,
            ]);
            $data['notifications'] = $user->notifications()->latest()->limit(4)->get();

            return view('dashboard.facilitator', $data);
        }

        if ($user->can('attendance.monitor')) {
            $data['attendance'] = $this->attendanceOverview($session);
            $data['incidents'] = AttendanceIncident::with('user', 'session')->where('status', AttendanceIncident::STATUS_OPEN)->latest('detected_at')->limit(5)->get();
            $data['openIncidentCount'] = AttendanceIncident::where('status', AttendanceIncident::STATUS_OPEN)->count();
        }

        if ($user->can('payments.verify') || $user->can('payments.manage')) {
            $data['finance'] = [
                'pending' => PaymentSubmission::where('status', PaymentSubmission::PENDING)->count(),
                'approved' => PaymentSubmission::where('status', PaymentSubmission::APPROVED)->count(),
                'rejected' => PaymentSubmission::where('status', PaymentSubmission::REJECTED)->count(),
                'collected' => (float) PaymentSubmission::where('status', PaymentSubmission::APPROVED)->sum('amount'),
            ];
        }

        $data['people'] = [
            'facilitators' => User::role(Access::FACILITATOR)->where('status', User::STATUS_ACTIVE)->count(),
            'mt' => User::role(Access::MT)->where('status', User::STATUS_ACTIVE)->count(),
            'teachers' => User::role(Access::TEACHER)->where('status', User::STATUS_ACTIVE)->count(),
            'pending' => User::where('status', User::STATUS_PENDING)->count(),
            'newThisWeek' => User::role(Access::FACILITATOR)->where('created_at', '>=', now()->subWeek())->count(),
        ];

        if ($user->can('audit.view')) {
            $data['activity'] = AuditLog::with('user')->latest('created_at')->limit(8)->get();
        }

        return view(match ($role) {
            Access::ADMIN => 'dashboard.admin',
            Access::TEACHER => 'dashboard.teacher',
            default => 'dashboard.mt',
        }, $data);
    }

    /**
     * @return array<string, mixed>
     */
    private function attendanceOverview(?AttendanceSession $session): array
    {
        $facilitators = User::facilitators()->count();

        if (! $session) {
            return ['facilitators' => $facilitators, 'clockedIn' => 0, 'notIn' => $facilitators, 'byState' => []];
        }

        $facilitators = $session->expectedPeople()->count(); // the duty list when one was set
        $this->attendance->sweep($session);
        $records = $session->records()->get(['id', 'state', 'clock_out_at']);
        $open = $records->whereNull('clock_out_at');

        return [
            'facilitators' => $facilitators,
            'clockedIn' => $open->count(),
            'notIn' => max(0, $facilitators - $records->count()),
            'byState' => [
                'present' => $open->whereIn('state', [AttendanceRecord::PRESENT, AttendanceRecord::RETURNED])->count(),
                'away' => $open->whereIn('state', [AttendanceRecord::OUTSIDE, AttendanceRecord::TEMPORARY_ABSENCE])->count(),
                'ponteng' => $open->where('state', AttendanceRecord::SUSPECTED_PONTENG)->count(),
                'signal' => $open->where('state', AttendanceRecord::SIGNAL_LOST)->count(),
                'out' => $records->whereNotNull('clock_out_at')->count(),
            ],
        ];
    }

    /**
     * Today's activities that haven't finished yet (or the first day's if the program hasn't started).
     */
    private function agenda(?Program $program): Collection
    {
        if (! $program) {
            return collect();
        }

        $day = $program->isRunning() ? today() : $program->start_date;

        return $program->activities()->whereDate('date', $day)->get()
            ->reject(fn ($a) => $a->isPast())
            ->take(4)
            ->values();
    }
}
