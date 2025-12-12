<?php
/**
 * ==============================
 * File: /includes/debug/csrf_diag.php
 * Purpose: Mendiagnosa error CSRF tanpa ngoprek helper asli.
 * Cara pakai (sementara, untuk debugging):
 *   require_once __DIR__ . '/../../../includes/csrf.php';
 *   require_once __DIR__ . '/../../../includes/debug/csrf_diag.php';
 *   $diag = csrf_diag_check();
 *   if (!$diag['ok'] && (isset($_GET['diag']) || getenv('CSRF_DEBUG')==='1')) {
 *       csrf_diag_render($diag); exit; // tampilkan halaman diagnosa
 *   }
 *   csrf_validate_or_die(); // lanjut validasi asli (akan exit jika invalid)
 *
 * Catatan: Toolkit ini aman untuk dipasang di produksi sementara karena output
 *   UI hanya muncul saat ?diag=1 atau env CSRF_DEBUG=1. Tetap HAPUS setelah beres.
 * ==============================
 */

declare(strict_types=1);
if (session_status() !== PHP_SESSION_ACTIVE) session_start();

function csrf_diag_mask(?string $s): string {
  if (!is_string($s) || $s === '') return '(empty)';
  return substr($s, 0, 8) . '…(' . strlen($s) . ')';
}

/**
 * Kembalikan detail hasil cek CSRF (tanpa exit).
 * Selalu tulis ringkasan ke error_log agar ada jejak.
 */
function csrf_diag_check(): array {
  $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
  $host   = $_SERVER['HTTP_HOST'] ?? '';
  $https  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'Y' : 'N';
  $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
  $referer= $_SERVER['HTTP_REFERER'] ?? '';
  $ua     = $_SERVER['HTTP_USER_AGENT'] ?? '';
  $ip     = $_SERVER['REMOTE_ADDR'] ?? '';
  $sid    = session_id();

  // Kompatibel dengan helper kamu: terima _csrf/csrf/csrf_token
  $sessTok = $_SESSION['_csrf'] ?? null;
  $postTok = $_POST['_csrf'] ?? ($_POST['csrf'] ?? ($_POST['csrf_token'] ?? null));

  $ok = is_string($sessTok) && $sessTok !== '' && is_string($postTok) && $postTok !== '' && hash_equals((string)$sessTok, (string)$postTok);

  $reason = 'ok';
  if ($method !== 'POST') {
    $ok = false; $reason = 'not-post';
  } elseif (!is_string($postTok) || $postTok === '') {
    $ok = false; $reason = 'missing-post-token';
  } elseif (!is_string($sessTok) || $sessTok === '') {
    $ok = false; $reason = 'missing-session-token';
  } elseif (!hash_equals((string)$sessTok, (string)$postTok)) {
    $ok = false; $reason = 'token-mismatch';
  }

  $data = [
    'ok' => $ok,
    'reason' => $reason,
    'request' => [
      'uri' => ($_SERVER['REQUEST_URI'] ?? ''),
      'method' => $method,
      'host' => $host,
      'https' => $https,
      'origin' => $origin,
      'referer' => $referer,
      'ip' => $ip,
      'sid' => $sid,
    ],
    'token' => [
      'post_present' => is_string($postTok) && $postTok !== '',
      'session_present' => is_string($sessTok) && $sessTok !== '',
      'post_masked' => csrf_diag_mask(is_string($postTok) ? $postTok : null),
      'session_masked' => csrf_diag_mask(is_string($sessTok) ? $sessTok : null),
      'match' => $ok,
    ],
  ];

  error_log('[CSRF-DIAG] ' . json_encode($data, JSON_UNESCAPED_SLASHES));

  return $data;
}

