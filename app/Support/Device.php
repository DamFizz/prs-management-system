<?php

namespace App\Support;

use Illuminate\Http\Request;

final class Device
{
    /**
     * Phones and tablets (where fingerprint / Face ID is required). PCs and laptops return false.
     * Chromium browsers also send the Sec-CH-UA-Mobile client hint, which is checked first.
     */
    public static function isMobile(Request $request): bool
    {
        $hint = $request->header('Sec-CH-UA-Mobile');

        if ($hint !== null && str_contains($hint, '?1')) {
            return true;
        }

        return (bool) preg_match('/Android|iPhone|iPad|iPod|Mobile|Silk|Kindle|BlackBerry|Opera Mini|IEMobile/i', (string) $request->userAgent());
    }
}
