<?php
declare(strict_types=1);

/**
 * Admin > Anggota > Index (List + Create Modal)
 * - no-store, Guard admin, CSRF robust
 * - List pakai ORDER BY id DESC (lebih stabil)
 */

header('Cache-Control: no-store');

require_once __DIR__ . '/../includes/auth.php';       // guard: ROLE_ADMIN
require_once __DIR__ . '/../../includes/config.php';  // biasanya set $pdo
require_once __DIR__ . '/../../includes/constants.php';
require_once __DIR__ . '/../../includes/csrf.php';    // csrf_field()

// ---- ALIAS PDO ----
if (!isset($conn) && isset($pdo) && $pdo instanceof PDO) { $conn = $pdo; }

// ---- Flash message (sekali tampil) ----
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// ---- Ambil data users (anggota) ----
$rows = []; $count = 0;
$q = trim((string)($_GET['q'] ?? ''));
if ($conn instanceof PDO) {
  // Pastikan tabel users ada (aman untuk shared hosting)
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

  if ($q !== '') {
    $like = "%{$q}%";
    $st = $conn->prepare("SELECT id,name,email,status,created_at
                          FROM users
                          WHERE role IN ('USER','user') AND (name LIKE ? OR email LIKE ?)
                          ORDER BY id DESC LIMIT 200");
    $st->execute([$like, $like]);
  } else {
    $st = $conn->query("SELECT id,name,email,status,created_at
                        FROM users
                        WHERE role IN ('USER','user')
                        ORDER BY id DESC
                        LIMIT 200");
  }
  $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

  // hitung total sebenarnya (tanpa LIMIT) biar kelihatan
  $stc = $conn->query("SELECT COUNT(*) FROM users WHERE role IN ('USER','user')");
  $count = (int)$stc->fetchColumn();
}

include __DIR__ . '/../includes/header.php';
?>
<div class="d-flex align-items-center justify-content-between mb-3">
  <div>
    <h2 class="h4 mb-0">Anggota</h2>
    <div class="text-muted small">
      Total user: <strong><?= (int)$count ?></strong>
      <?php if ($q !== ''): ?>
        • Filter: <code><?= htmlspecialchars($q, ENT_QUOTES, 'UTF-8') ?></code>
        <a class="ms-2 btn btn-sm btn-outline-light" href="index.php">Hapus filter</a>
      <?php endif; ?>
    </div>
  </div>
  <div class="d-flex gap-2">
    <form class="d-flex" method="get" action="index.php" role="search">
      <input class="form-control" type="search" name="q" placeholder="Cari nama/email…" value="<?= htmlspecialchars($q, ENT_QUOTES, 'UTF-8') ?>">
    </form>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalCreate">+ Tambah Anggota</button>
  </div>
</div>

<?php if ($flash): ?>
  <div class="alert alert-success"><?= htmlspecialchars($flash, ENT_QUOTES, 'UTF-8') ?></div>
<?php endif; ?>

<div class="card">
  <div class="card-body">
    <div class="table-responsive">
      <table class="table table-striped table-bordered table-hover align-middle">
        <thead class="bg-body-tertiary text-uppercase">
          <tr>
            <th style="width:80px">ID</th>
            <th>Nama</th>
            <th>Email</th>
            <th style="width:120px">Status</th>
            <th style="width:180px">Dibuat</th>
            <th style="width:220px">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$rows): ?>
            <tr><td colspan="6" class="text-center text-muted py-4">Belum ada anggota.</td></tr>
          <?php else: foreach ($rows as $r): ?>
            <tr >
              <td class="text-muted">#<?= (int)$r['id'] ?></td>
              <td><?= htmlspecialchars((string)$r['name'], ENT_QUOTES, 'UTF-8') ?></td>
              <td><?= htmlspecialchars((string)$r['email'], ENT_QUOTES, 'UTF-8') ?></td>
              <td>
                <?php if ($r['status']==='active'): ?>
                  <span class="badge text-bg-success">active</span>
                <?php else: ?>
                  <span class="badge text-bg-secondary">inactive</span>
                <?php endif; ?>
              </td>
              <td class="text-muted"><?= htmlspecialchars((string)$r['created_at'], ENT_QUOTES, 'UTF-8') ?></td>
              <td class="text-end text-nowrap">
                <div class="d-inline-flex gap-2 flex-nowrap">
                  <a class="btn btn-sm btn-outline-secondary" href="detail.php?id=<?= (int)$r['id'] ?>">Detail</a>
                  <button class="btn btn-sm btn-outline-secondary" disabled>Verifikasi</button>
                  <button class="btn btn-sm btn-outline-secondary" disabled>Reset PW</button>
                  <button class="btn btn-sm btn-outline-danger"   disabled>Hapus</button>
                </div>
              </td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Modal: Tambah Anggota -->
<div class="modal fade" id="modalCreate" tabindex="-1" aria-labelledby="modalCreateLabel" aria-hidden="true">
  <div class="modal-dialog">
    <form class="modal-content" method="post" action="actions/create.php" onsubmit="return handleCreateSubmit(this)">
      <?php
      // CSRF robust
      if (function_exists('csrf_field')) { $h = csrf_field(); if (is_string($h)) echo $h; }
      if (session_status() !== PHP_SESSION_ACTIVE) session_start();
      $tok = $_SESSION['_csrf'] ?? $_SESSION['csrf'] ?? $_SESSION['csrf_token'] ?? null;
      if ($tok) echo '<input type="hidden" name="_csrf" value="'.htmlspecialchars($tok, ENT_QUOTES, 'UTF-8').'">';
      ?>
      <div class="modal-header">
        <h5 class="modal-title" id="modalCreateLabel">Tambah Anggota</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label">Nama</label>
          <input type="text" name="name" class="form-control" required minlength="2" maxlength="120" placeholder="Nama lengkap">
        </div>
        <div class="mb-3">
          <label class="form-label">Email</label>
          <input type="email" name="email" class="form-control" required maxlength="190" placeholder="nama@contoh.com" autocomplete="email">
        </div>
        <div class="mb-2">
          <label class="form-label">Password (opsional)</label>
          <input type="text" name="password" class="form-control" minlength="6" placeholder="Kosongkan untuk auto-generate">
          <div class="form-text">Jika dikosongkan, sistem akan membuat password otomatis.</div>
        </div>
      </div>
      <div class="modal-footer">
        <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Batal</button>
        <button class="btn btn-primary" id="btnCreate" type="submit">Simpan</button>
      </div>
    </form>
  </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
<script>
function handleCreateSubmit(form){
  const btn = document.getElementById('btnCreate');
  btn.disabled = true; btn.textContent = 'Menyimpan...';
  return true;
}
</script>
