<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Throwable;

/**
 * Keys for outside services (Billplz, Telegram, Gmail, push, cron) set up from the Settings page
 * instead of the hosting dashboard. Saved in the database (secrets encrypted with APP_KEY) and laid
 * over the config on every request, so a value saved on the website wins over the server
 * environment, and an empty one falls back to it.
 */
final class Integrations
{
    /** @var array<string, array{config: string, secret?: bool, bool?: bool}> */
    public const KEYS = [
        'billplz.key' => ['config' => 'services.billplz.key', 'secret' => true],
        'billplz.collection_id' => ['config' => 'services.billplz.collection_id'],
        'billplz.x_signature' => ['config' => 'services.billplz.x_signature', 'secret' => true],
        'billplz.sandbox' => ['config' => 'services.billplz.sandbox', 'bool' => true],
        'toyyibpay.secret' => ['config' => 'services.toyyibpay.secret', 'secret' => true],
        'toyyibpay.category' => ['config' => 'services.toyyibpay.category'],
        'toyyibpay.sandbox' => ['config' => 'services.toyyibpay.sandbox', 'bool' => true],
        'toyyibpay.payer_fee' => ['config' => 'services.toyyibpay.payer_fee', 'bool' => true],
        'toyyibpay.duitnow' => ['config' => 'services.toyyibpay.duitnow', 'bool' => true],
        'telegram.bot_token' => ['config' => 'services.telegram.bot_token', 'secret' => true],
        'telegram.bot_username' => ['config' => 'services.telegram.bot_username'],
        'telegram.webhook_secret' => ['config' => 'services.telegram.webhook_secret', 'secret' => true],
        'mail.username' => ['config' => 'mail.mailers.smtp.username'],
        'mail.password' => ['config' => 'mail.mailers.smtp.password', 'secret' => true],
        'cron.token' => ['config' => 'services.cron.token', 'secret' => true],
        'webpush.public_key' => ['config' => 'services.webpush.public_key'],
        'webpush.private_key' => ['config' => 'services.webpush.private_key', 'secret' => true],
    ];

    private const PREFIX = 'int.';

    /** Lay the saved values over the config. Never fails: a missing table just means "nothing saved". */
    public static function apply(): void
    {
        // Never bake website values into a cached config file.
        if (app()->runningConsoleCommand('config:cache')) {
            return;
        }

        try {
            foreach (array_keys(self::KEYS) as $key) {
                $value = self::get($key);

                if ($value !== null) {
                    config([self::KEYS[$key]['config'] => $value]);
                }
            }

            // A Gmail address saved on the website switches email on with Gmail's SMTP server.
            if (self::get('mail.username') && self::get('mail.password')) {
                config([
                    'mail.default' => 'smtp',
                    'mail.mailers.smtp.host' => 'smtp.gmail.com',
                    'mail.mailers.smtp.port' => 587,
                    'mail.from.address' => self::get('mail.username'),
                ]);
            }
        } catch (Throwable) {
            // Database not ready yet (first deploy, build step): the environment values apply.
        }
    }

    public static function get(string $key): mixed
    {
        $raw = Setting::get(self::PREFIX.$key);

        if ($raw === null || $raw === '') {
            return null;
        }

        if (self::KEYS[$key]['secret'] ?? false) {
            try {
                return Crypt::decryptString((string) $raw);
            } catch (Throwable) {
                return null; // APP_KEY changed: treat as not set
            }
        }

        if (self::KEYS[$key]['bool'] ?? false) {
            return filter_var($raw, FILTER_VALIDATE_BOOL);
        }

        return $raw;
    }

    /** True when the value comes from the website (so it can be changed or removed there). */
    public static function saved(string $key): bool
    {
        return self::get($key) !== null;
    }

    public static function put(string $key, mixed $value): void
    {
        if ($value === null || $value === '') {
            Setting::forget(self::PREFIX.$key);
        } elseif (self::KEYS[$key]['secret'] ?? false) {
            Setting::put(self::PREFIX.$key, Crypt::encryptString((string) $value));
        } else {
            Setting::put(self::PREFIX.$key, is_bool($value) ? $value : (string) $value);
        }

        if ($value !== null && $value !== '') {
            config([self::KEYS[$key]['config'] => $value]);
        }
    }

    /**
     * @param  list<string>  $keys
     */
    public static function forget(array $keys): void
    {
        foreach ($keys as $key) {
            Setting::forget(self::PREFIX.$key);
        }
    }

    /** The cron token, created the first time someone needs it. */
    public static function cronToken(): string
    {
        $token = (string) config('services.cron.token');

        if ($token === '') {
            $token = Str::random(40);
            self::put('cron.token', $token);
        }

        return $token;
    }

    /** "abcd••••wxyz" so people can recognise a saved key without seeing it. */
    public static function hint(?string $value): ?string
    {
        if (! $value) {
            return null;
        }

        return strlen($value) <= 8 ? str_repeat('•', 6) : substr($value, 0, 4).'••••'.substr($value, -4);
    }
}
