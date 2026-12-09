<?php
// REPLIKA Backstage – læser Eventzonen-mails i booking@-indbakken (IMAP) og opretter forespørgsler.
// Køres af cron.php. Kræver $EZ_IMAP_PASS i medlemmer-config.php. Mails ændres ikke (læses med PEEK).
defined('RPM') || exit;

function ez_imap_cmd($fp, string &$tag, string $cmd, ?string &$lit = null): array {
  $t = 'A'.(++$tag); fwrite($fp, "$t $cmd\r\n"); $lines = []; $lit = null;
  while (($l = fgets($fp)) !== false) {
    if (preg_match('/\{(\d+)\}\r\n$/', $l, $m)) { $n = (int)$m[1]; $buf = ''; while (strlen($buf) < $n && !feof($fp)) $buf .= fread($fp, $n - strlen($buf)); $lit = ($lit ?? '').$buf; $lines[] = $l; continue; }
    $lines[] = $l;
    if (strpos($l, "$t ") === 0) { if (!preg_match("/^$t OK/i", $l)) throw new Exception('IMAP: '.trim($l)); break; }
  }
  return $lines;
}
function ez_q(string $s): string { return '"'.addcslashes($s, '"\\').'"'; }

/* --- MIME: find tekstdelen og afkod den --- */
function ez_decode(string $body, string $enc, string $cs): string {
  $enc = strtolower(trim($enc));
  if ($enc === 'base64') $body = base64_decode(preg_replace('/\s+/', '', $body));
  elseif ($enc === 'quoted-printable') $body = quoted_printable_decode($body);
  $cs = strtolower(trim($cs, " \"'"));
  if ($cs && $cs !== 'utf-8' && $cs !== 'us-ascii') { $c = @iconv($cs, 'UTF-8//IGNORE', $body); if ($c !== false) $body = $c; }
  return $body;
}
function ez_parts(string $raw): array {   // returnerer [headers(lowercase=>val), [ ['type','text'] ... ]]
  [$h, $b] = array_pad(preg_split("/\r?\n\r?\n/", $raw, 2), 2, '');
  $h = preg_replace("/\r?\n[ \t]+/", ' ', $h); $H = [];
  foreach (preg_split("/\r?\n/", $h) as $l) if (strpos($l, ':')) { [$k, $v] = explode(':', $l, 2); $H[strtolower(trim($k))] = trim($v); }
  $ct = $H['content-type'] ?? 'text/plain'; $out = [];
  if (preg_match('/multipart\/[^;]+;.*boundary="?([^";]+)"?/i', $ct, $m)) {
    foreach (explode('--'.$m[1], $b) as $p) { $p = ltrim($p, "\r\n"); if ($p === '' || strpos($p, '--') === 0) continue; [, $sub] = ez_parts($p); $out = array_merge($out, $sub); }
  } else {
    $cs = preg_match('/charset="?([^";\s]+)/i', $ct, $mm) ? $mm[1] : 'utf-8';
    $out[] = [strtolower(strtok($ct, ';')), ez_decode($b, $H['content-transfer-encoding'] ?? '', $cs)];
  }
  return [$H, $out];
}
function ez_text(array $parts): array {   // [ren tekst, html]
  $html = ''; $txt = '';
  foreach ($parts as [$t, $c]) { if ($t === 'text/html' && $html === '') $html = $c; if ($t === 'text/plain' && $txt === '') $txt = $c; }
  if ($html !== '') {
    $s = preg_replace('#<(script|style)[^>]*>.*?</\1>#is', '', $html);
    $s = preg_replace('#<(br|/p|/div|/td|/tr|/h\d|/li)[^>]*>#i', "\n", $s);
    $txt = html_entity_decode(strip_tags($s), ENT_QUOTES | ENT_HTML5, 'UTF-8');
  }
  $txt = preg_replace("/[ \t\x{00A0}\x{034F}]+/u", ' ', $txt);
  $txt = preg_replace("/\n\s*\n+/", "\n", trim(preg_replace("/ *\n */", "\n", $txt)));
  return [$txt, $html !== '' ? $html : $txt];
}
/* --- Eventzonen-mailens felter --- */
function ez_parse(string $subject, string $txt, string $html): ?array {
  $open = stripos($subject, 'open pool') !== false || stripos($subject, 'opslag') !== false;
  if (stripos($subject, 'forespørgsel') === false && !$open) return null;   // anmeldelser, kvitteringer, beskeder m.m. springes over
  $L = ['dato' => 'Dato for (?:event|arrangementet)', 'tid' => 'Tidspunkt for optræden', 'sted' => 'Sted', 'arr' => 'Arrangementstype',
        'gaester' => 'Antal gæster', 'budget' => 'Budget', 'navn' => 'Navn', 'telefon' => '(?:Kontakt )?telefon', 'kom' => 'Kommentarer'];
  $lines = explode("\n", $txt); $f = []; $cur = null;
  foreach ($lines as $l) {
    $l = trim($l); if ($l === '') continue;
    if (preg_match('/^(BESVAR|SE FORESPØRGSEL|GIV ET TILBUD|SEND TILBUD|Administrér|Eventzone ApS)/iu', $l)) { $cur = null; continue; }
    $hit = false;
    foreach ($L as $k => $re) if (preg_match('/^'.$re.'\s*:?\s*(.*)$/iu', $l, $m)) { $cur = $k; $f[$k] = trim($m[1]); $hit = true; break; }
    if (!$hit && $cur) $f[$cur] = trim(($f[$cur] ?? '')."\n".$l);
  }
  if (empty($f['dato']) || !preg_match('/(\d{1,2})\.(\d{1,2})\.(\d{4})/', $f['dato'], $d)) return null;
  $dato = sprintf('%04d-%02d-%02d', $d[3], $d[2], $d[1]);
  $id = ''; if (preg_match('#/(enquiries|offers)/(\d+)#', $html, $m)) $id = ($m[1] === 'offers' ? 'op-' : '').$m[2];
  $link = $id === '' ? '' : 'https://eventzonen.dk/artists/6596/'.(strpos($id, 'op-') === 0 ? 'offers/'.substr($id, 3) : 'enquiries/'.$id);
  foreach ($f as $k => $v) $f[$k] = trim(preg_replace("/\n+/", ' ', $k === 'kom' ? str_replace("\n", "\n", $v) : $v));
  $titel = trim(($f['arr'] ?? 'Forespørgsel').($f['sted'] ?? '' ? ' – '.$f['sted'] : '').(!empty($f['gaester']) ? ' ('.$f['gaester'].' gæster)' : ''));
  $type = preg_match('/unplugged|akustisk|middag|reception|spisning/iu', ($f['kom'] ?? '').' '.($f['arr'] ?? '')) ? 'Unplugged' : 'Partyband';
  return ['dato' => $dato, 'titel' => ($open ? 'Open Pool: ' : '').$titel, 'type' => $type, 'status' => 'Forespørgsel', 'kilde' => 'Eventzonen',
    'eventzonen' => $id, 'sted' => $f['sted'] ?? '', 'tid' => $f['tid'] ?? '', 'kontakt' => $f['navn'] ?? '', 'telefon' => preg_replace('/[^\d+ ]/', '', $f['telefon'] ?? ''),
    'reference' => 'Eventzonen'.($open ? ' – Open Pool (sendt til flere bands)' : '').($link ? ' · '.$link : ''),
    'noter' => trim((!empty($f['budget']) ? 'Budget: '.$f['budget']."\n" : '').(!empty($f['kom']) ? 'Kundens kommentar: '.$f['kom'] : ''))];
}


