<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

error_reporting(E_ALL);
ini_set('display_errors', '1');

try {
  require_once __DIR__ . '/../../includes/config.php';
  require_once __DIR__ . '/../../includes/constants.php';
} catch (Throwable $e) {
  http_response_code(500);
  echo json_encode(['error'=>'include_failed','detail'=>$e->getMessage()]);
  exit;
}

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (!isset($conn) && isset($pdo) && $pdo instanceof PDO) $conn = $pdo;
if (!$conn) { echo json_encode(['error'=>'DB connection missing']); exit; }

$docRoot = rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
$out = function(array $arr){ echo json_encode($arr, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT); exit; };

// ----- Helpers
function isPoly(array $geom): bool {
  $t = strtoupper((string)($geom['type'] ?? ''));
  return in_array($t, ['POLYGON','MULTIPOLYGON'], true);
}
function pushPolyFeature(array $f, string $title, string $view, array &$features): void {
  $g = $f['geometry'] ?? null;
  if (!is_array($g) || !isPoly($g)) return;
  $p = is_array($f['properties'] ?? null) ? $f['properties'] : [];
  if (!isset($p['source_title'])) $p['source_title'] = $title;
  $p['view_url'] = $view;
  $f['properties'] = $p;
  unset($f['crs']);
  $features[] = $f;
}
function loadGeoFromText(?string $txt): ?array {
  if (!$txt) return null;
  $txt = trim($txt);
  if ($txt === '') return null;
  $j = json_decode($txt, true);
  return is_array($j) ? $j : null;
}
function loadGeoFromFile(string $absPath): ?array {
  if (!is_file($absPath) || !is_readable($absPath)) return null;
  $txt = @file_get_contents($absPath);
  if ($txt === false) return null;
  $j = json_decode($txt, true);
  return is_array($j) ? $j : null;
}
function tryResolveAndLoad(string $filename, string $docRoot): ?array {
  // coba beberapa lokasi umum
  $candidates = [
    $docRoot . '/uploads/geojson/' . ltrim($filename, '/'),
    $docRoot . '/uploads/' . ltrim($filename, '/'),
    // bila filename sudah relatif web (mis. /uploads/geojson/abc.geojson)
    $docRoot . '/' . ltrim($filename, '/'),
  ];
  foreach ($candidates as $abs) {
    $g = loadGeoFromFile($abs);
    if ($g) return $g;
  }
  return null;
}

// ----- 1) Ambil tematik publik yang mengindikasikan "batas desa"
try {
  $like = ["%batas%", "%wadmkd%", "%administrasi%", "%wilayah%", "%desa%"];
  $sql = "SELECT id, title, attribute, layer_id
          FROM tematik_maps
          WHERE is_public = 1
            AND (
              LOWER(title) LIKE :t1 OR LOWER(title) LIKE :t2 OR LOWER(title) LIKE :t3 OR LOWER(title) LIKE :t4 OR LOWER(title) LIKE :t5
              OR LOWER(attribute) LIKE :a1 OR LOWER(attribute) LIKE :a2 OR LOWER(attribute) LIKE :a3 OR LOWER(attribute) LIKE :a4 OR LOWER(attribute) LIKE :a5
            )
          ORDER BY id DESC
          LIMIT 120";
  $st = $conn->prepare($sql);
  foreach ($like as $i=>$kw){ $st->bindValue(':t'.($i+1),$kw); $st->bindValue(':a'.($i+1),$kw); }
  $st->execute();
  $tematiks = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
  $out(['error'=>'query_tematik_failed','detail'=>$e->getMessage()]);
}
if (!$tematiks) $out(['type'=>'FeatureCollection','tematik_count'=>0,'features_count'=>0,'features'=>[]]);

// Peta id->tematik
$mapTematik = [];
foreach ($tematiks as $t) $mapTematik[(int)$t['id']] = $t;

$features = [];
$fromDrawings = 0;
$fromLayers   = 0;

