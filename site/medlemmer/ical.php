<?php
// REPLIKA – personligt kalenderabonnement (spillejob, forespørgsler og blokeringer).
declare(strict_types=1);
define('RPM', 1);
error_reporting(0); ini_set('display_errors', '0');
require __DIR__.'/core.php';
$u = (string)($_GET['u'] ?? ''); $t = (string)($_GET['t'] ?? ''); $U = users();
if (!isset($MEDLEMMER[$u]) || empty($U[$u]['kal']) || !hash_equals((string)$U[$u]['kal'], $t)) { http_response_code(404); exit; }
header('Content-Type: text/calendar; charset=utf-8'); header('Cache-Control: private, max-age=900'); header('X-Robots-Tag: noindex');
function esc_ics(string $s): string { return str_replace(["\\", "\r\n", "\n", ',', ';'], ['\\\\', '\\n', '\\n', '\\,', '\\;'], $s); }
function fold(string $l): string { $o = ''; while (strlen($l) > 74) { $cut = 74; while ($cut > 0 && (ord($l[$cut]) & 0xC0) === 0x80) $cut--; $o .= substr($l, 0, $cut)."\r\n "; $l = substr($l, $cut); } return $o.$l; }
$out = ["BEGIN:VCALENDAR", "VERSION:2.0", "PRODID:-//REPLIKA//medlemmer//DA", "CALSCALE:GREGORIAN", "METHOD:PUBLISH", "X-WR-CALNAME:REPLIKA Backstage", "X-WR-TIMEZONE:Europe/Copenhagen", "REFRESH-INTERVAL;VALUE=DURATION:PT1H"];
$stamp = gmdate('Ymd\THis\Z');
$ev = function (string $uid, string $d1, string $d2, string $time, string $sum, string $loc, string $desc) use (&$out, $stamp) {
  $out[] = 'BEGIN:VEVENT'; $out[] = 'UID:'.$uid.'@replikapartyband.dk'; $out[] = 'DTSTAMP:'.$stamp;
  if ($time !== '' && preg_match('/^(\d{1,2})[:.](\d{2})$/', $time, $m)) {
    $s = new DateTime($d1.' '.$m[1].':'.$m[2], new DateTimeZone('Europe/Copenhagen')); $e = (clone $s)->modify('+5 hours');
    $out[] = 'DTSTART;TZID=Europe/Copenhagen:'.$s->format('Ymd\THis'); $out[] = 'DTEND;TZID=Europe/Copenhagen:'.$e->format('Ymd\THis');
  } else { $out[] = 'DTSTART;VALUE=DATE:'.str_replace('-', '', $d1); $out[] = 'DTEND;VALUE=DATE:'.(new DateTime($d2 ?: $d1))->modify('+1 day')->format('Ymd'); }
  $out[] = fold('SUMMARY:'.esc_ics($sum)); if ($loc !== '') $out[] = fold('LOCATION:'.esc_ics($loc)); if ($desc !== '') $out[] = fold('DESCRIPTION:'.esc_ics($desc));
  $out[] = 'END:VEVENT';
};
[$items] = all_items(); $from = (new DateTime('-12 months'))->format('Y-m-d');
$polls = []; foreach (load('foresp') as $p) if (empty($p['lukket'])) $polls[$p['gig']] = $p;
foreach ($items as $j) {
  if (($j['dato'] ?? '') < $from || ($j['status'] ?? '') === 'Aflyst' || ($j['type'] ?? '') === 'Andet') continue;
  if (!in_array($u, members_for($j['type'] ?? 'Partyband'), true)) continue;
  $pre = ($j['status'] ?? '') === 'Forespørgsel' ? '❓ Forespørgsel: ' : '🎸 ';
  $desc = trim(($j['moedetid'] ?? '') !== '' ? 'Mødetid: '.$j['moedetid']."\n" : '').(($j['program'] ?? '') !== '' ? 'Program: '.$j['program']."\n" : '');
  if (isset($polls[$j['id']])) { $c = poll_counts($polls[$j['id']]); $desc .= "Kan du? {$c['ja']} kan, {$c['nej']} kan ikke, {$c['mangler']} mangler svar\n"; }
  $desc .= $SITE_URL.'/medlemmer/?t=kom#j'.$j['id'];
  $ev('g'.$j['id'], $j['dato'], (string)($j['slut'] ?? ''), (string)(($j['moedetid'] ?? '') ?: ($j['tid'] ?? '')), $pre.'REPLIKA '.($j['type'] ?? '').': '.job_title($j), job_place($j), $desc);
}
foreach (load('blokeringer') as $b) {
  if (($b['til'] ?? '') < $from) continue;
  $own = $b['bruger'] === $u;
  $ev('b'.$b['id'], $b['fra'], $b['til'], '', ($own ? '🚫 Du har blokeret' : '🚫 '.fornavn($b['bruger']).' kan ikke').(!empty($b['privat']) && !$own ? ' (privat)' : (($b['grund'] ?? '') !== '' ? ': '.$b['grund'] : '')), '', 'REPLIKA – blokeret dato');
}
$out[] = 'END:VCALENDAR';
echo implode("\r\n", $out)."\r\n";
