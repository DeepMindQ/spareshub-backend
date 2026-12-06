/* Fixit Drive Admin v6 — views: employees & permissions (owner), dispatch
   queue with per-dealer AWB entry, catalogue review (dealer submissions +
   listing pause), upgraded order modal (per-dealer shipments, permission-
   gated actions), returns with case timeline & support messages.
   Loaded after admin-views*.js; overrides pick up where v2-v5 left off. */
"use strict";

/* =================== TEAM (employees & permissions — owner only) =================== */
async function viewTeam() {
  const { employees, roles } = await api("/admin/employees");
  const rolePill = r => `<span class="pill ${r === "owner" ? "kyc_verified" : r === "finance" ? "fs_accrued" : "placed"}">${esc(t("role_" + r))}</span>`;
  $("#main").innerHTML = `
  <div class="card panel" style="margin-bottom:14px"><div class="hint">${esc(t("team_hint"))}</div></div>
  <div class="card panel">
    <div class="toolbar">
      <b style="font-size:14px">${esc(t("nav_team"))} · ${employees.length}</b>
      <div class="sp"></div>
      <button class="btn" id="tAdd">＋ ${esc(t("team_add"))}</button>
    </div>
    <div class="tbl-wrap"><table><thead><tr>
      <th>${esc(t("team_member"))}</th><th>${esc(t("lg_email"))}</th><th>${esc(t("team_role"))}</th>
      <th>${esc(t("team_active"))}</th><th>${esc(t("team_lastlogin"))}</th><th></th>
    </tr></thead><tbody>
    ${employees.map(e => `<tr>
      <td><b>${esc(e.name)}</b>${e.id === ME.id ? ` <span class="hint">(you)</span>` : ""}</td>
      <td class="mono">${esc(e.email)}</td>
      <td>${rolePill(e.staff_role)}</td>
      <td>${e.is_active ? `<span class="pill on">ON</span>` : `<span class="pill off">OFF</span>`}</td>
      <td class="hint">${e.last_login ? dFull(e.last_login) : "—"}</td>
      <td><button class="btn ghost sm" data-ed="${e.id}">${esc(t("edit"))}</button></td>
    </tr>`).join("")}
    </tbody></table></div>
  </div>
  <div class="card panel">
    <h2>${esc(t("team_perm"))}</h2>
    <div class="tbl-wrap"><table><thead><tr>
      <th>${esc(t("team_role"))}</th><th>${esc(t("team_perm"))}</th>
    </tr></thead><tbody>
    ${Object.entries(roles).map(([role, perms]) => `<tr>
      <td style="white-space:nowrap">${rolePill(role)}</td>
      <td>${perms.includes("*")
        ? `<span class="pill kyc_verified">FULL ACCESS</span>`
        : perms.map(p => `<span class="pill placed" style="margin:2px 4px 2px 0">${esc(p)}</span>`).join("")}</td>
    </tr>`).join("")}
    </tbody></table></div>
  </div>`;
  $("#tAdd").onclick = () => teamModal(null);
  $$("[data-ed]").forEach(b => b.addEventListener("click", () =>
    teamModal(employees.find(x => x.id === +b.dataset.ed) || null)));
}

function teamModal(e) {
  const roles = ["owner", "catalogue", "dispatch", "support", "finance"];
  modal(`
  <h3>${e ? esc(t("team_edit")) : esc(t("team_add"))}</h3>
  <div class="grid2">
    <label><span>${esc(t("team_member"))}</span><input id="tmName" value="${esc(e ? e.name : "")}"></label>
    <label><span>${esc(t("lg_email"))}</span><input id="tmEmail" type="email" value="${esc(e ? e.email : "")}"></label>
  </div>
  <div class="grid2">
    <label><span>${esc(t("team_role"))}</span>
      <select id="tmRole">${roles.map(r => `<option value="${r}" ${e && e.staff_role === r ? "selected" : ""}>${esc(t("role_" + r))}</option>`).join("")}</select>
    </label>
    <label><span>${esc(t("team_pass"))}</span><input id="tmPass" type="password" placeholder="••••••••"></label>
  </div>
  <label class="chk"><input type="checkbox" id="tmActive" ${!e || e.is_active ? "checked" : ""}><span>${esc(t("team_active"))}</span></label>
  <div class="err" id="tmErr"></div>
  <div style="display:flex;gap:8px;justify-content:flex-end">
    <button class="btn ghost" id="tmCancel">${esc(t("close"))}</button>
    <button class="btn" id="tmSave">${esc(t("save"))}</button>
  </div>`, () => {
    $("#tmCancel").onclick = () => closeModal();
    $("#tmSave").onclick = async () => {
      const body = {
        name: $("#tmName").value.trim(), email: $("#tmEmail").value.trim(),
        staff_role: $("#tmRole").value, is_active: $("#tmActive").checked,
        password: $("#tmPass").value,
      };
      if (e) body.id = e.id;
      try {
        await api("/admin/employee_save", { method: "POST", body: JSON.stringify(body) });
        toast(t("saved")); closeModal(); viewTeam();
      } catch (err) { $("#tmErr").textContent = err.message; }
    };
  });
}

