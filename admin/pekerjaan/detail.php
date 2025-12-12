<?php
declare(strict_types=1);

/**
 * Admin > Pekerjaan (Proyek Peta) > Detail (Read-only)
 * - Menampilkan info proyek + daftar layer (tanpa aksi edit).
 * - Tidak merender form aksi (read-only), namun tetap aman menambahkan Cache-Control: no-store.
 */

header('Cache-Control: no-store');

require_once __DIR__ . '/../includes/auth.php';         // guard: ROLE_ADMIN
require_once __DIR__ . '/../../includes/config.php';    // $conn (PDO)
require_once __DIR__ . '/../../includes/constants.php';
require_once __DIR__ . '/../../includes/helpers.php';

if (!($conn instanceof PDO)) {
  http_response_code(500); exit('Database belum siap.');
}

// ---- Param & validasi dasar ----
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
  header('Location: index.php'); exit;
}

// ---- Pastikan tabel minimal ada (aman untuk hosting baru) ----
$conn->exec("CREATE TABLE IF NOT EXISTS users (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name           VARCHAR(120)    NOT NULL DEFAULT '',
  email          VARCHAR(190)    NOT NULL,
  password_hash  VARCHAR(255)    NOT NULL,
  role           ENUM('admin','user') NOT NULL DEFAULT 'user',
  status         ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_user_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

$conn->exec("CREATE TABLE IF NOT EXISTS projects (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  owner_id    BIGINT UNSIGNED NOT NULL,
  name        VARCHAR(190) NOT NULL,
  description TEXT NULL,
  status      ENUM('draft','review','approved','published','archived') NOT NULL DEFAULT 'draft',
  bbox        VARCHAR(255) NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_owner (owner_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

$conn->exec("CREATE TABLE IF NOT EXISTS layers (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id  BIGINT UNSIGNED NOT NULL,
  name        VARCHAR(190) NOT NULL,
  geom_type   ENUM('Point','LineString','Polygon','MultiPoint','MultiLineString','MultiPolygon') NOT NULL DEFAULT 'Polygon',
  style_json  JSON NULL,
  order_index INT NOT NULL DEFAULT 0,
  visible     TINYINT(1) NOT NULL DEFAULT 1,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_project (project_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

// ---- Ambil proyek ----
$st = $conn->prepare("
  SELECT p.id, p.name, p.description, p.status, p.bbox, p.created_at, p.updated_at,
         u.name AS owner_name, u.email AS owner_email, u.id AS owner_id
  FROM projects p
  JOIN users u ON u.id = p.owner_id
  WHERE p.id = ?
  LIMIT 1
");
$st->execute([$id]);
$proj = $st->fetch(PDO::FETCH_ASSOC);
if (!$proj) { header('Location: index.php'); exit; }

// ---- Ambil layer-layer proyek ----
$st = $conn->prepare("
  SELECT id, name, geom_type, visible, order_index, created_at
  FROM layers
  WHERE project_id = ?
  ORDER BY order_index ASC, id ASC
");
$st->execute([$id]);
$layers = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

include __DIR__ . '/../includes/header.php';
?>
<div class="d-flex align-items-center justify-content-between mb-3">
  <div>
    <h2 class="h4 mb-0">Detail Proyek</h2>
    <div class="text-muted small">#<?= (int)$proj['id']; ?> · read-only</div>
  </div>
  <div class="d-flex gap-2">
    <a class="btn btn-outline-secondary" href="index.php">Kembali</a>
  </div>
</div>

<div class="row g-3">
  <div class="col-lg-6">
    <div class="card h-100">
      <div class="card-body">
        <dl class="row mb-0">
          <dt class="col-sm-4">Nama Proyek</dt>
          <dd class="col-sm-8 fw-semibold"><?= e((string)$proj['name']) ?></dd>

          <dt class="col-sm-4">Pemilik</dt>
          <dd class="col-sm-8">
            <div><?= e((string)$proj['owner_name'] ?: '—') ?></div>
            <div class="small text-muted"><?= e((string)$proj['owner_email'] ?: '—') ?></div>
          </dd>

          <dt class="col-sm-4">Status</dt>
          <dd class="col-sm-8">
            <?php
              $badge = [
                'draft'=>'secondary','review'=>'warning',
                'approved'=>'info','published'=>'success','archived'=>'dark'
              ][$proj['status']] ?? 'secondary';
            ?>
            <span class="badge text-bg-<?= $badge ?>"><?= e((string)$proj['status']) ?></span>
          </dd>

          <dt class="col-sm-4">BBox (WGS84)</dt>
          <dd class="col-sm-8"><code><?= e((string)($proj['bbox'] ?? '—')) ?></code></dd>

          <dt class="col-sm-4">Dibuat</dt>
          <dd class="col-sm-8 text-muted"><?= e((string)$proj['created_at']) ?></dd>

          <dt class="col-sm-4">Diubah</dt>
          <dd class="col-sm-8 text-muted"><?= e((string)($proj['updated_at'] ?? '—')) ?></dd>

          <dt class="col-sm-4">Deskripsi</dt>
          <dd class="col-sm-8"><?= nl2br(e((string)($proj['description'] ?? ''))) ?: '<span class="text-muted">—</span>' ?></dd>
        </dl>
      </div>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="card h-100">
      <div class="card-header">Layer (read-only)</div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-sm mb-0 align-middle">
            <thead class="table-light">
              <tr>
                <th style="width:60px">Urut</th>
                <th>Nama</th>
                <th style="width:140px">Geom</th>
                <th style="width:110px">Visibilitas</th>
                <th style="width:180px">Dibuat</th>
              </tr>
            </thead>
            <tbody>
            <?php if (!$layers): ?>
              <tr><td colspan="5" class="text-center text-muted py-4">Belum ada layer.</td></tr>
            <?php else: foreach ($layers as $ly): ?>
              <tr>
                <td class="text-muted">#<?= (int)$ly['order_index'] ?></td>
                <td class="fw-semibold"><?= e((string)$ly['name']) ?></td>
                <td><span class="badge text-bg-secondary"><?= e((string)$ly['geom_type']) ?></span></td>
                <td>
                  <?php if ((int)$ly['visible'] === 1): ?>
                    <span class="badge text-bg-success">visible</span>
                  <?php else: ?>
                    <span class="badge text-bg-secondary">hidden</span>
                  <?php endif; ?>
                </td>
                <td class="text-muted"><?= e((string)$ly['created_at']) ?></td>
              </tr>
            <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </div>
      <div class="card-footer small text-muted">
        Admin tidak dapat mengubah layer dari sini. Perubahan dilakukan oleh pemilik proyek di area user.
      </div>
    </div>
  </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
