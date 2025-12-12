<?php
declare(strict_types=1);
/**
 * Hapus anggota (role USER saja)
 */
header('Cache-Control: no-store');

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../../includes/config.php';
require_once __DIR__ . '/../../../includes/constants.php';
require_once __DIR__ . '/../../../includes/csrf.php';

if (!isset($conn) && isset($pdo) && $pdo instanceof PDO) { $conn = $pdo; }
if (session_status() !== PHP_SESSION_ACTIVE) session_start();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('Method Not Allowed'); }
csrf_validate_or_die();

function flash(string $m): void { $_SESSION['flash'] = $m; }

$id = (int)($_POST['id'] ?? 0);

try {
  if (!($conn instanceof PDO)) throw new RuntimeException('DB not ready');
  if ($id<=0) throw new RuntimeException('ID tidak valid.');

  // Pastikan yang dihapus benar2 anggota (bukan admin)
  $st = $conn->prepare("SELECT role FROM users WHERE id=?");
  $st->execute([$id]);
  $role = (string)$st->fetchColumn();
  if ($role === '' || $role === false) throw new RuntimeException('Anggota tidak ditemukan.');
  if (!in_array($role, ['USER','user'], true)) throw new RuntimeException('Tidak boleh menghapus akun non-USER.');

  $del = $conn->prepare("DELETE FROM users WHERE id=?");
  $del->execute([$id]);

  // kembali ke list
  $_SESSION['flash'] = 'Anggota telah dihapus.';
  header('Location: /admin/anggota/index.php');
  exit;
} catch (Throwable $e) {
  flash('Gagal menghapus: '.$e->getMessage());
  header('Location: /admin/anggota/detail.php?id='.$id);
  exit;
}
