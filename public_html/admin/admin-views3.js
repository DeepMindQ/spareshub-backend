/* Fixit Drive Admin v5 — views: returns arbitration, risk triage, moderation,
   payouts & commission, announcements. Vanilla JS, same DNA as v2/v4. */
"use strict";

/* =================== shared: pill helpers =================== */
const kycPill = s => `<span class="pill kyc_${esc(s || "pending")}">${esc(t("kyc_" + (s || "pending")))}</span>`;
const retPill = s => `<span class="pill rs_${esc(s)}">${esc(t("ret_" + s))}</span>`;
const sevPill = s => `<span class="pill sev_${esc(s)}">${esc(s)}</span>`;
const riskPill = s => `<span class="pill rf_${esc(s)}">${esc(t("risk_" + s))}</span>`;
const finPill = s => `<span class="pill fs_${esc(s)}">${esc(t("fin_" + s))}</span>`;
const bankPill = ok => ok ? `<span class="pill on">${esc(t("fin_ready"))}</span>` : `<span class="pill cancelled">${esc(t("fin_missing"))}</span>`;

function tabsHtml(tabId, tabs, cur) {
  return `<div class="tabs" id="${tabId}">${tabs.map(x =>
    `<button class="tab${x.id === cur ? " on" : ""}" data-tab="${x.id}">${esc(x.label)}${x.cnt != null ? ` <span class="tcnt">${x.cnt}</span>` : ""}</button>`).join("")}</div>`;
}
function wireTabs(el, fn) {
  $$(el + " .tab").forEach(b => b.addEventListener("click", () => fn(b.dataset.tab)));
}

/* =================== RETURNS (arbitration) =================== */
const RET_F = { status: "", kind: "", q: "", page: 1 };
async function viewReturns() {
  const qs = new URLSearchParams();
  if (RET_F.status) qs.set("status", RET_F.status);
  if (RET_F.kind) qs.set("kind", RET_F.kind);
  if (RET_F.q) qs.set("q", RET_F.q);
  qs.set("page", RET_F.page); qs.set("per_page", 20);
  const { returns, total, page, pages, open, open_value } = await api("/admin/returns?" + qs.toString());
  $("#main").innerHTML = `
  <div class="kpis">
    <div class="card kpi"><div class="k">${esc(t("ret_open"))}</div><div class="v ${open ? "bad" : "ok"}">${open}</div></div>
    <div class="card kpi"><div class="k">${esc(t("ret_value"))}</div><div class="v">${inr(open_value)}</div></div>
    <div class="card kpi"><div class="k">${esc(t("all"))}</div><div class="v">${total}</div></div>
  </div>
  <div class="card panel">
    <div class="toolbar">
      <input id="rq" placeholder="${esc(t("search_ph"))}" value="${esc(RET_F.q)}" style="flex:1;min-width:180px">
      <select id="rstatus" style="width:auto">
        <option value="">${esc(t("all"))}</option>
        ${["requested", "approved", "received", "refund_initiated", "refunded", "rejected", "closed"].map(s => `<option value="${s}" ${RET_F.status === s ? "selected" : ""}>${esc(t("ret_" + s))}</option>`).join("")}
      </select>
      <select id="rkind" style="width:auto">
        <option value="">${esc(t("all"))}</option>
        <option value="return" ${RET_F.kind === "return" ? "selected" : ""}>${esc(t("ret_return"))}</option>
        <option value="rto" ${RET_F.kind === "rto" ? "selected" : ""}>${esc(t("ret_rto"))}</option>
      </select>
      <button class="btn" id="rGo">${esc(t("apply"))}</button>
      <div class="sp"></div>
      <button class="btn ghost" id="rCsv">${esc(t("export_csv"))}</button>
    </div>
    <div class="tbl-wrap"><table><thead><tr>
      <th>${esc(t("order"))}</th><th>${esc(t("part"))}</th><th>${esc(t("sellers_t"))}</th><th>${esc(t("ret_customer"))}</th>
      <th>${esc(t("total"))}</th><th>${esc(t("ret_kind"))}</th><th>${esc(t("ret_reason"))}</th><th>${esc(t("status"))}</th><th></th>
    </tr></thead><tbody>
    ${returns.map(r => `<tr>
      <td class="mono"><b>${esc(r.order_no || r.order_id)}</b><br><span class="hint">${dShort(r.created_at)}</span></td>
      <td>${esc(r.part_name || r.part_id)}<br><span class="mono hint">${esc(r.part_id || "")} · ${esc(r.cond || "")} × ${r.qty}</span></td>
      <td>${esc(r.seller_name || r.seller_id)}<br><span class="mono hint">${esc(r.seller_id)}</span></td>
      <td>${esc(r.customer_name || "—")}</td>
      <td><b>${inr(r.amount)}</b>${r.refund != null ? `<br><span class="hint">↩ ${inr(r.refund)}</span>` : ""}</td>
      <td>${r.kind === "rto" ? `<span class="pill warnp">${esc(t("ret_rto"))}</span>` : `<span class="pill cod">${esc(t("ret_return"))}</span>`}</td>
      <td class="hint" style="max-width:200px">${esc(r.reason || "")}${r.comment ? `<br><span class="hint">“${esc(r.comment)}”</span>` : ""}</td>
      <td>${retPill(r.status)}</td>
      <td>${["requested", "approved", "received"].includes(r.status) ? `<button class="btn ghost sm" data-arb="${r.id}">${esc(t("ret_arbitrate"))}</button>` : ""}</td>
    </tr>`).join("") || `<tr><td colspan="9" class="hint">${esc(t("no_data"))}</td></tr>`}
    </tbody></table></div>
    ${pagerHtml(page, pages)}
  </div>`;
  $("#rGo").onclick = () => { RET_F.q = $("#rq").value.trim(); RET_F.status = $("#rstatus").value; RET_F.kind = $("#rkind").value; RET_F.page = 1; viewReturns(); };
  $("#rq").addEventListener("keydown", e => { if (e.key === "Enter") $("#rGo").click(); });
  $("#rCsv").onclick = () => dlCsv("returns");
  if ($("#pgPrev")) $("#pgPrev").onclick = () => { RET_F.page--; viewReturns(); };
  if ($("#pgNext")) $("#pgNext").onclick = () => { RET_F.page++; viewReturns(); };
  $$("[data-arb]").forEach(b => b.addEventListener("click", () => {
    const r = returns.find(x => x.id === +b.dataset.arb);
    if (r) arbitrateModal(r);
  }));
}

