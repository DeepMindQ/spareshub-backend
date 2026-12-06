/* Fixit Drive Dealer v4 — views 1: dashboard+analytics, listings (bulk+CSV), orders (bulk+labels+GST), returns. */
"use strict";

/* =================== DASHBOARD =================== */
let DASH_RNG = { mode: "d", days: 30, from: "", to: "" };
function dashIso(n) { return new Date(Date.now() - n * 86400000).toISOString().slice(0, 10); }

async function viewDash() {
  const custom = DASH_RNG.mode === "c" && DASH_RNG.from && DASH_RNG.to;
  const statsJ = await api("/dealer/stats");
  const s = statsJ.stats;
  TODO = { pending_accept: s.pending_accept, low_stock: s.low_stock, returns_open: s.returns_open, qa_pending: s.qa_pending, reply_pending: s.reply_pending };
  renderSidebar(); renderTop();
  refreshBell();

  let ser = [], topParts = [], catMix = [], an = null;
  if (custom) {
    const a = await api("/dealer/analytics?from=" + DASH_RNG.from + "&to=" + DASH_RNG.to);
    an = a;
    ser = a.series; topParts = []; catMix = [];
  } else {
    const serJ = await api("/dealer/series?days=" + DASH_RNG.days);
    ser = serJ.series || []; topParts = serJ.top_parts || []; catMix = serJ.cat_mix || [];
  }
  const sum = arr => arr.reduce((a, x) => a + x, 0);
  const revNow = sum(ser.map(x => x.revenue)), ordsNow = sum(ser.map(x => x.orders));
  const prev = custom ? (an.prev || {}) : (() => {
    const half = Math.max(1, Math.floor(ser.length / 2));
    return { revenue: sum(ser.slice(0, half).map(x => x.revenue)), orders: sum(ser.slice(0, half).map(x => x.orders)) };
  })();
  const revD = dPct(revNow, prev.revenue || 0), ordD = dPct(ordsNow, prev.orders || 0);
  const aov = ordsNow > 0 ? revNow / ordsNow : 0;
  const po = s.payouts || {};
  const bb = s.buybox || {};

  $("#main").innerHTML = `
  <div class="toolbar" style="margin-bottom:0">
    <div class="sp"></div>
    <div class="rangebar">
      ${[7, 30, 90].map(d => `<button class="btn ghost sm" data-d="${d}" style="${!custom && DASH_RNG.days === d ? "border-color:var(--acc);color:var(--acc-d)" : ""}">${esc(t("kpi_" + d))}</button>`).join("")}
      <input type="date" id="rngFrom" value="${DASH_RNG.from || dashIso(29)}" title="${esc(t("dsh_range"))}">
      <span class="hint">→</span>
      <input type="date" id="rngTo" value="${DASH_RNG.to || dashIso(0)}">
      <button class="btn sm" id="rngGo">${esc(t("dsh_apply"))}</button>
    </div>
  </div>
  <div class="kpis" style="margin-top:12px">
    <div class="card kpi"><div class="k">${esc(t("kpi_rev"))}</div><div class="v ok">${inrK(revNow)}</div>${deltaHtml(revD)}<span class="d flat">${esc(t("dsh_vs_prev"))}</span></div>
    <div class="card kpi"><div class="k">${esc(t("kpi_orders"))}</div><div class="v">${ordsNow}</div>${deltaHtml(ordD)}<span class="d flat">${esc(t("dsh_vs_prev"))}</span></div>
    <div class="card kpi"><div class="k">${esc(t("kpi_aov"))}</div><div class="v acc">${inr(aov)}</div><span class="d flat">${esc(t("all_time"))}: ${inrK(s.revenue_all)}</span></div>
    <div class="card kpi"><div class="k">${esc(t("kpi_buybox"))}</div><div class="v blue">${bb.rate != null ? bb.rate + "%" : "—"}</div><span class="d flat">${bb.held} ${esc(t("ntf_of"))} ${bb.contested}</span></div>
    <div class="card kpi"><div class="k">${esc(t("kpi_accept"))}</div><div class="v ${s.pending_accept ? "bad" : ""}">${s.pending_accept}</div></div>
    <div class="card kpi"><div class="k">${esc(t("kpi_returns"))}</div><div class="v ${s.returns_open ? "bad" : ""}">${s.returns_open}</div></div>
    <div class="card kpi"><div class="k">${esc(t("kpi_next"))}</div><div class="v">${inrK(po.next || 0)}</div><span class="d flat">${esc(t("po_transit"))}: ${inrK(po.in_transit || 0)}</span></div>
  </div>

  <div class="card panel">
    <h2>${esc(t("chart_rev"))} · ${esc(t("chart_orders"))}
      <span class="lnk hint">${custom ? DASH_RNG.from + " → " + DASH_RNG.to : esc(t("kpi_" + DASH_RNG.days))}</span></h2>
    ${dChart(ser)}
  </div>

  <div class="card panel">
    <h2>${esc(t("todo"))}</h2>
    ${!s.pending_accept && !s.to_ship && !s.low_stock && !s.out_of_stock && !s.returns_open
      ? `<div class="hint">${esc(t("todo_none"))}</div>` : `
    <div class="todo-grid">
      <div class="card todo ${s.pending_accept ? "hot" : ""}" data-go="orders" data-f="status:placed"><div class="n">${s.pending_accept}</div><div class="l">${esc(t("todo_accept"))}</div></div>
      <div class="card todo ${s.to_ship ? "mid" : ""}" data-go="orders" data-f="status:confirmed"><div class="n">${s.to_ship}</div><div class="l">${esc(t("todo_ship"))}</div></div>
      <div class="card todo ${s.returns_open ? "hot" : ""}" data-go="returns" data-f="pending"><div class="n">${s.returns_open}</div><div class="l">${esc(t("kpi_returns"))}</div></div>
      <div class="card todo ${s.low_stock ? "mid" : ""}" data-go="listings"><div class="n">${s.low_stock}</div><div class="l">${esc(t("todo_low"))}</div></div>
      <div class="card todo ${s.out_of_stock ? "hot" : ""}" data-go="listings"><div class="n">${s.out_of_stock}</div><div class="l">${esc(t("todo_oos"))}</div></div>
    </div>`}
  </div>

  ${an ? analyticsBlocks(an, catMix) : `
  <div style="display:grid;grid-template-columns:1.4fr 1fr;gap:16px;align-items:start" class="dash-cols">
    <div class="card panel">
      <h2>${esc(t("top_parts"))}</h2>
      <div class="tbl-wrap"><table><thead><tr><th>${esc(t("part"))}</th><th>${esc(t("qty"))}</th><th>${esc(t("po_gross"))}</th></tr></thead><tbody>
        ${topParts.map(p => `<tr><td>${esc(p.part_name)}<br><span class="mono hint">${esc(p.part_id)}</span></td><td>${p.sold}</td><td><b>${inr(p.revenue)}</b></td></tr>`).join("") || `<tr><td colspan="3" class="hint">${esc(t("no_data"))}</td></tr>`}
      </tbody></table></div>
    </div>
    <div>
      <div class="card panel">
        <h2>${esc(t("cat_mix"))}</h2>
        ${dCatMix(catMix)}
      </div>
      <div class="card panel">
        <h2>${esc(t("kpi_low"))}</h2>
        <div class="tbl-wrap"><table><thead><tr><th>${esc(t("part"))}</th><th>${esc(t("cond"))}</th><th>${esc(t("stock"))}</th></tr></thead><tbody>
          ${(s.low_list || []).map(l => `<tr><td class="pd-cell"><img class="thumb" src="${imgSrc(l.img)}" alt=""><div><b>${esc(l.name)}</b><span class="mono">${esc(l.part_id)}</span></div></td><td><span class="pill off">${esc(l.cond)}</span></td><td><b style="color:${l.stock === 0 ? "var(--bad)" : "var(--warn)"}">${l.stock}</b></td></tr>`).join("") || `<tr><td colspan="3" class="hint">${esc(t("todo_none"))}</td></tr>`}
        </tbody></table></div>
      </div>
    </div>
  </div>`}`;

  $$("[data-d]").forEach(b => b.addEventListener("click", () => { DASH_RNG = { mode: "d", days: +b.dataset.d }; viewDash(); }));
  $("#rngGo").addEventListener("click", () => {
    const f = $("#rngFrom").value, to = $("#rngTo").value;
    if (!f || !to || f > to) { toast(t("error_occurred") + "range", "warn"); return; }
    DASH_RNG = { mode: "c", days: 30, from: f, to };
    viewDash();
  });
  $$("[data-go]").forEach(el => el.addEventListener("click", () => {
    const f = el.dataset.f || "";
    if (el.dataset.go === "orders") { window._ordPrefill = f; location.hash = "#/orders"; }
    else if (el.dataset.go === "returns") { window._retPrefill = f === "pending"; location.hash = "#/returns"; }
    else location.hash = "#/" + el.dataset.go;
  }));
}

