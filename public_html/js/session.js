/* ==========================================================================
   CMS — session guard for the user areas (client, courier, staff, admin)
   --------------------------------------------------------------------------
   Each user page declares its role on the body: <body data-role="client">.
   This script asks the server who is logged in (GET api/auth/me):
     • nobody logged in (401)   → go to the login page;
     • a different role         → go to that user's own area;
     • the right role           → fill the profile box in the sidebar and
                                  show the page.
   Page scripts wait for the user before loading their data:
       CMS.session.ready.then(function (user) { ... user.user_id ... });
   The log-out icon (data-logout) calls POST api/auth/logout.
   The server checks the role again on every API call: this guard only
   improves the experience, it is not the security.
   ========================================================================== */
(function () {
    "use strict";

    var CMS = window.CMS = window.CMS || {};
    var AREAS = { client: "client.html", courier: "courier.html", staff: "staff.html", admin: "admin.html" };
    var LABELS = { client: "Client", courier: "Courier", staff: "Staff", admin: "Admin" };
    var required = document.body.getAttribute("data-role");

    function fillProfile(user) {
        var box = document.querySelector(".sidebar .profile");
        if (!box) { return; }
        box.querySelector(".avatar").textContent = CMS.fmt.initials(user.name);
        box.querySelector(".profile-name").textContent = user.name;
        box.querySelector(".profile-id").textContent = LABELS[user.role] + " #" + CMS.fmt.userNo(user.user_id);
        var badge = box.querySelector(".badge");
        if (badge) {
            var ok = user.account_status === "approved";
            badge.className = "badge " + (ok ? "badge-success" : "badge-warning");
            badge.textContent = ok ? "Validated" : "Waiting for validation";
        }
    }

    CMS.session = {
        user: null,
        ready: CMS.api.get("auth/me")
            .then(function (user) {
                if (required && user.role !== required) {
                    window.location.replace(AREAS[user.role] || "index.html");
                    return new Promise(function () {});        /* never continue on this page */
                }
                CMS.session.user = user;
                fillProfile(user);
                document.body.classList.add("session-ok");
                return user;
            })
            .catch(function (err) {
                if (err.status === 401) {
                    window.location.replace("login.html#login");
                    return new Promise(function () {});
                }
                document.body.classList.add("session-ok");
                window.CMSValidate && window.CMSValidate.toast("Could not check your session", [err.message], "error");
                throw err;
            })
    };

    /* Forms not connected to the API yet must not reload the page */
    document.addEventListener("submit", function (e) {
        if (!e.target.hasAttribute("data-validate")) {
            e.preventDefault();
            window.CMSValidate && window.CMSValidate.toast("Not available yet", ["This form is not connected to the server yet."]);
        }
    });

    document.querySelectorAll("[data-logout]").forEach(function (link) {
        link.addEventListener("click", function (e) {
            e.preventDefault();
            CMS.api.post("auth/logout")
                .catch(function () { /* already logged out */ })
                .then(function () { window.location.href = "index.html"; });
        });
    });
})();
