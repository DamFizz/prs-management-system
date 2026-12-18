<?php

namespace App\Services\Attendance;

use App\Models\AttendanceIncident;
use App\Models\AttendanceLocation;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AuditLog;
use App\Models\LocationPing;
use App\Models\RollCall;
use App\Models\RollCallResponse;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\AttendanceSessionStarted;
use App\Notifications\RollCallIssued;
use App\Support\Geo;
use App\Support\Notifier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Punch card rules, adapted from Sistem Syarikat's AttendanceService: GPS geofence with accuracy
 * limits, device fingerprint checks and audit trail — but session-based (activated by staff),
 * with continuous location monitoring and no Wi-Fi verification at all.
 */
class AttendanceService
{
    /** Queued offline readings older than this are kept in the log but don't drive tracking. */
    public const MAX_READING_AGE_SECONDS = 900;

    /** Allowed difference between phone and server clocks for live readings. */
    public const MAX_CLOCK_SKEW_SECONDS = 300;

    /** Faster than this between two readings (m/s ≈ 180 km/h) is physically implausible on foot. */
    public const MAX_SPEED_MPS = 50;

    public function __construct(private readonly AbsenceTracker $tracker) {}

    /**
     * @param  list<int>|null  $dutyIds  only these people may clock in (null / empty = everyone)
     */
    public function startSession(User $by, AttendanceLocation $location, string $title, ?int $programId = null, ?int $thresholdMinutes = null, ?array $dutyIds = null): AttendanceSession
    {
        if (AttendanceSession::current()) {
            throw ValidationException::withMessages(['session' => 'A punch card session is already active. End it before starting a new one.']);
        }

        $session = AttendanceSession::create([
            'title' => $title,
            'location_id' => $location->id,
            'program_id' => $programId,
            'status' => AttendanceSession::STATUS_ACTIVE,
            'latitude' => $location->latitude,
            'longitude' => $location->longitude,
            'radius_m' => $location->radius_m,
            'boundary' => $location->isOutline() ? $location->boundary : null,
            'max_accuracy_m' => $location->max_accuracy_m,
            'absence_threshold_min' => $thresholdMinutes ?: Setting::int('attendance.absence_threshold_min'),
            'heartbeat_interval_s' => Setting::int('attendance.heartbeat_interval_s'),
            'signal_grace_min' => Setting::int('attendance.signal_grace_min'),
            'long_signal_loss_min' => Setting::int('attendance.long_signal_loss_min'),
            'started_by' => $by->id,
            'started_at' => now(),
        ]);

        if ($dutyIds) {
            $session->duty()->sync($dutyIds);
        }

        AuditLog::record('session_started', 'attendance', "{$by->name} activated the punch card \"{$title}\" at {$location->name}".($dutyIds ? ' for '.count($dutyIds).' people on duty' : ''));

        Notifier::send($session->expectedPeople()->get(), new AttendanceSessionStarted($session));

        return $session;
    }

    /**
     * Change who is on duty while the session runs. Newly added people get the "punch card is
     * open" notification; an empty list means everyone again.
     *
     * @param  list<int>  $dutyIds
     */
    public function updateDuty(AttendanceSession $session, array $dutyIds, User $by): void
    {
        $before = $session->duty()->pluck('users.id')->all();
        $session->duty()->sync($dutyIds);

        $added = $dutyIds ? array_diff($dutyIds, $before) : [];
        if ($session->isActive() && $added) {
            Notifier::send(User::whereIn('id', $added)->where('status', User::STATUS_ACTIVE)->get(), new AttendanceSessionStarted($session));
        }

        AuditLog::record('session_duty', 'attendance', "{$by->name} set ".($dutyIds ? count($dutyIds).' people' : 'everyone')." on duty for \"{$session->title}\"");
    }