/* analytics blocks used on the dashboard in custom-range mode */
function analyticsBlocks(an, catMix) {
  const maxV = Math.max(...(an.funnel || []).map(f => f.views), 1);
  const maxC = Math.max(...(an.car_mix || []).map(c => c.revenue), 1);
  return `
  <div class="card panel">
    <h2>${esc(t("an_buybox"))}<span class="lnk hint">${esc(t("an_buybox_note"))}</span></h2>
    <div class="kpis" style="margin-bottom:0">
      <div class="card kpi"><div class="k">${esc(t("an_held"))}</div><div class="v ok">${an.buybox.held}</div></div>
      <div class="card kpi"><div class="k">${esc(t("an_contested"))}</div><div class="v">${an.buybox.contested}</div></div>
      <div class="card kpi"><div class="k">${esc(t("kpi_buybox"))}</div><div class="v blue">${an.buybox.rate}%</div></div>
      <div class="card kpi"><div class="k">${esc(t("an_contested_rev"))}</div><div class="v">${inrK(an.buybox.contested_revenue)}</div></div>
    </div>
  </div>
  <div class="card panel">
    <h2>${esc(t("an_funnel"))}</h2>
    <div class="funn" style="margin-bottom:6px;color:var(--tx3);font-size:10.5px;font-weight:800;text-transform:uppercase;letter-spacing:.05em">
      <span class="lbl2">${esc(t("part"))}</span><span class="lbl2">${esc(t("an_views"))} → ${esc(t("an_sold"))}</span>
      <span style="text-align:right">${esc(t("an_enq"))}</span><span style="text-align:right">${esc(t("an_sold"))}</span><span style="text-align:right">${esc(t("an_cvr"))}</span>
    </div>
    ${(an.funnel || []).map(f => `<div class="funn">
      <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="${esc(f.name)}">${esc(f.name)}<br><span class="hint mono">${esc(f.part_id)} · ${esc(f.cond)}</span></span>
      <span class="bar"><i style="width:${(f.views / maxV * 100).toFixed(1)}%;background:linear-gradient(90deg,var(--blue),#7FA8EE)"></i></span>
      <span style="text-align:right">${f.enquiries}</span>
      <span style="text-align:right"><b>${f.sold}</b></span>
      <span style="text-align:right"><b class="${f.cvr >= 3 ? "" : ""}" style="color:${f.cvr >= 5 ? "var(--ok)" : f.cvr >= 2 ? "var(--warn)" : "var(--tx3)"}">${f.cvr}%</b></span>
    </div>`).join("") || `<div class="hint">${esc(t("no_data"))}</div>`}
  </div>
  <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;align-items:start" class="dash-cols">
    <div class="card panel">
      <h2>${esc(t("an_car_mix"))}</h2>
      ${(an.car_mix || []).map(c => `<div class="mixrow">
        <span class="nm" title="${esc(c.brand)}">${esc(c.brand)}</span>
        <span class="bar"><i class="b2" style="width:${Math.max(3, c.revenue / maxC * 100).toFixed(1)}%"></i></span>
        <span class="rv">${inrK(c.revenue)}</span>
      </div>`).join("") || `<div class="hint">${esc(t("no_data"))}</div>`}
    </div>
    <div class="card panel">
      <h2>${esc(t("an_stockout"))}</h2>
      <div class="tbl-wrap"><table style="min-width:0"><thead><tr><th>${esc(t("part"))}</th><th>${esc(t("kpi_aov"))}</th><th>${esc(t("an_potential"))}</th></tr></thead><tbody>
        ${(an.stockout.listings || []).slice(0, 6).map(l => `<tr>
          <td>${esc(l.name)}<br><span class="mono hint">${esc(l.part_id)} · ${esc(l.cond)}</span></td>
          <td>${inr(l.price)}</td>
          <td><b style="color:var(--bad)">${inr(l.potential_day)}</b></td></tr>`).join("") || `<tr><td colspan="3" class="hint">${esc(t("todo_none"))}</td></tr>`}
      </tbody></table></div>
      <p class="hint" style="margin-top:8px">⚠ ${esc(t("an_stockout_note"))}</p>
    </div>
  </div>`;
}

/* --- SVG chart: revenue line/area + order bars --- */
function dChart(series) {
  if (!series.length) return `<div class="hint">${esc(t("no_data"))}</div>`;
  const W = 720, H = 240, P = { l: 46, r: 40, t: 14, b: 26 };
  const maxR = Math.max(...series.map(x => x.revenue), 1) * 1.12;
  const maxO = Math.max(...series.map(x => x.orders), 1);
  const iw = W - P.l - P.r, ih = H - P.t - P.b;
  const n = series.length;
  const x = i => P.l + (n === 1 ? iw / 2 : (i * iw) / (n - 1));
  const yR = v => P.t + ih - (v / maxR) * ih;
  const bw = Math.max(2, (iw / n) * 0.34);
  let bars = "", pts = [];
  series.forEach((d, i) => {
    const h = (d.orders / maxO) * ih;
    bars += `<rect x="${(x(i) - bw / 2).toFixed(1)}" y="${(P.t + ih - h).toFixed(1)}" width="${bw.toFixed(1)}" height="${h.toFixed(1)}" rx="1.5" fill="rgba(46,111,219,.28)"/>`;
    pts.push([x(i), yR(d.revenue)]);
  });
  const line = pts.map((p, i) => (i ? "L" : "M") + p[0].toFixed(1) + "," + p[1].toFixed(1)).join(" ");
  const area = line + ` L ${pts[pts.length - 1][0].toFixed(1)},${(P.t + ih).toFixed(1)} L ${pts[0][0].toFixed(1)},${(P.t + ih).toFixed(1)} Z`;
  const gridY = [0, .25, .5, .75, 1].map(f => {
    const yy = P.t + ih - f * ih;
    return `<line x1="${P.l}" y1="${yy}" x2="${W - P.r}" y2="${yy}" stroke="#E3E9F2" stroke-width="1"/>
            <text x="${P.l - 7}" y="${yy + 4}" font-size="11.5" fill="#8896AE" text-anchor="end">${inrK(maxR * f)}</text>`;
  }).join("");
  const xLbl = series.map((d, i) => (i % Math.ceil(n / 7) === 0 && i < n - 1) ? `<text x="${x(i)}" y="${H - 8}" font-size="11.5" fill="#8896AE" text-anchor="middle">${d.d.slice(5)}</text>` : "").join("");
  return `<div class="legend">
      <span><i style="background:var(--acc)"></i>${esc(t("chart_rev"))}</span>
      <span><i style="background:rgba(46,111,219,.45)"></i>${esc(t("chart_orders"))}</span>
    </div>
    <div class="chart-wrap"><svg viewBox="0 0 ${W} ${H}" style="width:100%;height:auto" preserveAspectRatio="none">
      ${gridY}${bars}
      <path d="${area}" fill="rgba(255,107,26,.10)"/>
      <path d="${line}" fill="none" stroke="var(--acc)" stroke-width="2.4" stroke-linejoin="round" stroke-linecap="round"/>
      ${pts.map(p => `<circle cx="${p[0].toFixed(1)}" cy="${p[1].toFixed(1)}" r="2.4" fill="#fff" stroke="var(--acc)" stroke-width="1.6"/>`).join("")}
      ${xLbl}
    </svg></div>`;
}
function dCatMix(mix) {
  if (!mix.length) return `<div class="hint">${esc(t("no_data"))}</div>`;
  const maxR = Math.max(...mix.map(m => m.revenue), 1);
  return mix.slice(0, 6).map(m => `<div class="mixrow">
    <span class="nm" title="${esc(m.cat)}">${esc(m.cat)}</span>
    <span class="bar"><i style="width:${Math.max(3, m.revenue / maxR * 100).toFixed(1)}%"></i></span>
    <span class="rv">${inrK(m.revenue)}</span>
  </div>`).join("");
}

