<?php
declare(strict_types=1);
error_reporting(E_ALL); ini_set('display_errors','0');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/constants.php';
require_once __DIR__ . '/../includes/auth.php';

$hasCsrf = is_file(__DIR__ . '/../../includes/csrf.php');
if ($hasCsrf) require_once __DIR__ . '/../../includes/csrf.php';

if (!isset($conn) && isset($pdo) && $pdo instanceof PDO) { $conn = $pdo; }

// pastikan tabel ada (aman bila sudah ada)
$conn->exec("CREATE TABLE IF NOT EXISTS geopoint (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  desa_id INT UNSIGNED NULL,
  nama VARCHAR(150) NOT NULL,
  kategori VARCHAR(50) NULL,
  lat DECIMAL(10,7) NOT NULL,
  lng DECIMAL(10,7) NOT NULL,
  metadata JSON NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (desa_id), KEY (kategori), KEY idx_lat_lng (lat, lng)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

// flash
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$flash = $_SESSION['flash'] ?? null; unset($_SESSION['flash']);

$q = $conn->query("SELECT id,nama,kategori,lat,lng,created_at FROM geopoint ORDER BY id DESC LIMIT 300");
$rows = $q->fetchAll(PDO::FETCH_ASSOC);

include __DIR__ . '/../includes/header.php';
?>

<!-- HEADER HALAMAN -->
<div class="page-header-dark mb-3">
  <h2 class="h4 mb-1">Titik Layanan (POI)</h2>
  <p class="text-muted small mb-0">Daftar titik layanan desa beserta koordinatnya. Data dapat ditambah, diubah, dihapus, dan diekspor ke GeoJSON.</p>
</div>

<?php if ($flash): ?>
  <div class="alert alert-success mb-3">
    <?= htmlspecialchars($flash, ENT_QUOTES, 'UTF-8') ?>
  </div>
<?php endif; ?>

<!-- CARD TAMBAH TITIK -->
<div class="card bg-white border-0 shadow-sm mb-3">
  <div class="card-header d-flex justify-content-between align-items-center">
    <div>
      <h5 class="mb-0">Tambah Titik Layanan</h5>
      <small class="text-muted">Isi form berikut untuk menambahkan titik layanan baru.</small>
    </div>
    <a href="/user/geopoint/export_geojson.php" class="btn btn-success btn-sm">
      ⬇️ Export GeoJSON
    </a>
  </div>
  <div class="card-body">
    <form class="row g-3" method="post" action="/user/geopoint/actions/create.php">
      <?= $hasCsrf && function_exists('csrf_field') ? csrf_field() : '' ?>

      <div class="col-md-4">
        <label class="form-label">Nama</label>
        <input class="form-control" name="nama" required maxlength="150" placeholder="Nama lokasi / layanan">
      </div>

      <div class="col-md-3">
        <label class="form-label">Kategori</label>
        <input class="form-control" name="kategori" maxlength="50" placeholder="Sekolah / Puskesmas / ...">
      </div>

      <div class="col-md-2">
        <label class="form-label">Lat</label>
        <input class="form-control" name="lat" required type="number" step="any" placeholder="-6.4">
      </div>

      <div class="col-md-2">
        <label class="form-label">Lng</label>
        <input class="form-control" name="lng" required type="number" step="any" placeholder="106.2">
      </div>

      <div class="col-md-1 d-flex align-items-end">
        <button class="btn btn-primary w-100" type="submit">Simpan</button>
      </div>
    </form>
    <div class="form-text mt-2">
      Tips: Anda juga dapat menambah titik langsung dari halaman <strong>Peta</strong> dengan klik pada peta.
    </div>
  </div>
</div>

<!-- CARD DAFTAR TITIK -->
<div class="card bg-white border-0 shadow-sm mb-3">
  <div class="card-header d-flex justify-content-between align-items-center">
    <div>
      <h5 class="mb-0">Daftar Titik Layanan Terbaru</h5>
      <small class="text-muted">Maksimal 300 titik terakhir ditampilkan di sini.</small>
    </div>
    <a class="btn btn-outline-primary btn-sm" href="/user/peta/index.php">
      🗺️ Lihat di Peta
    </a>
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-sm table-hover align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th style="width:70px;">ID</th>
            <th>Nama</th>
            <th style="width:140px;">Kategori</th>
            <th style="width:110px;">Lat</th>
            <th style="width:110px;">Lng</th>
            <th style="width:160px;">Dibuat</th>
            <th style="width:190px;">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$rows): ?>
            <tr>
              <td colspan="7" class="text-center text-muted py-4">
                Belum ada data titik layanan yang tersimpan.
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($rows as $r): $id = (int)$r['id']; ?>
              <tr>
                <td class="text-muted">#<?= $id ?></td>
                <td><?= htmlspecialchars((string)$r['nama'], ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= htmlspecialchars((string)$r['kategori'], ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= htmlspecialchars((string)$r['lat'], ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= htmlspecialchars((string)$r['lng'], ENT_QUOTES, 'UTF-8') ?></td>
                <td class="text-muted small"><?= htmlspecialchars((string)$r['created_at'], ENT_QUOTES, 'UTF-8') ?></td>
                <td>
                  <div class="d-flex flex-wrap gap-2">
                    <a class="btn btn-sm btn-outline-secondary" href="/user/geopoint/edit.php?id=<?= $id ?>">Ubah</a>
                    <form method="post" action="/user/geopoint/actions/delete.php" onsubmit="return confirm('Hapus titik ini?');">
                      <?= $hasCsrf && function_exists('csrf_field') ? csrf_field() : '' ?>
                      <input type="hidden" name="id" value="<?= $id ?>">
                      <button class="btn btn-sm btn-outline-danger" type="submit">Hapus</button>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
