<?php
if (!defined('DB_SERVER')) {
    require_once(__DIR__ . "/../initialize.php");
}
require_once(__DIR__ . "/D1Client.php");

class DBConnection {
    private $driver;
    private $host;
    private $port;
    private $username;
    private $password;
    private $database;
    private $use_ssl;
    private $ssl_ca;

    public $conn;
    public $conn_error = '';

    public function __construct() {
        $this->driver   = defined('DB_DRIVER') ? DB_DRIVER : 'mysql';
        $this->host     = defined('DB_SERVER') ? DB_SERVER : 'localhost';
        $this->port     = defined('DB_PORT') ? (int) DB_PORT : 3306;
        $this->username = defined('DB_USERNAME') ? DB_USERNAME : 'root';
        $this->password = defined('DB_PASSWORD') ? DB_PASSWORD : '';
        $this->database = defined('DB_NAME') ? DB_NAME : 'msms_db';
        $this->use_ssl  = defined('DB_SSL') ? (bool) DB_SSL : false;
        $this->ssl_ca   = defined('DB_SSL_CA') ? DB_SSL_CA : '';

        if (isset($this->conn)) {
            return;
        }

        if ($this->driver === 'd1') {
            $d1 = new D1Connection(
                defined('CF_ACCOUNT_ID') ? CF_ACCOUNT_ID : '',
                defined('CF_D1_DATABASE_ID') ? CF_D1_DATABASE_ID : '',
                defined('CF_API_TOKEN') ? CF_API_TOKEN : ''
            );
            if ($d1->connect_errno !== 0) {
                $this->conn_error = $d1->connect_error;
                $this->conn = null;
                return;
            }
            $this->conn = $d1;
            return;
        }

        mysqli_report(MYSQLI_REPORT_OFF);

        $mysqli = mysqli_init();
        if (!$mysqli) {
            $this->conn_error = 'Failed to initialize mysqli.';
            $this->conn = null;
            return;
        }

        @$mysqli->options(MYSQLI_OPT_CONNECT_TIMEOUT, 10);

        $flags = 0;
        if ($this->use_ssl) {
            $caFile = ($this->ssl_ca !== '' && is_file($this->ssl_ca)) ? $this->ssl_ca : null;
            @$mysqli->ssl_set(null, null, $caFile, null, null);
            if ($caFile === null) {
                if (defined('MYSQLI_OPT_SSL_VERIFY_SERVER_CERT')) {
                    @$mysqli->options(MYSQLI_OPT_SSL_VERIFY_SERVER_CERT, false);
                }
                $flags = MYSQLI_CLIENT_SSL;
                if (defined('MYSQLI_CLIENT_SSL_DONT_VERIFY_SERVER_CERT')) {
                    $flags |= MYSQLI_CLIENT_SSL_DONT_VERIFY_SERVER_CERT;
                }
            } else {
                $flags = MYSQLI_CLIENT_SSL;
            }
        }

        try {
            $connected = @$mysqli->real_connect(
                $this->host,
                $this->username,
                $this->password,
                $this->database,
                $this->port,
                null,
                $flags
            );
            if ($connected && !$mysqli->connect_errno) {
                @$mysqli->set_charset('utf8mb4');
                $this->conn = $mysqli;
            } else {
                $this->conn_error = $mysqli->connect_error ?: 'Database connection failed';
                $this->conn = null;
            }
        } catch (Throwable $e) {
            $this->conn_error = $e->getMessage();
            $this->conn = null;
        }
    }

    public function __destruct() {
        if ($this->conn instanceof mysqli && !$this->conn->connect_errno) {
            @$this->conn->close();
        }
    }
}
?>
