<?php
require_once(__DIR__ . '/initialize.php');
require_once(__DIR__ . '/classes/DBConnection.php');

function msms_connect_db(string $host, int $port, string $user, string $pass, string $db, bool $useSsl, string $caPath = ''): array {
    mysqli_report(MYSQLI_REPORT_OFF);
    $mysqli = mysqli_init();
    if (!$mysqli) {
        return array('conn' => null, 'error' => 'Failed to initialize mysqli.');
    }
    @$mysqli->options(MYSQLI_OPT_CONNECT_TIMEOUT, 10);

    $flags = 0;
    if ($useSsl) {
        $caFile = ($caPath !== '' && is_file($caPath)) ? $caPath : null;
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
        $ok = @$mysqli->real_connect($host, $user, $pass, $db, $port, null, $flags);
        if ($ok && !$mysqli->connect_errno) {
            @$mysqli->set_charset('utf8mb4');
            return array('conn' => $mysqli, 'error' => '');
        }
        return array('conn' => null, 'error' => $mysqli->connect_error ?: 'Unable to connect to MySQL server.');
    } catch (Throwable $e) {
        return array('conn' => null, 'error' => $e->getMessage());
    }
}

function msms_get_health(?mysqli $conn): array {
    $expectedTables = array('appointment_list', 'appointment_service', 'service_list', 'system_info', 'users');
    $health = array(
        'status' => 'ok',
        'app' => 'Men Salon Management System',
        'php_version' => PHP_VERSION,
        'db_connected' => false,
        'ssl_active' => false,
        'ssl_cipher' => null,
        'server_info' => null,
        'database' => DB_NAME,
        'tables_found' => array(),
        'tables_missing' => $expectedTables,
        'tables_ready' => false,
        'admin_exists' => false,
        'service_count' => 0,
        'error' => null,
    );

    if (!($conn instanceof mysqli) || $conn->connect_errno) {
        $health['error'] = 'Database connection unavailable';
        return $health;
    }

    $health['db_connected'] = true;
    $health['server_info'] = $conn->server_info;

    $sslQry = @$conn->query("SHOW STATUS LIKE 'Ssl_cipher'");
    if ($sslQry && $sslQry instanceof mysqli_result) {
        $row = $sslQry->fetch_assoc();
        if (!empty($row['Value'])) {
            $health['ssl_active'] = true;
            $health['ssl_cipher'] = $row['Value'];
        }
    }

    $found = array();
    $tblQry = @$conn->query("SHOW TABLES");
    if ($tblQry && $tblQry instanceof mysqli_result) {
        while ($row = $tblQry->fetch_array()) {
            $found[] = $row[0];
        }
    }
    $health['tables_found'] = $found;
    $missing = array_values(array_diff($expectedTables, $found));
    $health['tables_missing'] = $missing;
    $health['tables_ready'] = empty($missing);

    if (in_array('users', $found, true)) {
        $admQry = @$conn->query("SELECT id, username, status, type FROM `users` WHERE username = 'admin' LIMIT 1");
        if ($admQry && $admQry instanceof mysqli_result && $admQry->num_rows > 0) {
            $health['admin_exists'] = true;
        }
    }
    if (in_array('service_list', $found, true)) {
        $srvQry = @$conn->query("SELECT COUNT(*) AS cnt FROM `service_list`");
        if ($srvQry && $srvQry instanceof mysqli_result) {
            $srvRow = $srvQry->fetch_assoc();
            $health['service_count'] = (int)($srvRow['cnt'] ?? 0);
        }
    }

    return $health;
}

function msms_split_sql_statements(string $sql): array {
    $lines = preg_split("/\r\n|\n|\r/", $sql);
    $cleanLines = array();
    foreach ($lines as $line) {
        $trimmed = ltrim($line);
        if ($trimmed === '' || strpos($trimmed, '--') === 0 || strpos($trimmed, '#') === 0) {
            continue;
        }
        $cleanLines[] = $line;
    }
    $cleanSql = implode("\n", $cleanLines);
    // Strip standard /* ... */ comments while keeping MySQL /*! ... */ conditional directives or stripping them safely
    $cleanSql = preg_replace('/\/\*![0-9]{5}.*?\*\//s', '', $cleanSql);
    $cleanSql = preg_replace('/\/\*.*?\*\//s', '', $cleanSql);

    $statements = array();
    $current = '';
    $inSingle = false;
    $inDouble = false;
    $len = strlen($cleanSql);

    for ($i = 0; $i < $len; $i++) {
        $ch = $cleanSql[$i];
        $prev = $i > 0 ? $cleanSql[$i - 1] : '';

        if ($ch === "'" && !$inDouble && $prev !== '\\') {
            $inSingle = !$inSingle;
        } elseif ($ch === '"' && !$inSingle && $prev !== '\\') {
            $inDouble = !$inDouble;
        }

        if ($ch === ';' && !$inSingle && !$inDouble) {
            $stmt = trim($current);
            if ($stmt !== '') {
                $statements[] = $stmt;
            }
            $current = '';
        } else {
            $current .= $ch;
        }
    }
    $last = trim($current);
    if ($last !== '') {
        $statements[] = $last;
    }
    return $statements;
}