function arbitrateModal(r) {
  const acts = {
    requested: [["approve", "ok"], ["reject", "bad"]],
    approved: [["receive", "ok"], ["reject", "bad"]],
    received: [["refund", "ok"], ["close", "ghost"]],
  }[r.status] || [];
  modal(`
  <h3>${esc(t("ret_arbitrate"))} — ${esc(r.order_no || r.order_id)} ${retPill(r.status)}</h3>
  <div class="mh">${esc(r.part_name || "")} · ${esc(r.seller_name || r.seller_id)} · ${inr(r.amount)}</div>
  <div class="ev"><b>${esc(t("ret_reason"))}</b> — ${esc(r.reason || "")}</div>
  ${r.comment ? `<div class="ev"><b>${esc(t("mod_reason"))}</b> — ${esc(r.comment)}</div>` : ""}
  <label><span>${esc(t("ret_note"))}</span><input id="arNote" placeholder="${esc(t("ret_note_ph"))}"></label>
  <label><span>${esc(t("ret_refund_amt"))}</span><input id="arRefund" type="number" min="0" step="0.01" value="${r.refund != null ? r.refund : r.amount}"></label>
  <div class="err" id="arErr"></div>
  <div style="display:flex;gap:8px;justify-content:flex-end;flex-wrap:wrap">
    <button class="btn ghost" id="arClose">${esc(t("close"))}</button>
    ${acts.map(([a, cls]) => `<button class="btn ${cls === "ghost" ? "ghost" : cls} sm" data-act="${a}">${esc(t("ret_" + a))}</button>`).join("")}
  </div>`, () => {
    $("#arClose").onclick = () => closeModal();
    $$("[data-act]").forEach(b => b.addEventListener("click", async () => {
      const body = { id: r.id, action: b.dataset.act, note: $("#arNote").value.trim() };
      if (b.dataset.act === "refund") body.refund = +$("#arRefund").value || r.amount;
      try {
        await api("/admin/return_action", { method: "POST", body: JSON.stringify(body) });
        toast(t("updated")); closeModal(); viewReturns();
      } catch (e) { $("#arErr").textContent = e.message; }
    }));
  });
}

