/* ==========================================================================
   CMS — Home page (index.html)
   Loads the public numbers from GET api/public/stats (no login needed) and
   fills the "Our numbers" cards and the fleet-by-type row.
   ========================================================================== */
(function () {
    "use strict";

    var fmt = CMS.fmt;

    function set(id, value) {
        var el = document.getElementById(id);
        if (el) { el.textContent = value; }
    }

    CMS.api.get("public/stats")
        .then(function (s) {
            set("stat-routes-today", s.routes_today);
            set("stat-couriers", s.couriers);
            set("stat-deliveries", s.deliveries);
            set("stat-vehicles", s.vehicles_total);
            document.getElementById("stat-fleet").innerHTML = s.vehicles_by_type.map(function (t) {
                return '<div class="card metric-card fleet-card">' +
                    '<div class="value">' + fmt.esc(t.total) + "</div>" +
                    '<div class="label">' + fmt.esc(t.type) + (t.total === 1 ? "" : "s") + "</div></div>";
            }).join("");
        })
        .catch(function (err) {
            document.getElementById("stats-error").textContent = "Live numbers unavailable: " + err.message;
        });
})();
