<?php
declare(strict_types=1);
header('Cache-Control: no-store');

require_once __DIR__ . '/../../../includes/config.php';
require_once __DIR__ . '/../../../includes/constants.php';
require_once __DIR__ . '/../../includes/auth.php';

$hasCsrf = is_file(__DIR__ . '/../../../includes/csrf.php');
if ($hasCsrf) require_once __DIR__ . '/../../../includes/csrf.php';

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
function back($m=''){ if($m) $_SESSION['flash']=$m; header('Location: /user/geopoint/index.php'); exit; }

try{
  if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('Method Not Allowed'); }
  if ($hasCsrf && function_exists('csrf_validate_or_die')) csrf_validate_or_die();

  $db = $conn ?? $pdo ?? null; if (!($db instanceof PDO)) back('DB tidak siap.');

  $nama = trim((string)($_POST['nama'] ?? ''));
  $kategori = trim((string)($_POST['kategori'] ?? ''));
  $lat = (float)($_POST['lat'] ?? 0);
  $lng = (float)($_POST['lng'] ?? 0);
  if ($nama==='' || !$lat || !$lng) back('Nama/Koordinat wajib.');

  $st = $db->prepare("INSERT INTO geopoint (nama,kategori,lat,lng) VALUES (?,?,?,?)");
  $st->execute([$nama, $kategori !== '' ? $kategori : null, $lat, $lng]);

  back('Titik berhasil ditambahkan.');
}catch(Throwable $e){
  back('Gagal: '.$e->getMessage());
}
