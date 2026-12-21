<?php
// REPLIKA medlemsside – fælles funktioner (lager, mail, brugere, spillejob, forespørgsler).
if (!defined('RPM')) { http_response_code(404); exit; }
$RPM_DIR = __DIR__; $DATA = __DIR__.'/data';
if (!is_file(__DIR__.'/medlemmer-config.php')) { http_response_code(500); exit('Opsætning mangler: medlemmer-config.php er ikke uploadet.'); }
require __DIR__.'/medlemmer-config.php';   // $MEDLEMMER, $HOTMAIL_ICS, $CRON_KEY, $MAIL_FROM, $MAIL_ADMIN, $SITE_URL
require_once __DIR__.'/kal-lib.php';
require_once __DIR__.'/push-lib.php';
$MAIL_FROM = $MAIL_FROM ?? 'booking@replikapartyband.dk';
$MAIL_ADMIN = $MAIL_ADMIN ?? 'booking@replikapartyband.dk';
$SITE_URL = rtrim($SITE_URL ?? 'https://www.replikapartyband.dk', '/');
$TZ = new DateTimeZone('Europe/Copenhagen');
date_default_timezone_set('Europe/Copenhagen');
$TODAY = (new DateTime('today', $TZ))->format('Y-m-d');

/* ---------- lager: JSON i .php-filer, så de aldrig kan læses direkte ---------- */
function rpm_file(string $n): string { global $DATA; return $DATA.'/'.preg_replace('/[^a-z0-9-]/', '', $n).'.php'; }
function load(string $n, $def = []) {
  $f = rpm_file($n); if (!is_file($f)) return $def;
  $s = (string)file_get_contents($f); $p = strpos($s, "\n");
  $j = json_decode($p === false ? '' : substr($s, $p + 1), true);
  return is_array($j) ? $j : $def;
}
function save(string $n, $d): void {
  global $DATA; if (!is_dir($DATA)) @mkdir($DATA, 0755, true);
  $f = rpm_file($n); $tmp = $f.'.'.bin2hex(random_bytes(4)).'.tmp';
  file_put_contents($tmp, "<?php http_response_code(404); exit; ?>\n".json_encode($d, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
  rename($tmp, $f);
}
function locked(callable $fn) {
  global $DATA; if (!is_dir($DATA)) @mkdir($DATA, 0755, true);
  $h = fopen($DATA.'/.lock', 'c'); flock($h, LOCK_EX);
  try { return $fn(); } finally { flock($h, LOCK_UN); fclose($h); }
}
function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function uid(): string { return bin2hex(random_bytes(6)); }
function token(): string { return bin2hex(random_bytes(16)); }
function valid_date($d): bool { return is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && checkdate((int)substr($d,5,2), (int)substr($d,8,2), (int)substr($d,0,4)); }
function clear_public_cache(): void { global $RPM_DIR; @unlink(dirname($RPM_DIR).'/kalender-cache.json'); }

/* ---------- datoer på dansk ---------- */
function dk(string $d, bool $wd = true): string {
  $MD = ['januar','februar','marts','april','maj','juni','juli','august','september','oktober','november','december'];
  $WD = ['søndag','mandag','tirsdag','onsdag','torsdag','fredag','lørdag'];
  $t = strtotime($d); return ($wd ? ucfirst($WD[(int)date('w', $t)]).' ' : '').(int)date('j', $t).'. '.$MD[(int)date('n', $t) - 1].' '.date('Y', $t);
}

/* ---------- medlemmer ---------- */
function users(): array { return load('brugere'); }
function navn(string $u): string { global $MEDLEMMER; return $MEDLEMMER[$u]['navn'] ?? $u; }
function fornavn(string $u): string {   // "Thomas A." når to har samme fornavn
  global $MEDLEMMER; $p = explode(' ', navn($u)); $f = $p[0]; $n = 0;
  foreach ($MEDLEMMER as $m) if (explode(' ', $m['navn'])[0] === $f) $n++;
  return $n > 1 && count($p) > 1 ? $f.' '.mb_substr($p[1], 0, 1).'.' : $f;
}
function user_email(string $u): string { $U = users(); return (string)($U[$u]['email'] ?? ''); }
function wants_mail(string $u): bool { $U = users(); return !empty($U[$u]['email']) && empty($U[$u]['ingen_mail']); }
function members_for(string $type): array {   // hvem skal spille: Unplugged = trioen, ellers alle
  global $MEDLEMMER;
  return array_keys(array_filter($MEDLEMMER, fn($m) => $type !== 'Unplugged' || !empty($m['unplugged'])));
}
function admins(): array { global $MEDLEMMER; return array_keys(array_filter($MEDLEMMER, fn($m) => ($m['rolle'] ?? '') === 'admin')); }

/* ---------- mail ---------- */
function rpm_mail(string $to, string $subject, string $body, string $replyTo = '', string $bcc = ''): bool {
  global $MAIL_TEST;
  $log = load('mail-log'); $log[] = ['t' => date('c'), 'til' => $to, 'emne' => $subject]; save('mail-log', array_slice($log, -300));
  if (!empty($MAIL_TEST)) { $m = load('mail-test'); $m[] = ['til' => $to, 'emne' => $subject, 'tekst' => $body]; save('mail-test', array_slice($m, -100)); return true; }
  if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return false;
  $h = "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n";
  if ($replyTo && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) $h .= "Reply-To: $replyTo\r\n";
  return rpm_deliver($to, $subject, $h, $body, $bcc !== '');
}

/* Afsendelse: godkendt SMTP via websmtp.simply.com (krævet af Simply – mail() bliver afvist hos mange modtagere).
   $gem = true lægger en kopi i booking@'s "Sendt"-mappe via IMAP. Falder tilbage til mail(), hvis kode mangler. */
function rpm_deliver(string $to, string $subject, string $h, string $body, bool $gem = false): bool {
  global $MAIL_FROM, $EZ_IMAP_USER, $EZ_IMAP_PASS, $SMTP_PASS, $SMTP_HOST;
  $subj = mb_encode_mimeheader($subject, 'UTF-8', 'B');
  $pass = $SMTP_PASS ?? $EZ_IMAP_PASS ?? '';
  if ($pass === '') return @mail($to, $subj, $body, "From: REPLIKA <$MAIL_FROM>\r\n".$h, '-f'.$MAIL_FROM);
  $dom = substr(strrchr($MAIL_FROM, '@'), 1);
  $raw = "Date: ".date('r')."\r\nFrom: REPLIKA <$MAIL_FROM>\r\nTo: <$to>\r\nSubject: $subj\r\nMessage-ID: <".bin2hex(random_bytes(10))."@$dom>\r\n".$h."\r\n"
       .preg_replace("/(?<!\r)\n/", "\r\n", $body);
  $user = $EZ_IMAP_USER ?? $MAIL_FROM;
  $ok = rpm_smtp($SMTP_HOST ?? 'websmtp.simply.com', $user, $pass, $MAIL_FROM, $to, $raw);
  if ($ok && $gem) { try { rpm_imap_append($user, $pass, $raw); } catch (Throwable $e) {} }
  return $ok;
}
function rpm_smtp(string $host, string $user, string $pass, string $from, string $to, string $raw): bool {
  $fp = @stream_socket_client("tcp://$host:".($GLOBALS["SMTP_PORT"] ?? 587), $en, $es, 20);
  if (!$fp) { rpm_mailfejl("SMTP forbind: $es"); return false; }
  stream_set_timeout($fp, 30);
  $rd = function () use ($fp) { $r = ''; while (($l = fgets($fp, 1024)) !== false) { $r .= $l; if (strlen($l) < 4 || $l[3] === ' ') break; } return $r; };
  $cmd = function (string $c, string $want) use ($fp, $rd) { fwrite($fp, $c."\r\n"); $r = $rd(); if (strpos($r, $want) !== 0) throw new Exception(trim(preg_replace('/AUTH \S+ .*/', 'AUTH …', $c))." → ".trim($r)); return $r; };
  try {
    $r = $rd(); if (strpos($r, '220') !== 0) throw new Exception('hilsen: '.trim($r));
    $cmd('EHLO replikapartyband.dk', '250');
    $cmd('STARTTLS', '220');
    if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) throw new Exception('TLS fejlede');
    $cmd('EHLO replikapartyband.dk', '250');
    $cmd('AUTH PLAIN '.base64_encode("\0$user\0$pass"), '235');
    $cmd("MAIL FROM:<$from>", '250');
    $cmd("RCPT TO:<$to>", '25');
    $cmd('DATA', '354');
    $cmd(preg_replace('/^\./m', '..', $raw)."\r\n.", '250');
    @fwrite($fp, "QUIT\r\n"); fclose($fp); return true;
  } catch (Throwable $e) { rpm_mailfejl('SMTP: '.$e->getMessage()); @fclose($fp); return false; }
}
function rpm_mailfejl(string $m): void { $l = load('mail-fejl'); $l[] = ['t' => date('c'), 'fejl' => mb_substr($m, 0, 300)]; save('mail-fejl', array_slice($l, -50)); }
function rpm_imap_append(string $user, string $pass, string $raw): void {
  global $EZ_IMAP_HOST;
  $fp = @stream_socket_client($EZ_IMAP_HOST ?? 'ssl://mail.simply.com:993', $en, $es, 20, STREAM_CLIENT_CONNECT, stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]));
  if (!$fp) throw new Exception('IMAP: '.$es);
  stream_set_timeout($fp, 30); $n = 0;
  $q = fn(string $s) => '"'.addcslashes($s, '"\\').'"';
  $run = function (string $c) use ($fp, &$n) { $t = 'B'.(++$n); fwrite($fp, "$t $c\r\n"); $out = ''; while (($l = fgets($fp)) !== false) { $out .= $l; if (strpos($l, "$t ") === 0) break; if ($l[0] === '+') break; } return $out; };
  fgets($fp);
  if (strpos($run('LOGIN '.$q($user).' '.$q($pass)), ' OK') === false) throw new Exception('IMAP login');
  $list = $run('LIST "" "*"'); $box = '';
  if (preg_match('/\(([^)]*\\\\Sent[^)]*)\) "[^"]*" ("?)([^\r\n]+?)\2\r?$/mi', $list, $m)) $box = $m[3];
  if ($box === '') foreach (['INBOX.Sent', 'Sent', 'INBOX.Sendt', 'Sendt', 'Sent Items', 'INBOX.Sent Items'] as $c) if (preg_match('/"?'.preg_quote($c, '/').'"?\r?$/mi', $list)) { $box = $c; break; }
  if ($box === '') $box = 'INBOX.Sent';
  $r = $run('APPEND '.$q($box).' (\Seen) {'.strlen($raw).'}');
  if (($r[0] ?? '') === '+') { fwrite($fp, $raw."\r\n"); $t = 'B'.$n; while (($l = fgets($fp)) !== false) if (strpos($l, "$t ") === 0) break; }
  $run('LOGOUT'); fclose($fp);
}
/* Besked til bandet: push til alle med push slået til; mail altid ($altidMail) eller kun til dem uden push */
function notify_members(array $users, string $pushTitel, string $pushTekst, string $url, string $subject, string $body, bool $altidMail = true): void {
  foreach (array_unique($users) as $u) {
    $p = 0; try { $p = rpm_push($u, $pushTitel, $pushTekst, $url); } catch (Throwable $e) {}
    if (($altidMail || $p === 0) && wants_mail($u)) rpm_mail(user_email($u), $subject, "Hej ".fornavn($u)."\n\n".$body);
  }
}
/* Links til original indspilning: egne links (én pr. linje) + søgning på Spotify/YouTube, hvis der ikke er et link derfra */
/* Vikar-adgang: et hemmeligt link til ét spillejob (job, sætliste og tekster), gyldigt til dagen efter jobbet */
function vikar_gyldig(string $t): ?array {
  if (!preg_match('/^[a-f0-9]{32}$/', $t)) return null;
  foreach (load('vikarer') as $v) if (hash_equals($v['token'], $t) && $v['udloeb'] >= date('Y-m-d')) return $v;
  return null;
}
/* Lys pr. sang: egne indstillinger på sangen, ellers forslag fra lysforslag.php */
const RPM_LYS_TAKT = ['Fuld', 'Blød', 'Fast']; const RPM_LYS_ROEG = ['Ingen', 'Lidt', 'Middel', 'Meget'];
const RPM_LYS_PRESET = ['Party', 'Pop', 'Rock', "Rock'n'roll", 'Retro', "80'er", 'Funk', 'Disco', 'Soul', 'Blues', 'Fællessang', 'Ballade', 'Unplugged'];
const RPM_LYS_BEAMS = ['Vifte', 'Kryds', 'Nik', 'Sweep', 'Cirkel', 'Søjler', 'Bølger', 'Søgelys', 'Publikum', 'Rolig', 'Spot'];
function rpm_lys(array $s): array {
  static $f = null; if ($f === null) { $f = is_file(__DIR__.'/lysforslag.php') ? (array)(include __DIR__.'/lysforslag.php') : []; }
  $nk = mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', '', (string)($s['titel'] ?? '')));
  $d = $f[$nk] ?? null; $egen = is_array($s['lys'] ?? null) ? $s['lys'] : [];
  $l = ['p' => $d[0] ?? '', 'f' => $d[1] ?? '', 't' => $d[2] ?? '', 'r' => $d[3] ?? '', 'v' => $d[4] ?? '', 'm' => $d[5] ?? '', 'x' => $d[6] ?? '', 'g' => !empty($d[7]) ? '1' : '', 'e' => !empty($d[8]) ? '1' : ''];   // g = glider over med samme rytme · e = roligt mellem-lys efter sangen
  if ($egen) foreach ($l as $k => $v) $l[$k] = (string)($egen[$k] ?? '');   // gemte indstillinger erstatter forslaget helt
  if ($l['v'] !== '') $l['v'] = min(75, max(0, (int)$l['v']));
  $l['forslag'] = $egen ? 0 : ($d ? 1 : 0);
  return $l['p'] === '' && $l['t'] === '' ? [] : $l;
}
function rpm_lyt(array $s): array {
  $out = []; $har = [];
  foreach (preg_split('/\s+/', (string)($s['lyt'] ?? '')) as $u) { if (!preg_match('#^https?://#i', $u)) continue;
    $h = strtolower((string)parse_url($u, PHP_URL_HOST));
    $n = str_contains($h, 'spotify') ? 'Spotify' : (str_contains($h, 'youtu') ? 'YouTube' : (str_contains($h, 'apple') ? 'Apple Music' : (str_contains($h, 'tidal') ? 'Tidal' : (str_contains($h, 'deezer') ? 'Deezer' : (str_contains($h, 'yousee') ? 'YouSee' : preg_replace('/^www\./', '', $h))))));
    $out[] = [$n, $u, true]; $har[$n] = 1; }
  static $faste = null; if ($faste === null) { $faste = is_file(__DIR__.'/sanglinks.php') ? (array)(include __DIR__.'/sanglinks.php') : []; }
  $nk = mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', '', (string)($s['titel'] ?? '')));
  foreach ($faste[$nk] ?? [] as $u) { $n = str_contains($u, 'spotify') ? 'Spotify' : (str_contains($u, 'yousee') ? 'YouSee' : 'YouTube'); if (empty($har[$n])) { $out[] = [$n, $u, true]; $har[$n] = 1; } }
  if (array_key_exists($nk, $faste) && !$faste[$nk]) return $out;   // bevidst uden links
  $q = rawurlencode(trim(($s['titel'] ?? '').' '.($s['kunstner'] ?? '')));
  if (empty($har['Spotify'])) $out[] = ['Spotify', 'https://open.spotify.com/search/'.$q, false];
  if (empty($har['YouTube'])) $out[] = ['YouTube', 'https://www.youtube.com/results?search_query='.$q, false];
  return $out;
}
function rpm_lyt_html(array $s): string {
  return implode(' ', array_map(fn($l) => '<a class="lyt'.($l[2] ? ' egen' : '').'" href="'.h($l[1]).'" target="_blank" rel="noopener" title="'.($l[2] ? 'Åbn på ' : 'Søg på ').h($l[0]).'">'.($l[0] === 'Spotify' ? '🟢' : ($l[0] === 'YouTube' ? '▶️' : ($l[0] === 'YouSee' ? '🔵' : '🎧'))).' '.h($l[0]).'</a>', rpm_lyt($s)));
}
function mail_members(array $users, string $subject, string $body): void {
  foreach (array_unique($users) as $u) if (wants_mail($u)) rpm_mail(user_email($u), $subject, "Hej ".fornavn($u)."\n\n".$body);
}

