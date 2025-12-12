<?php
declare(strict_types=1);

/**
 * User > Pekerjaan > Actions > import.php
 *
 * Alur:
 * - GET   ?layer_id=... → form upload
 * - POST  op=preview    → upload file → parse → tampilkan ringkas + mapping field → simpan token sesi
 * - POST  op=commit     → re-parse file dari token → lakukan insert (opsi hapus fitur lama) → ringkasan hasil
 *
 * Catatan:
 * - Validasi CSRF: paling awal di setiap POST
 * - Guard ROLE_USER & cek kepemilikan layer→proyek
 * - Schema-aware: properties disesuaikan dengan layer_fields
 * - Tipe geometri harus cocok (Point/LineString/Polygon family)
 */

require_once __DIR__ . '/../../../includes/csrf.php'; // session + CSRF

/* ===========================
   Helpers & Bootstrap
   =========================== */
function e($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function flash_set(string $msg): void {
  if (session_status() !== PHP_SESSION_ACTIVE) session_start();
  $_SESSION['flash'] = $msg;
}
function flash_get(): ?string {
  if (session_status() !== PHP_SESSION_ACTIVE) session_start();
  $m = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $m;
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

  $conn->exec("CREATE TABLE IF NOT EXISTS layer_fields (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    layer_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(120) NOT NULL,
    type ENUM('string','number','date','enum','bool') NOT NULL DEFAULT 'string',
    required TINYINT(1) NOT NULL DEFAULT 0,
    default_value VARCHAR(255) NULL,
    enum_values JSON NULL,
    order_index INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_layer_name (layer_id, name),
    KEY idx_layer (layer_id)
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
function base_geom(string $t): string {
  if (str_contains($t, 'Point')) return 'Point';
  if (str_contains($t, 'LineString')) return 'LineString';
  return 'Polygon';
}
function cast_props_for_schema(array $schema, array $props_in): array {
  $out = [];
  foreach ($schema as $f) {
    $name = (string)$f['name'];
    $type = (string)$f['type'];
    $req  = (int)$f['required'] === 1;
    $val  = $props_in[$name] ?? null;

    switch ($type) {
      case 'number':
        if ($val === '' || $val === null) { if ($req) throw new RuntimeException("Field '{$name}' wajib."); $out[$name] = null; break; }
        if (!is_numeric($val)) throw new RuntimeException("Field '{$name}' harus angka.");
        $out[$name] = (float)$val;
        break;
      case 'bool':
        $v = strtolower((string)$val);
        if ($v === '' && !$req) { $out[$name] = false; break; }
        $out[$name] = in_array($v, ['1','on','true','yes','y','t'], true);
        break;
      case 'date':
        $v = trim((string)($val ?? ''));
        if ($v === '') { if ($req) throw new RuntimeException("Field '{$name}' wajib."); $out[$name] = null; break; }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) throw new RuntimeException("Field '{$name}' harus format YYYY-MM-DD.");
        $out[$name] = $v;
        break;
      case 'enum':
        $v = trim((string)($val ?? ''));
        if ($v === '') { if ($req) throw new RuntimeException("Field '{$name}' wajib."); $out[$name] = null; break; }
        $opts = [];
        if (!empty($f['enum_values'])) {
          $arr = json_decode((string)$f['enum_values'], true);
          if (is_array($arr)) $opts = $arr;
        }
        if ($opts && !in_array($v, $opts, true)) throw new RuntimeException("Field '{$name}' harus salah satu enum.");
        $out[$name] = $v;
        break;
      case 'string':
      default:
        $v = trim((string)($val ?? ''));
        if ($v === '' && $req) throw new RuntimeException("Field '{$name}' wajib.");
        $out[$name] = ($v === '' ? null : $v);
    }
  }
  return $out;
}

/* ===========================
   Parser Berbagai Format
   =========================== */
function detect_ext(string $filename, ?string $ctype): string {
  $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
  if (!$ext && $ctype) {
    if (str_contains($ctype, 'json')) $ext = 'json';
    elseif (str_contains($ctype, 'kml')) $ext = 'kml';
    elseif (str_contains($ctype, 'zip')) $ext = 'kmz';
    elseif (str_contains($ctype, 'csv')) $ext = 'csv';
  }
  if ($ext === 'geojson' || $ext === 'json') return 'geojson';
  if ($ext === 'kml') return 'kml';
  if ($ext === 'kmz') return 'kmz';
  if ($ext === 'csv') return 'csv';
  return $ext;
}

/** GeoJSON → array([[geometry],[properties]]) */
function parse_geojson(string $text): array {
  $data = json_decode($text, true);
  if (!is_array($data)) throw new RuntimeException('GeoJSON tidak valid.');
  $out = [];
  if (($data['type'] ?? '') === 'FeatureCollection') {
    foreach ($data['features'] ?? [] as $f) {
      if (!isset($f['geometry'])) continue;
      $out[] = ['geometry'=>$f['geometry'], 'properties'=> (isset($f['properties']) && is_array($f['properties'])) ? $f['properties'] : []];
    }
  } elseif (($data['type'] ?? '') === 'Feature') {
    if (!isset($data['geometry'])) throw new RuntimeException('Feature tanpa geometry.');
    $out[] = ['geometry'=>$data['geometry'], 'properties'=> (isset($data['properties']) && is_array($data['properties'])) ? $data['properties'] : []];
  } else {
    // anggap Geometry
    if (!isset($data['type'], $data['coordinates'])) throw new RuntimeException('Geometry GeoJSON tidak valid.');
    $out[] = ['geometry'=>$data, 'properties'=>[]];
  }
  return $out;
}

/** CSV: kolom lon,lat (atau lng,lat / x,y) atau kolom "geojson" (Geometry) */
function parse_csv_points(string $csv): array {
  $fh = fopen('php://temp', 'r+');
  fwrite($fh, $csv); rewind($fh);
  $head = fgetcsv($fh);
  if (!$head) throw new RuntimeException('CSV kosong.');
  $map = [];
  foreach ($head as $i=>$h) {
    $k = strtolower(trim($h));
    $map[$k] = $i;
  }

  $geojsonCol = $map['geojson'] ?? null;
  $lonCol = $map['lon'] ?? $map['lng'] ?? $map['x'] ?? null;
  $latCol = $map['lat'] ?? $map['y'] ?? null;

  if ($geojsonCol === null && ($lonCol === null || $latCol === null)) {
    throw new RuntimeException('CSV harus punya kolom "geojson" atau pasangan (lon,lat)/(lng,lat)/(x,y).');
  }

  $out = [];
  while (($row = fgetcsv($fh)) !== false) {
    if ($geojsonCol !== null && isset($row[$geojsonCol])) {
      $g = json_decode((string)$row[$geojsonCol], true);
      if (!is_array($g) || !isset($g['type'])) continue;
      $props = [];
      foreach ($head as $i=>$h) {
        if ($i === $geojsonCol) continue;
        $props[$h] = $row[$i] ?? null;
      }
      $out[] = ['geometry'=>$g, 'properties'=>$props];
    } elseif ($lonCol !== null && $latCol !== null) {
      $lon = (float)($row[$lonCol] ?? ''); $lat = (float)($row[$latCol] ?? '');
      if (!is_finite($lon) || !is_finite($lat)) continue;
      $g = ['type'=>'Point','coordinates'=>[$lon,$lat]];
      $props = [];
      foreach ($head as $i=>$h) {
        if ($i === $lonCol || $i === $latCol) continue;
        $props[$h] = $row[$i] ?? null;
      }
      $out[] = ['geometry'=>$g, 'properties'=>$props];
    }
  }
  fclose($fh);
  return $out;
}

/** KML helpers */
function kml_parse_coords(string $str): array {
  // "lon,lat[,alt] lon,lat[,alt] ..."
  $pairs = preg_split('/\s+/', trim($str)) ?: [];
  $coords = [];
  foreach ($pairs as $p) {
    $xyz = explode(',', trim($p));
    if (count($xyz) >= 2) {
      $coords[] = [ (float)$xyz[0], (float)$xyz[1] ];
    }
  }
  return $coords;
}
function parse_kml_simple(string $xmlText): array {
  libxml_use_internal_errors(true);
  $xml = simplexml_load_string($xmlText);
  if ($xml === false) throw new RuntimeException('KML tidak valid.');
  $xml->registerXPathNamespace('kml', 'http://www.opengis.net/kml/2.2');

  $placemarks = $xml->xpath('//kml:Placemark');
  $out = [];
  foreach ($placemarks as $pm) {
    $props = [];
    // nama / ExtendedData → SchemaData/SimpleData
    if (isset($pm->name)) $props['name'] = (string)$pm->name;
    foreach ($pm->xpath('.//kml:ExtendedData/kml:Data') as $d) {
      $n = (string)$d['name']; $v = (string)$d->value;
      if ($n !== '') $props[$n] = $v;
    }
    foreach ($pm->xpath('.//kml:ExtendedData/kml:SchemaData/kml:SimpleData') as $sd) {
      $n = (string)$sd['name']; $v = (string)$sd;
      if ($n !== '') $props[$n] = $v;
    }

    // geometry: MultiGeometry / Point / LineString / Polygon
    $geom = null;

    // MultiGeometry → ambil jenis sesuai isi pertama
    if ($mg = $pm->xpath('.//kml:MultiGeometry')) {
      $mg = $mg[0];
      if ($pt = $mg->xpath('.//kml:Point/kml:coordinates')) {
        $c = kml_parse_coords((string)$pt[0]);
        if ($c) $geom = ['type'=>'MultiPoint','coordinates'=> array_map(fn($p)=>[$p[0],$p[1]], $c)];
      } elseif ($ls = $mg->xpath('.//kml:LineString/kml:coordinates')) {
        // gabung sebagai MultiLineString (sederhana)
        $lines = [];
        foreach ($ls as $seg) {
          $coords = kml_parse_coords((string)$seg);
          if ($coords) $lines[] = array_map(fn($p)=>[$p[0],$p[1]], $coords);
        }
        if ($lines) $geom = ['type'=>'MultiLineString','coordinates'=>$lines];
      } elseif ($pg = $mg->xpath('.//kml:Polygon')) {
        // gabung sebagai MultiPolygon (outer only)
        $polys = [];
        foreach ($pg as $poly) {
          $outer = $poly->xpath('.//kml:outerBoundaryIs/kml:LinearRing/kml:coordinates');
          if ($outer) {
            $ring = array_map(fn($p)=>[$p[0],$p[1]], kml_parse_coords((string)$outer[0]));
            if ($ring) $polys[] = [ $ring ];
          }
        }
        if ($polys) $geom = ['type'=>'MultiPolygon','coordinates'=>$polys];
      }
    }

    if (!$geom && ($pt = $pm->xpath('.//kml:Point/kml:coordinates'))) {
      $c = kml_parse_coords((string)$pt[0]);
      if ($c) $geom = ['type'=>'Point','coordinates'=>[$c[0][0], $c[0][1]]];
    }
    if (!$geom && ($ls = $pm->xpath('.//kml:LineString/kml:coordinates'))) {
      $coords = kml_parse_coords((string)$ls[0]);
      if ($coords) $geom = ['type'=>'LineString','coordinates'=>array_map(fn($p)=>[$p[0],$p[1]], $coords)];
    }
    if (!$geom && ($pg = $pm->xpath('.//kml:Polygon'))) {
      $outer = $pg[0]->xpath('.//kml:outerBoundaryIs/kml:LinearRing/kml:coordinates');
      if ($outer) {
        $ring = array_map(fn($p)=>[$p[0],$p[1]], kml_parse_coords((string)$outer[0]));
        if ($ring) $geom = ['type'=>'Polygon','coordinates'=>[ $ring ]];
      }
    }

    if ($geom) $out[] = ['geometry'=>$geom, 'properties'=>$props];
  }

  return $out;
}

/** KMZ (zip) → ambil .kml pertama lalu parse */
function parse_kmz_simple(string $bin): array {
  $z = new ZipArchive();
  $tmp = tempnam(sys_get_temp_dir(), 'kmz_');
  file_put_contents($tmp, $bin);
  $ok = $z->open($tmp);
  if ($ok !== true) { @unlink($tmp); throw new RuntimeException('KMZ tidak dapat dibuka.'); }
  $kmlIndex = -1;
  for ($i=0; $i<$z->numFiles; $i++) {
    $name = strtolower($z->getNameIndex($i));
    if (str_ends_with($name, '.kml')) { $kmlIndex = $i; break; }
  }
  if ($kmlIndex < 0) { $z->close(); @unlink($tmp); throw new RuntimeException('KMZ tidak mengandung KML.'); }
  $kml = $z->getFromIndex($kmlIndex);
  $z->close(); @unlink($tmp);
  return parse_kml_simple($kml);
}

/** Parse file path ke array fitur (geometry+properties) */
function parse_file_to_features(string $path, string $ext): array {
  $data = file_get_contents($path);
  if ($data === false) throw new RuntimeException('Gagal membaca file upload.');
  switch ($ext) {
    case 'geojson': return parse_geojson($data);
    case 'kml':     return parse_kml_simple($data);
    case 'kmz':     return parse_kmz_simple($data);
    case 'csv':     return parse_csv_points($data);
    default: throw new RuntimeException('Format tidak didukung: '.$ext);
  }
}

/* ===========================
   POST (preview/commit) — CSRF
   =========================== */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
  csrf_validate_or_die(); // 🔐 PALING AWAL

  require_once __DIR__ . '/../../../includes/config.php';
  require_once __DIR__ . '/../../../includes/constants.php';
  require_once __DIR__ . '/../../includes/auth.php'; // guard ROLE_USER

  if (!($conn instanceof PDO)) { http_response_code(500); exit('Database belum siap.'); }
  ensure_tables($conn);

  if (session_status() !== PHP_SESSION_ACTIVE) session_start();

  $userId  = (int)($_SESSION['user_id'] ?? 0);
  $op      = (string)($_POST['op'] ?? '');
  $layerId = (int)($_POST['layer_id'] ?? 0);

  // Ambil layer + project → cek kepemilikan
  $st = $conn->prepare("SELECT l.id, l.name, l.geom_type, l.project_id, p.owner_id, p.name AS project_name
                        FROM layers l JOIN projects p ON p.id = l.project_id
                        WHERE l.id=? LIMIT 1");
  $st->execute([$layerId]);
  $layer = $st->fetch(PDO::FETCH_ASSOC);
  if (!$layer || (int)$layer['owner_id'] !== $userId) {
    flash_set('Layer tidak ditemukan / bukan milik Anda.');
    header('Location: /user/pekerjaan/index.php'); exit;
  }
  $projectId = (int)$layer['project_id'];

  // Ambil schema layer untuk mapping
  $st = $conn->prepare("SELECT name, type, required, default_value, enum_values, order_index
                        FROM layer_fields WHERE layer_id=? ORDER BY order_index ASC, id ASC");
  $st->execute([$layerId]);
  $schema = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

  // Direktori upload
  $uploadRoot = dirname(__DIR__, 3) . '/uploads/imports';
  if (!is_dir($uploadRoot)) @mkdir($uploadRoot, 0775, true);

  try {
    switch ($op) {
      case 'preview': {
        if (!isset($_FILES['file']) || !is_uploaded_file($_FILES['file']['tmp_name'])) {
          throw new RuntimeException('File belum diunggah.');
        }
        $name = $_FILES['file']['name'] ?? 'file';
        $ext  = detect_ext($name, $_FILES['file']['type'] ?? null);
        if (!in_array($ext, ['geojson','kml','kmz','csv'], true)) {
          throw new RuntimeException('Ekstensi tidak didukung. Gunakan GeoJSON/KML/KMZ/CSV.');
        }

        // Simpan ke uploads/imports/<token>.<ext>
        $token = bin2hex(random_bytes(10));
        $path  = $uploadRoot . '/imp_' . $token . '.' . $ext;
        if (!move_uploaded_file($_FILES['file']['tmp_name'], $path)) {
          throw new RuntimeException('Gagal menyimpan file upload.');
        }

        // Parse untuk preview
        $features = parse_file_to_features($path, $ext);
        if (!$features) throw new RuntimeException('Tidak ada fitur terbaca dari file.');
        // deteksi semua key properti
        $keys = [];
        foreach ($features as $f) {
          foreach (($f['properties'] ?? []) as $k => $_) {
            if (!in_array($k, $keys, true)) $keys[] = (string)$k;
          }
          if (count($keys) >= 64) break; // batasi
        }

        // simpan sesi
        $_SESSION['import_tokens'] = $_SESSION['import_tokens'] ?? [];
        $_SESSION['import_tokens'][$token] = [
          'path' => $path,
          'ext'  => $ext,
          'layer_id' => $layerId,
          'project_id' => $projectId,
          'count' => count($features),
          'keys'  => $keys,
          'ts'    => time(),
        ];

        // Build halaman preview
        $preview = [
          'token' => $token,
          'count' => count($features),
          'keys'  => $keys,
          'sample'=> array_slice($features, 0, 5),
        ];

        // Render preview page (di bawah)
        $mode = 'preview';
        break;
      }

      case 'commit': {
        $token = (string)($_POST['token'] ?? '');
        if ($token === '' || empty($_SESSION['import_tokens'][$token])) {
          throw new RuntimeException('Token impor tidak valid / kedaluwarsa.');
        }
        $meta = $_SESSION['import_tokens'][$token];
        if ((int)$meta['layer_id'] !== $layerId) throw new RuntimeException('Layer tidak cocok dengan token.');

        $path = (string)$meta['path'];
        $ext  = (string)$meta['ext'];
        $clearBefore = isset($_POST['clear_before']);

        // mapping: dest field name → source key
        $mapping = [];
        foreach ($schema as $f) {
          $dest = (string)$f['name'];
          $src  = (string)($_POST['map'][$dest] ?? '');
          if ($src !== '') $mapping[$dest] = $src; // kosong artinya pakai default/null
        }

        // Parse ulang dari file
        $features = parse_file_to_features($path, $ext);
        if (!$features) throw new RuntimeException('Tidak ada fitur pada file.');

        // Opsional: hapus fitur layer sebelum impor
        if ($clearBefore) {
          $stDel = $conn->prepare("DELETE FROM features WHERE layer_id=?");
          $stDel->execute([$layerId]);
        }

        $want = base_geom((string)$layer['geom_type']);
        $ok=0; $skip=0; $err=0;

        $ins = $conn->prepare("INSERT INTO features (layer_id, properties, geom_json, created_by) VALUES (?,?,?,?)");

        foreach ($features as $f) {
          try {
            $g = $f['geometry'] ?? null;
            if (!is_array($g) || !isset($g['type'])) { $skip++; continue; }
            $got = base_geom((string)$g['type']);
            if ($want !== $got) { $skip++; continue; }

            // map & cast properties
            $propsIn = [];
            $srcProps = is_array($f['properties'] ?? null) ? $f['properties'] : [];
            foreach ($schema as $fld) {
              $dn = (string)$fld['name'];
              if (isset($mapping[$dn]) && $mapping[$dn] !== '') {
                $sn = $mapping[$dn];
                $propsIn[$dn] = $srcProps[$sn] ?? null;
              } else {
                // biarkan null → cast akan isi default jika ada
                $propsIn[$dn] = $srcProps[$dn] ?? null;
              }
            }
            $props = cast_props_for_schema($schema, $propsIn);

            $ins->execute([$layerId, ($props ? json_encode($props, JSON_UNESCAPED_UNICODE) : null), json_encode($g, JSON_UNESCAPED_UNICODE), $userId]);
            $ok++;
          } catch (Throwable $e) {
            $err++;
          }
        }

        // Hapus file setelah commit (opsional)
        @unlink($path);
        unset($_SESSION['import_tokens'][$token]);

        flash_set("Impor selesai: OK {$ok}, dilewati {$skip}, error {$err}.");
        header('Location: /user/pekerjaan/actions/features.php?layer_id='.$layerId);
        exit;
      }

      default:
        throw new RuntimeException('Aksi tidak dikenali.');
    }

  } catch (Throwable $e) {
    flash_set('Gagal impor: '.$e->getMessage());
    header('Location: /user/pekerjaan/actions/import.php?layer_id='.$layerId);
    exit;
  }
}

/* ===========================
   GET (form upload / preview)
   =========================== */
header('Cache-Control: no-store');

require_once __DIR__ . '/../../../includes/config.php';
require_once __DIR__ . '/../../../includes/constants.php';
require_once __DIR__ . '/../../includes/auth.php';       // guard ROLE_USER
require_once __DIR__ . '/../../../includes/helpers.php'; // e()

if (!($conn instanceof PDO)) { http_response_code(500); exit('Database belum siap.'); }
ensure_tables($conn);

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$flash = flash_get();

$userId  = (int)($_SESSION['user_id'] ?? 0);
$layerId = (int)($_GET['layer_id'] ?? ($_POST['layer_id'] ?? 0));
if ($userId <= 0 || $layerId <= 0) { header('Location: /user/pekerjaan/index.php'); exit; }

// layer + project
$st = $conn->prepare("SELECT l.id, l.name, l.geom_type, l.project_id, p.owner_id, p.name AS project_name
                      FROM layers l JOIN projects p ON p.id = l.project_id
                      WHERE l.id=? LIMIT 1");
$st->execute([$layerId]);
$layer = $st->fetch(PDO::FETCH_ASSOC);
if (!$layer || (int)$layer['owner_id'] !== $userId) { header('Location: /user/pekerjaan/index.php'); exit; }
$projectId = (int)$layer['project_id'];

// schema
$st = $conn->prepare("SELECT name, type, required, default_value, enum_values, order_index
                      FROM layer_fields WHERE layer_id=? ORDER BY order_index ASC, id ASC");
$st->execute([$layerId]);
$schema = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

// Jika datang dari POST preview (di atas), variabel $mode & $preview sudah diset
$mode = $mode ?? 'form';
$preview = $preview ?? null;
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Impor Data — Layer <?= e((string)$layer['name']) ?> | citradesa</title>

  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    body{background:#f6f7fb}
    .container-narrow{max-width:1100px}
    .code{font-family: ui-monospace,SFMono-Regular,Menlo,Consolas,monospace}
    textarea.code{min-height:120px}
  </style>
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
      <h1 class="h5 mb-0">Impor Data — Layer: <strong><?= e((string)$layer['name']) ?></strong></h1>
      <div class="text-muted small">Proyek: <?= e((string)$layer['project_name']) ?> · Geom: <span class="code"><?= e((string)$layer['geom_type']) ?></span></div>
    </div>
    <div class="d-flex gap-2">
      <a class="btn btn-outline-secondary" href="/user/pekerjaan/actions/features.php?layer_id=<?= (int)$layerId ?>">Kelola Fitur</a>
      <a class="btn btn-outline-secondary" href="/user/pekerjaan/actions/fields.php?layer_id=<?= (int)$layerId ?>">Schema Field</a>
    </div>
  </div>

  <?php if ($flash): ?>
    <div class="alert alert-info"><?= e($flash) ?></div>
  <?php endif; ?>

  <?php if ($mode === 'form'): ?>
    <div class="card">
      <div class="card-header">Upload & Preview</div>
      <div class="card-body">
        <form method="post" action="/user/pekerjaan/actions/import.php" enctype="multipart/form-data" class="row g-3">
          <?php csrf_field(); ?>
          <input type="hidden" name="op" value="preview">
          <input type="hidden" name="layer_id" value="<?= (int)$layerId ?>">

          <div class="col-md-6">
            <label class="form-label">Pilih File (GeoJSON / KML / KMZ / CSV)</label>
            <input class="form-control" type="file" name="file" required accept=".geojson,.json,.kml,.kmz,.csv,application/json,application/vnd.google-earth.kml+xml,application/zip,text/csv">
            <div class="form-text">Untuk CSV: sertakan kolom <span class="code">lon,lat</span> (atau <span class="code">lng,lat</span>/<span class="code">x,y</span>) atau kolom <span class="code">geojson</span> (Geometry).</div>
          </div>
          <div class="col-12">
            <button class="btn btn-primary">Preview</button>
          </div>
        </form>
      </div>
    </div>

  <?php elseif ($mode === 'preview' && $preview): ?>
    <div class="card mb-3">
      <div class="card-header">Preview</div>
      <div class="card-body">
        <div class="row g-3">
          <div class="col-md-3">
            <div class="small text-muted">Jumlah fitur terdeteksi</div>
            <div class="display-6"><?= (int)$preview['count'] ?></div>
          </div>
          <div class="col-md-9">
            <div class="small text-muted">Kunci atribut terdeteksi (maks 64 unik)</div>
            <div class="code"><?= e(implode(', ', $preview['keys'])) ?: '—' ?></div>
          </div>
        </div>
        <hr>
        <div class="small text-muted mb-2">Contoh 1–5 fitur (dipotong):</div>
        <div class="table-responsive">
          <table class="table table-sm table-striped">
            <thead class="table-light"><tr><th>#</th><th>Geometry type</th><th>Beberapa properti</th></tr></thead>
            <tbody>
              <?php $i=1; foreach ($preview['sample'] as $s): ?>
                <tr>
                  <td class="code"><?= $i++ ?></td>
                  <td class="code"><?= e((string)($s['geometry']['type'] ?? '')) ?></td>
                  <td class="small">
                    <?php
                      $props = is_array($s['properties'] ?? null) ? $s['properties'] : [];
                      $pairs = [];
                      $j=0;
                      foreach ($props as $k=>$v) {
                        if ($j>=8) { $pairs[]='…'; break; }
                        $pairs[] = e((string)$k).': '.e(is_scalar($v)?(string)$v:json_encode($v, JSON_UNESCAPED_UNICODE));
                        $j++;
                      }
                      echo $pairs ? implode(', ', $pairs) : '—';
                    ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <hr>
        <h2 class="h6">Mapping Atribut ke Schema Layer</h2>
        <form method="post" action="/user/pekerjaan/actions/import.php" class="row g-3">
          <?php csrf_field(); ?>
          <input type="hidden" name="op" value="commit">
          <input type="hidden" name="layer_id" value="<?= (int)$layerId ?>">
          <input type="hidden" name="token" value="<?= e((string)$preview['token']) ?>">

          <?php if (!$schema): ?>
            <div class="col-12">
              <div class="alert alert-warning mb-0">Layer belum memiliki schema field. Anda masih bisa impor, properti akan kosong (kecuali nama field sama persis).</div>
            </div>
          <?php else: ?>
            <div class="col-12">
              <div class="table-responsive">
                <table class="table table-sm align-middle">
                  <thead class="table-light">
                    <tr><th>Field Layer</th><th>Tipe</th><th>Required</th><th>Ambil dari kolom sumber</th></tr>
                  </thead>
                  <tbody>
                    <?php foreach ($schema as $f): ?>
                      <tr>
                        <td class="code"><?= e((string)$f['name']) ?></td>
                        <td><?= e((string)$f['type']) ?></td>
                        <td><?= ((int)$f['required']===1)?'Ya':'Tidak' ?></td>
                        <td>
                          <select class="form-select form-select-sm" name="map[<?= e((string)$f['name']) ?>]">
                            <option value="">(cocokkan otomatis nama sama / kosongkan)</option>
                            <?php foreach ($preview['keys'] as $k): ?>
                              <option value="<?= e((string)$k) ?>" <?= ($k===$f['name']?'selected':'') ?>><?= e((string)$k) ?></option>
                            <?php endforeach; ?>
                          </select>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
              <div class="form-text">Jika dikosongkan, sistem mencoba pakai nama yang sama; jika tidak ada, akan gunakan default/null.</div>
            </div>
          <?php endif; ?>

          <div class="col-12 d-flex align-items-center justify-content-between">
            <div class="form-check">
              <input class="form-check-input" type="checkbox" name="clear_before" id="clearBefore">
              <label class="form-check-label" for="clearBefore">Hapus semua fitur lama di layer ini sebelum impor</label>
            </div>
            <div class="d-flex gap-2">
              <a class="btn btn-outline-secondary" href="/user/pekerjaan/actions/import.php?layer_id=<?= (int)$layerId ?>">Kembali</a>
              <button class="btn btn-primary">Commit Impor</button>
            </div>
          </div>
        </form>
      </div>
    </div>
  <?php endif; ?>
</main>
</body>
</html>
