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

    /**
     * How far a point is outside a drawn outline (the hall's corners), in meters: 0 when inside.
     * The outline is small, so a flat local projection around the point is accurate to centimetres.
     *
     * @param  list<array{0: float, 1: float}>  $polygon  [[lat, lng], ...]
     */
    public static function outside(array $polygon, float $lat, float $lng): float
    {
        if (count($polygon) < 3) {
            return INF;
        }

        $mPerLat = 111320.0;
        $mPerLng = 111320.0 * cos(deg2rad($lat));
        $pts = array_map(fn ($p) => [((float) $p[1] - $lng) * $mPerLng, ((float) $p[0] - $lat) * $mPerLat], $polygon);

        // Ray casting from the point (now at 0,0).
        $inside = false;
        $n = count($pts);
        for ($i = 0, $j = $n - 1; $i < $n; $j = $i++) {
            [$xi, $yi] = $pts[$i];
            [$xj, $yj] = $pts[$j];
            if (($yi > 0) !== ($yj > 0) && 0 < ($xj - $xi) * (0 - $yi) / (($yj - $yi) ?: 1e-12) + $xi) {
                $inside = ! $inside;
            }
        }

        if ($inside) {
            return 0.0;
        }

        $best = INF;
        for ($i = 0, $j = $n - 1; $i < $n; $j = $i++) {
            $best = min($best, self::toSegment($pts[$j], $pts[$i]));
        }

        return $best;
    }

    /** Distance from the origin to segment a–b (flat metres). */
    private static function toSegment(array $a, array $b): float
    {
        [$ax, $ay] = $a;
        [$bx, $by] = $b;
        $dx = $bx - $ax;
        $dy = $by - $ay;
        $len = $dx * $dx + $dy * $dy;
        $t = $len > 0 ? max(0, min(1, -($ax * $dx + $ay * $dy) / $len)) : 0;

        return hypot($ax + $t * $dx, $ay + $t * $dy);
    }

    /**
     * Middle of an outline, for centring maps.
     *
     * @param  list<array{0: float, 1: float}>  $polygon
     * @return array{0: float, 1: float}
     */
    public static function centre(array $polygon): array
    {
        $lats = array_map(fn ($p) => (float) $p[0], $polygon);
        $lngs = array_map(fn ($p) => (float) $p[1], $polygon);

        return [(min($lats) + max($lats)) / 2, (min($lngs) + max($lngs)) / 2];
    }
}