/* ---------- spillejob ---------- */
function job_type(string $t): string {
  $l = mb_strtolower($t);
  if (strpos($l, 'hele aftenen') !== false || (strpos($l, 'unplugged') !== false && strpos($l, 'party') !== false)) return 'Hele aftenen';
  if (strpos($l, 'unplugged') !== false || strpos($l, 'akustisk') !== false) return 'Unplugged';
  return 'Partyband';
}
function is_rehearsal(string $t): bool { return (bool)preg_match('/\b(øv|øve|øvning|øveaften|øvedag|rehearsal)/iu', $t); }
function is_aux(string $t): bool { return (bool)preg_match('/(stille op|opstilling|lydprøve|lydcheck|soundcheck|nedtagning|pakke ned|møde|bandmøde)/iu', $t); }
function cached(string $name, int $ttl, callable $fn): array {
  $c = load($name, null);
  if (is_array($c) && isset($c['t']) && time() - $c['t'] < $ttl && empty($_GET['opdater'])) return [$c['d'], ''];
  try { $d = $fn(); save($name, ['t' => time(), 'd' => $d]); return [$d, '']; }
  catch (Throwable $e) { if (is_array($c) && isset($c['d'])) return [$c['d'], $e->getMessage()]; return [[], $e->getMessage()]; }
}
function job_title(array $j): string { return ($j['titel'] ?? '') !== '' ? $j['titel'] : 'Spillejob'; }
function job_place(array $j): string { return trim(($j['sted'] ?? '').((($j['sted'] ?? '') !== '' && ($j['adresse'] ?? '') !== '') ? ', ' : '').($j['adresse'] ?? '')); }
function job_summary(array $j): string {
  $s = job_title($j).' ('.($j['type'] ?? 'Partyband').")\n".dk($j['dato']).(!empty($j['tid']) ? ' kl. '.$j['tid'] : '')."\n";
  if (job_place($j) !== '') $s .= job_place($j)."\n";
  if (!empty($j['moedetid'])) $s .= 'Mødetid: '.$j['moedetid']."\n";
  if (!empty($j['program'])) $s .= "Program: ".$j['program']."\n";
  return $s;
}

