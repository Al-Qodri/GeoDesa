<?php
declare(strict_types=1);
/**
 * CSRF TRACE — End-to-End
 * Simpan sebagai: /tools/csrf_trace.php
 * Tujuan: Melacak perubahan token CSRF dari fase ke fase (config -> csrf helper -> sebelum validasi)
 * Cara pakai:
 *  - GET /tools/csrf_trace.php  → lihat ringkasan & form uji
 *  - POST form di halaman ini   → kalau mismatch, terlihat jelas fase mana yang mengubah token
 *  - Optional: /tools/csrf_trace.php?scan=1 untuk memindai kemungkinan duplikasi file csrf.php
 */

error_reporting(E_ALL); ini_set('display_errors','1');
header('Cache-Control: no-store');

$root = dirname(__FILE__, 2); // /tools -> naik 2 folder ke root
$configPath = $root . '/includes/config.php';
$csrfPath   = $root . '/includes/csrf.php';

function mask(?string $s): string {
  if (!is_string($s) || $s === '') return '(empty)';
  return substr($s,0,8) . '…(' . strlen($s) . ')';
}

function dump_step(array &$steps, string $label): void {
  $steps[] = [
    'label' => $label,
    'sid' => session_id(),
    'cookie_present' => isset($_COOKIE[session_name()]) ? 'Y' : 'N',
    'host' => $_SERVER['HTTP_HOST'] ?? '-',
    'https' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'Y' : 'N',
    'sess_token_masked' => mask($_SESSION['_csrf'] ?? null),
  ];
}

// Optional scan for duplicate csrf.php files (quick & shallow)
if (isset($_GET['scan'])) {
  header('Content-Type: text/plain; charset=utf-8');
  echo "SCAN for csrf.php under root folders\n\n";
  $folders = [$root, $root.'/includes', $root.'/admin', $root.'/user'];
  foreach ($folders as $d) {
    if (!is_dir($d)) continue;
    $iter = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS));
    foreach ($iter as $f) {
      $fn = (string)$f;
      if (substr($fn, -9) === 'csrf.php') {
        echo $fn . "\n";
      }
    }
  }
  exit;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$steps = [];

