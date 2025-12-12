<?php
declare(strict_types=1);

/**
 * User > Pekerjaan > Actions > layers.php
 *
 * Fitur:
 * - List semua layer pada 1 proyek milik user
 * - Tambah layer (nama + geom_type)
 * - Ubah nama + visibilitas layer
 * - Hapus layer (beserta features & layer_fields)
 * - Pengurutan (order_index) massal
 *
 * Catatan:
 * - Belum ada style_json editor (akan disiapkan di file style.php).
 * - geom_type: Point, LineString, Polygon, MultiPoint, MultiLineString, MultiPolygon
 */

require_once __DIR__ . '/../../../includes/csrf.php'; // session + CSRF

/* ===========================
   Utilities
   =========================== */
function flash_redirect(string $msg, string $to): void {
  if (session_status() !== PHP_SESSION_ACTIVE) session_start();
  $_SESSION['flash'] = $msg;
  header('Location: ' . $to); exit;
}
function e($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function ensure_tables(PDO $conn): void {
  $conn->exec("CREATE TABLE IF NOT EXISTS projects (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    owner_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(190) NOT NULL,
    description TEXT NULL,
    status ENUM('draft','review','approved','published','archived') NOT NULL DEFAULT 'draft',
    bbox VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id), KEY idx_owner (owner_id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

  $conn->exec("CREATE TABLE IF NOT EXISTS layers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    project_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(190) NOT NULL,
    geom_type ENUM('Point','LineString','Polygon','MultiPoint','MultiLineString','MultiPolygon') NOT NULL DEFAULT 'Polygon',
    style_json JSON NULL,
    order_index INT NOT NULL DEFAULT 0,
    visible TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id), KEY idx_project (project_id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

  $conn->exec("CREATE TABLE IF NOT EXISTS layer_fields (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    layer_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(120) NOT NULL,
    type ENUM('string','number','date','enum','bool') NOT NULL DEFAULT 'string',
    required TINYINT(1) NOT NULL DEFAULT 0,
    default_value VARCHAR(255) NULL,
    enum_values JSON NULL,
    order_index INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id), UNIQUE KEY uq_layer_name (layer_id, name), KEY idx_layer (layer_id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

  $conn->exec("CREATE TABLE IF NOT EXISTS features (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    layer_id BIGINT UNSIGNED NOT NULL,
    properties JSON NULL,
    geom_json LONGTEXT NOT NULL,
    created_by BIGINT UNSIGNED NULL,
    updated_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id), KEY idx_layer (layer_id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
}

/* ===========================
   POST (handlers) — WAJIB CSRF
   =========================== */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
  csrf_validate_or_die(); // 🔐 PALING AWAL

  require_once __DIR__ . '/../../../includes/config.php';
  require_once __DIR__ . '/../../../includes/constants.php';
  require_once __DIR__ . '/../../includes/auth.php'; // guard ROLE_USER

  if (!($conn instanceof PDO)) {
    flash_redirect('Database belum siap.', '/user/pekerjaan/index.php');
  }
  ensure_tables($conn);

  $userId    = (int)($_SESSION['user_id'] ?? 0);
  $projectId = (int)($_POST['project_id'] ?? 0);
  $op        = (string)($_POST['op'] ?? '');

  // Cek proyek milik user
  $st = $conn->prepare("SELECT id, owner_id, name FROM projects WHERE id=? LIMIT 1");
  $st->execute([$projectId]);
  $proj = $st->fetch(PDO::FETCH_ASSOC);
  if (!$proj || (int)$proj['owner_id'] !== $userId) {
    flash_redirect('Proyek tidak ditemukan / bukan milik Anda.', '/user/pekerjaan/index.php');
  }

  $redirect = '/user/pekerjaan/actions/layers.php?project_id='.(int)$projectId;

  try {
    switch ($op) {
      case 'create': {
        $name = trim((string)($_POST['name'] ?? ''));
        $geom = (string)($_POST['geom_type'] ?? 'Polygon');
        if ($name === '') throw new RuntimeException('Nama layer wajib diisi.');
        $allowed = ['Point','LineString','Polygon','MultiPoint','MultiLineString','MultiPolygon'];
        if (!in_array($geom, $allowed, true)) $geom = 'Polygon';

        // order_index = max+1
        $max = (int)$conn->query("SELECT COALESCE(MAX(order_index), -1) FROM layers WHERE project_id=".(int)$projectId)->fetchColumn();
        $ord = $max + 1;

        $st = $conn->prepare("INSERT INTO layers (project_id, name, geom_type, order_index, visible) VALUES (?, ?, ?, ?, 1)");
        $st->execute([$projectId, $name, $geom, $ord]);

        flash_redirect('Layer ditambahkan.', $redirect);
      }

      case 'update': {
        $layerId = (int)($_POST['layer_id'] ?? 0);
        if ($layerId <= 0) throw new RuntimeException('Parameter layer tidak valid.');
        $name = trim((string)($_POST['name'] ?? ''));
        $vis  = isset($_POST['visible']) ? 1 : 0;
        if ($name === '') throw new RuntimeException('Nama layer wajib diisi.');

        // pastikan layer milik project ini
        $st = $conn->prepare("SELECT id FROM layers WHERE id=? AND project_id=? LIMIT 1");
        $st->execute([$layerId, $projectId]);
        if (!$st->fetch()) throw new RuntimeException('Layer tidak ditemukan.');

        $st = $conn->prepare("UPDATE layers SET name=?, visible=?, updated_at=CURRENT_TIMESTAMP WHERE id=?");
        $st->execute([$name, $vis, $layerId]);

        flash_redirect('Layer diperbarui.', $redirect);
      }

      case 'reorder': {
        // order[layer_id] = index
        $orders = $_POST['order'] ?? [];
        if (!is_array($orders)) $orders = [];
        $conn->beginTransaction();
        $st = $conn->prepare("UPDATE layers SET order_index=? WHERE id=? AND project_id=?");
        foreach ($orders as $lid => $idx) {
          $lid = (int)$lid; $idx = (int)$idx;
          if ($lid <= 0) continue;
          $st->execute([$idx, $lid, $projectId]);
        }
        $conn->commit();
        flash_redirect('Urutan layer disimpan.', $redirect);
      }

      case 'delete': {
        $layerId = (int)($_POST['layer_id'] ?? 0);
        if ($layerId <= 0) throw new RuntimeException('Parameter layer tidak valid.');
        // pastikan layer milik project ini
        $st = $conn->prepare("SELECT id FROM layers WHERE id=? AND project_id=? LIMIT 1");
        $st->execute([$layerId, $projectId]);
        if (!$st->fetch()) throw new RuntimeException('Layer tidak ditemukan.');

        // hapus berantai (features & layer_fields)
        $conn->beginTransaction();
        $dp = $conn->prepare("DELETE FROM features WHERE layer_id=?");
        $dp->execute([$layerId]);
        $dp = $conn->prepare("DELETE FROM layer_fields WHERE layer_id=?");
        $dp->execute([$layerId]);
        $dp = $conn->prepare("DELETE FROM layers WHERE id=? LIMIT 1");
        $dp->execute([$layerId]);
        $conn->commit();

        flash_redirect('Layer telah dihapus.', $redirect);
      }

      default:
        throw new RuntimeException('Aksi tidak dikenali.');
    }
  } catch (Throwable $e) {
    if ($conn instanceof PDO && $conn->inTransaction()) { $conn->rollBack(); }
    error_log('[layers.post] '.$e->getMessage());
    flash_redirect('Gagal memproses: '.$e->getMessage(), $redirect);
  }
  exit;
}

/* ===========================
   GET (render daftar + forms)
   =========================== */
header('Cache-Control: no-store');

require_once __DIR__ . '/../../../includes/config.php';
require_once __DIR__ . '/../../../includes/constants.php';
require_once __DIR__ . '/../../includes/auth.php';       // guard ROLE_USER
require_once __DIR__ . '/../../../includes/helpers.php'; // e()

if (!($conn instanceof PDO)) { http_response_code(500); exit('Database belum siap.'); }
ensure_tables($conn);

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$flash     = $_SESSION['flash'] ?? null; unset($_SESSION['flash']);

$userId    = (int)($_SESSION['user_id'] ?? 0);
$projectId = (int)($_GET['project_id'] ?? 0);
if ($userId <= 0 || $projectId <= 0) { header('Location: /user/pekerjaan/index.php'); exit; }

// pastikan proyek milik user
$st = $conn->prepare("SELECT id, owner_id, name FROM projects WHERE id=? LIMIT 1");
$st->execute([$projectId]);
$proj = $st->fetch(PDO::FETCH_ASSOC);
if (!$proj || (int)$proj['owner_id'] !== $userId) { header('Location: /user/pekerjaan/index.php'); exit; }

// ambil layer
$st = $conn->prepare("SELECT id, name, geom_type, visible, order_index, created_at, updated_at
                      FROM layers WHERE project_id=? ORDER BY order_index ASC, id ASC");
$st->execute([$projectId]);
$layers = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
$allowedGeom = ['Point','LineString','Polygon','MultiPoint','MultiLineString','MultiPolygon'];
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Kelola Layer — <?= e((string)$proj['name']) ?> | citradesa</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    body{background:#f6f7fb}
    .container-narrow{max-width:1100px}
    .order-input{width:80px}
    .wrap-actions{white-space:nowrap}
    .badge-geom{font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace;}
  </style>
</head>
<body>
<nav class="navbar navbar-expand-lg bg-white border-bottom">
  <div class="container container-narrow">
    <a class="navbar-brand" href="/user/dashboard.php">citradesa</a>
    <div class="ms-auto d-flex gap-2">
      <a class="btn btn-outline-secondary btn-sm" href="/user/pekerjaan/detail.php?id=<?= (int)$projectId ?>">Kembali ke Editor</a>
      <a class="btn btn-outline-secondary btn-sm" href="/user/logout.php">Keluar</a>
    </div>
  </div>
</nav>

<main class="container container-narrow my-4">
  <div class="d-flex align-items-center justify-content-between mb-3">
    <div>
      <h1 class="h5 mb-0">Kelola Layer</h1>
      <div class="text-muted small">Proyek: <strong><?= e((string)$proj['name']) ?></strong></div>
    </div>
  </div>

  <?php if ($flash): ?>
    <div class="alert alert-info"><?= e((string)$flash) ?></div>
  <?php endif; ?>

  <!-- Tambah Layer -->
  <div class="card mb-3">
    <div class="card-header">Tambah Layer</div>
    <div class="card-body">
      <form method="post" action="/user/pekerjaan/actions/layers.php" class="row g-2">
        <?php csrf_field(); ?>
        <input type="hidden" name="op" value="create">
        <input type="hidden" name="project_id" value="<?= (int)$projectId ?>">
        <div class="col-md-6">
          <label class="form-label">Nama Layer</label>
          <input class="form-control" name="name" maxlength="190" required placeholder="contoh: Sawah, Kebun, Sungai">
        </div>
        <div class="col-md-4">
          <label class="form-label">Tipe Geometri</label>
          <select class="form-select" name="geom_type" required>
            <?php foreach ($allowedGeom as $g): ?>
              <option value="<?= e($g) ?>" <?= $g==='Polygon'?'selected':'' ?>><?= e($g) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-2 d-flex align-items-end">
          <button class="btn btn-primary w-100">Tambah</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Daftar Layer -->
  <div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
      <span>Daftar Layer</span>
      <?php if ($layers): ?>
      <form method="post" action="/user/pekerjaan/actions/layers.php" onsubmit="return confirm('Simpan perubahan urutan?')">
        <?php csrf_field(); ?>
        <input type="hidden" name="op" value="reorder">
        <input type="hidden" name="project_id" value="<?= (int)$projectId ?>">
        <button class="btn btn-sm btn-success">Simpan Urutan</button>
      </form>
      <?php endif; ?>
    </div>
    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th style="width:80px">Urut</th>
              <th>Nama</th>
              <th style="width:220px">Geom</th>
              <th style="width:120px">Visibilitas</th>
              <th style="width:220px">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$layers): ?>
              <tr><td colspan="5" class="text-center text-muted py-4">Belum ada layer.</td></tr>
            <?php else: foreach ($layers as $ly): ?>
              <tr>
                <td>
                  <form method="post" action="/user/pekerjaan/actions/layers.php" class="d-flex gap-2 align-items-center">
                    <?php csrf_field(); ?>
                    <input type="hidden" name="op" value="reorder">
                    <input type="hidden" name="project_id" value="<?= (int)$projectId ?>">
                    <input type="number" class="form-control form-control-sm order-input"
                           name="order[<?= (int)$ly['id'] ?>]" value="<?= (int)$ly['order_index'] ?>">
                    <button class="btn btn-sm btn-outline-secondary">OK</button>
                  </form>
                </td>
                <td>
                  <form method="post" action="/user/pekerjaan/actions/layers.php" class="d-flex gap-2">
                    <?php csrf_field(); ?>
                    <input type="hidden" name="op" value="update">
                    <input type="hidden" name="project_id" value="<?= (int)$projectId ?>">
                    <input type="hidden" name="layer_id" value="<?= (int)$ly['id'] ?>">
                    <input class="form-control form-control-sm" name="name" value="<?= e((string)$ly['name']) ?>" maxlength="190" required>
                    <div class="wrap-actions">
                      <button class="btn btn-sm btn-primary">Simpan</button>
                    </div>
                  </form>
                </td>
                <td>
                  <span class="badge text-bg-light badge-geom"><?= e((string)$ly['geom_type']) ?></span>
                  <a class="btn btn-link btn-sm" href="/user/pekerjaan/actions/fields.php?layer_id=<?= (int)$ly['id'] ?>">Schema</a>
                  <a class="btn btn-link btn-sm" href="/user/pekerjaan/actions/features.php?layer_id=<?= (int)$ly['id'] ?>">Fitur</a>
                </td>
                <td>
                  <form method="post" action="/user/pekerjaan/actions/layers.php">
                    <?php csrf_field(); ?>
                    <input type="hidden" name="op" value="update">
                    <input type="hidden" name="project_id" value="<?= (int)$projectId ?>">
                    <input type="hidden" name="layer_id" value="<?= (int)$ly['id'] ?>">
                    <div class="form-check form-switch">
                      <input class="form-check-input" type="checkbox" name="visible" id="v<?= (int)$ly['id'] ?>" <?= ((int)$ly['visible']===1)?'checked':'' ?> onchange="this.form.submit()">
                      <label class="form-check-label" for="v<?= (int)$ly['id'] ?>">Visible</label>
                    </div>
                  </form>
                </td>
                <td class="wrap-actions">
                  <form method="post" action="/user/pekerjaan/actions/layers.php" onsubmit="return confirm('Hapus layer ini beserta data di dalamnya?')">
                    <?php csrf_field(); ?>
                    <input type="hidden" name="op" value="delete">
                    <input type="hidden" name="project_id" value="<?= (int)$projectId ?>">
                    <input type="hidden" name="layer_id" value="<?= (int)$ly['id'] ?>">
                    <button class="btn btn-sm btn-outline-danger">Hapus</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
    <div class="card-footer small text-muted">
      Gunakan kolom <em>Urut</em> untuk mengatur posisi layer (angka kecil tampil di atas).
    </div>
  </div>
</main>
</body>
</html>
