/* Apple Maps (MapKit JS) with the small part of the Leaflet API our admin maps use:
   L.map / setView / fitBounds / setZoom / getZoom / invalidateSize / getContainer,
   L.circleMarker(...).addTo().bindTooltip().bindPopup(), L.layerGroup().clearLayers(),
   L.control(...) custom controls, L.DomUtil.create, L.DomEvent.disableClickPropagation.
   Tile layers, zoom/scale/layer controls are no-ops: Apple Maps has its own (zoom, map type, scale).
   Usage: nofaMKL(mapkit) returns an object to pass where the page expects L. */
(function () {
  window.nofaMKL = function (mk) {
    var R = 6378137, MPP0 = 156543.03392;
    function C(ll) { return new mk.Coordinate(ll[0], ll[1]); }
    function noop() { return { addTo: function () { return this; } }; }

    function Group() { this.items = []; this.map = null; }
    Group.prototype.addTo = function (m) { this.map = m; var s = this; this.items.forEach(function (a) { m._mk.addAnnotation(a._a); }); return this; };
    Group.prototype.clearLayers = function () { var m = this.map; this.items.forEach(function (a) { if (m) { m._mk.removeAnnotation(a._a); } }); this.items = []; return this; };
    Group.prototype._add = function (mark) { this.items.push(mark); if (this.map) { this.map._mk.addAnnotation(mark._a); } };

    function Dot(ll, o) {
      o = o || {}; var r = o.radius || 8, w = o.weight == null ? 2 : o.weight;
      var d = document.createElement("div");
      d.style.cssText = "width:" + 2 * r + "px;height:" + 2 * r + "px;border-radius:50%;box-sizing:border-box;cursor:pointer;" +
        "background:" + (o.fillColor || "#1D5545") + ";opacity:" + (o.fillOpacity == null ? 1 : Math.max(o.fillOpacity, .85)) + ";" +
        "border:" + w + "px solid " + (o.color || "#fff") + ";box-shadow:0 1px 3px rgba(0,0,0,.25)";
      if (o.icon) { d.innerHTML = o.icon; d.style.display = "grid"; d.style.placeItems = "center"; d.style.color = "#fff"; d.style.boxShadow = "0 2px 6px rgba(0,0,0,.35)"; }
      var self = this; this._pop = ""; this._tip = "";
      this._a = new mk.Annotation(C(ll), function () { return d; }, {
        anchorOffset: new DOMPoint(0, r), size: { width: 2 * r, height: 2 * r },
        displayPriority: o.icon ? 1000 : 500,
        calloutEnabled: true,
        callout: { calloutElementForAnnotation: function () { var c = document.createElement("div"); c.className = "mk-pop"; c.innerHTML = self._pop || self._tip; return c; } }
      });
      d.addEventListener("mouseenter", function () { if (self._tip && matchMedia("(hover:hover)").matches) { self._a.selected = true; } });
    }
    Dot.prototype.addTo = function (t) { if (t instanceof Group) { t._add(this); } else if (t && t._mk) { t._mk.addAnnotation(this._a); } return this; };
    Dot.prototype.bindPopup = function (h) { this._pop = h; return this; };
    Dot.prototype.bindTooltip = function (h) { this._tip = h; return this; };

    function Map(id, o) {
      var el = typeof id === "string" ? document.getElementById(id) : id;
      this._el = el;
      this._mk = new mk.Map(el, {
        showsZoomControl: true, showsMapTypeControl: true, showsCompass: mk.FeatureVisibility.Adaptive,
        showsScale: mk.FeatureVisibility.Adaptive, isRotationEnabled: false, colorScheme: mk.Map.ColorSchemes.Light
      });
      if (!document.getElementById("mk-css")) {
        var s = document.createElement("style"); s.id = "mk-css";
        s.textContent = ".mk-pop{background:#fff;border-radius:12px;padding:12px 14px;box-shadow:0 6px 20px rgba(0,0,0,.18);max-width:300px;font-size:13px;line-height:1.5;color:#1E2A24}" +
          ".mk-ctl{position:absolute;z-index:5;display:flex;flex-direction:column;gap:6px}.mk-ctl.topright{top:100px;right:10px}.mk-ctl.topleft{top:10px;left:10px}" +
          ".mk-bar{position:absolute;z-index:6;top:10px;left:10px;display:flex;gap:8px;flex-wrap:wrap}" +
          ".mk-bar button{display:inline-flex;align-items:center;gap:6px;min-height:40px;padding:0 12px;border:1px solid rgba(0,0,0,.08);border-radius:10px;background:#fff;color:#1D5545;font:600 13px Manrope,'Noto Sans Armenian',system-ui,sans-serif;cursor:pointer;box-shadow:0 1px 4px rgba(0,0,0,.15)}" +
          ".mk-bar button[hidden]{display:none}.mk-bar button[aria-pressed=true]{background:#1D5545;color:#fff}.mk-bar button:focus-visible{outline:3px solid #1D5545;outline-offset:2px}" +
          ":fullscreen{width:100vw!important;height:100vh!important;border-radius:0!important;margin:0!important}.mk-fake-fs{position:fixed!important;inset:0!important;z-index:9999!important;width:100vw!important;height:100vh!important;border-radius:0!important;margin:0!important}" +
          ".mk-ctl a{display:block;width:36px;height:36px;line-height:36px;text-align:center;background:#fff;border-radius:8px;box-shadow:0 1px 4px rgba(0,0,0,.2);color:#1E2A24;text-decoration:none}";
        document.head.appendChild(s);
      }
      if (getComputedStyle(el).position === "static") { el.style.position = "relative"; }
      // Calm zoom (Armen 2026-12-19: zoom was too sensitive). Plain scroll over the map scrolls the page;
      // pinch or ⌘/Ctrl + scroll zooms slowly around the pointer; the + / − buttons still work.
      var self = this;
      window.addEventListener("wheel", function (e) {
        if (!el.contains(e.target)) { return; }
        e.stopPropagation();
        var lock = self._locked();
        if (!(e.ctrlKey || e.metaKey) && lock) { // page held still: two-finger swipe moves the map in every direction
          e.preventDefault(); var q = self._mk.region, k1 = e.deltaMode === 1 ? 16 : 1;
          self._mk.region = new mk.CoordinateRegion(new mk.Coordinate(Math.max(-85, Math.min(85, q.center.latitude - e.deltaY * k1 * q.span.latitudeDelta / (el.clientHeight || 500))), q.center.longitude + e.deltaX * k1 * q.span.longitudeDelta / (el.clientWidth || 800)), q.span); return; }
        if (!(e.ctrlKey || e.metaKey)) {
          // sideways swipe moves the map left / right (Armen 2026-12-19); up / down scrolls the page
          if (Math.abs(e.deltaX) > Math.abs(e.deltaY)) { e.preventDefault(); var g = self._mk.region, k0 = e.deltaMode === 1 ? 16 : 1;
            self._mk.region = new mk.CoordinateRegion(new mk.Coordinate(g.center.latitude, g.center.longitude + e.deltaX * k0 * g.span.longitudeDelta / (el.clientWidth || 800)), g.span); return; }
          if (typeof window.nofaWheelOut === "function") { window.nofaWheelOut(e); } return; }
        e.preventDefault();
        var dy = e.deltaY * (e.deltaMode === 1 ? 16 : (e.deltaMode === 2 ? 400 : 1)); dy = Math.max(-40, Math.min(40, dy));
        var f = Math.exp(dy * (e.ctrlKey && !e.metaKey ? 0.012 : 0.004)), r = self._mk.region, c = r.center, p = c;
        try { p = self._mk.convertPointOnPageToCoordinate(new DOMPoint(e.pageX, e.pageY)); } catch (x) { p = c; }
        var la = r.span.latitudeDelta * f, lo = r.span.longitudeDelta * f;
        if (la < 0.002 || la > 60) { return; }
        var nc = new mk.Coordinate(p.latitude + (c.latitude - p.latitude) * f, p.longitude + (c.longitude - p.longitude) * f);
        self._mk.region = new mk.CoordinateRegion(nc, new mk.CoordinateSpan(la, lo));
      }, { passive: false, capture: true });
      this._bar();
    }
    // Two buttons (Armen 2026-12-19): full screen, and «hold the page still» so swiping moves only the map
    Map.prototype._locked = function () { return !!(document.fullscreenElement || document.webkitFullscreenElement) || document.documentElement.classList.contains("mk-lock"); };
    Map.prototype._bar = function () {
      var el = this._el, box = document.createElement("div"); box.className = "mk-bar";
      var ico = { fs: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M8 3H5a2 2 0 0 0-2 2v3M16 3h3a2 2 0 0 1 2 2v3M8 21H5a2 2 0 0 1-2-2v-3M16 21h3a2 2 0 0 0 2-2v-3"/></svg>',
        ex: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M8 3v3a2 2 0 0 1-2 2H3M21 8h-3a2 2 0 0 1-2-2V3M3 16h3a2 2 0 0 1 2 2v3M16 21v-3a2 2 0 0 1 2-2h3"/></svg>',
        lk: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>',
        ul: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 7.5-2"/></svg>' };
      box.innerHTML = '<button type="button" data-mk="fs"></button><button type="button" data-mk="lk"></button>';
      var bf = box.children[0], bl = box.children[1];
      function isFs() { return !!(document.fullscreenElement || document.webkitFullscreenElement); }
      function paint() { var f = isFs(), l = document.documentElement.classList.contains("mk-lock");
        bf.innerHTML = (f ? ico.ex : ico.fs) + "<span>" + (f ? "Փոքրացնել" : "Ամբողջ էկրան") + "</span>"; bf.setAttribute("aria-pressed", String(f));
        bl.innerHTML = (l ? ico.lk : ico.ul) + "<span>" + (l ? "Էջը կանգնած է" : "Կանգնեցնել էջը") + "</span>"; bl.setAttribute("aria-pressed", String(l)); bl.hidden = f;
        bl.title = l ? "Մատներով սահեցնելիս շարժվում է միայն քարտեզը։ Սեղմեք՝ էջը նորից սքրոլ անելու համար" : "Սեղմեք, որ մատներով սահեցնելիս շարժվի միայն քարտեզը, ոչ թե էջը"; }
      try { if (localStorage.getItem("noa-map-lock") === "1") { document.documentElement.classList.add("mk-lock"); } } catch (x) {}
      bf.onclick = function () { if (isFs()) { (document.exitFullscreen || document.webkitExitFullscreen).call(document); return; }
        var r = el.requestFullscreen || el.webkitRequestFullscreen; if (r) { try { var pr = r.call(el); if (pr && pr.catch) { pr.catch(function () { el.classList.toggle("mk-fake-fs"); paint(); }); } } catch (x) { el.classList.toggle("mk-fake-fs"); } } else { el.classList.toggle("mk-fake-fs"); } };
      bl.onclick = function () { var on = document.documentElement.classList.toggle("mk-lock"); try { localStorage.setItem("noa-map-lock", on ? "1" : "0"); } catch (x) {} paint(); };
      document.addEventListener("fullscreenchange", paint); document.addEventListener("webkitfullscreenchange", paint);
      document.addEventListener("keydown", function (e) { if (e.key === "Escape" && el.classList.contains("mk-fake-fs")) { el.classList.remove("mk-fake-fs"); paint(); } });
      paint(); el.appendChild(box);
    };
    Map.prototype._h = function () { return this._el.clientHeight || 500; };
    Map.prototype._w = function () { return this._el.clientWidth || 800; };
    Map.prototype.setView = function (ll, z) {
      var mpp = MPP0 * Math.cos(ll[0] * Math.PI / 180) / Math.pow(2, z);
      var dLa = mpp * this._h() / 111320, dLo = mpp * this._w() / (111320 * Math.cos(ll[0] * Math.PI / 180));
      this._mk.region = new mk.CoordinateRegion(C(ll), new mk.CoordinateSpan(dLa, dLo)); return this;
    };
    Map.prototype.getZoom = function () {
      var r = this._mk.region, la = r.center.latitude;
      return Math.log2(MPP0 * Math.cos(la * Math.PI / 180) * this._h() / (r.span.latitudeDelta * 111320));
    };
    Map.prototype.setZoom = function (z) { var c = this._mk.region.center; return this.setView([c.latitude, c.longitude], z); };
    Map.prototype.fitBounds = function (pts, o) {
      o = o || {}; if (!pts || !pts.length) { return this; }
      var a = 90, b = -90, c = 180, d = -180; pts.forEach(function (p) { a = Math.min(a, p[0]); b = Math.max(b, p[0]); c = Math.min(c, p[1]); d = Math.max(d, p[1]); });
      var pad = 1.25, la = (a + b) / 2, lo = (c + d) / 2;
      this._mk.region = new mk.CoordinateRegion(new mk.Coordinate(la, lo), new mk.CoordinateSpan(Math.max((b - a) * pad, .01), Math.max((d - c) * pad, .01)));
      if (o.maxZoom != null && this.getZoom() > o.maxZoom) { this.setZoom(o.maxZoom); }
      return this;
    };
    Map.prototype.invalidateSize = function () { return this; };
    Map.prototype.getContainer = function () { return this._el; };
    Map.prototype.addLayer = function (g) { if (g && g.addTo) { g.addTo(this); } return this; };

    var L = {
      __mk: true,
      map: function (id, o) { return new Map(id, o); },
      tileLayer: noop,
      layerGroup: function () { return new Group(); },
      circleMarker: function (ll, o) { return new Dot(ll, o); },
      control: Object.assign(function (o) {
        var ctl = { onAdd: null, addTo: function (m) { var el = ctl.onAdd ? ctl.onAdd(m) : null; if (el) { var w = document.createElement("div"); w.className = "mk-ctl " + ((o && o.position) || "topright"); w.appendChild(el); m._el.appendChild(w); } return ctl; } };
        return ctl;
      }, { zoom: noop, scale: noop, layers: noop }),
      DomUtil: { create: function (t, c) { var e = document.createElement(t); if (c) { e.className = c; } return e; } },
      DomEvent: { disableClickPropagation: function (e) { e.addEventListener("click", function (x) { x.stopPropagation(); }); } }
    };
    return L;
  };
})();
