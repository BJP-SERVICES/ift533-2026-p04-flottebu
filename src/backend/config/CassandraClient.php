<?php
namespace FlotteBus\Config;

/**
 * Client Apache Cassandra 5.0 natif PHP (Protocole binaire CQL v4)
 * - Connexion TCP authentifiée (STARTUP / AUTH_RESPONSE)
 * - Requêtes préparées (PREPARE / EXECUTE) et lots UNLOGGED BATCH (pour 5M positions)
 * - Niveaux de cohérence configurables (ONE, QUORUM, ALL, LOCAL_QUORUM)
 * - Support natif des Transactions Légères Paxos (LWT IF NOT EXISTS / [applied])
 * - Support du Tracing Cassandra (flag 0x02 -> trace_id UUID)
 * - Mode repli JSON sécurisé (LOCK_EX) uniquement si aucun nœud Cassandra n'est joignable hors Docker
 */
class CassandraClient {
    private static ?self $instance = null;
    private array $hosts;
    private int $port;
    private string $keyspace;
    private string $user;
    private string $password;
    private $socket = null;
    private bool $connected = false;
    private bool $keyspaceSelected = false;
    private int $consistencyLevel = 4; // QUORUM par défaut
    private bool $tracingEnabled = false;
    private bool $throwOnError = false;
    private ?string $lastTraceId = null;
    private ?string $lastError = null;
    private array $preparedCache = [];
    private int $streamId = 1;

    // Fichier de persistance locale de secours (hors cluster Docker uniquement)
    private string $storagePath;
    private array $dataStore = [];

    // Constantes des niveaux de cohérence CQL v4
    public const CONSISTENCY_ONE = 0x0001;
    public const CONSISTENCY_QUORUM = 0x0004;
    public const CONSISTENCY_ALL = 0x0005;
    public const CONSISTENCY_LOCAL_QUORUM = 0x0006;
    public const CONSISTENCY_SERIAL = 0x0008;

    // Opcodes CQL v4
    private const OP_ERROR         = 0x00;
    private const OP_STARTUP       = 0x01;
    private const OP_READY         = 0x02;
    private const OP_AUTHENTICATE  = 0x03;
    private const OP_QUERY         = 0x07;
    private const OP_RESULT        = 0x08;
    private const OP_PREPARE       = 0x09;
    private const OP_EXECUTE       = 0x0A;
    private const OP_BATCH         = 0x0D;
    private const OP_AUTH_RESPONSE = 0x0F;
    private const OP_AUTH_SUCCESS  = 0x10;

    public function __construct(
        ?array $hosts = null,
        ?int $port = null,
        ?string $keyspace = null,
        ?string $user = null,
        ?string $password = null
    ) {
        $rawHosts = $hosts ?? explode(',', Config::get('CASSANDRA_HOSTS', '127.0.0.1'));
        $this->hosts = array_filter(array_map('trim', $rawHosts));
        $this->port = $port ?? (int)Config::get('CASSANDRA_PORT', 9042);
        $this->keyspace = $keyspace ?? Config::get('CASSANDRA_KEYSPACE', 'flottebus_ks');
        $this->user = $user ?? Config::get('CASSANDRA_USER', 'flottebus_admin');
        $this->password = $password ?? Config::get('CASSANDRA_PASSWORD', 'flottebus_pass_2026');

        $this->storagePath = __DIR__ . '/../../../data/cassandra_store.json';
        if (!$this->connect()) {
            $this->loadStorage();
        }
    }

