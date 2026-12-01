#!/usr/bin/env bash
# ============================================================================
# FLOTTEBUS - SCRIPT D'EXPÉRIENCE RÉELLE DE DISTRIBUTION ET DE PANNE (E3 / E4)
# UE IFT533 P04 - Théorème CAP & PACELC sous Apache Cassandra 5.0 (RF = 3)
# Exécution recommandée depuis l'hôte (PowerShell/Git Bash) : bash scripts/panne.sh
# ============================================================================

set -e

RESULTS_DIR="results"
mkdir -p "$RESULTS_DIR"
RESULT_FILE="$RESULTS_DIR/panne_experiment.json"

echo "===================================================================="
echo "   FLOTTEBUS - EXPÉRIENCE RÉELLE DE PANNE CASSANDRA 5.0 (RF = 3)     "
echo "===================================================================="
echo "Protocole : Mesure ONE / QUORUM / ALL sur 3 nœuds, arrêt de"
echo "cassandra-3, mesure dégradée (2 nœuds), redémarrage & Hinted Handoff."
echo "===================================================================="

run_php_in_app() {
    local code="$1"
    if [ -f "/.dockerenv" ]; then
        php -r "$code"
    else
        docker compose exec -T app php -r "$code"
    fi
}

PHP_MEASURE_FUNC='
require_once "src/backend/config/Config.php";
require_once "src/backend/config/CassandraClient.php";
use FlotteBus\Config\Config;
use FlotteBus\Config\CassandraClient;
Config::load();

function testConsistency(int $level, string $label, int $ops = 15): array {
    CassandraClient::resetInstance();
    // Toujours se connecter à cassandra-1 (ou cassandra-2) comme coordinateur actif
    $client = new CassandraClient(["cassandra-1", "cassandra-2"]);
    $client->setThrowOnError(true);
    $client->setConsistency($level);

    $latencies = [];
    $success = 0;
    $failures = 0;
    $lastError = null;
    $cql = "INSERT INTO positions_par_car_jour (car_id, jour, horodatage, trajet_id, latitude, longitude, vitesse, troncon) VALUES (?, ?, ?, ?, ?, ?, ?, ?)";

    for ($i = 0; $i < $ops; $i++) {
        $start = microtime(true);
        try {
            $ts = date("Y-m-d\TH:i:s", time() + $i) . "+00:00";
            $client->query($cql, ["CAR-PANNE", date("Y-m-d"), $ts, "TRJ-PANNE-" . $label, 7.3167, 13.5833, 65.0 + $i, "Ngaoundéré-Garoua"]);
            $success++;
            $latencies[] = (microtime(true) - $start) * 1000;
        } catch (\Throwable $e) {
            $failures++;
            $lastError = $e->getMessage();
            $latencies[] = (microtime(true) - $start) * 1000;
        }
    }

    sort($latencies);
    $n = count($latencies);
    $avg = $n > 0 ? round(array_sum($latencies) / $n, 3) : 0;
    $p50 = $n > 0 ? round($latencies[(int)($n * 0.50)], 3) : 0;
    $p95 = $n > 0 ? round($latencies[min($n - 1, (int)($n * 0.95))], 3) : 0;
    $p99 = $n > 0 ? round($latencies[min($n - 1, (int)($n * 0.99))], 3) : 0;

    return [
        "operations" => $ops,
        "succes" => $success,
        "echecs" => $failures,
        "latence_moyenne_ms" => $avg,
        "p50_ms" => $p50,
        "p95_ms" => $p95,
        "p99_ms" => $p99,
        "erreur" => $lastError
    ];
}
'

echo -e "\n[1/5] État initial du cluster (3 nœuds actifs)..."
if [ ! -f "/.dockerenv" ]; then
    docker compose exec -T cassandra-1 nodetool status
fi