/* =================== DISPATCH (per-dealer shipment worklist) =================== */
const DSP_F = { status: "", q: "", page: 1 };
const SHIP_OPTS = [["awaiting", "pending"], ["packed", "packed"], ["dispatched", "shipped"], ["in_transit", "in_transit"], ["delivered", "delivered"]];
async function viewDispatch() {
  const qs = new URLSearchParams();
  if (DSP_F.status) qs.set("status", DSP_F.status);
  if (DSP_F.q) qs.set("q", DSP_F.q);
  qs.set("page", DSP_F.page); qs.set("per_page", 25);
  const { shipments, counts, page, pages, total } = await api("/admin/shipments?" + qs.toString());
  const stPill = s => `<span class="pill ${s === "delivered" ? "delivered" : s === "dispatched" || s === "in_transit" ? "shipped" : s === "cancelled" || s === "returned" ? "cancelled" : "pending"}">${esc(s)}</span>`;
  $("#main").innerHTML = `
  <div class="kpis">
    <div class="card kpi"><div class="k">${esc(t("dsp_awaiting"))}</div><div class="v ${counts.awaiting + counts.packed ? "bad" : "ok"}">${(counts.awaiting || 0) + (counts.packed || 0)}</div></div>
    <div class="card kpi"><div class="k">${esc(t("dsp_transit"))}</div><div class="v acc">${(counts.dispatched || 0) + (counts.in_transit || 0)}</div></div>
    <div class="card kpi"><div class="k">${esc(t("dsp_done"))}</div><div class="v ok">${counts.delivered || 0}</div></div>
    <div class="card kpi"><div class="k">${esc(t("all"))}</div><div class="v">${total}</div></div>
  </div>
  <div class="card panel">
    <div class="toolbar">
      <input id="dq" placeholder="${esc(t("search_ph"))} — ${esc(t("dsp_awb"))} / ${esc(t("order"))}" value="${esc(DSP_F.q)}" style="flex:1;min-width:200px">
      <select id="dst" style="width:auto">
        <option value="">${esc(t("all"))}</option>
        ${["awaiting", "packed", "dispatched", "in_transit", "delivered"].map(s => `<option value="${s}" ${DSP_F.status === s ? "selected" : ""}>${esc(s)}</option>`).join("")}
      </select>
      <button class="btn" id="dGo">${esc(t("apply"))}</button>
    </div>
    <div class="tbl-wrap"><table><thead><tr>
      <th>${esc(t("dsp_order"))}</th><th>${esc(t("dsp_dealer"))}</th><th>${esc(t("dsp_items"))}</th>
      <th>${esc(t("customer"))}</th><th>${esc(t("payment"))}</th><th>${esc(t("dsp_shipstat"))}</th>
      <th>${esc(t("dsp_courier"))} / ${esc(t("dsp_awb"))}</th><th></th>
    </tr></thead><tbody>
    ${shipments.map(sh => `<tr>
      <td class="mono"><b>${esc(sh.order_no)}</b><br><span class="hint">${dShort(sh.dispatched_at || "")}</span></td>
      <td>${esc(sh.seller_name || sh.seller)}</td>
      <td class="hint" style="max-width:190px">${sh.items.map(i => `${esc(i.part_name)} ×${i.qty}`).join("<br>")}</td>
      <td>${esc(sh.customer || "—")}<br><span class="hint">${esc(sh.phone || "")}</span></td>
      <td><span class="pill ${sh.payment_status}">${esc(sh.payment_status)}</span></td>
      <td>${stPill(sh.status)}</td>
      <td class="mono">${sh.courier ? esc(sh.courier) : "—"}<br><span class="hint">${sh.tracking_no ? esc(sh.tracking_no) : "—"}</span></td>
      <td><button class="btn ghost sm" data-trk="${sh.order_id}|${esc(sh.seller)}">${esc(t("dsp_enter"))}</button></td>
    </tr>`).join("") || `<tr><td colspan="8" class="hint">${esc(t("no_data"))}</td></tr>`}
    </tbody></table></div>
    ${pagerHtml(page, pages)}
  </div>`;
  $("#dGo").onclick = () => { DSP_F.q = $("#dq").value.trim(); DSP_F.status = $("#dst").value; DSP_F.page = 1; viewDispatch(); };
  $("#dq").addEventListener("keydown", e => { if (e.key === "Enter") $("#dGo").click(); });
  if ($("#pgPrev")) $("#pgPrev").onclick = () => { DSP_F.page--; viewDispatch(); };
  if ($("#pgNext")) $("#pgNext").onclick = () => { DSP_F.page++; viewDispatch(); };
  $$("[data-trk]").forEach(b => b.addEventListener("click", () => {
    const [oid, sid] = b.dataset.trk.split("|");
    const sh = shipments.find(x => x.order_id === +oid && x.seller === sid);
    if (sh) trackingModal(sh);
  }));
}

