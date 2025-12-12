<?php
declare(strict_types=1);
error_reporting(E_ALL); ini_set('display_errors','0');

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Access-Control-Allow-Origin: *'); // biar bisa di-embed dari mana saja

require_once __DIR__ . '/../../includes/config.php';

function outFC(array $feats = []): void {
  echo json_encode(['type'=>'FeatureCollection','features'=>$feats], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
  exit;
}

if (!isset($conn) || !($conn instanceof PDO)) {
  http_response_code(500); outFC(); // DB tidak siap → kosongkan agar halaman tetap hidup
}

$id = isset($_GET['id']) && ctype_digit((string)$_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) { http_response_code(400); outFC(); }

/* ===== Util: gabung berbagai bentuk GeoJSON jadi Feature ===== */
function _stamp_and_push(array &$features, array $f, string $src): void {
  $p = isset($f['properties']) && is_array($f['properties']) ? $f['properties'] : [];
  if (!isset($p['_src'])) $p['_src'] = $src;
  $f['properties'] = $p;
  $features[] = $f;
}
function pushGeo(&$features, $obj, string $src): void {
  if (!is_array($obj) || !isset($obj['type'])) return;
  $t = $obj['type'];
  if ($t === 'FeatureCollection' && !empty($obj['features']) && is_array($obj['features'])) {
    foreach ($obj['features'] as $f) {
      if (is_array($f)) _stamp_and_push($features, $f, $src);
    }
  } elseif ($t === 'Feature') {
    _stamp_and_push($features, $obj, $src);
  } else { // Geometry
    _stamp_and_push($features, ['type'=>'Feature','properties'=>['_src'=>$src],'geometry'=>$obj], $src);
  }
}
function loadFileGeojson(?string $filename): ?array {
  if (!$filename) return null;
  $cands = [
    __DIR__ . '/../../uploads/' . $filename,
    __DIR__ . '/../../uploads/geojson/' . $filename,
    __DIR__ . '/../../data/geojson/' . $filename,
  ];
  foreach ($cands as $fs) {
    if (is_file($fs)) {
      $txt = @file_get_contents($fs);
      if ($txt !== false) {
        $j = json_decode($txt, true);
        if (is_array($j) && isset($j['type'])) return $j;
      }
    }
  }
  return null;
}

/* ===== Ambil metadata tematik + layer terkait ===== */
$sql = 'SELECT tm.id, tm.user_id, tm.is_public, tm.layer_id, tm.title,
               lg.filename AS layer_file,
               ' . // kolom geojson opsional
               '(SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = "layer_geojson" AND COLUMN_NAME = "geojson") AS has_geo_col
        FROM tematik_maps tm
        LEFT JOIN layer_geojson lg ON lg.id = tm.layer_id
        WHERE tm.id = :id
        LIMIT 1';
$st = $conn->prepare($sql);
$st->execute([':id'=>$id]);
$meta = $st->fetch(PDO::FETCH_ASSOC) ?: null;

if (!$meta) { http_response_code(404); outFC(); }
if ((int)($meta['is_public'] ?? 0) !== 1) { http_response_code(403); outFC(); }

$features = [];

/* ===== Sumber 1: Layer GeoJSON (jika ada) ===== */
if (!empty($meta['layer_id'])) {
  $layerGeo = null;

  // jika tabel punya kolom geojson, ambil dari DB
  try {
    if ((int)$meta['has_geo_col'] === 1) {
      $g = $conn->prepare('SELECT geojson FROM layer_geojson WHERE id=:id LIMIT 1');
      $g->execute([':id'=>(int)$meta['layer_id']]);
      $txt = (string)$g->fetchColumn();
      if ($txt !== '') {
        $tmp = json_decode($txt, true);
        if (is_array($tmp) && isset($tmp['type'])) $layerGeo = $tmp;
      }
    }
  } catch (Throwable $e) { /* ignore */ }

  // fallback: baca dari file fisik
  if ($layerGeo === null && !empty($meta['layer_file'])) {
    $layerGeo = loadFileGeojson((string)$meta['layer_file']);
  }

  if (is_array($layerGeo)) {
    pushGeo($features, $layerGeo, 'layer');
  }
}

/* ===== Sumber 2: Gambar kanvas (project_drawings) ===== */
try {
  $dr = $conn->prepare('SELECT id, geojson FROM project_drawings WHERE tematik_id = :tid ORDER BY id ASC');
  $dr->execute([':tid'=>$id]);
  while ($r = $dr->fetch(PDO::FETCH_ASSOC)) {
    $tmp = json_decode((string)$r['geojson'], true);
    if (is_array($tmp) && isset($tmp['type'])) {
      // beri identitas id gambar
      if ($tmp['type'] === 'FeatureCollection' && !empty($tmp['features'])) {
        foreach ($tmp['features'] as &$f) {
          if (!isset($f['properties']) || !is_array($f['properties'])) $f['properties'] = [];
          $f['properties']['_drawId'] = (int)$r['id'];
        }
      } elseif ($tmp['type'] === 'Feature') {
        if (!isset($tmp['properties']) || !is_array($tmp['properties'])) $tmp['properties'] = [];
        $tmp['properties']['_drawId'] = (int)$r['id'];
      }
      pushGeo($features, $tmp, 'draw');
    }
  }
} catch (Throwable $e) { /* ignore */ }

/* ===== Output ===== */
outFC($features);
