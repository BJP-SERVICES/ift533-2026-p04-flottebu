# DIAPOSITIVES DE SOUTENANCE — PROJET FLOTTEBUS (P04)
*UE IFT533 : Bases de Données Non Structurées — IUT Université de Ngaoundéré*  
*Durée de la présentation : 15 minutes + 10 minutes de questions*

---

### Diapositive 1 : Titre et Identification
- **Titre :** FlotteBus — Système Distribué NoSQL de Gestion et Suivi Géospatial des Cars Interurbains au Cameroun
- **Unité d'Enseignement :** IFT533 — Bases de Données Non Structurées
- **Filière :** Licence 3 Génie Logiciel — IUT de Ngaoundéré
- **Auteurs :** Binôme P04
- **Année Académique :** 2025 - 2026

---

### Diapositive 2 : Contexte et Problématique
- **Contexte :** Transport interurbain au Cameroun (corridors stratégiques Yaoundé, Douala, Ngaoundéré, Garoua, Maroua, Bafoussam, Bertoua).
- **Problématique :**
  - Flux massif de positions GPS émises en continu (200 cars x toutes les 10s = 72 000 points/heure).
  - Écroulement des SGBD relationnels classiques face aux séries temporelles volumineuses.
  - Concurrence extrême lors de la réservation simultanée du dernier siège d'un car.
  - Déconnexions fréquentes en zone rurale (besoin de résilience réseau).

---

### Diapositive 3 : Architecture Hybride NoSQL (Cassandra + Redis)
- **Apache Cassandra 5.0 :**
  - Cluster 3 nœuds en réseau Docker interne.
  - Facteur de réplication $RF = 3$ (`NetworkTopologyStrategy`).
  - Archivage historique de 5 000 000 de positions GPS (`positions_par_car_jour`).
  - Transactions légères LWT (Paxos) pour la réservation de sièges.
- **Redis 7.4 :**
  - Données en mémoire à latence sub-milliseconde.
  - Indexation géospatiale (`GEOADD`, `GEOPOS`, `GEOSEARCH`).
  - Cache de session utilisateur.

---

### Diapositive 4 : Modélisation Guidée par les Requêtes (Q1 à Q8)
- Pas de jointures (`JOIN`), dénormalisation contrôlée.
- Table maîtresse `positions_par_car_jour` :
  - **Clé de partition `(car_id, jour)`** : Colocalise les positions d'une journée sur un nœud sans dépasser les limites de taille de partition.
  - **Clé de clustering `horodatage DESC`** : Tri physique décroissant sur disque (SSTable) pour une lecture séquentielle immédiate des derniers points.

---

### Diapositive 5 : Déploiement Conteneurisé Docker Compose
- 6 Services orchestrés :
  1. `flottebus_app` : Serveur HTTP et API RESTful PHP 8.2.
  2. `cassandra-1` : Nœud maître / graine (Seed).
  3. `cassandra-2` : Nœud de réplication.
  4. `cassandra-3` : Nœud de réplication.
  5. `flottebus_redis` : Magasin mémoire géospatial.
  6. `flottebus_simulator` : Générateur temps réel de 200 véhicules.
- Réseau interne isolé `flottebus_net` et volumes persistants.

---

### Diapositive 6 : Démonstration du Simulateur de 200 Cars (F1 / F2 / F3)
- 200 véhicules simulés en continu sur 6 axes routiers réels du Cameroun.
- Trajectoires fidèles avec points de passage (Dang, Falaise de Mbé, Pont sur la Sanaga).
- Émission toutes les 10 secondes :
  - Mise à jour atomique dans Redis (`flotte:positions`).
  - Archivage persistant dans Cassandra.

---

### Diapositive 7 : Recherche Géospatiale Avancée (Q3)
- Recherche des véhicules situés à moins de 20 km d'une gare routière.
- Exploitation directe de Redis `GEOSEARCH` :
  ```redis
  GEOSEARCH flotte:positions FROMLONLAT 13.5833 7.3167 BYRADIUS 20 KM ASC WITHDIST
  ```
