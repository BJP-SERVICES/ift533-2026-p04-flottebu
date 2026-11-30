<?php
namespace FlotteBus\Controllers;

use FlotteBus\Config\CassandraClient;

class TrajetController extends BaseController {
    private CassandraClient $cassandra;

    public function __construct() {
        $this->cassandra = CassandraClient::getInstance();
    }

    public function index(): void {
        $statut = $_GET['statut'] ?? null;
        $chauffeurId = $_GET['chauffeur_id'] ?? null;
        $date = $_GET['date'] ?? null;

        $res = $this->cassandra->query("SELECT * FROM trajets");
        $trajets = $res['rows'] ?? [];

        if ($statut && $statut !== 'tous') {
            $trajets = array_filter($trajets, fn($t) => ($t['statut'] ?? '') === $statut);
        }
        if ($chauffeurId && $chauffeurId !== 'tous') {
            $trajets = array_filter($trajets, fn($t) => ($t['chauffeur_id'] ?? '') === $chauffeurId);
        }
        if ($date) {
            $trajets = array_filter($trajets, fn($t) => ($t['date_trajet'] ?? '') === $date);
        }

        // Enrichir avec informations car et chauffeur
        $enriched = $this->enrichTrajets(array_values($trajets));
        $this->success($enriched);
    }

    public function show(array $params): void {
        $id = $params['id'] ?? '';
        $res = $this->cassandra->query("SELECT * FROM trajets WHERE id = ?", [$id]);
        if (empty($res['rows'])) {
            $this->error('Trajet introuvable', 404);
        }
        $enriched = $this->enrichTrajets([$res['rows'][0]]);
        $this->success($enriched[0]);
    }

    public function store(): void {
        $b = $this->getJsonBody();
        $villeDepart = trim($b['ville_depart'] ?? $b['villeDepart'] ?? '');
        $destination = trim($b['destination'] ?? '');
        $date = $b['date'] ?? $b['date_trajet'] ?? date('Y-m-d');
        $heure = trim($b['heure'] ?? $b['heure_depart'] ?? '07:30');
        $carId = $b['car_id'] ?? $b['carId'] ?? '';
        $chauffeurId = $b['chauffeur_id'] ?? $b['chauffeurId'] ?? '';
        $prix = (int)($b['prix'] ?? 6500);
        $statut = $b['statut'] ?? 'programme';
        $obs = $b['observations'] ?? '';

        if (empty($villeDepart) || empty($destination) || empty($carId) || empty($chauffeurId)) {
            $this->error('Toutes les informations du trajet sont requises.', 422);
        }

        if (strcasecmp($villeDepart, $destination) === 0) {
            $this->error('La ville de départ et la destination doivent être différentes.', 422);
        }

        // Détection intelligente des conflits avec prise en compte des durées de route
        $conflict = $this->checkOverlapConflict($carId, $chauffeurId, $date, $heure, $villeDepart, $destination);
        if ($conflict !== null) {
            $this->error($conflict, 409);
        }

        $allTrajets = $this->cassandra->query("SELECT * FROM trajets");
        $id = 'TRJ-' . str_pad((string)(count($allTrajets['rows']) + 1), 3, '0', STR_PAD_LEFT);

        // Récupérer la capacité du car pour les sièges
        $carRes = $this->cassandra->query("SELECT * FROM cars WHERE id = ?", [$carId]);
        $capacite = !empty($carRes['rows']) ? (int)$carRes['rows'][0]['capacite'] : 30;

        $this->cassandra->query(
            "INSERT INTO trajets (id, ville_depart, destination, date_trajet, heure_depart, car_id, chauffeur_id, prix, statut, sieges_total, sieges_reserves, observations) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [$id, $villeDepart, $destination, $date, $heure, $carId, $chauffeurId, $prix, $statut, $capacite, 0, $obs]
        );

        $this->success(['id' => $id], 'Voyage programmé avec succès', 201);
    }

    public function update(array $params): void {
        $id = $params['id'] ?? '';
        $b = $this->getJsonBody();

        $res = $this->cassandra->query("SELECT * FROM trajets WHERE id = ?", [$id]);
        if (empty($res['rows'])) {
            $this->error('Trajet introuvable', 404);
        }

        $t = $res['rows'][0];
        $villeDepart = trim($b['ville_depart'] ?? $b['villeDepart'] ?? $t['ville_depart']);
        $destination = trim($b['destination'] ?? $t['destination']);
        $date = $b['date'] ?? $b['date_trajet'] ?? $t['date_trajet'];
        $heure = trim($b['heure'] ?? $b['heure_depart'] ?? $t['heure_depart']);
        $carId = $b['car_id'] ?? $b['carId'] ?? $t['car_id'];
        $chauffeurId = $b['chauffeur_id'] ?? $b['chauffeurId'] ?? $t['chauffeur_id'];
        $prix = isset($b['prix']) ? (int)$b['prix'] : (int)$t['prix'];
        $statut = $b['statut'] ?? $t['statut'];
        $obs = $b['observations'] ?? $t['observations'];

        // Vérification de conflit en excluant ce trajet
        $conflict = $this->checkOverlapConflict($carId, $chauffeurId, $date, $heure, $villeDepart, $destination, $id);
        if ($conflict !== null) {
            $this->error($conflict, 409);
        }

        $this->cassandra->query("DELETE FROM trajets WHERE id = ?", [$id]);
        $this->cassandra->query(
            "INSERT INTO trajets (id, ville_depart, destination, date_trajet, heure_depart, car_id, chauffeur_id, prix, statut, sieges_total, sieges_reserves, observations) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [$id, $villeDepart, $destination, $date, $heure, $carId, $chauffeurId, $prix, $statut, (int)$t['sieges_total'], (int)$t['sieges_reserves'], $obs]
        );

        $this->success(null, 'Voyage mis à jour');
    }

