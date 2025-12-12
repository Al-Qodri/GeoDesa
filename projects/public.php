<?php
declare(strict_types=1);
error_reporting(E_ALL); ini_set('display_errors','0');
header('Cache-Control: no-store');

require_once __DIR__ . '/../includes/config.php';  // sesuaikan path includes di root
require_once __DIR__ . '/../includes/constants.php';

if (!isset($conn) && isset($pdo) && $pdo instanceof PDO) { $conn = $pdo; }

// ambil slug
$slug = trim((string)($_GET['slug'] ?? ''));
if ($slug === '') { http_response_code(400); exit('Bad Request'); }

// ambil proyek publik + geojson layer
$st = $conn->prepare("SELECT p.id,p.name,p.description,p.config,l.geojson
                      FROM layer_project p
                      JOIN layer_geojson l ON l.id=p.layer_id
                      WHERE p.slug=? AND p.is_public=1
                      LIMIT 1");
$st->execute([$slug]);
$row = $st->fetch(PDO::FETCH_ASSOC);
if (!$row) { http_response_code(404); exit('Proyek tidak ditemukan / tidak publik'); }

$name = (string)$row['name'];
$desc = (string)($row['description'] ?? '');
$config = json_decode((string)$row['config'], true) ?: [];
$gj = json_decode((string)$row['geojson'], true);
if (!$gj) { http_response_code(500); exit('GeoJSON invalid'); }
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title><?= htmlspecialchars($name) ?> • Peta Publik</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <style>
    html,body{height:100%;margin:0;font-family:system-ui,-apple-system,Segoe UI,Roboto,Arial}
    #map{height:100vh}
    .topbar{position:absolute;z-index:9999;left:12px;top:12px;background:#0f172a;color:#e5e7eb;
            border:1px solid #1e293b;border-radius:10px;padding:8px 12px;box-shadow:0 6px 20px rgba(0,0,0,.35)}
    .topbar .title{font-weight:800}
    .topbar .desc{opacity:.85;font-size:12px;margin-top:4px;max-width:60ch}
    .leaflet-control-attribution{background:rgba(15,23,42,.7); color:#e5e7eb;}
  </style>
  <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
</head>
<body>
  <div id="map"></div>
  <div class="topbar">
    <div class="title"><?= htmlspecialchars($name) ?></div>
    <?php if ($desc !== ''): ?><div class="desc"><?= htmlspecialchars($desc) ?></div><?php endif; ?>
  </div>

  <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
  <script>
    const cfg = <?= json_encode($config, JSON_UNESCAPED_UNICODE) ?>;
    const gj  = <?= json_encode($gj, JSON_UNESCAPED_UNICODE) ?>;

    function hashColor(str){
      let h=0; for(let i=0;i<str.length;i++){ h = (h<<5)-h + str.charCodeAt(i); h|=0; }
      const r = (h>>16)&255, g=(h>>8)&255, b=h&255;
      const c = (v)=>('0'+(Math.abs(v)%256).toString(16)).slice(-2);
      return '#'+c(r)+c(g)+c(b);
    }

    const map = L.map('map').setView([-6.5,106], 9);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',{maxZoom: 19, attribution:'&copy; OpenStreetMap'}).addTo(map);

    const styleFn = (f) => {
      const base = { color: cfg.color || '#22c55e', weight: cfg.weight||2, fillOpacity: cfg.fillOpacity ?? 0.2 };
      if (cfg.mode === 'category' && cfg.property) {
        const val = (f && f.properties && f.properties[cfg.property]) ?? '';
        return { ...base, color: hashColor(String(val)) };
      }
      return base;
    };

    const popupFn = (f,l) => {
      const p = f.properties || {};
      const rows = Object.entries(p).map(([k,v])=>`<tr><td style="color:#9ca3af">${k}</td><td style="padding-left:8px">${v??''}</td></tr>`).join('');
      l.bindPopup(`<div style="min-width:220px"><div style="font-weight:700;margin-bottom:6px">${p.name||p.nama||'Fitur'}</div><table style="font-size:12px">${rows}</table></div>`);
    };

    const layer = L.geoJSON(gj, {
      style: styleFn,
      onEachFeature: popupFn,
      pointToLayer: (f,latlng)=>L.marker(latlng)
    }).addTo(map);

    // fit bounds aman
    (function(){
      let done=false;
      try{
        const b=layer.getBounds();
        if (b && b.isValid() && (b.getNorthEast().distanceTo(b.getSouthWest())>0)) { map.fitBounds(b.pad(0.15)); done=true; }
      }catch(e){}
      if(!done){
        let latlng=null; layer.eachLayer(l=>{ if(!latlng && l.getLatLng) latlng=l.getLatLng(); });
        if(latlng) map.setView(latlng, 14);
      }
    })();

    // Legend sederhana
    if (cfg.mode==='category' && cfg.property){
      const legend = L.control({position:'bottomright'});
      legend.onAdd = function(){
        const div = L.DomUtil.create('div');
        div.style.background='#0f172a'; div.style.color='#eaf2ff'; div.style.padding='8px 10px'; div.style.borderRadius='10px'; div.style.border='1px solid #1e2a3d';
        div.innerHTML = `<div style="font-weight:700;margin-bottom:6px">${cfg.legendTitle||'Legenda'} (${cfg.property})</div>
                         <div class="small" style="opacity:.85">Warna diacak per kategori.</div>`;
        return div;
      };
      legend.addTo(map);
    }
  </script>
</body>
</html>
