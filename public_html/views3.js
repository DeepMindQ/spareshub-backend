/* Fixit Drive v3 — views part 3: seller center, garage workspace, admin, support, trust, policies */
"use strict";

/* tiny svg charts */
function svgBars(data, color) {
  const max = Math.max(...data.map(d => d.v));
  return `<div class="bars">${data.map(d => `
    <div class="bar-col" title="${esc(d.k)}: ${d.v}"><i style="height:${Math.round(d.v / max * 100)}%;background:${color || "var(--acc)"}"></i><span>${esc(d.k)}</span></div>`).join("")}</div>`;
}
function svgLine(series) {
  const w = 560, h = 150, pad = 8;
  const maxV = Math.max(...series.map(s => s.gmv));
  const pts = series.map((s, i) => [pad + i * (w - 2 * pad) / (series.length - 1), h - pad - (s.rev / maxV) * (h - 2 * pad)]);
  const pts2 = series.map((s, i) => [pad + i * (w - 2 * pad) / (series.length - 1), h - pad - (s.gmv / maxV) * (h - 2 * pad)]);
  const path = a => a.map((p, i) => (i ? "L" : "M") + p[0].toFixed(1) + " " + p[1].toFixed(1)).join(" ");
  return `<svg class="line-chart" viewBox="0 0 ${w} ${h}" preserveAspectRatio="none">
    <path d="${path(pts2)} L${pts2[pts2.length - 1][0]} ${h - pad} L${pts2[0][0]} ${h - pad} Z" fill="var(--acc2)" opacity=".08"/>
    <path d="${path(pts2)}" fill="none" stroke="var(--acc2)" stroke-width="2.5" stroke-linejoin="round"/>
    <path d="${path(pts)}" fill="none" stroke="var(--acc)" stroke-width="2.5" stroke-linejoin="round" stroke-dasharray="1 0"/>
    ${pts2.map((p, i) => `<circle cx="${p[0]}" cy="${p[1]}" r="3" fill="var(--acc2)"/>`).join("")}
  </svg>`;
}
function donut(segs) {
  const total = segs.reduce((a, s) => a + s.v, 0);
  const colors = ["#FF6B1A", "#0E7CFF", "#12A150", "#F5B301", "#8B5CF6", "#64748B"];
  let acc = 0;
  const circ = segs.map((s, i) => {
    const frac = s.v / total, off = acc; acc += frac;
    return `<circle r="15.9" cx="21" cy="21" fill="transparent" stroke="${colors[i % colors.length]}" stroke-width="6" stroke-dasharray="${(frac * 100).toFixed(1)} ${100 - frac * 100}" stroke-dashoffset="${(25 - off * 100).toFixed(1)}"/>`;
  }).join("");
  return `<div class="donut-wrap"><svg viewBox="0 0 42 42" class="donut">${circ}</svg>
    <div class="donut-legend">${segs.map((s, i) => `<span><i style="background:${colors[i % colors.length]}"></i>${esc(s.k)} · ${Math.round(s.v / total * 100)}%</span>`).join("")}</div></div>`;
}

