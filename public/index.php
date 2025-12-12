<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/config.php';

header('Cache-Control: no-store');

$slug = isset($_GET['slug']) ? strtolower(trim((string)$_GET['slug'])) : '';
if ($slug === '' || !preg_match('/^[a-z0-9\-]{3,64}$/', $slug)) {
  http_response_code(404); exit('Not Found');
}
if (!isset($conn) || !($conn instanceof PDO)) {
  http_response_code(500); exit('DB not ready');
}

/* ---------- helpers ---------- */
function hasCol(PDO $db, string $table, string $col): bool {
  try { $q=$db->prepare("SHOW COLUMNS FROM {$table} LIKE ?"); $q->execute([$col]); return (bool)$q->fetchColumn(); }
  catch (Throwable $e) { return false; }
}
function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function fmtDate(?string $d): string { return $d ? date('d M Y', strtotime($d)) : '—'; }
function fmtAreaHa($m2): string {
  if (!is_numeric($m2)) return '—';
  $ha = ((float)$m2)/10000.0;
  return number_format($ha, 2, ',', '.').' ha';
}

/* ---------- fetch user/profile ---------- */
$hasUsername = hasCol($conn, 'users', 'username');
$hasName     = hasCol($conn, 'users', 'name');

$cols = ['id','share_title','share_description'];
if ($hasUsername) $cols[]='username';
if ($hasName)     $cols[]='name';
$colsSql = implode(',', $cols);

$u = null;
try {
  $st = $conn->prepare("SELECT {$colsSql} FROM users WHERE share_slug = :slug LIMIT 1");
  $st->execute([':slug'=>$slug]);
  $u = $st->fetch(PDO::FETCH_ASSOC) ?: null;
} catch (Throwable $e) {
  error_log('[public] users by slug: '.$e->getMessage());
}
if (!$u) { http_response_code(404); exit('User not found'); }

$userId      = (int)$u['id'];
$displayName = ($u['name'] ?? '') ?: (($u['username'] ?? '') ?: $slug);
$pageTitle   = ($u['share_title'] ?? '') ?: ('Peta Tematik — '.$displayName);
$pageDesc    = ($u['share_description'] ?? '') ?: ('Kumpulan peta tematik milik '.$displayName);

$scheme   = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host     = $_SERVER['HTTP_HOST'] ?? 'localhost';
$publicUrl= $scheme.'://'.$host.'/p/'.rawurlencode($slug);

/* ---------- log analytics ---------- */
require_once __DIR__ . '/../includes/metrics.php';
log_public_hit($conn, [
  'user_id' => $userId,
  'slug'    => $slug,
  'map_id'  => null,
]);

/* ---------- fetch maps (publish only) ---------- */
$tmHasDeleted = hasCol($conn,'tematik_maps','deleted_at');
$pdHasDeleted = hasCol($conn,'project_drawings','deleted_at');

$whereDeleted = $tmHasDeleted ? 'AND tm.deleted_at IS NULL' : '';
$joinPD      = 'LEFT JOIN project_drawings pd ON pd.tematik_id = tm.id '.($pdHasDeleted ? 'AND pd.deleted_at IS NULL' : '');

$maps = [];
try {
  $sql = "
    SELECT
      tm.id, tm.title, tm.method, tm.classes, tm.attribute, tm.created_at,
      MAX(lg.name)     AS layer_name,
      MAX(lg.filename) AS filename,
      COALESCE(SUM(pd.area_m2),0) AS area_m2,
      COUNT(pd.id)                 AS feat_count
    FROM tematik_maps tm
    LEFT JOIN layer_geojson lg ON lg.id = tm.layer_id
    {$joinPD}
    WHERE tm.user_id = :uid AND tm.is_public = 1 {$whereDeleted}
    GROUP BY tm.id, tm.title, tm.method, tm.classes, tm.attribute, tm.created_at
    ORDER BY tm.title ASC
  ";
  $st = $conn->prepare($sql);
  $st->execute([':uid'=>$userId]);
  $maps = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
  error_log('[public] maps: '.$e->getMessage());
}

/* ---------- fetch agendas (optional table) ---------- */
$agendas = [];
try {
  $st = $conn->prepare('SELECT id, title, date_start, date_end, location FROM agendas WHERE user_id = :uid ORDER BY COALESCE(date_start, created_at) DESC LIMIT 200');
  $st->execute([':uid'=>$userId]);
  $agendas = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
  /* ignore if table missing */
}

