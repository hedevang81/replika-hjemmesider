<?php
// REPLIKA Backstage – download backup (kun admin)
declare(strict_types=1);
define('RPM', 1);
error_reporting(0); ini_set('display_errors', '0');
header('X-Robots-Tag: noindex, nofollow');
require __DIR__.'/core.php';
require __DIR__.'/session.php';
if (!me() || !is_admin()) { http_response_code(403); exit('Kun for admin.'); }
header('Content-Type: application/json; charset=utf-8');
header('Content-Disposition: attachment; filename="replika-backup-'.date('Y-m-d').'.json"');
header('Cache-Control: private, no-store');
echo json_encode(rpm_backup(), JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE);
