<?php
declare(strict_types=1);
const SECRET_KEY = 'CHANGE_ME'; // ganti, lalu akses pakai ?key=...

if (!hash_equals(SECRET_KEY, (string)($_GET['key'] ?? ''))) { http_response_code(403); exit('403 Forbidden'); }

require_once __DIR__ . '/../includes/config.php';
header('Content-Type: text/plain; charset=utf-8');

if (!($conn instanceof PDO)) { exit("PDO belum siap
"); }

$conn->exec("CREATE TABLE IF NOT EXISTS admin_users (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(120) NOT NULL DEFAULT '',
  email VARCHAR(190) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_admin_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

$email = strtolower(trim((string)($_GET['email'] ?? 'admin@example.com')));
$pass  = (string)($_GET['pass'] ?? 'Tes12345!');
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $pass==='') exit("Param email/pass tidak valid
");

$hash = password_hash($pass, PASSWORD_BCRYPT);
$st   = $conn->prepare("SELECT id FROM admin_users WHERE email=? LIMIT 1");
$st->execute([$email]);
$id = $st->fetchColumn();

if ($id) {
  $conn->prepare("UPDATE admin_users SET name='Administrator', password_hash=?, status='active' WHERE id=?")->execute([$hash,(int)$id]);
  echo "UPDATE admin OK (id=$id)\n";
} else {
  $conn->prepare("INSERT INTO admin_users (name,email,password_hash,status) VALUES ('Administrator',?,?, 'active')")->execute([$email,$hash]);
  echo "INSERT admin OK (id=".$conn->lastInsertId().")\n";
}
echo "Login di /admin/login.php\n";
echo "HAPUS file ini setelah dipakai.\n";
