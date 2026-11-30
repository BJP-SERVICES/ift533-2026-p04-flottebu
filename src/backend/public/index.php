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

// Si l'URI demande la racine
if ($uri === '/' || $uri === '/index.html') {
    $indexCandidates = [__DIR__ . '/index.html', __DIR__ . '/../../frontend/index.html'];
    foreach ($indexCandidates as $cand) {
        if (file_exists($cand)) {
            header('Content-Type: text/html; charset=utf-8');
            readfile($cand);
            exit;
        }
    }
}

// Servir les fichiers frontend statiques (pages HTML, css, js, images)
$publicRoot = realpath(__DIR__);
$frontendRoot = realpath(__DIR__ . '/../../frontend');

$requestedInPublic = $publicRoot ? realpath($publicRoot . '/' . ltrim($uri, '/')) : false;
$requestedInFrontend = $frontendRoot ? realpath($frontendRoot . '/' . ltrim($uri, '/')) : false;

$targetFile = null;
if ($requestedInPublic && str_starts_with($requestedInPublic, $publicRoot) && is_file($requestedInPublic) && $requestedInPublic !== __FILE__) {
    $targetFile = $requestedInPublic;
} elseif ($requestedInFrontend && str_starts_with($requestedInFrontend, $frontendRoot) && is_file($requestedInFrontend)) {
    $targetFile = $requestedInFrontend;
}

if ($targetFile) {
    $ext = strtolower(pathinfo($targetFile, PATHINFO_EXTENSION));
    $mimes = [
        'html' => 'text/html; charset=utf-8',
        'css' => 'text/css; charset=utf-8',
        'js' => 'application/javascript; charset=utf-8',
        'svg' => 'image/svg+xml',
        'json' => 'application/json',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'ico' => 'image/x-icon',
        'woff2' => 'font/woff2',
        'woff' => 'font/woff',
        'ttf' => 'font/ttf'
    ];
    header('Content-Type: ' . ($mimes[$ext] ?? 'text/plain'));
    readfile($targetFile);
    exit;
}

// Traitement des routes API
$router = new Router();
$router->addMiddleware([CorsMiddleware::class, 'handle']);

$routesLoader = require __DIR__ . '/../routes/api.php';
$routesLoader($router);

$router->dispatch();
