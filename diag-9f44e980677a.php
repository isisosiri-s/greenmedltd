<?php
/* TEMPORARY server capability check for the file-upload feature.
   Returns only technical facts (no secrets). Deleted right after use. */
header('Content-Type: application/json');
if (!hash_equals('48d216be3d5e0e5fb91d1f270f818123', (string) ($_GET['t'] ?? ''))) { http_response_code(404); exit; }

$disabled = array_filter(array_map('trim', explode(',', (string) ini_get('disable_functions'))));
$can = fn($f) => function_exists($f) && !in_array($f, $disabled, true);
$paths = ['/usr/bin/clamdscan', '/usr/local/bin/clamdscan', '/usr/bin/clamscan', '/usr/local/bin/clamscan',
          '/usr/local/cpanel/3rdparty/bin/clamdscan', '/usr/local/cpanel/3rdparty/bin/clamscan'];
$found = [];
foreach ($paths as $p) { if (@is_file($p)) $found[$p] = @is_executable($p); }
$sockets = [];
foreach (['/var/run/clamd.scan/clamd.sock', '/var/run/clamav/clamd.ctl', '/var/run/clamd.sock', '/tmp/clamd.socket'] as $s) {
    if (@file_exists($s)) $sockets[] = $s;
}
$version = null;
if ($can('exec') && $found) {
    $bin = array_key_first($found);
    @exec(escapeshellarg($bin) . ' --version 2>&1', $out, $code);
    $version = ['bin' => $bin, 'code' => $code, 'out' => implode(' ', $out ?? [])];
}
echo json_encode([
    'php'                 => PHP_VERSION,
    'upload_max_filesize' => ini_get('upload_max_filesize'),
    'post_max_size'       => ini_get('post_max_size'),
    'max_file_uploads'    => ini_get('max_file_uploads'),
    'memory_limit'        => ini_get('memory_limit'),
    'max_execution_time'  => ini_get('max_execution_time'),
    'file_uploads'        => ini_get('file_uploads'),
    'upload_tmp_dir'      => ini_get('upload_tmp_dir') ?: sys_get_temp_dir(),
    'ext_fileinfo'        => extension_loaded('fileinfo'),
    'ext_gd'              => extension_loaded('gd'),
    'gd_jpeg_png'         => function_exists('gd_info') ? array_intersect_key(gd_info(), ['JPEG Support' => 1, 'PNG Support' => 1]) : null,
    'ext_zip'             => class_exists('ZipArchive'),
    'ext_curl'            => extension_loaded('curl'),
    'allow_url_fopen'     => (bool) ini_get('allow_url_fopen'),
    'exec'                => $can('exec'),
    'proc_open'           => $can('proc_open'),
    'shell_exec'          => $can('shell_exec'),
    'clamav_binaries'     => $found,
    'clamd_sockets'       => $sockets,
    'clamav_version'      => $version,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
