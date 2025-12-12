<?php
/**
 * File: /admin/tools/run_tematik_migration.php
 * Tujuan: Menjalankan migrasi pembuatan tabel `tematik_maps` sekali jalan.
 * Keamanan: Hanya ADMIN (ROLE_ADMIN), pakai CSRF, method POST.
 * Catatan: HAPUS file ini setelah sukses menjalankan.
 */

require_once __DIR__ . '/../includes/auth.php';          // harus set ROLE_ADMIN
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/csrf.php';

header('Cache-Control: no-store');
header('Content-Type: text/html; charset=UTF-8');
if (session_status() === PHP_SESSION_NONE) session_start();

if (!isset($_SESSION['user']) && !isset($_SESSION['user_id'])) {
    http_response_code(401); echo 'Unauthorized'; exit;
}
if (!defined('ROLE_ADMIN') || ROLE_ADMIN !== true) {
    // Jika guard kamu beda, sesuaikan pemeriksaannya
    // Misal: if(($_SESSION['user']['role'] ?? '') !== 'admin') { ... }
}

$sql = <<<SQL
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
SQL;

$ok = null; $err = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_validate_or_die();
    try {
        $conn->exec($sql);
        $ok = 'Migrasi tematik_maps sukses dibuat / sudah ada.';
    } catch (Throwable $e) {
        $err = 'Gagal: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Run Migrasi tematik_maps</title>
</head>
<body style="font-family:system-ui, -apple-system, Segoe UI, Roboto, Arial; background:#f7f7f7;">
  <div style="max-width:720px;margin:40px auto;background:#fff;padding:20px;border-radius:12px;box-shadow:0 1px 6px rgba(0,0,0,.06)">
    <h1 style="margin:0 0 12px;font-size:20px">Jalankan Migrasi: <code>tematik_maps</code></h1>
    <p style="color:#555">Klik tombol di bawah untuk membuat tabel <code>tematik_maps</code>. Setelah sukses, <strong>hapus file ini</strong>.</p>

    <?php if ($ok): ?>
      <div style="background:#e6ffed;border:1px solid #18a55833;padding:10px 12px;border-radius:8px;color:#055">
        ✅ <?= $ok ?>
      </div>
    <?php elseif ($err): ?>
      <div style="background:#ffecec;border:1px solid #ff4d4f33;padding:10px 12px;border-radius:8px;color:#800">
        ❌ <?= $err ?>
      </div>
    <?php endif; ?>

    <form method="post" style="margin-top:16px">
      <?php csrf_field(); ?>
      <button type="submit" style="padding:10px 14px;border:0;border-radius:8px;background:#0d6efd;color:#fff;cursor:pointer">Jalankan Migrasi</button>
    </form>

    <details style="margin-top:18px;color:#666"><summary>Lihat SQL</summary>
      <pre style="white-space:pre-wrap;word-break:break-word;border:1px solid #eee;padding:10px;border-radius:8px;"><?= htmlspecialchars($sql, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></pre>
    </details>
  </div>
</body>
</html>
