/* Fixit Drive v3 — views part 2: cart, checkout, order, orders, garage, wishlist, compare, rfq */
"use strict";

/* ---------------- CART ---------------- */
VIEWS.cart = function () {
  const groups = cartGroups();
  const totals = cartTotals();
  if (!S.cart.length) return `<div class="wrap empty-state rv">
    <div class="es-ic">🛒</div><h2>${t("cart_empty")}</h2><p>${t("cart_empty_d")}</p>
    <a class="btn btn-acc" href="#/search">${t("keep_shopping")}</a></div>`;
  return `<div class="wrap cart-page">
    <h1 class="pg-title rv">${t("my_cart")} <span class="pg-note">${t("multi_seller_note")} · ${t("price_note")}</span></h1>
    <div class="cart-grid">
      <div class="cart-l">
        ${groups.map((g, gi) => `
        <div class="cart-group rv" style="--d:${gi * 70}ms">
          <div class="cg-head">
            <span class="cg-seller">${esc(g.sl.name)} ${g.sl.verified ? '<i class="vbadge">✓</i>' : ""}</span>
            <span class="cg-city">📍 ${esc(g.sl.city)} · ${etaLabel(Math.min(...g.items.map(x => x.of.eta)))}</span>
          </div>
          ${g.items.map(({ c, p, of }) => `
          <div class="cart-item">
            <a href="#/product/${p.id}"><img src="img/${p.img}.jpg" alt="" loading="lazy" onerror="this.onerror=null;this.src='img/P03.jpg'"></a>
            <div class="ci-mid">
              <a href="#/product/${p.id}" class="ci-name">${esc(p.name)}</a>
              <div class="ci-meta"><span class="chip ${condCls(of.cond)}">${esc(condLabel(of.cond))}</span><span>${esc(p.brand)}</span><span>${esc(of.wty)}</span></div>
              <div class="ci-meta sm"><span>${etaLabel(of.eta)} ${t("delivery_est")}</span>${p.opts.bulky ? `<span class="txt-warn">🚚 ${t("freight_note")}</span>` : ""}</div>
            </div>
            <div class="ci-right">
              <div class="pb-qty"><button data-action="qty" data-pid="${p.id}" data-oi="${c.oi}" data-d="-1">−</button><b>${c.q}</b><button data-action="qty" data-pid="${p.id}" data-oi="${c.oi}" data-d="1">+</button></div>
              <b class="ci-price">${fmt(of.price * c.q)}</b>
              <button class="ci-rm" data-action="rm" data-pid="${p.id}" data-oi="${c.oi}">${t("remove")}</button>
            </div>
          </div>`).join("")}
        </div>`).join("")}
      </div>
      <aside class="cart-r">
        <div class="coupon-box rv">
          <b>🎟 ${t("discount")}</b>
          ${S.coupon ? `<div class="cb-applied"><span>${S.coupon}</span><button data-action="coupon-rm">✕</button></div>` :
          `<div class="cb-in"><input id="couponIn" placeholder="${t("coupon_ph")}"><button class="btn btn-acc btn-sm" data-action="coupon-apply">${t("apply")}</button></div>`}
          <div class="cb-list">${DB.coupons.map(c => `<button data-action="coupon-hint" data-code="${c.code}"><b>${c.code}</b><span>${esc(S.lang === "hi" ? c.l_hi : S.lang === "mr" ? c.l_mr : c.l_en)}</span></button>`).join("")}</div>
        </div>
        <div class="sum-box rv" style="--d:80ms">
          <h4>${t("total")}</h4>
          <div class="sum-row"><span>${t("subtotal")}</span><b>${fmt(totals.sub)}</b></div>
          ${totals.disc ? `<div class="sum-row ok"><span>${t("discount")} (${S.coupon})</span><b>−${fmt(totals.disc)}</b></div>` : ""}
          <div class="sum-row"><span>${t("delivery_fee")}</span><b>${totals.fee === 0 ? t("free_word") : fmt(totals.fee)}${totals.bulky ? ` <small class="txt-warn">(${t("bulky_warn")})</small>` : ""}</b></div>
          ${totals.remoteFee ? `<div class="sum-row"><span>${t("remote_fee")} (Q125)</span><b>${fmt(totals.remoteFee)}</b></div>` : ""}
          <div class="sum-row total"><span>${t("total")}</span><b>${fmt(totals.total)}</b></div>
          <em class="sum-gst">${t("gst_inc")}</em>
          <button class="btn btn-acc btn-block btn-lg" data-action="go-checkout">${t("proceed")} →</button>
          <span class="sum-note">${t("guest_note")} · ${t("secure_note")}</span>
        </div>
      </aside>
    </div>
  </div>`;
};

