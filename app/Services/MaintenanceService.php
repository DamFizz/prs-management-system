<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\LocationPing;
use App\Models\PaymentSubmission;
use App\Models\Setting;
use App\Models\StoredFile;
use App\Models\TelegramLinkCode;
use App\Notifications\PaymentsPendingReminder;
use App\Services\Attendance\AttendanceService;
use App\Support\Notifier;
use Illuminate\Support\Facades\Cache;

/**
 * Periodic work: ponteng sweep for the active session, pending-payment reminders and cleanup.
 * Triggered by the cron URL in production or `php artisan schedule:work` locally.
 *
 * The free database (Neon) sleeps after 5 idle minutes and has a monthly compute limit, so a tick
 * only touches the database when there is work: a running session, unfinished online bills, an
 * hourly reminder check and the daily cleanup. A quiet tick costs no database time at all.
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

        if (($id = AttendanceSession::runningId()) && ($session = AttendanceSession::find($id)) && $session->isActive()) {
            $this->attendance->sweep($session);
            $result['swept'] = true;
        }

        // Checking for old pending receipts once an hour is plenty.
        if (Cache::add('prs.payment-reminder-check', true, now()->addHour())) {
            $result['reminder'] = $this->remindPendingPayments();
        }

        // Unfinished online payments (paid by QR in another app, never came back): ask ToyyibPay /
        // Billplz again — every 10 minutes for new bills, hourly for older ones — but only while
        // there may be any.
        $openUntil = Cache::get(PaymentService::OPEN_CHECKOUTS_KEY);
        if ($openUntil === null || now()->getTimestamp() < $openUntil) {
            $older = Cache::add('prs.online-recheck-old', true, now()->addHour());
            if ($older || Cache::add('prs.online-recheck', true, now()->addMinutes(10))) {
                $result['online_paid'] = $this->payments->recheckOpen(withinMinutes: $older ? 3 * 24 * 60 : 120);
                Cache::forever(PaymentService::OPEN_CHECKOUTS_KEY, $this->payments->openCheckoutsUntil() ?? 0);
            }
        }

        // Daily housekeeping.
        if (Cache::add('prs.daily-cleanup', true, now()->addDay())) {
            $result['purged'] = LocationPing::where('received_at', '<', now()->subDays(Setting::int('attendance.ping_retention_days')))->delete();
            TelegramLinkCode::where('expires_at', '<', now()->subDay())->delete();
            // Clock-in selfies are kept as long as the raw location logs, then erased.
            $old = AttendanceRecord::whereNotNull('selfie_file_id')->where('clock_in_at', '<', now()->subDays(Setting::int('attendance.ping_retention_days')));
            $files = (clone $old)->pluck('selfie_file_id')->all();
            if ($files) {
                (clone $old)->update(['selfie_file_id' => null]);
                StoredFile::whereIn('id', $files)->delete();
            }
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