function trackingModal(sh) {
  modal(`
  <h3>${esc(t("dsp_enter"))} — ${esc(sh.order_no)} · ${esc(sh.seller_name || sh.seller)}</h3>
  <div class="mh">${sh.items.map(i => `${esc(i.part_name)} ×${i.qty}`).join(" · ")} — ${inr(sh.amount)}</div>
  <div class="grid2">
    <label><span>${esc(t("dsp_courier"))}</span><input id="tkCour" value="${esc(sh.courier || "")}" placeholder="Delhivery / BlueDart / DTDC"></label>
    <label><span>${esc(t("dsp_awb"))}</span><input id="tkAwb" value="${esc(sh.tracking_no || "")}" placeholder="DL123456789"></label>
  </div>
  <label><span>${esc(t("dsp_shipstat"))}</span>
    <select id="tkSt">${SHIP_OPTS.map(([v]) => `<option value="${v}" ${sh.status === v ? "selected" : ""}>${esc(v)}</option>`).join("")}</select>
  </label>
  <label><span>${esc(t("save_note"))}</span><input id="tkNote" placeholder="${esc(t("note_ph"))}"></label>
  <div class="err" id="tkErr"></div>
  <div style="display:flex;gap:8px;justify-content:flex-end">
    <button class="btn ghost" id="tkCancel">${esc(t("close"))}</button>
    <button class="btn" id="tkSave">${esc(t("save"))}</button>
  </div>`, () => {
    $("#tkCancel").onclick = () => closeModal();
    $("#tkSave").onclick = async () => {
      try {
        await api("/admin/shipment_save", { method: "POST", body: JSON.stringify({
          order_id: sh.order_id, seller_id: sh.seller,
          courier: $("#tkCour").value.trim(), tracking_no: $("#tkAwb").value.trim(),
          status: $("#tkSt").value, note: $("#tkNote").value.trim() }) });
        toast(t("updated")); closeModal(); viewDispatch();
      } catch (e) { $("#tkErr").textContent = e.message; }
    };
  });
}

