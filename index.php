<?php
/**
 * MAIN ENTRY POINT - PETA DESA
 * ----------------------------------------
 * File ini bertugas mengarahkan pengunjung ke halaman depan (Landing Page).
 * Tidak lagi langsung ke Admin Login.
 */

// 1. Definisi path Landing Page & Login Page
$landing_page = 'public/home.php';
$login_page   = 'admin/login.php';

// 2. Cek ketersediaan file Landing Page
if (file_exists(__DIR__ . '/' . $landing_page)) {
    // Jika Landing Page ada, arahkan ke sana
    header("Location: " . $landing_page);
    exit;
} 
// 3. Jika Landing Page hilang/belum dibuat, arahkan ke Login sebagai fallback
elseif (file_exists(__DIR__ . '/' . $login_page)) {
    header("Location: " . $login_page);
    exit;
} 
// 4. Jika keduanya tidak ada (Error Fatal)
else {
    echo "<h3>Sistem Error: Halaman Home atau Login tidak ditemukan.</h3>";
    echo "<p>Pastikan file <code>public/home.php</code> atau <code>admin/login.php</code> sudah ada.</p>";
    exit;
}
?>