/* =================== RISK (triage) =================== */
const RISK_F = { status: "", severity: "", kind: "", page: 1 };
async function viewRisk() {
  const qs = new URLSearchParams();
  if (RISK_F.status) qs.set("status", RISK_F.status);
  if (RISK_F.severity) qs.set("severity", RISK_F.severity);
  if (RISK_F.kind) qs.set("kind", RISK_F.kind);
  qs.set("page", RISK_F.page); qs.set("per_page", 20);
  const { flags, total, page, pages, counts } = await api("/admin/risk?" + qs.toString());
  const cnt = counts || {};
  const kindT = k => t("risk_" + (k === "part" ? "part" : k));
  $("#main").innerHTML = `
  <div class="kpis">
    <div class="card kpi"><div class="k">${esc(t("risk_open"))}</div><div class="v ${cnt.open ? "bad" : "ok"}">${cnt.open || 0}</div></div>
    <div class="card kpi"><div class="k">${esc(t("risk_reviewing"))}</div><div class="v acc">${cnt.reviewing || 0}</div></div>
    <div class="card kpi"><div class="k">${esc(t("risk_confirmed"))}</div><div class="v">${cnt.confirmed || 0}</div></div>
    <div class="card kpi"><div class="k">${esc(t("risk_dismissed"))}</div><div class="v">${cnt.dismissed || 0}</div></div>
  </div>
  <div class="card panel">
    <div class="toolbar">
      <select id="kstatus" style="width:auto">
        <option value="">${esc(t("all"))}</option>
        ${["open", "reviewing", "confirmed", "dismissed"].map(s => `<option value="${s}" ${RISK_F.status === s ? "selected" : ""}>${esc(t("risk_" + s))}</option>`).join("")}
      </select>
      <select id="ksev" style="width:auto">
        <option value="">${esc(t("risk_severity"))}: ${esc(t("all"))}</option>
        ${["high", "medium", "low"].map(s => `<option value="${s}" ${RISK_F.severity === s ? "selected" : ""}>${s}</option>`).join("")}
      </select>
      <select id="kkind" style="width:auto">
        <option value="">${esc(t("kind"))}: ${esc(t("all"))}</option>
        ${["order", "customer", "seller", "offer", "review", "part"].map(s => `<option value="${s}" ${RISK_F.kind === s ? "selected" : ""}>${esc(kindT(s))}</option>`).join("")}
      </select>
      <div class="sp"></div>
      <button class="btn" id="kNew">${esc(t("risk_flag_new"))}</button>
    </div>
    <div class="tbl-wrap"><table><thead><tr>
      <th>#</th><th>${esc(t("kind"))}</th><th>${esc(t("risk_reason"))}</th><th>${esc(t("risk_severity"))}</th>
      <th>${esc(t("risk_entity"))}</th><th>${esc(t("risk_by"))}</th><th>${esc(t("risk_when"))}</th><th>${esc(t("status"))}</th><th></th>
    </tr></thead><tbody>
    ${flags.map(f => `<tr>
      <td class="mono">${f.id}</td>
      <td><span class="pill cod">${esc(kindT(f.kind))}</span></td>
      <td style="max-width:280px">${esc(f.reason)}${f.note ? `<br><span class="hint">“${esc(f.note)}”</span>` : ""}</td>
      <td>${sevPill(f.severity)}</td>
      <td class="mono hint">${esc(f.entity_id)}${f.seller_id ? `<br>${esc(f.seller_name || f.seller_id)}` : ""}</td>
      <td class="hint">${esc(f.created_by || "system")}</td>
      <td class="hint">${dShort(f.created_at)}</td>
      <td>${riskPill(f.status)}</td>
      <td style="white-space:nowrap">
        ${f.status === "open" ? `<button class="btn ghost sm" data-rs="${f.id}" data-to="reviewing">${esc(t("risk_start"))}</button>` : ""}
        ${["open", "reviewing"].includes(f.status) ? `
          <button class="btn bad sm" data-rs="${f.id}" data-to="dismissed">${esc(t("risk_dismiss"))}</button>
          <button class="btn ok sm" data-rs="${f.id}" data-to="confirmed">${esc(t("risk_confirm"))}</button>` : ""}
      </td>
    </tr>`).join("") || `<tr><td colspan="9" class="hint">${esc(t("risk_none"))}</td></tr>`}
    </tbody></table></div>
    ${pagerHtml(page, pages)}
  </div>`;
  const refilter = () => { RISK_F.status = $("#kstatus").value; RISK_F.severity = $("#ksev").value; RISK_F.kind = $("#kkind").value; RISK_F.page = 1; viewRisk(); };
  ["kstatus", "ksev", "kkind"].forEach(id => $("#" + id).addEventListener("change", refilter));
  if ($("#pgPrev")) $("#pgPrev").onclick = () => { RISK_F.page--; viewRisk(); };
  if ($("#pgNext")) $("#pgNext").onclick = () => { RISK_F.page++; viewRisk(); };
  $$("[data-rs]").forEach(b => b.addEventListener("click", async () => {
    try {
      await api("/admin/risk_action", { method: "POST", body: JSON.stringify({ id: +b.dataset.rs, status: b.dataset.to }) });
      toast(t("updated")); viewRisk();
    } catch (e) { terr(e); }
  }));
  $("#kNew").onclick = () => flagModal();
}

function flagModal() {
  modal(`
  <h3>${esc(t("risk_flag_new"))}</h3>
  <div class="grid2">
    <label><span>${esc(t("kind"))}</span><select id="fmKind">${["order", "customer", "seller", "offer", "review", "part"].map(k => `<option value="${k}">${esc(t("risk_" + (k === "part" ? "part" : k)))}</option>`).join("")}</select></label>
    <label><span>${esc(t("risk_severity"))}</span><select id="fmSev">${["low", "medium", "high"].map(s => `<option ${s === "medium" ? "selected" : ""}>${s}</option>`).join("")}</select></label>
  </div>
  <label><span>${esc(t("risk_entity"))} (id / ${esc(t("order"))} no.)</span><input id="fmEntity" placeholder="FDX-… / s6 / 17"></label>
  <label><span>${esc(t("risk_reason"))} *</span><input id="fmReason" placeholder="${esc(t("risk_reason"))}…"></label>
  <div class="err" id="fmErr"></div>
  <div style="display:flex;gap:8px;justify-content:flex-end">
    <button class="btn ghost" id="fmCancel">${esc(t("close"))}</button>
    <button class="btn" id="fmSave">${esc(t("risk_flag_new"))}</button>
  </div>`, () => {
    $("#fmCancel").onclick = () => closeModal();
    $("#fmSave").onclick = async () => {
      try {
        await api("/admin/risk_flag", { method: "POST", body: JSON.stringify({
          kind: $("#fmKind").value, entity_id: $("#fmEntity").value.trim(),
          reason: $("#fmReason").value.trim(), severity: $("#fmSev").value }) });
        toast(t("saved")); closeModal(); viewRisk();
      } catch (e) { $("#fmErr").textContent = e.message; }
    };
  });
}

