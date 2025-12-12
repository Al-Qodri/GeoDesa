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
  $id = (int)($_POST['id'] ?? 0);
  $name = trim((string)($_POST['name'] ?? ''));
  $username = trim((string)($_POST['username'] ?? ''));
  if ($id <= 0 || $name === '' || $username === '') throw new RuntimeException('Input tidak valid.');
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
  $st = $conn->prepare("SELECT id FROM users WHERE username=? AND id<>? LIMIT 1");
  $st->execute([$username,$id]);
  if ($st->fetchColumn()) throw new RuntimeException('Username sudah dipakai.');
  $upd = $conn->prepare("UPDATE users SET name=?, username=? WHERE id=? AND role IN ('ADMIN','admin')");
  $upd->execute([$name,$username,$id]);
  $_SESSION['flash'] = 'Profil admin diperbarui.';
} catch (Throwable $e) {
  $_SESSION['flash'] = 'Gagal: ' . $e->getMessage();
}
header('Location: ../detail.php?id='.(int)($_POST['id'] ?? 0)); exit;
