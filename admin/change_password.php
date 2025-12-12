<?php
declare(strict_types=1);
/**
 * Ganti Password (akun yang sedang login)
 * - Guard ADMIN, CSRF, no-store
 * - Verifikasi password lama, update hash
 */
header('Cache-Control: no-store');

require_once __DIR__ . '/includes/auth.php';          // guard ADMIN
require_once __DIR__ . '/../includes/config.php';     // biasanya set $pdo
require_once __DIR__ . '/../includes/constants.php';
require_once __DIR__ . '/../includes/csrf.php';       // csrf_field(), csrf_validate_or_die()

// Alias $pdo -> $conn
if (!isset($conn) && isset($pdo) && $pdo instanceof PDO) { $conn = $pdo; }

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$flash = $_SESSION['flash'] ?? null; unset($_SESSION['flash']);
function flash(string $m, string $t='info'){ $_SESSION['flash']=['m'=>$m,'t'=>$t]; }

$err = null; $ok = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  try {
    csrf_validate_or_die();
    if (!($conn instanceof PDO)) throw new RuntimeException('DB not ready');

    $uid   = (int)($_SESSION['user_id'] ?? 0);
    $old   = (string)($_POST['old_password'] ?? '');
    $new   = (string)($_POST['new_password'] ?? '');
    $new2  = (string)($_POST['new_password2'] ?? '');

    if ($uid <= 0) throw new RuntimeException('Session invalid.');
    if ($new === '' || strlen($new) < 8) throw new RuntimeException('Password baru minimal 8 karakter.');
    if ($new !== $new2) throw new RuntimeException('Konfirmasi password tidak cocok.');

    $st = $conn->prepare("SELECT password_hash FROM users WHERE id=? LIMIT 1");
    $st->execute([$uid]);
    $hash = (string)$st->fetchColumn();
    if ($hash === '' || !password_verify($old, $hash)) throw new RuntimeException('Password lama salah.');

    $newHash = password_hash($new, PASSWORD_DEFAULT);
    $upd = $conn->prepare("UPDATE users SET password_hash=? WHERE id=?");
    $upd->execute([$newHash, $uid]);

    session_regenerate_id(true);
    $ok = 'Password berhasil diubah.';
  } catch (Throwable $e) {
    $err = $e->getMessage();
  }
}

include __DIR__ . '/includes/header.php';
?>
<div class="d-flex align-items-center justify-content-between mb-3">
  <h2 class="h4 mb-0">Ganti Password</h2>
  <a class="btn btn-outline-light btn-sm" href="dashboard.php">&larr; Dashboard</a>
</div>

<?php if ($flash): ?>
  <div class="alert alert-<?= $flash['t']==='ok'?'success':'info' ?>"><?= htmlspecialchars($flash['m']) ?></div>
<?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger"><?= htmlspecialchars($err) ?></div><?php endif; ?>
<?php if ($ok): ?><div class="alert alert-success"><?= htmlspecialchars($ok) ?></div><?php endif; ?>

<div class="card p-3" style="background:#111827;border:1px solid #1f2937;">
  <form method="post" class="row g-3" autocomplete="off">
    <?= csrf_field() ?>
    <div class="col-12">
      <label class="form-label">Password Lama</label>
      <input type="password" name="old_password" class="form-control" required>
    </div>
    <div class="col-md-6">
      <label class="form-label">Password Baru</label>
      <input type="password" name="new_password" class="form-control" required minlength="8" placeholder="Min 8 karakter">
    </div>
    <div class="col-md-6">
      <label class="form-label">Ulangi Password Baru</label>
      <input type="password" name="new_password2" class="form-control" required minlength="8">
    </div>
    <div class="col-12">
      <button class="btn btn-primary">Simpan</button>
    </div>
  </form>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
