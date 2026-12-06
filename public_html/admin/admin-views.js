/* Fixit Drive Admin v2 — views: dashboard, orders, products+offers. */
"use strict";

/* =================== DASHBOARD =================== */
let DASH_DAYS = 30;
let DASH_RANGE = null;   /* {from, to} custom range */
async function viewDash() {
  const qs = DASH_RANGE ? `?from=${DASH_RANGE.from}&to=${DASH_RANGE.to}` : `?days=` + DASH_DAYS;
  const [statsJ, serJ] = await Promise.all([
    api("/admin/stats"),
    api("/admin/series" + qs),
  ]);
  const s = statsJ.stats, ser = serJ.series || [];
  const fin = s.finance || {}, gov = s.governance || {};
  TODO_COUNTS = Object.assign({}, s.todo || {});
  TODO_COUNTS.returns_open = gov.returns_open || 0;
  TODO_COUNTS.risk_open = gov.risk_open || 0;
  TODO_COUNTS.kyc_pending = gov.kyc_pending || 0;
  TODO_COUNTS.flagged_content = (gov.reviews_flagged || 0) + (gov.qa_flagged || 0) + (gov.offers_flagged || 0);
  renderSidebar();

  /* period sums + delta vs previous equal-length period (v5: server-provided cmp) */
  const sum = arr => arr.reduce((a, x) => a + x, 0);
  const rev = ser.map(x => x.revenue), ords = ser.map(x => x.orders), comm = ser.map(x => x.commission || 0);
  const revNow = sum(rev), ordsNow = sum(ords), commNow = sum(comm);
  const cmp = serJ.cmp || {};
  const dPct = (now, prev) => prev > 0 ? Math.round((now - prev) / prev * 100) : (now > 0 ? 100 : 0);
  const revD = dPct(revNow, cmp.revenue || 0), ordD = dPct(ordsNow, cmp.orders || 0), commD = dPct(commNow, cmp.commission || 0);
  const aov = ordsNow > 0 ? revNow / ordsNow : 0;
  const delta = d => d > 0 ? `<span class="d up">▲ ${d}%</span>` : d < 0 ? `<span class="d down">▼ ${Math.abs(d)}%</span>` : `<span class="d flat">—</span>`;
  const perLbl = DASH_RANGE ? `${DASH_RANGE.from} → ${DASH_RANGE.to}` : t("kpi_" + DASH_DAYS);

  const td = s.todo || {};
  const govTiles = [
    { n: gov.kyc_pending, l: t("todo_kyc"), go: "sellers", hot: false },
    { n: gov.returns_open, l: t("todo_returns"), go: "returns", hot: false },
    { n: gov.risk_open, l: t("todo_risk"), go: "risk", hot: (gov.risk_high || 0) > 0 },
    { n: TODO_COUNTS.flagged_content, l: t("todo_flags"), go: "moderation", hot: false },
  ];
  $("#main").innerHTML = `
  <div class="toolbar" style="margin-bottom:0;flex-wrap:wrap">
    <input type="date" id="dashFrom" value="${DASH_RANGE ? DASH_RANGE.from : ""}" style="width:auto" title="${esc(t("from"))}">
    <span class="hint">→</span>
    <input type="date" id="dashTo" value="${DASH_RANGE ? DASH_RANGE.to : ""}" style="width:auto" title="${esc(t("to"))}">
    <button class="btn ghost sm" id="dashGo">${esc(t("apply_range"))}</button>
    <div class="sp"></div>
    <div class="seg" style="display:flex;gap:0">
      ${[7, 30, 90].map(d => `<button class="btn ghost sm ${!DASH_RANGE && DASH_DAYS === d ? "onper" : ""}" data-d="${d}" style="${!DASH_RANGE && DASH_DAYS === d ? "border-color:var(--acc);color:var(--acc-d)" : ""}">${esc(t("kpi_" + d))}</button>`).join("")}
    </div>
  </div>
  <div class="kpis" style="margin-top:12px">
    <div class="card kpi"><div class="k">${esc(t("kpi_rev"))} · ${esc(perLbl)}</div><div class="v ok">${inrK(revNow)}</div>${delta(revD)}</div>
    <div class="card kpi"><div class="k">${esc(t("kpi_orders"))} · ${esc(perLbl)}</div><div class="v">${ordsNow}</div>${delta(ordD)}</div>
    <div class="card kpi"><div class="k">${esc(t("kpi_aov"))}</div><div class="v acc">${inr(aov)}</div></div>
    <div class="card kpi"><div class="k">${esc(t("kpi_newcust"))}</div><div class="v">${s.new_customers7 ?? 0}</div></div>
    <div class="card kpi"><div class="k">${esc(t("kpi_cod"))}</div><div class="v">${inr(s.revenue_cod)}</div></div>
    <div class="card kpi"><div class="k">${esc(t("kpi_oos"))}</div><div class="v ${s.parts_out_of_stock ? "bad" : ""}">${s.parts_out_of_stock}</div></div>
  </div>

  <div class="kpis">
    <div class="card kpi"><div class="k">${esc(t("kpi_comm"))} · ${esc(perLbl)}</div><div class="v acc">${inrK(commNow)}</div>${delta(commD)}</div>
    <div class="card kpi"><div class="k">${esc(t("kpi_take"))}</div><div class="v">${(fin.take_rate ?? 0).toFixed(1)}%</div><div class="d flat">${esc(t("all_time"))}</div></div>
    <div class="card kpi"><div class="k">${esc(t("kpi_due"))}</div><div class="v">${inrK(fin.seller_due_eligible ?? 0)}</div><div class="d flat">T+7 · ${inrK(fin.seller_due ?? 0)}</div></div>
    <div class="card kpi"><div class="k">${esc(t("kpi_gmv"))}</div><div class="v">${inrK(fin.gmv_delivered ?? 0)}</div><div class="d flat">${inrK(fin.commission_paid ?? 0)} ${esc(t("fin_paid")).toLowerCase()}</div></div>
    <div class="card kpi"><div class="k">${esc(t("kpi_payouts"))}</div><div class="v">${inrK(fin.payouts_processing ?? 0)}</div><div class="d flat">→ ${esc(t("nav_finance"))}</div></div>
  </div>

  <div class="card panel">
    <h2>${esc(t("chart_rev"))} · ${esc(t("chart_orders"))} · ${esc(t("kpi_comm"))}</h2>
    ${svgChart(ser, ser.map(x => x.commission || 0))}
  </div>

  <div class="card panel">
    <h2>${esc(t("todo"))}</h2>
    <div class="todo-grid">
      <div class="card todo ${td.placed ? "hot" : ""}" data-go="orders" data-f="status:placed"><div class="n">${td.placed ?? 0}</div><div class="l">${esc(t("todo_confirm"))}</div></div>
      <div class="card todo ${td.cod_pending ? "hot" : ""}" data-go="orders" data-f="pay_status:pending"><div class="n">${td.cod_pending ?? 0}</div><div class="l">${esc(t("todo_cod"))}</div></div>
      <div class="card todo ${govTiles[0].n ? "mid" : ""}" data-go="sellers"><div class="n">${govTiles[0].n}</div><div class="l">${esc(govTiles[0].l)}</div></div>
      <div class="card todo ${govTiles[1].n ? "mid" : ""}" data-go="returns"><div class="n">${govTiles[1].n}</div><div class="l">${esc(govTiles[1].l)}</div></div>
      <div class="card todo ${govTiles[2].n ? "hot" : ""}" data-go="risk"><div class="n">${govTiles[2].n}</div><div class="l">${esc(govTiles[2].l)}</div></div>
      <div class="card todo ${govTiles[3].n ? "mid" : ""}" data-go="moderation"><div class="n">${govTiles[3].n}</div><div class="l">${esc(govTiles[3].l)}</div></div>
      <div class="card todo ${td.out_of_stock ? "mid" : ""}" data-go="products" data-f="active:1"><div class="n">${td.out_of_stock ?? 0}</div><div class="l">${esc(t("todo_oos"))}</div></div>
      <div class="card todo ${td.low_stock ? "mid" : ""}" data-go="dash"><div class="n">${td.low_stock ?? 0}</div><div class="l">${esc(t("todo_low"))}</div></div>
      <div class="card todo ${td.coupons_expiring ? "cool" : ""}" data-go="coupons"><div class="n">${td.coupons_expiring ?? 0}</div><div class="l">${esc(t("todo_exp"))}</div></div>
    </div>
  </div>

  <div style="display:grid;grid-template-columns:1.4fr 1fr;gap:16px;align-items:start" id="dashCols">
    <div class="card panel">
      <h2>${esc(t("recent"))}</h2>
      <div class="tbl-wrap"><table><thead><tr>
        <th>${esc(t("order"))}</th><th>${esc(t("customer"))}</th><th>${esc(t("total"))}</th><th>${esc(t("payment"))}</th><th>${esc(t("status"))}</th><th class="hide-sm">${esc(t("placed_on"))}</th>
      </tr></thead><tbody>
        ${(s.recent_orders || []).map(o => `<tr class="ordrow" data-no="${esc(o.order_no)}" style="cursor:pointer">
          <td class="mono"><b>${esc(o.order_no)}</b></td>
          <td>${esc(o.customer_name)}</td>
          <td><b>${inr(o.total)}</b></td>
          <td><span class="pill ${esc(o.payment_status)}">${esc(payT(o.payment_status))}</span> <span class="pill ${o.payment_method === "razorpay" ? "rzp" : "cod"}">${esc(pmT(o.payment_method))}</span></td>
          <td><span class="pill ${esc(o.order_status)}">${esc(stT(o.order_status))}</span></td>
          <td class="hint hide-sm">${dShort(o.created_at)}</td>
        </tr>`).join("") || `<tr><td colspan="6" class="hint">${esc(t("no_data"))}</td></tr>`}
      </tbody></table></div>
    </div>
    <div>
      <div class="card panel">
        <h2>${esc(t("top_sellers"))}</h2>
        <div class="tbl-wrap"><table style="min-width:0"><thead><tr><th>${esc(t("sellers_t"))}</th><th>${esc(t("nav_orders"))}</th><th>GMV</th><th>KYC</th></tr></thead><tbody>
          ${(serJ.top_sellers || []).map(x => `<tr>
            <td><b>${esc(x.name)}</b><br><span class="mono hint">${esc(x.id)} · ${esc(x.city || "")}</span></td>
            <td>${x.orders}</td><td><b>${inrK(x.gmv)}</b></td>
            <td><span class="pill kyc_${esc(x.kyc_status || "pending")}">${esc(t("kyc_" + (x.kyc_status || "pending")))}</span></td>
          </tr>`).join("") || `<tr><td colspan="4" class="hint">${esc(t("no_data"))}</td></tr>`}
        </tbody></table></div>
      </div>
      <div class="card panel">
        <h2>${esc(t("cat_mix"))}</h2>
        ${catMixHtml(serJ.cat_mix || [])}
      </div>
      <div class="card panel">
        <h2>${esc(t("top_parts"))}</h2>
        <div class="tbl-wrap"><table style="min-width:0"><thead><tr><th>${esc(t("part"))}</th><th>${esc(t("sold"))}</th><th>${esc(t("revenue"))}</th></tr></thead><tbody>
          ${(serJ.top_parts || []).map(p => `<tr><td>${esc(p.part_name)}<br><span class="mono hint">${esc(p.part_id)}</span></td><td>${p.sold}</td><td><b>${inr(p.revenue)}</b></td></tr>`).join("") || `<tr><td colspan="3" class="hint">${esc(t("no_data"))}</td></tr>`}
        </tbody></table></div>
      </div>
    </div>
  </div>`;

  $$("[data-d]").forEach(b => b.addEventListener("click", () => { DASH_DAYS = +b.dataset.d; DASH_RANGE = null; viewDash(); }));
  $("#dashGo").onclick = () => {
    const f = $("#dashFrom").value, to = $("#dashTo").value;
    if (/^\d{4}-\d{2}-\d{2}$/.test(f) && /^\d{4}-\d{2}-\d{2}$/.test(to)) { DASH_RANGE = { from: f, to }; viewDash(); }
    else toast(t("error_occurred") + "date", "bad");
  };
  $$(".ordrow").forEach(r => r.addEventListener("click", () => openOrderModal(r.dataset.no)));
  $$("[data-go]").forEach(el => el.addEventListener("click", () => {
    const f = el.dataset.f || "";
    if (el.dataset.go === "orders") { window._ordPrefill = f; location.hash = "#/orders"; }
    else if (el.dataset.go === "products") { window._prodPrefill = f; location.hash = "#/products"; }
    else location.hash = "#/" + el.dataset.go;
  }));
}

