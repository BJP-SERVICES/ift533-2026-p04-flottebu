<?php
namespace FlotteBus\Routes;

/**
 * Routeur HTTP RESTful léger avec support des paramètres dynamiques {id}
 * et des middlewares
 */
class Router {
    private array $routes = [];
    private array $middlewares = [];

    public function addMiddleware(callable $middleware): void {
        $this->middlewares[] = $middleware;
    }

    public function get(string $path, callable|array $handler, array $middlewares = []): void {
        $this->addRoute('GET', $path, $handler, $middlewares);
    }

    public function post(string $path, callable|array $handler, array $middlewares = []): void {
        $this->addRoute('POST', $path, $handler, $middlewares);
    }

    public function put(string $path, callable|array $handler, array $middlewares = []): void {
        $this->addRoute('PUT', $path, $handler, $middlewares);
    }

    public function delete(string $path, callable|array $handler, array $middlewares = []): void {
        $this->addRoute('DELETE', $path, $handler, $middlewares);
    }

    private function addRoute(string $method, string $path, callable|array $handler, array $middlewares): void {
        $this->routes[] = [
            'method' => $method,
            'path' => $path,
            'handler' => $handler,
            'middlewares' => $middlewares
        ];
    }

    public function dispatch(): void {
        $requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $requestUri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

        // Gérer les requêtes CORS OPTIONS (preflight)
        if ($requestMethod === 'OPTIONS') {
            http_response_code(204);
            header("Access-Control-Allow-Origin: *");
            header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
            header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With");
            exit;
        }

        // Exécuter les middlewares globaux
        foreach ($this->middlewares as $mw) {
            $mw();
        }

        foreach ($this->routes as $route) {
            if ($route['method'] !== $requestMethod) {
                continue;
            }

            // Convertir /api/cars/{id} en expression régulière
            $pattern = preg_replace('/\{([a-zA-Z0-9_]+)\}/', '(?P<$1>[^/]+)', $route['path']);
            $pattern = "#^" . $pattern . "$#";

            if (preg_match($pattern, $requestUri, $matches)) {
                $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);

                // Exécuter les middlewares spécifiques de la route
                foreach ($route['middlewares'] as $routeMw) {
                    $routeMw();
                }

                $handler = $route['handler'];
                if (is_array($handler)) {
                    [$class, $method] = $handler;
                    $controller = new $class();
                    $controller->$method($params);
                } else {
                    $handler($params);
                }
                return;
            }
        }

        // Aucune route correspondante
        http_response_code(404);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => false,
            'error' => 'Endpoint introuvable',
            'requested_path' => $requestUri,
            'method' => $requestMethod
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }
}
