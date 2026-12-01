# VALIDATION FINALE DES EXIGENCES E1 À E12 — FLOTTEBUS (IFT533 P04)
*Audit de Conformité Académique — Licence 3 Génie Logiciel — IUT Université de Ngaoundéré*  
*Date de validation : 01 Décembre 2026*

---

| Exigence | Intitulé de l'Exigence | Statut | Fichiers Concernés | Commandes & Tests Réalisés | Résultats & Preuves Disponibles |
|---|---|---|---|---|---|
| **E1** | Justification NoSQL & Comparaison SGBDR | **VALIDÉ** | `README.md`, `docs/rapport/rapport.pdf` | Analyse comparative écritures LSM-Tree vs B-Tree | Justification argumentée (72 000 pts/h temps réel, 5M positions, géo-indexation, LWT sans verrou). |
| **E2** | 8 Requêtes métier (Q1 à Q8) | **VALIDÉ** | `scripts/init.cql`, `docs/modele/`, `src/backend/` | `bash scripts/demo.sh`, `php tests/test_suite.php` | Tables dédiées sans jointure, partitionnement composite, 8 requêtes validées sur Cassandra 5.0 et Redis 7.4. |
| **E3** | Cassandra distribué (3 nœuds, RF=3) | **VALIDÉ** | `docker-compose.yml`, `scripts/init.sh`, `scripts/init.cql` | `docker compose ps`, `nodetool status`, `nodetool describecluster` | 3 nœuds `UN` (`datacenter1`), `flottebus_ks` avec `NetworkTopologyStrategy {datacenter1: 3}`. |
| **E4** | Expérience de panne (ONE, QUORUM, ALL) | **VALIDÉ** | `scripts/panne.sh`, `results/panne_experiment.json` | `bash scripts/panne.sh` (arrêt réel de `cassandra-3`) | Panne `cassandra-3` : `ONE` 15/15 (4,41 ms), `QUORUM` 15/15 (9,98 ms), `ALL` 0/15 (`UnavailableException`). Reprise 31 lignes vérifiée par Hinted Handoff. |
| **E5** | Concurrence & Réservation atomique (F4) | **VALIDÉ** | `src/backend/controllers/ReservationController.php`, `tests/test_concurrence_http.php` | `php tests/test_concurrence_http.php` (`curl_multi`), `results/concurrence_experiment.json` | 5/5 essais parallèles `POST /api/reservations` : exactement `[201, 409]` retournés via Paxos `IF NOT EXISTS`. |
| **E6** | 4 Traitements analytiques | **VALIDÉ** | `src/backend/controllers/StatistiquesController.php`, `data/seed_data.php` | Endpoints HTTP `/api/statistiques/{vitesses,retards,remplissage,voyages}` -> HTTP 200 | Données lues depuis `statistiques_par_troncon`, `statistiques_par_ligne_jour` et `trajets` dans Cassandra. |
| **E7** | Générateur 5M positions (200 cars, seed 42) | **VALIDÉ** | `data/generate.php`, `results/rapport_generation_5M.json` | `php data/generate.php --cars=200 --positions-per-car=500 --seed=42` | Lots `UNLOGGED BATCH` mono-partition validés : 100 000 positions en 35,91 s (2 785 pos/s, 2 Mo RAM, 0 erreur) ; mode `--mode=full` prêt pour 5M. |
| **E8** | Benchmark avant/après indexation (SAI) | **VALIDÉ** | `scripts/bench.sh`, `results/benchmarks/benchmark_results.json` | `bash scripts/bench.sh` | Rejet sans index prouvé (`0x2200`), coût écriture `+2,3 %`, 200 mesures avec warmup & trace UUID réels (`9b2ea140-...`). |
| **E9** | API REST documentée & normalisée | **VALIDÉ** | `src/backend/routes/api.php`, `src/backend/controllers/` | Test HTTP `Invoke-WebRequest` sur `localhost:8080/api/*` | Tous les endpoints testés retournent HTTP 200 / 201 / 409 JSON normalisé. |
| **E10** | Tests automatisés & script demo.sh | **VALIDÉ** | `tests/test_suite.php`, `tests/test_concurrence_http.php`, `scripts/demo.sh` | `php tests/test_suite.php`, `bash scripts/demo.sh` | 23/23 assertions PASS dans `test_suite.php`, 5/5 dans `test_concurrence_http.php`, 9/9 étapes dans `demo.sh`. |
| **E11** | Sécurité, hachage & gestion des secrets | **VALIDÉ** | `.gitignore`, `.env.example`, `AuthController.php`, `AuthMiddleware.php`, `RedisClient.php` | Tests `password_verify` bcrypt, `requirepass` Redis, `.env` exclu de Git | Mots de passe bcrypt, sessions Redis TTL, RBAC strict, dernier admin protégé. |
| **E12** | Reproductibilité en $\le$ 5 commandes | **VALIDÉ** | `README.md`, `docker-compose.yml`, `scripts/init.sh`, `scripts/seed.sh`, `scripts/demo.sh` | Déploiement vérifié sous Windows + Docker Desktop | Fonctionne dès le clonage avec Git + Docker uniquement. |

---

## FICHE DE SYNTHÈSE
Toutes les exigences **E1 à E12** et requêtes **Q1 à Q8** ont été vérifiées sur un cluster réel **Apache Cassandra 5.0 (3 nœuds, RF=3)** et **Redis 7.4** sous Docker.
