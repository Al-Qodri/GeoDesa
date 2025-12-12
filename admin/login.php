<?php
session_start();
require_once '../includes/config.php';
$error = '';
if (isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true) {
    header("Location: dashboard.php"); exit;
}
if (isset($_POST['login'])) {
    $username = trim($_POST['username']);
    $password = $_POST['password'];
    if ($username === '' || $password === '') {
        $error = "Silakan isi Username dan Password.";
    } else {
        try {
            $stmt = $conn->prepare("SELECT id, name, username, password_hash, role, status FROM users WHERE username = ? AND role = 'ADMIN' LIMIT 1");
            $stmt->execute([$username]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($user && password_verify($password, $user['password_hash'])) {
                if ($user['status'] === 'active') {
                    $_SESSION['admin_logged_in'] = true;
                    $_SESSION['admin_id'] = $user['id'];
                    $_SESSION['admin_name'] = $user['name'];
                    $_SESSION['role'] = 'ADMIN';
                    header("Location: dashboard.php"); exit;
                } else {
                    $error = "Akun Anda dinonaktifkan. Hubungi Super Admin.";
                }
            } else {
                $error = "Username tidak ditemukan atau bukan Admin.";
            }
        } catch (Throwable $e) {
            $error = "Database Error: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Administrator - Geodesa</title>
    <link rel="shortcut icon" href="template-mazer/dist/assets/compiled/svg/favicon.svg" type="image/x-icon">
    <link rel="stylesheet" href="template-mazer/dist/assets/compiled/css/auth.css">
    <link rel="stylesheet" href="template-mazer/dist/assets/compiled/css/app.css">
</head>
<body>
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-4">
                <div class="card p-4 mt-5">
                    <div class="text-center mb-3">
                        <div class="rounded-circle bg-primary text-white d-inline-flex align-items-center justify-content-center" style="width:56px;height:56px;">
                            <i class="bi bi-shield-lock"></i>
                        </div>
                    </div>
                    <h3 class="text-center mb-2">Admin Portal</h3>
                    <p class="text-center text-muted mb-3">Masuk untuk mengelola sistem Geodesa</p>
                    <?php if($error): ?>
                        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
                    <?php endif; ?>
                    <form method="POST" action="">
                        <div class="mb-3 position-relative">
                            <i class="bi bi-person position-absolute" style="left:12px;top:50%;transform:translateY(-50%);"></i>
                            <input type="text" name="username" class="form-control ps-5" placeholder="Username" required autofocus>
                        </div>
                        <div class="mb-3 position-relative">
                            <i class="bi bi-lock position-absolute" style="left:12px;top:50%;transform:translateY(-50%);"></i>
                            <input type="password" name="password" class="form-control ps-5" placeholder="Password" required>
                        </div>
                        <button type="submit" name="login" class="btn btn-primary w-100">
                            Masuk
                        </button>
                    </form>
                    <div class="mt-3 text-center">
                        <small class="text-muted">Lupa password? Hubungi Super Admin.</small>
                    </div>
                </div>
                <div class="text-center mt-3">
                    <a href="../index.php" class="text-decoration-none"><i class="bi bi-arrow-left me-1"></i> Kembali ke Halaman Utama</a>
                </div>
            </div>
        </div>
    </div>
    <script src="template-mazer/dist/assets/compiled/js/app.js"></script>
</body>
</html>
