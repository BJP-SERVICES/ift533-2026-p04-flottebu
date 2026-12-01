# MODÉLISATION DES DONNÉES NOSQL — FLOTTEBUS (UE IFT533 P04)
*Binôme P04 — Licence 3 Génie Logiciel — IUT Université de Ngaoundéré*

**Schémas vectoriels associés :**
- [Architecture technique distribuée (`architecture_flottebus.svg`)](architecture_flottebus.svg)
- [Modèle de données Cassandra 5.0 & Redis 7.4 (`modele_donnees_cassandra_redis.svg`)](modele_donnees_cassandra_redis.svg)

---

## 1. STRATÉGIE DE MODÉLISATION GUIDÉE PAR LES REQUÊTES

Dans Apache Cassandra, contrairement aux bases relationnelles SQL classiques, les jointures (`JOIN`) n'existent pas. La modélisation est donc **strictement guidée par les requêtes d'accès (Query-Driven Modeling)**. Chaque table est optimisée pour répondre à un patron d'accès précis avec une lecture sur une seule partition.

### Table de correspondance des requêtes métier (Q1 à Q8) :

| Réf. Requête | Description Métier | Base & Structure Cible | Clé de Partition / Clustering |
|---|---|---|---|
| **Q1** | Historique du trajet d'un car pour une journée donnée | Cassandra: `positions_par_car_jour` | `PK: ((car_id, jour), horodatage DESC)` |
| **Q2** | Dernière position GPS d'un car | Redis: `car:{id}:position` & `flotte:positions` | Clé Hash Redis & GEOSET |
| **Q3** | Cars situés à moins de 20 km d'une gare | Redis: `flotte:positions` | `GEOSEARCH ... BYRADIUS 20 KM` |
| **Q4** | Sièges libres d'un départ | Cassandra: `reservations_par_depart` | `PK: ((depart_id), siege)` avec LWT |
| **Q5** | Retards enregistrés sur une ligne et par jour | Cassandra: `retards_par_ligne_jour` | `PK: ((ligne_id, jour), trajet_id)` |
| **Q6** | Voyages programmés d'un chauffeur par semaine | Cassandra: `trajets_par_chauffeur_semaine` | `PK: ((chauffeur_id, annee_semaine), date, heure)` |
| **Q7** | Véhicules disponibles selon leur état | Cassandra: `cars_par_etat` | `PK: ((statut), car_id)` |
| **Q8** | Départs programmés par ville et par date | Cassandra: `departs_par_ville_jour` | `PK: ((ville_depart, date_trajet), heure, trajet_id)` |

---

## 2. ANALYSE CRITIQUE DE LA TABLE `positions_par_car_jour` (Q1)

```sql
CREATE TABLE positions_par_car_jour (
    car_id text,
    jour date,
    horodatage timestamp,
    trajet_id text,
    latitude double,
    longitude double,
    vitesse double,
    troncon text,
    PRIMARY KEY ((car_id, jour), horodatage)
) WITH CLUSTERING ORDER BY (horodatage DESC);
```

### Justification de la clé primaire composite :
1. **Clé de partition `(car_id, jour)`** :
   - Regroupe l'ensemble des positions émises par un véhicule au cours d'une journée donnée au sein d'une seule partition physique distribuée sur les nœuds du cluster.
   - Évite les partitions surdimensionnées (*anti-pattern* de partition sans fin) : à raison d'une position toutes les 10 secondes pendant 12 heures de conduite, une journée compte au maximum 4 320 lignes (~300 Ko), ce qui est largement inférieur à la limite maximale recommandée par Cassandra (100 Mo par partition).
2. **Clé de clustering `horodatage DESC`** :
   - Trie physiquement les lignes sur le disque (SSTable) par ordre chronologique décroissant.
   - Permet à la requête de récupérer les positions les plus récentes d'un véhicule immédiatement en lecture séquentielle sans balayage complet.

---

## 3. MODÉLISATION GÉOSPATIALE & TEMPS RÉEL SOUS REDIS 7.4

Redis assure le rôle de base en mémoire ultra-rapide pour l'état en direct et la recherche spatiale :

```text
1. Set Géospatial Global :
   flotte:positions -> GEOSET stockant [longitude, latitude, car_id]
   Commande d'insertion : GEOADD flotte:positions lon lat car_id
   Commande de recherche (Q3) : GEOSEARCH flotte:positions FROMLONLAT lon lat BYRADIUS 20 KM ASC WITHDIST WITHCOORD

2. État Temps Réel par Car :
   car:{id}:position -> HASH {
       latitude, longitude, vitesse, cap, horodatage,
       trajet_id, destination, chauffeur_id, statut_gps
   }

3. Sessions Utilisateurs :
   session:{token} -> HASH { user_id, role, username, expires_at }
```

---

## 4. CONCURRENCE & TRANSACTIONS LÉGÈRES (LWT) DANS CASSANDRA (Q4 / F4)

Pour garantir qu'aucun siège ne puisse être réservé en double lors de requêtes simultanées :

```sql
INSERT INTO reservations_par_depart (
    depart_id, siege, reservation_id, voyageur_id, date_reservation, statut
) VALUES (?, ?, ?, ?, ?, ?)
IF NOT EXISTS;
```

Cassandra utilise le protocole de consensus **Paxos** pour exécuter cette opération atomique en 4 phases (Prepare/Promise, Propose/Accept, Commit). Si deux requêtes arrivent pour le même `(depart_id, siege)`, une seule obtiendra `[applied] = true`. La seconde reçoit `[applied] = false` et l'API renvoie le code d'erreur HTTP **409 Conflict**.
