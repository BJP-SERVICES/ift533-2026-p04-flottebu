<?php
namespace FlotteBus\Controllers;

use FlotteBus\Config\CassandraClient;
use FlotteBus\Middleware\AuthMiddleware;

class PlanningController extends BaseController {
    private CassandraClient $cassandra;

    public function __construct() {
        $this->cassandra = CassandraClient::getInstance();
    }

    public function index(): void {
        $chauffeurId = $_GET['chauffeur_id'] ?? null;
        $dateDebut = $_GET['date_debut'] ?? null;
        $dateFin = $_GET['date_fin'] ?? null;

        $res = $this->cassandra->query("SELECT * FROM trajets");
        $trajets = $res['rows'] ?? [];

        if ($chauffeurId && $chauffeurId !== 'tous') {
            $trajets = array_filter($trajets, fn($t) => ($t['chauffeur_id'] ?? '') === $chauffeurId);
        }

        if ($dateDebut && $dateFin) {
            $trajets = array_filter($trajets, function($t) use ($dateDebut, $dateFin) {
                $d = $t['date_trajet'] ?? '';
                return $d >= $dateDebut && $d <= $dateFin;
            });
        }

        $trajetCtrl = new TrajetController();
        $ref = new \ReflectionClass($trajetCtrl);
        $method = $ref->getMethod('enrichTrajets');
        $method->setAccessible(true);
        $enriched = $method->invoke($trajetCtrl, array_values($trajets));

        $this->success($enriched);
    }

    public function chauffeurPlanning(): void {
        $user = AuthMiddleware::getAuthenticatedUser();
        if (!$user) {
            $this->error('Non authentifié', 401);
        }

        $chauffeurId = $user['id'];
        $res = $this->cassandra->query("SELECT * FROM trajets WHERE chauffeur_id = ?", [$chauffeurId]);
        $trajets = $res['rows'] ?? [];

        $trajetCtrl = new TrajetController();
        $ref = new \ReflectionClass($trajetCtrl);
        $method = $ref->getMethod('enrichTrajets');
        $method->setAccessible(true);
        $enriched = $method->invoke($trajetCtrl, array_values($trajets));

        $this->success($enriched);
    }
}
