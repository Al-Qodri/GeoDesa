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
  $password = (string)($_POST['password'] ?? '');
  if ($id <= 0) throw new RuntimeException('ID tidak valid.');
  if ($password === '') {
    $password = substr(bin2hex(random_bytes(8)),0,12);
  } elseif (strlen($password) < 6) {
    throw new RuntimeException('Password minimal 6 karakter.');
  }
  $hash = password_hash($password, PASSWORD_DEFAULT);
  $upd = $conn->prepare("UPDATE users SET password_hash=? WHERE id=? AND role IN ('ADMIN','admin')");
  $upd->execute([$hash,$id]);
  $_SESSION['flash'] = 'Password direset. Password baru: '.$password;
} catch (Throwable $e) {
  $_SESSION['flash'] = 'Gagal: ' . $e->getMessage();
}
header('Location: ../detail.php?id='.$id); exit;
