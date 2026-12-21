<?php
// REPLIKA Backstage – tilmeld/afmeld push-beskeder for den indloggede bruger
declare(strict_types=1);
define('RPM', 1);
error_reporting(0); ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); header('X-Robots-Tag: noindex');
require __DIR__.'/core.php';
require __DIR__.'/session.php';
$me = me(); if (!$me) { http_response_code(401); exit('{"fejl":"login"}'); }
if ($_SERVER['REQUEST_METHOD'] === 'GET') { echo json_encode(['key' => push_vapid()['pub'], 'antal' => count(load('push')[$me] ?? [])]); exit; }
if (!hash_equals($_SESSION['csrf'], (string)($_SERVER['HTTP_X_CSRF'] ?? ''))) { http_response_code(403); exit('{"fejl":"csrf"}'); }
$in = json_decode((string)file_get_contents('php://input'), true) ?: [];
if (!empty($in['sub']['endpoint']) && !empty($in['sub']['keys']['p256dh']) && !empty($in['sub']['keys']['auth']) && preg_match('#^https://#', $in['sub']['endpoint'])) {
  $s = ['endpoint' => (string)$in['sub']['endpoint'], 'keys' => ['p256dh' => (string)$in['sub']['keys']['p256dh'], 'auth' => (string)$in['sub']['keys']['auth']], 'enhed' => mb_substr((string)($in['enhed'] ?? ''), 0, 80), 't' => date('c')];
  locked(function () use ($me, $s) { $A = load('push'); $L = array_values(array_filter($A[$me] ?? [], fn($x) => $x['endpoint'] !== $s['endpoint'] && ($s['enhed'] === '' || ($x['enhed'] ?? '') !== $s['enhed']))); $L[] = $s; $A[$me] = array_slice($L, -5); save('push', $A); });
  if (!empty($in['stille'])) { echo '{"ok":true}'; exit; }   // genregistrering ved sidevisning – ingen testbesked
  echo json_encode(['ok' => true, 'sendt' => rpm_push($me, '🎸 Push-beskeder er slået til', 'Du får nu besked her, når der kommer forespørgsler.', $SITE_URL.'/medlemmer/?t=kom')]); exit;
}
if (!empty($in['af'])) {
  locked(function () use ($me, $in) { $A = load('push'); $A[$me] = array_values(array_filter($A[$me] ?? [], fn($x) => $x['endpoint'] !== (string)$in['af'])); save('push', $A); });
  echo '{"ok":true}'; exit;
}
if (!empty($in['testsvar'])) {   // prøv et "Kan du?" kun til dig selv med en test-forespørgsel (slettes, når du har svaret)
  $gid = 'test-'.uid();
  $gig = ['id' => $gid, 'dato' => date('Y-m-d', strtotime('+60 days')), 'titel' => 'TEST – push-svar (slettes automatisk)', 'type' => 'Andet', 'status' => 'Forespørgsel', 'test' => true, 'sted' => 'Herning'];
  locked(function () use ($gig) { $J = load('spillejob'); $J[] = $gig; save('spillejob', $J); });
  $p = ['id' => uid(), 'gig' => $gid, 'oprettet' => date('c'), 'af' => $me, 'test' => true, 'svar' => [$me => ['token' => token(), 'svar' => null, 'sendt' => time(), 'rykkere' => 0]]];
  locked(function () use ($p) { $F = load('foresp'); $F[] = $p; save('foresp', $F); });
  [$ja] = poll_links($p, $me);
  echo json_encode(['ok' => true, 'sendt' => rpm_push($me, '🎸 Kan du spille?', dk($gig['dato'], false).' · TEST – push-svar'."\nTryk for at svare", preg_replace('/&s=ja$/', '', $ja), ['svar' => preg_replace('/&s=ja$/', '', $ja)])]); exit;
}
if (!empty($in['test'])) { echo json_encode(['ok' => true, 'sendt' => rpm_push($me, '🎸 Test fra Backstage', 'Det virker! Sådan ser en besked om en ny forespørgsel ud.', $SITE_URL.'/medlemmer/?t=kom')]); exit; }
http_response_code(400); echo '{"fejl":"ukendt"}';
