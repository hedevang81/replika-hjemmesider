<?php
// REPLIKA Backstage – kontrakt ud fra et spillejob (kun admin). Ret felterne, tryk "Lav kontrakt", og gem som PDF.
declare(strict_types=1);
define('RPM', 1);
error_reporting(0); ini_set('display_errors', '0');
header('X-Robots-Tag: noindex, nofollow'); header('Cache-Control: private, no-store');
require __DIR__.'/core.php';
require __DIR__.'/session.php';
$me = me(); if (!$me || !is_admin()) { header('Location: ./'); exit; }
if (!function_exists('csrf_field')) { function csrf_field(): string { return '<input type="hidden" name="csrf" value="'.h($_SESSION['csrf']).'">'; } }
$id = (string)($_REQUEST['id'] ?? '');
[$items] = all_items(); $j = null; foreach ($items as $x) if ($x['id'] === $id) $j = $x;
if (!$j) { http_response_code(404); exit('Spillejobbet findes ikke.'); }

$kr = fn($v) => ($n = (int)preg_replace('/\D/', '', (string)$v)) ? number_format($n, 0, ',', '.') : '';
$type = $j['type'] ?? 'Partyband';
$spil = trim(($j['tid'] ?? '').(!empty($j['sluttid']) ? '–'.$j['sluttid'] : ''));
$gaester = preg_match('/(\d+)\s*gæster/u', ($j['titel'] ?? '').' '.($j['noter'] ?? ''), $m) ? $m[1] : '';
$U = users();
$V = [   // standardværdier – kan rettes i formularen
  'kontrakt_nr' => date('Y', strtotime($j['dato'])).'-'.strtoupper(substr(preg_replace('/[^a-z0-9]/i', '', $j['id']), 0, 5)),
  'retur_dato' => dk(date('Y-m-d', strtotime('+14 days')), false),
  'arr_navn' => $j['kontakt'] ?? '', 'arr_kontakt' => $j['kontakt'] ?? '', 'arr_adresse' => '', 'arr_by' => '', 'arr_tlf' => $j['telefon'] ?? '', 'arr_email' => $j['email'] ?? '', 'arr_cvr' => '',
  'opt_navn' => 'REPLIKA'.($type === 'Unplugged' ? ' Unplugged' : ' Partyband'), 'opt_kontakt' => navn('kim'), 'opt_adresse' => 'Bæktoftvej 15', 'opt_by' => '7400 Herning',
  'opt_tlf' => '', 'opt_email' => $MAIL_FROM ?? 'booking@replikapartyband.dk', 'opt_cvr' => '',
  'dato' => dk($j['dato'], false), 'type' => preg_replace('/\s*\(.*$/', '', job_title($j)), 'sted_navn' => $j['sted'] ?? '', 'sted_adresse' => $j['adresse'] ?? '',
  'gaester' => $gaester, 'musikere' => $type === 'Unplugged' ? '3' : '6', 'getin' => $j['moedetid'] ?? '', 'lydproeve' => '',
  'spil_party' => $type !== 'Unplugged' ? $spil : '', 'spil_unplugged' => $type === 'Unplugged' ? $spil : '',
  'kontakt_dagen' => trim(($j['kontakt'] ?? '').(!empty($j['telefon']) ? ', '.$j['telefon'] : '')), 'stoej' => '',
  'bagkant' => $j['sluttid'] ?? '', 'forl_kr' => ($h = (int)preg_replace('/\D/', '', (string)($j['honorar'] ?? ''))) ? number_format((int)round($h * 0.1), 0, ',', '.') : '',
  'hon_party' => $type !== 'Unplugged' ? $kr($j['honorar'] ?? '') : '', 'hon_unplugged' => $type === 'Unplugged' ? $kr($j['honorar'] ?? '') : '', 'hon_tillaeg' => '', 'hon_total' => $kr($j['honorar'] ?? ''),
  'dep_pct' => '', 'dep_kr' => '', 'bet_dato_felt' => '', 'regnr' => '', 'kontonr' => '', 'mobilepay' => '',
  'saerlige_aftaler' => trim((!empty($j['oensker']) ? 'Ønskesange: '.$j['oensker']."\n" : '').(!empty($j['program']) ? 'Program: '.$j['program'] : '')),
  'sign_opt_navn' => mb_strtoupper(navn('kim')), 'sign_arr_navn' => '', 'sign_arr_dato' => '', 'sign_opt_dato' => '',
];
$C = ['format_party' => $type !== 'Unplugged', 'format_unplugged' => $type === 'Unplugged' || $type === 'Hele aftenen', 'moms_fri' => true, 'moms_excl' => false,
      'bet_depositum' => false, 'bet_bank' => true, 'bet_dato' => false, 'bet_kontant' => false];
