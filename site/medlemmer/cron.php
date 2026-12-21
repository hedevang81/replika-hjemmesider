<?php
// REPLIKA – køres hver time af Simply's cron (URL med nøgle): rykkere på "Kan du?" og påmindelser før spillejob.
declare(strict_types=1);
define('RPM', 1);
error_reporting(0); ini_set('display_errors', '0');
header('Content-Type: text/plain; charset=utf-8'); header('X-Robots-Tag: noindex');
require __DIR__.'/core.php';
if (PHP_SAPI !== 'cli' && (empty($CRON_KEY) || !hash_equals((string)$CRON_KEY, (string)($_GET['k'] ?? '')))) { http_response_code(404); exit; }
$log = []; $now = time();
$gigs = []; foreach (load('spillejob') as $j) $gigs[$j['id']] = $j;

// 1) Rykkere hver 24. time til dem, der ikke har svaret
$toSend = [];
locked(function () use (&$toSend, $gigs, $now, $TODAY) {
  $F = load('foresp');
  foreach ($F as &$p) {
    if (!empty($p['lukket']) || !empty($p['pool'])) continue;   // Open Pool: ingen rykkere
    $g = $gigs[$p['gig']] ?? null;
    if (!$g || ($g['status'] ?? '') !== 'Forespørgsel' || $g['dato'] < $TODAY) { $p['lukket'] = date('c'); continue; }
    foreach ($p['svar'] as $u => &$s) {
      if (($s['svar'] ?? null) !== null) continue;
      if ($now - (int)($s['sendt'] ?? 0) >= 24*3600 - 600 && (int)($s['rykkere'] ?? 0) < 5) { $s['sendt'] = $now; $s['rykkere'] = (int)($s['rykkere'] ?? 0) + 1; $toSend[] = [$p, $g, $u]; }
    }
    unset($s);
  }
  unset($p); save('foresp', $F);
});
foreach ($toSend as [$p, $g, $u]) { poll_mail($p, $g, $u, true); $log[] = 'Rykker til '.$u.' – '.job_title($g); }

