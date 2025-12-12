<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/config.php';
header('Cache-Control: no-store');

$id = isset($_GET['id']) && ctype_digit((string)$_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) { http_response_code(404); exit('Not Found'); }
if (!isset($conn) || !($conn instanceof PDO)) { http_response_code(500); exit('DB not ready'); }

function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function get_bool(string $key, bool $default): bool {
  if (!isset($_GET[$key])) return $default;
  $v = strtolower(trim((string)$_GET[$key]));
  return in_array($v, ['1','true','yes','on'], true);
}
function get_enum(string $key, array $allowed, string $default): string {
  $v = strtolower(trim((string)($_GET[$key] ?? '')));
  return in_array($v, $allowed, true) ? $v : $default;
}

/* --- URL params --- */
$theme    = get_enum('theme', ['dark','light','auto'], 'dark'); // visual tema
$basemap  = get_enum('basemap', ['osm','esri','carto'], 'osm'); // layer dasar
$showLegend   = get_bool('legend',   true);
$showControls = get_bool('controls', true);
$showTitle    = get_bool('title',    true);

/* --- ambil metadata peta --- */
$row = null;
try {
  $st = $conn->prepare(
    'SELECT tm.id, tm.user_id, tm.title, tm.method, tm.classes, tm.attribute, tm.created_at
     FROM tematik_maps tm
     WHERE tm.id = :id LIMIT 1'
  );
  $st->execute([':id'=>$id]);
  $row = $st->fetch(PDO::FETCH_ASSOC) ?: null;
} catch (Throwable $e) {
  error_log('[embed/tematik] meta: '.$e->getMessage());
}
if (!$row) { http_response_code(404); exit('Peta tidak ditemukan'); }

$title   = (string)($row['title'] ?? 'Tanpa Judul');
$method  = strtolower((string)($row['method'] ?? ''));
$classes = is_numeric($row['classes'] ?? null) ? max(3, min(9, (int)$row['classes'])) : 5;
$attr    = trim((string)($row['attribute'] ?? ''));