/* =================== LISTINGS =================== */
const LST_F = { q: "", cond: "", sort: "name", bulk: false };
let LST_EDITS = {};   // offerId -> {price?, stock?, low_th?}

async function viewListings() {
  const { offers } = await api("/dealer/offers");
  let list = offers.slice();
  if (LST_F.q) {
    const nq = LST_F.q.toLowerCase();
    list = list.filter(o => (o.name + " " + (o.oem || "") + " " + o.part_id).toLowerCase().includes(nq));
  }
  if (LST_F.cond) list = list.filter(o => o.cond === LST_F.cond);
  list.sort((a, b) => LST_F.sort === "price" ? a.price - b.price : LST_F.sort === "stock" ? a.stock - b.stock
    : LST_F.sort === "views" ? b.views - a.views : LST_F.sort === "quality" ? a.quality - b.quality : a.name.localeCompare(b.name));
  const conds = [...new Set(offers.map(o => o.cond))];
  const editCount = Object.keys(LST_EDITS).length;

  $("#main").innerHTML = `
  ${LST_F.bulk && editCount ? `<div class="bulkbar">
    <span class="bn">${editCount}</span>
    <span style="font-size:12px">${esc(t("lst_inline_hint"))}</span>
    <span class="sp"></span>
    <button class="b-plain" id="bCancel">${esc(t("lst_cancel_edit"))}</button>
    <button class="b-ok" id="bSave">${esc(t("lst_save_all", { n: editCount }))}</button>
  </div>` : ""}
  <div class="card panel">
    <div class="toolbar">
      <input id="lq" placeholder="${esc(t("pick_ph"))}" value="${esc(LST_F.q)}" style="flex:1;min-width:170px">
      <select id="lcond">
        <option value="">${esc(t("all"))} · ${esc(t("cond"))}</option>
        ${conds.map(c => `<option value="${esc(c)}" ${LST_F.cond === c ? "selected" : ""}>${esc(condT(c))}</option>`).join("")}
      </select>
      <select id="lsort">
        ${[["name", "sort_name"], ["price", "sort_price"], ["stock", "sort_stock"], ["views", "lst_views"], ["quality", "lst_quality"]].map(([v, k]) => `<option value="${v}" ${LST_F.sort === v ? "selected" : ""}>${esc(t(k))}</option>`).join("")}
      </select>
      <button class="btn ${LST_F.bulk ? "" : "ghost"}" id="lBulk">${esc(t("lst_bulk_edit"))}</button>
      <button class="btn ghost" id="lCsv">${esc(t("lst_upload"))}</button>
      <button class="btn ghost sm" id="lTpl" title="${esc(t("lst_template"))}">⬇ ${esc(t("lst_template"))}</button>
      <button class="btn" id="lAdd">＋ ${esc(t("add_listing"))}</button>
    </div>
    <p class="hint" style="margin:-6px 0 12px">${esc(t("lst_inline_hint"))}</p>
    <div class="tbl-wrap"><table><thead><tr>
      <th>${esc(t("part"))}</th><th>${esc(t("cond"))}</th><th>${esc(t("price"))}</th><th>${esc(t("market_low"))}</th>
      <th>${esc(t("stock"))}</th><th>${esc(t("lst_threshold"))}</th><th>${esc(t("lst_quality"))}</th><th>${esc(t("lst_views"))}</th><th>${esc(t("eta"))}</th><th></th>
    </tr></thead><tbody>
    ${list.map(o => {
      const ed = LST_EDITS[o.id] || {};
      return `<tr>
      <td><div class="pd-cell"><img class="thumb" src="${imgSrc(o.img)}" alt="" onerror="this.style.visibility='hidden'"><div><b>${esc(o.name)}</b><span class="mono">${esc(o.oem || o.part_id)} · ${esc(o.cat || "")}</span></div></div></td>
      <td><span class="pill off">${esc(condT(o.cond))}</span></td>
      <td>${LST_F.bulk
        ? `<input class="inl" type="number" min="1" step="0.5" data-f="price" data-id="${o.id}" value="${ed.price != null ? ed.price : o.price}">`
        : `<b>${inr(o.price)}</b>`}</td>
      <td>${o.cheapest ? `<span class="pill on">${esc(t("cheapest"))}</span>` : `<span class="hint">${inr(o.lowest_price)}</span>`}</td>
      <td>${LST_F.bulk
        ? `<input class="inl" type="number" min="0" data-f="stock" data-id="${o.id}" value="${ed.stock != null ? ed.stock : o.stock}">`
        : `<b style="color:${o.stock === 0 ? "var(--bad)" : o.stock <= o.low_th ? "var(--warn)" : "var(--tx)"}">${o.stock}</b>`}</td>
      <td>${LST_F.bulk
        ? `<input class="inl" type="number" min="0" max="50" data-f="low_th" data-id="${o.id}" value="${ed.low_th != null ? ed.low_th : o.low_th}">`
        : `<span class="hint">${o.low_th}</span>`}</td>
      <td><span class="qscore"><span class="qb"><i style="width:${o.quality}%;background:${o.quality >= 80 ? "var(--ok)" : o.quality >= 55 ? "var(--warn)" : "var(--bad)"}"></i></span>${o.quality}</span></td>
      <td class="hint">${o.views}</td>
      <td>${o.eta}</td>
      <td style="white-space:nowrap">
        <button class="btn ghost sm" data-edit="${o.id}">${esc(t("edit"))}</button>
        <button class="btn bad sm" data-del="${o.id}">${esc(t("delete"))}</button>
      </td>
    </tr>`; }).join("") || `<tr><td colspan="10" class="hint">${esc(t("no_offers"))}</td></tr>`}
    </tbody></table></div>
    <p class="hint" style="margin-top:10px">${list.length} / ${offers.length}</p>
  </div>`;

  $("#lq").addEventListener("input", () => { LST_F.q = $("#lq").value.trim(); });
  $("#lq").addEventListener("keydown", e => { if (e.key === "Enter") viewListings(); });
  $("#lcond").addEventListener("change", () => { LST_F.cond = $("#lcond").value; viewListings(); });
  $("#lsort").addEventListener("change", () => { LST_F.sort = $("#lsort").value; viewListings(); });
  $("#lAdd").addEventListener("click", () => offerModal(null, offers));
  $("#lBulk").addEventListener("click", () => { LST_F.bulk = !LST_F.bulk; if (!LST_F.bulk) LST_EDITS = {}; viewListings(); });
  $("#lTpl").addEventListener("click", () => {
    const a = document.createElement("a");
    a.href = `${API}/dealer/bulk_template?_t=${Date.now()}`;
    a.download = "fixitdrive-bulk-template.csv";
    fetch(a.href, { headers: { Authorization: "Bearer " + TOKEN } }).then(r => r.blob()).then(b => {
      const u = URL.createObjectURL(b); a.href = u; a.click(); URL.revokeObjectURL(u);
    }).catch(terr);
  });
  $("#lCsv").addEventListener("click", () => csvUploadModal());
  $$("input.inl[data-id]").forEach(inp => inp.addEventListener("change", () => {
    const id = +inp.dataset.id, f = inp.dataset.f;
    const o = offers.find(x => x.id === id); if (!o) return;
    const v = f === "price" ? +inp.value : parseInt(inp.value, 10);
    if (f === "price" && (!v || v <= 0)) { inp.value = o.price; return; }
    if (f === "stock" && (isNaN(v) || v < 0)) { inp.value = o.stock; return; }
    if (f === "low_th" && (isNaN(v) || v < 0)) { inp.value = o.low_th; return; }
    LST_EDITS[id] = Object.assign(LST_EDITS[id] || {}, { [f]: v });
    viewListings2Head();
  }));
  const bCancel = $("#bCancel"), bSave = $("#bSave");
  if (bCancel) bCancel.onclick = () => { LST_EDITS = {}; viewListings(); };
  if (bSave) bSave.onclick = async () => {
    const updates = Object.entries(LST_EDITS).map(([id, v]) => Object.assign({ id: +id }, v));
    try {
      const j = await api("/dealer/bulk_update", { method: "POST", body: JSON.stringify({ updates }) });
      toast(t("lst_bulk_saved", { n: j.updated })); LST_EDITS = {}; viewListings();
    } catch (e) { terr(e); }
  };
  $$("[data-edit]").forEach(b => b.addEventListener("click", () => {
    const o = offers.find(x => String(x.id) === b.dataset.edit);
    if (o) offerModal(o, offers);
  }));
  $$("[data-del]").forEach(b => b.addEventListener("click", async () => {
    const o = offers.find(x => String(x.id) === b.dataset.del);
    if (!o) return;
    modal(`<h3>${esc(t("delete"))}</h3>
      <p style="font-size:13.5px;margin:10px 0 18px">${esc(t("confirm_del"))}<br><b>${esc(o.name)}</b> · ${esc(condT(o.cond))}</p>
      <div style="display:flex;gap:8px;justify-content:flex-end">
        <button class="btn ghost" id="cfNo">${esc(t("close"))}</button>
        <button class="btn bad" id="cfYes">${esc(t("yes"))}, ${esc(t("delete"))}</button>
      </div>`, () => {
      $("#cfNo").onclick = () => closeModal();
      $("#cfYes").onclick = async () => {
        try { await api(`/dealer/offers/${o.id}`, { method: "DELETE" }); closeModal(); toast(t("deleted")); viewListings(); }
        catch (e) { terr(e); }
      };
    });
  }));
}
/* refresh just the bulk bar counter (avoids losing input focus mid-edit) */
function viewListings2Head() {
  const n = Object.keys(LST_EDITS).length;
  const bar = $(".bulkbar");
  if (n && bar) { bar.querySelector(".bn").textContent = n; bar.querySelector("#bSave").textContent = t("lst_save_all", { n }); }
  else if (!n && bar) viewListings();
  else if (n && !bar) viewListings();
}