// 2) Påmindelse 7 dage og 1 dag før bekræftede spillejob (også dem, der kun står i kalenderen)
[$items] = all_items(); $sent = load('paamindelser'); $changed = false;
foreach ($items as $j) {
  if (($j['status'] ?? 'Bekræftet') !== 'Bekræftet' || ($j['type'] ?? '') === 'Andet') continue;
  $days = (int)(new DateTime($TODAY))->diff(new DateTime($j['dato']))->format('%r%a');
  foreach ([7, 1] as $d) {
    $key = $j['id'].':'.$j['dato'].':'.$d;
    if ($days === $d && empty($sent[$key])) {
      $L = load('logistik')[$j['id']] ?? []; $lg = '';
      foreach ($L as $u => $x) $lg .= '- '.fornavn($u).': '.($x['transport'] === 'kører' ? 'kører'.($x['pladser'] ? ' (+'.$x['pladser'].' pladser)' : '') : ($x['transport'] === 'med' ? 'kører med '.fornavn($x['med']) : 'transport ikke afklaret')).(($x['udstyr'] ?? '') !== '' ? ', tager med: '.$x['udstyr'] : '')."\n";
      notify_members(members_for($j['type'] ?? 'Partyband'), $d === 1 ? '🎤 I morgen spiller vi' : '📅 Om en uge spiller vi', dk($j['dato'], false).(!empty($j['moedetid']) ? ' · mødetid '.$j['moedetid'] : '').' · '.job_title($j), $SITE_URL.'/medlemmer/?t=kom#j'.$j['id'], ($d === 1 ? 'I morgen: ' : 'Om en uge: ').job_title($j).' – '.dk($j['dato'], false),
        ($d === 1 ? "Husk spillejobbet i morgen:\n\n" : "Om en uge spiller vi:\n\n").job_summary($j).($lg !== '' ? "\nLogistik:\n".$lg : "\nHusk at skrive transport og udstyr under Logistik på medlemssiden.\n")
        ."\n".$SITE_URL.'/medlemmer/?t=kom#j'.$j['id']."\n\nREPLIKA Backstage", false);
      $sent[$key] = date('c'); $changed = true; $log[] = "Påmindelse $d dag(e) før: ".job_title($j);
    }
  }
}
if ($changed) { foreach ($sent as $k => $v) if (strtotime($v) < $now - 400*86400) unset($sent[$k]); save('paamindelser', $sent); }
// 3) Nye forespørgsler fra Eventzonen (mails i booking@-indbakken)
if (!empty($EZ_IMAP_PASS)) {
  require_once __DIR__.'/ez-mail.php';
  try {
    foreach (ez_mail_check() as $j) {
      $km = null; try { $km = ez_drive_minutes($j['sted'] ?? ''); } catch (Throwable $e) {}
      $far = $km !== null && !empty($EZ_MAX_MINUTTER) && $km > (int)$EZ_MAX_MINUTTER;   // slå filter til med $EZ_MAX_MINUTTER = 60; i config
      if ($km !== null) locked(function () use ($j, $km, $far) { $J = load('spillejob'); foreach ($J as &$x) if ($x['id'] === $j['id']) $x['noter'] = trim(($x['noter'] ?? '')."\nKøretid fra Herning: ca. $km min.".($far ? ' – over grænsen, så "Kan du?" er ikke sendt automatisk.' : '')); unset($x); save('spillejob', $J); });
      if ($km !== null) $j['noter'] = trim(($j['noter'] ?? '')."\nKøretid fra Herning: ca. $km min.");
      $pool = strpos($j['titel'], 'Open Pool') === 0;
      if ($pool) $GLOBALS['ez_pool_ny'] = true;   // Open Pool: kun besked til admin, ingen automatisk "Kan du?"
      // Kontrol mod kalenderen: er bandet allerede booket den dag (Backstage, Simply- eller Hotmail-kalenderen)?
      $optaget = []; try { [$alle] = all_items(); foreach ($alle as $x) if (($x['id'] ?? '') !== $j['id'] && ($x['status'] ?? 'Bekræftet') === 'Bekræftet' && ($x['type'] ?? '') !== 'Andet'
        && ($x['dato'] ?? '') <= $j['dato'] && ((($x['slut'] ?? '') ?: $x['dato']) >= $j['dato'])) $optaget[] = $x; } catch (Throwable $e) {}
      if ($optaget) { $far = true; $log[] = 'Eventzonen: '.$j['dato'].' er allerede booket – Kan du? ikke sendt';
        locked(function () use ($j, $optaget) { $J = load('spillejob'); foreach ($J as &$x) if ($x['id'] === $j['id']) $x['noter'] = trim(($x['noter'] ?? '')."\nOBS: Vi er allerede booket denne dag (".job_title($optaget[0]).").") ; unset($x); save('spillejob', $J); }); }
      $p = null; if ($j['dato'] >= $TODAY && !$far) { try { $p = poll_create($j, 'Eventzonen (automatisk)', $pool, admins()); } catch (Throwable $e) { $log[] = 'Kan du? kunne ikke sendes: '.$e->getMessage(); } }
      $bl = blocks_overlapping($j['dato'], $j['dato']);
      $who = ($optaget ? "\n⚠ VI ER ALLEREDE BOOKET DENNE DAG: ".implode(', ', array_map('job_title', $optaget)).". \"Kan du?\" er derfor IKKE sendt – husk at afvise kunden på Eventzonen.\n" : '')
        .($bl ? "\n⚠ Blokeret i kalenderen af: ".implode(', ', array_unique(array_map(fn($b) => fornavn($b['bruger']).(!empty($b['privat']) ? '' : ($b['grund'] ? ' ('.$b['grund'].')' : '')), $bl))).($optaget ? '' : " – de er automatisk sat til NEJ.")."\n" : "\n✓ Ingen i bandet har blokeret datoen.\n");
      foreach (admins() as $a) if (wants_mail($a)) { $mit = '';
        if ($p && array_key_exists($a, $p['svar']) && $p['svar'][$a]['svar'] === null) { [$mj, $mn] = poll_links($p, $a); $mit = "\n".($pool ? 'Dit eget svar – vil du byde ind?' : 'Dit eget svar – kan du spille?')."\nJA: $mj\nNEJ: $mn\n"; }
        rpm_mail(user_email($a), ($optaget ? 'OPTAGET – ' : ($far ? 'Langt væk – ' : ($bl ? 'Blokeret af nogle – ' : ''))).'Ny forespørgsel fra Eventzonen: '.dk($j['dato'], false).' – '.$j['titel'],
        "Hej ".fornavn($a)."\n\nDer er kommet en ny forespørgsel på Eventzonen, og den er lagt i Backstage:\n\n".job_summary($j).($j['noter'] ? "\n".$j['noter']."\n" : '').$who
        .($km !== null ? "Køretid fra Herning: ca. $km min.\n" : "Køretid fra Herning: kunne ikke beregnes ud fra stedet.\n")
        .($pool ? "\nDet er en Open Pool-forespørgsel (sendt til flere bands). Alle i bandet er orienteret og svarer kun JA, hvis de vil byde ind – der kommer ingen rykkere. Se, hvem der har meldt sig:\n".$SITE_URL.'/medlemmer/?t=kom#j'.rawurlencode($j['id'])."\n" : '')
        .($far && !$optaget ? "\nDen ligger længere fra Herning end jeres grænse, så \"Kan du?\" er IKKE sendt til bandet. Vil I alligevel byde på den, så send den her:\n".$SITE_URL.'/medlemmer/?ret='.rawurlencode($j['id'])."\n" : '')
        .($p && !$pool ? "\n\"Kan du?\" er sendt automatisk til bandet – alle får en påmindelse hver 24. time, til de har svaret. Følg svarene her:\n".$SITE_URL.'/medlemmer/?t=kom#j'.rawurlencode($j['id'])
             : ($far || $pool ? '' : "\nSend \"Kan du?\" til bandet (sæt flueben i \"Send forespørgsel\" og gem):\n".$SITE_URL.'/medlemmer/?ret='.rawurlencode($j['id'])))
        .$mit.($j['reference'] ? "\n\nSvar kunden på Eventzonen: ".preg_replace('/^.*· /', '', $j['reference']) : '')."\n\nREPLIKA Backstage"); }
      foreach (admins() as $a) { if ($p && array_key_exists($a, $p['svar']) && $p['svar'][$a]['svar'] === null) continue;
        try { rpm_push($a, ($optaget ? '⚠ OPTAGET – ' : '').'Ny forespørgsel fra Eventzonen', dk($j['dato'], false).' · '.$j['titel'], $SITE_URL.'/medlemmer/?t=kom#j'.rawurlencode($j['id'])); } catch (Throwable $e) {} }
      $log[] = 'Eventzonen: ny forespørgsel '.$j['dato'].' – '.$j['titel'];
    }
    // Kundebeskeder på Eventzonen → push til admin (mailen ligger allerede i booking@)
    foreach ($GLOBALS['ez_beskeder'] ?? [] as $b) {
      $job = null; if ($b['eventzonen'] !== '') foreach (load('spillejob') as $x) if (($x['eventzonen'] ?? '') === $b['eventzonen']) $job = $x;
      $url = $job ? $SITE_URL.'/medlemmer/?t=kom#j'.rawurlencode($job['id']) : ($b['eventzonen'] !== '' ? 'https://eventzonen.dk/artists/6596/'.(strpos($b['eventzonen'], 'op-') === 0 ? 'offers/'.substr($b['eventzonen'], 3) : 'enquiries/'.$b['eventzonen']) : $SITE_URL.'/medlemmer/');
      $titel = ($b['system'] ? '📣 Eventzonen' : '💬 Besked fra '.$b['fra']).($job ? ' · '.dk($job['dato'], false) : '');
      foreach (admins() as $a) { try { rpm_push($a, $titel, mb_strimwidth($b['tekst'] ?: 'Ny besked på Eventzonen', 0, 160, '…'), $url); } catch (Throwable $e) {} }
      $log[] = 'Eventzonen-besked fra '.$b['fra'];
    }
  } catch (Throwable $e) { $log[] = 'Eventzonen-mail: '.$e->getMessage(); }
}

