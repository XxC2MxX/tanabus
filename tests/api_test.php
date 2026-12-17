<?php
declare(strict_types=1);

// Tests de l'API HTTP. Lancer d'abord le serveur :  php -S localhost:8000 -t public tests/router.php
// puis :  php tests/api_test.php [http://localhost:8000/api]
require __DIR__ . '/../src/bootstrap.php';

use TanaBus\Database;

$base = rtrim($argv[1] ?? 'http://localhost:8000/api', '/');
$fail = 0;
$jars = [];

function call(string $method, string $path, ?array $body = null, string $jar = 'a', ?string $csrf = null): array
{
    global $base, $jars;
    $jars[$jar] ??= tempnam(sys_get_temp_dir(), 'tbjar');
    $ch = curl_init($base . $path);
    $headers = ['Accept: application/json'];
    if ($csrf !== null) {
        $headers[] = 'X-CSRF-Token: ' . $csrf;
    }
    if ($body !== null) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $headers,
        CURLOPT_COOKIEJAR => $jars[$jar], CURLOPT_COOKIEFILE => $jars[$jar],
    ]);
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    return [$status, json_decode((string) $raw, true) ?? ['raw' => $raw]];
}

function check(bool $cond, string $msg): void
{
    global $fail;
    echo ($cond ? '  ok     ' : '  ECHEC  ') . $msg . "\n";
    $fail += $cond ? 0 : 1;
}

$email = 'test_' . bin2hex(random_bytes(4)) . '@tanabus.test';

echo "Catalogue\n";
[$s, $r] = call('GET', '/health');
check($s === 200 && $r['data']['status'] === 'ok', 'GET /health');
[$s, $r] = call('GET', '/stations?q=ana&limit=5');
check($s === 200 && count($r['data']) > 0 && count($r['data']) <= 5, 'recherche de stations "ana"');
$stationA = $r['data'][0]['id'];
[$s, $r] = call('GET', '/stations?q=arret');
check($s === 200 && count($r['data']) > 0, 'recherche insensible aux accents ("arret" trouve "Arrêt")');
[$s, $r] = call('GET', "/stations?q=" . urlencode("' OR 1=1 --"));
check($s === 200 && $r['data'] === [], 'tentative d\'injection SQL : aucun résultat, aucune erreur');
[$s, $r] = call('GET', '/stations');
check($s === 200 && count($r['data']) === 10, 'stations les plus desservies par défaut');
[$s, $r] = call('GET', '/lines');
check($s === 200 && count($r['data']) > 50, 'liste des lignes');
$lineId = $r['data'][0]['id'];
[$s, $r] = call('GET', "/lines/$lineId");
check($s === 200 && count($r['data']['stops']) === count($r['data']['path']) && $r['data']['stops'][0]['order'] === 1, 'détail d\'une ligne (arrêts ordonnés + tracé)');
[$s] = call('GET', '/lines/999999999');
check($s === 404, 'ligne inconnue -> 404');
[$s, $r] = call('GET', "/stations/$stationA");
check($s === 200 && count($r['data']['line_variants']) > 0, 'détail d\'une station avec ses lignes');
[$s, $r] = call('GET', '/stations/nearby?lat=-18.91&lon=47.525&radius=500');
check($s === 200 && count($r['data']) > 0 && $r['data'][0]['distance_m'] <= 500, 'stations proches d\'une position');
[$s, $r] = call('GET', '/stations/nearby?lat=abc&lon=47');
check($s === 422 && isset($r['error']['fields']['lat']), 'latitude invalide -> 422');

echo "Itinéraires\n";
[$s, $r] = call('GET', '/lines');
$stationB = null;
[, $d] = call('GET', "/lines/{$r['data'][0]['id']}");
$stationA = $d['data']['stops'][0]['station_id'];
$stationB = $d['data']['stops'][count($d['data']['stops']) - 1]['station_id'];
[$s, $r] = call('GET', "/itinerary?from=$stationA&to=$stationB");
check($s === 200 && count($r['data']['itineraries']) > 0, 'itinéraire entre les terminus d\'une ligne');
[$s, $r] = call('GET', "/itinerary?from=$stationA&to=$stationA");
check($s === 422, 'même départ et arrivée -> 422');
[$s] = call('GET', '/itinerary?from=1');
check($s === 422, 'paramètre manquant -> 422');
[$s] = call('GET', '/itinerary?from=999999&to=1');
check($s === 404, 'station inconnue -> 404');
[$s, $r] = call('GET', '/itinerary?from_lat=-18.91&from_lon=47.525&to=' . $stationB);
check($s === 200, 'départ depuis une position GPS');