/* =================== ORDER MODAL v6 — per-dealer shipments + gated actions =================== */
const _openOrderModalPrev6 = openOrderModal;
openOrderModal = async function (orderNo) {   /* eslint-disable-line */
  const j = await api("/admin/orders?q=" + encodeURIComponent(orderNo)).catch(() => null);
  const o = j && j.orders && j.orders[0];
  if (!o) { toast(t("no_data"), "warn"); return; }
  if (!o.shipments || !o.shipments.length) return _openOrderModalPrev6(orderNo);

  const paySel = ps => PAY_STATUSES.map(x => `<option value="${x}" ${ps === x ? "selected" : ""}>${esc(payT(x))}</option>`).join("");
  const canTrack = can("dispatch.tracking");
  const canPay = can("finance.paystatus");
  const canRefund = can("finance.refund");
  const shipStPill = s => `<span class="pill ${s === "delivered" ? "delivered" : s === "dispatched" || s === "in_transit" ? "shipped" : s === "cancelled" || s === "returned" ? "cancelled" : "pending"}">${esc(s)}</span>`;

  modal(`
  <h3>${esc(t("order_detail"))} <span class="mono">${esc(o.id)}</span></h3>
  <div class="mh">${esc(o.date)} ·
    <span class="pill ${esc(o.payment_status)}">${esc(payT(o.payment_status))}</span>
    <span class="pill ${o.pay === "razorpay" ? "rzp" : "cod"}">${esc(pmT(o.pay))}</span>
    <span class="pill ${esc(o.status_label)}">${esc(stT(o.status_label))}</span>
  </div>
  <div class="sec-t">${esc(t("ord_ship_block"))} · ${o.shipments.length}</div>
  ${o.shipments.map((sh, i) => `
  <div class="grp-h" style="margin-top:8px">${esc(t("inv_sold_by"))}: ${esc(sh.seller_name || sh.seller)} ${shipStPill(sh.status)} ${sh.pay_status === "refunded" || sh.pay_status === "part_refunded" ? `<span class="pill refunded">${sh.pay_status === "part_refunded" ? "PART-REFUNDED" : "REFUNDED"}</span>` : ""}</div>
  <ul style="list-style:none;font-size:12.5px">
    ${sh.items.map(it => { const rq = it.ret | 0, ro = it.ret_open | 0;
      const tag = rq >= it.q ? ` <span class="pill refunded">×${it.q} RETURNED</span>` : rq > 0 ? ` <span class="pill refunded">×${rq} RETURNED</span>` : ro > 0 ? ` <span class="pill pending">×${ro} RETURN PENDING</span>` : "";
      return `<li style="display:flex;gap:8px;padding:4px 0;border-bottom:1px dashed var(--line)">
      <b style="flex:1">${esc(it.name)}${tag}</b><span class="hint">${esc(it.cond)}</span>
      <span class="mono">× ${it.q}</span><span style="min-width:74px;text-align:right"><b>${inr(it.price * it.q)}</b></span></li>`; }).join("")}
  </ul>
  <div class="grid2" style="align-items:end">
    <div>
      <label><span>${esc(t("dsp_courier"))} + ${esc(t("dsp_awb"))}</span>
        <div style="display:flex;gap:6px">
          <input id="omCour${i}" value="${esc(sh.courier || "")}" placeholder="Delhivery" style="flex:1" ${canTrack ? "" : "disabled"}>
          <input id="omAwb${i}" value="${esc(sh.tracking_no || "")}" placeholder="DL123456789" style="flex:1" ${canTrack ? "" : "disabled"}>
        </div>
      </label>
    </div>
    <div>
      <label><span>${esc(t("dsp_shipstat"))}</span>
        <div style="display:flex;gap:6px">
          <select id="omSt${i}" ${canTrack ? "" : "disabled"}>
            ${SHIP_OPTS.map(([v]) => `<option value="${v}" ${sh.status === v ? "selected" : ""}>${esc(v)}</option>`).join("")}
          </select>
          <button class="btn sm" id="omShipSave${i}" style="flex:0 0 auto" ${canTrack ? "" : "disabled title=\"" + esc(t("ord_need_perm")) + "\""}>${esc(t("save"))}</button>
        </div>
      </label>
    </div>
  </div>`).join("")}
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
    </div>
    <div>
      <div class="sec-t">${esc(t("timeline"))}</div>
      <div style="max-height:160px;overflow-y:auto">
        ${(o.events || []).map(ev => `<div class="ev"><b>${esc(stT(ev.status) || ev.status)}</b> — ${esc(ev.note || "")}<br><span class="hint">${esc(dFull(ev.at))}</span></div>`).join("") || `<div class="hint">—</div>`}
      </div>
    </div>
  </div>
  <div class="sec-t">${esc(t("actions"))}</div>
  <div class="grid2">
    <label><span>${esc(t("status"))} ${canTrack ? "" : `<em class="hint">· ${esc(t("ord_need_perm"))}</em>`}</span>
      <div style="display:flex;gap:8px">
        <select id="omSt" ${canTrack ? "" : "disabled"}>${STATUSES.map(x => `<option value="${x}" ${o.status_label === x ? "selected" : ""}>${esc(stT(x))}</option>`).join("")}</select>
        <button class="btn" id="omStSave" style="flex:0 0 auto" ${canTrack ? "" : "disabled"}>${esc(t("update"))}</button>
      </div>
    </label>
    <label><span>${esc(t("pay_status"))} ${canPay ? "" : `<em class="hint">· ${esc(t("ord_need_perm"))}</em>`}</span>
      <div style="display:flex;gap:8px">
        <select id="omPay" ${canPay ? "" : "disabled"}>${paySel(o.payment_status)}</select>
        <button class="btn" id="omPaySave" style="flex:0 0 auto" ${canPay ? "" : "disabled"}>${esc(t("update"))}</button>
      </div>
    </label>
  </div>
  <label><span>${esc(t("save_note"))}</span>
    <div style="display:flex;gap:8px">
      <input id="omNote" placeholder="${esc(t("note_ph"))}" style="flex:1">
      <button class="btn" id="omNoteSave" style="flex:0 0 auto">${esc(t("save"))}</button>
    </div>
  </label>
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <button class="btn ghost" id="omInv">${esc(t("print_invoice"))}</button>
    ${o.status_label !== "cancelled" && o.status_label !== "delivered" && (canRefund || canTrack) ? `<button class="btn bad" id="omCancel">${esc(t("cancel_order"))}</button>` : ""}
  </div>
  <div class="err" id="omErr"></div>`, () => {
    const put = async body => {
      try {
        await api("/admin/orders/" + o.oid, { method: "PUT", body: JSON.stringify(body) });
        toast(t("updated")); closeModal(); viewOrders();
      } catch (e) { $("#omErr").textContent = e.message; }
    };
    const shipPut = async (i, sh) => {
      try {
        await api("/admin/shipment_save", { method: "POST", body: JSON.stringify({
          order_id: o.oid, seller_id: sh.seller,
          courier: $("#omCour" + i).value.trim(), tracking_no: $("#omAwb" + i).value.trim(),
          status: $("#omSt" + i).value }) });
        toast(t("updated")); closeModal(); viewOrders();
      } catch (e) { $("#omErr").textContent = e.message; }
    };
    o.shipments.forEach((sh, i) => {
      const btn = $("#omShipSave" + i);
      if (btn) btn.onclick = () => shipPut(i, sh);
    });
    const stBtn = $("#omStSave");
    if (stBtn) stBtn.onclick = () => {
      if ($("#omSt").value === "cancelled" && o.status_label !== "cancelled") return cancelFlow(o, put);
      put({ order_status: $("#omSt").value, note: $("#omNote").value.trim() || undefined });
    };
    const payBtn = $("#omPaySave");
    if (payBtn) payBtn.onclick = () => put({ payment_status: $("#omPay").value });
    $("#omNoteSave").onclick = () => put({ note: $("#omNote").value.trim() });
    $("#omInv").onclick = () => printInvoice(o);
    const cn = $("#omCancel");
    if (cn) cn.onclick = () => cancelFlow(o, put);
  }, true);
};

