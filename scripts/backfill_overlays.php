<?php
declare(strict_types=1);

/**
 * Backfill overlay_layer_ids (JSON array) -> tematik_map_layers (role='overlay')
 * Aman diulang (idempotent-ish) karena tidak pakai UNIQUE; jalankan sekali sudah cukup.
 */

// ==== Debug ringan (khusus skrip ini) ====
error_reporting(E_ALL);
ini_set('display_errors', '1');
header('Content-Type: text/plain; charset=UTF-8');

function out($msg){ echo $msg . "\n"; flush(); }

// ==== Require config (perhatikan struktur folder) ====
$conf = __DIR__ . '/../includes/config.php';
if (!is_file($conf)) {
  http_response_code(200);
  out("ERROR: config.php tidak ditemukan di $conf");
  exit;
}
require $conf;

// Normalisasi koneksi
if (!isset($conn) && isset($pdo) && $pdo instanceof PDO) { $conn = $pdo; }
if (!isset($conn) || !($conn instanceof PDO)) {
  http_response_code(200);
  out("ERROR: PDO \$conn tidak tersedia dari config.php");
  exit;
}
$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// ==== Cek apakah kolom overlay_layer_ids ada di tematik_maps ====
try {
  $stmt = $conn->query("SHOW COLUMNS FROM tematik_maps LIKE 'overlay_layer_ids'");
  $colExists = (bool) ($stmt && $stmt->fetch(PDO::FETCH_NUM));
} catch (Throwable $e) {
  $colExists = false;
}
if (!$colExists) {
  http_response_code(200);
  out("SKIP: Kolom tematik_maps.overlay_layer_ids tidak ada. Tidak ada yang perlu di-backfill.");
  exit;
}

// ==== Ambil baris yang punya JSON overlay !== NULL/'' ====
try {
  $rows = $conn->query("
    SELECT id, overlay_layer_ids
    FROM tematik_maps
    WHERE overlay_layer_ids IS NOT NULL AND overlay_layer_ids <> ''
  ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
  http_response_code(200);
  out("ERROR: Gagal SELECT dari tematik_maps: " . $e->getMessage());
  exit;
}

if (!$rows) {
  http_response_code(200);
  out("OK: Tidak ada baris overlay untuk di-backfill (0 baris).");
  exit;
}

// ==== Siapkan insert ====
$ins = $conn->prepare("
  INSERT INTO tematik_map_layers (tematik_id, layer_id, role, order_index)
  VALUES (:tid, :lid, 'overlay', :ord)
");

$total = 0; $rowNo = 0;

try {
  $conn->beginTransaction();
  foreach ($rows as $r) {
    $rowNo++;
    $tid = (int)$r['id'];
    $json = (string)$r['overlay_layer_ids'];
    $arr = json_decode($json, true);

    if (!is_array($arr) || !$arr) {
      out("LEWAT: tematik_id=$tid (JSON kosong/invalid)");
      continue;
    }

    // rapikan & filter angka valid
    $arr = array_values(array_unique(array_map('intval', $arr)));
    $arr = array_values(array_filter($arr, fn($v) => $v > 0));

    if (!$arr) {
      out("LEWAT: tematik_id=$tid (list overlay kosong setelah normalisasi)");
      continue;
    }

    $ord = 10;
    foreach ($arr as $lid) {
      $ins->execute([
        ':tid' => $tid,
        ':lid' => $lid,
        ':ord' => $ord++,
      ]);
      $total++;
    }
  }
  $conn->commit();
} catch (Throwable $e) {
  if ($conn->inTransaction()) $conn->rollBack();
  http_response_code(200);
  out("ERROR: Insert overlay gagal pada row#$rowNo — " . $e->getMessage());
  exit;
}

http_response_code(200);
out("SUKSES: Overlay inserted = $total");
