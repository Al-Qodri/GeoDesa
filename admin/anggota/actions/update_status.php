<?php
declare(strict_types=1);
/**
 * Update status anggota (active/inactive)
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

$id     = (int)($_POST['id'] ?? 0);
$status = ($_POST['status'] ?? 'active');
$status = $status === 'inactive' ? 'inactive' : 'active';

try {
  if (!($conn instanceof PDO)) throw new RuntimeException('DB not ready');
  if ($id<=0) throw new RuntimeException('ID tidak valid.');

  $st = $conn->prepare("UPDATE users SET status=? WHERE id=?");
  $st->execute([$status, $id]);

  flash('Status diperbarui ke: '.$status);
} catch (Throwable $e) {
  flash('Gagal memperbarui status: '.$e->getMessage());
}

header('Location: /admin/anggota/detail.php?id='.$id);
exit;
