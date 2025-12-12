<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/constants.php';
if (!isset($conn) && isset($pdo) && $pdo instanceof PDO) { $conn = $pdo; }

$allowed = ['batas_desa','fasilitas','sawah','kebun','hutan','lainnya'];
$cat = isset($_GET['cat']) ? (string)$_GET['cat'] : 'batas_desa';
if (!in_array($cat, $allowed, true)) {
  http_response_code(400);
  echo json_encode(['type'=>'FeatureCollection','features'=>[]]);
  exit;
}

/* Helpers */
function resolve_docroot(): string {
  $docroot = rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
  if ($docroot !== '' && is_dir($docroot)) return $docroot;
  $fallback = realpath(__DIR__ . '/../../..');
  if ($fallback && is_dir($fallback)) {
    $pub = $fallback . '/public';
    return is_dir($pub) ? $pub : $fallback;
  }
  return getcwd() ?: '/';
}
function find_layer_file(string $filename, string $docroot): ?string {
  $filename = ltrim($filename, '/');
  $c = [
    $docroot . '/uploads/' . $filename,
    $docroot . '/uploads/geojson/' . $filename,
    $docroot . '/data/geojson/' . $filename,
    $docroot . '/' . $filename,
  ];
  foreach ($c as $p) { if (is_file($p) && is_readable($p)) return $p; }
  return null;
}
function to_fc($decoded) {
  if (!is_array($decoded)) return ['type'=>'FeatureCollection','features'=>[]];
  if (($decoded['type'] ?? '') === 'FeatureCollection' && !empty($decoded['features'])) return $decoded;
  if (($decoded['type'] ?? '') === 'Feature') return ['type'=>'FeatureCollection','features'=>[$decoded]];
  if (isset($decoded['type']) && is_string($decoded['type'])) return ['type'=>'FeatureCollection','features'=>[['type'=>'Feature','geometry'=>$decoded,'properties'=>[]]]];
  if (isset($decoded['features']) && is_array($decoded['features'])) return ['type'=>'FeatureCollection','features'=>$decoded['features']];
  return ['type'=>'FeatureCollection','features'=>[]];
}
function enrich(array $feat, array $meta): array {
  $p = $feat['properties'] ?? [];
  $p['__tematik_id'] = $meta['id'];
  $p['__title']      = $meta['title'];
  $p['__category']   = $meta['map_category'];
  // 👉 arahkan ke viewer publik (BUKAN halaman user)
  $p['view_url']     = '/public/maps/view.php?id=' . $meta['id'];
  $feat['properties'] = $p;
  return $feat;
}

/* Query tematik publik per kategori */
try {
  $sql = "
    SELECT tm.id, tm.title, tm.map_category, tm.layer_id,
           pd.geojson     AS draw_geojson,
           pd.geojson_url AS draw_geojson_url,
           lg.filename    AS layer_filename
    FROM tematik_maps tm
    LEFT JOIN (
      SELECT p1.*
      FROM project_drawings p1
      JOIN (SELECT tematik_id, MAX(id) AS max_id FROM project_drawings GROUP BY tematik_id) p2
        ON p1.tematik_id = p2.tematik_id AND p1.id = p2.max_id
    ) pd ON pd.tematik_id = tm.id
    LEFT JOIN layer_geojson lg ON lg.id = tm.layer_id
    WHERE tm.is_public = 1 AND tm.map_category = :cat
    ORDER BY tm.id DESC
    LIMIT 1000
  ";
  $st = $conn->prepare($sql);
  $st->bindValue(':cat', $cat, PDO::PARAM_STR);
  $st->execute();
  $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
  echo json_encode(['type'=>'FeatureCollection','features'=>[]]);
  exit;
}

$docroot = resolve_docroot();
$out = ['type'=>'FeatureCollection','features'=>[]];

foreach ($rows as $r) {
  $meta = [
    'id'           => (int)$r['id'],
    'title'        => (string)($r['title'] ?? 'Peta Tematik'),
    'map_category' => (string)($r['map_category'] ?? ''),
  ];
  $fc = null;

  // 1) Kanvas (project_drawings)
  if (!empty($r['draw_geojson'])) {
    $fc = to_fc(json_decode((string)$r['draw_geojson'], true));
  }

  // 2) Fallback: file layer
  if (!$fc || empty($fc['features'])) {
    $fname = (string)($r['layer_filename'] ?? '');
    if ($fname) {
      $path = find_layer_file($fname, $docroot);
      if ($path && ($raw = @file_get_contents($path)) !== false) {
        $fc = to_fc(json_decode($raw, true));
      }
    }
  }

  if (!$fc || empty($fc['features'])) continue;

  foreach ($fc['features'] as $f) {
    if (!is_array($f) || ($f['type'] ?? '') !== 'Feature' || empty($f['geometry'])) continue;
    $out['features'][] = enrich($f, $meta);
  }
}

echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