/* CSV upload modal with dropzone + report */
function csvUploadModal() {
  modal(`
    <h3>${esc(t("lst_upload_title"))}</h3>
    <div class="mh">${esc(t("lst_upload_hint"))}</div>
    <div class="dropzone" id="csvDrop">
      <div style="font-size:26px;margin-bottom:6px">📄</div>
      <b style="font-size:13.5px">${esc(t("lst_browse"))}</b>
      <input type="file" id="csvFile" accept=".csv,text/csv" style="display:none">
    </div>
    <div id="csvReport" style="margin-top:12px"></div>
    <div class="err" id="csvErr"></div>
    <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:10px">
      <button class="btn ghost" id="csvClose">${esc(t("close"))}</button>
    </div>`, () => {
    const drop = $("#csvDrop"), file = $("#csvFile");
    drop.addEventListener("click", () => file.click());
    drop.addEventListener("dragover", e => { e.preventDefault(); drop.classList.add("over"); });
    drop.addEventListener("dragleave", () => drop.classList.remove("over"));
    drop.addEventListener("drop", e => { e.preventDefault(); drop.classList.remove("over"); if (e.dataTransfer.files[0]) uploadCsv(e.dataTransfer.files[0]); });
    file.addEventListener("change", () => { if (file.files[0]) uploadCsv(file.files[0]); });
    $("#csvClose").onclick = () => { closeModal(); viewListings(); };
    async function uploadCsv(f) {
      try {
        const csv = await readFileText(f);
        const j = await api("/dealer/bulk_upload", { method: "POST", body: JSON.stringify({ csv }) });
        $("#csvReport").innerHTML = `<div class="card panel" style="margin:0">
          <h2>${esc(t("lst_report"))}</h2>
          <div class="kpis" style="margin-bottom:8px">
            <div class="kpi"><div class="k">${esc(t("lst_created"))}</div><div class="v ok">${j.created}</div></div>
            <div class="kpi"><div class="k">${esc(t("lst_updated"))}</div><div class="v blue">${j.updated}</div></div>
            <div class="kpi"><div class="k">${esc(t("lst_errors"))}</div><div class="v ${j.error_count ? "bad" : ""}">${j.error_count}</div></div>
          </div>
          ${(j.errors || []).length ? `<div class="err" style="max-height:120px;overflow-y:auto;font-size:12px">${j.errors.map(e => esc(e)).join("<br>")}</div>` : ""}
        </div>`;
        toast(`CSV: ${j.created}+${j.updated}`);
      } catch (e) { $("#csvErr").textContent = t("error_occurred") + e.message; }
    }
  }, true);
}

/* offer editor */
function offerModal(o, myOffers) {
  const isEdit = !!o;
  modal(`
    <h3>${esc(isEdit ? t("edit_listing") : t("add_listing"))}</h3>
    <div class="mh">${esc(isEdit ? o.name : t("pick_part"))}</div>
    ${isEdit ? `<input type="hidden" id="ofPart" value="${esc(o.part_id)}">` : `
    <label><span>${esc(t("pick_part"))}</span><input id="ofSearch" placeholder="${esc(t("pick_ph"))}" autocomplete="off"></label>
    <div class="part-pick" id="ofPick"><div class="hint" style="padding:10px">${esc(t("pick_ph"))}</div></div>`}
    <div id="ofChosen" style="margin:6px 0 12px"></div>
    <div class="grid2">
      <label><span>${esc(t("cond"))}</span>
        <select id="ofCond">${(isEdit ? [o.cond] : ["OES", "OEA", "OEM", "N"]).map(c => `<option value="${esc(c)}" ${isEdit ? "selected" : ""}>${esc(condT(c))}</option>`).join("")}</select></label>
      <label><span>${esc(t("eta"))}</span><input id="ofEta" type="number" min="0" max="30" value="${isEdit ? o.eta : 3}"></label>
    </div>
    <div class="grid3">
      <label><span>${esc(t("price"))} (₹)</span><input id="ofPrice" type="number" min="1" step="0.5" value="${isEdit ? o.price : ""}" placeholder="1240"></label>
      <label><span>${esc(t("stock"))}</span><input id="ofStock" type="number" min="0" value="${isEdit ? o.stock : ""}" placeholder="24"></label>
      <label><span>${esc(t("lst_threshold"))}</span><input id="ofTh" type="number" min="0" max="50" value="${isEdit ? o.low_th : 5}" placeholder="${esc(t("lst_threshold_ph"))}"></label>
    </div>
    <label class="chk"><input type="checkbox" id="ofPre" ${isEdit && o.preorder ? "checked" : ""}><span>${esc(t("preorder"))}</span></label>
    <div class="err" id="ofErr"></div>
    <div style="display:flex;gap:8px;justify-content:flex-end">
      <button class="btn ghost" id="ofCancel">${esc(t("close"))}</button>
      <button class="btn" id="ofSave">${esc(t("save"))}</button>
    </div>`, () => {
    if (!isEdit) wirePartPicker(myOffers);
    $("#ofCancel").onclick = () => closeModal();
    $("#ofSave").onclick = async () => {
      const pid = isEdit ? o.part_id : ($("#ofPart") || {}).value;
      const price = +$("#ofPrice").value, stock = +$("#ofStock").value;
      if (!pid || !price || stock < 0 || stock === "") { $("#ofErr").textContent = t("required"); return; }
      try {
        await api("/dealer/offers", { method: "POST", body: JSON.stringify({
          part_id: pid, cond: $("#ofCond").value, price, stock, eta: +$("#ofEta").value || 3,
          low_th: +$("#ofTh").value || 5, preorder: $("#ofPre").checked }) });
        closeModal(); toast(isEdit ? t("updated") : t("saved"));
        if (!isEdit) { LST_F.q = ""; LST_F.cond = ""; }
        viewListings();
      } catch (e) { $("#ofErr").textContent = e.message; }
    };
  });
}

