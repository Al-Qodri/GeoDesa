<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/csrf.php';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
  csrf_validate_or_die();
  header('Content-Type: text/plain; charset=utf-8');
  echo "OK: CSRF valid\n";
  exit;
}
header('Cache-Control: no-store');
?><!doctype html><html lang="id"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Test CSRF</title>
</head><body>
<h1>Test CSRF</h1>
<form method="post">
  <?php csrf_field(); ?>
  <button type="submit">POST Test</button>
</form>
</body></html>