/* --- Køretid fra Herning (OpenStreetMap: Nominatim + OSRM). null = ukendt --- */
function ez_drive_minutes(string $place): ?int {
  $place = trim($place); if ($place === '') return null;
  $C = load('koersel'); $k = mb_strtolower($place); if (array_key_exists($k, $C)) return $C[$k];
  $geo = function (array $q) {
    [$c, $r] = rpm_http('GET', 'https://nominatim.openstreetmap.org/search?'.http_build_query($q + ['format' => 'json', 'limit' => 1, 'countrycodes' => 'dk']), '', ['Accept-Language: da', 'User-Agent: REPLIKA-Backstage/1.0 (booking@replikapartyband.dk)']);
    $j = $c === 200 ? json_decode($r, true) : null; return !empty($j[0]['lat']) ? [(float)$j[0]['lat'], (float)$j[0]['lon']] : null;
  };
  $pt = $geo(['q' => $place]);
  if (!$pt && preg_match('/\b(\d{4})\b/', $place, $m)) { usleep(1100000); $pt = $geo(['postalcode' => $m[1]]); }
  if (!$pt) { $parts = array_map('trim', explode(',', $place)); if (count($parts) > 1) { usleep(1100000); $pt = $geo(['q' => end($parts)]); } }
  $min = null;
  if ($pt) {
    [$c, $r] = rpm_http('GET', sprintf('https://router.project-osrm.org/route/v1/driving/8.9738,56.1393;%F,%F?overview=false', $pt[1], $pt[0]));
    $j = $c === 200 ? json_decode($r, true) : null;
    if (isset($j['routes'][0]['duration'])) $min = (int)round($j['routes'][0]['duration'] / 60);
  }
  $C[$k] = $min; save('koersel', array_slice($C, -300, null, true));
  return $min;
}


