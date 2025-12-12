<?php
declare(strict_types=1);

/**
 * Admin > Anggota > Actions > verify.php
 * - Toggle status user: active <-> inactive
 * - POST-only, CSRF di baris pertama, guard admin
 */

require_once __DIR__ . '/../../../includes/csrf.php';   // 🔐 start session
csrf_validate_or_die();                                  // ✅ WAJIB PALING AWAL

require_once __DIR__ . '/../../../includes/config.php';  // $conn (PDO)
require_once __DIR__ . '/../../../includes/constants.php';
require_once __DIR__ . '/../../includes/auth.php';       // guard ROLE_ADMIN

// util flash + redirect
if (!function_exists('flash_redirect')) {
  function flash_redirect(string $msg, string $to): void {
    if (session_status() !== PHP_SESSION_ACTIVE) session_start();
    $_SESSION['flash'] = $msg;
    header('Location: ' . $to); exit;
  }
}

$id = (int)($_POST['id'] ?? 0);
$to = (string)($_POST['to'] ?? '');

$redirectDetail = '/admin/anggota/detail.php?id=' . $id;
$redirectIndex  = '/admin/anggota/index.php';

if ($id <= 0) {
  flash_redirect('Parameter tidak valid.', $redirectIndex);
}
if ($to !== STATUS_ACTIVE && $to !== STATUS_INACTIVE) {
  flash_redirect('Status tujuan tidak dikenali.', $redirectDetail);
}

if (!($conn instanceof PDO)) {
  flash_redirect('Database belum siap.', $redirectDetail);
}

// Pastikan tabel ada (aman untuk hosting baru)
$conn->exec("CREATE TABLE IF NOT EXISTS users (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name           VARCHAR(120)    NOT NULL DEFAULT '',
  email          VARCHAR(190)    NOT NULL,
  password_hash  VARCHAR(255)    NOT NULL,
  role           ENUM('admin','user') NOT NULL DEFAULT 'user',
  status         ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_user_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

// Cek user ada & role user
$st = $conn->prepare("SELECT id, name, status FROM users WHERE id=? AND role='user' LIMIT 1");
$st->execute([$id]);
$row = $st->fetch(PDO::FETCH_ASSOC);
if (!$row) {
  flash_redirect('Anggota tidak ditemukan.', $redirectIndex);
}

if ($row['status'] === $to) {
  flash_redirect('Status sudah ' . $to . '.', $redirectDetail);
}

// Update status
$st = $conn->prepare("UPDATE users SET status=?, updated_at=CURRENT_TIMESTAMP WHERE id=? AND role='user'");
$st->execute([$to, $id]);

flash_redirect("Status akun '{$row['name']}' diubah menjadi {$to}.", $redirectDetail);