/* --- SVG chart: revenue line/area + order bars + optional commission line --- */
function svgChart(series, commSeries) {
  if (!series.length) return `<div class="hint">${esc(t("no_data"))}</div>`;
  const W = 720, H = 240, P = { l: 46, r: 40, t: 14, b: 26 };
  const hasC = Array.isArray(commSeries) && commSeries.some(v => v > 0);
  const maxR = Math.max(...series.map(x => x.revenue), 1);
  const maxC = hasC ? Math.max(...commSeries, 1) : 1;
  const maxO = Math.max(...series.map(x => x.orders), 1);
  const iw = W - P.l - P.r, ih = H - P.t - P.b;
  const n = series.length;
  const x = i => P.l + (n === 1 ? iw / 2 : (i * iw) / (n - 1));
  const yR = v => P.t + ih - (v / maxR) * ih;
  const yC = v => P.t + ih - (v / maxC) * (ih - 8);
  const bw = Math.max(2, (iw / n) * 0.34);
  let bars = "", pts = [], cpts = [], area;
  series.forEach((d, i) => {
    const h = (d.orders / maxO) * ih;
    bars += `<rect x="${(x(i) - bw / 2).toFixed(1)}" y="${(P.t + ih - h).toFixed(1)}" width="${bw.toFixed(1)}" height="${h.toFixed(1)}" rx="1.5" fill="rgba(46,111,219,.28)"/>`;
    pts.push([x(i), yR(d.revenue)]);
    if (hasC) cpts.push([x(i), yC(commSeries[i])]);
  });
  const line = pts.map((p, i) => (i ? "L" : "M") + p[0].toFixed(1) + "," + p[1].toFixed(1)).join(" ");
  const cline = hasC ? cpts.map((p, i) => (i ? "L" : "M") + p[0].toFixed(1) + "," + p[1].toFixed(1)).join(" ") : "";
  area = line + ` L ${pts[pts.length - 1][0].toFixed(1)},${(P.t + ih).toFixed(1)} L ${pts[0][0].toFixed(1)},${(P.t + ih).toFixed(1)} Z`;
  const gridY = [0, .25, .5, .75, 1].map(f => {
    const yy = P.t + ih - f * ih;
    return `<line x1="${P.l}" y1="${yy}" x2="${W - P.r}" y2="${yy}" stroke="#E3E9F2" stroke-width="1"/>
            <text x="${P.l - 7}" y="${yy + 4}" font-size="11.5" fill="#8896AE" text-anchor="end">${inrK(maxR * f)}</text>`;
  }).join("");
  const xLbl = series.map((d, i) => (i % Math.ceil(n / 7) === 0 && i < n - 1) ? `<text x="${x(i)}" y="${H - 8}" font-size="11.5" fill="#8896AE" text-anchor="middle">${d.d.slice(5)}</text>` : "").join("");
  return `<div class="legend">
      <span><i style="background:var(--acc)"></i>${esc(t("chart_rev"))}</span>
      <span><i style="background:rgba(46,111,219,.45)"></i>${esc(t("chart_orders"))}</span>
      ${hasC ? `<span><i style="background:#18A957"></i>${esc(t("kpi_comm"))}</span>` : ""}
    </div>
    <div class="chart-wrap"><svg viewBox="0 0 ${W} ${H}" style="width:100%;height:auto" preserveAspectRatio="none">
      ${gridY}${bars}
      <path d="${area}" fill="rgba(255,107,26,.10)"/>
      <path d="${line}" fill="none" stroke="var(--acc)" stroke-width="2.4" stroke-linejoin="round" stroke-linecap="round"/>
      ${hasC ? `<path d="${cline}" fill="none" stroke="#18A957" stroke-width="1.8" stroke-dasharray="5 4" stroke-linejoin="round"/>` : ""}
      ${pts.map(p => `<circle cx="${p[0].toFixed(1)}" cy="${p[1].toFixed(1)}" r="2.4" fill="#fff" stroke="var(--acc)" stroke-width="1.6"/>`).join("")}
      ${xLbl}
    </svg></div>`;
}
function catMixHtml(mix) {
  if (!mix.length) return `<div class="hint">${esc(t("no_data"))}</div>`;
  const maxR = Math.max(...mix.map(m => m.revenue), 1);
  return mix.slice(0, 6).map(m => `<div class="mixrow">
    <span class="nm" title="${esc(m.cat)}">${esc(m.cat)}</span>
    <span class="bar"><i style="width:${Math.max(3, m.revenue / maxR * 100).toFixed(1)}%"></i></span>
    <span class="rv">${inrK(m.revenue)}</span>
  </div>`).join("");
}

