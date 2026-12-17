<?php
declare(strict_types=1);

namespace TanaBus\Repository;

use PDO;
use TanaBus\Database;

final class StationRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::pdo();
    }

    private const LINES_SQL = "(SELECT GROUP_CONCAT(DISTINCT l.line_number ORDER BY l.line_number SEPARATOR ',')
        FROM bus_stops b JOIN line_stops ls ON ls.stop_id = b.id JOIN bus_lines l ON l.id = ls.line_id
        WHERE b.station_id = s.id)";

    /** Recherche par nom (insensible à la casse et aux accents). Sans texte : stations les plus desservies. */
    public function search(string $q, int $limit): array
    {
        if ($q === '') {
            $sql = 'SELECT s.id, s.name, s.latitude, s.longitude, ' . self::LINES_SQL . ' AS line_numbers
                    FROM stations s ORDER BY (SELECT COUNT(DISTINCT ls.line_id) FROM bus_stops b JOIN line_stops ls ON ls.stop_id = b.id WHERE b.station_id = s.id) DESC, s.name LIMIT ?';
            $st = $this->db->prepare($sql);
            $st->bindValue(1, $limit, PDO::PARAM_INT);
        } else {
            $esc = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q);
            $sql = 'SELECT s.id, s.name, s.latitude, s.longitude, ' . self::LINES_SQL . " AS line_numbers
                    FROM stations s WHERE s.name LIKE ? ESCAPE '\\\\'
                    ORDER BY (s.name LIKE ? ESCAPE '\\\\') DESC, s.name LIMIT ?";
            $st = $this->db->prepare($sql);
            $st->bindValue(1, '%' . $esc . '%');
            $st->bindValue(2, $esc . '%');
            $st->bindValue(3, $limit, PDO::PARAM_INT);
        }
        $st->execute();
        return array_map([$this, 'format'], $st->fetchAll());
    }

    public function find(int $id): ?array
    {
        $st = $this->db->prepare('SELECT s.id, s.name, s.latitude, s.longitude, ' . self::LINES_SQL . ' AS line_numbers FROM stations s WHERE s.id = ?');
        $st->execute([$id]);
        $r = $st->fetch();
        return $r ? $this->format($r) : null;
    }

    public function exists(int $id): bool
    {
        $st = $this->db->prepare('SELECT 1 FROM stations WHERE id = ?');
        $st->execute([$id]);
        return (bool) $st->fetchColumn();
    }

    /** Lignes (variantes aller/retour) qui passent par la station. */
    public function linesOf(int $id): array
    {
        $st = $this->db->prepare('SELECT DISTINCT l.id, l.line_number, l.label, l.direction
            FROM bus_stops b JOIN line_stops ls ON ls.stop_id = b.id JOIN bus_lines l ON l.id = ls.line_id
            WHERE b.station_id = ? ORDER BY CAST(l.line_number AS UNSIGNED), l.line_number, l.direction');
        $st->execute([$id]);
        return array_map(fn($r) => ['id' => (int) $r['id'], 'number' => $r['line_number'], 'label' => $r['label'], 'direction' => $r['direction']], $st->fetchAll());
    }

    public function nearby(float $lat, float $lon, int $radiusM, int $limit): array
    {
        $dLat = $radiusM / 110574;
        $dLon = $radiusM / (111320 * max(0.2, cos(deg2rad($lat))));
        $sql = 'SELECT s.id, s.name, s.latitude, s.longitude, ' . self::LINES_SQL . ' AS line_numbers,
                6371000 * 2 * ASIN(SQRT(POW(SIN(RADIANS(s.latitude - ?) / 2), 2) + COS(RADIANS(?)) * COS(RADIANS(s.latitude)) * POW(SIN(RADIANS(s.longitude - ?) / 2), 2))) AS distance_m
                FROM stations s WHERE s.latitude BETWEEN ? AND ? AND s.longitude BETWEEN ? AND ?
                HAVING distance_m <= ? ORDER BY distance_m LIMIT ?';
        $st = $this->db->prepare($sql);
        $i = 1;
        foreach ([$lat, $lat, $lon, $lat - $dLat, $lat + $dLat, $lon - $dLon, $lon + $dLon, $radiusM] as $v) {
            $st->bindValue($i++, (string) $v);
        }
        $st->bindValue($i, $limit, PDO::PARAM_INT);
        $st->execute();
        return array_map(function ($r) {
            $s = $this->format($r);
            $s['distance_m'] = (int) round((float) $r['distance_m']);
            return $s;
        }, $st->fetchAll());
    }

    private function format(array $r): array
    {
        return [
            'id' => (int) $r['id'],
            'name' => $r['name'],
            'lat' => (float) $r['latitude'],
            'lon' => (float) $r['longitude'],
            'lines' => $r['line_numbers'] === null || $r['line_numbers'] === '' ? [] : explode(',', $r['line_numbers']),
        ];
    }
}