function all_items(): array {
  global $CAL_USER, $CAL_PASS, $HOTMAIL_ICS, $RPM_DIR;
  $errs = []; $cal = [];
  if (is_file(dirname($RPM_DIR).'/kalender-config.php')) {
    require dirname($RPM_DIR).'/kalender-config.php';
    [$s, $e] = cached('cache-simply', 600, fn() => rpm_caldav_events($CAL_USER, $CAL_PASS)); $cal = array_merge($cal, $s); if ($e) $errs[] = $e;
  }
  if (!empty($HOTMAIL_ICS)) { [$s, $e] = cached('cache-hotmail', 1800, fn() => rpm_ics_url_events($HOTMAIL_ICS, 'Hotmail')); $cal = array_merge($cal, $s); if ($e) $errs[] = $e; }
  $manual = load('spillejob');
  $byUid = []; foreach ($manual as $i => $m) foreach (($m['uids'] ?? []) as $u) $byUid[$u] = $i;
  $items = []; foreach ($manual as $m) { $m['kilder'] = array_values(array_filter([$m['kilde'] ?? 'Medlemsside'])); $m['kalender'] = []; $items['m'.$m['id']] = $m; }
  $byDate = []; foreach ($items as $k => $m) $byDate[$m['dato']][] = $k;
  $aux = [];
  foreach ($cal as $e) {
    if (is_rehearsal($e['titel'])) continue;
    if (isset($byUid[$e['uid']])) { $k = 'm'.$manual[$byUid[$e['uid']]]['id']; $items[$k]['kalender'][] = $e; $items[$k]['kilder'][] = $e['kilde']; continue; }
    if (is_aux($e['titel'])) { $aux[] = $e; continue; }
    if (!empty($byDate[$e['dato']])) {
      $k = $byDate[$e['dato']][0]; $items[$k]['kalender'][] = $e; $items[$k]['kilder'][] = $e['kilde'];
      foreach (['adresse','tid','sluttid'] as $f) if (($items[$k][$f] ?? '') === '' && $e[$f] !== '') $items[$k][$f] = $e[$f];
      continue;
    }
    $k = 'c'.substr(md5($e['uid']), 0, 12);
    $items[$k] = ['id' => $k, 'dato' => $e['dato'], 'slut' => $e['slut'] !== $e['dato'] ? $e['slut'] : '', 'tid' => $e['tid'], 'sluttid' => $e['sluttid'],
      'titel' => $e['titel'], 'type' => job_type($e['titel'].' '.$e['beskrivelse']), 'adresse' => $e['adresse'], 'noter' => $e['beskrivelse'],
      'status' => 'Bekræftet', 'kilder' => [$e['kilde']], 'kalender' => [$e], 'fra_kalender' => true];
    $byDate[$e['dato']][] = $k;
  }
  foreach ($aux as $e) {
    $d = $e['dato']; $next = (new DateTime($d))->modify('+1 day')->format('Y-m-d');
    $k = $byDate[$d][0] ?? $byDate[$next][0] ?? null;
    if ($k) { $items[$k]['ekstra'][] = $e; continue; }
    $k = 'c'.substr(md5($e['uid']), 0, 12);
    $items[$k] = ['id' => $k, 'dato' => $e['dato'], 'tid' => $e['tid'], 'sluttid' => $e['sluttid'], 'titel' => $e['titel'], 'type' => 'Andet', 'adresse' => $e['adresse'],
      'noter' => $e['beskrivelse'], 'status' => 'Bekræftet', 'kilder' => [$e['kilde']], 'kalender' => [$e], 'fra_kalender' => true];
  }
  foreach ($items as &$it) { $it['kilder'] = array_values(array_unique($it['kilder'])); if (empty($it['type'])) $it['type'] = job_type($it['titel'] ?? ''); if (empty($it['status'])) $it['status'] = 'Bekræftet'; }
  unset($it);
  return [array_values($items), $errs];
}

