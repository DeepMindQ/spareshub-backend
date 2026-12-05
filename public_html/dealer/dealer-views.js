/* Fixit Drive Dealer v3 — views: dashboard, listings, orders, payouts, store. */
"use strict";

/* =================== DASHBOARD =================== */
let DASH_DAYS = 30;
async function viewDash() {
  const [statsJ, serJ] = await Promise.all([
    api("/dealer/stats"),
    api("/dealer/series?days=" + DASH_DAYS),
  ]);
  const s = statsJ.stats, ser = serJ.series || [];
  TODO = { pending_accept: s.pending_accept, low_stock: s.low_stock };
  renderSidebar(); renderTop();

  const sum = arr => arr.reduce((a, x) => a + x, 0);
  const half = Math.max(1, Math.floor(ser.length / 2));
  const revNow = sum(ser.map(x => x.revenue)), ordsNow = sum(ser.map(x => x.orders));
  const revPrev = sum(ser.slice(0, half).map(x => x.revenue)), ordsPrev = sum(ser.slice(0, half).map(x => x.orders));
  const dPct = (now, prev) => prev > 0 ? Math.round((now - prev) / prev * 100) : (now > 0 ? 100 : 0);
  const delta = d => d > 0 ? `<span class="d up">▲ ${d}%</span>` : d < 0 ? `<span class="d down">▼ ${Math.abs(d)}%</span>` : `<span class="d flat">—</span>`;
  const revD = dPct(revNow, revPrev), ordD = dPct(ordsNow, ordsPrev);
  const aov = ordsNow > 0 ? revNow / ordsNow : 0;
  const po = s.payouts || {};

  $("#main").innerHTML = `
  <div class="toolbar" style="margin-bottom:0">
    <div class="sp"></div>
    <div class="seg" style="display:flex;gap:0">
      ${[7, 30, 90].map(d => `<button class="btn ghost sm" data-d="${d}" style="${DASH_DAYS === d ? "border-color:var(--acc);color:var(--acc-d)" : ""}">${esc(t("kpi_" + d))}</button>`).join("")}
    </div>
  </div>
  <div class="kpis" style="margin-top:12px">
    <div class="card kpi"><div class="k">${esc(t("kpi_rev"))} · ${esc(t("kpi_" + DASH_DAYS))}</div><div class="v ok">${inrK(revNow)}</div>${delta(revD)}</div>
    <div class="card kpi"><div class="k">${esc(t("kpi_orders"))} · ${esc(t("kpi_" + DASH_DAYS))}</div><div class="v">${ordsNow}</div>${delta(ordD)}</div>
    <div class="card kpi"><div class="k">${esc(t("kpi_aov"))}</div><div class="v acc">${inr(aov)}</div><span class="d flat">${esc(t("all_time"))}: ${inr(s.revenue_all)}</span></div>
    <div class="card kpi ${s.pending_accept ? "" : ""}"><div class="k">${esc(t("kpi_accept"))}</div><div class="v ${s.pending_accept ? "bad" : ""}">${s.pending_accept}</div></div>
    <div class="card kpi"><div class="k">${esc(t("kpi_ship"))}</div><div class="v ${s.to_ship ? "acc" : ""}">${s.to_ship}</div></div>
    <div class="card kpi"><div class="k">${esc(t("kpi_next"))}</div><div class="v">${inrK(po.next || 0)}</div><span class="d flat">${esc(t("po_transit"))}: ${inrK(po.in_transit || 0)}</span></div>
  </div>

  <div class="card panel">
    <h2>${esc(t("chart_rev"))} · ${esc(t("chart_orders"))}</h2>
    ${dChart(ser)}
  </div>

  <div class="card panel">
    <h2>${esc(t("todo"))}</h2>
    ${!s.pending_accept && !s.to_ship && !s.low_stock && !s.out_of_stock
      ? `<div class="hint">${esc(t("todo_none"))}</div>` : `
    <div class="todo-grid">
      <div class="card todo ${s.pending_accept ? "hot" : ""}" data-go="orders" data-f="status:placed"><div class="n">${s.pending_accept}</div><div class="l">${esc(t("todo_accept"))}</div></div>
      <div class="card todo ${s.to_ship ? "mid" : ""}" data-go="orders" data-f="status:confirmed"><div class="n">${s.to_ship}</div><div class="l">${esc(t("todo_ship"))}</div></div>
      <div class="card todo ${s.low_stock ? "mid" : ""}" data-go="listings"><div class="n">${s.low_stock}</div><div class="l">${esc(t("todo_low"))}</div></div>
      <div class="card todo ${s.out_of_stock ? "hot" : ""}" data-go="listings"><div class="n">${s.out_of_stock}</div><div class="l">${esc(t("todo_oos"))}</div></div>
    </div>`}
  </div>

  <div style="display:grid;grid-template-columns:1.4fr 1fr;gap:16px;align-items:start" class="dash-cols">
    <div class="card panel">
      <h2>${esc(t("top_parts"))}</h2>
      <div class="tbl-wrap"><table><thead><tr><th>${esc(t("part"))}</th><th>${esc(t("qty"))}</th><th>${esc(t("po_gross"))}</th></tr></thead><tbody>
        ${(serJ.top_parts || []).map(p => `<tr><td>${esc(p.part_name)}<br><span class="mono hint">${esc(p.part_id)}</span></td><td>${p.sold}</td><td><b>${inr(p.revenue)}</b></td></tr>`).join("") || `<tr><td colspan="3" class="hint">${esc(t("no_data"))}</td></tr>`}
      </tbody></table></div>
    </div>
    <div>
      <div class="card panel">
        <h2>${esc(t("cat_mix"))}</h2>
        ${dCatMix(serJ.cat_mix || [])}
      </div>
      <div class="card panel">
        <h2>${esc(t("kpi_low"))}</h2>
        <div class="tbl-wrap"><table><thead><tr><th>${esc(t("part"))}</th><th>${esc(t("cond"))}</th><th>${esc(t("stock"))}</th></tr></thead><tbody>
          ${(s.low_list || []).map(l => `<tr><td class="pd-cell"><img class="thumb" src="${imgSrc(l.img)}" alt=""><div><b>${esc(l.name)}</b><span class="mono">${esc(l.part_id)}</span></div></td><td><span class="pill off">${esc(l.cond)}</span></td><td><b style="color:${l.stock === 0 ? "var(--bad)" : "var(--warn)"}">${l.stock}</b></td></tr>`).join("") || `<tr><td colspan="3" class="hint">${esc(t("todo_none"))}</td></tr>`}
        </tbody></table></div>
      </div>
    </div>
  </div>`;

  $$("[data-d]").forEach(b => b.addEventListener("click", () => { DASH_DAYS = +b.dataset.d; viewDash(); }));
  $$("[data-go]").forEach(el => el.addEventListener("click", () => {
    if (el.dataset.go === "orders") { window._ordPrefill = el.dataset.f || ""; location.hash = "#/orders"; }
    else location.hash = "#/" + el.dataset.go;
  }));
}

