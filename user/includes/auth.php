<?php
declare(strict_types=1);
/**
 * Guard untuk area USER.
 * Izinkan ROLE_USER & ROLE_ADMIN; selain itu redirect ke /admin/login.php
 */
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
require_once __DIR__ . '/../../includes/constants.php';

$role = $_SESSION['role'] ?? null;
if (!in_array($role, [ROLE_USER, ROLE_ADMIN], true)) {
  header('Location: /admin/login.php'); exit;
}
