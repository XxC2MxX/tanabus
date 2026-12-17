<?php
declare(strict_types=1);

namespace TanaBus\Controller;

use TanaBus\Auth;
use TanaBus\Config;
use TanaBus\HttpException;
use TanaBus\Repository\UserRepository;
use TanaBus\Request;
use TanaBus\Response;

final class AuthController
{
    private UserRepository $users;

    public function __construct()
    {
        $this->users = new UserRepository();
    }

    public function csrf(): array
    {
        return ['csrf_token' => Auth::csrfToken()];
    }

    public function me(): array
    {
        return ['user' => Auth::user()];
    }

    public function register(): Response
    {
        $in = Request::json();
        $name = trim((string) ($in['name'] ?? ''));
        $email = strtolower(trim((string) ($in['email'] ?? '')));
        $password = (string) ($in['password'] ?? '');

        $errors = $this->nameEmailErrors($name, $email);
        if ($e = $this->passwordError($password)) {
            $errors['password'] = $e;
        }
        if ($errors) {
            throw new ValidationException($errors);
        }

        $id = $this->users->create($name, $email, password_hash($password, PASSWORD_DEFAULT));
        Auth::login($id);
        return Response::created(['user' => Auth::user(), 'csrf_token' => Auth::csrfToken()]);
    }

    public function login(): array
    {
        $in = Request::json();
        $email = strtolower(trim((string) ($in['email'] ?? '')));
        $password = (string) ($in['password'] ?? '');
        $ip = Request::ip();

        if ($email === '' || $password === '') {
            throw new ValidationException(['email' => 'Email et mot de passe requis.']);
        }
        $max = (int) Config::get('auth.max_attempts');
        $minutes = (int) Config::get('auth.lockout_minutes');
        if ($this->users->countRecentFailures($email, $ip, $minutes) >= $max) {
            throw new HttpException(429, 'too_many_attempts', "Trop de tentatives. Réessayez dans $minutes minutes.");
        }

        $user = $this->users->findByEmail($email);
        // on vérifie toujours un hash pour que la durée ne révèle pas si l'email existe
        static $dummy = null;
        $dummy ??= password_hash('tanabus-dummy', PASSWORD_DEFAULT);
        $ok = password_verify($password, $user['password_hash'] ?? $dummy) && $user !== null;

        if (!$ok) {
            $this->users->recordFailure($email, $ip);
            throw new HttpException(401, 'bad_credentials', 'Email ou mot de passe incorrect.');
        }
        $this->users->clearFailures($email, $ip);
        Auth::login((int) $user['id']);
        return ['user' => Auth::user(), 'csrf_token' => Auth::csrfToken()];
    }

    public function logout(): array
    {
        Auth::logout();
        return ['user' => null];
    }

    /** PATCH /auth/profile : nom et/ou email (le changement d'email exige le mot de passe actuel). */
    public function updateProfile(): array
    {
        $uid = Auth::requireUserId();
        $in = Request::json();
        $current = $this->users->findWithHash($uid);
        $name = array_key_exists('name', $in) ? trim((string) $in['name']) : $current['name'];
        $email = array_key_exists('email', $in) ? strtolower(trim((string) $in['email'])) : $current['email'];

        $errors = $this->nameEmailErrors($name, $email);
        if ($errors) {
            throw new ValidationException($errors);
        }
        if ($email !== $current['email']) {
            $this->confirmPassword($current, (string) ($in['current_password'] ?? ''));
        }
        $this->users->updateProfile($uid, $name, $email);
        return ['user' => $this->users->findPublicById($uid)];
    }

    /** POST /auth/password */
    public function changePassword(): array
    {
        $uid = Auth::requireUserId();
        $in = Request::json();
        if ($e = $this->passwordError((string) ($in['new_password'] ?? ''))) {
            throw new ValidationException(['new_password' => $e]);
        }
        $current = $this->users->findWithHash($uid);
        $this->confirmPassword($current, (string) ($in['current_password'] ?? ''));
        $this->users->updatePassword($uid, password_hash((string) $in['new_password'], PASSWORD_DEFAULT));
        Auth::login($uid); // nouvel identifiant de session et nouveau jeton CSRF
        return ['user' => Auth::user(), 'csrf_token' => Auth::csrfToken()];
    }

    /** DELETE /auth/account : supprime le compte, ses favoris et son historique. */
    public function deleteAccount(): array
    {
        $uid = Auth::requireUserId();
        $current = $this->users->findWithHash($uid);
        $this->confirmPassword($current, (string) (Request::json()['password'] ?? ''));
        $this->users->delete($uid);
        Auth::logout();
        return ['deleted' => true];
    }

    private function nameEmailErrors(string $name, string $email): array
    {
        $errors = [];
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            $errors['name'] = 'Le nom doit contenir entre 2 et 100 caractères.';
        }
        if (strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Adresse email invalide.';
        }
        return $errors;
    }

    private function passwordError(string $password): ?string
    {
        $min = (int) Config::get('auth.min_password');
        if (mb_strlen($password) < $min) {
            return "Le mot de passe doit contenir au moins $min caractères.";
        }
        return strlen($password) > 72 ? 'Le mot de passe est trop long (72 octets maximum).' : null; // limite de bcrypt
    }

    /** Vérifie le mot de passe actuel (avec la même protection anti-force brute que la connexion). */
    private function confirmPassword(array $user, string $password): void
    {
        $ip = Request::ip();
        $max = (int) Config::get('auth.max_attempts');
        $minutes = (int) Config::get('auth.lockout_minutes');
        if ($this->users->countRecentFailures($user['email'], $ip, $minutes) >= $max) {
            throw new HttpException(429, 'too_many_attempts', "Trop de tentatives. Réessayez dans $minutes minutes.");
        }
        if ($password === '') {
            throw new ValidationException(['current_password' => 'Mot de passe actuel requis.']);
        }
        if (!password_verify($password, $user['password_hash'])) {
            $this->users->recordFailure($user['email'], $ip);
            throw new HttpException(403, 'bad_password', 'Mot de passe actuel incorrect.');
        }
        $this->users->clearFailures($user['email'], $ip);
    }
}
