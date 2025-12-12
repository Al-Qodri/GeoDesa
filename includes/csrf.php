<?php
declare(strict_types=1);

/**
 * CSRF helper — stable per session & backward-compatible
 * - Token stabil per sesi (TIDAK di-unset).
 * - csrf_field() RETURN string  → pakai <?= csrf_field(); ?> di form.
 * - csrf_input() ECHO alias     → pakai <?php csrf_input(); ?> jika mau echo langsung.
 * - csrf_check(?string $token) → boolean (kompat yang mem-pass token).
 * - csrf_validate_or_die(?string $token) → die-style; cek method POST (405 jika tidak POST).
 * - Nama field utama: "_csrf" (masih toleransi 'csrf' & 'csrf_token' untuk legacy).
 */

if (session_status() !== PHP_SESSION_ACTIVE) {
  session_start(); // Kalau butuh set cookie params, lakukan di config.php sebelum start
}

function csrf_token(): string {
  $tok = $_SESSION['_csrf'] ?? '';
  if (!is_string($tok) || $tok === '') {
    $tok = bin2hex(random_bytes(32));
    $_SESSION['_csrf'] = $tok; // stabil per sesi
  }
  return $tok;
}

function csrf_field(): string {
  return '<input type="hidden" name="_csrf" value="' .
         htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

function csrf_input(): void { echo csrf_field(); }

function csrf_is_valid(?string $token = null): bool {
  $sess = $_SESSION['_csrf'] ?? '';
  if (!is_string($sess) || $sess === '') return false;
  $t = $token ?? ($_POST['_csrf'] ?? ($_POST['csrf'] ?? ($_POST['csrf_token'] ?? '')));
  return is_string($t) && $t !== '' && hash_equals($sess, $t);
}

function csrf_require_post(): void {
  if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    exit('Method Not Allowed');
  }
}

function csrf_validate_or_die(?string $token = null): void {
  if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    exit('Invalid CSRF (method).');
  }
  if (!csrf_is_valid($token)) {
    http_response_code(400);
    exit('Invalid CSRF.');
  }
  // JANGAN di-unset; biarkan stabil per sesi
}

function csrf_check(?string $token = null): bool { return csrf_is_valid($token); }