    public function endSession(AttendanceSession $session, ?User $by = null): void
    {
        if (! $session->isActive()) {
            return;
        }

        $now = now();
        $this->sweep($session, $now);

        DB::transaction(function () use ($session, $now, $by) {
            $session->records()->whereNull('clock_out_at')->get()->each(function (AttendanceRecord $record) use ($now) {
                $this->tracker->closeAll($record, $now);
                $record->addFlags(Flags::AUTO_CLOCK_OUT);
                $record->fill(['clock_out_at' => $now, 'auto_clocked_out' => true, 'state' => AttendanceRecord::CLOCKED_OUT])->save();
            });

            $session->update(['status' => AttendanceSession::STATUS_ENDED, 'ended_at' => $now, 'ended_by' => $by?->id]);
        });

        AuditLog::record('session_ended', 'attendance', ($by?->name ?? 'System')." ended the punch card \"{$session->title}\"");
    }

    public function recordFor(User $user, ?AttendanceSession $session): ?AttendanceRecord
    {
        return $session ? $session->records()->where('user_id', $user->id)->first() : null;
    }

    public function clockIn(User $user, AttendanceSession $session, Reading $reading, ?string $deviceHash): AttendanceRecord
    {
        $this->assertSessionActive($session);

        if (! $session->isOnDuty($user)) {
            throw ValidationException::withMessages(['attendance' => 'You are not on duty for this session, so you don\'t need to clock in.']);
        }

        if ($existing = $this->recordFor($user, $session)) {
            throw ValidationException::withMessages(['attendance' => $existing->isOpen()
                ? 'You are already clocked in.'
                : 'You have already clocked out of this session.']);
        }

        if ($reading->accuracy > $session->max_accuracy_m) {
            throw ValidationException::withMessages([
                'attendance' => 'Your GPS signal is not precise enough (±'.round($reading->accuracy).' m, need ±'.$session->max_accuracy_m.' m or better). Turn on precise location, move near a window or open area and try again.',
            ]);
        }

        $distance = (int) round($session->distanceTo($reading->latitude, $reading->longitude));

        if ($distance > $session->radius_m + AbsenceTracker::tolerance($reading->accuracy)) {
            throw ValidationException::withMessages([
                'attendance' => "Your phone places you about {$distance} m ".($session->boundary ? 'outside' : 'from')." {$session->location->name} (GPS ±".round($reading->accuracy)." m). Clock-in is only allowed within {$session->radius_m} m. Move closer or step near a window / outdoors so GPS can lock on, then try again.",
            ]);
        }

        $now = now();
        $flags = [];

        if ($reading->accuracy < 1) {
            $flags[] = Flags::SUSPICIOUS_ACCURACY;
        }

        $sharedDevice = $deviceHash && $session->records()->where('device_hash', $deviceHash)->where('user_id', '!=', $user->id)->exists();

        if ($sharedDevice) {
            $flags[] = Flags::SHARED_DEVICE;
        }

        $record = DB::transaction(function () use ($user, $session, $reading, $deviceHash, $distance, $now, $flags) {
            $record = new AttendanceRecord([
                'session_id' => $session->id,
                'user_id' => $user->id,
                'state' => AttendanceRecord::PRESENT,
                'clock_in_at' => $now,
                'clock_in_lat' => $reading->latitude,
                'clock_in_lng' => $reading->longitude,
                'clock_in_accuracy_m' => (int) round($reading->accuracy),
                'clock_in_distance_m' => $distance,
                'last_ping_at' => $now,
                'last_inside_at' => $now,
                'last_distance_m' => $distance,
                'last_accuracy_m' => (int) round($reading->accuracy),
                'last_lat' => $reading->latitude,
                'last_lng' => $reading->longitude,
                'device_hash' => $deviceHash,
            ]);
            $record->addFlags(...$flags);
            $record->save();

            $record->pings()->create([
                'recorded_at' => $now, 'received_at' => $now,
                'latitude' => $reading->latitude, 'longitude' => $reading->longitude,
                'accuracy_m' => (int) round($reading->accuracy), 'distance_m' => $distance,
                'zone' => LocationPing::INSIDE, 'source' => 'clock_in', 'flags' => $flags ?: null,
            ]);

            return $record;
        });

        $this->openSuspiciousIncident($record, $session, $flags, $now);
        AuditLog::record('clock_in', 'attendance', "{$user->name} clocked in ({$distance} m, ±".round($reading->accuracy).' m)'.($flags ? ' [FLAGGED]' : ''));

        return $record;
    }

