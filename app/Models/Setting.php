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
        // The everyday choices (shown first). The rest is under "Advanced".
        'registration.require_approval' => ['value' => false, 'type' => 'bool', 'label' => 'New sign-ups wait for approval before they can log in', 'simple' => true],
        'attendance.require_selfie' => ['value' => true, 'type' => 'bool', 'label' => 'Take a selfie before clocking in', 'simple' => true],
        'auth.require_passkey' => ['value' => true, 'type' => 'bool', 'label' => 'Offer fingerprint / Face ID login after signing in', 'simple' => true],
        'attendance.radius_m' => ['value' => 80, 'type' => 'int', 'label' => 'How close to the hall people must be to clock in', 'unit' => 'metres', 'simple' => true],
        'attendance.absence_threshold_min' => ['value' => 20, 'type' => 'int', 'label' => 'Time away before someone is flagged as ponteng', 'unit' => 'minutes', 'simple' => true],
        'attendance.max_accuracy_m' => ['value' => 100, 'type' => 'int', 'label' => 'Weakest GPS signal accepted for clock-in', 'unit' => 'metres'],
        'attendance.heartbeat_interval_s' => ['value' => 60, 'type' => 'int', 'label' => 'How often phones send their location', 'unit' => 'seconds'],
        'attendance.signal_grace_min' => ['value' => 5, 'type' => 'int', 'label' => 'Silence before "signal lost" is shown', 'unit' => 'minutes'],
        'attendance.long_signal_loss_min' => ['value' => 30, 'type' => 'int', 'label' => 'Unverified time before an incident is opened', 'unit' => 'minutes'],
        'attendance.roll_call_min' => ['value' => 5, 'type' => 'int', 'label' => 'Time to answer a roll call', 'unit' => 'minutes'],
        'attendance.ping_retention_days' => ['value' => 90, 'type' => 'int', 'label' => 'Keep raw location logs for', 'unit' => 'days'],
        'payments.reminder_hours' => ['value' => 24, 'type' => 'int', 'label' => 'Remind the finance team about waiting payments every', 'unit' => 'hours'],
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

    public static function forget(string $key): void
    {
        static::query()->where('key', $key)->delete();
        Cache::forget(self::CACHE_KEY);
    }

    public static function put(string $key, mixed $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => is_bool($value) ? ($value ? '1' : '0') : (string) $value]);
        Cache::forget(self::CACHE_KEY);
    }
}