/* ---------------- SELLER CENTER ---------------- */
/* ---------------- DEALER HUB (seller center v2) ---------------- */
function dhOffers() {
  const rows = [];
  DB.parts.forEach(p => p.offers.forEach(o => { if (o.seller === "s3") rows.push({ p, o }); }));
  return rows;
}
function dhLowest(p, cond) {
  return Math.min(...p.offers.filter(x => x.cond === cond).map(x => x.price));
}
function dhSeries() {   // deterministic 14-day revenue/orders demo series
  const rev = [], ords = [];
  for (let i = 13; i >= 0; i--) {
    const wk = i % 7 < 2 ? 0.82 : 1.06;                      // weekend dip
    rev.push(Math.round((3200 + (hashInt("s3r" + i) % 6200)) * wk));
    ords.push(2 + hashInt("s3o" + i) % 5);
  }
  return { rev, ords };
}
function dhAreaChart(rev) {
  const w = 620, h = 190, pl = 44, pr = 16, pt = 12, pb = 24;
  const max = Math.max(...rev) * 1.12, iw = w - pl - pr, ih = h - pt - pb;
  const pts = rev.map((v, i) => [pl + i * iw / (rev.length - 1), pt + ih - (v / max) * ih]);
  const line = pts.map((p, i) => (i ? "L" : "M") + p[0].toFixed(1) + "," + p[1].toFixed(1)).join(" ");
  const area = line + ` L ${pts[pts.length - 1][0].toFixed(1)},${pt + ih} L ${pts[0][0].toFixed(1)},${pt + ih} Z`;
  const grid = [0, .5, 1].map(f => {
    const y = pt + ih - f * ih;
    return `<line x1="${pl}" y1="${y}" x2="${w - pr}" y2="${y}" stroke="#EDF1F7"/>` +
      `<text x="${pl - 7}" y="${y + 4}" font-size="10.5" fill="#8896AE" text-anchor="end">${f === 0 ? "0" : "₹" + Math.round(max * f / 1000) + "k"}</text>`;
  }).join("");
  const lbl = pts.map((p, i) => i % 3 === 0 ? `<text x="${p[0]}" y="${h - 7}" font-size="10.5" fill="#8896AE" text-anchor="middle">D-${13 - i}</text>` : "").join("");
  return `<svg class="dh-chart" viewBox="0 0 ${w} ${h}" preserveAspectRatio="none">
    <defs><linearGradient id="dhg" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#FF6B1A" stop-opacity=".22"/><stop offset="1" stop-color="#FF6B1A" stop-opacity="0"/></linearGradient></defs>
    ${grid}<path d="${area}" fill="url(#dhg)"/>
    <path d="${line}" fill="none" stroke="var(--acc)" stroke-width="2.6" stroke-linejoin="round" stroke-linecap="round"/>
    ${pts.map((p, i) => i === pts.length - 1 ? `<circle cx="${p[0].toFixed(1)}" cy="${p[1].toFixed(1)}" r="4" fill="#fff" stroke="var(--acc)" stroke-width="2.4"/>` : "").join("")}
    ${lbl}</svg>`;
}
const DH_ICON = {
  dash: '<rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/>',
  list: '<path d="M21 8 12 3 3 8v8l9 5 9-5Z"/><path d="m3 8 9 5 9-5M12 21v-8"/>',
  ord: '<path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18M16 10a4 4 0 0 1-8 0"/>',
  settle: '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 12h.01M18 12h.01"/>',
  ads: '<path d="M3 11v2a1 1 0 0 0 1 1h2l5 4V6L6 10H4a1 1 0 0 0-1 1Z"/><path d="M15 8a5 5 0 0 1 0 8M18.5 5.5a9 9 0 0 1 0 13"/>',
  sub: '<path d="M6 3h12l3 6-9 12L3 9Z"/><path d="M3 9h18M9 3l3 6 3-6M12 21 9 9M12 21l3-12"/>',
};
VIEWS.seller = function () {
  const tab = S.sellerTab || "dash";
  const ME = sellerById("s3"); // demo dealer = Pune Genuine Parts Co.
  const mine = dhOffers();
  const low = mine.filter(x => x.o.stock <= 5);
  const myOrders = S.orders.filter(o => o.items.some(it => it.seller === "s3"))
    .map(o => ({ o, its: o.items.filter(it => it.seller === "s3") }));
  const pend = myOrders.filter(x => x.o.status === 1).length + 2;   // +2 demo queue
  const ser = dhSeries();
  const rev30 = ser.rev.reduce((a, b) => a + b, 0) * 2 + 184600;
  const ord30 = ser.ords.reduce((a, b) => a + b, 0) * 2 + 38;
  const nav = [["dash", "sl_nav_dash"], ["list", "sl_nav_list"], ["ord", "sl_nav_ord"], ["settle", "sl_nav_settle"], ["ads", "sl_nav_ads"], ["sub", "sl_nav_sub"]];

  /* listings toolbar state */
  const q = (S.sellerQ || "").toLowerCase();
  const cond = S.sellerCond || "";
  const sort = S.sellerSort || "name";
  let rows = mine.filter(x => !q || (x.p.name + " " + x.p.oem + " " + x.p.id).toLowerCase().includes(q));
  if (cond) rows = rows.filter(x => x.o.cond === cond);
  rows = rows.slice().sort((a, b) => sort === "price" ? a.o.price - b.o.price : sort === "stock" ? a.o.stock - b.o.stock : a.p.name.localeCompare(b.p.name));

  return `<div class="wrap dh-page">
    <div class="dh-head rv">
      <div class="dh-id">
        <span class="dh-av">${esc(ME.name.split(" ").map(w => w[0]).join("").slice(0, 2))}</span>
        <div>
          <span class="sec-kick">${t("dh_hub")} · ${esc(ME.type)}</span>
          <h1>${esc(ME.name)} ${ME.verified ? '<i class="vbadge" title="Verified">✓</i>' : ""}</h1>
          <div class="dh-meta">${stars(ME.rating)} <b>${ME.rating}</b> · ${esc(ME.city)} · ${t("dh_since")} ${ME.since} · <span class="plan-badge">${esc(ME.plan)}</span> · <span class="dh-ret">${t("returns_lbl")}: ${ME.ret}%</span></div>
        </div>
      </div>
      <div class="dh-head-acts">
        <div class="dh-sla"><span>${t("dh_sla")}</span><b>24 ${t("hrs")}</b><em>${pend} ${t("dh_accept").toLowerCase()}</em></div>
        <a class="btn btn-ghost btn-sm" href="#/support">${t("sub_b3")}</a>
      </div>
    </div>

    <div class="dh-shell rv" style="--d:60ms">
      <aside class="dh-side">
        ${nav.map(([k, key]) => `<button class="${tab === k ? "on" : ""}" data-action="seller-tab" data-tab="${k}">
          <svg viewBox="0 0 24 24">${DH_ICON[k]}</svg><span>${t(key)}</span>
          ${k === "ord" && pend ? `<i class="dh-cnt hot">${pend}</i>` : ""}
          ${k === "list" && low.length ? `<i class="dh-cnt">${low.length}</i>` : ""}
        </button>`).join("")}
        <div class="dh-side-note">
          <b>🔒 T+7 · 12%</b>
          <span>${t("settle_note").split(";")[0]}.</span>
          <a href="#/support">${t("sub_b3")} →</a>
        </div>
      </aside>
      <div class="dh-main">

    ${tab === "dash" ? `
    <div class="dh-kpis">
      <div class="dh-kpi"><span>${t("dh_rev30")}</span><b>${fmt(rev30)}</b><em class="up">▲ 12%</em></div>
      <div class="dh-kpi"><span>${t("dh_ord30")}</span><b>${ord30}</b><em class="up">▲ 9%</em></div>
      <div class="dh-kpi"><span>${t("dh_aov")}</span><b>${fmt(rev30 / ord30)}</b><em>↗ 3%</em></div>
      <div class="dh-kpi"><span>${t("dh_accept")}</span><b class="hot">${pend}</b><em>⏱ 24 ${t("hrs")}</em></div>
      <div class="dh-kpi"><span>${t("sl_kpi_listings")}</span><b>${mine.length}</b><em>${low.length} ${t("sl_low").toLowerCase()}</em></div>
      <div class="dh-kpi"><span>${t("dh_next_pay")}</span><b class="ok">${fmt(42800)}</b><em>T+7 · 24 Nov</em></div>
    </div>
    <div class="dh-grid2">
      <div class="dh-card">
        <h3>${t("dh_rev_chart")}</h3>
        ${dhAreaChart(ser.rev)}
      </div>
      <div class="dh-card">
        <h3>${t("dh_cat_mix")}</h3>
        ${donut([["Brakes", 34], ["Filters", 26], ["Engine", 18], ["Electrical", 12], ["Other", 10]].map(([k, v]) => ({ k, v })))}
      </div>
    </div>
    <div class="dh-card">
      <div class="px-head"><h3>${t("dh_pending_q")}</h3><button class="btn btn-ghost btn-xs" data-action="seller-tab" data-tab="ord">${t("my_orders")} →</button></div>
      <div class="dh-accept">
        <div class="dh-acc"><div><b>FDX-20876</b><span>Front Brake Pad Set ×1 · ${fmt(1240)}</span><em>⏱ SLA 18 ${t("hrs")} ${t("dh_left")}</em></div>
          <div class="ac-acts"><button class="btn btn-acc btn-sm" data-action="sl-accept">✓ ${t("accept_sl")}</button><button class="btn btn-ghost btn-xs" data-action="toast" data-msg="Support will reassign with your consent (Q059)">${t("sp_ticket")}</button></div></div>
        <div class="dh-acc"><div><b>FDX-20871</b><span>Engine Oil Filter ×1 + Motul 5W-30 ×1 · ${fmt(3235)}</span><em>⏱ SLA 21 ${t("hrs")} ${t("dh_left")}</em></div>
          <div class="ac-acts"><button class="btn btn-acc btn-sm" data-action="sl-accept">✓ ${t("accept_sl")}</button><button class="btn btn-ghost btn-xs" data-action="toast" data-msg="Label ready to print (Q264)">🖨 ${t("print_lbl")}</button></div></div>
      </div>
    </div>
    <div class="dh-grid2">
      <div class="dh-card">
        <div class="px-head"><h3>${t("dh_low_tbl")}</h3><button class="btn btn-ghost btn-xs" data-action="seller-tab" data-tab="list">${t("sl_nav_list")} →</button></div>
        <table class="mini-tbl"><thead><tr><th>${t("f_cat")}</th><th>${t("dh_cond")}</th><th>${t("sl_stock")}</th><th></th></tr></thead><tbody>
          ${low.slice(0, 5).map(x => `<tr><td><div class="cell-part"><img src="img/${x.p.img}.jpg" alt=""><div><b>${esc(x.p.name.slice(0, 30))}</b><span>${esc(x.p.oem)}</span></div></div></td>
            <td><span class="chip ${condCls(x.o.cond)}">${esc(condLabel(x.o.cond))}</span></td>
            <td class="txt-warn"><b>${x.o.stock}</b></td>
            <td><button class="btn btn-ghost btn-xs" data-action="sl-restock" data-id="${x.p.id}" data-cond="${x.o.cond}">＋ ${t("sl_stock")}</button></td></tr>`).join("") || `<tr><td colspan="4" class="hint">✓ ${t("dh_all_ok")}</td></tr>`}
        </tbody></table>
      </div>
      <div class="dh-card">
        <h3>${t("price_watch")}</h3>
        <table class="mini-tbl"><thead><tr><th>${t("f_cat")}</th><th>${t("sl_price")}</th><th>↓ ${t("dh_market")}</th></tr></thead><tbody>
        ${mine.slice(0, 6).map(x => { const lo = dhLowest(x.p, x.o.cond); return `<tr><td>${esc(x.p.name.slice(0, 26))}</td><td>${fmt(x.o.price)}</td><td class="${lo >= x.o.price ? "txt-ok" : "txt-warn"}">${lo >= x.o.price ? t("dh_cheapest") : fmt(lo)}</td></tr>`; }).join("")}
        </tbody></table>
        <p class="pcard-note">${t("sl_stale")}</p>
      </div>
    </div>` : ""}

    ${tab === "list" ? `
    <div class="dh-card">
      <div class="dh-toolbar">
        <input class="dh-in" placeholder="${t("dh_search_ph")}" value="${esc(S.sellerQ || "")}" data-action="sl-q">
        <select class="dh-sel" data-action="sl-cond">
          <option value="">${t("dh_all")} · ${t("dh_cond")}</option>
          ${[...new Set(mine.map(x => x.o.cond))].map(c => `<option value="${c}" ${cond === c ? "selected" : ""}>${esc(condLabel(c))}</option>`).join("")}
        </select>
        <select class="dh-sel" data-action="sl-sort">
          ${[["name", "dh_sort_name"], ["price", "dh_sort_price"], ["stock", "dh_sort_stock"]].map(([v, k]) => `<option value="${v}" ${sort === v ? "selected" : ""}>${t("dh_sort")}: ${t(k)}</option>`).join("")}
        </select>
        <button class="btn btn-acc btn-sm" data-action="sl-add">＋ ${t("sl_add_listing")}</button>
      </div>
      <div class="tbl-wrap"><table class="tbl">
        <thead><tr><th>${t("rfq_name")}</th><th>${t("dh_cond")}</th><th>${t("sl_price")}</th><th>${t("dh_market")}</th><th>${t("sl_stock")}</th><th>${t("dh_eta")}</th><th>${t("dh_wty")}</th><th></th></tr></thead><tbody>
        ${rows.map(x => { const lo = dhLowest(x.p, x.o.cond); return `
          <tr><td><div class="cell-part"><img src="img/${x.p.img}.jpg" alt=""><div><b>${esc(x.p.name)}</b><span>${esc(x.p.oem)}</span></div></div></td>
          <td><span class="chip ${condCls(x.o.cond)}">${esc(condLabel(x.o.cond))}</span></td>
          <td><b>${fmt(x.o.price)}</b></td>
          <td>${lo >= x.o.price ? `<span class="dh-cheap">✓ ${t("dh_cheapest")}</span>` : `<span class="txt-warn">${fmt(lo)}</span>`}</td>
          <td><b class="${x.o.stock === 0 ? "txt-bad" : x.o.stock <= 5 ? "txt-warn" : ""}">${x.o.stock}</b></td>
          <td><small>${etaLabel(x.o.eta)}</small></td>
          <td><small>${esc(x.o.wty || "—")}</small></td>
          <td class="dh-row-acts">
            <button class="btn btn-ghost btn-xs" data-action="sl-edit" data-id="${x.p.id}" data-cond="${x.o.cond}">✎ ${t("dh_edit")}</button>
            ${x.o.stock <= 5 ? `<button class="btn btn-ghost btn-xs" data-action="sl-restock" data-id="${x.p.id}" data-cond="${x.o.cond}">＋ ${t("sl_stock")}</button>` : ""}
          </td></tr>`; }).join("")}
        </tbody></table></div>
      <p class="pcard-note">📌 ${rows.length}/${mine.length} · ${t("sl_stale")} · ${t("price_watch")}</p>
    </div>` : ""}

    ${tab === "ord" ? `
    <div class="dh-card">
      <div class="px-head"><h3>${t("dh_pending_q")}</h3><button class="btn btn-ghost btn-xs" data-action="toast" data-msg="Dispatch photos uploaded (Q070)">📷 ${t("dispatch_photo")}</button></div>
      <div class="dh-accept">
        <div class="dh-acc"><div><b>FDX-20876</b><span>Front Brake Pad Set ×1 · ${fmt(1240)}</span><em>⏱ SLA 18 ${t("hrs")} ${t("dh_left")}</em></div>
          <div class="ac-acts"><button class="btn btn-acc btn-sm" data-action="sl-accept">✓ ${t("accept_sl")}</button><button class="btn btn-ghost btn-xs" data-action="sl-ship" data-oid="FDX-20876">📦 ${t("dh_ship_act")}</button></div></div>
        <div class="dh-acc"><div><b>FDX-20871</b><span>Engine Oil Filter ×1 + Motul 5W-30 ×1 · ${fmt(3235)}</span><em>⏱ SLA 21 ${t("hrs")} ${t("dh_left")}</em></div>
          <div class="ac-acts"><button class="btn btn-acc btn-sm" data-action="sl-accept">✓ ${t("accept_sl")}</button><button class="btn btn-ghost btn-xs" data-action="sl-ship" data-oid="FDX-20871">📦 ${t("dh_ship_act")}</button></div></div>
      </div>
    </div>
    <div class="dh-card">
      <h3>${t("my_orders")}</h3>
      <div class="tbl-wrap"><table class="tbl">
        <thead><tr><th>${t("order_no")}</th><th>${t("f_cat")}</th><th>${t("qty")}</th><th>${t("dh_gross")}</th><th>${t("dh_status")}</th><th>${t("dh_courier")}</th><th></th></tr></thead><tbody>
        ${myOrders.map(({ o, its }) => { const val = its.reduce((a, it) => a + it.price * it.q, 0); const multi = o.items.some(it => it.seller !== "s3"); return `
          <tr><td><b>${o.id}</b><br><small class="hint">${esc(o.date)}</small></td>
          <td>${its.map(it => { const p = partById(it.p); return `${esc(p ? p.name : it.p)}<br><small class="hint">${esc(condLabel(it.cond))} × ${it.q}</small>`; }).join("")}</td>
          <td>${its.reduce((a, it) => a + it.q, 0)}</td>
          <td><b>${fmt(val)}</b></td>
          <td><span class="dh-pill s${o.status}">${t("st" + o.status)}</span>${o.pay ? `<br><small class="hint">${String(o.pay).toUpperCase()}</small>` : ""}</td>
          <td>${o.ship ? `<small>${esc(o.ship.courier)}<br><span class="mono hint">${esc(o.ship.tracking)}</span></small>` : `<small class="hint">—</small>`}</td>
          <td class="dh-row-acts">
            ${o.status === 1 ? `<button class="btn btn-acc btn-xs" data-action="sl-accept-o" data-oid="${o.id}">✓ ${t("accept_sl")}</button>` : ""}
            ${o.status < 4 && !o.ship ? `<button class="btn btn-ghost btn-xs" data-action="sl-ship" data-oid="${o.id}" ${multi ? `title="${t("dh_multi")}"` : ""}>📦 ${t("dh_ship_act")}</button>` : ""}
            <button class="btn btn-ghost btn-xs" data-action="toast" data-msg="Shipping label generated (Q264)" title="${t("print_lbl")}">🖨</button>
          </td></tr>`; }).join("") || `<tr><td colspan="7" class="hint">${t("no_results_t")}</td></tr>`}
        </tbody></table></div>
    </div>` : ""}

    ${tab === "settle" ? `
    ${(() => {
      const R = [
        ["S-212", "FDX-20761", 24890, "24 Nov", "paid"], ["S-209", "FDX-20740", 10854, "17 Nov", "paid"],
        ["S-208", "FDX-20722", 7869, "10 Nov", "hold"], ["S-207", "FDX-20698", 2083, "3 Nov", "paid"],
        ["S-205", "FDX-20671", 9640, "27 Oct", "paid"], ["S-203", "FDX-20654", 4280, "20 Oct", "paid"],
      ].map(([no, ono, net, date, st]) => { const gross = Math.round(net / 0.86); return { no, ono, gross, net, date, st }; });
      const paid = R.filter(r => r.st === "paid").reduce((a, r) => a + r.net, 0);
      const next = 42800;
      return `
    <div class="dh-kpis">
      <div class="dh-kpi"><span>${t("dh_next_pay")}</span><b class="ok">${fmt(next)}</b><em>T+7 · 24 Nov</em></div>
      <div class="dh-kpi"><span>${t("dh_in_transit")}</span><b>${fmt(22100)}</b><em>2 ${t("sl_nav_ord").toLowerCase()}</em></div>
      <div class="dh-kpi"><span>${t("dh_paid_out")}</span><b>${fmt(paid)}</b><em>5 ${t("dh_settle_sum").toLowerCase()}</em></div>
      <div class="dh-kpi"><span>${t("dh_commission")}</span><b>12%</b><em>${t("dh_gateway")}: 2%</em></div>
    </div>
    <div class="dh-card">
      <div class="px-head"><h3>${t("dh_settle_sum")}</h3><button class="btn btn-ghost btn-sm" data-action="stmt">📄 ${t("dl_pdf")}</button></div>
      <p class="pcard-note">🔒 ${t("settle_note")}</p>
      <div class="tbl-wrap"><table class="tbl">
        <thead><tr><th>#</th><th>${t("order_no")}</th><th>${t("dh_gross")}</th><th>${t("dh_commission")}</th><th>${t("dh_gateway")}</th><th>${t("dh_net")}</th><th>${t("dh_expected")}</th><th>${t("dh_status")}</th></tr></thead><tbody>
        ${R.map(r => { const c = Math.round(r.gross * 0.12); const g = Math.round(r.gross * 0.02); return `
          <tr><td class="mono">${r.no}</td><td class="mono"><b>${r.ono}</b></td><td>${fmt(r.gross)}</td>
          <td class="hint">−${fmt(c)}</td><td class="hint">−${fmt(g)}</td><td><b>${fmt(r.net)}</b></td><td class="hint">${r.date}</td>
          <td><span class="dh-pill ${r.st === "paid" ? "ok" : r.st === "hold" ? "bad" : "warn"}">${r.st === "paid" ? t("dh_paid_out") : r.st === "hold" ? "Hold — dispute" : t("dh_in_transit")}</span></td></tr>`; }).join("")}
        </tbody></table></div>
    </div>`; })()}` : ""}

    ${tab === "ads" ? `
    <div class="dh-grid2">
      <div class="dh-card"><h3>📣 ${t("ads_t")}</h3>
        <p class="pcard-note">${t("ads_d")}</p>
        <div class="dh-kpis" style="grid-template-columns:repeat(3,1fr)">
          <div class="dh-kpi"><span>${t("ads_clicks")}</span><b>1,284</b></div>
          <div class="dh-kpi"><span>${t("ads_cpc")}</span><b>₹${S.ads.cpc}</b></div>
          <div class="dh-kpi"><span>${t("ads_spend")}</span><b>${fmt(S.ads.cpc * 1284)}</b></div>
        </div>
        <label class="ads-budget"><span>${t("ads_budget")}: <b>₹${S.ads.budget}</b>/day (Q300)</span>
          <input type="range" min="100" max="3000" step="100" value="${S.ads.budget}" data-action="ads-budget"></label>
        <div class="bars">${ser.rev.slice(0, 7).map((v, i) => `<div class="bar-col"><i style="height:${Math.round(28 + (hashInt("ad" + i) % 58))}%"></i><span>W${i + 1}</span></div>`).join("")}</div>
        <p class="pcard-note">📊 ${t("ads_clicks")} only — Q410</p>
      </div>
      <div class="dh-card"><h3>🥇 ${t("ad_sellers") || "Sponsored ranking rules"}</h3>
        <ul class="rule-list">
          <li>✓ ${t("sponsored")} — clearly labelled (Q182/Q034)</li>
          <li>✓ Sponsored never becomes default unless eligible &amp; disclosed (Q190)</li>
          <li>✓ Balanced ranking weighs rating + return rate (Q384)</li>
          <li>✓ Cheapest offer default; buyer may override (CMP-101)</li>
        </ul>
      </div>
    </div>` : ""}

    ${tab === "sub" ? `
    <p class="pcard-note rv">💎 ${t("sub_per_mo")} · ${t("sub_grace")} · ${t("sub_inv")}</p>
    <div class="plans-grid rv">
      ${DB.plans.map(pl => `
      <div class="plan-card ${pl.id === "pro" ? "best" : ""} rv">
        ${pl.id === "pro" ? `<span class="plan-tag">${t("sub_cur")}</span>` : ""}
        <h3>${esc(S.lang === "hi" ? pl.hi : S.lang === "mr" ? pl.mr : pl.en)}</h3>
        <div class="pl-price"><b>${pl.price ? "₹" + pl.price.toLocaleString("en-IN") : t("sub_free")}</b><span>${pl.price ? t("per_mo") : ""}</span></div>
        <ul>${(S.lang === "hi" ? pl.feat_hi : S.lang === "mr" ? pl.feat_mr : pl.feat_en).map(f => `<li>✓ ${esc(f)}</li>`).join("")}</ul>
        <button class="btn ${pl.id === "pro" ? "btn-ghost" : "btn-cart"} btn-sm" data-action="sub-pick" data-plan="${pl.id}" ${pl.id === "pro" ? "disabled" : ""}>${pl.id === "pro" ? t("sub_cur") : t("sub_pick")}</button>
      </div>`).join("")}
    </div>` : ""}

      </div>
    </div>
  </div>`;
};

