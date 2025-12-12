<?php
declare(strict_types=1);
require_once __DIR__ . '/../../../includes/config.php';
require_once __DIR__ . '/../../../includes/csrf.php';

csrf_require_post();
csrf_validate_or_die($_POST['_csrf'] ?? null);

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

if (empty($_SESSION['user_id'])) { http_response_code(401); exit('Unauthorized'); }
$userId = (int) $_SESSION['user_id'];

$idRaw = $_POST['id'] ?? null;
if (!is_scalar($idRaw) || !ctype_digit((string)$idRaw)) {
  http_response_code(400); exit('Invalid request.');
}
$tematikId = (int)$idRaw;

// Deteksi AJAX sederhana
$isAjax = (
  (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
  || isset($_POST['ajax']) || isset($_GET['ajax'])
);

try {
  // Batasi kepemilikan + flip is_public
  $stmt = $conn->prepare('UPDATE tematik_maps SET is_public = 1 - is_public WHERE id = :id AND user_id = :uid LIMIT 1');
  $stmt->execute([':id' => $tematikId, ':uid' => $userId]);
  $ok = $stmt->rowCount() > 0;

  // Ambil nilai terbaru (opsional, untuk pesan/JSON)
  $newVal = null;
  if ($ok) {
    $q = $conn->prepare('SELECT is_public FROM tematik_maps WHERE id = :id AND user_id = :uid LIMIT 1');
    $q->execute([':id' => $tematikId, ':uid' => $userId]);
    $newVal = (int)($q->fetchColumn());
  }
} catch (Throwable $e) {
  error_log('[tematik/toggle] ' . $e->getMessage());
  $ok = false;
}

if ($isAjax) {
  header('Content-Type: application/json; charset=utf-8');
  echo json_encode(['ok' => $ok, 'is_public' => $newVal], JSON_UNESCAPED_SLASHES);
  exit;
}

// Mode form biasa: flash + redirect balik
if ($ok) {
  $_SESSION['flash'] = ($newVal === 1) ? 'Berhasil dipublish.' : 'Berhasil dijadikan privat.';
} else {
  $_SESSION['errors'] = 'Data tidak ditemukan atau tidak berhak diubah.';
}

$back = $_SERVER['HTTP_REFERER'] ?? '/user/projects/index.php';
header('Location: ' . $back);
exit;
