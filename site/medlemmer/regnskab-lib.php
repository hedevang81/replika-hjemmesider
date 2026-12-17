<?php
// REPLIKA Backstage – regnskab: honorar pr. spillejob, fælles og egne udgifter, kørsel og bilag.
if (!defined('RPM')) { http_response_code(404); exit; }

const RK_KM_SATS = ['2025' => 3.81, '2026' => 3.94, '2027' => 4.13];   // skattefri kørselsgodtgørelse, egen bil, op til 20.000 km/år
const RK_KAT = ['Udstyr og instrumenter', 'Vedligehold og reparation', 'Strenge, stikker og forbrug', 'Scenetøj', 'Noder, musik og apps', 'Telefon og internet', 'Andet'];
const RK_SPAER = "<?php http_response_code(404); exit; ?>\n";
const RK_TYPER = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/heic' => 'heic', 'image/heif' => 'heic', 'image/gif' => 'gif', 'application/pdf' => 'pdf'];

const RK_BEF = ['2025' => [2.23, 1.12], '2026' => [3.17, 1.59], '2027' => [2.44, 1.22]];   // befordringsfradrag pr. km: 25–120 km / over 120 km pr. dag
function rk_bef_dag(float $km, string $aar): float { [$a, $b] = RK_BEF[$aar] ?? end(RK_BEF); return max(0, min($km, 120) - 24) * $a + max(0, $km - 120) * $b; }
function rk_oevested(): array { global $MEDLEMMER; $U = users(); foreach (admins() as $u) if (trim((string)($U[$u]['adresse'] ?? '')) !== '') return [$u, (string)$U[$u]['adresse']]; return ['', '']; }
/* Standardantal øvegange: Partyband hver torsdag, Unplugged hver anden mandag (til og med i dag) */
function rk_oev_std(string $aar, string $g): int { $slut = min(strtotime($aar.'-12-31'), strtotime('today')); $n = 0;
  for ($t = strtotime($aar.'-01-01'); $t <= $slut; $t += 86400) { $w = (int)date('N', $t); if ($g === 'P' && $w === 4) $n++; if ($g === 'U' && $w === 1) $n++; }
  return $g === 'U' ? intdiv($n + 1, 2) : $n; }
function rk_oev(string $aar, string $u): array {
  $R = rk_data(); $o = $R['oev'][$aar][$u] ?? []; $unpl = in_array($u, members_for('Unplugged'), true);
  $o += ['p' => rk_oev_std($aar, 'P'), 'u' => $unpl ? rk_oev_std($aar, 'U') : 0, 'km' => null, 'std' => !isset($R['oev'][$aar][$u]['p'])];
  [$host] = rk_oevested(); if ($u === $host) $o['km'] = 0.0;
  $dag = $o['km'] !== null ? 2 * (float)$o['km'] : 0.0; $o['dag'] = $dag;
  $o['fradrag'] = round(((int)$o['p'] + (int)$o['u']) * rk_bef_dag($dag, $aar), 2);
  return $o;
}
function rk_sats(string $aar): float { return RK_KM_SATS[$aar] ?? end(RK_KM_SATS); }
function rk_kr(float $v): string { $s = number_format($v, 2, ',', '.'); return (substr($s, -3) === ',00' ? substr($s, 0, -3) : $s).' kr.'; }
function rk_num($v): float { $s = trim(str_replace([' ', 'kr.', 'kr'], '', (string)$v)); if ($s === '') return 0.0;
  if (strpos($s, ',') !== false) $s = str_replace(['.', ','], ['', '.'], $s); elseif (preg_match('/^\d{1,3}(\.\d{3})+$/', $s)) $s = str_replace('.', '', $s);
  return is_numeric($s) ? round((float)$s, 2) : 0.0; }
function rk_data(): array { $R = load('regnskab'); return $R + ['job' => [], 'egne' => [], 'nr' => []]; }
function rk_bilag_dir(): string { global $DATA; return $DATA.'/bilag'; }

/* Hvem deler hvad: P = Partyband (alle), U = Unplugged (trioen) */
function rk_grupper(string $type): array { return $type === 'Hele aftenen' ? ['P', 'U'] : ($type === 'Unplugged' ? ['U'] : ['P']); }
function rk_spillere(array $r, string $g): array {
  $def = members_for($g === 'U' ? 'Unplugged' : 'Partyband');
  $s = $r['spillere'][$g] ?? null; return is_array($s) && $s ? array_values(array_intersect($def, $s)) ?: $def : $def;
}
/* Jobbets regnskab med standardværdier fra selve spillejobbet */
function rk_job(array $j, array $R): array {
  $r = $R['job'][$j['id']] ?? []; $type = $j['type'] ?? 'Partyband'; $g = rk_grupper($type);
  if (!isset($r['hon'])) { $h = kr((string)($j['honorar'] ?? '')); $r['hon'] = [$g[0] => $h]; $r['fra_job'] = $h > 0; }
  $r += ['betaling' => 'Kontant', 'modtaget' => '', 'note' => '', 'udg' => [], 'km' => [], 'bilag' => []];
  $r['grupper'] = $g; return $r;
}
/* Fordeling pr. person for ét job */
function rk_fordeling(array $j, array $r): array {
  $out = [];
  foreach ($r['grupper'] as $g) { $sp = rk_spillere($r, $g); $n = max(1, count($sp)); $h = (float)($r['hon'][$g] ?? 0);
    foreach ($sp as $u) { $out[$u]['ind'] = ($out[$u]['ind'] ?? 0) + $h / $n; } }
  foreach ($r['udg'] as $x) { $g = in_array($x['g'] ?? 'P', $r['grupper'], true) ? $x['g'] : $r['grupper'][0]; $sp = rk_spillere($r, $g); $n = max(1, count($sp));
    foreach ($sp as $u) $out[$u]['udg'] = ($out[$u]['udg'] ?? 0) + (float)$x['beloeb'] / $n; }
  foreach ($out as &$o) $o += ['ind' => 0.0, 'udg' => 0.0]; unset($o);
  return $out;
}
function rk_jobs_aar(array $items, string $aar): array {
  $js = array_values(array_filter($items, fn($i) => substr($i['dato'], 0, 4) === $aar && in_array($i['type'] ?? 'Partyband', ['Partyband', 'Unplugged', 'Hele aftenen'], true) && ($i['status'] ?? 'Bekræftet') === 'Bekræftet'));
  usort($js, fn($a, $b) => strcmp($a['dato'], $b['dato'])); return $js;
}
/* Samlet opgørelse for én person i ét år */
function rk_person(array $items, string $aar, string $u): array {
  $R = rk_data(); $o = ['job' => [], 'egne' => [], 'ind' => 0.0, 'udg' => 0.0, 'egne_sum' => 0.0, 'km' => 0, 'km_kr' => 0.0];
  foreach (rk_jobs_aar($items, $aar) as $j) { $r = rk_job($j, $R); $f = rk_fordeling($j, $r)[$u] ?? null; $km = (int)($r['km'][$u] ?? 0);
    if (!$f && !$km) continue; $f = $f ?: ['ind' => 0.0, 'udg' => 0.0];
    $o['job'][] = ['j' => $j, 'r' => $r, 'ind' => $f['ind'], 'udg' => $f['udg'], 'km' => $km];
    $o['ind'] += $f['ind']; $o['udg'] += $f['udg']; $o['km'] += $km; }
  foreach ($R['egne'] as $e) if (($e['bruger'] ?? '') === $u && substr($e['dato'], 0, 4) === $aar) { $o['egne'][] = $e; $o['egne_sum'] += (float)$e['beloeb']; }
  usort($o['egne'], fn($a, $b) => strcmp($a['dato'], $b['dato']));
  $o['km_kr'] = round($o['km'] * rk_sats($aar), 2);
  $o['resultat'] = $o['ind'] - $o['udg'] - $o['egne_sum'] - $o['km_kr'];
  return $o;
}

