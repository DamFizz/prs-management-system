<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\NotificationSetting;
use App\Models\Setting;
use App\Services\BillplzService;
use App\Services\Payments\ToyyibPayService;
use App\Services\TelegramService;
use App\Services\WebPushService;
use App\Support\Integrations;
use App\Support\Maintenance;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Minishlink\WebPush\VAPID;
use Throwable;

/**
 * Settings, kept simple: a few everyday choices, the connections to outside services (pasted in
 * here instead of the hosting dashboard), and everything else folded away under "Advanced".
 */
class SettingsController extends Controller
{
    public function index(Request $request, TelegramService $telegram, WebPushService $push, BillplzService $billplz, ToyyibPayService $toyyibpay): View
    {
        return view('admin.settings', [
            'settings' => collect(Setting::DEFAULTS)->map(fn ($def, $key) => $def + ['current' => Setting::get($key)]),
            'events' => NotificationSetting::EVENTS,
            'channels' => NotificationSetting::CHANNELS,
            'matrix' => NotificationSetting::query()->get()->groupBy('event_key')->map(fn ($rows) => $rows->pluck('enabled', 'channel')),
            'tab' => in_array($request->query('tab'), ['general', 'connections', 'maintenance', 'advanced'], true) ? $request->query('tab') : 'connections',
            'maintenance' => Maintenance::all(),
            'toyyibpay' => [
                'on' => $toyyibpay->isConfigured(),
                'sandbox' => $toyyibpay->isSandbox(),
                'payer_fee' => (bool) config('services.toyyibpay.payer_fee', true),
                'duitnow' => (bool) config('services.toyyibpay.duitnow', false),
                'qr_refused' => Setting::get(ToyyibPayService::QR_REFUSED_KEY),
                'key_hint' => Integrations::hint(config('services.toyyibpay.secret')),
                'from_server' => $toyyibpay->isConfigured() && ! Integrations::saved('toyyibpay.secret'),
            ],
            'billplz' => [
                'on' => $billplz->isConfigured(),
                'sandbox' => $billplz->isSandbox(),
                'collection' => config('services.billplz.collection_id'),
                'key_hint' => Integrations::hint(config('services.billplz.key')),
                'from_server' => $billplz->isConfigured() && ! Integrations::saved('billplz.key'),
            ],
            'telegram' => [
                'on' => $telegram->isConfigured(),
                'bot' => $telegram->botUsername(),
                'linked' => (bool) $request->user()->telegramLink,
                'from_server' => $telegram->isConfigured() && ! Integrations::saved('telegram.bot_token'),
            ],
            'mail' => [
                'on' => config('mail.default') !== 'log' && filled(config('mail.mailers.smtp.username')),
                'address' => config('mail.mailers.smtp.username'),
                'from_server' => filled(config('mail.mailers.smtp.username')) && ! Integrations::saved('mail.username'),
            ],
            'push' => ['on' => $push->isConfigured()],
            'cronUrl' => route('cron.tick', ['token' => Integrations::cronToken()]),
        ]);
    }

    /**
     * Close or reopen one part of PRS for maintenance, with when it should be back and what to do meanwhile.
     */
    public function maintenance(Request $request, string $area): RedirectResponse
    {
        abort_unless(array_key_exists($area, Maintenance::AREAS), 404);

        $data = $request->validate([
            'on' => ['nullable', 'boolean'],
            'until' => ['nullable', 'date'],
            'message' => ['nullable', 'string', 'max:300'],
            'alternative' => ['nullable', 'string', 'max:600'],
        ]);
        $label = Maintenance::AREAS[$area]['label'];

        if ($request->boolean('on')) {
            Maintenance::close($area, [
                'until' => filled($data['until'] ?? null) ? Carbon::parse($data['until'], config('app.timezone'))->format('Y-m-d H:i') : null,
                'message' => $data['message'] ?? null,
                'alternative' => $data['alternative'] ?? null,
            ]);
            AuditLog::record('maintenance_on', 'settings', "Closed for maintenance: {$label}");
            $note = "{$label} is now closed for maintenance. Admins can still open it.";
        } else {
            Maintenance::open($area);
            AuditLog::record('maintenance_off', 'settings', "Reopened after maintenance: {$label}");
            $note = "{$label} is open again.";
        }

        return redirect()->route('admin.settings.index', ['tab' => 'maintenance'])->with('success', $note);
    }

