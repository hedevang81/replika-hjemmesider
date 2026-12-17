<?php
// REPLIKA Backstage – viser et bilag (kun for indloggede medlemmer).
declare(strict_types=1);
define('RPM', 1);
error_reporting(0); ini_set('display_errors', '0');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: private, max-age=3600');
header('X-Content-Type-Options: nosniff');
require __DIR__.'/core.php';
require __DIR__.'/session.php';
require __DIR__.'/regnskab-lib.php';
if (!me()) { http_response_code(403); exit('Log ind i Backstage først.'); }
$id = (string)($_GET['id'] ?? '');
$B = load('bilag');
if (!preg_match('/^[a-f0-9]{12}$/', $id) || !isset($B[$id])) { http_response_code(404); exit('Bilaget findes ikke.'); }
$b = $B[$id]; $f = rk_bilag_dir().'/'.$id.'.php';
if (!is_file($f) || !in_array($b['type'], array_keys(RK_TYPER), true)) { http_response_code(404); exit('Bilaget findes ikke.'); }
$navn = 'Bilag B-'.$b['nr'].'.'.$b['ext'];
header('Content-Type: '.$b['type']);
header('Content-Length: '.(filesize($f) - strlen(RK_SPAER)));
header('Content-Disposition: '.(!empty($_GET['hent']) ? 'attachment' : 'inline').'; filename="'.$navn.'"');
$fp = fopen($f, 'rb'); fseek($fp, strlen(RK_SPAER)); fpassthru($fp); fclose($fp);