/* =================== ORDERS =================== */
const ORD_F = { q: "", status: "", pay: "", pay_status: "", from: "", to: "", per: 25, page: 1 };
async function viewOrders() {
  if (window._ordPrefill) {
    const [k, v] = window._ordPrefill.split(":");
    ORD_F[k] = v; ORD_F.page = 1; window._ordPrefill = null;
  }
  const qs = new URLSearchParams();
  if (ORD_F.q) qs.set("q", ORD_F.q);
  if (ORD_F.status) qs.set("status", ORD_F.status);
  if (ORD_F.pay) qs.set("pay", ORD_F.pay);
  if (ORD_F.pay_status) qs.set("pay_status", ORD_F.pay_status);
  if (ORD_F.from) qs.set("from", ORD_F.from);
  if (ORD_F.to) qs.set("to", ORD_F.to);
  qs.set("per_page", ORD_F.per); qs.set("page", ORD_F.page);
  const { orders, total, page, pages } = await api("/admin/orders?" + qs.toString());

  $("#main").innerHTML = `
  <div class="card panel">
    <div class="toolbar">
      <input id="oq" placeholder="${esc(t("search_ph"))}" value="${esc(ORD_F.q)}" style="flex:1;min-width:170px">
      <select id="ost">
        <option value="">${esc(t("all"))} · ${esc(t("status"))}</option>
        ${STATUSES.map(x => `<option value="${x}" ${ORD_F.status === x ? "selected" : ""}>${esc(stT(x))}</option>`).join("")}
      </select>
      <select id="opay">
        <option value="">${esc(t("all"))} · ${esc(t("pay_method"))}</option>
        <option value="cod" ${ORD_F.pay === "cod" ? "selected" : ""}>${esc(t("pm_cod"))}</option>
        <option value="razorpay" ${ORD_F.pay === "razorpay" ? "selected" : ""}>${esc(t("pm_razorpay"))}</option>
      </select>
      <select id="opst">
        <option value="">${esc(t("all"))} · ${esc(t("pay_status"))}</option>
        ${PAY_STATUSES.map(x => `<option value="${x}" ${ORD_F.pay_status === x ? "selected" : ""}>${esc(payT(x))}</option>`).join("")}
      </select>
      <input id="ofrom" type="date" value="${esc(ORD_F.from)}" title="${esc(t("from"))}" style="width:140px">
      <input id="oto" type="date" value="${esc(ORD_F.to)}" title="${esc(t("to"))}" style="width:140px">
      <button class="btn" id="oGo">${esc(t("apply"))}</button>
      <button class="btn ghost" id="oRst">${esc(t("reset"))}</button>
      <button class="btn ghost" id="oCsv">${esc(t("export_csv"))}</button>
    </div>
    <div class="tbl-wrap"><table><thead><tr>
      <th>${esc(t("order"))}</th><th>${esc(t("customer"))}</th><th class="hide-sm">${esc(t("items"))}</th>
      <th>${esc(t("total"))}</th><th>${esc(t("payment"))}</th><th>${esc(t("status"))}</th><th class="hide-sm">${esc(t("courier"))}</th><th></th>
    </tr></thead><tbody>
    ${orders.map(o => `<tr>
      <td class="mono ordrow" data-no="${esc(o.id)}" style="cursor:pointer"><b>${esc(o.id)}</b><br><span class="hint">${esc(o.date)}</span></td>
      <td>${esc(customerNameOf(o))}<br><span class="hint">${esc(o.addr && o.addr.phone || "")}</span></td>
      <td class="hide-sm">${o.items.length}</td>
      <td><b>${inr(o.total)}</b></td>
      <td><span class="pill ${esc(o.payment_status)}">${esc(payT(o.payment_status))}</span><br><span class="pill ${o.pay === "razorpay" ? "rzp" : "cod"}">${esc(pmT(o.pay))}</span></td>
      <td><span class="pill ${esc(o.status_label)}">${esc(stT(o.status_label))}</span></td>
      <td class="hide-sm">${o.courier ? `<span class="hint">${esc(o.courier)}<br>${esc(o.tracking_no || "")}</span>` : `<span class="hint">${esc(t("no_tracking"))}</span>`}</td>
      <td><button class="btn ghost sm" data-view="${esc(o.id)}">${esc(t("view"))}</button></td>
    </tr>`).join("") || `<tr><td colspan="8" class="hint">${esc(t("no_data"))}</td></tr>`}
    </tbody></table></div>
    ${pagerHtml(page, pages)}
  </div>`;

  const apply = () => {
    ORD_F.q = $("#oq").value.trim(); ORD_F.status = $("#ost").value; ORD_F.pay = $("#opay").value;
    ORD_F.pay_status = $("#opst").value; ORD_F.from = $("#ofrom").value; ORD_F.to = $("#oto").value; ORD_F.page = 1;
    viewOrders();
  };
  $("#oGo").onclick = apply;
  $("#oq").addEventListener("keydown", e => { if (e.key === "Enter") apply(); });
  $("#oRst").onclick = () => { Object.assign(ORD_F, { q: "", status: "", pay: "", pay_status: "", from: "", to: "", page: 1 }); viewOrders(); };
  $("#oCsv").onclick = () => {
    const qs2 = new URLSearchParams();
    if (ORD_F.q) qs2.set("q", ORD_F.q); if (ORD_F.status) qs2.set("status", ORD_F.status);
    if (ORD_F.from) qs2.set("from", ORD_F.from); if (ORD_F.to) qs2.set("to", ORD_F.to);
    dlCsv("orders", qs2.toString() ? "&" + qs2.toString() : "");
  };
  $("#pgPrev").onclick = () => { ORD_F.page--; viewOrders(); };
  $("#pgNext").onclick = () => { ORD_F.page++; viewOrders(); };
  $$(".ordrow").forEach(r => r.addEventListener("click", () => openOrderModal(r.dataset.no)));
  $$("[data-view]").forEach(b => b.addEventListener("click", () => openOrderModal(b.dataset.view)));
}
function customerNameOf(o) {
  return (o.addr && o.addr.name) || "—";
}

