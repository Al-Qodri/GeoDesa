<?php
declare(strict_types=1);
error_reporting(E_ALL); ini_set('display_errors','0');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/constants.php';
require_once __DIR__ . '/../includes/auth.php';

if (!isset($conn) && isset($pdo) && $pdo instanceof PDO) { $conn = $pdo; }

$id = (int)($_GET['id'] ?? 0);
$st = $conn->prepare("SELECT p.id,p.name,p.slug,p.description,p.config,p.is_public,p.layer_id,l.name AS layer_name
                      FROM layer_project p JOIN layer_geojson l ON l.id=p.layer_id WHERE p.id=?");
$st->execute([$id]);
$prj = $st->fetch(PDO::FETCH_ASSOC);
if (!$prj) { http_response_code(404); exit('Proyek tidak ditemukan'); }

include __DIR__ . '/../includes/header.php';
?>
<h2 class="h4 mb-1">Proyek: <?= htmlspecialchars($prj['name']) ?></h2>
<div class="text-muted small mb-3">Layer sumber: <?= htmlspecialchars($prj['layer_name']) ?> • Slug: <code><?= htmlspecialchars($prj['slug']) ?></code></div>
<?php if (!empty($prj['description'])): ?>
  <div class="card p-3 mb-3"><div><?= htmlspecialchars($prj['description']) ?></div></div>
<?php endif; ?>

<?php /* …(bagian atas file kamu biarkan)… */ ?>
<div class="card p-3 mb-3">
  <div class="d-flex flex-wrap gap-2">
    <a class="btn btn-outline-light" href="/user/projects/index.php">&larr; Daftar Proyek</a>
    <?php
      $pub = !empty($prj['is_public']);
      $slug = (string)$prj['slug'];
    ?>
    <?php if ($pub): ?>
      <a class="btn btn-success" target="_blank" href="/projects/public.php?slug=<?= urlencode($slug) ?>">Buka Publik</a>
    <?php else: ?>
      <span class="text-muted">Proyek belum dipublish.</span>
    <?php endif; ?>
  </div>
</div>
<?php /* …(lanjutan file kamu biarkan)… */ ?>

<div class="card p-2 mb-3">
  <div id="map" style="height:75vh;border-radius:10px"></div>
</div>

<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
function hashColor(str){
  let h=0; for(let i=0;i<str.length;i++){ h = (h<<5)-h + str.charCodeAt(i); h|=0; }
  const r = (h>>16)&255, g=(h>>8)&255, b=h&255;
  const c = (v)=>('0'+(Math.abs(v)%256).toString(16)).slice(-2);
  return '#'+c(r)+c(g)+c(b);
}

document.addEventListener('DOMContentLoaded', async () => {
  const cfg = <?= json_encode(json_decode((string)$prj['config'], true) ?: [], JSON_UNESCAPED_UNICODE) ?>;
  const layerId = <?= (int)$prj['layer_id'] ?>;

  const map = L.map('map').setView([-6.5, 106], 9);
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {maxZoom: 19, attribution: '&copy; OpenStreetMap'}).addTo(map);

  const res = await fetch('/user/api/layer_single.php?id='+layerId);
  const gj = await res.json();

  const styleFn = (f) => {
    const base = { color: cfg.color || '#22c55e', weight: cfg.weight||2, fillOpacity: cfg.fillOpacity ?? 0.2 };
    if (cfg.mode === 'category' && cfg.property) {
      const val = (f && f.properties && f.properties[cfg.property]) ?? '';
      return { ...base, color: hashColor(String(val)), fillOpacity: cfg.fillOpacity ?? 0.2 };
    }
    return base;
  };

  const lyr = L.geoJSON(gj, { style: styleFn }).addTo(map);

  try { const b = lyr.getBounds(); if (b.isValid()) map.fitBounds(b.pad(0.1)); } catch(e){}

  // Legend (simple)
  if (cfg.mode === 'category' && cfg.property) {
    const legend = L.control({position:'bottomright'});
    legend.onAdd = function () {
      const div = L.DomUtil.create('div','info legend');
      div.style.background='#0f172a'; div.style.color='#eaf2ff'; div.style.padding='8px 10px'; div.style.borderRadius='10px'; div.style.border='1px solid #1e2a3d';
      div.innerHTML = `<div style="font-weight:700;margin-bottom:6px">${cfg.legendTitle || 'Legenda'} (${cfg.property})</div>` +
                      `<div class="small" style="opacity:.85">Warna dihasilkan otomatis per kategori.</div>`;
      return div;
    };
    legend.addTo(map);
  }
});
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>
