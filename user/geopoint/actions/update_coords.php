<?php
declare(strict_types=1);
header('Cache-Control: no-store');
require_once __DIR__ . '/../../../includes/config.php';
require_once __DIR__ . '/../../../includes/constants.php';
require_once __DIR__ . '/../../includes/auth.php';

$hasCsrf = is_file(__DIR__ . '/../../../includes/csrf.php');
if ($hasCsrf) require_once __DIR__ . '/../../../includes/csrf.php';

header('Content-Type: application/json; charset=utf-8');
if (session_status() !== PHP_SESSION_ACTIVE) session_start();

try{
  if ($_SERVER['REQUEST_METHOD']!=='POST') { http_response_code(405); echo '{"ok":false,"msg":"Method"}'; exit; }
  if ($hasCsrf && function_exists('csrf_validate_or_die')) csrf_validate_or_die();

  $db = $conn ?? $pdo ?? null; if (!($db instanceof PDO)) throw new RuntimeException('DB tidak siap');

  $id  = (int)($_POST['id'] ?? 0);
  $lat = (float)($_POST['lat'] ?? 0);
  $lng = (float)($_POST['lng'] ?? 0);
  if ($id<=0 || !$lat || !$lng) throw new RuntimeException('Data tidak lengkap');

  $st = $db->prepare("UPDATE geopoint SET lat=?, lng=? WHERE id=?");
  $st->execute([$lat, $lng, $id]);

  echo json_encode(['ok'=>true]);
} catch(Throwable $e){
  http_response_code(400);
  echo json_encode(['ok'=>false,'msg'=>$e->getMessage()]);
}
