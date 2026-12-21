/* Deposit (consignment) limit per store (Armen 2026-12-18): each store has its own limit, the general rule is $500.
   Kept in noa-cost-v2: depDef (general, default 500) and cprof[<store>|w].depLim (this store). An order marked as deposit
   (o.dep) counts toward the store's limit until it is paid, cancelled or rejected. Used by the admin and by the admin's
   "manage" view of a store page. Only the admin ever marks deposit. */
(function () {
  if (window.nofaDep) { return; }
  function J(k, d) { try { var v = JSON.parse(localStorage.getItem(k) || "null"); return v == null ? d : v; } catch (e) { return d; } }
  function nrm(x) { return String(x || "").toLowerCase().replace(/[^a-z0-9\u0531-\u0587]+/g, ""); }
  function money(v) { return "$" + (Math.round((+v || 0) * 100) / 100).toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
  function ckOf(em, biz) { var C = J("noa-cost-v2", {}), P = C.cprof || {}; em = String(em || "").toLowerCase(); if (biz && P[nrm(biz) + "|w"]) { return nrm(biz) + "|w"; }
    var hit = ""; Object.keys(P).forEach(function (k) { if (!hit && /\|w$/.test(k) && String((P[k] || {}).em || (P[k] || {}).email || "").toLowerCase() === em) { hit = k; } });
    if (!hit) { var A = J("noa-accounts", {}), a = A[em + "|biz"]; if (a && a.biz) { hit = nrm(a.biz) + "|w"; } } return hit || nrm(biz || em) + "|w"; }
  function def() { var C = J("noa-cost-v2", {}); var v = +C.depDef; return v > 0 ? v : 500; }
  function lim(em, biz) { var C = J("noa-cost-v2", {}), q = (C.cprof || {})[ckOf(em, biz)] || {}; return +q.depLim > 0 ? +q.depLim : def(); }
  function amtOf(o) { return +(o && (o.amt != null ? o.amt : o.total)) || 0; }
  function used(em, skipNo) { var L = J("noa-ws-orders|" + String(em || "").toLowerCase(), []); var t = 0; (Array.isArray(L) ? L : []).forEach(function (o) { if (o && o.dep && !o.paid && o.ap !== "cancelled" && o.ap !== "rejected" && o.no !== skipNo) { t += amtOf(o); } }); return Math.round(t * 100) / 100; }
  function saveCost(C) { var v = JSON.stringify(C); try { localStorage.setItem("noa-cost-v2", v); } catch (e) {} if (window.__nofaManage && window.__nofaPut) { window.__nofaPut([{ k: "noa-cost-v2", v: v }]); } }
  function setLim(em, biz, n) { var C = J("noa-cost-v2", {}); C.cprof = C.cprof || {}; var k = ckOf(em, biz); var q = C.cprof[k] || (C.cprof[k] = {}); q.depLim = Math.max(0, Math.round(+n || 0)); if (!q.em) { q.em = String(em || "").toLowerCase(); } saveCost(C); }
  function setDef(n) { var C = J("noa-cost-v2", {}); C.depDef = Math.max(0, Math.round(+n || 0)) || 500; saveCost(C); }
  function cfm(m) { return Promise.resolve(window.nofaConfirm ? window.nofaConfirm(m) : window.confirm(m)); }
  function ask(m, v) { return new Promise(function (res) { if (window.nofaDlg) { window.nofaDlg({ k: "i", m: m, v: v, cb: res }); } else { res(window.prompt(m, v)); } }); }
  /* asks, checks the limit (offers to raise it), resolves true when the order may be marked as deposit */
  function mark(em, biz, amt, no) { var L = lim(em, biz), U = used(em, no), R = Math.max(0, L - U);
    if (amt <= R + 0.005) { return cfm("Նշե՞լ " + (no || "պատվերը") + " (" + money(amt) + ") որպես դեպոզիտ։\nԴեպոզիտով արդեն՝ " + money(U) + " · սահման՝ " + money(L) + " · կմնա՝ " + money(R - amt) + "։\nԽանութից վճարում չի պահանջվի, ապրանքը կմնա որպես իր պարտքը։"); }
    var need = Math.ceil(U + amt);
    /* store page (admin's manage view): over the limit is allowed — the order goes to the admin as a deposit request, decided there (Armen 2026-12-20) */
    if (!/Admin\.dc\.html/.test(location.pathname)) { window.nofaDep.lastOver = Math.round((U + amt - L) * 100) / 100;
      return cfm("Պատվերը (" + money(amt) + ") գերազանցում է դեպոզիտի մնացած սահմանը (" + money(R) + " · սահման " + money(L) + ", արդեն դեպոզիտով " + money(U) + ")՝ " + money(U + amt - L) + "-ով։\nՈւղարկե՞լ որպես դեպոզիտի խնդրանք։ Թույլատրել թե ոչ՝ կորոշեք ադմինում։").then(function (y) { return y ? "over" : false; }); }
    return ask("Պատվերը (" + money(amt) + ") գերազանցում է դեպոզիտի մնացած սահմանը (" + money(R) + " · սահման " + money(L) + ", արդեն դեպոզիտով " + money(U) + ")։\nՆոր սահման այս խանութի համար, $ (պետք է առնվազն " + need + "):", String(need)).then(function (v) {
      if (v == null || v === false) { return false; } var n = Math.round(+String(v).replace(/[^0-9.]/g, "") || 0); if (n < need) { if (window.nofaAlert) { window.nofaAlert("⚠ Սահմանը պետք է լինի առնվազն $" + need + "։ Պատվերը չնշվեց որպես դեպոզիտ։"); } return false; }
      setLim(em, biz, n); return true; }); }
  window.nofaDep = { lim: lim, def: def, used: used, setLim: setLim, setDef: setDef, mark: mark, ckOf: ckOf, money: money };
})();
