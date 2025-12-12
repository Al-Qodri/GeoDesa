<?php
declare(strict_types=1);
/**
 * GET /user/api/geopoints.php
 * Output: FeatureCollection dari tabel geopoint
 * Query opsional:
 *   - ?kategori=Sekolah
 *   - ?q=nama bebas (LIKE)
 *   - ?limit=1000  (default 1000, max 5000)
 */
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../includes/config.php';

try{
  $db = $conn ?? $pdo ?? null;
  if (!($db instanceof PDO)) { echo json_encode(['type'=>'FeatureCollection','features'=>[]]); exit; }

  // ensure table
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
  $limit    = (int)($_GET['limit'] ?? 1000);
  if ($limit <= 0) $limit = 1000; if ($limit > 5000) $limit = 5000;

  $conds=[]; $args=[];
  if ($kategori !== '') { $conds[] = "kategori = ?"; $args[] = $kategori; }
  if ($qtext   !== '') { $conds[] = "nama LIKE ?";   $args[] = "%{$qtext}%"; }
  $where = $conds ? ('WHERE '.implode(' AND ', $conds)) : '';
  $sql = "SELECT id,nama,kategori,lat,lng,metadata FROM geopoint {$where} ORDER BY id DESC LIMIT {$limit}";
  $st = $db->prepare($sql); $st->execute($args);

  $features=[];
  while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
    $props = [
      'id'=>(int)$r['id'],
      'nama'=>(string)$r['nama'],
      'kategori'=>$r['kategori'],
    ];
    $meta = json_decode((string)$r['metadata'], true);
    if (is_array($meta)) $props = array_merge($props, $meta);

    $features[] = [
      'type'=>'Feature',
      'properties'=>$props,
      'geometry'=>['type'=>'Point','coordinates'=>[(float)$r['lng'], (float)$r['lat']]]
    ];
  }
  echo json_encode(['type'=>'FeatureCollection','features'=>$features], JSON_UNESCAPED_UNICODE);
} catch(Throwable $e){
  http_response_code(500);
  echo json_encode(['type'=>'FeatureCollection','features'=>[]]);
}
