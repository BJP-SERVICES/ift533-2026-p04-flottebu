#!/usr/bin/env bash
# ============================================================================
# FLOTTEBUS - SCRIPT DE PEUPLEMENT DES DONNÉES DE DÉMONSTRATION (E10 / E12)
# Peuple les tables Cassandra 5.0 et les index géospatiaux Redis 7.4
# ============================================================================

set -e

echo "===================================================================="
echo "   FLOTTEBUS - PEUPLEMENT INITIAL DES DONNÉES (CASSANDRA + REDIS)   "
echo "===================================================================="

if [ -f "/.dockerenv" ]; then
    php data/seed_data.php
else
    docker compose exec -T app php data/seed_data.php
fi

echo "===================================================================="
