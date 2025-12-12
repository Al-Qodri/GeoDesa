<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/constants.php';

$allowed = ['batas_desa','fasilitas','sawah','kebun','hutan','lainnya'];
$cat = isset($_GET['cat']) ? $_GET['cat'] : 'batas_desa';
if (!in_array($cat, $allowed)) $cat = 'batas_desa';

$labels = [
    'batas_desa' => ['Peta Batas Desa', 'warning'],
    'fasilitas'  => ['Fasilitas Umum', 'info'],
    'sawah'      => ['Area Persawahan', 'success'],
    'kebun'      => ['Perkebunan', 'success'],
    'hutan'      => ['Kawasan Hutan', 'primary'],
    'lainnya'    => ['Peta Lainnya', 'secondary'],
];
list($title, $colorCtx) = $labels[$cat] ?? ['Peta Publik', 'primary'];
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($title) ?> — Geodesa</title>
    
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="/assets/leaflet/leaflet.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">

    <style>
        body { font-family: 'Poppins', sans-serif; height: 100vh; display: flex; flex-direction: column; overflow: hidden; }
        #map { flex-grow: 1; z-index: 1; }
        
        /* Sidebar/Overlay Panel */
        .overlay-panel {
            position: absolute;
            top: 80px; left: 20px;
            width: 320px;
            background: white;
            border-radius: 12px;
            box-shadow: 0 8px 25px rgba(0,0,0,0.1);
            z-index: 999;
            display: flex; flex-direction: column;
            max-height: calc(100vh - 120px);
        }
        .overlay-header {
            padding: 15px 20px;
            border-bottom: 1px solid #eee;
            background: #fff;
            border-radius: 12px 12px 0 0;
        }
        .overlay-body {
            padding: 0;
            overflow-y: auto;
        }
        .item-list {
            list-style: none; padding: 0; margin: 0;
        }
        .item-list li {
            padding: 12px 20px;
            border-bottom: 1px solid #f8f9fa;
            cursor: pointer;
            transition: background 0.2s;
        }
        .item-list li:hover { background: #f1f8ff; }
        .item-list li:last-child { border-bottom: none; }
        
        /* Mobile adjustment */
        @media (max-width: 768px) {
            .overlay-panel {
                top: auto; bottom: 0; left: 0; right: 0;
                width: 100%; border-radius: 20px 20px 0 0;
                max-height: 40vh;
            }
        }
    </style>
</head>
<body>

    <nav class="navbar navbar-light bg-white border-bottom px-3" style="height: 60px; z-index: 1000;">
        <div class="d-flex align-items-center w-100">
            <a href="index.php" class="btn btn-light rounded-circle me-3" title="Kembali">
                <i class="fas fa-arrow-left"></i>
            </a>
            <div class="d-flex align-items-center">
                <div class="bg-<?= $colorCtx ?> text-white rounded p-1 me-2 d-flex align-items-center justify-content-center" style="width:32px;height:32px">
                    <i class="fas fa-layer-group"></i>
                </div>
                <div>
                    <h6 class="mb-0 fw-bold"><?= $title ?></h6>
                    <small class="text-muted">Mode Gabungan</small>
                </div>
            </div>
        </div>
    </nav>

    <div class="overlay-panel">
        <div class="overlay-header">
            <h6 class="fw-bold mb-0 text-secondary">Daftar Objek (<span id="countItem">0</span>)</h6>
        </div>
        <div class="overlay-body">
            <ul class="item-list" id="mapList">
                <li class="text-center text-muted py-4 small">
                    <div class="spinner-border spinner-border-sm mb-2" role="status"></div>
                    <div>Memuat data...</div>
                </li>
            </ul>
        </div>
    </div>

    <div id="map"></div>

    <script src="/assets/leaflet/leaflet.js"></script>
    <script>
    (function(){
        const catName = "<?= $cat ?>";
        const map = L.map('map', { zoomControl: false }).setView([-2.5, 118], 5);
        L.control.zoom({ position: 'topright' }).addTo(map);

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; OSM', maxZoom: 19
        }).addTo(map);

        const markers = L.layerGroup().addTo(map);
        const listEl = document.getElementById('mapList');
        const countEl = document.getElementById('countItem');

        // Style
        function getStyle() {
            return { color: '#0d6efd', weight: 2, fillColor: '#ffc107', fillOpacity: 0.4 };
        }

        fetch('/public/api/public_tematik_category.php?cat=' + catName)
            .then(r => r.json())
            .then(data => {
                listEl.innerHTML = '';
                markers.clearLayers();

                if(!data.features || data.features.length === 0) {
                    listEl.innerHTML = '<li class="text-center text-muted py-3">Tidak ada data.</li>';
                    countEl.textContent = '0';
                    return;
                }

                countEl.textContent = data.features.length;
                let bounds = L.latLngBounds([]);

                data.features.forEach((f, index) => {
                    // 1. Tambah ke Peta
                    const layer = L.geoJSON(f, {
                        style: getStyle(),
                        pointToLayer: (feat, latlng) => L.circleMarker(latlng, { radius: 6, color: '#0d6efd', fillColor: '#fff', fillOpacity: 1 })
                    });
                    
                    const title = f.properties.__title || f.properties.nama || 'Tanpa Nama';
                    const link = f.properties.__tematik_id ? `<br><a href="view.php?id=${f.properties.__tematik_id}">Buka Detail</a>` : '';
                    
                    layer.bindPopup(`<strong>${title}</strong>${link}`);
                    markers.addLayer(layer);
                    
                    try { bounds.extend(layer.getBounds()); } catch(e){}

                    // 2. Tambah ke List Sidebar
                    const li = document.createElement('li');
                    li.innerHTML = `
                        <div class="fw-medium text-dark">${title}</div>
                        <div class="small text-muted text-truncate">${f.properties.keterangan || 'Tidak ada info'}</div>
                    `;
                    li.onclick = () => {
                        map.fitBounds(layer.getBounds(), { padding:[50,50], maxZoom: 15 });
                        layer.openPopup();
                    };
                    listEl.appendChild(li);
                });

                if(bounds.isValid()) map.fitBounds(bounds, { padding: [50,50] });
            })
            .catch(err => {
                listEl.innerHTML = '<li class="text-danger text-center py-3">Gagal memuat data.</li>';
            });
    })();
    </script>
</body>
</html>