    public function update(Request $request): RedirectResponse
    {
        $rules = [];

        foreach (Setting::DEFAULTS as $key => $def) {
            $field = str_replace('.', '__', $key);
            $rules[$field] = $def['type'] === 'bool' ? ['nullable', 'boolean'] : ['nullable', 'integer', 'min:1', 'max:100000'];
        }

        $data = $request->validate($rules);
        $changes = [];

        foreach (Setting::DEFAULTS as $key => $def) {
            $field = str_replace('.', '__', $key);

            // Only the fields that were on the submitted form change.
            if (! $request->has($field)) {
                continue;
            }

            $value = $def['type'] === 'bool' ? $request->boolean($field) : (int) ($data[$field] ?? $def['value']);

            if (Setting::get($key) !== $value) {
                $changes[$key] = $value;
                Setting::put($key, $value);
            }
        }

        if ($changes) {
            AuditLog::record('settings_updated', 'settings', 'Updated system settings', $changes);
        }

        return back()->with('success', 'Saved.');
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

        return back()->with('success', 'Notification choices saved.');
    }

    /**
     * Online payment with ToyyibPay: paste the User Secret Key; PRS checks it by creating its own
     * bill category, so there is nothing else to copy.
     */
    public function toyyibpay(Request $request, ToyyibPayService $toyyibpay): RedirectResponse
    {
        $data = $request->validate([
            'secret_key' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9-]+$/'],
            'live' => ['nullable', 'boolean'],
            'payer_fee' => ['nullable', 'boolean'],
            'duitnow' => ['nullable', 'boolean'],
        ], ['secret_key.regex' => 'That does not look like a ToyyibPay User Secret Key. Copy it again from your ToyyibPay dashboard.']);

        $sandbox = ! $request->boolean('live');
        $secret = trim((string) ($data['secret_key'] ?? '')) ?: (string) config('services.toyyibpay.secret');

        if ($secret === '') {
            return back()->withInput()->withErrors(['secret_key' => 'Paste the User Secret Key from ToyyibPay.'], 'toyyibpay');
        }

        $sameAccount = $secret === config('services.toyyibpay.secret') && $sandbox === (bool) config('services.toyyibpay.sandbox', true) && filled(config('services.toyyibpay.category'));
        $category = $sameAccount ? (string) config('services.toyyibpay.category') : null;

        if (! $category) {
            $result = $toyyibpay->connect($secret, $sandbox);
            $site = $sandbox ? 'dev.toyyibpay.com' : 'toyyibpay.com';

            if (! $result['ok']) {
                return back()->withInput()->withErrors(['secret_key' => $result['error'] === 'offline'
                    ? 'ToyyibPay could not be reached. Try again in a moment.'
                    : "ToyyibPay did not accept this key on {$site}. Check you copied the User Secret Key from the same site ({$site})."], 'toyyibpay');
            }

            $category = $result['code'];
        }

        Integrations::put('toyyibpay.secret', $secret);
        Integrations::put('toyyibpay.category', $category);
        Integrations::put('toyyibpay.sandbox', $sandbox);
        Integrations::put('toyyibpay.payer_fee', $request->boolean('payer_fee'));

        // DuitNow QR: asked for on every bill while switched on. ToyyibPay's answer to a real bill is
        // what counts — if it refuses, QR switches itself off and its reply is shown here.
        $qr = $request->boolean('duitnow');
        Integrations::put('toyyibpay.duitnow', $qr);
        Setting::forget(ToyyibPayService::QR_REFUSED_KEY);
        AuditLog::record('integration_toyyibpay', 'settings', 'Connected online payment (ToyyibPay'.($sandbox ? ', test mode' : ', real money').($qr ? ', DuitNow QR' : '').')');

