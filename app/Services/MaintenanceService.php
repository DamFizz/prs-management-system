<?php

namespace App\Services;

use App\Models\AttendanceSession;
use App\Models\LocationPing;
use App\Models\PaymentSubmission;
use App\Models\Setting;
use App\Models\TelegramLinkCode;
use App\Notifications\PaymentsPendingReminder;
use App\Services\Attendance\AttendanceService;
use App\Support\Notifier;
use Illuminate\Support\Facades\Cache;

/**
 * Periodic work: ponteng sweep for the active session, pending-payment reminders and cleanup.
 * Triggered by the cron URL in production or `php artisan schedule:work` locally.
 */
class MaintenanceService
{
    public function __construct(
        private readonly AttendanceService $attendance,
        private readonly PaymentService $payments,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function tick(): array
    {
        $result = ['swept' => false, 'reminder' => false, 'purged' => 0];

        if ($session = AttendanceSession::current()) {
            $this->attendance->sweep($session);
            $result['swept'] = true;
        }

        $result['reminder'] = $this->remindPendingPayments();

        // Unfinished online payments: ask ToyyibPay / Billplz again every 5 minutes.
        if (Cache::add('prs.online-recheck', true, now()->addMinutes(5))) {
            $result['online_paid'] = $this->payments->recheckOpen();
        }

        // Daily housekeeping.
        if (Cache::add('prs.daily-cleanup', true, now()->addDay())) {
            $result['purged'] = LocationPing::where('received_at', '<', now()->subDays(Setting::int('attendance.ping_retention_days')))->delete();
            TelegramLinkCode::where('expires_at', '<', now()->subDay())->delete();
        }

        return $result;
    }

    private function remindPendingPayments(): bool
    {
        $hours = max(1, Setting::int('payments.reminder_hours'));
        $pending = PaymentSubmission::where('status', PaymentSubmission::PENDING)->where('submitted_at', '<', now()->subHours($hours));

        if (! $pending->exists() || ! Cache::add('prs.payment-reminder', true, now()->addHours($hours))) {
            return false;
        }

        Notifier::send($this->payments->financeTeam(), new PaymentsPendingReminder($pending->count(), (float) $pending->sum('amount')));

        return true;
    }
}
