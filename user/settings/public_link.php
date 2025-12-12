<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/csrf.php';
header('Cache-Control: no-store');

if (empty($_SESSION['user_id'])) { 
  header('Location: /login.php'); 
  exit; 
}

$userId = (int)$_SESSION['user_id'];

// Ambil data user
$u = $conn->prepare('SELECT share_slug, share_title, share_description, name, username FROM users WHERE id = :id LIMIT 1');
$u->execute([':id'=>$userId]);
$row = $u->fetch(PDO::FETCH_ASSOC) ?: ['share_slug'=>'','share_title'=>'','share_description'=>''];

function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

// Include header
include __DIR__ . '/../includes/header.php';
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

<div class="container py-4" style="max-width:820px;">

  <h3 class="fw-bold mb-3">Pengaturan Link Publik Desa</h3>
  <p class="text-muted mb-4">
    Atur alamat halaman publik desa yang dapat dibagikan ke masyarakat.
  </p>

  <div class="card shadow-sm border-0">
    <div class="card-body p-4">

      <form method="post" action="/user/settings/actions/public_link_save.php">
        <?= csrf_field(); ?>

        <!-- SLUG -->
        <div class="mb-3">
          <label class="form-label fw-semibold">Slug (unik)</label>
          <input 
            name="slug" 
            required 
            pattern="[a-z0-9\-]{3,64}" 
            value="<?= h($row['share_slug']) ?>" 
            class="form-control"
            placeholder="contoh: neglasari"
          >
          <div class="form-text">
            Slug digunakan sebagai akhir URL publik.  
            Contoh: <code>/p/neglasari</code>
          </div>
        </div>

        <!-- JUDUL -->
        <div class="mb-3">
          <label class="form-label fw-semibold">Judul Halaman</label>
          <input 
            name="title" 
            maxlength="120" 
            value="<?= h($row['share_title']) ?>" 
            class="form-control"
            placeholder="contoh: Peta Desa Neglasari"
          >
        </div>

        <!-- DESKRIPSI -->
        <div class="mb-3">
          <label class="form-label fw-semibold">Deskripsi Halaman</label>
          <textarea 
            name="desc" 
            rows="4" 
            class="form-control"
            placeholder="Deskripsi singkat halaman publik..."><?= h($row['share_description']) ?></textarea>
        </div>

        <!-- BUTTONS -->
        <div class="mt-4 d-flex flex-wrap gap-2">
          <button type="submit" class="btn btn-primary px-4">
            Simpan Pengaturan
          </button>

          <?php if ($row['share_slug']): ?>
            <a href="/p/<?= h($row['share_slug']) ?>" class="btn btn-outline-primary px-4" target="_blank">
              Buka Halaman Publik
            </a>
          <?php endif; ?>
        </div>
      </form>

    </div>
  </div>

</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
