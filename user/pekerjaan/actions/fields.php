<?php
declare(strict_types=1);

/**
 * User > Pekerjaan > Actions > fields.php
 *
 * Fitur:
 * - List semua field (schema) pada 1 layer milik user
 * - Tambah field: name, type (string|number|date|enum|bool), required, default_value, enum_values
 * - Ubah field (per baris)
 * - Hapus field
 * - Pengurutan (order_index) massal
 *
 * Catatan:
 * - Validasi nama field: /^[A-Za-z_][A-Za-z0-9_]{1,119}$/ (maks 120 char, huruf/angka/underscore, diawali huruf/underscore)
 * - enum_values diinput dengan koma/line-break → disimpan JSON array unik & trim
 * - Unik per layer: (layer_id, name) (lihat constraint uq_layer_name)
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
}

function parse_enum_values(string $text): array {
  // split by comma or newline → trim → unique → buang kosong
  $text = str_replace(["\r\n","\r"], "\n", $text);
  $parts = preg_split('/[,\n]+/', $text) ?: [];
  $out = [];
  foreach ($parts as $p) {
    $v = trim($p);
    if ($v !== '' && !in_array($v, $out, true)) $out[] = $v;
  }
  return $out;
}

function validate_field_name(string $name): void {
  if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]{1,119}$/', $name)) {
    throw new RuntimeException('Nama field hanya boleh huruf/angka/underscore, diawali huruf/underscore, min 2, maks 120 karakter.');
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
  $layerId = (int)($_POST['layer_id'] ?? 0);
  $op      = (string)($_POST['op'] ?? '');

  // Ambil layer + project owner → cek kepemilikan
  $st = $conn->prepare("SELECT l.id, l.name, l.project_id, p.owner_id, p.name AS project_name
                        FROM layers l JOIN projects p ON p.id = l.project_id
                        WHERE l.id=? LIMIT 1");
  $st->execute([$layerId]);
  $layer = $st->fetch(PDO::FETCH_ASSOC);
  if (!$layer || $userId <= 0 || (int)$layer['owner_id'] !== $userId) {
    flash_redirect('Layer tidak ditemukan / bukan milik Anda.', '/user/pekerjaan/index.php');
  }

  $redirect = '/user/pekerjaan/actions/fields.php?layer_id=' . (int)$layerId;

  try {
    switch ($op) {
      case 'create': {
        $name   = trim((string)($_POST['name'] ?? ''));
        $type   = (string)($_POST['type'] ?? 'string');
        $req    = isset($_POST['required']) ? 1 : 0;
        $def    = (string)($_POST['default_value'] ?? '');
        $enTxt  = (string)($_POST['enum_values'] ?? '');

        validate_field_name($name);
        $allowed = ['string','number','date','enum','bool'];
        if (!in_array($type, $allowed, true)) $type = 'string';

        $enum = null;
        if ($type === 'enum') {
          $arr = parse_enum_values($enTxt);
          if (!$arr) throw new RuntimeException('Enum values wajib diisi untuk tipe enum.');
          $enum = json_encode($arr, JSON_UNESCAPED_UNICODE);
        }

        // order_index = max+1
        $max = (int)$conn->query("SELECT COALESCE(MAX(order_index), -1) FROM layer_fields WHERE layer_id=".(int)$layerId)->fetchColumn();
        $ord = $max + 1;

        $st = $conn->prepare("INSERT INTO layer_fields (layer_id, name, type, required, default_value, enum_values, order_index)
                              VALUES (?, ?, ?, ?, ?, ?, ?)");
        $st->execute([$layerId, $name, $type, $req, ($def !== '' ? $def : null), $enum, $ord]);

        flash_redirect('Field ditambahkan.', $redirect);
      }

      case 'update': {
        $fieldId = (int)($_POST['field_id'] ?? 0);
        if ($fieldId <= 0) throw new RuntimeException('Parameter field tidak valid.');

        $name   = trim((string)($_POST['name'] ?? ''));
        $type   = (string)($_POST['type'] ?? 'string');
        $req    = isset($_POST['required']) ? 1 : 0;
        $def    = (string)($_POST['default_value'] ?? '');
        $enTxt  = (string)($_POST['enum_values'] ?? '');

        validate_field_name($name);
        $allowed = ['string','number','date','enum','bool'];
        if (!in_array($type, $allowed, true)) $type = 'string';

        $enum = null;
        if ($type === 'enum') {
          $arr = parse_enum_values($enTxt);
          if (!$arr) throw new RuntimeException('Enum values wajib diisi untuk tipe enum.');
          $enum = json_encode($arr, JSON_UNESCAPED_UNICODE);
        }

        // Cek eksistensi field dan unik nama (kecuali diri sendiri)
        $st = $conn->prepare("SELECT id FROM layer_fields WHERE id=? AND layer_id=? LIMIT 1");
        $st->execute([$fieldId, $layerId]);
        if (!$st->fetch()) throw new RuntimeException('Field tidak ditemukan.');

        $st = $conn->prepare("SELECT COUNT(*) FROM layer_fields WHERE layer_id=? AND name=? AND id<>?");
        $st->execute([$layerId, $name, $fieldId]);
        if ((int)$st->fetchColumn() > 0) throw new RuntimeException('Nama field sudah digunakan di layer ini.');

        $st = $conn->prepare("UPDATE layer_fields
                              SET name=?, type=?, required=?, default_value=?, enum_values=?, updated_at=CURRENT_TIMESTAMP
                              WHERE id=? AND layer_id=?");
        $st->execute([$name, $type, $req, ($def !== '' ? $def : null), $enum, $fieldId, $layerId]);

        flash_redirect('Field diperbarui.', $redirect);
      }

      case 'reorder': {
        // order[field_id] = index
        $orders = $_POST['order'] ?? [];
        if (!is_array($orders)) $orders = [];
        $conn->beginTransaction();
        $st = $conn->prepare("UPDATE layer_fields SET order_index=? WHERE id=? AND layer_id=?");
        foreach ($orders as $fid => $idx) {
          $fid = (int)$fid; $idx = (int)$idx;
          if ($fid <= 0) continue;
          $st->execute([$idx, $fid, $layerId]);
        }
        $conn->commit();
        flash_redirect('Urutan field disimpan.', $redirect);
      }

      case 'delete': {
        $fieldId = (int)($_POST['field_id'] ?? 0);
        if ($fieldId <= 0) throw new RuntimeException('Parameter field tidak valid.');

        $st = $conn->prepare("DELETE FROM layer_fields WHERE id=? AND layer_id=? LIMIT 1");
        $st->execute([$fieldId, $layerId]);

        flash_redirect('Field dihapus.', $redirect);
      }

      default:
        throw new RuntimeException('Aksi tidak dikenali.');
    }
  } catch (PDOException $e) {
    // 23000: integrity constraint (duplikat nama, dll)
    if ((string)$e->getCode() === '23000') {
      flash_redirect('Gagal: kemungkinan nama field sudah ada.', $redirect);
    }
    error_log('[fields.post][pdo] '.$e->getMessage());
    flash_redirect('Gagal DB: '.$e->getMessage(), $redirect);
  } catch (Throwable $e) {
    error_log('[fields.post] '.$e->getMessage());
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
$flash   = $_SESSION['flash'] ?? null; unset($_SESSION['flash']);

$userId  = (int)($_SESSION['user_id'] ?? 0);
$layerId = (int)($_GET['layer_id'] ?? 0);
if ($userId <= 0 || $layerId <= 0) { header('Location: /user/pekerjaan/index.php'); exit; }

// Ambil layer + project (cek kepemilikan)
$st = $conn->prepare("SELECT l.id, l.name, l.project_id, p.owner_id, p.name AS project_name
                      FROM layers l JOIN projects p ON p.id = l.project_id
                      WHERE l.id=? LIMIT 1");
$st->execute([$layerId]);
$layer = $st->fetch(PDO::FETCH_ASSOC);
if (!$layer || (int)$layer['owner_id'] !== $userId) { header('Location: /user/pekerjaan/index.php'); exit; }
$projectId = (int)$layer['project_id'];

// Ambil fields
$st = $conn->prepare("SELECT id, name, type, required, default_value, enum_values, order_index, created_at, updated_at
                      FROM layer_fields WHERE layer_id=? ORDER BY order_index ASC, id ASC");
$st->execute([$layerId]);
$fields = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

$types = ['string','number','date','enum','bool'];
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Schema Field — Layer <?= e((string)$layer['name']) ?> | citradesa</title>

  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    body{background:#f6f7fb}
    .container-narrow{max-width:1100px}
    .order-input{width:80px}
    .code{font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace;}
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
      <h1 class="h5 mb-0">Schema Field — Layer: <strong><?= e((string)$layer['name']) ?></strong></h1>
      <div class="text-muted small">Proyek: <?= e((string)$layer['project_name']) ?></div>
    </div>
    <div class="d-flex gap-2">
      <a class="btn btn-outline-secondary" href="/user/pekerjaan/actions/layers.php?project_id=<?= (int)$projectId ?>">Kembali ke Layer</a>
      <a class="btn btn-outline-secondary" href="/user/pekerjaan/actions/features.php?layer_id=<?= (int)$layerId ?>">Kelola Fitur</a>
    </div>
  </div>

  <?php if ($flash): ?>
    <div class="alert alert-info"><?= e((string)$flash) ?></div>
  <?php endif; ?>

  <!-- Tambah Field -->
  <div class="card mb-3">
    <div class="card-header">Tambah Field</div>
    <div class="card-body">
      <form method="post" action="/user/pekerjaan/actions/fields.php" class="row g-2">
        <?php csrf_field(); ?>
        <input type="hidden" name="op" value="create">
        <input type="hidden" name="layer_id" value="<?= (int)$layerId ?>">

        <div class="col-md-3">
          <label class="form-label">Nama <span class="text-danger">*</span></label>
          <input class="form-control code" name="name" placeholder="contoh: nama_lahan" maxlength="120" required>
          <div class="form-text">Huruf/angka/underscore. Awali huruf/underscore.</div>
        </div>

        <div class="col-md-2">
          <label class="form-label">Tipe</label>
          <select class="form-select" name="type" id="typeCreate" onchange="toggleEnumCreate()">
            <?php foreach ($types as $t): ?>
              <option value="<?= e($t) ?>"><?= e($t) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="col-md-2 d-flex align-items-end">
          <div class="form-check">
            <input class="form-check-input" type="checkbox" name="required" id="reqCreate">
            <label class="form-check-label" for="reqCreate">Required</label>
          </div>
        </div>

        <div class="col-md-3">
          <label class="form-label">Default Value</label>
          <input class="form-control" name="default_value" maxlength="255">
        </div>

        <div class="col-md-12" id="enumCreateWrap" style="display:none">
          <label class="form-label">Enum Values</label>
          <textarea class="form-control" name="enum_values" rows="2" placeholder="Pisahkan dengan koma atau baris: contoh
sawah, kebun, ladang"></textarea>
        </div>

        <div class="col-md-2 d-flex align-items-end">
          <button class="btn btn-primary w-100">Tambah</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Daftar Field -->
  <div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
      <span>Daftar Field</span>
      <?php if ($fields): ?>
      <form method="post" action="/user/pekerjaan/actions/fields.php" onsubmit="return confirm('Simpan perubahan urutan?')">
        <?php csrf_field(); ?>
        <input type="hidden" name="op" value="reorder">
        <input type="hidden" name="layer_id" value="<?= (int)$layerId ?>">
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
              <th style="width:180px">Nama</th>
              <th style="width:130px">Tipe</th>
              <th style="width:110px">Required</th>
              <th>Default</th>
              <th>Enum Values</th>
              <th style="width:160px">Aksi</th>
            </tr>
          </thead>
          <tbody>
          <?php if (!$fields): ?>
            <tr><td colspan="7" class="text-center text-muted py-4">Belum ada field.</td></tr>
          <?php else: foreach ($fields as $f): ?>
            <tr>
              <!-- Urutan per baris -->
              <td>
                <form method="post" action="/user/pekerjaan/actions/fields.php" class="d-flex gap-2">
                  <?php csrf_field(); ?>
                  <input type="hidden" name="op" value="reorder">
                  <input type="hidden" name="layer_id" value="<?= (int)$layerId ?>">
                  <input type="number" class="form-control form-control-sm" style="width:80px"
                         name="order[<?= (int)$f['id'] ?>]" value="<?= (int)$f['order_index'] ?>">
                  <button class="btn btn-sm btn-outline-secondary">OK</button>
                </form>
              </td>

              <!-- Edit per baris -->
              <td colspan="5">
                <form method="post" action="/user/pekerjaan/actions/fields.php">
                  <?php csrf_field(); ?>
                  <input type="hidden" name="op" value="update">
                  <input type="hidden" name="layer_id" value="<?= (int)$layerId ?>">
                  <input type="hidden" name="field_id" value="<?= (int)$f['id'] ?>">

                  <div class="row g-2">
                    <div class="col-md-3">
                      <input class="form-control form-control-sm code" name="name"
                             value="<?= e((string)$f['name']) ?>" maxlength="120" required>
                    </div>
                    <div class="col-md-2">
                      <select class="form-select form-select-sm" name="type" onchange="toggleEnumRow(this)">
                        <?php foreach ($types as $t): ?>
                          <option value="<?= e($t) ?>" <?= ($t===(string)$f['type'])?'selected':'' ?>><?= e($t) ?></option>
                        <?php endforeach; ?>
                      </select>
                    </div>
                    <div class="col-md-2">
                      <div class="form-check d-flex align-items-center h-100">
                        <input class="form-check-input" type="checkbox" name="required" id="rq<?= (int)$f['id'] ?>" <?= ((int)$f['required']===1)?'checked':'' ?>>
                        <label class="form-check-label ms-2" for="rq<?= (int)$f['id'] ?>">Required</label>
                      </div>
                    </div>
                    <div class="col-md-2">
                      <input class="form-control form-control-sm" name="default_value" maxlength="255"
                             value="<?= e((string)($f['default_value'] ?? '')) ?>">
                    </div>
                    <div class="col-md-3">
                      <?php
                        $enumTxt = '';
                        if ($f['enum_values']) {
                          $arr = json_decode((string)$f['enum_values'], true);
                          if (is_array($arr)) $enumTxt = implode(', ', $arr);
                        }
                        $showEnum = ((string)$f['type'] === 'enum');
                      ?>
                      <textarea class="form-control form-control-sm enum-row"
                                name="enum_values" rows="2" placeholder="comma / per baris"
                                style="<?= $showEnum?'':'display:none' ?>"><?= e($enumTxt) ?></textarea>
                    </div>
                  </div>

                  <div class="mt-2">
                    <button class="btn btn-sm btn-primary">Simpan</button>
                    <a class="btn btn-sm btn-outline-secondary" href="/user/pekerjaan/actions/fields.php?layer_id=<?= (int)$layerId ?>">Batal</a>
                  </div>
                </form>
              </td>

              <!-- Hapus -->
              <td>
                <form method="post" action="/user/pekerjaan/actions/fields.php"
                      onsubmit="return confirm('Hapus field ini? Data atribut pada fitur tidak akan otomatis berubah.')">
                  <?php csrf_field(); ?>
                  <input type="hidden" name="op" value="delete">
                  <input type="hidden" name="layer_id" value="<?= (int)$layerId ?>">
                  <input type="hidden" name="field_id" value="<?= (int)$f['id'] ?>">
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
      <ul class="mb-0 ps-3">
        <li>Nama field digunakan sebagai kunci pada atribut fitur. Hindari spasi & karakter khusus.</li>
        <li>Ubah tipe ke <span class="code">enum</span> untuk membatasi pilihan. Nilai enum dipisah koma/baris.</li>
        <li>Urutan memengaruhi tampilan form saat tambah/edit fitur.</li>
      </ul>
    </div>
  </div>
</main>

<script>
function toggleEnumCreate(){
  const sel = document.getElementById('typeCreate');
  document.getElementById('enumCreateWrap').style.display = (sel.value === 'enum') ? '' : 'none';
}
toggleEnumCreate();

function toggleEnumRow(selectEl){
  const row = selectEl.closest('tr');
  if (!row) return;
  const text = row.querySelector('textarea.enum-row');
  if (!text) return;
  text.style.display = (selectEl.value === 'enum') ? '' : 'none';
}
</script>
</body>
</html>
