<?php
require_once '../includes/config.php'; 
$kode_rahasia_sistem = "JATENG_MAJU_2025";
$nama_tabel_admin    = "users";
$error = '';
$success = '';
if (isset($_POST['daftar'])) {
    $username = trim($_POST['username']);
    $password = (string)($_POST['password'] ?? '');
    $kode_input = (string)($_POST['kode_rahasia'] ?? '');
    $nama_lengkap = trim($_POST['nama_lengkap'] ?? '') ?: 'Admin Baru';
    if ($kode_input !== $kode_rahasia_sistem) {
        $error = "⛔ Kode Rahasia Salah! Akses ditolak.";
    } elseif ($username === '' || $password === '') {
        $error = "Username dan Password wajib diisi.";
    } else {
        $stmt_check = $conn->prepare("SELECT id FROM $nama_tabel_admin WHERE username = ?");
        $stmt_check->execute([$username]);
        if ($stmt_check->rowCount() > 0) {
            $error = "Username '$username' sudah terdaftar. Silakan pilih yang lain.";
        } else {
            $password_hash = password_hash($password, PASSWORD_DEFAULT);
            $sql = "INSERT INTO $nama_tabel_admin 
                    (name, username, password_hash, role, status, created_at) 
                    VALUES (?, ?, ?, 'ADMIN', 'active', NOW())";
            try {
                $stmt = $conn->prepare($sql);
                if ($stmt->execute([$nama_lengkap, $username, $password_hash])) {
                    $success = "✅ Admin <b>$username</b> berhasil dibuat! <br>Silakan <a href='login.php'>Login di sini</a>.";
                }
            } catch (Throwable $e) {
                $error = "Gagal menyimpan: " . $e->getMessage();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register Admin</title>
    <link rel="shortcut icon" href="template-mazer/dist/assets/compiled/svg/favicon.svg" type="image/x-icon">
    <link rel="stylesheet" href="template-mazer/dist/assets/compiled/css/auth.css">
    <link rel="stylesheet" href="template-mazer/dist/assets/compiled/css/app.css">
</head>
<body>
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-5">
                <div class="card p-4 mt-5">
                    <h2 class="text-center">Tambah Admin Baru</h2>
                    <?php if($error): ?>
                        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
                    <?php endif; ?>
                    <?php if($success): ?>
                        <div class="alert alert-success"><?= $success ?></div>
                    <?php endif; ?>
                    <form method="POST" action="">
                        <div class="mb-3">
                            <label class="form-label">Nama Lengkap (Opsional)</label>
                            <input type="text" name="nama_lengkap" class="form-control" placeholder="Misal: Admin Desa">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Username</label>
                            <input type="text" name="username" class="form-control" required placeholder="Username untuk login">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Password</label>
                            <input type="password" name="password" class="form-control" required placeholder="Password">
                        </div>
                        <div class="mb-3">
                            <label class="form-label text-danger">Kode Rahasia Sistem</label>
                            <input type="password" name="kode_rahasia" class="form-control" required placeholder="Masukkan kode rahasia...">
                        </div>
                        <button type="submit" name="daftar" class="btn btn-primary w-100">Daftarkan Sekarang</button>
                    </form>
                    <div class="mt-3 text-center">
                        <a href="login.php" class="text-decoration-none"><i class="bi bi-arrow-left me-1"></i> Kembali ke Login</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script src="template-mazer/dist/assets/compiled/js/app.js"></script>
</body>
</html>