/* ---------------- GARAGE WORKSPACE (B2B) ---------------- */
VIEWS.workspace = function () {
  const items = (S.wsPad || []).map(o => ({ o, p: DB.parts.find(x => norm(x.oem) === norm(o) || x.oes.some(e => norm(e) === norm(o))) }));
  const exGst = S.wsExGst !== false;
  const price = v => exGst ? v / 1.18 : v;
  return `<div class="wrap portal-page">
    <div class="pp-head rv">
      <div><span class="sec-kick">WHOLESALE · B2B PROGRAM</span><h1>🔧 ${t("ws_title")}</h1>
      <p class="pp-meta">Shree Sai Motors — GSTIN 27AAACX1234F1Z5 · ${t("ws_member")}: <b class="plan-badge">PRO GARAGE</b> · ${t("ws_repeat")}: <b>68%</b></p></div>
      <div class="pp-acts"><button class="btn btn-acc btn-sm" data-action="toast" data-msg="${t("ws_priority")}">⚡ ${t("ws_priority")}</button></div>
    </div>

    <div class="kpi-grid rv">
      <div class="kpi"><span>${t("ws_credit")}</span><b>${fmt(150000)}</b><em>${fmt(92000)} ${t("ws_used")}</em><div class="kpi-bar"><i style="width:61%"></i></div></div>
      <div class="kpi"><span>${t("my_orders")} (30 ${t("days")})</span><b>214</b><em>↗ 9%</em></div>
      <div class="kpi"><span>${t("delivery_fee")}</span><b>${fmt(0)}</b><em>${t("ws_contract")}</em></div>
      <div class="kpi"><span>${t("f_delivery")}</span><b>24 ${t("hrs")}</b><em>Delhi NCR hub</em></div>
    </div>

    <div class="portal-grid ws-grid">
      <div class="pcard-x rv">
        <h3>⌨️ ${t("ws_quick")}</h3>
        <p class="pcard-note">${t("ws_quick_ph")}</p>
        <textarea id="wsPad" rows="4" class="ws-ta" placeholder="16510-M79J00&#10;0986494004&#10;ZVTS-16580">${esc((S.wsPad || []).join("\n"))}</textarea>
        <div class="ws-acts">
          <button class="btn btn-cart btn-sm" data-action="ws-parse">🔍 ${t("ws_add")}</button>
          <label class="co-check"><input type="checkbox" ${exGst ? "checked" : ""} data-action="ws-gst" ><span>${t("ws_exgst")}</span></label>
        </div>
        ${items.length ? `<div class="ws-items">${items.map(it => it.p ? `
          <div class="ws-item ok"><img src="img/${it.p.img}.jpg" alt=""><div><b>${esc(it.p.name.slice(0, 36))}</b><span>${esc(it.p.oem)} · ${esc(it.p.brand)}</span></div>
            <b>${fmt(Math.round(price(it.p.from) / 10) * 10)}</b>${exGst ? `<em>+GST</em>` : ""}</div>` : `
          <div class="ws-item no"><div><b>${esc(it.o)}</b><span>${t("no_results_t")}</span></div><button class="btn btn-ghost btn-xs" data-action="rfq-quick" data-q="${esc(it.o)}">${t("request_part")}</button></div>`).join("")}
          <button class="btn btn-acc btn-block" data-action="ws-add-all">${t("add_all")} ${exGst ? "(ex-GST)" : ""}</button>
        </div>` : ""}
      </div>
      <div class="pcard-x rv" style="--d:80ms">
        <h3>🤝 ${t("ws_contract")}</h3>
        <table class="mini-tbl"><thead><tr><th>${t("f_cat")}</th><th>${t("f_cond")}</th><th>${t("discount")}</th></tr></thead><tbody>
          ${[["Brakes", "OEM / OES", "−6%"], ["Filters", "OEM / OES", "−8%"], ["Electrical", "OES / REFA", "−5%"], ["Engine", "OES", "−4%"], ["Tyres", "OES", "−3%"]].map(r => `<tr><td>${r[0]}</td><td>${r[1]}</td><td class="txt-ok">${r[2]}</td></tr>`).join("")}
        </tbody></table>
        <p class="pcard-note">💳 ${t("ws_credit")}: ${t("ws_used")} ${fmt(92000)} / ${fmt(150000)} — ${t("sp_sla")}</p>
        <h3 style="margin-top:16px">🔔 ${t("urgent_garage")}</h3>
        <p class="pcard-note">${t("h_support_d")}</p>
      </div>
    </div>
  </div>`;
};

