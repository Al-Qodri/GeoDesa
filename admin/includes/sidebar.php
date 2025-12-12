<?php
$current = basename($_SERVER['PHP_SELF']);
$isActive = function(string $file) use ($current) {
    return $current === $file ? 'active' : '';
};
?>
<div id="sidebar">
    <div class="sidebar-wrapper active">
        <div class="sidebar-header position-relative">
            <div class="d-flex justify-content-between align-items-center">
                <div class="logo d-flex align-items-center">
                    <!-- <i class="bi bi-geo-alt-fill me-2"></i> -->
                    <span class="fw-bold" style="font-size:25px">PETA DESA</span>
                </div>
                <div class="theme-toggle d-flex gap-2 align-items-center mt-2">
                    <div class="form-check form-switch fs-6">
                        <input class="form-check-input me-0" type="checkbox" id="toggle-dark" style="cursor: pointer">
                        <label class="form-check-label"></label>
                    </div>
                </div>
                <div class="sidebar-toggler x">
                    <a href="#" class="sidebar-hide d-xl-none d-block"><i class="bi bi-x bi-middle"></i></a>
                </div>
            </div>
        </div>
        <div class="sidebar-menu">
            <ul class="menu">
                <li class="sidebar-title">Menu</li>
                <li class="sidebar-item <?= $isActive('dashboard.php'); ?>">
                    <a href="dashboard.php" class="sidebar-link">
                        <i class="bi bi-house-door-fill"></i>
                        <span>Dashboard</span>
                    </a>
                </li>
                <li class="sidebar-item <?= $isActive('peta_view.php'); ?>">
                    <a href="peta_view.php" class="sidebar-link">
                        <i class="bi bi-globe"></i>
                        <span>Peta Digital</span>
                    </a>
                </li>
                <li class="sidebar-item <?= $isActive('projects.php'); ?>">
                    <a href="projects.php" class="sidebar-link">
                        <i class="bi bi-kanban-fill"></i>
                        <span>Data Proyek</span>
                    </a>
                </li>
                <li class="sidebar-item <?= $isActive('users.php'); ?>">
                    <a href="users.php" class="sidebar-link">
                        <i class="bi bi-people-fill"></i>
                        <span>Pengguna</span>
                    </a>
                </li>
                <li class="sidebar-item <?= $isActive('register_admin.php'); ?>">
                    <a href="register_admin.php" class="sidebar-link">
                        <i class="bi bi-person-plus-fill"></i>
                        <span>Admin Baru</span>
                    </a>
                </li>
                <li class="sidebar-item <?= $isActive('admins/index.php'); ?>">
                    <a href="admins/index.php" class="sidebar-link">
                        <i class="bi bi-people-fill"></i>
                        <span>Kelola Admin</span>
                    </a>
                </li>
                <li class="sidebar-title">Lainnya</li>
                <li class="sidebar-item <?= $isActive('settings.php'); ?>">
                    <a href="settings.php" class="sidebar-link">
                        <i class="bi bi-gear-fill"></i>
                        <span>Pengaturan</span>
                    </a>
                </li>
                <li class="sidebar-item">
                    <a href="logout.php" class="sidebar-link">
                        <i class="bi bi-box-arrow-right"></i>
                        <span>Keluar</span>
                    </a>
                </li>
            </ul>
        </div>
        <div class="px-3 mt-5 text-center text-muted small">
            <!-- &copy; 2025 GeoDesa System -->
        </div>
    </div>
</div>
