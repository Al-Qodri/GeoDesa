<?php
declare(strict_types=1);
/**
 * Reset password anggota
 * - Jika password kosong => auto-generate dan tampilkan via flash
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
function rand_password(int $len = 10): string {
  $pool = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
  $out = ''; for ($i=0; $i<$len; $i++) { $out .= $pool[random_int(0, strlen($pool)-1)]; } return $out;
}

$id   = (int)($_POST['id'] ?? 0);
$pass = (string)($_POST['password'] ?? '');

try {
  if (!($conn instanceof PDO)) throw new RuntimeException('DB not ready');
  if ($id<=0) throw new RuntimeException('ID tidak valid.');

  $plain = $pass !== '' ? $pass : rand_password(10);
  if ($pass !== '' && strlen($pass) < 6) throw new RuntimeException('Password minimal 6 karakter.');

  $hash = password_hash($plain, PASSWORD_DEFAULT);
  $st = $conn->prepare("UPDATE users SET password_hash=? WHERE id=?");
  $st->execute([$hash, $id]);

  flash('Password direset. Password baru: '.$plain);
} catch (Throwable $e) {
  flash('Gagal reset password: '.$e->getMessage());
}

header('Location: /admin/anggota/detail.php?id='.$id);
exit;
