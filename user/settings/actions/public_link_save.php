<?php
declare(strict_types=1);
require_once __DIR__ . '/../../../includes/config.php';
require_once __DIR__ . '/../../../includes/csrf.php';

csrf_require_post();
csrf_validate_or_die($_POST['_csrf'] ?? null);
header('Cache-Control: no-store');

if (empty($_SESSION['user_id'])) { http_response_code(401); exit('Unauthorized'); }
$userId = (int)$_SESSION['user_id'];

$slug = strtolower(trim((string)($_POST['slug'] ?? '')));
$title = trim((string)($_POST['title'] ?? ''));
$desc = trim((string)($_POST['desc'] ?? ''));

if ($slug === '' || !preg_match('/^[a-z0-9\-]{3,64}$/', $slug)) {
  $_SESSION['errors'] = 'Slug hanya huruf kecil, angka, dan tanda hubung (3–64).';
  header('Location: /user/settings/public_link.php'); exit;
}

// pastikan unik untuk user lain
try {
  $q = $conn->prepare('SELECT id FROM users WHERE share_slug = :slug AND id <> :me LIMIT 1');
  $q->execute([':slug'=>$slug, ':me'=>$userId]);
  if ($q->fetch()) {
    $_SESSION['errors'] = 'Slug sudah dipakai. Coba yang lain.';
    header('Location: /user/settings/public_link.php'); exit;
  }

  $st = $conn->prepare('UPDATE users SET share_slug = :slug, share_title = :title, share_description = :desc WHERE id = :id LIMIT 1');
  $st->execute([':slug'=>$slug, ':title'=>$title, ':desc'=>$desc, ':id'=>$userId]);

  $_SESSION['flash'] = 'Link publik disimpan.';
  header('Location: /user/settings/public_link.php'); exit;

} catch (Throwable $e) {
  error_log('[public_link_save] '.$e->getMessage());
  $_SESSION['errors'] = 'Gagal menyimpan. Coba lagi.';
  header('Location: /user/settings/public_link.php'); exit;
}
