<?php
declare(strict_types=1);

error_reporting(E_ALL); ini_set('display_errors','0');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/constants.php';
require_once __DIR__ . '/../includes/auth.php';

// fallback koneksi jika projek pakai $pdo
if (!isset($conn) && isset($pdo) && $pdo instanceof PDO) { $conn = $pdo; }

if (!isset($conn) || !($conn instanceof PDO)) {
  http_response_code(500); exit('DB not ready');
}

/* ===== Helpers ===== */
function hasTable(PDO $db, string $tbl): bool {
  try {
    // Lebih robust daripada SHOW TABLES LIKE (menghormati database aktif)
    $q = $db->query("SELECT DATABASE()"); $dbName = (string)$q->fetchColumn();
    $st = $db->prepare("
      SELECT 1
      FROM information_schema.TABLES
      WHERE TABLE_SCHEMA = :db AND TABLE_NAME = :t
      LIMIT 1
    ");
    $st->execute([':db'=>$dbName, ':t'=>$tbl]);
    return (bool)$st->fetchColumn();
  } catch (Throwable $e) {
    return false;
  }
}

function pick(array $row, array $candidates, $default = null) {
  foreach ($candidates as $c) if (array_key_exists($c, $row) && $row[$c] !== '' && $row[$c] !== null) return $row[$c];
  return $default;
}

/* ===== Deteksi tabel geopoint =====
   Prioritaskan tabel yang memang kamu buat: `geopoint`
   Jika tidak ada, cari alternatif umum. */
$candidates = ['geopoint','geopoints','geo_points','service_points','user_geopoints','points'];
$table = null;
foreach ($candidates as $t) { if (hasTable($conn, $t)) { $table = $t; break; } }

if (!$table) {
  http_response_code(500);
  exit('Tabel geopoint tidak ditemukan (pastikan sudah dibuat di DB aktif).');
}

/* ===== Ambil data =====
   Skema yang kamu buat:
   id, nama, kategori, lat, lng, metadata(JSON) */
$sql = "SELECT id, nama, kategori, lat, lng, metadata FROM {$table} ORDER BY id ASC";

try {
  $st = $conn->prepare($sql);
  $st->execute();
  $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
  http_response_code(500);
  exit('Query error: '.$e->getMessage());
}

/* ===== Bangun FeatureCollection ===== */
$features = [];
foreach ($rows as $r) {
  $lat = isset($r['lat']) ? (float)$r['lat'] : null;
  $lng = isset($r['lng']) ? (float)$r['lng'] : null;

  if (!is_finite($lat) || !is_finite($lng)) {
    // skip baris tanpa koordinat yang valid
    continue;
  }

  // properties dasar
  $props = [
    'id'       => $r['id'] ?? null,
    'nama'     => $r['nama'] ?? null,
    'kategori' => $r['kategori'] ?? null,
  ];

  // merge metadata JSON bila ada (tanpa menimpa kunci inti)
  if (!empty($r['metadata'])) {
    $extra = json_decode((string)$r['metadata'], true);
    if (is_array($extra)) {
      foreach ($extra as $k=>$v) {
        if (!array_key_exists($k, $props)) $props[$k] = $v;
      }
    }
  }

  $features[] = [
    'type'       => 'Feature',
    'properties' => $props,
    'geometry'   => [
      'type'        => 'Point',
      'coordinates' => [ (float)$lng, (float)$lat ]
    ]
  ];
}

$out = [
  'type'     => 'FeatureCollection',
  'features' => $features,
];

// Output GeoJSON download
$fname = 'geopoints-'.date('Ymd_His').'.geojson';
header('Content-Type: application/geo+json; charset=utf-8');
header('Content-Disposition: attachment; filename="'.$fname.'"');
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