/* ---------- order detail modal ---------- */
async function openOrderModal(orderNo) {
  const j = await api("/admin/orders?q=" + encodeURIComponent(orderNo)).catch(() => null);
  const o = j && j.orders && j.orders[0];
  if (!o) { toast(t("no_data"), "warn"); return; }
  const bySeller = {};
  for (const it of o.items) {
    const key = it.seller_name || it.seller || "?";
    (bySeller[key] = bySeller[key] || []).push(it);
  }
  const paySel = ps => PAY_STATUSES.map(x => `<option value="${x}" ${ps === x ? "selected" : ""}>${esc(payT(x))}</option>`).join("");
  modal(`
  <h3>${esc(t("order_detail"))} <span class="mono">${esc(o.id)}</span></h3>
  <div class="mh">${esc(o.date)} ·
    <span class="pill ${esc(o.payment_status)}">${esc(payT(o.payment_status))}</span>
    <span class="pill ${o.pay === "razorpay" ? "rzp" : "cod"}">${esc(pmT(o.pay))}</span>
    <span class="pill ${esc(o.status_label)}">${esc(stT(o.status_label))}</span>
  </div>
  <div class="sec-t">${esc(t("items"))} · ${esc(t("group_seller"))}</div>
  ${Object.entries(bySeller).map(([seller, items]) => `
    <div class="grp-h">${esc(t("inv_sold_by"))}: ${esc(seller)}</div>
    <ul style="list-style:none;font-size:13px">
      ${items.map(it => `<li style="display:flex;gap:8px;padding:5px 0;border-bottom:1px dashed var(--line)">
        <b style="flex:1">${esc(it.name)}</b>
        <span class="hint">${esc(it.cond)}</span>
        <span class="mono">× ${it.q}</span>
        <span style="min-width:74px;text-align:right"><b>${inr(it.price * it.q)}</b></span>
      </li>`).join("")}
    </ul>`).join("")}
  <table style="margin:12px 0 4px;min-width:0">
    <tr><td class="hint">${esc(t("subtotal"))}</td><td style="text-align:right">${inr(o.subtotal)}</td></tr>
    <tr><td class="hint">${esc(t("discount"))}${o.coupon ? " (" + esc(o.coupon) + ")" : ""}</td><td style="text-align:right">−${inr(o.discount)}</td></tr>
    <tr><td class="hint">${esc(t("shipping"))}</td><td style="text-align:right">${inr(o.fee + o.remote_fee)}</td></tr>
    <tr><td><b>${esc(t("grand_total"))}</b></td><td style="text-align:right"><b>${inr(o.total)}</b></td></tr>
  </table>
  <div class="grid2" style="margin-top:10px">
    <div>
      <div class="sec-t">${esc(t("ship_to"))}</div>
      ${o.addr ? `<div class="hint" style="color:var(--tx2);font-size:12.5px;line-height:1.6">
        <b>${esc(o.addr.name)}</b> · ${esc(o.addr.phone)}<br>${esc(o.addr.addr)}, ${esc(o.addr.city)} ${esc(o.addr.pin)}${o.addr.state ? ", " + esc(o.addr.state) : ""}</div>` : ""}
      ${o.veh ? `<div class="hint" style="margin-top:6px">${esc(t("vehicle"))}: <b>${esc(o.veh)}</b></div>` : ""}
      ${o.courier ? `<div class="hint" style="margin-top:6px">${esc(t("courier"))}: <b>${esc(o.courier)}</b> · <b class="mono">${esc(o.tracking_no || "")}</b></div>` : ""}
    </div>
    <div>
      <div class="sec-t">${esc(t("timeline"))}</div>
      <div style="max-height:170px;overflow-y:auto">
        ${(o.events || []).map(ev => `<div class="ev"><b>${esc(stT(ev.status) || ev.status)}</b> — ${esc(ev.note || "")}<br><span class="hint">${esc(dFull(ev.at))}</span></div>`).join("") || `<div class="hint">—</div>`}
      </div>
    </div>
  </div>
  <div class="sec-t">${esc(t("actions"))}</div>
  <div class="grid2">
    <label><span>${esc(t("status"))}</span>
      <div style="display:flex;gap:8px">
        <select id="omSt">${STATUSES.map(x => `<option value="${x}" ${o.status_label === x ? "selected" : ""}>${esc(stT(x))}</option>`).join("")}</select>
        <button class="btn" id="omStSave" style="flex:0 0 auto">${esc(t("update"))}</button>
      </div>
    </label>
    <label><span>${esc(t("pay_status"))}</span>
      <div style="display:flex;gap:8px">
        <select id="omPay">${paySel(o.payment_status)}</select>
        <button class="btn" id="omPaySave" style="flex:0 0 auto">${esc(t("update"))}</button>
      </div>
    </label>
  </div>
  <div class="grid2">
    <label><span>${esc(t("courier"))} + ${esc(t("tracking"))}</span>
      <div style="display:flex;gap:8px">
        <input id="omCour" value="${esc(o.courier || "")}" placeholder="Delhivery" style="flex:1">
        <input id="omTrk" value="${esc(o.tracking_no || "")}" placeholder="DL123456789" style="flex:1">
        <button class="btn" id="omTrkSave" style="flex:0 0 auto">${esc(t("save"))}</button>
      </div>
    </label>
    <label><span>${esc(t("save_note"))}</span>
      <div style="display:flex;gap:8px">
        <input id="omNote" placeholder="${esc(t("note_ph"))}" style="flex:1">
        <button class="btn" id="omNoteSave" style="flex:0 0 auto">${esc(t("save"))}</button>
      </div>
    </label>
  </div>
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <button class="btn ghost" id="omInv">${esc(t("print_invoice"))}</button>
    ${o.status_label !== "cancelled" && o.status_label !== "delivered" ? `<button class="btn bad" id="omCancel">${esc(t("cancel_order"))}</button>` : ""}
  </div>
  <div class="err" id="omErr"></div>`, () => {
    const put = async body => {
      try {
        await api("/admin/orders/" + o.oid, { method: "PUT", body: JSON.stringify(body) });
        toast(t("updated")); closeModal(); viewOrders();
      } catch (e) { $("#omErr").textContent = e.message; }
    };
    $("#omStSave").onclick = () => {
      if ($("#omSt").value === "cancelled" && o.status_label !== "cancelled") return cancelFlow(o, put);
      put({ order_status: $("#omSt").value, note: $("#omNote").value.trim() || undefined });
    };
    $("#omPaySave").onclick = () => put({ payment_status: $("#omPay").value });
    $("#omTrkSave").onclick = () => put({ courier: $("#omCour").value.trim(), tracking_no: $("#omTrk").value.trim() });
    $("#omNoteSave").onclick = () => put({ note: $("#omNote").value.trim() });
    $("#omInv").onclick = () => printInvoice(o);
    const cn = $("#omCancel");
    if (cn) cn.onclick = () => cancelFlow(o, put);
  }, true);
}
async function cancelFlow(o, put) {
  const reason = prompt(t("cancel_ph"));
  if (reason === null) return;
  if (!String(reason).trim()) { toast(t("cancel_ph"), "warn"); return; }
  put({ order_status: "cancelled", note: reason.trim() });
}

