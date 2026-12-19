/* Side menu order (Armen 2026-12-18): admin and customers can move menu lines up and down.
   Works on any page whose menu is button.wa-nav in one container (Admin, PartnerAccount, MyAccount).
   The order is kept in this browser per page (localStorage nofa-navorder|<page>); CSS `order` is used, so the
   page's own re-renders never undo it. Keyboard and screen-reader friendly (dialog with ↑ / ↓ buttons). */
(function () {
  if (window.__nofaNavOrder) { return; } window.__nofaNavOrder = 1;
  var PAGE = (location.pathname.split("/").pop() || "index").replace(/\.html$/, "");
  var KEY = "nofa-navorder|" + PAGE;
  var EN = (function () { try { return (localStorage.getItem("noa-lang") || document.documentElement.lang || "hy").slice(0, 2) === "en"; } catch (e) { return false; } })();
  var T = EN ? { btn: "⇅ Arrange menu", h: "Arrange the menu", p: "Move lines up or down. Saved on this device.", up: "Up", dn: "Down", reset: "Reset", done: "Done" }
             : { btn: "⇅ Դասավորել մենյուն", h: "Մենյուի դասավորություն", p: "Տեղափոխեք տողերը վերև կամ ներքև։ Պահվում է այս սարքում։", up: "Վերև", dn: "Ներքև", reset: "Վերականգնել", done: "Պատրաստ է" };
  function keyOf(b) { return String(b.textContent || "").replace(/[\d·+$]+/g, " ").replace(/\s+/g, " ").trim(); }
  function load() { try { var a = JSON.parse(localStorage.getItem(KEY) || "[]"); return Array.isArray(a) ? a : []; } catch (e) { return []; } }
  function save(a) { try { localStorage.setItem(KEY, JSON.stringify(a)); } catch (e) {} }
  function items() { var L = [].slice.call(document.querySelectorAll("button.wa-nav")).filter(function (b) { return !b.closest("#nofa-no-dlg"); }); if (!L.length) { return null; } var box = L[0].parentElement; return { box: box, L: L.filter(function (b) { return b.parentElement === box; }) }; }
  function current(I) { var want = load(), keys = I.L.map(keyOf), out = []; want.forEach(function (k) { if (keys.indexOf(k) >= 0 && out.indexOf(k) < 0) { out.push(k); } }); keys.forEach(function (k) { if (out.indexOf(k) < 0) { out.push(k); } }); return out; }
  function apply() { var I = items(); if (!I) { return; } var want = load(); var kids = [].slice.call(I.box.children);
    if (!want.length) { kids.forEach(function (c) { if (c.style.order) { c.style.order = ""; } }); addBtn(I); return; }
    var ord = current(I), slots = []; kids.forEach(function (c, i) { if (I.L.indexOf(c) >= 0) { slots.push(i); } else { var v = String(i); if (c.style.order !== v) { c.style.order = v; } } });
    I.L.forEach(function (b) { var v = String(slots[ord.indexOf(keyOf(b))]); if (b.style.order !== v) { b.style.order = v; } });
    if (getComputedStyle(I.box).display.indexOf("flex") < 0) { I.box.style.display = "flex"; I.box.style.flexDirection = "column"; }
    addBtn(I); }
  function addBtn(I) { var b = document.getElementById("nofa-no-btn"); if (b && b.parentElement === I.box) { return; } if (b) { b.remove(); }
    b = document.createElement("button"); b.type = "button"; b.id = "nofa-no-btn"; b.textContent = T.btn; b.style.cssText = "order:99999;align-self:center;margin-top:6px;border:1px dashed rgba(246,195,90,.6);background:transparent;color:inherit;opacity:.85;border-radius:999px;padding:6px 12px;min-height:34px;font:600 12.5px inherit;font-family:inherit;cursor:pointer";
    b.addEventListener("click", open); I.box.appendChild(b); }
  function open() { var I = items(); if (!I) { return; } var prev = document.activeElement; var d = document.getElementById("nofa-no-dlg"); if (d) { d.remove(); }
    d = document.createElement("div"); d.id = "nofa-no-dlg"; d.setAttribute("role", "dialog"); d.setAttribute("aria-modal", "true"); d.setAttribute("aria-labelledby", "nofa-no-h");
    d.style.cssText = "position:fixed;inset:0;z-index:2147483000;background:rgba(10,30,24,.45);display:flex;align-items:center;justify-content:center;padding:16px";
    function draw() { var ord = current(items() || I); var icon = {}; (items() || I).L.forEach(function (b) { var s = b.querySelector("span"); icon[keyOf(b)] = s ? s.textContent : ""; });
      d.innerHTML = '<div style="background:#fff;color:#1E2A24;border-radius:20px;max-width:420px;width:100%;max-height:85vh;display:flex;flex-direction:column;box-shadow:0 20px 50px rgba(0,0,0,.3);font-family:Manrope,system-ui,sans-serif"><div style="padding:18px 18px 8px"><h2 id="nofa-no-h" style="margin:0;font-size:19px;color:#1D5545">' + T.h + '</h2><p style="margin:4px 0 0;color:#4A564F;font-size:13.5px">' + T.p + '</p></div><ol style="list-style:none;margin:0;padding:4px 12px;overflow:auto;flex:1 1 auto">' +
        ord.map(function (k, i) { var nm = k.replace(icon[k] || "", "").trim() || k; return '<li style="display:flex;align-items:center;gap:8px;padding:6px 6px;border-bottom:1px solid #EFE8D8"><span aria-hidden="true" style="width:24px;text-align:center">' + (icon[k] || "") + '</span><span style="flex:1;font-weight:700;font-size:14.5px">' + nm.replace(/[<>&]/g, "") + '</span><button type="button" data-mv="' + i + '|-1" aria-label="' + T.up + ': ' + nm.replace(/"/g, "") + '" ' + (i === 0 ? "disabled" : "") + ' style="width:40px;height:40px;border-radius:10px;border:1.5px solid #C9D6CE;background:#F4F8F5;color:#1D5545;font-size:18px;cursor:pointer">↑</button><button type="button" data-mv="' + i + '|1" aria-label="' + T.dn + ': ' + nm.replace(/"/g, "") + '" ' + (i === ord.length - 1 ? "disabled" : "") + ' style="width:40px;height:40px;border-radius:10px;border:1.5px solid #C9D6CE;background:#F4F8F5;color:#1D5545;font-size:18px;cursor:pointer">↓</button></li>'; }).join("") +
        '</ol><div style="display:flex;gap:8px;justify-content:flex-end;padding:12px 16px 16px"><button type="button" data-rs="1" style="min-height:44px;padding:0 16px;border-radius:999px;border:1.5px solid #C9D6CE;background:#fff;color:#1D5545;font:700 14px inherit;font-family:inherit;cursor:pointer">' + T.reset + '</button><button type="button" data-ok="1" style="min-height:44px;padding:0 20px;border-radius:999px;border:0;background:#1D5545;color:#fff;font:800 14px inherit;font-family:inherit;cursor:pointer">' + T.done + '</button></div></div>';
      d.querySelectorAll("[data-mv]").forEach(function (b) { b.addEventListener("click", function () { var p = b.dataset.mv.split("|"), i = +p[0], s = +p[1]; var o = current(items() || I); var j = i + s; if (j < 0 || j >= o.length) { return; } var x = o[i]; o[i] = o[j]; o[j] = x; save(o); apply(); draw(); var f = d.querySelector('[data-mv="' + j + "|" + s + '"]') || d.querySelector('[data-mv="' + j + "|" + (-s) + '"]'); if (f) { f.focus(); } }); });
      d.querySelector("[data-rs]").addEventListener("click", function () { save([]); apply(); draw(); });
      d.querySelector("[data-ok]").addEventListener("click", close); }
    function close() { d.remove(); document.removeEventListener("keydown", ky, true); try { prev && prev.focus && prev.focus(); } catch (e) {} }
    function ky(e) { if (e.key === "Escape") { e.preventDefault(); close(); } }
    d.addEventListener("click", function (e) { if (e.target === d) { close(); } }); document.addEventListener("keydown", ky, true);
    draw(); document.body.appendChild(d); var f0 = d.querySelector("[data-ok]"); if (f0) { f0.focus(); } }
  function tick() { try { apply(); } catch (e) {} }
  if (document.readyState === "loading") { document.addEventListener("DOMContentLoaded", tick); } else { tick(); }
  setInterval(tick, 1000);
})();
