/* ==========================================================================
   CMS — Client page: My Products (UC-04)
   GET api/products · POST api/products · DELETE api/products/{id}
   After any change it fires the "cms:products" event, so other parts of
   the page (the product list of the Place Order form) can reload.
   ========================================================================== */
(function () {
    "use strict";

    var fmt = CMS.fmt, V = window.CMSValidate;
    var body = document.getElementById("products-body");
    var form = document.getElementById("product-form");

    function render(products) {
        if (!products.length) {
            body.innerHTML = '<tr><td colspan="6" class="muted" style="text-align:center">No products yet. Register your first product with the form.</td></tr>';
            return;
        }
        body.innerHTML = products.map(function (p) {
            var action = p.in_orders > 0
                ? '<span class="small muted">In ' + p.in_orders + " order" + (p.in_orders > 1 ? "s" : "") + "</span>"
                : '<button type="button" class="btn btn-outline btn-sm" data-delete="' + p.product_id + '">Delete</button>';
            return "<tr><td>" + p.product_id + "</td><td>" + fmt.esc(p.description) + "</td><td>" + fmt.esc(p.category) +
                '</td><td class="num">' + fmt.kg(p.weight_kg) + '</td><td class="num">' + fmt.m3(p.volume_m3) +
                "</td><td>" + action + "</td></tr>";
        }).join("");
    }

    function load() {
        return CMS.api.get("products").then(render).catch(function (err) {
            body.innerHTML = '<tr><td colspan="6" class="muted">Could not load products: ' + fmt.esc(err.message) + "</td></tr>";
        });
    }

    function changed() {
        document.dispatchEvent(new CustomEvent("cms:products"));
        return load();
    }

    form.cmsOnValid = function () {
        CMS.api.post("products", {
            description: document.getElementById("p-desc").value.trim(),
            category: document.getElementById("p-cat").value,
            weight_kg: document.getElementById("p-w").value.trim(),
            volume_m3: document.getElementById("p-v").value.trim()
        })
            .then(function (p) {
                form.reset();
                V.toast("Product saved", [p.description]);
                return changed();
            })
            .catch(function (err) {
                V.serverErrors(form, err, { description: "p-desc", category: "p-cat", weight_kg: "p-w", volume_m3: "p-v" });
            });
    };

    body.addEventListener("click", function (e) {
        var btn = e.target.closest("[data-delete]");
        if (!btn || !window.confirm("Delete this product?")) { return; }
        CMS.api.del("products/" + btn.getAttribute("data-delete"))
            .then(function () { V.toast("Product deleted", []); return changed(); })
            .catch(function (err) { V.toast(err.message, [], "error"); });
    });

    CMS.session.ready.then(load);
})();
