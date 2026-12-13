/* ==========================================================================
   CMS — Staff panel: Alerts (UC-20)
   GET api/alerts (the server first adds alerts for expired / expiring
   documents) · POST api/alerts/{id}/resolve
   ========================================================================== */
(function () {
    "use strict";

    var fmt = CMS.fmt, V = window.CMSValidate;
    var list = document.getElementById("alerts-list");
    var TYPES = {
        doc_updated: { tone: "info", label: "Updated" },
        insurance_expired: { tone: "danger", label: "Expired" },
        inspection_expired: { tone: "danger", label: "Expired" },
        expiring_soon: { tone: "warning", label: "Expiring soon" }
    };

    function render(data) {
        var c = data.counts;
        document.getElementById("k-couriers").textContent = c.couriers_pending;
        document.getElementById("k-vehicles").textContent = c.vehicles_pending;
        document.getElementById("k-expired").textContent = c.expired;
        document.getElementById("k-expiring").textContent = c.expiring;
        var count = document.getElementById("count-alerts");
        count.textContent = data.alerts.length;
        count.hidden = !data.alerts.length;
        var cc = document.getElementById("count-couriers");
        cc.textContent = c.couriers_pending;
        cc.hidden = !c.couriers_pending;

        list.innerHTML = data.alerts.map(function (a) {
            var t = TYPES[a.type] || { tone: "info", label: a.type };
            var cls = t.tone === "danger" ? "alert-warning" : (t.tone === "warning" ? "alert-warning" : "alert-info");
            return '<div class="alert ' + cls + '"><div class="grow"><span class="badge badge-' + t.tone + '">' + t.label + "</span> " +
                '<strong style="display:inline">' + fmt.esc(a.vehicle) + "</strong>" +
                '<div class="mt-1">' + fmt.esc(a.message) + "</div>" +
                '<div class="alert-meta">Courier: ' + fmt.esc(a.courier) + " · " + fmt.dateTime(a.created_at) +
                " · Insurance " + fmt.date(a.insurance_expiry_date) + " · Inspection " + fmt.date(a.inspection_expiry_date) +
                " · Vehicle " + fmt.esc(a.approval_status) + "</div></div>" +
                '<div class="actions">' + (a.approval_status === "pending" ? '<a class="btn btn-outline btn-sm" href="#vehicles">Review</a>' : "") +
                '<button type="button" class="btn btn-dark btn-sm" data-resolve="' + a.alert_id + '">Mark resolved</button></div></div>';
        }).join("") || '<div class="card"><p class="muted mb-0">No open alerts.</p></div>';
    }

    function load() {
        CMS.api.get("alerts").then(render).catch(function (err) {
            list.innerHTML = '<p class="muted">Could not load alerts: ' + fmt.esc(err.message) + "</p>";
        });
    }

    list.addEventListener("click", function (e) {
        var b = e.target.closest("[data-resolve]");
        if (!b) { return; }
        CMS.api.post("alerts/" + b.getAttribute("data-resolve") + "/resolve")
            .then(function () { V.toast("Alert resolved", []); load(); })
            .catch(function (err) { V.toast(err.message, [], "error"); });
    });

    document.addEventListener("cms:vehicles", load);
    document.addEventListener("cms:couriers", load);
    CMS.session.ready.then(load);
})();
