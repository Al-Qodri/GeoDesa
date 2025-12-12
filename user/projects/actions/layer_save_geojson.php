<?php
// layer_save_geojson.php — simpan layer (hasil edit) + tulis file /uploads/geojson
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../../includes/config.php';
require_once __DIR__ . '/../../../includes/constants.php';
require_once __DIR__ . '/../../../includes/csrf.php';

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (!isset($conn) && isset($pdo) && $pdo instanceof PDO) { $conn = $pdo; }

$out = function($arr){ echo json_encode($arr, JSON_UNESCAPED_UNICODE); exit; };

try { csrf_validate_or_die(); } catch(Throwable $e){ http_response_code(419); $out(['ok'=>false,'error'=>'CSRF invalid']); }

$tematik_id = (int)($_POST['tematik_id'] ?? 0);
$layer_id   = (int)($_POST['layer_id'] ?? 0); // opsional
$name       = trim((string)($_POST['name'] ?? 'Layer Tematik'));
$geojsonRaw = (string)($_POST['geojson'] ?? '');
$attach     = (int)($_POST['attach_to_tematik'] ?? 0);

if ($tematik_id <= 0) $out(['ok'=>false,'error'=>'tematik_id invalid']);
if ($geojsonRaw === '') $out(['ok'=>false,'error'=>'GeoJSON kosong']);

$geo = json_decode($geojsonRaw, true);
if (!is_array($geo)) $out(['ok'=>false,'error'=>'GeoJSON tidak valid']);

// Path
$docRoot = rtrim($_SERVER['DOCUMENT_ROOT'] ?? '', '/');
$baseDir = $docRoot . '/uploads/geojson';
$baseUrl = '/uploads/geojson';
if (!is_dir($baseDir) && !@mkdir($baseDir, 0755, true)) {
  $out(['ok'=>false,'error'=>'Gagal membuat folder uploads/geojson']);
}

// Nama file
$ts      = time();
$rand    = random_int(100000000, 999999999);
$fname   = "{$ts}_{$rand}_layer_tematik_{$tematik_id}.geojson";
$absPath = $baseDir . '/' . $fname;
$relUrl  = $baseUrl . '/' . $fname;

$payload = json_encode($geo, JSON_UNESCAPED_UNICODE);
if (@file_put_contents($absPath, $payload) === false) {
  $out(['ok'=>false,'error'=>'Gagal menulis file layer']);
}

try {
  $conn->beginTransaction();
  $userId = $_SESSION['user_id'] ?? ($_SESSION['user']['id'] ?? null);
  $uid = $userId ? (int)$userId : null;

  // 1) Bila mau di-attach sebagai "gambar proyek" juga:
  if ($attach === 1) {
    $hasGeojsonUrl = false;
    try {
      $hasGeojsonUrl = (bool)$conn->query("SHOW COLUMNS FROM project_drawings LIKE 'geojson_url'")->fetch(PDO::FETCH_NUM);
    } catch(Throwable $e) {}

    if ($hasGeojsonUrl) {
      $sql = "INSERT INTO project_drawings (tematik_id, user_id, name, geojson, geojson_url, created_at)
              VALUES (:tid,:uid,:n,:g,:u,NOW())";
    } else {
      $sql = "INSERT INTO project_drawings (tematik_id, user_id, name, geojson, created_at)
              VALUES (:tid,:uid,:n,:g,NOW())";
    }
    $ins = $conn->prepare($sql);
    $ins->bindValue(':tid', $tematik_id, PDO::PARAM_INT);
    $ins->bindValue(':uid', $uid, $uid===null? PDO::PARAM_NULL : PDO::PARAM_INT);
    $ins->bindValue(':n',   $name);
    $ins->bindValue(':g',   $payload);
    if ($hasGeojsonUrl) $ins->bindValue(':u', $relUrl);
    $ins->execute();
  }

  // 2) Optional: kalau layer_id > 0 dan ada kolom geojson di layer_geojson → update
  $hasLayerGeo = false;
  try {
    $hasLayerGeo = (bool)$conn->query("SHOW COLUMNS FROM layer_geojson LIKE 'geojson'")->fetch(PDO::FETCH_NUM);
  } catch(Throwable $e) {}

  if ($layer_id > 0 && $hasLayerGeo) {
    $up = $conn->prepare("UPDATE layer_geojson SET geojson = :gj WHERE id = :id");
    $up->execute([':gj'=>$payload, ':id'=>$layer_id]);
  }

  $conn->commit();
} catch(Throwable $e){
  if ($conn->inTransaction()) $conn->rollBack();
  // @unlink($absPath);
  $out(['ok'=>false,'error'=>'Gagal menyimpan DB: '.$e->getMessage()]);
}

$out(['ok'=>true,'view_url'=>"/user/projects/tematik_view.php?id={$tematik_id}"]);
