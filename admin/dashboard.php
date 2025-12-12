<?php
declare(strict_types=1);

// 1. KONFIGURASI & AUTH
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/constants.php';
require_once __DIR__ . '/includes/auth.php'; // Guard: Pastikan user login

// Alias $pdo -> $conn jika belum ada
if (!isset($conn) && isset($pdo) && $pdo instanceof PDO) { $conn = $pdo; }

// 2. FUNGSI BANTUAN (UTILITIES)
function check_table_exists(PDO $pdo, string $name): bool {
    try {
        $q = $pdo->prepare("SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1");
        $q->execute([$name]); 
        return (bool)$q->fetchColumn();
    } catch (Throwable $e) { return false; }
}

function get_scalar(PDO $pdo, string $sql, array $params = [], $fallback = 0) {
    try { 
        $st = $pdo->prepare($sql); 
        $st->execute($params); 
        $v = $st->fetchColumn(); 
        return ($v === false || $v === null) ? $fallback : $v; 
    } catch(Throwable $e){ return $fallback; }
}

// 3. HITUNG DATA (METRICS)
$hasUsers         = check_table_exists($conn, 'users');
$hasLoginAttempts = check_table_exists($conn, 'login_attempts');

// Data untuk Cards
$totalUsers    = $hasUsers ? (int)get_scalar($conn, "SELECT COUNT(*) FROM users WHERE role IN ('USER','user')") : 0;
$totalAdmin    = $hasUsers ? (int)get_scalar($conn, "SELECT COUNT(*) FROM users WHERE role IN ('ADMIN','admin')") : 0;
$attemptsToday = $hasLoginAttempts ? (int)get_scalar($conn, "SELECT COUNT(*) FROM login_attempts WHERE DATE(created_at)=CURDATE()") : 0;

// Info Server
$phpVersion = PHP_VERSION;
$dbName     = defined('DB_NAME') ? DB_NAME : 'geo_desa';
$serverTime = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('H:i, d M Y');
$httpsOn    = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

// Status Modul (Untuk Tabel)
$plannedTables = ['desa','kecamatan','potensi_desa','warga','pengaduan','layer_geojson','geopoint'];
$plannedStatus = []; 
foreach ($plannedTables as $t){ 
    $plannedStatus[$t] = check_table_exists($conn, $t); 
}

// 4. INCLUDE HEADER (Memuat Sidebar & Navbar)
include 'includes/header.php';
?>

