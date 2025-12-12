<?php
declare(strict_types=1);
error_reporting(E_ALL); ini_set('display_errors','0');
header('Cache-Control: no-store'); // SOP: form page must not be cached

require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/constants.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';

if (session_status() !== PHP_SESSION_ACTIVE) session_start();

function h(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8'); }

$userId = $_SESSION['user_id'] ?? ($_SESSION['user']['id'] ?? null);
if (!$userId) { header('Location: /login.php?next=' . urlencode($_SERVER['REQUEST_URI'])); exit; }

include __DIR__ . '/../includes/header.php';
?>
<div class="container py-3">
  <div class="d-flex align-items-center justify-content-between mb-3">
    <div>
      <h2 class="h4 mb-0">Upload Layer GeoJSON</h2>
      <div class="text-muted">File akan ditautkan ke akun ini (kolom <code>uploaded_by</code>).</div>
    </div>
    <div class="btn-group">
      <a href="/user/layers/index.php" class="btn btn-outline-secondary">Daftar Layer</a>
      <a href="/user/projects/tematik_new.php" class="btn btn-primary">Buat Peta Tematik</a>
    </div>
  </div>

  <?php if (!empty($_SESSION['flash'])): ?>
    <div class="alert alert-success"><?= h($_SESSION['flash']); unset($_SESSION['flash']); ?></div>
  <?php endif; ?>

  <?php if (!empty($_SESSION['errors'])): ?>
    <div class="alert alert-danger">
      <div class="fw-semibold mb-1">Gagal upload:</div>
      <ul class="mb-0"><?php foreach ($_SESSION['errors'] as $e): ?><li><?= h($e) ?></li><?php endforeach; unset($_SESSION['errors']); ?></ul>
    </div>
  <?php endif; ?>

  <div class="card shadow-sm">
    <div class="card-body">
      <form method="post" action="/user/layers/actions/upload.php" enctype="multipart/form-data" autocomplete="off">
        <?php
        // --- CSRF: kompat semua gaya lib ---
        $rendered = '';
        if (function_exists('csrf_field')) {
          // beberapa lib 'echo', beberapa 'return string'
          $tmp = csrf_field();
          if (is_string($tmp)) { $rendered = $tmp; }
        } elseif (function_exists('csrf_input')) {
          $tmp = csrf_input();
          if (is_string($tmp)) { $rendered = $tmp; } else { echo $tmp; }
        }
        if ($rendered !== '') { echo $rendered; }

        // Tambah alias _csrf jika field asli namanya bukan "_csrf"
        $realName = $realValue = null;
        if ($rendered && preg_match('/name="([^"]+)"[^>]*value="([^"]+)"/i', $rendered, $m)) {
          $realName  = $m[1];
          $realValue = $m[2];
          if ($realName !== '_csrf' && $realValue !== '') {
            echo '<input type="hidden" name="_csrf" value="'.h($realValue).'">';
          }
        }
        ?>

        <div class="mb-3">
          <label class="form-label">Nama Layer (opsional)</label>
          <input type="text" class="form-control" name="name" placeholder="Contoh: Batas Desa 2025">
          <div class="form-text">Jika kosong, nama akan memakai nama file.</div>
        </div>

        <div class="mb-3">
          <label class="form-label">File GeoJSON</label>
          <input type="file" class="form-control" name="file" accept=".geojson,.json" required>
          <div class="form-text">Format: <code>.geojson</code>/<code>.json</code>, maks 50MB. Disimpan ke <code>/uploads/geojson/</code>.</div>
        </div>

        <div class="mb-3">
          <label class="form-label">Aksi setelah upload</label>
          <select name="next" class="form-select">
            <option value="layers">Kembali ke daftar layer</option>
            <option value="tematik">Lanjut ke “Buat Peta Tematik”</option>
          </select>
        </div>

        <div class="d-flex gap-2">
          <button class="btn btn-primary" type="submit">Upload</button>
          <a class="btn btn-outline-secondary" href="/user/layers/index.php">Batal</a>
        </div>
      </form>
    </div>
  </div>

  <div class="alert alert-info mt-3 small">
    <div class="fw-semibold mb-1">Lokasi file yang didukung:</div>
    <code>/uploads/{filename}</code>, <code>/uploads/geojson/{filename}</code>, <code>/data/geojson/{filename}</code>.
  </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