/* ---------- invoice print ---------- */
function printInvoice(o) {
  const bySeller = {};
  for (const it of o.items) {
    const k = it.seller_name || it.seller || "?";
    (bySeller[k] = bySeller[k] || []).push(it);
  }
  const addr = o.addr || {};
  const w = window.open("", "_blank", "width=820,height=940");
  if (!w) { toast("popup blocked", "bad"); return; }
  w.document.write(`<!DOCTYPE html><html><head><meta charset="utf-8"><title>${esc(o.id)}</title>
  <style>
    body{font:13px/1.5 Inter,system-ui,sans-serif;color:#182338;margin:34px}
    .hd{display:flex;justify-content:space-between;align-items:flex-start;border-bottom:3px solid #FF6B1A;padding-bottom:14px;margin-bottom:18px}
    .brand{font-size:22px;font-weight:800;letter-spacing:.03em}.brand b{color:#FF6B1A}
    h2{font-size:13px;letter-spacing:.14em;color:#5B6B85;margin:4px 0 0}
    table{width:100%;border-collapse:collapse;margin:10px 0}
    th{background:#F2F5FA;text-align:left;font-size:10.5px;text-transform:uppercase;letter-spacing:.05em;color:#5B6B85;padding:7px 9px;border-bottom:2px solid #E3E9F2}
    td{padding:7px 9px;border-bottom:1px solid #EEF2F8;font-size:12.5px}
    .r{text-align:right}.mono{font-family:ui-monospace,Menlo,monospace;font-size:11.5px}
    .tot td{border:0;padding:3px 9px}
    .tot .big td{font-size:15px;font-weight:800;border-top:2px solid #182338;padding-top:7px}
    .grp{background:#FFF1E8;color:#F25C0D;font-size:10.5px;font-weight:800;letter-spacing:.06em;text-transform:uppercase;padding:5px 9px}
    .meta{display:flex;gap:26px;font-size:12px;color:#5B6B85;margin-bottom:14px}
    .note{font-size:11px;color:#8896AE;margin-top:20px}
  </style></head><body>
  <div class="hd">
    <div><div class="brand">FIXIT<b>DRIVE</b></div><div style="font-size:11px;color:#5B6B85">India · genuine &amp; OEM-quality auto parts</div></div>
    <div style="text-align:right"><h2>${esc(t("invoice_title"))}</h2>
      <div class="mono" style="margin-top:6px">${esc(t("inv_order"))}: <b>${esc(o.id)}</b><br>
      ${esc(t("inv_date"))}: ${esc(o.date)}<br>
      ${esc(t("inv_pay"))}: ${esc(pmT(o.pay))} · ${esc(payT(o.payment_status))}<br>
      ${esc(t("inv_status"))}: ${esc(stT(o.status_label))}</div>
    </div>
  </div>
  <div class="meta">
    <div><b>${esc(t("ship_to"))}</b><br>${esc(addr.name || "")}<br>${esc(addr.addr || "")}<br>${esc(addr.city || "")} ${esc(addr.pin || "")}${addr.state ? ", " + esc(addr.state) : ""}<br>${esc(addr.phone || "")}</div>
    ${o.veh ? `<div><b>${esc(t("vehicle"))}</b><br>${esc(o.veh)}</div>` : ""}
    ${o.courier ? `<div><b>${esc(t("courier"))}</b><br>${esc(o.courier)}<br><span class="mono">${esc(o.tracking_no || "")}</span></div>` : ""}
  </div>
  ${Object.entries(bySeller).map(([seller, items]) => `
    <div class="grp">${esc(t("inv_sold_by"))}: ${esc(seller)}</div>
    <table><thead><tr><th>${esc(t("part"))}</th><th>${esc(t("cond"))}</th><th class="r">${esc(t("qty"))}</th><th class="r">${esc(t("unit_price"))}</th><th class="r">${esc(t("amount"))}</th></tr></thead><tbody>
    ${items.map(it => `<tr><td>${esc(it.name)}</td><td>${esc(it.cond)}</td><td class="r">${it.q}</td><td class="r">${inr(it.price)}</td><td class="r"><b>${inr(it.price * it.q)}</b></td></tr>`).join("")}
    </tbody></table>`).join("")}
  <table class="tot">
    <tr><td>${esc(t("subtotal"))}</td><td class="r">${inr(o.subtotal)}</td></tr>
    <tr><td>${esc(t("discount"))}${o.coupon ? " (" + esc(o.coupon) + ")" : ""}</td><td class="r">−${inr(o.discount)}</td></tr>
    <tr><td>${esc(t("shipping"))}</td><td class="r">${inr(o.fee + o.remote_fee)}</td></tr>
    <tr class="big"><td>${esc(t("grand_total"))}</td><td class="r">${inr(o.total)}</td></tr>
  </table>
  <div class="note">${esc(t("inv_note"))} · ${esc(t("inv_thanks"))}</div>
  </body></html>`);
  w.document.close();
  setTimeout(() => w.print(), 350);
}

