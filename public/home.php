<?php
declare(strict_types=1);

// 1. CONFIG & SESSION
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/constants.php';

if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }

// Opsional: Redirect jika sudah login (bisa di-uncomment jika perlu)
/*
if (($_SESSION['role'] ?? null) === ROLE_ADMIN) { header('Location: /admin/dashboard.php'); exit; }
if (($_SESSION['role'] ?? null) === ROLE_USER)  { header('Location: /user/dashboard.php'); exit; }
*/

// 2. DATA KATEGORI (LOGIKA PHP TETAP SAMA)
$labelCat = [
    'batas_desa' => 'Batas Desa',
    'fasilitas'  => 'Fasilitas Umum',
    'sawah'      => 'Sawah / Pertanian',
    'kebun'      => 'Perkebunan',
    'hutan'      => 'Kawasan Hutan',
    'lainnya'    => 'Lainnya',
];

// Mapping Ikon & Warna untuk UI Baru
$styleCat = [
    'batas_desa' => ['icon' => 'fa-map-marked-alt', 'color' => 'warning', 'bg' => '#fff3cd', 'text' => '#856404'],
    'fasilitas'  => ['icon' => 'fa-hospital',       'color' => 'info',    'bg' => '#d1ecf1', 'text' => '#0c5460'],
    'sawah'      => ['icon' => 'fa-seedling',       'color' => 'success', 'bg' => '#d4edda', 'text' => '#155724'],
    'kebun'      => ['icon' => 'fa-tree',           'color' => 'success', 'bg' => '#c3e6cb', 'text' => '#155724'],
    'hutan'      => ['icon' => 'fa-mountain',       'color' => 'primary', 'bg' => '#cce5ff', 'text' => '#004085'],
    'lainnya'    => ['icon' => 'fa-layer-group',    'color' => 'secondary','bg'=> '#e2e3e5', 'text' => '#383d41'],
];

$totByCat = array_fill_keys(array_keys($labelCat), 0);
$hasMapCategory = false;

try {
    $stmt = $conn->query("SHOW COLUMNS FROM tematik_maps LIKE 'map_category'");
    $hasMapCategory = (bool)($stmt && $stmt->fetch(PDO::FETCH_NUM));
    if ($hasMapCategory) {
        $q = $conn->query("SELECT map_category, COUNT(*) AS total FROM tematik_maps WHERE is_public = 1 GROUP BY map_category");
        $rows = $q ? $q->fetchAll(PDO::FETCH_ASSOC) : [];
        foreach ($rows as $r) {
            $cat = (string)$r['map_category'];
            if (isset($totByCat[$cat])) $totByCat[$cat] = (int)$r['total'];
        }
    }
} catch (Throwable $e) { /* Ignore */ }
?>