    public static function getInstance(): self {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public static function resetInstance(): void {
        if (self::$instance && self::$instance->socket) {
            @fclose(self::$instance->socket);
        }
        self::$instance = null;
    }

    private function connect(): bool {
        foreach ($this->hosts as $host) {
            try {
                $errno = 0;
                $errstr = '';
                $sock = @fsockopen($host, $this->port, $errno, $errstr, 2.5);
                if (!$sock) {
                    continue;
                }
                stream_set_timeout($sock, 45);
                $this->socket = $sock;

                // Handshake CQL v4 STARTUP
                $startupBody = $this->packStringMap(['CQL_VERSION' => '3.0.0']);
                $resp = $this->sendFrame(self::OP_STARTUP, $startupBody, false);

                if ($resp['opcode'] === self::OP_AUTHENTICATE) {
                    $authToken = "\x00" . $this->user . "\x00" . $this->password;
                    $authBody = $this->packBytes($authToken);
                    $authResp = $this->sendFrame(self::OP_AUTH_RESPONSE, $authBody, false);
                    if ($authResp['opcode'] !== self::OP_AUTH_SUCCESS) {
                        @fclose($sock);
                        $this->socket = null;
                        continue;
                    }
                } elseif ($resp['opcode'] !== self::OP_READY) {
                    @fclose($sock);
                    $this->socket = null;
                    continue;
                }

                $this->connected = true;
                $this->preparedCache = [];

                // Sélection du keyspace si existant
                if (!empty($this->keyspace)) {
                    try {
                        $this->executeRawQuery("USE \"{$this->keyspace}\"", self::CONSISTENCY_ONE, false);
                        $this->keyspaceSelected = true;
                    } catch (\Throwable $e) {
                        $this->keyspaceSelected = false;
                    }
                }
                return true;
            } catch (\Throwable $e) {
                if ($this->socket) {
                    @fclose($this->socket);
                    $this->socket = null;
                }
            }
        }
        $this->connected = false;
        return false;
    }

    public function setConsistency(int $level): self {
        $this->consistencyLevel = $level;
        return $this;
    }

    public function getConsistency(): int {
        return $this->consistencyLevel;
    }

    public function enableTracing(bool $enable = true): self {
        $this->tracingEnabled = $enable;
        return $this;
    }

    public function setThrowOnError(bool $throw = true): self {
        $this->throwOnError = $throw;
        return $this;
    }

    public function getLastTraceId(): ?string {
        return $this->lastTraceId;
    }

    public function getLastError(): ?string {
        return $this->lastError;
    }

    public function isConnected(): bool {
        return $this->connected;
    }

    public function isKeyspaceSelected(): bool {
        return $this->keyspaceSelected;
    }

    /**
     * Exécute une requête CQL avec niveau de cohérence, requêtes préparées, LWT et tracing
     */
    public function query(string $cql, array $params = []): array {
        $startTime = microtime(true);
        $this->lastError = null;
        $this->lastTraceId = null;

        if ($this->connected && $this->socket) {
            try {
                if (!$this->keyspaceSelected && !empty($this->keyspace) && !preg_match('/^\s*(CREATE\s+KEYSPACE|USE)\b/i', $cql)) {
                    try {
                        $this->executeRawQuery("USE \"{$this->keyspace}\"", self::CONSISTENCY_ONE, false);
                        $this->keyspaceSelected = true;
                    } catch (\Throwable $e) {
                        // Ignore si non encore créé
                    }
                }

                $upperCql = strtoupper(ltrim($cql));
                $isDml = str_starts_with($upperCql, 'INSERT') || str_starts_with($upperCql, 'UPDATE') || str_starts_with($upperCql, 'DELETE');
                $isLWT = $isDml && (str_contains($upperCql, 'IF NOT EXISTS') || str_contains($upperCql, 'IF EXISTS'));

                if (empty($params)) {
                    $result = $this->executeRawQuery($cql, $this->consistencyLevel, $isLWT);
                } else {
                    $result = $this->executePrepared($cql, $params, $this->consistencyLevel, $isLWT);
                }

                $durationMs = (microtime(true) - $startTime) * 1000;
                return [
                    'rows' => $result['rows'],
                    'applied' => $result['applied'],
                    'duration_ms' => round($durationMs, 3),
                    'consistency' => $this->consistencyLevel,
                    'trace_id' => $this->lastTraceId
                ];
            } catch (\Throwable $e) {
                $this->lastError = $e->getMessage();
                if ($this->throwOnError) {
                    throw $e;
                }
                return [
                    'rows' => [],
                    'applied' => false,
                    'error' => $e->getMessage(),
                    'duration_ms' => round((microtime(true) - $startTime) * 1000, 3),
                    'consistency' => $this->consistencyLevel,
                    'trace_id' => $this->lastTraceId
                ];
            }
        }

        // Fallback hors Docker uniquement
        $result = $this->executeInternal($cql, $params);
        $durationMs = (microtime(true) - $startTime) * 1000;

        return [
            'rows' => $result['rows'] ?? [],
            'applied' => $result['applied'] ?? true,
            'duration_ms' => round($durationMs, 3),
            'consistency' => $this->consistencyLevel,
            'trace_id' => $this->lastTraceId
        ];
    }

    /**
     * Exécute un lot UNLOGGED BATCH de requêtes préparées (haute performance pour une même partition)
     */
    public function executeBatch(string $cql, array $rowsOfParams): bool {
        if (empty($rowsOfParams)) {
            return true;
        }
        if (!$this->connected || !$this->socket) {
            foreach ($rowsOfParams as $params) {
                $this->executeInternal($cql, $params);
            }
            return true;
        }

        $prep = $this->prepare($cql);
        $body = "\x01"; // Type 1 = UNLOGGED batch
        $body .= pack('n', count($rowsOfParams));

        foreach ($rowsOfParams as $params) {
            $body .= "\x01"; // Kind 1 = Prepared statement
            $body .= $this->packShortBytes($prep['id']);
            $body .= pack('n', count($params));
            foreach ($params as $idx => $val) {
                $typeId = $prep['param_types'][$idx] ?? 0x000D;
                $encoded = $this->encodeValue($val, $typeId);
                $body .= $this->packBytes($encoded);
            }
        }

        $body .= pack('n', $this->consistencyLevel);
        $body .= "\x00"; // Flags

        $resp = $this->sendFrame(self::OP_BATCH, $body, $this->tracingEnabled);
        $this->parseResultFrame($resp);
        return true;
    }

    private function prepare(string $cql): array {
        if (isset($this->preparedCache[$cql])) {
            return $this->preparedCache[$cql];
        }

        $body = $this->packLongString($cql);
        $resp = $this->sendFrame(self::OP_PREPARE, $body, false);
        $parsed = $this->parseResultFrame($resp);
        $this->preparedCache[$cql] = $parsed;
        return $parsed;
    }

    private function executePrepared(string $cql, array $params, int $consistency, bool $isLWT): array {
        $prep = $this->prepare($cql);

        $body = $this->packShortBytes($prep['id']);
        $body .= pack('n', $consistency);

        $flags = 0x01; // Has values
        if ($isLWT) {
            $flags |= 0x10; // With serial consistency (CQL v4 spec bit 4 = 0x10)
        }
        $body .= chr($flags);

        $body .= pack('n', count($params));
        foreach ($params as $idx => $val) {
            $typeId = $prep['param_types'][$idx] ?? 0x000D;
            $encoded = $this->encodeValue($val, $typeId);
            $body .= $this->packBytes($encoded);
        }

        if ($isLWT) {
            $body .= pack('n', self::CONSISTENCY_SERIAL);
        }

        $resp = $this->sendFrame(self::OP_EXECUTE, $body, $this->tracingEnabled);
        return $this->parseResultFrame($resp);
    }

    private function executeRawQuery(string $cql, int $consistency, bool $isLWT): array {
        $body = $this->packLongString($cql);
        $body .= pack('n', $consistency);
        $flags = $isLWT ? 0x10 : 0x00;
        $body .= chr($flags);
        if ($isLWT) {
            $body .= pack('n', self::CONSISTENCY_SERIAL);
        }
        $resp = $this->sendFrame(self::OP_QUERY, $body, $this->tracingEnabled);
        return $this->parseResultFrame($resp);
    }

    private function sendFrame(int $opcode, string $body, bool $trace): array {
        if (!$this->socket) {
            throw new \RuntimeException('Socket Cassandra fermé');
        }
        $this->streamId = ($this->streamId % 32000) + 1;
        $flags = $trace ? 0x02 : 0x00;
        $header = pack('CCnCN', 0x04, $flags, $this->streamId, $opcode, strlen($body));
        $packet = $header . $body;

        $written = 0;
        $total = strlen($packet);
        while ($written < $total) {
            $n = @fwrite($this->socket, substr($packet, $written));
            if ($n === false || $n === 0) {
                throw new \RuntimeException('Erreur écriture socket Cassandra');
            }
            $written += $n;
        }

        $respHdr = $this->readExact(9);
        $meta = unpack('Cversion/Cflags/nstream/Copcode/Nlength', $respHdr);
        $respBody = $meta['length'] > 0 ? $this->readExact($meta['length']) : '';

        $offset = 0;
        if (($meta['flags'] & 0x02) && strlen($respBody) >= 16) {
            $uuidBin = substr($respBody, $offset, 16);
            $this->lastTraceId = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($uuidBin), 4));
            $offset += 16;
        }
        if ($meta['flags'] & 0x08) {
            // Warnings [string list]
            $wCount = $this->readShort($respBody, $offset);
            for ($w = 0; $w < $wCount; $w++) {
                $this->readString($respBody, $offset);
            }
        }
        if ($meta['flags'] & 0x04) {
            // Custom payload [bytes map]
            $pCount = $this->readShort($respBody, $offset);
            for ($p = 0; $p < $pCount; $p++) {
                $this->readString($respBody, $offset);
                $this->readBytes($respBody, $offset);
            }
        }

