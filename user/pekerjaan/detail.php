<?php
declare(strict_types=1);

/**
 * User > Pekerjaan > detail.php
 * Editor Peta berbasis Leaflet + Leaflet.draw
 *
 * SOP:
 * - GET saja (render); header('Cache-Control: no-store')
 * - Guard ROLE_USER (user/includes/auth.php)
 * - CSRF token dipakai pada semua POST (via modal form, AJAX fetch FormData)
 * - Cek kepemilikan project → user yang login
 *
 * Ketergantungan:
 * - includes/config.php (+ PDO $conn)
 * - includes/constants.php
 * - includes/csrf.php (untuk token)
 * - includes/helpers.php (e())
 * - user/includes/auth.php (guard)
 * - DB tables: projects, layers, layer_fields, features (dibuat via ensure_tables())
 *
 * Catatan:
 * - Geometri disimpan di features.geom_json (GeoJSON Geometry object)
 * - Properties disimpan di features.properties (JSON)
 * - Layer visibility & urutan mengikuti tabel layers
 * - Create/Update/Delete fitur dilakukan ke /user/pekerjaan/actions/features.php
 */

header('Cache-Control: no-store');

require_once __DIR__ . '/../../includes/csrf.php';       // session + csrf_token()
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/constants.php';
require_once __DIR__ . '/../../includes/helpers.php';
require_once __DIR__ . '/../includes/auth.php';          // guard ROLE_USER

if (!function_exists('e')) { function e($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); } }

/* ---------- bootstrap tables if missing (MySQL) ---------- */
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
if (!($conn instanceof PDO)) { http_response_code(500); exit('Database belum siap.'); }
ensure_tables($conn);

/* ---------- get & validate ---------- */
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$userId    = (int)($_SESSION['user_id'] ?? 0);
$projectId = (int)($_GET['id'] ?? 0);
if ($userId <= 0 || $projectId <= 0) { header('Location: /user/pekerjaan/index.php'); exit; }

/* ---------- fetch project ---------- */
$st = $conn->prepare("SELECT id, owner_id, name, description, status FROM projects WHERE id=? LIMIT 1");
$st->execute([$projectId]);
$proj = $st->fetch(PDO::FETCH_ASSOC);
if (!$proj || (int)$proj['owner_id'] !== $userId) { header('Location: /user/pekerjaan/index.php'); exit; }

/* ---------- fetch layers ---------- */
$st = $conn->prepare("SELECT id, name, geom_type, visible, order_index FROM layers WHERE project_id=? ORDER BY order_index ASC, id ASC");
$st->execute([$projectId]);
$layers = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

/* ---------- fetch schema per layer ---------- */
$schemaByLayer = [];
if ($layers) {
  $layerIds = array_map(fn($l)=> (int)$l['id'], $layers);
  $in = implode(',', array_fill(0, count($layerIds), '?'));
  $st = $conn->prepare("SELECT layer_id, name, type, required, default_value, enum_values, order_index
                         FROM layer_fields WHERE layer_id IN ($in)
                         ORDER BY layer_id ASC, order_index ASC, id ASC");
  $st->execute($layerIds);
  while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
    $lid = (int)$r['layer_id'];
    $schemaByLayer[$lid] = $schemaByLayer[$lid] ?? [];
    $schemaByLayer[$lid][] = $r;
  }
}

/* ---------- fetch features per layer & encode as GeoJSON FeatureCollection ---------- */
function to_feature(array $row, string $layerName): ?array {
  $geom = json_decode((string)$row['geom_json'], true);
  if (!is_array($geom) || !isset($geom['type'])) return null;
  $props = $row['properties'] ? json_decode((string)$row['properties'], true) : [];
  if (!is_array($props)) $props = [];
  $props['_fid']   = (int)$row['id'];
  $props['_layer'] = $layerName;
  return ['type'=>'Feature', 'properties'=>$props, 'geometry'=>$geom];
}

$fcByLayer = [];
foreach ($layers as $ly) {
  $lid = (int)$ly['id'];
  $st = $conn->prepare("SELECT id, properties, geom_json, created_at, updated_at FROM features WHERE layer_id=? ORDER BY id ASC");
  $st->execute([$lid]);
  $features = [];
  while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
    $f = to_feature($r, (string)$ly['name']);
    if ($f) $features[] = $f;
  }
  $fcByLayer[$lid] = ['type'=>'FeatureCollection', 'features'=>$features];
}

/* ---------- data for JS ---------- */
$jsLayers  = json_encode($layers, JSON_UNESCAPED_UNICODE);
$jsSchemas = json_encode($schemaByLayer, JSON_UNESCAPED_UNICODE);
$jsFCs     = json_encode($fcByLayer, JSON_UNESCAPED_UNICODE);
$csrf      = csrf_token();

