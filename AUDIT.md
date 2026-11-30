# AUDIT COMPLET DU PROJET EXISTANT — FLOTTEBUS
**Projet Académique P04 — UE IFT533 : Bases de Données Non Structurées (NoSQL)**  
*Licence 3 Génie Logiciel — Institut Universitaire de Technologie (IUT), Université de Ngaoundéré*  
*Date de l'audit : Novembre 2026*  
*Auteur : Équipe d'Ingénierie Logicielle / Binôme P04*

---

## 1. INVENTAIRE DES FICHIERS ET DOSSIERS EXISTANTS

Le projet initialement livré comprend 26 fichiers sources organisés dans une architecture purement frontend :

### A. Pages HTML (Interfaces Utilisateur)
- `index.html` (12 935 octets) : Page d'accueil avec section héroïque, image de fond d'un car interurbain, dégradé bleu marine (`#102A43`), présentation des corridors nationaux (Yaoundé, Douala, Ngaoundéré, etc.) et deux boutons d'accès (Chauffeur et Administrateur).
- `login-chauffeur.html` (7 337 octets) : Formulaire de connexion chauffeur (matricule/identifiant + mot de passe), sans inscription publique, avec comptes de démonstration en un clic.
- `login-admin.html` (6 749 octets) : Formulaire de connexion administrateur (identifiant + mot de passe), sans inscription publique.
- `dashboard-chauffeur.html` (17 803 octets) : Espace chauffeur en mode consultation avec en-tête d'identité, carte du prochain départ, feuille de route, grille hebdomadaire et modale de navigation GPS avec Leaflet et redirection vers Google Maps.
- `dashboard-admin.html` (15 820 octets) : Tableau de bord administratif général avec 6 indicateurs statistiques (KPIs), tableau des départs imminents et raccourcis.
- `admin/cars.html` (13 089 octets) : Gestion de la flotte automobile (tableau, recherche, filtres par statut, modale d'ajout/modification et modale de suppression).
- `admin/chauffeurs.html` (15 500 octets) : Gestion des chauffeurs (matricules uniques, permis, téléphone, ville de base, activation/désactivation, modification).
- `admin/trajets.html` (16 949 octets) : Gestion des voyages interurbains (corridors camerounais, horaires, affectation car/chauffeur, tarif, statut).
- `admin/plannings.html` (19 483 octets) : Planification hebdomadaire avec modale d'affectation en 6 étapes, détection de conflit d'horaires et pré-sélection de la ville de base.
- `admin/carte-gps.html` (9 514 octets) : Carte interactive de supervision globale de la flotte (Leaflet OpenStreetMap), affichage des cars en transit et détection des positions réelles de smartphones.
- `admin/administrateurs.html` (13 141 octets) : Gestion des comptes administrateurs avec règle de sécurité interdisant la suppression ou désactivation du dernier administrateur actif.

### B. Feuilles de Style CSS
- `css/style.css` (8 941 octets) : Variables de charte graphique (`--fb-navy: #102A43`, `--fb-primary: #1976D2`, etc.), typographie (Google Fonts *Inter* & *Poppins*), badges de statuts, boutons et composants communs.
- `css/auth.css` (4 495 octets) : Design des cartes d'authentification, effets de transparence/glassmorphism et badges de démonstration.
- `css/dashboard.css` (10 104 octets) : Layouts de la barre latérale rétractable (sidebar), cartes statistiques, pulse radar GPS et styles responsifs.

### C. Scripts JavaScript (Frontend)
- `js/data.js` (27 675 octets) : Couche de simulation de persistance locale (`LocalStorage`), coordonnées géographiques des villes du Cameroun, table des distances routières, formule de Haversine, détection anti-conflit et gestionnaire de clés.
- `js/auth.js` (6 833 octets) : Authentification simulée (`SessionStorage`), contrôle d'accès par rôle (`requireAuth`), redirections et système de notifications toast.
- `js/admin.js` (6 100 octets) : Calcul des statistiques et affichage des prochains voyages sur le tableau de bord admin.
- `js/chauffeur.js` (23 303 octets) : Logique de l'espace chauffeur, calculs de semaines, affichage du prochain départ, intégration de la géolocalisation HTML5 (`navigator.geolocation`) et génération du lien de guidage Google Maps.
- `js/cars.js` (8 621 octets) : Gestionnaire des véhicules (CRUD, filtres, recherche).
- `js/chauffeurs.js` (10 989 octets) : Gestionnaire des chauffeurs (création, activation, suspension).
- `js/trajets.js` (12 501 octets) : Gestionnaire des départs et des lignes interurbaines.
- `js/plannings.js` (15 175 octets) : Planification par chauffeur, navigation par semaine et alerte de conflit.
- `js/carte-gps.js` (9 527 octets) : Carte Leaflet admin, tracé des routes et positionnement des cars.
- `js/administrateurs.js` (10 151 octets) : Gestion des profils de direction.

---

## 2. UTILISATION DU LOCALSTORAGE & SESSIONSTORAGE

Actuellement, le frontend stocke ses données de simulation dans le navigateur à travers six clés :
1. `flottebus_cars` : Tableau JSON des véhicules (8 cars initiaux : Toyota Coaster, Mercedes Tourismo, Yutong, etc.).
2. `flottebus_chauffeurs` : Tableau JSON des chauffeurs (5 conducteurs avec matricules `CH-2026-XX`, villes de rattachement, permis et statuts).
3. `flottebus_trajets` : Tableau JSON des trajets programmés avec villes de départ, d'arrivée, dates, heures, IDs de car et de chauffeur.
4. `flottebus_admins` : Tableau JSON des administrateurs (2 comptes initiaux : `admin` et `marthe`).
5. `flottebus_gps_positions` : Dictionnaire JSON des dernières positions GPS reçues des smartphones (`{lat, lng, accuracy, updatedAt}`).
6. `flottebus_session` (SessionStorage) : Profil connecté (`id`, `nom`, `prenom`, `role: 'admin'|'chauffeur'`).

**Diagnostic de transition :**  
Toutes les fonctions de lecture/écriture de `js/data.js` et `js/auth.js` doivent être progressivement déportées vers un client API REST (`js/api.js`) pointant vers le backend PHP, qui exploitera **Apache Cassandra 5.0** (données volumineuses, historiques, plannings, réservations) et **Redis 7.4** (positions temps réel, GEOSEARCH, sessions et cache).

---

## 3. AUDIT DU SYSTÈME D'AUTHENTIFICATION & SÉCURITÉ

- **Existant :** Authentification purement simulée côté client via comparaison de chaînes de caractères en clair dans le LocalStorage.
- **Faiblesses identifiées :**
  - Mots de passe stockés en clair (`admin123`, `chauf123`).
  - Aucun jeton cryptographique de session (JWT ou cookie de session serveur sécurisé).
  - Contrôle d'accès facilement contournable côté client en modifiant la variable `flottebus_session`.
- **Exigences Phase 5 :**
  - Hachage sécurisé bcrypt/Argon2id avec `password_hash()` et `password_verify()`.
  - Sessions serveur stockées dans Redis avec cookies `HttpOnly`, `SameSite=Strict` et protection CSRF.
  - Contrôle d'accès strict côté serveur sur chaque route `/api/*`.
  - Conservation de la règle d'interdiction de création publique de comptes chauffeurs/administrateurs.
  - Ajout du troisième profil : **Voyageur** avec référence de réservation unique.

---

## 4. AUDIT DE LA GESTION MÉTIER (CARS, CHAUFFEURS, TRAJETS, PLANNINGS)

- **Points forts actuels :**
  - Données contextuelles et réalistes adaptées au réseau interurbain camerounais.
  - Règles d'intégrité déjà conceptualisées : protection contre la suppression d'un véhicule/chauffeur assigné à un trajet, unicité du matricule, protection du dernier admin actif.
  - Pré-sélection de la ville de rattachement du chauffeur pour le départ.
- **Limites à corriger pour le P04 :**
  - La détection de conflit d'horaires n'interdit que les horaires strictement identiques (`date` et `heure` égales). Or, un car ou chauffeur faisant Ngaoundéré-Garoua à 07h30 (durée ~4h) ne peut pas être affecté à un autre voyage à 09h00. Une détection de chevauchement sur la plage horaire estimée est indispensable.
  - Pas de gestion des réservations de sièges passagers (exigence F4).
  - Absence de calcul analytique d'ETA basé sur les tronçons routiers réels (exigence F5).

---

## 5. AUDIT DU SYSTÈME GPS ET DE LA CARTOGRAPHIE

- **Existant :**
  - Intégration de Leaflet 1.9.4 et OpenStreetMap (sans dépendance payante).
  - Utilisation de `navigator.geolocation.getCurrentPosition` côté chauffeur.
  - Lien direct de guidage vocal via Google Maps (`/maps/dir/?api=1&destination=...`).
  - Coordonnées réelles des 10 principales villes du Cameroun.
- **Exigences P04 à implémenter :**
  - Transmission périodique automatique toutes les 10 secondes au backend.
  - Stockage temps réel dans Redis (`GEOADD flotte:positions longitude latitude car_id`).
  - Archivage historique dans Cassandra (`positions_par_car_jour`).
  - Recherche géospatiale des cars à moins de 20 km d'une gare via `GEOSEARCH flotte:positions FROMLONLAT lon lat BYRADIUS 20 KM`.
  - Simulateur indépendant de **200 cars** générant des positions sur les axes routiers majeurs.
  - Générateur massif de **5 000 000 de positions GPS** (25 000 par car, graine 42).

---

## 6. INVENTAIRE DE L'ENVIRONNEMENT MATÉRIEL ET LOGICIEL DE L'HÔTE

L'inspection de la machine hôte a donné les résultats suivants :
- **Système d'exploitation :** Microsoft Windows 10/11 x64.
- **Processeur (CPU) :** Intel(R) Core(TM) i5-6300U CPU @ 2.40 GHz (2 cœurs physiques, 4 processeurs logiques).
- **Mémoire RAM :** 8 265 380 Ko (~8,07 Go) dont ~1 048 888 Ko (~1,02 Go) de mémoire physique libre actuellement.
- **Espace disque (C:) :** 203,9 Go utilisés, 51,4 Go disponibles.
- **Outils installés :**
  - Git : `2.56.0.windows.4` (Opérationnel, point de restauration Git initial créé).
  - Docker / Docker Desktop : Non présent dans le PATH de l'utilisateur.
  - WSL (Windows Subsystem for Linux) : Exécutable présent, mais aucune distribution Linux active installée.
  - PHP / Composer : Non installés dans le PATH Windows.

### Analyse d'ingénierie & Recommandation d'architecture :
1. La machine d'évaluation ou de production cible fonctionnera avec Docker Desktop ou sous Linux. Le projet doit fournir un `docker-compose.yml`, des `Dockerfile`, des configurations Cassandra/Redis et des scripts complets, industrialisés et portables.
2. Un cluster Cassandra de 3 nœuds (chacun allouant typiquement 1 à 2 Go de JVM Heap) plus Redis et PHP sur une machine de 8 Go de RAM globale avec ~1 Go libre nécessite un dimensionnement précis des paramètres JVM (`MAX_HEAP_SIZE=512M`, `HEAP_NEWSIZE=128M`) dans les fichiers de configuration de Cassandra afin d'éviter tout écroulement par manque de mémoire (OOM).
3. Le code source PHP (MVC, repositories, services, contrôleurs, API REST), les scripts de migration CQL, le générateur de 5 millions de positions et les suites de tests doivent être écrits de manière rigoureuse, autonome et testable.

---

## 7. MATRICE D'ALIGNEMENT AVEC LE SUJET P04 (IFT533)

| Exigence Sujet | Description | État Actuel | Plan d'Action |
|---|---|---|---|
| **E1** | Justification NoSQL vs Relationnel | Documenté sommairement | Chapitre dédié dans rapport & docs/ |
| **E2 / Q1-Q8** | 8 Requêtes métier Cassandra & Redis | Non implémenté | Tables CQL dédiées et routes API REST |
| **E3** | Cluster Cassandra 3 nœuds (RF=3) | Non implémenté | `docker-compose.yml` avec 3 nœuds Cassandra 5.0 |
| **E4** | Expérience de panne (ONE, QUORUM, ALL) | Non implémenté | Script `scripts/panne.sh` et mesures |
| **E5 / F4** | Réservation atomique (LWT `IF NOT EXISTS`) | Non implémenté | Table `reservations_par_depart` & test HTTP 409 |
| **E6** | 4 Traitements analytiques | Non implémenté | Calculs vitesse, retards, taux de remplissage |
| **E7** | Générateur 5M positions (200 cars, graine 42) | Non implémenté | Script `data/generate.php` optimisé |
| **E8** | Benchmark avant/après indexation (SAI) | Non implémenté | Script `scripts/bench.sh` et tracing CQL |
| **E9** | API REST documentée (OpenAPI) | Non implémenté | Architecture MVC PHP & documentation Swagger |
| **E10** | Tests automatisés & script `demo.sh` | Non implémenté | `scripts/demo.sh` et suite de tests |
| **E11** | Sécurité, authentification et secrets | Partiel (Frontend) | Hachage bcrypt, sessions Redis, RBAC |
| **E12** | Reproductibilité en $\le$ 5 commandes | Non implémenté | Procédure standard `docker compose up` |

---

## 8. CONCLUSION DE LA PHASE 0
L'audit est complet. Le point de restauration initial Git a été posé (`commit f369fe5`). Les forces visuelles et fonctionnelles du frontend sont préservées, et les besoins backend, NoSQL et distribués sont clairement cartographiés.  
**Validation de la Phase 0 : OK.** Passage à la Phase 1 (Architecture technique & arborescence).
