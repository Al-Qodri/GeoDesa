<?php
declare(strict_types=1);

/**
 * User > Pekerjaan > index.php
 * - Daftar proyek milik user
 * - Buat proyek baru
 * - Hapus proyek (cascade sederhana)
 *
 * SOP:
 * - GET only for render; header('Cache-Control: no-store')
 * - POST handlers in this file: csrf_validate_or_die() PALING AWAL
 * - Guard ROLE_USER via user/includes/auth.php
 * - Cek kepemilikan proyek sebelum aksi
 */

require_once __DIR__ . '/../../includes/csrf.php'; // session + csrf_token()

/* ===========================
   Utilities
   =========================== */
function flash_redirect(string $msg, string $to): void {
  if (session_status() !== PHP_SESSION_ACTIVE) session_start();
  $_SESSION['flash'] = $msg;
  header('Location: ' . $to); exit;
}
function e($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/* ===========================
   POST (handlers) — WAJIB CSRF
   =========================== */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
  csrf_validate_or_die(); // 🔐 PALING AWAL

  require_once __DIR__ . '/../../includes/config.php';
  require_once __DIR__ . '/../../includes/constants.php';
  require_once __DIR__ . '/../includes/auth.php'; // guard ROLE_USER

  if (!($conn instanceof PDO)) {
    flash_redirect('Database belum siap.', '/user/pekerjaan/index.php');
  }

  // bootstrap minimal tables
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

  $userId  = (int)($_SESSION['user_id'] ?? 0);
  $op      = (string)($_POST['op'] ?? '');

  try {
    switch ($op) {
      case 'create': {
        $name = trim((string)($_POST['name'] ?? ''));
        $desc = trim((string)($_POST['description'] ?? ''));
        if ($name === '') throw new RuntimeException('Nama proyek wajib diisi.');

        $st = $conn->prepare("INSERT INTO projects (owner_id, name, description, status) VALUES (?, ?, ?, 'draft')");
        $st->execute([$userId, $name, ($desc!=='' ? $desc : null)]);
        $pid = (int)$conn->lastInsertId();

        flash_redirect('Proyek dibuat.', '/user/pekerjaan/detail.php?id='.$pid);
      }

      case 'rename': {
        $pid  = (int)($_POST['project_id'] ?? 0);
        $name = trim((string)($_POST['name'] ?? ''));
        if ($pid<=0 || $name==='') throw new RuntimeException('Parameter tidak valid.');
        $st = $conn->prepare("UPDATE projects SET name=?, updated_at=CURRENT_TIMESTAMP WHERE id=? AND owner_id=?");
        $st->execute([$name, $pid, $userId]);
        flash_redirect('Nama proyek diperbarui.', '/user/pekerjaan/index.php');
      }

      case 'delete': {
        $pid = (int)($_POST['project_id'] ?? 0);
        if ($pid <= 0) throw new RuntimeException('Parameter tidak valid.');

        // pastikan milik user
        $st = $conn->prepare("SELECT id FROM projects WHERE id=? AND owner_id=? LIMIT 1");
        $st->execute([$pid, $userId]);
        if (!$st->fetch()) throw new RuntimeException('Proyek tidak ditemukan / bukan milik Anda.');

        // hapus berantai
        $conn->beginTransaction();
        // kumpulkan layer
        $st = $conn->prepare("SELECT id FROM layers WHERE project_id=?");
        $st->execute([$pid]);
        $lids = $st->fetchAll(PDO::FETCH_COLUMN, 0) ?: [];
        if ($lids) {
          $in = implode(',', array_fill(0, count($lids), '?'));
          // hapus features
          $st = $conn->prepare("DELETE FROM features WHERE layer_id IN ($in)");
          $st->execute($lids);
          // hapus layer_fields
          $st = $conn->prepare("DELETE FROM layer_fields WHERE layer_id IN ($in)");
          $st->execute($lids);
        }
        // hapus layers
        $st = $conn->prepare("DELETE FROM layers WHERE project_id=?");
        $st->execute([$pid]);
        // hapus project
        $st = $conn->prepare("DELETE FROM projects WHERE id=? AND owner_id=? LIMIT 1");
        $st->execute([$pid, $userId]);
        $conn->commit();

        flash_redirect('Proyek dihapus.', '/user/pekerjaan/index.php');
      }

      default:
        throw new RuntimeException('Aksi tidak dikenali.');
    }
  } catch (Throwable $e) {
    if ($conn instanceof PDO && $conn->inTransaction()) { $conn->rollBack(); }
    error_log('[projects.post] '.$e->getMessage());
    flash_redirect('Gagal memproses: '.$e->getMessage(), '/user/pekerjaan/index.php');
  }
  exit;
}

/* ===========================
   GET (render list + create)
   =========================== */
header('Cache-Control: no-store');

require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/constants.php';
require_once __DIR__ . '/../includes/auth.php';       // guard ROLE_USER
require_once __DIR__ . '/../../includes/helpers.php'; // e()

