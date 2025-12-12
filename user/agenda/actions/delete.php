<?php
// /user/agenda/actions/delete.php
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

try {
  $st = $conn->prepare('DELETE FROM agendas WHERE id=:id AND user_id=:u LIMIT 1');
  $st->execute([':id'=>$id, ':u'=>$userId]);
  $_SESSION['flash'] = ($st->rowCount() > 0) ? 'Agenda dihapus.' : 'Agenda tidak ditemukan.';
} catch (Throwable $e) {
  error_log('[agenda/delete] '.$e->getMessage());
  $_SESSION['errors'] = 'Gagal menghapus.';
}
header('Location: /user/agenda/index.php'); exit;
