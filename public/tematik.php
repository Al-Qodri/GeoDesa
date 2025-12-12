<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/config.php';
header('Cache-Control: no-store');

$id   = isset($_GET['id']) && ctype_digit((string)$_GET['id']) ? (int)$_GET['id'] : 0;
$slug = isset($_GET['slug']) ? strtolower(trim((string)$_GET['slug'])) : '';

if ($id <= 0) { http_response_code(404); exit('Not Found'); }
if (!isset($conn) || !($conn instanceof PDO)) { http_response_code(500); exit('DB not ready'); }

function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function fmtDate(?string $d): string { return $d ? date('d M Y', strtotime($d)) : '—'; }

/* --- ambil info user (opsional, untuk backlink) --- */
$userDisp = $slug ?: 'pengguna';
if ($slug !== '' && preg_match('/^[a-z0-9\-]{3,64}$/', $slug)) {
  try {
    $u = $conn->prepare('SELECT COALESCE(NULLIF(name,""), NULLIF(username,""), share_slug) AS disp
                         FROM users WHERE share_slug = :slug LIMIT 1');
    $u->execute([':slug'=>$slug]);
    $ur = $u->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($ur && $ur['disp']) $userDisp = (string)$ur['disp'];
  } catch (Throwable $e) { /* ignore */ }
}
$backUrl = $slug ? '/public/index.php?slug='.rawurlencode($slug) : '/public/index.php';

/* --- metadata tematik --- */
$row = null;
try {
  $st = $conn->prepare(
    'SELECT tm.id, tm.user_id, tm.title, tm.method, tm.classes, tm.attribute, tm.created_at,
            lg.filename AS layer_file
     FROM tematik_maps tm
     LEFT JOIN layer_geojson lg ON lg.id = tm.layer_id
     WHERE tm.id = :id LIMIT 1'
  );
  $st->execute([':id'=>$id]);
  $row = $st->fetch(PDO::FETCH_ASSOC) ?: null;
} catch (Throwable $e) {
  error_log('[public/tematik] meta: '.$e->getMessage());
}
if (!$row) { http_response_code(404); exit('Peta tidak ditemukan'); }

/* --- LOG ANALYTICS --- */
require_once __DIR__ . '/../includes/metrics.php';
log_public_hit($conn, [
  'user_id' => (int)$row['user_id'],
  'slug'    => $slug,
  'map_id'  => (int)$row['id'],
]);

$title   = (string)($row['title'] ?? 'Tanpa Judul');
$method  = strtolower((string)($row['method'] ?? ''));
$classes = is_numeric($row['classes'] ?? null) ? max(3, min(9, (int)$row['classes'])) : 5;
$attr    = trim((string)($row['attribute'] ?? ''));

$pageTitle = 'Peta: '.$title;
$pageDesc  = 'Detail peta tematik milik '.$userDisp;
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title><?= h($pageTitle) ?></title>
  <meta name="description" content="<?= h($pageDesc) ?>">
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <!-- PWA manifest & iOS meta (BARU) -->
  <link rel="manifest" href="/public/manifest.php?slug=<?= urlencode($slug) ?>">
  <meta name="theme-color" content="#0b1220">
  <link rel="apple-touch-icon" href="/public/icons/icon-192.png">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="black">

  <!-- Leaflet core -->
  <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
    integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
  <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"
    integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>

  <!-- Leaflet.draw (ukur jarak/luas) -->
  <link rel="stylesheet" href="https://unpkg.com/leaflet-draw@1.0.4/dist/leaflet.draw.css">
  <script src="https://unpkg.com/leaflet-draw@1.0.4/dist/leaflet.draw.js"></script>

  <!-- Turf.js (hitung geodesic distance/area) -->
  <script src="https://cdn.jsdelivr.net/npm/@turf/turf@6/turf.min.js"></script>

  <!-- leaflet-image (export PNG) -->
  <script src="https://unpkg.com/leaflet-image/leaflet-image.js"></script>

  <style>
    :root{ --bg:#0b1220; --panel:#0e172a; --muted:#94a3b8; --text:#e5e7eb; --line:#1f2937; --btn:#0b1a2a; --btn-b:#1f3b57; --chip:#0b1a2a; }
    *{box-sizing:border-box}
    body{margin:0;background:linear-gradient(180deg,#07101d 0%, #0b1220 100%); color:var(--text); font:400 16px/1.6 system-ui,-apple-system,Segoe UI,Roboto,Ubuntu,Arial}
    a{color:#38bdf8;text-decoration:none}
    a:hover{text-decoration:underline}
    .wrap{max-width:1100px;margin:0 auto;padding:18px}
    .card{background:var(--panel);border:1px solid #0f1a2b;border-radius:14px;padding:14px}
    .row{display:flex;gap:16px;flex-wrap:wrap}
    .col{flex:1 1 0}
    .muted{color:var(--muted)}
    .btn{display:inline-flex;align-items:center;gap:8px;padding:8px 12px;border-radius:999px;border:1px solid var(--btn-b);background:var(--btn);color:#cce7ff}
    .btnbar{display:flex;gap:10px;flex-wrap:wrap}
    #map{width:100%; height:72vh; border-radius:14px; border:1px solid var(--line); box-shadow:0 10px 40px rgba(0,0,0,.35)}
    .meta{display:grid;gap:8px;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));}
    .kv{background:#0b1220;border:1px solid var(--line);border-radius:10px;padding:10px 12px}
    .k{font-size:12px;color:var(--muted)}
    .v{font-weight:700}

    /* Legend */
    .legend{position:absolute; right:12px; bottom:12px; background:#0b1220; color:#e5e7eb; border:1px solid #1f2937; border-radius:10px; padding:10px 12px; font-size:13px; box-shadow:0 10px 30px rgba(0,0,0,.4)}
    .lg-row{display:flex; align-items:center; gap:8px; margin:4px 0}
    .swatch{width:16px; height:16px; border-radius:3px; border:1px solid rgba(255,255,255,.25)}
    .lg-title{font-weight:700; margin-bottom:6px}

    .chip{display:inline-flex;align-items:center;gap:8px;padding:6px 10px;border-radius:999px;background:var(--chip);border:1px solid var(--btn-b);color:#cce7ff;font-size:13px}

    /* Panel tabel atribut */
    #attrPanel .search{width:280px;max-width:100%;padding:8px 10px;border-radius:10px;border:1px solid var(--btn-b);background:#0b1a2a;color:#cce7ff}
    #attrTable{width:100%;border-collapse:collapse;margin-top:10px}
    #attrTable th,#attrTable td{border-bottom:1px solid var(--line);padding:8px 10px;text-align:left}
    #attrTable th{color:#cbd5e1}

    /* ====== (#1) Loading overlay ====== */
    .loading{position:absolute; inset:0; display:flex; align-items:center; justify-content:center; flex-direction:column; background:rgba(11,18,32,.35); backdrop-filter:saturate(140%) blur(2px); border-radius:14px; z-index:500;}
    .spinner{width:26px;height:26px;border-radius:50%;border:3px solid rgba(255,255,255,.25);border-top-color:#fff;animation:spin .9s linear infinite;margin:0 auto 6px;}
    .loading .msg{color:#e5e7eb;font-weight:600}
    @keyframes spin{to{transform:rotate(360deg)}}

    /* ====== (#3) Pin marker ====== */
    .pin-ico{background:transparent;border:0;}
    .pin{position:relative;width:22px;height:22px;transform:translate(-11px,-22px);transition:transform .12s ease;}
    .pin .dot{
      position:absolute;top:2px;left:2px;width:14px;height:14px;border-radius:50%;
      background:var(--c,#38bdf8);border:2px solid #0b1220;
      box-shadow:0 1px 2px rgba(0,0,0,.45), inset 0 1px 1px rgba(255,255,255,.2);
    }
    .pin .tip{
      position:absolute;left:5px;bottom:-3px;width:0;height:0;
      border-left:6px solid transparent;border-right:6px solid transparent;border-top:10px solid var(--c,#38bdf8);
      filter:drop-shadow(0 1px 1px rgba(0,0,0,.6));
    }
    /* ====== (#4) Hover highlight for marker ====== */
    .pin-hover .pin{transform:translate(-11px,-22px) scale(1.15);}

    /* ====== (#8) Label zoom dekat ====== */
    .label-icon{background:transparent;border:0;}
    .label-badge{
      position:relative;left:50%;transform:translate(-50%,-28px);
      white-space:nowrap;font:600 12px/1.2 system-ui,-apple-system,Segoe UI,Roboto,Arial;
      background:rgba(0,0,0,.6);color:#fff;padding:2px 6px;border-radius:6px;
      border:1px solid rgba(255,255,255,.25);text-shadow:0 1px 1px rgba(0,0,0,.8);pointer-events:none;
    }
    .labels-hidden .label-icon{display:none;}

    /* ==== (BARU) Chips luas tampilan & layer (CENTER TOP) ==== */
    .chip-float{
      position:absolute;
      left:50%;
      top:12px;
      transform:translateX(-50%);
      z-index:5000;
      pointer-events:none; /* supaya nggak ganggu pan/zoom */
    }
    .chip-float .chip{ pointer-events:auto; }
    #chipLayerArea{ top:56px } /* chip kedua di bawahnya */

    @media print{
      .no-print{display:none !important}
      body{background:#fff; color:#000}
      #map{height:85vh}
      .wrap{max-width:100%; padding:0}
      .card{border:none}
    }
  </style>
</head>
<body>
  <div class="wrap">
    <div class="row">
      <div class="col">
        <h1 style="margin:0 0 6px"><?= h($title) ?></h1>
        <div class="muted">Detail peta tematik • dibuat <?= h(fmtDate($row['created_at'] ?? null)) ?></div>
      </div>

      <div style="min-width:420px;text-align:right" class="no-print">
        <div class="btnbar">
          <a class="btn" href="<?= h($backUrl) ?>">← Halaman Publik</a>

          <!-- Pilih atribut klasifikasi (dinamis) -->
          <span class="chip">
            <span style="opacity:.85">Atribut:</span>
            <select id="attrSelect" style="background:transparent;border:none;color:#fff;outline:none">
              <option value="">(otomatis)</option>
            </select>
          </span>

          <button class="btn" id="btnLegend" type="button">Legenda: ON</button>
          <button class="btn" id="btnMeasure" type="button">Ukur</button>
          <button class="btn" id="btnExport"  type="button">Simpan PNG</button>
          <button class="btn" id="btnAttr"    type="button">Tabel Atribut</button>
          <!-- Tombol Embed -->
          <button class="btn" id="btnEmbed"   type="button">Copy Embed</button>
          <!-- Tombol Install App (A2HS) -->
          <button class="btn" id="btnInstall" type="button" style="display:none">Install App</button>

          <button class="btn" type="button" onclick="window.print()">Print</button>
        </div>
      </div>
    </div>

    <div class="card" style="margin-top:12px; position:relative">
      <div id="map"></div>
      <div id="legend" class="legend no-print" style="display:none"></div>

      <!-- (#1) loading overlay -->
      <div id="mapLoading" class="loading no-print" aria-live="polite" aria-busy="true" style="display:none">
        <div class="spinner"></div>
        <div class="msg">Memuat data…</div>
      </div>

      <!-- (BARU) Chip luas tampilan & total luas layer -->
      <div class="chip-float no-print" style="position:absolute">
        <span id="chipViewArea" class="chip" title="Luas area yang terlihat">Area Tampilan: —</span>
      </div>
      <div id="chipLayerArea" class="chip-float no-print" style="position:absolute">
        <span id="chipLayerAreaInner" class="chip" title="Total luas geometri layer">Area Layer: —</span>
      </div>
    </div>

    <div id="attrPanel" class="card no-print" style="display:none; margin-top:12px">
      <div class="row" style="align-items:center">
        <div class="col"><strong>Tabel Atribut</strong> <span id="attrInfo" class="muted"></span></div>
        <div><input id="attrSearch" class="search" type="search" placeholder="Cari atribut…"></div>
      </div>
      <div style="overflow:auto">
        <table id="attrTable">
          <thead><tr id="attrHead"></tr></thead>
          <tbody id="attrBody"></tbody>
        </table>
      </div>
    </div>

    <div class="meta" style="margin-top:14px">
      <div class="kv"><div class="k">Metode</div><div class="v"><?= h($row['method'] ?? '—') ?></div></div>
      <div class="kv"><div class="k">Kelas</div><div class="v"><?= isset($row['classes']) && $row['classes']!=='' ? (int)$row['classes'] : '—' ?></div></div>
      <div class="kv"><div class="k">Atribut</div><div class="v"><?= $attr !== '' ? h($attr) : '—' ?></div></div>
    </div>
  </div>

  <script>
    // === Basemaps ===
    const baseOSM  = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution:'&copy; OpenStreetMap contributors' });
    const baseSat  = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
      attribution:'Tiles &copy; Esri — Source: Esri, Maxar, Earthstar Geographics, and the GIS User Community'
    });
    const baseDark = L.tileLayer('https://{s}.basemaps.cartocdn.com/dark_all/{z}/{x}/{y}{r}.png', { attribution:'&copy; OpenStreetMap, &copy; CARTO' });

    const map = L.map('map', { zoomControl:true, scrollWheelZoom:true, layers:[baseOSM] });
    L.control.layers({ 'OSM':baseOSM, 'Satelit (Esri)':baseSat, 'Dark (CARTO)':baseDark }, {}, { position:'topleft' }).addTo(map);

    // === Server defaults ===
    let ATTR   = <?= json_encode($attr, JSON_UNESCAPED_UNICODE) ?> || '';
    const METHOD = <?= json_encode($method, JSON_UNESCAPED_UNICODE) ?> || '';
    const CLASSES = <?= (int)$classes ?>;

    // ====== Helpers kecil ======
    const loaderEl = document.getElementById('mapLoading');
    function setLoading(on, msg){
      if (!loaderEl) return;
      loaderEl.style.display = on ? 'flex' : 'none';
      const m = loaderEl.querySelector('.msg'); if (m) m.textContent = msg || 'Memuat data…';
    }

    function colorRamp(k){
      const out=[]; for(let i=0;i<k;i++){ const t=i/(Math.max(1,k-1));
        const r=Math.round(34+(99-34)*t), g=Math.round(197+(102-197)*t), b=Math.round(94+(241-94)*t);
        out.push(`rgb(${r},${g},${b})`); } return out;
    }
    function quantiles(arr, k){
      const a=arr.slice().sort((x,y)=>x-y), n=a.length, cuts=[];
      for(let i=1;i<k;i++){ const p=i/k, idx=Math.min(n-1, Math.max(0, Math.round(p*(n-1)))); cuts.push(a[idx]); }
      return [Math.min(...a), ...cuts, Math.max(...a)];
    }
    function equalIntervals(min, max, k){
      const step=(max-min)/k, cuts=[min]; for(let i=1;i<k;i++) cuts.push(min+step*i); cuts.push(max); return cuts;
    }
    function classify(values,k,method){
      if(!values.length) return null;
      const a=values.filter(v=>Number.isFinite(v)); if(!a.length) return null;
      const min=Math.min(...a), max=Math.max(...a);
      if(min===max) return {breaks:[min,min], colors:['#22c55e'], mapVal:()=>0};
      let breaks = (method.includes('equal') || method.includes('interval')) ? equalIntervals(min,max,k) : quantiles(a,k);
      breaks = breaks.map(Number).sort((x,y)=>x-y);
      const colors=colorRamp(k);
      const mapVal=(v)=>{ for(let i=0;i<k;i++){ const lo=breaks[i], hi=breaks[i+1]; if (i===k-1) { if (v>=lo && v<=hi) return i; } if (v>=lo && v<hi) return i; } return 0; };
      return {breaks, colors, mapVal};
    }
    function fmtNum(n){ try{ return new Intl.NumberFormat('id-ID',{maximumFractionDigits:2}).format(n); } catch(e){ return String(n); } }
    function buildLegend(el, attr, breaks, colors){
      el.innerHTML=''; const hdr=document.createElement('div'); hdr.className='lg-title';
      hdr.textContent = attr ? `Legenda • ${attr}` : 'Legenda'; el.appendChild(hdr);
      for(let i=0;i<colors.length;i++){
        const row=document.createElement('div'); row.className='lg-row';
        const sw=document.createElement('span'); sw.className='swatch'; sw.style.background=colors[i];
        const lo=breaks[i], hi=breaks[i+1];
        const tx=document.createElement('span'); tx.textContent = (lo===hi) ? fmtNum(lo) : `${fmtNum(lo)} – ${fmtNum(hi)}`;
        row.appendChild(sw); row.appendChild(tx); el.appendChild(row);
      }
      el.style.display='block';
    }

    // ====== (#3) Kategori → warna/icon (tetap) ======
    const CAT_KEYS = ['kategori','kat','category','jenis','tipe','type','KATEGORI','Kategori','Jenis','Type'];
    const CAT_PALETTE = ['#06b6d4','#22c55e','#f59e0b','#ef4444','#a855f7','#eab308','#10b981','#f43f5e','#3b82f6','#84cc16','#14b8a6','#fb7185'];
    const categoryColorMap = new Map();
    function getCategory(p){
      for (const k of CAT_KEYS){ if (p && p[k] !== undefined && p[k] !== null && String(p[k]).trim() !== '') return String(p[k]); }
      return null;
    }
    function colorForCategory(cat){
      if (!cat) return '#38bdf8';
      if (!categoryColorMap.has(cat)){
        categoryColorMap.set(cat, CAT_PALETTE[categoryColorMap.size % CAT_PALETTE.length]);
      }
      return categoryColorMap.get(cat);
    }

    // ====== (#8) Label zoom dekat ======
    const labelLayer = L.layerGroup().addTo(map);
    function buildLabelIcon(text){
      return L.divIcon({ className:'label-icon', html:`<div class="label-badge">${escapeHtml(text)}</div>` });
    }
    function updateLabelVisibility(){
      if (map.getZoom() >= 15) map.getContainer().classList.remove('labels-hidden');
      else map.getContainer().classList.add('labels-hidden');
    }
    map.on('zoomend', updateLabelVisibility);

    // ====== Pin icon builder ======
    function buildPinIcon(color){
      const html = `<div class="pin" style="--c:${color}"><span class="dot"></span><span class="tip"></span></div>`;
      return L.divIcon({ className:'pin-ico', html, iconSize:[22,22], iconAnchor:[11,22], popupAnchor:[0,-16] });
    }

    // ====== (BARU) Area helpers ======
    const chipView = document.getElementById('chipViewArea');
    const chipLayerInner = document.getElementById('chipLayerAreaInner');

    function fmtArea(m2){
      if (!Number.isFinite(m2) || m2<=0) return '—';
      const ha = m2/1e4, km2 = m2/1e6;
      return `${fmtNum(ha)} ha (${fmtNum(km2)} km²)`;
    }
    function updateViewAreaChip(){
      try{
        const b = map.getBounds();
        const poly = turf.polygon([[
          [b.getSouthWest().lng, b.getSouthWest().lat],
          [b.getNorthWest().lng, b.getNorthWest().lat],
          [b.getNorthEast().lng, b.getNorthEast().lat],
          [b.getSouthEast().lng, b.getSouthEast().lat],
          [b.getSouthWest().lng, b.getSouthWest().lat],
        ]]);
        const m2 = turf.area(poly);
        chipView.textContent = `Area Tampilan: ${fmtArea(m2)}`;
      }catch(_){ chipView.textContent = 'Area Tampilan: —'; }
    }
    function areaOfFeatureM2(f){
      if (!f || !f.geometry) return 0;
      const t = f.geometry.type;
      if (t === 'Polygon' || t === 'MultiPolygon'){
        try { return turf.area(f); } catch(_){ return 0; }
      }
      return 0;
    }
    function updateLayerAreaChipFromFC(fc){
      try{
        let sum = 0;
        (fc.features||[]).forEach(f => { sum += areaOfFeatureM2(f); });
        if (sum > 0){
          chipLayerInner.textContent = `Area Layer: ${fmtArea(sum)}`;
          document.getElementById('chipLayerArea').style.display = '';
        } else {
          // kalau semua titik/garis, sembunyikan chip layer
          document.getElementById('chipLayerArea').style.display = 'none';
        }
      }catch(_){
        document.getElementById('chipLayerArea').style.display = 'none';
      }
    }

    // === State layer & data ===
    let fcGlobal = null;
    let geoLayer = null;
    let classifier = null;
    const legendEl = document.getElementById('legend');

    // === Fetch GeoJSON & init (dengan loading & guard) ===
    setLoading(true, 'Memuat data…');
    fetch('/public/api/tematik_geojson.php?id=<?= (int)$row['id'] ?>', { cache:'no-store' })
      .then(async r => {
        if(!r.ok) throw new Error('HTTP '+r.status);
        const txt = await r.text();
        try { return JSON.parse(txt); } catch(e){ console.error('Parse error, body=', txt.slice(0,500)); throw new Error('Response bukan JSON'); }
      })
      .then(fc => {
        if (!fc || fc.type !== 'FeatureCollection' || !Array.isArray(fc.features)) throw new Error('GeoJSON tidak valid/ kosong');
        fcGlobal = fc;

        // 1) Isi dropdown atribut numerik
        const attrSelect = document.getElementById('attrSelect');
        const numericKeys = getNumericKeys(fc, 3);
        attrSelect.innerHTML = '<option value="">(otomatis)</option>' + numericKeys.map(k =>
          `<option value="${escapeHtml(k)}">${escapeHtml(k)}</option>`
        ).join('');

        if (ATTR && numericKeys.includes(ATTR)) { attrSelect.value = ATTR; }

        // 2) Render pertama
        renderLayer();

        // 3) Tabel atribut
        buildAttrTable(fc);

        // 4) Fit bounds + vis label
        try {
          const b = geoLayer.getBounds();
          if (b.isValid()) { map.fitBounds(b.pad(0.1)); } else { map.setView([-6.9,107.6], 11); }
        } catch(e){ map.setView([-6.9,107.6], 11); }
        updateLabelVisibility();

        // 5) Update chip luas layer & tampilan
        updateLayerAreaChipFromFC(fcGlobal);
        updateViewAreaChip();
      })
      .catch(e => {
        console.error(e);
        const box = document.createElement('div');
        box.className='card no-print';
        box.style.marginTop='12px';
        box.textContent='Data GeoJSON belum tersedia/valid untuk peta ini.';
        document.querySelector('.wrap').appendChild(box);
        map.setView([ -6.9, 107.6 ], 11);
        updateViewAreaChip();
      })
      .finally(()=> setLoading(false));

    map.on('moveend', updateViewAreaChip);

    function renderLayer(){
      if (!fcGlobal) return;
      setLoading(true, 'Merender peta…');

      if (geoLayer) { map.removeLayer(geoLayer); geoLayer = null; }
      labelLayer.clearLayers();

      const values=[];
      const useAttr = (document.getElementById('attrSelect').value || ATTR || '').trim();

      if (useAttr){
        (fcGlobal.features||[]).forEach(f=>{
          const v = f && f.properties ? Number(f.properties[useAttr]) : NaN;
          if (Number.isFinite(v)) values.push(v);
        });
      }
      classifier = (useAttr && values.length>=2) ? classify(values, Math.max(3,Math.min(9, CLASSES || 5)), METHOD || '') : null;

      geoLayer = L.geoJSON(fcGlobal, {
        style: f => {
          if (classifier && f && f.properties && Number.isFinite(Number(f.properties[useAttr]))) {
            const idx = classifier.mapVal(Number(f.properties[useAttr]));
            const col = classifier.colors[idx] || '#22c55e';
            return { color:col, weight:2, fillOpacity:0.35 };
          }
          return { color:'#22c55e', weight:2, fillOpacity:0.2 };
        },
        pointToLayer: (f, latlng) => {
          const p = (f && f.properties) ? f.properties : {};
          let color = '#38bdf8';
          if (classifier && useAttr && Number.isFinite(Number(p[useAttr]))){
            const idx = classifier.mapVal(Number(p[useAttr]));
            color = classifier.colors[idx] || color;
          } else {
            const cat = getCategory(p);
            color = colorForCategory(cat);
          }

          const marker = L.marker(latlng, {
            icon: buildPinIcon(color),
            riseOnHover: true,
            keyboard:false
          }).bindPopup(buildPopup(f));

          // hover & fokus klik
          marker.on('mouseover', ()=>{ marker.setZIndexOffset(500); if (marker._icon) marker._icon.classList.add('pin-hover'); });
          marker.on('mouseout',  ()=>{ marker.setZIndexOffset(0);   if (marker._icon) marker._icon.classList.remove('pin-hover'); });
          marker.on('click',    ()=>{ map.setView(latlng, Math.max(map.getZoom(), 15), {animate:true}); });

          // Label nama saat zoom dekat (≥15)
          const name = p.nama || p.name || p.desa || p.DESA || p.lokasi || '';
          if (name){
            const lbl = L.marker(latlng, { icon: buildLabelIcon(name), interactive:false, zIndexOffset: 1000 });
            labelLayer.addLayer(lbl);
          }
          return marker;
        },
        onEachFeature: (f, lyr) => {
          lyr.bindPopup(buildPopup(f));

          // hover highlight untuk garis/poligon
          if (!(lyr instanceof L.Marker)){
            lyr.on('mouseover', (e)=>{ try{
              e.target.setStyle({
                weight: (e.target.options.weight || 2) + 2,
                fillOpacity: Math.min(0.7, (e.target.options.fillOpacity ?? 0.35) + 0.2),
                opacity: 1
              }); e.target.bringToFront();
            } catch(_){ }});
            lyr.on('mouseout', (e)=>{ try { geoLayer.resetStyle(e.target); } catch(_){ } });
            lyr.on('click',   (e)=>{ try{
              if (e.target.getBounds) map.fitBounds(e.target.getBounds().pad(0.2));
              e.target.openPopup && e.target.openPopup();
            } catch(_){ } });
          }
        }
      }).addTo(map);

      // Legend (numerik saja)
      if (classifier && useAttr){
        buildLegend(legendEl, useAttr, classifier.breaks, classifier.colors);
        legendEl.dataset.visible = '1';
        legendEl.style.display = 'block';
        document.getElementById('btnLegend').textContent = 'Legenda: ON';
      } else {
        legendEl.style.display = 'none';
        legendEl.dataset.visible = '0';
        document.getElementById('btnLegend').textContent = 'Legenda: OFF';
      }

      // update chips
      updateViewAreaChip();
      updateLayerAreaChipFromFC(fcGlobal);

      setLoading(false);
    }

    function getNumericKeys(fc, minCount=3){
      const counter = {};
      (fc.features||[]).forEach(f=>{
        const p = (f && f.properties) ? f.properties : {};
        Object.keys(p).forEach(k=>{
          const v = Number(p[k]); if (Number.isFinite(v)) counter[k] = (counter[k]||0)+1;
        });
      });
      return Object.keys(counter).filter(k => counter[k] >= minCount).sort();
    }

    function buildPopup(f){
      const p = (f && f.properties) ? f.properties : {};
      const keys = Object.keys(p||{});
      if (!keys.length) return 'Fitur';
      let html='<div style="min-width:180px">';
      for (const k of keys.slice(0,20)) {
        const v = p[k];
        html += `<div><strong>${escapeHtml(k)}</strong>: ${escapeHtml(v)}</div>`;
      }
      html+='</div>';
      return html;
    }
    function escapeHtml(x){
      return String(x===undefined||x===null?'':x).replace(/[&<>"']/g, s=>({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[s]));
    }

    // === UI events ===
    document.getElementById('attrSelect').addEventListener('change', ()=>{ renderLayer(); });

    // Toggle legend
    document.getElementById('btnLegend').addEventListener('click', ()=>{
      const vis = legendEl.style.display !== 'none';
      legendEl.style.display = vis ? 'none' : 'block';
      document.getElementById('btnLegend').textContent = 'Legenda: ' + (vis ? 'OFF' : 'ON');
    });

    // Export PNG
    document.getElementById('btnExport').addEventListener('click', ()=>{
      leafletImage(map, function(err, canvas){
        if (err || !canvas) { alert('Gagal membuat gambar.'); return; }
        const link = document.createElement('a');
        link.href = canvas.toDataURL('image/png');
        link.download = 'peta-<?= (int)$row['id'] ?>.png';
        link.click();
      });
    });

    // Copy Embed
    document.getElementById('btnEmbed').addEventListener('click', ()=>{
      const id = <?= (int)$row['id'] ?>;
      const origin = window.location.origin;
      const src = `${origin}/embed/tematik.php?id=${id}&theme=dark&basemap=osm&legend=1&controls=1&title=1`;
      const code = `<iframe src="${src}" width="100%" height="520" style="border:0" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe>`;
      copyToClipboard(code, 'Embed code disalin.');
    });
    function copyToClipboard(text, okMsg){
      if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(text).then(()=>alert(okMsg)).catch(()=>fallbackCopy(text, okMsg));
      } else { fallbackCopy(text, okMsg); }
    }
    function fallbackCopy(text, okMsg){
      const ta=document.createElement('textarea'); ta.value=text; document.body.appendChild(ta);
      ta.select(); try{ document.execCommand('copy'); alert(okMsg); } catch(e){ prompt('Salin manual:', text); }
      ta.remove();
    }

    // Tabel atribut show/hide
    document.getElementById('btnAttr').addEventListener('click', ()=>{
      const p = document.getElementById('attrPanel');
      p.style.display = (p.style.display==='none'||!p.style.display) ? 'block' : 'none';
    });

    // Build & filter tabel atribut
    function buildAttrTable(fc){
      const head = document.getElementById('attrHead');
      const body = document.getElementById('attrBody');
      head.innerHTML = ''; body.innerHTML = '';

      const feats = (fc.features||[]).slice(0,200); // batasi 200 baris
      if (!feats.length){ document.getElementById('attrInfo').textContent='—'; return; }

      // kumpulkan kolom populer (<= 8 kolom agar rapi)
      const count = {};
      feats.forEach(f=>{
        const p = f.properties||{};
        Object.keys(p).forEach(k=>{ count[k]=(count[k]||0)+1; });
      });
      const cols = Object.keys(count).sort((a,b)=>count[b]-count[a]).slice(0,8);

      // render head
      head.appendChild(th('#')); head.appendChild(th('Geom'));
      cols.forEach(c=> head.appendChild(th(c)));

      // render body
      feats.forEach((f,i)=>{
        const tr=document.createElement('tr');
        td(tr, String(i+1));
        const gType = f && f.geometry ? f.geometry.type : '-';
        td(tr, gType);
        cols.forEach(c=> td(tr, (f.properties && f.properties[c]!==undefined) ? String(f.properties[c]) : ''));
        body.appendChild(tr);
      });

      document.getElementById('attrInfo').textContent = `menampilkan ${feats.length} baris • ${cols.length} kolom`;
      // filter
      const q = document.getElementById('attrSearch');
      q.addEventListener('input', ()=>{
        const s = (q.value||'').toLowerCase();
        Array.from(body.querySelectorAll('tr')).forEach(tr=>{
          const t = tr.textContent.toLowerCase();
          tr.style.display = (!s || t.includes(s)) ? '' : 'none';
        });
      });

      function th(text){ const el=document.createElement('th'); el.textContent=text; return el; }
      function td(tr, text){ const el=document.createElement('td'); el.textContent=text; tr.appendChild(el); }
    }

    // === Measure tool (Leaflet.draw + Turf.js) ===
    let drawControl = null;
    let drawnLayerGroup = L.featureGroup().addTo(map);
    let measureOn = false;

    document.getElementById('btnMeasure').addEventListener('click', ()=>{
      measureOn = !measureOn;
      if (measureOn) {
        // aktifkan kontrol draw (polyline + polygon)
        drawControl = new L.Control.Draw({
          draw: {
            marker:false, circle:false, rectangle:false, circlemarker:false,
            polyline:{ shapeOptions:{ color:'#38bdf8' } },
            polygon:{ allowIntersection:false, showArea:true, shapeOptions:{ color:'#22c55e', fillOpacity:0.2 } }
          },
          edit: { featureGroup: drawnLayerGroup }
        });
        map.addControl(drawControl);
        alert('Mode ukur ON: pilih Polyline (jarak) atau Polygon (luas). Klik dua kali untuk selesai.');
      } else {
        if (drawControl) map.removeControl(drawControl);
        drawControl = null;
        drawnLayerGroup.clearLayers();
      }
    });

    map.on(L.Draw.Event.CREATED, function (e) {
      const layer = e.layer;
      drawnLayerGroup.addLayer(layer);

      let msg = '';
      try {
        const gj = layer.toGeoJSON();
        if (gj.geometry.type === 'LineString') {
          const len = turf.length(gj, {units:'kilometers'}); // km
          msg = `Jarak: ${fmtNum(len)} km`;
        } else if (gj.geometry.type === 'Polygon') {
          const area = turf.area(gj); // m2
          const ha = area/10000.0;
          msg = `Luas: ${fmtNum(ha)} ha (${fmtNum(area)} m²)`;
        } else {
          msg = 'Geom: ' + gj.geometry.type;
        }
      } catch(e){ msg = 'Tidak dapat menghitung.'; }

      layer.bindPopup(`<div style="min-width:160px">${msg}</div>`).openPopup();
    });
  </script>

  <!-- Service Worker + A2HS registration -->
  <script>
    // Register SW (scope di /public/)
    if ('serviceWorker' in navigator) {
      window.addEventListener('load', function () {
        navigator.serviceWorker
          .register('/public/sw.js', { scope: '/public/' })
          .then(() => console.log('Service worker terdaftar (tematik.php)'))
          .catch(console.error);
      });
    }

    // A2HS handling (custom button)
    let deferredPrompt = null;
    const a2hsBtn = document.getElementById('btnInstall');

    window.addEventListener('beforeinstallprompt', (e) => {
      e.preventDefault();
      deferredPrompt = e;
      if (a2hsBtn) a2hsBtn.style.display = 'inline-flex';
    });

    if (a2hsBtn) {
      a2hsBtn.addEventListener('click', async () => {
        if (!deferredPrompt) {
          alert('Fitur install belum tersedia di browser ini.');
          return;
        }
        deferredPrompt.prompt();
        try {
          const { outcome } = await deferredPrompt.userChoice;
          console.log('User choice:', outcome);
        } catch (err) {
          console.warn(err);
        } finally {
          deferredPrompt = null;
          a2hsBtn.style.display = 'none';
        }
      });
    }

    window.addEventListener('appinstalled', () => {
      if (a2hsBtn) a2hsBtn.style.display = 'none';
      console.log('App terpasang.');
    });
  </script>
</body>
</html>
