/* ==========================================================================
   CMS — Client page: Place Order (UC-05)
   --------------------------------------------------------------------------
   • the product list comes from GET api/products (reloads on "cms:products");
   • origin / destination: typed, or set by clicking on the map;
   • when everything is filled in, POST api/orders/quote returns the OSRM road
     distance and the price breakdown (nothing is saved yet);
   • "Place order" → POST api/orders → the order is created as
     "Awaiting payment" and its page opens, where the client pays (WP1).
   ========================================================================== */
(function () {
    "use strict";

    var fmt = CMS.fmt, V = window.CMSValidate;
    var form = document.getElementById("order-form");
    var list = document.getElementById("order-products");
    var quoteBox = document.getElementById("quote-box");
    var f = {
        oLat: document.getElementById("o-lat"), oLng: document.getElementById("o-lng"),
        dLat: document.getElementById("d-lat"), dLng: document.getElementById("d-lng")
    };
    var map = CMS.maps.create("order-map", { zoom: 13 });
    var quoteTimer = null;

    /* ---------- products ---------- */
    function loadProducts() {
        return CMS.api.get("products").then(function (products) {
            if (!products.length) {
                list.innerHTML = '<p class="small muted">You have no products yet. Register one in <a href="#products">My Products</a>.</p>';
                return;
            }
            list.innerHTML = products.map(function (p) {
                return '<label><input type="checkbox" name="product" value="' + p.product_id + '">' +
                    "<span><strong>" + fmt.esc(p.description) + '</strong><br><span class="small muted">' + fmt.esc(p.category) +
                    " · " + fmt.kg(p.weight_kg) + " · " + fmt.m3(p.volume_m3) + "</span></span>" +
                    '<input type="number" min="1" max="99" value="1" aria-label="Quantity of ' + fmt.esc(p.description) + '"></label>';
            }).join("");
        }).catch(function (err) {
            list.innerHTML = '<p class="small muted">Could not load products: ' + fmt.esc(err.message) + "</p>";
        });
    }
    function selectedItems() {
        return Array.prototype.map.call(list.querySelectorAll("input[name=product]:checked"), function (cb) {
            var qty = cb.closest("label").querySelector("input[type=number]");
            return { product_id: Number(cb.value), quantity: Number(qty.value), qtyEl: qty };
        });
    }
    function body() {
        return {
            items: selectedItems().map(function (i) { return { product_id: i.product_id, quantity: i.quantity }; }),
            origin_lat: f.oLat.value.trim().replace(",", "."), origin_long: f.oLng.value.trim().replace(",", "."),
            dest_lat: f.dLat.value.trim().replace(",", "."), dest_long: f.dLng.value.trim().replace(",", ".")
        };
    }

    /* ---------- map: click sets origin / destination ---------- */
    function drawPoints() {
        if (!map) { return; }
        CMS.maps.clear(map);
        CMS.maps.pin(map, CMS.maps.FEUP[0], CMS.maps.FEUP[1], "feup", "FEUP");
        var o = [parseFloat(f.oLat.value.replace(",", ".")), parseFloat(f.oLng.value.replace(",", "."))];
        var d = [parseFloat(f.dLat.value.replace(",", ".")), parseFloat(f.dLng.value.replace(",", "."))];
        var hasO = !isNaN(o[0]) && !isNaN(o[1]), hasD = !isNaN(d[0]) && !isNaN(d[1]);
        if (hasO) { CMS.maps.pin(map, o[0], o[1], "origin", "Pick-up"); }
        if (hasD) { CMS.maps.pin(map, d[0], d[1], "dest", "Delivery"); }
        if (hasO && hasD) {
            CMS.maps.route(map, [o, d], { color: "#2e7d4f", dashed: true }).catch(function () { CMS.maps.fit(map); });
        } else {
            CMS.maps.fit(map);
        }
    }
    if (map) {
        map.map.on("click", function (e) {
            var mode = document.querySelector("input[name=map-mode]:checked").value;
            (mode === "o" ? f.oLat : f.dLat).value = e.latlng.lat.toFixed(6);
            (mode === "o" ? f.oLng : f.dLng).value = e.latlng.lng.toFixed(6);
            if (mode === "o") { document.querySelector("input[name=map-mode][value=d]").checked = true; }
            changed();
        });
    }

    /* ---------- live price quote ---------- */
    function renderQuote(q) {
        var p = q.pricing;
        quoteBox.innerHTML =
            "<table>" +
            "<tr><td>Base fee</td><td class=\"num\">" + fmt.eur(p.fee_base) + "</td></tr>" +
            "<tr><td>Distance " + fmt.km(q.distance_km) + " × " + fmt.eur(p.rate_km) + "/km" +
            (q.distance_source === "osrm" ? ' <span class="small muted">(OSRM road distance)</span>' : ' <span class="small muted">(estimate: OSRM unavailable)</span>') +
            '</td><td class="num">' + fmt.eur(p.distance_part) + "</td></tr>" +
            "<tr><td>Weight " + fmt.kg(p.chargeable_kg) + " × " + fmt.eur(p.rate_kg) + "/kg" +
            '<br><span class="small muted">max(real ' + fmt.kg(p.weight_kg) + ", volumetric " + fmt.m3(q.volume_m3) + " × " + p.volumetric_factor + " = " + fmt.kg(p.volumetric_kg) + ")</span>" +
            '</td><td class="num">' + fmt.eur(p.weight_part) + "</td></tr>" +
            '<tr class="total"><td>Total</td><td class="num">' + fmt.eur(p.total) + "</td></tr></table>" +
            '<p class="small muted mb-0 mt-1">Minimum vehicle: ' + fmt.esc(q.min_vehicle || "none can carry it") + " · about " + q.duration_min + " min by road</p>";
    }
    function quote() {
        var b = body();
        var ready = b.items.length && b.origin_lat && b.origin_long && b.dest_lat && b.dest_long;
        if (!ready) {
            quoteBox.innerHTML = '<p class="small muted mb-0">The price appears here when the products and both points are filled in.</p>';
            return;
        }
        quoteBox.innerHTML = '<p class="small muted mb-0">Calculating…</p>';
        CMS.api.post("orders/quote", b).then(renderQuote).catch(function (err) {
            quoteBox.innerHTML = '<p class="small mb-0" style="color:var(--danger)">' + fmt.esc(err.message) + "</p>";
        });
    }
    function changed() {
        drawPoints();
        clearTimeout(quoteTimer);
        quoteTimer = setTimeout(quote, 500);
    }
    form.addEventListener("change", changed);
    [f.oLat, f.oLng, f.dLat, f.dLng].forEach(function (el) { el.addEventListener("input", function () { clearTimeout(quoteTimer); quoteTimer = setTimeout(changed, 700); }); });
    form.addEventListener("reset", function () { setTimeout(changed, 0); });

    /* ---------- place the order ---------- */
    form.cmsOnValid = function () {
        var items = selectedItems();
        var pe = document.getElementById("products-error");
        pe.textContent = "";
        if (!items.length) {
            pe.textContent = "Select at least one product";
            V.toast("Please correct the form", ["Select at least one product"], "error");
            return;
        }
        var bad = items.filter(function (i) { return !(Number.isInteger(i.quantity) && i.quantity >= 1 && i.quantity <= 99); });
        if (bad.length) {
            bad.forEach(function (i) { i.qtyEl.classList.add("invalid-box"); });
            V.toast("Please correct the form", ["Quantities must be whole numbers between 1 and 99"], "error");
            return;
        }
        form.querySelector("button[type=submit]").disabled = true;
        CMS.api.post("orders", body())
            .then(function (order) {
                form.reset();
                V.toast("Order " + fmt.orderNo(order.order_id) + " placed", ["Pay it now so a courier can take it."]);
                document.dispatchEvent(new CustomEvent("cms:orders", { detail: { open: order.order_id } }));
            })
            .catch(function (err) {
                V.serverErrors(form, err, { origin_lat: "o-lat", origin_long: "o-lng", dest_lat: "d-lat", dest_long: "d-lng" });
            })
            .then(function () { form.querySelector("button[type=submit]").disabled = false; });
    };

    document.addEventListener("cms:products", loadProducts);
    CMS.session.ready.then(function () { loadProducts(); drawPoints(); });
})();
