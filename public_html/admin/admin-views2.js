/* Fixit Drive Admin v2 — views: sellers, coupons, customers, settings, log. */
"use strict";

/* =================== SELLERS =================== */
const SEL_F = { page: 1 };
async function viewSellers() {
  const { sellers } = await api("/admin/sellers");
  $("#main").innerHTML = `
  <div class="card panel">
    <div class="toolbar">
      <span class="hint">${sellers.length} · ${esc(t("sellers_t"))}</span>
      <div class="sp"></div>
      <button class="btn" id="sNew">+ ${esc(t("add_seller"))}</button>
    </div>
    <div class="tbl-wrap"><table><thead><tr>
      <th>ID</th><th>${esc(t("name"))}</th><th class="hide-sm">${esc(t("city"))}</th>
      <th>${esc(t("offers"))}</th><th>${esc(t("parts_cnt"))}</th><th>${esc(t("revenue"))}</th>
      <th>${esc(t("rating"))}</th><th>${esc(t("plan"))}</th><th>${esc(t("verified"))}</th><th></th>
    </tr></thead><tbody>
    ${sellers.map(s => `<tr>
      <td class="mono">${esc(s.id)}</td>
      <td><b>${esc(s.name)}</b><br><span class="hint">${esc(s.type || "")}</span></td>
      <td class="hide-sm">${esc(s.city || "—")}</td>
      <td>${s.offers_count ?? 0}</td><td>${s.parts_count ?? 0}</td>
      <td><b>${inr(s.revenue || 0)}</b></td>
      <td>${(+s.rating).toFixed(1)}★</td>
      <td><select class="plSel" data-sid="${esc(s.id)}" style="width:auto;padding:5px 8px;font-size:12px">
        ${["free", "silver", "gold", "platinum"].map(pl => `<option ${((s.plan || "free") === pl) ? "selected" : ""}>${pl}</option>`).join("")}
      </select></td>
      <td>${+s.verified ? `<span class="pill on">${esc(t("verified"))}</span>` : `<span class="pill off">${esc(t("unverified"))}</span>`}</td>
      <td style="white-space:nowrap">
        <button class="btn ghost sm" data-vfy="${esc(s.id)}" data-cur="${+s.verified}">${+s.verified ? esc(t("unverify")) : esc(t("verify"))}</button>
        <button class="btn ghost sm" data-edit="${esc(s.id)}">${esc(t("update"))}</button>
      </td>
    </tr>`).join("") || `<tr><td colspan="10" class="hint">${esc(t("no_data"))}</td></tr>`}
    </tbody></table></div>
  </div>`;
  $$("[data-vfy]").forEach(b => b.addEventListener("click", async () => {
    try {
      await api("/admin/sellers/" + b.dataset.vfy, { method: "PUT", body: JSON.stringify({ verified: +b.dataset.cur ? 0 : 1 }) });
      toast(t("updated")); viewSellers();
    } catch (e) { terr(e); }
  }));
  $$(".plSel").forEach(sel => sel.addEventListener("change", async () => {
    try { await api("/admin/sellers/" + sel.dataset.sid, { method: "PUT", body: JSON.stringify({ plan: sel.value }) }); toast(t("updated")); }
    catch (e) { terr(e); }
  }));
  $$("[data-edit]").forEach(b => b.addEventListener("click", () => {
    const s = sellers.find(x => x.id === b.dataset.edit);
    if (s) sellerModal(s);
  }));
  $("#sNew").onclick = () => sellerModal(null);
}
async function sellerModal(s) {
  const isNew = !s;
  s = s || { id: "", name: "", type: "seller", city: "", rating: 4.5, ret: 90, verified: 0, since_year: new Date().getFullYear(), resp: 90, plan: "free", spec: "" };
  modal(`
  <h3>${isNew ? esc(t("add_seller")) : esc(t("edit_seller"))} <span class="mono">${esc(s.id)}</span></h3>
  ${isNew ? `<label><span>ID</span><input id="smId" placeholder="s16" value=""></label>` : ""}
  <label><span>${esc(t("name"))} *</span><input id="smName" value="${esc(s.name)}"></label>
  <div class="grid2">
    <label><span>${esc(t("city"))}</span><input id="smCity" value="${esc(s.city || "")}"></label>
    <label><span>${esc(t("type"))}</span><input id="smType" value="${esc(s.type || "")}" placeholder="seller / distributor"></label>
  </div>
  <div class="grid2">
    <label><span>${esc(t("rating"))}</span><input id="smRating" type="number" step="0.1" min="1" max="5" value="${esc(s.rating)}"></label>
    <label><span>${esc(t("plan"))}</span><select id="smPlan">${["free", "silver", "gold", "platinum"].map(p => `<option ${s.plan === p ? "selected" : ""}>${p}</option>`).join("")}</select></label>
  </div>
  <div class="grid2">
    <label><span>${esc(t("resp"))}</span><input id="smResp" type="number" value="${esc(s.resp ?? 90)}"></label>
    <label><span>${esc(t("since"))}</span><input id="smSince" type="number" value="${esc(s.since_year ?? "")}"></label>
  </div>
  <label><span>${esc(t("spec"))}</span><input id="smSpec" value="${esc(s.spec || "")}"></label>
  <label class="chk"><input type="checkbox" id="smVfy" ${+s.verified ? "checked" : ""} style="width:auto;accent-color:var(--acc)"> ${esc(t("verified"))}</label>
  <div class="err" id="smErr"></div>
  <div style="display:flex;gap:8px;justify-content:flex-end">
    <button class="btn ghost" id="smCancel">${esc(t("close"))}</button>
    <button class="btn" id="smSave">${esc(t("save"))}</button>
  </div>`, () => {
    $("#smCancel").onclick = () => closeModal();
    $("#smSave").onclick = async () => {
      const body = {
        id: isNew ? $("#smId").value.trim() : s.id,
        name: $("#smName").value.trim(), city: $("#smCity").value.trim(), type: $("#smType").value.trim(),
        rating: +$("#smRating").value || 4.5, plan: $("#smPlan").value,
        resp: +$("#smResp").value || 90, since_year: +$("#smSince").value || new Date().getFullYear(),
        spec: $("#smSpec").value.trim(), verified: $("#smVfy").checked ? 1 : 0,
      };
      if (!body.name) { $("#smErr").textContent = t("required_fields"); return; }
      try {
        await api("/admin/sellers", { method: "POST", body: JSON.stringify(body) });
        toast(t("saved")); closeModal(); SELLERS_CACHE = null; viewSellers();
      } catch (e) { $("#smErr").textContent = e.message; }
    };
  });
}

