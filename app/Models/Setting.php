<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

#[Fillable(['key', 'value'])]
class Setting extends Model
{
    /** Editable settings with their defaults and types. */
    public const DEFAULTS = [
        'auth.require_passkey' => ['value' => true, 'type' => 'bool', 'label' => 'Require fingerprint / Face ID setup after login (devices without it use password)'],
        'registration.require_approval' => ['value' => false, 'type' => 'bool', 'label' => 'New facilitator accounts need admin approval'],
        'attendance.radius_m' => ['value' => 80, 'type' => 'int', 'label' => 'Default geofence radius (m)'],
        'attendance.max_accuracy_m' => ['value' => 100, 'type' => 'int', 'label' => 'Worst GPS accuracy accepted for clock-in (m)'],
        'attendance.absence_threshold_min' => ['value' => 20, 'type' => 'int', 'label' => 'Cumulative absence before suspected ponteng (min)'],
        'attendance.heartbeat_interval_s' => ['value' => 60, 'type' => 'int', 'label' => 'Location update interval (s)'],
        'attendance.signal_grace_min' => ['value' => 5, 'type' => 'int', 'label' => 'Silence before "signal lost" (min)'],
        'attendance.long_signal_loss_min' => ['value' => 30, 'type' => 'int', 'label' => 'Unverified time that opens a review incident (min)'],
        'attendance.roll_call_min' => ['value' => 5, 'type' => 'int', 'label' => 'Time allowed to answer a roll call (min)'],
        'attendance.ping_retention_days' => ['value' => 90, 'type' => 'int', 'label' => 'Keep raw location logs for (days)'],
        'payments.reminder_hours' => ['value' => 24, 'type' => 'int', 'label' => 'Remind finance team about pending payments every (hours)'],
    ];

    private const CACHE_KEY = 'prs.settings';

    public static function get(string $key, mixed $default = null): mixed
    {
        $all = Cache::rememberForever(self::CACHE_KEY, fn () => static::query()->pluck('value', 'key')->all());

        $definition = self::DEFAULTS[$key] ?? null;
        $raw = $all[$key] ?? null;

        if ($raw === null) {
            return $definition['value'] ?? $default;
        }

        return match ($definition['type'] ?? 'string') {
            'bool' => filter_var($raw, FILTER_VALIDATE_BOOL),
            'int' => (int) $raw,
            default => $raw,
        };
    }

    public static function int(string $key): int
    {
        return (int) static::get($key);
    }

    public static function put(string $key, mixed $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => is_bool($value) ? ($value ? '1' : '0') : (string) $value]);
        Cache::forget(self::CACHE_KEY);
    }
}
