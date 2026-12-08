<?php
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
    // Strip internal reverse-proxy port (:10000) or default scheme ports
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

if (!defined('base_url')) define('base_url', $detectedBaseUrl);
if (!defined('base_app')) define('base_app', str_replace('\\', '/', __DIR__) . '/');
if (!defined('dev_data')) define('dev_data', $dev_data);
if (!defined('DB_SERVER')) define('DB_SERVER', $dbServer);
if (!defined('DB_PORT')) define('DB_PORT', $dbPort);
if (!defined('DB_USERNAME')) define('DB_USERNAME', $dbUser);
if (!defined('DB_PASSWORD')) define('DB_PASSWORD', $dbPass);
if (!defined('DB_NAME')) define('DB_NAME', $dbName);
if (!defined('DB_SSL')) define('DB_SSL', $dbSsl);
if (!defined('DB_SSL_CA')) define('DB_SSL_CA', $dbSslCa);
?>
