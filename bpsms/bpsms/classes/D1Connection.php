<?php
/**
 * Cloudflare D1 REST API client with a mysqli-compatible interface for PHP 8+.
 */

if (!defined('MYSQLI_ASSOC')) {
    define('MYSQLI_ASSOC', 1);
}
if (!defined('MYSQLI_NUM')) {
    define('MYSQLI_NUM', 2);
}
if (!defined('MYSQLI_BOTH')) {
    define('MYSQLI_BOTH', 3);
}

class D1Result {
    /** @var array<int, array<string, mixed>> */
    private $rows;
    /** @var int */
    private $cursor = 0;
    /** @var int */
    public $num_rows = 0;

    /**
     * @param array<int, array<string, mixed>> $rows
     */
    public function __construct(array $rows = array()) {
        $this->rows = array_values($rows);
        $this->num_rows = count($this->rows);
    }

    public function fetch_assoc() {
        if ($this->cursor >= $this->num_rows) {
            return null;
        }
        return $this->rows[$this->cursor++];
    }

    public function fetch_array($mode = MYSQLI_BOTH) {
        $assoc = $this->fetch_assoc();
        if ($assoc === null) {
            return null;
        }
        if ($mode === MYSQLI_ASSOC) {
            return $assoc;
        }
        $num = array_values($assoc);
        if ($mode === MYSQLI_NUM) {
            return $num;
        }
        return $num + $assoc;
    }

    public function fetch_all($mode = MYSQLI_NUM) {
        if ($mode === MYSQLI_ASSOC) {
            return $this->rows;
        }
        $out = array();
        foreach ($this->rows as $row) {
            $num = array_values($row);
            $out[] = ($mode === MYSQLI_NUM) ? $num : ($num + $row);
        }
        return $out;
    }

    public function data_seek($offset = 0) {
        $offset = (int)$offset;
        if ($offset < 0 || $offset > $this->num_rows) {
            return false;
        }
        $this->cursor = $offset;
        return true;
    }

    public function free() {
        $this->rows = array();
        $this->num_rows = 0;
        $this->cursor = 0;
    }

    public function close() {
        $this->free();
    }
}

class D1Statement {
    /** @var D1Connection */
    private $conn;
    /** @var string */
    private $sql;
    /** @var array<int, mixed> */
    private $params = array();
    /** @var D1Result|false */
    private $result = false;
    /** @var string */
    public $error = '';

    public function __construct(D1Connection $conn, $sql) {
        $this->conn = $conn;
        $this->sql = $sql;
    }

    public function bind_param($types, &...$vars) {
        $this->params = array();
        foreach ($vars as $idx => $val) {
            $t = isset($types[$idx]) ? $types[$idx] : 's';
            if ($t === 'i') {
                $this->params[] = is_null($val) ? null : (int)$val;
            } elseif ($t === 'd') {
                $this->params[] = is_null($val) ? null : (float)$val;
            } else {
                $this->params[] = is_null($val) ? null : (string)$val;
            }
        }
        return true;
    }

    public function execute() {
        $res = $this->conn->executeQuery($this->sql, $this->params);
        if ($res === false) {
            $this->error = $this->conn->error;
            $this->result = false;
            return false;
        }
        $this->result = ($res instanceof D1Result) ? $res : new D1Result(array());
        return true;
    }

    public function get_result() {
        return $this->result;
    }

    public function close() {
        $this->params = array();
        $this->result = false;
        return true;
    }
}

class D1Connection {
    /** @var string */
    private $accountId;
    /** @var string */
    private $apiToken;
    /** @var string */
    private $databaseId;
    /** @var string */
    private $endpoint;

    /** @var string */
    public $error = '';
    /** @var int */
    public $errno = 0;
    /** @var int */
    public $insert_id = 0;
    /** @var int */
    public $affected_rows = 0;

    /** @var resource|\CurlHandle|null */
    private $curlHandle = null;

    public function __construct($accountId, $apiToken, $databaseId) {
        $this->accountId = trim((string)$accountId);
        $this->apiToken = trim((string)$apiToken);
        $this->databaseId = trim((string)$databaseId);
        $this->endpoint = "https://api.cloudflare.com/client/v4/accounts/{$this->accountId}/d1/database/{$this->databaseId}/query";
    }

    public function isConfigured() {
        return $this->accountId !== '' && $this->apiToken !== '' && $this->databaseId !== '';
    }

    public function real_escape_string($str) {
        // SQLite escapes single quotes by doubling them; strip NUL bytes.
        $str = str_replace("\0", '', (string)$str);
        return str_replace("'", "''", $str);
    }

    public function prepare($sql) {
        return new D1Statement($this, $sql);
    }

    public function query($sql) {
        return $this->executeQuery($sql, array());
    }