// 3b) Antal Open Pool-bud tilbage på Eventzonen (hver 3. time – og med det samme, når der kommer en Open Pool)
if (!empty($EZ_WEB_PASS)) {
  require_once __DIR__.'/ez-mail.php';
  $eb = load('ez-bud');
  if (!empty($GLOBALS['ez_pool_ny']) || time() - strtotime($eb['t'] ?? '2000-01-01') >= 3 * 3600 - 300) {
    try { $r = ez_bud_check(); if ($r) $log[] = 'Eventzonen: '.$r['tekst']; } catch (Throwable $e) { $log[] = $e->getMessage(); }
  }
}

// 3c) Tak + Google-anmeldelse dagen efter et job (kun kunder med e-mail, ikke Eventzonen – de får Eventzonens egen mail)
$IN = load('indstillinger');
if (!empty($IN['google_auto']) && !empty($IN['google_review_url']) && (int)date('G') >= 10) {
  $igaar = date('Y-m-d', strtotime('-1 day')); $send = [];
  locked(function () use ($igaar, &$send) { $J = load('spillejob');
    foreach ($J as &$x) if ((($x['slut'] ?? '') ?: $x['dato']) === $igaar && ($x['status'] ?? '') === 'Bekræftet' && !empty($x['email']) && empty($x['eventzonen']) && ($x['kilde'] ?? '') !== 'Eventzonen' && empty($x['google_tak'])) { $x['google_tak'] = date('c'); $send[] = $x; }
    unset($x); save('spillejob', $J); });
  foreach ($send as $x) { [$s, $b] = google_tak_mail($x, $IN['google_review_url']); rpm_mail((string)$x['email'], $s, $b, $MAIL_FROM, $MAIL_ADMIN); $log[] = 'Google-tak sendt: '.job_title($x); }
}

// 3) Ugentlig backup af alle data på mail (uden adgangskoder)
$bk = load('backup-status');
if ($now - (int)($bk['t'] ?? 0) >= 7*86400 - 3600) {
  $json = json_encode(rpm_backup(), JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE);
  $ok = rpm_mail_attach($MAIL_ADMIN, 'REPLIKA Backstage – ugentlig backup '.date('j/n Y'),
    "Vedhæftet er en backup af REPLIKA Backstage: sange, sætlister, spillejob, blokeringer, forespørgsler og logistik.\n\nGem mailen. Skulle noget gå tabt på hjemmesiden, kan alt genskabes ud fra filen.\n\nREPLIKA Backstage", 'replika-backup-'.date('Y-m-d').'.json', $json);
  save('backup-status', ['t' => $now, 'ok' => $ok, 'bytes' => strlen($json)]); $log[] = 'Backup sendt ('.round(strlen($json)/1024).' kB)';
}
save('cron-status', ['t' => $now, 'log' => $log]);
echo "OK ".date('Y-m-d H:i')."\n".implode("\n", $log)."\n";
