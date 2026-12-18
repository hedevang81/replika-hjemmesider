<?php
// REPLIKA – eksport til Onstage (uden internet).
// Henter alle sange og sætlister som én fil, der lægges på den bærbare, som kører "REPLIKA Onstage".
// Kun for loggede medlemmer eller Onstage med gyldig nøgle. Indeholder sangtekster, aldrig adgangskoder, kunder eller kontaktoplysninger.
declare(strict_types=1);
define('RPM', 1);
error_reporting(0); ini_set('display_errors', '0');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: private, no-store');
require __DIR__.'/core.php';
require __DIR__.'/session.php';
// Onstage på den bærbare kan hente med en fast nøgle (kun læseadgang til sange og sætlister).
$noegle = (string)($_SERVER['HTTP_X_ONSTAGE_NOEGLE'] ?? '');
$nInfo = load('onstage', []);
$viaNoegle = $noegle !== '' && !empty($nInfo['hash']) && hash_equals((string)$nInfo['hash'], hash('sha256', $noegle));
$me = me();
if (!$me && !$viaNoegle) { if ($noegle !== '') { http_response_code(403); echo 'Forkert Onstage-nøgle'; exit; } header('Location: ./'); exit; }
session_write_close();

$SANGE = load('sange'); $SAET = load('saetlister');
$byKey = []; foreach ($SANGE as $s) $byKey[mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', '', $s['titel']))] = $s['id'];

// Samme fortolkning af sætlister som scene.php
function rpm_entries(string $txt, array $byKey): array {
  $out = [];
  foreach (preg_split('/\r?\n/', $txt) as $l) { $l = trim($l); if ($l === '') continue;
    if (preg_match('/^-{2,}\s*(.*?)\s*-*$/u', $l, $m)) { $out[] = ['saet' => $m[1] ?: 'Pause']; continue; }
    $k = mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', '', preg_replace('/\s+[–-]\s+.*$/u', '', $l)));
    $out[] = isset($byKey[$k]) ? ['id' => $byKey[$k]] : ['ukendt' => $l]; }
  return $out;
}

$lister = [];
// 1) Faste sætlister (skabeloner)
foreach (skabeloner() as $t) {
  $txt = $SAET[$t['id']] ?? ''; if (trim($txt) === '' && ($t['band'] ?? 'Partyband') !== 'Unplugged') $txt = $SAET['standard'] ?? '';
  $lister[] = ['id' => $t['id'], 'titel' => $t['navn'], 'type' => 'fast', 'band' => ($t['band'] ?? 'Partyband') === 'Unplugged' ? 'Unplugged' : 'Partyband', 'entries' => rpm_entries($txt, $byKey)];
}
// 2) Kommende spillejob med egen sætliste (de næste 60 dage)
$today = date('Y-m-d'); $slut = date('Y-m-d', strtotime('+60 days'));
$jobs = [];
foreach (load('spillejob') as $j) $jobs[$j['id']] = $j;
[$items] = all_items(); foreach ($items as $j) if (!isset($jobs[$j['id']])) $jobs[$j['id']] = $j;
foreach ($jobs as $id => $j) {
  if (empty($SAET[$id]) || trim((string)$SAET[$id]) === '') continue;
  $d = (string)($j['dato'] ?? ''); if ($d < $today || $d > $slut) continue;
  $lister[] = ['id' => (string)$id, 'titel' => job_title($j).' · '.dk($d, false), 'type' => 'job', 'band' => ($j['type'] ?? '') === 'Unplugged' ? 'Unplugged' : 'Partyband', 'dato' => $d, 'entries' => rpm_entries((string)$SAET[$id], $byKey)];
}

$songs = [];
foreach ($SANGE as $s) $songs[$s['id']] = ['t' => $s['titel'], 'a' => $s['kunstner'], 'y' => $s['aar'], 'k' => $s['toneart'], 'b' => $s['tempo'], 'n' => $s['note'], 'c' => $s['akk'] ?? '', 'l' => array_map(fn($x) => [$x[0], $x[1]], rpm_lyt($s)), 'x' => $s['tekst'], 'tr' => (int)($s['transp'] ?? 0), 'd' => rpm_dur($s['varighed'] ?? ''), 'ly' => rpm_lys($s), 'band' => $s['band'] ?? 'Partyband'];

$out = ['format' => 'replika-scene-1', 'lavet' => date('c'), 'af' => $me ? fornavn($me) : 'Onstage (automatisk)', 'ledere' => array_map('fornavn', leaders()), 'lister' => $lister, 'sange' => $songs];
header('Content-Type: application/json; charset=utf-8');
header('Content-Disposition: attachment; filename="replika-scene-data.json"');
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