function msms_prepare_aiven_statement(string $stmt): string {
    $upper = strtoupper(ltrim($stmt));
    // Skip transaction wrappers from phpMyAdmin dump
    if (preg_match('/^(START TRANSACTION|COMMIT|SET SQL_MODE|SET time_zone)/i', $upper)) {
        return '';
    }
    // Ensure CREATE TABLE has inline PRIMARY KEY so Aiven sql_require_primary_key=ON succeeds
    if (preg_match('/^CREATE\s+TABLE\s+`?([a-zA-Z0-9_]+)`?/i', $stmt, $m)) {
        $table = $m[1];
        if (stripos($stmt, 'PRIMARY KEY') === false) {
            if ($table === 'appointment_service') {
                $stmt = preg_replace('/\)\s*ENGINE=/i', ",\n  PRIMARY KEY (`appointment_id`, `service_id`)\n) ENGINE=", $stmt, 1);
            } elseif (preg_match('/`id`\s+int/i', $stmt)) {
                $stmt = preg_replace('/\)\s*ENGINE=/i', ",\n  PRIMARY KEY (`id`)\n) ENGINE=", $stmt, 1);
            }
        }
    }
    return $stmt;
}

// Health check JSON endpoint (used by Render healthCheckPath and live verification)
if (isset($_GET['health'])) {
    header('Content-Type: application/json; charset=utf-8');
    $dbObj = new DBConnection();
    $health = msms_get_health($dbObj->conn);
    if ($dbObj->conn_error !== '') {
        $health['error'] = $dbObj->conn_error;
    }
    if (isset($_GET['strict']) && !$health['db_connected']) {
        http_response_code(503);
    } else {
        http_response_code(200);
    }
    echo json_encode($health, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

$sqlFile = __DIR__ . '/database/msms_db.sql';
$importResult = null;

$formHost = $_POST['db_server'] ?? DB_SERVER;
$formPort = isset($_POST['db_port']) ? (int)$_POST['db_port'] : (int)DB_PORT;
$formUser = $_POST['db_username'] ?? DB_USERNAME;
$formPass = isset($_POST['db_password']) && $_POST['db_password'] !== '' ? $_POST['db_password'] : DB_PASSWORD;
$formName = $_POST['db_name'] ?? DB_NAME;
$formSsl  = isset($_POST['db_ssl']) ? ($_POST['db_ssl'] === '1') : (bool)DB_SSL;

$connInfo = msms_connect_db($formHost, $formPort, $formUser, $formPass, $formName, $formSsl, DB_SSL_CA);
$activeConn = $connInfo['conn'];
$activeError = $connInfo['error'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'import') {
    if (!($activeConn instanceof mysqli)) {
        $importResult = array('ok' => false, 'message' => 'Connection failed: ' . $activeError, 'executed' => 0, 'errors' => array($activeError));
    } elseif (!is_file($sqlFile)) {
        $importResult = array('ok' => false, 'message' => 'SQL dump file not found at database/msms_db.sql', 'executed' => 0, 'errors' => array('Missing SQL file'));
    } else {
        $rawSql = file_get_contents($sqlFile);
        $statements = msms_split_sql_statements($rawSql);
        $executed = 0;
        $errors = array();
        $resetTables = isset($_POST['reset_tables']) && $_POST['reset_tables'] === '1';

        @$activeConn->query("SET FOREIGN_KEY_CHECKS = 0");
        @$activeConn->query("SET SESSION sql_require_primary_key = 0");

        if ($resetTables) {
            foreach (array('appointment_service', 'appointment_list', 'service_list', 'system_info', 'users') as $dropTbl) {
                @$activeConn->query("DROP TABLE IF EXISTS `{$dropTbl}`");
            }
        }

        $addedPrimaryKeys = array();
        foreach ($statements as $rawStmt) {
            $stmt = msms_prepare_aiven_statement($rawStmt);
            if ($stmt === '') {
                continue;
            }
            if (preg_match('/^CREATE\s+TABLE\s+`?([a-zA-Z0-9_]+)`?/i', $stmt, $cm) && stripos($stmt, 'PRIMARY KEY') !== false) {
                $addedPrimaryKeys[$cm[1]] = true;
            }
            // Skip duplicate ADD PRIMARY KEY if we already injected PRIMARY KEY inline for Aiven
            if (preg_match('/^ALTER\s+TABLE\s+`?([a-zA-Z0-9_]+)`?\s+ADD\s+PRIMARY\s+KEY/i', $stmt, $am)) {
                if (!empty($addedPrimaryKeys[$am[1]])) {
                    continue;
                }
            }

            if (@$activeConn->query($stmt)) {
                $executed++;
            } else {
                $errors[] = $activeConn->error . ' | Query: ' . substr($stmt, 0, 140);
            }
        }

        @$activeConn->query("SET FOREIGN_KEY_CHECKS = 1");

        $importResult = array(
            'ok' => empty($errors),
            'message' => empty($errors)
                ? "Successfully executed {$executed} SQL statements into `{$formName}`!"
                : "Executed {$executed} statements with " . count($errors) . " error(s).",
            'executed' => $executed,
            'errors' => $errors
        );
    }
}

$health = msms_get_health($activeConn);
if ($activeError !== '') {
    $health['error'] = $activeError;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MSMS - 1-Click Aiven Database Setup</title>
    <link rel="stylesheet" href="plugins/fontawesome-free/css/all.min.css">
    <link rel="stylesheet" href="dist/css/adminlte.min.css">
    <style>
        body {
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            color: #e2e8f0;
            min-height: 100vh;
            padding: 32px 16px;
        }
        .setup-card {
            max-width: 860px;
            margin: 0 auto;
            background: #1e293b;
            border: 1px solid #334155;
            border-radius: 12px;
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.45);
        }
        .setup-header {
            padding: 24px 28px;
            border-bottom: 1px solid #334155;
        }
        .setup-body {
            padding: 24px 28px;
        }
        .status-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 12px;
            border-radius: 999px;
            font-size: 0.85rem;
            font-weight: 600;
        }
        .pill-ok { background: rgba(16, 185, 129, 0.18); color: #34d399; border: 1px solid rgba(52, 211, 153, 0.35); }
        .pill-err { background: rgba(239, 68, 68, 0.18); color: #f87171; border: 1px solid rgba(248, 113, 113, 0.35); }
        .pill-warn { background: rgba(245, 158, 11, 0.18); color: #fbbf24; border: 1px solid rgba(251, 191, 36, 0.35); }
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
            gap: 12px;
            margin-bottom: 20px;
        }
        .info-box-mini {
            background: #0f172a;
            border: 1px solid #334155;
            border-radius: 8px;
            padding: 12px 14px;
        }
        .info-label { font-size: 0.75rem; color: #94a3b8; text-transform: uppercase; letter-spacing: 0.04em; }
        .info-val { font-size: 0.95rem; font-weight: 600; color: #f8fafc; word-break: break-all; margin-top: 2px; }
        .form-control {
            background: #0f172a;
            border-color: #334155;
            color: #f8fafc;
        }
        .form-control:focus {
            background: #0f172a;
            color: #fff;
            border-color: #38bdf8;
        }
    </style>
</head>
<body>
    <div class="setup-card">
        <div class="setup-header d-flex flex-wrap justify-content-between align-items-center">
            <div>
                <h3 class="mb-1 text-white"><i class="fas fa-database text-info mr-2"></i>MSMS Aiven Database Setup</h3>
                <p class="mb-0 text-muted">SSL-enabled 1-Click Schema &amp; Seed Importer for Render + Aiven MySQL</p>
            </div>
            <div class="mt-2 mt-md-0">
                <?php if ($health['db_connected']): ?>
                    <span class="status-pill pill-ok"><i class="fas fa-check-circle"></i> Connected (SSL: <?= $health['ssl_active'] ? 'Active' : 'Off' ?>)</span>
                <?php else: ?>
                    <span class="status-pill pill-err"><i class="fas fa-times-circle"></i> Disconnected</span>
                <?php endif; ?>
            </div>
        </div>

        <div class="setup-body">
            <?php if ($importResult !== null): ?>
                <div class="alert <?= $importResult['ok'] ? 'alert-success' : 'alert-warning' ?>">
                    <strong><?= htmlspecialchars($importResult['message']) ?></strong>
                    <?php if (!empty($importResult['errors'])): ?>
                        <ul class="mb-0 mt-2 pl-3">
                            <?php foreach ($importResult['errors'] as $err): ?>
                                <li><small><?= htmlspecialchars($err) ?></small></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <div class="info-grid">
                <div class="info-box-mini">
                    <div class="info-label">MySQL Host &amp; Port</div>
                    <div class="info-val"><?= htmlspecialchars($formHost . ':' . $formPort) ?></div>
                </div>
                <div class="info-box-mini">
                    <div class="info-label">Database Name</div>
                    <div class="info-val"><?= htmlspecialchars($formName) ?></div>
                </div>
                <div class="info-box-mini">
                    <div class="info-label">SSL Cipher</div>
                    <div class="info-val"><?= htmlspecialchars($health['ssl_cipher'] ?: ($formSsl ? 'Requested (not active)' : 'Disabled')) ?></div>
                </div>
                <div class="info-box-mini">
                    <div class="info-label">Tables Status</div>
                    <div class="info-val">
                        <?php if ($health['tables_ready']): ?>
                            <span class="text-success">All 5 tables ready</span>
                        <?php else: ?>
                            <span class="text-warning"><?= count($health['tables_found']) ?>/5 found</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <?php if (!empty($health['error'])): ?>
                <div class="alert alert-danger">
                    <i class="fas fa-exclamation-triangle mr-1"></i>
                    <strong>Connection Error:</strong> <?= htmlspecialchars($health['error']) ?>
                </div>
            <?php endif; ?>

            <div class="mb-4 p-3 rounded" style="background:#0f172a; border:1px solid #334155;">
                <h6 class="text-info mb-2"><i class="fas fa-heartbeat mr-1"></i> Database Health Verification</h6>
                <div class="d-flex flex-wrap" style="gap: 10px;">
                    <span class="status-pill <?= $health['db_connected'] ? 'pill-ok' : 'pill-err' ?>">
                        DB Link: <?= $health['db_connected'] ? 'OK' : 'Failed' ?>
                    </span>
                    <span class="status-pill <?= $health['tables_ready'] ? 'pill-ok' : 'pill-warn' ?>">
                        Tables: <?= $health['tables_ready'] ? '5 / 5 Ready' : 'Missing: ' . implode(', ', $health['tables_missing']) ?>
                    </span>
                    <span class="status-pill <?= $health['admin_exists'] ? 'pill-ok' : 'pill-warn' ?>">
                        Admin User: <?= $health['admin_exists'] ? 'Verified (admin)' : 'Not Found' ?>
                    </span>
                    <span class="status-pill <?= $health['service_count'] > 0 ? 'pill-ok' : 'pill-warn' ?>">
                        Services Seeded: <?= (int)$health['service_count'] ?>
                    </span>
                </div>
            </div>

            <form method="post" action="db_setup.php">
                <input type="hidden" name="action" value="import">
                <div class="row">
                    <div class="col-md-6 form-group">
                        <label>DB_SERVER</label>
                        <input type="text" class="form-control" name="db_server" value="<?= htmlspecialchars($formHost) ?>" required>
                    </div>
                    <div class="col-md-3 form-group">
                        <label>DB_PORT</label>
                        <input type="number" class="form-control" name="db_port" value="<?= (int)$formPort ?>" required>
                    </div>
                    <div class="col-md-3 form-group">
                        <label>DB_SSL</label>
                        <select class="form-control" name="db_ssl">
                            <option value="1" <?= $formSsl ? 'selected' : '' ?>>Enabled (SSL)</option>
                            <option value="0" <?= !$formSsl ? 'selected' : '' ?>>Disabled</option>
                        </select>
                    </div>
                    <div class="col-md-4 form-group">
                        <label>DB_USERNAME</label>
                        <input type="text" class="form-control" name="db_username" value="<?= htmlspecialchars($formUser) ?>" required>
                    </div>
                    <div class="col-md-4 form-group">
                        <label>DB_PASSWORD</label>
                        <input type="password" class="form-control" name="db_password" placeholder="<?= $formPass !== '' ? 'Using configured env password' : 'Enter DB password' ?>">
                    </div>
                    <div class="col-md-4 form-group">
                        <label>DB_NAME</label>
                        <input type="text" class="form-control" name="db_name" value="<?= htmlspecialchars($formName) ?>" required>
                    </div>
                </div>

                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" id="reset_tables" name="reset_tables" value="1" checked>
                    <label class="form-check-label" for="reset_tables">
                        Drop existing MSMS tables before import (clean 1-click re-install with <code>FOREIGN_KEY_CHECKS=0</code>)
                    </label>
                </div>

                <div class="d-flex flex-wrap justify-content-between align-items-center" style="gap:10px;">
                    <button type="submit" class="btn btn-info btn-lg">
                        <i class="fas fa-bolt mr-1"></i> 1-Click Import msms_db.sql
                    </button>
                    <div class="d-flex" style="gap:10px;">
                        <a href="index.php" class="btn btn-outline-light"><i class="fas fa-home mr-1"></i> Open Website</a>
                        <a href="admin/login.php" class="btn btn-success"><i class="fas fa-sign-in-alt mr-1"></i> Go to Admin Login</a>
                    </div>
                </div>
            </form>
        </div>
    </div>
</body>
</html>
