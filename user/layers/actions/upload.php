<?php
declare(strict_types=1);
error_reporting(E_ALL); ini_set('display_errors','0');

// 1) Cookie & session setup
require_once __DIR__ . '/../../../includes/config.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();

// 2) CSRF – VALIDASI PALING AWAL
require_once __DIR__ . '/../../../includes/csrf.php';
csrf_validate_or_die();

// 3) Dependensi lain
require_once __DIR__ . '/../../../includes/constants.php';
require_once __DIR__ . '/../../includes/auth.php';

if (!isset($conn) && isset($pdo) && $pdo instanceof PDO) { $conn = $pdo; }
$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

function log_upload_debug(string $msg): void {
  @file_put_contents(sys_get_temp_dir() . '/upload_debug.log', '['.date('c').'] '.$msg.PHP_EOL, FILE_APPEND);
}

$userId = $_SESSION['user_id'] ?? ($_SESSION['user']['id'] ?? null);
if (!$userId) {
  header('Location: /login.php?next=' . urlencode('/user/layers/upload.php')); exit;
}

$errors = [];

// Validasi file
if (!isset($_FILES['file']) || !is_array($_FILES['file']) || ($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
  $errors[] = 'File GeoJSON wajib diupload.';
}

$name     = trim((string)($_POST['name'] ?? ''));
$origName = (string)($_FILES['file']['name'] ?? '');
$tmpPath  = (string)($_FILES['file']['tmp_name'] ?? '');
$size     = (int)($_FILES['file']['size'] ?? 0);

// Batas 50MB
$maxBytes = 50 * 1024 * 1024;
if ($size > $maxBytes) $errors[] = 'Ukuran file terlalu besar (maks 50MB).';

// Ekstensi
$ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
if (!in_array($ext, ['geojson','json'], true)) {
  $errors[] = 'Format file harus .geojson atau .json.';
}

// Siapkan folder simpan
$targetDir = __DIR__ . '/../../../uploads/geojson/';
if (!$errors && !is_dir($targetDir)) {
  if (!mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
    $errors[] = 'Gagal membuat folder penyimpanan.';
  }
}

if ($errors) {
  $_SESSION['errors'] = $errors;
  header('Location: /user/layers/upload.php'); exit;
}

// Pindahkan file
$base  = preg_replace('/[^A-Za-z0-9_.-]/', '_', basename($origName));
$final = time() . '_' . $base;
$dest  = $targetDir . $final;

if (!move_uploaded_file($tmpPath, $dest)) {
  $_SESSION['errors'] = ['Gagal memindahkan file yang diupload.'];
  header('Location: /user/layers/upload.php'); exit;
}

// === INSERT DINAMIS ke layer_geojson ===
// Deteksi kolom yang ada
$hasUploadedBy = false;
$hasSizeBytes  = false;

try {
  $col = $conn->query("SHOW COLUMNS FROM layer_geojson LIKE 'uploaded_by'");
  $hasUploadedBy = (bool)($col && $col->fetch(PDO::FETCH_NUM));
} catch (Throwable $e) {}

try {
  $col = $conn->query("SHOW COLUMNS FROM layer_geojson LIKE 'size_bytes'");
  $hasSizeBytes = (bool)($col && $col->fetch(PDO::FETCH_NUM));
} catch (Throwable $e) {}

try {
  // Susun kolom & binding sesuai yang tersedia
  $cols = ['name','filename'];
  $vals = [':n', ':f'];

  if ($hasSizeBytes) { $cols[] = 'size_bytes'; $vals[] = ':s'; }
  if ($hasUploadedBy) { $cols[] = 'uploaded_by'; $vals[] = ':uid'; }

  $sql = "INSERT INTO layer_geojson (".implode(',', $cols).") VALUES (".implode(',', $vals).")";
  $stmt = $conn->prepare($sql);

  $stmt->bindValue(':n', $name !== '' ? $name : $base);
  $stmt->bindValue(':f', $final);
  if ($hasSizeBytes)  $stmt->bindValue(':s', $size, PDO::PARAM_INT);
  if ($hasUploadedBy) $stmt->bindValue(':uid', (int)$userId, PDO::PARAM_INT);

  $stmt->execute();
  $layerId = (int)$conn->lastInsertId();

  $_SESSION['flash'] = 'Layer berhasil diupload.';

  $next = ($_POST['next'] ?? 'layers') === 'tematik'
    ? '/user/projects/tematik_new.php?layer_id=' . $layerId
    : '/user/layers/index.php';

  header('Location: ' . $next); exit;

} catch (Throwable $e) {
  // Log teknis & pesan ramah di UI
  log_upload_debug('INSERT layer_geojson failed: '.$e->getMessage().' | SQL='.$sql);
  @unlink($dest);

  $_SESSION['errors'] = ['Gagal menyimpan metadata layer ke database.'];
  header('Location: /user/layers/upload.php'); exit;
}
