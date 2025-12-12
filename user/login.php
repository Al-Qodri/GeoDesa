<?php
declare(strict_types=1);
error_reporting(E_ALL); ini_set('display_errors','1');

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/constants.php';
require_once __DIR__ . '/../includes/csrf.php';

// Cegah token basi pada halaman form
header('Cache-Control: no-store');

// Pastikan sesi sudah aktif (config biasanya sudah start)
if (session_status() !== PHP_SESSION_ACTIVE) session_start();

/**
 * Fallback: kalau config lama belum set $DB_READY,
 * gunakan deteksi dari objek $pdo / $conn yang tersedia.
 */
if (!isset($DB_READY)) {
  $DB_READY = (isset($pdo) && $pdo instanceof PDO);
  if (!$DB_READY && isset($conn) && $conn instanceof PDO) {
    // sinkronkan ke $pdo agar kode di bawah tetap jalan
    $pdo = $conn;
    $DB_READY = true;
  }
}

// Jika DB benar-benar tidak siap, harden dengan 503
if (empty($DB_READY)) {
  http_response_code(503);
  exit('Maintenance: DB belum siap.');
}

/** ===== IP client (behind proxy aware) ===== */
$ipRaw = $_SERVER['HTTP_CF_CONNECTING_IP']
      ?? $_SERVER['HTTP_X_FORWARDED_FOR']
      ?? $_SERVER['REMOTE_ADDR']
      ?? '127.0.0.1';
if (strpos($ipRaw, ',') !== false) { $ipRaw = trim(explode(',', $ipRaw)[0]); }
$ipBin = @inet_pton($ipRaw) ?: inet_pton('127.0.0.1');

/** ===== login_attempts (pastikan ada) ===== */
try {
  $pdo->exec("CREATE TABLE IF NOT EXISTS login_attempts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    username VARCHAR(190) NULL,
    ip VARBINARY(16) NULL,
    user_agent VARCHAR(255) NULL,
    is_success TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id), KEY idx_la_created (created_at), KEY idx_la_ip (ip)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
} catch (Throwable $e) { /* lanjut tanpa throttle jika gagal create */ }

/** ===== Throttle params ===== */
$windowMinutes = 10; $maxAttempts = 10;
$cutoff = (new DateTimeImmutable('now'))->modify("-{$windowMinutes} minutes")->format('Y-m-d H:i:s');

// Block if exceeded
try {
  $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM login_attempts WHERE created_at >= ? AND ip = ?");
  $cntStmt->execute([$cutoff, $ipBin]);
  if ((int)$cntStmt->fetchColumn() >= $maxAttempts) {
    http_response_code(429);
    exit('Terlalu banyak percobaan. Coba lagi beberapa menit.');
  }
} catch (Throwable $e) { /* abaikan throttle bila query error */ }

$error = '';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
  csrf_validate_or_die(); // validasi CSRF, token stabil (tanpa unset) sesuai helper baru

  $login = trim((string)($_POST['username'] ?? ''));
  $password = (string)($_POST['password'] ?? '');

  // log attempt awal (akan di-update sukses=1 bila valid)
  $lastLogId = null;
  try {
    $ua = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
    $log = $pdo->prepare("INSERT INTO login_attempts (username, ip, user_agent, is_success) VALUES (?, ?, ?, 0)");
    $log->execute([$login !== '' ? $login : null, $ipBin, $ua]);
    $lastLogId = (int)$pdo->lastInsertId();
  } catch (Throwable $e) { /* ignore */ }

  if ($login === '' || $password === '') {
    $error = 'Isi username/email dan password.';
  } else {
    // ===== Deteksi skema kolom users =====
    $hasUsername = false; $hasEmail = false;
    try {
      $cols = $pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN, 0);
      $hasUsername = in_array('username', $cols ?? [], true);
      $hasEmail    = in_array('email', $cols ?? [], true);
    } catch (Throwable $e) { /* default false */ }

    // ===== Fungsi cari user yang robust =====
    $user = null;
    try {
      if ($hasUsername && $hasEmail) {
        if (filter_var($login, FILTER_VALIDATE_EMAIL)) {
          $st = $pdo->prepare('SELECT id, email AS username, password_hash, role FROM users WHERE email = ? LIMIT 1');
          $st->execute([$login]); $user = $st->fetch(PDO::FETCH_ASSOC) ?: null;
          if (!$user) {
            $st = $pdo->prepare('SELECT id, username, password_hash, role FROM users WHERE username = ? LIMIT 1');
            $st->execute([$login]); $user = $st->fetch(PDO::FETCH_ASSOC) ?: null;
          }
        } else {
          $st = $pdo->prepare('SELECT id, username, password_hash, role FROM users WHERE username = ? LIMIT 1');
          $st->execute([$login]); $user = $st->fetch(PDO::FETCH_ASSOC) ?: null;
          if (!$user) {
            $st = $pdo->prepare('SELECT id, email AS username, password_hash, role FROM users WHERE email = ? LIMIT 1');
            $st->execute([$login]); $user = $st->fetch(PDO::FETCH_ASSOC) ?: null;
          }
        }
      } elseif ($hasEmail) {
        $st = $pdo->prepare('SELECT id, email AS username, password_hash, role FROM users WHERE email = ? LIMIT 1');
        $st->execute([$login]); $user = $st->fetch(PDO::FETCH_ASSOC) ?: null;
      } elseif ($hasUsername) {
        $st = $pdo->prepare('SELECT id, username, password_hash, role FROM users WHERE username = ? LIMIT 1');
        $st->execute([$login]); $user = $st->fetch(PDO::FETCH_ASSOC) ?: null;
      } else {
        $error = 'Skema tabel users tidak sesuai.';
      }
    } catch (Throwable $e) {
      $error = 'Terjadi kesalahan saat membaca data pengguna.';
    }

    // ===== Verifikasi password =====
    if (!$error && $user && password_verify($password, (string)$user['password_hash'])) {
      $roleRaw = (string)$user['role'];
      $isAdmin = ($roleRaw === 'ADMIN' || $roleRaw === 'admin');

      $_SESSION['user_id']  = (int)$user['id'];
      $_SESSION['username'] = (string)$user['username'];
      $_SESSION['role']     = $isAdmin ? ROLE_ADMIN : ROLE_USER;

      if ($lastLogId) {
        try {
          $ok = $pdo->prepare("UPDATE login_attempts SET is_success=1 WHERE id=?");
          $ok->execute([$lastLogId]);
        } catch (Throwable $e) {}
      }

      header('Location: ' . ($isAdmin ? '/admin/dashboard.php' : '/user/dashboard.php'));
      exit;
    } elseif (!$error) {
      $error = 'Username atau password salah.';
    }
  }
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Login User</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
</head>
<body style="max-width:480px;margin:40px auto;font-family:system-ui,Arial,sans-serif;">
  <h1>Login User</h1>
  <?php if ($error): ?>
    <p style="color:#b00020"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p>
  <?php endif; ?>
  <form method="post">
    <?= csrf_field(); ?>
    <div style="margin:8px 0">
      <label>Username / Email<br><input name="username" required autofocus></label>
    </div>
    <div style="margin:8px 0">
      <label>Password<br><input type="password" name="password" required></label>
    </div>
    <button type="submit">Masuk</button>
  </form>
  <p style="margin-top:16px"><a href="/logout.php">Logout</a></p>
</body>
</html>
