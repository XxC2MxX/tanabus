<?php
declare(strict_types=1);

// Tests du moteur d'itinéraires :  php tests/planner_test.php
require __DIR__ . '/../src/bootstrap.php';

use TanaBus\Database;
use TanaBus\HttpException;
use TanaBus\Planner\ItineraryService;
use TanaBus\Planner\Network;

$fail = 0;
$ok = function (bool $cond, string $msg) use (&$fail) {
    if (!$cond) {
        $fail++;
        echo "  ECHEC : $msg\n";
    }
};

$t0 = microtime(true);
$net = Network::load(Database::pdo(), 300);
printf("Réseau chargé en %.0f ms : %d stations, %d lignes\n", (microtime(true) - $t0) * 1000, count($net->stations), count($net->lines));
$svc = new ItineraryService($net);

// 1. Pour chaque ligne, un trajet entre deux de ses stations doit proposer cette ligne (ou mieux)
$checked = 0;
foreach ($net->lines as $lid => $line) {
    $n = count($line['stops']);
    if ($n < 3) {
        continue;
    }
    $a = $line['stops'][0]['station'];
    $b = $line['stops'][$n - 1]['station'];
    if ($a === $b) {
        continue;
    }
    $res = $svc->find(['type' => 'station', 'id' => $a], ['type' => 'station', 'id' => $b]);
    $ok(count($res['itineraries']) > 0, "ligne $lid : aucun itinéraire entre ses terminus");
    $checked++;
}
echo "1. Terminus de $checked lignes : OK\n";

// 2. Invariants sur des paires aléatoires
mt_srand(42);
$ids = array_keys($net->stations);
$withRoute = $withTransfer = 0;
$t0 = microtime(true);
for ($i = 0; $i < 200; $i++) {
    $a = $ids[mt_rand(0, count($ids) - 1)];
    $b = $ids[mt_rand(0, count($ids) - 1)];
    if ($a === $b) {
        continue;
    }
    $res = $svc->find(['type' => 'station', 'id' => $a], ['type' => 'station', 'id' => $b]);
    $prevDur = -1;
    foreach ($res['itineraries'] as $it) {
        $withRoute++;
        $legs = $it['legs'];
        $ok($legs[0]['from']['id'] === $a || $legs[0]['type'] === 'walk', "$a>$b : le trajet ne part pas du départ");
        $ok($legs[count($legs) - 1]['to']['id'] === $b, "$a>$b : le trajet n'arrive pas à destination");
        $sum = 0;
        for ($k = 0; $k < count($legs); $k++) {
            $sum += $legs[$k]['duration_s'];
            if ($k > 0) {
                $ok($legs[$k - 1]['to']['id'] === $legs[$k]['from']['id'], "$a>$b : jambes non contiguës");
            }
            if ($legs[$k]['type'] === 'ride') {
                $ok($legs[$k]['stops_count'] >= 1 && $legs[$k]['ride_s'] > 0, "$a>$b : trajet de bus invalide");
                $ok(count($legs[$k]['stops']) === $legs[$k]['stops_count'] + 1, "$a>$b : nombre d'arrêts incohérent");
            }
        }
        $ok($sum === $it['duration_s'], "$a>$b : durée totale incohérente");
        $ok($it['transfers'] === $it['rides'] - 1 && $it['rides'] <= 3, "$a>$b : correspondances incohérentes");
        $ok($it['duration_s'] >= $prevDur, "$a>$b : résultats non triés");
        $prevDur = $it['duration_s'];
        if ($it['transfers'] > 0) {
            $withTransfer++;
        }
    }
}
printf("2. 200 paires aléatoires : %d itinéraires (%d avec correspondance), %.0f ms/requête\n", $withRoute, $withTransfer, (microtime(true) - $t0) * 5);

// 3. Position GPS (légèrement décalée d'une station)
$s = $net->stations[$ids[10]];
$e = $net->stations[$ids[200]];
$res = $svc->find(['type' => 'point', 'lat' => $s['lat'] + 0.0003, 'lon' => $s['lon']], ['type' => 'point', 'lat' => $e['lat'], 'lon' => $e['lon'] + 0.0003]);
if ($res['itineraries']) {
    $l = $res['itineraries'][0]['legs'];
    $ok($l[0]['type'] === 'walk' && $l[0]['from']['name'] === 'Votre position', 'marche d\'accès absente');
    $ok($l[count($l) - 1]['type'] === 'walk' && $l[count($l) - 1]['to']['name'] === 'Votre position', 'marche finale absente');
}
echo "3. Position GPS : OK\n";

// 4. Erreurs attendues
try {
    $svc->find(['type' => 'station', 'id' => $ids[0]], ['type' => 'station', 'id' => $ids[0]]);
    $ok(false, 'même station acceptée');
} catch (HttpException $e) {
    $ok($e->status === 422, 'mauvais code pour même station');
}
try {
    $svc->find(['type' => 'station', 'id' => 999999], ['type' => 'station', 'id' => $ids[0]]);
    $ok(false, 'station inconnue acceptée');
} catch (HttpException $e) {
    $ok($e->status === 404, 'mauvais code pour station inconnue');
}
try {
    $svc->find(['type' => 'point', 'lat' => 0.0, 'lon' => 0.0], ['type' => 'station', 'id' => $ids[0]]);
    $ok(false, 'position hors réseau acceptée');
} catch (HttpException $e) {
    $ok($e->status === 422, 'mauvais code pour position hors réseau');
}
echo "4. Cas d'erreur : OK\n";

echo $fail === 0 ? "\nTOUS LES TESTS PASSENT\n" : "\n$fail ÉCHEC(S)\n";
exit($fail === 0 ? 0 : 1);
