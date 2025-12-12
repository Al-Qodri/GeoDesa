<?php
declare(strict_types=1);
/**
 * Header/Layout User (Sidebar Modern + Topbar)
 * Brand: "CitraDesa • User"
 */
header('Cache-Control: no-store');
if (session_status() !== PHP_SESSION_ACTIVE) session_start();

$activeUri = (string)($_SERVER['REQUEST_URI'] ?? '/');
function is_active_u(string $needle, string $haystack): bool {
  return stripos($haystack, $needle) !== false;
}
$username = (string)($_SESSION['username'] ?? 'user');
$role     = (string)($_SESSION['role'] ?? 'USER');
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>CitraDesa • User</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <!-- Bootstrap -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

  <style>
    :root{
      /* Palet gelap profesional */
      --bg:        #020617;
      --text:      #e5edff;
      --muted:     #9ca3af;

      --card:      #020617;
      --card-soft: #020617;
      --card-elev: #0b1220;
      --line:      #1f2937;

      --accent:    #22c55e;
      --accent-2:  #06b6d4;
      --accent-3:  #6366f1;

      --sidebar-w:    260px;
      --sidebar-w-sm: 78px;
      --topbar-h:     60px;
    }

    *,
    *::before,
    *::after{
      box-sizing: border-box;
    }

    body{
      margin:0;
      background: radial-gradient(circle at top left, #0b1120 0, #020617 55%);
      color:var(--text);
      font-family: system-ui,-apple-system,Segoe UI,Roboto,Ubuntu,Arial,sans-serif;
      font-size:.95rem;
      line-height:1.6;
    }

    a{
      color:inherit;
      text-decoration:none;
    }
    a:hover{
      text-decoration:none;
    }

    /* ===== LAYOUT UTAMA ===== */
    .layout{
      display:flex;
      min-height:100vh;
      width:100%;
    }

    /* ===== SIDEBAR ===== */
    .sidebar{
      width:var(--sidebar-w);
      background:linear-gradient(180deg,#020617 0,#020617 45%,#020617 100%);
      border-right:1px solid var(--line);
      position:sticky;
      top:0;

      /* >>> Tambahan: sidebar bisa scroll sendiri <<< */
      height:100vh;
      overflow-y:auto;
      overflow-x:hidden;

      padding:12px 10px 18px;
      display:flex;
      flex-direction:column;
      gap:6px;
      transition:width .2s ease, transform .2s ease;
      box-shadow: 10px 0 30px rgba(0,0,0,.55);
      z-index:50;
    }
    .sidebar.collapsed{
      width:var(--sidebar-w-sm);
    }

    .brand{
      display:flex;
      align-items:center;
      gap:10px;
      padding:10px 10px 6px;
      margin-bottom:4px;
    }
    .logo{
      width:30px;
      height:30px;
      border-radius:10px;
      background:radial-gradient(circle at 30% 20%,#f97316 0,#eab308 40%,#22c55e 80%);
      box-shadow:0 8px 20px rgba(0,0,0,.6);
    }
    .title{
      font-weight:800;
      letter-spacing:.02em;
      white-space:nowrap;
    }

    .sb-title{
      padding:8px 12px 4px;
      color:var(--muted);
      font-size:.7rem;
      text-transform:uppercase;
      letter-spacing:.12em;
    }

    .nav-item{
      display:flex;
      align-items:center;
      gap:10px;
      padding:9px 12px;
      margin:3px 6px;
      border-radius:12px;
      color:#e5e7eb;
      border:1px solid transparent;
      background:transparent;
      transition:background .15s ease,border-color .15s ease,transform .08s ease;
    }
    .nav-item:hover{
      background:#020617;
      border-color:#1e293b;
      transform:translateY(-1px);
    }
    .nav-item.active{
      background:linear-gradient(90deg,rgba(6,182,212,.22),rgba(99,102,241,.22));
      border-color:#38bdf8;
      color:#f9fafb;
    }
    .nav-ic{
      width:24px;
      text-align:center;
      flex:0 0 24px;
    }
    .nav-tx{
      white-space:nowrap;
      overflow:hidden;
      text-overflow:ellipsis;
      font-size:.9rem;
    }

    .sidebar.collapsed .nav-tx,
    .sidebar.collapsed .sb-title,
    .sidebar.collapsed .title{
      display:none;
    }

    .sidebar.collapsed .brand{
      justify-content:center;
    }

    /* ===== TOPBAR ===== */
    .topbar{
      height:var(--topbar-h);
      display:flex;
      align-items:center;
      justify-content:space-between;
      background:linear-gradient(90deg,var(--accent-2),var(--accent-3),var(--accent));
      color:#f9fafb;
      border-bottom:1px solid rgba(15,23,42,.4);
      padding:0 14px 0 18px;
      position:sticky;
      top:0;
      z-index:40;
    }

    .toggle-btn{
      display:inline-flex;
      align-items:center;
      gap:8px;
      padding:7px 12px;
      border-radius:999px;
      border:1px solid rgba(255,255,255,.4);
      background:rgba(15,23,42,.25);
      color:#f9fafb;
      font-size:.9rem;
      cursor:pointer;
      transition:background .15s ease, transform .08s ease, box-shadow .15s ease;
    }
    .toggle-btn:hover{
      background:rgba(15,23,42,.4);
      box-shadow:0 6px 14px rgba(15,23,42,.45);
      transform:translateY(-1px);
    }

    .userpill{
      display:inline-flex;
      align-items:center;
      gap:8px;
      padding:7px 12px;
      border-radius:999px;
      border:1px solid rgba(255,255,255,.35);
      background:rgba(15,23,42,.3);
      font-size:.85rem;
    }
    .userpill .badge{
      font-size:.7rem;
      text-transform:uppercase;
      letter-spacing:.05em;
    }

    /* ===== KONTEN ===== */
    .content{
      flex:1;
      display:flex;
      flex-direction:column;
      min-width:0;
    }
    .page{
      max-width:1200px;
      width:100%;
      margin:0 auto;
      padding:18px 18px 32px;
    }

    /* Card default di area user */
    .card{
      background:var(--card-elev);
      border-radius:18px;
      border:1px solid #111827;
      box-shadow:0 14px 30px rgba(15,23,42,.65);
      color:#e5e7eb;
    }
    .card.bg-white,
    .card.border-0{
      /* Untuk card putih yang kamu pakai di dashboard & form */
      background:#ffffff;
      color:#111827;
      box-shadow:0 10px 24px rgba(15,23,42,.18);
      border-radius:18px;
    }

    /* Helper: untuk header di atas card, di background gelap */
    .page-header-dark,
    .page-header-dark h1,
    .page-header-dark h2,
    .page-header-dark h3,
    .page-header-dark h4,
    .page-header-dark h5,
    .page-header-dark h6,
    .page-header-dark p,
    .page-header-dark span,
    .page-header-dark small{
      color:#f9fafb !important;
    }
    .page-header-dark .text-muted,
    .page-header-dark .text-secondary{
      color:#d1d5db !important;
    }

    /* RESPONSIVE: sidebar jadi overlay di layar kecil */
    @media (max-width:992px){
      .sidebar{
        position:fixed;
        left:0;
        top:0;
        transform:translateX(-100%);
      }
      .sidebar.show{
        transform:translateX(0);
      }
      .topbar{
        padding-inline:12px;
      }
      .page{
        padding-inline:14px;
      }
      .sidebar-backdrop{
        position:fixed;
        inset:0;
        background:rgba(15,23,42,.55);
        z-index:45;
        display:none;
      }
      .sidebar-backdrop.show{
        display:block;
      }
    }
  </style>

  <!-- Global Leaflet Marker Override: SVG pin ala Google (tanpa file PNG) -->
  <script>
  (function () {
    // Warna default: merah Google. Ganti ke '#1A73E8' (biru) kalau mau.
    var PIN_COLOR = '#EA4335';

    // CSS kecil untuk container ikon
    var st = document.createElement('style');
    st.textContent = ".svg-pin{display:block;width:25px;height:41px}.svg-pin svg{display:block}";
    document.head.appendChild(st);

    function svgMarkup() {
      return (
        "<svg xmlns='http://www.w3.org/2000/svg' width='25' height='41' viewBox='0 0 25 41'>" +
        "<path d='M12.5 0C5.6 0 0 5.6 0 12.5c0 9.4 12.5 28.5 12.5 28.5S25 21.9 25 12.5C25 5.6 19.4 0 12.5 0z' fill='" + PIN_COLOR + "' stroke='#0B1220' stroke-width='1'/>" +
        "<circle cx='12.5' cy='12.5' r='5' fill='#fff'/></svg>"
      );
    }
    function makeDivIcon(L) {
      return L.divIcon({
        className: 'svg-pin',
        html: svgMarkup(),
        iconSize: [25, 41],
        iconAnchor: [12, 41],
        popupAnchor: [1, -34]
      });
    }

    function applyOnce() {
      if (!window.L || !L.Marker || !L.divIcon) return false;

      var svgIcon = makeDivIcon(L);

      // 1) Default untuk semua L.marker()
      L.Marker.prototype.options.icon = svgIcon;

      // 2) Jika Leaflet.draw ada, set ikon untuk tool Marker juga
      if (L.Draw && L.Draw.Marker) {
        L.Draw.Marker.prototype.options.icon = svgIcon;
      }

      // 3) API untuk ganti warna default dari halaman manapun
      L.GMPin = {
        setDefault: function (hex) {
          PIN_COLOR = String(hex || PIN_COLOR);
          var newIcon = makeDivIcon(L);
          L.Marker.prototype.options.icon = newIcon;
          if (L.Draw && L.Draw.Marker) L.Draw.Marker.prototype.options.icon = newIcon;
        }
      };
      return true;
    }

    // Tunggu sampai Leaflet tersedia (tiap halaman load berbeda)
    var tries = 0;
    (function waitLeaflet() {
      if (applyOnce()) return;
      if (tries++ < 200) setTimeout(waitLeaflet, 50); // ~10 detik maksimum
    })();
  })();
  </script>
</head>
<body>
<div class="layout">
  <aside id="sb" class="sidebar">
    <div class="brand">
      <span class="logo" aria-hidden="true"></span>
      <span class="title">CitraDesa • User</span>
    </div>

    <div class="sb-title">Menu</div>
    <a class="nav-item <?= is_active_u('/user/dashboard.php',$activeUri)?'active':'' ?>" href="/user/dashboard.php">
      <span class="nav-ic">🏠</span><span class="nav-tx">Dashboard</span>
    </a>
    <a class="nav-item <?= is_active_u('/user/peta/',$activeUri)?'active':'' ?>" href="/user/peta/index.php">
      <span class="nav-ic">🗺️</span><span class="nav-tx">Peta</span>
    </a>
    <a class="nav-item <?= is_active_u('/user/geopoint/',$activeUri)?'active':'' ?>" href="/user/geopoint/index.php">
      <span class="nav-ic">📍</span><span class="nav-tx">Titik Layanan</span>
    </a>
    <a class="nav-item <?= is_active_u('/user/layers/',$activeUri)?'active':'' ?>" href="/user/layers/index.php">
      <span class="nav-ic">🧩</span><span class="nav-tx">Layer GeoJSON</span>
    </a>

    <!-- Agenda -->
    <a class="nav-item <?= is_active_u('/user/agenda/',$activeUri)?'active':'' ?>" href="/user/agenda/index.php">
      <span class="nav-ic">🗓️</span><span class="nav-tx">Agenda</span>
    </a>

    <div class="sb-title">Peta Tematik</div>
    <a class="nav-item <?= (is_active_u('/user/projects/index.php',$activeUri) || is_active_u('/user/projects/tematik_view.php',$activeUri)) ? 'active':'' ?>"
       href="/user/projects/index.php">
      <span class="nav-ic">📚</span><span class="nav-tx">Proyek Tematik</span>
    </a>
    <a class="nav-item <?= is_active_u('/user/projects/tematik_new.php',$activeUri)?'active':'' ?>"
       href="/user/projects/tematik_new.php">
      <span class="nav-ic">➕</span><span class="nav-tx">Buat Peta Tematik</span>
    </a>

    <a class="nav-item <?= is_active_u('/user/analytics/',$activeUri)?'active':'' ?>" href="/user/analytics/index.php">
      <span class="nav-ic">📈</span><span class="nav-tx">Analytics</span>
    </a>

    <div class="sb-title">Akun</div>
    <!-- Link Publik -->
    <a class="nav-item <?= is_active_u('/user/profile/public_share.php',$activeUri)?'active':'' ?>"
       href="/user/profile/public_share.php">
      <span class="nav-ic">🔗</span><span class="nav-tx">Link Publik</span>
    </a>
    <!-- Logout -->
    <a class="nav-item" href="/logout.php">
      <span class="nav-ic">🚪</span><span class="nav-tx">Logout</span>
    </a>
  </aside>

  <!-- Backdrop untuk mobile -->
  <div id="sbBackdrop" class="sidebar-backdrop"></div>

  <div class="content">
    <div class="topbar">
      <button id="btnT" class="toggle-btn" type="button">
        <span>☰</span><span class="d-none d-lg-inline">Menu</span>
      </button>
      <div class="userpill">
        <span>👤</span>
        <span><?= htmlspecialchars($username, ENT_QUOTES, 'UTF-8') ?></span>
        <span class="badge bg-success"><?= htmlspecialchars($role, ENT_QUOTES, 'UTF-8') ?></span>
      </div>
    </div>
    <main class="page">
