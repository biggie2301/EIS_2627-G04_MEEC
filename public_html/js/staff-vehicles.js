/* ==========================================================================
   CMS — Staff panel: Vehicle Approvals + Fleet (UC-19, STF-04)
   GET  api/vehicle-approvals                 pending vehicles with a checklist
   GET  api/vehicle-approvals/fleet           every vehicle
   POST api/vehicle-approvals/{id}/approve | /reject
   After a decision it fires "cms:vehicles" so the Alerts view can reload.
   ========================================================================== */
(function () {
    "use strict";

    var fmt = CMS.fmt, V = window.CMSValidate;
    var list = document.getElementById("approvals-list");
    var fleetBody = document.getElementById("fleet-body");

    function expiryBadge(date) {
        var days = fmt.daysUntil(date);
        var tone = days < 0 ? "danger" : (days <= 30 ? "warning" : "success");
        return '<span class="badge badge-' + tone + '">' + fmt.date(date) + "</span>";
    }
    function docLink(v, kind, has) {
        return has
            ? '<a class="small" target="_blank" href="' + CMS.api.url("vehicles/" + v.vehicle_id + "/documents/" + kind) + '">open ' + kind + " document</a>"
            : '<span class="small muted">no document</span>';
    }
    var APPROVAL = {
        approved: '<span class="badge badge-success">Approved</span>',
        pending: '<span class="badge badge-neutral">Pending</span>',
        rejected: '<span class="badge badge-danger">Rejected</span>'
    };

    function card(v) {
        var checks = v.checks.map(function (c) {
            return '<li><span class="badge ' + (c.ok ? "badge-success" : "badge-danger") + ' no-dot">' + (c.ok ? "OK" : "NO") + "</span>" + fmt.esc(c.label) + "</li>";
        }).join("");
        return '<article class="card vehicle-card">' +
            '<div class="head"><div><h3 class="mb-0">' + fmt.esc(v.license_plate + " · " + v.model) + "</h3>" +
            '<div class="small muted">' + fmt.esc(v.type_name) + " · up to " + fmt.kg(v.max_weight_kg) + " · " + fmt.m3(v.max_volume_m3) +
            " · Courier: " + fmt.esc(v.courier_name) + " · Updated " + fmt.dateTime(v.docs_updated_at || v.created_at) + "</div></div>" +
            '<div><span class="badge badge-info">' + (v.approved_at ? "Updated documents" : "New vehicle") + "</span></div></div>" +
            '<div class="grid grid-2 mt-2"><table class="table doc-table"><tbody>' +
            "<tr><th>Insurance</th><td>" + expiryBadge(v.insurance_expiry_date) + " " + docLink(v, "insurance", v.has_insurance_doc) + "</td></tr>" +
            "<tr><th>Inspection</th><td>" + expiryBadge(v.inspection_expiry_date) + " " + docLink(v, "inspection", v.has_inspection_doc) + "</td></tr>" +
            '</tbody></table><ul class="checklist">' + checks + "</ul></div>" +
            '<div class="form-actions">' +
            '<button type="button" class="btn btn-outline" data-reject="' + v.vehicle_id + '">Reject</button>' +
            '<button type="button" class="btn" data-approve="' + v.vehicle_id + '"' + (v.can_approve ? "" : ' disabled title="Documents missing or expired"') + ">Approve vehicle</button>" +
            "</div></article>";
    }

    function renderPending(vehicles) {
        var count = document.getElementById("count-vehicle-approvals");
        count.textContent = vehicles.length;
        count.hidden = vehicles.length === 0;
        list.innerHTML = vehicles.length ? vehicles.map(card).join("")
            : '<div class="card"><p class="muted mb-0">No vehicles waiting for approval.</p></div>';
    }

    function renderFleet(vehicles) {
        fleetBody.innerHTML = vehicles.map(function (v) {
            var eligible = v.eligible ? '<span class="badge badge-success">Yes</span>'
                : '<span class="badge badge-danger">No</span><br><span class="small muted">' + fmt.esc(v.not_eligible_because.join(", ")) + "</span>";
            return "<tr><td><strong>" + fmt.esc(v.license_plate) + "</strong></td><td>" + fmt.esc(v.type_name + " · " + v.model) + "</td>" +
                "<td>" + fmt.esc(v.courier_name) + '</td><td class="num">' + fmt.kg(v.max_weight_kg) + " · " + fmt.m3(v.max_volume_m3) + "</td>" +
                "<td>" + expiryBadge(v.insurance_expiry_date) + "</td><td>" + expiryBadge(v.inspection_expiry_date) + "</td>" +
                "<td>" + (APPROVAL[v.approval_status] || "") + (v.approved_by_name ? '<br><span class="small muted">by ' + fmt.esc(v.approved_by_name) + "</span>" : "") + "</td>" +
                "<td>" + eligible + "</td></tr>";
        }).join("") || '<tr><td colspan="8" class="muted">No vehicles registered.</td></tr>';
    }

    function load() {
        CMS.api.get("vehicle-approvals").then(renderPending).catch(function (err) {
            list.innerHTML = '<p class="muted">Could not load: ' + fmt.esc(err.message) + "</p>";
        });
        CMS.api.get("vehicle-approvals/fleet").then(renderFleet).catch(function (err) {
            fleetBody.innerHTML = '<tr><td colspan="8" class="muted">Could not load: ' + fmt.esc(err.message) + "</td></tr>";
        });
    }

    list.addEventListener("click", function (e) {
        var approve = e.target.closest("[data-approve]"), reject = e.target.closest("[data-reject]");
        if (!approve && !reject) { return; }
        var id = (approve || reject).getAttribute(approve ? "data-approve" : "data-reject");
        if (reject && !window.confirm("Reject this vehicle? The courier will have to upload new documents.")) { return; }
        CMS.api.post("vehicle-approvals/" + id + (approve ? "/approve" : "/reject"))
            .then(function (v) {
                V.toast(v.license_plate + (approve ? " approved" : " rejected"), []);
                document.dispatchEvent(new CustomEvent("cms:vehicles"));
                load();
            })
            .catch(function (err) { V.toast(err.message, [], "error"); });
    });

    CMS.session.ready.then(load);
})();
