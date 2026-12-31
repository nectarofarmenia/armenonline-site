<?php
// Nectar of Armenia — data API
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
require __DIR__ . '/db.php';
require __DIR__ . '/push.php';
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
session_set_cookie_params(['lifetime' => 60 * 60 * 24 * 30, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
session_name('NOFASESS'); session_start();
if (function_exists('header_remove')) { @header_remove('X-Powered-By'); }
function out($a, $code = 200) { http_response_code($code); $j = json_encode($a, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR); if ($j === false || $j === '') { $GLOBALS['__outerr'] = json_last_error_msg(); $j = '{"ok":false,"err":"encode"}'; } echo $j; exit; }
register_shutdown_function(function () { $e = error_get_last(); $oe = $GLOBALS['__outerr'] ?? ''; if ((!$e || !in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) && $oe === '') { return; } try { $db = $GLOBALS['db'] ?? null; if (!$db) { return; } $r = $db->prepare('SELECT v FROM nofa_kv WHERE k = ?'); $r->execute(['__phperr']); $L = json_decode((string) $r->fetchColumn(), true) ?: []; $L[] = ['at' => gmdate('c'), 'a' => (string) ($_GET['a'] ?? ''), 'm' => $e ? substr($e['message'], 0, 300) . ' @' . ($e['line'] ?? '') : 'encode: ' . $oe]; $L = array_slice($L, -30); $db->prepare('REPLACE INTO nofa_kv (k, v, t) VALUES (?, ?, ?)')->execute(['__phperr', json_encode($L), (int) round(microtime(true) * 1000)]); } catch (Throwable $x) {} });
function body() { $r = file_get_contents('php://input'); if (strlen($r) > 6 * 1024 * 1024) { out(['ok' => false, 'err' => 'too_big'], 413); } $j = json_decode($r, true); return is_array($j) ? $j : []; }
function now_ms() { return (int) round(microtime(true) * 1000); }
$a = $_GET['a'] ?? '';
$cfg = nofa_cfg();
if ($a === 'ping') { $d = []; if (!empty($_GET['diag']) && $cfg) { $P = nofa_cfg_paths(); $d = ['cfg_idx' => $GLOBALS['NOFA_CFG_IDX'] ?? null, 'cfg_n' => count($P), 'cfg_kinds' => array_map(function ($f) { return basename(dirname($f)) . '/' . basename($f) . (@file_exists($f) ? ':y' : ':n'); }, $P), 'hfp' => substr(hash('sha256', (string) ($cfg['admin_hash'] ?? '')), 0, 8)]; try { $dbx = nofa_db(); $d['apw'] = (bool) kv_get($dbx, '__adminpw'); } catch (Exception $e) { $d['apw'] = 'dberr'; } } out(['ok' => true, 'configured' => (bool) $cfg, 'admin' => !empty($_SESSION['nofa_admin'])] + $d); }
if (!$cfg) { out(['ok' => false, 'err' => 'not_configured'], 503); }
try { $db = nofa_db(); } catch (Exception $e) { out(['ok' => false, 'err' => 'db'], 503); }
$isAdmin = !empty($_SESSION['nofa_admin']);
// Admin stays signed in on this device until "Sign out" (Armen): the PHP session can be cleared by the host after a while, so a
// long-lived random device token (cookie NOFAADM, httponly, only its sha256 is stored) signs the admin back in by itself.
function adm_tok_set($db) { $t = bin2hex(random_bytes(32)); $T = json_decode((kv_get($db, '__admtok') ?: ['v' => '[]'])['v'], true) ?: [];
  $T[] = ['h' => hash('sha256', $t), 'at' => now_ms(), 'ua' => substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 80)]; $T = array_values(array_filter($T, function ($x) { return now_ms() - (int) ($x['at'] ?? 0) < 400 * 864e5; })); kv_put($db, '__admtok', json_encode(array_slice($T, -40))); /* 40 devices/apps (was 12: older phones were pushed out) */
  setcookie('NOFAADM', $t, ['expires' => time() + 60 * 60 * 24 * 400, 'path' => '/', 'secure' => $GLOBALS['https'], 'httponly' => true, 'samesite' => 'Lax']); }
function adm_tok_drop($db, $all = false) { $c = (string) ($_COOKIE['NOFAADM'] ?? ''); $T = $all ? [] : array_values(array_filter(json_decode((kv_get($db, '__admtok') ?: ['v' => '[]'])['v'], true) ?: [], function ($x) use ($c) { return $c === '' || !hash_equals((string) ($x['h'] ?? ''), hash('sha256', $c)); }));
  kv_put($db, '__admtok', json_encode($T)); setcookie('NOFAADM', '', ['expires' => time() - 3600, 'path' => '/', 'secure' => $GLOBALS['https'], 'httponly' => true, 'samesite' => 'Lax']); }
if (!$isAdmin && !empty($_COOKIE['NOFAADM']) && strlen((string) $_COOKIE['NOFAADM']) === 64) { $ch = hash('sha256', (string) $_COOKIE['NOFAADM']);
  foreach (json_decode((kv_get($db, '__admtok') ?: ['v' => '[]'])['v'], true) ?: [] as $x) { if (hash_equals((string) ($x['h'] ?? ''), $ch)) { session_regenerate_id(true); $_SESSION['nofa_admin'] = 1; $isAdmin = true; break; } } }
// 2026-12-17 Armen («Ա»): packaged Gata gets a wholesale pack price for stores, $18 (12 pcs × $1.50). Only when the pack price is still empty; a price he sets later stays.
if (!kv_get($db, '__mig_gata18')) { try { $cr = kv_get($db, 'noa-cost-v2'); $CV = $cr ? (json_decode($cr['v'], true) ?: null) : null; $chg = false;
  if (is_array($CV) && is_array($CV['prod'] ?? null)) { foreach ($CV['prod'] as $pk => $pd) { if (is_array($pd) && ($pd['id'] ?? '') === 'gata') { $r = (array) ($pd['pr'] ?? []); if ((float) ($r[2] ?? 0) <= 0) { for ($ri = 0; $ri < 4; $ri++) { if (!isset($r[$ri])) { $r[$ri] = 0; } } ksort($r); $r[2] = 18; $CV['prod'][$pk]['pr'] = array_values($r); $chg = true; } } } }
  if ($chg) { try { $db->prepare('INSERT INTO nofa_backup (k, v, t) VALUES (?, ?, ?)')->execute(['noa-cost-v2', $cr['v'], now_ms()]); } catch (Throwable $e) {} kv_put($db, 'noa-cost-v2', json_encode($CV, JSON_UNESCAPED_UNICODE)); }
  kv_put($db, '__mig_gata18', $chg ? 'set' : 'skip'); } catch (Throwable $e) {} }
if (!kv_get($db, '__mig_bot2')) { kv_put($db, '__mig_bot2', '1'); try { $mr = kv_get($db, '__stats|2026-11'); $M = $mr ? (json_decode($mr['v'], true) ?: null) : null;
  if (is_array($M) && !empty($M['d'])) { $sv = 0; foreach ($M['d'] as $dd) { $sv += (int) ($dd['v'] ?? 0); } $real = (int) ($M['v'] ?? 0);
    if ($sv > $real && $sv > 0) { $f = $real / $sv; $su = 0; foreach ($M['d'] as $k => $dd) { $M['d'][$k] = ['v' => (int) round(($dd['v'] ?? 0) * $f), 'u' => (int) round(($dd['u'] ?? 0) * $f)]; $su += $M['d'][$k]['u']; }
      $old = (int) ($M['u'] ?? 0); $M['u'] = $su; if (isset($M['pu']['index.html'])) { $M['pu']['index.html'] = max(0, (int) $M['pu']['index.html'] - ($old - $su)); } if (isset($M['r']['(direct)'])) { $M['r']['(direct)'] = max(0, (int) $M['r']['(direct)'] - ($old - $su)); }
      kv_put($db, '__stats|2026-11', json_encode($M, JSON_UNESCAPED_UNICODE)); } } } catch (Throwable $e) {} }
if (!kv_get($db, '__mig_bot1')) { $mr = kv_get($db, '__stats|2026-11'); $M = $mr ? (json_decode($mr['v'], true) ?: null) : null;
  if (is_array($M)) { $nb = 0; foreach ((array) ($M['ci'] ?? []) as $ck => $cv) { if (stripos($ck, 'Manchester') === 0) { $nb += (int) $cv; unset($M['ci'][$ck]); } }
    if ($nb > 0) { $M['v'] = max(0, ($M['v'] ?? 0) - $nb); if (isset($M['cc']['GB'])) { $M['cc']['GB'] = max(0, $M['cc']['GB'] - $nb); if (!$M['cc']['GB']) { unset($M['cc']['GB']); } } if (isset($M['dv']['d'])) { $M['dv']['d'] = max(0, $M['dv']['d'] - $nb); } if (isset($M['lg']['en'])) { $M['lg']['en'] = max(0, $M['lg']['en'] - $nb); } if (isset($M['p']['index.html'])) { $M['p']['index.html'] = max(0, $M['p']['index.html'] - $nb); }
      $M['bots'] = ($M['bots'] ?? 0) + $nb; $M['bo'] = array_merge((array) ($M['bo'] ?? []), ['Manchester data-centre (removed) · Manchester' => $nb]); kv_put($db, '__stats|2026-11', json_encode($M, JSON_UNESCAPED_UNICODE)); } }
  kv_put($db, '__mig_bot1', '1'); }
// 2026-12-14: restored invoices #0016/#0006 (160 + 100 khinkali, pieces) were taken out as packs by the old unit mapping and zeroed khinkali stock (1060 loose before) — record them as pieces and set khinkali loose to 1060 - 260 = 800, once.
if (!kv_get($db, '__mig_rstinv1')) { $D0 = json_decode((kv_get($db, '__stock_done') ?: ['v' => '{}'])['v'], true) ?: []; $fx = ['inv:rst16v1797263826842' => 160, 'inv:rst06h1797263826842' => 100]; $hit = 0;
  foreach ($fx as $rf => $q) { if (isset($D0[$rf]) && is_array($D0[$rf])) { $D0[$rf]['a'] = [[4, 0, $q]]; $hit++; } }
  if ($hit === 2) { kv_put($db, '__stock_done', json_encode($D0, JSON_UNESCAPED_UNICODE)); $L0 = json_decode((kv_get($db, 'noa-stock-pcs') ?: ['v' => 'null'])['v'], true); if (is_array($L0) && count($L0) === 11 && (float) $L0[4] == 0) { $L0[4] = 800; kv_put($db, 'noa-stock-pcs', json_encode(array_values($L0))); } }
  kv_put($db, '__mig_rstinv1', '1'); }
if (!kv_get($db, '__mig_rstinv2')) { $D0 = json_decode((kv_get($db, '__stock_done') ?: ['v' => '{}'])['v'], true) ?: []; $hit = 0; $GLOBALS['__rstdiag'] = array_values(array_filter(array_keys($D0), function ($x) { return strpos($x, 'inv:') === 0; }));
  foreach ($D0 as $rf => $o) { if (strpos($rf, 'inv:rst16v') === 0 || strpos($rf, 'inv:rst06h') === 0) { $D0[$rf]['a'] = [[4, 0, strpos($rf, 'inv:rst16v') === 0 ? 160 : 100]]; $hit++; } }
  if ($hit === 2) { kv_put($db, '__stock_done', json_encode($D0, JSON_UNESCAPED_UNICODE)); $L0 = json_decode((kv_get($db, 'noa-stock-pcs') ?: ['v' => 'null'])['v'], true); if (is_array($L0) && count($L0) === 11 && (float) $L0[4] == 0) { $L0[4] = 800; kv_put($db, 'noa-stock-pcs', json_encode(array_values($L0))); } kv_put($db, '__mig_rstinv2', '1'); } }
// Pelmeni price (Armen 2026-12-15): wholesale $24, retail $32. Live had wholesale $22 again (the Nov 10 block above re-ran on an old sheet).
if (!kv_get($db, '__mig_pel24')) { $cr = kv_get($db, 'noa-cost-v2'); $cv = $cr ? (json_decode($cr['v'], true) ?: null) : null;
  if (is_array($cv) && isset($cv['prod']) && is_array($cv['prod'])) { foreach ($cv['prod'] as &$pp) { if (($pp['id'] ?? '') === 'pelmeni') { if (!isset($pp['pr']) || !is_array($pp['pr'])) { $pp['pr'] = [0, 0, 0, 0]; } $pp['pr'][0] = 32; $pp['pr'][2] = 24; } } unset($pp); kv_put($db, 'noa-cost-v2', json_encode($cv, JSON_UNESCAPED_UNICODE)); }
  kv_put($db, '__mig_pel24', '1'); }
// Prices (Armen 2026-12-17): blinchik retail pack $30 / piece $3, wholesale pack $25 / piece $2.50; gata retail pack $20, wholesale pack $16.
if (!kv_get($db, '__mig_pr1217')) { $cr = kv_get($db, 'noa-cost-v2'); $cv = $cr ? (json_decode($cr['v'], true) ?: null) : null; $chg = false;
  if (is_array($cv) && isset($cv['prod']) && is_array($cv['prod'])) { foreach ($cv['prod'] as &$pp) { $id = $pp['id'] ?? ''; if ($id !== 'blinchik' && $id !== 'gata') { continue; } $r = (isset($pp['pr']) && is_array($pp['pr'])) ? array_values($pp['pr']) : []; for ($ri = 0; $ri < 4; $ri++) { if (!isset($r[$ri])) { $r[$ri] = 0; } }
      if ($id === 'blinchik') { $r[0] = 30; $r[1] = 3; $r[2] = 25; $r[3] = 2.5; } else { $r[0] = 20; $r[2] = 16; } $pp['pr'] = array_slice($r, 0, 4); $chg = true; } unset($pp);
    if ($chg) { $cv['prB1217'] = 1; try { $db->prepare('INSERT INTO nofa_backup (k, v, t) VALUES (?, ?, ?)')->execute(['noa-cost-v2', $cr['v'], now_ms()]); } catch (Throwable $e) {} kv_put($db, 'noa-cost-v2', json_encode($cv, JSON_UNESCAPED_UNICODE)); } }
  kv_put($db, '__mig_pr1217', $chg ? 'set' : 'skip'); }
if (!kv_get($db, '__mig_pel3')) { $cr = kv_get($db, 'noa-cost-v2'); $cv = $cr ? (json_decode($cr['v'], true) ?: null) : null;
  if (is_array($cv) && isset($cv['prod']) && is_array($cv['prod'])) { foreach ($cv['prod'] as &$pp) { if (($pp['id'] ?? '') === 'pelmeni') { if (!isset($pp['pr']) || !is_array($pp['pr'])) { $pp['pr'] = [0, 0, 0, 0]; } $pp['pr'][0] = 32; $pp['pr'][2] = 24; } } unset($pp); $cv['prPel2'] = 1; $cv['prPel3'] = 1; kv_put($db, 'noa-cost-v2', json_encode($cv, JSON_UNESCAPED_UNICODE)); }
  kv_put($db, '__mig_pel3', '1'); }

try { if (!kv_get($db, '__stk_site_seed')) { stock_from_site($db); } } catch (Throwable $e) {}
if (!kv_get($db, '__mig_wshist1')) { kv_put($db, '__mig_wshist1', '1'); try { ws_hist_all($db); } catch (Throwable $e) {} }
if (!kv_get($db, '__mig_stk_calls1')) { kv_put($db, '__mig_stk_calls1', '1'); try { stock_from_calls($db); } catch (Throwable $e) {} }
if (!kv_get($db, '__mig_ga1')) { kv_put($db, '__mig_ga1', '1'); try { $c0 = json_decode((kv_get($db, '__ads') ?: ['v' => '{}'])['v'], true) ?: []; if (empty($c0['ga'])) { $c0['ga'] = 'G-Q45C7456ZS'; kv_put($db, '__ads', json_encode($c0)); } } catch (Throwable $e) {} }
if (!kv_get($db, '__mig_pixel1')) { kv_put($db, '__mig_pixel1', '1'); try { $c0 = json_decode((kv_get($db, '__ads') ?: ['v' => '{}'])['v'], true) ?: []; if (empty($c0['pixel'])) { $c0['pixel'] = '1907536647068672'; kv_put($db, '__ads', json_encode($c0)); } } catch (Throwable $e) {} }
if (!kv_get($db, '__acc_bump1')) { kv_put($db, '__acc_bump1', '1'); $r9 = kv_get($db, 'noa-accounts'); if ($r9) { kv_put($db, 'noa-accounts', $r9['v']); } }
if (!kv_get($db, '__acc_gone')) { kv_put($db, '__acc_gone', json_encode(['gary-s-mom-s-bakery.pending@nectarofarmenia.com|biz'])); }
if (!kv_get($db, '__mig_aroma1')) { kv_put($db, '__mig_aroma1', '1'); try { $A9 = json_decode((kv_get($db, 'noa-accounts') ?: ['v' => '{}'])['v'], true) ?: [];
  $k1 = 'aroma-international-marketplace-north-hollywood.pending@nectarofarmenia.com|biz'; $k2 = 'aroma-international-marketplace-northridge.pending@nectarofarmenia.com|biz';
  if (isset($A9[$k1], $A9[$k2])) { $A9[$k1]['biz'] = 'Aroma International Marketplace'; $A9[$k1]['locs'] = [['name' => 'Aroma International Marketplace – North Hollywood', 'addr' => '12980 Sherman Way, North Hollywood, CA 91605', 'hours' => ''], ['name' => 'Aroma International Marketplace – Northridge', 'addr' => '19239 Roscoe Blvd, Northridge, CA 91324', 'hours' => '']]; $A9[$k1]['branches'] = 2;
    unset($A9[$k2]); kv_hist($db, 'noa-accounts', json_encode($A9, JSON_UNESCAPED_UNICODE)); kv_put($db, 'noa-accounts', json_encode($A9, JSON_UNESCAPED_UNICODE));
    $GN = json_decode((kv_get($db, '__acc_gone') ?: ['v' => '[]'])['v'], true) ?: []; $GN[] = $k2; kv_put($db, '__acc_gone', json_encode(array_values(array_unique($GN)))); } } catch (Throwable $e) {} }
$SHARED = '/^noa-(accounts|orders|ws-orders(\|.*)?|chat(\|.*)?|cost-v2|inv2|invites(\|.*)?|drivers|paycfg|admin-ov|stock|stock-full|stock-pcs|soldout|apri-lots|prod|theme-sel|theme-dates|notify|cities|city-req|members\|.*|deposit\|.*|depsign\|.*|rewards\|.*|refs|geo|invoices|dlv|resv-hist|adm-seen)$/';
$PUBLIC = ['noa-theme-sel', 'noa-theme-dates', 'noa-stock', 'noa-stock-pcs', 'noa-stock-full', 'noa-soldout', 'noa-cities', 'noa-paycfg'];
/* Retail orders from the open inbox (Security 🔴 2026-12-20, Armen «Ա»): a sender may only ADD new order numbers.
   An order that already exists is never changed from outside; «paid» is set only from the server's own Stripe check (__paidweb). */
function ord_clean($db, $em, $v) {
  $L = json_decode(is_string($v) ? $v : json_encode($v), true); if (!is_array($L)) { return null; }
  $st = []; foreach ((array) (json_decode((kv_get($db, 'noa-orders') ?: ['v' => '[]'])['v'], true) ?: []) as $o) { if (is_array($o) && !empty($o['no'])) { $st[(string) $o['no']] = $o; } }
  $PW = json_decode((kv_get($db, '__paidweb') ?: ['v' => '{}'])['v'], true) ?: []; $out = [];
  foreach (array_slice($L, 0, 60) as $o) { if (!is_array($o) || empty($o['no'])) { continue; } $no = substr((string) $o['no'], 0, 40);
    $oe = strtolower((string) ($o['email'] ?? '')); if ($oe !== '' && $em !== '' && $oe !== $em) { continue; }
    if (isset($st[$no])) { if (!empty($PW[$no]) && empty($st[$no]['paid'])) { $x = $st[$no]; $x['paid'] = true; $x['pay'] = 'card'; $x['paidAt'] = $x['paidAt'] ?? gmdate('c'); $x['u'] = now_ms(); $out[] = $x; } continue; }
    foreach (['paid', 'paidAt', 'paidBy', 'ap', 'st', 'status', 'await', 'refund', 'refunded', 'done', 'delivered', 'cday', 'cslot'] as $f) { unset($o[$f]); }
    if (!empty($PW[$no])) { $o['paid'] = true; $o['pay'] = 'card'; $o['paidAt'] = gmdate('c'); }
    $out[] = $o; }
  return $out ? json_encode($out, JSON_UNESCAPED_UNICODE) : null;
}
function kv_get($db, $k) { $s = $db->prepare('SELECT v, t FROM nofa_kv WHERE k = ?'); $s->execute([$k]); $r = $s->fetch(PDO::FETCH_ASSOC); return $r ?: null; }
function apri_rpc($fn, $args, &$code) {
  $url = 'https://oddqwjvqqvoeqdrnasqc.supabase.co/rest/v1/rpc/' . $fn; $key = 'sb_publishable_ZVvJKCJXM5ylUlICX-57vw__ZZqQul0';
  $ctx = stream_context_create(['http' => ['method' => 'POST', 'timeout' => 15, 'ignore_errors' => true, 'header' => "Content-Type: application/json\r\napikey: $key\r\nAuthorization: Bearer $key\r\n", 'content' => json_encode($args, JSON_UNESCAPED_UNICODE)]]);
  $r = @file_get_contents(getenv('NOFA_APRI_URL') ? getenv('NOFA_APRI_URL') . $fn : $url, false, $ctx); $code = 0;
  if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $mm)) { $code = (int) $mm[1]; }
  return $r;
}

// ---- rich owner notifications (title = who, body = what happened), like a phone app notice ----
function pn_names() { return ['Գաթա', 'Խաշ', 'Խաշի արգանակ', 'Խաշի հավաքածու', 'Խինկալի', 'Պելմենի', 'Բլինչիկ', 'Միջուկով քուֆթա', 'Կիևյան կոտլետ', 'Հավի կոտլետ', 'Տավարի կոտլետ']; }
function pn_who($db, $em) {
  $em = strtolower(trim((string) $em)); if ($em === '') { return 'Nectar of Armenia'; }
  $A = json_decode((kv_get($db, 'noa-accounts') ?: ['v' => '{}'])['v'], true) ?: [];
  foreach ($A as $rec) { if (is_array($rec) && strtolower((string) ($rec['email'] ?? '')) === $em) { $n = trim((string) ($rec['biz'] ?? ($rec['company'] ?? ''))); if ($n === '') { $n = trim((string) ($rec['name'] ?? (($rec['first'] ?? '') . ' ' . ($rec['last'] ?? '')))); } if ($n !== '') { return mb_substr($n, 0, 60); } } }
  return $em;
}
function pn_items($its, $pk) { $N = pn_names(); $o = []; $tot = 0; foreach ((array) $its as $it) { $pi = (int) ($it[0] ?? -1); $q = (int) ($it[1] ?? 0); if ($q < 1) { continue; } $tot += $q; if (count($o) < 4) { $o[] = ($N[$pi] ?? ('#' . $pi)) . ' ' . $q; } } return [$o ? implode(', ', $o) . (count((array) $its) > 4 ? '…' : '') : '', $tot . ($pk === 'pcs' ? ' հատ' : ' տուփ')]; }
// Armen 2026-12-18: «a new order came, no notice in admin, the email is not in Gmail» → every new order is also e-mailed to the owner's Gmail
// (the shop mailbox orders@ is not read on his phone). Sent once per order (the callers already fire once).
// Armen 2026-12-31 «I must see what a customer ordered from the email, so a lost record can't hide it» → full item table in every new-order email
function pn_rows_html($rows) { if (!$rows) { return ''; } $h = '<table role="presentation" style="border-collapse:collapse;width:100%;margin:0 0 16px;font-size:15px"><tr><th style="text-align:left;padding:6px 8px;border-bottom:2px solid #000">Ապրանք</th><th style="text-align:right;padding:6px 8px;border-bottom:2px solid #000">Քանակ</th></tr>';
  foreach ($rows as $r) { $h .= '<tr><td style="padding:6px 8px;border-bottom:1px solid #ccc">' . mail_esc($r[0]) . '</td><td style="text-align:right;padding:6px 8px;border-bottom:1px solid #ccc;white-space:nowrap">' . mail_esc($r[1]) . '</td></tr>'; }
  return $h . '</table>'; }
function owner_order_mail($db, $title, $body, $rows = [], $extra = '') {
  try { $m = mail_cfg($db); if (empty($m['user'])) { return; } $to = array_unique(array_filter(['nectarofarmenia@gmail.com', (string) ($m['notify'] ?? '')], function ($x) { return filter_var($x, FILTER_VALIDATE_EMAIL); }));
    $html = mail_tpl('🛒 ' . $title, '<p style="margin:0 0 14px;font-size:16px">' . mail_esc($body) . '</p>' . pn_rows_html($rows) . ($extra !== '' ? '<p style="margin:0 0 14px;font-size:14px">' . mail_esc($extra) . '</p>' : '') . '<p style="margin:0"><a href="https://nectarofarmenia.com/Admin.dc.html" style="display:inline-block;padding:12px 18px;border-radius:999px;background:#1D5545;color:#fff;text-decoration:none;font-weight:bold">Բացել ադմինը</a></p>');
    foreach ($to as $r) { smtp_send($m, $r, '🛒 ' . $title . ' — ' . mb_substr($body, 0, 90), $html); } } catch (Throwable $e) {}
}
// wholesale orders: notice for a new order, a cancel, a payment step; old orders are recorded silently
function pn_wso($db, $em, $v) {
  $L = is_string($v) ? json_decode($v, true) : $v; if (!is_array($L)) { return 0; } $who = pn_who($db, $em); $n = 0;
  $S = json_decode((kv_get($db, '__pnws|' . $em) ?: ['v' => '{}'])['v'], true) ?: []; $ch = false;
  foreach (array_slice($L, -60) as $o) { if (!is_array($o) || empty($o['no'])) { continue; } $no = (string) $o['no'];
    $cx = (($o['ap'] ?? '') === 'cancelled') ? 1 : 0; /* a store cancel = ap «cancelled» (st 2 = delivered, not a cancel) */
    $sig = (int) ($o['st'] ?? 0) . '|' . (!empty($o['paid']) ? 1 : 0) . '|' . (!empty($o['payProc']) ? 1 : 0) . '|' . (!empty($o['zelleAt']) ? 1 : 0) . '|' . $cx;
    if (($S[$no] ?? null) === $sig) { continue; } $was = $S[$no] ?? null; $S[$no] = $sig; $ch = true;
    if ($was !== null && count(explode('|', (string) $was)) < 5) { continue; } /* old 4-part record: upgrade silently, no repeat notices */
    $d = strtotime((string) ($o['at'] ?? ($o['date'] ?? ''))) ?: 0; if ($was === null && ($d < time() - 3 * 86400 || !empty($o['imported']))) { continue; }
    [$lst, $cnt] = pn_items($o['items'] ?? [], (string) ($o['pack'] ?? '')); $amt = (float) ($o['amt'] ?? 0); $A = $amt > 0 ? ' · $' . number_format($amt, 2) : '';
    $day = (string) ($o['reqDate'] ?? ''); $day = $day !== '' ? ' · առաքում ' . date('m/d', strtotime($day) ?: time()) : '';
    if ($was === null) { push_admin($db, '🏪 ' . $who, 'Նոր պատվեր ' . $no . $A . ' · ' . $cnt . ($lst !== '' ? ' — ' . $lst : '') . $day, 'Admin.dc.html#ws'); $N0 = pn_names(); $R0 = []; $u0 = ((string) ($o['pack'] ?? '')) === 'pcs' ? ' հատ' : ' տուփ'; foreach ((array) ($o['items'] ?? []) as $it0) { $q0 = (int) ($it0[1] ?? 0); if ($q0 > 0) { $R0[] = [$N0[(int) ($it0[0] ?? -1)] ?? ('#' . (int) ($it0[0] ?? -1)), $q0 . $u0]; } }
      owner_order_mail($db, 'Նոր մեծածախ պատվեր · ' . $who, $no . $A . ' · ' . $cnt . $day, $R0, 'Հաճախորդ՝ ' . $who . ' (' . $em . ')' . (trim((string) ($o['note'] ?? '')) !== '' ? ' · Նշում՝ ' . mb_substr(trim((string) $o['note']), 0, 300) : '')); $n++; }
    elseif ($cx && (explode('|', (string) $was)[4] ?? '0') !== '1') { push_admin($db, '❌ ' . $who, 'Չեղարկեց պատվերը ' . $no . $A, 'Admin.dc.html#ws'); $n++; }
    elseif (!empty($o['payProc']) && empty($o['zelleAt']) && (explode('|', (string) $was)[2] ?? '0') !== '1') { /* Zelle has its own ⚡ notice from zelle_sent */ push_admin($db, '⏳ ' . $who, 'Վճարումը մշակվում է (ACH) · ' . $no . $A, 'Admin.dc.html#ws'); $n++; }
  }
  if ($ch) { if (count($S) > 300) { $S = array_slice($S, -300, null, true); } kv_put($db, '__pnws|' . $em, json_encode($S)); }
  return $n;
}
function pn_retail($db, $em, $v) {
  $L = is_string($v) ? json_decode($v, true) : $v; if (!is_array($L)) { return 0; } $n = 0;
  foreach (array_slice($L, -10) as $o) { if (!is_array($o) || empty($o['no'])) { continue; } $k = '__pnr|' . preg_replace('/[^A-Za-z0-9-]/', '', (string) $o['no']); if (kv_get($db, $k)) { continue; } kv_put($db, $k, '1');
    $c = 0; $nm = []; foreach ((array) ($o['items'] ?? []) as $it) { $q = (int) (is_array($it) ? ($it['qty'] ?? ($it['q'] ?? ($it[1] ?? 1))) : 1); $c += max(1, $q); $t0 = is_array($it) ? (string) ($it['name'] ?? ($it['n'] ?? '')) : ''; if ($t0 !== '' && count($nm) < 3) { $nm[] = $t0 . ' ' . max(1, $q); } }
    $R1 = []; foreach ((array) ($o['items'] ?? []) as $it1) { $q1 = (int) (is_array($it1) ? ($it1['qty'] ?? ($it1['q'] ?? ($it1[1] ?? 1))) : 1); $t1 = is_array($it1) ? (string) ($it1['name'] ?? ($it1['n'] ?? '')) : ''; if ($t1 === '' && is_array($it1) && isset($it1[0]) && is_numeric($it1[0])) { $t1 = pn_names()[(int) $it1[0]] ?? ''; } if ($t1 !== '') { $R1[] = [$t1, max(1, $q1) . ' հատ']; } }
    push_admin($db, '🛒 ' . ($em !== '' ? pn_who($db, $em) : 'Նոր հաճախորդ'), 'Նոր պատվեր ' . $o['no'] . ' · ' . (string) ($o['total'] ?? '') . ' · ' . $c . ' ապրանք' . ($nm ? ' — ' . implode(', ', $nm) : '') . (!empty($o['day']) ? ' · ' . date('m/d', strtotime((string) $o['day']) ?: time()) : '') . ((string) ($o['fm'] ?? '') === 'pick' ? ' · 🏬 Փիքափ ' . (string) ($o['pickAt'] ?? '') : '') . (trim((string) ($o['note'] ?? '')) !== '' ? ' · 📝 ' . mb_substr(trim((string) $o['note']), 0, 60) : ''), 'Admin.dc.html'); owner_order_mail($db, 'Նոր պատվեր · ' . ($em !== '' ? pn_who($db, $em) : 'Նոր հաճախորդ'), (string) $o['no'] . ' · ' . (string) ($o['total'] ?? '') . ' · ' . $c . ' ապրանք' . ($nm ? ' — ' . implode(', ', $nm) : '') . ((string) ($o['fm'] ?? '') === 'pick' ? ' · 🏬 Փիքափ (կգա վերցնելու) ' . (string) ($o['pickAt'] ?? '') : ' · 🚚 Առաքում: ' . (string) ($o['addr'] ?? '')) . (trim((string) ($o['note'] ?? '')) !== '' ? ' · 📝 ' . trim((string) $o['note']) : ''), $R1, 'Հաճախորդ՝ ' . (trim((string) ($o['name'] ?? '')) !== '' ? trim((string) $o['name']) . ' · ' : '') . ($em !== '' ? $em : (string) ($o['email'] ?? '—')) . (trim((string) ($o['phone'] ?? '')) !== '' ? ' · ' . trim((string) $o['phone']) : '') . (trim((string) ($o['addr'] ?? ($o['address'] ?? ''))) !== '' ? ' · ' . mb_substr(trim((string) ($o['addr'] ?? ($o['address'] ?? ''))), 0, 120) : '')); $n++; }
  return $n;
}
// Chef Apri: production approved, packed boxes, finished deliveries (read here with the server's own token, so a ping can't inject data)
// Chef Apri product name → this site's warehouse slot (same rules as the admin page's apriIdx)
function apri_idx($name) { $n = mb_strtolower((string) $name);
  if (preg_match('/kiev|կիև|կիեվ/u', $n)) { return 8; } if (preg_match('/gata|գաթա/u', $n)) { return 0; } if (preg_match('/khinkal|խինկալ/u', $n)) { return 4; }
  if (preg_match('/pelmen|պելմեն/u', $n)) { return 5; } if (preg_match('/blinch|բլինչ/u', $n)) { return 6; } if (preg_match('/kuft|kyuft|քուֆթ|քյուֆթ/u', $n)) { return 7; }
  if (preg_match('/beef|տավար/u', $n)) { return 10; } if (preg_match('/chick|հավ/u', $n)) { return 9; } if (preg_match('/khash|խաշ/u', $n)) { return 1; } return -1; }
// set the loose (unpacked) pieces from Chef Apri's 'un' (production − packed + admin corrections); boxes are left alone
function apri_loose_set($db, $products) {
  $UN = []; $has = false;
  foreach ($products as $pr) { if (!is_array($pr) || !array_key_exists('un', $pr)) { continue; } $has = true; $i = apri_idx($pr['name'] ?? ''); if ($i < 0 || in_array($i, [1, 2, 3], true)) { continue; } $UN[$i] = ($UN[$i] ?? 0) + max(0, (int) round((float) $pr['un'])); }
  if (!$has) { return false; }
  $L = json_decode((kv_get($db, 'noa-stock-pcs') ?: ['v' => 'null'])['v'], true); if (!is_array($L) || count($L) !== 11) { $L = array_fill(0, 11, 0); }
  $PT = stock_pend_tot($db); foreach ($UN as $i => $v) { $UN[$i] = max(0, (int) round($v - ($PT[$i] ?? 0))); }
  $ch = false; foreach ($UN as $i => $v) { if ((int) ($L[$i] ?? 0) !== $v) { $L[$i] = $v; $ch = true; } }
  if ($ch) { kv_put($db, 'noa-stock-pcs', json_encode(array_values($L))); apri_stock_sync($db); }
  return $ch;
}
// ---- orders take stock out of the warehouse (boxes here; loose pieces are Chef Apri's count, so they are sent there) ----
function stock_pend_tot($db) { $P = json_decode((kv_get($db, '__stock_pend') ?: ['v' => '{}'])['v'], true) ?: []; $T = array_fill(0, 11, 0); foreach ($P as $r) { foreach ((array) ($r['it'] ?? []) as $x) { $i = (int) ($x[0] ?? -1); if ($i >= 0 && $i < 11) { $T[$i] += (float) ($x[1] ?? 0); } } } return $T; }
function stock_pend_flush($db, $products = null) {
  $P = json_decode((kv_get($db, '__stock_pend') ?: ['v' => '{}'])['v'], true) ?: []; if (!$P) { return 0; }
  $t = kv_get($db, '__apri_token'); if (!$t) { return 0; }
  if ($products === null) { $c0 = 0; $sk = json_decode((string) apri_rpc('nofa_stock', ['p_token' => $t['v']], $c0), true); $products = is_array($sk) ? (array) ($sk['products'] ?? []) : []; }
  $ID = []; foreach ((array) $products as $pr) { $i = apri_idx($pr['name'] ?? ''); if ($i >= 0 && !isset($ID[$i]) && !empty($pr['id'])) { $ID[$i] = (string) $pr['id']; } }
  if (!$ID) { return 0; } $n = 0;
  foreach ($P as $ref => $r) { $it = []; foreach ((array) ($r['it'] ?? []) as $x) { $i = (int) ($x[0] ?? -1); if (!isset($ID[$i])) { continue; } $it[] = ['id' => $ID[$i], 'pcs' => (float) ($x[1] ?? 0)]; }
    $c = 0; $res = json_decode((string) apri_rpc('nofa_stock_out', ['p_token' => $t['v'], 'p_ref' => (string) $ref, 'p_items' => $it], $c), true);
    if ($c >= 200 && $c < 300 && is_array($res) && !empty($res['ok'])) { unset($P[$ref]); $n++; } elseif ($c === 404) { break; } }
  kv_put($db, '__stock_pend', json_encode($P ?: new stdClass(), JSON_UNESCAPED_UNICODE)); return $n;
}
// boxes → Chef Apri lots (nofa_pack_out, oldest expiry first; negative = back). Kept until Chef Apri says ok; a missing function (404) waits.
function stock_ppend_flush($db, $products = null) {
  $Q = json_decode((kv_get($db, '__stock_ppend') ?: ['v' => '{}'])['v'], true) ?: []; if (!$Q) { return 0; }
  $t = kv_get($db, '__apri_token'); if (!$t) { return 0; }
  if ($products === null) { $c0 = 0; $sk = json_decode((string) apri_rpc('nofa_stock', ['p_token' => $t['v']], $c0), true); $products = is_array($sk) ? (array) ($sk['products'] ?? []) : []; }
  $ID = []; foreach ((array) $products as $pr) { $i = apri_idx($pr['name'] ?? ''); if ($i >= 0 && !isset($ID[$i]) && !empty($pr['id'])) { $ID[$i] = (string) $pr['id']; } }
  if (!$ID) { return 0; } $n = 0; $ch = false;
  foreach ($Q as $ref => $r) { $it = []; foreach ((array) ($r['it'] ?? []) as $x) { $i = (int) ($x[0] ?? -1); if (!isset($ID[$i])) { continue; } $it[] = ['id' => $ID[$i], 'packs' => (float) ($x[1] ?? 0)]; }
    if (!$it) { unset($Q[$ref]); $ch = true; continue; }
    $c = 0; $res = json_decode((string) apri_rpc('nofa_pack_out', ['p_token' => $t['v'], 'p_ref' => 'pk:' . (string) $ref, 'p_items' => $it], $c), true);
    if ($c >= 200 && $c < 300 && is_array($res) && !empty($res['ok'])) { unset($Q[$ref]); $n++; $ch = true; } else { break; } }
  if ($ch) { kv_put($db, '__stock_ppend', json_encode($Q ?: new stdClass(), JSON_UNESCAPED_UNICODE)); } return $n;
}
// ===== PACK vs PIECE (Armen 2026-12-15: «երբեք այս թվերը չխառնվեն») =====
// Every source turns its order line into [slot, packs, pieces] ONLY through stock_item(), with the unit spelled out as 'pack' or 'pcs'.
// A unit that is missing or unknown is never guessed: the order waits in __stock_hold and the admin is asked.
function stock_item($slot, $qty, $unit) { $slot = (int) $slot; $q = (float) $qty; if ($slot < 0 || $slot > 10 || $q <= 0) { return false; }
  if ($unit === 'pack') { return [$slot, $q, 0]; } if ($unit === 'pcs') { return [$slot, 0, $q]; } return null; }
// Invoices.html unit select: 0 = տուփ (pack), 1 = հատ (piece); 2 = «—» and a missing unit are NOT a unit → ask
function su_invoice($u) { if ($u === null || $u === '') { return ''; } $u = (int) $u; return $u === 0 ? 'pack' : ($u === 1 ? 'pcs' : ''); }
// Cost.html phone order line [product, unit, qty]: 0 = pack (the product's unit), 1 = piece
function su_call($u) { if ($u === null || $u === '' || !is_numeric($u)) { return ''; } $u = (int) $u; return $u === 1 ? 'pcs' : ($u === 0 ? 'pack' : ''); }
function stock_hold_get($db) { return json_decode((kv_get($db, '__stock_hold') ?: ['v' => '{}'])['v'], true) ?: []; }
function stock_hold_put($db, $H) { kv_put($db, '__stock_hold', json_encode($H ?: new stdClass(), JSON_UNESCAPED_UNICODE)); }
// park an order whose numbers don't fit (once per ref; tells the admin)
function stock_hold($db, $ref, $items, $why, $unit = false) { $H = stock_hold_get($db); $new = !isset($H[$ref]);
  $H[$ref] = ['t' => $new ? time() : (int) ($H[$ref]['t'] ?? time()), 'it' => array_values((array) $items), 'why' => $why, 'unit' => $unit ? 1 : 0]; stock_hold_put($db, $H);
  if ($new) { try { push_admin_safe($db, '⚠️ Պահեստ · ստուգիր՝ տուփ թե հատ', 'Պատվեր ' . $ref . '. ' . mb_substr(implode(' ', array_map(function ($w) { return (string) ($w['t'] ?? ''); }, (array) $why)), 0, 220) . ' Պահեստից ոչինչ չհանվեց։'); } catch (Throwable $e) {} }
  return false; }
function stock_hold_clear($db, $ref) { $H = stock_hold_get($db); if (isset($H[$ref])) { unset($H[$ref]); stock_hold_put($db, $H); } }
// items: [[slot 0..10, packs, pieces]] (negative = put back). Same ref is applied once.
// Guard: an order that would take more loose pieces than the warehouse has (packs turned into pieces, or pieces) is held, not applied.
function stock_out($db, $ref, $items, $force = false) {
  $D = json_decode((kv_get($db, '__stock_done') ?: ['v' => '{}'])['v'], true) ?: []; if (isset($D[$ref])) { return false; } if (strpos($ref, 'del:') === 0) { $o = $D['call:' . substr($ref, 4)] ?? null; if (!is_array($o) || !isset($o['a'])) { return false; } $items = array_map(function ($x) { return [$x[0], -$x[1], -$x[2]]; }, (array) $o['a']); }
  $S = json_decode((kv_get($db, 'noa-stock') ?: ['v' => 'null'])['v'], true); if (!is_array($S) || count($S) !== 11) { $S = array_fill(0, 11, 0); }
  $L = json_decode((kv_get($db, 'noa-stock-pcs') ?: ['v' => 'null'])['v'], true); if (!is_array($L) || count($L) !== 11) { $L = array_fill(0, 11, 0); }
  $PP = [12, 1, 1, 1, 10, 35, 10, 10, 6, 6, 6]; $it0 = apri_stock_items($db); if ($it0) { foreach ($it0 as $x) { $PP[$x['i']] = max(1, (float) $x['perPack']); } }
  $NM = ['Գաթա', 'Խաշ', 'Խաշի արգանակ', 'Խաշի հավաքածու', 'Խինկալի', 'Պելմենի', 'Բլինչիկ', 'Միջուկով քուֆթա', 'Կիևյան կոտլետ', 'Հավի կոտլետ', 'Տավարի կոտլետ'];
  $H0 = stock_hold_get($db); if (!$force && !empty($H0[$ref]['ok'])) { $force = true; }
  if (!$force) { $need = []; $txt = [];
    foreach ((array) $items as $x) { $i = (int) ($x[0] ?? -1); if ($i < 0 || $i > 10 || $PP[$i] <= 1) { continue; } $pk = (float) ($x[1] ?? 0); $pc = (float) ($x[2] ?? 0); if ($pk < 0 || $pc < 0) { continue; }
      $short = max(0, $pk - (float) $S[$i]); $need[$i] = ($need[$i] ?? 0) + $pc + $short * $PP[$i];
      if ($short > 0) { $txt[$i] = ($txt[$i] ?? '') . $pk . ' տուփ (տուփում ' . $PP[$i] . ' հատ), պատրաստի տուփ՝ ' . (float) $S[$i] . ', պակասը՝ ' . ($short * $PP[$i]) . ' հատ. '; }
      if ($pc > 0) { $txt[$i] = ($txt[$i] ?? '') . $pc . ' հատ. '; } }
    $why = []; foreach ($need as $i => $nd) { $hv = (float) ($L[$i] ?? 0); if ($nd > $hv + 0.5) { $why[] = ['i' => $i, 'need' => $nd, 'have' => $hv, 't' => $NM[$i] . '՝ պատվերը ' . trim($txt[$i] ?? '') . ' Պետք է ' . $nd . ' հատ, պահեստում չփաթեթավորված ' . $hv . ' հատ է։']; } }
    if ($why) { return stock_hold($db, $ref, $items, $why); } }
  if (isset($H0[$ref])) { stock_hold_clear($db, $ref); }
  $loose = []; $A = []; $boxes = [];
  foreach ((array) $items as $x) { $i = (int) ($x[0] ?? -1); if ($i < 0 || $i > 10) { continue; } $pk = (float) ($x[1] ?? 0); $pc = (float) ($x[2] ?? 0); $pkU = $pk;
    if ($pk > 0) { $have = (float) $S[$i]; $use = min($have, $pk); $pkU = $use; $S[$i] = $have - $use; $rest = $pk - $use; if ($rest > 0 && $PP[$i] > 1) { $pc += $rest * $PP[$i]; } }
    elseif ($pk < 0) { $S[$i] = (float) $S[$i] - $pk; }
    $A[] = [$i, $pkU, $pc]; if ($pkU != 0 && $PP[$i] > 1) { $boxes[] = [$i, $pk < 0 ? $pk : $pkU]; }
    if ($pc != 0) { if ($PP[$i] > 1) { $loose[] = [$i, $pc]; $L[$i] = max(0, (float) $L[$i] - $pc); } else { $S[$i] = max(0, (float) $S[$i] - $pc); } } }
  kv_put($db, 'noa-stock', json_encode(array_values($S))); kv_put($db, 'noa-stock-pcs', json_encode(array_values($L)));
  // boxes sold or put back go to Chef Apri's lots too (Armen 2026-12-17 «Ա»; needs supabase/pack-out.sql, until then they wait in __stock_ppend)
  if ($boxes) { $Q = json_decode((kv_get($db, '__stock_ppend') ?: ['v' => '{}'])['v'], true) ?: []; $Q[$ref] = ['it' => $boxes, 't' => time()]; kv_put($db, '__stock_ppend', json_encode($Q, JSON_UNESCAPED_UNICODE)); }
  if ($loose) { $P = json_decode((kv_get($db, '__stock_pend') ?: ['v' => '{}'])['v'], true) ?: []; $P[$ref] = ['it' => $loose, 't' => time()]; kv_put($db, '__stock_pend', json_encode($P, JSON_UNESCAPED_UNICODE)); }
  $D[$ref] = ['t' => time(), 'a' => $A, 'q' => array_values(array_map(function ($x) { return [(int) ($x[0] ?? 0), (float) ($x[1] ?? 0), (float) ($x[2] ?? 0)]; }, (array) $items))]; if (count($D) > 3000) { $D = array_slice($D, -2500, null, true); } kv_put($db, '__stock_done', json_encode($D));
  try { stock_pend_flush($db); } catch (Throwable $e) {} try { stock_ppend_flush($db); } catch (Throwable $e) {} try { apri_stock_sync($db); } catch (Throwable $e) {}
  return true;
}
// phone orders saved on the cost page → take their goods out (server side, so no page has to stay open)
// A store's phone orders (cost sheet calls, type "w") become its order history on the partner page (Recent orders,
// Reorder, spending). Idempotent: one order no per call (NofA-T-xxxxxx); calls added later are added on the next run.
/* Armen 2026-12-30: a registered retail customer sees the orders we took by phone for them in «My orders» (read only).
   Match: the phone order's email, or the same phone number. Items use the site product numbers [site index, quantity, piece?]. */
function phone_orders_for($db, $em, $phone) {
  $C = json_decode((kv_get($db, 'noa-cost-v2') ?: ['v' => '{}'])['v'], true) ?: []; $PR = (array) ($C['prod'] ?? []);
  $SI = ['gata' => 0, 'khash' => 1, 'khinkali' => 4, 'pelmeni' => 5, 'blinchik' => 6, 'kufta' => 7, 'kiev' => 8, 'chcut' => 9, 'beefcut' => 10];
  $p10 = substr(preg_replace('/\D/', '', (string) $phone), -10); $em = strtolower(trim((string) $em)); $out = [];
  foreach ((array) ($C['calls'] ?? []) as $cl) { if (!is_array($cl) || ($cl['type'] ?? 'r') === 'w') { continue; }
    $ce = strtolower(trim((string) ($cl['email'] ?? ''))); $cp = substr(preg_replace('/\D/', '', (string) ($cl['phone'] ?? '')), -10);
    if (!(($em !== '' && $ce === $em) || (strlen($p10) === 10 && $cp === $p10))) { continue; }
    $it = []; $tot = 0.0;
    foreach ((array) ($cl['lines'] ?? []) as $l) { $p = $PR[(int) ($l[0] ?? -1)] ?? null; if (!is_array($p)) { continue; } $id = (string) ($p['id'] ?? ''); $q = (float) ($l[2] ?? 0); if ($q <= 0) { continue; }
      $pc = (int) ($l[1] ?? 0) === 1; $pr = isset($l[3]) && $l[3] !== null && $l[3] !== '' ? (float) $l[3] : (float) (($p['pr'] ?? [])[$pc ? 1 : 0] ?? 0); $tot += $q * $pr;
      if (isset($SI[$id])) { $it[] = [$SI[$id], $q, $pc ? 1 : 0]; } }
    $day = (string) (!empty($cl['ddate']) ? $cl['ddate'] : ($cl['date'] ?? '')); if ($day === '' || !$it) { continue; }
    $out[] = ['no' => 'NofA-T-' . substr((string) ($cl['id'] ?? ''), -5), 'day' => $day . 'T12:00:00', 'items' => $it, 'total' => '$' . number_format($tot, 2, '.', ''), 'phone' => 1, 'pk' => !empty($cl['pk']) ? 1 : 0, 'paid' => !empty($cl['paid']) ? 1 : 0]; }
  return $out;
}
function ws_hist_import($db, $em, $names, &$rec = null) {
  $nrm = function ($x) { return preg_replace('/[^a-z0-9]/', '', mb_strtolower((string) $x)); }; $W = [];
  foreach ((array) $names as $nm) { $w = $nrm($nm); if ($w !== '') { $W[$w] = 1; } } if (!$W || $em === '') { return 0; }
  $cv = json_decode((kv_get($db, 'noa-cost-v2') ?: ['v' => '{}'])['v'], true) ?: []; $PR = (array) ($cv['prod'] ?? []);
  foreach ((array) ($cv['cprof'] ?? []) as $ck => $q) { if (is_array($q) && substr((string) $ck, -2) === '|w' && strtolower((string) ($q['em'] ?? '')) === strtolower($em)) { $W[$nrm(substr((string) $ck, 0, -2))] = 1; } }
  $SI = ['gata' => 0, 'khash' => 1, 'khbroth' => 2, 'khset' => 3, 'khinkali' => 4, 'pelmeni' => 5, 'blinchik' => 6, 'kufta' => 7, 'kiev' => 8, 'chcut' => 9, 'beefcut' => 10];
  $ok0 = 'noa-ws-orders|' . $em; $RO = json_decode((kv_get($db, $ok0) ?: ['v' => '[]'])['v'], true) ?: []; $have = []; foreach ($RO as $i0 => $o0) { if (is_array($o0)) { $have[(string) ($o0['no'] ?? '')] = $i0 + 1; } }
  // pieces per pack (cost sheet packPcs, else the site default), so an order mixing packs and pieces is stored in pieces
  $PPK = ['gata' => 12, 'khash' => 1, 'khbroth' => 1, 'khset' => 1, 'khinkali' => 10, 'pelmeni' => 35, 'blinchik' => 10, 'kufta' => 10, 'kiev' => 6, 'chcut' => 6, 'beefcut' => 6];
  $IPD = []; foreach ((array) ((json_decode((kv_get($db, 'noa-inv2') ?: ['v' => '{}'])['v'], true) ?: [])['list'] ?? []) as $v0) { if (is_array($v0) && ($v0['st'] ?? '') === 'paid') { foreach ((array) ($v0['ord'] ?? []) as $c0) { $IPD[(string) $c0] = 1; } } } // phone orders whose invoice is paid
  $ONW = json_decode((kv_get($db, 'noa-onway') ?: ['v' => '{}'])['v'], true) ?: [];
  $imp = 0; $upd = 0; $claim = []; $cprofKey = null; foreach ((array) ($cv['cprof'] ?? []) as $ck => $q) { if (substr((string) $ck, -2) === '|w' && isset($W[$nrm(substr((string) $ck, 0, -2))])) { $cprofKey = $ck; } }
  foreach ((array) ($cv['calls'] ?? []) as $c) { if (!is_array($c) || ($c['type'] ?? '') !== 'w' || !isset($W[$nrm($c['name'] ?? '')])) { continue; }
    // one order number everywhere (Armen 2026-12-17, «Ա»): the store page shows the admin / SMS number NofA-T-<last 5 of the call id>; an order the store page
    // already had under the old NofA-T-<md5 6> name is renamed once (amounts unchanged). Two calls of one store with the same last 5 digits: the 2nd keeps the old form.
    $no0 = 'NofA-T-' . strtoupper(substr(md5((string) ($c['id'] ?? json_encode($c))), 0, 6)); $cid = (string) ($c['id'] ?? ''); $no = $cid !== '' ? 'NofA-T-' . substr($cid, -5) : $no0;
    if (isset($claim[$no]) && $claim[$no] !== $cid) { $no = $no0; } $claim[$no] = $cid;
    if (!isset($have[$no]) && $no !== $no0 && isset($have[$no0])) { $j0 = $have[$no0] - 1; if (is_array($RO[$j0] ?? null) && !empty($RO[$j0]['imported'])) { $RO[$j0]['no'] = $no; $RO[$j0]['oldNo'] = $no0; $have[$no] = $j0 + 1; unset($have[$no0]); $upd++; } }
    $L = []; $tot = 0; $anyPcs = false; $anyPk = false; foreach ((array) ($c['lines'] ?? []) as $l) { $pr = $PR[(int) ($l[0] ?? -1)] ?? null; if (!is_array($pr)) { continue; } $pcs = ((int) ($l[1] ?? 0)) === 1; $q = (float) ($l[2] ?? 0); $u = isset($l[3]) && $l[3] !== null ? (float) $l[3] : (float) (($pr['pr'] ?? [])[2 + ($pcs ? 1 : 0)] ?? 0); $tot += $q * $u; $pid = (string) ($pr['id'] ?? ''); $si = $SI[$pid] ?? null; if ($si === null || $q <= 0) { continue; } if ($pcs) { $anyPcs = true; } else { $anyPk = true; } $L[] = [$si, $q, $pcs, (float) ($pr['packPcs'] ?? 0) > 0 ? (float) $pr['packPcs'] : ($PPK[$pid] ?? 1), $u]; }
    if (!$L) { continue; } $allPcs = $anyPcs; $items = []; foreach ($L as $x) { $cv1 = $allPcs && !$x[2]; $items[] = [$x[0], $cv1 ? $x[1] * $x[3] : $x[1], round($cv1 ? $x[4] / $x[3] : $x[4], 4)]; } // [product, qty, price per unit as written in the cost sheet]
    // we deliver only after payment (deposit goods are tracked apart), so every past phone order counts as paid; one still to be delivered shows its real state (Armen 2026-12-15)
    $pmL = ['cash' => 'Cash', 'zelle' => 'Zelle', 'card' => 'Card', 'book' => 'Paid'][(string) ($c['pay'] ?? '')] ?? 'Paid';
    $d = (string) ($c['ddate'] ?? ($c['date'] ?? '')); $iso = preg_match('/^\d{4}-\d{2}-\d{2}/', $d) ? substr($d, 0, 10) . 'T12:00:00.000Z' : gmdate('c');
    // status from the delivery day (LA date): past = delivered, today = on the way, later = approved with the day set
    // «Ճանապարհին» only once the driver tapped this customer's address in Chef Apri (noa-onway), not just because it is the day (Armen 2026-12-16)
    $td = (new DateTime('now', new DateTimeZone('America/Los_Angeles')))->format('Y-m-d'); $onw = isset($ONW['NofA-T-' . substr((string) ($c['id'] ?? ''), -5)]); $stD = !empty($c['past']) || substr($iso, 0, 10) < $td ? 2 : ($onw ? 1 : 0);
    $pdC = $stD === 2 || !empty($c['paid']) || isset($IPD[(string) ($c['id'] ?? '')]); if (!$pdC) { $stD = 0; } // not paid yet = not on the way
    if (isset($have[$no])) { $j = $have[$no] - 1; $o1 = $RO[$j]; if (!is_array($o1) || empty($o1['imported'])) { continue; } $n1 = array_merge($o1, ['items' => $items, 'pack' => $allPcs ? 'pcs' : 'pk', 'amt' => round($tot, 2)]); $n1['paid'] = $pdC; $n1['pm'] = $pdC ? $pmL : ''; unset($n1['payProc'], $n1['payDue']); if (!$pdC) { $n1['payDue'] = true; if ((int) ($n1['st'] ?? 0) === 1) { $n1['st'] = 0; } }
      // the owner moved the delivery day on the cost page → the store sees the new day and status; otherwise a passed day turns into «delivered»
      if ((string) ($o1['date'] ?? '') !== $iso) { $n1['date'] = $iso; $n1['reqDate'] = $iso; $n1['st'] = $stD; } elseif ($stD > (int) ($o1['st'] ?? 0)) { $n1['st'] = $stD; } elseif ((int) ($o1['st'] ?? 0) === 1 && $stD === 0) { $n1['st'] = 0; }
      if ($n1 != $o1) { $RO[$j] = $n1; $upd++; } continue; }
    if (is_array($rec)) { if (empty($rec['phone']) && !empty($c['phone'])) { $rec['phone'] = mb_substr((string) $c['phone'], 0, 40); } if (empty($rec['addr']) && !empty($c['addr'])) { $rec['addr'] = mb_substr((string) $c['addr'], 0, 160); } }
    $RO[] = ['no' => $no, 'date' => $iso, 'reqDate' => $iso, 'at' => $iso, 'items' => $items, 'pack' => $allPcs ? 'pcs' : 'pk', 'amt' => round($tot, 2), 'st' => $stD, 'ap' => 'approved', 'paid' => $pdC, 'pm' => $pdC ? $pmL : '', 'by' => 'Nectar of Armenia', 'imported' => 1, 'src' => 'phone'] + ($pdC ? [] : ['payDue' => true]); $have[$no] = count($RO); $imp++; }
  // a phone order deleted on the cost page leaves the store's history too (only when its source order is gone from the whole sheet; at most 5 per run, old list kept in backup)
  $allNo = []; foreach ((array) ($cv['calls'] ?? []) as $c) { if (is_array($c)) { $allNo['NofA-T-' . strtoupper(substr(md5((string) ($c['id'] ?? json_encode($c))), 0, 6))] = 1; if ((string) ($c['id'] ?? '') !== '') { $allNo['NofA-T-' . substr((string) $c['id'], -5)] = 1; } } }
  $gone = []; if ($allNo) { foreach ($RO as $i0 => $o0) { if (is_array($o0) && !empty($o0['imported']) && ($o0['src'] ?? '') === 'phone' && !isset($allNo[(string) ($o0['no'] ?? '')])) { $gone[] = $i0; } } }
  if ($gone && count($gone) <= 5) { $old0 = kv_get($db, $ok0); if ($old0) { try { $db->prepare('INSERT INTO nofa_backup (k, v, t) VALUES (?, ?, ?)')->execute([$ok0, $old0['v'], now_ms()]); } catch (Throwable $e) {} } foreach ($gone as $i0) { unset($RO[$i0]); } $RO = array_values($RO); $upd++; }
  if ($imp || $upd) { usort($RO, function ($x, $y) { return strcmp((string) ($x['date'] ?? ''), (string) ($y['date'] ?? '')); }); kv_put($db, $ok0, json_encode($RO, JSON_UNESCAPED_UNICODE)); }
  if ($cprofKey && strtolower((string) ($cv['cprof'][$cprofKey]['em'] ?? '')) !== strtolower($em)) { $cv['cprof'][$cprofKey]['em'] = $em; kv_put($db, 'noa-cost-v2', json_encode($cv, JSON_UNESCAPED_UNICODE)); }
  return $imp;
}
// every wholesale store (also those still waiting for a real email: their orders move with the email later) gets its phone orders as history
function ws_hist_all($db) { $n = 0; try { foreach ((array) (json_decode((kv_get($db, 'noa-accounts') ?: ['v' => '{}'])['v'], true) ?: []) as $ak => $ar) { $ae = strtolower((string) ($ar['email'] ?? ''));
    if (is_array($ar) && (substr((string) $ak, -4) === '|biz' || ($ar['type'] ?? '') === 'biz') && $ae !== '' && $ae !== 'demo') { $n += ws_hist_import($db, $ae, [$ar['importedFrom'] ?? '', $ar['biz'] ?? '']); } } } catch (Throwable $e) {} return $n; }
// Store-page (partner) orders get their invoice automatically too, like phone orders (Armen 2026-12-16: Voskevaz delivered, no invoice).
// One invoice per approved order (found again by ord / wsno), numbered after the store's last invoice; a cancelled order voids its unpaid invoice.
function ws_inv_ensure($db) {
  $nrm = function ($x) { return preg_replace('/[^a-z0-9\x{0531}-\x{0587}]+/u', '', mb_strtolower((string) $x)); };
  $IV = json_decode((kv_get($db, 'noa-inv2') ?: ['v' => '{}'])['v'], true) ?: []; if (!isset($IV['list']) || !is_array($IV['list'])) { $IV['list'] = []; }
  $C = json_decode((kv_get($db, 'noa-cost-v2') ?: ['v' => '{}'])['v'], true) ?: []; $PR = (array) ($C['prod'] ?? []); $CP = (array) ($C['cprof'] ?? []);
  $A = json_decode((kv_get($db, 'noa-accounts') ?: ['v' => '{}'])['v'], true) ?: [];
  $SI = ['gata', 'khash', 'khbroth', 'khset', 'khinkali', 'pelmeni', 'blinchik', 'kufta', 'kiev', 'chcut', 'beefcut'];
  $EN = ['khinkali' => 'Khinkali', 'pelmeni' => 'Pelmeni', 'blinchik' => 'Blinchiki (stuffed crepes)', 'kufta' => 'Stuffed Kufta', 'kiev' => 'Chicken Kiev', 'chcut' => 'Chicken Cutlets', 'beefcut' => 'Beef Cutlets', 'gata' => 'Gata', 'khash' => 'Khash', 'khbroth' => 'Khash broth', 'khset' => 'Khash set'];
  $PPK = ['gata' => 12, 'khash' => 1, 'khbroth' => 1, 'khset' => 1, 'khinkali' => 10, 'pelmeni' => 35, 'blinchik' => 10, 'kufta' => 10, 'kiev' => 6, 'chcut' => 6, 'beefcut' => 6];
  $PM = ['zelle' => 'Zelle', 'card' => 'Քարտ', 'cash' => 'Կանխիկ'];
  $tz = new DateTimeZone('America/Los_Angeles'); $day = function ($s) use ($tz) { $t = strtotime((string) $s); return $t ? (new DateTime('@' . $t))->setTimezone($tz)->format('Y-m-d') : ''; };
  $mkl = function ($o, $no) use ($SI, $PPK, $EN, $PR) {
      $pcs = ((string) ($o['pack'] ?? 'pk')) === 'pcs'; $its = array_values(array_filter((array) ($o['items'] ?? []), function ($x) { return is_array($x) && (float) ($x[1] ?? 0) > 0; }));
      $amt = (float) ($o['amt'] ?? 0); $lines = [];
      foreach ($its as $it) { $pid = $SI[(int) ($it[0] ?? -1)] ?? ''; if ($pid === '') { continue; } $q = (float) $it[1]; $pp = $PPK[$pid] ?? 10; $pr = isset($it[2]) ? (float) $it[2] : 0.0;
        if (!$pr) { foreach ($PR as $p0) { if (is_array($p0) && ($p0['id'] ?? '') === $pid) { $pp = (int) ($p0['packPcs'] ?? $pp) ?: $pp; $pr = (float) (($p0['pr'] ?? [])[$pcs ? 3 : 2] ?? 0); if (!$pr && $pcs && (float) (($p0['pr'] ?? [])[2] ?? 0)) { $pr = (float) $p0['pr'][2] / $pp; } } } }
        if (count($its) === 1 && $amt > 0) { $pr = $amt / $q; } // the order's own total wins (what the store saw and paid)
        $lines[] = ['pid' => $pid, 'desc' => $EN[$pid] ?? $pid, 'u' => $pcs ? 1 : 0, 'pp' => $pp, 'q' => $q, 'pr' => round($pr, 2), 'un' => '', 'ord' => $no]; }
      return $lines; };
  $lsig = function ($L) { return json_encode(array_map(function ($l) { return [(string) ($l['pid'] ?? ''), (float) ($l['q'] ?? 0), round((float) ($l['pr'] ?? 0), 2), (int) ($l['u'] ?? 0)]; }, (array) $L)); };
  $byOrd = []; foreach ($IV['list'] as $i => $v) { if (!is_array($v)) { continue; } foreach ((array) ($v['ord'] ?? []) as $o) { $byOrd[(string) $o] = $i; } if (!empty($v['wsno'])) { $byOrd[(string) $v['wsno']] = $i; } }
  $ch = 0; $made = [];
  foreach ($db->query("SELECT k, v FROM nofa_kv WHERE k LIKE 'noa-ws-orders|%'")->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $em = strtolower(substr($r['k'], 14)); $acc = null; foreach ($A as $ak => $ar) { if (is_array($ar) && strtolower((string) ($ar['email'] ?? '')) === $em && (($ar['type'] ?? '') === 'biz' || substr((string) $ak, -4) === '|biz')) { $acc = $ar; break; } }
    if (!$acc || $em === '' || $em === 'demo') { continue; }
    foreach ((array) (json_decode($r['v'], true) ?: []) as $o) {
      if (!is_array($o) || !empty($o['imported']) || empty($o['no'])) { continue; } $no = (string) $o['no']; $ap = (string) ($o['ap'] ?? '');
      $od = $day($o['at'] ?? ($o['date'] ?? '')); if ($od === '' || strcmp($od, '2026-12-15') < 0) { continue; } // only new orders: older test orders stay as they were
      if (isset($byOrd[$no])) { $i = $byOrd[$no]; $v = $IV['list'][$i];
        if (in_array($ap, ['cancelled', 'rejected'], true) && !empty($v['wsno']) && !in_array((string) ($v['st'] ?? ''), ['void', 'paid'], true)) { $IV['list'][$i]['st'] = 'void'; $IV['list'][$i]['log'][] = [gmdate('c'), 'Չեղարկվեց՝ պատվերը չեղարկվել է']; $ch++; }
        elseif (!empty($v['wsno']) && !empty($o['dep']) && empty($o['paid']) && empty($v['dep']) && !in_array((string) ($v['st'] ?? ''), ['void', 'paid'], true)) { $IV['list'][$i]['dep'] = 1; $IV['list'][$i]['log'][] = [gmdate('c'), 'Դեպոզիտ (consignment)՝ պատվերը նշվել է որպես դեպոզիտ']; $ch++; } // 2026-12-18: a deposit order's invoice is not due
        elseif (!empty($v['wsno']) && !empty($v['auto']) && strcmp((string) ($v['created'] ?? ''), '2026-12-21T12:30') >= 0 /* older ones: Armen decides (no money data changed by itself) */ && empty($o['paid']) && ($v['st'] ?? '') === 'sent' && empty($v['paid']) && !in_array($ap, ['cancelled', 'rejected'], true) && ($nl = $mkl($o, $no)) && $lsig($nl) !== $lsig($v['lines'] ?? [])) { $IV['list'][$i]['lines'] = $nl; $t1 = 0; foreach ($nl as $l) { $t1 += $l['q'] * $l['pr']; } $IV['list'][$i]['log'][] = [gmdate('c'), 'Թարմացվեց՝ պատվերի ապրանքները փոխվել են ($' . number_format($t1, 2, '.', '') . ')']; $ch++; } // 2026-12-21: an unpaid auto invoice follows its order (Kozanyan NofA-W-1357-1: order $189.20, invoice had 2 of 6 lines = $120)
        elseif (!empty($v['wsno']) && !empty($o['paid']) && ($v['st'] ?? '') === 'sent') { $tot = 0; foreach ((array) $v['lines'] as $l) { $tot += (float) ($l['q'] ?? 0) * (float) ($l['pr'] ?? 0); } $IV['list'][$i]['st'] = 'paid'; $IV['list'][$i]['paid'] = ['d' => $day($o['paidAt'] ?? '') ?: gmdate('Y-m-d'), 'm' => $PM[strtolower((string) ($o['pm'] ?? ''))] ?? (string) ($o['pm'] ?? ''), 'amt' => round($tot, 2)]; $IV['list'][$i]['log'][] = [gmdate('c'), 'Վճարված՝ խանութի էջից']; $ch++; }
        continue; }
      if ($ap !== 'approved' || !empty($o['await'])) { continue; }
      // the store's customer key: the one its earlier invoices / cost-sheet profile use
      $names = array_filter([(string) ($acc['biz'] ?? ''), (string) ($acc['importedFrom'] ?? '')]); $ck = '';
      foreach ($CP as $k0 => $q0) { if (is_array($q0) && substr((string) $k0, -2) === '|w' && strtolower((string) ($q0['em'] ?? '')) === $em) { $ck = (string) $k0; break; } }
      if ($ck === '') { foreach ($IV['list'] as $v0) { if (is_array($v0) && ($v0['c']['t'] ?? '') === 'w') { foreach ($names as $nm) { if ($nrm($v0['c']['n'] ?? '') === $nrm($nm)) { $ck = (string) $v0['ck']; break 2; } } } } }
      if ($ck === '') { $ck = $nrm($names ? reset($names) : $em) . '|w'; }
      $pf = (array) ($CP[$ck] ?? []); $cn = ''; foreach ($IV['list'] as $v0) { if (is_array($v0) && ($v0['ck'] ?? '') === $ck && !empty($v0['c']['n'])) { $cn = (string) $v0['c']['n']; } } if ($cn === '') { $cn = $names ? reset($names) : $em; }
      $lines = $mkl($o, $no);
      if (!$lines) { continue; }
      $mx = 0; foreach ($IV['list'] as $v0) { if (is_array($v0) && ($v0['ck'] ?? '') === $ck) { $mx = max($mx, (int) substr(preg_replace('/\D/', '', (string) ($v0['no'] ?? '')), -4)); } }
      $d = $day($o['reqDate'] ?? '') ?: $od; $du = (new DateTime($d . ' 12:00:00', $tz))->modify('+7 days')->format('Y-m-d');
      $v = ['id' => 'inv' . base_convert((string) now_ms(), 10, 36) . random_int(100, 999), 'no' => str_pad((string) ($mx + 1), 4, '0', STR_PAD_LEFT), 'ck' => $ck,
        'c' => ['n' => $cn, 't' => 'w', 'a' => (string) ($pf['addr'] ?? ($acc['addr'] ?? '')), 'e' => preg_match('/\.pending@/i', $ie0 = (string) ($pf['email'] ?? ($acc['invEmail'] ?? ($acc['email'] ?? '')))) ? '' : $ie0, /* no e-mail yet: never mail the placeholder */ 'p' => (string) ($pf['phone'] ?? ($acc['phone'] ?? ''))],
        'd' => $d, 'du' => $du, 'terms' => 7, 'lang' => 'en', 'pt' => 'w', 'lines' => $lines, 'disc' => 0, 'tax' => 0, 'ship' => 0, 'note' => '', 'st' => !empty($o['paid']) ? 'paid' : 'sent',
        'ord' => [$no], 'wsno' => $no, 'created' => gmdate('c'), 'auto' => 1, 'dep' => !empty($o['dep']) && empty($o['paid']) ? 1 : 0, 'log' => [[gmdate('c'), 'Ստեղծվեց ավտոմատ՝ խանութի էջի պատվերից ' . $no]]];
      if (!empty($o['paid'])) { $tot = 0; foreach ($lines as $l) { $tot += $l['q'] * $l['pr']; } $v['paid'] = ['d' => $day($o['paidAt'] ?? '') ?: $d, 'm' => $PM[strtolower((string) ($o['pm'] ?? ''))] ?? (string) ($o['pm'] ?? ''), 'amt' => round($tot, 2)]; }
      $IV['list'][] = $v; $byOrd[$no] = count($IV['list']) - 1; $made[] = $cn . ' #' . $v['no']; $ch++; } }
  if ($ch) { $new = json_encode($IV, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); kv_hist($db, 'noa-inv2', $new); kv_put($db, 'noa-inv2', $new);
    if ($made) { try { push_admin_safe($db, '🧾 Նոր հաշիվ', implode(', ', $made)); } catch (Throwable $e) {} } }
  return $made;
}
// the store-page order behind an automatic invoice (wsno): its copy in noa-ws-orders|<email>, or null
function ws_inv_order($db, $invId) {
  $IV = json_decode((kv_get($db, 'noa-inv2') ?: ['v' => '{}'])['v'], true) ?: []; $no = '';
  foreach ((array) ($IV['list'] ?? []) as $v) { if (is_array($v) && (string) ($v['id'] ?? '') === (string) $invId) { $no = (string) ($v['wsno'] ?? ''); break; } } if ($no === '') { return null; }
  foreach ($db->query("SELECT k, v FROM nofa_kv WHERE k LIKE 'noa-ws-orders|%'")->fetchAll(PDO::FETCH_ASSOC) as $r) { if ($r['k'] === 'noa-ws-orders|demo') { continue; }
    foreach ((array) (json_decode($r['v'], true) ?: []) as $i => $o) { if (is_array($o) && (string) ($o['no'] ?? '') === $no) { return ['k' => $r['k'], 'i' => $i, 'o' => $o]; } } }
  return null;
}
// the store paid the INVOICE of a store-page order → the order itself is paid too (otherwise it stayed «waiting for payment» and could be paid a second time)
function ws_inv_paid($db, $invId, $paid, $m) {
  $w = ws_inv_order($db, $invId); if (!$w || !empty($w['o']['paid'])) { return false; }
  $L = json_decode((kv_get($db, $w['k']) ?: ['v' => '[]'])['v'], true) ?: []; $i = $w['i']; if (!is_array($L[$i] ?? null) || ($L[$i]['no'] ?? '') !== $w['o']['no']) { return false; }
  if ($paid) { $L[$i]['paid'] = true; $L[$i]['paidAt'] = gmdate('c'); unset($L[$i]['payDue'], $L[$i]['payProc']); } else { $L[$i]['payProc'] = true; } $L[$i]['pm'] = $m; $L[$i]['u'] = now_ms();
  kv_put($db, $w['k'], json_encode($L, JSON_UNESCAPED_UNICODE)); return true;
}
function stock_from_calls($db) {
  $C = json_decode((kv_get($db, 'noa-cost-v2') ?: ['v' => '{}'])['v'], true) ?: []; $PR = (array) ($C['prod'] ?? []);
  $D = json_decode((kv_get($db, '__stock_done') ?: ['v' => '{}'])['v'], true) ?: [];
  $SL = ['gata' => 0, 'khash' => 1, 'khinkali' => 4, 'pelmeni' => 5, 'blinchik' => 6, 'kufta' => 7, 'kiev' => 8, 'chcut' => 9, 'beefcut' => 10]; $n = 0;
  foreach ((array) ($C['calls'] ?? []) as $c) { if (!is_array($c)) { continue; } $id = (string) ($c['id'] ?? ''); if ($id === '' || (float) $id < 1795248000000 || (!empty($c['past']) && !(!empty($c['dn']) && (float) $id >= 1798720000000)) || !empty($c['book'])) { continue; } // past = history, except «already delivered today» (dn) saved from 2026-12-31 on: a real sale
    if (isset($D['call:' . $id])) { continue; } $it = []; $bad = 0; $unk = [];
    foreach ((array) ($c['lines'] ?? []) as $l) { $p = $PR[(int) ($l[0] ?? -1)] ?? null; $pid = is_array($p) ? (string) ($p['id'] ?? '') : ''; if (!isset($SL[$pid])) { continue; } $q = (float) ($l[2] ?? 0); if ($q <= 0) { continue; } $x = stock_item($SL[$pid], $q, su_call($l[1] ?? null)); if ($x === null) { $bad = 1; $unk[] = ['i' => $SL[$pid], 'need' => $q, 'have' => 0, 't' => (string) ($p['name'] ?? $pid) . '՝ ' . $q . ', միավորը նշված չէ (տուփ թե հատ)։']; } elseif ($x) { $it[] = $x; } }
    if ($bad) { stock_hold($db, 'call:' . $id, $it, $unk, true); continue; }
    if ($it && stock_out($db, 'call:' . $id, $it)) { $n++; stock_log($db, 'call:' . $id, $it); $D = json_decode((kv_get($db, '__stock_done') ?: ['v' => '{}'])['v'], true) ?: []; } }
  // every wholesale store with a real email gets its phone orders in its order history at once (not only when it opens its page)
  ws_hist_all($db);
  try { ws_inv_ensure($db); } catch (Throwable $e) {}
  return $n;
}
// website orders (retail paid orders, approved wholesale orders) → take their goods out. Orders that existed before this was switched on are only marked, never taken.
function stock_from_site($db) {
  $D = json_decode((kv_get($db, '__stock_done') ?: ['v' => '{}'])['v'], true) ?: []; $seed = !kv_get($db, '__stk_site_seed'); $todo = []; $back = []; $PW = json_decode((kv_get($db, '__paidweb') ?: ['v' => '{}'])['v'], true) ?: [];
  $ref = function ($pfx, $o) { $no = (string) ($o['no'] ?? ($o['id'] ?? '')); return $pfx . ($no !== '' ? preg_replace('/[^A-Za-z0-9\-_]/', '', $no) : substr(md5(json_encode($o)), 0, 12)); };
  $last = function ($r) use (&$D) { $k = 2; $l = $r; while (isset($D[$r . '~' . $k])) { $l = $r . '~' . $k; $k++; } return $l; }; $edit = [];
  $norm = function ($a) { $m = []; foreach ((array) $a as $x) { $i = (int) ($x[0] ?? -1); if ($i < 0) { continue; } $m[$i] = [($m[$i][0] ?? 0) + (float) ($x[1] ?? 0), ($m[$i][1] ?? 0) + (float) ($x[2] ?? 0)]; } ksort($m); return json_encode($m); };
  foreach ((array) json_decode((kv_get($db, 'noa-orders') ?: ['v' => '[]'])['v'], true) as $o) { if (!is_array($o) || empty($o['items'])) { continue; } $r = $ref('ro:', $o);
    /* retail pays by card only: a checkout that was opened but never paid is not a sale. It takes nothing; goods an older unpaid checkout took go back once (after a day) */
    $no0 = (string) ($o['no'] ?? ''); $unp = ($o['pay'] ?? '') === 'card' && empty($o['paid']) && empty($PW[$no0]); $rb = 'rob:' . substr($r, 3);
    if (isset($D[$r])) { if ($unp && is_array($D[$r]['a'] ?? null) && !isset($D[$rb]) && (int) ($D[$r]['t'] ?? 0) < time() - 86400) { $back[$rb] = array_map(function ($x) { return [$x[0], -$x[1], -$x[2]]; }, $D[$r]['a']); } if ($unp || !isset($D[$rb])) { continue; } $r = 'ro2:' . substr($r, 3); /* paid after its goods had gone back */ if (isset($D[$r])) { continue; } }
    elseif ($unp) { continue; }
    $it = []; foreach ((array) $o['items'] as $x) { $y = stock_item($x[0] ?? -1, $x[1] ?? 0, 'pack'); /* retail web orders are always whole packs */ if ($y) { $it[] = $y; } } $todo[$r] = $it; }
  $s = $db->query("SELECT k, v FROM nofa_kv WHERE k LIKE 'noa-ws-orders|%'"); foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $row) { if ($row['k'] === 'noa-ws-orders|demo') { continue; }
    foreach ((array) json_decode($row['v'], true) as $o) { if (is_array($o) && in_array((string) ($o['ap'] ?? ''), ['cancelled', 'rejected'], true) && empty($o['imported'])) { /* a cancelled or rejected store order gives its reserved goods back (once) — the latest take if the order was edited */ $r0 = $last($ref('wo:', $o)); $rb = 'wob:' . substr($r0, 3); if (isset($D[$r0]['a']) && is_array($D[$r0]['a']) && !isset($D[$rb])) { $back[$rb] = array_map(function ($x) { return [$x[0], -$x[1], -$x[2]]; }, $D[$r0]['a']); } continue; } if (!is_array($o) || ($o['ap'] ?? '') !== 'approved' || !empty($o['imported'])) { continue; } $r = $ref('wo:', $o); $un0 = ($o['pack'] ?? '') === 'pcs' ? 'pcs' : 'pack'; /* store quick order: «pcs» = loose pieces, otherwise packs */
      $it = []; foreach ((array) ($o['items'] ?? []) as $x) { $y = stock_item($x[0] ?? -1, $x[1] ?? 0, $un0); if ($y) { $it[] = $y; } }
      if (isset($D[$r])) { /* 2026-12-21: an approved order whose items were changed later: its old take goes back and the new items are taken (once per change) */ $rl = $last($r); $q0 = $D[$rl]['q'] ?? null; $rb = 'wob:' . substr($rl, 3);
        $k = strpos($rl, '~') !== false ? (int) substr($rl, strrpos($rl, '~') + 1) : 1;
        if (is_array($q0) && is_array($D[$rl]['a'] ?? null) && !isset($D[$rb]) && $norm($q0) !== $norm($it)) { $edit[] = [$rb, array_map(function ($x) { return [$x[0], -$x[1], -$x[2]]; }, $D[$rl]['a']), $r . '~' . ($k + 1), $it]; }
        elseif (is_array($q0) && isset($D[$rb]) && $it) { $todo[$r . '~' . ($k + 1)] = $it; } /* the new take was held (short) or the order came back after a cancel: try again */
        continue; }
      $todo[$r] = $it; } }
  if ($seed) { foreach ($todo as $r => $it) { $D[$r] = ['t' => time(), 'seed' => 1]; } kv_put($db, '__stock_done', json_encode($D)); kv_put($db, '__stk_site_seed', (string) time()); return 0; }
  $n = 0; foreach ($todo as $r => $it) { if ($it && stock_out($db, $r, $it)) { $n++; stock_log($db, $r, $it); } } foreach ($back as $r => $it) { if ($it && stock_out($db, $r, $it)) { $n++; stock_log($db, $r, $it); } }
  foreach ($edit as $e) { if (stock_out($db, $e[0], $e[1], true)) { $n++; stock_log($db, $e[0], $e[1]); } if ($e[3] && stock_out($db, $e[2], $e[3])) { $n++; stock_log($db, $e[2], $e[3]); } } return $n;
}
// invoices written by hand in Invoices (not made from an order, which already took its goods) → take their goods out.
// Only invoices created from 2026-12-05 on (older ones were already counted by hand); drafts wait; void or deleted → put back.
function stock_from_invoices($db) {
  $V = json_decode((kv_get($db, 'noa-inv2') ?: ['v' => '{}'])['v'], true) ?: []; $D = json_decode((kv_get($db, '__stock_done') ?: ['v' => '{}'])['v'], true) ?: [];
  $SL = ['gata' => 0, 'khash' => 1, 'khashbroth' => 2, 'khashset' => 3, 'khinkali' => 4, 'pelmeni' => 5, 'blinchik' => 6, 'kufta' => 7, 'kiev' => 8, 'chcut' => 9, 'beefcut' => 10]; $n = 0; $live = [];
  foreach ((array) ($V['list'] ?? []) as $v) { if (!is_array($v)) { continue; } $id = preg_replace('/[^A-Za-z0-9_\-]/', '', (string) ($v['id'] ?? '')); if ($id === '') { continue; }
    if (!empty($v['auto']) || !empty($v['ord']) || strcmp((string) ($v['created'] ?? ''), '2026-12-05') < 0) { continue; }
    $stt = (string) ($v['st'] ?? ''); if ($stt === 'draft') { continue; } $ref = 'inv:' . $id;
    if ($stt === 'void') { if (isset($D[$ref]) && !isset($D['invback:' . $id]) && is_array($D[$ref]['a'] ?? null)) { $back = array_map(function ($x) { return [$x[0], -$x[1], -$x[2]]; }, $D[$ref]['a']); if (stock_out($db, 'invback:' . $id, $back)) { $n++; stock_log($db, 'invback:' . $id, $back); } $D = json_decode((kv_get($db, '__stock_done') ?: ['v' => '{}'])['v'], true) ?: []; } continue; }
    $live[$ref] = 1; if (isset($D[$ref])) { continue; }
    $it = []; $bad = 0; $unk = []; foreach ((array) ($v['lines'] ?? []) as $l) { $pid = (string) ($l['pid'] ?? ''); if (!isset($SL[$pid])) { continue; } $q = (float) ($l['q'] ?? 0); if ($q <= 0) { continue; } $x = stock_item($SL[$pid], $q, su_invoice($l['u'] ?? null)); if ($x === null) { $bad = 1; $it[] = [$SL[$pid], 0, 0]; $unk[] = ['i' => $SL[$pid], 'need' => $q, 'have' => 0, 't' => 'Հաշիվ ' . (string) ($v['no'] ?? $id) . '. ' . (string) ($l['desc'] ?? $pid) . '՝ ' . $q . ', միավորը նշված չէ (տուփ թե հատ)։']; } elseif ($x) { $it[] = $x; } }
    if (!empty($bad)) { stock_hold($db, $ref, $it, $unk, true); $bad = 0; $unk = []; continue; }
    if ($it && stock_out($db, $ref, $it)) { $n++; stock_log($db, $ref, $it); $D = json_decode((kv_get($db, '__stock_done') ?: ['v' => '{}'])['v'], true) ?: []; } }
  foreach ($D as $ref => $o) { if (strpos($ref, 'inv:') !== 0 || isset($live[$ref])) { continue; } $id = substr($ref, 4); if (isset($D['invback:' . $id]) || !is_array($o['a'] ?? null)) { continue; }
    $still = false; foreach ((array) ($V['list'] ?? []) as $v) { if (is_array($v) && preg_replace('/[^A-Za-z0-9_\-]/', '', (string) ($v['id'] ?? '')) === $id) { $still = true; break; } } if ($still) { continue; }
    $back = array_map(function ($x) { return [$x[0], -$x[1], -$x[2]]; }, $o['a']); if (stock_out($db, 'invback:' . $id, $back)) { $n++; stock_log($db, 'invback:' . $id, $back); } $D = json_decode((kv_get($db, '__stock_done') ?: ['v' => '{}'])['v'], true) ?: []; }
  return $n;
}
function stock_log($db, $ref, $it) { $L = json_decode((kv_get($db, '__stock_log') ?: ['v' => '[]'])['v'], true) ?: []; $L[] = [gmdate('c'), $ref, $it]; kv_put($db, '__stock_log', json_encode(array_slice($L, -60), JSON_UNESCAPED_UNICODE)); }
// for the agents: is the warehouse moving with production and sales, and do the site and Chef Apri agree?
function stock_audit($db) {
  $S = json_decode((kv_get($db, 'noa-stock') ?: ['v' => 'null'])['v'], true); $L = json_decode((kv_get($db, 'noa-stock-pcs') ?: ['v' => 'null'])['v'], true);
  $W = json_decode((kv_get($db, '__apriw') ?: ['v' => '{}'])['v'], true) ?: []; $PT = stock_pend_tot($db); $UN = array_fill(0, 11, null);
  $names = (array) ($W['n'] ?? []); foreach ((array) ($W['u'] ?? []) as $id => $u) { $i = apri_idx($names[$id] ?? ''); if ($i >= 0) { $UN[$i] = ($UN[$i] ?? 0) + (float) $u; } }
  $mis = []; for ($i = 0; $i < 11; $i++) { if ($UN[$i] === null || !is_array($L)) { continue; } $exp = max(0, $UN[$i] - $PT[$i]); if (abs($exp - (float) ($L[$i] ?? 0)) >= 1) { $mis[] = ['slot' => $i, 'site_loose' => (float) ($L[$i] ?? 0), 'apri_un_minus_pending' => $exp]; } }
  $P = json_decode((kv_get($db, '__stock_pend') ?: ['v' => '{}'])['v'], true) ?: []; $old = 0; foreach ($P as $r) { if ((int) ($r['t'] ?? 0) < time() - 3600) { $old++; } }
  $lw = (int) ((kv_get($db, '__apriw_t') ?: ['v' => '0'])['v']);
  $IV = json_decode((kv_get($db, 'noa-inv2') ?: ['v' => '{}'])['v'], true) ?: []; $DN = json_decode((kv_get($db, '__stock_done') ?: ['v' => '{}'])['v'], true) ?: []; $ivMiss = [];
  foreach ((array) ($IV['list'] ?? []) as $v) { if (!is_array($v) || !empty($v['auto']) || !empty($v['ord']) || in_array((string) ($v['st'] ?? ''), ['draft', 'void'], true) || strcmp((string) ($v['created'] ?? ''), '2026-12-05') < 0) { continue; } $id = preg_replace('/[^A-Za-z0-9_\-]/', '', (string) ($v['id'] ?? '')); if (!isset($DN['inv:' . $id])) { $ivMiss[] = (string) ($v['no'] ?? $id); } }
  if ($ivMiss) { $mis[] = ['hand_invoices_not_taken_from_stock' => $ivMiss]; }
  return ['names' => pn_names(), 'packs' => $S, 'loose' => $L, 'apri_un' => $UN, 'pending_to_apri' => $PT, 'pending_orders' => count($P), 'held_orders' => stock_hold_get($db), 'khinkali_800_fix' => json_decode((kv_get($db, '__mig_khk800') ?: ['v' => 'null'])['v'], true), 'pending_older_1h' => $old, 'sql_stock_out_missing' => $old > 0, 'mismatch' => $mis, 'last_apri_sync_min_ago' => $lw ? round((time() - $lw) / 60) : null, 'sync_gap_before_feed_min' => $GLOBALS['__apri_before'] ?? null, 'recent_moves' => array_slice((array) json_decode((kv_get($db, '__stock_log') ?: ['v' => '[]'])['v'], true), -15), 'ok' => !$mis && !$old && !stock_hold_get($db) && $lw > time() - 3 * 3600];
}
// One-time repair (Armen 2026-12-15: «պահեստում թիվը 800 հատ է»): the 12-14 unit bug took ~2600 khinkali pieces off Chef Apri's count
// (its 'un' is floored at 0, so the deficit was hidden). Set Chef Apri's khinkali so the site shows exactly 800 loose pieces,
// with the same correction Chef Apri's «✎» uses (stockBase.necta8.adj via nofa_stock_out). Report in kv __mig_khk800.
function khk_set800($db, $tok) {
  $get = function () use ($tok) { $c = 0; $j = json_decode((string) apri_rpc('nofa_stock', ['p_token' => $tok], $c), true); foreach ((array) ($j['products'] ?? []) as $pr) { if (apri_idx($pr['name'] ?? '') === 4 && !empty($pr['id'])) { return [(string) $pr['id'], (float) ($pr['un'] ?? 0)]; } } return null; };
  $send = function ($ref, $id, $pcs) use ($tok) { $c = 0; $r = json_decode((string) apri_rpc('nofa_stock_out', ['p_token' => $tok, 'p_ref' => $ref, 'p_items' => [['id' => $id, 'pcs' => $pcs]]], $c), true); return $c >= 200 && $c < 300 && is_array($r) && !empty($r['ok']); };
  $g = $get(); if (!$g) { return ['err' => 'no_khinkali']; } [$id, $un0] = $g; $want = 800 + (float) (stock_pend_tot($db)[4] ?? 0); $rep = ['before_un' => $un0, 'want_un' => $want];
  $un = $un0; if ($un0 <= 0) { if (!$send('fix:khk800-a', $id, -10000)) { return $rep + ['err' => 'send_a']; } $g = $get(); $un = $g ? $g[1] : 0; $rep['raw_un'] = $un - 10000; if ($un <= 0) { return $rep + ['err' => 'still_0']; } }
  if (abs($un - $want) >= 0.5 && !$send('fix:khk800-b', $id, $un - $want)) { return $rep + ['err' => 'send_b']; }
  $g = $get(); $rep['after_un'] = $g ? $g[1] : null; $rep['ok'] = $g && abs($g[1] - $want) < 0.5; return $rep;
}
function apri_watch($db, $force = false) {
  $last = (int) ((kv_get($db, '__apriw_t') ?: ['v' => '0'])['v']); if (!$force && time() - $last < 15) { return ['skip' => 1, 'wait' => 15 - (time() - $last)]; } /* 40 → 15 s (Armen 2026-12-17: packing must show on both sites at once) */ kv_put($db, '__apriw_t', (string) time());
  $t = kv_get($db, '__apri_token'); if (!$t) { return ['err' => 'no_token']; }
  $P = json_decode((kv_get($db, '__apriw') ?: ['v' => '{}'])['v'], true) ?: []; $first = empty($P); $out = [];
  try { stock_from_calls($db); } catch (Throwable $e) {}
  try { stock_from_site($db); } catch (Throwable $e) {}
  try { stock_from_invoices($db); } catch (Throwable $e) {}
  try { stock_pend_flush($db); } catch (Throwable $e) {}
  try { stock_ppend_flush($db); } catch (Throwable $e) {}
  if (!kv_get($db, '__mig_khk800')) { try { $kr = khk_set800($db, $t['v']); kv_put($db, '__mig_khk800', json_encode($kr + ['at' => gmdate('c')], JSON_UNESCAPED_UNICODE)); if (!empty($kr['ok'])) { push_admin_safe($db, '✅ Խինկալի · պահեստը ուղղվեց', 'Չփաթեթավորված խինկալի՝ 800 հատ (Chef Apri-ում և կայքում)։'); } } catch (Throwable $e) { kv_put($db, '__mig_khk800', json_encode(['err' => $e->getMessage()])); } }
  // One-time (Armen 2026-12-17 14:59: «Հավի կոտլետի հատիկով 180 հատը սխալ է եղել, հեռացրու պահեստից»): take the 180 wrong loose chicken-cutlet
  // pieces out of Chef Apri's count (same correction as ✎, via nofa_stock_out); only if at least 180 are there. Report in kv __mig_chcut180.
  // Undo of __mig_chcut180 (Armen 2026-12-17 15:02: the 180 were BEEF cutlets entered as chicken; the work entry is switched to beef in Chef Apri,
  // which itself takes the 180 off chicken and adds them to beef — so the −180 correction must go back, once, only if it was applied).
  if (!kv_get($db, '__mig_chcut180b')) { $m1 = json_decode((kv_get($db, '__mig_chcut180') ?: ['v' => '{}'])['v'], true) ?: []; $rep = ['at' => gmdate('c')];
    if (!empty($m1['ok']) && !empty($m1['id'])) { $c1 = 0; apri_rpc('nofa_stock_out', ['p_token' => $t['v'], 'p_ref' => 'fix:chcut180-undo', 'p_items' => [['id' => $m1['id'], 'pcs' => -180]]], $c1); $rep['code'] = $c1; $rep['ok'] = $c1 < 400; } else { $rep['skip'] = 'not applied'; }
    if (($rep['code'] ?? 0) < 500) { kv_put($db, '__mig_chcut180b', json_encode($rep)); } }
  if (!kv_get($db, '__mig_chcut180')) { $rep = ['at' => gmdate('c')]; try { $c0 = 0; $j0 = json_decode((string) apri_rpc('nofa_stock', ['p_token' => $t['v']], $c0), true); $cid = ''; $cun = null;
      foreach ((array) ($j0['products'] ?? []) as $pr) { if (apri_idx($pr['name'] ?? '') === 9) { $cid = (string) ($pr['id'] ?? ''); $cun = (float) ($pr['un'] ?? 0); break; } }
      $rep['id'] = $cid; $rep['before_un'] = $cun;
      if ($cid !== '' && $cun !== null && $cun >= 180) { $c1 = 0; $r1 = json_decode((string) apri_rpc('nofa_stock_out', ['p_token' => $t['v'], 'p_ref' => 'fix:chcut180', 'p_items' => [['id' => $cid, 'pcs' => 180]]], $c1), true); $rep['code'] = $c1; $rep['ok'] = $c1 < 400;
        if ($rep['ok']) { push_admin_safe($db, '✅ Հավի կոտլետ · պահեստը ուղղվեց', 'Չփաթեթավորված 180 հատը հանվեց (Chef Apri-ում և կայքում)։'); } }
      else { $rep['skip'] = 'un<180'; }
    } catch (Throwable $e) { $rep['err'] = $e->getMessage(); } if (empty($rep['err']) && ($rep['code'] ?? 0) < 500) { kv_put($db, '__mig_chcut180', json_encode($rep, JSON_UNESCAPED_UNICODE)); } }
  $code = 0; $r = apri_rpc('nofa_stock', ['p_token' => $t['v']], $code); $sk = json_decode((string) $r, true);
  if (is_array($sk) && isset($sk['products'])) { $mk = []; $pkd = []; $un = []; $nmm = [];
    foreach ((array) $sk['products'] as $pr) { $id = (string) ($pr['id'] ?? ''); if ($id === '') { continue; } $nm = (string) ($pr['name'] ?? $id); $m = (float) ($pr['made'] ?? 0); $pp = (float) ($pr['packedPcs'] ?? 0); $u = (float) ($pr['un'] ?? 0);
      if (!$first && isset($P['m'][$id])) { $dm = $m - (float) $P['m'][$id]; $dp = $pp - (float) ($P['p'][$id] ?? $pp);
        if ($dm >= 1) { $out[] = ['👨‍🍳 Chef Apri · արտադրություն', '+' . (int) $dm . ' ' . $nm . ' հաստատվեց · պահեստում հիմա՝ ' . (int) $u . ' հատ', 'Admin.dc.html#stock']; }
        elseif ($dm <= -1) { $out[] = ['⚠️ Chef Apri · արտադրություն', $nm . '՝ ' . (int) $dm . ' հատ (ուղղում կամ մերժում) · պահեստում՝ ' . (int) $u, 'Admin.dc.html#stock']; }
        if ($dp >= 1) { $out[] = ['📦 Chef Apri · փաթեթավորում', $nm . '՝ +' . (int) $dp . ' հատ փաթեթավորվեց · չփաթեթավորված մնաց՝ ' . (int) $u, 'Admin.dc.html#stock']; } }
      $mk[$id] = $m; $pkd[$id] = $pp; $un[$id] = $u; $nmm[$id] = $nm; }
    $P['m'] = $mk; $P['p'] = $pkd; $P['u'] = $un; $P['n'] = $nmm ?? [];
    // warehouse: packing done in Chef Apri moves pieces into boxes here on the server (once per lot, no admin page needed),
    // then unpacked pieces are Chef Apri's own count
    try { apri_lots_apply($db, (array) ($sk['lots'] ?? [])); } catch (Throwable $e) {}
    try { apri_loose_set($db, (array) $sk['products']); } catch (Throwable $e) {} }
  $c2 = 0; $since = (string) ($P['ds'] ?? gmdate('c', time() - 3600)); $r2 = apri_rpc('nofa_delivery_status', ['p_token' => $t['v'], 'p_since' => $since], $c2); $ds = json_decode((string) $r2, true);
  if (is_array($ds)) { $seen = (array) ($P['dn'] ?? []); $mx = $since;
    foreach ($ds as $d) { $id = (string) ($d['id'] ?? ''); $st = (string) ($d['status'] ?? ''); $u0 = (string) ($d['updated_at'] ?? ''); if ($u0 > $mx) { $mx = $u0; } if ($id === '' || ($seen[$id] ?? '') === $st) { continue; } $seen[$id] = $st;
      if ($first) { continue; } $rs = (array) ($d['result'] ?? []);
      if (in_array($st, ['done', 'delivered'], true)) { $out[] = ['🚚 Առաքված · ' . $id, 'Ստացավ՝ ' . mb_substr((string) ($rs['signer'] ?? '—'), 0, 40) . (!empty($d['has_photo']) ? ' · 📷' : '') . (!empty($d['has_sig']) ? ' · ✍️' : ''), 'Admin.dc.html']; }
      elseif (in_array($st, ['failed', 'skipped', 'problem'], true)) { $out[] = ['⚠️ Առաքումը չկայացավ · ' . $id, mb_substr((string) ($rs['note'] ?? ($rs['reason'] ?? $st)), 0, 120), 'Admin.dc.html']; } }
    if (count($seen) > 400) { $seen = array_slice($seen, -400, null, true); } $P['dn'] = $seen; $P['ds'] = $mx; }
  try { apri_enroute($db, $t['v'], $P, $out); } catch (Throwable $e) {}
  kv_put($db, '__apriw', json_encode($P, JSON_UNESCAPED_UNICODE));
  foreach (array_slice($out, 0, 8) as $x) { push_admin($db, $x[0], $x[1], $x[2]); }
  return ['n' => count($out), 'first' => $first];
}
// «Ճանապարհին» from the driver (Armen 2026-12-16): the first time the driver opens navigation to a stop in Chef Apri,
// the stop gets enroute_at. Here: remember it (noa-onway, read by the admin and the phone-order import), move the store
// order to «Ճանապարհին» with a notification on the store's page, and tell the admin. The SMS goes from sms_tick.
function apri_enroute($db, $tk, &$P, &$out) {
  $c = 0; $since = (string) ($P['es'] ?? gmdate('c', time() - 2 * 86400));
  $rows = json_decode((string) apri_rpc('nofa_enroute', ['p_token' => $tk, 'p_since' => $since], $c), true);
  if (!is_array($rows) || !$rows) { return 0; }
  $ON = json_decode((kv_get($db, 'noa-onway') ?: ['v' => '{}'])['v'], true) ?: []; $new = []; $sv = 0; $mx = $since;
  foreach ($rows as $r) { if (!is_array($r)) { continue; } $id = (string) ($r['id'] ?? ''); $at = (string) ($r['enroute_at'] ?? ''); if ($at > $mx) { $mx = $at; }
    if ($id === '' || isset($ON[$id])) { continue; } $ON[$id] = $at !== '' ? $at : gmdate('c'); $sv = 1;
    if ((string) ($r['status'] ?? 'assigned') !== 'assigned') { continue; } /* already delivered (or failed): a late «on the way» would reach the store after the goods (Voskevaz 2026-12-16) */ $new[$id] = $r; }
  $P['es'] = $mx; if (!$sv) { return 0; }
  if (count($ON) > 400) { $ON = array_slice($ON, -400, null, true); }
  kv_put($db, 'noa-onway', json_encode($ON)); if (!$new) { return 0; }
  $N = json_decode((kv_get($db, 'noa-notify') ?: ['v' => '[]'])['v'], true) ?: []; $nN = 0;
  $s = $db->query("SELECT k, v FROM nofa_kv WHERE k LIKE 'noa-ws-orders|%'");
  foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $row) { if ($row['k'] === 'noa-ws-orders|demo') { continue; } $L = json_decode($row['v'], true); if (!is_array($L)) { continue; } $ch = false;
    foreach ($L as $i => $o) { if (!is_array($o)) { continue; } $no = preg_replace('/^NOA-/', 'NofA-', (string) ($o['no'] ?? '')); if (!isset($new[$no])) { continue; }
      if ((int) ($o['st'] ?? 0) >= 1 || in_array((string) ($o['ap'] ?? ''), ['cancelled', 'rejected'], true)) { continue; }
      $L[$i]['st'] = 1; $L[$i]['roadAt'] = $ON[$no]; $ch = true; $nN++;
      $N[] = ['id' => 'n' . base_convert((string) now_ms(), 10, 36) . bin2hex(random_bytes(2)), 'to' => 'biz:' . substr($row['k'], 14), 'kind' => 'road', 'title' => '🚚 Ձեր պատվերը ճանապարհին է',
        'body' => $no . ' · վարորդը դուրս եկավ դեպի ձեզ։', 'url' => 'PartnerAccount.dc.html', 'at' => gmdate('c')]; }
    if ($ch) { kv_put($db, $row['k'], json_encode($L, JSON_UNESCAPED_UNICODE)); } }
  if ($nN) { if (count($N) > 150) { $N = array_slice($N, -150); } kv_put($db, 'noa-notify', json_encode($N, JSON_UNESCAPED_UNICODE)); try { apns_from_notify($db); } catch (Throwable $e) {} }
  foreach ($new as $id => $r) { $out[] = ['🚚 Ճանապարհին · ' . $id, 'Վարորդը սեղմեց հասցեն և դուրս եկավ դեպի հաճախորդ։', 'Admin.dc.html']; }
  return count($new);
}
function cinvite_do($db, $b, $https) {
    $in = is_array($b['acc'] ?? null) ? $b['acc'] : []; $em = strtolower(trim((string) ($in['email'] ?? '')));
    if (!filter_var($em, FILTER_VALIDATE_EMAIL)) { return ['ok' => false, 'err' => 'email', '_code' => 400]; }
    $ty = ($in['type'] ?? '') === 'biz' ? 'biz' : 'retail'; if ($ty === 'biz' && trim((string) ($in['biz'] ?? '')) === '') { return ['ok' => false, 'err' => 'biz', '_code' => 400]; }
    $A = json_decode((kv_get($db, 'noa-accounts') ?: ['v' => '{}'])['v'], true) ?: []; $key = $em . '|' . $ty; $rec = isset($A[$key]) && is_array($A[$key]) ? $A[$key] : [];
    $impName0 = trim((string) ($b['importName'] ?? '')); $nrm0 = function ($x) { return preg_replace('/[^a-z0-9]/', '', mb_strtolower((string) $x)); };
    if ($ty === 'biz' && empty($b['noEmail'])) { foreach ($A as $k0 => $r0) { if (!is_array($r0) || empty($r0['noEmail']) || $k0 === $key) { continue; } if (($impName0 !== '' && $nrm0($r0['importedFrom'] ?? '') === $nrm0($impName0)) || $nrm0($r0['biz'] ?? '') === $nrm0($in['biz'] ?? '')) { $old = (string) ($r0['email'] ?? '');
        $rec = array_merge($r0, $rec); unset($rec['noEmail'], $rec['invitedAt']); $rec['email'] = $em; unset($A[$k0]);
        $oo = json_decode((kv_get($db, 'noa-ws-orders|' . $old) ?: ['v' => '[]'])['v'], true) ?: []; $nn = json_decode((kv_get($db, 'noa-ws-orders|' . $em) ?: ['v' => '[]'])['v'], true) ?: []; $hv = []; foreach ($nn as $o1) { if (is_array($o1)) { $hv[(string) ($o1['no'] ?? '')] = 1; } } foreach ($oo as $o1) { if (is_array($o1) && empty($hv[(string) ($o1['no'] ?? '')])) { $nn[] = $o1; } }
        if ($nn) { kv_put($db, 'noa-ws-orders|' . $em, json_encode($nn, JSON_UNESCAPED_UNICODE)); } kv_put($db, 'noa-ws-orders|' . $old, '[]');
        $cv0 = json_decode((kv_get($db, 'noa-cost-v2') ?: ['v' => '{}'])['v'], true) ?: []; $ch0 = false; foreach ((array) ($cv0['cprof'] ?? []) as $ck0 => $q0) { if (is_array($q0) && ($q0['em'] ?? '') === $old) { $cv0['cprof'][$ck0]['em'] = $em; $ch0 = true; } } if ($ch0) { kv_put($db, 'noa-cost-v2', json_encode($cv0, JSON_UNESCAPED_UNICODE)); }
        $rec['movedFrom'] = $old; $GN = json_decode((kv_get($db, '__acc_gone') ?: ['v' => '[]'])['v'], true) ?: []; $GN[] = $k0; kv_put($db, '__acc_gone', json_encode(array_values(array_unique($GN)))); break; } } }
    if (!empty($b['noEmail'])) { $rec['noEmail'] = 1; }
    foreach (['first', 'last', 'contact', 'role', 'phone', 'biz', 'bizType', 'addr', 'city', 'zip', 'permit', 'ein', 'note'] as $f) { if (array_key_exists($f, $in) && trim((string) $in[$f]) !== '') { $rec[$f] = mb_substr(trim((string) $in[$f]), 0, 200); } }
    /* one store, several branches (Armen 2026-12-20, Aroma): the Stores page adds a branch to an existing store account instead of making a second account */
    if ($ty === 'biz' && is_array($b['addLoc'] ?? null)) { $L0 = is_array($rec['locs'] ?? null) ? $rec['locs'] : []; $full = function ($r) { return implode(', ', array_filter([trim((string) ($r['addr'] ?? '')), trim((string) ($r['city'] ?? '')), trim('CA ' . (string) ($r['zip'] ?? ''))], function ($z) { return $z !== '' && $z !== 'CA'; })); };
      if (!$L0 && (!empty($rec['addr']) || !empty($rec['biz']))) { $L0[] = ['name' => (string) ($rec['locName'] ?? (($rec['biz'] ?? '') . (!empty($rec['city']) ? ' – ' . $rec['city'] : ''))), 'addr' => $full($rec), 'hours' => '']; }
      $nl = ['name' => mb_substr(trim((string) ($b['addLoc']['name'] ?? '')), 0, 120), 'addr' => mb_substr(trim((string) ($b['addLoc']['addr'] ?? '')), 0, 200), 'hours' => mb_substr(trim((string) ($b['addLoc']['hours'] ?? '')), 0, 60)];
      $dup = false; foreach ($L0 as $x0) { if (is_array($x0) && strtolower(preg_replace('/\W+/', '', (string) ($x0['addr'] ?? ''))) === strtolower(preg_replace('/\W+/', '', $nl['addr']))) { $dup = true; } }
      if ($nl['addr'] !== '' && !$dup) { $L0[] = $nl; } $rec['locs'] = array_values($L0); $rec['branches'] = count($rec['locs']); }
    $rec['type'] = $ty; $rec['email'] = $em; if (empty($rec['tok'])) { $rec['tok'] = bin2hex(random_bytes(16)); }
    if (empty($rec['status']) || $rec['status'] === 'pending') { $rec['status'] = 'approved'; $rec['decidedAt'] = gmdate('c'); }
    if (empty($rec['createdAt'])) { $rec['createdAt'] = gmdate('c'); $rec['via'] = 'admin'; $rec['byAdmin'] = 1; if ($ty === 'biz' && empty($rec['pid'])) { $usedP = []; foreach ($A as $x0) { if (is_array($x0) && !empty($x0['pid'])) { $usedP[(string) $x0['pid']] = 1; } } for ($pi0 = 0; $pi0 < 50; $pi0++) { $rec['pid'] = 'W-' . random_int(1100, 1899); if (empty($usedP[$rec['pid']])) { break; } } if (!empty($usedP[$rec['pid']])) { $rec['pid'] = 'W-' . random_int(1900, 9999); } } }
    $has = (bool) kv_get($db, '__cpw|' . $em); $link = ''; $sent = false; $merr = '';
    if (!$has && empty($b['noEmail'])) { $t = bin2hex(random_bytes(20)); kv_put($db, '__pwr|' . $t, json_encode(['em' => $em, 't' => now_ms(), 'inv' => 1]));
      $host = ($https ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'nectarofarmenia.com'); $base = $host . rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/api/api.php')), '/'); $link = $base . '/Account.dc.html?reset=' . $t . '&inv=' . $ty . '&lang=' . ((($b['lang'] ?? 'hy') === 'en') ? 'en' : 'hy');
      $rec['invitedAt'] = gmdate('c');
      if (!empty($b['send'])) { $m = mail_cfg($db); if (!empty($m['user']) && !empty($m['pass'])) { $hy = (($b['lang'] ?? 'hy') === 'hy'); $who = $ty === 'biz' ? (string) ($rec['biz'] ?? '') : trim(($rec['first'] ?? '') . ' ' . ($rec['last'] ?? ''));
        $btn = '<p style="margin:22px 0 0"><a href="' . mail_esc($link) . '" style="display:inline-block;background:#EBA93A;color:#133B30;padding:14px 30px;border-radius:999px;text-decoration:none;font-weight:700;font-size:16px;border-bottom:3px solid #C98A1E">' . ($hy ? 'Ընտրել գաղտնաբառ և մուտք գործել →' : 'Choose a password and sign in →') . '</a></p>';
        $inner = $hy ? '<p style="margin:0 0 12px;font-size:16px">Բարև' . ($who !== '' ? ' ' . mail_esc($who) : '') . ',</p><p style="margin:0 0 14px"><b>Nectar of Armenia</b>-ն ձեզ համար ստեղծել է ' . ($ty === 'biz' ? 'մեծածախ գործընկերոջ' : 'անձնական') . ' էջ։ Այնտեղ կտեսնեք ձեր բոլոր գնումները, հաշիվները և փաստաթղթերը, կարող եք նաև պատվիրել։</p><p style="margin:0">Սեղմեք կոճակը, ընտրեք ձեր գաղտնաբառը, և էջը կդառնա ձերը։ Հղումը գործում է 14 օր։</p>' . $btn . '<p style="font-size:12.5px;color:#7A817C;margin:18px 0 0">Հարցերի դեպքում զանգահարեք +1 (515) 588-5555։</p>'
          : '<p style="margin:0 0 12px;font-size:16px">Hello' . ($who !== '' ? ' ' . mail_esc($who) : '') . ',</p><p style="margin:0 0 14px"><b>Nectar of Armenia</b> has created a ' . ($ty === 'biz' ? 'wholesale partner' : 'personal') . ' account for you. There you can see all your purchases, invoices and documents, and place orders.</p><p style="margin:0">Press the button, choose your password and the account is yours. The link works for 14 days.</p>' . $btn . '<p style="font-size:12.5px;color:#7A817C;margin:18px 0 0">Questions? Call +1 (515) 588-5555.</p>';
        $sent = smtp_send($m, $em, $hy ? 'Ձեր էջը Nectar of Armenia-ում պատրաստ է' : 'Your Nectar of Armenia account is ready', mail_tpl($hy ? 'Բարի գալուստ 🌿' : 'Welcome 🌿', $inner, $hy ? 'hy' : 'en'), $merr); if (!$sent) { usleep(1500000); $merr = ''; $sent = smtp_send($m, $em, $hy ? 'Ձեր էջը Nectar of Armenia-ում պատրաստ է' : 'Your Nectar of Armenia account is ready', mail_tpl($hy ? 'Բարի գալուստ 🌿' : 'Welcome 🌿', $inner, $hy ? 'hy' : 'en'), $merr); } if ($sent) { $rec['invSentAt'] = gmdate('c'); } } else { $merr = 'nomail'; } } }
    $imp = 0; $impName = trim((string) ($b['importName'] ?? ''));
    if ($ty === 'biz' && $impName !== '') { $imp = ws_hist_import($db, $em, [$impName], $rec); $rec['importedFrom'] = $impName; }
    $A[$key] = $rec; kv_put($db, 'noa-accounts', json_encode($A, JSON_UNESCAPED_UNICODE));
    return ['ok' => true, 'key' => $key, 'acct' => $rec, 'imported' => $imp, 'has' => $has, 'link' => $link, 'sent' => $sent, 'merr' => $sent ? '' : (string) $merr];
}
// accounts sent by an admin browser replace the server copy; keep accounts the server created meanwhile (invites, store imports) and never bring back moved ones
// Invoices never disappear by a stale or empty save: an invoice leaves the list only when the admin page deletes it on purpose (its id goes into "del"); numbering (seq) never goes back.
function inv_keep($db, $v) {
  $N = json_decode($v, true); if (!is_array($N)) { return $v; } $O = json_decode((kv_get($db, 'noa-inv2') ?: ['v' => '{}'])['v'], true) ?: [];
  $NL = array_values(array_filter((array) ($N['list'] ?? []), 'is_array')); $OL = array_values(array_filter((array) ($O['list'] ?? []), 'is_array'));
  $del = array_values(array_unique(array_map('strval', array_merge((array) ($O['del'] ?? []), (array) ($N['del'] ?? []))))); if (count($del) > 1000) { $del = array_slice($del, -1000); } $D = array_flip($del);
  $have = []; foreach ($NL as $x) { if (isset($x['id'])) { $have[(string) $x['id']] = 1; } } $back = 0;
  foreach ($OL as $x) { $id = (string) ($x['id'] ?? ''); if ($id === '' || isset($have[$id]) || isset($D[$id])) { continue; } $NL[] = $x; $have[$id] = 1; $back++; }
  $NL = array_values(array_filter($NL, function ($x) use ($D) { return !isset($D[(string) ($x['id'] ?? '')]); }));
  $seq = (array) ($O['seq'] ?? []); foreach ((array) ($N['seq'] ?? []) as $sk => $sv) { $seq[$sk] = max((int) ($seq[$sk] ?? 0), (int) $sv); }
  $M = $N; $M['list'] = $NL; if ($seq) { $M['seq'] = $seq; } if ($del) { $M['del'] = $del; }
  if ($back) { try { push_admin_safe($db, '🛡 Հաշիվների ցուցակը պաշտպանվեց', $back . ' հաշիվ չջնջվեց (հին կամ դատարկ պահպանում)'); } catch (Throwable $e) {} }
  $out = json_encode($M, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); return $out === false ? $v : $out;
}
function push_admin_safe($db, $t, $b) { if (function_exists('push_admin')) { push_admin($db, $t, $b); } }
// Every change of the important admin data keeps the previous version (last 300 per key, nofa_backup), so nothing is lost when another device saves.
function kv_hist($db, $k, $newV) {
  if (!preg_match('/^noa-(inv2|cost-v2|accounts|stock|stock-pcs|stock-full|orders|prod|drivers|paycfg|ws-orders\|.*)$/', $k)) { return; }
  $old = kv_get($db, $k); if (!$old || $old['v'] === $newV) { return; }
  try { $db->prepare('INSERT INTO nofa_backup (k, v, t) VALUES (?, ?, ?)')->execute([$k, $old['v'], now_ms()]);
    $s = $db->prepare('SELECT id FROM nofa_backup WHERE k = ? ORDER BY id DESC LIMIT 1 OFFSET 300'); $s->execute([$k]); $cut = $s->fetchColumn(); if ($cut) { $db->prepare('DELETE FROM nofa_backup WHERE k = ? AND id <= ?')->execute([$k, $cut]); } } catch (Throwable $e) {}
}
function acc_merge($db, $v) {
  $IN = json_decode($v, true); if (!is_array($IN)) { return $v; } $CUR = json_decode((kv_get($db, 'noa-accounts') ?: ['v' => '{}'])['v'], true) ?: [];
  $GONE = json_decode((kv_get($db, '__acc_gone') ?: ['v' => '[]'])['v'], true) ?: []; $ch = false;
  foreach ($CUR as $k => $r) { if (isset($IN[$k]) || !is_array($r)) { continue; } $t = max(strtotime((string) ($r['createdAt'] ?? '')) ?: 0, strtotime((string) ($r['invitedAt'] ?? '')) ?: 0, strtotime((string) ($r['decidedAt'] ?? '')) ?: 0); if (!empty($r['byAdmin']) || !empty($r['importedFrom']) || $t > time() - 30 * 86400) { $IN[$k] = $r; $ch = true; } }
  foreach ($CUR as $k => $r) { if (!is_array($r) || !isset($IN[$k]) || !is_array($IN[$k])) { continue; } foreach (['addr', 'city', 'state', 'zip', 'phone'] as $f9) { if (!empty($r[$f9]) && empty($IN[$k][$f9])) { $IN[$k][$f9] = $r[$f9]; $ch = true; } } }
  // invoice email: the newer edit wins (the customer may change it in their account while the admin's copy is older)
  foreach ($CUR as $k => $r) { if (!is_array($r) || !isset($IN[$k]) || !is_array($IN[$k]) || !array_key_exists('invEmail', $r)) { continue; } if ((string) ($r['invEmail'] ?? '') !== (string) ($IN[$k]['invEmail'] ?? '') && (float) ($r['invEmailT'] ?? 0) > (float) ($IN[$k]['invEmailT'] ?? 0)) { $IN[$k]['invEmail'] = $r['invEmail']; $IN[$k]['invEmailT'] = $r['invEmailT']; $ch = true; } }
  foreach ($GONE as $g) { if (isset($IN[$g])) { unset($IN[$g]); $ch = true; } }
  return $ch ? json_encode($IN, JSON_UNESCAPED_UNICODE) : $v;
}
// Customer account verification (email + type + token), used by account linking.
function cust_rec($db, $em, $type, $tok) {
  $em = strtolower(trim((string) $em)); $type = $type === 'biz' ? 'biz' : 'retail'; $tok = (string) $tok;
  if ($em === '' || strlen($tok) < 16) { return null; }
  $A = json_decode((kv_get($db, 'noa-accounts') ?: ['v' => '{}'])['v'], true) ?: [];
  foreach ($A as $key => $rec) { $kt = substr((string) $key, -4) === '|biz' ? 'biz' : ((isset($rec['type']) && $rec['type'] === 'biz') ? 'biz' : 'retail'); if (is_array($rec) && strtolower($rec['email'] ?? '') === $em && $kt === $type && isset($rec['tok']) && hash_equals((string) $rec['tok'], $tok)) { return [$em . '|' . $type, $rec]; } }
  if ($type === 'biz') { $mt = mem_by_tok($db, $tok); if ($mt && $mt[0] === $em) { foreach ($A as $key => $rec) { if (is_array($rec) && strtolower($rec['email'] ?? '') === $em && (substr((string) $key, -4) === '|biz' || ($rec['type'] ?? '') === 'biz')) { $rec['tok'] = $tok; $rec['mem'] = mem_info($mt[1]); return [$em . '|biz', $rec]; } } } } // a team member acting in the owner's store
  return null;
}
// store orders sent by the customer go straight into the server copy (same rules as the admin page's wsMergeIn),
// so a new order, an accepted proposal, a cancel or a Zelle/ACH "sent" works without the admin page being open
function ws_merge_in($cur, $inc, $perm = null) { // $perm: a team member's {o, p}; null = the owner
  $L = is_array($cur) ? array_values($cur) : []; $idx = []; $by = function ($x) { return (string) (is_array($x) ? ($x['no'] ?? ($x['id'] ?? json_encode($x))) : json_encode($x)); };
  foreach ($L as $i => $x) { $idx[$by($x)] = $i; } $ch = 0; $now = gmdate('Y-m-d\TH:i:s\Z');
  foreach ((array) $inc as $x) { if (!is_array($x) || !empty($x['imported'])) { continue; } $k = $by($x);
    if (!isset($idx[$k])) { if ($perm && empty($perm['o'])) { continue; } $n = $x; if ($perm && empty($perm['p'])) { $n['await'] = true; $n['st'] = 3; foreach (['ap', 'auto', 'decidedAt', 'payDue', 'payProc', 'zelleAt', 'zelleFrom', 'rush'] as $f) { unset($n[$f]); } $n['pm'] = 'Invoice'; } /* no pay right: the order waits for the owner/manager */ foreach (['paid', 'chargedAt', 'deliveredAt', 'doneAt', 'roadAt', 'paidAt', 'paidBy'] as $f) { unset($n[$f]); } if ((int) ($n['st'] ?? 0) !== 3) { $n['st'] = 0; } $n['viaSrv'] = 1; $idx[$k] = count($L); $L[] = $n; $ch++; continue; }
    $o = is_array($L[$idx[$k]]) ? $L[$idx[$k]] : []; $lu = (float) ($o['u'] ?? 0); $iu = (float) ($x['u'] ?? 0); if ($iu <= $lu) { continue; } $p = []; $st0 = (int) ($o['st'] ?? 0); $oap = (string) ($o['ap'] ?? '');
    $canO = !$perm || !empty($perm['o']) || !empty($perm['p']); $canP = !$perm || !empty($perm['p']);
    if ($canO && ($x['ap'] ?? '') === 'cancelled' && $oap !== 'cancelled' && $oap !== 'rejected' && empty($o['paid']) && ($st0 === 0 || $st0 === 3)) { $p['ap'] = 'cancelled'; $p['payDue'] = false; $p['cancelledAt'] = (string) ($x['cancelledAt'] ?? $now); $p['cancelledBy'] = mb_substr((string) ($x['cancelledBy'] ?? 'store'), 0, 80); }
    elseif ($canO && ($x['ap'] ?? '') === 'approved' && $oap === 'proposed') { $p['ap'] = 'approved'; $p['date'] = $o['pd'] ?? ($x['date'] ?? ''); $p['acceptedAt'] = (string) ($x['acceptedAt'] ?? $now); }
    elseif ($canP && !empty($o['await']) && array_key_exists('await', $x) && $x['await'] === false) { $p['await'] = false; $p['st'] = 0; $p['ap'] = 'pending'; foreach (['pm', 'reqDate'] as $f) { if (isset($x[$f])) { $p[$f] = $x[$f]; } } }
    if ($canP && empty($o['paid']) && $oap !== 'cancelled' && ($p['ap'] ?? '') !== 'cancelled' && !empty($x['payProc']) && empty($o['payProc']) && in_array($x['pm'] ?? '', ['Zelle', 'ACH'], true)) { $p['payProc'] = true; $p['pm'] = $x['pm']; if (!empty($x['zelleAt'])) { $p['zelleAt'] = $x['zelleAt']; } if (isset($x['zelleFrom'])) { $p['zelleFrom'] = mb_substr((string) $x['zelleFrom'], 0, 120); } }
    if ($p) { $p['u'] = $iu; $L[$idx[$k]] = array_merge($o, $p); $ch++; } }
  return [$L, $ch];
}
function ws_submit_apply($db, $em, $tok, $k, $v) {
  $me = cust_rec($db, $em, 'biz', $tok); if ($k !== 'noa-ws-orders|' . $em || !$me) { return; } $perm = !empty($me[1]['mem']) ? $me[1]['mem'] : null;
  $inc = is_string($v) ? json_decode($v, true) : $v; if (!is_array($inc)) { return; }
  $cur = json_decode((kv_get($db, $k) ?: ['v' => '[]'])['v'], true) ?: []; list($L, $ch) = ws_merge_in($cur, $inc, $perm);
  if ($ch) { kv_put($db, $k, json_encode($L, JSON_UNESCAPED_UNICODE)); try { stock_from_site($db); } catch (Throwable $e) {} }
}
function ws_put_keep($db, $k, $v) {
  $IN = json_decode($v, true); if (!is_array($IN)) { return $v; } $CUR = json_decode((kv_get($db, $k) ?: ['v' => '[]'])['v'], true) ?: []; $have = [];
  foreach ($IN as $x) { if (is_array($x)) { $have[(string) ($x['no'] ?? '')] = 1; } } $add = 0;
  foreach ($CUR as $x) { if (is_array($x) && !empty($x['viaSrv']) && empty($have[(string) ($x['no'] ?? '')]) && strtotime((string) ($x['at'] ?? '')) > time() - 30 * 86400) { $IN[] = $x; $add++; } }
  return $add ? json_encode($IN, JSON_UNESCAPED_UNICODE) : $v;
}
// ---- store team members (Armen 2026-12-09): the owner invites people, they join with their own password and act inside the owner's store page within their role ----
// roles: 1 manager (order + pay), 2 receiver (deliveries only), 3 orderer (orders go to the owner/manager for approval); the owner can switch order (o) / pay (p) per person
function team_raw($db, $owner) { $L = json_decode((kv_get($db, 'noa-team|' . strtolower($owner)) ?: ['v' => '[]'])['v'], true); return is_array($L) ? array_values(array_filter($L, 'is_array')) : []; }
function team_save($db, $owner, $L) { kv_put($db, 'noa-team|' . strtolower($owner), json_encode(array_values($L), JSON_UNESCAPED_UNICODE)); }
function team_perm($m) { $d = [1 => ['o' => true, 'p' => true], 2 => ['o' => false, 'p' => false], 3 => ['o' => true, 'p' => false]][(int) ($m['r'] ?? 3)] ?? ['o' => true, 'p' => false]; if (isset($m['o'])) { $d['o'] = (bool) $m['o']; } if (isset($m['p'])) { $d['p'] = (bool) $m['p']; } if ($d['p']) { $d['o'] = true; } return $d; }
// the list as the store page uses it: [name, email, role, note, {o,p}, inviteToken, state]; members never see invite tokens
function team_client($db, $owner, $forMember) { $out = []; foreach (team_raw($db, $owner) as $m) { if (($m['st'] ?? '') === 'removed') { continue; } $pm = team_perm($m); $out[] = [(string) ($m['n'] ?? ''), (string) ($m['e'] ?? ''), (int) ($m['r'] ?? 3), ($m['st'] ?? '') === 'active' ? '' : 'P', $pm, $forMember ? '' : (string) ($m['it'] ?? ''), (string) ($m['st'] ?? 'invited')]; } return $out; }
function team_drop_login($db, $e) { $r = kv_get($db, '__mpw|' . $e); if ($r) { $v = json_decode($r['v'], true) ?: []; if (!empty($v['tok'])) { $db->prepare('DELETE FROM nofa_kv WHERE k = ?')->execute(['__mtok|' . $v['tok']]); } $db->prepare('DELETE FROM nofa_kv WHERE k = ?')->execute(['__mpw|' . $e]); } }
// a member's token -> [owner email, member record] while the member is still active in the owner's team
function mem_by_tok($db, $tok) { $tok = preg_replace('/[^a-f0-9]/', '', (string) $tok); if (strlen($tok) < 32) { return null; } $r = kv_get($db, '__mtok|' . $tok); if (!$r) { return null; } $v = json_decode($r['v'], true) ?: []; $ow = strtolower((string) ($v['owner'] ?? '')); $e = strtolower((string) ($v['e'] ?? '')); if ($ow === '' || $e === '') { return null; }
  foreach (team_raw($db, $ow) as $m) { if (strtolower((string) ($m['e'] ?? '')) === $e && ($m['st'] ?? '') === 'active') { return [$ow, $m]; } } return null; }
function mem_info($m) { $pm = team_perm($m); return ['e' => strtolower((string) ($m['e'] ?? '')), 'n' => (string) ($m['n'] ?? ''), 'r' => (int) ($m['r'] ?? 3), 'o' => $pm['o'], 'p' => $pm['p']]; }
function mem_no_pay($me) { if (is_array($me) && !empty($me[1]['mem']) && empty($me[1]['mem']['p'])) { out(['ok' => false, 'err' => 'perm'], 403); } }
// email the invite link to a new team member (the same link the owner can copy on the Team tab)
function team_mail($db, $owner, $rec, $m, $hy, $https) {
  $mc = mail_cfg($db); if (empty($mc['user']) || empty($mc['pass'])) { return false; } $pm = team_perm($m);
  $d = ['s' => (string) ($rec['biz'] ?? ''), 'o' => trim(($rec['first'] ?? '') . ' ' . ($rec['last'] ?? '')) ?: (string) ($rec['biz'] ?? ''), 'oe' => strtolower($owner), 'n' => (string) ($m['n'] ?? ''), 'e' => (string) ($m['e'] ?? ''), 'r' => (int) ($m['r'] ?? 3), 'p' => $pm, 'l' => $hy ? 'hy' : 'en', 'it' => (string) ($m['it'] ?? '')];
  $host = ($https ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'nectarofarmenia.com'); $base = $host . rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/api/api.php')), '/');
  $link = $base . '/TeamJoin.html#i=' . rtrim(strtr(base64_encode(json_encode($d, JSON_UNESCAPED_UNICODE)), '+/', '-_'), '=');
  $R = $hy ? [1 => 'Մենեջեր', 2 => 'Ընդունող', 3 => 'Պատվիրող'] : [1 => 'Manager', 2 => 'Receiver', 3 => 'Orderer'];
  $btn = '<p style="margin:22px 0 0"><a href="' . mail_esc($link) . '" style="display:inline-block;background:#EBA93A;color:#133B30;padding:14px 30px;border-radius:999px;text-decoration:none;font-weight:700;font-size:16px;border-bottom:3px solid #C98A1E">' . ($hy ? 'Միանալ թիմին →' : 'Join the team →') . '</a></p>';
  $inner = $hy ? '<p style="margin:0 0 12px;font-size:16px">Բարև' . ($d['n'] !== '' ? ' ' . mail_esc($d['n']) : '') . ',</p><p style="margin:0 0 14px"><b>' . mail_esc($d['o']) . '</b>-ը ձեզ հրավիրում է <b>' . mail_esc($d['s']) . '</b>-ի թիմ <b>Nectar of Armenia</b>-ի մեծածախ էջում։ Ձեր դերը՝ <b>' . $R[$d['r']] . '</b>։</p><p style="margin:0">Սեղմեք կոճակը, ընտրեք ձեր գաղտնաբառը, և կկարողանաք մտնել ձեր email-ով։</p>' . $btn
    : '<p style="margin:0 0 12px;font-size:16px">Hello' . ($d['n'] !== '' ? ' ' . mail_esc($d['n']) : '') . ',</p><p style="margin:0 0 14px"><b>' . mail_esc($d['o']) . '</b> invites you to the <b>' . mail_esc($d['s']) . '</b> team on the <b>Nectar of Armenia</b> wholesale page. Your role: <b>' . $R[$d['r']] . '</b>.</p><p style="margin:0">Press the button, choose your password and sign in with your email.</p>' . $btn;
  $err = null; return smtp_send($mc, $d['e'], $hy ? 'Հրավեր ' . $d['s'] . '-ի թիմին · Nectar of Armenia' : 'Invitation to the ' . $d['s'] . ' team · Nectar of Armenia', mail_tpl($hy ? 'Հրավեր թիմին 👥' : 'Team invitation 👥', $inner, $hy ? 'hy' : 'en'), $err);
}
// Card surcharge (legal 2026-12-15): 3% ONLY for credit cards. Debit, prepaid, unknown and bank (ACH) payments: no fee.
function card_fee($amt) { return round((float) $amt * 0.03, 2); }
function card_is_credit($pmPreview) { return is_array($pmPreview) && ($pmPreview['type'] ?? '') === 'card' && (($pmPreview['card'] ?? [])['funding'] ?? '') === 'credit'; }
function stripe_sk($db) { $r = kv_get($db, '__stripe'); $j = $r ? (json_decode($r['v'], true) ?: []) : []; return (string) ($j['sk'] ?? ''); }
function stripe_api($sk, $method, $path, $form, &$code) {
  $url = (getenv('NOFA_STRIPE_URL') ?: 'https://api.stripe.com/v1/') . $path; $q = http_build_query($form); $code = 0;
  if (function_exists('curl_init')) { $ch = curl_init($method === 'GET' && $q ? $url . '?' . $q : $url); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_USERPWD => $sk . ':', CURLOPT_HTTPHEADER => ['Stripe-Version: 2024-06-20']]);
    if ($method === 'POST') { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, $q); } $r = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch); return $r; }
  $ctx = stream_context_create(['http' => ['method' => $method, 'timeout' => 25, 'ignore_errors' => true, 'header' => "Authorization: Bearer $sk\r\nStripe-Version: 2024-06-20\r\nContent-Type: application/x-www-form-urlencoded\r\n", 'content' => $method === 'POST' ? $q : '']]);
  $r = @file_get_contents($method === 'GET' && $q ? $url . '?' . $q : $url, false, $ctx); if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $mm)) { $code = (int) $mm[1]; } return $r;
}
function sms_conf($db) { $r = kv_get($db, '__sms'); return $r ? (json_decode($r['v'], true) ?: []) : []; }
function sms_e164($p) { $d = preg_replace('/\D/', '', (string) $p); if (strlen($d) === 10) { return '+1' . $d; } if (strlen($d) === 11 && $d[0] === '1') { return '+' . $d; } return ''; }
// ---- automatic order SMS (only to customers who agreed): confirmed → delivery-day morning → delivered → payment received ----
function sms_tpl($k, $l, $v) {
  $hy = ['c' => 'Nectar of Armenia: պատվեր {no} ընդունված է։ Առաքում՝ {d}։ STOP՝ դադարեցնել', 'cp' => 'Nectar of Armenia: պատվեր {no} ընդունված է։ Վերցնել՝ {d}։ STOP՝ դադարեցնել', 't' => 'Nectar of Armenia: այսօր կբերենք ձեր պատվերը{eta}', 'w' => 'Nectar of Armenia: վարորդը ճանապարհին է դեպի ձեզ։ {link}', 'd' => 'Nectar of Armenia: պատվերը առաքված է։ Շնորհակալություն, բարի ախորժակ!', 'p' => 'Nectar of Armenia: վճարումը ստացվել է{amt}։ Շնորհակալություն!'];
  $en = ['c' => 'Nectar of Armenia: order {no} confirmed. Delivery {d}. Reply STOP to opt out.', 'cp' => 'Nectar of Armenia: order {no} confirmed. Pickup {d}. Reply STOP to opt out.', 't' => 'Nectar of Armenia: we deliver your order today{eta}.', 'w' => 'Nectar of Armenia: your driver is on the way to you. {link}', 'd' => 'Nectar of Armenia: order {no} delivered. Thank you, enjoy!', 'p' => 'Nectar of Armenia: payment received{amt} for order {no}. Thank you!'];
  $T = $l === 'hy' ? $hy : $en; $s = $T[$k] ?? ''; foreach ($v as $a => $b) { $s = str_replace('{' . $a . '}', (string) $b, $s); } return trim(preg_replace('/\s+/u', ' ', $s));
}
function sms_day($iso, $l) { $t = strtotime((string) $iso); if (!$t) { return $l === 'hy' ? 'շուտով' : 'soon'; } return $l === 'hy' ? date('d.m', $t) : date('D n/j', $t); }
function sms_eta($eta, $l) { if (!preg_match('/^(\d{1,2}):(\d{2})/', (string) $eta, $m)) { return ''; } $h = (int) $m[1]; $mi = $m[2];
  return $l === 'hy' ? ', մոտ ' . sprintf('%02d', $h) . ':' . $mi : ', approx. ' . (($h % 12) ?: 12) . ($mi === '00' ? '' : ':' . $mi) . ($h < 12 ? 'am' : 'pm'); }
function sms_tick($db, $force = false) {
  $c = sms_conf($db); if (empty($c['key'])) { return ['skip' => 'no_sms']; }
  $A = json_decode((kv_get($db, '__sms_auto') ?: ['v' => '{"on":true}'])['v'], true) ?: []; if (empty($A['on'])) { return ['skip' => 'off']; }
  if (empty($A['since'])) { $A['since'] = now_ms(); kv_put($db, '__sms_auto', json_encode($A)); }
  $last = (int) ((kv_get($db, '__sms_tick') ?: ['v' => '0'])['v']); if (!$force && time() - $last < 55) { return ['skip' => 'wait']; } kv_put($db, '__sms_tick', (string) time());
  $since = (int) $A['since']; $OP = json_decode((kv_get($db, '__sms_optin') ?: ['v' => '{}'])['v'], true) ?: [];
  $SENT = json_decode((kv_get($db, '__sms_sent') ?: ['v' => '{}'])['v'], true) ?: [];
  $tz = new DateTimeZone('America/Los_Angeles'); $now = new DateTime('now', $tz); $today = $now->format('Y-m-d'); $hr = (int) $now->format('G');
  $O = []; // id => [no, phone, lang, day, pickup]
  $PW = json_decode((kv_get($db, '__paidweb') ?: ['v' => '{}'])['v'], true) ?: [];
  foreach ($PW as $no => $pw) { if ((int) ($pw['t'] ?? 0) < $since || strpos((string) $no, 'WSO:') === 0) { continue; } $p = json_decode((kv_get($db, '__pay|' . $no) ?: ['v' => '{}'])['v'], true) ?: []; $ph = sms_e164($p['phone'] ?? ''); if ($ph === '' || empty($OP[$ph]['on'])) { continue; }
    $O[(string) $no] = ['no' => (string) $no, 'ph' => $ph, 'l' => ($OP[$ph]['l'] ?? 'en') === 'hy' ? 'hy' : 'en', 'day' => (string) ($p['day'] ?? ''), 'pk' => ($p['fm'] ?? 'del') !== 'del']; }
  $C = json_decode((kv_get($db, 'noa-cost-v2') ?: ['v' => '{}'])['v'], true) ?: [];
  foreach ((array) ($C['calls'] ?? []) as $cl) { if (!is_array($cl) || empty($cl['sms']) || (!empty($cl['past']) && empty($cl['dn'])) || !empty($cl['book']) || (float) ($cl['id'] ?? 0) < $since) { continue; } $ph = sms_e164($cl['phone'] ?? ''); if ($ph === '') { continue; }
    /* Armen 2026-12-29: phone order = delivery, pickup (pk) or already delivered at entry (dn); approximate time (slot) goes into the confirmation */
    $id = 'NofA-T-' . substr((string) $cl['id'], -5); $O[$id] = ['no' => $id, 'ph' => $ph, 'l' => ($cl['smsl'] ?? 'hy') === 'en' ? 'en' : 'hy', 'day' => (string) ($cl['ddate'] ?? ''), 'slot' => (string) ($cl['slot'] ?? ''), 'pk' => !empty($cl['pk']), 'dn' => !empty($cl['dn']), 'cid' => (string) $cl['id'], 'paid' => !empty($cl['paid']), 'amt' => 0]; }
  // phone orders: paid when the admin ticks "paid" or its invoice is marked paid (Zelle checked by the admin, cash/Zelle taken by the driver)
  $IV = json_decode((kv_get($db, 'noa-inv2') ?: ['v' => '{}'])['v'], true) ?: [];
  foreach ((array) ($IV['list'] ?? []) as $v) { if (!is_array($v) || ($v['st'] ?? '') !== 'paid') { continue; } foreach ((array) ($v['ord'] ?? []) as $oid) { foreach ($O as $k0 => $o0) { if (($o0['cid'] ?? '') !== '' && (string) $oid === $o0['cid']) { $O[$k0]['paid'] = true; $O[$k0]['amt'] = (float) (($v['paid'] ?? [])['amt'] ?? 0); } } } }
  // Chef Apri: delivery status, date, ETA and tracking code of each stop
  $TK = []; $tk = kv_get($db, '__apri_token'); $live = [];
  foreach ($O as $id => $o) { if (empty($SENT[$id . '|d']) && !$o['pk']) { $live[] = $id; } }
  if ($tk && $live) { $cc = 0; $rows = json_decode((string) apri_rpc('nofa_track_tokens', ['p_token' => $tk['v'], 'p_ids' => array_slice($live, 0, 200)], $cc), true); foreach ((array) $rows as $r) { if (is_array($r) && isset($r['id'])) { $TK[(string) $r['id']] = $r; } } }
  $base = 'https://nectarofarmenia.com'; $sent = []; $errs = []; $nw = 0; $ONW = json_decode((kv_get($db, 'noa-onway') ?: ['v' => '{}'])['v'], true) ?: [];
  $send = function ($id, $k, $txt, $ph) use ($db, $c, &$SENT, &$sent, &$errs) { if (!empty($SENT[$id . '|' . $k])) { return; } $e = null; $ok = sms_one($c, $ph, $txt, $e); $SENT[$id . '|' . $k] = ['t' => now_ms(), 'ok' => $ok]; if ($ok) { $sent[] = $id . '|' . $k; } else { $errs[] = $id . '|' . $k . ': ' . $e; }
    $L = json_decode((kv_get($db, '__sms_log') ?: ['v' => '[]'])['v'], true) ?: []; $L[] = [gmdate('c'), $id, $k, $ok, $ok ? '' : $e, (string) ($GLOBALS['__sms_id'] ?? '')]; kv_put($db, '__sms_log', json_encode(array_slice($L, -100), JSON_UNESCAPED_UNICODE)); };
  foreach ($O as $id => $o) { $l = $o['l']; $r = $TK[$id] ?? null; $st = (string) ($r['status'] ?? ''); $dd = (string) ($r['ddate'] ?? '') ?: $o['day'];
    if (!empty($o['dn'])) { if (empty($SENT[$id . '|d'])) { $SENT[$id . '|c'] = ['t' => now_ms(), 'skip' => 1]; $send($id, 'd', sms_tpl('d', $l, ['no' => $o['no']]), $o['ph']); continue; } }
    if (empty($SENT[$id . '|c'])) { $send($id, 'c', sms_tpl($o['pk'] ? 'cp' : 'c', $l, ['no' => $o['no'], 'd' => sms_day($dd, $l) . (($o['slot'] ?? '') !== '' ? ', ' . $o['slot'] : '')]), $o['ph']); continue; }
    if (!empty($o['paid']) && empty($SENT[$id . '|p'])) { $am = $o['amt'] > 0 ? ($l === 'hy' ? ', $' : ', $') . number_format($o['amt'], 2) : ''; $send($id, 'p', sms_tpl('p', $l, ['no' => $o['no'], 'amt' => $l === 'hy' ? $am : ($am !== '' ? ' (' . substr($am, 2) . ')' : '')]), $o['ph']); }
    if ($o['pk'] || !empty($o['dn']) || $st === 'failed') { continue; }
    if ($st === 'delivered') { $dt = strtotime((string) ($r['done_at'] ?? '')); if (!$dt || $dt > time() - 6 * 3600) { $send($id, 'd', sms_tpl('d', $l, ['no' => $o['no']]), $o['ph']); } else { $SENT[$id . '|d'] = ['t' => now_ms(), 'skip' => 1]; } continue; }
    // the driver tapped this customer's address in Chef Apri → «on the way» text with the tracking link (Armen 2026-12-16)
    if (isset($ONW[$id]) && $st === 'assigned' && empty($SENT[$id . '|w'])) { $lk = preg_match('/^[a-f0-9]{20}$/', (string) ($r['tok'] ?? '')) ? $base . '/Track.html?t=' . $r['tok'] : ''; if (empty($SENT[$id . '|t'])) { $SENT[$id . '|t'] = ['t' => now_ms(), 'skip' => 1]; } $send($id, 'w', sms_tpl('w', $l, ['link' => $lk]), $o['ph']); continue; }
    if ($dd !== $today) { continue; }
    $eta = (string) ($r['eta'] ?? '');
    if (empty($SENT[$id . '|t']) && $hr >= 8 && $hr < 18 && ($eta !== '' || $hr >= 10)) { $send($id, 't', sms_tpl('t', $l, ['eta' => sms_eta($eta, $l)]), $o['ph']); continue; }
  }
  $cut = now_ms() - 60 * 86400000; foreach ($SENT as $k => $v) { if ((int) ($v['t'] ?? 0) < $cut) { unset($SENT[$k]); } }
  kv_put($db, '__sms_sent', json_encode($SENT)); return ['ok' => true, 'orders' => count($O), 'sent' => $sent, 'err' => $errs];
}
/* Armen 2026-12-29: phone orders email the customer by themselves — confirmation (delivery or pickup, day and approximate time)
   when the order is saved, «thank you» when it is delivered / picked up (or at once when it was entered as already delivered).
   The linked invoice goes along as a PDF for retail customers (stores get theirs from inv_mail_tick). */
function call_mail_tick($db, $max = 4) {
  $m = mail_cfg($db); if (empty($m['user'])) { return ['skip' => 'no_mail']; }
  $r0 = kv_get($db, '__callmail'); $S = $r0 ? (json_decode($r0['v'], true) ?: []) : null;
  if ($S === null) { $S = ['since' => now_ms() - 3600000, 's' => []]; kv_put($db, '__callmail', json_encode($S)); }
  $C = json_decode((kv_get($db, 'noa-cost-v2') ?: ['v' => '{}'])['v'], true) ?: [];
  $IV = json_decode((kv_get($db, 'noa-inv2') ?: ['v' => '{}'])['v'], true) ?: [];
  $pc = array_merge(['zelle' => '+1 (515) 588-5555', 'zphone' => '(515) 588-5555', 'acctName' => 'Nectar of Armenia Inc'], json_decode((kv_get($db, 'noa-paycfg') ?: ['v' => '{}'])['v'], true) ?: []);
  $PN = []; foreach ((array) ($C['prod'] ?? []) as $i => $p) { $PN[$i] = is_array($p) ? (string) ($p['name'] ?? '') : ''; }
  $n = 0; $ch = false; $sent = [];
  foreach ((array) ($C['calls'] ?? []) as $cl) {
    if (!is_array($cl) || !empty($cl['book']) || (float) ($cl['id'] ?? 0) < (float) $S['since']) { continue; }
    $to = strtolower(trim((string) ($cl['email'] ?? ''))); if (!filter_var($to, FILTER_VALIDATE_EMAIL)) { continue; }
    if (!empty($cl['past']) && empty($cl['dn']) && empty($S['s'][(string) $cl['id'] . '|c'])) { /* entered as an old (history) order: never mailed */ if (empty($S['s'][(string) $cl['id'] . '|x'])) { $S['s'][(string) $cl['id'] . '|x'] = 1; $ch = true; } continue; }
    $cid = (string) $cl['id']; $no = 'NofA-T-' . substr($cid, -5); $hy = ($cl['smsl'] ?? 'hy') !== 'en';
    $done = !empty($cl['dn']) || !empty($cl['past']); $k = $done ? 'd' : 'c';
    if (!empty($S['s'][$cid . '|' . $k]) || !empty($S['s'][$cid . '|x'])) { continue; }
    if ($done && empty($cl['dn']) && empty($S['s'][$cid . '|c'])) { $S['s'][$cid . '|x'] = 1; $ch = true; continue; } // became «past» without our confirmation (an old order): skip
    if ($n >= $max) { break; } $n++;
    $inv = null; foreach ((array) ($IV['list'] ?? []) as $v) { if (is_array($v) && in_array($cid, array_map('strval', (array) ($v['ord'] ?? [])), true) && ($v['st'] ?? '') !== 'void') { $inv = $v; } }
    $rows = ''; foreach ((array) ($cl['lines'] ?? []) as $l) { $nm = $PN[(int) ($l[0] ?? 0)] ?? ''; if ($nm === '') { continue; } $rows .= '<li>' . mail_esc($nm) . ' × ' . (0 + ($l[2] ?? 0)) . ((int) ($l[1] ?? 0) === 1 ? ($hy ? ' հատ' : ' pcs') : ($hy ? ' տուփ' : ' pk')) . '</li>'; }
    $day = (string) ($cl['ddate'] ?? ''); $t = strtotime($day); $dl = $t ? ($hy ? date('d.m.Y', $t) : date('D, M j', $t)) : ''; $sl = (string) ($cl['slot'] ?? '');
    $nm0 = trim((string) ($cl['name'] ?? '')); $hi = $hy ? 'Բարև Ձեզ' . ($nm0 !== '' ? ', ' . mail_esc($nm0) : '') . '։' : 'Hello' . ($nm0 !== '' ? ' ' . mail_esc($nm0) : '') . ',';
    if ($k === 'c' && !empty($cl['pk'])) { $title = $hy ? 'Պատվերը ընդունված է ✓' : 'Order confirmed ✓'; $what = $hy ? 'Ձեր <b>' . $no . '</b> պատվերը պատրաստ կլինի վերցնելու՝ <b>' . $dl . '</b>' . ($sl !== '' ? ', մոտավորապես <b>' . $sl . '</b>' : '') . '։<br>Հասցե՝ 6222 San Fernando Rd, Glendale, CA 91201։' : 'Your order <b>' . $no . '</b> will be ready for pickup on <b>' . $dl . '</b>' . ($sl !== '' ? ', approx. <b>' . $sl . '</b>' : '') . '.<br>Address: 6222 San Fernando Rd, Glendale, CA 91201.'; }
    elseif ($k === 'c') { $title = $hy ? 'Պատվերը ընդունված է ✓' : 'Order confirmed ✓'; $what = $hy ? 'Ձեր <b>' . $no . '</b> պատվերը կառաքենք՝ <b>' . $dl . '</b>' . ($sl !== '' ? ', մոտավորապես <b>' . $sl . '</b>' : '') . '։' : 'We will deliver your order <b>' . $no . '</b> on <b>' . $dl . '</b>' . ($sl !== '' ? ', approx. <b>' . $sl . '</b>' : '') . '.'; }
    else { $title = $hy ? 'Շնորհակալություն ✓' : 'Thank you ✓'; $what = $hy ? 'Ձեր <b>' . $no . '</b> պատվերը ' . (!empty($cl['pk']) ? 'հանձնված է' : 'առաքված է') . '։ Շնորհակալություն, բարի ախորժակ։' : 'Your order <b>' . $no . '</b> has been ' . (!empty($cl['pk']) ? 'picked up' : 'delivered') . '. Thank you, enjoy!'; }
    $att = []; $btn = '';
    if ($inv) { require_once __DIR__ . '/lib/inv_pdf.php'; try { $T = inv_tots($inv); $what .= '<br>' . ($hy ? 'Ընդամենը՝ ' : 'Total: ') . '<b>' . inv_money($T['tot']) . '</b>' . (($inv['st'] ?? '') === 'paid' ? ($hy ? ' · վճարված' : ' · paid') : ''); $lk = inv_link($inv, $pc);
        $btn = '<p style="margin:18px 0 6px"><a href="' . mail_esc($lk) . '" style="display:inline-block;background:#1D5545;color:#fff;text-decoration:none;font-weight:700;padding:12px 22px;border-radius:12px">' . ($hy ? 'Դիտել հաշիվը' : 'View the invoice') . '</a></p>';
        if (($cl['type'] ?? 'r') !== 'w') { $att[] = ['name' => 'Invoice-' . preg_replace('/[^A-Za-z0-9-]+/', '', (string) ($inv['no'] ?? $no)) . '.pdf', 'type' => 'application/pdf', 'data' => inv_pdf($inv, $pc)]; } } catch (Throwable $ex) {} }
    $inner = '<p style="margin:0 0 12px">' . $hi . '</p><p style="margin:0 0 12px">' . $what . '</p>' . ($rows !== '' ? '<ul style="margin:0 0 12px;padding-left:20px">' . $rows . '</ul>' : '') . $btn . '<p style="margin:12px 0 0;color:#5E6A63">' . ($hy ? 'Հարցերի դեպքում՝ (515) 588-5555' : 'Questions? Call (515) 588-5555') . '</p>';
    $e = null; $ok = smtp_send($m, $to, ($k === 'c' ? ($hy ? 'Պատվեր ' : 'Order ') . $no . ($hy ? ' · ընդունված է' : ' confirmed') : ($hy ? 'Շնորհակալություն · ' : 'Thank you · ') . $no) . ' — Nectar of Armenia', mail_tpl($title, $inner, $hy ? 'hy' : 'en'), $e, $att);
    $S['s'][$cid . '|' . $k] = ['t' => now_ms(), 'ok' => $ok] + ($ok ? [] : ['err' => mb_substr((string) $e, 0, 160)]); if ($k === 'd' && !empty($cl['dn'])) { $S['s'][$cid . '|c'] = ['skip' => 1]; } $ch = true; if ($ok) { $sent[] = $no . '|' . $k; }
  }
  if ($ch) { $cut = now_ms() - 90 * 86400000; kv_put($db, '__callmail', json_encode($S, JSON_UNESCAPED_UNICODE)); }
  return ['n' => $n, 'sent' => $sent];
}
// ---- Wholesale invoices: each new invoice goes by email as a PDF to the customer's invoice email ----
// The invoice email is set by the customer (Partner account → Settings, account.invEmail) or by the admin
// (customer page in Cost, cprof[ck].invEmail); the newer of the two wins (invEmailT, ms).
function inv_email_for($ck, $C, $A) {
  $cp = is_array($C['cprof'][$ck] ?? null) ? $C['cprof'][$ck] : []; $r = null;
  foreach ($A as $k => $x) { if (!is_array($x) || !(($x['type'] ?? '') === 'biz' || substr((string) $k, -4) === '|biz')) { continue; }
    $nk = preg_replace('/[^a-z0-9\x{0531}-\x{0587}]+/u', '', mb_strtolower((string) ($x['biz'] ?? ''))) . '|w';
    if ($nk === $ck || (!empty($cp['em']) && strtolower((string) ($x['email'] ?? '')) === strtolower((string) $cp['em']))) { $r = $x; break; } }
  if ($r && array_key_exists('invEmail', $r) && (float) ($r['invEmailT'] ?? 0) > (float) ($cp['invEmailT'] ?? 0)) { $e = (string) $r['invEmail']; }
  else { $e = (string) ($cp['invEmail'] ?? ''); if ($e === '' && $r && empty($cp['invEmailT'])) { $e = (string) ($r['invEmail'] ?? ''); } }
  $e = strtolower(trim($e)); return filter_var($e, FILTER_VALIDATE_EMAIL) ? $e : '';
}
function inv_b64($o) { return rtrim(strtr(base64_encode(json_encode($o, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)), '+/', '-_'), '='); }
function inv_link($v, $pc) {
  $pay = []; foreach (['zelle', 'zphone', 'acctName'] as $k) { if (!empty($pc[$k])) { $pay[$k] = $pc[$k]; } } /* Armen 2026-12-29: bank routing/account numbers NEVER leave the server (Zelle only) */
  if (trim((string) ($pc['acct'] ?? '')) === '') { foreach (['bank', 'routing', 'wireRouting', 'bankAddr'] as $k) { unset($pay[$k]); } } // no account number yet → Zelle only
  $T = inv_tots($v); $paid = ($v['st'] ?? '') === 'paid';
  $o = ['no' => $v['no'] ?? '', 'd' => $v['d'] ?? '', 'du' => inv_due($v), 'tm' => (float) ($v['terms'] ?? 0), 'lg' => $v['lang'] ?? 'en', 'c' => $v['c'] ?? new stdClass(),
    'l' => array_map(function ($l) { $u = $l['u'] ?? null; return [$l['desc'] ?? '', $u, $u === 0 ? ($l['pp'] ?? 0) : 0, (float) ($l['q'] ?? 0), (float) ($l['pr'] ?? 0), $l['un'] ?? '']; }, (array) ($v['lines'] ?? [])),
    'ds' => (float) ($v['disc'] ?? 0), 'tx' => (float) ($v['tax'] ?? 0), 'sh' => (float) ($v['ship'] ?? 0), 'nt' => $v['note'] ?? '', 'st' => $paid ? 'paid' : 'open', 'pa' => $paid ? (string) ($v['paid']['d'] ?? '') : '', 'pm' => $T['pd'], 'pc' => $pay ?: new stdClass()];
  return 'https://nectarofarmenia.com/Invoice.html#v=' . inv_b64($o);
}
function inv_mail_tick($db, $max = 4) {
  $IV = json_decode((kv_get($db, 'noa-inv2') ?: ['v' => '{}'])['v'], true) ?: []; $L = (array) ($IV['list'] ?? []);
  $r0 = kv_get($db, '__invmail'); $S = $r0 ? (json_decode($r0['v'], true) ?: []) : null;
  if ($S === null) { $S = ['since' => now_ms(), 's' => []]; foreach ($L as $v) { if (is_array($v) && !empty($v['id']) && ($v['st'] ?? '') !== 'draft') { $S['s'][(string) $v['id']] = ['old' => 1]; } } kv_put($db, '__invmail', json_encode($S)); return ['seeded' => count($S['s'])]; }
  $m = mail_cfg($db); if (empty($m['user'])) { return ['skip' => 'no_mail']; }
  $lk0 = @fopen(sys_get_temp_dir() . '/nofa-invmail-' . md5(__DIR__) . '.lock', 'c'); if ($lk0 && !flock($lk0, LOCK_EX | LOCK_NB)) { return ['skip' => 'busy']; }
  $r0 = kv_get($db, '__invmail'); $S = json_decode($r0['v'], true) ?: ['s' => []]; // re-read after the lock
  $C = json_decode((kv_get($db, 'noa-cost-v2') ?: ['v' => '{}'])['v'], true) ?: []; $A = json_decode((kv_get($db, 'noa-accounts') ?: ['v' => '{}'])['v'], true) ?: [];
  $pc = array_merge(['zelle' => '+1 (515) 588-5555', 'zphone' => '(515) 588-5555', 'acctName' => 'Nectar of Armenia Inc'], json_decode((kv_get($db, 'noa-paycfg') ?: ['v' => '{}'])['v'], true) ?: []);
  $sent = []; $n = 0; $ch = false;
  foreach ($L as $v) {
    if (!is_array($v) || empty($v['id'])) { continue; } $id = (string) $v['id']; $st = (string) ($v['st'] ?? ''); $x = $S['s'][$id] ?? null;
    if ($x && (!empty($x['ok']) || !empty($x['old']) || !empty($x['skip']) || (int) ($x['try'] ?? 0) >= 3)) { continue; }
    if ($st === 'draft') { continue; } // not finished yet: it goes when the admin saves it as sent
    if (!empty($v['nomail'])) { $S['s'][$id] = ['skip' => 'nomail', 't' => now_ms()]; $ch = true; continue; } // restored / re-entered invoice: the customer already has it
    $sd = (new DateTime('@' . intdiv((int) ($S['since'] ?? 0), 1000)))->setTimezone(new DateTimeZone('America/Los_Angeles'))->format('Y-m-d');
    $cr = strtotime((string) ($v['created'] ?? '')); if ((string) ($v['d'] ?? '') < $sd || ($cr && $cr * 1000 < (int) ($S['since'] ?? 0) - 86400000)) { $S['s'][$id] = ['old' => 1]; $ch = true; continue; } // made before this feature: never mailed
    $ck = (string) ($v['ck'] ?? ''); $w = substr($ck, -2) === '|w' || (($v['c']['t'] ?? '') === 'w');
    if ($st === 'void' || !$w) { $S['s'][$id] = ['skip' => $st === 'void' ? 'void' : 'retail', 't' => now_ms()]; $ch = true; continue; }
    $to = inv_email_for($ck, $C, $A);
    if ($to === '') { $S['s'][$id] = ['skip' => 'no_email', 't' => now_ms()]; $ch = true; continue; } // an email added later does not resend older invoices
    if ($n >= $max) { break; } $n++;
    require_once __DIR__ . '/lib/inv_pdf.php';
    $e = null; $ok = false;
    try {
      $pdf = inv_pdf($v, $pc); $hy = ($v['lang'] ?? '') === 'hy'; $T = inv_tots($v); $no = (string) ($v['no'] ?? ''); $paid = $st === 'paid';
      $nm = (string) ($v['c']['n'] ?? ''); $lk = inv_link($v, $pc);
      $subj = ($hy ? 'Հաշիվ #' : 'Invoice #') . $no . ' — Nectar of Armenia';
      $btn = '<p style="margin:18px 0 6px"><a href="' . mail_esc($lk) . '" style="display:inline-block;background:#1D5545;color:#fff;text-decoration:none;font-weight:700;padding:12px 22px;border-radius:12px">' . ($hy ? 'Դիտել / տպել հաշիվը' : 'View / print the invoice') . '</a></p>';
      $inner = $hy
        ? '<p style="margin:0 0 12px">Բարև Ձեզ, ' . mail_esc($nm) . '։</p><p style="margin:0 0 12px">Կցված է Ձեր <b>' . mail_esc($no) . '</b> հաշիվը (PDF)։ ' . ($paid ? 'Հաշիվը վճարված է՝ <b>' . inv_money($T['tot']) . '</b>։ Շնորհակալություն։' : 'Գումարը՝ <b>' . inv_money($T['bal']) . '</b>, վճարել մինչև <b>' . inv_fdate(inv_due($v), 'hy') . '</b>։<br>Zelle՝ <b>' . mail_esc($pc['zelle']) . '</b> (' . mail_esc($pc['acctName']) . ')։ Վճարելիս նշեք հաշվի համարը։') . '</p>' . $btn
        : '<p style="margin:0 0 12px">Hello ' . mail_esc($nm) . ',</p><p style="margin:0 0 12px">Attached is your invoice <b>' . mail_esc($no) . '</b> (PDF). ' . ($paid ? 'It is paid in full: <b>' . inv_money($T['tot']) . '</b>. Thank you!' : 'Amount due: <b>' . inv_money($T['bal']) . '</b> by <b>' . inv_fdate(inv_due($v), 'en') . '</b>.<br>Pay by Zelle to <b>' . mail_esc($pc['zelle']) . '</b> (' . mail_esc($pc['acctName']) . '). Please include the invoice number in the memo.') . '</p>' . $btn;
      $ok = smtp_send($m, $to, $subj, mail_tpl($hy ? 'Ձեր հաշիվը 🧾' : 'Your invoice 🧾', $inner, $hy ? 'hy' : 'en'), $e, [['name' => 'Invoice-' . preg_replace('/[^A-Za-z0-9-]+/', '', $no) . '.pdf', 'type' => 'application/pdf', 'data' => $pdf]]);
    } catch (Throwable $ex) { $e = $ex->getMessage(); }
    $S['s'][$id] = ['t' => now_ms(), 'to' => $to, 'no' => (string) ($v['no'] ?? ''), 'ok' => $ok, 'try' => (int) ($x['try'] ?? 0) + 1] + ($ok ? [] : ['err' => mb_substr((string) $e, 0, 200)]); $ch = true;
    if ($ok) { $sent[] = $id; }
  }
  if ($ch) { kv_put($db, '__invmail', json_encode($S, JSON_UNESCAPED_UNICODE)); }
  return ['sent' => $sent];
}
// ---- Wholesale sales reports by email (monthly on the 1st, yearly on Jan 1), switched on by the store in Statistics ----
// The store page uploads its price list + its own shelf prices (cfg); the orders come from the server copy (noa-ws-orders|email), so the report is current.
function strep_ms($v) { if (is_numeric($v)) { return (float) $v; } $v = (string) $v; if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) { $v .= 'T00:00:00Z'; } $t = strtotime($v); return $t ? $t * 1000.0 : 0; } // same as JS new Date(): a bare date is UTC
function strep_calc($cfg, $orders, $y, $m) { // $m: 0..11 or null for the whole year
  $idx = (array) ($cfg['idx'] ?? []); $N = count($idx); $R = [];
  for ($k = 0; $k < $N; $k++) { $R[$k] = ['k' => $k, 'n' => (string) ($cfg['names'][$k] ?? ''), 'sz' => (string) ($cfg['sizes'][$k] ?? ''), 'pk' => 0.0, 'pc' => 0.0, 'cost' => 0.0]; }
  $tz = new DateTimeZone('America/Los_Angeles');
  foreach ((array) $orders as $o) { if (!is_array($o)) { continue; }
    $ap = (string) ($o['ap'] ?? ''); if (!empty($o['await']) || in_array($ap, ['cancelled', 'rejected', 'pending', 'proposed'], true)) { continue; }
    $ms = strep_ms($o['date'] ?? ''); if (!$ms) { continue; } $d = (new DateTime('@' . (int) floor($ms / 1000)))->setTimezone($tz);
    if ((int) $d->format('Y') !== (int) $y || ($m !== null && (int) $d->format('n') - 1 !== (int) $m)) { continue; }
    $pack = (string) ($o['pack'] ?? 'pk');
    foreach ((array) ($o['items'] ?? []) as $it) { if (!is_array($it)) { continue; } $k = array_search($it[0] ?? null, $idx, false); $q = (float) ($it[1] ?? 0); if ($k === false || !$q) { continue; }
      if ($pack === 'pcs') { $R[$k]['pc'] += $q; $R[$k]['cost'] += $q * (float) ($cfg['WB'][$k] ?? 0); }
      elseif ($pack === 'bulk') { $R[$k]['pk'] += $q; $R[$k]['cost'] += $q * (float) (($cfg['WBP'][$k] ?? 0) ?: ($cfg['WP'][$k] ?? 0)); }
      else { $R[$k]['pk'] += $q; $R[$k]['cost'] += $q * (float) ($cfg['WP'][$k] ?? 0); } } }
  $T = ['cost' => 0.0, 'rev' => 0.0, 'prof' => 0.0, 'priced' => true, 'units' => 0.0]; $out = []; $sp = (array) ($cfg['sp'] ?? []);
  foreach ($R as $r) { if (!$r['pk'] && !$r['pc']) { continue; } $sPk = (float) ($sp[$r['k'] . '|pk'] ?? 0); $sPc = (float) ($sp[$r['k'] . '|pc'] ?? 0);
    $r['rev'] = $r['pk'] * $sPk + $r['pc'] * $sPc; $r['priced'] = (!$r['pk'] || $sPk > 0) && (!$r['pc'] || $sPc > 0); $r['prof'] = $r['priced'] ? $r['rev'] - $r['cost'] : null;
    $T['cost'] += $r['cost']; $T['units'] += $r['pk'] + $r['pc']; if ($r['priced']) { $T['rev'] += $r['rev']; $T['prof'] += $r['prof']; } else { $T['priced'] = false; } $out[] = $r; }
  return ['rows' => $out, 'tot' => $T];
}
function strep_L($lg) {
  $L = [
    'hy' => ['mh' => 'Ամսական հաշվետվություն', 'yh' => 'Տարեկան հաշվետվություն', 'ytd' => 'Տարվա սկզբից', 'hi' => 'Բարև Ձեզ', 'intro' => 'Ահա Nectar of Armenia-ի ապրանքների ձեր գնումների և վաճառքների ամփոփումը՝', 'cost' => 'Գնումներ', 'rev' => 'Վաճառք', 'prof' => 'Ձեր օգուտը', 'marg' => 'Մարժա', 'units' => 'Միավոր', 'prod' => 'Ապրանք', 'qty' => 'Քանակ', 'prevM' => 'համեմատած նախորդ ամսվա հետ', 'prevY' => 'համեմատած նախորդ տարվա հետ', 'pk' => 'տուփ', 'pc' => 'հատ', 'none' => 'Այս ժամանակահատվածում գնումներ չկան։', 'star' => '* Վաճառքը և օգուտը հաշվված են միայն այն ապրանքների համար, որոնց վաճառքի գինը լրացրել եք «Ստատիստիկա» բաժնում։', 'open' => 'Բացել ստատիստիկան', 'off' => 'Այս նամակները կարող եք անջատել ձեր էջում՝ «Ստատիստիկա» բաժնում։', 'tot' => 'Ընդամենը', 'csv' => 'Կցված է նաև CSV ֆայլ (բացվում է Excel-ով)։', 'months' => ['Հունվար', 'Փետրվար', 'Մարտ', 'Ապրիլ', 'Մայիս', 'Հունիս', 'Հուլիս', 'Օգոստոս', 'Սեպտեմբեր', 'Հոկտեմբեր', 'Նոյեմբեր', 'Դեկտեմբեր']],
    'en' => ['mh' => 'Monthly report', 'yh' => 'Yearly report', 'ytd' => 'Year to date', 'hi' => 'Hello', 'intro' => 'Here is the summary of what you bought from Nectar of Armenia and sold:', 'cost' => 'Purchases', 'rev' => 'Sales', 'prof' => 'Your profit', 'marg' => 'Margin', 'units' => 'Units', 'prod' => 'Product', 'qty' => 'Quantity', 'prevM' => 'compared with the previous month', 'prevY' => 'compared with the previous year', 'pk' => 'pk', 'pc' => 'pc', 'none' => 'No purchases in this period.', 'star' => '* Sales and profit count only the products whose shelf price you entered in Statistics.', 'open' => 'Open Statistics', 'off' => 'You can switch these emails off on your page, in Statistics.', 'tot' => 'Total', 'csv' => 'A CSV file is attached too (opens in Excel).', 'months' => ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December']],
    'ru' => ['mh' => 'Ежемесячный отчёт', 'yh' => 'Годовой отчёт', 'ytd' => 'С начала года', 'hi' => 'Здравствуйте', 'intro' => 'Сводка ваших закупок у Nectar of Armenia и продаж:', 'cost' => 'Закупки', 'rev' => 'Продажи', 'prof' => 'Ваша прибыль', 'marg' => 'Маржа', 'units' => 'Единиц', 'prod' => 'Товар', 'qty' => 'Количество', 'prevM' => 'по сравнению с прошлым месяцем', 'prevY' => 'по сравнению с прошлым годом', 'pk' => 'уп.', 'pc' => 'шт.', 'none' => 'За этот период закупок нет.', 'star' => '* Продажи и прибыль считаются только для товаров, у которых вы указали цену продажи в «Статистике».', 'open' => 'Открыть статистику', 'off' => 'Эти письма можно отключить на вашей странице, в «Статистике».', 'tot' => 'Итого', 'csv' => 'Также приложен CSV-файл (открывается в Excel).', 'months' => ['Январь', 'Февраль', 'Март', 'Апрель', 'Май', 'Июнь', 'Июль', 'Август', 'Сентябрь', 'Октябрь', 'Ноябрь', 'Декабрь']],
    'es' => ['mh' => 'Reporte mensual', 'yh' => 'Reporte anual', 'ytd' => 'En lo que va del año', 'hi' => 'Hola', 'intro' => 'Este es el resumen de lo que compró a Nectar of Armenia y vendió:', 'cost' => 'Compras', 'rev' => 'Ventas', 'prof' => 'Su ganancia', 'marg' => 'Margen', 'units' => 'Unidades', 'prod' => 'Producto', 'qty' => 'Cantidad', 'prevM' => 'comparado con el mes anterior', 'prevY' => 'comparado con el año anterior', 'pk' => 'paq.', 'pc' => 'pz.', 'none' => 'No hubo compras en este periodo.', 'star' => '* Ventas y ganancia solo cuentan los productos con su precio de venta en Estadísticas.', 'open' => 'Abrir Estadísticas', 'off' => 'Puede desactivar estos emails en su página, en Estadísticas.', 'tot' => 'Total', 'csv' => 'También va adjunto un archivo CSV (se abre en Excel).', 'months' => ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre']],
  ]; return $L[$lg] ?? $L['en'];
}
function strep_send($db, $em, $R, $kind, $y, $m, $ytd = false) { // $kind 'm' | 'y'
  $A = json_decode((kv_get($db, 'noa-accounts') ?: ['v' => '{}'])['v'], true) ?: []; $acc = is_array($A[$em . '|biz'] ?? null) ? $A[$em . '|biz'] : [];
  $to = strtolower(trim((string) (($R['to'] ?? '') ?: (($acc['invEmail'] ?? '') ?: $em)))); if (!filter_var($to, FILTER_VALIDATE_EMAIL)) { return [false, 'to']; }
  $m0 = mail_cfg($db); if (empty($m0['user'])) { return [false, 'no_mail']; }
  $cfg = (array) ($R['cfg'] ?? []); if (empty($cfg['idx'])) { return [false, 'no_cfg']; }
  $lg = in_array($cfg['lang'] ?? '', ['hy', 'en', 'ru', 'es'], true) ? $cfg['lang'] : 'en'; $L = strep_L($lg);
  $orders = json_decode((kv_get($db, 'noa-ws-orders|' . $em) ?: ['v' => '[]'])['v'], true) ?: [];
  $C = strep_calc($cfg, $orders, $y, $kind === 'm' ? $m : null);
  if ($kind === 'm') { $py = $m === 0 ? $y - 1 : $y; $pm = $m === 0 ? 11 : $m - 1; $P = strep_calc($cfg, $orders, $py, $pm); $per = $L['months'][$m] . ' ' . $y; $pvL = $L['prevM']; }
  else { $P = strep_calc($cfg, $orders, $y - 1, null); $per = (string) $y . ($ytd ? ' · ' . $L['ytd'] : ''); $pvL = $L['prevY']; }
  $T = $C['tot']; $Q = $P['tot']; $mo = function ($v) { return ($v < 0 ? '−$' : '$') . number_format(abs((float) $v), 2); };
  $ch = function ($a, $b) { if (!$b) { return $a ? '—' : '0%'; } $v = (int) round(($a - $b) / abs($b) * 100); return ($v > 0 ? '+' : '') . $v . '%'; };
  $biz = (string) ($acc['biz'] ?? ''); $title = ($kind === 'm' ? $L['mh'] : $L['yh']) . ' · ' . $per;
  $td = 'padding:8px 10px;border-bottom:1px solid #EEE6D2;font-size:14px'; $th = 'padding:8px 10px;background:#1D5545;color:#fff;font-size:12.5px;text-align:left';
  $kp = function ($lab, $v, $pv, $hl = false) use ($mo, $ch, $L) { return '<td style="padding:10px 12px;border-radius:12px;background:' . ($hl ? '#E7F2EC' : '#FBF5E6') . ';vertical-align:top"><div style="font-size:12px;color:#6B756F">' . $lab . '</div><div style="font-size:19px;font-weight:700;color:#1D5545">' . $mo($v) . '</div><div style="font-size:12px;color:#6B756F">' . $ch($v, $pv) . '</div></td>'; };
  $h = '<p style="margin:0 0 10px">' . $L['hi'] . ($biz !== '' ? ', ' . mail_esc($biz) : '') . '։</p><p style="margin:0 0 14px">' . $L['intro'] . ' <b>' . mail_esc($per) . '</b>.</p>';
  if ($lg !== 'hy') { $h = str_replace('։</p>', ',</p>', $h); }
  if (!$C['rows']) { $h .= '<p style="margin:0 0 14px;padding:12px 14px;border-radius:12px;background:#FBF5E6">' . $L['none'] . '</p>'; }
  else {
    $marg = $T['rev'] > 0 ? round($T['prof'] / $T['rev'] * 100) . '%' : '—';
    $h .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="6" style="margin:0 0 6px"><tr>' . $kp($L['cost'], $T['cost'], $Q['cost']) . $kp($L['rev'] . ($T['priced'] ? '' : '*'), $T['rev'], $Q['rev']) . $kp($L['prof'], $T['prof'], $Q['prof'], true) . '</tr></table>';
    $h .= '<p style="margin:0 0 14px;font-size:13px;color:#6B756F">' . $L['marg'] . ': <b>' . $marg . '</b> · ' . $L['units'] . ': <b>' . (float) $T['units'] . '</b> · % — ' . $pvL . '</p>';
    $h .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin:0 0 10px"><tr><th style="' . $th . '">' . $L['prod'] . '</th><th style="' . $th . '">' . $L['qty'] . '</th><th style="' . $th . ';text-align:right">' . $L['cost'] . '</th><th style="' . $th . ';text-align:right">' . $L['rev'] . '</th><th style="' . $th . ';text-align:right">' . $L['prof'] . '</th></tr>';
    foreach ($C['rows'] as $r) { $q = []; if ($r['pk']) { $q[] = (float) $r['pk'] . ' ' . $L['pk']; } if ($r['pc']) { $q[] = (float) $r['pc'] . ' ' . $L['pc']; }
      $h .= '<tr><td style="' . $td . '"><b>' . mail_esc($r['n']) . '</b></td><td style="' . $td . '">' . implode('<br>', $q) . '</td><td style="' . $td . ';text-align:right">' . $mo($r['cost']) . '</td><td style="' . $td . ';text-align:right">' . ($r['priced'] ? $mo($r['rev']) : '—') . '</td><td style="' . $td . ';text-align:right;color:' . (($r['prof'] ?? 0) >= 0 ? '#2F7A55' : '#B23A2E') . '">' . ($r['prof'] === null ? '—' : $mo($r['prof'])) . '</td></tr>'; }
    $h .= '<tr><td style="' . $td . ';font-weight:700" colspan="2">' . $L['tot'] . '</td><td style="' . $td . ';text-align:right;font-weight:700">' . $mo($T['cost']) . '</td><td style="' . $td . ';text-align:right;font-weight:700">' . $mo($T['rev']) . '</td><td style="' . $td . ';text-align:right;font-weight:700">' . $mo($T['prof']) . '</td></tr></table>';
    if (!$T['priced']) { $h .= '<p style="margin:0 0 10px;font-size:12.5px;color:#6B756F">' . $L['star'] . '</p>'; }
    $h .= '<p style="margin:0 0 10px;font-size:12.5px;color:#6B756F">' . $L['csv'] . '</p>';
  }
  $h .= '<p style="margin:14px 0 8px"><a href="https://nectarofarmenia.com/PartnerAccount.dc.html#stats" style="display:inline-block;background:#1D5545;color:#fff;text-decoration:none;font-weight:700;padding:12px 22px;border-radius:12px">📈 ' . $L['open'] . '</a></p><p style="margin:0;font-size:12.5px;color:#6B756F">' . $L['off'] . '</p>';
  $att = [];
  if ($C['rows']) { $f = fopen('php://temp', 'r+'); fwrite($f, "\xEF\xBB\xBF"); fputcsv($f, [$L['prod'], $L['pk'], $L['pc'], $L['cost'], $L['rev'], $L['prof']], ',', '"', '');
    foreach ($C['rows'] as $r) { fputcsv($f, [$r['n'], (float) $r['pk'], (float) $r['pc'], round($r['cost'], 2), $r['priced'] ? round($r['rev'], 2) : '', $r['prof'] === null ? '' : round($r['prof'], 2)], ',', '"', ''); }
    fputcsv($f, [$L['tot'], '', '', round($T['cost'], 2), round($T['rev'], 2), round($T['prof'], 2)], ',', '"', ''); rewind($f); $csv = stream_get_contents($f); fclose($f);
    $att[] = ['name' => 'Nectar-report-' . ($kind === 'm' ? sprintf('%d-%02d', $y, $m + 1) : $y) . '.csv', 'type' => 'text/csv; charset=UTF-8', 'data' => $csv]; }
  $e = null; $ok = smtp_send($m0, $to, '📈 ' . $title . ' — Nectar of Armenia', mail_tpl($title, $h, $lg === 'hy' ? 'hy' : 'en'), $e, $att);
  return [$ok, $ok ? $to : (string) $e];
}
function strep_tick($db) { // after 8:00 LA on the 1st: last month's report; on Jan 1 also last year's
  $now = new DateTime('now', new DateTimeZone('America/Los_Angeles')); if ((int) $now->format('j') !== 1 || (int) $now->format('G') < 8) { return ['skip' => 'day']; }
  $pv = (clone $now)->modify('first day of last month'); $pY = (int) $pv->format('Y'); $pM = (int) $pv->format('n') - 1; $ym = $pv->format('Y-m');
  $rows = $db->query("SELECT k, v FROM nofa_kv WHERE k LIKE '__strep|%'")->fetchAll(PDO::FETCH_ASSOC); $n = 0; $sent = [];
  foreach ($rows as $row) { if ($n >= 15) { break; } $R = json_decode($row['v'], true); if (!is_array($R)) { continue; } $em = substr($row['k'], 8); $ch = false;
    if (!empty($R['on']['m']) && ($R['lastM'] ?? '') !== $ym) { $r = strep_send($db, $em, $R, 'm', $pY, $pM); $R['lastM'] = $ym; $R['logM'] = [gmdate('c'), $r[0], $r[1]]; $ch = true; $n++; if ($r[0]) { $sent[] = $em . ' m'; } }
    if (!empty($R['on']['y']) && (int) $now->format('n') === 1 && (int) ($R['lastY'] ?? 0) !== $pY) { $r = strep_send($db, $em, $R, 'y', $pY, null); $R['lastY'] = $pY; $R['logY'] = [gmdate('c'), $r[0], $r[1]]; $ch = true; $n++; if ($r[0]) { $sent[] = $em . ' y'; } }
    if ($ch) { kv_put($db, $row['k'], json_encode($R, JSON_UNESCAPED_UNICODE)); } }
  return ['sent' => $sent];
}
// ---- "Notify me" for items that are coming soon: one email/SMS when packs appear on the site ----
function notify_tick($db) {
  $R = json_decode((kv_get($db, '__notify') ?: ['v' => '[]'])['v'], true) ?: []; if (!$R) { return ['n' => 0]; }
  $S = json_decode((kv_get($db, 'noa-stock') ?: ['v' => 'null'])['v'], true); $SO = json_decode((kv_get($db, 'noa-soldout') ?: ['v' => '[]'])['v'], true) ?: [];
  if (!is_array($S)) { return ['n' => 0]; } $N = ['Gata', 'Khash', 'Khash Broth', 'Khash Set', 'Khinkali', 'Pelmeni', 'Blinchik', 'Mijukov Kufta', 'Chicken Kiev', 'Chicken Cutlets', 'Beef Cutlets']; $NH = pn_names();
  $m = mail_cfg($db); $c = sms_conf($db); $sent = 0; $ch = false;
  foreach ($R as $k => $r) { if (!empty($r['done'])) { continue; } $i = (int) ($r['i'] ?? -1); if ($i < 0 || $i > 10 || (float) ($S[$i] ?? 0) <= 0 || !empty($SO[$i])) { continue; }
    $hy = ($r['l'] ?? '') === 'hy'; $nm = $hy ? $NH[$i] : $N[$i]; $u = 'https://nectarofarmenia.com/Main.dc.html#shop'; $ok = false;
    if (!empty($r['em']) && !empty($m['user'])) { $e = null; $ok = smtp_send($m, $r['em'], $hy ? ('Արդեն վաճառքում է՝ ' . $nm) : ($nm . ' is now available'), mail_tpl($hy ? 'Արդեն վաճառքում է' : 'Now available', '<p style="font-size:15px;margin:0 0 14px">' . ($hy ? 'Դուք խնդրել էիք տեղեկացնել. <b>' . mail_esc($nm) . '</b> արդեն հասանելի է պատվերի համար։' : 'You asked us to let you know: <b>' . mail_esc($nm) . '</b> is now available to order.') . '</p><p style="margin:0"><a href="' . $u . '" style="display:inline-block;background:#1D5545;color:#F7F3EA;padding:12px 22px;border-radius:999px;text-decoration:none;font-weight:bold">' . ($hy ? 'Պատվիրել' : 'Order now') . '</a></p>', $hy ? 'hy' : 'en'), $e) || $ok; }
    if (!empty($r['sms']) && !empty($r['ph']) && !empty($c['key'])) { $to = sms_e164($r['ph']); if ($to !== '') { $e = null; $ok = sms_one($c, $to, $hy ? ('Nectar of Armenia: արդեն վաճառքում է՝ ' . $nm . '։ nectarofarmenia.com STOP՝ դադարեցնել') : ('Nectar of Armenia: ' . $nm . ' is now available. nectarofarmenia.com Reply STOP to opt out.'), $e) || $ok; } }
    $R[$k]['done'] = now_ms(); $R[$k]['ok'] = $ok; $ch = true; if ($ok) { $sent++; } if ($sent >= 40) { break; } }
  if ($ch) { kv_put($db, '__notify', json_encode(array_values(array_filter($R, function ($r) { return empty($r['done']) || (int) $r['done'] > now_ms() - 90 * 86400000; })), JSON_UNESCAPED_UNICODE)); }
  return ['n' => $sent];
}
// RULE (Armen 2026-12-22): a store order that is NOT paid by 18:00 LA the day before its delivery day loses that day
// («մեղավորությունը իրենցն է»): payHold, back to waiting for the admin, the store gets an e-mail (+ SMS if opted in) with the pay link;
// after payment the admin confirms a new day. Not touched: deposit (dep), orders the admin confirmed himself without payment (admOk),
// paid, cancelled/rejected, on the way/delivered, waiting for the owner (await). Runs from sms_tick (cron every 5 min), idempotent.
function pay_hold_tick($db) {
  $tz = new DateTimeZone('America/Los_Angeles'); $now = new DateTime('now', $tz); $today = $now->format('Y-m-d'); $tom = (clone $now)->modify('+1 day')->format('Y-m-d'); $late = (int) $now->format('G') >= 18;
  $laDay = function ($iso) use ($tz) { $iso = (string) $iso; if ($iso === '') { return ''; } try { $d = new DateTime($iso); $d->setTimezone($tz); return $d->format('Y-m-d'); } catch (Throwable $e) { return ''; } };
  $CV = json_decode((kv_get($db, 'noa-cost-v2') ?: ['v' => '{}'])['v'], true) ?: []; $PROF = (array) ($CV['cprof'] ?? []);
  $ACC = json_decode((kv_get($db, 'noa-accounts') ?: ['v' => '{}'])['v'], true) ?: [];
  $OPT = json_decode((kv_get($db, '__sms_optin') ?: ['v' => '{}'])['v'], true) ?: []; $m = mail_cfg($db); $c = sms_conf($db);
  $LOG = json_decode((kv_get($db, '__payhold') ?: ['v' => '[]'])['v'], true) ?: []; $n = 0;
  foreach ($db->query("SELECT k, v FROM nofa_kv WHERE k LIKE 'noa-ws-orders|%'")->fetchAll(PDO::FETCH_ASSOC) as $row) {
    if ($row['k'] === 'noa-ws-orders|demo') { continue; } $em = strtolower(substr($row['k'], 14)); $L = json_decode($row['v'], true); if (!is_array($L)) { continue; } $ch = false;
    foreach ($L as $i => $o) { if (!is_array($o)) { continue; }
      $ap = (string) ($o['ap'] ?? ''); if (in_array($ap, ['cancelled', 'rejected'], true) || !empty($o['paid']) || !empty($o['dep']) || !empty($o['admOk']) || !empty($o['payHold']) || !empty($o['await']) || !empty($o['imported'])) { continue; }
      if ((int) ($o['st'] ?? 0) === 1 || (int) ($o['st'] ?? 0) === 2) { continue; } /* on the way / delivered */
      $d = $laDay($o['reqDate'] ?? ($o['date'] ?? '')); if ($d === '') { continue; }
      if (!(($d === $tom && $late) || $d === $today)) { continue; } /* only tomorrow after 18:00, or today — never old orders */
      $o['payHold'] = gmdate('c'); $o['holdDay'] = $d; $o['ap'] = $ap === 'approved' ? 'pending' : ($ap ?: 'pending'); $o['u'] = now_ms(); $L[$i] = $o; $ch = true; $n++;
      $no = (string) ($o['no'] ?? ''); $biz = ''; foreach ((array) $ACC as $ak => $ar) { if (is_array($ar) && strtolower((string) ($ar['email'] ?? '')) === $em && ($ar['type'] ?? '') === 'biz') { $biz = (string) ($ar['biz'] ?? ''); break; } }
      $ph = ''; foreach ($PROF as $pk => $pr) { if (is_array($pr) && strtolower((string) ($pr['em'] ?? '')) === $em && !empty($pr['phone'])) { $ph = sms_e164($pr['phone']); break; } }
      $dL = (new DateTime($d . ' 12:00:00', $tz))->format('l, M j'); $tot = (float) ($o['amt'] ?? 0); $link = 'https://nectarofarmenia.com/PartnerAccount.dc.html';
      $mok = false; $me = null;
      if (filter_var($em, FILTER_VALIDATE_EMAIL) && !preg_match('/\.pending@/i', $em) && !empty($m['user'])) {
        $inner = '<p style="margin:0 0 14px;font-size:16px">Hello' . ($biz !== '' ? ' ' . mail_esc($biz) . ' team' : '') . ',</p>'
          . '<p style="margin:0 0 14px;font-size:15px">We haven\'t received the payment for order <b>' . mail_esc($no) . '</b>' . ($tot > 0 ? ' ($' . number_format($tot, 2) . ')' : '') . ', so we can\'t deliver it on <b>' . mail_esc($dL) . '</b>. The delivery day has been removed.</p>'
          . '<p style="margin:0 0 16px"><a href="' . $link . '" style="display:inline-block;background:#1D5545;color:#ffffff;text-decoration:none;font-weight:bold;padding:12px 22px;border-radius:999px">Pay for order ' . mail_esc($no) . '</a></p>'
          . '<p style="margin:0 0 14px;font-size:15px">You can pay by card on your account page or send Zelle to <b>(515) 588-5555</b> with the order number in the memo. As soon as the payment arrives, we\'ll confirm a new delivery day.</p>'
          . '<p style="margin:0;font-size:15px">Thank you!<br>Nectar of Armenia</p>';
        $mok = smtp_send($m, $em, 'Order ' . $no . ' not paid · delivery day removed · Nectar of Armenia', mail_tpl('Waiting for your payment', $inner, 'en'), $me); }
      $sms = 'off'; if ($ph !== '' && !empty($OPT[$ph]['on']) && !empty($c['key'])) { $se = null; $sok = sms_one($c, $ph, 'Nectar of Armenia: order ' . $no . ' is not paid, so the ' . $dL . ' delivery is removed. Pay on your account page or Zelle (515) 588-5555, then we\'ll set a new day. Reply STOP to opt out.', $se); $sms = $sok ? 'sent' : ('failed: ' . substr((string) $se, 0, 80));
        $LG = json_decode((kv_get($db, '__sms_log') ?: ['v' => '[]'])['v'], true) ?: []; $LG[] = [gmdate('c'), $no, 'payhold', $sok, $sok ? '' : $se, (string) ($GLOBALS['__sms_id'] ?? '')]; kv_put($db, '__sms_log', json_encode(array_slice($LG, -100), JSON_UNESCAPED_UNICODE)); }
      $LOG[] = ['at' => gmdate('c'), 'no' => $no, 'em' => $em, 'day' => $d, 'mail' => (bool) $mok, 'mailErr' => $mok ? '' : substr((string) $me, 0, 100), 'sms' => $sms];
    }
    if ($ch) { kv_put($db, $row['k'], json_encode($L, JSON_UNESCAPED_UNICODE)); }
  }
  if ($n) { kv_put($db, '__payhold', json_encode(array_slice($LOG, -200), JSON_UNESCAPED_UNICODE)); }
  return ['n' => $n];
}
function sms_one($c, $to, $text, &$err) {
  /* Every customer text names the sender and carries opt-out words (Telnyx support 2026-12-17, issue #1050695: texts without
     «STOP» are the top cause of carrier spam filtering that still reports «delivered»; skill website-sms-deliverability) */
  $text = trim((string) $text); if (!preg_match('/^nectar of armenia/i', $text)) { $text = 'Nectar of Armenia: ' . $text; }
  if (!preg_match('/\bSTOP\b/', $text)) { $text .= ' Reply STOP to opt out.'; }
  if (($c['provider'] ?? '') === 'twilio') { $url = (getenv('NOFA_SMS_URL') ?: 'https://api.twilio.com/2010-04-01/Accounts/') . rawurlencode($c['sid']) . '/Messages.json'; $hdr = ['Authorization: Basic ' . base64_encode($c['sid'] . ':' . $c['key']), 'Content-Type: application/x-www-form-urlencoded']; $payload = http_build_query(['To' => $to, 'From' => $c['from'], 'Body' => $text]); }
  else { $url = getenv('NOFA_SMS_URL') ?: 'https://api.telnyx.com/v2/messages'; $hdr = ['Authorization: Bearer ' . $c['key'], 'Content-Type: application/json']; $payload = json_encode(['from' => $c['from'], 'to' => $to, 'text' => $text], JSON_UNESCAPED_UNICODE); }
  $code = 0; $r = false;
  if (function_exists('curl_init')) { $ch = curl_init($url); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_POST => true, CURLOPT_POSTFIELDS => $payload, CURLOPT_HTTPHEADER => $hdr]); $r = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch); }
  else { $ctx = stream_context_create(['http' => ['method' => 'POST', 'timeout' => 20, 'ignore_errors' => true, 'header' => implode("\r\n", $hdr) . "\r\n", 'content' => $payload]]); $r = @file_get_contents($url, false, $ctx); if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $mm)) { $code = (int) $mm[1]; } }
  $GLOBALS['__sms_id'] = '';
  if ($code >= 200 && $code < 300) { $jj = json_decode((string) $r, true); $GLOBALS['__sms_id'] = (string) ($jj['data']['id'] ?? $jj['sid'] ?? ''); return true; }
  $j = json_decode((string) $r, true); $err = (string) ($j['errors'][0]['detail'] ?? $j['message'] ?? ('http ' . $code)); $err = substr($err, 0, 160); return false;
}
function mail_cfg($db) { $r = kv_get($db, '__mail'); return $r ? (json_decode($r['v'], true) ?: []) : []; }
function smtp_send($m, $to, $subject, $html, &$err = null, $att = []) { // $att: [['name' => 'x.pdf', 'type' => 'application/pdf', 'data' => bytes], ...]
  $host = (string) ($m['host'] ?? 'smtp.hostinger.com'); $port = (int) ($m['port'] ?? 465); $user = (string) ($m['user'] ?? ''); $pass = (string) ($m['pass'] ?? '');
  if ($user === '' || $pass === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) { $err = 'cfg'; return false; }
  $plain = getenv('NOFA_SMTP_PLAIN') ? true : false; $fp = @stream_socket_client(($plain ? 'tcp://' : 'ssl://') . $host . ':' . $port, $en, $es, 15); if (!$fp) { $err = 'connect ' . $es; return false; }
  stream_set_timeout($fp, 15);
  $rd = function () use ($fp) { $d = ''; while (($l = fgets($fp, 515)) !== false) { $d .= $l; if (strlen($l) < 4 || $l[3] === ' ') { break; } } return $d; };
  $cmd = function ($c, $ok) use ($fp, $rd, &$err) { if ($c !== null) { fwrite($fp, $c . "\r\n"); } $r = $rd(); if (!in_array(substr($r, 0, 3), (array) $ok, true)) { $err = trim($r); return false; } return true; };
  $dom = substr(strrchr($user, '@'), 1) ?: 'localhost';
  if (!$cmd(null, '220') || !$cmd('EHLO ' . $dom, '250') || !$cmd('AUTH LOGIN', '334') || !$cmd(base64_encode($user), '334') || !$cmd(base64_encode($pass), '235') || !$cmd('MAIL FROM:<' . $user . '>', '250') || !$cmd('RCPT TO:<' . $to . '>', ['250', '251']) || !$cmd('DATA', '354')) { fclose($fp); return false; }
  $enc = function ($s) { return '=?UTF-8?B?' . base64_encode($s) . '?='; };
  $h = 'Date: ' . date('r') . "\r\nFrom: " . $enc('Nectar of Armenia') . ' <' . $user . ">\r\nTo: <" . $to . ">\r\nReply-To: <" . (preg_match('/payment|receipt|invoice|zelle|վճար|հաշիվ/iu', $subject) && !preg_match('/^(💳|⚡)/u', $subject) ? 'billing@nectarofarmenia.com' : (preg_match('/reset your password|welcome|account is ready|էջը|բարի գալուստ/iu', $subject) ? 'info@nectarofarmenia.com' : $user)) . ">\r\nSubject: " . $enc($subject) . "\r\nMessage-ID: <" . bin2hex(random_bytes(12)) . '@' . $dom . ">\r\nMIME-Version: 1.0\r\n" . ($att ? '' : "Content-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n");
  $body = chunk_split(base64_encode($html));
  if ($att) { $bd = 'nofa-' . bin2hex(random_bytes(10)); $h .= 'Content-Type: multipart/mixed; boundary="' . $bd . "\"\r\n\r\n";
    $mb = '--' . $bd . "\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . $body;
    foreach ($att as $a) { $fn = preg_replace('/[^A-Za-z0-9._-]+/', '_', (string) ($a['name'] ?? 'file')); $mb .= '--' . $bd . "\r\nContent-Type: " . ($a['type'] ?? 'application/octet-stream') . '; name="' . $fn . "\"\r\nContent-Disposition: attachment; filename=\"" . $fn . "\"\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode((string) ($a['data'] ?? ''))); }
    $body = $mb . '--' . $bd . "--\r\n"; }
  fwrite($fp, $h . $body . "\r\n.\r\n"); $ok = $cmd(null, '250'); $cmd('QUIT', ['221', '250']); fclose($fp); return $ok;
}
function mail_tpl($title, $inner, $lang = '') {
  $host = $_SERVER['HTTP_HOST'] ?? ''; if ($host === '' || preg_match('/^(127\.|localhost)/', $host)) { $host = 'nectarofarmenia.com'; } $u = 'https://' . $host;
  $hy = $lang === 'hy' || ($lang === '' && preg_match('/[\x{0531}-\x{0587}]/u', $title . $inner));
  $say = $hy ? 'Շնորհակալություն, որ ընտրում եք մեզ։ Ամեն ինչ պատրաստում ենք սիրով՝ հայկական ավանդական բաղադրատոմսերով։' : 'Thank you for choosing us. Everything is made with love, from traditional Armenian recipes.';
  $sig = $hy ? '— Շեֆ Ապրի' : '— Chef Apri';
  $f = 'font-family:Georgia,\'Times New Roman\',serif'; $g = 'font-family:Arial,Helvetica,sans-serif';
  return '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light"><meta name="supported-color-schemes" content="light"><style>u + .body .gm-s{background:#000;mix-blend-mode:screen}u + .body .gm-d{background:#000;mix-blend-mode:difference}</style><title>' . $title . '</title></head>'
  . '<body class="body" style="margin:0;padding:0;background:#F3EEE2;' . $g . ';color:#23342C;-webkit-text-size-adjust:100%"><u></u>'
  . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#F3EEE2"><tr><td align="center" style="padding:24px 10px">'
  . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;background:#FFFDF7;border-radius:22px;overflow:hidden;border:1px solid #E6DCC4">'
  // header banner: logo, areva, khinkali
  . '<tr><td style="padding:0;line-height:0;background:#1D5545"><a href="' . $u . '" style="text-decoration:none"><img src="' . $u . '/img/email/header.jpg" width="600" alt="Nectar of Armenia" style="display:block;width:100%;max-width:600px;height:auto;border:0"></a></td></tr>'
  // body
  . '<tr><td style="padding:30px 32px 8px">'
  . '<h1 style="margin:0 0 6px;' . $f . ';font-size:26px;line-height:1.25;font-weight:600;color:#1D5545">' . $title . '</h1>'
  . '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:10px 0 18px"><tr><td style="width:56px;height:3px;background:#EBA93A;border-radius:3px;font-size:0;line-height:0">&nbsp;</td></tr></table>'
  . '<div style="font-size:15.5px;line-height:1.6;color:#33403A">' . $inner . '</div></td></tr>'
  // Chef Apri speaks
  . '<tr><td style="padding:18px 24px 26px"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#FBF3E1;border:1px solid #F0DDB0;border-radius:18px"><tr>'
  . '<td width="96" valign="bottom" style="padding:12px 0 0 14px;line-height:0"><img src="' . $u . '/img/email/apri.png" width="86" alt="Chef Apri" style="display:block;width:86px;height:auto;border:0"></td>'
  . '<td valign="middle" style="padding:16px 18px 16px 12px;font-size:14.5px;line-height:1.55;color:#4A3B17"><span style="' . $f . ';font-style:italic">“' . $say . '”</span><br><b style="display:inline-block;margin-top:6px;color:#B07A1A;font-size:13.5px">' . $sig . '</b></td>'
  . '</tr></table></td></tr>'
  // footer
  . '<tr><td align="center" bgcolor="#1D5545" background="' . $u . '/img/email/g.png" style="background:#1D5545 url(' . $u . '/img/email/g.png) repeat;background-image:url(' . $u . '/img/email/g.png);padding:0;color:#CFE0D8;font-size:13px;line-height:1.7"><div class="gm-s"><div class="gm-d" style="padding:24px 22px 26px">'
  . '<img src="' . $u . '/img/email/arev.png" width="34" height="34" alt="" style="display:block;margin:0 auto 8px;border:0;opacity:.9">'
  . '<div style="' . $f . ';font-size:17px;color:#F6E3B4;font-weight:600">Nectar of Armenia Inc</div>'
  . '<div>6222 San Fernando Rd, Glendale, CA 91201</div>'
  . '<div><a href="tel:+15155885555" style="color:#F6C35A;text-decoration:none;font-weight:bold">+1 (515) 588-5555</a> · <a href="mailto:info@nectarofarmenia.com" style="color:#F6C35A;text-decoration:none">info@nectarofarmenia.com</a></div>'
  . '<div style="margin-top:12px"><a href="' . $u . '" style="color:#FFFFFF;text-decoration:none;font-weight:bold">' . ($hy ? 'Կայք' : 'Website') . '</a> &nbsp;·&nbsp; <a href="https://www.instagram.com/nectar_of_armenia/" style="color:#FFFFFF;text-decoration:none">Instagram</a> &nbsp;·&nbsp; <a href="https://www.facebook.com/profile.php?id=61574622277482" style="color:#FFFFFF;text-decoration:none">Facebook</a> &nbsp;·&nbsp; <a href="https://www.youtube.com/channel/UCgOrvhFCGnhkaffhzbVLzkg" style="color:#FFFFFF;text-decoration:none">YouTube</a></div>'
  . '</div></div></td></tr></table>'
  . '<div style="max-width:600px;padding:14px 10px 0;color:#8A8F86;font-size:11.5px;line-height:1.5">' . ($hy ? 'Այս նամակն ուղարկվել է Nectar of Armenia-ի կայքից։' : 'This email was sent by the Nectar of Armenia website.') . '</div>'
  . '</td></tr></table></body></html>';
}
function mail_esc($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function pay_mails($db, $ref, $amt) { // after a confirmed payment: receipt to the customer + notice to the owner (once)
  $pk0 = '__pushpaid|' . $ref; if (!kv_get($db, $pk0)) { kv_put($db, $pk0, '1'); push_admin($db, '💳 Վճարված պատվեր · $' . number_format((float) $amt, 2), (strpos($ref, 'INV:') === 0 ? 'Հաշիվ #' . substr($ref, 4) : (strpos($ref, 'WSO:') === 0 ? 'Մեծածախ պատվեր ' . substr($ref, 4) : $ref)) . ' · վճարումը ստացված է'); }
  $m = mail_cfg($db); if (empty($m['user'])) { return; } $pk = '__pay|' . $ref; $pr = kv_get($db, $pk); $pv = $pr ? (json_decode($pr['v'], true) ?: []) : []; if (!empty($pv['mailed'])) { return; }
  $pv['mailed'] = now_ms(); kv_put($db, $pk, json_encode($pv, JSON_UNESCAPED_UNICODE));
  $rows = ''; foreach ((array) ($pv['lines'] ?? []) as $l) { $rows .= '<tr><td style="padding:6px 0">' . mail_esc($l[0]) . ' × ' . (int) $l[1] . '</td><td style="padding:6px 0;text-align:right">$' . number_format((float) $l[2], 2) . '</td></tr>'; }
  if (!empty($pv['fee']) && strpos($ref, 'INV:') !== 0) { $rows .= '<tr><td style="padding:6px 0">Delivery</td><td style="padding:6px 0;text-align:right">$' . number_format((float) $pv['fee'], 2) . '</td></tr>'; }
  $tbl = '<table style="width:100%;border-collapse:collapse;font-size:15px">' . $rows . '<tr><td style="padding:10px 0;border-top:1px solid #E4DCC8;font-weight:bold">Total paid</td><td style="padding:10px 0;border-top:1px solid #E4DCC8;text-align:right;font-weight:bold;color:#1D5545">$' . number_format((float) $amt, 2) . '</td></tr></table>';
  $isWso = strpos($ref, 'WSO:') === 0; $isInv = strpos($ref, 'INV:') === 0 || $isWso; $label = $isWso ? ('Wholesale order ' . implode(', ', (array) ($pv['nos'] ?? []))) : ($isInv ? ('Invoice #' . ($pv['no'] ?? substr($ref, 4))) : ('Order ' . $ref));
  $extra = !$isInv ? ('<p style="margin:12px 0 0;font-size:15px">' . (($pv['fm'] ?? '') === 'pick' ? 'Pickup: 6222 San Fernando Rd, Glendale, CA 91201' : 'Delivery: ' . mail_esc($pv['addr'] ?? '')) . (!empty($pv['day']) ? '<br>Date: ' . mail_esc(substr((string) $pv['day'], 0, 10)) : '') . '</p>') : '';
  $cust = (string) ($pv['email'] ?? ''); $site = (string) ($pv['site'] ?? '');
  if (filter_var($cust, FILTER_VALIDATE_EMAIL)) { smtp_send($m, $cust, 'Payment received — ' . $label, mail_tpl('Thank you! Payment received ✓', '<p style="margin:0 0 14px;font-size:15px">' . mail_esc($label) . ' is confirmed. We are getting it ready.</p>' . $tbl . $extra . ($site ? '<p style="margin:18px 0 0"><a href="' . mail_esc($site) . '" style="display:inline-block;background:#EBA93A;color:#133B30;text-decoration:none;font-weight:bold;padding:12px 22px;border-radius:999px">View my order</a></p>' : '') . '<p style="margin:16px 0 0;color:#6B756F;font-size:13px">Questions? Reply to this email or call +1 (515) 588-5555.</p>')); }
  $own = (string) ($m['notify'] ?? $m['user']); if (filter_var($own, FILTER_VALIDATE_EMAIL)) { smtp_send($m, $own, '💳 New payment $' . number_format((float) $amt, 2) . ' — ' . $label, mail_tpl('New payment received', '<p style="margin:0 0 14px;font-size:15px"><b>' . mail_esc($label) . '</b><br>' . mail_esc($pv['name'] ?? '') . ' · ' . mail_esc($cust) . ' · ' . mail_esc($pv['phone'] ?? '') . '</p>' . $tbl . $extra)); }
}
function links_get($db) { return json_decode((kv_get($db, '__links') ?: ['v' => '{}'])['v'], true) ?: []; }
function nofa_docs() { return ['0' => ['f' => __DIR__ . '/private/usda-grant-of-inspection.pdf', 'no' => 'M3874+P3874', 'exp' => ''], '1' => ['f' => __DIR__ . '/private/glendale-business-registration.pdf', 'no' => 'BRC-003767-2025', 'exp' => '2027-05-14'], '2' => ['f' => __DIR__ . '/private/cdtfa-sellers-permit.pdf', 'no' => '261389408-00001', 'exp' => ''], '3' => ['f' => __DIR__ . '/private/cdph-processed-food-registration.pdf', 'no' => '126550', 'exp' => '2027-10-06'], '4' => ['f' => __DIR__ . '/private/coi-general-liability.pdf', 'no' => 'CSB-00274061-01', 'exp' => '2027-05-05']]; }
function doc_secret($db) { $r = kv_get($db, '__docsec'); if ($r && strlen($r['v']) >= 32) { return $r['v']; } $k = bin2hex(random_bytes(32)); kv_put($db, '__docsec', $k); return $k; }
function hit_src($ref, $s, $ua) { // which platform a visit came from (Instagram, Facebook, Google, ...)
  $s = strtolower((string) $s); $ref = strtolower((string) $ref); $ua = (string) $ua; $us = ''; if (preg_match('/source=([a-z0-9._-]+)/', $s, $m)) { $us = $m[1]; }
  if (strpos($s, 'gclid') !== false || preg_match('/(cpc|ppc|paid)/', $s) && preg_match('/google/', $us)) { return 'gads'; }
  if ($us !== '') { if (preg_match('/^(ig|insta)/', $us)) { return 'ig'; } if (preg_match('/^(fb|facebook|meta)/', $us)) { return 'fb'; } if (strpos($us, 'google') !== false) { return 'google'; } if (strpos($us, 'yelp') !== false) { return 'yelp'; } if (strpos($us, 'tiktok') !== false) { return 'tiktok'; } if (preg_match('/mail|newsletter/', $us)) { return 'email'; } if (preg_match('/qr|card|flyer|print/', $us)) { return 'qr'; } }
  if (preg_match('/Instagram/i', $ua) || strpos($ref, 'instagram') !== false || strpos($s, 'igsh') !== false) { return 'ig'; }
  if (preg_match('/FBAN|FBAV|FB_IAB|FBIOS/i', $ua) || preg_match('/(^|\.)(facebook\.com|fb\.com|fb\.me|messenger\.com)$/', $ref) || strpos($s, 'fbclid') !== false) { return 'fb'; }
  if ($ref === '') { return 'direct'; }
  if (preg_match('/(^|\.)google\./', $ref)) { return 'google'; } if (preg_match('/bing\.|yahoo\.|duckduckgo|ecosia|yandex|baidu/', $ref)) { return 'search'; }
  if (strpos($ref, 'yelp') !== false) { return 'yelp'; } if (strpos($ref, 'tiktok') !== false) { return 'tiktok'; } if (preg_match('/youtube|youtu\.be/', $ref)) { return 'youtube'; }
  if (preg_match('/chatgpt|openai|perplexity|claude\.ai|gemini|copilot/', $ref)) { return 'ai'; } if (preg_match('/mail\.|outlook|gmail/', $ref)) { return 'email'; }
  return 'site';
}
function geo_dir() { $d = dirname(__DIR__, 2) . '/nofa-geo'; if (!is_dir($d)) { @mkdir($d, 0750, true); } if (is_dir($d) && is_writable($d)) { return $d; }
  $d = __DIR__ . '/.geo'; if (!is_dir($d)) { @mkdir($d, 0750, true); @file_put_contents($d . '/.htaccess', "Require all denied\nDeny from all\n"); } return $d; }
function geo_db($kind) { static $R = []; if (array_key_exists($kind, $R)) { return $R[$kind]; } $f = geo_dir() . '/dbip-' . $kind . '-lite.mmdb'; $R[$kind] = null;
  if (is_file($f)) { try { require_once __DIR__ . '/nofa-mmdb.php'; $R[$kind] = new NofaMmdb($f); } catch (Throwable $e) { $R[$kind] = null; } } return $R[$kind]; }
// Privacy (Armen 2026-12-25, option A): country/city come from the free DB-IP Lite database kept ON OUR SERVER (refreshed monthly by
// geo_db_update from the 5-minute cron). The visitor's IP is never sent to another company. Data: IP Geolocation by DB-IP (CC BY 4.0).
function geo_ip($db, $ip) { // country/city of a visitor's IP, cached 14 days by a hash (the IP itself is never stored)
  if ($ip === '' || preg_match('/^(127\.|10\.|192\.168\.|::1$)/', $ip)) { return ['cc' => '', 'c' => '', 'ci' => '', 'rg' => '']; }
  $hk = '__geo|' . substr(hash('sha256', 'nofa-geo|' . $ip), 0, 24); $r = kv_get($db, $hk);
  if ($r) { $g = json_decode($r['v'], true); if (is_array($g) && ($g['t'] ?? 0) > time() - 14 * 86400 && !empty($g['loc'])) { return $g; } }
  $city = geo_db('city'); if (!$city) { return ['cc' => '', 'c' => '', 'ci' => '', 'rg' => '']; } // database not downloaded yet: nothing, and nothing leaves the server
  $g = ['cc' => '', 'c' => '', 'ci' => '', 'rg' => '', 'org' => '', 'dc' => 0, 'loc' => 1, 't' => time()];
  try { $j = $city->get($ip); if (is_array($j)) { $g['cc'] = (string) ($j['country']['iso_code'] ?? ''); $g['c'] = (string) ($j['country']['names']['en'] ?? ''); $g['ci'] = (string) ($j['city']['names']['en'] ?? ''); $g['rg'] = (string) ($j['subdivisions'][0]['names']['en'] ?? ''); } } catch (Throwable $e) {}
  $asn = geo_db('asn'); if ($asn) { try { $a = $asn->get($ip); $org = is_array($a) ? (string) ($a['autonomous_system_organization'] ?? '') : ''; $g['org'] = mb_substr($org, 0, 80);
    $g['dc'] = (int) (bool) preg_match('/amazon|aws|google cloud|google llc|microsoft|azure|digitalocean|ovh|hetzner|linode|akamai|m247|datacamp|leaseweb|choopa|vultr|contabo|scaleway|oracle|alibaba|tencent|hosting|server|cloud|data ?cent|colo|ionos|godaddy|hostinger|cdn77|quadranet|psychz|zenlayer|g-core|stark|clouvider|pulsant|iomart|ukfast|redstation|fasthosts/i', $org); } catch (Throwable $e) {} }
  kv_put($db, $hk, json_encode($g, JSON_UNESCAPED_UNICODE)); return $g;
}
// Monthly download of DB-IP Lite (city ~120 MB gz, ASN ~10 MB gz) into geo_dir(); tried at most every 6 h until it works, then once a month.
function geo_db_update($db, $force = false) {
  $st = json_decode((kv_get($db, '__geo_db') ?: ['v' => '{}'])['v'], true) ?: []; $dir = geo_dir(); $have = is_file($dir . '/dbip-city-lite.mmdb');
  $fresh = $have && ($st['ok'] ?? 0) > time() - 32 * 86400; if (!$force && ($fresh || ($st['try'] ?? 0) > time() - 6 * 3600)) { return $st + ['skip' => 1]; }
  $st['try'] = time(); kv_put($db, '__geo_db', json_encode($st)); @set_time_limit(900); @ignore_user_abort(true);
  $res = []; $ok = true;
  foreach (['asn', 'city'] as $k) { $done = false; foreach ([0, 1] as $back) { $m = (new DateTime('first day of this month'))->modify('-' . $back . ' month')->format('Y-m');
      $url = 'https://download.db-ip.com/free/dbip-' . $k . '-lite-' . $m . '.mmdb.gz'; $gz = $dir . '/' . $k . '.gz.part'; $tmp = $dir . '/' . $k . '.mmdb.part';
      $fh = @fopen($gz, 'wb'); if (!$fh) { break; } $ch = curl_init($url); curl_setopt_array($ch, [CURLOPT_FILE => $fh, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 600, CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_FAILONERROR => true, CURLOPT_USERAGENT => 'nectarofarmenia.com geo update']);
      $okc = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch); fclose($fh);
      if (!$okc || $code !== 200) { @unlink($gz); $res[$k] = 'http ' . $code . ' ' . $m; continue; }
      $in = @gzopen($gz, 'rb'); $out = @fopen($tmp, 'wb'); if (!$in || !$out) { $res[$k] = 'gz'; break; } while (!gzeof($in)) { fwrite($out, gzread($in, 1 << 20)); } gzclose($in); fclose($out); @unlink($gz);
      try { require_once __DIR__ . '/nofa-mmdb.php'; $t = new NofaMmdb($tmp); $probe = $t->get('8.8.8.8'); if (!is_array($probe)) { throw new RuntimeException('probe'); } unset($t); } catch (Throwable $e) { @unlink($tmp); $res[$k] = 'bad file'; break; }
      @rename($tmp, $dir . '/dbip-' . $k . '-lite.mmdb'); $res[$k] = 'ok ' . $m . ' ' . round(filesize($dir . '/dbip-' . $k . '-lite.mmdb') / 1048576) . ' MB'; $done = true; break; }
    if (!$done) { $ok = false; } }
  if ($ok) { $st['ok'] = time(); } $st['res'] = $res; kv_put($db, '__geo_db', json_encode($st)); return $st;
}
function sec_log($db, $type, $alertAt = 0) { // security events by day for the agent; push alert to the owner when a burst happens
  try { $tz = new DateTimeZone('America/Los_Angeles'); $d = (new DateTime('now', $tz))->format('Y-m-d'); $r = kv_get($db, '__sec'); $S = $r ? (json_decode($r['v'], true) ?: []) : [];
    $S[$d][$type] = ($S[$d][$type] ?? 0) + 1; if (count($S) > 45) { ksort($S); $S = array_slice($S, -40, null, true); } kv_put($db, '__sec', json_encode($S));
    if ($alertAt > 0) { $wk = '__secw|' . $type; $w = kv_get($db, $wk); $W = $w ? (json_decode($w['v'], true) ?: []) : []; $W = array_values(array_filter((array) ($W['t'] ?? []), function ($t) { return $t > time() - 900; })); $W[] = time(); $last = (int) (($w ? (json_decode($w['v'], true) ?: []) : [])['al'] ?? 0);
      $al = $last; if (count($W) >= $alertAt && $last < time() - 3600) { $al = time(); $TT = ['admin_login_fail' => 'Ադմինի մուտքի անհաջող փորձեր', 'cust_login_fail' => 'Հաճախորդների մուտքի անհաջող փորձեր', 'submit_reject' => 'Կասկածելի տվյալների ուղարկում', 'agent_auth_fail' => 'Ագենտի բանալու սխալ փորձեր']; push_admin($db, '🛡 Անվտանգություն · ' . ($TT[$type] ?? $type), count($W) . ' փորձ վերջին 15 րոպեում։ Կայքը արգելափակել է դրանք. ստուգեք Ագենտ բաժինը։', 'Admin.dc.html#agent'); }
      kv_put($db, $wk, json_encode(['t' => $W, 'al' => $al])); } } catch (Throwable $e) {}
}
// Warehouse → Chef Apri, done by the server itself whenever the stock keys change (no admin page needs to be open).
// Same shape as the admin page's push: 11 fixed products, packs + loose pieces + pieces per pack.
// Chef Apri lots (packed boxes): each new or changed lot adds/removes boxes in noa-stock once; noa-apri-lots remembers lot id → packs counted
function apri_lots_apply($db, $lots) {
  $r0 = kv_get($db, 'noa-apri-lots'); $AL = $r0 ? (json_decode($r0['v'], true) ?: []) : null; $first = !is_array($AL); if ($first) { $AL = []; }
  $S = json_decode((kv_get($db, 'noa-stock') ?: ['v' => 'null'])['v'], true); if (!is_array($S) || count($S) !== 11) { $S = array_fill(0, 11, 0); }
  $P = [12, 1, 1, 1, 10, 35, 10, 10, 6, 6, 6]; $it0 = apri_stock_items($db); if ($it0) { foreach ($it0 as $x) { $P[$x['i']] = max(1, (float) $x['perPack']); } }
  $chS = false; $chA = $first;
  foreach ((array) $lots as $lt) { if (!is_array($lt) || empty($lt['id']) || ($lt['type'] ?? '') === 'bulk') { continue; } $id = (string) $lt['id']; $n = (int) round((float) ($lt['packs'] ?? 0)); $pi = apri_idx($lt['name'] ?? '');
    if ($first) { $AL[$id] = $n; continue; } if ($pi < 0 || $P[$pi] <= 1) { if (!array_key_exists($id, $AL)) { $AL[$id] = $n; $chA = true; } continue; }
    $prev = array_key_exists($id, $AL) ? (int) $AL[$id] : 0; $dn = $n - $prev; if (!$dn) { continue; }
    $S[$pi] = max(0, (float) ($S[$pi] ?? 0) + $dn); $AL[$id] = $n; $chS = true; $chA = true; stock_log($db, 'lot:' . substr($id, 0, 8), [[$pi, $dn, 0]]); }
  if ($chA) { kv_put($db, 'noa-apri-lots', json_encode($AL ?: new stdClass())); } if ($chS) { kv_put($db, 'noa-stock', json_encode(array_values($S))); apri_stock_sync($db); }
  return $chS;
}
function apri_stock_items($db) {
  $S = json_decode((kv_get($db, 'noa-stock') ?: ['v' => 'null'])['v'], true); if (!is_array($S) || count($S) !== 11) { return null; }
  $L = json_decode((kv_get($db, 'noa-stock-pcs') ?: ['v' => 'null'])['v'], true); if (!is_array($L) || count($L) !== 11) { $L = array_fill(0, 11, 0); }
  $P = [12, 1, 1, 1, 10, 35, 10, 10, 6, 6, 6]; $C = json_decode((kv_get($db, 'noa-cost-v2') ?: ['v' => '{}'])['v'], true) ?: [];
  $idm = ['gata' => 0, 'khinkali' => 4, 'pelmeni' => 5, 'blinchik' => 6, 'kufta' => 7, 'kiev' => 8, 'chcut' => 9, 'beefcut' => 10];
  foreach ((array) ($C['prod'] ?? []) as $pp) { $id = $pp['id'] ?? ''; if (isset($idm[$id]) && (float) ($pp['packPcs'] ?? 0) > 0) { $P[$idm[$id]] = (float) $pp['packPcs']; } }
  $N = ['Գաթա', 'Խաշ', 'Խաշի արգանակ', 'Խաշի հավաքածու', 'Խինկալի', 'Պելմենի', 'Բլինչիկ', 'Միջուկով քուֆթա', 'Կիևյան կոտլետ', 'Հավի կոտլետ', 'Տավարի կոտլետ'];
  $it = []; for ($i = 0; $i < 11; $i++) { $it[] = ['i' => $i, 'name' => $N[$i], 'packs' => (float) ($S[$i] ?? 0), 'loose' => (float) ($L[$i] ?? 0), 'perPack' => $P[$i]]; }
  return $it;
}
function apri_stock_sync($db, $force = false) {
  $t = kv_get($db, '__apri_token'); if (!$t) { return false; }
  $it = apri_stock_items($db); if ($it === null) { return false; }
  $key = md5(json_encode($it)); $last = kv_get($db, '__apri_stock_last'); if (!$force && $last && $last['v'] === $key) { return true; }
  $r = apri_rpc('nofa_push_stock', ['p_token' => $t['v'], 'p_data' => ['at' => gmdate('c'), 'items' => $it]], $code);
  if ($r === false || $code >= 400) { return false; }
  kv_put($db, '__apri_stock_last', $key); return true;
}
function kv_put($db, $k, $v) { $t = now_ms(); $s = $db->prepare('REPLACE INTO nofa_kv (k, v, t) VALUES (?, ?, ?)'); $s->execute([$k, $v, $t]); return $t; }

// One-time price update (Nov 10, already applied once): gata unpackaged $1.50/piece; pelmeni packaged only. Its old pelmeni $22 was replaced by __mig_pel3.
// PELMENI PRICE (confirmed by Armen 2026-12-15): wholesale $24, retail $32 per pack. Do not report this as a mismatch.
$__c = kv_get($db, 'noa-cost-v2');
if ($__c) { $__v = json_decode($__c['v'], true); if (is_array($__v) && empty($__v['prNov10']) && !empty($__v['prod']) && is_array($__v['prod'])) {
  foreach ($__v['prod'] as &$__p) { if (!is_array($__p) || !isset($__p['id'])) { continue; } if (!isset($__p['pr']) || !is_array($__p['pr'])) { $__p['pr'] = [0, 0, 0, 0]; } while (count($__p['pr']) < 4) { $__p['pr'][] = 0; }
    if ($__p['id'] === 'gata') { $__p['pr'][3] = 1.5; }
    if ($__p['id'] === 'pelmeni') { $__p['pr'][3] = 0; $__p['noBulk'] = true; /* no price here any more: this block ran again when an old sheet came back and put pelmeni wholesale back to $22 */ } }
  unset($__p); $__v['prNov10'] = 1; kv_put($db, 'noa-cost-v2', json_encode($__v, JSON_UNESCAPED_UNICODE)); } }
// One-time payment details update (Nov 10): Zelle by phone only; Bank of America routing numbers (public bank numbers). The account number is entered by the owner in Admin → Settings.
$__c = kv_get($db, 'noa-paycfg'); $__v = $__c ? (json_decode($__c['v'], true) ?: []) : [];
if (empty($__v['payNov10'])) {
  if (empty($__v['zelle']) || strpos((string) $__v['zelle'], '@') !== false) { $__v['zelle'] = !empty($__v['zphone']) ? $__v['zphone'] : '+1 (515) 588 5555'; }
  if (empty($__v['zphone'])) { $__v['zphone'] = $__v['zelle']; }
  if (empty($__v['bank'])) { $__v['bank'] = 'Bank of America'; }
  if (empty($__v['acctName'])) { $__v['acctName'] = 'Nectar of Armenia Inc'; }
  if (empty($__v['routing'])) { $__v['routing'] = '121000358'; }
  if (empty($__v['wireRouting'])) { $__v['wireRouting'] = '026009593'; }
  $__v['payNov10'] = 1; kv_put($db, 'noa-paycfg', json_encode($__v, JSON_UNESCAPED_UNICODE));
}
// Armen 2026-12-18: Bank of America is closing all accounts; Nectar now banks with Chase (California). Zelle stays (515) 588-5555 (registered on Chase).
// Public Chase numbers: ACH 322271627, wire 021000021. The old BofA account number is removed (backup in nofa_backup); the owner types the new
// Chase account number himself in Admin → Settings. Until then invoices and the partner page show Zelle only (no bank block without an account number).
if (!kv_get($db, '__mig_chase1218')) { $__c2 = kv_get($db, 'noa-paycfg'); $__w = $__c2 ? (json_decode($__c2['v'], true) ?: []) : [];
  if ($__c2) { try { $db->prepare('INSERT INTO nofa_backup (k, v, t) VALUES (?, ?, ?)')->execute(['noa-paycfg', $__c2['v'], now_ms()]); } catch (Throwable $e) {} }
  $__w['bank'] = 'JPMorgan Chase Bank, N.A.'; $__w['routing'] = '322271627'; $__w['wireRouting'] = '021000021'; $__w['bankAddr'] = ''; $__w['acct'] = '';
  if (empty($__w['acctName'])) { $__w['acctName'] = 'Nectar of Armenia Inc'; }
  kv_put($db, 'noa-paycfg', json_encode($__w, JSON_UNESCAPED_UNICODE)); kv_put($db, '__mig_chase1218', 'set'); }

switch ($a) {
  case 'login':
    $b = body(); $pw = (string) ($b['pw'] ?? '');
    $ip = substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 64); $fk = '__alfail|' . $ip; $fr = kv_get($db, $fk); $fv = $fr ? (json_decode($fr['v'], true) ?: []) : [];
    $fv = array_values(array_filter((array) $fv, function ($t) { return $t > now_ms() - 900000; })); if (count($fv) >= 8) { sec_log($db, 'admin_login_blocked'); out(['ok' => false, 'err' => 'rate'], 429); }
    $apw = kv_get($db, '__adminpw'); $okpw = $pw !== '' && (password_verify($pw, (string) ($cfg['admin_hash'] ?? '')) || ($apw && password_verify($pw, (string) $apw['v'])));
    if ($okpw) { session_regenerate_id(true); $_SESSION['nofa_admin'] = 1; if ($fv) { kv_put($db, $fk, '[]'); } adm_tok_set($db); out(['ok' => true]); }
    $fv[] = now_ms(); kv_put($db, $fk, json_encode($fv)); sec_log($db, 'admin_login_fail', 5); sleep(1); out(['ok' => false, 'err' => 'bad_password'], 401);
  case 'cpw_set': // customer: set or change the account password (needs the account token)
    $b = body(); $em = strtolower(trim((string) ($b['em'] ?? ''))); $tok = (string) ($b['tok'] ?? ''); $pw = (string) ($b['pw'] ?? '');
    if (!preg_match('/^[^@\s]+@[^@\s]+\.[^@\s]+$/', $em) || strlen($tok) < 16 || strlen($pw) < 8 || strlen($pw) > 200) { out(['ok' => false, 'err' => 'bad'], 400); }
    $k = '__cpw|' . $em; $old = kv_get($db, $k); $old = $old ? (json_decode($old['v'], true) ?: []) : [];
    if (!$old) { $ip = substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 64); $rk = '__cpwr|' . $ip; $rr = kv_get($db, $rk); $rv = $rr ? (json_decode($rr['v'], true) ?: []) : []; $rv = array_values(array_filter((array) $rv, function ($t) { return $t > now_ms() - 3600000; })); if (count($rv) >= 10) { out(['ok' => false, 'err' => 'rate'], 429); } $rv[] = now_ms(); kv_put($db, $rk, json_encode($rv)); }
    if ($old) { if (!hash_equals((string) ($old['tok'] ?? ''), $tok)) { out(['ok' => false, 'err' => 'exists'], 403); } }
    else { /* 2026-12-23 (security agent 🔴, Armen chose A): an account that already exists here (e.g. one the admin made for a
         store) and has no password yet is NOT claimable by whoever knows its email. Only the device that registered it (same
         account token) may set the first password; everyone else gets a set-password link by email (pw_reset_req → pw_reset_do). */
      $A = json_decode((kv_get($db, 'noa-accounts') ?: ['v' => '{}'])['v'], true) ?: []; foreach ($A as $key => $rec) { if (is_array($rec) && strtolower((string) ($rec['email'] ?? '')) === $em && (empty($rec['tok']) || !hash_equals((string) $rec['tok'], $tok))) { sec_log($db, 'cpw_claim_block', 0); out(['ok' => false, 'err' => 'claim'], 403); } } }
    $acc = []; foreach ((array) ($b['acc'] ?? []) as $key => $rec) { $key = strtolower((string) $key); if (is_array($rec) && strpos($key, $em . '|') === 0 && count($acc) < 4) { unset($rec['pw'], $rec['pass']); $acc[$key] = $rec; } }
    if (!$acc && !empty($old['acc'])) { $acc = $old['acc']; }
    kv_put($db, $k, json_encode(['h' => password_hash($pw, PASSWORD_DEFAULT), 'tok' => $tok, 'acc' => $acc, 't' => now_ms()], JSON_UNESCAPED_UNICODE));
    if (!$old) { $m = mail_cfg($db); if (!empty($m['user']) && !empty($m['pass'])) { // welcome email for a brand-new account (once per email)
      $first = ''; foreach ($acc as $rec) { if (!empty($rec['first'])) { $first = (string) $rec['first']; break; } }
      $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'); $host = ($https ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'nectarofarmenia.com'); $base = $host . rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/api/api.php')), '/');
      $hy = (($b['lang'] ?? 'hy') === 'hy'); $btn = '<p style="margin:22px 0 0"><a href="' . mail_esc($base . '/Account.dc.html') . '" style="display:inline-block;background:#EBA93A;color:#133B30;padding:14px 30px;border-radius:999px;text-decoration:none;font-weight:700;font-size:16px;border-bottom:3px solid #C98A1E">' . ($hy ? 'Մուտք գործել իմ էջ →' : 'Go to my account →') . '</a></p>';
      $inner = $hy ? '<p style="margin:0 0 12px;font-size:16px">Բարև' . ($first !== '' ? ' ' . mail_esc($first) : '') . ',</p><p style="margin:0 0 14px">Ուրախ ենք ձեզ տեսնել մեր ընտանիքում։ Ձեր հաշիվը <b>Nectar of Armenia</b>-ում պատրաստ է։</p><table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:4px 0 6px"><tr><td width="34" valign="top" style="font-size:20px;padding:6px 0">🛒</td><td style="padding:6px 0;font-size:15px;color:#33403A">Պատվիրեք մի քանի կտտոցով՝ հասցեն ու տվյալները պահված են։</td></tr><tr><td width="34" valign="top" style="font-size:20px;padding:6px 0">🚚</td><td style="padding:6px 0;font-size:15px;color:#33403A">Առաքում մինչև 48 ժամում կամ անվճար վերցնել Գլենդելից։</td></tr><tr><td width="34" valign="top" style="font-size:20px;padding:6px 0">📦</td><td style="padding:6px 0;font-size:15px;color:#33403A">Հետևեք պատվերին և տեսեք ձեր բոլոր պատվերները մեկ տեղում։</td></tr></table>' . $btn . '<p style="font-size:12.5px;color:#7A817C;margin:18px 0 0">Եթե դուք չեք գրանցվել, պարզապես անտեսեք այս նամակը կամ զանգահարեք +1 (515) 588-5555։</p>'
        : '<p style="margin:0 0 12px;font-size:16px">Hello' . ($first !== '' ? ' ' . mail_esc($first) : '') . ',</p><p style="margin:0 0 14px">We are glad to welcome you to our family. Your <b>Nectar of Armenia</b> account is ready.</p><table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:4px 0 6px"><tr><td width="34" valign="top" style="font-size:20px;padding:6px 0">🛒</td><td style="padding:6px 0;font-size:15px;color:#33403A">Order in a few taps — your address and details are saved.</td></tr><tr><td width="34" valign="top" style="font-size:20px;padding:6px 0">🚚</td><td style="padding:6px 0;font-size:15px;color:#33403A">Delivery within 48 hours, or free pickup in Glendale.</td></tr><tr><td width="34" valign="top" style="font-size:20px;padding:6px 0">📦</td><td style="padding:6px 0;font-size:15px;color:#33403A">Track your order and see all your orders in one place.</td></tr></table>' . $btn . '<p style="font-size:12.5px;color:#7A817C;margin:18px 0 0">If you did not sign up, just ignore this email or call +1 (515) 588-5555.</p>';
      $e = null; @smtp_send($m, $em, $hy ? 'Բարի գալուստ Nectar of Armenia' : 'Welcome to Nectar of Armenia', mail_tpl($hy ? 'Բարի գալուստ 🌿' : 'Welcome 🌿', $inner, $hy ? 'hy' : 'en'), $e); } }
    if (!$old) { try { $isB = false; foreach ($acc as $key => $rec) { if (substr((string) $key, -4) === '|biz') { $isB = true; } } $nm = ''; foreach ($acc as $rec) { $nm = trim((string) ($rec['biz'] ?? '')) ?: trim(($rec['first'] ?? '') . ' ' . ($rec['last'] ?? '')); if ($nm !== '') { break; } }
      $lk = json_decode((kv_get($db, '__pushlast') ?: ['v' => '{}'])['v'], true) ?: []; $lk['accounts|' . $em] = now_ms(); kv_put($db, '__pushlast', json_encode($lk));
      push_admin($db, '👤 Նոր գրանցում · ' . ($nm !== '' ? mb_substr($nm, 0, 60) : $em), ($isB ? 'Մեծածախ (խանութ)' : 'Մանրածախ') . ' հաշիվ · ' . $em, 'Admin.dc.html'); } catch (Throwable $e) {} }
    out(['ok' => true]);
  case 'cpw_admin': // admin: give a customer a temporary password (forgot-password help)
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); }
    $b = body(); $em = strtolower(trim((string) ($b['em'] ?? ''))); $pw = (string) ($b['pw'] ?? '');
    if ($em === '' || strlen($pw) < 8) { out(['ok' => false, 'err' => 'bad'], 400); }
    $k = '__cpw|' . $em; $old = kv_get($db, $k); $old = $old ? (json_decode($old['v'], true) ?: []) : [];
    $tok = (string) ($old['tok'] ?? ''); $acc = (array) ($old['acc'] ?? []);
    $A = json_decode((kv_get($db, 'noa-accounts') ?: ['v' => '{}'])['v'], true) ?: [];
    foreach ($A as $key => $x) { if (is_array($x) && strtolower((string) ($x['email'] ?? '')) === $em) { $acc[strtolower((string) $key)] = $x; if ($tok === '' && !empty($x['tok'])) { $tok = (string) $x['tok']; } } }
    if (!$acc) { out(['ok' => false, 'err' => 'nouser'], 404); }
    if ($tok === '') { $tok = bin2hex(random_bytes(16)); }
    kv_put($db, $k, json_encode(['h' => password_hash($pw, PASSWORD_DEFAULT), 'tok' => $tok, 'acc' => $acc, 't' => now_ms()], JSON_UNESCAPED_UNICODE));
    out(['ok' => true]);
  case 'cexists': // checkout: is this email already a customer account? (so a guest order doesn't clash with it)
    $b = body(); $em = strtolower(trim((string) ($b['em'] ?? ''))); usleep(300000); if ($em === '') { out(['ok' => true, 'exists' => false]); }
    $ip = substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 64); $xk = '__cexr|' . $ip; $xr = kv_get($db, $xk); $xv = $xr ? (json_decode($xr['v'], true) ?: []) : []; $xv = array_values(array_filter((array) $xv, function ($t) { return $t > now_ms() - 3600000; })); if (count($xv) >= 60) { out(['ok' => true, 'exists' => false]); } $xv[] = now_ms(); kv_put($db, $xk, json_encode($xv));
    $has = (bool) kv_get($db, '__cpw|' . $em); if (!$has) { $A = json_decode((kv_get($db, 'noa-accounts') ?: ['v' => '{}'])['v'], true) ?: []; foreach ($A as $key => $x) { if (is_array($x) && strtolower((string) ($x['email'] ?? '')) === $em) { $has = true; break; } } }
    out(['ok' => true, 'exists' => $has]);
  case 'clogin': // customer: sign in with email + password on any device
    $b = body(); $em = strtolower(trim((string) ($b['em'] ?? ''))); $pw = (string) ($b['pw'] ?? '');
    $ip = substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 64); $fk = '__clfail|' . $ip; $fr = kv_get($db, $fk); $fv = $fr ? (json_decode($fr['v'], true) ?: []) : [];
    $fv = array_values(array_filter((array) $fv, function ($t) { return $t > now_ms() - 3600000; }));
    if (count($fv) >= 20) { out(['ok' => false, 'err' => 'rate'], 429); }
    $r = kv_get($db, '__cpw|' . $em); $rec = $r ? (json_decode($r['v'], true) ?: []) : [];
    if (!$rec) { $mr = kv_get($db, '__mpw|' . $em); $mv = $mr ? (json_decode($mr['v'], true) ?: []) : []; // a store team member signs in
      if ($mv) { if ($pw === '' || !password_verify($pw, (string) ($mv['h'] ?? ''))) { $fv[] = now_ms(); kv_put($db, $fk, json_encode($fv)); sec_log($db, 'cust_login_fail', 15); sleep(1); out(['ok' => false, 'err' => 'bad'], 401); }
        $cr = cust_rec($db, (string) ($mv['owner'] ?? ''), 'biz', (string) ($mv['tok'] ?? '')); if (!$cr) { out(['ok' => false, 'err' => 'removed'], 403); }
        try { push_admin($db, '👥 ' . pn_who($db, (string) $mv['owner']), (($cr[1]['mem']['n'] ?? '') ?: $em) . ' (թիմ) մուտք գործեց խանութի էջ', 'Admin.dc.html'); } catch (Throwable $e) {}
        out(['ok' => true, 'tok' => (string) $mv['tok'], 'member' => $cr[0], 'mem' => $cr[1]['mem'], 'accounts' => [$cr[0] => $cr[1]]]); } }
    if (!$rec) { $A = json_decode((kv_get($db, 'noa-accounts') ?: ['v' => '{}'])['v'], true) ?: []; $has = false; foreach ($A as $key => $x) { if (is_array($x) && strtolower((string) ($x['email'] ?? '')) === $em) { $has = true; } } if ($has) { out(['ok' => false, 'err' => 'nopw']); } }
    if (!$rec || $pw === '' || !password_verify($pw, (string) ($rec['h'] ?? ''))) { $fv[] = now_ms(); kv_put($db, $fk, json_encode($fv)); sec_log($db, 'cust_login_fail', 15); sleep(1); out(['ok' => false, 'err' => 'bad'], 401); }
    $A = json_decode((kv_get($db, 'noa-accounts') ?: ['v' => '{}'])['v'], true) ?: []; $mine = (array) ($rec['acc'] ?? []);
    foreach ($A as $key => $x) { if (is_array($x) && strtolower((string) ($x['email'] ?? '')) === $em) { $mine[strtolower((string) $key)] = $x; } }
    foreach ($mine as $key => $x) { $mine[$key]['tok'] = $rec['tok']; }
    try { $isB = false; foreach (array_keys($mine) as $key) { if (substr((string) $key, -4) === '|biz') { $isB = true; } } // a store signed in: tell the admin (at most once in 6 hours per store)
      if ($isB) { $lk2 = '__loginpush|' . $em; $lv = (int) ((kv_get($db, $lk2) ?: ['v' => '0'])['v']); if (now_ms() - $lv > 21600000) { kv_put($db, $lk2, (string) now_ms()); push_admin($db, '🔓 ' . pn_who($db, $em), 'Մուտք գործեց իր խանութի էջ', 'Admin.dc.html'); } } } catch (Throwable $e) {}
    out(['ok' => true, 'tok' => $rec['tok'], 'accounts' => $mine]);
  case 'admin_reset_req': // anyone: email a one-time admin reset link to the owner's notice mailbox (fixed in admin settings, never from the request)
    $ip = substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 64); $fk = '__arr|' . $ip; $fr = kv_get($db, $fk); $fv = $fr ? (json_decode($fr['v'], true) ?: []) : [];
    $fv = array_values(array_filter((array) $fv, function ($t) { return $t > now_ms() - 3600000; })); if (count($fv) >= 3) { out(['ok' => false, 'err' => 'rate'], 429); } $fv[] = now_ms(); kv_put($db, $fk, json_encode($fv));
    $m = mail_cfg($db); if (empty($m['user'])) { out(['ok' => false, 'err' => 'nomail']); } $TO = array_values(array_unique(array_filter(array_map('strtolower', array_map('trim', [(string) ($m['notify'] ?? ''), (string) ($m['user'] ?? ''), 'nectarofarmenia@gmail.com']))))); $to = $TO[0];
    $tok = bin2hex(random_bytes(24)); kv_put($db, '__adminrst', json_encode(['h' => hash('sha256', $tok), 'exp' => now_ms() + 86400000]));
    $https2 = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'); $host2 = preg_replace('/[^a-z0-9.:-]/i', '', $_SERVER['HTTP_HOST'] ?? 'nectarofarmenia.com');
    $link = ($https2 ? 'https://' : 'http://') . $host2 . '/Admin.dc.html?areset=' . $tok;
    $e = null; $ok = false; $sent = []; foreach ($TO as $rcp) { if (smtp_send($m, $rcp, 'Admin password reset — Nectar of Armenia', mail_tpl('Admin password reset', '<p style="font-size:15px;margin:0 0 14px">Someone asked to reset the admin password of the Nectar of Armenia website. If it was you, open this link and choose a new password. The link works once, for 24 hours:</p><p style="margin:0 0 14px"><a href="' . mail_esc($link) . '" style="display:inline-block;padding:12px 22px;border-radius:999px;background:#EBA93A;color:#133B30;font-weight:bold;text-decoration:none">Set a new admin password</a></p><p style="font-size:13px;color:#6B756F;margin:0">If it was not you, ignore this email. The current password keeps working.</p>'), $e)) { $ok = true; $sent[] = $rcp; } }
    $mask = implode(', ', array_map(function ($a) { $at = strpos($a, '@'); return $at > 2 ? substr($a, 0, 2) . str_repeat('•', max(1, $at - 2)) . substr($a, $at) : $a; }, $sent));
    out(['ok' => $ok, 'to' => $mask]);
  case 'admin_reset_do': // anyone holding a valid emailed token: set a new admin password
    $b = body(); $tok = (string) ($b['tok'] ?? ''); $pw = (string) ($b['pw'] ?? ''); $r = kv_get($db, '__adminrst'); $v = $r ? (json_decode($r['v'], true) ?: []) : [];
    if ($tok === '' || empty($v['h']) || (int) ($v['exp'] ?? 0) < now_ms() || !hash_equals((string) $v['h'], hash('sha256', $tok))) { sleep(1); out(['ok' => false, 'err' => 'token'], 400); }
    if (strlen($pw) < 8) { out(['ok' => false, 'err' => 'short'], 400); }
    kv_put($db, '__adminpw', password_hash($pw, PASSWORD_DEFAULT)); kv_put($db, '__adminrst', '{}'); kv_put($db, '__admtok', '[]'); // new password: other devices must sign in again
    session_regenerate_id(true); $_SESSION['nofa_admin'] = 1; out(['ok' => true]);
  case 'push_key': // admin: VAPID public key for subscribing this device
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); } $v = vapid_keys($db); out(['ok' => (bool) $v, 'key' => $v ? $v['pub'] : '']);
  case 'push_sub': // admin: save this device's push subscription
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); } $b = body(); $ep = (string) ($b['endpoint'] ?? ''); if (!preg_match('#^https://[a-z0-9.-]+/#i', $ep)) { out(['ok' => false, 'err' => 'bad'], 400); }
    $S = json_decode((kv_get($db, '__pushsubs') ?: ['v' => '[]'])['v'], true) ?: []; $S = array_values(array_filter($S, function ($x) use ($ep) { return ($x['endpoint'] ?? '') !== $ep; })); $S[] = ['endpoint' => $ep, 'at' => now_ms(), 'ua' => substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 120)]; kv_put($db, '__pushsubs', json_encode(array_slice($S, -10)));
    out(['ok' => true, 'n' => count($S)]);
  case 'push_reg': // app (iPhone): register this device's push token; tied to the signed-in customer when the account token checks out
    $b = body(); $d = strtolower(preg_replace('/[^0-9a-f]/i', '', (string) ($b['d'] ?? ''))); if (strlen($d) < 32 || strlen($d) > 200) { out(['ok' => false, 'err' => 'bad'], 400); }
    $ip = substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 64); $rk = '__pregr|' . $ip; $rr = kv_get($db, $rk); $rv = $rr ? (json_decode($rr['v'], true) ?: []) : []; $rv = array_values(array_filter((array) $rv, function ($t) { return $t > now_ms() - 3600000; })); if (count($rv) >= 30) { out(['ok' => false, 'err' => 'rate'], 429); } $rv[] = now_ms(); kv_put($db, $rk, json_encode($rv));
    $key = 'guest'; $em = strtolower(trim((string) ($b['em'] ?? ''))); $ty = ($b['type'] ?? '') === 'biz' ? 'biz' : 'retail';
    if ($em !== '' && cust_rec($db, $em, $ty, $b['tok'] ?? '')) { $key = $ty . ':' . $em; }
    $prev = null; foreach (apns_devs($db) as $x) { if (($x['d'] ?? '') === $d) { $prev = $x; } }
    $adm = !empty($prev['adm']) ? 1 : 0; if (!empty($b['adm'])) { if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); } $adm = 1; if ($key === 'guest' && $prev) { $key = (string) ($prev['k'] ?? 'guest'); } }
    $D = array_values(array_filter(apns_devs($db), function ($x) use ($d) { return ($x['d'] ?? '') !== $d; }));
    $D[] = ['d' => $d, 'k' => $key, 't' => now_ms(), 'l' => substr(preg_replace('/[^a-z]/', '', (string) ($b['l'] ?? ($prev['l'] ?? 'hy'))), 0, 2), 'dev' => !empty($b['dev']) || !empty($prev['dev']) ? 1 : 0, 'adm' => $adm];
    if (count($D) > 5000) { $D = array_slice($D, -5000); } kv_put($db, '__apnsdev', json_encode($D)); out(['ok' => true, 'k' => $key === 'guest' ? 'guest' : 'me']);
  case 'cpush_key': // anyone: VAPID public key for customer Web Push (Android app / browsers)
    $v = vapid_keys($db); out(['ok' => (bool) $v, 'key' => $v ? $v['pub'] : '']);
  case 'cpush_sub': // customer device: save its Web Push subscription; tied to the signed-in customer when the account token checks out
    $b = body(); $ep = (string) ($b['e'] ?? ''); if (strlen($ep) > 600 || !preg_match('#^https://[a-z0-9.-]+/#i', $ep)) { out(['ok' => false, 'err' => 'bad'], 400); }
    $ip = substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 64); $rk = '__wpsr|' . $ip; $rr = kv_get($db, $rk); $rv = $rr ? (json_decode($rr['v'], true) ?: []) : []; $rv = array_values(array_filter((array) $rv, function ($t) { return $t > now_ms() - 3600000; })); if (count($rv) >= 30) { out(['ok' => false, 'err' => 'rate'], 429); } $rv[] = now_ms(); kv_put($db, $rk, json_encode($rv));
    $key = 'guest'; $em = strtolower(trim((string) ($b['em'] ?? ''))); $ty = ($b['type'] ?? '') === 'biz' ? 'biz' : 'retail';
    if ($em !== '' && cust_rec($db, $em, $ty, $b['tok'] ?? '')) { $key = $ty . ':' . $em; }
    $S = array_values(array_filter(wp_subs($db), function ($x) use ($ep) { return ($x['e'] ?? '') !== $ep; }));
    $S[] = ['e' => $ep, 'k' => $key, 't' => now_ms(), 'app' => !empty($b['app']) ? 1 : 0, 'l' => substr(preg_replace('/[^a-z]/', '', (string) ($b['l'] ?? 'hy')), 0, 2)];
    if (count($S) > 5000) { $S = array_slice($S, -5000); } kv_put($db, '__wpsubs', json_encode($S)); out(['ok' => true, 'k' => $key === 'guest' ? 'guest' : 'me']);
  case 'cpush_latest': // service worker: texts waiting for this subscription (the endpoint itself is the secret); cleared after reading
    $b = body(); $ep = (string) ($b['e'] ?? ''); if ($ep === '') { out(['ok' => true, 'q' => []]); } $qk = wp_qkey($ep);
    $Q = json_decode((kv_get($db, $qk) ?: ['v' => '[]'])['v'], true) ?: []; if ($Q) { kv_put($db, $qk, '[]'); } out(['ok' => true, 'q' => array_slice($Q, 0, 4)]);
  case 'push_dbg': // app: short diagnostic from the iPhone push setup (no personal data), last 30 kept for the admin
    $b = body(); $m = mb_substr(preg_replace('/[^\w .:,=\/\-()|]+/u', '', (string) ($b['m'] ?? '')), 0, 200); if ($m === '') { out(['ok' => true]); }
    $ip = substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 64); $rk = '__pdbgr|' . $ip; $rr = kv_get($db, $rk); $rv = $rr ? (json_decode($rr['v'], true) ?: []) : []; $rv = array_values(array_filter((array) $rv, function ($t) { return $t > now_ms() - 3600000; })); if (count($rv) >= 40) { out(['ok' => true]); } $rv[] = now_ms(); kv_put($db, $rk, json_encode($rv));
    $L = json_decode((kv_get($db, '__apnsdbg') ?: ['v' => '[]'])['v'], true) ?: []; $L[] = date('c') . ' ' . $m; kv_put($db, '__apnsdbg', json_encode(array_slice($L, -30))); out(['ok' => true]);
  case 'diag_read': // public: only the layout numbers sent with ?diag=1 (no personal data)
    $L = json_decode((kv_get($db, '__apnsdbg') ?: ['v' => '[]'])['v'], true) ?: []; out(['ok' => true, 'web' => array_values(array_filter($L, function ($x) { return strpos((string) $x, ' web ') !== false; }))]);
  case 'apns_cfg': // admin: save the APNs .p8 key (server DB only, never returned)
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); }
    $b = body(); $p8 = trim((string) ($b['p8'] ?? '')); $kid = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($b['kid'] ?? '')));
    if ($p8 === '' && !empty($b['off'])) { kv_put($db, '__apns', json_encode([])); out(['ok' => true, 'on' => false]); }
    if (strlen($kid) !== 10 || strpos($p8, 'BEGIN PRIVATE KEY') === false || !openssl_pkey_get_private($p8)) { out(['ok' => false, 'err' => 'bad_key'], 400); }
    kv_put($db, '__apns', json_encode(['p8' => $p8, 'kid' => $kid, 'team' => '95B4B98K34', 'topic' => 'com.nectarofarmenia.app'])); kv_put($db, '__apnsjwt', '{}'); $S0 = []; foreach ((json_decode((kv_get($db, 'noa-notify') ?: ['v' => '[]'])['v'], true) ?: []) as $n0) { if (is_array($n0) && !empty($n0['id'])) { $S0[(string) $n0['id']] = time(); } } kv_put($db, '__apnssent', json_encode($S0)); out(['ok' => true, 'on' => true]);
  case 'apns_info': // admin: is iPhone push set up, how many devices
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); } $c = apns_cfg($db); $D = apns_devs($db); $acc = 0; foreach ($D as $x) { if (($x['k'] ?? 'guest') !== 'guest') { $acc++; } }
    $W = wp_subs($db); $wa = 0; foreach ($W as $x) { if (($x['k'] ?? 'guest') !== 'guest') { $wa++; } }
    $admD = 0; foreach ($D as $x) { if (!empty($x['adm'])) { $admD++; } } $admW = json_decode((kv_get($db, '__pushsubs') ?: ['v' => '[]'])['v'], true) ?: [];
    out(['ok' => true, 'on' => !empty($c['p8']), 'kid' => $c['kid'] ?? '', 'devices' => count($D), 'signed_in' => $acc, 'admin_app_devices' => $admD, 'admin_web_subs' => count($admW), 'admin_web_ua' => array_map(function ($x) { return substr((string) ($x['ua'] ?? ''), 0, 60) . ' · ' . date('M j H:i', (int) (($x['at'] ?? 0) / 1000)); }, array_slice($admW, -5)), 'badge' => (int) ((kv_get($db, '__admbadge') ?: ['v' => '0'])['v']), 'web_devices' => count($W), 'web_signed_in' => $wa, 'dbg' => array_slice(json_decode((kv_get($db, '__apnsdbg') ?: ['v' => '[]'])['v'], true) ?: [], -15)]);
  case 'apns_test': // admin: test iPhone push to one customer's devices (or every device)
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); } $b = body(); $em = strtolower(trim((string) ($b['em'] ?? ''))); $n = 0;
    $tt = '🔔 Nectar of Armenia'; $tb = 'Ծանուցումները աշխատում են · Notifications work'; $w = 0;
    if ($em === '') { $n = apns_send($db, 'all', $tt, $tb); $w = wp_send($db, 'all', $tt, $tb); }
    else { $n = apns_send($db, 'retail:' . $em, $tt, $tb) + apns_send($db, 'biz:' . $em, $tt, $tb); $w = wp_send($db, 'retail:' . $em, $tt, $tb) + wp_send($db, 'biz:' . $em, $tt, $tb); }
    out(['ok' => true, 'sent' => $n, 'android' => $w]);
  case 'push_test': // admin: send a test notification to all admin devices
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); } push_admin($db, '🔔 Ծանուցումները աշխատում են', 'Nectar of Armenia · ադմին'); out(['ok' => true]);
  case 'apri_ping': // anyone (Chef Apri app after a save): check Chef Apri now; reads with our own token, takes no input
    $fin = function_exists('fastcgi_finish_request') ? 'fastcgi_finish_request' : (function_exists('litespeed_finish_request') ? 'litespeed_finish_request' : '');
    if ($fin !== '') { header('Content-Type: application/json'); echo '{"ok":true}'; $fin(); try { $w = apri_watch($db); if (!empty($w['skip'])) { sleep(max(1, min(45, (int) ($w['wait'] ?? 40)))); apri_watch($db, true); } } catch (Throwable $e) {} exit; }
    // 2026-12-13: a ping that arrives within 40 s of the previous check (e.g. packing right after a production approval) was dropped, so the site
    // did not see the new packs until the next ping. Now it waits for the 40 s window to pass and checks again.
    $w = []; try { $w = apri_watch($db); if (!empty($w['skip'])) { sleep(max(1, min(45, (int) ($w['wait'] ?? 40)))); $w = apri_watch($db, true); } } catch (Throwable $e) {} out(['ok' => true] + ($isAdmin ? $w : []));
  case 'push_hist': // admin: the last notices sent to the admin's phone (shown in the admin 🔔 list too)
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); } $Q = json_decode((kv_get($db, '__pushq') ?: ['v' => '[]'])['v'], true) ?: []; out(['ok' => true, 'q' => array_slice($Q, 0, 60)]);
  case 'adm_badge': // admin: the number of unread notices now (app icon badge on the admin's iPhone app)
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); } $n = max(0, min(999, (int) (body()['n'] ?? 0)));
    $old = (int) ((kv_get($db, '__admbadge') ?: ['v' => '-1'])['v']); kv_put($db, '__admbadge', (string) $n);
    if ($old !== $n) { try { apns_send($db, 'admin', '', '', '', $n); } catch (Throwable $e) {} } out(['ok' => true, 'n' => $n]);
  case 'push_latest': // admin: text for the newest notification (used by the service worker)
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); } $Q = json_decode((kv_get($db, '__pushq') ?: ['v' => '[]'])['v'], true) ?: []; out(['ok' => true, 'n' => $Q[0] ?? null, 'q' => array_slice($Q, 0, 6), 'badge' => (int) ((kv_get($db, '__admbadge') ?: ['v' => '0'])['v'])]);
  case 'my_dlv': // customer: who received an own order, when, signature and photo
    $b = body(); $em = strtolower(trim((string) ($b['em'] ?? ''))); $tok = (string) ($b['tok'] ?? ''); $no = preg_replace('/[^A-Za-z0-9\-:]/', '', (string) ($b['no'] ?? ''));
    if ($no === '' || (!cust_rec($db, $em, 'biz', $tok) && !cust_rec($db, $em, 'retail', $tok))) { out(['ok' => false, 'err' => 'auth'], 401); }
    $own = false; $W = json_decode((kv_get($db, 'noa-ws-orders|' . $em) ?: ['v' => '[]'])['v'], true) ?: []; foreach ($W as $o) { if (is_array($o) && strcasecmp((string) ($o['no'] ?? ''), $no) === 0) { $own = true; break; } }
    if (!$own) { $pr = json_decode((kv_get($db, '__pay|' . $no) ?: ['v' => '{}'])['v'], true) ?: []; $own = strtolower((string) ($pr['email'] ?? '')) === $em; }
    if (!$own) { out(['ok' => false, 'err' => 'notyours'], 403); }
    $t = kv_get($db, '__apri_token'); if (!$t) { out(['ok' => true, 'none' => true]); }
    $r = apri_rpc('nofa_delivery_proof', ['p_token' => $t['v'], 'p_id' => $no], $code); $j = json_decode((string) $r, true);
    if (!is_array($j) || (empty($j['at']) && empty($j['sig']) && empty($j['photo']))) { out(['ok' => true, 'none' => true]); }
    $img = function ($x) { return (is_string($x) && preg_match('#^data:image/(jpeg|png);base64,[A-Za-z0-9+/=]+$#', $x)) ? $x : ''; };
    out(['ok' => true, 'at' => (string) ($j['at'] ?? ''), 'signer' => (string) ($j['signer'] ?? ''), 'sig' => $img($j['sig'] ?? ''), 'photo' => $img($j['photo'] ?? '')]);
  case 'admin_pw': // admin: set a new admin password (stored as a hash, server-only key)
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 403); }
    $b = body(); $pw = (string) ($b['pw'] ?? '');
    if (strlen($pw) < 8) { out(['ok' => false, 'err' => 'short'], 400); }
    kv_put($db, '__adminpw', password_hash($pw, PASSWORD_DEFAULT)); kv_put($db, '__admtok', '[]'); adm_tok_set($db); out(['ok' => true]);
  case 'logout':
    adm_tok_drop($db); $_SESSION = []; session_destroy(); out(['ok' => true]);
  case 'hit': // public: one page view for visitor statistics (aggregated by month; no IPs or personal data kept)
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''); if ($ua === '' || preg_match('/bot|crawl|spider|slurp|preview|facebookexternalhit|headless|lighthouse|python|curl|wget/i', $ua)) { out(['ok' => true]); }
    $b = body(); $ip = substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 64); $hk = '__hitr|' . substr(hash('sha256', $ip), 0, 16); $hr = kv_get($db, $hk); $hv = $hr ? (json_decode($hr['v'], true) ?: []) : [];
    $hv = array_values(array_filter((array) $hv, function ($t) { return $t > time() - 3600; })); if (count($hv) >= 300) { out(['ok' => true]); } $hv[] = time(); kv_put($db, $hk, json_encode($hv));
    $pg = preg_replace('/[^A-Za-z0-9._-]/', '', (string) ($b['p'] ?? '')); $pg = substr($pg, 0, 40) ?: 'index.html'; if ($pg === 'Main.dc.html' || $pg === '') { $pg = 'index.html'; }
    $ref = strtolower(preg_replace('/[^A-Za-z0-9.-]/', '', (string) ($b['r'] ?? ''))); $ref = substr(preg_replace('/^www\./', '', $ref), 0, 60);
    $g = geo_ip($db, $ip); $tz = new DateTimeZone('America/Los_Angeles'); $now = new DateTime('now', $tz); $mk = '__stats|' . $now->format('Y-m'); $day = $now->format('j');
    $sr = kv_get($db, $mk); $st = $sr ? (json_decode($sr['v'], true) ?: []) : [];
    if (!empty($g['dc'])) { $st['bots'] = ($st['bots'] ?? 0) + 1; $bo = mb_substr((string) ($g['org'] ?? '?'), 0, 40) . ' · ' . ($g['ci'] ?? ''); if (!isset($st['bo']) || !is_array($st['bo'])) { $st['bo'] = []; } $st['bo'][$bo] = ($st['bo'][$bo] ?? 0) + 1; if (count($st['bo']) > 60) { arsort($st['bo']); $st['bo'] = array_slice($st['bo'], 0, 50, true); } kv_put($db, $mk, json_encode($st, JSON_UNESCAPED_UNICODE)); out(['ok' => true]); }
    $inc = function (&$arr, $k, $n = 1) { if ($k === '' ) { $k = '?'; } $arr[$k] = ($arr[$k] ?? 0) + $n; };
    foreach (['d', 'cc', 'cn', 'ci', 'p', 'r', 'dv', 'lg', 'pu'] as $f) { if (!isset($st[$f]) || !is_array($st[$f])) { $st[$f] = []; } }
    $new = !empty($b['n']);
    if (!isset($st['d'][$day])) { $st['d'][$day] = ['v' => 0, 'u' => 0]; } $st['d'][$day]['v']++; if ($new) { $st['d'][$day]['u']++; }
    $st['v'] = ($st['v'] ?? 0) + 1; if ($new) { $st['u'] = ($st['u'] ?? 0) + 1; }
    $cc = $g['cc'] ?: '?'; $inc($st['cc'], $cc); if ($g['c']) { $st['cn'][$cc] = $g['c']; }
    if ($g['ci']) { $inc($st['ci'], $g['ci'] . ($g['rg'] ? ', ' . $g['rg'] : '') . ' · ' . $cc); }
    $inc($st['p'], $pg); if ($new) { $inc($st['pu'], $pg); }
    if ($ref !== '' && $ref !== strtolower(preg_replace('/^www\./', '', (string) ($_SERVER['HTTP_HOST'] ?? '')))) { $inc($st['r'], $ref); } elseif ($new) { $inc($st['r'], '(direct)'); }
    if (!isset($st['src']) || !is_array($st['src'])) { $st['src'] = []; } $extRef = $ref !== '' && $ref !== strtolower(preg_replace('/^www\./', '', (string) ($_SERVER['HTTP_HOST'] ?? ''))); if ($new || $extRef || !empty($b['s'])) { $inc($st['src'], hit_src($extRef ? $ref : '', substr((string) ($b['s'] ?? ''), 0, 200), (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''))); }
    $inc($st['dv'], !empty($b['m']) ? 'm' : 'd'); $lg = preg_replace('/[^a-z]/', '', strtolower(substr((string) ($b['l'] ?? ''), 0, 2))); $inc($st['lg'], $lg ?: '?');
    foreach (['ci', 'r'] as $f) { if (count($st[$f]) > 400) { arsort($st[$f]); $st[$f] = array_slice($st[$f], 0, 300, true); } }
    kv_put($db, $mk, json_encode($st, JSON_UNESCAPED_UNICODE)); out(['ok' => true]);
  case 'ux': // public: anonymous user-experience events (clicks, rage clicks, scroll depth, load time, JS errors) aggregated by month; no personal data
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''); if ($ua === '' || preg_match('/bot|crawl|spider|headless|lighthouse|python|curl|wget/i', $ua)) { out(['ok' => true]); }
    $ip = substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 64); $hk = '__uxr|' . substr(hash('sha256', $ip), 0, 16); $hr = kv_get($db, $hk); $hv = $hr ? (json_decode($hr['v'], true) ?: []) : [];
    $hv = array_values(array_filter((array) $hv, function ($t) { return $t > time() - 3600; })); if (count($hv) >= 120) { out(['ok' => true]); } $hv[] = time(); kv_put($db, $hk, json_encode($hv));
    $b = body(); $cl = function ($x, $n) { return mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $x)), 0, $n); };
    $pg = preg_replace('/[^A-Za-z0-9._-]/', '', (string) ($b['p'] ?? '')); $pg = substr($pg, 0, 40) ?: 'index.html'; if ($pg === 'Main.dc.html') { $pg = 'index.html'; }
    $tz = new DateTimeZone('America/Los_Angeles'); $mk = '__ux|' . (new DateTime('now', $tz))->format('Y-m'); $ur = kv_get($db, $mk); $U = $ur ? (json_decode($ur['v'], true) ?: []) : [];
    if (!isset($U[$pg]) || !is_array($U[$pg])) { $U[$pg] = ['n' => 0, 'c' => [], 'rage' => [], 'sd' => [0, 0, 0, 0], 'lt' => [0, 0, 0, 0], 'm' => 0]; } $P = &$U[$pg]; $P['n']++; if (!empty($b['m'])) { $P['m'] = ($P['m'] ?? 0) + 1; }
    foreach (array_slice((array) ($b['c'] ?? []), 0, 30) as $c) { $k = $cl($c, 50); if ($k !== '') { $P['c'][$k] = ($P['c'][$k] ?? 0) + 1; } }
    foreach (array_slice((array) ($b['rg'] ?? []), 0, 10) as $c) { $k = $cl($c, 50); if ($k !== '') { $P['rage'][$k] = ($P['rage'][$k] ?? 0) + 1; } }
    $sd = (int) ($b['sd'] ?? 0); $P['sd'][$sd >= 90 ? 3 : ($sd >= 50 ? 2 : ($sd >= 25 ? 1 : 0))]++;
    $lt = (int) ($b['lt'] ?? 0); if ($lt > 0) { $P['lt'][$lt < 1500 ? 0 : ($lt < 3000 ? 1 : ($lt < 6000 ? 2 : 3))]++; }
    foreach (['c', 'rage'] as $f) { if (count($P[$f]) > 150) { arsort($P[$f]); $P[$f] = array_slice($P[$f], 0, 120, true); } }
    unset($P); kv_put($db, $mk, json_encode($U, JSON_UNESCAPED_UNICODE));
    $errs = array_slice((array) ($b['e'] ?? []), 0, 5); if ($errs) { $er = kv_get($db, '__jserr'); $E = $er ? (json_decode($er['v'], true) ?: []) : [];
      foreach ($errs as $e0) { $msg = $cl(is_array($e0) ? ($e0['m'] ?? '') : $e0, 200); if ($msg === '') { continue; } $key = md5($pg . $msg); if (isset($E[$key])) { $E[$key]['n']++; $E[$key]['last'] = gmdate('c'); } else { $E[$key] = ['p' => $pg, 'm' => $msg, 's' => $cl(is_array($e0) ? ($e0['s'] ?? '') : '', 80), 'n' => 1, 'first' => gmdate('c'), 'last' => gmdate('c'), 'ua' => $cl($ua, 90)]; } }
      if (count($E) > 200) { uasort($E, function ($x, $y) { return strcmp($y['last'], $x['last']); }); $E = array_slice($E, 0, 150, true); } kv_put($db, '__jserr', json_encode($E, JSON_UNESCAPED_UNICODE)); }
    out(['ok' => true]);
  case 'agent_feed': // site agent (key): read-only business + technical snapshot, customer personal data masked
  case 'agent_post': // site agent (key): add a report / proposal / question to the owner's agent thread
    $AGH = '9cd31ccb3f827c86107a109ba384bd2ccf20f0b0980431d197c23c92266240bb'; $AGA = 'c07c120d8154cadce353c8cd33a8a574f467da61f9768e1b8724706fa81da197'; $ak = (string) ($_SERVER['HTTP_X_AGENT_KEY'] ?? ($_GET['k'] ?? '')); $agFrom = (strlen($ak) >= 20 && $a === 'agent_post' && hash_equals($AGA, hash('sha256', $ak))) ? 'apri' : 'nectar'; if (strlen($ak) < 20 || ($agFrom === 'nectar' && !hash_equals($AGH, hash('sha256', $ak)))) { sec_log($db, 'agent_auth_fail', 10); usleep(400000); out(['ok' => false, 'err' => 'auth'], 401); }
    $J = function ($k, $d) use ($db) { $r = kv_get($db, $k); return $r ? (json_decode($r['v'], true) ?? $d) : $d; };
    // how long the site had NOT checked Chef Apri before this feed (the feed itself syncs, which used to hide a stuck sync from the agent)
    if ($a === 'agent_feed') { $GLOBALS['__apri_before'] = (function () use ($db) { $l = (int) ((kv_get($db, '__apriw_t') ?: ['v' => '0'])['v']); return $l ? round((time() - $l) / 60) : null; })(); try { apri_watch($db); } catch (Throwable $e) {} }
    if ($a === 'agent_feed' && ($_GET['diag'] ?? '') === 'err') { out(json_decode((kv_get($db, '__phperr') ?: ['v' => '[]'])['v'], true)); }
    if ($a === 'agent_feed' && ($_GET['diag'] ?? '') === 'ip') { $h = []; foreach ($_SERVER as $k => $v) { if (preg_match('/^(REMOTE_ADDR|HTTP_X_|HTTP_CF_|HTTP_TRUE_CLIENT|HTTP_FORWARDED|HTTP_VIA)/', $k)) { $h[$k] = substr((string) $v, 0, 120); } } out(['h' => $h]); }
    if ($a === 'agent_feed' && ($_GET['diag'] ?? '') === 'store') { $A0 = json_decode((kv_get($db, 'noa-accounts') ?: ['v' => '{}'])['v'], true) ?: []; $o = []; foreach ($A0 as $k => $r) { if (is_array($r) && (($r['type'] ?? '') === 'biz')) { $o[] = [$r['biz'] ?? '', $r['addr'] ?? '', $r['city'] ?? '', $r['zip'] ?? '', $r['phone'] ?? '']; } } $C0 = json_decode((kv_get($db, 'noa-cost-v2') ?: ['v' => '{}'])['v'], true) ?: []; $p = []; foreach ((array) ($C0['cprof'] ?? []) as $k => $r) { if (substr($k, -2) === '|w' && is_array($r)) { $p[$k] = [$r['addr'] ?? '', $r['phone'] ?? '']; } } out(['acc' => $o, 'cprof' => $p, 'mig' => kv_get($db, '__mig_vosk_addr') ? 1 : 0]); }
    if ($a === 'agent_feed' && ($_GET['diag'] ?? '') === 'acc') { $ra = kv_get($db, 'noa-accounts'); $A0 = json_decode($ra['v'] ?? '{}', true) ?: []; $o = []; foreach ($A0 as $k => $r) { $o[] = [$k, $r['type'] ?? '', $r['status'] ?? '', $r['biz'] ?? '', isset($r['email']) ? 'em' : 'NOEMAIL']; } out(['t' => $ra['t'] ?? null, 'len' => strlen($ra['v'] ?? ''), 'acc' => $o, 'gone' => json_decode((kv_get($db, '__acc_gone') ?: ['v' => '[]'])['v'], true)]); }
    if ($a === 'agent_feed' && ($_GET['diag'] ?? '') === 'sync') { $q = $db->query("SELECT k, v, t FROM nofa_kv"); $bad = []; $tot = 0; $big = []; foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) { if (substr($r['k'], 0, 2) === '__') { continue; } $tot += strlen($r['v']); if (json_encode(['v' => $r['v']]) === false) { $bad[] = $r['k'] . ' : ' . json_last_error_msg(); } if (strlen($r['v']) > 200000) { $big[$r['k']] = strlen($r['v']); } } $ib = $db->query('SELECT id, kind, em, data, t FROM nofa_inbox ORDER BY id LIMIT 500')->fetchAll(PDO::FETCH_ASSOC); $ibad = []; foreach ($ib as $r) { if (json_encode($r) === false) { $ibad[] = $r['id']; } } $pend = []; foreach ($ib as $r) { $d0 = json_decode($r['data'], true); $pend[] = [$r['id'], $r['kind'], substr((string) ($d0['k'] ?? ''), 0, 40), strlen($r['data'])]; } out(['ok' => true, 'bytes' => $tot, 'bad' => $bad, 'big' => $big, 'mem' => ini_get('memory_limit'), 'inbox_n' => count($ib), 'inbox_bad' => $ibad, 'inbox' => array_slice($pend, 0, 40), 'keys' => array_values(array_filter(array_map(function ($r) { return $r['k']; }, $db->query('SELECT k FROM nofa_kv')->fetchAll(PDO::FETCH_ASSOC)), function ($k) { return substr($k, 0, 2) !== '__'; }))]); }
    if ($a === 'agent_post') { $b = body(); $T = $J('__agent_thread', []); $n = 0;
      $seenId = []; foreach ((array) $T as $x0) { if (is_array($x0) && isset($x0['id'])) { $seenId[(string) $x0['id']] = 1; } } foreach (array_slice((array) ($b['msgs'] ?? [$b]), 0, 20) as $m) { $ty = in_array(($m['type'] ?? ''), ['report', 'proposal', 'question', 'done', 'alert', 'delegate'], true) ? $m['type'] : 'report'; $to = in_array(($m['to'] ?? ''), ['apri', 'nectar'], true) ? $m['to'] : ''; if ($ty === 'delegate') { if ($agFrom !== 'nectar') { $ty = 'report'; } else { $to = 'apri'; $m['notify'] = false; } } $ttl = mb_substr(trim((string) ($m['title'] ?? '')), 0, 160); $bd = mb_substr(trim((string) ($m['body'] ?? '')), 0, 8000); if ($ttl === '' && $bd === '') { continue; }
        do { $id = 'a' . now_ms() . random_int(10, 99); } while (isset($seenId[$id])); $seenId[$id] = 1; $T[] = ['id' => $id, 'from' => 'agent', 'ag' => $agFrom, 'type' => $ty, 'title' => $ttl, 'body' => $bd, 'ref' => mb_substr((string) ($m['ref'] ?? ''), 0, 40), 'prio' => in_array(($m['prio'] ?? ''), ['high', 'med', 'low'], true) ? $m['prio'] : 'med', 'at' => gmdate('c'), 'st' => $ty === 'proposal' || $ty === 'question' ? 'open' : ($ty === 'delegate' ? 'todo' : 'info')] + ($to !== '' ? ['to' => $to] : []); $n++;
        if (($m['notify'] ?? true) !== false) { $ic = ['alert' => '🚨', 'proposal' => '💡', 'question' => '❓', 'done' => '✅', 'report' => '📋'][$ty]; push_admin($db, $ic . ' ' . ($agFrom === 'apri' ? 'Chef Apri ագենտ' : 'Nectar ագենտ'), ($ttl !== '' ? $ttl . ($bd !== '' ? ' — ' : '') : '') . mb_substr(preg_replace('/\s+/u', ' ', $bd), 0, 150), 'Admin.dc.html#agent'); } }
      if (count($T) > 400) { $T = array_slice($T, -400); } kv_put($db, '__agent_thread', json_encode($T, JSON_UNESCAPED_UNICODE)); out(['ok' => true, 'n' => $n]); }
    @ini_set('memory_limit', '512M'); set_error_handler(function ($no, $str, $file, $line) { if (!(error_reporting() & $no)) { return false; } throw new ErrorException($str, 0, $no, $file, $line); }, E_ALL & ~E_DEPRECATED & ~E_NOTICE & ~E_WARNING);
    try {
    $since = time() - 86400 * 62; $tz = new DateTimeZone('America/Los_Angeles'); $m0 = (new DateTime('now', $tz))->format('Y-m'); $m1 = (new DateTime('first day of last month', $tz))->format('Y-m');
    $num = function ($x) { return (float) preg_replace('/[^0-9.\-]/', '', (string) $x); }; $ts = function ($o) { foreach (['at', 'd', 'created', 'createdAt', 'day', 'date'] as $f) { if (!empty($o[$f])) { $t = is_numeric($o[$f]) ? ((float) $o[$f] > 1e11 ? (float) $o[$f] / 1000 : (float) $o[$f]) : strtotime((string) $o[$f]); if ($t) { return (int) $t; } } } return 0; };
    $ret = []; $PWr = (array) $J('__paidweb', []); foreach ((array) $J('noa-orders', []) as $o) { if (!is_array($o)) { continue; } $t = $ts($o); if ($t && $t < $since) { continue; } $ret[] = ['no' => $o['no'] ?? '', 'when' => $t ? gmdate('Y-m-d', $t) : '', 'total' => $num($o['total'] ?? 0), 'st' => $o['st'] ?? ($o['status'] ?? ''), 'paid' => !empty($o['paid']) || !empty($o['paidAt']) || !empty($PWr[(string) ($o['no'] ?? '')]), 'pay' => $o['pay'] ?? ($o['pm'] ?? ''), 'city' => $o['city'] ?? '', 'items' => $o['items'] ?? ($o['lines'] ?? null), 'del' => $o['del'] ?? ($o['delivery'] ?? '')]; }
    $ws = []; $q = $db->query("SELECT k, v FROM nofa_kv WHERE k LIKE 'noa-ws-orders|%'"); $ACC = $J('noa-accounts', []); $bizOf = function ($em) use ($ACC) { foreach ((array) $ACC as $k => $r) { if (is_array($r) && strtolower((string) ($r['email'] ?? '')) === $em && !empty($r['biz'])) { return $r['biz']; } } return 'store-' . substr(md5($em), 0, 6); };
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) { $em = strtolower(substr($r['k'], 14)); $biz = $bizOf($em); foreach ((array) (json_decode($r['v'], true) ?: []) as $o) { if (!is_array($o)) { continue; } $t = $ts($o); if ($t && $t < $since) { continue; } $ws[] = ['store' => $biz, 'no' => $o['no'] ?? '', 'when' => $t ? gmdate('Y-m-d', $t) : '', 'day' => $o['reqDate'] ?? '', 'loc' => (string) ($o['locName'] ?? ''), 'amt' => $num($o['amt'] ?? 0), 'ap' => $o['ap'] ?? '', 'st' => $o['st'] ?? 0, 'paid' => !empty($o['paid']), 'payDue' => empty($o['paid']) && empty($o['dep']) && !in_array((string) ($o['ap'] ?? ''), ['cancelled', 'rejected'], true) && (!empty($o['payDue']) || !empty($o['auto'])), 'dep' => !empty($o['dep']), 'pm' => $o['pm'] ?? '', 'zelle' => empty($o['paid']) && !empty($o['zelleAt']), 'rush' => !empty($o['rush']), 'hold' => (string) ($o['payHold'] ?? ''), 'admOk' => !empty($o['admOk']), 'await' => !empty($o['await']), 'items' => $o['items'] ?? null]; } }
    $inv = []; $IV0 = $J('noa-inv2', []); foreach ((array) (isset($IV0['list']) ? $IV0['list'] : $IV0) as $iv) { if (!is_array($iv)) { continue; } $sb = 0; foreach ((array) ($iv['lines'] ?? []) as $l) { $sb += (float) ($l['q'] ?? 0) * (float) ($l['pr'] ?? 0); } $bs = max(0, $sb - (float) ($iv['disc'] ?? 0)); $tt = round($bs + $bs * (float) ($iv['tax'] ?? 0) / 100 + (float) ($iv['ship'] ?? 0), 2); $inv[] = ['id' => $iv['id'] ?? '', 'no' => $iv['no'] ?? ($iv['id'] ?? ''), 'store' => $iv['c']['n'] ?? ($iv['c']['biz'] ?? ''), 'date' => $iv['d'] ?? ($iv['date'] ?? ''), 'created' => $iv['created'] ?? '', 'total' => $tt, 'paid' => $num(is_array($iv['paid'] ?? null) ? ($iv['paid']['amt'] ?? 0) : ($iv['paid'] ?? 0)), 'st' => $iv['st'] ?? '', 'auto' => !empty($iv['auto']) || !empty($iv['ord']), 'lines' => array_map(function ($l) { return [$l['pid'] ?? '', $l['q'] ?? 0, $l['u'] ?? 0, $l['pr'] ?? 0]; }, array_slice((array) ($iv['lines'] ?? []), 0, 12))]; } $inv = array_slice($inv, -150);
    $pays = []; $q = $db->query("SELECT k, v, t FROM nofa_kv WHERE SUBSTR(k, 1, 6) = '__pay|' ORDER BY t DESC LIMIT 80"); $PW = $J('__paidweb', []); foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) { $v = json_decode($r['v'], true) ?: []; $ref = substr($r['k'], 6); $pays[] = ['ref' => $ref, 'amt' => $v['amt'] ?? 0, 'm' => $v['m'] ?? 'Card', 'when' => gmdate('Y-m-d H:i', (int) ($r['t'] / 1000)), 'paid' => !empty($PW[$ref])]; }
    $zl = []; $q = $db->query("SELECT k, v FROM nofa_kv WHERE SUBSTR(k, 1, 8) = '__zelle|'"); foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) { $v = json_decode($r['v'], true) ?: []; $zo = explode(',', substr($r['k'], 8)); $open = array_filter($zo, function ($n1) use ($ws) { foreach ($ws as $w1) { if ((string) $w1['no'] === $n1) { return !$w1['paid'] && !in_array($w1['ap'], ['cancelled', 'rejected'], true); } } return true; }); if (!$open) { continue; } /* only claims still waiting for «✓ Payment received» */ $zl[] = ['orders' => substr($r['k'], 8), 'amt' => $v['amt'] ?? 0, 'from' => $v['from'] ?? '', 'when' => gmdate('Y-m-d H:i', (int) (($v['t'] ?? 0) / 1000))]; }
    $prod = $J('noa-prod', []); $names = []; foreach ((array) $prod as $i => $p) { $names[$i] = is_array($p) ? ($p['n'] ?? ($p['name'] ?? ($p['en'] ?? ('#' . $i)))) : ('#' . $i); }
    $acc = ['retail' => 0, 'biz' => 0, 'biz_pending' => 0, 'invited_not_joined' => 0]; foreach ((array) $ACC as $r) { if (!is_array($r)) { continue; } if (($r['type'] ?? '') === 'biz') { $acc['biz']++; if (($r['status'] ?? '') === 'pending') { $acc['biz_pending']++; } } else { $acc['retail']++; } if (!empty($r['invitedAt']) && empty($r['joinedAt'])) { $acc['invited_not_joined']++; } }
    $T = $J('__agent_thread', []);
    echo json_encode(['ok' => true, 'now' => gmdate('c'), 'site' => ['php' => PHP_VERSION, 'kv' => (int) $db->query('SELECT COUNT(*) FROM nofa_kv')->fetchColumn()],
      'visitors' => [$m1 => $J('__stats|' . $m1, null), $m0 => $J('__stats|' . $m0, null)], 'ux' => [$m1 => $J('__ux|' . $m1, null), $m0 => $J('__ux|' . $m0, null)], 'js_errors' => array_values($J('__jserr', [])),
      'retail_orders' => $ret, 'wholesale_orders' => $ws, 'invoices' => $inv, 'payments' => $pays, 'zelle_claims' => $zl,
      'stock_audit' => (function () use ($db) { try { return stock_audit($db); } catch (Throwable $e) { return ['err' => $e->getMessage()]; } })(),
      'ws_hist' => (function () use ($db) { $o = []; $st = $db->query("SELECT k, v FROM nofa_kv WHERE k LIKE 'noa-ws-orders|%'"); foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) { $L = json_decode($r['v'], true) ?: []; $im = 0; foreach ($L as $x) { if (is_array($x) && !empty($x['imported'])) { $im++; } } $o[substr($r['k'], 14)] = ['n' => count($L), 'imported' => $im]; }
        $acc = []; foreach ((array) (json_decode((kv_get($db, 'noa-accounts') ?: ['v' => '{}'])['v'], true) ?: []) as $ak => $ar) { if (is_array($ar) && (substr((string) $ak, -4) === '|biz' || ($ar['type'] ?? '') === 'biz')) { $acc[] = ['key' => $ak, 'email' => $ar['email'] ?? '', 'biz' => $ar['biz'] ?? '', 'from' => $ar['importedFrom'] ?? '', 'noEmail' => !empty($ar['noEmail'])]; } } return ['keys' => $o, 'biz_accounts' => $acc]; })(),
      'push_diag' => (function () use ($db) { $S = json_decode((kv_get($db, '__pushsubs') ?: ['v' => '[]'])['v'], true) ?: []; $D = apns_devs($db); $ad = 0; foreach ($D as $x) { if (!empty($x['adm'])) { $ad++; } }
        return ['admin_web_subs' => array_map(function ($x) { $h = parse_url((string) ($x['endpoint'] ?? ''), PHP_URL_HOST); return ['host' => $h, 'ua' => substr((string) ($x['ua'] ?? ''), 0, 50), 'at' => (int) ($x['at'] ?? 0)]; }, $S), 'admin_app_devices' => $ad, 'app_devices' => count($D), 'badge' => (int) ((kv_get($db, '__admbadge') ?: ['v' => '0'])['v']), 'log' => array_slice(json_decode((kv_get($db, '__pushlog') ?: ['v' => '[]'])['v'], true) ?: [], 0, 20), 'last_notices' => array_map(function ($n) { return ['t' => $n['t'] ?? 0, 'title' => mb_substr((string) ($n['title'] ?? ''), 0, 50)]; }, array_slice(json_decode((kv_get($db, '__pushq') ?: ['v' => '[]'])['v'], true) ?: [], 0, 10))]; })(),
      'notify_waiting' => (function () use ($db) { $R = json_decode((kv_get($db, '__notify') ?: ['v' => '[]'])['v'], true) ?: []; $c = []; $N = pn_names(); foreach ($R as $r) { if (empty($r['done'])) { $k = $N[(int) ($r['i'] ?? 0)] ?? '?'; $c[$k] = ($c[$k] ?? 0) + 1; } } return $c; })(),
      'sms_auto' => (function () use ($db) { $L = json_decode((kv_get($db, '__sms_log') ?: ['v' => '[]'])['v'], true) ?: []; $c = sms_conf($db); $tk = (int) ((kv_get($db, '__sms_tick') ?: ['v' => '0'])['v']); return ['provider_on' => !empty($c['key']), 'last_tick_min_ago' => $tk ? round((time() - $tk) / 60) : null, 'last' => array_map(function ($x) { return [$x[0], $x[1], $x[2], $x[3], $x[4] ?? '']; }, array_slice($L, -20)), 'failed_24h' => count(array_filter($L, function ($x) { return empty($x[3]) && strtotime($x[0]) > time() - 86400; }))]; })(),
      'stock' => ['names' => $names, 'packs' => $J('noa-stock', null), 'pcs' => $J('noa-stock-pcs', null), 'soldout' => $J('noa-soldout', null), 'lots' => array_slice((array) $J('noa-apri-lots', []), -40)],
      'prices' => array_map(function ($p) { return ['id' => $p['id'] ?? '', 'pr' => $p['pr'] ?? null]; }, (array) ($J('noa-cost-v2', [])['prod'] ?? [])), 'accounts' => $acc, 'customers_index' => (function () use ($J, $ACC) { $cv = $J('noa-cost-v2', []); $w = []; $r = 0; $src = [];
      foreach ((array) ($cv['cprof'] ?? []) as $k => $q) { if (substr((string) $k, -2) === '|w') { $w[substr((string) $k, 0, -2)][] = 'cost-profile'; } }
      foreach ((array) ($cv['calls'] ?? []) as $c) { if (!is_array($c)) { continue; } if (($c['type'] ?? '') === 'w') { $w[mb_strtolower(trim((string) ($c['name'] ?? '?')))][] = 'phone-order'; } else { $r++; } }
      foreach ((array) ($cv['cust'] ?? ($cv['customers'] ?? [])) as $c) { if (is_array($c)) { $w[mb_strtolower(trim((string) ($c['n'] ?? ($c['name'] ?? '?'))))][] = 'cost-customer-list'; } }
      foreach ((array) $J('noa-inv2', []) as $iv) { if (is_array($iv) && is_array($iv['c'] ?? null)) { $w[mb_strtolower(trim((string) ($iv['c']['n'] ?? ($iv['c']['biz'] ?? '?'))))][] = 'invoice'; } }
      foreach ((array) $ACC as $k => $a0) { if (is_array($a0) && ($a0['type'] ?? '') === 'biz') { $w[mb_strtolower(trim((string) ($a0['biz'] ?? '?')))][] = 'account'; } }
      $out = []; foreach ($w as $n => $ss) { $out[$n] = array_count_values($ss); } ksort($out); return ['wholesale' => $out, 'retail_phone_orders' => $r, 'cost_keys' => array_keys((array) $cv), 'kv_keys_customers' => null]; })(), 'security' => $J('__sec', []), 'apri' => (function () use ($db) { $t = kv_get($db, '__apri_token'); if (!$t) { return ['ok' => false, 'err' => 'no_token']; } $code = 0; $r = apri_rpc('nofa_production', ['p_token' => $t['v'], 'p_from' => date('Y-m-d', time() - 21 * 86400), 'p_to' => date('Y-m-d', time() + 86400)], $code); $rows = json_decode((string) $r, true); $c2 = 0; $r2 = apri_rpc('nofa_stock', ['p_token' => $t['v']], $c2); $sk = json_decode((string) $r2, true); return ['ok' => is_array($rows) && $code < 400, 'code' => $code, 'production_approved' => is_array($rows) ? $rows : substr((string) $r, 0, 300), 'stock' => is_array($sk) ? $sk : substr((string) $r2, 0, 300)]; })(), 'apri_sync_state' => ['prod_log_tail' => array_slice((array) $J('noa-prod', []), -15)],
      'agent_thread' => array_slice((array) $T, -60)], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR); exit;
    } catch (Throwable $e) { out(['ok' => false, 'err' => 'feed', 'msg' => $e->getMessage(), 'line' => $e->getLine()], 500); }
  case 'agent_list': // admin: the agent thread
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); }
    $r = kv_get($db, '__agent_thread'); out(['ok' => true, 'thread' => $r ? (json_decode($r['v'], true) ?: []) : []]);
  case 'agent_reply': // admin: approve / reject / comment on an agent message, or write a new task
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); }
    $b = body(); $r = kv_get($db, '__agent_thread'); $T = $r ? (json_decode($r['v'], true) ?: []) : []; $txt = mb_substr(trim((string) ($b['text'] ?? '')), 0, 4000); $dec = in_array(($b['decision'] ?? ''), ['approve', 'reject', 'comment', 'task', 'readall'], true) ? $b['decision'] : 'comment'; $to = (string) ($b['id'] ?? '');
    if ($dec === 'readall') { foreach ($T as &$m) { if (($m['from'] ?? '') === 'agent' && ($m['st'] ?? '') === 'open') { $m['st'] = 'seen'; $m['seenAt'] = gmdate('c'); } } unset($m); kv_put($db, '__agent_thread', json_encode($T, JSON_UNESCAPED_UNICODE)); out(['ok' => true, 'thread' => $T]); }
    if ($to !== '') { foreach ($T as &$m) { if (($m['id'] ?? '') === $to) { if ($dec === 'approve') { $m['st'] = 'approved'; } elseif ($dec === 'reject') { $m['st'] = 'rejected'; } elseif ($dec === 'comment' && $txt !== '' && ($m['st'] ?? '') === 'open') { $m['st'] = 'answered'; } $m['decAt'] = gmdate('c'); } } unset($m); }
    if ($txt !== '' || $dec !== 'comment') { $T[] = ['id' => 'o' . now_ms() . random_int(10, 99), 'from' => 'owner', 'type' => $dec, 're' => $to, 'body' => $txt, 'at' => gmdate('c'), 'st' => $dec === 'task' ? 'open' : 'info']; }
    if (count($T) > 400) { $T = array_slice($T, -400); } kv_put($db, '__agent_thread', json_encode($T, JSON_UNESCAPED_UNICODE)); out(['ok' => true, 'thread' => $T]);
  case 'stats': // admin: visitor statistics by month
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); }
    $q = $db->query("SELECT k, v FROM nofa_kv WHERE SUBSTR(k, 1, 8) = '__stats|'"); $res = [];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) { $res[substr($r['k'], 8)] = json_decode($r['v'], true); }
    ksort($res); out(['ok' => true, 'months' => $res]);
  case 'pay_rec': // admin: the server copy of a card order (to restore an order removed from the admin list by mistake)
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); }
    $no = preg_replace('/[^A-Za-z0-9-]/', '', (string) ($_GET['no'] ?? '')); $r = kv_get($db, '__pay|' . $no); if (!$r) { out(['ok' => false, 'err' => 'none']); }
    $v = json_decode($r['v'], true) ?: []; $pw = json_decode((kv_get($db, '__paidweb') ?: ['v' => '{}'])['v'], true) ?: [];
    unset($v['sid'], $v['site']); out(['ok' => true, 'rec' => $v, 'paid' => isset($pw[$no]) || !empty($v['paid'])]);
  case 'stock_holds': // admin: orders waiting because pack/piece numbers did not fit the warehouse
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); }
    out(['ok' => true, 'holds' => stock_hold_get($db)]);
  case 'stock_hold_do': // admin: «apply» = take it out as it is (numbers checked by a person), «drop» = never take it out
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); }
    $b = json_decode(file_get_contents('php://input'), true) ?: []; $ref = substr(preg_replace('/[^A-Za-z0-9:_\-]/', '', (string) ($b['ref'] ?? '')), 0, 60); $H = stock_hold_get($db);
    if ($ref === '' || !isset($H[$ref])) { out(['ok' => false, 'err' => 'none']); }
    if (($b['act'] ?? '') === 'drop') { $D = json_decode((kv_get($db, '__stock_done') ?: ['v' => '{}'])['v'], true) ?: []; $D[$ref] = ['t' => time(), 'a' => [], 'dropped' => 1]; kv_put($db, '__stock_done', json_encode($D)); stock_hold_clear($db, $ref); stock_log($db, $ref . ' (չհանվեց)', []); out(['ok' => true, 'did' => 'drop']); }
    if (($b['act'] ?? '') === 'apply') { if (!empty($H[$ref]['unit'])) { out(['ok' => false, 'err' => 'unit']); } $did = stock_out($db, $ref, (array) $H[$ref]['it'], true); if ($did) { stock_log($db, $ref, (array) $H[$ref]['it']); } out(['ok' => true, 'did' => $did ? 'apply' : 'already']); }
    out(['ok' => false, 'err' => 'act']);
  case 'geo_put': // admin: exact store coordinates found by Apple Maps (name + address) replace the street-range guess
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); }
    $b = json_decode(file_get_contents('php://input'), true) ?: []; $G = json_decode((kv_get($db, '__geo_addr') ?: ['v' => '{}'])['v'], true) ?: []; $n = 0;
    foreach (array_slice((array) ($b['g'] ?? []), 0, 300, true) as $q => $v) { $q = substr(trim((string) $q), 0, 160); if ($q === '' || !is_array($v)) { continue; } $la = (float) ($v['lat'] ?? 0); $lo = (float) ($v['lon'] ?? 0);
      if ($la < 32 || $la > 36 || $lo < -120 || $lo > -116) { continue; } $G[strtolower($q)] = ['lat' => round($la, 6), 'lon' => round($lo, 6), 'city' => substr((string) ($v['city'] ?? ''), 0, 40), 'src' => 'apple']; $n++; }
    if ($n) { kv_put($db, '__geo_addr', json_encode($G, JSON_UNESCAPED_UNICODE)); }
    out(['ok' => true, 'n' => $n]);
  case 'geo': // admin: addresses -> coordinates for the stores map (cached in __geo_addr; a few new ones per call)
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); }
    $b = json_decode(file_get_contents('php://input'), true) ?: []; $A = array_slice(array_values(array_unique(array_filter(array_map(function ($x) { return substr(trim((string) $x), 0, 160); }, (array) ($b['a'] ?? []))))), 0, 300);
    $G = json_decode((kv_get($db, '__geo_addr') ?: ['v' => '{}'])['v'], true) ?: []; $res = []; $new = 0; $left = 0; $t0 = microtime(true);
    $need = []; foreach ($A as $q) { $k = strtolower($q); if (array_key_exists($k, $G)) { $res[$q] = $G[$k]; } elseif (count($need) < 40) { $need[] = $q; } else { $left++; } }
    // US Census geocoder first (free, US addresses), in parallel; Photon for the ones Census can't match
    $mget = function ($urls) { $mh = curl_multi_init(); $H = []; foreach ($urls as $i => $u) { $ch = curl_init($u); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 12, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_USERAGENT => 'NofA-site (nectarofarmenia.com)']); curl_multi_add_handle($mh, $ch); $H[$i] = $ch; }
      do { $st = curl_multi_exec($mh, $run); if ($run) { curl_multi_select($mh, 1); } } while ($run && $st == CURLM_OK);
      $o = []; foreach ($H as $i => $ch) { $o[$i] = ((int) curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200) ? (string) curl_multi_getcontent($ch) : null; curl_multi_remove_handle($mh, $ch); curl_close($ch); } curl_multi_close($mh); return $o; };
    if ($need) { $U = []; foreach ($need as $i => $q) { $U[$i] = 'https://geocoding.geo.census.gov/geocoder/locations/onelineaddress?benchmark=Public_AR_Current&format=json&address=' . rawurlencode($q); }
      $R = $mget($U); $retry = [];
      foreach ($need as $i => $q) { if ($R[$i] === null) { $retry[$i] = $q; continue; } $j = json_decode($R[$i], true); $m = $j['result']['addressMatches'][0] ?? null;
        if ($m) { $p = explode(',', (string) ($m['matchedAddress'] ?? '')); $v = ['lat' => round((float) $m['coordinates']['y'], 6), 'lon' => round((float) $m['coordinates']['x'], 6), 'city' => ucwords(strtolower(trim($p[1] ?? '')))]; $G[strtolower($q)] = $v; $res[$q] = $v; $new++; }
        else { $retry[$i] = $q; } }
      if ($retry) { $U = []; foreach ($retry as $i => $q) { $U[$i] = 'https://photon.komoot.io/api/?limit=1&lat=34.15&lon=-118.25&q=' . rawurlencode($q); } $R = $mget($U);
        foreach ($retry as $i => $q) { if ($R[$i] === null) { $left++; continue; } $j = json_decode($R[$i], true); $f = $j['features'][0] ?? null;
          $v = $f ? ['lat' => round((float) $f['geometry']['coordinates'][1], 6), 'lon' => round((float) $f['geometry']['coordinates'][0], 6), 'city' => (string) ($f['properties']['city'] ?? '')] : null; $G[strtolower($q)] = $v; $res[$q] = $v; $new++; } } }
    if ($new) { if (count($G) > 3000) { $G = array_slice($G, -2500, null, true); } kv_put($db, '__geo_addr', json_encode($G, JSON_UNESCAPED_UNICODE)); }
    out(['ok' => true, 'g' => (object) $res, 'left' => $left]);
  case 'stock_out': // admin: an order took goods out of the warehouse (idempotent per ref)
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); }
    $b = json_decode(file_get_contents('php://input'), true) ?: []; $ref = substr(preg_replace('/[^A-Za-z0-9:_\-]/', '', (string) ($b['ref'] ?? '')), 0, 60);
    if ($ref === '' || !is_array($b['items'] ?? null)) { out(['ok' => false, 'err' => 'bad']); }
    $did = stock_out($db, $ref, array_slice($b['items'], 0, 30)); $hold = stock_hold_get($db)[$ref] ?? null;
    if ($did) { $D0 = json_decode((kv_get($db, '__stock_done') ?: ['v' => '{}'])['v'], true) ?: []; stock_log($db, $ref, (array) ($D0[$ref]['a'] ?? [])); } // phone orders saved/deleted on the cost page show in the agents' stock audit too
    out(['ok' => true, 'did' => $did, 'hold' => $hold, 'stock' => json_decode((kv_get($db, 'noa-stock') ?: ['v' => 'null'])['v'], true), 'pcs' => json_decode((kv_get($db, 'noa-stock-pcs') ?: ['v' => 'null'])['v'], true), 't' => ['noa-stock' => (kv_get($db, 'noa-stock') ?: ['t' => 0])['t'], 'noa-stock-pcs' => (kv_get($db, 'noa-stock-pcs') ?: ['t' => 0])['t']]]);
  case 'ads_cfg': // anyone: public ad/analytics IDs (these IDs are public by nature; no secrets)
    $c = json_decode((kv_get($db, '__ads') ?: ['v' => '{}'])['v'], true) ?: []; out(['ok' => true, 'cfg' => ['pixel' => (string) ($c['pixel'] ?? ''), 'ga' => (string) ($c['ga'] ?? ''), 'ads' => (string) ($c['ads'] ?? ''), 'adsLabel' => (string) ($c['adsLabel'] ?? '')]]);
  case 'ads_set': // admin: save ad/analytics IDs (validated formats only)
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); }
    $b = json_decode(file_get_contents('php://input'), true) ?: []; $v = [];
    $px = trim((string) ($b['pixel'] ?? '')); $ga = strtoupper(trim((string) ($b['ga'] ?? ''))); $aw = strtoupper(trim((string) ($b['ads'] ?? ''))); $lb = trim((string) ($b['adsLabel'] ?? ''));
    if ($px !== '' && !preg_match('/^\d{10,20}$/', $px)) { out(['ok' => false, 'err' => 'pixel']); }
    if ($ga !== '' && !preg_match('/^G-[A-Z0-9]{4,14}$/', $ga)) { out(['ok' => false, 'err' => 'ga']); }
    if ($aw !== '' && !preg_match('/^AW-\d{6,14}$/', $aw)) { out(['ok' => false, 'err' => 'ads']); }
    if ($lb !== '' && !preg_match('/^[A-Za-z0-9_\-]{4,40}$/', $lb)) { out(['ok' => false, 'err' => 'label']); }
    kv_put($db, '__ads', json_encode(['pixel' => $px, 'ga' => $ga, 'ads' => $aw, 'adsLabel' => $lb]));
    out(['ok' => true]);
  case 'stores': // admin: fresh customer contact info for phone-order autocomplete
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); }
    $A = json_decode((kv_get($db, 'noa-accounts') ?: ['v' => '{}'])['v'], true) ?: []; $L = [];
    foreach ($A as $k => $r) { if (!is_array($r) || ($r['status'] ?? '') === 'gone') { continue; } $w = ($r['type'] ?? '') === 'biz' || substr((string) $k, -4) === '|biz';
      $nm = $w ? (string) ($r['biz'] ?? ($r['company'] ?? '')) : trim(($r['first'] ?? '') . ' ' . ($r['last'] ?? '')); if ($nm === '') { continue; }
      $st = trim((string) ($r['addr'] ?? ($r['address'] ?? ($r['street'] ?? '')))); if (!empty($r['apt'])) { $st .= ' ' . $r['apt']; }
      $ad = $st !== '' ? implode(', ', array_filter([$st, $r['city'] ?? '', trim(($r['state'] ?? 'CA') . ' ' . ($r['zip'] ?? ''))])) : '';
      $em = strtolower((string) ($r['email'] ?? '')); if (strpos($em, '.pending@') !== false) { $em = ''; }
      $L[] = ['name' => $nm, 'type' => $w ? 'w' : 'r', 'phone' => (string) ($r['phone'] ?? ($r['tel'] ?? '')), 'addr' => $ad, 'email' => $em]; }
    $C = json_decode((kv_get($db, 'noa-cost-v2') ?: ['v' => '{}'])['v'], true) ?: []; $P = [];
    foreach ((array) ($C['cprof'] ?? []) as $k => $r) { if (is_array($r)) { $P[$k] = ['addr' => (string) ($r['addr'] ?? ''), 'phone' => (string) ($r['phone'] ?? ''), 'email' => (string) ($r['email'] ?? '')]; } }
    out(['ok' => true, 'acc' => $L, 'cprof' => $P]);
  case 'all': // admin: everything
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); }
    $since = (int) ($_GET['since'] ?? 0); $since0 = $since; if ($since > 0) { $since = max(0, $since - 300000); } /* 2026-12-30: 5-minute overlap — a slow request can save a key with an older time after a faster one was already read (a stock change was skipped) */
    $s = $db->prepare("SELECT k, v, t FROM nofa_kv WHERE t > ? AND SUBSTR(k, 1, 2) <> '__'"); $s->execute([$since]);
    $res = []; $mx = $since0; foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $r) { $res[$r['k']] = ['v' => $r['v'], 't' => (int) $r['t']]; if ($r['t'] > $mx) { $mx = (int) $r['t']; } }
    if (!isset($res['noa-accounts'])) { $ra = kv_get($db, 'noa-accounts'); if ($ra) { $res['noa-accounts'] = ['v' => $ra['v'], 't' => (int) $ra['t']]; } } // always send the customer list so every admin browser converges
    $n = (int) $db->query("SELECT COUNT(*) FROM nofa_kv WHERE SUBSTR(k, 1, 2) <> '__'")->fetchColumn();
    out(['ok' => true, 'kv' => $res, 'now' => $mx, 'count' => $n]);
  case 'mapkit_key': // admin: save the Apple Maps (MapKit JS) private key once; it is never sent back
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); }
    $b = body(); $pem = trim((string) ($b['p8'] ?? '')); $kid = strtoupper(trim((string) ($b['kid'] ?? ''))); $team = strtoupper(trim((string) ($b['team'] ?? '')));
    if (!preg_match('/^[A-Z0-9]{10}$/', $kid) || !preg_match('/^[A-Z0-9]{10}$/', $team)) { out(['ok' => false, 'err' => 'Key ID and Team ID are 10 letters/digits'], 400); }
    if (!openssl_pkey_get_private($pem)) { out(['ok' => false, 'err' => 'not a valid .p8 key'], 400); }
    kv_put($db, '__mapkit', json_encode(['p8' => $pem, 'kid' => $kid, 'team' => $team]));
    out(['ok' => true]);
  case 'mapkit_token': // admin: short-lived Apple Maps token for this site only
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); }
    $K = json_decode((kv_get($db, '__mapkit') ?: ['v' => 'null'])['v'], true);
    if (!$K || empty($K['p8'])) { // no own key: ask Supabase «nofa-mapkit» (same Apple key as Chef Apri, secret MAPKIT_P8)
      $t = kv_get($db, '__apri_token'); $org0 = 'https://' . ($_SERVER['HTTP_HOST'] ?? 'nectarofarmenia.com');
      if ($t) { $ctx = stream_context_create(['http' => ['method' => 'POST', 'timeout' => 10, 'ignore_errors' => true, 'header' => "Content-Type: application/json\r\n", 'content' => json_encode(['t' => $t['v'], 'origin' => $org0])]]);
        $j = json_decode((string) @file_get_contents('https://oddqwjvqqvoeqdrnasqc.supabase.co/functions/v1/nofa-mapkit', false, $ctx), true);
        if (!empty($j['token'])) { out(['ok' => true, 'token' => $j['token'], 'via' => 'supabase']); } }
      out(['ok' => false, 'err' => 'nokey'], 404); }
    $b64 = function ($x) { return rtrim(strtr(base64_encode($x), '+/', '-_'), '='); };
    $org = 'https://' . ($_SERVER['HTTP_HOST'] ?? 'nectarofarmenia.com');
    if (!in_array($org, ['https://nectarofarmenia.com', 'https://www.nectarofarmenia.com'], true)) { $org = 'https://nectarofarmenia.com'; }
    $now = time();
    $data = $b64(json_encode(['alg' => 'ES256', 'kid' => $K['kid'], 'typ' => 'JWT'])) . '.' . $b64(json_encode(['iss' => $K['team'], 'iat' => $now, 'exp' => $now + 3600, 'origin' => $org]));
    $der = ''; if (!openssl_sign($data, $der, $K['p8'], OPENSSL_ALGO_SHA256)) { out(['ok' => false, 'err' => 'sign'], 500); }
    // DER (SEQUENCE of two INTEGERs) -> raw 64-byte r||s for JWT
    $o = 2; if (ord($der[1]) & 0x80) { $o += ord($der[1]) & 0x7f; }
    $rl = ord($der[$o + 1]); $r = substr($der, $o + 2, $rl); $o += 2 + $rl; $sl = ord($der[$o + 1]); $sv = substr($der, $o + 2, $sl);
    $r = str_pad(ltrim($r, "\0"), 32, "\0", STR_PAD_LEFT); $sv = str_pad(ltrim($sv, "\0"), 32, "\0", STR_PAD_LEFT);
    header('Cache-Control: no-store');
    out(['ok' => true, 'token' => $data . '.' . $b64($r . $sv)]);
  case 'put': // admin: save keys
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); }
    $b = body(); $done = []; $merged = [];
    $stk0 = []; foreach (['noa-stock', 'noa-stock-pcs'] as $sk) { $stk0[$sk] = json_decode((kv_get($db, $sk) ?: ['v' => 'null'])['v'], true); } // 2026-12-31: hand edits of the warehouse go into the stock log too (a change of 32 khinkali boxes left no trace)
    foreach (($b['items'] ?? []) as $it) {
      $k = (string) ($it['k'] ?? ''); if (!preg_match($SHARED, $k)) { continue; }
      $v = $it['v'] ?? null;
      if (!empty($it['backup'])) { $old = kv_get($db, $k); if ($old && $old['v'] !== $v) { $s = $db->prepare('INSERT INTO nofa_backup (k, v, t) VALUES (?, ?, ?)'); $s->execute([$k, $old['v'], now_ms()]); } }
      if ($v === null) { if ($k === 'noa-inv2') { continue; } kv_hist($db, $k, ''); $db->prepare('DELETE FROM nofa_kv WHERE k = ?')->execute([$k]); $done[$k] = now_ms(); }
      else { $v0 = (string) $v; if ($k === 'noa-inv2') { $v = inv_keep($db, $v0); if ($v !== $v0) { $merged[$k] = $v; } } kv_hist($db, $k, (string) $v); if ($k === 'noa-accounts') { $v = acc_merge($db, $v0); if ($v !== $v0) { $merged[$k] = $v; } } elseif ($k === 'noa-adm-seen') { $o = kv_get($db, $k); $A = json_decode($o ? $o['v'] : '{}', true); $B = json_decode($v0, true); $M = (is_array($A) ? $A : []); foreach ((is_array($B) ? $B : []) as $q => $x) { $M[$q] = $x; } if (count($M) > 4000) { $M = array_slice($M, -4000, null, true); } $v = json_encode($M ?: new stdClass(), JSON_UNESCAPED_UNICODE); if ($v !== $v0) { $merged[$k] = $v; } } /* admin read marks: union of all devices (Armen 2026-12-21) */ elseif (strpos($k, 'noa-ws-orders|') === 0) { $v = ws_put_keep($db, $k, $v0); if ($v !== $v0) { $merged[$k] = $v; } } $done[$k] = kv_put($db, $k, (string) $v); }
    }
    if (isset($done['noa-stock']) || isset($done['noa-stock-pcs'])) { try { $dl = []; $n1 = []; foreach (['noa-stock', 'noa-stock-pcs'] as $sk) { $n1[$sk] = json_decode((kv_get($db, $sk) ?: ['v' => 'null'])['v'], true); }
      for ($i = 0; $i < 11; $i++) { $dp = 0; $dq = 0; foreach (['noa-stock' => 0, 'noa-stock-pcs' => 1] as $sk => $c) { if (!isset($done[$sk]) || !is_array($n1[$sk])) { continue; } $d = round((float) ($n1[$sk][$i] ?? 0) - (is_array($stk0[$sk]) ? (float) ($stk0[$sk][$i] ?? 0) : 0), 2); if ($c) { $dq = $d; } else { $dp = $d; } } if ($dp || $dq) { $dl[] = [$i, $dp, $dq]; } }
      if ($dl) { stock_log($db, 'adm:edit (+ = added)', $dl); } } catch (Throwable $e) {} }
    if (isset($done['noa-cost-v2'])) { try { stock_from_calls($db); } catch (Throwable $e) {} }
    if (isset($done['noa-inv2'])) { try { stock_from_invoices($db); } catch (Throwable $e) {} }
    foreach (array_keys($done) as $dk) { if (strpos((string) $dk, 'noa-ws-orders|') === 0) { try { ws_inv_ensure($db); } catch (Throwable $e) {} break; } }
    if (isset($done['noa-cost-v2']) || isset($done['noa-inv2'])) { try { sms_tick($db, true); } catch (Throwable $e) {} }
    if (isset($done['noa-inv2'])) { register_shutdown_function(function () use ($db) { if (function_exists('fastcgi_finish_request')) { @fastcgi_finish_request(); } elseif (function_exists('litespeed_finish_request')) { @litespeed_finish_request(); } try { inv_mail_tick($db); } catch (Throwable $e) {} }); } // invoice PDFs by email, after the reply
    if (isset($done['noa-stock']) || isset($done['noa-soldout'])) { try { notify_tick($db); } catch (Throwable $e) {} }
    if (isset($done['noa-notify'])) { try { apns_from_notify($db); } catch (Throwable $e) {} }
    foreach (array_keys($done) as $dk) { if ($dk === 'noa-orders' || strpos($dk, 'noa-ws-orders|') === 0) { try { stock_from_site($db); } catch (Throwable $e) {} break; } }
    if (array_intersect(array_keys($done), ['noa-stock', 'noa-stock-pcs', 'noa-cost-v2'])) { try { apri_stock_sync($db); } catch (Throwable $e) {} }
    out(['ok' => true, 't' => $done, 'v' => $merged]);
  case 'backups': // admin: earlier versions of a key (newest first) — restore by saving one back with a=put
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); }
    $bk = (string) ($_GET['k'] ?? ''); $bid = (int) ($_GET['id'] ?? 0);
    if ($bk === 'diag_ref') { /* admin: which orders took / gave back goods (refs starting with p=) */ $p0 = (string) ($_GET['p'] ?? ''); $D1 = json_decode((kv_get($db, '__stock_done') ?: ['v' => '{}'])['v'], true) ?: []; out(['ok' => true, 'refs' => $p0 === '' ? [] : array_intersect_key($D1, array_flip(array_filter(array_keys($D1), function ($x) use ($p0) { return strpos($x, $p0) !== false; })))]); }
    if ($bk === 'diag_inv') { $D1 = json_decode((kv_get($db, '__stock_done') ?: ['v' => '{}'])['v'], true) ?: []; out(['ok' => true, 'refs' => array_intersect_key($D1, array_flip(array_filter(array_keys($D1), function ($x) { return strpos($x, 'inv') === 0; }))), 'mig1' => (bool) kv_get($db, '__mig_rstinv1'), 'mig2' => (bool) kv_get($db, '__mig_rstinv2')]); }
    if ($bid) { $s = $db->prepare('SELECT id, k, v, t FROM nofa_backup WHERE id = ?'); $s->execute([$bid]); out(['ok' => true, 'row' => $s->fetch(PDO::FETCH_ASSOC) ?: null]); }
    $s = $db->prepare('SELECT id, k, t, LENGTH(v) AS n FROM nofa_backup WHERE (? = \'\' OR k = ?) ORDER BY id DESC LIMIT 200'); $s->execute([$bk, $bk]); out(['ok' => true, 'rows' => $s->fetchAll(PDO::FETCH_ASSOC)]);
  case 'inbox': // admin: read customer submissions
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); }
    $rows = $db->query('SELECT id, kind, em, data, t FROM nofa_inbox ORDER BY id ASC LIMIT 300')->fetchAll(PDO::FETCH_ASSOC);
    out(['ok' => true, 'items' => $rows]);
  case 'ack':
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); }
    $b = body(); $ids = array_map('intval', $b['ids'] ?? []);
    if ($ids) { $q = implode(',', array_fill(0, count($ids), '?')); $db->prepare("DELETE FROM nofa_inbox WHERE id IN ($q)")->execute($ids); }
    out(['ok' => true]);
  case 'submit': // anyone: customer data goes to inbox (append-only)
    $b = body(); $items = $b['items'] ?? []; $em = strtolower(substr((string) ($b['em'] ?? ''), 0, 190)); $tok = substr((string) ($b['tok'] ?? ''), 0, 64);
    $ip = substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 64);
    $s = $db->prepare('SELECT COUNT(*) FROM nofa_inbox WHERE ip = ? AND t > ?'); $s->execute([$ip, now_ms() - 86400000]);
    if ((int) $s->fetchColumn() > 800) { out(['ok' => false, 'err' => 'rate'], 429); }
    $ins = $db->prepare((nofa_is_sqlite() ? 'INSERT OR IGNORE' : 'INSERT IGNORE') . ' INTO nofa_inbox (kind, em, h, data, ip, t) VALUES (?, ?, ?, ?, ?, ?)');
    $n = 0; $ev = [];
    foreach (array_slice($items, 0, 40) as $it) {
      $kk0 = (string) ($it['k'] ?? ''); if (!preg_match($em !== '' ? '/^noa-(accounts|orders|(ws-orders|chat|members|deposit|depsign|rewards)\|.+)$/' : '/^noa-orders$/', $kk0)) { $GLOBALS['__secrej'] = ($GLOBALS['__secrej'] ?? 0) + 1; continue; }
      if (strpos($kk0, 'noa-ws-orders|') === 0) { $cr0 = cust_rec($db, $em, 'biz', $tok); if (!$cr0 || $kk0 !== 'noa-ws-orders|' . $em) { $GLOBALS['__secrej'] = ($GLOBALS['__secrej'] ?? 0) + 1; continue; } /* store orders need the store's own token */
        if (!empty($cr0[1]['mem'])) { /* a team member: only the server applies it, within the member's role (never the admin inbox, which does not know roles) */ try { ws_submit_apply($db, $em, $tok, $kk0, $it['v'] ?? null); $sv0 = kv_get($db, $kk0); if ($sv0) { pn_wso($db, $em, $sv0['v']); } } catch (Throwable $e) {} $n++; continue; } }
      if ($kk0 === 'noa-orders') { $cv0 = ord_clean($db, $em, $it['v'] ?? null); if ($cv0 === null) { continue; } $it['v'] = $cv0; }
      $kind = substr((string) ($it['kind'] ?? 'key'), 0, 20); $data = json_encode(['k' => $it['k'] ?? '', 'v' => $it['v'] ?? null, 'tok' => $tok], JSON_UNESCAPED_UNICODE);
      if (strlen($data) > 400000) { continue; }
      $ins->execute([$kind, $em, hash('sha256', $em . '|' . $data), $data, $ip, now_ms()]); if ($ins->rowCount() > 0) { $n++; $kk = (string) ($it['k'] ?? ''); if (preg_match('/^noa-(ws-orders|chat|accounts|orders|city-req|deposit|depsign|rewards)/', $kk, $mm)) { $ev[$mm[1]] = 1; if ($mm[1] === 'ws-orders' && $em !== '') { try { pn_wso($db, $em, $it['v'] ?? null); } catch (Throwable $e) {} unset($ev['ws-orders']); try { ws_submit_apply($db, $em, $tok, $kk, $it['v'] ?? null); } catch (Throwable $e) {} } elseif ($mm[1] === 'orders') { try { pn_retail($db, $em, $it['v'] ?? null); } catch (Throwable $e) {} unset($ev['orders']); } } }
    }
    if (!empty($GLOBALS['__secrej'])) { sec_log($db, 'submit_reject', 3); }
    if (!empty($ev)) { $TT = ['ws-orders' => ['🏪 Մեծածախ պատվեր', 'Նոր կամ թարմացված մեծածախ պատվեր'], 'orders' => ['🛒 Նոր պատվեր', 'Նոր մանրածախ պատվեր'], 'chat' => ['💬 Նոր նամակ', 'Հաճախորդը գրել է ձեզ'], 'accounts' => ['👤 Նոր գրանցում', 'Նոր կամ թարմացված հաճախորդի հաշիվ'], 'city-req' => ['📍 Նոր քաղաքի հայտ', 'Հաճախորդը առաջարկել է քաղաք'], 'deposit' => ['🤝 Դեպոզիտ', 'Դեպոզիտի թարմացում'], 'depsign' => ['✍️ Ստորագրություն', 'Խանութը ստորագրել է'], 'rewards' => ['🎁 Անվճար տուփի հայտ', 'Հաճախորդը ընտրել է անվճար տուփ']];
      $lk = json_decode((kv_get($db, '__pushlast') ?: ['v' => '{}'])['v'], true) ?: []; foreach (array_keys($ev) as $e1) { if (now_ms() - (int) ($lk[$e1 . '|' . $em] ?? 0) < 60000) { continue; } $lk[$e1 . '|' . $em] = now_ms(); push_admin($db, mb_substr($TT[$e1][0], 0, 2) . ' ' . ($em !== '' ? pn_who($db, $em) : 'Nectar of Armenia'), $TT[$e1][1]); } kv_put($db, '__pushlast', json_encode($lk)); }
    out(['ok' => true, 'n' => $n]);
  case 'apri_cfg': // admin: save Chef Apri link token (stored server-side only)
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); }
    $b = body(); $tok = preg_replace('/[^a-zA-Z0-9]/', '', (string) ($b['token'] ?? ''));
    if (strlen($tok) < 16) { out(['ok' => false, 'err' => 'bad_token'], 400); }
    kv_put($db, '__apri_token', $tok); out(['ok' => true]);
  case 'apri_pull': // admin: approved production from Chef Apri (sums only)
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); }
    $t = kv_get($db, '__apri_token'); if (!$t) { out(['ok' => false, 'err' => 'no_token']); }
    $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from'] ?? '') ? $_GET['from'] : date('Y-m-d', time() - 60 * 86400);
    $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to'] ?? '') ? $_GET['to'] : date('Y-m-d', time() + 86400);
    $url = 'https://oddqwjvqqvoeqdrnasqc.supabase.co/rest/v1/rpc/nofa_production'; $key = 'sb_publishable_ZVvJKCJXM5ylUlICX-57vw__ZZqQul0';
    $ctx = stream_context_create(['http' => ['method' => 'POST', 'timeout' => 12, 'ignore_errors' => true, 'header' => "Content-Type: application/json\r\napikey: $key\r\nAuthorization: Bearer $key\r\n", 'content' => json_encode(['p_token' => $t['v'], 'p_from' => $from, 'p_to' => $to])]]);
    $r = @file_get_contents($url, false, $ctx); $code = 0; if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $mm)) { $code = (int) $mm[1]; }
    if ($r === false || $code >= 400) { out(['ok' => false, 'err' => 'apri_http', 'code' => $code, 'body' => substr((string) $r, 0, 300)]); }
    $rows = json_decode($r, true); if (!is_array($rows)) { out(['ok' => false, 'err' => 'apri_bad']); }
    out(['ok' => true, 'rows' => $rows, 'from' => $from, 'to' => $to]);
  case 'apri_drivers': // admin: drivers registered in Chef Apri (names only)
  case 'apri_push':    // admin: open stops for Chef Apri drivers (full snapshot)
  case 'apri_dstatus': // admin: delivery results since a time
  case 'apri_proof':   // admin: photo + signature of one stop
  case 'apri_routes':  // admin: drivers' planned routes (order, miles, times, earnings)
  case 'apri_stock':   // admin: warehouse from Chef Apri (made, packed, lots with expiry)
  case 'apri_stock_push': // admin: this site's warehouse (packs + loose pieces) to Chef Apri
  case 'apri_cost_push':  // admin: cost sheet summary (cost per piece/pack, price list, recipe cost) to Chef Apri (admin-only there)
  case 'apri_pr':      // admin: store list (prospects + pipeline) from Chef Apri — Armen 2026-12-19
  case 'apri_pr_put':  // admin: save one store (pipeline stage, contact, next step, note)
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); }
    $t = kv_get($db, '__apri_token'); if (!$t) { out(['ok' => false, 'err' => 'no_token']); }
    if ($a === 'apri_drivers') { $fn = 'nofa_drivers'; $args = []; }
    elseif ($a === 'apri_pr') { $fn = 'nofa_prospects'; $args = []; }
    elseif ($a === 'apri_pr_put') { $b = body(); $id = substr(preg_replace('/[^a-z0-9\-]/', '', strtolower((string) ($b['id'] ?? ''))), 0, 80); $d = is_array($b['data'] ?? null) ? $b['data'] : []; if (!$id || !$d) { out(['ok' => false, 'err' => 'bad']); } $fn = 'nofa_prospect_put'; $args = ['p_id' => $id, 'p_data' => $d]; }
    elseif ($a === 'apri_push') { $b = body(); $rows = array_slice(is_array($b['rows'] ?? null) ? $b['rows'] : [], 0, 500); foreach ($rows as &$rw) { if (isset($rw['data']['phone'])) { unset($rw['data']['phone']); } } unset($rw); $fn = 'nofa_push_deliveries'; $args = ['p_rows' => $rows]; }
    elseif ($a === 'apri_routes') { $fn = 'nofa_routes'; $args = []; }
    elseif ($a === 'apri_stock') { $fn = 'nofa_stock'; $args = []; }
    elseif ($a === 'apri_cost_push') { $b = body(); $d = is_array($b['data'] ?? null) ? $b['data'] : []; $fn = 'nofa_push_cost'; $args = ['p_data' => $d]; }
    elseif ($a === 'apri_stock_push') { $b = body(); $d = is_array($b['data'] ?? null) ? $b['data'] : []; $fn = 'nofa_push_stock'; $args = ['p_data' => $d]; }
    elseif ($a === 'apri_dstatus') { $since = (string) ($_GET['since'] ?? ''); $fn = 'nofa_delivery_status'; $args = ['p_since' => preg_match('/^[0-9T:\.\-\+ Z]{10,40}$/', $since) ? $since : null]; }
    else { $fn = 'nofa_delivery_proof'; $args = ['p_id' => substr((string) ($_GET['id'] ?? ''), 0, 60)]; }
    $r = apri_rpc($fn, ['p_token' => $t['v']] + $args, $code);
    if ($r === false || $code >= 400) { out(['ok' => false, 'err' => 'apri_http', 'code' => $code, 'body' => substr((string) $r, 0, 300)]); }
    $j = json_decode($r, true);
    if ($a === 'apri_stock' && is_array($j) && is_array($j['products'] ?? null)) { $PT = stock_pend_tot($db); foreach ($j['products'] as &$pq) { if (!is_array($pq) || !isset($pq['un'])) { continue; } $ix = apri_idx($pq['name'] ?? ''); if ($ix < 0 || empty($PT[$ix])) { continue; } $take = min((float) $pq['un'], $PT[$ix]); $pq['un'] = (float) $pq['un'] - $take; $PT[$ix] -= $take; } unset($pq); }
    if ($a === 'apri_proof' && ($_GET['html'] ?? '') === '1') {
      header('Content-Type: text/html; charset=utf-8'); header("Content-Security-Policy: default-src 'none'; img-src data:; style-src 'unsafe-inline'");
      $h = fn($x) => htmlspecialchars((string) $x, ENT_QUOTES, 'UTF-8'); $img = fn($x) => (is_string($x) && preg_match('#^data:image/(jpeg|png);base64,[A-Za-z0-9+/=]+$#', $x)) ? $x : '';
      echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Առաքման ապացույց</title><body style="margin:0;padding:18px;font:15px system-ui,sans-serif;background:#F6F1E3;color:#133B30"><h2 style="margin:0 0 4px">🚚 ' . $h($_GET['id'] ?? '') . '</h2><p style="margin:0 0 14px;color:#5E6A63">' . $h($j['at'] ?? '') . ($j['signer'] ?? '' ? ' · ստացավ՝ ' . $h($j['signer']) : '') . '</p>';
      if ($img($j['photo'] ?? '')) { echo '<h3>📷 Նկար</h3><img style="max-width:100%;border-radius:12px" src="' . $img($j['photo']) . '">'; }
      if ($img($j['sig'] ?? '')) { echo '<h3>✍️ Ստորագրություն</h3><img style="max-width:100%;background:#fff;border-radius:12px;border:1px solid #ddd" src="' . $img($j['sig']) . '">'; }
      if (!$img($j['photo'] ?? '') && !$img($j['sig'] ?? '')) { echo '<p>Ապացույց չկա։</p>'; }
      exit;
    }
    out(['ok' => true, 'data' => $j]);
  case 'track': // public: one delivery's status for the customer tracking page (Track.html?t=...)
    $tk = (string) ($_GET['t'] ?? ''); if (!preg_match('/^[a-f0-9]{20}$/', $tk)) { out(['ok' => false, 'err' => 'bad'], 400); }
    $t = kv_get($db, '__apri_token'); if (!$t) { out(['ok' => false, 'err' => 'off'], 503); }
    $r = apri_rpc('nofa_track', ['p_token' => $t['v'], 'p_tok' => $tk], $code);
    if ($r === false || $code >= 400) { out(['ok' => false, 'err' => 'apri_http'], 502); }
    $j = json_decode($r, true); if (!is_array($j)) { out(['ok' => false, 'err' => 'none'], 404); }
    out(['ok' => true, 'd' => $j]);
  case 'apri_track': // admin: tracking codes + times for stops (to copy the link or text the customer)
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); }
    $t = kv_get($db, '__apri_token'); if (!$t) { out(['ok' => false, 'err' => 'no_token']); }
    $b = body(); $ids = array_values(array_filter(array_map(function ($x) { return substr((string) $x, 0, 60); }, array_slice(is_array($b['ids'] ?? null) ? $b['ids'] : [], 0, 500)), 'strlen'));
    $r = apri_rpc('nofa_track_tokens', ['p_token' => $t['v'], 'p_ids' => $ids], $code);
    if ($r === false || $code >= 400) { out(['ok' => false, 'err' => 'apri_http', 'code' => $code, 'body' => substr((string) $r, 0, 300)]); }
    out(['ok' => true, 'data' => json_decode($r, true) ?: []]);
  case 'sms_cfg': // admin: SMS provider (Telnyx or Twilio); the key stays on the server and is never returned
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); }
    $b = body(); $pv = in_array($b['provider'] ?? '', ['telnyx', 'twilio'], true) ? $b['provider'] : '';
    if ($pv === '') { kv_put($db, '__sms', json_encode([])); out(['ok' => true, 'on' => false]); }
    $key = trim((string) ($b['key'] ?? '')); $sid = trim((string) ($b['sid'] ?? '')); $from = sms_e164($b['from'] ?? '');
    if ($key === '' || !$from || ($pv === 'twilio' && !preg_match('/^AC[a-f0-9]{32}$/', $sid))) { out(['ok' => false, 'err' => 'format']); }
    kv_put($db, '__sms', json_encode(['provider' => $pv, 'key' => $key, 'sid' => $sid, 'from' => $from, 't' => now_ms()])); out(['ok' => true, 'on' => true]);
  case 'sms_optin': // public: customer ticks/unticks the SMS consent box at checkout; kept as proof of opt-in (TCPA / toll-free verification)
    $b = body(); $ph = sms_e164($b['phone'] ?? ''); if ($ph === '') { out(['ok' => false, 'err' => 'phone']); }
    $ip = substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 64); $rk = '__smsor|' . $ip; $rr = kv_get($db, $rk); $rv = $rr ? (json_decode($rr['v'], true) ?: []) : []; $rv = array_values(array_filter((array) $rv, function ($t) { return $t > now_ms() - 3600000; })); if (count($rv) >= 30) { out(['ok' => false, 'err' => 'rate'], 429); } $rv[] = now_ms(); kv_put($db, $rk, json_encode($rv));
    $or = kv_get($db, '__sms_optin'); $ov = $or ? (json_decode($or['v'], true) ?: []) : [];
    $ov[$ph] = ['on' => !empty($b['on']), 't' => now_ms(), 'src' => substr(preg_replace('/[^a-z_]/', '', (string) ($b['src'] ?? 'checkout')), 0, 20), 'ip' => $ip, 'txt' => substr((string) ($b['txt'] ?? ''), 0, 400), 'l' => ($b['l'] ?? '') === 'hy' ? 'hy' : 'en'];
    kv_put($db, '__sms_optin', json_encode($ov)); out(['ok' => true]);
  case 'notify_req': // public: "notify me when available" for a coming-soon item
    $b = body(); $i = (int) ($b['i'] ?? -1); $em = strtolower(trim((string) ($b['em'] ?? ''))); $ph = preg_replace('/\D/', '', (string) ($b['ph'] ?? ''));
    if ($i < 0 || $i > 10) { out(['ok' => false, 'err' => 'item']); } if (!filter_var($em, FILTER_VALIDATE_EMAIL)) { $em = ''; } if (strlen($ph) < 10) { $ph = ''; } if ($em === '' && $ph === '') { out(['ok' => false, 'err' => 'contact']); }
    $ip = substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 64); $rk = '__ntfr|' . $ip; $rr = kv_get($db, $rk); $rv = $rr ? (json_decode($rr['v'], true) ?: []) : []; $rv = array_values(array_filter((array) $rv, function ($t) { return $t > now_ms() - 3600000; })); if (count($rv) >= 20) { out(['ok' => false, 'err' => 'rate'], 429); } $rv[] = now_ms(); kv_put($db, $rk, json_encode($rv));
    $R = json_decode((kv_get($db, '__notify') ?: ['v' => '[]'])['v'], true) ?: [];
    $dup = false; foreach ($R as $r) { if (empty($r['done']) && (int) ($r['i'] ?? -1) === $i && (($em !== '' && ($r['em'] ?? '') === $em) || ($ph !== '' && ($r['ph'] ?? '') === $ph))) { $dup = true; break; } }
    $sms = !empty($b['sms']) && $ph !== ''; if (!$dup) { $R[] = ['i' => $i, 'em' => $em, 'ph' => $ph, 'sms' => $sms, 'l' => ($b['l'] ?? '') === 'hy' ? 'hy' : 'en', 't' => now_ms()];
    if ($sms) { $p164 = sms_e164($ph); $or = kv_get($db, '__sms_optin'); $ov = $or ? (json_decode($or['v'], true) ?: []) : []; if (empty($ov[$p164]['on'])) { $ov[$p164] = ['on' => false, 'one' => 'notify', 't' => now_ms(), 'src' => 'notify', 'ip' => $ip, 'l' => ($b['l'] ?? '') === 'hy' ? 'hy' : 'en']; kv_put($db, '__sms_optin', json_encode($ov)); } }
    kv_put($db, '__notify', json_encode(array_slice($R, -2000), JSON_UNESCAPED_UNICODE)); }
    if ($em !== '') { // confirmation email right away (Armen 2026-12-02): "we got your request, we'll write when it's available"
      try { $m = mail_cfg($db); if (!empty($m['user'])) { $hy = ($b['l'] ?? '') === 'hy'; $NE = ['Gata', 'Khash', 'Khash Broth', 'Khash Set', 'Khinkali', 'Pelmeni', 'Blinchik', 'Mijukov Kufta', 'Chicken Kiev', 'Chicken Cutlets', 'Beef Cutlets']; $nm = $hy ? pn_names()[$i] : $NE[$i]; $e = null;
        smtp_send($m, $em, $hy ? ('Ձեր խնդրանքն ընդունված է՝ ' . $nm) : ('We got your request: ' . $nm),
          mail_tpl($hy ? 'Կտեղեկացնենք' : "We'll let you know", '<p style="font-size:15px;margin:0 0 14px">' . ($hy ? 'Շնորհակալություն։ Ստացանք Ձեր խնդրանքը. հենց <b>' . mail_esc($nm) . '</b>-ը կրկին հասանելի լինի, մենք մեկ անգամ կգրենք Ձեզ' . ($sms ? ' նաև SMS-ով' : '') . '։' : 'Thank you! We got your request. As soon as <b>' . mail_esc($nm) . '</b> is available again, we will write to you once' . ($sms ? ' and send one text' : '') . '.') . '</p><p style="margin:0"><a href="https://nectarofarmenia.com/Main.dc.html#shop" style="display:inline-block;background:#1D5545;color:#F7F3EA;padding:12px 22px;border-radius:999px;text-decoration:none;font-weight:bold">' . ($hy ? 'Տեսնել այլ ապրանքներ' : 'See other products') . '</a></p>', $hy ? 'hy' : 'en'), $e); } } catch (Throwable $e) {}
    }
    out(['ok' => true]);
  case 'notify_list': // admin: who is waiting for which item
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); }
    $R = json_decode((kv_get($db, '__notify') ?: ['v' => '[]'])['v'], true) ?: []; $cnt = array_fill(0, 11, 0); foreach ($R as $r) { if (empty($r['done'])) { $cnt[(int) ($r['i'] ?? 0)]++; } } out(['ok' => true, 'waiting' => $cnt, 'names' => pn_names()]);
  case 'sms_tick': // public & idempotent: send any order SMS that is due (Hostinger cron calls this every 5 minutes); rate limited to once a minute
    $nt = ['n' => 0]; try { $nt = notify_tick($db); } catch (Throwable $e) {}
    $im = []; try { $im = inv_mail_tick($db); } catch (Throwable $e) {}
    $cm = []; try { $cm = call_mail_tick($db); } catch (Throwable $e) {}
    try { strep_tick($db); } catch (Throwable $e) {}
    $ph0 = ['n' => 0]; try { $ph0 = pay_hold_tick($db); } catch (Throwable $e) {}
    $smr = sms_tick($db); $gd = null; try { $gd = geo_db_update($db); } catch (Throwable $e) {} // monthly local IP-location database (no visitor IP leaves the server)
    out($smr + ['ok' => true, 'notified' => $nt['n'], 'invmail' => $im, 'callmail' => $cm, 'payhold' => $ph0['n'], 'geodb' => isset($gd['skip']) ? (is_file(geo_dir() . '/dbip-city-lite.mmdb') ? 'ready' : 'waiting ' . json_encode($gd['res'] ?? null)) : ($gd['res'] ?? null)]);
  case 'sms_auto': // admin: turn automatic order SMS on/off, see the last messages
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); }
    $b = body(); $A = json_decode((kv_get($db, '__sms_auto') ?: ['v' => '{"on":true}'])['v'], true) ?: []; if (isset($b['on'])) { $A['on'] = !empty($b['on']); kv_put($db, '__sms_auto', json_encode($A)); }
    $L = json_decode((kv_get($db, '__sms_log') ?: ['v' => '[]'])['v'], true) ?: []; $OP = json_decode((kv_get($db, '__sms_optin') ?: ['v' => '{}'])['v'], true) ?: [];
    $c0 = sms_conf($db); $chk = 0;
    if (!empty($c0['key']) && ($c0['provider'] ?? '') !== 'twilio') { for ($i = count($L) - 1; $i >= 0 && $chk < 10; $i--) { $tid = $L[$i][5] ?? ''; if (!$tid || preg_match('/^(delivered|delivery_failed|sending_failed|delivery_unconfirmed)/', (string) ($L[$i][6] ?? ''))) { continue; } $chk++;
      $ch = curl_init('https://api.telnyx.com/v2/messages/' . rawurlencode($tid)); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $c0['key']]]); $rr = json_decode((string) curl_exec($ch), true); curl_close($ch);
      $to0 = $rr['data']['to'][0] ?? []; $stt = (string) ($to0['status'] ?? ''); if ($stt) { $L[$i][6] = $stt . (!empty($to0['carrier']) ? ' · ' . $to0['carrier'] : ''); } }
      if ($chk) { kv_put($db, '__sms_log', json_encode(array_slice($L, -100), JSON_UNESCAPED_UNICODE)); } }
    out(['ok' => true, 'on' => !empty($A['on']), 'log' => array_slice($L, -30), 'optins' => count(array_filter($OP, function ($o) { return !empty($o['on']); })), 'tick' => (int) ((kv_get($db, '__sms_tick') ?: ['v' => '0'])['v'])]);
  case 'sms_info':
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); }
    $c = sms_conf($db); out(['ok' => true, 'on' => !empty($c['key']), 'provider' => $c['provider'] ?? '', 'from' => isset($c['from']) ? substr($c['from'], 0, -4) . '••••' : '']);
  case 'ord_confirm': // admin: confirm an order's delivery day + approximate time and e-mail the customer «your order is confirmed» (Armen 2026-12-16)
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); }
    $b = body(); $no = substr(preg_replace('/[^A-Za-z0-9-]/', '', (string) ($b['no'] ?? '')), 0, 40); $to = trim((string) ($b['email'] ?? ''));
    $day = (string) ($b['day'] ?? ''); $slot = substr(trim((string) ($b['slot'] ?? '')), 0, 40); $hy = ($b['lang'] ?? 'en') === 'hy';
    if ($no === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) { out(['ok' => false, 'err' => 'bad']); }
    $CF = json_decode((kv_get($db, '__ordconf') ?: ['v' => '{}'])['v'], true) ?: []; $rec = ['day' => $day, 'slot' => $slot, 'at' => gmdate('c'), 'mail' => false, 'to' => $to];
    $m = mail_cfg($db); $err = null;
    if (!filter_var($to, FILTER_VALIDATE_EMAIL) || preg_match('/\.pending@/i', $to)) { $err = 'no_email'; } /* placeholder of a store without e-mail */
    elseif (empty($m['user'])) { $err = 'no_mail'; }
    else {
      $dt = DateTime::createFromFormat('Y-m-d', $day, new DateTimeZone('America/Los_Angeles'));
      $MH = ['հունվարի', 'փետրվարի', 'մարտի', 'ապրիլի', 'մայիսի', 'հունիսի', 'հուլիսի', 'օգոստոսի', 'սեպտեմբերի', 'հոկտեմբերի', 'նոյեմբերի', 'դեկտեմբերի'];
      $dL = $hy ? ((int) $dt->format('j') . ' ' . $MH[(int) $dt->format('n') - 1]) : $dt->format('l, F j');
      $nm = trim((string) ($b['name'] ?? '')); $tot = (float) ($b['total'] ?? 0);
      $inner = '<p style="margin:0 0 14px;font-size:16px">' . ($hy ? 'Բարև' : 'Hello') . ($nm !== '' ? ' ' . mail_esc($nm) : '') . ',</p>'
        . '<p style="margin:0 0 14px;font-size:15px">' . ($hy ? 'Ձեր պատվերը <b>' . mail_esc($no) . '</b> հաստատված է ✓' : 'Your order <b>' . mail_esc($no) . '</b> is confirmed ✓') . '</p>'
        . '<table style="width:100%;border-collapse:collapse;font-size:15px"><tr><td style="padding:8px 0;color:#5C6660">' . ($hy ? 'Առաքման օր' : 'Delivery day') . '</td><td style="padding:8px 0;text-align:right;font-weight:bold">' . mail_esc($dL) . '</td></tr>'
        . ($slot !== '' ? '<tr><td style="padding:8px 0;color:#5C6660">' . ($hy ? 'Մոտավոր ժամ' : 'Approximate time') . '</td><td style="padding:8px 0;text-align:right;font-weight:bold">' . mail_esc($slot) . '</td></tr>' : '')
        . ($tot > 0 ? '<tr><td style="padding:8px 0;color:#5C6660;border-top:1px solid #E4DCC8">' . ($hy ? 'Գումար' : 'Total') . '</td><td style="padding:8px 0;text-align:right;font-weight:bold;color:#1D5545;border-top:1px solid #E4DCC8">$' . number_format($tot, 2) . '</td></tr>' : '') . '</table>'
        . '<p style="margin:16px 0 0;font-size:15px">' . ($hy ? 'Առաքման օրը վարորդը ճանապարհին լինելիս կստանաք հետևելու հղում։' : 'On the delivery day you will get a tracking link when the driver is on the way.') . '</p>'
        . '<p style="margin:16px 0 0;color:#6B756F;font-size:13px">' . ($hy ? 'Հարցերի դեպքում պատասխանեք այս նամակին կամ զանգահարեք +1 (515) 588-5555։' : 'Questions? Reply to this email or call +1 (515) 588-5555.') . '</p>';
      $OPT = json_decode((kv_get($db, '__sms_optin') ?: ['v' => '{}'])['v'], true) ?: []; $ph = sms_e164($b['phone'] ?? ''); $smsOn = $ph !== '' && !empty($OPT[$ph]['on']);
      $acct = 'https://nectarofarmenia.com/' . (!empty($b['w']) ? 'PartnerAccount.dc.html' : 'MyAccount.dc.html');
      if (!$smsOn) { $inner .= '<p style="margin:16px 0 0;padding:12px 14px;border-radius:12px;background:#F4F8F5;font-size:14px">📲 ' . ($hy ? 'Ուզո՞ւմ եք պատվերների մասին նաև SMS ստանալ։ Միացրեք SMS ծանուցումները ձեր էջում՝ ' : 'Want texts about your orders too? Turn on text notifications on your page: ') . '<a href="' . mail_esc($acct) . '" style="color:#1D5545;font-weight:bold">' . ($hy ? 'Իմ էջը' : 'My account') . '</a></p>'; }
      $e = null; $ok = smtp_send($m, $to, ($hy ? 'Պատվերը հաստատված է · ' : 'Order confirmed · ') . $no . ' · Nectar of Armenia', mail_tpl($hy ? 'Ձեր պատվերը հաստատված է ✓' : 'Your order is confirmed ✓', $inner, $hy ? 'hy' : 'en'), $e);
      $rec['mail'] = (bool) $ok; if (!$ok) { $err = 'send: ' . substr((string) $e, 0, 120); }
      if ($smsOn) { $c = sms_conf($db); $se = null; $sok = false; if (!empty($c['key'])) { $txt = $hy ? ('Nectar of Armenia ✓ Պատվերը ' . $no . ' հաստատված է · ' . $dL . ($slot !== '' ? ', ' . $slot : '') . '։ Անջատել՝ STOP') : ('Nectar of Armenia: order ' . $no . ' confirmed · ' . $dL . ($slot !== '' ? ', ' . $slot : '') . '. Reply STOP to opt out.'); $sok = sms_one($c, $ph, $txt, $se);
          $LG = json_decode((kv_get($db, '__sms_log') ?: ['v' => '[]'])['v'], true) ?: []; $LG[] = [gmdate('c'), $no, 'confirm', $sok, $sok ? '' : $se, (string) ($GLOBALS['__sms_id'] ?? '')]; kv_put($db, '__sms_log', json_encode(array_slice($LG, -100), JSON_UNESCAPED_UNICODE)); } $rec['sms'] = $sok ? 'sent' : ('failed: ' . substr((string) ($se ?: 'no sms setup'), 0, 80)); } else { $rec['sms'] = 'off'; }
    }
    $CF[$no] = $rec; kv_put($db, '__ordconf', json_encode(array_slice($CF, -400, null, true), JSON_UNESCAPED_UNICODE));
    out(['ok' => $err === null, 'err' => $err, 'rec' => $rec]);
  case 'pay_req': // admin: «we're waiting for payment to confirm your order» e-mail to a store (Armen 2026-12-21; addressed to the business name, never a person)
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); }
    $b = body(); $no = substr(preg_replace('/[^A-Za-z0-9-]/', '', (string) ($b['no'] ?? '')), 0, 40); $to = trim((string) ($b['email'] ?? ''));
    $biz = substr(trim((string) ($b['biz'] ?? '')), 0, 80); $tot = (float) ($b['total'] ?? 0); $day = (string) ($b['day'] ?? '');
    if ($no === '' || !filter_var($to, FILTER_VALIDATE_EMAIL) || preg_match('/\.pending@/i', $to)) { out(['ok' => false, 'err' => 'no_email']); }
    $m = mail_cfg($db); if (empty($m['user'])) { out(['ok' => false, 'err' => 'no_mail']); }
    $dL = ''; if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) { $dt = DateTime::createFromFormat('Y-m-d', $day, new DateTimeZone('America/Los_Angeles')); $dL = $dt->format('l, M j'); }
    $info = '$' . number_format($tot, 2) . ($dL !== '' ? ', delivery ' . $dL : '');
    $link = 'https://nectarofarmenia.com/PartnerAccount.dc.html';
    $inner = '<p style="margin:0 0 14px;font-size:16px">Hello' . ($biz !== '' ? ' ' . mail_esc($biz) . ' team' : '') . ',</p>'
      . '<p style="margin:0 0 14px;font-size:15px">Thank you for your order <b>' . mail_esc($no) . '</b> (' . mail_esc($info) . '). To confirm your delivery, we\'re waiting for payment.</p>'
      . '<p style="margin:0 0 14px;font-size:15px">You can pay by card or Zelle on your account page:</p>'
      . '<p style="margin:0 0 16px"><a href="' . $link . '" style="display:inline-block;background:#1D5545;color:#ffffff;text-decoration:none;font-weight:bold;padding:12px 22px;border-radius:999px">Pay for order ' . mail_esc($no) . '</a></p>'
      . '<p style="margin:0 0 14px;font-size:15px">Or send Zelle to <b>(515) 588-5555</b> with the order number in the memo. As soon as the payment arrives, we\'ll confirm the delivery time.</p>'
      . '<p style="margin:0;font-size:15px">Thank you!<br>Nectar of Armenia</p>';
    $e = null; $ok = smtp_send($m, $to, 'Payment needed to confirm order ' . $no . ' · Nectar of Armenia', mail_tpl('Waiting for your payment', $inner, 'en'), $e);
    $PR = json_decode((kv_get($db, '__payreq') ?: ['v' => '{}'])['v'], true) ?: []; $PR[$no] = ['at' => gmdate('c'), 'to' => $to, 'ok' => (bool) $ok];
    kv_put($db, '__payreq', json_encode(array_slice($PR, -400, null, true), JSON_UNESCAPED_UNICODE));
    out(['ok' => (bool) $ok, 'err' => $ok ? null : ('send: ' . substr((string) $e, 0, 120)), 'rec' => $PR[$no]]);
  case 'ord_conf_get': // admin: confirmations already sent
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); }
    out(['ok' => true, 'data' => json_decode((kv_get($db, '__ordconf') ?: ['v' => '{}'])['v'], true) ?: (object) []]);
  case 'sms_send': // admin: [{to, text}] up to 100 per call
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); }
    $c = sms_conf($db); if (empty($c['key'])) { out(['ok' => false, 'err' => 'no_sms']); }
    $b = body(); $res = [];
    foreach (array_slice(is_array($b['msgs'] ?? null) ? $b['msgs'] : [], 0, 100) as $m) {
      $to = sms_e164($m['to'] ?? ''); $tx = mb_substr(trim((string) ($m['text'] ?? '')), 0, 480); $id = substr((string) ($m['id'] ?? ''), 0, 60);
      if (!$to || $tx === '') { $res[] = ['id' => $id, 'ok' => false, 'err' => 'bad']; continue; }
      $e = null; $ok = sms_one($c, $to, $tx, $e); $res[] = ['id' => $id, 'ok' => $ok, 'err' => $ok ? '' : $e];
    }
    out(['ok' => true, 'res' => $res]);
  case 'stripe_cfg': // admin: save Stripe secret key (server-only, never returned)
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); }
    $b = body(); $sk = trim((string) ($b['sk'] ?? ''));
    if ($sk === '') { kv_put($db, '__stripe', json_encode([])); out(['ok' => true, 'mode' => '']); }
    if (!preg_match('/^(sk|rk)_(test|live)_[A-Za-z0-9]{10,}$/', $sk)) { out(['ok' => false, 'err' => 'format']); }
    $r = stripe_api($sk, 'GET', 'balance', [], $code); if ($code !== 200) { out(['ok' => false, 'err' => 'stripe', 'code' => $code]); }
    kv_put($db, '__stripe', json_encode(['sk' => $sk, 't' => now_ms()])); out(['ok' => true, 'mode' => strpos($sk, '_live_') !== false ? 'live' : 'test']);
  case 'stripe_pk': // admin: save Stripe publishable key (public by design)
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); }
    $b = body(); $pk = trim((string) ($b['pk'] ?? '')); if ($pk !== '' && !preg_match('/^pk_(test|live)_[A-Za-z0-9]{10,}$/', $pk)) { out(['ok' => false, 'err' => 'format']); }
    kv_put($db, '__stripe_pk', json_encode(['pk' => $pk])); out(['ok' => true]);
  case 'stripe_info': // admin: is a key set, which mode (never the key)
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); }
    $sk = stripe_sk($db); $pkr = kv_get($db, '__stripe_pk'); $pkv = $pkr ? ((json_decode($pkr['v'], true) ?: [])['pk'] ?? '') : ''; out(['ok' => true, 'pk' => $pkv !== '', 'pkmode' => $pkv === '' ? '' : (strpos($pkv, '_live_') !== false ? 'live' : 'test'), 'on' => $sk !== '', 'mode' => $sk === '' ? '' : (strpos($sk, '_live_') !== false ? 'live' : 'test'), 'tail' => $sk === '' ? '' : substr($sk, -4)]);
  case 'pay_create': // customer: Stripe Checkout for a retail web order; amounts computed here, not trusted from the browser
    $sk = stripe_sk($db); if ($sk === '') { out(['ok' => false, 'err' => 'off']); }
    $b = body(); $no = preg_replace('/[^A-Za-z0-9-]/', '', (string) ($b['no'] ?? '')); if ($no === '') { out(['ok' => false, 'err' => 'no']); }
    $P = [20.00, 19.95, 15.95, 60.00, 25.00, 32.00, 30.00, 35.00, 21.00, 15.00, 18.00]; $ids = ['gata', 'khash', 'khbroth', 'khset', 'khinkali', 'pelmeni', 'blinchik', 'kufta', 'kiev', 'chcut', 'beefcut'];
    $N = ['Gata', 'Khash', 'Khash Broth', 'Khash Set', 'Khinkali', 'Pelmeni', 'Blinchik', 'Mijukov Kufta', 'Chicken Kiev', 'Chicken Cutlets', 'Beef Cutlets'];
    $cr = kv_get($db, 'noa-cost-v2'); if ($cr) { $cv = json_decode($cr['v'], true) ?: []; foreach (($cv['prod'] ?? []) as $pd) { $k = array_search((string) ($pd['id'] ?? ''), $ids, true); $v = (float) (($pd['pr'] ?? [])[0] ?? 0); if ($k !== false && $v > 0) { $P[$k] = round($v, 2); } } }
    $lines = []; $mlines = []; $sub = 0; $form = ['mode' => 'payment', 'client_reference_id' => $no, 'metadata[order]' => $no, 'payment_intent_data[metadata][order]' => $no, 'payment_intent_data[statement_descriptor_suffix]' => substr($no, -10)];
    $SO = json_decode((kv_get($db, 'noa-soldout') ?: ['v' => '[]'])['v'], true) ?: []; foreach ((array) ($b['items'] ?? []) as $it) { $pi0 = (int) ($it[0] ?? -1); if ($pi0 >= 0 && !empty($SO[$pi0]) && (int) ($it[1] ?? 0) > 0) { out(['ok' => false, 'err' => 'soldout', 'i' => $pi0]); } }
    $i = 0; foreach ((array) ($b['items'] ?? []) as $it) { $pi = (int) ($it[0] ?? -1); $q = (int) ($it[1] ?? 0); if ($pi < 0 || $pi > 10 || $q < 1 || $q > 200 || $P[$pi] <= 0) { continue; }
      $form["line_items[$i][price_data][currency]"] = 'usd'; $form["line_items[$i][price_data][product_data][name]"] = $N[$pi]; $form["line_items[$i][price_data][unit_amount]"] = (int) round($P[$pi] * 100); $form["line_items[$i][quantity]"] = $q; $sub += $P[$pi] * $q; $mlines[] = [$N[$pi], $q, $P[$pi] * $q]; $i++; }
    if (!$i) { out(['ok' => false, 'err' => 'empty']); }
    $fee = 0; if (($b['fm'] ?? 'del') === 'del') {
      $pc = json_decode((kv_get($db, 'noa-paycfg') ?: ['v' => '{}'])['v'], true) ?: []; $f1 = isset($pc['delFee']) && $pc['delFee'] !== '' ? (float) $pc['delFee'] : 7; $f2 = isset($pc['delFee2']) && $pc['delFee2'] !== '' ? (float) $pc['delFee2'] : 14;
      $Z = ['Glendale' => 1, 'Burbank' => 1, 'Montrose' => 1, 'La Crescenta' => 1, 'La Cañada Flintridge' => 1, 'Eagle Rock' => 1, 'Atwater Village' => 1, 'Sun Valley' => 1, 'Toluca Lake' => 1, 'Universal City' => 1, 'Valley Village' => 1, 'North Hollywood' => 1, 'Studio City' => 1, 'Sunland' => 1, 'Tujunga' => 1, 'Hollywood' => 1, 'Pasadena' => 1, 'Altadena' => 1, 'South Pasadena' => 1, 'Los Angeles' => 2, 'West Hollywood' => 1, 'Pacoima' => 1, 'Arleta' => 1, 'Panorama City' => 1, 'Van Nuys' => 2, 'Sherman Oaks' => 2, 'Encino' => 2, 'Tarzana' => 2, 'Reseda' => 2, 'Northridge' => 2, 'Granada Hills' => 2, 'Porter Ranch' => 2, 'Chatsworth' => 2, 'Woodland Hills' => 2, 'Sylmar' => 2, 'Mission Hills' => 2, 'North Hills' => 2, 'Lake Balboa' => 2, 'Canoga Park' => 2]; $zr = kv_get($db, 'noa-cities'); if ($zr) { $zc = json_decode($zr['v'], true) ?: []; if (!empty($zc['cities']) && is_array($zc['cities'])) { $Z = $zc['cities']; } }
      $city = strtolower(trim(explode(',', (string) ($b['city'] ?? ''))[0])); $zone = 0; foreach ($Z as $zk => $zv) { if (strtolower($zk) === $city) { $zone = (int) $zv; } }
      if (!$zone) { out(['ok' => false, 'err' => 'zone']); } $fee = $zone === 2 ? $f2 : $f1;
      $ff = isset($pc['freeFrom']) ? (float) $pc['freeFrom'] : 0; if ($ff > 0 && $sub >= $ff) { $fee = 0; } }
    if ($fee > 0) { $form["line_items[$i][price_data][currency]"] = 'usd'; $form["line_items[$i][price_data][product_data][name]"] = 'Delivery'; $form["line_items[$i][price_data][unit_amount]"] = (int) round($fee * 100); $form["line_items[$i][quantity]"] = 1; }
    $em = trim((string) ($b['email'] ?? '')); if (filter_var($em, FILTER_VALIDATE_EMAIL)) { $form['customer_email'] = $em; }
    $host = ($https ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'nectarofarmenia.com'); $base = $host . rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/api/api.php')), '/');
    if (!empty($b['embed'])) { $form['ui_mode'] = 'embedded'; $form['return_url'] = $base . '/Checkout.dc.html?paid={CHECKOUT_SESSION_ID}&no=' . $no; } else { $form['success_url'] = $base . '/Checkout.dc.html?paid={CHECKOUT_SESSION_ID}&no=' . $no; $form['cancel_url'] = $base . '/Checkout.dc.html?paycancel=' . $no; } $form['submit_type'] = 'pay'; $lc = (string) ($b['lang'] ?? ''); if (in_array($lc, ['en', 'ru', 'es'], true)) { $form['locale'] = $lc; }
    $r = stripe_api($sk, 'POST', 'checkout/sessions', $form, $code); $j = json_decode((string) $r, true) ?: [];
    if ($code !== 200 || (empty($j['url']) && empty($j['client_secret']))) { out(['ok' => false, 'err' => 'stripe', 'msg' => $j['error']['message'] ?? '']); }
    kv_put($db, '__pay|' . $no, json_encode(['sid' => $j['id'], 'amt' => round($sub + $fee, 2), 'fee' => $fee, 't' => now_ms(), 'lines' => $mlines, 'email' => $em, 'name' => (string) ($b['name'] ?? ''), 'phone' => (string) ($b['phone'] ?? ''), 'addr' => (string) ($b['addr'] ?? ''), 'day' => (string) ($b['day'] ?? ''), 'fm' => (string) ($b['fm'] ?? 'del'), 'site' => $base . '/MyAccount.dc.html'], JSON_UNESCAPED_UNICODE));
    out(['ok' => true, 'url' => $j['url'] ?? '', 'cs' => $j['client_secret'] ?? '', 'total' => round($sub + $fee, 2), 'fee' => $fee]);
  case 'stripe_perm': // admin: can our Stripe key do the credit-only card flow? (reads only; nothing is charged)
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); } $sk = stripe_sk($db); if ($sk === '') { out(['ok' => false, 'err' => 'off']); }
    $c1 = 0; $r1 = json_decode((string) stripe_api($sk, 'GET', 'confirmation_tokens/ctoken_permcheck', [], $c1), true) ?: []; $c2 = 0; $r2 = json_decode((string) stripe_api($sk, 'GET', 'payment_intents', ['limit' => 1], $c2), true) ?: [];
    $c3 = 0; $r3 = json_decode((string) stripe_api($sk, 'POST', 'payment_intents', ['amount' => 1, 'currency' => 'usd'], $c3), true) ?: []; /* below the $0.50 minimum: Stripe refuses it (400) if we may create, 403 if not — nothing is created */
    out(['ok' => true, 'key' => substr($sk, 0, 8) . '…', 'pi_create' => [$c3, (string) ($r3['error']['message'] ?? '')], 'confirmation_tokens' => [$c1, (string) ($r1['error']['message'] ?? '')], 'payment_intents' => [$c2, (string) ($r2['error']['message'] ?? '')]]);
  case 'pay_ct': // wholesale customer: card payment through the Payment Element. Reads the card type from the ConfirmationToken:
    // +3% only for a CREDIT card (Visa/Mastercard rules, legal 2026-12-15). dry=1: only says the fee and total (shown before paying).
    $sk = stripe_sk($db); if ($sk === '') { out(['ok' => false, 'err' => 'off']); }
    $b = body(); $me = cust_rec($db, $b['em'] ?? '', 'biz', $b['tok'] ?? ''); if (!$me) { $me = cust_rec($db, $b['em'] ?? '', 'retail', $b['tok'] ?? ''); } if (!$me) { out(['ok' => false, 'err' => 'auth'], 401); } mem_no_pay($me);
    $em = strtolower(trim((string) $b['em'])); $ref = substr(preg_replace('/[^A-Za-z0-9:,_\-]/', '', (string) ($b['ref'] ?? '')), 0, 200); $ct = preg_replace('/[^A-Za-z0-9_]/', '', (string) ($b['ctoken'] ?? ''));
    $pr = kv_get($db, '__pay|' . $ref); $pv = $pr ? (json_decode($pr['v'], true) ?: []) : [];
    if ($ref === '' || $ct === '' || empty($pv['pe']) || strtolower((string) ($pv['email'] ?? '')) !== $em) { out(['ok' => false, 'err' => 'ref']); }
    $PW0 = json_decode((kv_get($db, '__paidweb') ?: ['v' => '{}'])['v'], true) ?: []; if (!empty($PW0[$ref])) { out(['ok' => false, 'err' => 'paid']); }
    $r = stripe_api($sk, 'GET', 'confirmation_tokens/' . $ct, [], $code); $tk = json_decode((string) $r, true) ?: []; if ($code !== 200) { out(['ok' => false, 'err' => 'stripe', 'msg' => $tk['error']['message'] ?? '']); }
    $pmp = (array) ($tk['payment_method_preview'] ?? []); $credit = card_is_credit($pmp); $funding = (string) ((($pmp['card'] ?? [])['funding'] ?? '') ?: ($pmp['type'] ?? ''));
    $base = round((float) ($pv['amt'] ?? 0), 2); if ($base < 0.5) { out(['ok' => false, 'err' => 'zero']); } $fee = $credit ? card_fee($base) : 0; $tot = round($base + $fee, 2);
    if (!empty($b['dry'])) { out(['ok' => true, 'dry' => 1, 'funding' => $funding, 'credit' => $credit, 'base' => $base, 'fee' => $fee, 'total' => $tot]); }
    if (isset($b['expect']) && abs((float) $b['expect'] - $tot) > 0.005) { out(['ok' => false, 'err' => 'changed', 'total' => $tot]); }
    $isInv = strpos($ref, 'INV:') === 0; $host = ($https ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'nectarofarmenia.com'); $base0 = $host . rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/api/api.php')), '/');
    $form = ['amount' => (int) round($tot * 100), 'currency' => 'usd', 'confirm' => 'true', 'confirmation_token' => $ct, 'payment_method_types[0]' => 'card', 'description' => ($isInv ? 'Invoice #' . ($pv['no'] ?? '') : 'Wholesale order ' . implode(', ', (array) ($pv['nos'] ?? []))) . ' — Nectar of Armenia Inc', 'metadata[order]' => $ref, 'metadata[funding]' => $funding, 'metadata[card_fee]' => number_format($fee, 2, '.', ''), 'return_url' => $base0 . '/PartnerAccount.dc.html?pir=' . ($isInv ? 'i' : 'w')];
    if (filter_var($em, FILTER_VALIDATE_EMAIL)) { $form['receipt_email'] = $em; }
    $r = stripe_api($sk, 'POST', 'payment_intents', $form, $code); $pi = json_decode((string) $r, true) ?: [];
    if ($code !== 200 || empty($pi['id'])) { out(['ok' => false, 'err' => 'stripe', 'msg' => $pi['error']['message'] ?? '']); }
    $lines = (array) ($pv['lines'] ?? []); $lines = array_values(array_filter($lines, function ($l) { return !preg_match('/fee/i', (string) ($l[0] ?? '')); })); if ($fee > 0) { $lines[] = ['Credit card fee (3%)', 1, $fee]; }
    $pv['pi'] = $pi['id']; $pv['funding'] = $funding; $pv['lines'] = $lines; $pv['cents'] = (int) round($tot * 100); if ($isInv) { $pv['fee'] = $fee; } else { $pv['cfee'] = $fee; } $pv['t'] = now_ms();
    kv_put($db, '__pay|' . $ref, json_encode($pv, JSON_UNESCAPED_UNICODE));
    out(['ok' => true, 'status' => (string) ($pi['status'] ?? ''), 'pi' => $pi['id'], 'cs' => ($pi['status'] ?? '') === 'requires_action' ? (string) ($pi['client_secret'] ?? '') : '', 'base' => $base, 'fee' => $fee, 'total' => $tot, 'funding' => $funding]);
  case 'pay_check': // anyone with the session id: confirm with Stripe and record the order as paid (server-side)
    $sk = stripe_sk($db); $b = body(); $sid = preg_replace('/[^A-Za-z0-9_]/', '', (string) ($b['sid'] ?? '')); if ($sk === '' || $sid === '') { out(['ok' => false]); }
    if (strpos($sid, 'pi_') === 0) { /* Payment Element payment: read the PaymentIntent and give it the same shape as a Checkout session */
      $r = stripe_api($sk, 'GET', 'payment_intents/' . $sid, [], $code); $p0 = json_decode((string) $r, true) ?: []; $st0 = (string) ($p0['status'] ?? '');
      $j = ['client_reference_id' => (string) (($p0['metadata'] ?? [])['order'] ?? ''), 'payment_status' => $st0 === 'succeeded' ? 'paid' : 'unpaid', 'status' => $st0 === 'processing' ? 'complete' : 'open', 'amount_total' => (int) ($p0['amount_received'] ?? 0) ?: (int) ($p0['amount'] ?? 0), 'payment_intent' => $sid]; }
    else { $r = stripe_api($sk, 'GET', 'checkout/sessions/' . $sid, [], $code); $j = json_decode((string) $r, true) ?: []; }
    if ($code !== 200) { out(['ok' => false, 'err' => 'stripe']); }
    $no = (string) ($j['client_reference_id'] ?? ''); $paid = ($j['payment_status'] ?? '') === 'paid';
    if ($paid && $no !== '') { $L = json_decode((kv_get($db, '__paidweb') ?: ['v' => '{}'])['v'], true) ?: []; if (empty($L[$no])) { $pr0 = json_decode((kv_get($db, '__pay|' . $no) ?: ['v' => '{}'])['v'], true) ?: []; $L[$no] = ['amt' => ((int) ($j['amount_total'] ?? 0)) / 100, 'base' => isset($pr0['amt']) ? (float) $pr0['amt'] : null, 'fee' => (float) ($pr0['fee'] ?? 0), 'pi' => (string) ($j['payment_intent'] ?? ''), 't' => now_ms()]; kv_put($db, '__paidweb', json_encode($L)); pay_mails($db, $no, ((int) ($j['amount_total'] ?? 0)) / 100); } }
    if (($paid || ($j['status'] ?? '') === 'complete') && strpos($no, 'WSO:') === 0) { $pw0 = json_decode((kv_get($db, '__pay|' . $no) ?: ['v' => '{}'])['v'], true) ?: []; $wem = strtolower((string) ($pw0['email'] ?? '')); if ($wem !== '') { $ok0 = 'noa-ws-orders|' . $wem; $RO = json_decode((kv_get($db, $ok0) ?: ['v' => '[]'])['v'], true) ?: []; $chg = false; foreach ($RO as $i0 => $o0) { if (is_array($o0) && in_array((string) ($o0['no'] ?? ''), (array) ($pw0['nos'] ?? []), true) && empty($o0['paid'])) { if ($paid) { $RO[$i0]['paid'] = true; $RO[$i0]['paidAt'] = gmdate('c'); unset($RO[$i0]['payDue']); } else { $RO[$i0]['payProc'] = true; } $RO[$i0]['pm'] = (string) ($pw0['m'] ?? 'Card'); $chg = true; $RO[$i0]['u'] = now_ms(); } } if ($chg) { kv_put($db, $ok0, json_encode($RO, JSON_UNESCAPED_UNICODE)); } } }
    if (($paid || ($j['status'] ?? '') === 'complete') && strpos($no, 'INV:') === 0) { try { ws_inv_paid($db, substr($no, 4), $paid, $paid ? 'Card' : 'ACH'); } catch (Throwable $e) {} }
    if ($paid) { try { ws_inv_ensure($db); } catch (Throwable $e) {} try { stock_from_site($db); } catch (Throwable $e) {} try { sms_tick($db, true); } catch (Throwable $e) {} }
    out(['ok' => true, 'wso' => strpos($no, 'WSO:') === 0, 'paid' => $paid, 'processing' => !$paid && ($j['status'] ?? '') === 'complete', 'no' => $no, 'amt' => ((int) ($j['amount_total'] ?? 0)) / 100]);
  case 'mail_cfg': // admin: save the order mailbox (password stays on the server)
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); }
    $b = body(); $m = mail_cfg($db); foreach (['user', 'notify', 'host'] as $f) { if (isset($b[$f])) { $m[$f] = trim((string) $b[$f]); } } if (isset($b['port'])) { $m['port'] = (int) $b['port']; } if (!empty($b['pass'])) { $m['pass'] = (string) $b['pass']; }
    kv_put($db, '__mail', json_encode($m)); out(['ok' => true]);
  case 'mail_info':
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); }
    $m = mail_cfg($db); out(['ok' => true, 'user' => $m['user'] ?? '', 'notify' => $m['notify'] ?? '', 'host' => $m['host'] ?? 'smtp.hostinger.com', 'port' => $m['port'] ?? 465, 'pass' => !empty($m['pass'])]);
  case 'mail_demo': // admin: send samples of every customer email (with test data) to one address, to check how they look
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); }
    $b = body(); $to = strtolower(trim((string) ($b['to'] ?? ''))); if (!filter_var($to, FILTER_VALIDATE_EMAIL)) { out(['ok' => false, 'err' => 'bad'], 400); }
    $m = mail_cfg($db); if (empty($m['user'])) { out(['ok' => false, 'err' => 'no_mail']); }
    $btnG = function ($u, $t) { return '<p style="margin:18px 0 0"><a href="' . mail_esc($u) . '" style="display:inline-block;background:#EBA93A;color:#133B30;text-decoration:none;font-weight:bold;padding:12px 22px;border-radius:999px">' . mail_esc($t) . '</a></p>'; };
    $btnD = function ($u, $t) { return '<p style="margin:0"><a href="' . mail_esc($u) . '" style="display:inline-block;background:#1D5545;color:#F7F3EA;padding:12px 22px;border-radius:999px;text-decoration:none;font-weight:bold">' . mail_esc($t) . '</a></p>'; };
    $site = 'https://nectarofarmenia.com'; $T = '[TEST] ';
    $L = [];
    $L[] = [$T . 'Բարի գալուստ Nectar of Armenia', mail_tpl('Բարի գալուստ 🌿', '<p style="margin:0 0 12px;font-size:16px">Բարև Արմեն,</p><p style="margin:0 0 14px">Ուրախ ենք ձեզ տեսնել մեր ընտանիքում։ Ձեր հաշիվը <b>Nectar of Armenia</b>-ում պատրաստ է։</p><table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:4px 0 6px"><tr><td width="34" valign="top" style="font-size:20px;padding:6px 0">🛒</td><td style="padding:6px 0;font-size:15px;color:#33403A">Պատվիրեք մի քանի կտտոցով՝ հասցեն ու տվյալները պահված են։</td></tr><tr><td width="34" valign="top" style="font-size:20px;padding:6px 0">🚚</td><td style="padding:6px 0;font-size:15px;color:#33403A">Առաքում մինչև 48 ժամում կամ անվճար վերցնել Գլենդելից։</td></tr><tr><td width="34" valign="top" style="font-size:20px;padding:6px 0">📦</td><td style="padding:6px 0;font-size:15px;color:#33403A">Հետևեք պատվերին և տեսեք ձեր բոլոր պատվերները մեկ տեղում։</td></tr></table>' . $btnG($site . '/MyAccount.dc.html', 'Իմ էջը') . '<p style="font-size:12.5px;color:#7A817C;margin:18px 0 0">Եթե դուք չեք գրանցվել, պարզապես անտեսեք այս նամակը կամ զանգահարեք +1 (515) 588-5555։</p>', 'hy')];
    $L[] = [$T . 'Ձեր էջը Nectar of Armenia-ում պատրաստ է', mail_tpl('Բարի գալուստ 🌿', '<p style="margin:0 0 12px;font-size:16px">Բարև Your Market,</p><p style="margin:0 0 14px"><b>Nectar of Armenia</b>-ն ձեզ համար ստեղծել է մեծածախ գործընկերոջ էջ։ Այնտեղ կտեսնեք ձեր բոլոր գնումները, հաշիվները և փաստաթղթերը, կարող եք նաև պատվիրել։</p><p style="margin:0">Սեղմեք կոճակը, ընտրեք ձեր գաղտնաբառը, և էջը կդառնա ձերը։ Հղումը գործում է 14 օր։</p>' . $btnG($site . '/Account.dc.html', 'Ընտրել գաղտնաբառ') . '<p style="font-size:12.5px;color:#7A817C;margin:18px 0 0">Հարցերի դեպքում զանգահարեք +1 (515) 588-5555։</p>', 'hy')];
    $L[] = [$T . 'Ձեր խնդրանքն ընդունված է՝ Խինկալի', mail_tpl('Կտեղեկացնենք', '<p style="font-size:15px;margin:0 0 14px">Շնորհակալություն։ Ստացանք Ձեր խնդրանքը. հենց <b>Խինկալի</b>-ը կրկին հասանելի լինի, մենք մեկ անգամ կգրենք Ձեզ նաև SMS-ով։</p>' . $btnD($site . '/Main.dc.html#shop', 'Տեսնել այլ ապրանքներ'), 'hy')];
    $L[] = [$T . 'Արդեն վաճառքում է՝ Խինկալի', mail_tpl('Արդեն վաճառքում է', '<p style="font-size:15px;margin:0 0 14px">Դուք խնդրել էիք տեղեկացնել. <b>Խինկալի</b> արդեն հասանելի է պատվերի համար։</p>' . $btnD($site . '/Main.dc.html#shop', 'Պատվիրել'), 'hy')];
    $tbl = '<table style="width:100%;border-collapse:collapse;font-size:15px"><tr><td style="padding:6px 0">Gata × 1</td><td style="padding:6px 0;text-align:right">$22.00</td></tr><tr><td style="padding:6px 0">Khinkali × 1</td><td style="padding:6px 0;text-align:right">$25.00</td></tr><tr><td style="padding:6px 0">Delivery</td><td style="padding:6px 0;text-align:right">$7.00</td></tr><tr><td style="padding:10px 0;border-top:1px solid #E4DCC8;font-weight:bold">Total paid</td><td style="padding:10px 0;border-top:1px solid #E4DCC8;text-align:right;font-weight:bold;color:#1D5545">$54.00</td></tr></table>';
    $L[] = [$T . 'Payment received — Order NofA-TEST', mail_tpl('Thank you! Payment received ✓', '<p style="margin:0 0 14px;font-size:15px">Order NofA-TEST is confirmed. We are getting it ready.</p>' . $tbl . '<p style="margin:12px 0 0;font-size:15px">Delivery: 64 N Mar Vista Ave, Pasadena, CA 91106<br>Date: 2026-12-04</p>' . $btnG($site . '/MyAccount.dc.html', 'View my order') . '<p style="margin:16px 0 0;color:#6B756F;font-size:13px">Questions? Reply to this email or call +1 (515) 588-5555.</p>')];
    $L[] = [$T . 'Reset your password — Nectar of Armenia', mail_tpl('Reset your password', '<p style="font-size:15px;margin:0 0 16px">Press the button to choose a new password. The link works for 1 hour.<br><span style="color:#6B756F">Սեղմեք կոճակը՝ նոր գաղտնաբառ ընտրելու համար։ Հղումը գործում է 1 ժամ։</span></p>' . $btnG($site . '/Account.dc.html', 'Choose a new password') . '<p style="margin:16px 0 0;color:#6B756F;font-size:13px">If you did not ask for this, you can ignore this email.</p>')];
    $res = []; foreach ($L as $x) { $e = null; $res[] = ['s' => $x[0], 'ok' => smtp_send($m, $to, $x[0], $x[1], $e), 'err' => (string) $e]; usleep(300000); }
    out(['ok' => true, 'res' => $res]);
  case 'mail_test':
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); }
    $m = mail_cfg($db); $to = (string) ($m['notify'] ?? '') ?: (string) ($m['user'] ?? ''); $e = null;
    $ok = smtp_send($m, $to, 'Test — Nectar of Armenia website', mail_tpl('It works ✓', '<p style="font-size:15px;margin:0">The website can now send emails from ' . mail_esc($m['user'] ?? '') . '.</p>'), $e); out(['ok' => $ok, 'to' => $to, 'err' => $ok ? '' : $e]);
  case 'pw_reset_req': // anyone: email a password-reset link (same answer whether or not the email exists)
    $b = body(); $em = strtolower(trim((string) ($b['em'] ?? ''))); $ip = substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 64); $fk = '__pwrr|' . $ip; $fr = kv_get($db, $fk); $fv = $fr ? (json_decode($fr['v'], true) ?: []) : [];
    $fv = array_values(array_filter((array) $fv, function ($t) { return $t > now_ms() - 3600000; })); if (count($fv) >= 6) { out(['ok' => false, 'err' => 'rate'], 429); } $fv[] = now_ms(); kv_put($db, $fk, json_encode($fv));
    $m = mail_cfg($db); if (empty($m['user'])) { out(['ok' => false, 'err' => 'nomail']); }
    $has = (bool) kv_get($db, '__cpw|' . $em); $A = json_decode((kv_get($db, 'noa-accounts') ?: ['v' => '{}'])['v'], true) ?: []; foreach ($A as $key => $x) { if (is_array($x) && strtolower((string) ($x['email'] ?? '')) === $em) { $has = true; } }
    if ($has && filter_var($em, FILTER_VALIDATE_EMAIL)) { $t = bin2hex(random_bytes(20)); kv_put($db, '__pwr|' . $t, json_encode(['em' => $em, 't' => now_ms()]));
      $host = ($https ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'nectarofarmenia.com'); $base = $host . rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/api/api.php')), '/'); $link = $base . '/Account.dc.html?reset=' . $t;
      smtp_send($m, $em, 'Reset your password — Nectar of Armenia', mail_tpl('Reset your password', '<p style="font-size:15px;margin:0 0 16px">Press the button to choose a new password. The link works for 1 hour.<br><span style="color:#6B756F">Սեղմեք կոճակը՝ նոր գաղտնաբառ ընտրելու համար։ Հղումը գործում է 1 ժամ։</span></p><p style="margin:0"><a href="' . mail_esc($link) . '" style="display:inline-block;background:#EBA93A;color:#133B30;text-decoration:none;font-weight:bold;padding:12px 22px;border-radius:999px">Choose a new password</a></p><p style="margin:16px 0 0;color:#6B756F;font-size:13px">If you did not ask for this, you can ignore this email.</p>')); }
    out(['ok' => true]);
  case 'pw_reset_do':
    $b = body(); $t = preg_replace('/[^a-f0-9]/', '', (string) ($b['t'] ?? '')); $pw = (string) ($b['pw'] ?? ''); if ($t === '' || strlen($pw) < 8 || strlen($pw) > 200) { out(['ok' => false, 'err' => 'bad']); }
    $r = kv_get($db, '__pwr|' . $t); $v = $r ? (json_decode($r['v'], true) ?: []) : []; if (!$v || now_ms() - (int) ($v['t'] ?? 0) > (!empty($v['inv']) ? 1209600000 : 3600000)) { out(['ok' => false, 'err' => 'expired']); }
    $em = (string) $v['em']; $k = '__cpw|' . $em; $old = kv_get($db, $k); $old = $old ? (json_decode($old['v'], true) ?: []) : []; $tok = (string) ($old['tok'] ?? ''); $acc = (array) ($old['acc'] ?? []);
    if ($tok === '') { $A = json_decode((kv_get($db, 'noa-accounts') ?: ['v' => '{}'])['v'], true) ?: []; foreach ($A as $key => $x) { if (is_array($x) && strtolower((string) ($x['email'] ?? '')) === $em) { if (!empty($x['tok'])) { $tok = (string) $x['tok']; } $acc[strtolower((string) $key)] = $x; } } }
    if ($tok === '') { $tok = bin2hex(random_bytes(16)); }
    kv_put($db, $k, json_encode(['h' => password_hash($pw, PASSWORD_DEFAULT), 'tok' => $tok, 'acc' => $acc, 't' => now_ms()], JSON_UNESCAPED_UNICODE)); kv_put($db, '__pwr|' . $t, json_encode(['used' => now_ms()]));
    if (!empty($v['inv'])) { $A = json_decode((kv_get($db, 'noa-accounts') ?: ['v' => '{}'])['v'], true) ?: []; $chg = false; foreach ($A as $key => $x) { if (is_array($x) && strtolower((string) ($x['email'] ?? '')) === $em && empty($x['joinedAt'])) { $A[$key]['joinedAt'] = gmdate('c'); $chg = true; } } if ($chg) { kv_put($db, 'noa-accounts', json_encode($A, JSON_UNESCAPED_UNICODE)); } }
    try { push_admin($db, (!empty($v['inv']) ? '🎉 ' : '🔑 ') . pn_who($db, $em), !empty($v['inv']) ? 'Ընդունեց հրավերը, ստեղծեց գաղտնաբառ և մուտք գործեց իր էջ' : 'Փոխեց գաղտնաբառը (մոռացել էր)', 'Admin.dc.html'); } catch (Throwable $e) {}
    out(['ok' => true, 'em' => $em, 'inv' => !empty($v['inv'])]);
  case 'cinvite': // admin: create (or update) a customer account from the owner's data and make a one-time invite link for the customer to take it over
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); }
    $r0 = cinvite_do($db, body(), $https); $c0 = (int) ($r0['_code'] ?? 200); unset($r0['_code']); out($r0, $c0);
  case 'pay_inv': // wholesale customer: pay an invoice balance by card; amount computed here from the stored invoice
    $sk = stripe_sk($db); if ($sk === '') { out(['ok' => false, 'err' => 'off']); }
    $b = body(); $me = cust_rec($db, $b['em'] ?? '', 'biz', $b['tok'] ?? ''); if (!$me) { $me = cust_rec($db, $b['em'] ?? '', 'retail', $b['tok'] ?? ''); } if (!$me) { out(['ok' => false, 'err' => 'auth'], 401); } mem_no_pay($me);
    $em = strtolower(trim((string) $b['em'])); $id = (string) ($b['id'] ?? ''); $rec = $me[1]; $w = substr($me[0], -4) === '|biz';
    $nm = $w ? ($rec['biz'] ?? '') : trim(($rec['first'] ?? '') . ' ' . ($rec['last'] ?? '')); $ck = preg_replace('/[^a-z0-9\x{0531}-\x{0587}]+/u', '', mb_strtolower($nm)) . '|' . ($w ? 'w' : 'r');
    $inv = json_decode((kv_get($db, 'noa-inv2') ?: ['v' => '{}'])['v'], true) ?: []; $v = null;
    foreach (($inv['list'] ?? []) as $x) { if (is_array($x) && (string) ($x['id'] ?? '') === $id && !in_array($x['st'] ?? '', ['draft', 'void', 'paid'], true) && (($x['ck'] ?? '') === $ck || strtolower($x['c']['e'] ?? '') === $em)) { $v = $x; } }
    if (!$v) { out(['ok' => false, 'err' => 'noinv']); }
    if (!empty($v['wsno'])) { $w0 = ws_inv_order($db, $id); if ($w0 && !empty($w0['o']['paid'])) { out(['ok' => false, 'err' => 'paid']); } if ($w0 && !empty($w0['o']['payProc'])) { out(['ok' => false, 'err' => 'proc']); } } // the order is already paid, or its Zelle / ACH is being confirmed: never charge the same goods twice
    $sub = 0; foreach (($v['lines'] ?? []) as $l) { $sub += (float) ($l['q'] ?? 0) * (float) ($l['pr'] ?? 0); } $base = max(0, $sub - (float) ($v['disc'] ?? 0)); $tot = $base + $base * (float) ($v['tax'] ?? 0) / 100 + (float) ($v['ship'] ?? 0);
    $bal = round(max(0, $tot - (float) (($v['paid'] ?? [])['amt'] ?? 0)), 2); if ($bal < 0.5) { out(['ok' => false, 'err' => 'zero']); }
    $no = (string) ($v['no'] ?? $id); $ach = ($b['m'] ?? '') === 'ach';
    /* card fee (Armen + legal 2026-12-15): Visa/Mastercard allow a surcharge only on CREDIT cards. The fee is never added here;
       the Payment Element path (pe) reads the card type in pay_ct and adds 3% only to credit cards, after showing it to the customer. */
    $fee = 0;
    if (!$ach && !empty($b['pe'])) { $hostp = ($https ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'nectarofarmenia.com');
      kv_put($db, '__pay|INV:' . $id, json_encode(['pe' => 1, 'amt' => $bal, 'fee' => 0, 't' => now_ms(), 'no' => $no, 'email' => $em, 'name' => $nm, 'lines' => [['Invoice #' . $no, 1, $bal]], 'site' => $hostp . rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/api/api.php')), '/') . '/PartnerAccount.dc.html#invoices'], JSON_UNESCAPED_UNICODE));
      out(['ok' => true, 'pe' => 1, 'ref' => 'INV:' . $id, 'amt' => $bal, 'feeCredit' => card_fee($bal), 'no' => $no, 'lines' => [['Invoice #' . $no, 1, $bal]]]); }
    $host = ($https ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'nectarofarmenia.com'); $base0 = $host . rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/api/api.php')), '/');
    $form = ['mode' => 'payment', 'client_reference_id' => 'INV:' . $id, 'metadata[invoice]' => $no, 'payment_intent_data[metadata][invoice]' => $no, 'line_items[0][price_data][currency]' => 'usd', 'line_items[0][price_data][product_data][name]' => 'Invoice #' . $no . ' — Nectar of Armenia Inc', 'line_items[0][price_data][unit_amount]' => (int) round($bal * 100), 'line_items[0][quantity]' => 1, 'payment_method_types[0]' => $ach ? 'us_bank_account' : 'card', 'submit_type' => 'pay', 'success_url' => $base0 . '/PartnerAccount.dc.html?invpaid={CHECKOUT_SESSION_ID}#invoices', 'cancel_url' => $base0 . '/PartnerAccount.dc.html#invoices'];
    if (!empty($b['embed'])) { unset($form['success_url'], $form['cancel_url']); $form['ui_mode'] = 'embedded'; $form['return_url'] = $base0 . '/PartnerAccount.dc.html?invpaid={CHECKOUT_SESSION_ID}#invoices'; }
    if ($fee > 0) { $form['line_items[1][price_data][currency]'] = 'usd'; $form['line_items[1][price_data][product_data][name]'] = 'Card processing fee (3%)'; $form['line_items[1][price_data][unit_amount]'] = (int) round($fee * 100); $form['line_items[1][quantity]'] = 1; }
    if (filter_var($em, FILTER_VALIDATE_EMAIL)) { $form['customer_email'] = $em; }
    $r = stripe_api($sk, 'POST', 'checkout/sessions', $form, $code); $j = json_decode((string) $r, true) ?: [];
    if ($code !== 200 || (empty($j['url']) && empty($j['client_secret']))) { out(['ok' => false, 'err' => 'stripe', 'msg' => $j['error']['message'] ?? '']); }
    kv_put($db, '__pay|INV:' . $id, json_encode(['sid' => $j['id'], 'amt' => $bal, 'fee' => $fee, 't' => now_ms(), 'no' => $no, 'email' => $em, 'name' => $nm, 'lines' => [['Invoice #' . $no, 1, $bal]] + ($fee > 0 ? [1 => ['Card processing fee (3%)', 1, $fee]] : []), 'site' => $base0 . '/PartnerAccount.dc.html#invoices'], JSON_UNESCAPED_UNICODE));
    out(['ok' => true, 'url' => $j['url'] ?? '', 'cs' => $j['client_secret'] ?? '', 'amt' => $bal, 'fee' => $fee, 'no' => $no]);
  case 'pay_wso': // wholesale customer: pay a new order before delivery (card +3% or ACH); amount computed here from our wholesale prices
    $sk = stripe_sk($db); if ($sk === '') { out(['ok' => false, 'err' => 'off']); }
    $b = body(); $me = cust_rec($db, $b['em'] ?? '', 'biz', $b['tok'] ?? ''); if (!$me) { out(['ok' => false, 'err' => 'auth'], 401); } mem_no_pay($me);
    $em = strtolower(trim((string) $b['em'])); $rec = $me[1];
    $nos = []; foreach ((array) ($b['nos'] ?? []) as $n0) { $n0 = preg_replace('/[^A-Za-z0-9-]/', '', (string) $n0); if ($n0 !== '' && count($nos) < 10) { $nos[] = $n0; } } if (!$nos) { out(['ok' => false, 'err' => 'no']); }
    $ids = ['gata', 'khash', 'khbroth', 'khset', 'khinkali', 'pelmeni', 'blinchik', 'kufta', 'kiev', 'chcut', 'beefcut']; $N = ['Gata', 'Khash', 'Khash Broth', 'Khash Set', 'Khinkali', 'Pelmeni', 'Blinchik', 'Mijukov Kufta', 'Chicken Kiev', 'Chicken Cutlets', 'Beef Cutlets'];
    $IDX = [0, 4, 5, 6, 7, 8, 9, 10]; $WP0 = [16.00, 22.00, 24.00, 25.00, 33.00, 18.00, 13.20, 15.00]; $WH0 = [1.50, 2.00, 0, 2.50, 3.15, 2.75, 1.90, 2.10]; $PK = []; $PC = [];
    foreach ($IDX as $k => $pi) { $PK[$pi] = $WP0[$k]; $PC[$pi] = $WH0[$k]; }
    $cv = json_decode((kv_get($db, 'noa-cost-v2') ?: ['v' => '{}'])['v'], true) ?: []; foreach (($cv['prod'] ?? []) as $pd) { $k = array_search((string) ($pd['id'] ?? ''), $ids, true); if ($k === false || !in_array($k, $IDX, true)) { continue; } $r = (array) ($pd['pr'] ?? []); if ((float) ($r[2] ?? 0) > 0) { $PK[$k] = (float) $r[2]; } $PC[$k] = (float) ($r[3] ?? 0) > 0 ? (float) $r[3] : 0; }
    $pcs = ($b['pack'] ?? '') === 'pcs'; $days = max(1, min(10, (int) ($b['days'] ?? count($nos)))); $sub = 0; $lines = [];
    foreach ((array) ($b['items'] ?? []) as $it) { $pi = (int) ($it[0] ?? -1); $q = (int) ($it[1] ?? 0); if (!in_array($pi, $IDX, true) || $q < 1 || $q > 5000) { continue; } $u = $pcs ? $PC[$pi] : $PK[$pi]; if ($u <= 0) { continue; } $sub += $u * $q * $days; $lines[] = [$N[$pi] . ($pcs ? ' · by the piece' : ' · pack') . ($days > 1 ? ' · ' . $days . ' deliveries' : ''), $q * $days, round($u * $q * $days, 2), $u, $pi]; }
    $sub = round($sub, 2); if ($sub < 0.5) { out(['ok' => false, 'err' => 'empty']); }
    $ach = ($b['m'] ?? '') === 'ach'; $fee = 0; /* card fee only on credit cards, decided in pay_ct (legal 2026-12-15) */ $ref = 'WSO:' . substr(implode(',', $nos), 0, 180);
    if (!$ach && !empty($b['pe'])) { $hostp = ($https ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'nectarofarmenia.com'); $l3 = array_map(function ($l) { return [$l[0], $l[1], $l[2]]; }, $lines);
      kv_put($db, '__pay|' . $ref, json_encode(['pe' => 1, 'amt' => $sub, 'fee' => 0, 'cfee' => 0, 't' => now_ms(), 'nos' => $nos, 'm' => 'Card', 'email' => $em, 'name' => (string) ($rec['biz'] ?? ''), 'phone' => (string) ($rec['phone'] ?? ''), 'lines' => $l3, 'site' => $hostp . rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/api/api.php')), '/') . '/PartnerAccount.dc.html'], JSON_UNESCAPED_UNICODE));
      out(['ok' => true, 'pe' => 1, 'ref' => $ref, 'amt' => $sub, 'feeCredit' => card_fee($sub), 'lines' => $l3]); }
    $host = ($https ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'nectarofarmenia.com'); $base0 = $host . rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/api/api.php')), '/');
    $form = ['mode' => 'payment', 'client_reference_id' => $ref, 'metadata[order]' => $ref, 'payment_intent_data[metadata][order]' => $ref, 'payment_method_types[0]' => $ach ? 'us_bank_account' : 'card', 'submit_type' => 'pay', 'success_url' => $base0 . '/PartnerAccount.dc.html?wspaid={CHECKOUT_SESSION_ID}', 'cancel_url' => $base0 . '/PartnerAccount.dc.html?wscancel=1'];
    $IMG = ['img/gata-pouch-v6.jpg', 'img/c8b0737505aa785eed93371b09c8e049.jpg', 'img/c8b0737505aa785eed93371b09c8e049.jpg', 'img/d3fbe1930c2f9c5d58eab675b2128cfd.png', 'img/65940d08dd8a527a15d113ecd1854f3a.webp', 'img/9eb33fd2c3ff435a1314ecd2f69f9245.webp', 'img/645bf576eb7a0134b08d93cb48d381e7.webp', 'img/a6aaa8aa5db20ba68bc42c3406095e44.webp', 'img/6a86ac441cd9dd29b3e3ba1a16934988.webp', 'img/0f5ce6e80b23a0e775ad415e85b7ef0d.webp', 'img/135d0cd80fa69f4a118392eea9b8bcd6.webp'];
    foreach ($lines as $i => $l) { $form["line_items[$i][price_data][currency]"] = 'usd'; $form["line_items[$i][price_data][product_data][name]"] = $l[0]; $form["line_items[$i][price_data][unit_amount]"] = (int) round($l[3] * 100); $form["line_items[$i][quantity]"] = (int) $l[1]; if ($https && !empty($IMG[$l[4]])) { $form["line_items[$i][price_data][product_data][images][0]"] = $base0 . '/' . $IMG[$l[4]]; } }
    if (!empty($b['embed'])) { unset($form['success_url'], $form['cancel_url']); $form['ui_mode'] = 'embedded'; $form['return_url'] = $base0 . '/PartnerAccount.dc.html?wspaid={CHECKOUT_SESSION_ID}'; }
    if ($fee > 0) { $i = count($lines); $form["line_items[$i][price_data][currency]"] = 'usd'; $form["line_items[$i][price_data][product_data][name]"] = 'Card processing fee (3%)'; $form["line_items[$i][price_data][unit_amount]"] = (int) round($fee * 100); $form["line_items[$i][quantity]"] = 1; $lines[] = ['Card processing fee (3%)', 1, $fee]; }
    if (filter_var($em, FILTER_VALIDATE_EMAIL)) { $form['customer_email'] = $em; }
    $r = stripe_api($sk, 'POST', 'checkout/sessions', $form, $code); $j = json_decode((string) $r, true) ?: [];
    if ($code !== 200 || (empty($j['url']) && empty($j['client_secret']))) { out(['ok' => false, 'err' => 'stripe', 'msg' => $j['error']['message'] ?? '']); }
    $lines = array_map(function ($l) { return [$l[0], $l[1], $l[2]]; }, $lines);
    kv_put($db, '__pay|' . $ref, json_encode(['sid' => $j['id'], 'amt' => $sub, 'fee' => 0, 'cfee' => $fee, 't' => now_ms(), 'nos' => $nos, 'm' => $ach ? 'ACH' : 'Card', 'email' => $em, 'name' => (string) ($rec['biz'] ?? ''), 'phone' => (string) ($rec['phone'] ?? ''), 'lines' => $lines, 'site' => $base0 . '/PartnerAccount.dc.html'], JSON_UNESCAPED_UNICODE));
    out(['ok' => true, 'url' => $j['url'] ?? '', 'cs' => $j['client_secret'] ?? '', 'amt' => $sub, 'fee' => $fee, 'lines' => $lines]);
  case 'zelle_sent': // wholesale customer says a Zelle transfer was sent: notify the owner to check the bank and confirm in admin
    $b = body(); $me = cust_rec($db, $b['em'] ?? '', 'biz', $b['tok'] ?? ''); if (!$me) { out(['ok' => false, 'err' => 'auth'], 401); } mem_no_pay($me);
    $rec = $me[1]; $nos = []; foreach ((array) ($b['nos'] ?? []) as $n0) { $n0 = preg_replace('/[^A-Za-z0-9-]/', '', (string) $n0); if ($n0 !== '' && count($nos) < 10) { $nos[] = $n0; } } if (!$nos) { out(['ok' => false]); }
    $amt = round(max(0, (float) ($b['amt'] ?? 0)), 2); $from = mb_substr(trim((string) ($b['from'] ?? '')), 0, 120); $biz = (string) ($rec['biz'] ?? $b['em']);
    // 2026-12-14: mark the orders on the server at once (the page's own sync runs every 5 s, so a store that closed the page right after «I sent Zelle» left the order looking unpaid for the admin and on its other devices)
    $wk = 'noa-ws-orders|' . strtolower(trim((string) $b['em'])); $W = json_decode((kv_get($db, $wk) ?: ['v' => '[]'])['v'], true) ?: []; $wc = 0;
    foreach ($W as $i => $o) { if (is_array($o) && in_array((string) ($o['no'] ?? ''), $nos, true) && empty($o['paid']) && empty($o['payProc']) && !in_array((string) ($o['ap'] ?? ''), ['cancelled', 'rejected'], true)) { $W[$i] = array_merge($o, ['pm' => 'Zelle', 'payProc' => true, 'payDue' => true, 'zelleAt' => gmdate('Y-m-d\TH:i:s\Z'), 'zelleFrom' => $from]); $wc++; } }
    if ($wc) { kv_put($db, $wk, json_encode($W, JSON_UNESCAPED_UNICODE)); }
    $kz = '__zelle|' . implode(',', $nos); if (!kv_get($db, $kz)) { kv_put($db, $kz, json_encode(['t' => now_ms(), 'em' => strtolower((string) $b['em']), 'amt' => $amt, 'from' => $from])); push_admin($db, '⚡ Zelle վճարում · $' . number_format($amt, 2) . ' · ստուգեք', $biz . ' · ' . implode(', ', $nos) . ($from !== '' ? ' · ուղարկող՝ ' . $from : '') . ' · հաստատեք ադմինում');
      $m = mail_cfg($db); $own = (string) ($m['notify'] ?? ($m['user'] ?? '')); if (!empty($m['user']) && filter_var($own, FILTER_VALIDATE_EMAIL)) { $e = null; smtp_send($m, $own, '⚡ Zelle to confirm $' . number_format($amt, 2) . ' — ' . $biz, mail_tpl('Zelle payment to confirm', '<p style="margin:0 0 12px;font-size:15px"><b>' . mail_esc($biz) . '</b> says it sent a Zelle payment.</p><p style="margin:0;font-size:15px">Orders: <b>' . mail_esc(implode(', ', $nos)) . '</b><br>Amount: <b>$' . number_format($amt, 2) . '</b><br>Sent from: <b>' . mail_esc($from !== '' ? $from : '—') . '</b></p><p style="margin:14px 0 0;color:#6B756F;font-size:13px">Check the bank, then press “✓ Payment received” in the admin page (Wholesale orders). Do not deliver before confirming.</p>'), $e); } }
    out(['ok' => true]);
  case 'pay_sync': // admin: confirm with Stripe any card payments whose customer never came back to the site
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); }
    $sk = stripe_sk($db); $L = json_decode((kv_get($db, '__paidweb') ?: ['v' => '{}'])['v'], true) ?: []; $n = 0;
    if ($sk !== '') { $s = $db->prepare("SELECT k, v FROM nofa_kv WHERE k LIKE '__pay|%'"); $s->execute(); foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $row) { $ref = substr($row['k'], 6); if (!empty($L[$ref])) { continue; } $pv = json_decode($row['v'], true) ?: []; if ((empty($pv['sid']) && empty($pv['pi'])) || now_ms() - (int) ($pv['t'] ?? 0) > 86400000 * 10) { continue; }
      if (empty($pv['sid'])) { $r = stripe_api($sk, 'GET', 'payment_intents/' . $pv['pi'], [], $code); $p1 = json_decode((string) $r, true) ?: []; $j = ['payment_status' => ($p1['status'] ?? '') === 'succeeded' ? 'paid' : 'unpaid', 'amount_total' => (int) ($p1['amount_received'] ?? 0), 'payment_intent' => $pv['pi']]; } else { $r = stripe_api($sk, 'GET', 'checkout/sessions/' . $pv['sid'], [], $code); $j = json_decode((string) $r, true) ?: []; } if ($code === 200 && ($j['payment_status'] ?? '') === 'paid') { $L[$ref] = ['amt' => ((int) ($j['amount_total'] ?? 0)) / 100, 'base' => isset($pv['amt']) ? (float) $pv['amt'] : null, 'fee' => (float) ($pv['fee'] ?? 0), 'pi' => (string) ($j['payment_intent'] ?? ''), 't' => now_ms()]; $n++; if (strpos($ref, 'INV:') === 0) { try { ws_inv_paid($db, substr($ref, 4), true, 'Card'); } catch (Throwable $e) {} } pay_mails($db, $ref, ((int) ($j['amount_total'] ?? 0)) / 100); } if ($n > 30) { break; } } }
    if ($n) { kv_put($db, '__paidweb', json_encode($L)); } out(['ok' => true, 'n' => $n, 'paid' => $L ?: new stdClass()]);
  case 'pay_list': // admin: orders confirmed paid by card
    if (!$isAdmin) { out(['ok' => false, 'err' => 'auth'], 401); }
    out(['ok' => true, 'paid' => json_decode((kv_get($db, '__paidweb') ?: ['v' => '{}'])['v'], true) ?: new stdClass()]);
  case 'pub': // anyone: public site settings (theme, stock, cities)
    // safety net: at most every 10 minutes a site visit re-checks the warehouse sent to Chef Apri (sends only if it changed)
    try { $ck = kv_get($db, '__apri_stock_chk'); if (!$ck || now_ms() - (int) $ck['t'] > 600000) { kv_put($db, '__apri_stock_chk', '1'); apri_stock_sync($db); } } catch (Throwable $e) {}
    // second safety net (2026-12-13): if no Chef Apri check ran for 5 minutes, a site visit runs one after the page has its answer
    try { $lw = (int) ((kv_get($db, '__apriw_t') ?: ['v' => '0'])['v']); if (time() - $lw > 300) { register_shutdown_function(function () use ($db) { if (function_exists('fastcgi_finish_request')) { fastcgi_finish_request(); } elseif (function_exists('litespeed_finish_request')) { litespeed_finish_request(); } try { apri_watch($db); } catch (Throwable $e) {} }); } } catch (Throwable $e) {}
    $res = []; foreach ($PUBLIC as $k) { $r = kv_get($db, $k); if ($r) { $res[$k] = $r['v']; } }
    // wholesale prices from the admin cost/price page (prices only, never costs or recipes)
    $cr = kv_get($db, 'noa-cost-v2'); if ($cr) { $cv = json_decode($cr['v'], true) ?: []; $wp = []; $all = [];
      foreach (($cv['prod'] ?? []) as $pd) { if (!is_array($pd) || !isset($pd['id'])) { continue; } $pr = $pd['pr'] ?? []; $wp[(string) $pd['id']] = [round((float) ($pr[2] ?? 0), 2), round((float) ($pr[3] ?? 0), 2), !empty($pd['noBulk'])]; $all[(string) $pd['id']] = [round((float) ($pr[0] ?? 0), 2), round((float) ($pr[1] ?? 0), 2), round((float) ($pr[2] ?? 0), 2), round((float) ($pr[3] ?? 0), 2)]; }
      if ($wp) { $res['noa-wsprices'] = json_encode($wp); $res['noa-prices'] = json_encode($all); } }
    if (isset($res['noa-paycfg'])) { $p = json_decode($res['noa-paycfg'], true) ?: []; $res['noa-paycfg'] = json_encode(['zelle' => $p['zelle'] ?? '', 'zphone' => $p['zphone'] ?? '', 'acctName' => $p['acctName'] ?? '', 'freeFrom' => $p['freeFrom'] ?? '', 'delFee' => $p['delFee'] ?? '', 'delFee2' => $p['delFee2'] ?? '', 'a11yPhone' => $p['a11yPhone'] ?? '', 'a11yEmail' => $p['a11yEmail'] ?? ''], JSON_UNESCAPED_UNICODE); }
    $res['noa-stripe-on'] = stripe_sk($db) !== '' ? '1' : '0';
    $pkr = kv_get($db, '__stripe_pk'); $res['noa-stripe-pk'] = $pkr ? (string) ((json_decode($pkr['v'], true) ?: [])['pk'] ?? '') : '';
    out(['ok' => true, 'kv' => $res]);
  case 'link_code': // customer: one-time code to link this account with another one (wholesale <-> personal)
  case 'link_use':
  case 'link_rm':
    $b = body(); $me = cust_rec($db, $b['em'] ?? '', $b['type'] ?? '', $b['tok'] ?? ''); if (!$me) { out(['ok' => false, 'err' => 'auth'], 401); } if (!empty($me[1]['mem'])) { out(['ok' => false, 'err' => 'auth'], 401); } // team members cannot link accounts
    $ip = substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 64); $fk = '__lkfail|' . $ip; $fr = kv_get($db, $fk); $fails = $fr ? json_decode($fr['v'], true) : ['n' => 0, 't' => now_ms()];
    if (now_ms() - ($fails['t'] ?? 0) > 3600000) { $fails = ['n' => 0, 't' => now_ms()]; }
    if ($a === 'link_code') {
      $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
      kv_put($db, '__lk|' . $code, json_encode(['key' => $me[0], 't' => now_ms()])); out(['ok' => true, 'code' => $code, 'ttl' => 15]);
    }
    $L = links_get($db);
    if ($a === 'link_rm') {
      $other = (string) ($b['other'] ?? ''); $L[$me[0]] = array_values(array_diff($L[$me[0]] ?? [], [$other])); $L[$other] = array_values(array_diff($L[$other] ?? [], [$me[0]]));
      kv_put($db, '__links', json_encode($L)); out(['ok' => true]);
    }
    if (($fails['n'] ?? 0) >= 12) { out(['ok' => false, 'err' => 'rate'], 429); }
    $code = preg_replace('/\D/', '', (string) ($b['code'] ?? '')); $cr = strlen($code) === 6 ? kv_get($db, '__lk|' . $code) : null; $c = $cr ? json_decode($cr['v'], true) : null;
    if (!$c || now_ms() - ($c['t'] ?? 0) > 900000) { $fails['n'] = ($fails['n'] ?? 0) + 1; kv_put($db, $fk, json_encode($fails)); out(['ok' => false, 'err' => 'bad_code']); }
    $db->prepare('DELETE FROM nofa_kv WHERE k = ?')->execute(['__lk|' . $code]);
    if ($c['key'] === $me[0]) { out(['ok' => false, 'err' => 'same']); }
    $A = json_decode((kv_get($db, 'noa-accounts') ?: ['v' => '{}'])['v'], true) ?: []; $orec = null;
    foreach ($A as $k2 => $r2) { if (is_array($r2) && strtolower((string) $k2) === $c['key']) { $orec = $r2; } }
    if (!$orec) { out(['ok' => false, 'err' => 'bad_code']); }
    $L[$me[0]] = array_values(array_unique(array_merge($L[$me[0]] ?? [], [$c['key']]))); $L[$c['key']] = array_values(array_unique(array_merge($L[$c['key']] ?? [], [$me[0]])));
    kv_put($db, '__links', json_encode($L)); out(['ok' => true, 'other' => $c['key'], 'account' => $orec]);
  case 'doc_link': // approved wholesale customer: short-lived links to business documents (files are not public)
    $b = body(); $em = strtolower((string) ($b['em'] ?? '')); $tok = (string) ($b['tok'] ?? '');
    if ($em === '' || strlen($tok) < 16) { out(['ok' => false, 'err' => 'auth'], 401); }
    $A = json_decode((kv_get($db, 'noa-accounts') ?: ['v' => '{}'])['v'], true) ?: []; $okB = false;
    foreach ($A as $key => $rec) { if (!is_array($rec) || strtolower($rec['email'] ?? '') !== $em || !isset($rec['tok']) || !hash_equals((string) $rec['tok'], $tok)) { continue; } $isBiz = substr((string) $key, -4) === '|biz' || ($rec['type'] ?? '') === 'biz'; if ($isBiz && in_array($rec['status'] ?? '', ['approved', 'active'], true)) { $okB = true; } }
    if (!$okB) { out(['ok' => true, 'docs' => []]); }
    $x = time() + 1800; $docs = [];
    foreach (nofa_docs() as $id => $d) { if (is_file($d['f'])) { $docs[$id] = ['url' => 'api/api.php?a=doc&id=' . $id . '&x=' . $x . '&s=' . hash_hmac('sha256', $id . '|' . $x, doc_secret($db)), 'no' => $d['no'], 'exp' => $d['exp']]; } }
    out(['ok' => true, 'docs' => $docs]);
  case 'doc': // signed link from doc_link (expires in 30 minutes)
    $id = (string) ($_GET['id'] ?? ''); $x = (int) ($_GET['x'] ?? 0); $sg = (string) ($_GET['s'] ?? ''); $D = nofa_docs();
    if (!isset($D[$id]) || $x < time() || !hash_equals(hash_hmac('sha256', $id . '|' . $x, doc_secret($db)), $sg) || !is_file($D[$id]['f'])) { out(['ok' => false, 'err' => 'expired'], 403); }
    header('Content-Type: application/pdf'); header('Content-Disposition: inline; filename="' . basename($D[$id]['f']) . '"'); header('Cache-Control: private, no-store'); header('X-Robots-Tag: noindex');
    readfile($D[$id]['f']); exit;
  case 'strep': // wholesale store: email sales reports on/off (+ its price list for the report), or send one now; verified by email + token
    $b = body(); $em = strtolower(trim((string) ($b['em'] ?? ''))); $cr = cust_rec($db, $em, 'biz', (string) ($b['tok'] ?? '')); if (!$cr) { out(['ok' => false, 'err' => 'auth'], 401); }
    $kk = '__strep|' . $em; $R = json_decode((kv_get($db, $kk) ?: ['v' => '{}'])['v'], true) ?: []; $ch = false;
    if (isset($b['on']) && is_array($b['on'])) { $R['on'] = ['m' => !empty($b['on']['m']), 'y' => !empty($b['on']['y'])]; $R['onAt'] = gmdate('c'); $ch = true; }
    if (array_key_exists('to', $b)) { $to = strtolower(trim((string) $b['to'])); if ($to !== '' && !filter_var($to, FILTER_VALIDATE_EMAIL)) { out(['ok' => false, 'err' => 'to'], 400); } $R['to'] = $to; $ch = true; }
    if (isset($b['cfg']) && is_array($b['cfg'])) { $c = $b['cfg']; $num = function ($a) { return array_map('floatval', array_slice((array) $a, 0, 60)); };
      $sp = []; foreach ((array) ($c['sp'] ?? []) as $k1 => $v1) { if (preg_match('/^\d{1,2}\|(pk|pc)$/', (string) $k1)) { $sp[$k1] = (float) $v1; } }
      $R['cfg'] = ['idx' => array_slice((array) ($c['idx'] ?? []), 0, 60), 'names' => array_map(function ($x) { return mb_substr((string) $x, 0, 80); }, array_slice((array) ($c['names'] ?? []), 0, 60)), 'sizes' => array_map(function ($x) { return mb_substr((string) $x, 0, 80); }, array_slice((array) ($c['sizes'] ?? []), 0, 60)), 'WP' => $num($c['WP'] ?? []), 'WB' => $num($c['WB'] ?? []), 'WBP' => $num($c['WBP'] ?? []), 'sp' => $sp, 'lang' => in_array($c['lang'] ?? '', ['hy', 'en', 'ru', 'es'], true) ? $c['lang'] : 'en', 't' => gmdate('c')]; $ch = true; }
    if ($ch) { kv_put($db, $kk, json_encode($R, JSON_UNESCAPED_UNICODE)); }
    $res = null; $snd = (string) ($b['send'] ?? '');
    if ($snd === 'm' || $snd === 'y') { $day = gmdate('Y-m-d'); $R['test'] = ($R['test']['d'] ?? '') === $day ? $R['test'] : ['d' => $day, 'n' => 0]; if ($R['test']['n'] >= 5) { out(['ok' => false, 'err' => 'limit']); }
      $now = new DateTime('now', new DateTimeZone('America/Los_Angeles'));
      if ($snd === 'm') { $pv = (clone $now)->modify('first day of last month'); $res = strep_send($db, $em, $R, 'm', (int) $pv->format('Y'), (int) $pv->format('n') - 1); }
      else { $res = strep_send($db, $em, $R, 'y', (int) $now->format('Y'), null, true); }
      $R['test']['n']++; kv_put($db, $kk, json_encode($R, JSON_UNESCAPED_UNICODE)); }
    $A0 = json_decode((kv_get($db, 'noa-accounts') ?: ['v' => '{}'])['v'], true) ?: []; $acc0 = $A0[$em . '|biz'] ?? [];
    out(['ok' => true, 'on' => $R['on'] ?? ['m' => false, 'y' => false], 'to' => (string) ($R['to'] ?? ''), 'def' => (string) (($acc0['invEmail'] ?? '') ?: $em), 'sent' => $res ? $res[0] : null, 'sentTo' => $res && $res[0] ? $res[1] : '', 'err' => $res && !$res[0] ? $res[1] : '']);
  case 'acct_upd': // customer: update own profile fields right away (name, store name, phone...), verified by email + token
    $b = body(); $em = strtolower(trim((string) ($b['em'] ?? ''))); $tok = (string) ($b['tok'] ?? ''); $ty = ($b['type'] ?? '') === 'biz' ? 'biz' : 'retail';
    if ($em === '' || strlen($tok) < 16) { out(['ok' => false, 'err' => 'auth'], 401); }
    $allow = $ty === 'biz' ? ['biz', 'bizType', 'opened', 'contact', 'role', 'phone', 'permit', 'ein', 'recv', 'freezer', 'web', 'dock', 'invEmail'] : ['first', 'last', 'phone', 'dob'];
    $f = is_array($b['f'] ?? null) ? $b['f'] : [];
    if (isset($f['invEmail'])) { $f['invEmail'] = strtolower(trim((string) $f['invEmail'])); if ($f['invEmail'] !== '' && !filter_var($f['invEmail'], FILTER_VALIDATE_EMAIL)) { out(['ok' => false, 'err' => 'inv_email'], 400); } }
    $A = json_decode((kv_get($db, 'noa-accounts') ?: ['v' => '{}'])['v'], true) ?: []; $hit = null;
    foreach ([$em . '|' . $ty, $em] as $k0) { if (isset($A[$k0]) && is_array($A[$k0]) && isset($A[$k0]['tok']) && hash_equals((string) $A[$k0]['tok'], $tok)) { $hit = $k0; break; } }
    if ($hit === null) { out(['ok' => false, 'err' => 'pending']); }
    if (array_key_exists('invEmail', $f) && $ty === 'biz' && (string) $f['invEmail'] !== (string) ($A[$hit]['invEmail'] ?? '')) { $A[$hit]['invEmailT'] = now_ms(); }
    foreach ($allow as $k1) { if (array_key_exists($k1, $f)) { $A[$hit][$k1] = mb_substr(trim((string) $f[$k1]), 0, 200); } }
    if ($ty === 'biz' && trim((string) ($A[$hit]['biz'] ?? '')) === '') { out(['ok' => false, 'err' => 'empty'], 400); }
    $A[$hit]['updatedAt'] = gmdate('c');
    kv_put($db, 'noa-accounts', json_encode($A, JSON_UNESCAPED_UNICODE));
    $ret = $A[$hit]; unset($ret['tok'], $ret['pwh'], $ret['pw']); out(['ok' => true, 'acct' => $ret]);
  case 'team_set': // store owner: save the team list (names, roles, order/pay switches); new people get an invite token, removed people lose their sign-in
    $b = body(); $em = strtolower(trim((string) ($b['em'] ?? ''))); $me = cust_rec($db, $em, 'biz', (string) ($b['tok'] ?? '')); if (!$me || !empty($me[1]['mem'])) { out(['ok' => false, 'err' => 'auth'], 401); }
    $old = []; foreach (team_raw($db, $em) as $m) { $old[strtolower((string) ($m['e'] ?? ''))] = $m; } $new = []; $seen = [];
    foreach (array_slice((array) ($b['team'] ?? []), 0, 25) as $x) { if (!is_array($x)) { continue; } $e = strtolower(trim((string) ($x[1] ?? ''))); if (!filter_var($e, FILTER_VALIDATE_EMAIL) || $e === $em || isset($seen[$e])) { continue; } $seen[$e] = 1;
      $r = in_array((int) ($x[2] ?? 3), [1, 2, 3], true) ? (int) $x[2] : 3; $pm = is_array($x[4] ?? null) ? $x[4] : null; $m = $old[$e] ?? ['e' => $e, 'st' => 'invited', 'it' => bin2hex(random_bytes(16)), 'at' => gmdate('c')];
      if (($m['st'] ?? '') === 'removed' || ($m['st'] ?? '') === 'declined') { $m['st'] = 'invited'; $m['it'] = bin2hex(random_bytes(16)); $m['at'] = gmdate('c'); unset($m['mailAt']); }
      $m['n'] = mb_substr(trim((string) ($x[0] ?? '')), 0, 60) ?: (string) ($m['n'] ?? explode('@', $e)[0]); $m['r'] = $r; if ($pm) { $m['o'] = !empty($pm['o']) || !empty($pm['p']); $m['p'] = !empty($pm['p']); } else { unset($m['o'], $m['p']); } $new[] = $m; }
    foreach ($old as $e => $m) { if (!isset($seen[$e]) && ($m['st'] ?? '') !== 'removed') { team_drop_login($db, $e); $m['st'] = 'removed'; $m['rmAt'] = gmdate('c'); unset($m['it']); $new[] = $m; } elseif (!isset($seen[$e])) { $new[] = $m; } }
    $sent = 0; foreach ($new as $i => $m) { if (($m['st'] ?? '') === 'invited' && empty($m['mailAt']) && $sent < 5) { try { if (team_mail($db, $em, $me[1], $m, ($b['lang'] ?? 'hy') !== 'en', $https)) { $new[$i]['mailAt'] = gmdate('c'); $sent++; } } catch (Throwable $e) {} } }
    team_save($db, $em, $new); out(['ok' => true, 'team' => team_client($db, $em, false), 'mailed' => $sent]);
  case 'team_join': // invited person: accept (own password) or decline the invite; the token in the link proves the invite
    $b = body(); $ow = strtolower(trim((string) ($b['oe'] ?? ''))); $e = strtolower(trim((string) ($b['e'] ?? ''))); $it = preg_replace('/[^a-f0-9]/', '', (string) ($b['it'] ?? ''));
    $ip = substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 64); $fk = '__tjfail|' . $ip; $fv = array_values(array_filter((array) (json_decode((kv_get($db, $fk) ?: ['v' => '[]'])['v'], true) ?: []), function ($t) { return $t > now_ms() - 3600000; })); if (count($fv) >= 20) { out(['ok' => false, 'err' => 'rate'], 429); }
    $L = team_raw($db, $ow); $ix = -1; foreach ($L as $i => $m) { if (strtolower((string) ($m['e'] ?? '')) === $e && strlen($it) === 32 && hash_equals((string) ($m['it'] ?? ''), $it)) { $ix = $i; } }
    if ($ix < 0) { $fv[] = now_ms(); kv_put($db, $fk, json_encode($fv)); sleep(1); out(['ok' => false, 'err' => 'invite']); }
    $m = $L[$ix]; if (($m['st'] ?? '') === 'removed') { out(['ok' => false, 'err' => 'invite']); }
    if (!empty($b['decline'])) { $L[$ix]['st'] = 'declined'; $L[$ix]['decAt'] = gmdate('c'); team_drop_login($db, $e); team_save($db, $ow, $L); try { push_admin($db, '👥 ' . pn_who($db, $ow), (($m['n'] ?? '') ?: $e) . '-ը մերժեց թիմի հրավերը', 'Admin.dc.html'); } catch (Throwable $e2) {} out(['ok' => true]); }
    $pw = (string) ($b['pw'] ?? ''); if (strlen($pw) < 8 || strlen($pw) > 200) { out(['ok' => false, 'err' => 'pw']); }
    if (kv_get($db, '__cpw|' . $e)) { out(['ok' => false, 'err' => 'own_account']); } // this email already has its own customer account
    team_drop_login($db, $e); $tk = bin2hex(random_bytes(16));
    kv_put($db, '__mpw|' . $e, json_encode(['owner' => $ow, 'h' => password_hash($pw, PASSWORD_DEFAULT), 'tok' => $tk])); kv_put($db, '__mtok|' . $tk, json_encode(['owner' => $ow, 'e' => $e]));
    $n = mb_substr(trim((string) ($b['n'] ?? '')), 0, 60); if ($n !== '') { $L[$ix]['n'] = $n; } $ph = mb_substr(trim((string) ($b['ph'] ?? '')), 0, 40); if ($ph !== '') { $L[$ix]['ph'] = $ph; }
    $L[$ix]['st'] = 'active'; $L[$ix]['joinedAt'] = gmdate('c'); unset($L[$ix]['it']); team_save($db, $ow, $L); /* the link works once */
    try { push_admin($db, '👥 ' . pn_who($db, $ow), (($L[$ix]['n'] ?? '') ?: $e) . '-ը միացավ խանութի թիմին', 'Admin.dc.html'); } catch (Throwable $e2) {}
    out(['ok' => true]);
  case 'my': // customer: own data, verified by email + token
    $b = body(); $em = strtolower((string) ($b['em'] ?? '')); $tok = (string) ($b['tok'] ?? '');
    if ($em === '' || (strlen($tok) < 16 && !($isAdmin && !empty($b['viewas'])))) { out(['ok' => false, 'err' => 'auth'], 401); }
    $A = json_decode((kv_get($db, 'noa-accounts') ?: ['v' => '{}'])['v'], true) ?: [];
    $va = $isAdmin && !empty($b['viewas']); // admin "see it as the customer" (read-only on the page): no customer token needed
    $mine = []; foreach ($A as $key => $rec) { if (is_array($rec) && strtolower($rec['email'] ?? '') === $em) { if (!$va && (!isset($rec['tok']) || !hash_equals((string) $rec['tok'], $tok))) { continue; } $mine[$key] = $rec; } }
    $isMem = false; if (!$mine && !$va) { $cr = cust_rec($db, $em, 'biz', $tok); if ($cr && !empty($cr[1]['mem'])) { $mine = [$cr[0] => $cr[1]]; $isMem = true; } }
    if (!$mine) { out(['ok' => true, 'pending' => true]); }
    try { foreach ($mine as $mk => $mr) { if (substr((string) $mk, -4) === '|biz' || ($mr['type'] ?? '') === 'biz') { ws_hist_import($db, $em, [$mr['importedFrom'] ?? '', $mr['biz'] ?? '']); } } } catch (Throwable $e) {} // older phone orders → order history
    $keys = []; foreach (['noa-ws-orders|' . $em, 'noa-chat|' . $em, 'noa-chat|retail:' . $em, 'noa-members|' . $em, 'noa-deposit|' . $em, 'noa-depsign|' . $em, 'noa-rewards|' . $em, 'noa-invites|' . $em] as $k) { $r = kv_get($db, $k); if ($r) { $keys[$k] = $r['v']; } }
    $cks = []; foreach ($mine as $key => $rec) { $w = (substr($key, -4) === '|biz'); $nm = $w ? ($rec['biz'] ?? '') : trim(($rec['first'] ?? '') . ' ' . ($rec['last'] ?? '')); $cks[] = preg_replace('/[^a-z0-9\x{0531}-\x{0587}]+/u', '', mb_strtolower($nm)) . '|' . ($w ? 'w' : 'r'); }
    $inv = json_decode((kv_get($db, 'noa-inv2') ?: ['v' => '{}'])['v'], true) ?: []; $list = [];
    foreach (($inv['list'] ?? []) as $v) { if (!is_array($v) || in_array($v['st'] ?? '', ['draft', 'void'], true)) { continue; } if (in_array($v['ck'] ?? '', $cks, true) || strtolower($v['c']['e'] ?? '') === $em) { $list[] = $v; } }
    $cost = json_decode((kv_get($db, 'noa-cost-v2') ?: ['v' => '{}'])['v'], true) ?: []; $cp = [];
    foreach (($cost['cprof'] ?? []) as $ck0 => $q0) { if (is_array($q0) && strtolower((string) ($q0['em'] ?? '')) === $em && substr((string) $ck0, -2) === '|w' && !in_array($ck0, $cks, true)) { $cks[] = $ck0; } }
    foreach ($cks as $ck) { if (isset($cost['cprof'][$ck]['dep0'])) { $q = $cost['cprof'][$ck]; $cp[$ck] = ['dep0' => $q['dep0'], 'dep0d' => (string) ($q['dep0d'] ?? ''), 'dep0n' => (string) ($q['dep0n'] ?? ''), 'dep0m' => (string) ($q['dep0m'] ?? 'at')]; } }
    $LK = $isMem ? [] : links_get($db); $lk = []; foreach (array_keys($mine) as $mk) { foreach (($LK[$mk] ?? []) as $ok2) { $lk[$mk][] = $ok2; foreach ($A as $k3 => $r3) { if (is_array($r3) && strtolower((string) $k3) === $ok2) { $mine[$k3] = $r3; } } } }
    $pay = null; foreach ($mine as $key => $rec) { $isBiz = substr((string) $key, -4) === '|biz' || ($rec['type'] ?? '') === 'biz'; if ($isBiz && in_array($rec['status'] ?? '', ['approved', 'active'], true)) { $pay = true; break; } } // bank details: approved wholesale partners only
    if ($pay) { $pc = json_decode((kv_get($db, 'noa-paycfg') ?: ['v' => '{}'])['v'], true) ?: []; $pay = []; foreach (['bank', 'acctName', 'routing', 'acct', 'wireRouting', 'bankAddr'] as $f) { if (trim((string) ($pc[$f] ?? '')) !== '') { $pay[$f] = (string) $pc[$f]; } } $pay = null; /* Armen 2026-12-29: bank details are never shown to anyone */ }
    $RF = json_decode((kv_get($db, 'noa-refs') ?: ['v' => '[]'])['v'], true) ?: []; $want = []; foreach ($RF as $rr) { if (is_array($rr) && strtolower((string) ($rr['ref'] ?? '')) === $em && !empty($rr['email'])) { $want[strtolower($rr['email'])] = 1; } }
    $refPaid = []; if ($want) { $PW = json_decode((kv_get($db, '__paidweb') ?: ['v' => '{}'])['v'], true) ?: []; foreach (array_keys($PW) as $pno) { $pr2 = json_decode((kv_get($db, '__pay|' . $pno) ?: ['v' => '{}'])['v'], true) ?: []; $pe = strtolower((string) ($pr2['email'] ?? '')); if ($pe !== '' && isset($want[$pe])) { $refPaid[$pe] = 1; } }
      $OR = json_decode((kv_get($db, 'noa-orders') ?: ['v' => '[]'])['v'], true) ?: []; foreach ($OR as $oo) { if (!is_array($oo)) { continue; } $oe = strtolower((string) ($oo['email'] ?? '')); $stt = (string) ($oo['status'] ?? ''); if ($oe !== '' && isset($want[$oe]) && (!empty($oo['paid']) || in_array($stt, ['paid', 'delivered', 'done', 'completed'], true))) { $refPaid[$oe] = 1; } } }
    $isBizMe = false; foreach (array_keys($mine) as $mk0) { if (substr((string) $mk0, -4) === '|biz') { $isBizMe = true; } }
    $depLim = (float) ($cost['depDef'] ?? 0) > 0 ? (float) $cost['depDef'] : 500; foreach ($cks as $ck) { if ((float) ($cost['cprof'][$ck]['depLim'] ?? 0) > 0) { $depLim = (float) $cost['cprof'][$ck]['depLim']; break; } } // deposit limit: this store's, else the general rule ($500)
    $ph = []; try { foreach ($mine as $mk => $mr) { if (substr((string) $mk, -7) === '|retail' || ($mr['type'] ?? '') === 'retail') { $ph = phone_orders_for($db, (string) ($mr['email'] ?? $em), (string) ($mr['phone'] ?? '')); break; } } } catch (Throwable $e) {}
    out(['ok' => true, 'ph' => $ph, 'depLim' => $isBizMe ? $depLim : null, 'refPaid' => array_keys($refPaid), 'accounts' => $mine, 'links' => $lk, 'keys' => $keys, 'inv' => $list, 'cprof' => $cp, 'pay' => $pay, 'team' => $isBizMe ? team_client($db, $em, $isMem) : [], 'member' => $isMem ? $mine[array_key_first($mine)]['mem'] : null]);
}
out(['ok' => false, 'err' => 'unknown'], 400);