if ($type === 'Hele aftenen') $C['format_party'] = true;
$save = load('kontrakter'); if (isset($save[$id])) { $V = array_merge($V, $save[$id]['v'] ?? []); $C = array_merge($C, $save[$id]['c'] ?? []); }

// Kontrakten er underskrevet (fysisk eller digitalt) → jobbet bliver bekræftet, og bandet får besked
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok() && ($_POST['a'] ?? '') === 'underskrevet') {
  $dato = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_POST['dato'] ?? '')) ? $_POST['dato'] : date('Y-m-d');
  $hvordan = ($_POST['hvordan'] ?? '') === 'digitalt' ? 'digitalt' : 'fysisk';
  $gammel = null; $ny = null;
  locked(function () use ($id, $dato, $hvordan, &$gammel, &$ny) { $J = load('spillejob');
    foreach ($J as &$x) if ($x['id'] === $id) { $gammel = $x; $x['kontrakt_underskrevet'] = $dato; $x['kontrakt_hvordan'] = $hvordan; if (($x['status'] ?? '') !== 'Aflyst') $x['status'] = 'Bekræftet'; $ny = $x; }
    unset($x); if ($ny) save('spillejob', $J); });
  if (!$ny) { flash('Jobbet ligger kun i kalenderen. Opret det i Backstage først (Ret oplysninger → Gem).', 'err'); header('Location: ./?t=kom#j'.rawurlencode($id)); exit; }
  $msg = 'Kontrakten er registreret som underskrevet '.dk($dato, false).'.';
  if (($gammel['status'] ?? '') !== 'Bekræftet' && $ny['status'] === 'Bekræftet') {
    $link = $SITE_URL.'/medlemmer/?t=kom#j'.$ny['id'];
    notify_members(members_for($ny['type'] ?? 'Partyband'), '✅ Nyt spillejob – kontrakt underskrevet', dk($ny['dato'], false).' · '.job_title($ny), $link,
      'Nyt spillejob: '.dk($ny['dato'], false).' – '.job_title($ny), "Kontrakten er underskrevet, og spillejobbet er bekræftet:\n\n".job_summary($ny)."\n$link\n\nREPLIKA Backstage");
    $msg .= ' Jobbet er bekræftet, og bandet har fået besked.';
  }
  clear_public_cache(); flash($msg); header('Location: ./?t=kom#j'.rawurlencode($id)); exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok()) {
  foreach ($V as $k => $_) $V[$k] = trim(mb_substr((string)($_POST['v'][$k] ?? ''), 0, $k === 'saerlige_aftaler' ? 1500 : 200));
  foreach ($C as $k => $_) $C[$k] = !empty($_POST['c'][$k]);
  locked(function () use ($id, $V, $C) { $S = load('kontrakter'); $S[$id] = ['v' => $V, 'c' => $C, 't' => date('c')]; save('kontrakter', $S); });
  // vis den udfyldte kontrakt
  $tpl = (string)file_get_contents(__DIR__.'/data/kontrakt-tpl.html');
  $tpl = preg_replace_callback('#<a class="(f|fi|fm|cb)" href="https://f\.x/(t|c|m|s)/([a-z0-9_]+)"( style="[^"]*")?></a>#', function ($m) use ($V, $C) {
    [, $cls, $kind, $key] = $m; $st = $m[4] ?? '';
    if ($kind === 'c') return '<span class="cb'.(!empty($C[$key]) ? ' on' : '').'"></span>';
    if ($kind === 's') return '<span class="'.$cls.'"'.$st.'></span>';
    $v = (string)($V[$key] ?? '');
    return '<span class="'.$cls.($v !== '' ? ' v' : '').'"'.($v !== '' ? preg_replace('/height:[^;"]*;?/', '', $st) : $st).'>'.nl2br(h($v)).'</span>';
  }, $tpl);
  $tpl = str_replace('</style>', '.v{height:auto!important;min-height:14px;background:none!important;border-bottom:1px solid #9A96A6;border-radius:0;font-weight:600;padding:0 3px;font-size:8.6pt}.fm.v{padding:3px}.cb.on{background:#211f2b!important;position:relative}.cb.on::after{content:"";position:absolute;left:3px;top:0;width:3px;height:6px;border:solid #fff;border-width:0 1.5px 1.5px 0;transform:rotate(45deg)}@media screen{.tip{position:sticky;top:0;background:#fff6d8;border-bottom:1px solid #e6d59a;padding:10px 16px;font:14px system-ui;z-index:9}}@media print{.tip{display:none}}</style>', $tpl);
  $tpl = preg_replace('/<body([^>]*)>/', '<body$1><div class="tip"><b>Gem som PDF:</b> Udskriv (Ctrl+P / Del → Udskriv) → Gem som PDF – og send den til kunden. <a href="kontrakt.php?id='.h(rawurlencode($id)).'">‹ Ret felterne</a> · <a href="./?t=kom#j'.h(rawurlencode($id)).'">Tilbage til jobbet</a></div>', $tpl, 1);
  $tpl = str_replace('<title>REPLIKA - Kontrakt for Livemusik</title>', '<title>REPLIKA - Kontrakt '.h($V['kontrakt_nr'].' '.$V['dato']).'</title>', $tpl);
  echo $tpl; exit;
}