echo "Compte et sécurité\n";
[$s, $r] = call('POST', '/auth/register', ['name' => 'Test', 'email' => $email, 'password' => 'motdepasse1']);
check($s === 403, 'inscription sans jeton CSRF refusée');
[$s, $r] = call('GET', '/auth/csrf');
$csrf = $r['data']['csrf_token'];
[$s, $r] = call('POST', '/auth/register', ['name' => 'T', 'email' => 'pas-un-email', 'password' => 'court'], 'a', $csrf);
check($s === 422 && count($r['error']['fields']) === 3, 'inscription invalide -> 422 avec 3 erreurs de champ');
[$s, $r] = call('POST', '/auth/register', ['name' => 'Test', 'email' => $email, 'password' => 'motdepasse1'], 'a', $csrf);
check($s === 201 && $r['data']['user']['email'] === $email, 'inscription valide -> 201');
$csrf = $r['data']['csrf_token'];
check(!isset($r['data']['user']['password_hash']), 'le hash du mot de passe n\'est jamais renvoyé');
[$s, $r] = call('POST', '/auth/register', ['name' => 'Test', 'email' => $email, 'password' => 'motdepasse1'], 'b', call('GET', '/auth/csrf', null, 'b')[1]['data']['csrf_token']);
check($s === 409, 'email déjà utilisé -> 409');
[$s, $r] = call('GET', '/auth/me');
check($s === 200 && $r['data']['user']['email'] === $email, 'GET /auth/me connecté');

echo "Favoris et récents\n";
[$s] = call('GET', '/favorites', null, 'c');
check($s === 401, 'favoris sans connexion -> 401');
[$s] = call('POST', '/favorites', ['departure_station_id' => $stationA, 'destination_station_id' => $stationB]);
check($s === 403, 'ajout de favori sans CSRF refusé');
[$s, $r] = call('POST', '/favorites', ['departure_station_id' => $stationA, 'destination_station_id' => $stationB], 'a', $csrf);
check($s === 201, 'ajout d\'un favori -> 201');
$favId = $r['data']['id'];
[$s] = call('POST', '/favorites', ['departure_station_id' => $stationA, 'destination_station_id' => $stationB], 'a', $csrf);
check($s === 200, 'même favori ajouté deux fois : pas de doublon');
[$s, $r] = call('GET', '/favorites');
check($s === 200 && count($r['data']) === 1, 'liste des favoris (1)');
[$s] = call('POST', '/favorites', ['departure_station_id' => 999999, 'destination_station_id' => $stationB], 'a', $csrf);
check($s === 404, 'favori avec station inconnue -> 404');
[$s] = call('POST', '/favorites', ['departure_station_id' => "1 OR 1=1", 'destination_station_id' => $stationB], 'a', $csrf);
check($s === 422, 'identifiant non numérique -> 422');
call('GET', "/itinerary?from=$stationA&to=$stationB");
[$s, $r] = call('GET', '/recent');
check($s === 200 && count($r['data']) === 1, 'la recherche est enregistrée dans les trajets récents');
call('GET', "/itinerary?from=$stationA&to=$stationB");
[, $r] = call('GET', '/recent');
check(count($r['data']) === 1, 'même recherche répétée : pas de doublon');
[$s] = call('DELETE', '/recent/' . $r['data'][0]['id'], null, 'a', $csrf);
check($s === 200, 'suppression d\'un trajet récent');
[$s] = call('DELETE', "/favorites/$favId", null, 'a', $csrf);
check($s === 200, 'suppression du favori');
[$s] = call('DELETE', "/favorites/$favId", null, 'a', $csrf);
check($s === 404, 'suppression d\'un favori déjà supprimé -> 404');

echo "Connexion, déconnexion, limitation\n";
[$s, $r] = call('POST', '/auth/logout', null, 'a', $csrf);
check($s === 200 && $r['data']['user'] === null, 'déconnexion');
[$s, $r] = call('GET', '/auth/me');
check($s === 200 && $r['data']['user'] === null, '/auth/me après déconnexion -> user null');
[$s] = call('GET', '/favorites');
check($s === 401, 'favoris après déconnexion -> 401');
$csrf = call('GET', '/auth/csrf', null, 'd')[1]['data']['csrf_token'];
[$s] = call('POST', '/auth/login', ['email' => $email, 'password' => 'mauvais-mot-de-passe'], 'd', $csrf);
check($s === 401, 'mauvais mot de passe -> 401');
[$s, $r] = call('POST', '/auth/login', ['email' => $email, 'password' => 'motdepasse1'], 'd', $csrf);
check($s === 200 && $r['data']['user']['email'] === $email, 'connexion correcte');
call('POST', '/auth/logout', null, 'd', $r['data']['csrf_token']);
$csrf = call('GET', '/auth/csrf', null, 'e')[1]['data']['csrf_token'];
$codes = [];
for ($i = 0; $i < 6; $i++) {
    [$codes[]] = call('POST', '/auth/login', ['email' => $email, 'password' => 'faux' . $i], 'e', $csrf);
}
check($codes === [401, 401, 401, 401, 401, 429], 'verrouillage après 5 échecs (6e tentative -> 429) : ' . implode(',', $codes));
[$s] = call('POST', '/auth/login', ['email' => $email, 'password' => 'motdepasse1'], 'e', $csrf);
check($s === 429, 'même le bon mot de passe est refusé pendant le verrouillage');

