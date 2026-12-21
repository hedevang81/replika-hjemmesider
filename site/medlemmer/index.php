<?php
// REPLIKA – skjult medlemsside.
declare(strict_types=1);
define('RPM', 1);
error_reporting(0); ini_set('display_errors', '0');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('Cache-Control: private, no-store');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
require __DIR__.'/core.php';
require __DIR__.'/session.php';
require __DIR__.'/regnskab-lib.php';
/* Valgt band på Sange-fanen (Partyband/Unplugged) huskes på enheden */
if (isset($_GET['band']) && in_array($_GET['band'], ['P', 'U'], true)) { setcookie('rpm_band', $_GET['band'], ['expires' => time() + 31536000, 'path' => '/medlemmer/', 'secure' => true, 'samesite' => 'Lax']); $_COOKIE['rpm_band'] = $_GET['band']; }

/* ---------- handlinger ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $a = (string)($_POST['a'] ?? '');
  if (!csrf_ok()) { flash('Siden var udløbet – prøv igen.', 'err'); go(); }

  if ($a === 'login' || $a === 'aktiver') {
    $u = (string)($_POST['u'] ?? ''); $U = users();
    if (throttle()) { flash('For mange forsøg. Vent 15 minutter.', 'err'); go(); }
    if (!isset($MEDLEMMER[$u])) { throttle(true); flash('Vælg dit navn.', 'err'); go(); }
    if ($a === 'login') {
      $hash = $U[$u]['hash'] ?? '';
      if ($hash && password_verify((string)($_POST['p'] ?? ''), $hash)) { session_regenerate_id(true); $_SESSION['u'] = $u; go(); }
      throttle(true); flash($hash ? 'Forkert adgangskode.' : 'Du skal aktivere din adgang første gang (se nedenfor).', 'err'); go();
    }
    $inv = (string)($U[$u]['invitation'] ?? (empty($U[$u]['hash']) ? ($MEDLEMMER[$u]['invitation'] ?? '') : ''));
    $p1 = (string)($_POST['p1'] ?? ''); $p2 = (string)($_POST['p2'] ?? ''); $mail = trim((string)($_POST['email'] ?? ''));
    if ($inv === '') { flash('Din adgang er allerede aktiveret – log ind med din adgangskode.', 'err'); go(); }
    $norm = fn($s) => strtoupper(str_replace([' ', '-'], '', $s));
    if (!hash_equals($norm($inv), $norm((string)($_POST['kode'] ?? '')))) { throttle(true); flash('Invitationskoden passer ikke.', 'err'); go('aktiver'); }
    if (mb_strlen($p1) < 8) { flash('Adgangskoden skal være mindst 8 tegn.', 'err'); go('aktiver'); }
    if ($p1 !== $p2) { flash('De to adgangskoder er ikke ens.', 'err'); go('aktiver'); }
    if ($mail !== '' && !filter_var($mail, FILTER_VALIDATE_EMAIL)) { flash('E-mailadressen ser forkert ud.', 'err'); go('aktiver'); }
    locked(function () use ($u, $p1, $mail) { $U = load('brugere'); $U[$u] = ['hash' => password_hash($p1, PASSWORD_DEFAULT), 'email' => $mail, 'kal' => token(), 'aktiveret' => date('c')]; save('brugere', $U); });
    session_regenerate_id(true); $_SESSION['u'] = $u; flash('Velkommen, '.fornavn($u).'! Din adgang er aktiveret.'); go();
  }

  $me = me(); if (!$me) go();
  if (strpos($a, 'rk_') === 0) { rk_post($a, $me); go('t=rk'); }

  if ($a === 'logout') { $_SESSION = []; session_destroy(); go(); }

  if ($a === 'onstage_noegle' && (is_admin() || $me === 'meldgaard')) {
    $k = 'os-'.bin2hex(random_bytes(16));
    locked(function () use ($k, $me) { save('onstage', ['hash' => hash('sha256', $k), 'oprettet' => date('c'), 'af' => $me]); });
    $_SESSION['ny_onstage_noegle'] = $k; go('t=konto');
  }
  if ($a === 'profil') {
    $mail = trim((string)($_POST['email'] ?? ''));
    if ($mail !== '' && !filter_var($mail, FILTER_VALIDATE_EMAIL)) { flash('E-mailadressen ser forkert ud.', 'err'); go('t=konto'); }
    locked(function () use ($me, $mail) { $U = load('brugere'); $U[$me]['email'] = $mail; $U[$me]['ingen_mail'] = !empty($_POST['ingen_mail']); if (isset($_POST['adresse'])) $U[$me]['adresse'] = mb_substr(trim((string)$_POST['adresse']), 0, 150); if (!empty($_POST['ny_kal']) || empty($U[$me]['kal'])) $U[$me]['kal'] = token(); save('brugere', $U); });
    flash(!empty($_POST['ny_kal']) ? 'Nyt kalenderlink lavet – det gamle virker ikke længere.' : 'Dine oplysninger er gemt.'); go('t=konto');
  }
  if ($a === 'skiftkode') {
    $U = users(); $p1 = (string)($_POST['p1'] ?? '');
    if (!password_verify((string)($_POST['p'] ?? ''), $U[$me]['hash'] ?? '')) { flash('Din nuværende adgangskode er forkert.', 'err'); go('t=konto'); }
    if (mb_strlen($p1) < 8 || $p1 !== (string)($_POST['p2'] ?? '')) { flash('Ny adgangskode skal være mindst 8 tegn og ens i begge felter.', 'err'); go('t=konto'); }
    locked(function () use ($me, $p1) { $U = load('brugere'); $U[$me]['hash'] = password_hash($p1, PASSWORD_DEFAULT); unset($U[$me]['invitation']); save('brugere', $U); });
    flash('Din adgangskode er ændret.'); go('t=konto');
  }

  if ($a === 'bloker') {
    $fra = (string)($_POST['fra'] ?? ''); $til = (string)($_POST['til'] ?? '') ?: $fra;
    $grund = trim(mb_substr((string)($_POST['grund'] ?? ''), 0, 200)); $privat = !empty($_POST['privat']);
    if (!valid_date($fra) || !valid_date($til) || $til < $fra) { flash('Vælg en gyldig dato (og evt. slutdato).', 'err'); go('t=blok'); }
    if ($til < $TODAY) { flash('Datoen er allerede passeret.', 'err'); go('t=blok'); }
    if ((new DateTime($fra))->diff(new DateTime($til))->days > 92) { flash('Bloker højst 3 måneder ad gangen.', 'err'); go('t=blok'); }
    if ($grund === '' && !$privat) { flash('Skriv kort, hvad du skal – eller sæt flueben i "Privat".', 'err'); go('t=blok'); }
    $rec = ['id' => uid(), 'bruger' => $me, 'fra' => $fra, 'til' => $til, 'grund' => $grund, 'privat' => $privat, 'unplugged' => !empty($MEDLEMMER[$me]['unplugged']), 'oprettet' => date('c')];
    locked(function () use ($rec) { $B = load('blokeringer'); $B[] = $rec; save('blokeringer', $B); });
    // åbne forespørgsler på datoen: svar automatisk nej
    foreach (load('foresp') as $p) if (empty($p['lukket']) && isset($p['svar'][$me]) && ($p['svar'][$me]['svar'] ?? null) === null) {
      foreach (load('spillejob') as $j) if ($j['id'] === $p['gig'] && $j['dato'] >= $fra && $j['dato'] <= $til) poll_answer($p['id'], $me, 'nej', 'Har blokeret datoen');
    }
    clear_public_cache(); flash('Datoen er blokeret og vises nu som optaget for bookere.'); go('t=blok');
  }
  if ($a === 'slet_blok') {
    $id = (string)($_POST['id'] ?? ''); $ok = false; $adm = is_admin();
    locked(function () use ($id, $me, $adm, &$ok) { $B = load('blokeringer'); foreach ($B as $i => $b) if (($b['id'] ?? '') === $id && ($b['bruger'] === $me || $adm)) { unset($B[$i]); $ok = true; } save('blokeringer', array_values($B)); });
    clear_public_cache(); flash($ok ? 'Blokeringen er fjernet.' : 'Kunne ikke fjerne blokeringen.', $ok ? 'ok' : 'err'); go('t=blok');
  }

  if ($a === 'svar') {
    $p = poll_answer((string)($_POST['f'] ?? ''), $me, (string)($_POST['s'] ?? ''), (string)($_POST['kommentar'] ?? ''));
    flash($p ? 'Tak for dit svar.' : 'Forespørgslen findes ikke længere.', $p ? 'ok' : 'err'); go('t=kom#j'.($p['gig'] ?? ''));
  }
  if ($a === 'logistik') {
    $gid = (string)($_POST['gig'] ?? ''); if ($gid === '') go();
    $r = ['transport' => in_array($_POST['transport'] ?? '', ['', 'kører', 'med'], true) ? $_POST['transport'] : '', 'pladser' => max(0, min(8, (int)($_POST['pladser'] ?? 0))),
          'med' => isset($MEDLEMMER[$_POST['med'] ?? '']) ? $_POST['med'] : '', 'udstyr' => trim(mb_substr((string)($_POST['udstyr'] ?? ''), 0, 500)), 'note' => trim(mb_substr((string)($_POST['note'] ?? ''), 0, 300)), 't' => date('c')];
    locked(function () use ($gid, $me, $r) { $L = load('logistik'); $L[$gid][$me] = $r; save('logistik', $L); });
    flash('Din logistik er gemt.'); go('t=kom#j'.$gid);
  }

  if (is_leader() && $a === 'lysjob') {
    $gid = (string)($_POST['gig'] ?? ''); $lys = max(30, min(100, (int)($_POST['lys'] ?? 100)));
    $roeg = in_array($_POST['roeg'] ?? '', ['Lille', 'HalvHal', 'Hal', 'Hånd', 'Ingen'], true) ? $_POST['roeg'] : 'Lille';
    $pause = in_array($_POST['pause'] ?? '', ['Blå', 'Varm', 'REPLIKA'], true) ? $_POST['pause'] : 'Blå';
    locked(function () use ($gid, $lys, $roeg, $pause) { $L = load('lysjob'); $L[$gid] = ['lys' => $lys, 'roeg' => $roeg, 'pause' => $pause]; save('lysjob', $L); });
    flash('Lys i rummet er gemt – hent lysprogrammet igen på den bærbare.'); go('t=kom#j'.$gid);
  }
  if (is_leader() && $a === 'saet') {
    $gid = (string)($_POST['gig'] ?? ''); $txt = trim(mb_substr((string)($_POST['saetliste'] ?? ''), 0, 8000));
    locked(function () use ($gid, $txt) { $S = load('saetlister'); if ($txt === '') unset($S[$gid]); else $S[$gid] = $txt; save('saetlister', $S); });
    flash('Sætlisten er gemt.'); go(skabelon_navn($gid) !== null ? 't=sange#sl-'.$gid : 't=kom#j'.$gid);
  }
  if (is_leader() && $a === 'skab_ny') {
    $navn = trim(mb_substr((string)($_POST['navn'] ?? ''), 0, 40)); $fra = (string)($_POST['fra'] ?? ''); $band = ($_POST['band'] ?? '') === 'Unplugged' ? 'Unplugged' : 'Partyband';
    $id = trim(preg_replace('/[^a-z0-9]+/', '-', strtr(mb_strtolower($navn), ['æ' => 'ae', 'ø' => 'oe', 'å' => 'aa'])), '-') ?: 'liste';
    if ($navn === '') { flash('Giv sætlisten et navn.', 'err'); go('t=sange'); }
    skabeloner(); $id = 'tpl-'.$id;
    locked(function () use (&$id, $navn, $fra, $band) { $T = load('skabeloner'); $ids = array_column($T, 'id'); $b = $id; $i = 2; while (in_array($id, $ids, true)) $id = $b.'-'.$i++;
      $T[] = ['id' => $id, 'navn' => $navn, 'band' => $band]; save('skabeloner', $T); $S = load('saetlister'); if ($fra !== '' && isset($S[$fra])) $S[$id] = $S[$fra]; save('saetlister', $S); });
    flash('Sætlisten "'.$navn.'" er oprettet.'); go('t=sange&band='.($band === 'Unplugged' ? 'U' : 'P').'#sl-'.$id);
  }
  if (is_leader() && $a === 'skab_omdoeb') {
    $id = (string)($_POST['id'] ?? ''); $navn = trim(mb_substr((string)($_POST['navn'] ?? ''), 0, 40)); $band = in_array($_POST['band'] ?? '', ['Partyband', 'Unplugged'], true) ? $_POST['band'] : null;
    if ($navn !== '') locked(function () use ($id, $navn, $band) { $T = load('skabeloner'); foreach ($T as &$t) if ($t['id'] === $id) { $t['navn'] = $navn; if ($band && $id !== 'standard') $t['band'] = $band; } unset($t); save('skabeloner', $T); });
    flash('Navnet er ændret.'); go('t=sange#sl-'.$id);
  }
  if (is_leader() && $a === 'skab_slet') {
    $id = (string)($_POST['id'] ?? '');
    if ($id !== 'standard') locked(function () use ($id) { save('skabeloner', array_values(array_filter(load('skabeloner'), fn($t) => $t['id'] !== $id))); $S = load('saetlister'); unset($S[$id]); save('saetlister', $S); });
    flash('Sætlisten er slettet.'); go('t=sange');
  }
  if (is_leader() && $a === 'sang_gem') {
    $id = (string)($_POST['id'] ?? ''); $r = [];
    foreach (['titel','kunstner','aar','toneart','tempo','note','gruppe','varighed','transp','tekst','band','akk'] as $k) $r[$k] = trim(mb_substr((string)($_POST[$k] ?? ''), 0, $k === 'tekst' ? 30000 : ($k === 'akk' ? 6000 : 200)));
    if (!in_array($r['gruppe'], ['Aktiv', 'Øves', 'Bobler', 'Gammel'], true)) $r['gruppe'] = 'Aktiv';
    if (!in_array($r['band'], ['Partyband', 'Unplugged', 'Begge'], true)) $r['band'] = 'Partyband';
    $r['kunde'] = !empty($_POST['kunde']) ? '1' : '0';
    $r['lyt'] = implode("\n", array_slice(array_filter(array_map('trim', preg_split('/\s+/', (string)($_POST['lyt'] ?? ''))), fn($u) => preg_match('#^https://[^\s<>"]+$#i', $u) && strlen($u) < 400), 0, 6));
    $L = []; foreach (['p' => RPM_LYS_PRESET, 't' => RPM_LYS_TAKT, 'r' => RPM_LYS_ROEG, 'm' => RPM_LYS_BEAMS] as $k => $ok) { $v = (string)($_POST['lys_'.$k] ?? ''); $L[$k] = in_array($v, $ok, true) ? $v : ''; }
    $L['f'] = trim(mb_substr((string)($_POST['lys_f'] ?? ''), 0, 60)); $L['x'] = trim(mb_substr((string)($_POST['lys_x'] ?? ''), 0, 200)); $ef = (string)($_POST['lys_efter'] ?? ''); $L['g'] = $ef === 'g' ? '1' : ''; $L['e'] = $ef === 'm' ? '1' : '';
    $L['v'] = ($_POST['lys_v'] ?? '') === '' ? '' : (string)min(75, max(0, (int)$_POST['lys_v']));
    $r['lys'] = array_filter($L, fn($v) => $v !== '') ? $L : '';
    $r['transp'] = (string)max(-11, min(11, (int)$r['transp'])); if ($r['varighed'] !== '' && !rpm_dur($r['varighed'])) $r['varighed'] = '';
    if ($r['titel'] === '') { flash('Sangen skal have en titel.', 'err'); go('sang='.urlencode($id ?: 'ny')); }
    locked(function () use ($id, $r, &$id2) { $S = load('sange'); $found = false;
      foreach ($S as $i => $s) if ($s['id'] === $id) { $S[$i] = array_merge($s, $r); $found = true; }
      if (!$found) $S[] = array_merge($r, ['id' => 's'.uid()]); save('sange', $S); });
    flash('Sangen er gemt.'); go('t=sange');
  }
  if (is_leader() && $a === 'vikar_ny') {
    $gid = (string)($_POST['gig'] ?? ''); $navn = trim(mb_substr((string)($_POST['navn'] ?? ''), 0, 60));
    [$items] = all_items(); $g = null; foreach ($items as $x) if ($x['id'] === $gid) $g = $x;
    if (!$g) go();
    $t = bin2hex(random_bytes(16));
    locked(function () use ($gid, $navn, $t, $g, $me) { $V = array_values(array_filter(load('vikarer'), fn($v) => $v['udloeb'] >= date('Y-m-d')));
      $V[] = ['token' => $t, 'gig' => $gid, 'navn' => $navn, 'udloeb' => date('Y-m-d', strtotime(($g['slut'] ?? '') ?: $g['dato']) + 86400), 'af' => $me, 'lavet' => date('c')]; save('vikarer', $V); });
    flash('Vikar-linket er oprettet. Kopiér det under "Vikar" på jobbet og send det til '.($navn ?: 'vikaren').'.'); go('t=kom#j'.$gid);
  }
  if (is_leader() && $a === 'vikar_slet') {
    $t = (string)($_POST['token'] ?? ''); $gid = '';
    locked(function () use ($t, &$gid) { $V = load('vikarer'); foreach ($V as $v) if ($v['token'] === $t) $gid = $v['gig']; save('vikarer', array_values(array_filter($V, fn($v) => $v['token'] !== $t))); });
    flash('Vikar-linket er lukket.'); go('t=kom#j'.$gid);
  }
  if (is_leader() && $a === 'kontakt_gem') {
    $id = (string)($_POST['id'] ?? ''); $r = [];
    foreach (['navn','firma','rolle','tlf','email','adresse','note'] as $k) $r[$k] = trim(mb_substr((string)($_POST[$k] ?? ''), 0, $k === 'note' ? 1000 : 200));
    if ($r['email'] !== '' && !filter_var($r['email'], FILTER_VALIDATE_EMAIL)) $r['email'] = '';
    if ($r['navn'] === '' && $r['firma'] === '') { flash('Skriv et navn eller firma.', 'err'); go('t=kontakter'); }
    locked(function () use ($id, $r) { $K = load('kontakter'); $f = false;
      foreach ($K as $i => $k) if ($k['id'] === $id) { $K[$i] = array_merge($k, $r); $f = true; }
      if (!$f) $K[] = array_merge($r, ['id' => 'k'.uid()]); save('kontakter', $K); });
    flash('Kontakten er gemt.'); go('t=kontakter');
  }
  if (is_leader() && $a === 'kontakt_slet') {
    $id = (string)($_POST['id'] ?? '');
    locked(function () use ($id) { save('kontakter', array_values(array_filter(load('kontakter'), fn($k) => $k['id'] !== $id))); });
    flash('Kontakten er slettet.'); go('t=kontakter');
  }
  if (is_admin() && $a === 'sang_slet') {
    $id = (string)($_POST['id'] ?? '');
    locked(function () use ($id) { save('sange', array_values(array_filter(load('sange'), fn($s) => $s['id'] !== $id))); });
    flash('Sangen er slettet.'); go('t=sange');
  }

  if (!is_admin()) { flash('Kun administrator kan ændre spillejob.', 'err'); go(); }

  if ($a === 'gem_job') {
    $F = ['dato','slut','tid','moedetid','titel','type','sted','adresse','by','kontakt','telefon','email','honorar','betaling','program','noter','oensker','reference','eventzonen','status'];
    $r = []; foreach ($F as $k) $r[$k] = trim(mb_substr((string)($_POST[$k] ?? ''), 0, 4000));
    if (!valid_date($r['dato'])) { flash('Dato mangler.', 'err'); go('ret='.urlencode((string)($_POST['id'] ?? 'ny'))); }
    if ($r['slut'] !== '' && (!valid_date($r['slut']) || $r['slut'] < $r['dato'])) $r['slut'] = '';
    if (!in_array($r['type'], ['Partyband','Unplugged','Hele aftenen','Andet'], true)) $r['type'] = 'Partyband';
    if (!in_array($r['status'], ['Bekræftet','Forespørgsel','Aflyst'], true)) $r['status'] = 'Bekræftet';
    $r['uids'] = array_values(array_filter(array_map('trim', explode("\n", (string)($_POST['uids'] ?? '')))));
    $id = (string)($_POST['id'] ?? ''); $old = null; $new = null;
    locked(function () use ($r, $id, $me, &$old, &$new) {
      $J = load('spillejob');
      foreach ($J as $i => $j) if (($j['id'] ?? '') === $id) { $old = $j; $J[$i] = array_merge($j, $r, ['id' => $id, 'rettet' => date('c'), 'rettet_af' => $me]); $new = $J[$i]; }
      if (!$new) { $new = array_merge($r, ['id' => uid(), 'kilde' => 'Medlemsside', 'oprettet' => date('c'), 'rettet_af' => $me]); $J[] = $new; }
      save('spillejob', $J); });
    // flyt logistik/sætliste fra kalender-id til det nye id
    $from = (string)($_POST['fra_id'] ?? '');
    if ($from !== '' && $from !== $new['id']) locked(function () use ($from, $new) {
      foreach (['logistik', 'saetlister'] as $n) { $X = load($n); if (isset($X[$from]) && !isset($X[$new['id']])) { $X[$new['id']] = $X[$from]; unset($X[$from]); save($n, $X); } } });
    if ($new['status'] !== 'Forespørgsel') { $p = poll_for_gig($new['id']); if ($p) locked(function () use ($p) { $F = load('foresp'); foreach ($F as &$o) if ($o['id'] === $p['id']) $o['lukket'] = date('c'); unset($o); save('foresp', $F); }); }
    $msg = 'Spillejobbet er gemt.';
    if (!empty($_POST['send_foresp']) && $new['status'] === 'Forespørgsel') { poll_create($new, $me); $msg .= ' "Kan du?" er sendt til '.implode(', ', array_map('fornavn', members_for($new['type']))).'.'; }
    if (!empty($_POST['besked'])) {
      $keys = ['dato','slut','tid','moedetid','sted','adresse','program','status','type'];
      $changed = []; foreach ($keys as $k) if (($old[$k] ?? '') !== ($new[$k] ?? '')) $changed[] = $k;
      $link = $SITE_URL.'/medlemmer/?t=kom#j'.$new['id'];
      if ($new['status'] === 'Bekræftet' && (!$old || ($old['status'] ?? '') !== 'Bekræftet')) { notify_members(members_for($new['type']), '✅ Nyt spillejob', dk($new['dato'], false).' · '.job_title($new), $link, 'Nyt spillejob: '.dk($new['dato'], false).' – '.job_title($new), "Nyt bekræftet spillejob:\n\n".job_summary($new)."\n$link\n\nREPLIKA Backstage"); $msg .= ' Bandet har fået besked.'; }
      elseif ($new['status'] === 'Aflyst' && ($old['status'] ?? '') !== 'Aflyst') { notify_members(members_for($new['type']), '❌ Aflyst', dk($new['dato'], false).' · '.job_title($new), $link, 'Aflyst: '.dk($new['dato'], false).' – '.job_title($new), "Dette spillejob er aflyst:\n\n".job_summary($new)."\nREPLIKA Backstage"); $msg .= ' Bandet har fået besked.'; }
      elseif ($old && $new['status'] === 'Bekræftet' && $changed) { notify_members(members_for($new['type']), '✏️ Ændring i spillejob', dk($new['dato'], false).' · '.job_title($new).' ('.implode(', ', $changed).')', $link, 'Ændring: '.dk($new['dato'], false).' – '.job_title($new), "Der er ændret i et spillejob (".implode(', ', $changed)."):\n\n".job_summary($new)."\n$link\n\nREPLIKA Backstage"); $msg .= ' Bandet har fået besked om ændringen.'; }
    }
    clear_public_cache(); flash($msg); go('t='.($new['dato'] >= $TODAY ? 'kom' : 'tid').'#j'.$new['id']);
  }
  if ($a === 'send_foresp') {
    $gid = (string)($_POST['gig'] ?? ''); $gig = null; foreach (load('spillejob') as $j) if ($j['id'] === $gid) $gig = $j;
    if ($gig) { poll_create($gig, $me); flash('"Kan du?" er sendt til '.implode(', ', array_map('fornavn', members_for($gig['type']))).'. De får en påmindelse hver 24. time, til de har svaret.'); }
    go('t=kom#j'.$gid);
  }
  if ($a === 'slet_job') {
    $id = (string)($_POST['id'] ?? '');
    locked(function () use ($id) { save('spillejob', array_values(array_filter(load('spillejob'), fn($j) => ($j['id'] ?? '') !== $id))); });
    clear_public_cache(); flash('Spillejobbet er slettet fra medlemssiden (kalenderen er uændret).'); go();
  }
  if ($a === 'import') {
    $in = json_decode((string)($_POST['json'] ?? ''), true);
    if (!is_array($in)) { flash('Import: ugyldig JSON.', 'err'); go('t=admin'); }
    if (isset($in['dato'])) $in = [$in];
    $n = 0; $u = 0;
    locked(function () use ($in, &$n, &$u, $me) {
      $J = load('spillejob');
      foreach ($in as $r) {
        if (!is_array($r) || !valid_date($r['dato'] ?? '')) continue;
        $r = array_map(fn($v) => is_array($v) ? $v : trim((string)$v), $r); $match = null;
        foreach ($J as $i => $j) {
          if (!empty($r['eventzonen']) && ($j['eventzonen'] ?? '') === $r['eventzonen']) { $match = $i; break; }
          if (empty($r['eventzonen']) && ($j['dato'] ?? '') === $r['dato'] && mb_strtolower($j['titel'] ?? '') === mb_strtolower($r['titel'] ?? '')) { $match = $i; break; }
        }
        if ($match === null) { $J[] = array_merge(['status' => 'Bekræftet'], $r, ['id' => uid(), 'oprettet' => date('c'), 'rettet_af' => $me.' (import)']); $n++; }
        else { foreach ($r as $k => $v) if ($v !== '' && $v !== []) $J[$match][$k] = $v; $J[$match]['rettet'] = date('c'); $u++; }
      }
      save('spillejob', $J); });
    clear_public_cache(); flash("Import: $n nye og $u opdaterede spillejob."); go('t=admin');
  }
  if ($a === 'google_url') {
    $u = trim((string)($_POST['url'] ?? '')); if ($u !== '' && !preg_match('#^https://#', $u)) { flash('Linket skal starte med https://', 'err'); go('t=admin#google'); }
    locked(function () use ($u) { $S = load('indstillinger'); $S['google_review_url'] = $u; $S['google_auto'] = !empty($_POST['auto']); save('indstillinger', $S); });
    flash('Google-indstillingerne er gemt.'); go('t=admin#google');
  }
  if ($a === 'google_bed') {
    $gid = (string)($_POST['gig'] ?? ''); $url = indst()['google_review_url'] ?? '';
    $j = null; foreach (load('spillejob') as $x) if ($x['id'] === $gid) $j = $x;
    if (!$j || $url === '' || empty($j['email'])) { flash('Mailen kunne ikke sendes (mangler link eller e-mail).', 'err'); go('t=admin#google'); }
    [$subj, $body] = google_bed_mail($j, $url, eventzonen_anmeldelse($j));
    $ok = rpm_mail((string)$j['email'], $subj, $body, $MAIL_FROM, $MAIL_ADMIN);
    if ($ok) locked(function () use ($gid) { $J = load('spillejob'); foreach ($J as &$x) if ($x['id'] === $gid) $x['google_bedt'] = date('c'); unset($x); save('spillejob', $J); });
    flash($ok ? 'Mailen er sendt til '.$j['email'].'.' : 'Mailen kunne ikke sendes.', $ok ? 'ok' : 'err'); go('t=admin#google');
  }
  if ($a === 'roegniv' && is_admin()) {
    $nv = []; foreach (range(1, 5) as $n) $nv[$n] = [max(0, min(100, (int)($_POST['p'][$n] ?? 0))), max(1, min(60, (int)($_POST['o'][$n] ?? 1))), max(5, min(600, (int)($_POST['h'][$n] ?? 60)))];
    $ek = []; foreach (['Middel', 'Meget'] as $k) $ek[$k] = [max(0, min(100, (int)($_POST['ep'][$k] ?? 0))), max(1, min(60, (int)($_POST['eo'][$k] ?? 1))), max(5, min(600, (int)($_POST['eh'][$k] ?? 30)))];
    locked(function () use ($nv, $ek) { $L = load('lysopsaetning'); $L['niv'] = $nv; $L['eks'] = $ek; save('lysopsaetning', $L); });
    flash('Røg-niveauerne er gemt – hent lysprogrammet igen på den bærbare (start "REPLIKA lys").'); go('t=admin#roegniv');
  }
  if ($a === 'sidelys' && is_admin()) {
    $sd = ['parV' => ($_POST['parV'] ?? '') === '12' ? '12' : '34', 'parH' => ($_POST['parH'] ?? '') === '34' ? '34' : '12', 'bar' => max(1, min(100, (int)($_POST['bar'] ?? 5))), 'sv' => max(0, min(100, (int)($_POST['sv'] ?? 16))), 'sf' => max(0, min(100, (int)($_POST['sf'] ?? 55)))];
    locked(function () use ($sd) { $L = load('lysopsaetning'); $L['side'] = $sd; save('lysopsaetning', $L); });
    flash('Sidelyset er gemt – hent lysprogrammet igen på den bærbare (start "REPLIKA lys").'); go('t=admin#sidelys');
  }
  if ($a === 'lysbox' && is_admin()) {
    $b = []; foreach (['pv', 'ph', 'to', 'tn'] as $k) $b[$k] = max(0, min(255, (int)($_POST[$k] ?? 0))); foreach (['vo', 'vn', 'la', 'lb'] as $k) if (($_POST[$k] ?? '') !== '') $b[$k] = max(0, min(255, (int)$_POST[$k]));
    locked(function () use ($b) { $L = load('lysopsaetning'); $L['box'] = $b; save('lysopsaetning', $L); });
    flash('Bevægelsesområdet er gemt – hent lysprogrammet igen på den bærbare (start "REPLIKA lys").'); go('t=admin#lysbox');
  }
  if ($a === 'adresser' && is_admin()) {
    locked(function () use ($MEDLEMMER) { $U = load('brugere'); foreach ((array)($_POST['adr'] ?? []) as $u => $v) if (isset($MEDLEMMER[$u])) $U[$u]['adresse'] = mb_substr(trim((string)$v), 0, 150); save('brugere', $U); });
    flash('Hjemmeadresserne er gemt.'); go('t=admin#adresser');
  }
  if ($a === 'ny_invitation') {
    $u = (string)($_POST['u'] ?? ''); if (!isset($MEDLEMMER[$u])) go('t=admin');
    $code = strtoupper(substr(bin2hex(random_bytes(2)), 0, 4).'-'.substr(bin2hex(random_bytes(2)), 0, 4));
    locked(function () use ($u, $code) { $U = load('brugere'); $U[$u] = ['invitation' => $code, 'email' => $U[$u]['email'] ?? '', 'nulstillet' => date('c')]; save('brugere', $U); });
    flash('Ny invitationskode til '.navn($u).': '.$code.' – send den til vedkommende. Den gamle adgangskode virker ikke længere.'); go('t=admin');
  }
  go();
}

/* ---------- visning ---------- */
$me = me();
$flash = $_SESSION['flash'] ?? null; unset($_SESSION['flash']);
function nl(string $s): string { return nl2br(h($s)); }
function tel(string $s): string { $n = preg_replace('/[^\d+]/', '', $s); return $n ? '<a href="tel:'.h($n).'">'.h($s).'</a>' : h($s); }
function maps(string $a): string { return '<a href="https://www.google.com/maps/search/?api=1&query='.rawurlencode($a).'" target="_blank" rel="noopener">'.h($a).'</a>'; }
function kr(string $s): float { $s = str_replace(['.', ' '], '', $s); return preg_match('/(\d+(?:,\d+)?)/', $s, $m) ? (float)str_replace(',', '.', $m[1]) : 0.0; }
function csrf_field(): string { return '<input type="hidden" name="csrf" value="'.h($_SESSION['csrf']).'">'; }
function by_of(string $adr): string { return preg_match('/\b\d{4}\s+([A-ZÆØÅa-zæøå][\wæøåÆØÅ .-]+)/u', $adr, $m) ? trim($m[1]) : ''; }

