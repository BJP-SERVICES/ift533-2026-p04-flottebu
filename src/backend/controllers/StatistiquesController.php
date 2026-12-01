<?php
namespace FlotteBus\Controllers;

use FlotteBus\Config\CassandraClient;
use FlotteBus\Config\RedisClient;

class StatistiquesController extends BaseController {
    private CassandraClient $cassandra;
    private RedisClient $redis;

    public function __construct() {
        $this->cassandra = CassandraClient::getInstance();
        $this->redis = RedisClient::getInstance();
    }

    public function dashboard(): void {
        $carsRes = $this->cassandra->query("SELECT * FROM cars");
        $cars = $carsRes['rows'] ?? [];

        $totalCars = count($cars);
        $disponibles = count(array_filter($cars, fn($c) => ($c['statut'] ?? '') === 'disponible'));
        $maintenance = count(array_filter($cars, fn($c) => ($c['statut'] ?? '') === 'en maintenance'));
        $enService = count(array_filter($cars, fn($c) => ($c['statut'] ?? '') === 'en service'));

        $chfRes = $this->cassandra->query("SELECT * FROM chauffeurs");
        $chauffeurs = $chfRes['rows'] ?? [];
        $totalChauffeurs = count($chauffeurs);
        $chauffeursActifs = count(array_filter($chauffeurs, fn($c) => ($c['statut'] ?? '') === 'actif'));

        $trajetsRes = $this->cassandra->query("SELECT * FROM trajets");
        $trajets = $trajetsRes['rows'] ?? [];
        $programmes = count(array_filter($trajets, fn($t) => ($t['statut'] ?? '') === 'programme'));
        $enCours = count(array_filter($trajets, fn($t) => ($t['statut'] ?? '') === 'en service' || ($t['statut'] ?? '') === 'en cours'));

        $this->success([
            'cars_total' => $totalCars,
            'cars_disponibles' => $disponibles,
            'cars_maintenance' => $maintenance,
            'cars_en_service' => $enService,
            'chauffeurs_total' => $totalChauffeurs,
            'chauffeurs_actifs' => $chauffeursActifs,
            'voyages_programmes' => $programmes,
            'voyages_en_cours' => $enCours,
            'taux_disponibilite' => $totalCars > 0 ? round(($disponibles / $totalCars) * 100) : 0
        ]);
    }

    /**
     * E6 - Analyse 1 : Vitesse moyenne par tronçon routier (depuis statistiques_par_troncon)
     */
    public function vitesses(): void {
        $res = $this->cassandra->query("SELECT * FROM statistiques_par_troncon");
        $rows = $res['rows'] ?? [];

        $troncons = [];
        foreach ($rows as $r) {
            $troncons[] = [
                'troncon' => $r['troncon'],
                'jour' => $r['jour'] ?? date('Y-m-d'),
                'vitesse_moyenne' => round((float)($r['vitesse_moyenne'] ?? 0), 1),
                'vitesse_min' => round((float)($r['vitesse_min'] ?? 0), 1),
                'vitesse_max' => round((float)($r['vitesse_max'] ?? 0), 1),
                'mesures_positions' => (int)($r['nombre_mesures'] ?? 0)
            ];
        }

        $this->success([
            'date_analyse' => date('Y-m-d'),
            'source' => 'cassandra.statistiques_par_troncon',
            'troncons' => $troncons
        ]);
    }

    /**
     * E6 - Analyse 2 / Q5 : Retard moyen par ligne et par jour (depuis statistiques_par_ligne_jour + retards_par_ligne_jour)
     */
    public function retards(): void {
        $lignesMap = $this->getLignesLabels();
        $res = $this->cassandra->query("SELECT * FROM statistiques_par_ligne_jour");
        $rows = $res['rows'] ?? [];

        $lignes = [];
        foreach ($rows as $r) {
            $lid = $r['ligne_id'] ?? '';
            $prevus = max(1, (int)($r['voyages_prevus'] ?? 1));
            $termines = (int)($r['voyages_termines'] ?? 0);
            $retard = round((float)($r['retard_moyen_minutes'] ?? 0), 1);
            $lignes[] = [
                'ligne_id' => $lid,
                'ligne' => $lignesMap[$lid] ?? $lid,
                'jour' => $r['jour'] ?? date('Y-m-d'),
                'retard_moyen_minutes' => $retard,
                'taux_ponctualite' => round(($termines / $prevus) * 100, 1),
                'voyages_observes' => $prevus
            ];
        }

        $this->success([
            'date_analyse' => date('Y-m-d'),
            'source' => 'cassandra.statistiques_par_ligne_jour',
            'lignes' => $lignes
        ]);
    }

