<?php
declare(strict_types=1);
error_reporting(E_ALL); ini_set('display_errors','0');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../includes/config.php';
$auth = __DIR__ . '/../includes/auth.php'; if (is_file($auth)) require_once $auth;

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['user_id'])) { header('Location: /login.php'); exit; }
$uid = (int)$_SESSION['user_id'];

if (!isset($conn) || !($conn instanceof PDO)) { http_response_code(500); exit('DB not ready'); }

// Ringkasan 7 hari
$sum7 = 0; $uniq7 = 0;
try {
  $q1 = $conn->prepare("SELECT COUNT(*) FROM public_hits WHERE user_id = :u AND created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)");
  $q1->execute([':u'=>$uid]); $sum7 = (int)$q1->fetchColumn();

  $q2 = $conn->prepare("SELECT COUNT(DISTINCT ip) FROM public_hits WHERE user_id = :u AND created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)");
  $q2->execute([':u'=>$uid]); $uniq7 = (int)$q2->fetchColumn();
} catch (Throwable $e) {}

// Per-hari 14 hari
$labels=[]; $series=[];
try {
  $q = $conn->prepare("
    SELECT DATE(created_at) d, COUNT(*) c
    FROM public_hits
    WHERE user_id = :u AND created_at >= DATE_SUB(CURDATE(), INTERVAL 14 DAY)
    GROUP BY d ORDER BY d
  ");
  $q->execute([':u'=>$uid]);
  while ($r = $q->fetch(PDO::FETCH_ASSOC)) { $labels[]=$r['d']; $series[]=(int)$r['c']; }
} catch (Throwable $e) {}

// Top peta 30 hari
$topMaps=[];
try {
  $q = $conn->prepare("
    SELECT COALESCE(tm.title, CONCAT('Peta #', ph.map_id)) AS title, ph.map_id, COUNT(*) AS c
    FROM public_hits ph
    LEFT JOIN tematik_maps tm ON tm.id = ph.map_id
    WHERE ph.user_id = :u AND ph.created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) AND ph.map_id IS NOT NULL
    GROUP BY ph.map_id
    ORDER BY c DESC
    LIMIT 10
  ");
  $q->execute([':u'=>$uid]);
  $topMaps = $q->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {}

// Top referer 30 hari
$topRef=[];
try {
  $q = $conn->prepare("
    SELECT referer, COUNT(*) c
    FROM public_hits
    WHERE user_id = :u AND created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
      AND referer IS NOT NULL AND referer <> ''
    GROUP BY referer
    ORDER BY c DESC
    LIMIT 10
  ");
  $q->execute([':u'=>$uid]);
  $topRef = $q->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {}

include __DIR__ . '/../includes/header.php';
?>

<!-- Override semua warna teks jadi putih terang -->
<style>
  :root { --text-strong: #ffffff; }
  body, .card, .card * { color: #ffffff !important; }
  .text-muted { color: #ffffff !important; opacity: 0.92; }
  .nav-link, .btn, .badge, .form-label, label, a { color: #ffffff !important; }
  table thead th, table tbody td { color: #ffffff !important; }
</style>

<h2 class="h4 mb-3">Analytics Publik</h2>

<div class="row g-3">
  <div class="col-lg-4">
    <div class="card p-3">
      <div class="text-muted">Views (7 hari)</div>
      <div style="font-size:28px;font-weight:800"><?= (int)$sum7 ?></div>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="card p-3">
      <div class="text-muted">Unique IP (7 hari)</div>
      <div style="font-size:28px;font-weight:800"><?= (int)$uniq7 ?></div>
    </div>
  </div>
  <div class="col-lg-12">
    <div class="card p-3">
      <div class="d-flex justify-content-between align-items-center">
        <h5 class="mb-2">Views per Hari (14 hari)</h5>
      </div>
      <canvas id="viewsChart" height="80"></canvas>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="card p-3">
      <h5 class="mb-2">Top Peta (30 hari)</h5>
      <?php if (!$topMaps): ?>
        <div class="text-muted">Belum ada data.</div>
      <?php else: ?>
        <ul class="mb-0">
          <?php foreach ($topMaps as $t): ?>
            <li><?= htmlspecialchars((string)$t['title']) ?> — <span class="text-muted"><?= (int)$t['c'] ?> views</span></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="card p-3">
      <h5 class="mb-2">Top Referer (30 hari)</h5>
      <?php if (!$topRef): ?>
        <div class="text-muted">Belum ada data.</div>
      <?php else: ?>
        <ul class="mb-0">
          <?php foreach ($topRef as $r): ?>
            <li><?= htmlspecialchars((string)$r['referer']) ?> — <span class="text-muted"><?= (int)$r['c'] ?> hits</span></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
  (function(){
    const ctx = document.getElementById('viewsChart').getContext('2d');
    const labels = <?= json_encode($labels, JSON_UNESCAPED_UNICODE) ?>;
    const data   = <?= json_encode($series, JSON_UNESCAPED_UNICODE) ?>;
    new Chart(ctx, {
      type: 'line',
      data: {
        labels: labels,
        datasets: [{
          label: 'Views',
          data: data,
          tension: .25,
          borderColor: '#ffffff',
          backgroundColor: 'rgba(255,255,255,0.15)',
          pointBackgroundColor: '#ffffff',
          pointBorderColor: '#ffffff'
        }]
      },
      options: {
        responsive: true,
        plugins: {
          legend: { display: false, labels: { color: '#ffffff' } },
          tooltip: { titleColor: '#ffffff', bodyColor: '#ffffff' }
        },
        scales: {
          x: {
            ticks: { color: '#ffffff' },
            grid:  { color: 'rgba(255,255,255,0.15)' }
          },
          y: {
            beginAtZero: true,
            ticks: { precision: 0, color: '#ffffff' },
            grid:  { color: 'rgba(255,255,255,0.15)' }
          }
        }
      }
    });
  })();
</script>
