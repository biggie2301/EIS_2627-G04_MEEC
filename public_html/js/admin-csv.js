/* ==========================================================================
   CMS — Admin panel: Data (CSV) — export / import
   GET api/csv/export/{users|staff|vehicles|orders}
   POST api/csv/import/{entity} (FormData: file)
   ========================================================================== */
(function () {
    "use strict";

    var fmt = CMS.fmt, V = window.CMSValidate;
    var form = document.getElementById("csv-form");
    var entity = document.getElementById("csv-entity");
    var COLUMNS = {
        users: "name;username;email;phone;nif;role;password — role: client, courier or staff; without password the account gets demo123",
        staff: "name;username;email;phone;nif;password",
        vehicles: "courier_email;type;license_plate;model;insurance_expiry_date;inspection_expiry_date — dates YYYY-MM-DD; vehicles wait for staff approval",
        orders: "client_email;origin_lat;origin_long;dest_lat;dest_long;description;category;weight_kg;volume_m3;quantity — orders wait for payment"
    };

    document.querySelectorAll("[data-export]").forEach(function (a) {
        a.href = CMS.api.url("csv/export/" + a.getAttribute("data-export"));
    });

    function showColumns() {
        document.getElementById("csv-columns").textContent = "First line (column names): " + COLUMNS[entity.value];
    }
    entity.addEventListener("change", showColumns);
    showColumns();

    form.cmsOnValid = function () {
        var data = new FormData();
        data.append("file", document.getElementById("csv-file").files[0]);
        var result = document.getElementById("csv-result");
        result.innerHTML = '<p class="small muted">Importing…</p>';
        CMS.api.upload("csv/import/" + entity.value, data)
            .then(function (r) {
                result.innerHTML = '<p class="mb-0 mt-2"><strong>' + r.imported + " of " + r.rows + "</strong> row(s) imported.</p>" +
                    (r.errors.length ? '<ul class="csv-errors">' + r.errors.map(function (e) {
                        return "<li>Line " + e.line + ": " + fmt.esc(e.error) + "</li>";
                    }).join("") + "</ul>" : "");
                V.toast("Import finished", [r.imported + " imported", r.errors.length + " with errors"]);
                document.dispatchEvent(new CustomEvent("cms:users"));
            })
            .catch(function (err) {
                result.innerHTML = "";
                V.serverErrors(form, err, { file: "csv-file" });
            });
    };
})();
