<?php
declare(strict_types=1);
header('Cache-Control: no-store');
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../../includes/config.php';
require_once __DIR__ . '/../../../includes/constants.php';
require_once __DIR__ . '/../../../includes/csrf.php';
if (!isset($conn) && isset($pdo) && $pdo instanceof PDO) { $conn = $pdo; }
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
try {
  csrf_validate_or_die();
  $name = trim((string)($_POST['name'] ?? ''));
  $username = trim((string)($_POST['username'] ?? ''));
  $password = (string)($_POST['password'] ?? '');
  if ($name === '' || $username === '' || strlen($password) < 6) throw new RuntimeException('Input tidak valid.');
  $conn->exec("CREATE TABLE IF NOT EXISTS users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL DEFAULT '',
    username VARCHAR(120) NOT NULL,
    email VARCHAR(190) NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('ADMIN','USER','admin','user') NOT NULL DEFAULT 'USER',
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_user_username (username)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
  $st = $conn->prepare("SELECT id FROM users WHERE username=? LIMIT 1");
  $st->execute([$username]);
  if ($st->fetchColumn()) throw new RuntimeException('Username sudah dipakai.');
  $hash = password_hash($password, PASSWORD_DEFAULT);
  $ins = $conn->prepare("INSERT INTO users(name,username,password_hash,role,status,created_at) VALUES(?,?,?,'ADMIN','active',NOW())");
  $ins->execute([$name,$username,$hash]);
  $_SESSION['flash'] = 'Admin berhasil dibuat.';
} catch (Throwable $e) {
  $_SESSION['flash'] = 'Gagal: ' . $e->getMessage();
}
header('Location: ../index.php'); exit;
