<?php
declare(strict_types=1);

namespace TanaBus\Planner;

final class Geo
{
    /** Distance à vol d'oiseau en mètres (formule de haversine). */
    public static function distance(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $r = 6371000.0;
        $p1 = deg2rad($lat1);
        $p2 = deg2rad($lat2);
        $a = sin(($p2 - $p1) / 2) ** 2 + cos($p1) * cos($p2) * sin(deg2rad($lon2 - $lon1) / 2) ** 2;
        return 2 * $r * asin(min(1.0, sqrt($a)));
    }
}
