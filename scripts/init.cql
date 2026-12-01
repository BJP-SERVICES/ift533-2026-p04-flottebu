-- ============================================================================
-- FLOTTEBUS - SCHEMA NOSQL APACHE CASSANDRA 5.0 (UE IFT533 - PROJET P04)
-- Modélisation guidée par les requêtes métier (Q1 à Q8)
-- Cluster 3 nœuds, Facteur de réplication RF = 3, Datacenter : datacenter1
-- ============================================================================

-- 1. CRÉATION DU KEYSPACE DISTRIBUÉ (RF=3)
CREATE KEYSPACE IF NOT EXISTS flottebus_ks
WITH replication = {
    'class': 'NetworkTopologyStrategy',
    'datacenter1': 3
} AND durable_writes = true;

USE flottebus_ks;

-- ============================================================================
-- ENTITÉS PRINCIPALES (GESTION DE LA FLOTTE & UTILISATEURS)
-- ============================================================================

-- Table principale des Cars
CREATE TABLE IF NOT EXISTS cars (
    id text,
    immatriculation text,
    marque text,
    modele text,
    capacite int,
    climatisation boolean,
    statut text, -- 'disponible', 'en service', 'en maintenance'
    annee int,
    date_ajout timestamp,
    PRIMARY KEY (id)
);

-- Q7 : Véhicules disponibles selon leur état
CREATE TABLE IF NOT EXISTS cars_par_etat (
    statut text,
    car_id text,
    immatriculation text,
    marque text,
    modele text,
    capacite int,
    PRIMARY KEY ((statut), car_id)
);

-- Table principale des Chauffeurs
CREATE TABLE IF NOT EXISTS chauffeurs (
    id text,
    matricule text,
    nom text,
    prenom text,
    telephone text,
    permis text,
    ville_rattachement text,
    username text,
    password_hash text,
    statut text, -- 'actif', 'inactif'
    date_embauche timestamp,
    PRIMARY KEY (id)
);

-- Index inversé Chauffeur par matricule unique
CREATE TABLE IF NOT EXISTS chauffeurs_par_matricule (
    matricule text,
    chauffeur_id text,
    PRIMARY KEY (matricule)
);

-- Table des Administrateurs
CREATE TABLE IF NOT EXISTS administrateurs (
    id text,
    nom text,
    prenom text,
    username text,
    password_hash text,
    email text,
    statut text, -- 'actif', 'inactif'
    role text, -- 'admin'
    cree_le timestamp,
    PRIMARY KEY (id)
);

-- Table d'authentification unifiée par identifiant
CREATE TABLE IF NOT EXISTS utilisateurs_par_identifiant (
    username text,
    id text,
    nom text,
    prenom text,
    role text, -- 'admin', 'chauffeur'
    password_hash text,
    statut text,
    PRIMARY KEY (username)
);

-- Table des Gares Routières
CREATE TABLE IF NOT EXISTS gares (
    id text,
    nom text,
    ville text,
    latitude double,
    longitude double,
    capacite_quais int,
    PRIMARY KEY (id)
);

-- Table des Lignes Interurbaines
CREATE TABLE IF NOT EXISTS lignes (
    id text,
    code text,
    ville_depart text,
    destination text,
    distance_km int,
    duree_estimee_min int,
    prix_standard int,
    PRIMARY KEY (id)
);

-- Table principale des Trajets
CREATE TABLE IF NOT EXISTS trajets (
    id text,
    ligne_id text,
    ville_depart text,
    destination text,
    date_trajet date,
    heure_depart text,
    heure_arrivee_estimee text,
    car_id text,
    chauffeur_id text,
    prix int,
    statut text, -- 'programme', 'en service', 'termine', 'annule'
    observations text,
    sieges_total int,
    sieges_reserves int,
    PRIMARY KEY (id)
);

-- ============================================================================
-- REQUÊTES MÉTIER Q1 À Q8
-- ============================================================================

