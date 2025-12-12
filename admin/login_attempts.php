<?php
declare(strict_types=1);
/**
 * Viewer Login Attempts (self-healing schema)
 * - Guard ADMIN, CSRF, no-store
 * - Otomatis tambahkan kolom user_agent jika belum ada
 * - Toleran untuk skema lama (email/success, tanpa created_at)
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
function flash(string $m){ $_SESSION['flash']=$m; }

function ip_to_str($bin): string {
  if ($bin===null) return '-';
  if (is_string($bin)) {
    $len = strlen($bin);
    if ($len===4 || $len===16) { $h = @inet_ntop($bin); if ($h!==false) return $h; }
    return $bin; // kalau disimpan varchar
  }
  return '-';
}
function col_exists(PDO $db, string $table, string $col): bool {
  $q = $db->prepare("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1");
  $q->execute([$table,$col]); return (bool)$q->fetchColumn();
}

try {
  if (!($conn instanceof PDO)) throw new RuntimeException('DB not ready');

  // Pastikan tabel ada (skema minimal, tidak overwrite)
  $conn->exec("CREATE TABLE IF NOT EXISTS login_attempts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    username VARCHAR(190) NULL,
    ip VARBINARY(16) NULL,
    user_agent VARCHAR(255) NULL,
    is_success TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_la_created (created_at),
    KEY idx_la_ip (ip)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

  // SELF-HEAL kolom yang mungkin belum ada di skema lama
  // user_agent
  $hasUa = col_exists($conn, 'login_attempts', 'user_agent');
  if (!$hasUa) {
    try { $conn->exec("ALTER TABLE login_attempts ADD COLUMN user_agent VARCHAR(255) NULL AFTER ip"); }
    catch (Throwable $e) { /* abaikan, nanti pakai NULL AS user_agent */ }
    $hasUa = col_exists($conn, 'login_attempts', 'user_agent');
  }
  // username/email
  $hasUsername = col_exists($conn, 'login_attempts', 'username');
  $hasEmail    = col_exists($conn, 'login_attempts', 'email');
  // is_success/success
  $hasIsSuccess = col_exists($conn, 'login_attempts', 'is_success');
  $hasSuccess   = col_exists($conn, 'login_attempts', 'success');
  // ip
  $hasIp = col_exists($conn, 'login_attempts', 'ip');
  // created_at
  $hasCreated = col_exists($conn, 'login_attempts', 'created_at');

  // Build SELECT columns yang aman
  $selUsername = $hasUsername ? 'username' : ($hasEmail ? 'email AS username' : 'NULL AS username');
  $selIp       = $hasIp ? 'ip' : 'NULL AS ip';
  $selUA       = $hasUa ? 'user_agent' : 'NULL AS user_agent';
  $selSuccess  = $hasIsSuccess ? 'is_success' : ($hasSuccess ? 'success AS is_success' : '0 AS is_success');
  $selCreated  = $hasCreated ? 'created_at' : 'NOW() AS created_at';
  $selectCols  = "id, {$selUsername}, {$selIp}, {$selUA}, {$selSuccess}, {$selCreated}";

  // Handle purge (hanya jika created_at ada)
  if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action'] ?? '')==='purge') {
    csrf_validate_or_die();
    if ($hasCreated) {
      $days = max(1, min(90, (int)($_POST['days'] ?? 7)));
      $st = $conn->prepare("DELETE FROM login_attempts WHERE created_at < (NOW() - INTERVAL ? DAY)");
      $st->execute([$days]);
      flash("Log lebih lama dari $days hari dibersihkan.");
    } else {
      flash("Skema lama tidak memiliki kolom created_at, purge dinonaktifkan.");
    }
    header('Location: /admin/login_attempts.php'); exit;
  }

  // Filter
  $days       = max(1, min(90, (int)($_GET['days'] ?? 7)));
  $onlyFailed = (int)($_GET['only_failed'] ?? 0) === 1;
  $q          = trim((string)($_GET['q'] ?? ''));
  $ipFilter   = trim((string)($_GET['ip'] ?? ''));
  $limit      = 200;

  $conds = [];
  $args  = [];
  if ($hasCreated) { $conds[] = "created_at >= (NOW() - INTERVAL ? DAY)"; $args[] = $days; }
  if ($onlyFailed) { $conds[] = ($hasIsSuccess || $hasSuccess) ? "($selSuccess) = 0" : "1=1"; }
  if ($q !== '') { $conds[] = "($selUsername) LIKE ?"; $args[] = "%{$q}%"; }
  $where = $conds ? ('WHERE '.implode(' AND ', $conds)) : '';

  $sql = "SELECT {$selectCols}
          FROM login_attempts
          {$where}
          ORDER BY id DESC
          LIMIT {$limit}";
  $st = $conn->prepare($sql); $st->execute($args);
  $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

  // IP filter di PHP (kolom ip bisa bin/varchar/null)
  if ($ipFilter !== '') {
    $rows = array_values(array_filter($rows, function($r) use ($ipFilter) {
      return stripos(ip_to_str($r['ip']), $ipFilter) !== false;
    }));
  }

  // KPI (aman jika kolom tidak ada)
  $todayCnt = $hasCreated ? (int)$conn->query("SELECT COUNT(*) FROM login_attempts WHERE DATE(created_at)=CURDATE()")->fetchColumn() : 0;
  $weekCnt  = $hasCreated ? (int)$conn->query("SELECT COUNT(*) FROM login_attempts WHERE created_at >= (NOW() - INTERVAL 7 DAY)")->fetchColumn() : 0;

} catch (Throwable $e) {
  $err = $e->getMessage();
}

