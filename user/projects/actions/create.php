<?php
declare(strict_types=1);
error_reporting(E_ALL); ini_set('display_errors','0');

/* === SOP CSRF: paling awal === */
require_once __DIR__ . '/../../../includes/csrf.php';
csrf_validate_or_die();

/* === Dependensi umum === */
require_once __DIR__ . '/../../../includes/config.php';
require_once __DIR__ . '/../../../includes/constants.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();

/* === DB bootstrap ($conn: PDO) === */
if (!isset($conn) || !($conn instanceof PDO)) {
  foreach (['conn','pdo','db','dbConn'] as $alt) {
    if (isset($$alt) && $$alt instanceof PDO) { $conn = $$alt; break; }
  }
}
if (!isset($conn) || !($conn instanceof PDO)) {
  error_log('[create.php] DB not available');
  http_response_code(500);
  exit('DB not available');
}

/* === Helper log ringkas === */
function dbg($msg){ @file_put_contents('/tmp/citradesa_debug.log',
  '['.date('c')."] create.php: ".$msg."\n", FILE_APPEND); }

/* === Guard login === */
$userId = $_SESSION['user_id'] ?? ($_SESSION['user']['id'] ?? null);
if (!$userId) {
  header('Location: /login.php?next=' . urlencode('/user/projects/tematik_new.php'));
  exit;
}

/* === Ambil input === */
$title       = trim((string)($_POST['title'] ?? ''));
$layerIdRaw  = trim((string)($_POST['layer_id'] ?? ''));
$layer_id    = ($layerIdRaw === '' ? null : (int)$layerIdRaw);         // opsional
$attribute   = trim((string)($_POST['attribute'] ?? ''));              // opsional
$method      = in_array(($_POST['method'] ?? 'quantile'), ['unique','quantile'], true) ? $_POST['method'] : 'quantile';
$classes     = max(2, min(9, (int)($_POST['classes'] ?? 5)));
$is_public   = isset($_POST['is_public']) ? 1 : 0;

if ($title === '') {
  $_SESSION['errors'] = ['Judul wajib diisi.'];
  header('Location: /user/projects/tematik_new.php');
  exit;
}

/* === Validasi kepemilikan layer (kalau dipilih) === */
if ($layer_id !== null) {
  try {
    $hasUploadedBy = (bool)$conn->query("SHOW COLUMNS FROM layer_geojson LIKE 'uploaded_by'")->fetch(PDO::FETCH_NUM);
    if ($hasUploadedBy) {
      $st = $conn->prepare("SELECT COUNT(*) FROM layer_geojson WHERE id=:id AND uploaded_by=:uid");
      $st->execute([':id'=>$layer_id, ':uid'=>$userId]);
    } else {
      $st = $conn->prepare("SELECT COUNT(*) FROM layer_geojson WHERE id=:id");
      $st->execute([':id'=>$layer_id]);
    }
    if ((int)$st->fetchColumn() === 0) {
      $_SESSION['errors'] = ['Layer tidak ditemukan / bukan milik kamu.'];
      header('Location: /user/projects/tematik_new.php');
      exit;
    }
  } catch(Throwable $e) {
    dbg('layer validate error: '.$e->getMessage());
    $_SESSION['errors'] = ['Gagal memvalidasi layer.'];
    header('Location: /user/projects/tematik_new.php');
    exit;
  }
}

/* === Ambil daftar kolom yg tersedia di tematik_maps (insert dinamis) === */
try {
  $colStmt = $conn->prepare("
    SELECT COLUMN_NAME
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tematik_maps'
  ");
  $colStmt->execute();
  $colsAvail = array_map(static fn($r)=>$r[0], $colStmt->fetchAll(PDO::FETCH_NUM));
  $has = array_flip($colsAvail); // cek cepat: isset($has['nama_kolom'])

  // Minimal kolom yang kita butuhkan:
  $insCols = [];
  $params  = [];

  // user_id (wajib)
  if (isset($has['user_id'])) {
    $insCols[] = 'user_id';
    $params[':user_id'] = (int)$userId;
  }

  // layer_id (opsional, boleh NULL, kalau kolomnya ada)
  if (isset($has['layer_id'])) {
    $insCols[] = 'layer_id';
    $params[':layer_id'] = ($layer_id === null) ? null : (int)$layer_id;
  }

  // title (wajib secara fitur)
  if (isset($has['title'])) {
    $insCols[] = 'title';
    $params[':title'] = $title;
  }

  // attribute (opsional; kalau kolom ada tapi kosong, pakai "")
  if (isset($has['attribute'])) {
    $insCols[] = 'attribute';
    $params[':attribute'] = $attribute; // boleh kosong
  }

  // method (opsional)
  if (isset($has['method'])) {
    $insCols[] = 'method';
    $params[':method'] = $method;
  }

  // classes (opsional)
  if (isset($has['classes'])) {
    $insCols[] = 'classes';
    $params[':classes'] = (int)$classes;
  }

  // is_public (opsional)
  if (isset($has['is_public'])) {
    $insCols[] = 'is_public';
    $params[':is_public'] = (int)$is_public;
  }

  // sanity check minimal:
  if (empty($insCols)) {
    dbg('No known columns to insert into tematik_maps. Available='.implode(',', $colsAvail));
    $_SESSION['errors'] = ['Struktur tabel tematik_maps tidak sesuai (tidak ada kolom yang cocok).'];
    header('Location: /user/projects/tematik_new.php');
    exit;
  }

  // susun SQL
  $ph = [];
  foreach ($insCols as $c) { $ph[] = ':'.str_replace('_','',$c).($c==='user_id' ? '' : ($c==='layer_id'?'':'')).''; }
  // tapi di atas kita pakai key ':user_id', ':layer_id', ':title', ':attribute', ':method', ':classes', ':is_public'
  // agar konsisten, bangun mapping manual:
  $col2param = [
    'user_id'   => ':user_id',
    'layer_id'  => ':layer_id',
    'title'     => ':title',
    'attribute' => ':attribute',
    'method'    => ':method',
    'classes'   => ':classes',
    'is_public' => ':is_public',
  ];
  $placeholders = [];
  foreach ($insCols as $c) { $placeholders[] = $col2param[$c]; }

  $sql = "INSERT INTO tematik_maps (".implode(',', $insCols).") VALUES (".implode(',', $placeholders).")";
  $stmt = $conn->prepare($sql);

  // bind
  foreach ($params as $k => $v) {
    if ($k === ':layer_id' && $v === null) $stmt->bindValue($k, null, PDO::PARAM_NULL);
    elseif ($k === ':user_id' || $k === ':classes' || $k === ':is_public') $stmt->bindValue($k, (int)$v, PDO::PARAM_INT);
    else $stmt->bindValue($k, $v);
  }

  $stmt->execute();
  $id = (int)$conn->lastInsertId();

  $_SESSION['flash'] = 'Peta tematik berhasil dibuat.';
  header('Location: /user/projects/tematik_view.php?id=' . $id);
  exit;

} catch (Throwable $e) {
  dbg('insert error: '.$e->getMessage().' | POST='.json_encode($_POST));
  $_SESSION['errors'] = ['Gagal menyimpan konfigurasi peta tematik.'];
  header('Location: /user/projects/tematik_new.php');
  exit;
}