/* =================== PRODUCTS =================== */
const PRD_F = { q: "", cat: "", active: "", per: 20, page: 1 };
let CATEGORIES = null, SELLERS_CACHE = null, IMGS_CACHE = null;
async function catsCache() {
  if (CATEGORIES) return CATEGORIES;
  try { const b = await api("/bootstrap"); CATEGORIES = (b.categories || []).map(c => c.id || c.name_en).filter(Boolean); }
  catch (e) { CATEGORIES = []; }
  return CATEGORIES;
}
async function sellersCache() {
  if (SELLERS_CACHE) return SELLERS_CACHE;
  const j = await api("/admin/sellers");
  SELLERS_CACHE = j.sellers || [];
  return SELLERS_CACHE;
}
async function imgsCache() {
  if (IMGS_CACHE) return IMGS_CACHE;
  const j = await apiSoft("/admin/imgs");
  IMGS_CACHE = (j && j.imgs) || [];
  return IMGS_CACHE;
}

async function viewProducts() {
  if (window._prodPrefill) {
    const [k, v] = window._prodPrefill.split(":");
    PRD_F[k] = v; PRD_F.page = 1; window._prodPrefill = null;
  }
  const cats = await catsCache();
  const qs = new URLSearchParams();
  if (PRD_F.q) qs.set("q", PRD_F.q);
  if (PRD_F.cat) qs.set("cat", PRD_F.cat);
  if (PRD_F.active) qs.set("active", PRD_F.active);
  qs.set("per_page", PRD_F.per); qs.set("page", PRD_F.page);
  const { products, total, page, pages } = await api("/admin/products?" + qs.toString());

  $("#main").innerHTML = `
  <div class="card panel">
    <div class="toolbar">
      <input id="pq" placeholder="ID · ${esc(t("name"))} · ${esc(t("brand"))} · OEM" value="${esc(PRD_F.q)}" style="flex:1;min-width:170px">
      <select id="pcat"><option value="">${esc(t("all"))} · ${esc(t("category"))}</option>
        ${cats.map(c => `<option ${PRD_F.cat === c ? "selected" : ""}>${esc(c)}</option>`).join("")}</select>
      <select id="pact">
        <option value="">${esc(t("all"))} · ${esc(t("status"))}</option>
        <option value="1" ${PRD_F.active === "1" ? "selected" : ""}>${esc(t("active"))}</option>
        <option value="0" ${PRD_F.active === "0" ? "selected" : ""}>${esc(t("inactive"))}</option>
      </select>
      <button class="btn" id="pGo">${esc(t("apply"))}</button>
      <div class="sp"></div>
      <button class="btn ghost" id="pCsv">${esc(t("export_csv"))}</button>
      <button class="btn" id="pNew">+ ${esc(t("new_product"))}</button>
    </div>
    <div id="bulkBar" style="display:none;margin:0 0 10px">
      <span class="hint" id="bulkN"></span>
      <button class="btn ok sm" id="bulkOn" style="margin-left:8px">${esc(t("activate"))}</button>
      <button class="btn bad sm" id="bulkOff" style="margin-left:6px">${esc(t("deactivate"))}</button>
    </div>
    <div class="tbl-wrap"><table><thead><tr>
      <th style="width:26px"><input type="checkbox" id="pAll" style="width:auto;accent-color:var(--acc)"></th>
      <th></th><th>${esc(t("pid"))}</th><th>${esc(t("name"))}</th><th>${esc(t("category"))}</th>
      <th>${esc(t("price"))}</th><th>${esc(t("stock"))}</th><th>${esc(t("offers"))}</th><th>${esc(t("status"))}</th><th></th>
    </tr></thead><tbody>
    ${products.map(p => `<tr>
      <td><input type="checkbox" class="pSel" data-id="${esc(p.id)}" style="width:auto;accent-color:var(--acc)"></td>
      <td>${p.img ? `<img class="thumb" src="${imgSrc(p.img)}" loading="lazy" onerror="this.style.visibility='hidden'">` : `<div class="thumb"></div>`}</td>
      <td class="mono">${esc(p.id)}</td>
      <td><b>${esc(p.name)}</b>${p.oem ? `<br><span class="mono hint">${esc(p.oem)}</span>` : ""}</td>
      <td>${esc(p.cat || "—")}</td>
      <td>${p.from_price != null ? `<b>${inr(p.from_price)}</b>` : "—"}${p.mrp ? `<br><span class="hint">${inr(p.mrp)}</span>` : ""}</td>
      <td>${p.stock_total ?? 0}</td>
      <td><button class="btn ghost sm" data-offers="${esc(p.id)}">${p.offers_count ?? 0}</button></td>
      <td>${+p.is_active ? `<span class="pill on">${esc(t("active"))}</span>` : `<span class="pill off">${esc(t("inactive"))}</span>`}</td>
      <td style="white-space:nowrap">
        <button class="btn ghost sm" data-edit="${esc(p.id)}">${esc(t("update"))}</button>
        <button class="btn bad sm" data-del="${esc(p.id)}" data-cur="${+p.is_active}">✕</button>
      </td>
    </tr>`).join("") || `<tr><td colspan="10" class="hint">${esc(t("no_data"))}</td></tr>`}
    </tbody></table></div>
    ${pagerHtml(page, pages)}
  </div>`;

  const apply = () => {
    PRD_F.q = $("#pq").value.trim(); PRD_F.cat = $("#pcat").value; PRD_F.active = $("#pact").value; PRD_F.page = 1;
    viewProducts();
  };
  $("#pGo").onclick = apply;
  $("#pq").addEventListener("keydown", e => { if (e.key === "Enter") apply(); });
  $("#pCsv").onclick = () => dlCsv("products");
  $("#pNew").onclick = () => productModal(null);
  $("#pgPrev").onclick = () => { PRD_F.page--; viewProducts(); };
  $("#pgNext").onclick = () => { PRD_F.page++; viewProducts(); };
  $$("[data-edit]").forEach(b => b.addEventListener("click", async () => {
    const j = await api("/admin/products?q=" + encodeURIComponent(b.dataset.edit));
    const p = (j.products || []).find(x => x.id === b.dataset.edit);
    if (p) productModal(p);
  }));
  $$("[data-offers]").forEach(b => b.addEventListener("click", () => offersModal(b.dataset.offers)));
  $$("[data-del]").forEach(b => b.addEventListener("click", async () => {
    if (!(await confirmDlg(t("confirm_deact", { p: b.dataset.del })))) return;
    try {
      await api("/admin/products/" + b.dataset.del, { method: "DELETE" });
      toast(t("updated")); viewProducts();
    } catch (e) { terr(e); }
  }));
  /* bulk */
  const upd = () => {
    const n = $$(".pSel:checked").length;
    $("#bulkBar").style.display = n ? "block" : "none";
    $("#bulkN").textContent = n ? n + " × " + t("products_t") : "";
  };
  $$(".pSel").forEach(c => c.addEventListener("change", upd));
  $("#pAll").addEventListener("change", () => { $$(".pSel").forEach(c => c.checked = $("#pAll").checked); upd(); });
  const bulk = async active => {
    const ids = $$(".pSel:checked").map(c => c.dataset.id);
    if (!ids.length) return;
    if (!(await confirmDlg(t("confirm_bulk", { a: active ? t("activate") : t("deactivate"), n: ids.length })))) return;
    let ok = 0;
    for (const id of ids) {
      try { await api("/admin/products/" + encodeURIComponent(id), { method: "PUT", body: JSON.stringify({ is_active: active ? 1 : 0 }) }); ok++; }
      catch (e) { /* keep going */ }
    }
    toast(ok + " × " + t("updated")); viewProducts();
  };
  $("#bulkOn").onclick = () => bulk(true);
  $("#bulkOff").onclick = () => bulk(false);
}

