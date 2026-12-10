<?php
// Nectar of Armenia: Web Push for the admin's devices (VAPID, empty payload; the service worker fetches the text)
function b64u($s) { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
function vapid_keys($db) {
  $r = kv_get($db, '__vapid'); if ($r) { $v = json_decode($r['v'], true); if (!empty($v['pem'])) { return $v; } }
  $k = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]); if (!$k) { return null; }
  openssl_pkey_export($k, $pem); $d = openssl_pkey_get_details($k);
  $pub = "\x04" . str_pad($d['ec']['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['ec']['y'], 32, "\0", STR_PAD_LEFT);
  $v = ['pem' => $pem, 'pub' => b64u($pub)]; kv_put($db, '__vapid', json_encode($v)); return $v;
}
function der2raw($der) { // ECDSA DER signature -> 64-byte r||s
  $o = 3; $lr = ord($der[$o]); $r = substr($der, $o + 1, $lr); $o = $o + 1 + $lr + 1; $ls = ord($der[$o]); $s = substr($der, $o + 1, $ls);
  $r = str_pad(ltrim($r, "\0"), 32, "\0", STR_PAD_LEFT); $s = str_pad(ltrim($s, "\0"), 32, "\0", STR_PAD_LEFT); return $r . $s;
}
function vapid_jwt($v, $aud) {
  $h = b64u(json_encode(['typ' => 'JWT', 'alg' => 'ES256'])); $c = b64u(json_encode(['aud' => $aud, 'exp' => time() + 43200, 'sub' => 'mailto:orders@nectarofarmenia.com']));
  $sig = ''; openssl_sign($h . '.' . $c, $sig, $v['pem'], OPENSSL_ALGO_SHA256); return $h . '.' . $c . '.' . b64u(der2raw($sig));
}
function push_admin($db, $title, $body, $url = 'Admin.dc.html') {
  try {
    $Q = json_decode((kv_get($db, '__pushq') ?: ['v' => '[]'])['v'], true) ?: []; array_unshift($Q, ['t' => now_ms(), 'title' => mb_substr($title, 0, 120), 'body' => mb_substr($body, 0, 240), 'url' => $url]); kv_put($db, '__pushq', json_encode(array_slice($Q, 0, 60), JSON_UNESCAPED_UNICODE));
    // the same notice on the admin's iPhone app (APNs), with the number of unread notices on the app icon
    $an = 0; try { $bc = (int) ((kv_get($db, '__admbadge') ?: ['v' => '0'])['v']) + 1; kv_put($db, '__admbadge', (string) $bc); $an = (int) apns_send($db, 'admin', $title, $body, $url, $bc); } catch (Throwable $e) {}
    // delivery log (diagnosis: which phones got each notice), shown to the agent as feed.push_diag
    $codes = []; $logit = function () use ($db, $title, &$codes, &$an) { try { $L = json_decode((kv_get($db, '__pushlog') ?: ['v' => '[]'])['v'], true) ?: []; array_unshift($L, ['t' => now_ms(), 'title' => mb_substr($title, 0, 60), 'web' => $codes, 'app' => $an]); kv_put($db, '__pushlog', json_encode(array_slice($L, 0, 40), JSON_UNESCAPED_UNICODE)); } catch (Throwable $e) {} };
    $S = json_decode((kv_get($db, '__pushsubs') ?: ['v' => '[]'])['v'], true) ?: []; if (!$S) { $codes = ['no_subscriptions']; $logit(); return; }
    $v = vapid_keys($db); if (!$v) { $codes = ['no_vapid']; $logit(); return; } $keep = []; $changed = false;
    foreach ($S as $sub) { $ep = (string) ($sub['endpoint'] ?? ''); if (!preg_match('#^https://#', $ep)) { $changed = true; continue; }
      $p = parse_url($ep); $aud = $p['scheme'] . '://' . $p['host']; $code = 0;
      if (function_exists('curl_init')) { $ch = curl_init($ep); curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => '', CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_HTTPHEADER => ['TTL: 86400', 'Urgency: high', 'Content-Length: 0', 'Authorization: vapid t=' . vapid_jwt($v, $aud) . ', k=' . $v['pub']]]); curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch); } $codes[] = (preg_match('#apple#', $p['host']) ? 'apple:' : (preg_match('#google|fcm#', $p['host']) ? 'google:' : 'other:')) . $code;
      if ($code === 404 || $code === 410) { $changed = true; continue; } $keep[] = $sub; }
    if ($changed) { kv_put($db, '__pushsubs', json_encode($keep)); } $logit();
  } catch (Exception $e) {}
}

