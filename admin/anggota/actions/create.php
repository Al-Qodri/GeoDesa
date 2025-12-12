<?php
declare(strict_types=1);
/**
 * Admin > Anggota > Actions > create (robust CSRF + schema-adaptive)
 * - POST only, no-store
 * - Role default: USER, Status: active
 * - Deteksi kolom legacy `username` dan isi otomatis (unik) kalau ada.
 */
header('Cache-Control: no-store');

require_once __DIR__ . '/../../includes/auth.php';           // guard ADMIN
require_once __DIR__ . '/../../../includes/config.php';      // biasanya set $pdo
require_once __DIR__ . '/../../../includes/constants.php';
require_once __DIR__ . '/../../../includes/csrf.php';        // helper opsional

// ---- ALIAS PDO ----
if (!isset($conn) && isset($pdo) && $pdo instanceof PDO) { $conn = $pdo; }

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('Method Not Allowed'); }

// ---- CSRF VALIDATION (robust) ----
$validated = false;
if (function_exists('csrf_validate_or_die')) { csrf_validate_or_die(); $validated = true; }
elseif (function_exists('csrf_check')) { if (!csrf_check()) { http_response_code(403); exit('invalid csrf'); } $validated = true; }
if (!$validated) {
  $postTok = (string)($_POST['_csrf'] ?? $_POST['csrf'] ?? $_POST['csrf_token'] ?? '');
  $sessTok = (string)($_SESSION['_csrf'] ?? $_SESSION['csrf'] ?? $_SESSION['csrf_token'] ?? '');
  if ($postTok === '' || $sessTok === '' || !hash_equals($sessTok, $postTok)) { http_response_code(403); exit('invalid csrf'); }
}

// ---- helpers ----
function flash(string $msg): void { $_SESSION['flash'] = $msg; }
function rand_password(int $len = 10): string {
  $pool = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
  $out = ''; for ($i=0; $i<$len; $i++) { $out .= $pool[random_int(0, strlen($pool)-1)]; } return $out;
}
// ✅ Ganti: pakai INFORMATION_SCHEMA (aman untuk prepared)
function has_column(PDO $db, string $table, string $column): bool {
  $sql = "SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?
          LIMIT 1";
  $st = $db->prepare($sql);
  $st->execute([$table, $column]);
  return (bool)$st->fetchColumn();
}
function ensure_unique_username(PDO $db, string $base): string {
  $u = strtolower(preg_replace('~[^a-z0-9._-]+~', '', $base));
  if (strlen($u) < 3) { $u = 'user'.random_int(1000,9999); }
  $try = $u; $i = 1;
  while (true) {
    $st = $db->prepare("SELECT 1 FROM users WHERE username=? LIMIT 1");
    $st->execute([$try]);
    if (!$st->fetchColumn()) return $try;
    $i++; $try = $u.$i;
  }
}

try {
  if (!($conn instanceof PDO)) throw new RuntimeException('DB not ready');

  // Pastikan tabel users ada (enum kompat: dua casing)
  $conn->exec("CREATE TABLE IF NOT EXISTS users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL DEFAULT '',
    email VARCHAR(190) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('ADMIN','USER','admin','user') NOT NULL DEFAULT 'USER',
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_user_email (email)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

  $name  = trim((string)($_POST['name']  ?? ''));
  $email = strtolower(trim((string)($_POST['email'] ?? '')));
  $pass  = (string)($_POST['password'] ?? '');

  if ($name === '' || $email === '') throw new RuntimeException('Nama & email wajib diisi.');
  if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Format email tidak valid.');
  if ($pass !== '' && strlen($pass) < 6) throw new RuntimeException('Password minimal 6 karakter atau kosongkan untuk auto-generate.');

  $plain = $pass !== '' ? $pass : rand_password(10);
  $hash  = password_hash($plain, PASSWORD_DEFAULT);

  // Legacy support: isi kolom `username` jika ada & unikkan
  $needUsername = has_column($conn, 'users', 'username');
  if ($needUsername) {
    $base = strstr($email, '@', true) ?: $email;
    $username = ensure_unique_username($conn, $base);
    $st = $conn->prepare(
      'INSERT INTO users (name, email, password_hash, role, status, username) VALUES (?, ?, ?, ?, ?, ?)'
    );
    $st->execute([$name, $email, $hash, 'USER', 'active', $username]);
  } else {
    $st = $conn->prepare(
      'INSERT INTO users (name, email, password_hash, role, status) VALUES (?, ?, ?, ?, ?)'
    );
    $st->execute([$name, $email, $hash, 'USER', 'active']);
  }

  flash("Anggota berhasil dibuat: {$email}. Password: {$plain}");
} catch (Throwable $e) {
  // Perjelas error 23000: tunjukkan key yang bentrok
  $msg = $e->getMessage();
  if ($e instanceof PDOException && $e->getCode() === '23000') {
    $detail = is_array($e->errorInfo ?? null) ? (string)($e->errorInfo[2] ?? '') : '';
    if (stripos($detail, 'uq_user_email') !== false || stripos($detail, 'email') !== false) {
      $msg = 'Email sudah terdaftar.';
    } elseif (stripos($detail, 'username') !== false) {
      $msg = 'Username bentrok (unik).';
    } else {
      $msg = 'Constraint bentrok (23000): '.$detail;
    }
  }
  flash('Gagal menambahkan anggota: '.$msg);
}

header('Location: /admin/anggota/index.php');
exit;