/* ---------- product form ---------- */
async function productModal(p) {
  const cats = await catsCache();
  const isNew = !p;
  p = p || { id: "", name: "", brand: "", cat: "", oem: "", price: "", mrp: "", descr: "", img: "", warranty: "", deal: "", is_active: 1, bulky: 0, hazmat: 0, sponsored: 0 };
  modal(`
  <h3>${isNew ? esc(t("add_product")) : esc(t("edit_product"))} <span class="mono">${esc(p.id || "")}</span></h3>
  <div class="mh">${isNew ? esc(t("id_ph")) : ""}</div>
  ${isNew ? `<label><span>${esc(t("pid"))}</span><input id="pmId" value="" placeholder="${esc(t("id_ph"))}"></label>` : ""}
  <label><span>${esc(t("name"))} *</span><input id="pmName" value="${esc(p.name)}"></label>
  <div class="grid2">
    <label><span>${esc(t("brand"))}</span><input id="pmBrand" value="${esc(p.brand || "")}" list="brandList">
      <datalist id="brandList">${["Bosch", "Denso", "NGK", "MRF", "Valeo", "Luk", "Amul", "SKF", "Shell", "Castrol", "Genuine"].map(b => `<option value="${b}">`).join("")}</datalist></label>
    <label><span>${esc(t("category"))}</span><select id="pmCat">
      <option value="">—</option>
      ${cats.map(c => `<option ${p.cat === c ? "selected" : ""}>${esc(c)}</option>`).join("")}
      ${p.cat && !cats.includes(p.cat) ? `<option selected>${esc(p.cat)}</option>` : ""}
    </select></label>
  </div>
  <div class="grid2">
    <label><span>${esc(t("price"))} ₹ *</span><input id="pmPrice" type="number" value="${esc(p.price ?? "")}"></label>
    <label><span>${esc(t("mrp"))} ₹</span><input id="pmMrp" type="number" value="${esc(p.mrp ?? "")}"></label>
  </div>
  <div class="grid2">
    <label><span>${esc(t("oem"))}</span><input id="pmOem" value="${esc(p.oem || "")}"></label>
    <label><span>${esc(t("warranty"))}</span><input id="pmWty" value="${esc(p.warranty || "")}" placeholder="6 months"></label>
  </div>
  <div class="grid2">
    <label><span>${esc(t("image"))}</span>
      <div style="display:flex;gap:8px;align-items:center">
        <img id="pmImgPrev" class="thumb" src="${p.img ? imgSrc(p.img) : "data:image/gif;base64,R0lGODlhAQABAAAAACw="}" onerror="this.style.opacity=.2">
        <input id="pmImg" value="${esc(p.img || "")}" style="flex:1">
        <button class="btn ghost sm" id="pmImgPick" style="flex:0 0 auto">🖼</button>
      </div>
      <div class="hint" style="margin-top:4px">${esc(t("pick_hint"))}</div>
    </label>
    <label><span>${esc(t("deal"))}</span><input id="pmDeal" type="number" value="${esc(p.deal ?? "")}" placeholder="15"></label>
  </div>
  <label><span>${esc(t("descr"))}</span><textarea id="pmDesc" rows="3">${esc(p.descr || "")}</textarea></label>
  <div style="display:flex;gap:18px;flex-wrap:wrap;margin-bottom:10px">
    <label class="chk" style="margin:0"><input type="checkbox" id="pmActive" ${+p.is_active ? "checked" : ""}> ${esc(t("active"))}</label>
    <label class="chk" style="margin:0"><input type="checkbox" id="pmBulky" ${+p.bulky ? "checked" : ""}> ${esc(t("bulky"))}</label>
    <label class="chk" style="margin:0"><input type="checkbox" id="pmHaz" ${+p.hazmat ? "checked" : ""}> ${esc(t("hazmat"))}</label>
    <label class="chk" style="margin:0"><input type="checkbox" id="pmSpo" ${+p.sponsored ? "checked" : ""}> ${esc(t("sponsored"))}</label>
  </div>
  ${isNew ? `<div class="sec-t">${esc(t("offers_t"))} · ${esc(t("no_offers")) === "" ? "" : esc(t("add_offer"))}</div>
  <div class="grid3">
    <label><span>${esc(t("seller"))}</span><select id="pmSeller">${(await sellersCache()).map(s => `<option value="${esc(s.id)}">${esc(s.name)} (${esc(s.id)})</option>`).join("")}</select></label>
    <label><span>${esc(t("cond"))}</span><select id="pmCond">${CONDS.map(c => `<option ${c === "OES" ? "selected" : ""} value="${c}">${esc(t("cond_" + c))}</option>`).join("")}</select></label>
    <label><span>${esc(t("stock_qty"))}</span><input id="pmStock" type="number" value="10"></label>
  </div>` : ""}
  <div class="err" id="pmErr"></div>
  <div style="display:flex;gap:8px;justify-content:flex-end">
    <button class="btn ghost" id="pmCancel">${esc(t("close"))}</button>
    <button class="btn" id="pmSave">${esc(t("save"))}</button>
  </div>`, () => {
    $("#pmCancel").onclick = () => closeModal();
    $("#pmImg").addEventListener("change", () => { $("#pmImgPrev").src = imgSrc($("#pmImg").value.trim()); $("#pmImgPrev").style.opacity = 1; });
    $("#pmImgPick").onclick = async () => imagePicker($("#pmImg").value.trim(), code => {
      $("#pmImg").value = code;
      $("#pmImgPrev").src = imgSrc(code); $("#pmImgPrev").style.opacity = 1;
    });
    $("#pmSave").onclick = async () => {
      const body = {
        id: isNew ? $("#pmId").value.trim() : p.id,
        name: $("#pmName").value.trim(), brand: $("#pmBrand").value.trim(), cat: $("#pmCat").value,
        oem: $("#pmOem").value.trim(), price: +$("#pmPrice").value || 0, mrp: +$("#pmMrp").value || 0,
        descr: $("#pmDesc").value, img: $("#pmImg").value.trim(), warranty: $("#pmWty").value.trim(),
        deal: $("#pmDeal").value, is_active: $("#pmActive").checked ? 1 : 0,
        bulky: $("#pmBulky").checked ? 1 : 0, hazmat: $("#pmHaz").checked ? 1 : 0, sponsored: $("#pmSpo").checked ? 1 : 0,
      };
      if (isNew) {
        body.offer = { seller: $("#pmSeller").value, cond: $("#pmCond").value, price: body.price, stock: +$("#pmStock").value || 0 };
      }
      if (!body.name || !body.price) { $("#pmErr").textContent = t("required_fields"); return; }
      try {
        await api(isNew ? "/admin/products" : "/admin/products/" + encodeURIComponent(p.id),
          { method: isNew ? "POST" : "PUT", body: JSON.stringify(body) });
        toast(t("saved")); closeModal(); viewProducts();
      } catch (e) { $("#pmErr").textContent = e.message; }
    };
  }, true);
}

