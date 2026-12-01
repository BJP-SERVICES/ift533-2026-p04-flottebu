<?php
/**
 * FlotteBus - Peuplement idempotent des données de démonstration dans Cassandra 5.0 & Redis 7.4
 */

require_once __DIR__ . '/../src/backend/config/Config.php';
require_once __DIR__ . '/../src/backend/config/CassandraClient.php';
require_once __DIR__ . '/../src/backend/config/RedisClient.php';

use FlotteBus\Config\Config;
use FlotteBus\Config\CassandraClient;
use FlotteBus\Config\RedisClient;

Config::load();

$cassandra = CassandraClient::getInstance();
$redis = RedisClient::getInstance();
$cassandra->setThrowOnError(true);
$cassandra->setConsistency(CassandraClient::CONSISTENCY_QUORUM);

echo "Peuplement FlotteBus -> Cassandra connecté : " . ($cassandra->isConnected() ? 'OUI' : 'NON') . " | Redis connecté : " . ($redis->isConnected() ? 'OUI' : 'NON') . "\n";

// 1. Gares routières
$gares = [
    ['GAR-NDG', 'Gare Routière de Ngaoundéré', 'Ngaoundéré', 7.3167, 13.5833, 12],
    ['GAR-GAR', 'Gare Routière de Garoua', 'Garoua', 9.3000, 13.4000, 15],
    ['GAR-MAR', 'Gare Routière de Maroua', 'Maroua', 10.5956, 14.3247, 10],
    ['GAR-YAO', 'Gare Routière de Mvan (Yaoundé)', 'Yaoundé', 3.8480, 11.5021, 25],
    ['GAR-DLA', 'Gare Routière de Bonabéri / Mboppi', 'Douala', 4.0511, 9.7679, 30],
    ['GAR-BAF', 'Gare Routière de Bafoussam', 'Bafoussam', 5.4778, 10.4176, 14],
    ['GAR-BER', 'Gare Routière de Bertoua', 'Bertoua', 4.5773, 13.6847, 8],
];
foreach ($gares as $g) {
    $cassandra->query("INSERT INTO gares (id, nom, ville, latitude, longitude, capacite_quais) VALUES (?, ?, ?, ?, ?, ?)", $g);
}

// 2. Lignes interurbaines
$lignes = [
    ['LIG-01', 'NDG-GAR', 'Ngaoundéré', 'Garoua', 280, 240, 6500],
    ['LIG-02', 'GAR-MAR', 'Garoua', 'Maroua', 208, 180, 5000],
    ['LIG-03', 'YAO-DLA', 'Yaoundé', 'Douala', 240, 225, 7000],
    ['LIG-04', 'DLA-BAF', 'Douala', 'Bafoussam', 215, 210, 6000],
    ['LIG-05', 'YAO-BER', 'Yaoundé', 'Bertoua', 330, 300, 7500],
    ['LIG-06', 'NDG-YAO', 'Ngaoundéré', 'Yaoundé', 850, 720, 14000],
];
foreach ($lignes as $l) {
    $cassandra->query("INSERT INTO lignes (id, code, ville_depart, destination, distance_km, duree_estimee_min, prix_standard) VALUES (?, ?, ?, ?, ?, ?, ?)", $l);
}

