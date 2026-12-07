<?php
// api/sync_config.php — Manajemen Koneksi Multi-Device (LAN Server Hub & Remote MySQL Client)
require_once __DIR__ . '/../config/database.php';

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';
if ($method === 'POST' && $action === '') {
    $rawBody = file_get_contents('php://input');
    $bodyJson = json_decode($rawBody, true);
    if (is_array($bodyJson) && !empty($bodyJson['action'])) {
        $action = (string)$bodyJson['action'];
    }
} else {
    $bodyJson = ($method === 'POST') ? (json_decode(file_get_contents('php://input'), true) ?: []) : [];
}
if ($action === '') {
    $action = 'status';
}

function buildLanUrls(string $lanIp, string $httpHost): array {
    $dir = rtrim(str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/Air_Cargo_Intermodal_Terminal/api/sync_config.php'))), '/');
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
    $scheme = $isHttps ? 'https' : 'http';
    $hostForLan = isOnlineWebHost()
        ? $httpHost
        : (($lanIp !== '' && $lanIp !== 'localhost') ? $lanIp : $httpHost);
    $base = "{$scheme}://{$hostForLan}{$dir}/";
    return [
        'base' => $base,
        'cargo_input' => $base . 'cargo_input.php',
        'simulation' => $base . 'simulation.php',
        'simulation_live' => $base . 'simulation_live.php',
        'database_viewer' => $base . 'database_viewer.php',
        'dashboard' => $base . 'dashboard.php',
    ];
}

function ensureLocalHubMySqlGrant(): array {
    try {
        $localPdo = new PDO(
            'mysql:host=localhost;port=3306;charset=utf8mb4',
            AIRCARGO_DEFAULT_DB_USER,
            AIRCARGO_DEFAULT_DB_PASS,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 3]
        );
        $localPdo->exec("CREATE USER IF NOT EXISTS '" . AIRCARGO_SYNC_USER . "'@'%' IDENTIFIED BY '" . AIRCARGO_SYNC_PASS . "'");
        $localPdo->exec("GRANT ALL PRIVILEGES ON `" . AIRCARGO_DEFAULT_DB_NAME . "`.* TO '" . AIRCARGO_SYNC_USER . "'@'%'");
        $localPdo->exec("CREATE USER IF NOT EXISTS '" . AIRCARGO_SYNC_USER . "'@'localhost' IDENTIFIED BY '" . AIRCARGO_SYNC_PASS . "'");
        $localPdo->exec("GRANT ALL PRIVILEGES ON `" . AIRCARGO_DEFAULT_DB_NAME . "`.* TO '" . AIRCARGO_SYNC_USER . "'@'localhost'");
        $localPdo->exec("FLUSH PRIVILEGES");
        return ['ok' => true, 'message' => 'User sinkronisasi LAN aircargo_sync@% aktif di MySQL Hub.'];
    } catch (Throwable $e) {
        return ['ok' => false, 'message' => $e->getMessage()];
    }
}

