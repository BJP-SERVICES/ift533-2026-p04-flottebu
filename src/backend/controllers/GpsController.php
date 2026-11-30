<?php
namespace FlotteBus\Controllers;

use FlotteBus\Config\CassandraClient;
use FlotteBus\Config\RedisClient;

class GpsController extends BaseController {
    private CassandraClient $cassandra;
    private RedisClient $redis;

    public function __construct() {
        $this->cassandra = CassandraClient::getInstance();
        $this->redis = RedisClient::getInstance();
    }

    /**
     * Enregistrement en direct d'une position GPS (F1 / F3)
     */
    public function updatePosition(): void {
        $b = $this->getJsonBody();
        $carId = $b['car_id'] ?? $b['carId'] ?? '';
        $lat = (float)($b['latitude'] ?? $b['lat'] ?? 0);
        $lng = (float)($b['longitude'] ?? $b['lng'] ?? 0);
        $vitesse = (float)($b['vitesse'] ?? $b['speed'] ?? 65.0);
        $trajetId = $b['trajet_id'] ?? $b['trajetId'] ?? 'TRJ-001';
        $accuracy = (int)($b['accuracy'] ?? 10);
        $troncon = $b['troncon'] ?? 'Ngaoundere-Garoua';
        $timestamp = date('c');
        $jour = date('Y-m-d');

        if (empty($carId) || $lat == 0.0 || $lng == 0.0) {
            $this->error('car_id, latitude et longitude valides requis.', 422);
        }

        // 1. Mise à jour Redis temps réel (Q2 / F3)
        // Set géospatial
        $this->redis->executeCommand(['GEOADD', 'flotte:positions', $lng, $lat, $carId]);

        // Hash de position détaillée
        $hashCmd = [
            'HSET', "car:{$carId}:position",
            'latitude', $lat,
            'longitude', $lng,
            'vitesse', $vitesse,
            'trajet_id', $trajetId,
            'accuracy', $accuracy,
            'horodatage', $timestamp,
            'troncon', $troncon
        ];
        $this->redis->executeCommand($hashCmd);

        // 2. Archivage historique dans Cassandra (Q1)
        $this->cassandra->query(
            "INSERT INTO positions_par_car_jour (car_id, jour, horodatage, trajet_id, latitude, longitude, vitesse, troncon) VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            [$carId, $jour, $timestamp, $trajetId, $lat, $lng, $vitesse, $troncon]
        );

        $this->success([
            'car_id' => $carId,
            'latitude' => $lat,
            'longitude' => $lng,
            'horodatage' => $timestamp
        ], 'Position GPS enregistrée');
    }

    /**
     * Récupère la dernière position de tous les cars actifs (Q2)
     */
    public function getCars(): void {
        $carsRes = $this->cassandra->query("SELECT * FROM cars");
        $results = [];

        foreach ($carsRes['rows'] as $car) {
            $carId = $car['id'];
            $posData = $this->redis->executeCommand(['HGETALL', "car:{$carId}:position"]);

            $pos = [];
            if (!empty($posData) && is_array($posData)) {
                for ($i = 0; $i < count($posData); $i += 2) {
                    $pos[$posData[$i]] = $posData[$i + 1];
                }
            }

            $results[] = [
                'car_id' => $carId,
                'immatriculation' => $car['immatriculation'],
                'marque' => $car['marque'],
                'modele' => $car['modele'],
                'statut' => $car['statut'],
                'position' => !empty($pos) ? [
                    'latitude' => (float)($pos['latitude'] ?? 0),
                    'longitude' => (float)($pos['longitude'] ?? 0),
                    'vitesse' => (float)($pos['vitesse'] ?? 0),
                    'horodatage' => $pos['horodatage'] ?? null,
                    'is_live' => true
                ] : null
            ];
        }

        $this->success($results);
    }

    /**
     * Q1 : Historique GPS d'un car pour une journée donnée
     */
    public function getHistorique(array $params): void {
        $carId = $params['id'] ?? '';
        $jour = $_GET['jour'] ?? date('Y-m-d');

        $res = $this->cassandra->query(
            "SELECT * FROM positions_par_car_jour WHERE car_id = ? AND jour = ?",
            [$carId, $jour]
        );

        $this->success([
            'car_id' => $carId,
            'jour' => $jour,
            'positions' => $res['rows'] ?? [],
            'total' => count($res['rows'] ?? [])
        ]);
    }

