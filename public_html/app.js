/* Fixit Drive v3 — actions + boot */
"use strict";

/* ---------------- helpers ---------------- */
function downloadText(name, html) {
  const blob = new Blob([html], { type: "text/html" });
  const a = document.createElement("a");
  a.href = URL.createObjectURL(blob); a.download = name; a.click();
  setTimeout(() => URL.revokeObjectURL(a.href), 4000);
}
function invoiceHTML(o) {
  const rows = o.items.map(it => { const p = partById(it.p); const sl = sellerById(it.seller); return `<tr><td>${p.name}<br><small>${p.oem} · ${condLabel(it.cond)}</small></td><td>${it.q}</td><td>₹${it.price.toLocaleString("en-IN")}</td><td>₹${(it.price * it.q).toLocaleString("en-IN")}</td><td>${sl.name}</td></tr>`; }).join("");
  return `<html><head><meta charset="utf-8"><title>Invoice ${o.id}</title>
  <style>body{font-family:Inter,Arial,sans-serif;padding:32px;color:#111}h1{color:#0A1220}table{width:100%;border-collapse:collapse;margin-top:16px}th,td{border:1px solid #ddd;padding:8px;text-align:left;font-size:13px}th{background:#f4f6fb}.tot{font-size:18px;font-weight:700;margin-top:12px}.note{color:#666;font-size:12px;margin-top:18px}</style></head><body>
  <h1>Fixit Drive — Tax Invoice (demo)</h1>
  <p>Invoice ${o.id} · ${o.date} · Payment: ${{upi:"UPI",card:"Card",nb:"Net banking"}[o.pay]||o.pay} ✓<br>Buyer: ${o.addr ? esc(o.addr.name) + " · " + esc(o.addr.city) + " " + esc(o.addr.pin) : "Guest"}${o.veh ? "<br>Vehicle reference: " + esc(o.veh) : ""}</p>
  <table><tr><th>Item</th><th>Qty</th><th>Rate (incl. GST)</th><th>Amount</th><th>Seller</th></tr>${rows}</table>
  <p class="tot">Total: ₹${o.total.toLocaleString("en-IN")} <small style="font-weight:400">(inclusive of all taxes)</small></p>
  <p class="note">Pure marketplace — sellers own stock. Settlement released after return window. Payment receipt issued instantly. Demo document — not a legal invoice.</p></body></html>`;
}
let CHAT_GREETED = false;
function chatMsg(who, msg) {
  S.chat.push({ who, msg }); if (S.chat.length > 30) S.chat.shift(); save();
  const body = $("#chatBody");
  if (body) {
    body.insertAdjacentHTML("beforeend", `<div class="ch-m ${who}"><span>${esc(msg)}</span></div>`);
    body.scrollTop = body.scrollHeight;
  }
}
function botReply(q) {
  q = (q || "").toLowerCase();
  if (q.includes("track")) return `Your latest order ${S.orders[0] ? S.orders[0].id : "FDX-20871"} is "${t(["st1","st2","st3","st4","st5"][orderStage(S.orders[0] || {status:1}) - 1])}". Live tracking also comes on WhatsApp.`;
  if (q.includes("fit")) return "Share your car (brand → model → year → fuel) or VIN, and I'll filter parts that fit. Wrong fitment advice? The seller pays return shipping.";
  if (q.includes("coupon")) return "Active marketplace coupons: WELCOME10, DRIVE200, FREESHIP. Bulk/heavy parts are excluded from free delivery.";
  if (q.includes("human") || q.includes("call")) return "A support engineer will call you within 2 hours (SUP-102). Business hours: Mon–Sat, 10:00–19:00 IST.";
  if (q.includes("return")) return "Returns depend on condition: genuine OEM/OES have no returns once dispatched (RET-101); Grade A/B/C have 30/15/7-day windows.";
  return "Got it — our fitment team will help. First response within 2 hours (SUP-102). Meanwhile, try the vehicle selector or ask me to track an order.";
}

