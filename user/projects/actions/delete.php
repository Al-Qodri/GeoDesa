<?php
declare(strict_types=1);
require_once __DIR__ . '/../../../includes/config.php';
require_once __DIR__ . '/../../../includes/csrf.php';

csrf_require_post();
csrf_validate_or_die($_POST['_csrf'] ?? null);

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

// Wajib login
if (empty($_SESSION['user_id'])) { header('Location: /login.php'); exit; }
$userId = (int) $_SESSION['user_id'];

// Validasi input
$idRaw = $_POST['id'] ?? null;
if (!is_scalar($idRaw) || !ctype_digit((string)$idRaw)) {
  http_response_code(400); exit('Invalid request.');
}
$tematikId = (int)$idRaw;

try {
  // Pastikan data ada & milik user
  $check = $conn->prepare('SELECT user_id FROM tematik_maps WHERE id = :id LIMIT 1');
  $check->execute([':id' => $tematikId]);
  $row = $check->fetch(PDO::FETCH_ASSOC);

  if (!$row) {
    $_SESSION['errors'] = 'Data tidak ditemukan.';
    header('Location: /user/projects/index.php'); exit;
  }
  if ((int)$row['user_id'] !== $userId) {
    http_response_code(403);
    $_SESSION['errors'] = 'Anda tidak berhak menghapus data ini.';
    header('Location: /user/projects/index.php'); exit;
  }

  // Hapus dengan transaksi (termasuk dependensi)
  $conn->beginTransaction();

  // Jika ada tabel dependensi, bersihkan dulu (sesuaikan bila perlu)
  $stmt = $conn->prepare('DELETE FROM project_drawings WHERE tematik_id = :id');
  $stmt->execute([':id' => $tematikId]);

  // Hapus record utama
  $del = $conn->prepare('DELETE FROM tematik_maps WHERE id = :id AND user_id = :uid LIMIT 1');
  $del->execute([':id' => $tematikId, ':uid' => $userId]);

  $ok = $del->rowCount() > 0;

  $conn->commit();
} catch (Throwable $e) {
  if ($conn->inTransaction()) $conn->rollBack();
  error_log('[projects/delete] ' . $e->getMessage());
  $ok = false;
}

// Flash & redirect
$_SESSION['flash'] = $ok ? 'Data berhasil dihapus.' : 'Gagal menghapus data.';
header('Location: /user/projects/index.php'); exit;