    /**
     * Q3 : Recherche des cars à moins de 20 km d'une gare (GEOSEARCH Redis 7.4)
     */
    public function proximite(): void {
        $lat = isset($_GET['lat']) ? (float)$_GET['lat'] : 7.3167; // Ngaoundéré par défaut
        $lon = isset($_GET['lon']) ? (float)$_GET['lon'] : 13.5833;
        $radiusKm = isset($_GET['rayon']) ? (float)$_GET['rayon'] : 20.0;

        // Exécution réelle de la commande Redis GEOSEARCH
        $geoResults = $this->redis->executeCommand([
            'GEOSEARCH', 'flotte:positions',
            'FROMLONLAT', $lon, $lat,
            'BYRADIUS', $radiusKm, 'KM',
            'ASC', 'WITHDIST', 'WITHCOORD'
        ]);

        $cars = [];
        if (!empty($geoResults) && is_array($geoResults)) {
            foreach ($geoResults as $item) {
                $carId = $item[0];
                $distKm = round((float)$item[1], 2);
                $coords = $item[2] ?? [0, 0];

                $carInfo = $this->cassandra->query("SELECT * FROM cars WHERE id = ?", [$carId]);
                $cars[] = [
                    'car_id' => $carId,
                    'distance_km' => $distKm,
                    'longitude' => (float)$coords[0],
                    'latitude' => (float)$coords[1],
                    'vehicule' => !empty($carInfo['rows']) ? $carInfo['rows'][0] : null
                ];
            }
        }

        $this->success([
            'centre' => ['latitude' => $lat, 'longitude' => $lon],
            'rayon_km' => $radiusKm,
            'cars_trouves' => $cars,
            'total' => count($cars)
        ]);
    }

    /**
     * F5 : Calcul d'Heure d'Arrivée Estimée (ETA)
     */
    public function eta(array $params): void {
        $carId = $params['id'] ?? '';
        $trajetId = $_GET['trajet_id'] ?? 'TRJ-001';

        $trajetRes = $this->cassandra->query("SELECT * FROM trajets WHERE id = ?", [$trajetId]);
        if (empty($trajetRes['rows'])) {
            $this->error('Trajet introuvable pour ce véhicule', 404);
        }

        $trajet = $trajetRes['rows'][0];
        $dest = $trajet['destination'];

        // Coordonnées de destination
        $coordsVilles = [
            'Yaoundé' => ['lat' => 3.8480, 'lng' => 11.5021],
            'Douala' => ['lat' => 4.0511, 'lng' => 9.7679],
            'Ngaoundéré' => ['lat' => 7.3167, 'lng' => 13.5833],
            'Garoua' => ['lat' => 9.3000, 'lng' => 13.4000],
            'Maroua' => ['lat' => 10.5956, 'lng' => 14.3247],
            'Bafoussam' => ['lat' => 5.4778, 'lng' => 10.4176],
            'Bertoua' => ['lat' => 4.5773, 'lng' => 13.6847]
        ];

        $coordDest = $coordsVilles[$dest] ?? ['lat' => 4.0511, 'lng' => 9.7679];

        // Récupérer position courante depuis Redis
        $posData = $this->redis->executeCommand(['HGETALL', "car:{$carId}:position"]);
        $currentLat = 7.3167;
        $currentLng = 13.5833;
        $vitesse = 65.0;

        if (!empty($posData) && is_array($posData)) {
            for ($i = 0; $i < count($posData); $i += 2) {
                if ($posData[$i] === 'latitude') $currentLat = (float)$posData[$i + 1];
                if ($posData[$i] === 'longitude') $currentLng = (float)$posData[$i + 1];
                if ($posData[$i] === 'vitesse') $vitesse = max(30.0, (float)$posData[$i + 1]);
            }
        }

        // Calcul distance restante (Haversine * 1.25 sinuosité)
        $dLat = deg2rad($coordDest['lat'] - $currentLat);
        $dLon = deg2rad($coordDest['lng'] - $currentLng);
        $a = sin($dLat / 2) * sin($dLat / 2) +
             cos(deg2rad($currentLat)) * cos(deg2rad($coordDest['lat'])) *
             sin($dLon / 2) * sin($dLon / 2);
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
        $distVol = 6371 * $c;
        $distRoutiereKm = round($distVol * 1.25);

        // Durée restante estimée
        $dureeHeures = $distRoutiereKm / $vitesse;
        $dureeMinutes = round($dureeHeures * 60);

        $now = time();
        $etaTimestamp = $now + ($dureeMinutes * 60);

        $this->success([
            'car_id' => $carId,
            'trajet_id' => $trajetId,
            'destination' => $dest,
            'vitesse_actuelle_kmh' => $vitesse,
            'distance_restante_km' => $distRoutiereKm,
            'duree_restante_minutes' => $dureeMinutes,
            'eta_heure' => date('H:i', $etaTimestamp),
            'eta_date' => date('Y-m-d', $etaTimestamp),
            'note' => 'ETA calculée en temps réel selon la vitesse et la topologie routière.'
        ]);
    }
}
