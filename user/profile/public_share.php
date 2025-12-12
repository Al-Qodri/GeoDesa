<?php
declare(strict_types=1);
header('Cache-Control: no-store');
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../includes/auth.php'; // pastikan set $_SESSION['user_id']

if (!isset($conn) || !($conn instanceof PDO)) { http_response_code(500); exit('DB not ready'); }
if (empty($_SESSION['user_id'])) { header('Location: /login.php'); exit; }
$uid = (int)$_SESSION['user_id'];

function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

// ambil nilai saat ini
$row = ['share_slug'=>null,'share_title'=>null,'share_description'=>null];
try {
  $st = $conn->prepare('SELECT share_slug, share_title, share_description FROM users WHERE id = :id LIMIT 1');
  $st->execute([':id'=>$uid]);
  $row = $st->fetch(PDO::FETCH_ASSOC) ?: $row;
} catch (Throwable $e) {}

$slug = (string)($row['share_slug'] ?? '');
$pubUrl = ($slug!=='')
  ? (( (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off')?'https':'http' )
     .'://'.($_SERVER['HTTP_HOST'] ?? 'localhost').'/p/'.rawurlencode($slug))
  : '';
include __DIR__ . '/../includes/header.php';
?>
<h2 class="h4 mb-3">Pengaturan Link Publik</h2>

<div class="card p-3">
  <p class="text-muted mb-3" style="color:#e5e7eb !important">
    Atur tautan publik halaman desa Anda. Slug hanya huruf kecil, angka, dan tanda hubung (3–64 karakter).
  </p>

  <?php if (!empty($_SESSION['errors'])): ?>
    <div class="alert alert-danger"><?= h((string)$_SESSION['errors']) ?></div>
    <?php unset($_SESSION['errors']); ?>
  <?php endif; ?>
  <?php if (!empty($_SESSION['flash'])): ?>
    <div class="alert alert-success"><?= h((string)$_SESSION['flash']) ?></div>
    <?php unset($_SESSION['flash']); ?>
  <?php endif; ?>

  <form method="post" action="/user/profile/actions/public_share_save.php" class="row g-3">
    <?= csrf_field(); ?>
    <div class="col-lg-6">
      <label class="form-label">Slug Publik</label>
      <div class="input-group">
        <span class="input-group-text">/p/</span>
        <input type="text" name="share_slug" class="form-control" placeholder="mis. neglasari"
               value="<?= h($slug) ?>" pattern="[a-z0-9\-]{3,64}">
        <button class="btn btn-outline-light" type="button" id="btnSuggest">Buat Otomatis</button>
      </div>
      <div class="form-text">Contoh hasil: <code id="slugPreview"><?= h($pubUrl ?: '-') ?></code></div>
    </div>

    <div class="col-lg-6">
      <label class="form-label">Judul Halaman</label>
      <input type="text" name="share_title" class="form-control"
             value="<?= h((string)($row['share_title'] ?? '')) ?>" maxlength="120" placeholder="mis. Peta Tematik Desa Neglasari">
    </div>

    <div class="col-12">
      <label class="form-label">Deskripsi Halaman</label>
      <textarea name="share_description" class="form-control" rows="3" placeholder="Deskripsi singkat untuk halaman publik ..."><?= h((string)($row['share_description'] ?? '')) ?></textarea>
    </div>

    <div class="col-12 d-flex gap-2">
      <button type="submit" class="btn btn-primary">Simpan</button>
      <?php if ($pubUrl): ?>
        <a class="btn btn-outline-light" href="<?= h($pubUrl) ?>" target="_blank" rel="noopener">Lihat Halaman Publik</a>
        <button type="button" class="btn btn-outline-light" id="btnCopy">Salin Link</button>
      <?php endif; ?>
    </div>
  </form>
</div>

<script>
  const slugInput = document.querySelector('input[name="share_slug"]');
  const preview = document.getElementById('slugPreview');
  const origin = location.origin;
  function updatePreview(){
    const s = (slugInput.value||'').trim();
    preview.textContent = s ? (origin + '/p/' + s) : '-';
  }
  slugInput?.addEventListener('input', ()=>{
    slugInput.value = slugInput.value.toLowerCase().replace(/[^a-z0-9\-]/g,'').slice(0,64);
    updatePreview();
  });
  updatePreview();

  document.getElementById('btnSuggest')?.addEventListener('click', ()=>{
    // coba ambil dari username/nama di topbar (kalau ada), fallback timestamp
    const raw = (document.querySelector('.userpill span:nth-child(2)')?.textContent || 'desa') + '-' + Date.now().toString(36).slice(-4);
    const s = raw.toLowerCase().normalize("NFKD").replace(/[^\w\- ]+/g,'').replace(/\s+/g,'-').replace(/_/g,'-').replace(/[^a-z0-9\-]/g,'');
    slugInput.value = s.slice(0,64);
    updatePreview();
  });

  document.getElementById('btnCopy')?.addEventListener('click', ()=>{
    const txt = preview.textContent.trim();
    if (!txt || txt === '-') return;
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(txt).then(()=>alert('Link publik disalin'));
    } else {
      const ta=document.createElement('textarea'); ta.value=txt; document.body.appendChild(ta);
      ta.select(); try{ document.execCommand('copy'); alert('Link publik disalin'); }catch(e){ prompt('Salin manual:', txt); }
      ta.remove();
    }
  });
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
