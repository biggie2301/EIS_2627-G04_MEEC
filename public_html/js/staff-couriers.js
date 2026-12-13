/* ==========================================================================
   CMS — Staff panel: Courier Approvals (UC-18)
   GET api/users/pending/courier · GET api/users/couriers
   POST api/users/{id}/approve | /reject
   ========================================================================== */
(function () {
    "use strict";

    var fmt = CMS.fmt, V = window.CMSValidate;
    var pending = document.getElementById("pending-couriers");
    var all = document.getElementById("all-couriers");
    var STATUS = {
        approved: '<span class="badge badge-success">Approved</span>',
        pending: '<span class="badge badge-neutral">Pending</span>',
        rejected: '<span class="badge badge-danger">Rejected</span>'
    };

    function load() {
        CMS.api.get("users/pending/courier").then(function (list) {
            pending.innerHTML = list.map(function (u) {
                return "<tr><td>" + fmt.esc(u.name) + "</td><td>" + fmt.esc(u.email) + "</td><td>" + fmt.esc(u.phone) + "</td><td>" + fmt.esc(u.nif) + "</td>" +
                    "<td>" + fmt.date(u.created_at) + '</td><td class="num">' + u.vehicles + "</td>" +
                    '<td><div class="row"><button type="button" class="btn btn-sm" data-approve="' + u.user_id + '">Approve</button>' +
                    '<button type="button" class="btn btn-outline btn-sm" data-reject="' + u.user_id + '">Reject</button></div></td></tr>';
            }).join("") || '<tr><td colspan="7" class="muted" style="text-align:center">No courier accounts waiting for validation.</td></tr>';
        }).catch(function (err) { pending.innerHTML = '<tr><td colspan="7" class="muted">' + fmt.esc(err.message) + "</td></tr>"; });

        CMS.api.get("users/couriers").then(function (list) {
            all.innerHTML = list.map(function (u) {
                return "<tr><td>" + fmt.esc(u.name) + "</td><td>" + fmt.esc(u.email) + "</td><td>" + (STATUS[u.account_status] || "") + "</td>" +
                    "<td>" + (u.validated_by_name ? fmt.esc(u.validated_by_name) + '<br><span class="small muted">' + fmt.date(u.validated_at) + "</span>" : "—") + "</td>" +
                    '<td class="num">' + u.vehicles + '</td><td class="num">' + u.deliveries + "</td>" +
                    "<td>" + (u.active_route ? "Route #" + u.active_route : '<span class="muted">—</span>') + "</td></tr>";
            }).join("");
        }).catch(function (err) { all.innerHTML = '<tr><td colspan="7" class="muted">' + fmt.esc(err.message) + "</td></tr>"; });
    }

    pending.addEventListener("click", function (e) {
        var a = e.target.closest("[data-approve]"), r = e.target.closest("[data-reject]");
        if (!a && !r) { return; }
        var id = (a || r).getAttribute(a ? "data-approve" : "data-reject");
        if (r && !window.confirm("Reject this courier account? They will not be able to log in.")) { return; }
        CMS.api.post("users/" + id + (a ? "/approve" : "/reject"))
            .then(function (u) {
                V.toast(u.name + (a ? " validated" : " rejected"), a ? ["The courier can now accept jobs."] : []);
                document.dispatchEvent(new CustomEvent("cms:couriers"));
                load();
            })
            .catch(function (err) { V.toast(err.message, [], "error"); });
    });

    CMS.session.ready.then(load);
})();