/* --- Antal Open Pool-bud tilbage (logger ind på Eventzonen og læser tallet). Kræver $EZ_WEB_PASS --- */
function ez_bud_check(): ?array {
  global $EZ_WEB_PASS, $EZ_WEB_USER, $MAIL_FROM, $DATA;
  if (empty($EZ_WEB_PASS)) return null;
  $jar = $DATA.'/.ez-cookies'; @unlink($jar);
  $go = function (string $url, ?array $post = null) use ($jar) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 25, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar,
      CURLOPT_USERAGENT => 'Mozilla/5.0 (REPLIKA Backstage)'] + ($post !== null ? [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post)] : []));
    $r = (string)curl_exec($ch); $u = (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL); curl_close($ch); return [$r, $u];
  };
  try {
    [$h] = $go('https://eventzonen.dk/sign_in');
    if (!preg_match('/name="authenticity_token" value="([^"]+)"/', $h, $m)) throw new Exception('Eventzonen: login-siden kunne ikke læses');
    [$h2, $u2] = $go('https://eventzonen.dk/sign_in', ['authenticity_token' => html_entity_decode($m[1]), 'user[email]' => $EZ_WEB_USER ?? $MAIL_FROM, 'user[password]' => $EZ_WEB_PASS, 'commit' => 'Log ind']);
    if (strpos($u2, '/sign_in') !== false) throw new Exception('Eventzonen: login afvist – tjek $EZ_WEB_PASS');
    [$h3] = $go('https://eventzonen.dk/artists/6596/offers');
    $t = html_entity_decode(strip_tags($h3), ENT_QUOTES, 'UTF-8');
    if (!preg_match('/Du har\s+(\d+)\s+(gratis\s+)?bud\s+tilbage[^.]*\./iu', $t, $m)) throw new Exception('Eventzonen: antal bud blev ikke fundet');
    $res = ['antal' => (int)$m[1], 'tekst' => trim(preg_replace('/\s+/', ' ', $m[0])), 't' => date('c')];
    save('ez-bud', $res); return $res;
  } finally { @unlink($jar); }
}

