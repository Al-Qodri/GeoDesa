<?php
declare(strict_types=1);

/**
 * User > Pekerjaan > Actions > create.php
 * - Buat proyek peta baru milik user yang sedang login.
 * - POST-only, CSRF di baris pertama, guard ROLE_USER.
 * - Output: flash message + redirect (ke detail proyek).
 */

require_once __DIR__ . '/../../../includes/csrf.php';    // 🔐 start session
csrf_validate_or_die();                                   // ✅ WAJIB PALING AWAL

require_once __DIR__ . '/../../../includes/config.php';   // $conn (PDO)
require_once __DIR__ . '/../../../includes/constants.php';
require_once __DIR__ . '/../../includes/auth.php';        // guard ROLE_USER

// util flash + redirect
if (!function_exists('flash_redirect')) {
  function flash_redirect(string $msg, string $to): void {
    if (session_status() !== PHP_SESSION_ACTIVE) session_start();
    $_SESSION['flash'] = $msg;
    header('Location: ' . $to); exit;
  }
}

$userId = (int)($_SESSION['user_id'] ?? 0);
if ($userId <= 0) {
  header('Location: /user/login.php'); exit;
}

// Validasi input
$name = trim((string)($_POST['name'] ?? ''));
$name = preg_replace('/\s+/u', ' ', $name);
$desc = trim((string)($_POST['description'] ?? ''));

if ($name === '' || mb_strlen($name) < 3 || mb_strlen($name) > 190) {
  flash_redirect('Nama proyek tidak valid (3–190 karakter).', '/user/pekerjaan/index.php');
}
if ($desc !== '' && mb_strlen($desc) > 1000) {
  flash_redirect('Deskripsi terlalu panjang (maks 1000 karakter).', '/user/pekerjaan/index.php');
}

if (!($conn instanceof PDO)) {
  flash_redirect('Database belum siap.', '/user/pekerjaan/index.php');
}

// Pastikan tabel minimal ada (aman untuk hosting baru)
$conn->exec("CREATE TABLE IF NOT EXISTS projects (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  owner_id    BIGINT UNSIGNED NOT NULL,
  name        VARCHAR(190) NOT NULL,
  description TEXT NULL,
  status      ENUM('draft','review','approved','published','archived') NOT NULL DEFAULT 'draft',
  bbox        VARCHAR(255) NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_owner (owner_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

try {
  $st = $conn->prepare("INSERT INTO projects (owner_id, name, description, status) VALUES (?, ?, ?, 'draft')");
  $st->execute([$userId, $name, ($desc !== '' ? $desc : null)]);
  $projectId = (int)$conn->lastInsertId();
} catch (Throwable $e) {
  error_log('[projects.create] '.$e->getMessage());
  flash_redirect('Gagal membuat proyek.', '/user/pekerjaan/index.php');
}

flash_redirect("Proyek '{$name}' berhasil dibuat.", '/user/pekerjaan/detail.php?id='.$projectId);
