<?php
// Invoice PDF (same look as the invoice page: logo, INVOICE band, table, totals, Zelle, signature).
// Used by inv_mail_tick() in api.php to email new wholesale invoices as a PDF file.
// tFPDF + DejaVu Sans, so Armenian text works. This folder is closed to the web (.htaccess).
require_once __DIR__ . '/tfpdf/tfpdf.php';
require_once __DIR__ . '/tfpdf/font/unifont/ttfonts.php';

function inv_tots($v) {
  $sub = 0.0; foreach ((array) ($v['lines'] ?? []) as $l) { $sub += (float) ($l['q'] ?? 0) * (float) ($l['pr'] ?? 0); }
  $ds = (float) ($v['disc'] ?? 0); $base = max(0, $sub - $ds); $tx = $base * (float) ($v['tax'] ?? 0) / 100; $sh = (float) ($v['ship'] ?? 0); $tot = $base + $tx + $sh;
  $pd = ($v['st'] ?? '') === 'paid' ? $tot : (float) (($v['paid']['amt'] ?? 0)); return ['sub' => $sub, 'ds' => $ds, 'tx' => $tx, 'sh' => $sh, 'tot' => $tot, 'pd' => min($pd, $tot), 'bal' => max(0, $tot - $pd)];
}
function inv_due($v) { if (!empty($v['du'])) { return (string) $v['du']; } $d = (string) ($v['d'] ?? ''); if ($d === '') { return ''; } return date('Y-m-d', strtotime($d . ' +' . (int) ($v['terms'] ?? 0) . ' days')); }
function inv_fdate($s, $lg) { if (!$s) { return '—'; } $t = strtotime($s . ' 12:00:00'); if (!$t) { return (string) $s; } return $lg === 'hy' ? date('d.m.Y', $t) : date('M j, Y', $t); }
function inv_money($x) { return '$' . number_format((float) $x, 2); }