/* =================== PRODUCTS v6 — submissions tab + listing pause =================== */
const _viewProductsPrev6 = viewProducts;
viewProducts = async function () {   /* eslint-disable-line */
  if (!can("submissions.review")) return _viewProductsPrev6();
  const cats = await catsCache();
  const qs = new URLSearchParams();
  if (PRD_F.q) qs.set("q", PRD_F.q);
  if (PRD_F.cat) qs.set("cat", PRD_F.cat);
  if (PRD_F.active) qs.set("active", PRD_F.active);
  qs.set("per_page", PRD_F.per); qs.set("page", PRD_F.page);
  const subJ = await api("/admin/submissions?status=" + (PRD_F.subTab || "pending"));
  const { products, total, page, pages } = await api("/admin/products?" + qs.toString());

  $("#main").innerHTML = `
  ${tabsHtml("prdTabs", [
    { id: "list", label: t("nav_products"), cnt: null },
    { id: "pending", label: t("cat_submissions"), cnt: subJ.pending },
    { id: "approved", label: "✓", cnt: null },
    { id: "rejected", label: t("ret_rejected"), cnt: null },
  ], PRD_F.subTab || "list")}
  ${(PRD_F.subTab || "list") === "list" ? `
  <div class="card panel">
    <div class="toolbar">
      <input id="pq" placeholder="${esc(t("search_ph"))}" value="${esc(PRD_F.q)}" style="flex:1;min-width:170px">
      <select id="pcat"><option value="">${esc(t("all"))} · ${esc(t("category"))}</option>
        ${cats.map(c => `<option value="${esc(c)}" ${PRD_F.cat === c ? "selected" : ""}>${esc(c)}</option>`).join("")}</select>
      <select id="pact"><option value="">${esc(t("all"))} · ${esc(t("status"))}</option>
        <option value="1" ${PRD_F.active === "1" ? "selected" : ""}>ON</option>
        <option value="0" ${PRD_F.active === "0" ? "selected" : ""}>OFF</option></select>
      <button class="btn" id="pGo">${esc(t("apply"))}</button>
      <div class="sp"></div>
      <button class="btn" id="pNew">+ ${esc(t("new_product"))}</button>
    </div>
    <div class="tbl-wrap"><table><thead><tr>
      <th>${esc(t("part"))}</th><th>${esc(t("category"))}</th><th>${esc(t("f_price"))}</th><th>${esc(t("stock"))}</th>
      <th>${esc(t("sellers_t"))}</th><th>${esc(t("status"))}</th><th></th>
    </tr></thead><tbody>
    ${products.map(p => `<tr>
      <td class="pd-cell"><img class="thumb" src="../img/${esc(p.img)}.jpg" alt=""><div><b>${esc(p.name)}</b><br><span class="mono hint">${esc(p.id)} · ${esc(p.oem || "")}</span></div></td>
      <td>${esc(p.cat)}</td>
      <td>${inr(p.from_price || p.price)}</td>
      <td>${p.stock_total}</td>
      <td>${p.offers_count}</td>
      <td>${p.is_active ? `<span class="pill on">ON</span>` : `<span class="pill off">OFF</span>`}</td>
      <td>
        <button class="btn ghost sm" data-ped="${esc(p.id)}">${esc(t("edit"))}</button>
        <button class="btn ghost sm" data-offers="${esc(p.id)}">${esc(t("sellers_t"))}</button>
      </td>
    </tr>`).join("") || `<tr><td colspan="7" class="hint">${esc(t("no_data"))}</td></tr>`}
    </tbody></table></div>
    ${pagerHtml(page, pages)}
  </div>` : submissionsTableHtml(subJ.submissions)}
  `;
  wireTabs("#prdTabs", id => { PRD_F.subTab = id; PRD_F.page = 1; viewProducts(); });
  if ((PRD_F.subTab || "list") === "list") {
    $("#pGo").onclick = () => { PRD_F.q = $("#pq").value.trim(); PRD_F.cat = $("#pcat").value; PRD_F.active = $("#pact").value; PRD_F.page = 1; viewProducts(); };
    $("#pNew").onclick = () => productModal(null);
    if ($("#pgPrev")) $("#pgPrev").onclick = () => { PRD_F.page--; viewProducts(); };
    if ($("#pgNext")) $("#pgNext").onclick = () => { PRD_F.page++; viewProducts(); };
    $$("[data-ped]").forEach(b => b.addEventListener("click", () => productModal(products.find(p => p.id === b.dataset.ped))));
    $$("[data-offers]").forEach(b => b.addEventListener("click", () => offersModal(b.dataset.offers)));
  } else {
    wireSubmissions(subJ.submissions);
  }
};