    /**
     * Execute a SQL query against Cloudflare D1 REST API.
     *
     * @param string $sql
     * @param array<int, mixed> $params
     * @return D1Result|bool
     */
    public function executeQuery($sql, array $params = array()) {
        $this->error = '';
        $this->errno = 0;

        if (!$this->isConfigured()) {
            $this->error = 'Cloudflare D1 credentials are not configured.';
            $this->errno = 1045;
            error_log('[D1Connection] ' . $this->error);
            return false;
        }

        $sql = $this->normalizeSql($sql);
        $payload = array('sql' => $sql);
        if (!empty($params)) {
            $payload['params'] = array_values($params);
        }

        $response = $this->postJson($payload);
        if (!$response['ok']) {
            $this->error = $response['error'];
            $this->errno = 2002;
            error_log('[D1Connection] HTTP error: ' . $this->error . ' | SQL: ' . $sql);
            return false;
        }

        $data = $response['data'];
        if (!is_array($data) || empty($data['success'])) {
            $errMsg = 'Cloudflare D1 query failed';
            $errCode = 1;
            if (!empty($data['errors'][0]['message'])) {
                $errMsg = $data['errors'][0]['message'];
            }
            if (!empty($data['errors'][0]['code'])) {
                $errCode = (int)$data['errors'][0]['code'];
            }
            $this->error = $errMsg;
            $this->errno = $errCode;
            error_log("[D1Connection] D1 Error ({$errCode}): {$errMsg} | SQL: {$sql}");
            return false;
        }

        $first = isset($data['result'][0]) ? $data['result'][0] : array();
        if (isset($first['success']) && !$first['success']) {
            $this->error = isset($first['error']) ? $first['error'] : 'D1 statement execution failed';
            $this->errno = 1;
            error_log('[D1Connection] Statement Error: ' . $this->error . ' | SQL: ' . $sql);
            return false;
        }

        $meta = isset($first['meta']) && is_array($first['meta']) ? $first['meta'] : array();
        if (isset($meta['last_row_id']) && $meta['last_row_id'] > 0) {
            $this->insert_id = (int)$meta['last_row_id'];
        }
        $this->affected_rows = isset($meta['changes']) ? (int)$meta['changes'] : 0;

        $trimmed = ltrim($sql);
        $isRead = (bool)preg_match('/^(SELECT|PRAGMA|WITH|EXPLAIN)\b/i', $trimmed);
        if ($isRead) {
            $rows = isset($first['results']) && is_array($first['results']) ? $first['results'] : array();
            return new D1Result($rows);
        }

        return true;
    }

    public function ping() {
        $res = $this->query('SELECT 1 AS ok');
        return $res instanceof D1Result;
    }

    public function close() {
        if ($this->curlHandle !== null && function_exists('curl_close')) {
            @curl_close($this->curlHandle);
            $this->curlHandle = null;
        }
        return true;
    }

    /**
     * Translate common MySQL-specific syntax fragments to SQLite safely.
     */
    public function normalizeSql($sql) {
        // Convert MySQL RAND() to SQLite RANDOM()
        $sql = preg_replace('/\bRAND\s*\(\s*\)/i', 'RANDOM()', $sql);

        // Convert unix_timestamp(CURRENT_TIMESTAMP) and unix_timestamp(col)
        $sql = preg_replace('/\bunix_timestamp\s*\(\s*CURRENT_TIMESTAMP\s*\)/i', "CAST(strftime('%s', 'now') AS INTEGER)", $sql);
        $sql = preg_replace('/\bunix_timestamp\s*\(\s*([^\)]+)\s*\)/i', "CAST(strftime('%s', $1) AS INTEGER)", $sql);

        // Convert MySQL CONCAT(a, b, ...) into SQLite (COALESCE(a,'') || COALESCE(b,'') || ...)
        $sql = $this->convertConcat($sql);

        // Convert MySQL "INSERT INTO table SET col1 = val1, ..." if any remain
        $sql = $this->convertInsertSet($sql);

        return $sql;
    }

