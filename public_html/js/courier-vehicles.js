/* ==========================================================================
   CMS — Courier page: My Vehicles (UC-13)
   GET  api/vehicle-types            types and capacity for the form
   GET  api/vehicles                 the courier's vehicles + eligibility
   POST api/vehicles                 register (FormData with the 2 documents)
   POST api/vehicles/{id}/documents/{kind}   renew a document
   Documents open from api/vehicles/{id}/documents/{insurance|inspection}.
   After any change it fires "cms:vehicles" so the job views can reload.
   ========================================================================== */
(function () {
    "use strict";

    var fmt = CMS.fmt, V = window.CMSValidate;
    var body = document.getElementById("vehicles-body");
    var form = document.getElementById("vehicle-form");
    var renewForm = document.getElementById("renew-form");
    var typeSelect = document.getElementById("v-type");
    var renewSelect = document.getElementById("r-vehicle");

    function expiryBadge(date) {
        var days = fmt.daysUntil(date);
        var tone = days < 0 ? "danger" : (days <= 30 ? "warning" : "success");
        var extra = days < 0 ? " · expired" : (days <= 30 ? " · expires soon" : "");
        return '<span class="badge badge-' + tone + '">' + fmt.date(date) + extra + "</span>";
    }
    function docLink(v, kind, has) {
        if (!has) { return '<span class="small muted">no document</span>'; }
        return '<a class="small" target="_blank" href="' + CMS.api.url("vehicles/" + v.vehicle_id + "/documents/" + kind) + '">view document</a>';
    }
    var APPROVAL = {
        approved: '<span class="badge badge-success">Approved</span>',
        pending: '<span class="badge badge-neutral">Pending review</span>',
        rejected: '<span class="badge badge-danger">Rejected</span>'
    };

    function render(vehicles) {
        var pending = vehicles.filter(function (v) { return v.approval_status === "pending"; }).length;
        var count = document.getElementById("count-vehicles");
        count.textContent = pending;
        count.hidden = pending === 0;

        renewSelect.innerHTML = '<option value="">— Select —</option>' + vehicles.map(function (v) {
            return '<option value="' + v.vehicle_id + '">' + fmt.esc(v.license_plate + " · " + v.model) + "</option>";
        }).join("");

        if (!vehicles.length) {
            body.innerHTML = '<tr><td colspan="7" class="muted" style="text-align:center">No vehicles yet. Register one below.</td></tr>';
            return;
        }
        body.innerHTML = vehicles.map(function (v) {
            var eligible = v.eligible
                ? '<span class="badge badge-success">Yes</span>'
                : '<span class="badge badge-danger">No</span><br><span class="small muted">' + fmt.esc(v.not_eligible_because.join(", ")) + "</span>";
            return "<tr><td><strong>" + fmt.esc(v.license_plate) + "</strong></td>" +
                "<td>" + fmt.esc(v.type_name) + '<br><span class="small muted">' + fmt.esc(v.model) + "</span></td>" +
                '<td class="num">' + fmt.kg(v.max_weight_kg) + "<br>" + fmt.m3(v.max_volume_m3) + "</td>" +
                "<td>" + expiryBadge(v.insurance_expiry_date) + "<br>" + docLink(v, "insurance", v.has_insurance_doc) + "</td>" +
                "<td>" + expiryBadge(v.inspection_expiry_date) + "<br>" + docLink(v, "inspection", v.has_inspection_doc) + "</td>" +
                "<td>" + (APPROVAL[v.approval_status] || fmt.esc(v.approval_status)) + "</td>" +
                "<td>" + eligible + "</td></tr>";
        }).join("");
    }

    function load() {
        return CMS.api.get("vehicles").then(render).catch(function (err) {
            body.innerHTML = '<tr><td colspan="7" class="muted">Could not load vehicles: ' + fmt.esc(err.message) + "</td></tr>";
        });
    }
    function changed() {
        document.dispatchEvent(new CustomEvent("cms:vehicles"));
        return load();
    }

    function loadTypes() {
        return CMS.api.get("vehicle-types").then(function (types) {
            typeSelect.innerHTML = '<option value="">— Select —</option>' + types.map(function (t) {
                return '<option value="' + t.type_id + '">' + fmt.esc(t.type_name) + " — up to " + fmt.kg(t.max_weight_kg) + " · " + fmt.m3(t.max_volume_m3) + "</option>";
            }).join("");
        });
    }

    form.cmsOnValid = function () {
        var data = new FormData();
        data.append("type_id", typeSelect.value);
        data.append("license_plate", document.getElementById("v-plate").value.trim().toUpperCase());
        data.append("model", document.getElementById("v-model").value.trim());
        data.append("insurance_expiry_date", document.getElementById("v-ins-date").value);
        data.append("inspection_expiry_date", document.getElementById("v-insp-date").value);
        data.append("insurance_doc", document.getElementById("v-ins-doc").files[0]);
        data.append("inspection_doc", document.getElementById("v-insp-doc").files[0]);
        CMS.api.upload("vehicles", data)
            .then(function (v) {
                form.reset();
                V.toast("Vehicle submitted for approval", [v.license_plate + " · " + v.model]);
                return changed();
            })
            .catch(function (err) {
                V.serverErrors(form, err, {
                    type_id: "v-type", license_plate: "v-plate", model: "v-model",
                    insurance_expiry_date: "v-ins-date", inspection_expiry_date: "v-insp-date",
                    insurance_doc: "v-ins-doc", inspection_doc: "v-insp-doc"
                });
            });
    };

    renewForm.cmsOnValid = function () {
        var data = new FormData();
        data.append("expiry_date", document.getElementById("r-date").value);
        data.append("document", document.getElementById("r-doc").files[0]);
        var path = "vehicles/" + renewSelect.value + "/documents/" + document.getElementById("r-kind").value;
        CMS.api.upload(path, data)
            .then(function (v) {
                renewForm.reset();
                V.toast("Document uploaded", [v.license_plate + " is waiting for staff approval again."]);
                return changed();
            })
            .catch(function (err) {
                V.serverErrors(renewForm, err, { expiry_date: "r-date", document: "r-doc" });
            });
    };

    CMS.session.ready.then(function () { loadTypes(); load(); });
})();
