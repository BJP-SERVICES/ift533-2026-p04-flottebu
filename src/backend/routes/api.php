<?php
namespace FlotteBus\Routes;

use FlotteBus\Controllers\AuthController;
use FlotteBus\Controllers\CarController;
use FlotteBus\Controllers\ChauffeurController;
use FlotteBus\Controllers\TrajetController;
use FlotteBus\Controllers\PlanningController;
use FlotteBus\Controllers\AdminController;
use FlotteBus\Controllers\GpsController;
use FlotteBus\Controllers\ReservationController;
use FlotteBus\Controllers\StatistiquesController;
use FlotteBus\Middleware\AuthMiddleware;

return function(Router $router) {
    // --- AUTHENTIFICATION ---
    $router->post('/api/auth/login', [AuthController::class, 'login']);
    $router->post('/api/auth/logout', [AuthController::class, 'logout']);
    $router->get('/api/auth/me', [AuthController::class, 'me']);

    // --- CARS (VÉHICULES) ---
    $router->get('/api/cars', [CarController::class, 'index']);
    $router->get('/api/cars/{id}', [CarController::class, 'show']);
    $router->post('/api/cars', [CarController::class, 'store']);
    $router->put('/api/cars/{id}', [CarController::class, 'update']);
    $router->delete('/api/cars/{id}', [CarController::class, 'destroy']);

    // --- CHAUFFEURS ---
    $router->get('/api/chauffeurs', [ChauffeurController::class, 'index']);
    $router->post('/api/chauffeurs', [ChauffeurController::class, 'store']);
    $router->put('/api/chauffeurs/{id}', [ChauffeurController::class, 'update']);
    $router->delete('/api/chauffeurs/{id}', [ChauffeurController::class, 'destroy']);

    // --- TRAJETS ---
    $router->get('/api/trajets', [TrajetController::class, 'index']);
    $router->get('/api/trajets/{id}', [TrajetController::class, 'show']);
    $router->post('/api/trajets', [TrajetController::class, 'store']);
    $router->put('/api/trajets/{id}', [TrajetController::class, 'update']);
    $router->post('/api/trajets/{id}/annuler', [TrajetController::class, 'annuler']);

    // --- PLANNINGS & EMPLOIS DU TEMPS ---
    $router->get('/api/plannings', [PlanningController::class, 'index']);
    $router->get('/api/chauffeurs/me/planning', [PlanningController::class, 'chauffeurPlanning']);

    // --- ADMINISTRATEURS ---
    $router->get('/api/administrateurs', [AdminController::class, 'index']);
    $router->post('/api/administrateurs', [AdminController::class, 'store']);
    $router->put('/api/administrateurs/{id}', [AdminController::class, 'update']);
    $router->delete('/api/administrateurs/{id}', [AdminController::class, 'destroy']);

    // --- GPS & GÉOLOCALISATION ---
    $router->post('/api/gps/position', [GpsController::class, 'updatePosition']);
    $router->get('/api/gps/cars', [GpsController::class, 'getCars']);
    $router->get('/api/gps/cars/{id}/historique', [GpsController::class, 'getHistorique']);
    $router->get('/api/gps/proximite', [GpsController::class, 'proximite']);
    $router->get('/api/gps/cars/{id}/eta', [GpsController::class, 'eta']);

    // --- DÉPARTS & RÉSERVATIONS (ESPACE VOYAGEUR) ---
    $router->get('/api/departs', [ReservationController::class, 'departs']);
    $router->get('/api/departs/{id}/sieges', [ReservationController::class, 'sieges']);
    $router->post('/api/reservations', [ReservationController::class, 'store']);
    $router->get('/api/reservations/{id}', [ReservationController::class, 'show']);

    // --- STATISTIQUES & ANALYSES (E6) ---
    $router->get('/api/statistiques/dashboard', [StatistiquesController::class, 'dashboard']);
    $router->get('/api/statistiques/vitesses', [StatistiquesController::class, 'vitesses']);
    $router->get('/api/statistiques/retards', [StatistiquesController::class, 'retards']);
    $router->get('/api/statistiques/remplissage', [StatistiquesController::class, 'remplissage']);
    $router->get('/api/statistiques/voyages', [StatistiquesController::class, 'voyages']);

    // --- SANTÉ DU SYSTÈME ---
    $router->get('/api/health', [StatistiquesController::class, 'health']);
};
