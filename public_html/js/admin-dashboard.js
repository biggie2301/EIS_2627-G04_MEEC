/* ==========================================================================
   CMS — Admin panel: Dashboard (UC-22) — GET api/dashboard
   KPIs, orders by status, revenue by month, delivery speed, RTO rate,
   deliveries per day, fleet by type and top couriers (CSS bar charts).
   ========================================================================== */
(function () {
    "use strict";

    var fmt = CMS.fmt;
    var MONTHS = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];
    var DAYS = ["Sun", "Mon", "Tue", "Wed", "Thu", "Fri", "Sat"];

    function kpi(label, value, sub) {
        return '<div class="card kpi"><span class="k-label">' + label + '</span><span class="k-value">' + value + '</span><span class="k-sub">' + sub + "</span></div>";
    }
    function bars(obj, labelFn) {
        var max = Math.max.apply(null, Object.keys(obj).map(function (k) { return obj[k]; }).concat([1]));
        return Object.keys(obj).map(function (k) {
            return '<div class="bar-row"><span>' + fmt.esc(labelFn ? labelFn(k) : k) + '</span><div class="bar-track"><div class="bar-fill" style="width:' +
                (obj[k] / max * 100) + '%"></div></div><span class="v">' + obj[k] + "</span></div>";
        }).join("");
    }
    function columns(id, obj, valueFn, labelFn) {
        var keys = Object.keys(obj);
        var max = Math.max.apply(null, keys.map(function (k) { return obj[k]; }).concat([0.0001]));
        document.getElementById(id).innerHTML = keys.map(function (k) {
            return '<div class="col"><span class="cv">' + valueFn(obj[k]) + '</span><div class="bar" style="height:' + Math.max(2, obj[k] / max * 85) + '%"></div></div>';
        }).join("");
        document.getElementById(id + "-labels").innerHTML = keys.map(function (k) { return "<span>" + labelFn(k) + "</span>"; }).join("");
    }

    function render(d) {
        document.getElementById("dash-time").textContent = "updated " + fmt.dateTime(new Date());
        var o = d.orders;
        var waiting = o.pending, moving = o.initiated + o.in_progress + o.rto_hold;
        document.getElementById("dash-kpis").innerHTML =
            kpi("Clients", d.users.client.approved, "registered") +
            kpi("Couriers", d.users.courier.approved, d.users.courier.pending + " awaiting validation") +
            kpi("Active couriers", d.active_couriers, "with a route in progress") +
            kpi("Staff", d.users.staff.approved, d.users.staff.pending + " awaiting validation") +
            kpi("Orders", d.orders_total, waiting + " waiting for courier · " + moving + " on the way") +
            kpi("Deliveries", o.completed, "completed with e-POD") +
            kpi("Revenue", fmt.eur(d.revenue_total), "paid through MockGateway") +
            kpi("RTO rate", fmt.num(d.rto.rate_percent, 1) + "%", d.rto.rto + " of " + d.rto.picked_up + " picked-up orders · " + d.rto.returned + " returned");

        var byStatus = {};
        Object.keys(o).forEach(function (s) { byStatus[s] = o[s]; });
        document.getElementById("dash-status").innerHTML = bars(byStatus, function (s) { return CMS.status.label(s); });

        columns("dash-revenue", d.revenue_by_month, function (v) { return v ? fmt.num(v, 0) + "€" : "0"; },
            function (k) { return MONTHS[Number(k.slice(5, 7)) - 1] + " " + k.slice(2, 4); });
        columns("dash-days", d.deliveries_by_day, function (v) { return v; },
            function (k) { var dt = new Date(k + "T12:00:00"); return DAYS[dt.getDay()] + " " + dt.getDate(); });

        var sp = d.delivery_speed;
        document.getElementById("dash-speed").innerHTML =
            kpi("Payment → delivery", sp.avg_hours_paid_to_delivered === null ? "—" : fmt.num(sp.avg_hours_paid_to_delivered, 1) + " h", "average per delivered order") +
            kpi("Pick-up → delivery", sp.avg_hours_pickup_to_delivered === null ? "—" : fmt.num(sp.avg_hours_pickup_to_delivered, 1) + " h", "average time in transit") +
            kpi("Avg. distance", sp.avg_distance_km === null ? "—" : fmt.km(sp.avg_distance_km), "per delivered order") +
            kpi("Routes", d.routes.completed + " / " + d.routes.total, d.routes.active + " active · " + d.routes.cancelled + " cancelled");

        document.getElementById("dash-fleet").innerHTML = bars(d.vehicles_by_type);
        document.getElementById("dash-fleet-note").textContent = d.vehicles.eligible + " eligible for allocation · " +
            d.vehicles.expired_docs + " with expired documents · " + d.vehicles.pending + " pending staff approval";

        document.getElementById("dash-couriers").innerHTML = d.top_couriers.map(function (c) {
            return "<tr><td>" + fmt.esc(c.name) + '</td><td class="num">' + c.deliveries + '</td><td class="num">' + fmt.km(c.distance_km) + '</td><td class="num">' + fmt.eur(c.value_eur) + "</td></tr>";
        }).join("") || '<tr><td colspan="4" class="muted">No deliveries yet.</td></tr>';
    }

    function load() {
        CMS.api.get("dashboard").then(render).catch(function (err) {
            document.getElementById("dash-kpis").innerHTML = '<p class="muted">Could not load the dashboard: ' + fmt.esc(err.message) + "</p>";
        });
    }

    window.addEventListener("hashchange", function () {
        if (window.location.hash === "#dashboard" || window.location.hash === "") { load(); }
    });
    CMS.session.ready.then(load);
})();