// 3. Flotte de véhicules (cars + cars_par_etat)
$cars = [
    ['CAR-001', 'LT-512-AB', 'Toyota', 'Coaster Executive', 32, true, 'disponible', 2024],
    ['CAR-002', 'CE-452-AB', 'Toyota', 'Coaster VIP', 30, true, 'en service', 2025],
    ['CAR-003', 'AD-198-XY', 'Mercedes-Benz', 'Tourismo 15 RHD', 54, true, 'en service', 2023],
    ['CAR-004', 'OU-774-BB', 'Yutong', 'ZK6122HD Grand Confort', 60, true, 'disponible', 2024],
    ['CAR-005', 'NO-331-CC', 'Scania', 'Marcopolo Paradiso', 50, true, 'en service', 2023],
    ['CAR-006', 'EN-882-MK', 'Toyota', 'HiAce Prestige', 18, true, 'disponible', 2025],
    ['CAR-007', 'CE-664-TT', 'Yutong', 'ZK6129H Premium', 52, false, 'en maintenance', 2022],
    ['CAR-008', 'LT-909-ZZ', 'Mercedes-Benz', 'Sprinter VIP', 22, true, 'en maintenance', 2021],
];
$now = date('c');
foreach ($cars as $car) {
    $cassandra->query(
        "INSERT INTO cars (id, immatriculation, marque, modele, capacite, climatisation, statut, annee, date_ajout) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
        [$car[0], $car[1], $car[2], $car[3], $car[4], $car[5], $car[6], $car[7], $now]
    );
    $cassandra->query(
        "INSERT INTO cars_par_etat (statut, car_id, immatriculation, marque, modele, capacite) VALUES (?, ?, ?, ?, ?, ?)",
        [$car[6], $car[0], $car[1], $car[2], $car[3], $car[4]]
    );
}

// 4. Chauffeurs (hachage bcrypt sécurisé)
$chfPass = password_hash('chauf123', PASSWORD_BCRYPT);
$chauffeurs = [
    ['CHF-001', 'CH-2026-01', 'Tchounkeu', 'Alain', '+237 677 12 34 56', 'PC-YAO-9942', 'Ngaoundéré', 'atchounkeu', $chfPass, 'actif'],
    ['CHF-002', 'CH-2026-02', 'Mballa', 'Dieudonné', '+237 699 87 65 43', 'PC-DLA-8721', 'Yaoundé', 'dmballa', $chfPass, 'actif'],
    ['CHF-003', 'CH-2026-03', 'Oumarou', 'Aboubakar', '+237 675 33 44 55', 'PC-GAR-5412', 'Garoua', 'aoumarou', $chfPass, 'actif'],
    ['CHF-004', 'CH-2026-04', 'Fotso', 'Jean-Pierre', '+237 694 22 11 00', 'PC-BAF-3389', 'Bafoussam', 'jpfotso', $chfPass, 'actif'],
    ['CHF-005', 'CH-2026-05', 'Ebanda', 'Samuel', '+237 671 90 80 70', 'PC-DLA-4411', 'Douala', 'sebanda', $chfPass, 'inactif'],
];
foreach ($chauffeurs as $ch) {
    $cassandra->query(
        "INSERT INTO chauffeurs (id, matricule, nom, prenom, telephone, permis, ville_rattachement, username, password_hash, statut, date_embauche) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
        [$ch[0], $ch[1], $ch[2], $ch[3], $ch[4], $ch[5], $ch[6], $ch[7], $ch[8], $ch[9], $now]
    );
    $cassandra->query("INSERT INTO chauffeurs_par_matricule (matricule, chauffeur_id) VALUES (?, ?)", [$ch[1], $ch[0]]);
    $cassandra->query(
        "INSERT INTO utilisateurs_par_identifiant (username, id, nom, prenom, role, password_hash, statut) VALUES (?, ?, ?, ?, ?, ?, ?)",
        [$ch[7], $ch[0], $ch[2], $ch[3], 'chauffeur', $ch[8], $ch[9]]
    );
}

// 5. Administrateurs
$admPass = password_hash('admin123', PASSWORD_BCRYPT);
$admins = [
    ['ADM-001', 'Kamga', 'Armel', 'admin', $admPass, 'armel.kamga@flottebus.cm', 'actif', 'admin'],
    ['ADM-002', 'Ngo Biboum', 'Marthe', 'marthe', $admPass, 'marthe.ngo@flottebus.cm', 'actif', 'admin'],
];
foreach ($admins as $adm) {
    $cassandra->query(
        "INSERT INTO administrateurs (id, nom, prenom, username, password_hash, email, statut, role, cree_le) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
        [$adm[0], $adm[1], $adm[2], $adm[3], $adm[4], $adm[5], $adm[6], $adm[7], $now]
    );
    $cassandra->query(
        "INSERT INTO utilisateurs_par_identifiant (username, id, nom, prenom, role, password_hash, statut) VALUES (?, ?, ?, ?, ?, ?, ?)",
        [$adm[3], $adm[0], $adm[1], $adm[2], 'admin', $adm[4], $adm[6]]
    );
}

