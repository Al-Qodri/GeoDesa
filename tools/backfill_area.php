<?php
declare(strict_types=1);

/**
 * /tools/backfill_area.php
 * Hitung & isi kolom area_m2 di project_drawings dari GeoJSON.
 *
 * Query params (opsional):
 * - limit: int (default 2000) — batasi jumlah baris yang diproses
 * - tematik_id: int — hanya proses untuk peta tertentu
 * - recalc=1 — paksa hitung ulang walaupun area_m2 sudah terisi
 * - dry=1 — tidak update DB, hanya tampilkan hasil kalkulasi (untuk uji)
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/../includes/config.php';

// --- Ambil PDO ($conn / $pdo) ---
/** @var PDO|null $conn */
if (!isset($conn) || !($conn instanceof PDO)) {
  if (isset($pdo) && $pdo instanceof PDO) {
    $conn = $pdo;
  }
}
if (!isset($conn) || !($conn instanceof PDO)) {
  http_response_code(500);
  exit("DB not ready: PDO connection missing.\n");
}

// --- Helper kecil ---
function json_try_decode(string $s) {
  $j = json_decode($s, true);
  return (json_last_error() === JSON_ERROR_NONE) ? $j : null;
}
function is_assoc($arr): bool { return is_array($arr) && array_keys($arr) !== range(0, count($arr)-1); }

// Proyeksi lon/lat (deg) -> Web Mercator meters
function lonlat_to_merc(float $lon, float $lat): array {
  $R = 6378137.0;
  $x = $R * deg2rad($lon);
  $y = $R * log(tan(M_PI/4.0 + deg2rad($lat)/2.0));
  // Clamp untuk lat ekstrem
  if (!is_finite($y)) { $y = $R * ( ($lat>0)?  math_log_tan(89.5) : -math_log_tan(89.5) ); }
  return [$x, $y];
}
function math_log_tan(float $latDeg): float {
  return log( tan(M_PI/4.0 + deg2rad($latDeg)/2.0) );
}

// Shoelace area (m^2) untuk satu ring (array koordinat [lng,lat])
function ring_area_m2(array $ring): float {
  $n = count($ring);
  if ($n < 3) return 0.0;
  $sum = 0.0;
  for ($i = 0; $i < $n; $i++) {
    $j = ($i + 1) % $n;
    [$xi, $yi] = lonlat_to_merc((float)$ring[$i][0], (float)$ring[$i][1]);
    [$xj, $yj] = lonlat_to_merc((float)$ring[$j][0], (float)$ring[$j][1]);
    $sum += ($xi * $yj - $xj * $yi);
  }
  return abs($sum) * 0.5;
}

// Luas polygon (m^2) dengan holes: outer - sum(holes)
function polygon_area_m2(array $poly): float {
  // $poly = [ outerRing[], hole1[], hole2[], ... ]
  if (!isset($poly[0]) || !is_array($poly[0])) return 0.0;
  $outer = ring_area_m2($poly[0]);
  $holes = 0.0;
  $m = count($poly);
  for ($i = 1; $i < $m; $i++) {
    $holes += ring_area_m2($poly[$i]);
  }
  return max(0.0, $outer - $holes);
}

// Hitung luas dari geometry GeoJSON (return meter^2)
function geometry_area_m2($geom): float {
  if (!is_array($geom) || empty($geom['type'])) return 0.0;
  $type = strtoupper((string)$geom['type']);
  $coords = $geom['coordinates'] ?? null;

  if ($type === 'POLYGON') {
    if (!is_array($coords)) return 0.0;
    return polygon_area_m2($coords);
  }
  if ($type === 'MULTIPOLYGON') {
    if (!is_array($coords)) return 0.0;
    $sum = 0.0;
    foreach ($coords as $poly) {
      if (is_array($poly)) $sum += polygon_area_m2($poly);
    }
    return $sum;
  }
  // Untuk Point/LineString/MultiLineString dll — area = 0
  return 0.0;
}

// Hitung luas dari object GeoJSON generik (Feature / FeatureCollection / Geometry)
function feature_area_m2($obj): float {
  if (!is_array($obj)) return 0.0;
  $type = strtoupper((string)($obj['type'] ?? ''));

  if ($type === 'FEATURE') {
    $geom = $obj['geometry'] ?? null;
    return geometry_area_m2($geom);
  }
  if ($type === 'FEATURECOLLECTION') {
    $sum = 0.0;
    $feats = $obj['features'] ?? [];
    if (is_array($feats)) {
      foreach ($feats as $f) {
        $sum += feature_area_m2($f);
      }
    }
    return $sum;
  }
  // Assume raw geometry object
  if (!empty($obj['type']) && isset($obj['coordinates'])) {
    return geometry_area_m2($obj);
  }
  return 0.0;
}