/* ---------------- CHECKOUT ---------------- */
VIEWS.checkout = function () {
  if (!S.cart.length) return VIEWS.cart();
  const totals = cartTotals();
  const co = S.co;
  const step = co.step;
  const z = co.addr ? pinZone(co.addr.pin) : pinZone(S.pin);
  const highValue = totals.total >= 20000;
  const stepCls = n => `cstep ${step === n ? "on" : ""} ${step > n ? "done" : ""}`;
  return `<div class="wrap co-page">
    <h1 class="pg-title rv">${t("co_title")} <span class="pg-note">${t("guest_note")}</span></h1>
    <div class="co-steps rv">
      <div class="${stepCls(1)}"><i>1</i><span>${t("step1")}</span></div><em></em>
      <div class="${stepCls(2)}"><i>2</i><span>${t("step2")}</span></div><em></em>
      <div class="${stepCls(3)}"><i>3</i><span>${t("step3")}</span></div>
    </div>
    <div class="co-grid">
      <div class="co-l">
      ${step === 1 ? `
        <div class="co-card rv">
          <h3>${t("mobile_lbl")}</h3>
          <p class="co-sub">${t("notif_note")}</p>
          <div class="co-phone">
            <span>+91</span>
            <input id="coPhone" type="tel" maxlength="10" value="${esc(co.phone)}" placeholder="98220 30002">
          </div>
          ${co.otpSent ? `
            <div class="co-otp">
              <p>${t("otp_sent_to")} +91 ${esc(co.phone)} · <b>${t("otp_demo_hint")}</b></p>
              <input id="coOtp" class="otp-in" maxlength="4" inputmode="numeric" placeholder="••••" autocomplete="one-time-code">
              <div class="co-otp-acts">
                <button class="btn btn-acc" data-action="otp-verify">${t("verify")}</button>
                <button class="btn btn-ghost btn-sm" data-action="otp-auto">${t("otp_demo_hint")}</button>
              </div>
            </div>` : ""}
          <button class="btn btn-acc btn-block" data-action="otp-send" ${/^\d{10}$/.test(co.phone) ? "" : "disabled"}>${t("next")}</button>
        </div>` : ""}
      ${step === 2 ? `
        <div class="co-card rv">
          <h3>${t("step2")}</h3>
          <div class="co-addr">
            <label><span>${t("name_lbl")}</span><input id="adName" value="${esc(co.addr ? co.addr.name : "")}" placeholder="Vinod Singh"></label>
            <label><span>${t("pin_lbl")}</span><input id="adPin" value="${esc(co.addr ? co.addr.pin : S.pin)}" maxlength="6" inputmode="numeric"></label>
            <label class="w2"><span>${t("addr_lbl")}</span><input id="adAddr" value="${esc(co.addr ? co.addr.addr : "")}" placeholder="Shop 4, Baner Road"></label>
            <label><span>${t("city_lbl")}</span><input id="adCity" value="${esc(co.addr ? co.addr.city : (z ? z.city : ""))}"></label>
            <label><span>${t("state_lbl")}</span><input id="adState" value="${esc(co.addr ? co.addr.state : "Maharashtra")}"></label>
            <label><span>${t("landmark_lbl")}</span><input id="adLandmark" value="${esc(co.addr ? co.addr.landmark : "")}"></label>
          </div>
          <div id="pinMsg" class="pin-msg ${z && z.remote ? "warn" : "ok"}">${z ? (z.remote ? `⚠️ ${t("remote_fee")}: ${fmt(z.fee)} — ${t("delivery_est")} +1 ${t("days")} (Q125)` : `✓ ${esc(z.city)} — ${etaLabel(2)}`) : ""}</div>
          <label class="co-check"><input type="checkbox" id="coWa" ${co.wa ? "checked" : ""}><span>${t("wa_note")}</span></label>
          ${activeVeh() ? `<div class="co-veh">🚗 ${t("fits_your")} <b>${esc(vehLabel(activeVeh()))}</b> — <a href="#/garage">${t("change")}</a> <small>(Q172)</small></div>` : ""}
          <div class="co-nav">
            <button class="btn btn-ghost" data-action="co-back">${t("back")}</button>
            <button class="btn btn-acc" data-action="co-next">${t("next")}</button>
          </div>
        </div>` : ""}
      ${step === 3 ? `
        <div class="co-card rv">
          <h3>${t("pay_method")}</h3>
          ${highValue ? `<div class="high-note">⚠️ ${t("high_value")}</div>` : ""}
          <div class="pay-opts">
            <label class="pay-opt ${co.pay === "upi" ? "on" : ""}"><input type="radio" name="pay" data-action="pay-sel" data-v="upi" ${co.pay === "upi" ? "checked" : ""}>
              <b>${t("pm_upi")}</b><span>GPay · PhonePe · Paytm · BHIM</span></label>
            <label class="pay-opt ${co.pay === "card" ? "on" : ""}"><input type="radio" name="pay" data-action="pay-sel" data-v="card" ${co.pay === "card" ? "checked" : ""}>
              <b>${t("pm_card")}</b><span>VISA · Mastercard · RuPay</span></label>
            <label class="pay-opt ${co.pay === "nb" ? "on" : ""}"><input type="radio" name="pay" data-action="pay-sel" data-v="nb" ${co.pay === "nb" ? "checked" : ""}>
              <b>${t("pm_nb")}</b><span>${t("bank_pick")}</span></label>
          </div>
          ${co.pay === "upi" ? `<div class="pay-detail"><input id="upiId" placeholder="${t("upi_id_ph")}" value="vinod@upi"></div>` : ""}
          ${co.pay === "card" ? `<div class="pay-detail">
            <input id="cardNo" placeholder="${t("card_no_ph")}" maxlength="19" value="4111 1111 1111 1111">
            <div class="pd-row2"><input placeholder="${t("exp_ph")}" maxlength="5" value="09/29"><input placeholder="CVV" maxlength="3" type="password" value="123"></div>
          </div>` : ""}
          ${co.pay === "nb" ? `<div class="pay-detail"><select>${["HDFC Bank", "ICICI Bank", "State Bank of India", "Axis Bank", "Kotak Mahindra Bank", "Bank of Maharashtra"].map(b => `<option>${b}</option>`).join("")}</select></div>` : ""}
          <p class="pay-note">${t("secure_note")} · Razorpay Route / Cashfree split (Q064) · ${t("pay_receipt_note") || "Receipt issued instantly (Q252)"}</p>
          <div class="co-nav">
            <button class="btn btn-ghost" data-action="co-back">${t("back")}</button>
            <button class="btn btn-acc btn-lg" data-action="place-order">🔒 ${t("place_order")} · ${fmt(totals.total)}</button>
          </div>
        </div>` : ""}
      </div>
      <aside class="co-r">
        <div class="sum-box rv" style="--d:80ms">
          <h4>${t("order_total")}</h4>
          ${cartGroups().map(g => g.items.map(({ c, p, of }) => `
            <div class="mini-item"><img src="img/${p.img}.jpg" alt="" loading="lazy"><div><span>${esc(p.name.slice(0, 34))}${p.name.length > 34 ? "…" : ""}</span><em>×${c.q} · ${esc(condLabel(of.cond))}</em></div><b>${fmt(of.price * c.q)}</b></div>`).join("")).join("")}
          <div class="sum-row"><span>${t("subtotal")}</span><b>${fmt(totals.sub)}</b></div>
          ${totals.disc ? `<div class="sum-row ok"><span>${t("discount")}</span><b>−${fmt(totals.disc)}</b></div>` : ""}
          <div class="sum-row"><span>${t("delivery_fee")}</span><b>${totals.fee === 0 ? t("free_word") : fmt(totals.fee)}</b></div>
          ${totals.remoteFee ? `<div class="sum-row"><span>${t("remote_fee")}</span><b>${fmt(totals.remoteFee)}</b></div>` : ""}
          <div class="sum-row total"><span>${t("total")}</span><b>${fmt(totals.total)}</b></div>
        </div>
      </aside>
    </div>
  </div>`;
};