if (!$me): $akt = isset($_GET['aktiver']); ?><!doctype html>
<html lang="da"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>REPLIKA Backstage</title><meta name="apple-mobile-web-app-title" content="Backstage"><link rel="manifest" href="manifest.webmanifest"><meta name="apple-mobile-web-app-capable" content="yes"><meta name="mobile-web-app-capable" content="yes"><link rel="apple-touch-icon" href="ikon-180.png"><link rel="icon" href="ikon-180.png"><?php require __DIR__.'/style.php'; ?></head><body>
<div class="wrap"><div class="login">
  <img src="logo-neon.png" alt="REPLIKA">
  <?php if ($flash): ?><div class="msg <?= h($flash[1]) ?>"><?= h($flash[0]) ?></div><?php endif; ?>
  <div class="card">
  <?php if (!$akt): ?>
    <h2>REPLIKA Backstage</h2><p class="muted small" style="margin-top:-6px">Kun for bandet</p>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="a" value="login">
      <label>Hvem er du?</label><select name="u" required><option value="">Vælg dit navn</option><?php foreach ($MEDLEMMER as $k => $m): ?><option value="<?= h($k) ?>"><?= h($m['navn']) ?></option><?php endforeach; ?></select>
      <label>Adgangskode</label><input type="password" name="p" autocomplete="current-password" required>
      <p><button class="btn" style="width:100%">Log ind</button></p>
    </form>
    <p class="muted small">Første gang? <a href="?aktiver">Aktivér din adgang med din invitationskode</a>.</p>
  <?php else: ?>
    <h2>Aktivér din adgang</h2>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="a" value="aktiver">
      <label>Hvem er du?</label><select name="u" required><option value="">Vælg dit navn</option><?php foreach ($MEDLEMMER as $k => $m): ?><option value="<?= h($k) ?>"><?= h($m['navn']) ?></option><?php endforeach; ?></select>
      <label>Invitationskode (fra Kim)</label><input name="kode" autocomplete="one-time-code" required>
      <label>Din e-mail (til forespørgsler og påmindelser)</label><input type="email" name="email" autocomplete="email" required>
      <label>Vælg din adgangskode (mindst 8 tegn)</label><input type="password" name="p1" autocomplete="new-password" required>
      <label>Gentag adgangskoden</label><input type="password" name="p2" autocomplete="new-password" required>
      <p><button class="btn" style="width:100%">Aktivér og log ind</button></p>
    </form>
    <p class="muted small"><a href="./">Tilbage til log ind</a></p>
  <?php endif; ?>
  </div>
</div></div><script>if('serviceWorker' in navigator) navigator.serviceWorker.getRegistration().then(r=>{ if(r&&r.active) r.active.postMessage({clear:true}); });</script></body></html>
<?php exit; endif;

