<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Parts of PRS can be closed for maintenance from Settings, one at a time or all at once. People
 * who open a closed part see when it should be back and what to do meanwhile. Admins (who can
 * manage settings) still get in, with a notice, so they can check their work.
 */
final class Maintenance
{
    private const KEY = 'maintenance.areas';

    /** @var array<string, array{label: string, routes: list<string>}> */
    public const AREAS = [
        'everything' => ['label' => 'The whole system', 'routes' => ['*']],
        'punch' => ['label' => 'Punch card', 'routes' => ['attendance.index', 'attendance.begin', 'attendance.clock-in', 'attendance.clock-out', 'attendance.ping', 'attendance.status', 'attendance.history']],
        'attendance' => ['label' => 'Attendance tools (monitor, alerts, sessions, locations)', 'routes' => ['attendance.monitor*', 'attendance.incidents.*', 'attendance.sessions.*', 'attendance.records.*', 'attendance.locations.*']],
        'payments' => ['label' => 'Payments', 'routes' => ['payments.index', 'payments.show', 'payments.submit', 'payments.online', 'payments.qr', 'payments.receipt']],
        'finance' => ['label' => 'Payment verification and lists', 'routes' => ['finance.*']],
        'tentative' => ['label' => 'Tentative', 'routes' => ['tentative.*']],
        'announcements' => ['label' => 'Announcements', 'routes' => ['announcements.*']],
        'members' => ['label' => 'Members', 'routes' => ['members.*']],
        'reports' => ['label' => 'Reports', 'routes' => ['reports.*']],
        'alerts' => ['label' => 'Telegram and WhatsApp alerts', 'routes' => ['telegram.show', 'telegram.code', 'telegram.topics', 'telegram.unlink', 'whatsapp.*']],
    ];

    /**
     * Never closed: signing in, settings (so maintenance can be switched off), payment callbacks
     * from the bank (a paid bill must still be recorded), webhooks and the machine pings.
     */
    private const ALWAYS_OPEN = [
        'login', 'logout', 'register', 'password.*', 'webauthn.*', 'passkeys.*', 'account.pending',
        'admin.*', 'profile.*', 'push.*', 'notifications.live', 'storage.*',
        'payments.*.callback', 'payments.*.return', 'telegram.webhook', 'cron.tick', 'ping',
    ];

    /**
     * @return array<string, array{until: ?string, message: ?string, alternative: ?string}>
     */
    public static function all(): array
    {
        $raw = Setting::get(self::KEY);
        $areas = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($areas) ? array_intersect_key($areas, self::AREAS) : [];
    }

    /**
     * The closed area covering this page, if any.
     *
     * @return array{key: string, label: string, until: ?Carbon, message: ?string, alternative: ?string}|null
     */
    public static function forRoute(?string $route): ?array
    {
        if ($route === null || Str::is(self::ALWAYS_OPEN, $route)) {
            return null;
        }

        foreach (self::all() as $key => $data) {
            if (Str::is(self::AREAS[$key]['routes'], $route)) {
                return self::describe($key, $data);
            }
        }

        return null;
    }

    /**
     * @return list<array{key: string, label: string, until: ?Carbon, message: ?string, alternative: ?string}>
     */
    public static function active(): array
    {
        $out = [];
        foreach (self::all() as $key => $data) {
            $out[] = self::describe($key, $data);
        }

        return $out;
    }

    /**
     * @param  array{until?: ?string, message?: ?string, alternative?: ?string}  $data
     */
    public static function close(string $area, array $data): void
    {
        $areas = self::all();
        $areas[$area] = [
            'until' => $data['until'] ?? null,
            'message' => $data['message'] ?? null,
            'alternative' => $data['alternative'] ?? null,
        ];
        Setting::put(self::KEY, json_encode($areas));
    }

    public static function open(string $area): void
    {
        $areas = self::all();
        unset($areas[$area]);
        $areas ? Setting::put(self::KEY, json_encode($areas)) : Setting::forget(self::KEY);
    }

    /**
     * @param  array{until?: ?string, message?: ?string, alternative?: ?string}  $data
     * @return array{key: string, label: string, until: ?Carbon, message: ?string, alternative: ?string}
     */
    private static function describe(string $key, array $data): array
    {
        $until = null;
        if (! empty($data['until'])) {
            try {
                $until = Carbon::parse($data['until'], config('app.timezone'));
            } catch (\Throwable) {
                $until = null;
            }
        }

        return [
            'key' => $key,
            'label' => self::AREAS[$key]['label'],
            'until' => $until,
            'message' => $data['message'] ?? null,
            'alternative' => $data['alternative'] ?? null,
        ];
    }
}
