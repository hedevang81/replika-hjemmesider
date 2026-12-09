<?php
// REPLIKA Backstage – sætliste som PDF (til Bøger på iPad). Bygges altid fra den aktuelle sætliste.
declare(strict_types=1);
define('RPM', 1);
error_reporting(0); ini_set('display_errors', '0');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: private, no-store');
require __DIR__.'/core.php';
require __DIR__.'/session.php';
$me = me(); $VIK = $me ? null : vikar_gyldig((string)($_GET['v'] ?? ''));
if (!$me && !$VIK) { header('Location: ./'); exit; }
if ($VIK) $_GET['liste'] = $VIK['gig'];   // vikaren ser kun sit eget job
$SANGE = load('sange'); $SAET = load('saetlister');
$byKey = []; foreach ($SANGE as $s) $byKey[mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', '', $s['titel']))] = $s;
$liste = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($_GET['liste'] ?? 'standard')) ?: 'standard';
$txt = $SAET[$liste] ?? ''; if (trim($txt) === '' && $liste !== '_rep') $txt = $SAET['standard'] ?? '';
$titel = 'Sætliste';
if ($liste === '_rep') { $titel = 'Repertoire'; usort($SANGE, fn($a, $b) => strcasecmp($a['titel'], $b['titel'])); $txt = implode("\n", array_column($SANGE, 'titel')); }
elseif (($tn = skabelon_navn($liste)) !== null) $titel = 'Sætliste: '.$tn;
else { [$items] = all_items(); foreach ($items as $j) if ($j['id'] === $liste) $titel = job_title($j).' · '.dk($j['dato'], false); }
$E = []; $n = 0;
foreach (preg_split('/\r?\n/', $txt) as $l) { $l = trim($l); if ($l === '') continue;
  if (preg_match('/^-{2,}\s*(.*?)\s*-*$/u', $l, $m)) { $E[] = ['saet' => $m[1] ?: 'Pause']; continue; }
  $k = mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', '', preg_replace('/\s+[–-]\s+.*$/u', '', $l)));
  $E[] = ['nr' => ++$n, 'titel' => $l, 'sang' => $byKey[$k] ?? null]; }