?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Editor Peta — <?= e((string)$proj['name']) ?> | citradesa</title>

  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" rel="stylesheet" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
  <link href="https://cdn.jsdelivr.net/npm/leaflet-draw@1.0.4/dist/leaflet.draw.css" rel="stylesheet">
  <style>
    html,body{height:100%}
    body{background:#f6f7fb}
    .container-wide{max-width: 1400px}
    #map{height: calc(100vh - 140px); background:#e9ecef}
    .sidebar{width: 360px}
    .code{font-family: ui-monospace,SFMono-Regular,Menlo,Consolas,monospace}
    .badge-geom{font-family: ui-monospace,Menlo,Consolas,monospace}
  </style>
</head>
<body>
<nav class="navbar navbar-expand-lg bg-white border-bottom">
  <div class="container container-wide">
    <a class="navbar-brand" href="/user/dashboard.php">citradesa</a>
    <div class="ms-3 me-auto small text-muted">Proyek: <strong><?= e((string)$proj['name']) ?></strong> · Status: <?= e((string)$proj['status']) ?></div>
    <div class="d-flex gap-2">
      <a class="btn btn-sm btn-outline-secondary" href="/user/pekerjaan/actions/layers.php?project_id=<?= (int)$projectId ?>">Kelola Layer</a>
      <a class="btn btn-sm btn-outline-secondary" href="/user/pekerjaan/actions/export.php?project_id=<?= (int)$projectId ?>">Ekspor</a>
      <a class="btn btn-sm btn-outline-secondary" href="/user/logout.php">Keluar</a>
    </div>
  </div>
</nav>

<input type="hidden" id="_csrf_source" value="<?= e($csrf) ?>">

<main class="container container-wide my-3">
  <div class="row g-3">
    <!-- Sidebar -->
    <div class="col-lg-4 col-xl-3">
      <div class="card sidebar">
        <div class="card-header">Agenda Peta</div>
        <div class="card-body">
          <?php if (!$layers): ?>
            <div class="alert alert-warning mb-0">Belum ada layer. Buat di menu <em>Kelola Layer</em>.</div>
          <?php else: ?>
            <div class="mb-2">
              <label class="form-label">Layer Aktif (untuk digitizing)</label>
              <div id="activeLayerList" class="vstack gap-2"></div>
            </div>
            <hr>
            <div class="mb-2">
              <label class="form-label">Visibilitas Layer</label>
              <div id="visibleLayerList" class="vstack gap-2"></div>
            </div>
            <div class="d-grid gap-2 mt-3">
              <button class="btn btn-primary" id="btnDraw">Tambah Fitur di Layer Aktif</button>
              <a class="btn btn-outline-secondary" href="/user/pekerjaan/actions/features.php?layer_id=" id="btnManage">Kelola Fitur (tabel)</a>
            </div>
            <div class="mt-3 small text-muted">
              • Tipe geometri mengikuti layer (Point/LineString/Polygon).<br>
              • Klik fitur di peta untuk edit/hapus.
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- Map -->
    <div class="col-lg-8 col-xl-9">
      <div id="map" class="rounded border"></div>
    </div>
  </div>
</main>

<!-- Modal: Form Fitur (Create/Update) -->
<div class="modal fade" id="featureModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <form class="modal-content" id="featureForm">
      <div class="modal-header">
        <h5 class="modal-title" id="featureModalTitle">Tambah Fitur</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" name="_csrf" id="csrfIn">
        <input type="hidden" name="op" id="opIn" value="create">
        <input type="hidden" name="layer_id" id="layerIdIn" value="">
        <input type="hidden" name="feature_id" id="featureIdIn" value="">
        <div class="mb-3">
          <label class="form-label">Geometry (GeoJSON)</label>
          <textarea class="form-control code" name="geometry" id="geometryIn" rows="4" readonly required></textarea>
          <div class="form-text">Diisi otomatis dari hasil digitizing.</div>
        </div>
        <div id="propsWrap" class="row g-3"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-danger me-auto d-none" id="btnDelete">Hapus</button>
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
        <button class="btn btn-primary" id="btnSave">Simpan</button>
      </div>
    </form>
  </div>
</div>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script src="https://cdn.jsdelivr.net/npm/leaflet-draw@1.0.4/dist/leaflet.draw.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
/* ---------- Boot data from PHP ---------- */
const PROJECT_ID = <?= (int)$projectId ?>;
const LAYERS  = <?= $jsLayers ?: '[]' ?>;
const SCHEMAS = <?= $jsSchemas ?: '{}' ?>;
const FCS     = <?= $jsFCs ?: '{}' ?>;
const CSRF    = document.getElementById('_csrf_source').value;

/* ---------- UI refs ---------- */
const activeList = document.getElementById('activeLayerList');
const visibleList= document.getElementById('visibleLayerList');
const btnDraw    = document.getElementById('btnDraw');
const btnManage  = document.getElementById('btnManage');

/* ---------- Map ---------- */
const map = L.map('map').setView([-6.4, 106.0], 11);
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
  attribution:'&copy; OpenStreetMap contributors'
}).addTo(map);

