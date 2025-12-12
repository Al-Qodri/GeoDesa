<?php
declare(strict_types=1);

/**
 * Guard ADMIN: hanya izinkan role ADMIN.
 * Catatan penting:
 * - TIDAK ada output echo/HTML sebelum header() dipanggil.
 * - Jangan include file ini di login.php (nanti muter balik).
 */

// Pastikan session hidup (tanpa memaksa config.php)
if (session_status() !== PHP_SESSION_ACTIVE) {
  session_start();
}

// Butuh konstanta ROLE_ADMIN
require_once __DIR__ . '/../includes/constants.php';

// Cek role dari session
if (($_SESSION['role'] ?? null) !== ROLE_ADMIN) {
  // 302 redirect ke login
  header('Location: login.php', true, 302);
  exit;
}