/* part search inside the add-listing modal */
function wirePartPicker(myOffers) {
  const mine = new Set(myOffers.map(o => o.part_id + "|" + o.cond));
  let chosen = null;
  let tmr = null;
  const renderChosen = () => {
    $("#ofChosen").innerHTML = chosen
      ? `<div class="pp-it on"><img src="${imgSrc(chosen.img)}" alt=""><div><b>${esc(chosen.name)}</b><span class="mono">${esc(chosen.oem || chosen.id)} · ${inr(chosen.mrp)} MRP</span></div></div>`
      : "";
    const conds = (chosen && chosen.conds && chosen.conds.length) ? chosen.conds : ["OES", "OEA", "OEM", "N"];
    $("#ofCond").innerHTML = conds.map(c => `<option value="${esc(c)}">${esc(condT(c))}</option>`).join("");
  };
  $("#ofSearch").addEventListener("input", () => {
    clearTimeout(tmr);
    const q = $("#ofSearch").value.trim();
    if (!q) { $("#ofPick").innerHTML = `<div class="hint" style="padding:10px">${esc(t("pick_ph"))}</div>`; return; }
    tmr = setTimeout(async () => {
      try {
        const j = await api("/dealer/parts?q=" + encodeURIComponent(q));
        $("#ofPick").innerHTML = (j.parts || []).map(p => `
          <div class="pp-it" data-pid="${esc(p.id)}"><img src="${imgSrc(p.img)}" alt="">
            <div style="flex:1"><b>${esc(p.name)}</b><span class="mono">${esc(p.oem || p.id)}</span></div>
            <span class="hint">${esc((p.conds || []).join(" · "))}</span></div>`).join("") || `<div class="hint" style="padding:10px">${esc(t("no_data"))}</div>`;
        $$("#ofPick .pp-it").forEach(el => el.addEventListener("click", () => {
          const p = (j.parts || []).find(x => x.id === el.dataset.pid);
          if (p) {
            chosen = p;
            let hid = $("#ofPart");
            if (!hid) { $("#ofPick").insertAdjacentHTML("afterend", '<input type="hidden" id="ofPart">'); hid = $("#ofPart"); }
            hid.value = p.id;
            renderChosen();
          }
        }));
      } catch (e) { $("#ofPick").innerHTML = `<div class="hint" style="padding:10px">${esc(e.message)}</div>`; }
    }, 250);
  });
  $("#ofSearch").focus();
}

/* =================== ORDERS =================== */
const ORD_F = { q: "", status: "", page: 1, per: 20 };
let ORD_SEL = new Set();
let ORD_CACHE = [];

async function viewOrders() {
  if (window._ordPrefill) {
    const [k, v] = window._ordPrefill.split(":");
    ORD_F[k] = v; ORD_F.page = 1; window._ordPrefill = null;
  }
  const qs = new URLSearchParams();
  if (ORD_F.q) qs.set("q", ORD_F.q);
  if (ORD_F.status) qs.set("status", ORD_F.status);
  qs.set("per_page", ORD_F.per); qs.set("page", ORD_F.page);
  const j = await api("/dealer/orders?" + qs.toString());
  const { orders, pages } = j;
  ORD_CACHE = orders;
  const selCount = [...ORD_SEL].filter(no => orders.some(o => o.order_no === no)).length;
  const allSel = selCount > 0 && selCount === orders.length;

  $("#main").innerHTML = `
  ${selCount ? `<div class="bulkbar">
    <span class="bn">${esc(t("ord_selected", { n: selCount }))}</span>
    <span class="sp"></span>
    <button class="b-ok" id="oAcc">✓ ${esc(t("ord_bulk_accept"))}</button>
    <button class="b-plain" id="oInv">🖨 ${esc(t("ord_print_all"))}</button>
  </div>` : ""}
  <div class="card panel">
    <div class="toolbar">
      <input id="oq" placeholder="${esc(t("search_ph"))}" value="${esc(ORD_F.q)}" style="flex:1;min-width:170px">
      <select id="ost">
        <option value="">${esc(t("all"))} · ${esc(t("status"))}</option>
        ${STATUSES.map(x => `<option value="${x}" ${ORD_F.status === x ? "selected" : ""}>${esc(stT(x))}</option>`).join("")}
      </select>
      <button class="btn" id="oGo">🔍</button>
    </div>
    <div class="tbl-wrap"><table><thead><tr>
      <th style="width:30px"><input type="checkbox" class="chkbox" id="oAll" ${allSel ? "checked" : ""}></th>
      <th>${esc(t("order"))}</th><th>${esc(t("customer"))}</th><th class="hide-sm">${esc(t("my_items"))}</th>
      <th>${esc(t("my_value"))}</th><th>${esc(t("payment"))}</th><th>${esc(t("status"))}</th><th class="hide-sm">${esc(t("courier"))}</th><th></th>
    </tr></thead><tbody>
    ${orders.map(o => `<tr class="${ORD_SEL.has(o.order_no) ? "sel" : ""}">
      <td><input type="checkbox" class="chkbox oSel" data-no="${esc(o.order_no)}" ${ORD_SEL.has(o.order_no) ? "checked" : ""}></td>
      <td class="mono ordrow" data-no="${esc(o.order_no)}" style="cursor:pointer"><b>${esc(o.order_no)}</b><br><span class="hint">${dShort(o.created_at)}</span></td>
      <td>${esc(o.customer || "—")}</td>
      <td class="hide-sm">${o.my_items.map(it => `${esc(it.name)}<br><span class="hint">${esc(condT(it.cond))} × ${it.qty}</span>`).join("")}</td>
      <td><b>${inr(o.my_gross)}</b></td>
      <td><span class="pill ${esc(o.pay_status)}">${esc(payT(o.pay_status))}</span><br><span class="pill ${o.pay === "razorpay" ? "rzp" : "cod"}">${esc(pmT(o.pay))}</span></td>
      <td><span class="pill ${esc(o.status)}">${esc(stT(o.status))}</span>${o.needs_accept ? `<br><span class="pill pending" style="margin-top:3px">${esc(t("todo_accept"))}</span>` : ""}</td>
      <td class="hide-sm">${o.courier ? `<span class="hint">${esc(o.courier)}<br>${esc(o.tracking_no || "")}</span>` : `<span class="hint">${esc(t("no_tracking"))}</span>`}</td>
      <td style="white-space:nowrap">
        <button class="btn ghost sm" data-view="${esc(o.order_no)}">${esc(t("view"))}</button>
        ${!o.needs_accept && o.status !== "cancelled" && o.status !== "delivered" ? `<button class="btn ghost sm" data-lbl="${esc(o.order_no)}" title="${esc(t("lbl_ship"))}">🏷</button>` : ""}
      </td>
    </tr>`).join("") || `<tr><td colspan="9" class="hint">${esc(t("no_data"))}</td></tr>`}
    </tbody></table></div>
    ${pagerHtml(j.page, pages)}
  </div>`;

  const apply = () => { ORD_F.q = $("#oq").value.trim(); ORD_F.status = $("#ost").value; ORD_F.page = 1; viewOrders(); };
  $("#oGo").addEventListener("click", apply);
  $("#oq").addEventListener("keydown", e => { if (e.key === "Enter") apply(); });
  $("#ost").addEventListener("change", apply);
  const prev = $("#pgPrev"), next = $("#pgNext");
  if (prev) prev.onclick = () => { if (ORD_F.page > 1) { ORD_F.page--; viewOrders(); } };
  if (next) next.onclick = () => { if (ORD_F.page < pages) { ORD_F.page++; viewOrders(); } };

  $("#oAll").addEventListener("change", () => {
    const on = $("#oAll").checked;
    orders.forEach(o => { if (on) ORD_SEL.add(o.order_no); else ORD_SEL.delete(o.order_no); });
    viewOrders();
  });
  $$(".oSel").forEach(cb => cb.addEventListener("change", () => {
    if (cb.checked) ORD_SEL.add(cb.dataset.no); else ORD_SEL.delete(cb.dataset.no);
    viewOrders();
  }));
  const oAcc = $("#oAcc");
  if (oAcc) oAcc.onclick = async () => {
    const oids = orders.filter(o => ORD_SEL.has(o.order_no) && o.needs_accept).map(o => o.oid);
    if (!oids.length) { toast(t("already_accepted"), "warn"); return; }
    try {
      const r = await api("/dealer/order_action", { method: "POST", body: JSON.stringify({ action: "bulk_accept", oids }) });
      toast(t("ord_bulk_ok", { n: r.accepted, s: r.skipped }));
      ORD_SEL.clear(); viewOrders();
    } catch (e) { terr(e); }
  };
  const oInv = $("#oInv");
  if (oInv) oInv.onclick = () => {
    const targets = orders.filter(o => ORD_SEL.has(o.order_no) && o.status !== "cancelled");
    if (!targets.length) return;
    const w = window.open("", "_blank", "width=860,height=900");
    if (!w) { toast("popup blocked", "bad"); return; }
    printInvoicesDoc(w, targets);
  };

  const open = no => { const o = orders.find(x => x.order_no === no); if (o) orderModal(o); };
  $$(".ordrow").forEach(r => r.addEventListener("click", () => open(r.dataset.no)));
  $$("[data-view]").forEach(b => b.addEventListener("click", () => open(b.dataset.view)));
  $$("[data-lbl]").forEach(b => b.addEventListener("click", () => {
    const o = orders.find(x => x.order_no === b.dataset.lbl); if (o) printLabel(o);
  }));
}

