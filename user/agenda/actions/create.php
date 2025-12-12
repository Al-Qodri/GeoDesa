<?php
// /user/agenda/actions/create.php
declare(strict_types=1);
require_once __DIR__ . '/../../../includes/config.php';
require_once __DIR__ . '/../../../includes/csrf.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { http_response_code(405); exit('Method Not Allowed'); }
csrf_validate_or_die();

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

if (empty($_SESSION['user_id'])) { http_response_code(401); exit('Unauthorized'); }
$userId = (int)$_SESSION['user_id'];

$title = trim((string)($_POST['title'] ?? ''));
$dateS = trim((string)($_POST['date_start'] ?? ''));
$dateE = trim((string)($_POST['date_end'] ?? ''));
$loc   = trim((string)($_POST['location'] ?? ''));
$desc  = trim((string)($_POST['description'] ?? ''));

if ($title === '') { $_SESSION['errors'] = 'Judul wajib diisi.'; header('Location:/user/agenda/new.php'); exit; }
if (strlen($title) > 190) $title = mb_substr($title, 0, 190);
if (strlen($loc) > 190)   $loc   = mb_substr($loc, 0, 190);

// Validasi tanggal (optional fields)
$ds = $dateS !== '' ? DateTime::createFromFormat('Y-m-d', $dateS) : false;
$de = $dateE !== '' ? DateTime::createFromFormat('Y-m-d', $dateE) : false;
$dsOk = $ds && $ds->format('Y-m-d') === $dateS; $deOk = $de && $de->format('Y-m-d') === $dateE;
if ($dateS !== '' && !$dsOk) { $_SESSION['errors']='Format tanggal mulai salah.'; header('Location:/user/agenda/new.php'); exit; }
if ($dateE !== '' && !$deOk) { $_SESSION['errors']='Format tanggal selesai salah.'; header('Location:/user/agenda/new.php'); exit; }

try {
  $st = $conn->prepare(
    'INSERT INTO agendas (user_id, title, date_start, date_end, location, description)
     VALUES (:u, :t, :ds, :de, :loc, :desc)'
  );
  $st->execute([
    ':u'=>$userId, ':t'=>$title,
    ':ds'=>$dateS !== '' ? $dateS : null,
    ':de'=>$dateE !== '' ? $dateE : null,
    ':loc'=>$loc !== '' ? $loc : null,
    ':desc'=>$desc !== '' ? $desc : null,
  ]);
  $_SESSION['flash'] = 'Agenda ditambahkan.';
} catch (Throwable $e) {
  error_log('[agenda/create] '.$e->getMessage());
  $_SESSION['errors'] = 'Gagal menyimpan.';
}
header('Location: /user/agenda/index.php'); exit;
