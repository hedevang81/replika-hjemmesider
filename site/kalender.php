<?php
error_reporting(0); ini_set('display_errors','0');
// REPLIKA – henter optagede datoer fra bandets Simply-kalender (CalDAV) + medlemmernes blokeringer og viser KUN datoer, ingen detaljer.
// busy = Partyband/Hele aftenen, busy_u = Unplugged.
header('Content-Type: application/json; charset=utf-8');
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowed = ['https://www.replikaunplugged.dk','https://replikaunplugged.dk','https://www.replikapartyband.dk','https://replikapartyband.dk'];
if (in_array($origin, $allowed, true)) { header('Access-Control-Allow-Origin: ' . $origin); header('Vary: Origin'); }
header('Cache-Control: public, max-age=300');


// Datoer, som bandmedlemmer har blokeret på medlemssiden (kun datoen vises – aldrig hvem eller hvorfor).
function rpm_add_blocks(array $busy, array $busyU, string $today, DateTimeZone $tz): array {
  $blf = __DIR__ . '/medlemmer/data/blokeringer.php'; $B = [];
  if (is_file($blf)) { $raw = (string)file_get_contents($blf); $p = strpos($raw, "\n"); $B = $p === false ? [] : json_decode(substr($raw, $p + 1), true); }
  foreach ((is_array($B) ? $B : []) as $b) {
    if (empty($b['fra']) || empty($b['til'])) continue;
    try { $d = new DateTime($b['fra'], $tz); $e = new DateTime($b['til'], $tz); } catch (Exception $x) { continue; }
    for ($i = 0; $d <= $e && $i < 100; $d->modify('+1 day'), $i++) {
      $k = $d->format('Y-m-d'); if ($k < $today) continue;
      $busy[$k] = true;                               // Partyband / Hele aftenen
      if (!empty($b['unplugged'])) $busyU[$k] = true; // kun hvis medlemmet også spiller i Unplugged
    }
  }
  // Spillejob og forespørgsler oprettet på medlemssiden eller via hjemmesiden (også dem, der ikke står i Simply-kalenderen)
  $jf = __DIR__ . '/medlemmer/data/spillejob.php';
  if (is_file($jf)) {
    $raw = (string)file_get_contents($jf); $p = strpos($raw, "\n");
    $J = $p === false ? [] : json_decode(substr($raw, $p + 1), true);
    foreach ((is_array($J) ? $J : []) as $j) {
      if (empty($j['dato']) || ($j['status'] ?? '') === 'Aflyst' || ($j['type'] ?? '') === 'Andet') continue;
      try { $d = new DateTime($j['dato'], $tz); $e = new DateTime(!empty($j['slut']) ? $j['slut'] : $j['dato'], $tz); } catch (Exception $x) { continue; }
      for ($i = 0; $d <= $e && $i < 14; $d->modify('+1 day'), $i++) { $k = $d->format('Y-m-d'); if ($k >= $today) { $busy[$k] = true; $busyU[$k] = true; } }
    }
  }
  return [$busy, $busyU];
}
function rpm_blocks_only(string $err, int $code = 0): void {
  $tz = new DateTimeZone('Europe/Copenhagen'); $today = (new DateTime('today', $tz))->format('Y-m-d');
  [$b, $u] = rpm_add_blocks([], [], $today, $tz); $b = array_keys($b); sort($b); $u = array_keys($u); sort($u);
  echo json_encode(['busy' => $b, 'busy_u' => $u, 'error' => $err, 'http' => $code]); exit;
}

$cfg = __DIR__ . '/kalender-config.php';
if (!is_file($cfg)) rpm_blocks_only('config mangler');
require $cfg; // definerer $CAL_USER og $CAL_PASS
$test  = isset($_GET['test']);
// Detaljer (titel, tid og adresse) kun med den hemmelige nøgle – bruges af Claudes ugentlige opslagsforslag. Gemmes aldrig i cache-filen.
$FEED_KEY = 'YlOi6b_vLz138oLGG1e-BVYV';
$detail = isset($_GET['k']) && hash_equals($FEED_KEY, (string)$_GET['k']);
if ($detail) header('Cache-Control: private, no-store');
$cache = __DIR__ . '/kalender-cache.json';
if (!$test && !$detail && is_file($cache) && time() - filemtime($cache) < 600) { readfile($cache); exit; }

