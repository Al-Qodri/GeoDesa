<?php
declare(strict_types=1);
/**
 * Guard ADMIN (role check) + no-store untuk halaman admin.
 * Bisa dipanggil lebih awal sebelum config/constants.
 */
header('Cache-Control: no-store');

if (session_status() !== PHP_SESSION_ACTIVE) session_start();

/* Baca konstanta ROLE_ADMIN jika ada, tapi tidak wajib */
$ROLE_ADMIN_CONST = null;
$constPath = __DIR__ . '/../../includes/constants.php';
if (is_file($constPath)) {
  require_once $constPath; // safe require_once (idempotent)
  if (defined('ROLE_ADMIN')) $ROLE_ADMIN_CONST = ROLE_ADMIN;
}

$role = $_SESSION['role'] ?? null;
$isAdmin =
  ($role === 'ADMIN') ||
  ($role === 'admin') ||
  ($ROLE_ADMIN_CONST !== null && $role === $ROLE_ADMIN_CONST);

if (!$isAdmin) {
  header('Location: /admin/login.php');
  exit;
}
