/* ==========================================================================
   CMS — Admin panel: Staff Approvals (UC-21) and Users
   GET api/users/pending/staff · GET api/users/staff · GET api/users
   POST api/users/{id}/approve | /reject
   ========================================================================== */
(function () {
    "use strict";

    var fmt = CMS.fmt, V = window.CMSValidate;
    var pending = document.getElementById("pending-staff");
    var STATUS = {
        approved: '<span class="badge badge-success">Approved</span>',
        pending: '<span class="badge badge-neutral">Pending</span>',
        rejected: '<span class="badge badge-danger">Rejected</span>'
    };
    var ROLES = { client: "Client", courier: "Courier", staff: "Staff", admin: "Admin" };

    function load() {
        CMS.api.get("users/pending/staff").then(function (list) {
            var count = document.getElementById("count-staff");
            count.textContent = list.length;
            count.hidden = !list.length;
            pending.innerHTML = list.map(function (u) {
                return "<tr><td>" + fmt.esc(u.name) + "</td><td>" + fmt.esc(u.username) + "</td><td>" + fmt.esc(u.email) + "</td><td>" + fmt.esc(u.phone) + "</td>" +
                    "<td>" + fmt.esc(u.nif) + "</td><td>" + fmt.date(u.created_at) + "</td>" +
                    '<td><div class="row"><button type="button" class="btn btn-sm" data-approve="' + u.user_id + '">Approve</button>' +
                    '<button type="button" class="btn btn-outline btn-sm" data-reject="' + u.user_id + '">Reject</button></div></td></tr>';
            }).join("") || '<tr><td colspan="7" class="muted" style="text-align:center">No staff members waiting for validation.</td></tr>';
        }).catch(function (err) { pending.innerHTML = '<tr><td colspan="7" class="muted">' + fmt.esc(err.message) + "</td></tr>"; });

        CMS.api.get("users/staff").then(function (list) {
            document.getElementById("staff-team").innerHTML = list.map(function (u) {
                return "<tr><td>" + fmt.esc(u.name) + "</td><td>" + fmt.esc(u.email) + "</td><td>" + (STATUS[u.account_status] || "") + "</td>" +
                    "<td>" + (u.validated_at ? fmt.date(u.validated_at) : "—") + '</td><td class="num">' + u.couriers_validated + '</td><td class="num">' + u.vehicles_approved + "</td></tr>";
            }).join("");
        });

        CMS.api.get("users").then(function (list) {
            document.getElementById("users-body").innerHTML = list.map(function (u) {
                return "<tr><td>" + u.user_id + "</td><td>" + fmt.esc(u.name) + "</td><td>" + fmt.esc(u.username) + "</td><td>" + fmt.esc(u.email) + "</td>" +
                    "<td>" + ROLES[u.role] + "</td><td>" + (STATUS[u.account_status] || "") + "</td><td>" + fmt.date(u.created_at) + "</td></tr>";
            }).join("");
        });
    }

    pending.addEventListener("click", function (e) {
        var a = e.target.closest("[data-approve]"), r = e.target.closest("[data-reject]");
        if (!a && !r) { return; }
        var id = (a || r).getAttribute(a ? "data-approve" : "data-reject");
        if (r && !window.confirm("Reject this staff account?")) { return; }
        CMS.api.post("users/" + id + (a ? "/approve" : "/reject"))
            .then(function (u) { V.toast(u.name + (a ? " validated" : " rejected"), a ? ["They can now log in to the staff panel."] : []); load(); })
            .catch(function (err) { V.toast(err.message, [], "error"); });
    });

    document.addEventListener("cms:users", load);
    CMS.session.ready.then(load);
})();
