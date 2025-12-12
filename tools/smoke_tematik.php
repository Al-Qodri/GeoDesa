<?php
declare(strict_types=1);

/**
 * Smoke test pembuatan 1 proyek tematik kosong (blank map).
 * - Tahan terhadap 500: cek require & koneksi dulu, tampilkan error ramah.
 * - CSRF sesuai SOP: pakai /includes/csrf.php, tangkap echo/return, alias ke _csrf jika namanya beda.
 * - Insert fleksibel: detect kolom tematik_maps yang ada, bind yang cocok saja.
 */

error_reporting(E_ALL); ini_set('display_errors','0');
header('Cache-Control: no-store');

//// ================== CONFIG KUNCI AKSES ==================
const SMOKE_KEY = 'smoke_ok_123'; // GANTI sebelum dipakai
$key = $_GET['key'] ?? '';
if ($key !== SMOKE_KEY) { http_response_code(403); exit('forbidden'); }
//// ========================================================

$BASE = dirname(__DIR__); // root pemetaan.tridigitallebak.web.id
$errors = [];

// ====== Require CSRF & config (tanpa 500) ======
$csrfFile = $BASE . '/includes/csrf.php';
$configFile = $BASE . '/includes/config.php';

if (!is_file($csrfFile)) { $errors[] = "File tidak ditemukan: $csrfFile"; }
if (!is_file($configFile)) { $errors[] = "File tidak ditemukan: $configFile"; }

if (!$errors) {
  require_once $csrfFile;
  require_once $configFile;
}

if (session_status() !== PHP_SESSION_ACTIVE) session_start();

// ====== Bootstrap $conn dari berbagai nama yang umum dipakai ======
if (!isset($conn) || !($conn instanceof PDO)) {
  foreach (['pdo','db','dbConn'] as $alt) {
    if (isset($$alt) && $$alt instanceof PDO) { $conn = $$alt; break; }
  }
}
if (!isset($conn) || !($conn instanceof PDO)) {
  $errors[] = "\$conn (PDO) tidak tersedia setelah include config. Pastikan config menginisialisasi \$conn atau \$pdo.";
}

// ====== Helper ======
function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
$self = '/tools/smoke_tematik.php?key=' . rawurlencode(SMOKE_KEY);

// ====== Panel error awal (kalau ada) ======
function render_header(string $title = 'Smoke Tematik') {
  echo '<!doctype html><meta charset="utf-8"><title>'.h($title).'</title>';
  echo '<body style="font-family:system-ui,Segoe UI,Arial;margin:24px">';
  echo '<h1 style="margin:0 0 12px 0">'.$title.'</h1>';
}
function render_footer() {
  echo '</body>';
}

if ($errors) {
  render_header('Smoke Tematik • Error');
  echo '<div style="padding:12px 14px;border:1px solid #dc3545;background:#fff5f5;border-radius:8px;color:#a33">';
  echo '<div style="font-weight:600;margin-bottom:6px">Tidak bisa start smoke test:</div><ul style="margin:0 0 0 18px">';
  foreach ($errors as $e) echo '<li>'.h($e).'</li>';
  echo '</ul></div>';
  echo '<p style="margin-top:10px;color:#666">Periksa path file & inisialisasi PDO di <code>/includes/config.php</code>.</p>';
  render_footer(); exit;
}

// ====== Guard fungsi CSRF ======
if (!function_exists('csrf_field') || !function_exists('csrf_validate_or_die')) {
  render_header('Smoke Tematik • Error');
  echo '<div style="padding:12px 14px;border:1px solid #dc3545;background:#fff5f5;border-radius:8px;color:#a33">';
  echo 'Fungsi CSRF tidak lengkap. Wajib ada <code>csrf_field()</code> dan <code>csrf_validate_or_die()</code> di <code>/includes/csrf.php</code>.';
  echo '</div>';
  render_footer(); exit;
}

