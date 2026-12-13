/* ==========================================================================
   CMS — Admin panel: Pricing — GET / POST api/pricing
   ========================================================================== */
(function () {
    "use strict";

    var fmt = CMS.fmt, V = window.CMSValidate;
    var form = document.getElementById("pricing-form");
    var F = { fee_base: "pr-base", rate_km: "pr-km", rate_kg: "pr-kg", volumetric_factor: "pr-factor" };

    function render(d) {
        var c = d.current;
        Object.keys(F).forEach(function (k) { document.getElementById(F[k]).value = String(c[k]).replace(".", ","); });
        var e = d.example;
        document.getElementById("pr-example").innerHTML = "10 km, 5 kg, 0,01 m³ → " + fmt.eur(e.fee_base) + " + 10 × " + fmt.eur(e.rate_km) +
            " + max(5; 0,01 × " + e.volumetric_factor + ") × " + fmt.eur(e.rate_kg) + " = <strong>" + fmt.eur(e.total) + "</strong>";
        document.getElementById("pr-history").innerHTML = (d.history || []).map(function (h, i) {
            return "<tr" + (i === 0 ? ' style="font-weight:700"' : "") + "><td>" + fmt.dateTime(h.created_at) + (i === 0 ? " (current)" : "") + '</td><td class="num">' + fmt.eur(h.fee_base) +
                '</td><td class="num">' + fmt.eur(h.rate_km) + '</td><td class="num">' + fmt.eur(h.rate_kg) + '</td><td class="num">' + h.volumetric_factor +
                "</td><td>" + fmt.esc(h.set_by_name || "—") + "</td></tr>";
        }).join("");
    }

    form.cmsOnValid = function () {
        var data = {};
        Object.keys(F).forEach(function (k) { data[k] = document.getElementById(F[k]).value.trim(); });
        CMS.api.post("pricing", data)
            .then(function (d) { render(d); V.toast("New prices saved", ["New orders use them from now on."]); })
            .catch(function (err) { V.serverErrors(form, err, F); });
    };

    CMS.session.ready.then(function () { return CMS.api.get("pricing"); }).then(render).catch(function () { /* shown elsewhere */ });
})();
