<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Controller;
use App\Models\AbsencePeriod;
use App\Models\AttendanceSession;
use App\Models\Setting;
use App\Models\StoredFile;
use App\Models\User;
use App\Services\Attendance\AbsenceTracker;
use App\Services\Attendance\AttendanceService;
use App\Services\Attendance\Reading;
use App\Services\WebPushService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PunchCardController extends Controller
{
    public const DEVICE_COOKIE = 'prs_device';

    public const CHALLENGE_KEY = 'attendance_challenge';

    public const CHALLENGE_TTL_SECONDS = 120;

    public function __construct(private readonly AttendanceService $attendance) {}

    public function index(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if (! $user->can('attendance.punch')) {
            return $user->can('attendance.monitor') ? redirect()->route('attendance.monitor') : abort(403);
        }

        // No active punch card: there is nothing to show, so the page is hidden for now.
        $current = AttendanceSession::current();

        if (! $current) {
            return redirect()->route('dashboard');
        }

        if (! $current->isOnDuty($user)) {
            return redirect()->route('dashboard')->with('success', 'You are not on duty for this punch card session.');
        }

        if (! $request->cookie(self::DEVICE_COOKIE)) {
            Cookie::queue(Cookie::forever(self::DEVICE_COOKIE, Str::random(48), null, null, $request->isSecure(), true));
        }

        return view('attendance.punch', [
            'initial' => $this->statusPayload($user),
            'pushKey' => app(WebPushService::class)->isConfigured() ? config('services.webpush.public_key') : null,
        ]);
    }

    public function status(Request $request): JsonResponse
    {
        $session = AttendanceSession::current();

        if ($session && ($record = $this->attendance->recordFor($request->user(), $session)) && $record->isOpen()) {
            app(AbsenceTracker::class)->evaluate($record, $session);
        }

        return response()->json($this->statusPayload($request->user()));
    }

    public function history(Request $request): View
    {
        return view('attendance.history', [
            'records' => $request->user()->attendanceRecords()->with('session.location')->latest('clock_in_at')->paginate(15),
        ]);
    }

    /**
     * Opens a short-lived, single-use verification session for one action (from Sistem Syarikat).
     */
    public function begin(Request $request): JsonResponse
    {
        $data = $request->validate(['action' => ['required', 'in:in,out']]);
        $session = $this->activeSession();
        $record = $this->attendance->recordFor($request->user(), $session);

        $valid = $data['action'] === 'in' ? $record === null : ($record?->isOpen() ?? false);

        if (! $valid) {
            throw ValidationException::withMessages(['attendance' => 'Your attendance status has changed. Please refresh the page.']);
        }

        $nonce = Str::random(64);
        $request->session()->put(self::CHALLENGE_KEY, [
            'hash' => hash('sha256', $nonce),
            'action' => $data['action'],
            'session_id' => $session->id,
            'expires_at' => now()->addSeconds(self::CHALLENGE_TTL_SECONDS)->getTimestamp(),
        ]);

        return response()->json(['challenge' => $nonce, 'expires_in' => self::CHALLENGE_TTL_SECONDS]);
    }

    public function clockIn(Request $request): JsonResponse
    {
        $session = $this->activeSession();
        $selfie = $this->selfie($request);
        $reading = $this->reading($request, 'in', $session);
        $record = $this->attendance->clockIn($request->user(), $session, $reading, $this->deviceHash($request));

        if ($selfie) {
            $record->update(['selfie_file_id' => StoredFile::create($selfie)->id]);
        }

        return response()->json([
            'message' => 'Clocked in at '.$record->clock_in_at->format('g:i A').'. Keep this page open during the program.',
            'status' => $this->statusPayload($request->user()),
        ]);
    }

    /**
     * The clock-in selfie: a small JPEG made on the phone (about 480 px). Required unless switched
     * off in Settings.
     *
     * @return array{original_name: string, mime: string, size: int, data: string}|null
     */
    private function selfie(Request $request): ?array
    {
        $raw = (string) $request->input('selfie', '');
        $required = (bool) Setting::get('attendance.require_selfie');

        if ($raw === '') {
            if ($required) {
                throw ValidationException::withMessages(['selfie' => 'Take a selfie first, then clock in.']);
            }

            return null;
        }

        $bytes = str_starts_with($raw, 'data:image/jpeg;base64,') ? base64_decode(substr($raw, 23), true) : false;
        $info = $bytes !== false && strlen($bytes) <= 600_000 ? @getimagesizefromstring($bytes) : false;
        if (! $info || $info[2] !== IMAGETYPE_JPEG) {
            throw ValidationException::withMessages(['selfie' => 'That selfie could not be read. Take it again.']);
        }

        return ['original_name' => 'selfie-'.now()->format('Ymd-His').'.jpg', 'mime' => 'image/jpeg', 'size' => strlen($bytes), 'data' => base64_encode($bytes)];
    }

    public function clockOut(Request $request): JsonResponse
    {
        $session = $this->activeSession();
        $reading = $this->reading($request, 'out', $session);
        $record = $this->attendance->clockOut($request->user(), $session, $reading, $this->deviceHash($request));

        $minutes = $record->workedMinutes();

        return response()->json([
            'message' => 'Clocked out. Time recorded: '.intdiv($minutes, 60).'h '.($minutes % 60).'m.',
            'status' => $this->statusPayload($request->user()),
        ]);
    }

    /**
     * Location heartbeat(s) while clocked in. Accepts a batch so readings queued while the phone
     * was offline are delivered in order once it reconnects.
     */
    public function ping(Request $request): JsonResponse
    {
        $data = $request->validate([
            'readings' => ['array', 'max:60'],
            'readings.*.latitude' => ['required', 'numeric', 'between:-90,90'],
            'readings.*.longitude' => ['required', 'numeric', 'between:-180,180'],
            'readings.*.accuracy' => ['required', 'numeric', 'min:0', 'max:100000'],
            'readings.*.recorded_at' => ['nullable', 'integer'],
            'readings.*.queued' => ['nullable', 'boolean'],
            'roll_call_id' => ['nullable', 'integer'],
            'permission_denied' => ['nullable', 'boolean'],
        ]);

        $session = AttendanceSession::current();
        $record = $this->attendance->recordFor($request->user(), $session);

        if (! $record || ! $record->isOpen()) {
            return response()->json(['tracking' => false, 'status' => $this->statusPayload($request->user())]);
        }

        if ($data['permission_denied'] ?? false) {
            $this->attendance->reportPermissionLost($record);
        }

        $readings = $data['readings'] ?? [];
        $device = $this->deviceHash($request);

        foreach ($readings as $index => $raw) {
            $isLast = $index === array_key_last($readings);
            $this->attendance->recordPing($record->refresh(), Reading::fromArray($raw), $device, $isLast ? ($data['roll_call_id'] ?? null) : null);
        }

        return response()->json(['tracking' => true, 'status' => $this->statusPayload($request->user())]);
    }

    /**
     * Everything the punch card page needs to render its current state.
     *
     * @return array<string, mixed>
     */
    private function statusPayload(User $user): array
    {
        $session = AttendanceSession::current()?->load('location');
        $record = $this->attendance->recordFor($user, $session);
        $now = now();
        $rollCall = $record && $record->isOpen() ? $this->attendance->pendingRollCall($record) : null;

        return [
            'session' => $session ? [
                'id' => $session->id,
                'title' => $session->title,
                'location' => $session->location->name,
                'latitude' => $session->latitude,
                'longitude' => $session->longitude,
                'radius' => $session->radius_m,
                'boundary' => $session->boundary,
                'max_accuracy' => $session->max_accuracy_m,
                'heartbeat' => $session->heartbeat_interval_s,
                'threshold' => $session->absence_threshold_min,
                'started_at' => $session->started_at->format('g:i A'),
            ] : null,
            'record' => $record ? [
                'state' => $record->state,
                'state_label' => $record->stateLabel(),
                'tone' => $record->stateTone(),
                'open' => $record->isOpen(),
                'clock_in_at' => $record->clock_in_at->format('g:i A'),
                'clock_out_at' => $record->clock_out_at?->format('g:i A'),
                'outside_minutes' => intdiv($record->isOpen() ? $record->outsideSecondsAt($now) : $record->outside_seconds, 60),
                'outside_now' => $record->isOpen() && $record->openAbsence(AbsencePeriod::OUTSIDE) !== null,
                'last_distance' => $record->last_distance_m,
                'last_ping' => $record->last_ping_at?->format('g:i:s A'),
            ] : null,
            'roll_call' => $rollCall ? ['id' => $rollCall->id, 'deadline' => $rollCall->deadline_at->format('g:i A')] : null,
        ];
    }

    private function reading(Request $request, string $action, AttendanceSession $session): Reading
    {
        $data = $request->validate([
            'challenge' => ['required', 'string', 'size:64'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['required', 'numeric', 'min:0', 'max:100000'],
            'recorded_at' => ['nullable', 'integer'],
        ], [
            'latitude.required' => 'Your location is required. Allow location access and try again.',
        ]);

        $challenge = $request->session()->pull(self::CHALLENGE_KEY);

        $valid = is_array($challenge)
            && hash_equals($challenge['hash'], hash('sha256', $data['challenge']))
            && $challenge['action'] === $action
            && $challenge['session_id'] === $session->id
            && $challenge['expires_at'] >= now()->getTimestamp();

        if (! $valid) {
            throw ValidationException::withMessages(['attendance' => 'Your verification expired. Please try again.']);
        }

        return Reading::fromArray($data);
    }

    private function activeSession(): AttendanceSession
    {
        $session = AttendanceSession::current();

        if (! $session) {
            throw ValidationException::withMessages(['attendance' => 'The punch card is not active right now.']);
        }

        return $session;
    }

    private function deviceHash(Request $request): ?string
    {
        $token = $request->cookie(self::DEVICE_COOKIE);

        return is_string($token) && $token !== '' ? hash('sha256', $token) : null;
    }
}
