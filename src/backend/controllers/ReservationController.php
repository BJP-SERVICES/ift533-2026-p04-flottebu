<?php
namespace FlotteBus\Controllers;

use FlotteBus\Config\CassandraClient;

class ReservationController extends BaseController {
    private CassandraClient $cassandra;

    public function __construct() {
        $this->cassandra = CassandraClient::getInstance();
    }

    /**
     * Q8 : Départs programmés par ville et par date
     */
    public function departs(): void {
        $villeDepart = $_GET['ville_depart'] ?? null;
        $date = $_GET['date'] ?? null;

        $res = $this->cassandra->query("SELECT * FROM trajets");
        $trajets = $res['rows'] ?? [];

        if ($villeDepart) {
            $trajets = array_filter($trajets, fn($t) => strcasecmp($t['ville_depart'], $villeDepart) === 0);
        }
        if ($date) {
            $trajets = array_filter($trajets, fn($t) => ($t['date_trajet'] ?? '') === $date);
        }

        // Uniquement les départs non annulés
        $trajets = array_filter($trajets, fn($t) => ($t['statut'] ?? '') !== 'annule');

        $trajetCtrl = new TrajetController();
        $ref = new \ReflectionClass($trajetCtrl);
        $method = $ref->getMethod('enrichTrajets');
        $method->setAccessible(true);
        $enriched = $method->invoke($trajetCtrl, array_values($trajets));

        $this->success($enriched);
    }

    /**
     * Q4 : Sièges libres d'un départ
     */
    public function sieges(array $params): void {
        $departId = $params['id'] ?? '';

        $trajetRes = $this->cassandra->query("SELECT * FROM trajets WHERE id = ?", [$departId]);
        if (empty($trajetRes['rows'])) {
            $this->error('Départ introuvable', 404);
        }

        $trajet = $trajetRes['rows'][0];
        $capacite = (int)($trajet['sieges_total'] ?? 30);

        // Récupérer les réservations existantes pour ce départ
        $resRes = $this->cassandra->query("SELECT * FROM reservations_par_depart WHERE depart_id = ?", [$departId]);
        $occupes = [];
        foreach ($resRes['rows'] as $r) {
            if (($r['statut'] ?? '') === 'confirmee') {
                $occupes[] = (int)$r['siege'];
            }
        }

        $siegesPlan = [];
        for ($i = 1; $i <= $capacite; $i++) {
            $siegesPlan[] = [
                'numero' => $i,
                'statut' => in_array($i, $occupes) ? 'occupe' : 'libre'
            ];
        }

        $this->success([
            'depart_id' => $departId,
            'capacite_totale' => $capacite,
            'sieges_reserves' => count($occupes),
            'sieges_libres' => $capacite - count($occupes),
            'sieges' => $siegesPlan
        ]);
    }

    /**
     * F4 / E5 : Réservation atomique d'un siège avec Cassandra LWT (IF NOT EXISTS)
     */
    public function store(): void {
        $b = $this->getJsonBody();
        $departId = $b['depart_id'] ?? $b['departId'] ?? '';
        $siege = (int)($b['siege'] ?? 0);
        $nomVoyageur = trim($b['nom_voyageur'] ?? $b['nom'] ?? 'Voyageur Anonyme');
        $telephone = trim($b['telephone'] ?? '');

        if (empty($departId) || $siege <= 0) {
            $this->error('Départ et numéro de siège valides requis.', 422);
        }

        // Vérifier que le départ existe et a une capacité suffisante
        $trajetRes = $this->cassandra->query("SELECT * FROM trajets WHERE id = ?", [$departId]);
        if (empty($trajetRes['rows'])) {
            $this->error('Départ introuvable', 404);
        }

        $trajet = $trajetRes['rows'][0];
        $capacite = (int)($trajet['sieges_total'] ?? 30);
        if ($siege > $capacite) {
            $this->error("Le siège {$siege} dépasse la capacité de ce car ({$capacite} places).", 422);
        }

        $reservationId = sprintf(
            '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            mt_rand(0, 0xffff), mt_rand(0, 0xffff),
            mt_rand(0, 0xffff),
            mt_rand(0, 0x0fff) | 0x4000,
            mt_rand(0, 0x3fff) | 0x8000,
            mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
        );

        $codeReference = 'FB-' . strtoupper(substr(md5($reservationId), 0, 8));
        $dateReservation = date('c');

        // REQUÊTE ATOMIQUE AVEC TRANSACTION LÉGÈRE CASSANDRA PAXOS (LWT)
        $cql = "INSERT INTO reservations_par_depart (depart_id, siege, reservation_id, voyageur_id, date_reservation, statut, nom_voyageur, telephone_voyageur) VALUES (?, ?, ?, ?, ?, ?, ?, ?) IF NOT EXISTS";

        $res = $this->cassandra->query($cql, [
            $departId,
            $siege,
            $reservationId,
            $codeReference,
            $dateReservation,
            'confirmee',
            $nomVoyageur,
            $telephone
        ]);

        // Contrôle du résultat de la transaction Paxos [applied]
        if (!($res['applied'] ?? true)) {
            // Conflit de concurrence : le siège vient d'être pris par un autre voyageur
            $this->error("Conflit de réservation : Le siège n°{$siege} est déjà réservé par un autre voyageur.", 409, [
                'depart_id' => $departId,
                'siege' => $siege
            ]);
        }

        // Mettre à jour le compteur du trajet
        $trajet['sieges_reserves'] = (int)($trajet['sieges_reserves'] ?? 0) + 1;
        $this->cassandra->query("DELETE FROM trajets WHERE id = ?", [$departId]);
        $this->cassandra->query(
            "INSERT INTO trajets (id, ville_depart, destination, date_trajet, heure_depart, car_id, chauffeur_id, prix, statut, sieges_total, sieges_reserves, observations) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [$departId, $trajet['ville_depart'], $trajet['destination'], $trajet['date_trajet'], $trajet['heure_depart'], $trajet['car_id'], $trajet['chauffeur_id'], (int)$trajet['prix'], $trajet['statut'], (int)$trajet['sieges_total'], (int)$trajet['sieges_reserves'], $trajet['observations'] ?? '']
        );

        $this->success([
            'reservation_id' => $reservationId,
            'code_reference' => $codeReference,
            'depart_id' => $departId,
            'siege' => $siege,
            'statut' => 'confirmee',
            'nom_voyageur' => $nomVoyageur,
            'date_reservation' => $dateReservation
        ], "Siège n°{$siege} réservé avec succès !", 201);
    }

    /**
     * Recherche d'une réservation par référence
     */
    public function show(array $params): void {
        $ref = strtoupper($params['id'] ?? '');

        $allRes = $this->cassandra->query("SELECT * FROM reservations_par_depart");
        $found = null;

        foreach ($allRes['rows'] as $r) {
            if (($r['voyageur_id'] ?? '') === $ref || ($r['reservation_id'] ?? '') === $ref) {
                $found = $r;
                break;
            }
        }

        if (!$found) {
            $this->error('Réservation introuvable pour cette référence', 404);
        }

        // Informations du trajet associé
        $trajetRes = $this->cassandra->query("SELECT * FROM trajets WHERE id = ?", [$found['depart_id']]);
        $trajet = !empty($trajetRes['rows']) ? $trajetRes['rows'][0] : null;

        $this->success([
            'reservation' => $found,
            'trajet' => $trajet
        ]);
    }
}
