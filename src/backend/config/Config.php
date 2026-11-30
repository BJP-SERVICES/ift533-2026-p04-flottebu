<?php
namespace FlotteBus\Config;

/**
 * Gestionnaire de configuration centralisée pour FlotteBus
 */
class Config {
    private static array $env = [];

    public static function load(): void {
        $envFile = __DIR__ . '/../../../.env';
        if (file_exists($envFile)) {
            $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            foreach ($lines as $line) {
                $line = trim($line);
                if (str_starts_with($line, '#') || !str_contains($line, '=')) {
                    continue;
                }
                [$key, $value] = explode('=', $line, 2);
                self::$env[trim($key)] = trim($value, " \t\n\r\0\x0B\"'");
            }
        }
    }

    public static function get(string $key, mixed $default = null): mixed {
        if (empty(self::$env)) {
            self::load();
        }
        return getenv($key) ?: (self::$env[$key] ?? $default);
    }
}