/* ---------------- ADMIN ---------------- */
VIEWS.admin = function () {
  const A = DB.admin;
  const liveFails = S.fitFails.slice(-5);
  return `<div class="wrap portal-page">
    <div class="pp-head rv">
      <div><span class="sec-kick">RPT-101</span><h1>${t("ad_title")} — ${t("ad_daily")}</h1>
      <p class="pp-meta">Fixit Drive · ${esc(DB.meta.cities.join(" · "))} · ${t("ad_role_note")}</p></div>
      <div class="pp-acts"><button class="btn btn-ghost btn-sm" data-action="toast" data-msg="Daily summary shared to founder dashboard">📤 ${t("ad_daily")}</button></div>
    </div>

    <div class="kpi-grid rv">
      <div class="kpi"><span>${t("ad_k_orders")}</span><b>${A.kpi.orders}</b><em>${fmt(A.kpi.value)}</em></div>
      <div class="kpi"><span>${t("ad_k_gmv")}</span><b>${(A.kpi.gmv / 1e5).toFixed(1)}L</b><em>↗ 9.4%</em></div>
      <div class="kpi"><span>${t("ad_k_sellers")}</span><b>+${A.kpi.newSellers}</b><em>2 ${t("ad_approve")}</em></div>
      <div class="kpi"><span>${t("ad_k_buyers")}</span><b>+${A.kpi.newBuyers}</b><em>↗ 14%</em></div>
      <div class="kpi warn"><span>${t("ad_k_fitfail")}</span><b>${A.kpi.orders ? 37 + S.fitFails.length : 0}</b><em>live +${S.fitFails.length}</em></div>
      <div class="kpi"><span>${t("ad_k_returns")}</span><b>14</b><em>2 ${t("ad_refund_q")}</em></div>
    </div>

    <div class="portal-grid">
      <div class="pcard-x rv"><h3>${t("ad_rev")}</h3>${svgLine(A.revenue)}
        <div class="lc-leg"><span><i class="lg1"></i>GMV (₹L)</span><span><i class="lg2"></i>Revenue (₹L)</span></div></div>
      <div class="pcard-x rv" style="--d:70ms"><h3>${t("ad_cond_split")}</h3>${donut(A.condSplit)}</div>
    </div>

    <div class="portal-grid triple">
      <div class="pcard-x rv"><h3>${t("ad_cat_split")}</h3>${svgBars(A.catSplit.slice(0, 6).map(x => ({ k: catName(x.k === "other" ? "filters" : x.k), v: x.v })))}</div>
      <div class="pcard-x rv" style="--d:70ms"><h3>${t("ad_dispatch")}</h3>
        <div class="rank-list">${A.dispatch.map(d => `<div class="rank-row"><span>${esc(d.s.split(" ")[0])}</span><div class="rb-bar"><i style="width:${d.v}%"></i></div><b>${d.v}%</b></div>`).join("")}</div></div>
      <div class="pcard-x rv" style="--d:140ms"><h3>${t("ad_ret_reason")}</h3>
        <div class="rank-list">${A.retReasons.map(d => `<div class="rank-row"><span>${esc(d.m.split(" ")[1] || d.m)}</span><div class="rb-bar warn"><i style="width:${d.v * 2.5}%"></i></div><b>${d.v}</b></div>`).join("")}
        <p class="pcard-note">${A.retReasons.map(d => esc(d.r)).join(" · ")}</p></div>
      </div>
    </div>

    <div class="pcard-x rv"><h3>👥 ${t("ad_sellers_tbl")}</h3>
      <div class="tbl-wrap"><table class="tbl">
        <thead><tr><th>Seller</th><th>Type</th><th>City</th><th>Rating</th><th>Return rate</th><th>Plan</th><th>Status</th><th></th></tr></thead><tbody>
        ${DB.sellers.map(s => `<tr><td><b>${esc(s.name)}</b>${s.verified ? ' <i class="vbadge">✓</i>' : ""}</td><td>${esc(s.type)}</td><td>${esc(s.city)}</td><td>${stars(s.rating, 1)} ${s.rating}</td><td class="${s.ret > 7 ? "txt-warn" : ""}">${s.ret}%</td><td>${esc(s.plan)}</td>
          <td><span class="chip ${s.verified ? "c-oem" : "c-sal"}">${s.verified ? "Active" : "Review"}</span></td>
          <td>${s.verified ? `<button class="btn btn-ghost btn-xs" data-action="adm-suspend" data-id="${s.id}">${t("ad_suspend")}</button>` : `<button class="btn btn-acc btn-xs" data-action="adm-approve" data-id="${s.id}">${t("ad_approve")}</button>`}</td></tr>`).join("")}
        ${A.pending.map(p2 => `<tr class="pend"><td><b>${esc(p2.n)}</b></td><td>${esc(p2.ty)}</td><td>${esc(p2.c)}</td><td>—</td><td>—</td><td>—</td><td><span class="chip c-oes">${p2.docs === "complete" ? "Docs ✓" : "Docs pending"}</span></td>
          <td><button class="btn btn-acc btn-xs" data-action="adm-approve" data-id="${esc(p2.n)}">${t("ad_approve")}</button></td></tr>`).join("")}
        </tbody></table></div>
      <p class="pcard-note">⚖️ ${t("ad_appeal")} · high-risk dual review</p>
    </div>

    <div class="portal-grid triple">
      <div class="pcard-x rv"><h3>🕳 ${t("ad_gaps_t")}</h3>
        <div class="gap-list">${A.gaps.map(g => `<div class="gap-row"><span>“${esc(g.q)}”</span><b>${g.n}×</b><span class="chip c-oes">${esc(g.c)}</span></div>`).join("")}
        ${liveFails.map(f => `<div class="gap-row live"><span>“${esc(f.q)}” ${f.veh ? "· " + esc(f.veh) : ""}</span><b>LIVE</b><span class="chip c-refa">just now</span></div>`).join("")}
        </div></div>
      <div class="pcard-x rv" style="--d:70ms"><h3>💳 ${t("ad_refund_q")}</h3>
        <div class="gap-list">
          ${[["FDX-20722 · ₹8,990 — Grade A claim", "ops.manager@fixitdrive"], ["FDX-20671 · ₹4,130 — damaged in transit", "ops.manager@fixitdrive"]].map(r => `<div class="gap-row"><span>${esc(r[0])}</span><button class="btn btn-acc btn-xs" data-action="adm-refund" data-id="${esc(r[0])}">${t("ad_approve")}</button></div>`).join("")}
        </div>
        <p class="pcard-note">Refunds above threshold — ${t("ad_role_note")} · dual approval for high-value (ADM-101 rec: ₹10,000)</p></div>
      <div class="pcard-x rv" style="--d:140ms"><h3>🎧 ${t("ad_tickets")}</h3>
        <div class="gap-list">${A.tickets.map(x => `<div class="gap-row"><span><b>${x.id}</b> ${esc(x.s)}</span><span class="chip ${x.st === "open" ? "c-sal" : "c-oem"}">${x.st}</span></div>`).join("")}
        <p class="pcard-note">SLA: ${t("sp_sla")} · escalate after SLA, time + value (SUP-101)</p></div>
      </div>
    </div>

    <div class="pcard-x rv"><h3>🧾 ${t("ad_audit")}</h3>
      <div class="audit-list">${A.audit.map(a => `<div class="audit-row"><span>${esc(a.a)}</span><em>${esc(a.w)} · ${esc(a.t)}</em></div>`).join("")}</div>
    </div>
  </div>`;
};