echo "Gestion du compte\n";
[$s, $r] = call('GET', '/stats');
check($s === 200 && $r['data']['stations'] > 100 && $r['data']['lines'] > 30, 'GET /stats');
$email2 = 'test_' . bin2hex(random_bytes(4)) . '@tanabus.test';
$email3 = 'test_' . bin2hex(random_bytes(4)) . '@tanabus.test';
$csrf = call('GET', '/auth/csrf', null, 'f')[1]['data']['csrf_token'];
[$s, $r] = call('POST', '/auth/register', ['name' => 'Compte Test', 'email' => $email2, 'password' => 'motdepasse1'], 'f', $csrf);
$csrf = $r['data']['csrf_token'];
[$s, $r] = call('PATCH', '/auth/profile', ['name' => 'Nouveau Nom'], 'f', $csrf);
check($s === 200 && $r['data']['user']['name'] === 'Nouveau Nom', 'changement de nom');
[$s] = call('PATCH', '/auth/profile', ['email' => $email3], 'f', $csrf);
check($s === 422, 'changement d\'email sans mot de passe actuel -> 422');
[$s] = call('PATCH', '/auth/profile', ['email' => $email3, 'current_password' => 'faux-faux-faux'], 'f', $csrf);
check($s === 403, 'changement d\'email avec mauvais mot de passe -> 403');
[$s, $r] = call('PATCH', '/auth/profile', ['email' => $email3, 'current_password' => 'motdepasse1'], 'f', $csrf);
check($s === 200 && $r['data']['user']['email'] === $email3, 'changement d\'email avec le bon mot de passe');
[$s] = call('PATCH', '/auth/profile', ['name' => 'X'], 'f', $csrf);
check($s === 422, 'nom trop court -> 422');
[$s] = call('POST', '/auth/password', ['current_password' => 'motdepasse1', 'new_password' => 'court'], 'f', $csrf);
check($s === 422, 'nouveau mot de passe trop court -> 422');
[$s] = call('POST', '/auth/password', ['current_password' => 'mauvais', 'new_password' => 'nouveaumdp99'], 'f', $csrf);
check($s === 403, 'changement de mot de passe avec mauvais mot de passe actuel -> 403');
[$s, $r] = call('POST', '/auth/password', ['current_password' => 'motdepasse1', 'new_password' => 'nouveaumdp99'], 'f', $csrf);
check($s === 200, 'changement de mot de passe');
$csrf = $r['data']['csrf_token'];
call('POST', '/auth/logout', null, 'f', $csrf);
$csrf = call('GET', '/auth/csrf', null, 'g')[1]['data']['csrf_token'];
[$s] = call('POST', '/auth/login', ['email' => $email3, 'password' => 'motdepasse1'], 'g', $csrf);
check($s === 401, 'ancien mot de passe refusé');
[$s, $r] = call('POST', '/auth/login', ['email' => $email3, 'password' => 'nouveaumdp99'], 'g', $csrf);
check($s === 200, 'connexion avec le nouveau mot de passe et le nouvel email');
$csrf = $r['data']['csrf_token'];
call('POST', '/favorites', ['departure_station_id' => $stationA, 'destination_station_id' => $stationB], 'g', $csrf);
[$s] = call('DELETE', '/auth/account', ['password' => 'mauvais'], 'g', $csrf);
check($s === 403, 'suppression du compte avec mauvais mot de passe -> 403');
[$s] = call('DELETE', '/auth/account', ['password' => 'nouveaumdp99'], 'g', $csrf);
check($s === 200, 'suppression du compte');
[$s, $r] = call('GET', '/auth/me', null, 'g');
check($s === 200 && $r['data']['user'] === null, 'session fermée après suppression');
$csrf = call('GET', '/auth/csrf', null, 'h')[1]['data']['csrf_token'];
[$s] = call('POST', '/auth/login', ['email' => $email3, 'password' => 'nouveaumdp99'], 'h', $csrf);
check($s === 401, 'le compte supprimé ne peut plus se connecter');
$left = Database::pdo()->prepare('SELECT COUNT(*) FROM favorite_routes f LEFT JOIN users u ON u.id = f.user_id WHERE u.id IS NULL');
$left->execute();
check((int) $left->fetchColumn() === 0, 'favoris du compte supprimé effacés en cascade');

echo "Routage\n";
[$s] = call('GET', '/nimporte-quoi');
check($s === 404, 'route inconnue -> 404');
[$s] = call('DELETE', '/lines');
check($s === 405 || $s === 403, 'méthode non autorisée refusée (' . $s . ')');

// nettoyage des comptes de test
$db = Database::pdo();
$db->exec("DELETE FROM users WHERE email LIKE 'test\\_%@tanabus.test'");
$db->exec("DELETE FROM login_attempts WHERE email LIKE 'test\\_%@tanabus.test'");
foreach ($jars as $j) {
    @unlink($j);
}
echo $fail === 0 ? "\nTOUS LES TESTS API PASSENT\n" : "\n$fail ÉCHEC(S)\n";
exit($fail === 0 ? 0 : 1);
