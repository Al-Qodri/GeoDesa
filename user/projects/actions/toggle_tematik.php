<?php
declare(strict_types=1);
error_reporting(E_ALL); ini_set('display_errors','0');

require_once __DIR__ . '/../../../includes/csrf.php';
csrf_validate_or_die();

require_once __DIR__ . '/../../../includes/config.php';
require_once __DIR__ . '/../../../includes/constants.php';
require_once __DIR__ . '/../../includes/auth.php';

if (!isset($conn) && isset($pdo) && $pdo instanceof PDO) { $conn = $pdo; }
if (session_status() !== PHP_SESSION_ACTIVE) session_start();

$userId = $_SESSION['user_id'] ?? ($_SESSION['user']['id'] ?? null);
if (!$userId) { header('Location: /login.php'); exit; }

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) { $_SESSION['flash'] = 'ID tidak valid.'; header('Location: /user/projects/index.php'); exit; }

// pastikan milik user
$st = $conn->prepare("SELECT is_public FROM tematik_maps WHERE id=:id AND user_id=:uid");
$st->execute([':id'=>$id, ':uid'=>$userId]);
$row = $st->fetch(PDO::FETCH_ASSOC);
if (!$row) { $_SESSION['flash']='Proyek tidak ditemukan.'; header('Location: /user/projects/index.php'); exit; }

$new = ((int)$row['is_public'] === 1) ? 0 : 1;
$up = $conn->prepare("UPDATE tematik_maps SET is_public=:p WHERE id=:id");
$up->execute([':p'=>$new, ':id'=>$id]);

$_SESSION['flash'] = $new ? 'Berhasil publish.' : 'Berhasil unpublish.';
header('Location: /user/projects/index.php'); exit;
