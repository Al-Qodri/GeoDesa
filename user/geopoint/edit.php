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

$id = (int)($_GET['id'] ?? 0);
$st = $conn->prepare("SELECT id,nama,kategori,lat,lng FROM geopoint WHERE id=?");
$st->execute([$id]);
$row = $st->fetch(PDO::FETCH_ASSOC);
if (!$row) { http_response_code(404); exit('Titik tidak ditemukan'); }

include __DIR__ . '/../includes/header.php';
?>
<h2 class="h4 mb-3">Ubah Titik #<?= (int)$row['id'] ?></h2>

<div class="card p-3">
  <form class="row g-2" method="post" action="/user/geopoint/actions/update.php">
    <?= $hasCsrf && function_exists('csrf_field') ? csrf_field() : '' ?>
    <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
    <div class="col-md-4">
      <label class="form-label">Nama</label>
      <input class="form-control" name="nama" required maxlength="150" value="<?= htmlspecialchars((string)$row['nama']) ?>">
    </div>
    <div class="col-md-3">
      <label class="form-label">Kategori</label>
      <input class="form-control" name="kategori" maxlength="50" value="<?= htmlspecialchars((string)$row['kategori']) ?>">
    </div>
    <div class="col-md-2">
      <label class="form-label">Lat</label>
      <input class="form-control" name="lat" type="number" step="any" required value="<?= htmlspecialchars((string)$row['lat']) ?>">
    </div>
    <div class="col-md-2">
      <label class="form-label">Lng</label>
      <input class="form-control" name="lng" type="number" step="any" required value="<?= htmlspecialchars((string)$row['lng']) ?>">
    </div>
    <div class="col-md-1 d-flex align-items-end"><button class="btn btn-primary w-100">Simpan</button></div>
  </form>
  <div class="mt-3 d-flex gap-2">
    <a class="btn btn-outline-light" href="/user/geopoint/index.php">&larr; Kembali</a>
    <a class="btn btn-outline-light" href="/user/peta/index.php">Lihat di Peta</a>
  </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