function inv_pdf($v, $pc = []) {
  $lg = ($v['lang'] ?? '') === 'hy' ? 'hy' : 'en'; $hy = $lg === 'hy';
  $X = $hy ? ['to' => 'Վճարող', 'ad' => 'Հասցե', 'no' => 'Հաշիվ №', 'dt' => 'Ամսաթիվ', 'due' => 'Վճարել մինչև', 'sl' => '№', 'it' => 'Անվանում', 'pr' => 'Գին', 'qt' => 'Քանակ', 'tt' => 'Գումար', 'sub' => 'Ենթագումար', 'ds' => 'Զեղչ', 'sh' => 'Առաքում', 'tx' => 'Հարկ', 'pd' => 'Վճարված', 'bal' => 'Մնացորդ', 'zl' => 'Zelle-ի համար', 'sig' => 'Ստորագրություն', 'thx' => 'Շնորհակալություն համագործակցության համար', 'paid' => 'ՎՃԱՐՎԱԾ', 'terms' => 'Պայման', 'pay' => 'Վճարում', 'inv' => 'ՀԱՇԻՎ', 'onr' => 'Ստանալիս', 'days' => ' օր', 'note' => 'Նշում', 'memo' => 'Վճարելիս նշեք հաշվի համարը։', 'pk' => ' տուփ', 'pcu' => ' հատ', 'packof' => 'տուփ՝ %s հատ']
       : ['to' => 'Invoice to', 'ad' => 'Address', 'no' => 'Invoice#', 'dt' => 'Date', 'due' => 'Due', 'sl' => 'SL.', 'it' => 'Item Description', 'pr' => 'Price', 'qt' => 'Qty.', 'tt' => 'Total', 'sub' => 'Subtotal', 'ds' => 'Discount', 'sh' => 'Delivery', 'tx' => 'Tax', 'pd' => 'Paid', 'bal' => 'Balance due', 'zl' => 'for Zelle', 'sig' => 'Authorized Sign', 'thx' => 'Thank you for your business', 'paid' => 'PAID', 'terms' => 'Terms', 'pay' => 'Payment', 'inv' => 'INVOICE', 'onr' => 'Due on receipt', 'days' => '', 'note' => 'Note', 'memo' => 'Please include the invoice number in the payment memo.', 'pk' => ' pk', 'pcu' => ' pc', 'packof' => 'pack of %s'];
  $T = inv_tots($v); $c = (array) ($v['c'] ?? []); $paid = ($v['st'] ?? '') === 'paid';
  $G = [29, 85, 69]; $GOLD = [235, 169, 58]; $INK = [35, 52, 44]; $MUT = [110, 120, 114]; $LINE = [230, 220, 196];
  $p = new tFPDF('P', 'mm', 'Letter'); $p->SetMargins(16, 14, 16); $p->SetAutoPageBreak(true, 16); $p->AddPage();
  $p->AddFont('DV', '', 'DejaVuSans.ttf', true); $p->AddFont('DV', 'B', 'DejaVuSans-Bold.ttf', true);
  $p->SetTitle(($hy ? 'Հաշիվ ' : 'Invoice ') . ($v['no'] ?? ''), true); $p->SetAuthor('Nectar of Armenia Inc', true);
  $W = 215.9 - 32; $L = 16;
  // logo + status
  $logo = __DIR__ . '/../../vendor/inv/logo-brand-green.jpg'; if (!is_file($logo)) { $logo = __DIR__ . '/../../vendor/inv/logo.png'; } if (is_file($logo)) { try { $p->Image($logo, $L, 10, 58); } catch (Throwable $e) {} } // official logo on the brand green (Armen 2026-12-20)
  if ($paid) { $p->SetDrawColor(46, 125, 80); $p->SetTextColor(46, 125, 80); $p->SetLineWidth(0.6); $p->SetFont('DV', 'B', 13); $s = $X['paid'] . (!empty($v['paid']['d']) ? ' · ' . inv_fdate($v['paid']['d'], $lg) : ''); $w = $p->GetStringWidth($s) + 10; $p->SetXY($L + $W - $w, 18); $p->Cell($w, 10, $s, 1, 0, 'C'); }
  // INVOICE band
  $y = 38; $p->SetFont('DV', 'B', 22); $p->SetTextColor(...$G); $t = $X['inv']; $tw = $p->GetStringWidth($t) + 12;
  $p->SetFillColor(...$GOLD); $p->Rect($L, $y + 5, ($W - $tw) / 2, 1.6, 'F'); $p->Rect($L + ($W + $tw) / 2, $y + 5, ($W - $tw) / 2, 1.6, 'F');
  $p->SetXY($L, $y); $p->Cell($W, 12, $t, 0, 1, 'C');
  // meta
  $y = 56; $p->SetTextColor(...$MUT); $p->SetFont('DV', '', 9);
  $row = function ($yy, $lab, $val, $right, $bold = false) use ($p, $L, $W, $INK, $MUT) {
    $x = $right ? $L + $W * 0.62 : $L; $w = $right ? $W * 0.38 : $W * 0.58;
    $p->SetXY($x, $yy); $p->SetFont('DV', '', 9); $p->SetTextColor(...$MUT); $lw = $p->GetStringWidth($lab) + 3; $p->Cell($lw, 6, $lab, 0, 0);
    $p->SetFont('DV', $bold ? 'B' : '', 10.5); $p->SetTextColor(...$INK); $p->Cell($w - $lw, 6, $val, 0, 0, $right ? 'R' : 'L');
  };
  $row($y, $X['to'] . ':', ($c['n'] ?? '—') . (!empty($c['p']) ? ' · ' . $c['p'] : ''), false, true);
  $row($y, $X['no'], (string) ($v['no'] ?? ''), true, true);
  $row($y + 7, $X['ad'] . ':', (string) ($c['a'] ?? ''), false);
  $row($y + 7, $X['dt'], inv_fdate($v['d'] ?? '', $lg), true);
  // table
  $y = 74; $cw = [14, $W - 14 - 30 - 28 - 32, 30, 28, 32];
  $p->SetXY($L, $y); $p->SetFillColor(238, 245, 240); $p->SetTextColor(...$G); $p->SetFont('DV', 'B', 9.5);
  foreach ([[$X['sl'], 'C'], [$X['it'], 'L'], [$X['pr'], 'R'], [$X['qt'], 'R'], [$X['tt'], 'R']] as $i => $hc) { $p->Cell($cw[$i], 9, ($hc[1] === 'L' ? ' ' : '') . $hc[0] . ($hc[1] === 'R' ? ' ' : ''), 0, 0, $hc[1], true); }
  $p->SetDrawColor(...$G); $p->SetLineWidth(0.5); $p->Line($L, $y + 9, $L + $W, $y + 9);
  $p->Ln(); $p->SetTextColor(...$INK); $p->SetDrawColor(...$LINE); $p->SetLineWidth(0.2);
  $rows = array_values(array_filter((array) ($v['lines'] ?? []), function ($l) { return !empty($l['desc']) || !empty($l['q']); }));
  foreach ($rows as $i => $l) {
    $u = $l['u'] ?? null; $q = (float) ($l['q'] ?? 0); $qs = rtrim(rtrim(number_format($q, 2, '.', ''), '0'), '.') . ($u === 0 ? $X['pk'] : ($u === 1 ? $X['pcu'] : (!empty($l['un']) ? ' ' . $l['un'] : '')));
    $desc = (string) ($l['desc'] ?? ''); $sub = ($u === 0 && !empty($l['pp'])) ? sprintf($X['packof'], $l['pp']) : '';
    $h = $sub !== '' ? 12 : 9; if ($p->GetY() + $h > 279 - 16) { $p->AddPage(); }
    $y0 = $p->GetY(); $p->SetFillColor($i % 2 ? 251 : 255, $i % 2 ? 248 : 255, $i % 2 ? 239 : 255);
    $p->SetFont('DV', '', 10); $p->Cell($cw[0], $h, ($i + 1) . '.', 'B', 0, 'C', true);
    $x1 = $p->GetX(); $p->Cell($cw[1], $h, '', 'B', 0, 'L', true);
    $p->Cell($cw[2], $h, inv_money($l['pr'] ?? 0) . ' ', 'B', 0, 'R', true); $p->Cell($cw[3], $h, $qs . ' ', 'B', 0, 'R', true);
    $p->SetFont('DV', 'B', 10); $p->Cell($cw[4], $h, inv_money($q * (float) ($l['pr'] ?? 0)) . ' ', 'B', 1, 'R', true);
    // description (shrink long names to fit)
    $p->SetFont('DV', '', 10); $fs = 10; while ($fs > 7.5 && $p->GetStringWidth($desc) > $cw[1] - 4) { $fs -= 0.5; $p->SetFontSize($fs); }
    if ($p->GetStringWidth($desc) > $cw[1] - 4) { while (mb_strlen($desc) > 3 && $p->GetStringWidth($desc . '…') > $cw[1] - 4) { $desc = mb_substr($desc, 0, -1); } $desc = rtrim($desc) . '…'; }
    $p->SetXY($x1 + 1.5, $y0 + ($sub !== '' ? 1.5 : 1.5)); $p->Cell($cw[1] - 3, 6, $desc, 0, 0, 'L');
    if ($sub !== '') { $p->SetFont('DV', '', 8); $p->SetTextColor(...$MUT); $p->SetXY($x1 + 1.5, $y0 + 6.5); $p->Cell($cw[1] - 3, 4.5, $sub, 0, 0, 'L'); $p->SetTextColor(...$INK); }
    $p->SetXY($L, $y0 + $h);
  }
  // totals (right) + contacts (left)
  $y = $p->GetY() + 6; if ($y > 200) { $p->AddPage(); $y = 20; }
  $zph = (string) ($pc['zphone'] ?? '515-588-5555'); $zph = str_replace(['(', ')', ' '], ['', '', '-'], $zph); $zph = str_replace('--', '-', $zph);
  $p->SetFont('DV', '', 9.5); $p->SetTextColor(...$INK); $cy = $y;
  foreach (['☎  515-588-5555', '⌂  nectarofarmenia.com', '✉  billing@nectarofarmenia.com', '$  ' . $zph . '  ' . $X['zl']] as $ln) { $p->SetXY($L, $cy); $p->Cell($W * 0.5, 6, $ln, 0, 0, 'L'); $cy += 6.5; }
  $tx = $L + $W * 0.54; $tw = $W * 0.46; $ty = $y;
  $tl = function ($lab, $val, $b = false) use ($p, $tx, $tw, &$ty, $INK) { $p->SetXY($tx, $ty); $p->SetFont('DV', $b ? 'B' : '', 10); $p->SetTextColor(...$INK); $p->Cell($tw * 0.55, 6.5, $lab, 0, 0, 'L'); $p->Cell($tw * 0.45, 6.5, $val, 0, 0, 'R'); $ty += 6.5; };
  if ($T['ds'] || $T['sh'] || $T['tx'] || ($T['pd'] && !$paid)) { $tl($X['sub'], inv_money($T['sub'])); if ($T['ds']) { $tl($X['ds'], '−' . inv_money($T['ds'])); } if ($T['sh']) { $tl($X['sh'], inv_money($T['sh'])); } if ($T['tx']) { $tl($X['tx'] . ' ' . (float) $v['tax'] . '%', inv_money($T['tx'])); } $ty += 1; }
  $p->SetFillColor(...$GOLD); $p->Rect($tx, $ty, $tw, 10, 'F'); $p->SetXY($tx + 3, $ty); $p->SetFont('DV', 'B', 12); $p->SetTextColor(35, 30, 10); $p->Cell($tw * 0.5, 10, $X['tt'] . ':', 0, 0, 'L'); $p->Cell($tw * 0.5 - 6, 10, inv_money($T['tot']), 0, 0, 'R'); $ty += 12;
  if ($T['pd'] && !$paid) { $tl($X['pd'], '−' . inv_money($T['pd'])); $tl($X['bal'], inv_money($T['bal']), true); }
  if (!$paid) { $tm = (int) ($v['terms'] ?? 0); $p->SetXY($tx, $ty + 1); $p->SetFont('DV', '', 9); $p->SetTextColor(...$MUT); $p->Cell($tw, 6, $X['terms'] . ': ' . ($tm ? ($hy ? $tm . $X['days'] : 'Net ' . $tm) : $X['onr']) . ' · ' . $X['due'] . ': ' . inv_fdate(inv_due($v), $lg), 0, 0, 'R'); $ty += 8; }
  $y = max($cy, $ty) + 6;
  // payment details
  if (!$paid) {
    $pay = 'Zelle — ' . ($pc['zelle'] ?? '+1 (515) 588-5555');
    if (!empty($pc['routing']) || !empty($pc['acct'])) { $pay .= ' · ACH — ' . (!empty($pc['bank']) ? $pc['bank'] . ', ' : '') . 'Routing ' . ($pc['routing'] ?? '') . (!empty($pc['acct']) ? ', Acct ' . $pc['acct'] : ''); }
    if (!empty($pc['wireRouting'])) { $pay .= ' · Wire — Routing ' . $pc['wireRouting']; }
    $pay .= ' · ' . ($pc['acctName'] ?? 'Nectar of Armenia Inc') . '. ' . $X['memo'];
    $p->SetXY($L, $y); $p->SetFillColor(251, 243, 225); $p->SetFont('DV', '', 9.5); $p->SetTextColor(...$INK); $p->MultiCell($W, 5.5, $X['pay'] . ': ' . $pay, 0, 'L', true); $y = $p->GetY() + 4;
  }
  if (!empty($v['note'])) { $p->SetXY($L, $y); $p->SetFont('DV', '', 9.5); $p->MultiCell($W, 5.5, $X['note'] . ': ' . $v['note'], 0, 'L'); $y = $p->GetY() + 4; }
  // signature + thanks
  if ($y > 240) { $p->AddPage(); $y = 30; }
  $y += 6; $p->SetDrawColor(...$GOLD); $p->SetLineWidth(0.4); $p->Line($L, $y + 8, $L + $W * 0.32, $y + 8); $p->Line($L + $W * 0.68, $y + 8, $L + $W, $y + 8);
  $p->SetXY($L + $W * 0.32, $y); $p->SetFont('DV', 'B', 16); $p->SetTextColor(...$G); $p->Cell($W * 0.36, 9, 'A.S.', 0, 2, 'C');
  $p->SetFont('DV', '', 8.5); $p->SetTextColor(...$MUT); $p->Cell($W * 0.36, 5, $X['sig'], 0, 0, 'C');
  $p->SetXY($L, $y + 18); $p->SetFont('DV', 'B', 11); $p->SetTextColor(...$G); $p->Cell($W, 7, $X['thx'], 0, 1, 'C');
  $p->SetFont('DV', '', 8.5); $p->SetTextColor(...$MUT); $p->Cell($W, 5, 'Nectar of Armenia Inc · 6222 San Fernando Rd, Glendale, CA 91201', 0, 1, 'C');
  return $p->Output('S');
}