function submissionsTableHtml(subs) {
  return `
  <div class="card panel">
    <div class="hint" style="margin-bottom:12px">${esc(t("cat_submissions"))} — ${subs.length}</div>
    <div class="tbl-wrap"><table><thead><tr>
      <th>${esc(t("part"))}</th><th>${esc(t("sellers_t"))}</th><th>OEM</th>
      <th>${esc(t("cond"))}</th><th>${esc(t("f_price"))}</th><th>${esc(t("stock"))}</th>
      <th>${esc(t("cat_fits"))}</th><th>${esc(t("status"))}</th><th></th>
    </tr></thead><tbody>
    ${subs.map(s => `<tr>
      <td><b>${esc(s.payload.name || "—")}</b><br><span class="hint">${esc(s.payload.brand || "")} · ${esc(s.payload.cat || "")}</span></td>
      <td>${esc(s.seller_name || s.seller_id)}</td>
      <td class="mono">${esc(s.payload.oem || "—")}</td>
      <td>${esc(s.payload.cond || "")}</td>
      <td><b>${inr(s.payload.price)}</b></td>
      <td>${s.payload.stock}</td>
      <td class="hint">${(s.payload.fits || []).length ? (s.payload.fits || []).map(f => esc(f.split("|")[1])).join(", ") : "Universal"}</td>
      <td>${s.status === "pending" ? `<span class="pill pending">pending</span>` : s.status === "approved" ? `<span class="pill delivered">${esc(s.status)}</span>` : `<span class="pill cancelled">${esc(s.status)}</span>`}
        ${s.reason ? `<br><span class="hint" style="max-width:220px;display:inline-block">${esc(s.reason)}</span>` : ""}</td>
      <td>${s.status === "pending" ? `
        <button class="btn ok sm" data-sub-ok="${s.id}">✓ ${esc(t("cat_approve"))}</button>
        <button class="btn bad sm" data-sub-no="${s.id}">✕ ${esc(t("ret_reject"))}</button>` : `<span class="mono hint">${s.part_id || ""}</span>`}</td>
    </tr>`).join("") || `<tr><td colspan="9" class="hint">${esc(t("no_data"))}</td></tr>`}
    </tbody></table></div>
  </div>`;
}
function wireSubmissions(subs) {
  $$("[data-sub-ok]").forEach(b => b.addEventListener("click", async () => {
    try {
      const j = await api("/admin/submission_action", { method: "POST", body: JSON.stringify({ id: +b.dataset.subOk, action: "approve" }) });
      toast(t("cat_sub_approved") + " — " + j.part_id); viewProducts();
    } catch (e) { terr(e); }
  }));
  $$("[data-sub-no]").forEach(b => b.addEventListener("click", () => {
    const s = subs.find(x => x.id === +b.dataset.subNo);
    modal(`
    <h3>${esc(t("ret_reject"))} — ${esc(s.payload.name || "")}</h3>
    <label><span>${esc(t("cat_pause_reason"))}</span><textarea id="sjReason" rows="3" placeholder="OEM number not found…"></textarea></label>
    <div class="err" id="sjErr"></div>
    <div style="display:flex;gap:8px;justify-content:flex-end">
      <button class="btn ghost" id="sjCancel">${esc(t("close"))}</button>
      <button class="btn bad" id="sjGo">${esc(t("ret_reject"))}</button>
    </div>`, () => {
      $("#sjCancel").onclick = () => closeModal();
      $("#sjGo").onclick = async () => {
        try {
          await api("/admin/submission_action", { method: "POST", body: JSON.stringify({ id: s.id, action: "reject", reason: $("#sjReason").value.trim() }) });
          toast(t("updated")); closeModal(); viewProducts();
        } catch (e) { $("#sjErr").textContent = e.message; }
      };
    });
  }));
}

