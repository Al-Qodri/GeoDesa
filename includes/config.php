<?php
declare(strict_types=1);

/**
 * includes/config.php — safe bootstrap
 * - Session cookie params mengikuti host aktif (tidak hardcode domain lama)
 * - PDO $PDO + alias $pdo dan $conn
 * - $DB_READY = true jika koneksi sukses
 * - No output
 */

/* ===== (opsional) watchdog ===== */
$__watch = __DIR__ . '/debug/csrf_watch.php';
if (is_file($__watch) && is_readable($__watch)) {
    require_once $__watch; // hanya jika ada
}

/* ===== Timezone ===== */
date_default_timezone_set('Asia/Jakarta');

/* ===== DB config =====
 * Ganti kredensial di bawah sesuai cPanel → MySQL.
 */
const DB_HOST    = 'localhost';
const DB_NAME    = 'project_geodesa';
const DB_USER    = 'root';
const DB_PASS    = '';
const DB_CHARSET = 'utf8mb4';
const DB_PORT    = 3306;

$dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;

/* ===== Session Logic (FIXED) ===== */
// Hitung parameter dulu
$host = $_SERVER['HTTP_HOST'] ?? 'geodesa.web.id';
if (strpos($host, ':') !== false) { $host = explode(':', $host)[0]; }

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');

// HANYA set cookie params & start session jika belum ada sesi aktif
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        // 'domain' => 'geodesa.web.id', // opsional: kunci ke domain baru
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/* ===== PDO connect ===== */
$DB_READY = false;
$PDO = null;   // huruf besar utk beberapa file yang mengharapkan $PDO
$pdo = null;   // alias umum

try {
    if (!extension_loaded('pdo_mysql')) {
        throw new RuntimeException('Ekstensi pdo_mysql tidak aktif.');
    }

    $PDO = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    $pdo = $PDO;  // alias
    $DB_READY = true;

    // Opsional: set NAMES/SQL mode
    // $PDO->exec("SET NAMES " . DB_CHARSET);
    // $PDO->exec("SET sql_mode = 'STRICT_ALL_TABLES'");
} catch (Throwable $e) {
    // Jangan tampilkan kredensial ke user, cukup log error
    error_log('[DB] connect fail: ' . $e->getMessage());
}

/* ===== Alias kompat lama ===== */
$conn = $PDO;

/* ===== Helper kecil ===== */
if (!function_exists('redirect_to')) {
    function redirect_to(string $path): void {
        if ($path === '' || $path[0] !== '/') { $path = '/'; }
        header('Location: ' . $path);
        exit;
    }
}
?>