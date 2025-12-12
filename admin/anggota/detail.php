<?php
declare(strict_types=1);
/**
 * Admin > Anggota > Detail (robust CSRF + alias $pdo→$conn)
 * - Guard ADMIN, no-store
 * - Aman walau /includes/csrf.php belum ada (fallback dummy)
 * - Tampilkan info + form update dasar, status, reset password, hapus
 */
header('Cache-Control: no-store');

require_once __DIR__ . '/../includes/auth.php';        // guard: ROLE_ADMIN
require_once __DIR__ . '/../../includes/config.php';   // biasanya set $pdo
require_once __DIR__ . '/../../includes/constants.php';

// CSRF helper (opsional, fallback bila tidak ada)
$hasCsrf = is_file(__DIR__ . '/../../includes/csrf.php');
if ($hasCsrf) {
  require_once __DIR__ . '/../../includes/csrf.php';  // di sini biasanya ada csrf_field()
}
if (!function_exists('csrf_field')) {
  function csrf_field(): string {
    if (session_status() !== PHP_SESSION_ACTIVE) session_start();
    if (empty($_SESSION['_csrf'])) $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    $tok = $_SESSION['_csrf'];
    return '<input type="hidden" name="_csrf" value="'.htmlspecialchars($tok, ENT_QUOTES, 'UTF-8').'">';
  }
}

// Alias $pdo → $conn (jika config lama)
if (!isset($conn) && isset($pdo) && $pdo instanceof PDO) { $conn = $pdo; }

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$id = (int)($_GET['id'] ?? 0);
$u = null; $err = null;

try {
  if ($id <= 0) throw new RuntimeException('ID tidak valid.');
  if (!($conn instanceof PDO)) throw new RuntimeException('DB not ready');

  // Pastikan tabel sesuai skema minimal
  $conn->exec("CREATE TABLE IF NOT EXISTS users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL DEFAULT '',
    email VARCHAR(190) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('ADMIN','USER','admin','user') NOT NULL DEFAULT 'USER',
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_user_email (email)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

  $st = $conn->prepare("SELECT id, name, email, role, status, created_at, updated_at FROM users WHERE id = ? LIMIT 1");
  $st->execute([$id]);
  $u = $st->fetch(PDO::FETCH_ASSOC) ?: null;
} catch (Throwable $e) {
  $err = $e->getMessage();
}

include __DIR__ . '/../includes/header.php';
?>
<div class="d-flex align-items-center justify-content-between mb-3">
  <div>
    <h2 class="h4 mb-0">Detail Anggota</h2>
    <div class="text-muted small">ID: <?= htmlspecialchars((string)$id, ENT_QUOTES, 'UTF-8') ?></div>
  </div>
  <div class="d-flex gap-2">
    <a class="btn btn-outline-secondary btn-sm" href="index.php">&larr; Kembali</a>
  </div>
</div>

<?php if ($flash): ?>
  <div class="alert alert-info"><?= htmlspecialchars($flash, ENT_QUOTES, 'UTF-8') ?></div>
<?php endif; ?>

<?php if ($err): ?>
  <div class="alert alert-danger">Terjadi kesalahan: <?= htmlspecialchars($err, ENT_QUOTES, 'UTF-8') ?></div>
<?php elseif (!$u): ?>
  <div class="alert alert-warning">Anggota tidak ditemukan.</div>
<?php else: ?>
  <div class="row g-3">
    <div class="col-lg-7">
      <div class="card">
        <div class="card-header">
          <h5 class="mb-0">Profil</h5>
        </div>
        <div class="card-body">
          <form method="post" action="actions/update_basic.php" class="row g-3">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
            <div class="col-12">
              <label class="form-label">Nama</label>
              <input class="form-control" name="name" required minlength="2" maxlength="120" value="<?= htmlspecialchars((string)$u['name'], ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div class="col-12">
              <label class="form-label">Email</label>
              <input class="form-control" type="email" name="email" required maxlength="190" value="<?= htmlspecialchars((string)$u['email'], ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div class="col-12">
              <button class="btn btn-primary">Simpan Perubahan</button>
            </div>
          </form>
        </div>
      </div>
    </div>

    <div class="col-lg-5">
      <div class="card mb-3">
        <div class="card-header">
          <h5 class="mb-0">Status</h5>
        </div>
        <div class="card-body">
          <form method="post" action="actions/update_status.php" class="d-flex gap-2 align-items-end">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
            <div class="flex-grow-1">
              <label class="form-label">Status</label>
              <select class="form-select" name="status">
                <option value="active"   <?= $u['status']==='active'?'selected':'' ?>>active</option>
                <option value="inactive" <?= $u['status']==='inactive'?'selected':'' ?>>inactive</option>
              </select>
            </div>
            <button class="btn btn-outline-secondary" type="submit">Update</button>
          </form>
        </div>
      </div>

      <div class="card mb-3">
        <div class="card-header">
          <h5 class="mb-0">Reset Password</h5>
        </div>
        <div class="card-body">
          <form method="post" action="actions/reset_password.php" class="d-grid gap-2">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
            <input class="form-control" name="password" placeholder="Kosongkan untuk auto-generate" minlength="6">
            <button class="btn btn-warning" type="submit">Reset Password</button>
            <div class="form-text text-muted">Jika dikosongkan, sistem akan membuat password otomatis dan menampilkannya sekali via pesan.</div>
          </form>
        </div>
      </div>

      <div class="card">
        <div class="card-header">
          <h5 class="mb-0 text-danger">Hapus Anggota</h5>
        </div>
        <div class="card-body">
          <form method="post" action="actions/delete.php" onsubmit="return confirm('Yakin hapus anggota ini? Tindakan tidak bisa dibatalkan.');">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
            <button class="btn btn-outline-danger">Hapus</button>
          </form>
        </div>
      </div>
    </div>
  </div>

  <div class="mt-4 small text-muted">
    Dibuat: <?= htmlspecialchars((string)$u['created_at'], ENT_QUOTES, 'UTF-8') ?> •
    Diperbarui: <?= htmlspecialchars((string)($u['updated_at'] ?? '-'), ENT_QUOTES, 'UTF-8') ?> •
    Role: <?= htmlspecialchars((string)$u['role'], ENT_QUOTES, 'UTF-8') ?>
  </div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