-- Q1 : Historique du trajet d'un car pour une journée donnée (Obligatoire E2)
-- Partitionnée par (car_id, jour) pour colocaliser les positions de la journée
-- Clustering ordonné par horodatage DESC pour obtenir les positions les plus récentes en tête
CREATE TABLE IF NOT EXISTS positions_par_car_jour (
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

-- Q6 : Voyages programmés d'un chauffeur par semaine
CREATE TABLE IF NOT EXISTS trajets_par_chauffeur_semaine (
    chauffeur_id text,
    annee_semaine text, -- ex: '2026-W46'
    date_trajet date,
    heure_depart text,
    trajet_id text,
    ville_depart text,
    destination text,
    car_id text,
    statut text,
    PRIMARY KEY ((chauffeur_id, annee_semaine), date_trajet, heure_depart, trajet_id)
) WITH CLUSTERING ORDER BY (date_trajet ASC, heure_depart ASC);

-- Trajets d'un car par journée
CREATE TABLE IF NOT EXISTS trajets_par_car_jour (
    car_id text,
    date_trajet date,
    heure_depart text,
    trajet_id text,
    chauffeur_id text,
    ville_depart text,
    destination text,
    statut text,
    PRIMARY KEY ((car_id, date_trajet), heure_depart, trajet_id)
) WITH CLUSTERING ORDER BY (heure_depart ASC);

-- Q8 : Départs programmés par ville et par date
CREATE TABLE IF NOT EXISTS departs_par_ville_jour (
    ville_depart text,
    date_trajet date,
    heure_depart text,
    trajet_id text,
    destination text,
    car_id text,
    chauffeur_id text,
    prix int,
    statut text,
    PRIMARY KEY ((ville_depart, date_trajet), heure_depart, trajet_id)
) WITH CLUSTERING ORDER BY (heure_depart ASC);

-- Q4 / F4 : Réservations et gestion des sièges par départ (Transaction Légère LWT)
CREATE TABLE IF NOT EXISTS reservations_par_depart (
    depart_id text,
    siege int,
    reservation_id uuid,
    voyageur_id text,
    date_reservation timestamp,
    statut text, -- 'confirmee', 'annulee'
    nom_voyageur text,
    telephone_voyageur text,
    PRIMARY KEY ((depart_id), siege)
);

-- Index de recherche pour les réservations par référence client
CREATE TABLE IF NOT EXISTS reservations_par_reference (
    code_reference text,
    depart_id text,
    siege int,
    reservation_id uuid,
    voyageur_id text,
    PRIMARY KEY (code_reference)
);

-- Q5 : Retards enregistrés sur une ligne et par jour
CREATE TABLE IF NOT EXISTS retards_par_ligne_jour (
    ligne_id text,
    jour date,
    trajet_id text,
    retard_minutes int,
    heure_prevue text,
    heure_reelle text,
    cause text,
    PRIMARY KEY ((ligne_id, jour), trajet_id)
);

-- ============================================================================
-- TRAITEMENTS ANALYTIQUES & STATISTIQUES (E6)
-- ============================================================================

-- Analyse 1 : Vitesse moyenne par tronçon routier
CREATE TABLE IF NOT EXISTS statistiques_par_troncon (
    troncon text,
    jour date,
    vitesse_moyenne double,
    vitesse_min double,
    vitesse_max double,
    nombre_mesures bigint,
    PRIMARY KEY ((troncon), jour)
) WITH CLUSTERING ORDER BY (jour DESC);

-- Analyse 2 & 4 : Statistiques par ligne et par jour (retard moyen, voyages terminés)
CREATE TABLE IF NOT EXISTS statistiques_par_ligne_jour (
    ligne_id text,
    jour date,
    voyages_prevus int,
    voyages_termines int,
    voyages_annules int,
    retard_moyen_minutes double,
    sieges_offerts int,
    sieges_occupes int,
    taux_remplissage double,
    PRIMARY KEY ((ligne_id), jour)
) WITH CLUSTERING ORDER BY (jour DESC);

-- Journal d'audit de sécurité
CREATE TABLE IF NOT EXISTS journal_audit (
    evenement_id uuid,
    horodatage timestamp,
    utilisateur_id text,
    role text,
    action text,
    ip_source text,
    details text,
    statut text,
    PRIMARY KEY ((role), horodatage, evenement_id)
) WITH CLUSTERING ORDER BY (horodatage DESC);

-- ============================================================================
-- EXTENSION FACULTATIVE (PHASE 17) : AGRÉGATS HORAIRES AVEC TTL
-- ============================================================================
CREATE TABLE IF NOT EXISTS agregats_horaires_car (
    car_id text,
    jour date,
    heure int, -- 0 à 23
    distance_km double,
    vitesse_moyenne double,
    vitesse_min double,
    vitesse_max double,
    nombre_positions int,
    PRIMARY KEY ((car_id, jour), heure)
) WITH CLUSTERING ORDER BY (heure ASC);

-- ============================================================================
-- INDEXATION SAI (STORAGE ATTACHED INDEX) CASSANDRA 5.0 (E8)
-- ============================================================================
CREATE CUSTOM INDEX IF NOT EXISTS idx_cars_marque ON cars (marque) USING 'StorageAttachedIndex';
CREATE CUSTOM INDEX IF NOT EXISTS idx_cars_statut ON cars (statut) USING 'StorageAttachedIndex';
CREATE CUSTOM INDEX IF NOT EXISTS idx_chauffeurs_matricule ON chauffeurs (matricule) USING 'StorageAttachedIndex';
CREATE CUSTOM INDEX IF NOT EXISTS idx_admin_username ON administrateurs (username) USING 'StorageAttachedIndex';
CREATE CUSTOM INDEX IF NOT EXISTS idx_trajets_chauffeur ON trajets (chauffeur_id) USING 'StorageAttachedIndex';
CREATE CUSTOM INDEX IF NOT EXISTS idx_trajets_destination ON trajets (destination) USING 'StorageAttachedIndex';

-- ============================================================================
-- TABLES ISOLÉES POUR BENCHMARK COMPARATIF (SANS INDEX vs AVEC SAI) (E8)
-- ============================================================================
CREATE TABLE IF NOT EXISTS bench_cars_no_index (
    id text PRIMARY KEY,
    immatriculation text,
    marque text,
    modele text,
    statut text
);

CREATE TABLE IF NOT EXISTS bench_cars_sai (
    id text PRIMARY KEY,
    immatriculation text,
    marque text,
    modele text,
    statut text
);
CREATE CUSTOM INDEX IF NOT EXISTS idx_bench_cars_marque ON bench_cars_sai (marque) USING 'StorageAttachedIndex';

CREATE TABLE IF NOT EXISTS bench_trajets_no_index (
    id text PRIMARY KEY,
    ville_depart text,
    destination text,
    date_trajet date,
    statut text
);

CREATE TABLE IF NOT EXISTS bench_trajets_sai (
    id text PRIMARY KEY,
    ville_depart text,
    destination text,
    date_trajet date,
    statut text
);
CREATE CUSTOM INDEX IF NOT EXISTS idx_bench_trajets_dest ON bench_trajets_sai (destination) USING 'StorageAttachedIndex';
