/* Nectar of Armenia: shows push notifications (admin devices + customers in the Android app / browsers) */
self.addEventListener("install", function () { self.skipWaiting(); });
self.addEventListener("activate", function (e) { e.waitUntil(self.clients.claim()); });
var ICON = "/img/icon-192-green.png";
function custLatest() {
  // customer notices waiting for this device (empty payload push; the text is fetched here)
  return self.registration.pushManager.getSubscription().then(function (s) {
    if (!s) { return []; }
    return fetch("/api/api.php?a=cpush_latest", { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ e: s.endpoint }), cache: "no-store" })
      .then(function (r) { return r.json(); }).then(function (j) { return (j && j.q) || []; });
  }).catch(function () { return []; });
}
function showCust(n) {
  var u = String(n.url || "").replace(/^\//, ""); if (!/^[A-Za-z0-9#?=&._\/-]*$/.test(u)) { u = ""; }
  return self.registration.showNotification(n.title || "Nectar of Armenia", { body: n.body || "", icon: ICON, badge: ICON, tag: "nofa-c-" + (n.t || Date.now()), timestamp: n.t || Date.now(), data: { url: "/" + u } });
}
function adminFlow() {
  return fetch("/api/api.php?a=push_latest", { credentials: "include", cache: "no-store" }).then(function (r) { return r.json(); }).catch(function () { return {}; }).then(function (j) {
    var show = function (n) { var tt = String(n.title || ""); var ic = /Chef Apri ագենտ/.test(tt) ? "/img/agent-apri-192.png" : (/Nectar ագենտ/.test(tt) ? "/img/agent-nectar-192.png" : ICON); return self.registration.showNotification(n.title || "Nectar of Armenia", { body: n.body || "", icon: ic, badge: ICON, tag: "nofa-" + (n.t || Date.now()), timestamp: n.t || Date.now(), data: { url: "/" + String(n.url || "Admin.dc.html").replace(/^\//, "") } }); };
    try { if (j && typeof j.badge === "number" && self.navigator.setAppBadge) { self.navigator.setAppBadge(j.badge); } } catch (x) {} // unread count on the app icon
    var Q = (j && j.q) || (j && j.n ? [j.n] : []); if (!Q.length) { return show(j && j.ok ? { title: "Nectar of Armenia", body: "Նոր ծանուցում ադմինում", url: "Admin.dc.html" } : { title: "Nectar of Armenia", body: "", url: "" }); }
    // show every notice not shown yet (several can arrive together), newest last
    return caches.open("nofa-sw").then(function (c) { return c.match("/__pushlast").then(function (r) { return r ? r.text() : "0"; }).then(function (lt) {
      var last = +lt || 0, nw = Q.filter(function (n) { return (n.t || 0) > last; }).slice(0, 4).reverse(); if (!nw.length) { nw = [Q[0]]; }
      return c.put("/__pushlast", new Response(String(Q[0].t || Date.now()))).then(function () { return Promise.all(nw.map(show)); });
    }); }).catch(function () { return show(Q[0]); });
  });
}
self.addEventListener("push", function (e) {
  e.waitUntil(custLatest().then(function (C) { if (C.length) { return Promise.all(C.slice().reverse().map(showCust)); } return adminFlow(); }));
});
self.addEventListener("notificationclick", function (e) {
  e.notification.close(); var url = (e.notification.data && e.notification.data.url) || "/";
  e.waitUntil(self.clients.matchAll({ type: "window", includeUncontrolled: true }).then(function (list) {
    var isAdmin = /Admin\.dc\.html/.test(url);
    for (var i = 0; i < list.length; i++) { var c = list[i]; if (isAdmin ? /Admin\.dc\.html/.test(c.url) : !/Admin\.dc\.html/.test(c.url)) { if (url !== "/" && c.navigate) { return c.navigate(url).then(function (w) { return (w || c).focus(); }).catch(function () { return c.focus(); }); } return c.focus(); } }
    return self.clients.openWindow(url);
  }));
});