    private function convertConcat($sql) {
        while (preg_match('/\bCONCAT\s*\(/i', $sql, $m, PREG_OFFSET_CAPTURE)) {
            $startPos = $m[0][1];
            $openParen = strpos($sql, '(', $startPos);
            if ($openParen === false) {
                break;
            }
            $args = array();
            $len = strlen($sql);
            $depth = 0;
            $inSingle = false;
            $inDouble = false;
            $argStart = $openParen + 1;
            $endParen = false;

            for ($i = $openParen; $i < $len; $i++) {
                $ch = $sql[$i];
                if ($ch === "'" && !$inDouble) {
                    if ($inSingle && $i + 1 < $len && $sql[$i + 1] === "'") {
                        $i++;
                        continue;
                    }
                    $inSingle = !$inSingle;
                } elseif ($ch === '"' && !$inSingle) {
                    $inDouble = !$inDouble;
                } elseif (!$inSingle && !$inDouble) {
                    if ($ch === '(') {
                        $depth++;
                    } elseif ($ch === ')') {
                        $depth--;
                        if ($depth === 0) {
                            $args[] = trim(substr($sql, $argStart, $i - $argStart));
                            $endParen = $i;
                            break;
                        }
                    } elseif ($ch === ',' && $depth === 1) {
                        $args[] = trim(substr($sql, $argStart, $i - $argStart));
                        $argStart = $i + 1;
                    }
                }
            }

            if ($endParen === false) {
                break;
            }

            $parts = array();
            foreach ($args as $arg) {
                if ($arg !== '') {
                    $parts[] = "COALESCE({$arg}, '')";
                }
            }
            $replacement = '(' . implode(' || ', $parts) . ')';
            $sql = substr($sql, 0, $startPos) . $replacement . substr($sql, $endParen + 1);
        }
        return $sql;
    }

    private function convertInsertSet($sql) {
        if (!preg_match('/^\s*INSERT\s+(?:IGNORE\s+)?INTO\s+(`?[a-zA-Z0-9_]+`?)\s+SET\s+(.+?)\s*;?\s*$/is', $sql, $m)) {
            return $sql;
        }
        $table = $m[1];
        $assignStr = $m[2];
        $isIgnore = (stripos($sql, 'INSERT IGNORE') !== false);

        // Split assignments by top-level commas outside quotes
        $pairs = array();
        $len = strlen($assignStr);
        $inSingle = false;
        $inDouble = false;
        $start = 0;
        for ($i = 0; $i < $len; $i++) {
            $ch = $assignStr[$i];
            if ($ch === "'" && !$inDouble) {
                if ($inSingle && $i + 1 < $len && $assignStr[$i + 1] === "'") {
                    $i++;
                    continue;
                }
                if ($i > 0 && $assignStr[$i - 1] === '\\') {
                    continue;
                }
                $inSingle = !$inSingle;
            } elseif ($ch === '"' && !$inSingle) {
                if ($i > 0 && $assignStr[$i - 1] === '\\') {
                    continue;
                }
                $inDouble = !$inDouble;
            } elseif ($ch === ',' && !$inSingle && !$inDouble) {
                $pairs[] = trim(substr($assignStr, $start, $i - $start));
                $start = $i + 1;
            }
        }
        $tail = trim(substr($assignStr, $start));
        if ($tail !== '') {
            $pairs[] = $tail;
        }

        $cols = array();
        $vals = array();
        foreach ($pairs as $pair) {
            $eq = strpos($pair, '=');
            if ($eq === false) {
                return $sql;
            }
            $cols[] = trim(substr($pair, 0, $eq));
            $vals[] = trim(substr($pair, $eq + 1));
        }

        $prefix = $isIgnore ? 'INSERT OR IGNORE INTO' : 'INSERT INTO';
        return "{$prefix} {$table} (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ")";
    }

    private function postJson(array $payload) {
        $json = json_encode($payload);
        if ($json === false) {
            return array('ok' => false, 'error' => 'Failed to encode D1 JSON payload');
        }

        if (function_exists('curl_init')) {
            if ($this->curlHandle === null) {
                $this->curlHandle = curl_init($this->endpoint);
            }
            curl_setopt_array($this->curlHandle, array(
                CURLOPT_URL            => $this->endpoint,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $json,
                CURLOPT_HTTPHEADER     => array(
                    'Authorization: Bearer ' . $this->apiToken,
                    'Content-Type: application/json',
                ),
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT        => 30,
            ));
            $body = curl_exec($this->curlHandle);
            if ($body === false) {
                return array('ok' => false, 'error' => curl_error($this->curlHandle) ?: 'cURL error');
            }
            $data = json_decode($body, true);
            if (!is_array($data)) {
                return array('ok' => false, 'error' => 'Invalid JSON response from Cloudflare D1');
            }
            return array('ok' => true, 'data' => $data);
        }

        $ctx = stream_context_create(array(
            'http' => array(
                'method'        => 'POST',
                'header'        => "Authorization: Bearer {$this->apiToken}\r\nContent-Type: application/json\r\n",
                'content'       => $json,
                'timeout'       => 30,
                'ignore_errors' => true,
            ),
        ));
        $body = @file_get_contents($this->endpoint, false, $ctx);
        if ($body === false) {
            $err = error_get_last();
            return array('ok' => false, 'error' => $err ? $err['message'] : 'HTTP stream request failed');
        }
        $data = json_decode($body, true);
        if (!is_array($data)) {
            return array('ok' => false, 'error' => 'Invalid JSON response from Cloudflare D1');
        }
        return array('ok' => true, 'data' => $data);
    }
}
