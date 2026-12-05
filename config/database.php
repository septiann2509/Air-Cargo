<?php
// config/database.php
// Konfigurasi Database MySQL & Session Handler

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

@date_default_timezone_set('Asia/Jakarta');

// Force browser to always fetch fresh content (anti-cache)
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: Thu, 01 Jan 1970 00:00:00 GMT");

define('CLUSTER_CONFIG_FILE', __DIR__ . '/cluster_config.json');
define('ONLINE_DB_CONFIG_FILE', __DIR__ . '/db_online.php');
define('AIRCARGO_DEFAULT_DB_HOST', 'localhost');
define('AIRCARGO_DEFAULT_DB_PORT', 3306);
define('AIRCARGO_DEFAULT_DB_NAME', 'air_cargo_db');
define('AIRCARGO_DEFAULT_DB_USER', 'root');
define('AIRCARGO_DEFAULT_DB_PASS', '');
define('AIRCARGO_SYNC_USER', 'aircargo_sync');
define('AIRCARGO_SYNC_PASS', 'AirCargoSync2026!');

function isOnlineWebHost(): bool {
    if (php_sapi_name() === 'cli') {
        return false;
    }
    $httpHost = strtolower(trim((string)($_SERVER['HTTP_HOST'] ?? '')));
    if ($httpHost === '') {
        return false;
    }
    $hostOnly = preg_replace('/:\d+$/', '', trim($httpHost, '[]'));
    if (in_array($hostOnly, ['localhost', '127.0.0.1', '::1'], true)) {
        return false;
    }
    if (substr($hostOnly, -6) === '.local') {
        return false;
    }
    if (filter_var($hostOnly, FILTER_VALIDATE_IP)) {
        // Private / loopback IPv4 dianggap jaringan lokal/LAN
        $isPublicIp = filter_var($hostOnly, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        return ($isPublicIp !== false);
    }
    return true;
}

function getServerLanIp(): string {
    $candidates = @gethostbynamel(gethostname()) ?: [];
    foreach ($candidates as $ip) {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && strpos($ip, '127.') !== 0) {
            return $ip;
        }
    }
    return 'localhost';
}

function getClusterDbConfig(): array {
    $cfg = [
        'mode' => 'local', // 'local' (Server Master) | 'remote' (Client LAN) | 'online' (Hosting/Cloud)
        'host' => AIRCARGO_DEFAULT_DB_HOST,
        'port' => AIRCARGO_DEFAULT_DB_PORT,
        'dbname' => AIRCARGO_DEFAULT_DB_NAME,
        'username' => AIRCARGO_DEFAULT_DB_USER,
        'password' => AIRCARGO_DEFAULT_DB_PASS,
        'updated_at' => null
    ];

    if (file_exists(ONLINE_DB_CONFIG_FILE)) {
        $online = @include ONLINE_DB_CONFIG_FILE;
        if (is_array($online) && !empty($online['enabled'])) {
            $cfg['mode'] = 'online';
            $cfg['host'] = trim((string)($online['host'] ?? ''));
            $cfg['port'] = (int)($online['port'] ?? 3306);
            $cfg['dbname'] = trim((string)($online['dbname'] ?? ''));
            $cfg['username'] = trim((string)($online['username'] ?? ''));
            $cfg['password'] = (string)($online['password'] ?? '');
            $cfg['updated_at'] = $online['updated_at'] ?? null;
            return $cfg;
        }
    }

    if (file_exists(CLUSTER_CONFIG_FILE)) {
        $raw = @file_get_contents(CLUSTER_CONFIG_FILE);
        $decoded = $raw ? json_decode($raw, true) : null;
        if (is_array($decoded) && !empty($decoded['host'])) {
            $cfg['host'] = trim((string)$decoded['host']);
            $cfg['port'] = (int)($decoded['port'] ?? 3306);
            $cfg['dbname'] = trim((string)($decoded['dbname'] ?? AIRCARGO_DEFAULT_DB_NAME));
            $cfg['username'] = (string)($decoded['username'] ?? AIRCARGO_SYNC_USER);
            $cfg['password'] = (string)($decoded['password'] ?? AIRCARGO_SYNC_PASS);
            $cfg['mode'] = in_array($cfg['host'], ['localhost', '127.0.0.1', '::1'], true) ? 'local' : 'remote';
            $cfg['updated_at'] = $decoded['updated_at'] ?? null;
        }
    }
    return $cfg;
}

class Database {
    private static $conn = null;
    private static $activeConfig = null;

    public static function getActiveConfig(): array {
        if (self::$activeConfig === null) {
            self::$activeConfig = getClusterDbConfig();
        }
        return self::$activeConfig;
    }

    public static function getConnection() {
        if (self::$conn === null) {
            $cfg = self::getActiveConfig();
            if ($cfg['mode'] === 'online' && (
                $cfg['host'] === '' ||
                strpos($cfg['host'], 'ISI_') !== false ||
                strpos($cfg['dbname'], 'XXXX') !== false ||
                strpos($cfg['username'], 'XXXX') !== false
            )) {
                die(json_encode([
                    'success' => false,
                    'message' => 'Konfigurasi database InfinityFree di config/db_online.php belum diisi dengan kredensial MySQL vPanel Anda.'
                ]));
            }
            try {
                $dsn = "mysql:host=" . $cfg['host'] . ";port=" . (int)$cfg['port'] . ";dbname=" . $cfg['dbname'] . ";charset=utf8mb4";
                $options = [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                    PDO::ATTR_TIMEOUT => 4,
                ];
                self::$conn = new PDO($dsn, $cfg['username'], $cfg['password'], $options);
                try {
                    self::$conn->exec("SET time_zone = '+07:00'");
                } catch (Throwable $tzEx) {
                    // Abaikan jika host tidak mengizinkan SET time_zone
                }
            } catch (PDOException $e) {
                die(json_encode([
                    'success' => false,
                    'message' => 'Database connection failed (' . $cfg['host'] . ':' . $cfg['port'] . '): ' . $e->getMessage()
                ]));
            }
        }
        return self::$conn;
    }
}

function getDb() {
    return Database::getConnection();
}

function jsonResponse($data, $statusCode = 200) {
    http_response_code($statusCode);
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function isLoggedIn() {
    return true;
}

function getCurrentUser() {
    if (isset($_SESSION['full_name']) && in_array($_SESSION['full_name'], ['Tim Konsultan Kelompok 1', 'CargoPinnacle Consulting'])) {
        $_SESSION['full_name'] = 'PT Aerospace Consultant';
        $_SESSION['organization'] = 'PT Aerospace Consultant Advisory';
    }
    return [
        'id' => $_SESSION['user_id'] ?? 1,
        'username' => $_SESSION['username'] ?? 'consultant',
        'full_name' => $_SESSION['full_name'] ?? 'PT Aerospace Consultant',
        'role' => $_SESSION['role'] ?? 'advisory',
        'organization' => $_SESSION['organization'] ?? 'PT Aerospace Consultant Advisory'
    ];
}

function requireAuth() {
    // Akses terbuka langsung tanpa kewajiban login
    return;
}
