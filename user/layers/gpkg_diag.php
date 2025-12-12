<?php
// /user/layers/gpkg_diag.php
header('Content-Type: text/plain; charset=UTF-8');

echo "== GPKG Converter Diagnostic ==\n\n";

$docRoot = rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
echo "DOCUMENT_ROOT: {$docRoot}\n";
echo "File exists (config): " . (file_exists(__DIR__ . '/../../includes/config.php') ? 'YES' : 'NO') . "\n";
echo "File exists (constants): " . (file_exists(__DIR__ . '/../../includes/constants.php') ? 'YES' : 'NO') . "\n";
echo "File exists (csrf): " . (file_exists(__DIR__ . '/../../includes/csrf.php') ? 'YES' : 'NO') . "\n";
echo "File exists (auth): " . (file_exists(__DIR__ . '/../includes/auth.php') ? 'YES' : 'NO') . "\n";
echo "File exists (header): " . (file_exists(__DIR__ . '/../includes/header.php') ? 'YES' : 'NO') . "\n";
echo "File exists (footer): " . (file_exists(__DIR__ . '/../includes/footer.php') ? 'YES' : 'NO') . "\n";

$uploads = $docRoot . '/uploads';
$geojson = $uploads . '/geojson';
echo "Uploads dir: {$uploads} (" . (is_dir($uploads) ? 'exists' : 'missing') . ", writable=" . (is_writable($uploads)?'YES':'NO') . ")\n";
echo "GeoJSON dir: {$geojson} (" . (is_dir($geojson) ? 'exists' : 'missing') . ", writable=" . (is_writable($geojson)?'YES':'NO') . ")\n";

$disable = ini_get('disable_functions');
echo "disable_functions: {$disable}\n";
$hasShell = function_exists('shell_exec') ? 'YES' : 'NO';
echo "shell_exec available: {$hasShell}\n";

function which($bin){
  if (!function_exists('shell_exec')) return null;
  $cmd = 'command -v ' . escapeshellarg($bin) . ' 2>/dev/null';
  $out = trim((string)@shell_exec($cmd));
  return $out !== '' ? $out : null;
}
echo "ogr2ogr path: " . (which('ogr2ogr') ?: 'NOT FOUND') . "\n";
echo "ogrinfo path: " . (which('ogrinfo') ?: 'NOT FOUND') . "\n";

echo "\nHint:\n";
echo "- Jika include NO → periksa path file.\n";
echo "- Jika shell_exec NO atau ogr2ogr NOT FOUND → hosting memblokir/ GDAL belum terinstal.\n";
echo "- Jika geojson dir missing/writable NO → perbaiki permission (0755 dir, 0644 file).\n";
