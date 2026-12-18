<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Which channels each notification event uses. New events are added to EVENTS; admins switch
 * channels on and off in Settings without code changes.
 */
#[Fillable(['event_key', 'channel', 'enabled'])]
class NotificationSetting extends Model
{
    public const CHANNELS = ['database' => 'In-app', 'telegram' => 'Telegram', 'push' => 'Phone push'];

    /** @var array<string, array{label: string, audience: string, defaults: list<string>, topic: string}> */
    public const EVENTS = [
        'payment.submitted' => ['label' => 'New payment submission', 'audience' => 'Finance team', 'defaults' => ['database', 'telegram'], 'topic' => 'finance'],
        'payment.pending_reminder' => ['label' => 'Payments still waiting for verification', 'audience' => 'Finance team', 'defaults' => ['telegram'], 'topic' => 'finance'],
        'payment.review_reminder' => ['label' => 'Reminder to check waiting payments (sent by an admin or teacher)', 'audience' => 'Finance team', 'defaults' => ['database', 'telegram', 'push'], 'topic' => 'finance'],
        'payment.reviewed' => ['label' => 'Payment approved / rejected', 'audience' => 'Finance team', 'defaults' => ['telegram'], 'topic' => 'finance'],
        'payment.status_for_payer' => ['label' => 'Your payment was approved / rejected', 'audience' => 'The person who paid', 'defaults' => ['database', 'telegram', 'push'], 'topic' => 'my_payments'],
        'attendance.ponteng' => ['label' => 'Suspected ponteng detected', 'audience' => 'Teachers & MT', 'defaults' => ['database', 'telegram', 'push'], 'topic' => 'attendance'],
        'attendance.session_started' => ['label' => 'Punch card activated', 'audience' => 'Facilitators', 'defaults' => ['database', 'telegram', 'push'], 'topic' => 'punch'],
        'attendance.roll_call' => ['label' => 'Roll call — confirm your location', 'audience' => 'Clocked-in facilitators', 'defaults' => ['database', 'telegram', 'push'], 'topic' => 'punch'],
    ];

    /**
     * What each person can switch on or off for their own Telegram, and who it applies to.
     *
     * @var array<string, array{label: string, hint: string, permission: string}>
     */
    public const TOPICS = [
        'my_payments' => ['label' => 'My payments', 'hint' => 'When your own payment is approved or rejected', 'permission' => 'payments.submit'],
        'punch' => ['label' => 'Punch card', 'hint' => 'When the punch card opens and roll calls', 'permission' => 'attendance.punch'],
        'finance' => ['label' => 'Payment verification', 'hint' => 'New receipts to check, reminders and decisions by others — for whoever handles money', 'permission' => 'payments.verify'],
        'attendance' => ['label' => 'Attendance alerts', 'hint' => 'Suspected ponteng', 'permission' => 'attendance.monitor'],
    ];

    public static function topicFor(string $event): ?string
    {
        return self::EVENTS[$event]['topic'] ?? null;
    }

    protected function casts(): array
    {
        return ['enabled' => 'boolean'];
    }

    /**
     * @return list<string>
     */
    public static function channelsFor(string $event): array
    {
        $rows = Cache::rememberForever('prs.notification-settings', fn () => static::query()->get(['event_key', 'channel', 'enabled'])->toArray());

        $configured = array_filter($rows, fn (array $row) => $row['event_key'] === $event);

        if ($configured === []) {
            return self::EVENTS[$event]['defaults'] ?? ['database'];
        }

        return array_values(array_map(fn (array $row) => $row['channel'], array_filter($configured, fn (array $row) => (bool) $row['enabled'])));
    }

    public static function flush(): void
    {
        Cache::forget('prs.notification-settings');
    }
}
