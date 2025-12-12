<?php
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/../includes/../includes/config.php'; // sesuaikan path kalau beda
http_response_code(200);

$out = ['ok'=>false,'step'=>'bootstrap'];

try {
  // Pastikan objek PDO ada
  if (!isset($pdo) && isset($conn) && $conn instanceof PDO) { $pdo = $conn; }
  if (!isset($pdo) || !($pdo instanceof PDO)) {
    $out['error'] = 'PDO not initialized from config.php';
    echo json_encode($out); exit;
  }

  // Ping sederhana
  $out['step'] = 'ping';
  $val = $pdo->query('SELECT 1')->fetchColumn();

  // Ambil info versi & threads (opsional, aman)
  $out['step'] = 'vars';
  $ver = $pdo->query('SELECT VERSION()')->fetchColumn();
  $threads = $pdo->query("SHOW STATUS LIKE 'Threads_connected'")->fetch(PDO::FETCH_ASSOC);

  $out['ok'] = ($val == 1);
  $out['mysql_version'] = $ver;
  $out['threads_connected'] = $threads['Value'] ?? null;
  $out['time'] = date('c');
} catch (Throwable $e) {
  $out['error'] = $e->getMessage();
}
echo json_encode($out);