/* ---------------- SUPPORT ---------------- */
VIEWS.support = function () {
  const faq = DB.faq[S.lang] || DB.faq.en;
  return `<div class="wrap sup-page">
    <div class="sup-hero rv">
      <h1>${t("sp_title")}</h1><p>${t("sp_sub")}</p>
      <div class="sup-badges"><span>🕘 ${t("sp_hours")}: ${t("sp_hours_v")}</span><span>⚡ ${t("sp_sla")}</span><span>🇮🇳 EN · हिंदी · मराठी</span></div>
    </div>
    <div class="sup-ch-grid">
      <a class="sup-ch rv" href="tel:+919822030002"><b>📞 ${t("sp_phone")}</b><span>+91 98220 30002</span><em>${t("sp_hours_v")}</em></a>
      <a class="sup-ch rv" style="--d:60ms" href="#/support"><b>💬 ${t("sp_wa")}</b><span>+91 98220 30002</span><em>${t("notif_note").slice(0, 40)}…</em></a>
      <a class="sup-ch rv" style="--d:120ms" href="mailto:support@fixitdrive.in"><b>✉️ ${t("sp_email")}</b><span>support@fixitdrive.in</span><em>${t("sp_sla")}</em></a>
      <div class="sup-ch rv ticket-ch" style="--d:180ms"><b>🎫 ${t("sp_ticket")}</b><span>${t("tk_track") || "Track status"}</span>
        <div class="tk-form">
          <input id="tkSubject" placeholder="${t("tk_subject")}">
          <input id="tkOrder" placeholder="${t("tk_order")}">
          <textarea id="tkMsg" rows="2" placeholder="${t("tk_msg")}"></textarea>
          <button class="btn btn-acc btn-sm" data-action="ticket-send">${t("tk_send")}</button>
        </div>
      </div>
    </div>
    ${S.tickets.length ? `<div class="pcard-x rv"><h3>${t("my_tickets")}</h3>
      <div class="gap-list">${S.tickets.map(x => `<div class="gap-row"><span><b>${x.id}</b> ${esc(x.s)}</span><span class="chip ${x.st === "open" ? "c-sal" : "c-oem"}">${x.st === "open" ? t("tk_open") : t("tk_ans")}</span></div>`).join("")}</div>
    </div>` : ""}
    <div class="pcard-x faq-card rv">
      <h3>${t("sp_faq")}</h3>
      <div class="faq-list">
        ${faq.map(([q, a], i) => `<details class="faq-it" ${i === 0 ? "open" : ""}><summary>${esc(q)}</summary><p>${esc(a)}</p></details>`).join("")}
      </div>
    </div>
    <div class="pcard-note center rv">🚗 ${t("urgent_garage")}</div>
  </div>`;
};