// ---- Native iPhone push (APNs) for the Nectar app. The .p8 key is saved by the admin into the server DB (__apns), never in the repo. ----
function apns_cfg($db) { $r = kv_get($db, '__apns'); return $r ? (json_decode($r['v'], true) ?: []) : []; }
function apns_jwt($db, $c) {
  $r = kv_get($db, '__apnsjwt'); $j = $r ? (json_decode($r['v'], true) ?: []) : [];
  if (!empty($j['jwt']) && ($j['kid'] ?? '') === $c['kid'] && time() - (int) ($j['iat'] ?? 0) < 2400) { return $j['jwt']; }
  $iat = time(); $h = b64u(json_encode(['alg' => 'ES256', 'kid' => $c['kid']])); $p = b64u(json_encode(['iss' => $c['team'], 'iat' => $iat]));
  $sig = ''; if (!openssl_sign($h . '.' . $p, $sig, $c['p8'], OPENSSL_ALGO_SHA256)) { return ''; }
  $jwt = $h . '.' . $p . '.' . b64u(der2raw($sig)); kv_put($db, '__apnsjwt', json_encode(['jwt' => $jwt, 'iat' => $iat, 'kid' => $c['kid']])); return $jwt;
}
function apns_devs($db) { $r = kv_get($db, '__apnsdev'); return $r ? (json_decode($r['v'], true) ?: []) : []; }
// $to: 'all' | 'retail' | 'biz' | 'retail:email' | 'biz:email' ; returns number sent
function apns_send($db, $to, $title, $body, $url = '', $badge = null) {
  $c = apns_cfg($db); if (empty($c['p8']) || empty($c['kid']) || !function_exists('curl_init')) { return 0; }
  $jwt = apns_jwt($db, $c); if ($jwt === '') { return 0; }
  $D = apns_devs($db); $keep = []; $n = 0; $drop = false;
  $aps = $title === '' && $body === '' ? [] : ['alert' => ['title' => mb_substr((string) $title, 0, 120), 'body' => mb_substr((string) $body, 0, 300)], 'sound' => 'default'];
  if ($badge !== null) { $aps['badge'] = max(0, (int) $badge); }
  $pay = json_encode(['aps' => $aps, 'url' => (string) $url], JSON_UNESCAPED_UNICODE);
  foreach ($D as $d) {
    $k = (string) ($d['k'] ?? 'guest'); $ok = ($to === 'admin') ? !empty($d['adm']) : ($to === 'all' || $k === $to || ($to === 'retail' && ($k === 'guest' || strpos($k, 'retail:') === 0)) || ($to === 'biz' && strpos($k, 'biz:') === 0));
    if (!$ok) { $keep[] = $d; continue; }
    $host = !empty($d['dev']) ? 'https://api.sandbox.push.apple.com' : 'https://api.push.apple.com';
    $ch = curl_init($host . '/3/device/' . preg_replace('/[^0-9a-f]/i', '', (string) $d['d']));
    curl_setopt_array($ch, [CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_2_0, CURLOPT_POST => true, CURLOPT_POSTFIELDS => $pay, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10,
      CURLOPT_HTTPHEADER => ['authorization: bearer ' . $jwt, 'apns-topic: ' . ($c['topic'] ?? 'com.nectarofarmenia.app'), 'apns-push-type: alert', 'apns-priority: 10', 'content-type: application/json']]);
    $res = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($code === 200) { $n++; } elseif ($code === 410 || ($code === 400 && strpos((string) $res, 'BadDeviceToken') !== false)) { $drop = true; continue; }
    $keep[] = $d;
  }
  if ($drop) { kv_put($db, '__apnsdev', json_encode($keep)); }
  return $n;
}
// new items in the site notifications list (noa-notify, written by the admin) → iPhone push, once per item
function apns_from_notify($db) {
  $c = apns_cfg($db); $hasA = !empty($c['p8']); if (!$hasA && !wp_subs($db)) { return; }
  $L = json_decode((kv_get($db, 'noa-notify') ?: ['v' => '[]'])['v'], true) ?: []; if (!is_array($L)) { return; }
  $S = json_decode((kv_get($db, '__apnssent') ?: ['v' => '{}'])['v'], true) ?: []; $ch = false; $cut = time() - 2 * 86400;
  foreach ($L as $n) { if (!is_array($n)) { continue; } $id = (string) ($n['id'] ?? ''); if ($id === '' || isset($S[$id])) { continue; }
    $S[$id] = time(); $ch = true; $t = strtotime((string) ($n['at'] ?? ($n['t'] ?? ''))) ?: time(); if ($t < $cut) { continue; }
    $title = (string) ($n['title'] ?? ($n['t1'] ?? 'Nectar of Armenia')); $body = (string) ($n['body'] ?? ($n['text'] ?? ($n['msg'] ?? '')));
    if ($hasA) { apns_send($db, (string) ($n['to'] ?? 'all'), $title, $body, (string) ($n['url'] ?? '')); }
    wp_send($db, (string) ($n['to'] ?? 'all'), $title, $body, (string) ($n['url'] ?? '')); }
  if ($ch) { if (count($S) > 3000) { $S = array_slice($S, -2000, null, true); } kv_put($db, '__apnssent', json_encode($S)); }
}