/* --- SVG chart: revenue line/area + order bars (shared with admin design) --- */
function dChart(series) {
  if (!series.length) return `<div class="hint">${esc(t("no_data"))}</div>`;
  const W = 720, H = 240, P = { l: 46, r: 40, t: 14, b: 26 };
  const maxR = Math.max(...series.map(x => x.revenue), 1) * 1.12;   /* headroom so the peak dot never touches the top gridline */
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
const LST_F = { q: "", cond: "", sort: "name" };
async function viewListings() {
  const { offers } = await api("/dealer/offers");
  let list = offers.slice();
  if (LST_F.q) {
    const nq = LST_F.q.toLowerCase();
    list = list.filter(o => (o.name + " " + (o.oem || "") + " " + o.part_id).toLowerCase().includes(nq));
  }
  if (LST_F.cond) list = list.filter(o => o.cond === LST_F.cond);
  list.sort((a, b) => LST_F.sort === "price" ? a.price - b.price : LST_F.sort === "stock" ? a.stock - b.stock : a.name.localeCompare(b.name));
  const conds = [...new Set(offers.map(o => o.cond))];

  $("#main").innerHTML = `
  <div class="card panel">
    <div class="toolbar">
      <input id="lq" placeholder="${esc(t("pick_ph"))}" value="${esc(LST_F.q)}" style="flex:1;min-width:170px">
      <select id="lcond">
        <option value="">${esc(t("all"))} · ${esc(t("cond"))}</option>
        ${conds.map(c => `<option value="${esc(c)}" ${LST_F.cond === c ? "selected" : ""}>${esc(condT(c))}</option>`).join("")}
      </select>
      <select id="lsort">
        ${["name", "price", "stock"].map(s => `<option value="${s}" ${LST_F.sort === s ? "selected" : ""}>${esc(t("sort_" + s))}</option>`).join("")}
      </select>
      <button class="btn" id="lAdd">＋ ${esc(t("add_listing"))}</button>
    </div>
    <div class="tbl-wrap"><table><thead><tr>
      <th>${esc(t("part"))}</th><th>${esc(t("cond"))}</th><th>${esc(t("price"))}</th><th>${esc(t("market_low"))}</th>
      <th>${esc(t("stock"))}</th><th>${esc(t("eta"))}</th><th>${esc(t("preorder"))}</th><th></th>
    </tr></thead><tbody>
    ${list.map(o => `<tr>
      <td><div class="pd-cell"><img class="thumb" src="${imgSrc(o.img)}" alt=""><div><b>${esc(o.name)}</b><span class="mono">${esc(o.oem || o.part_id)} · ${esc(o.cat || "")}</span></div></div></td>
      <td><span class="pill off">${esc(condT(o.cond))}</span></td>
      <td><b>${inr(o.price)}</b></td>
      <td>${o.cheapest ? `<span class="pill on">${esc(t("cheapest"))}</span>` : `<span class="hint">${inr(o.lowest_price)}</span>`}</td>
      <td><b style="color:${o.stock === 0 ? "var(--bad)" : o.stock <= 5 ? "var(--warn)" : "var(--tx)"}">${o.stock}</b></td>
      <td>${o.eta}</td>
      <td>${o.preorder ? `<span class="pill warnp">${esc(t("preorder"))}</span>` : '<span class="hint">—</span>'}</td>
      <td style="white-space:nowrap">
        <button class="btn ghost sm" data-edit="${o.id}">${esc(t("edit"))}</button>
        <button class="btn bad sm" data-del="${o.id}">${esc(t("delete"))}</button>
      </td>
    </tr>`).join("") || `<tr><td colspan="8" class="hint">${esc(t("no_offers"))}</td></tr>`}
    </tbody></table></div>
    <p class="hint" style="margin-top:10px">${list.length} / ${offers.length}</p>
  </div>`;

  $("#lq").addEventListener("input", () => { LST_F.q = $("#lq").value.trim(); });
  $("#lq").addEventListener("keydown", e => { if (e.key === "Enter") viewListings(); });
  $("#lcond").addEventListener("change", () => { LST_F.cond = $("#lcond").value; viewListings(); });
  $("#lsort").addEventListener("change", () => { LST_F.sort = $("#lsort").value; viewListings(); });
  $("#lAdd").addEventListener("click", () => offerModal(null, offers));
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

/* offer editor: edit existing OR create (with part picker) */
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
    <div class="grid2">
      <label><span>${esc(t("price"))} (₹)</span><input id="ofPrice" type="number" min="1" step="0.5" value="${isEdit ? o.price : ""}" placeholder="1240"></label>
      <label><span>${esc(t("stock"))}</span><input id="ofStock" type="number" min="0" value="${isEdit ? o.stock : ""}" placeholder="24"></label>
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
          preorder: $("#ofPre").checked }) });
        closeModal(); toast(isEdit ? t("updated") : t("saved"));
        if (!isEdit) { LST_F.q = ""; LST_F.cond = ""; }
        viewListings();
      } catch (e) { $("#ofErr").textContent = e.message; }
    };
  });
}

