<?php
declare(strict_types=1);
/**
 * Pengaturan Sistem (Site & SMTP)
 * - Guard ADMIN, CSRF, no-store
 * - Key-Value store pada tabel settings (k, v)
 */
header('Cache-Control: no-store');

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/constants.php';
require_once __DIR__ . '/../includes/csrf.php';

// Alias $pdo -> $conn
if (!isset($conn) && isset($pdo) && $pdo instanceof PDO) { $conn = $pdo; }

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$flash = $_SESSION['flash'] ?? null; unset($_SESSION['flash']);
function flash(string $m){ $_SESSION['flash'] = $m; }

function settings_ensure(PDO $db): void {
  $db->exec("CREATE TABLE IF NOT EXISTS settings (
    k VARCHAR(64) NOT NULL,
    v TEXT NOT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (k)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
}
function sget(PDO $db, string $k, string $def=''): string {
  $st=$db->prepare("SELECT v FROM settings WHERE k=?"); $st->execute([$k]);
  $v=$st->fetchColumn(); return ($v===false||$v===null)?$def:(string)$v;
}
function sset(PDO $db, string $k, string $v): void {
  $st=$db->prepare("INSERT INTO settings(k,v) VALUES(?,?) ON DUPLICATE KEY UPDATE v=VALUES(v)");
  $st->execute([$k,$v]);
}

$err = null; $ok = null;
try {
  if (!($conn instanceof PDO)) throw new RuntimeException('DB not ready');
  settings_ensure($conn);

  if ($_SERVER['REQUEST_METHOD']==='POST') {
    csrf_validate_or_die();

    // SITE
    sset($conn, 'site_name',   (string)($_POST['site_name'] ?? ''));
    sset($conn, 'site_domain', (string)($_POST['site_domain'] ?? ''));

    // PASSWORD POLICY
    $minLen = max(6, min(128, (int)($_POST['pw_min_len'] ?? 8)));
    sset($conn, 'pw_min_len', (string)$minLen);

    // SMTP
    sset($conn, 'smtp_host',   (string)($_POST['smtp_host'] ?? ''));
    sset($conn, 'smtp_port',   (string)($_POST['smtp_port'] ?? '587'));
    sset($conn, 'smtp_user',   (string)($_POST['smtp_user'] ?? ''));
    $newPass = (string)($_POST['smtp_pass'] ?? '');
    if ($newPass !== '') { sset($conn, 'smtp_pass', $newPass); } // hanya update jika diisi
    sset($conn, 'smtp_from_email', (string)($_POST['smtp_from_email'] ?? ''));
    sset($conn, 'smtp_from_name',  (string)($_POST['smtp_from_name'] ?? ''));

    $ok = 'Pengaturan disimpan.';
  }

  // load values
  $val = [
    'site_name'        => sget($conn, 'site_name', 'CitraDesa'),
    'site_domain'      => sget($conn, 'site_domain', $_SERVER['HTTP_HOST'] ?? ''),
    'pw_min_len'       => sget($conn, 'pw_min_len', '8'),
    'smtp_host'        => sget($conn, 'smtp_host', ''),
    'smtp_port'        => sget($conn, 'smtp_port', '587'),
    'smtp_user'        => sget($conn, 'smtp_user', ''),
    'smtp_pass_masked' => sget($conn, 'smtp_pass', '')!=='' ? '••••••' : '',
    'smtp_from_email'  => sget($conn, 'smtp_from_email', ''),
    'smtp_from_name'   => sget($conn, 'smtp_from_name', 'CitraDesa'),
  ];

} catch (Throwable $e) {
  $err = $e->getMessage();
}

include __DIR__ . '/includes/header.php';
?>
<div class="d-flex align-items-center justify-content-between mb-3">
  <h2 class="h4 mb-0">Pengaturan Sistem</h2>
  <a class="btn btn-outline-secondary btn-sm" href="dashboard.php">&larr; Dashboard</a>
</div>

<?php if ($flash): ?><div class="alert alert-info"><?= htmlspecialchars($flash) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger"><?= htmlspecialchars($err) ?></div><?php endif; ?>
<?php if ($ok):  ?><div class="alert alert-success"><?= htmlspecialchars($ok)  ?></div><?php endif; ?>

<form method="post" class="row g-3">
  <?= csrf_field() ?>

  <div class="col-12">
    <div class="card">
      <div class="card-header">
        <h5 class="mb-0">Identitas Situs</h5>
      </div>
      <div class="card-body">
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label">Nama Situs</label>
            <input class="form-control" name="site_name" value="<?= htmlspecialchars($val['site_name']) ?>">
          </div>
          <div class="col-md-6">
            <label class="form-label">Domain</label>
            <input class="form-control" name="site_domain" value="<?= htmlspecialchars($val['site_domain']) ?>">
          </div>
        </div>
      </div>
    </div>
  </div>

  <div class="col-12">
    <div class="card">
      <div class="card-header">
        <h5 class="mb-0">Kebijakan Password</h5>
      </div>
      <div class="card-body">
        <div class="row g-3">
          <div class="col-md-4">
            <label class="form-label">Minimal Panjang</label>
            <input type="number" class="form-control" name="pw_min_len" min="6" max="128" value="<?= (int)$val['pw_min_len'] ?>">
          </div>
          <div class="col-md-8 text-muted small d-flex align-items-end">
            Berlaku untuk fitur yang nanti memanfaatkan setting ini (ganti password, pendaftaran, dll).
          </div>
        </div>
      </div>
    </div>
  </div>

  <div class="col-12">
    <div class="card">
      <div class="card-header">
        <h5 class="mb-0">SMTP (Email)</h5>
      </div>
      <div class="card-body">
        <div class="row g-3">
          <div class="col-md-4">
            <label class="form-label">Host</label>
            <input class="form-control" name="smtp_host" value="<?= htmlspecialchars($val['smtp_host']) ?>">
          </div>
          <div class="col-md-2">
            <label class="form-label">Port</label>
            <input class="form-control" name="smtp_port" value="<?= htmlspecialchars($val['smtp_port']) ?>">
          </div>
          <div class="col-md-3">
            <label class="form-label">User</label>
            <input class="form-control" name="smtp_user" value="<?= htmlspecialchars($val['smtp_user']) ?>">
          </div>
          <div class="col-md-3">
            <label class="form-label">Password</label>
            <input class="form-control" type="password" name="smtp_pass" placeholder="<?= htmlspecialchars($val['smtp_pass_masked']) ?>">
            <div class="form-text">Biarkan kosong jika tidak ingin mengubah.</div>
          </div>
          <div class="col-md-4">
            <label class="form-label">From Email</label>
            <input class="form-control" name="smtp_from_email" value="<?= htmlspecialchars($val['smtp_from_email']) ?>">
          </div>
          <div class="col-md-4">
            <label class="form-label">From Name</label>
            <input class="form-control" name="smtp_from_name" value="<?= htmlspecialchars($val['smtp_from_name']) ?>">
          </div>
        </div>
      </div>
    </div>
  </div>

  <div class="col-12 d-flex gap-2">
    <button class="btn btn-primary">Simpan Pengaturan</button>
    <a class="btn btn-outline-secondary" href="dashboard.php">Batal</a>
  </div>
</form>

<?php include __DIR__ . '/includes/footer.php'; ?>
