<?php
declare(strict_types=1);

/**
 * citradesa | tools/access_audit.php
 * Read-only audit untuk akses/auth.
 *
 * Pakai:
 *   /tools/access_audit.php?key=SECRETMU
 *   /tools/access_audit.php?key=SECRETMU&email=admin@domain.com&pass=Password!
 *
 * Output:
 * - PHP & session
 * - DB connect & server
 * - Tabel users vs admin_users (schema & jumlah baris)
 * - Deteksi query di admin/login.php (pakai admin_users atau users)
 * - password_verify untuk email/pass yang diberikan
 */

header('Cache-Control: no-store');
header('Content-Type: text/html; charset=UTF-8');

// ====== Ganti kalau mau: bisa juga diambil dari .env via includes/config.php ======
$FALLBACK_SECRET = 'admin123@#$';

// ==== Ambil secret: prioritas ENV lalu fallback
$ENV_SECRET = getenv('APP_ACCESS_KEY') ?: null;
$SECRET = $ENV_SECRET ?: $FALLBACK_SECRET;

$key = $_GET['key'] ?? '';
if (!hash_equals($SECRET, $key)) {
  http_response_code(403);
  echo "403 Forbidden: wrong key";
  exit;
}

// ---- load config (PDO $conn), constants
$root = dirname(__DIR__);
$errors = [];
$notes  = [];

function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

// coba include config
$conn = null;
try {
  require_once $root . '/includes/config.php';   // diharapkan men-setup $conn (PDO)
} catch (Throwable $e) {
  $errors[] = 'Gagal require includes/config.php: '.$e->getMessage();
}
if (!($conn instanceof PDO)) {
  // boleh coba bikin koneksi minimal dari .env jika ada helper env() di config
  // tapi kalau tidak ada, biarkan saja: audit akan menandai "DB belum siap"
}

// --- Info umum
$phpv = PHP_VERSION;
$drivers = class_exists('PDO') ? PDO::getAvailableDrivers() : [];
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$sid   = session_id();
$hasCookie = isset($_COOKIE[session_name()]) ? 'YES' : 'NO';
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'YES' : 'NO';

// --- DB connect info
$dbOK = false;
$dbInfo = [];
if ($conn instanceof PDO) {
  try {
    $ver = $conn->getAttribute(PDO::ATTR_SERVER_VERSION);
    $drv = $conn->getAttribute(PDO::ATTR_DRIVER_NAME);
    $dbOK = true;
    $dbInfo = ['driver'=>$drv, 'server'=>$ver];
  } catch (Throwable $e) {
    $errors[] = 'PDO terinisiasi tapi gagal baca atribut: '.$e->getMessage();
  }
}

// Helpers DB (MySQL/MariaDB)
function table_exists(PDO $pdo, string $name): bool {
  try {
    $stmt = $pdo->prepare("SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1");
    $stmt->execute([$name]);
    return (bool)$stmt->fetchColumn();
  } catch (Throwable $e) { return false; }
}
function describe_table(PDO $pdo, string $name): array {
  $cols = [];
  try {
    $stmt = $pdo->prepare("SELECT COLUMN_NAME, COLUMN_TYPE, COLUMN_KEY FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION");
    $stmt->execute([$name]);
    $cols = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
  } catch (Throwable $e) {}
  return $cols;
}
function count_rows(PDO $pdo, string $name): ?int {
  try {
    $c = $pdo->query("SELECT COUNT(*) FROM `".$name."`")->fetchColumn();
    return (int)$c;
  } catch (Throwable $e) { return null; }
}
function sample_admins(PDO $pdo, string $table, int $limit=5): array {
  try {
    // users: role='admin'; admin_users: asumsi kolom role opsional
    if ($table === 'users') {
      $stmt = $pdo->query("SELECT id,name,email,role,status,created_at FROM users WHERE role='admin' ORDER BY id ASC LIMIT ".$limit);
    } else {
      // fallback umum
      $stmt = $pdo->query("SELECT id,name,email,status,created_at FROM `".$table."` ORDER BY id ASC LIMIT ".$limit);
    }
    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
  } catch (Throwable $e) { return []; }
}

// --- Deteksi file login admin pakai tabel apa
$loginPath = $root . '/admin/login.php';
$usesTable = null;
$loginScan = null;
if (is_file($loginPath)) {
  $src = file_get_contents($loginPath);
  $loginScan = $src !== false ? $src : null;
  if ($loginScan) {
    if (preg_match('/FROM\s+admin_users\b/i', $loginScan)) $usesTable = 'admin_users';
    elseif (preg_match('/FROM\s+users\b/i', $loginScan))   $usesTable = 'users';
  }
}

// --- Ambil email/password test
$testEmail = trim((string)($_GET['email'] ?? ''));
$testPass  = (string)($_GET['pass'] ?? '');
$testResults = [];

