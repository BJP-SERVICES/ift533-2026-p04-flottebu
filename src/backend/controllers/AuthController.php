<?php
namespace FlotteBus\Controllers;

use FlotteBus\Config\CassandraClient;
use FlotteBus\Config\RedisClient;

class AuthController extends BaseController {
    private CassandraClient $cassandra;
    private RedisClient $redis;

    public function __construct() {
        $this->cassandra = CassandraClient::getInstance();
        $this->redis = RedisClient::getInstance();
    }

    public function login(): void {
        $body = $this->getJsonBody();
        $identifiant = trim($body['identifiant'] ?? $body['username'] ?? '');
        $password = $body['password'] ?? '';

        if (empty($identifiant) || empty($password)) {
            $this->error('Identifiant et mot de passe requis', 400);
        }

        // 1. Chercher dans les administrateurs
        $adminRes = $this->cassandra->query(
            "SELECT * FROM administrateurs WHERE username = ?",
            [$identifiant]
        );

        $matchedUser = null;
        $role = null;

        if (!empty($adminRes['rows'])) {
            $admin = $adminRes['rows'][0];
            if (password_verify($password, $admin['password_hash']) || $admin['password_hash'] === $password) {
                if ($admin['statut'] === 'inactif') {
                    $this->error('Ce compte administrateur est désactivé.', 403);
                }
                $matchedUser = $admin;
                $role = 'admin';
            }
        }

        // 2. Si non trouvé, chercher dans les chauffeurs (par matricule ou identifiant)
        if (!$matchedUser) {
            $chfRes = $this->cassandra->query("SELECT * FROM chauffeurs");
            foreach ($chfRes['rows'] as $chf) {
                if (
                    strcasecmp($chf['matricule'], $identifiant) === 0 ||
                    (isset($chf['username']) && strcasecmp($chf['username'], $identifiant) === 0)
                ) {
                    if (password_verify($password, $chf['password_hash']) || $chf['password_hash'] === $password) {
                        if ($chf['statut'] === 'inactif') {
                            $this->error('Ce compte chauffeur est actuellement désactivé.', 403);
                        }
                        $matchedUser = $chf;
                        $role = 'chauffeur';
                        break;
                    }
                }
            }
        }

        if (!$matchedUser) {
            $this->error('Identifiant/matricule ou mot de passe incorrect.', 401);
        }

        // Générer un jeton de session cryptographique aléatoire
        $token = bin2hex(random_bytes(32));
        $sessionKey = 'session:' . $token;

        $sessionPayload = [
            'id' => $matchedUser['id'],
            'username' => $matchedUser['username'] ?? $matchedUser['matricule'],
            'nom' => $matchedUser['nom'],
            'prenom' => $matchedUser['prenom'],
            'role' => $role,
            'matricule' => $matchedUser['matricule'] ?? '',
            'ville_rattachement' => $matchedUser['ville_rattachement'] ?? '',
            'created_at' => date('c')
        ];

        // Stockage de la session dans Redis avec expiration (8 heures)
        $hsetCmd = ['HSET', $sessionKey];
        foreach ($sessionPayload as $k => $v) {
            $hsetCmd[] = $k;
            $hsetCmd[] = (string)$v;
        }
        $this->redis->executeCommand($hsetCmd);
        $this->redis->executeCommand(['EXPIRE', $sessionKey, 28800]);

        // Cookie HTTP-Only sécurisé
        setcookie('flottebus_token', $token, [
            'expires' => time() + 28800,
            'path' => '/',
            'httponly' => true,
            'samesite' => 'Lax'
        ]);

        $this->success([
            'token' => $token,
            'user' => $sessionPayload
        ], 'Connexion réussie');
    }

    public function logout(): void {
        $token = $_COOKIE['flottebus_token'] ?? null;
        if ($token) {
            $this->redis->executeCommand(['DEL', 'session:' . $token]);
            setcookie('flottebus_token', '', ['expires' => time() - 3600, 'path' => '/']);
        }
        $this->success(null, 'Déconnexion effectuée');
    }

    public function me(): void {
        $user = \FlotteBus\Middleware\AuthMiddleware::getAuthenticatedUser();
        if (!$user) {
            $this->error('Non authentifié', 401);
        }
        $this->success($user);
    }
}
