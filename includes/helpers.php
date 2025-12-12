<?php
declare(strict_types=1);

function json_ok($data = [], int $code = 200): void {
  http_response_code($code);
  header('Content-Type: application/json; charset=UTF-8');
  echo json_encode(['ok'=>true,'data'=>$data], JSON_UNESCAPED_UNICODE);
  exit;
}

function json_err(string $msg = 'Terjadi kesalahan.', string $codeStr = 'ERR', int $code = 400, $extra = []): void {
  http_response_code($code);
  header('Content-Type: application/json; charset=UTF-8');
  echo json_encode(['ok'=>false,'error'=>$msg,'code'=>$codeStr,'extra'=>$extra], JSON_UNESCAPED_UNICODE);
  exit;
}

function env(string $key, $def=null) {
  $v = getenv($key);
  return ($v===false || $v==='') ? $def : $v;
}

function e(string $s): string {
  return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}