/* ---------------- actions ---------------- */
/* utility-bar promo ticker (rotates trilingual marketplace promises) */
const TICKER_KEYS = ["top_p1", "top_p2", "top_p3", "top_p4"];
let _tickIdx = 0, _tickTimer = null;
function tickPromo() {
  const el = document.getElementById("utopPromo");
  if (!el) return;
  el.classList.remove("tick-in"); void el.offsetWidth; /* restart animation */
  el.textContent = t(TICKER_KEYS[_tickIdx % TICKER_KEYS.length]);
  el.classList.add("tick-in");
}
function startTicker() {
  if (matchMedia && matchMedia("(prefers-reduced-motion: reduce)").matches) {
    const el = document.getElementById("utopPromo");
    if (el) el.textContent = t(TICKER_KEYS[0]);
    return;
  }
  if (_tickTimer) clearInterval(_tickTimer);
  _tickIdx = 0; tickPromo();
  _tickTimer = setInterval(() => { _tickIdx = (_tickIdx + 1) % TICKER_KEYS.length; tickPromo(); }, 3800);
}
const ACT = {
  /* chrome */
  "ribbon-off": el => { $("#demoRibbon").style.display = "none"; },
  "set-lang": el => { S.lang = el.dataset.lang; save(); applyI18n(); render(); startTicker(); },
  "role-menu": () => { const rm = $("#roleMenu"); rm.hidden = !rm.hidden; $("#roleBtn").setAttribute("aria-expanded", String(!rm.hidden)); },
  "set-role": el => {
    const r = el.dataset.role; S.role = r; save();
    if (r === "seller" && window.SH_API && window.SH_API.on) { window.location.href = "dealer/"; return; }
    const target = r === "seller" ? "#/seller" : r === "admin" ? "#/admin" : r === "garage" ? "#/workspace" : "#/home";
    const rm = $("#roleMenu"); if (rm) rm.hidden = true;
    $("#roleLbl").textContent = t("role_lbl") + " · " + r.charAt(0).toUpperCase() + r.slice(1);
    if (location.hash === target) render(); else location.hash = target;
  },
  "go-top": () => window.scrollTo({ top: 0, behavior: "smooth" }),
  "pin-modal": () => {
    modal(`<h3>📍 ${t("deliver_to")}</h3>
      <label class="co-lab"><span>${t("pin_lbl")}</span><input id="pinIn" maxlength="6" inputmode="numeric" value="${esc(S.pin)}"></label>
      <div id="pinMsg2" class="pin-msg"></div>
      <button class="btn btn-acc btn-block" data-action="pin-save">${t("save_btn")}</button>`, "modal-sm");
  },
  "pin-save": () => {
    const v = $("#pinIn").value.trim();
    const z = pinZone(v);
    $("#pinMsg2").className = "pin-msg " + (z ? (z.remote ? "warn" : "ok") : "warn");
    $("#pinMsg2").textContent = z ? (z.remote ? "⚠️ " + t("remote_fee") + ": " + fmt(z.fee) : "✓ " + z.city) : t("vin_bad");
    if (z) { S.pin = v; save(); setTimeout(() => { closeModal(); updateChrome(); toast("📍 " + (z.remote ? t("remote_fee") : z.city)); }, 600); }
  },
  "search": () => { const q = $("#q").value.trim(); go("#/search" + (q ? "?q=" + encodeURIComponent(q) : "")); },

  /* fitment */
  "fit-brand": el => { S.fitDraft = { brand: el.value, model: "", year: "", fuel: "" }; save(); render(); },
  "fit-model": el => { S.fitDraft = Object.assign(S.fitDraft || {}, { model: el.value, year: "", fuel: "" }); save(); render(); },
  "fit-year": el => { S.fitDraft = Object.assign(S.fitDraft || {}, { year: el.value }); save(); render(); },
  "fit-fuel": el => { S.fitDraft = Object.assign(S.fitDraft || {}, { fuel: el.value }); save(); render(); },
  /* searchable combobox (brand / model) */
  "cbx-open": el => {
    const box = el.closest(".cbx");
    if (!box) return;
    const pop = box.querySelector(".cbx-pop");
    const detached = document.querySelector("body > .cbx-pop"); /* open reparented sheet, if any */
    const wasOpen = (pop && !pop.hidden) || !!detached;
    closeCbx();
    if (wasOpen || !pop) return;
    pop.hidden = false;
    /* mobile bottom sheet: reparent to <body> so it escapes any ancestor
       stacking context (e.g. .vsel z-index) and always covers the chat FAB */
    if (window.matchMedia && window.matchMedia("(max-width: 560px)").matches) {
      pop.__cbxHome = box;
      document.body.appendChild(pop);
    }
    document.body.classList.add("cbx-open");
    el.setAttribute("aria-expanded", "true");
    const inp = pop.querySelector("[data-cbx-in]");
    if (inp) { inp.value = ""; cbxFilter(pop, ""); setTimeout(() => inp.focus(), 40); }
  },
  "cbx-close": () => closeCbx(),
  "cbx-pick": el => {
    const k = el.dataset.k, v = el.dataset.v;
    if (k === "brand") S.fitDraft = { brand: v, model: "", year: "", fuel: "" };
    else if (k === "model") S.fitDraft = Object.assign(S.fitDraft || {}, { model: v, year: "", fuel: "" });
    save(); closeCbx(); render();
    /* after re-render, move focus to the next control for fast keyboard flow */
    const next = document.querySelector('.vsel [data-action="cbx-open"][data-k="' + (k === "brand" ? "model" : "brand") + '"]');
    if (next && k === "brand") { try { next.focus(); } catch (err) {} }
  },
  "fit-find": () => {
    const d = S.fitDraft || {};
    if (!d.brand || !d.model || !d.year || !d.fuel) return;
    const veh = { make: d.brand, model: d.model, year: +d.year, fuel: d.fuel, variant: "", plate: "" };
    if (!S.vehicles.some(v => v.make === veh.make && v.model === veh.model && +v.year === veh.year && v.fuel === veh.fuel)) S.vehicles.push(veh);
    S.veh = veh; save();
    toast("🚗 " + vehLabel(veh)); go("#/search?fit=1");
  },
  "vin-modal": () => {
    modal(`<h3>🔍 ${t("vin_lookup")}</h3>
      <p class="pcard-note">${t("no_rc")}</p>
      <label class="co-lab"><span>${t("vin_ph")}</span><input id="vinIn" maxlength="17" placeholder="MA3EYKD1S00421584" style="text-transform:uppercase"></label>
      <div id="vinRes"></div>
      <button class="btn btn-acc btn-block" data-action="vin-decode">${t("vin_decode")}</button>`, "modal-sm");
  },
  "vin-decode": () => {
    const v = $("#vinIn").value.trim();
    const r = decodeVin(v);
    const box = $("#vinRes");
    if (!r.ok) { box.innerHTML = `<div class="pin-msg warn">⚠️ ${t("vin_bad")}</div>`; return; }
    const mo = DB.carDB[r.veh.make].find(m => m.m === r.veh.model);
    const cands = mo.v.slice(0, 3);
    box.innerHTML = `<div class="pin-msg ok">✓ ${t("vin_found")}: <b>${esc(r.veh.make)} ${esc(r.veh.model)} ${r.veh.year} ${esc(r.veh.fuel)}</b></div>
      <p class="vin-ambig">${t("vin_ambig")}</p>
      <div class="vin-cands">${cands.map(c => `<button class="btn btn-ghost btn-xs" data-action="vin-pick" data-make="${esc(r.veh.make)}" data-model="${esc(r.veh.model)}" data-year="${r.veh.year}" data-fuel="${esc(r.veh.fuel)}" data-variant="${esc(c)}">${esc(c)}</button>`).join("")}</div>`;
  },
  "vin-pick": el => {
    const veh = { make: el.dataset.make, model: el.dataset.model, year: +el.dataset.year, fuel: el.dataset.fuel, variant: el.dataset.variant, plate: "" };
    S.vehicles.push(veh); S.veh = veh; save(); closeModal();
    toast("🚗 " + vehLabel(veh)); go("#/search?fit=1");
  },

  /* wishlist / compare */
  "wish": el => {
    const id = el.dataset.id;
    const i = S.wish.indexOf(id);
    if (i >= 0) S.wish.splice(i, 1); else S.wish.push(id);
    save(); updateChrome();
    el.classList.toggle("on", S.wish.includes(id));
    el.querySelector("path").setAttribute("fill", S.wish.includes(id) ? "currentColor" : "none");
    toast(S.wish.includes(id) ? "❤️ " + t("nav_wishlist") : "♡ " + t("remove"));
    const cur = route().name;
    if (cur === "wishlist") render();
  },
  "cmp": el => {
    const id = el.dataset.id;
    const i = S.cmp.indexOf(id);
    if (i >= 0) S.cmp.splice(i, 1);
    else { if (S.cmp.length >= 3) { toast("⇄ Max 3 — " + t("cmp_empty").slice(0, 30) + "…"); return; } S.cmp.push(id); }
    save(); updateChrome(); toast("⇄ " + t("nav_compare") + " (" + S.cmp.length + "/3)");
    if (route().name === "compare" || route().name === "product") render();
  },

  /* search */
  "filter": el => window.__setParam && window.__setParam(el.dataset.k, el.dataset.v),
  "filter-rm": el => window.__setParam && window.__setParam(el.dataset.k, ""),
  "filter-clear": () => { const p = route().params; const keep = p.q ? "?q=" + encodeURIComponent(p.q) : ""; go("#/search" + keep); },
  "fit-toggle": () => { const p = route().params; window.__setParam && window.__setParam("fit", p.fit === "0" ? "1" : "0"); },
  "load-more": () => { const p = route().params; window.__setParam && window.__setParam("pg", String((+p.pg || 1) + 1)); },
  "price-go": () => { const mn = $('[data-action="price-min"]').value, mx = $('[data-action="price-max"]').value; if (mn) window.__setParam("min", mn); if (mx) window.__setParam("max", mx); if (!mn) window.__setParam("min", ""); if (!mx) window.__setParam("max", ""); },
  "rfq-quick": el => { S.rfqPre = { q: el.dataset.q || "" }; save(); go("#/rfq"); },

  /* product */
  "add-cart": el => {
    const p = partById(el.dataset.id); if (!p) return;
    const veh = activeVeh();
    if (veh && fitsPart(p, veh) === false) { toast("🚫 " + t("block_fit").slice(0, 60) + "…", "bad"); return; }
    const qEl = $("#pdQty"); const q = qEl ? +qEl.textContent : 1;
    cartAdd(p.id, +el.dataset.oi || 0, q);
    flyToCart(el); toast("🛒 " + p.name.slice(0, 26) + "…" + " × " + q);
  },
  "buy-now": el => { ACT["add-cart"](el); go("#/checkout"); },
  "qty-local": el => { const q = $("#pdQty"); let v = +q.textContent + +el.dataset.d; v = Math.max(1, Math.min(9, v)); q.textContent = v; },
  "offer-cond": el => {
    const p = partById(el.dataset.id);
    const i = p.offers.findIndex(o => o.cond === el.dataset.cond);
    S.pdSel = { pid: p.id, oi: Math.max(0, i) }; save(); render();
  },
  "offer-sel": el => { S.pdSel = { pid: route().id, oi: +el.dataset.i }; save(); render(); },
  "pd-tab": el => {
    $$(".pdt").forEach(b => b.classList.toggle("on", b === el));
    $$(".pdt-pane").forEach(pn => pn.classList.toggle("on", pn.dataset.pane === el.dataset.tab));
  },
  "gal": el => {
    const main = $("#pdMain"); const i = +el.dataset.i;
    $$(".pd-th").forEach(b => b.classList.toggle("on", b === el));
    main.classList.toggle("spin", i === 3);
    main.style.objectPosition = ["50% 50%", "20% 40%", "80% 60%"][Math.min(i, 2)] || "50% 50%";
  },
  "fbt-add": el => {
    cartAdd(el.dataset.id, 0, 1);
    (el.dataset.others || "").split(",").filter(Boolean).forEach(id => cartAdd(id, 0, 1));
    flyToCart(el); toast("🛒 " + t("add_all"));
  },
  "rf-star": el => {
    S.rfRating = +el.dataset.v;
    $$("#rfStars button").forEach(b => b.classList.toggle("on", +b.dataset.v <= S.rfRating));
  },
  "review-add": el => {
    const txt = $("#rfText").value.trim();
    if (!txt) { toast("✍️ " + t("write_review"), "bad"); return; }
    const p = partById(el.dataset.id);
    if (window.SH_API && window.SH_API.on) {
      if (!SH_API.token) { toast("🔐 " + t("qa_login"), "bad"); return; }
      const of = p.offers[(S.pdSel && S.pdSel.pid === p.id) ? S.pdSel.oi : 0] || p.offers[0];
      SH_API.call("/reviews", { method: "POST", body: JSON.stringify({
        part_id: p.id, seller_id: of.seller, rating: S.rfRating || 5, title: "", body: txt }) })
        .then(j => {
          if (j.ok) { toast("✅ " + t("rv_posted")); if (window.mountProductSocial) window.mountProductSocial(p.id, of.seller); const ta = $("#rfText"); if (ta) ta.value = ""; }
          else toast("✕ " + (j.error || ""), "bad");
        });
      return;
    }
    S.reviews[p.id] = S.reviews[p.id] || [];
    S.reviews[p.id].unshift({ n: "You", r: S.rfRating || 5, t: txt });
    save(); toast("✅ " + t("reviews_t")); render();
    setTimeout(() => { $$(".pdt")[2] && $$(".pdt")[2].click(); }, 60);
  },

  /* cart */
  "qty": el => {
    const it = cartItem(el.dataset.pid, +el.dataset.oi); if (!it) return;
    it.q = Math.max(1, Math.min(9, it.q + +el.dataset.d));
    save(); updateChrome(); render();
  },
  "rm": el => {
    const i = S.cart.findIndex(c => c.pid === el.dataset.pid && c.oi === +el.dataset.oi);
    if (i >= 0) S.cart.splice(i, 1);
    save(); updateChrome(); render(); toast("🗑 " + t("remove"));
  },
  "coupon-apply": () => {
    const code = ($("#couponIn").value || "").trim().toUpperCase();
    const cp = DB.coupons.find(c => c.code === code);
    const totals = cartTotals();
    if (cp && totals.sub >= (cp.min || 0)) { S.coupon = code; S.couponInfo = null; save(); toast("🎟 " + t("coupon_ok") + " — " + code); render(); }
    else if (window.SH_API && window.SH_API.on) {
      /* dealer promotion? ask the API (scoped to one seller's cart lines) */
      const items = S.cart.map(c => {
        const p = partById(c.pid); const of = p && p.offers[c.oi];
        return of ? { pid: c.pid, seller: of.seller, cond: of.cond, qty: c.q } : null;
      }).filter(Boolean);
      SH_API.call("/coupon/check", { method: "POST", body: JSON.stringify({ code, subtotal: totals.sub, items }) })
        .then(j => {
          if (j.ok) {
            S.coupon = j.code; S.couponInfo = { dealer: true, seller: j.seller_id, name: j.seller_name,
              pct: j.pct || null, flat: j.flat || null, cap: j.cap || null, min: j.min || 0 };
            save(); render();
            toast("🎟 " + t("cp_dlr_ok") + " — " + j.seller_name);
          } else toast("✕ " + t("coupon_bad"), "bad");
        })
        .catch(() => toast("✕ " + t("coupon_bad"), "bad"));
    }
    else { toast("✕ " + t("coupon_bad"), "bad"); }
  },
  "coupon-hint": el => { $("#couponIn").value = el.dataset.code; },
  "coupon-rm": () => { S.coupon = null; S.couponInfo = null; save(); render(); },
  "go-checkout": () => { if (S.cart.length) go("#/checkout"); },

  /* checkout */
  "otp-send": () => {
    const ph = $("#coPhone").value.trim();
    if (!/^\d{10}$/.test(ph)) { toast("📱 10-digit " + t("mobile_lbl"), "bad"); return; }
    S.co.phone = ph; S.co.otpSent = true; save(); render();
    toast("📩 " + t("otp_sent_to") + " +91 " + ph);
  },
  "otp-auto": () => { $("#coOtp").value = "4821"; ACT["otp-verify"](); },
  "otp-verify": () => {
    const code = $("#coOtp").value.trim();
    if (code === DB.meta.otp) { S.co.otpOk = true; S.co.step = 2; save(); render(); window.scrollTo({ top: 0 }); toast("✅ " + t("verify") + " — +91 " + S.co.phone); }
    else { toast("✕ " + t("otp_bad"), "bad"); }
  },
  "co-back": () => { S.co.step = Math.max(1, S.co.step - 1); save(); render(); },
  "co-next": () => {
    const addr = {
      name: $("#adName").value.trim(), pin: $("#adPin").value.trim(), addr: $("#adAddr").value.trim(),
      city: $("#adCity").value.trim(), state: $("#adState").value.trim(), landmark: $("#adLandmark").value.trim(),
    };
    if (!addr.name || !/^\d{6}$/.test(addr.pin) || !addr.addr || !addr.city) { toast("📍 " + t("required") + ": " + t("step2"), "bad"); return; }
    S.co.addr = addr; S.co.wa = $("#coWa").checked; S.co.step = 3; save(); render(); window.scrollTo({ top: 0 });
    toast("📍 " + addr.city + " " + addr.pin);
  },
  "pay-sel": el => { S.co.pay = el.dataset.v; save(); render(); },
  "place-order": () => {
    const o = placeOrder(S.co.pay);
    go("#/order/" + o.id + "?new=1");
    toast("🎉 " + t("order_ok_t") + " — " + o.id);
  },

  /* orders */
  "sim-next": el => {
    const o = S.orders.find(x => x.id === el.dataset.id); if (!o) return;
    o.status = Math.min(5, (o.status || 1) + 1); save(); render();
    toast("▶ " + t(["st1", "st2", "st3", "st4", "st5"][o.status - 1]));
  },
  "invoice": el => {
    const o = S.orders.find(x => x.id === el.dataset.id); if (!o) return;
    downloadText("FixitDrive-Invoice-" + o.id + ".html", invoiceHTML(o));
    toast("🧾 " + t("invoice_dl"));
  },
  "reorder": el => {
    const o = S.orders.find(x => x.id === el.dataset.id); if (!o) return;
    o.items.forEach(it => { const p = partById(it.p); const oi = Math.max(0, p.offers.findIndex(x => x.cond === it.cond)); cartAdd(it.p, oi, it.q); });
    toast("↺ " + t("reorder") + " — " + o.items.length + " × " + t("view_details")); go("#/cart");
  },
  "cancel-item": el => { toast("✓ " + t("cancel_ord") + " — " + t("addr_change_note")); },
  "return-req": el => {
    const o = S.orders.find(x => x.id === el.dataset.id);
    const live = window.SH_API && window.SH_API.on && o && o.items && o.items.length;
    if (live) {
      modal(`<h3>${t("ret_t")}</h3>
        <p class="pcard-note">${t("ret_d")}</p>
        <label class="co-lab"><span>${t("items")}</span><select id="retPart">${o.items.map((it, i) => `<option value="${i}">${esc(partById(it.p).name)} · ${esc(condLabel(it.cond))}</option>`).join("")}</select></label>
        <label class="co-lab"><span>${t("ret_reason")}</span><select id="retReason"><option>Damaged in transit</option><option>Wrong variant</option><option>Fitment data gap</option><option>Not as described</option><option>Customer unavailable (RTO)</option></select></label>
        <label class="co-lab"><span>${t("rfq_note")}</span><textarea id="retNote" rows="2"></textarea></label>
        <button class="btn btn-acc btn-block" data-action="return-send" data-id="${el.dataset.id}">${t("ret_send")}</button>`, "modal-sm");
      return;
    }
    modal(`<h3>${t("ret_req")}</h3>
      <p class="pcard-note">${t("pol_intro_ret")}</p>
      <label class="co-lab"><span>${t("pol_lbl_proof")}</span><select id="retReason"><option>Damaged in transit</option><option>Wrong variant</option><option>Fitment data gap</option><option>Not as described</option></select></label>
      <label class="co-lab"><span>${t("pol_photos")}</span><button class="btn btn-ghost btn-sm" data-action="toast" data-msg="📷 Photo attached">📷 ${t("rfq_photo")}</button></label>
      <button class="btn btn-acc btn-block" data-action="return-send" data-id="${el.dataset.id}">${t("rfq_send")}</button>`, "modal-sm");
  },
  "return-send": el => {
    const o = S.orders.find(x => x.id === el.dataset.id);
    if (window.SH_API && window.SH_API.on && o && o.items && o.items.length && $("#retPart")) {
      const it = o.items[+$("#retPart").value] || o.items[0];
      const reason = ($("#retReason") || {}).value || "Not as described";
      const note = ($("#retNote") || {}).value || "";
      const kind = /RTO|unavailable/i.test(reason) ? "rto" : "return";
      SH_API.call("/returns", { method: "POST", body: JSON.stringify({
        order_no: o.id, part_id: it.p, seller_id: it.seller, kind, reason, comment: note }) })
        .then(j => {
          closeModal();
          if (j.ok) toast("📦 " + t("ret_ok"));
          else toast("✕ " + (j.error || ""), "bad");
        });
      return;
    }
    closeModal(); toast("📦 " + t("ret_req") + " — " + t("sp_sla"));
  },

  /* garage */
  "veh-active": el => { S.veh = S.vehicles[+el.dataset.i] || null; save(); render(); toast("🚗 " + t("active_v") + ": " + vehLabel(S.veh)); },
  "veh-shop": el => { S.veh = S.vehicles[+el.dataset.i] || S.veh; save(); },
  "veh-rm": el => { const v = S.vehicles.splice(+el.dataset.i, 1)[0]; if (S.veh && v && S.veh.model === v.model) S.veh = S.vehicles[0] || null; save(); render(); },

  /* rfq */
  "rq-send": () => {
    const name = $("#rqName").value.trim(); const veh = $("#rqVeh").value.trim();
    if (!name) { toast("✍️ " + t("rfq_name"), "bad"); return; }
    S.rfqs.unshift({ name, oem: $("#rqOem").value.trim(), veh, note: $("#rqNote").value.trim(), st: "sourcing", d: new Date().toLocaleDateString("en-IN") });
    S.rfqPre = {}; save(); render();
    toast("🔔 " + t("rfq_sent_t"));
  },

  /* seller (dealer hub) */
  "seller-tab": el => { S.sellerTab = el.dataset.tab; save(); render(); },
  "sl-q": el => { S.sellerQ = el.value.trim(); save(); render(); },
  "sl-cond": el => { S.sellerCond = el.value; save(); render(); },
  "sl-sort": el => { S.sellerSort = el.value; save(); render(); },
  "sl-accept": el => {
    toast("✓ " + t("accept_sl") + " — " + t("print_lbl"));
    const c = el.closest(".dh-acc, .accept-card"); if (c) c.style.opacity = .45;
  },
  "sl-accept-o": el => {
    const o = S.orders.find(x => x.id === el.dataset.oid);
    if (o) { o.status = Math.max(o.status || 1, 2); save(); }
    toast("✓ " + t("accept_sl") + " — " + t("print_lbl")); render();
  },
  "sl-restock": el => {
    const p = partById(el.dataset.id);
    const of = p && p.offers.find(x => x.seller === "s3" && x.cond === el.dataset.cond);
    if (of) { of.stock += 10; save(); }
    toast("＋ " + t("dh_restock") + " — 24h " + t("loading")); render();
  },
  "sl-edit": el => {
    const p = partById(el.dataset.id);
    const of = p && p.offers.find(x => x.seller === "s3" && x.cond === el.dataset.cond);
    if (!of) return;
    modal(`<h3>✎ ${t("dh_edit")}</h3>
      <p class="pcard-note"><b>${esc(p.name)}</b> · ${esc(condLabel(of.cond))} · ${esc(p.oem)}</p>
      <label class="co-lab"><span>${t("sl_price")} (₹)</span><input id="sePrice" type="number" min="1" value="${of.price}"></label>
      <div style="display:flex;gap:10px">
        <label class="co-lab" style="flex:1"><span>${t("sl_stock")}</span><input id="seStock" type="number" min="0" value="${of.stock}"></label>
        <label class="co-lab" style="flex:1"><span>${t("dh_eta")} (${t("days")})</span><input id="seEta" type="number" min="0" max="30" value="${of.eta}"></label>
      </div>
      <button class="btn btn-acc btn-block" data-action="sl-save-edit" data-id="${p.id}" data-cond="${of.cond}">${t("save_btn")}</button>`, "modal-sm");
  },
  "sl-save-edit": el => {
    const p = partById(el.dataset.id);
    const of = p && p.offers.find(x => x.seller === "s3" && x.cond === el.dataset.cond);
    if (of) {
      const price = +$("#sePrice").value, stock = +$("#seStock").value, eta = +$("#seEta").value;
      if (price > 0) of.price = price;
      if (stock >= 0) of.stock = stock;
      if (eta >= 0) of.eta = eta;
      save();
    }
    closeModal(); toast("✓ " + t("dh_saved_ok")); render();
  },
  "sl-ship": el => {
    modal(`<h3>📦 ${t("dh_ship_act")} · ${esc(el.dataset.oid)}</h3>
      <label class="co-lab"><span>${t("dh_courier")}</span><input id="shCourier" placeholder="Delhivery / BlueDart / DTDC…" list="dhCouriers">
        <datalist id="dhCouriers"><option>Delhivery</option><option>BlueDart</option><option>DTDC</option><option>Ecom Express</option></datalist></label>
      <label class="co-lab"><span>${t("dh_tracking")}</span><input id="shTrack" class="mono" placeholder="AWB123456789"></label>
      <button class="btn btn-acc btn-block" data-action="sl-ship-save" data-oid="${esc(el.dataset.oid)}">${t("dh_ship_save")}</button>`, "modal-sm");
  },
  "sl-ship-save": el => {
    const o = S.orders.find(x => x.id === el.dataset.oid);
    const courier = $("#shCourier").value.trim(), tracking = $("#shTrack").value.trim();
    if (!courier || !tracking) { toast("✍️ " + t("dh_courier") + " + " + t("dh_tracking"), "bad"); return; }
    if (o) { o.ship = { courier, tracking }; o.status = Math.max(o.status || 1, 3); save(); }
    closeModal(); toast("📦 " + t("dh_ship_ok")); render();
  },
  "sl-add": () => {
    modal(`<h3>＋ ${t("sl_add_listing")}</h3>
      <p class="pcard-note">Mandatory data before a listing goes live (PRD-101): photos · dimensions &amp; weight · OEM number · warranty · return policy · country of origin.</p>
      <label class="co-lab"><span>${t("rfq_name")} *</span><input id="slName" placeholder="Front Brake Pad Set"></label>
      <label class="co-lab"><span>${t("oem_no")} *</span><input id="slOem" placeholder="0986494004"></label>
      <label class="co-lab"><span>${t("sl_price")} *</span><input id="slPrice" type="number" placeholder="1240"></label>
      <label class="co-lab"><span>${t("sl_stock")} *</span><input id="slStock" type="number" placeholder="24"></label>
      <button class="btn btn-acc btn-block" data-action="sl-save">${t("save_btn")}</button>`, "modal-sm");
  },
  "sl-save": () => {
    closeModal(); toast("✓ Automatic checks passed — instant listing (CTL-102)");
  },
  "stmt": () => {
    downloadText("FixitDrive-Settlement-S212.html", `<html><head><meta charset="utf-8"><title>Settlement S-212</title></head><body style="font-family:Arial"><h2>Fixit Drive — Settlement statement S-212 (summary)</h2><p>Period: 12–18 Nov 2026 · Payout released after return window. Summary-only.</p><table border="1" cellpadding="6" style="border-collapse:collapse"><tr><th>Orders</th><th>Gross</th><th>Commission</th><th>Gateway fee</th><th>Net</th></tr><tr><td>14</td><td>₹1,84,600</td><td>−₹22,152</td><td>−₹864</td><td><b>₹1,61,584</b></td></tr></table><p style="color:#666;font-size:12px">Demo document — not a legal statement.</p></body></html>`);
    toast("📄 " + t("dl_pdf"));
  },
  "sub-pick": el => { S.sellerPlan = el.dataset.plan; save(); toast("💎 " + t("sub_cur") + ": " + el.dataset.plan.toUpperCase()); render(); },
  "toast": el => { toast(el.dataset.msg || "✓"); },

  /* workspace */
  "ws-parse": () => {
    const lines = $("#wsPad").value.split("\n").map(x => x.trim()).filter(Boolean).slice(0, 8);
    S.wsPad = lines; save(); render();
  },
  "ws-gst": el => { S.wsExGst = el.checked; save(); render(); },
  "ws-add-all": el => {
    const items = (S.wsPad || []).map(o => DB.parts.find(x => norm(x.oem) === norm(o)));
    let n = 0; items.forEach(p => { if (p) { cartAdd(p.id, 0, 1); n++; } });
    flyToCart(el); toast("🛒 " + n + " × " + t("ws_quick")); go("#/cart");
  },

  /* admin */
  "adm-approve": el => {
    const s = sellerById(el.dataset.id);
    if (s) s.verified = true;
    toast("✓ " + t("ad_approve") + (s ? " — " + s.name : " — 3 working days (SRC-101)"));
    render();
  },
  "adm-suspend": el => {
    const s = sellerById(el.dataset.id); if (s) s.verified = false;
    toast("⏸ " + t("ad_suspend") + " — " + t("ad_appeal"), "bad"); render();
  },
  "adm-refund": el => { toast("💳 " + t("ad_approve") + " — " + el.dataset.id.slice(0, 8)); },

  /* support */
  "ticket-send": () => {
    const s = $("#tkSubject").value.trim();
    if (!s) { toast("✍️ " + t("tk_subject"), "bad"); return; }
    S.tickets.unshift({ id: "TK-" + (1042 + S.tickets.length), s, st: "open" });
    save(); render(); toast("🎫 " + t("tk_sent"));
  },

  /* chat */
  "chat-toggle": () => {
    const p = $("#chatPanel"); p.hidden = !p.hidden;
    if (!p.hidden) {
      if (!CHAT_GREETED) {
        chatMsg("bot", "Namaste! 🙏 I'm the Fixit Drive assistant. Business-hours SLA: first reply within 2 hours (SUP-102). How can I help?");
        CHAT_GREETED = true;
      }
      $("#chatIn").focus();
    }
  },
  "chat-send": () => {
    const v = $("#chatIn").value.trim(); if (!v) return;
    chatMsg("me", v); $("#chatIn").value = "";
    setTimeout(() => chatMsg("bot", botReply(v)), 700);
  },
  "chat-quick": el => {
    chatMsg("me", el.dataset.q);
    setTimeout(() => chatMsg("bot", botReply(el.dataset.q)), 500);
  },

  /* modal */
  "modal-close": () => closeModal(),
};