/* part search inside the add-listing modal (uses #modalRoot2 so the form stays visible) */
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
        $("#ofPick").innerHTML = (j.parts || []).map(p => {
          const taken = mine.has(p.id + "|" + (p.conds && p.conds[0]));
          return `<div class="pp-it" data-pid="${esc(p.id)}"><img src="${imgSrc(p.img)}" alt="">
            <div style="flex:1"><b>${esc(p.name)}</b><span class="mono">${esc(p.oem || p.id)}</span></div>
            <span class="hint">${esc((p.conds || []).join(" · "))}</span></div>`;
        }).join("") || `<div class="hint" style="padding:10px">${esc(t("no_data"))}</div>`;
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
async function viewOrders() {
  if (window._ordPrefill) {
    const [k, v] = window._ordPrefill.split(":");
    ORD_F[k] = v; ORD_F.page = 1; window._ordPrefill = null;
  }
  const qs = new URLSearchParams();
  if (ORD_F.q) qs.set("q", ORD_F.q);
  if (ORD_F.status) qs.set("status", ORD_F.status);
  qs.set("per_page", ORD_F.per); qs.set("page", ORD_F.page);
  const { orders, total, page, pages } = await api("/dealer/orders?" + qs.toString());

  $("#main").innerHTML = `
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
      <th>${esc(t("order"))}</th><th>${esc(t("customer"))}</th><th class="hide-sm">${esc(t("my_items"))}</th>
      <th>${esc(t("my_value"))}</th><th>${esc(t("payment"))}</th><th>${esc(t("status"))}</th><th class="hide-sm">${esc(t("courier"))}</th><th></th>
    </tr></thead><tbody>
    ${orders.map(o => `<tr>
      <td class="mono ordrow" data-no="${esc(o.order_no)}" style="cursor:pointer"><b>${esc(o.order_no)}</b><br><span class="hint">${dShort(o.created_at)}</span></td>
      <td>${esc(o.customer || "—")}</td>
      <td class="hide-sm">${o.my_items.map(it => `${esc(it.name)}<br><span class="hint">${esc(condT(it.cond))} × ${it.qty}</span>`).join("")}</td>
      <td><b>${inr(o.my_gross)}</b></td>
      <td><span class="pill ${esc(o.pay_status)}">${esc(payT(o.pay_status))}</span><br><span class="pill ${o.pay === "razorpay" ? "rzp" : "cod"}">${esc(pmT(o.pay))}</span></td>
      <td><span class="pill ${esc(o.status)}">${esc(stT(o.status))}</span>${o.needs_accept ? `<br><span class="pill pending" style="margin-top:3px">${esc(t("todo_accept"))}</span>` : ""}</td>
      <td class="hide-sm">${o.courier ? `<span class="hint">${esc(o.courier)}<br>${esc(o.tracking_no || "")}</span>` : `<span class="hint">${esc(t("no_tracking"))}</span>`}</td>
      <td><button class="btn ghost sm" data-view="${esc(o.order_no)}">${esc(t("view"))}</button></td>
    </tr>`).join("") || `<tr><td colspan="8" class="hint">${esc(t("no_data"))}</td></tr>`}
    </tbody></table></div>
    ${pagerHtml(page, pages)}
  </div>`;

  const apply = () => { ORD_F.q = $("#oq").value.trim(); ORD_F.status = $("#ost").value; ORD_F.page = 1; viewOrders(); };
  $("#oGo").addEventListener("click", apply);
  $("#oq").addEventListener("keydown", e => { if (e.key === "Enter") apply(); });
  $("#ost").addEventListener("change", apply);
  const prev = $("#pgPrev"), next = $("#pgNext");
  if (prev) prev.onclick = () => { if (ORD_F.page > 1) { ORD_F.page--; viewOrders(); } };
  if (next) next.onclick = () => { if (ORD_F.page < pages) { ORD_F.page++; viewOrders(); } };
  const open = no => { const o = orders.find(x => x.order_no === no); if (o) orderModal(o); };
  $$(".ordrow").forEach(r => r.addEventListener("click", () => open(r.dataset.no)));
  $$("[data-view]").forEach(b => b.addEventListener("click", () => open(b.dataset.view)));
}

