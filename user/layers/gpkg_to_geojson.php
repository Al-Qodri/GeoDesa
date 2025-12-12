<?php
/**
 * /user/layers/gpkg_to_geojson.php
 * Konverter GPKG → GeoJSON (per-layer) dengan error handling kuat (tanpa 500).
 */

error_reporting(E_ALL); ini_set('display_errors','0');
header('Cache-Control: no-store');
header('Content-Type: text/html; charset=UTF-8');

// ==== Include aman ====
function safe_require($p){ return file_exists($p) ? (require_once $p) : false; }
safe_require(__DIR__ . '/../../includes/config.php');
safe_require(__DIR__ . '/../../includes/constants.php');
safe_require(__DIR__ . '/../../includes/csrf.php');   // optional; akan di-guard
$hasAuth = safe_require(__DIR__ . '/../includes/auth.php'); // optional

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (!isset($conn) && isset($pdo) && $pdo instanceof PDO) { $conn = $pdo; }

function h(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8'); }
function out($type,$msg){ echo '<div class="alert alert-'.h($type).'">'.h($msg).'</div>'; }
function hasCol(PDO $conn, string $table, string $col): bool {
  try { $q=$conn->prepare("SHOW COLUMNS FROM {$table} LIKE :c"); $q->execute([':c'=>$col]); return (bool)$q->fetch(PDO::FETCH_NUM); }
  catch(Throwable $e){ return false; }
}
function which(string $bin): ?string {
  if (!function_exists('shell_exec')) return null;
  $cmd = 'command -v ' . escapeshellarg($bin) . ' 2>/dev/null';
  $path = trim((string)@shell_exec($cmd));
  return $path !== '' ? $path : null;
}

// ==== State dasar ====
$userId = $_SESSION['user_id'] ?? ($_SESSION['user']['id'] ?? null);
$uid = $userId ? (int)$userId : null;
$docRoot = rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
$uploadsDir = $docRoot ? ($docRoot.'/uploads') : '';
$geojsonDir = $uploadsDir ? ($uploadsDir.'/geojson') : '';

// ==== Header UI sederhana (aman meski header.php tidak ada) ====
$hdr = __DIR__ . '/../includes/header.php';
if (file_exists($hdr)) include $hdr;
else echo '<!doctype html><meta charset="utf-8"><title>GPKG → GeoJSON</title><link rel="stylesheet" href="/assets/bootstrap.min.css"><div class="container-fluid py-3">';

?>
<div class="container-fluid py-3" style="max-width:920px">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h5 mb-0">Konverter GPKG → GeoJSON</h1>
    <a href="/user/projects/index.php" class="btn btn-sm btn-outline-secondary">Kembali</a>
  </div>

  <?php
  // ==== Cek lingkungan (tanpa fatal) ====
  if ($docRoot === '') out('danger','DOCUMENT_ROOT tidak terdeteksi.');
  if ($uploadsDir === '') out('warning','Folder /uploads tidak terdeteksi dari DOCUMENT_ROOT.');
  if ($geojsonDir !== '' && !is_dir($geojsonDir)) {
    @mkdir($geojsonDir, 0755, true);
  }
  if ($geojsonDir !== '' && !is_dir($geojsonDir)) out('danger','Gagal membuat folder /uploads/geojson.');
  if ($geojsonDir !== '' && !is_writable($geojsonDir)) out('warning','Folder /uploads/geojson tidak dapat ditulis.');

  $ogr2ogr = which('ogr2ogr');
  $ogrinfo = which('ogrinfo');
  if (!$ogr2ogr || !$ogrinfo) {
    out('warning','GDAL belum terdeteksi (ogr2ogr/ogrinfo). Konversi tidak bisa jalan sampai GDAL tersedia.');
  }
  ?>

  <div class="card shadow-sm mb-3">
    <div class="card-header">Upload / Pilih File GPKG</div>
    <div class="card-body">
      <form method="post" enctype="multipart/form-data" autocomplete="off">
        <?php
        // CSRF field (opsional)
        $rendered = '';
        if (function_exists('csrf_field')) { $tmp = csrf_field(); if (is_string($tmp)) $rendered = $tmp; }
        elseif (function_exists('csrf_input')) { $tmp = csrf_input(); if (is_string($tmp)) $rendered = $tmp; }
        if ($rendered) echo $rendered;
        ?>

        <div class="mb-3">
          <label class="form-label">Upload File (.gpkg)</label>
          <input type="file" name="gpkg_file" class="form-control" accept=".gpkg,application/geopackage+sqlite,application/octet-stream">
          <div class="form-text">Atau isi path absolute file di server di bawah.</div>
        </div>

        <div class="mb-3">
          <label class="form-label">Atau Path di Server</label>
          <input type="text" name="gpkg_path" class="form-control" placeholder="/path/to/data.gpkg">
        </div>

        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label">Target CRS</label>
            <input type="text" name="target_epsg" class="form-control" value="EPSG:4326">
          </div>
          <div class="col-md-6">
            <label class="form-label">Prefix Nama Output</label>
            <input type="text" name="name_prefix" class="form-control" placeholder="opsional, mis: desa_bogor">
          </div>
        </div>

        <div class="form-check mt-3">
          <input class="form-check-input" type="checkbox" id="rfc" name="rfc7946" checked>
          <label class="form-check-label" for="rfc">Gunakan RFC7946 (direkomendasikan untuk web)</label>
        </div>

        <div class="mt-3 d-flex gap-2">
          <button class="btn btn-primary" type="submit">Konversi</button>
          <a href="/user/layers/upload.php" class="btn btn-outline-secondary">Upload GeoJSON</a>
        </div>
      </form>
    </div>
  </div>

<?php
// ==== Handler POST dengan guard ketat (tanpa fatal) ====
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  // CSRF (jika ada)
  if (function_exists('csrf_validate_or_die')) {
    try { csrf_validate_or_die(); }
    catch(Throwable $e){ out('danger','CSRF tidak valid.'); echo '</div>'; include __DIR__ . '/../includes/footer.php'; exit; }
  }

  // Cek GDAL
  if (!$ogr2ogr || !$ogrinfo) {
    out('danger','GDAL tidak tersedia (ogr2ogr/ogrinfo tidak terdeteksi atau shell_exec dimatikan). Hubungi admin untuk mengaktifkan GDAL.');
    echo '</div>'; include __DIR__ . '/../includes/footer.php'; exit;
  }

  // Ambil input
  $target = trim((string)($_POST['target_epsg'] ?? 'EPSG:4326')) ?: 'EPSG:4326';
  $namePrefix = trim((string)($_POST['name_prefix'] ?? ''));
  $useRFC = isset($_POST['rfc7946']);

  // File sumber
  $gpkgPath = null;
  if (!empty($_FILES['gpkg_file']['name']) && is_uploaded_file($_FILES['gpkg_file']['tmp_name'])) {
    $up = $_FILES['gpkg_file'];
    $extOk = (strtolower(pathinfo($up['name'], PATHINFO_EXTENSION)) === 'gpkg');
    if (!$extOk) { out('danger','Ekstensi harus .gpkg'); echo '</div>'; include __DIR__ . '/../includes/footer.php'; exit; }
    $tmpDir = sys_get_temp_dir();
    $dest = rtrim($tmpDir,'/').'/gpkg_'.time().'_'.mt_rand(1000,9999).'.gpkg';
    if (!@move_uploaded_file($up['tmp_name'], $dest)) { out('danger','Gagal memindahkan file upload'); echo '</div>'; include __DIR__ . '/../includes/footer.php'; exit; }
    $gpkgPath = $dest;
  } else {
    $p = trim((string)($_POST['gpkg_path'] ?? ''));
    if ($p !== '' && is_file($p) && is_readable($p)) $gpkgPath = $p;
  }

  if (!$gpkgPath) { out('danger','Mohon upload .gpkg atau isi path valid.'); echo '</div>'; include __DIR__ . '/../includes/footer.php'; exit; }
  if ($geojsonDir === '' || !is_dir($geojsonDir) || !is_writable($geojsonDir)) {
    out('danger','Folder /uploads/geojson belum siap (tidak ada / tidak writable).');
    echo '</div>'; include __DIR__ . '/../includes/footer.php'; exit;
  }

  // List layer
  $cmdInfo = escapeshellcmd($ogrinfo) . ' -so -q ' . escapeshellarg($gpkgPath) . ' 2>&1';
  $info = (string)@shell_exec($cmdInfo);
  if ($info === '') { out('danger','Gagal membaca isi GPKG (ogrinfo tidak mengembalikan output).'); echo '</div>'; include __DIR__ . '/../includes/footer.php'; exit; }

  $layers = [];
  foreach (explode("\n", $info) as $line) {
    if (preg_match('~^\s*\d+\s*:\s*([^\s]+)\s*\(([^)]+)\)~', $line, $m)) {
      $layers[] = ['name'=>$m[1], 'geom'=>$m[2]];
    }
  }
  if (!$layers) {
    out('danger','Tidak ada layer terdeteksi di file GPKG.');
    echo '<pre class="small">'.h($info).'</pre>';
    echo '</div>'; include __DIR__ . '/../includes/footer.php'; exit;
  }

  // Opsi konversi
  $lcos = [];
  if ($useRFC) $lcos[] = 'RFC7946=YES';
  $lcoPart = $lcos ? (' -lco ' . implode(' -lco ', array_map('escapeshellarg', $lcos)) . ' ') : ' ';

  // Kolom opsional DB
  $hasUploadedBy = ($conn ?? null) instanceof PDO ? hasCol($conn,'layer_geojson','uploaded_by') : false;
  $hasSizeBytes  = ($conn ?? null) instanceof PDO ? hasCol($conn,'layer_geojson','size_bytes')  : false;
  $hasCreatedAt  = ($conn ?? null) instanceof PDO ? hasCol($conn,'layer_geojson','created_at')  : false;

  // Konversi per-layer
  $ts = time(); $rand = random_int(100000000, 999999999);
  $results = [];

  foreach ($layers as $i => $L) {
    $lname = $L['name'];
    $lnameSafe = preg_replace('~[^a-zA-Z0-9_\-]+~', '_', $lname);
    $prefix = $namePrefix !== '' ? $namePrefix.'_' : '';
    $outfile = sprintf('%d_%d_%s%s.geojson', $ts, $rand + $i, $prefix, $lnameSafe);
    $absOut  = $geojsonDir . '/' . $outfile;
    $public  = '/uploads/geojson/' . rawurlencode($outfile);

    $cmd = escapeshellcmd($ogr2ogr)
      . ' -f GeoJSON'
      . ' -t_srs ' . escapeshellarg($target)
      . $lcoPart
      . ' ' . escapeshellarg($absOut)
      . ' ' . escapeshellarg($gpkgPath)
      . ' ' . escapeshellarg($lname)
      . ' 2>&1';

    $outConv = (string)@shell_exec($cmd);
    $ok = is_file($absOut) && filesize($absOut) > 0;
    $size = $ok ? filesize($absOut) : 0;
    $dbId = null;

    // Insert DB (jika koneksi ada)
    if ($ok && ($conn ?? null) instanceof PDO) {
      try {
        $dispName = $namePrefix !== '' ? ($namePrefix.' / '.$lname) : $lname;
        $cols = ['name','filename']; $vals = [':n',':f']; $bind = [':n'=>$dispName, ':f'=>$outfile];
        if ($hasSizeBytes)  { $cols[]='size_bytes';  $vals[]=':s';  $bind[':s']=(int)$size; }
        if ($hasUploadedBy && $uid!==null) { $cols[]='uploaded_by'; $vals[]=':u'; $bind[':u']=(int)$uid; }
        if ($hasCreatedAt)  { $cols[]='created_at'; $vals[]='NOW()'; }

        $sql = 'INSERT INTO layer_geojson ('.implode(',',$cols).') VALUES ('.implode(',',$vals).')';
        $st = $conn->prepare($sql); $st->execute($bind);
        $dbId = (int)$conn->lastInsertId();
      } catch(Throwable $e) { /* silent */ }
    }

    $results[] = [
      'layer'=>$lname,'geom'=>$L['geom'],'ok'=>$ok,'size'=>$size,
      'file'=>$outfile,'url'=>$public,'cmd'=>$cmd,'cmdout'=>$outConv,'db_id'=>$dbId,
    ];
  }

  echo '<div class="card shadow-sm mb-3"><div class="card-header">Hasil Konversi</div><div class="card-body">';
  $okc=0;
  foreach($results as $r){
    if ($r['ok']) $okc++;
    echo '<div class="border rounded p-2 mb-2">';
    echo '<div><strong>Layer:</strong> '.h($r['layer']).' <span class="text-muted">('.h($r['geom']).')</span></div>';
    if ($r['ok']) {
      echo '<div>✅ Berhasil → <a href="'.h($r['url']).'" target="_blank">'.h($r['file']).'</a> <span class="text-muted">('.number_format($r['size']).' bytes)</span>';
      if ($r['db_id']) echo ' · <span class="text-success">DB id: '.(int)$r['db_id'].'</span>';
      echo '</div>';
    } else {
      echo '<div>❌ Gagal konversi</div>';
      echo '<details class="mt-1"><summary class="small">Detail</summary><pre class="small">'.h($r['cmd'])."\n\n".h($r['cmdout']).'</pre></details>';
    }
    echo '</div>';
  }
  echo $okc>0 ? '<div class="alert alert-success">Selesai. '.$okc.' layer berhasil dikonversi.</div>' : '<div class="alert alert-danger">Semua konversi gagal. Lihat detail untuk pesan GDAL.</div>';
  echo '<div class="d-flex gap-2"><a class="btn btn-sm btn-primary" href="/user/layers/upload.php">Upload GeoJSON</a> <a class="btn btn-sm btn-outline-secondary" href="/user/projects/tematik_new.php">Buat Peta Tematik</a></div>';
  echo '</div></div>';
}
?>

</div>
<?php
$ft = __DIR__ . '/../includes/footer.php';
if (file_exists($ft)) include $ft; else echo '</div>';