    /**
     * E6 - Analyse 3 : Taux de remplissage des départs (trajets + statistiques_par_ligne_jour)
     */
    public function remplissage(): void {
        $lignesMap = $this->getLignesLabels();
        $trajetsRes = $this->cassandra->query("SELECT * FROM trajets");
        $trajets = $trajetsRes['rows'] ?? [];

        $totalPlaces = 0;
        $totalReserves = 0;
        foreach ($trajets as $t) {
            $totalPlaces += (int)($t['sieges_total'] ?? 30);
            $totalReserves += (int)($t['sieges_reserves'] ?? 0);
        }

        $statsRes = $this->cassandra->query("SELECT * FROM statistiques_par_ligne_jour");
        $parLigne = [];
        foreach ($statsRes['rows'] ?? [] as $r) {
            $lid = $r['ligne_id'] ?? '';
            $parLigne[] = [
                'ligne_id' => $lid,
                'ligne' => $lignesMap[$lid] ?? $lid,
                'sieges_offerts' => (int)($r['sieges_offerts'] ?? 0),
                'sieges_occupes' => (int)($r['sieges_occupes'] ?? 0),
                'taux' => round((float)($r['taux_remplissage'] ?? 0), 1)
            ];
        }

        $tauxGlobal = $totalPlaces > 0 ? round(($totalReserves / $totalPlaces) * 100, 1) : 0.0;

        $this->success([
            'sieges_totaux' => $totalPlaces,
            'sieges_reserves' => $totalReserves,
            'taux_remplissage_global' => $tauxGlobal,
            'taux_par_ligne' => $parLigne
        ]);
    }

    /**
     * E6 - Analyse 4 : Voyages terminés par ligne et par jour
     */
    public function voyages(): void {
        $lignesMap = $this->getLignesLabels();
        $statsRes = $this->cassandra->query("SELECT * FROM statistiques_par_ligne_jour");
        $repartition = [];
        $totalTermines = 0;

        foreach ($statsRes['rows'] ?? [] as $r) {
            $lid = $r['ligne_id'] ?? '';
            $termines = (int)($r['voyages_termines'] ?? 0);
            $annules = (int)($r['voyages_annules'] ?? 0);
            $totalTermines += $termines;
            $repartition[] = [
                'ligne_id' => $lid,
                'ligne' => $lignesMap[$lid] ?? $lid,
                'termines' => $termines,
                'annules' => $annules
            ];
        }

        $this->success([
            'periode' => date('Y-m-d'),
            'total_termines_aujourdhui' => $totalTermines,
            'repartition_par_ligne' => $repartition
        ]);
    }

    private function getLignesLabels(): array {
        $res = $this->cassandra->query("SELECT * FROM lignes");
        $map = [];
        foreach ($res['rows'] ?? [] as $l) {
            $map[$l['id']] = ($l['ville_depart'] ?? '') . ' ➔ ' . ($l['destination'] ?? '');
        }
        return $map;
    }

    public function health(): void {
        $redisStatus = $this->redis->isConnected() ? 'connected' : 'emulated_fallback';
        $cassandraStatus = $this->cassandra->isConnected() ? 'connected' : 'emulated_fallback';

        $this->success([
            'status' => 'UP',
            'timestamp' => date('c'),
            'services' => [
                'cassandra' => $cassandraStatus,
                'redis' => $redisStatus,
                'php_version' => PHP_VERSION
            ]
        ]);
    }
}
