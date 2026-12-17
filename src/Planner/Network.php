<?php
declare(strict_types=1);

namespace TanaBus\Planner;

use PDO;

/** Le réseau en mémoire : stations, lignes (suite ordonnée de stations) et marches possibles. */
final class Network
{
    /** @var array<int,array{id:int,name:string,lat:float,lon:float}> */
    public array $stations = [];
    /** @var array<int,array{id:int,number:string,label:string,direction:string,stops:array}> stops = [station, stop, cum] */
    public array $lines = [];
    /** @var array<int,array<int,array{0:int,1:int}>> station => [[ligne, index], ...] */
    public array $linesAt = [];
    /** @var array<int,array<int,array{0:int,1:float}>> station => [[station voisine, mètres], ...] */
    public array $walk = [];

    public static function load(PDO $pdo, float $walkLimitM): self
    {
        $n = new self();

        foreach ($pdo->query('SELECT id, name, latitude, longitude FROM stations') as $r) {
            $id = (int) $r['id'];
            $n->stations[$id] = ['id' => $id, 'name' => $r['name'], 'lat' => (float) $r['latitude'], 'lon' => (float) $r['longitude']];
        }
        foreach ($pdo->query('SELECT id, line_number, label, direction FROM bus_lines') as $r) {
            $id = (int) $r['id'];
            $n->lines[$id] = ['id' => $id, 'number' => $r['line_number'], 'label' => $r['label'], 'direction' => $r['direction'], 'stops' => []];
        }

        $cum = [];
        $rows = $pdo->query('SELECT ls.line_id, ls.stop_id, ls.distance_m, b.station_id
                             FROM line_stops ls JOIN bus_stops b ON b.id = ls.stop_id
                             ORDER BY ls.line_id, ls.stop_order');
        foreach ($rows as $r) {
            $lid = (int) $r['line_id'];
            $cum[$lid] = ($cum[$lid] ?? 0) + (int) $r['distance_m'];
            $n->lines[$lid]['stops'][] = ['station' => (int) $r['station_id'], 'stop' => (int) $r['stop_id'], 'cum' => $cum[$lid]];
        }
        foreach ($n->lines as $lid => $line) {
            foreach ($line['stops'] as $idx => $s) {
                $n->linesAt[$s['station']][] = [$lid, $idx];
            }
        }

        // Marches possibles entre stations proches (correspondances à pied)
        $ids = array_keys($n->stations);
        $dLat = $walkLimitM / 110574;
        foreach ($ids as $a) {
            $sa = $n->stations[$a];
            foreach ($ids as $b) {
                if ($a === $b) {
                    continue;
                }
                $sb = $n->stations[$b];
                if (abs($sa['lat'] - $sb['lat']) > $dLat) {
                    continue;
                }
                $d = Geo::distance($sa['lat'], $sa['lon'], $sb['lat'], $sb['lon']);
                if ($d <= $walkLimitM) {
                    $n->walk[$a][] = [$b, $d];
                }
            }
        }
        return $n;
    }

    public function brief(int $stationId): array
    {
        $s = $this->stations[$stationId];
        return ['id' => $s['id'], 'name' => $s['name'], 'lat' => $s['lat'], 'lon' => $s['lon']];
    }
}