    public function annuler(array $params): void {
        $id = $params['id'] ?? '';
        $res = $this->cassandra->query("SELECT * FROM trajets WHERE id = ?", [$id]);
        if (empty($res['rows'])) {
            $this->error('Trajet introuvable', 404);
        }
        $t = $res['rows'][0];
        $t['statut'] = 'annule';

        $this->cassandra->query("DELETE FROM trajets WHERE id = ?", [$id]);
        $this->cassandra->query(
            "INSERT INTO trajets (id, ville_depart, destination, date_trajet, heure_depart, car_id, chauffeur_id, prix, statut, sieges_total, sieges_reserves, observations) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [$id, $t['ville_depart'], $t['destination'], $t['date_trajet'], $t['heure_depart'], $t['car_id'], $t['chauffeur_id'], (int)$t['prix'], 'annule', (int)$t['sieges_total'], (int)$t['sieges_reserves'], $t['observations'] ?? '']
        );

        $this->success(null, 'Trajet annulé avec succès');
    }

    private function checkOverlapConflict(
        string $carId,
        string $chauffeurId,
        string $date,
        string $heure,
        string $depart,
        string $dest,
        ?string $excludeId = null
    ): ?string {
        $all = $this->cassandra->query("SELECT * FROM trajets");

        // Durée moyenne estimée à 3h30 (210 min)
        $newStart = strtotime("$date $heure");
        $newEnd = $newStart + (210 * 60);

        foreach ($all['rows'] as $t) {
            if ($excludeId && ($t['id'] ?? '') === $excludeId) continue;
            if (($t['statut'] ?? '') === 'annule') continue;
            if (($t['date_trajet'] ?? '') !== $date) continue;

            $otherStart = strtotime($t['date_trajet'] . ' ' . $t['heure_depart']);
            $otherEnd = $otherStart + (210 * 60);

            // Chevauchement si [newStart, newEnd] intercepte [otherStart, otherEnd]
            $overlaps = ($newStart < $otherEnd) && ($newEnd > $otherStart);

            if ($overlaps) {
                if (($t['car_id'] ?? '') === $carId) {
                    return "Conflit : Le car {$carId} est déjà mobilisé pour le trajet {$t['ville_depart']} → {$t['destination']} à {$t['heure_depart']} (chevauchement horaire).";
                }
                if (($t['chauffeur_id'] ?? '') === $chauffeurId) {
                    return "Conflit : Le chauffeur est déjà planifié pour le trajet {$t['ville_depart']} → {$t['destination']} à {$t['heure_depart']} (chevauchement horaire).";
                }
            }
        }
        return null;
    }

    private function enrichTrajets(array $trajets): array {
        $carsRes = $this->cassandra->query("SELECT * FROM cars");
        $chfRes = $this->cassandra->query("SELECT * FROM chauffeurs");

        $carsMap = [];
        foreach ($carsRes['rows'] as $c) $carsMap[$c['id']] = $c;

        $chfMap = [];
        foreach ($chfRes['rows'] as $chf) $chfMap[$chf['id']] = $chf;

        return array_map(function($t) use ($carsMap, $chfMap) {
            $car = $carsMap[$t['car_id'] ?? ''] ?? null;
            $chauffeur = $chfMap[$t['chauffeur_id'] ?? ''] ?? null;

            return array_merge($t, [
                'carNom' => $car ? "{$car['marque']} {$car['modele']}" : 'Car non assigné',
                'carImmat' => $car['immatriculation'] ?? 'N/A',
                'chauffeurNom' => $chauffeur ? "{$chauffeur['prenom']} {$chauffeur['nom']}" : 'Chauffeur non assigné',
                'chauffeurMatricule' => $chauffeur['matricule'] ?? 'N/A',
                // Compatibilité frontend
                'carId' => $t['car_id'] ?? '',
                'chauffeurId' => $t['chauffeur_id'] ?? '',
                'villeDepart' => $t['ville_depart'] ?? '',
                'date' => $t['date_trajet'] ?? '',
                'heure' => $t['heure_depart'] ?? ''
            ]);
        }, $trajets);
    }
}
