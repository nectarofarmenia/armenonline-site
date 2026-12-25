/* Nectar of Armenia - accessibility helper (WCAG 2.1 AA support).
   - sets <html lang> to the language actually shown (screen readers pick the right voice)
   - "skip to content" link, strong keyboard focus ring
   - ♿ button + item in the ☰ menu: larger text, high contrast, underline links, stop animations
   - "Accessibility" link in the footer (Legal.html#accessibility)
   Settings are kept only in this browser (localStorage "noa-a11y-prefs"). */
(function () {
  if (window.__nofaA11y) { return; } window.__nofaA11y = 1;
  var D = document, H = D.documentElement, KEY = "noa-a11y-prefs";
  /* per-site options (set window.NOFA_A11Y before this file): keepLang = the app sets <html lang> itself;
     stmt = link to the accessibility statement; footer = false to skip the footer link */
  var CFG = window.NOFA_A11Y || {}, STMT = CFG.stmt || "Legal.html#accessibility";
  var P = {}; try { P = JSON.parse(localStorage.getItem(KEY) || "{}") || {}; } catch (e) { P = {}; }
  function save() { try { localStorage.setItem(KEY, JSON.stringify(P)); } catch (e) {} }

  var T = {
    hy: { btn: "Հասանելիություն", title: "Հասանելիության կարգավորումներ", size: "Տառաչափ", hc: "Բարձր կոնտրաստ", ul: "Ընդգծել հղումները", still: "Կանգնեցնել անիմացիաները", reset: "Վերականգնել", close: "Փակել", skip: "Անցնել հիմնական բովանդակությանը", stmt: "Հասանելիության մասին", note: "Կարգավորումները պահվում են միայն այս սարքում։" },
    en: { btn: "Accessibility", title: "Accessibility settings", size: "Text size", hc: "High contrast", ul: "Underline links", still: "Stop animations", reset: "Reset", close: "Close", skip: "Skip to main content", stmt: "Accessibility statement", note: "Settings are saved on this device only." },
    ru: { btn: "Доступность", title: "Настройки доступности", size: "Размер текста", hc: "Высокий контраст", ul: "Подчеркнуть ссылки", still: "Остановить анимацию", reset: "Сбросить", close: "Закрыть", skip: "Перейти к основному содержанию", stmt: "Заявление о доступности", note: "Настройки сохраняются только на этом устройстве." },
    es: { btn: "Accesibilidad", title: "Ajustes de accesibilidad", size: "Tamaño del texto", hc: "Alto contraste", ul: "Subrayar enlaces", still: "Detener animaciones", reset: "Restablecer", close: "Cerrar", skip: "Saltar al contenido principal", stmt: "Declaración de accesibilidad", note: "Los ajustes se guardan solo en este dispositivo." }
  };

  /* ---- language actually on screen ---- */
  function stored() { var l = ""; try { l = (localStorage.getItem("noa-lang") || "").replace(/"/g, ""); } catch (e) {} return l; }
  function detect() {
    var s = "", els = D.querySelectorAll("h1,h2,nav a,button,p"), i;
    for (i = 0; i < els.length && s.length < 2500; i++) { if (els[i].offsetParent !== null && !els[i].closest("#nofa-a11y-panel")) { s += " " + (els[i].textContent || ""); } }
    var hy = (s.match(/[Ա-֏]/g) || []).length, ru = (s.match(/[Ѐ-ӿ]/g) || []).length, la = (s.match(/[A-Za-z]/g) || []).length;
    if (ru > 40 && ru > hy && ru > la * 0.5) { return "ru"; } /* 2026-12-19: Russian pages with some Armenian left on screen (names, ticker) were marked lang=hy */
    if (hy > 40 && hy > la * 0.5) { return "hy"; }
    if (ru > 40 && ru > la * 0.5) { return "ru"; }
    var st = stored(); if (st === "es" || st === "en") { return st; }
    return la > 40 ? (st || "en") : (st || "hy");
  }
  var LANG = stored() || "hy";
  function tt() { return T[LANG] || T.en; }
  function setLang() {
    if (CFG.keepLang) { var hl = (H.getAttribute("lang") || "hy").slice(0, 2); if (hl !== LANG) { LANG = hl; relabel(); } return; }
    var pn = D.querySelector("[data-pane]");
    if (pn) { var vis = D.querySelector("[data-pane]:not([hidden])"), l0 = vis ? vis.getAttribute("data-pane") : LANG; if (l0 !== LANG) { LANG = l0; relabel(); } return; }
    var l = detect(); if (l && l !== LANG) { LANG = l; relabel(); } if (l && H.getAttribute("lang") !== l) { H.setAttribute("lang", l); }
  }

  /* ---- styles ---- */
  var css = D.createElement("style"); css.id = "nofa-a11y-css";
  css.textContent = [
    ":focus-visible{outline:3px solid #D4A017 !important;outline-offset:2px !important;box-shadow:0 0 0 5px rgba(19,59,48,.55) !important}",
    ".nofa-skip{position:fixed;left:12px;top:-80px;z-index:2147483646;background:#133B30;color:#fff;padding:12px 18px;border-radius:10px;font:700 16px/1.2 system-ui,sans-serif;text-decoration:none;transition:top .15s}",
    ".nofa-skip:focus{top:calc(env(safe-area-inset-top,0px) + 10px)}",
    "#nofa-a11y-fab{position:fixed;left:0;top:58%;z-index:9500;width:40px;height:44px;border:none;border-radius:0 12px 12px 0;background:#133B30;color:#fff;font-size:22px;line-height:44px;padding:0;cursor:pointer;box-shadow:0 2px 10px rgba(0,0,0,.25);opacity:.88}",
    "#nofa-a11y-fab:hover{opacity:1}",
    "html.mob-open #nofa-a11y-fab,body:has(.nb-pan.open) #nofa-a11y-fab,body:has(.of-pn) #nofa-a11y-fab,body:has(.hMenu) #nofa-a11y-fab,body:has(#modal .overlay) #nofa-a11y-fab{display:none}",
    "@media print{#nofa-a11y-fab,#nofa-a11y-panel,.nofa-skip{display:none!important}}",
    "#nofa-a11y-panel{position:fixed;left:12px;top:50%;transform:translateY(-50%);z-index:2147483600;width:min(330px,calc(100vw - 24px));max-height:calc(100vh - 40px);overflow:auto;background:#fff;color:#1E2A24;border-radius:16px;box-shadow:0 12px 40px rgba(0,0,0,.35);padding:18px;font:500 16px/1.4 system-ui,'Noto Sans Armenian',sans-serif;}",
    "#nofa-a11y-panel h2{margin:0 0 12px;font-size:18px;font-weight:800;color:#133B30}",
    "#nofa-a11y-panel .r{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:8px 0;border-top:1px solid #E6E1D4}",
    "#nofa-a11y-panel button{font:inherit;cursor:pointer}",
    "#nofa-a11y-panel .sz button{min-width:44px;min-height:44px;border:1.5px solid #133B30;background:#fff;color:#133B30;border-radius:10px;font-weight:800;margin-left:4px}",
    "#nofa-a11y-panel .sz button[aria-pressed=true],#nofa-a11y-panel .tg[aria-pressed=true]{background:#133B30;color:#fff}",
    "#nofa-a11y-panel .tg{flex:none;min-height:44px;min-width:64px;border:1.5px solid #133B30;background:#fff;color:#133B30;border-radius:999px;font-weight:800}",
    "#nofa-a11y-panel .ft{display:flex;gap:8px;margin-top:12px;flex-wrap:wrap}",
    "#nofa-a11y-panel .ft button,#nofa-a11y-panel .ft a{flex:1 1 auto;min-height:44px;border-radius:10px;border:1.5px solid #133B30;background:#F7F3EA;color:#133B30;font-weight:700;text-align:center;text-decoration:underline;display:flex;align-items:center;justify-content:center;padding:0 10px}",
    "#nofa-a11y-panel small{display:block;margin-top:10px;color:#4B5550;font-size:13px}",
    "html.nofa-a-s1 body>*:not(#nofa-a11y-panel):not(#nofa-a11y-fab):not(.nofa-skip){zoom:1.15}html.nofa-a-s2 body>*:not(#nofa-a11y-panel):not(#nofa-a11y-fab):not(.nofa-skip){zoom:1.3}",
    "html.nofa-a-hc{filter:contrast(1.35)}",
    "html.nofa-a-ul a{text-decoration:underline !important;text-underline-offset:3px}",
    "html.nofa-a-still *,html.nofa-a-still *::before,html.nofa-a-still *::after{animation:none !important;transition:none !important;scroll-behavior:auto !important}",
    "html.nofa-a-still .nt-snow{display:none !important}",
    ".card3d-dark{background-color:#22604C}",
    ".nofa-a11y-fb{background:none;border:0;padding:4px 6px;min-height:24px;color:inherit;font:inherit;text-decoration:underline;cursor:pointer;opacity:.9}",
    ".mob-link.nofa-a11y-mi{background:none;border:none;color:inherit;font-family:inherit;cursor:pointer;text-align:center;width:100%;opacity:1 !important;animation:none !important;display:block}"
  ].join("\n");
  (D.head || H).appendChild(css);

  function apply() {
    H.classList.toggle("nofa-a-s1", P.s === 1); H.classList.toggle("nofa-a-s2", P.s === 2);
    H.classList.toggle("nofa-a-hc", !!P.hc); H.classList.toggle("nofa-a-ul", !!P.ul); H.classList.toggle("nofa-a-still", !!P.still);
  }
  apply();

  /* ---- panel ---- */
  var fab, panel, lastFocus;
  function lbl(el) { if (el.classList.contains("nb-i") || el.classList.contains("hmItem") ) { el.innerHTML = "<span aria-hidden=\"true\">♿</span><span>" + tt().btn + "</span>"; } else { el.textContent = "♿ " + tt().btn; } }
  /* 2026-12-19: the small footer links (Terms · Privacy · Returns · Wholesale terms) on the cart, checkout, account, store and wholesale pages were English in every language */
  var FK = { en: { terms: "Terms", privacy: "Privacy", returns: "Returns", wholesale: "Wholesale terms" }, hy: { terms: "Պայմաններ", privacy: "Գաղտնիություն", returns: "Վերադարձ", wholesale: "Մեծածախի պայմաններ" }, ru: { terms: "Условия", privacy: "Конфиденциальность", returns: "Возврат", wholesale: "Оптовые условия" }, es: { terms: "Términos", privacy: "Privacidad", returns: "Devoluciones", wholesale: "Condiciones mayoristas" } };
  function legalLinks() { if (!FK || !D.body) { return; } var a = D.querySelectorAll('footer a[href^="Legal.html#"]'); for (var i = 0; i < a.length; i++) { var e = a[i]; if (e.children.length || /nofa-a11y/.test(e.className)) { continue; } var k = (e.getAttribute("href") || "").split("#")[1] || "", tx = e.textContent.trim(); if (!FK.en[k]) { continue; } if (tx !== FK.en[k] && tx !== FK.hy[k] && tx !== FK.ru[k] && tx !== FK.es[k]) { continue; } var v = (FK[LANG] || FK.en)[k]; if (e.textContent !== v) { e.textContent = v; } } }
  function relabel() {
    legalLinks();
    if (fab) { fab.setAttribute("aria-label", tt().btn); fab.title = tt().btn; }
    var mi = D.querySelectorAll(".nofa-a11y-mi"); for (var i = 0; i < mi.length; i++) { lbl(mi[i]); }
    var fl = D.querySelectorAll(".nofa-a11y-fl"); for (var j = 0; j < fl.length; j++) { fl[j].textContent = tt().stmt; }
    var sk = D.querySelector(".nofa-skip"); if (sk) { sk.textContent = tt().skip; }
    if (panel) { render(); }
  }
  function render() {
    var t = tt(), s = P.s || 0;
    function tg(k, label) { return '<div class="r"><span id="nofa-a-l-' + k + '">' + label + '</span><button type="button" class="tg" data-k="' + k + '" aria-labelledby="nofa-a-l-' + k + '" aria-pressed="' + (!!P[k]) + '">' + (P[k] ? "ON" : "OFF") + "</button></div>"; }
    panel.innerHTML = '<h2 id="nofa-a11y-h">♿ ' + t.title + "</h2>" +
      '<div class="r"><span>' + t.size + '</span><span class="sz" role="group" aria-label="' + t.size + '">' +
      [0, 1, 2].map(function (n) { return '<button type="button" data-s="' + n + '" aria-pressed="' + (s === n) + '" style="font-size:' + (14 + n * 3) + 'px">A' + (n ? "+".repeat(n) : "") + "</button>"; }).join("") + "</span></div>" +
      tg("hc", t.hc) + tg("ul", t.ul) + tg("still", t.still) +
      '<div class="ft"><button type="button" data-x="reset">' + t.reset + '</button><a href="' + STMT + '">' + t.stmt + '</a><button type="button" data-x="close">' + t.close + "</button></div><small>" + t.note + "</small>";
  }
  function openP() {
    lastFocus = D.activeElement;
    if (!panel) {
      panel = D.createElement("div"); panel.id = "nofa-a11y-panel"; panel.setAttribute("role", "dialog"); panel.setAttribute("aria-modal", "false"); panel.setAttribute("aria-labelledby", "nofa-a11y-h");
      panel.addEventListener("click", function (e) {
        var b = e.target.closest("button"); if (!b) { return; }
        if (b.hasAttribute("data-s")) { P.s = +b.getAttribute("data-s"); }
        else if (b.hasAttribute("data-k")) { var k = b.getAttribute("data-k"); P[k] = !P[k]; }
        else if (b.getAttribute("data-x") === "reset") { P = {}; }
        else if (b.getAttribute("data-x") === "close") { closeP(); return; }
        save(); apply(); var f = b.getAttribute("data-s") != null ? '[data-s="' + b.getAttribute("data-s") + '"]' : b.getAttribute("data-k") ? '[data-k="' + b.getAttribute("data-k") + '"]' : '[data-x="reset"]';
        render(); var nb = panel.querySelector(f); if (nb) { nb.focus(); }
      });
      panel.addEventListener("keydown", function (e) { if (e.key === "Escape") { closeP(); } });
      panel.addEventListener("focusout", function (e) { var rt = e.relatedTarget; if (!panel.hidden && rt && !panel.contains(rt) && rt !== fab) { panel.hidden = true; if (fab) { fab.setAttribute("aria-expanded", "false"); } } });
      D.addEventListener("keydown", function (e) { if (e.key === "Escape" && panel && !panel.hidden && !panel.contains(D.activeElement)) { closeP(); } });
      D.body.appendChild(panel);
    }
    render(); panel.hidden = false; if (fab) { fab.setAttribute("aria-expanded", "true"); }
    var first = panel.querySelector("button"); if (first) { first.focus(); }
  }
  function closeP() { if (panel) { panel.hidden = true; } if (fab) { fab.setAttribute("aria-expanded", "false"); } if (lastFocus && lastFocus.focus && D.contains(lastFocus)) { lastFocus.focus(); } }
  D.addEventListener("click", function (e) {
    if (panel && !panel.hidden && !panel.contains(e.target) && !e.target.closest("#nofa-a11y-fab,.nofa-a11y-mi")) { closeP(); }
    var mi = e.target.closest(".nofa-a11y-mi"); if (mi) { e.preventDefault(); var inHm = mi.closest(".hMenu"); openP(); if (inHm) { var mb = D.getElementById("hMenuBtn"); if (mb) { setTimeout(function () { if (D.querySelector(".hMenu")) { mb.click(); } var f = panel && panel.querySelector("button"); if (f) { f.focus(); } }, 0); } } }
  }, true);

  /* ---- page fixes that need the DOM ---- */
  function skip() {
    if (D.querySelector(".nofa-skip")) { return; }
    var tgt = D.querySelector("main") || D.querySelector("h1"); if (!tgt) { return; }
    if (!tgt.id) { tgt.id = "nofa-main"; } if (!tgt.hasAttribute("tabindex")) { tgt.setAttribute("tabindex", "-1"); }
    var a = D.createElement("a"); a.className = "nofa-skip"; a.href = "#" + tgt.id; a.textContent = tt().skip;
    a.addEventListener("click", function (e) { e.preventDefault(); tgt.scrollIntoView(); tgt.focus({ preventScroll: true }); });
    D.body.insertBefore(a, D.body.firstChild);
  }
  function fixes() {
    legalLinks();
    /* menu item in the ☰ menu */
    var mp = D.querySelectorAll(".mob-panel"); for (var i = 0; i < mp.length; i++) {
      if (!mp[i].querySelector(".nofa-a11y-mi")) { var links = mp[i].querySelectorAll("a.mob-link"); var last = links[links.length - 1]; if (last) { var mi = D.createElement("button"); mi.type = "button"; mi.className = "mob-link nofa-a11y-mi"; mi.textContent = "♿ " + tt().btn; last.parentNode.insertBefore(mi, last.nextSibling); } }
    }
    /* item in the account menu (☰ on the store / personal account pages) */
    var nb = D.querySelectorAll(".nb-pan"); for (var q = 0; q < nb.length; q++) {
      if (!nb[q].querySelector(".nofa-a11y-mi")) { var bi = D.createElement("button"); bi.type = "button"; bi.className = "nb-i nofa-a11y-mi"; bi.setAttribute("role", "menuitem"); lbl(bi); nb[q].appendChild(bi); }
    }
    /* Chef Apri header menu (☰ → #hMenu) */
    var hm = D.querySelectorAll(".hMenu"); for (var u = 0; u < hm.length; u++) {
      if (!hm[u].querySelector(".nofa-a11y-mi")) { var hb = D.createElement("button"); hb.type = "button"; hb.className = "hmItem nofa-a11y-mi"; hb.setAttribute("role", "menuitem"); lbl(hb); var lab = hm[u].querySelector(".hmLab"); hm[u].insertBefore(hb, lab || null); }
    }
    /* footer: a ♿ button that opens the settings, next to the statement link */
    var fl = D.querySelectorAll(".nofa-a11y-fl"); for (var f2 = 0; f2 < fl.length; f2++) { var nx = fl[f2].nextElementSibling; if (!(nx && nx.classList.contains("nofa-a11y-fb"))) { var fbtn = D.createElement("button"); fbtn.type = "button"; fbtn.className = "nofa-a11y-mi nofa-a11y-fb"; lbl(fbtn); fl[f2].parentNode.insertBefore(fbtn, fl[f2].nextSibling); } }
    /* page with no ☰ menu and no footer (e.g. My invoices): a plain ♿ button at the very bottom of the page, not floating */
    if (CFG.fab === undefined) { var fbk = D.getElementById("nofa-a11y-bot"); var other = D.querySelector(".nofa-a11y-mi:not(#nofa-a11y-bot)");
      if (!other && !fbk) { var bw = D.createElement("div"); bw.id = "nofa-a11y-botw"; bw.style.cssText = "text-align:center;padding:18px 12px calc(env(safe-area-inset-bottom,0px) + 18px)"; var bb = D.createElement("button"); bb.type = "button"; bb.id = "nofa-a11y-bot"; bb.className = "nofa-a11y-mi nofa-a11y-fb"; lbl(bb); bw.appendChild(bb); D.body.appendChild(bw); }
      else if (other && fbk) { var w0 = D.getElementById("nofa-a11y-botw"); if (w0) { w0.remove(); } } }
    /* footer link next to Privacy */
    var pv = CFG.footer === false ? [] : D.querySelectorAll('footer a[href="Legal.html#privacy"], a[href="Legal.html#privacy"]'); for (var j = 0; j < pv.length; j++) {
      var a = pv[j]; if ((!a.closest("footer") && D.querySelector('footer a[href="Legal.html#privacy"]')) /* the footer has it: leave consent texts alone */ || a.closest(".nfc,#nofa-consent,[class*=consent],[class*=cookie],.mob-panel,#nofa-a11y-panel") || (a.nextElementSibling && (a.nextElementSibling.classList.contains("nofa-a11y-fl") || a.nextElementSibling.classList.contains("nofa-a11y-sep")))) { continue; }
      var c = a.cloneNode(false); c.href = STMT; c.className = (a.className ? a.className + " " : "") + "nofa-a11y-fl"; c.removeAttribute("data-dc-tpl"); c.textContent = tt().stmt; var sp = D.createElement("span"); sp.setAttribute("aria-hidden", "true"); sp.className = "nofa-a11y-sep"; sp.textContent = " · "; a.parentNode.insertBefore(sp, a.nextSibling); a.parentNode.insertBefore(c, sp.nextSibling);
    }
    /* scrollable areas must be reachable by keyboard (WCAG 2.1.1) */
    var sc = D.querySelectorAll('.of-bd,.fn-wrap,[style*="overflow-x: auto"],[style*="overflow-x:auto"],[style*="overflow: auto"],[style*="overflow:auto"],[style*="overflow-y: auto"],[style*="overflow-y:auto"]');
    for (var k = 0; k < sc.length; k++) { var el = sc[k]; if (el.hasAttribute("tabindex") || el.closest("#nofa-a11y-panel")) { continue; }
      if (el.scrollWidth > el.clientWidth + 2 || el.scrollHeight > el.clientHeight + 2) { if (!el.querySelector("a[href],button,input,select,textarea,[tabindex]")) { el.setAttribute("tabindex", "0"); if (!/^(OL|UL|TABLE)$/.test(el.tagName) && !el.getAttribute("role")) { el.setAttribute("role", "region"); } if (!el.getAttribute("aria-label")) { el.setAttribute("aria-label", (el.textContent || "").trim().slice(0, 40) || "Scroll"); } } } }
    /* safety net: a list box with no name gets one (WCAG 4.1.2) */
    var se = D.querySelectorAll("select:not([aria-label]):not([aria-labelledby]):not([title])"); for (var q2 = 0; q2 < se.length; q2++) {
      var sl = se[q2]; if (sl.closest("label") || (sl.id && D.querySelector('label[for="' + sl.id + '"]'))) { continue; } var o0 = sl.options && sl.options[0]; if (o0 && o0.text) { sl.setAttribute("aria-label", o0.text.trim().slice(0, 60)); } }
    /* contact on the accessibility statement */
    var pc = {}; try { pc = Object.assign(JSON.parse(localStorage.getItem("noa-paycfg") || "{}") || {}, JSON.parse(localStorage.getItem("noa-a11y-c") || "{}") || {}); } catch (e) {}
    var ph = D.querySelectorAll("[data-a11y-phone]"), em = D.querySelectorAll("[data-a11y-email]");
    for (var m = 0; m < ph.length; m++) { if (pc.a11yPhone) { ph[m].textContent = pc.a11yPhone; if (ph[m].tagName === "A") { ph[m].href = "tel:+1" + pc.a11yPhone.replace(/\D/g, "").replace(/^1(?=\d{10}$)/, ""); } } }
    for (var n = 0; n < em.length; n++) { if (pc.a11yEmail) { em[n].textContent = pc.a11yEmail; if (em[n].tagName === "A") { em[n].href = "mailto:" + pc.a11yEmail; } } }
  }
  function init() {
    setLang(); skip();
    fab = D.createElement("button"); fab.type = "button"; fab.id = "nofa-a11y-fab"; fab.textContent = "♿"; fab.setAttribute("aria-haspopup", "dialog"); fab.setAttribute("aria-expanded", "false");
    fab.addEventListener("click", function () { if (panel && !panel.hidden) { closeP(); } else { openP(); } });
    if (CFG.fab === true) { D.body.appendChild(fab); } /* no floating button (Armen): the settings open from the ☰ menu, the account side menu and the footer */
    relabel(); fixes();
    var to = 0; new MutationObserver(function () { if (to) { return; } to = setTimeout(function () { to = 0; fixes(); setLang(); }, 400); }).observe(D.body, { childList: true, subtree: true });
    D.addEventListener("click", function () { setTimeout(setLang, 350); });
    /* WCAG 2.2 · 2.4.11 Focus not obscured: when the keyboard moves focus under a sticky header or a floating button, scroll it into the middle */
    var kb = false; D.addEventListener("keydown", function (e) { var k = String(e.key || ""); if (k === "Tab" || k.indexOf("Arrow") === 0) { kb = true; } }, true); D.addEventListener("pointerdown", function () { kb = false; }, true);
    D.addEventListener("focusin", function (e) { var el = e.target; if (!kb || !el || !el.getBoundingClientRect || el === D.body) { return; } setTimeout(function () {
      var rc = el.getBoundingClientRect(); if (!rc.width || !rc.height) { return; } var pts = [[rc.left + rc.width / 2, rc.top + rc.height / 2], [rc.left + 3, rc.top + 3], [rc.right - 3, rc.bottom - 3]], hid = 0;
      for (var i = 0; i < pts.length; i++) { var x = pts[i][0], y = pts[i][1]; if (x < 0 || y < 0 || x > innerWidth || y > innerHeight) { continue; } var top = D.elementFromPoint(x, y); if (top && top !== el && !el.contains(top) && !top.contains(el)) { hid++; } }
      if (hid >= 2) { try { el.scrollIntoView({ block: "center", inline: "nearest" }); } catch (x2) {} } }, 30); }, true);
    if (D.querySelector("[data-a11y-phone]")) {
      try { fetch("api/api.php?a=pub", { cache: "no-store" }).then(function (r) { return r.json(); }).then(function (j) { var c = {}; try { c = JSON.parse((j && j.kv && j.kv["noa-paycfg"]) || "{}") || {}; } catch (e) {} if (c.a11yPhone || c.a11yEmail) { try { localStorage.setItem("noa-a11y-c", JSON.stringify({ a11yPhone: c.a11yPhone || "", a11yEmail: c.a11yEmail || "" })); } catch (e) {} fixes(); } }).catch(function () {}); } catch (e) {}
    }
  }
  if (D.readyState === "loading") { D.addEventListener("DOMContentLoaded", function () { setTimeout(init, 300); }); } else { setTimeout(init, 300); }
})();
