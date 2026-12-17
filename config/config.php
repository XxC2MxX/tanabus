<?php
declare(strict_types=1);

// Configuration de TanaBus. Valeurs par défaut adaptées à XAMPP (root sans mot de passe).
// On peut les surcharger avec des variables d'environnement (utile pour les tests).
$env = static fn(string $k, string $d): string => getenv($k) !== false ? (string) getenv($k) : $d;

return [
    'db' => [
        'host' => $env('TANABUS_DB_HOST', '127.0.0.1'),
        'port' => $env('TANABUS_DB_PORT', '3306'),
        'name' => $env('TANABUS_DB_NAME', 'tanabus'),
        'user' => $env('TANABUS_DB_USER', 'root'),
        'pass' => $env('TANABUS_DB_PASS', ''),
    ],
    // true = affiche le détail des erreurs serveur dans les réponses (à laisser false en production)
    'debug' => $env('TANABUS_DEBUG', '0') === '1',
    'session' => [
        'name' => 'tanabus_sid',
        'lifetime' => 60 * 60 * 24 * 7, // 7 jours
    ],
    'auth' => [
        'min_password' => 8,
        'max_attempts' => 5,      // échecs de connexion autorisés...
        'lockout_minutes' => 15,  // ...pendant cette fenêtre (par email + IP)
    ],
    'planner' => [
        'bus_speed_kmh' => 14.0,    // vitesse commerciale moyenne en ville
        'detour_factor' => 1.3,     // distance routière / distance à vol d'oiseau
        'dwell_seconds' => 20,      // temps d'arrêt à chaque arrêt intermédiaire
        'wait_seconds' => 300,      // attente moyenne avant chaque bus
        'walk_speed_kmh' => 4.5,
        'walk_detour_factor' => 1.3,
        'transfer_walk_m' => 300,   // marche maximale entre deux stations pour une correspondance
        'access_walk_m' => 800,     // marche maximale depuis/vers une position GPS
        'max_rides' => 3,           // 3 bus = 2 correspondances
        'max_results' => 5,
    ],
];
