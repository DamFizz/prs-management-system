<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\TelegramLink;
use App\Models\TelegramLinkCode;
use App\Models\User;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Telegram Bot API integration. The bot token lives only in the server environment
 * (TELEGRAM_BOT_TOKEN) and is never sent to the browser.
 */
class TelegramService
{
    public const CODE_TTL_MINUTES = 10;

    public function isConfigured(): bool
    {
        return filled(config('services.telegram.bot_token'));
    }

    public function botUsername(): ?string
    {
        return config('services.telegram.bot_username') ? ltrim((string) config('services.telegram.bot_username'), '@') : null;
    }

    public function sendMessage(string $chatId, string $html): bool
    {
        if (! $this->isConfigured()) {
            return false;
        }

        try {
            $response = $this->api('sendMessage', [
                'chat_id' => $chatId,
                'text' => $html,
                'parse_mode' => 'HTML',
                'disable_web_page_preview' => true,
            ]);

            if (! $response->successful()) {
                Log::warning('Telegram sendMessage failed', ['status' => $response->status(), 'body' => $response->json('description')]);

                // The user blocked the bot or deleted the chat: forget the link so we stop trying.
                if ($response->status() === 403) {
                    TelegramLink::where('chat_id', $chatId)->delete();
                }
            }

            return $response->successful();
        } catch (Throwable $e) {
            Log::warning('Telegram unreachable: '.$e->getMessage());

            return false;
        }
    }

    /**
     * Creates a one-time code the user sends to the bot to prove the Telegram account is theirs.
     */
    public function createLinkCode(User $user): string
    {
        $code = strtoupper(Str::random(8));

        DB::transaction(function () use ($user, $code) {
            TelegramLinkCode::where('user_id', $user->id)->whereNull('used_at')->delete();
            TelegramLinkCode::create([
                'user_id' => $user->id,
                'code_hash' => TelegramLinkCode::hash($code),
                'expires_at' => now()->addMinutes(self::CODE_TTL_MINUTES),
            ]);
        });

        return $code;
    }

    public function deepLink(string $code): ?string
    {
        return $this->botUsername() ? 'https://t.me/'.$this->botUsername().'?start='.$code : null;
    }

    /**
     * Handles one update from the webhook (or from polling during local development).
     *
     * @param  array<string, mixed>  $update
     */
    public function handleUpdate(array $update): void
    {
        $message = $update['message'] ?? null;

        if (! is_array($message) || ($message['chat']['type'] ?? null) !== 'private') {
            return; // Only private chats can be linked; group chats are ignored.
        }

        $chatId = (string) $message['chat']['id'];
        $text = trim((string) ($message['text'] ?? ''));
        $username = $message['from']['username'] ?? null;

        if (preg_match('/^\/start(?:\s+(\S+))?$/i', $text, $m)) {
            $text = $m[1] ?? '';

            if ($text === '') {
                $this->sendMessage($chatId, "Hi! This is the <b>PRS Management System</b> bot.\n\nTo connect, open PRS → <b>Telegram</b> and tap <b>Connect Telegram</b>, then send me the code shown there.");

                return;
            }
        }

        if (preg_match('/^\/stop$/i', $text)) {
            $link = TelegramLink::where('chat_id', $chatId)->first();
            $link?->delete();
            $this->sendMessage($chatId, $link ? 'Disconnected. You will no longer receive PRS notifications here.' : 'This chat is not connected to any PRS account.');

            return;
        }

        if (preg_match('/^\/status$/i', $text)) {
            $link = TelegramLink::with('user')->where('chat_id', $chatId)->first();
            $this->sendMessage($chatId, $link ? 'Connected to PRS account: <b>'.e($link->user->name).'</b>' : 'This chat is not connected to any PRS account.');

            return;
        }

        if (preg_match('/^[A-Za-z0-9]{8}$/', $text)) {
            $this->linkWithCode($chatId, $text, $username);

            return;
        }

        $this->sendMessage($chatId, 'Send the 8-character code from PRS → Telegram to connect. Commands: /status, /stop');
    }

    public function setWebhook(string $url): array
    {
        return $this->api('setWebhook', [
            'url' => $url,
            'secret_token' => (string) config('services.telegram.webhook_secret'),
            'allowed_updates' => ['message'],
            'drop_pending_updates' => true,
        ])->json() ?? [];
    }

    /**
     * @return array<string, mixed>
     */
    public function getMe(): array
    {
        return $this->api('getMe')->json() ?? [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getUpdates(int $offset, int $timeout = 25): array
    {
        return $this->api('getUpdates', ['offset' => $offset, 'timeout' => $timeout], $timeout + 5)->json('result') ?? [];
    }

    public function deleteWebhook(): void
    {
        $this->api('deleteWebhook');
    }

    private function linkWithCode(string $chatId, string $code, ?string $username): void
    {
        $linkCode = TelegramLinkCode::with('user')
            ->where('code_hash', TelegramLinkCode::hash($code))
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->first();

        if (! $linkCode || ! $linkCode->user || ! $linkCode->user->isActive() || ! $linkCode->user->can('telegram.link')) {
            $this->sendMessage($chatId, 'That code is invalid or has expired. Generate a new one in PRS → Telegram.');

            return;
        }

        $user = $linkCode->user;

        DB::transaction(function () use ($linkCode, $user, $chatId, $username) {
            $linkCode->update(['used_at' => now()]);
            TelegramLink::where('chat_id', $chatId)->where('user_id', '!=', $user->id)->delete();
            TelegramLink::updateOrCreate(['user_id' => $user->id], [
                'chat_id' => $chatId,
                'telegram_username' => $username,
                'linked_at' => now(),
            ]);
        });

        AuditLog::record('telegram_linked', 'telegram', "{$user->name} connected Telegram".($username ? " (@{$username})" : ''), null, $user->id);
        $this->sendMessage($chatId, '✅ Connected to PRS account <b>'.e($user->name).'</b>. You will receive finance notifications here. Send /stop to disconnect.');
    }

    private function api(string $method, array $payload = [], int $timeout = 10): Response
    {
        return Http::timeout($timeout)->asJson()->post('https://api.telegram.org/bot'.config('services.telegram.bot_token').'/'.$method, $payload);
    }
}