<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Geodesa — Sistem Informasi Geospasial Desa</title>
    <meta name="description" content="Platform pemetaan desa digital yang partisipatif, transparan, dan akuntabel.">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/assets/leaflet/leaflet.css">

    <style>
        :root {
            --primary-gradient: linear-gradient(135deg, #0f2027 0%, #203a43 50%, #2c5364 100%);
            --accent-color: #4facfe;
            --body-bg: #f8f9fa;
        }

        body {
            font-family: 'Poppins', sans-serif;
            background-color: var(--body-bg);
            color: #333;
            overflow-x: hidden;
        }

        /* NAVBAR GLASSMORPHISM */
        .navbar-custom {
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            border-bottom: 1px solid rgba(0,0,0,0.05);
            padding: 15px 0;
            transition: all 0.3s;
        }
        .navbar-brand {
            font-weight: 800;
            letter-spacing: -0.5px;
            color: #0f2027 !important;
        }
        .nav-link {
            font-weight: 500;
            color: #555 !important;
            margin: 0 10px;
        }
        .nav-link:hover { color: var(--accent-color) !important; }

        /* HERO SECTION */
        .hero-section {
            padding: 120px 0 80px;
            background: white;
            position: relative;
            overflow: hidden;
        }
        .hero-bg-shape {
            position: absolute;
            top: -10%;
            right: -10%;
            width: 50%;
            height: 100%;
            background: radial-gradient(circle, rgba(79,172,254,0.1) 0%, rgba(255,255,255,0) 70%);
            z-index: 0;
        }
        .hero-title {
            font-size: 3rem;
            font-weight: 800;
            line-height: 1.2;
            background: -webkit-linear-gradient(45deg, #0f2027, #2c5364);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        .hero-map-container {
            height: 400px;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 20px 40px rgba(0,0,0,0.15);
            border: 4px solid white;
            position: relative;
            z-index: 1;
        }
        #heroMap { width: 100%; height: 100%; }

        /* CARDS */
        .feature-card {
            border: none;
            border-radius: 15px;
            background: white;
            padding: 30px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
            transition: transform 0.3s, box-shadow 0.3s;
            height: 100%;
        }
        .feature-card:hover {
            transform: translateY(-10px);
            box-shadow: 0 15px 35px rgba(0,0,0,0.1);
        }
        .icon-box {
            width: 60px;
            height: 60px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            margin-bottom: 20px;
        }

        /* CATEGORY CARDS */
        .cat-card {
            text-decoration: none;
            color: inherit;
            display: block;
            border-radius: 15px;
            overflow: hidden;
            background: white;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            transition: 0.3s;
            border: 1px solid rgba(0,0,0,0.03);
            height: 100%;
        }
        .cat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0,0,0,0.1);
            border-color: var(--accent-color);
        }
        .cat-body { padding: 20px; }
        .cat-count { font-size: 0.85rem; color: #888; }

        /* VISI MISI */
        .visimisi-section {
            background: var(--primary-gradient);
            color: white;
            border-radius: 30px;
            padding: 60px 40px;
            position: relative;
            overflow: hidden;
        }
        .visimisi-section::before {
            content: '';
            position: absolute;
            top: 0; left: 0; right: 0; bottom: 0;
            background: url('data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSI0MCIgaGVpZ2h0PSI0MCIgdmlld0JveD0iMCAwIDQwIDQwIj48ZyBmaWxsLXJ1bGU9ImV2ZW5vZGQiPjxwYXRoIGQ9IkQwIDQwTDQwIDBIMjBMMCAyMHpNNDAgNDBWMjBMMjAgNDB6IiBmaWxsPSIjZmZmIiBmaWxsLW9wYWNpdHk9IjAuMDUiLz48L2c+PC9zdmc+');
            opacity: 0.3;
        }

        /* RESPONSIVE */
        @media (max-width: 991px) {
            .hero-section { padding-top: 100px; text-align: center; }
            .hero-title { font-size: 2.2rem; }
            .hero-map-container { height: 300px; margin-top: 30px; }
            .navbar-collapse {
                background: white;
                padding: 20px;
                border-radius: 10px;
                box-shadow: 0 10px 30px rgba(0,0,0,0.1);
                margin-top: 10px;
            }
        }
    </style>
</head>
<body>

    <nav class="navbar navbar-expand-lg navbar-custom fixed-top">
        <div class="container">
            <a class="navbar-brand d-flex align-items-center" href="/public/home.php">
                <div class="bg-primary text-white rounded-3 d-flex align-items-center justify-content-center me-2" style="width:40px; height:40px; font-size:1.2rem;">
                    <i class="fas fa-map-marked-alt"></i>
                </div>
                GEODESA
            </a>
            <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto align-items-center">
                    <li class="nav-item"><a class="nav-link" href="#fitur">Fitur</a></li>
                    <li class="nav-item"><a class="nav-link" href="#kategori">Peta Publik</a></li>
                    <li class="nav-item ms-lg-2">
                        <a href="/public/maps/index.php" class="btn btn-outline-primary rounded-pill px-4 btn-sm">Jelajahi Peta</a>
                    </li>
                    <li class="nav-item ms-lg-2 mt-2 mt-lg-0">
                        <a href="/admin/login.php" class="btn btn-primary rounded-pill px-4 btn-sm shadow-sm">Login Admin</a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <section class="hero-section">
        <div class="hero-bg-shape"></div>
        <div class="container">
            <div class="row align-items-center">
                <div class="col-lg-6 z-2">
                    <span class="badge bg-primary bg-opacity-10 text-primary px-3 py-2 rounded-pill mb-3 fw-semibold">
                        <i class="fas fa-globe-asia me-2"></i> Sistem Informasi Geospasial
                    </span>
                    <h1 class="hero-title mb-3">Pemetaan Desa yang Transparan & Akurat.</h1>
                    <p class="lead text-muted mb-4">
                        Kelola data spasial, gambar peta tematik, dan publikasikan informasi desa dalam satu platform yang terintegrasi dan mudah digunakan.
                    </p>
                    <div class="d-flex gap-3 justify-content-center justify-content-lg-start">
                        <a href="/user/projects/tematik_new.php" class="btn btn-primary btn-lg rounded-pill shadow-lg px-4">
                            <i class="fas fa-pen-fancy me-2"></i> Buat Peta
                        </a>
                        <a href="/user/layers/upload.php" class="btn btn-white border btn-lg rounded-pill shadow-sm px-4">
                            Upload Layer
                        </a>
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="hero-map-container">
                        <div id="heroMap"></div>
                        <div class="position-absolute bottom-0 start-0 m-3 bg-white px-3 py-1 rounded shadow-sm small fw-bold text-primary z-3">
                            <i class="fas fa-satellite-dish me-1"></i> Live Preview
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section id="fitur" class="py-5">
        <div class="container py-4">
            <div class="text-center mb-5">
                <h6 class="text-primary fw-bold text-uppercase ls-1">Kenapa Geodesa?</h6>
                <h2 class="fw-bold display-6">Fitur Unggulan</h2>
            </div>

            <div class="row g-4">
                <div class="col-md-6 col-lg-4">
                    <div class="feature-card">
                        <div class="icon-box bg-primary bg-opacity-10 text-primary">
                            <i class="fas fa-layer-group"></i>
                        </div>
                        <h4 class="fw-bold mb-3">Manajemen Layer</h4>
                        <p class="text-muted">Upload file GeoJSON & GPKG dengan mudah. Sistem otomatis membaca dan menampilkan data spasial Anda.</p>
                    </div>
                </div>
                <div class="col-md-6 col-lg-4">
                    <div class="feature-card">
                        <div class="icon-box bg-success bg-opacity-10 text-success">
                            <i class="fas fa-draw-polygon"></i>
                        </div>
                        <h4 class="fw-bold mb-3">Kanvas Digital</h4>
                        <p class="text-muted">Gambar langsung poligon, garis, atau titik di atas peta. Simpan histori perubahan dan edit kapan saja.</p>
                    </div>
                </div>
                <div class="col-md-6 col-lg-4">
                    <div class="feature-card">
                        <div class="icon-box bg-warning bg-opacity-10 text-warning">
                            <i class="fas fa-chart-pie"></i>
                        </div>
                        <h4 class="fw-bold mb-3">Peta Tematik</h4>
                        <p class="text-muted">Buat peta tematik dengan klasifikasi warna otomatis. Visualisasikan data statistik desa secara menarik.</p>
                    </div>
                </div>
                <div class="col-md-6 col-lg-4">
                    <div class="feature-card">
                        <div class="icon-box bg-danger bg-opacity-10 text-danger">
                            <i class="fas fa-map-marker-alt"></i>
                        </div>
                        <h4 class="fw-bold mb-3">Geopoint (POI)</h4>
                        <p class="text-muted">Tandai lokasi penting (sekolah, kantor desa, lahan) dengan pin interaktif dan informasi detail.</p>
                    </div>
                </div>
                <div class="col-md-6 col-lg-4">
                    <div class="feature-card">
                        <div class="icon-box bg-info bg-opacity-10 text-info">
                            <i class="fas fa-ruler-combined"></i>
                        </div>
                        <h4 class="fw-bold mb-3">Alat Ukur Akurat</h4>
                        <p class="text-muted">Hitung luas area dan keliling secara geodesik. Sangat berguna untuk perencanaan tata ruang desa.</p>
                    </div>
                </div>
                <div class="col-md-6 col-lg-4">
                    <div class="feature-card">
                        <div class="icon-box bg-dark bg-opacity-10 text-dark">
                            <i class="fas fa-share-alt"></i>
                        </div>
                        <h4 class="fw-bold mb-3">Publikasi Mudah</h4>
                        <p class="text-muted">Atur visibilitas peta menjadi publik atau privat. Bagikan tautan peta kepada warga dengan satu klik.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section id="kategori" class="py-5 bg-light">
        <div class="container">
            <div class="d-flex justify-content-between align-items-end mb-4">
                <div>
                    <h2 class="fw-bold mb-1">Jelajahi Kategori Peta</h2>
                    <p class="text-muted mb-0">Temukan peta berdasarkan klasifikasi data.</p>
                </div>
                <a href="/public/maps/index.php" class="btn btn-outline-primary rounded-pill btn-sm d-none d-md-block">Lihat Semua <i class="fas fa-arrow-right ms-1"></i></a>
            </div>

            <?php if (!$hasMapCategory): ?>
                <div class="alert alert-warning border-0 shadow-sm rounded-3">
                    <i class="fas fa-info-circle me-2"></i> Kategori peta belum dikonfigurasi sepenuhnya di database.
                </div>
            <?php endif; ?>

            <div class="row g-3">
                <?php foreach ($labelCat as $catKey => $catLabel): 
                    $style = $styleCat[$catKey] ?? $styleCat['lainnya'];
                    $total = (int)($totByCat[$catKey] ?? 0);
                ?>
                <div class="col-6 col-md-4 col-lg-2">
                    <a href="/public/maps/category.php?cat=<?= urlencode($catKey) ?>" class="cat-card h-100 text-center">
                        <div class="cat-body py-4">
                            <div class="d-inline-flex align-items-center justify-content-center rounded-circle mb-3" 
                                 style="width:50px; height:50px; background-color: <?= $style['bg'] ?>; color: <?= $style['text'] ?>;">
                                <i class="fas <?= $style['icon'] ?> fa-lg"></i>
                            </div>
                            <h6 class="fw-bold text-dark mb-1"><?= htmlspecialchars($catLabel) ?></h6>
                            <span class="cat-count"><?= $total ?> Peta Tersedia</span>
                        </div>
                    </a>
                </div>
                <?php endforeach; ?>
            </div>
            
            <div class="d-block d-md-none mt-3 text-center">
                <a href="/public/maps/index.php" class="btn btn-outline-primary w-100 rounded-pill">Lihat Semua Kategori</a>
            </div>
        </div>
    </section>

    <section class="py-5">
        <div class="container">
            <div class="visimisi-section shadow-lg">
                <div class="row g-5 align-items-center position-relative z-2">
                    <div class="col-lg-5 text-center text-lg-start">
                        <span class="text-warning fw-bold text-uppercase ls-1 mb-2 d-block">Visi & Misi</span>
                        <h2 class="fw-bold mb-4">Kabupaten Lebak<br>2025–2029</h2>
                        <div class="p-4 bg-white bg-opacity-10 rounded-4 border border-light border-opacity-25 backdrop-blur">
                            <h4 class="fw-bold text-warning mb-2">VISI:</h4>
                            <p class="fst-italic fs-5 mb-0">
                                "Mewujudkan Kabupaten Lebak yang <strong>Rukun, Unggul, Hegar, Aman, dan Yakin (RUHAY)</strong>."
                            </p>
                        </div>
                    </div>
                    <div class="col-lg-7">
                        <div class="bg-white text-dark rounded-4 p-4 p-md-5 shadow-sm">
                            <h5 class="fw-bold mb-3 border-bottom pb-2"><i class="fas fa-bullseye text-primary me-2"></i> Misi Utama</h5>
                            <ul class="list-unstyled mb-0 d-flex flex-column gap-3">
                                <li class="d-flex"><i class="fas fa-check-circle text-success mt-1 me-3"></i> Tata kelola pemerintahan yang baik, bersih, & digital.</li>
                                <li class="d-flex"><i class="fas fa-check-circle text-success mt-1 me-3"></i> Hilirisasi ekonomi daerah berkelanjutan berbasis potensi lokal.</li>
                                <li class="d-flex"><i class="fas fa-check-circle text-success mt-1 me-3"></i> SDM unggul dan menjunjung tinggi nilai kesetaraan.</li>
                                <li class="d-flex"><i class="fas fa-check-circle text-success mt-1 me-3"></i> Infrastruktur merata & berkualitas sesuai tata ruang.</li>
                                <li class="d-flex"><i class="fas fa-check-circle text-success mt-1 me-3"></i> Harmonisasi lingkungan & reduksi risiko bencana.</li>
                            </ul>
                            <div class="mt-4 text-end">
                                <small class="text-muted">Sumber: <a href="https://lebakkab.go.id" target="_blank" class="text-primary text-decoration-none">lebakkab.go.id</a></small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <footer class="bg-white pt-5 pb-3 border-top mt-5">
        <div class="container">
            <div class="row g-4 mb-4">
                <div class="col-lg-4">
                    <h5 class="fw-bold mb-3 d-flex align-items-center">
                        <i class="fas fa-map-marked-alt text-primary me-2"></i> GEODESA
                    </h5>
                    <p class="text-muted small">
                        Platform Peta Desa Digital untuk transparansi dan tata kelola wilayah yang lebih baik. Dikembangkan untuk kemajuan desa.
                    </p>
                </div>
                <div class="col-6 col-lg-2">
                    <h6 class="fw-bold mb-3">Navigasi</h6>
                    <ul class="list-unstyled small">
                        <li class="mb-2"><a href="/public/home.php" class="text-decoration-none text-muted hover-primary">Beranda</a></li>
                        <li class="mb-2"><a href="/public/maps/index.php" class="text-decoration-none text-muted hover-primary">Peta Publik</a></li>
                        <li class="mb-2"><a href="/admin/login.php" class="text-decoration-none text-muted hover-primary">Login Admin</a></li>
                    </ul>
                </div>
                <div class="col-6 col-lg-2">
                    <h6 class="fw-bold mb-3">Tautan</h6>
                    <ul class="list-unstyled small">
                        <li class="mb-2"><a href="#" class="text-decoration-none text-muted hover-primary">Panduan</a></li>
                        <li class="mb-2"><a href="#" class="text-decoration-none text-muted hover-primary">Kebijakan Privasi</a></li>
                    </ul>
                </div>
                <div class="col-lg-4">
                    <h6 class="fw-bold mb-3">Hubungi Kami</h6>
                    <p class="small text-muted mb-2"><i class="fas fa-envelope me-2"></i> admin@geodesa.id</p>
                    <p class="small text-muted"><i class="fas fa-map-marker-alt me-2"></i> Kantor Desa, Lebak, Banten</p>
                </div>
            </div>
            <div class="row border-top pt-3">
                <div class="col-md-6 text-center text-md-start">
                    <small class="text-muted">&copy; <?= date('Y') ?> Geodesa System. All rights reserved.</small>
                </div>
                <div class="col-md-6 text-center text-md-end">
                    <small class="text-muted">Built with <i class="fas fa-heart text-danger"></i> & PHP</small>
                </div>
            </div>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="/assets/leaflet/leaflet.js"></script>
    
    <script>
    document.addEventListener("DOMContentLoaded", function() {
        // Initialize Map
        const map = L.map('heroMap', { 
            zoomControl: false, 
            attributionControl: false,
            scrollWheelZoom: false,
            doubleClickZoom: false,
            dragging: false // Static preview map
        });
        
        // Default View (Lebak/Banten approx)
        map.setView([-6.6, 106.2], 9); 

        // Tile Layer (Clean simple map)
        L.tileLayer('https://{s}.basemaps.cartocdn.com/rastertiles/voyager/{z}/{x}/{y}{r}.png', {
            attribution: '&copy; OpenStreetMap &copy; CARTO',
            subdomains: 'abcd',
            maxZoom: 19
        }).addTo(map);

        // Styling for Polygon
        function styleBatas(){ 
            return { 
                color: '#4facfe', 
                weight: 2, 
                opacity: 1,
                fillOpacity: 0.2, 
                fillColor: '#00f260' 
            }; 
        }

        // Fetch Data
        fetch('/api/public_batas_desa.php', { cache: 'no-store' })
          .then(r => r.ok ? r.json() : Promise.reject('No Data'))
          .then(gj => {
            if(gj) {
                const layer = L.geoJSON(gj, { style: styleBatas }).addTo(map);
                try { 
                    map.fitBounds(layer.getBounds(), { padding: [20, 20] }); 
                } catch(e){}
            }
          })
          .catch(e => console.log('Map preview data not available'));
    });
    </script>
</body>
</html>