/* ---------------- TRUST ---------------- */
VIEWS.trust = function () {
  const blocks = [
    ["tr_pure_t", "tr_pure_d", "🏛"],
    ["tr_insp_t", "tr_insp_d", "🔬"],
    ["tr_prov_t", "tr_prov_d", "🔗"],
    ["tr_serial_t", "tr_serial_d", "📷"],
    ["tr_anti_t", "tr_anti_d", "🛡"],
    ["tr_fit_t", "tr_fit_d", "🎯"],
  ];
  return `<div class="wrap trust-page">
    <div class="sup-hero rv">
      <span class="sec-kick">MKT-101 · MKT-102</span>
      <h1>${t("tr_title")}</h1><p>${t("tr_sub")}</p>
    </div>
    <div class="trust-grid">
      ${blocks.map(([k1, k2, ic], i) => `<div class="trust-card rv" style="--d:${i * 70}ms"><span class="tc-ic">${ic}</span><b>${t(k1)}</b><p>${t(k2)}</p></div>`).join("")}
    </div>
    <div class="grade-grid">
      <div class="grade-card gA rv"><span class="gbadge">A</span><b>${t("h_gradea")}</b><p>${t("h_gradea_d")}</p></div>
      <div class="grade-card gB rv" style="--d:80ms"><span class="gbadge">B</span><b>${t("h_gradeb")}</b><p>${t("h_gradeb_d")}</p></div>
      <div class="grade-card gC rv" style="--d:160ms"><span class="gbadge">C</span><b>${t("h_gradec")}</b><p>${t("h_gradec_d")}</p></div>
    </div>
    <div class="pcard-note center rv">📊 ${t("changelog_t")} — ${t("changelog_d")}</div>
  </div>`;
};

