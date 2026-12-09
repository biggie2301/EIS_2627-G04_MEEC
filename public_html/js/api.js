/* ==========================================================================
   CMS — API helper (loaded by every page, before the page's own script)
   --------------------------------------------------------------------------
   The pages never touch the database: they call the PHP API with fetch()
   and get JSON back. Use these helpers instead of calling fetch() directly:

       CMS.api.get("orders")                          GET    api/orders
       CMS.api.post("products", { description: … })   POST   api/products
       CMS.api.patch("orders/1004/status", { … })     PATCH  api/orders/1004/status
       CMS.api.del("products/7")                      DELETE api/products/7
       CMS.api.upload("orders/1004/pod", formData)    POST with files (FormData)

   Each one returns a Promise with the JSON data. If the API answers with an
   error, the Promise is rejected with an Error that has:
       err.message  the text to show the user
       err.status   the HTTP status (401, 403, 422, …)
       err.fields   { fieldName: "message" } for form errors (422)

       CMS.api.get("orders")
           .then(function (orders) { … })
           .catch(function (err) { alert(err.message); });

   This file also shows a warning banner when a page is opened directly from
   the disk (file:///…) instead of through Apache (http://localhost/…).
   ========================================================================== */
(function () {
    "use strict";

    var CMS = window.CMS = window.CMS || {};
    var BASE = "api/";          /* pages are in public_html/, the API in public_html/api/ */

    function request(method, path, body, isForm) {
        var options = {
            method: method,
            credentials: "same-origin",        /* send the session cookie */
            headers: { "Accept": "application/json" }
        };
        if (body !== undefined && body !== null) {
            if (isForm) {
                options.body = body;           /* FormData: the browser sets the content type */
            } else {
                options.headers["Content-Type"] = "application/json";
                options.body = JSON.stringify(body);
            }
        }
        return fetch(BASE + String(path).replace(/^\/+/, ""), options)
            .catch(function () {
                throw apiError("Cannot reach the server. Is Apache running in XAMPP?", 0);
            })
            .then(function (res) {
                return res.text().then(function (text) {
                    var data = null;
                    if (text) {
                        try { data = JSON.parse(text); }
                        catch (e) { throw apiError("The server sent an invalid answer (" + res.status + ")", res.status); }
                    }
                    if (!res.ok) {
                        throw apiError((data && data.error) || ("Request failed (" + res.status + ")"), res.status, data && data.fields);
                    }
                    return data;
                });
            });
    }

    function apiError(message, status, fields) {
        var err = new Error(message);
        err.status = status;
        err.fields = fields || {};
        return err;
    }

    CMS.api = {
        get: function (path) { return request("GET", path); },
        post: function (path, body) { return request("POST", path, body || {}); },
        put: function (path, body) { return request("PUT", path, body || {}); },
        patch: function (path, body) { return request("PATCH", path, body || {}); },
        del: function (path) { return request("DELETE", path); },
        upload: function (path, formData) { return request("POST", path, formData, true); },
        /* URL of a file served by the API (e.g. an e-POD photo) for <img src> or <a href> */
        url: function (path) { return BASE + String(path).replace(/^\/+/, ""); }
    };

    /* ----------------------------------------------------------------------
       Warning when the page was opened from the disk (file:///...).
       PHP only runs through Apache, so the data, the login and the map
       tiles would not work. */
    if (window.location.protocol === "file:") {
        document.addEventListener("DOMContentLoaded", function () {
            var bar = document.createElement("div");
            bar.setAttribute("role", "alert");
            bar.style.cssText = "position:sticky;top:0;z-index:5000;background:#b3261e;color:#fff;" +
                "padding:12px 18px;font:600 15px/1.4 Barlow,Arial,sans-serif;text-align:center";
            bar.innerHTML = "This page was opened directly from the disk, so the app cannot work. " +
                "Start Apache and MySQL in XAMPP and open " +
                "<u>http://localhost/EIS_2627-G04_MEEC/public_html/</u> (see README).";
            document.body.insertBefore(bar, document.body.firstChild);
        });
    }
})();
