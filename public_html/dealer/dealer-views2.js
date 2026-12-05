/* Fixit Drive Dealer v4 — views 2: payouts (settle/TCS/bank), promotions, reviews, Q&A, store (+business, vacation). */
"use strict";

/* =================== PAYOUTS =================== */
let PO_TAB = "settle";
let TCS_MONTH = new Date().toISOString().slice(0, 7);

async function viewPayouts() {
  const { rows, summary, commission_pct, gateway_pct } = await api("/dealer/payouts");
  const sm = summary || {};
  const [bizJ, tcsJ] = await Promise.all([
    apiSoft("/dealer/business"),
    apiSoft("/dealer/tcs?month=" + TCS_MONTH),
  ]);
  const biz = (bizJ && bizJ.business) || {};
  const tcs = (tcsJ && tcsJ.rows) ? tcsJ : null;
  const tcsSum = (tcs && tcs.summary) || { gross: 0, net: 0, tcs: 0, orders: 0 };

  $("#main").innerHTML = `
  <div class="kpis">
    <div class="card kpi"><div class="k">${esc(t("po_next"))}</div><div class="v acc">${inrK(sm.next || 0)}</div></div>
    <div class="card kpi"><div class="k">${esc(t("po_transit"))}</div><div class="v">${inrK(sm.in_transit || 0)}</div></div>
    <div class="card kpi"><div class="k">${esc(t("po_paid"))}</div><div class="v ok">${inrK(sm.paid || 0)}</div></div>
    <div class="card kpi"><div class="k">${esc(t("po_comm"))}</div><div class="v">${commission_pct}%</div></div>
    <div class="card kpi"><div class="k">${esc(t("po_tcs_total"))} · ${TCS_MONTH}</div><div class="v bad">${inrK(tcsSum.tcs || 0)}</div></div>
  </div>

  <div class="tabs">
    <button class="${PO_TAB === "settle" ? "on" : ""}" data-pt="settle">${esc(t("po_tabs_settle"))}</button>
    <button class="${PO_TAB === "tcs" ? "on" : ""}" data-pt="tcs">${esc(t("po_tabs_tcs"))}</button>
    <button class="${PO_TAB === "bank" ? "on" : ""}" data-pt="bank">${esc(t("po_tabs_bank"))}</button>
  </div>

  <div class="tabpane ${PO_TAB === "settle" ? "on" : ""}" id="ptSettle">
    <div class="card panel">
      <h2>${esc(t("payouts_t"))}<span class="lnk"><button class="btn ghost sm" id="poCsv">${esc(t("export_csv"))}</button></span></h2>
      <div class="tbl-wrap"><table><thead><tr>
        <th>#</th><th>${esc(t("order"))}</th><th>${esc(t("po_gross"))}</th><th>${esc(t("po_comm"))}</th>
        <th>${esc(t("po_gw"))}</th><th>${esc(t("po_net"))}</th><th>${esc(t("po_date"))}</th><th>${esc(t("po_status"))}</th><th></th>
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
        <td><button class="btn ghost sm" data-inv="${esc(r.payout_no.replace("S-", ""))}">🧾</button></td>
      </tr>`).join("") || `<tr><td colspan="9" class="hint">${esc(t("no_data"))}</td></tr>`}
      </tbody></table></div>
      <p class="hint" style="margin-top:10px">🔒 ${esc(t("po_note"))}${gateway_pct ? ` (${esc(t("po_gw"))}: ${gateway_pct}%)` : ""}</p>
    </div>
  </div>

  <div class="tabpane ${PO_TAB === "tcs" ? "on" : ""}" id="ptTcs">
    <div class="card panel">
      <h2>${esc(t("po_tabs_tcs"))} — u/s 52
        <span class="lnk"><input type="month" id="tcsMonth" value="${TCS_MONTH}" style="width:auto"></span></h2>
      ${tcs && tcs.gstin ? `<p class="hint" style="margin-bottom:10px">GSTIN <b class="mono">${esc(tcs.gstin)}</b> · ${esc(t("po_comm"))} ${tcs.commission_pct}%</p>` : ""}
      <div class="tbl-wrap"><table><thead><tr>
        <th>${esc(t("order"))}</th><th>${esc(t("inv_date"))}</th><th>${esc(t("po_gross"))}</th>
        <th>${esc(t("po_tcs_net"))}</th><th>${esc(t("po_tcs_supply"))}</th><th>${esc(t("po_tcs_tcs"))}</th>
      </tr></thead><tbody>
      ${(tcs ? tcs.rows : []).map(r => `<tr>
        <td class="mono"><b>${esc(r.order_no)}</b></td>
        <td class="hint">${dShort(r.date)}</td>
        <td>${inr(r.gross)}</td>
        <td>${inr(r.net)}</td>
        <td><span class="pill ${r.supply === "inter" ? "rzp" : "cod"}">${esc(t(r.supply === "inter" ? "po_tcs_inter" : "po_tcs_intra"))}</span></td>
        <td><b style="color:var(--bad)">${inr(r.tcs)}</b></td>
      </tr>`).join("") || `<tr><td colspan="6" class="hint">${esc(t("no_data"))}</td></tr>`}
      </tbody></table></div>
      <div class="kpis" style="margin-top:14px">
        <div class="card kpi"><div class="k">${esc(t("po_gross"))}</div><div class="v">${inrK(tcsSum.gross || 0)}</div></div>
        <div class="card kpi"><div class="k">${esc(t("po_tcs_net"))}</div><div class="v blue">${inrK(tcsSum.net || 0)}</div></div>
        <div class="card kpi"><div class="k">${esc(t("po_tcs_total"))}</div><div class="v bad">${inrK(tcsSum.tcs || 0)}</div></div>
        <div class="card kpi"><div class="k">${esc(t("kpi_orders"))}</div><div class="v">${tcsSum.orders || 0}</div></div>
      </div>
      <p class="hint" style="margin-top:8px">📋 ${esc(t("po_tcs_note"))}</p>
    </div>
  </div>

  <div class="tabpane ${PO_TAB === "bank" ? "on" : ""}" id="ptBank">
    <div class="card panel">
      <h2>${esc(t("po_bank"))}</h2>
      <div class="grid2">
        <div><span class="hint">${esc(t("bank_name"))}</span><br><b style="font-size:15px">${esc(biz.bank_name || "—")}</b></div>
        <div><span class="hint">${esc(t("bank_acct"))}</span><br><b class="mono" style="font-size:15px">${esc(biz.bank_acct ? "•••• " + String(biz.bank_acct).slice(-4) : "—")}</b></div>
        <div><span class="hint">${esc(t("bank_ifsc"))}</span><br><b class="mono" style="font-size:15px">${esc(biz.bank_ifsc || "—")}</b></div>
        <div><span class="hint">${esc(t("upi"))}</span><br><b style="font-size:15px">${esc(biz.upi_id || "—")}</b></div>
      </div>
      <p class="hint" style="margin-top:14px">→ ${esc(t("po_bank_hint"))}</p>
      <button class="btn ghost" id="pbEdit">✎ ${esc(t("st_biz"))}</button>
    </div>
  </div>`;

  $$("[data-pt]").forEach(b => b.addEventListener("click", () => { PO_TAB = b.dataset.pt; viewPayouts(); }));
  $("#poCsv").addEventListener("click", dlSettlements);
  const tm = $("#tcsMonth");
  if (tm) tm.addEventListener("change", () => { TCS_MONTH = tm.value || TCS_MONTH; viewPayouts(); });
  $("#pbEdit").addEventListener("click", () => { location.hash = "#/store"; window._storeTab = "biz"; });
  $$("[data-inv]").forEach(b => b.addEventListener("click", () => printGSTInvoice(b.dataset.inv, "")));
}

/* =================== PROMOTIONS =================== */
async function viewPromos() {
  const { promos } = await api("/dealer/promos");
  $("#main").innerHTML = `
  <div class="card panel">
    <h2>${esc(t("pr_title"))}<span class="lnk"><button class="btn" id="prNew">＋ ${esc(t("pr_new"))}</button></span></h2>
    <p class="hint" style="margin:-6px 0 14px">${esc(t("pr_hint"))}</p>
    <div class="promo-grid">
      ${promos.map(p => `<div class="promo-card">
        <div style="display:flex;align-items:center;gap:8px;margin-bottom:6px">
          <span class="pill ${p.active ? "on" : "off"}">${p.active ? esc(t("pr_active")) : esc(t("pr_inactive"))}</span>
          <span class="hint" style="margin-left:auto">${p.kind === "pct" ? p.value + "%" : inr(p.value)}</span>
        </div>
        <div class="code">${esc(p.code)}</div>
        <div style="font-size:12.5px;color:var(--tx2);margin-top:6px">${p.kind === "pct" ? esc(t("pr_pct")) : esc(t("pr_flat"))}
          ${p.min_order ? ` · ${esc(t("pr_min"))} ≥ ${inr(p.min_order)}` : ""}${p.max_discount ? ` · ${esc(t("pr_cap"))} ${inr(p.max_discount)}` : ""}</div>
        <div class="use">${esc(t("pr_used_times", { n: p.used_count }))} ${p.max_uses ? "/ " + p.max_uses : "· " + esc(t("pr_unlimited"))}</div>
        ${p.ends_on ? `<div class="use">${esc(t("pr_until"))}: ${esc(p.ends_on)}</div>` : ""}
        <div style="display:flex;gap:6px;margin-top:10px">
          <button class="btn ghost sm" data-pedit="${p.id}">${esc(t("edit"))}</button>
          <button class="btn bad sm" data-pdel="${p.id}">${esc(t("delete"))}</button>
        </div>
      </div>`).join("") || `<div class="hint">${esc(t("no_data"))} — <a href="#" id="prNew2">${esc(t("pr_new"))}</a></div>`}
    </div>
  </div>`;

  const nw = $("#prNew") || $("#prNew2");
  nw.addEventListener("click", e => { if (e.target.id === "prNew2") e.preventDefault(); promoModal(null); });
  $$("[data-pedit]").forEach(b => b.addEventListener("click", () => promoModal(promos.find(p => p.id === +b.dataset.pedit))));
  $$("[data-pdel]").forEach(b => b.addEventListener("click", async () => {
    const p = promos.find(x => x.id === +b.dataset.pdel);
    if (!p) return;
    modal(`<h3>${esc(t("delete"))}</h3>
      <p style="margin:10px 0 16px;font-size:13.5px">${esc(t("pr_confirm_del"))} <b class="mono">${esc(p.code)}</b></p>
      <div style="display:flex;gap:8px;justify-content:flex-end">
        <button class="btn ghost" id="pdNo">${esc(t("close"))}</button>
        <button class="btn bad" id="pdYes">${esc(t("yes"))}, ${esc(t("delete"))}</button>
      </div>`, () => {
      $("#pdNo").onclick = () => closeModal();
      $("#pdYes").onclick = async () => {
        try { await api(`/dealer/promos/${p.id}`, { method: "DELETE" }); closeModal(); toast(t("deleted")); viewPromos(); }
        catch (e) { terr(e); }
      };
    });
  }));
}

function promoModal(p) {
  const isEdit = !!p;
  modal(`
    <h3>${esc(isEdit ? t("edit") : t("pr_new"))}</h3>
    <div class="mh">${esc(t("pr_scope"))}</div>
    <div class="grid2">
      <label><span>${esc(t("pr_code"))}</span><input id="pmCode" class="mono" maxlength="20" placeholder="PUNEGO5" value="${esc(isEdit ? p.code : "")}" style="text-transform:uppercase"></label>
      <label><span>${esc(t("pr_kind"))}</span>
        <select id="pmKind">
          <option value="pct" ${isEdit && p.kind === "pct" ? "selected" : ""}>${esc(t("pr_pct"))}</option>
          <option value="flat" ${isEdit && p.kind === "flat" ? "selected" : ""}>${esc(t("pr_flat"))}</option>
        </select></label>
    </div>
    <div class="grid3">
      <label><span>${esc(t("pr_value"))}</span><input id="pmVal" type="number" min="1" step="0.5" value="${isEdit ? p.value : ""}" placeholder="5"></label>
      <label><span>${esc(t("pr_min"))}</span><input id="pmMin" type="number" min="0" value="${isEdit ? p.min_order : 0}"></label>
      <label><span>${esc(t("pr_cap"))}</span><input id="pmCap" type="number" min="0" value="${isEdit && p.max_discount ? p.max_discount : ""}" placeholder="—"></label>
    </div>
    <div class="grid3">
      <label><span>${esc(t("pr_max_uses"))}</span><input id="pmUses" type="number" min="0" value="${isEdit && p.max_uses ? p.max_uses : ""}" placeholder="∞"></label>
      <label><span>${esc(t("placed_on"))}</span><input id="pmFrom" type="date" value="${isEdit && p.starts_on ? p.starts_on : ""}"></label>
      <label><span>${esc(t("pr_until"))}</span><input id="pmTo" type="date" value="${isEdit && p.ends_on ? p.ends_on : ""}"></label>
    </div>
    <label class="chk"><input type="checkbox" id="pmOn" ${!isEdit || p.active ? "checked" : ""}><span>${esc(t("pr_active"))}</span></label>
    <div class="err" id="pmErr"></div>
    <div style="display:flex;gap:8px;justify-content:flex-end">
      <button class="btn ghost" id="pmCancel">${esc(t("close"))}</button>
      <button class="btn" id="pmSave">${esc(t("pr_save"))}</button>
    </div>`, () => {
    $("#pmCancel").onclick = () => closeModal();
    $("#pmSave").onclick = async () => {
      const body = {
        code: $("#pmCode").value.trim(), kind: $("#pmKind").value, value: +$("#pmVal").value,
        min_order: +$("#pmMin").value || 0, max_discount: +$("#pmCap").value || null,
        max_uses: +$("#pmUses").value || null, active: $("#pmOn").checked,
        starts_on: $("#pmFrom").value || null, ends_on: $("#pmTo").value || null,
      };
      if (isEdit) body.id = p.id;
      try {
        await api("/dealer/promos", { method: "POST", body: JSON.stringify(body) });
        closeModal(); toast(isEdit ? t("updated") : t("saved")); viewPromos();
      } catch (e) { $("#pmErr").textContent = e.message; }
    };
  });
}

/* =================== REVIEWS =================== */
let RV_FILTER = "pending";
async function viewReviews() {
  const j = await api("/dealer/reviews" + (RV_FILTER === "pending" ? "?filter=pending" : ""));
  const rows = j.reviews || [];
  $("#main").innerHTML = `
  <div class="kpis">
    <div class="card kpi"><div class="k">${esc(t("rv_avg"))}</div><div class="v ok">${j.avg || "—"} ★</div></div>
    <div class="card kpi"><div class="k">${esc(t("rv_pending"))}</div><div class="v ${j.pending ? "bad" : ""}">${j.pending}</div></div>
    <div class="card kpi"><div class="k">${esc(t("rv_all"))}</div><div class="v">${rows.length}</div></div>
  </div>
  <div class="card panel">
    <h2>${esc(t("rv_title"))}
      <span class="lnk">
        <button class="btn ghost sm" id="rvP" style="${RV_FILTER === "pending" ? "border-color:var(--acc);color:var(--acc-d)" : ""}">${esc(t("rv_pending"))}</button>
        <button class="btn ghost sm" id="rvA" style="${RV_FILTER === "all" ? "border-color:var(--acc);color:var(--acc-d)" : ""}">${esc(t("rv_all"))}</button>
      </span>
    </h2>
    ${rows.map(r => reviewCard(r)).join("") || `<div class="hint">${esc(t("rv_no"))}</div>`}
  </div>`;
  $("#rvP").onclick = () => { RV_FILTER = "pending"; viewReviews(); };
  $("#rvA").onclick = () => { RV_FILTER = "all"; viewReviews(); };
  $$("[data-rreply]").forEach(b => b.addEventListener("click", () => {
    const box = $("#rb_" + b.dataset.rreply);
    if (box.style.display === "none") { box.style.display = "block"; box.querySelector("textarea").focus(); }
    else box.style.display = "none";
  }));
  $$("[data-rsend]").forEach(b => b.addEventListener("click", async () => {
    const id = +b.dataset.rsend;
    const ta = $("#rta_" + id);
    const reply = ta.value.trim();
    if (reply.length < 2) return;
    try {
      await api("/dealer/review_reply", { method: "POST", body: JSON.stringify({ id, reply }) });
      toast(t("rv_reply_ok") + " ✓");
      const s = await apiSoft("/dealer/stats"); if (s && s.stats) { TODO = s.stats; renderSidebar(); }
      viewReviews();
    } catch (e) { terr(e); }
  }));
}
function reviewCard(r) {
  return `<div class="revcard">
    <div class="rh">
      <div class="av">${esc(initials(r.author))}</div>
      <div style="flex:1;min-width:0">
        <b>${esc(r.author || t("customer"))}</b> ${starsHtml(r.rating)}
        <div class="meta">${esc(r.part_name || r.part_id)} · ${esc(r.order_no || "")} · ${dFull(r.at)}</div>
      </div>
      ${r.reply ? `<span class="pill on">✓ ${esc(t("rv_replied"))}</span>` : `<span class="pill pending">${esc(t("rv_pending"))}</span>`}
    </div>
    ${r.title ? `<b style="font-size:13.5px">${esc(r.title)}</b>` : ""}
    <div class="rbody">${esc(r.body || "")}</div>
    ${r.reply ? `<div class="reply"><b>${esc(t("rv_reply"))}:</b> ${esc(r.reply)}</div>` : ""}
    <div id="rb_${r.id}" style="display:none;margin-top:10px">
      <textarea id="rta_${r.id}" rows="2" placeholder="${esc(t("rv_reply_ph"))}"></textarea>
      <div style="display:flex;justify-content:flex-end;margin-top:8px">
        <button class="btn sm" data-rsend="${r.id}">${esc(t("rv_send"))}</button>
      </div>
    </div>
    ${!r.reply ? `<div style="margin-top:10px"><button class="btn ghost sm" data-rreply="${r.id}">↩ ${esc(t("rv_reply"))}</button></div>` : ""}
  </div>`;
}

/* =================== Q&A INBOX =================== */
let QA_FILTER = "pending";
async function viewQa() {
  const j = await api("/dealer/enquiries" + (QA_FILTER === "pending" ? "?filter=pending" : ""));
  const rows = j.enquiries || [];
  $("#main").innerHTML = `
  <div class="card panel">
    <h2>${esc(t("qa_title"))} · ${j.pending ? `<span class="pill pending">${j.pending} ${esc(t("qa_pending"))}</span>` : ""}
      <span class="lnk">
        <button class="btn ghost sm" id="qaP" style="${QA_FILTER === "pending" ? "border-color:var(--acc);color:var(--acc-d)" : ""}">${esc(t("qa_pending"))}</button>
        <button class="btn ghost sm" id="qaA" style="${QA_FILTER === "all" ? "border-color:var(--acc);color:var(--acc-d)" : ""}">${esc(t("qa_all"))}</button>
      </span>
    </h2>
    ${rows.map(q => qaCard(q)).join("") || `<div class="hint">${esc(t("qa_no"))}</div>`}
  </div>`;
  $("#qaP").onclick = () => { QA_FILTER = "pending"; viewQa(); };
  $("#qaA").onclick = () => { QA_FILTER = "all"; viewQa(); };
  $$("[data-qans]").forEach(b => b.addEventListener("click", async () => {
    const id = +b.dataset.qans;
    const ta = $("#qta_" + id);
    const answer = ta.value.trim();
    if (answer.length < 2) return;
    try {
      await api("/dealer/enquiry_answer", { method: "POST", body: JSON.stringify({ id, answer }) });
      toast(t("qa_answer_ok") + " ✓");
      const s = await apiSoft("/dealer/stats"); if (s && s.stats) { TODO = s.stats; renderSidebar(); }
      viewQa();
    } catch (e) { terr(e); }
  }));
}
function qaCard(q) {
  return `<div class="qacard">
    <div style="display:flex;gap:10px;align-items:flex-start">
      <div class="pd-cell" style="flex:1;min-width:0">
        <img class="thumb" src="${imgSrc(q.img || q.part_id)}" alt="">
        <div><b>${esc(q.part_name || q.part_id)}</b><span class="mono">${esc(q.part_id)}</span></div>
      </div>
      ${q.answer ? `<span class="pill on">✓ ${esc(t("qa_answered"))}</span>` : `<span class="pill pending">${esc(t("qa_pending"))}</span>`}
    </div>
    <div class="q" style="margin-top:10px">❓ ${esc(q.question)}</div>
    <div class="meta">${esc(q.author || t("customer"))} · ${dFull(q.at)}</div>
    ${q.answer ? `<div class="a"><b>${esc(t("qa_answer"))}:</b> ${esc(q.answer)}<div class="meta">${dFull(q.answered_at)}</div></div>` : `
    <div style="margin-top:10px">
      <textarea id="qta_${q.id}" rows="2" placeholder="${esc(t("qa_ans_ph"))}"></textarea>
      <div style="display:flex;justify-content:flex-end;margin-top:8px">
        <button class="btn sm" data-qans="${q.id}">${esc(t("qa_send"))}</button>
      </div>
    </div>`}
  </div>`;
}

/* =================== STORE =================== */
async function viewStore() {
  const tab = window._storeTab === "biz" ? "biz" : "shop";
  window._storeTab = null;
  const { dealer: d } = await api("/dealer/me");
  ME = d; renderSidebar(); renderTop();
  $("#main").innerHTML = `
  ${d.vacation ? `<div class="vac-card on">
    <span style="font-size:20px">🏖</span>
    <div style="flex:1"><b>${esc(t("st_vac_on"))}</b><div class="hint">${esc(t("st_vac_note"))}</div></div>
  </div>` : ""}
  <div class="tabs">
    <button class="${tab === "shop" ? "on" : ""}" data-st="shop">${esc(t("st_tabs_shop"))}</button>
    <button class="${tab === "biz" ? "on" : ""}" data-st="biz">${esc(t("st_tabs_biz"))}</button>
  </div>

  <div class="tabpane ${tab === "shop" ? "on" : ""}" id="stShop">
    <div style="display:grid;grid-template-columns:1fr 1.4fr;gap:16px;align-items:start" class="dash-cols">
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
        <p style="margin-top:14px"><a class="btn ghost sm" href="../#/shop/${esc(d.id)}" target="_blank" rel="noopener" id="shopLink">🛍 ${esc(t("st_shop_page"))}</a></p>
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
    </div>
    <div class="card panel">
      <h2>${esc(t("st_vacation"))}</h2>
      <div class="vac-card">
        <label class="switch"><input type="checkbox" id="vacSw" ${d.vacation ? "checked" : ""}><span class="sl"></span></label>
        <div style="flex:1">
          <b>${d.vacation ? esc(t("st_vac_on")) : esc(t("st_vac_off"))}</b>
          <div class="hint">${esc(t("st_vac_note"))}</div>
        </div>
      </div>
    </div>
  </div>

  <div class="tabpane ${tab === "biz" ? "on" : ""}" id="stBiz">
    <div class="card panel">
      <h2>${esc(t("st_biz"))}</h2>
      <p class="hint" style="margin:-6px 0 14px">${esc(t("biz_hint"))}</p>
      <div class="grid3">
        <label><span>${esc(t("gstin"))}</span><input id="bzGstin" class="mono" style="text-transform:uppercase" maxlength="15" value="${esc(d.gstin || "")}" placeholder="27AAKCS4821M1ZX"></label>
        <label><span>${esc(t("pan"))}</span><input id="bzPan" class="mono" style="text-transform:uppercase" maxlength="10" value="${esc(d.pan || "")}" placeholder="AAKCS4821M"></label>
        <label><span>${esc(t("phone"))}</span><input id="bzPhone" maxlength="13" value="${esc(d.phone || "")}" placeholder="9822033344"></label>
      </div>
      <label><span>${esc(t("pickup_addr"))}</span><textarea id="bzAddr" rows="2" maxlength="255">${esc(d.addr || "")}</textarea></label>
      <label><span>${esc(t("shop_tag"))}</span><input id="bzTag" maxlength="160" value="${esc(d.shop_tag || "")}"></label>
      <div class="grp-h">${esc(t("po_bank"))}</div>
      <div class="grid2">
        <label><span>${esc(t("bank_name"))}</span><input id="bzBank" maxlength="120" value="${esc(d.bank_name || "")}"></label>
        <label><span>${esc(t("bank_acct"))}</span><input id="bzAcct" class="mono" maxlength="34" value="${esc(d.bank_acct || "")}"></label>
      </div>
      <div class="grid2">
        <label><span>${esc(t("bank_ifsc"))}</span><input id="bzIfsc" class="mono" style="text-transform:uppercase" maxlength="11" value="${esc(d.bank_ifsc || "")}" placeholder="SBIN0004211"></label>
        <label><span>${esc(t("upi"))}</span><input id="bzUpi" maxlength="80" value="${esc(d.upi_id || "")}" placeholder="name@ybl"></label>
      </div>
      <div class="err" id="bzErr"></div>
      <button class="btn" id="bzSave">${esc(t("biz_save"))}</button>
    </div>
  </div>`;

  $$("[data-st]").forEach(b => b.addEventListener("click", () => {
    window._storeTab = b.dataset.st === "biz" ? "biz" : "shop";
    viewStore();
  }));
  $("#pfSave").addEventListener("click", async () => {
    try {
      const j = await api("/dealer/profile", { method: "PUT", body: JSON.stringify({
        name: $("#pfName").value, city: $("#pfCity").value, type: $("#pfType").value, spec: $("#pfSpec").value }) });
      ME = j.dealer; toast(t("saved")); renderSidebar(); renderTop(); viewStore();
    } catch (e) { $("#pfErr").textContent = e.message; }
  });
  $("#pfPass").addEventListener("click", () => $("#btnPass").click());
  $("#vacSw").addEventListener("change", async () => {
    const on = $("#vacSw").checked;
    try {
      await api("/dealer/vacation", { method: "POST", body: JSON.stringify({ on }) });
      ME.vacation = on;
      toast(on ? t("st_vac_on") : t("st_vac_off"), on ? "warn" : "ok");
      renderSidebar(); viewStore();
    } catch (e) { terr(e); }
  });
  $("#bzSave").addEventListener("click", async () => {
    try {
      const j = await api("/dealer/business", { method: "PUT", body: JSON.stringify({
        gstin: $("#bzGstin").value, pan: $("#bzPan").value, phone: $("#bzPhone").value,
        addr: $("#bzAddr").value, shop_tag: $("#bzTag").value,
        bank_name: $("#bzBank").value, bank_acct: $("#bzAcct").value,
        bank_ifsc: $("#bzIfsc").value, upi_id: $("#bzUpi").value }) });
      ME = j.dealer; toast(t("biz_saved")); renderSidebar();
    } catch (e) {
      const m = { invalid_gstin: t("st_invalid_gstin"), invalid_pan: t("st_invalid_pan"), invalid_ifsc: t("st_invalid_ifsc") };
      $("#bzErr").textContent = m[e.message] || e.message;
    }
  });
}

/* register views */
VIEWS.payouts = viewPayouts;
VIEWS.promos = viewPromos;
VIEWS.reviews = viewReviews;
VIEWS.qa = viewQa;
VIEWS.store = viewStore;