<div class="page-heading">
    <div class="page-title">
        <div class="row">
            <div class="col-12 col-md-6 order-md-1 order-last">
                <h3>Dashboard Overview</h3>
                <p class="text-subtitle text-muted">Selamat datang kembali, Admin! Berikut ringkasan sistem hari ini.</p>
            </div>
            <div class="col-12 col-md-6 order-md-2 order-first">
                <div class="d-flex justify-content-md-end justify-content-start">
                    <span class="badge bg-light text-secondary border px-3 py-2 rounded-pill">
                        <i class="bi bi-clock me-1"></i> <?= $serverTime ?> WIB
                    </span>
                </div>
            </div>
        </div>
    </div>

    <section class="section">

    <div class="row g-4 mb-4">
        
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm h-100 overflow-hidden text-white" 
                 style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); border-radius: 15px;">
                <div class="card-body position-relative p-4">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="mb-1 opacity-75 fw-medium">Total Pengguna</p>
                            <h2 class="mb-0 fw-bold"><?= number_format($totalUsers) ?></h2>
                        </div>
                        <div class="bg-white bg-opacity-25 rounded-circle d-flex align-items-center justify-content-center" style="width: 50px; height: 50px;">
                            <i class="bi bi-people-fill"></i>
                        </div>
                    </div>
                    <div class="mt-3 small opacity-75">
                        <i class="bi bi-arrow-up me-1"></i> Data Realtime
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm h-100 overflow-hidden text-white" 
                 style="background: linear-gradient(135deg, #ff9a9e 0%, #fecfef 99%, #fecfef 100%); border-radius: 15px;">
                <div class="card-body position-relative p-4" style="background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="mb-1 opacity-75 fw-medium">Administrator</p>
                            <h2 class="mb-0 fw-bold"><?= number_format($totalAdmin) ?></h2>
                        </div>
                        <div class="bg-white bg-opacity-25 rounded-circle d-flex align-items-center justify-content-center" style="width: 50px; height: 50px;">
                            <i class="bi bi-shield-check"></i>
                        </div>
                    </div>
                    <div class="mt-3 small opacity-75">
                        <i class="bi bi-check-circle me-1"></i> Akun Aktif
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm h-100 overflow-hidden text-white" 
                 style="background: linear-gradient(135deg, #f6d365 0%, #fda085 100%); border-radius: 15px;">
                <div class="card-body position-relative p-4">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="mb-1 opacity-75 fw-medium">Login Hari Ini</p>
                            <h2 class="mb-0 fw-bold"><?= number_format($attemptsToday) ?></h2>
                        </div>
                        <div class="bg-white bg-opacity-25 rounded-circle d-flex align-items-center justify-content-center" style="width: 50px; height: 50px;">
                            <i class="bi bi-key-fill"></i>
                        </div>
                    </div>
                    <div class="mt-3 small opacity-75">
                        <i class="bi bi-clock-history me-1"></i> Percobaan Masuk
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm h-100 overflow-hidden text-white" 
                 style="background: linear-gradient(135deg, #43e97b 0%, #38f9d7 100%); border-radius: 15px;">
                <div class="card-body position-relative p-4" style="background: linear-gradient(135deg, #0ba360 0%, #3cba92 100%);">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="mb-1 opacity-75 fw-medium">Status Server</p>
                            <h5 class="mb-0 fw-bold">Online</h5>
                        </div>
                        <div class="bg-white bg-opacity-25 rounded-circle d-flex align-items-center justify-content-center" style="width: 50px; height: 50px;">
                            <i class="bi bi-hdd-network"></i>
                        </div>
                    </div>
                    <div class="mt-3 small opacity-75">
                        PHP <?= $phpVersion ?> &bull; <?= $httpsOn ? 'HTTPS' : 'HTTP' ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-5">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-header bg-white border-0 pt-4 px-4">
                    <h5 class="fw-bold mb-0 text-secondary"><i class="bi bi-lightning-charge-fill me-2 text-primary"></i> Aksi Cepat</h5>
                </div>
                <div class="card-body px-4 pt-4">
                    <div class="d-grid gap-3">
                        <a href="users.php" class="btn btn-outline-primary text-start p-3 rounded-3 d-flex align-items-center transition-hover">
                            <div class="bg-primary bg-opacity-10 text-primary rounded p-2 me-3">
                                <i class="bi bi-person-plus-fill"></i>
                            </div>
                            <div>
                                <span class="d-block fw-bold">Kelola Anggota</span>
                                <small class="text-muted">Tambah, edit, atau hapus user</small>
                            </div>
                        </a>

                        <a href="register_admin.php" class="btn btn-outline-purple text-start p-3 rounded-3 d-flex align-items-center transition-hover" style="border-color: #6f42c1; color: #59359a;">
                            <div class="bg-purple bg-opacity-10 text-purple rounded p-2 me-3" style="background-color: #f3ebff; color: #6f42c1;">
                                <i class="bi bi-shield-lock-fill"></i>
                            </div>
                            <div>
                                <span class="d-block fw-bold">Tambah Admin</span>
                                <small class="text-muted opacity-75">Daftarkan administrator baru</small>
                            </div>
                        </a>

                        <a href="settings.php" class="btn btn-outline-secondary text-start p-3 rounded-3 d-flex align-items-center transition-hover">
                            <div class="bg-secondary bg-opacity-10 text-secondary rounded p-2 me-3">
                                <i class="bi bi-gear-fill"></i>
                            </div>
                            <div>
                                <span class="d-block fw-bold">Pengaturan Sistem</span>
                                <small class="text-muted">Konfigurasi aplikasi & database</small>
                            </div>
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-header bg-white border-0 pt-4 px-4 d-flex justify-content-between align-items-center">
                    <h5 class="fw-bold mb-0 text-secondary"><i class="bi bi-database-fill me-2 text-info"></i> Status Database</h5>
                    <span class="badge bg-light text-dark border">DB: <?= htmlspecialchars($dbName) ?></span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-striped table-bordered table-hover align-middle mb-0">
                            <thead class="table-dark text-uppercase">
                                <tr>
                                    <th class="ps-4 py-3 border-0">Nama Tabel / Modul</th>
                                    <th class="text-center py-3 border-0">Status</th>
                                    <th class="pe-4 py-3 border-0">Keterangan</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($plannedStatus as $tbl => $exists): ?>
                                <tr >
                                    <td class="ps-4 fw-medium text-dark">
                                        <i class="bi bi-table me-2 text-muted"></i> <?= htmlspecialchars($tbl) ?>
                                    </td>
                                    <td class="text-center">
                                        <?php if ($exists): ?>
                                            <span class="badge bg-success bg-opacity-10 text-success px-3 py-2 rounded-pill">
                                                <i class="bi bi-check-circle me-1"></i> Aktif
                                            </span>
                                        <?php else: ?>
                                            <span class="badge bg-danger bg-opacity-10 text-danger px-3 py-2 rounded-pill">
                                                <i class="bi bi-x-circle me-1"></i> Missing
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="pe-4 small text-muted">
                                        <?php 
                                            if ($tbl === 'layer_geojson') echo 'Metadata & file GeoJSON';
                                            elseif ($tbl === 'geopoint') echo 'Titik koordinat POI';
                                            elseif ($tbl === 'potensi_desa') echo 'Data UMKM & Pariwisata';
                                            elseif ($tbl === 'warga') echo 'Database Kependudukan';
                                            else echo 'Tabel Sistem Utama';
                                        ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="card-footer bg-white border-0 text-center py-3">
                    <small class="text-muted">Sistem akan otomatis menyesuaikan fitur berdasarkan tabel yang tersedia.</small>
                </div>
            </div>
        </div>
    </div>

    </section>
</div>

<style>
    .transition-hover { transition: all 0.2s ease-in-out; }
    .transition-hover:hover { transform: translateY(-3px); box-shadow: 0 5px 15px rgba(0,0,0,0.08); }
    .bg-purple { background-color: #6f42c1; }
    .text-purple { color: #6f42c1; }
    .btn-outline-purple:hover { background-color: #6f42c1; color: white !important; }
    .btn-outline-purple:hover .text-muted { color: #e9ecef !important; }
    .btn-outline-purple:hover .bg-purple { background-color: rgba(255,255,255,0.2) !important; color: white !important; }
</style>

<?php include 'includes/footer.php'; ?>
