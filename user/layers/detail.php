<?php
declare(strict_types=1);
error_reporting(E_ALL); ini_set('display_errors','0');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/constants.php';
require_once __DIR__ . '/../includes/auth.php';

if (!isset($conn) && isset($pdo) && $pdo instanceof PDO) { $conn = $pdo; }
if (session_status() !== PHP_SESSION_ACTIVE) session_start();

function h(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

// --- Param id
$id = isset($_GET['id']) && ctype_digit((string)$_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) { http_response_code(400); echo 'Bad request'; exit; }

// --- Deteksi kolom (tahan skema lama/baru)
$hasName       = false;
$hasFilename   = false;
$hasSizeBytes  = false;
$hasUploadedBy = false;
$hasGeojson    = false;
$hasCreatedAt  = false;
$hasUploadedAt = false;

try { $r=$conn->query("SHOW COLUMNS FROM layer_geojson LIKE 'name'");        $hasName      = (bool)($r && $r->fetch(PDO::FETCH_NUM)); } catch(Throwable $e){}
try { $r=$conn->query("SHOW COLUMNS FROM layer_geojson LIKE 'filename'");    $hasFilename  = (bool)($r && $r->fetch(PDO::FETCH_NUM)); } catch(Throwable $e){}
try { $r=$conn->query("SHOW COLUMNS FROM layer_geojson LIKE 'size_bytes'");  $hasSizeBytes = (bool)($r && $r->fetch(PDO::FETCH_NUM)); } catch(Throwable $e){}
try { $r=$conn->query("SHOW COLUMNS FROM layer_geojson LIKE 'uploaded_by'"); $hasUploadedBy= (bool)($r && $r->fetch(PDO::FETCH_NUM)); } catch(Throwable $e){}
try { $r=$conn->query("SHOW COLUMNS FROM layer_geojson LIKE 'geojson'");     $hasGeojson   = (bool)($r && $r->fetch(PDO::FETCH_NUM)); } catch(Throwable $e){}
try { $r=$conn->query("SHOW COLUMNS FROM layer_geojson LIKE 'created_at'");  $hasCreatedAt = (bool)($r && $r->fetch(PDO::FETCH_NUM)); } catch(Throwable $e){}
try { $r=$conn->query("SHOW COLUMNS FROM layer_geojson LIKE 'uploaded_at'"); $hasUploadedAt= (bool)($r && $r->fetch(PDO::FETCH_NUM)); } catch(Throwable $e){}

// --- Susun SELECT dinamis
$cols = ['id'];
$cols[] = $hasName      ? 'name'                    : "CONCAT('Layer #',id) AS name";
$cols[] = $hasFilename  ? 'filename'                : "NULL AS filename";
$cols[] = $hasSizeBytes ? 'size_bytes'              : "NULL AS size_bytes";
$cols[] = $hasUploadedBy? 'uploaded_by'             : "NULL AS uploaded_by";
$cols[] = $hasGeojson   ? 'geojson'                 : "NULL AS geojson";
if ($hasCreatedAt && $hasUploadedAt) { $cols[] = 'COALESCE(created_at,uploaded_at) AS created_at_alias'; }
elseif ($hasCreatedAt)               { $cols[] = 'created_at AS created_at_alias'; }
elseif ($hasUploadedAt)              { $cols[] = 'uploaded_at AS created_at_alias'; }
else                                 { $cols[] = 'NULL AS created_at_alias'; }

$sql = "SELECT ".implode(',', $cols)." FROM layer_geojson WHERE id=:id LIMIT 1";
$st  = $conn->prepare($sql);
$st->bindValue(':id', $id, PDO::PARAM_INT);
$st->execute();
$row = $st->fetch(PDO::FETCH_ASSOC);

if (!$row) { http_response_code(404); echo 'Layer not found'; exit; }

// --- Coba resolve URL file publik (kalau filename ada)
$publicUrl = null;
$filename  = $row['filename'] ?? null;
if ($filename) {
  $filename = (string)$filename;
  $candidates = [
    ['fs' => __DIR__ . '/../../uploads/' . $filename,        'url' => '/uploads/' . $filename],
    ['fs' => __DIR__ . '/../../uploads/geojson/' . $filename,'url' => '/uploads/geojson/' . $filename],
    ['fs' => __DIR__ . '/../../data/geojson/' . $filename,   'url' => '/data/geojson/' . $filename],
  ];
  foreach ($candidates as $c) {
    if (is_file($c['fs'])) { $publicUrl = $c['url']; break; }
  }
}

// --- Utility
function formatBytesSafe($bytes): string {
  $n = (int)$bytes;
  if ($n <= 0) return '0 B';
  $u=['B','KB','MB','GB','TB']; $p=(int)floor(log($n,1024)); $p=min($p,count($u)-1);
  $val=$n/(1<<(10*$p)); return number_format($val,1).' '.$u[$p];
}

include __DIR__ . '/../includes/header.php';
?>
<div class="d-flex align-items-center justify-content-between mb-3">
  <div>
    <h2 class="h4 mb-0">Detail Layer</h2>
    <div class="text-muted small">Informasi lengkap layer untuk persiapan peta tematik.</div>
  </div>
  <div class="btn-group">
    <a href="/user/layers/index.php" class="btn btn-outline-secondary">Kembali</a>
    <a href="/user/layers/preview.php?id=<?= (int)$row['id'] ?>" class="btn btn-outline-primary">Preview</a>
    <a href="/user/projects/tematik_new.php?layer_id=<?= (int)$row['id'] ?>" class="btn btn-primary">Buat Peta Tematik</a>
  </div>
</div>

<div class="row g-3">
  <div class="col-lg-6">
    <div class="card p-3 h-100">
      <h5 class="mb-3">Metadata</h5>
      <div class="table-responsive">
        <table class="table table-sm mb-0 align-middle">
          <tbody>
            <tr><th style="width:180px">ID</th><td>#<?= (int)$row['id'] ?></td></tr>
            <tr><th>Nama</th><td><?= h($row['name'] ?? '(Tanpa Nama)') ?></td></tr>
            <?php if ($filename): ?>
              <tr><th>Filename</th><td><code><?= h($filename) ?></code></td></tr>
            <?php endif; ?>
            <?php if (!empty($row['size_bytes'])): ?>
              <tr><th>Ukuran</th><td><?= h(formatBytesSafe($row['size_bytes'])) ?></td></tr>
            <?php endif; ?>
            <?php if (!empty($row['created_at_alias'])): ?>
              <tr><th>Dibuat</th><td><?= h((string)$row['created_at_alias']) ?></td></tr>
            <?php endif; ?>
            <?php if (!empty($row['uploaded_by'])): ?>
              <tr><th>Diunggah oleh</th><td>#<?= (int)$row['uploaded_by'] ?></td></tr>
            <?php endif; ?>
            <tr><th>Storage</th>
              <td>
                <?php if ($filename && $publicUrl): ?>
                  Berkas (file-based) — <a href="<?= h($publicUrl) ?>" target="_blank" rel="noopener">Download</a>
                <?php elseif ($filename && !$publicUrl): ?>
                  Berkas (file-based) — <span class="text-warning">file tidak ditemukan di /uploads, /uploads/geojson, /data/geojson</span>
                <?php elseif (!empty($row['geojson'])): ?>
                  Inline (kolom <code>geojson</code>)
                <?php else: ?>
                  <span class="text-danger">Tidak ada sumber data terdeteksi</span>
                <?php endif; ?>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div class="alert alert-info small mt-3 mb-0">
        <div class="fw-semibold mb-1">Catatan penyimpanan:</div>
        <div>Viewer & tematik akan mencari GeoJSON di: <code>/uploads/</code>, <code>/uploads/geojson/</code>, <code>/data/geojson/</code>. Jika tidak ditemukan dan kolom <code>geojson</code> ada, akan memakai data inline.</div>
      </div>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="card p-3 h-100">
      <h5 class="mb-3">Ringkas GeoJSON</h5>
      <ul id="metaList" class="mb-3 small"></ul>

      <div class="d-flex gap-2">
        <a href="/user/layers/preview.php?id=<?= (int)$row['id'] ?>" class="btn btn-outline-primary">Lihat di Peta</a>
        <?php if ($publicUrl): ?>
          <a href="<?= h($publicUrl) ?>" target="_blank" rel="noopener" class="btn btn-success">Download GeoJSON</a>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<script>
const PUBLIC_URL = <?= $publicUrl ? json_encode($publicUrl) : 'null' ?>;
const INLINE_GEOJSON = <?= (!$publicUrl && !empty($row['geojson'])) ? json_encode($row['geojson']) : 'null' ?>;

function $li(txt){ const el=document.createElement('li'); el.textContent=txt; return el; }
function showMeta(obj){
  const ul = document.getElementById('metaList'); ul.innerHTML = '';
  if (!obj) { ul.appendChild($li('Tidak ada data GeoJSON.')); return; }
  const type = obj.type || (obj.geometry && obj.geometry.type) || '-';
  ul.appendChild($li('Type: ' + type));

  // Hitung jumlah fitur & tipe geometri
  let featCount = 0;
  const typeCount = {};
  if (Array.isArray(obj.features)) {
    featCount = obj.features.length;
    for (const f of obj.features) {
      const t = (f && f.geometry && f.geometry.type) ? f.geometry.type : (f && f.type) || 'Unknown';
      typeCount[t] = (typeCount[t] || 0) + 1;
    }
  }
  ul.appendChild($li('Features: ' + featCount));
  const types = Object.entries(typeCount).map(([k,v])=>`${k}: ${v}`).join(', ');
  if (types) ul.appendChild($li('Geometry: ' + types));

  // Kunci properti contoh
  if (Array.isArray(obj.features) && obj.features.length) {
    const keys = new Set();
    for (const f of obj.features.slice(0,200)) {
      const p = f && f.properties || {};
      for (const k in p) keys.add(k);
      if (keys.size > 40) break;
    }
    if (keys.size) ul.appendChild($li('Property keys (contoh): ' + Array.from(keys).slice(0,12).join(', ')));
  }
}

(async function init(){
  if (PUBLIC_URL) {
    try {
      const res = await fetch(PUBLIC_URL);
      if (!res.ok) throw new Error('HTTP '+res.status);
      const geo = await res.json();
      showMeta(geo);
      return;
    } catch(e) {
      console.warn('Gagal fetch file, fallback ke inline jika ada', e);
    }
  }
  if (INLINE_GEOJSON) {
    try {
      const geo = JSON.parse(INLINE_GEOJSON);
      showMeta(geo);
      return;
    } catch(e) {
      console.error('GeoJSON inline tidak valid.');
    }
  }
  showMeta(null);
})();
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
