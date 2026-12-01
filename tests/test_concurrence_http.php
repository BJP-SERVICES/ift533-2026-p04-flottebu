<?php
/**
 * FlotteBus - Expérience de Concurrence HTTP Parallèle sur Réservation LWT (F4 / E5)
 * Envoie simultanément 2 requêtes HTTP POST /api/reservations pour le même siège (5 essais).
 */

require_once __DIR__ . '/../src/backend/config/Config.php';
require_once __DIR__ . '/../src/backend/config/CassandraClient.php';

use FlotteBus\Config\Config;
use FlotteBus\Config\CassandraClient;

Config::load();
$cassandra = CassandraClient::getInstance();
$url = 'http://127.0.0.1:8080/api/reservations';

$essais = [];
$allValid = true;

for ($trial = 1; $trial <= 5; $trial++) {
    $siege = 20 + $trial;
    $cassandra->query('DELETE FROM reservations_par_depart WHERE depart_id = ? AND siege = ?', ['TRJ-001', $siege]);

    $payloadA = json_encode(['depart_id' => 'TRJ-001', 'siege' => $siege, 'nom_voyageur' => "PassagerA-{$trial}", 'telephone' => '677000001']);
    $payloadB = json_encode(['depart_id' => 'TRJ-001', 'siege' => $siege, 'nom_voyageur' => "PassagerB-{$trial}", 'telephone' => '677000002']);

    $mh = curl_multi_init();
    $ch1 = curl_init($url);
    curl_setopt_array($ch1, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payloadA,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10
    ]);
    $ch2 = curl_init($url);
    curl_setopt_array($ch2, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payloadB,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10
    ]);

    curl_multi_add_handle($mh, $ch1);
    curl_multi_add_handle($mh, $ch2);

    do {
        $status = curl_multi_exec($mh, $active);
        if ($active) {
            curl_multi_select($mh);
        }
    } while ($active && $status === CURLM_OK);

    $code1 = curl_getinfo($ch1, CURLINFO_HTTP_CODE);
    $code2 = curl_getinfo($ch2, CURLINFO_HTTP_CODE);
    curl_multi_remove_handle($mh, $ch1);
    curl_multi_remove_handle($mh, $ch2);
    curl_multi_close($mh);

    $codes = [$code1, $code2];
    sort($codes);
    $ok = ($codes === [201, 409]);
    if (!$ok) $allValid = false;

    $essais[] = [
        'essai' => $trial,
        'depart_id' => 'TRJ-001',
        'siege' => $siege,
        'codes_http_recus' => [$code1, $code2],
        'un_succes_201_un_conflit_409' => $ok
    ];
}

// Nettoyer les sièges de test 21..25 après l'expérience
for ($siege = 21; $siege <= 25; $siege++) {
    $cassandra->query('DELETE FROM reservations_par_depart WHERE depart_id = ? AND siege = ?', ['TRJ-001', $siege]);
}

$report = [
    'date_experience' => date('c'),
    'methode' => 'Requêtes HTTP parallèles curl_multi vers POST /api/reservations (Paxos LWT IF NOT EXISTS)',
    'nombre_essais' => 5,
    'tous_essais_valides' => $allValid,
    'essais' => $essais
];

file_put_contents(__DIR__ . '/../results/concurrence_experiment.json', json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
exit($allValid ? 0 : 1);
