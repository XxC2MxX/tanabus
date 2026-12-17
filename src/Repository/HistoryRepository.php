<?php
declare(strict_types=1);

namespace TanaBus\Repository;

use PDO;
use TanaBus\Database;

/** Trajets favoris et trajets récents d'un utilisateur. */
final class HistoryRepository
{
    private const MAX_RECENT = 20;
    private const MAX_FAVORITES = 50;
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::pdo();
    }

    private function select(string $table, string $dateCol): string
    {
        return "SELECT t.id, t.departure_station_id, t.destination_station_id, t.$dateCol AS date,
                    d.name AS departure_name, d.latitude AS dep_lat, d.longitude AS dep_lon,
                    a.name AS destination_name, a.latitude AS dest_lat, a.longitude AS dest_lon
                FROM $table t
                JOIN stations d ON d.id = t.departure_station_id
                JOIN stations a ON a.id = t.destination_station_id
                WHERE t.user_id = ? ORDER BY t.$dateCol DESC, t.id DESC";
    }

    private function format(array $r, string $dateKey): array
    {
        return [
            'id' => (int) $r['id'],
            'departure' => ['id' => (int) $r['departure_station_id'], 'name' => $r['departure_name'], 'lat' => (float) $r['dep_lat'], 'lon' => (float) $r['dep_lon']],
            'destination' => ['id' => (int) $r['destination_station_id'], 'name' => $r['destination_name'], 'lat' => (float) $r['dest_lat'], 'lon' => (float) $r['dest_lon']],
            $dateKey => $r['date'],
        ];
    }

    public function favorites(int $userId): array
    {
        $st = $this->db->prepare($this->select('favorite_routes', 'created_at'));
        $st->execute([$userId]);
        return array_map(fn($r) => $this->format($r, 'created_at'), $st->fetchAll());
    }

    public function countFavorites(int $userId): int
    {
        $st = $this->db->prepare('SELECT COUNT(*) FROM favorite_routes WHERE user_id = ?');
        $st->execute([$userId]);
        return (int) $st->fetchColumn();
    }

    /** @return bool true si créé, false s'il existait déjà */
    public function addFavorite(int $userId, int $from, int $to): bool
    {
        $st = $this->db->prepare('INSERT IGNORE INTO favorite_routes (user_id, departure_station_id, destination_station_id) VALUES (?, ?, ?)');
        $st->execute([$userId, $from, $to]);
        return $st->rowCount() === 1;
    }

    public function maxFavorites(): int
    {
        return self::MAX_FAVORITES;
    }

    public function deleteFavorite(int $userId, int $id): bool
    {
        $st = $this->db->prepare('DELETE FROM favorite_routes WHERE id = ? AND user_id = ?');
        $st->execute([$id, $userId]);
        return $st->rowCount() === 1;
    }

    public function recents(int $userId): array
    {
        $st = $this->db->prepare($this->select('recent_routes', 'searched_at'));
        $st->execute([$userId]);
        return array_map(fn($r) => $this->format($r, 'searched_at'), $st->fetchAll());
    }

    public function recordRecent(int $userId, int $from, int $to): void
    {
        $this->db->prepare('INSERT INTO recent_routes (user_id, departure_station_id, destination_station_id) VALUES (?, ?, ?)
                            ON DUPLICATE KEY UPDATE searched_at = NOW()')->execute([$userId, $from, $to]);
        // on ne garde que les N plus récents
        $this->db->prepare('DELETE FROM recent_routes WHERE user_id = ? AND id NOT IN (
                                SELECT id FROM (SELECT id FROM recent_routes WHERE user_id = ? ORDER BY searched_at DESC, id DESC LIMIT ' . self::MAX_RECENT . ') keep_rows)')
            ->execute([$userId, $userId]);
    }

    public function deleteRecent(int $userId, int $id): bool
    {
        $st = $this->db->prepare('DELETE FROM recent_routes WHERE id = ? AND user_id = ?');
        $st->execute([$id, $userId]);
        return $st->rowCount() === 1;
    }

    public function clearRecents(int $userId): void
    {
        $this->db->prepare('DELETE FROM recent_routes WHERE user_id = ?')->execute([$userId]);
    }
}