/* ---------- forespørgsler ("Kan du?") ---------- */
function blocks_overlapping(string $from, string $to): array {
  return array_values(array_filter(load('blokeringer'), fn($b) => ($b['fra'] ?? '') <= $to && ($b['til'] ?? '') >= $from));
}
function poll_for_gig(string $gigId): ?array { foreach (load('foresp') as $p) if (($p['gig'] ?? '') === $gigId && empty($p['lukket'])) return $p; return null; }
function poll_links(array $p, string $u): array {
  global $SITE_URL; $base = $SITE_URL.'/medlemmer/svar.php?f='.rawurlencode($p['id']).'&u='.rawurlencode($u).'&t='.rawurlencode($p['svar'][$u]['token']);
  return [$base.'&s=ja', $base.'&s=nej'];
}
function poll_mail(array $p, array $gig, string $u, bool $reminder, bool $kunPush = false): void {
  [$ja, $nej] = poll_links($p, $u);
  global $SITE_URL; $url = preg_replace('/&s=ja$/', '', $ja);   // åbner svar-siden direkte (ét tryk for at svare)
  $kort = trim(dk($gig['dato'], false).(!empty($gig['tid']) ? ' kl. '.$gig['tid'] : '').' · '.preg_replace('/^Open Pool: /', '', job_title($gig)));
  $pushed = 0; try { $pushed = rpm_push($u, !empty($p['pool']) ? '🎯 Open Pool – vil du byde ind?' : ($reminder ? '⏰ Mangler dit svar: Kan du?' : '🎸 Kan du spille?'), $kort."\nTryk for at svare", $url, ['svar' => $url, 'pool' => !empty($p['pool'])]); } catch (Throwable $e) {}
  if ($reminder && $pushed > 0) return;   // påmindelser kun som push, når push virker – ellers mail
  if ($kunPush) return;   // modtageren får svar-linkene i en anden mail (fx admin-mailen fra Eventzonen)
  if (!wants_mail($u)) return;
  if (!empty($p['pool'])) {   // Open Pool: kun orientering – svar kun, hvis du vil byde ind
    rpm_mail(user_email($u), 'Open Pool: Vil du byde ind? '.dk($gig['dato']).' – '.preg_replace('/^Open Pool: /', '', job_title($gig)),
      "Hej ".fornavn($u)."\n\nDer er kommet en Open Pool-forespørgsel på Eventzonen (kunden har sendt den til flere bands):\n\n".job_summary($gig)
      .(!empty($gig['noter']) ? "Bemærkninger: ".$gig['noter']."\n" : '')
      .(($eb = load('ez-bud')) && isset($eb['antal']) ? "Vi har ".$eb['antal']." gratis bud tilbage på Eventzonen i denne periode.\n" : '')
      ."\nVil du gerne være med til at byde ind på den, så tryk JA:\n$ja\n\nKan du ikke, eller har du ikke lyst, kan du trykke NEJ:\n$nej\n\nHører vi ikke fra dig, regner vi med, at du ikke vil byde ind. Der kommer ingen påmindelser.\n\nREPLIKA Backstage");
    return;
  }
  $subj = ($reminder ? 'Påmindelse: ' : '').'Kan du '.dk($gig['dato']).'? – '.job_title($gig);
  $body = ($reminder ? "Vi mangler stadig dit svar på denne forespørgsel:\n\n" : "Vi har fået en forespørgsel. Kan du spille?\n\n").job_summary($gig)
    .(!empty($gig['noter']) ? "Bemærkninger: ".$gig['noter']."\n" : '')
    ."\nJA, jeg kan:\n$ja\n\nNEJ, jeg kan ikke:\n$nej\n\n(Du kan også svare på medlemssiden. Du får en påmindelse hver 24. time, indtil du har svaret.)\n\nREPLIKA Backstage";
  rpm_mail(user_email($u), $subj, "Hej ".fornavn($u)."\n\n".$body);
}
function poll_create(array $gig, string $by, bool $pool = false, array $udenMail = []): array {
  $users = members_for($gig['type'] ?? 'Partyband');
  $bl = blocks_overlapping($gig['dato'], ($gig['slut'] ?? '') ?: $gig['dato']);
  $p = ['id' => uid(), 'gig' => $gig['id'], 'oprettet' => date('c'), 'af' => $by, 'svar' => []] + ($pool ? ['pool' => true] : []);
  foreach ($users as $u) {
    $p['svar'][$u] = ['token' => token(), 'svar' => null, 'sendt' => time(), 'rykkere' => 0];
    foreach ($bl as $b) if ($b['bruger'] === $u) { $p['svar'][$u]['svar'] = 'nej'; $p['svar'][$u]['kommentar'] = 'Har blokeret datoen'; $p['svar'][$u]['tid'] = date('c'); $p['svar'][$u]['auto'] = true; }
  }
  locked(function () use ($p) { $F = load('foresp'); foreach ($F as &$o) if (($o['gig'] ?? '') === $p['gig']) $o['lukket'] = date('c'); unset($o); $F[] = $p; save('foresp', $F); });
  foreach ($p['svar'] as $u => $s) if ($s['svar'] === null) poll_mail($p, $gig, $u, false, in_array($u, $udenMail, true));
  return $p;
}
function poll_answer(string $pid, string $u, string $svar, string $kommentar = ''): ?array {
  $res = locked(function () use ($pid, $u, $svar, $kommentar) {
    $F = load('foresp'); $out = null;
    foreach ($F as &$p) if ($p['id'] === $pid && isset($p['svar'][$u])) {
      $p['svar'][$u]['svar'] = $svar === 'ja' ? 'ja' : 'nej'; $p['svar'][$u]['kommentar'] = mb_substr(trim($kommentar), 0, 300); $p['svar'][$u]['tid'] = date('c'); unset($p['svar'][$u]['auto']);
      $out = $p;
    }
    unset($p); save('foresp', $F); return $out;
  });
  if ($res && !empty($res['test'])) {   // test fra Min konto: ryd op igen
    locked(function () use ($res) { save('foresp', array_values(array_filter(load('foresp'), fn($p) => $p['id'] !== $res['id']))); save('spillejob', array_values(array_filter(load('spillejob'), fn($j) => $j['id'] !== $res['gig']))); });
    return $res;
  }
  if ($res) poll_notify_admin($res, $u);
  return $res;
}
function poll_counts(array $p): array { $c = ['ja' => 0, 'nej' => 0, 'mangler' => 0]; foreach ($p['svar'] as $s) $c[$s['svar'] ?? 'mangler'] = ($c[$s['svar'] ?? 'mangler'] ?? 0) + 1; return $c; }
function poll_notify_admin(array $p, string $u): void {
  global $MAIL_ADMIN, $SITE_URL;
  $gig = null; foreach (load('spillejob') as $j) if ($j['id'] === $p['gig']) $gig = $j; if (!$gig) return;
  $c = poll_counts($p); $s = $p['svar'][$u];
  $lines = []; foreach ($p['svar'] as $k => $x) $lines[] = '- '.navn($k).': '.($x['svar'] === 'ja' ? 'KAN' : ($x['svar'] === 'nej' ? 'KAN IKKE' : 'mangler svar')).(!empty($x['kommentar']) ? ' ('.$x['kommentar'].')' : '');
  if ($s['svar'] === 'nej' || $c['mangler'] === 0) {
    $subj = ($c['nej'] ? 'Nej fra '.navn($u) : 'Alle kan').' – '.dk($gig['dato'], false).' '.job_title($gig);
    $body = ($c['mangler'] === 0 && !$c['nej'] ? "Alle har svaret JA. Husk at bekræfte jobbet over for kunden og sætte status til Bekræftet.\n\n" : '').job_summary($gig)."\n".implode("\n", $lines)."\n\n".$SITE_URL."/medlemmer/";
    foreach (admins() as $a) if (wants_mail($a)) rpm_mail(user_email($a), $subj, "Hej ".fornavn($a)."\n\n".$body); else rpm_mail($MAIL_ADMIN, $subj, $body);
    foreach (admins() as $a) { try { rpm_push($a, $subj, $c['ja'].' kan · '.$c['nej'].' kan ikke · '.$c['mangler'].' mangler', $SITE_URL.'/medlemmer/?t=kom#j'.rawurlencode($gig['id'])); } catch (Throwable $e) {} }
  }
}

