/* ==========================================================================
   CMS — order statuses (one place for every page)
   --------------------------------------------------------------------------
   Each database status (orders.status) has ONE label, colour and timeline
   step here, so the client, courier, staff and admin pages always show the
   same name for the same status.

     tone  → badge colour (classes in css/base.css)
             neutral = grey   waiting, nothing happening yet
             info    = blue   moving forward
             success = green  finished well
             warning = amber  the client must act (pay)
             danger  = red    ended badly
     step  → position in the order timeline (0 = placed … 4 = delivered);
             null = not part of the normal flow
     active → the order is still running (shown first in lists)

   Usage:
       CMS.status.label("in_progress")       → "In transit"
       CMS.status.badge("rto_hold")          → '<span class="badge badge-warning">On hold – payment due</span>'
       CMS.status.isActive("pending")        → true
   ========================================================================== */
(function () {
    "use strict";

    var CMS = window.CMS = window.CMS || {};

    var STATUS = {
        awaiting_payment: { label: "Awaiting payment",      tone: "warning", step: 0,    active: true },
        pending:          { label: "Waiting for courier",   tone: "neutral", step: 1,    active: true },
        initiated:        { label: "Courier assigned",      tone: "info",    step: 2,    active: true },
        in_progress:      { label: "In transit",            tone: "info",    step: 3,    active: true },
        rto_hold:         { label: "On hold – payment due", tone: "warning", step: 3,    active: true },
        completed:        { label: "Delivered",             tone: "success", step: 4,    active: false },
        returned:         { label: "Returned to sender",    tone: "danger",  step: null, active: false },
        cancelled:        { label: "Cancelled",             tone: "danger",  step: null, active: false }
    };

    /* Steps of the order timeline (detail page) */
    var TIMELINE = ["Order placed", "Paid", "Courier assigned", "In transit", "Delivered"];

    function info(status) {
        return STATUS[status] || { label: String(status || "Unknown"), tone: "neutral", step: null, active: false };
    }

    function escapeHtml(text) {
        return String(text).replace(/[&<>"']/g, function (c) {
            return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c];
        });
    }

    CMS.status = {
        all: STATUS,
        timeline: TIMELINE,
        info: info,
        label: function (status) { return info(status).label; },
        tone: function (status) { return info(status).tone; },
        isActive: function (status) { return info(status).active; },
        badge: function (status) {
            var s = info(status);
            return '<span class="badge badge-' + s.tone + '">' + escapeHtml(s.label) + "</span>";
        }
    };
})();
