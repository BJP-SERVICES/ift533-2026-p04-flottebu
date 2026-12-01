#!/usr/bin/env bash
# ============================================================================
# FLOTTEBUS - BENCHMARK RÉEL AVANT / APRÈS INDEXATION SAI CASSANDRA 5.0 (E8)
# Mesure réelle sur tables isolées bench_cars_* et bench_trajets_* + coût écriture
# ============================================================================

set -e

BENCH_DIR="results/benchmarks"
mkdir -p "$BENCH_DIR"
RESULT_FILE="$BENCH_DIR/benchmark_results.json"

echo "===================================================================="
echo "   FLOTTEBUS - BENCHMARK RÉEL INDEXATION SAI CASSANDRA 5.0 (E8)     "
echo "===================================================================="

PHP_BENCH_CMD='
require_once "src/backend/config/Config.php";
require_once "src/backend/config/CassandraClient.php";
use FlotteBus\Config\Config;
use FlotteBus\Config\CassandraClient;
Config::load();

$client = CassandraClient::getInstance();
if (!$client->isConnected()) {
    fwrite(STDERR, "ERREUR : Cassandra non connecté.\n");
    exit(1);
}
$client->setThrowOnError(true);
$client->setConsistency(CassandraClient::CONSISTENCY_ONE);

// 1. Peuplement des tables de benchmark isolées (500 lignes chacune) + mesure coût écriture
$marques = ["Toyota", "Mercedes-Benz", "Yutong", "Scania", "Hyundai"];
$villes = ["Ngaoundéré", "Garoua", "Maroua", "Yaoundé", "Douala", "Bafoussam", "Bertoua"];
$nRows = 500;

echo "[1/4] Peuplement et mesure du coût d écriture (500 véhicules par table)...\n";
$t0 = microtime(true);
for ($i = 1; $i <= $nRows; $i++) {
    $client->query(
        "INSERT INTO bench_cars_no_index (id, immatriculation, marque, modele, statut) VALUES (?, ?, ?, ?, ?)",
        ["BCAR-{$i}", "CM-{$i}-AA", $marques[$i % count($marques)], "Modele-{$i}", "disponible"]
    );
}
$writeNoIdxMs = round((microtime(true) - $t0) * 1000, 2);

$t0 = microtime(true);
for ($i = 1; $i <= $nRows; $i++) {
    $client->query(
        "INSERT INTO bench_cars_sai (id, immatriculation, marque, modele, statut) VALUES (?, ?, ?, ?, ?)",
        ["BCAR-{$i}", "CM-{$i}-AA", $marques[$i % count($marques)], "Modele-{$i}", "disponible"]
    );
}
$writeSaiMs = round((microtime(true) - $t0) * 1000, 2);

echo "[2/4] Peuplement et mesure du coût d écriture (500 trajets par table)...\n";
$t0 = microtime(true);
for ($i = 1; $i <= $nRows; $i++) {
    $client->query(
        "INSERT INTO bench_trajets_no_index (id, ville_depart, destination, date_trajet, statut) VALUES (?, ?, ?, ?, ?)",
        ["BTRJ-{$i}", $villes[$i % count($villes)], $villes[($i + 1) % count($villes)], "2026-11-16", "programme"]
    );
}
$writeTrjNoIdxMs = round((microtime(true) - $t0) * 1000, 2);

$t0 = microtime(true);
for ($i = 1; $i <= $nRows; $i++) {
    $client->query(
        "INSERT INTO bench_trajets_sai (id, ville_depart, destination, date_trajet, statut) VALUES (?, ?, ?, ?, ?)",
        ["BTRJ-{$i}", $villes[$i % count($villes)], $villes[($i + 1) % count($villes)], "2026-11-16", "programme"]
    );
}
$writeTrjSaiMs = round((microtime(true) - $t0) * 1000, 2);

// Vérifier le rejet réel sans ALLOW FILTERING sur table non indexée
$refusalMsg = null;
try {
    $client->query("SELECT * FROM bench_cars_no_index WHERE marque = ?", ["Toyota"]);
} catch (\Throwable $e) {
    $refusalMsg = $e->getMessage();
}

