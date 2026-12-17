<?php
declare(strict_types=1);

namespace TanaBus;

final class Request
{
    public static function method(): string
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    }

    /** Chemin de l'API sans le préfixe du dossier : /api/lines/5 -> /lines/5 */
    public static function path(): string
    {
        $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
        $path = ($base !== '' && str_starts_with($uri, $base)) ? substr($uri, strlen($base)) : $uri;
        if (str_starts_with($path, '/index.php')) {
            $path = substr($path, strlen('/index.php'));
        }
        return '/' . trim(rawurldecode($path), '/');
    }

    public static function ip(): string
    {
        return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
    }

    /** Corps JSON de la requête (tableau associatif). */
    public static function json(): array
    {
        $raw = file_get_contents('php://input', false, null, 0, 16385);
        if ($raw === false || $raw === '') {
            return [];
        }
        if (strlen($raw) > 16384) {
            throw new HttpException(413, 'payload_too_large', 'Requête trop volumineuse.');
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            throw new HttpException(400, 'invalid_json', 'Corps de requête JSON invalide.');
        }
        return $data;
    }

    public static function query(string $key, ?string $default = null): ?string
    {
        $v = $_GET[$key] ?? null;
        return is_string($v) && $v !== '' ? $v : $default;
    }

    public static function queryInt(string $key, int $default, int $min, int $max): int
    {
        $v = self::query($key);
        if ($v === null || filter_var($v, FILTER_VALIDATE_INT) === false) {
            return $default;
        }
        return max($min, min($max, (int) $v));
    }
}