/* =================== MODERATION =================== */
let MOD_TAB = "reviews";
const MOD_F = { q: "", page: 1 };
async function viewModeration() {
  if (MOD_TAB === "reviews") return modReviews();
  if (MOD_TAB === "qa") return modQa();
  return modListings();
}
async function modReviews() {
  const qs = new URLSearchParams();
  if (MOD_F.q) qs.set("q", MOD_F.q);
  qs.set("page", MOD_F.page); qs.set("per_page", 20);
  const { reviews, total, page, pages, flagged } = await api("/admin/reviews?" + qs.toString());
  $("#main").innerHTML = `
  ${tabsHtml("modTabs", [
    { id: "reviews", label: t("mod_reviews"), cnt: flagged },
    { id: "qa", label: t("mod_qa") },
    { id: "listings", label: t("mod_listings") },
  ], MOD_TAB)}
  <div class="card panel">
    <div class="toolbar">
      <input id="mq" placeholder="${esc(t("search_ph"))}" value="${esc(MOD_F.q)}" style="flex:1;min-width:180px">
      <button class="btn" id="mGo">${esc(t("apply"))}</button>
      <div class="sp"></div>
      <span class="hint">${flagged} ${esc(t("mod_flagged")).toLowerCase()} / ${total}</span>
    </div>
    <div class="tbl-wrap"><table><thead><tr>
      <th>${esc(t("part"))}</th><th>${esc(t("mod_reviews"))}</th><th>${esc(t("sellers_t"))}</th><th>${esc(t("status"))}</th><th></th>
    </tr></thead><tbody>
    ${reviews.map(r => `<tr>
      <td>${esc(r.part_name || r.part_id)}<br><span class="mono hint">${esc(r.part_id)}</span></td>
      <td style="max-width:340px"><b>${r.rating}★ ${esc(r.title || "")}</b><br><span class="hint">“${esc((r.body || "").slice(0, 160))}${(r.body || "").length > 160 ? "…" : ""}”</span><br><span class="hint">— ${esc(r.author || "")}</span></td>
      <td>${esc(r.seller_name || r.seller_id)}</td>
      <td>${+r.flagged ? `<span class="pill warnp">${esc(t("mod_flagged"))}</span><br><span class="hint">${esc(r.flag_reason || "")}</span>` : ""}
          <br>${r.status === "visible" ? `<span class="pill on">${esc(t("mod_visible"))}</span>` : `<span class="pill off">${esc(t("mod_hidden"))}</span>`}</td>
      <td style="white-space:nowrap">
        ${r.status === "visible" ? `<button class="btn bad sm" data-mr="${r.id}" data-act="hide">${esc(t("mod_hide"))}</button>` : `<button class="btn ok sm" data-mr="${r.id}" data-act="restore">${esc(t("mod_restore"))}</button>`}
        ${+r.flagged ? `<button class="btn ghost sm" data-mr="${r.id}" data-act="unflag">${esc(t("mod_unflag"))}</button>` : ""}
        <button class="btn bad sm" data-mr="${r.id}" data-act="delete">✕</button>
      </td>
    </tr>`).join("") || `<tr><td colspan="5" class="hint">${esc(t("no_data"))}</td></tr>`}
    </tbody></table></div>
    ${pagerHtml(page, pages)}
  </div>`;
  wireTabs("#modTabs", id => { MOD_TAB = id; MOD_F.page = 1; viewModeration(); });
  $("#mGo").onclick = () => { MOD_F.q = $("#mq").value.trim(); MOD_F.page = 1; viewModeration(); };
  if ($("#pgPrev")) $("#pgPrev").onclick = () => { MOD_F.page--; viewModeration(); };
  if ($("#pgNext")) $("#pgNext").onclick = () => { MOD_F.page++; viewModeration(); };
  $$("[data-mr]").forEach(b => b.addEventListener("click", async () => {
    if (b.dataset.act === "delete" && !(await confirmDlg(t("mod_confirm_remove")))) return;
    try {
      await api("/admin/review_moderate", { method: "POST", body: JSON.stringify({ id: +b.dataset.mr, action: b.dataset.act }) });
      toast(t("updated")); viewModeration();
    } catch (e) { terr(e); }
  }));
}
async function modQa() {
  const qs = new URLSearchParams();
  qs.set("page", MOD_F.page); qs.set("per_page", 20);
  const { qa, total, page, pages, flagged } = await api("/admin/qa?" + qs.toString());
  $("#main").innerHTML = `
  ${tabsHtml("modTabs", [
    { id: "reviews", label: t("mod_reviews") },
    { id: "qa", label: t("mod_qa"), cnt: flagged },
    { id: "listings", label: t("mod_listings") },
  ], MOD_TAB)}
  <div class="card panel">
    <div class="toolbar"><span class="hint">${flagged} ${esc(t("mod_flagged")).toLowerCase()} / ${total}</span><div class="sp"></div></div>
    <div class="tbl-wrap"><table><thead><tr>
      <th>${esc(t("part"))}</th><th>${esc(t("mod_qa"))}</th><th>${esc(t("sellers_t"))}</th><th>${esc(t("status"))}</th><th></th>
    </tr></thead><tbody>
    ${qa.map(q => `<tr>
      <td>${esc(q.part_name || q.part_id)}<br><span class="mono hint">${esc(q.part_id)}</span></td>
      <td style="max-width:340px"><b>${esc((q.question || "").slice(0, 140))}</b>${q.answer ? `<br><span class="hint">↩ ${esc((q.answer || "").slice(0, 120))}</span>` : `<br><span class="pill warnp">${esc(t("risk_reviewing"))}</span>`}<br><span class="hint">— ${esc(q.author || "")}</span></td>
      <td>${esc(q.seller_name || q.seller_id)}</td>
      <td>${+q.flagged ? `<span class="pill warnp">${esc(t("mod_flagged"))}</span><br><span class="hint">${esc(q.flag_reason || "")}</span>` : `<span class="pill on">${esc(t("mod_visible"))}</span>`}</td>
      <td style="white-space:nowrap">
        ${+q.flagged ? `<button class="btn ghost sm" data-mq="${q.id}" data-act="unflag">${esc(t("mod_unflag"))}</button>` : ""}
        <button class="btn bad sm" data-mq="${q.id}" data-act="remove">${esc(t("mod_remove"))}</button>
      </td>
    </tr>`).join("") || `<tr><td colspan="5" class="hint">${esc(t("no_data"))}</td></tr>`}
    </tbody></table></div>
    ${pagerHtml(page, pages)}
  </div>`;
  wireTabs("#modTabs", id => { MOD_TAB = id; MOD_F.page = 1; viewModeration(); });
  if ($("#pgPrev")) $("#pgPrev").onclick = () => { MOD_F.page--; viewModeration(); };
  if ($("#pgNext")) $("#pgNext").onclick = () => { MOD_F.page++; viewModeration(); };
  $$("[data-mq]").forEach(b => b.addEventListener("click", async () => {
    if (b.dataset.act === "remove" && !(await confirmDlg(t("mod_confirm_remove")))) return;
    try {
      await api("/admin/qa_moderate", { method: "POST", body: JSON.stringify({ id: +b.dataset.mq, action: b.dataset.act }) });
      toast(t("updated")); viewModeration();
    } catch (e) { terr(e); }
  }));
}
async function modListings() {
  const { offers } = await api("/admin/offers?flagged=1");
  $("#main").innerHTML = `
  ${tabsHtml("modTabs", [
    { id: "reviews", label: t("mod_reviews") },
    { id: "qa", label: t("mod_qa") },
    { id: "listings", label: t("mod_listings"), cnt: offers.length },
  ], MOD_TAB)}
  <div class="card panel">
    <div class="tbl-wrap"><table><thead><tr>
      <th>${esc(t("part"))}</th><th>${esc(t("sellers_t"))}</th><th>${esc(t("price"))}</th><th>${esc(t("stock"))}</th><th>${esc(t("mod_reason"))}</th><th></th>
    </tr></thead><tbody>
    ${offers.map(o => `<tr>
      <td>${esc(o.part_name || o.part_id)}<br><span class="mono hint">${esc(o.part_id)} · ${esc(o.cond)}</span></td>
      <td>${esc(o.seller_name || o.seller_id)}<br><span class="mono hint">${esc(o.seller_id)}</span></td>
      <td><b>${inr(o.price)}</b></td>
      <td>${o.stock}</td>
      <td class="hint" style="max-width:260px">${esc(o.flag_reason || "")}</td>
      <td><button class="btn ghost sm" data-uf='${esc(JSON.stringify({ p: o.part_id, s: o.seller_id, c: o.cond }))}'>${esc(t("mod_unflag"))}</button></td>
    </tr>`).join("") || `<tr><td colspan="6" class="hint">${esc(t("no_data"))}</td></tr>`}
    </tbody></table></div>
  </div>`;
  wireTabs("#modTabs", id => { MOD_TAB = id; viewModeration(); });
  $$("[data-uf]").forEach(b => b.addEventListener("click", async () => {
    const d = JSON.parse(b.dataset.uf);
    try {
      await api("/admin/offer_moderate", { method: "POST", body: JSON.stringify({ part_id: d.p, seller_id: d.s, cond: d.c, action: "unflag" }) });
      toast(t("updated")); viewModeration();
    } catch (e) { terr(e); }
  }));
}