/* =================== COUPONS =================== */
async function viewCoupons() {
  const { coupons } = await api("/admin/coupons");
  const soon = c => c.valid_to && (new Date(String(c.valid_to).replace(" ", "T")).getTime() - Date.now()) < 7 * 86400 * 1000 && +c.is_active;
  $("#main").innerHTML = `
  <div class="card panel">
    <div class="toolbar">
      <span class="hint">${coupons.length} · ${esc(t("coupons_t"))}</span>
      <div class="sp"></div>
      <button class="btn" id="cNew">+ ${esc(t("new_coupon"))}</button>
    </div>
    <div class="tbl-wrap"><table><thead><tr>
      <th>${esc(t("code"))}</th><th>${esc(t("value"))}</th><th>${esc(t("min_order"))}</th>
      <th>${esc(t("used"))}</th><th>${esc(t("valid_from"))}</th><th>${esc(t("valid_to"))}</th>
      <th>${esc(t("status"))}</th><th></th>
    </tr></thead><tbody>
    ${coupons.map(c => `<tr>
      <td class="mono"><b>${esc(c.code)}</b><br><span class="hint">${esc(c.label_en || "")}</span></td>
      <td>${c.pct ? `<b>${c.pct}%</b>${c.cap ? ` <span class="hint">(max ${inr(c.cap)})</span>` : ""}` : c.flat ? `<b>${inr(c.flat)}</b>` : (+(c.free_ship) ? esc(t("off_ship")) : "—")}</td>
      <td>${inr(c.min_order)}</td>
      <td>${c.used_count}${c.usage_limit ? "/" + c.usage_limit : ""}</td>
      <td class="hint">${esc(c.valid_from || "—")}</td>
      <td>${c.valid_to ? esc(c.valid_to) + (soon(c) ? ' <span class="pill warnp">≤7d</span>' : "") : "—"}</td>
      <td>${+c.is_active ? `<span class="pill on">${esc(t("active"))}</span>` : `<span class="pill off">${esc(t("inactive"))}</span>`}</td>
      <td style="white-space:nowrap">
        <button class="btn ghost sm" data-edit='${esc(JSON.stringify(c))}'>${esc(t("update"))}</button>
        <button class="btn ${+c.is_active ? "bad" : "ok"} sm" data-tgl="${esc(c.code)}" data-cur="${+c.is_active}">${+c.is_active ? esc(t("deactivate")) : esc(t("activate"))}</button>
      </td>
    </tr>`).join("") || `<tr><td colspan="8" class="hint">${esc(t("no_data"))}</td></tr>`}
    </tbody></table></div>
  </div>`;
  $("#cNew").onclick = () => couponModal(null);
  $$("[data-tgl]").forEach(b => b.addEventListener("click", async () => {
    try {
      await api("/admin/coupons", { method: "POST", body: JSON.stringify({ code: b.dataset.tgl, is_active: +b.dataset.cur ? 0 : 1 }) });
      toast(t("updated")); viewCoupons();
    } catch (e) { terr(e); }
  }));
  $$("[data-edit]").forEach(b => b.addEventListener("click", () => couponModal(JSON.parse(b.dataset.edit))));
}
function couponModal(c) {
  const isNew = !c;
  c = c || { code: "", pct: "", flat: "", free_ship: 0, cap: "", min_order: 0, label_en: "", label_hi: "", label_mr: "", valid_from: "", valid_to: "", usage_limit: "", is_active: 1 };
  const type = c.pct ? "pct" : c.flat ? "flat" : +(c.free_ship) ? "ship" : "pct";
  const dval = v => v ? String(v).slice(0, 10) : "";
  modal(`
  <h3>${isNew ? esc(t("new_coupon")) : esc(t("edit_coupon"))} <span class="mono">${esc(c.code)}</span></h3>
  <div class="grid2">
    <label><span>${esc(t("code"))} *</span><input id="cmCode" value="${esc(c.code)}" placeholder="DIWALI25" ${isNew ? "" : "readonly"} style="${isNew ? "" : "background:#F2F5FA"}"></label>
    <label><span>${esc(t("type"))}</span><select id="cmType">
      <option value="pct" ${type === "pct" ? "selected" : ""}>${esc(t("off_pct"))}</option>
      <option value="flat" ${type === "flat" ? "selected" : ""}>${esc(t("off_flat"))}</option>
      <option value="ship" ${type === "ship" ? "selected" : ""}>${esc(t("off_ship"))}</option>
    </select></label>
  </div>
  <div class="grid2">
    <label><span>${esc(t("value"))} (${esc(t("off_pct"))} / ${esc(t("off_flat"))})</span><input id="cmVal" type="number" value="${esc(c.pct ?? c.flat ?? "")}" placeholder="10"></label>
    <label><span>${esc(t("cap"))}</span><input id="cmCap" type="number" value="${esc(c.cap ?? "")}" placeholder="300"></label>
  </div>
  <div class="grid2">
    <label><span>${esc(t("min_order"))}</span><input id="cmMin" type="number" value="${esc(c.min_order ?? 0)}"></label>
    <label><span>${esc(t("usage_limit"))}</span><input id="cmLimit" type="number" value="${esc(c.usage_limit ?? "")}" placeholder="∞"></label>
  </div>
  <div class="grid2">
    <label><span>${esc(t("valid_from"))}</span><input id="cmFrom" type="date" value="${dval(c.valid_from)}"></label>
    <label><span>${esc(t("valid_to"))}</span><input id="cmTo" type="date" value="${dval(c.valid_to)}"></label>
  </div>
  <label><span>${esc(t("label_en"))}</span><input id="cmLen" value="${esc(c.label_en || "")}" placeholder="10% off above ₹999"></label>
  <div class="grid2">
    <label><span>${esc(t("label_hi"))}</span><input id="cmLhi" value="${esc(c.label_hi || "")}"></label>
    <label><span>${esc(t("label_mr"))}</span><input id="cmLmr" value="${esc(c.label_mr || "")}"></label>
  </div>
  <label class="chk"><input type="checkbox" id="cmActive" ${+c.is_active ? "checked" : ""} style="width:auto;accent-color:var(--acc)"> ${esc(t("active"))}</label>
  <div class="err" id="cmErr"></div>
  <div style="display:flex;gap:8px;justify-content:flex-end">
    <button class="btn ghost" id="cmCancel">${esc(t("close"))}</button>
    <button class="btn" id="cmSave">${esc(t("save"))}</button>
  </div>`, () => {
    $("#cmCancel").onclick = () => closeModal();
    $("#cmSave").onclick = async () => {
      const ty = $("#cmType").value;
      const body = {
        code: $("#cmCode").value.trim().toUpperCase(),
        min_order: +$("#cmMin").value || 0,
        label_en: $("#cmLen").value, label_hi: $("#cmLhi").value, label_mr: $("#cmLmr").value,
        valid_from: $("#cmFrom").value, valid_to: $("#cmTo").value,
        usage_limit: $("#cmLimit").value, is_active: $("#cmActive").checked ? 1 : 0,
      };
      if (ty === "pct") { body.pct = +$("#cmVal").value || 0; body.flat = ""; body.free_ship = 0; body.cap = $("#cmCap").value; }
      if (ty === "flat") { body.flat = +$("#cmVal").value || 0; body.pct = ""; body.free_ship = 0; }
      if (ty === "ship") { body.free_ship = 1; body.pct = ""; body.flat = ""; }
      if (!body.code) { $("#cmErr").textContent = t("required_fields"); return; }
      try {
        await api("/admin/coupons", { method: "POST", body: JSON.stringify(body) });
        toast(t("saved")); closeModal(); viewCoupons();
      } catch (e) { $("#cmErr").textContent = e.message; }
    };
  });
}