/* ---------- Layer groups ---------- */
const layerGroups = {};      // lid -> L.GeoJSON
let   activeLayerId = null;  // lid
let   drawControl = null;
let   drawnTemp = null;

/* ---------- build UI lists ---------- */
function setManageLink(lid){
  btnManage.href = '/user/pekerjaan/actions/features.php?layer_id=' + (lid || '');
}
function buildSidebar(){
  activeList.innerHTML = '';
  visibleList.innerHTML = '';
  LAYERS.forEach((ly, idx) => {
    const lid = ly.id;
    // radio active
    const wrapR = document.createElement('div');
    wrapR.className = 'form-check';
    wrapR.innerHTML = `
      <input class="form-check-input" type="radio" name="activeLayer" id="act_${lid}" value="${lid}" ${idx===0?'checked':''}>
      <label class="form-check-label" for="act_${lid}">
        ${ly.name} <span class="badge text-bg-light badge-geom">${ly.geom_type}</span>
      </label>
    `;
    wrapR.querySelector('input').addEventListener('change', ()=>{
      activeLayerId = lid;
      setManageLink(lid);
      installDrawForActive();
    });
    activeList.appendChild(wrapR);

    // checkbox visible
    const wrapC = document.createElement('div');
    wrapC.className = 'form-check form-switch';
    wrapC.innerHTML = `
      <input class="form-check-input" type="checkbox" id="vis_${lid}" ${ly.visible==1?'checked':''}>
      <label class="form-check-label" for="vis_${lid}">${ly.name}</label>
    `;
    wrapC.querySelector('input').addEventListener('change', (e)=>{
      const on = e.target.checked;
      const g = layerGroups[lid];
      if (g) { if (on) map.addLayer(g); else map.removeLayer(g); }
    });
    visibleList.appendChild(wrapC);

    if (idx===0) activeLayerId = lid;
  });
  setManageLink(activeLayerId);
}

/* ---------- build GeoJSON layers ---------- */
function onFeatureClick(lid, fProps, layer){
  // open edit modal with existing properties + geometry
  const fid = fProps._fid;
  const geom = layer.toGeoJSON().geometry; // Geometry-only
  openFeatureModal('update', lid, fid, geom, fProps);
}
function buildLayers(){
  LAYERS.forEach(ly => {
    const lid = ly.id;
    const fc = FCS[lid] || {type:'FeatureCollection', features:[]};
    const gj = L.geoJSON(fc, {
      onEachFeature: (feature, layer) => {
        layer.on('click', ()=> onFeatureClick(lid, feature.properties||{}, layer));
      },
      style: {color:'#0d6efd', weight:2, opacity:0.8, fillOpacity:0.2}
    });
    layerGroups[lid] = gj;
    if (ly.visible==1) gj.addTo(map);
  });

  // fit bounds if any features exist
  const all = L.featureGroup(Object.values(layerGroups));
  try {
    const b = all.getBounds();
    if (b.isValid()) map.fitBounds(b.pad(0.1));
  } catch(e){}
}

/* ---------- Leaflet.draw for active layer ---------- */
function installDrawForActive(){
  if (!activeLayerId) return;
  if (drawControl) { map.removeControl(drawControl); drawControl = null; }

  const active = LAYERS.find(x => x.id===activeLayerId);
  if (!active) return;

  const opts = {
    position: 'topright',
    draw: {
      marker: false,
      polyline: false,
      polygon: false,
      circle: false,
      rectangle: false,
      circlemarker: false
    },
    edit: false
  };

  switch (active.geom_type) {
    case 'Point':
    case 'MultiPoint': opts.draw.marker = true; break;
    case 'LineString':
    case 'MultiLineString': opts.draw.polyline = true; break;
    default:
      opts.draw.polygon = { showArea: true, allowIntersection: false };
  }

  drawControl = new L.Control.Draw(opts);
  map.addControl(drawControl);
}

map.on(L.Draw.Event.CREATED, function (e) {
  // place temp layer on map for preview (not persisted yet)
  if (drawnTemp) { map.removeLayer(drawnTemp); drawnTemp = null; }
  drawnTemp = e.layer;
  drawnTemp.addTo(map);

  const geom = drawnTemp.toGeoJSON().geometry;
  openFeatureModal('create', activeLayerId, null, geom, {});
});

btnDraw?.addEventListener('click', ()=>{
  if (!activeLayerId) return alert('Pilih layer aktif terlebih dahulu.');
  // Simulasikan klik tombol draw di control; user klik ikon di map juga bisa
  alert('Pilih alat gambar di pojok kanan atas peta (ikon pensil) sesuai tipe layer.');
});