[$items, $errs] = all_items();
$blocks = load('blokeringer'); usort($blocks, fn($a, $b) => strcmp($a['fra'], $b['fra']));
$activeBlocks = array_values(array_filter($blocks, fn($b) => $b['til'] >= $TODAY));
$polls = []; foreach (load('foresp') as $p) if (empty($p['lukket'])) $polls[$p['gig']] = $p;
$LOG = load('logistik'); $SAET = load('saetlister'); $SANGE = load('sange');
$tab = $_GET['t'] ?? 'kom'; $ret = $_GET['ret'] ?? null; $sang = $_GET['sang'] ?? null;
$up = array_values(array_filter($items, fn($i) => (($i['slut'] ?? '') ?: $i['dato']) >= $TODAY && ($i['status'] ?? '') !== 'Aflyst'));
$aflyst = array_values(array_filter($items, fn($i) => ($i['status'] ?? '') === 'Aflyst'));
$past = array_values(array_filter($items, fn($i) => (($i['slut'] ?? '') ?: $i['dato']) < $TODAY && ($i['type'] ?? '') !== 'Andet' && ($i['status'] ?? '') === 'Bekræftet'));
usort($up, fn($a, $b) => strcmp($a['dato'].($a['tid'] ?? ''), $b['dato'].($b['tid'] ?? '')));
usort($past, fn($a, $b) => strcmp($b['dato'], $a['dato']));
$openForMe = array_filter($polls, fn($p) => isset($p['svar'][$me]) && ($p['svar'][$me]['svar'] ?? null) === null);