function dav($method, $url, $body, $depth) {
  global $CAL_USER, $CAL_PASS;
  $ch = curl_init($url);
  curl_setopt_array($ch, [
    CURLOPT_CUSTOMREQUEST => $method, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true,
    CURLOPT_USERPWD => $CAL_USER . ':' . $CAL_PASS, CURLOPT_HTTPAUTH => CURLAUTH_BASIC | CURLAUTH_DIGEST,
    CURLOPT_HTTPHEADER => ['Content-Type: application/xml; charset=utf-8', 'Depth: ' . $depth],
    CURLOPT_TIMEOUT => 20, CURLOPT_FOLLOWLOCATION => true, CURLOPT_UNRESTRICTED_AUTH => true,
  ]);
  $r = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); $eff = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
  return [$code, (string)$r, $eff];
}
function absu($base, $href) {
  if (preg_match('#^https?://#', $href)) return $href;
  $p = parse_url($base); return $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '') . $href;
}
function prop_hrefs($xml, $tag) {
  $out = [];
  if (preg_match_all('#<(?:[\w-]+:)?' . $tag . '\b[^>]*>(.*?)</(?:[\w-]+:)?' . $tag . '>#s', $xml, $m))
    foreach ($m[1] as $blk) if (preg_match_all('#<(?:[\w-]+:)?href\b[^>]*>([^<]+)<#', $blk, $h))
      foreach ($h[1] as $x) $out[] = trim(html_entity_decode($x));
  return $out;
}
function responses($xml) {
  preg_match_all('#<(?:[\w-]+:)?response\b[^>]*>(.*?)</(?:[\w-]+:)?response>#s', $xml, $m); return $m[1];
}
function fail($step, $code = 0) { rpm_blocks_only($step, $code); }

