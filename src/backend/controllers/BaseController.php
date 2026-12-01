<?php
namespace FlotteBus\Controllers;

abstract class BaseController {
    protected function json(mixed $data, int $statusCode = 200): void {
        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            http_response_code($statusCode);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        if (PHP_SAPI !== 'cli') {
            exit;
        }
    }

    protected function getJsonBody(): array {
        $raw = file_get_contents('php://input');
        if (empty($raw)) {
            return $_POST ?: [];
        }
        return json_decode($raw, true) ?: [];
    }

    protected function error(string $message, int $statusCode = 400, array $extra = []): void {
        $this->json(array_merge([
            'success' => false,
            'error' => $message
        ], $extra), $statusCode);
        if (PHP_SAPI === 'cli') {
            throw new \RuntimeException($message, $statusCode);
        }
    }

    protected function success(mixed $data = null, string $message = 'Opération réussie', int $statusCode = 200): void {
        $payload = ['success' => true, 'message' => $message];
        if ($data !== null) {
            $payload['data'] = $data;
        }
        $this->json($payload, $statusCode);
    }
}