/* ---------------- delegation ---------------- */
/* combobox helpers (searchable brand / model dropdowns) */
function closeCbx() {
  document.querySelectorAll(".cbx-pop").forEach(p => {
    if (p.parentElement === document.body) {
      /* move the reparented mobile sheet back into its .cbx so it can reopen */
      const home = p.__cbxHome;
      if (home && home.isConnected) home.appendChild(p); else p.remove();
    }
    p.hidden = true;
  });
  document.querySelectorAll('.cbx-btn[aria-expanded="true"]').forEach(b => b.setAttribute("aria-expanded", "false"));
  document.body.classList.remove("cbx-open");
}
function cbxFilter(box, q) {
  const raw = String(q || "").trim().toLowerCase();
  /* match haystack = option text + Devanagari alias + transliterations,
     so "टाटा"/"मारुती" (typed by HI/MR users) find "Tata"/"Maruti Suzuki" */
  const needle = raw ? (raw + " " + dev2lat(raw)).trim() : "";
  const parts = needle ? needle.split(/\s+/).filter(Boolean) : [];
  let vis = 0;
  box.querySelectorAll(".cbx-opt").forEach(o => {
    let show = !parts.length;
    if (!show) {
      const hay = (o.textContent + " " + (o.dataset.alias || ""));
      const hayT = dev2lat(hay);
      show = parts.some(n => hay.toLowerCase().includes(n) || hayT.toLowerCase().includes(n));
    }
    o.hidden = !show; if (show) vis++;
  });
  const none = box.querySelector(".cbx-none");
  if (none) none.hidden = vis > 0;
  const lst = box.querySelector(".cbx-list");
  if (lst) lst.scrollTop = 0;
}
document.addEventListener("click", e => {
  if (!e.target.closest(".cbx") && !e.target.closest("body > .cbx-pop")) closeCbx();
  const el = e.target.closest("[data-action]");
  if (!el) return;
  const fn = ACT[el.dataset.action];
  if (fn) {
    if (el.tagName === "A" && el.getAttribute("href") && el.dataset.action !== "veh-shop") { /* let links navigate */ }
    fn(el, e);
    if (el.tagName === "BUTTON" || el.dataset.action === "gal") e.preventDefault();
  }
});
document.addEventListener("change", e => {
  const el = e.target.closest("[data-action]");
  if (!el) return;
  const fn = ACT[el.dataset.action];
  if (fn) fn(el, e);
});
document.addEventListener("input", e => {
  const cpop = e.target.closest ? e.target.closest(".cbx-pop") : null;
  if (cpop && e.target.matches("[data-cbx-in]")) { cbxFilter(cpop, e.target.value); return; }
  const a = e.target.getAttribute("data-action") || "";
  if (a === "ads-budget") { S.ads.budget = +e.target.value; save(); const lb = e.target.closest("label").querySelector("b"); if (lb) lb.textContent = "₹" + e.target.value; }
  if (e.target.id === "coPhone") {
    const btn = $('[data-action="otp-send"]');
    if (btn) btn.disabled = !/^\d{10}$/.test(e.target.value.trim());
  }
  if (e.target.id === "pinIn" || e.target.id === "adPin") {
    const z = pinZone(e.target.value);
    const m = e.target.id === "pinIn" ? $("#pinMsg2") : $("#pinMsg");
    if (m && /^\d{6}$/.test(e.target.value)) { m.className = "pin-msg " + (z.remote ? "warn" : "ok"); m.textContent = z.remote ? "⚠️ " + t("remote_fee") + ": " + fmt(z.fee) : "✓ " + z.city; }
  }
});
document.addEventListener("keydown", e => {
  if (e.key === "Enter") {
    if (e.target.id === "q") ACT.search();
    if (e.target.id === "chatIn") ACT["chat-send"]();
    if (e.target.id === "couponIn") ACT["coupon-apply"]();
    if (e.target.id === "coPhone") ACT["otp-send"]();
    if (e.target.id === "vinIn") ACT["vin-decode"]();
  }
  if (e.key === "Escape") { closeCbx(); closeModal(); }
});
/* otp auto-verify */
document.addEventListener("input", e => {
  if (e.target.id === "coOtp" && e.target.value.length === 4) setTimeout(ACT["otp-verify"], 150);
});
/* search suggestions */
let sugT = null;
document.addEventListener("input", e => {
  if (e.target.id !== "q") return;
  clearTimeout(sugT);
  sugT = setTimeout(() => {
    const q = e.target.value.trim().toLowerCase();
    const box = $("#searchSug");
    if (!q || q.length < 2) { box.hidden = true; return; }
    const hits = DB.parts.filter(p => p.name.toLowerCase().includes(q) || p.oem.toLowerCase().includes(q) || p.brand.toLowerCase().includes(q)).slice(0, 6);
    box.innerHTML = hits.length ? hits.map(p => `<a href="#/product/${p.id}"><img src="img/${p.img}.jpg" alt=""><span>${esc(p.name)}</span><em>${fmt(p.from)}</em></a>`).join("")
      : `<div class="sug-none">${t("no_results_t")} — <a href="#/rfq">${t("request_part")}</a></div>`;
    box.hidden = false;
  }, 160);
});
document.addEventListener("click", e => { if (!e.target.closest(".searchbar")) { const b = $("#searchSug"); if (b) b.hidden = true; } });