/* =================== CUSTOMERS =================== */
const CUS_F = { q: "", page: 1 };
async function viewCustomers() {
  const qs = new URLSearchParams();
  if (CUS_F.q) qs.set("q", CUS_F.q);
  qs.set("per_page", 20); qs.set("page", CUS_F.page);
  const { customers, page, pages } = await api("/admin/customers?" + qs.toString());
  $("#main").innerHTML = `
  <div class="card panel">
    <div class="toolbar">
      <input id="cq" placeholder="${esc(t("search_ph"))}" value="${esc(CUS_F.q)}" style="flex:1;min-width:170px">
      <button class="btn" id="cGo">${esc(t("apply"))}</button>
      <div class="sp"></div>
      <button class="btn ghost" id="cCsv">${esc(t("export_csv"))}</button>
    </div>
    <div class="tbl-wrap"><table><thead><tr>
      <th>${esc(t("customer"))}</th><th>${esc(t("nav_orders"))}</th><th>${esc(t("revenue"))}</th>
      <th class="hide-sm">${esc(t("joined"))}</th><th>${esc(t("role"))}</th><th></th>
    </tr></thead><tbody>
    ${customers.map(c => `<tr>
      <td><b>${esc(c.name)}</b><br><span class="hint">${esc(c.email || "")} ${esc(c.phone || "")}</span></td>
      <td>${c.orders_count}</td>
      <td><b>${inr(c.spent)}</b></td>
      <td class="hide-sm">${dShort(c.created_at)}</td>
      <td>${c.role === "admin" ? `<span class="pill shipped">admin</span>` : (+c.is_blocked ? `<span class="pill cancelled">${esc(t("blocked"))}</span>` : `<span class="pill cod">${esc(t("customers_t"))}</span>`)}</td>
      <td style="white-space:nowrap">
        <button class="btn ghost sm" data-view="${c.id}">${esc(t("detail"))}</button>
        ${c.role !== "admin" ? `<button class="btn ${+c.is_blocked ? "ok" : "bad"} sm" data-blk="${c.id}" data-cur="${+c.is_blocked}">${+c.is_blocked ? esc(t("unblock")) : esc(t("block"))}</button>` : ""}
      </td>
    </tr>`).join("") || `<tr><td colspan="6" class="hint">${esc(t("no_data"))}</td></tr>`}
    </tbody></table></div>
    ${pagerHtml(page, pages)}
  </div>`;
  $("#cGo").onclick = () => { CUS_F.q = $("#cq").value.trim(); CUS_F.page = 1; viewCustomers(); };
  $("#cq").addEventListener("keydown", e => { if (e.key === "Enter") $("#cGo").click(); });
  $("#cCsv").onclick = () => dlCsv("customers");
  $("#pgPrev").onclick = () => { CUS_F.page--; viewCustomers(); };
  $("#pgNext").onclick = () => { CUS_F.page++; viewCustomers(); };
  $$("[data-view]").forEach(b => b.addEventListener("click", () => customerModal(b.dataset.view)));
  $$("[data-blk]").forEach(b => b.addEventListener("click", async () => {
    const row = customers.find(x => x.id === b.dataset.blk);
    const msg = +b.dataset.cur ? t("confirm_unblock", { n: row ? row.name : "" }) : t("confirm_block", { n: row ? row.name : "" });
    if (!(await confirmDlg(msg))) return;
    try {
      await api("/admin/customers/" + b.dataset.blk, { method: "PUT", body: JSON.stringify({ is_blocked: +b.dataset.cur ? 0 : 1 }) });
      toast(t("updated")); viewCustomers();
    } catch (e) { terr(e); }
  }));
}
async function customerModal(id) {
  const j = await api("/admin/customers/" + id);
  const u = j.customer, orders = j.orders || [], addrs = j.addresses || [];
  modal(`
  <h3>${esc(u.name)} ${+u.is_blocked ? `<span class="pill cancelled">${esc(t("blocked"))}</span>` : ""}</h3>
  <div class="mh">${esc(u.email || "")} · ${esc(u.phone || "")} · ${esc(t("joined"))} ${dFull(u.created_at)} · ${esc(t("role"))}: ${esc(u.role)}</div>
  <div class="sec-t">${esc(t("addresses"))}</div>
  ${addrs.length ? addrs.map(a => `<div class="ev"><b>${esc(a.name || "")}</b> — ${esc(a.addr || "")}, ${esc(a.city || "")} ${esc(a.pin || "")} ${a.is_default ? "· ★" : ""}</div>`).join("") : `<div class="hint">${esc(t("no_addr"))}</div>`}
  <div class="sec-t">${esc(t("nav_orders"))} · ${orders.length}</div>
  <div class="tbl-wrap"><table style="min-width:0"><thead><tr>
    <th>${esc(t("order"))}</th><th>${esc(t("total"))}</th><th>${esc(t("payment"))}</th><th>${esc(t("status"))}</th><th>${esc(t("placed_on"))}</th>
  </tr></thead><tbody>
  ${orders.map(o => `<tr>
    <td class="mono">${esc(o.id)}</td><td><b>${inr(o.total)}</b></td>
    <td><span class="pill ${esc(o.payment_status)}">${esc(payT(o.payment_status))}</span></td>
    <td><span class="pill ${esc(o.status)}">${esc(stT(o.status))}</span></td>
    <td class="hint">${esc(o.date)}</td>
  </tr>`).join("") || `<tr><td colspan="5" class="hint">${esc(t("no_data"))}</td></tr>`}
  </tbody></table></div>
  <div style="display:flex;justify-content:flex-end;margin-top:14px"><button class="btn ghost" id="cuClose">${esc(t("close"))}</button></div>`, () => {
    $("#cuClose").onclick = () => closeModal();
  }, true);
}

