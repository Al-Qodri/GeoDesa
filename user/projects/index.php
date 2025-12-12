<?php
declare(strict_types=1);
error_reporting(E_ALL); ini_set('display_errors','0');
header('Cache-Control: no-store'); // SOP: cegah cache token

require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/constants.php';

$authPath = __DIR__ . '/../includes/auth.php';
if (file_exists($authPath)) require_once $authPath;

require_once __DIR__ . '/../../includes/csrf.php'; // SOP: satu-satunya sumber CSRF

if (session_status() !== PHP_SESSION_ACTIVE) session_start();

/* Debug ringan: tampilkan sumber fungsi csrf_token() yang terpakai saat FORM dirender */
$__rf = new ReflectionFunction('csrf_token');
echo "<!-- FORMDBG def=" . htmlspecialchars($__rf->getFileName().':'.$__rf->getStartLine()) . " -->\n";

/* === DB bootstrap: pastikan $conn (PDO) ada === */
if (!isset($conn) || !($conn instanceof PDO)) {
  foreach (['conn','pdo','db','dbConn'] as $alt) {
    if (isset($$alt) && $$alt instanceof PDO) { $conn = $$alt; break; }
  }
}
if (!isset($conn) || !($conn instanceof PDO)) {
  error_log('[Projects/index] Missing PDO');
  http_response_code(500);
  exit('Database connection is not available.');
}

/* Guard login */
$userId = $_SESSION['user_id'] ?? ($_SESSION['user']['id'] ?? null);
if (!$userId) {
  header('Location: /login.php?next=' . urlencode($_SERVER['REQUEST_URI']));
  exit;
}

/* Ambil daftar proyek tematik milik user */
$sql = "SELECT tm.id, tm.title, tm.is_public, tm.created_at,
               tm.attribute, tm.method, tm.classes,
               lg.name AS layer_name, lg.filename,
               (SELECT COUNT(*) FROM project_drawings pd WHERE pd.tematik_id = tm.id) AS drawings
        FROM tematik_maps tm
        LEFT JOIN layer_geojson lg ON lg.id = tm.layer_id
        WHERE tm.user_id = :uid
        ORDER BY tm.created_at DESC
        LIMIT 200";
$st = $conn->prepare($sql);
$st->execute([':uid' => (int)$userId]);
$rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

$flash  = $_SESSION['flash']  ?? null; unset($_SESSION['flash']);
$errors = $_SESSION['errors'] ?? null; unset($_SESSION['errors']);

include __DIR__ . '/../includes/header.php';
?>

<!-- HEADER HALAMAN (teks putih di background gelap) -->
<div class="page-header-dark mb-3">
  <h2 class="h4 mb-1">Proyek Peta Tematik</h2>
  <p class="text-muted small mb-0">
    Kumpulan proyek peta tematik yang Anda kelola dan dapat dipublikasikan ke halaman publik desa.
  </p>
</div>

<!-- FLASH / ERROR + AKSI -->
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
      Total proyek: <strong><?= count($rows) ?></strong>
    </div>
  </div>

  <a class="btn btn-primary btn-sm" href="/user/projects/tematik_new.php?fresh=1">
    + Peta Tematik Baru
  </a>
</div>

<!-- TABEL PROYEK TEMATIK -->
<div class="card bg-white border-0 shadow-sm">
  <div class="card-header">
    <h5 class="mb-0">Daftar Proyek</h5>
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-sm table-hover align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th style="width:70px">ID</th>
            <th>Judul</th>
            <th>Layer Sumber</th>
            <th style="width:90px">Drawings</th>
            <th style="width:80px">Publik</th>
            <th style="width:160px">Dibuat</th>
            <th style="width:280px">Aksi</th>
          </tr>
        </thead>
        <tbody>
        <?php if (!$rows): ?>
          <tr>
            <td colspan="7" class="text-center text-muted py-4">
              Belum ada proyek peta tematik.
            </td>
          </tr>
        <?php else: foreach ($rows as $r):
          $id  = (int)$r['id'];
          $pub = ((int)$r['is_public'] === 1);
          $layerLabel = $r['layer_name']
            ? htmlspecialchars($r['layer_name'], ENT_QUOTES, 'UTF-8')
            : ($r['filename']
                ? htmlspecialchars($r['filename'], ENT_QUOTES, 'UTF-8')
                : '<em>tanpa layer</em>');
        ?>
          <tr>
            <td class="text-muted">#<?= $id ?></td>
            <td>
              <div class="fw-semibold">
                <?= htmlspecialchars($r['title'], ENT_QUOTES, 'UTF-8') ?>
              </div>
              <div class="small text-muted">
                <?= htmlspecialchars($r['method'] ?? '-', ENT_QUOTES, 'UTF-8') ?>
                • kelas <?= (int)($r['classes'] ?? 0) ?>
                <?php if (!empty($r['attribute'])): ?>
                  • attr: <?= htmlspecialchars($r['attribute'], ENT_QUOTES, 'UTF-8') ?>
                <?php endif; ?>
              </div>
            </td>
            <td>
              <?= $layerLabel // sudah aman (htmlspecialchars atau <em>) ?>
            </td>
            <td><?= (int)($r['drawings'] ?? 0) ?></td>
            <td>
              <?php if ($pub): ?>
                <span class="badge bg-success">ya</span>
              <?php else: ?>
                <span class="badge bg-secondary">tidak</span>
              <?php endif; ?>
            </td>
            <td class="text-muted">
              <?= htmlspecialchars((string)$r['created_at'], ENT_QUOTES, 'UTF-8') ?>
            </td>
            <td>
              <div class="d-flex flex-wrap gap-2">
                <a
                  class="btn btn-sm btn-outline-primary"
                  href="/user/projects/tematik_view.php?id=<?= $id ?>"
                >
                  Lihat
                </a>

                <form method="post"
                      action="/user/projects/actions/toggle.php"
                      class="d-inline">
                  <?= csrf_field(); ?>
                  <input type="hidden" name="id" value="<?= $id ?>">
                  <button class="btn btn-sm btn-outline-secondary" type="submit">
                    <?= $pub ? 'Unpublish' : 'Publish' ?>
                  </button>
                </form>

                <form method="post"
                      action="/user/projects/actions/delete.php"
                      class="d-inline"
                      onsubmit="return confirm('Hapus proyek ini? Tindakan tidak bisa dibatalkan.');">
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
