<?php
declare(strict_types=1);
error_reporting(E_ALL); ini_set('display_errors','0');
header('Cache-Control: no-store'); // SOP: halaman GET dengan UI harus no-store

require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/constants.php';
require_once __DIR__ . '/../includes/auth.php';

if (!isset($conn) && isset($pdo) && $pdo instanceof PDO) { $conn = $pdo; }
if (session_status() !== PHP_SESSION_ACTIVE) session_start();

function h(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

// --- ambil id
$id = isset($_GET['id']) && ctype_digit((string)$_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) { http_response_code(400); echo 'Bad request'; exit; }

// --- cek kolom dinamis (kompat skema lama/baru)
$hasFilename  = false;
$hasSizeBytes = false;
$hasGeojson   = false;
$hasCreatedAt = false;
$hasUploadedAt= false;

try { $r=$conn->query("SHOW COLUMNS FROM layer_geojson LIKE 'filename'");    $hasFilename  = (bool)($r && $r->fetch(PDO::FETCH_NUM)); } catch(Throwable $e){}
try { $r=$conn->query("SHOW COLUMNS FROM layer_geojson LIKE 'size_bytes'");  $hasSizeBytes = (bool)($r && $r->fetch(PDO::FETCH_NUM)); } catch(Throwable $e){}
try { $r=$conn->query("SHOW COLUMNS FROM layer_geojson LIKE 'geojson'");     $hasGeojson   = (bool)($r && $r->fetch(PDO::FETCH_NUM)); } catch(Throwable $e){}
try { $r=$conn->query("SHOW COLUMNS FROM layer_geojson LIKE 'created_at'");  $hasCreatedAt = (bool)($r && $r->fetch(PDO::FETCH_NUM)); } catch(Throwable $e){}
try { $r=$conn->query("SHOW COLUMNS FROM layer_geojson LIKE 'uploaded_at'"); $hasUploadedAt= (bool)($r && $r->fetch(PDO::FETCH_NUM)); } catch(Throwable $e){}

// --- pilih kolom yang akan di-select
$cols = ['id','name'];
$cols[] = $hasFilename   ? 'filename'                        : "NULL AS filename";
$cols[] = $hasSizeBytes  ? 'size_bytes'                      : "NULL AS size_bytes";
$cols[] = $hasGeojson    ? 'geojson'                         : "NULL AS geojson";
if ($hasCreatedAt && $hasUploadedAt) { $cols[] = 'COALESCE(created_at,uploaded_at) AS created_at_alias'; }
elseif ($hasCreatedAt)               { $cols[] = 'created_at AS created_at_alias'; }
elseif ($hasUploadedAt)              { $cols[] = 'uploaded_at AS created_at_alias'; }
else                                 { $cols[] = 'NULL AS created_at_alias'; }

$sql = "SELECT ".implode(',', $cols)." FROM layer_geojson WHERE id=:id LIMIT 1";
$st  = $conn->prepare($sql);
$st->bindValue(':id', $id, PDO::PARAM_INT);
$st->execute();
$row = $st->fetch(PDO::FETCH_ASSOC);

if (!$row) { http_response_code(404); echo 'Layer not found'; exit; }

// --- cari URL publik untuk file (kalau filename ada)
$publicUrl = null;
$filename  = $row['filename'] ?? null;

if ($filename) {
  $filename = (string)$filename;
  // kandidat path fisik -> publik
  $candidates = [
    ['fs' => __DIR__ . '/../../uploads/' . $filename,        'url' => '/uploads/' . $filename],
    ['fs' => __DIR__ . '/../../uploads/geojson/' . $filename,'url' => '/uploads/geojson/' . $filename],
    ['fs' => __DIR__ . '/../../data/geojson/' . $filename,   'url' => '/data/geojson/' . $filename],
  ];
  foreach ($candidates as $c) {
    if (is_file($c['fs'])) { $publicUrl = $c['url']; break; }
  }
}

// --- helper format size
function formatBytesSafe($bytes): string {
  $n = (int)$bytes;
  if ($n <= 0) return '0 B';
  $units=['B','KB','MB','GB','TB']; $pow=(int)floor(log($n,1024)); $pow=min($pow,count($units)-1);
  $val = $n / (1 << (10*$pow));
  return number_format($val,1).' '.$units[$pow];
}

// --- include header (UI konsisten) => memuat override pin SVG global
include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="/assets/leaflet/leaflet.css">
<style>
  #map { height: 72vh; border-radius: 12px; overflow: hidden; }
  .legend { background:#fff;padding:8px 10px;border-radius:8px;box-shadow:0 1px 4px rgba(0,0,0,.1);line-height:1.2 }
</style>

<div class="d-flex align-items-center justify-content-between mb-3">
  <div>
    <h2 class="h4 mb-0">Preview Layer</h2>
    <div class="text-muted small">Lihat cepat layer GeoJSON sebelum dipakai di Peta Tematik.</div>
  </div>
  <div class="btn-group">
    <a href="/user/layers/index.php" class="btn btn-outline-secondary">Kembali</a>
    <a href="/user/projects/tematik_new.php?layer_id=<?= (int)$row['id'] ?>" class="btn btn-primary">Pakai untuk Peta Tematik</a>
  </div>
</div>

<div class="row g-3">
  <div class="col-lg-8">
    <div id="map" class="card"></div>
  </div>
  <div class="col-lg-4">
    <div class="card p-3 h-100">
      <div class="d-flex justify-content-between align-items-start mb-2">
        <div>
          <div class="text-muted">Layer</div>
          <h5 class="mb-0">#<?= (int)$row['id'] ?> — <?= h($row['name'] ?: '(Tanpa Nama)') ?></h5>
        </div>
      </div>
      <div class="small text-muted">
        <?php if ($filename): ?>
          <div><span class="text-white">Filename:</span> <code><?= h($filename) ?></code></div>
        <?php endif; ?>
        <?php if (!empty($row['size_bytes'])): ?>
          <div><span class="text-white">Ukuran:</span> <?= h(formatBytesSafe($row['size_bytes'])) ?></div>
        <?php endif; ?>
        <?php if (!empty($row['created_at_alias'])): ?>
          <div><span class="text-white">Dibuat:</span> <?= h((string)$row['created_at_alias']) ?></div>
        <?php endif; ?>
      </div>
      <hr>
      <div class="small">
        <div class="fw-semibold mb-1">Ringkas GeoJSON</div>
        <ul id="metaList" class="mb-0"></ul>
      </div>
    </div>
  </div>
</div>

<script src="/assets/leaflet/leaflet.js"></script>
<script>
/* Catatan:
   Header global sudah override default L.marker menjadi pin SVG.
   Di sini kita pastikan point features pakai L.marker, dan kalau override
   belum terpasang (race condition), kita pakai fallback DivIcon SVG lokal.
*/

// (Opsional) path PNG default — aman dibiarkan untuk kompat (tak mempengaruhi pin SVG)
L.Icon.Default.mergeOptions({
  iconUrl: '/assets/leaflet/images/marker-icon.png',
  iconRetinaUrl: '/assets/leaflet/images/marker-icon-2x.png',
  shadowUrl: '/assets/leaflet/images/marker-shadow.png'
});

// Fallback DivIcon SVG lokal (mirip header) — dipakai bila default belum jadi 'svg-pin'
const LocalPinIcon = L.divIcon({
  className: 'svg-pin',
  html: "<svg xmlns='http://www.w3.org/2000/svg' width='25' height='41' viewBox='0 0 25 41'><path d='M12.5 0C5.6 0 0 5.6 0 12.5c0 9.4 12.5 28.5 12.5 28.5S25 21.9 25 12.5C25 5.6 19.4 0 12.5 0z' fill='#EA4335' stroke='#0B1220' stroke-width='1'/><circle cx='12.5' cy='12.5' r='5' fill='#fff'/></svg>",
  iconSize: [25, 41],
  iconAnchor: [12, 41],
  popupAnchor: [1, -34]
});

// Helper: apakah default marker sudah jadi pin SVG dari header?
function defaultIsPin() {
  try {
    const ic = L.Marker.prototype && L.Marker.prototype.options && L.Marker.prototype.options.icon;
    return !!(ic && ic.options && ic.options.className === 'svg-pin');
  } catch (e) { return false; }
}

const map = L.map('map');
try {
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: '&copy; OpenStreetMap contributors', maxZoom: 19
  }).addTo(map);
  map.setView([-6.4,106.2], 10);
} catch(e) {
  L.tileLayer('', { attribution:'' }).addTo(map);
}

