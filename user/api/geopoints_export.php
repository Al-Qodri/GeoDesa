<?php
declare(strict_types=1);
/**
 * GET /user/api/geopoints_export.php?kategori=&q=
 * Download: application/geo+json (attachment)
 */
require_once __DIR__ . '/../../includes/config.php';

$ymd = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Ymd_His');
header('Content-Type: application/geo+json; charset=utf-8');
header("Content-Disposition: attachment; filename=\"geopoints_{$ymd}.geojson\"");

try{
  $db = $conn ?? $pdo ?? null;
  if (!($db instanceof PDO)) { echo '{"type":"FeatureCollection","features":[]}'; exit; }

  $db->exec("CREATE TABLE IF NOT EXISTS geopoint (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    desa_id INT UNSIGNED NULL,
    nama VARCHAR(150) NOT NULL,
    kategori VARCHAR(50) NULL,
    lat DECIMAL(10,7) NOT NULL,
    lng DECIMAL(10,7) NOT NULL,
    metadata JSON NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY (desa_id), KEY (kategori), KEY idx_lat_lng (lat, lng)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

  $kategori = trim((string)($_GET['kategori'] ?? ''));
  $qtext    = trim((string)($_GET['q'] ?? ''));

  $conds=[]; $args=[];
  if ($kategori !== '') { $conds[] = "kategori = ?"; $args[] = $kategori; }
  if ($qtext   !== '') { $conds[] = "nama LIKE ?";   $args[] = "%{$qtext}%"; }
  $where = $conds ? ('WHERE '.implode(' AND ', $conds)) : '';
  $sql = "SELECT id,nama,kategori,lat,lng,metadata FROM geopoint {$where} ORDER BY id DESC";
  $st  = $db->prepare($sql); $st->execute($args);

  $first = true;
  echo '{"type":"FeatureCollection","features":[';
  while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
    $props = [
      'id'=>(int)$r['id'],
      'nama'=>(string)$r['nama'],
      'kategori'=>$r['kategori'],
    ];
    $meta = json_decode((string)$r['metadata'], true);
    if (is_array($meta)) $props = array_merge($props, $meta);

    $feat = [
      'type'=>'Feature',
      'properties'=>$props,
      'geometry'=>['type'=>'Point','coordinates'=>[(float)$r['lng'], (float)$r['lat']]]
    ];
    if (!$first) echo ','; $first=false;
    echo json_encode($feat, JSON_UNESCAPED_UNICODE);
  }
  echo ']}';
} catch(Throwable $e){
  echo '{"type":"FeatureCollection","features":[]}';
}
