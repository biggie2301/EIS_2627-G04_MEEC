/* ==========================================================================
   CMS — formatting helpers (loaded by every page after api.js)
   --------------------------------------------------------------------------
   One place for how values are shown, so all pages look the same:
       CMS.fmt.esc('<b>')                 → "&lt;b&gt;"  (always escape data from the API
                                             before putting it in innerHTML)
       CMS.fmt.date("2026-12-02 09:00:00")     → "02/dec/2026"
       CMS.fmt.dateTime("2026-12-02 09:00:00") → "02/dec/2026 09:00h"
       CMS.fmt.num(2.5)        → "2,5"        CMS.fmt.kg(24)      → "24 kg"
       CMS.fmt.m3(0.012)       → "0,012 m³"   CMS.fmt.km(6.74)    → "6,7 km"
       CMS.fmt.eur(11.1)       → "11,10€"     CMS.fmt.orderNo(1004) → "000001004"
       CMS.fmt.coord(41.1778, -8.5979)   → "41.177800, -8.597900"
       CMS.fmt.initials("Carla Rodrigues") → "CR"
   Dates from the API come in MySQL format "YYYY-MM-DD HH:MM:SS".
   ========================================================================== */
(function () {
    "use strict";

    var CMS = window.CMS = window.CMS || {};
    var MONTHS = ["jan", "feb", "mar", "apr", "may", "jun", "jul", "aug", "sep", "oct", "nov", "dec"];

    function toDate(value) {
        if (!value) { return null; }
        if (value instanceof Date) { return value; }
        var s = String(value);
        var d = new Date(s.length === 10 ? s + "T00:00:00" : s.replace(" ", "T"));
        return isNaN(d) ? null : d;
    }
    function pad(n, size) { n = String(n); while (n.length < (size || 2)) { n = "0" + n; } return n; }
    function num(value, decimals) {
        if (value === null || value === undefined || value === "") { return "—"; }
        var n = Number(value);
        if (isNaN(n)) { return String(value); }
        var s = decimals === undefined ? String(Math.round(n * 1000) / 1000) : n.toFixed(decimals);
        return s.replace(".", ",");
    }

    CMS.fmt = {
        esc: function (text) {
            if (text === null || text === undefined) { return ""; }
            return String(text).replace(/[&<>"']/g, function (c) {
                return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c];
            });
        },
        toDate: toDate,
        date: function (value) {
            var d = toDate(value);
            return d ? pad(d.getDate()) + "/" + MONTHS[d.getMonth()] + "/" + d.getFullYear() : "—";
        },
        dateTime: function (value) {
            var d = toDate(value);
            return d ? CMS.fmt.date(d) + " " + pad(d.getHours()) + ":" + pad(d.getMinutes()) + "h" : "—";
        },
        /* whole days from today until the date (negative = in the past) */
        daysUntil: function (value) {
            var d = toDate(value);
            if (!d) { return null; }
            var today = new Date(); today.setHours(0, 0, 0, 0);
            var day = new Date(d); day.setHours(0, 0, 0, 0);
            return Math.round((day - today) / 86400000);
        },
        num: num,
        kg: function (v) { return num(v) + " kg"; },
        m3: function (v) { return num(v) + " m³"; },
        km: function (v) { return num(v, 1) + " km"; },
        eur: function (v) { return num(v, 2) + "€"; },
        orderNo: function (id) { return pad(id, 9); },
        userNo: function (id) { return pad(id, 6); },
        coord: function (lat, lng) { return Number(lat).toFixed(6) + ", " + Number(lng).toFixed(6); },
        initials: function (name) {
            return String(name || "?").trim().split(/\s+/).filter(Boolean)
                .map(function (w, i, a) { return (i === 0 || i === a.length - 1) ? w.charAt(0) : ""; })
                .join("").toUpperCase();
        }
    };
})();