/* --- Hovedfunktion: returnerer liste over nye job (allerede gemt) --- */
function ez_mail_check(): array {
  global $EZ_IMAP_HOST, $EZ_IMAP_USER, $EZ_IMAP_PASS, $MAIL_FROM;
  if (empty($EZ_IMAP_PASS)) return [];
  $host = $EZ_IMAP_HOST ?? 'ssl://mail.simply.com:993'; $user = $EZ_IMAP_USER ?? $MAIL_FROM;
  $fp = @stream_socket_client($host, $en, $es, 20, STREAM_CLIENT_CONNECT, stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]));
  if (!$fp) throw new Exception('IMAP: kunne ikke forbinde ('.$es.')');
  stream_set_timeout($fp, 30); fgets($fp); $tag = 0; $new = [];
  try {
    ez_imap_cmd($fp, $tag, 'LOGIN '.ez_q($user).' '.ez_q($EZ_IMAP_PASS));
    $sel = implode('', ez_imap_cmd($fp, $tag, 'EXAMINE INBOX'));   // skrivebeskyttet
    $uv = preg_match('/UIDVALIDITY (\d+)/', $sel, $m) ? $m[1] : '0';
    $st = load('ez-mail'); if (($st['uv'] ?? '') !== $uv) $st = ['uv' => $uv, 'set' => []];
    $since = date('d-M-Y', time() - 45 * 86400);
    $res = implode('', ez_imap_cmd($fp, $tag, 'UID SEARCH SINCE '.$since.' FROM "eventzonen"'));
    $uids = preg_match('/\* SEARCH([\d ]*)/', $res, $m) ? array_filter(explode(' ', trim($m[1]))) : [];
    foreach ($uids as $u) {
      if (isset($st['set'][$u])) continue;
      ez_imap_cmd($fp, $tag, 'UID FETCH '.$u.' BODY.PEEK[]', $raw);
      $st['set'][$u] = date('c');
      if (!$raw) continue;
      [$H, $parts] = ez_parts($raw);
      $subj = function_exists('iconv_mime_decode') ? (string)@iconv_mime_decode($H['subject'] ?? '', ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8') : ($H['subject'] ?? '');
      [$txt, $html] = ez_text($parts);
      $job = ez_parse($subj, $txt, $html); if ($job) $new[] = $job;
      elseif (stripos($subj, 'besked fra') === 0) {   // kunden (eller Eventzonen) har skrevet på en forespørgsel
        $who = trim(preg_replace('/^besked fra\s*/i', '', $subj));
        $msg = preg_match('/har sendt dig en besked[^:]*:\s*(.+?)(?:\n(?:SE BESKED|BESVAR|SVAR|LÆS|Administrér|Eventzone ApS)|$)/isu', $txt, $mm) ? trim(preg_replace('/\s+/', ' ', $mm[1])) : '';
        $eid = preg_match('#/enquiries/(\d+)#', $html, $mm) ? $mm[1] : (preg_match('#/offers/(\d+)#', $html, $mm) ? 'op-'.$mm[1] : '');
        $GLOBALS['ez_beskeder'][] = ['fra' => $who, 'tekst' => $msg, 'eventzonen' => $eid, 'system' => stripos($who, 'eventzonen') !== false];
      }
    }
    @ez_imap_cmd($fp, $tag, 'LOGOUT');
    if (count($st['set']) > 2000) $st['set'] = array_slice($st['set'], -1000, null, true);
    save('ez-mail', $st);
  } finally { fclose($fp); }
  // gem nye forespørgsler (spring over, hvis samme Eventzonen-nr. eller dato+titel findes)
  $made = [];
  locked(function () use ($new, &$made) {
    $J = load('spillejob');
    foreach ($new as $r) {
      foreach ($J as $j) if (($r['eventzonen'] !== '' && ($j['eventzonen'] ?? '') === $r['eventzonen']) || (($j['dato'] ?? '') === $r['dato'] && ($j['kilde'] ?? '') === 'Eventzonen' && ($j['titel'] ?? '') === $r['titel'])) continue 2;
      $r['id'] = uid(); $r['oprettet'] = date('c'); $r['rettet_af'] = 'Eventzonen (automatisk)'; $J[] = $r; $made[] = $r;
    }
    save('spillejob', $J);
  });
  if ($made) clear_public_cache();
  return $made;
}
