<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/constants.php';
if (!isset($conn) && isset($pdo) && $pdo instanceof PDO) { $conn = $pdo; }

/* ================= Helpers: robust loader & utils ================= */

function resolve_docroot(): string {
  $docroot = rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
  if ($docroot !== '' && is_dir($docroot)) return $docroot;

  $fallback = realpath(__DIR__ . '/../../..'); // .../ (root project)
  if ($fallback && is_dir($fallback)) {
    $pub = $fallback . '/public';
    return is_dir($pub) ? $pub : $fallback;
  }
  return getcwd() ?: '/';
}

function to_fc($decoded) {
  if (!is_array($decoded)) return ['type' => 'FeatureCollection', 'features' => []];
  $t = $decoded['type'] ?? '';
  if ($t === 'FeatureCollection' && !empty($decoded['features'])) return $decoded;
  if ($t === 'Feature') return ['type' => 'FeatureCollection', 'features' => [$decoded]];
  if (is_string($t)) return ['type' => 'FeatureCollection', 'features' => [['type' => 'Feature', 'geometry' => $decoded, 'properties' => []]]];
  if (isset($decoded['features']) && is_array($decoded['features'])) return ['type' => 'FeatureCollection', 'features' => $decoded['features']];
  return ['type' => 'FeatureCollection', 'features' => []];
}

function load_geojson_any(string $filename, ?string $docroot = null): ?array {
  $filename = ltrim($filename, '/');
  $docroot = $docroot ?: resolve_docroot();

  // 1) Filesystem
  $candidates = [
    $docroot . '/uploads/' . $filename,
    $docroot . '/uploads/geojson/' . $filename,
    $docroot . '/data/geojson/' . $filename,
    $docroot . '/' . $filename,
  ];
  foreach ($candidates as $p) {
    if (is_file($p) && is_readable($p)) {
      $raw = @file_get_contents($p);
      if ($raw !== false) {
        $dec = json_decode($raw, true);
        if (is_array($dec)) return to_fc($dec);
      }
    }
  }

  // 2) HTTP fallback
  $host = $_SERVER['HTTP_HOST'] ?? '';
  if ($host !== '') {
    $httpCandidates = [
      'https://' . $host . '/uploads/' . rawurlencode($filename),
      'https://' . $host . '/uploads/geojson/' . rawurlencode($filename),
      'http://'  . $host . '/uploads/' . rawurlencode($filename),
      'http://'  . $host . '/uploads/geojson/' . rawurlencode($filename),
    ];
    foreach ($httpCandidates as $u) {
      $raw = @file_get_contents($u);
      if ($raw !== false) {
        $dec = json_decode($raw, true);
        if (is_array($dec)) return to_fc($dec);
      }
    }
  }

  return null;
}

/* ================= Input ================= */

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) { echo json_encode(['type' => 'FeatureCollection', 'features' => []]); exit; }

/* ================= Meta + kanvas + legacy filename ================= */

$sql = "
  SELECT tm.id, tm.title, tm.map_category,
         lg.filename AS legacy_filename,
         pd.geojson AS draw_geojson
  FROM tematik_maps tm
  LEFT JOIN (
    SELECT p1.*
    FROM project_drawings p1
    JOIN (SELECT tematik_id, MAX(id) max_id FROM project_drawings GROUP BY tematik_id) p2
      ON p1.tematik_id = p2.tematik_id AND p1.id = p2.max_id
  ) pd ON pd.tematik_id = tm.id
  LEFT JOIN layer_geojson lg ON lg.id = tm.layer_id
  WHERE tm.is_public = 1 AND tm.id = :id
  LIMIT 1
";
$st = $conn->prepare($sql);
$st->bindValue(':id', $id, PDO::PARAM_INT);
$st->execute();
$tm = $st->fetch(PDO::FETCH_ASSOC);
if (!$tm) { echo json_encode(['type' => 'FeatureCollection', 'features' => []]); exit; }

/* ================= Gabungkan: kanvas + semua primary ================= */

$docroot = resolve_docroot();
$out = ['type' => 'FeatureCollection', 'features' => []];

/* 1) Kanvas (jika ada) */
if (!empty($tm['draw_geojson'])) {
  $fc = to_fc(json_decode((string)$tm['draw_geojson'], true));
  if (!empty($fc['features'])) {
    foreach ($fc['features'] as $f) { $out['features'][] = $f; }
  }
}

/* 2) Primary multi-layer dari tabel baru */
$getPrim = $conn->prepare("
  SELECT tml.layer_id, tml.attribute, tml.method, tml.classes, lg.filename
  FROM tematik_map_layers tml
  JOIN layer_geojson lg ON lg.id = tml.layer_id
  WHERE tml.tematik_id = :tid AND tml.role = 'primary'
  ORDER BY tml.order_index, tml.id
");
$getPrim->execute([':tid' => (int)$tm['id']]);
$primRows = $getPrim->fetchAll(PDO::FETCH_ASSOC) ?: [];

/* 2b) Fallback legacy single layer_id */
if (!$primRows && !empty($tm['legacy_filename'])) {
  $primRows = [['filename' => $tm['legacy_filename']]];
}

/* 3) Tambahkan semua fitur primary */
foreach ($primRows as $pr) {
  $fn = (string)($pr['filename'] ?? '');
  if ($fn === '') continue;

  $fc2 = load_geojson_any($fn, $docroot);
  if (!$fc2 || empty($fc2['features'])) continue;

  foreach ($fc2['features'] as $f) { $out['features'][] = $f; }
}

/* ================= Output ================= */
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