/* =================== SETTINGS =================== */
async function viewSettings() {
  const { settings } = await api("/admin/settings");
  $("#main").innerHTML = `
  <div class="card panel" style="max-width:760px">
    <p class="hint" style="margin-bottom:14px">${esc(t("settings_hint"))}</p>
    <div class="grid2">
      <label><span>${esc(t("s_flat"))}</span><input id="seFlat" type="number" value="${esc(settings.shipping_flat)}"></label>
      <label><span>${esc(t("s_free"))}</span><input id="seFree" type="number" value="${esc(settings.shipping_free_above)}"></label>
    </div>
    <div class="grid2">
      <label><span>${esc(t("s_bulky"))}</span><input id="seBulky" type="number" value="${esc(settings.bulky_fee)}"></label>
      <label><span>${esc(t("s_remote"))}</span><input id="seRemote" type="number" value="${esc(settings.remote_fee)}"></label>
    </div>
    <label><span>${esc(t("s_cod"))}</span><select id="seCod">
      <option value="1" ${settings.cod_enabled !== "0" ? "selected" : ""}>${esc(t("enabled"))}</option>
      <option value="0" ${settings.cod_enabled === "0" ? "selected" : ""}>${esc(t("disabled"))}</option>
    </select></label>
    <div class="grid2">
      <label><span>${esc(t("s_phone"))}</span><input id="sePhone" value="${esc(settings.support_phone || "")}"></label>
      <label><span>${esc(t("s_email"))}</span><input id="seEmail" value="${esc(settings.support_email || "")}"></label>
    </div>
    <label><span>${esc(t("s_notice"))}</span><textarea id="seNotice" rows="2">${esc(settings.store_notice || "")}</textarea></label>
    <div class="err" id="seErr"></div>
    <button class="btn" id="seSave">${esc(t("save"))}</button>
  </div>`;
  $("#seSave").onclick = async () => {
    try {
      await api("/admin/settings", { method: "PUT", body: JSON.stringify({
        shipping_flat: $("#seFlat").value, shipping_free_above: $("#seFree").value,
        bulky_fee: $("#seBulky").value, remote_fee: $("#seRemote").value,
        cod_enabled: $("#seCod").value, support_phone: $("#sePhone").value,
        support_email: $("#seEmail").value, store_notice: $("#seNotice").value,
      }) });
      toast(t("settings_saved"));
    } catch (e) { $("#seErr").textContent = e.message; }
  };
}

