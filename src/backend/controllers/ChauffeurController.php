<?php
namespace FlotteBus\Controllers;

use FlotteBus\Config\CassandraClient;

class ChauffeurController extends BaseController {
    private CassandraClient $cassandra;

    public function __construct() {
        $this->cassandra = CassandraClient::getInstance();
    }

    public function index(): void {
        $query = strtolower(trim($_GET['q'] ?? ''));
        $statut = $_GET['statut'] ?? null;

        $res = $this->cassandra->query("SELECT * FROM chauffeurs");
        $chauffeurs = $res['rows'] ?? [];

        if ($statut && $statut !== 'tous') {
            $chauffeurs = array_filter($chauffeurs, fn($c) => ($c['statut'] ?? '') === $statut);
        }

        if (!empty($query)) {
            $chauffeurs = array_filter($chauffeurs, function($c) use ($query) {
                return str_contains(strtolower($c['nom'] ?? ''), $query) ||
                       str_contains(strtolower($c['prenom'] ?? ''), $query) ||
                       str_contains(strtolower($c['matricule'] ?? ''), $query) ||
                       str_contains(strtolower($c['ville_rattachement'] ?? ''), $query);
            });
        }

        $this->success(array_values($chauffeurs));
    }

    public function store(): void {
        $b = $this->getJsonBody();
        $nom = trim($b['nom'] ?? '');
        $prenom = trim($b['prenom'] ?? '');
        $matricule = strtoupper(trim($b['matricule'] ?? ''));
        $username = strtolower(trim($b['username'] ?? ''));
        $password = $b['password'] ?? 'chauf123';
        $ville = $b['ville_rattachement'] ?? $b['villeRattachement'] ?? 'Yaoundé';
        $telephone = trim($b['telephone'] ?? '');
        $permis = trim($b['permis'] ?? '');
        $statut = $b['statut'] ?? 'actif';

        if (empty($nom) || empty($prenom) || empty($matricule) || empty($username)) {
            $this->error('Nom, prénom, matricule et identifiant sont obligatoires.', 422);
        }

        // Vérification de l'unicité du matricule et du username
        $existing = $this->cassandra->query("SELECT * FROM chauffeurs");
        foreach ($existing['rows'] as $c) {
            if (strcasecmp($c['matricule'], $matricule) === 0) {
                $this->error("Le matricule {$matricule} est déjà attribué.", 409);
            }
            if (isset($c['username']) && strcasecmp($c['username'], $username) === 0) {
                $this->error("L'identifiant {$username} est déjà utilisé.", 409);
            }
        }

        $id = 'CHF-' . str_pad((string)(count($existing['rows']) + 1), 3, '0', STR_PAD_LEFT);
        $hash = password_hash($password, PASSWORD_BCRYPT);

        $this->cassandra->query(
            "INSERT INTO chauffeurs (id, matricule, nom, prenom, telephone, permis, ville_rattachement, username, password_hash, statut, date_embauche) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [$id, $matricule, $nom, $prenom, $telephone, $permis, $ville, $username, $hash, $statut, date('c')]
        );

        $this->success(['id' => $id, 'matricule' => $matricule], 'Compte chauffeur créé avec succès', 201);
    }

    public function update(array $params): void {
        $id = $params['id'] ?? '';
        $b = $this->getJsonBody();

        $res = $this->cassandra->query("SELECT * FROM chauffeurs WHERE id = ?", [$id]);
        if (empty($res['rows'])) {
            $this->error('Chauffeur introuvable', 404);
        }

        $c = $res['rows'][0];
        $nom = trim($b['nom'] ?? $c['nom']);
        $prenom = trim($b['prenom'] ?? $c['prenom']);
        $matricule = strtoupper(trim($b['matricule'] ?? $c['matricule']));
        $username = strtolower(trim($b['username'] ?? $c['username']));
        $ville = $b['ville_rattachement'] ?? $b['villeRattachement'] ?? $c['ville_rattachement'];
        $telephone = trim($b['telephone'] ?? $c['telephone']);
        $permis = trim($b['permis'] ?? $c['permis']);
        $statut = $b['statut'] ?? $c['statut'];

        $hash = !empty($b['password']) ? password_hash($b['password'], PASSWORD_BCRYPT) : $c['password_hash'];

        $this->cassandra->query("DELETE FROM chauffeurs WHERE id = ?", [$id]);
        $this->cassandra->query(
            "INSERT INTO chauffeurs (id, matricule, nom, prenom, telephone, permis, ville_rattachement, username, password_hash, statut, date_embauche) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [$id, $matricule, $nom, $prenom, $telephone, $permis, $ville, $username, $hash, $statut, date('c')]
        );

        $this->success(null, 'Fiche chauffeur mise à jour');
    }

    public function destroy(array $params): void {
        $id = $params['id'] ?? '';

        // Vérifier si le chauffeur a des trajets programmés
        $trajetsRes = $this->cassandra->query("SELECT * FROM trajets");
        foreach ($trajetsRes['rows'] as $t) {
            if (($t['chauffeur_id'] ?? '') === $id && in_array($t['statut'], ['programme', 'en service', 'en cours'])) {
                $this->error("Action impossible : le chauffeur {$id} a des voyages programmés.", 409);
            }
        }

        $this->cassandra->query("DELETE FROM chauffeurs WHERE id = ?", [$id]);
        $this->success(null, 'Chauffeur supprimé avec succès');
    }
}
