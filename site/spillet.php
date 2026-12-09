<?php
// REPLIKA – offentlig liste over afholdte spillejob til hjemmesiden ("Her har vi spillet").
// Viser kun måned, anledning og by – aldrig kundenavne, kontaktpersoner eller adresser.
declare(strict_types=1);
define('RPM', 1);
error_reporting(0); ini_set('display_errors', '0');
require __DIR__.'/medlemmer/core.php';
$o = $_SERVER['HTTP_ORIGIN'] ?? '';
if (in_array($o, ['https://www.replikapartyband.dk', 'https://replikapartyband.dk', 'https://www.replikaunplugged.dk', 'https://replikaunplugged.dk'], true)) { header('Access-Control-Allow-Origin: '.$o); header('Vary: Origin'); }
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=3600');
// Midlertidigt slået fra (dec. 2026): listen vises ikke på hjemmesiden. Sæt VIS_SPILLET til true for at vise den igen.
const VIS_SPILLET = false;
if (!VIS_SPILLET) { echo '[]'; exit; }
$out = cached('cache-spillet', 3600, function (): array {
  [$items] = all_items();
  $today = date('Y-m-d'); $fra = date('Y-m-d', strtotime('-30 months'));
  $ANL = ['bryllup' => 'Bryllup', 'sølvbryllup' => 'Sølvbryllup', 'guldbryllup' => 'Guldbryllup', 'julefrokost' => 'Julefrokost', 'firmafest' => 'Firmafest',
    'personalefest' => 'Firmafest', 'sommerfest' => 'Sommerfest', 'byfest' => 'Byfest', 'festival' => 'Festival', 'halbal' => 'Halbal', 'markedsfest' => 'Markedsfest',
    'firmajubilæum' => 'Firmajubilæum', 'jubilæum' => 'Jubilæum', 'fødselsdag' => 'Fødselsdag', 'konfirmation' => 'Konfirmation', 'studenter' => 'Studenterfest', 'nytår' => 'Nytårsfest', 'reception' => 'Reception',
    'fastelavn' => 'Fastelavnsfest', 'høstfest' => 'Høstfest', 'gallafest' => 'Gallafest', 'gala' => 'Gallafest', 'koncert' => 'Koncert', 'klubfest' => 'Klubfest', 'hjælperfest' => 'Hjælperfest', ' cup' => 'Sportsfest', 'mc ' => 'MC-fest', ' mc' => 'MC-fest', 'jolly roger' => 'MC-fest'];
  $r = [];
  foreach ($items as $j) {
    if (($j['status'] ?? '') !== 'Bekræftet' || ($j['type'] ?? '') === 'Andet') continue;
    $d = (string)($j['dato'] ?? ''); if ($d >= $today || $d < $fra) continue;
    $txt = ' '.mb_strtolower(($j['titel'] ?? '').' '.($j['noter'] ?? '')).' ';
    $anl = 'Fest'; foreach ($ANL as $k => $v) if (mb_strpos($txt, $k) !== false) { $anl = $v; break; }
    if (preg_match('/\b(\d+)\s*år\b/u', $txt) && $anl === 'Fest') $anl = 'Fødselsdag';
    $adr = (string)($j['adresse'] ?? '');
    $by = trim((string)($j['by'] ?? ''));
    if ($by === '' && preg_match('/\b\d{4}\s+([A-ZÆØÅ][\p{L}\-. ]+?)\s*(?:,|$)/u', $adr, $m)) $by = trim($m[1]);
    if ($by === '' && strpos($adr, ',') !== false) { $p = trim((string)substr($adr, strrpos($adr, ',') + 1)); if (preg_match('/^[A-ZÆØÅ][\p{L}\-. ]{1,30}$/u', $p)) $by = $p; }
    $by = preg_replace('/\s+(Danmark|Denmark|DK)$/u', '', $by);
    if ($by === '') continue;
    $r[] = ['m' => substr($d, 0, 7), 'anl' => $anl, 'by' => $by, 'type' => $j['type'] ?? 'Partyband'];
  }
  usort($r, fn($a, $b) => strcmp($b['m'], $a['m']));
  return $r;
});
echo json_encode(array_slice($out[0], 0, 40), JSON_UNESCAPED_UNICODE);