/* ---------- kørsel: afstand fra hjemmeadresse til spillested (OpenStreetMap) ---------- */
function rk_http_json(string $url): ?array {
  $ch = curl_init($url);
  curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_USERAGENT => 'REPLIKA-Backstage/1.0 (booking@replikapartyband.dk)', CURLOPT_HTTPHEADER => ['Accept-Language: da']]);
  $r = curl_exec($ch); $c = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
  if ($r === false || $c >= 400) return null; $j = json_decode((string)$r, true); return is_array($j) ? $j : null;
}
function rk_geo(string $adr): ?array {
  static $sidst = 0.0; $adr = trim(preg_replace('/\s+/', ' ', str_replace([', Danmark', ' Danmark'], '', $adr)));
  if ($adr === '') return null; $k = mb_strtolower($adr); $G = load('geo');
  if (isset($G[$k]) && ($G[$k]['p'] || ($G[$k]['v'] ?? 0) >= 2)) return $G[$k]['p'] ?: null;
  $forsoeg = [$adr]; $dele = array_map('trim', explode(',', $adr)); while (count($dele) > 1) { array_shift($dele); $forsoeg[] = implode(', ', $dele); }
  if (preg_match('/\b(\d{4})\s+([A-ZÆØÅ][\wæøåÆØÅ-]+)/u', $adr, $m)) { $forsoeg[] = $m[1].' '.$m[2]; $forsoeg[] = $m[2]; }
  $forsoeg = array_values(array_unique($forsoeg));
  $p = null;
  foreach ($forsoeg as $q) { $vent = 1.1 - (microtime(true) - $sidst); if ($vent > 0) usleep((int)($vent * 1e6)); $sidst = microtime(true);
    $j = rk_http_json('https://nominatim.openstreetmap.org/search?format=json&limit=1&countrycodes=dk&q='.rawurlencode($q));
    if ($j === null) return null;   // netværksfejl – gem ikke et "ikke fundet"
    if (isset($j[0]['lat'])) { $p = [(float)$j[0]['lat'], (float)$j[0]['lon']]; break; } }
  locked(function () use ($k, $p) { $G = load('geo'); $G[$k] = ['p' => $p, 't' => date('c'), 'v' => 2]; save('geo', $G); });
  return $p;
}
/* Køreafstand (km, én vej) fra hver hjemmeadresse til stedet – én forespørgsel pr. job */
function rk_afstande(array $hjem, array $til): array {
  if (!$hjem) return [];
  $us = array_keys($hjem); $c = []; foreach ($us as $u) $c[] = $hjem[$u][1].','.$hjem[$u][0]; $c[] = $til[1].','.$til[0];
  $j = rk_http_json('https://router.project-osrm.org/table/v1/driving/'.implode(';', $c).'?sources='.implode(';', array_keys($us)).'&destinations='.count($us).'&annotations=distance');
  $out = []; if (!$j || ($j['code'] ?? '') !== 'Ok') return $out;
  foreach ($us as $i => $u) { $m = $j['distances'][$i][0] ?? null; if ($m !== null) $out[$u] = $m / 1000; }
  return $out;
}

/* ---------- bilag ---------- */
function rk_upload(string $felt, string $aar, string $me): array {
  if (empty($_FILES[$felt]['name'])) return [];
  $F = $_FILES[$felt]; $n = is_array($F['name']) ? count($F['name']) : 1; $ids = []; $fejl = 0;
  $dir = rk_bilag_dir(); if (!is_dir($dir)) @mkdir($dir, 0755, true);
  if (!is_file($dir.'/.htaccess')) @file_put_contents($dir.'/.htaccess', "Require all denied\nDeny from all\n");
  for ($i = 0; $i < $n; $i++) {
    $tmp = is_array($F['tmp_name']) ? $F['tmp_name'][$i] : $F['tmp_name']; $err = is_array($F['error']) ? $F['error'][$i] : $F['error'];
    $navn = (string)(is_array($F['name']) ? $F['name'][$i] : $F['name']); $str = (int)(is_array($F['size']) ? $F['size'][$i] : $F['size']);
    if ($err === UPLOAD_ERR_NO_FILE) continue;
    if ($err !== UPLOAD_ERR_OK || !is_uploaded_file($tmp) || $str > 20 * 1024 * 1024) { $fejl++; continue; }
    $mime = function_exists('finfo_open') ? (string)finfo_file(finfo_open(FILEINFO_MIME_TYPE), $tmp) : '';
    if (!isset(RK_TYPER[$mime])) { $ext = strtolower(pathinfo($navn, PATHINFO_EXTENSION)); $mime = array_search($ext === 'jpeg' ? 'jpg' : $ext, RK_TYPER, true) ?: ''; }
    if ($mime === '' || !isset(RK_TYPER[$mime])) { $fejl++; continue; }
    $id = uid(); $raw = file_get_contents($tmp);   // gemmes bag en PHP-spærring, så filen aldrig kan hentes direkte
    if ($raw === false || file_put_contents($dir.'/'.$id.'.php', RK_SPAER.$raw) === false) { $fejl++; continue; }
    locked(function () use ($id, $aar, $me, $navn, $mime, $str) {
      $R = rk_data(); $nr = (int)($R['nr'][$aar] ?? 0) + 1; $R['nr'][$aar] = $nr; save('regnskab', $R);
      $B = load('bilag'); $B[$id] = ['nr' => $aar.'-'.str_pad((string)$nr, 3, '0', STR_PAD_LEFT), 'navn' => mb_substr($navn, 0, 120), 'type' => $mime, 'ext' => RK_TYPER[$mime], 'str' => $str, 'af' => $me, 't' => date('c')]; save('bilag', $B);
    });
    $ids[] = $id;
  }
  if ($fejl) flash($fejl.' bilag kunne ikke gemmes. Brug billede (JPG/PNG/HEIC) eller PDF under 20 MB.', 'err');
  return $ids;
}
function rk_bilag_html(array $ids, bool $slet = false, string $ref = ''): string {
  $B = load('bilag'); $o = '';
  foreach ($ids as $id) { if (!isset($B[$id])) continue; $b = $B[$id]; $url = 'bilag.php?id='.h($id);
    $o .= '<span class="bil">'.(strpos($b['type'], 'image/') === 0 && $b['ext'] !== 'heic' ? '<a href="'.$url.'" target="_blank"><img src="'.$url.'" alt="" loading="lazy"></a>' : '')
      .'<a href="'.$url.'" target="_blank">📎 B-'.h($b['nr']).'</a>'
      .($slet ? '<form method="post" onsubmit="return confirm(\'Slet bilag B-'.h($b['nr']).'?\')">'.csrf_field().'<input type="hidden" name="a" value="rk_bilag_slet"><input type="hidden" name="b" value="'.h($id).'"><input type="hidden" name="ref" value="'.h($ref).'"><button class="x" title="Slet bilag">×</button></form>' : '').'</span>'; }
  return $o;
}
function rk_fil(string $navn = 'bilag'): string {
  return '<label>Bilag</label>'.rk_filknap($navn, false);
}
function rk_filknap(string $navn = 'bilag', bool $auto = true): string {
  return '<span class="filrow"><label class="filbtn'.($auto ? ' sm' : '').'"><input type="file" name="'.$navn.'[]" accept="image/*,application/pdf" multiple data-bilag'.($auto ? ' data-auto' : '').'>📎 '.($auto ? 'Tilføj bilag' : 'Tag billede eller vælg fil').'</label><span class="filnavn muted small">'.($auto ? '' : 'Foto, PDF eller skærmprint').'</span></span>';
}