        return redirect()->route('admin.settings.index', ['tab' => 'connections'])->with('success', ($sandbox
            ? 'Online payment is on in test mode (no real money).'
            : 'Online payment is on.').($qr ? ' DuitNow QR will be offered next to online banking — try a payment to see it.' : ''));
    }

    public function toyyibpayOff(): RedirectResponse
    {
        Integrations::forget(['toyyibpay.secret', 'toyyibpay.category', 'toyyibpay.sandbox', 'toyyibpay.payer_fee']);
        AuditLog::record('integration_toyyibpay_off', 'settings', 'Turned off online payment (ToyyibPay)');

        return redirect()->route('admin.settings.index', ['tab' => 'connections'])->with('success', 'ToyyibPay turned off. Receipt upload still works.');
    }

    /** Online payment: paste the three Billplz values, PRS checks them with Billplz first. */
    public function billplz(Request $request, BillplzService $billplz): RedirectResponse
    {
        $data = $request->validate([
            'api_key' => ['nullable', 'string', 'max:200'],
            'collection_id' => ['required', 'string', 'max:60', 'regex:/^[A-Za-z0-9_-]+$/'],
            'x_signature' => ['nullable', 'string', 'max:200'],
            'live' => ['nullable', 'boolean'],
        ], ['collection_id.required' => 'Paste the Collection ID from Billplz.']);

        $key = trim((string) ($data['api_key'] ?? '')) ?: (string) config('services.billplz.key');
        $signature = trim((string) ($data['x_signature'] ?? '')) ?: (string) config('services.billplz.x_signature');
        $sandbox = ! $request->boolean('live');

        if ($key === '') {
            return back()->withInput()->withErrors(['api_key' => 'Paste the API Secret Key from Billplz.'], 'billplz');
        }

        $result = $billplz->check($key, $data['collection_id'], $sandbox);
        $site = $sandbox ? 'billplz-sandbox.com' : 'billplz.com';

        if ($result === 'key') {
            return back()->withInput()->withErrors(['api_key' => "Billplz did not accept this API Secret Key. Copy it again from {$site} → Settings."], 'billplz');
        }

        if ($result === 'collection') {
            return back()->withInput()->withErrors(['collection_id' => "Billplz has no collection with this ID on {$site}. Copy it from Billing → Collections."], 'billplz');
        }

        Integrations::put('billplz.key', $key);
        Integrations::put('billplz.collection_id', $data['collection_id']);
        Integrations::put('billplz.x_signature', $signature);
        Integrations::put('billplz.sandbox', $sandbox);
        AuditLog::record('integration_billplz', 'settings', 'Connected online payment (Billplz'.($sandbox ? ', test mode' : ', real money').')');

        return redirect()->route('admin.settings.index', ['tab' => 'connections'])->with('success', $result === 'offline'
            ? 'Saved, but Billplz could not be reached to double-check the keys. Try a payment to make sure.'
            : 'Online payment is on'.($sandbox ? ' in test mode (no real money).' : ' — payers can now pay with FPX / DuitNow.'));
    }

    public function billplzOff(): RedirectResponse
    {
        Integrations::forget(['billplz.key', 'billplz.collection_id', 'billplz.x_signature', 'billplz.sandbox']);
        AuditLog::record('integration_billplz_off', 'settings', 'Turned off online payment (Billplz)');

        return redirect()->route('admin.settings.index', ['tab' => 'connections'])->with('success', 'Online payment turned off. Receipt upload still works.');
    }

    /** Telegram: paste the bot token from BotFather; the rest (name, webhook) is done here. */
    public function telegram(Request $request, TelegramService $telegram): RedirectResponse
    {
        $data = $request->validate(['bot_token' => ['required', 'string', 'max:100', 'regex:/^\d{5,}:[A-Za-z0-9_-]{30,}$/']], [
            'bot_token.required' => 'Paste the token BotFather gave you.',
            'bot_token.regex' => 'That does not look like a bot token. It looks like 123456789:ABCdef… (copy the whole line from BotFather).',
        ]);

        $previous = config('services.telegram.bot_token');
        config(['services.telegram.bot_token' => trim($data['bot_token'])]);

        try {
            $me = $telegram->getMe();
        } catch (Throwable) {
            $me = [];
        }

        if (! ($me['ok'] ?? false) || blank($me['result']['username'] ?? null)) {
            config(['services.telegram.bot_token' => $previous]);

            return back()->withInput()->withErrors(['bot_token' => 'Telegram did not accept this token. Copy it again from @BotFather (/mybots → your bot → API Token).'], 'telegram');
        }

        Integrations::put('telegram.bot_token', trim($data['bot_token']));
        Integrations::put('telegram.bot_username', $me['result']['username']);

        if (blank(config('services.telegram.webhook_secret'))) {
            Integrations::put('telegram.webhook_secret', Str::random(48));
        }

        $hook = $this->connectWebhook($telegram);
        AuditLog::record('integration_telegram', 'settings', 'Connected Telegram bot @'.$me['result']['username']);

        return redirect()->route('admin.settings.index', ['tab' => 'connections'])->with($hook ? 'success' : 'error', $hook
            ? 'Telegram bot @'.$me['result']['username'].' is connected. Everyone can now link their Telegram from the Telegram page.'
            : 'Bot @'.$me['result']['username'].' saved, but Telegram could not reach this site yet. Open the live https:// site and press "Reconnect".');
    }

    public function telegramReconnect(TelegramService $telegram): RedirectResponse
    {
        if (! $telegram->isConfigured()) {
            return back()->with('error', 'Connect a bot first.');
        }

        if (blank(config('services.telegram.webhook_secret'))) {
            Integrations::put('telegram.webhook_secret', Str::random(48));
        }

        return $this->connectWebhook($telegram)
            ? back()->with('success', 'Telegram reconnected. The bot is ready.')
            : back()->with('error', 'Telegram could not reach this site. It only works on the live https:// address, not on a computer at home.');
    }

    public function telegramOff(TelegramService $telegram): RedirectResponse
    {
        try {
            $telegram->isConfigured() && $telegram->deleteWebhook();
        } catch (Throwable) {
            // already unreachable: nothing to undo
        }

        Integrations::forget(['telegram.bot_token', 'telegram.bot_username', 'telegram.webhook_secret']);
        AuditLog::record('integration_telegram_off', 'settings', 'Disconnected the Telegram bot');

        return redirect()->route('admin.settings.index', ['tab' => 'connections'])->with('success', 'Telegram bot disconnected.');
    }

    private function connectWebhook(TelegramService $telegram): bool
    {
        try {
            $result = $telegram->setWebhook(route('telegram.webhook'));
        } catch (Throwable) {
            return false;
        }

        AuditLog::record('telegram_webhook', 'telegram', 'Registered Telegram webhook', ['ok' => $result['ok'] ?? false]);

        return (bool) ($result['ok'] ?? false);
    }

    public function telegramTest(Request $request, TelegramService $telegram): RedirectResponse
    {
        $link = $request->user()->telegramLink;

        if (! $link) {
            return back()->with('error', 'Link your own Telegram first (Telegram page), then try again.');
        }

        return $telegram->sendMessage($link->chat_id, '<b>PRS TEST</b>'."\n".'Telegram notifications are working.')
            ? back()->with('success', 'Test message sent to your Telegram.')
            : back()->with('error', 'Sending failed. Try "Reconnect", or connect the bot again.');
    }

    /** Email for "Forgot password": a Gmail address and its 16-letter app password. */
    public function mail(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'address' => ['required', 'email', 'max:190'],
            'app_password' => ['required', 'string', 'max:40'],
        ], ['app_password.required' => 'Paste the 16-letter app password from your Google account.']);

        $password = preg_replace('/\s+/', '', $data['app_password']);
        $before = [config('mail.default'), config('mail.mailers.smtp.username'), config('mail.mailers.smtp.password'), config('mail.from.address')];

        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => 'smtp.gmail.com',
            'mail.mailers.smtp.port' => 587,
            'mail.mailers.smtp.username' => $data['address'],
            'mail.mailers.smtp.password' => $password,
            'mail.from.address' => $data['address'],
        ]);

        try {
            Mail::raw("Email from PRS is working. Password reset emails will be sent from {$data['address']}.", function ($message) use ($request) {
                $message->to($request->user()->email)->subject('PRS email test');
            });
        } catch (Throwable $e) {
            [$default, $user, $pass, $from] = $before;
            config(['mail.default' => $default, 'mail.mailers.smtp.username' => $user, 'mail.mailers.smtp.password' => $pass, 'mail.from.address' => $from]);
            report($e);

            return back()->withInput()->withErrors(['app_password' => 'Gmail refused to log in. Check the address, and use an App Password (not your normal Gmail password).'], 'mail');
        }

        Integrations::put('mail.username', $data['address']);
        Integrations::put('mail.password', $password);
        AuditLog::record('integration_mail', 'settings', 'Connected email (Gmail)');

        return redirect()->route('admin.settings.index', ['tab' => 'connections'])->with('success', "Email is on. A test email was sent to {$request->user()->email}.");
    }

    public function mailOff(): RedirectResponse
    {
        Integrations::forget(['mail.username', 'mail.password']);
        AuditLog::record('integration_mail_off', 'settings', 'Turned off email');

        return redirect()->route('admin.settings.index', ['tab' => 'connections'])->with('success', 'Email turned off. You can still reset passwords from Members.');
    }

    /** Phone notifications only need a key pair, which PRS can make by itself. */
    public function push(WebPushService $push): RedirectResponse
    {
        if (! $push->isConfigured()) {
            try {
                $keys = VAPID::createVapidKeys();
            } catch (Throwable $e) {
                report($e);

                return back()->with('error', 'This server could not create the notification keys.');
            }

            Integrations::put('webpush.public_key', $keys['publicKey']);
            Integrations::put('webpush.private_key', $keys['privateKey']);
            AuditLog::record('integration_push', 'settings', 'Turned on phone notifications');
        }

        return redirect()->route('admin.settings.index', ['tab' => 'connections'])->with('success', 'Phone notifications are on. Each person turns them on for their phone from the Punch Card or Profile page.');
    }

    public function cronReset(): RedirectResponse
    {
        Integrations::put('cron.token', Str::random(40));
        AuditLog::record('cron_token_reset', 'settings', 'Made a new auto-check link');

        return redirect()->route('admin.settings.index', ['tab' => 'connections'])->with('success', 'New link made. Paste it into cron-job.org again (the old one stops working).');
    }
}
