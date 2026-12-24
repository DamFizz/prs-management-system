<?php

namespace App\Support;

class Greeting
{
    public static function now(): string
    {
        $hour = (int) now()->format('G');

        return match (true) {
            $hour < 12 => 'Selamat pagi',
            $hour < 14 => 'Selamat tengah hari',
            $hour < 19 => 'Selamat petang',
            default => 'Selamat malam',
        };
    }
}