/* ---------------- ORDER (success + tracking) ---------------- */
VIEWS.order = function (r) {
  const o = S.orders.find(x => x.id === r.id) || S.orders[0];
  if (!o) return VIEWS.orders();
  const stage = orderStage(o);
  const stages = [
    ["st1", "st1d"], ["st2", "st2d"], ["st3", "st3d"], ["st4", "st4d"], ["st5", "st5d"],
  ];
  const confetti = stage >= 1 && r.params.new ? `<div class="confetti">${Array.from({ length: 26 }, (_, i) => `<i style="--x:${Math.random() * 100}%;--d:${i * 60}ms;--c:${["#FF6B1A", "#0E7CFF", "#12A150", "#F5B301", "#E23D28"][i % 5]}"></i>`).join("")}</div>` : "";
  return `<div class="wrap order-page">
    ${confetti}
    <div class="ord-hero rv">
      <div class="oh-check">✓</div>
      <div><h1>${stage >= 5 ? t("st5") : t("order_ok_t")}</h1>
      <p>${t("order_ok_d")}</p></div>
      <div class="oh-id"><span>${t("order_no")}</span><b>${o.id}</b><em>${o.date}</em></div>
    </div>
    <div class="ord-grid">
      <div class="ord-l">
        <div class="tl-card rv">
          <h3>${t("timeline")}</h3>
          <ol class="tl">
            ${stages.map(([k, d], i) => `
            <li class="tl-step ${stage > i ? "done" : ""} ${stage === i + 1 ? "now" : ""}">
              <span class="tl-dot"></span>
              <div><b>${t(k)}</b><p>${t(d)}</p>${stage === i + 1 && i === 3 ? `<span class="tl-otp">OTP: <b>${o.otp}</b></span>` : ""}</div>
            </li>`).join("")}
          </ol>
          ${stage < 5 ? `<button class="btn btn-ghost btn-sm" data-action="sim-next" data-id="${o.id}">▶ ${t("demo_adv")}</button>` : ""}
          ${o.wa ? `<div class="tl-wa">🟢 ${t("wa_note")}</div>` : ""}
        </div>
        <div class="tl-card rv" style="--d:90ms">
          <h3>${t("order_total")} — ${fmt(o.total)}</h3>
          ${o.items.map(it => { const p = partById(it.p); const sl = sellerById(it.seller); return `
          <div class="mini-item"><img src="img/${p.img}.jpg" alt="" loading="lazy"><div><span>${esc(p.name)}</span><em>×${it.q} · ${esc(condLabel(it.cond))} · ${esc(sl.name)}</em></div><b>${fmt(it.price * it.q)}</b></div>`; }).join("")}
          <div class="ord-acts">
            <button class="btn btn-ghost btn-sm" data-action="invoice" data-id="${o.id}">🧾 ${t("invoice_dl")}</button>
            <button class="btn btn-ghost btn-sm" data-action="reorder" data-id="${o.id}">↺ ${t("reorder")}</button>
            ${stage < 3 ? `<button class="btn btn-ghost btn-sm" data-action="cancel-item" data-id="${o.id}">${t("cancel_ord")}</button>` : ""}
            ${stage === 5 ? `<button class="btn btn-ghost btn-sm" data-action="return-req" data-id="${o.id}">${t("ret_req")}</button>` : ""}
          </div>
          <p class="ord-note">${t("addr_change_note")}</p>
        </div>
      </div>
      <aside class="ord-r">
        <div class="tl-card rv" style="--d:60ms">
          <h4>${t("step2")}</h4>
          ${o.addr ? `<p class="ord-addr">${esc(o.addr.name)}<br>${esc(o.addr.addr)}<br>${esc(o.addr.city)} — ${esc(o.addr.pin)}<br>${esc(o.addr.state)}</p>` : `<p class="ord-addr">—</p>`}
          ${o.veh ? `<p class="ord-veh">🚗 ${esc(o.veh)} <small>(Q396 — packing slip reference)</small></p>` : ""}
        </div>
        <div class="tl-card rv" style="--d:120ms">
          <h4>${t("pay_method")}</h4>
          <p class="ord-pay">${{ upi: t("pm_upi"), card: t("pm_card"), nb: t("pm_nb") }[o.pay] || o.pay} · ${fmt(o.total)} ✓</p>
          <p class="ord-note">${t("ret_window", "") || ""}${t("pol_lbl_window")}: ${o.items.some(it => it.cond === "OEM" || it.cond === "OES") ? t("pol_none") : "30 / 15 / 7 " + t("days")}</p>
        </div>
        <div class="tl-card help-card rv" style="--d:160ms">
          <h4>${t("need_help") || t("sp_title")}</h4>
          <a class="btn btn-ghost btn-sm" href="#/support">${t("sp_ticket")}</a>
        </div>
      </aside>
    </div>
  </div>`;
};

