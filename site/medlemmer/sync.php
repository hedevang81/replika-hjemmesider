<?php
// REPLIKA scene – fælles "hvilken sang er vi på". Lederen skriver, alle andre læser hvert sekund.
declare(strict_types=1);
define('RPM', 1);
error_reporting(0); ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
require __DIR__.'/core.php';
require __DIR__.'/session.php';
$me = me();
$csrf = $_SESSION['csrf'] ?? '';
session_write_close();
if (!$me) { http_response_code(401); echo '{"error":"login"}'; exit; }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!is_leader() || !hash_equals($csrf, (string)($_SERVER['HTTP_X_CSRF'] ?? ''))) { http_response_code(403); echo '{"error":"forbidden"}'; exit; }
  $in = json_decode((string)file_get_contents('php://input'), true) ?: [];
  $st = ['v' => (int)round(microtime(true) * 1000), 'liste' => substr(preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($in['liste'] ?? 'standard')), 0, 40),
         'idx' => max(0, min(500, (int)($in['idx'] ?? 0))), 'sang' => substr(preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($in['sang'] ?? '')), 0, 40), 'ekstra' => !empty($in['ekstra']), 'af' => $me];
  locked(function () use ($st) { save('scene', $st); });
  echo json_encode($st); exit;
}
echo json_encode(load('scene', ['v' => 0]));