/* ---------- stats ---------- */
$mapCount = count($maps);
$totalAreaM2 = 0.0;
$lastCreated = null;
foreach ($maps as $m) {
  if (isset($m['area_m2']) && is_numeric($m['area_m2'])) $totalAreaM2 += (float)$m['area_m2'];
  $cd = $m['created_at'] ?? null;
  if ($cd && (!$lastCreated || strtotime($cd) > strtotime($lastCreated))) $lastCreated = $cd;
}
$totalAreaHaTxt = fmtAreaHa($totalAreaM2);
$updatedTxt     = $lastCreated ? fmtDate($lastCreated) : '—';
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title><?= h($pageTitle) ?></title>
  <meta name="description" content="<?= h($pageDesc) ?>">
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <!-- Open Graph -->
  <meta property="og:title" content="<?= h($pageTitle) ?>">
  <meta property="og:description" content="<?= h($pageDesc) ?>">
  <meta property="og:type" content="website">
  <link rel="canonical" href="<?= h($publicUrl) ?>">

  <!-- PWA manifest & iOS meta -->
  <link rel="manifest" href="/public/manifest.php?slug=<?= urlencode($slug) ?>">
  <meta name="theme-color" content="#0f172a">
  <link rel="apple-touch-icon" href="/public/icons/icon-192.png">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="black">

  <style>
    :root{
      --bg:        #f1f5f9;   /* latar belakang halaman */
      --surface:   #ffffff;   /* kartu / panel */
      --ink:       #0f172a;   /* teks utama */
      --muted:     #64748b;   /* teks sekunder */
      --line:      #d1d9e6;   /* garis/border */

      --primary:   #1d4ed8;   /* biru utama */
      --accent:    #0f766e;   /* hijau kebiruan */

      --badge-bg:  #e0ecff;
      --badge-bd:  #b0c4ff;
      --badge-ink: #1e3a8a;

      --radius-xl: 18px;
      --shadow-soft: 0 12px 32px rgba(15,23,42,.08);
      --shadow-card: 0 8px 24px rgba(15,23,42,.06);
    }

    *{box-sizing:border-box}
    html,body{height:100%}
    body{
      margin:0;
      font:400 15px/1.7 system-ui,-apple-system,Segoe UI,Roboto,Ubuntu,Arial,sans-serif;
      color:var(--ink);
      background:var(--bg);
    }
    a{color:var(--primary); text-decoration:none}
    a:hover{text-decoration:underline}
    img{max-width:100%;height:auto}

    /* HEADER / GOV BAR */
    .mast{
      position:sticky; top:0; z-index:20;
      backdrop-filter:blur(8px);
      background:#0f172a;
      color:#e5e7eb;
      border-bottom:1px solid #111827;
    }
    .mast-inner{
      max-width:1120px;
      margin:0 auto;
      padding:10px 20px;
      display:flex;
      align-items:center;
      gap:14px;
    }
    .mast-logo{
      width:34px;height:34px;border-radius:999px;
      display:flex;align-items:center;justify-content:center;
      background:#f59e0b;
      box-shadow:0 4px 10px rgba(0,0,0,.35);
      font-size:18px;
    }
    .mast-text{
      display:flex;
      flex-direction:column;
      gap:2px;
    }
    .mast-title{
      font-size:15px;
      font-weight:700;
      letter-spacing:.03em;
      text-transform:uppercase;
    }
    .mast-sub{
      font-size:12px;
      color:#cbd5f5;
    }
    .mast-user{
      margin-left:auto;
      font-size:13px;
      color:#cbd5f5;
      display:flex;
      align-items:center;
      gap:8px;
    }
    .mast-user span.tag{
      padding:3px 9px;
      border-radius:999px;
      border:1px solid #475569;
      font-size:11px;
      text-transform:uppercase;
      letter-spacing:.04em;
    }

    .page{
      max-width:1120px;
      margin:0 auto;
      padding:20px 20px 28px;
    }

    /* HERO */
    .hero{
      margin-top:18px;
      padding:22px 24px 20px;
      border-radius:var(--radius-xl);
      background:#ffffff;
      box-shadow:var(--shadow-soft);
      border:1px solid var(--line);
      position:relative;
      overflow:hidden;
    }
    .hero-header{
      display:flex;
      flex-wrap:wrap;
      gap:14px;
      align-items:flex-start;
    }
    .hero-title{
      margin:0;
      font-size:26px;
      letter-spacing:.02em;
      font-weight:700;
      color:#020617;
    }
    .hero-desc{
      margin-top:6px;
      max-width:70ch;
      color:var(--muted);
    }
    .hero-meta{
      margin-left:auto;
      text-align:right;
      min-width:170px;
      font-size:13px;
      color:var(--muted);
    }
    .hero-meta strong{display:block;color:var(--ink);font-size:14px}

    .hero-chips{
      margin-top:14px;
      display:flex;
      flex-wrap:wrap;
      gap:8px;
    }
    .chip{
      display:inline-flex;
      align-items:center;
      gap:6px;
      padding:6px 10px;
      border-radius:999px;
      background:#e5edff;
      border:1px solid #c3d3ff;
      font-size:12px;
      color:#1e3a8a;
      white-space:nowrap;
    }

    .hero-actions{
      margin-top:14px;
      display:flex;
      flex-wrap:wrap;
      gap:10px;
    }
    .btn{
      display:inline-flex;
      align-items:center;
      justify-content:center;
      gap:6px;
      padding:8px 14px;
      border-radius:999px;
      border:1px solid #cbd5e1;
      background:#f8fafc;
      color:#0f172a;
      font-size:13px;
      font-weight:500;
      cursor:pointer;
      text-decoration:none;
      transition:background .15s ease, box-shadow .15s ease, transform .1s ease;
    }
    .btn-primary{
      background:#1d4ed8;
      color:#eff6ff;
      border-color:#1d4ed8;
      box-shadow:0 8px 20px rgba(37,99,235,.35);
    }
    .btn-outline{
      background:#f9fafb;
    }
    .btn:hover{
      text-decoration:none;
      transform:translateY(-1px);
      box-shadow:0 8px 18px rgba(15,23,42,.18);
    }
    .btn-primary:hover{
      background:#1e40af;
    }
    .link-pill{
      padding:7px 12px;
      border-radius:999px;
      font:500 12px ui-monospace, SFMono-Regular, Menlo, monospace;
      border:1px dashed #cbd5e1;
      background:#f8fafc;
      color:#0f172a;
      max-width:100%;
      overflow:hidden;
      text-overflow:ellipsis;
      white-space:nowrap;
    }

    /* SECTION TITLES */
    .section{
      margin-top:28px;
    }
    .section-header{
      display:flex;
      align-items:flex-end;
      gap:8px;
      margin-bottom:10px;
    }
    .section-title{
      font-size:18px;
      font-weight:600;
      margin:0;
      display:flex;
      align-items:center;
      gap:8px;
      color:#020617;
    }
    .section-pill{
      width:8px;height:18px;border-radius:999px;
      background:#1d4ed8;
    }
    .section-note{
      margin-left:auto;
      font-size:13px;
      color:var(--muted);
    }

    /* FILTER BAR */
    .toolbar{
      display:flex;
      flex-wrap:wrap;
      gap:10px;
      align-items:center;
      margin-bottom:14px;
    }
    .search-box{
      position:relative;
      flex:1;
      min-width:220px;
      max-width:440px;
    }
    .search-input{
      width:100%;
      padding:9px 12px 9px 32px;
      border-radius:999px;
      border:1px solid var(--line);
      background:#ffffff;
      outline:none;
      font-size:14px;
      color:var(--ink);
      box-shadow:0 1px 0 rgba(148,163,184,.25);
    }
    .search-input:focus{
      border-color:var(--primary);
      box-shadow:0 0 0 3px rgba(37,99,235,.18);
    }
    .search-icon{
      position:absolute;
      left:11px; top:50%; transform:translateY(-50%);
      font-size:14px;
      color:var(--muted);
    }
    .counter{
      font-size:13px;
      color:var(--muted);
    }

    /* GRID & CARD */
    .grid{
      display:grid;
      gap:16px;
      grid-template-columns:repeat(auto-fit,minmax(290px,1fr));
    }
    .card{
      position:relative;
      border-radius:16px;
      background:var(--surface);
      border:1px solid #cbd5e1;
      box-shadow:var(--shadow-card);
      padding:14px 14px 12px;
      overflow:hidden;
    }
    .card::before{
      content:"";
      position:absolute;
      inset:0 auto auto 0;
      height:4px;
      width:100%;
      background:#1d4ed8; /* default */
    }

    /* Varian warna per-card: cerah, solid, beda-beda */
    .card-color-0::before{ background:#1d4ed8; } /* biru */
    .card-color-1::before{ background:#0f766e; } /* teal / hijau kebiruan */
    .card-color-2::before{ background:#b45309; } /* oranye coklat (tanah) */
    .card-color-3::before{ background:#7c2d12; } /* oranye tua / bata */
    .card-color-4::before{ background:#4f46e5; } /* ungu indigo */
    .card-color-5::before{ background:#15803d; } /* hijau */

    .card-color-0{ border-color:#bfdbfe; }
    .card-color-1{ border-color:#99f6e4; }
    .card-color-2{ border-color:#fed7aa; }
    .card-color-3{ border-color:#fecaca; }
    .card-color-4{ border-color:#c7d2fe; }
    .card-color-5{ border-color:#bbf7d0; }

    .card-header{
      display:flex;
      align-items:flex-start;
      gap:10px;
      margin-bottom:6px;
    }
    .card-title{
      margin:0;
      font-size:16px;
      font-weight:600;
    }
    .card-title a{text-decoration:none;color:inherit}
    .card-title a:hover{text-decoration:underline}
    .card-badge-block{
      margin-left:auto;
      text-align:right;
      min-width:120px;
    }
    .badge{
      display:inline-block;
      padding:3px 9px;
      border-radius:999px;
      border:1px solid var(--badge-bd);
      background:var(--badge-bg);
      font-size:12px;
      color:var(--badge-ink);
      margin-bottom:4px;
    }
    .card-meta-small{
      font-size:12px;
      color:var(--muted);
    }
    .card-sub{
      font-size:13px;
      color:var(--muted);
      margin-bottom:8px;
    }
    .meta-grid{
      display:grid;
      gap:8px;
      grid-template-columns:repeat(auto-fit,minmax(150px,1fr));
      margin-top:6px;
    }
    .kv{
      border-radius:10px;
      border:1px solid #e2e8f0;
      padding:7px 10px;
      background:#f8fafc;
    }
    .kv .k{
      font-size:11px;
      text-transform:uppercase;
      letter-spacing:.04em;
      color:#94a3b8;
      margin-bottom:2px;
    }
    .kv .v{
      font-size:13px;
      font-weight:600;
      color:#020617;
    }
    .card-cta{
      margin-top:9px;
      display:flex;
      justify-content:flex-end;
    }

    .muted-block{
      border-radius:16px;
      border:1px dashed var(--line);
      background:#f8fafc;
      padding:14px 14px 12px;
      color:var(--muted);
      font-size:14px;
    }

    /* TABLE (AGENDA) */
    .table-wrap{
      border-radius:16px;
      overflow:hidden;
      box-shadow:var(--shadow-card);
      border:1px solid #cbd5e1;
      background:var(--surface);
    }
    table{width:100%;border-collapse:collapse}
    th,td{
      padding:10px 12px;
      border-bottom:1px solid #e2e8f0;
      font-size:14px;
      text-align:left;
      vertical-align:top;
    }
    th{
      background:#f8fafc;
      font-weight:600;
      color:#475569;
    }
    tbody tr:nth-child(even){
      background:#f9fbff;
    }
    tr:last-child td{border-bottom:none}

    /* FOOTER */
    footer{
      margin-top:30px;
      font-size:12px;
      color:#94a3b8;
      text-align:center;
    }

    @media (max-width:640px){
      .hero{
        padding:18px 16px 16px;
        border-radius:16px;
      }
      .hero-header{
        flex-direction:column;
        align-items:flex-start;
      }
      .hero-meta{
        margin-left:0;
        text-align:left;
      }
      .card{
        padding:12px 12px 10px;
      }
    }
  </style>
</head>
<body>

  <header class="mast">
    <div class="mast-inner">
      <div class="mast-logo" aria-hidden="true">🏛️</div>
      <div class="mast-text">
        <div class="mast-title">Sistem Informasi Pemetaan</div>
        <div class="mast-sub">Portal Peta Tematik Pemerintah Desa</div>
      </div>
      <div class="mast-user">
        <span><?= h($displayName) ?></span>
        <span class="tag">Halaman Publik</span>
      </div>
    </div>
  </header>

  <main class="page">
    <!-- HERO -->
    <section class="hero" aria-labelledby="hero-title">
      <div class="hero-header">
        <div>
          <h1 id="hero-title" class="hero-title"><?= h($pageTitle) ?></h1>
          <p class="hero-desc"><?= h($pageDesc) ?></p>
        </div>
        <div class="hero-meta">
          <strong><?= (int)$mapCount ?> peta tematik</strong>
          <span>Total luas: <?= h($totalAreaHaTxt) ?></span><br>
          <span>Terakhir diperbarui: <?= h($updatedTxt) ?></span>
        </div>
      </div>

      <div class="hero-chips" aria-label="Ringkasan">
        <div class="chip">👤 <?= h($displayName) ?></div>
        <div class="chip">🗺️ Peta dipublikasi: <?= (int)$mapCount ?></div>
        <div class="chip">📏 Total luas: <?= h($totalAreaHaTxt) ?></div>
      </div>

      <div class="hero-actions">
        <div class="link-pill" id="publink"><?= h($publicUrl) ?></div>
        <a class="btn btn-primary" href="<?= h($publicUrl) ?>" target="_blank" rel="noopener">
          Buka Halaman Publik
        </a>
        <button class="btn btn-outline" type="button" onclick="copyPubLink()">
          Salin Tautan
        </button>
        <a class="btn btn-outline" href="/public/agenda.ics?slug=<?= h($slug) ?>">
          Unduh Agenda (.ics)
        </a>
      </div>
    </section>

    <!-- MAPS SECTION -->
    <section class="section" aria-labelledby="maps-title">
      <div class="section-header">
        <h2 id="maps-title" class="section-title">
          <span class="section-pill"></span>
          Peta Tematik
        </h2>
        <div class="section-note">Daftar peta yang telah dipublikasi untuk umum.</div>
      </div>

      <div class="toolbar">
        <div class="search-box">
          <span class="search-icon">🔍</span>
          <input id="mapSearch" class="search-input" type="search"
                 placeholder="Cari peta berdasarkan judul, metode, atau atribut…">
        </div>
        <span class="counter" id="mapCount"></span>
      </div>

      <?php if (!$maps): ?>
        <div class="muted-block">
          Belum ada peta tematik yang dipublikasi untuk halaman ini.
        </div>
      <?php else: ?>
        <div class="grid">
          <?php $__i = 0; foreach ($maps as $m): ?>
            <?php
              $meta = [];
              if (!empty($m['method']))   $meta[] = h($m['method']);
              if (isset($m['classes']) && $m['classes']!=='') $meta[] = 'Kelas '.(int)$m['classes'];
              if (!empty($m['attribute'])) $meta[] = 'Atribut: '.h($m['attribute']);
              $metaText = $meta ? implode(' • ', $meta) : '—';

              $areaText  = (isset($m['area_m2']) && is_numeric($m['area_m2'])) ? fmtAreaHa((float)$m['area_m2']) : '—';
              $featTotal = (int)($m['feat_count'] ?? 0);

              $layerLabel = '—';
              if (!empty($m['layer_name']))       { $layerLabel = (string)$m['layer_name']; }
              elseif (!empty($m['filename']))     { $layerLabel = (string)$m['filename'];   }

              $keys = strtolower(trim((string)($m['title'] ?? '') . ' ' . (string)($m['method'] ?? '') . ' ' . (string)($m['attribute'] ?? '')));
              $colorClass = 'card-color-' . ($__i % 6);
              $__i++;
            ?>
            <article class="card <?= $colorClass ?>" data-keys="<?= h($keys) ?>">
              <div class="card-header">
                <div>
                  <h3 class="card-title">
                    <a href="/public/tematik.php?id=<?= (int)$m['id'] ?>&slug=<?= h($slug) ?>">
                      <?= h($m['title']) ?>
                    </a>
                  </h3>
                  <div class="card-sub"><?= $metaText ?></div>
                </div>
                <div class="card-badge-block">
                  <span class="badge"><?= $areaText ?></span><br>
                  <span class="card-meta-small">
                    Dibuat: <?= h(fmtDate($m['created_at'] ?? null)) ?>
                  </span>
                </div>
              </div>

              <div class="meta-grid" aria-label="Rincian peta">
                <div class="kv">
                  <div class="k">Nama Peta</div>
                  <div class="v"><?= h($m['title'] ?? '—') ?></div>
                </div>
                <div class="kv">
                  <div class="k">Luas</div>
                  <div class="v"><?= $areaText ?></div>
                </div>
                <div class="kv">
                  <div class="k">Jumlah Fitur</div>
                  <div class="v"><?= $featTotal ?></div>
                </div>
                <div class="kv">
                  <div class="k">Metode</div>
                  <div class="v"><?= !empty($m['method']) ? h($m['method']) : '—' ?></div>
                </div>
                <div class="kv">
                  <div class="k">Kelas</div>
                  <div class="v"><?= isset($m['classes']) && $m['classes'] !== '' ? (int)$m['classes'] : '—' ?></div>
                </div>
                <div class="kv">
                  <div class="k">Atribut</div>
                  <div class="v"><?= !empty($m['attribute']) ? h($m['attribute']) : '—' ?></div>
                </div>
                <div class="kv">
                  <div class="k">Layer</div>
                  <div class="v"><?= h($layerLabel) ?></div>
                </div>
                <div class="kv">
                  <div class="k">Tanggal Dibuat</div>
                  <div class="v"><?= h(fmtDate($m['created_at'] ?? null)) ?></div>
                </div>
              </div>

              <div class="card-cta">
                <a class="btn btn-outline"
                   href="/public/tematik.php?id=<?= (int)$m['id'] ?>&slug=<?= h($slug) ?>">
                  Lihat Peta
                </a>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>

    <!-- AGENDA SECTION -->
    <section class="section" aria-labelledby="agenda-title">
      <div class="section-header">
        <h2 id="agenda-title" class="section-title">
          <span class="section-pill"></span>
          Agenda
        </h2>
        <div class="section-note">Kegiatan terkait pemetaan dan pembangunan wilayah.</div>
      </div>

      <?php if (!$agendas): ?>
        <div class="muted-block">
          Belum ada agenda yang dicatat untuk halaman ini.
        </div>
      <?php else: ?>
        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>Agenda</th>
                <th>Tanggal</th>
                <th>Lokasi</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($agendas as $a): ?>
                <tr>
                  <td><?= h($a['title']) ?></td>
                  <td>
                    <?php
                      $ds = $a['date_start'] ?? null; $de = $a['date_end'] ?? null;
                      echo ($ds && $de && $ds!==$de)
                        ? (h(fmtDate($ds)).' – '.h(fmtDate($de)))
                        : h(fmtDate($ds ?: $de));
                    ?>
                  </td>
                  <td><?= h($a['location'] ?? '—') ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>

    <footer>
      © <?= date('Y') ?> Pemerintah Daerah • Portal Pemetaan • Halaman publik: /p/<?= h($slug) ?>
    </footer>
  </main>

  <script>
    function copyPubLink(){
      const el = document.getElementById('publink'); if(!el) return;
      const text = el.textContent.trim();
      if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(text).then(
          () => alert('Tautan publik disalin'),
          () => fallbackCopy(text)
        );
      } else {
        fallbackCopy(text);
      }
      function fallbackCopy(t){
        const ta=document.createElement('textarea'); ta.value=t; document.body.appendChild(ta);
        ta.select();
        try{ document.execCommand('copy'); alert('Tautan publik disalin'); }
        catch(e){ prompt('Salin manual:', t); }
        ta.remove();
      }
    }

    // Filter kartu peta (client-side)
    (function(){
      const q = document.getElementById('mapSearch');
      const cards = Array.from(document.querySelectorAll('article.card[data-keys]'));
      const label = document.getElementById('mapCount');
      const total = cards.length;
      function refresh(){
        const s = (q?.value || '').trim().toLowerCase();
        let vis = 0;
        cards.forEach(c=>{
          const keys = (c.getAttribute('data-keys')||'').toLowerCase();
          const ok = !s || keys.includes(s);
          c.style.display = ok ? '' : 'none';
          if (ok) vis++;
        });
        if (label) {
          label.textContent = s
            ? `Menampilkan ${vis} dari ${total} peta`
            : `${total} peta dipublikasi`;
        }
      }
      if (q) q.addEventListener('input', refresh);
      refresh();
    })();
  </script>

  <!-- Service Worker registration (NEW) -->
  <script>
    if ('serviceWorker' in navigator) {
      window.addEventListener('load', function () {
        navigator.serviceWorker
          .register('/public/sw.js', { scope: '/public/' })
          .then(() => console.log('Service worker terdaftar'))
          .catch(console.error);
      });
    }
  </script>
</body>
</html>
