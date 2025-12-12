<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/constants.php';
$script = $_SERVER['SCRIPT_NAME'] ?? '';
$pos = strpos($script, '/admin/');
$pathAfterAdmin = $pos !== false ? substr($script, $pos + strlen('/admin/')) : '';
$dirAfter = dirname($pathAfterAdmin);
$depth = ($dirAfter !== '.' && $dirAfter !== '/') ? (substr_count($dirAfter, '/') + 1) : 0;
$assetPrefix = str_repeat('../', $depth);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Admin - Peta Desa</title>
    <link rel="shortcut icon" href="<?php echo $assetPrefix; ?>template-mazer/dist/assets/compiled/svg/favicon.svg" type="image/x-icon">
    <link rel="stylesheet" href="<?php echo $assetPrefix; ?>template-mazer/dist/assets/compiled/css/app.css">
    <link rel="stylesheet" href="<?php echo $assetPrefix; ?>template-mazer/dist/assets/compiled/css/app-dark.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <script src="<?php echo $assetPrefix; ?>template-mazer/dist/assets/static/js/initTheme.js"></script>
    <div id="app">
        <?php include 'sidebar.php'; ?>
        <div id="main" class="d-flex flex-column min-vh-100">
            <header class="mb-3 d-flex justify-content-between align-items-center">
                <a href="#" class="burger-btn d-block d-xl-none">
                    <i class="bi bi-justify fs-3"></i>
                </a>
                <div class="dropdown ms-auto">
                    <a href="#" class="d-flex align-items-center text-decoration-none dropdown-toggle text-dark" id="userMenu" data-bs-toggle="dropdown" aria-expanded="false">
                        <!-- <div class="bg-primary text-white rounded-circle d-inline-flex align-items-center justify-content-center me-2" style="width:35px;height:35px;line-height:0;">
                            <i class="bi bi-person-fill fs-5"></i>
                        </div> -->
                        <span class="d-none d-sm-inline fw-medium">Admin</span>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end shadow border-0" aria-labelledby="userMenu">
                        <li><a class="dropdown-item" href="profile.php"><i class="bi bi-person-circle me-2 text-muted"></i> Profil</a></li>
                        <li><a class="dropdown-item" href="settings.php"><i class="bi bi-gear me-2 text-muted"></i> Pengaturan</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item text-danger" href="logout.php"><i class="bi bi-box-arrow-right me-2"></i> Logout</a></li>
                    </ul>
                </div>
            </header>
            <div class="flex-grow-1">
