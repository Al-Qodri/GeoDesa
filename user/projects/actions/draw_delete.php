<?php
declare(strict_types=1);
error_reporting(E_ALL); ini_set('display_errors','0');

require_once __DIR__ . '/../../../includes/config.php';
require_once __DIR__ . '/../../../includes/constants.php';
require_once __DIR__ . '/../../../includes/csrf.php';
$authPath = __DIR__ . '/../../includes/auth.php';
if (file_exists($authPath)) require_once $authPath;

if (!isset($conn) && isset($pdo) && $pdo instanceof PDO) { $conn = $pdo; }
if (session_status() !== PHP_SESSION_ACTIVE) session_start();

header('Content-Type: application/json; charset=UTF-8');
csrf_validate_or_die(); // SOP

$userId = (int)($_SESSION['user_id'] ?? 0);
$id     = isset($_POST['id']) ? (int)$_POST['id'] : 0;

if (!$userId || !$id) {
  http_response_code(400);
  echo json_encode(['ok'=>false,'error'=>'Param tidak lengkap.']); exit;
}

try {
  // cek kepemilikan
  $q = $conn->prepare("
    SELECT d.id, d.tematik_id, tm.user_id
    FROM project_drawings d
    JOIN tematik_maps tm ON tm.id = d.tematik_id
    WHERE d.id = :id
    LIMIT 1
  ");
  $q->execute([':id'=>$id]);
  $row = $q->fetch(PDO::FETCH_ASSOC);
  if (!$row) { http_response_code(404); echo json_encode(['ok'=>false,'error'=>'Data tidak ditemukan']); exit; }
  if ((int)$row['user_id'] !== $userId) { http_response_code(403); echo json_encode(['ok'=>false,'error'=>'Forbidden']); exit; }

  $d = $conn->prepare("DELETE FROM project_drawings WHERE id=:id");
  $d->execute([':id'=>$id]);

  echo json_encode(['ok'=>true,'id'=>$id]); exit;
} catch (Throwable $e) {
  http_response_code(500);
  echo json_encode(['ok'=>false,'error'=>'Gagal menghapus.']); exit;
}
