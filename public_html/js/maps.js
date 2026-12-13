/* ==========================================================================
   CMS — shared Leaflet helpers (client and courier maps)
   --------------------------------------------------------------------------
       var m = CMS.maps.create("order-map");          // map centred on FEUP
       CMS.maps.pin(m, 41.17, -8.59, "origin", "Pick-up");
       CMS.maps.route(m, [[lat, lng], [lat, lng], …], { color: "#1f5fa8", dashed: true })
           .then(function (info) { info.distance_km … });
   route() asks OUR API (GET api/routing → OSRM on the server) for the road
   route and draws it; the map zooms to show every point.
   Tiles come from tile.openstreetmap.org, which needs the page to be opened
   through http://localhost (see README).
   ========================================================================== */
(function () {
    "use strict";

    var CMS = window.CMS = window.CMS || {};
    var FEUP = [41.177800, -8.597900];

    function icon(kind) {
        return L.divIcon({ className: "", iconSize: [22, 22], iconAnchor: [11, 22], popupAnchor: [0, -20],
            html: '<div class="pin pin-' + kind + '"></div>' });
    }

    CMS.maps = {
        FEUP: FEUP,

        /* Creates a map in the element with this id. Returns null if Leaflet did not load. */
        create: function (id, options) {
            var el = document.getElementById(id);
            if (!el) { return null; }
            if (!window.L) {
                el.innerHTML = '<div class="map-placeholder" style="font:600 1rem var(--font);color:var(--muted);padding:20px;text-align:center">Map unavailable — Leaflet could not be loaded (internet needed).</div>';
                return null;
            }
            el.innerHTML = "";
            var map = L.map(el, { scrollWheelZoom: false }).setView(FEUP, (options && options.zoom) || 13);
            L.tileLayer("https://tile.openstreetmap.org/{z}/{x}/{y}.png", {
                maxZoom: 19,
                attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
            }).addTo(map);
            var m = { map: map, layer: L.layerGroup().addTo(map), bounds: [] };
            /* maps inside hidden views need a size refresh when the view is shown */
            window.addEventListener("hashchange", function () { setTimeout(function () { CMS.maps.refresh(m); }, 60); });
            return m;
        },

        clear: function (m) {
            if (!m) { return; }
            m.layer.clearLayers();
            m.bounds = [];
        },

        pin: function (m, lat, lng, kind, label) {
            if (!m) { return null; }
            var marker = L.marker([lat, lng], { icon: icon(kind) }).addTo(m.layer);
            if (label) { marker.bindTooltip(label); }
            m.bounds.push([lat, lng]);
            return marker;
        },

        /* Draws the road route through points ([[lat, lng], …]) and fits the map. */
        route: function (m, points, style) {
            style = style || {};
            var query = points.map(function (p) { return Number(p[0]).toFixed(6) + "," + Number(p[1]).toFixed(6); }).join(";");
            return CMS.api.get("routing?points=" + encodeURIComponent(query)).then(function (info) {
                if (m) {
                    var latlngs = info.geometry.map(function (c) { return [c[1], c[0]]; });
                    L.polyline(latlngs, {
                        color: style.color || "#1f5fa8", weight: style.weight || 5, opacity: 0.85,
                        dashArray: style.dashed ? "8 10" : null
                    }).addTo(m.layer);
                    latlngs.forEach(function (p) { m.bounds.push(p); });
                    CMS.maps.fit(m);
                }
                return info;
            });
        },

        fit: function (m) {
            if (!m) { return; }
            if (m.bounds.length > 1) { m.map.fitBounds(m.bounds, { padding: [30, 30] }); }
            else if (m.bounds.length === 1) { m.map.setView(m.bounds[0], 14); }
        },

        refresh: function (m) {
            if (!m) { return; }
            m.map.invalidateSize();
            CMS.maps.fit(m);
        }
    };
})();
