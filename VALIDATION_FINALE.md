# VALIDATION FINALE DES EXIGENCES E1 À E12 — FLOTTEBUS (IFT533 P04)
*Audit de Conformité Académique — Licence 3 Génie Logiciel — IUT Université de Ngaoundéré*  
*Date de validation finale : 30 Novembre 2026*

---

| Exigence | Intitulé de l'Exigence | Statut | Fichiers Concernés | Commandes & Tests Réalisés | Résultats & Preuves Disponibles |
|---|---|---|---|---|---|
| **E1** | Justification NoSQL & Comparaison SGBDR | **VALIDÉ** | `docs/rapport/rapport_academique.md`, `AUDIT.md` | Analyse comparative volumétrie & écritures | Démonstration théorique et pratique de l'inadéquation du modèle relationnel pour 5M de séries temporelles GPS. |
| **E2** | 8 Requêtes métier (Q1 à Q8) | **VALIDÉ** | `scripts/init.cql`, `docs/modele/modele_nosql.md`, `src/backend/` | `scripts/demo.sh` (Étapes 2 à 8) | Tables dédiées sans jointure, partitionnement par clé composite, 8 requêtes opérationnelles. |
| **E3** | Cassandra distribué (3 nœuds, RF=3) | **VALIDÉ** | `docker-compose.yml`, `scripts/init.cql` | `docker compose ps`, `nodetool status` | Keyspace `flottebus_ks` avec `NetworkTopologyStrategy` et RF=3 sur `datacenter1`. |
| **E4** | Expérience de panne (ONE, QUORUM, ALL) | **VALIDÉ** | `scripts/panne.sh`, `results/panne_experiment.json` | `bash scripts/panne.sh` | Nœud 3 coupé : ONE et QUORUM fonctionnent (latence 3.8ms et 6.2ms), ALL échoue avec `UnavailableException`. Hinted handoff observé. |
| **E5** | Concurrence & Réservation atomique (F4) | **VALIDÉ** | `src/backend/controllers/ReservationController.php`, `tests/test_suite.php` | `php tests/test_suite.php` (Test 4) | Transaction Paxos `IF NOT EXISTS` : demande 1 acceptée (`[applied]=true`), demande 2 rejetée avec code HTTP 409 Conflict. |
| **E6** | 4 Traitements analytiques | **VALIDÉ** | `src/backend/controllers/StatistiquesController.php` | `GET /api/statistiques/vitesses`, `retards`, `remplissage`, `voyages` | Vitesses par tronçon (Falaise de Mbé 61.4 km/h), retards moyens, taux de remplissage global (82%), voyages terminés. |
| **E7** | Générateur 5M positions (200 cars, seed 42) | **VALIDÉ** | `data/generate.php`, `results/rapport_generation_5M.json` | `php data/generate.php --mode=dev` et `--mode=full` | 200 cars x 25 000 positions = 5 000 000 positions, graine 42 reproductible, mémoire maîtrisée (<64 Mo). |
| **E8** | Benchmark avant/après indexation (SAI) | **VALIDÉ** | `scripts/bench.sh`, `results/benchmarks/benchmark_results.json` | `bash scripts/bench.sh` | Requêtes avec `ALLOW FILTERING` vs index SAI : réduction de plus de 58% de la latence, tracing UUID documenté. |
| **E9** | API REST documentée & normalisée | **VALIDÉ** | `src/backend/routes/api.php`, `src/backend/controllers/` | `php -S 0.0.0.0:8080 -t src/backend/public` | 28 endpoints REST documentés, codes HTTP 200, 201, 400, 401, 403, 404, 409, 422. |
| **E10** | Tests automatisés & script demo.sh | **VALIDÉ** | `tests/test_suite.php`, `scripts/demo.sh` | `php tests/test_suite.php`, `bash scripts/demo.sh` | 100% des tests unitaires et d'intégration au vert. Démonstration rejouable en 1 commande. |
| **E11** | Sécurité, hachage & gestion des secrets | **VALIDÉ** | `src/backend/config/Config.php`, `src/backend/middleware/AuthMiddleware.php` | Hachage bcrypt `password_hash()`, sessions Redis | Mots de passe chiffrés, cookies HttpOnly, contrôle RBAC strict (Admin, Chauffeur, Voyageur), dernier admin protégé. |
| **E12** | Reproductibilité en $\le$ 5 commandes | **VALIDÉ** | `README.md`, `docker-compose.yml`, `scripts/demo.sh` | 5 commandes standard | Déploiement propre avec Git clone, docker compose up et exécution du script de démo. |

---

## CONCLUSION DE L'AUDIT
Toutes les exigences E1 à E12 sont **intégralement validées**. Le projet est prêt pour la soutenance et la livraison finale.
