<?php
// REPLIKA medlemsside – login-session og hjælpefunktioner til sider med login.
if (!defined('RPM')) { http_response_code(404); exit; }
$secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
ini_set('session.gc_maxlifetime', (string)(60*60*24*60));
session_name('rpm');
session_set_cookie_params(['lifetime' => 60*60*24*60, 'path' => '/medlemmer/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax']);
session_start();
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));

function me(): ?string { global $MEDLEMMER; $u = $_SESSION['u'] ?? null; if (!$u || !isset($MEDLEMMER[$u])) return null; $U = users(); return !empty($U[$u]['hash']) ? $u : null; }
function is_admin(): bool { global $MEDLEMMER; $u = me(); return $u !== null && ($MEDLEMMER[$u]['rolle'] ?? '') === 'admin'; }
function leaders(): array { global $MEDLEMMER; return array_keys(array_filter($MEDLEMMER, fn($m) => !empty($m['leder']))); }
function is_leader(): bool { $u = me(); return $u !== null && (in_array($u, leaders(), true) || is_admin()); }
function csrf_ok(): bool { return hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? '')); }
function flash(string $m, string $t = 'ok'): void { $_SESSION['flash'] = [$m, $t]; }
function go(string $q = ''): void { header('Location: ./'.($q !== '' ? '?'.$q : '')); exit; }
function throttle(bool $fail = false): bool {
  $ip = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '').'rpm');
  return (bool)locked(function () use ($ip, $fail) {
    $t = load('login-forsoeg'); $now = time();
    foreach ($t as $k => $v) if ($now - ($v['t'] ?? 0) > 900) unset($t[$k]);
    if ($fail) $t[$ip] = ['n' => ($t[$ip]['n'] ?? 0) + 1, 't' => $now];
    save('login-forsoeg', $t);
    return ($t[$ip]['n'] ?? 0) >= 8;
  });
}
