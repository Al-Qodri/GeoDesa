<?php
declare(strict_types=1);
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
require_once __DIR__ . '/../includes/constants.php';
if (($_SESSION['role'] ?? null) !== ROLE_USER) {
  header('Location: /admin/login.php'); // atau /user/login.php kalau ada
  exit;
}
