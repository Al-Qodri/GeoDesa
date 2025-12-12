<?php
declare(strict_types=1);
header('Cache-Control: no-store');

require_once __DIR__ . '/../../../includes/config.php';
require_once __DIR__ . '/../../../includes/constants.php';
require_once __DIR__ . '/../../includes/auth.php';
$hasCsrf = is_file(__DIR__ . '/../../../includes/csrf.php');
if ($hasCsrf) require_once __DIR__ . '/../../../includes/csrf.php';

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
function back($m, $id){ $_SESSION['flash']=$m; header('Location: /user/geopoint/edit.php?id='.$id); exit; }

try{
  if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('Method Not Allowed'); }
  if ($hasCsrf && function_exists('csrf_validate_or_die')) csrf_validate_or_die();
  $db = $conn ?? $pdo ?? null; if (!($db instanceof PDO)) throw new RuntimeException('DB tidak siap');

  $id  = (int)($_POST['id'] ?? 0);
  $nama = trim((string)($_POST['nama'] ?? ''));
  $kategori = trim((string)($_POST['kategori'] ?? ''));
  $lat = (float)($_POST['lat'] ?? 0);
  $lng = (float)($_POST['lng'] ?? 0);
  if ($id<=0 || $nama==='' || !$lat || !$lng) back('Data tidak lengkap.', $id);

  $st = $db->prepare("UPDATE geopoint SET nama=?, kategori=?, lat=?, lng=? WHERE id=?");
  $st->execute([$nama, $kategori !== '' ? $kategori : null, $lat, $lng, $id]);

  $_SESSION['flash']='Perubahan disimpan.';
  header('Location: /user/geopoint/index.php'); exit;
}catch(Throwable $e){
  back('Gagal: '.$e->getMessage(), (int)($_POST['id'] ?? 0));
}
