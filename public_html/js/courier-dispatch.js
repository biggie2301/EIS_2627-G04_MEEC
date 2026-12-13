/* ==========================================================================
   CMS — Courier page: dispatch offers (WP3)
   --------------------------------------------------------------------------
   Every 5 seconds the page asks GET api/dispatch/offers. When the dispatch
   queue offers an order to this courier (nearest free courier), a box shows
   the job with a 60-second countdown:
     Accept  → POST api/dispatch/offers/{id}/accept  (the order joins a route)
     Decline → POST api/dispatch/offers/{id}/decline (offered to the next courier)
   If the time runs out, the server gives the order to the next courier.
   ========================================================================== */
(function () {
    "use strict";

    var fmt = CMS.fmt, V = window.CMSValidate;
    var box = document.getElementById("offer-box");
    var offer = null, timer = null, total = 60;

    function hide() {
        box.hidden = true;
        offer = null;
        clearInterval(timer);
    }

    function show(o) {
        offer = o;
        total = Math.max(o.seconds_left, 1);
        var left = o.seconds_left;
        box.innerHTML =
            '<h3 id="offer-title">New job offered to you</h3>' +
            '<p class="small muted mb-0">You are the nearest free courier (' + fmt.km(o.pickup_km) + " to the pick-up).</p>" +
            '<div class="row between"><span class="count" id="offer-left">' + left + 's</span><strong>' + fmt.eur(o.price_eur) + "</strong></div>" +
            '<div class="bar"><span id="offer-bar" style="width:100%"></span></div>' +
            '<p class="small mb-0">Order <code>' + fmt.orderNo(o.order_id) + "</code> · trip " + fmt.km(o.distance_km) + " · " + fmt.kg(o.weight_kg) + " · " + fmt.m3(o.volume_m3) + "</p>" +
            '<div class="form-actions"><button type="button" class="btn btn-outline" data-offer="decline">Decline</button><button type="button" class="btn" data-offer="accept">Accept</button></div>';
        box.hidden = false;
        clearInterval(timer);
        timer = setInterval(function () {
            left -= 1;
            var el = document.getElementById("offer-left");
            if (el) { el.textContent = Math.max(left, 0) + "s"; }
            var bar = document.getElementById("offer-bar");
            if (bar) { bar.style.width = Math.max(0, left / total * 100) + "%"; }
            if (left <= 0) {
                hide();
                V.toast("Offer expired", ["The job was passed to the next courier."]);
                CMS.courier && CMS.courier.refresh();
            }
        }, 1000);
    }

    function poll() {
        if (document.hidden) { return; }
        CMS.api.get("dispatch/offers").then(function (offers) {
            if (!offers.length) { if (offer) { hide(); } return; }
            if (!offer || offer.offer_id !== offers[0].offer_id) { show(offers[0]); }
        }).catch(function () { /* ignore: next poll */ });
    }

    box.addEventListener("click", function (e) {
        var b = e.target.closest("[data-offer]");
        if (!b || !offer) { return; }
        var accept = b.getAttribute("data-offer") === "accept";
        var id = offer.offer_id, orderId = offer.order_id;
        hide();
        CMS.api.post("dispatch/offers/" + id + "/" + (accept ? "accept" : "decline"))
            .then(function () {
                V.toast(accept ? "Job accepted" : "Job declined", [accept ? "Order " + fmt.orderNo(orderId) + " is in your current job." : "It goes to the next nearest free courier (or waits in Available Jobs)."]);
                CMS.courier && CMS.courier.refresh();
                if (accept) { window.location.hash = "#current"; }
            })
            .catch(function (err) { V.toast(err.message, [], "error"); CMS.courier && CMS.courier.refresh(); });
    });

    CMS.session.ready.then(function (user) {
        if (user.account_status !== "approved") { return; }      /* not validated: no offers */
        poll();
        setInterval(poll, 5000);
    });
})();
