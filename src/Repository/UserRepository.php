<?php
declare(strict_types=1);

namespace TanaBus\Repository;

use PDO;
use PDOException;
use TanaBus\Database;
use TanaBus\HttpException;

final class UserRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::pdo();
    }

    public function findByEmail(string $email): ?array
    {
        $st = $this->db->prepare('SELECT id, name, email, password_hash FROM users WHERE email = ?');
        $st->execute([$email]);
        return $st->fetch() ?: null;
    }

    public function findWithHash(int $id): ?array
    {
        $st = $this->db->prepare('SELECT id, name, email, password_hash FROM users WHERE id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    public function updateProfile(int $id, string $name, string $email): void
    {
        try {
            $this->db->prepare('UPDATE users SET name = ?, email = ? WHERE id = ?')->execute([$name, $email, $id]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new HttpException(409, 'email_taken', 'Un compte existe déjà avec cet email.');
            }
            throw $e;
        }
    }

    public function updatePassword(int $id, string $hash): void
    {
        $this->db->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$hash, $id]);
    }

    public function delete(int $id): void
    {
        $this->db->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
    }

    public function findPublicById(int $id): ?array
    {
        $st = $this->db->prepare('SELECT id, name, email, created_at FROM users WHERE id = ?');
        $st->execute([$id]);
        $u = $st->fetch();
        return $u ? ['id' => (int) $u['id'], 'name' => $u['name'], 'email' => $u['email'], 'created_at' => $u['created_at']] : null;
    }

    public function create(string $name, string $email, string $hash): int
    {
        try {
            $st = $this->db->prepare('INSERT INTO users (name, email, password_hash) VALUES (?, ?, ?)');
            $st->execute([$name, $email, $hash]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new HttpException(409, 'email_taken', 'Un compte existe déjà avec cet email.');
            }
            throw $e;
        }
        return (int) $this->db->lastInsertId();
    }

    public function countRecentFailures(string $email, string $ip, int $minutes): int
    {
        $st = $this->db->prepare('SELECT COUNT(*) FROM login_attempts WHERE email = ? AND ip = ? AND attempted_at > (NOW() - INTERVAL ' . (int) $minutes . ' MINUTE)');
        $st->execute([$email, $ip]);
        return (int) $st->fetchColumn();
    }

    public function recordFailure(string $email, string $ip): void
    {
        $this->db->prepare('INSERT INTO login_attempts (email, ip) VALUES (?, ?)')->execute([$email, $ip]);
        // ménage : on oublie les tentatives de plus d'un jour
        $this->db->exec('DELETE FROM login_attempts WHERE attempted_at < (NOW() - INTERVAL 1 DAY)');
    }

    public function clearFailures(string $email, string $ip): void
    {
        $this->db->prepare('DELETE FROM login_attempts WHERE email = ? AND ip = ?')->execute([$email, $ip]);
    }
}
