<?php
declare(strict_types=1);

/**
 * includes/metrics.php
 * - log_public_hit(PDO $conn, array $opts): void
 *   $opts: user_id(int), slug(string), map_id(int|null), path(string)
 */

function _client_ip_bin(): string {
  $ipRaw = $_SERVER['HTTP_CF_CONNECTING_IP']
        ?? $_SERVER['HTTP_X_FORWARDED_FOR']
        ?? $_SERVER['REMOTE_ADDR']
        ?? '127.0.0.1';
  if (strpos($ipRaw, ',') !== false) { $ipRaw = trim(explode(',', $ipRaw)[0]); }
  $bin = @inet_pton($ipRaw);
  return $bin !== false ? $bin : inet_pton('127.0.0.1');
}

function log_public_hit(PDO $conn, array $o = []): void {
  $userId = isset($o['user_id']) ? (int)$o['user_id'] : 0;
  if ($userId <= 0) return;

  $slug  = substr((string)($o['slug'] ?? ''), 0, 64);
  $mapId = array_key_exists('map_id', $o) ? (int)$o['map_id'] : null;
  if ($mapId === 0) $mapId = null;

  $path = (string)($o['path'] ?? ($_SERVER['REQUEST_URI'] ?? '/'));
  $path = substr($path, 0, 190);

  $ua  = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
  $ref = substr((string)($_SERVER['HTTP_REFERER'] ?? ''), 0, 255);
  $ip  = _client_ip_bin();

  // Dedup 10 menit per (user_id, ip, path)
  $cutoff = (new DateTimeImmutable('now'))->modify('-10 minutes')->format('Y-m-d H:i:s');

  try {
    $chk = $conn->prepare('SELECT id FROM public_hits
      WHERE user_id = ? AND path = ? AND ip = ? AND created_at >= ? LIMIT 1');
    $chk->execute([$userId, $path, $ip, $cutoff]);
    if ($chk->fetchColumn()) return;

    $ins = $conn->prepare('INSERT INTO public_hits (user_id, slug, map_id, path, ip, user_agent, referer)
                           VALUES (?, ?, ?, ?, ?, ?, ?)');
    $ins->execute([$userId, ($slug !== '' ? $slug : null), $mapId, $path, $ip, $ua, $ref]);
  } catch (Throwable $e) {
    error_log('[metrics] '.$e->getMessage());
  }
}
