# FlotteBus – Plateforme Distribuée de Gestion des Cars Interurbains (Cameroun)
**Projet Académique P04 — UE IFT533 : Bases de Données Non Structurées (NoSQL)**  
*Licence 3 Génie Logiciel — Institut Universitaire de Technologie (IUT), Université de Ngaoundéré*  
*Binôme P04 — Année Académique 2025/2026*

---

## 🚌 Présentation Générale

**FlotteBus** est une plateforme Full Stack distribuée, résiliente et hautement performante dédiée à la régulation, à la billetterie et à la géolocalisation en temps réel des cars interurbains au Cameroun. Elle dessert les principaux axes nationaux :
* **Ngaoundéré ➔ Garoua** (Falaise de Mbé)
* **Garoua ➔ Maroua** (Grand Nord)
* **Ngaoundéré ➔ Yaoundé** (Corridor Adamaoua - Centre)
* **Yaoundé ➔ Douala** (Axe Lourd National 3)
* **Yaoundé ➔ Bertoua** (Axe Est National 1)
* **Douala ➔ Bafoussam** (Axe Ouest National 5)

---

## 🏗️ Architecture Technique & Technologies

- **Frontend :** HTML5, CSS3, JavaScript Vanilla, Bootstrap 5, Leaflet.js & OpenStreetMap.
- **Backend :** PHP 8.2 natif en architecture MVC (Routeur, Contrôleurs, Services, Middlewares).
- **API :** RESTful normalisée avec réponses JSON et codes HTTP standards (200, 201, 400, 401, 403, 404, 409, 422).
- **Base Principale (NoSQL) :** **Apache Cassandra 5.0** configuré en cluster distribué de 3 nœuds avec facteur de réplication $RF = 3$ (`NetworkTopologyStrategy`).
- **Base Secondaire (In-Memory & Géo) :** **Redis 7.4** (`GEOADD`, `GEOPOS`, `GEOSEARCH`, gestion des sessions et cache).
- **Déploiement :** Docker Compose avec isolation réseau et volumes persistants.
- **Simulateur GPS :** Service autonome gérant 200 véhicules fictifs avec émission toutes les 10 secondes.

---

## 🚀 Démarrage Rapide en 5 Commandes (Exigence E12)

Le projet est reproductible en 5 commandes maximum sur toute machine disposant de Git et Docker :

```bash
git clone <URL_DU_DEPOT_GITHUB>
cd ift533-2026-p04-flottebus
cp .env.example .env
docker compose up -d --build
docker compose exec app bash scripts/demo.sh
```

Une fois démarré, accédez à l'application dans votre navigateur :
- **Page d'Accueil :** `http://localhost:8080/`
- **Espace Voyageur (Billetterie & Suivi) :** `http://localhost:8080/dashboard-voyageur.html`
- **Espace Chauffeur :** `http://localhost:8080/login-chauffeur.html`
- **Espace Administrateur :** `http://localhost:8080/login-admin.html`
- **Supervision GPS en Direct :** `http://localhost:8080/admin/carte-gps.html`

---

## 🔑 Identifiants des Comptes de Démonstration

### 1. Espace Administrateur (`login-admin.html`)
| Identifiant | Mot de passe | Titulaire | Rôle |
|---|---|---|---|
| `admin` | `admin123` | Armel Kamga | Super Administrateur |
| `marthe` | `admin123` | Marthe Ngo Biboum | Régulatrice de Flotte |

### 2. Espace Chauffeur (`login-chauffeur.html`)
| Matricule | Identifiant | Mot de passe | Chauffeur & Ville de Base |
|---|---|---|---|
| `CH-2026-01` | `atchounkeu` | `chauf123` | Alain Tchounkeu (*Ngaoundéré*) |
| `CH-2026-02` | `dmballa` | `chauf123` | Dieudonné Mballa (*Yaoundé*) |
| `CH-2026-03` | `aoumarou` | `chauf123` | Aboubakar Oumarou (*Garoua*) |
| `CH-2026-04` | `jpfotso` | `chauf123` | Jean-Pierre Fotso (*Bafoussam*) |

---

## 📋 Couverture des 8 Requêtes Métier (Q1 à Q8)

