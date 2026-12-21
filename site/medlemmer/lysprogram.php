<?php
// REPLIKA Backstage – bygger lysprogrammet til QLC+ (REPLIKA lys.qxw) ud fra lyset pr. sang, sætlisten og rummet.
// ?job=<id> bruger jobbets sætliste og "lys i rummet". Uden job: Standard-sætlisten.
// Adgang: loggede medlemmer eller Onstage-nøglen (så den bærbare kan hente den selv).
declare(strict_types=1);
define('RPM', 1);
error_reporting(0); ini_set('display_errors', '0');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: private, no-store');
require __DIR__.'/core.php';
require __DIR__.'/session.php';
$noegle = (string)($_SERVER['HTTP_X_ONSTAGE_NOEGLE'] ?? '');
$nInfo = load('onstage', []);
$viaNoegle = $noegle !== '' && !empty($nInfo['hash']) && hash_equals((string)$nInfo['hash'], hash('sha256', $noegle));
if (!me() && !$viaNoegle) { http_response_code($noegle !== '' ? 403 : 302); if ($noegle === '') header('Location: ./'); exit; }
session_write_close();

// Faste DMX-adresser (aflæst på lamperne 21/12 2026 – ændres ikke, så myDMX GO stadig virker som reserve).
// Rækkefølge: fra venstre mod højre, som bandet står og kigger ud mod publikum.
const LP_BARS = [[0, 'LED-bar venstre forreste', 171], [1, 'LED-bar venstre bagerste', 207], [2, 'LED-bar højre bagerste', 135], [3, 'LED-bar højre forreste', 99]];   // ADJ UB 12H, 36 kanaler (6 sektioner × RGBWA+UV, ingen master)
const LP_HEADS = [[4, 'Moving head venstre yderst (nr. 4 fra højre)', 43], [5, 'Moving head nr. 3 fra højre', 29], [6, 'Moving head nr. 2 fra højre', 15], [7, 'Moving head højre yderst (nr. 1 fra højre)', 1]];   // Stairville MH-100 Beam, 14 kanaler
const LP_RAGE = [8, 'Røgmaskine Rage 1000LED', 243];   // 6 kanaler: røg, master, R, G, B, strobe
const LP_SIDES = [[9, 'Sidelys venstre (CLMPAR3)', 78, 'V'], [10, 'Sidelys højre (CLMPAR3)', 57, 'H']];   // Cameo CLMPAR3, 21 kanaler (4 spots × RGBW)
// Kanaler pr. lampe
function lp_uhvid(array $c): array { $w = (int)($c[3] ?? 0); if ($w > 0 && $c[0] + $c[1] + $c[2] === 0) { $c[0] = $c[1] = $c[2] = (int)round($w * 0.6); } $c[3] = 0; return $c; }   // LED-barerne bruger ikke den hvide LED (for skarp) – rent hvidt blandes af RGB
function lp_bar(array $c6, int $lvl, bool $hvid = false): array { global $SIDE; if (!$hvid) { $c6 = lp_uhvid($c6); $lvl = (int)round($lvl * max(1, min(100, (int)($SIDE['bar'] ?? 5))) / 100); } $v = []; for ($sec = 0; $sec < 6; $sec++) foreach ($c6 as $k => $x) $v[$sec * 6 + $k] = (int)round($x * $lvl / 255); return $v; }   // samme farve i alle 6 sektioner
function lp_barS(array $sek, int $lvl): array { global $SIDE; $lvl = (int)round($lvl * max(1, min(100, (int)($SIDE['bar'] ?? 5))) / 100); $v = [];   // én farve (LP_C-navn) eller null (slukket) pr. sektion
  for ($sec = 0; $sec < 6; $sec++) { $c = $sek[$sec] === null ? [0, 0, 0, 0, 0, 0] : lp_uhvid(LP_C[$sek[$sec]]); foreach ($c as $k => $x) $v[$sec * 6 + $k] = (int)round($x * $lvl / 255); } return $v; }
function lp_hv(int $dim, array $rgbw): array { return [5 => $dim, 6 => $rgbw[0], 7 => $rgbw[1], 8 => $rgbw[2], 9 => $rgbw[3]]; }   // MH-100: 5 dimmer, 6–9 RGBW
function lp_side(?int $forPct, ?array $bagRgbw, int $bagPct = 0, string $side = 'V'): array {   // forreste 2 spots: varmt hvidt på sangerne – bagerste 2: farve
  global $SIDE; $v = [0 => 0, 1 => 255, 2 => 0, 19 => 0, 20 => 0];
  $front = ($SIDE['par'.$side] ?? '12') === '34' ? [2, 3] : [0, 1]; $bag = array_values(array_diff([0, 1, 2, 3], $front));
  if ($forPct !== null) foreach ($front as $sp) { $f = $forPct / 100; foreach ([255, 95, 25, 0] as $k => $x) $v[3 + $sp * 4 + $k] = (int)round($x * $f); }
  if ($bagRgbw !== null) foreach ($bag as $sp) foreach ($bagRgbw as $k => $x) $v[3 + $sp * 4 + $k] = (int)round($x * $bagPct / 100);
  return $v;
}
const LP_C = [ // R,G,B,W,Amber,UV
  'rød' => [255,0,0,0,0,0], 'hvid' => [0,0,0,255,0,0], 'varm hvid' => [0,0,0,180,140,0], 'gul' => [255,150,0,0,90,0],
  'varm gul' => [255,120,0,0,160,0], 'orange' => [255,60,0,0,140,0], 'rav' => [90,20,0,0,255,0], 'guld' => [255,110,0,0,200,0],
  'pink' => [255,0,110,0,0,0], 'neon pink' => [255,0,150,0,0,90], 'magenta' => [255,0,255,0,0,0], 'lilla' => [120,0,255,0,0,70],
  'blå' => [0,0,255,0,0,0], 'dyb blå' => [0,0,255,0,0,60], 'turkis' => [0,210,160,0,0,0], 'cyan' => [0,255,255,0,0,0], 'grøn' => [0,255,0,0,0,0],
];

