<?php
declare(strict_types=1);
error_reporting(E_ALL); ini_set('display_errors','0');
header('Cache-Control: no-store');

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/constants.php';
require_once __DIR__ . '/includes/auth.php';

// alias koneksi
if (!isset($conn) && isset($pdo) && $pdo instanceof PDO) { $conn = $pdo; }

// Ambil info link publik user aktif
$publicUrl = null; $publicTitle = 'Halaman Publik';
try {
  $uid = (int)($_SESSION['user_id'] ?? 0);
  if ($uid > 0 && $conn instanceof PDO) {
    $st = $conn->prepare('SELECT share_slug, share_title FROM users WHERE id = :id LIMIT 1');
    $st->execute([':id' => $uid]);
    if ($row = $st->fetch(PDO::FETCH_ASSOC)) {
      $slug = (string)($row['share_slug'] ?? '');
      $ttl  = (string)($row['share_title'] ?? '');
      if ($slug !== '') {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $publicUrl = $scheme.'://'.$host.'/p/'.rawurlencode($slug);
      }
      if ($ttl !== '') $publicTitle = $ttl;
    }
  }
} catch (Throwable $e) {
  error_log('[dashboard] public link fetch: '.$e->getMessage());
}

include __DIR__ . '/includes/header.php';
?>
<style>
  /* Agar semua teks di area gelap menjadi putih */
  body, 
  .container, 
  .card, 
  label, 
  .form-label, 
  .text-muted,
  h3, h4, h5, h6, p, span {
      color: #ffffff !important;
  }

  /* Form input tetap putih dengan teks hitam */
  input.form-control,
  textarea.form-control {
      background: #ffffff !important;
      color: #000000 !important;
      border: 1px solid #ced4da !important;
  }

  /* Help text biar abu muda (lebih terbaca di background gelap) */
  .form-text {
      color: #e0e0e0 !important;
  }

  /* Card tetap gelap, teks putih */
  .card {
      background: rgba(255, 255, 255, 0.05) !important;
      border: 1px solid rgba(255, 255, 255, 0.2) !important;
  }
</style>

<style>
  .card-section {
    border: 1px solid #e5e7eb !important;
    border-radius: 0.75rem !important;
    box-shadow: 0 4px 14px rgba(0,0,0,.06) !important;
    background: #ffffff !important;
  }
  .card-header-custom {
    background: #f8fafc !important;
    border-bottom: 1px solid #e5e7eb !important;
    padding: 12px 16px !important;
    border-radius: 0.75rem 0.75rem 0 0 !important;
  }
  .card-body-custom {
    padding: 18px 18px 20px !important;
  }
</style>

<div class="container-fluid py-4 px-2 px-md-3">

  <div class="mb-4">
    <h1 class="h4 text-dark fw-bold mb-1">Dashboard Pengguna</h1>
    <p class="text-secondary small mb-0">Ringkasan tautan penting dan akses cepat pengelolaan peta.</p>
  </div>

  <!-- BLOK: LINK PUBLIK -->
  <div class="card card-section mb-4">
    <div class="card-header-custom">
      <strong class="text-dark text-uppercase small">Link Publik Desa</strong>
    </div>

    <div class="card-body card-body-custom">

      <h6 class="fw-semibold text-dark mb-2">
        <?= htmlspecialchars($publicTitle, ENT_QUOTES, 'UTF-8') ?>
      </h6>

      <?php if($publicUrl): ?>
        <div class="d-flex align-items-center flex-wrap gap-2 mb-3">
          <code class="small px-2 py-1 bg-light border rounded user-select-all" id="publink">
            <?= htmlspecialchars($publicUrl, ENT_QUOTES, 'UTF-8') ?>
          </code>
          <span class="badge bg-light text-muted border small">🔗 Link dapat dibagikan</span>
        </div>
      <?php else: ?>
        <div class="text-muted small">Belum diatur.</div>
      <?php endif; ?>

      <div class="d-flex flex-wrap gap-2">
        <?php if($publicUrl): ?>
          <a href="<?= htmlspecialchars($publicUrl) ?>" class="btn btn-outline-primary btn-sm" target="_blank">Buka</a>
          <button class="btn btn-outline-secondary btn-sm" onclick="copyPubLink()">Salin</button>
        <?php endif; ?>
        <a href="/user/settings/public_link.php" class="btn btn-primary btn-sm">
          <?= $publicUrl ? "Ubah Pengaturan" : "Atur Link Publik" ?>
        </a>
      </div>

    </div>
  </div>


  <!-- BLOK DUA KOLOM -->
  <div class="row g-4">

    <!-- Akses Cepat -->
    <div class="col-lg-6">
      <div class="card card-section h-100">

        <div class="card-header-custom">
          <strong class="text-dark">Akses Cepat</strong>
        </div>

        <div class="card-body card-body-custom">
          <p class="text-secondary small mb-3">Menu penting untuk pengelolaan pemetaan desa.</p>

          <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-outline-primary btn-sm" href="/user/peta/index.php">🗺️ Buka Peta</a>
            <a class="btn btn-outline-primary btn-sm" href="/user/geopoint/index.php">📍 Kelola Titik</a>
            <a class="btn btn-outline-primary btn-sm" href="/user/layers/index.php">🧩 Upload GeoJSON</a>
          </div>
        </div>

      </div>
    </div>

    <!-- Petunjuk Ringkas -->
    <div class="col-lg-6">
      <div class="card card-section h-100">

        <div class="card-header-custom">
          <strong class="text-dark">Petunjuk Ringkas</strong>
        </div>

        <div class="card-body card-body-custom">
          <ol class="small text-dark ps-3">
            <li class="mb-2">Upload layer GeoJSON (batas wilayah / tematik).</li>
            <li class="mb-2">Tambahkan titik layanan (POI) lengkap dengan koordinat.</li>
            <li>Buka halaman <strong>Peta</strong> untuk memeriksa atau membagikan peta.</li>
          </ol>
        </div>

      </div>
    </div>

  </div>

</div>

<script>
function copyPubLink(){
  const el = document.getElementById('publink');
  if (!el) return;
  const text = el.textContent;

  if(navigator.clipboard && window.isSecureContext){
      navigator.clipboard.writeText(text)
        .then(()=> alert('Link publik disalin'));
  } else {
      let ta = document.createElement('textarea');
      ta.value = text;
      document.body.appendChild(ta);
      ta.select();
      document.execCommand('copy');
      ta.remove();
      alert('Link publik disalin');
  }
}
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
