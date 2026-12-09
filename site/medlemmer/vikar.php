<?php
// REPLIKA Backstage – vikar-side: ét spillejob via hemmeligt link (intet login). Viser tider, sted, sætliste, tekster og lyt-links.
declare(strict_types=1);
define('RPM', 1);
error_reporting(0); ini_set('display_errors', '0');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');
require __DIR__.'/core.php';
$t = (string)($_GET['t'] ?? '');
$V = vikar_gyldig($t);
if (!$V) { http_response_code(404); exit('<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><body style="font-family:system-ui;background:#0b0a0f;color:#eee;padding:40px;text-align:center"><h2>Linket er udløbet</h2><p>Spørg bandet om et nyt link.</p>'); }
[$items] = all_items(); $j = null; foreach ($items as $x) if ($x['id'] === $V['gig']) $j = $x;
if (!$j) { http_response_code(404); exit('Spillejobbet findes ikke længere.'); }
$SANGE = load('sange'); $SAET = load('saetlister');
$idx = []; foreach ($SANGE as $s) $idx[mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', '', $s['titel']))] = $s;
$txt = trim((string)($SAET[$j['id']] ?? '')) ?: (string)($SAET['standard'] ?? '');
$E = []; $n = 0;
foreach (preg_split('/\r?\n/', $txt) as $l) { $l = trim($l); if ($l === '') continue;
  if (preg_match('/^-{2,}\s*(.*?)\s*-*$/u', $l, $m)) { $E[] = ['saet' => $m[1] ?: 'Pause']; continue; }
  $k = mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', '', preg_replace('/\s+[–-]\s+.*$/u', '', $l)));
  $E[] = ['nr' => ++$n, 'titel' => $l, 'sang' => $idx[$k] ?? null]; }
$rows = ['Dato' => dk($j['dato'], false).(!empty($j['tid']) ? ' kl. '.$j['tid'] : ''), 'Mødetid' => $j['moedetid'] ?? '', 'Sted' => $j['sted'] ?? '', 'Adresse' => $j['adresse'] ?? '', 'Program' => $j['program'] ?? ''];
define('RPM_STYLE', 1);
?><!doctype html><html lang="da"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title>Vikar – <?= h(job_title($j)) ?></title><?php require __DIR__.'/style.php'; ?></head><body>
<header class="top"><div class="wrap" style="display:flex;align-items:center;gap:14px;padding:14px 18px"><img src="logo-neon.png" alt="REPLIKA" style="height:30px"><span class="muted small">Vikar-adgang<?= $V['navn'] ? ' · '.h($V['navn']) : '' ?></span></div></header>
<main class="wrap">
  <h2><?= h(job_title($j)) ?></h2>
  <div class="card"><dl><?php foreach ($rows as $k => $v) if (trim((string)$v) !== '') echo '<dt>'.h($k).'</dt><dd>'.($k === 'Adresse' ? '<a href="https://maps.google.com/?q='.h(rawurlencode($v)).'" target="_blank" rel="noopener">📍 '.h($v).'</a>' : nl2br(h((string)$v))).'</dd>'; ?></dl></div>
  <div class="card"><b>Sætliste (<?= $n ?> sange)</b>
    <p class="row"><a class="btn" href="print.php?v=<?= h($t) ?>" target="_blank">📄 Sætliste med alle tekster (PDF/print)</a></p>
    <ol class="sl"><?php foreach ($E as $e) echo isset($e['saet']) ? '<li class="brk">'.h($e['saet']).'</li>' : '<li><b>'.h($e['sang']['titel'] ?? $e['titel']).'</b>'.(!empty($e['sang']) ? ' <span class="muted small">'.h($e['sang']['kunstner']).(!empty($e['sang']['toneart']) ? ' · '.h($e['sang']['toneart']) : '').(!empty($e['sang']['tempo']) ? ' · '.h($e['sang']['tempo']).' BPM' : '').'</span> <span class="lytrow">'.rpm_lyt_html($e['sang']).'</span>' : '').'</li>'; ?></ol>
  </div>
  <p class="muted small">Linket virker til <?= h(dk($V['udloeb'], false)) ?>. Del det ikke med andre.</p>
</main></body></html>
