<?php

namespace App\Support;

/**
 * WhatsApp helpers. Free "click to chat" links (wa.me) open WhatsApp with the message already
 * typed — the person only taps Send. Works for one person or, with no number, any chat or group.
 */
final class WhatsApp
{
    /**
     * Malaysian numbers as WhatsApp wants them: digits with the country code ("0123456789" → "60123456789").
     */
    public static function normalize(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);

        if ($digits === '' || strlen($digits) < 9) {
            return null;
        }
        if (str_starts_with($digits, '0')) {
            $digits = '6'.$digits;          // 012… → 6012…
        } elseif (! str_starts_with($digits, '6')) {
            $digits = '60'.$digits;         // 12… → 6012…
        }

        return strlen($digits) >= 10 && strlen($digits) <= 15 ? $digits : null;
    }

    /** Link that opens WhatsApp with $text typed in: to $phone, or (no phone) to a chat/group you pick. */
    public static function chatUrl(?string $phone, string $text): string
    {
        $number = self::normalize($phone);

        return 'https://wa.me/'.($number ?? '').'?text='.rawurlencode($text);
    }
}