/** Tampilkan halaman diagnosa yang rapi (token sudah dimasking). */
function csrf_diag_render(array $d): void {
  header('Content-Type: text/html; charset=utf-8');
  http_response_code($d['ok'] ? 200 : 400);
  echo '<!doctype html><meta charset="utf-8"><title>CSRF Diagnostic</title>';
  echo '<style>body{font-family:system-ui,Arial;margin:24px}table{border-collapse:collapse;margin:8px 0}td,th{border:1px solid #ccc;padding:6px 10px}code{background:#f5f5f5;padding:2px 4px;border-radius:4px}</style>';
  echo '<h1>CSRF Diagnostic</h1>';
  echo '<p>Status: <strong>'.($d['ok']?'OK':'INVALID').'</strong> — reason: <code>'.$d['reason'].'</code></p>';
  echo '<h3>Request</h3><table>';
  foreach ($d['request'] as $k=>$v) {
    echo '<tr><th>'.htmlspecialchars((string)$k).'</th><td>'.htmlspecialchars((string)$v).'</td></tr>';
  }
  echo '</table>';
  echo '<h3>Token</h3><table>';
  foreach ($d['token'] as $k=>$v) {
    echo '<tr><th>'.htmlspecialchars((string)$k).'</th><td>'.htmlspecialchars(is_bool($v)?($v?'true':'false'):(string)$v).'</td></tr>';
  }
  echo '</table>';
  echo '<h3>Interpretasi Cepat</h3><ul>';
  echo '<li><code>not-post</code>: endpoint dipanggil GET/link. Form hapus harus <strong>method="POST"</strong>.</li>';
  echo '<li><code>missing-post-token</code>: form tidak menyertakan input token. Jika helper kamu <em>mengembalikan string</em>, pakai <code><?= csrf_field(); ?></code> (bukan <code><?php csrf_field(); ?></code>).</li>';
  echo '<li><code>missing-session-token</code>: cookie sesi hilang / beda domain / http vs https. Cek session cookie params & domain.</li>';
  echo '<li><code>token-mismatch</code>: token basi (form di-cache / multi-tab) atau token berubah. Pastikan halaman form kirim <code>Cache-Control: no-store</code>.</li>';
  echo '</ul><p style="color:#666">Matikan toolkit ini setelah selesai debugging.</p>';
}

// ==============================
// File: /tools/csrf_probe.php
// ==============================
?>
<?php /* ===== /tools/csrf_probe.php (TEMP) ===== */ ?>
<?php
// Tempatkan file ini di /tools/csrf_probe.php
// Gunakan untuk uji mandiri: render form + diagnose POST

declare(strict_types=1);
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/debug/csrf_diag.php';
header('Cache-Control: no-store');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
  $diag = csrf_diag_check();
  if (!$diag['ok']) { csrf_diag_render($diag); exit; }
  // Jika valid, lanjutkan validator asli kamu (akan unset token karena single-use)
  csrf_validate_or_die();
  echo 'OK: CSRF valid. SID=' . session_id();
  exit;
}
?>
<!doctype html>
<meta charset="utf-8">
<h2>CSRF Probe</h2>
<form method="post">
  <?= csrf_field(); ?>
  <button>POST Test</button>
</form>
<p>Bila invalid, halaman ini akan menampilkan detail diagnosa penyebabnya.</p>

<?php
// ==============================
// Patch contoh untuk user/projects/actions/delete.php (TEMP)
// ==============================
/*
<?php
require_once __DIR__ . '/../../../includes/config.php';
require_once __DIR__ . '/../../../includes/csrf.php';
require_once __DIR__ . '/../../../includes/debug/csrf_diag.php';

// Izinkan POST saja
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { http_response_code(405); exit('Method Not Allowed'); }

// Jalankan diagnosa SELALU (log). Tampilkan UI hanya saat ?diag=1
$diag = csrf_diag_check();
if (!$diag['ok'] && (isset($_GET['diag']) || getenv('CSRF_DEBUG')==='1')) {
  csrf_diag_render($diag); exit;
}

// Lanjut validasi helper asli (akan exit jika invalid)
csrf_validate_or_die();

// ... lanjut eksekusi delete & redirect ...
?>
*/
