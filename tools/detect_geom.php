<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/config.php';
header('Content-Type: text/plain; charset=utf-8');

if (!isset($conn) || !($conn instanceof PDO)) { http_response_code(500); exit("DB not ready\n"); }

echo "== DETECT GEOMETRY SOURCE: project_drawings ==\n\n";

/** List kolom & tipe */
$cols = $conn->query("SHOW COLUMNS FROM project_drawings")->fetchAll(PDO::FETCH_ASSOC);
foreach ($cols as $c) {
  printf("%-24s  %s\n", $c['Field'], $c['Type']);
}
echo "\n";

/** Kandidat kolom SPATIAL (MySQL/MariaDB) */
$spatialCandidates = [];
foreach ($cols as $c) {
  $t = strtolower($c['Type']);
  if (strpos($t,'geometry')!==false || strpos($t,'polygon')!==false || strpos($t,'multipolygon')!==false || strpos($t,'linestring')!==false) {
    $spatialCandidates[] = $c['Field'];
  }
}

/** Kandidat kolom TEXT yang berisi GeoJSON */
$textCandidates = [];
foreach ($cols as $c) {
  $t = strtolower($c['Type']);
  if (strpos($t,'text')!==false || strpos($t,'char')!==false) {
    $textCandidates[] = $c['Field'];
  }
}

echo "Spatial candidates : ".($spatialCandidates?implode(', ',$spatialCandidates):'(none)')."\n";
echo "Text candidates    : ".($textCandidates?implode(', ',$textCandidates):'(none)')."\n\n";

/** Cek sample untuk spatial */
foreach ($spatialCandidates as $col) {
  echo "-- Sample ST_AsGeoJSON($col) --\n";
  try {
    $q = $conn->query("SELECT id, ST_AsGeoJSON($col) AS gj FROM project_drawings WHERE $col IS NOT NULL LIMIT 3");
    while ($r = $q->fetch(PDO::FETCH_ASSOC)) {
      $snip = substr((string)$r['gj'], 0, 140);
      echo "id={$r['id']}  gj=".($snip!==''?$snip.'…':'(NULL)')."\n";
    }
  } catch (Throwable $e) {
    echo "  (error: ".$e->getMessage().")\n";
  }
  echo "\n";
}

/** Cek sample untuk text/json */
foreach ($textCandidates as $col) {
  echo "-- Scan JSON-like in $col --\n";
  $found = 0;
  try {
    $q = $conn->query("SELECT id, $col AS val FROM project_drawings WHERE $col IS NOT NULL AND $col <> '' LIMIT 50");
    while ($r = $q->fetch(PDO::FETCH_ASSOC)) {
      $v = (string)$r['val'];
      $c0 = substr(ltrim($v),0,1);
      if ($c0==='{' || $c0==='[') {
        $j = json_decode($v, true);
        if (is_array($j) && (isset($j['type']) || isset($j['features']))) {
          $snip = substr($v,0,120);
          echo "id={$r['id']}  looks like GeoJSON: ". $snip . "…\n";
          $found++;
          if ($found>=3) break;
        }
      }
    }
  } catch (Throwable $e) {
    echo "  (error: ".$e->getMessage().")\n";
  }
  if ($found===0) echo "  (no GeoJSON-looking rows found)\n";
  echo "\n";
}

echo "== Saran ==\n";
echo "- Jika ada kolom spatial (mis. 'geom', 'geometry', 'shape'), backfill akan pakai ST_AsGeoJSON(kolom).\n";
echo "- Jika ada kolom TEXT yang berisi GeoJSON (mis. 'geojson', 'geom_geojson'), backfill akan pakai kolom itu.\n";
echo "- Jika keduanya tidak ada, kirimkan nama kolom sumber geometri di project_drawings, nanti aku sesuaikan skripnya.\n";