/* ---------- Hvilke sætlister ---------- */
$SANGE = load('sange'); $SAET = load('saetlister');
$byKey = []; $byId = [];
foreach ($SANGE as $s) { $byKey[mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', '', $s['titel']))] = $s; $byId[$s['id']] = $s; }
function lp_entries(string $txt, array $byKey): array {
  $out = [];
  foreach (preg_split('/\r?\n/', $txt) as $l) { $l = trim($l); if ($l === '') continue;
    if (preg_match('/^-{2,}\s*(.*?)\s*-*$/u', $l, $m)) { $out[] = ['saet' => $m[1] ?: 'Pause']; continue; }
    $t = preg_replace('/\s+[–-]\s+.*$/u', '', $l); $k = mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', '', $t));
    $out[] = ['sang' => $byKey[$k] ?? ['titel' => $t]]; }
  return $out;
}
$tpls = skabeloner(); $unplTpl = null; foreach ($tpls as $t) if (($t['band'] ?? '') === 'Unplugged') { $unplTpl = $t; break; }
$job = null; $jobId = (string)($_GET['job'] ?? '');
if ($jobId !== '') { [$items] = all_items(); $alle = array_merge(load('spillejob'), $items);
  if ($jobId === 'naeste') {   // næste bekræftede spillejob fra i dag (bruges af genvejen på den bærbare)
    $kand = array_filter($alle, fn($j) => (string)($j['dato'] ?? '') >= date('Y-m-d') && in_array($j['type'] ?? 'Partyband', ['Partyband', 'Unplugged', 'Hele aftenen'], true) && ($j['status'] ?? 'Bekræftet') === 'Bekræftet');
    usort($kand, fn($a, $b) => strcmp((string)$a['dato'], (string)$b['dato'])); $job = $kand[0] ?? null; $jobId = $job ? (string)$job['id'] : '';
  } else foreach ($alle as $j) if ((string)$j['id'] === $jobId) { $job = $j; break; } }
$rum = $job ? (load('lysjob')[$jobId] ?? []) : [];
$niveau = max(30, min(100, (int)($rum['lys'] ?? 100)));   // dæmper KUN LED-barerne – alt andet kører fuld styrke
// Røg: rummet giver et grundniveau (1–5), som kører hele aftenen; sange med Middel/Meget giver ekstra. 'Hånd' = kun skyder/pust.
const LP_RUM = ['Lille' => ['Mindre festlokale', 2], 'HalvHal' => ['Halv idrætshal', 3], 'Hal' => ['Idrætshal', 4], 'Hånd' => ['Røg i hånden', 0], 'Ingen' => ['Ingen røg', 0]];
$roegRum = (string)($rum['roeg'] ?? 'Lille'); if ($roegRum === 'Normal' || $roegRum === 'Halv') $roegRum = 'Hånd'; if (!isset(LP_RUM[$roegRum])) $roegRum = 'Lille';
$pauseFarve = in_array($rum['pause'] ?? '', ['Blå', 'Varm', 'REPLIKA'], true) ? $rum['pause'] : 'Blå';
$OPS = load('lysopsaetning');
$NIV = array_replace([1 => [20, 2, 75], 2 => [25, 3, 60], 3 => [35, 5, 45], 4 => [50, 6, 30], 5 => [65, 8, 25]], array_map(fn($a) => array_map('intval', (array)$a), (array)($OPS['niv'] ?? [])));   // [ydelse %, sek. tændt, hvert sek.]
$SIDE = array_merge(['parV' => '34', 'parH' => '12', 'sv' => 16, 'sf' => 55, 'bar' => 5], (array)($OPS['side'] ?? []));   // sidelys: hvilket spot-par er forrest, % varmt hvidt på sangerne, % farver
$EKS = array_replace(['Middel' => [20, 3, 30], 'Meget' => [35, 5, 15]], array_map(fn($a) => array_map('intval', (array)$a), (array)($OPS['eks'] ?? [])));   // [+ydelse %, sek. tændt, hvert sek.]
$lister = [];
if ($job) {
  $txt = (string)($SAET[$jobId] ?? '');
  $unpl = ($job['type'] ?? '') === 'Unplugged';
  if (trim($txt) === '') $txt = $unpl && $unplTpl ? (string)($SAET[$unplTpl['id']] ?? '') : (string)($SAET['standard'] ?? '');
  $lister[] = [job_title($job).' · '.dk((string)$job['dato'], false), lp_entries($txt, $byKey)];
}
if (!$job || ($job['type'] ?? '') !== 'Unplugged') $lister[] = ['Partyband – Standard', lp_entries((string)($SAET['standard'] ?? ''), $byKey)];
if ($unplTpl && (!$job || ($job['type'] ?? '') !== 'Unplugged')) $lister[] = ['Unplugged', lp_entries((string)($SAET[$unplTpl['id']] ?? ''), $byKey)];

/* ---------- Byggeklodser ---------- */
$X = []; $fid = 0; $fuld = []; $forrige = [];
$q = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES | ENT_XML1, 'UTF-8');
function lp_farver(string $f): array {
  $f = mb_strtolower(trim($f));
  $faste = ['replika' => ['neon pink', 'gul'], 'flerfarvet' => ['magenta', 'cyan', 'gul', 'grøn'], 'blå' => ['blå', 'dyb blå'], 'rød' => ['rød', 'orange'], 'varm hvid' => ['varm hvid', 'rav']];
  if (isset($faste[$f])) return $faste[$f];
  $out = [];
  foreach (preg_split('/\s*[\/,+&]\s*|\s+og\s+/u', $f) as $p) { $p = trim($p); if ($p === '') continue;
    if (isset(LP_C[$p])) { $out[] = $p; continue; }
    $w = preg_split('/\s+/u', $p); $w = end($w);
    if (isset(LP_C[$w])) $out[] = $w; }
  if (!$out) $out = ['lilla', 'gul'];
  if (count($out) === 1) $out[] = $out[0] === 'rav' ? 'varm hvid' : 'rav';
  return $out;
}
function lp_head(string $c): array { [$r, $g, $b, $w, $a, $u] = LP_C[$c]; return [min(255, $r + $a), min(255, $g + intdiv($a, 3)), min(255, $b + intdiv($u, 2)), $w]; }
function lp_scene(string $name, string $path, array $vals, int $fade = 0): int {
  global $X, $fid, $q; $i = $fid++;
  $s = ' <Function ID="'.$i.'" Type="Scene" Name="'.$q($name).'" Path="'.$q($path).'">'."\n".'  <Speed FadeIn="'.$fade.'" FadeOut="0" Duration="0"/>'."\n";
  foreach ($vals as [$fx, $chv]) $s .= '  <FixtureVal ID="'.$fx.'">'.implode(',', array_map(fn($c, $v) => $c.','.$v, array_keys($chv), $chv)).'</FixtureVal>'."\n";
  $X[] = $s.' </Function>'; return $i;
}
function lp_chaser(string $name, string $path, array $steps, int $fadein = 0, int $dur = 1000, bool $perStep = false, bool $loop = true, int $stepFade = 0): int {
  global $X, $fid, $q; $i = $fid++; $m = $perStep ? 'PerStep' : 'Common';
  $s = ' <Function ID="'.$i.'" Type="Chaser" Name="'.$q($name).'" Path="'.$q($path).'">'."\n".'  <Speed FadeIn="'.$fadein.'" FadeOut="0" Duration="'.$dur.'"/>'."\n  <Direction>Forward</Direction>\n  <RunOrder>".($loop ? 'Loop' : 'SingleShot')."</RunOrder>\n".'  <SpeedModes FadeIn="'.$m.'" FadeOut="'.$m.'" Duration="'.$m.'"/>'."\n";
  foreach (array_values($steps) as $n => $st) { [$f, $hold, $note] = array_pad((array)$st, 3, null);
    $s .= '  <Step Number="'.$n.'" FadeIn="'.$stepFade.'" Hold="'.(int)$hold.'" FadeOut="0"'.($note ? ' Note="'.$q($note).'"' : '').'>'.$f.'</Step>'."\n"; }
  $X[] = $s.' </Function>'; return $i;
}
function lp_coll(string $name, string $path, array $fs): int {
  global $X, $fid, $q; $i = $fid++;
  $s = ' <Function ID="'.$i.'" Type="Collection" Name="'.$q($name).'" Path="'.$q($path).'">'."\n";
  foreach (array_values($fs) as $n => $f) $s .= '  <Step Number="'.$n.'">'.$f.'</Step>'."\n";
  $X[] = $s.' </Function>'; return $i;
}
// Sikkert bevægelsesområde for moving heads (måles på bagbroen og gemmes i Backstage under Admin).
// Opad til lodret er tilladt (fx søjler lige op), men aldrig bagud mod bandet/væggen.
$BOX = array_merge(['pv' => 209, 'ph' => 162, 'to' => 182, 'tn' => 195], array_map('intval', (array)(load('lysopsaetning')['box'] ?? [])));
function lp_x(float $f): int { global $BOX; return (int)round($BOX['pv'] + max(0, min(1, $f)) * ($BOX['ph'] - $BOX['pv'])); }   // 0 = venstre, 1 = højre
function lp_y(float $f): int { global $BOX; return (int)round($BOX['to'] + max(0, min(1, $f)) * ($BOX['tn'] - $BOX['to'])); }   // 0 = øverst, 1 = nederst
function lp_efx(string $name, string $algo, float $fw, float $fh, float $fy = 0.5, int $dur = 4000, array $offs = [0, 0, 0, 0], array $dirs = ['Forward', 'Forward', 'Forward', 'Forward'], ?array $zone = null): int {
  global $X, $fid, $q, $BOX; $i = $fid++;
  $fy = max($fh / 2, min(1 - $fh / 2, $fy));   // hold hele figuren inde i området
  // Bevægelser må gå fra helt op mod loftet til lige ned (udvidet ift. det kalibrerede område for faste positioner)
  [$vo, $vn] = $zone ?? [(int)($BOX['vo'] ?? $BOX['to']), (int)($BOX['vn'] ?? ($BOX['tn'] + 30))];   // må gerne skyde lidt længere ned (scenen) end de faste positioner
  $w = (int)floor(abs($BOX['ph'] - $BOX['pv']) / 2 * $fw); $h = (int)floor(abs($vn - $vo) / 2 * $fh);
  $xoff = lp_x(0.5); $yoff = (int)round($vo + $fy * ($vn - $vo));
  $s = ' <Function ID="'.$i.'" Type="EFX" Name="'.$q($name).'" Path="Moving heads">'."\n";
  foreach (LP_HEADS as $n => [$fx]) $s .= "  <Fixture>\n   <ID>$fx</ID>\n   <Head>0</Head>\n   <Mode>0</Mode>\n   <Direction>{$dirs[$n]}</Direction>\n   <StartOffset>{$offs[$n]}</StartOffset>\n  </Fixture>\n";
  $s .= "  <PropagationMode>Parallel</PropagationMode>\n".'  <Speed FadeIn="0" FadeOut="0" Duration="'.$dur.'"/>'."\n  <Direction>Forward</Direction>\n  <RunOrder>Loop</RunOrder>\n  <Algorithm>$algo</Algorithm>\n  <Width>$w</Width>\n  <Height>$h</Height>\n  <Rotation>0</Rotation>\n  <StartOffset>0</StartOffset>\n  <IsRelative>0</IsRelative>\n";
  $s .= "  <Axis Name=\"X\">\n   <Offset>$xoff</Offset>\n   <Frequency>1</Frequency>\n   <Phase>90</Phase>\n  </Axis>\n  <Axis Name=\"Y\">\n   <Offset>$yoff</Offset>\n   <Frequency>1</Frequency>\n   <Phase>0</Phase>\n  </Axis>\n";
  $X[] = $s.' </Function>'; return $i;
}
// Moving heads: positionskanalen 2 (hastighed) = 90, så de glider i stedet for at springe
$pos = fn(string $name, array $pts) => lp_scene($name, 'Moving heads', array_map(fn($h, $p) => [$h[0], [0 => $p[0], 2 => $p[1]]], LP_HEADS, $pts));   // 14 kanaler: 0 pan, 2 tilt
// Bevægelser: [algoritme, bredde, højde, lodret midte, varighed ms, forskydning pr. head, retning pr. head] – brug hele området, også op/ned
$EFXDEF = [
  'Vifte'   => ['Line', 1.0, 1.0, 0.5, 4000, [0, 60, 120, 180]],                                     // skrå vifte: ud over salen og ned mod gulvet
  'Kryds'   => ['Line', 0.8, 1.0, 0.5, 4000, [0, 0, 0, 0], ['Forward', 'Backward', 'Forward', 'Backward']],   // beams krydser hinanden på skrå
  'Sweep'   => ['Line', 1.0, 0.6, 0.6, 7000, [0, 30, 60, 90]],
  'Cirkel'  => ['Circle', 0.6, 1.0, 0.5, 4000, [0, 90, 180, 270]],
  'Nik'     => ['Line', 0.05, 1.0, 0.5, 3000, [0, 90, 180, 270]],                                    // op/ned i bølge hen over heads
  'Bølger'  => ['Eight', 0.8, 1.0, 0.5, 9000, [0, 45, 90, 135]],
  'Søgelys' => ['Circle', 1.0, 0.8, 0.6, 7000, [0, 90, 180, 270]],
  'Rolig'   => ['Circle', 0.3, 0.6, 0.5, 12000, [0, 90, 180, 270]],
];
$efxNavn = ['Søgelys' => 'Søgelys (salen)', 'Rolig' => 'Rolig bevægelse'];
$MOV = []; foreach ($EFXDEF as $n => $d) $MOV[$n] = lp_efx($efxNavn[$n] ?? $n, $d[0], $d[1], $d[2], $d[3], $d[4], $d[5], $d[6] ?? ['Forward', 'Forward', 'Forward', 'Forward']);
// Loftzonen: beams oppe i loftet over publikum. Skift mellem gulv og loft sker med slukkede heads ("move in black")
$LOFT = (isset($BOX['la'], $BOX['lb']) && $BOX['la'] > 0 && $BOX['lb'] > 0) ? [min($BOX['la'], $BOX['lb']), max($BOX['la'], $BOX['lb'])] : null;
$LOFTEFX = []; $SORT = [];
if ($LOFT) {
  $LOFTEFX = ['Loft – vifte' => lp_efx('Loft – vifte', 'Line', 1.0, 1.0, 0.5, 4000, [0, 60, 120, 180], ['Forward', 'Forward', 'Forward', 'Forward'], $LOFT),
              'Loft – cirkel' => lp_efx('Loft – cirkel', 'Circle', 0.8, 1.0, 0.5, 4000, [0, 90, 180, 270], ['Forward', 'Forward', 'Forward', 'Forward'], $LOFT),
              'Loft – kryds' => lp_efx('Loft – kryds', 'Line', 0.9, 1.0, 0.5, 4000, [0, 0, 0, 0], ['Forward', 'Backward', 'Forward', 'Backward'], $LOFT)];
  $mid = (int)round(($LOFT[0] + $LOFT[1]) / 2); $gmid = lp_y(0.5);
  $SORT['op'] = lp_scene('Slukket på vej op i loftet', 'Moving heads', array_map(fn($h) => [$h[0], [0 => lp_x(0.5), 2 => $mid, 5 => 0]], LP_HEADS));
  $SORT['ned'] = lp_scene('Slukket på vej ned', 'Moving heads', array_map(fn($h) => [$h[0], [0 => lp_x(0.5), 2 => $gmid, 5 => 0]], LP_HEADS));
  $SORT['taend'] = lp_scene('Heads tændes igen', 'Moving heads', array_map(fn($h) => [$h[0], [5 => 255]], LP_HEADS), 300);
}
$efxHurtig = [];   // hurtigere udgave i takt til upbeat-sange (cache pr. bevægelse og tempo)
function lp_efx_tempo(string $mv, int $bpm): ?int { global $EFXDEF, $efxHurtig, $MOV;
  if (!isset($EFXDEF[$mv]) || $bpm < 112 || in_array($mv, ['Rolig', 'Søgelys', 'Bølger'], true)) return null;
  $takter = $mv === 'Sweep' ? 2 : 1; $dur = (int)round($takter * 4 * 60000 / $bpm); $k = $mv.'@'.$dur; $d = $EFXDEF[$mv];
  return $efxHurtig[$k] ??= lp_efx($mv.' – hurtig ('.$bpm.' BPM)', $d[0], $d[1], $d[2], $d[3], $dur, $d[5], $d[6] ?? ['Forward', 'Forward', 'Forward', 'Forward']); }
$taktEfx = [$MOV['Vifte'], $MOV['Kryds'], $MOV['Cirkel']];
$MOV['Søjler'] = $pos('Søjler lige op', array_map(fn($f) => [lp_x($f), lp_y(0)], [0.35, 0.45, 0.55, 0.65]));
$MOV['Publikum'] = $pos('Lys på publikum', array_map(fn($f) => [lp_x($f), lp_y(0.9)], [0.2, 0.4, 0.6, 0.8]));
$MOV['Spot'] = $pos('Spot på sangeren', array_fill(0, 4, [lp_x(0.5), lp_y(0.6)]));
// Test af området: alle beams kører rundt i hjørnerne (hvidt), så grænserne kan tjekkes
$hj = []; foreach (['øverst venstre' => [0, 0], 'øverst højre' => [1, 0], 'nederst højre' => [1, 1], 'nederst venstre' => [0, 1]] as $nv => [$fx2, $fy2])
  $hj[] = [lp_scene('Område – '.$nv, 'Moving heads/Test', array_map(fn($h) => [$h[0], [0 => lp_x($fx2), 2 => lp_y($fy2), 4 => 30, 12 => 0] + lp_hv(255, [0, 0, 0, 255])], LP_HEADS)), 2500];
$TEST = lp_chaser('Test: bevægelsesområde', 'Moving heads/Test', $hj, 0, 1000, true);
// Grundlys: shutter/strobe-kanaler, som sangene ikke rører – så Strobe kan lægges oven på en sang
$GRUND = lp_scene('Grundlys (shutter åben + varmt lys på sangerne)', 'Effekter', array_merge(array_map(fn($h) => [$h[0], [4 => 30, 10 => 0, 11 => 0, 12 => 0, 13 => 0]], LP_HEADS), [[LP_RAGE[0], [5 => 0]]], array_map(fn($sd) => [$sd[0], lp_side((int)$SIDE['sv'], null, 0, $sd[3])], LP_SIDES)));   // 4 = pan/tilt-hastighed: lidt dæmpet, så beams glider ved skift
$RON = lp_scene('Røg – pust (fuld)', 'Røg', [[LP_RAGE[0], [0 => 255]]]); $ROFF = lp_scene('Røg – stop', 'Røg', [[LP_RAGE[0], [0 => 0]]]);
$grund = LP_RUM[$roegRum][1]; $auto = $roegRum !== 'Hånd' && $roegRum !== 'Ingen';
$roegScene = fn(int $pct) => lp_scene('Røg '.$pct.' %', 'Røg', [[LP_RAGE[0], [0 => (int)round(max(0, min(100, $pct)) * 2.55)]]]);
$RNIV = [];   // grundniveauer 1–5 (kører hele aftenen, også mellem sangene)
if ($auto) foreach ($NIV as $n => [$pct, $on, $hver]) $RNIV[$n] = lp_chaser('Røg – niveau '.$n, 'Røg', [[$roegScene($pct), max(1, $on) * 1000], [$ROFF, max(1, $hver - $on) * 1000]], 0, 1000, true);
$REKS = [];   // ekstra røg på udvalgte sange, afstemt efter rummets niveau
if ($auto && $grund) { $bp = $NIV[$grund][0];
  foreach ($EKS as $k => [$plus, $on, $hver]) { $st = [];
    if ($k === 'Meget') $st[] = [$roegScene(min(100, $bp + $plus + 15)), ($on + 2) * 1000];
    $st[] = [$ROFF, max(1, $hver - $on) * 1000]; $st[] = [$roegScene(min(100, $bp + $plus)), max(1, $on) * 1000];
    $REKS[$k] = lp_chaser('Røg – ekstra '.mb_strtolower($k), 'Røg', $st, 0, 1000, true); } }
$roegMaks = $roegRum === 'Hånd' ? 255 : 0;   // skyder kun i 'Røg i hånden'
$m75 = (int)round(0.75 * 255 * $niveau / 100);
$alleBar = fn(array $v) => array_map(fn($b) => [$b[0], $v], LP_BARS);
$UV = lp_scene('UV-øjeblik', 'Effekter', array_merge($alleBar(lp_bar([0, 0, 0, 0, 0, 255], $m75)), array_map(fn($h) => [$h[0], lp_hv(0, [0, 0, 0, 0])], LP_HEADS), array_map(fn($sd) => [$sd[0], [1 => 0]], LP_SIDES)));
// Strobe (hold S): moving heads strober med deres egen kanal; LED-barerne (ingen strobe-kanal i 36-kanals tilstand) giver et hvidt blitz-hit
$STROBE = lp_scene('Strobe', 'Effekter', array_merge($alleBar(lp_bar([0, 0, 0, 255, 0, 0], $m75, true)), array_map(fn($h) => [$h[0], lp_hv(255, [0, 0, 0, 255]) + [12 => 120]], LP_HEADS)));
// Pauselys: alt dæmpet til ca. 28 %, roligt – vælges pr. job (standard blå) og kan skiftes i QLC+
$PT = ['Blå' => ['blå', 'dyb blå'], 'Varm' => ['rav', 'varm gul'], 'REPLIKA' => ['neon pink', 'gul']];
$PAUSER = [];
$lpPause = function (string $pn, string $suf) use ($PT, $MOV) { $pc = $PT[$pn]; $pd = 72; $vals = [];
  foreach (LP_BARS as $bi => [$fx]) $vals[] = [$fx, lp_bar(LP_C[$pc[$bi % 2]], $pd)];
  foreach (LP_HEADS as $hi => [$fx]) { $hc = lp_head($pc[($hi + 1) % 2]); $vals[] = [$fx, [4 => 30, 12 => 0] + lp_hv($pd, $hc)]; }
  foreach (LP_SIDES as $si => [$fx, , , $sd]) $vals[] = [$fx, lp_side(0, lp_head($pc[$si % 2]), 28, $sd)];
  $rc = lp_head($pc[0]); $vals[] = [LP_RAGE[0], [1 => $pd, 2 => $rc[0], 3 => $rc[1], 4 => $rc[2], 5 => 0]];
  return lp_coll('Pauselys – '.$pn.$suf, 'Effekter', [lp_scene('Pauselys '.$pn.' (28 %)'.$suf, 'Effekter', $vals, 3000), $MOV['Søjler']]); };   // pause: heads står stille højt ude i salen
// Knapperne og sætlisten har hver deres kopi – ellers stopper QLC+'s solo-gruppe sætlisten, når pausen starter fra den
foreach (array_keys($PT) as $pn) $PAUSER[$pn] = $lpPause($pn, ' (knap)');
$PAUSE = $lpPause($pauseFarve, '');

/* ---------- Demo-lysshow: alle farver, regnbue der løber hen over LED-barerne, skiftende bevægelser ---------- */
$regn = ['rød', 'orange', 'gul', 'grøn', 'turkis', 'cyan', 'blå', 'lilla', 'magenta', 'pink'];
$demoSteps = [];
foreach ($regn as $i => $_) { $vals = [];
  foreach (LP_BARS as $bi => [$fx]) { $v = []; for ($sec = 0; $sec < 6; $sec++) { $c = lp_uhvid(LP_C[$regn[($i + $sec + $bi * 2) % count($regn)]]); foreach ($c as $k => $x) $v[$sec * 6 + $k] = (int)round($x * $m75 / 255 * (int)$SIDE['bar'] / 100); } $vals[] = [$fx, $v]; }
  foreach (LP_HEADS as $hi => [$fx]) $vals[] = [$fx, lp_hv(255, lp_head($regn[($i + $hi * 3) % count($regn)]))];
  foreach (LP_SIDES as $si => [$fx, , , $sd]) $vals[] = [$fx, lp_side(null, lp_head($regn[($i + 5 + $si * 2) % count($regn)]), (int)$SIDE['sf'], $sd)];
  $demoSteps[] = [lp_scene('Demo – regnbue '.($i + 1), 'Demo', $vals, 250), 0]; }
$demoFarver = lp_chaser('Demo – regnbue', 'Demo', $demoSteps, 250, 600);
$demoBev = lp_chaser('Demo – bevægelser', 'Demo', array_map(fn($m) => [$MOV[$m], 8000], ['Vifte', 'Kryds', 'Cirkel', 'Bølger', 'Sweep', 'Søgelys']), 0, 8000, true);
$DEMO = lp_coll('Demo – lysshow i alle farver', 'Demo', [$GRUND, $demoFarver, $demoBev]);

/* ---------- Sange ---------- */
$lavet = [];
function lp_bpm(array $s): int { $b = (int)preg_replace('/\D.*$/', '', trim((string)($s['tempo'] ?? ''))); return ($b < 50 || $b > 220) ? 120 : $b; }
function lp_sang(array $s, string $path, int $bpmFra = 0): array {   // $bpmFra: tempo fra forrige sang ved direkte overgang
  global $MOV, $niveau, $fuld, $lavet, $GRUND, $roegMaks, $REKS, $auto, $SIDE;
  $k = (($s['id'] ?? '') ?: 'x'.md5($s['titel'])).($bpmFra ? '@'.$bpmFra : ''); if (isset($lavet[$k])) return $lavet[$k];
  $titel = (string)$s['titel']; $l = isset($s['id']) ? rpm_lys($s) : [];
  if (!$l) $l = ['p' => 'Pop', 'f' => 'REPLIKA', 't' => 'Blød', 'r' => 'Ingen', 'v' => 65, 'm' => 'Rolig', 'x' => ''];
  $t = in_array($l['t'], ['Fuld', 'Blød', 'Fast'], true) ? $l['t'] : 'Blød';
  $cols = lp_farver((string)$l['f']);
  if ($t === 'Fuld') {   // tone-i-tone (fx magenta/lilla) ses næsten ikke skifte – giv en tydelig kontrastfarve
    $grp = fn($c) => in_array($c, ['rød', 'orange', 'rav', 'guld', 'gul', 'varm gul', 'varm hvid'], true) ? 'varm' : (in_array($c, ['pink', 'neon pink', 'magenta', 'lilla'], true) ? 'pink' : (in_array($c, ['blå', 'dyb blå', 'turkis', 'cyan'], true) ? 'blå' : $c));
    $g = array_unique(array_map($grp, $cols));
    if (count($g) === 1) $cols[] = ['varm' => 'lilla', 'pink' => 'cyan', 'blå' => 'rav'][$g[0]] ?? 'lilla'; }
  $master = (int)round(min(75, (int)($l['v'] ?: 75)) / 100 * 255 * $niveau / 100);
  $hdim = 255;   // moving heads kører altid fuld styrke – kun LED-barerne dæmpes
  $looks = [];
  // Variation mellem sangene: hver sang får sit eget mønster på barer, heads og bagerste sidespots (fast pr. titel)
  global $LOFT; $loftK = $LOFT && $t === 'Fuld' && $l['m'] !== 'Spot';   // loftzone: dimmeren styres af bevægelserne (slukket under skift)
  $hs = abs(crc32($titel)); $bpmS = $bpmFra ?: lp_bpm($s);
  if ($t === 'Fuld') { $barStil = [1, 3, 4][$hs % 3]; $headStil = 1 + $hs % 2; $sideStil = 1 + intdiv($hs, 3) % 2; }      // festsange: striber/halve/prikker, heads i flere farver
  elseif ($t === 'Fast') { $barStil = [2, 1][$hs % 2]; $headStil = $hs % 2 ? 2 : 0; $sideStil = 1; }                        // faste looks: rolige mønstre
  else { $barStil = [0, 2][$hs % 2]; $headStil = 0; $sideStil = 0; }                                                         // rolige sange: hele/halve barer, heads samlet
  global $forrige; if (($forrige['bar'] ?? -1) === $barStil) $barStil = $t === 'Fuld' ? [1, 3, 4][(array_search($barStil, [1, 3, 4], true) + 1) % 3] : ($barStil === 0 ? 2 : 0);   // nyt barmønster ift. forrige sang
  $forrige['bar'] = $barStil;
  $K = count($cols); $cf = fn($i) => $cols[(($i % $K) + $K) % $K];
  $pulser = $t === 'Fuld' ? [0, 1] : [-1];
  foreach ($cols as $n => $c) foreach ($pulser as $p) { $vals = []; $pp = max(0, $p);
    foreach (LP_BARS as $bi => [$fx]) {
      $bl = ($p < 0 || $bi % 2 === $p || $barStil >= 3) ? $master : (int)round($master * 0.15);
      switch ($barStil) {
        case 0: $sek = array_fill(0, 6, $cf($n + $bi)); break;                                          // hele baren i én farve, nabobarer forskellige
        case 1: $sek = array_map(fn($x) => $cf($n + $x + $pp), range(0, 5)); break;                       // striber i sangens farver
        case 2: $sek = array_map(fn($x) => $x < 3 ? $cf($n + $bi) : $cf($n + $bi + 1), range(0, 5)); break; // øverste/nederste halvdel i hver sin farve
        case 3: $sek = array_map(fn($x) => (($x < 3) xor ($pp === 1) xor ($bi % 2 === 1)) ? $cf($n) : null, range(0, 5)); break;  // halve barer der skifter op/ned
        default: $sek = array_map(fn($x) => ($x + $bi + $n + $pp) % 2 === 0 ? $cf($n + $bi) : null, range(0, 5)); }  // prikker/hver anden sektion
      $vals[] = [$fx, lp_barS($sek, $bl)]; }
    foreach (LP_HEADS as $hi => [$fx]) {
      $hcN = $headStil === 0 ? $cf($n + 1) : ($headStil === 1 ? $cf($n + $hi + 1) : (($hi === 0 || $hi === 3) ? $cf($n) : $cf($n + 1)));
      $hd = ($l['m'] === 'Spot' && $hi !== 1) ? 0 : (($p < 0 || $hi % 2 === $p) ? $hdim : 70); $hv = lp_hv($hd, lp_head($hcN)); if ($loftK) unset($hv[5]); $vals[] = [$fx, $hv]; }
    foreach (LP_SIDES as $si => [$fx, , , $sd]) {
      $scN = $sideStil === 0 ? $cf($n + $si + $pp) : ($sideStil === 1 ? $cf($n + 1) : $cf($n + $si + 1 + $pp));
      $vals[] = [$fx, lp_side(null, lp_head($scN), (int)$SIDE['sf'], $sd)]; }
    $rc = lp_head($c); $vals[] = [LP_RAGE[0], [1 => 255, 2 => $rc[0], 3 => $rc[1], 4 => $rc[2]]];
    $looks[] = lp_scene($titel.' – farve '.($n + 1).($p > 0 ? 'b' : ''), $path.'/Farver', $vals, $t === 'Fuld' ? 0 : 1500); }
  if ($t !== 'Fast') {   // variation i styrke: ét "dyk" pr. runde – festsange: heads slukker et øjeblik og barerne går næsten ned; rolige sange: lyset ånder ud
    $vals = [];
    foreach (LP_BARS as $bi => [$fx]) $vals[] = [$fx, lp_barS(array_fill(0, 6, $cols[$bi % count($cols)]), (int)round($master * ($t === 'Fuld' ? 0.15 : 0.35)))];
    if (!$loftK) foreach (LP_HEADS as $hi => [$fx]) $vals[] = [$fx, lp_hv($t === 'Fuld' ? 0 : 60, lp_head($cols[0]))];
    foreach (LP_SIDES as $si => [$fx, , , $sd]) $vals[] = [$fx, lp_side(null, lp_head($cols[($si + 1) % count($cols)]), (int)round((int)$SIDE['sf'] * 0.4), $sd)];
    $looks[] = lp_scene($titel.' – dyk', $path.'/Farver', $vals, $t === 'Fuld' ? 0 : 1500); }
  $bpm = $bpmFra ?: lp_bpm($s);
  if ($t === 'Fuld') { $look = lp_chaser($titel.' – lys (Fuld)', $path, $looks, 300, (int)round(4 * 60000 / $bpm)); $fuld[] = $look; }   // ét skift pr. takt – ser rigtigt ud, selvom tempoet varierer
  elseif ($t === 'Blød') $look = lp_chaser($titel.' – lys (Blød)', $path, $looks, 2500, 5000);
  else $look = $looks[0];
  $mv = (string)$l['m'];
  $bpm = $bpmFra ?: lp_bpm($s); $hs = abs(crc32($titel));
  if ($t === 'Fuld' && in_array($mv, ['Rolig', 'Søjler', 'Publikum', 'Ingen', ''], true))   // festsange: bevægelse efter tempo
    $mv = $bpm >= 125 ? ['Kryds', 'Cirkel', 'Vifte', 'Nik'][$hs % 4] : ['Sweep', 'Bølger', 'Vifte', 'Nik'][$hs % 4];
  elseif ($t !== 'Fuld' && in_array($mv, ['Rolig', 'Søjler', 'Ingen', ''], true))             // rolige sange: langsom, men forskellig bevægelse
    $mv = ['Rolig', 'Søgelys', 'Publikum-rolig'][$hs % 3];
  global $forrige, $LOFT, $LOFTEFX, $SORT; $alt = $t === 'Fuld' ? ($bpm >= 125 ? ['Kryds', 'Nik', 'Cirkel', 'Vifte', 'Sweep'] : ['Nik', 'Sweep', 'Bølger', 'Vifte', 'Kryds']) : ['Rolig', 'Søgelys', 'Publikum-rolig', 'Publikum'];
  if (($forrige['mv'] ?? '') === $mv) foreach ($alt as $a) if ($a !== $mv && isset($MOV[$a])) { $mv = $a; break; }   // aldrig samme bevægelse to sange i træk
  $forrige['mv'] = $mv;
  $efx = $t === 'Fuld' ? lp_efx_tempo($mv, $bpm) : null;   // upbeat: bevægelsen følger tempoet (én runde pr. takt)
  $hoved = $efx ?? ($MOV[$mv] ?? $MOV['Rolig']);
  if (in_array($mv, ['Spot', 'Publikum', 'Søjler'], true)) $bev = $hoved;   // faste positioner står stille med vilje
  else {   // liv i lyset: hovedbevægelsen skifter undervejs med en op/ned-bevægelse (loft ↔ gulv)
    $takt = (int)round(4 * 60000 / max(60, $bpm));
    if ($t === 'Fuld') { $op = $mv === 'Nik' ? 'Cirkel' : 'Nik'; $opF = lp_efx_tempo($op, $bpm) ?? $MOV[$op];
      if ($LOFT) {   // gulv → (slukket) → loft → (slukket) → gulv
        $lf = array_values($LOFTEFX)[abs(crc32($titel)) % count($LOFTEFX)];
        $bev = lp_chaser($titel.' – bevægelser', $path, [[$hoved, 8 * $takt], [$opF, 4 * $takt], [$SORT['op'], 900], [$lf, 8 * $takt], [$SORT['ned'], 900]], 0, 1000, true); }
      else $bev = lp_chaser($titel.' – bevægelser', $path, [[$hoved, 8 * $takt], [$opF, 4 * $takt], [$hoved, 8 * $takt], [$MOV['Bølger'], 4 * $takt]], 0, 1000, true); }
    else $bev = lp_chaser($titel.' – bevægelser', $path, [[$hoved, 20000], [$MOV['Bølger'], 12000]], 0, 1000, true); }
  $parts = [$GRUND, $look, $bev]; if ($loftK) $parts[] = $SORT['taend'];   // heads tændt hele sangen – de slukkede skift ligger oven på if (isset($REKS[$l['r']])) $parts[] = $REKS[$l['r']];
  $note = $l['p'].' · '.$t.(isset($REKS[$l['r']]) ? ' · 💨 ekstra røg ('.mb_strtolower((string)$l['r']).')' : (($roegMaks && in_array($l['r'], ['Middel', 'Meget'], true)) ? ' · 💨 røg: '.mb_strtolower((string)$l['r']).' (i hånden)' : '')).($l['x'] ? ' – '.$l['x'] : '');
  return $lavet[$k] = [lp_coll($titel, $path, $parts), $note];
}
// Mellem sange: roligt lys i næste sangs farver (dæmpet), beams glider langsomt over publikum, ingen røg
$mellem = [];
function lp_mellem(array $s): int {
  global $mellem, $GRUND, $MOV, $niveau, $SIDE;
  $k = ($s['id'] ?? '') ?: 'x'.md5((string)$s['titel']); if (isset($mellem[$k])) return $mellem[$k];
  $l = isset($s['id']) ? rpm_lys($s) : []; $cols = lp_farver((string)($l['f'] ?? 'REPLIKA'));
  $m = (int)round(0.45 * 255 * $niveau / 100); $vals = [];
  foreach (LP_BARS as $bi => [$fx]) $vals[] = [$fx, lp_bar(LP_C[$cols[$bi % count($cols)]], $m)];
  foreach (LP_HEADS as $hi => [$fx]) { $hc = lp_head($cols[($hi + 1) % count($cols)]); $vals[] = [$fx, lp_hv(255, $hc)]; }
  foreach (LP_SIDES as $si => [$fx, , , $sd]) $vals[] = [$fx, lp_side(null, lp_head($cols[$si % count($cols)]), (int)$SIDE['sf'], $sd)];
  $sc = lp_scene('Mellem → '.$s['titel'], 'Mellem sange', $vals, 2000);
  return $mellem[$k] = lp_coll('Mellem sange → '.$s['titel'], 'Mellem sange', [$GRUND, $sc, $MOV['Publikum-rolig']]);
}
$MOV['Publikum-rolig'] = lp_efx('Rolig over publikum', 'Line', 0.8, 0, 0.85, 14000, [0, 90, 180, 270]);
$cue = [];
foreach ($lister as [$navn, $entries]) { $steps = []; $entries = array_values($entries); $holdBpm = 0;
  foreach ($entries as $ix => $e) {
    if (isset($e['saet'])) { $steps[] = [$PAUSE, 4294967294, 'Pause – '.$e['saet']]; $holdBpm = 0; continue; }
    lp_mellem($e['sang']);   // altid med: Onstage viser sangens rolige mellem-lys, når der bladres på iPad'en
    [$c, $note] = lp_sang($e['sang'], 'Sange', $holdBpm); $steps[] = [$c, 4294967294, $note.($holdBpm ? ' (holder rytmen fra forrige sang)' : '')];
    $lyNu = isset($e['sang']['id']) ? rpm_lys($e['sang']) : []; $holdBpm = !empty($lyNu['g']) ? ($holdBpm ?: lp_bpm($e['sang'])) : 0;
    $nx = $entries[$ix + 1] ?? null; $ly = isset($e['sang']['id']) ? rpm_lys($e['sang']) : [];
    if ($nx && isset($nx['sang']) && !empty($ly['e'])) $steps[] = [lp_mellem($nx['sang']), 4294967294, '… mellem sange (næste: '.$nx['sang']['titel'].')']; }
  if ($steps) $cue[$navn] = lp_chaser('Sætliste – '.$navn, 'Sætlister', $steps, 0, 1000, true, false, 2500); }

/* ---------- Virtual Console ---------- */
$app = fn($bg = 'Default', $fg = 'Default', $st = 'None') => "<Appearance>\n <FrameStyle>$st</FrameStyle>\n <ForegroundColor>$fg</ForegroundColor>\n <BackgroundColor>$bg</BackgroundColor>\n <BackgroundImage>None</BackgroundImage>\n <Font>Default</Font>\n</Appearance>";
$argb = fn($h) => (string)hexdec('ff'.$h);
$wid = 0; $V = []; $S = [];
$cueW = count($cue) > 2 ? [[10, 340], [360, 320], [690, 260]] : [[10, 520], [540, 410]];
$i = 0; foreach ($cue as $navn => $ch) { [$x, $w] = $cueW[$i] ?? [10, 300];
  $k = $i === 0 ? ["<Next>\n<Key>Space</Key>\n</Next>", "<Previous>\n<Key>Backspace</Key>\n</Previous>", "<Playback>\n<Key>Return</Key>\n</Playback>", "<Stop>\n<Key>Shift+Return</Key>\n</Stop>"] : ['<Next/>', '<Previous/>', '<Playback/>', '<Stop/>'];
  $S[] = '<CueList Caption="'.$q($navn).($i === 0 ? ' (næste: mellemrum)' : '').'" ID="'.(++$wid).'">'."\n".'<WindowState Visible="True" X="'.$x.'" Y="10" Width="'.$w.'" Height="440"/>'."\n".$app('Default', 'Default', 'Sunken')."\n<Chaser>$ch</Chaser>\n<NextPrevBehavior>0</NextPrevBehavior>\n".implode("\n", $k)."\n</CueList>"; $i++; }
$btn = function (array &$to, string $cap, int $f, int $x, int $y, string $act, string $bg, string $key, int $w = 150, int $h = 70) use (&$wid, $q, $app, $argb) {
  $to[] = '<Button Caption="'.$q($cap).'" ID="'.(++$wid).'" Icon="">'."\n".'<WindowState Visible="True" X="'.$x.'" Y="'.$y.'" Width="'.$w.'" Height="'.$h.'"/>'."\n".$app($argb($bg), $argb($bg === 'c9a400' ? '000000' : 'ffffff'))."\n".'<Function ID="'.$f.'"/>'."\n<Action>$act</Action>\n<Key>$key</Key>\n".'<Intensity Adjust="False">100</Intensity>'."\n</Button>"; };
// Pause og UV ligger i samme "solo"-gruppe som sætlisterne: de sætter sangens lys på pause (fortsæt med Enter/Play)
$px = 10; foreach (['Blå' => ['1c3f8a', 'P'], 'Varm' => ['8a5a12', 'O'], 'REPLIKA' => ['b0186f', 'I']] as $pn => [$pbg, $pk]) { $btn($S, 'Pause – '.$pn.' ('.$pk.')'.($pn === $pauseFarve ? ' ★' : ''), $PAUSER[$pn], $px, 465, 'Toggle', $pbg, $pk, 180); $px += 186; }
$btn($S, 'UV-øjeblik (U)', $UV, 568, 465, 'Toggle', '4b1f8a', 'U', 180);
$btn($S, 'Test område', $TEST, 754, 465, 'Toggle', '23404f', 'F12', 196);
$btn($S, '🌈 Lysshow – alle farver (D)', $DEMO, 10, 545, 'Toggle', '1f6f4a', 'D', 940, 60);
$V[] = '<SoloFrame Caption="" ID="'.(++$wid).'">'."\n".$app('Default', 'Default', 'None')."\n".'<WindowState Visible="True" X="0" Y="0" Width="960" Height="615"/>'."\n<AllowChildren>True</AllowChildren>\n<AllowResize>True</AllowResize>\n<ShowHeader>False</ShowHeader>\n<ShowEnableButton>False</ShowEnableButton>\n<Mixing>False</Mixing>\n<Collapsed>False</Collapsed>\n<Disabled>False</Disabled>\n".implode("\n", $S)."\n</SoloFrame>";
// Lægges oven på sangen
$y = 380; foreach ([['Strobe – hold (S)', $STROBE, 'Flash', 'c9a400', 'S'], ['Blackout (B)', 4294967295, 'Blackout', '000000', 'B'], ['Sluk alt (Esc)', 4294967295, 'StopAll', '8a1f3a', 'Escape']] as [$cap, $f, $act, $bg, $key]) {
  $btn($V, $cap, (int)$f, 970, $y, $act, $bg, $key, 200, 40); $y += 44; }
if ($roegRum !== 'Ingen') $btn($V, 'Røgpust – hold (R)', $RON, 1180, 10, 'Flash', '355f7a', 'R', 120, 60);
if ($roegMaks) {   // røg i hånden: rolig skyder
  $V[] = '<Slider Caption="Røg – rolig" ID="'.(++$wid).'" WidgetStyle="Slider" InvertedAppearance="false">'."\n".'<WindowState Visible="True" X="1180" Y="80" Width="120" Height="470"/>'."\n".$app('Default', 'Default', 'Sunken')."\n".'<SliderMode ValueDisplayStyle="Percentage" ClickAndGoType="None" Monitor="false">Level</SliderMode>'."\n".'<Level LowLimit="0" HighLimit="'.$roegMaks.'" Value="0">'."\n".'<Channel Fixture="'.LP_RAGE[0].'">0</Channel>'."\n</Level>\n<Playback>\n<Function>4294967295</Function>\n</Playback>\n</Slider>"; }
if ($auto) {   // røg-niveau 0–5: grundniveau kører hele aftenen – tryk op/ned, hvis der kommer for lidt/for meget
  $R5 = []; $ry = 10; $rw = 0;
  foreach ([0 => lp_scene('Røg – fra (knap)', 'Røg', [[LP_RAGE[0], [0 => 0]]])] + $RNIV as $n => $f) { $R5[] = '<Button Caption="'.$q('Røg '.$n.($n === $grund ? ' ★' : '').($n === 0 ? ' (fra)' : '')).'" ID="'.(++$wid).'" Icon="">'."\n".'<WindowState Visible="True" X="5" Y="'.$ry.'" Width="110" Height="62"/>'."\n".$app($argb($n === 0 ? '333333' : '2f5f7a'), $argb('ffffff'))."\n".'<Function ID="'.$f.'"/>'."\n<Action>Toggle</Action>\n<Key>Alt+".$n."</Key>\n".'<Intensity Adjust="False">100</Intensity>'."\n</Button>"; $ry += 68; }
  $V[] = '<SoloFrame Caption="Røg-niveau" ID="'.(++$wid).'">'."\n".$app('Default', 'Default', 'Sunken')."\n".'<WindowState Visible="True" X="1180" Y="80" Width="120" Height="420"/>'."\n<AllowChildren>True</AllowChildren>\n<AllowResize>True</AllowResize>\n<ShowHeader>False</ShowHeader>\n<ShowEnableButton>False</ShowEnableButton>\n<Mixing>False</Mixing>\n<Collapsed>False</Collapsed>\n<Disabled>False</Disabled>\n".implode("\n", $R5)."\n</SoloFrame>"; }
// Tempo: stortrommen "trykker" på tempoknappen; uden lyd kører lyset videre i sidste tempo, og T retter i hånden
$sd = ++$wid; $sdf = '';
foreach (array_unique($fuld) as $f) $sdf .= '<Function FadeIn="0" FadeOut="0" Duration="7">'.$f."</Function>\n";   // 7 = ×4: ét skift pr. takt (4 tap-slag)
foreach ($taktEfx as $f) $sdf .= '<Function FadeIn="0" FadeOut="0" Duration="8">'.$f."</Function>\n";
foreach ($efxHurtig as $k => $f) $sdf .= '<Function FadeIn="0" FadeOut="0" Duration="'.(str_starts_with($k, 'Sweep@') ? 8 : 7).'">'.$f."</Function>\n";   // hurtige bevægelser: 1 runde pr. takt (Sweep: 2)
$V[] = '<SpeedDial Caption="Tempo (tap: T)" ID="'.$sd.'">'."\n".'<WindowState Visible="True" X="970" Y="10" Width="200" Height="175"/>'."\n".$app('Default', 'Default', 'Sunken')."\n".$sdf.'<AbsoluteValue Minimum="250" Maximum="1500"/>'."\n<Key>T</Key>\n</SpeedDial>";
$V[] = '<AudioTriggers Caption="Stortromme → tempo (A)" ID="'.(++$wid).'" BarsNumber="5">'."\n".'<WindowState Visible="True" X="970" Y="190" Width="200" Height="180"/>'."\n".$app('Default', 'Default', 'Sunken')."\n<Key>A</Key>\n</AudioTriggers>";   // kobles til Tempo i QLC+ (Volume → Widget: Tempo) – se lysdokumentet

/* ---------- Samlet fil ---------- */
$fix = '';
foreach (LP_BARS as [$i2, $nm, $ad]) $fix .= "  <Fixture>\n   <Manufacturer>American DJ</Manufacturer>\n   <Model>UB 12H</Model>\n   <Mode>36 Channel</Mode>\n   <ID>$i2</ID>\n   <Name>".$q($nm)."</Name>\n   <Universe>0</Universe>\n   <Address>".($ad - 1)."</Address>\n   <Channels>36</Channels>\n  </Fixture>\n";
foreach (LP_HEADS as [$i2, $nm, $ad]) $fix .= "  <Fixture>\n   <Manufacturer>Stairville</Manufacturer>\n   <Model>MH-100 Beam 36x3 LED</Model>\n   <Mode>14-Ch Mode</Mode>\n   <ID>$i2</ID>\n   <Name>".$q($nm)."</Name>\n   <Universe>0</Universe>\n   <Address>".($ad - 1)."</Address>\n   <Channels>14</Channels>\n  </Fixture>\n";
foreach (LP_SIDES as [$i2, $nm, $ad, ]) $fix .= "  <Fixture>\n   <Manufacturer>Cameo</Manufacturer>\n   <Model>CLMPAR3</Model>\n   <Mode>21 Channel</Mode>\n   <ID>$i2</ID>\n   <Name>".$q($nm)."</Name>\n   <Universe>0</Universe>\n   <Address>".($ad - 1)."</Address>\n   <Channels>21</Channels>\n  </Fixture>\n";
$fix .= "  <Fixture>\n   <Manufacturer>Generic</Manufacturer>\n   <Model>Generic</Model>\n   <Mode>Generic</Mode>\n   <ID>".LP_RAGE[0]."</ID>\n   <Name>".$q(LP_RAGE[1])."</Name>\n   <Universe>0</Universe>\n   <Address>".(LP_RAGE[2] - 1)."</Address>\n   <Channels>6</Channels>\n  </Fixture>\n";
foreach ([['LED-barer', LP_BARS], ['Moving heads', LP_HEADS]] as $gi => [$gn, $gl]) $fix .= '  <FixtureGroup ID="'.$gi.'">'."\n   <Name>$gn</Name>\n".'   <Size X="4" Y="1"/>'."\n".implode('', array_map(fn($f, $n) => '   <Head X="'.$n.'" Y="0" Fixture="'.$f[0].'">0</Head>'."\n", $gl, array_keys($gl)))."  </FixtureGroup>\n";
$titel = $job ? job_title($job).' '.dk((string)$job['dato'], false) : 'Standard';
$xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n<!DOCTYPE Workspace>\n".'<Workspace xmlns="http://www.qlcplus.org/Workspace" CurrentWindow="VirtualConsole">'."\n <Creator>\n  <Name>Q Light Controller Plus</Name>\n  <Version>4.14.4</Version>\n  <Author>".$q('REPLIKA Backstage · '.$titel.' · LED-barer '.$niveau.' % · '.LP_RUM[$roegRum][0].' · pause '.$pauseFarve.' · '.date('d-m-Y H:i'))."</Author>\n </Creator>\n <Engine".($auto && $grund ? ' Autostart="'.$RNIV[$grund].'"' : '').">\n  <InputOutputMap>\n".'   <BeatGenerator BeatType="Disabled" BPM="0"/>'."\n".'   <Universe Name="Universe 1" ID="0">'."\n".'    <Output Plugin="DMX USB" UID="DMX USB PRO - DMX Output 1 - (S/N: EN286107)" Line="0"/>'."\n   </Universe>\n  </InputOutputMap>\n".$fix
  .implode("\n", array_map(fn($b) => preg_replace('/^/m', '  ', $b), $X))."\n </Engine>\n <VirtualConsole>\n  <Frame Caption=\"\">\n".$app()."\n<AllowChildren>True</AllowChildren>\n<AllowResize>True</AllowResize>\n".implode("\n", $V)."\n  </Frame>\n  <Properties>\n".'   <Size Width="1300" Height="630"/>'."\n".'   <GrandMaster Visible="1" ChannelMode="Intensity" ValueMode="Reduce" SliderMode="Normal"/>'."\n  </Properties>\n </VirtualConsole>\n <SimpleDesk>\n  <Engine/>\n </SimpleDesk>\n</Workspace>\n";
header('Content-Type: application/xml; charset=utf-8');
header('Content-Disposition: attachment; filename="REPLIKA lys - aktuelt.qxw"');
echo $xml;