$pageTitle = 'Embed • '.$title;
?>
<!doctype html>
<html lang="id" data-theme="<?= h($theme) ?>">
<head>
  <meta charset="utf-8">
  <title><?= h($pageTitle) ?></title>
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <!-- Leaflet core -->
  <link
    rel="stylesheet"
    href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
    integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY="
    crossorigin=""
  />
  <script
    src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"
    integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo="
    crossorigin=""
  ></script>

  <!-- Optional: leaflet-image untuk export PNG (tidak menambah UI di embed) -->
  <script src="https://unpkg.com/leaflet-image/leaflet-image.js"></script>

  <style>
    /* ===== THEME TOKENS ===== */
    :root{
      --bg:#0b1220; --panel:#0e172a; --muted:#94a3b8; --text:#e5e7eb; --line:#1f2937;
      --btn:#0b1a2a; --btn-b:#1f3b57;
    }
    html[data-theme="light"]{
      --bg:#f8fafc; --panel:#ffffff; --muted:#475569; --text:#0f172a; --line:#e2e8f0;
      --btn:#f1f5f9; --btn-b:#cbd5e1;
    }
    html,body{height:100%}
    *{box-sizing:border-box}
    /* Full layar di dalam iframe: gunakan flex column, map flex:1 */
    body{
      margin:0; min-height:100vh; display:flex; flex-direction:column;
      background:linear-gradient(180deg,var(--bg),var(--panel));
      color:var(--text); font:400 16px/1.6 system-ui,-apple-system,Segoe UI,Roboto,Ubuntu,Arial;
    }
    a{color:#38bdf8; text-decoration:none}
    a:hover{text-decoration:underline}

    .topbar{
      display:<?= $showTitle ? 'flex' : 'none' ?>;
      align-items:center; justify-content:space-between; gap:12px;
      padding:10px 12px; background:var(--panel); border-bottom:1px solid var(--line);
    }
    .t-title{font-weight:800}
    .t-sub{color:var(--muted); font-size:13px}

    #map-wrap{flex:1; display:flex; flex-direction:column}
    #map{
      width:100%;
      /* isi tinggi viewport si iframe minus topbar (kalau ada) berkat flex */
      min-height:60vh; /* fallback kalau embed di container kecil */
      flex:1;
    }

    /* Legend (overlay) */
    .legend{
      position:absolute; right:12px; bottom:12px;
      background:rgba(0,0,0,.35);
      color:#fff; backdrop-filter: blur(4px);
      border:1px solid rgba(255,255,255,.2); border-radius:10px;
      padding:10px 12px; font-size:13px; box-shadow:0 10px 30px rgba(0,0,0,.25)
    }
    html[data-theme="light"] .legend{
      background:rgba(255,255,255,.8); color:#0f172a; border-color:rgba(15,23,42,.2);
    }
    .lg-row{display:flex; align-items:center; gap:8px; margin:4px 0}
    .swatch{width:16px; height:16px; border-radius:3px; border:1px solid rgba(255,255,255,.35)}
    html[data-theme="light"] .swatch{border-color:rgba(0,0,0,.25)}
    .lg-title{font-weight:700; margin-bottom:6px}

    /* tiny buttons (opsional, tetap tersembunyi jika controls=0) */
    .btnbar{display:<?= $showControls ? 'flex':'none' ?>; gap:8px; flex-wrap:wrap}
    .btn{
      display:inline-flex; align-items:center; gap:8px; padding:6px 10px; border-radius:999px;
      border:1px solid var(--btn-b); background:var(--btn); color:inherit; font-size:13px;
    }
    .btn:hover{opacity:.9}

    @media print{
      .topbar{display:none !important}
      #map{height:85vh}
      body{background:#fff}
    }
  </style>
</head>
<body>
  <header class="topbar">
    <div>
      <div class="t-title">Peta: <?= h($title) ?></div>
      <div class="t-sub">
        Metode: <?= h($row['method'] ?? '—') ?>
        <?php if(isset($row['classes']) && $row['classes']!==''): ?>
          • Kelas: <?= (int)$row['classes'] ?>
        <?php endif; ?>
        <?php if($attr!==''): ?>
          • Atribut: <?= h($attr) ?>
        <?php endif; ?>
      </div>
    </div>
    <div class="btnbar">
      <a class="btn" id="btnFit" href="#" onclick="fitAll();return false;">Fit</a>
      <a class="btn" id="btnPNG" href="#" onclick="savePNG();return false;">PNG</a>
    </div>
  </header>

  <div id="map-wrap">
    <div id="map"></div>
  </div>

  <script>
    // ===== Config dari server =====
    const ATTR   = <?= json_encode($attr, JSON_UNESCAPED_UNICODE) ?> || '';
    const K      = <?= (int)$classes ?> || 5;
    const METHOD = <?= json_encode($method, JSON_UNESCAPED_UNICODE) ?> || '';
    const SHOW_LEGEND   = <?= $showLegend ? 'true':'false' ?>;
    const SHOW_CONTROLS = <?= $showControls ? 'true':'false' ?>;
    const BASEMAP       = <?= json_encode($basemap) ?>;

    // ===== Basemaps =====
    const baseOSM  = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      attribution:'&copy; OpenStreetMap contributors'
    });
    const baseSat  = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
      attribution:'Tiles &copy; Esri — Source: Esri, Maxar, Earthstar Geographics, and the GIS User Community'
    });
    const baseDark = L.tileLayer('https://{s}.basemaps.cartocdn.com/dark_all/{z}/{x}/{y}{r}.png', {
      attribution:'&copy; OpenStreetMap, &copy; CARTO'
    });

    const START_BASE = (BASEMAP==='esri') ? baseSat : (BASEMAP==='carto' ? baseDark : baseOSM);
    const map = L.map('map', { zoomControl: SHOW_CONTROLS, layers:[START_BASE] });

    if (SHOW_CONTROLS) {
      L.control.layers(
        { 'OSM':baseOSM, 'Satelit (Esri)':baseSat, 'Dark (CARTO)':baseDark },
        {}, { position:'topleft' }
      ).addTo(map);
    }

    // ===== Legend helpers =====
    function colorRamp(k){
      const out=[];
      for(let i=0;i<k;i++){
        const t=i/(Math.max(1,k-1));
        // green(34,197,94) → indigo(99,102,241)
        const r=Math.round(34+(99-34)*t), g=Math.round(197+(102-197)*t), b=Math.round(94+(241-94)*t);
        out.push(`rgb(${r},${g},${b})`);
      }
      return out;
    }
    function quantiles(arr, k){
      const a=arr.slice().sort((x,y)=>x-y), n=a.length, cuts=[];
      for(let i=1;i<k;i++){ const p=i/k, idx=Math.min(n-1, Math.max(0, Math.round(p*(n-1)))); cuts.push(a[idx]); }
      return [Math.min(...a), ...cuts, Math.max(...a)];
    }
    function equalIntervals(min, max, k){
      const step=(max-min)/k, cuts=[min];
      for(let i=1;i<k;i++) cuts.push(min+step*i);
      cuts.push(max);
      return cuts;
    }
    function classify(values,k,method){
      const a=values.filter(v=>Number.isFinite(v));
      if(!a.length) return null;
      const min=Math.min(...a), max=Math.max(...a);
      if(min===max) return {breaks:[min,min], colors:['#22c55e'], mapVal:()=>0};
      let breaks = (method.includes('equal') || method.includes('interval')) ? equalIntervals(min,max,k) : quantiles(a,k);
      breaks = breaks.map(Number).sort((x,y)=>x-y);
      const colors=colorRamp(k);
      const mapVal=(v)=>{
        for(let i=0;i<k;i++){
          const lo=breaks[i], hi=breaks[i+1];
          if (i===k-1) { if (v>=lo && v<=hi) return i; }
          if (v>=lo && v<hi) return i;
        }
        return 0;
      };
      return {breaks, colors, mapVal};
    }
    function fmtNum(n){
      try{ return new Intl.NumberFormat('id-ID',{maximumFractionDigits:2}).format(n); }
      catch(e){ return String(n); }
    }
    function buildLegend(attr, breaks, colors){
      let el = document.getElementById('legend');
      if (!el) {
        el = document.createElement('div'); el.id='legend'; el.className='legend';
        document.getElementById('map-wrap').appendChild(el);
      }
      el.innerHTML='';
      const hdr=document.createElement('div'); hdr.className='lg-title';
      hdr.textContent = attr ? `Legenda • ${attr}` : 'Legenda';
      el.appendChild(hdr);
      for(let i=0;i<colors.length;i++){
        const row=document.createElement('div'); row.className='lg-row';
        const sw=document.createElement('span'); sw.className='swatch'; sw.style.background=colors[i];
        const lo=breaks[i], hi=breaks[i+1];
        const tx=document.createElement('span'); tx.textContent = (lo===hi) ? fmtNum(lo) : `${fmtNum(lo)} – ${fmtNum(hi)}`;
        row.appendChild(sw); row.appendChild(tx); el.appendChild(row);
      }
      el.style.display = SHOW_LEGEND ? 'block' : 'none';
    }

    // ===== Load GeoJSON =====
    let geoLayer = null;
    let classifier = null;

    fetch('/public/api/tematik_geojson.php?id=<?= (int)$row['id'] ?>')
      .then(r => { if(!r.ok) throw new Error('HTTP '+r.status); return r.json(); })
      .then(fc => {
        // siapkan klasifikasi jika ada atribut numerik
        if (ATTR) {
          const vals=[];
          (fc.features||[]).forEach(f=>{
            const v = f && f.properties ? Number(f.properties[ATTR]) : NaN;
            if (Number.isFinite(v)) vals.push(v);
          });
          if (vals.length >= 2) {
            const meth = (METHOD.includes('equal') || METHOD.includes('interval')) ? 'equal' : 'quantile';
            classifier = classify(vals, Math.max(3,Math.min(9, K||5)), meth);
          }
        }

        geoLayer = L.geoJSON(fc, {
          style: f => {
            if (classifier && f && f.properties && Number.isFinite(Number(f.properties[ATTR]))) {
              const idx = classifier.mapVal(Number(f.properties[ATTR]));
              const col = classifier.colors[idx] || '#22c55e';
              return { color:col, weight:2, fillOpacity:0.35 };
            }
            return { color:'#22c55e', weight:2, fillOpacity:0.2 };
          },
          pointToLayer: (f, latlng) => {
            let fill = '#38bdf8';
            if (classifier && f && f.properties && Number.isFinite(Number(f.properties[ATTR]))) {
              const idx = classifier.mapVal(Number(f.properties[ATTR]));
              fill = classifier.colors[idx] || fill;
            }
            return L.circleMarker(latlng, { radius:6, color:'#0b1220', weight:1, fillColor:fill, fillOpacity:0.9 })
              .bindPopup(buildPopup(f));
          },
          onEachFeature: (f, lyr) => { lyr.bindPopup(buildPopup(f)); }
        }).addTo(map);

        fitAll();

        if (classifier && ATTR && SHOW_LEGEND) {
          buildLegend(ATTR, classifier.breaks, classifier.colors);
        }

        // trigger auto-resize untuk host (opsional)
        sendResize();
        setTimeout(sendResize, 400);
      })
      .catch(e => {
        console.error(e);
        // fallback view
        map.setView([-6.9, 107.6], 11);
        sendResize();
      });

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

    // ===== Fit bounds helper =====
    function fitAll(){
      try{
        if (geoLayer) {
          const b = geoLayer.getBounds();
          if (b && b.isValid()) { map.fitBounds(b.pad(0.1)); return; }
        }
      } catch(e){}
      map.setView([-6.9,107.6], 11);
    }
    window.fitAll = fitAll;

    // ===== Export PNG (opsional) =====
    function savePNG(){
      if (typeof leafletImage !== 'function') { alert('leaflet-image tidak tersedia.'); return; }
      leafletImage(map, function(err, canvas){
        if (err || !canvas) { alert('Gagal membuat gambar.'); return; }
        const a=document.createElement('a');
        a.href = canvas.toDataURL('image/png'); a.download = 'peta-<?= (int)$row['id'] ?>.png'; a.click();
      });
    }
    window.savePNG = savePNG;

    // ===== Auto-resize ke host (opsional, host harus dengarkan postMessage) =====
    function sendResize(){
      const h = document.documentElement.scrollHeight || document.body.scrollHeight || 600;
      try { parent.postMessage({ type:'citradesa-embed-resize', height: h }, '*'); } catch(e){}
    }
    new ResizeObserver(sendResize).observe(document.documentElement);
    window.addEventListener('load', sendResize);
    setTimeout(sendResize, 800);
  </script>
</body>
</html>