// Sætliste-skabeloner (Standard, Byfest, Privat fest, Koncert …). Teksterne ligger i saetlister[id].
function skabeloner(): array {
  $T = load('skabeloner');
  if (!$T) {
    $T = [['id' => 'standard', 'navn' => 'Standard']];
    locked(function () use ($T) { $S = load('saetlister'); foreach ($T as $t) if (!isset($S[$t['id']]) && isset($S['standard'])) $S[$t['id']] = $S['standard']; save('saetlister', $S); save('skabeloner', $T); });
  }
  return $T;
}
function skabelon_navn(string $id): ?string { foreach (skabeloner() as $t) if ($t['id'] === $id) return $t['navn']; return null; }

/* ---------- backup ---------- */
function rpm_backup(): array {
  global $DATA; $out = ['lavet' => date('c'), 'filer' => []];
  foreach (glob($DATA.'/*.php') as $f) { $n = basename($f, '.php');
    if (in_array($n, ['login-forsoeg', 'booking-forsoeg', 'mail-log', 'mail-test', 'cron-status'], true) || strpos($n, 'cache-') === 0) continue;
    $d = load($n);
    if ($n === 'brugere') foreach ($d as $k => $u) $d[$k] = array_diff_key($u, ['hash' => 1, 'kal' => 1]);   // ingen adgangskoder i backup
    $out['filer'][$n] = $d; }
  return $out;
}
function rpm_mail_attach(string $to, string $subject, string $body, string $fname, string $data): bool {
  global $MAIL_FROM, $MAIL_TEST;
  $log = load('mail-log'); $log[] = ['t' => date('c'), 'til' => $to, 'emne' => $subject.' (+'.$fname.')']; save('mail-log', array_slice($log, -300));
  if (!empty($MAIL_TEST)) { $m = load('mail-test'); $m[] = ['til' => $to, 'emne' => $subject, 'tekst' => $body, 'bilag' => $fname, 'bytes' => strlen($data)]; save('mail-test', array_slice($m, -100)); return true; }
  if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return false;
  $b = 'rpm'.bin2hex(random_bytes(8));
  $h = "MIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=\"$b\"\r\n";
  $m = "--$b\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n$body\r\n"
     ."--$b\r\nContent-Type: application/json; name=\"$fname\"\r\nContent-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"$fname\"\r\n\r\n".chunk_split(base64_encode($data))."--$b--\r\n";
  return rpm_deliver($to, $subject, $h, $m);
}

