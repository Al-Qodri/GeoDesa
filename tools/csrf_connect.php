<?php
declare(strict_types=1);

/**
 * CSRF Connectivity Test (citradesa)
 * Letakkan di: /tools/csrf_connect.php
 *
 * Fitur:
 * - GET: tampilkan info sesi/cookie/token + 4 jenis tes (Form normal, Form alias, AJAX, Negative tests)
 * - POST: diagnosa alasan invalid (missing-post-token / missing-session-token / token-mismatch),
 *         jika valid memanggil csrf_validate_or_die() dan tampilkan "OK" + info singkat.
 *
 * Catatan penting utk helper kamu:
 * - csrf_field() MENGEMBALIKAN string → di form pakai <?= csrf_field(); ?>
 * - csrf_validate_or_die() (versi lama kamu) meng-UNSET token (single-use)
 *   -> Maka POST kedua butuh reload GET dulu supaya token baru dirender.
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');

// ====== bootstrap includes (ubah path jika struktur beda) ======
$root = dirname(__FILE__, 2); // /tools -> naik 2 ke root
require_once $root . '/includes/config.php';
require_once $root . '/includes/csrf.php';

header('Cache-Control: no-store');

function mask(?string $s): string {
  if (!is_string($s) || $s === '') return '(empty)';
  return substr($s, 8, 0) . substr($s, 0, 8) . '…(' . strlen($s) . ')';
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'POST') {
  // ==== DIAGNOSA MANUAL (tanpa exit) ====
  $sessTok = $_SESSION['_csrf'] ?? null;
  $postTok = $_POST['_csrf'] ?? ($_POST['csrf'] ?? ($_POST['csrf_token'] ?? null));

  $ok = (is_string($sessTok) && $sessTok !== '')
     && (is_string($postTok) && $postTok !== '')
     && hash_equals((string)$sessTok, (string)$postTok);

  $reason = 'ok';
  if (!is_string($postTok) || $postTok === '')      { $ok=false; $reason='missing-post-token'; }
  elseif (!is_string($sessTok) || $sessTok === '')  { $ok=false; $reason='missing-session-token'; }
  elseif (!$ok)                                     { $reason='token-mismatch'; }

  header('Content-Type: text/plain; charset=utf-8');

  if (!$ok) {
    http_response_code(400);
    echo "INVALID CSRF\n";
    echo "reason=$reason\n";
    echo "sid=" . session_id() . "\n";
    echo "POST token present=" . ((is_string($postTok)&&$postTok!=='')?'Y':'N') . " value=" . (is_string($postTok)?substr($postTok,0,8).'…('.strlen($postTok).')':'(empty)') . "\n";
    echo "SESS token present=" . ((is_string($sessTok)&&$sessTok!=='')?'Y':'N') . " value=" . (is_string($sessTok)?substr($sessTok,0,8).'…('.strlen($sessTok).')':'(empty)') . "\n";
    echo "host=" . ($_SERVER['HTTP_HOST'] ?? '-') . " https=" . ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off')?'Y':'N') . "\n";
    echo "referer=" . ($_SERVER['HTTP_REFERER'] ?? '-') . "\n";
    exit;
  }

  // ==== VALIDASI RESMI (akan UNSET token pada helper lama kamu) ====
  csrf_validate_or_die();

  echo "OK: CSRF valid\n";
  echo "sid=" . session_id() . "\n";
  // Regenerasi token baru untuk membuktikan single-use (optional)
  if (!isset($_SESSION['_csrf']) || $_SESSION['_csrf']==='') {
    // panggil csrf_token() agar terisi lagi untuk request berikutnya (GET reload)
    $new = csrf_token();
    echo "note: token di-unset oleh validator; token-baru akan diberikan saat GET berikutnya (panjang=" . strlen($new) . ")\n";
  }
  exit;
}

// ==== GET: Halaman UI Tes ====
$sid = session_id();
$cookiePresent = isset($_COOKIE[session_name()]);
$cookieParams = session_get_cookie_params();
$host = $_SERVER['HTTP_HOST'] ?? '-';
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'Y' : 'N';
$ref = $_SERVER['HTTP_REFERER'] ?? '-';
$tok = $_SESSION['_csrf'] ?? '';
if (!is_string($tok) || $tok === '') { $tok = csrf_token(); } // pastikan ada

?>
<!doctype html>
<meta charset="utf-8">
<title>CSRF Connectivity Test — citradesa</title>
<style>
  body{font-family:system-ui,Arial;margin:24px;line-height:1.4}
  table{border-collapse:collapse;margin:12px 0}
  td,th{border:1px solid #ccc;padding:8px 10px}
  code{background:#f5f5f5;padding:2px 4px;border-radius:4px}
  .row{display:flex;gap:24px;flex-wrap:wrap}
  .card{border:1px solid #ddd;border-radius:10px;padding:16px;max-width:480px;flex:1}
  button{padding:8px 12px}
  .muted{color:#666}
</style>

<h1>CSRF Connectivity Test</h1>

<h3>Environment</h3>
<table>
  <tr><th>SID</th><td><?= htmlspecialchars($sid) ?></td></tr>
  <tr><th>Cookie present</th><td><?= $cookiePresent ? 'Y' : 'N' ?></td></tr>
  <tr><th>Cookie params</th><td><code><?= htmlspecialchars(json_encode($cookieParams)) ?></code></td></tr>
  <tr><th>Host / HTTPS</th><td><?= htmlspecialchars($host) ?> / <?= $https ?></td></tr>
  <tr><th>Referer</th><td><?= htmlspecialchars($ref) ?></td></tr>
  <tr><th>Token (masked)</th><td><?= htmlspecialchars(substr($tok,0,8)) ?>… (len <?= strlen($tok) ?>)</td></tr>
</table>

<div class="row">
  <div class="card">
    <h3>Test A — Form POST (standard)</h3>
    <p class="muted">Gunakan <code><?= htmlentities('<?= csrf_field(); ?>') ?></code> (karena helper kamu RETURN string).</p>
    <form method="post">
      <?= csrf_field(); ?>
      <button type="submit">Submit</button>
    </form>
  </div>

  <div class="card">
    <h3>Test B — Form POST (alias echo)</h3>
    <p class="muted">Jika kamu pakai template echo: <code><?php echo htmlentities('<?php csrf_input(); ?>'); ?></code></p>
    <form method="post">
      <?php if (function_exists('csrf_input')) { csrf_input(); } else { echo csrf_field(); } ?>
      <button type="submit">Submit</button>
    </form>
  </div>

  <div class="card">
    <h3>Test C — AJAX POST (FormData)</h3>
    <p class="muted">Token dikirim di BODY, bukan header.</p>
    <form id="ajaxForm" onsubmit="return false;">
      <?= csrf_field(); ?>
      <button id="btnAjax">Submit via fetch()</button>
    </form>
    <pre id="ajaxOut" class="muted"></pre>
  </div>

  <div class="card">
    <h3>Test D — Negative tests</h3>
    <p class="muted">Kirim token salah / hilang, harus INVALID dengan reason yang sesuai.</p>
    <form method="post">
      <input type="hidden" name="_csrf" value="WRONGTOKEN">
      <button type="submit">Submit (wrong token)</button>
    </form>
    <form method="post">
      <button type="submit">Submit (no token)</button>
    </form>
  </div>
</div>

<script>
document.getElementById('btnAjax').addEventListener('click', async () => {
  const f = document.getElementById('ajaxForm');
  const fd = new FormData(f); // berisi _csrf dari input hidden
  const r = await fetch(location.href, { method: 'POST', body: fd, credentials: 'same-origin' });
  const t = await r.text();
  document.getElementById('ajaxOut').textContent = t;
});
</script>

<p class="muted">
Tips: kalau helper-mu masih <strong>menghapus token setelah POST</strong>, lakukan <em>reload halaman ini</em> setelah satu POST supaya token baru dirender lagi.
</p>
