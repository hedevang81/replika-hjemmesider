<?php
// REPLIKA medlemsside – henter aftaler fra Simply-kalenderen (CalDAV) og fra en offentliggjort ICS-kalender (fx Hotmail/Outlook).
if (!defined('RPM')) { http_response_code(404); exit; }

function rpm_ics_events(string $ics, string $kilde): array {
  $tz = new DateTimeZone('Europe/Copenhagen');
  $ics = preg_replace("/\r?\n[ \t]/", '', $ics);
  $out = [];
  if (!preg_match_all('/BEGIN:VEVENT(.*?)END:VEVENT/s', $ics, $ev)) return $out;
  $un = function ($v) { return trim(str_replace(['\\n','\\N','\\,','\\;','\\\\'], ["\n","\n",',',';','\\'], $v)); };
  $mk = function ($params, $d, $t, $z) use ($tz) {
    if (!$t) return new DateTime(substr($d,0,4).'-'.substr($d,4,2).'-'.substr($d,6,2), $tz);
    $src = $tz;
    if ($z) $src = new DateTimeZone('UTC');
    elseif (preg_match('/TZID=([^;:]+)/', $params, $tm)) { try { $src = new DateTimeZone(trim($tm[1], '"')); } catch (Exception $x) { $src = $tz; } }
    $dt = DateTime::createFromFormat('Ymd His', $d.' '.substr($t,1,6), $src);
    if (!$dt) return new DateTime(substr($d,0,4).'-'.substr($d,4,2).'-'.substr($d,6,2), $tz);
    $dt->setTimezone($tz); return $dt;
  };
  foreach ($ev[1] as $e) {
    if (preg_match('/^STATUS:CANCELLED/mi', $e)) continue;
    if (!preg_match('/^DTSTART([^:\r\n]*):(\d{8})(T(\d{6})(Z?))?/mi', $e, $s)) continue;
    $start = $mk($s[1], $s[2], $s[3] ?? '', $s[5] ?? '');
    $allDay = empty($s[3]);
    $end = clone $start; $endTime = null;
    if (preg_match('/^DTEND([^:\r\n]*):(\d{8})(T(\d{6})(Z?))?/mi', $e, $en)) {
      $end = $mk($en[1], $en[2], $en[3] ?? '', $en[5] ?? '');
      if ($allDay) $end->modify('-1 day'); else $endTime = $end->format('H:i');
    }
    if ($end < $start) $end = clone $start;
    $g = function ($k) use ($e, $un) { return preg_match('/^'.$k.'[^:\r\n]*:(.*)$/mi', $e, $x) ? $un($x[1]) : ''; };
    $uid = $g('UID') ?: md5($kilde.$s[2].$g('SUMMARY'));
    $out[] = [
      'uid' => $kilde.':'.$uid, 'kilde' => $kilde,
      'dato' => $start->format('Y-m-d'), 'slut' => $allDay ? $end->format('Y-m-d') : $start->format('Y-m-d'),
      'tid' => $allDay ? '' : $start->format('H:i'), 'sluttid' => $allDay ? '' : (string)$endTime,
      'titel' => $g('SUMMARY'), 'adresse' => $g('LOCATION'), 'beskrivelse' => $g('DESCRIPTION'),
    ];
  }
  return $out;
}

function rpm_http(string $method, string $url, string $body = '', array $headers = [], ?string $auth = null): array {
  $ch = curl_init($url);
  $o = [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25,
        CURLOPT_FOLLOWLOCATION => true, CURLOPT_HTTPHEADER => $headers, CURLOPT_USERAGENT => 'REPLIKA-medlemmer/1.0'];
  if ($body !== '') $o[CURLOPT_POSTFIELDS] = $body;
  if ($auth !== null) { $o[CURLOPT_USERPWD] = $auth; $o[CURLOPT_HTTPAUTH] = CURLAUTH_BASIC | CURLAUTH_DIGEST; $o[CURLOPT_UNRESTRICTED_AUTH] = true; }
  curl_setopt_array($ch, $o);
  $r = curl_exec($ch);
  return [(int)curl_getinfo($ch, CURLINFO_HTTP_CODE), (string)$r, (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL)];
}