$F = [   // formularens felter: [nøgle, label, bred?]
  'Kontrakt' => [['kontrakt_nr', 'Kontrakt nr.'], ['retur_dato', 'Returneres underskrevet senest']],
  'Arrangør' => [['arr_navn', 'Navn / firma'], ['arr_kontakt', 'Kontaktperson'], ['arr_adresse', 'Adresse'], ['arr_by', 'Postnr. og by'], ['arr_tlf', 'Telefon'], ['arr_email', 'E-mail'], ['arr_cvr', 'CVR / CPR']],
  'REPLIKA' => [['opt_navn', 'Navn'], ['opt_kontakt', 'Kontaktperson'], ['opt_adresse', 'Adresse'], ['opt_by', 'Postnr. og by'], ['opt_tlf', 'Telefon'], ['opt_email', 'E-mail'], ['opt_cvr', 'CVR']],
  'Arrangement' => [['dato', 'Dato'], ['type', 'Type arrangement'], ['sted_navn', 'Spillested'], ['sted_adresse', 'Adresse'], ['gaester', 'Antal gæster'], ['musikere', 'Antal musikere'], ['getin', 'Get in (ankomst/opstilling)'], ['lydproeve', 'Lydprøve'], ['spil_party', 'Partyband: kl. fra–til, sæt'], ['spil_unplugged', 'Unplugged: kl. fra–til, sæt'], ['kontakt_dagen', 'Kontakt på dagen'], ['stoej', 'Lokale støjgrænser']],
  'Sluttid og honorar' => [['bagkant', 'Seneste sluttidspunkt kl.'], ['forl_kr', 'Forlængelse pr. ½ time (kr.)'], ['hon_party', 'Honorar Partyband (kr.)'], ['hon_unplugged', 'Honorar Unplugged (kr.)'], ['hon_tillaeg', 'Tillæg (kr.)'], ['hon_total', 'Honorar i alt (kr.)'], ['dep_pct', 'Depositum %'], ['dep_kr', 'Depositum kr.'], ['bet_dato_felt', 'Betales senest den'], ['regnr', 'Reg.nr.'], ['kontonr', 'Konto'], ['mobilepay', 'MobilePay']],
  'Underskrift' => [['sign_opt_navn', 'REPLIKA – navn med blokbogstaver'], ['sign_opt_dato', 'REPLIKA – dato'], ['sign_arr_navn', 'Arrangør – navn (valgfrit)'], ['sign_arr_dato', 'Arrangør – dato (valgfrit)']],
];
$CL = ['format_party' => 'REPLIKA Partyband', 'format_unplugged' => 'REPLIKA Unplugged', 'moms_fri' => 'Momsfrit', 'moms_excl' => 'Ekskl. moms', 'bet_depositum' => 'Depositum', 'bet_bank' => 'Bankoverførsel efter optræden', 'bet_dato' => 'Betales senest den …', 'bet_kontant' => 'Kontant / MobilePay på dagen'];
define('RPM_STYLE', 1);
?><!doctype html><html lang="da"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Kontrakt – <?= h(job_title($j)) ?></title><?php require __DIR__.'/style.php'; ?></head><body>
<main class="wrap" style="max-width:900px">
<p><a href="./?t=kom#j<?= h(rawurlencode($id)) ?>">‹ Tilbage til jobbet</a></p>
<h2>Kontrakt: <?= h(job_title($j)) ?> · <?= h(dk($j['dato'])) ?></h2>
<p class="muted small">Felterne er udfyldt ud fra jobbet. Ret og supplér, tryk <b>Lav kontrakt</b> – så åbner den færdige kontrakt, som du gemmer som PDF og sender til kunden. Dine rettelser gemmes på jobbet.</p>
<form method="post" target="_blank"><?= csrf_field() ?><input type="hidden" name="id" value="<?= h($id) ?>">
<?php foreach ($F as $sek => $rows): ?>
  <div class="card"><b><?= h($sek) ?></b><div class="grid2">
  <?php foreach ($rows as [$k, $l]): ?><div><label><?= h($l) ?></label><input name="v[<?= h($k) ?>]" value="<?= h($V[$k]) ?>"></div><?php endforeach; ?>
  </div>
  <?php if ($sek === 'Arrangement'): ?><p class="row small"><?php foreach (['format_party', 'format_unplugged'] as $k) echo '<label class="chk"><input type="checkbox" name="c['.$k.']" value="1"'.($C[$k] ? ' checked' : '').'> '.h($CL[$k]).'</label>'; ?></p><?php endif; ?>
  <?php if ($sek === 'Sluttid og honorar'): ?><p class="row small" style="flex-wrap:wrap"><?php foreach (['moms_fri', 'moms_excl', 'bet_depositum', 'bet_bank', 'bet_dato', 'bet_kontant'] as $k) echo '<label class="chk"><input type="checkbox" name="c['.$k.']" value="1"'.($C[$k] ? ' checked' : '').'> '.h($CL[$k]).'</label>'; ?></p><?php endif; ?>
  </div>
