<?php
/**
 * FlotteBus - Suite de Tests Automatisés (E10)
 * Validation complète de l'architecture distribuée NoSQL, de la sécurité et des APIs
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

use FlotteBus\Config\CassandraClient;
use FlotteBus\Config\RedisClient;
use FlotteBus\Controllers\AuthController;
use FlotteBus\Controllers\ReservationController;
use FlotteBus\Controllers\TrajetController;
use FlotteBus\Controllers\GpsController;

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
echo "   FLOTTEBUS - SUITE DE TESTS AUTOMATISÉS (E10)                     \n";
echo "====================================================================\n\n";

// 1. Tests Clients NoSQL
echo "=== 1. Test des Connexions NoSQL ===\n";
$cassandra = CassandraClient::getInstance();
assertTest("Initialisation client Cassandra 5.0", $cassandra !== null);

$cqlRes = $cassandra->query("SELECT * FROM cars");
assertTest("Lecture table 'cars' dans Cassandra", is_array($cqlRes['rows']), count($cqlRes['rows']) . " véhicules");

$redis = RedisClient::getInstance();
assertTest("Initialisation client Redis 7.4", $redis !== null);

$redisPing = $redis->executeCommand(['PING']);
assertTest("Ping Redis (PONG)", $redisPing === 'PONG');

// 2. Tests Authentification & Sécurité
echo "\n=== 2. Test Authentification & Hachage des Mots de Passe ===\n";
$chfRes = $cassandra->query("SELECT * FROM chauffeurs WHERE matricule = ?", ['CH-2026-01']);
assertTest("Récupération chauffeur CH-2026-01", !empty($chfRes['rows']));
if (!empty($chfRes['rows'])) {
    $hash = $chfRes['rows'][0]['password_hash'];
    assertTest("Hachage sécurisé bcrypt du mot de passe", password_verify('chauf123', $hash));
}

// 3. Tests Géospatiaux Redis (GEOADD / GEOSEARCH)
echo "\n=== 3. Test de Recherche Géospatiale (< 20 km) ===\n";
$redis->executeCommand(['GEOADD', 'flotte:positions', 13.5833, 7.3167, 'CAR-TEST-PROCHE']);
$redis->executeCommand(['GEOADD', 'flotte:positions', 9.7679, 4.0511, 'CAR-TEST-LOIN']); // Douala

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

assertTest("Recherche GEOSEARCH à 20 km : inclut le car proche", $trouveProche);
assertTest("Recherche GEOSEARCH à 20 km : exclut le car lointain", !$trouveLoin);

// 4. Test Concurrence & Réservation Atomique LWT (E5 / F4)
echo "\n=== 4. Test de Concurrence : Réservation Atomique Paxos (LWT) ===\n";
$departId = 'TRJ-CONCURRENCE';
$siege = 24;

// Première insertion : doit réussir
$cqlLwt = "INSERT INTO reservations_par_depart (depart_id, siege, reservation_id, voyageur_id, date_reservation, statut) VALUES (?, ?, ?, ?, ?, ?) IF NOT EXISTS";
$r1 = $cassandra->query($cqlLwt, [$departId, $siege, 'uuid-test-1', 'VOY-1', date('c'), 'confirmee']);
assertTest("Demande 1 : [applied=true] Siège libre accordé", ($r1['applied'] ?? false) === true);

// Deuxième insertion concurrente sur le même siège : doit échouer ([applied]=false)
$r2 = $cassandra->query($cqlLwt, [$departId, $siege, 'uuid-test-2', 'VOY-2', date('c'), 'confirmee']);
assertTest("Demande 2 : [applied=false] Conflit détecté par Paxos (HTTP 409)", ($r2['applied'] ?? true) === false);

// 5. Test Détection des Conflits de Planning & Chevauchement
echo "\n=== 5. Test Détection des Chevauchements Horaires ===\n";
$trajetCtrl = new TrajetController();
$ref = new \ReflectionClass($trajetCtrl);
$method = $ref->getMethod('checkOverlapConflict');
$method->setAccessible(true);

// Car CAR-002 a un départ le 2026-11-16 à 07:30
$conflict = $method->invoke($trajetCtrl, 'CAR-002', 'CHF-999', '2026-11-16', '08:00', 'Ngaoundéré', 'Garoua');
assertTest("Détection de conflit sur chevauchement de car à 08:00 (voyage à 07:30 en cours)", $conflict !== null);

$noConflict = $method->invoke($trajetCtrl, 'CAR-002', 'CHF-999', '2026-11-16', '16:00', 'Garoua', 'Maroua');
assertTest("Autorisation d'un départ différé sans chevauchement (à 16:00)", $noConflict === null);

// 6. Test Calcul de l'ETA
echo "\n=== 6. Test Calcul de l'Heure d'Arrivée Estimée (ETA) ===\n";
$gpsCtrl = new GpsController();
$_GET['trajet_id'] = 'TRJ-001';
ob_start();
$gpsCtrl->eta(['id' => 'CAR-002']);
$etaOut = ob_get_clean();
$etaData = json_decode($etaOut, true);
assertTest("Calcul ETA renvoie une réponse JSON valide", $etaData['success'] === true);
assertTest("Distance restante calculée positive", ($etaData['data']['distance_restante_km'] ?? 0) > 0);
assertTest("Heure estimée d'arrivée présente", !empty($etaData['data']['eta_heure']));

// 7. Bilan des tests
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