function rpm_caldav_events(string $user, string $pass, string $from = '2012-01-01', string $to = '+3 years'): array {
  $auth = $user.':'.$pass;
  $D = 'xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav"';
  $H = ['Content-Type: application/xml; charset=utf-8'];
  $hrefs = function ($xml, $tag) {
    $o = [];
    if (preg_match_all('#<(?:[\w-]+:)?'.$tag.'\b[^>]*>(.*?)</(?:[\w-]+:)?'.$tag.'>#s', $xml, $m))
      foreach ($m[1] as $b) if (preg_match_all('#<(?:[\w-]+:)?href\b[^>]*>([^<]+)<#', $b, $h)) foreach ($h[1] as $x) $o[] = trim(html_entity_decode($x));
    return $o;
  };
  $abs = function ($base, $href) { if (preg_match('#^https?://#', $href)) return $href; $p = parse_url($base); return $p['scheme'].'://'.$p['host'].(isset($p['port']) ? ':'.$p['port'] : '').$href; };
  $principal = null;
  foreach (['https://dav.simply.com/', 'https://dav.simply.com/.well-known/caldav'] as $st) {
    [$c, $r, $eff] = rpm_http('PROPFIND', $st, '<?xml version="1.0"?><d:propfind '.$D.'><d:prop><d:current-user-principal/></d:prop></d:propfind>', array_merge($H, ['Depth: 0']), $auth);
    $h = $hrefs($r, 'current-user-principal');
    if ($c >= 200 && $c < 300 && $h) { $principal = $abs($eff, $h[0]); break; }
    if ($c == 401) throw new Exception('Simply-kalenderen afviste login');
  }
  if (!$principal) throw new Exception('Simply-kalenderen svarer ikke');
  [$c, $r] = rpm_http('PROPFIND', $principal, '<?xml version="1.0"?><d:propfind '.$D.'><d:prop><c:calendar-home-set/></d:prop></d:propfind>', array_merge($H, ['Depth: 0']), $auth);
  $home = $hrefs($r, 'calendar-home-set'); if (!$home) throw new Exception('Kalender-hjem ikke fundet');
  $home = $abs($principal, $home[0]);
  [$c, $r] = rpm_http('PROPFIND', $home, '<?xml version="1.0"?><d:propfind '.$D.'><d:prop><d:resourcetype/></d:prop></d:propfind>', array_merge($H, ['Depth: 1']), $auth);
  $cals = [];
  preg_match_all('#<(?:[\w-]+:)?response\b[^>]*>(.*?)</(?:[\w-]+:)?response>#s', $r, $rs);
  foreach ($rs[1] as $resp) {
    if (!preg_match('#<(?:[\w-]+:)?calendar\s*/>#', $resp)) continue;
    if (preg_match('#<(?:[\w-]+:)?href\b[^>]*>([^<]+)<#', $resp, $h)) $cals[] = $abs($home, trim(html_entity_decode($h[1])));
  }
  $f = (new DateTime($from, new DateTimeZone('UTC')))->format('Ymd\THis\Z');
  $t = (new DateTime($to, new DateTimeZone('UTC')))->format('Ymd\THis\Z');
  $q = '<?xml version="1.0"?><c:calendar-query '.$D.'><d:prop><c:calendar-data/></d:prop><c:filter><c:comp-filter name="VCALENDAR"><c:comp-filter name="VEVENT"><c:time-range start="'.$f.'" end="'.$t.'"/></c:comp-filter></c:comp-filter></c:filter></c:calendar-query>';
  $out = [];
  foreach ($cals as $cal) {
    [$c, $r] = rpm_http('REPORT', $cal, $q, array_merge($H, ['Depth: 1']), $auth);
    if (!preg_match_all('#<(?:[\w-]+:)?calendar-data\b[^>]*>(.*?)</(?:[\w-]+:)?calendar-data>#s', $r, $m)) continue;
    foreach ($m[1] as $ics) {
      $ics = html_entity_decode(preg_replace('#^<!\[CDATA\[|\]\]>$#', '', trim($ics)));
      foreach (rpm_ics_events($ics, 'Simply') as $e) $out[] = $e;
    }
  }
  return $out;
}

function rpm_ics_url_events(string $url, string $kilde): array {
  $url = preg_replace('#^webcal://#i', 'https://', trim($url));
  [$c, $r] = rpm_http('GET', $url);
  if ($c < 200 || $c >= 300 || strpos($r, 'BEGIN:VCALENDAR') === false) throw new Exception($kilde.'-kalenderen kunne ikke hentes');
  return rpm_ics_events($r, $kilde);
}
