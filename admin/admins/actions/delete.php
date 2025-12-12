<?php
declare(strict_types=1);
header('Cache-Control: no-store');
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../../includes/config.php';
require_once __DIR__ . '/../../../includes/constants.php';
require_once __DIR__ . '/../../../includes/csrf.php';
if (!isset($conn) && isset($pdo) && $pdo instanceof PDO) { $conn = $pdo; }
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
try {
  csrf_validate_or_die();
  $id = (int)($_POST['id'] ?? 0);
  if ($id <= 0) throw new RuntimeException('ID tidak valid.');
  $del = $conn->prepare("DELETE FROM users WHERE id=? AND role IN ('ADMIN','admin')");
  $del->execute([$id]);
  $_SESSION['flash'] = 'Admin dihapus.';
} catch (Throwable $e) {
  $_SESSION['flash'] = 'Gagal: ' . $e->getMessage();
}
header('Location: ../index.php'); exit;