// --- Deteksi sumber geometri di project_drawings ---
$source = ['kind' => null, 'column' => null]; // kind: 'json' | 'spatial'
try {
  // 1) Cek kolom TEXT bernama 'geojson' (punyamu ada)
  $sc = $conn->query("SHOW COLUMNS FROM project_drawings LIKE 'geojson'")->fetch(PDO::FETCH_ASSOC);
  if ($sc && !empty($sc['Field'])) {
    $source = ['kind' => 'json', 'column' => 'geojson'];
  } else {
    // 2) Cek kandidat spatial (geom/geometry/shape)
    $cands = $conn->query("SHOW COLUMNS FROM project_drawings")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($cands as $c) {
      $field = strtolower((string)$c['Field']);
      $type  = strtolower((string)$c['Type']);
      if (strpos($type, 'geometry') !== false || strpos($type, 'polygon') !== false) {
        $source = ['kind' => 'spatial', 'column' => $c['Field']];
        break;
      }
      if (in_array($field, ['geom','geometry','shape'], true)) {
        $source = ['kind' => 'spatial', 'column' => $c['Field']];
        break;
      }
    }
  }
} catch (Throwable $e) {
  echo "[WARN] gagal deteksi kolom: " . $e->getMessage() . "\n";
}

echo "== BACKFILL area_m2: project_drawings ==\n";
echo "Sumber geometri : " . ($source['kind'] ?? '(none)') . " :: " . ($source['column'] ?? '(none)') . "\n";

// Guard kalau tidak ada sumber
if (!$source['kind'] || !$source['column']) {
  echo "ERROR: Tidak menemukan kolom sumber geometri (json 'geojson' atau spatial).\n";
  exit;
}

// --- Param ---
$limit      = max(1, (int)($_GET['limit'] ?? 2000));
$tematikId  = isset($_GET['tematik_id']) && ctype_digit((string)$_GET['tematik_id']) ? (int)$_GET['tematik_id'] : null;
$recalc     = isset($_GET['recalc']) && (string)$_GET['recalc'] === '1';
$dry        = isset($_GET['dry']) && (string)$_GET['dry'] === '1';

// --- Select rows to process ---
$where = [];
$params = [];
if (!$recalc) {
  $where[] = "(area_m2 IS NULL OR area_m2 <= 0)";
}
if ($tematikId) {
  $where[] = "tematik_id = :tid";
  $params[':tid'] = $tematikId;
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$sql = "SELECT id, tematik_id, name, {$source['column']} AS src
        FROM project_drawings
        $whereSql
        ORDER BY id ASC
        LIMIT :lim";

$st = $conn->prepare($sql);
foreach ($params as $k=>$v) $st->bindValue($k, $v, PDO::PARAM_INT);
$st->bindValue(':lim', $limit, PDO::PARAM_INT);

$rows = [];
try {
  $st->execute();
  $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
  echo "ERROR query select: " . $e->getMessage() . "\n";
  exit;
}

if (!$rows) {
  echo "Tidak ada baris untuk diproses (mungkin semua area sudah terisi atau filter terlalu ketat).\n";
  exit;
}

echo "Memproses baris: " . count($rows) . " (limit=$limit, recalc=" . ($recalc?'1':'0') . ", dry=" . ($dry?'1':'0') . ")\n";

// --- Update Prepared ---
$upd = $conn->prepare("UPDATE project_drawings SET area_m2 = :a WHERE id = :id");

// --- Loop & compute ---
$ok=0; $skip=0; $err=0;
foreach ($rows as $r) {
  $id  = (int)$r['id'];
  $src = $r['src'];

  $area = 0.0;

  if ($source['kind'] === 'json') {
    if (is_string($src) && trim($src) !== '') {
      $json = json_try_decode($src);
      if (is_array($json)) {
        $area = feature_area_m2($json);
      } else {
        // mungkin kolom menyimpan geometry saja, coba decode sekali lagi setelah strip BOM
        $src2 = preg_replace('/^\xEF\xBB\xBF/', '', $src);
        $json = json_try_decode($src2);
        if (is_array($json)) {
          $area = feature_area_m2($json);
        } else {
          $err++; echo "id=$id  [ERR] JSON invalid\n";
          continue;
        }
      }
    } else {
      $skip++; echo "id=$id  [SKIP] kolom geojson kosong\n";
      continue;
    }
  } else {
    // spatial path: kalau DB punya kolom geometry dan fungsi ST_AsGeoJSON — konversi di SQL
    try {
      $g = $conn->prepare("SELECT ST_AsGeoJSON({$source['column']}) AS gj FROM project_drawings WHERE id = :id LIMIT 1");
      $g->execute([':id'=>$id]);
      $gj = $g->fetchColumn();
      if ($gj) {
        $json = json_try_decode((string)$gj);
        if (is_array($json)) {
          $area = feature_area_m2($json);
        } else {
          $err++; echo "id=$id  [ERR] ST_AsGeoJSON -> JSON invalid\n";
          continue;
        }
      } else {
        $skip++; echo "id=$id  [SKIP] ST_AsGeoJSON null\n";
        continue;
      }
    } catch (Throwable $e) {
      $err++; echo "id=$id  [ERR] ST_AsGeoJSON fail: ".$e->getMessage()."\n";
      continue;
    }
  }

  // clamp & update
  if (!is_finite($area) || $area < 0) $area = 0.0;

  if ($dry) {
    echo "id=$id  area_m2=" . number_format($area, 2, '.', '') . "\n";
    $ok++;
  } else {
    try {
      $upd->execute([':a'=>$area, ':id'=>$id]);
      $ok++;
      echo "id=$id  UPDATED area_m2=" . number_format($area, 2, '.', '') . "\n";
    } catch (Throwable $e) {
      $err++;
      echo "id=$id  [ERR] update: " . $e->getMessage() . "\n";
    }
  }
}

echo "\nSelesai.\n";
echo "OK=$ok  SKIP=$skip  ERR=$err\n";
