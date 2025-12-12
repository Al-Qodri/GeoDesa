<?php
// /user/agenda/actions/update.php
declare(strict_types=1);
require_once __DIR__ . '/../../../includes/config.php';
require_once __DIR__ . '/../../../includes/csrf.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { http_response_code(405); exit('Method Not Allowed'); }
csrf_validate_or_die();

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

if (empty($_SESSION['user_id'])) { http_response_code(401); exit('Unauthorized'); }
$userId = (int)$_SESSION['user_id'];

$idRaw = $_POST['id'] ?? null;
if (!is_scalar($idRaw) || !ctype_digit((string)$idRaw)) { http_response_code(400); exit('Invalid request.'); }
$id = (int)$idRaw;

$title = trim((string)($_POST['title'] ?? ''));
$dateS = trim((string)($_POST['date_start'] ?? ''));
$dateE = trim((string)($_POST['date_end'] ?? ''));
$loc   = trim((string)($_POST['location'] ?? ''));
$desc  = trim((string)($_POST['description'] ?? ''));

if ($title === '') { $_SESSION['errors'] = 'Judul wajib diisi.'; header('Location:/user/agenda/edit.php?id='.$id); exit; }
if (strlen($title) > 190) $title = mb_substr($title, 0, 190);
if (strlen($loc) > 190)   $loc   = mb_substr($loc, 0, 190);

$ds = $dateS !== '' ? DateTime::createFromFormat('Y-m-d', $dateS) : false;
$de = $dateE !== '' ? DateTime::createFromFormat('Y-m-d', $dateE) : false;
$dsOk = $ds && $ds->format('Y-m-d') === $dateS; $deOk = $de && $de->format('Y-m-d') === $dateE;
if ($dateS !== '' && !$dsOk) { $_SESSION['errors']='Format tanggal mulai salah.'; header('Location:/user/agenda/edit.php?id='.$id); exit; }
if ($dateE !== '' && !$deOk) { $_SESSION['errors']='Format tanggal selesai salah.'; header('Location:/user/agenda/edit.php?id='.$id); exit; }

try {
  // batasi kepemilikan
  $st = $conn->prepare(
    'UPDATE agendas
     SET title=:t, date_start=:ds, date_end=:de, location=:loc, description=:desc
     WHERE id=:id AND user_id=:u LIMIT 1'
  );
  $st->execute([
    ':t'=>$title,
    ':ds'=>$dateS !== '' ? $dateS : null,
    ':de'=>$dateE !== '' ? $dateE : null,
    ':loc'=>$loc !== '' ? $loc : null,
    ':desc'=>$desc !== '' ? $desc : null,
    ':id'=>$id, ':u'=>$userId
  ]);
  $_SESSION['flash'] = ($st->rowCount() > 0) ? 'Agenda diperbarui.' : 'Tidak ada perubahan.';
} catch (Throwable $e) {
  error_log('[agenda/update] '.$e->getMessage());
  $_SESSION['errors'] = 'Gagal menyimpan.';
}
header('Location: /user/agenda/index.php'); exit;
