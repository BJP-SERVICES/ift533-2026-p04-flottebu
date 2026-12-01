#!/usr/bin/env bash
# ============================================================================
# FLOTTEBUS - SCRIPT D'INITIALISATION DU SCHÉMA CASSANDRA ET REDIS (E3 / E12)
# Idempotent : applique scripts/init.cql et attend la convergence du schéma
# ============================================================================

set -e

echo "===================================================================="
echo "   FLOTTEBUS - INITIALISATION DES BASES NOSQL (CASSANDRA & REDIS)   "
echo "===================================================================="

if [ -f "/.dockerenv" ]; then
    echo "[1/3] Application du schéma CQL dans Cassandra 5.0 (3 nœuds)..."
    php -r '
    require_once "src/backend/config/Config.php";
    require_once "src/backend/config/CassandraClient.php";
    use FlotteBus\Config\Config;
    use FlotteBus\Config\CassandraClient;
    Config::load();
    $c = new CassandraClient(null, null, "");
    if (!$c->isConnected()) {
        fwrite(STDERR, "ERREUR : Impossible de joindre Cassandra.\n");
        exit(1);
    }
    $c->setThrowOnError(true);
    $c->setConsistency(CassandraClient::CONSISTENCY_ONE);
    $sql = file_get_contents("scripts/init.cql");
    $lines = preg_replace("/--.*$/m", "", $sql);
    $stmts = array_filter(array_map("trim", explode(";", $lines)));
    $count = 0;
    foreach ($stmts as $stmt) {
        if ($stmt === "") continue;
        $c->query($stmt);
        $count++;
        if ($count % 5 === 0) usleep(250000);
    }
    echo " -> {$count} instructions CQL exécutées avec succès.\n";
    '
    echo "[2/3] Attente de convergence du schéma distribué (3 nœuds)..."
    sleep 4
else
    echo "[1/3] Application via cqlsh sur cassandra-1..."
    docker compose exec -T cassandra-1 cqlsh < scripts/init.cql
    echo "[2/3] Vérification cluster et convergence de schéma..."
    docker compose exec -T cassandra-1 nodetool describecluster
    docker compose exec -T cassandra-1 nodetool status
fi

echo "[3/3] Initialisation terminée avec succès."