<?php endforeach; ?>
  <div class="card"><b>Særlige aftaler</b><textarea name="v[saerlige_aftaler]" rows="4" placeholder="Fx catering, overnatning, dresscode, ønskesange, første dans"><?= h($V['saerlige_aftaler']) ?></textarea></div>
  <p class="row"><button class="btn">📄 Lav kontrakt</button></p>
</form>
<div class="card"><b>✍️ Kontrakten er underskrevet</b>
  <?php if (!empty($j['kontrakt_underskrevet'])): ?><p class="small">Registreret som underskrevet <?= h(dk($j['kontrakt_underskrevet'], false)) ?> (<?= h($j['kontrakt_hvordan'] ?? 'fysisk') ?>).</p><?php endif; ?>
  <p class="muted small">Når kunden har underskrevet – på papir eller digitalt – registrerer du det her. Står jobbet som forespørgsel, bliver det bekræftet, og hele bandet får push-besked (og mail).</p>
  <form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="a" value="underskrevet"><input type="hidden" name="id" value="<?= h($id) ?>">
    <div><label>Underskrevet den</label><input type="date" name="dato" value="<?= h($j['kontrakt_underskrevet'] ?? date('Y-m-d')) ?>"></div>
    <div><label>Hvordan</label><select name="hvordan"><option value="fysisk">På papir</option><option value="digitalt"<?= ($j['kontrakt_hvordan'] ?? '') === 'digitalt' ? ' selected' : '' ?>>Digitalt</option></select></div>
    <div style="align-self:end"><button class="btn">✍️ Registrér som underskrevet</button></div></form></div></main></body></html>
