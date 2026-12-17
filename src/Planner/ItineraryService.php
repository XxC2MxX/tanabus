<?php
declare(strict_types=1);

namespace TanaBus\Planner;

use PDO;
use TanaBus\Config;
use TanaBus\HttpException;

/**
 * Point d'entrée : transforme un départ/une arrivée (station ou position GPS)
 * en une liste d'itinéraires classés par durée.
 */
final class ItineraryService
{
    private array $cfg;
    private Planner $planner;

    public function __construct(private Network $net, ?array $cfg = null)
    {
        $this->cfg = $cfg ?? Config::get('planner');
        $this->planner = new Planner($net, $this->cfg);
    }

    public static function fromDatabase(PDO $pdo): self
    {
        return new self(Network::load($pdo, (float) Config::get('planner.transfer_walk_m')));
    }

    /**
     * @param array $from ['type'=>'station','id'=>int] ou ['type'=>'point','lat'=>float,'lon'=>float]
     * @return array{from:array,to:array,itineraries:array}
     */
    public function find(array $from, array $to, ?int $maxRides = null): array
    {
        $maxRides = max(1, min(4, $maxRides ?? (int) $this->cfg['max_rides']));
        [$sources, $fromInfo] = $this->resolve($from);
        [$targets, $toInfo] = $this->resolve($to);

        if ($from['type'] === 'station' && $to['type'] === 'station' && $from['id'] === $to['id']) {
            throw new HttpException(422, 'same_station', 'Le départ et l\'arrivée sont identiques.');
        }

        $directs = $this->planner->directs($sources, $targets);
        $transfers = $this->planner->rounds($sources, $targets, $maxRides);
        // les trajets à 1 seul bus sont déjà couverts par directs()
        $transfers = array_values(array_filter($transfers, fn($t) => $this->countRides($t['legs']) >= 2));

        $candidates = $directs;
        $bestDirect = $directs ? $directs[0]['total'] : null;
        foreach ($transfers as $t) {
            if ($bestDirect === null || $t['total'] < $bestDirect * 0.85) {
                $candidates[] = $t;
            }
        }

        $results = [];
        $seen = [];
        foreach ($candidates as $c) {
            $legs = $this->withAccessLegs($c['legs'], $fromInfo, $toInfo, $sources, $targets);
            $sig = implode('|', array_map(fn($l) => $l['type'] === 'ride' ? $l['line']['id'] . ':' . $l['from']['id'] . '>' . $l['to']['id'] : 'w' . $l['from']['id'] . '>' . $l['to']['id'], $legs));
            if (isset($seen[$sig])) {
                continue;
            }
            $seen[$sig] = true;
            $results[] = $this->summarize($legs);
        }
        usort($results, fn($a, $b) => [$a['duration_s'], $a['transfers']] <=> [$b['duration_s'], $b['transfers']]);
        $results = array_slice($results, 0, (int) $this->cfg['max_results']);

        return ['from' => $fromInfo['public'], 'to' => $toInfo['public'], 'itineraries' => $results];
    }

    /** Transforme un point de départ/arrivée en stations candidates avec le temps de marche pour les atteindre. */
    private function resolve(array $p): array
    {
        if ($p['type'] === 'station') {
            if (!isset($this->net->stations[$p['id']])) {
                throw new HttpException(404, 'station_not_found', 'Station introuvable.');
            }
            return [[$p['id'] => ['sec' => 0, 'm' => 0.0]], ['kind' => 'station', 'public' => $this->net->brief($p['id'])]];
        }
        $limit = (float) $this->cfg['access_walk_m'];
        $found = [];
        foreach ($this->net->stations as $id => $s) {
            $d = Geo::distance($p['lat'], $p['lon'], $s['lat'], $s['lon']);
            if ($d <= $limit) {
                $found[$id] = $d;
            }
        }
        if (!$found) {
            throw new HttpException(422, 'no_station_nearby', 'Aucun arrêt à moins de ' . (int) $limit . ' m de cette position.');
        }
        asort($found);
        $found = array_slice($found, 0, 5, true);
        $sets = [];
        foreach ($found as $id => $d) {
            $sets[$id] = ['sec' => $this->planner->walkSeconds($d), 'm' => $d];
        }
        $pub = ['id' => null, 'name' => 'Votre position', 'lat' => $p['lat'], 'lon' => $p['lon']];
        return [$sets, ['kind' => 'point', 'public' => $pub]];
    }

    /** Ajoute la marche entre la position GPS et la première/dernière station. */
    private function withAccessLegs(array $legs, array $fromInfo, array $toInfo, array $sources, array $targets): array
    {
        if ($fromInfo['kind'] === 'point') {
            $first = $legs[0]['from'];
            $m = $sources[$first['id']]['m'];
            array_unshift($legs, $this->pointWalk($fromInfo['public'], $first, $m));
        }
        if ($toInfo['kind'] === 'point') {
            $last = $legs[count($legs) - 1]['to'];
            $m = $targets[$last['id']]['m'];
            $legs[] = $this->pointWalk($last, $toInfo['public'], $m);
        }
        return $legs;
    }

    private function pointWalk(array $from, array $to, float $m): array
    {
        return [
            'type' => 'walk',
            'from' => $from,
            'to' => $to,
            'distance_m' => (int) round($m * $this->cfg['walk_detour_factor']),
            'duration_s' => $this->planner->walkSeconds($m),
        ];
    }

    private function countRides(array $legs): int
    {
        return count(array_filter($legs, fn($l) => $l['type'] === 'ride'));
    }

    private function summarize(array $legs): array
    {
        $dur = $walk = $ride = $wait = 0;
        $numbers = [];
        foreach ($legs as $l) {
            $dur += $l['duration_s'];
            if ($l['type'] === 'walk') {
                $walk += $l['distance_m'];
            } else {
                $ride += $l['distance_m'];
                $wait += $l['wait_s'];
                $numbers[] = $l['line']['number'];
            }
        }
        $rides = count($numbers);
        return [
            'duration_s' => $dur,
            'duration_min' => (int) ceil($dur / 60),
            'rides' => $rides,
            'transfers' => $rides - 1,
            'lines' => $numbers,
            'ride_distance_m' => $ride,
            'walk_distance_m' => $walk,
            'wait_s' => $wait,
            'legs' => $legs,
        ];
    }
}