/* ---------------- ORDERS ---------------- */
VIEWS.orders = function () {
  if (!S.orders.length) return `<div class="wrap empty-state rv"><div class="es-ic">📦</div><h2>${t("no_orders")}</h2><p>${t("cart_empty_d")}</p><a class="btn btn-acc" href="#/search">${t("keep_shopping")}</a></div>`;
  return `<div class="wrap orders-page">
    <h1 class="pg-title rv">${t("my_orders")}</h1>
    <div class="ord-list">
    ${S.orders.map((o, i) => {
      const stage = orderStage(o);
      const stageLbl = t(["st1", "st2", "st3", "st4", "st5"][stage - 1]);
      return `<a class="ord-row rv" href="#/order/${o.id}" style="--d:${i * 60}ms">
        <div class="or-l">
          <span class="or-id">${o.id}</span><em>${o.date}</em>
          <div class="or-thumbs">${o.items.slice(0, 4).map(it => { const p = partById(it.p); return p ? `<img src="img/${p.img}.jpg" alt="" loading="lazy">` : ""; }).join("")}</div>
        </div>
        <div class="or-mid"><b>${esc(o.items[0] ? partById(o.items[0].p).name.slice(0, 40) : "")}${o.items.length > 1 ? ` +${o.items.length - 1}` : ""}</b>
          <div class="or-prog"><i style="width:${stage / 5 * 100}%"></i></div><small>${stageLbl}</small></div>
        <div class="or-r"><b>${fmt(o.total)}</b><span class="chip ${stage === 5 ? "c-oem" : "c-oes"}">${stageLbl}</span></div>
      </a>`;
    }).join("")}
    </div>
  </div>`;
};

