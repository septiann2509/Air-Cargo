<?php
// config/database.php
// Konfigurasi Database MySQL & Session Handler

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

if (php_sapi_name() !== 'cli') {
    if (isOnlineWebHost()) {
        @ini_set('display_errors', '0');
        @ini_set('display_startup_errors', '0');
    }
    $isHttpsReq = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
    if (session_status() === PHP_SESSION_NONE) {
        @ini_set('session.use_only_cookies', '1');
        @ini_set('session.use_strict_mode', '1');
        @ini_set('session.cookie_httponly', '1');
        @ini_set('session.cookie_samesite', 'Lax');
        @session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $isHttpsReq,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
    if (empty($_SESSION['aircargo_csrf_token'])) {
        $_SESSION['aircargo_csrf_token'] = bin2hex(random_bytes(32));
    }
} elseif (session_status() === PHP_SESSION_NONE) {
    session_start();
}

@date_default_timezone_set('Asia/Jakarta');

if (php_sapi_name() !== 'cli' && !headers_sent()) {
    @header_remove('X-Powered-By');
    // Force browser to always fetch fresh content (anti-cache) + Security Headers
    header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
    header("Cache-Control: post-check=0, pre-check=0", false);
    header("Pragma: no-cache");
    header("Expires: Thu, 01 Jan 1970 00:00:00 GMT");
    header("X-Content-Type-Options: nosniff");
    header("X-Frame-Options: SAMEORIGIN");
    header("X-XSS-Protection: 1; mode=block");
    header("Referrer-Policy: strict-origin-when-cross-origin");
    header("Permissions-Policy: geolocation=(), microphone=(), camera=(), payment=(), usb=()");
    header("Cross-Origin-Opener-Policy: same-origin");
    header("Cross-Origin-Resource-Policy: same-origin");
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval' https://cdn.tailwindcss.com https://cdn.jsdelivr.net https://cdnjs.cloudflare.com; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://cdnjs.cloudflare.com https://cdn.jsdelivr.net; font-src 'self' data: https://fonts.gstatic.com https://cdnjs.cloudflare.com; img-src 'self' data: blob: https:; media-src 'self' https://cdn.jsdelivr.net blob:; connect-src 'self' https://cdn.jsdelivr.net https://cdn.tailwindcss.com https://cdnjs.cloudflare.com https://fonts.googleapis.com https://fonts.gstatic.com; worker-src 'self' blob:; frame-ancestors 'self'; base-uri 'self'; form-action 'self'; object-src 'none'");
    if (!empty($isHttpsReq)) {
        header("Strict-Transport-Security: max-age=31536000; includeSubDomains");
    }
}

define('CLUSTER_CONFIG_FILE', __DIR__ . '/cluster_config.json');
define('ONLINE_DB_CONFIG_FILE', __DIR__ . '/db_online.php');
define('AIRCARGO_DEFAULT_DB_HOST', 'localhost');
define('AIRCARGO_DEFAULT_DB_PORT', 3306);
define('AIRCARGO_DEFAULT_DB_NAME', 'air_cargo_db');
define('AIRCARGO_DEFAULT_DB_USER', 'root');
define('AIRCARGO_DEFAULT_DB_PASS', '');
define('AIRCARGO_SYNC_USER', 'aircargo_sync');
define('AIRCARGO_SYNC_PASS', 'AirCargoSync2026!');

function getCsrfToken(): string {
    if (session_status() === PHP_SESSION_NONE) {
        return '';
    }
    if (empty($_SESSION['aircargo_csrf_token'])) {
        $_SESSION['aircargo_csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string)$_SESSION['aircargo_csrf_token'];
}

function sanitizePlainText($value, int $maxLen = 200): string {
    $clean = trim((string)($value ?? ''));
    $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $clean) ?? '';
    $clean = strip_tags($clean);
    $clean = trim($clean);
    if ($maxLen > 0 && mb_strlen($clean, 'UTF-8') > $maxLen) {
        $clean = mb_substr($clean, 0, $maxLen, 'UTF-8');
    }
    return $clean;
}

function getSafeErrorMessage(Throwable $e, string $fallback = 'Terjadi gangguan internal server. Silakan coba kembali.'): string {
    $cfg = Database::getActiveConfig();
    if (isOnlineWebHost() || ($cfg['mode'] ?? '') === 'online') {
        return $fallback;
    }
    return $e->getMessage();
}

function enforceApiRateLimit(string $scriptBase, string $method): void {
    $ip = trim((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'));
    if ($scriptBase === 'reset.php') {
        $bucket = 'reset';
        $limit = 3;
    } elseif ($method === 'POST' && $scriptBase === 'tables.php') {
        $bucket = 'delete';
        $limit = 15;
    } elseif ($method === 'POST' && $scriptBase === 'cargo_input.php') {
        $bucket = 'ingest';
        $limit = 20;
    } elseif ($method === 'POST') {
        $bucket = 'write';
        $limit = 45;
    } else {
        $bucket = 'read';
        $limit = 240;
    }
    $windowSec = 60;
    $now = time();

    $rlCandidates = [
        rtrim((string)sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'aircargo_rl',
        __DIR__ . DIRECTORY_SEPARATOR . '.rl_cache',
    ];
    foreach ($rlCandidates as $rlDir) {
        if ((is_dir($rlDir) || @mkdir($rlDir, 0750, true)) && is_writable($rlDir)) {
            $file = $rlDir . DIRECTORY_SEPARATOR . sha1($ip . '|' . $bucket) . '.json';
            $fp = @fopen($file, 'c+');
            if ($fp) {
                if (@flock($fp, LOCK_EX)) {
                    $raw = stream_get_contents($fp);
                    $st = $raw ? json_decode($raw, true) : null;
                    if (!is_array($st) || !isset($st['reset']) || $now >= (int)$st['reset']) {
                        $st = ['count' => 0, 'reset' => $now + $windowSec];
                    }
                    $st['count'] = (int)$st['count'] + 1;
                    ftruncate($fp, 0);
                    rewind($fp);
                    fwrite($fp, json_encode($st));
                    fflush($fp);
                    flock($fp, LOCK_UN);
                    fclose($fp);
                    if ($st['count'] > $limit) {
                        header('Retry-After: ' . max(1, (int)$st['reset'] - $now));
                        jsonResponse([
                            'success' => false,
                            'code'    => 'RATE_LIMITED',
                            'message' => 'Terlalu banyak permintaan ke API. Tunggu beberapa detik sebelum mencoba lagi.'
                        ], 429);
                    }
                    return;
                }
                fclose($fp);
            }
        }
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        if (!isset($_SESSION['_rl'][$bucket]) || $now >= (int)$_SESSION['_rl'][$bucket]['reset']) {
            $_SESSION['_rl'][$bucket] = ['count' => 0, 'reset' => $now + $windowSec];
        }
        $_SESSION['_rl'][$bucket]['count']++;
        if ($_SESSION['_rl'][$bucket]['count'] > $limit) {
            header('Retry-After: ' . max(1, (int)$_SESSION['_rl'][$bucket]['reset'] - $now));
            jsonResponse([
                'success' => false,
                'code'    => 'RATE_LIMITED',
                'message' => 'Terlalu banyak permintaan ke API. Tunggu beberapa detik sebelum mencoba lagi.'
            ], 429);
        }
    }
}

function enforceApiSecurityGate(): void {
    if (php_sapi_name() === 'cli') {
        return;
    }
    $scriptName = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
    if (!preg_match('#/api/([^/]+\.php)$#i', $scriptName, $m)) {
        return;
    }
    $scriptBase = strtolower($m[1]);
    $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

    if (!in_array($method, ['GET', 'POST', 'HEAD'], true)) {
        jsonResponse(['success' => false, 'message' => 'Metode HTTP tidak diizinkan'], 405);
    }

    $contentLen = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($contentLen > 1048576) {
        jsonResponse(['success' => false, 'message' => 'Ukuran payload melebihi batas aman 1 MB'], 413);
    }

    $secFetchSite = strtolower(trim((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '')));
    if ($secFetchSite !== '' && $secFetchSite !== 'same-origin') {
        jsonResponse([
            'success' => false,
            'code'    => 'CROSS_SITE_BLOCKED',
            'message' => 'Permintaan lintas-situs atau akses langsung di luar aplikasi ditolak demi keamanan.'
        ], 403);
    }

    $httpHost = strtolower(trim((string)($_SERVER['HTTP_HOST'] ?? '')));
    $httpHostOnly = preg_replace('/:\d+$/', '', trim($httpHost, '[]'));

    $origin = trim((string)($_SERVER['HTTP_ORIGIN'] ?? ''));
    if ($origin !== '') {
        $originHost = strtolower((string)(parse_url($origin, PHP_URL_HOST) ?? ''));
        $originPort = parse_url($origin, PHP_URL_PORT);
        $originHostFull = $originPort ? ($originHost . ':' . $originPort) : $originHost;
        if ($originHost === '' || ($originHost !== $httpHostOnly && $originHostFull !== $httpHost)) {
            jsonResponse([
                'success' => false,
                'code'    => 'ORIGIN_DENIED',
                'message' => 'Origin permintaan tidak cocok dengan server aplikasi.'
            ], 403);
        }
    }

    $referer = trim((string)($_SERVER['HTTP_REFERER'] ?? ''));
    if ($referer !== '') {
        $refHost = strtolower((string)(parse_url($referer, PHP_URL_HOST) ?? ''));
        if ($refHost === '' || $refHost !== $httpHostOnly) {
            jsonResponse([
                'success' => false,
                'code'    => 'REFERER_DENIED',
                'message' => 'Referer lintas domain tidak diizinkan.'
            ], 403);
        }
    }

    if ($method === 'POST' && $origin === '' && $referer === '') {
        jsonResponse([
            'success' => false,
            'code'    => 'ORIGIN_REQUIRED',
            'message' => 'Permintaan POST langsung tanpa Origin/Referer browser yang sah ditolak.'
        ], 403);
    }

    $xReqWith = strtolower(trim((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')));
    if (isOnlineWebHost() && $xReqWith !== 'xmlhttprequest') {
        jsonResponse([
            'success' => false,
            'code'    => 'XHR_REQUIRED',
            'message' => 'Akses langsung endpoint API dari luar antarmuka aplikasi ditolak.'
        ], 403);
    }

    $sessionToken = (string)($_SESSION['aircargo_csrf_token'] ?? '');
    $headerToken = trim((string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    $formToken = ($method === 'POST') ? trim((string)($_POST['csrf_token'] ?? '')) : '';
    $reqToken = $headerToken !== '' ? $headerToken : $formToken;

    if ($sessionToken === '' || $reqToken === '' || !hash_equals($sessionToken, $reqToken)) {
        jsonResponse([
            'success' => false,
            'code'    => 'CSRF_REQUIRED',
            'message' => 'Akses langsung ditolak: token sesi browser tidak valid atau kedaluwarsa.'
        ], 403);
    }

    enforceApiRateLimit($scriptBase, $method);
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
                jsonResponse([
                    'success' => false,
                    'message' => 'Konfigurasi database InfinityFree di config/db_online.php belum diisi dengan kredensial MySQL vPanel Anda.'
                ], 503);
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
                $cfgMode = $cfg['mode'] ?? 'local';
                $msg = (isOnlineWebHost() || $cfgMode === 'online')
                    ? 'Koneksi database sementara tidak dapat dijangkau. Silakan periksa konfigurasi atau coba kembali.'
                    : ('Database connection failed (' . $cfg['host'] . ':' . $cfg['port'] . '): ' . $e->getMessage());
                jsonResponse([
                    'success' => false,
                    'message' => $msg
                ], 503);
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

enforceApiSecurityGate();
