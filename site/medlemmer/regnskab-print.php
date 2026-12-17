<?php
// REPLIKA Backstage – årsopgørelse pr. musiker (eller bandet samlet) til udskrift/PDF.
declare(strict_types=1);
define('RPM', 1);
error_reporting(0); ini_set('display_errors', '0');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: private, no-store');
require __DIR__.'/core.php';
require __DIR__.'/session.php';
require __DIR__.'/regnskab-lib.php';
$me = me(); if (!$me) { header('Location: ./'); exit; }
function kr(string $s): float { $s = str_replace(['.', ' '], '', $s); return preg_match('/(\d+(?:,\d+)?)/', $s, $m) ? (float)str_replace(',', '.', $m[1]) : 0.0; }
function csrf_field(): string { return ''; }
$aar = preg_match('/^\d{4}$/', (string)($_GET['aar'] ?? '')) ? (string)$_GET['aar'] : date('Y');
$u = (string)($_GET['u'] ?? $me); $alle = $u === 'alle'; if (!$alle && !isset($MEDLEMMER[$u])) $u = $me;
[$items] = all_items(); $R = rk_data(); $B = load('bilag');
$bnr = function (array $ids) use ($B) { return implode(', ', array_map(fn($id) => '<a href="bilag.php?id='.h($id).'">B-'.h($B[$id]['nr']).'</a>', array_filter($ids, fn($id) => isset($B[$id])))) ?: '<span class="mangler">mangler</span>'; };
$titel = $alle ? 'REPLIKA – bandets regnskab '.$aar : 'REPLIKA – regnskab '.$aar.' for '.navn($u);
?><!doctype html><html lang="da"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title><?= h($titel) ?></title>
<style>
body{font:13px/1.45 system-ui,-apple-system,Segoe UI,Roboto,sans-serif;color:#111;background:#fff;margin:0}main{max-width:820px;margin:0 auto;padding:24px 20px 60px}
h1{font-size:21px;margin:0 0 2px}h2{font-size:15px;margin:26px 0 6px;border-bottom:2px solid #111;padding-bottom:3px}.sub{color:#555;margin:0 0 14px}
table{width:100%;border-collapse:collapse;margin:4px 0}th,td{padding:5px 6px;border-bottom:1px solid #ddd;text-align:left;vertical-align:top}th{font-size:11.5px;text-transform:uppercase;letter-spacing:.04em;color:#555}
td.n,th.n{text-align:right;white-space:nowrap}tr.sum td{font-weight:700;border-top:2px solid #111;border-bottom:0}.mangler{color:#b00020;font-weight:600}a{color:#111}
.res{display:grid;grid-template-columns:1fr auto;gap:4px 20px;max-width:440px;margin-top:6px}.res b{text-align:right}.res .t{border-top:2px solid #111;padding-top:4px;font-size:15px}
.note{color:#555;font-size:11.5px;margin-top:22px}.bar{display:flex;gap:8px;margin-bottom:16px}.bar button,.bar a{font:inherit;padding:7px 12px;border:1px solid #111;border-radius:8px;background:#111;color:#fff;cursor:pointer;text-decoration:none}.bar a{background:#fff;color:#111}
@media print{.bar{display:none}main{padding:0}a{text-decoration:none}}
</style></head><body><main>
<div class="bar"><button onclick="print()">🖨 Udskriv / gem som PDF</button><a href="./?t=rk&aar=<?= h($aar) ?>">← Tilbage</a></div>
<h1><?= h($titel) ?></h1><p class="sub">Udskrevet <?= h(date('j/n/Y H:i')) ?> fra REPLIKA Backstage · kørselssats <?= h(number_format(rk_sats($aar), 2, ',', '.')) ?> kr./km</p>
<?php if ($alle):
  $jobs = rk_jobs_aar($items, $aar); $T = []; $sumH = 0.0; $sumU = 0.0; ?>
  <h2>Spillejob</h2><table><tr><th>Dato</th><th>Job</th><th>Type</th><th>Betaling</th><th class="n">Honorar</th><th class="n">Fælles udg.</th><th>Bilag</th></tr>
  <?php foreach ($jobs as $j): $r = rk_job($j, $R); $h = array_sum($r['hon']); $ud = array_sum(array_map(fn($x) => (float)$x['beloeb'], $r['udg'])); $sumH += $h; $sumU += $ud;
    $ids = $r['bilag']; foreach ($r['udg'] as $x) $ids = array_merge($ids, $x['bilag'] ?? []); ?>
    <tr><td><?= h(date('j/n', strtotime($j['dato']))) ?></td><td><?= h(job_title($j)) ?></td><td><?= h($j['type'] ?? '') ?></td><td><?= h($r['betaling']).($r['modtaget'] ? ' ('.h(fornavn($r['modtaget'])).')' : '') ?></td><td class="n"><?= $h > 0 ? rk_kr($h) : '<span class="mangler">mangler</span>' ?></td><td class="n"><?= $ud > 0 ? rk_kr($ud) : '' ?></td><td><?= $ids ? $bnr($ids) : '' ?></td></tr>
  <?php endforeach; ?><tr class="sum"><td colspan="4">I alt</td><td class="n"><?= rk_kr($sumH) ?></td><td class="n"><?= rk_kr($sumU) ?></td><td></td></tr></table>
  <h2>Pr. musiker</h2><table><tr><th>Navn</th><th class="n">Honorar</th><th class="n">Fælles udg.</th><th class="n">Egne udg.</th><th class="n">Km</th><th class="n">Kørsel</th><th class="n">Resultat</th></tr>
  <?php foreach ($MEDLEMMER as $x => $m): $p = rk_person($items, $aar, $x); ?>
    <tr><td><?= h($m['navn']) ?></td><td class="n"><?= rk_kr($p['ind']) ?></td><td class="n"><?= rk_kr($p['udg']) ?></td><td class="n"><?= rk_kr($p['egne_sum']) ?></td><td class="n"><?= number_format($p['km'], 0, ',', '.') ?></td><td class="n"><?= rk_kr($p['km_kr']) ?></td><td class="n"><b><?= rk_kr($p['resultat']) ?></b></td></tr>
  <?php endforeach; ?></table>
<?php else: $p = rk_person($items, $aar, $u); ?>
  <h2>1. Honorar (din andel)</h2><table><tr><th>Dato</th><th>Spillejob</th><th>Type</th><th>Betaling</th><th class="n">Honorar i alt</th><th class="n">Delt mellem</th><th class="n">Din andel</th><th>Bilag</th></tr>
  <?php foreach ($p['job'] as $x): $j = $x['j']; $r = $x['r']; if ($x['ind'] <= 0 && $x['udg'] <= 0 && !$x['km']) continue; $n = []; foreach ($r['grupper'] as $g) $n[] = count(rk_spillere($r, $g)); ?>
    <tr><td><?= h(date('j/n', strtotime($j['dato']))) ?></td><td><?= h(job_title($j)) ?></td><td><?= h($j['type'] ?? '') ?></td><td><?= h($r['betaling']) ?></td><td class="n"><?= array_sum($r['hon']) > 0 ? rk_kr(array_sum($r['hon'])) : '<span class="mangler">mangler</span>' ?></td><td class="n"><?= h(implode(' / ', $n)) ?></td><td class="n"><?= rk_kr($x['ind']) ?></td><td><?= $r['bilag'] ? $bnr($r['bilag']) : '' ?></td></tr>
  <?php endforeach; ?><tr class="sum"><td colspan="6">I alt</td><td class="n"><?= rk_kr($p['ind']) ?></td><td></td></tr></table>

  <h2>2. Fælles udgifter (din andel)</h2><table><tr><th>Dato</th><th>Spillejob</th><th>Udgift</th><th class="n">Beløb</th><th class="n">Din andel</th><th>Bilag</th></tr>
  <?php $any = false; foreach ($p['job'] as $x): $j = $x['j']; $r = $x['r'];
    foreach ($r['udg'] as $ud): $g = in_array($ud['g'] ?? 'P', $r['grupper'], true) ? $ud['g'] : $r['grupper'][0]; $sp = rk_spillere($r, $g); if (!in_array($u, $sp, true)) continue; $any = true; ?>
    <tr><td><?= h(date('j/n', strtotime($j['dato']))) ?></td><td><?= h(job_title($j)) ?></td><td><?= h($ud['tekst']) ?></td><td class="n"><?= rk_kr((float)$ud['beloeb']) ?></td><td class="n"><?= rk_kr((float)$ud['beloeb'] / max(1, count($sp))) ?></td><td><?= $bnr($ud['bilag'] ?? []) ?></td></tr>
  <?php endforeach; endforeach; if (!$any): ?><tr><td colspan="6">Ingen</td></tr><?php endif; ?><tr class="sum"><td colspan="4">I alt</td><td class="n"><?= rk_kr($p['udg']) ?></td><td></td></tr></table>

  <h2>3. Egne udgifter</h2><table><tr><th>Dato</th><th>Udgift</th><th>Kategori</th><th class="n">Beløb</th><th>Bilag</th></tr>
  <?php foreach ($p['egne'] as $e): ?><tr><td><?= h(date('j/n', strtotime($e['dato']))) ?></td><td><?= h($e['tekst']) ?></td><td><?= h($e['kat']) ?></td><td class="n"><?= rk_kr((float)$e['beloeb']) ?></td><td><?= $bnr($e['bilag'] ?? []) ?></td></tr><?php endforeach;
  if (!$p['egne']): ?><tr><td colspan="5">Ingen</td></tr><?php endif; ?><tr class="sum"><td colspan="3">I alt</td><td class="n"><?= rk_kr($p['egne_sum']) ?></td><td></td></tr></table>

  <h2>4. Kørsel til spillejob</h2><table><tr><th>Dato</th><th>Spillejob</th><th>Sted</th><th class="n">Km tur-retur</th><th class="n">Fradrag</th></tr>
  <?php foreach ($p['job'] as $x): if (!$x['km']) continue; $j = $x['j']; ?><tr><td><?= h(date('j/n', strtotime($j['dato']))) ?></td><td><?= h(job_title($j)) ?></td><td><?= h(job_place($j)) ?></td><td class="n"><?= (int)$x['km'] ?></td><td class="n"><?= rk_kr($x['km'] * rk_sats($aar)) ?></td></tr><?php endforeach;
  if (!$p['km']): ?><tr><td colspan="5">Ingen kørsel registreret</td></tr><?php endif; ?><tr class="sum"><td colspan="3">I alt</td><td class="n"><?= number_format($p['km'], 0, ',', '.') ?> km</td><td class="n"><?= rk_kr($p['km_kr']) ?></td></tr></table>

  <h2>Resultat <?= h($aar) ?></h2>
  <div class="res"><span>Honorar (1)</span><b><?= rk_kr($p['ind']) ?></b><span>Fælles udgifter (2)</span><b>− <?= rk_kr($p['udg']) ?></b><span>Egne udgifter (3)</span><b>− <?= rk_kr($p['egne_sum']) ?></b><span>Kørsel (4)</span><b>− <?= rk_kr($p['km_kr']) ?></b><span class="t">Resultat</span><b class="t"><?= rk_kr($p['resultat']) ?></b></div>
  <?php $o = rk_oev($aar, $u); ?>
  <h2>5. Kørsel til øvning – befordringsfradrag (særskilt)</h2>
  <table><tr><th>Øvegange</th><th class="n">Km én vej</th><th class="n">Km pr. dag</th><th class="n">Fradrag</th></tr>
  <tr><td>Partyband <?= (int)$o['p'] ?><?= $o['u'] ? ' · Unplugged '.(int)$o['u'] : '' ?> = <?= (int)$o['p'] + (int)$o['u'] ?> dage</td><td class="n"><?= $o['km'] === null ? '<span class="mangler">mangler</span>' : h(str_replace('.', ',', (string)$o['km'])) ?></td><td class="n"><?= h(str_replace('.', ',', (string)$o['dag'])) ?></td><td class="n"><b><?= rk_kr($o['fradrag']) ?></b></td></tr></table>
  <p class="note" style="margin-top:4px">Skrives i rubrik 51 (kørsel mellem hjem og arbejde) – ikke en del af resultatet ovenfor. Kun km over 24 pr. dag giver fradrag.</p>
<?php endif; ?>
<p class="note">Opgørelsen er lavet ud fra de tal og bilag, bandet har registreret i REPLIKA Backstage. Kontant honorar er skattepligtig indkomst. Hvor tallene skal stå på årsopgørelsen (fx overskud af virksomhed eller honorar/B-indkomst), afhænger af den enkeltes forhold – spørg Skattestyrelsen eller en revisor ved tvivl. Gem opgørelsen og bilagene i mindst 5 år.</p>
</main></body></html>
