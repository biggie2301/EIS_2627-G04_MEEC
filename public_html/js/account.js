/* ==========================================================================
   CMS — Account view (UC-23), shared by the client, courier, staff and admin
   pages (same form ids). GET api/account fills the form; PUT api/account saves.
   ========================================================================== */
(function () {
    "use strict";

    var V = window.CMSValidate;
    var form = document.getElementById("account-form");
    if (!form) { return; }
    var FIELDS = { name: "acc-name", username: "acc-username", email: "acc-email", phone: "acc-phone", nif: "acc-nif", password: "acc-pw" };

    function fill(user) {
        Object.keys(FIELDS).forEach(function (k) {
            var el = document.getElementById(FIELDS[k]);
            el.value = k === "password" ? "" : (user[k] || "");
            el.defaultValue = el.value;          /* "Discard changes" goes back to these values */
        });
    }

    form.cmsOnValid = function () {
        var data = {};
        Object.keys(FIELDS).forEach(function (k) { data[k] = document.getElementById(FIELDS[k]).value.trim(); });
        if (!data.password) { delete data.password; }
        CMS.api.put("account", data)
            .then(function (user) {
                fill(user);
                var name = document.querySelector(".sidebar .profile-name");
                if (name) { name.textContent = user.name; }
                V.toast("Account saved", data.password ? ["Your password was changed."] : []);
            })
            .catch(function (err) { V.serverErrors(form, err, FIELDS); });
    };

    CMS.session.ready.then(function () { return CMS.api.get("account"); }).then(fill).catch(function () { /* handled by session.js */ });
})();
