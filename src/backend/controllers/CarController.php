<?php
namespace FlotteBus\Controllers;

use FlotteBus\Config\CassandraClient;

class CarController extends BaseController {
    private CassandraClient $cassandra;

    public function __construct() {
        $this->cassandra = CassandraClient::getInstance();
    }

    public function index(): void {
        $query = strtolower(trim($_GET['q'] ?? ''));
        $statut = $_GET['statut'] ?? null;

        $res = $this->cassandra->query("SELECT * FROM cars");
        $cars = $res['rows'] ?? [];

        if ($statut && $statut !== 'tous') {
            $cars = array_filter($cars, fn($c) => ($c['statut'] ?? '') === $statut);
        }

        if (!empty($query)) {
            $cars = array_filter($cars, function($c) use ($query) {
                return str_contains(strtolower($c['immatriculation'] ?? ''), $query) ||
                       str_contains(strtolower($c['marque'] ?? ''), $query) ||
                       str_contains(strtolower($c['modele'] ?? ''), $query) ||
                       str_contains(strtolower($c['id'] ?? ''), $query);
            });
        }

        $this->success(array_values($cars));
    }

    public function show(array $params): void {
        $id = $params['id'] ?? '';
        $res = $this->cassandra->query("SELECT * FROM cars WHERE id = ?", [$id]);
        if (empty($res['rows'])) {
            $this->error('Véhicule introuvable', 404);
        }
        $this->success($res['rows'][0]);
    }

    public function store(): void {
        $b = $this->getJsonBody();
        $immat = strtoupper(trim($b['immatriculation'] ?? ''));
        $marque = trim($b['marque'] ?? '');
        $modele = trim($b['modele'] ?? '');
        $capacite = (int)($b['capacite'] ?? 30);
        $statut = $b['statut'] ?? 'disponible';
        $clim = !empty($b['climatisation']);

        if (empty($immat) || empty($marque) || empty($modele) || $capacite <= 0) {
            $this->error('Tous les champs obligatoires doivent être renseignés.', 422);
        }

        // Vérifier unicité de l'immatriculation
        $existing = $this->cassandra->query("SELECT * FROM cars");
        foreach ($existing['rows'] as $c) {
            if (strcasecmp($c['immatriculation'], $immat) === 0) {
                $this->error("L'immatriculation {$immat} est déjà enregistrée.", 409);
            }
        }

        $id = 'CAR-' . str_pad((string)(count($existing['rows']) + 1), 3, '0', STR_PAD_LEFT);

        $this->cassandra->query(
            "INSERT INTO cars (id, immatriculation, marque, modele, capacite, climatisation, statut, annee, date_ajout) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [$id, $immat, $marque, $modele, $capacite, $clim, $statut, (int)date('Y'), date('c')]
        );

        $this->success(['id' => $id, 'immatriculation' => $immat], 'Véhicule ajouté avec succès', 201);
    }

    public function update(array $params): void {
        $id = $params['id'] ?? '';
        $b = $this->getJsonBody();

        $res = $this->cassandra->query("SELECT * FROM cars WHERE id = ?", [$id]);
        if (empty($res['rows'])) {
            $this->error('Véhicule introuvable', 404);
        }

        $car = $res['rows'][0];
        $immat = strtoupper(trim($b['immatriculation'] ?? $car['immatriculation']));
        $marque = trim($b['marque'] ?? $car['marque']);
        $modele = trim($b['modele'] ?? $car['modele']);
        $capacite = isset($b['capacite']) ? (int)$b['capacite'] : (int)$car['capacite'];
        $statut = $b['statut'] ?? $car['statut'];
        $clim = isset($b['climatisation']) ? (bool)$b['climatisation'] : (bool)$car['climatisation'];

        // Supprimer ancienne ligne et réinsérer mise à jour
        $this->cassandra->query("DELETE FROM cars WHERE id = ?", [$id]);
        $this->cassandra->query(
            "INSERT INTO cars (id, immatriculation, marque, modele, capacite, climatisation, statut, annee, date_ajout) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [$id, $immat, $marque, $modele, $capacite, $clim, $statut, $car['annee'] ?? (int)date('Y'), date('c')]
        );

        $this->success(null, 'Véhicule mis à jour');
    }

    public function destroy(array $params): void {
        $id = $params['id'] ?? '';

        // Règle d'intégrité : vérifier si le car est affecté à un trajet programmé ou en cours
        $trajetsRes = $this->cassandra->query("SELECT * FROM trajets");
        foreach ($trajetsRes['rows'] as $t) {
            if (($t['car_id'] ?? '') === $id && in_array($t['statut'], ['programme', 'en service', 'en cours'])) {
                $this->error("Action impossible : le véhicule {$id} est actuellement affecté au trajet {$t['id']}.", 409);
            }
        }

        $this->cassandra->query("DELETE FROM cars WHERE id = ?", [$id]);
        $this->success(null, 'Véhicule retiré de la flotte avec succès');
    }
}
