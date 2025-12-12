<?php
declare(strict_types=1);
header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/../includes/config.php';

function hasCol(PDO $db, string $table, string $col): bool {
  try { $q=$db->prepare("SHOW COLUMNS FROM {$table} LIKE ?"); $q->execute([$col]); return (bool)$q->fetchColumn(); }
  catch (Throwable $e) { return false; }
}

$slug = isset($_GET['slug']) ? strtolower(trim((string)$_GET['slug'])) : '';
if ($slug === '' || !preg_match('/^[a-z0-9\-]{3,64}$/', $slug)) {
  // manifest fallback umum
  echo json_encode([
    'name' => 'CitraDesa',
    'short_name' => 'CitraDesa',
    'start_url' => '/public/',
    'scope' => '/',
    'display' => 'standalone',
    'background_color' => '#0b1220',
    'theme_color' => '#0b1220',
    'icons' => [
      ['src'=>'/public/icons/icon-192.png','sizes'=>'192x192','type'=>'image/png'],
      ['src'=>'/public/icons/icon-512.png','sizes'=>'512x512','type'=>'image/png']
    ]
  ], JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
  exit;
}

if (!isset($conn) || !($conn instanceof PDO)) {
  $appName = 'CitraDesa • '.$slug;
} else {
  $hasUsername = hasCol($conn, 'users', 'username');
  $hasName     = hasCol($conn, 'users', 'name');
  $cols = ['share_title','name','username'];
  $colsSql = implode(',', $cols);
  $st = $conn->prepare("SELECT {$colsSql} FROM users WHERE share_slug = :s LIMIT 1");
  $st->execute([':s'=>$slug]);
  $u = $st->fetch(PDO::FETCH_ASSOC) ?: null;
  $display = $u ? (($u['name'] ?: ($u['username'] ?: $slug))) : $slug;
  $appName = $u && $u['share_title'] ? $u['share_title'] : ('CitraDesa • '.$display);
}

$out = [
  'name' => $appName,
  'short_name' => mb_strimwidth($appName, 0, 24, '…', 'UTF-8'),
  'start_url' => '/p/'.rawurlencode($slug),
  'scope' => '/',
  'display' => 'standalone',
  'background_color' => '#0b1220',
  'theme_color' => '#0b1220',
  'icons' => [
    ['src'=>'/public/icons/icon-192.png','sizes'=>'192x192','type'=>'image/png'],
    ['src'=>'/public/icons/icon-512.png','sizes'=>'512x512','type'=>'image/png']
  ]
];

echo json_encode($out, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
