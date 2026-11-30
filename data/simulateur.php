<?php
/**
 * FlotteBus - Simulateur GPS Indépendant de 200 Cars
 * Génère des positions GPS réalistes toutes les 10 secondes sur les axes camerounais
 * et met à jour Redis (GEOADD / HSET) ainsi que Cassandra (positions_par_car_jour).
 */

require_once __DIR__ . '/../src/backend/config/Config.php';
require_once __DIR__ . '/../src/backend/config/CassandraClient.php';
require_once __DIR__ . '/../src/backend/config/RedisClient.php';

use FlotteBus\Config\Config;
use FlotteBus\Config\CassandraClient;
use FlotteBus\Config\RedisClient;

Config::load();

$cassandra = CassandraClient::getInstance();
$redis = RedisClient::getInstance();

// Charger les tracés routiers des axes camerounais
$routesFile = __DIR__ . '/routes/cameroun_axes.json';
if (!file_exists($routesFile)) {
    die("Erreur : fichier des axes routiers introuvable ($routesFile)\n");
}

$routesData = json_decode(file_get_contents($routesFile), true);
$axes = $routesData['axes'] ?? [];
$totalAxes = count($axes);

echo "====================================================================\n";
echo "   FLOTTEBUS - SIMULATEUR GPS DE 200 CARS INTERURBAINS (CAMEROUN)   \n";
echo "====================================================================\n";
echo "Axes routiers chargés : {$totalAxes}\n";

$options = getopt('', ['cycles:', 'delay:', 'cars:']);
$maxCycles = isset($options['cycles']) ? (int)$options['cycles'] : 0; // 0 = infini
$delaySec = isset($options['delay']) ? (int)$options['delay'] : 10;
$carsCount = isset($options['cars']) ? (int)$options['cars'] : 200;

echo "Nombre de véhicules simulés : {$carsCount}\n";
echo "Intervalle d'émission : {$delaySec} secondes\n";
echo "Mode : " . ($maxCycles > 0 ? "{$maxCycles} cycle(s)" : "Continu (CTRL+C pour arrêter)") . "\n";
echo "--------------------------------------------------------------------\n";

// Initialisation de l'état des 200 véhicules
$carsState = [];
for ($i = 1; $i <= $carsCount; $i++) {
    $carId = 'CAR-' . str_pad((string)$i, 3, '0', STR_PAD_LEFT);
    $axeIndex = ($i - 1) % $totalAxes;
    $axe = $axes[$axeIndex];
    $sens = ($i % 2 === 0) ? 1 : -1; // 1 = aller, -1 = retour

    $carsState[$carId] = [
        'car_id' => $carId,
        'axe' => $axe['nom'],
        'waypoints' => $sens === 1 ? $axe['waypoints'] : array_reverse($axe['waypoints']),
        'current_wp_idx' => 0,
        'progress' => (float)mt_rand(0, 90) / 100, // Progression entre le waypoint courant et le suivant
        'vitesse' => (float)mt_rand(50, 85),
        'statut' => ($i % 15 === 0) ? 'arret' : 'en_route',
        'trajet_id' => 'TRJ-' . str_pad((string)(($i % 20) + 1), 3, '0', STR_PAD_LEFT)
    ];
}

$cycle = 0;
while (true) {
    $cycle++;
    $startTime = microtime(true);
    $updatedCount = 0;
    $nowIso = date('c');
    $jour = date('Y-m-d');

    foreach ($carsState as $carId => &$state) {
        $wps = $state['waypoints'];
        $totalWps = count($wps);

        // Simulation d'arrêts occasionnels
        if (mt_rand(1, 100) <= 5) {
            $state['statut'] = 'arret';
            $state['vitesse'] = 0.0;
        } else {
            $state['statut'] = 'en_route';
            $state['vitesse'] = (float)mt_rand(52, 88);
        }

        // Faire progresser le car le long de l'itinéraire
        if ($state['statut'] === 'en_route') {
            $step = 0.03 + (mt_rand(0, 20) / 1000);
            $state['progress'] += $step;

            if ($state['progress'] >= 1.0) {
                $state['progress'] = 0.0;
                $state['current_wp_idx']++;

                // Si arrivée au terminus, faire demi-tour
                if ($state['current_wp_idx'] >= ($totalWps - 1)) {
                    $state['waypoints'] = array_reverse($state['waypoints']);
                    $state['current_wp_idx'] = 0;
                }
            }
        }

        $wpA = $wps[$state['current_wp_idx']];
        $nextIdx = min($state['current_wp_idx'] + 1, $totalWps - 1);
        $wpB = $wps[$nextIdx];

        // Interpolation linéaire de la position GPS
        $p = $state['progress'];
        $lat = $wpA['lat'] + ($wpB['lat'] - $wpA['lat']) * $p;
        $lng = $wpA['lng'] + ($wpB['lng'] - $wpA['lng']) * $p;

        // Bruit GPS réaliste (+/- 10 mètres)
        $lat += (mt_rand(-50, 50) / 1000000);
        $lng += (mt_rand(-50, 50) / 1000000);

        // 1. Mise à jour temps réel dans Redis
        $redis->executeCommand(['GEOADD', 'flotte:positions', $lng, $lat, $carId]);
        $redis->executeCommand([
            'HSET', "car:{$carId}:position",
            'latitude', $lat,
            'longitude', $lng,
            'vitesse', $state['vitesse'],
            'trajet_id', $state['trajet_id'],
            'statut', $state['statut'],
            'troncon', $state['axe'],
            'horodatage', $nowIso
        ]);

        // 2. Archivage dans Cassandra (Q1)
        $cassandra->query(
            "INSERT INTO positions_par_car_jour (car_id, jour, horodatage, trajet_id, latitude, longitude, vitesse, troncon) VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            [$carId, $jour, $nowIso, $state['trajet_id'], $lat, $lng, $state['vitesse'], $state['axe']]
        );

        $updatedCount++;
    }

    $elapsed = round((microtime(true) - $startTime), 3);
    echo "[" . date('H:i:s') . "] Cycle #{$cycle} : {$updatedCount} cars actualisés dans Redis & Cassandra ({$elapsed}s)\n";

    if ($maxCycles > 0 && $cycle >= $maxCycles) {
        echo "Nombre de cycles demandés ({$maxCycles}) atteint. Fin de la simulation.\n";
        break;
    }

    sleep($delaySec);
}
