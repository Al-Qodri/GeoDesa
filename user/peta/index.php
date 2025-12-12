<?php
declare(strict_types=1);
error_reporting(E_ALL); ini_set('display_errors','0');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/constants.php';
require_once __DIR__ . '/../includes/auth.php';
$hasCsrf = is_file(__DIR__ . '/../../includes/csrf.php');
if ($hasCsrf) require_once __DIR__ . '/../../includes/csrf.php';
$csrfTok = ($hasCsrf && function_exists('csrf_token')) ? (string)csrf_token() : '';

include __DIR__ . '/../includes/header.php';
?>
<div class="page-header-dark mb-3">
  <h2 class="h4 mb-1">Peta Desa</h2>
  <p class="text-muted small">Kelola titik layanan, filter data, dan ekspor GeoJSON.</p>
</div>

<!-- FILTER & AKSI -->
<div class="card bg-white border-0 shadow-sm mb-3">
  <div class="card-body">
    <form id="fltForm" class="row g-3 align-items-end">
      <div class="col-md-3">
        <label class="form-label">Cari Nama</label>
        <input class="form-control" name="q" placeholder="mis. Puskesmas A">
      </div>
      <div class="col-md-3">
        <label class="form-label">Kategori</label>
        <input class="form-control" name="kategori" placeholder="mis. Sekolah">
      </div>
      <div class="col-md-3">
        <label class="form-label d-none d-md-block">&nbsp;</label>
        <div class="d-flex gap-2">
          <button class="btn btn-primary flex-fill" type="submit">Terapkan</button>
          <button id="btnReset" class="btn btn-outline-secondary" type="button">Reset</button>
        </div>
      </div>
      <div class="col-md-3">
        <label class="form-label d-none d-md-block">&nbsp;</label>
        <div class="d-flex flex-wrap gap-2">
          <a id="btnExport" class="btn btn-success flex-fill" href="#">Export GeoJSON</a>
          <button id="btnAddMode" class="btn btn-outline-dark flex-fill" type="button">➕ Mode Tambah</button>
          <button id="btnEditMode" class="btn btn-outline-warning flex-fill" type="button">✏️ Edit Mode</button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- PETA -->
<div class="card border-0 shadow-sm mb-3">
  <div class="card-header d-flex justify-content-between align-items-center page-header-dark">
    <div>
      <h5 class="mb-0">Peta Layanan Desa</h5>
      <small class="text-muted">Gunakan kontrol layer untuk memilih tampilan jalan atau Earth View (citra satelit).</small>
    </div>
  </div>
  <div class="card-body p-2">
    <div id="map" style="height:70vh;border-radius:10px;overflow:hidden;"></div>
  </div>
</div>

<!-- Modal input nama/kategori (Add Mode) -->
<div class="modal fade" id="poiModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form class="modal-content" id="poiForm">
      <div class="modal-header">
        <h5 class="modal-title">Simpan Titik</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfTok, ENT_QUOTES, 'UTF-8') ?>">
        <div class="mb-2">
          <label class="form-label">Nama</label>
          <input class="form-control" name="nama" required>
        </div>
        <div class="mb-2">
          <label class="form-label">Kategori</label>
          <input class="form-control" name="kategori" placeholder="opsional">
        </div>
        <div class="row g-2">
          <div class="col-md-6">
            <label class="form-label">Lat</label>
            <input class="form-control" name="lat" required readonly>
          </div>
          <div class="col-md-6">
            <label class="form-label">Lng</label>
            <input class="form-control" name="lng" required readonly>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button class="btn btn-secondary" type="button" data-bs-dismiss="modal">Batal</button>
        <button class="btn btn-primary" id="btnSavePoi" type="submit">Simpan</button>
      </div>
    </form>
  </div>
</div>

<!-- Leaflet & plugin -->
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.css" />
<link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.Default.css" />
<script src="https://unpkg.com/leaflet.markercluster@1.5.3/dist/leaflet.markercluster.js"></script>

