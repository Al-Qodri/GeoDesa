<?php
//declare(strict_types=1);
//error_reporting(E_ALL); ini_set('display_errors','0');

header('Cache-Control: no-store');
header('Content-Type: text/html; charset=UTF-8');

require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/constants.php';

if (session_status() !== PHP_SESSION_ACTIVE) session_start();

$authPath = __DIR__ . '/../includes/auth.php';
if (file_exists($authPath)) require_once $authPath;

// CSRF konsisten dengan tematik_new.php
require_once __DIR__ . '/../../includes/csrf.php';

if (!isset($conn) && isset($pdo) && $pdo instanceof PDO) { $conn = $pdo; }

function h(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8'); }

/* ===== Params & guard ===== */
$userId = $_SESSION['user_id'] ?? ($_SESSION['user']['id'] ?? null);
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if (!$id) { http_response_code(400); echo 'Bad request'; exit; }

/* ===== Konfigurasi tematik ===== */
$st = $conn->prepare("SELECT * FROM tematik_maps WHERE id=:id LIMIT 1");
$st->execute([':id'=>$id]);
$cfg = $st->fetch(PDO::FETCH_ASSOC);
if (!$cfg) { http_response_code(404); echo 'Not found'; exit; }

if ((int)($cfg['is_public'] ?? 0) !== 1) {
  if (!$userId || (int)($cfg['user_id'] ?? 0) !== (int)$userId) { http_response_code(403); echo 'Forbidden'; exit; }
}

/* ===== Layer upload (opsional) ===== */
$layer = null; $layerGeoText = null;
try {
  if (!empty($cfg['layer_id'])) {
    $lg = $conn->prepare("SELECT id,name,filename,COALESCE(size_bytes,0) size_bytes FROM layer_geojson WHERE id=:id");
    $lg->execute([':id'=>(int)$cfg['layer_id']]);
    $layer = $lg->fetch(PDO::FETCH_ASSOC) ?: null;

    // Jika tabel punya kolom geojson, pakai sebagai prioritas (fitur lama).
    $hasGeoCol = (bool)$conn->query("SHOW COLUMNS FROM layer_geojson LIKE 'geojson'")->fetch(PDO::FETCH_NUM);
    if ($hasGeoCol && $layer) {
      $stmtGeo = $conn->prepare("SELECT geojson FROM layer_geojson WHERE id=:id");
      $stmtGeo->execute([':id'=>(int)$layer['id']]);
      $layerGeoText = (string)$stmtGeo->fetchColumn() ?: null;
    }
  }
} catch(Throwable $e){}

/* ===== Gambar kanvas tersimpan ===== */
$drawRows = [];
try {
  // Deteksi kolom geojson_url
  $hasGeojsonUrl = (bool)($conn->query("SHOW COLUMNS FROM project_drawings LIKE 'geojson_url'")->fetch(PDO::FETCH_NUM));
  if ($hasGeojsonUrl) {
    $dr = $conn->prepare("SELECT id,name,geojson,geojson_url,created_at FROM project_drawings WHERE tematik_id=:tid ORDER BY id ASC");
  } else {
    $dr = $conn->prepare("SELECT id,name,geojson,created_at FROM project_drawings WHERE tematik_id=:tid ORDER BY id ASC");
  }
  $dr->execute([':tid'=>$id]);
  $drawRows = $dr->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch(Throwable $e){ $drawRows=[]; }

/* ===== Payload PHP → JS ===== */
$title   = (string)($cfg['title'] ?? ('Tematik #'.$id));
$attr    = (string)($cfg['attribute'] ?? '');
$method  = (string)($cfg['method'] ?? 'quantile');
$classes = (int)($cfg['classes'] ?? 5);
$breaks  = $cfg['breaks_json'] ?? null;
$colors  = $cfg['colors_json'] ?? null;

$breaksJS = json_encode($breaks ? json_decode((string)$breaks,true) : null);
$colorsJS = json_encode($colors ? json_decode((string)$colors,true) : null);
$filename = $layer['filename'] ?? null; // penting buat fallback file layer

$layerId   = isset($layer['id']) ? (int)$layer['id'] : 0;
$layerName = isset($layer['name']) ? (string)$layer['name'] : '';

$layerGeoJS = 'null';
if ($layerGeoText) {
  $decoded = json_decode($layerGeoText, true);
  if (is_array($decoded)) $layerGeoJS = json_encode($decoded, JSON_UNESCAPED_UNICODE);
}

/* ===== Siapkan data drawing (prioritas DB → file lokal → fetch URL) ===== */
$drawsArr = [];
$drawMeta = [];
$docRoot  = rtrim($_SERVER['DOCUMENT_ROOT'] ?? '', '/');

foreach ($drawRows as $r) {
  $geoUrl = isset($r['geojson_url']) ? (string)$r['geojson_url'] : null;
  $geoDB  = isset($r['geojson']) ? (string)$r['geojson'] : null;

  // Deteksi URL absolut
  $isAbs = is_string($geoUrl) && preg_match('~^https?://~i', $geoUrl);

  // Normalisasi: jadikan relatif dengan leading slash
  if ($geoUrl && !$isAbs) {
    $geoUrl = '/' . ltrim($geoUrl, '/');
  }

  // Tambahan: perbaiki path lama yang masih /uploads/<file>.geojson → coba /uploads/geojson/<file>.geojson
  $altUrl = null;
  if ($geoUrl && !$isAbs && preg_match('~^/uploads/([^/]+\.geojson)$~i', $geoUrl, $m)) {
    $altUrl = '/uploads/geojson/' . $m[1];
  }

  // Coba pakai JSON dari DB dulu
  $decoded = ($geoDB !== '' ? json_decode($geoDB, true) : null);

  // Fallback server-side: baca file fisik bila DB kosong/gagal decode
  if (!is_array($decoded) && $geoUrl && !$isAbs && $docRoot) {
    $abs = $docRoot . $geoUrl; // DOCUMENT_ROOT + path publik
    if (is_file($abs) && is_readable($abs)) {
      $txt = @file_get_contents($abs);
      if ($txt !== false) {
        $tmp = json_decode($txt, true);
        if (is_array($tmp)) { $decoded = $tmp; }
      }
    }
    // Tambahan: coba alternatif /uploads/geojson/<file>.geojson
    if (!is_array($decoded) && $altUrl) {
      $absAlt = $docRoot . $altUrl;
      if (is_file($absAlt) && is_readable($absAlt)) {
        $txt = @file_get_contents($absAlt);
        if ($txt !== false) {
          $tmp = json_decode($txt, true);
          if (is_array($tmp)) {
            $decoded = $tmp;
            $geoUrl  = $altUrl; // sinkronkan URL agar JS juga benar
          }
        }
      }
    }
  }

  $drawsArr[] = [
    'id'   => (int)$r['id'],
    'name' => $r['name'] ?? 'Gambar',
    'geo'  => is_array($decoded) ? $decoded : null,
    'url'  => $geoUrl ?: $altUrl, // pakai URL normalisasi/alternatif kalau ada
  ];

  $drawMeta[] = [
    'id'         => (int)$r['id'],
    'name'       => (string)($r['name'] ?? 'Gambar'),
    'created_at' => (string)($r['created_at'] ?? ''),
  ];
}

$drawsJS    = json_encode($drawsArr, JSON_UNESCAPED_UNICODE);
$drawMetaJS = json_encode($drawMeta, JSON_UNESCAPED_UNICODE);

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="/assets/leaflet/leaflet.css">
<link rel="stylesheet" href="/assets/leaflet-draw/leaflet.draw.css?v=20251003">
<style>
  #map{ height:72vh }
  .legend{ background:#fff; padding:8px 10px; line-height:1.2; border-radius:8px; box-shadow:0 1px 4px rgba(0,0,0,.1) }
  .legend i{ display:inline-block; width:12px; height:12px; margin-right:6px; vertical-align:middle }
</style>

<div class="container-fluid py-3">
  <div class="d-flex justify-content-between align-items-center mb-2">
    <h1 class="h5 mb-0"><?= h($title) ?></h1>
    <a href="/user/projects/index.php" class="btn btn-sm btn-outline-secondary">Kembali</a>
  </div>

  <div id="map"></div>
</div>

<script src="/assets/leaflet/leaflet.js"></script>
<script>
const DRAWS          = <?= $drawsJS ?>;
const DRAWS_META     = <?= $drawMetaJS ?>;
const ATTR           = <?= json_encode($attr) ?>;
const METHOD         = <?= json_encode($method) ?>;
const CLASSES        = <?= (int)$classes ?>;
const DB_GEO         = <?= $layerGeoJS ?>; // jika kolom layer_geojson.geojson terisi, ini bukan null
const LAYER_FILENAME = <?= json_encode($filename) ?>; // fallback file layer bila DB_GEO null

const map = L.map('map').setView([-6.4,106.2],10);
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {maxZoom:19, attribution:'© OpenStreetMap'}).addTo(map);

function makePoint(latlng){ return L.marker(latlng); }

let anyBounds = null;
function extendBoundsFromLayer(layer){
  try {
    const b = layer.getBounds();
    if (!anyBounds) { anyBounds = b; }
    else { anyBounds = anyBounds.extend(b); }
  } catch(_){}
}

// Render layer utama dari DB (fitur lama)
if (DB_GEO) {
  try {
    const g = L.geoJSON(DB_GEO,{style:{color:'#888',weight:1,fillOpacity:.25}}).addTo(map);
    extendBoundsFromLayer(g);
  } catch(_){}
}

/* === Loader hasil kanvas (prioritas geo dari server; fallback fetch url) === */
(async function loadDraws(){
  for(const d of (Array.isArray(DRAWS)? DRAWS : [])){
    try {
      if (d.geo) {
        const l = L.geoJSON(d.geo,{
          style:{color:'#0ea5e9',weight:2,fillOpacity:0.25},
          pointToLayer: (_f,latlng)=>makePoint(latlng)
        }).addTo(map);
        extendBoundsFromLayer(l);
        continue;
      }
      if (d.url) {
        // fetch url asli, jika gagal dan pattern /uploads/<file>.geojson → coba /uploads/geojson/<file>.geojson
        let r = await fetch(d.url,{cache:'no-store'});
        if (!r.ok && /^\/uploads\/[^/]+\.geojson$/i.test(d.url)) {
          const alt = d.url.replace(/^\/uploads\/([^/]+\.geojson)$/i, '/uploads/geojson/$1');
          r = await fetch(alt,{cache:'no-store'});
          if (r.ok) { d.url = alt; }
        }
        if(!r.ok) continue;
        const geo = await r.json();
        const l = L.geoJSON(geo,{
          style:{color:'#0ea5e9',weight:2,fillOpacity:0.25},
          pointToLayer: (_f,latlng)=>makePoint(latlng)
        }).addTo(map);
        extendBoundsFromLayer(l);
      }
    } catch(e){}
  }

  // Fit ke semua layer jika ada yang tampil
  if (anyBounds) {
    try { map.fitBounds(anyBounds, {maxZoom: 13}); } catch(_){}
  }
})();

/* ===== Fallback BARU: muat file layer jika DB_GEO kosong ===== */
async function tryHead(url){
  try { const r = await fetch(url, { method:'HEAD', cache:'no-store' }); return r.ok; } catch(_) { return false; }
}
async function resolveLayerUrl(filename){
  if (!filename) return null;
  const bases = ['/uploads/geojson/', '/uploads/', '/data/geojson/'];
  for (const b of bases) {
    const u = b + filename;
    if (await tryHead(u)) return u;
    try { const g = await fetch(u, {cache:'no-store'}); if (g.ok) return u; } catch(_) {}
  }
  return null;
}
async function loadLayerFileIfNeeded(){
  if (DB_GEO) return;           // sudah ter-handle oleh fitur lama
  if (!LAYER_FILENAME) return;  // tidak ada file layer → tidak perlu apa-apa

  const url = await resolveLayerUrl(LAYER_FILENAME);
  if (!url) { console.warn('Layer file tidak ditemukan untuk', LAYER_FILENAME); return; }

  try {
    const res = await fetch(url, { cache:'no-store' });
    if (!res.ok) { console.warn('Gagal fetch layer:', url); return; }
    const geo = await res.json();

    const layer = L.geoJSON(geo, {
      style:{ color:'#888', weight:1, fillOpacity:0.25 },
    }).addTo(map);

    extendBoundsFromLayer(layer);
    if (anyBounds) { try { map.fitBounds(anyBounds, { maxZoom: 13 }); } catch(_) {} }
  } catch (e) {
    console.warn('Gagal render layer:', e);
  }
}
loadLayerFileIfNeeded();
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