/* offers modal gains Pause/Restore for the catalogue team */
const _offersModalPrev6 = offersModal;
offersModal = async function (pid) {   /* eslint-disable-line */
  const j = await api("/admin/offers?part_id=" + encodeURIComponent(pid)).catch(() => null);
  if (!j || !j.offers) return _offersModalPrev6(pid);
  const p = await api("/admin/products?q=" + encodeURIComponent(pid)).then(r => r.products[0]).catch(() => null);
  $("#modalRoot2").innerHTML = "";
  modal(`
  <h3>${esc(t("sellers_t"))} — ${esc(p ? p.name : pid)}</h3>
  <div class="mh mono">${esc(pid)}</div>
  <div class="tbl-wrap"><table><thead><tr>
    <th>${esc(t("sellers_t"))}</th><th>${esc(t("cond"))}</th><th>${esc(t("f_price"))}</th>
    <th>${esc(t("stock"))}</th><th>${esc(t("views"))}</th><th>${esc(t("status"))}</th><th></th>
  </tr></thead><tbody>
  ${j.offers.map(o => `<tr>
    <td>${esc(o.seller_name || o.seller_id)}</td>
    <td>${esc(o.cond)}</td>
    <td><b>${inr(o.price)}</b></td>
    <td>${o.stock}</td>
    <td>${o.views}</td>
    <td>${o.paused ? `<span class="pill cancelled">PAUSED</span>${o.pause_reason ? `<br><span class="hint">${esc(o.pause_reason)}</span>` : ""}` : o.flagged ? `<span class="pill warnp">FLAGGED</span>` : `<span class="pill on">LIVE</span>`}</td>
    <td>${can("catalogue.edit") ? (o.paused
      ? `<button class="btn ok sm" data-resume="${o.id}">↺ ${esc(t("cat_restore"))}</button>`
      : `<button class="btn bad sm" data-pause="${o.id}">⏸ ${esc(t("cat_pause"))}</button>`) : ""}</td>
  </tr>`).join("")}
  </tbody></table></div>
  <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:12px"><button class="btn ghost" id="ofClose">${esc(t("close"))}</button></div>`, () => {
    $("#ofClose").onclick = () => closeModal();
    $$("[data-pause]").forEach(b => b.addEventListener("click", () => {
      const o = j.offers.find(x => x.id === +b.dataset.pause);
      modal(`
      <h3>${esc(t("cat_pause"))} — ${esc(o.seller_name || "")} ${esc(o.cond)}</h3>
      <label><span>${esc(t("cat_pause_reason"))}</span><textarea id="pzReason" rows="3" placeholder="Images do not match the part number…"></textarea></label>
      <div class="err" id="pzErr"></div>
      <div style="display:flex;gap:8px;justify-content:flex-end">
        <button class="btn ghost" id="pzCancel">${esc(t("close"))}</button>
        <button class="btn bad" id="pzGo">${esc(t("cat_pause"))}</button>
      </div>`, () => {
        $("#pzCancel").onclick = () => { closeModal(); offersModal(pid); };
        $("#pzGo").onclick = async () => {
          try {
            await api("/admin/offer_pause", { method: "POST", body: JSON.stringify({ offer_id: o.id, paused: 1, reason: $("#pzReason").value.trim() }) });
            toast(t("updated")); closeModal(); offersModal(pid);
          } catch (e) { $("#pzErr").textContent = e.message; }
        };
      }, false, "#modalRoot2");
    }));
    $$("[data-resume]").forEach(b => b.addEventListener("click", async () => {
      try {
        await api("/admin/offer_pause", { method: "POST", body: JSON.stringify({ offer_id: +b.dataset.resume, paused: 0 }) });
        toast(t("updated")); offersModal(pid);
      } catch (e) { terr(e); }
    }));
  }, true);
};