/* ---------------- GARAGE ---------------- */
VIEWS.garage = function () {
  return `<div class="wrap garage-page">
    <div class="gg-head rv">
      <div><h1>${t("my_vehicles")}</h1><p>${t("vehicles_note")}</p><p class="gg-rc">🔒 ${t("no_rc")}</p></div>
      <div class="gg-acts">
        <button class="btn btn-ghost" data-action="vin-modal">🔍 ${t("vin_lookup")}</button>
      </div>
    </div>
    <div class="veh-grid">
      ${S.vehicles.length === 0 ? `<div class="empty-mini rv"><p>${t("cart_empty_d")}</p></div>` : ""}
      ${S.vehicles.map((v, i) => `
      <div class="veh-card rv ${S.veh && S.veh.model === v.model && S.veh.year === v.year ? "active" : ""}" style="--d:${i * 70}ms">
        <div class="vc-top"><span class="vc-ava">${esc(v.make[0])}</span>
          <div><b>${esc(v.make)} ${esc(v.model)}</b><span>${v.year} · ${esc(v.fuel)}${v.variant ? " · " + esc(v.variant) : ""}</span></div>
          ${S.veh && S.veh.model === v.model && S.veh.year === v.year ? `<span class="chip c-oem">${t("active_v")}</span>` : `<button class="btn btn-ghost btn-xs" data-action="veh-active" data-i="${i}">${t("set_active")}</button>`}
        </div>
        <div class="vc-plate">${esc(v.plate || "—")}</div>
        <div class="vc-acts">
          <a class="btn btn-cart btn-sm" href="#/search?fit=1" data-action="veh-shop" data-i="${i}">${t("shop_this")}</a>
          <button class="btn btn-ghost btn-xs" data-action="veh-rm" data-i="${i}">${t("remove_v")}</button>
        </div>
      </div>`).join("")}
    </div>
    <div class="gg-add rv">
      <h3>＋ ${t("add_vehicle")}</h3>
      ${vehSelector("ggSel")}
    </div>
  </div>`;
};

/* ---------------- WISHLIST ---------------- */
VIEWS.wishlist = function () {
  const list = S.wish.map(partById).filter(Boolean);
  if (!list.length) return `<div class="wrap empty-state rv"><div class="es-ic">❤️</div><h2>${t("wish_empty")}</h2><p>${t("cart_empty_d")}</p><a class="btn btn-acc" href="#/search">${t("keep_shopping")}</a></div>`;
  return `<div class="wrap">
    <h1 class="pg-title rv">${t("nav_wishlist")} <span class="pg-note">${list.length} ${t("results_found")}</span></h1>
    <div class="pgrid">${list.map((p, i) => card(p, { i })).join("")}</div>
  </div>`;
};

