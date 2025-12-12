<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../includes/config.php';
if (!isset($conn) && isset($pdo) && $pdo instanceof PDO) { $conn = $pdo; }

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) { http_response_code(400); echo '{"type":"FeatureCollection","features":[]}'; exit; }

try {
  $st = $conn->prepare("SELECT geojson FROM layer_geojson WHERE id=? LIMIT 1");
  $st->execute([$id]);
  $raw = $st->fetchColumn();
  if (!$raw) { echo '{"type":"FeatureCollection","features":[]}'; exit; }

  // Pastikan valid JSON
  $gj = json_decode((string)$raw, true);
  if (!$gj) { echo '{"type":"FeatureCollection","features":[]}'; exit; }

  echo json_encode($gj, JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
  http_response_code(500);
  echo '{"type":"FeatureCollection","features":[]}';
}
