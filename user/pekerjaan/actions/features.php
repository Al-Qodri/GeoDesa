<?php
declare(strict_types=1);

/**
 * User > Pekerjaan > Actions > features.php
 *
 * Fitur:
 * - List fitur per layer (paging sederhana)
 * - Tambah fitur: geometry (GeoJSON Geometry) + atribut mengikuti schema layer_fields
 * - Edit fitur
 * - Hapus fitur
 *
 * Catatan:
 * - Geometry harus GeoJSON Geometry object { "type": "...", "coordinates": [...] }
 * - Tipe geometri harus kompatibel dg geom_type layer (Point/LineString/Polygon family)
 * - Atribut disimpan di kolom JSON "properties" mengikuti schema layer_fields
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
    PRIMARY KEY (id),
    UNIQUE KEY uq_layer_name (layer_id, name),
    KEY idx_layer (layer_id)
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

function base_geom(string $t): string {
  if (str_contains($t, 'Point')) return 'Point';
  if (str_contains($t, 'LineString')) return 'LineString';
  return 'Polygon';
}

function cast_props_for_schema(array $schema, array $props_in): array {
  $out = [];
  foreach ($schema as $f) {
    $name = (string)$f['name'];
    $type = (string)$f['type'];
    $req  = (int)$f['required'] === 1;
    $val  = $props_in[$name] ?? null;

    switch ($type) {
      case 'number':
        if ($val === '' || $val === null) { if ($req) throw new RuntimeException("Field '{$name}' wajib."); $out[$name] = null; break; }
        if (!is_numeric($val)) throw new RuntimeException("Field '{$name}' harus angka.");
        $out[$name] = (float)$val;
        break;
      case 'bool':
        $v = strtolower((string)$val);
        if ($v === '' && !$req) { $out[$name] = false; break; }
        $out[$name] = in_array($v, ['1','on','true','yes','y','t'], true);
        break;
      case 'date':
        $v = trim((string)($val ?? ''));
        if ($v === '') { if ($req) throw new RuntimeException("Field '{$name}' wajib."); $out[$name] = null; break; }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) throw new RuntimeException("Field '{$name}' harus format YYYY-MM-DD.");
        $out[$name] = $v;
        break;
      case 'enum':
        $v = trim((string)($val ?? ''));
        if ($v === '') { if ($req) throw new RuntimeException("Field '{$name}' wajib."); $out[$name] = null; break; }
        $opts = [];
        if (!empty($f['enum_values'])) {
          $arr = json_decode((string)$f['enum_values'], true);
          if (is_array($arr)) $opts = $arr;
        }
        if ($opts && !in_array($v, $opts, true)) throw new RuntimeException("Field '{$name}' harus salah satu enum.");
        $out[$name] = $v;
        break;
      case 'string':
      default:
        $v = trim((string)($val ?? ''));
        if ($v === '' && $req) throw new RuntimeException("Field '{$name}' wajib.");
        $out[$name] = ($v === '' ? null : $v);
    }
  }
  return $out;
}

function render_field_input(array $f, mixed $value=null): string {
  $name = e((string)$f['name']);
  $type = (string)$f['type'];
  $req  = ((int)$f['required']===1) ? 'required' : '';
  $val  = $value ?? ($f['default_value'] ?? '');

  switch ($type) {
    case 'number':
      return '<input class="form-control" type="number" step="any" name="prop['.$name.']" value="'.e((string)$val).'" '.$req.'>';
    case 'date':
      return '<input class="form-control" type="date" name="prop['.$name.']" value="'.e((string)$val).'" '.$req.'>';
    case 'bool':
      $checked = ($val===true || $val==='1' || $val==='on' || $val==='true') ? 'checked' : '';
      return '<div class="form-check"><input class="form-check-input" type="checkbox" name="prop['.$name.']" '.$checked.' id="b_'.$name.'"><label class="form-check-label" for="b_'.$name.'">Ya</label></div>';
    case 'enum':
      $opts = [];
      if (!empty($f['enum_values'])) {
        $arr = json_decode((string)$f['enum_values'], true);
        if (is_array($arr)) $opts = $arr;
      }
      $html = '<select class="form-select" name="prop['.$name.']" '.$req.'><option value="">— pilih —</option>';
      foreach ($opts as $o) {
        $sel = ((string)$o === (string)$val)?'selected':'';
        $html .= '<option value="'.e((string)$o).'" '.$sel.'>'.e((string)$o).'</option>';
      }
      $html .= '</select>';
      return $html;
    case 'string':
    default:
      return '<input class="form-control" name="prop['.$name.']" value="'.e((string)$val).'" '.$req.'>';
  }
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

  $userId  = (int)($_SESSION['user_id'] ?? 0);
  $op      = (string)($_POST['op'] ?? '');
  $layerId = (int)($_POST['layer_id'] ?? 0);

  // Ambil layer + project → cek kepemilikan
  $st = $conn->prepare("SELECT l.id, l.name, l.geom_type, l.project_id, p.owner_id, p.name AS project_name
                        FROM layers l JOIN projects p ON p.id = l.project_id
                        WHERE l.id=? LIMIT 1");
  $st->execute([$layerId]);
  $layer = $st->fetch(PDO::FETCH_ASSOC);
  if (!$layer || $userId <= 0 || (int)$layer['owner_id'] !== $userId) {
    flash_redirect('Layer tidak ditemukan / bukan milik Anda.', '/user/pekerjaan/index.php');
  }

  // Ambil schema field
  $st = $conn->prepare("SELECT name, type, required, default_value, enum_values, order_index
                        FROM layer_fields WHERE layer_id=? ORDER BY order_index ASC, id ASC");
  $st->execute([$layerId]);
  $schema = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

  $redirectList = '/user/pekerjaan/actions/features.php?layer_id='.(int)$layerId;

  try {
    switch ($op) {
      case 'create': {
        // geometry JSON (GeoJSON Geometry)
        $geomTxt = (string)($_POST['geometry'] ?? '');
        if ($geomTxt === '') throw new RuntimeException('Geometry belum diisi.');
        $geom = json_decode($geomTxt, true, 0, JSON_THROW_ON_ERROR);
        if (!is_array($geom) || !isset($geom['type'], $geom['coordinates'])) {
          throw new RuntimeException('Geometry harus GeoJSON Geometry object.');
        }
        $exp = base_geom((string)$layer['geom_type']);
        $got = base_geom((string)$geom['type']);
        if ($exp !== $got) throw new RuntimeException("Tipe geometri tidak cocok. Layer: {$exp}, Geometry: {$got}.");

        // properties
        $propsIn = isset($_POST['prop']) && is_array($_POST['prop']) ? $_POST['prop'] : [];
        $props   = cast_props_for_schema($schema, $propsIn);

        $st = $conn->prepare("INSERT INTO features (layer_id, properties, geom_json, created_by) VALUES (?,?,?,?)");
        $st->execute([
          $layerId,
          ($props ? json_encode($props, JSON_UNESCAPED_UNICODE) : null),
          json_encode($geom, JSON_UNESCAPED_UNICODE),
          $userId
        ]);

        flash_redirect('Fitur ditambahkan.', $redirectList);
      }

      case 'update': {
        $fid = (int)($_POST['feature_id'] ?? 0);
        if ($fid <= 0) throw new RuntimeException('Parameter feature tidak valid.');

        // pastikan milik layer ini
        $st = $conn->prepare("SELECT id FROM features WHERE id=? AND layer_id=? LIMIT 1");
        $st->execute([$fid, $layerId]);
        if (!$st->fetch()) throw new RuntimeException('Fitur tidak ditemukan.');

        $geomTxt = (string)($_POST['geometry'] ?? '');
        if ($geomTxt === '') throw new RuntimeException('Geometry belum diisi.');
        $geom = json_decode($geomTxt, true, 0, JSON_THROW_ON_ERROR);
        if (!is_array($geom) || !isset($geom['type'], $geom['coordinates'])) {
          throw new RuntimeException('Geometry harus GeoJSON Geometry object.');
        }
        $exp = base_geom((string)$layer['geom_type']);
        $got = base_geom((string)$geom['type']);
        if ($exp !== $got) throw new RuntimeException("Tipe geometri tidak cocok. Layer: {$exp}, Geometry: {$got}.");

        $propsIn = isset($_POST['prop']) && is_array($_POST['prop']) ? $_POST['prop'] : [];
        $props   = cast_props_for_schema($schema, $propsIn);

        $st = $conn->prepare("UPDATE features SET properties=?, geom_json=?, updated_by=?, updated_at=CURRENT_TIMESTAMP WHERE id=? AND layer_id=?");
        $st->execute([
          ($props ? json_encode($props, JSON_UNESCAPED_UNICODE) : null),
          json_encode($geom, JSON_UNESCAPED_UNICODE),
          $userId,
          $fid,
          $layerId
        ]);

        flash_redirect('Fitur diperbarui.', $redirectList);
      }

      case 'delete': {
        $fid = (int)($_POST['feature_id'] ?? 0);
        if ($fid <= 0) throw new RuntimeException('Parameter feature tidak valid.');
        $st = $conn->prepare("DELETE FROM features WHERE id=? AND layer_id=? LIMIT 1");
        $st->execute([$fid, $layerId]);
        flash_redirect('Fitur dihapus.', $redirectList);
      }

      default:
        throw new RuntimeException('Aksi tidak dikenali.');
    }
  } catch (Throwable $e) {
    error_log('[features.post] '.$e->getMessage());
    flash_redirect('Gagal memproses: '.$e->getMessage(), $redirectList);
  }
  exit;
}

/* ===========================
   GET (list atau edit)
   =========================== */