/* Offentligt repertoire: 'kunde' = '1'/'0' sat manuelt; ellers vises sange med status Aktiv */
function rpm_kunde(array $s): bool { $k = (string)($s['kunde'] ?? ''); return $k !== '' ? $k === '1' : ($s['gruppe'] ?? 'Aktiv') === 'Aktiv'; }

/* Varighed "3:45" eller "3.45" -> sekunder */
function rpm_dur(string $v): int { $v = trim($v); if ($v === '') return 0; if (preg_match('/^(\d{1,2})[:.,](\d{1,2})$/', $v, $m)) return (int)$m[1] * 60 + (int)$m[2]; if (preg_match('/^\d{1,2}$/', $v)) return (int)$v * 60; return 0; }

/* ---------- Google-anmeldelser ---------- */
function indst(): array { return load('indstillinger'); }
function rpm_fornavn_kunde(array $j): string { $n = trim((string)($j['kontakt'] ?? '')); return $n !== '' ? preg_split('/\s+/', $n)[0] : ''; }
function google_tak_mail(array $j, string $url): array {   // dagen efter jobbet
  $fn = rpm_fornavn_kunde($j);
  return ['Tak for festen! 🎉', "Hej".($fn ? " $fn" : '')."\n\nTusind tak, fordi vi måtte spille til ".job_title($j)." i går. Vi håber, I havde en fantastisk aften!\n\nHvis I var glade for os, vil det betyde rigtig meget, hvis I vil give os en anmeldelse på Google – så kan andre også finde os. Det tager under et minut:\n$url\n\nFestlige hilsner🥳\nREPLIKA Partyband\nKim"];
}
function google_bed_mail(array $j, string $url, string $anm): array {   // til dem, der har anmeldt os på Eventzonen
  $fn = rpm_fornavn_kunde($j);
  return ['Vil du hjælpe REPLIKA med en anmeldelse på Google?', "Hej".($fn ? " $fn" : '')."\n\nTak for sidst til ".job_title($j).", ".dk($j['dato'], false)." – det var en fornøjelse at spille for jer!\n\nDu skrev en rigtig flot anmeldelse af os på Eventzonen. Vi vil blive utroligt glade, hvis du også vil dele den på Google – det hjælper andre med at finde os, når de søger efter et band.\n\nDet tager under et minut:\n$url\n\nDu er velkommen til bare at kopiere det, du skrev dengang:\n\n\"$anm\"\n\nFestlige hilsner🥳\nREPLIKA Partyband\nKim"];
}
function eventzonen_anmeldelse(array $j): string { return preg_match('/Anmeldelse på Eventzonen fra [^\n]*:\n"(.+)"\s*$/su', (string)($j['noter'] ?? ''), $m) ? trim($m[1]) : ''; }

