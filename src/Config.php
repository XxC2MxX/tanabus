<?php
declare(strict_types=1);

namespace TanaBus;

final class Config
{
    private static ?array $data = null;

    /** Lecture avec notation pointée : Config::get('db.host') */
    public static function get(string $path, mixed $default = null): mixed
    {
        self::$data ??= self::load();
        $value = self::$data;
        foreach (explode('.', $path) as $key) {
            if (!is_array($value) || !array_key_exists($key, $value)) {
                return $default;
            }
            $value = $value[$key];
        }
        return $value;
    }

    /** config.php + config.local.php (optionnel, ignoré par Git : mots de passe, réglages personnels). */
    private static function load(): array
    {
        $config = require __DIR__ . '/../config/config.php';
        $local = __DIR__ . '/../config/config.local.php';
        return is_file($local) ? array_replace_recursive($config, require $local) : $config;
    }
}
