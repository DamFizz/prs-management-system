<?php

namespace App\Services\Attendance;

use App\Models\AbsencePeriod;
use App\Models\AttendanceIncident;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\LocationPing;
use App\Models\User;
use App\Notifications\SuspectedPontengDetected;
use App\Support\Duration;
use App\Support\Notifier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Turns a stream of GPS readings into absence periods and attendance states.
 *
 * - A confirmed-outside reading (or two "probably outside" readings in a row) opens an absence.
 * - An inside reading closes it. Absences add up across the whole session.
 * - Silence is never treated as ponteng: it opens a separate "signal lost" period instead,
 *   except when the last known position was outside — then the absence keeps counting.
 * - Only when the cumulative absence passes the threshold is a suspected-ponteng incident created
 *   and teachers/MT notified. Leaving the area on its own never notifies anyone.
 */
class AbsenceTracker
{
    /** Readings less precise than this never change the zone. */
    public const MAX_TRACKING_ACCURACY_M = 150;

    /**
     * Phones indoors are routinely 10–30 m off even when they report good accuracy, so the edge of
     * the geofence gets this much slack before anyone is treated as outside.
     */
    public const GPS_MARGIN_M = 20;

    /**
     * Extra distance tolerated for one reading: the fixed margin plus half its reported error
     * (capped). Used for clock-in and for "probably outside", so a spot where someone was allowed
     * to clock in is never later read as "probably outside" with the same GPS quality.
     */
    public static function tolerance(float $accuracy): float
    {
        return self::GPS_MARGIN_M + min(max($accuracy, 0), 50) / 2;
    }

    /**
     * A reading this far beyond the edge (after its error) means the person has clearly gone, so
     * one reading is enough. Anything closer must be confirmed by a second reading first: a single
     * bad GPS fix (reflections indoors) must never start the absence clock, especially just before
     * the phone goes to sleep.
     */
    public const CLEARLY_GONE_M = 200;

    /** How long a fresh absence is shown as "Outside location" before "Temporary absence". */
    public const JUST_LEFT_SECONDS = 300;

    /** How long "Returned to location" is shown after coming back. */
    public const RETURNED_DISPLAY_SECONDS = 600;

    public function classify(AttendanceSession $session, float $distance, float $accuracy): string
    {
        if ($accuracy > self::MAX_TRACKING_ACCURACY_M) {
            return LocationPing::UNCERTAIN;
        }

        if ($distance <= $session->radius_m + self::GPS_MARGIN_M) {
            return LocationPing::INSIDE;
        }

        // Outside even after giving the full GPS error margin the benefit of the doubt.
        if ($distance - $accuracy > $session->radius_m + self::GPS_MARGIN_M) {
            return LocationPing::OUTSIDE;
        }

        return LocationPing::UNCERTAIN;
    }

    /**
     * Apply one reading (already stored as a ping) to the record's absence periods.
     */
    public function apply(AttendanceRecord $record, AttendanceSession $session, LocationPing $ping): void
    {
        $at = $ping->recorded_at;

        $this->closePeriod($record, AbsencePeriod::SIGNAL_LOST, $at);

        $record->last_ping_at = $record->last_ping_at && $record->last_ping_at->greaterThan($at) ? $record->last_ping_at : $at;

        if ($ping->distance_m !== null) {
            $record->last_distance_m = $ping->distance_m;
            $record->last_accuracy_m = $ping->accuracy_m;
            $record->last_lat = $ping->latitude;
            $record->last_lng = $ping->longitude;
        }

        $openOutside = $record->openAbsence(AbsencePeriod::OUTSIDE);
        $probablyOutside = $ping->zone === LocationPing::UNCERTAIN
            && $ping->distance_m !== null
            && $ping->distance_m > $session->radius_m + self::tolerance((float) $ping->accuracy_m)
            && $ping->accuracy_m <= self::MAX_TRACKING_ACCURACY_M;

        if ($ping->zone === LocationPing::INSIDE) {
            $record->pending_outside_since = null;
            $record->last_inside_at = $at;
            $this->closePeriod($record, AbsencePeriod::OUTSIDE, $at);
        } elseif ($ping->zone === LocationPing::OUTSIDE) {
            $clearlyGone = $ping->distance_m - (int) $ping->accuracy_m > $session->radius_m + self::GPS_MARGIN_M + self::CLEARLY_GONE_M;

            if ($openOutside) {
                $record->pending_outside_since = null;
            } elseif ($clearlyGone || $record->pending_outside_since) {
                // Confirmed: counted from the first reading outside.
                $this->openPeriod($record, AbsencePeriod::OUTSIDE, $record->pending_outside_since ?? $at);
                $record->pending_outside_since = null;
            } else {
                $record->pending_outside_since = $at; // wait for a second reading
            }
        } elseif ($probablyOutside && ! $openOutside) {
            if ($record->pending_outside_since) {
                $this->openPeriod($record, AbsencePeriod::OUTSIDE, $record->pending_outside_since);
                $record->pending_outside_since = null;
            } else {
                $record->pending_outside_since = $at;
            }
        }

        $record->save();
    }