        $payload = substr($respBody, $offset);
        if ($meta['opcode'] === self::OP_ERROR) {
            $errOff = 0;
            $errCode = $this->readInt($payload, $errOff);
            $errMsg = $this->readString($payload, $errOff);
            throw new \RuntimeException("Cassandra CQL Error [0x" . dechex($errCode) . "]: {$errMsg}", $errCode);
        }

        return ['opcode' => $meta['opcode'], 'body' => $payload];
    }

    private function parseResultFrame(array $resp): array {
        if ($resp['opcode'] !== self::OP_RESULT) {
            return ['rows' => [], 'applied' => true];
        }
        $buf = $resp['body'];
        $off = 0;
        $kind = $this->readInt($buf, $off);

        switch ($kind) {
            case 0x0001: // VOID
            case 0x0003: // SET_KEYSPACE
            case 0x0005: // SCHEMA_CHANGE
                return ['rows' => [], 'applied' => true];

            case 0x0002: // ROWS
                $flags = $this->readInt($buf, $off);
                $colCount = $this->readInt($buf, $off);
                if ($flags & 0x0002) {
                    $this->readBytes($buf, $off); // paging_state
                }
                $cols = [];
                if (!($flags & 0x0004)) {
                    $globalSpec = ($flags & 0x0001) !== 0;
                    if ($globalSpec) {
                        $this->readString($buf, $off); // keyspace
                        $this->readString($buf, $off); // table
                    }
                    for ($c = 0; $c < $colCount; $c++) {
                        if (!$globalSpec) {
                            $this->readString($buf, $off);
                            $this->readString($buf, $off);
                        }
                        $colName = $this->readString($buf, $off);
                        $colType = $this->readOptionType($buf, $off);
                        $cols[] = ['name' => $colName, 'type' => $colType];
                    }
                }
                $rowCount = $this->readInt($buf, $off);
                $rows = [];
                $applied = true;
                for ($r = 0; $r < $rowCount; $r++) {
                    $row = [];
                    for ($c = 0; $c < $colCount; $c++) {
                        $raw = $this->readBytes($buf, $off);
                        $colName = $cols[$c]['name'] ?? "col_{$c}";
                        $colType = $cols[$c]['type'] ?? 0x000D;
                        $val = $this->decodeValue($raw, $colType);
                        $row[$colName] = $val;
                        if ($colName === '[applied]') {
                            $applied = (bool)$val;
                        }
                    }
                    $rows[] = $row;
                }
                return ['rows' => $rows, 'applied' => $applied];

            case 0x0004: // PREPARED
                $prepId = $this->readShortBytes($buf, $off);
                $flags = $this->readInt($buf, $off);
                $colCount = $this->readInt($buf, $off);
                $pkCount = $this->readInt($buf, $off);
                for ($p = 0; $p < $pkCount; $p++) {
                    $this->readShort($buf, $off); // pk_index
                }
                $paramTypes = [];
                if (!($flags & 0x0004)) {
                    $globalSpec = ($flags & 0x0001) !== 0;
                    if ($globalSpec) {
                        $this->readString($buf, $off);
                        $this->readString($buf, $off);
                    }
                    for ($c = 0; $c < $colCount; $c++) {
                        if (!$globalSpec) {
                            $this->readString($buf, $off);
                            $this->readString($buf, $off);
                        }
                        $this->readString($buf, $off); // col name
                        $paramTypes[] = $this->readOptionType($buf, $off);
                    }
                }
                return ['id' => $prepId, 'param_types' => $paramTypes];

            default:
                return ['rows' => [], 'applied' => true];
        }
    }

    private function readExact(int $length): string {
        $data = '';
        $remaining = $length;
        while ($remaining > 0) {
            $chunk = @fread($this->socket, $remaining);
            if ($chunk === false || $chunk === '') {
                throw new \RuntimeException('Timeout ou perte de connexion Cassandra');
            }
            $data .= $chunk;
            $remaining -= strlen($chunk);
        }
        return $data;
    }

    private function packString(string $s): string {
        return pack('n', strlen($s)) . $s;
    }

    private function packLongString(string $s): string {
        return pack('N', strlen($s)) . $s;
    }

    private function packShortBytes(string $b): string {
        return pack('n', strlen($b)) . $b;
    }

    private function packBytes(?string $b): string {
        if ($b === null) {
            return pack('N', 0xFFFFFFFF);
        }
        return pack('N', strlen($b)) . $b;
    }

    private function packStringMap(array $map): string {
        $out = pack('n', count($map));
        foreach ($map as $k => $v) {
            $out .= $this->packString((string)$k) . $this->packString((string)$v);
        }
        return $out;
    }

    private function readShort(string $buf, int &$off): int {
        $v = unpack('n', substr($buf, $off, 2))[1];
        $off += 2;
        return $v;
    }

    private function readInt(string $buf, int &$off): int {
        $v = unpack('N', substr($buf, $off, 4))[1];
        $off += 4;
        if ($v >= 0x80000000) {
            $v -= 0x100000000;
        }
        return $v;
    }

    private function readString(string $buf, int &$off): string {
        $len = $this->readShort($buf, $off);
        $s = $len > 0 ? substr($buf, $off, $len) : '';
        $off += $len;
        return $s;
    }

    private function readShortBytes(string $buf, int &$off): string {
        $len = $this->readShort($buf, $off);
        $b = $len > 0 ? substr($buf, $off, $len) : '';
        $off += $len;
        return $b;
    }

    private function readBytes(string $buf, int &$off): ?string {
        $len = $this->readInt($buf, $off);
        if ($len < 0) {
            return null;
        }
        $b = $len > 0 ? substr($buf, $off, $len) : '';
        $off += $len;
        return $b;
    }

    private function readOptionType(string $buf, int &$off): int {
        $typeId = $this->readShort($buf, $off);
        if ($typeId === 0x0000) {
            $this->readString($buf, $off); // Custom class name
        } elseif ($typeId === 0x0020 || $typeId === 0x0022) {
            $this->readOptionType($buf, $off); // list / set inner
        } elseif ($typeId === 0x0021) {
            $this->readOptionType($buf, $off);
            $this->readOptionType($buf, $off); // map k, v
        }
        return $typeId;
    }

    private function encodeValue(mixed $val, int $typeId): ?string {
        if ($val === null) {
            return null;
        }
        return match ($typeId) {
            0x0004 => chr((bool)$val ? 1 : 0), // boolean
            0x0009 => pack('N', (int)$val & 0xFFFFFFFF), // int
            0x0002 => pack('J', (int)$val), // bigint
            0x0007 => pack('E', (float)$val), // double
            0x0008 => pack('G', (float)$val), // float
            0x000B => pack('J', is_numeric($val) ? (int)$val : ((int)(strtotime((string)$val) * 1000))), // timestamp
            0x0011 => pack('N', (int)floor(strtotime(substr((string)$val, 0, 10) . ' 00:00:00 UTC') / 86400) + 2147483648), // date
            0x000C => $this->encodeUuid((string)$val), // uuid
            default => (string)$val // text / varchar / ascii
        };
    }

    private function encodeUuid(string $val): string {
        $hex = str_replace('-', '', trim($val));
        if (strlen($hex) === 32 && ctype_xdigit($hex)) {
            return hex2bin($hex);
        }
        // Génère un UUID déterministe MD5 si chaîne non-UUID passée
        return hex2bin(md5($val));
    }

    private function decodeValue(?string $raw, int $typeId): mixed {
        if ($raw === null) {
            return null;
        }
        return match ($typeId) {
            0x0004 => ord($raw[0]) !== 0, // boolean
            0x0009 => $this->unpackSignedInt($raw), // int
            0x0002 => unpack('J', $raw)[1], // bigint
            0x0007 => unpack('E', $raw)[1], // double
            0x0008 => unpack('G', $raw)[1], // float
            0x000B => date('c', (int)round(unpack('J', $raw)[1] / 1000)), // timestamp
            0x0011 => gmdate('Y-m-d', ((unpack('N', $raw)[1]) - 2147483648) * 86400), // date
            0x000C => vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($raw), 4)), // uuid
            default => $raw
        };
    }

    private function unpackSignedInt(string $raw): int {
        $v = unpack('N', $raw)[1];
        return ($v >= 0x80000000) ? ($v - 0x100000000) : $v;
    }

    // ==================== FALLBACK LOCAL HORS DOCKER ====================

    private function executeInternal(string $cql, array $params): array {
        $trimmed = trim($cql);
        $upper = strtoupper($trimmed);
        $isLWT = str_contains($upper, 'IF NOT EXISTS');

        preg_match('/(?:FROM|INTO|UPDATE)\s+([a-zA-Z0-9_]+)/i', $trimmed, $matches);
        $table = $matches[1] ?? 'default';

        if (!isset($this->dataStore[$table])) {
            $this->dataStore[$table] = [];
        }

        if (str_starts_with($upper, 'SELECT')) {
            $rows = $this->dataStore[$table] ?? [];
            if (preg_match('/WHERE\s+(.+)$/i', $trimmed, $whereMatches)) {
                $condPart = preg_replace('/\s+ALLOW\s+FILTERING\s*$/i', '', $whereMatches[1]);
                $conditions = explode('AND', $condPart);
                foreach ($conditions as $cond) {
                    $cond = trim($cond);
                    if (preg_match('/([a-zA-Z0-9_]+)\s*=\s*(.+)/', $cond, $cMatches)) {
                        $col = trim($cMatches[1]);
                        $val = trim($cMatches[2], " '\"");
                        if ($val === '?') {
                            $val = array_shift($params);
                        }
                        $rows = array_filter($rows, fn($r) => isset($r[$col]) && (string)$r[$col] === (string)$val);
                    }
                }
            }
            return ['rows' => array_values($rows), 'applied' => true];
        }

        if (str_starts_with($upper, 'INSERT')) {
            preg_match('/\(([^)]+)\)\s+VALUES\s*\(([^)]+)\)/i', $trimmed, $valMatches);
            if (!empty($valMatches)) {
                $cols = array_map('trim', explode(',', $valMatches[1]));
                $row = [];
                foreach ($cols as $idx => $col) {
                    $row[$col] = $params[$idx] ?? null;
                }
                if ($isLWT) {
                    $exists = false;
                    foreach ($this->dataStore[$table] as $existing) {
                        if (isset($row['depart_id']) && isset($row['siege'])) {
                            if ((string)$existing['depart_id'] === (string)$row['depart_id'] && (int)$existing['siege'] === (int)$row['siege']) {
                                $exists = true;
                                break;
                            }
                        } elseif (isset($row['id']) && (string)$existing['id'] === (string)$row['id']) {
                            $exists = true;
                            break;
                        }
                    }
                    if ($exists) {
                        return ['rows' => [], 'applied' => false];
                    }
                }
                $this->dataStore[$table][] = $row;
                $this->saveStorage();
                return ['rows' => [], 'applied' => true];
            }
        }

        if (str_starts_with($upper, 'DELETE')) {
            if (preg_match('/WHERE\s+([a-zA-Z0-9_]+)\s*=\s*(.+)/i', $trimmed, $delMatches)) {
                $col = trim($delMatches[1]);
                $val = trim($delMatches[2], " '\"");
                if ($val === '?') $val = array_shift($params);
                $this->dataStore[$table] = array_values(array_filter($this->dataStore[$table], fn($r) => !isset($r[$col]) || (string)$r[$col] !== (string)$val));
                $this->saveStorage();
            }
            return ['rows' => [], 'applied' => true];
        }

        return ['rows' => [], 'applied' => true];
    }

    private function loadStorage(): void {
        if (file_exists($this->storagePath)) {
            $json = @file_get_contents($this->storagePath);
            $decoded = json_decode($json ?: '', true);
            if (is_array($decoded) && !empty($decoded)) {
                $this->dataStore = $decoded;
                return;
            }
        }
        $this->seedInitialStore();
    }

    private function saveStorage(): void {
        $dir = dirname($this->storagePath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        @file_put_contents($this->storagePath, json_encode($this->dataStore, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    private function seedInitialStore(): void {
        $this->dataStore = [
            'cars' => [
                ['id' => 'CAR-001', 'immatriculation' => 'LT-512-AB', 'marque' => 'Toyota', 'modele' => 'Coaster Executive', 'capacite' => 32, 'climatisation' => true, 'statut' => 'disponible', 'annee' => 2024],
                ['id' => 'CAR-002', 'immatriculation' => 'CE-452-AB', 'marque' => 'Toyota', 'modele' => 'Coaster VIP', 'capacite' => 30, 'climatisation' => true, 'statut' => 'en service', 'annee' => 2025],
                ['id' => 'CAR-003', 'immatriculation' => 'AD-198-XY', 'marque' => 'Mercedes-Benz', 'modele' => 'Tourismo 15 RHD', 'capacite' => 54, 'climatisation' => true, 'statut' => 'en service', 'annee' => 2023],
                ['id' => 'CAR-004', 'immatriculation' => 'OU-774-BB', 'marque' => 'Yutong', 'modele' => 'ZK6122HD Grand Confort', 'capacite' => 60, 'climatisation' => true, 'statut' => 'disponible', 'annee' => 2024],
                ['id' => 'CAR-005', 'immatriculation' => 'NO-331-CC', 'marque' => 'Scania', 'modele' => 'Marcopolo Paradiso', 'capacite' => 50, 'climatisation' => true, 'statut' => 'en service', 'annee' => 2023],
                ['id' => 'CAR-006', 'immatriculation' => 'EN-882-MK', 'marque' => 'Toyota', 'modele' => 'HiAce Prestige', 'capacite' => 18, 'climatisation' => true, 'statut' => 'disponible', 'annee' => 2025],
                ['id' => 'CAR-007', 'immatriculation' => 'CE-664-TT', 'marque' => 'Yutong', 'modele' => 'ZK6129H Premium', 'capacite' => 52, 'climatisation' => false, 'statut' => 'en maintenance', 'annee' => 2022],
                ['id' => 'CAR-008', 'immatriculation' => 'LT-909-ZZ', 'marque' => 'Mercedes-Benz', 'modele' => 'Sprinter VIP', 'capacite' => 22, 'climatisation' => true, 'statut' => 'en maintenance', 'annee' => 2021]
            ],
            'chauffeurs' => [
                ['id' => 'CHF-001', 'matricule' => 'CH-2026-01', 'nom' => 'Tchounkeu', 'prenom' => 'Alain', 'telephone' => '+237 677 12 34 56', 'permis' => 'PC-YAO-9942', 'ville_rattachement' => 'Ngaoundéré', 'username' => 'atchounkeu', 'password_hash' => password_hash('chauf123', PASSWORD_BCRYPT), 'statut' => 'actif'],
                ['id' => 'CHF-002', 'matricule' => 'CH-2026-02', 'nom' => 'Mballa', 'prenom' => 'Dieudonné', 'telephone' => '+237 699 87 65 43', 'permis' => 'PC-DLA-8721', 'ville_rattachement' => 'Yaoundé', 'username' => 'dmballa', 'password_hash' => password_hash('chauf123', PASSWORD_BCRYPT), 'statut' => 'actif'],
                ['id' => 'CHF-003', 'matricule' => 'CH-2026-03', 'nom' => 'Oumarou', 'prenom' => 'Aboubakar', 'telephone' => '+237 675 33 44 55', 'permis' => 'PC-GAR-5412', 'ville_rattachement' => 'Garoua', 'username' => 'aoumarou', 'password_hash' => password_hash('chauf123', PASSWORD_BCRYPT), 'statut' => 'actif'],
                ['id' => 'CHF-004', 'matricule' => 'CH-2026-04', 'nom' => 'Fotso', 'prenom' => 'Jean-Pierre', 'telephone' => '+237 694 22 11 00', 'permis' => 'PC-BAF-3389', 'ville_rattachement' => 'Bafoussam', 'username' => 'jpfotso', 'password_hash' => password_hash('chauf123', PASSWORD_BCRYPT), 'statut' => 'actif'],
                ['id' => 'CHF-005', 'matricule' => 'CH-2026-05', 'nom' => 'Ebanda', 'prenom' => 'Samuel', 'telephone' => '+237 671 90 80 70', 'permis' => 'PC-DLA-4411', 'ville_rattachement' => 'Douala', 'username' => 'sebanda', 'password_hash' => password_hash('chauf123', PASSWORD_BCRYPT), 'statut' => 'inactif']
            ],
            'administrateurs' => [
                ['id' => 'ADM-001', 'nom' => 'Kamga', 'prenom' => 'Armel', 'username' => 'admin', 'password_hash' => password_hash('admin123', PASSWORD_BCRYPT), 'email' => 'armel.kamga@flottebus.cm', 'statut' => 'actif', 'role' => 'admin'],
                ['id' => 'ADM-002', 'nom' => 'Ngo Biboum', 'prenom' => 'Marthe', 'username' => 'marthe', 'password_hash' => password_hash('admin123', PASSWORD_BCRYPT), 'email' => 'marthe.ngo@flottebus.cm', 'statut' => 'actif', 'role' => 'admin']
            ],
            'trajets' => [
                ['id' => 'TRJ-001', 'ville_depart' => 'Ngaoundéré', 'destination' => 'Garoua', 'date_trajet' => '2026-11-16', 'heure_depart' => '07:30', 'heure_arrivee_estimee' => '11:30', 'car_id' => 'CAR-002', 'chauffeur_id' => 'CHF-001', 'prix' => 6500, 'statut' => 'programme', 'sieges_total' => 30, 'sieges_reserves' => 4, 'observations' => 'Départ gare principale de Ngaoundéré.'],
                ['id' => 'TRJ-002', 'ville_depart' => 'Garoua', 'destination' => 'Maroua', 'date_trajet' => '2026-11-17', 'heure_depart' => '09:00', 'heure_arrivee_estimee' => '12:00', 'car_id' => 'CAR-002', 'chauffeur_id' => 'CHF-001', 'prix' => 5000, 'statut' => 'programme', 'sieges_total' => 30, 'sieges_reserves' => 0, 'observations' => 'Grand Nord direct.'],
                ['id' => 'TRJ-003', 'ville_depart' => 'Yaoundé', 'destination' => 'Douala', 'date_trajet' => '2026-11-16', 'heure_depart' => '06:00', 'heure_arrivee_estimee' => '09:45', 'car_id' => 'CAR-003', 'chauffeur_id' => 'CHF-002', 'prix' => 7000, 'statut' => 'en service', 'sieges_total' => 54, 'sieges_reserves' => 48, 'observations' => 'Express VIP Yaoundé - Douala.']
            ],
            'reservations_par_depart' => [
                ['depart_id' => 'TRJ-001', 'siege' => 1, 'reservation_id' => '11111111-1111-4111-8111-000000000001', 'voyageur_id' => 'VOY-101', 'nom_voyageur' => 'Abena Paul', 'statut' => 'confirmee'],
                ['depart_id' => 'TRJ-001', 'siege' => 2, 'reservation_id' => '11111111-1111-4111-8111-000000000002', 'voyageur_id' => 'VOY-102', 'nom_voyageur' => 'Bello Moussa', 'statut' => 'confirmee']
            ]
        ];
        $this->saveStorage();
    }
}
