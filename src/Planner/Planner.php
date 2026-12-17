<?php
declare(strict_types=1);

namespace TanaBus\Planner;

/**
 * Calcul d'itinéraires.
 *  - directs()  : toutes les lignes qui relient directement un départ à une arrivée.
 *  - rounds()   : algorithme par "tours" (type RAPTOR) : au tour k, on trouve le meilleur
 *                 trajet utilisant au plus k bus. Les correspondances se font au même arrêt
 *                 ou à pied entre stations proches.
 * Les sources/cibles sont des tableaux [stationId => ['sec' => secondes, 'm' => mètres]]
 * (décalage de marche quand le départ/l'arrivée est une position GPS, sinon 0).
 */
final class Planner
{
    private float $speedMps;
    private float $detour;
    private int $dwell;
    private int $wait;
    private float $walkMps;
    private float $walkDetour;

    public function __construct(private Network $net, array $cfg)
    {
        $this->speedMps = $cfg['bus_speed_kmh'] / 3.6;
        $this->detour = $cfg['detour_factor'];
        $this->dwell = (int) $cfg['dwell_seconds'];
        $this->wait = (int) $cfg['wait_seconds'];
        $this->walkMps = $cfg['walk_speed_kmh'] / 3.6;
        $this->walkDetour = $cfg['walk_detour_factor'];
    }

    public function rideSeconds(array $line, int $i, int $j): int
    {
        $m = ($line['stops'][$j]['cum'] - $line['stops'][$i]['cum']) * $this->detour;
        return (int) round($m / $this->speedMps + max(0, $j - $i - 1) * $this->dwell);
    }

    public function walkSeconds(float $straightMeters): int
    {
        return (int) round($straightMeters * $this->walkDetour / $this->walkMps);
    }

    public function waitSeconds(): int
    {
        return $this->wait;
    }

    public function rideLeg(int $lid, int $i, int $j): array
    {
        $line = $this->net->lines[$lid];
        $stops = [];
        for ($k = $i; $k <= $j; $k++) {
            $stops[] = $this->net->brief($line['stops'][$k]['station']);
        }
        $ride = $this->rideSeconds($line, $i, $j);
        return [
            'type' => 'ride',
            'line' => ['id' => $lid, 'number' => $line['number'], 'label' => $line['label'], 'direction' => $line['direction']],
            'from' => $stops[0],
            'to' => $stops[count($stops) - 1],
            'stops_count' => $j - $i,
            'distance_m' => (int) round($line['stops'][$j]['cum'] - $line['stops'][$i]['cum']),
            'wait_s' => $this->wait,
            'ride_s' => $ride,
            'duration_s' => $this->wait + $ride,
            'stops' => $stops,
        ];
    }

    public function walkLeg(int $from, int $to, float $straightMeters): array
    {
        return [
            'type' => 'walk',
            'from' => $this->net->brief($from),
            'to' => $this->net->brief($to),
            'distance_m' => (int) round($straightMeters * $this->walkDetour),
            'duration_s' => $this->walkSeconds($straightMeters),
        ];
    }

    /** Un trajet direct par ligne (le plus court si une ligne passe plusieurs fois). */
    public function directs(array $sources, array $targets): array
    {
        $out = [];
        foreach ($this->net->lines as $lid => $line) {
            $src = [];
            $dst = [];
            foreach ($line['stops'] as $idx => $s) {
                if (isset($sources[$s['station']])) {
                    $src[] = $idx;
                }
                if (isset($targets[$s['station']])) {
                    $dst[] = $idx;
                }
            }
            $best = null;
            foreach ($src as $i) {
                foreach ($dst as $j) {
                    if ($j <= $i) {
                        continue;
                    }
                    $total = $sources[$line['stops'][$i]['station']]['sec'] + $this->wait + $this->rideSeconds($line, $i, $j)
                        + $targets[$line['stops'][$j]['station']]['sec'];
                    if ($best === null || $total < $best[0]) {
                        $best = [$total, $i, $j];
                    }
                }
            }
            if ($best !== null) {
                $out[] = ['legs' => [$this->rideLeg($lid, $best[1], $best[2])], 'total' => $best[0]];
            }
        }
        usort($out, fn($a, $b) => $a['total'] <=> $b['total']);
        return $out;
    }