/* ---------------- COMPARE ---------------- */
VIEWS.compare = function () {
  const list = S.cmp.map(partById).filter(Boolean);
  const rows = [
    ["", p => `<img class="cp-img" src="img/${p.img}.jpg" alt="">`],
    ["", p => `<a class="cp-name" href="#/product/${p.id}">${esc(p.name)}</a>`],
    [t("f_price"), p => `<b class="cp-price">${fmt(p.from)}</b>`],
    [t("f_rating"), p => `${stars(p.rating, 1)} ${p.rating} (${p.rc})`],
    [t("f_cond"), p => p.conds.map(c => `<span class="chip ${condCls(c)}">${esc(condLabel(c))}</span>`).join(" ")],
    [t("f_warranty"), p => esc(p.warranty)],
    [t("f_delivery"), p => etaLabel(Math.min(...p.offers.map(x => x.eta)))],
    [t("all_offers"), p => `${p.nOffers}`],
    [t("f_brand"), p => esc(p.brand)],
    [t("oem_no"), p => `<span class="cp-oem">${esc(p.oem)}</span>`],
    [t("origin"), p => esc(p.origin)],
    ["", p => `<button class="btn btn-cart btn-sm" data-action="add-cart" data-id="${p.id}" data-oi="0">${t("add_cart")}</button>`],
  ];
  return `<div class="wrap cmp-page">
    <h1 class="pg-title rv">${t("cmp_title")}</h1>
    ${list.length === 0 ? `<div class="empty-state rv"><div class="es-ic">⇄</div><h2>${t("nav_compare")}</h2><p>${t("cmp_empty")}</p><a class="btn btn-acc" href="#/search">${t("keep_shopping")}</a></div>` : `
    <div class="cmp-tbl-wrap rv"><table class="cmp-tbl">
      ${rows.map(([lbl, fn]) => `<tr><th>${lbl}</th>${list.map(p => `<td>${fn(p)}</td>`).join("")}</tr>`).join("")}
      <tr><th></th>${list.map(p => `<td><button class="btn btn-ghost btn-xs" data-action="cmp" data-id="${p.id}">✕ ${t("remove")}</button></td>`).join("")}</tr>
    </table></div>`}
  </div>`;
};

/* ---------------- RFQ ---------------- */
VIEWS.rfq = function () {
  const prefill = S.rfqPre || {};
  return `<div class="wrap rfq-page">
    <div class="rfq-grid">
      <div class="rfq-l rv">
        <span class="sec-kick">Q032 · Q180</span>
        <h1>${t("rfq_t")}</h1>
        <p>${t("rfq_d")}</p>
        <div class="rfq-illus"><img src="img/W3.jpg" alt="" loading="lazy"></div>
        <div class="rfq-steps">
          <div><b>1</b><span>${t("rfq_name")}</span></div>
          <div><b>2</b><span>${t("rfq_veh")}</span></div>
          <div><b>3</b><span>${t("rfq_sent_d")}</span></div>
        </div>
      </div>
      <div class="rfq-r rv" style="--d:100ms">
        <label><span>${t("rfq_name")} *</span><input id="rqName" value="${esc(prefill.q || "")}" placeholder="Rear brake caliper, i20 2019"></label>
        <label><span>${t("rfq_oem")}</span><input id="rqOem" value="${esc(prefill.oem || "")}" placeholder="58520-BX0"></label>
        <label><span>${t("rfq_veh")} *</span><input id="rqVeh" value="${esc(activeVeh() ? vehLabel(activeVeh()) : "")}" placeholder="Hyundai i20 2019 Petrol"></label>
        <label><span>${t("rfq_note")}</span><textarea id="rqNote" rows="3" placeholder="${t("rfq_photo")} / ${t("rfq_urgency") || "urgency"}"></textarea></label>
        <button class="btn btn-acc btn-block" data-action="rq-send">${t("rfq_send")}</button>
      </div>
    </div>
    ${S.rfqs.length ? `<div class="rfq-list rv">
      <h3>${t("my_rfqs")}</h3>
      ${S.rfqs.map((x, i) => `<div class="rfq-row"><div><b>${esc(x.name)}</b><span>${esc(x.veh || "")}${x.oem ? " · " + esc(x.oem) : ""}</span></div>
        <span class="chip ${x.st === "sourcing" ? "c-oes" : x.st === "notified" ? "c-oem" : "c-sal"}">${x.st === "sourcing" ? "🔍 Sourcing from 42 sellers" : x.st === "notified" ? "🔔 Notified" : esc(x.st)}</span></div>`).join("")}
    </div>` : ""}
  </div>`;
};
