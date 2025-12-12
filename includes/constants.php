<?php
declare(strict_types=1);

/**
 * includes/constants.php
 * - ROLE konstanta
 * - BASE_URL dinamis mengikuti host & protokol aktif
 * - Helper base_url($path)
 * - Tidak ada output sama sekali
 */

const ROLE_ADMIN = 'ADMIN';
const ROLE_USER  = 'USER';

// === BASE_URL dinamis ===
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');

$APP_HOST   = $_SERVER['HTTP_HOST'] ?? 'geodesa.web.id';
$APP_SCHEME = $isHttps ? 'https' : 'http';

if (!defined('BASE_URL')) {
    define('BASE_URL', $APP_SCHEME . '://' . $APP_HOST);
}

// Helper URL sederhana
if (!function_exists('base_url')) {
    function base_url(string $path = ''): string {
        $b = rtrim(BASE_URL, '/');
        $p = ltrim($path, '/');
        return $p ? "$b/$p" : "$b/";
    }
}
