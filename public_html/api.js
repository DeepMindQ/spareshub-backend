/* Fixit Drive — API integration layer (GoDaddy full-stack build).
   Turns the static demo into a live store when a backend is present:
     1. hydrates DB (catalog, sellers, coupons) from /api/bootstrap
     2. real OTP login during checkout (phone -> token)
     3. real order placement (stock + coupons + totals verified server-side)
     4. Prepaid Razorpay checkout when the payment service is configured
     5. wishlist + order history sync for logged-in customers
   Checkout remains unavailable while the backend is offline. */
"use strict";
(function () {
  /* ---------- config ---------- */
  const LS_TOKEN = "fd_token";

  const onPages = location.hostname.endsWith("github.io");       // demo hosting: never call API
  const BASE = onPages ? "" : "/api";
  /* NOTE: S, DB, ACT, $, t, toast, … are top-level const/let in the other
     scripts — they live in the global lexical scope (NOT on window), and are
     referenced here directly at call time. */

  const SH = {
    on: false, token: localStorage.getItem(LS_TOKEN) || "",
    lastOtp: null, otpDebug: false, store: null,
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
      // Persist offer identity across catalogue repricing and reordering.
      const before = S.cart.length;
      S.cart = S.cart.filter(line => {
        const part = DB.parts.find(p => p.id === line.pid);
        const index = part?.offers.findIndex(o => o.seller === line.seller && o.cond === line.cond) ?? -1;
        if (index < 0) return false;
        line.oi = index;
        return true;
      });
      save();
      if (S.cart.length < before) toast("Please reselect cart items whose dealer offer could not be confirmed.");
      SH.on = true; SH.otpDebug = !!j.otp_debug; SH.store = j.store;
      /* live mode: drop the demo ribbon + demo badge text */
      const rb = document.getElementById("demoRibbon");
      if (rb) rb.style.display = "none";
      /* logged in? restore profile + orders */
      if (SH.token) {
        const me = await call("/me");
        if (me.ok) {
          S.co.otpOk = true; if (S.co.step < 2) S.co.step = 2;
          if (me.user && me.user.phone) S.co.phone = me.user.phone;
          const byId = {};
          me.orders.forEach(o => { byId[o.id] = o; });
          S.orders = Object.values(byId).sort((a, b) => (a.date < b.date ? 1 : -1));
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
    const origWish = ACT["wish"];

    ACT["otp-send"] = async function () {
      if (!SH.on) return toast("Sign-in service unavailable.", "bad");
      const ph = $("#coPhone").value.trim();
      if (!/^\d{10}$/.test(ph)) { toast("📱 10-digit " + t("mobile_lbl"), "bad"); return; }
      const j = await call("/auth/otp", { method: "POST", body: JSON.stringify({ phone: ph }) });
      if (!j.ok) { toast("✕ " + (j.error === "too_many_otp" ? "Too many attempts — try again in 10 minutes" : j.error), "bad"); return; }
      SH.lastOtp = j.debug_code || null;
      S.co.phone = ph; S.co.otpSent = true; save(); render();
      toast(j.debug_code ? "📩 OTP (demo mode): " + j.debug_code : "📩 " + t("otp_sent_to") + " +91 " + ph);
    };

    ACT["otp-auto"] = async function () {
      if (!SH.on || !SH.lastOtp) return;
      $("#coOtp").value = SH.lastOtp; ACT["otp-verify"]();
    };

    ACT["otp-verify"] = async function () {
      if (!SH.on) return toast("Sign-in service unavailable.", "bad");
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
      if (!SH.on) return toast("Online checkout is unavailable. Please try again later.", "bad");
      if (!SH.token) { toast("📱 Please verify your mobile number first", "bad"); S.co.step = 1; render(); return; }
      const totals = cartTotals();
      const items = [];
      cartGroups().forEach(g => g.items.forEach(({ c, p, of }) =>
        items.push({ pid: p.id, seller: of.seller, cond: of.cond, qty: c.q })));
      if (!items.length) return;
      const veh = activeVeh();
      const body = {
        items, expected_total_paise: Math.round(totals.total * 100),
        addr: Object.assign({ phone: S.co.phone }, S.co.addr || {}),
        pay: S.co.pay || "upi",
        coupon: S.coupon, vehicle: veh ? vehLabel(veh) : null, wa: !!S.co.wa,
      };
      const btn = $('[data-action="place-order"]'); if (btn) { btn.disabled = true; btn.textContent = "Placing order…"; }
      let j;
      try {
        j = await call("/orders", { method: "POST", body: JSON.stringify(body) });
      } catch {
        toast("Connection interrupted. Check your orders before trying again.", "bad");
        return;
      } finally {
        if (btn) { btn.disabled = false; btn.textContent = t("place_order"); }
      }
      if (!j.ok) {
        if (btn) { btn.disabled = false; btn.textContent = t("place_order"); }
        const msg = { quote_changed: "Prices changed. Refresh the catalogue and review your cart.", out_of_stock: "One of the items just went out of stock — please review your cart",
                      part_unavailable: "One of the items is no longer available" }[j.error] || ("Order failed: " + (j.error || "unknown"));
        toast("✕ " + msg, "bad"); return;
      }
      const o = j.order;
      if (!j.pay || !j.pay.key) {
        toast("Online payment is unavailable.", "bad");
        return;
      }
      S.orders.unshift(o);
      save();
      payRazorpay(j.pay, o, (confirmed) => {
        S.cart = []; S.coupon = null; S.co.step = 1; save();
        go("#/order/" + o.id);
        toast(confirmed ? "Payment confirmed" : "Payment submitted. Awaiting confirmation.");
      });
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
      s.onerror = () => { toast("⚠ Payment could not load — payment has not been confirmed", "bad"); };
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
          if (local) Object.assign(local, v.order);
          save(); onDone(v.captured);
        } else toast("⚠ Payment verifying… we will confirm by SMS", "bad");
      },
      modal: { ondismiss: () => { toast("ℹ Payment window closed — your order is saved as pending"); go("#/order/" + order.id); render(); } },
    });
    rzp.open();
  }

  /* ---------- boot ---------- */
  installOverrides();
  if (BASE) hydrate();
})();
