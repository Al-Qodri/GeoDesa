<?php
// /user/agenda/new.php
declare(strict_types=1);
error_reporting(E_ALL); ini_set('display_errors','0');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../includes/auth.php';

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['user_id'])) { header('Location: /login.php'); exit; }

include __DIR__ . '/../includes/header.php';
?>
<h2 class="h4 mb-3">Tambah Agenda</h2>

<div class="card p-3" style="max-width:720px">
  <form method="post" action="/user/agenda/actions/create.php">
    <?= csrf_field(); ?>
    <div class="mb-2">
      <label class="form-label">Judul Agenda *</label>
      <input name="title" class="form-control" maxlength="190" required>
    </div>
    <div class="row">
      <div class="col-md-6 mb-2">
        <label class="form-label">Tanggal Mulai</label>
        <input type="date" name="date_start" class="form-control">
      </div>
      <div class="col-md-6 mb-2">
        <label class="form-label">Tanggal Selesai</label>
        <input type="date" name="date_end" class="form-control">
      </div>
    </div>
    <div class="mb-2">
      <label class="form-label">Lokasi</label>
      <input name="location" class="form-control" maxlength="190">
    </div>
    <div class="mb-3">
      <label class="form-label">Deskripsi</label>
      <textarea name="description" class="form-control" rows="4"></textarea>
    </div>
    <div class="d-flex gap-2">
      <button class="btn btn-primary">Simpan</button>
      <a class="btn btn-outline-light" href="/user/agenda/index.php">Batal</a>
    </div>
  </form>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
