/* ==========================================================================
   CMS — Client page: Orders + order detail (UC-06, UC-07, WP1, WP4, WP5)
   --------------------------------------------------------------------------
   One "Orders" page replaces Sprint 1's Tracking and Past Orders: a table
   with every order (active first) with a Status column, filters and search.
   Clicking an order opens its detail view (#order): status timeline, map,
   courier, estimated delivery, e-POD, price breakdown and the actions:
     • Pay now           order "Awaiting payment"           (WP1, MockGateway)
     • Pay extra fee     order "On hold – payment due"      (WP4)
     • Download code     delivery code file for the recipient (WP5)
     • Cancel order      only before payment
   ========================================================================== */
(function () {
    "use strict";

    var fmt = CMS.fmt, V = window.CMSValidate, S = CMS.status;
    var body = document.getElementById("orders-body");
    var search = document.getElementById("order-search");
    var orders = [];
    var filter = "all";
    var current = null;               /* order shown in the detail view */
    var wanted = null;                /* order being loaded (ignore older answers) */
    var trackMap = null;
    var STORE = "cms_open_order";

    var FILTERS = {
        all: function () { return true; },
        active: function (o) { return S.isActive(o.status); },
        delivered: function (o) { return o.status === "completed"; },
        problems: function (o) { return ["rto_hold", "returned", "cancelled"].indexOf(o.status) >= 0; }
    };
    var NA = '<span class="na" title="Not applicable yet">—</span>';

    /* ======================= table ======================= */
    function deliveryCell(o) {
        if (o.status === "completed") { return fmt.dateTime(o.completed_at); }
        if (o.status === "returned") { return '<span class="na">returned ' + fmt.date(o.completed_at) + "</span>"; }
        if (o.estimated_delivery) { return '<span class="est" title="Estimated delivery — not delivered yet">Est. ' + fmt.dateTime(o.estimated_delivery) + "</span>"; }
        return NA;
    }
    function productsText(o) {
        return o.items.map(function (i) { return i.quantity + "× " + fmt.esc(i.description); }).join("<br>");
    }
    function row(o) {
        return '<tr data-id="' + o.order_id + '">' +
            '<td><a class="order-link" href="#order" data-open="' + o.order_id + '">' + fmt.orderNo(o.order_id) + "</a>" +
            (o.attempt > 1 ? '<br><span class="small muted">attempt ' + o.attempt + "</span>" : "") + "</td>" +
            "<td>" + fmt.date(o.created_at) + "</td>" +
            "<td>" + S.badge(o.status) + "</td>" +
            "<td>" + deliveryCell(o) + "</td>" +
            '<td class="small">' + fmt.coord(o.origin.lat, o.origin.lng) + "<br>&rarr; " + fmt.coord(o.dest.lat, o.dest.lng) + "<br>" + fmt.km(o.distance_km) + "</td>" +
            '<td class="small">' + productsText(o) + "</td>" +
            '<td class="num">' + fmt.kg(o.actual_weight_kg !== null ? o.actual_weight_kg : o.weight_kg) + "</td>" +
            "<td>" + (o.courier ? fmt.esc(o.courier.name) + '<br><span class="small muted">' + fmt.esc(o.courier.vehicle) + "</span>" : NA) + "</td>" +
            "<td>" + (o.pod ? (o.pod.type === "signature" ? "Signature" : "Photo") + '<br><span class="small muted">' + fmt.esc(o.pod.recipient_name) + "</span>" : NA) + "</td>" +
            '<td class="num"><strong>' + fmt.eur(o.price_eur) + "</strong>" + (o.rto_fee_eur ? '<br><span class="small muted">+ ' + fmt.eur(o.rto_fee_eur) + " fee</span>" : "") + "</td></tr>";
    }
    function renderTable() {
        var q = search.value.replace(/\D/g, "");
        var shown = orders.filter(FILTERS[filter]).filter(function (o) { return !q || fmt.orderNo(o.order_id).indexOf(q) >= 0; });
        body.innerHTML = shown.length ? shown.map(row).join("")
            : '<tr><td colspan="10" class="muted" style="text-align:center">' + (orders.length ? "No orders match." : 'No orders yet. <a href="#place-order">Place your first order</a>.') + "</td></tr>";
        Object.keys(FILTERS).forEach(function (k) {
            var el = document.querySelector('[data-count="' + k + '"]');
            if (el) { el.textContent = "(" + orders.filter(FILTERS[k]).length + ")"; }
        });
        var active = orders.filter(FILTERS.active).length;
        var count = document.getElementById("count-active");
        count.textContent = active;
        count.hidden = active === 0;
    }
    function loadList() {
        return CMS.api.get("orders").then(function (list) { orders = list; renderTable(); })
            .catch(function (err) { body.innerHTML = '<tr><td colspan="10" class="muted">Could not load orders: ' + fmt.esc(err.message) + "</td></tr>"; });
    }

    document.getElementById("order-filters").addEventListener("click", function (e) {
        var tab = e.target.closest("[data-filter]");
        if (!tab) { return; }
        filter = tab.getAttribute("data-filter");
        this.querySelectorAll(".tab").forEach(function (t) { t.classList.toggle("active", t === tab); });
        renderTable();
    });
    search.addEventListener("input", renderTable);
    body.addEventListener("click", function (e) {
        var tr = e.target.closest("tr[data-id]");
        if (!tr) { return; }
        e.preventDefault();
        open(Number(tr.getAttribute("data-id")));
    });

    /* ======================= detail ======================= */
    function open(id) {
        try { sessionStorage.setItem(STORE, id); } catch (e) { /* ignore */ }
        if (window.location.hash !== "#order") { window.location.hash = "#order"; }
        loadDetail(id);
    }

    function historyTime(o, status) {
        var h = (o.history || []).filter(function (x) { return x.new_status === status; });
        return h.length ? h[h.length - 1].changed_at : null;
    }

    function timeline(o) {
        var steps = [
            { label: "Order placed", when: o.created_at },
            { label: "Paid", when: historyTime(o, "pending") },
            { label: "Courier assigned", when: historyTime(o, "initiated") },
            { label: "In transit", when: historyTime(o, "in_progress") || o.picked_up_at },
            { label: "Delivered", when: o.status === "completed" ? o.completed_at : null }
        ];
        var reached = { awaiting_payment: 0, pending: 1, initiated: 2, in_progress: 3, rto_hold: 3, completed: 4 }[o.status];
        var html = steps.map(function (s, i) {
            var cls = "", node = "";
            if (reached !== undefined && i < reached) { cls = "done"; node = "&#10003;"; }
            else if (reached !== undefined && i === reached) { cls = o.status === "completed" ? "done" : (o.status === "rto_hold" ? "hold" : "current"); node = o.status === "completed" ? "&#10003;" : "&#9679;"; }
            else if (reached === undefined && s.when) { cls = "done"; node = "&#10003;"; }
            var label = (o.status === "rto_hold" && i === 3) ? "On hold – payment due" : s.label;
            return '<li class="' + cls + '"><span class="node">' + node + "</span><span>" + label +
                (s.when && cls ? '<span class="when">' + fmt.dateTime(s.when) + "</span>" : "") + "</span></li>";
        }).join("");
        if (o.status === "cancelled" || o.status === "returned") {
            html += '<li class="problem"><span class="node">&#10005;</span><span>' + S.label(o.status) +
                '<span class="when">' + fmt.dateTime(o.completed_at || historyTime(o, o.status)) + "</span></span></li>";
        }
        return html;
    }

    function card(o) {
        var items = o.items.map(function (i) { return i.quantity + "× " + fmt.esc(i.description); }).join("<br>");
        var weight = fmt.kg(o.weight_kg) + (o.actual_weight_kg !== null && o.actual_weight_kg !== o.weight_kg ? " declared · <strong>" + fmt.kg(o.actual_weight_kg) + " measured</strong>" : "");
        var delivery;
        if (o.status === "completed") { delivery = "<dt>Delivered:</dt><dd>" + fmt.dateTime(o.completed_at) + "</dd>"; }
        else if (o.estimated_delivery) { delivery = "<dt>Estimated delivery:</dt><dd class=\"est\">" + fmt.dateTime(o.estimated_delivery) + " (estimate)</dd>"; }
        else { delivery = "<dt>Delivery:</dt><dd>" + NA + "</dd>"; }
        return '<div class="status-line"><span class="status-dot"></span>' + S.label(o.status) + "</div><dl>" +
            "<dt>Placed:</dt><dd>" + fmt.dateTime(o.created_at) + "</dd>" +
            "<dt>Pick-up:</dt><dd>" + fmt.coord(o.origin.lat, o.origin.lng) + "</dd>" +
            "<dt>Delivery to:</dt><dd>" + fmt.coord(o.dest.lat, o.dest.lng) + "</dd>" +
            "<dt>Distance:</dt><dd>" + fmt.km(o.distance_km) + "</dd>" + delivery +
            "<dt>Products:</dt><dd>" + items + "</dd>" +
            "<dt>Weight:</dt><dd>" + weight + "</dd>" +
            "<dt>Volume:</dt><dd>" + fmt.m3(o.volume_m3) + "</dd>" +
            "<dt>Courier:</dt><dd>" + (o.courier ? fmt.esc(o.courier.name) + " · " + fmt.esc(o.courier.phone) + "<br>" + fmt.esc(o.courier.vehicle) : (o.status === "pending" ? "Waiting for a courier" : NA)) + "</dd>" +
            "</dl>" +
            '<div class="total"><strong>Order total:</strong> ' + fmt.eur(o.price_eur) + (o.rto_fee_eur ? " + " + fmt.eur(o.rto_fee_eur) + " extra fee" : "") + "</div>";
    }

    function actions(o) {
        var html = "";
        if (o.payment_due) {
            var pending = (o.payments || []).filter(function (p) { return p.status === "pending" && p.type === o.payment_due.type; })[0];
            html += '<button type="button" class="btn" data-act="pay">' + (o.payment_due.type === "order" ? "Pay now · " : "Pay extra fee · ") + fmt.eur(o.payment_due.amount) + "</button>";
            if (pending) { html += '<button type="button" class="btn btn-outline" data-act="verify" data-payment="' + pending.payment_id + '">I have paid — check payment</button>'; }
        }
        if (o.has_delivery_code) {
            html += '<a class="btn btn-outline" href="' + CMS.api.url("delivery-codes/" + o.order_id) + '">Download delivery code</a>';
        }
        if (o.status === "awaiting_payment") {
            html += '<button type="button" class="btn btn-outline" data-act="cancel">Cancel order</button>';
        }
        return html;
    }

    function alertBox(o) {
        if (o.status === "awaiting_payment") {
            return '<div class="alert alert-warning"><div class="grow"><strong>Payment needed.</strong> Couriers only see your order after it is paid.</div></div>';
        }
        if (o.status === "rto_hold") {
            return '<div class="alert alert-warning"><div class="grow"><strong>On hold – payment due.</strong> At pick-up the parcel weighed ' + fmt.kg(o.actual_weight_kg) +
                " instead of the declared " + fmt.kg(o.weight_kg) + ". Pay the extra " + fmt.eur(o.rto_fee_eur) +
                " (price difference + return trip) to release it, or it will be returned to the sender.</div></div>";
        }
        if (o.has_delivery_code) {
            return '<div class="alert alert-info"><div class="grow"><strong>Delivery code.</strong> Download the code and give it to the person who will receive the parcel: the courier asks for it at delivery.</div></div>';
        }
        return "";
    }

    function podCard(o) {
        if (!o.pod) {
            return "<h3>Proof of delivery</h3><p class=\"muted mb-0\">" + (o.status === "completed" ? "—" : "Available after the delivery.") + "</p>";
        }
        return "<h3>Proof of delivery</h3>" +
            '<img class="pod-img" alt="e-POD ' + fmt.esc(o.pod.type) + '" src="' + CMS.api.url("jobs/orders/" + o.order_id + "/pod") + '">' +
            '<p class="mb-0 mt-1">' + (o.pod.type === "signature" ? "Signed" : "Photo") + " · received by <strong>" + fmt.esc(o.pod.recipient_name) + "</strong><br>" +
            '<span class="small">' + fmt.dateTime(o.pod.submitted_at) + (o.pod.code_verified ? ' · <span style="color:var(--green)">&#10003; delivery code verified</span>' : "") + "</span></p>";
    }

    function priceCard(o) {
        var p = o.price_breakdown;
        var rows = "<tr><td>Base fee</td><td class=\"num\">" + fmt.eur(p.fee_base) + "</td></tr>" +
            "<tr><td>" + fmt.km(p.distance_km) + " × " + fmt.eur(p.rate_km) + "/km</td><td class=\"num\">" + fmt.eur(p.distance_part) + "</td></tr>" +
            "<tr><td>" + fmt.kg(p.chargeable_kg) + " × " + fmt.eur(p.rate_kg) + "/kg <span class=\"small muted\">(max of " + fmt.kg(p.weight_kg) + " and volumetric " + fmt.kg(p.volumetric_kg) + ")</span></td><td class=\"num\">" + fmt.eur(p.weight_part) + "</td></tr>" +
            '<tr class="total"><td>Order price</td><td class="num">' + fmt.eur(o.price_eur) + "</td></tr>";
        if (o.rto_fee_eur) {
            rows += "<tr><td>Extra fee (real weight " + fmt.kg(o.actual_weight_kg) + " + return trip)</td><td class=\"num\">" + fmt.eur(o.rto_fee_eur) + "</td></tr>";
        }
        var pays = (o.payments || []).map(function (x) {
            return "<li>" + (x.type === "order" ? "Order" : "Extra fee") + " · " + fmt.eur(x.amount) + " · " +
                (x.status === "paid" ? "paid " + fmt.dateTime(x.paid_at) : x.status) + "</li>";
        }).join("");
        return '<h3>Price</h3><div class="quote" style="margin-top:0"><table>' + rows + "</table></div>" +
            (pays ? '<p class="small mb-0 mt-1"><strong>Payments (MockGateway)</strong></p><ul class="small mt-1">' + pays + "</ul>" : "");
    }

    function drawMap(o) {
        if (!trackMap) { trackMap = CMS.maps.create("track-map", { zoom: 12 }); }
        if (!trackMap) { return; }
        CMS.maps.clear(trackMap);
        CMS.maps.pin(trackMap, o.origin.lat, o.origin.lng, "origin", "Pick-up");
        CMS.maps.pin(trackMap, o.dest.lat, o.dest.lng, "dest", "Delivery");
        var done = o.status === "completed", stopped = o.status === "cancelled" || o.status === "returned";
        document.getElementById("od-route-note").textContent = done ? "Route completed" : (stopped ? "Route not completed" : "Planned route");
        CMS.maps.route(trackMap, [[o.origin.lat, o.origin.lng], [o.dest.lat, o.dest.lng]],
            { color: done ? "#2e7d4f" : (stopped ? "#9aa0a6" : "#1f5fa8"), dashed: !done })
            .catch(function () { CMS.maps.fit(trackMap); });
        setTimeout(function () { CMS.maps.refresh(trackMap); }, 80);
    }

    function renderDetail(o) {
        current = o;
        document.getElementById("od-number").textContent = fmt.orderNo(o.order_id);
        document.getElementById("od-badge").innerHTML = S.badge(o.status);
        document.getElementById("od-alert").innerHTML = alertBox(o);
        document.getElementById("od-card").innerHTML = card(o);
        document.getElementById("od-actions").innerHTML = actions(o);
        document.getElementById("od-timeline").innerHTML = timeline(o);
        document.getElementById("od-pod").innerHTML = podCard(o);
        document.getElementById("od-price").innerHTML = priceCard(o);
        drawMap(o);
    }

    function loadDetail(id) {
        if (!id) { window.location.hash = "#orders"; return; }
        wanted = Number(id);
        CMS.api.get("orders/" + id).then(function (o) {
            if (o.order_id === wanted) { renderDetail(o); }
        }).catch(function (err) {
            V.toast(err.message, [], "error");
            window.location.hash = "#orders";
        });
    }

    function refreshAll() {
        loadList();
        if (current) { loadDetail(current.order_id); }
    }

    document.getElementById("od-actions").addEventListener("click", function (e) {
        var btn = e.target.closest("[data-act]");
        if (!btn || !current) { return; }
        var act = btn.getAttribute("data-act");
        btn.disabled = true;
        var done = function () { btn.disabled = false; };

        if (act === "pay") {
            /* open the tab now (before the request) so the browser does not block it as a popup */
            var tab = window.open("", "_blank");
            CMS.api.post("payments", { order_id: current.order_id }).then(function (p) {
                if (p.status === "paid") {
                    if (tab) { tab.close(); }
                    V.toast("Payment confirmed", [p.simulated ? "Simulated payment (no MockGateway key in config.php)." : "Paid with MockGateway."]);
                    refreshAll();
                    return;
                }
                if (tab) { tab.location.href = p.payment_url; } else { window.open(p.payment_url, "_blank"); }
                V.toast("Complete the payment", ["MockGateway opened in a new tab. When you finish, click \"I have paid — check payment\"."]);
                refreshAll();
            }).catch(function (err) { if (tab) { tab.close(); } V.toast(err.message, [], "error"); }).then(done);
        } else if (act === "verify") {
            CMS.api.post("payments/" + btn.getAttribute("data-payment") + "/verify").then(function (p) {
                if (p.status === "paid") { V.toast("Payment confirmed", ["Thank you!"]); }
                else if (p.status === "failed") { V.toast("Payment failed", ["Try again with \"Pay now\"."], "error"); }
                else { V.toast("Not paid yet", ["MockGateway says: " + (p.gateway_status || "pending")]); }
                refreshAll();
            }).catch(function (err) { V.toast(err.message, [], "error"); }).then(done);
        } else if (act === "cancel") {
            if (!window.confirm("Cancel this order?")) { done(); return; }
            CMS.api.post("orders/" + current.order_id + "/cancel").then(function () {
                V.toast("Order cancelled", []);
                refreshAll();
            }).catch(function (err) { V.toast(err.message, [], "error"); }).then(done);
        }
    });

    /* new order placed on the Place Order view → open it */
    document.addEventListener("cms:orders", function (e) {
        loadList();
        if (e.detail && e.detail.open) { open(e.detail.open); }
    });

    function onHash() {
        if (window.location.hash === "#order") {
            var stored = null;
            try { stored = Number(sessionStorage.getItem(STORE)); } catch (e) { /* ignore */ }
            loadDetail(stored || (current && current.order_id));
        } else if (window.location.hash === "#orders" || window.location.hash === "") {
            loadList();
        }
    }
    window.addEventListener("hashchange", onHash);

    CMS.session.ready.then(function () {
        loadList();
        if (window.location.hash === "#order") { onHash(); }
        /* follow active orders: refresh every 20 s while the page is open */
        setInterval(function () {
            if (document.hidden) { return; }
            if (window.location.hash === "#order" && current && S.isActive(current.status)) { loadDetail(current.order_id); }
            else if (window.location.hash !== "#order") { loadList(); }
        }, 20000);
    });
})();
