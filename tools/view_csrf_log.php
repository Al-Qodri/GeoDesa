<?php
if (($_GET['key'] ?? '') !== 'admin123@') { http_response_code(403); exit('Forbidden'); }
$path = sys_get_temp_dir() . '/csrf_debug.log';
if (!is_file($path)) { exit('No log'); }
$lines = array_slice(file($path, FILE_IGNORE_NEW_LINES), -100);
header('Content-Type: text/plain; charset=utf-8');
echo implode("\n", $lines);