if (!($conn instanceof PDO)) { http_response_code(500); exit('Database belum siap.'); }

// pastikan tabel projects ada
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

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$flash  = $_SESSION['flash'] ?? null; unset($_SESSION['flash']);
$userId = (int)($_SESSION['user_id'] ?? 0);

// ambil daftar proyek milik user + ringkasan (jumlah layer & fitur)
$sql = "
SELECT
  p.id, p.name, p.description, p.status, p.created_at, p.updated_at,
  (SELECT COUNT(*) FROM layers l WHERE l.project_id = p.id) AS layers_count,
  (SELECT COUNT(*) FROM features f JOIN layers l2 ON l2.id=f.layer_id WHERE l2.project_id = p.id) AS features_count
FROM projects p
WHERE p.owner_id = ?
ORDER BY p.updated_at DESC, p.id DESC
";
$st = $conn->prepare($sql);
$st->execute([$userId]);
$rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Proyek Peta Saya | citradesa</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    body{background:#f6f7fb}
    .container-narrow{max-width:1100px}
    .card-proj{transition:.15s transform ease}
    .card-proj:hover{transform: translateY(-2px)}
    .code{font-family: ui-monospace,SFMono-Regular,Menlo,Consolas,monospace}
  </style>
</head>
<body>
<nav class="navbar navbar-expand-lg bg-white border-bottom">
  <div class="container container-narrow">
    <a class="navbar-brand" href="/user/dashboard.php">citradesa</a>
    <div class="ms-auto d-flex gap-2">
      <a class="btn btn-outline-secondary btn-sm" href="/user/logout.php">Keluar</a>
    </div>
  </div>
</nav>

<main class="container container-narrow my-4">
  <div class="d-flex align-items-center justify-content-between mb-3">
    <div>
      <h1 class="h5 mb-0">Proyek Peta Saya</h1>
      <div class="text-muted small">Kelola proyek, buka editor peta, dan lanjutkan pekerjaan Anda.</div>
    </div>
  </div>

  <?php if ($flash): ?>
    <div class="alert alert-info"><?= e((string)$flash) ?></div>
  <?php endif; ?>

  <!-- Buat Proyek Baru -->
  <div class="card mb-3">
    <div class="card-header">Buat Proyek Baru</div>
    <div class="card-body">
      <form method="post" action="/user/pekerjaan/index.php" class="row g-2">
        <?php csrf_field(); ?>
        <input type="hidden" name="op" value="create">
        <div class="col-md-6">
          <label class="form-label">Nama Proyek <span class="text-danger">*</span></label>
          <input class="form-control" name="name" maxlength="190" required placeholder="contoh: Pemetaan Desa Cihideng Wetan 2025">
        </div>
        <div class="col-md-6">
          <label class="form-label">Keterangan</label>
          <input class="form-control" name="description" maxlength="255" placeholder="opsional">
        </div>
        <div class="col-12">
          <button class="btn btn-primary">Buat & Buka Editor</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Daftar Proyek -->
  <div class="row g-3">
    <?php if (!$rows): ?>
      <div class="col-12">
        <div class="alert alert-warning mb-0">Belum ada proyek. Buat proyek baru di atas untuk mulai bekerja.</div>
      </div>
    <?php else: foreach ($rows as $p): ?>
      <div class="col-md-6">
        <div class="card card-proj h-100">
          <div class="card-body">
            <div class="d-flex justify-content-between">
              <h2 class="h6 mb-0"><?= e((string)$p['name']) ?></h2>
              <span class="badge text-bg-light"><?= e((string)$p['status']) ?></span>
            </div>
            <?php if (!empty($p['description'])): ?>
              <div class="text-muted small mt-1"><?= e((string)$p['description']) ?></div>
            <?php endif; ?>

            <div class="small text-muted mt-2">
              Layer: <strong><?= (int)$p['layers_count'] ?></strong> · Fitur: <strong><?= (int)$p['features_count'] ?></strong><br>
              Dibuat: <?= e((string)$p['created_at']) ?> · Diubah: <?= e((string)($p['updated_at'] ?? '—')) ?>
            </div>
          </div>
          <div class="card-footer d-flex gap-2">
            <a class="btn btn-sm btn-primary" href="/user/pekerjaan/detail.php?id=<?= (int)$p['id'] ?>">Buka Editor</a>
            <a class="btn btn-sm btn-outline-secondary" href="/user/pekerjaan/actions/layers.php?project_id=<?= (int)$p['id'] ?>">Kelola Layer</a>
            <form method="post" action="/user/pekerjaan/index.php" class="ms-auto" onsubmit="return confirm('Hapus proyek ini beserta semua datanya?')">
              <?php csrf_field(); ?>
              <input type="hidden" name="op" value="delete">
              <input type="hidden" name="project_id" value="<?= (int)$p['id'] ?>">
              <button class="btn btn-sm btn-outline-danger">Hapus</button>
            </form>
          </div>
        </div>
      </div>
    <?php endforeach; endif; ?>
  </div>
</main>
</body>
</html>
