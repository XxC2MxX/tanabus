<?php
declare(strict_types=1);

namespace TanaBus\Repository;

use PDO;
use TanaBus\Database;

final class LineRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::pdo();
    }

    public function all(?string $q): array
    {
        $sql = 'SELECT l.id, l.line_number, l.label, l.operator, l.origin, l.destination, l.direction, COUNT(ls.id) AS stops_count
                FROM bus_lines l LEFT JOIN line_stops ls ON ls.line_id = l.id';
        $params = [];
        if ($q !== null) {
            $esc = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q);
            $sql .= " WHERE l.line_number LIKE ? ESCAPE '\\\\' OR l.label LIKE ? ESCAPE '\\\\'";
            $params = [$esc . '%', '%' . $esc . '%'];
        }
        $sql .= ' GROUP BY l.id ORDER BY CAST(l.line_number AS UNSIGNED), l.line_number, l.direction, l.id';
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return array_map(fn($r) => [
            'id' => (int) $r['id'],
            'number' => $r['line_number'],
            'label' => $r['label'],
            'operator' => $r['operator'],
            'origin' => $r['origin'],
            'destination' => $r['destination'],
            'direction' => $r['direction'],
            'stops_count' => (int) $r['stops_count'],
        ], $st->fetchAll());
    }

    /** Ligne + arrêts ordonnés (avec coordonnées) + tracé pour la carte. */
    public function find(int $id): ?array
    {
        $st = $this->db->prepare('SELECT id, line_number, label, operator, origin, destination, direction FROM bus_lines WHERE id = ?');
        $st->execute([$id]);
        $l = $st->fetch();
        if (!$l) {
            return null;
        }
        $st = $this->db->prepare('SELECT ls.stop_order, ls.distance_m, b.id AS stop_id, b.latitude, b.longitude, s.id AS station_id, s.name
            FROM line_stops ls JOIN bus_stops b ON b.id = ls.stop_id JOIN stations s ON s.id = b.station_id
            WHERE ls.line_id = ? ORDER BY ls.stop_order');
        $st->execute([$id]);
        $stops = [];
        $total = 0;
        foreach ($st->fetchAll() as $r) {
            $total += (int) $r['distance_m'];
            $stops[] = [
                'order' => (int) $r['stop_order'],
                'stop_id' => (int) $r['stop_id'],
                'station_id' => (int) $r['station_id'],
                'name' => $r['name'],
                'lat' => (float) $r['latitude'],
                'lon' => (float) $r['longitude'],
                'distance_from_start_m' => $total,
            ];
        }
        return [
            'id' => (int) $l['id'],
            'number' => $l['line_number'],
            'label' => $l['label'],
            'operator' => $l['operator'],
            'origin' => $l['origin'],
            'destination' => $l['destination'],
            'direction' => $l['direction'],
            'stops_count' => count($stops),
            'total_distance_m' => $total,
            'stops' => $stops,
            'path' => array_map(fn($s) => [$s['lat'], $s['lon']], $stops),
        ];
    }
}
