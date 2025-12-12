<?php
declare(strict_types=1);
require_once __DIR__ . '/../../../includes/config.php';
require_once __DIR__ . '/../../../includes/csrf.php';

header('Cache-Control: no-store');
if (!isset($conn) || !($conn instanceof PDO)) { http_response_code(500); exit('DB not ready'); }
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['user_id'])) { header('Location: /login.php'); exit; }
$uid = (int)$_SESSION['user_id'];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { http_response_code(405); exit('Method Not Allowed'); }
csrf_validate_or_die(); // sesuai helper kamu (return 403 'invalid csrf' bila gagal)

$slug = strtolower(trim((string)($_POST['share_slug'] ?? '')));
$title = trim((string)($_POST['share_title'] ?? ''));
$desc  = trim((string)($_POST['share_description'] ?? ''));

// validasi slug (boleh kosong = nonaktifkan publik)
if ($slug !== '' && !preg_match('/^[a-z0-9\-]{3,64}$/', $slug)) {
  $_SESSION['errors'] = 'Slug tidak valid. Pakai huruf kecil, angka, dan tanda hubung, 3–64 karakter.';
  header('Location: /user/profile/public_share.php'); exit;
}

// cek unik slug (kalau diisi)
if ($slug !== '') {
  try {
    $cek = $conn->prepare('SELECT id FROM users WHERE share_slug = :s AND id <> :me LIMIT 1');
    $cek->execute([':s'=>$slug, ':me'=>$uid]);
    if ($cek->fetch()) {
      $_SESSION['errors'] = 'Slug sudah digunakan pengguna lain.';
      header('Location: /user/profile/public_share.php'); exit;
    }
  } catch (Throwable $e) {
    $_SESSION['errors'] = 'Gagal memeriksa ketersediaan slug.';
    header('Location: /user/profile/public_share.php'); exit;
  }
}

// simpan
try {
  $st = $conn->prepare('UPDATE users SET share_slug = :s, share_title = :t, share_description = :d WHERE id = :id');
  $st->execute([
    ':s' => ($slug !== '' ? $slug : null),
    ':t' => ($title !== '' ? $title : null),
    ':d' => ($desc  !== '' ? $desc  : null),
    ':id'=> $uid
  ]);
  $_SESSION['flash'] = 'Pengaturan link publik berhasil disimpan.';
} catch (Throwable $e) {
  error_log('[public_share_save] '.$e->getMessage());
  $_SESSION['errors'] = 'Terjadi kesalahan saat menyimpan.';
}

header('Location: /user/profile/public_share.php'); exit;
