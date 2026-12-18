<?php

namespace App\Services;

use App\Support\WhatsApp;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Free WhatsApp alerts through CallMeBot (https://www.callmebot.com). Each person allows the bot
 * once from their own WhatsApp and gets a personal key; PRS then sends to that number only.
 * Text only, to single people (not groups), and meant for a small team.
 */
class WhatsAppService
{
    public const ENDPOINT = 'https://api.callmebot.com/whatsapp.php';

    /** CallMeBot's own page with its current number and the exact activation message. */
    public const SETUP_URL = 'https://www.callmebot.com/blog/free-api-whatsapp-messages/';

    /**
     * @return string|null null when sent, otherwise what went wrong
     */
    public function send(string $phone, string $apikey, string $text): ?string
    {
        $number = WhatsApp::normalize($phone);
        if (! $number) {
            return 'That phone number does not look right.';
        }

        try {
            $response = Http::timeout(15)->get(self::ENDPOINT, [
                'phone' => '+'.$number,
                'text' => mb_substr($text, 0, 1500),
                'apikey' => trim($apikey),
            ]);
        } catch (Throwable $e) {
            return 'Could not reach CallMeBot right now. Try again in a minute.';
        }

        $body = strip_tags((string) $response->body());
        if (! $response->successful() || preg_match('/\b(error|invalid|not valid|wrong)\b/i', $body)) {
            return 'CallMeBot said: '.trim(mb_substr(preg_replace('/\s+/', ' ', $body) ?: 'HTTP '.$response->status(), 0, 200));
        }

        return null;
    }
}