/* ---------- handlinger ---------- */
function rk_post(string $a, string $me): void {
  global $MEDLEMMER;
  $aar = preg_match('/^\d{4}$/', (string)($_POST['aar'] ?? '')) ? (string)$_POST['aar'] : date('Y');
  $back = 't=rk&aar='.$aar.(($_POST['gig'] ?? '') !== '' ? '#r'.preg_replace('/[^a-z0-9]/i', '', (string)$_POST['gig']) : '');
  $gig = preg_replace('/[^a-z0-9]/i', '', (string)($_POST['gig'] ?? ''));

  if ($a === 'rk_job' && $gig !== '') {
    $ids = rk_upload('bilag', $aar, $me);
    locked(function () use ($gig, $me, $ids, $MEDLEMMER) { $R = rk_data(); $r = $R['job'][$gig] ?? [];
      $r['hon'] = []; foreach (['P', 'U'] as $g) if (isset($_POST['hon_'.$g])) $r['hon'][$g] = rk_num($_POST['hon_'.$g]);
      $r['betaling'] = in_array($_POST['betaling'] ?? '', ['Kontant', 'Bankoverførsel', 'MobilePay', 'Ikke betalt endnu'], true) ? $_POST['betaling'] : 'Kontant';
      $r['modtaget'] = isset($MEDLEMMER[$_POST['modtaget'] ?? '']) ? (string)$_POST['modtaget'] : '';
      $r['note'] = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 500);
      foreach (['P', 'U'] as $g) if (isset($_POST['sp_'.$g])) $r['spillere'][$g] = array_values(array_filter((array)($_POST['sp_'.$g] ?? []), fn($u) => isset($MEDLEMMER[$u])));
      $r['bilag'] = array_merge($r['bilag'] ?? [], $ids); $r['af'] = $me; $r['t'] = date('c'); unset($r['fra_job']);
      $R['job'][$gig] = $r; save('regnskab', $R); });
    flash('Honorar gemt'.($ids ? ' med '.count($ids).' bilag' : '').'.'); go($back);
  }
  if ($a === 'rk_km' && $gig !== '') {
    locked(function () use ($gig, $MEDLEMMER) { $R = rk_data();
      if (isset($_POST['ture'])) $R['job'][$gig]['ture'] = max(1, min(6, (int)$_POST['ture']));
      foreach ((array)($_POST['km'] ?? []) as $u => $v) if (isset($MEDLEMMER[$u])) { $k = (int)round(rk_num($v)); $old = (int)($R['job'][$gig]['km'][$u] ?? 0);
        if ($k !== $old) unset($R['job'][$gig]['km_auto'][$u]); if ($k > 0) $R['job'][$gig]['km'][$u] = min($k, 5000); else unset($R['job'][$gig]['km'][$u]); }
      save('regnskab', $R); });
    flash('Kørsel gemt.'); go($back);
  }
  if ($a === 'rk_km_auto') {
    @set_time_limit(240); global $items;
    if (!isset($items)) [$items] = all_items();
    if ($gig !== '' && isset($_POST['ture'])) locked(function () use ($gig) { $R = rk_data(); $R['job'][$gig]['ture'] = max(1, min(6, (int)$_POST['ture'])); save('regnskab', $R); });
    $U = users(); $mangler = []; $ikke = []; $n = 0; $hjem = [];
    foreach (array_keys($MEDLEMMER) as $u) { $adr = trim((string)($U[$u]['adresse'] ?? '')); if ($adr === '') { $mangler[$u] = 1; continue; } $p = rk_geo($adr); if ($p) $hjem[$u] = $p; else $ikke[] = fornavn($u).'s hjemmeadresse'; }
    $R = rk_data(); $nyt = []; $oevkm = [];
    [$host, $oadr] = rk_oevested(); $op = $oadr !== '' ? rk_geo($oadr) : null;
    if ($op && $gig === '') { $h = array_filter($hjem, fn($u) => $u !== $host && !isset($R['oev'][$aar][$u]['km']), ARRAY_FILTER_USE_KEY); foreach (rk_afstande($h, $op) as $u => $km) $oevkm[$u] = round($km, 1); }
    foreach (rk_jobs_aar($items, $aar) as $j) { if ($gig !== '' && $j['id'] !== $gig) continue; if ($j['dato'] > date('Y-m-d') && $gig === '') continue;
      $r = rk_job($j, $R); $alle = []; foreach ($r['grupper'] as $g) $alle = array_merge($alle, rk_spillere($r, $g));
      $h = array_intersect_key($hjem, array_flip(array_unique($alle)));
      if ($gig === '') $h = array_filter($h, fn($u) => empty($r['km'][$u]), ARRAY_FILTER_USE_KEY);
      if (!$h) continue;
      $sted = job_place($j); $p = $sted !== '' ? rk_geo($sted) : null; if (!$p) { $ikke[] = job_title($j); continue; }
      $ture = max(1, (int)($R['job'][$j['id']]['ture'] ?? 2));
      foreach (rk_afstande($h, $p) as $u => $km) { $nyt[$j['id']][$u] = (int)round($km * 2 * $ture); $n++; } }
    locked(function () use ($nyt, $oevkm, $aar) { $R = rk_data(); foreach ($nyt as $id => $km) foreach ($km as $u => $v) { $R['job'][$id]['km'][$u] = $v; $R['job'][$id]['km_auto'][$u] = true; }
      foreach ($oevkm as $u => $v) $R['oev'][$aar][$u]['km'] = $v; save('regnskab', $R); });
    if ($oevkm) $n += count($oevkm);
    $msg = $n ? 'Kørsel beregnet for '.$n.' kørsler.' : 'Der var ikke noget at beregne.';
    if ($mangler) $msg .= ' Mangler hjemmeadresse (under Min konto): '.implode(', ', array_map('fornavn', array_keys($mangler))).'.';
    if ($ikke) $msg .= ' Kunne ikke finde adressen på: '.implode(', ', array_unique($ikke)).'.';
    flash($msg, $n ? 'ok' : 'err'); go($back);
  }
  if ($a === 'rk_oev') {
    locked(function () use ($aar, $MEDLEMMER) { $R = rk_data();
      foreach ((array)($_POST['oev'] ?? []) as $u => $v) if (isset($MEDLEMMER[$u])) { foreach (['p', 'u'] as $g) if (isset($v[$g])) $R['oev'][$aar][$u][$g] = max(0, min(150, (int)$v[$g]));
        if (isset($v['km']) && trim((string)$v['km']) !== '') $R['oev'][$aar][$u]['km'] = max(0, rk_num($v['km'])); }
      save('regnskab', $R); });
    flash('Øvekørsel gemt.'); go('t=rk&aar='.$aar.'#oev');
  }
  if ($a === 'rk_udg' && $gig !== '') {
    $bel = rk_num($_POST['beloeb'] ?? ''); $txt = mb_substr(trim((string)($_POST['tekst'] ?? '')), 0, 200);
    if ($bel <= 0 || $txt === '') { flash('Skriv både hvad udgiften er og beløbet.', 'err'); go($back); }
    $ids = rk_upload('bilag', $aar, $me);
    $x = ['id' => uid(), 'tekst' => $txt, 'beloeb' => $bel, 'g' => ($_POST['g'] ?? 'P') === 'U' ? 'U' : 'P', 'betalt_af' => isset($MEDLEMMER[$_POST['betalt_af'] ?? '']) ? (string)$_POST['betalt_af'] : $me, 'bilag' => $ids, 'af' => $me, 't' => date('c')];
    locked(function () use ($gig, $x) { $R = rk_data(); $R['job'][$gig]['udg'][] = $x; save('regnskab', $R); });
    flash('Fælles udgift gemt'.($ids ? '' : ' – husk at tilføje bilag').'.', $ids ? 'ok' : 'err'); go($back);
  }
  if ($a === 'rk_udg_slet' && $gig !== '') {
    $id = (string)($_POST['id'] ?? '');
    locked(function () use ($gig, $id, $me) { $R = rk_data();
      foreach (($R['job'][$gig]['udg'] ?? []) as $i => $x) if ($x['id'] === $id && ($x['af'] === $me || is_admin())) { rk_slet_filer($x['bilag'] ?? []); unset($R['job'][$gig]['udg'][$i]); }
      if (isset($R['job'][$gig]['udg'])) $R['job'][$gig]['udg'] = array_values($R['job'][$gig]['udg']); save('regnskab', $R); });
    flash('Udgiften er slettet.'); go($back);
  }
  if ($a === 'rk_egen') {
    $bel = rk_num($_POST['beloeb'] ?? ''); $txt = mb_substr(trim((string)($_POST['tekst'] ?? '')), 0, 200); $dato = (string)($_POST['dato'] ?? '');
    if ($bel <= 0 || $txt === '' || !valid_date($dato)) { flash('Udfyld dato, tekst og beløb.', 'err'); go('t=rk&aar='.$aar.'#egne'); }
    $ids = rk_upload('bilag', substr($dato, 0, 4), $me);
    $e = ['id' => uid(), 'bruger' => $me, 'dato' => $dato, 'tekst' => $txt, 'kat' => in_array($_POST['kat'] ?? '', RK_KAT, true) ? $_POST['kat'] : 'Andet', 'beloeb' => $bel, 'bilag' => $ids, 't' => date('c')];
    locked(function () use ($e) { $R = rk_data(); $R['egne'][] = $e; save('regnskab', $R); });
    flash('Udgiften er gemt'.($ids ? '' : ' – husk at tilføje bilag').'.', $ids ? 'ok' : 'err'); go('t=rk&aar='.substr($dato, 0, 4).'#egne');
  }
  if ($a === 'rk_egen_bilag') {
    $id = (string)($_POST['id'] ?? ''); $ids = rk_upload('bilag', $aar, $me);
    locked(function () use ($id, $ids, $me) { $R = rk_data(); foreach ($R['egne'] as &$e) if ($e['id'] === $id && ($e['bruger'] === $me || is_admin())) $e['bilag'] = array_merge($e['bilag'] ?? [], $ids); unset($e); save('regnskab', $R); });
    go('t=rk&aar='.$aar.'#egne');
  }
  if ($a === 'rk_udg_bilag' && $gig !== '') {
    $id = (string)($_POST['id'] ?? ''); $ids = rk_upload('bilag', $aar, $me);
    locked(function () use ($gig, $id, $ids) { $R = rk_data(); foreach (($R['job'][$gig]['udg'] ?? []) as $i => $x) if ($x['id'] === $id) $R['job'][$gig]['udg'][$i]['bilag'] = array_merge($x['bilag'] ?? [], $ids); save('regnskab', $R); });
    go($back);
  }
  if ($a === 'rk_egen_slet') {
    $id = (string)($_POST['id'] ?? '');
    locked(function () use ($id, $me) { $R = rk_data(); foreach ($R['egne'] as $i => $e) if ($e['id'] === $id && ($e['bruger'] === $me || is_admin())) { rk_slet_filer($e['bilag'] ?? []); unset($R['egne'][$i]); } $R['egne'] = array_values($R['egne']); save('regnskab', $R); });
    flash('Udgiften er slettet.'); go('t=rk&aar='.$aar.'#egne');
  }
  if ($a === 'rk_bilag_slet') {
    $b = (string)($_POST['b'] ?? ''); $B = load('bilag');
    if (isset($B[$b]) && ($B[$b]['af'] === $me || is_admin())) {
      locked(function () use ($b) { $R = rk_data();
        foreach ($R['job'] as &$r) { $r['bilag'] = array_values(array_diff($r['bilag'] ?? [], [$b])); foreach (($r['udg'] ?? []) as $i => $x) $r['udg'][$i]['bilag'] = array_values(array_diff($x['bilag'] ?? [], [$b])); } unset($r);
        foreach ($R['egne'] as &$e) $e['bilag'] = array_values(array_diff($e['bilag'] ?? [], [$b])); unset($e);
        save('regnskab', $R); rk_slet_filer([$b]); });
      flash('Bilaget er slettet.');
    } else flash('Du kan kun slette bilag, du selv har lagt ind.', 'err');
    $ref = preg_replace('/[^a-z0-9]/i', '', (string)($_POST['ref'] ?? '')); go('t=rk&aar='.$aar.($ref !== '' ? '#'.$ref : ''));
  }
}
function rk_slet_filer(array $ids): void {
  $B = load('bilag'); foreach ($ids as $id) if (isset($B[$id])) { @unlink(rk_bilag_dir().'/'.$id.'.php'); unset($B[$id]); } save('bilag', $B);
}

