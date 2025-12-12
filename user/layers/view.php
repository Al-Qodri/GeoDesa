<?php
declare(strict_types=1);
error_reporting(E_ALL); ini_set('display_errors','0');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/constants.php';
require_once __DIR__ . '/../includes/auth.php';

if (!isset($conn) && isset($pdo) && $pdo instanceof PDO) { $conn = $pdo; }
if (session_status() !== PHP_SESSION_ACTIVE) session_start();

$id  = (int)($_GET['id'] ?? 0);
$uid = (int)($_SESSION['user_id'] ?? 0);

// Ambil layer milik user ini; jika tidak ada, cek yang publik
$st = $conn->prepare("SELECT id,user_id,name,notes,is_public,created_at FROM layer_geojson WHERE id=? LIMIT 1");
$st->execute([$id]);
$layer = $st->fetch(PDO::FETCH_ASSOC);

if (!$layer) { http_response_code(404); exit('Layer tidak ditemukan'); }
if ((int)$layer['user_id'] !== $uid && (int)$layer['is_public'] !== 1) { http_response_code(403); exit('Akses ditolak'); }

include __DIR__ . '/../includes/header.php';
?>
<h2 class="h4 mb-1">Layer: <?= htmlspecialchars($layer['name']) ?></h2>
<div class="text-muted small mb-3">
  Pemilik: <?= ((int)$layer['user_id']===$uid)?'Anda':'Pengguna lain' ?> •
  Publik: <?= ((int)$layer['is_public']===1)?'Ya':'Tidak' ?> •
  Dibuat: <?= htmlspecialchars((string)$layer['created_at']) ?>
  <?php if (!empty($layer['notes'])): ?> • Catatan: <?= htmlspecialchars($layer['notes']) ?><?php endif; ?>
</div>

<div class="card p-2 mb-3">
  <div id="map" style="height:75vh;border-radius:10px"></div>
</div>

<div class="card p-3 mb-3">
  <div class="d-flex flex-wrap gap-2">
    <a class="btn btn-outline-light" href="/user/layers/index.php">&larr; Kembali</a>
    <a class="btn btn-success" target="_blank" href="/user/api/layer_single.php?id=<?= (int)$layer['id'] ?>">Unduh GeoJSON</a>
    <!-- Tempatkan tombol “Jadikan Proyek” di sini nanti bila feature proyek diaktifkan -->
  </div>
</div>

<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
document.addEventListener('DOMContentLoaded', async () => {
  const map = L.map('map').setView([-6.5, 106], 9);
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {maxZoom: 19, attribution: '&copy; OpenStreetMap'}).addTo(map);

  try{
    const res = await fetch('/user/api/layer_single.php?id=<?= (int)$layer['id'] ?>');
    const gj = await res.json();

    const lyr = L.geoJSON(gj, { style:{ color:'#22c55e', weight:2, fillOpacity:0.2 } }).addTo(map);
    try { const b = lyr.getBounds(); if (b.isValid()) map.fitBounds(b.pad(0.1)); } catch(e){}
  }catch(e){
    alert('Gagal memuat layer.');
  }
});
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>