<script>
document.addEventListener('DOMContentLoaded', async () => {
  // Inisialisasi peta
  const map = L.map('map', { zoomControl:true }).setView([-6.5, 106], 9);

  // Base layer: Peta jalan (OSM)
  const baseRoad = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    attribution: '&copy; OpenStreetMap'
  });

  // Base layer: Earth View (citra satelit)
  const baseEarth = L.tileLayer(
    'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
    {
      maxZoom: 19,
      attribution: 'Tiles &copy; Esri'
    }
  );

  // Default tampilkan peta jalan
  baseRoad.addTo(map);

  const baseLayers = {
    'Peta Jalan (OSM)': baseRoad,
    'Earth View (Citra Satelit)': baseEarth
  };

  let poiCluster = L.markerClusterGroup();
  let editGroup  = L.layerGroup(); // untuk edit mode (draggable markers)
  let layersGeo  = null;
  const overlayLayers = {
    '📍 Titik Layanan': poiCluster
  };

  let layerControl = null;

  // UI elements
  const form      = document.getElementById('fltForm');
  const btnReset  = document.getElementById('btnReset');
  const btnExport = document.getElementById('btnExport');
  const btnAdd    = document.getElementById('btnAddMode');
  const btnEdit   = document.getElementById('btnEditMode');
  let addMode = false, editMode = false, tempMarker = null;

  // Modal (Add Mode)
  const poiModal = new bootstrap.Modal(document.getElementById('poiModal'));
  const poiForm  = document.getElementById('poiForm');

  // Fetch helper
  function getFilters(){
    const fd = new FormData(form);
    const q = (fd.get('q') || '').toString().trim();
    const kategori = (fd.get('kategori') || '').toString().trim();
    return { q, kategori };
  }
  function buildQuery(obj){
    const usp = new URLSearchParams();
    Object.entries(obj).forEach(([k,v])=>{ if(v) usp.set(k,v); });
    return usp.toString();
  }

  async function loadPOI(){
    const {q, kategori} = getFilters();
    const qs = buildQuery({ q, kategori, limit: 2000 });
    const url = '/user/api/geopoints.php' + (qs ? ('?'+qs) : '');
    const res = await fetch(url);
    const gj  = await res.json();

    // reset layers
    poiCluster.clearLayers();
    editGroup.clearLayers();

    const icon = L.icon({
      iconUrl:'https://unpkg.com/leaflet@1.9.4/dist/images/marker-icon.png',
      iconSize:[25,41],
      iconAnchor:[12,41],
      popupAnchor:[1,-34],
      shadowUrl:'https://unpkg.com/leaflet@1.9.4/dist/images/marker-shadow.png',
      shadowSize:[41,41]
    });

    (gj.features||[]).forEach(f => {
      const c = f.geometry && f.geometry.coordinates;
      if (!c) return;
      const p = f.properties || {};
      const latlng = [c[1], c[0]];
      const html = `<strong>${p.nama || 'POI'}</strong><br>Kategori: ${p.kategori || '-'}<br>ID: ${p.id || ''}`;

      // cluster view
      const m1 = L.marker(latlng, {icon}).bindPopup(html);
      poiCluster.addLayer(m1);

      // edit mode view (draggable)
      const m2 = L.marker(latlng, {draggable:true}).bindPopup(html);
      m2.on('dragend', async (ev) => {
        const ll = ev.target.getLatLng();
        try{
          const fd = new FormData();
          fd.set('_csrf', '<?= htmlspecialchars($csrfTok, ENT_QUOTES, 'UTF-8') ?>');
          fd.set('id', p.id);
          fd.set('lat', ll.lat.toFixed(6));
          fd.set('lng', ll.lng.toFixed(6));
          const r = await fetch('/user/geopoint/actions/update_coords.php', {
            method:'POST',
            body: fd,
            credentials:'same-origin'
          });
          const j = await r.json();
          if (!j.ok) throw new Error(j.msg || 'Gagal');
          m2.bindPopup(`<strong>${p.nama || 'POI'}</strong><br><span style="color:#22c55e">Koordinat disimpan.</span>`).openPopup();
        }catch(e){
          alert('Gagal menyimpan koordinat: ' + e.message);
        }
      });
      editGroup.addLayer(m2);
    });

    if (!map.hasLayer(poiCluster) && !editMode) map.addLayer(poiCluster);

    // Inisialisasi Layer Control (sekali saja)
    if (!layerControl) {
      overlayLayers['✏️ Edit Markers'] = editGroup;
      layerControl = L.control.layers(baseLayers, overlayLayers, { collapsed:false }).addTo(map);
    }

    // fit bounds
    const grp = editMode ? editGroup : poiCluster;
    try{
      const b = grp.getBounds();
      if (b.isValid()) map.fitBounds(b.pad(0.1));
    }catch(e){}
  }

  async function loadLayers(){
    try{
      const res = await fetch('/user/api/layers.php');
      const gj2 = await res.json();
      if (layersGeo) {
        map.removeLayer(layersGeo);
      }
      layersGeo = L.geoJSON(gj2, {
        style: {
          color:'#22c55e',
          weight:2,
          opacity:.9,
          fillOpacity:.2
        }
      });
      overlayLayers['🧩 Layer GeoJSON'] = layersGeo;
      layersGeo.addTo(map);

      // Jika layer control sudah ada, update overlay
      if (layerControl) {
        layerControl.remove();
        layerControl = L.control.layers(baseLayers, overlayLayers, { collapsed:false }).addTo(map);
      }
    }catch(e){
      console.warn('layers fail', e);
    }
  }

  // initial load
  map.addLayer(poiCluster);
  await loadPOI();
  await loadLayers();

  // form events
  form.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    await loadPOI();
    const {q, kategori} = getFilters();
    const qs = buildQuery({q,kategori});
    btnExport.href = '/user/api/geopoints_export.php' + (qs ? ('?'+qs) : '');
  });

  btnReset.addEventListener('click', async () => {
    form.q.value = '';
    form.kategori.value = '';
    await loadPOI();
    btnExport.href = '/user/api/geopoints_export.php';
  });

  // export initial href
  btnExport.href = '/user/api/geopoints_export.php';

  // Add Mode (klik peta -> modal -> POST create.php)
  btnAdd.addEventListener('click', () => {
    addMode = !addMode;
    if (addMode && editMode) {
      // matikan edit jika add aktif
      editMode = false;
      btnEdit.classList.remove('btn-warning');
      btnEdit.classList.add('btn-outline-warning');
      map.removeLayer(editGroup);
      map.addLayer(poiCluster);
    }
    btnAdd.classList.toggle('btn-outline-dark', !addMode);
    btnAdd.classList.toggle('btn-success', addMode);
    btnAdd.textContent = addMode ? '✔ Mode Tambah Aktif (klik peta)' : '➕ Mode Tambah';
    if (!addMode && tempMarker) {
      map.removeLayer(tempMarker);
      tempMarker = null;
    }
  });

  map.on('click', (e) => {
    if (!addMode) return;
    const {lat, lng} = e.latlng;
    if (tempMarker) map.removeLayer(tempMarker);
    tempMarker = L.marker([lat, lng]).addTo(map).bindPopup('Titik baru').openPopup();
    poiForm.lat.value = lat.toFixed(6);
    poiForm.lng.value = lng.toFixed(6);
    poiForm.nama.value = '';
    poiForm.kategori.value = '';
    poiModal.show();
  });

  poiForm.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const fd = new FormData(poiForm);
    try{
      const res = await fetch('/user/geopoint/actions/create.php', {
        method:'POST',
        body:fd,
        credentials:'same-origin'
      });
      if (!res.ok) throw new Error('HTTP '+res.status);
      location.reload();
    }catch(e){
      alert('Gagal menyimpan titik.');
    }
  });

  // Edit Mode (drag markers)
  btnEdit.addEventListener('click', async () => {
    editMode = !editMode;
    if (editMode) {
      addMode = false;
      btnAdd.classList.remove('btn-success');
      btnAdd.classList.add('btn-outline-dark');
      btnAdd.textContent='➕ Mode Tambah';
      if (tempMarker) {
        map.removeLayer(tempMarker);
        tempMarker=null;
      }
      if (map.hasLayer(poiCluster)) map.removeLayer(poiCluster);
      if (!map.hasLayer(editGroup)) map.addLayer(editGroup);
      btnEdit.classList.remove('btn-outline-warning');
      btnEdit.classList.add('btn-warning');
      await loadPOI(); // muat ulang supaya draggable layer fresh
    } else {
      if (map.hasLayer(editGroup)) map.removeLayer(editGroup);
      if (!map.hasLayer(poiCluster)) map.addLayer(poiCluster);
      btnEdit.classList.remove('btn-warning');
      btnEdit.classList.add('btn-outline-warning');
      await loadPOI();
    }
  });

});
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>