try {
    $lanIp = isOnlineWebHost() ? ($_SERVER['HTTP_HOST'] ?? 'online') : getServerLanIp();
    $httpHost = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $cfg = Database::getActiveConfig();
    $isOnlineMode = ($cfg['mode'] === 'online') || isOnlineWebHost();
    $urls = buildLanUrls($lanIp, $httpHost);

    if ($action === 'status') {
        $db = getDb();
        $cargos = (int)$db->query("SELECT COUNT(*) FROM cargo_shipments")->fetchColumn();
        $trucks = (int)$db->query("SELECT COUNT(*) FROM truck_arrivals")->fetchColumn();
        $holds = (int)$db->query("SELECT COUNT(*) FROM aircraft_hold_slots")->fetchColumn();
        $hubGrantActive = false;
        if ($cfg['mode'] === 'local' && !isOnlineWebHost()) {
            try {
                $cntGrant = (int)$db->query("SELECT COUNT(*) FROM mysql.user WHERE User = " . $db->quote(AIRCARGO_SYNC_USER) . " AND Host = '%'")->fetchColumn();
                $hubGrantActive = ($cntGrant > 0);
            } catch (Throwable $e) {
                $hubGrantActive = false;
            }
        }
        jsonResponse([
            'success' => true,
            'mode' => $isOnlineMode ? 'online' : $cfg['mode'],
            'online_host' => $isOnlineMode,
            'active_db_host' => $isOnlineMode ? 'Managed Cloud DB' : $cfg['host'],
            'active_db_port' => $isOnlineMode ? 3306 : (int)$cfg['port'],
            'active_db_name' => $isOnlineMode ? '[PROTECTED]' : $cfg['dbname'],
            'active_db_user' => $isOnlineMode ? '[PROTECTED]' : $cfg['username'],
            'lan_ip' => $lanIp,
            'http_host' => $httpHost,
            'hub_grant_active' => $hubGrantActive,
            'urls' => $urls,
            'counts' => [
                'cargos' => $cargos,
                'trucks' => $trucks,
                'hold_slots' => $holds
            ],
            'sync_credentials' => $isOnlineMode ? null : [
                'user' => AIRCARGO_SYNC_USER,
                'port' => 3306
            ]
        ]);
    }

    if ($action === 'enable_hub') {
        if ($isOnlineMode) {
            jsonResponse([
                'success' => false,
                'message' => 'Pengaturan Master Hub lokal dinonaktifkan pada server online.'
            ], 403);
        }
        if (file_exists(CLUSTER_CONFIG_FILE)) {
            @unlink(CLUSTER_CONFIG_FILE);
        }
        $grantRes = ensureLocalHubMySqlGrant();
        jsonResponse([
            'success' => $grantRes['ok'],
            'mode' => 'local',
            'lan_ip' => $lanIp,
            'urls' => $urls,
            'message' => $grantRes['ok']
                ? "Mode Master Hub aktif di {$lanIp}. Laptop lain dapat membuka {$urls['cargo_input']} atau menghubungkan MySQL ke IP {$lanIp}."
                : ('Gagal mengaktifkan grant hub lokal: ' . $grantRes['message'])
        ], $grantRes['ok'] ? 200 : 500);
    }

    if ($action === 'connect_remote') {
        if ($isOnlineMode) {
            jsonResponse(['success' => false, 'message' => 'Koneksi DB remote dinonaktifkan pada server online.'], 403);
        }
        $host = trim((string)($bodyJson['host'] ?? ''));
        $port = (int)($bodyJson['port'] ?? 3306);
        $dbname = trim((string)($bodyJson['dbname'] ?? AIRCARGO_DEFAULT_DB_NAME));
        $username = trim((string)($bodyJson['username'] ?? AIRCARGO_SYNC_USER));
        $password = array_key_exists('password', $bodyJson) ? (string)$bodyJson['password'] : AIRCARGO_SYNC_PASS;

        if ($host === '' || !preg_match('/^[a-zA-Z0-9\.\-:]+$/', $host)) {
            jsonResponse(['success' => false, 'message' => 'IP/Host Server tidak valid. Contoh: 172.73.1.94'], 400);
        }
        if ($port < 1 || $port > 65535) {
            jsonResponse(['success' => false, 'message' => 'Port MySQL harus 1..65535 (default 3306).'], 400);
        }
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $dbname)) {
            jsonResponse(['success' => false, 'message' => 'Nama database tidak valid.'], 400);
        }

        if (in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
            if (file_exists(CLUSTER_CONFIG_FILE)) {
                @unlink(CLUSTER_CONFIG_FILE);
            }
            jsonResponse([
                'success' => true,
                'mode' => 'local',
                'active_db_host' => 'localhost',
                'message' => 'Koneksi dikembalikan ke database MySQL lokal (localhost).'
            ]);
        }

        try {
            $dsn = "mysql:host={$host};port={$port};dbname={$dbname};charset=utf8mb4";
            $testPdo = new PDO($dsn, $username, $password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_TIMEOUT => 4
            ]);
            $remoteCount = (int)$testPdo->query("SELECT COUNT(*) FROM cargo_shipments")->fetchColumn();
        } catch (Throwable $e) {
            jsonResponse([
                'success' => false,
                'message' => "Tidak bisa terhubung ke MySQL Server {$host}:{$port} — " . $e->getMessage() . ". Pastikan Laptop Server sudah mengklik 'Aktifkan Master Hub', tidak terblokir Wi-Fi kampus (coba Hotspot HP), atau langsung buka {$urls['base']} di browser."
            ], 502);
        }

        $newCfg = [
            'mode' => 'remote',
            'host' => $host,
            'port' => $port,
            'dbname' => $dbname,
            'username' => $username,
            'password' => $password,
            'updated_at' => date('c')
        ];
        file_put_contents(CLUSTER_CONFIG_FILE, json_encode($newCfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        jsonResponse([
            'success' => true,
            'mode' => 'remote',
            'active_db_host' => $host,
            'active_db_port' => $port,
            'remote_cargo_count' => $remoteCount,
            'message' => "Berhasil terhubung ke Master Database Server {$host}:{$port} (terdeteksi {$remoteCount} kargo aktif). Sekarang seluruh input & simulasi di laptop ini langsung sinkron real-time ke laptop server!"
        ]);
    }

    if ($action === 'reset_local') {
        if ($isOnlineMode) {
            jsonResponse(['success' => false, 'message' => 'Aksi reset konfigurasi DB dinonaktifkan pada server online.'], 403);
        }
        if (file_exists(CLUSTER_CONFIG_FILE)) {
            @unlink(CLUSTER_CONFIG_FILE);
        }
        jsonResponse([
            'success' => true,
            'mode' => 'local',
            'active_db_host' => 'localhost',
            'message' => 'Berhasil kembali ke database lokal (localhost).'
        ]);
    }

    jsonResponse(['success' => false, 'message' => 'Action tidak dikenal'], 400);
} catch (Throwable $e) {
    jsonResponse(['success' => false, 'message' => getSafeErrorMessage($e)], 500);
}