/* =================== FINANCE (payouts & commission) =================== */
let FIN_TAB = "queue";
const FIN_F = { month: "", seller: "", status: "", page: 1 };
async function viewFinance() {
  if (FIN_TAB === "queue") return finQueue();
  if (FIN_TAB === "runs") return finRuns();
  return finLedger();
}
async function finQueue() {
  const { queue, sellers: n, total_net, cutoff } = await api("/admin/payouts/queue");
  $("#main").innerHTML = `
  ${tabsHtml("finTabs", [
    { id: "queue", label: t("fin_queue"), cnt: n },
    { id: "runs", label: t("fin_runs") },
    { id: "ledger", label: t("fin_ledger") },
  ], FIN_TAB)}
  <div class="kpis">
    <div class="card kpi"><div class="k">${esc(t("kpi_due"))}</div><div class="v acc">${inrK(total_net)}</div><div class="d flat">T+7 ≤ ${esc(cutoff.slice(0, 10))}</div></div>
    <div class="card kpi"><div class="k">${esc(t("sellers_t"))}</div><div class="v">${n}</div></div>
    <div class="card kpi"><div class="k">${esc(t("fin_items"))}</div><div class="v">${queue.reduce((a, x) => a + x.items, 0)}</div></div>
  </div>
  <div class="card panel">
    <div class="tbl-wrap"><table><thead><tr>
      <th>${esc(t("sellers_t"))}</th><th>KYC</th><th>${esc(t("fin_bank_ready"))}</th><th>${esc(t("fin_items"))}</th>
      <th>${esc(t("fin_gross"))}</th><th>${esc(t("fin_commission"))}</th><th>${esc(t("fin_net"))}</th><th>${esc(t("fin_oldest"))}</th><th></th>
    </tr></thead><tbody>
    ${queue.map(x => `<tr>
      <td><b>${esc(x.seller_name || x.seller_id)}</b><br><span class="mono hint">${esc(x.seller_id)} · ${esc(x.city || "")}</span></td>
      <td>${kycPill(x.kyc_status)}</td>
      <td>${bankPill(x.bank_ready)}</td>
      <td>${x.items}</td>
      <td>${inr(x.gross)}</td><td class="hint">−${inr(x.commission)}${x.gateway ? ` −${inr(x.gateway)}` : ""}</td>
      <td><b>${inr(x.net)}</b></td>
      <td class="hint">${dShort(x.oldest)}</td>
      <td><button class="btn sm" data-po="${esc(x.seller_id)}">${esc(t("fin_create_payout"))}</button></td>
    </tr>`).join("") || `<tr><td colspan="9" class="hint">${esc(t("fin_queue_empty"))}</td></tr>`}
    </tbody></table></div>
  </div>`;
  wireTabs("#finTabs", id => { FIN_TAB = id; FIN_F.page = 1; viewFinance(); });
  $$("[data-po]").forEach(b => b.addEventListener("click", async () => {
    try {
      const j = await api("/admin/payout_create", { method: "POST", body: JSON.stringify({ seller_id: b.dataset.po }) });
      toast(`${j.payout.payout_no} · ${inr(j.payout.net)}`);
      FIN_TAB = "runs"; viewFinance();
    } catch (e) { terr(e); }
  }));
}
async function finRuns() {
  const qs = new URLSearchParams();
  if (FIN_F.status) qs.set("status", FIN_F.status);
  qs.set("page", FIN_F.page); qs.set("per_page", 20);
  const { payouts, total, page, pages, sums } = await api("/admin/payouts?" + qs.toString());
  $("#main").innerHTML = `
  ${tabsHtml("finTabs", [
    { id: "queue", label: t("fin_queue") },
    { id: "runs", label: t("fin_runs"), cnt: total },
    { id: "ledger", label: t("fin_ledger") },
  ], FIN_TAB)}
  <div class="kpis">
    <div class="card kpi"><div class="k">${esc(t("fin_processing"))}</div><div class="v">${inrK(sums.processing || 0)}</div></div>
    <div class="card kpi"><div class="k">${esc(t("fin_paid"))}</div><div class="v ok">${inrK(sums.paid || 0)}</div></div>
    <div class="card kpi"><div class="k">${esc(t("all"))}</div><div class="v">${total}</div></div>
  </div>
  <div class="card panel">
    <div class="toolbar">
      <select id="fStat" style="width:auto">
        <option value="">${esc(t("all"))}</option>
        ${["processing", "paid", "cancelled"].map(s => `<option value="${s}" ${FIN_F.status === s ? "selected" : ""}>${esc(t("fin_" + s))}</option>`).join("")}
      </select>
      <div class="sp"></div>
      <button class="btn ghost" id="fCsv">${esc(t("export_csv"))}</button>
    </div>
    <div class="tbl-wrap"><table><thead><tr>
      <th>${esc(t("fin_payout_no"))}</th><th>${esc(t("sellers_t"))}</th><th>${esc(t("fin_items"))}</th>
      <th>${esc(t("fin_gross"))}</th><th>${esc(t("fin_commission"))}</th><th>${esc(t("fin_net"))}</th>
      <th>UTR</th><th>${esc(t("fin_status"))}</th><th>${esc(t("fin_created"))}</th><th></th>
    </tr></thead><tbody>
    ${payouts.map(p => `<tr>
      <td class="mono"><b>${esc(p.payout_no)}</b></td>
      <td>${esc(p.seller_name || p.seller_id)}<br><span class="mono hint">${esc(p.seller_id)}</span></td>
      <td>${p.items}</td>
      <td>${inr(p.gross)}</td><td class="hint">−${inr(p.commission)}</td>
      <td><b>${inr(p.net)}</b></td>
      <td class="mono hint">${esc(p.utr || "—")}</td>
      <td>${finPill(p.status)}</td>
      <td class="hint">${dShort(p.created_at)}${p.paid_at ? `<br><b>${esc(t("fin_paid_on"))} ${dShort(p.paid_at)}</b>` : ""}</td>
      <td style="white-space:nowrap">
        ${p.status === "processing" ? `
          <button class="btn ok sm" data-pay="${p.id}" data-no="${esc(p.payout_no)}" data-net="${p.net}">${esc(t("fin_pay"))}</button>
          <button class="btn bad sm" data-pc="${p.id}">${esc(t("fin_cancel"))}</button>` : ""}
      </td>
    </tr>`).join("") || `<tr><td colspan="10" class="hint">${esc(t("no_data"))}</td></tr>`}
    </tbody></table></div>
    ${pagerHtml(page, pages)}
  </div>`;
  wireTabs("#finTabs", id => { FIN_TAB = id; FIN_F.page = 1; viewFinance(); });
  $("#fStat").addEventListener("change", () => { FIN_F.status = $("#fStat").value; FIN_F.page = 1; viewFinance(); });
  $("#fCsv").onclick = () => dlCsv("payouts");
  if ($("#pgPrev")) $("#pgPrev").onclick = () => { FIN_F.page--; viewFinance(); };
  if ($("#pgNext")) $("#pgNext").onclick = () => { FIN_F.page++; viewFinance(); };
  $$("[data-pay]").forEach(b => b.addEventListener("click", () => payModal(+b.dataset.pay, b.dataset.no, +b.dataset.net)));
  $$("[data-pc]").forEach(b => b.addEventListener("click", async () => {
    if (!(await confirmDlg(t("fin_confirm_cancel")))) return;
    try {
      await api("/admin/payout_action", { method: "POST", body: JSON.stringify({ id: +b.dataset.pc, action: "cancel" }) });
      toast(t("updated")); viewFinance();
    } catch (e) { terr(e); }
  }));
}
function payModal(id, no, net) {
  modal(`
  <h3>${esc(t("fin_pay"))} — ${esc(no)}</h3>
  <div class="mh">${esc(t("fin_net"))}: <b>${inr(net)}</b></div>
  <label><span>${esc(t("fin_utr"))} *</span><input id="pmUtr" placeholder="${esc(t("fin_utr_ph"))}" autocomplete="off"></label>
  <div class="err" id="pmErr"></div>
  <div style="display:flex;gap:8px;justify-content:flex-end">
    <button class="btn ghost" id="pmCancel">${esc(t("close"))}</button>
    <button class="btn ok" id="pmSave">${esc(t("fin_pay"))}</button>
  </div>`, () => {
    $("#pmCancel").onclick = () => closeModal();
    setTimeout(() => $("#pmUtr").focus(), 40);
    $("#pmSave").onclick = async () => {
      try {
        await api("/admin/payout_action", { method: "POST", body: JSON.stringify({ id, action: "pay", utr: $("#pmUtr").value.trim() }) });
        toast(t("updated")); closeModal(); viewFinance();
      } catch (e) { $("#pmErr").textContent = e.message; }
    };
  });
}
async function finLedger() {
  const qs = new URLSearchParams();
  if (FIN_F.month) qs.set("month", FIN_F.month);
  if (FIN_F.seller) qs.set("seller", FIN_F.seller);
  if (FIN_F.status) qs.set("status", FIN_F.status);
  qs.set("page", FIN_F.page); qs.set("per_page", 25);
  const [led, stats] = await Promise.all([
    api("/admin/commission?" + qs.toString()),
    apiSoft("/admin/sellers"),
  ]);
  const sellers = (stats && stats.sellers) || [];
  const summ = led.summary || {};
  $("#main").innerHTML = `
  ${tabsHtml("finTabs", [
    { id: "queue", label: t("fin_queue") },
    { id: "runs", label: t("fin_runs") },
    { id: "ledger", label: t("fin_ledger"), cnt: led.total },
  ], FIN_TAB)}
  <div class="kpis">
    <div class="card kpi"><div class="k">${esc(t("fin_gross"))}</div><div class="v">${inrK(summ.gross || 0)}</div></div>
    <div class="card kpi"><div class="k">${esc(t("fin_commission"))}</div><div class="v acc">${inrK(summ.commission || 0)}</div></div>
    <div class="card kpi"><div class="k">${esc(t("fin_net"))}</div><div class="v">${inrK(summ.net || 0)}</div></div>
    <div class="card kpi"><div class="k">${esc(t("fin_paid"))}</div><div class="v ok">${inrK(summ.commission_paid || 0)}</div></div>
  </div>
  <div class="card panel">
    <div class="toolbar">
      <input type="month" id="fMonth" value="${esc(FIN_F.month)}" style="width:auto">
      <select id="fSeller" style="width:auto;max-width:210px">
        <option value="">${esc(t("fin_all_sellers"))}</option>
        ${sellers.map(s => `<option value="${esc(s.id)}" ${FIN_F.seller === s.id ? "selected" : ""}>${esc(s.name)}</option>`).join("")}
      </select>
      <select id="fStatus" style="width:auto">
        <option value="">${esc(t("all"))}</option>
        ${["accrued", "paid", "reversed"].map(s => `<option value="${s}" ${FIN_F.status === s ? "selected" : ""}>${esc(t("fin_" + s))}</option>`).join("")}
      </select>
      <button class="btn" id="fGo">${esc(t("apply"))}</button>
      <div class="sp"></div>
      <button class="btn ghost" id="fCsv">${esc(t("export_csv"))}</button>
      <button class="btn ghost" id="fBackfill" title="${esc(t("fin_backfill_hint"))}">${esc(t("fin_backfill"))}</button>
    </div>
    <div class="tbl-wrap"><table><thead><tr>
      <th>${esc(t("order"))}</th><th>${esc(t("sellers_t"))}</th><th>${esc(t("kind"))}</th>
      <th>${esc(t("fin_gross"))}</th><th>${esc(t("fin_rate"))}</th><th>${esc(t("fin_commission"))}</th><th>${esc(t("fin_gateway"))}</th>
      <th>${esc(t("fin_net"))}</th><th>${esc(t("fin_status"))}</th><th>${esc(t("fin_payout_no"))}</th><th>${esc(t("fin_created"))}</th>
    </tr></thead><tbody>
    ${(led.rows || []).map(l => `<tr>
      <td class="mono">${esc(l.order_no || l.order_id)}</td>
      <td>${esc(l.seller_name || l.seller_id)}</td>
      <td>${l.kind === "return_adj" ? `<span class="pill warnp">${esc(t("ent_return"))}</span>` : `<span class="pill cod">${esc(t("order"))}</span>`}</td>
      <td>${inr(l.gross)}</td>
      <td class="hint">${(+l.rate).toFixed(1)}%</td>
      <td>${inr(l.commission)}</td><td class="hint">${l.gateway ? inr(l.gateway) : "—"}</td>
      <td><b>${inr(l.net)}</b></td>
      <td>${finPill(l.status)}</td>
      <td class="mono hint">${esc(l.payout_no || "—")}</td>
      <td class="hint">${dShort(l.created_at)}</td>
    </tr>`).join("") || `<tr><td colspan="11" class="hint">${esc(t("no_data"))}</td></tr>`}
    </tbody></table></div>
    ${pagerHtml(led.page, led.pages)}
  </div>
  <div class="card panel">
    <h2>${esc(t("sellers_t"))} · ${esc(t("fin_commission"))}</h2>
    <div class="tbl-wrap"><table><thead><tr>
      <th>${esc(t("sellers_t"))}</th><th>${esc(t("fin_items"))}</th><th>${esc(t("fin_gross"))}</th><th>${esc(t("fin_commission"))}</th><th>${esc(t("fin_net"))}</th>
    </tr></thead><tbody>
      ${(led.by_seller || []).map(b => `<tr>
        <td><b>${esc(b.seller_name || b.seller_id)}</b> <span class="mono hint">${esc(b.seller_id)}</span></td>
        <td>${b.items}</td><td>${inr(b.gross)}</td><td>${inr(b.commission)}</td><td><b>${inr(b.net)}</b></td>
      </tr>`).join("") || `<tr><td colspan="5" class="hint">${esc(t("no_data"))}</td></tr>`}
    </tbody></table></div>
  </div>`;
  wireTabs("#finTabs", id => { FIN_TAB = id; FIN_F.page = 1; viewFinance(); });
  $("#fGo").onclick = () => { FIN_F.month = $("#fMonth").value; FIN_F.seller = $("#fSeller").value; FIN_F.status = $("#fStatus").value; FIN_F.page = 1; viewFinance(); };
  $("#fCsv").onclick = () => dlCsv("commission");
  $("#fBackfill").onclick = async () => {
    try { const j = await api("/admin/commission_backfill", { method: "POST", body: "{}" }); toast(t("saved") + " · " + j.created); viewFinance(); }
    catch (e) { terr(e); }
  };
  if ($("#pgPrev")) $("#pgPrev").onclick = () => { FIN_F.page--; viewFinance(); };
  if ($("#pgNext")) $("#pgNext").onclick = () => { FIN_F.page++; viewFinance(); };
}