function orderModal(o) {
  modal(`
    <h3 class="mono">${esc(o.order_no)}</h3>
    <div class="mh">${dFull(o.created_at)} · ${esc(o.customer || "—")}${o.phone ? " · " + esc(o.phone) : ""}</div>
    <div class="grp-h">${esc(t("group_items"))} — ${inr(o.my_gross)}</div>
    <div class="tbl-wrap"><table style="min-width:0"><thead><tr><th>${esc(t("part"))}</th><th>${esc(t("cond"))}</th><th>${esc(t("qty"))}</th><th>${esc(t("amount"))}</th></tr></thead><tbody>
      ${o.my_items.map(it => `<tr><td>${esc(it.name)}<br><span class="mono hint">${esc(it.part_id)}</span></td><td><span class="pill off">${esc(condT(it.cond))}</span></td><td>${it.qty}</td><td>${inr(it.price * it.qty)}</td></tr>`).join("")}
    </tbody></table></div>
    ${o.multi_seller ? `<p class="hint" style="margin-top:8px">ℹ︎ ${esc(t("multi_note"))}</p>` : ""}
    <div class="grp-h">${esc(t("payment"))} · ${esc(t("status"))}</div>
    <p><span class="pill ${esc(o.pay_status)}">${esc(payT(o.pay_status))}</span>
       <span class="pill ${o.pay === "razorpay" ? "rzp" : "cod"}">${esc(pmT(o.pay))}</span>
       <span class="pill ${esc(o.status)}">${esc(stT(o.status))}</span></p>
    ${o.courier ? `<p class="hint" style="margin-top:6px">${esc(t("courier"))}: <b>${esc(o.courier)}</b> · ${esc(o.tracking_no || "")}</p>` : ""}
    <div class="sec-t">${esc(t("ord_thread"))}</div>
    <div class="msg-th" id="omThread">
      ${(o.notes || []).map(n => `<div class="msg-b ${n.kind === "dealer" ? "dlr" : "cust"}">
        <div class="who">${n.kind === "dealer" ? esc(n.author || t("app")) : esc(n.author || t("customer"))} · ${dFull(n.at)}</div>${esc(n.body)}</div>`).join("")
        || `<div class="hint">—</div>`}
    </div>
    <div style="display:flex;gap:8px;margin-top:10px">
      <input id="omMsg" placeholder="${esc(t("ord_msg_ph"))}" style="flex:1">
      <button class="btn" id="omSend">${esc(t("ord_msg_send"))}</button>
    </div>
    <div class="sec-t">${esc(t("timeline"))}</div>
    ${(o.events || []).map(e => `<div class="ev"><b>${esc(e.status)}</b>${e.note ? " — " + esc(e.note) : ""}<br><span class="hint">${dFull(e.at)}</span></div>`).join("")}
    <div class="err" id="omErr"></div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:14px">
      ${o.needs_accept ? `<button class="btn ok" id="omAccept">✓ ${esc(t("accept"))}</button>` : o.accepted ? `<span class="pill on">${esc(t("accepted"))}</span>` : ""}
      ${(o.status === "placed" || o.status === "confirmed" || o.status === "packed") && !o.tracking_no ? `<button class="btn" id="omShip">📦 ${esc(t("ship"))}</button>` : ""}
      ${o.status !== "cancelled" ? `<button class="btn ghost" id="omLbl">🏷 ${esc(t("lbl_ship"))}</button>` : ""}
      <button class="btn ghost" id="omInv">🧾 ${esc(t("ord_invoice"))}</button>
      <button class="btn ghost" id="omClose" style="margin-left:auto">${esc(t("close"))}</button>
    </div>`, () => {
    $("#omClose").onclick = () => closeModal();
    $("#omLbl").onclick = () => printLabel(o);
    $("#omInv").onclick = () => printGSTInvoice(o.oid, o.order_no);
    $("#omSend").onclick = async () => {
      const body = $("#omMsg").value.trim();
      if (body.length < 2) return;
      try {
        await api("/dealer/order_note", { method: "POST", body: JSON.stringify({ oid: o.oid, body }) });
        $("#omMsg").value = "";
        $("#omThread").insertAdjacentHTML("beforeend",
          `<div class="msg-b dlr"><div class="who">${esc(ME ? ME.name : t("app"))} · ${esc(new Date().toLocaleString("en-IN"))}</div>${esc(body)}</div>`);
      } catch (e) { $("#omErr").textContent = e.message; }
    };
    $("#omMsg").addEventListener("keydown", e => { if (e.key === "Enter") $("#omSend").click(); });
    const acc = $("#omAccept");
    if (acc) acc.onclick = async () => {
      try {
        await api("/dealer/order_action", { method: "POST", body: JSON.stringify({ oid: o.oid, action: "accept" }) });
        toast(t("accepted") + " ✓"); closeModal(); viewOrders();
      } catch (e) { $("#omErr").textContent = e.message === "already_accepted" ? t("already_accepted") : e.message; }
    };
    const shp = $("#omShip");
    if (shp) shp.onclick = () => shipModal(o);
  }, true);
}

function shipModal(o) {
  modal(`
    <h3>📦 ${esc(t("ship"))} · <span class="mono">${esc(o.order_no)}</span></h3>
    <div class="mh">${esc(t("save_tracking"))}</div>
    <label><span>${esc(t("courier"))}</span><input id="shCourier" placeholder="${esc(t("courier_ph"))}" list="courierList">
      <datalist id="courierList"><option>Delhivery</option><option>BlueDart</option><option>DTDC</option><option>Ecom Express</option><option>India Post</option></datalist></label>
    <label><span>${esc(t("tracking"))}</span><input id="shTrack" placeholder="${esc(t("tracking_ph"))}" class="mono"></label>
    <div class="err" id="shErr"></div>
    <div style="display:flex;gap:8px;justify-content:flex-end">
      <button class="btn ghost" id="shCancel">${esc(t("close"))}</button>
      <button class="btn" id="shSave">${esc(t("save_tracking"))}</button>
    </div>`, () => {
    $("#shCancel").onclick = () => closeModal();
    $("#shSave").onclick = async () => {
      const courier = $("#shCourier").value.trim(), tracking = $("#shTrack").value.trim();
      if (!courier || !tracking) { $("#shErr").textContent = t("required"); return; }
      try {
        await api("/dealer/order_action", { method: "POST", body: JSON.stringify({ oid: o.oid, action: "ship", courier, tracking }) });
        toast(t("shipped") + " ✓"); closeModal("#modalRoot2"); closeModal(); viewOrders();
      } catch (e) { $("#shErr").textContent = e.message; }
    };
  }, false, "#modalRoot2");
}

