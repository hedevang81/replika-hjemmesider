<?php
// REPLIKA – offentligt repertoire for kunder. Viser kun titel, kunstner og år for sange markeret "Vis for kunder" i Backstage.
declare(strict_types=1);
define('RPM', 1);
error_reporting(0); ini_set('display_errors', '0');
require dirname(__DIR__).'/medlemmer/core.php';
$S = array_values(array_filter(load('sange'), fn($s) => rpm_kunde($s) && trim((string)($s['titel'] ?? '')) !== ''));
if (isset($_GET['json'])) {   // bruges af ønskelisten på forsiden
  $o = $_SERVER['HTTP_ORIGIN'] ?? '';
  if (in_array($o, ['https://www.replikapartyband.dk', 'https://replikapartyband.dk', 'https://www.replikaunplugged.dk', 'https://replikaunplugged.dk'], true)) { header('Access-Control-Allow-Origin: '.$o); header('Vary: Origin'); }
  header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: public, max-age=600');
  echo json_encode(array_map(fn($s) => [(string)$s['titel'], (string)($s['kunstner'] ?? ''), (preg_match('/\d{4}/', (string)($s['aar'] ?? ''), $m) ? (int)$m[0] : 0)], $S), JSON_UNESCAPED_UNICODE); exit;
}
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: public, max-age=600');
$dec = function (array $s): string { $y = preg_match('/\d{4}/', (string)($s['aar'] ?? ''), $m) ? (int)$m[0] : 0; return $y >= 1900 && $y <= 2100 ? (string)(intdiv($y, 10) * 10) : ''; };
$G = []; foreach ($S as $s) $G[$dec($s)][] = $s;
uksort($G, fn($a, $b) => ((string)$a === '' ? 9999 : (int)$a) <=> ((string)$b === '' ? 9999 : (int)$b));
foreach ($G as &$l) usort($l, fn($a, $b) => strcasecmp($a['titel'], $b['titel'])); unset($l);
$e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$navn = fn($d) => ($d = (string)$d) === '' ? 'Og meget mere' : ((int)$d >= 2000 ? "{$d}'erne" : "'".substr($d, 2)."'erne");
?><!DOCTYPE html>
<html lang="da"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Repertoire | REPLIKA Partyband</title>
<meta name="description" content="Se de <?= count($S) ?> sange, REPLIKA Partyband spiller – danske og internationale hits fra 50'erne til i dag. 100 % livemusik til fester i Midt- og Østjylland.">
<link rel="canonical" href="https://www.replikapartyband.dk/repertoire/">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=Tilt+Neon&display=swap" rel="stylesheet">
<style>
:root{--bg:#050507;--card:#121118;--line:#24222d;--mut:#9a96a6;--txt:#f2f0f5;--pink:#ff4fd8;--gold:#d9b77e}
*{box-sizing:border-box;margin:0}body{background:var(--bg);color:var(--txt);font-family:'Poppins',system-ui,sans-serif;line-height:1.55;-webkit-font-smoothing:antialiased}
a{color:inherit}.w{max-width:1080px;margin:0 auto;padding:0 20px}
.hl{display:flex;align-items:center;gap:18px}.back{color:#ddd;text-decoration:none;font-size:15px;border:1px solid var(--line);padding:8px 14px;border-radius:999px;white-space:nowrap}.back:hover{border-color:var(--pink);color:#fff}
header{position:sticky;top:0;z-index:5;background:#050507f2;border-bottom:1px solid var(--line)}
header .w{display:flex;align-items:center;justify-content:space-between;height:64px}
.logo{font-family:'Tilt Neon',sans-serif;font-size:28px;text-decoration:none;color:#fff;text-shadow:0 0 6px var(--pink),0 0 18px var(--pink)}
.cta{background:var(--pink);color:#111;font-weight:600;text-decoration:none;padding:10px 18px;border-radius:999px;font-size:15px;white-space:nowrap}
.hero{padding:56px 0 24px;text-align:center}.kick{color:var(--gold);letter-spacing:.25em;text-transform:uppercase;font-size:13px;font-weight:600}
h1{font-size:clamp(32px,6vw,54px);line-height:1.1;margin:10px 0 14px;font-weight:700}h1 span{color:var(--pink)}
.lead{color:var(--mut);max-width:620px;margin:0 auto;font-size:17px}
.bar{display:flex;gap:10px;flex-wrap:wrap;justify-content:center;margin:26px 0 8px}
.bar input{flex:1 1 320px;max-width:460px;background:var(--card);border:1px solid var(--line);color:var(--txt);border-radius:999px;padding:13px 20px;font:inherit;font-size:16px}
.bar input:focus{outline:none;border-color:var(--pink)}
.jump{display:flex;gap:8px;flex-wrap:wrap;justify-content:center;margin:10px 0 0}.jump a{border:1px solid var(--line);border-radius:999px;padding:6px 14px;font-size:14px;color:var(--mut);text-decoration:none}.jump a:hover{border-color:var(--gold);color:var(--gold)}
section{padding:30px 0 6px;scroll-margin-top:70px}h2{font-size:24px;font-weight:600;margin-bottom:14px;color:var(--gold)}h2 small{color:var(--mut);font-size:14px;font-weight:400;margin-left:6px}
ul{list-style:none;padding:0;display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:8px}
li{background:var(--card);border:1px solid var(--line);border-radius:12px;padding:11px 16px}li b{font-weight:600;display:block}li span{color:var(--mut);font-size:14px}
.none{display:none;text-align:center;color:var(--mut);padding:30px 0}
.box{margin:46px 0 60px;background:linear-gradient(135deg,#ff4fd81f,#d9b77e14);border:1px solid var(--line);border-radius:20px;padding:34px 26px;text-align:center}
.box h3{font-size:26px;margin-bottom:8px}.box p{color:var(--mut);max-width:560px;margin:0 auto 20px}
footer{border-top:1px solid var(--line);padding:26px 0;color:var(--mut);font-size:14px;text-align:center}footer a{color:var(--gold)}
@media(max-width:600px){.hl{gap:10px}.back{padding:7px 11px;font-size:13px}.logo{font-size:22px}.cta{padding:9px 14px;font-size:14px}.hero{padding-top:38px}ul{grid-template-columns:1fr}}
</style></head><body>
<header><div class="w"><div class="hl"><a class="back" href="/" onclick="if(document.referrer.indexOf(location.host)>-1&&history.length>1){history.back();return false}">&#8592; Tilbage</a><a class="logo" href="/">REPLIKA</a></div><a class="cta" href="/#booking">Tjek jeres dato</a></div></header>
<main class="w">
  <div class="hero"><div class="kick">Repertoire</div><h1>Sange vi <span>spiller</span></h1>
    <p class="lead"><?= count($S) ?> danske og internationale hits, som vi spiller live til fester. Vi sammensætter aftenen efter jeres gæster og stemningen på dansegulvet.</p>
    <div class="bar"><input type="search" id="q" placeholder="Søg efter sang eller kunstner …" aria-label="Søg i repertoiret"></div>
    <nav class="jump"><?php foreach ($G as $d => $l): ?><a href="#d<?= $e($d ?: 'mere') ?>"><?= $e($navn($d)) ?></a><?php endforeach; ?></nav></div>
  <?php foreach ($G as $d => $l): ?>
  <section id="d<?= $e($d ?: 'mere') ?>"><h2><?= $e($navn($d)) ?><small><?= count($l) ?> sange</small></h2><ul>
    <?php foreach ($l as $s): ?><li data-q="<?= $e(mb_strtolower($s['titel'].' '.($s['kunstner'] ?? ''))) ?>"><b><?= $e($s['titel']) ?></b><span><?= $e($s['kunstner'] ?? '') ?><?= !empty($s['aar']) ? ' · '.$e($s['aar']) : '' ?></span></li><?php endforeach; ?>
  </ul></section>
  <?php endforeach; ?>
  <p class="none" id="none">Ingen sange matcher din søgning – men skriv jeres ønske i forespørgslen, så vender vi tilbage.</p>
  <div class="box"><h3>Har I et ønske til aftenen?</h3><p>Skriv jeres yndlingssange i forespørgslen, så tager vi dem med i planlægningen af jeres fest.</p><a class="cta" href="/#booking">Tjek jeres dato</a></div>
</main>
<footer><div class="w">REPLIKA Partyband · Herning · <a href="tel:+4530297260">30 29 72 60</a> · <a href="mailto:booking@replikapartyband.dk">booking@replikapartyband.dk</a> · <a href="/">Forside</a></div></footer>
<script>
const q=document.getElementById('q'),none=document.getElementById('none');
q.addEventListener('input',()=>{const s=q.value.trim().toLowerCase();let any=false;document.querySelectorAll('section').forEach(sec=>{let n=0;sec.querySelectorAll('li').forEach(li=>{const v=!s||li.dataset.q.includes(s);li.style.display=v?'':'none';if(v)n++;});sec.style.display=n?'':'none';if(n)any=true;});none.style.display=any?'none':'block';});
</script>
</body></html>
