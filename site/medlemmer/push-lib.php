<?php
// REPLIKA Backstage – Web Push (push-beskeder til telefonen) uden eksterne biblioteker.
// RFC 8291 (aes128gcm-kryptering) + RFC 8292 (VAPID). Kræver PHP 7.3+ med openssl og curl.
defined('RPM') || exit;

function b64u(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
function b64u_dec(string $s): string { return (string)base64_decode(strtr($s, '-_', '+/').str_repeat('=', (4 - strlen($s) % 4) % 4)); }

function push_raw_pub($key): string {   // 65 byte ukomprimeret P-256 nøgle
  $d = openssl_pkey_get_details($key);
  return "\x04".str_pad($d['ec']['x'], 32, "\0", STR_PAD_LEFT).str_pad($d['ec']['y'], 32, "\0", STR_PAD_LEFT);
}
function push_pem_from_raw(string $raw) {
  $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200').$raw;
  return openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END PUBLIC KEY-----\n");
}
function push_vapid(): array {   // laves automatisk første gang og gemmes i data/
  $v = load('push-vapid');
  if (empty($v['priv'])) {
    $k = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
    openssl_pkey_export($k, $pem);
    $v = ['priv' => $pem, 'pub' => b64u(push_raw_pub($k))]; save('push-vapid', $v);
  }
  return $v;
}
function push_der2raw(string $der): string {   // ECDSA-signatur DER -> r||s (64 byte)
  $o = 3; $lr = ord($der[$o]); $r = substr($der, $o + 1, $lr); $o += 1 + $lr + 1; $ls = ord($der[$o]); $s = substr($der, $o + 1, $ls);
  return str_pad(ltrim($r, "\0"), 32, "\0", STR_PAD_LEFT).str_pad(ltrim($s, "\0"), 32, "\0", STR_PAD_LEFT);
}
function push_jwt(string $aud, array $v): string {
  $h = b64u('{"typ":"JWT","alg":"ES256"}');
  $c = b64u(json_encode(['aud' => $aud, 'exp' => time() + 12 * 3600, 'sub' => 'mailto:booking@replikapartyband.dk']));
  openssl_sign("$h.$c", $sig, openssl_pkey_get_private($v['priv']), OPENSSL_ALGO_SHA256);
  return "$h.$c.".b64u(push_der2raw($sig));
}
function push_encrypt(string $payload, string $uaPubB64, string $authB64): string {
  $uaPub = b64u_dec($uaPubB64); $auth = b64u_dec($authB64);
  $eph = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
  $asPub = push_raw_pub($eph);
  $secret = openssl_pkey_derive(push_pem_from_raw($uaPub), $eph, 32);
  $hk = fn($salt, $ikm, $info, $len) => substr(hash_hmac('sha256', $info."\x01", hash_hmac('sha256', $ikm, $salt, true), true), 0, $len);
  $ikm = $hk($auth, $secret, "WebPush: info\0".$uaPub.$asPub, 32);
  $salt = random_bytes(16);
  $cek = $hk($salt, $ikm, "Content-Encoding: aes128gcm\0", 16);
  $nonce = $hk($salt, $ikm, "Content-Encoding: nonce\0", 12);
  $ct = openssl_encrypt($payload."\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag);
  return $salt.pack('N', 4096).chr(65).$asPub.$ct.$tag;
}
/* Send til én abonnent. Returnerer HTTP-status (404/410 = abonnementet findes ikke mere). */
function push_send_one(array $sub, array $msg): int {
  $v = push_vapid(); $ep = $sub['endpoint']; $p = parse_url($ep);
  $body = push_encrypt(json_encode($msg, JSON_UNESCAPED_UNICODE), $sub['keys']['p256dh'], $sub['keys']['auth']);
  $ch = curl_init($ep);
  curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15,
    CURLOPT_HTTPHEADER => ['Content-Type: application/octet-stream', 'Content-Encoding: aes128gcm', 'TTL: 86400', 'Urgency: high',
      'Authorization: vapid t='.push_jwt($p['scheme'].'://'.$p['host'], $v).', k='.$v['pub']]]);
  curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
  return $code;
}
/* Send til et medlem på alle dets enheder. */
function rpm_push(string $user, string $title, string $body, string $url = '', array $extra = []): int {
  $all = load('push'); $subs = $all[$user] ?? []; if (!$subs) { push_log($user, $title, ['ingen enheder']); return 0; }
  $ok = 0; $keep = []; $koder = [];
  foreach ($subs as $s) {
    try { $c = push_send_one($s, ['title' => $title, 'body' => $body, 'url' => $url] + $extra); } catch (Throwable $e) { $c = 0; }
    if ($c >= 200 && $c < 300) $ok++;
    $koder[] = $c.' '.push_enhed($s);
    if ($c !== 404 && $c !== 410) $keep[] = $s;
  }
  if (count($keep) !== count($subs)) locked(function () use ($user, $keep) { $A = load('push'); $A[$user] = $keep; save('push', $A); });
  push_log($user, $title, $koder);
  return $ok;
}

/* Log over push-forsøg (seneste 300), så man kan se, hvorfor en besked endte som mail. */
function push_enhed(array $s): string {
  $ua = (string)($s['enhed'] ?? ''); $h = (string)parse_url((string)($s['endpoint'] ?? ''), PHP_URL_HOST);
  $d = str_contains($ua, 'iPhone') ? 'iPhone' : (str_contains($ua, 'iPad') ? 'iPad' : (str_contains($ua, 'Android') ? 'Android' : (str_contains($ua, 'Mac') ? 'Mac' : (str_contains($ua, 'Windows') ? 'Windows' : 'enhed'))));
  return '('.$d.(str_contains($h, 'apple') ? ', Apple' : (str_contains($h, 'google') ? ', Google' : (str_contains($h, 'mozilla') ? ', Mozilla' : ''))).')';
}
function push_log(string $user, string $title, array $koder): void {
  try { locked(function () use ($user, $title, $koder) { $L = load('push-log'); $L[] = ['t' => date('c'), 'u' => $user, 'titel' => mb_substr($title, 0, 80), 'svar' => $koder]; save('push-log', array_slice($L, -300)); }); } catch (Throwable $e) {}
}
function push_kode_tekst(string $k): string {
  $n = (int)$k;
  return $k === 'ingen enheder' ? 'ingen telefon tilmeldt' : ($n >= 200 && $n < 300 ? 'leveret' : ($n === 404 || $n === 410 ? 'tilmelding udløbet – fjernet' : ($n === 403 ? 'afvist (nøgle)' : ($n === 0 ? 'ingen forbindelse' : 'fejl')))).' – '.$k;
}
