<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\NotificationSetting;
use App\Models\Setting;
use App\Services\BillplzService;
use App\Services\TelegramService;
use App\Services\WebPushService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function index(TelegramService $telegram, WebPushService $push): View
    {
        return view('admin.settings', [
            'settings' => collect(Setting::DEFAULTS)->map(fn ($def, $key) => $def + ['current' => Setting::get($key)]),
            'events' => NotificationSetting::EVENTS,
            'channels' => NotificationSetting::CHANNELS,
            'matrix' => NotificationSetting::query()->get()->groupBy('event_key')->map(fn ($rows) => $rows->pluck('enabled', 'channel')),
            'integrations' => [
                'telegram' => $telegram->isConfigured(),
                'telegram_bot' => $telegram->botUsername(),
                'telegram_secret' => filled(config('services.telegram.webhook_secret')),
                'push' => $push->isConfigured(),
                'cron' => filled(config('services.cron.token')),
                'mail' => config('mail.default') !== 'log',
                'billplz' => app(BillplzService::class)->isConfigured(),
                'billplz_sandbox' => (bool) config('services.billplz.sandbox'),
                'webhook_url' => route('telegram.webhook'),
                'cron_url' => route('cron.tick'),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $rules = [];

        foreach (Setting::DEFAULTS as $key => $def) {
            $field = str_replace('.', '__', $key);
            $rules[$field] = $def['type'] === 'bool' ? ['nullable', 'boolean'] : ['required', 'integer', 'min:1', 'max:100000'];
        }

        $data = $request->validate($rules);
        $changes = [];

        foreach (Setting::DEFAULTS as $key => $def) {
            $field = str_replace('.', '__', $key);
            $value = $def['type'] === 'bool' ? $request->boolean($field) : (int) $data[$field];

            if (Setting::get($key) !== $value) {
                $changes[$key] = $value;
                Setting::put($key, $value);
            }
        }

        if ($changes) {
            AuditLog::record('settings_updated', 'settings', 'Updated system settings', $changes);
        }

        return back()->with('success', 'Settings saved. New attendance values apply to sessions started from now on.');
    }

    public function notifications(Request $request): RedirectResponse
    {
        $enabled = $request->input('channels', []);

        foreach (array_keys(NotificationSetting::EVENTS) as $event) {
            foreach (array_keys(NotificationSetting::CHANNELS) as $channel) {
                NotificationSetting::updateOrCreate(
                    ['event_key' => $event, 'channel' => $channel],
                    ['enabled' => isset($enabled[$event][$channel])],
                );
            }
        }

        NotificationSetting::flush();
        AuditLog::record('notification_settings', 'settings', 'Updated notification channels');

        return back()->with('success', 'Notification channels saved.');
    }

    public function telegramWebhook(TelegramService $telegram): RedirectResponse
    {
        if (! $telegram->isConfigured() || blank(config('services.telegram.webhook_secret'))) {
            return back()->with('error', 'Set TELEGRAM_BOT_TOKEN and TELEGRAM_WEBHOOK_SECRET in the server environment first.');
        }

        $result = $telegram->setWebhook(route('telegram.webhook'));
        AuditLog::record('telegram_webhook', 'telegram', 'Registered Telegram webhook', ['ok' => $result['ok'] ?? false]);

        return ($result['ok'] ?? false)
            ? back()->with('success', 'Telegram webhook registered. The bot is ready.')
            : back()->with('error', 'Telegram refused the webhook: '.($result['description'] ?? 'unknown error').' (the site must be on public HTTPS).');
    }

    public function telegramTest(Request $request, TelegramService $telegram): RedirectResponse
    {
        $link = $request->user()->telegramLink;

        if (! $link) {
            return back()->with('error', 'Connect your own Telegram account first (Telegram page).');
        }

        return $telegram->sendMessage($link->chat_id, '<b>PRS TEST</b>'."\n".'Telegram notifications are working.')
            ? back()->with('success', 'Test message sent to your Telegram.')
            : back()->with('error', 'Sending failed. Check the bot token and the server log.');
    }
}
