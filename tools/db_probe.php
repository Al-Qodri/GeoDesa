<?php
declare(strict_types=1);
error_reporting(E_ALL); ini_set('display_errors','1');

require_once __DIR__ . '/../includes/config.php';

header('Content-Type: text/plain; charset=utf-8');

echo "DB PROBE\n";

if (!isset($conn) || !$conn) {
  echo "conn=null (PDO belum terbentuk dari includes/config.php)\n";
  exit(1);
}

try {
  $v = $conn->query('SELECT VERSION() as v')->fetch();
  $one = $conn->query('SELECT 1 AS ok')->fetch();
  echo "version=" . ($v['v'] ?? '?') . "\n";
  echo "select1=" . ($one['ok'] ?? '?') . "\n";
  echo "status=OK\n";
} catch (Throwable $e) {
  echo "status=ERROR\n";
  echo "error=" . $e->getMessage() . "\n";
  exit(1);
}