/* ---------------- POLICIES ---------------- */
VIEWS.policy = function (r) {
  const kind = r.id || "returns";
  const titles = { returns: "pol_returns", warranty: "pol_warranty", privacy: "pol_privacy" };
  const intros = { returns: "pol_intro_ret", warranty: "pol_intro_wty", privacy: "pol_intro_priv" };
  const rows = kind === "returns" ? [
    [t("pol_lbl_genuine"), t("pol_none"), t("pol_photos"), t("pol_seller_pays")],
    [t("pol_lbl_a"), t("pol_30d"), t("evid_bench") + " · " + t("evid_serial"), t("pol_seller_pays")],
    [t("pol_lbl_b"), t("pol_15d"), t("evid_invoice") + " · " + t("evid_serial"), t("pol_seller_pays")],
    [t("pol_lbl_c"), t("pol_7d"), t("evid_repair"), t("pol_seller_pays")],
  ] : kind === "warranty" ? [
    [t("pol_lbl_genuine"), esc(DB.parts[0] && DB.parts[0].warranty), t("pol_lbl_proof") + ": Invoice", "—"],
    [t("pol_lbl_a"), t("pol_30d"), "Invoice · installation proof · test report · photos", t("pol_seller_pays")],
    [t("pol_lbl_b"), t("pol_15d"), "Invoice · function test report", t("pol_seller_pays")],
    [t("pol_lbl_c"), t("pol_7d"), "Invoice · repair disclosure · fitment test", t("pol_seller_pays")],
  ] : [
    [t("no_rc"), "RC never collected", "—"],
    [t("pol_lbl_proof"), "Retention limits", t("sp_hours_v")],
    ["Data deletion", "On request", "Subject to legal retention exceptions"],
    ["Fitment staff access", "Role-based", "Authorised fitment staff only"],
  ];
  const heads = kind === "privacy" ? [t("f_cat"), "Policy", "Scope"] : [t("pol_lbl_window"), t("pol_lbl_bearer"), t("pol_lbl_proof"), t("pol_lbl_proof")];
  return `<div class="wrap policy-page">
    <div class="sup-hero rv"><span class="sec-kick">Fixit Drive · ${esc(DB.meta.entity)}</span><h1>${t(titles[kind] || titles.returns)}</h1></div>
    <p class="pol-intro rv">${t(intros[kind] || intros.returns)}</p>
    <div class="tbl-wrap rv" style="--d:80ms"><table class="tbl pol-tbl">
      <thead><tr>${heads.map(h => `<th>${h}</th>`).join("")}</tr></thead>
      <tbody>${rows.map(r2 => `<tr>${r2.map((c, i) => i === 0 ? `<td><b>${c}</b></td>` : `<td>${c}</td>`).join("")}</tr>`).join("")}</tbody>
    </table></div>
    <div class="pol-links rv">
      <a href="#/policy/returns" class="${kind === "returns" ? "on" : ""}">${t("pol_returns")}</a>
      <a href="#/policy/warranty" class="${kind === "warranty" ? "on" : ""}">${t("pol_warranty")}</a>
      <a href="#/policy/privacy" class="${kind === "privacy" ? "on" : ""}">${t("pol_privacy")}</a>
    </div>
    <p class="pcard-note center rv">${t("pol_rights")} · ${t("grievance")}</p>
  </div>`;
};