/* ---------- visning ---------- */
function rk_view(array $items, string $me): void {
  global $MEDLEMMER, $TODAY;
  $years = array_unique(array_merge([date('Y')], array_map(fn($i) => substr($i['dato'], 0, 4), array_filter($items, fn($i) => $i['dato'] >= '2025-01-01' && $i['dato'] <= date('Y').'-12-31'))));
  rsort($years); $aar = in_array($_GET['aar'] ?? '', $years, true) ? (string)$_GET['aar'] : date('Y');
  $R = rk_data(); $jobs = rk_jobs_aar($items, $aar); $mig = rk_person($items, $aar, $me);
  $tot = ['hon' => 0.0, 'udg' => 0.0, 'mangler' => 0, 'ubilag' => 0];
  foreach ($jobs as $j) { $r = rk_job($j, $R); $tot['hon'] += array_sum($r['hon']); foreach ($r['udg'] as $x) { $tot['udg'] += (float)$x['beloeb']; if (empty($x['bilag'])) $tot['ubilag']++; }
    if ($j['dato'] < $TODAY && (array_sum($r['hon']) <= 0 || !empty($r['fra_job']))) $tot['mangler']++; }
  echo '<h2 style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">Regnskab <select class="sm" style="width:auto" onchange="location=\'?t=rk&aar=\'+this.value">';
  foreach ($years as $y) echo '<option'.($y === $aar ? ' selected' : '').'>'.h($y).'</option>';
  echo '</select></h2>';
  echo '<p class="muted small" style="margin-top:-6px">Partyband deles ligeligt mellem de 6, Unplugged mellem trioen. Alle kan se alt, og hver laver sin egen årsopgørelse herfra.</p>';
  echo '<div class="kpis"><div><b>'.rk_kr($mig['ind']).'</b><span>min andel af honorar</span></div><div><b>'.rk_kr($mig['udg'] + $mig['egne_sum']).'</b><span>mine udgifter</span></div><div><b>'.number_format($mig['km'], 0, ',', '.').' km</b><span>kørsel = '.rk_kr($mig['km_kr']).'</span></div><div><b>'.rk_kr($mig['resultat']).'</b><span>mit resultat</span></div></div>';
  echo '<p class="row"><a class="btn sm" href="regnskab-print.php?aar='.h($aar).'&u='.h($me).'" target="_blank">📄 Min årsopgørelse '.h($aar).'</a>';
  echo '<select class="sm" style="width:auto" onchange="if(this.value)window.open(\'regnskab-print.php?aar='.h($aar).'&u=\'+this.value)"><option value="">Se en andens …</option>';
  foreach ($MEDLEMMER as $u => $m) if ($u !== $me) echo '<option value="'.h($u).'">'.h($m['navn']).'</option>';
  echo '</select><a class="btn sm sec" href="regnskab-print.php?aar='.h($aar).'&u=alle" target="_blank">Bandet samlet</a></p>';
  $Uu = users(); $udenAdr = array_filter(array_keys($MEDLEMMER), fn($u) => trim((string)($Uu[$u]['adresse'] ?? '')) === '');
  echo '<form method="post" class="row" style="align-items:center">'.csrf_field().'<input type="hidden" name="a" value="rk_km_auto"><input type="hidden" name="aar" value="'.h($aar).'"><button class="btn sm sec" onclick="this.textContent=\'Beregner – vent lidt …\'">🧭 Beregn kørsel for alle afholdte job</button><span class="muted small">Udfylder tomme km-felter ud fra hver persons hjemmeadresse og 2 ture pr. job.'.($udenAdr ? ' Mangler adresse: '.h(implode(', ', array_map('fornavn', $udenAdr))).' (Min konto).' : '').(in_array($me, $udenAdr, true) ? ' <a href="?t=konto">Tilføj din adresse</a>' : '').'</span></form>';
  if ($tot['mangler'] || $tot['ubilag']) echo '<div class="msg q">'.($tot['mangler'] ? '✏️ '.$tot['mangler'].' afholdte job mangler et bekræftet honorar. ' : '').($tot['ubilag'] ? '📎 '.$tot['ubilag'].' fælles udgifter mangler bilag.' : '').'</div>';

  echo '<h3 class="sec-h">Spillejob '.h($aar).' <span class="muted small">· '.count($jobs).' job · honorar i alt '.rk_kr($tot['hon']).' · fælles udgifter '.rk_kr($tot['udg']).'</span></h3>';
  if (!$jobs) echo '<div class="card muted">Ingen spillejob i '.h($aar).'.</div>';
  $navne = fn(array $us) => implode(', ', array_map('fornavn', $us));
  foreach ($jobs as $j) { $r = rk_job($j, $R); $id = $j['id']; $F = rk_fordeling($j, $r); $hon = array_sum($r['hon']); $udg = array_sum(array_map(fn($x) => (float)$x['beloeb'], $r['udg']));
    $type = $j['type'] ?? 'Partyband'; $tc = $type === 'Hele aftenen' ? 'Hele' : $type; $fremtid = $j['dato'] >= $TODAY;
    $status = $hon <= 0 ? '<span class="tag t-Q">mangler honorar</span>' : (!empty($r['fra_job']) ? '<span class="tag t-Q">bekræft honorar</span>' : '');
    echo '<details class="card rk" id="r'.h($id).'"><summary><span class="rkd">'.h(dk($j['dato'], false)).'</span> <span class="tag t-'.h($tc).'">'.h($type).'</span><b>'.h(job_title($j)).'</b>'.$status
      .'<span class="rkr">'.($hon > 0 ? '<span class="rks">'.rk_kr($hon).($udg > 0 ? ' <small class="muted">− '.rk_kr($udg).'</small>' : '').'</span>'.(isset($F[$me]) ? '<span class="rkm">din andel '.rk_kr($F[$me]['ind'] - $F[$me]['udg']).'</span>' : '') : '').(!empty($r['km'][$me]) ? '<span class="rkm">🚗 '.(int)$r['km'][$me].' km</span>' : '').'</span></summary>';
    if (job_place($j) !== '') echo '<div class="meta">📍 '.h(job_place($j)).($fremtid ? ' · <i>kommende job</i>' : '').'</div>';
    // honorar
    echo '<form method="post" enctype="multipart/form-data" class="rkf">'.csrf_field().'<input type="hidden" name="a" value="rk_job"><input type="hidden" name="gig" value="'.h($id).'"><input type="hidden" name="aar" value="'.h($aar).'">';
    echo '<div class="grid3">';
    foreach ($r['grupper'] as $g) echo '<div><label>Honorar '.($g === 'U' ? 'Unplugged' : 'Partyband').' (kr.)</label><input name="hon_'.$g.'" inputmode="decimal" value="'.h(($r['hon'][$g] ?? 0) > 0 ? str_replace(' kr.', '', rk_kr((float)$r['hon'][$g])) : '').'" placeholder="fx 18.000"></div>';
    echo '<div><label>Betaling</label><select name="betaling">'; foreach (['Kontant', 'Bankoverførsel', 'MobilePay', 'Ikke betalt endnu'] as $b) echo '<option'.($r['betaling'] === $b ? ' selected' : '').'>'.$b.'</option>'; echo '</select></div>';
    echo '<div><label>Modtaget af</label><select name="modtaget"><option value=""></option>'; foreach ($MEDLEMMER as $u => $m) echo '<option value="'.h($u).'"'.($r['modtaget'] === $u ? ' selected' : '').'>'.h(fornavn($u)).'</option>'; echo '</select></div></div>';
    if (!empty($r['fra_job'])) echo '<p class="muted small">Beløbet er hentet fra jobbets honorarfelt ("'.h((string)($j['honorar'] ?? '')).'"). Ret det, hvis det faktiske beløb var anderledes, og tryk Gem.</p>';
    if ($type === 'Hele aftenen') echo '<p class="muted small">Hele aftenen: Partyband-delen deles mellem de 6, Unplugged-delen mellem trioen.</p>';
    foreach ($r['grupper'] as $g) { $alle = members_for($g === 'U' ? 'Unplugged' : 'Partyband'); $sp = rk_spillere($r, $g);
      echo '<label>Spillede med ('.($g === 'U' ? 'Unplugged' : 'Partyband').') – honoraret deles mellem dem</label><div class="chips">';
      foreach ($alle as $u) echo '<label class="ck"><input type="checkbox" name="sp_'.$g.'[]" value="'.h($u).'"'.(in_array($u, $sp, true) ? ' checked' : '').'> '.h(fornavn($u)).'</label>';
      echo '</div>'; }
    echo '<label>Note</label><input name="note" value="'.h($r['note']).'" placeholder="fx kvittering underskrevet af arrangøren">';
    echo rk_fil().'<p><button class="btn sm">Gem honorar</button></p></form>';
    if (!empty($r['bilag'])) echo '<div class="bils"><span class="muted small">Bilag for honoraret:</span>'.rk_bilag_html($r['bilag'], true, 'r'.$id).'</div>';
    // fordeling
    echo '<table class="lg rkt"><tr><th>Hvem</th><th>Honorar</th><th>Fælles udg.</th><th>Netto</th><th>Km</th></tr>';
    foreach ($F as $u => $f) echo '<tr'.($u === $me ? ' class="me"' : '').'><td>'.h(fornavn($u)).'</td><td>'.rk_kr($f['ind']).'</td><td>'.($f['udg'] > 0 ? '− '.rk_kr($f['udg']) : '–').'</td><td><b>'.rk_kr($f['ind'] - $f['udg']).'</b></td><td>'.(int)($r['km'][$u] ?? 0).'</td></tr>';
    echo '</table>';
    // fælles udgifter
    echo '<h4>Fælles udgifter</h4>';
    foreach ($r['udg'] as $x) { echo '<div class="rku"><div><b>'.h($x['tekst']).'</b> · '.rk_kr((float)$x['beloeb']).' <span class="muted small">· betalt af '.h(fornavn($x['betalt_af'])).' · deles af '.h($navne(rk_spillere($r, $x['g'] ?? 'P'))).'</span></div>'
      .'<div class="bils">'.rk_bilag_html($x['bilag'] ?? [], true, 'r'.$id).(empty($x['bilag']) ? '<span class="warn small">Mangler bilag</span>' : '').'</div>'
      .'<form method="post" enctype="multipart/form-data" class="row">'.csrf_field().'<input type="hidden" name="a" value="rk_udg_bilag"><input type="hidden" name="gig" value="'.h($id).'"><input type="hidden" name="aar" value="'.h($aar).'"><input type="hidden" name="id" value="'.h($x['id']).'">'.rk_filknap().'</form>'
      .(($x['af'] === $me || is_admin()) ? '<form method="post" onsubmit="return confirm(\'Slet udgiften?\')">'.csrf_field().'<input type="hidden" name="a" value="rk_udg_slet"><input type="hidden" name="gig" value="'.h($id).'"><input type="hidden" name="aar" value="'.h($aar).'"><input type="hidden" name="id" value="'.h($x['id']).'"><button class="btn sm del">Slet</button></form>' : '').'</div>'; }
    echo '<details><summary>+ Tilføj fælles udgift</summary><form method="post" enctype="multipart/form-data">'.csrf_field().'<input type="hidden" name="a" value="rk_udg"><input type="hidden" name="gig" value="'.h($id).'"><input type="hidden" name="aar" value="'.h($aar).'">'
      .'<div class="grid3"><div><label>Hvad</label><input name="tekst" required placeholder="fx leje af lys, færge, forplejning"></div><div><label>Beløb (kr.)</label><input name="beloeb" inputmode="decimal" required></div><div><label>Betalt af</label><select name="betalt_af">';
    foreach ($MEDLEMMER as $u => $m) echo '<option value="'.h($u).'"'.($u === $me ? ' selected' : '').'>'.h(fornavn($u)).'</option>';
    echo '</select></div></div>'.(count($r['grupper']) > 1 ? '<label>Deles af</label><select name="g"><option value="P">Partyband (alle)</option><option value="U">Unplugged (trioen)</option></select>' : '<input type="hidden" name="g" value="'.$r['grupper'][0].'">')
      .rk_fil().'<p><button class="btn sm">Gem udgift</button></p></form></details>';
    // kørsel
    $alle = []; foreach ($r['grupper'] as $g) $alle = array_merge($alle, rk_spillere($r, $g)); $alle = array_values(array_unique($alle));
    echo '<details'.(isset($F[$me]) && empty($r['km'][$me]) && !$fremtid ? ' open' : '').'><summary>🚗 Kørsel (km tur-retur, kun den der kører)</summary><form method="post" class="rkkm">'.csrf_field().'<input type="hidden" name="a" value="rk_km"><input type="hidden" name="gig" value="'.h($id).'"><input type="hidden" name="aar" value="'.h($aar).'"><div class="grid3">';
    foreach ($alle as $u) echo '<div><label>'.h(fornavn($u)).(!empty($r['km_auto'][$u]) ? ' <span class="small" title="Beregnet ud fra adresser">🧭</span>' : '').'</label><input name="km['.h($u).']" inputmode="numeric" value="'.(int)($r['km'][$u] ?? 0 ?: 0).'" onfocus="if(this.value===\'0\')this.value=\'\'"></div>';
    echo '</div><div class="grid3"><div><label>Antal ture tur-retur</label><select name="ture">'; $tu = (int)($R['job'][$id]['ture'] ?? 2); for ($i = 1; $i <= 4; $i++) echo '<option value="'.$i.'"'.($i === $tu ? ' selected' : '').'>'.$i.($i === 2 ? ' (opstilling + aften)' : '').'</option>'; echo '</select></div></div>'
      .'<p class="muted small">Km er i alt for dagen, fx 2 ture: hjem → sted → hjem om formiddagen og igen om aftenen. Fradrag '.h(number_format(rk_sats($aar), 2, ',', '.')).' kr. pr. km i '.h($aar).'. Kører I sammen, skriver kun føreren km. Kørsel til øvning tæller ikke her.</p><p class="row"><button class="btn sm">Gem kørsel</button><button class="btn sm sec" name="a" value="rk_km_auto" onclick="this.textContent=\'Beregner …\'">🧭 Beregn km ud fra adresser</button></p></form></details>';
    echo '</details>'; }

  // kørsel til spillejob – samlet oversigt
  echo '<h3 class="sec-h" id="kjob">Kørsel til spillejob '.h($aar).' <span class="muted small">· '.h(number_format(rk_sats($aar), 2, ',', '.')).' kr./km</span></h3><div class="card" style="overflow-x:auto"><table class="lg rkt"><tr><th>Job</th>';
  foreach ($MEDLEMMER as $u => $m) echo '<th'.($u === $me ? ' style="color:var(--gold)"' : '').'>'.h(fornavn($u)).'</th>';
  echo '</tr>'; $sumkm = [];
  foreach ($jobs as $j) { if ($j['dato'] > $TODAY) continue; $r = rk_job($j, $R); $tu = (int)($r['ture'] ?? ($R['job'][$j['id']]['ture'] ?? 2));
    echo '<tr><td><a href="#r'.h($j['id']).'" onclick="var d=document.getElementById(\'r'.h($j['id']).'\');if(d)d.open=true">'.h(date('j/n', strtotime($j['dato']))).' '.h(mb_strimwidth(job_title($j), 0, 26, '…')).'</a> <span class="muted small">'.$tu.'×</span></td>';
    foreach ($MEDLEMMER as $u => $m) { $k = (int)($r['km'][$u] ?? 0); $sumkm[$u] = ($sumkm[$u] ?? 0) + $k; echo '<td>'.($k ? number_format($k, 0, ',', '.') : '<span class="muted">–</span>').'</td>'; }
    echo '</tr>'; }
  echo '<tr><td><b>Km i alt</b></td>'; foreach ($MEDLEMMER as $u => $m) echo '<td><b>'.number_format($sumkm[$u] ?? 0, 0, ',', '.').'</b></td>'; echo '</tr>';
  echo '<tr><td><b>Fradrag</b></td>'; foreach ($MEDLEMMER as $u => $m) echo '<td><b>'.rk_kr(round(($sumkm[$u] ?? 0) * rk_sats($aar), 2)).'</b></td>'; echo '</tr></table>';
  echo '<p class="muted small">Km tur-retur fra hver persons bopæl, 2 ture pr. job (opstilling om formiddagen + aftenen). Kører I sammen, sættes passagerens km til 0 under jobbet. Indgår i resultatet og årsopgørelsens afsnit 4.</p></div>';

  // øvekørsel
  [$host] = rk_oevested(); $sats = RK_BEF[$aar] ?? end(RK_BEF);
  echo '<h3 class="sec-h" id="oev">Kørsel til øvning '.h($aar).' <span class="muted small">· befordringsfradrag</span></h3>';
  echo '<form method="post" class="card">'.csrf_field().'<input type="hidden" name="a" value="rk_oev"><input type="hidden" name="aar" value="'.h($aar).'">';
  echo '<p class="muted small" style="margin-top:0">Partyband øver hver torsdag og Unplugged hver anden mandag'.($host ? ' hos '.h(fornavn($host)) : '').'. Det er et fast sted, så det tæller som kørsel mellem hjem og arbejde: fradrag for km over 24 pr. dag ('.h(number_format($sats[0], 2, ',', '.')).' kr./km op til 120 km, '.h(number_format($sats[1], 2, ',', '.')).' kr. derover). Antal øvegange er foreslået ud fra kalenderen – ret dem til det faktiske antal (fx aflyste øvninger og ferier).</p>';
  echo '<table class="lg rkt"><tr><th>Hvem</th><th>Km én vej</th><th>Øvegange Partyband</th><th>Øvegange Unplugged</th><th>Fradrag</th></tr>';
  foreach ($MEDLEMMER as $u => $m) { $o = rk_oev($aar, $u); $unpl = in_array($u, members_for('Unplugged'), true);
    echo '<tr'.($u === $me ? ' class="me"' : '').'><td>'.h(fornavn($u)).'</td><td>'.($u === $host ? '<span class="muted">øver hjemme</span>' : '<input name="oev['.h($u).'][km]" inputmode="decimal" value="'.h($o['km'] !== null ? str_replace('.', ',', (string)$o['km']) : '').'" style="width:80px;min-height:0;padding:5px 8px">').'</td>'
      .'<td><input name="oev['.h($u).'][p]" inputmode="numeric" value="'.(int)$o['p'].'" style="width:64px;min-height:0;padding:5px 8px"></td><td>'.($unpl ? '<input name="oev['.h($u).'][u]" inputmode="numeric" value="'.(int)$o['u'].'" style="width:64px;min-height:0;padding:5px 8px">' : '<span class="muted">–</span>').'</td>'
      .'<td><b>'.($o['km'] === null ? '<span class="muted">mangler km</span>' : ($o['fradrag'] > 0 ? rk_kr($o['fradrag']) : '0 kr.')).'</b>'.($o['km'] !== null && $o['dag'] > 0 && $o['dag'] <= 24 ? ' <span class="muted small">(under 24 km/dag)</span>' : '').'</td></tr>'; }
  echo '</table><p class="row"><button class="btn sm">Gem øvekørsel</button></p><p class="muted small">Fradraget skrives særskilt på årsopgørelsen (rubrik 51, kørsel mellem hjem og arbejde) og er ikke med i resultatet ovenfor. Har man samme dag også kørt til sit almindelige arbejde, lægges km sammen for dagen.</p></form>';

  // egne udgifter
  echo '<h3 class="sec-h" id="egne">Personlige udgifter '.h($aar).'</h3>';
  echo '<details class="card"'.(empty($mig['egne']) ? ' open' : '').'><summary><b>+ Tilføj min udgift</b> <span class="muted small">(strenge, stikker, in-ear, reparation, scenetøj …)</span></summary><form method="post" enctype="multipart/form-data">'.csrf_field().'<input type="hidden" name="a" value="rk_egen"><input type="hidden" name="aar" value="'.h($aar).'">'
    .'<div class="grid3"><div><label>Dato</label><input type="date" name="dato" value="'.h($aar === date('Y') ? $TODAY : $aar.'-12-31').'" required></div><div><label>Beløb (kr.)</label><input name="beloeb" inputmode="decimal" required></div><div><label>Kategori</label><select name="kat">';
  foreach (RK_KAT as $k) echo '<option>'.h($k).'</option>';
  echo '</select></div></div><label>Hvad</label><input name="tekst" required placeholder="fx nye strenge, Elixir 10-46">'.rk_fil().'<p><button class="btn sm">Gem udgift</button></p></form></details>';
  $alleEgne = array_values(array_filter($R['egne'], fn($e) => substr($e['dato'], 0, 4) === $aar)); usort($alleEgne, fn($a, $b) => strcmp($b['dato'], $a['dato']));
  $per = []; foreach ($alleEgne as $e) $per[$e['bruger']][] = $e;
  if (!$per) echo '<div class="card muted small">Ingen personlige udgifter registreret for '.h($aar).' endnu.</div>';
  uksort($per, fn($a, $b) => ($a === $me ? -1 : ($b === $me ? 1 : strcmp($a, $b))));
  foreach ($per as $u => $es) { $sum = array_sum(array_map(fn($e) => (float)$e['beloeb'], $es));
    echo '<details class="card"'.($u === $me ? ' open' : '').'><summary><b>'.h(navn($u)).'</b> <span class="muted small">· '.count($es).' udgifter · '.rk_kr($sum).'</span></summary>';
    foreach ($es as $e) { $kan = $e['bruger'] === $me || is_admin();
      echo '<div class="rku"><div><span class="muted small">'.h(dk($e['dato'], false)).'</span> <b>'.h($e['tekst']).'</b> · '.rk_kr((float)$e['beloeb']).' <span class="muted small">· '.h($e['kat']).'</span></div><div class="bils">'.rk_bilag_html($e['bilag'] ?? [], $kan, 'egne').(empty($e['bilag']) ? '<span class="warn small">Mangler bilag</span>' : '').'</div>';
      if ($kan) echo '<form method="post" enctype="multipart/form-data" class="row">'.csrf_field().'<input type="hidden" name="a" value="rk_egen_bilag"><input type="hidden" name="aar" value="'.h($aar).'"><input type="hidden" name="id" value="'.h($e['id']).'">'.rk_filknap().'</form>'
        .'<form method="post" onsubmit="return confirm(\'Slet udgiften og dens bilag?\')">'.csrf_field().'<input type="hidden" name="a" value="rk_egen_slet"><input type="hidden" name="aar" value="'.h($aar).'"><input type="hidden" name="id" value="'.h($e['id']).'"><button class="btn sm del">Slet</button></form>';
      echo '</div>'; }
    echo '</details>'; }
  echo '<p class="muted small" style="margin-top:18px">Bilag gemmes sikkert bag login og nummereres automatisk (B-'.h($aar).'-001 osv.). Gem regnskabet i mindst 5 år. Backstage er et hjælpeværktøj – placeringen på årsopgørelsen afgør hver enkelt selv, evt. med en revisor.</p>';
  ?>
<style>
.rk summary{display:flex;flex-wrap:wrap;align-items:center;gap:6px 8px;cursor:pointer;list-style:none}.rk summary::-webkit-details-marker{display:none}.rkd{color:var(--mut);font-size:13px;min-width:64px}.rkr{margin-left:auto;display:flex;flex-direction:column;align-items:flex-end;line-height:1.3}.rks{font-weight:700;white-space:nowrap}.rkm{font-size:12.5px;color:var(--gold);white-space:nowrap}
.grid2>*,.grid3>*{min-width:0}input[type=date]{-webkit-appearance:none;appearance:none;min-width:0;max-width:100%;display:block;min-height:44px;text-align:left}input:not([type=checkbox]):not([type=file]),select{min-height:44px}.ck input{min-height:0}
.filrow{display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin:4px 0}.filbtn{position:relative;display:inline-flex;align-items:center;gap:6px;margin:0;padding:10px 14px;border:1px dashed var(--gold);border-radius:10px;color:var(--gold);font-size:14px;font-weight:600;cursor:pointer}.filbtn.sm{padding:5px 10px;font-size:13px}.filbtn input{position:absolute;inset:0;opacity:0;width:100%;height:100%;cursor:pointer}
.rk[open]>summary{margin-bottom:8px}.rk h4{margin:14px 0 6px;font-size:14px;color:var(--gold)}.rkt{font-size:13px}.rkt td,.rkt th{text-align:right;white-space:nowrap;padding:5px 4px}.rkt td:first-child,.rkt th:first-child{text-align:left}.rkt tr.me td{color:var(--gold)}
.chips{display:flex;flex-wrap:wrap;gap:6px}.ck{display:inline-flex;align-items:center;gap:6px;margin:0;padding:5px 10px;border:1px solid var(--line);border-radius:999px;color:var(--txt);font-size:13px}.ck input{width:auto}
.bils{display:flex;flex-wrap:wrap;gap:8px;margin:8px 0}.bil{display:inline-flex;align-items:center;gap:6px;background:#0f0d15;border:1px solid var(--line);border-radius:10px;padding:4px 8px;font-size:13px}.bil img{width:38px;height:38px;object-fit:cover;border-radius:6px;display:block}.bil form{display:inline}.bil .x{background:none;border:0;color:var(--red);font-size:17px;cursor:pointer;padding:0 2px}
.rku{border-top:1px solid var(--line);padding:8px 0;display:flex;flex-direction:column;gap:4px}.rku form.row{display:flex;gap:6px;align-items:center}.rku input[type=file]{padding:6px;font-size:12.5px}.warn.small{font-size:12px}
</style>
<script>
(function(){
  // Gør store fotos mindre før upload (hurtigere på mobil), og send bilag med det samme, når de vælges på en eksisterende udgift
  function shrink(f){ return new Promise(function(res){ if(!/^image\/(jpeg|png|webp)$/.test(f.type)||f.size<1500000) return res(f);
    var img=new Image(),u=URL.createObjectURL(f); img.onload=function(){ var m=2200,s=Math.min(1,m/Math.max(img.width,img.height)),c=document.createElement('canvas'); c.width=Math.round(img.width*s); c.height=Math.round(img.height*s);
      c.getContext('2d').drawImage(img,0,0,c.width,c.height); URL.revokeObjectURL(u); c.toBlob(function(b){ res(b?new File([b],f.name.replace(/\.\w+$/,'')+'.jpg',{type:'image/jpeg'}):f); },'image/jpeg',.82); };
    img.onerror=function(){res(f)}; img.src=u; }); }
  var h=location.hash.slice(1),el=h&&document.getElementById(h); if(el&&el.tagName==='DETAILS'){el.open=true;setTimeout(function(){el.scrollIntoView({block:'start'})},50);}
  document.querySelectorAll('input[data-bilag]').forEach(function(inp){ inp.addEventListener('change', function(){
    var fs=[].slice.call(inp.files||[]); if(!fs.length) return;
    var nv=inp.closest('.filrow')&&inp.closest('.filrow').querySelector('.filnavn'); if(nv) nv.textContent=inp.hasAttribute('data-auto')?'Sender …':fs.map(function(f){return f.name}).join(', ');
    Promise.all(fs.map(shrink)).then(function(out){ try{ var dt=new DataTransfer(); out.forEach(function(f){dt.items.add(f)}); inp.files=dt.files; }catch(e){}
      if(inp.hasAttribute('data-auto')) inp.form.submit(); }); }); });
})();
</script>
<?php
}
