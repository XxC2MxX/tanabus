<?php
declare(strict_types=1);

namespace TanaBus\Controller;

use TanaBus\Request;

final class Coordinates
{
    /** Lit deux paramètres de requête (latitude, longitude) et les valide. @return array{0:float,1:float} */
    public static function parse(string $latKey, string $lonKey): array
    {
        $lat = Request::query($latKey);
        $lon = Request::query($lonKey);
        $errors = [];
        if ($lat === null || !is_numeric($lat) || abs((float) $lat) > 90) {
            $errors[$latKey] = 'Latitude invalide.';
        }
        if ($lon === null || !is_numeric($lon) || abs((float) $lon) > 180) {
            $errors[$lonKey] = 'Longitude invalide.';
        }
        if ($errors) {
            throw new ValidationException($errors);
        }
        return [(float) $lat, (float) $lon];
    }
}
