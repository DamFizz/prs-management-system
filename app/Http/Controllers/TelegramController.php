<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\NotificationSetting;
use App\Services\TelegramService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TelegramController extends Controller
{
    public function __construct(private readonly TelegramService $telegram) {}

    public function show(Request $request): View
    {
        return view('telegram.show', [
            'link' => $request->user()->telegramLink,
            'configured' => $this->telegram->isConfigured(),
            'botUsername' => $this->telegram->botUsername(),
            'code' => session('telegram_code'),
            'deepLink' => session('telegram_code') ? $this->telegram->deepLink(session('telegram_code')) : null,
            'ttl' => TelegramService::CODE_TTL_MINUTES,
            'topics' => $this->topicsFor($request),
        ]);
    }

    /**
     * Save which kinds of notification this person wants in Telegram.
     */
    public function topics(Request $request): RedirectResponse
    {
        $link = $request->user()->telegramLink;
        abort_unless($link, 404);

        $available = array_keys($this->topicsFor($request));
        $wanted = array_intersect((array) $request->input('topics', []), $available);
        $link->update(['muted_topics' => array_values(array_diff($available, $wanted)) ?: null]);

        return back()->with('success', 'Telegram preferences saved.');
    }

    /**
     * @return array<string, array{label: string, hint: string, permission: string}>
     */
    private function topicsFor(Request $request): array
    {
        return array_filter(NotificationSetting::TOPICS, fn (array $topic) => $request->user()->can($topic['permission']));
    }

    public function code(Request $request): RedirectResponse
    {
        abort_unless($this->telegram->isConfigured(), 503, 'Telegram is not configured yet.');

        $code = $this->telegram->createLinkCode($request->user());

        return redirect()->route('telegram.show')->with('telegram_code', $code);
    }

    public function unlink(Request $request): RedirectResponse
    {
        $link = $request->user()->telegramLink;

        if ($link) {
            $this->telegram->sendMessage($link->chat_id, 'This chat was disconnected from PRS Management System.');
            $link->delete();
            AuditLog::record('telegram_unlinked', 'telegram', "{$request->user()->name} disconnected Telegram");
        }

        return back()->with('success', 'Telegram disconnected.');
    }

    /**
     * Telegram calls this for every message sent to the bot. The secret header proves the
     * request really comes from Telegram (set via setWebhook's secret_token).
     */
    public function webhook(Request $request): JsonResponse
    {
        $secret = (string) config('services.telegram.webhook_secret');

        if ($secret === '' || ! hash_equals($secret, (string) $request->header('X-Telegram-Bot-Api-Secret-Token'))) {
            abort(403);
        }

        $this->telegram->handleUpdate($request->all());

        return response()->json(['ok' => true]);
    }
}
