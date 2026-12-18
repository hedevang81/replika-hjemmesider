<?php
// REPLIKA scene – sangtekster/akkorder på iPad, styret af lederen. Alle andre følger automatisk.
declare(strict_types=1);
define('RPM', 1);
error_reporting(0); ini_set('display_errors', '0');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: private, no-store');
require __DIR__.'/core.php';
require __DIR__.'/session.php';
$me = me(); if (!$me) { header('Location: ./'); exit; }
$SANGE = load('sange'); $SAET = load('saetlister');
$byKey = []; foreach ($SANGE as $s) $byKey[mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', '', $s['titel']))] = $s['id'];
$liste = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($_GET['liste'] ?? ''));
$single = (string)($_GET['sang'] ?? '');
$entries = []; $titel = 'Standardsætliste';
if ($single !== '') {
  usort($SANGE, fn($a, $b) => strcasecmp($a['titel'], $b['titel']));
  $bnd = ($_GET['band'] ?? '') === 'U' ? 'Unplugged' : (($_GET['band'] ?? '') === 'P' ? 'Partyband' : '');
  foreach ($SANGE as $s) if ($bnd === '' || in_array($s['band'] ?? 'Partyband', [$bnd, 'Begge'], true)) $entries[] = ['id' => $s['id']];
  $titel = 'Alle sange'; $liste = '';
} else {
  if ($liste === '') $liste = 'standard';
  $txt = $SAET[$liste] ?? ''; $tplU = false; foreach (skabeloner() as $tt) if ($tt['id'] === $liste && ($tt['band'] ?? '') === 'Unplugged') $tplU = true;
  if (trim($txt) === '' && !$tplU) $txt = $SAET['standard'] ?? '';
  if (($tn = skabelon_navn($liste)) !== null) $titel = $tn;
  else { foreach (load('spillejob') as $j) if ($j['id'] === $liste) $titel = job_title($j).' · '.dk($j['dato'], false);
    if ($titel === 'Standardsætliste') { [$items] = all_items(); foreach ($items as $j) if ($j['id'] === $liste) $titel = job_title($j).' · '.dk($j['dato'], false); } }
  foreach (preg_split('/\r?\n/', $txt) as $l) { $l = trim($l); if ($l === '') continue;
    if (preg_match('/^-{2,}\s*(.*?)\s*-*$/u', $l, $m)) { $entries[] = ['saet' => $m[1] ?: 'Pause']; continue; }
    $k = mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', '', preg_replace('/\s+[–-]\s+.*$/u', '', $l)));
    $entries[] = isset($byKey[$k]) ? ['id' => $byKey[$k]] : ['ukendt' => $l]; }
}
$songs = []; foreach (load('sange') as $s) $songs[$s['id']] = ['t' => $s['titel'], 'a' => $s['kunstner'], 'y' => $s['aar'], 'k' => $s['toneart'], 'b' => $s['tempo'], 'n' => $s['note'], 'c' => $s['akk'] ?? '', 'l' => array_map(fn($x) => [$x[0], $x[1]], rpm_lyt($s)), 'x' => $s['tekst'], 'tr' => (int)($s['transp'] ?? 0), 'd' => rpm_dur($s['varighed'] ?? ''), 'ly' => rpm_lys($s)];
$cfg = ['me' => $me, 'leder' => is_leader(), 'leaders' => array_map('fornavn', leaders()), 'liste' => $liste, 'titel' => $titel, 'csrf' => $_SESSION['csrf'], 'start' => $single];
?><!doctype html>
<html lang="da"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover,user-scalable=no">
<meta name="robots" content="noindex,nofollow"><meta name="apple-mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-status-bar-style" content="black-translucent"><meta name="theme-color" content="#000">
<title>Backstage – scene</title><meta name="apple-mobile-web-app-title" content="Backstage"><link rel="manifest" href="manifest.webmanifest"><link rel="apple-touch-icon" href="ikon-180.png">
<style>
:root{--pink:#ff4fb8;--gold:#e8c27a;--mut:#8f889d;--line:#26222e;--fs:30px}
*{box-sizing:border-box;-webkit-tap-highlight-color:transparent}html,body{margin:0;background:#000;color:#f3f0f7;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;height:100%;overscroll-behavior:none}
.top{position:fixed;top:0;left:0;right:0;z-index:5;background:#000;border-bottom:1px solid var(--line);padding:max(6px,env(safe-area-inset-top)) 10px 6px;display:flex;flex-wrap:wrap;align-items:center;gap:5px 8px}.top button{padding:6px 10px}
.top>.meta{flex:1 1 100%;flex-wrap:nowrap;overflow-x:auto;margin:0;gap:6px;scrollbar-width:none;-webkit-overflow-scrolling:touch}.top>.meta::-webkit-scrollbar{display:none}.top>.meta>*{flex:0 0 auto;white-space:nowrap}
.top .ti{flex:1;min-width:120px}.top .ti b{display:block;font-size:24px;font-weight:800;letter-spacing:.01em;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.top .ti span{color:var(--mut);font-size:14px}
.noak .ch,.noak .cl,.noak .lc{display:none}.akk{background:#ffffff0d;border:1px solid #d9a72b55;border-radius:12px;padding:10px 14px;margin:0 0 14px;font-family:ui-monospace,Menlo,Consolas,monospace;font-size:15px;line-height:1.55}.akk[hidden]{display:none}.akk div{display:flex;gap:10px}.akk b{color:#d9a72b;min-width:8.5em;font-weight:700;font-family:system-ui,sans-serif;font-size:13px;padding-top:2px}.meta i.akb{cursor:pointer;color:#d9a72b;border:1px solid #d9a72b66}.meta i.akb.on{background:#d9a72b;color:#111}.meta a.lk{font-size:13px;padding:2px 9px;border-radius:999px;background:#ffffff12;color:#ddd;text-decoration:none;border:1px solid #ffffff22}.meta a.lk:active{background:#ffffff30}.meta{display:flex;gap:8px;flex-wrap:wrap;margin-top:3px}.meta i{font-style:normal;font-size:13px;padding:2px 8px;border-radius:999px;background:#ffffff12}.meta i.k{background:#ff4fb833;color:#ff8fd0;font-weight:800;font-size:15px;padding:2px 10px}.meta i.ly{background:#7a5cff26;color:#c9b8ff}.meta i.n{background:#e8c27a33;color:var(--gold);font-weight:800;font-size:15px;padding:2px 10px}
button{touch-action:manipulation;-webkit-user-select:none;user-select:none;font:inherit;color:inherit;background:#17141d;border:1px solid var(--line);border-radius:10px;padding:8px 12px;cursor:pointer}button.on{border-color:var(--pink);color:var(--pink)}
.st{font-size:12.5px;color:var(--mut);white-space:nowrap}.st b{display:inline-block;width:9px;height:9px;border-radius:50%;background:#555;margin-right:5px;vertical-align:0}.st.ok b{background:#62d39a}.st.lead b{background:var(--pink)}
main{padding:calc(84px + env(safe-area-inset-top)) 18px calc(130px + env(safe-area-inset-bottom));max-width:1100px;margin:0 auto}
.ly{font-size:var(--fs);line-height:1.36;column-gap:44px;column-fill:auto}.ly .v{break-inside:avoid;-webkit-column-break-inside:avoid;margin:0 0 .8em}.ly b{font-weight:800;color:#fff}
.ly .l{white-space:nowrap}.ly .l:empty::after{content:'\00a0'}
.xb{display:none;background:#e8c27a22;border:1px solid var(--gold);color:var(--gold);border-radius:10px;padding:6px 12px;font-size:15px;font-weight:700;white-space:nowrap}.xb.on{display:inline-block}
.az input{display:block;width:calc(100% - 32px);margin:0 16px 10px;padding:11px 14px;font-size:17px;border-radius:10px;border:1px solid var(--line);background:#15131c;color:#fff}.az .h{padding:8px 16px 4px;color:var(--gold);font-weight:800;font-size:14px;border-bottom:1px solid #1b1820}
.cb{color:#5eaeff}.cr{color:#ff6363}.cg{color:#4fe384}.cb b,.cr b,.cg b{color:inherit}
main.fitm{padding-bottom:0;max-width:none}main.fitm .ly{overflow:hidden}
pre{white-space:pre-wrap;font:inherit;font-size:var(--fs);line-height:1.45;margin:0}
.ch{color:#fff;font-weight:700;font-size:.72em;vertical-align:.55em;margin:0 .12em}.ins{color:var(--gold);font-style:italic;font-size:.8em}.cl{color:#fff;font-weight:700}
.empty{color:var(--mut);font-size:22px;margin-top:20vh;text-align:center}
.brk{text-align:center;margin-top:28vh}.brk b{font-size:48px;color:var(--gold);display:block}
.bot{position:fixed;left:0;right:0;bottom:0;z-index:5;background:#000;border-top:1px solid var(--line);padding:8px 12px max(8px,env(safe-area-inset-bottom));display:flex;gap:8px;align-items:center}
.bot .nx{flex:1;min-width:0;color:var(--mut);font-size:15px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.bot .nx b{color:#ddd}
.big{font-size:22px;padding:10px 20px}
.drawer{position:fixed;top:0;right:0;bottom:0;left:0;z-index:9;background:#000c;display:none}.drawer.on{display:block}.drawer .p{position:absolute;right:0;top:0;bottom:0;width:min(420px,90vw);background:#0e0c12;border-left:1px solid var(--line);overflow:auto;padding:max(12px,env(safe-area-inset-top)) 0 20px}
.drawer h3{margin:4px 16px 10px;font-size:15px;color:var(--mut)}.drawer a{display:block;padding:11px 16px;color:#eee;text-decoration:none;border-bottom:1px solid #1b1820;font-size:17px}.drawer a.cur{background:#ff4fb822;color:var(--pink)}.drawer a.s{color:var(--gold);font-weight:700;font-size:14px}.drawer a small{color:var(--mut)}
@media(max-width:600px){.top .ti{flex:1 1 100%;order:-1}.top .ti b{font-size:21px}.top button{padding:6px 9px;font-size:14px}.st{font-size:11px}main{padding:calc(132px + env(safe-area-inset-top)) 14px calc(130px + env(safe-area-inset-bottom))}main.fitm{padding-top:132px}:root{--fs:21px}.ly{line-height:1.42}.big{font-size:18px;padding:8px 16px}}
.bk{font-size:18px;font-weight:800;padding:9px 16px;border-color:#ffffff40;background:#24202c;white-space:nowrap}
.trw{display:inline-flex;align-items:center;gap:2px}.trw b{min-width:22px;text-align:center;font-size:13px;color:var(--pink)}.dsum{margin:-4px 16px 10px;font-size:13px;color:var(--gold)}
</style></head><body>
<div class="top"><button class="bk" onclick="location.href='./?t=sange'" aria-label="Tilbage til menuen">‹ Menu</button>
  <div class="ti"><b id="ti">…</b></div>
  <span class="st" id="st"><b></b><span id="stt">…</span></span>
  <button id="fl" class="on">Følg</button><button id="ld" hidden>Styr</button>
  <button id="fit" title="Hele sangen på skærmen" onclick="auto=!auto;try{localStorage.setItem('rpm_fit',auto?'1':'0')}catch(e){};fit()">⤢ Hel</button><span id="trw" class="trw"><button onclick="tr(-1)" title="Transponér ned">♭</button><b id="trv">0</b><button onclick="tr(1)" title="Transponér op">♯</button></span><button onclick="fs(-2)">A−</button><button onclick="fs(2)">A+</button><button id="az" title="Alle sange A–Å">A–Å</button><button id="ls">☰</button><div class="meta" id="mt"></div></div>
<main id="m"></main>
<div class="bot"><button class="big" id="pv">◀</button><div class="nx" id="nx"></div><button class="xb" id="xb">↩ Tilbage til sætlisten</button><span class="st" id="pos"></span><button class="big" id="nv">▶</button></div>
<div class="drawer az" id="azd"><div class="p"><h3>Alle sange A–Å <small>– spil en sang uden for sætlisten</small></h3><input id="azq" type="search" placeholder="Søg titel eller kunstner …" autocomplete="off"><div id="azl"></div></div></div>
<div class="drawer" id="dr"><div class="p"><h3 id="dt"></h3><div id="dsum" class="dsum"></div><div id="dl"></div></div></div>
<script>
/* Fejlsøgning på ældre iPads: scene.php?...&dbg=1 viser fejl og hvad der rammes ved berøring */
if(/[?&]dbg=1/.test(location.search)){ var DB=document.createElement('div'); DB.style.cssText='position:fixed;left:0;right:0;bottom:70px;z-index:99;background:#300;color:#fff;font:12px monospace;padding:6px;max-height:40%;overflow:auto;pointer-events:none';
  document.body.appendChild(DB); var dlog=function(m){ DB.innerHTML=String(m).replace(/</g,'&lt;')+'<br>'+DB.innerHTML; };
  window.onerror=function(m,u,l,c){ dlog('FEJL: '+m+' (linje '+l+':'+c+')'); };
  document.addEventListener('touchstart',function(e){ var t=e.touches[0], el=document.elementFromPoint(t.clientX,t.clientY); dlog('rør '+Math.round(t.clientX)+','+Math.round(t.clientY)+' → '+(el?el.tagName+(el.id?'#'+el.id:'')+(el.className?'.'+el.className:''):'intet')); },{passive:true,capture:true});
  document.addEventListener('click',function(e){ var el=e.target; dlog('klik → '+el.tagName+(el.id?'#'+el.id:'')); },true);
  dlog('dbg klar · '+navigator.userAgent.replace(/.*OS ([\d_]+).*/,'iOS $1')+' · '+innerWidth+'x'+innerHeight); }
const CFG=<?= json_encode($cfg, JSON_UNESCAPED_UNICODE|JSON_HEX_TAG) ?>, SONGS=<?= json_encode($songs, JSON_UNESCAPED_UNICODE|JSON_HEX_TAG) ?>, LIST=<?= json_encode($entries, JSON_UNESCAPED_UNICODE|JSON_HEX_TAG) ?>;
const $=s=>document.querySelector(s); let idx=0, follow=!CFG.leder, lead=CFG.leder&&CFG.liste!=='', lastV=0, online=false;
const esc=s=>String(s).replace(/[&<>"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
/* Transponering: ♭/♯ flytter akkorder og toneart. Gemmes pr. sang på denne enhed (sangens standard sættes under Ret sang). */
const NS=['C','C#','D','D#','E','F','F#','G','G#','A','A#','H'], NF=['C','Db','D','Eb','E','F','Gb','G','Ab','A','Bb','H'];
let TR=0, TRB=false;
function nIdx(n){ const m={C:0,D:2,E:4,F:5,G:7,A:9,H:11,B:11}; let v=m[n[0].toUpperCase()]; if(v===undefined) return -1; if(n[1]==='#') v++; else if(n[1]==='b'&&n.length>1) v--; return (v+12)%12; }
function trNote(n,k){ const i=nIdx(n); if(i<0||!k) return n; const o=(i+k+120)%12; let r=(TRB?NF:NS)[o]; if(n[0]==='B'&&!TRB) r=r.replace('H','B'); return n[0]===n[0].toLowerCase()?r.toLowerCase():r; }
function trChord(c,k){ if(!k) return c; return c.replace(/(^|\/|\s)([A-Ha-h](?:#|b)?)/g,(m,p,n)=>p+trNote(n,k)); }
function trKey(key,k){ if(!key||!k) return key; return key.replace(/^\s*([A-Ha-h](?:is|es|#|b)?)/,(m,n)=>{ const nn=n.replace(/is$/,'#').replace(/es$/,'b'); return trNote(nn,k); }); }
function fmtLine(l){ if(/^\s*#/.test(l)) return '<span class="ins">'+esc(l.replace(/^\s*#\s?/,''))+'</span>';
  const plain=l.replace(/\*\*|\{[rgb]\}|\{\/\}/g,''); const only=plain.trim()&&plain.replace(/\[[^\]]+\]/g,'').trim()==='';
  let e=esc(l).replace(/\[([^\]]{1,12})\]/g,(m,c)=>'<span class="'+(only?'cl':'ch')+'">'+esc(trChord(c,TR))+'</span>'+(only?' ':''));
  let open=0; e=e.replace(/\{([rgb])\}/g,(m,c)=>{open++;return '<span class="c'+c+'">';}).replace(/\{\/\}/g,()=>{ if(!open) return ''; open--; return '</span>'; });
  let b=0; e=e.replace(/\*\*/g,()=>(b++%2?'</b>':'<b>')); if(b%2) e+='</b>'; while(open-->0) e+='</span>';
  return e||'&nbsp;'; }
function lyr(t){ if(!t||!t.trim()) return '<div class="empty">Ingen tekst lagt ind endnu.</div>';
  const V=t.replace(/\r/g,'').split(/\n\s*\n/); return '<div class="ly">'+V.map(v=>'<div class="v">'+v.split('\n').map(l=>{ const h=fmtLine(l); return '<div class="l'+(/class="cl"/.test(h)?' lc':'')+'">'+h+'</div>'; }).join('')+'</div>').join('')+'</div>'; }
/* Hel sang på skærmen: find største skrift (evt. i 2-3 spalter), så hele sangen kan ses uden at rulle */
const phone=Math.min(screen.width,screen.height)<600;   // telefon: rul i stedet for at presse hele sangen ind
let auto=(localStorage.getItem('rpm_fit')||(phone?'0':'1'))==='1';
function fit(){ const m=$('#m'), ly=m.querySelector('.ly'); $('#fit').classList.toggle('on',auto); m.style.paddingTop=(document.querySelector('.top').offsetHeight+12)+'px';
  if(!ly){ m.classList.remove('fitm'); return; }
  if(!auto){ m.classList.remove('fitm'); ly.style.cssText=''; narrow(ly); return; }
  const tH=document.querySelector('.top').offsetHeight, bH=document.querySelector('.bot').offsetHeight;
  m.classList.add('fitm'); m.style.paddingTop=(tH+10)+'px';
  const H=innerHeight-tH-bH-20; ly.style.height=H+'px';
  const ok=(c,f)=>{ ly.style.columnCount=c; ly.style.fontSize=f+'px'; if(ly.scrollWidth>ly.clientWidth+2) return false; const R=ly.getBoundingClientRect(); for(const v of ly.children){ const r=v.getBoundingClientRect(); if(r.bottom>R.bottom+1||r.right>R.right+2) return false; } return !wide(ly); };
  const maxF=Math.min(46,Math.max(18,parseInt(localStorage.getItem('rpm_fmax'))||40)); let best=null;
  const cols=innerWidth>=1000&&innerWidth>innerHeight?[1,2,3]:(innerWidth>=700?[1,2]:[1]);
  for(const c of cols){ let lo=12,hi=maxF,f=0; while(lo<=hi){ const mid=(lo+hi)>>1; if(ok(c,mid)){f=mid;lo=mid+1;} else hi=mid-1; }
    if(f&&(!best||f>best.f+1)) best={c,f}; if(c===1&&f>=24) break; /* én spalte foretrækkes, når skriften er stor nok */ }
  if(best&&best.f>=(innerWidth<600?19:18)){ ok(best.c,best.f); }
  else { /* for lang til én skærm: læsbar skrift og rul ned */ ly.style.height=''; ly.style.columnCount=1; ly.style.fontSize=Math.max(18,Math.min(28,(parseInt(localStorage.getItem('rpm_fs'))||(innerWidth<600?21:26))))+'px'; m.classList.remove('fitm'); m.style.paddingTop=(tH+12)+'px'; narrow(ly); } }
/* Hver linje på én linje: findes en linje, der er for bred, gøres skriften mindre, til alle linjer passer i bredden */
function wide(ly){ for(const l of ly.querySelectorAll('.l')) if(l.scrollWidth>l.clientWidth+1) return true; return false; }
function narrow(ly){ let f=parseFloat(getComputedStyle(ly).fontSize); while(f>12&&wide(ly)){ f-=1; ly.style.fontSize=f+'px'; } }
addEventListener('resize',()=>fit()); addEventListener('orientationchange',()=>setTimeout(fit,300));
function tr(d){ const e=LIST[idx]; if(!e||!e.id) return; TR=Math.max(-11,Math.min(11,TR+d)); if(TR===12||TR===-12) TR=0; try{localStorage.setItem('rpm_tr_'+e.id,TR)}catch(x){} const y=scrollY; show(idx,false); scrollTo(0,y); }
function mmss(t){ t=Math.round(t); return Math.floor(t/60)+':'+String(t%60).padStart(2,'0'); }
function name(e){ return e.saet?('— '+e.saet+' —'):(e.id&&SONGS[e.id]?SONGS[e.id].t:(e.ukendt||'?')); }
let extra=null;   // id på en sang uden for sætlisten (A–Å); sætlisten husker, hvor vi var
let AKK=(()=>{ try{ return localStorage.getItem('rpm_akk2')!=='0'; }catch(e){ return true; } })();
document.documentElement.classList.toggle('noak',!AKK);
function akkHtml(c){ return c.split(/\r?\n/).filter(l=>l.trim()).map(l=>{ const m=/^\s/.test(l)?null:l.match(/^([^:]{1,40}):\s*(.*)$/); const ch=m?m[2]:l;
  const t=TR?ch.split(/(\s+)/).map(w=>/^\(?[A-H](?:#|b)?(?:maj|min|m|sus|dim|aug|add|\d)*(?:\/[A-H](?:#|b)?)?\)?[,.]?$/.test(w)?w.replace(/[A-H](?:#|b)?/g,x=>trNote(x,TR)):w).join(''):ch;
  return '<div>'+'<b>'+(m?esc(m[1]):'')+'</b><span>'+esc(t)+'</span></div>'; }).join(''); }
document.addEventListener('click',e=>{ const b=e.target.closest&&e.target.closest('.akb'); if(!b) return; AKK=!AKK; try{ localStorage.setItem('rpm_akk2',AKK?'1':'0'); }catch(x){} document.documentElement.classList.toggle('noak',!AKK);
  b.classList.toggle('on',AKK); const a=document.querySelector('.akk'); if(a) a.hidden=!AKK; if(typeof fit==='function') fit(); });
function show(i,push){ if(!LIST.length&&!extra){ $('#m').innerHTML='<div class="empty">Sætlisten er tom.</div>'; return; }
  if(i!==null) { idx=Math.max(0,Math.min(LIST.length-1,i)); extra=null; }
  const e=extra?{id:extra}:LIST[idx], s=e.id?SONGS[e.id]:null;
  $('#xb').classList.toggle('on',!!extra); $('#xb').textContent='↩ Tilbage til: '+(LIST[idx]?name(LIST[idx]):'sætlisten');
  TR=s?(()=>{ const v=localStorage.getItem('rpm_tr_'+e.id); return v===null?(s.tr||0):parseInt(v)||0; })():0; TRB=s?/\[[^\]]*[A-H]b/.test(s.x)||/[A-H]b/.test(s.c||'')||/b/.test((s.k||'').split(' ')[0]):false;
  $('#ti').textContent=e.saet?e.saet:(s?s.t:(e.ukendt||''));
  $('#mt').innerHTML=s?[s.a&&'<i>'+esc(s.a)+(s.y?' ('+esc(s.y)+')':'')+'</i>',(s.k||TR)&&'<i class="k">'+esc(TR?trKey(s.k||'',TR)+' ('+(TR>0?'+':'')+TR+')':s.k)+'</i>',s.b&&'<i>'+esc(s.b)+' BPM</i>',s.n&&'<i class="n">'+esc(s.n)+'</i>',s.ly&&s.ly.p&&'<i class="ly" title="'+esc([s.ly.f,s.ly.m,s.ly.x].filter(Boolean).join(' · '))+'">💡 '+esc(s.ly.p+' · '+s.ly.t+(s.ly.r&&s.ly.r!=='Ingen'?' · røg '+s.ly.r.toLowerCase():'')+(s.ly.g?' · glider videre →':''))+'</i>',(s.c||/\[[A-H][^\]]{0,12}\]/.test(s.x||''))&&'<i class="akb'+(AKK?' on':'')+'" role="button">🎸 Akkorder</i>'].concat((s.l||[]).map(x=>'<a class="lk" href="'+esc(x[1])+'" target="_blank" rel="noopener">'+(x[0]==='Spotify'?'🟢 ':x[0]==='YouTube'?'▶ ':x[0]==='YouSee'?'🔵 ':'🎧 ')+esc(x[0])+'</a>')).filter(Boolean).join(''):(e.ukendt?'<i class="n">Sangen findes ikke i arkivet</i>':'');
  $('#m').innerHTML=e.saet?'<div class="brk"><b>'+esc(e.saet)+'</b>Næste: '+esc(name(LIST[idx+1]||{}))+'</div>':(s?(s.c&&!/\[[A-H][^\]]{0,12}\]/.test(s.x||'')?'<div class="akk"'+(AKK?'':' hidden')+'>'+akkHtml(s.c)+'</div>':'')+lyr(s.x):'<div class="empty">'+esc(e.ukendt||'')+'</div>');
  const n=extra?null:LIST[idx+1]; $('#nx').innerHTML=extra?'<b style="color:var(--gold)">Uden for sætlisten</b>':n?'Næste: <b>'+esc(name(n))+'</b>'+(n.id&&SONGS[n.id]&&SONGS[n.id].k?' · '+esc(SONGS[n.id].k):''):'<b>Sidste sang</b>';
  $('#trv').textContent=TR?((TR>0?'+':'')+TR):'0'; $('#trw').hidden=!s||!(/\[[^\]]+\]/.test(s.x||'')||s.c);
  $('#pos').textContent=extra?'':(idx+1)+'/'+LIST.length; window.scrollTo(0,0); drawList(); fit();
  if(push&&lead) send(); }
function go(d){ if(follow&&!lead&&online) { follow=false; ui(); } show(extra?idx:idx+d,true); }   /* fra en ekstra sang: tilbage til sætlisten, hvor vi slap */
function showExtra(id,push){ if(!SONGS[id]) return; extra=id; show(null,push); }
function send(){ fetch('sync.php',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF':CFG.csrf},body:JSON.stringify({liste:CFG.liste,idx:idx,sang:extra||(LIST[idx]||{}).id||'',ekstra:!!extra})}).then(r=>r.json()).then(j=>{ if(j.v) lastV=j.v; online=true; ui(); }).catch(()=>{ online=false; ui(); }); }
function poll(){ fetch('sync.php',{cache:'no-store'}).then(r=>r.json()).then(j=>{ online=true;
    if(follow&&!lead&&j.v&&j.v!==lastV){ lastV=j.v;
      if(j.liste&&j.liste!==CFG.liste){ if(/[?&]f=1/.test(location.search)) location.href='scene.php?liste='+encodeURIComponent(j.liste)+'&f=1'; return; }
      if(j.ekstra&&j.sang){ idx=Math.max(0,Math.min(LIST.length-1,j.idx)); showExtra(j.sang,false); ui(); return; }
      let i=j.idx; if(j.sang&&(LIST[i]||{}).id!==j.sang){ const f=LIST.findIndex(e=>e.id===j.sang); if(f>=0) i=f; } show(i,false); }
    ui(); }).catch(()=>{ online=false; ui(); }).finally(()=>setTimeout(poll,1000)); }
function ui(){ const st=$('#st'); st.className='st'+(lead?' lead':(online&&follow?' ok':''));
  $('#stt').textContent=lead?'Du styrer':(!online?'Offline – bladr selv':(follow?'Synkroniseret':'Ikke synkroniseret'));
  $('#fl').classList.toggle('on',follow); $('#fl').hidden=lead; $('#ld').hidden=!CFG.leder||!CFG.liste; $('#ld').classList.toggle('on',lead); }
function fs(d){ if(d&&auto){ /* i Hel-tilstand: skift til rul og brug den nuværende størrelse ± d */ const ly=document.querySelector('.ly'); const cur=ly?Math.round(parseFloat(getComputedStyle(ly).fontSize)):26; auto=false; try{localStorage.setItem('rpm_fit','0');localStorage.setItem('rpm_fs',Math.max(14,Math.min(60,cur+d)))}catch(e){} document.documentElement.style.setProperty('--fs',Math.max(14,Math.min(60,cur+d))+'px'); fit(); return; } const v=Math.max(16,Math.min(60,(parseInt(localStorage.getItem('rpm_fs'))||(phone?21:30))+d)); try{localStorage.setItem('rpm_fs',v)}catch(e){} document.documentElement.style.setProperty('--fs',v+'px'); fit(); }
function drawList(){ $('#dt').textContent=CFG.titel;
  const sets=[]; let cur={n:'1. sæt',t:0,c:0,u:0,start:0}; sets.push(cur);
  LIST.forEach((e,i)=>{ if(e.saet){ if(cur.c||cur.u){ cur={n:e.saet,t:0,c:0,u:0,start:i}; sets.push(cur); } else { cur.n=e.saet; cur.start=i; } return; } const d=e.id&&SONGS[e.id]?SONGS[e.id].d:0; if(d){ cur.t+=d; cur.c++; } else cur.u++; });
  const sum=s=>s.n+': '+(s.c+s.u)+' sange · '+(s.t?'ca. '+Math.round(s.t/60)+' min':'–')+(s.u&&s.t?' (+'+s.u+' uden varighed)':'');
  $('#dsum').innerHTML=sets.filter(s=>s.c+s.u).map(s=>'<div>'+esc(sum(s))+'</div>').join('');
  $('#dl').innerHTML=LIST.map((e,i)=>'<a href="#" data-i="'+i+'" class="'+(i===idx?'cur ':'')+(e.saet?'s':'')+'">'+(e.saet?esc(e.saet):(i+1)+'. '+esc(name(e))+(e.id&&SONGS[e.id]&&SONGS[e.id].d?' <small>'+mmss(SONGS[e.id].d)+'</small>':'')+(e.id&&SONGS[e.id]&&SONGS[e.id].k?' <small>'+esc(SONGS[e.id].k)+'</small>':''))+'</a>').join(''); }
$('#dl').onclick=e=>{ const a=e.target.closest('a'); if(!a) return; e.preventDefault(); $('#dr').classList.remove('on'); if(follow&&!lead){follow=false;ui();} show(+a.dataset.i,true); };
$('#ls').onclick=()=>$('#dr').classList.add('on'); $('#dr').onclick=e=>{ if(e.target.id==='dr') $('#dr').classList.remove('on'); };
$('#pv').onclick=()=>go(-1); $('#nv').onclick=()=>go(1); $('#xb').onclick=()=>go(0);
/* A–Å: alle sange alfabetisk – vælg en sang uden for sætlisten */
function azList(){ const q=$('#azq').value.trim().toLowerCase(); let last='';
  const A=Object.entries(SONGS).filter(([id,s])=>!q||(s.t+' '+(s.a||'')).toLowerCase().includes(q)).sort((a,b)=>a[1].t.localeCompare(b[1].t,'da'));
  $('#azl').innerHTML=A.map(([id,s])=>{ const L=(s.t[0]||'#').toUpperCase(); const h=L!==last?'<div class="h">'+esc(L)+'</div>':''; last=L;
    return h+'<a href="#" data-id="'+esc(id)+'"'+(id===extra?' class="cur"':'')+'>'+esc(s.t)+(s.a?' <small>'+esc(s.a)+'</small>':'')+(s.k?' <small>'+esc(s.k)+'</small>':'')+'</a>'; }).join('')||'<p class="empty" style="font-size:16px;margin:20px">Ingen sange matcher.</p>'; }
$('#az').onclick=()=>{ $('#azq').value=''; azList(); $('#azd').classList.add('on'); };
$('#azq').oninput=azList; $('#azd').onclick=e=>{ if(e.target.id==='azd') $('#azd').classList.remove('on'); };
$('#azl').onclick=e=>{ const a=e.target.closest('a'); if(!a) return; e.preventDefault(); $('#azd').classList.remove('on'); if(follow&&!lead){follow=false;ui();} showExtra(a.dataset.id,true); };
/* Ældre iPads (iOS 12): udløs knappen direkte ved berøring, hvis Safari ikke sender et klik */
[].forEach.call(document.querySelectorAll('.top button, .bot button'),function(b){ var t0=0;
  b.addEventListener('touchstart',function(){ t0=Date.now(); b.style.opacity='.55'; },{passive:true});
  b.addEventListener('touchend',function(e){ b.style.opacity=''; if(Date.now()-t0<800){ e.preventDefault(); b.click(); } },{passive:false});
  b.addEventListener('touchcancel',function(){ b.style.opacity=''; },{passive:true}); });
/* Swipe: stryg til venstre = næste sang, til højre = forrige */
let tx=0,ty=0,tt=0; const M=$('#m');
M.addEventListener('touchstart',e=>{ if(e.touches.length!==1) return; tx=e.touches[0].clientX; ty=e.touches[0].clientY; tt=Date.now(); },{passive:true});
let th=null; M.addEventListener('touchmove',e=>{ if(!tt||e.touches.length!==1) return; const dx=e.touches[0].clientX-tx, dy=e.touches[0].clientY-ty; if(th===null&&(Math.abs(dx)>8||Math.abs(dy)>8)) th=Math.abs(dx)>Math.abs(dy); if(th) e.preventDefault(); },{passive:false});
M.addEventListener('touchend',e=>{ th=null; const t=e.changedTouches[0]; if(!t||!tt) return; const dx=t.clientX-tx, dy=t.clientY-ty, dt=Date.now()-tt; tt=0;
  if(dt<700&&Math.abs(dx)>70&&Math.abs(dx)>Math.abs(dy)*1.6) go(dx<0?1:-1); },{passive:true});
$('#fl').onclick=()=>{ follow=!follow; lastV=0; ui(); };
$('#ld').onclick=()=>{ lead=!lead; if(lead){ follow=false; send(); } else follow=true; ui(); };
document.addEventListener('keydown',e=>{ if(['ArrowRight','ArrowDown','PageDown',' '].includes(e.key)){ e.preventDefault(); go(1); } if(['ArrowLeft','ArrowUp','PageUp'].includes(e.key)){ e.preventDefault(); go(-1); } });
let wl=null; async function wake(){ try{ if('wakeLock' in navigator&&!wl){ wl=await navigator.wakeLock.request('screen'); wl.addEventListener('release',()=>wl=null); } }catch(e){} }
document.addEventListener('click',wake,{once:false}); document.addEventListener('visibilitychange',()=>{ if(document.visibilityState==='visible') wake(); });
fs(0); let start=0; if(CFG.start){ start=Math.max(0,LIST.findIndex(e=>e.id===CFG.start)); follow=false; lead=false; }
ui(); show(start,lead); if(CFG.liste||!CFG.start) poll();
</script><script>if('serviceWorker' in navigator) navigator.serviceWorker.register('sw.js').catch(()=>{});</script>
</body></html>