// ---- Customer Web Push (Android app = Trusted Web Activity, and browsers). Empty payload; the service worker asks cpush_latest for the text. ----
function wp_subs($db) { $r = kv_get($db, '__wpsubs'); return $r ? (json_decode($r['v'], true) ?: []) : []; }
function wp_qkey($ep) { return '__wpq|' . substr(hash('sha256', (string) $ep), 0, 32); }
// $to: same keys as apns_send ('all' | 'retail' | 'biz' | 'retail:email' | 'biz:email'); returns number delivered to the push service
function wp_send($db, $to, $title, $body, $url = '') {
  $S = wp_subs($db); if (!$S || !function_exists('curl_init')) { return 0; } $v = vapid_keys($db); if (!$v) { return 0; }
  $keep = []; $n = 0; $drop = false; $item = ['t' => now_ms(), 'title' => mb_substr((string) $title, 0, 120), 'body' => mb_substr((string) $body, 0, 300), 'url' => (string) $url];
  foreach ($S as $s) {
    $k = (string) ($s['k'] ?? 'guest'); $ok = $to === 'all' || $k === $to || ($to === 'retail' && ($k === 'guest' || strpos($k, 'retail:') === 0)) || ($to === 'biz' && strpos($k, 'biz:') === 0);
    $ep = (string) ($s['e'] ?? ''); if (!$ok || !preg_match('#^https://#', $ep)) { $keep[] = $s; continue; }
    $qk = wp_qkey($ep); $Q = json_decode((kv_get($db, $qk) ?: ['v' => '[]'])['v'], true) ?: []; array_unshift($Q, $item); kv_put($db, $qk, json_encode(array_slice($Q, 0, 6), JSON_UNESCAPED_UNICODE));
    $p = parse_url($ep); $aud = $p['scheme'] . '://' . $p['host'];
    $ch = curl_init($ep); curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => '', CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_HTTPHEADER => ['TTL: 86400', 'Urgency: high', 'Content-Length: 0', 'Authorization: vapid t=' . vapid_jwt($v, $aud) . ', k=' . $v['pub']]]);
    curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($code === 404 || $code === 410) { $drop = true; kv_put($db, $qk, '[]'); continue; } if ($code >= 200 && $code < 300) { $n++; } $keep[] = $s;
  }
  if ($drop) { kv_put($db, '__wpsubs', json_encode($keep)); }
  return $n;
}
