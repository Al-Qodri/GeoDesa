<?php
declare(strict_types=1);
error_reporting(E_ALL); ini_set('display_errors','0');
header('Cache-Control: no-store');

require_once __DIR__ . '/../includes/config.php';   // penting: cookie params sebelum session_start
if (session_status() !== PHP_SESSION_ACTIVE) session_start();

require_once __DIR__ . '/../includes/csrf.php';     // sumber CSRF tunggal

// ======= PROTEKSI SEDERHANA =======
$DEBUG_KEY = '1234567890'; // GANTI nilai ini
if (!isset($_GET['key']) || $_GET['key'] !== $DEBUG_KEY) {
  http_response_code(403);
  echo 'Forbidden';
  exit;
}

function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

$nowSid      = session_id();
$postToken   = $_POST['_csrf'] ?? null;
$sessToken   = $_SESSION['_csrf'] ?? ($_SESSION['csrf'] ?? $_SESSION['token'] ?? null); // jaga2 variasi lib
$cookieStr   = $_SERVER['HTTP_COOKIE'] ?? '';
$host        = $_SERVER['HTTP_HOST'] ?? '';
$proto       = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$uri         = $_SERVER['REQUEST_URI'] ?? '';
$method      = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$hasPost     = isset($_POST['_csrf']);
$hasSess     = isset($_SESSION['_csrf']) || isset($_SESSION['csrf']) || isset($_SESSION['token']);
$manualMatch = ($hasPost && $hasSess && is_string($postToken) && is_string($sessToken) && hash_equals($sessToken, $postToken));

// Coba pakai helper boolean bila ada
$libBool  = function_exists('csrf_is_valid') ? (bool)csrf_is_valid($postToken ?? null) : null;

// Utility: log ke file temp
function dbg_log($msg){
  $file = sys_get_temp_dir() . '/csrf_debug.log';
  $line = '['.date('c').'] '.$msg."\n";
  @file_put_contents($file, $line, FILE_APPEND);
}

// LOG setiap akses
dbg_log('DIAG method='.$method
  .' sid='.$nowSid
  .' host='.$host
  .' proto='.$proto
  .' uri='.$uri
  .' postToken='.($postToken ? substr($postToken,0,8).'...' : 'NULL')
  .' sessToken='.($sessToken ? substr($sessToken,0,8).'...' : 'NULL')
  .' manualMatch='.($manualMatch?'Y':'N')
  .' libBool='.($libBool===null?'NA':($libBool?'Y':'N'))
);

?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>CSRF Diag</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
  body{font-family:system-ui,Segoe UI,Arial,sans-serif;margin:20px}
  code{background:#f6f8fa;padding:2px 4px;border-radius:4px}
  .ok{color:#0a7f00;font-weight:600}
  .bad{color:#c00;font-weight:600}
  .card{border:1px solid #ddd;border-radius:10px;padding:16px;margin-bottom:16px}
  .small{color:#666;font-size:13px}
</style>
</head>
<body>
<h1>CSRF Diagnostic</h1>

<div class="card">
  <div><b>Method:</b> <?= h($method) ?></div>
  <div><b>Session ID:</b> <code><?= h($nowSid) ?></code></div>
  <div><b>Host / Proto:</b> <?= h($host) ?> (<?= h($proto) ?>)</div>
  <div class="small"><b>Cookie:</b> <?= h(strlen($cookieStr) ? substr($cookieStr,0,200) . (strlen($cookieStr)>200?'…':'') : '(none)') ?></div>
</div>

<div class="card">
  <div><b>Token POST (_csrf):</b> <?= $hasPost ? '<span class="ok">ADA</span>' : '<span class="bad">TIDAK ADA</span>' ?></div>
  <div><b>Token SESSION:</b> <?= $hasSess ? '<span class="ok">ADA</span>' : '<span class="bad">TIDAK ADA</span>' ?></div>
  <div><b>Manual MATCH (hash_equals):</b> <?= $manualMatch ? '<span class="ok">MATCH</span>' : '<span class="bad">TIDAK MATCH</span>' ?></div>
  <div><b>csrf_is_valid():</b>
    <?php
      if ($libBool === null) echo '<span class="small">(tidak tersedia)</span>';
      else echo $libBool ? '<span class="ok">TRUE</span>' : '<span class="bad">FALSE</span>';
    ?>
  </div>
</div>

<div class="card">
  <h3>Kirim Tes POST</h3>
  <form method="post" action="?key=<?= h($DEBUG_KEY) ?>">
    <?php if (function_exists('csrf_field')) csrf_field(); ?>
    <button type="submit">POST Test</button>
  </form>
  <div class="small">Form ini pakai <code>csrf_field()</code>. Setelah klik, lihat hasil status di atas dan file log: <code><?= h(sys_get_temp_dir() . '/csrf_debug.log') ?></code></div>
</div>

<div class="card">
  <h3>Interpretasi Cepat</h3>
  <ul class="small">
    <li><b>POST=TIDAK ADA</b> → form tidak menyertakan <code>csrf_field()</code> / dihapus JS / action tidak memposting field.</li>
    <li><b>SESSION=TIDAK ADA</b> → cookie sesi tidak ikut (domain cookie salah, beda http/https, atau session_start terlambat).</li>
    <li><b>TIDAK MATCH</b> → token beda (form lama di-cache—tapi kita sudah no-store), ada dua lib CSRF, atau session diganti.</li>
  </ul>
</div>
</body>
</html>
