<?php
// Optional .env loader for local development (never overrides existing environment variables)
if (!function_exists('msms_load_dotenv')) {
    function msms_load_dotenv(string $path): void {
        if (!is_file($path)) {
            return;
        }
        $lines = @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($lines)) {
            return;
        }
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || strpos($trimmed, '#') === 0 || strpos($trimmed, '=') === false) {
                continue;
            }
            list($k, $v) = explode('=', $trimmed, 2);
            $k = trim($k);
            $v = trim($v);
            if (strlen($v) >= 2 && (($v[0] === '"' && substr($v, -1) === '"') || ($v[0] === "'" && substr($v, -1) === "'"))) {
                $v = substr($v, 1, -1);
            }
            if ($k !== '' && getenv($k) === false && !isset($_ENV[$k])) {
                @putenv("{$k}={$v}");
                $_ENV[$k] = $v;
                $_SERVER[$k] = $v;
            }
        }
    }
}
msms_load_dotenv(__DIR__ . '/.env');
msms_load_dotenv(dirname(__DIR__, 2) . '/.env');

if (!function_exists('msms_env')) {
    function msms_env(string $key, $default = '') {
        $val = getenv($key);
        if ($val !== false && $val !== '') {
            return $val;
        }
        if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
            return $_ENV[$key];
        }
        if (isset($_SERVER[$key]) && $_SERVER[$key] !== '') {
            return $_SERVER[$key];
        }
        return $default;
    }
}

if (!function_exists('msms_db_ready')) {
    function msms_db_ready($conn): bool {
        if (class_exists('D1Connection') && $conn instanceof D1Connection) {
            return (int) $conn->connect_errno === 0;
        }
        if ($conn instanceof mysqli) {
            return @$conn->connect_errno === 0;
        }
        return false;
    }
}

if (!function_exists('msms_has_result')) {
    function msms_has_result($qry): bool {
        if (class_exists('D1Result') && $qry instanceof D1Result) {
            return true;
        }
        return ($qry instanceof mysqli_result);
    }
}

$dev_data = array(
    'id' => '-1',
    'firstname' => 'Developer',
    'lastname' => '',
    'username' => 'dev_oretnom',
    'password' => '5da283a2d990e8d8512cf967df5bc0d0',
    'last_login' => '',
    'date_updated' => '',
    'date_added' => ''
);

$envBaseUrl = msms_env('BASE_URL', '');
if ($envBaseUrl !== '') {
    $detectedBaseUrl = rtrim($envBaseUrl, '/') . '/';
} elseif (!empty($_SERVER['HTTP_HOST'])) {
    $proto = 'http';
    if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO'])) {
        $proto = strtolower(trim(explode(',', $_SERVER['HTTP_X_FORWARDED_PROTO'])[0]));
    } elseif ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)) {
        $proto = 'https';
    }
    $host = !empty($_SERVER['HTTP_X_FORWARDED_HOST']) ? $_SERVER['HTTP_X_FORWARDED_HOST'] : $_SERVER['HTTP_HOST'];
    $host = trim(explode(',', $host)[0]);
    $host = preg_replace('/:(10000)$/', '', $host);
    if ($proto === 'https') {
        $host = preg_replace('/:443$/', '', $host);
    } elseif ($proto === 'http') {
        $host = preg_replace('/:80$/', '', $host);
    }

    $docRoot = isset($_SERVER['DOCUMENT_ROOT'])
        ? rtrim(str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT']) ?: $_SERVER['DOCUMENT_ROOT']), '/')
        : '';
    $appDir = rtrim(str_replace('\\', '/', __DIR__), '/');
    $subPath = '';
    if ($docRoot !== '' && strpos($appDir, $docRoot) === 0) {
        $subPath = trim(substr($appDir, strlen($docRoot)), '/');
    }
    $detectedBaseUrl = $proto . '://' . $host . ($subPath !== '' ? '/' . $subPath : '') . '/';
} else {
    $detectedBaseUrl = 'http://localhost/';
}

// Cloudflare D1 configuration
$cfApiToken = msms_env('CF_API_TOKEN', '');
$cfAccountId = msms_env('CF_ACCOUNT_ID', '');
$cfD1DatabaseId = msms_env('CF_D1_DATABASE_ID', '');

// MySQL configuration (legacy fallback)
$dbServer = msms_env('DB_SERVER', msms_env('DB_HOST', 'localhost'));
$dbPort = (int) msms_env('DB_PORT', 3306);
$dbUser = msms_env('DB_USERNAME', msms_env('DB_USER', 'root'));
$dbPass = msms_env('DB_PASSWORD', msms_env('DB_PASS', ''));
$dbName = msms_env('DB_NAME', 'msms_db');
$dbSslRaw = strtolower((string) msms_env('DB_SSL', ''));
if ($dbSslRaw === '') {
    $isLocalHost = in_array(strtolower($dbServer), array('localhost', '127.0.0.1', '::1'), true);
    $dbSsl = !$isLocalHost || $dbPort !== 3306;
} else {
    $dbSsl = in_array($dbSslRaw, array('1', 'true', 'yes', 'on', 'required'), true);
}
$dbSslCa = msms_env('DB_SSL_CA', '');

$dbDriver = strtolower((string) msms_env('DB_DRIVER', ''));
if ($dbDriver === '') {
    $dbDriver = ($cfApiToken !== '' && $cfAccountId !== '' && $cfD1DatabaseId !== '') ? 'd1' : 'mysql';
}

if (!defined('base_url')) define('base_url', $detectedBaseUrl);
if (!defined('base_app')) define('base_app', str_replace('\\', '/', __DIR__) . '/');
if (!defined('dev_data')) define('dev_data', $dev_data);
if (!defined('DB_DRIVER')) define('DB_DRIVER', $dbDriver);
if (!defined('CF_API_TOKEN')) define('CF_API_TOKEN', $cfApiToken);
if (!defined('CF_ACCOUNT_ID')) define('CF_ACCOUNT_ID', $cfAccountId);
if (!defined('CF_D1_DATABASE_ID')) define('CF_D1_DATABASE_ID', $cfD1DatabaseId);
if (!defined('DB_SERVER')) define('DB_SERVER', $dbServer);
if (!defined('DB_PORT')) define('DB_PORT', $dbPort);
if (!defined('DB_USERNAME')) define('DB_USERNAME', $dbUser);
if (!defined('DB_PASSWORD')) define('DB_PASSWORD', $dbPass);
if (!defined('DB_NAME')) define('DB_NAME', $dbName);
if (!defined('DB_SSL')) define('DB_SSL', $dbSsl);
if (!defined('DB_SSL_CA')) define('DB_SSL_CA', $dbSslCa);
?>
