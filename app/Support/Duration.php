<?php

namespace App\Support;

/** Minutes the way people say them: 45 min, 2 h 29 min, 3 days. */
class Duration
{
    public static function minutes(int $minutes): string
    {
        if ($minutes < 60) {
            return $minutes.' min';
        }

        if ($minutes < 2880) {
            return intdiv($minutes, 60).' h'.($minutes % 60 ? ' '.($minutes % 60).' min' : '');
        }

        return intdiv($minutes, 1440).' days';
    }
}
