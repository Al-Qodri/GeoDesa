<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/constants.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) { http_response_code(404); exit('Peta tidak ditemukan'); }
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Viewer Peta - Geodesa</title>
    
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="/assets/leaflet/leaflet.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">

    <style>
        body { font-family: 'Poppins', sans-serif; overflow: hidden; height: 100vh; display: flex; flex-direction: column; }
        
        /* Navbar Minimalis */
        .navbar-map {
            background: white;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            z-index: 1000;
            height: 60px;
        }

        /* Map Container Full Height */
        #map-container {
            flex-grow: 1;
            position: relative;
            background: #eee;
        }
        #map { width: 100%; height: 100%; z-index: 1; }

        /* Floating Info Panel */
        .info-panel {
            position: absolute;
            top: 20px;
            left: 20px;
            width: 350px;
            max-width: 90%;
            background: white;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.15);
            z-index: 999;
            padding: 20px;
            transition: transform 0.3s;
        }
        @media (max-width: 576px) {
            .info-panel {
                top: auto; bottom: 20px; left: 10px; right: 10px;
                width: auto;
            }
        }

        /* Loading Overlay */
        #loading {
            position: absolute; top:0; left:0; width:100%; height:100%;
            background: rgba(255,255,255,0.8);
            display: flex; align-items: center; justify-content: center;
            z-index: 2000;
        }
    </style>
</head>
<body>

    <nav class="navbar navbar-map px-3 d-flex justify-content-between align-items-center">
        <a href="index.php" class="btn btn-outline-secondary btn-sm rounded-pill">
            <i class="fas fa-arrow-left me-1"></i> Kembali
        </a>
        <div class="fw-bold text-primary">GEODESA VIEW</div>
        <div></div>
    </nav>

    <div id="map-container">
        
        <div id="loading">
            <div class="spinner-border text-primary" role="status"></div>
        </div>

        <div class="info-panel" id="infoCard" style="display:none;">
            <span class="badge bg-primary mb-2" id="mapCategory">Kategori</span>
            <h5 class="fw-bold mb-2" id="mapTitle">Memuat Peta...</h5>
            <p class="text-muted small mb-3" id="mapDesc">Memuat detail area...</p>
            
            <div class="d-grid gap-2">
                <button class="btn btn-light btn-sm text-start" disabled>
                    <i class="fas fa-map-marker-alt text-danger me-2"></i> <span id="mapLoc">-</span>
                </button>
            </div>
            <hr>
            <small class="text-muted" style="font-size: 0.75rem;">
                &copy; Data resmi Desa
            </small>
        </div>

        <div id="map"></div>
    </div>

    <script src="/assets/leaflet/leaflet.js"></script>
    <script>
    (function(){
        // 1. Inisialisasi Peta
        const map = L.map('map', { zoomControl: false }).setView([-2.5, 118], 5);
        L.control.zoom({ position: 'bottomright' }).addTo(map);

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; OpenStreetMap',
            maxZoom: 19
        }).addTo(map);

        // 2. Styling
        function stylePoly() { 
            return { color: '#0d6efd', weight: 2, fillColor: '#3d8bfd', fillOpacity: 0.3 }; 
        }
        function styleLine() { 
            return { color: '#0d6efd', weight: 3 }; 
        }

        // 3. Layer Group
        const geoLayer = L.geoJSON(null, {
            style: f => (f.geometry?.type?.includes('Polygon')) ? stylePoly() : styleLine(),
            onEachFeature: (f, lyr) => {
                // Set Info ke Popup juga
                lyr.bindPopup(`<strong>${f.properties.__title || 'Detail'}</strong>`);
            },
            pointToLayer: (f, latlng) => L.marker(latlng)
        }).addTo(map);

        // 4. Fetch Data
        fetch('/public/api/public_tematik_single.php?id=<?= (int)$id ?>')
            .then(r => r.ok ? r.json() : Promise.reject('Gagal'))
            .then(gj => {
                // Sembunyikan Loading
                document.getElementById('loading').style.display = 'none';
                
                // Render GeoJSON
                geoLayer.clearLayers();
                geoLayer.addData(gj);
                
                // Zoom ke area
                try { 
                    const bounds = geoLayer.getBounds();
                    if(bounds.isValid()) map.fitBounds(bounds, { padding: [50, 50], maxZoom: 16 });
                } catch(e){}

                // Isi Info Panel
                const props = gj.features?.[0]?.properties || {};
                document.getElementById('infoCard').style.display = 'block';
                document.getElementById('mapTitle').textContent = props.__title || 'Peta Tanpa Judul';
                document.getElementById('mapCategory').textContent = (props.__category || 'Umum').toUpperCase();
                document.getElementById('mapDesc').textContent = props.keterangan || 'Tidak ada keterangan tambahan.';
                document.getElementById('mapLoc').textContent = props.nama || props.desa || 'Wilayah Desa';
            })
            .catch(err => {
                document.getElementById('loading').innerHTML = '<span class="text-danger">Gagal memuat peta.</span>';
            });
    })();
    </script>
</body>
</html>