include __DIR__ . '/includes/header.php';
?>
<div class="d-flex align-items-center justify-content-between mb-3">
  <div>
    <h2 class="h4 mb-0">Login Attempts</h2>
    <div class="text-muted small">
      Hari ini: <strong><?= isset($todayCnt)?(int)$todayCnt:0 ?></strong>
      • 7 hari: <strong><?= isset($weekCnt)?(int)$weekCnt:0 ?></strong>
      <?php if (isset($hasCreated) && !$hasCreated): ?>
        • <span class="badge text-bg-warning">Skema lama (tanpa created_at)</span>
      <?php endif; ?>
    </div>
  </div>
  <a class="btn btn-outline-light btn-sm" href="dashboard.php">&larr; Dashboard</a>
</div>

<?php if (!empty($flash)): ?>
  <div class="alert alert-success"><?= htmlspecialchars($flash) ?></div>
<?php endif; ?>
<?php if (!empty($err)): ?>
  <div class="alert alert-danger"><?= htmlspecialchars($err) ?></div>
<?php endif; ?>

<div class="card p-3 mb-3" style="background:#111827;border:1px solid #1f2937;">
  <form class="row g-2" method="get">
    <div class="col-md-2">
      <label class="form-label">Rentang (hari)</label>
      <input type="number" class="form-control" name="days" min="1" max="90" value="<?= (int)($days ?? 7) ?>" <?= !$hasCreated?'disabled':'' ?>>
      <?php if(!$hasCreated): ?><div class="form-text text-warning">Tidak tersedia (kolom created_at tidak ada).</div><?php endif; ?>
    </div>
    <div class="col-md-2">
      <label class="form-label">Hanya gagal</label>
      <select class="form-select" name="only_failed">
        <option value="0" <?= !$onlyFailed?'selected':'' ?>>Tidak</option>
        <option value="1" <?=  $onlyFailed?'selected':'' ?>>Ya</option>
      </select>
    </div>
    <div class="col-md-3">
      <label class="form-label">Cari username/email</label>
      <input class="form-control" name="q" value="<?= htmlspecialchars($q) ?>">
    </div>
    <div class="col-md-3">
      <label class="form-label">Filter IP</label>
      <input class="form-control" name="ip" value="<?= htmlspecialchars($ipFilter) ?>">
    </div>
    <div class="col-md-2 d-flex align-items-end">
      <button class="btn btn-primary w-100">Terapkan</button>
    </div>
  </form>
</div>

<div class="card p-3 mb-3" style="background:#111827;border:1px solid #1f2937;">
  <form method="post" class="d-flex gap-2 align-items-end" onsubmit="return confirm('Yakin bersihkan log lama?');">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="purge">
    <div>
      <label class="form-label">Bersihkan yang lebih lama dari (hari)</label>
      <input class="form-control" type="number" name="days" min="1" max="90" value="7" style="width:120px" <?= !$hasCreated?'disabled':'' ?>>
      <?php if(!$hasCreated): ?><div class="form-text text-warning">Tidak tersedia di skema lama.</div><?php endif; ?>
    </div>
    <button class="btn btn-warning" type="submit" <?= !$hasCreated?'disabled':'' ?>>Bersihkan</button>
  </form>
</div>

<div class="table-responsive">
  <table class="table table-sm align-middle">
    <thead class="table-light">
      <tr>
        <th style="width:80px">ID</th>
        <th style="width:160px">Waktu</th>
        <th style="width:130px">IP</th>
        <th style="width:160px">Username</th>
        <th style="width:80px">Sukses</th>
        <th>User Agent</th>
      </tr>
    </thead>
    <tbody>
      <?php if (empty($rows)): ?>
        <tr><td colspan="6" class="text-center text-muted py-4">Tidak ada data.</td></tr>
      <?php else: foreach ($rows as $r): ?>
        <tr>
          <td class="text-muted">#<?= (int)$r['id'] ?></td>
          <td class="text-muted"><?= htmlspecialchars((string)$r['created_at']) ?></td>
          <td><?= htmlspecialchars(ip_to_str($r['ip'])) ?></td>
          <td><?= htmlspecialchars((string)($r['username'] ?? '')) ?></td>
          <td><?= ((int)($r['is_success'] ?? 0)===1) ? '<span class="badge text-bg-success">Ya</span>' : '<span class="badge text-bg-secondary">Tidak</span>' ?></td>
          <td class="text-truncate" style="max-width:420px"><?= htmlspecialchars((string)($r['user_agent'] ?? '')) ?></td>
        </tr>
      <?php endforeach; endif; ?>
    </tbody>
  </table>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
