<?php
declare(strict_types=1);
error_reporting(E_ALL); ini_set('display_errors','0'); // set '1' sementara jika perlu lihat error
header('Cache-Control: no-store');

require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/constants.php';
require_once __DIR__ . '/../includes/auth.php';

if (!isset($conn) && isset($pdo) && $pdo instanceof PDO) { $conn = $pdo; }
if (session_status() !== PHP_SESSION_ACTIVE) session_start();

function h(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

// --- user/role
$userId  = (int)($_SESSION['user_id'] ?? ($_SESSION['user']['id'] ?? 0));
$roleRaw = (string)($_SESSION['role'] ?? '');
$isAdmin = strcasecmp($roleRaw, 'ADMIN') === 0;

// --- search/pagination
$q       = isset($_GET['q']) ? trim((string)$_GET['q']) : '';
$page    = isset($_GET['page']) && ctype_digit((string)$_GET['page']) ? (int)$_GET['page'] : 1;
$page    = max($page, 1);
$perPage = 12;
$offset  = ($page - 1) * $perPage;

// --- helper deteksi kolom tanpa information_schema global
$hasUploadedBy = false;
$hasCreatedAt  = false;
$hasUploadedAt = false;
$hasFilename   = false;
$hasSizeBytes  = false;

try { $r=$conn->query("SHOW COLUMNS FROM layer_geojson LIKE 'uploaded_by'"); $hasUploadedBy=(bool)($r && $r->fetch(PDO::FETCH_NUM)); } catch(Throwable $e){}
try { $r=$conn->query("SHOW COLUMNS FROM layer_geojson LIKE 'created_at'");  $hasCreatedAt =(bool)($r && $r->fetch(PDO::FETCH_NUM)); } catch(Throwable $e){}
try { $r=$conn->query("SHOW COLUMNS FROM layer_geojson LIKE 'uploaded_at'"); $hasUploadedAt=(bool)($r && $r->fetch(PDO::FETCH_NUM)); } catch(Throwable $e){}
try { $r=$conn->query("SHOW COLUMNS FROM layer_geojson LIKE 'filename'");    $hasFilename  =(bool)($r && $r->fetch(PDO::FETCH_NUM)); } catch(Throwable $e){}
try { $r=$conn->query("SHOW COLUMNS FROM layer_geojson LIKE 'size_bytes'");  $hasSizeBytes =(bool)($r && $r->fetch(PDO::FETCH_NUM)); } catch(Throwable $e){}

// --- WHERE (selaras tematik_new)
$where  = [];
$params = [];

if ($hasUploadedBy && !$isAdmin) {
  $where[]        = '(uploaded_by = :uid OR uploaded_by IS NULL OR uploaded_by = 0)';
  $params[':uid'] = $userId;
}

if ($q !== '') {
  if ($hasFilename) {
    $where[]    = '(name LIKE :q OR filename LIKE :q)';
  } else {
    $where[]    = '(name LIKE :q)';
  }
  $params[':q'] = "%{$q}%";
}

$whereSql = $where ? ('WHERE '.implode(' AND ', $where)) : '';

// --- tanggal dinamis (jika kolomnya ada)
$dateExpr = 'NULL';
if ($hasCreatedAt && $hasUploadedAt)     $dateExpr = 'COALESCE(created_at, uploaded_at)';
elseif ($hasCreatedAt)                   $dateExpr = 'created_at';
elseif ($hasUploadedAt)                  $dateExpr = 'uploaded_at';

$orderExpr = ($dateExpr !== 'NULL') ? ($dateExpr.' DESC, id DESC') : 'id DESC';

// --- hitung total
$sqlCount = "SELECT COUNT(*) FROM layer_geojson {$whereSql}";
$stCount  = $conn->prepare($sqlCount);
foreach ($params as $k=>$v) $stCount->bindValue($k, $v);
$stCount->execute();
$total      = (int)$stCount->fetchColumn();
$totalPages = (int)ceil($total / $perPage);

// --- SELECT dinamis
$selCols = [
  'id',
  'name'
];
$selCols[] = $hasFilename  ? 'filename'                  : "NULL AS filename";
$selCols[] = $hasSizeBytes ? 'size_bytes'                : "NULL AS size_bytes";
$selCols[] = ($dateExpr!=='NULL') ? ($dateExpr.' AS created_at_alias') : 'NULL AS created_at_alias';
$selCols[] = $hasUploadedBy ? 'uploaded_by'              : 'NULL AS uploaded_by';

$sqlList = "SELECT ".implode(',', $selCols)."
            FROM layer_geojson
            {$whereSql}
            ORDER BY {$orderExpr}
            LIMIT :limit OFFSET :offset";
$stList = $conn->prepare($sqlList);
foreach ($params as $k=>$v) $stList->bindValue($k, $v);
$stList->bindValue(':limit',  $perPage, PDO::PARAM_INT);
$stList->bindValue(':offset', $offset,  PDO::PARAM_INT);
$stList->execute();
$rows = $stList->fetchAll(PDO::FETCH_ASSOC) ?: [];

// --- helpers
function formatBytes(int $bytes, int $precision = 1): string {
  if ($bytes <= 0) return '0 B';
  $units = ['B','KB','MB','GB','TB'];
  $pow   = (int)floor(log($bytes, 1024));
  $pow   = min($pow, count($units)-1);
  $val   = $bytes / (1 << (10*$pow));
  return number_format($val, $precision).' '.$units[$pow];
}
function buildUrl(array $overrides=[]): string {
  $params = $_GET;
  foreach ($overrides as $k=>$v) { if ($v===null) unset($params[$k]); else $params[$k]=$v; }
  $qs = http_build_query($params);
  return strtok($_SERVER['REQUEST_URI'],'?').($qs?('?'.$qs):'');
}

include __DIR__ . '/../includes/header.php';
?>

<!-- HEADER HALAMAN (TEKS PUTIH DI BACKGROUND GELAP) -->
<div class="page-header-dark mb-3">
  <h2 class="h4 mb-1">Layer GeoJSON</h2>
  <p class="text-muted small mb-0">
    Daftar layer berkas GeoJSON yang dapat digunakan untuk Peta Tematik dan visualisasi spasial lainnya.
  </p>
</div>

<!-- BAR AKSI UTAMA -->
<div class="d-flex align-items-center justify-content-between mb-3">
  <div class="text-secondary small page-header-dark">
    <span>Total layer: <strong><?= (int)$total ?></strong></span>
  </div>
  <div class="btn-group">
    <a href="/user/layers/upload.php" class="btn btn-primary btn-sm">
      + Upload GeoJSON
    </a>
    <a href="/user/projects/tematik_new.php" class="btn btn-outline-light btn-sm">
      Buat Peta Tematik
    </a>
  </div>
</div>

<!-- FORM PENCARIAN -->
<div class="card bg-white border-0 shadow-sm mb-3">
  <div class="card-body">
    <form method="get" class="row g-2 align-items-end" autocomplete="off">
      <div class="col-md-9">
        <label class="form-label">Pencarian Layer</label>
        <input
          type="text"
          class="form-control"
          name="q"
          value="<?= h($q) ?>"
          placeholder="Cari nama layer atau filename..."
        >
      </div>
      <div class="col-md-3 d-grid">
        <button class="btn btn-outline-primary" type="submit">Cari</button>
      </div>
    </form>
    <?php if ($q !== ''): ?>
      <div class="form-text mt-1">
        Hasil pencarian untuk: <strong>"<?= h($q) ?>"</strong>
        <a href="<?= h(buildUrl(['q' => null, 'page' => null])) ?>">Reset</a>
      </div>
    <?php endif; ?>
  </div>
</div>

<!-- DAFTAR LAYER -->
<div class="card bg-white border-0 shadow-sm mb-3">
  <div class="card-header">
    <h5 class="mb-0">Daftar Layer GeoJSON</h5>
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-sm table-hover align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th style="width:80px;">ID</th>
            <th>Nama / Filename</th>
            <th style="width:120px;">Ukuran</th>
            <th style="width:180px;">Dibuat</th>
            <th style="width:260px;">Aksi</th>
          </tr>
        </thead>
        <tbody>
        <?php if (!$rows): ?>
          <tr>
            <td colspan="5" class="text-center text-muted py-4">
              Belum ada layer yang tersimpan.
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td class="text-muted">#<?= (int)$r['id'] ?></td>
              <td>
                <div class="fw-semibold"><?= h($r['name'] ?: '(Tanpa Nama)') ?></div>
                <?php if ($hasFilename): ?>
                  <div class="text-muted small"><?= h((string)$r['filename']) ?></div>
                <?php endif; ?>
              </td>
              <td>
                <?= $hasSizeBytes ? formatBytes((int)$r['size_bytes']) : '-' ?>
              </td>
              <td class="text-muted small">
                <?= h($r['created_at_alias'] ?? '-') ?>
              </td>
              <td>
                <div class="d-flex flex-wrap gap-2">
                  <a class="btn btn-sm btn-outline-primary" href="/user/layers/preview.php?id=<?= (int)$r['id'] ?>">
                    Preview
                  </a>
                  <a class="btn btn-sm btn-outline-secondary" href="/user/layers/detail.php?id=<?= (int)$r['id'] ?>">
                    Detail
                  </a>
                  <a class="btn btn-sm btn-success" href="/user/projects/tematik_new.php?layer_id=<?= (int)$r['id'] ?>">
                    Peta Tematik
                  </a>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <?php if ($totalPages > 1): ?>
    <div class="card-footer bg-white border-0">
      <nav aria-label="Pagination">
        <ul class="pagination justify-content-center mb-0">
          <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
            <a class="page-link" href="<?= h(buildUrl(['page' => max(1, $page - 1)])) ?>" aria-label="Sebelumnya">
              <span aria-hidden="true">&laquo;</span>
            </a>
          </li>
          <?php
          $start = max(1, $page - 2);
          $end   = min($totalPages, $page + 2);
          for ($i=$start; $i<=$end; $i++): ?>
            <li class="page-item <?= $i === $page ? 'active' : '' ?>">
              <a class="page-link" href="<?= h(buildUrl(['page' => $i])) ?>"><?= $i ?></a>
            </li>
          <?php endfor; ?>
          <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
            <a class="page-link" href="<?= h(buildUrl(['page' => min($totalPages, $page + 1)])) ?>" aria-label="Berikutnya">
              <span aria-hidden="true">&raquo;</span>
            </a>
          </li>
        </ul>
      </nav>
    </div>
  <?php endif; ?>
</div>

<!-- CATATAN / INFO -->
<div class="card bg-white border-0 shadow-sm mt-3">
  <div class="card-body small">
    <div class="fw-semibold mb-1">Catatan Penggunaan Layer:</div>
    <ul class="mb-0">
      <li>Upload layer hanya melalui halaman <a href="/user/layers/upload.php" class="link-primary">Upload GeoJSON</a>.</li>
      <li>Viewer dan Peta Tematik akan mencari berkas di direktori: <code>/uploads/</code>, <code>/uploads/geojson/</code>, dan <code>/data/geojson/</code>.</li>
    </ul>
  </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