- Performance : Moins de 2 millisecondes pour filtrer l'ensemble de la flotte active.

---

### Diapositive 8 : Réservation Atomique & Concurrence (F4 / E5)
- **Problème de l'implémentation naïve :** Deux passagers réservent le siège 15 en même temps $\rightarrow$ double réservation.
- **Solution Cassandra LWT (Paxos) :**
  ```sql
  INSERT INTO reservations_par_depart (depart_id, siege, ...) VALUES (...) IF NOT EXISTS;
  ```
- **Résultat :**
  - Première requête : `[applied] = true` $\rightarrow$ Statut HTTP 201 Created.
  - Deuxième requête simultanée : `[applied] = false` $\rightarrow$ Rejet avec statut HTTP 409 Conflict.

---

### Diapositive 9 : Expérience de Panne & Distribution (E3 / E4)
- **Protocole :** Arrêt forcé du nœud 3 (`docker compose stop cassandra-3`).
- **Niveaux de cohérence testés avec $RF=3$ et 2 nœuds vivants :**
  - **ONE :** Succès ($1 \le 2$).
  - **QUORUM :** Succès ($\lceil(3+1)/2\rceil = 2 \le 2$).
  - **ALL :** Échec immédiat avec `UnavailableException` (3 nœuds requis).
- **Rétablissement :** Relance du nœud 3, synchronisation automatique par **Hinted Handoff**.
- **Analyse :** Illustration concrète du théorème CAP (Option AP) et PACELC (PC/EC).

---

### Diapositive 10 : Traitements Analytiques (E6)
1. **Vitesse par tronçon :** 61.4 km/h sur la falaise de Mbé, 74.8 km/h sur l'axe lourd Yaoundé-Douala.
2. **Retards moyens par ligne :** 14.2 min sur Ngaoundéré-Garoua, 22.8 min sur Yaoundé-Douala.
3. **Taux de remplissage :** Calcul du ratio sièges occupés / sièges offerts (82% de moyenne).
4. **Voyages terminés :** Agrégation par jour et par ligne.

---

### Diapositive 11 : Benchmark & Indexation SAI (E8)
- Comparaison avant / après ajout d'index **Storage Attached Indexing (SAI)** sous Cassandra 5.0.
- Requête sur attribut non partitionné (`marque = 'Toyota'` et `destination = 'Garoua'`).
- **Gains mesurés :**
  - Réduction de la latence moyenne de plus de **58%**.
  - Élimination complète de l'avertissement `ALLOW FILTERING`.

---

### Diapositive 12 : Générateur des 5 000 000 de Positions (E7)
- 200 cars $\times$ 25 000 positions = 5 millions de coordonnées.
- Graine fixe (Seed 42) garantissant une reproductibilité stricte.
- Buffer d'insertion par lots de 500 et gestion rigoureuse de la mémoire vive (moins de 64 Mo de RAM consommés).

---

### Diapositive 13 : Espace Voyageur & Navigation GPS Chauffeur
- **Voyageur :** Sélection interactive de siège avec mise à jour en temps réel et suivi du car.
- **Chauffeur :** Intégration de la géolocalisation HTML5 du smartphone et bouton direct d'ouverture du guidage vocal Google Maps.

---

### Diapositive 14 : Reproductibilité en Moins de 5 Commandes (E12)
```bash
git clone <URL_DEPOT>
cd ift533-2026-p04-flottebus
cp .env.example .env
docker compose up -d --build
docker compose exec app bash scripts/demo.sh
```

---

### Diapositive 15 : Conclusion et Perspectives
- **Objectifs atteints à 100% :** Les 12 exigences (E1 à E12) et 8 requêtes (Q1 à Q8) sont implémentées et testées.
- **Perspectives :** Intégration d'un bus d'événements Apache Kafka pour le streaming IoT à plus grande échelle.
- *Merci pour votre attention. Place aux questions du jury.*