    public function clockOut(User $user, AttendanceSession $session, Reading $reading, ?string $deviceHash): AttendanceRecord
    {
        $record = $this->recordFor($user, $session);

        if (! $record || ! $record->isOpen()) {
            throw ValidationException::withMessages(['attendance' => 'You are not clocked in.']);
        }

        if ($reading->accuracy > AbsenceTracker::MAX_TRACKING_ACCURACY_M) {
            throw ValidationException::withMessages([
                'attendance' => 'Your GPS signal is too weak (±'.round($reading->accuracy).' m). Turn on precise location and try again.',
            ]);
        }

        $ping = $this->storeReading($record, $session, $reading, 'clock_out', $deviceHash);
        $now = now();

        DB::transaction(function () use ($record, $ping, $now) {
            $this->tracker->closeAll($record, $now);

            if ($ping->zone !== LocationPing::INSIDE) {
                $record->addFlags(Flags::CLOCK_OUT_OUTSIDE);
            }

            $record->fill([
                'clock_out_at' => $now,
                'clock_out_lat' => $ping->latitude,
                'clock_out_lng' => $ping->longitude,
                'clock_out_accuracy_m' => $ping->accuracy_m,
                'clock_out_distance_m' => $ping->distance_m,
                'state' => AttendanceRecord::CLOCKED_OUT,
            ])->save();
        });

        AuditLog::record('clock_out', 'attendance', "{$user->name} clocked out ({$ping->distance_m} m from location)");

        return $record->refresh();
    }

    /**
     * A heartbeat or roll-call reading from a clocked-in facilitator.
     */
    public function recordPing(AttendanceRecord $record, Reading $reading, ?string $deviceHash, ?int $rollCallId = null): ?LocationPing
    {
        $session = $record->session;

        if (! $record->isOpen() || ! $session->isActive()) {
            return null;
        }

        $ping = $this->storeReading($record, $session, $reading, $rollCallId ? 'roll_call' : 'heartbeat', $deviceHash);

        if ($record->location_permission_lost) {
            $record->update(['location_permission_lost' => false]);
        }

        if ($rollCallId) {
            $this->answerRollCall($record, $rollCallId, $ping);
        }

        $this->tracker->evaluate($record, $session);

        return $ping;
    }

    /**
     * The phone reported that location access was switched off.
     */
    public function reportPermissionLost(AttendanceRecord $record): void
    {
        if (! $record->isOpen()) {
            return;
        }

        $record->addFlags(Flags::PERMISSION_LOST);
        $record->location_permission_lost = true;
        $record->save();

        $record->pings()->create([
            'recorded_at' => now(), 'received_at' => now(), 'zone' => LocationPing::NO_FIX,
            'source' => 'permission', 'flags' => [Flags::PERMISSION_LOST],
        ]);
    }

    public function issueRollCall(AttendanceSession $session, User $by): RollCall
    {
        $this->assertSessionActive($session);

        $rollCall = DB::transaction(function () use ($session, $by) {
            $rollCall = $session->rollCalls()->create([
                'issued_by' => $by->id,
                'issued_at' => now(),
                'deadline_at' => now()->addMinutes(Setting::int('attendance.roll_call_min')),
            ]);

            $session->records()->whereNull('clock_out_at')->pluck('id')->each(
                fn (int $recordId) => $rollCall->responses()->create(['record_id' => $recordId])
            );

            return $rollCall;
        });

        $users = User::whereIn('id', $session->records()->whereNull('clock_out_at')->pluck('user_id'))->get();
        Notifier::send($users, new RollCallIssued($rollCall));
        AuditLog::record('roll_call', 'attendance', "{$by->name} issued a roll call ({$users->count()} facilitators)");

        return $rollCall;
    }