/* ---------- shipping label / packing slip ---------- */
function printLabel(o) {
  const w = window.open("", "_blank", "width=760,height=880");
  if (!w) { toast("popup blocked", "bad"); return; }
  const me = ME || {};
  const addr = (() => { try { return JSON.parse(o.addr || "{}"); } catch (e) { return {}; } })();
  const shipTo = [addr.name || o.customer, addr.addr || o.addr || "", [addr.city, addr.pin].filter(Boolean).join(" - "), addr.state || ""]
    .filter(Boolean).join("<br>");
  const qr = btoa(String(o.order_no)).replace(/[^A-Za-z0-9]/g, "").slice(0, 22).replace(/(.{4})/g, "$1 ");
  w.document.write(`<!DOCTYPE html><html><head><meta charset="utf-8"><title>${esc(o.order_no)} — label</title>
  <style>
    body{font:13px/1.5 Inter,system-ui,sans-serif;color:#182338;margin:22px}
    .lbl{border:2px solid #182338;border-radius:10px;overflow:hidden;max-width:640px}
    .hd{background:#182338;color:#fff;padding:10px 16px;display:flex;justify-content:space-between;align-items:center}
    .hd b{font-size:16px;letter-spacing:.04em}.hd b i{color:#FF6B1A;font-style:normal}
    .cols{display:grid;grid-template-columns:1fr 1fr;gap:0}
    .cell{padding:12px 16px;border-bottom:1px solid #E3E9F2}
    .cell:nth-child(odd){border-right:1px solid #E3E9F2}
    .k{font-size:9.5px;font-weight:800;text-transform:uppercase;letter-spacing:.08em;color:#8896AE;margin-bottom:3px}
    .v{font-size:13px;font-weight:600}
    .ship{padding:14px 16px;border-bottom:1px solid #E3E9F2}
    .items{padding:12px 16px}
    table{width:100%;border-collapse:collapse;font-size:12.5px}
    th{text-align:left;font-size:10px;text-transform:uppercase;color:#5B6B85;border-bottom:1px solid #E3E9F2;padding:5px 4px}
    td{padding:6px 4px;border-bottom:1px dashed #EEF2F8}
    .barcode{font-family:ui-monospace,Menlo,monospace;font-size:18px;letter-spacing:2px;text-align:center;padding:14px;background:#F7FAFF;border-bottom:2px solid #182338}
    .note{font-size:10.5px;color:#8896AE;padding:10px 16px}
    @media print{body{margin:0}}
  </style></head><body>
  <div class="lbl">
    <div class="hd"><span><b>FIXIT<i>DRIVE</i></b> · ${esc(t("lbl_ship"))}</span><span style="font-size:12px">${dShort(o.created_at)}</span></div>
    <div class="barcode">▌▌▌▐▌ ${esc(o.order_no)} ▐▌▌▌▐<br><span style="font-size:11px;letter-spacing:1px">${esc(qr)}</span></div>
    <div class="cols">
      <div class="cell"><div class="k">${esc(t("inv_sold_by"))}</div><div class="v">${esc(me.name || "")}<br>${esc(me.city || "")}</div></div>
      <div class="cell"><div class="k">${esc(t("courier"))}</div><div class="v">${esc(o.courier || "—")}<br>${esc(o.tracking_no || "")}</div></div>
    </div>
    <div class="ship"><div class="k">${esc(t("inv_bill_to"))}</div><div class="v">${shipTo}</div>
      <div class="v" style="margin-top:4px">📞 ${esc(o.phone || "—")}</div></div>
    <div class="items"><table><thead><tr><th>${esc(t("part"))}</th><th>${esc(t("qty"))}</th></tr></thead><tbody>
      ${o.my_items.map(it => `<tr><td>${esc(it.name)} · ${esc(condT(it.cond))}</td><td><b>×${it.qty}</b></td></tr>`).join("")}
    </tbody></table></div>
    <div class="note">${esc(t("multi_note"))}</div>
  </div>
  </body></html>`);
  w.document.close();
  setTimeout(() => w.print(), 300);
}

/* ---------- GST tax invoice (single order) ---------- */
async function printGSTInvoice(oid, orderNo) {
  let inv;
  try { inv = (await api("/dealer/invoice?id=" + encodeURIComponent(oid))).invoice; }
  catch (e) { terr(e); return; }
  const w = window.open("", "_blank", "width=840,height=940");
  if (!w) { toast("popup blocked", "bad"); return; }
  w.document.write(gstInvoiceHtml(inv));
  w.document.close();
  setTimeout(() => w.print(), 300);
}
function gstInvoiceHtml(inv) {
  const s = inv.seller, c = inv.customer;
  return `<!DOCTYPE html><html><head><meta charset="utf-8"><title>${esc(inv.order_no)} — GST invoice</title>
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
    .meta{display:flex;gap:26px;font-size:12px;color:#5B6B85;margin-bottom:14px;flex-wrap:wrap}
    .note{font-size:11px;color:#8896AE;margin-top:20px}
    @media print{body{margin:12px}}
  </style></head><body>
  <div class="hd">
    <div><div class="brand">FIXIT<b>DRIVE</b></div><div style="font-size:11px;color:#5B6B85">India · genuine &amp; OEM-quality auto parts</div></div>
    <div style="text-align:right"><h2>${esc(t("inv_title"))}</h2>
      <div class="mono" style="margin-top:6px">${esc(t("inv_order"))}: <b>${esc(inv.order_no)}</b><br>
      ${esc(t("inv_date"))}: ${esc(String(inv.date).slice(0, 10))}<br>
      ${esc(t("inv_pay"))}: ${esc(pmT(inv.pay))} · ${esc(payT(inv.pay_status))}<br>
      ${esc(t("inv_status"))}: ${esc(stT(inv.status))}</div></div>
  </div>
  <div class="meta">
    <div><b>${esc(t("inv_sold_by"))}</b><br>${esc(s.name)}<br>${esc(s.city || "")}<br>
      ${s.gstin ? "GSTIN: <b>" + esc(s.gstin) + "</b>" : ""}${s.phone ? "<br>📞 " + esc(s.phone) : ""}</div>
    <div><b>${esc(t("inv_bill_to"))}</b><br>${esc(c.name || "—")}<br>${esc(c.phone || "")}<br>${esc((c.addr || "").replace(/[{}"\\]/g, " ").slice(0, 120))}</div>
  </div>
  <table><thead><tr><th>${esc(t("part"))}</th><th>${esc(t("inv_hsn"))}</th><th class="r">${esc(t("qty"))}</th><th class="r">${esc(t("unit_price"))}</th><th class="r">${esc(t("amount"))}</th></tr></thead><tbody>
    ${inv.items.map(it => `<tr><td>${esc(it.name)}<br><span class="mono">${esc(it.part_id)} · ${esc(it.cond)}</span></td><td class="mono">${esc(it.hsn || "8708")}</td><td class="r">${it.qty}</td><td class="r">${inr(it.price)}</td><td class="r">${inr(it.amount)}</td></tr>`).join("")}
  </tbody></table>
  <table class="tot" style="width:320px;margin-left:auto">
    <tr><td>${esc(t("po_gross"))}</td><td class="r">${inr(inv.gross)}</td></tr>
    <tr><td>${esc(t("po_comm_line"))} (${inv.commission_pct}%)</td><td class="r">−${inr(inv.commission)}</td></tr>
    <tr class="big"><td>${esc(t("po_net"))}</td><td class="r">${inr(inv.net)}</td></tr>
  </table>
  <p class="note">${esc(t("inv_note"))} ${esc(t("inv_thanks"))}</p>
  </body></html>`;
}
/* multi-invoice print (bulk) */
function printInvoicesDoc(w, orders) {
  const parts = orders.map((o, i) => `<div style="${i ? "page-break-before:always" : ""}">
    <div class="mono" style="font-weight:800;margin:14px 0 6px">${esc(o.order_no)} · ${esc(o.customer || "")} · ${inr(o.my_gross)} · ${esc(stT(o.status))}</div>
    <table><thead><tr><th>${esc(t("part"))}</th><th>${esc(t("cond"))}</th><th class="r">${esc(t("qty"))}</th><th class="r">${esc(t("amount"))}</th></tr></thead><tbody>
    ${o.my_items.map(it => `<tr><td>${esc(it.name)}</td><td>${esc(it.cond)}</td><td class="r">${it.qty}</td><td class="r">${inr(it.price * it.qty)}</td></tr>`).join("")}
    </tbody></table></div>`).join("");
  w.document.write(`<!DOCTYPE html><html><head><meta charset="utf-8"><title>invoices</title>
  <style>body{font:13px/1.5 Inter,system-ui,sans-serif;color:#182338;margin:26px}
  table{width:100%;border-collapse:collapse;margin:8px 0 26px}
  th{background:#F2F5FA;text-align:left;font-size:10.5px;text-transform:uppercase;color:#5B6B85;padding:7px 9px;border-bottom:2px solid #E3E9F2}
  td{padding:7px 9px;border-bottom:1px solid #EEF2F8;font-size:12.5px}
  .r{text-align:right}.mono{font-family:ui-monospace,Menlo,monospace}</style></head><body>${parts}</body></html>`);
  w.document.close();
  setTimeout(() => w.print(), 400);
}

