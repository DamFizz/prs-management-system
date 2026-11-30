<?php

namespace App\Support;

final class Geo
{
    /**
     * Great-circle distance in meters (Haversine), as used by Sistem Syarikat.
     */
    public static function distance(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadius = 6371000;
        $latFrom = deg2rad($lat1);
        $latTo = deg2rad($lat2);
        $latDelta = $latTo - $latFrom;
        $lngDelta = deg2rad($lng2) - deg2rad($lng1);

        $angle = 2 * asin(min(1, sqrt(sin($latDelta / 2) ** 2 + cos($latFrom) * cos($latTo) * sin($lngDelta / 2) ** 2)));

        return $angle * $earthRadius;
    }
}