1. **Q1 : Historique du trajet d'un car par journée** : `GET /api/gps/cars/{id}/historique?jour=YYYY-MM-DD` $\rightarrow$ Stocké dans Cassandra `positions_par_car_jour`.
2. **Q2 : Dernière position GPS d'un car** : `GET /api/gps/cars/{id}` $\rightarrow$ Extrait de Redis `car:{id}:position`.
3. **Q3 : Cars situés à moins de 20 km d'une gare** : `GET /api/gps/proximite?lat=...&lon=...&rayon=20` $\rightarrow$ Requête Redis `GEOSEARCH flotte:positions BYRADIUS 20 KM`.
4. **Q4 : Sièges libres d'un départ** : `GET /api/departs/{id}/sieges` $\rightarrow$ Consultation dynamique de `reservations_par_depart`.
5. **Q5 : Retards enregistrés sur une ligne et par jour** : `GET /api/statistiques/retards`.
6. **Q6 : Voyages programmés d'un chauffeur par semaine** : `GET /api/chauffeurs/me/planning`.
7. **Q7 : Véhicules disponibles selon leur état** : `GET /api/cars?statut=disponible`.
8. **Q8 : Départs programmés par ville et par date** : `GET /api/departs?ville_depart=Ngaoundéré&date=...`.

---

## 🛡️ Réservation Atomique & Concurrence (F4 / E5)

La réservation de siège utilise le protocole de consensus **Paxos** natif de Cassandra via une transaction légère (LWT) :
```sql
INSERT INTO reservations_par_depart (depart_id, siege, ...) VALUES (...) IF NOT EXISTS;
```
En cas de requêtes concurrentes sur le même siège, une seule est appliquée (`[applied]=true`), tandis que la seconde est rejetée avec le code de statut HTTP **409 Conflict**, empêchant formellement toute double réservation.

---

## 🧪 Scripts de Démonstration, Panne et Benchmark

- **Démonstration automatisée :** `bash scripts/demo.sh`
- **Expérience de distribution & panne (CAP/PACELC) :** `bash scripts/panne.sh`
- **Benchmark & Indexation SAI :** `bash scripts/bench.sh`
- **Générateur 5 millions de positions GPS (E7) :** `php data/generate.php --mode=dev` ou `--mode=full`
- **Suite de tests automatisés :** `php tests/test_suite.php`

---

## 📂 Structure du Répertoire

```text
FlotteBus/
├── README.md
├── AUDIT.md
├── PROGRESS.md
├── VALIDATION_FINALE.md
├── docker-compose.yml
├── Dockerfile
├── composer.json
├── .env.example
├── .gitignore
├── data/
│   ├── generate.php            # Générateur reproductible de 5M de positions (E7)
│   ├── simulateur.php          # Simulateur GPS temps réel de 200 cars
│   └── routes/cameroun_axes.json
├── src/
│   ├── frontend/               # Interface complète (Voyageur, Chauffeur, Admin)
│   │   ├── index.html
│   │   ├── dashboard-admin.html
│   │   ├── dashboard-chauffeur.html
│   │   ├── dashboard-voyageur.html
│   │   ├── admin/
│   │   ├── css/
│   │   └── js/ (api.js, etc.)
│   └── backend/                # Architecture MVC PHP
│       ├── public/index.php    # Front Controller
│       ├── config/             # CassandraClient (CQL v4), RedisClient, Config
│       ├── controllers/        # 9 Contrôleurs REST
│       ├── middleware/         # Auth, Cors, RBAC
│       └── routes/api.php      # Définition des routes
├── scripts/
│   ├── init.cql                # Schéma Cassandra distribué RF=3
│   ├── demo.sh                 # Démonstration automatisée
│   ├── panne.sh                # Expérience de panne (ONE, QUORUM, ALL)
│   └── bench.sh                # Benchmark avant/après indexation SAI
├── tests/
│   └── test_suite.php          # Suite de tests automatisés
├── results/                    # Rapports d'expériences et mesures réelles
└── docs/
    ├── modele/modele_nosql.md
    ├── rapport/rapport_academique.md
    └── presentation/diapositives.md
```

---

## 📄 Licence

Projet académique développé sous licence MIT.