/* =================== ACTIVITY LOG =================== */
const LOG_F = { page: 1 };
const ACT_COLOR = a => a.includes("delete") || a.includes("deactivate") || a.includes("block") ? "cancelled"
  : a.includes("create") ? "confirmed" : a.includes("settings") ? "shipped" : "placed";
async function viewLog() {
  const { log, page, pages } = await api("/admin/log?per_page=30&page=" + LOG_F.page);
  $("#main").innerHTML = `
  <div class="card panel">
    <div class="tbl-wrap"><table><thead><tr>
      <th>${esc(t("time"))}</th><th>${esc(t("admin"))}</th><th>${esc(t("action"))}</th>
      <th>${esc(t("entity"))}</th><th>${esc(t("detail"))}</th>
    </tr></thead><tbody>
    ${log.map(l => `<tr>
      <td class="hint" style="white-space:nowrap">${dFull(l.created_at)}</td>
      <td>${esc(l.admin_name || "")}</td>
      <td><span class="pill ${ACT_COLOR(l.action)}">${esc(tAction(l.action))}</span></td>
      <td>${esc(tEntity(l.entity) || "")}<br><span class="mono hint">${esc(l.entity_id || "")}</span></td>
      <td class="hint">${esc(l.detail || "")}</td>
    </tr>`).join("") || `<tr><td colspan="5" class="hint">${esc(t("log_empty"))}</td></tr>`}
    </tbody></table></div>
    ${pagerHtml(page, pages)}
  </div>`;
  $("#pgPrev").onclick = () => { LOG_F.page--; viewLog(); };
  $("#pgNext").onclick = () => { LOG_F.page++; viewLog(); };
}
function tAction(a) { const k = "a_" + a; const v = (I18N[LANG] && I18N[LANG][k]) || I18N.en[k]; return v || a.replace(/_/g, " "); }
function tEntity(e) { const k = "ent_" + e; const v = (I18N[LANG] && I18N[LANG][k]) || I18N.en[k]; return v || e || ""; }

