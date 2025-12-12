<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/constants.php';

// Pastikan koneksi database
if (!isset($conn) && isset($pdo) && $pdo instanceof PDO) { $conn = $pdo; }

// ===== Definisi Kategori, Label, & Style (Ikon/Warna) =====
$categories = [
    'batas_desa' => ['label' => 'Batas Desa',      'icon' => 'fa-map-marked-alt', 'color' => 'warning', 'bg' => '#fff3cd', 'text' => '#856404'],
    'fasilitas'  => ['label' => 'Fasilitas Umum',  'icon' => 'fa-hospital',       'color' => 'info',    'bg' => '#d1ecf1', 'text' => '#0c5460'],
    'sawah'      => ['label' => 'Sawah',           'icon' => 'fa-seedling',       'color' => 'success', 'bg' => '#d4edda', 'text' => '#155724'],
    'kebun'      => ['label' => 'Kebun',           'icon' => 'fa-tree',           'color' => 'success', 'bg' => '#c3e6cb', 'text' => '#155724'],
    'hutan'      => ['label' => 'Hutan',           'icon' => 'fa-mountain',       'color' => 'primary', 'bg' => '#cce5ff', 'text' => '#004085'],
    'lainnya'    => ['label' => 'Lainnya',         'icon' => 'fa-layer-group',    'color' => 'secondary','bg'=> '#e2e3e5', 'text' => '#383d41'],
];

// Inisialisasi hitungan 0
$totByCat = array_fill_keys(array_keys($categories), 0);
$hasMapCategory = false;

// Ambil data jumlah peta dari database
try {
    $stmt = $conn->query("SHOW COLUMNS FROM tematik_maps LIKE 'map_category'");
    $hasMapCategory = (bool)($stmt && $stmt->fetch(PDO::FETCH_NUM));
    if ($hasMapCategory) {
        $q = $conn->query("
            SELECT map_category, COUNT(*) AS total
            FROM tematik_maps
            WHERE is_public = 1
            GROUP BY map_category
        ");
        $rows = $q ? $q->fetchAll(PDO::FETCH_ASSOC) : [];
        foreach ($rows as $r) {
            $cat = (string)$r['map_category'];
            if (isset($totByCat[$cat])) $totByCat[$cat] = (int)$r['total'];
        }
    }
} catch (Throwable $e) { /* Ignore error */ }
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Geodesa — Katalog Peta Publik</title>
    
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <style>
        body { font-family: 'Poppins', sans-serif; background-color: #f8f9fa; color: #333; }
        
        /* Navbar Glassmorphism */
        .navbar-custom {
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(10px);
            border-bottom: 1px solid rgba(0,0,0,0.05);
        }
        
        /* Hero Section */
        .hero-section {
            background: white;
            padding: 80px 0 50px;
            border-bottom: 1px solid #eee;
            margin-bottom: 40px;
        }
        
        /* Cards */
        .cat-card {
            border: none;
            border-radius: 15px;
            background: white;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            transition: all 0.3s cubic-bezier(0.25, 0.8, 0.25, 1);
            height: 100%;
            text-decoration: none;
            color: inherit;
            overflow: hidden;
            position: relative;
        }
        .cat-card:hover {
            transform: translateY(-8px);
            box-shadow: 0 15px 30px rgba(0,0,0,0.1);
            border-bottom: 4px solid var(--hover-color, #0d6efd);
        }
        .icon-circle {
            width: 60px; height: 60px;
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-size: 1.5rem;
            margin-bottom: 15px;
        }
    </style>
</head>
<body>

<nav class="navbar navbar-expand-lg navbar-custom fixed-top">
    <div class="container">
        <a class="navbar-brand fw-bold" href="/public/home.php">
            <i class="fas fa-map-marked-alt text-primary me-2"></i> GEODESA
        </a>
        <div class="d-flex gap-2">
            <a href="/public/home.php" class="btn btn-outline-secondary btn-sm rounded-pill px-3">Beranda</a>
            <a href="/admin/login.php" class="btn btn-primary btn-sm rounded-pill px-3">Login</a>
        </div>
    </div>
</nav>

<section class="hero-section text-center">
    <div class="container">
        <span class="badge bg-primary bg-opacity-10 text-primary px-3 py-2 rounded-pill mb-3">
            <i class="fas fa-globe-asia me-2"></i> Data Publik
        </span>
        <h1 class="fw-bold display-5 mb-3">Jelajahi Peta Desa</h1>
        <p class="text-muted lead mx-auto" style="max-width: 600px;">
            Kumpulan data geospasial yang terbuka untuk umum. Pilih kategori di bawah ini untuk melihat persebaran data.
        </p>
    </div>
</section>

<div class="container pb-5">
    <?php if (!$hasMapCategory): ?>
        <div class="alert alert-warning border-0 shadow-sm rounded-3 mb-4">
            <i class="fas fa-exclamation-triangle me-2"></i> Sistem mendeteksi kolom kategori belum dikonfigurasi penuh di database.
        </div>
    <?php endif; ?>

    <div class="row g-4">
        <?php foreach ($categories as $catKey => $style): 
            $total = (int)($totByCat[$catKey] ?? 0);
        ?>
        <div class="col-md-6 col-lg-4">
            <a href="category.php?cat=<?= urlencode($catKey) ?>" class="cat-card d-block p-4" style="--hover-color: <?= $style['text'] ?>">
                <div class="d-flex align-items-center justify-content-between mb-3">
                    <div class="icon-circle" style="background-color: <?= $style['bg'] ?>; color: <?= $style['text'] ?>;">
                        <i class="fas <?= $style['icon'] ?>"></i>
                    </div>
                    <span class="badge rounded-pill bg-light text-secondary border px-3">
                        <?= $total ?> Peta
                    </span>
                </div>
                <h4 class="fw-bold mb-2"><?= htmlspecialchars($style['label']) ?></h4>
                <p class="text-muted small mb-3">
                    Klik untuk melihat semua peta digital yang terdaftar dalam kategori ini secara interaktif.
                </p>
                <div class="text-primary fw-medium small">
                    Buka Peta <i class="fas fa-arrow-right ms-1"></i>
                </div>
            </a>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<footer class="text-center py-4 text-muted small border-top mt-auto">
    &copy; <?= date('Y') ?> Geodesa System. Aksesibilitas Diutamakan.
</footer>

</body>
</html>