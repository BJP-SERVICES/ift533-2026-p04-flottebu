# FlotteBus — Suivi et Gestion Distribuée des Cars Interurbains au Cameroun

**Projet Académique P04 — UE IFT533 : Bases de Données Non Structurées (NoSQL)**  
*Licence 3 Génie Logiciel (GL3) — Institut Universitaire de Technologie (IUT), Université de Ngaoundéré*  
*Année Académique : 2025 – 2026*  
*Dépôt officiel : [https://github.com/ShadowcodeAcademy/ift533-2026-p04-flottebus](https://github.com/ShadowcodeAcademy/ift533-2026-p04-flottebus)*

---

## 1. Présentation de FlotteBus

**FlotteBus** est une application web Full Stack distribuée dédiée à la gestion opérationnelle, à la billetterie sans double attribution et au suivi géospatial en temps réel des cars interurbains au Cameroun.

Le système couvre six corridors nationaux majeurs :
1. **Ngaoundéré ➔ Garoua** (incluant la traversée de la Falaise de Mbé et Dang)
2. **Garoua ➔ Maroua** (axe du Grand Nord)
3. **Ngaoundéré ➔ Yaoundé** (corridor Adamaoua – Centre)
4. **Yaoundé ➔ Douala** (Axe Lourd Nationale 3, Pont sur la Sanaga)
5. **Yaoundé ➔ Bertoua** (axe Est)
6. **Douala ➔ Bafoussam** (axe Ouest)

---

## 2. Auteurs (Binôme P04)

| Membre | Nom & Prénom | Matricule | Parcours |
|---|---|---|---|
| Membre 1 | *À compléter avant dépôt final* | *À compléter* | L3 Génie Logiciel — IUT Ngaoundéré |
| Membre 2 | *À compléter avant dépôt final* | *À compléter* | L3 Génie Logiciel — IUT Ngaoundéré |

---

## 3. Objectifs et Fonctionnalités (F1 à F5)

- **F1 — Suivi GPS Chauffeur en temps réel :** Capture des coordonnées du smartphone via l'API HTML5 `Geolocation` toutes les 10 secondes et bouton de guidage Google Maps.
- **F2 — Simulateur autonome de 200 véhicules :** Génération continue de positions toutes les 10 secondes sur les 6 axes routiers camerounais (`data/simulateur.php` / `src/simulator/simulateur.php`).
- **F3 — Supervision et recherche géospatiale :** Carte interactive Leaflet/OpenStreetMap, détection des véhicules dans un rayon de 20 km autour des gares (`Redis GEOSEARCH`).
- **F4 — Réservation atomique sans double attribution :** Plan interactif des sièges et transaction légère Cassandra Paxos (`INSERT ... IF NOT EXISTS`) rejetant toute collision concurrente en **HTTP 409 Conflict**.
- **F5 — Calcul dynamique de l'ETA :** Estimation de l'heure d'arrivée restante selon la distance routière (facteur de sinuosité 1,25) et la vitesse courante en mémoire.
- **Gestion complète de la flotte (Admin) :** CRUD Cars, Chauffeurs, Administrateurs (protection du dernier administrateur actif), Trajets avec détection de chevauchements horaires, et 4 tableaux de bord analytiques (E6).

---

## 4. Technologies Utilisées

| Couche | Technologie retenue | Rôle exact |
|---|---|---|
| **Frontend** | HTML5, CSS3, Bootstrap 5, JS Vanilla, Leaflet.js | Interfaces Voyageur, Chauffeur et Administrateur |
| **Backend** | PHP 8.2 natif (MVC : Routeur, Contrôleurs, Middlewares) | API REST JSON, client CQL v4 & client RESP natifs |
| **Base Principale** | **Apache Cassandra 5.0** (3 nœuds, $RF = 3$) | Séries temporelles GPS, départs, réservations LWT, analytique |
| **Base Secondaire** | **Redis 7.4** (`redis:7.4-alpine`, persistance AOF) | Index géospatial (`GEOADD`/`GEOSEARCH`), position temps réel, sessions |
| **Conteneurisation** | Docker & Docker Compose | Orchestration reproductible de 6 services isolés |

---

## 5. Architecture Technique

Le système repose sur une architecture distribuée hybride à quatre niveaux :
1. **Couche Présentation (`src/frontend/`) :** Trois portails dédiés (*Voyageur*, *Chauffeur*, *Administrateur*) communicant via `js/api.js`.
2. **Couche Métier & API (`src/backend/`) :** Front Controller PHP (`src/backend/public/index.php`), routeur REST, middlewares CORS/RBAC, 9 contrôleurs et pilotes TCP natifs (`CassandraClient.php` en protocole binaire CQL v4 et `RedisClient.php` en RESP).
3. **Couche Données Distribuées :** Cluster Cassandra de 3 nœuds (`cassandra-1`, `cassandra-2`, `cassandra-3`) configuré avec `NetworkTopologyStrategy` ($RF = 3$ sur `datacenter1`) + nœud `redis` protégé par mot de passe.
4. **Couche Ingestion (`data/`, `src/simulator/`) :** Simulateur continu des 200 cars et générateur massif reproductible (seed 42).

Les schémas vectoriels détaillés sont disponibles dans [docs/modele/architecture_flottebus.svg](docs/modele/architecture_flottebus.svg) et [docs/modele/modele_donnees_cassandra_redis.svg](docs/modele/modele_donnees_cassandra_redis.svg).

---

## 6. Justification de Cassandra et Redis face à SQL

| Critère | SGBD Relationnel (MySQL/PostgreSQL) | Architecture FlotteBus (Cassandra 5.0 + Redis 7.4) |
|---|---|---|
| **Écritures GPS massives (200 cars / 10 s)** | Goulot d'étranglement sur verrous d'index B-Tree | Moteur LSM-Tree séquentiel sans verrou distribué (2 785 pos/s en lots mono-partition sur portable) |
| **Volumétrie historique (5M lignes)** | Croissance des index ralentissant les insertions | Partitionnement horizontal distribué `(car_id, jour)` avec clustering `horodatage DESC` |
| **Recherche spatiale (< 20 km)** | Calcul trigonométrique coûteux | Géohashing 52-bit natif en RAM (`GEOSEARCH BYRADIUS`) en complexité $O(N + \log M)$ |
| **Concurrence des sièges** | Verrouillage pessimiste `SELECT FOR UPDATE` bloquant | Consensus distribué Paxos LWT (`IF NOT EXISTS`) garanti sans point unique de défaillance |
| **Tolérance aux pannes** | Arrêt du maître = interruption d'écriture | Cluster $RF=3$ tolérant la perte d'un nœud pour `ONE` et `QUORUM` + rattrapage par Hinted Handoff |

---

## 7. Modèle de Données NoSQL et 8 Requêtes Métier (Q1 à Q8)

Modélisation strictement guidée par les requêtes (zéro `JOIN`, zéro `ALLOW FILTERING` en production grâce à la dénormalisation et aux index SAI) :

| Requête | Besoin métier | Table Cassandra / Structure Redis | Clé / Commande |
|---|---|---|---|
| **Q1** | Historique GPS d'un car sur un jour | `positions_par_car_jour` | `PK ((car_id, jour), horodatage DESC)` |
| **Q2** | Dernière position d'un car | Redis `car:{id}:position` + `flotte:positions` | `HGETALL` / `GEOPOS` |
| **Q3** | Cars à moins de 20 km d'une gare | Redis `flotte:positions` | `GEOSEARCH ... BYRADIUS 20 KM ASC` |
| **Q4** | Sièges libres d'un départ (et LWT) | `reservations_par_depart` | `PK ((depart_id), siege)` |
| **Q5** | Retards enregistrés par ligne/jour | `retards_par_ligne_jour` & `statistiques_par_ligne_jour` | `PK ((ligne_id, jour), trajet_id)` |
| **Q6** | Planning hebdomadaire d'un chauffeur | `trajets_par_chauffeur_semaine` & `trajets` | `PK ((chauffeur_id, annee_semaine), ...)` |
| **Q7** | Véhicules disponibles selon état | `cars` & `cars_par_etat` | `PK ((statut), car_id)` |
| **Q8** | Départs programmés par ville et date | `departs_par_ville_jour` | `PK ((ville_depart, date_trajet), heure_depart, ...)` |

---

## 8. Documentation API REST

Base URL : `http://localhost:8080/api` — Réponses normalisées JSON (`success`, `message`, `data` / `error`). Codes HTTP : `200`, `201`, `400`, `401`, `403`, `404`, `409`, `422`.

- **Authentification :** `POST /api/auth/login`, `POST /api/auth/logout`, `GET /api/auth/me`
- **Flotte (Admin) :** `GET|POST /api/cars`, `GET|PUT|DELETE /api/cars/{id}`
- **Chauffeurs (Admin) :** `GET|POST /api/chauffeurs`, `PUT|DELETE /api/chauffeurs/{id}`
- **Administrateurs :** `GET|POST /api/administrateurs`, `PUT|DELETE /api/administrateurs/{id}`
- **Trajets & Plannings :** `GET|POST /api/trajets`, `PUT /api/trajets/{id}`, `POST /api/trajets/{id}/annuler`, `GET /api/plannings`, `GET /api/chauffeurs/me/planning`
- **GPS & Temps réel :** `POST /api/gps/position`, `GET /api/gps/cars`, `GET /api/gps/cars/{id}`, `GET /api/gps/cars/{id}/historique`, `GET /api/gps/proximite`, `GET /api/gps/cars/{id}/eta`
- **Billetterie & LWT :** `GET /api/departs`, `GET /api/departs/{id}/sieges`, `POST /api/reservations`, `GET /api/reservations/{id}`
- **Analytique (E6) & Santé :** `GET /api/statistiques/dashboard`, `vitesses`, `retards`, `remplissage`, `voyages`, `GET /api/health`

---

## 9. Prérequis, Installation & Reproductibilité (5 Commandes Max — E12)

**Prérequis uniques :** **Git** et **Docker** (Docker Desktop sous Windows avec WSL 2 ou Docker Engine sous Linux ; 8 Go RAM recommandés).

```bash
git clone https://github.com/ShadowcodeAcademy/ift533-2026-p04-flottebus.git
cd ift533-2026-p04-flottebus
cp .env.example .env
docker compose up -d --build
docker compose exec app bash scripts/init.sh && docker compose exec app bash scripts/seed.sh && docker compose exec app bash scripts/demo.sh
```

*(Sous Windows PowerShell : `copy .env.example .env`, puis exécuter `init.sh`, `seed.sh` et `demo.sh` séparément ou avec `;`).*

**Accès Web :**
- Accueil : `http://localhost:8080/`
- Espace Voyageur : `http://localhost:8080/dashboard-voyageur.html`
- Espace Chauffeur : `http://localhost:8080/login-chauffeur.html`
- Espace Administrateur : `http://localhost:8080/login-admin.html`

---

## 10. Identifiants Fictifs de Démonstration

| Rôle | Identifiant / Matricule | Mot de passe | Titulaire fictif |
|---|---|---|---|
| **Administrateur** | `admin` | `admin123` | Armel Kamga (Super Admin) |
| **Administrateur** | `marthe` | `admin123` | Marthe Ngo Biboum |
| **Chauffeur** | `CH-2026-01` (ou `atchounkeu`) | `chauf123` | Alain Tchounkeu (Ngaoundéré) |
| **Chauffeur** | `CH-2026-02` (ou `dmballa`) | `chauf123` | Dieudonné Mballa (Yaoundé) |
| **Chauffeur** | `CH-2026-03` (ou `aoumarou`) | `chauf123` | Aboubakar Oumarou (Garoua) |

---

## 11. Génération des Données, Tests, Expériences et Résultats Réels

### Commandes d'évaluation
- **Initialisation & Peuplement :** `docker compose exec app bash scripts/init.sh` puis `docker compose exec app bash scripts/seed.sh`
- **Démonstration automatique (9 étapes) :** `docker compose exec app bash scripts/demo.sh`
- **Suite de tests automatisés :** `docker compose exec app php tests/test_suite.php` (23/23 assertions PASS)
- **Test HTTP parallèle de concurrence LWT :** `docker compose exec app php tests/test_concurrence_http.php` (5/5 essais `[201, 409]`)
- **Expérience de panne réelle (depuis l'hôte Docker) :** `bash scripts/panne.sh`
- **Benchmark indexation SAI :** `docker compose exec app bash scripts/bench.sh`
- **Générateur de données GPS :**
  - Mode développement : `docker compose exec app php data/generate.php --mode=dev`
  - Mode complet 5 000 000 positions (seed 42) : `docker compose exec app php data/generate.php --mode=full`

### Résultats Réels Mesurés sur le Cluster (01/12/2026)

1. **Expérience de Panne (`results/panne_experiment.json`) — Cluster 3 nœuds, RF=3 :**
   - **État nominal (3/3 nœuds `UN`, 15 écritures/niveau) :** `ONE` 15/15 (moy. 12,56 ms), `QUORUM` 15/15 (moy. 24,26 ms), `ALL` 15/15 (moy. 14,12 ms).
   - **Panne de `cassandra-3` (`DN`, 2/3 nœuds `UN`) :**
     - `ONE` : **15/15 succès** (moy. 4,41 ms, P95 11,15 ms)
     - `QUORUM` : **15/15 succès** (moy. 9,98 ms, P95 18,07 ms — quorum 2/3 atteint)
     - `ALL` : **0/15 succès, 15 échecs** (`Cassandra CQL Error [0x1000]: Cannot achieve consistency level ALL`)
   - **Reprise après redémarrage de `cassandra-3` :** retour à 3/3 `UN`, lecture `CONSISTENCY_ALL` réussie (**31 lignes visibles**), **Hinted Handoff validé**.
2. **Concurrence HTTP LWT (`results/concurrence_experiment.json`) :** 5/5 essais parallèles `curl_multi` ont attribué exactement 1 place (`201 Created`) et rejeté le concurrent (`409 Conflict`).
3. **Générateur GPS (`results/rapport_generation_5M.json`) :** Test validé à **100 000 positions** (200 cars $\times$ 500 positions, graine 42) insérées en **35,91 s** soit **2 785 pos/s**, pic RAM **2 Mo**, **0 erreur de lot**.
4. **Benchmark Indexation SAI (`results/benchmarks/benchmark_results.json`) :**
   - Rejet confirmé sans index ni `ALLOW FILTERING` (erreur CQL `0x2200`).
   - Coût d'écriture SAI sur 500 lignes : `+2,3 %` sur `bench_cars` (`9104,95 ms` vs `8897,40 ms`).
   - Sur 500 lignes en mémoire à faible sélectivité (100 lignes retournées, soit 20 % de la table), `ALLOW FILTERING` en RAM est plus rapide (`30,08 ms` vs `49,59 ms` pour la double lecture distribuée SAI) — résultat documenté et analysé dans le rapport (section 12).

---

## 12. Procédure de Test Croisé (Binôme Évaluateur — Phase 6)

1. Cloner le dépôt et copier `.env.example` vers `.env`.
2. Lancer `docker compose up -d --build` et vérifier `docker compose exec cassandra-1 nodetool status` (3 nœuds `UN`).
3. Exécuter `init.sh`, `seed.sh`, `demo.sh`, `tests/test_suite.php` et `tests/test_concurrence_http.php`.
4. Ouvrir `http://localhost:8080/dashboard-voyageur.html`, réserver un siège et vérifier qu'une seconde tentative sur le même siège échoue en `409 Conflict`.
5. Vérifier dans `http://localhost:8080/admin/carte-gps.html` que les 200 cars simulés se déplacent et que la recherche `GEOSEARCH` 20 km renvoie les cars à proximité de Ngaoundéré.

---

## 13. Limites Connues

- Sur une machine hôte de 8 Go RAM / 2 cœurs (avec heap Cassandra limité à `512M` par nœud), le mode `--mode=full` (5 millions de positions) prend environ 30 minutes en mono-processus (optimisable via l'option `--start-car`).
- L'authentification interne Cassandra (`AllowAllAuthenticator`) est conservée par défaut dans l'image officielle du `docker-compose.yml` pour garantir l'initialisation idempotente sans modifier la configuration du cluster, tandis que Redis et l'application REST imposent une authentification stricte (bcrypt + `requirepass`).
- La sauvegarde locale `data/cassandra_store.json` n'est activée qu'en mode dégradé hors Docker.

---

## 14. Structure du Projet

```text
FlotteBus/
├── README.md
├── LICENSE                         # Licence MIT
├── AUDIT.md
├── PROGRESS.md
├── VALIDATION_FINALE.md
├── docker-compose.yml
├── Dockerfile
├── composer.json
├── .env.example
├── .gitignore
├── .gitattributes
├── data/
│   ├── generate.php                # Générateur 5M positions (graine 42, UNLOGGED BATCH)
│   ├── simulateur.php              # Simulateur temps réel 200 cars (cycle 10 s)
│   ├── seed_data.php               # Peuplement initial Cassandra + Redis
│   └── routes/cameroun_axes.json
├── src/
│   ├── frontend/                   # Pages HTML, CSS, JS, Bootstrap, Leaflet
│   ├── simulator/simulateur.php    # Point d'entrée structuré du simulateur
│   └── backend/                    # API REST PHP 8.2 MVC + clients natifs CQL v4 & RESP
├── scripts/
│   ├── init.cql                    # Schéma keyspace RF=3, tables Q1-Q8, index SAI
│   ├── init.sh                     # Application idempotente du schéma
│   ├── seed.sh                     # Peuplement des données de démo
│   ├── demo.sh                     # Démonstration automatisée en 9 étapes
│   ├── panne.sh                    # Expérience réelle de panne ONE/QUORUM/ALL
│   └── bench.sh                    # Benchmark comparatif ALLOW FILTERING vs SAI
├── tests/
│   ├── test_suite.php              # 23 assertions automatisées
│   └── test_concurrence_http.php   # 5 essais parallèles curl_multi (201 vs 409)
├── results/                        # Rapports JSON réels mesurés
└── docs/
    ├── modele/                     # Modélisation NoSQL + schémas SVG
    ├── rapport/                    # Sources et rapport.pdf
    └── presentation/               # presentation.pptx et presentation.pdf
```

---

## Licence

Projet distribué sous licence **MIT** — voir le fichier [LICENSE](LICENSE).