async function viewAdminReturns(status = "", page = 1) {
  const data = await api("/admin/returns?" + new URLSearchParams({status, page}));
  const statuses = ["requested","approved","received","refunded","rejected","closed"];
  const refundLabel = {en: "Refund recorded by dealer", hi: "डीलर द्वारा दर्ज रिफंड", mr: "विक्रेत्याने नोंदवलेला परतावा"}[LANG];
  $("#main").innerHTML = `<div class="card panel"><label>${esc(t("status"))}
    <select id="returnStatus"><option value="">${esc(t("all"))}</option>
    ${statuses.map(s => `<option value="${s}" ${s === status ? "selected" : ""}>${esc(s)}</option>`).join("")}</select></label>
    <div class="tbl-wrap"><table><thead><tr><th>${esc(t("order"))}</th><th>${esc(t("items"))}</th><th>${esc(t("nav_sellers"))}</th>
    <th>${esc(t("status"))}</th><th>${esc(t("detail"))}</th><th>${esc(refundLabel)}</th></tr></thead><tbody>
    ${data.cases.map(c => `<tr><td><button class="btn ghost sm" data-case-order="${esc(c.order_no)}">${esc(c.order_no)}</button></td>
      <td>${esc(c.part_name)} × ${Number(c.qty)}</td><td>${esc(c.seller_id)}</td><td>${esc(c.kind)} · ${esc(c.status)}</td>
      <td>${esc(c.reason)}</td><td>${c.refund == null ? "—" : inr(c.refund)}</td></tr>`).join("") || `<tr><td colspan="6">${esc(t("no_data"))}</td></tr>`}
    </tbody></table></div>${pagerHtml(data.page,data.pages)}</div>`;
  $("#returnStatus").onchange = e => viewAdminReturns(e.target.value);
  $("#pgPrev").onclick = () => viewAdminReturns(status, page - 1);
  $("#pgNext").onclick = () => viewAdminReturns(status, page + 1);
  $$("[data-case-order]").forEach(button => button.onclick = () => openOrderModal(button.dataset.caseOrder));
}

