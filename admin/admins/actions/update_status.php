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
  $status = (string)($_POST['status'] ?? '');
  if ($id <= 0 || !in_array($status, ['active','inactive'], true)) throw new RuntimeException('Input tidak valid.');
  $upd = $conn->prepare("UPDATE users SET status=? WHERE id=? AND role IN ('ADMIN','admin')");
  $upd->execute([$status,$id]);
  $_SESSION['flash'] = 'Status admin diperbarui.';
} catch (Throwable $e) {
  $_SESSION['flash'] = 'Gagal: ' . $e->getMessage();
}
header('Location: ../detail.php?id='.$id); exit;
