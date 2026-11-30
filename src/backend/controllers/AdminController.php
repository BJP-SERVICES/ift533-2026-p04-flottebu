<?php
namespace FlotteBus\Controllers;

use FlotteBus\Config\CassandraClient;

class AdminController extends BaseController {
    private CassandraClient $cassandra;

    public function __construct() {
        $this->cassandra = CassandraClient::getInstance();
    }

    public function index(): void {
        $res = $this->cassandra->query("SELECT * FROM administrateurs");
        $admins = $res['rows'] ?? [];

        // Ne pas exposer le hash des mots de passe
        foreach ($admins as &$a) {
            unset($a['password_hash']);
        }
        $this->success($admins);
    }

    public function store(): void {
        $b = $this->getJsonBody();
        $nom = trim($b['nom'] ?? '');
        $prenom = trim($b['prenom'] ?? '');
        $username = strtolower(trim($b['username'] ?? ''));
        $password = $b['password'] ?? 'admin123';
        $email = trim($b['email'] ?? "{$username}@flottebus.cm");
        $statut = $b['statut'] ?? 'actif';

        if (empty($nom) || empty($prenom) || empty($username)) {
            $this->error('Nom, prénom et identifiant sont obligatoires.', 422);
        }

        $existing = $this->cassandra->query("SELECT * FROM administrateurs");
        foreach ($existing['rows'] as $a) {
            if (strcasecmp($a['username'], $username) === 0) {
                $this->error("L'identifiant {$username} est déjà utilisé par un autre administrateur.", 409);
            }
        }

        $id = 'ADM-' . str_pad((string)(count($existing['rows']) + 1), 3, '0', STR_PAD_LEFT);
        $hash = password_hash($password, PASSWORD_BCRYPT);

        $this->cassandra->query(
            "INSERT INTO administrateurs (id, nom, prenom, username, password_hash, email, statut, role, cree_le) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [$id, $nom, $prenom, $username, $hash, $email, $statut, 'admin', date('c')]
        );

        $this->success(['id' => $id, 'username' => $username], 'Administrateur créé avec succès', 201);
    }

    public function update(array $params): void {
        $id = $params['id'] ?? '';
        $b = $this->getJsonBody();

        $res = $this->cassandra->query("SELECT * FROM administrateurs WHERE id = ?", [$id]);
        if (empty($res['rows'])) {
            $this->error('Administrateur introuvable', 404);
        }

        $a = $res['rows'][0];
        $statut = $b['statut'] ?? $a['statut'];

        // Sécurité : interdiction de désactiver le dernier administrateur actif
        if ($statut === 'inactif') {
            $allAdmins = $this->cassandra->query("SELECT * FROM administrateurs");
            $activeOthers = array_filter($allAdmins['rows'], fn($adm) => $adm['id'] !== $id && $adm['statut'] === 'actif');
            if (empty($activeOthers)) {
                $this->error('Action impossible : vous ne pouvez pas désactiver le dernier administrateur actif.', 409);
            }
        }

        $nom = trim($b['nom'] ?? $a['nom']);
        $prenom = trim($b['prenom'] ?? $a['prenom']);
        $email = trim($b['email'] ?? $a['email']);
        $hash = !empty($b['password']) ? password_hash($b['password'], PASSWORD_BCRYPT) : $a['password_hash'];

        $this->cassandra->query("DELETE FROM administrateurs WHERE id = ?", [$id]);
        $this->cassandra->query(
            "INSERT INTO administrateurs (id, nom, prenom, username, password_hash, email, statut, role, cree_le) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [$id, $nom, $prenom, $a['username'], $hash, $email, $statut, 'admin', $a['cree_le'] ?? date('c')]
        );

        $this->success(null, 'Administrateur mis à jour');
    }

    public function destroy(array $params): void {
        $id = $params['id'] ?? '';

        $allAdmins = $this->cassandra->query("SELECT * FROM administrateurs");
        $target = null;
        $activeCount = 0;

        foreach ($allAdmins['rows'] as $a) {
            if ($a['id'] === $id) $target = $a;
            if ($a['statut'] === 'actif') $activeCount++;
        }

        if (!$target) {
            $this->error('Administrateur introuvable', 404);
        }

        // Sécurité : interdiction de supprimer le dernier compte actif
        if ($target['statut'] === 'actif' && $activeCount <= 1) {
            $this->error('Action impossible : vous ne pouvez pas supprimer le seul administrateur actif du système.', 409);
        }

        $this->cassandra->query("DELETE FROM administrateurs WHERE id = ?", [$id]);
        $this->success(null, 'Administrateur supprimé avec succès');
    }
}