/* =================== RETURNS v6 — case timeline + messages + finance-gated refund =================== */
const _arbitrateModalPrev6 = arbitrateModal;
arbitrateModal = async function (r) {   /* eslint-disable-line */
  let caseData = null;
  try { caseData = (await api("/admin/return_case/" + r.id)).case; } catch (e) { /* pre-v6 */ }
  const canSupport = can("returns.support");
  const canFinance = can("finance.refund");
  const acts = {
    requested: [["approve", "ok"], ["reject", "bad"]],
    approved: [["receive", "ok"], ["reject", "bad"]],
    received: [["refund", "ok"], ["close", "ghost"]],
    refund_initiated: [["refund", "ok"], ["close", "ghost"]],   /* v7: finance completes a dealer-requested refund */
  }[r.status] || [];
  const refundable = ["received", "refund_initiated"].includes(r.status);
  /* refund completes ONLY with finance permission */
  const filtered = acts.filter(([a]) => a !== "refund" || canFinance);
  modal(`
  <h3>${esc(t("ret_arbitrate"))} — ${esc(r.order_no || r.order_id)} ${retPill(r.status)}</h3>
  <div class="mh">${esc(r.part_name || "")} · ${esc(r.seller_name || r.seller_id)} · ${inr(r.amount)} · ${esc(r.customer_name || "")}</div>
  ${caseData ? `
  <div class="sec-t">${esc(t("ret_case_t"))}</div>
  <div style="max-height:200px;overflow-y:auto;margin-bottom:12px">
    ${(caseData.events || []).map(e => `<div class="ev${e.kind === "message" ? " warnp" : ""}">
      <b>${e.kind === "message" ? "💬" : "•"} ${esc(e.actor || e.who)}</b> — ${esc(e.body)}<br><span class="hint">${esc(dFull(e.at))}</span></div>`).join("")}
  </div>` : ""}
  <div class="ev"><b>${esc(t("ret_reason"))}</b> — ${esc(r.reason || "")}</div>
  ${r.comment ? `<div class="ev"><b>${esc(t("mod_reason"))}</b> — ${esc(r.comment)}</div>` : ""}
  ${canSupport ? `
  <label><span>${esc(t("ret_msg"))}</span>
    <div style="display:flex;gap:8px">
      <input id="arMsg" placeholder="${esc(t("note_ph"))}" style="flex:1">
      <button class="btn ghost" id="arMsgSend" style="flex:0 0 auto">${esc(t("ret_send"))}</button>
    </div>
  </label>` : ""}
  <label><span>${esc(t("ret_note"))}</span><input id="arNote" placeholder="${esc(t("ret_note_ph"))}"></label>
  ${refundable && canFinance ? `<label><span>${esc(t("ret_refund_amt"))}</span><input id="arRefund" type="number" min="0" step="0.01" value="${r.refund != null ? r.refund : r.amount}"></label>` : ""}
  ${refundable && canFinance ? `<label><span>${esc(t("ret_refund_ref"))}</span><input id="arRef" placeholder="pay_XXXXXX / UTR" style="font-family:var(--mono)"></label>` : ""}
  ${refundable && !canFinance ? `<div class="hint" style="margin:6px 0">🔒 ${esc(t("ret_need_finance"))}</div>` : ""}
  <div class="err" id="arErr"></div>
  <div style="display:flex;gap:8px;justify-content:flex-end;flex-wrap:wrap">
    <button class="btn ghost" id="arClose">${esc(t("close"))}</button>
    ${filtered.map(([a, cls]) => `<button class="btn ${cls === "ghost" ? "ghost" : cls} sm" data-act="${a}">${esc(t("ret_" + a))}</button>`).join("")}
  </div>`, () => {
    $("#arClose").onclick = () => closeModal();
    const msgBtn = $("#arMsgSend");
    if (msgBtn) msgBtn.onclick = async () => {
      const body = $("#arMsg").value.trim();
      if (!body) return;
      try {
        await api("/admin/return_message", { method: "POST", body: JSON.stringify({ id: r.id, body }) });
        toast(t("ret_send")); closeModal(); viewReturns();
      } catch (e) { $("#arErr").textContent = e.message; }
    };
    $$("[data-act]").forEach(b => b.addEventListener("click", async () => {
      const body = { id: r.id, action: b.dataset.act, note: $("#arNote").value.trim() };
      if (b.dataset.act === "refund") {
        if ($("#arRefund")) body.refund = +$("#arRefund").value || r.amount;
        body.refund_ref = $("#arRef") ? $("#arRef").value.trim() : "";   /* v7: finance payment reference */
        if (!body.refund_ref) { $("#arErr").textContent = t("ret_refund_ref_req"); return; }
      }
      try {
        await api("/admin/return_action", { method: "POST", body: JSON.stringify(body) });
        toast(t("updated")); closeModal(); viewReturns();
      } catch (e) { $("#arErr").textContent = e.message; }
    }));
  });
};