if ($dbOK && $testEmail !== '' && $testPass !== '') {
  // uji ke admin_users (jika ada)
  if (table_exists($conn, 'admin_users')) {
    try {
      $st = $conn->prepare("SELECT id,email,password_hash FROM admin_users WHERE email=? LIMIT 1");
      $st->execute([$testEmail]);
      $row = $st->fetch(PDO::FETCH_ASSOC);
      if ($row) {
        $ok = password_verify($testPass, (string)$row['password_hash']);
        $testResults['admin_users'] = $ok ? 'MATCH ✅' : 'NO MATCH ❌';
      } else {
        $testResults['admin_users'] = 'NOT FOUND';
      }
    } catch (Throwable $e) {
      $testResults['admin_users'] = 'ERROR: '.$e->getMessage();
    }
  } else {
    $testResults['admin_users'] = 'TABLE NOT EXISTS';
  }

  // uji ke users (role=admin)
  if (table_exists($conn, 'users')) {
    try {
      $st = $conn->prepare("SELECT id,email,password_hash,role FROM users WHERE email=? LIMIT 1");
      $st->execute([$testEmail]);
      $row = $st->fetch(PDO::FETCH_ASSOC);
      if ($row) {
        $ok = password_verify($testPass, (string)$row['password_hash']);
        $testResults['users'] = ($ok ? 'MATCH ✅' : 'NO MATCH ❌') . ' · role=' . ($row['role'] ?? '-');
      } else {
        $testResults['users'] = 'NOT FOUND';
      }
    } catch (Throwable $e) {
      $testResults['users'] = 'ERROR: '.$e->getMessage();
    }
  } else {
    $testResults['users'] = 'TABLE NOT EXISTS';
  }
}

