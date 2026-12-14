<?php
/**
 * Cloudflare D1 Result wrapper implementing mysqli_result-compatible methods.
 */
class D1Result {
    private $rows = array();
    private $cursor = 0;
    public $num_rows = 0;

    public function __construct(array $rows = array()) {
        $this->rows = array_values($rows);
        $this->num_rows = count($this->rows);
        $this->cursor = 0;
    }

    public function fetch_assoc() {
        if ($this->cursor >= $this->num_rows) {
            return null;
        }
        return $this->rows[$this->cursor++];
    }

    public function fetch_array($mode = MYSQLI_BOTH) {
        $row = $this->fetch_assoc();
        if ($row === null) {
            return null;
        }
        if ($mode === MYSQLI_ASSOC) {
            return $row;
        }
        $num = array_values($row);
        if ($mode === MYSQLI_NUM) {
            return $num;
        }
        return array_merge($num, $row);
    }

    public function fetch_all($mode = MYSQLI_NUM) {
        if ($mode === MYSQLI_ASSOC) {
            return $this->rows;
        }
        $out = array();
        foreach ($this->rows as $row) {
            $num = array_values($row);
            $out[] = ($mode === MYSQLI_NUM) ? $num : array_merge($num, $row);
        }
        return $out;
    }

    public function data_seek($offset = 0) {
        $offset = (int) $offset;
        if ($offset >= 0 && $offset <= $this->num_rows) {
            $this->cursor = $offset;
            return true;
        }
        return false;
    }
}

/**
 * Cloudflare D1 Connection wrapper implementing mysqli-compatible methods over REST API.
 */
class D1Connection {
    private $accountId;
    private $databaseId;
    private $apiToken;

    public $connect_errno = 0;
    public $connect_error = '';
    public $error = '';
    public $errno = 0;
    public $insert_id = 0;
    public $affected_rows = 0;
    public $server_info = 'Cloudflare D1 (SQLite)';

    public function __construct(string $accountId, string $databaseId, string $apiToken) {
        $this->accountId = trim($accountId);
        $this->databaseId = trim($databaseId);
        $this->apiToken = trim($apiToken);

        if ($this->accountId === '' || $this->databaseId === '' || $this->apiToken === '') {
            $this->connect_errno = 1;
            $this->connect_error = 'Missing Cloudflare D1 credentials (CF_ACCOUNT_ID, CF_D1_DATABASE_ID, CF_API_TOKEN).';
        }
    }

    public function set_charset($charset) {
        return true;
    }

    public function real_escape_string($string) {
        // SQLite escapes single quotes by doubling them, never with backslashes
        return str_replace(array("\0", "'"), array('', "''"), (string) $string);
    }

    public function close() {
        return true;
    }

