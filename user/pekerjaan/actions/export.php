<?php
declare(strict_types=1);

/**
 * User > Pekerjaan > Actions > export.php
 *
 * Fitur:
 * - Scope: project (semua layer) atau layer (satu layer)
 * - Format: GeoJSON, KML, CSV (CSV khusus layer)
 * - CSV: kolom = id + union keys dari properties + geometry_geojson
 *
 * SOP:
 * - GET: render form, header no-store
 * - POST: csrf_validate_or_die() paling awal, lalu hasilkan file download (Content-Disposition)
 *
 * Catatan:
 * - Menggunakan tabel: projects, layers, layer_fields, features
 * - geom_json: menyimpan Geometry (GeoJSON) per fitur
 */

require_once __DIR__ . '/../../../includes/csrf.php'; // session & CSRF

/* --------------------------------
   Util & helpers
---------------------------------*/
function flash_redirect(string $msg, string $to): void {
  if (session_status() !== PHP_SESSION_ACTIVE) session_start();
  $_SESSION['flash'] = $msg;
  header('Location: ' . $to); exit;
}
function e($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function base_geom(string $t): string {
  if (str_contains($t, 'Point')) return 'Point';
  if (str_contains($t, 'LineString')) return 'LineString';
  return 'Polygon';
}
function ensure_tables(PDO $conn): void {
  $conn->exec("CREATE TABLE IF NOT EXISTS projects (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    owner_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(190) NOT NULL,
    description TEXT NULL,
    status ENUM('draft','review','approved','published','archived') NOT NULL DEFAULT 'draft',
    bbox VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id), KEY idx_owner (owner_id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

  $conn->exec("CREATE TABLE IF NOT EXISTS layers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    project_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(190) NOT NULL,
    geom_type ENUM('Point','LineString','Polygon','MultiPoint','MultiLineString','MultiPolygon') NOT NULL DEFAULT 'Polygon',
    style_json JSON NULL,
    order_index INT NOT NULL DEFAULT 0,
    visible TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id), KEY idx_project (project_id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

  $conn->exec("CREATE TABLE IF NOT EXISTS features (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    layer_id BIGINT UNSIGNED NOT NULL,
    properties JSON NULL,
    geom_json LONGTEXT NOT NULL,
    created_by BIGINT UNSIGNED NULL,
    updated_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id), KEY idx_layer (layer_id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
}

/* --------------------------------
   POST: generate export (download)
---------------------------------*/
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
  csrf_validate_or_die(); // 🔐 WAJIB PALING AWAL

  require_once __DIR__ . '/../../../includes/config.php';
  require_once __DIR__ . '/../../../includes/constants.php';
  require_once __DIR__ . '/../../includes/auth.php'; // guard ROLE_USER

  if (!($conn instanceof PDO)) {
    flash_redirect('Database belum siap.', '/user/pekerjaan/index.php');
  }
  ensure_tables($conn);

  $userId   = (int)($_SESSION['user_id'] ?? 0);
  $scope    = (string)($_POST['scope'] ?? 'project'); // 'project'|'layer'
  $format   = strtolower((string)($_POST['format'] ?? 'geojson')); // 'geojson'|'kml'|'csv'
  $projectId= (int)($_POST['project_id'] ?? 0);
  $layerId  = (int)($_POST['layer_id'] ?? 0);

  // Validasi dasar
  if ($projectId <= 0) {
    flash_redirect('Parameter project tidak valid.', '/user/pekerjaan/index.php');
  }

  // Cek kepemilikan proyek
  $st = $conn->prepare("SELECT id, owner_id, name FROM projects WHERE id=? LIMIT 1");
  $st->execute([$projectId]);
  $proj = $st->fetch(PDO::FETCH_ASSOC);
  if (!$proj || (int)$proj['owner_id'] !== $userId) {
    flash_redirect('Proyek tidak ditemukan / bukan milik Anda.', '/user/pekerjaan/index.php');
  }

  // Ambil layer-list sesuai scope
  $layers = [];
  if ($scope === 'layer') {
    if ($layerId <= 0) {
      flash_redirect('Pilih layer untuk ekspor.', '/user/pekerjaan/actions/export.php?project_id='.$projectId);
    }
    $st = $conn->prepare("SELECT id, project_id, name, geom_type FROM layers WHERE id=? AND project_id=? LIMIT 1");
    $st->execute([$layerId, $projectId]);
    $ly = $st->fetch(PDO::FETCH_ASSOC);
    if (!$ly) flash_redirect('Layer tidak ditemukan.', '/user/pekerjaan/actions/export.php?project_id='.$projectId);
    $layers = [$ly];
  } else {
    $st = $conn->prepare("SELECT id, project_id, name, geom_type FROM layers WHERE project_id=? ORDER BY order_index ASC, id ASC");
    $st->execute([$projectId]);
    $layers = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    if (!$layers) {
      flash_redirect('Proyek belum memiliki layer.', '/user/pekerjaan/actions/export.php?project_id='.$projectId);
    }
  }

  // Ambil fitur per-layer
  $featuresByLayer = [];
  $maxFetch = 200000; // batas aman
  foreach ($layers as $ly) {
    $sid = (int)$ly['id'];
    $st = $conn->prepare("SELECT id, properties, geom_json, created_at, updated_at FROM features WHERE layer_id=? ORDER BY id ASC LIMIT {$maxFetch}");
    $st->execute([$sid]);
    $featuresByLayer[$sid] = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
  }

  // =========================================
  //  Exporter: GEOJSON
  // =========================================
  $export_geojson = function(array $layers, array $featuresByLayer) use ($proj): string {
    $collection = [
      'type' => 'FeatureCollection',
      'name' => (string)$proj['name'],
      'features' => [],
    ];
    foreach ($layers as $ly) {
      $lid   = (int)$ly['id'];
      $lname = (string)$ly['name'];
      $rows  = $featuresByLayer[$lid] ?? [];
      foreach ($rows as $r) {
        $geom = json_decode((string)$r['geom_json'], true);
        if (!$geom || !isset($geom['type'])) continue;
        $props = $r['properties'] ? json_decode((string)$r['properties'], true) : [];
        if (!is_array($props)) $props = [];
        // tambahkan info layer (agar gabungan proyek tetap teridentifikasi)
        $props['_layer'] = $lname;
        $props['_fid']   = (int)$r['id'];
        $collection['features'][] = [
          'type' => 'Feature',
          'properties' => $props,
          'geometry' => $geom
        ];
      }
    }
    return json_encode($collection, JSON_UNESCAPED_UNICODE);
  };

  // =========================================
  //  Exporter: KML
  // =========================================
  $kml_header = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
              . '<kml xmlns="http://www.opengis.net/kml/2.2"><Document>'."\n";
  $kml_footer = '</Document></kml>';

  $coords_to_kml = function(array $coords): string {
    // coords: [lon, lat(, z?)]
    $lon = $coords[0] ?? null; $lat = $coords[1] ?? null; $z = $coords[2] ?? null;
    if ($lon === null || $lat === null) return '';
    if ($z !== null && is_numeric($z)) return $lon.','.$lat.','.$z;
    return $lon.','.$lat;
  };
  $ring_to_kml = function(array $ring) use ($coords_to_kml): string {
    // ring: array of positions
    $parts = [];
    foreach ($ring as $pt) { $parts[] = $coords_to_kml($pt); }
    // pastikan closed
    if ($ring && $ring[0] !== end($ring)) {
      $parts[] = $coords_to_kml($ring[0]);
    }
    return implode(' ', $parts);
  };

  $export_kml = function(array $layers, array $featuresByLayer) use ($kml_header, $kml_footer, $coords_to_kml, $ring_to_kml): string {
    $out = $kml_header;
    foreach ($layers as $ly) {
      $lid   = (int)$ly['id'];
      $lname = htmlspecialchars((string)$ly['name'], ENT_QUOTES, 'UTF-8');
      $rows  = $featuresByLayer[$lid] ?? [];
      $out .= "<Folder><name>{$lname}</name>\n";
      foreach ($rows as $r) {
        $fid  = (int)$r['id'];
        $geom = json_decode((string)$r['geom_json'], true);
        if (!$geom || !isset($geom['type'])) continue;
        $props = $r['properties'] ? json_decode((string)$r['properties'], true) : [];
        if (!is_array($props)) $props = [];

        // KML Placemark
        $name = isset($props['name']) ? htmlspecialchars((string)$props['name'], ENT_QUOTES, 'UTF-8') : "FID {$fid}";
        $desc = htmlspecialchars(json_encode($props, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
        $out .= "<Placemark><name>{$name}</name><description>{$desc}</description>";

        $t = (string)$geom['type'];
        switch ($t) {
          case 'Point': {
            $out .= "<Point><coordinates>".$coords_to_kml($geom['coordinates'])."</coordinates></Point>";
            break;
          }
          case 'MultiPoint': {
            $out .= "<MultiGeometry>";
            foreach ((array)$geom['coordinates'] as $pt) {
              $out .= "<Point><coordinates>".$coords_to_kml($pt)."</coordinates></Point>";
            }
            $out .= "</MultiGeometry>";
            break;
          }
          case 'LineString': {
            $coords = array_map($coords_to_kml, (array)$geom['coordinates']);
            $out .= "<LineString><coordinates>".implode(' ', $coords)."</coordinates></LineString>";
            break;
          }
          case 'MultiLineString': {
            $out .= "<MultiGeometry>";
            foreach ((array)$geom['coordinates'] as $line) {
              $coords = array_map($coords_to_kml, (array)$line);
              $out .= "<LineString><coordinates>".implode(' ', $coords)."</coordinates></LineString>";
            }
            $out .= "</MultiGeometry>";
            break;
          }
          case 'Polygon': {
            $rings = (array)$geom['coordinates'];
            $outer = $rings[0] ?? [];
            $out .= "<Polygon><outerBoundaryIs><LinearRing><coordinates>".$ring_to_kml($outer)."</coordinates></LinearRing></outerBoundaryIs>";
            // holes
            for ($i=1; $i<count($rings); $i++) {
              $out .= "<innerBoundaryIs><LinearRing><coordinates>".$ring_to_kml($rings[$i])."</coordinates></LinearRing></innerBoundaryIs>";
            }
            $out .= "</Polygon>";
            break;
          }
          case 'MultiPolygon': {
            $out .= "<MultiGeometry>";
            foreach ((array)$geom['coordinates'] as $poly) {
              $poly = (array)$poly;
              $outer = $poly[0] ?? [];
              $out .= "<Polygon><outerBoundaryIs><LinearRing><coordinates>".$ring_to_kml($outer)."</coordinates></LinearRing></outerBoundaryIs>";
              for ($i=1; $i<count($poly); $i++) {
                $out .= "<innerBoundaryIs><LinearRing><coordinates>".$ring_to_kml($poly[$i])."</coordinates></LinearRing></innerBoundaryIs>";
              }
              $out .= "</Polygon>";
            }
            $out .= "</MultiGeometry>";
            break;
          }
          default: {
            // fallback: embed GeoJSON in ExtendedData (agar tak hilang)
            $gj = htmlspecialchars(json_encode($geom, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
            $out .= "<ExtendedData><Data name=\"geometry_geojson\"><value>{$gj}</value></Data></ExtendedData>";
          }
        }
        $out .= "</Placemark>\n";
      }
      $out .= "</Folder>\n";
    }
    $out .= $kml_footer;
    return $out;
  };

  // =========================================
  //  Exporter: CSV (layer only)
  // =========================================
  $export_csv_layer = function(array $layer, array $rows): string {
    // Kumpulkan union keys dari properties
    $keys = [];
    foreach ($rows as $r) {
      $props = $r['properties'] ? json_decode((string)$r['properties'], true) : [];
      if (is_array($props)) {
        foreach ($props as $k => $_) { $keys[$k] = true; }
      }
    }
    $keys = array_values(array_keys($keys));
    sort($keys);

    // Header: id + keys + geometry_geojson
    $header = array_merge(['id'], $keys, ['geometry_geojson']);
    $fp = fopen('php://temp', 'w+');
    fputcsv($fp, $header);

    foreach ($rows as $r) {
      $props = $r['properties'] ? json_decode((string)$r['properties'], true) : [];
      if (!is_array($props)) $props = [];
      $line = [ (int)$r['id'] ];
      foreach ($keys as $k) {
        $v = $props[$k] ?? '';
        if (is_bool($v)) $v = $v ? 'true' : 'false';
        elseif (is_array($v)) $v = json_encode($v, JSON_UNESCAPED_UNICODE);
        $line[] = (string)$v;
      }
      $line[] = (string)$r['geom_json'];
      fputcsv($fp, $line);
    }

    rewind($fp);
    $csv = stream_get_contents($fp);
    fclose($fp);
    return (string)$csv;
  };

  // =========================================
  //  Do export based on format
  // =========================================
  $fnameBase = preg_replace('/[^a-z0-9_-]+/i', '_', (string)$proj['name']) ?: ('project_'.$projectId);
  if ($scope === 'layer' && $layerId > 0) {
    $sel = array_values(array_filter($layers, fn($x)=> (int)$x['id']===$layerId));
    if ($sel) {
      $fnameBase .= '__'.preg_replace('/[^a-z0-9_-]+/i', '_', (string)$sel[0]['name']);
    }
  }

  if ($format === 'geojson') {
    $out = $export_geojson($layers, $featuresByLayer);
    header('Content-Type: application/geo+json; charset=UTF-8');
    header('Content-Disposition: attachment; filename="'.$fnameBase.'.geojson"');
    header('Cache-Control: no-store');
    echo $out; exit;
  }
  elseif ($format === 'kml') {
    $out = $export_kml($layers, $featuresByLayer);
    header('Content-Type: application/vnd.google-earth.kml+xml; charset=UTF-8');
    header('Content-Disposition: attachment; filename="'.$fnameBase.'.kml"');
    header('Cache-Control: no-store');
    echo $out; exit;
  }
  elseif ($format === 'csv') {
    if ($scope !== 'layer') {
      flash_redirect('CSV hanya tersedia untuk ekspor per-layer.', '/user/pekerjaan/actions/export.php?project_id='.$projectId);
    }
    $rows = $featuresByLayer[$layerId] ?? [];
    $out  = $export_csv_layer($layers[0], $rows);
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="'.$fnameBase.'.csv"');
    header('Cache-Control: no-store');
    echo $out; exit;
  }
  else {
    flash_redirect('Format tidak dikenali.', '/user/pekerjaan/actions/export.php?project_id='.$projectId);
  }
  exit;
}

/* --------------------------------
   GET: render form export
---------------------------------*/
header('Cache-Control: no-store');

require_once __DIR__ . '/../../../includes/config.php';
require_once __DIR__ . '/../../../includes/constants.php';
require_once __DIR__ . '/../../includes/auth.php';       // guard ROLE_USER
require_once __DIR__ . '/../../../includes/helpers.php'; // e()

if (!($conn instanceof PDO)) { http_response_code(500); exit('Database belum siap.'); }
ensure_tables($conn);

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$flash     = $_SESSION['flash'] ?? null; unset($_SESSION['flash']);

$userId    = (int)($_SESSION['user_id'] ?? 0);
$projectId = (int)($_GET['project_id'] ?? 0);
if ($userId <= 0 || $projectId <= 0) { header('Location: /user/pekerjaan/index.php'); exit; }

// Cek kepemilikan proyek
$st = $conn->prepare("SELECT id, owner_id, name FROM projects WHERE id=? LIMIT 1");
$st->execute([$projectId]);
$proj = $st->fetch(PDO::FETCH_ASSOC);
if (!$proj || (int)$proj['owner_id'] !== $userId) { header('Location: /user/pekerjaan/index.php'); exit; }

// Ambil daftar layer
$st = $conn->prepare("SELECT id, name, geom_type FROM layers WHERE project_id=? ORDER BY order_index ASC, id ASC");
$st->execute([$projectId]);
$layers = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Ekspor Data — <?= e((string)$proj['name']) ?> | citradesa</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <style> body{background:#f6f7fb}.container-narrow{max-width:960px} </style>
</head>
<body>
<nav class="navbar navbar-expand-lg bg-white border-bottom">
  <div class="container container-narrow">
    <a class="navbar-brand" href="/user/dashboard.php">citradesa</a>
    <div class="ms-auto d-flex gap-2">
      <a class="btn btn-outline-secondary btn-sm" href="/user/pekerjaan/detail.php?id=<?= (int)$projectId ?>">Kembali ke Editor</a>
      <a class="btn btn-outline-secondary btn-sm" href="/user/logout.php">Keluar</a>
    </div>
  </div>
</nav>

<main class="container container-narrow my-4">
  <div class="d-flex align-items-center justify-content-between mb-3">
    <div>
      <h1 class="h5 mb-0">Ekspor Data</h1>
      <div class="text-muted small">Proyek: <strong><?= e((string)$proj['name']) ?></strong></div>
    </div>
  </div>

  <?php if ($flash): ?>
    <div class="alert alert-info"><?= e((string)$flash) ?></div>
  <?php endif; ?>

  <div class="card">
    <div class="card-header">Pengaturan Ekspor</div>
    <div class="card-body">
      <form method="post" action="/user/pekerjaan/actions/export.php" class="row g-3">
        <?php csrf_field(); ?>
        <input type="hidden" name="project_id" value="<?= (int)$projectId ?>">

        <div class="col-md-4">
          <label class="form-label">Scope</label>
          <select class="form-select" name="scope" id="scope" required onchange="toggleLayerSelect()">
            <option value="project">Seluruh Proyek (semua layer)</option>
            <option value="layer">Satu Layer</option>
          </select>
        </div>

        <div class="col-md-4" id="layerWrap" style="display:none">
          <label class="form-label">Layer</label>
          <select class="form-select" name="layer_id" id="layer_id">
            <option value="">— pilih layer —</option>
            <?php foreach ($layers as $ly): ?>
              <option value="<?= (int)$ly['id'] ?>"><?= e((string)$ly['name']) ?> (<?= e((string)$ly['geom_type']) ?>)</option>
            <?php endforeach; ?>
          </select>
          <div class="form-text">CSV hanya tersedia untuk per-layer.</div>
        </div>

        <div class="col-md-4">
          <label class="form-label">Format</label>
          <select class="form-select" name="format" id="format" required onchange="formatHint()">
            <option value="geojson">GeoJSON (.geojson)</option>
            <option value="kml">KML (.kml)</option>
            <option value="csv">CSV (.csv)</option>
          </select>
        </div>

        <div class="col-12">
          <div id="hint" class="small text-muted">
            GeoJSON cocok untuk berbagi data ke aplikasi GIS/webmap. KML cocok untuk Google Earth. CSV untuk tabular (per-layer).
          </div>
        </div>

        <div class="col-12 pt-2">
          <button class="btn btn-success">Unduh</button>
          <a class="btn btn-outline-secondary" href="/user/pekerjaan/detail.php?id=<?= (int)$projectId ?>">Batal</a>
        </div>
      </form>
    </div>
  </div>
</main>

<script>
function toggleLayerSelect(){
  const scope = document.getElementById('scope').value;
  document.getElementById('layerWrap').style.display = (scope === 'layer') ? '' : 'none';
}
function formatHint(){
  const f = document.getElementById('format').value;
  const hint = document.getElementById('hint');
  if (f === 'geojson') hint.textContent = 'GeoJSON cocok untuk aplikasi webmap dan GIS modern.';
  else if (f === 'kml') hint.textContent = 'KML cocok untuk Google Earth dan sebagian aplikasi GIS.';
  else hint.textContent = 'CSV untuk data tabular per-layer, geometri disertakan sebagai GeoJSON pada kolom geometry_geojson.';
}
toggleLayerSelect();
formatHint();
</script>
</body>
</html>