// PHASE 0: sebelum apa pun
if (session_status() === PHP_SESSION_ACTIVE) {
  dump_step($steps, 'phase0: pre-include (session already active)');
} else {
  $steps[] = ['label'=>'phase0: pre-include (no session)','sid'=>'(none)','cookie_present'=>isset($_COOKIE[session_name()])?'Y':'N','host'=>($_SERVER['HTTP_HOST']??'-'),'https'=>(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')?'Y':'N','sess_token_masked'=>'(unknown)'];
}

// PHASE 1: include config.php
$cfgOk = is_file($configPath) && is_readable($configPath);
if ($cfgOk) require_once $configPath; else { http_response_code(500); echo "Missing $configPath\n"; exit; }
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
dump_step($steps, 'phase1: after config.php');

// PHASE 2: include csrf.php (helper)
$csrfOk = is_file($csrfPath) && is_readable($csrfPath);
if ($csrfOk) require_once $csrfPath; else { http_response_code(500); echo "Missing $csrfPath\n"; exit; }
dump_step($steps, 'phase2: after csrf.php include (before csrf_token())');

// Pastikan token ada (tanpa merotasi jika sudah ada)
if (!isset($_SESSION['_csrf']) || !is_string($_SESSION['_csrf']) || $_SESSION['_csrf']==='') {
  if (function_exists('csrf_token')) { csrf_token(); }
}
dump_step($steps, 'phase3: after csrf_token() ensured');

if ($method === 'POST') {
  // === POST: baca token dari POST dan bandingkan ===
  $postTok = $_POST['_csrf'] ?? ($_POST['csrf'] ?? ($_POST['csrf_token'] ?? null));
  $sessTok = $_SESSION['_csrf'] ?? null;
  $ok = (is_string($sessTok) && $sessTok !== '') && (is_string($postTok) && $postTok !== '') && hash_equals((string)$sessTok,(string)$postTok);
  $reason = 'ok';
  if (!is_string($postTok) || $postTok==='') { $ok=false; $reason='missing-post-token'; }
  elseif (!is_string($sessTok) || $sessTok==='') { $ok=false; $reason='missing-session-token'; }
  elseif (!$ok) { $reason='token-mismatch'; }

  header('Content-Type: text/html; charset=utf-8');
  http_response_code($ok?200:400);
  echo "<h2>POST Result: " . ($ok? 'OK' : 'INVALID') . "</h2>";
  echo "<p>Reason: <code>".htmlspecialchars($reason)."</code></p>";
  echo "<table border=1 cellpadding=6><tr><th>POST token</th><td>".htmlspecialchars(mask(is_string($postTok)?$postTok:null))."</td></tr>";
  echo "<tr><th>SESSION token</th><td>".htmlspecialchars(mask(is_string($sessTok)?$sessTok:null))."</td></tr></table>";

  echo "<h3>Trace</h3><table border=1 cellpadding=6><tr><th>Phase</th><th>SID</th><th>Cookie?</th><th>Host</th><th>HTTPS</th><th>Session Token</th></tr>";
  foreach ($steps as $s) {
    echo "<tr><td>".htmlspecialchars($s['label'])."</td><td>".htmlspecialchars($s['sid'])."</td><td>".htmlspecialchars($s['cookie_present'])."</td><td>".htmlspecialchars($s['host'])."</td><td>".htmlspecialchars($s['https'])."</td><td>".htmlspecialchars($s['sess_token_masked'])."</td></tr>";
  }
  echo "</table>";

  // Jangan panggil csrf_validate_or_die() di trace; ini murni observasi
  echo '<p style="color:#666">Catatan: trace tidak memanggil validator resmi agar tidak mengubah token. Gunakan halaman ini untuk melihat fase mana yang mengubah token CSRF.</p>';
  echo '<p><a href="'.htmlspecialchars($_SERVER['PHP_SELF']).'">&larr; Kembali</a></p>';
  exit;
}

// ==== GET: tampilkan halaman form + trace awal ====
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<meta charset="utf-8">
<title>CSRF TRACE — End-to-End</title>
<style>
  body{font-family:system-ui,Arial;margin:24px;line-height:1.45}
  table{border-collapse:collapse;margin:12px 0}
  td,th{border:1px solid #ccc;padding:8px 10px}
  code{background:#f5f5f5;padding:2px 4px;border-radius:4px}
  .row{display:flex;gap:24px;flex-wrap:wrap}
  .card{border:1px solid #ddd;border-radius:10px;padding:16px;max-width:520px;flex:1}
  button{padding:8px 12px}
  .muted{color:#666}
</style>

<h1>CSRF TRACE — End-to-End</h1>

<h3>Initial Trace</h3>
<table>
  <tr><th>Phase</th><th>SID</th><th>Cookie?</th><th>Host</th><th>HTTPS</th><th>Session Token</th></tr>
  <?php foreach ($steps as $s): ?>
    <tr>
      <td><?= htmlspecialchars($s['label']) ?></td>
      <td><?= htmlspecialchars($s['sid']) ?></td>
      <td><?= htmlspecialchars($s['cookie_present']) ?></td>
      <td><?= htmlspecialchars($s['host']) ?></td>
      <td><?= htmlspecialchars($s['https']) ?></td>
      <td><?= htmlspecialchars($s['sess_token_masked']) ?></td>
    </tr>
  <?php endforeach; ?>
</table>

<div class="row">
  <div class="card">
    <h3>POST Test — Form standard</h3>
    <p class="muted">Gunakan <code><?= htmlentities('<?= csrf_field(); ?>') ?></code> (helper RETURN string)</p>
    <form method="post">
      <?= function_exists('csrf_field') ? csrf_field() : '<!-- csrf_field not found -->' ?>
      <button type="submit">Submit</button>
    </form>
  </div>

  <div class="card">
    <h3>POST Test — Alias echo</h3>
    <p class="muted">Untuk template echo: <code><?php echo htmlentities('<?php csrf_input(); ?>'); ?></code></p>
    <form method="post">
      <?php if (function_exists('csrf_input')) { csrf_input(); } elseif (function_exists('csrf_field')) { echo csrf_field(); } ?>
      <button type="submit">Submit</button>
    </form>
  </div>

  <div class="card">
    <h3>Scan duplikasi csrf.php</h3>
    <p class="muted">Klik untuk melihat daftar file bernama <code>csrf.php</code> di beberapa folder utama.</p>
    <form method="get" action="<?= htmlspecialchars($_SERVER['PHP_SELF']) ?>">
      <input type="hidden" name="scan" value="1">
      <button type="submit">Scan Now</button>
    </form>
  </div>
</div>

<p class="muted">Jika hasil POST menunjukkan <code>token-mismatch</code>, bandingkan nilai "Session Token" di tiap phase. Bila berubah antara <em>phase1</em> dan <em>phase3</em>, kemungkinan ada kode yang menimpa <code>$_SESSION['_csrf']</code> (duplikasi helper / rotasi token) di salah satu include.</p>
