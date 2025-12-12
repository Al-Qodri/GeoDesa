<?php
// save_draw.php — simpan kanvas ke project_drawings + file /uploads/geojson
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../../includes/config.php';
require_once __DIR__ . '/../../../includes/constants.php';
require_once __DIR__ . '/../../../includes/csrf.php';

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (!isset($conn) && isset($pdo) && $pdo instanceof PDO) { $conn = $pdo; }

$out = function($arr){ echo json_encode($arr, JSON_UNESCAPED_UNICODE); exit; };

// === CSRF
try { csrf_validate_or_die(); } catch(Throwable $e){ http_response_code(419); $out(['ok'=>false,'error'=>'CSRF invalid']); }

// === Params
$tematik_id = isset($_POST['tematik_id']) ? (int)$_POST['tematik_id'] : 0;
$name       = trim((string)($_POST['name'] ?? 'Gambar'));
$geojsonRaw = (string)($_POST['geojson'] ?? '');

if ($tematik_id <= 0) $out(['ok'=>false,'error'=>'tematik_id invalid']);
if ($geojsonRaw === '') $out(['ok'=>false,'error'=>'GeoJSON kosong']);

$geo = json_decode($geojsonRaw, true);
if (!is_array($geo) || empty($geo)) $out(['ok'=>false,'error'=>'GeoJSON tidak valid']);

// === Siapkan path /uploads/geojson
$docRoot   = rtrim($_SERVER['DOCUMENT_ROOT'] ?? '', '/');
$baseDir   = $docRoot . '/uploads/geojson';
$baseUrl   = '/uploads/geojson';
if (!is_dir($baseDir)) {
  if (!@mkdir($baseDir, 0755, true) && !is_dir($baseDir)) {
    $out(['ok'=>false,'error'=>'Gagal membuat folder uploads/geojson']);
  }
}

// === Nama file
$ts        = time();
$rand      = random_int(100000000, 999999999);
$fname     = "{$ts}_{$rand}_draw_gambar_tematik_{$tematik_id}.geojson";
$absPath   = $baseDir . '/' . $fname;
$relUrl    = $baseUrl . '/' . $fname;

// === Tulis file
$payload = json_encode($geo, JSON_UNESCAPED_UNICODE);
if (@file_put_contents($absPath, $payload) === false) {
  $out(['ok'=>false,'error'=>'Gagal menulis file .geojson']);
}
// Pastikan konten bisa diambil publik: curl -I harus 200 OK
// (server Apache kamu sudah di-set Content-Type application/geo+json)

// === Simpan DB
try {
  $conn->beginTransaction();
  // user_id opsional
  $userId = $_SESSION['user_id'] ?? ($_SESSION['user']['id'] ?? null);
  $uid = $userId ? (int)$userId : null;

  // Kolom area_m2 opsional: hitung kasar jika polygon
  $area_m2 = null;
  try {
    if (($geo['type'] ?? '') === 'FeatureCollection') {
      // hitung jumlah koordinat sebagai proxy (biar tidak nol), atau biarkan null
      $area_m2 = null;
    }
  } catch (Throwable $e) {}

  // Deteksi ada kolom geojson_url?
  $hasGeojsonUrl = false;
  try {
    $hasGeojsonUrl = (bool)$conn->query("SHOW COLUMNS FROM project_drawings LIKE 'geojson_url'")->fetch(PDO::FETCH_NUM);
  } catch(Throwable $e) {}

  if ($hasGeojsonUrl) {
    $sql = "INSERT INTO project_drawings (tematik_id, user_id, name, geojson, geojson_url, created_at, area_m2)
            VALUES (:tid, :uid, :name, :gj, :url, NOW(), :area)";
  } else {
    $sql = "INSERT INTO project_drawings (tematik_id, user_id, name, geojson, created_at, area_m2)
            VALUES (:tid, :uid, :name, :gj, NOW(), :area)";
  }
  $st = $conn->prepare($sql);
  $st->bindValue(':tid', $tematik_id, PDO::PARAM_INT);
  $st->bindValue(':uid', $uid, $uid===null? PDO::PARAM_NULL : PDO::PARAM_INT);
  $st->bindValue(':name', $name);
  $st->bindValue(':gj', $payload);
  if ($hasGeojsonUrl) $st->bindValue(':url', $relUrl);
  if ($area_m2 === null) $st->bindValue(':area', null, PDO::PARAM_NULL);
  else $st->bindValue(':area', $area_m2);
  $st->execute();

  $conn->commit();
} catch(Throwable $e) {
  if ($conn->inTransaction()) $conn->rollBack();
  // rollback file juga agar bersih?
  // @unlink($absPath);
  $out(['ok'=>false,'error'=>'Gagal menyimpan ke database: '.$e->getMessage()]);
}

// === Sukses → redirect kembali ke view
$out(['ok'=>true, 'view_url'=>"/user/projects/tematik_view.php?id={$tematik_id}"]);