    /**
     * Re-evaluate a record at a point in time: detect signal loss, threshold breaches and
     * update the displayed state. Called on every reading, by the live monitor and by cron.
     */
    public function evaluate(AttendanceRecord $record, AttendanceSession $session, ?Carbon $now = null): void
    {
        $now ??= now();

        if (! $record->isOpen()) {
            if ($record->state !== AttendanceRecord::CLOCKED_OUT) {
                $record->update(['state' => AttendanceRecord::CLOCKED_OUT]);
            }

            return;
        }

        $openOutside = $record->openAbsence(AbsencePeriod::OUTSIDE);
        $openSignalLost = $record->openAbsence(AbsencePeriod::SIGNAL_LOST);
        $lastSeen = $record->last_ping_at ?? $record->clock_in_at;

        if (! $openOutside && ! $openSignalLost && $lastSeen->diffInSeconds($now) >= $session->signal_grace_min * 60) {
            $openSignalLost = $this->openPeriod($record, AbsencePeriod::SIGNAL_LOST, $lastSeen);
        }

        $outsideTotal = $record->outsideSecondsAt($now);

        if (! $record->ponteng_flagged_at && $outsideTotal >= $session->thresholdSeconds()) {
            $record->ponteng_flagged_at = $now;
            $this->raisePonteng($record, $session, $outsideTotal, $now);
        }

        if ($record->unverifiedSecondsAt($now) >= $session->long_signal_loss_min * 60) {
            AttendanceIncident::firstOrCreate(
                ['record_id' => $record->id, 'type' => AttendanceIncident::LONG_SIGNAL_LOSS],
                [
                    'session_id' => $session->id, 'user_id' => $record->user_id, 'detected_at' => $now,
                    'absence_seconds' => $record->unverifiedSecondsAt($now),
                    'details' => 'No location updates for a long time. This is not proof of ponteng. The phone may have been locked, offline or out of battery.',
                ],
            );
        }

        $record->state = match (true) {
            $openOutside !== null => $record->ponteng_flagged_at
                ? AttendanceRecord::SUSPECTED_PONTENG
                : ($openOutside->started_at->diffInSeconds($now) < self::JUST_LEFT_SECONDS ? AttendanceRecord::OUTSIDE : AttendanceRecord::TEMPORARY_ABSENCE),
            $openSignalLost !== null => AttendanceRecord::SIGNAL_LOST,
            $this->recentlyReturned($record, $now) => AttendanceRecord::RETURNED,
            default => AttendanceRecord::PRESENT,
        };

        $record->save();
    }

    /**
     * Close every open period at the given time (clock-out / session end).
     */
    public function closeAll(AttendanceRecord $record, Carbon $at): void
    {
        $this->closePeriod($record, AbsencePeriod::OUTSIDE, $at);
        $this->closePeriod($record, AbsencePeriod::SIGNAL_LOST, $at);
        $record->pending_outside_since = null;
    }

    private function raisePonteng(AttendanceRecord $record, AttendanceSession $session, int $outsideTotal, Carbon $now): void
    {
        $periods = $record->absences()->where('kind', AbsencePeriod::OUTSIDE)->count();

        $incident = AttendanceIncident::firstOrCreate(
            ['record_id' => $record->id, 'type' => AttendanceIncident::SUSPECTED_PONTENG],
            [
                'session_id' => $session->id, 'user_id' => $record->user_id, 'detected_at' => $now,
                'absence_seconds' => $outsideTotal,
                'details' => sprintf('Outside the attendance area for %s in total, over %d %s. The limit is %d min.', Duration::minutes(intdiv($outsideTotal, 60)), $periods, Str::plural('time', $periods), $session->absence_threshold_min),
            ],
        );

        if ($incident->wasRecentlyCreated) {
            Notifier::send(
                User::permission('attendance.monitor')->where('status', User::STATUS_ACTIVE)->get(),
                new SuspectedPontengDetected($incident),
            );
        }
    }

    private function recentlyReturned(AttendanceRecord $record, Carbon $now): bool
    {
        $lastReturn = $record->absences()->where('kind', AbsencePeriod::OUTSIDE)->whereNotNull('ended_at')->max('ended_at');

        return $lastReturn !== null && Carbon::parse($lastReturn)->diffInSeconds($now) < self::RETURNED_DISPLAY_SECONDS;
    }

    private function openPeriod(AttendanceRecord $record, string $kind, Carbon $at): AbsencePeriod
    {
        return $record->absences()->create(['kind' => $kind, 'started_at' => $at]);
    }

    private function closePeriod(AttendanceRecord $record, string $kind, Carbon $at): void
    {
        $open = $record->openAbsence($kind);

        if (! $open) {
            return;
        }

        $end = $at->greaterThan($open->started_at) ? $at : $open->started_at;
        $seconds = (int) $open->started_at->diffInSeconds($end);
        $open->update(['ended_at' => $end, 'seconds' => $seconds]);

        if ($kind === AbsencePeriod::OUTSIDE) {
            $record->outside_seconds += $seconds;
        } else {
            $record->unverified_seconds += $seconds;
        }
    }
}