    /**
     * Pending roll call the facilitator still has to answer.
     */
    public function pendingRollCall(AttendanceRecord $record): ?RollCall
    {
        return RollCall::query()
            ->where('session_id', $record->session_id)
            ->where('deadline_at', '>', now())
            ->whereHas('responses', fn ($q) => $q->where('record_id', $record->id)->whereNull('responded_at'))
            ->latest('issued_at')
            ->first();
    }

    /**
     * Bring every open record of the session up to date (signal loss, thresholds, roll calls).
     * Runs on each monitor refresh and from the cron tick, so detection never depends on the
     * facilitator's phone still being awake.
     */
    public function sweep(AttendanceSession $session, ?Carbon $now = null): void
    {
        $now ??= now();

        $session->records()->whereNull('clock_out_at')->get()->each(
            fn (AttendanceRecord $record) => $this->tracker->evaluate($record, $session, $now)
        );

        $session->rollCalls()->whereNull('processed_at')->where('deadline_at', '<=', $now)->get()->each(function (RollCall $rollCall) use ($session, $now) {
            $rollCall->responses()->with('record')->whereIn('result', ['no_response', 'outside'])->get()->each(function (RollCallResponse $response) use ($session, $rollCall, $now) {
                AttendanceIncident::firstOrCreate(
                    ['record_id' => $response->record_id, 'type' => AttendanceIncident::ROLL_CALL_MISSED],
                    [
                        'session_id' => $session->id, 'user_id' => $response->record->user_id, 'detected_at' => $now,
                        'details' => $response->result === 'outside'
                            ? "Answered the roll call of {$rollCall->issued_at->format('g:i A')} from outside the location ({$response->distance_m} m)."
                            : "Did not answer the roll call of {$rollCall->issued_at->format('g:i A')} within the time limit.",
                    ],
                );
            });

            $rollCall->update(['processed_at' => $now]);
        });

        $session->update(['last_swept_at' => $now]);
    }

    private function storeReading(AttendanceRecord $record, AttendanceSession $session, Reading $reading, string $source, ?string $deviceHash): LocationPing
    {
        $received = now();
        $flags = [];
        $at = $received;

        if ($reading->recordedAt) {
            $skew = $reading->recordedAt->diffInSeconds($received, false); // positive = reading is in the past

            if ($reading->queued) {
                $at = $reading->recordedAt->greaterThan($received) ? $received : $reading->recordedAt;
            } elseif (abs($skew) > self::MAX_CLOCK_SKEW_SECONDS) {
                $flags[] = Flags::CLOCK_MISMATCH;
            } else {
                $at = $reading->recordedAt->greaterThan($received) ? $received : $reading->recordedAt;
            }
        }

        $late = $at->diffInSeconds($received) > self::MAX_READING_AGE_SECONDS
            || ($record->last_ping_at && $at->lessThan($record->last_ping_at));

        if ($late && $at->diffInSeconds($received) > self::MAX_READING_AGE_SECONDS) {
            $flags[] = Flags::LATE_READING;
        }

        $distance = (int) round($session->distanceTo($reading->latitude, $reading->longitude));
        $zone = $this->tracker->classify($session, $distance, $reading->accuracy);

        $flags = [...$flags, ...$this->spoofFlags($record, $reading, $at, $deviceHash)];

        $ping = $record->pings()->create([
            'recorded_at' => $at,
            'received_at' => $received,
            'latitude' => $reading->latitude,
            'longitude' => $reading->longitude,
            'accuracy_m' => (int) round($reading->accuracy),
            'distance_m' => $distance,
            'zone' => $zone,
            'source' => $source,
            'flags' => $flags ?: null,
        ]);

        $suspicious = array_values(array_intersect($flags, Flags::SUSPICIOUS));

        if ($suspicious !== []) {
            $record->addFlags(...$suspicious);
            $record->save();
            $this->openSuspiciousIncident($record, $session, $suspicious, $received);
        }

        // A reading that "teleported" (faster than any person moves) is a GPS glitch or a fake-GPS
        // app: it is kept and flagged for review, but it never moves anyone in or out.
        if (! $late && ! in_array(Flags::IMPOSSIBLE_SPEED, $flags, true)) {
            $this->tracker->apply($record, $session, $ping);
        }

        return $ping;
    }

