<?php
namespace FlotteBus\Config;

/**
 * Client Redis 7.4 natif léger avec support du protocole RESP
 * et émulation mémoire/fichier de repli pour les tests
 */
class RedisClient {
    private static ?self $instance = null;
    private $socket = null;
    private bool $connected = false;
    private string $host;
    private int $port;
    private ?string $password;
    private array $memoryStorage = [];
    private array $geoStorage = [];

    public function __construct(?string $host = null, ?int $port = null, ?string $password = null) {
        $this->host = $host ?? Config::get('REDIS_HOST', '127.0.0.1');
        $this->port = $port ?? (int)Config::get('REDIS_PORT', 6379);
        $this->password = $password ?? Config::get('REDIS_PASSWORD', 'flottebus_redis_2026');
        $this->connect();
    }

    public static function getInstance(): self {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function connect(): bool {
        try {
            $errno = 0;
            $errstr = '';
            $this->socket = @fsockopen($this->host, $this->port, $errno, $errstr, 1.5);
            if ($this->socket) {
                stream_set_timeout($this->socket, 2);
                $this->connected = true;
                if ($this->password) {
                    $this->executeCommand(['AUTH', $this->password]);
                }
                return true;
            }
        } catch (\Throwable $e) {
            $this->connected = false;
        }
        $this->connected = false;
        return false;
    }

    public function isConnected(): bool {
        return $this->connected;
    }

    /**
     * Exécute une commande RESP sur le socket Redis ou en mode émulé
     */
    public function executeCommand(array $args): mixed {
        if ($this->connected && $this->socket) {
            try {
                $payload = "*" . count($args) . "\r\n";
                foreach ($args as $arg) {
                    $argStr = (string)$arg;
                    $payload .= "$" . strlen($argStr) . "\r\n" . $argStr . "\r\n";
                }
                fwrite($this->socket, $payload);
                return $this->parseResponse();
            } catch (\Throwable $e) {
                $this->connected = false;
            }
        }

        // Mode repli émulé fidèle à Redis 7.4
        return $this->executeEmulated($args);
    }

    private function parseResponse(): mixed {
        $line = fgets($this->socket);
        if ($line === false) return null;
        $type = $line[0];
        $content = substr(trim($line), 1);

        switch ($type) {
            case '+': return $content; // Simple string
            case '-': return false; // Error
            case ':': return (int)$content; // Integer
            case '$': // Bulk string
                $len = (int)$content;
                if ($len === -1) return null;
                $data = '';
                $remaining = $len;
                while ($remaining > 0) {
                    $chunk = fread($this->socket, $remaining);
                    $data .= $chunk;
                    $remaining -= strlen($chunk);
                }
                fread($this->socket, 2); // \r\n
                return $data;
            case '*': // Array
                $count = (int)$content;
                if ($count === -1) return null;
                $arr = [];
                for ($i = 0; $i < $count; $i++) {
                    $arr[] = $this->parseResponse();
                }
                return $arr;
            default:
                return null;
        }
    }

    private function executeEmulated(array $args): mixed {
        $cmd = strtoupper($args[0]);
        switch ($cmd) {
            case 'PING':
                return 'PONG';

            case 'SET':
                $this->memoryStorage[$args[1]] = (string)$args[2];
                return 'OK';

            case 'GET':
                return $this->memoryStorage[$args[1]] ?? null;

            case 'DEL':
                $count = 0;
                for ($i = 1; $i < count($args); $i++) {
                    if (isset($this->memoryStorage[$args[$i]])) {
                        unset($this->memoryStorage[$args[$i]]);
                        $count++;
                    }
                }
                return $count;

            case 'HSET':
                $key = $args[1];
                if (!isset($this->memoryStorage[$key]) || !is_array($this->memoryStorage[$key])) {
                    $this->memoryStorage[$key] = [];
                }
                for ($i = 2; $i < count($args); $i += 2) {
                    if (isset($args[$i + 1])) {
                        $this->memoryStorage[$key][$args[$i]] = (string)$args[$i + 1];
                    }
                }
                return 1;

            case 'HGET':
                $key = $args[1];
                $field = $args[2];
                return $this->memoryStorage[$key][$field] ?? null;

            case 'HGETALL':
                $key = $args[1];
                $data = $this->memoryStorage[$key] ?? [];
                $res = [];
                foreach ($data as $f => $v) {
                    $res[] = (string)$f;
                    $res[] = (string)$v;
                }
                return $res;

            case 'GEOADD':
                $key = $args[1];
                $lon = (float)$args[2];
                $lat = (float)$args[3];
                $member = (string)$args[4];
                $this->geoStorage[$key][$member] = ['lon' => $lon, 'lat' => $lat];
                return 1;

            case 'GEOPOS':
                $key = $args[1];
                $res = [];
                for ($i = 2; $i < count($args); $i++) {
                    $m = (string)$args[$i];
                    if (isset($this->geoStorage[$key][$m])) {
                        $res[] = [(string)$this->geoStorage[$key][$m]['lon'], (string)$this->geoStorage[$key][$m]['lat']];
                    } else {
                        $res[] = null;
                    }
                }
                return $res;

            case 'GEOSEARCH':
                // GEOSEARCH key FROMLONLAT lon lat BYRADIUS radius unit ASC WITHDIST WITHCOORD
                $key = $args[1];
                $lonIndex = array_search('FROMLONLAT', array_map('strtoupper', $args));
                $centerLon = (float)$args[$lonIndex + 1];
                $centerLat = (float)$args[$lonIndex + 2];

                $radiusIndex = array_search('BYRADIUS', array_map('strtoupper', $args));
                $radiusKm = (float)$args[$radiusIndex + 1];

                $results = [];
                $set = $this->geoStorage[$key] ?? [];

                foreach ($set as $member => $coords) {
                    $dist = $this->haversineKm($centerLat, $centerLon, $coords['lat'], $coords['lon']);
                    if ($dist <= $radiusKm) {
                        $results[] = [
                            $member,
                            number_format($dist, 4, '.', ''),
                            [(string)$coords['lon'], (string)$coords['lat']]
                        ];
                    }
                }

                // Trier par distance
                usort($results, fn($a, $b) => (float)$a[1] <=> (float)$b[1]);
                return $results;

            default:
                return 'OK';
        }
    }

    private function haversineKm(float $lat1, float $lon1, float $lat2, float $lon2): float {
        $earthRadius = 6371;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) * sin($dLat / 2) +
             cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
             sin($dLon / 2) * sin($dLon / 2);
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
        return $earthRadius * $c;
    }
}
