<?php
/**
 * ============================
 *  SQL – tabel tematik_maps
 * ============================
 * Simpan konfigurasi peta tematik per user & layer.
 * Jalankan di MySQL kamu terlebih dahulu.
 */
?>
-- db/migrations/2025_10_01_create_tematik_maps.sql
CREATE TABLE IF NOT EXISTS tematik_maps (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT NOT NULL,
  layer_id BIGINT NOT NULL,
  title VARCHAR(200) NOT NULL,
  attribute VARCHAR(100) NOT NULL,
  method ENUM('unique','quantile') NOT NULL DEFAULT 'quantile',
  classes INT NOT NULL DEFAULT 5,
  breaks_json JSON NULL,
  colors_json JSON NULL,
  is_public TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_tm_user (user_id),
  INDEX idx_tm_layer (layer_id),
  CONSTRAINT fk_tm_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_tm_layer FOREIGN KEY (layer_id) REFERENCES layer_geojson(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

<?php
/**
 * ====================================
 *  user/projects/tematik_new.php
 * ====================================
 * Form untuk membuat peta tematik dari layer yang sudah di-upload.
 * SOP: PDO $conn, CSRF, Cache-Control: no-store, Bootstrap 5.
 */
?>
<?php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/constants.php';
require_once __DIR__ . '/../../includes/csrf.php';
$authPath = __DIR__ . '/../includes/auth.php';
if (file_exists($authPath)) require_once $authPath; // set session user
header('Cache-Control: no-store');
if (session_status() === PHP_SESSION_NONE) session_start();

function h(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
$userId = $_SESSION['user_id'] ?? ($_SESSION['user']['id'] ?? null);
if (!$userId) { http_response_code(401); echo 'Unauthorized'; exit; }

// preload layers milik user
$hasUploadedBy = (int)$conn->query("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'layer_geojson' AND COLUMN_NAME = 'uploaded_by'")->fetchColumn() > 0;
$where = $hasUploadedBy ? 'WHERE uploaded_by = :uid' : '';
$stmt = $conn->prepare("SELECT id, name, filename FROM layer_geojson {$where} ORDER BY id DESC LIMIT 200");
if ($hasUploadedBy) $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
$stmt->execute();
$layers = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_validate_or_die(); // SOP: validasi CSRF baris pertama untuk POST
    $title = trim((string)($_POST['title'] ?? ''));
    $layer_id = (int)($_POST['layer_id'] ?? 0);
    $attribute = trim((string)($_POST['attribute'] ?? ''));
    $method = in_array(($_POST['method'] ?? 'quantile'), ['unique','quantile'], true) ? $_POST['method'] : 'quantile';
    $classes = max(2, min(9, (int)($_POST['classes'] ?? 5)));
    $is_public = isset($_POST['is_public']) ? 1 : 0;

    if ($title === '') $errors[] = 'Judul wajib diisi';
    if (!$layer_id) $errors[] = 'Pilih layer';
    if ($attribute === '') $errors[] = 'Isi nama kolom atribut';

    // cek kepemilikan layer
    if (!$errors) {
        $checkSql = $hasUploadedBy ? 'SELECT COUNT(*) FROM layer_geojson WHERE id = :id AND uploaded_by = :uid' : 'SELECT COUNT(*) FROM layer_geojson WHERE id = :id';
        $check = $conn->prepare($checkSql);
        $check->bindValue(':id', $layer_id, PDO::PARAM_INT);
        if ($hasUploadedBy) $check->bindValue(':uid', $userId, PDO::PARAM_INT);
        $check->execute();
        if ((int)$check->fetchColumn() === 0) $errors[] = 'Layer tidak ditemukan / bukan milik kamu';
    }

    if (!$errors) {
        $ins = $conn->prepare("INSERT INTO tematik_maps (user_id, layer_id, title, attribute, method, classes, is_public) VALUES (:uid,:lid,:title,:attr,:method,:classes,:pub)");
        $ins->bindValue(':uid', $userId, PDO::PARAM_INT);
        $ins->bindValue(':lid', $layer_id, PDO::PARAM_INT);
        $ins->bindValue(':title', $title);
        $ins->bindValue(':attr', $attribute);
        $ins->bindValue(':method', $method);
        $ins->bindValue(':classes', $classes, PDO::PARAM_INT);
        $ins->bindValue(':pub', $is_public, PDO::PARAM_INT);
        $ins->execute();
        $id = (int)$conn->lastInsertId();
        header('Location: tematik_view.php?id=' . $id);
        exit;
    }
}
$prefLayer = isset($_GET['layer_id']) ? (int)$_GET['layer_id'] : 0;
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Buat Peta Tematik · CitraDesa</title>
</head>
<body class="bg-light">
<div class="container py-4">
  <div class="d-flex align-items-center justify-content-between mb-3">
    <h1 class="h4 mb-0">Buat Peta Tematik</h1>
    <a href="index.php" class="btn btn-sm btn-outline-secondary">Kembali</a>
  </div>

  <?php if ($errors): ?>
    <div class="alert alert-danger">
      <ul class="mb-0"><?php foreach ($errors as $e): ?><li><?= h($e) ?></li><?php endforeach; ?></ul>
    </div>
  <?php endif; ?>

  <form method="post" class="card p-3" autocomplete="off">
    <?php csrf_field(); ?>
    <div class="mb-3">
      <label class="form-label">Judul Peta</label>
      <input name="title" class="form-control" maxlength="200" required value="<?= h($_POST['title'] ?? '') ?>">
    </div>

    <div class="mb-3">
      <label class="form-label">Layer GeoJSON</label>
      <select name="layer_id" class="form-select" required>
        <option value="">- pilih -</option>
        <?php foreach ($layers as $L): $sel = (int)($_POST['layer_id'] ?? $prefLayer) === (int)$L['id'] ? 'selected' : ''; ?>
        <option value="<?= (int)$L['id'] ?>" <?= $sel ?>>#<?= (int)$L['id'] ?> · <?= h($L['name'] ?: $L['filename']) ?></option>
        <?php endforeach; ?>
      </select>
      <div class="form-text">Pastikan layer punya kolom atribut numerik/kategorikal yang mau dipetakan.</div>
    </div>

    <div class="mb-3">
      <label class="form-label">Nama kolom atribut</label>
      <input name="attribute" class="form-control" placeholder="mis. nilai, skor, kategori" required value="<?= h($_POST['attribute'] ?? '') ?>">
    </div>

    <div class="row g-3">
      <div class="col-sm-6">
        <label class="form-label">Metode klasifikasi</label>
        <select name="method" class="form-select">
          <?php $m = $_POST['method'] ?? 'quantile'; ?>
          <option value="quantile" <?= $m==='quantile'?'selected':'' ?>>Quantile (nilai numerik)</option>
          <option value="unique" <?= $m==='unique'?'selected':'' ?>>Kategori unik (nominal)</option>
        </select>
      </div>
      <div class="col-sm-6">
        <label class="form-label">Jumlah kelas</label>
        <input type="number" name="classes" min="2" max="9" class="form-control" value="<?= (int)($_POST['classes'] ?? 5) ?>">
      </div>
    </div>

    <div class="form-check my-3">
      <input class="form-check-input" type="checkbox" id="pub" name="is_public" <?= isset($_POST['is_public'])?'checked':'' ?>>
      <label class="form-check-label" for="pub">Jadikan publik</label>
    </div>

    <div class="d-flex gap-2">
      <button class="btn btn-primary" type="submit">Simpan & Lihat</button>
      <a class="btn btn-outline-secondary" href="index.php">Batal</a>
    </div>
  </form>
</div>
</body>
</html>

<?php
/**
 * ====================================
 *  user/projects/tematik_view.php
 * ====================================
 * Tampilkan peta tematik sesuai konfigurasi.
 * Asumsi aset Leaflet lokal (CSS/JS) sudah tersedia sesuai SOP (tanpa CDN).
 */
?>
<?php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/constants.php';
$authPath = __DIR__ . '/../includes/auth.php';
if (file_exists($authPath)) require_once $authPath;
header('Cache-Control: no-store');
if (session_status() === PHP_SESSION_NONE) session_start();
function h(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
$userId = $_SESSION['user_id'] ?? ($_SESSION['user']['id'] ?? null);

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if (!$id) { http_response_code(400); echo 'Bad request'; exit; }

// ambil konfigurasi
$tm = $conn->prepare("SELECT * FROM tematik_maps WHERE id = :id");
$tm->bindValue(':id', $id, PDO::PARAM_INT);
$tm->execute();
$cfg = $tm->fetch(PDO::FETCH_ASSOC);
if (!$cfg) { http_response_code(404); echo 'Not found'; exit; }
if (!$cfg['is_public'] && (!$userId || (int)$cfg['user_id'] !== (int)$userId)) { http_response_code(403); echo 'Forbidden'; exit; }

// ambil layer
$lg = $conn->prepare("SELECT id, name, filename, COALESCE(size_bytes,0) AS size_bytes FROM layer_geojson WHERE id = :id");
$lg->bindValue(':id', (int)$cfg['layer_id'], PDO::PARAM_INT);
$lg->execute();
$layer = $lg->fetch(PDO::FETCH_ASSOC);
if (!$layer) { http_response_code(404); echo 'Layer missing'; exit; }

// cari lokasi file GeoJSON
function locateGeoJson(string $filename): ?string {
    $candidates = [
        __DIR__ . '/../../uploads/' . $filename,
        __DIR__ . '/../../uploads/geojson/' . $filename,
        __DIR__ . '/../../data/geojson/' . $filename,
        $filename,
    ];
    foreach ($candidates as $p) if (is_file($p)) return $p;
    return null;
}
$geoPath = locateGeoJson($layer['filename']);
if (!$geoPath) { http_response_code(500); echo 'File GeoJSON tidak ditemukan. Sesuaikan path di tematik_view.php'; exit; }

$geo = json_decode(file_get_contents($geoPath), true);
if (!is_array($geo)) { http_response_code(500); echo 'GeoJSON invalid'; exit; }

$title = $cfg['title'];
$attr = $cfg['attribute'];
$method = $cfg['method'];
$classes = (int)$cfg['classes'];
$breaks = $cfg['breaks_json'] ? json_decode($cfg['breaks_json'], true) : null;
$colors = $cfg['colors_json'] ? json_decode($cfg['colors_json'], true) : null;

// kirim data ke JS
$geoJS = json_encode($geo, JSON_UNESCAPED_UNICODE);
$colorsJS = json_encode($colors);
$breaksJS = json_encode($breaks);
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= h($title) ?> · Peta Tematik</title>
  <link rel="stylesheet" href="/assets/leaflet/leaflet.css"> <!-- sesuaikan lokasi aset lokal -->
  <style>
    #map { height: 75vh; }
    .legend { background:#fff; padding:8px 10px; line-height:1.2; border-radius:8px; box-shadow:0 1px 4px rgba(0,0,0,.1); }
    .legend i { display:inline-block; width:12px; height:12px; margin-right:6px; vertical-align:middle; }
  </style>
</head>
<body class="bg-light">
<div class="container py-3">
  <div class="d-flex align-items-center justify-content-between mb-2">
    <h1 class="h5 mb-0"><?= h($title) ?></h1>
    <div>
      <a href="index.php" class="btn btn-sm btn-outline-secondary">Kembali</a>
    </div>
  </div>
  <div id="map" class="mb-2"></div>
  <div class="small text-muted">Layer: #<?= (int)$layer['id'] ?> · <?= h($layer['name'] ?: $layer['filename']) ?> | Atribut: <code><?= h($attr) ?></code> | Metode: <?= h($method) ?> | Kelas: <?= (int)$classes ?></div>
</div>

<script src="/assets/leaflet/leaflet.js"></script> <!-- sesuaikan lokasi aset lokal -->
<script>
const geo = <?= $geoJS ?>;
const ATTR = <?= json_encode($attr) ?>;
const METHOD = <?= json_encode($method) ?>;
let CLASSES = <?= (int)$classes ?>;
let BREAKS = <?= $breaksJS ?: 'null' ?>;
let COLORS = <?= $colorsJS ?: 'null' ?>;

function defaultRamp(n) {
  // ramp sederhana tanpa dependensi, hasil gradasi hijau
  const out = [];
  for (let i=0;i<n;i++) {
    const t = i/(n-1);
    const g = Math.round(70 + t*150);
    out.push(`rgb(${Math.round(230-120*t)},${g},${Math.round(90)})`);
  }
  return out;
}

function getValues(features, key) {
  const arr = [];
  for (const f of features) {
    const v = f.properties?.[key];
    if (v === null || v === undefined) continue;
    const num = Number(v);
    if (!Number.isNaN(num)) arr.push(num);
  }
  return arr;
}

function quantiles(values, k) {
  values = values.slice().sort((a,b)=>a-b);
  const res = [];
  for (let i=1;i<k;i++) {
    const p = i/k;
    const idx = Math.floor(p*(values.length-1));
    res.push(values[idx]);
  }
  return res; // k-1 breakpoints
}

function buildLegend(grades, colors) {
  const div = L.DomUtil.create('div','legend');
  div.innerHTML = '<strong>Legenda</strong><br>';
  for (let i=0;i<colors.length;i++) {
    const from = i===0 ? (-Infinity) : grades[i-1];
    const to = i<grades.length ? grades[i] : Infinity;
    const label = `${from===-Infinity?'-∞':from} – ${to===Infinity?'∞':to}`;
    div.innerHTML += `<div><i style="background:${colors[i]}"></i>${label}</div>`;
  }
  return div;
}

const map = L.map('map');
let layer;

if (geo && geo.bbox && Array.isArray(geo.bbox)) {
  const [minx,miny,maxx,maxy] = geo.bbox; map.fitBounds([[miny,minx],[maxy,maxx]]);
} else {
  map.setView([ -6.4, 106.2 ], 9); // fallback ke Lebak sekitarnya; sesuaikan
}

L.tileLayer('', { attribution:'' }).addTo(map); // kosongkan untuk CSP 'self' (tanpa tile eksternal)

(function init() {
  if (!COLORS) COLORS = defaultRamp(CLASSES);
  if (METHOD === 'quantile') {
    if (!BREAKS) {
      const vals = getValues(geo.features||[], ATTR);
      BREAKS = quantiles(vals, CLASSES);
    }
  }

  function styleByAttr(props) {
    const v = props?.[ATTR];
    if (METHOD === 'unique') {
      const idx = (function(){
        const key = String(v);
        if (!styleByAttr._map) styleByAttr._map = new Map();
        if (!styleByAttr._map.has(key)) styleByAttr._map.set(key, styleByAttr._map.size % COLORS.length);
        return styleByAttr._map.get(key);
      })();
      return { color:'#555', weight:1, fillColor: COLORS[idx], fillOpacity:0.7 };
    } else {
      const num = Number(v);
      let bin = 0;
      while (bin < BREAKS.length && num > BREAKS[bin]) bin++;
      return { color:'#555', weight:1, fillColor: COLORS[Math.min(bin, COLORS.length-1)], fillOpacity:0.7 };
    }
  }

  layer = L.geoJSON(geo, {
    style: f => styleByAttr(f.properties||{}),
    onEachFeature: (f, lyr) => {
      const props = f.properties || {};
      const val = props[ATTR];
      const name = props.name || props.nama || props.desa || props.DESA || '';
      lyr.bindPopup(`<strong>${name}</strong><br>${ATTR}: ${val}`);
    }
  }).addTo(map);

  try { map.fitBounds(layer.getBounds(), {maxZoom: 12}); } catch(e) {}

  const legend = buildLegend(METHOD==='quantile'?BREAKS:[], COLORS);
  const ctrl = L.control({position:'bottomright'});
  ctrl.onAdd = () => legend; ctrl.addTo(map);
})();
</script>
</body>
</html>

<?php
/**
 * ====================================
 *  Tambahan kecil di user/projects/index.php
 * ====================================
 * Tambah tombol "Peta Tematik" di setiap kartu agar cepat bikin dari layer itu.
 * (letakkan di card-footer, sejajar Preview/Detail)
 *
 * <a class="btn btn-sm btn-success" href="tematik_new.php?layer_id=<?= (int)$r['id'] ?>">Peta Tematik</a>
 */
?>

<?php
/**
 * ====================================
 *  Catatan Upload (pengingat)
 * ====================================
 * Di handler upload layer, isi kolom uploaded_by sesuai user login agar listing terfilter.
 *
 * $stmt = $conn->prepare("INSERT INTO layer_geojson (name, filename, size_bytes, uploaded_by) VALUES (:n,:f,:s,:uid)");
 * $stmt->bindValue(':uid', $_SESSION['user_id']);
 */
?>