$D = 'xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav"';
// 1) principal
$principal = null; $base = null;
foreach (['https://dav.simply.com/', 'https://dav.simply.com/.well-known/caldav'] as $start) {
  [$c, $r, $eff] = dav('PROPFIND', $start, '<?xml version="1.0"?><d:propfind ' . $D . '><d:prop><d:current-user-principal/></d:prop></d:propfind>', '0');
  $h = prop_hrefs($r, 'current-user-principal');
  if ($c >= 200 && $c < 300 && $h) { $base = $eff; $principal = absu($eff, $h[0]); break; }
  if ($c == 401) fail('login afvist (tjek brugernavn/adgangskode)', 401);
}
if (!$principal) fail('principal ikke fundet', $c ?? 0);
// 2) calendar home
[$c, $r] = dav('PROPFIND', $principal, '<?xml version="1.0"?><d:propfind ' . $D . '><d:prop><c:calendar-home-set/></d:prop></d:propfind>', '0');
$home = prop_hrefs($r, 'calendar-home-set');
if (!$home) fail('kalender-hjem ikke fundet', $c);
$home = absu($principal, $home[0]);
// 3) list calendars
[$c, $r] = dav('PROPFIND', $home, '<?xml version="1.0"?><d:propfind ' . $D . '><d:prop><d:resourcetype/><d:displayname/></d:prop></d:propfind>', '1');
$cals = [];
foreach (responses($r) as $resp) {
  if (!preg_match('#<(?:[\w-]+:)?calendar\s*/>#', $resp)) continue;
  if (preg_match('#<(?:[\w-]+:)?href\b[^>]*>([^<]+)<#', $resp, $h)) $cals[] = absu($home, trim(html_entity_decode($h[1])));
}
if (!$cals) fail('ingen kalendere fundet', $c);
// 4) events in time range
$tz = new DateTimeZone('Europe/Copenhagen');
$from = (new DateTime('-1 day', new DateTimeZone('UTC')))->format('Ymd\THis\Z');
$to   = (new DateTime('+2 years', new DateTimeZone('UTC')))->format('Ymd\THis\Z');
$q = '<?xml version="1.0"?><c:calendar-query ' . $D . '><d:prop><c:calendar-data/></d:prop><c:filter><c:comp-filter name="VCALENDAR"><c:comp-filter name="VEVENT"><c:time-range start="' . $from . '" end="' . $to . '"/></c:comp-filter></c:comp-filter></c:filter></c:calendar-query>';
$busy = []; $nev = 0; $events = [];
$today = (new DateTime('today', $tz))->format('Y-m-d');
foreach ($cals as $cal) {
  [$c, $r] = dav('REPORT', $cal, $q, '1');
  if (!preg_match_all('#<(?:[\w-]+:)?calendar-data\b[^>]*>(.*?)</(?:[\w-]+:)?calendar-data>#s', $r, $m)) continue;
  foreach ($m[1] as $ics) {
    $ics = html_entity_decode(preg_replace('#^<!\[CDATA\[|\]\]>$#', '', trim($ics)));
    $ics = preg_replace("/\r?\n[ \t]/", '', $ics);
    if (!preg_match_all('/BEGIN:VEVENT(.*?)END:VEVENT/s', $ics, $ev)) continue;
    foreach ($ev[1] as $e) {
      if (preg_match('/^STATUS:CANCELLED/mi', $e)) continue;
      if (!preg_match('/^DTSTART([^:\r\n]*):(\d{8})(T(\d{6})(Z?))?/mi', $e, $s)) continue;
      $nev++;
      $mk = function ($params, $d, $t, $z) use ($tz) {
        if (!$t) return new DateTime(substr($d,0,4) . '-' . substr($d,4,2) . '-' . substr($d,6,2), $tz);
        $src = $z ? new DateTimeZone('UTC') : (preg_match('/TZID=([^;:]+)/', $params, $tm) ? (function($n){ try { return new DateTimeZone($n); } catch (Exception $x) { return new DateTimeZone('Europe/Copenhagen'); } })($tm[1]) : $tz);
        $dt = DateTime::createFromFormat('Ymd His', $d . ' ' . substr($t,1,6), $src); $dt->setTimezone($tz); return $dt;
      };
      $start = $mk($s[1], $s[2], $s[3] ?? '', $s[5] ?? '');
      $allDay = empty($s[3]);
      $end = clone $start;
      if ($allDay && preg_match('/^DTEND[^:\r\n]*:(\d{8})/mi', $e, $en)) {
        $end = new DateTime(substr($en[1],0,4) . '-' . substr($en[1],4,2) . '-' . substr($en[1],6,2), $tz); $end->modify('-1 day');
      }
      if ($end < $start) $end = clone $start;
      if ($detail && $end->format('Y-m-d') >= $today) {
        $un = function ($v) { return trim(str_replace(['\\n','\\N','\\,','\\;','\\\\'], ["\n","\n",',',';','\\'], $v)); };
        $sum = preg_match('/^SUMMARY[^:\r\n]*:(.*)$/mi', $e, $x) ? $un($x[1]) : '';
        $loc = preg_match('/^LOCATION[^:\r\n]*:(.*)$/mi', $e, $x) ? $un($x[1]) : '';
        $events[] = ['dato' => $start->format('Y-m-d'), 'tid' => $allDay ? null : $start->format('H:i'), 'heldag' => $allDay, 'titel' => $sum, 'adresse' => $loc];
      }
      for ($d = clone $start, $i = 0; $d <= $end && $i < 31; $d->modify('+1 day'), $i++) {
        $k = $d->format('Y-m-d'); if ($k >= $today) $busy[$k] = true;
      }
    }
  }
}
[$busy, $busyU] = rpm_add_blocks($busy, $busy, $today, $tz);
$list = array_keys($busy); sort($list);
$listU = array_keys($busyU); sort($listU);
if ($detail) {
  usort($events, function ($a, $b) { return strcmp($a['dato'] . ($a['tid'] ?? ''), $b['dato'] . ($b['tid'] ?? '')); });
  echo json_encode(['updated' => (new DateTime('now', $tz))->format('c'), 'busy' => $list, 'busy_u' => $listU, 'events' => $events], JSON_UNESCAPED_UNICODE);
  exit;
}
$out = json_encode(['updated' => (new DateTime('now', $tz))->format('c'), 'busy' => $list, 'busy_u' => $listU]);
if ($test) { echo json_encode(['ok' => true, 'kalendere' => count($cals), 'begivenheder' => $nev, 'optagede_datoer' => count($list)]); exit; }
@file_put_contents($cache, $out);
echo $out;