/* =================== ANNOUNCEMENTS =================== */
async function viewAnnouncements() {
  const { announcements } = await api("/admin/announcements");
  $("#main").innerHTML = `
  <div style="display:grid;grid-template-columns:1fr 1.5fr;gap:16px;align-items:start" id="anCols">
    <div class="card panel">
      <h2>${esc(t("an_new"))}</h2>
      <label><span>${esc(t("an_title"))} *</span><input id="anTitle" placeholder="${esc(t("an_title"))}…"></label>
      <label><span>${esc(t("an_body"))} *</span><textarea id="anBody" rows="5" placeholder="${esc(t("an_body"))}…"></textarea></label>
      <div class="grid2">
        <label><span>${esc(t("an_audience"))}</span><select id="anAud">
          <option value="all">${esc(t("an_all"))}</option>
          <option value="customers">${esc(t("an_customers"))}</option>
          <option value="dealers">${esc(t("an_dealers"))}</option>
        </select></label>
        <label><span>${esc(t("an_expires"))}</span><input type="date" id="anExp"></label>
      </div>
      <div class="err" id="anErr"></div>
      <button class="btn" id="anSave">${esc(t("an_broadcast"))}</button>
    </div>
    <div class="card panel">
      <h2>${esc(t("an_t"))}</h2>
      <div class="tbl-wrap"><table><thead><tr>
        <th>${esc(t("an_title"))}</th><th>${esc(t("an_audience"))}</th><th>${esc(t("an_delivered"))}</th><th>${esc(t("status"))}</th><th>${esc(t("an_created"))}</th><th></th>
      </tr></thead><tbody>
      ${announcements.map(a => `<tr>
        <td style="max-width:260px"><b>${esc(a.title)}</b><br><span class="hint">${esc((a.body || "").slice(0, 110))}${(a.body || "").length > 110 ? "…" : ""}</span></td>
        <td><span class="pill ${a.audience === "dealers" ? "warnp" : a.audience === "customers" ? "cod" : "confirmed"}">${esc(t("an_" + (a.audience === "all" ? "all" : a.audience)))}</span></td>
        <td>${a.audience !== "customers" ? a.delivered : "—"}</td>
        <td>${+a.active ? `<span class="pill on">${esc(t("an_active"))}</span>` : `<span class="pill off">${esc(t("an_inactive"))}</span>`}</td>
        <td class="hint">${dShort(a.created_at)}${a.expires_at ? `<br>→ ${dShort(a.expires_at)}` : ""}</td>
        <td><button class="btn ${+a.active ? "bad" : "ok"} sm" data-atg="${a.id}" data-cur="${+a.active}">${+a.active ? esc(t("deactivate")) : esc(t("activate"))}</button></td>
      </tr>`).join("") || `<tr><td colspan="6" class="hint">${esc(t("no_data"))}</td></tr>`}
      </tbody></table></div>
    </div>
  </div>`;
  $("#anSave").onclick = async () => {
    try {
      const body = { title: $("#anTitle").value.trim(), body: $("#anBody").value.trim(), audience: $("#anAud").value };
      if ($("#anExp").value) body.expires_at = $("#anExp").value;
      const j = await api("/admin/announcements", { method: "POST", body: JSON.stringify(body) });
      toast(t("saved") + ` · ${j.dealers_notified} → ${esc(t("an_dealers")).toLowerCase()}`);
      viewAnnouncements();
    } catch (e) { $("#anErr").textContent = e.message; }
  };
  $$("[data-atg]").forEach(b => b.addEventListener("click", async () => {
    if (+b.dataset.cur && !(await confirmDlg(t("an_confirm_off")))) return;
    try {
      await api("/admin/announcements", { method: "POST", body: JSON.stringify({ id: +b.dataset.atg, active: +b.dataset.cur ? 0 : 1 }) });
      toast(t("updated")); viewAnnouncements();
    } catch (e) { terr(e); }
  }));
}