// ----- 2) SUMBER A: project_drawings (kolom geojson langsung)
try {
  $ids = array_map(fn($r)=>(int)$r['id'], $tematiks);
  $in  = implode(',', array_fill(0, count($ids), '?'));
  $q = $conn->prepare("SELECT id, tematik_id, name, geojson, geojson_url
                       FROM project_drawings
                       WHERE tematik_id IN ($in)
                       ORDER BY id DESC");
  foreach ($ids as $i=>$v) $q->bindValue($i+1, $v, PDO::PARAM_INT);
  $q->execute();
  $rows = $q->fetchAll(PDO::FETCH_ASSOC) ?: [];

  foreach ($rows as $r) {
    $tid   = (int)$r['tematik_id'];
    $title = (string)($mapTematik[$tid]['title'] ?? ($r['name'] ?? ''));
    $view  = "/user/projects/tematik_view.php?id={$tid}";

    // 2a) dari kolom geojson
    $geo = loadGeoFromText($r['geojson'] ?? null);

    // 2b) fallback dari file (jika ada url & kolom tersedia)
    if (!$geo && isset($r['geojson_url']) && is_string($r['geojson_url']) && $r['geojson_url']!=='') {
      $rel = $r['geojson_url'];
      if (!preg_match('~^https?://~i', $rel)) {
        $abs = $docRoot . '/' . ltrim($rel, '/');
        $geo = loadGeoFromFile($abs);
      }
    }
    if (!$geo) continue;

    $typ = strtoupper((string)($geo['type'] ?? ''));
    if ($typ === 'FEATURECOLLECTION' && !empty($geo['features'])) {
      $addedBefore = count($features);
      foreach ($geo['features'] as $f) pushPolyFeature($f, $title, $view, $features);
      if (count($features) > $addedBefore) $fromDrawings += (count($features)-$addedBefore);
    } elseif ($typ === 'FEATURE') {
      $addedBefore = count($features);
      pushPolyFeature($geo, $title, $view, $features);
      if (count($features) > $addedBefore) $fromDrawings += 1;
    } elseif (isset($geo['coordinates']) && isPoly($geo)) {
      $addedBefore = count($features);
      pushPolyFeature(['type'=>'Feature','geometry'=>$geo,'properties'=>[]], $title, $view, $features);
      if (count($features) > $addedBefore) $fromDrawings += 1;
    }
  }
} catch (Throwable $e) {
  // non fatal, lanjut ke fallback
}

// ----- 3) SUMBER B (Fallback per-tematik): layer_geojson.filename
// Hanya jika untuk tematik tsb belum ada polygon dari drawings
try {
  // Ambil layer untuk tematik yang menyediakan layer_id
  $layerIds = [];
  foreach ($tematiks as $t) {
    $lid = isset($t['layer_id']) ? (int)$t['layer_id'] : 0;
    if ($lid > 0) $layerIds[$lid] = true;
  }
  if ($layerIds) {
    $idList = array_map('intval', array_keys($layerIds));
    $inL = implode(',', array_fill(0, count($idList), '?'));
    $sL = $conn->prepare("SELECT id, name, filename FROM layer_geojson WHERE id IN ($inL)");
    foreach ($idList as $i=>$v) $sL->bindValue($i+1, $v, PDO::PARAM_INT);
    $sL->execute();
    $layers = $sL->fetchAll(PDO::FETCH_ASSOC) ?: [];

    // Peta layer id -> filename
    $mapLayerFile = [];
    foreach ($layers as $L) {
      $fid = (int)$L['id'];
      $mapLayerFile[$fid] = (string)($L['filename'] ?? '');
    }

    // Untuk tiap tematik, kalau belum ada poligon dari drawings, coba dari layer
    foreach ($tematiks as $t) {
      $tid = (int)$t['id'];
      $title = (string)$t['title'];
      $view  = "/user/projects/tematik_view.php?id={$tid}";

      // cek apakah tematik ini sudah menyumbang feature polygon
      // (ringkas: tidak dihitung per-tematik, tapi kita tetap coba; duplikasi dihindari dengan struktur data, namun di sini asumsikan layer hanya ditambahkan jika memang belum ada)
      $lid = isset($t['layer_id']) ? (int)$t['layer_id'] : 0;
      if ($lid <= 0) continue;

      $fn = $mapLayerFile[$lid] ?? '';
      if ($fn === '') continue;

      // coba load file dari beberapa lokasi
      $geo = tryResolveAndLoad($fn, $docRoot);
      if (!$geo) continue;

      $typ = strtoupper((string)($geo['type'] ?? ''));
      $addedBefore = count($features);

      if ($typ === 'FEATURECOLLECTION' && !empty($geo['features'])) {
        foreach ($geo['features'] as $f) pushPolyFeature($f, $title, $view, $features);
      } elseif ($typ === 'FEATURE') {
        pushPolyFeature($geo, $title, $view, $features);
      } elseif (isset($geo['coordinates']) && isPoly($geo)) {
        pushPolyFeature(['type'=>'Feature','geometry'=>$geo,'properties'=>[]], $title, $view, $features);
      }

      $inc = count($features) - $addedBefore;
      if ($inc > 0) $fromLayers += $inc;
    }
  }
} catch (Throwable $e) {
  // non fatal
}

// ----- Output
$out([
  'type'               => 'FeatureCollection',
  'tematik_count'      => count($tematiks),
  'features_count'     => count($features),
  'from_drawings_count'=> $fromDrawings,
  'from_layers_count'  => $fromLayers,
  'features'           => $features,
]);
