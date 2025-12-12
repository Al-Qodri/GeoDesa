<?php
error_reporting(E_ALL); ini_set('display_errors', 1);
echo "<pre>";
echo "DOCUMENT_ROOT: " . ($_SERVER['DOCUMENT_ROOT'] ?? 'n/a') . PHP_EOL;
$target = __DIR__ . '/uploads';
echo "Target folder: $target" . PHP_EOL;
if (!is_dir($target)) {
  if (@mkdir($target, 0755, true)) {
    echo "OK: uploads created\n";
  } else {
    echo "ERR: failed to create uploads\n";
  }
} else {
  echo "OK: uploads already exists\n";
}
// Tes tulis file contoh
$sample = $target . '/hello.geojson';
$geojson = '{"type":"FeatureCollection","features":[{"type":"Feature","geometry":{"type":"Point","coordinates":[106.25,-6.4]},"properties":{"name":"Hello"}}]}';
if (@file_put_contents($sample, $geojson) !== false) {
  @chmod($sample, 0644);
  echo "OK: wrote $sample\n";
  $urlGuess = (isset($_SERVER['HTTPS'])?'https://':'http://') . $_SERVER['HTTP_HOST'] . '/uploads/hello.geojson';
  echo "Try URL: $urlGuess\n";
} else {
  echo "ERR: failed writing sample file\n";
}
echo "</pre>";