function fmt_line(string $l): string {
  if (preg_match('/^\s*#\s?(.*)$/u', $l, $m)) return '<span class="ins">'.h($m[1]).'</span>';
  $plain = preg_replace('/\*\*|\{[rgb]\}|\{\/\}/', '', $l); $only = trim($plain) !== '' && trim(preg_replace('/\[[^\]]+\]/', '', $plain)) === '';
  $e = preg_replace_callback('/\[([^\]]{1,12})\]/u', fn($m) => '<span class="'.($only ? 'cl' : 'ch').'">'.$m[1].'</span>'.($only ? ' ' : ''), h($l));
  $open = 0; $e = preg_replace_callback('/\{([rgb])\}|\{\/\}/', function ($m) use (&$open) { if (!empty($m[1])) { $open++; return '<span class="c'.$m[1].'">'; } if (!$open) return ''; $open--; return '</span>'; }, $e);
  $b = 0; $e = preg_replace_callback('/\*\*/', function () use (&$b) { return ($b++ % 2) ? '</b>' : '<b>'; }, $e); if ($b % 2) $e .= '</b>';
  return $e.str_repeat('</span>', $open);
}
function lyr(string $t): string {
  if (trim($t) === '') return '<p class="mut">Ingen tekst lagt ind endnu.</p>';
  $V = preg_split('/\r?\n\s*\r?\n/', trim($t));
  return '<div class="ly">'.implode('', array_map(fn($v) => '<div class="v">'.implode('<br>', array_map('fmt_line', preg_split('/\r?\n/', $v))).'</div>', $V)).'</div>';
}
?><!doctype html>
<html lang="da"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>REPLIKA – <?= h($titel) ?></title>
<style>
@page{size:A4;margin:14mm 14mm 16mm}
*{box-sizing:border-box}body{margin:0;font-family:-apple-system,system-ui,Segoe UI,Roboto,sans-serif;color:#111;background:#fff}
.tip{background:#fff6d8;border-bottom:1px solid #e6d59a;padding:10px 16px;font-size:14px}.tip b{color:#7a5a00}
@media print{.tip{display:none}}
.pg{padding:0 4px;page-break-after:always;break-after:page}.pg:last-child{page-break-after:auto;break-after:auto}
@media screen{.pg{max-width:800px;margin:20px auto;padding:30px;border:1px solid #ddd}}
h1{font-size:28px;margin:0 0 4px}.sub{color:#666;margin:0 0 18px}
ol.idx{list-style:none;padding:0;margin:0;columns:2;column-gap:28px;font-size:15px}ol.idx li{padding:4px 0;border-bottom:1px solid #eee;break-inside:avoid}ol.idx li.s{color:#a06d00;font-weight:700;border:0;padding-top:10px}ol.idx a{color:#111;text-decoration:none}ol.idx small{color:#888}
h2{font-size:28px;margin:0}.meta{color:#555;font-size:15px;margin:4px 0 14px}.meta b{color:#c0137a;font-size:17px}.meta strong{color:#a06d00;font-size:17px}
pre{white-space:pre-wrap;font:inherit;font-size:15px;line-height:1.5;margin:0}.ly{font-size:14.5px;line-height:1.42}.ly .v{margin:0 0 .85em;break-inside:avoid}.ly b{font-weight:800}.cb{color:#0062b8}.cr{color:#d40000}.cg{color:#0a9a3a}
.ch{color:#c0137a;font-weight:700;font-size:.75em;vertical-align:.5em;margin:0 .1em}.cl{color:#c0137a;font-weight:700}.ins{color:#a06d00;font-style:italic}
.brk{text-align:center;padding-top:35vh;font-size:40px;color:#a06d00;font-weight:700}.mut{color:#888}
</style></head><body>
<div class="tip"><b>Gem som PDF i Bøger:</b> tryk Del-knappen (□↑) → <b>Bøger</b>. På computer: Udskriv → Gem som PDF. PDF'en laves altid ud fra sætlisten, som den står i Backstage lige nu.</div>
<section class="pg"><h1>REPLIKA – <?= h($titel) ?></h1><p class="sub"><?= $n ?> sange · udskrevet <?= h(dk(date('Y-m-d'))) ?></p>
<ol class="idx"><?php foreach ($E as $i => $e) echo isset($e['saet']) ? '<li class="s">— '.h($e['saet']).' —</li>' : '<li><a href="#s'.$i.'">'.$e['nr'].'. '.h($e['sang']['titel'] ?? $e['titel']).'</a>'.(!empty($e['sang']['toneart']) ? ' <small>'.h($e['sang']['toneart']).'</small>' : '').'</li>'; ?></ol></section>
<?php foreach ($E as $i => $e): if (isset($e['saet'])): ?>
<section class="pg"><div class="brk"><?= h($e['saet']) ?></div></section>
<?php else: $s = $e['sang']; ?>
<section class="pg" id="s<?= $i ?>"><h2><?= $e['nr'] ?>. <?= h($s['titel'] ?? $e['titel']) ?></h2>
<div class="meta"><?= h(trim(($s['kunstner'] ?? '').(!empty($s['aar']) ? ' ('.$s['aar'].')' : ''))) ?><?= !empty($s['toneart']) ? ' · Toneart <b>'.h($s['toneart']).'</b>' : '' ?><?= !empty($s['tempo']) ? ' · '.h($s['tempo']).' BPM' : '' ?><?= !empty($s['note']) ? ' · <strong>'.h($s['note']).'</strong>' : '' ?></div>
<?= $s ? lyr((string)$s['tekst']) : '<p class="mut">Sangen ligger ikke i Backstage endnu – tilføj den under Sange & scene.</p>' ?></section>
<?php endif; endforeach; ?>
</body></html>