function orderModal(o) {
  modal(`
    <h3 class="mono">${esc(o.order_no)}</h3>
    <div class="mh">${dFull(o.created_at)} · ${esc(o.customer || "—")}</div>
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
    <div class="sec-t">${esc(t("timeline"))}</div>
    ${(o.events || []).map(e => `<div class="ev"><b>${esc(e.status)}</b>${e.note ? " — " + esc(e.note) : ""}<br><span class="hint">${dFull(e.at)}</span></div>`).join("")}
    <div class="err" id="omErr"></div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:14px">
      ${o.needs_accept ? `<button class="btn ok" id="omAccept">✓ ${esc(t("accept"))}</button>` : o.accepted ? `<span class="pill on">${esc(t("accepted"))}</span>` : ""}
      ${(o.status === "placed" || o.status === "confirmed" || o.status === "packed") && !o.tracking_no ? `<button class="btn" id="omShip">📦 ${esc(t("ship"))}</button>` : ""}
      <button class="btn ghost" id="omInv">🖨 ${esc(t("print_invoice"))}</button>
      <button class="btn ghost" id="omClose" style="margin-left:auto">${esc(t("close"))}</button>
    </div>`, () => {
    $("#omClose").onclick = () => closeModal();
    $("#omInv").onclick = () => printInvoice(o);
    const acc = $("#omAccept");
    if (acc) acc.onclick = async () => {
      try {
        const j = await api("/dealer/order_action", { method: "POST", body: JSON.stringify({ oid: o.oid, action: "accept" }) });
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

/* ---------- invoice print (my items only) ---------- */
function printInvoice(o) {
  const w = window.open("", "_blank", "width=820,height=940");
  if (!w) { toast("popup blocked", "bad"); return; }
  const me = ME || {};
  w.document.write(`<!DOCTYPE html><html><head><meta charset="utf-8"><title>${esc(o.order_no)}</title>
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
  </style></head><body>
  <div class="hd">
    <div><div class="brand">FIXIT<b>DRIVE</b></div><div style="font-size:11px;color:#5B6B85">India · genuine &amp; OEM-quality auto parts</div></div>
    <div style="text-align:right"><h2>${esc(t("inv_title"))}</h2>
      <div class="mono" style="margin-top:6px">${esc(t("inv_order"))}: <b>${esc(o.order_no)}</b><br>
      ${esc(t("inv_date"))}: ${dShort(o.created_at)}<br>
      ${esc(t("inv_pay"))}: ${esc(pmT(o.pay))} · ${esc(payT(o.pay_status))}<br>
      ${esc(t("inv_status"))}: ${esc(stT(o.status))}</div></div>
  </div>
  <div class="meta">
    <div><b>${esc(t("inv_sold_by"))}</b><br>${esc(me.name || "")}<br>${esc(me.city || "")}${me.spec ? " · " + esc(me.spec) : ""}</div>
    <div><b>${esc(t("customer"))}</b><br>${esc(o.customer || "—")}</div>
  </div>
  <table><thead><tr><th>${esc(t("part"))}</th><th>${esc(t("cond"))}</th><th class="r">${esc(t("qty"))}</th><th class="r">${esc(t("unit_price"))}</th><th class="r">${esc(t("amount"))}</th></tr></thead><tbody>
    ${o.my_items.map(it => `<tr><td>${esc(it.name)}<br><span class="mono">${esc(it.part_id)}</span></td><td>${esc(it.cond)}</td><td class="r">${it.qty}</td><td class="r">${inr(it.price)}</td><td class="r">${inr(it.price * it.qty)}</td></tr>`).join("")}
  </tbody></table>
  <table class="tot" style="width:280px;margin-left:auto">
    <tr><td>${esc(t("po_gross"))}</td><td class="r">${inr(o.my_gross)}</td></tr>
    <tr class="big"><td>${esc(t("amount"))}</td><td class="r">${inr(o.my_gross)}</td></tr>
  </table>
  <p class="note">${esc(t("inv_note"))} ${esc(t("inv_thanks"))}</p>
  </body></html>`);
  w.document.close();
  setTimeout(() => w.print(), 350);
}

/* =================== PAYOUTS =================== */
async function viewPayouts() {
  const { rows, summary, commission_pct, gateway_pct } = await api("/dealer/payouts");
  const sm = summary || {};
  $("#main").innerHTML = `
  <div class="kpis">
    <div class="card kpi"><div class="k">${esc(t("po_next"))}</div><div class="v acc">${inrK(sm.next || 0)}</div></div>
    <div class="card kpi"><div class="k">${esc(t("po_transit"))}</div><div class="v">${inrK(sm.in_transit || 0)}</div></div>
    <div class="card kpi"><div class="k">${esc(t("po_paid"))}</div><div class="v ok">${inrK(sm.paid || 0)}</div></div>
    <div class="card kpi"><div class="k">${esc(t("po_comm"))}</div><div class="v">${commission_pct}%</div></div>
  </div>
  <div class="card panel">
    <h2>${esc(t("payouts_t"))}<span class="lnk"><button class="btn ghost sm" id="poCsv">${esc(t("export_csv"))}</button></span></h2>
    <div class="tbl-wrap"><table><thead><tr>
      <th>#</th><th>${esc(t("order"))}</th><th>${esc(t("po_gross"))}</th><th>${esc(t("po_comm"))}</th>
      <th>${esc(t("po_gw"))}</th><th>${esc(t("po_net"))}</th><th>${esc(t("po_date"))}</th><th>${esc(t("po_status"))}</th>
    </tr></thead><tbody>
    ${rows.map(r => `<tr>
      <td class="mono">${esc(r.payout_no)}</td>
      <td class="mono"><b>${esc(r.order_no)}</b><br><span class="hint">${esc(stT(r.order_status))} · ${esc(pmT(r.pay))}</span></td>
      <td>${inr(r.gross)}</td>
      <td class="hint">−${inr(r.commission)}</td>
      <td class="hint">−${inr(r.gateway)}</td>
      <td><b>${inr(r.net)}</b></td>
      <td class="hint">${esc(r.payout_date)}</td>
      <td><span class="pill ${r.status === "paid" ? "paid" : r.status === "in_transit" ? "transit" : "pending"}">${esc(t("st_" + (r.status === "paid" ? "paidout" : r.status === "in_transit" ? "in_transit" : "processing")))}</span></td>
    </tr>`).join("") || `<tr><td colspan="8" class="hint">${esc(t("no_data"))}</td></tr>`}
    </tbody></table></div>
    <p class="hint" style="margin-top:10px">🔒 ${esc(t("po_note"))}${gateway_pct ? ` (${esc(t("po_gw"))}: ${gateway_pct}%)` : ""}</p>
  </div>`;
  $("#poCsv").addEventListener("click", dlSettlements);
}

/* =================== STORE =================== */
async function viewStore() {
  const { dealer: d } = await api("/dealer/me");
  $("#main").innerHTML = `
  <div style="display:grid;grid-template-columns:1fr 1.4fr;gap:16px;align-items:start" class="store-grid">
    <div class="card panel">
      <div style="display:flex;gap:14px;align-items:center">
        <div style="width:56px;height:56px;border-radius:14px;background:linear-gradient(135deg,var(--acc),#FFA05C);color:#fff;font:800 20px Inter;display:flex;align-items:center;justify-content:center">${esc(initials(d.name))}</div>
        <div><h2 style="margin:0">${esc(d.name)}</h2>
        <div style="font-size:12px;color:var(--tx2)">${esc(d.type || "")} · ${esc(d.city || "")}</div></div>
      </div>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:16px">
        <div><div class="hint">${esc(t("st_rating"))}</div><b style="font-size:16px">★ ${d.rating != null ? d.rating : "—"}</b></div>
        <div><div class="hint">${esc(t("st_ret"))}</div><b style="font-size:16px">${d.ret != null ? d.ret + "%" : "—"}</b></div>
        <div><div class="hint">${esc(t("st_plan"))}</div><b style="font-size:16px">${esc(d.plan || "—")}</b></div>
        <div><div class="hint">${esc(t("st_since"))}</div><b style="font-size:16px">${d.since || "—"}</b></div>
      </div>
      ${d.verified ? `<p style="margin-top:14px"><span class="pill on">✓ ${esc(t("st_verified"))}</span></p>` : ""}
    </div>
    <div class="card panel">
      <h2>${esc(t("store_t"))}</h2>
      <div class="grid2">
        <label><span>${esc(t("st_name"))}</span><input id="pfName" value="${esc(d.name)}"></label>
        <label><span>${esc(t("st_city"))}</span><input id="pfCity" value="${esc(d.city || "")}"></label>
      </div>
      <div class="grid2">
        <label><span>${esc(t("st_type"))}</span><input id="pfType" value="${esc(d.type || "")}"></label>
        <label><span>${esc(t("st_spec"))}</span><input id="pfSpec" value="${esc(d.spec || "")}"></label>
      </div>
      <div class="err" id="pfErr"></div>
      <div style="display:flex;gap:8px;flex-wrap:wrap">
        <button class="btn" id="pfSave">${esc(t("save"))}</button>
        <button class="btn ghost" id="pfPass">${esc(t("change_pass"))}</button>
      </div>
      <p class="hint" style="margin-top:12px">${esc(t("lg_email"))}: <b>${esc(d.email || "—")}</b> · ID <span class="mono">${esc(d.id)}</span></p>
    </div>
  </div>`;
  $("#pfSave").addEventListener("click", async () => {
    try {
      const j = await api("/dealer/profile", { method: "PUT", body: JSON.stringify({
        name: $("#pfName").value, city: $("#pfCity").value, type: $("#pfType").value, spec: $("#pfSpec").value }) });
      ME = j.dealer; toast(t("saved")); renderSidebar(); renderTop(); viewStore();
    } catch (e) { $("#pfErr").textContent = e.message; }
  });
  $("#pfPass").addEventListener("click", () => $("#btnPass").click());
}
