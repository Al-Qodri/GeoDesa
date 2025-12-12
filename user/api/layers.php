<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../includes/config.php';
if (!isset($conn) && isset($pdo) && $pdo instanceof PDO) { $conn = $pdo; }

try {
  $conn->exec("CREATE TABLE IF NOT EXISTS layer_geojson (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    slug VARCHAR(160) NOT NULL,
    description VARCHAR(255) NULL,
    geojson MEDIUMTEXT NOT NULL,
    style JSON NULL,
    is_public TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_layer_slug (slug),
    KEY idx_public (is_public), KEY idx_created (created_at)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

  // filter opsional: ?public=1, ?ids=1,2,3
  $publicOnly = (isset($_GET['public']) && (string)$_GET['public'] === '1');
  $idsParam   = trim((string)($_GET['ids'] ?? ''));
  $ids = [];
  if ($idsParam !== '') {
    foreach (explode(',', $idsParam) as $v) { $v=(int)trim($v); if ($v>0) $ids[]=$v; }
  }

  $where = []; $args = [];
  if ($publicOnly)         { $where[] = "is_public=1"; }
  if (!empty($ids))        { $where[] = "id IN (".implode(',', array_fill(0, count($ids), '?')).")"; $args = array_merge($args, $ids); }
  $sql = "SELECT id,name,slug,geojson,style FROM layer_geojson".
         ( $where ? (' WHERE '.implode(' AND ', $where)) : '' ).
         " ORDER BY created_at DESC";
  $st  = $conn->prepare($sql); $st->execute($args);

  $features = [];
  while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
    $gj = json_decode((string)$r['geojson'], true);
    if (!$gj) continue;
    $style = json_decode((string)($r['style'] ?? ''), true) ?: null;

    $appendProps = function(array $feat) use ($r, $style): array {
      if (!isset($feat['type'])) return $feat;
      $feat['properties'] = isset($feat['properties']) && is_array($feat['properties']) ? $feat['properties'] : [];
      $feat['properties']['_layer_id']   = (int)$r['id'];
      $feat['properties']['_layer_name'] = (string)$r['name'];
      if ($style) $feat['properties']['_style'] = $style;
      return $feat;
    };

    if (($gj['type'] ?? '') === 'FeatureCollection') {
      foreach ($gj['features'] ?? [] as $f) { $features[] = $appendProps($f); }
    } elseif (($gj['type'] ?? '') === 'Feature') {
      $features[] = $appendProps($gj);
    } else {
      // Geometry -> bungkus jadi Feature
      if (isset($gj['type'])) {
        $features[] = $appendProps(['type'=>'Feature','properties'=>[],'geometry'=>$gj]);
      }
    }
  }

  echo json_encode(['type'=>'FeatureCollection','features'=>$features], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
  http_response_code(500);
  echo '{"type":"FeatureCollection","features":[]}';
}
