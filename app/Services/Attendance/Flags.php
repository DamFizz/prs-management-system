<?php

namespace App\Services\Attendance;

/**
 * Human-readable labels for anomalies detected in attendance data.
 */
final class Flags
{
    public const IMPOSSIBLE_SPEED = 'impossible_speed';

    public const FROZEN_LOCATION = 'frozen_location';

    public const SUSPICIOUS_ACCURACY = 'suspicious_accuracy';

    public const DEVICE_CHANGED = 'device_changed';

    public const SHARED_DEVICE = 'shared_device';

    public const CLOCK_MISMATCH = 'device_clock_mismatch';

    public const LATE_READING = 'late_reading';

    public const PERMISSION_LOST = 'location_permission_lost';

    public const CLOCK_OUT_OUTSIDE = 'clock_out_outside';

    public const AUTO_CLOCK_OUT = 'auto_clock_out';

    public const LABELS = [
        self::IMPOSSIBLE_SPEED => 'Location jumped faster than humanly possible',
        self::FROZEN_LOCATION => 'Identical coordinates repeated (possible fake GPS app)',
        self::SUSPICIOUS_ACCURACY => 'Unrealistic GPS accuracy reported',
        self::DEVICE_CHANGED => 'Location sent from a different device than clock-in',
        self::SHARED_DEVICE => 'Same device used by another facilitator in this session',
        self::CLOCK_MISMATCH => 'Phone clock differs from server time',
        self::LATE_READING => 'Reading arrived more than 15 minutes late (ignored for tracking)',
        self::PERMISSION_LOST => 'Location permission was turned off during the session',
        self::CLOCK_OUT_OUTSIDE => 'Clocked out from outside the attendance location',
        self::AUTO_CLOCK_OUT => 'Automatically clocked out when the session ended',
    ];

    /** Flags that indicate possible location spoofing and open a review incident. */
    public const SUSPICIOUS = [self::IMPOSSIBLE_SPEED, self::FROZEN_LOCATION, self::SUSPICIOUS_ACCURACY, self::DEVICE_CHANGED, self::SHARED_DEVICE];

    public static function label(string $flag): string
    {
        return self::LABELS[$flag] ?? $flag;
    }
}
