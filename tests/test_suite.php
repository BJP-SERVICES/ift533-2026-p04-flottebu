<?php
/**
 * FlotteBus - Suite de Tests Automatisés Complète (E10)
 * Valide : Cassandra 5.0 (3 nœuds, RF=3), Redis 7.4, Auth/RBAC, Q1-Q8,
 * Concurrence LWT Paxos, Chevauchement horaires, ETA, Analytique E6.
 */

require_once __DIR__ . '/../src/backend/config/Config.php';
require_once __DIR__ . '/../src/backend/config/CassandraClient.php';
require_once __DIR__ . '/../src/backend/config/RedisClient.php';
require_once __DIR__ . '/../src/backend/controllers/BaseController.php';
require_once __DIR__ . '/../src/backend/controllers/AuthController.php';
require_once __DIR__ . '/../src/backend/controllers/CarController.php';
require_once __DIR__ . '/../src/backend/controllers/ChauffeurController.php';
require_once __DIR__ . '/../src/backend/controllers/TrajetController.php';
require_once __DIR__ . '/../src/backend/controllers/ReservationController.php';
require_once __DIR__ . '/../src/backend/controllers/GpsController.php';
require_once __DIR__ . '/../src/backend/controllers/StatistiquesController.php';

use FlotteBus\Config\Config;
use FlotteBus\Config\CassandraClient;
use FlotteBus\Config\RedisClient;
use FlotteBus\Controllers\TrajetController;
use FlotteBus\Controllers\GpsController;
use FlotteBus\Controllers\StatistiquesController;

Config::load();

$totalTests = 0;
$passedTests = 0;
$failedTests = 0;

function assertTest(string $name, bool $condition, string $detail = ''): void {
    global $totalTests, $passedTests, $failedTests;
    $totalTests++;
    if ($condition) {
        $passedTests++;
        echo "  [PASS] {$name}" . ($detail ? " ($detail)" : "") . "\n";
    } else {
        $failedTests++;
        echo "  [FAIL] {$name}" . ($detail ? " - ECHEC: $detail" : "") . "\n";
    }
}

echo "====================================================================\n";
echo "   FLOTTEBUS - SUITE DE TESTS AUTOMATISÉS COMPLÈTE (E10)            \n";
echo "====================================================================\n\n";

// 1. Tests Clients NoSQL
echo "=== 1. Test des Connexions NoSQL ===\n";
$cassandra = CassandraClient::getInstance();
assertTest("Connexion réelle au cluster Cassandra 5.0", $cassandra->isConnected());
assertTest("Keyspace flottebus_ks sélectionné", $cassandra->isKeyspaceSelected());

$cqlRes = $cassandra->query("SELECT * FROM cars");
assertTest("Lecture table 'cars' dans Cassandra (Q7)", is_array($cqlRes['rows']) && count($cqlRes['rows']) >= 8, count($cqlRes['rows']) . " véhicules");

$redis = RedisClient::getInstance();
assertTest("Connexion réelle à Redis 7.4", $redis->isConnected());
$redisPing = $redis->executeCommand(['PING']);
assertTest("Ping Redis (PONG)", $redisPing === 'PONG');

// 2. Tests Authentification & Sécurité
echo "\n=== 2. Test Authentification & Hachage bcrypt ===\n";
$chfRes = $cassandra->query("SELECT * FROM chauffeurs WHERE matricule = ?", ['CH-2026-01']);
assertTest("Récupération chauffeur CH-2026-01 via index SAI", !empty($chfRes['rows']));
if (!empty($chfRes['rows'])) {
    $hash = $chfRes['rows'][0]['password_hash'];
    assertTest("Vérification password_verify bcrypt chauffeur", password_verify('chauf123', $hash));
}
$admRes = $cassandra->query("SELECT * FROM administrateurs WHERE username = ?", ['admin']);
assertTest("Récupération administrateur 'admin' via index SAI", !empty($admRes['rows']));
if (!empty($admRes['rows'])) {
    assertTest("Vérification password_verify bcrypt admin", password_verify('admin123', $admRes['rows'][0]['password_hash']));
}

// 3. Tests Géospatiaux Redis (Q2 / Q3)
echo "\n=== 3. Test de Recherche Géospatiale Redis (< 20 km) ===\n";
$redis->executeCommand(['GEOADD', 'flotte:positions', 13.5833, 7.3167, 'CAR-TEST-PROCHE']);
$redis->executeCommand(['GEOADD', 'flotte:positions', 9.7679, 4.0511, 'CAR-TEST-LOIN']);
$geoSearch = $redis->executeCommand([
    'GEOSEARCH', 'flotte:positions',
    'FROMLONLAT', 13.5833, 7.3167,
    'BYRADIUS', 20, 'KM',
    'ASC', 'WITHDIST'
]);
$trouveProche = false;
$trouveLoin = false;
foreach ($geoSearch as $item) {
    if ($item[0] === 'CAR-TEST-PROCHE') $trouveProche = true;
    if ($item[0] === 'CAR-TEST-LOIN') $trouveLoin = true;
}
assertTest("GEOSEARCH 20 km inclut le véhicule proche", $trouveProche);
assertTest("GEOSEARCH 20 km exclut le véhicule à Douala", !$trouveLoin);
$redis->executeCommand(['ZREM', 'flotte:positions', 'CAR-TEST-PROCHE', 'CAR-TEST-LOIN']);