// Sumber data: prioritas URL publik, fallback ke inline (legacy)
const PUBLIC_URL = <?= $publicUrl ? json_encode($publicUrl) : 'null' ?>;
const INLINE_GEOJSON = <?= ($publicUrl===null && !empty($row['geojson'])) ? json_encode($row['geojson']) : 'null' ?>;

function summarizeGeojson(obj) {
  // Tampilkan ringkas di panel kanan
  const ul = document.getElementById('metaList');
  ul.innerHTML = '';
  function li(s){ const el=document.createElement('li'); el.textContent=s; ul.appendChild(el); }
  if (!obj) { li('Tidak ada data GeoJSON.'); return; }
  let type = obj.type || (obj.geometry && obj.geometry.type) || '-';
  li('Type: ' + type);
  if (Array.isArray(obj.features)) {
    li('Features: ' + obj.features.length);
    // kumpulkan keys properti
    const keys = new Set();
    for (const f of obj.features) {
      const p = f && f.properties || {};
      for (const k in p) keys.add(k);
      if (keys.size > 30) break; // batasi
    }
    if (keys.size) li('Property keys (contoh): ' + Array.from(keys).slice(0,10).join(', '));
  }
}

function addGeojsonToMap(geo) {
  const layer = L.geoJSON(geo, {
    style: function () {
      return { color:'#4f46e5', weight:1, fillColor:'#22c55e', fillOpacity:0.25 };
    },
    pointToLayer: function (_f, latlng) {
      // Pakai Marker (pin). Jika override global belum aktif, pakai fallback DivIcon SVG.
      return defaultIsPin() ? L.marker(latlng) : L.marker(latlng, { icon: LocalPinIcon });
    },
    onEachFeature: function (f, lyr) {
      try {
        const p = f.properties || {};
        const name = p.name || p.nama || p.desa || p.DESA || '';
        const kv = [];
        const showKeys = Object.keys(p).slice(0, 8);
        for (const k of showKeys) kv.push(`<div><b>${k}</b>: ${String(p[k])}</div>`);
        lyr.bindPopup(`<div style="min-width:220px"><div><b>${name}</b></div>${kv.join('')}</div>`);
      } catch(e){}
    }
  }).addTo(map);
  try { map.fitBounds(layer.getBounds(), {maxZoom: 14}); } catch(e) {}
  summarizeGeojson(geo);
}

(async function init(){
  if (PUBLIC_URL) {
    try {
      const res = await fetch(PUBLIC_URL);
      if (!res.ok) throw new Error('HTTP '+res.status);
      const geo = await res.json();
      addGeojsonToMap(geo);
      return;
    } catch(e) {
      console.warn('Gagal fetch file, fallback ke inline jika ada.', e);
    }
  }
  if (INLINE_GEOJSON) {
    try {
      const geo = JSON.parse(INLINE_GEOJSON);
      addGeojsonToMap(geo);
      return;
    } catch(e) {
      console.error('GeoJSON inline tidak valid.');
    }
  }
  // jika sampai sini, gagal semua
  summarizeGeojson(null);
  alert('GeoJSON tidak ditemukan. Pastikan berkas ada di /uploads, /uploads/geojson, atau /data/geojson; atau kolom geojson terisi.');
})();
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
