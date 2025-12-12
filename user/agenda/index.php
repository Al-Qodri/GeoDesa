<?php
// /user/agenda/index.php
declare(strict_types=1);
error_reporting(E_ALL); ini_set('display_errors','0');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../includes/auth.php';

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['user_id'])) { header('Location: /login.php'); exit; }
$userId = (int)$_SESSION['user_id'];

// Ambil data
$rows = [];
try {
  $st = $conn->prepare(
    'SELECT id, title, date_start, date_end, location, created_at
     FROM agendas
     WHERE user_id = :u
     ORDER BY COALESCE(date_start, created_at) DESC, id DESC'
  );
  $st->execute([':u'=>$userId]);
  $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
  error_log('[agenda/index] '.$e->getMessage());
}

$totalRows = count($rows);

$flash  = $_SESSION['flash']  ?? null; unset($_SESSION['flash']);
$errors = $_SESSION['errors'] ?? null; unset($_SESSION['errors']);

include __DIR__ . '/../includes/header.php';
?>

<!-- HEADER HALAMAN (teks putih di background gelap) -->
<div class="page-header-dark mb-3">
  <h2 class="h4 mb-1">Agenda</h2>
  <p class="text-muted small mb-0">
    Daftar agenda kegiatan yang terkait dengan pemetaan dan pembangunan wilayah desa.
  </p>
</div>

<!-- BAR AKSI & NOTIFIKASI -->
<div class="d-flex justify-content-between align-items-center mb-3">
  <div class="d-flex flex-column gap-1">
    <?php if ($flash): ?>
      <div class="alert alert-success py-1 px-2 mb-0">
        <?= htmlspecialchars($flash, ENT_QUOTES, 'UTF-8') ?>
      </div>
    <?php endif; ?>
    <?php if ($errors): ?>
      <div class="alert alert-danger py-1 px-2 mb-0">
        <?= htmlspecialchars($errors, ENT_QUOTES, 'UTF-8') ?>
      </div>
    <?php endif; ?>
    <div class="text-secondary small page-header-dark">
      Total agenda: <strong><?= (int)$totalRows ?></strong>
    </div>
  </div>
  <a class="btn btn-primary btn-sm" href="/user/agenda/new.php">
    + Tambah Agenda
  </a>
</div>

<!-- DAFTAR AGENDA -->
<div class="card bg-white border-0 shadow-sm">
  <div class="card-header">
    <h5 class="mb-0">Daftar Agenda</h5>
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-sm table-hover align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th style="width:42%">Agenda</th>
            <th style="width:26%">Tanggal</th>
            <th style="width:22%">Lokasi</th>
            <th style="width:10%">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$rows): ?>
            <tr>
              <td colspan="4" class="text-center text-muted py-4">
                Belum ada agenda yang tercatat.
              </td>
            </tr>
          <?php else:
            foreach ($rows as $r):
              $id  = (int)$r['id'];
              $tgl = $r['date_start'];
              $tge = $r['date_end'];
              $tanggal = ($tgl && $tge && $tgl !== $tge)
                ? date('d M Y', strtotime($tgl)).' – '.date('d M Y', strtotime($tge))
                : ($tgl ? date('d M Y', strtotime($tgl)) : '—');
          ?>
            <tr>
              <td>
                <strong><?= htmlspecialchars($r['title'], ENT_QUOTES, 'UTF-8') ?></strong>
                <div class="small text-muted">
                  dibuat: <?= htmlspecialchars((string)$r['created_at'], ENT_QUOTES, 'UTF-8') ?>
                </div>
              </td>
              <td><?= htmlspecialchars($tanggal, ENT_QUOTES, 'UTF-8') ?></td>
              <td><?= htmlspecialchars($r['location'] ?? '—', ENT_QUOTES, 'UTF-8') ?></td>
              <td>
                <div class="d-flex gap-1">
                  <a
                    class="btn btn-sm btn-outline-primary"
                    href="/user/agenda/edit.php?id=<?= $id ?>"
                  >
                    Edit
                  </a>
                  <form
                    method="post"
                    action="/user/agenda/actions/delete.php"
                    onsubmit="return confirm('Hapus agenda ini?');"
                  >
                    <?= csrf_field(); ?>
                    <input type="hidden" name="id" value="<?= $id ?>">
                    <button class="btn btn-sm btn-outline-danger" type="submit">
                      Hapus
                    </button>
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

<?php include __DIR__ . '/../includes/footer.php'; ?>