    /** Meilleur trajet pour 1, 2, ... $maxRides bus (on ne garde que les tours qui améliorent le temps). */
    public function rounds(array $sources, array $targets, int $maxRides): array
    {
        $INF = PHP_INT_MAX;
        $best = [];
        $arr = [0 => []];
        $par = [0 => []];
        $marked = [];

        foreach ($sources as $s => $o) {
            $arr[0][$s] = $o['sec'];
            $par[0][$s] = null;
            $best[$s] = $o['sec'];
            $marked[$s] = true;
        }
        // marche initiale vers des stations voisines
        foreach ($sources as $s => $o) {
            foreach ($this->net->walk[$s] ?? [] as [$q, $m]) {
                $t = $o['sec'] + $this->walkSeconds($m);
                if ($t < ($best[$q] ?? $INF)) {
                    $best[$q] = $t;
                    $arr[0][$q] = $t;
                    $par[0][$q] = ['walk', $s, $m, null];
                    $marked[$q] = true;
                }
            }
        }

        for ($k = 1; $k <= $maxRides; $k++) {
            $arr[$k] = $arr[$k - 1];
            $par[$k] = $par[$k - 1];

            // lignes à parcourir : pour chacune, le premier arrêt marqué
            $queue = [];
            foreach ($marked as $p => $_) {
                foreach ($this->net->linesAt[$p] ?? [] as [$lid, $idx]) {
                    if (!isset($queue[$lid]) || $idx < $queue[$lid]) {
                        $queue[$lid] = $idx;
                    }
                }
            }

            $newMarked = [];
            foreach ($queue as $lid => $startIdx) {
                $line = $this->net->lines[$lid];
                $n = count($line['stops']);
                $boardIdx = null;
                $boardTime = 0;
                for ($i = $startIdx; $i < $n; $i++) {
                    $s = $line['stops'][$i]['station'];
                    $cur = $INF;
                    if ($boardIdx !== null) {
                        $cur = $boardTime + $this->rideSeconds($line, $boardIdx, $i);
                        if ($cur < ($best[$s] ?? $INF)) {
                            $best[$s] = $cur;
                            $arr[$k][$s] = $cur;
                            $par[$k][$s] = ['ride', $lid, $boardIdx, $i, $k];
                            $newMarked[$s] = true;
                        }
                    }
                    if (isset($arr[$k - 1][$s])) {
                        $cand = $arr[$k - 1][$s] + $this->wait;
                        if ($cand < $cur) {
                            $boardIdx = $i;
                            $boardTime = $cand;
                        }
                    }
                }
            }

            // correspondances à pied depuis les stations atteintes ce tour-ci
            $snap = [];
            foreach ($newMarked as $p => $_) {
                $snap[$p] = [$arr[$k][$p], $par[$k][$p]];
            }
            foreach ($snap as $p => [$tp, $rec]) {
                foreach ($this->net->walk[$p] ?? [] as [$q, $m]) {
                    $t = $tp + $this->walkSeconds($m);
                    if ($t < ($best[$q] ?? $INF)) {
                        $best[$q] = $t;
                        $arr[$k][$q] = $t;
                        $par[$k][$q] = ['walk', $p, $m, $rec];
                        $newMarked[$q] = true;
                    }
                }
            }
            $marked = $newMarked;
        }

        $out = [];
        $prev = $INF;
        for ($k = 1; $k <= $maxRides; $k++) {
            $bestT = null;
            $bestTotal = $INF;
            foreach ($targets as $t => $o) {
                if (isset($arr[$k][$t]) && $arr[$k][$t] + $o['sec'] < $bestTotal) {
                    $bestTotal = $arr[$k][$t] + $o['sec'];
                    $bestT = $t;
                }
            }
            if ($bestT === null || $bestTotal >= $prev) {
                continue;
            }
            $prev = $bestTotal;
            $legs = $this->reconstruct($par, $k, $bestT);
            if ($legs) {
                $out[] = ['legs' => $legs, 'total' => $bestTotal];
            }
        }
        return $out;
    }

    private function reconstruct(array $par, int $k, int $target): array
    {
        $legs = [];
        $station = $target;
        $rec = $par[$k][$target] ?? null;
        while ($rec !== null) {
            if ($rec[0] === 'ride') {
                [, $lid, $bi, $ai, $r] = $rec;
                array_unshift($legs, $this->rideLeg($lid, $bi, $ai));
                $station = $this->net->lines[$lid]['stops'][$bi]['station'];
                $rec = $par[$r - 1][$station] ?? null;
            } else {
                [, $p, $m, $parent] = $rec;
                array_unshift($legs, $this->walkLeg($p, $station, $m));
                $station = $p;
                $rec = $parent;
            }
        }
        return $legs;
    }
}