async function viewCatalogueReview(status = "pending", page = 1) {
  const {offers, pages} = await api("/admin/catalogue-review?" + new URLSearchParams({status,page}));
  const words = {
    en: ["Pending","Approved","Rejected","Paused","Approve","Reject","Pause","Decision reason","Fitment unspecified"],
    hi: ["लंबित","स्वीकृत","अस्वीकृत","स्थगित","स्वीकार करें","अस्वीकार करें","रोकें","कारण","फिटमेंट उपलब्ध नहीं"],
    mr: ["प्रलंबित","मंजूर","नामंजूर","स्थगित","मंजूर करा","नाकारा","थांबवा","कारण","फिटमेंट उपलब्ध नाही"]
  }[LANG];
  const states = ["pending","approved","rejected","paused"];
  const actions = status === "pending" ? ["approved","rejected"] : status === "approved" ? ["paused"] : ["approved"];
  $("#main").innerHTML = `<section class="card panel"><label>${esc(t("status"))}
    <select id="reviewStatus">${states.map((s,i) => `<option value="${s}" ${s===status?"selected":""}>${esc(words[i])}</option>`).join("")}</select></label>
    <div class="tbl-wrap"><table><thead><tr><th>${esc(t("items"))}</th><th>${esc(t("nav_sellers"))}</th>
    <th>${esc(t("price"))}</th><th>${esc(t("actions"))}</th></tr></thead><tbody>
    ${offers.map(o => `<tr data-offer="${Number(o.id)}"><td><b>${esc(o.name)}</b> · ${esc(o.cond)}<br>${esc(o.oem || o.part_id)}
    <br>${esc(o.fitment.map(f => f.brand+" "+f.model).join(", ") || words[8])}</td>
    <td>${esc(o.dealer)}<br>${esc(t(Number(o.verified)?"verified":"unverified"))}</td>
    <td>${inr(o.price)}<br>${esc(t("stock"))} · ${Number(o.stock)}</td>
    <td>${esc(o.review_reason)}<input aria-label="${esc(words[7])}" placeholder="${esc(words[7])}" maxlength="300">
    ${actions.map(a=>`<button class="btn ghost sm" data-review="${a}">${esc(words[{approved:4,rejected:5,paused:6}[a]])}</button>`).join("")}</td></tr>`).join("") || `<tr><td colspan="4">${esc(t("no_data"))}</td></tr>`}</tbody></table></div>
    ${pagerHtml(page,pages)}<div id="reviewError" role="alert"></div></section>`;
  $("#reviewStatus").onchange = e => viewCatalogueReview(e.target.value);
  $("#pgPrev").onclick = () => viewCatalogueReview(status,page-1);
  $("#pgNext").onclick = () => viewCatalogueReview(status,page+1);
  $$("[data-review]").forEach(button => button.onclick = async () => {
    const row = button.closest("tr");
    button.disabled = true;
    try {
      await api("/admin/catalogue-review",{method:"POST",body:JSON.stringify({
        id:Number(row.dataset.offer),previous:status,status:button.dataset.review,reason:row.querySelector("input").value
      })});
      await viewCatalogueReview(status,page);
    } catch (error) { $("#reviewError").textContent = error.message; }
    finally { button.disabled = false; }
  });
}
