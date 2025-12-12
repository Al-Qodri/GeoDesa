<?php
// /user/agenda/edit.php
declare(strict_types=1);
error_reporting(E_ALL); ini_set('display_errors','0');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../includes/auth.php';

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['user_id'])) { header('Location: /login.php'); exit; }
$userId = (int)$_SESSION['user_id'];

$id = isset($_GET['id']) && ctype_digit((string)$_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) { header('Location: /user/agenda/index.php'); exit; }

$row = null;
try {
  $st = $conn->prepare('SELECT id, title, date_start, date_end, location, description FROM agendas WHERE id=:id AND user_id=:u LIMIT 1');
  $st->execute([':id'=>$id, ':u'=>$userId]);
  $row = $st->fetch(PDO::FETCH_ASSOC) ?: null;
} catch (Throwable $e) { error_log('[agenda/edit] '.$e->getMessage()); }

if (!$row) { $_SESSION['errors']='Agenda tidak ditemukan.'; header('Location:/user/agenda/index.php'); exit; }

function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

include __DIR__ . '/../includes/header.php';
?>
<h2 class="h4 mb-3">Edit Agenda</h2>

<div class="card p-3" style="max-width:720px">
  <form method="post" action="/user/agenda/actions/update.php">
    <?= csrf_field(); ?>
    <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
    <div class="mb-2">
      <label class="form-label">Judul Agenda *</label>
      <input name="title" class="form-control" maxlength="190" required value="<?= h($row['title']) ?>">
    </div>
    <div class="row">
      <div class="col-md-6 mb-2">
        <label class="form-label">Tanggal Mulai</label>
        <input type="date" name="date_start" class="form-control" value="<?= h($row['date_start']) ?>">
      </div>
      <div class="col-md-6 mb-2">
        <label class="form-label">Tanggal Selesai</label>
        <input type="date" name="date_end" class="form-control" value="<?= h($row['date_end']) ?>">
      </div>
    </div>
    <div class="mb-2">
      <label class="form-label">Lokasi</label>
      <input name="location" class="form-control" maxlength="190" value="<?= h($row['location']) ?>">
    </div>
    <div class="mb-3">
      <label class="form-label">Deskripsi</label>
      <textarea name="description" class="form-control" rows="4"><?= h($row['description']) ?></textarea>
    </div>
    <div class="d-flex gap-2">
      <button class="btn btn-primary">Simpan Perubahan</button>
      <a class="btn btn-outline-light" href="/user/agenda/index.php">Batal</a>
    </div>
  </form>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
