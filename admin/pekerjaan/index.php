<?php
declare(strict_types=1);

/**
 * Admin > Pekerjaan (Proyek Peta) > Index (Read-only)
 * - Menampilkan daftar proyek milik user (admin hanya monitor).
 * - GET page ini merender form (search) → WAJIB no-store (SOP CSRF).
 * - Tidak ada aksi edit di sisi admin (read-only).
 */

header('Cache-Control: no-store');

require_once __DIR__ . '/../includes/auth.php';         // guard: ROLE_ADMIN
require_once __DIR__ . '/../../includes/config.php';    // $conn (PDO)
require_once __DIR__ . '/../../includes/constants.php';
require_once __DIR__ . '/../../includes/helpers.php';

if (!($conn instanceof PDO)) {
  http_response_code(500);
  exit('Database belum siap.');
}

/** Pastikan tabel minimal tersedia agar aman di hosting baru */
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
  bbox        VARCHAR(255) NULL, -- simpan bbox WGS84 sederhana, opsional
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_owner (owner_id),
  CONSTRAINT fk_projects_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

/** Filter & query */
$q       = trim((string)($_GET['q'] ?? ''));
$status  = trim((string)($_GET['status'] ?? ''));
$allowed = ['draft','review','approved','published','archived'];

$sql = "SELECT p.id, p.name, p.status, p.created_at, u.name AS owner_name, u.email AS owner_email
        FROM projects p
        JOIN users u ON u.id = p.owner_id
        WHERE 1=1";
$args = [];

if ($q !== '') {
  $sql .= " AND (p.name LIKE ? OR u.name LIKE ? OR u.email LIKE ?)";
  $like = "%{$q}%";
  $args[] = $like; $args[] = $like; $args[] = $like;
}
if ($status !== '' && in_array($status, $allowed, true)) {
  $sql .= " AND p.status = ?";
  $args[] = $status;
}

$sql .= " ORDER BY p.created_at DESC LIMIT 200";
$st   = $conn->prepare($sql);
$st->execute($args);
$rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

include __DIR__ . '/../includes/header.php';
?>
<div class="d-flex align-items-center justify-content-between mb-3">
  <div>
    <h2 class="h4 mb-0">Proyek Peta</h2>
    <div class="text-muted small">Monitoring read-only untuk admin</div>
  </div>
  <div class="d-flex gap-2 align-items-center">
    <form class="d-flex gap-2" method="get" action="index.php" role="search">
      <input class="form-control" type="search" name="q" placeholder="Cari proyek / pemilik…" value="<?= e((string)($_GET['q'] ?? '')) ?>">
      <select name="status" class="form-select">
        <option value="">Semua status</option>
        <?php foreach (['draft','review','approved','published','archived'] as $s): ?>
          <option value="<?= e($s) ?>" <?= $s === $status ? 'selected':'' ?>><?= e($s) ?></option>
        <?php endforeach; ?>
      </select>
      <button class="btn btn-outline-primary" type="submit">Filter</button>
    </form>
  </div>
</div>

<div class="table-responsive">
  <table class="table table-sm align-middle">
    <thead class="table-light">
      <tr>
        <th style="width:80px">ID</th>
        <th>Nama Proyek</th>
        <th>Pemilik</th>
        <th style="width:140px">Status</th>
        <th style="width:180px">Dibuat</th>
        <th style="width:140px">Aksi</th>
      </tr>
    </thead>
    <tbody>
      <?php if (!$rows): ?>
        <tr><td colspan="6" class="text-center text-muted py-4">Belum ada proyek.</td></tr>
      <?php else: foreach ($rows as $r): ?>
        <tr>
          <td class="text-muted">#<?= (int)$r['id'] ?></td>
          <td class="fw-semibold"><?= e((string)$r['name']) ?></td>
          <td>
            <div><?= e((string)$r['owner_name'] ?: '—') ?></div>
            <div class="small text-muted"><?= e((string)$r['owner_email'] ?: '—') ?></div>
          </td>
          <td>
            <?php
              $badge = [
                'draft'=>'secondary','review'=>'warning',
                'approved'=>'info','published'=>'success','archived'=>'dark'
              ][$r['status']] ?? 'secondary';
            ?>
            <span class="badge text-bg-<?= $badge ?>"><?= e((string)$r['status']) ?></span>
          </td>
          <td class="text-muted"><?= e((string)$r['created_at']) ?></td>
          <td>
            <a class="btn btn-sm btn-outline-secondary" href="detail.php?id=<?= (int)$r['id'] ?>">Detail</a>
          </td>
        </tr>
      <?php endforeach; endif; ?>
    </tbody>
  </table>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