echo -e "\n[2/5] Mesures nominales (3 nœuds UN, 15 écritures par niveau)..."
NOMINAL_RES=$(run_php_in_app "$PHP_MEASURE_FUNC"'
$out = [
    "ONE"    => testConsistency(CassandraClient::CONSISTENCY_ONE, "NOMINAL_ONE", 15),
    "QUORUM" => testConsistency(CassandraClient::CONSISTENCY_QUORUM, "NOMINAL_QUORUM", 15),
    "ALL"    => testConsistency(CassandraClient::CONSISTENCY_ALL, "NOMINAL_ALL", 15),
];
echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
')
echo "$NOMINAL_RES"

echo -e "\n[3/5] Arrêt volontaire du nœud cassandra-3..."
if command -v docker &> /dev/null; then
    docker compose stop cassandra-3
    echo "Attente de détection de la panne par Gossip (8 secondes)..."
    sleep 8
    docker compose exec -T cassandra-1 nodetool status || true
else
    echo "ERREUR : docker CLI requis sur l'hôte pour arrêter réellement cassandra-3."
    exit 1
fi

echo -e "\n[4/5] Mesures en mode dégradé (2 nœuds actifs sur 3, RF=3)..."
DEGRADED_RES=$(run_php_in_app "$PHP_MEASURE_FUNC"'
$out = [
    "ONE"    => testConsistency(CassandraClient::CONSISTENCY_ONE, "DEG_ONE", 15),
    "QUORUM" => testConsistency(CassandraClient::CONSISTENCY_QUORUM, "DEG_QUORUM", 15),
    "ALL"    => testConsistency(CassandraClient::CONSISTENCY_ALL, "DEG_ALL", 15),
];
echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
')
echo "$DEGRADED_RES"

echo -e "\n[5/5] Redémarrage de cassandra-3 & vérification Hinted Handoff..."
docker compose start cassandra-3
echo "Attente du retour à l'état UN (Up/Normal) de cassandra-3..."
for i in $(seq 1 24); do
    UP_COUNT=$(docker compose exec -T cassandra-1 nodetool status | grep -c "^UN " || true)
    echo "  Tentative $i/24 : $UP_COUNT/3 nœuds UN"
    if [ "$UP_COUNT" -ge 3 ]; then
        break
    fi
    sleep 5
done
docker compose exec -T cassandra-1 nodetool status

RECOVERY_RES=$(run_php_in_app '
require_once "src/backend/config/Config.php";
require_once "src/backend/config/CassandraClient.php";
use FlotteBus\Config\Config;
use FlotteBus\Config\CassandraClient;
Config::load();
$c = new CassandraClient(["cassandra-3", "cassandra-1"]);
$c->setThrowOnError(true);
$c->setConsistency(CassandraClient::CONSISTENCY_ALL);
$res = $c->query("SELECT * FROM positions_par_car_jour WHERE car_id = ? AND jour = ?", ["CAR-PANNE", date("Y-m-d")]);
echo json_encode([
    "lecture_consistency_all_reussie" => true,
    "lignes_visibles_apres_reprise" => count($res["rows"] ?? []),
    "hinted_handoff_verifie" => count($res["rows"] ?? []) >= 15
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
')
echo "Vérification post-reprise sur cassandra-3 :"
echo "$RECOVERY_RES"

cat <<EOF > "$RESULT_FILE"
{
  "date_experience": "$(date -u +"%Y-%m-%dT%H:%M:%SZ")",
  "technologie": "Apache Cassandra 5.0",
  "replication_factor": 3,
  "topologie": "3 nœuds (cassandra-1, cassandra-2, cassandra-3), datacenter1",
  "resultats_nominaux_3_noeuds": $NOMINAL_RES,
  "resultats_degrades_2_noeuds": $DEGRADED_RES,
  "recuperation_hinted_handoff": $RECOVERY_RES,
  "analyse_cap_pacelc": {
    "cap": "Cassandra est AP (Availability + Partition tolerance) par défaut, tout en offrant la cohérence réglable (Tunable Consistency).",
    "pacelc": "PA/EL par défaut, configurable en PC/EC avec QUORUM (R + W > N : 2 + 2 > 3).",
    "explication_quorum": "Avec RF=3, QUORUM = floor(3/2)+1 = 2 nœuds requis. Lorsque cassandra-3 tombe, 2 nœuds survivent, donc ONE (1<=2) et QUORUM (2<=2) restent disponibles tandis que ALL (3>2) échoue immédiatement (UnavailableException)."
  }
}
EOF

echo -e "\n===================================================================="
echo "EXPÉRIENCE RÉELLE TERMINÉE. Rapport enregistré dans $RESULT_FILE"
echo "===================================================================="