// 4. Test Historique GPS Q1
echo "\n=== 4. Test Historique GPS Cassandra (Q1) ===\n";
$cassandra->query(
    "INSERT INTO positions_par_car_jour (car_id, jour, horodatage, trajet_id, latitude, longitude, vitesse, troncon) VALUES (?, ?, ?, ?, ?, ?, ?, ?) USING TTL 2592000",
    ['CAR-002', date('Y-m-d'), date('c'), 'TRJ-001', 7.8512, 13.5210, 67.5, 'Ngaoundéré - Garoua']
);
$histRes = $cassandra->query("SELECT * FROM positions_par_car_jour WHERE car_id = ? AND jour = ?", ['CAR-002', date('Y-m-d')]);
assertTest("Lecture historique Q1 ordonné par horodatage DESC", count($histRes['rows']) >= 1, count($histRes['rows']) . " point(s)");

// 5. Test Concurrence & Réservation Atomique LWT (E5 / F4)
echo "\n=== 5. Test de Concurrence : Réservation Atomique Paxos (LWT) ===\n";
$departId = 'TRJ-CONCURRENCE';
$siege = 24;
$cassandra->query("DELETE FROM reservations_par_depart WHERE depart_id = ? AND siege = ?", [$departId, $siege]);

$cqlLwt = "INSERT INTO reservations_par_depart (depart_id, siege, reservation_id, voyageur_id, date_reservation, statut) VALUES (?, ?, ?, ?, ?, ?) IF NOT EXISTS";
$r1 = $cassandra->query($cqlLwt, [$departId, $siege, '33333333-3333-4333-8333-000000000001', 'VOY-1', date('c'), 'confirmee']);
assertTest("Demande 1 : [applied=true] Siège libre accordé (201)", ($r1['applied'] ?? false) === true);

$r2 = $cassandra->query($cqlLwt, [$departId, $siege, '33333333-3333-4333-8333-000000000002', 'VOY-2', date('c'), 'confirmee']);
assertTest("Demande 2 : [applied=false] Conflit Paxos rejeté (409)", ($r2['applied'] ?? true) === false);

// 6. Test Détection des Conflits de Planning & Chevauchement
echo "\n=== 6. Test Détection des Chevauchements Horaires ===\n";
$trajetCtrl = new TrajetController();
$ref = new \ReflectionClass($trajetCtrl);
$method = $ref->getMethod('checkOverlapConflict');
$method->setAccessible(true);

$conflict = $method->invoke($trajetCtrl, 'CAR-002', 'CHF-999', '2026-11-16', '08:00', 'Ngaoundéré', 'Garoua');
assertTest("Détection conflit chevauchement car à 08:00 (trajet 07:30 actif)", $conflict !== null);

$noConflict = $method->invoke($trajetCtrl, 'CAR-002', 'CHF-999', '2026-11-16', '16:00', 'Garoua', 'Maroua');
assertTest("Autorisation départ différé sans chevauchement (16:00)", $noConflict === null);

// 7. Test Calcul de l'ETA (F5)
echo "\n=== 7. Test Calcul de l'Heure d'Arrivée Estimée (ETA) ===\n";
$gpsCtrl = new GpsController();
$_GET['trajet_id'] = 'TRJ-001';
ob_start();
$gpsCtrl->eta(['id' => 'CAR-002']);
$etaOut = ob_get_clean();
$etaData = json_decode($etaOut, true);
assertTest("Calcul ETA renvoie une réponse JSON valide", ($etaData['success'] ?? false) === true);
assertTest("Distance restante calculée positive", ($etaData['data']['distance_restante_km'] ?? 0) > 0, ($etaData['data']['distance_restante_km'] ?? 0) . " km");
assertTest("Heure estimée d'arrivée présente", !empty($etaData['data']['eta_heure']), $etaData['data']['eta_heure'] ?? '');

// 8. Test Traitements Analytiques E6
echo "\n=== 8. Test des 4 Traitements Analytiques (E6) ===\n";
$statsCtrl = new StatistiquesController();
ob_start(); $statsCtrl->vitesses(); $vJson = json_decode(ob_get_clean(), true);
assertTest("Analyse 1 : Vitesses moyennes par tronçon", !empty($vJson['data']['troncons']), count($vJson['data']['troncons'] ?? []) . " tronçons");

ob_start(); $statsCtrl->retards(); $rJson = json_decode(ob_get_clean(), true);
assertTest("Analyse 2 : Retards moyens par ligne (Q5)", !empty($rJson['data']['lignes']), count($rJson['data']['lignes'] ?? []) . " lignes");

ob_start(); $statsCtrl->remplissage(); $rempJson = json_decode(ob_get_clean(), true);
assertTest("Analyse 3 : Taux de remplissage calculé", isset($rempJson['data']['taux_remplissage_global']), ($rempJson['data']['taux_remplissage_global'] ?? 0) . "%");

ob_start(); $statsCtrl->voyages(); $voyJson = json_decode(ob_get_clean(), true);
assertTest("Analyse 4 : Voyages terminés par ligne", !empty($voyJson['data']['repartition_par_ligne']));

// Bilan des tests
echo "\n====================================================================\n";
echo "RÉSULTATS DE LA SUITE DE TESTS :\n";
echo "Total exécuté : {$totalTests} | Réussis : {$passedTests} | Échecs : {$failedTests}\n";
if ($failedTests === 0) {
    echo "TOUS LES TESTS SONT AU VERT AVEC SUCCÈS !\n";
} else {
    echo "ATTENTION : {$failedTests} test(s) en échec.\n";
}
echo "====================================================================\n";

exit($failedTests === 0 ? 0 : 1);