// ====== POST: eksekusi insert ======
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  try {
    // CSRF PALING AWAL
    csrf_validate_or_die();

    $uid = (int)($_SESSION['user_id'] ?? $_SESSION['user']['id'] ?? 0);
    if (!$uid) {
      render_header('Smoke Tematik • Error');
      echo '<div style="padding:12px;border:1px solid #ffc107;background:#fffbea;border-radius:8px;color:#856404">';
      echo 'Belum login. Silakan login di domain yang sama, lalu refresh halaman ini.';
      echo '</div>';
      render_footer(); exit;
    }

    // Ambil daftar kolom tematik_maps yang tersedia
    $cols = $conn->query("
      SELECT COLUMN_NAME FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME='tematik_maps'
    ")->fetchAll(PDO::FETCH_COLUMN);

    if (!$cols) {
      render_header('Smoke Tematik • Error');
      echo '<div style="padding:12px;border:1px solid #dc3545;background:#fff5f5;border-radius:8px;color:#a33">';
      echo 'Tabel <code>tematik_maps</code> tidak ditemukan.';
      echo '</div>';
      render_footer(); exit;
    }

    $has = array_flip($cols);
    $colsIns = []; $place = []; $bind = [];

    $add = function(string $col, $val, int $type = PDO::PARAM_STR) use (&$colsIns,&$place,&$bind) {
      $colsIns[] = $col; $ph=':'.$col; $place[] = $ph; $bind[$ph]=[$val,$type];
    };

    if (isset($has['user_id']))   $add('user_id',   $uid, PDO::PARAM_INT);
    if (isset($has['title']))     $add('title',     'SMOKE '.date('Y-m-d H:i:s'));
    if (isset($has['is_public'])) $add('is_public', 1, PDO::PARAM_INT);

    // layer_id → NULL (blank map)
    if (isset($has['layer_id']))  $add('layer_id',  null, PDO::PARAM_NULL);

    // attribute (boleh string kosong)
    if (isset($has['attribute'])) $add('attribute', '');

    // method/classes kalau ada
    if (isset($has['method']))    $add('method',    'quantile');
    if (isset($has['classes']))   $add('classes',   5, PDO::PARAM_INT);

    if (!$colsIns) {
      render_header('Smoke Tematik • Error');
      echo '<div style="padding:12px;border:1px solid #dc3545;background:#fff5f5;border-radius:8px;color:#a33">';
      echo 'Tidak ada kolom yang cocok untuk INSERT di <code>tematik_maps</code>.';
      echo '</div>';
      render_footer(); exit;
    }

    $sql = "INSERT INTO tematik_maps (".implode(',', $colsIns).") VALUES (".implode(',', $place).")";
    $st  = $conn->prepare($sql);
    foreach ($bind as $k => [$v,$t]) {
      if ($t === PDO::PARAM_NULL) $st->bindValue($k, null, PDO::PARAM_NULL);
      else                        $st->bindValue($k, $v,   $t);
    }
    $st->execute();
    $id = (int)$conn->lastInsertId();

    render_header('Smoke Tematik • OK');
    echo '<div style="padding:12px;border:1px solid #28a745;background:#f2fff6;border-radius:8px;color:#1e7e34">';
    echo 'OK — dibuat 1 proyek tematik kosong. ID = <strong>'.(int)$id.'</strong>';
    echo '</div>';
    echo '<p><a href="/user/projects/tematik_view.php?id='.(int)$id.'">Lihat peta</a> &nbsp;|&nbsp; <a href="/user/projects/index.php">Daftar proyek</a></p>';
    render_footer(); exit;

  } catch (Throwable $e) {
    render_header('Smoke Tematik • Error');
    echo '<div style="padding:12px;border:1px solid #dc3545;background:#fff5f5;border-radius:8px;color:#a33">';
    echo 'Gagal eksekusi POST.<br><code>'.h($e->getMessage()).'</code>';
    echo '</div>';
    echo '<p style="color:#666">Cek skema <code>tematik_maps</code> & izin DB.</p>';
    render_footer(); exit;
  }
}

// ====== GET: render form + token (kompat echo/return) ======
ob_start();
$ret = csrf_field();            // sebagian lib echo
$echoed = ob_get_clean();

$tokenField = '';
if (is_string($ret) && $ret !== '')       $tokenField = $ret;
elseif (is_string($echoed) && $echoed!=='') $tokenField = $echoed;

// Duplikasi ke _csrf jika nama asli bukan "_csrf"
$alias = '';
if ($tokenField && preg_match('/name="([^"]+)"[^>]*value="([^"]+)"/i', $tokenField, $m)) {
  $realName  = $m[1] ?? '';
  $realValue = $m[2] ?? '';
  if ($realName !== '_csrf' && $realValue !== '') {
    $alias = '<input type="hidden" name="_csrf" value="'.h($realValue).'">';
  }
}

// Info sesi ringkas
$sessId = session_id();
$hasSessTok = isset($_SESSION['_csrf']) ? 'Y' : 'N';

render_header('Smoke Tematik');
?>
<p>Pastikan sudah <strong>login</strong> di aplikasi ini. Klik tombol di bawah untuk membuat satu proyek tematik kosong (tanpa layer, hanya untuk uji simpan).</p>

<form method="post" action="<?= h($self) ?>" autocomplete="off" style="margin:14px 0">
  <?= $tokenField /* field dari lib */ ?>
  <?= $alias      /* alias ke _csrf jika perlu */ ?>
  <button style="padding:8px 14px;border-radius:8px;border:1px solid #0d6efd;background:#0d6efd;color:#fff">
    Buat 1 tematik dummy
  </button>
</form>

<details style="margin-top:14px">
  <summary>Debug</summary>
  <pre><?= h("Session ID: $sessId\nToken di SESSION (_csrf): $hasSessTok\nAction: $self") ?></pre>
</details>

<p style="color:#6c757d">Jika tetap invalid CSRF: periksa <em>view-source</em> form di atas — harus ada <code>input</code> hidden token. Pastikan domain & protokol sama saat login dan saat membuka halaman ini.</p>
<?php
render_footer();
