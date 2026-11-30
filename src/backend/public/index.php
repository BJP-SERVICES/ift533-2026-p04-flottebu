<?php
/**
 * FlotteBus - Front Controller (Point d'entrée HTTP)
 * Architecture MVC Full Stack NoSQL (IFT533 P04)
 */

// Autoloader PSR-4 natif de secours (autonome sans Composer obligatoire)
spl_autoload_register(function ($class) {
    $prefix = 'FlotteBus\\';
    $baseDir = __DIR__ . '/../';

    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }

    $relativeClass = substr($class, $len);
    $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';

    if (file_exists($file)) {
        require_once $file;
    }
});

// Inclure également l'autoload Composer si disponible
if (file_exists(__DIR__ . '/../../../vendor/autoload.php')) {
    require_once __DIR__ . '/../../../vendor/autoload.php';
}

use FlotteBus\Config\Config;
use FlotteBus\Middleware\CorsMiddleware;
use FlotteBus\Routes\Router;

Config::load();

$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

// Si l'URI demande un fichier frontend statique ou la racine, servir le frontend
if ($uri === '/' || $uri === '/index.html') {
    $frontendFile = __DIR__ . '/../../frontend/index.html';
    if (file_exists($frontendFile)) {
        readfile($frontendFile);
        exit;
    }
}

// Servir les fichiers frontend statiques si l'URL correspond à une page HTML ou un asset
$frontendRoot = realpath(__DIR__ . '/../../frontend');
$requestedFile = realpath($frontendRoot . '/' . ltrim($uri, '/'));

if ($requestedFile && str_starts_with($requestedFile, $frontendRoot) && is_file($requestedFile)) {
    $ext = pathinfo($requestedFile, PATHINFO_EXTENSION);
    $mimes = [
        'html' => 'text/html; charset=utf-8',
        'css' => 'text/css; charset=utf-8',
        'js' => 'application/javascript; charset=utf-8',
        'svg' => 'image/svg+xml',
        'json' => 'application/json',
        'png' => 'image/png',
        'jpg' => 'image/jpeg'
    ];
    header('Content-Type: ' . ($mimes[$ext] ?? 'text/plain'));
    readfile($requestedFile);
    exit;
}

// Traitement des routes API
$router = new Router();
$router->addMiddleware([CorsMiddleware::class, 'handle']);

$routesLoader = require __DIR__ . '/../routes/api.php';
$routesLoader($router);

$router->dispatch();