/* ---------- Modal + Form builder ---------- */
const featureModal = new bootstrap.Modal(document.getElementById('featureModal'));
const modalTitle   = document.getElementById('featureModalTitle');
const csrfIn       = document.getElementById('csrfIn');
const opIn         = document.getElementById('opIn');
const layerIdIn    = document.getElementById('layerIdIn');
const featureIdIn  = document.getElementById('featureIdIn');
const geometryIn   = document.getElementById('geometryIn');
const propsWrap    = document.getElementById('propsWrap');
const btnDelete    = document.getElementById('btnDelete');
const featureForm  = document.getElementById('featureForm');

function inputForField(f, value){
  const name = f.name;
  const req  = f.required==1 ? 'required' : '';
  const id   = 'f_'+name;
  const label= `<label class="form-label" for="${id}">${name} ${req?'<span class="text-danger">*</span>':''}</label>`;
  let ctl = '';

  switch (f.type) {
    case 'number':
      ctl = `<input class="form-control" id="${id}" type="number" step="any" name="prop[${name}]" value="${value ?? ''}" ${req}>`;
      break;
    case 'date':
      ctl = `<input class="form-control" id="${id}" type="date" name="prop[${name}]" value="${value ?? ''}" ${req}>`;
      break;
    case 'bool':
      const checked = (value===true || value==='1' || value==='on' || value==='true') ? 'checked' : '';
      ctl = `<div class="form-check"><input class="form-check-input" id="${id}" type="checkbox" name="prop[${name}]" ${checked}><label class="form-check-label" for="${id}">Ya</label></div>`;
      break;
    case 'enum':
      let opts = [];
      try { opts = JSON.parse(f.enum_values||'[]') || []; } catch(e){}
      ctl = `<select class="form-select" id="${id}" name="prop[${name}]" ${req}>
              <option value="">— pilih —</option>
              ${opts.map(o=>`<option value="${o}" ${o===(value??'')?'selected':''}>${o}</option>`).join('')}
            </select>`;
      break;
    default:
      ctl = `<input class="form-control" id="${id}" name="prop[${name}]" value="${value ?? (f.default_value ?? '')}" ${req}>`;
  }
  return `<div class="col-md-4">${label}${ctl}<div class="form-text">${f.type}</div></div>`;
}

function openFeatureModal(mode, lid, fid, geometry, props){
  const schema = SCHEMAS[lid] || [];
  modalTitle.textContent = (mode==='create') ? 'Tambah Fitur' : `Edit Fitur #${fid}`;
  csrfIn.value      = CSRF;
  opIn.value        = (mode==='create') ? 'create' : 'update';
  layerIdIn.value   = lid || '';
  featureIdIn.value = fid || '';
  geometryIn.value  = JSON.stringify(geometry);

  // build property inputs
  propsWrap.innerHTML = '';
  if (schema.length === 0) {
    propsWrap.innerHTML = `<div class="col-12"><div class="alert alert-warning mb-0">Layer ini belum memiliki schema field.</div></div>`;
  } else {
    propsWrap.innerHTML = schema.map(f => {
      const v = props ? props[f.name] : null;
      return inputForField(f, v);
    }).join('');
  }

  // delete button
  btnDelete.classList.toggle('d-none', mode!=='update');
  btnDelete.onclick = async ()=>{
    if (!confirm('Hapus fitur ini?')) return;
    const fd = new FormData();
    fd.set('_csrf', CSRF);
    fd.set('op', 'delete');
    fd.set('layer_id', String(lid));
    fd.set('feature_id', String(fid));
    try {
      const res = await fetch('/user/pekerjaan/actions/features.php', { method:'POST', body: fd, credentials: 'same-origin' });
      if (!res.ok) throw new Error('Gagal hapus');
      featureModal.hide();
      location.reload();
    } catch(err){ alert('Gagal menghapus: '+err.message); }
  };

  featureModal.show();
}

/* ---------- submit form (create/update) ---------- */
featureForm.addEventListener('submit', async (ev)=>{
  ev.preventDefault();
  const fd = new FormData(featureForm);
  try {
    const res = await fetch('/user/pekerjaan/actions/features.php', { method: 'POST', body: fd, credentials: 'same-origin' });
    if (!res.ok) throw new Error('Gagal simpan (status '+res.status+')');
    featureModal.hide();
    location.reload();
  } catch (err) {
    alert('Gagal menyimpan: ' + err.message);
  }
});

/* ---------- init ---------- */
if (LAYERS.length === 0) {
  // noop
} else {
  buildSidebar();
  buildLayers();
  installDrawForActive();
}
</script>
</body>
</html>
