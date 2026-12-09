<?php
// REPLIKA – modtager bookingforespørgsler fra hjemmesiderne, gemmer dem på medlemssiden og sender mail til bandet og kunden.
declare(strict_types=1);
define('RPM', 1);
error_reporting(0); ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); header('X-Robots-Tag: noindex');
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowed = ['https://www.replikaunplugged.dk','https://replikaunplugged.dk','https://www.replikapartyband.dk','https://replikapartyband.dk'];
if (in_array($origin, $allowed, true)) { header('Access-Control-Allow-Origin: '.$origin); header('Vary: Origin'); header('Access-Control-Allow-Headers: Content-Type'); header('Access-Control-Allow-Methods: POST'); }
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit;
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo '{"ok":false}'; exit; }
require __DIR__.'/medlemmer/core.php';
$in = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($in)) $in = $_POST;
$g = fn($k, $n = 300) => trim(mb_substr((string)($in[$k] ?? ''), 0, $n));
$fail = function (string $m) { echo json_encode(['ok' => false, 'fejl' => $m], JSON_UNESCAPED_UNICODE); exit; };
if ($g('website') !== '') { echo '{"ok":true}'; exit; }                       // honeypot: robotter
$ip = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '').'book');
$tooMany = locked(function () use ($ip) { $t = load('booking-forsoeg'); $now = time(); foreach ($t as $k => $v) $t[$k] = array_values(array_filter($v, fn($x) => $now - $x < 3600)); $t = array_filter($t);
  $t[$ip][] = $now; save('booking-forsoeg', $t); return count($t[$ip]) > 6; });
if ($tooMany) $fail('For mange forespørgsler – ring eller skriv direkte til os.');
$fmt = ['party' => 'Partyband', 'unpl' => 'Unplugged', 'both' => 'Hele aftenen'][$g('fmt', 10)] ?? 'Partyband';
$dato = $g('dato', 10); $navn = $g('navn', 100); $tlf = $g('telefon', 40); $mail = $g('email', 120); $sted = $g('sted', 200);
if (!valid_date($dato) || $dato < $TODAY) $fail('Vælg en gyldig dato.');
if ($navn === '' || $tlf === '' || $sted === '' || !filter_var($mail, FILTER_VALIDATE_EMAIL)) $fail('Udfyld navn, telefon, e-mail og sted.');
$arr = $g('arrangement', 60); $gaester = $g('gaester', 10); $besked = $g('besked', 4000); $ref = $g('kilde', 80); $site = $g('site', 2) === 'u' ? 'replikaunplugged.dk' : 'replikapartyband.dk';
$oensker = ''; if (preg_match('/Ønskesange[^:]*:\s*(.+)/u', $besked, $m)) $oensker = trim($m[1]);
$gig = ['id' => uid(), 'dato' => $dato, 'type' => $fmt, 'status' => 'Forespørgsel', 'titel' => ($arr ?: 'Fest').' – '.$sted, 'sted' => $sted, 'kontakt' => $navn, 'telefon' => $tlf, 'email' => $mail,
  'program' => '', 'oensker' => $oensker, 'reference' => $ref, 'noter' => trim(($gaester !== '' ? "Antal gæster: $gaester\n" : '').$besked), 'kilde' => 'Hjemmeside', 'oprettet' => date('c'), 'rettet_af' => 'hjemmesiden ('.$site.')'];
locked(function () use ($gig) { $J = load('spillejob'); $J[] = $gig; save('spillejob', $J); });
clear_public_cache();
$conflict = blocks_overlapping($dato, $dato);
$txt = "Ny forespørgsel fra $site\n\nFormat: $fmt\nDato: ".dk($dato)."\nArrangement: $arr\nSted: $sted\nGæster: ".($gaester ?: '-')."\nHørt om os: ".($ref ?: '-')."\n\nNavn: $navn\nTelefon: $tlf\nE-mail: $mail\n\n$besked\n\n"
  .($conflict ? 'OBS: datoen er blokeret af '.implode(', ', array_map(fn($b) => navn($b['bruger']), $conflict))."\n\n" : '')
  ."Se og send \"Kan du?\" til bandet: $SITE_URL/medlemmer/?t=kom#j{$gig['id']}";
$sentAdmin = false; foreach (admins() as $a) if (wants_mail($a)) $sentAdmin = rpm_mail(user_email($a), 'Ny booking: '.$fmt.' '.dk($dato, false).' – '.$sted, "Hej ".fornavn($a)."\n\n".$txt, $mail) || $sentAdmin;
rpm_mail($MAIL_ADMIN, 'Ny booking: '.$fmt.' '.dk($dato, false).' – '.$sted, $txt, $mail);
rpm_mail($mail, 'Tak for jeres forespørgsel – REPLIKA', "Hej $navn\n\nTak for jeres forespørgsel på REPLIKA $fmt ".dk($dato)." ($sted).\n\nVi vender tilbage hurtigst muligt – som regel inden for 2 timer – med et tilbud. Har I spørgsmål, så ring på +45 30 29 72 60 eller svar på denne mail.\n\n".(stripos($fmt, 'unplugged') === false ? "Se de sange, vi spiller, og send gerne jeres ønsker:\nhttps://www.replikapartyband.dk/repertoire/\n\n" : '')."De bedste hilsner\nREPLIKA\nwww.$site", $MAIL_ADMIN);
echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
