/* Fixit Drive — API integration layer (GoDaddy full-stack build).
   Turns the static demo into a live store when a backend is present:
     1. hydrates DB (catalog, sellers, coupons) from /api/bootstrap
     2. real OTP login during checkout (phone -> token)
     3. real order placement (stock + coupons + totals verified server-side)
     4. Razorpay online payment when configured (falls back to COD)
     5. wishlist + order history sync for logged-in customers
   Without a backend (e.g. GitHub Pages) every override falls back to the
   original demo behaviour — this file is inert. */
"use strict";
(function () {
  /* ---------- config ---------- */
  const LS_TOKEN = "fd_token";
  const FORCE_BASE = localStorage.getItem("sh_api_base") || "";   // e.g. https://api.example.com
  const onPages = location.hostname.endsWith("github.io");       // demo hosting: never call API
  const BASE = onPages ? "" : (FORCE_BASE ? FORCE_BASE.replace(/\/$/, "") + "/api" : "/api");
  /* NOTE: S, DB, ACT, $, t, toast, … are top-level const/let in the other
     scripts — they live in the global lexical scope (NOT on window), and are
     referenced here directly at call time. */

  const SH = {
    on: false, token: localStorage.getItem(LS_TOKEN) || "",
    lastOtp: null, otpDebug: false, store: null, pay: null,
  };
  window.SH_API = SH;

  const call = async (path, opts = {}) => {
    const res = await fetch(BASE + path, Object.assign({
      headers: Object.assign({ "Content-Type": "application/json" },
        SH.token ? { Authorization: "Bearer " + SH.token } : {}),
    }, opts));
    const j = await res.json().catch(() => ({ ok: false, error: "network" }));
    if (!j.ok && (j.error === "unauthorized")) { SH.token = ""; localStorage.removeItem(LS_TOKEN); }
    return j;
  };

  SH.call = call;   /* v4: shared by shop page + product social (views4.js) */

  /* ---------- bootstrap hydration ---------- */
  async function hydrate() {
    if (!BASE) return;
    try {
      const ctl = new AbortController();
      const to = setTimeout(() => ctl.abort(), 4000);
      const res = await fetch(BASE + "/bootstrap", { signal: ctl.signal });
      clearTimeout(to);
      const j = await res.json();
      if (!j.ok) return;
      const c = j.catalog;
      DB.cats = c.cats; DB.carDB = c.carDB; DB.sellers = c.sellers; DB.parts = c.parts; DB.coupons = c.coupons;
      SH.on = true; SH.otpDebug = !!j.otp_debug; SH.store = j.store; SH.pay = j.pay || null;   /* v7: payment policy (cod / cod_when_down) */
      /* live mode: drop the demo ribbon + demo badge text */
      const rb = document.getElementById("demoRibbon");
      if (rb) rb.style.display = "none";
      /* logged in? restore profile + orders */
      if (SH.token) {
        const me = await call("/me");
        if (me.ok) {
          S.co.otpOk = true; if (S.co.step < 2) S.co.step = 2;
          if (me.user && me.user.phone) S.co.phone = me.user.phone;
          const byId = {}; S.orders.forEach(o => byId[o.id] = o);
          me.orders.forEach(o => { byId[o.id] = o; });
          S.orders = Object.values(byId).sort((a, b) => (a.date < b.date ? 1 : -1));
          if (Array.isArray(me.addresses)) S.addresses = me.addresses;   /* v6: address book */
          const wj = await call("/wishlist");
          if (wj.ok) wj.wishlist.forEach(pid => { if (!S.wish.includes(pid)) S.wish.push(pid); });
          save();
        }
      }
      render();               /* repaint with live data */
    } catch (e) { /* offline / static hosting: stay in demo mode */ }
  }

  /* ---------- checkout overrides (installed after app.js) ---------- */
  function installOverrides() {
    if (typeof ACT === "undefined") return;
    const origOtpSend = ACT["otp-send"], origOtpVerify = ACT["otp-verify"], origOtpAuto = ACT["otp-auto"];
    const origPlace = ACT["place-order"], origWish = ACT["wish"];

    ACT["otp-send"] = async function () {
      if (!SH.on) return origOtpSend();
      const ph = $("#coPhone").value.trim();
      if (!/^\d{10}$/.test(ph)) { toast("📱 10-digit " + t("mobile_lbl"), "bad"); return; }
      const j = await call("/auth/otp", { method: "POST", body: JSON.stringify({ phone: ph }) });
      if (!j.ok) { toast("✕ " + (j.error === "too_many_otp" ? "Too many attempts — try again in 10 minutes" : j.error), "bad"); return; }
      SH.lastOtp = j.debug_code || null;
      S.co.phone = ph; S.co.otpSent = true; save(); render();
      toast(j.debug_code ? "📩 OTP (demo mode): " + j.debug_code : "📩 " + t("otp_sent_to") + " +91 " + ph);
    };

    ACT["otp-auto"] = async function () {
      if (!SH.on || !SH.lastOtp) return origOtpAuto();
      $("#coOtp").value = SH.lastOtp; ACT["otp-verify"]();
    };

    ACT["otp-verify"] = async function () {
      if (!SH.on) return origOtpVerify();
      const code = $("#coOtp").value.trim();
      const j = await call("/auth/verify", { method: "POST", body: JSON.stringify({ phone: S.co.phone, code }) });
      if (j.ok && j.token) {
        SH.token = j.token; localStorage.setItem(LS_TOKEN, j.token);
        S.co.otpOk = true; S.co.step = 2; save(); render();
        window.scrollTo({ top: 0 });
        toast("✅ " + t("verify") + " — +91 " + S.co.phone + (j.user && j.user.name ? " · " + j.user.name : ""));
      } else if (j.error === "unauthorized" || (j.error || "").startsWith("otp_")) {
        toast("✕ " + t("otp_bad"), "bad");
      }
    };

    ACT["place-order"] = async function () {
      if (!SH.on) return origPlace();
      if (!SH.token) { toast("📱 Please verify your mobile number first", "bad"); S.co.step = 1; render(); return; }
      const totals = cartTotals();
      const items = [];
      cartGroups().forEach(g => g.items.forEach(({ c, p, of }) =>
        items.push({ pid: p.id, seller: of.seller, cond: of.cond, qty: c.q })));
      if (!items.length) return;
      const veh = activeVeh();
      const body = {
        items,
        addr: Object.assign({ phone: S.co.phone }, S.co.addr || {}),
        addr_id: S.co.addrId || undefined,   /* v6: saved address book */
        pay: S.co.pay || "cod",
        coupon: S.coupon, vehicle: veh ? vehLabel(veh) : null, wa: !!S.co.wa,
      };
      const btn = $('[data-action="place-order"]'); if (btn) { btn.disabled = true; btn.textContent = "Placing order…"; }
      const j = await call("/orders", { method: "POST", body: JSON.stringify(body) });
      if (!j.ok) {
        if (btn) { btn.disabled = false; btn.textContent = t("place_cod"); }
        /* v7: gateway outage — re-place as COD only when the store policy allows
           it (cod_allowed comes from the backend: cod_enabled AND pay_when_gateway_down) */
        if (j.error === "payment_gateway_error") {
          if (j.cod_allowed) {
            toast("⚠ Payment service unavailable — placing your order as cash on delivery", "bad");
            try {
              const j2 = await call("/orders", { method: "POST", body: JSON.stringify(Object.assign({}, body, { pay: "cod" })) });
              if (j2.ok) {
                const o2 = j2.order;
                S.orders.unshift({
                  id: o2.id, date: o2.date, items: o2.items.map(it => ({ p: it.p, q: it.q, seller: it.seller, cond: it.cond, price: it.price })),
                  status: o2.status || 1, total: o2.total, wa: !!S.co.wa, pay: "cod",
                  addr: S.co.addr, veh: body.vehicle, otp: String(1000 + Math.floor(Math.random() * 8999)),
                });
                S.cart = []; S.coupon = null; S.co.step = 1; S.co.addrId = null; save();
                go("#/order/" + o2.id + "?new=1");
                toast("🎉 " + t("order_ok_t") + " — " + o2.id + " · COD");
                render();
                return;
              }
            } catch (e) { /* fall through to the generic error */ }
          } else {
            toast("⚠ Payment service unavailable — nothing was charged. Cash on delivery is not enabled for this store; please retry in a few minutes.", "bad");
            return;
          }
        }
        const msg = { out_of_stock: "One of the items just went out of stock — please review your cart",
                      part_unavailable: "One of the items is no longer available",
                      payment_gateway_error: "⚠ Payment service unavailable — nothing was charged. Try again in a few minutes." }[j.error] || ("Order failed: " + (j.error || "unknown"));
        toast("✕ " + msg, "bad"); return;
      }
      const o = j.order;
      /* push into local order history (demo shape) */
      S.orders.unshift({
        id: o.id, date: o.date, items: o.items.map(it => ({ p: it.p, q: it.q, seller: it.seller, cond: it.cond, price: it.price })),
        status: o.status || 1, total: o.total, wa: !!S.co.wa, pay: o.pay === "razorpay" ? "upi" : (o.pay || "cod"),
        addr: S.co.addr, veh: body.vehicle, otp: String(1000 + Math.floor(Math.random() * 8999)),
      });
      S.cart = []; S.coupon = null; S.co.step = 1; S.co.addrId = null; if (!SH.token) S.co.otpOk = false; save();

      if (j.pay && j.pay.key) {           /* Razorpay checkout */
        payRazorpay(j.pay, o, () => { go("#/order/" + o.id + "?new=1"); toast("🎉 " + t("order_ok_t") + " — " + o.id + " · paid"); });
      } else if (j.pay && j.pay.sim) {    /* v6: simulated gateway — clear outcome screens */
        if (typeof maybeSaveAddress === "function") maybeSaveAddress(S.co.addr);
        go("#/pay/" + o.id + "?state=new");
        toast("🔒 Complete the payment for " + o.id);
      } else {
        go("#/order/" + o.id + "?new=1");
        toast("🎉 " + t("order_ok_t") + " — " + o.id);
      }
      render();
    };

    ACT["wish"] = function (el) {
      origWish(el);
      if (SH.on && SH.token) call("/wishlist/" + el.dataset.id, { method: "POST" }).catch(() => {});
    };

    /* link the real admin console from the demo admin view */
    document.addEventListener("view:rendered", ev => {
      if (ev.detail && ev.detail.name === "admin" && SH.on) {
        const v = $("#view");
        if (v && !$("#realAdminLink")) {
          const d = document.createElement("div");
          d.id = "realAdminLink";
          d.style.cssText = "margin:0 0 16px;padding:14px 18px;border:1.5px dashed var(--acc);border-radius:14px;background:#FFF4EC";
          d.innerHTML = '<b>Live store data:</b> open the real admin console to manage orders, stock, coupons & customers. '
            + '<a href="admin/" style="color:var(--acc);font-weight:800">Open Admin Console →</a> '
            + '<span style="color:var(--tx-3);font-size:12px">(view below is demo data)</span>';
          v.insertBefore(d, v.firstChild);
        }
      }
    });
  }

  function payRazorpay(pay, order, onDone) {
    if (typeof Razorpay === "undefined") {
      const s = document.createElement("script");
      s.src = "https://checkout.razorpay.com/v1/checkout.js";
      s.onload = () => payRazorpay(pay, order, onDone);
      s.onerror = () => {
        /* v7: gateway could not even be loaded — send the customer to the
           unavailable screen (COD option there follows the store policy) */
        toast("⚠ Payment service unavailable — your order is safe", "bad");
        if (typeof go === "function") { go("#/pay/" + order.id + "?state=unavailable"); if (typeof render === "function") render(); }
        else onDone();
      };
      document.head.appendChild(s);
      return;
    }
    const rzp = new Razorpay({
      key: pay.key, amount: pay.amount, currency: pay.currency || "INR",
      name: (SH.store && SH.store.name) || "Fixit Drive",
      description: "Order " + order.id, order_id: pay.order_id,
      prefill: { contact: S.co.phone, name: S.co.addr ? S.co.addr.name : "" },
      theme: { color: "#FF6B1A" },
      handler: async (resp) => {
        const v = await call("/pay/verify", { method: "POST", body: JSON.stringify({
          order_no: order.id, razorpay_order_id: resp.razorpay_order_id,
          razorpay_payment_id: resp.razorpay_payment_id, razorpay_signature: resp.razorpay_signature }) });
        if (v.ok) {
          const local = S.orders.find(x => x.id === order.id);
          if (local) local.status = 2;
          save(); onDone();
        } else toast("⚠ Payment verifying… we will confirm by SMS", "bad");
      },
      modal: { ondismiss: () => { toast("ℹ Payment window closed — your order is saved as pending"); go("#/pay/" + order.id + "?state=cancelled"); render(); } },
    });
    rzp.open();
  }

  /* ---------- v5: platform announcement banner (public, dismissible) ---------- */
  async function loadAnnouncements() {
    const bar = document.getElementById("annBar");
    if (!bar) return;
    try {
      const j = await call("/announcements");
      if (!j.ok || !j.announcements || !j.announcements.length) return;
      let hidden = [];
      try { hidden = JSON.parse(localStorage.getItem("fd_ann_hide") || "[]"); } catch (e) {}
      const list = j.announcements.filter(a => !hidden.includes(a.id)).slice(0, 2);
      if (!list.length) return;
      bar.hidden = false;
      bar.innerHTML = list.map(a => `
        <div class="ann-item" data-ann="${a.id}">
          <span class="ann-t">📣 ${esc(a.title)}</span>
          <span class="ann-b">${esc(a.body)}</span>
          <button class="ann-x" data-ann-x="${a.id}" data-i18n-aria="ann_close" aria-label="${t("ann_close")}">✕</button>
        </div>`).join("");
      bar.querySelectorAll("[data-ann-x]").forEach(b => b.addEventListener("click", () => {
        const id = +b.dataset.annX;
        if (!hidden.includes(id)) hidden.push(id);
        localStorage.setItem("fd_ann_hide", JSON.stringify(hidden));
        const item = bar.querySelector('[data-ann="' + id + '"]');
        if (item) item.remove();
        if (!bar.children.length) bar.hidden = true;
      }));
    } catch (e) { /* static hosting / API down: no banner */ }
  }

  /* ---------- boot ---------- */
  installOverrides();
  if (BASE) { hydrate(); loadAnnouncements(); }
})();
