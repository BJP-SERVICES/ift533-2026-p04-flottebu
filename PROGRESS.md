# SUIVI D'AVANCEMENT DU PROJET FLOTTEBUS (P04 — UE IFT533)
*Dernière mise à jour : 01 Décembre 2026*

| Phase | Intitulé | État | Vérification & Preuves Réelles |
|---|---|---|---|
| **Phase 0 & 1** | Audit initial & Architecture MVC / NoSQL | **TERMINÉ** | `AUDIT.md`, `src/backend/`, `src/frontend/`, `src/simulator/` |
| **Phase 2 & 3** | Docker 6 services, Pilotes CQL v4 & Modèle Q1–Q8 | **TERMINÉ** | `docker compose ps` (6 UP), `nodetool status` (3/3 `UN`), `scripts/init.cql`, `docs/modele/*.svg` |
| **Phase 4 à 7** | API REST PHP 8.2, RBAC/bcrypt, Gestion flotte | **TERMINÉ** | Endpoints `/api/*` testés HTTP 200/201/409, `AuthMiddleware` |
| **Phase 8 & 9** | GPS réel/simulé (200 cars/10s) & Redis `GEOSEARCH` 20 km | **TERMINÉ** | `flottebus_simulator` actif, `GET /api/gps/proximite` (8 cars trouvés < 20 km) |
| **Phase 10 à 12** | Espace Voyageur, LWT Paxos (`IF NOT EXISTS`) & ETA | **TERMINÉ** | `tests/test_concurrence_http.php` : 5/5 essais `[201, 409]` |
| **Phase 13** | Générateur massif reproductible (graine 42) | **TERMINÉ** | `data/generate.php` : 100 000 pos. en 35,91 s (2 785 pos/s, 2 Mo RAM, 0 erreur), mode `--mode=full` prêt |
| **Phase 14** | Expérience réelle de panne (`ONE`, `QUORUM`, `ALL`, Hinted Handoff) | **TERMINÉ** | `scripts/panne.sh` -> `results/panne_experiment.json` (ALL `0x1000` en panne, 31 lignes après reprise) |
| **Phase 15 à 17** | 4 Analyses E6, Benchmark SAI E8 & Extension TTL 30j | **TERMINÉ** | `scripts/bench.sh` -> `results/benchmarks/benchmark_results.json`, `agregats_horaires_car` |
| **Phase 18 & 19** | Tests automatisés & Reproductibilité <= 5 commandes | **TERMINÉ** | `tests/test_suite.php` (23/23 PASS), `scripts/demo.sh` (9/9 PASS), `scripts/init.sh`, `scripts/seed.sh` |
| **Phase 20 à 22** | README, Rapport PDF, PowerPoint PPTX/PDF & Audit E1–E12 | **TERMINÉ** | `README.md`, `LICENSE`, `docs/rapport/rapport.pdf` (23 pages), `docs/presentation/presentation.{pptx,pdf}`, `VALIDATION_FINALE.md` |
