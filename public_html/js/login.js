/* ==========================================================================
   CMS — Login / Register page (login.html)
   --------------------------------------------------------------------------
   The forms are first checked in the browser by js/validation.js (empty
   fields, formats). When they are valid, this script sends them to the API:
     login     → POST api/auth/login     then opens the user's area
     register  → POST api/auth/register  clients/couriers are logged in at
                                          once; staff wait for an admin
   The server validates everything again; its field errors are shown under
   the fields with CMSValidate.serverErrors().
   ========================================================================== */
(function () {
    "use strict";

    var AREAS = { client: "client.html", courier: "courier.html", staff: "staff.html", admin: "admin.html" };
    var V = window.CMSValidate;

    function busy(form, on) {
        form.querySelectorAll("button[type=submit]").forEach(function (b) { b.disabled = on; });
    }

    /* ---------------- Login ---------------- */
    var loginForm = document.getElementById("login-form");
    var loginEmail = document.getElementById("login-email");
    var loginPassword = document.getElementById("login-password");

    loginForm.cmsOnValid = function () {
        busy(loginForm, true);
        CMS.api.post("auth/login", { email: loginEmail.value.trim(), password: loginPassword.value })
            .then(function (user) {
                window.location.href = AREAS[user.role] || "index.html";
            })
            .catch(function (err) {
                busy(loginForm, false);
                loginPassword.value = "";
                V.serverErrors(loginForm, err, { email: "login-email", password: "login-password" });
            });
    };

    /* ---------------- Register ---------------- */
    var regForm = document.getElementById("register-form");
    function val(id) { return document.getElementById(id).value.trim(); }

    regForm.cmsOnValid = function () {
        busy(regForm, true);
        CMS.api.post("auth/register", {
            role: val("reg-role"),
            name: val("reg-name"),
            username: val("reg-username"),
            email: val("reg-email"),
            phone: val("reg-phone"),
            nif: val("reg-nif"),
            password: document.getElementById("reg-pw").value,
            password_confirm: document.getElementById("reg-pw2").value,
            terms: document.getElementById("reg-terms").checked
        })
            .then(function (res) {
                if (res.logged_in) {
                    V.toast(res.message, []);
                    setTimeout(function () { window.location.href = AREAS[res.user.role]; }, 1200);
                    return;
                }
                busy(regForm, false);
                regForm.reset();
                V.toast("Account created", [res.message]);
                loginEmail.value = res.user.email;
                window.location.hash = "#login";
            })
            .catch(function (err) {
                busy(regForm, false);
                V.serverErrors(regForm, err, {
                    role: "reg-role", name: "reg-name", username: "reg-username", email: "reg-email",
                    phone: "reg-phone", nif: "reg-nif", password: "reg-pw", password_confirm: "reg-pw2", terms: "reg-terms"
                });
            });
    };

    /* ---------------- Forgot password ---------------- */
    document.getElementById("forgot-form").cmsOnValid = function () {
        V.toast("Password recovery", ["Sending e-mails is not part of this project. Ask an administrator (admin@cms.pt) to reset your password."]);
    };

    /* ---------------- Already logged in? ---------------- */
    CMS.api.get("auth/me")
        .then(function (user) {
            var box = document.getElementById("session-box");
            box.querySelector("[data-name]").textContent = user.name + " (" + user.role + ")";
            box.querySelector("[data-area]").href = AREAS[user.role];
            box.hidden = false;
            box.querySelector("[data-logout]").addEventListener("click", function () {
                CMS.api.post("auth/logout").then(function () { box.hidden = true; });
            });
        })
        .catch(function () { /* 401: nobody logged in — normal */ });
})();