header('Cache-Control: no-store');

require_once __DIR__ . '/../../../includes/config.php';
require_once __DIR__ . '/../../../includes/constants.php';
require_once __DIR__ . '/../../includes/auth.php';       // guard ROLE_USER
require_once __DIR__ . '/../../../includes/helpers.php'; // e()

if (!($conn instanceof PDO)) { http_response_code(500); exit('Database belum siap.'); }
ensure_tables($conn);

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$flash   = $_SESSION['flash'] ?? null; unset($_SESSION['flash']);

$userId  = (int)($_SESSION['user_id'] ?? 0);
$layerId = (int)($_GET['layer_id'] ?? 0);
$fidEdit = (int)($_GET['feature_id'] ?? 0);
$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 50;

if ($userId <= 0 || $layerId <= 0) { header('Location: /user/pekerjaan/index.php'); exit; }

// Ambil layer + project (cek kepemilikan)
$st = $conn->prepare("SELECT l.id, l.name, l.geom_type, l.project_id, p.owner_id, p.name AS project_name
                      FROM layers l JOIN projects p ON p.id = l.project_id
                      WHERE l.id=? LIMIT 1");
$st->execute([$layerId]);
$layer = $st->fetch(PDO::FETCH_ASSOC);
if (!$layer || (int)$layer['owner_id'] !== $userId) { header('Location: /user/pekerjaan/index.php'); exit; }
$projectId = (int)$layer['project_id'];

// Schema
$st = $conn->prepare("SELECT name, type, required, default_value, enum_values, order_index
                      FROM layer_fields WHERE layer_id=? ORDER BY order_index ASC, id ASC");
$st->execute([$layerId]);
$schema = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

// Jika edit satu fitur
$editing = null;
if ($fidEdit > 0) {
  $st = $conn->prepare("SELECT id, properties, geom_json, created_at, updated_at FROM features WHERE id=? AND layer_id=? LIMIT 1");
  $st->execute([$fidEdit, $layerId]);
  $editing = $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

// List fitur (paging)
$cnt = (int)$conn->query("SELECT COUNT(*) FROM features WHERE layer_id=".(int)$layerId)->fetchColumn();
$pages = max(1, (int)ceil($cnt / $perPage));
$offset = ($page - 1) * $perPage;

$st = $conn->prepare("SELECT id, properties, geom_json, created_at, updated_at
                      FROM features WHERE layer_id=? ORDER BY id DESC LIMIT ? OFFSET ?");
$st->bindValue(1, $layerId, PDO::PARAM_INT);
$st->bindValue(2, $perPage, PDO::PARAM_INT);
$st->bindValue(3, $offset, PDO::PARAM_INT);
$st->execute();
$rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

// helper ringkas properti untuk tabel
function summarize_props(?string $json): string {
  if (!$json) return '—';
  $arr = json_decode($json, true);
  if (!is_array($arr) || !$arr) return '—';
  $pairs = [];
  $i=0;
  foreach ($arr as $k=>$v) {
    if ($i>=4) { $pairs[]='…'; break; }
    if (is_bool($v)) $v = $v ? 'true':'false';
    elseif (is_array($v)) $v = json_encode($v, JSON_UNESCAPED_UNICODE);
    $pairs[] = e((string)$k).': '.e((string)$v);
    $i++;
  }
  return implode(', ', $pairs);
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Kelola Fitur — Layer <?= e((string)$layer['name']) ?> | citradesa</title>

  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    body{background:#f6f7fb}
    .container-narrow{max-width:1100px}
    .code{font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace;}
    textarea.code{min-height:120px}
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
      <h1 class="h5 mb-0">Kelola Fitur — Layer: <strong><?= e((string)$layer['name']) ?></strong></h1>
      <div class="text-muted small">Proyek: <?= e((string)$layer['project_name']) ?> · Geom: <span class="code"><?= e((string)$layer['geom_type']) ?></span></div>
    </div>
    <div class="d-flex gap-2">
      <a class="btn btn-outline-secondary" href="/user/pekerjaan/actions/layers.php?project_id=<?= (int)$projectId ?>">Kembali ke Layer</a>
      <a class="btn btn-outline-secondary" href="/user/pekerjaan/actions/fields.php?layer_id=<?= (int)$layerId ?>">Schema Field</a>
    </div>
  </div>

  <?php if ($flash): ?>
    <div class="alert alert-info"><?= e((string)$flash) ?></div>
  <?php endif; ?>

  <!-- FORM: Tambah / Edit -->
  <div class="card mb-3">
    <div class="card-header"><?= $editing ? 'Edit Fitur #'.(int)$editing['id'] : 'Tambah Fitur Baru' ?></div>
    <div class="card-body">
      <form method="post" action="/user/pekerjaan/actions/features.php" class="row g-3">
        <?php csrf_field(); ?>
        <input type="hidden" name="op" value="<?= $editing ? 'update' : 'create' ?>">
        <input type="hidden" name="layer_id" value="<?= (int)$layerId ?>">
        <?php if ($editing): ?>
          <input type="hidden" name="feature_id" value="<?= (int)$editing['id'] ?>">
        <?php endif; ?>

        <div class="col-12">
          <label class="form-label">Geometry (GeoJSON Geometry)</label>
          <textarea class="form-control code" name="geometry" required placeholder='{"type":"Polygon","coordinates":[[[106.0,-6.0],[106.1,-6.0],[106.1,-6.1],[106.0,-6.1],[106.0,-6.0]]]}'><?php
            echo e($editing ? (string)$editing['geom_json'] : '');
          ?></textarea>
          <div class="form-text">Isi dengan GeoJSON Geometry object (bukan FeatureCollection). Tipe harus cocok: <span class="code"><?= e(base_geom((string)$layer['geom_type'])) ?></span>.</div>
        </div>

        <?php if ($schema): ?>
          <div class="col-12">
            <div class="row g-3">
              <?php
                $props = [];
                if ($editing && $editing['properties']) {
                  $tmp = json_decode((string)$editing['properties'], true);
                  if (is_array($tmp)) $props = $tmp;
                }
                foreach ($schema as $f):
                  $fname = (string)$f['name'];
                  $val   = $props[$fname] ?? null;
              ?>
              <div class="col-md-4">
                <label class="form-label"><?= e($fname) ?> <?php if ((int)$f['required']===1): ?><span class="text-danger">*</span><?php endif; ?></label>
                <?= render_field_input($f, $val) ?>
                <div class="form-text"><?= e((string)$f['type']) ?></div>
              </div>
              <?php endforeach; ?>
            </div>
          </div>
        <?php else: ?>
          <div class="col-12">
            <div class="alert alert-warning mb-0">Layer ini belum memiliki schema field. Tambahkan di menu <em>Schema Field</em> bila perlu.</div>
          </div>
        <?php endif; ?>

        <div class="col-12">
          <button class="btn btn-primary"><?= $editing ? 'Simpan Perubahan' : 'Tambah Fitur' ?></button>
          <?php if ($editing): ?>
            <a class="btn btn-outline-secondary" href="/user/pekerjaan/actions/features.php?layer_id=<?= (int)$layerId ?>">Batal</a>
          <?php endif; ?>
        </div>
      </form>
    </div>
  </div>

  <!-- Tabel Fitur -->
  <div class="card">
    <div class="card-header">Daftar Fitur (<?= (int)$cnt ?> total)</div>
    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th style="width:90px">ID</th>
              <th>Properti (ringkas)</th>
              <th style="width:220px">Waktu</th>
              <th style="width:180px">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$rows): ?>
              <tr><td colspan="4" class="text-center text-muted py-4">Belum ada fitur.</td></tr>
            <?php else: foreach ($rows as $r): ?>
              <tr>
                <td class="code">#<?= (int)$r['id'] ?></td>
                <td><?= summarize_props((string)$r['properties']) ?></td>
                <td class="small">
                  Dibuat: <?= e((string)$r['created_at']) ?><br>
                  Diubah: <?= e((string)($r['updated_at'] ?? '—')) ?>
                </td>
                <td class="d-flex gap-2">
                  <a class="btn btn-sm btn-outline-primary" href="/user/pekerjaan/actions/features.php?layer_id=<?= (int)$layerId ?>&feature_id=<?= (int)$r['id'] ?>">Edit</a>
                  <form method="post" action="/user/pekerjaan/actions/features.php" onsubmit="return confirm('Hapus fitur #<?= (int)$r['id'] ?>?')">
                    <?php csrf_field(); ?>
                    <input type="hidden" name="op" value="delete">
                    <input type="hidden" name="layer_id" value="<?= (int)$layerId ?>">
                    <input type="hidden" name="feature_id" value="<?= (int)$r['id'] ?>">
                    <button class="btn btn-sm btn-outline-danger">Hapus</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php if ($pages > 1): ?>
    <div class="card-footer d-flex justify-content-between align-items-center">
      <div class="small text-muted">Halaman <?= (int)$page ?> dari <?= (int)$pages ?></div>
      <div class="btn-group">
        <?php if ($page>1): ?>
          <a class="btn btn-sm btn-outline-secondary" href="/user/pekerjaan/actions/features.php?layer_id=<?= (int)$layerId ?>&page=<?= (int)($page-1) ?>">« Prev</a>
        <?php endif; ?>
        <?php if ($page<$pages): ?>
          <a class="btn btn-sm btn-outline-secondary" href="/user/pekerjaan/actions/features.php?layer_id=<?= (int)$layerId ?>&page=<?= (int)($page+1) ?>">Next »</a>
        <?php endif; ?>
      </div>
    </div>
    <?php endif; ?>
  </div>
</main>
</body>
</html>