function setlist_songs(string $txt): array {   // returnerer [['saet'=>'…'] | ['sang'=>array|null,'titel'=>…]]
  global $SANGE; $out = [];
  $idx = []; foreach ($SANGE as $s) $idx[mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', '', $s['titel']))] = $s;
  foreach (preg_split('/\r?\n/', $txt) as $l) { $l = trim($l); if ($l === '') continue;
    if (preg_match('/^-{2,}\s*(.*?)\s*-*$/u', $l, $m)) { $out[] = ['saet' => $m[1] ?: 'Pause']; continue; }
    $k = mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', '', preg_replace('/\s+[–-]\s+.*$/u', '', $l)));
    $out[] = ['titel' => $l, 'sang' => $idx[$k] ?? null]; }
  return $out;
}
function job_card(array $j, bool $upcoming): string {
  global $me, $MEDLEMMER, $activeBlocks, $polls, $LOG, $SAET;
  $id = $j['id']; $t = strtotime($j['dato']); $type = $j['type'] ?? 'Partyband'; $tc = $type === 'Hele aftenen' ? 'Hele' : $type; $st = $j['status'] ?? 'Bekræftet';
  $s = '<div class="card job" id="j'.h($id).'" data-type="'.h($type).'" data-q="'.h(mb_strtolower(implode(' ', [$j['titel'] ?? '', $j['sted'] ?? '', $j['adresse'] ?? '', $j['kontakt'] ?? '', $j['noter'] ?? '', $j['reference'] ?? '']))).'">';
  $s .= '<div class="dt"><span>'.h(['søn','man','tir','ons','tor','fre','lør'][(int)date('w', $t)]).'</span><b>'.date('j', $t).'</b><span>'.h(['jan','feb','mar','apr','maj','jun','jul','aug','sep','okt','nov','dec'][(int)date('n', $t) - 1]).' '.date('y', $t).'</span></div><div>';
  $s .= '<h3><span class="tag t-'.h($tc).'">'.h($type).'</span>'.($st !== 'Bekræftet' ? '<span class="tag t-'.($st === 'Aflyst' ? 'Andet' : 'Q').'">'.h($st).'</span>' : '').h(job_title($j)).'</h3>';
  $m = [h(dk($j['dato'])).(!empty($j['slut']) && $j['slut'] !== $j['dato'] ? ' – '.h(dk($j['slut'], false)) : '')];
  if (!empty($j['tid'])) $m[] = 'kl. '.h($j['tid']).(!empty($j['sluttid']) ? '–'.h($j['sluttid']) : '');
  if (!empty($j['moedetid'])) $m[] = '<b>mødetid '.h($j['moedetid']).'</b>';
  $s .= '<div class="meta">'.implode(' · ', $m).'</div>';
  if (job_place($j) !== '') $s .= '<div class="meta">📍 '.maps(job_place($j)).'</div>';
  if (!$upcoming && $type !== 'Andet' && $st === 'Bekræftet') $s .= '<div class="meta"><a href="?t=rk&aar='.h(substr($j['dato'], 0, 4)).'#r'.h($id).'">💰 Honorar, udgifter og kørsel</a></div>';
  if ($upcoming && $type !== 'Andet' && $st !== 'Aflyst') {
    $bl = array_values(array_filter($activeBlocks, fn($b) => $b['fra'] <= (($j['slut'] ?? '') ?: $j['dato']) && $b['til'] >= $j['dato']));
    if ($type === 'Unplugged') $bl = array_filter($bl, fn($b) => !empty($b['unplugged']));
    if ($bl) $s .= '<div class="warn">⚠️ Blokeret af: '.implode(', ', array_map(fn($b) => h(navn($b['bruger'])).' ('.(!empty($b['privat']) ? 'privat' : h($b['grund'])).')', $bl)).'</div>';
  }
  // forespørgsel
  if (isset($polls[$id])) { $p = $polls[$id]; $c = poll_counts($p);
    $s .= '<div class="poll"><b>Kan du?</b> <span class="muted">'.$c['ja'].' kan · '.$c['nej'].' kan ikke · '.$c['mangler'].' mangler svar</span><div class="chips">';
    foreach ($p['svar'] as $u => $x) $s .= '<span class="pc '.($x['svar'] ?? 'q').'" title="'.h($x['kommentar'] ?? '').'">'.($x['svar'] === 'ja' ? '✓' : ($x['svar'] === 'nej' ? '✗' : '?')).' '.h(fornavn($u)).(!empty($x['kommentar']) && $x['svar'] === 'nej' ? ' <small>('.h($x['kommentar']).')</small>' : '').'</span>';
    $s .= '</div>';
    if (isset($p['svar'][$me])) {
      $mine = $p['svar'][$me]['svar'] ?? null;
      $s .= '<form method="post" class="row" style="margin-top:8px">'.csrf_field().'<input type="hidden" name="a" value="svar"><input type="hidden" name="f" value="'.h($p['id']).'">'
        .'<input name="kommentar" placeholder="Evt. kommentar" style="flex:1;min-width:140px" value="'.h($p['svar'][$me]['kommentar'] ?? '').'">'
        .'<button class="btn sm'.($mine === 'ja' ? '' : ' sec').'" name="s" value="ja">✓ Jeg kan</button><button class="btn sm'.($mine === 'nej' ? ' red' : ' sec').'" name="s" value="nej">✗ Kan ikke</button></form>';
    }
    $s .= '</div>';
  } elseif (is_admin() && $upcoming && $st === 'Forespørgsel' && empty($j['fra_kalender'])) {
    $s .= '<form method="post" class="poll">'.csrf_field().'<input type="hidden" name="a" value="send_foresp"><input type="hidden" name="gig" value="'.h($id).'"><button class="btn sm">Send "Kan du?" til '.h(implode(', ', array_map('fornavn', members_for($type)))).'</button></form>';
  }
  // detaljer
  $F = ['program' => 'Program og tider', 'kontakt' => 'Kontaktperson', 'telefon' => 'Telefon', 'email' => 'E-mail', 'honorar' => 'Honorar', 'betaling' => 'Betaling', 'oensker' => 'Ønskesange', 'reference' => 'Kender os fra', 'noter' => 'Noter', 'eventzonen' => 'Eventzonen'];
  $dl = '';
  foreach ($F as $k => $lbl) { $v = trim((string)($j[$k] ?? '')); if ($v === '') continue;
    $dl .= '<dt>'.h($lbl).'</dt><dd>'.($k === 'telefon' ? tel($v) : ($k === 'email' ? '<a href="mailto:'.h($v).'">'.h($v).'</a>' : nl($v))).'</dd>'; }
  foreach (($j['ekstra'] ?? []) as $e) $dl .= '<dt>'.h($e['titel']).'</dt><dd>'.h(dk($e['dato'], false)).($e['tid'] ? ' kl. '.h($e['tid']) : '').($e['adresse'] ? ', '.h($e['adresse']) : '').'</dd>';
  foreach (($j['kalender'] ?? []) as $e) if (($e['titel'] ?? '') !== ($j['titel'] ?? '') || ($e['beskrivelse'] ?? '') !== ($j['noter'] ?? '')) $dl .= '<dt>'.h($e['kilde']).'-kalender</dt><dd>'.h($e['titel']).($e['beskrivelse'] ? '<br><span class="muted">'.nl($e['beskrivelse']).'</span>' : '').'</dd>';
  $dl .= '<dt>Kilde</dt><dd class="muted">'.h(implode(', ', $j['kilder'] ?? [])).'</dd>';
  $s .= '<details><summary>Alle oplysninger</summary><dl>'.$dl.'</dl>'.(is_admin() ? '<p class="row"><a class="btn sm sec" href="?ret='.h($id).'">Ret oplysninger</a><a class="btn sm sec" href="kontrakt.php?id='.h(rawurlencode($id)).'">📄 Kontrakt</a></p>' : '').'</details>';
  if ($upcoming && $type !== 'Andet' && $st !== 'Aflyst') {
    // sætliste
    $sl = $SAET[$id] ?? ''; $n = count(array_filter(setlist_songs($sl), fn($x) => isset($x['titel'])));
    $s .= '<details><summary>Sætliste '.($n ? "($n sange)" : '(standard)').'</summary><p class="row"><a class="btn sm" href="scene.php?liste='.h($id).'">▶ Åbn på scenen</a></p>';
    if (is_leader()) $s .= '<form method="post">'.csrf_field().'<input type="hidden" name="a" value="saet"><input type="hidden" name="gig" value="'.h($id).'"><textarea name="saetliste" rows="8" list="sangliste" placeholder="Én sang pr. linje. Skriv --- 2. sæt --- for en pause. Tom = standardsætlisten.">'.h($sl).'</textarea><p class="row"><button class="btn sm">Gem sætliste</button>'.(!empty($j['oensker']) ? '<button type="button" class="btn sm sec" onclick="const t=this.form.saetliste;t.value+=\'\n\'+'.h(json_encode((string)$j['oensker'], JSON_UNESCAPED_UNICODE)).';t._r&&t._r()">Indsæt ønskesange</button>' : '').'<select class="sm" data-tpl><option value="">Hent sætliste …</option>'.implode('', array_map(fn($t) => '<option value="'.h($t['id']).'">'.h($t['navn']).'</option>', skabeloner())).'</select><a class="btn sm sec" href="print.php?liste='.h(urlencode($id)).'" target="_blank">📄 PDF</a></p></form>';
    elseif ($sl !== '') $s .= '<ol class="sl">'.implode('', array_map(fn($x) => isset($x['saet']) ? '<li class="brk">'.h($x['saet']).'</li>' : '<li>'.h($x['titel']).(!empty($x['sang']) ? ' <span class="lytrow">'.rpm_lyt_html($x['sang']).'</span>' : '').'</li>', setlist_songs($sl))).'</ol>';
    $s .= '</details>';
    // lys i rummet
    $LJ = load('lysjob')[$id] ?? []; $lv = (int)($LJ['lys'] ?? 100); $rg = (string)($LJ['roeg'] ?? 'Lille'); if (!in_array($rg, ['Lille', 'HalvHal', 'Hal', 'Hånd', 'Ingen'], true)) $rg = 'Lille'; $pf = (string)($LJ['pause'] ?? 'Blå');
    $RUM = ['Lille' => 'Mindre festlokale (røg 2)', 'HalvHal' => 'Halv idrætshal (røg 3)', 'Hal' => 'Idrætshal (røg 4)', 'Hånd' => 'Røg i hånden', 'Ingen' => 'Ingen røg'];
    $s .= '<details><summary>💡 Lys og røg i rummet <span class="muted small">('.h($RUM[$rg]).' · LED-barer '.$lv.' % · pause '.h(mb_strtolower($pf)).')</span></summary><p class="muted small">Rummet sætter røgens grundniveau, som kører hele aftenen – sange med Middel/Meget røg giver ekstra. Undervejs kan niveauet skrues op og ned i QLC+ (Røg 0–5) eller fra Onstage. Lysstyrken her dæmper kun LED-barerne (aldrig over 75 % af deres fulde styrke); moving heads kører altid fuld styrke.</p>';
    if (is_leader()) { $s .= '<form method="post" class="row">'.csrf_field().'<input type="hidden" name="a" value="lysjob"><input type="hidden" name="gig" value="'.h($id).'"><label>LED-barer <select name="lys">';
      foreach ([100 => 'Normal (100 %)', 85 => 'Lidt dæmpet (85 %)', 70 => 'Dæmpet (70 %)', 50 => 'Meget dæmpet (50 %)'] as $v => $l2) $s .= '<option value="'.$v.'"'.($lv === $v ? ' selected' : '').'>'.$l2.'</option>';
      $s .= '</select></label><label>Rum / røg <select name="roeg">'; foreach ($RUM as $v => $l2) $s .= '<option value="'.$v.'"'.($rg === $v ? ' selected' : '').'>'.$l2.'</option>';
      $s .= '</select></label><label>Pauselys <select name="pause">'; foreach (['Blå' => 'Blå (roligt)', 'Varm' => 'Varm (hyggeligt)', 'REPLIKA' => 'REPLIKA-farver'] as $v => $l2) $s .= '<option value="'.$v.'"'.($pf === $v ? ' selected' : '').'>'.$l2.'</option>';
      $s .= '</select></label><button class="btn sm">Gem</button></form>'; }
    $s .= '<p class="row"><a class="btn sm sec" href="lysprogram.php?job='.h(rawurlencode((string)$id)).'">⬇ Hent lysprogram til QLC+</a></p><p class="muted small">Lysprogrammet bruger jobbets sætliste, lyset pr. sang og indstillingerne her. Åbnes med "REPLIKA lys"-genvejen på den bærbare.</p></details>';
    // vikar
    if (is_leader()) { global $SITE_URL; $VK = array_filter(load('vikarer'), fn($v) => $v['gig'] === $id && $v['udloeb'] >= date('Y-m-d'));
      $s .= '<details><summary>👤 Vikar'.($VK ? ' ('.count($VK).')' : '').'</summary><p class="muted small">Giv en vikar adgang til netop dette job: tider, adresse, sætliste med tekster og links til de originale numre. Linket virker til dagen efter jobbet og kræver intet login.</p>';
      foreach ($VK as $v) { $u = $SITE_URL.'/medlemmer/vikar.php?t='.$v['token'];
        $s .= '<div class="row small" style="align-items:center;flex-wrap:wrap;gap:6px;margin:6px 0"><b>'.h($v['navn'] ?: 'Vikar').'</b><input readonly value="'.h($u).'" onclick="this.select()" style="flex:1;min-width:200px"><button type="button" class="btn sm sec" onclick="navigator.clipboard&&navigator.clipboard.writeText(\''.h($u).'\');this.textContent=\'Kopieret ✓\'">Kopiér</button>'
          .'<form method="post" onsubmit="return confirm(\'Luk linket?\')">'.csrf_field().'<input type="hidden" name="a" value="vikar_slet"><input type="hidden" name="token" value="'.h($v['token']).'"><button class="btn sm sec">Luk</button></form></div>'; }
      $s .= '<form method="post" class="row">'.csrf_field().'<input type="hidden" name="a" value="vikar_ny"><input type="hidden" name="gig" value="'.h($id).'"><input name="navn" placeholder="Vikarens navn, fx Jens (bas)" style="flex:1"><button class="btn sm">+ Lav vikar-link</button></form></details>'; }
    // logistik
    $L = $LOG[$id] ?? []; $who = members_for($type); $rows = '';
    foreach ($who as $u) { $x = $L[$u] ?? null;
      $tr = !$x || $x['transport'] === '' ? '<span class="muted">–</span>' : ($x['transport'] === 'kører' ? '🚗 Kører'.($x['pladser'] ? ' (+'.(int)$x['pladser'].' pladser)' : '') : '👋 Med '.h(fornavn($x['med'] ?: '')));
      $rows .= '<tr><td>'.h(fornavn($u)).'</td><td>'.$tr.'</td><td>'.h($x['udstyr'] ?? '').(($x['note'] ?? '') !== '' ? ' <span class="muted">· '.h($x['note']).'</span>' : '').'</td></tr>'; }
    $mine = $L[$me] ?? ['transport' => '', 'pladser' => 0, 'med' => '', 'udstyr' => '', 'note' => ''];
    $opts = ''; foreach ($who as $u) if ($u !== $me) $opts .= '<option value="'.h($u).'"'.($mine['med'] === $u ? ' selected' : '').'>'.h(fornavn($u)).'</option>';
    $s .= '<details><summary>Logistik og samkørsel</summary><table class="lg"><tr><th>Hvem</th><th>Transport</th><th>Tager med</th></tr>'.$rows.'</table>';
    if (in_array($me, $who, true)) $s .= '<form method="post" class="lgf">'.csrf_field().'<input type="hidden" name="a" value="logistik"><input type="hidden" name="gig" value="'.h($id).'">'
      .'<div class="grid3"><div><label>Transport</label><select name="transport"><option value="">Ikke afklaret</option><option value="kører"'.($mine['transport'] === 'kører' ? ' selected' : '').'>Jeg kører</option><option value="med"'.($mine['transport'] === 'med' ? ' selected' : '').'>Jeg kører med …</option></select></div>'
      .'<div><label>Ledige pladser</label><input type="number" name="pladser" min="0" max="8" value="'.(int)$mine['pladser'].'"></div><div><label>Kører med</label><select name="med"><option value=""></option>'.$opts.'</select></div></div>'
      .'<label>Jeg tager med (udstyr)</label><input name="udstyr" value="'.h($mine['udstyr']).'" placeholder="fx PA-højttalere, lys, kabler"><label>Note</label><input name="note" value="'.h($mine['note']).'"><p><button class="btn sm">Gem</button></p></form>';
    $s .= '</details>';
  }
  return $s.'</div></div>';
}
$nUp = count(array_filter($up, fn($i) => $i['type'] !== 'Andet'));
?><!doctype html>
<html lang="da"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="robots" content="noindex,nofollow">
<meta name="apple-mobile-web-app-capable" content="yes"><meta name="theme-color" content="#0b0a10"><title>REPLIKA Backstage</title><meta name="apple-mobile-web-app-title" content="Backstage"><link rel="manifest" href="manifest.webmanifest"><meta name="apple-mobile-web-app-capable" content="yes"><meta name="mobile-web-app-capable" content="yes"><link rel="apple-touch-icon" href="ikon-180.png"><link rel="icon" href="ikon-180.png"><?php require __DIR__.'/style.php'; ?></head><body>
<header><div class="hin"><a href="./" style="display:flex;align-items:center;gap:8px;text-decoration:none"><img src="logo-neon.png" alt="REPLIKA"><span class="bs">Backstage</span></a><div class="who"><?= h(fornavn($me)) ?> ·
<form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="a" value="logout"><button class="chip" style="padding:3px 10px">Log ud</button></form></div></div>
<nav class="tabs">
  <a href="?t=sange" class="<?= $tab === 'sange' || $sang ? 'on' : '' ?>">Sange</a>
  <a href="?t=kom" class="<?= $tab === 'kom' && !$ret && !$sang ? 'on' : '' ?>">Kommende<span class="n"><?= $nUp ?></span><?= $openForMe ? '<i class="dot"></i>' : '' ?></a>
  <a href="?t=tid" class="<?= $tab === 'tid' && !$ret ? 'on' : '' ?>">Tidligere<span class="n"><?= count($past) ?></span></a>
  <a href="?t=rk" class="<?= $tab === 'rk' ? 'on' : '' ?>">Regnskab</a>
  <a href="?t=kal" class="<?= ($tab === 'kal' || $tab === 'blok') && !$ret ? 'on' : '' ?>">Kalender</a>
  <a href="?t=kontakter" class="<?= $tab === 'kontakter' ? 'on' : '' ?>">Kontakter</a>
  <a href="?t=stat" class="<?= $tab === 'stat' ? 'on' : '' ?>">Statistik</a>
  <a href="?t=konto" class="<?= $tab === 'konto' ? 'on' : '' ?>">Min konto</a>
  <?php if (is_admin()): ?><a href="?t=admin" class="<?= $tab === 'admin' || $ret ? 'on' : '' ?>">Admin</a><?php endif; ?>
</nav></header>
<script>(function(){var n=document.querySelector('.tabs');if(!n)return;var k='rpmTabsX',v=null;try{v=sessionStorage.getItem(k)}catch(e){}
if(v!==null)n.scrollLeft=+v;var o=n.querySelector('a.on');if(o&&(o.offsetLeft<n.scrollLeft||o.offsetLeft+o.offsetWidth>n.scrollLeft+n.clientWidth))n.scrollLeft=o.offsetLeft-(n.clientWidth-o.offsetWidth)/2;
var save=function(){try{sessionStorage.setItem(k,n.scrollLeft)}catch(e){}};n.addEventListener('scroll',save);n.addEventListener('click',save,true);})();</script>
<script>(function(){try{if(navigator.clearAppBadge)navigator.clearAppBadge().catch(function(){});if('serviceWorker' in navigator&&navigator.serviceWorker.getRegistration)navigator.serviceWorker.getRegistration().then(function(r){if(r&&r.getNotifications)r.getNotifications().then(function(l){l.forEach(function(x){x.close()})})}).catch(function(){})}catch(e){}})();</script>
<main class="wrap">
<?php if ($flash): ?><div class="msg <?= h($flash[1]) ?>"><?= h($flash[0]) ?></div><?php endif; ?>
<?php if ($errs): ?><div class="msg err">Kunne ikke hente alt fra kalenderen lige nu (<?= h(implode('; ', array_unique($errs))) ?>). Viser senest kendte data.</div><?php endif; ?>
<?php $EB = load('ez-bud'); if (!empty($EB['tekst']) && in_array($tab, ['kom', 'kal'], true) && !$ret): ?><div class="msg q" style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap"><span>🎯 <b>Eventzonen Open Pool:</b> <?= (int)$EB['antal'] ?> gratis bud tilbage i denne abonnementsperiode</span><span class="muted small">opdateret <?= h(date('j/n H:i', strtotime($EB['t']))) ?></span></div><?php endif; ?>
<?php if ($tab === 'kom' && empty(load('push')[$me])): ?><div class="msg q">📲 Få besked på telefonen, når der kommer forespørgsler: <a href="?t=konto#pushcard">slå push-beskeder til under Min konto</a>.</div><?php endif; ?>
<?php if ($openForMe && $tab === 'kom'): ?><div class="msg q">Du har <?= count($openForMe) ?> forespørgsel<?= count($openForMe) > 1 ? 'er' : '' ?>, der venter på dit svar – se nedenfor.</div><?php endif; ?>
<?php if (empty(users()[$me]['email'])): ?><div class="msg err">Tilføj din e-mail under <a href="?t=konto">Min konto</a>, så du får forespørgsler og påmindelser.</div><?php endif; ?>
<datalist id="sangliste"><?php foreach ($SANGE as $s) echo '<option value="'.h($s['titel']).'">'; ?></datalist>

<?php if ($ret !== null && is_admin()):
  $j = ['id' => '', 'dato' => $_GET['dato'] ?? '', 'type' => 'Partyband', 'status' => ($ret === 'foresp' ? 'Forespørgsel' : 'Bekræftet')];
  foreach ($items as $i) if (($i['id'] ?? '') === $ret) $j = $i;
  $isManual = $j['id'] !== '' && empty($j['fra_kalender']);
  $uids = implode("\n", array_unique(array_merge($j['uids'] ?? [], array_map(fn($e) => $e['uid'], $j['kalender'] ?? []))));
  $v = fn($k) => h($j[$k] ?? '');
?>
  <h2><?= $j['id'] === '' ? ($ret === 'foresp' ? 'Ny forespørgsel' : 'Nyt spillejob') : 'Ret spillejob' ?></h2>
  <form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="a" value="gem_job">
    <input type="hidden" name="id" value="<?= $isManual ? $v('id') : '' ?>"><input type="hidden" name="fra_id" value="<?= $v('id') ?>"><input type="hidden" name="uids" value="<?= h($uids) ?>">
    <div class="grid2"><div><label>Dato</label><input type="date" name="dato" value="<?= $v('dato') ?>" required></div><div><label>Slutdato (hvis flere dage)</label><input type="date" name="slut" value="<?= $v('slut') ?>"></div></div>
    <div class="grid2"><div><label>Type</label><select name="type"><?php foreach (['Partyband','Unplugged','Hele aftenen','Andet'] as $t): ?><option<?= ($j['type'] ?? '') === $t ? ' selected' : '' ?>><?= h($t) ?></option><?php endforeach; ?></select></div>
      <div><label>Status</label><select name="status" id="stsel"><?php foreach (['Bekræftet','Forespørgsel','Aflyst'] as $t): ?><option<?= ($j['status'] ?? 'Bekræftet') === $t ? ' selected' : '' ?>><?= h($t) ?></option><?php endforeach; ?></select></div></div>
    <label>Titel (fx "Byfest i Gjessø" eller "50-års fødselsdag")</label><input name="titel" value="<?= $v('titel') ?>">
    <div class="grid3"><div><label>Spilletid start</label><input name="tid" value="<?= $v('tid') ?>" placeholder="21:00"></div><div><label>Mødetid</label><input name="moedetid" value="<?= $v('moedetid') ?>" placeholder="17:00"></div><div><label>Sted / spillested</label><input name="sted" value="<?= $v('sted') ?>"></div></div>
    <div class="grid2" style="grid-template-columns:2fr 1fr"><div><label>Adresse</label><input name="adresse" value="<?= $v('adresse') ?>" placeholder="Vejnavn 1, 7400 Herning"></div><div><label>By på hjemmesiden</label><input name="by" value="<?= $v('by') ?>" placeholder="fx Kloster" maxlength="40"></div></div>
    <p class="muted small" style="margin-top:-4px">"By på hjemmesiden" vises under "Seneste spillejob" på replikapartyband.dk – kun by og anledning, aldrig kunde eller adresse. Tomt felt = byen fra adressen.</p>
    <label>Program og tider (Hele aftenen: fx Unplugged 18–20 under middagen, Partyband 21–01)</label><textarea name="program"><?= $v('program') ?></textarea>
    <div class="grid2"><div><label>Kontaktperson</label><input name="kontakt" value="<?= $v('kontakt') ?>"></div><div><label>Telefon</label><input name="telefon" value="<?= $v('telefon') ?>" inputmode="tel"></div></div>
    <label>E-mail</label><input name="email" value="<?= $v('email') ?>" inputmode="email">
    <div class="grid2"><div><label>Honorar</label><input name="honorar" value="<?= $v('honorar') ?>" placeholder="fx 18.000 kr. inkl. moms"></div>
      <div><label>Betaling</label><select name="betaling"><?php foreach (['','Ikke betalt','Depositum betalt','Betalt','Faktura sendt'] as $t): ?><option<?= ($j['betaling'] ?? '') === $t ? ' selected' : '' ?>><?= h($t) ?></option><?php endforeach; ?></select></div></div>
    <label>Ønskesange</label><textarea name="oensker"><?= $v('oensker') ?></textarea>
    <label>Hvordan kender de os / reference</label><input name="reference" value="<?= $v('reference') ?>" placeholder="fx Eventzonen, anbefalet af …, så os i Hee">
    <label>Eventzonen-booking (nr. eller link)</label><input name="eventzonen" value="<?= $v('eventzonen') ?>">
    <label>Noter</label><textarea name="noter"><?= $v('noter') ?></textarea>
    <label class="chk"><input type="checkbox" name="send_foresp" value="1" <?= ($j['status'] ?? '') === 'Forespørgsel' && !poll_for_gig($j['id']) ? 'checked' : '' ?>> Send "Kan du?" til bandet nu (kun når status er Forespørgsel)</label>
    <label class="chk"><input type="checkbox" name="besked" value="1" checked> Giv bandet besked på mail, hvis jobbet er nyt, ændret eller aflyst</label>
    <p class="row"><button class="btn">Gem</button><a class="btn sec" href="./">Annullér</a></p>
  </form>
  <?php if ($isManual): ?><form method="post" onsubmit="return confirm('Slet dette spillejob fra medlemssiden? (Kalenderen ændres ikke.)')"><?= csrf_field() ?><input type="hidden" name="a" value="slet_job"><input type="hidden" name="id" value="<?= $v('id') ?>"><button class="btn del sm">Slet fra medlemssiden</button></form><?php endif; ?>

<?php elseif ($sang !== null && is_leader()):
  $s = ['id' => '', 'titel' => '', 'kunstner' => '', 'aar' => '', 'toneart' => '', 'tempo' => '', 'note' => '', 'gruppe' => 'Aktiv', 'tekst' => '', 'band' => (($_GET['band'] ?? '') === 'U' ? 'Unplugged' : 'Partyband')];
  foreach ($SANGE as $x) if ($x['id'] === $sang) $s = $x + ['gruppe' => 'Aktiv', 'band' => 'Partyband']; ?>
  <h2><?= $s['id'] ? 'Ret sang' : 'Ny sang' ?></h2>
  <form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="a" value="sang_gem"><input type="hidden" name="id" value="<?= h($s['id']) ?>">
    <div class="grid2"><div><label>Titel</label><input name="titel" value="<?= h($s['titel']) ?>" required></div><div><label>Kunstner</label><input name="kunstner" value="<?= h($s['kunstner']) ?>"></div></div>
    <div class="grid3"><div><label>År</label><input name="aar" value="<?= h($s['aar']) ?>"></div><div><label>Toneart</label><input name="toneart" value="<?= h($s['toneart']) ?>"></div><div><label>Tempo (BPM)</label><input name="tempo" value="<?= h($s['tempo']) ?>"></div></div>
    <div><label>Band</label><select name="band"><?php foreach (['Partyband' => '🎉 Partyband', 'Unplugged' => '🎸 Unplugged', 'Begge' => '🎉🎸 Begge'] as $v => $l) echo '<option value="'.$v.'"'.(($s['band'] ?? 'Partyband') === $v ? ' selected' : '').'>'.$l.'</option>'; ?></select></div>
    <div class="grid2"><div><label>Varighed (m:ss)</label><input name="varighed" placeholder="fx 3:45" value="<?= h($s['varighed'] ?? '') ?>"></div>
      <div><label>Transponering for alle (halvtoner)</label><select name="transp"><?php for ($t = -6; $t <= 6; $t++) echo '<option value="'.$t.'"'.((int)($s['transp'] ?? 0) === $t ? ' selected' : '').'>'.($t > 0 ? '+' : '').$t.($t === 0 ? ' (som skrevet)' : '').'</option>'; ?></select></div></div>
    <div class="grid2"><div><label>Note (fx "Astrup starter")</label><input name="note" value="<?= h($s['note']) ?>"></div>
      <div><label>Status i repertoiret</label><select name="gruppe"><?php foreach (['Aktiv' => 'Aktiv – spilles', 'Øves' => 'Øves – på vej ind', 'Bobler' => 'Bobler – overvejes', 'Gammel' => 'Gammel – hviler'] as $v => $l) echo '<option value="'.$v.'"'.(($s['gruppe'] ?? 'Aktiv') === $v ? ' selected' : '').'>'.$l.'</option>'; ?></select></div></div>
    <label>🎸 Akkordforløb <span class="muted small">(vises som en oversigt, man kan folde ud over teksten – fx "OMKVÆD: Bm – G – D – A", én linje pr. del)</span></label>
    <textarea name="akk" rows="4" style="font-family:ui-monospace,Menlo,Consolas,monospace" placeholder="INTRO: Bm – G – D – Asus4&#10;VERS: D – Dmaj7/F# – Gsus2 – D"><?= h($s['akk'] ?? '') ?></textarea>
    <?php $LY = rpm_lys($s); $sel = function ($n, $ok, $v) { $o = '<select name="'.$n.'"><option value="">–</option>'; foreach ($ok as $x) $o .= '<option'.($x === $v ? ' selected' : '').'>'.h($x).'</option>'; return $o.'</select>'; }; ?>
    <details class="card" style="margin:6px 0 12px;background:#ffffff08"<?= $LY ? '' : ' open' ?>><summary>💡 Lys <span class="muted small"><?= $LY ? h($LY['p'].' · '.$LY['t'].' · røg '.$LY['r']).(!empty($LY['forslag']) ? ' (Claudes forslag – ret og gem)' : '') : '(ikke sat)' ?></span></summary>
      <div class="grid3"><div><label>Preset</label><?= $sel('lys_p', RPM_LYS_PRESET, $LY['p'] ?? '') ?></div><div><label>Takt <span class="muted small">Fuld = følger trommer/bas · Blød = langsomt · Fast = står stille</span></label><?= $sel('lys_t', RPM_LYS_TAKT, $LY['t'] ?? '') ?></div><div><label>Røg <span class="muted small">påmindelse – styres i hånden</span></label><?= $sel('lys_r', RPM_LYS_ROEG, $LY['r'] ?? '') ?></div></div>
      <div class="grid3"><div><label>Farver</label><input name="lys_f" value="<?= h($LY['f'] ?? '') ?>" placeholder="fx Rød/hvid"></div><div><label>Moving heads</label><?= $sel('lys_m', RPM_LYS_BEAMS, $LY['m'] ?? '') ?></div><div><label>Lysstyrke barer (% – maks 75)</label><input name="lys_v" type="number" min="0" max="75" value="<?= h((string)($LY['v'] ?? '')) ?>"></div></div>
      <label>Særligt</label><input name="lys_x" value="<?= h($LY['x'] ?? '') ?>" placeholder="fx strobe i intro, lys på publikum i omkvæd">
      <label style="margin-top:8px">Efter sangen</label><?php $efv = !empty($LY['e']) ? 'm' : (!empty($LY['g']) ? 'g' : ''); ?>
      <select name="lys_efter"><?php foreach (['' => 'Direkte videre til næste sang (standard)', 'g' => 'Glider over i næste sang – lyset holder rytmen', 'm' => 'Roligt mellem-lys (vi snakker/stemmer efter sangen)'] as $v => $t) echo '<option value="'.$v.'"'.($efv === $v ? ' selected' : '').'>'.$t.'</option>'; ?></select>
      <p class="muted small">Kort snak der ikke er planlagt: tryk Pause (P/O/I) i lysprogrammet, og Mellemrum for næste sang.</p>
    </details>
    <label>🎧 Links til den originale indspilning <span class="muted small">(Spotify, YouTube, Apple Music, Tidal mv. – ét link pr. linje)</span></label>
    <textarea name="lyt" rows="2" placeholder="https://open.spotify.com/track/…"><?= h($s['lyt'] ?? '') ?></textarea>
    <p class="muted small" style="margin-top:-4px">Uden link vises en søgning på Spotify og YouTube automatisk.</p>
    <label class="chk" style="margin:6px 0 10px"><input type="checkbox" name="kunde" value="1"<?= ($s['id'] === '' || rpm_kunde($s)) ? ' checked' : '' ?>> 🌐 Vis for kunder på <a href="/repertoire/" target="_blank">replikapartyband.dk/repertoire</a> <span class="muted small">(kun titel og kunstner)</span></label>
    <label>Tekst og akkorder – akkorder i firkantede parenteser, fx [G] og [Em], lige før den stavelse de skal spilles på. Linjer der starter med "#" vises som instruks (fx "# Astrup starter"). Tom linje mellem vers og omkvæd. <b>**fed**</b> (fx første linje i hvert vers) · <span style="color:#5eaeff">{b}blå = Kim{/}</span> · <span style="color:#ff6363">{r}rød = Christina{/}</span> · <span style="color:#4fe384">{g}grøn = sammen{/}</span></label>
    <p class="row small" style="gap:6px;margin:4px 0"><button type="button" class="btn sm sec" data-wrap="**|**"><b>Fed</b></button><button type="button" class="btn sm sec" data-wrap="{b}|{/}" style="color:#5eaeff">Kim</button><button type="button" class="btn sm sec" data-wrap="{r}|{/}" style="color:#ff6363">Christina</button><button type="button" class="btn sm sec" data-wrap="{g}|{/}" style="color:#4fe384">Sammen</button><button type="button" class="btn sm sec" id="conv" title="Til tekst kopieret fra fx Ultimate Guitar, hvor akkorderne står på linjen over teksten">Konvertér akkorder over teksten → [ ]</button><a class="btn sm sec" href="https://www.ultimate-guitar.com/search.php?search_type=title&type=300&value=<?= h(rawurlencode(trim($s['titel'].' '.$s['kunstner']))) ?>" target="_blank" rel="noopener">Find akkorder (Ultimate Guitar)</a></p><textarea name="tekst" rows="22" style="font-family:ui-monospace,Menlo,monospace;font-size:14px"><?= h($s['tekst']) ?></textarea>
    <p class="row"><button class="btn">Gem</button><a class="btn sec" href="?t=sange">Annullér</a></p>
  </form>
  <?php if ($s['id'] && is_admin()): ?><form method="post" onsubmit="return confirm('Slet sangen?')"><?= csrf_field() ?><input type="hidden" name="a" value="sang_slet"><input type="hidden" name="id" value="<?= h($s['id']) ?>"><button class="btn del sm">Slet sang</button></form><?php endif; ?>

<?php elseif ($tab === 'kom' || $tab === 'tid'):
  $list = $tab === 'kom' ? $up : $past; $tcnt = array_count_values(array_map(fn($i) => $i['type'] ?? 'Partyband', $list)); ?>
  <?php if (is_admin() && $tab === 'kom'): ?><p class="row"><a class="btn sm" href="?ret=foresp">+ Ny forespørgsel</a><a class="btn sm sec" href="?ret=ny">+ Nyt bekræftet job</a></p><?php endif; ?>
  <div class="bar">
    <button class="chip on" data-f="">Alle</button>
    <?php foreach (['Partyband','Unplugged','Hele aftenen'] as $t): ?><button class="chip" data-f="<?= h($t) ?>"><?= h($t) ?> <span class="muted"><?= (int)($tcnt[$t] ?? 0) ?></span></button><?php endforeach; ?>
    <input type="search" id="q" placeholder="Søg sted, kunde, by …">
  </div>
  <?php if (!$list): ?><div class="card muted"><?= $tab === 'kom' ? 'Ingen kommende spillejob.' : 'Ingen tidligere spillejob registreret endnu.' ?></div><?php endif;
  if ($tab === 'kom') { foreach ($list as $j) echo job_card($j, true); }
  else { $byY = []; foreach ($list as $j) $byY[substr($j['dato'], 0, 4)][] = $j;
    foreach ($byY as $y => $js) { $sum = array_sum(array_map(fn($j) => kr((string)($j['honorar'] ?? '')), $js));
      echo '<div class="yr"><b>'.h($y).'</b><span>'.count($js).' spillejob'.($sum > 0 ? ' · honorar i alt '.number_format($sum, 0, ',', '.').' kr.' : '').'</span></div>';
      foreach ($js as $j) echo job_card($j, false); } }
  if ($tab === 'tid' && $aflyst) { usort($aflyst, fn($a, $b) => strcmp($b['dato'], $a['dato']));
    echo '<details class="card" style="margin-top:14px"><summary><b>Aflyst / ikke blevet til noget</b> <span class="muted">('.count($aflyst).')</span></summary>';
    foreach ($aflyst as $j) echo job_card($j, $j['dato'] >= $TODAY); echo '</details>'; } ?>
  <?php foreach (skabeloner() as $t): ?><textarea id="tpl-<?= h($t['id']) ?>" hidden><?= h($SAET[$t['id']] ?? '') ?></textarea><?php endforeach; ?>

<?php elseif ($tab === 'kal'):
  $mo = preg_match('/^\d{4}-\d{2}$/', (string)($_GET['m'] ?? '')) ? $_GET['m'] : substr($TODAY, 0, 7);
  $PAL = ['#4fc3f7', '#81c784', '#ffb74d', '#ba68c8', '#7986cb', '#4db6ac', '#e57373', '#aed581'];
  $MC = []; $ci = 0; foreach ($MEDLEMMER as $k => $u) $MC[$k] = $u['farve'] ?? $PAL[$ci++ % count($PAL)];
  $GC = ['Bekræftet' => '#ff4fb8', 'Forespørgsel' => '#e8c27a'];
  $months = [$mo, date('Y-m', strtotime($mo.'-01 +1 month'))];
  $dayGigs = []; foreach ($items as $j) { if (($j['status'] ?? 'Bekræftet') === 'Aflyst' || ($j['type'] ?? '') === 'Andet') continue;
    for ($d = $j['dato']; $d <= (($j['slut'] ?? '') ?: $j['dato']); $d = date('Y-m-d', strtotime($d.' +1 day'))) $dayGigs[$d][] = $j; }
  $dayBlk = []; foreach ($blocks as $b) for ($d = $b['fra']; $d <= $b['til']; $d = date('Y-m-d', strtotime($d.' +1 day'))) $dayBlk[$d][] = $b;
  $MN = ['januar','februar','marts','april','maj','juni','juli','august','september','oktober','november','december']; ?>
  <h2>Kalender</h2>
  <p class="row" style="margin:4px 0 12px"><a class="btn" href="?t=blok">🚫 Blokér datoer, hvor du er optaget</a></p>
  <div class="legend">
    <span><i style="background:<?= $GC['Bekræftet'] ?>"></i>Spillejob (booket)</span>
    <span><i style="background:<?= $GC['Forespørgsel'] ?>"></i>Forespørgsel (ikke bekræftet)</span>
  </div>
  <div class="legend legend-m"><b>Optaget:</b>
    <?php foreach ($MEDLEMMER as $k => $u): ?><span><i class="r" style="background:<?= h($MC[$k]) ?>"></i><?= h(fornavn($k)) ?></span><?php endforeach; ?>
  </div>
  <p class="row"><a class="btn sm sec" href="?t=kal&m=<?= date('Y-m', strtotime($mo.'-01 -1 month')) ?>">◀ Forrige</a><a class="btn sm sec" href="?t=kal">I dag</a><a class="btn sm sec" href="?t=kal&m=<?= $months[1] ?>">Næste ▶</a></p>
  <div class="cals"><?php foreach ($months as $m): $first = strtotime($m.'-01'); $off = ((int)date('N', $first)) - 1; $days = (int)date('t', $first); ?>
    <div class="cal"><h3><?= ucfirst($MN[(int)date('n', $first) - 1]).' '.date('Y', $first) ?></h3>
    <div class="cg"><?php foreach (['man','tir','ons','tor','fre','lør','søn'] as $w) echo '<b>'.$w.'</b>'; for ($i = 0; $i < $off; $i++) echo '<span></span>';
      for ($n = 1; $n <= $days; $n++): $d = $m.'-'.sprintf('%02d', $n); $G = $dayGigs[$d] ?? []; $B = $dayBlk[$d] ?? [];
        $conf = array_filter($G, fn($j) => ($j['status'] ?? 'Bekræftet') === 'Bekræftet');
        $cls = ($d === $TODAY ? ' td' : '').($d < $TODAY ? ' pa' : '').($conf ? ' gig' : ($G ? ' q' : ''));
        $href = $G ? '?t=kom#j'.rawurlencode($G[0]['id']) : ($d >= $TODAY ? '?t=blok&dato='.$d : ''); ?>
        <<?= $href ? 'a href="'.h($href).'"' : 'div' ?> class="d<?= $cls ?>" title="<?= h(implode("\n", array_merge(array_map(fn($j) => job_title($j).' ('.($j['type'] ?? 'Partyband').', '.($j['status'] ?? 'Bekræftet').')', $G), array_map(fn($b) => fornavn($b['bruger']).': '.(!empty($b['privat']) && $b['bruger'] !== $me ? 'privat' : ($b['grund'] ?: 'optaget')), $B)))) ?>">
          <em><?= $n ?></em>
          <?php foreach ($G as $j): ?><small class="g" style="background:<?= $GC[$j['status'] ?? 'Bekræftet'] ?? $GC['Bekræftet'] ?>"><?= h(mb_strimwidth(job_title($j), 0, 18, '…')) ?></small><?php endforeach; ?>
          <?php if ($B): ?><span class="bl"><?php foreach ($B as $b): ?><i style="background:<?= h($MC[$b['bruger']] ?? '#999') ?>"><?= h(preg_replace('/^(\p{L})\S*(?:\s+(\p{L}))?.*$/u', '$1$2', fornavn($b['bruger']))) ?></i><?php endforeach; ?></span><?php endif; ?>
        </<?= $href ? 'a' : 'div' ?>>
      <?php endfor; ?></div></div>
  <?php endforeach; ?></div>
  <p class="muted small">Tryk på et spillejob for detaljer, eller på en ledig dag for at blokere den. Hold fingeren/musen over en dag for at se, hvem der er optaget og hvorfor (private planer vises kun som "privat").</p>

<?php elseif ($tab === 'blok'): ?>
  <p><a href="?t=kal" class="muted">‹ Tilbage til kalenderen</a></p>
  <h2>Blokér datoer, du ikke kan</h2>
  <p class="muted">Bookere ser kun, at datoen er optaget. Bandet kan se, hvem der har blokeret, og hvorfor – medmindre du vælger "Privat".<?= empty($MEDLEMMER[$me]['unplugged']) ? ' Dine blokeringer lukker for Partyband og Hele aftenen; Unplugged kan stadig bookes.' : ' Dine blokeringer lukker for både Partyband og Unplugged.' ?> Har du en åben "Kan du?" på datoen, svares der automatisk nej.</p>
  <form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="a" value="bloker">
    <div class="grid2"><div><label>Dato</label><input type="date" name="fra" min="<?= h($TODAY) ?>" value="<?= h(valid_date((string)($_GET['dato'] ?? '')) ? $_GET['dato'] : '') ?>" required></div><div><label>Til og med (kun hvis flere dage)</label><input type="date" name="til" min="<?= h($TODAY) ?>"></div></div>
    <label>Hvad skal du?</label><input name="grund" maxlength="200" placeholder="fx Ferie i Spanien, konfirmation, arbejde">
    <label class="chk"><input type="checkbox" name="privat" value="1"> Privat – de andre ser kun "privat", ikke hvad du skal</label>
    <p><button class="btn">Blokér</button></p>
  </form>
  <?php if (!$activeBlocks): ?><div class="card muted">Ingen blokerede datoer.</div><?php endif;
  foreach ($activeBlocks as $b): $own = $b['bruger'] === $me; ?>
    <div class="card row" style="justify-content:space-between">
      <div><b><?= h(dk($b['fra'])) ?></b><?= $b['til'] !== $b['fra'] ? ' – '.h(dk($b['til'])) : '' ?><br>
        <span class="meta"><?= h(navn($b['bruger'])) ?> · <?= !empty($b['privat']) ? ($own ? '🔒 Privat'.($b['grund'] ? ': '.h($b['grund']) : '') : '🔒 Privat') : h($b['grund']) ?><?= empty($b['unplugged']) ? ' · Unplugged kan stadig bookes' : '' ?></span></div>
      <?php if ($own || is_admin()): ?><form method="post" onsubmit="return confirm('Fjern blokeringen?')"><?= csrf_field() ?><input type="hidden" name="a" value="slet_blok"><input type="hidden" name="id" value="<?= h($b['id']) ?>"><button class="btn del sm">Fjern</button></form><?php endif; ?>
    </div>
  <?php endforeach; ?>

<?php elseif ($tab === 'sange'):
  $uMed = !empty($MEDLEMMER[$me]['unplugged']);
  $BAND = 'Partyband';
  if ($uMed) { $bq = $_GET['band'] ?? ($_COOKIE['rpm_band'] ?? 'P'); $BAND = $bq === 'U' ? 'Unplugged' : 'Partyband';
  }
  $iBand = fn(array $x): bool => in_array($x['band'] ?? 'Partyband', [$BAND, 'Begge'], true);
  $BQ = $BAND === 'Unplugged' ? 'U' : 'P';
  $TPL = array_values(array_filter(skabeloner(), fn($t) => ($t['band'] ?? 'Partyband') === $BAND));
  $SANGE = array_values(array_filter($SANGE, $iBand)); $inList = [];
  foreach ($TPL as $t) foreach (setlist_songs($SAET[$t['id']] ?? '') as $x) if (!empty($x['sang'])) $inList[$x['sang']['id']][$t['id']] = $t['navn']; ?>
  <h2>Sange</h2>
  <?php if ($uMed): ?><div class="bandsw"><a href="?t=sange&band=P" class="<?= $BAND === 'Partyband' ? 'on' : '' ?>">🎉 Partyband</a><a href="?t=sange&band=U" class="<?= $BAND === 'Unplugged' ? 'on' : '' ?>">🎸 Unplugged</a></div>
  <style>.bandsw{display:flex;gap:6px;margin:0 0 12px;flex-wrap:wrap}.bandsw a{padding:9px 18px;border-radius:999px;border:1px solid var(--line);text-decoration:none;color:inherit;font-weight:700}.bandsw a.on{background:var(--pink);border-color:var(--pink);color:#111}</style><?php endif; ?>
  <p class="muted small">På scenen styrer <?= h(implode(' og ', array_map('fornavn', leaders()))) ?> sangene; alle andre iPads følger automatisk med. Hvert spillejob kan få sin egen sætliste (åbnes fra jobbet under Kommende) – hent en af listerne herunder som udgangspunkt.</p>

  <h3 class="sec-h">Sætlister</h3>
  <p class="muted small">💡 Lysprogram til QLC+ med lyset pr. sang: <a href="lysprogram.php">⬇ Standard og Unplugged</a> · til et bestemt job hentes det fra jobbet under Kommende.</p>
  <?php foreach ($TPL as $t): $txt = $SAET[$t['id']] ?? ''; $cnt = count(array_filter(setlist_songs($txt), fn($x) => isset($x['titel']))); ?>
  <div class="card slcard" id="sl-<?= h($t['id']) ?>">
    <div class="slhead"><div><div class="slname">🎤 <?= h($t['navn']) ?></div><div class="muted small"><?= $cnt ?> sange</div></div></div>
    <p class="row" style="margin:10px 0 0"><a class="btn" href="scene.php?liste=<?= h(urlencode($t['id'])) ?>">▶ Spil på scenen</a><a class="btn sec" href="print.php?liste=<?= h(urlencode($t['id'])) ?>" target="_blank">📄 PDF</a></p>
  <details style="margin-top:10px"><summary class="small"><?= is_leader() ? '✏️ Se og ret sætlisten' : '📋 Se sætlisten' ?></summary>
  <?php if (is_leader()): ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="a" value="saet"><input type="hidden" name="gig" value="<?= h($t['id']) ?>"><textarea name="saetliste" rows="14"><?= h($txt) ?></textarea><p class="row"><button class="btn sm">Gem "<?= h($t['navn']) ?>"</button></p></form>
    <div class="row small" style="gap:8px;margin-top:4px">
      <form method="post" class="row" style="gap:6px"><?= csrf_field() ?><input type="hidden" name="a" value="skab_omdoeb"><input type="hidden" name="id" value="<?= h($t['id']) ?>"><input name="navn" value="<?= h($t['navn']) ?>" maxlength="40" style="width:160px"><?php if ($uMed && $t['id'] !== 'standard'): ?><select name="band" style="width:auto"><option value="Partyband"<?= ($t['band'] ?? 'Partyband') === 'Partyband' ? ' selected' : '' ?>>🎉 Partyband</option><option value="Unplugged"<?= ($t['band'] ?? '') === 'Unplugged' ? ' selected' : '' ?>>🎸 Unplugged</option></select><?php endif; ?><button class="btn sm sec">Gem</button></form>
      <?php if ($t['id'] !== 'standard'): ?><form method="post" onsubmit="return confirm('Slet sætlisten <?= h($t['navn']) ?>?')"><?= csrf_field() ?><input type="hidden" name="a" value="skab_slet"><input type="hidden" name="id" value="<?= h($t['id']) ?>"><button class="btn sm del">Slet</button></form><?php endif; ?>
    </div>
  <?php else: ?><ol class="sl"><?php foreach (setlist_songs($txt) as $x) echo isset($x['saet']) ? '<li class="brk">'.h($x['saet']).'</li>' : '<li>'.h($x['titel']).'</li>'; ?></ol><?php endif; ?>
  </details></div>
  <?php endforeach; ?>
  <?php if (is_leader()): ?>
  <details class="small" style="margin:4px 0 18px"><summary>+ Lav en ny sætliste</summary>
  <form method="post" class="card row" style="gap:8px;align-items:end"><?= csrf_field() ?><input type="hidden" name="a" value="skab_ny"><input type="hidden" name="band" value="<?= h($BAND) ?>">
    <div style="flex:1;min-width:160px"><label>Ny sætliste</label><input name="navn" maxlength="40" placeholder="<?= $BAND === 'Unplugged' ? 'fx Unplugged, Bryllup, Reception' : 'fx Herning Rocker, Julefrokost' ?>" required></div>
    <div><label>Start med en kopi af</label><select name="fra"><option value="">(tom liste)</option><?php foreach ($TPL as $t) echo '<option value="'.h($t['id']).'">'.h($t['navn']).'</option>'; ?></select></div>
    <button class="btn sm">Opret</button></form></details>
  <?php endif; ?>

  <h3 class="sec-h">Repertoire – <?= $BAND === 'Unplugged' ? 'Unplugged' : 'Partyband' ?> (<?= count($SANGE) ?> sange)</h3>
  <p class="row"><?php if (is_leader()): ?><a class="btn sm" href="?sang=ny&band=<?= $BQ ?>">+ Ny sang</a><?php endif; ?><a class="btn sm sec" href="scene.php?sang=<?= h($SANGE[0]['id'] ?? '') ?>&band=<?= $BQ ?>">Gennemse alle på scenen</a><a class="btn sm sec" href="print.php?liste=_rep" target="_blank">📄 Hele repertoiret som PDF</a></p>
  <div class="bar"><input type="search" id="q2" placeholder="Søg sang eller kunstner …"><span class="chip on" data-rf="">Alle</span><span class="chip" data-rf="g-Aktiv">Aktive</span><span class="chip" data-rf="g-Øves">Øves</span><span class="chip" data-rf="g-Bobler">Boblere</span><span class="chip" data-rf="g-Gammel">Gamle</span><span class="chip" data-rf="ingen">Ikke på nogen sætliste</span><span class="chip" data-rf="k-ja">🌐 Vises for kunder</span><span class="chip" data-rf="k-nej">Skjult for kunder</span></div>
  <p class="muted small">🌐 = vises på den offentlige repertoireside <a href="/repertoire/" target="_blank">replikapartyband.dk/repertoire</a>. Ret en sang for at vise eller skjule den.</p>
  <?php usort($SANGE, fn($a, $b) => strcasecmp($a['titel'], $b['titel'])); foreach ($SANGE as $s): $L = $inList[$s['id']] ?? []; ?>
    <div class="card row song" data-q="<?= h(mb_strtolower($s['titel'].' '.$s['kunstner'])) ?>" data-in="<?= $L ? 'ja' : 'ingen' ?>" data-g="g-<?= h($s['gruppe'] ?? 'Aktiv') ?>" data-k="k-<?= rpm_kunde($s) ? 'ja' : 'nej' ?>" style="justify-content:space-between;padding:10px 14px">
      <div><b><?= h($s['titel']) ?></b><?= rpm_kunde($s) ? ' <span title="Vises for kunder">🌐</span>' : '' ?> <span class="muted"><?= h($s['kunstner']) ?><?= $s['aar'] ? ' ('.h($s['aar']).')' : '' ?></span><br>
        <span class="meta"><?= $s['toneart'] ? 'Toneart '.h($s['toneart']) : '' ?><?= $s['tempo'] ? ' · '.h($s['tempo']).' BPM' : '' ?><?= !empty($s['varighed']) ? ' · ⏱ '.h($s['varighed']) : '' ?><?= $s['note'] ? ' · '.h($s['note']) : '' ?><?= trim($s['tekst']) === '' ? ' · <i>ingen tekst endnu</i>' : '' ?></span><br><span class="lytrow"><?= rpm_lyt_html($s) ?></span>
        <span class="lists"><?php $g = $s['gruppe'] ?? 'Aktiv'; if ($g !== 'Aktiv') echo '<i class="gr">'.h($g).'</i>'; foreach ($L as $n) echo '<i>'.h($n).'</i>'; if (!$L) echo '<i class="no">ikke på nogen sætliste</i>'; ?></span></div>
      <div class="row"><a class="btn sm sec" href="scene.php?sang=<?= h($s['id']) ?>">Vis</a><?php if (is_leader()): ?><a class="btn sm sec" href="?sang=<?= h($s['id']) ?>">Ret</a><?php endif; ?></div>
    </div>
  <?php endforeach; ?>

<?php elseif ($tab === 'kontakter'):
  $ROLLER = ['Spillested', 'Kunde', 'Booking / bureau', 'Lyd og lys', 'Udlejning', 'Vikar', 'Leverandør', 'Andet'];
  $K = load('kontakter'); usort($K, fn($a, $b) => strcmp(($a['rolle'] ?? '').($a['firma'] ?: $a['navn']), ($b['rolle'] ?? '').($b['firma'] ?: $b['navn'])));
  $ed = null; if (isset($_GET['k'])) foreach ($K as $k) if ($k['id'] === $_GET['k']) $ed = $k;
  /* Kunder samles automatisk fra spillejob (kontaktperson, telefon, e-mail) */
  $nk = fn($e, $t, $n) => ($e = mb_strtolower(trim((string)$e))) !== '' ? 'e:'.$e : (strlen($t = preg_replace('/\D/', '', (string)$t)) >= 8 ? 't:'.substr($t, -8) : (($n = mb_strtolower(trim((string)$n))) !== '' ? 'n:'.$n : ''));
  $KU = []; foreach ($items as $i) {
    if (($i['type'] ?? '') === 'Andet' || ($i['status'] ?? '') === 'Aflyst') continue;
    $key = $nk($i['email'] ?? '', $i['telefon'] ?? '', $i['kontakt'] ?? ''); if ($key === '') continue;
    $c = &$KU[$key]; foreach (['kontakt' => 'navn', 'telefon' => 'tlf', 'email' => 'email'] as $f => $t) if (($c[$t] ?? '') === '' && trim((string)($i[$f] ?? '')) !== '') $c[$t] = trim((string)$i[$f]);
    $c['job'][] = $i; unset($c); }
  foreach ($KU as &$c) usort($c['job'], fn($a, $b) => strcmp($b['dato'], $a['dato'])); unset($c);
  $kundeJob = function (array $c) use ($TODAY): string {
    $n = count($c['job']); $past = count(array_filter($c['job'], fn($j) => (($j['slut'] ?? '') ?: $j['dato']) < $TODAY && ($j['status'] ?? '') === 'Bekræftet'));
    $s = '<details class="small" style="margin-top:4px"><summary>🎤 '.$n.' spillejob'.($past !== $n ? ' ('.($n - $past).' kommende)' : '').' · senest '.h(dk($c['job'][0]['dato'], false)).'</summary><ul style="margin:4px 0 0;padding-left:18px">';
    foreach ($c['job'] as $j) { $fut = (($j['slut'] ?? '') ?: $j['dato']) >= $TODAY;
      $s .= '<li><a href="?t='.($fut ? 'kom' : 'tid').'#j'.h($j['id']).'">'.h(dk($j['dato'], false)).'</a> · '.h(job_title($j)).(job_place($j) !== '' ? ' · 📍 '.h(job_place($j)) : '').' <span class="tag">'.h($j['type'] ?? '').'</span>'.(($j['status'] ?? '') === 'Forespørgsel' ? ' <span class="tag">Forespørgsel</span>' : '').'</li>'; }
    return $s.'</ul></details>'; };
  $brugt = []; ?>
  <h2>Kontakter</h2>
  <p class="muted small">Alle bandets kontakter ét sted: spillesteder, teknikere, udlejning, vikarer og kunder. Kunderne hentes automatisk fra spillejobbene, så listen altid er opdateret – tryk på "spillejob" for at se, hvornår, hvor og til hvad vi spillede. Ret kundens oplysninger på selve spillejobbet.</p>
  <div class="bar"><input type="search" id="kq" placeholder="Søg navn, firma eller by …"><span class="chip on" data-kr="">Alle</span><?php foreach ($ROLLER as $r) echo '<span class="chip" data-kr="'.h($r).'">'.h($r).'</span>'; ?></div>
  <?php foreach ($K as $k): ?>
    <div class="card row kon" data-kr="<?= h($k['rolle'] ?? '') ?>" data-q="<?= h(mb_strtolower(implode(' ', [$k['navn'], $k['firma'], $k['adresse'], $k['note'], $k['rolle'] ?? '']))) ?>" style="justify-content:space-between;padding:10px 14px">
      <div><b><?= h($k['firma'] ?: $k['navn']) ?></b><?= $k['firma'] && $k['navn'] ? ' <span class="muted">· '.h($k['navn']).'</span>' : '' ?> <span class="tag"><?= h($k['rolle'] ?? '') ?></span><br>
        <span class="meta"><?= $k['tlf'] ? '<a href="tel:'.h(preg_replace('/[^\d+]/', '', $k['tlf'])).'">📞 '.h($k['tlf']).'</a>' : '' ?><?= $k['email'] ? ' · <a href="mailto:'.h($k['email']).'">✉️ '.h($k['email']).'</a>' : '' ?><?= $k['adresse'] ? ' · <a href="https://maps.google.com/?q='.h(rawurlencode($k['adresse'])).'" target="_blank" rel="noopener">📍 '.h($k['adresse']).'</a>' : '' ?></span>
        <?= $k['note'] ? '<div class="small muted">'.nl2br(h($k['note'])).'</div>' : '' ?>
        <?php foreach ([$nk($k['email'], '', ''), $nk('', $k['tlf'], '')] as $key) if ($key !== '' && isset($KU[$key]) && !isset($brugt[$key])) { $brugt[$key] = 1; echo $kundeJob($KU[$key]); break; } ?></div>
      <?php if (is_leader()): ?><div class="row"><a class="btn sm sec" href="?t=kontakter&k=<?= h($k['id']) ?>#kf">Ret</a></div><?php endif; ?>
    </div>
  <?php endforeach;
  $KU = array_filter($KU, fn($c, $key) => !isset($brugt[$key]), ARRAY_FILTER_USE_BOTH);
  uasort($KU, fn($a, $b) => strcmp($b['job'][0]['dato'], $a['job'][0]['dato']));
  foreach ($KU as $c): $j0 = $c['job'][0]; $navn = ($c['navn'] ?? '') ?: ($c['email'] ?? '') ?: ($c['tlf'] ?? ''); ?>
    <div class="card kon" data-kr="Kunde" data-q="<?= h(mb_strtolower(implode(' ', array_merge([$navn, $c['email'] ?? '', $c['tlf'] ?? ''], array_map(fn($j) => job_title($j).' '.job_place($j).' '.($j['type'] ?? ''), $c['job']))))) ?>" style="padding:10px 14px">
      <b><?= h($navn) ?></b> <span class="tag">Kunde</span><br>
      <span class="meta"><?= ($c['tlf'] ?? '') !== '' ? '<a href="tel:'.h(preg_replace('/[^\d+]/', '', $c['tlf'])).'">📞 '.h($c['tlf']).'</a>' : '' ?><?= ($c['email'] ?? '') !== '' ? (($c['tlf'] ?? '') !== '' ? ' · ' : '').'<a href="mailto:'.h($c['email']).'">✉️ '.h($c['email']).'</a>' : '' ?></span>
      <?= $kundeJob($c) ?>
    </div>
  <?php endforeach; if (!$K && !$KU): ?><p class="muted">Ingen kontakter endnu.</p><?php endif; ?>
  <?php if (is_leader()): ?>
  <form method="post" class="card" id="kf"><?= csrf_field() ?><input type="hidden" name="a" value="kontakt_gem"><input type="hidden" name="id" value="<?= h($ed['id'] ?? '') ?>">
    <b><?= $ed ? 'Ret kontakt' : '+ Ny kontakt' ?></b>
    <div class="grid2"><div><label>Navn</label><input name="navn" value="<?= h($ed['navn'] ?? '') ?>"></div><div><label>Firma / spillested</label><input name="firma" value="<?= h($ed['firma'] ?? '') ?>"></div>
      <div><label>Type</label><select name="rolle"><?php foreach ($ROLLER as $r) echo '<option'.(($ed['rolle'] ?? '') === $r ? ' selected' : '').'>'.h($r).'</option>'; ?></select></div>
      <div><label>Telefon</label><input name="tlf" type="tel" value="<?= h($ed['tlf'] ?? '') ?>"></div>
      <div><label>E-mail</label><input name="email" type="email" value="<?= h($ed['email'] ?? '') ?>"></div><div><label>Adresse</label><input name="adresse" value="<?= h($ed['adresse'] ?? '') ?>"></div></div>
    <label>Noter</label><textarea name="note" rows="2" placeholder="Fx strøm ved scenen, parkering, fast pris, hvem man spørger efter"><?= h($ed['note'] ?? '') ?></textarea>
    <p class="row"><button class="btn">Gem kontakt</button><?php if ($ed): ?><a class="btn sec" href="?t=kontakter">Annullér</a><?php endif; ?></p></form>
  <?php if ($ed): ?><form method="post" onsubmit="return confirm('Slet kontakten?')"><?= csrf_field() ?><input type="hidden" name="a" value="kontakt_slet"><input type="hidden" name="id" value="<?= h($ed['id']) ?>"><button class="btn sm sec">Slet kontakt</button></form><?php endif; ?>
  <?php endif; ?>
  <script>(()=>{const q=document.getElementById('kq');let r='';const f=()=>{const v=q.value.toLowerCase();document.querySelectorAll('.kon').forEach(c=>c.style.display=(!r||c.dataset.kr===r)&&(!v||c.dataset.q.includes(v))?'':'none')};q.oninput=f;document.querySelectorAll('[data-kr]').forEach(ch=>{if(ch.classList.contains('chip'))ch.onclick=()=>{document.querySelectorAll('.chip[data-kr]').forEach(x=>x.classList.remove('on'));ch.classList.add('on');r=ch.dataset.kr;f()}})})();</script>

<?php elseif ($tab === 'stat'):
  $done = $past; $years = []; $types = []; $months = array_fill(1, 12, 0); $wd = array_fill(0, 7, 0); $byer = []; $ref = []; $evtype = [];
  foreach ($done as $j) { $y = substr($j['dato'], 0, 4); $years[$y]['n'] = ($years[$y]['n'] ?? 0) + 1; $years[$y]['kr'] = ($years[$y]['kr'] ?? 0) + kr((string)($j['honorar'] ?? ''));
    $types[$j['type']] = ($types[$j['type']] ?? 0) + 1; $months[(int)substr($j['dato'], 5, 2)]++; $wd[(int)date('w', strtotime($j['dato']))]++;
    $by = by_of(job_place($j)); if ($by !== '') $byer[$by] = ($byer[$by] ?? 0) + 1;
    $r = trim((string)($j['reference'] ?? '')); $r = $r !== '' ? $r : (in_array('Hjemmeside', $j['kilder'] ?? [], true) ? 'Hjemmesiden' : (!empty($j['eventzonen']) ? 'Eventzonen' : '')); if ($r !== '') $ref[$r] = ($ref[$r] ?? 0) + 1; }
  krsort($years); arsort($byer); arsort($ref);
  $bar = function (array $data, int $max = 0) { $max = $max ?: max(1, max($data ?: [1])); $o = ''; foreach ($data as $k => $v) $o .= '<div class="br"><span>'.h((string)$k).'</span><i style="width:'.round($v / $max * 100).'%"></i><b>'.h((string)$v).'</b></div>'; return $o; };
  $MDK = ['','jan','feb','mar','apr','maj','jun','jul','aug','sep','okt','nov','dec']; $WDK = ['søn','man','tir','ons','tor','fre','lør'];
  $mm = []; foreach ($months as $k => $v) $mm[$MDK[$k]] = $v; $ww = []; foreach ([1,2,3,4,5,6,0] as $k) $ww[$WDK[$k]] = $wd[$k];
  $upN = count(array_filter($up, fn($i) => $i['type'] !== 'Andet' && ($i['status'] ?? '') === 'Bekræftet')); ?>
  <h2>Statistik</h2>
  <div class="kpis"><div><b><?= count($done) ?></b><span>spillejob i alt</span></div><div><b><?= $upN ?></b><span>bekræftede kommende</span></div><div><b><?= count($polls) ?></b><span>åbne forespørgsler</span></div><div><b><?= count($byer) ?></b><span>forskellige byer</span></div></div>
  <div class="grid2">
    <div class="card"><b>Pr. år</b><?php foreach ($years as $y => $x) echo '<div class="br"><span>'.h((string)$y).'</span><i style="width:'.round($x['n'] / max(1, max(array_column($years, 'n'))) * 100).'%"></i><b>'.$x['n'].($x['kr'] > 0 ? ' · '.number_format($x['kr'], 0, ',', '.').' kr.' : '').'</b></div>'; ?></div>
    <div class="card"><b>Type</b><?= $bar($types) ?></div>
    <div class="card"><b>Måned</b><?= $bar($mm) ?></div>
    <div class="card"><b>Ugedag</b><?= $bar($ww) ?></div>
    <div class="card"><b>Hvor kommer kunderne fra?</b><?= $ref ? $bar(array_slice($ref, 0, 10, true)) : '<p class="muted small">Udfyld "Hvordan kender de os" på jobbene.</p>' ?></div>
    <div class="card"><b>Byer</b><?= $byer ? $bar(array_slice($byer, 0, 12, true)) : '<p class="muted small">Byer læses fra adressens postnummer.</p>' ?></div>
  </div>

<?php elseif ($tab === 'rk'): rk_view($items, $me); ?>

<?php elseif ($tab === 'konto'): $U = users(); $ical = $SITE_URL.'/medlemmer/ical.php?u='.rawurlencode($me).'&t='.rawurlencode($U[$me]['kal'] ?? ''); ?>
  <h2>Min konto</h2>
  <?php if (is_admin() || $me === 'meldgaard'): ?>
  <?php $osN = load('onstage', []); $osNy = $_SESSION['ny_onstage_noegle'] ?? ''; unset($_SESSION['ny_onstage_noegle']); ?>
  <div class="card" style="border-color:var(--gold)"><b>🎤 Onstage – automatisk opdatering</b>
    <p class="muted small" style="margin:6px 0 10px">Den bærbare, der kører Onstage, henter selv de nyeste sange og sætlister, hver gang den er på nettet. Det kræver en Onstage-nøgle, som kun giver adgang til at læse sange og sætlister.</p>
    <?php if ($osNy !== ''): ?><p style="margin:0 0 6px"><b>Din nye nøgle</b> (vises kun nu):</p><input readonly value="<?= h($osNy) ?>" onclick="this.select()" style="width:100%;font-family:monospace;font-size:15px"><p class="muted small" style="margin:6px 0 10px">Kopiér den og sæt den ind på Onstage-siden på den bærbare: <b>http://localhost:8080/opsaet</b>. Den gamle nøgle virker ikke længere.</p>
    <?php elseif (!empty($osN['hash'])): ?><p class="small" style="margin:0 0 10px">✅ Nøgle oprettet <?= h(dk(substr((string)$osN['oprettet'], 0, 10), false)) ?>.</p><?php endif; ?>
    <form method="post" style="display:inline" onsubmit="return <?= empty($osN['hash']) ? 'true' : "confirm('Lav en ny nøgle? Den gamle holder op med at virke, og den nye skal sættes ind i Onstage.')" ?>"><?= csrf_field() ?><input type="hidden" name="a" value="onstage_noegle"><button class="btn sec sm"><?= empty($osN['hash']) ? 'Opret Onstage-nøgle' : 'Lav ny nøgle' ?></button></form>
    <a class="btn sec sm" href="eksport.php" style="margin-left:6px">⬇ Hent manuelt</a>
  </div>
  <?php endif; ?>
  <form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="a" value="profil">
    <label>Min e-mail (forespørgsler, nye job og påmindelser)</label><input type="email" name="email" value="<?= h($U[$me]['email'] ?? '') ?>">
    <label class="chk"><input type="checkbox" name="ingen_mail" value="1" <?= !empty($U[$me]['ingen_mail']) ? 'checked' : '' ?>> Send mig ingen mails</label>
    <label>Min hjemmeadresse (bruges kun til at beregne kørsel i Regnskab – vises ikke for de andre)</label><input name="adresse" value="<?= h($U[$me]['adresse'] ?? '') ?>" placeholder="fx Bæktoftvej 15, 7400 Herning" autocomplete="street-address">
    <p><button class="btn">Gem</button></p>
  </form>
  <div class="card" id="pushcard"><b>📲 Push-beskeder på denne telefon</b>
    <p class="muted small">Få en besked på telefonen, lige så snart der kommer en forespørgsel – også når du ikke tjekker mail. Slå det til på hver telefon/iPad, du bruger.</p>
    <p class="muted small" id="pushios" hidden><b>iPhone/iPad:</b> Push virker kun, når du åbner Backstage fra <b>ikonet på hjemmeskærmen</b>. Tryk Del (□↑) → <b>Føj til hjemmeskærm</b>, åbn Backstage derfra, og kom tilbage hertil.</p>
    <p class="row"><button type="button" class="btn sm" id="pushon">Slå push til</button><button type="button" class="btn sm sec" id="pushtest" hidden>Send en test</button><button type="button" class="btn sm sec" id="pushsvar" hidden>Prøv at svare via push</button><button type="button" class="btn sm sec" id="pushoff" hidden>Slå fra på denne enhed</button></p>
    <p class="small" id="pushst"></p></div>
  <div class="card"><b>Spillejob i din egen kalender</b>
    <p class="small muted">Abonnér på dette link, så kommer alle spillejob, forespørgsler og blokeringer automatisk i din kalender på telefonen. Linket er personligt – del det ikke.</p>
    <?php if (!empty($U[$me]['kal'])): ?>
      <p class="row"><a class="btn sm" href="<?= h(preg_replace('#^https://#', 'webcal://', $ical)) ?>">📅 Abonnér på iPhone/Mac</a><a class="btn sm sec" href="https://calendar.google.com/calendar/r?cid=<?= h(rawurlencode(preg_replace('#^https://#', 'webcal://', $ical))) ?>" target="_blank" rel="noopener">Google Kalender</a></p>
      <input readonly value="<?= h($ical) ?>" onclick="this.select()">
    <?php endif; ?>
    <form method="post" style="margin-top:10px"><?= csrf_field() ?><input type="hidden" name="a" value="profil"><input type="hidden" name="email" value="<?= h($U[$me]['email'] ?? '') ?>"><?= !empty($U[$me]['ingen_mail']) ? '<input type="hidden" name="ingen_mail" value="1">' : '' ?><input type="hidden" name="ny_kal" value="1"><button class="btn sm sec"><?= empty($U[$me]['kal']) ? 'Lav kalenderlink' : 'Lav nyt link (det gamle stopper)' ?></button></form>
  </div>
  <form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="a" value="skiftkode"><b>Skift adgangskode</b>
    <label>Nuværende adgangskode</label><input type="password" name="p" autocomplete="current-password" required>
    <label>Ny adgangskode (mindst 8 tegn)</label><input type="password" name="p1" autocomplete="new-password" required>
    <label>Gentag ny adgangskode</label><input type="password" name="p2" autocomplete="new-password" required>
    <p><button class="btn">Skift adgangskode</button></p>
  </form>
  <p class="muted small">Tip: Gem siden på hjemmeskærmen (Del › Føj til hjemmeskærm), så har du den som en app.</p>

<?php elseif ($tab === 'admin' && is_admin()): $U = users(); ?>
  <h2>Admin</h2>
  <p class="row"><a class="btn" href="?ret=foresp">+ Ny forespørgsel</a><a class="btn sec" href="?ret=ny">+ Nyt bekræftet job</a><a class="btn sec" href="?t=admin&opdater=1">Hent kalendere igen</a></p>
  <details class="card" id="adresser"><summary><b>🏠 Hjemmeadresser (til kørsel i Regnskab)</b> <span class="muted small">– kun synlige for admin og den enkelte</span></summary>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="a" value="adresser"><?php foreach ($MEDLEMMER as $u => $m): ?><label><?= h($m['navn']) ?></label><input name="adr[<?= h($u) ?>]" value="<?= h($U[$u]['adresse'] ?? '') ?>"><?php endforeach; ?><p><button class="btn sm">Gem adresser</button></p></form></details>
  <?php $BX = array_merge(['pv' => 209, 'ph' => 162, 'to' => 182, 'tn' => 195], (array)(load('lysopsaetning')['box'] ?? [])); ?>
  <?php $PL = array_reverse(load('push-log')); $PA = load('push'); ?>
  <details class="card" id="pushlog"><summary><b>📲 Push – status og log</b> <span class="muted small">– hvem har push, og blev beskederne leveret</span></summary>
    <p class="small"><?php foreach ($MEDLEMMER as $u => $n): $k = count($PA[$u] ?? []); ?><?= h(fornavn($u)) ?>: <?= $k ? '✓ '.$k.' enhed'.($k > 1 ? 'er' : '') : '<span class="muted">ingen</span>' ?> &nbsp; <?php endforeach; ?></p>
    <?php if ($PL): ?><div style="overflow-x:auto"><table class="lg small"><tr><th>Tid</th><th>Til</th><th>Besked</th><th>Resultat</th></tr>
    <?php foreach (array_slice($PL, 0, 40) as $x): ?><tr><td><?= h(date('j/n H:i', strtotime($x['t']))) ?></td><td><?= h(fornavn($x['u'])) ?></td><td><?= h($x['titel']) ?></td><td><?= h(implode(' · ', array_map('push_kode_tekst', (array)$x['svar']))) ?></td></tr><?php endforeach; ?>
    </table></div><?php else: ?><p class="muted small">Ingen push sendt, siden loggen blev slået til (21/12 2026).</p><?php endif; ?>
    <p class="muted small">"leveret" betyder, at Apple/Google har modtaget beskeden. Kommer den alligevel ikke frem, så tjek Fokus/notifikationer for Backstage i telefonens indstillinger. Påmindelser sendes som mail til dem, hvor push ikke blev leveret.</p></details>
  <?php $SDL = array_merge(['parV' => '34', 'parH' => '12', 'sv' => 16, 'sf' => 55, 'bar' => 5], (array)(load('lysopsaetning')['side'] ?? [])); ?>
  <details class="card" id="sidelys"><summary><b>💡 Sidelys og LED-barer</b> <span class="muted small">– varmt lys på Christina og Kim, styrke på barerne</span></summary>
    <p class="muted small">Sidelyset står på linje med sceneforkanten, og barerne er vendt, så de 4 spots sidder forfra og bagud. De 2 forreste spots giver altid varmt hvidt på sangerne (på kryds), de 2 bagerste kører sangens farver. Hvis det er de bagerste spots, der lyser hvidt på en af siderne, så skift den sides "hvide spots" og hent lysprogrammet igen. Adresser: venstre 78, højre 57 (21 kanaler).</p>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="a" value="sidelys"><div class="grid3">
      <div><label>Venstre sidelys – hvide spots</label><select name="parV"><option value="12"<?= $SDL['parV'] === '12' ? ' selected' : '' ?>>Spot 1 og 2</option><option value="34"<?= $SDL['parV'] === '34' ? ' selected' : '' ?>>Spot 3 og 4</option></select></div>
      <div><label>Højre sidelys – hvide spots</label><select name="parH"><option value="12"<?= $SDL['parH'] === '12' ? ' selected' : '' ?>>Spot 1 og 2</option><option value="34"<?= $SDL['parH'] === '34' ? ' selected' : '' ?>>Spot 3 og 4</option></select></div>
      <div><label>Varmt hvidt på sangerne (%)</label><input type="number" min="0" max="100" name="sv" value="<?= (int)$SDL['sv'] ?>"></div>
      <div><label>Farver på de bagerste spots (%)</label><input type="number" min="0" max="100" name="sf" value="<?= (int)$SDL['sf'] ?>"></div>
      <div><label>LED-barer – samlet styrke (%)</label><input type="number" min="1" max="100" name="bar" value="<?= (int)$SDL['bar'] ?>"></div></div>
      <p><button class="btn sm">Gem sidelys</button></p></form></details>
  <details class="card" id="lysbox"><summary><b>🎯 Moving heads – bevægelsesområde</b> <span class="muted small">– opad er fint, men aldrig bagud</span></summary>
    <p class="muted small">Alle bevægelser og positioner i lysprogrammet holdes inden for disse grænser (DMX-værdier 0–255 på pan og tilt). Beams må gerne lyse opad – helt til lodret – men aldrig bagud mod bandet eller væggen. Find grænserne ved øvning: tryk "Test bevægelsesområde" i QLC+, ret tallene her, gem og start "REPLIKA lys" igen, til hjørnerne rammer rigtigt. Vores 4 MH-100 hænger med hovedet nedad på bagbroen med displayet mod publikum – derfor kan tilt (og evt. pan) være spejlvendt: står "lige op" og "lavest" omvendt, så byt tallene, så hjørnerne rammer rigtigt.</p>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="a" value="lysbox"><div class="grid3">
      <div><label>Pan – yderst til venstre (ud mod salen)</label><input type="number" min="0" max="255" name="pv" value="<?= (int)$BX['pv'] ?>"></div>
      <div><label>Pan – yderst til højre (ud mod salen)</label><input type="number" min="0" max="255" name="ph" value="<?= (int)$BX['ph'] ?>"></div>
      <div><label>Tilt – højest (højt ud mod salen, aldrig bagud)</label><input type="number" min="0" max="255" name="to" value="<?= (int)$BX['to'] ?>"></div>
      <div><label>Tilt – lavest (gulvet lige foran scenen)</label><input type="number" min="0" max="255" name="tn" value="<?= (int)$BX['tn'] ?>"></div></div>
    <div class="grid2"><div><label>Bevægelser – højest (mod loftet)</label><input type="number" min="0" max="255" name="vo" value="<?= (int)($BX['vo'] ?? (int)$BX['to']) ?>"></div>
      <div><label>Bevægelser – lavest (lige ned)</label><input type="number" min="0" max="255" name="vn" value="<?= (int)($BX['vn'] ?? ((int)$BX['tn'] + 30)) ?>"></div></div>
    <p class="muted small">Bevægelserne i sangene må gå længere ned (mod scenen) end de faste positioner – aldrig højere end "Tilt – højest", så publikum ikke får lys i øjnene. Lyser de bagud eller ned i bandet, så ret tallene her og start "REPLIKA lys" igen.</p>
      <p><button class="btn sm">Gem område</button></p></form></details>
  <?php $OPS = load('lysopsaetning'); $NV = array_replace([1 => [20, 2, 75], 2 => [25, 3, 60], 3 => [35, 5, 45], 4 => [50, 6, 30], 5 => [65, 8, 25]], (array)($OPS['niv'] ?? [])); $EK = array_replace(['Middel' => [20, 3, 30], 'Meget' => [35, 5, 15]], (array)($OPS['eks'] ?? [])); ?>
  <details class="card" id="roegniv"><summary><b>💨 Røg-niveauer</b> <span class="muted small">– hvor meget røgmaskinen giver på hvert niveau</span></summary>
    <p class="muted small">Grundniveauet kører hele aftenen: maskinen giver røg i nogle sekunder og holder pause. Rummet på jobbet vælger niveau (mindre festlokale = 2, halv idrætshal = 3, idrætshal = 4), og det kan skrues op og ned undervejs. Ekstra-røg lægges oven i på sange med Middel/Meget røg.</p>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="a" value="roegniv">
    <div style="overflow-x:auto"><table class="lg"><tr><th>Niveau</th><th>Ydelse %</th><th>Sek. tændt</th><th>Hvert sek.</th></tr>
    <?php foreach ($NV as $n => [$pp, $oo, $hh]): ?><tr><td>Røg <?= (int)$n ?></td><td><input type="number" min="0" max="100" name="p[<?= (int)$n ?>]" value="<?= (int)$pp ?>"></td><td><input type="number" min="1" max="60" name="o[<?= (int)$n ?>]" value="<?= (int)$oo ?>"></td><td><input type="number" min="5" max="600" name="h[<?= (int)$n ?>]" value="<?= (int)$hh ?>"></td></tr><?php endforeach; ?>
    <?php foreach ($EK as $k => [$pp, $oo, $hh]): ?><tr><td>Ekstra – <?= h(mb_strtolower($k)) ?></td><td><input type="number" min="0" max="100" name="ep[<?= h($k) ?>]" value="<?= (int)$pp ?>"></td><td><input type="number" min="1" max="60" name="eo[<?= h($k) ?>]" value="<?= (int)$oo ?>"></td><td><input type="number" min="5" max="600" name="eh[<?= h($k) ?>]" value="<?= (int)$hh ?>"></td></tr><?php endforeach; ?>
    </table></div><p class="muted small">Ekstra: "Ydelse %" lægges oven i rummets niveau. "Meget" giver også et kraftigt pust ved sangens start.</p><p><button class="btn sm">Gem røg-niveauer</button></p></form></details>
  <?php $IN = indst(); $gurl = $IN['google_review_url'] ?? ''; ?>
  <div class="card" id="google"><b>⭐ Google-anmeldelser</b>
    <p class="muted small">Anmeldelser på Google får REPLIKA til at ligge højere, når folk søger efter et band. Indsæt linket fra jeres Google-virksomhedsprofil (<i>"Bed om anmeldelser" → Kopiér link</i>).</p>
    <form method="post" class="row" style="gap:8px;align-items:center;flex-wrap:wrap"><?= csrf_field() ?><input type="hidden" name="a" value="google_url"><input name="url" value="<?= h($gurl) ?>" placeholder="https://g.page/r/…/review" style="flex:1;min-width:240px">
      <label class="chk"><input type="checkbox" name="auto" value="1"<?= !empty($IN['google_auto']) ? ' checked' : '' ?>> Send automatisk tak + link dagen efter et job (ikke Eventzonen-kunder)</label><button class="btn sm">Gem</button></form>
    <?php $G = array_filter(load('spillejob'), fn($x) => eventzonen_anmeldelse($x) !== ''); usort($G, fn($a, $b) => strcmp($b['dato'], $a['dato'])); if ($G): ?>
    <p class="small" style="margin-top:12px"><b>Bed dem, der har anmeldt jer på Eventzonen, om også at anmelde på Google</b> – mailen citerer deres gamle anmeldelse, så de bare kan kopiere den.</p>
    <?php foreach ($G as $x): [$gs, $gb] = google_bed_mail($x, $gurl ?: '[link]', eventzonen_anmeldelse($x)); ?>
      <details class="card" style="margin:6px 0;padding:8px 12px"><summary><?= h($x['kontakt'] ?? '') ?> · <?= h(job_title($x)) ?> · <?= h(dk($x['dato'], false)) ?> <?= !empty($x['google_bedt']) ? '<span class="tag t-Q">sendt '.h(date('j/n', strtotime($x['google_bedt']))).'</span>' : '' ?><?= empty($x['email']) ? ' <span class="muted small">(mangler e-mail)</span>' : '' ?></summary>
        <p class="small muted">Til: <?= h($x['email'] ?? '–') ?> · Emne: <?= h($gs) ?></p><pre style="white-space:pre-wrap;font:inherit;font-size:13px;background:rgba(255,255,255,.04);padding:10px;border-radius:8px"><?= h($gb) ?></pre>
        <?php if ($gurl && !empty($x['email'])): ?><form method="post" onsubmit="return confirm('Send mailen til <?= h($x['email']) ?>?')"><?= csrf_field() ?><input type="hidden" name="a" value="google_bed"><input type="hidden" name="gig" value="<?= h($x['id']) ?>"><button class="btn sm"><?= !empty($x['google_bedt']) ? 'Send igen' : 'Send mail' ?></button></form><?php endif; ?>
      </details>
    <?php endforeach; endif; ?>
  </div>
  <?php $bk = load('backup-status'); ?>
  <div class="card"><b>Backup</b>
    <p class="muted small">Backstage mailer automatisk en backup af sange, sætlister, spillejob, blokeringer og forespørgsler til <?= h($MAIL_ADMIN) ?> én gang om ugen (uden adgangskoder). <?= !empty($bk['t']) ? 'Seneste: '.h(dk(date('Y-m-d', (int)$bk['t']))).' kl. '.date('H:i', (int)$bk['t']).($bk['ok'] ? '' : ' – <b>mailen kunne ikke sendes</b>') : 'Første backup sendes, når cron-jobbet er sat op.' ?></p>
    <p class="row"><a class="btn sm" href="backup.php">⬇ Download backup nu</a></p></div>
  <div class="card"><b>Medlemmer</b>
    <?php $PUSH = load('push'); foreach ($MEDLEMMER as $k => $m): $act = !empty($U[$k]['hash']); $np = count($PUSH[$k] ?? []); ?>
      <div class="row" style="justify-content:space-between;border-top:1px solid var(--line);padding:8px 0;margin-top:8px">
        <span><?= h($m['navn']) ?> <span class="muted small">· <?= $act ? '✓ aktiv' : '✗ ikke aktiveret' ?> · <?= $np ? '📲 push på '.$np.' enhed'.($np > 1 ? 'er' : '') : 'ingen push' ?><?= !empty($U[$k]['email']) ? ' · '.h($U[$k]['email']) : ' · ingen e-mail' ?><?= !empty($m['unplugged']) ? ' · Unplugged' : '' ?><?= ($m['rolle'] ?? '') === 'admin' ? ' · admin' : '' ?></span></span>
        <form method="post" onsubmit="return confirm('Lav en ny invitationskode til <?= h($m['navn']) ?>? Den nuværende adgangskode holder op med at virke.')"><?= csrf_field() ?><input type="hidden" name="a" value="ny_invitation"><input type="hidden" name="u" value="<?= h($k) ?>"><button class="btn sec sm">Ny kode</button></form>
      </div>
    <?php endforeach; ?>
  </div>
  <form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="a" value="import">
    <b>Importér spillejob (JSON)</b><p class="muted small">Til tidligere job fra Eventzonen og andre lister. Findes jobbet allerede (samme Eventzonen-nr. eller dato + titel), bliver det opdateret.</p>
    <textarea name="json" style="min-height:140px" placeholder='[{"dato":"2025-06-14","titel":"Sommerfest","type":"Partyband","honorar":"…"}]'></textarea>
    <p><button class="btn">Importér</button></p>
  </form>
  <div class="card small"><b>Status</b><br>Simply-kalender <?= is_file(dirname(__DIR__).'/kalender-config.php') ? '✓' : '✗' ?> · Hotmail-kalender <?= !empty($HOTMAIL_ICS) ? '✓' : '– ikke sat op' ?> · Påmindelser (cron) <?= ($c = load('cron-status', null)) && isset($c['t']) ? 'kørte '.h(date('j/n H:i', (int)$c['t'])) : '– ikke kørt endnu' ?>
    <?php $ml = array_slice(load('mail-log'), -5); if ($ml): ?><br>Seneste mails: <?php foreach (array_reverse($ml) as $x) echo '<br><span class="muted">'.h(date('j/n H:i', strtotime($x['t']))).' – '.h($x['emne']).'</span>'; endif; ?></div>
<?php endif; ?>
</main>
<script>
(function(){
  const chips=[...document.querySelectorAll('.chip[data-f]')], q=document.getElementById('q'); let f='';
  function apply(){ const s=(q&&q.value||'').toLowerCase().trim();
    document.querySelectorAll('.job').forEach(c=>{ const ok=(!f||c.dataset.type===f)&&(!s||c.dataset.q.includes(s)||c.textContent.toLowerCase().includes(s)); c.style.display=ok?'':'none'; });
    document.querySelectorAll('.yr').forEach(y=>{ let n=y.nextElementSibling, any=false; while(n&&!n.classList.contains('yr')){ if(n.classList.contains('job')&&n.style.display!=='none') any=true; n=n.nextElementSibling; } y.style.display=any?'':'none'; }); }
  chips.forEach(c=>c.addEventListener('click',()=>{ chips.forEach(x=>x.classList.remove('on')); c.classList.add('on'); f=c.dataset.f; apply(); }));
  if(q) q.addEventListener('input',apply);
  const q2=document.getElementById('q2'); let rf=''; const rapply=()=>{const s=(q2.value||'').toLowerCase();document.querySelectorAll('.song').forEach(c=>c.style.display=c.dataset.q.includes(s)&&(!rf||c.dataset.in===rf||c.dataset.g===rf||c.dataset.k===rf)?'':'none')};
  if(q2){ q2.addEventListener('input',rapply); document.querySelectorAll('[data-rf]').forEach(c=>c.addEventListener('click',()=>{ document.querySelectorAll('[data-rf]').forEach(x=>x.classList.remove('on')); c.classList.add('on'); rf=c.dataset.rf; rapply(); })); }
  if(location.hash.indexOf('#sl-')===0){ const d=document.querySelector(location.hash); if(d){ d.open=true; d.scrollIntoView(); } }
  document.querySelectorAll('[data-tpl]').forEach(sel=>sel.addEventListener('change',()=>{ const src=document.getElementById('tpl-'+sel.value); if(!src) return; const t=sel.form.saetliste;
    if(t.value.trim()&&!confirm('Erstat den nuværende sætliste med "'+sel.options[sel.selectedIndex].text+'"?')){ sel.value=''; return; } t.value=src.value; t._r&&t._r(); sel.value=''; }));
  if(location.hash){ const el=document.querySelector(location.hash); if(el&&!el.classList.contains('rk')){ el.querySelectorAll('details').forEach((d,i)=>{ if(i===0) d.open=true; }); } }
})();

/* Markér tekst: Fed / Kim / Christina / Sammen – virker på hver linje i markeringen */
document.querySelectorAll('[data-wrap]').forEach(btn=>btn.addEventListener('click',()=>{ const ta=btn.form.tekst, [o,c]=btn.dataset.wrap.split('|'); let a=ta.selectionStart, z=ta.selectionEnd;
  if(a===z){ a=ta.value.lastIndexOf('\n',a-1)+1; z=ta.value.indexOf('\n',z); if(z<0) z=ta.value.length; }
  const sel=ta.value.slice(a,z).split('\n').map(l=>l.trim()?o+l+c:l).join('\n'); ta.setRangeText(sel,a,z,'select'); ta.focus(); }));
/* Konverter "akkorder over tekst" (Ultimate Guitar-format) til [G]-format */
(function(){ const b=document.getElementById('conv'); if(!b) return; const ta=b.form.tekst;
  const CH=/^[A-H](#|b)?(m|maj|min|dim|aug|sus|add|M)?\d*(sus\d|add\d|maj\d|b\d|#\d)*(\/[A-H](#|b)?)?$/;
  const isChord=l=>{ const t=l.trim().split(/\s+/).filter(Boolean); return t.length>0&&t.every(x=>CH.test(x.replace(/[()]/g,''))||/^[|x\d\/-]+$/.test(x))&&t.some(x=>CH.test(x.replace(/[()]/g,''))); };
  b.addEventListener('click',()=>{ const L=ta.value.replace(/\r/g,'').split('\n'), out=[]; let n=0;
    for(let i=0;i<L.length;i++){ const l=L[i];
      if(/^\s*\[(verse|chorus|bridge|intro|outro|solo|pre-chorus|vers|omkvæd|interlude)[^\]]*\]\s*$/i.test(l)){ out.push('# '+l.trim().replace(/^\[|\]$/g,'')); continue; }
      if(isChord(l)){ const nx=L[i+1];
        if(nx!==undefined&&nx.trim()&&!isChord(nx)){ const pos=[]; l.replace(/\S+/g,(m,p)=>{pos.push([p,m])});
          let t=nx.padEnd(Math.max(nx.length,(pos.length?pos[pos.length-1][0]:0)));
          for(let k=pos.length-1;k>=0;k--){ const [p,c]=pos[k]; t=t.slice(0,p)+'['+c+']'+t.slice(p); }
          out.push(t.replace(/\s+$/,'')); i++; n++; }
        else { out.push(l.trim().split(/\s+/).map(c=>'['+c+']').join(' ')); n++; } continue; }
      out.push(l); }
    ta.value=out.join('\n'); alert(n?('Færdig – '+n+' akkordlinjer er sat ind i teksten. Tjek resultatet og tryk Gem.'):'Fandt ingen linjer med akkorder over teksten.'); });
})();
/* Sætliste-editor: træk ☰ for at flytte, × fjerner, tilføj fra listen. Gemmes som én sang pr. linje. */
(function(){
  const SONGS=<?= json_encode(array_values(array_map(fn($s) => $s['titel'].($s['kunstner'] ? ' – '.$s['kunstner'] : ''), $SANGE)), JSON_UNESCAPED_UNICODE) ?>;
  const DUR=<?php $D = []; foreach ($SANGE as $s) if (rpm_dur($s['varighed'] ?? '')) $D[mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', '', $s['titel']))] = rpm_dur($s['varighed']); echo json_encode($D ?: new stdClass, JSON_UNESCAPED_UNICODE); ?>;
  const isBrk=l=>/^-{2,}/.test(l), lbl=l=>l.replace(/^-+\s*|\s*-+$/g,'')||'Pause';
  document.querySelectorAll('textarea[name=saetliste]').forEach(ta=>{
    ta.style.display='none'; const box=document.createElement('div'); box.className='sle'; ta.after(box);
    let L=[]; const read=()=>{ L=ta.value.split(/\r?\n/).map(x=>x.trim()).filter(Boolean); }, write=()=>{ ta.value=L.join('\n'); ta.form.classList.add('dirty'); };
    function draw(){ let n=0; box.innerHTML='<ol>'+L.map((l,i)=>'<li data-i="'+i+'" class="'+(isBrk(l)?'brk':'')+'"><span class="h" title="Træk for at flytte">☰</span><span class="n">'+(isBrk(l)?'':(++n)+'.')+'</span><span class="t">'+(isBrk(l)?'— '+esc(lbl(l))+' —':esc(l))+'</span><button type="button" class="u" title="Op">↑</button><button type="button" class="d" title="Ned">↓</button><button type="button" class="x" title="Fjern">×</button></li>').join('')+'</ol>'
      +'<div class="add"><select><option value="">+ Tilføj sang …</option>'+SONGS.filter(s=>!L.some(l=>key(l)===key(s))).map(s=>'<option>'+esc(s)+'</option>').join('')+'</select><button type="button" class="btn sm sec ap">+ Pause</button><button type="button" class="btn sm sec at">+ Andet</button></div>'
      +'<p class="small sle-sum">'+setsum()+'</p><p class="muted small">'+n+' sange. Træk i ☰ (eller brug ↑ ↓) for at flytte. Husk at trykke Gem.</p>'; }
    function setsum(){ const S=[]; let c={n:'1. sæt',t:0,k:0,u:0}; S.push(c);
      L.forEach(l=>{ if(isBrk(l)){ if(c.k+c.u){ c={n:lbl(l),t:0,k:0,u:0}; S.push(c); } else c.n=lbl(l); return; } const d=DUR[key(l).normalize('NFC')]||0; if(d){c.t+=d;c.k++;} else c.u++; });
      return S.filter(x=>x.k+x.u).map(x=>'⏱ <b>'+esc(x.n)+'</b>: '+(x.k+x.u)+' sange'+(x.t?' · ca. '+Math.round(x.t/60)+' min':'')+(x.u?' <span class="muted">('+x.u+' uden varighed)</span>':'')).join(' &nbsp;·&nbsp; '); }
    function key(s){ return s.replace(/\s+[–-]\s+.*$/,'').toLowerCase().replace(/[^\p{L}\p{N}]+/gu,''); }
    function esc(s){ return s.replace(/[&<>"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c])); }
    function mv(a,b){ if(b<0||b>=L.length) return; const [x]=L.splice(a,1); L.splice(b,0,x); write(); draw(); }
    box.addEventListener('click',e=>{ const li=e.target.closest('li'); const i=li?+li.dataset.i:-1;
      if(e.target.classList.contains('u')) mv(i,i-1); else if(e.target.classList.contains('d')) mv(i,i+1);
      else if(e.target.classList.contains('x')){ L.splice(i,1); write(); draw(); }
      else if(e.target.classList.contains('ap')){ const s=L.filter(isBrk).length+2; L.push('--- '+s+'. sæt ---'); write(); draw(); }
      else if(e.target.classList.contains('at')){ const t=prompt('Sang (fx en ønskesang, der ikke ligger i bandets sange):'); if(t&&t.trim()){ L.push(t.trim()); write(); draw(); } } });
    box.addEventListener('change',e=>{ if(e.target.tagName==='SELECT'&&e.target.value){ L.push(e.target.value); write(); draw(); } });
    let drag=null;
    box.addEventListener('pointerdown',e=>{ if(!e.target.classList.contains('h')) return; e.preventDefault(); drag=e.target.closest('li'); drag.classList.add('drag'); box.setPointerCapture(e.pointerId); });
    box.addEventListener('pointermove',e=>{ if(!drag) return; const ol=drag.parentNode; const over=[...ol.children].find(li=>{ const r=li.getBoundingClientRect(); return e.clientY<r.top+r.height/2; });
      if(over!==drag&&over!==drag.nextSibling) ol.insertBefore(drag,over||null); });
    const end=()=>{ if(!drag) return; L=[...drag.parentNode.children].map(li=>L[+li.dataset.i]); drag=null; write(); draw(); };
    box.addEventListener('pointerup',end); box.addEventListener('pointercancel',end);
    ta._r=()=>{ read(); write(); draw(); }; read(); draw();
  });
  window.addEventListener('beforeunload',e=>{ if(document.querySelector('form.dirty')){ e.preventDefault(); e.returnValue=''; } });
  document.querySelectorAll('form').forEach(f=>f.addEventListener('submit',()=>f.classList.remove('dirty')));
})();
</script>
<script>
/* Offline-backup: gem de næste spillejobs sætlister og PDF'er på enheden */
if('serviceWorker' in navigator){ navigator.serviceWorker.register('sw.js').then(()=>navigator.serviceWorker.ready).then(r=>{
  const ids=<?= json_encode(array_values(array_map(fn($j) => $j['id'], array_slice(array_filter($up, fn($j) => ($j['status'] ?? 'Bekræftet') === 'Bekræftet'), 0, 6))), JSON_UNESCAPED_UNICODE) ?>;
  const T=<?= json_encode(array_column(skabeloner(), 'id')) ?>; const u=['./?t=kom','./?t=kal','./?t=sange'];
  T.forEach(t=>u.push('scene.php?liste='+encodeURIComponent(t),'print.php?liste='+encodeURIComponent(t)));
  ids.forEach(i=>u.push('scene.php?liste='+encodeURIComponent(i),'print.php?liste='+encodeURIComponent(i)));
  r.active&&r.active.postMessage({urls:u.map(x=>new URL(x,location.href).href)}); }).catch(()=>{}); }
if(!navigator.onLine){ const m=document.createElement('div'); m.className='msg err'; m.textContent='Du er offline – viser den senest gemte version. Ændringer kan ikke gemmes, før der er net igen.'; const w=document.querySelector('main'); w&&w.prepend(m); }
</script>
<script>
/* Push-beskeder: tilmelding på denne enhed */
(function(){ const on=document.getElementById('pushon'); if(!on) return; const st=document.getElementById('pushst'), test=document.getElementById('pushtest'), off=document.getElementById('pushoff');
  const ios=/iP(hone|ad|od)/.test(navigator.userAgent)||(navigator.platform==='MacIntel'&&navigator.maxTouchPoints>1), standalone=matchMedia('(display-mode: standalone)').matches||navigator.standalone;
  const csrf=<?= json_encode($_SESSION['csrf']) ?>; const say=(t,ok)=>{ st.textContent=t; st.style.color=ok?'#62d39a':''; };
  const post=b=>fetch('push.php',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF':csrf},body:JSON.stringify(b)}).then(r=>r.json());
  const k2u=s=>{ const p='='.repeat((4-s.length%4)%4), b=atob((s+p).replace(/-/g,'+').replace(/_/g,'/')); return Uint8Array.from([...b].map(c=>c.charCodeAt(0))); };
  if(!('serviceWorker' in navigator)||!('PushManager' in window)){ on.hidden=true; if(ios&&!standalone){ document.getElementById('pushios').hidden=false; say('Åbn Backstage fra hjemmeskærmen for at slå push til.'); } else say('Denne browser understøtter ikke push-beskeder.'); return; }
  if(ios&&!standalone) document.getElementById('pushios').hidden=false;
  navigator.serviceWorker.register('sw.js').then(()=>navigator.serviceWorker.ready).then(r=>r.pushManager.getSubscription()).then(s=>{ if(s&&Notification.permission==='granted'){ post({sub:s.toJSON(),enhed:navigator.userAgent.slice(0,80),stille:1}).catch(()=>{}); on.hidden=true; test.hidden=false; off.hidden=false; document.getElementById('pushsvar').hidden=false; say('✓ Push er slået til på denne enhed.',true); } });
  on.onclick=async()=>{ try{ say('Slår til …'); const perm=await Notification.requestPermission(); if(perm!=='granted'){ say('Du skal trykke "Tillad", når telefonen spørger. Er det afvist, så slå notifikationer til for Backstage i telefonens indstillinger.'); return; }
      const r=await navigator.serviceWorker.ready; const {key}=await fetch('push.php').then(x=>x.json());
      const s=await r.pushManager.subscribe({userVisibleOnly:true,applicationServerKey:k2u(key)});
      const res=await post({sub:s.toJSON(),enhed:navigator.userAgent.slice(0,80)}); on.hidden=true; test.hidden=false; off.hidden=false; say(res.sendt?'✓ Slået til – du har fået en testbesked.':'✓ Slået til.',true);
    }catch(e){ say('Det lykkedes ikke: '+e.message); } };
  document.getElementById('pushsvar').onclick=()=>post({testsvar:1}).then(r=>say(r.sendt?'Test-forespørgsel sendt – tryk på beskeden, når den kommer, og svar. Den slettes bagefter.':'Kunne ikke sende.',!!r.sendt));
  test.onclick=()=>post({test:1}).then(r=>say(r.sendt?'Testbesked sendt – den kommer om et øjeblik.':'Kunne ikke sende testbesked.',!!r.sendt));
  off.onclick=async()=>{ const r=await navigator.serviceWorker.ready, s=await r.pushManager.getSubscription(); if(s){ await post({af:s.endpoint}); await s.unsubscribe(); } on.hidden=false; test.hidden=true; off.hidden=true; say('Push er slået fra på denne enhed.'); };
})();
</script>
</body></html>