/* =================== RETURNS =================== */
let RET_FILTER = "pending";
async function viewReturns() {
  if (window._retPrefill != null) { RET_FILTER = window._retPrefill ? "pending" : "all"; window._retPrefill = null; }
  const j = await api("/dealer/returns" + (RET_FILTER === "pending" ? "?status=requested" : ""));
  const rows = j.returns || [];
  renderSidebar();
  const pill = s => `<span class="pill ${esc(s)}${s === "requested" ? " requested" : ""}">${esc(t("st_" + s))}</span>`;

  $("#main").innerHTML = `
  <div class="kpis">
    <div class="card kpi"><div class="k">${esc(t("ret_open"))}</div><div class="v ${j.open ? "bad" : "ok"}">${j.open}</div></div>
    <div class="card kpi"><div class="k">${esc(t("ret_value"))}</div><div class="v acc">${inrK(j.open_value || 0)}</div></div>
  </div>
  <div class="card panel">
    <h2>${esc(t("ret_title"))}
      <span class="lnk">
        <button class="btn ghost sm ${RET_FILTER === "pending" ? "" : ""}" id="rfP" style="${RET_FILTER === "pending" ? "border-color:var(--acc);color:var(--acc-d)" : ""}">${esc(t("filter_pending"))}</button>
        <button class="btn ghost sm" id="rfA" style="${RET_FILTER === "all" ? "border-color:var(--acc);color:var(--acc-d)" : ""}">${esc(t("filter_all"))}</button>
      </span>
    </h2>
    <div class="tbl-wrap"><table><thead><tr>
      <th>#</th><th>${esc(t("part"))}</th><th>${esc(t("kind_return"))}/RTO</th><th>${esc(t("ret_amount"))}</th>
      <th>${esc(t("ret_reason"))}</th><th>${esc(t("status"))}</th><th>${esc(t("ret_requested_on"))}</th><th>${esc(t("actions"))}</th>
    </tr></thead><tbody>
    ${rows.map(r => `<tr>
      <td class="mono"><b>${esc(r.order_no)}</b><br><span class="hint">#${r.id}</span></td>
      <td><div class="pd-cell"><img class="thumb" src="${imgSrc((r.part_id || "P01"))}" alt="" onerror="this.style.visibility='hidden'"><div><b>${esc(r.part_name || r.part_id)}</b><span class="mono">${esc(r.part_id || "")} · ${esc(r.cond || "")} × ${r.qty}</span></div></div></td>
      <td><span class="pill ${r.kind === "rto" ? "rto" : "rk-return"}">${esc(r.kind === "rto" ? t("kind_rto") : t("kind_return"))}</span></td>
      <td><b>${inr(r.amount)}</b>${r.refund != null ? `<br><span class="hint">↩ ${inr(r.refund)}</span>` : ""}</td>
      <td>${esc(r.reason || "—")}${r.comment ? `<br><span class="hint">${esc(r.comment)}</span>` : ""}</td>
      <td>${pill(r.status)}</td>
      <td class="hint">${dShort(r.created_at)}</td>
      <td style="white-space:nowrap">${returnActions(r)}</td>
    </tr>`).join("") || `<tr><td colspan="8" class="hint">${esc(t("ret_none"))}</td></tr>`}
    </tbody></table></div>
  </div>`;

  $("#rfP").onclick = () => { RET_FILTER = "pending"; viewReturns(); };
  $("#rfA").onclick = () => { RET_FILTER = "all"; viewReturns(); };
  $$("[data-ret]").forEach(b => b.addEventListener("click", () => retAction(rows.find(x => x.id === +b.dataset.ret), b.dataset.act)));
}
function returnActions(r) {
  const a = [];
  if (r.status === "requested") {
    a.push(`<button class="btn ok sm" data-ret="${r.id}" data-act="approve">✓ ${esc(t("ret_approve"))}</button>`);
    a.push(`<button class="btn bad sm" data-ret="${r.id}" data-act="reject">✕ ${esc(t("ret_reject"))}</button>`);
  } else if (r.status === "approved") {
    a.push(`<button class="btn blue sm" data-ret="${r.id}" data-act="receive">📥 ${esc(t("ret_receive"))}</button>`);
  } else if (r.status === "received") {
    /* v7: dealer confirms the part is back and REQUESTS the refund — finance confirms it against a payment reference */
    a.push(`<button class="btn ok sm" data-ret="${r.id}" data-act="refund">₹ ${esc(t("ret_refund"))}</button>`);
    a.push(`<button class="btn ghost sm" data-ret="${r.id}" data-act="close">${esc(t("ret_close_btn"))}</button>`);
  } else if (r.status === "refund_initiated") {
    return `<span class="hint">${esc(t("st_refund_initiated"))}<br>${dShort(r.resolved_at || r.created_at)}</span>`;
  } else return `<span class="hint">${dShort(r.resolved_at || r.created_at)}</span>`;
  return a.join(" ");
}
function retAction(r, act) {
  if (!r) return;
  if (act === "reject") {
    modal(`<h3>${esc(t("ret_reject"))} · <span class="mono">${esc(r.order_no)}</span></h3>
      <p style="margin:10px 0 16px;font-size:13.5px">${esc(t("ret_confirm_reject"))}</p>
      <div style="display:flex;gap:8px;justify-content:flex-end">
        <button class="btn ghost" id="rjNo">${esc(t("close"))}</button>
        <button class="btn bad" id="rjYes">${esc(t("yes"))}, ${esc(t("ret_reject"))}</button>
      </div>`, () => {
      $("#rjNo").onclick = () => closeModal();
      $("#rjYes").onclick = () => doRetAction(r, "reject");
    });
    return;
  }
  if (act === "refund") {
    modal(`<h3>${esc(t("ret_refund"))} · <span class="mono">${esc(r.order_no)}</span></h3>
      <label style="margin-top:10px"><span>${esc(t("ret_refund_amt"))}</span><input id="rfAmt" type="number" min="1" value="${r.amount}"></label>
      <p class="hint" style="margin:10px 0 0">${esc(t("ret_refund_note"))}</p>
      <div style="display:flex;gap:8px;justify-content:flex-end">
        <button class="btn ghost" id="rfNo">${esc(t("close"))}</button>
        <button class="btn ok" id="rfYes">₹ ${esc(t("ret_refund"))}</button>
      </div>`, () => {
      $("#rfNo").onclick = () => closeModal();
      $("#rfYes").onclick = () => doRetAction(r, "refund", +$("#rfAmt").value);
    });
    return;
  }
  doRetAction(r, act);
}
async function doRetAction(r, act, refund) {
  try {
    const body = { id: r.id, action: act };
    if (act === "refund") body.refund = refund;
    await api("/dealer/return_action", { method: "POST", body: JSON.stringify(body) });
    toast(t("ret_ok_" + act) + " ✓");
    closeModal();
    const s = await apiSoft("/dealer/stats"); if (s && s.stats) { TODO = s.stats; renderSidebar(); }
    viewReturns();
  } catch (e) { terr(e); }
}

/* register views */
VIEWS.dash = viewDash;
VIEWS.listings = viewListings;
VIEWS.orders = viewOrders;
VIEWS.returns = viewReturns;
