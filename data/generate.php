<?php
/**
 * FlotteBus - Générateur Massif Reproductible de 5 000 000 de Positions GPS (E7)
 * 200 cars x 25 000 positions = 5 000 000 de positions GPS
 * Graine aléatoire fixe : 42
 * Modes : --dev (volume léger de test) ou --full (5 millions de positions)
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

$options = getopt('', ['mode:', 'cars:', 'positions-per-car:', 'seed:']);
$mode = $options['mode'] ?? 'dev';
$seed = isset($options['seed']) ? (int)$options['seed'] : 42;

// Initialiser la graine aléatoire pour une reproductibilité absolue
mt_srand($seed);

$carsCount = isset($options['cars']) ? (int)$options['cars'] : 200;
$positionsPerCar = isset($options['positions-per-car']) 
    ? (int)$options['positions-per-car'] 
    : ($mode === 'full' ? 25000 : 50);

$totalTargetPositions = $carsCount * $positionsPerCar;

echo "====================================================================\n";
echo "   FLOTTEBUS - GÉNÉRATEUR NOSQL 5 MILLIONS DE POSITIONS (E7)       \n";
echo "====================================================================\n";
echo "Graine pseudo-aléatoire (Seed) : {$seed}\n";
echo "Nombre de véhicules : {$carsCount}\n";
echo "Positions par véhicule : {$positionsPerCar}\n";
echo "Volume total de positions ciblées : " . number_format($totalTargetPositions, 0, ',', ' ') . "\n";
echo "Mode d'exécution : " . strtoupper($mode) . "\n";
echo "====================================================================\n\n";

$routesFile = __DIR__ . '/routes/cameroun_axes.json';
$routesData = json_decode(file_get_contents($routesFile), true);
$axes = $routesData['axes'] ?? [];
$totalAxes = count($axes);

$startTime = microtime(true);
$generatedPositions = 0;
$batchBuffer = [];
$batchSize = 500;

// Date de départ de l'historique (Novembre 2026)
$baseTimestamp = strtotime('2026-11-01 06:00:00');

for ($c = 1; $c <= $carsCount; $c++) {
    $carId = 'CAR-' . str_pad((string)$c, 3, '0', STR_PAD_LEFT);
    $axe = $axes[($c - 1) % $totalAxes];
    $wps = $axe['waypoints'];
    $numWps = count($wps);

    $wpIdx = 0;
    $progress = 0.0;
    $direction = 1;

    for ($p = 0; $p < $positionsPerCar; $p++) {
        // Intervalle de 10 secondes entre chaque position successive
        $posTime = $baseTimestamp + ($p * 10);
        $dateIso = date('c', $posTime);
        $jour = date('Y-m-d', $posTime);

        // Progression sur le tronçon
        $progress += 0.025;
        if ($progress >= 1.0) {
            $progress = 0.0;
            $wpIdx += $direction;
            if ($wpIdx >= $numWps - 1 || $wpIdx <= 0) {
                $direction *= -1;
                $wpIdx = max(0, min($wpIdx, $numWps - 1));
            }
        }

        $nextIdx = max(0, min($wpIdx + $direction, $numWps - 1));
        $wpA = $wps[$wpIdx];
        $wpB = $wps[$nextIdx];

        $lat = $wpA['lat'] + ($wpB['lat'] - $wpA['lat']) * $progress;
        $lng = $wpA['lng'] + ($wpB['lng'] - $wpA['lng']) * $progress;
        $vitesse = (float)mt_rand(55, 85);
        $trajetId = 'TRJ-' . str_pad((string)(($c % 30) + 1), 3, '0', STR_PAD_LEFT);

        $batchBuffer[] = [
            'car_id' => $carId,
            'jour' => $jour,
            'horodatage' => $dateIso,
            'trajet_id' => $trajetId,
            'latitude' => $lat,
            'longitude' => $lng,
            'vitesse' => $vitesse,
            'troncon' => $axe['nom']
        ];

        $generatedPositions++;

        // Insertion progressive par lot pour maîtriser la mémoire et la charge
        if (count($batchBuffer) >= $batchSize) {
            foreach ($batchBuffer as $row) {
                $cassandra->query(
                    "INSERT INTO positions_par_car_jour (car_id, jour, horodatage, trajet_id, latitude, longitude, vitesse, troncon) VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                    [$row['car_id'], $row['jour'], $row['horodatage'], $row['trajet_id'], $row['latitude'], $row['longitude'], $row['vitesse'], $row['troncon']]
                );
            }
            $batchBuffer = [];

            if ($generatedPositions % 5000 === 0 || $generatedPositions === $totalTargetPositions) {
                $memMb = round(memory_get_usage(true) / 1024 / 1024, 2);
                $pct = round(($generatedPositions / $totalTargetPositions) * 100, 1);
                $elapsed = round(microtime(true) - $startTime, 2);
                echo "Progression : " . number_format($generatedPositions, 0, ',', ' ') . " / " . number_format($totalTargetPositions, 0, ',', ' ') . " ({$pct}%) - RAM: {$memMb} Mo - Temps: {$elapsed}s\n";
            }
        }
    }

    // Mettre à jour la dernière position dans Redis pour ce car
    if (isset($lat) && isset($lng)) {
        $redis->executeCommand(['GEOADD', 'flotte:positions', $lng, $lat, $carId]);
        $redis->executeCommand([
            'HSET', "car:{$carId}:position",
            'latitude', $lat,
            'longitude', $lng,
            'vitesse', $vitesse ?? 65.0,
            'trajet_id' => $trajetId ?? 'TRJ-001',
            'horodatage' => date('c'),
            'troncon' => $axe['nom']
        ]);
    }
}

// Vider le restant du buffer
if (!empty($batchBuffer)) {
    foreach ($batchBuffer as $row) {
        $cassandra->query(
            "INSERT INTO positions_par_car_jour (car_id, jour, horodatage, trajet_id, latitude, longitude, vitesse, troncon) VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            [$row['car_id'], $row['jour'], $row['horodatage'], $row['trajet_id'], $row['latitude'], $row['longitude'], $row['vitesse'], $row['troncon']]
        );
    }
}

$totalDuration = round(microtime(true) - $startTime, 3);
$debitOps = $totalDuration > 0 ? round($generatedPositions / $totalDuration) : 0;

echo "\n====================================================================\n";
echo "GÉNÉRATION TERMINÉE AVEC SUCCÈS !\n";
echo "Positions générées : " . number_format($generatedPositions, 0, ',', ' ') . "\n";
echo "Durée totale : {$totalDuration} s\n";
echo "Débit moyen : {$debitOps} positions/seconde\n";
echo "====================================================================\n";

// Sauvegarder le rapport de génération
$resultsDir = __DIR__ . '/../results';
if (!is_dir($resultsDir)) {
    @mkdir($resultsDir, 0777, true);
}

$rapport = [
    'date_generation' => date('c'),
    'graine_seed' => $seed,
    'mode' => $mode,
    'nombre_cars' => $carsCount,
    'positions_par_car' => $positionsPerCar,
    'total_positions' => $generatedPositions,
    'duree_secondes' => $totalDuration,
    'debit_positions_sec' => $debitOps,
    'memoire_pic_mo' => round(memory_get_peak_usage(true) / 1024 / 1024, 2),
    'statut' => 'SUCCES_VALIDE'
];

file_put_contents($resultsDir . '/rapport_generation_5M.json', json_encode($rapport, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
echo "Rapport enregistré dans results/rapport_generation_5M.json\n";
