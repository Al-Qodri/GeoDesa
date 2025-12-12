<?php
declare(strict_types=1);
header('Cache-Control: no-store');
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/constants.php';
require_once __DIR__ . '/../../includes/csrf.php';
if (!isset($conn) && isset($pdo) && $pdo instanceof PDO) { $conn = $pdo; }
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$flash = $_SESSION['flash'] ?? null; unset($_SESSION['flash']);
$rows = []; $count = 0; $q = trim((string)($_GET['q'] ?? ''));
if ($conn instanceof PDO) {
  $conn->exec("CREATE TABLE IF NOT EXISTS users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL DEFAULT '',
    username VARCHAR(120) NOT NULL,
    email VARCHAR(190) NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('ADMIN','USER','admin','user') NOT NULL DEFAULT 'USER',
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_user_username (username)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
  if ($q !== '') {
    $like = "%{$q}%";
    $st = $conn->prepare("SELECT id,name,username,status,created_at
                          FROM users
                          WHERE role IN ('ADMIN','admin') AND (name LIKE ? OR username LIKE ?)
                          ORDER BY id DESC LIMIT 200");
    $st->execute([$like, $like]);
  } else {
    $st = $conn->query("SELECT id,name,username,status,created_at
                        FROM users
                        WHERE role IN ('ADMIN','admin')
                        ORDER BY id DESC
                        LIMIT 200");
  }
  $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
  $stc = $conn->query("SELECT COUNT(*) FROM users WHERE role IN ('ADMIN','admin')");
  $count = (int)$stc->fetchColumn();
}
include __DIR__ . '/../includes/header.php';
?>
<div class="d-flex align-items-center justify-content-between mb-3">
  <div>
    <h2 class="h4 mb-0">Admins</h2>
    <div class="text-muted small">
      Total admin: <strong><?= (int)$count ?></strong>
      <?php if ($q !== ''): ?>
        • Filter: <code><?= htmlspecialchars($q, ENT_QUOTES, 'UTF-8') ?></code>
        <a class="ms-2 btn btn-sm btn-outline-secondary" href="index.php">Hapus filter</a>
      <?php endif; ?>
    </div>
  </div>
  <div class="d-flex gap-2">
    <form class="d-flex" method="get" action="index.php" role="search">
      <input class="form-control" type="search" name="q" placeholder="Cari nama/username…" value="<?= htmlspecialchars($q, ENT_QUOTES, 'UTF-8') ?>">
    </form>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalCreate">+ Tambah Admin</button>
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
            <th>Username</th>
            <th style="width:120px">Status</th>
            <th style="width:180px">Dibuat</th>
            <th style="width:220px">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$rows): ?>
            <tr><td colspan="6" class="text-center text-muted py-4">Belum ada admin.</td></tr>
          <?php else: foreach ($rows as $r): ?>
            <tr>
              <td class="text-muted">#<?= (int)$r['id'] ?></td>
              <td><?= htmlspecialchars((string)$r['name'], ENT_QUOTES, 'UTF-8') ?></td>
              <td><?= htmlspecialchars((string)$r['username'], ENT_QUOTES, 'UTF-8') ?></td>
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
                  <form method="post" action="actions/update_status.php" class="d-inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                    <input type="hidden" name="status" value="<?= ($r['status']==='active') ? 'inactive' : 'active' ?>">
                    <button class="btn btn-sm btn-outline-secondary" type="submit"><?= ($r['status']==='active') ? 'Nonaktif' : 'Aktifkan' ?></button>
                  </form>
                  <form method="post" action="actions/delete.php" class="d-inline" onsubmit="return confirm('Yakin hapus admin ini?');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                    <button class="btn btn-sm btn-outline-danger" type="submit">Hapus</button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<div class="modal fade" id="modalCreate" tabindex="-1" aria-labelledby="modalCreateLabel" aria-hidden="true">
  <div class="modal-dialog">
    <form class="modal-content" method="post" action="actions/create.php" onsubmit="return handleCreateSubmit(this)">
      <?= csrf_field() ?>
      <?php if (session_status() !== PHP_SESSION_ACTIVE) session_start(); ?>
      <div class="modal-header">
        <h5 class="modal-title" id="modalCreateLabel">Tambah Admin</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label">Nama</label>
          <input type="text" name="name" class="form-control" required minlength="2" maxlength="120" placeholder="Nama lengkap">
        </div>
        <div class="mb-3">
          <label class="form-label">Username</label>
          <input type="text" name="username" class="form-control" required maxlength="120" placeholder="Username unik">
        </div>
        <div class="mb-2">
          <label class="form-label">Password</label>
          <input type="password" name="password" class="form-control" minlength="6" required placeholder="Password">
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