/* capture failed fitment searches */
document.addEventListener("view:rendered", ev => {
  closeCbx();   /* drop any stray mobile sheet left over from the previous view */
  const r = ev.detail;
  if (r.name === "search" && r.params.q) {
    const res = searchParts(r.params.q, {});
    if (!res.list.length && !S.fitFails.some(f => f.q === r.params.q)) {
      const v = activeVeh();
      S.fitFails.push({ q: r.params.q, veh: v ? vehLabel(v) : "", d: Date.now() });
      save();
    }
  }
});

/* compare tray — only in shopping contexts, never over dashboards/checkout/footer-heavy pages */
const CMP_ROUTES = ["#/home", "#/search", "#/product", "#/wishlist", "#/cart", "#/garage", "#/rfq"];
function renderCmpTray() {
  const tr = $("#cmpTray"); if (!tr) return;
  const shopping = CMP_ROUTES.some(r => location.hash.startsWith(r));
  if (!S.cmp.length || !shopping) { tr.hidden = true; return; }
  tr.hidden = false;
  tr.innerHTML = `<div class="ct-in">
    <div class="ct-items">${S.cmp.map(id => { const p = partById(id); return p ? `<span class="ct-it"><img src="img/${p.img}.jpg" alt=""><button data-action="cmp" data-id="${id}">✕</button></span>` : ""; }).join("")}</div>
    <a class="btn btn-acc btn-sm" href="#/compare">⇄ ${t("cmp_title")} (${S.cmp.length})</a>
  </div>`;
}
const _updateChrome = updateChrome;
updateChrome = function () { _updateChrome(); renderCmpTray(); };

/* ---------------- boot ---------------- */
window.addEventListener("hashchange", render);
applyI18n();
buildCatNav();
render();
startTicker();
window.addEventListener("load", () => {
  setTimeout(() => { const sp = $("#splash"); if (sp) { sp.classList.add("gone"); setTimeout(() => sp.remove(), 600); } }, 350);
});
