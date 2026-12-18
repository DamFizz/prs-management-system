<?php

use App\Models\AuditLog;
use App\Models\User;
use App\Services\DatabaseCopier;
use App\Services\MaintenanceService;
use App\Services\TelegramService;
use App\Support\Access;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Minishlink\WebPush\VAPID;

// On hosts with a real scheduler (`php artisan schedule:work`). Free hosting uses /cron/tick instead.
Schedule::call(fn () => app(MaintenanceService::class)->tick())->everyMinute()->name('prs-maintenance')->withoutOverlapping();

Artisan::command('prs:tick', function (MaintenanceService $maintenance) {
    $this->info(json_encode($maintenance->tick()));
})->purpose('Run the attendance sweep, payment reminders and cleanup once');

Artisan::command('prs:recover-admin', function () {
    $cfg = config('prs.admin_recovery');

    if (! $cfg['enabled']) {
        return 0;
    }

    if (blank($cfg['email']) || strlen((string) $cfg['password']) < 8) {
        $this->error('ADMIN_FORCE_RESET is on, but ADMIN_EMAIL / ADMIN_PASSWORD (8+ characters) are missing.');

        return 1;
    }

    $email = strtolower(trim($cfg['email']));
    $user = User::where('email', $email)->first();

    $user ??= new User(['name' => $cfg['name'], 'email' => $email]);
    $user->forceFill(['password' => $cfg['password'], 'must_change_password' => false, 'status' => User::STATUS_ACTIVE])->save();
    $user->syncRoles([Access::ADMIN]);

    AuditLog::record('admin_recovered', 'auth', "Admin account {$email} recovered from the server environment", null, $user->id);
    $this->warn("Admin {$email} recovered. Remove ADMIN_FORCE_RESET from the environment now.");

    return 0;
})->purpose('Emergency: reset the ADMIN_EMAIL account to ADMIN_PASSWORD when ADMIN_FORCE_RESET=true');

Artisan::command('prs:secrets', function () {
    $this->line('# Paste these into your hosting environment (Render → Environment). Keep them private.');
    $this->line('APP_KEY=base64:'.base64_encode(random_bytes(32)));
    $this->line('CRON_TOKEN='.bin2hex(random_bytes(24)));
    $this->line('TELEGRAM_WEBHOOK_SECRET='.bin2hex(random_bytes(24)));

    try {
        $keys = VAPID::createVapidKeys();
        $this->line('VAPID_PUBLIC_KEY='.$keys['publicKey']);
        $this->line('VAPID_PRIVATE_KEY='.$keys['privateKey']);
    } catch (Throwable $e) {
        $this->warn('# Could not create VAPID keys here ('.$e->getMessage().'). Run `php artisan prs:vapid` on another machine.');
    }
})->purpose('Generate every secret the production environment needs');

Artisan::command('prs:vapid', function () {
    $keys = VAPID::createVapidKeys();
    $this->line('Add these to your environment (.env / Render):');
    $this->line('VAPID_PUBLIC_KEY='.$keys['publicKey']);
    $this->line('VAPID_PRIVATE_KEY='.$keys['privateKey']);
})->purpose('Generate keys for phone push notifications');

Artisan::command('prs:telegram-webhook {url?}', function (TelegramService $telegram, ?string $url = null) {
    if (! $telegram->isConfigured()) {
        $this->error('Set TELEGRAM_BOT_TOKEN first.');

        return 1;
    }

    $target = $url ?: route('telegram.webhook');
    $this->info('Registering '.$target);
    $this->line(json_encode($telegram->setWebhook($target), JSON_PRETTY_PRINT));

    return 0;
})->purpose('Register the Telegram webhook (production, public HTTPS)');

Artisan::command('prs:telegram-poll', function (TelegramService $telegram) {
    if (! $telegram->isConfigured()) {
        $this->error('Set TELEGRAM_BOT_TOKEN first.');

        return 1;
    }

    $telegram->deleteWebhook();
    $this->info('Polling Telegram for messages (local development). Press Ctrl+C to stop.');
    $offset = 0;

    while (true) {
        foreach ($telegram->getUpdates($offset) as $update) {
            $offset = $update['update_id'] + 1;
            $telegram->handleUpdate($update);
            $this->line('Handled update '.$update['update_id']);
        }
    }
})->purpose('Receive Telegram messages without a public URL (local development only)');

/*
 * Moving to a new database (e.g. Neon → Supabase): set DB_URL to the NEW database and
 * COPY_FROM_DB_URL to the OLD one. On start-up the tables are made, then this copies every row
 * across. It only fills an empty database, so it is safe to leave on for one deploy.
 */
Artisan::command('prs:copy-old-database', function () {
    $url = (string) env('COPY_FROM_DB_URL', '');
    if ($url === '') {
        return 0; // nothing to move
    }

    try {
        $copied = app(DatabaseCopier::class)->copy(DatabaseCopier::connectionFromUrl($url), DB::connection());
        $this->info('Copied from the old database: '.array_sum($copied).' rows in '.count($copied).' tables.');
        foreach ($copied as $table => $rows) {
            $this->line("  {$table}: {$rows}");
        }
        $this->info('Done. You can now remove COPY_FROM_DB_URL in Render.');
    } catch (RuntimeException $e) {
        $this->warn('Database copy skipped: '.$e->getMessage()); // already done, or not ready

        return str_contains($e->getMessage(), 'already has accounts') ? 0 : 1;
    } catch (Throwable $e) {
        $this->error('Database copy FAILED: '.$e->getMessage());

        return 1; // the start script then skips the seeder, so the copy can simply run again
    }

    return 0;
})->purpose('Copy all data from COPY_FROM_DB_URL into the current (new, empty) database');