    public function executeRaw(string $sql, array $params = array()): array {
        $url = "https://api.cloudflare.com/client/v4/accounts/{$this->accountId}/d1/database/{$this->databaseId}/query";
        $body = array('sql' => $sql);
        if (!empty($params)) {
            $body['params'] = array_values($params);
        }
        $payload = json_encode($body);

        $responseText = '';
        $httpCode = 0;
        $transportErr = '';

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, array(
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_HTTPHEADER => array(
                    "Authorization: Bearer {$this->apiToken}",
                    "Content-Type: application/json",
                ),
                CURLOPT_POSTFIELDS => $payload,
                CURLOPT_TIMEOUT => 20,
                CURLOPT_CONNECTTIMEOUT => 10,
            ));
            $res = curl_exec($ch);
            $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            if ($res === false) {
                $transportErr = curl_error($ch) ?: 'cURL request failed';
            } else {
                $responseText = $res;
            }
            curl_close($ch);
        } else {
            $ctx = stream_context_create(array(
                'http' => array(
                    'method' => 'POST',
                    'header' => "Authorization: Bearer {$this->apiToken}\r\nContent-Type: application/json\r\n",
                    'content' => $payload,
                    'timeout' => 20,
                    'ignore_errors' => true,
                ),
            ));
            $res = @file_get_contents($url, false, $ctx);
            if (isset($http_response_header) && is_array($http_response_header)) {
                foreach ($http_response_header as $hdr) {
                    if (preg_match('/^HTTP\/\S+\s+(\d+)/', $hdr, $m)) {
                        $httpCode = (int) $m[1];
                    }
                }
            }
            if ($res === false) {
                $lastErr = error_get_last();
                $transportErr = $lastErr['message'] ?? 'HTTP stream request failed';
            } else {
                $responseText = $res;
            }
        }

        if ($transportErr !== '') {
            return array('ok' => false, 'error' => $transportErr, 'results' => array(), 'meta' => array());
        }

        $decoded = json_decode($responseText, true);
        if (!is_array($decoded)) {
            return array('ok' => false, 'error' => "Invalid JSON from Cloudflare D1 (HTTP {$httpCode})", 'results' => array(), 'meta' => array());
        }

        if (empty($decoded['success'])) {
            $msgs = array();
            if (!empty($decoded['errors']) && is_array($decoded['errors'])) {
                foreach ($decoded['errors'] as $e) {
                    $msgs[] = $e['message'] ?? json_encode($e);
                }
            }
            return array(
                'ok' => false,
                'error' => !empty($msgs) ? implode('; ', $msgs) : "Cloudflare D1 error (HTTP {$httpCode})",
                'results' => array(),
                'meta' => array(),
            );
        }

        $first = $decoded['result'][0] ?? array();
        if (empty($first['success'])) {
            return array(
                'ok' => false,
                'error' => $first['error'] ?? 'D1 statement execution failed.',
                'results' => array(),
                'meta' => array(),
            );
        }

        return array(
            'ok' => true,
            'error' => '',
            'results' => $first['results'] ?? array(),
            'meta' => $first['meta'] ?? array(),
        );
    }

    public function query($sql) {
        if ($this->connect_errno !== 0) {
            $this->error = $this->connect_error;
            return false;
        }

        $this->error = '';
        $this->errno = 0;
        $translated = $this->translateSql((string) $sql);

        $res = $this->executeRaw($translated);
        if (!$res['ok']) {
            $this->error = $res['error'];
            $this->errno = 1;
            return false;
        }

        $meta = $res['meta'];
        if (isset($meta['last_row_id']) && (int) $meta['last_row_id'] > 0) {
            $this->insert_id = (int) $meta['last_row_id'];
        }
        $this->affected_rows = isset($meta['changes']) ? (int) $meta['changes'] : 0;

        $trimmed = ltrim($translated);
        if (preg_match('/^(SELECT|PRAGMA|WITH|EXPLAIN)\b/i', $trimmed) || stripos($trimmed, 'RETURNING') !== false) {
            return new D1Result($res['results']);
        }
        return true;
    }

    /**
     * Translate remaining MySQL-specific syntax into SQLite/D1-compatible SQL.
     */
    private function translateSql(string $sql): string {
        $trimmed = trim($sql);

        if (preg_match('/^SHOW\s+TABLES$/i', $trimmed)) {
            return "SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' AND name NOT LIKE '_cf_%' ORDER BY name";
        }

        // Translate UNIX_TIMESTAMP(CURRENT_TIMESTAMP) or UNIX_TIMESTAMP(col)
        $sql = preg_replace('/\bUNIX_TIMESTAMP\s*\(\s*CURRENT_TIMESTAMP\s*\)/i', "CAST(strftime('%s', 'now') AS INTEGER)", $sql);
        $sql = preg_replace('/\bUNIX_TIMESTAMP\s*\(\s*([^)]+)\s*\)/i', "CAST(strftime('%s', $1) AS INTEGER)", $sql);

        // Translate CONCAT(a, b, ...) -> (a || b || ...)
        $sql = $this->translateConcat($sql);

        // Translate MySQL INSERT INTO tbl SET col=val,... -> INSERT INTO tbl (col,...) VALUES (val,...)
        if (preg_match('/^INSERT\s+INTO\s+(`?[a-zA-Z0-9_]+`?)\s+SET\s+(.+)$/is', $trimmed, $m)) {
            $table = $m[1];
            $assigns = $this->splitTopLevelCommas($m[2]);
            $cols = array();
            $vals = array();
            foreach ($assigns as $pair) {
                $eqPos = strpos($pair, '=');
                if ($eqPos !== false) {
                    $cols[] = trim(substr($pair, 0, $eqPos));
                    $vals[] = trim(substr($pair, $eqPos + 1));
                }
            }
            if (!empty($cols)) {
                return "INSERT INTO {$table} (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ")";
            }
        }

        return $sql;
    }

    private function translateConcat(string $sql): string {
        while (preg_match('/\bCONCAT\s*\(/i', $sql, $m, PREG_OFFSET_CAPTURE)) {
            $start = $m[0][1];
            $openParen = $start + strlen($m[0][0]) - 1;
            $len = strlen($sql);
            $depth = 0;
            $inSingle = false;
            $inDouble = false;
            $closeParen = -1;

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
                            $closeParen = $i;
                            break;
                        }
                    }
                }
            }

            if ($closeParen === -1) {
                break;
            }

            $inner = substr($sql, $openParen + 1, $closeParen - $openParen - 1);
            $args = $this->splitTopLevelCommas($inner);
            $coerced = array();
            foreach ($args as $arg) {
                $coerced[] = "COALESCE(" . trim($arg) . ", '')";
            }
            $replacement = '(' . implode(' || ', $coerced) . ')';
            $sql = substr($sql, 0, $start) . $replacement . substr($sql, $closeParen + 1);
        }
        return $sql;
    }

    private function splitTopLevelCommas(string $expr): array {
        $parts = array();
        $cur = '';
        $depth = 0;
        $inSingle = false;
        $inDouble = false;
        $len = strlen($expr);

        for ($i = 0; $i < $len; $i++) {
            $ch = $expr[$i];
            if ($ch === "'" && !$inDouble) {
                if ($inSingle && $i + 1 < $len && $expr[$i + 1] === "'") {
                    $cur .= "''";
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
                } elseif ($ch === ',' && $depth === 0) {
                    $parts[] = $cur;
                    $cur = '';
                    continue;
                }
            }
            $cur .= $ch;
        }
        if (trim($cur) !== '') {
            $parts[] = $cur;
        }
        return $parts;
    }
}
?>
