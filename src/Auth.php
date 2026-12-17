<?php
declare(strict_types=1);

namespace TanaBus;

use TanaBus\Repository\UserRepository;

/** Session, utilisateur courant et jeton CSRF. */
final class Auth
{
    private static bool $started = false;
    private static ?array $user = null;

    /** Démarre la session. Avec $create=false, ne fait rien si le visiteur n'a pas de cookie de session. */
    public static function start(bool $create = true): bool
    {
        if (self::$started) {
            return true;
        }
        $name = (string) Config::get('session.name');
        if (!$create && !isset($_COOKIE[$name])) {
            return false;
        }
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        ini_set('session.use_strict_mode', '1');
        session_name($name);
        session_set_cookie_params([
            'lifetime' => (int) Config::get('session.lifetime'),
            'path' => '/',
            'secure' => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
        self::$started = true;
        return true;
    }

    public static function csrfToken(): string
    {
        self::start();
        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf'];
    }

    public static function verifyCsrf(): void
    {
        $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        $ok = self::start(false) && !empty($_SESSION['csrf']) && is_string($sent) && hash_equals($_SESSION['csrf'], $sent);
        if (!$ok) {
            throw new HttpException(403, 'csrf', 'Jeton CSRF manquant ou invalide.');
        }
    }

    public static function userId(): ?int
    {
        return self::start(false) && isset($_SESSION['uid']) ? (int) $_SESSION['uid'] : null;
    }

    public static function user(): ?array
    {
        if (self::$user === null && ($id = self::userId()) !== null) {
            self::$user = (new UserRepository())->findPublicById($id);
            if (self::$user === null) { // compte supprimé : on ferme la session
                self::logout();
            }
        }
        return self::$user;
    }

    public static function requireUserId(): int
    {
        $id = self::userId();
        if ($id === null || self::user() === null) {
            throw new HttpException(401, 'unauthenticated', 'Connexion requise.');
        }
        return $id;
    }

    public static function login(int $userId): void
    {
        self::start();
        session_regenerate_id(true); // contre la fixation de session
        $_SESSION['uid'] = $userId;
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        self::$user = null;
    }

    public static function logout(): void
    {
        if (self::start(false)) {
            $_SESSION = [];
            if (ini_get('session.use_cookies')) {
                $p = session_get_cookie_params();
                setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $p['path'], 'secure' => $p['secure'], 'httponly' => true, 'samesite' => 'Lax']);
            }
            session_destroy();
        }
        self::$user = null;
    }
}