function measureQuery(CassandraClient $client, string $cql, array $params, int $warmup, int $iterations): array {
    $client->enableTracing(false);
    for ($i = 0; $i < $warmup; $i++) {
        $client->query($cql, $params);
    }

    $latencies = [];
    $errors = 0;
    $rowsReturned = 0;
    $traceIds = [];

    for ($i = 0; $i < $iterations; $i++) {
        $client->enableTracing($i === $iterations - 1);
        $start = microtime(true);
        try {
            $res = $client->query($cql, $params);
            $rowsReturned = count($res["rows"] ?? []);
            if ($client->getLastTraceId()) {
                $traceIds[] = $client->getLastTraceId();
            }
        } catch (\Throwable $e) {
            $errors++;
        }
        $latencies[] = (microtime(true) - $start) * 1000;
    }
    $client->enableTracing(false);

    sort($latencies);
    $n = count($latencies);
    return [
        "requete_cql" => $cql,
        "warmup" => $warmup,
        "iterations" => $n,
        "lignes_retournees" => $rowsReturned,
        "latence_moyenne_ms" => round(array_sum($latencies) / $n, 3),
        "p50_ms" => round($latencies[(int)($n * 0.50)], 3),
        "p95_ms" => round($latencies[min($n - 1, (int)($n * 0.95))], 3),
        "p99_ms" => round($latencies[min($n - 1, (int)($n * 0.99))], 3),
        "taux_erreur_pct" => round(($errors / $n) * 100, 2),
        "trace_id_cassandra" => $traceIds[0] ?? null
    ];
}

$warmup = 20;
$iterations = 200;

echo "[3/4] Benchmark Requête 1 : Recherche par marque (Toyota)...\n";
$r1Before = measureQuery($client, "SELECT * FROM bench_cars_no_index WHERE marque = ? ALLOW FILTERING", ["Toyota"], $warmup, $iterations);
$r1After  = measureQuery($client, "SELECT * FROM bench_cars_sai WHERE marque = ?", ["Toyota"], $warmup, $iterations);

echo "[4/4] Benchmark Requête 2 : Recherche par destination (Garoua)...\n";
$r2Before = measureQuery($client, "SELECT * FROM bench_trajets_no_index WHERE destination = ? ALLOW FILTERING", ["Garoua"], $warmup, $iterations);
$r2After  = measureQuery($client, "SELECT * FROM bench_trajets_sai WHERE destination = ?", ["Garoua"], $warmup, $iterations);

$gain1 = $r1Before["latence_moyenne_ms"] > 0 ? round((1 - ($r1After["latence_moyenne_ms"] / $r1Before["latence_moyenne_ms"])) * 100, 1) : 0;
$gain2 = $r2Before["latence_moyenne_ms"] > 0 ? round((1 - ($r2After["latence_moyenne_ms"] / $r2Before["latence_moyenne_ms"])) * 100, 1) : 0;

$results = [
    "date_benchmark" => date("c"),
    "volume_par_table" => $nRows,
    "warmup" => $warmup,
    "iterations_par_requete" => $iterations,
    "comportement_sans_index_sans_allow_filtering" => $refusalMsg,
    "cout_ecriture_index_sai" => [
        "cars_500_sans_index_ms" => $writeNoIdxMs,
        "cars_500_avec_sai_ms" => $writeSaiMs,
        "surcout_ecriture_cars_pct" => $writeNoIdxMs > 0 ? round((($writeSaiMs - $writeNoIdxMs) / $writeNoIdxMs) * 100, 1) : 0,
        "trajets_500_sans_index_ms" => $writeTrjNoIdxMs,
        "trajets_500_avec_sai_ms" => $writeTrjSaiMs,
        "surcout_ecriture_trajets_pct" => $writeTrjNoIdxMs > 0 ? round((($writeTrjSaiMs - $writeTrjNoIdxMs) / $writeTrjNoIdxMs) * 100, 1) : 0
    ],
    "requete_1_marque_car" => [
        "description" => "Recherche de véhicules par marque (Toyota)",
        "sans_index_allow_filtering" => $r1Before,
        "avec_index_sai" => $r1After,
        "gain_latence_pct" => $gain1
    ],
    "requete_2_destination_trajet" => [
        "description" => "Recherche de trajets par destination (Garoua)",
        "sans_index_allow_filtering" => $r2Before,
        "avec_index_sai" => $r2After,
        "gain_latence_pct" => $gain2
    ]
];

echo json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
'

if [ -f "/.dockerenv" ]; then
    BENCH_OUTPUT=$(php -r "$PHP_BENCH_CMD")
else
    BENCH_OUTPUT=$(docker compose exec -T app php -r "$PHP_BENCH_CMD")
fi

# Extraire uniquement la partie JSON après les logs [1/4]..[4/4]
JSON_PART=$(echo "$BENCH_OUTPUT" | sed -n '/^{/,$p')
echo "$JSON_PART" > "$RESULT_FILE"
echo "$BENCH_OUTPUT"

echo -e "\n===================================================================="
echo "BENCHMARK RÉEL TERMINÉ. Résultats sauvegardés dans $RESULT_FILE"
echo "===================================================================="