// ==== HTML Out
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Access Audit — citradesa</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
  body{background:#f6f7fb}
  pre,code{font-family: ui-monospace,SFMono-Regular,Menlo,Consolas,monospace}
  .container-narrow{max-width:1100px}
</style>
</head>
<body>
<nav class="navbar navbar-expand-lg bg-white border-bottom">
  <div class="container container-narrow">
    <span class="navbar-brand">citradesa | Access Audit</span>
    <div class="ms-auto small text-muted">read-only</div>
  </div>
</nav>

<main class="container container-narrow my-4">
  <div class="row g-3">
    <div class="col-12">
      <div class="card">
        <div class="card-header">PHP & Session</div>
        <div class="card-body">
          <div>PHP_VERSION: <code><?= h($phpv) ?></code></div>
          <div>PDO drivers: <code><?= h(implode(',', $drivers)) ?></code></div>
          <div>HTTPS: <code><?= h($https) ?></code></div>
          <hr>
          <div>COOKIE SESSION: <code><?= h($hasCookie) ?></code></div>
          <div>SID: <code><?= h($sid) ?></code></div>
          <details class="mt-2">
            <summary>RAW SESSION</summary>
            <pre><?php var_export($_SESSION ?? []); ?></pre>
          </details>
        </div>
      </div>
    </div>

    <div class="col-12">
      <div class="card">
        <div class="card-header">DB Connection</div>
        <div class="card-body">
          <?php if ($dbOK): ?>
            <div class="text-success">[OK] Terhubung.</div>
            <div>Driver: <code><?= h($dbInfo['driver'] ?? '-') ?></code></div>
            <div>Server: <code><?= h($dbInfo['server'] ?? '-') ?></code></div>
          <?php else: ?>
            <div class="text-danger">[FAIL] Belum ada koneksi PDO dari includes/config.php</div>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <?php if ($dbOK): ?>
      <div class="col-12">
        <div class="card">
          <div class="card-header">Tabel Users vs Admin Users</div>
          <div class="card-body">
            <?php
              $hasUsers = table_exists($conn, 'users');
              $hasAdmins = table_exists($conn, 'admin_users');
              $cntUsers = $hasUsers ? count_rows($conn, 'users') : null;
              $cntAdmins= $hasAdmins ? count_rows($conn, 'admin_users') : null;
            ?>
            <div>users: <?= $hasUsers ? '<span class="text-success">ADA</span>' : '<span class="text-danger">TIDAK ADA</span>' ?> <?= $cntUsers!==null ? '(rows: '.$cntUsers.')' : '' ?></div>
            <?php if ($hasUsers): ?>
              <details class="mt-2"><summary>Schema users</summary>
                <pre><?php print_r(describe_table($conn, 'users')); ?></pre>
              </details>
              <details class="mt-2"><summary>Contoh admin dari users</summary>
                <pre><?php print_r(sample_admins($conn, 'users')); ?></pre>
              </details>
            <?php endif; ?>

            <hr>
            <div>admin_users: <?= $hasAdmins ? '<span class="text-success">ADA</span>' : '<span class="text-warning">TIDAK ADA</span>' ?> <?= $cntAdmins!==null ? '(rows: '.$cntAdmins.')' : '' ?></div>
            <?php if ($hasAdmins): ?>
              <details class="mt-2"><summary>Schema admin_users</summary>
                <pre><?php print_r(describe_table($conn, 'admin_users')); ?></pre>
              </details>
              <details class="mt-2"><summary>Contoh baris admin_users</summary>
                <pre><?php print_r(sample_admins($conn, 'admin_users')); ?></pre>
              </details>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <div class="col-12">
        <div class="card">
          <div class="card-header">Deteksi Query di admin/login.php</div>
          <div class="card-body">
            <div>File: <code>/admin/login.php</code> ⇒
              <?php if ($usesTable): ?>
                terdeteksi menggunakan tabel <strong><?= h($usesTable) ?></strong>.
              <?php else: ?>
                <span class="text-warning">tidak terdeteksi pola "FROM ..."</span>
              <?php endif; ?>
            </div>
            <div class="small text-muted">Jika file login memakai <code>admin_users</code> tapi DB kamu hanya punya <code>users</code>, login pasti gagal/“ngedip”.</div>
          </div>
        </div>
      </div>

      <div class="col-12">
        <div class="card">
          <div class="card-header">Tes password_verify (opsional)</div>
          <div class="card-body">
            <form class="row g-2" method="get" action="">
              <input type="hidden" name="key" value="<?= h($key) ?>">
              <div class="col-md-4">
                <label class="form-label">Email</label>
                <input class="form-control" name="email" value="<?= h($testEmail) ?>" placeholder="admin@domain.com">
              </div>
              <div class="col-md-4">
                <label class="form-label">Password</label>
                <input class="form-control" name="pass" value="<?= h($testPass) ?>" placeholder="••••••••">
              </div>
              <div class="col-md-4 d-flex align-items-end">
                <button class="btn btn-primary">Tes</button>
              </div>
            </form>
            <?php if ($testEmail !== '' || $testPass !== ''): ?>
              <hr>
              <pre><?php print_r($testResults); ?></pre>
            <?php endif; ?>
          </div>
        </div>
      </div>
    <?php endif; ?>

    <?php if ($errors): ?>
      <div class="col-12">
        <div class="alert alert-danger">
          <div class="fw-bold mb-1">Errors</div>
          <pre><?php print_r($errors); ?></pre>
        </div>
      </div>
    <?php endif; ?>

    <div class="col-12">
      <div class="card">
        <div class="card-header">Rekomendasi Perbaikan</div>
        <div class="card-body">
          <ol class="mb-0">
            <li><strong>Samakan sumber kebenaran tabel admin.</strong>
              <?php if ($usesTable === 'admin_users' && (!isset($hasAdmins) || !$hasAdmins) && ($hasUsers ?? false)): ?>
                File login pakai <code>admin_users</code> tapi kamu hanya punya <code>users</code>.
                <br>Opsi cepat (tanpa ubah kode):
                <pre class="mt-2 mb-2">CREATE VIEW admin_users AS
SELECT id, name, email, password_hash, status
FROM users WHERE role = 'admin';</pre>
                <span class="small text-muted">Catatan: VIEW cukup untuk login (read-only). Kalau butuh CRUD admin, lebih baik ganti query di <code>admin/login.php</code> ke tabel <code>users</code>.</span>
              <?php elseif ($usesTable === 'users' && (!isset($hasUsers) || !$hasUsers)): ?>
                File login pakai <code>users</code> tapi tabel <code>users</code> tidak ada. Buat dulu tabelnya atau sesuaikan kode.
              <?php else: ?>
                Pastikan file <code>admin/login.php</code> query-nya sesuai dengan tabel yang tersedia (<code>users</code> atau <code>admin_users</code>).
              <?php endif; ?>
            </li>
            <li><strong>Pastikan session berisi <code>user_id</code> dan <code>role</code> setelah login.</strong> Guard admin butuh <code>role === 'admin'</code>.</li>
            <li><strong>Ikuti SOP CSRF.</strong> Semua POST panggil <code>csrf_validate_or_die()</code> di baris pertama; halaman form kirim <code>Cache-Control: no-store</code> & render <code><?php /* shown for doc */ ?>csrf_field();</code>.</li>
            <li><strong>Cek domain/HTTPS konsisten.</strong> Campur http/https sering bikin session “hilang” → efek “ngedip”.</li>
            <li><strong>Gunakan alat ini lagi</strong> setelah perbaikan untuk memverifikasi hasil.</li>
          </ol>
        </div>
      </div>
    </div>
  </div>
</main>
</body>
</html>