/* ---------- image picker ---------- */
async function imagePicker(current, onPick) {
  const imgs = await imgsCache();
  if (!imgs.length) { toast("image library empty", "warn"); return; }
  modal(`
  <h3>${esc(t("choose_image"))}</h3>
  <div class="mh">${esc(t("pick_hint"))} · ${imgs.length}</div>
  <div class="img-grid">
    ${imgs.map(c => `<div class="img-cell${c === current ? " on" : ""}" data-c="${esc(c)}">
      <img src="${imgSrc(c)}" loading="lazy" onerror="this.style.opacity=.15"><span>${esc(c)}</span></div>`).join("")}
  </div>
  <div style="display:flex;justify-content:flex-end;margin-top:12px"><button class="btn ghost" id="ipClose">${esc(t("close"))}</button></div>`, () => {
    $("#ipClose").onclick = () => closeModal("#modalRoot2");
    $$(".img-cell").forEach(c => c.addEventListener("click", () => { onPick(c.dataset.c); closeModal("#modalRoot2"); }));
  }, true, "#modalRoot2");
}

/* ---------- offers manager ---------- */
async function offersModal(pid) {
  const [j, sellers] = await Promise.all([
    api("/admin/offers?part_id=" + encodeURIComponent(pid)),
    sellersCache(),
  ]);
  const offers = j.offers || [];
  const rowHtml = (o, i) => `<tr data-i="${i}">
    <td><select class="ofSeller" style="min-width:200px">
      ${sellers.map(s => `<option value="${esc(s.id)}" ${o.seller_id === s.id ? "selected" : ""}>${esc(s.name)} (${esc(s.id)})</option>`).join("")}
    </select></td>
    <td><select class="ofCond" style="min-width:74px">${CONDS.map(c => `<option value="${c}" ${o.cond === c ? "selected" : ""}>${c}</option>`).join("")}</select></td>
    <td><input class="ofPrice" type="number" value="${o.price}" style="width:84px"></td>
    <td><input class="ofStock" type="number" value="${o.stock}" style="width:64px"></td>
    <td><input class="ofEta" type="number" value="${o.eta ?? 3}" style="width:56px"></td>
    <td class="hide-sm"><input class="ofWty" value="${esc(o.wty || "")}" style="width:90px" placeholder="6 months"></td>
    <td style="text-align:center"><input type="checkbox" class="ofPre" ${+o.preorder ? "checked" : ""} style="width:auto;accent-color:var(--acc)"></td>
    <td style="white-space:nowrap">
      <button class="btn sm ofSave" data-i="${i}">${esc(t("save"))}</button>
      <button class="btn bad sm ofDel" data-i="${i}">✕</button>
    </td></tr>`;
  modal(`
  <h3>${esc(t("offers_for", { p: pid }))}</h3>
  <div class="mh">${esc(t("offers_t"))} · ${offers.length}</div>
  <div class="tbl-wrap"><table style="min-width:760px"><thead><tr>
    <th>${esc(t("seller"))}</th><th>${esc(t("cond"))}</th><th>${esc(t("price"))}</th>
    <th>${esc(t("stock_qty"))}</th><th>${esc(t("eta"))}</th><th class="hide-sm">${esc(t("warranty"))}</th>
    <th>${esc(t("preorder"))}</th><th></th>
  </tr></thead><tbody id="ofBody">
    ${offers.map(o => rowHtml(o, o.seller_id + "|" + o.cond)).join("") || `<tr><td colspan="8" class="hint">${esc(t("no_offers"))}</td></tr>`}
  </tbody></table></div>
  <div class="sec-t">${esc(t("add_offer"))}</div>
  <div class="tbl-wrap"><table style="min-width:760px"><tbody><tr>
    <td><select id="nSeller" style="min-width:200px">${sellers.map(s => `<option value="${esc(s.id)}">${esc(s.name)} (${esc(s.id)})</option>`).join("")}</select></td>
    <td><select id="nCond" style="min-width:74px">${CONDS.map(c => `<option value="${c}">${c}</option>`).join("")}</select></td>
    <td><input id="nPrice" type="number" placeholder="${esc(t("price"))}" style="width:84px"></td>
    <td><input id="nStock" type="number" value="10" style="width:64px"></td>
    <td><input id="nEta" type="number" value="3" style="width:56px"></td>
    <td class="hide-sm"><input id="nWty" placeholder="6 months" style="width:90px"></td>
    <td></td>
    <td><button class="btn" id="nAdd">+ ${esc(t("add_offer"))}</button></td>
  </tr></tbody></table></div>
  <div class="err" id="ofErr"></div>
  <div style="display:flex;justify-content:flex-end"><button class="btn ghost" id="ofClose">${esc(t("close"))}</button></div>`, () => {
    $("#ofClose").onclick = () => closeModal();
    const readRow = tr => ({
      part_id: pid,
      seller_id: tr.querySelector(".ofSeller").value,
      cond: tr.querySelector(".ofCond").value,
      price: +tr.querySelector(".ofPrice").value || 0,
      stock: +tr.querySelector(".ofStock").value || 0,
      eta: +tr.querySelector(".ofEta").value || 3,
      wty: tr.querySelector(".ofWty").value.trim(),
      preorder: tr.querySelector(".ofPre").checked ? 1 : 0,
    });
    $$(".ofSave").forEach(b => b.addEventListener("click", async () => {
      const tr = b.closest("tr");
      try { await api("/admin/offers", { method: "PUT", body: JSON.stringify(readRow(tr)) }); toast(t("saved")); }
      catch (e) { $("#ofErr").textContent = e.message; }
    }));
    $$(".ofDel").forEach(b => b.addEventListener("click", async () => {
      const tr = b.closest("tr");
      const r = readRow(tr);
      if (!(await confirmDlg(`${esc(r.seller_id)} / ${esc(r.cond)} — ${esc(t("remove"))}?`))) return;
      try {
        await api(`/admin/offers?part_id=${encodeURIComponent(pid)}&seller_id=${encodeURIComponent(r.seller_id)}&cond=${encodeURIComponent(r.cond)}`, { method: "DELETE" });
        toast(t("deleted")); tr.remove();
      } catch (e) { $("#ofErr").textContent = e.message; }
    }));
    $("#nAdd").onclick = async () => {
      const body = { part_id: pid, seller_id: $("#nSeller").value, cond: $("#nCond").value,
        price: +$("#nPrice").value || 0, stock: +$("#nStock").value || 0, eta: +$("#nEta").value || 3, wty: $("#nWty").value.trim() };
      try {
        await api("/admin/offers", { method: "PUT", body: JSON.stringify(body) });
        toast(t("saved")); offersModal(pid);
      } catch (e) { $("#ofErr").textContent = e.message; }
    };
  }, true);
}