    /**
     * @return list<string>
     */
    private function spoofFlags(AttendanceRecord $record, Reading $reading, Carbon $at, ?string $deviceHash): array
    {
        $flags = [];

        if ($reading->accuracy < 1) {
            $flags[] = Flags::SUSPICIOUS_ACCURACY;
        }

        if ($record->device_hash && $deviceHash && ! hash_equals($record->device_hash, $deviceHash)) {
            $flags[] = Flags::DEVICE_CHANGED;
        }

        $recent = $record->pings()->whereNotNull('latitude')->latest('recorded_at')->latest('id')->limit(5)->get();
        $previous = $recent->first();

        if ($previous) {
            $seconds = max(1, abs((int) $previous->recorded_at->diffInSeconds($at)));
            $meters = Geo::distance($previous->latitude, $previous->longitude, $reading->latitude, $reading->longitude);

            if ($meters > 100 && $meters / $seconds > self::MAX_SPEED_MPS) {
                $flags[] = Flags::IMPOSSIBLE_SPEED;
            }
        }

        // Real GPS always jitters; five readings with identical coordinates and accuracy are a fake-GPS signature.
        $identical = $recent->count() === 5 && $recent->every(fn (LocationPing $ping) => $ping->source !== 'clock_in'
            && $ping->latitude === round($reading->latitude, 7)
            && $ping->longitude === round($reading->longitude, 7)
            && $ping->accuracy_m === (int) round($reading->accuracy));

        if ($identical) {
            $flags[] = Flags::FROZEN_LOCATION;
        }

        return $flags;
    }

    /**
     * @param  list<string>  $flags
     */
    private function openSuspiciousIncident(AttendanceRecord $record, AttendanceSession $session, array $flags, Carbon $at): void
    {
        $suspicious = array_values(array_intersect($flags, Flags::SUSPICIOUS));

        if ($suspicious === []) {
            return;
        }

        AttendanceIncident::firstOrCreate(
            ['record_id' => $record->id, 'type' => AttendanceIncident::SUSPICIOUS_GPS],
            [
                'session_id' => $session->id, 'user_id' => $record->user_id, 'detected_at' => $at,
                'details' => implode('; ', array_map([Flags::class, 'label'], $suspicious)),
            ],
        );
    }

    private function answerRollCall(AttendanceRecord $record, int $rollCallId, LocationPing $ping): void
    {
        $response = RollCallResponse::query()
            ->where('roll_call_id', $rollCallId)
            ->where('record_id', $record->id)
            ->whereNull('responded_at')
            ->whereHas('rollCall', fn ($q) => $q->where('deadline_at', '>', now()))
            ->first();

        $response?->update([
            'responded_at' => now(),
            'result' => $ping->zone === LocationPing::OUTSIDE ? 'outside' : 'inside',
            'distance_m' => $ping->distance_m,
        ]);
    }

    private function assertSessionActive(AttendanceSession $session): void
    {
        if (! $session->isActive()) {
            throw ValidationException::withMessages(['attendance' => 'The punch card is not active right now.']);
        }
    }
}