// 6. Trajets et tables dénormalisées (Q6, Q8)
$today = date('Y-m-d');
$tomorrow = date('Y-m-d', strtotime('+1 day'));
$trajets = [
    ['TRJ-001', 'LIG-01', 'Ngaoundéré', 'Garoua', '2026-11-16', '07:30', '11:30', 'CAR-002', 'CHF-001', 6500, 'programme', 'Départ gare principale de Ngaoundéré.', 30, 4],
    ['TRJ-002', 'LIG-02', 'Garoua', 'Maroua', '2026-11-17', '09:00', '12:00', 'CAR-002', 'CHF-001', 5000, 'programme', 'Grand Nord direct.', 30, 0],
    ['TRJ-003', 'LIG-03', 'Yaoundé', 'Douala', '2026-11-16', '06:00', '09:45', 'CAR-003', 'CHF-002', 7000, 'en service', 'Express VIP Yaoundé - Douala.', 54, 48],
    ['TRJ-004', 'LIG-01', 'Ngaoundéré', 'Garoua', $today, '08:00', '12:00', 'CAR-001', 'CHF-001', 6500, 'programme', 'Départ du jour - Falaise de Mbé.', 32, 12],
    ['TRJ-005', 'LIG-03', 'Yaoundé', 'Douala', $tomorrow, '07:00', '10:45', 'CAR-004', 'CHF-002', 7000, 'programme', 'Bus Grand Confort climatisé.', 60, 22],
];
foreach ($trajets as $t) {
    $cassandra->query(
        "INSERT INTO trajets (id, ligne_id, ville_depart, destination, date_trajet, heure_depart, heure_arrivee_estimee, car_id, chauffeur_id, prix, statut, observations, sieges_total, sieges_reserves) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
        $t
    );
    $cassandra->query(
        "INSERT INTO departs_par_ville_jour (ville_depart, date_trajet, heure_depart, trajet_id, destination, car_id, chauffeur_id, prix, statut) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
        [$t[2], $t[4], $t[5], $t[0], $t[3], $t[7], $t[8], $t[9], $t[10]]
    );
    $semaine = date('o-\WW', strtotime($t[4]));
    $cassandra->query(
        "INSERT INTO trajets_par_chauffeur_semaine (chauffeur_id, annee_semaine, date_trajet, heure_depart, trajet_id, ville_depart, destination, car_id, statut) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
        [$t[8], $semaine, $t[4], $t[5], $t[0], $t[2], $t[3], $t[7], $t[10]]
    );
}

// 7. Réservations initiales (LWT)
$cassandra->query(
    "INSERT INTO reservations_par_depart (depart_id, siege, reservation_id, voyageur_id, date_reservation, statut, nom_voyageur, telephone_voyageur) VALUES (?, ?, ?, ?, ?, ?, ?, ?) IF NOT EXISTS",
    ['TRJ-001', 1, '11111111-1111-4111-8111-000000000001', 'FB-INIT-001', $now, 'confirmee', 'Abena Paul', '+237 670 00 01 01']
);
$cassandra->query(
    "INSERT INTO reservations_par_depart (depart_id, siege, reservation_id, voyageur_id, date_reservation, statut, nom_voyageur, telephone_voyageur) VALUES (?, ?, ?, ?, ?, ?, ?, ?) IF NOT EXISTS",
    ['TRJ-001', 2, '11111111-1111-4111-8111-000000000002', 'FB-INIT-002', $now, 'confirmee', 'Bello Moussa', '+237 670 00 01 02']
);

// 8. Tables analytiques E6 (statistiques_par_troncon & statistiques_par_ligne_jour & retards)
$statsTroncons = [
    ['Ngaoundéré - Garoua (Falaise)', $today, 61.4, 28.0, 84.5, 1420],
    ['Yaoundé - Douala (Axe Lourd)', $today, 74.8, 35.0, 92.0, 2890],
    ['Garoua - Maroua', $today, 68.2, 40.0, 86.0, 1150],
    ['Yaoundé - Bafoussam', $today, 64.5, 30.0, 88.0, 1980],
    ['Douala - Bafoussam', $today, 58.7, 25.0, 80.0, 980],
];
foreach ($statsTroncons as $st) {
    $cassandra->query(
        "INSERT INTO statistiques_par_troncon (troncon, jour, vitesse_moyenne, vitesse_min, vitesse_max, nombre_mesures) VALUES (?, ?, ?, ?, ?, ?)",
        $st
    );
}

