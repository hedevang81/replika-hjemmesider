<?php
// REPLIKA – svar på "Kan du?" fra linket i mailen (uden login). Svaret gemmes først, når man trykker på knappen.
declare(strict_types=1);
define('RPM', 1);
error_reporting(0); ini_set('display_errors', '0');
header('X-Robots-Tag: noindex, nofollow'); header('Cache-Control: private, no-store'); header('Referrer-Policy: no-referrer');
require __DIR__.'/core.php';
$f = (string)($_REQUEST['f'] ?? ''); $u = (string)($_REQUEST['u'] ?? ''); $t = (string)($_REQUEST['t'] ?? ''); $s = (string)($_REQUEST['s'] ?? '');
$poll = null; foreach (load('foresp') as $p) if ($p['id'] === $f) $poll = $p;
$ok = $poll && isset($poll['svar'][$u]) && $t !== '' && hash_equals((string)$poll['svar'][$u]['token'], $t);
$gig = null; if ($ok) foreach (load('spillejob') as $j) if ($j['id'] === $poll['gig']) $gig = $j;
$done = false;
if ($ok && $_SERVER['REQUEST_METHOD'] === 'POST' && empty($poll['lukket'])) { poll_answer($f, $u, $s === 'ja' ? 'ja' : 'nej', (string)($_POST['kommentar'] ?? '')); $done = true; }
define('RPM_STYLE', 1);
?><!doctype html><html lang="da"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>REPLIKA Backstage – Kan du?</title><?php require __DIR__.'/style.php'; ?></head><body>
<div class="wrap"><div class="login" style="max-width:460px"><img src="logo-neon.png" alt="REPLIKA">
<div class="card">
<?php if (!$ok || !$gig): ?>
  <h2>Linket virker ikke</h2><p class="muted">Forespørgslen findes ikke længere, eller linket er forkert. Svar i stedet på <a href="./">medlemssiden</a>.</p>
<?php elseif ($done): ?>
  <h2>Tak, <?= h(fornavn($u)) ?>!</h2><p>Du har svaret <b><?= $s === 'ja' ? 'JA – jeg kan' : 'NEJ – jeg kan ikke' ?></b> til <?= h(job_title($gig)) ?>, <?= h(dk($gig['dato'])) ?>.</p><p class="muted small">Du kan ændre dit svar på <a href="./?t=kom">medlemssiden</a>.</p>
<?php elseif (!empty($poll['lukket'])): ?>
  <h2>Forespørgslen er lukket</h2><p class="muted"><?= h(job_title($gig)) ?>, <?= h(dk($gig['dato'])) ?> er allerede afklaret.</p>
<?php else: $cur = $poll['svar'][$u]['svar'] ?? null; ?>
  <h2><?= !empty($poll['pool']) ? 'Vil du byde ind, '.h(fornavn($u)).'?' : 'Kan du spille, '.h(fornavn($u)).'?' ?></h2><?php if (!empty($poll['pool'])): ?><p class="muted small">Open Pool – kunden har sendt forespørgslen til flere bands.</p><?php endif; ?>
  <p><b><?= h(job_title($gig)) ?></b> <span class="tag t-<?= h($gig['type'] === 'Hele aftenen' ? 'Hele' : $gig['type']) ?>"><?= h($gig['type']) ?></span><br><?= h(dk($gig['dato'])) ?><?= !empty($gig['tid']) ? ' kl. '.h($gig['tid']) : '' ?><br><span class="muted"><?= h(job_place($gig)) ?></span></p>
  <?php if ($cur): ?><p class="muted small">Dit nuværende svar: <?= $cur === 'ja' ? 'kan' : 'kan ikke' ?>.</p><?php endif; ?>
  <form method="post"><input type="hidden" name="f" value="<?= h($f) ?>"><input type="hidden" name="u" value="<?= h($u) ?>"><input type="hidden" name="t" value="<?= h($t) ?>">
    <label>Kommentar (valgfri)</label><input name="kommentar" maxlength="300">
    <p class="row"><button class="btn" name="s" value="ja" style="flex:1;padding:16px<?= $s === 'ja' ? ';outline:3px solid #fff3' : '' ?>"><?= !empty($poll['pool']) ? '✓ Ja, jeg byder ind' : '✓ Ja, jeg kan' ?></button><button class="btn red" name="s" value="nej" style="flex:1;padding:16px<?= $s === 'nej' ? ';outline:3px solid #fff3' : '' ?>"><?= !empty($poll['pool']) ? '✗ Nej tak' : '✗ Nej, jeg kan ikke' ?></button></p>
  </form>
<?php endif; ?>
</div></div></div></body></html>
