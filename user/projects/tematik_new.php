<?php
/**
 * File: /user/projects/tematik_new.php
 * Fitur: Form + Preview peta tematik (Leaflet + Leaflet.draw)
 * Update:
 *  - Simpan GeoJSON gambar kanvas saat submit (-> project_drawings) + tulis file fisik /uploads/geojson
 *  - Tambah "Jenis Peta" (map_category) — disimpan hanya jika kolom ada (fitur lama aman)
 *  - ⬆️ Dukungan multi-layer: primary (dari field lama layer_id) + banyak overlay (overlay_layers[])
 */
declare(strict_types=1);
error_reporting(E_ALL); ini_set('display_errors','0');

header('Cache-Control: no-store');
header('Content-Type: text/html; charset=UTF-8');

require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/constants.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php'; // satu-satunya sumber CSRF

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (!isset($conn) && isset($pdo) && $pdo instanceof PDO) { $conn = $pdo; }

function h(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

/* ===== Guard user login ===== */
$userId = $_SESSION['user_id'] ?? ($_SESSION['user']['id'] ?? null);
if (!$userId) { header('Location: /login.php?next=' . urlencode($_SERVER['REQUEST_URI'])); exit; }

/* ===== Cek kolom opsional: map_category ===== */
$hasMapCategory = false;
try {
  $stmtCols = $conn->query("SHOW COLUMNS FROM tematik_maps LIKE 'map_category'");
  $hasMapCategory = (bool)($stmtCols && $stmtCols->fetch(PDO::FETCH_NUM));
} catch (Throwable $e) { $hasMapCategory = false; }

/* ===== Cek tabel opsional: tematik_map_layers ===== */
$hasTmlTable = false;
try {
  $stmtTbl = $conn->query("SHOW TABLES LIKE 'tematik_map_layers'");
  $hasTmlTable = (bool)($stmtTbl && $stmtTbl->fetch(PDO::FETCH_NUM));
} catch (Throwable $e) { $hasTmlTable = false; }

/* ===== Preload layers (strict by uploaded_by; scope=all opsional) ===== */
$layers = [];
$hasUploadedBy = false;
$usingScopeAll = (isset($_GET['scope']) && $_GET['scope'] === 'all'); // manual override

try {
  $stmtCheck = $conn->query("SHOW COLUMNS FROM layer_geojson LIKE 'uploaded_by'");
  $hasUploadedBy = (bool) ($stmtCheck && $stmtCheck->fetch(PDO::FETCH_NUM));

  if ($hasUploadedBy) {
    if ($usingScopeAll) {
      $stmt = $conn->query("SELECT id, name, filename FROM layer_geojson ORDER BY id DESC LIMIT 200");
      $layers = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } else {
      $stmt = $conn->prepare("SELECT id, name, filename FROM layer_geojson WHERE uploaded_by = :uid ORDER BY id DESC LIMIT 200");
      $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
      $stmt->execute();
      $layers = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
  } else {
    $stmt = $conn->query("SELECT id, name, filename FROM layer_geojson ORDER BY id DESC LIMIT 200");
    $layers = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
  }
} catch (Throwable $e) { $layers = []; }

$errors = [];
$dbgErr = null;

/* ===== Handler POST (VALIDASI CSRF PALING AWAL) ===== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_validate_or_die(); // SOP: paling awal

  $title        = trim((string)($_POST['title'] ?? ''));
  $layerIdRaw   = trim((string)($_POST['layer_id'] ?? ''));
  $layer_id     = ($layerIdRaw === '' ? null : (int)$layerIdRaw);   // layer opsional (primary)
  $attribute    = trim((string)($_POST['attribute'] ?? ''));        // atribut opsional (boleh kosong)
  $method       = in_array(($_POST['method'] ?? 'quantile'), ['unique','quantile'], true) ? $_POST['method'] : 'quantile';
  $classes      = max(2, min(9, (int)($_POST['classes'] ?? 5)));
  $is_public    = isset($_POST['is_public']) ? 1 : 0;
  $draw_geojson = (string)($_POST['draw_geojson'] ?? '');           // JSON dari kanvas (hidden input)

  // Multi-layer overlay (opsional)
  $overlay_layers = isset($_POST['overlay_layers']) && is_array($_POST['overlay_layers']) ? $_POST['overlay_layers'] : [];

  // Jenis peta (map_category) — disimpan jika kolom ada
  $allowedCat = ['batas_desa','fasilitas','sawah','kebun','hutan','lainnya'];
  $map_category = (string)($_POST['map_category'] ?? '');
  if (!in_array($map_category, $allowedCat, true)) { $map_category = 'lainnya'; }

  if ($title === '') $errors[] = 'Judul wajib diisi';

  // Validasi kepemilikan layer primary kalau user memilih layer
  if (!$errors && $layer_id !== null) {
    try {
      if ($hasUploadedBy && !$usingScopeAll) {
        $check = $conn->prepare('SELECT COUNT(*) FROM layer_geojson WHERE id = :id AND uploaded_by = :uid');
        $check->bindValue(':uid', $userId, PDO::PARAM_INT);
      } else {
        $check = $conn->prepare('SELECT COUNT(*) FROM layer_geojson WHERE id = :id');
      }
      $check->bindValue(':id', $layer_id, PDO::PARAM_INT);
      $check->execute();
      if ((int)$check->fetchColumn() === 0) $errors[] = 'Layer tidak ditemukan / bukan milik kamu.';
    } catch (Throwable $e) { $errors[] = 'Gagal memvalidasi layer.'; }
  }

  // Validasi overlay (jika ada)
  if (!$errors && $overlay_layers) {
    foreach ($overlay_layers as $idx => $olRaw) {
      if ($olRaw === '' || $olRaw === null) { unset($overlay_layers[$idx]); continue; }
      $olid = (int)$olRaw;
      if ($olid <= 0) { unset($overlay_layers[$idx]); continue; }
      try {
        if ($hasUploadedBy && !$usingScopeAll) {
          $chk = $conn->prepare('SELECT COUNT(*) FROM layer_geojson WHERE id = :id AND uploaded_by = :uid');
          $chk->bindValue(':uid', $userId, PDO::PARAM_INT);
        } else {
          $chk = $conn->prepare('SELECT COUNT(*) FROM layer_geojson WHERE id = :id');
        }
        $chk->bindValue(':id', $olid, PDO::PARAM_INT);
        $chk->execute();
        if ((int)$chk->fetchColumn() === 0) {
          $errors[] = "Overlay #$olid tidak ditemukan / bukan milik kamu.";
        }
        $overlay_layers[$idx] = $olid;
      } catch (Throwable $e) {
        $errors[] = "Gagal memvalidasi overlay #$olid.";
      }
    }
    // normalisasi index
    $overlay_layers = array_values($overlay_layers);
  }

  // Siapkan payload gambar jika ada
  $drawPayload = null;
  if ($draw_geojson !== '') {
    $tmp = json_decode($draw_geojson, true);
    if (is_array($tmp)) {
      // Terima Feature / FeatureCollection / Geometry
      if (
        (isset($tmp['type']) && $tmp['type'] === 'FeatureCollection' && !empty($tmp['features']) && is_array($tmp['features'])) ||
        (isset($tmp['type']) && $tmp['type'] === 'Feature') ||
        (isset($tmp['type']) && is_string($tmp['type'])) // geometry case
      ) {
        $drawPayload = $tmp;
      }
    }
  }

  if (!$errors) {
    try {
      $conn->beginTransaction();

      // INSERT tematik_maps (layer_id boleh NULL), opsional map_category jika kolom ada
      if ($hasMapCategory) {
        $sql = "INSERT INTO tematik_maps (user_id, layer_id, title, attribute, method, classes, is_public, map_category)
                VALUES (:uid, :lid, :title, :attr, :method, :classes, :pub, :cat)";
      } else {
        $sql = "INSERT INTO tematik_maps (user_id, layer_id, title, attribute, method, classes, is_public)
                VALUES (:uid, :lid, :title, :attr, :method, :classes, :pub)";
      }
      $ins = $conn->prepare($sql);
      $ins->bindValue(':uid', $userId, PDO::PARAM_INT);
      if ($layer_id === null) { $ins->bindValue(':lid', null, PDO::PARAM_NULL); }
      else { $ins->bindValue(':lid', $layer_id, PDO::PARAM_INT); }
      $ins->bindValue(':title', $title);
      $ins->bindValue(':attr', $attribute); // kosong diperbolehkan
      $ins->bindValue(':method', $method);
      $ins->bindValue(':classes', $classes, PDO::PARAM_INT);
      $ins->bindValue(':pub', $is_public, PDO::PARAM_INT);
      if ($hasMapCategory) { $ins->bindValue(':cat', $map_category); }
      $ins->execute();

      $newId = (int)$conn->lastInsertId();

      // ======== Simpan GeoJSON kanvas → file /uploads/geojson + DB (kompat alur lama) ========
      if ($drawPayload !== null) {
        // 1) Pastikan folder /uploads/geojson tersedia & bisa ditulis
        $docroot = rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
        if ($docroot === '' || !is_dir($docroot)) {
          // fallback ke root project/public bila DOCUMENT_ROOT tidak terdeteksi (reverse proxy/CLI)
          $fallback = realpath(__DIR__ . '/../../..'); // naik dari /user/projects ke root project
          $publicCandidate = $fallback ? ($fallback . '/public') : null;
          if ($publicCandidate && is_dir($publicCandidate)) {
            $docroot = $publicCandidate;
          } elseif ($fallback && is_dir($fallback)) {
            $docroot = $fallback;
          }
        }
        if ($docroot === '' || !is_dir($docroot)) {
          throw new RuntimeException('Document root tidak ditemukan.');
        }

        // pastikan /uploads ada
        $uploadsRoot = $docroot . '/uploads';
        if (!is_dir($uploadsRoot) && !mkdir($uploadsRoot, 0755, true)) {
          throw new RuntimeException('Gagal membuat folder /uploads.');
        }

        // target ke /uploads/geojson
        $uploadDir = $uploadsRoot . '/geojson';
        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
          throw new RuntimeException('Gagal membuat folder /uploads/geojson.');
        }
        if (!is_writable($uploadDir)) {
          throw new RuntimeException('Folder /uploads/geojson tidak bisa ditulis.');
        }

        // 2) Nama file + tulis konten GeoJSON (atomik)
        $fname    = sprintf('tematik_%d_u%d_%s.geojson', $newId, (int)$userId, date('Ymd_His'));
        $destPath = $uploadDir . '/' . $fname;

        $jsonStr = json_encode($drawPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($jsonStr === false) {
          throw new RuntimeException('Serialisasi GeoJSON gagal.');
        }

        $tmpPath = $destPath . '.tmp';
        if (file_put_contents($tmpPath, $jsonStr, LOCK_EX) === false) {
          throw new RuntimeException('Gagal menulis file GeoJSON (tmp).');
        }
        if (!rename($tmpPath, $destPath)) {
          @unlink($tmpPath);
          throw new RuntimeException('Gagal finalize file GeoJSON.');
        }
        @chmod($destPath, 0644);

        // 3) URL publik relatif (aman lintas domain/subdomain)
        $publicUrl = '/uploads/geojson/' . rawurlencode($fname);

        // 4) Simpan ke DB: tetap isi kolom geojson; jika ada kolom geojson_url, isi juga
        $hasGeojsonUrl = false;
        try {
          $stmtCol = $conn->query("SHOW COLUMNS FROM project_drawings LIKE 'geojson_url'");
          $hasGeojsonUrl = (bool) ($stmtCol && $stmtCol->fetch(PDO::FETCH_NUM));
        } catch (Throwable $ignore) {}

        if ($hasGeojsonUrl) {
          $pj = $conn->prepare("
            INSERT INTO project_drawings (tematik_id, user_id, name, geojson, geojson_url)
            VALUES (:tid,:uid,:n,:g,:u)
          ");
          $pj->bindValue(':u',  $publicUrl);
        } else {
          $pj = $conn->prepare("
            INSERT INTO project_drawings (tematik_id, user_id, name, geojson)
            VALUES (:tid,:uid,:n,:g)
          ");
        }

        $pj->bindValue(':tid', $newId, PDO::PARAM_INT);
        $pj->bindValue(':uid', $userId, PDO::PARAM_INT);
        $pj->bindValue(':n',   'Gambar awal');
        $pj->bindValue(':g',   $jsonStr);
        $pj->execute();

        // Info ke flash (tetap seperti alur lama, tapi kini path-nya benar)
        $_SESSION['flash'] = trim((($_SESSION['flash'] ?? '') . ' File kanvas tersimpan: ' . $publicUrl));
      }
      // ======== END SAVE Kanvas ========

      // ======== Simpan relasi multi-layer (jika tabel ada) ========
      if ($hasTmlTable) {
        try {
          if ($layer_id !== null) {
            $s1 = $conn->prepare("INSERT INTO tematik_map_layers (tematik_id, layer_id, role, order_index) VALUES (:tid,:lid,'primary',0)");
            $s1->execute([':tid'=>$newId, ':lid'=>$layer_id]);
          }
          if (!empty($overlay_layers)) {
            $order = 1;
            $s2 = $conn->prepare("INSERT INTO tematik_map_layers (tematik_id, layer_id, role, order_index) VALUES (:tid,:lid,'overlay',:ord)");
            foreach ($overlay_layers as $olid) {
              $olid = (int)$olid;
              if ($olid > 0) {
                $s2->execute([':tid'=>$newId, ':lid'=>$olid, ':ord'=>$order++]);
              }
            }
          }
        } catch (Throwable $e) {
          // Jangan gagalkan pembuatan peta bila relasi overlay gagal
          $dbgErr = ($dbgErr ? $dbgErr.' | ' : '') . 'TML: '.$e->getMessage();
        }
      }
      // ======== END multi-layer ========

      $conn->commit();
      $_SESSION['flash'] = ($_SESSION['flash'] ?? 'Peta tematik berhasil dibuat.');
      header('Location: /user/projects/tematik_view.php?id=' . $newId);
      exit;
    } catch (Throwable $e) {
      if ($conn->inTransaction()) $conn->rollBack();
      $dbgErr = $e->getMessage();
      $errors[] = 'Gagal menyimpan konfigurasi peta tematik.';
    }
  }
}

/* ===== Fresh defaults (untuk isi form) ===== */
$prefLayer = isset($_GET['layer_id']) ? (int)$_GET['layer_id'] : 0;
$isFresh   = isset($_GET['fresh']);

$titleVal       = $isFresh ? '' : ((string)($_POST['title'] ?? ''));
$attributeVal   = $isFresh ? '' : ((string)($_POST['attribute'] ?? ''));
$methodVal      = $isFresh ? 'quantile' : ((string)($_POST['method'] ?? 'quantile'));
$classesVal     = $isFresh ? 5 : (int)($_POST['classes'] ?? 5);
$isPublicVal    = $isFresh ? false : isset($_POST['is_public']);
$currentLayerId = $isFresh ? $prefLayer : (int)($_POST['layer_id'] ?? $prefLayer);

// default pilihan kategori saat reload
$mapCategoryVal = $isFresh ? 'batas_desa' : ((string)($_POST['map_category'] ?? 'batas_desa'));

/* ===== Include header/footer (UI selaras) ===== */
include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="/assets/leaflet/leaflet.css">
<link rel="stylesheet" href="/assets/leaflet-draw/leaflet.draw.css?v=20251003">
<style>
  .page-head{ display:flex; gap:.75rem; align-items:center; justify-content:space-between; }
  #map-edit{ height:72vh }
  .legend{ background:#fff; padding:8px 10px; border-radius:8px; box-shadow:0 1px 4px rgba(0,0,0,.1); line-height:1.2 }
  .leaflet-div-icon{ background:transparent; border:none }
  .leaflet-editing-icon{
    width:10px; height:10px !important; margin-left:-5px; margin-top:-5px; border-radius:10px;
    border:2px solid #1f6feb; background:#fff; box-shadow:0 0 0 2px rgba(31,110,235,.15); z-index:1001;
  }
  .leaflet-draw-guide-dash{
    position:absolute; width:6px; height:6px; border:none !important; background:#1f6feb; border-radius:50%;
    opacity:.95; z-index:1000; pointer-events:none; box-shadow:0 0 0 2px rgba(31,110,235,.12);
  }
  #measure-panel{ z-index:1003; min-width:240px; }
</style>

<div class="container-fluid py-3">
  <div class="page-head mb-3">
    <h2 class="h4 mb-0">Peta Tematik Baru</h2>
    <div class="d-flex gap-2">
      <a href="/user/projects/index.php" class="btn btn-outline-secondary">Kembali</a>
      <a href="/user/projects/tematik_new.php?fresh=1" class="btn btn-primary" data-hardnav>+ Baru</a>
    </div>
  </div>

  <?php if (!empty($_SESSION['flash'])): ?>
    <div class="alert alert-success"><?= h($_SESSION['flash']); unset($_SESSION['flash']); ?></div>
  <?php endif; ?>

  <?php if ($errors): ?>
    <div class="alert alert-danger">
      <ul class="mb-0"><?php foreach ($errors as $e): ?><li><?= h($e) ?></li><?php endforeach; ?></ul>
      <?php if ($dbgErr): ?><div class="small text-muted mt-1">Detail: <?= h($dbgErr) ?></div><?php endif; ?>
    </div>
  <?php endif; ?>

  <?php if (!$layers): ?>
    <div class="alert alert-warning d-flex justify-content-between align-items-center">
      <div>
        Belum ada layer milik akun ini. Upload via <code>/user/layers/upload.php</code>. (Kolom <code>uploaded_by</code> diisi otomatis.)
      </div>
      <a href="/user/layers/upload.php" class="btn btn-sm btn-primary">+ Upload Layer GeoJSON</a>
    </div>
  <?php endif; ?>

  <?php if ($usingScopeAll && $layers): ?>
    <div class="alert alert-info py-2 px-3 small">
      Mode <strong>scope=all</strong>: menampilkan semua layer tanpa filter user.
    </div>
  <?php endif; ?>

  <!-- ==== FORM DI ATAS, KANVAS DI BAWAH ==== -->
  <div class="card shadow-sm mb-3">
    <div class="card-header d-flex align-items-center justify-content-between">
      <strong>Konfigurasi Peta</strong>
      <button class="btn btn-sm btn-outline-primary" type="button" id="btnPreview">Preview Tematik</button>
    </div>
    <div class="card-body">
      <form id="formTematik" method="post" autocomplete="off">
        <?php
        // CSRF field (kompat echo/return) + alias _csrf bila perlu
        $rendered = '';
        if (function_exists('csrf_field')) {
          $tmp = csrf_field(); if (is_string($tmp)) { $rendered = $tmp; }
        } elseif (function_exists('csrf_input')) {
          $tmp = csrf_input(); if (is_string($tmp)) { $rendered = $tmp; }
        }
        if ($rendered !== '') { echo $rendered; }
        if ($rendered && preg_match('/name="([^"]+)"[^>]*value="([^"]+)"/i', $rendered, $m)) {
          $realName  = $m[1] ?? null; $realValue = $m[2] ?? null;
          if ($realName && $realName !== '_csrf' && $realValue) {
            echo '<input type="hidden" name="_csrf" value="'.h($realValue).'">';
          }
        }
        ?>

        <!-- Hidden: bawa hasil gambar kanvas -->
        <input type="hidden" name="draw_geojson" id="drawGeo" value="">

        <div class="row g-3">
          <div class="col-md-6 col-lg-4">
            <label class="form-label">Judul Peta</label>
            <input name="title" class="form-control" maxlength="200" required value="<?= h($titleVal) ?>">
          </div>

          <div class="col-md-6 col-lg-4">
            <label class="form-label">Layer GeoJSON (opsional)</label>
            <select name="layer_id" id="layerSelect" class="form-select">
              <option value="">— (tanpa layer) —</option>
              <?php foreach ($layers as $L):
                $sel = ($currentLayerId === (int)$L['id']) ? 'selected' : ''; ?>
                <option value="<?= (int)$L['id'] ?>" data-fn="<?= h($L['filename']) ?>" <?= $sel ?>>
                  #<?= (int)$L['id'] ?> · <?= h($L['name'] ?: $L['filename']) ?>
                </option>
              <?php endforeach; ?>
            </select>
            <div class="form-text">
              Opsional. Jika kosong, kamu menggambar dari peta kosong.
              <?php if ($hasUploadedBy): ?>
                <a class="ms-1" href="/user/projects/tematik_new.php?scope=all">[lihat semua]</a>
              <?php endif; ?>
            </div>
          </div>

          <div class="col-md-6 col-lg-4">
            <label class="form-label">Nama kolom atribut (opsional)</label>
            <input name="attribute" id="attrInput" class="form-control" placeholder="mis. nilai, skor, kategori" value="<?= h($attributeVal) ?>">
          </div>

          <!-- ===== Jenis Peta (baru) ===== -->
          <div class="col-md-6 col-lg-3">
            <label class="form-label">Jenis Peta</label>
            <select name="map_category" id="mapCategory" class="form-select">
              <?php
              $opts = [
                'batas_desa' => 'Batas Desa',
                'fasilitas'  => 'Fasilitas Umum/Sosial',
                'sawah'      => 'Sawah',
                'kebun'      => 'Kebun',
                'hutan'      => 'Hutan',
                'lainnya'    => 'Lainnya',
              ];
              foreach ($opts as $val => $label) {
                $sel = ($mapCategoryVal === $val) ? 'selected' : '';
                echo '<option value="'.h($val).'" '.$sel.'>'.h($label).'</option>';
              }
              ?>
            </select>
            <div class="form-text">
              Digunakan untuk klasifikasi publik (mis. peta batas desa di beranda).
            </div>
          </div>
          <!-- ===== End Jenis Peta ===== -->

          <div class="col-md-6 col-lg-3">
            <label class="form-label">Metode klasifikasi</label>
            <select name="method" id="methodSelect" class="form-select">
              <option value="quantile" <?= $methodVal==='quantile'?'selected':'' ?>>Quantile (numerik)</option>
              <option value="unique"   <?= $methodVal==='unique'?'selected':'' ?>>Kategori unik (nominal)</option>
            </select>
          </div>

          <div class="col-md-6 col-lg-3">
            <label class="form-label">Jumlah kelas</label>
            <input type="number" name="classes" id="classesInput" min="2" max="9" class="form-control" value="<?= (int)$classesVal ?>">
          </div>

          <div class="col-md-6 col-lg-3 d-flex align-items-center">
            <div class="form-check mt-4">
              <input class="form-check-input" type="checkbox" id="pub" name="is_public" <?= $isPublicVal?'checked':'' ?>>
              <label class="form-check-label" for="pub">Jadikan publik</label>
            </div>
          </div>

          <!-- ===== Overlay Layers (baru, opsional) ===== -->
          <div class="col-12">
            <div class="border rounded p-2">
              <div class="d-flex justify-content-between align-items-center">
                <label class="form-label mb-0">Overlay Layers (opsional, bisa lebih dari satu)</label>
                <button type="button" class="btn btn-sm btn-outline-primary" id="btnAddOverlay">+ Tambah Overlay</button>
              </div>
              <div id="overlayContainer" class="mt-2"></div>
              <div class="form-text">Contoh: tambahkan <em>Peta Batas Desa</em> sebagai dasar, lalu overlay <em>Fasilitas Umum</em>, <em>Sawah</em>, dsb.</div>
            </div>
          </div>
          <!-- ===== End Overlay Layers ===== -->

          <div class="col-12 d-flex gap-2 mt-2">
            <button class="btn btn-primary" type="submit">Simpan &amp; Lihat</button>
            <a class="btn btn-outline-secondary" href="/user/projects/index.php">Batal</a>
          </div>
        </div>
      </form>
    </div>
  </div>

  <div class="card shadow-sm">
    <div class="card-header d-flex justify-content-between align-items-center">
      <span>Kanvas Peta</span>
      <button id="btnViewArea" type="button" class="btn btn-sm btn-outline-secondary">Luas Tampilan</button>
    </div>
    <div class="card-body p-0 position-relative">
      <div id="map-edit"></div>
      <div id="measure-panel" class="position-absolute top-0 end-0 m-2 p-2 bg-white rounded shadow-sm border small">
        <div class="fw-semibold mb-1">Info Ukuran</div>
        <div id="measure-content" class="text-muted">Belum ada geometri.</div>
      </div>
    </div>
  </div>
</div>

<!-- JS assets -->
<script src="/assets/leaflet/leaflet.js"></script>
<script src="/assets/leaflet-draw/leaflet.draw.js"></script>

<script>
// Paksa hard navigation untuk tombol "+ Baru"
document.querySelectorAll('[data-hardnav]').forEach(a => {
  a.addEventListener('click', e => { e.preventDefault(); location.assign(a.href); });
});

// (kompat) path PNG default — aman dibiarkan walau marker default sudah diganti ke SVG
L.Icon.Default.mergeOptions({
  iconUrl: '/assets/leaflet/images/marker-icon.png',
  iconRetinaUrl: '/assets/leaflet/images/marker-icon-2x.png',
  shadowUrl: '/assets/leaflet/images/marker-shadow.png'
});

// Fix toolbar sprite (SVG/PNG 2x) + vertex/guide
(function(){
  const SPRITE = '/assets/leaflet-draw/images/spritesheet-2x.png';
  const FALLBACK = '/assets/leaflet-draw/images/spritesheet.svg';
  function inject(css){ const s=document.createElement('style'); s.textContent=css; document.head.appendChild(s); }
  function apply(step,bw,bh,url){
    inject(`
      .leaflet-draw-toolbar a, .leaflet-draw-actions a{
        display:block;width:26px;height:26px;line-height:26px;overflow:hidden;text-indent:-9999px;
        background-repeat:no-repeat;background-color:#fff;border:1px solid rgba(0,0,0,.2);
        background-image:url('${url}') !important;background-size:${bw}px ${bh}px !important;
      }
      .leaflet-draw-toolbar{background:#fff;border-radius:4px;box-shadow:0 1px 4px rgba(0,0,0,.1)}
      .leaflet-draw-toolbar a:hover{background-color:#f5f5f5}
      .leaflet-draw-toolbar .leaflet-draw-draw-polyline  { background-position:${-(0*step)}px 0 !important; }
      .leaflet-draw-toolbar .leaflet-draw-draw-polygon   { background-position:${-(1*step)}px 0 !important; }
      .leaflet-draw-toolbar .leaflet-draw-draw-rectangle { background-position:${-(2*step)}px 0 !important; }
      .leaflet-draw-toolbar .leaflet-draw-draw-circle    { background-position:${-(3*step)}px 0 !important; }
      .leaflet-draw-toolbar .leaflet-draw-draw-marker    { background-position:${-(4*step)}px 0 !important; }
      .leaflet-draw-toolbar .leaflet-draw-edit-edit      { background-position:${-(5*step)}px 0 !important; }
      .leaflet-draw-toolbar .leaflet-draw-edit-remove    { background-position:${-(6*step)}px 0 !important; }
      .leaflet-div-icon{ background:transparent; border:none }
      .leaflet-editing-icon{
        width:10px; height:10px !important; margin-left:-5px; margin-top:-5px; border-radius:10px;
        border:2px solid #1f6feb; background:#fff; box-shadow:0 0 0 2px rgba(31,110,235,.15); z-index:1001;
      }
      .leaflet-draw-guide-dash{
        position:absolute; width:6px; height:6px; border:none !important; background:#1f6feb; border-radius:50%;
        opacity:.95; z-index:1000; pointer-events:none; box-shadow:0 0 0 2px rgba(31,110,235,.12);
      }
    `);
  }
  const img=new Image();
  img.onload=function(){
    const W=img.naturalWidth||600, H=img.naturalHeight||60;
    const scale=30/H, bw=Math.round(W*scale), bh=30;
    const cols=Math.max(1, Math.round(W/H));
    const step=Math.round(bw/cols);
    apply(step,bw,bh,SPRITE);
  };
  img.onerror=function(){ apply(30,300,30,FALLBACK); };
  img.src=SPRITE;
})();
</script>

<script>
/* ====== MAP + DRAW + MEASURE + THEMATIC PREVIEW ====== */
const map = L.map('map-edit');
try { map.setView([-6.4, 106.2], 10); } catch (_) {}
try {
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: '&copy; OpenStreetMap contributors', maxZoom: 19
  }).addTo(map);
} catch(e) { L.tileLayer('', { attribution:'' }).addTo(map); }

const drawnItems = new L.FeatureGroup();
map.addLayer(drawnItems);
const drawControl = new L.Control.Draw({
  draw: { polygon:true, rectangle:true, circle:true, marker:true, polyline:true, circlemarker:false },
  edit: { featureGroup: drawnItems }
});
map.addControl(drawControl);

/* ---- Measure helpers ---- */
const R = 6378137; const toRad = d => d * Math.PI / 180;

// ✅ Perbaikan: flattenLatLngs tanpa syntax error (menghindari blank map)
function flattenLatLngs(latlngs){
  if (!Array.isArray(latlngs)) return [];
  if (latlngs.length && Array.isArray(latlngs[0])) {
    let out = [];
    latlngs.forEach(ll => { out = out.concat(flattenLatLngs(ll)); });
    return out;
  }
  return latlngs;
}

function geodesicAreaLatLngs(latlngs){
  if (!latlngs || latlngs.length < 3) return 0;
  let area = 0;
  for (let i=0, len=latlngs.length; i<len; i++) {
    const p1 = latlngs[i], p2 = latlngs[(i+1) % len];
    area += toRad(p2.lng - p1.lng) * (2 + Math.sin(toRad(p1.lat)) + Math.sin(toRad(p2.lat)));
  }
  return Math.abs(area * R * R / 2);
}
function lengthOfLatLngs(latlngs, mapRef){
  let m=0; for (let i=1;i<latlngs.length;i++){ m += mapRef.distance(latlngs[i-1], latlngs[i]); } return m;
}
function fmtLen(m){ if(!isFinite(m)) return '-'; return (m<1000)? m.toFixed(1)+' m' : (m/1000).toFixed(3)+' km'; }
function fmtArea(m2){ if(!isFinite(m2)) return '-'; if(m2<1e6) return m2.toFixed(0)+' m²'; return (m2/1e4).toFixed(2)+' ha ('+(m2/1e6).toFixed(3)+' km²)'; }
function setMeasureInfo(html){ const el=document.getElementById('measure-content'); if(el) el.innerHTML=html; }
function measureLayer(layer){
  let html='';
  if (layer instanceof L.Polyline && !(layer instanceof L.Polygon)) {
    const latlngs=flattenLatLngs(layer.getLatLngs()); const len=lengthOfLatLngs(latlngs,map);
    html=`<div><span class="text-secondary">Garis:</span> <strong>${fmtLen(len)}</strong></div>`;
  } else if (layer instanceof L.Polygon && !(layer instanceof L.Rectangle)) {
    const latlngs=flattenLatLngs(layer.getLatLngs()); const area=geodesicAreaLatLngs(latlngs);
    html=`<div><span class="text-secondary">Polygon:</span> <strong>${fmtArea(area)}</strong></div>`;
  } else if (layer instanceof L.Rectangle) {
    const latlngs=flattenLatLngs(layer.getLatLngs()); const area=geodesicAreaLatLngs(latlngs);
    html=`<div><span class="text-secondary">Persegi:</span> <strong>${fmtArea(area)}</strong></div>`;
  } else if (layer instanceof L.Circle) {
    const r=layer.getRadius(); const area=Math.PI*r*r; const circ=2*Math.PI*r;
    html=`<div><span class="text-secondary">Lingkaran:</span> <strong>${fmtArea(area)}</strong><br><span class="text-secondary">Keliling:</span> <strong>${fmtLen(circ)}</strong></div>`;
  } else if (layer instanceof L.Marker) {
    const ll=layer.getLatLng();
    html=`<div><span class="text-secondary">Titik:</span> ${ll.lat.toFixed(6)}, ${ll.lng.toFixed(6)}</div>`;
  } else {
    html='Belum ada geometri.';
  }
  setMeasureInfo(html);
}
map.on(L.Draw.Event.CREATED, e => { drawnItems.addLayer(e.layer); measureLayer(e.layer); });
map.on(L.Draw.Event.EDITED, e => { let last=null; e.layers.eachLayer(l=> last=l); if(last) measureLayer(last); });
map.on(L.Draw.Event.DELETED, () => setMeasureInfo('Belum ada geometri.'));
drawnItems.on('click', e => measureLayer(e.layer));

document.getElementById('btnViewArea')?.addEventListener('click', () => {
  const b=map.getBounds();
  const ring=[b.getSouthWest(), b.getNorthWest(), b.getNorthEast(), b.getSouthEast(), b.getSouthWest()];
  const m2=geodesicAreaLatLngs(ring);
  setMeasureInfo(`<div><span class="text-secondary">Luas Tampilan:</span> <strong>${fmtArea(m2)}</strong></div>`);
});

/* ---- Thematic preview (client-side) ---- */
let thematicLayer=null, legendCtrl=null;
const overlayPreviewLayers=[];

function clearThematic(){
  if(thematicLayer){ map.removeLayer(thematicLayer); thematicLayer=null; }
  overlayPreviewLayers.forEach(l => { try{ map.removeLayer(l);}catch(_){}} );
  overlayPreviewLayers.length = 0;
  if(legendCtrl){ map.removeControl(legendCtrl); legendCtrl=null; }
}
function defaultRamp(n){ const out=[]; for(let i=0;i<n;i++){ const t=n===1?0:i/(n-1); const g=Math.round(70+t*150); out.push(`rgb(${Math.round(230-120*t)},${g},90)`);} return out; }
function getValues(features,key){ const arr=[]; for(const f of features){ const v=f.properties?.[key]; if(v===null||v===undefined) continue; const num=Number(v); if(!Number.isNaN(num)) arr.push(num);} return arr; }
function quantiles(values,k){ if(!values.length) return []; values=values.slice().sort((a,b)=>a-b); const res=[]; for(let i=1;i<k;i++){ const p=i/k; const idx=Math.floor(p*(values.length-1)); res.push(values[idx]); } return res; }
function buildLegend(grades,colors){ const div=L.DomUtil.create('div','legend'); div.innerHTML='<strong>Legenda</strong><br>'; for(let i=0;i<colors.length;i++){ const from=i===0?(-Infinity):grades[i-1]; const to=i<grades.length?grades[i]:Infinity; const label=`${from===-Infinity?'-∞':from} – ${to===Infinity?'∞':to}`; div.innerHTML+=`<div><span style="display:inline-block;width:12px;height:12px;background:${colors[i]};margin-right:6px;vertical-align:middle;"></span>${label}</div>`; } return div; }

async function tryHead(url){ try{ const r=await fetch(url,{method:'HEAD'}); if(r.ok) return true; }catch(_){ } return false; }
async function resolveLayerUrl(filename){
  if(!filename) return null;
  const bases=['/uploads/','/uploads/geojson/','/data/geojson/'];
  for(const b of bases){
    const u=b+filename;
    if(await tryHead(u)) return u;
    try{ const g=await fetch(u); if(g.ok) return u; }catch(_){ }
  }
  try{ if(await tryHead(filename)) return filename; const g=await fetch(filename); if(g.ok) return filename; }catch(_){ }
  return null;
}
async function loadGeoJSON(url){ const res=await fetch(url); if(!res.ok) throw new Error('Gagal memuat GeoJSON'); return await res.json(); }

// helper untuk cek apakah default marker sudah pin dari header
function defaultIsPin(){
  try{
    const ic=L.Marker.prototype && L.Marker.prototype.options && L.Marker.prototype.options.icon;
    return !!(ic && ic.options && ic.options.className==='svg-pin');
  }catch(_){ return false; }
}
// fallback ikon lokal (jika header belum nempel)
function makeLocalPin(color){
  return L.divIcon({
    className:'svg-pin',
    html:"<svg xmlns='http://www.w3.org/2000/svg' width='25' height='41' viewBox='0 0 25 41'><path d='M12.5 0C5.6 0 0 5.6 0 12.5c0 9.4 12.5 28.5 12.5 28.5S25 21.9 25 12.5C25 5.6 19.4 0 12.5 0z' fill='"+(color||"#EA4335")+"' stroke='#0B1220' stroke-width='1'/><circle cx='12.5' cy='12.5' r='5' fill='#fff'/></svg>",
    iconSize:[25,41], iconAnchor:[12,41], popupAnchor:[1,-34]
  });
}
const LocalPinDefault = makeLocalPin('#EA4335');

function renderThematic(geo, attr, method, classes){
  const COLORS=defaultRamp(classes);
  let BREAKS=[];
  if(method==='quantile'){ const vals=getValues((geo.features||[]),attr); BREAKS=quantiles(vals,classes); }

  function styleByAttr(props){
    const v=props?.[attr];
    if(method==='unique'){
      const key=String(v); if(!styleByAttr._map) styleByAttr._map=new Map();
      if(!styleByAttr._map.has(key)) styleByAttr._map.set(key, styleByAttr._map.size % COLORS.length);
      const idx=styleByAttr._map.get(key);
      return { color:'#555', weight:1, fillColor: COLORS[idx], fillOpacity:0.7 };
    } else {
      const num=Number(v); let bin=0; while(bin<BREAKS.length && num>BREAKS[bin]) bin++;
      return { color:'#555', weight:1, fillColor: COLORS[Math.min(bin, COLORS.length-1)], fillOpacity:0.7 };
    }
  }

  // Untuk Point gunakan L.marker agar pakai pin dari header (bukan circleMarker)
  return L.geoJSON(geo,{
    style:f=>styleByAttr(f.properties||{}),
    pointToLayer:(f, latlng)=> defaultIsPin() ? L.marker(latlng) : L.marker(latlng,{icon:LocalPinDefault}),
    onEachFeature:(f,lyr)=>{
      const p=f.properties||{}; const val=p[attr]; const name=p.name||p.nama||p.desa||p.DESA||'';
      lyr.bindPopup(`<strong>${name||'Fitur'}</strong><br>${attr||'-'}: ${attr?(val??'-'):'-'}`);
    }
  });
}

async function previewNow(){
  clearThematic();

  const attr=document.getElementById('attrInput').value.trim();
  const method=document.getElementById('methodSelect').value;
  const classes=Math.max(2, Math.min(9, parseInt(document.getElementById('classesInput').value||'5',10)));

  /* ---- primary ---- */
  const sel=document.getElementById('layerSelect');
  const opt=sel?.options?.[sel.selectedIndex];
  const filename=opt?.getAttribute('data-fn') || '';
  if (opt && opt.value) {
    const url = await resolveLayerUrl(filename);
    if (url){
      try{
        const geo=await loadGeoJSON(url);
        if(!attr){
          const lyr=L.geoJSON(geo,{
            style:{color:'#555',weight:1,fillOpacity:0.2},
            pointToLayer: (_f, latlng)=> defaultIsPin() ? L.marker(latlng) : L.marker(latlng,{icon:LocalPinDefault})
          }).addTo(map);
          thematicLayer = lyr;
        } else {
          thematicLayer = renderThematic(geo, attr, method, classes).addTo(map);
        }
      }catch(e){ console.warn('Primary load fail',e); }
    }
  }

  /* ---- overlays ---- */
  const overlaySelects = document.querySelectorAll('select[name="overlay_layers[]"]');
  for (const s of overlaySelects) {
    const opt2 = s?.options?.[s.selectedIndex];
    const fn2  = opt2?.getAttribute('data-fn') || '';
    if (!opt2 || !opt2.value) continue;
    const url2 = await resolveLayerUrl(fn2);
    if (!url2) continue;
    try{
      const geo2 = await loadGeoJSON(url2);
      const overlayStyle = { color:'#1f6feb', weight:2, fillOpacity:0.08, fillColor:'#FFD166' };
      const lyr2 = L.geoJSON(geo2, {
        style: (f)=>{
          const gt = f && f.geometry ? f.geometry.type : '';
          if (gt==='LineString'||gt==='MultiLineString') return { color:'#1f6feb', weight:2 };
          return overlayStyle;
        },
        pointToLayer: (_f, latlng)=> defaultIsPin() ? L.marker(latlng) : L.marker(latlng,{icon:LocalPinDefault})
      }).addTo(map);
      overlayPreviewLayers.push(lyr2);
    }catch(e){ console.warn('Overlay load fail',e); }
  }

  // Fit bounds jika ada layer
  const bounds = L.latLngBounds([]);
  if (thematicLayer) try{ bounds.extend(thematicLayer.getBounds()); }catch(_){}
  overlayPreviewLayers.forEach(l => { try{ bounds.extend(l.getBounds()); }catch(_){} });
  try { if (bounds.isValid()) map.fitBounds(bounds, {maxZoom: 12}); } catch(_){}

  // Legend sederhana
  if (thematicLayer) {
    const lg=L.DomUtil.create('div','legend'); lg.innerHTML='<strong>Legenda</strong><br><div>Layer tematik & overlay</div>';
    legendCtrl=L.control({position:'bottomright'}); legendCtrl.onAdd=()=>lg; legendCtrl.addTo(map);
  }
}
document.getElementById('btnPreview')?.addEventListener('click', previewNow);
['layerSelect','attrInput','methodSelect','classesInput','mapCategory'].forEach(id=>{
  const el=document.getElementById(id); el && el.addEventListener('change', ()=>{ previewNow(); });
});
(function initialPreview(){ const sel=document.getElementById('layerSelect'); if(sel && sel.value){ previewNow(); } })();

/* ---- BAWA GAMBAR KANVAS SAAT SUBMIT ---- */
document.getElementById('formTematik')?.addEventListener('submit', (e)=>{
  try{
    const gj = drawnItems.toGeoJSON();
    const hasFeat = !!(gj && Array.isArray(gj.features) && gj.features.length);
    document.getElementById('drawGeo').value = hasFeat ? JSON.stringify(gj) : '';
  }catch(_){
    document.getElementById('drawGeo').value = '';
  }
});

/* ===== Overlay UI builder ===== */
(function(){
  const overlayContainer = document.getElementById('overlayContainer');
  const btnAdd = document.getElementById('btnAddOverlay');
  if (!overlayContainer || !btnAdd) return;

  function makeSelectHtml(){
    return `
      <div class="d-flex gap-2 align-items-center mb-2 overlay-row">
        <select name="overlay_layers[]" class="form-select">
          <option value="">— pilih overlay —</option>
          <?php foreach ($layers as $L): ?>
            <option value="<?= (int)$L['id'] ?>" data-fn="<?= h($L['filename']) ?>">
              #<?= (int)$L['id'] ?> · <?= h($L['name'] ?: $L['filename']) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <button type="button" class="btn btn-sm btn-outline-danger btnDelOverlay" title="Hapus">Hapus</button>
      </div>
    `;
  }

  function wireRow(row){
    const btn = row.querySelector('.btnDelOverlay');
    if (btn) btn.addEventListener('click', ()=> row.remove());
  }

  btnAdd.addEventListener('click', ()=>{
    const wrap = document.createElement('div');
    wrap.innerHTML = makeSelectHtml();
    const row = wrap.firstElementChild;
    overlayContainer.appendChild(row);
    wireRow(row);
  });
})();
</script>

<!-- ====== INTEGRASI POI (Geopoint) – titik pakai pin (seragam dengan header) ====== -->
<script>
(function(){
  'use strict';
  if (!window.L || !window.map || !window.drawnItems) return;

  let poiLayer = null;                  // L.GeoJSON untuk POI
  const selectedIds = new Set();        // id POI terpilih
  const layerById = new Map();          // id -> layer

  function defaultIsPin(){
    try{
      const ic=L.Marker.prototype && L.Marker.prototype.options && L.Marker.prototype.options.icon;
      return !!(ic && ic.options && ic.options.className==='svg-pin');
    }catch(_){ return false; }
  }
  const DefaultIcon = (L.Marker.prototype && L.Marker.prototype.options && L.Marker.prototype.options.icon) || null;
  function makeLocalPin(color){
    return L.divIcon({
      className:'svg-pin',
      html:"<svg xmlns='http://www.w3.org/2000/svg' width='25' height='41' viewBox='0 0 25 41'><path d='M12.5 0C5.6 0 0 5.6 0 12.5c0 9.4 12.5 28.5 12.5 28.5S25 21.9 25 12.5C25 5.6 19.4 0 12.5 0z' fill='"+(color||"#EA4335")+"' stroke='#0B1220' stroke-width='1'/><circle cx='12.5' cy='12.5' r='5' fill='#fff'/></svg>",
      iconSize:[25,41], iconAnchor:[12,41], popupAnchor:[1,-34]
    });
  }
  const LocalPinDefault = makeLocalPin('#EA4335');
  const LocalPinSelected= makeLocalPin('#F59E0B'); // oranye untuk highlight

  function escapeHTML(s){
    return String(s==null?'':s)
      .replace(/&/g,'&amp;').replace(/</g,'&lt;')
      .replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#39;');
  }

  function getIdFromFeature(f){
    const p = (f && f.properties) || {};
    return p.id ?? p.ID ?? p.gid ?? p.GeopointID ?? null;
  }
  function idOrCoordKey(f){
    const id = getIdFromFeature(f);
    if (id != null) return String(id);
    try {
      const c = f.geometry && Array.isArray(f.geometry.coordinates) ? f.geometry.coordinates : null;
      return c ? `${c[0]},${c[1]}` : Math.random().toString(36).slice(2);
    } catch { return Math.random().toString(36).slice(2); }
  }

  function styleMarker(layer){
    const sel = selectedIds.has(layer.__poiId);
    if (sel) {
      layer.setIcon(LocalPinSelected);
    } else {
      if (defaultIsPin() && DefaultIcon) layer.setIcon(DefaultIcon);
      else layer.setIcon(LocalPinDefault);
    }
  }

  function toggleSelect(layer){
    const id = layer.__poiId; if (!id) return;
    if (selectedIds.has(id)) selectedIds.delete(id); else selectedIds.add(id);
    styleMarker(layer);
    updateCounter();
  }
  function updateCounter(){
    const el = document.getElementById('poiCount'); if (el) el.textContent = String(selectedIds.size);
  }

  async function loadPOI(){
    const res = await fetch('/user/geopoint/export_geojson.php', { cache: 'no-store' });
    if (!res.ok) throw new Error('Gagal memuat POI');
    return res.json();
  }

  function buildPOILayer(geo){
    if (poiLayer) { map.removeLayer(poiLayer); poiLayer=null; }
    layerById.clear();

    poiLayer = L.geoJSON(geo, {
      pointToLayer: (f, latlng) => {
        return L.marker(latlng);
      },
      onEachFeature: (f, layer) => {
        const id = idOrCoordKey(f);
        layer.__poiId = id;
        layerById.set(id, layer);

        // set ikon awal
        styleMarker(layer);

        const p = f.properties || {};
        theName:
        /* eslint-disable no-unused-labels */
        '';
        const name = p.nama || p.name || '(tanpa nama)';
        const kat = p.kategori || p.kat || '-';
        layer.bindPopup(`<strong>${escapeHTML(name)}</strong><br>Kategori: ${escapeHTML(String(kat))}<br><em>Klik marker untuk pilih</em>`);
        layer.on('click', () => toggleSelect(layer));
      }
    }).addTo(map);

    try { map.fitBounds(poiLayer.getBounds(), { maxZoom: 12 }); } catch(_){}
    updateCounter();
  }

  function ensurePOILoadedThen(fn){
    if (poiLayer) return void fn();
    loadPOI().then(buildPOILayer).then(fn).catch(()=> alert('Gagal memuat layer POI.'));
  }

  function selectInView(){
    if (!poiLayer) return;
    const b = map.getBounds();
    poiLayer.eachLayer(layer => {
      if (layer.getLatLng && b.contains(layer.getLatLng())) {
        selectedIds.add(layer.__poiId);
        styleMarker(layer);
      }
    });
    updateCounter();
  }

  function addSelectedToCanvas(){
    if (!poiLayer || selectedIds.size === 0) { alert('Belum ada titik terpilih.'); return; }
    let added = 0;
    selectedIds.forEach(id => {
      const lyr = layerById.get(id);
      if (!lyr || !lyr.getLatLng) return;
      const ll = lyr.getLatLng();
      const m = L.marker([ll.lat, ll.lng]); // akan pakai pin default dari header
      m.bindPopup('Titik POI (import)');
      drawnItems.addLayer(m);
      added++;
    });
    if (added) alert(`${added} titik ditambahkan ke Kanvas.`);
  }

  // === UI Control (pojok kanan atas) ===
  const PoiCtrl = L.Control.extend({
    options: { position: 'topright' },
    onAdd: function(){
      const div = L.DomUtil.create('div', 'leaflet-control leaflet-bar');
      div.style.background = '#fff';
      div.style.padding = '8px';
      div.style.minWidth = '180px';
      div.style.lineHeight = '1.2';

      div.innerHTML = `
        <div style="font-weight:600;margin-bottom:6px;">POI (Geopoint)</div>
        <div class="mb-1">
          <button id="btnShowPOI" type="button" class="btn btn-sm btn-outline-primary">Tampilkan POI</button>
        </div>
        <div class="mb-1 small text-muted">Terpilih: <span id="poiCount">0</span> titik</div>
        <div class="d-grid gap-1">
          <button id="btnPickInView" type="button" class="btn btn-sm btn-outline-secondary">Pilih yg di tampilan</button>
          <button id="btnAddToCanvas" type="button" class="btn btn-sm btn-primary">Tambahkan ke Kanvas</button>
        </div>
      `;

      // wire events
      setTimeout(()=>{
        const show = div.querySelector('#btnShowPOI');
        const pick = div.querySelector('#btnPickInView');
        const add  = div.querySelector('#btnAddToCanvas');
        show && show.addEventListener('click', () => ensurePOILoadedThen(()=>{}));
        pick && pick.addEventListener('click', () => ensurePOILoadedThen(selectInView));
        add  && add.addEventListener('click', () => ensurePOILoadedThen(addSelectedToCanvas));
      });

      L.DomEvent.disableClickPropagation(div);
      return div;
    }
  });

  map.addControl(new PoiCtrl());

  // Catatan: handler submit tetap sama — marker hasil import ikut terserialisasi via drawnItems.toGeoJSON()
})();
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