$statsLignes = [
    ['LIG-01', $today, 10, 8, 0, 14.2, 320, 262, 81.9],
    ['LIG-02', $today, 7, 6, 1, 8.5, 210, 160, 76.2],
    ['LIG-03', $today, 16, 14, 0, 22.8, 864, 790, 91.4],
    ['LIG-04', $today, 6, 6, 0, 16.5, 300, 252, 84.0],
    ['LIG-05', $today, 5, 4, 0, 18.0, 160, 125, 78.1],
];
foreach ($statsLignes as $sl) {
    $cassandra->query(
        "INSERT INTO statistiques_par_ligne_jour (ligne_id, jour, voyages_prevus, voyages_termines, voyages_annules, retard_moyen_minutes, sieges_offerts, sieges_occupes, taux_remplissage) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
        $sl
    );
}

$retards = [
    ['LIG-01', $today, 'TRJ-001', 15, '11:30', '11:45', 'Ralentissement Falaise de Mbé'],
    ['LIG-03', $today, 'TRJ-003', 25, '09:45', '10:10', 'Trafic dense entrée Douala'],
    ['LIG-02', $today, 'TRJ-002', 8, '12:00', '12:08', 'Contrôle routier Figuil'],
];
foreach ($retards as $ret) {
    $cassandra->query(
        "INSERT INTO retards_par_ligne_jour (ligne_id, jour, trajet_id, retard_minutes, heure_prevue, heure_reelle, cause) VALUES (?, ?, ?, ?, ?, ?, ?)",
        $ret
    );
}

// 9. Extension Phase 17 : Agrégats horaires + positions initiales avec TTL 30 jours
$cassandra->query(
    "INSERT INTO positions_par_car_jour (car_id, jour, horodatage, trajet_id, latitude, longitude, vitesse, troncon) VALUES (?, ?, ?, ?, ?, ?, ?, ?) USING TTL 2592000",
    ['CAR-002', '2026-11-16', $now, 'TRJ-001', 7.8500, 13.5200, 68.5, 'Ngaoundéré - Garoua']
);
$cassandra->query(
    "INSERT INTO agregats_horaires_car (car_id, jour, heure, distance_km, vitesse_moyenne, vitesse_min, vitesse_max, nombre_positions) VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
    ['CAR-002', $today, (int)date('G'), 68.5, 66.2, 42.0, 84.5, 360]
);

// 10. Positions Redis initiales (GEOADD / HSET)
$redis->executeCommand(['GEOADD', 'flotte:positions', 13.5500, 7.3500, 'CAR-001']);
$redis->executeCommand(['HSET', 'car:CAR-001:position', 'latitude', 7.3500, 'longitude', 13.5500, 'vitesse', 60.0, 'trajet_id', 'TRJ-004', 'horodatage', $now, 'troncon', 'Ngaoundéré - Garoua']);
$redis->executeCommand(['GEOADD', 'flotte:positions', 13.5200, 7.8500, 'CAR-002']);
$redis->executeCommand(['HSET', 'car:CAR-002:position', 'latitude', 7.8500, 'longitude', 13.5200, 'vitesse', 68.5, 'trajet_id', 'TRJ-001', 'horodatage', $now, 'troncon', 'Ngaoundéré - Garoua']);
$redis->executeCommand(['GEOADD', 'flotte:positions', 10.6500, 3.9200, 'CAR-003']);
$redis->executeCommand(['HSET', 'car:CAR-003:position', 'latitude', 3.9200, 'longitude', 10.6500, 'vitesse', 75.0, 'trajet_id', 'TRJ-003', 'horodatage', $now, 'troncon', 'Yaoundé - Douala']);

echo "Peuplement terminé avec succès dans Cassandra 5.0 et Redis 7.4 !\n";
