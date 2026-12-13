/* ==========================================================================
   CMS — Courier page: Available Jobs, Current Job, Past Jobs
   --------------------------------------------------------------------------
   Available Jobs  GET api/jobs/available — paid orders, nearest pickup first.
                   Select several + a vehicle → POST api/jobs/accept (route
                   pooling, WP2: the server checks the vehicle type capacity).
   Current Job     GET api/jobs/current — the active route, its orders and the
                   multi-stop road route on the map (OSRM, WP2).
                   Per order: pick up with the real weight (WP4, may put the
                   order on Return-to-Origin hold), deliver with e-POD +
                   delivery code (WP5), cancel, or return to sender.
   Past Jobs       GET api/jobs/past.
   ========================================================================== */
(function () {
    "use strict";

    var fmt = CMS.fmt, V = window.CMSValidate, S = CMS.status;
    var state = { available: null, current: null, selected: {} };
    var navMap = null;

    function setCount(id, n) {
        var el = document.getElementById(id);
        el.textContent = n;
        el.hidden = !n;
    }

    /* ======================= Available jobs ======================= */
    var vehicleSelect = document.getElementById("vehicle-select");

    function jobCard(o, offered) {
        var checked = state.selected[o.order_id] ? " checked" : "";
        return '<article class="job-card' + (checked ? " selected" : "") + (offered ? " offered" : "") + '" data-id="' + o.order_id + '">' +
            '<div class="job-main">' +
            '<div class="distance"><b>Pick-up:</b> ' + fmt.km(o.pickup_distance_km) + ' away · trip ' + fmt.km(o.distance_km) + "</div>" +
            "<div>Order number: #" + fmt.orderNo(o.order_id) + (o.attempt > 1 ? " · attempt " + o.attempt : "") + "</div>" +
            "<div>Latitude: " + o.origin.lat.toFixed(6) + "<br>Longitude: " + o.origin.lng.toFixed(6) + "</div>" +
            '<div class="arrow" aria-label="to">&#10230;</div>' +
            "<div>Latitude: " + o.dest.lat.toFixed(6) + "<br>Longitude: " + o.dest.lng.toFixed(6) + "</div>" +
            '<div class="center">' + (o.items || "?") + " item(s)</div>" +
            '<div class="center"><b>Volume:</b> ' + fmt.m3(o.volume_m3) + "</div>" +
            "<div><b>Weight:</b> " + fmt.kg(o.weight_kg) + "</div>" +
            '<div class="center">Vehicle type: ' + fmt.esc(o.min_vehicle || "—") + "+</div>" +
            '<label class="job-select"><input type="checkbox" data-select="' + o.order_id + '"' + checked + "> Add to route</label>" +
            '<div class="price">' + fmt.eur(o.price_eur) + "</div></div>" +
            '<div class="job-actions">' +
            '<button type="button" class="icon-btn" title="Hide this job" data-hide="' + o.order_id + '" aria-label="Hide job ' + fmt.orderNo(o.order_id) + '"><svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"><path d="M7 7 L25 25 M25 7 L7 25"/></svg></button><hr>' +
            '<button type="button" class="icon-btn" title="Accept this job" data-accept="' + o.order_id + '" aria-label="Accept job ' + fmt.orderNo(o.order_id) + '"><svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M6 17 L13 24 L26 9"/></svg></button>' +
            "</div></article>";
    }

    function capacityLimits() {
        var a = state.available;
        if (!a) { return null; }
        if (a.active_route) {
            return { w: a.active_route.max_weight_kg, v: a.active_route.max_volume_m3, usedW: a.active_route.load_weight_kg, usedV: a.active_route.load_volume_m3 };
        }
        var veh = a.vehicles.filter(function (v) { return String(v.vehicle_id) === vehicleSelect.value; })[0];
        return veh ? { w: veh.max_weight_kg, v: veh.max_volume_m3, usedW: 0, usedV: 0 } : null;
    }

    function updateCapacity() {
        var a = state.available;
        var sel = a ? a.orders.filter(function (o) { return state.selected[o.order_id]; }) : [];
        var w = sel.reduce(function (s, o) { return s + o.weight_kg; }, 0);
        var v = sel.reduce(function (s, o) { return s + o.volume_m3; }, 0);
        var lim = capacityLimits();
        document.getElementById("sel-count").textContent = sel.length;
        if (!lim) {
            document.getElementById("cap-w-text").textContent = fmt.kg(w);
            document.getElementById("cap-v-text").textContent = fmt.m3(v);
            return;
        }
        var tw = lim.usedW + w, tv = lim.usedV + v;
        var pw = Math.min(100, tw / lim.w * 100), pv = Math.min(100, tv / lim.v * 100);
        document.getElementById("cap-w-text").textContent = fmt.num(tw, 1) + " / " + fmt.kg(lim.w);
        document.getElementById("cap-v-text").textContent = fmt.num(tv, 3) + " / " + fmt.m3(lim.v);
        var bw = document.getElementById("cap-w"), bv = document.getElementById("cap-v");
        bw.style.width = pw + "%"; bv.style.width = pv + "%";
        bw.style.background = tw > lim.w ? "var(--danger)" : ""; bv.style.background = tv > lim.v ? "var(--danger)" : "";
        document.getElementById("cap-note").textContent = (tw > lim.w || tv > lim.v) ? "over capacity" : (lim.usedW ? "incl. current route" : "");
    }

    function renderAvailable(a) {
        state.available = a;
        var list = document.getElementById("jobs-list");
        var alertBox = document.getElementById("jobs-alert");
        setCount("count-jobs", a.orders.length);
        document.getElementById("jobs-subtitle").textContent = a.orders.length + " available order(s) · your position: " + a.location.source;

        /* vehicle selector */
        if (a.active_route) {
            vehicleSelect.innerHTML = '<option value="' + a.active_route.vehicle_id + '">' + fmt.esc(a.active_route.vehicle) + " — route #" + a.active_route.route_id + "</option>";
            vehicleSelect.disabled = true;
        } else {
            var prev = vehicleSelect.value;
            vehicleSelect.disabled = false;
            vehicleSelect.innerHTML = a.vehicles.map(function (v) {
                return '<option value="' + v.vehicle_id + '"' + (v.eligible ? "" : " disabled") + ">" +
                    fmt.esc(v.type_name + " · " + v.model + " (" + v.license_plate + ")") + " — " +
                    (v.eligible ? "max " + fmt.kg(v.max_weight_kg) + " / " + fmt.m3(v.max_volume_m3) : fmt.esc(v.not_eligible_because.join(", "))) + "</option>";
            }).join("") || "<option value=\"\">No vehicles — register one in My Vehicles</option>";
            var firstOk = a.vehicles.filter(function (v) { return v.eligible; })[0];
            if (prev && a.vehicles.some(function (v) { return String(v.vehicle_id) === prev && v.eligible; })) { vehicleSelect.value = prev; }
            else if (firstOk) { vehicleSelect.value = firstOk.vehicle_id; }
        }

        var alerts = "";
        if (!a.can_accept) {
            alerts += '<div class="alert alert-warning"><div class="grow"><strong>Account waiting for validation</strong>Our staff must validate your account before you can accept jobs. Meanwhile, register your vehicles.</div></div>';
        }
        if (a.active_route) {
            alerts += '<div class="alert alert-info"><div class="grow"><strong>Single active route</strong>You have route #' + a.active_route.route_id +
                ' in progress. Jobs you accept are added to it (route pooling) as long as they fit the vehicle. <a href="#current">Open current job</a></div></div>';
        }
        alertBox.innerHTML = alerts;

        Object.keys(state.selected).forEach(function (id) {
            if (!a.orders.some(function (o) { return String(o.order_id) === id; })) { delete state.selected[id]; }
        });
        var hidden = JSON.parse(sessionStorage.getItem("cms_hidden_jobs") || "[]");
        var shown = a.orders.filter(function (o) { return hidden.indexOf(o.order_id) < 0; });
        list.innerHTML = shown.length ? shown.map(function (o) { return jobCard(o, false); }).join("")
            : '<div class="card"><p class="muted mb-0">No available orders right now.' + (hidden.length ? ' <a href="#" data-unhide>Show hidden jobs</a>' : "") + "</p></div>";
        updateCapacity();
    }

    function loadAvailable() {
        return CMS.api.get("jobs/available").then(renderAvailable).catch(function (err) {
            document.getElementById("jobs-list").innerHTML = '<p class="muted">Could not load jobs: ' + fmt.esc(err.message) + "</p>";
        });
    }

    function accept(ids) {
        return CMS.api.post("jobs/accept", { order_ids: ids, vehicle_id: Number(vehicleSelect.value) || null })
            .then(function (res) {
                state.selected = {};
                V.toast("Job" + (ids.length > 1 ? "s" : "") + " accepted", ["Route #" + res.route_id + " · " + ids.map(fmt.orderNo).join(", "), "The client received the delivery code."]);
                refreshAll();
                window.location.hash = "#current";
            })
            .catch(function (err) { V.toast(err.message, [], "error"); });
    }

    document.getElementById("jobs-list").addEventListener("click", function (e) {
        var acc = e.target.closest("[data-accept]"), hide = e.target.closest("[data-hide]"), unhide = e.target.closest("[data-unhide]");
        if (acc) { accept([Number(acc.getAttribute("data-accept"))]); }
        if (hide) {
            var hidden = JSON.parse(sessionStorage.getItem("cms_hidden_jobs") || "[]");
            hidden.push(Number(hide.getAttribute("data-hide")));
            sessionStorage.setItem("cms_hidden_jobs", JSON.stringify(hidden));
            renderAvailable(state.available);
        }
        if (unhide) { e.preventDefault(); sessionStorage.removeItem("cms_hidden_jobs"); renderAvailable(state.available); }
    });
    document.getElementById("jobs-list").addEventListener("change", function (e) {
        var cb = e.target.closest("[data-select]");
        if (!cb) { return; }
        state.selected[cb.getAttribute("data-select")] = cb.checked;
        if (!cb.checked) { delete state.selected[cb.getAttribute("data-select")]; }
        cb.closest(".job-card").classList.toggle("selected", cb.checked);
        updateCapacity();
    });
    vehicleSelect.addEventListener("change", updateCapacity);
    document.getElementById("accept-selected").addEventListener("click", function () {
        var ids = Object.keys(state.selected).map(Number);
        if (!ids.length) { V.toast("Select at least one job", ["Tick \"Add to route\" on the jobs you want."]); return; }
        accept(ids);
    });

    /* ======================= Current job ======================= */
    function stopCard(o) {
        var actions = "";
        if (o.status === "initiated") {
            actions = '<div class="weigh"><label class="small" for="w-' + o.order_id + '">Real weight at pick-up (kg)</label>' +
                '<input id="w-' + o.order_id + '" inputmode="decimal" placeholder="' + fmt.num(o.weight_kg) + '" value="' + fmt.num(o.weight_kg) + '">' +
                '<button type="button" class="btn btn-sm" data-pickup="' + o.order_id + '">Picked up &rarr; In transit</button>' +
                '<button type="button" class="btn btn-outline btn-sm" data-cancel="' + o.order_id + '">Cancel job</button></div>' +
                '<p class="small muted mt-1 mb-0">If the parcel weighs more than declared, it goes on Return-to-Origin hold until the client pays the difference (WP4).</p>';
        } else if (o.status === "in_progress") {
            actions = '<div class="row mt-2"><button type="button" class="btn btn-sm" data-deliver="' + o.order_id + '">Deliver (e-POD + code)</button>' +
                '<button type="button" class="btn btn-outline btn-sm" data-cancel="' + o.order_id + '">Cancel job</button></div>';
        } else if (o.status === "rto_hold") {
            actions = '<div class="alert alert-warning mt-1 mb-0"><div class="grow"><strong>Return-to-Origin hold</strong>Real weight ' + fmt.kg(o.actual_weight_kg) +
                " (declared " + fmt.kg(o.weight_kg) + "). Waiting for the client to pay " + fmt.eur(o.rto_fee_eur) + ".</div></div>" +
                '<div class="row mt-1"><button type="button" class="btn btn-outline btn-sm" data-return="' + o.order_id + '">Client did not pay — return to sender</button></div>';
        }
        return '<div class="stop st-' + o.status + '">' +
            "<h4>Order #" + fmt.orderNo(o.order_id) + " " + S.badge(o.status) + "</h4>" +
            '<div class="small">Pick-up: ' + fmt.coord(o.origin.lat, o.origin.lng) + "<br>Delivery: " + fmt.coord(o.dest.lat, o.dest.lng) + "</div>" +
            '<div class="small muted">' + (o.items || "?") + " item(s) · " + fmt.kg(o.actual_weight_kg !== null ? o.actual_weight_kg : o.weight_kg) +
            " · " + fmt.m3(o.volume_m3) + " · " + fmt.km(o.distance_km) + " · Client: " + fmt.esc(o.client_name) + " (" + fmt.esc(o.client_phone) + ")</div>" +
            actions + "</div>";
    }

    function renderCurrent(c) {
        state.current = c;
        var box = document.getElementById("cur-orders");
        if (!c.route) {
            setCount("count-current", 0);
            document.getElementById("cur-subtitle").textContent = "No active route.";
            document.getElementById("cur-capacity").innerHTML = "";
            box.innerHTML = '<div class="card"><p class="mb-0">You have no active job. <a href="#jobs">See the available jobs</a>.</p></div>';
            drawNav(null);
            return;
        }
        var r = c.route;
        setCount("count-current", r.open_orders);
        document.getElementById("cur-subtitle").textContent = "Route #" + r.route_id + " · " + c.orders.length + " order(s) · " + r.vehicle;
        var pw = Math.min(100, r.load_weight_kg / r.max_weight_kg * 100), pv = Math.min(100, r.load_volume_m3 / r.max_volume_m3 * 100);
        document.getElementById("cur-capacity").innerHTML =
            '<div class="stepper" aria-label="Route status"><div class="s done">Initiated</div><div class="s ' + (r.status === "in_progress" ? "current" : "") + '">In Progress</div><div class="s">Completed</div></div>' +
            '<div class="card mb-2"><div class="capacity">' +
            '<div class="capline small"><span>Load · weight</span><span>' + fmt.num(r.load_weight_kg, 1) + " / " + fmt.kg(r.max_weight_kg) + '</span></div><div class="capbar"><span style="width:' + pw + '%"></span></div>' +
            '<div class="capline small"><span>Load · volume</span><span>' + fmt.num(r.load_volume_m3, 3) + " / " + fmt.m3(r.max_volume_m3) + '</span></div><div class="capbar"><span style="width:' + pv + '%"></span></div>' +
            '<p class="small muted mb-0">You can add more jobs to this route from Available Jobs while they fit the vehicle (route pooling).</p></div></div>';
        box.innerHTML = c.orders.map(stopCard).join("");
        drawNav(c);
    }

    function drawNav(c) {
        if (!navMap) { navMap = CMS.maps.create("nav-map", { zoom: 12 }); }
        if (!navMap) { return; }
        CMS.maps.clear(navMap);
        var info = document.getElementById("nav-info");
        if (!c || !c.stops || c.stops.length < 2) {
            var loc = (c && c.location) || { lat: CMS.maps.FEUP[0], lng: CMS.maps.FEUP[1] };
            CMS.maps.pin(navMap, loc.lat, loc.lng, "feup", "You");
            CMS.maps.fit(navMap);
            info.textContent = "";
            return;
        }
        c.stops.forEach(function (s) {
            CMS.maps.pin(navMap, s.lat, s.lng, s.kind === "start" ? "feup" : (s.kind === "pickup" ? "origin" : "dest"), s.label);
        });
        CMS.maps.route(navMap, c.stops.map(function (s) { return [s.lat, s.lng]; }), { color: "#1f5fa8" })
            .then(function (r) {
                info.textContent = (c.stops.length - 1) + " stops · " + fmt.km(r.distance_km) + " · ~" + r.duration_min + " min" + (r.source === "osrm" ? " (OSRM)" : " (estimate)");
            })
            .catch(function () { CMS.maps.fit(navMap); });
        setTimeout(function () { CMS.maps.refresh(navMap); }, 80);
    }

    function loadCurrent() {
        return CMS.api.get("jobs/current").then(renderCurrent).catch(function (err) {
            document.getElementById("cur-orders").innerHTML = '<p class="muted">Could not load: ' + fmt.esc(err.message) + "</p>";
        });
    }

    document.getElementById("cur-orders").addEventListener("click", function (e) {
        var b = e.target.closest("button");
        if (!b) { return; }
        var id;
        if ((id = b.getAttribute("data-pickup"))) {
            var w = document.getElementById("w-" + id).value.replace(",", ".");
            CMS.api.post("jobs/orders/" + id + "/pickup", { actual_weight_kg: w }).then(function (c) {
                var o = c.orders.filter(function (x) { return String(x.order_id) === id; })[0];
                if (o && o.status === "rto_hold") { V.toast("Return-to-Origin hold", ["The parcel is heavier than declared. The client must pay " + fmt.eur(o.rto_fee_eur) + " before you continue."], "error"); }
                else { V.toast("Picked up", ["Order " + fmt.orderNo(id) + " is in transit."]); }
                renderCurrent(c);
            }).catch(function (err) { V.toast(err.message, [], "error"); });
        } else if ((id = b.getAttribute("data-cancel"))) {
            var reason = window.prompt("Why are you cancelling this job? (it goes back to the available jobs)", "Recipient absent");
            if (reason === null) { return; }
            CMS.api.post("jobs/orders/" + id + "/cancel", { reason: reason }).then(function (c) {
                V.toast("Job cancelled", ["Order " + fmt.orderNo(id) + " is available to other couriers again."]);
                renderCurrent(c); loadAvailable();
            }).catch(function (err) { V.toast(err.message, [], "error"); });
        } else if ((id = b.getAttribute("data-return"))) {
            if (!window.confirm("Return this parcel to the sender? The order ends as \"Returned to sender\".")) { return; }
            CMS.api.post("jobs/orders/" + id + "/return").then(function (c) {
                V.toast("Returned to sender", [fmt.orderNo(id)]);
                renderCurrent(c); loadPast();
            }).catch(function (err) { V.toast(err.message, [], "error"); });
        } else if ((id = b.getAttribute("data-deliver"))) {
            openPod(id);
        }
    });

    /* ---------- e-POD form (signature pad or photo) + delivery code ---------- */
    var podForm = document.getElementById("pod-form");
    var pad = document.getElementById("sig-pad");
    var ctx = pad.getContext("2d");
    var drawing = false, signed = false, podOrder = null;

    function resizePad() {
        var rect = pad.getBoundingClientRect();
        if (!rect.width) { return; }
        pad.width = rect.width; pad.height = rect.height;
        ctx.lineWidth = 2.5; ctx.lineCap = "round"; ctx.strokeStyle = "#1d2a5c";
        ctx.fillStyle = "#fff"; ctx.fillRect(0, 0, pad.width, pad.height);
        signed = false;
    }
    function point(e) {
        var r = pad.getBoundingClientRect();
        return { x: e.clientX - r.left, y: e.clientY - r.top };
    }
    pad.addEventListener("pointerdown", function (e) { drawing = true; var p = point(e); ctx.beginPath(); ctx.moveTo(p.x, p.y); pad.setPointerCapture(e.pointerId); });
    pad.addEventListener("pointermove", function (e) { if (!drawing) { return; } var p = point(e); ctx.lineTo(p.x, p.y); ctx.stroke(); signed = true; });
    pad.addEventListener("pointerup", function () { drawing = false; });
    document.getElementById("sig-clear").addEventListener("click", resizePad);
    document.getElementById("pod-photo").addEventListener("change", function () {
        var img = document.getElementById("photo-preview"), file = this.files[0];
        img.hidden = !file;
        if (file) { img.src = URL.createObjectURL(file); }
    });
    document.getElementById("pod-cancel").addEventListener("click", function () { podForm.hidden = true; });

    function openPod(id) {
        podOrder = id;
        podForm.reset();
        document.getElementById("photo-preview").hidden = true;
        document.getElementById("pod-order").textContent = fmt.orderNo(id);
        podForm.hidden = false;
        setTimeout(resizePad, 30);
        podForm.scrollIntoView({ behavior: "smooth", block: "start" });
    }

    podForm.cmsOnValid = function () {
        var photo = document.getElementById("pod-photo").files[0];
        var sigErr = document.getElementById("sig-error");
        sigErr.textContent = "";
        if (!signed && !photo) {
            sigErr.textContent = "The recipient must sign, or add a delivery photo";
            V.toast("Proof of delivery missing", ["Ask the recipient to sign, or take a delivery photo."], "error");
            return;
        }
        var data = new FormData();
        data.append("recipient_name", document.getElementById("pod-name").value.trim());
        data.append("delivery_code", document.getElementById("pod-code").value.trim());
        if (photo) { data.append("photo", photo); } else { data.append("signature", pad.toDataURL("image/png")); }
        CMS.api.upload("jobs/orders/" + podOrder + "/deliver", data)
            .then(function (c) {
                podForm.hidden = true;
                V.toast("Delivered", ["Order " + fmt.orderNo(podOrder) + " completed with e-POD and code."]);
                renderCurrent(c); loadPast();
            })
            .catch(function (err) {
                if (err.fields && err.fields.signature) { sigErr.textContent = err.fields.signature; }
                V.serverErrors(podForm, err, { recipient_name: "pod-name", delivery_code: "pod-code", photo: "pod-photo" });
            });
    };

    /* ======================= Past jobs ======================= */
    function loadPast() {
        return CMS.api.get("jobs/past").then(function (p) {
            document.getElementById("past-count").textContent = p.kpis.deliveries;
            document.getElementById("past-km").textContent = fmt.km(p.kpis.distance_km);
            document.getElementById("past-value").textContent = fmt.eur(p.kpis.value_eur);
            document.getElementById("past-body").innerHTML = p.orders.map(function (o) {
                return "<tr><td><code>" + fmt.orderNo(o.order_id) + "</code><br>" + S.badge(o.status) + "</td><td>#" + o.route_id + "</td><td>" + fmt.dateTime(o.completed_at) + "</td>" +
                    '<td class="small">' + fmt.coord(o.origin.lat, o.origin.lng) + "<br>&rarr; " + fmt.coord(o.dest.lat, o.dest.lng) + "</td>" +
                    '<td class="num">' + fmt.km(o.distance_km) + '</td><td class="num">' + fmt.kg(o.actual_weight_kg !== null ? o.actual_weight_kg : o.weight_kg) + "</td>" +
                    "<td>" + fmt.esc(o.vehicle) + "</td>" +
                    "<td>" + (o.pod ? '<a target="_blank" href="' + CMS.api.url("jobs/orders/" + o.order_id + "/pod") + '">' + (o.pod.type === "signature" ? "Signature" : "Photo") + "</a><br><span class=\"small muted\">" + fmt.esc(o.pod.recipient_name) + "</span>" : "—") + "</td>" +
                    '<td class="num">' + fmt.eur(o.price_eur) + "</td></tr>";
            }).join("") || '<tr><td colspan="9" class="muted">No finished jobs yet.</td></tr>';
        }).catch(function (err) {
            document.getElementById("past-body").innerHTML = '<tr><td colspan="9" class="muted">Could not load: ' + fmt.esc(err.message) + "</td></tr>";
        });
    }

    function refreshAll() { loadAvailable(); loadCurrent(); }
    CMS.courier = { refresh: refreshAll };          /* used by courier-dispatch.js */
    document.addEventListener("cms:vehicles", loadAvailable);

    CMS.session.ready.then(function () {
        refreshAll();
        loadPast();
        setInterval(function () { if (!document.hidden) { loadAvailable(); } }, 15000);
    });
})();
