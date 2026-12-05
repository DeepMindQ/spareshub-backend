/* Fixit Drive Admin — vanilla JS SPA (no dependencies) */
"use strict";
const $ = s => document.querySelector(s);
const $$ = s => Array.from(document.querySelectorAll(s));
const esc = s => String(s == null ? "" : s).replace(/[&<>"']/g, c => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
const inr = n => "₹" + Math.round(+n || 0).toLocaleString("en-IN");

let TOKEN = localStorage.getItem("fd_admin_token") || "";
let ME = null;
const API = "../api";

async function api(path, opts = {}) {
  const res = await fetch(API + path, Object.assign({
    headers: { "Content-Type": "application/json", ...(TOKEN ? { Authorization: "Bearer " + TOKEN } : {}) },
  }, opts));
  const j = await res.json().catch(() => ({ ok: false, error: "bad_response" }));
  if (!res.ok && (res.status === 401 || j.error === "unauthorized")) { logout(); throw new Error("unauthorized"); }
  if (!j.ok && j.error) throw new Error(j.error);
  return j;
}

/* ---------- auth ---------- */
$("#loginForm").addEventListener("submit", async e => {
  e.preventDefault();
  $("#liErr").textContent = "";
  try {
    const j = await api("/auth/login", { method: "POST", body: JSON.stringify({ login: $("#liEmail").value.trim(), password: $("#liPass").value }) });
    if (j.user.role !== "admin") { $("#liErr").textContent = "This account is not an admin."; return; }
    TOKEN = j.token; ME = j.user;
    localStorage.setItem("fd_admin_token", TOKEN);
    enter();
  } catch (err) { $("#liErr").textContent = err.message === "bad_credentials" ? "Wrong email or password." : ("Sign-in failed: " + err.message); }
});
function logout() { TOKEN = ""; ME = null; localStorage.removeItem("fd_admin_token"); $("#app").style.display = "none"; $("#login").style.display = "flex"; }
$("#btnLogout").addEventListener("click", logout);
$("#btnPass").addEventListener("click", () => modal(`
  <h3>Change my password</h3>
  <label><span>Current password</span><input id="pwCur" type="password"></label>
  <label><span>New password (min 8 chars)</span><input id="pwNew" type="password"></label>
  <div class="err" id="pwErr"></div>
  <button class="btn" id="pwSave">Save</button>`, () => {
  $("#pwSave").onclick = async () => {
    try {
      await api("/me", { method: "PUT", body: JSON.stringify({ current_password: $("#pwCur").value, password: $("#pwNew").value }) });
      closeModal(); alert("Password updated.");
    } catch (e) { $("#pwErr").textContent = e.message; }
  };
}));

async function enter() {
  $("#login").style.display = "none";
  $("#app").style.display = "block";
  $("#whoName").textContent = (ME ? ME.name : "Admin") + " · " + (ME ? ME.email : "");
  load("dash");
}

/* ---------- tabs ---------- */
$("#tabs").addEventListener("click", e => {
  const b = e.target.closest("button"); if (!b) return;
  $$("#tabs button").forEach(x => x.classList.toggle("on", x === b));
  load(b.dataset.t);
});
let TAB = "dash";
async function load(tab) {
  TAB = tab;
  $("#main").innerHTML = '<p class="hint">Loading…</p>';
  try {
    if (tab === "dash") await viewDash();
    else if (tab === "orders") await viewOrders();
    else if (tab === "products") await viewProducts();
    else if (tab === "sellers") await viewSellers();
    else if (tab === "coupons") await viewCoupons();
    else if (tab === "customers") await viewCustomers();
  } catch (e) { $("#main").innerHTML = `<div class="panel"><div class="err">Error: ${esc(e.message)}</div></div>`; }
}

/* ---------- dashboard ---------- */
async function viewDash() {
  const { stats: s } = await api("/admin/stats");
  $("#main").innerHTML = `
  <div class="cards">
    <div class="card"><div class="k">Paid revenue</div><div class="v ok">${inr(s.revenue_paid)}</div></div>
    <div class="card"><div class="k">COD to collect</div><div class="v">${inr(s.revenue_cod)}</div></div>
    <div class="card"><div class="k">Orders</div><div class="v">${s.orders_total}</div></div>
    <div class="card"><div class="k">In progress</div><div class="v acc">${s.orders_pending}</div></div>
    <div class="card"><div class="k">Shipped</div><div class="v">${s.orders_shipped}</div></div>
    <div class="card"><div class="k">Delivered</div><div class="v ok">${s.orders_delivered}</div></div>
    <div class="card"><div class="k">Customers</div><div class="v">${s.customers}</div></div>
    <div class="card"><div class="k">Active parts</div><div class="v">${s.parts_active}</div></div>
    <div class="card"><div class="k">Out of stock</div><div class="v ${s.parts_out_of_stock ? "bad" : ""}">${s.parts_out_of_stock}</div></div>
  </div>
  <div class="panel"><h2>Recent orders</h2><table><thead><tr><th>Order</th><th>Customer</th><th>Total</th><th>Payment</th><th>Status</th><th>Placed</th></tr></thead><tbody>
    ${s.recent_orders.map(o => `<tr class="ord" data-id="${esc(o.order_no)}" style="cursor:pointer"><td class="mono">${esc(o.order_no)}</td><td>${esc(o.customer_name)}</td><td><b>${inr(o.total)}</b></td><td><span class="pill ${o.payment_status}">${o.payment_status}</span> <span class="pill cod">${esc(o.payment_method)}</span></td><td><span class="pill ${o.order_status}">${o.order_status}</span></td><td class="hint">${esc(o.created_at)}</td></tr>`).join("") || '<tr><td colspan="6" class="hint">No orders yet.</td></tr>'}
  </tbody></table></div>
  <div class="row" style="align-items:start">
    <div class="panel"><h2>Low stock (≤ 5)</h2><table><thead><tr><th>Part</th><th>Seller</th><th>Cond</th><th>Stock</th></tr></thead><tbody>
      ${s.low_stock.map(l => `<tr class="lowstock"><td>${esc(l.name)}</td><td>${esc(l.seller_name || l.seller_id)}<br><span class="mono hint">${esc(l.seller_id)}</span></td><td>${esc(l.cond)}</td><td><b>${l.stock}</b></td></tr>`).join("") || '<tr><td colspan="4" class="hint">All stocked up.</td></tr>'}
    </tbody></table></div>
    <div class="panel"><h2>Top selling parts</h2><table><thead><tr><th>Part</th><th>Qty</th><th>Revenue</th></tr></thead><tbody>
      ${s.top_parts.map(p => `<tr><td>${esc(p.part_name)}<br><span class="mono hint">${esc(p.part_id)}</span></td><td>${p.sold}</td><td>${inr(p.revenue)}</td></tr>`).join("") || '<tr><td colspan="3" class="hint">No sales yet.</td></tr>'}
    </tbody></table></div>
  </div>`;
  $$(".ord").forEach(r => r.addEventListener("click", () => orderModal(r.dataset.id)));
}

/* ---------- orders ---------- */
const STATUSES = ["placed", "confirmed", "packed", "shipped", "delivered", "cancelled"];
async function viewOrders(f = {}) {
  const q = new URLSearchParams(f).toString();
  const { orders } = await api("/admin/orders" + (q ? "?" + q : ""));
  $("#main").innerHTML = `
  <div class="toolbar">
    <input id="oq" placeholder="Search order / name / phone" value="${esc(f.q || "")}" style="flex:1;min-width:200px">
    <select id="ost"><option value="">All statuses</option>${STATUSES.map(s => `<option ${f.status === s ? "selected" : ""}>${s}</option>`).join("")}</select>
    <button class="btn" id="oGo">Filter</button>
  </div>
  <div class="panel"><table><thead><tr><th>Order</th><th>Customer</th><th>Items</th><th>Total</th><th>Payment</th><th>Status</th><th>Placed</th><th></th></tr></thead><tbody>
  ${orders.map(o => `<tr>
    <td class="mono" style="cursor:pointer" data-id="${esc(o.id)}" title="Open">${esc(o.id)}</td>
    <td>${esc(o.customer_name || "")}<br><span class="hint">${esc(o.phone || "")}</span></td>
    <td class="hint">${o.items.length} item${o.items.length > 1 ? "s" : ""}</td>
    <td><b>${inr(o.total)}</b></td>
    <td><span class="pill ${o.payment_status}">${o.payment_status}</span><br><span class="pill cod">${esc(o.pay)}</span></td>
    <td><select data-oid="${esc(o.id)}" class="stSel">${STATUSES.map(s => `<option ${o.status_label === s ? "selected" : ""}>${s}</option>`).join("")}</select></td>
    <td class="hint">${esc(o.date)}</td>
    <td><button class="btn ghost sm" data-view="${esc(o.id)}">View</button></td>
  </tr>`).join("") || '<tr><td colspan="8" class="hint">No orders found.</td></tr>'}
  </tbody></table></div>`;
  $("#oGo").onclick = () => { const f2 = {}; if ($("#oq").value) f2.q = $("#oq").value; if ($("#ost").value) f2.status = $("#ost").value; viewOrders(f2); };
  $("#oq").addEventListener("keydown", e => { if (e.key === "Enter") $("#oGo").click(); });
  $$(".stSel").forEach(sel => sel.addEventListener("change", async () => {
    try { await api("/admin/orders/" + sel.dataset.oid, { method: "PUT", body: JSON.stringify({ order_status: sel.value }) }); } catch (e) { alert(e.message); }
  }));
  $$("[data-view]").forEach(b => b.addEventListener("click", () => orderModal(b.dataset.view)));
}

async function orderModal(orderNo) {
  const { order: o } = await api("/orders/" + encodeURIComponent(orderNo)).catch(() => ({ order: null }));
  if (!o) { const j = await api("/admin/orders?q=" + encodeURIComponent(orderNo)); if (!j.orders.length) return; return orderModalFull(j.orders[0]); }
  orderModalFull(o);
}
function orderModalFull(o) {
  modal(`
  <h3>Order ${esc(o.id)}</h3>
  <p class="hint" style="margin-bottom:12px">Placed ${esc(o.date)} · Payment <span class="pill ${o.payment_status}">${esc(o.payment_status)}</span> <span class="pill cod">${esc(o.pay)}</span></p>
  <div class="items-list"><ul>${o.items.map(it => `<li><b>${esc(it.name)}</b> × ${it.q} — ${esc(it.seller_name || it.seller)} (${esc(it.cond)}) — ${inr(it.price * it.q)}</li>`).join("")}</ul></div>
  <table style="margin:14px 0"><tr><td class="hint">Subtotal</td><td>${inr(o.subtotal)}</td></tr>
  <tr><td class="hint">Discount ${o.coupon ? "(" + esc(o.coupon) + ")" : ""}</td><td>−${inr(o.discount)}</td></tr>
  <tr><td class="hint">Shipping</td><td>${inr(o.fee + o.remote_fee)}</td></tr>
  <tr><td><b>Total</b></td><td><b>${inr(o.total)}</b></td></tr></table>
  ${o.addr ? `<p class="hint">${esc(o.addr.name)} · ${esc(o.addr.phone)}<br>${esc(o.addr.addr)}, ${esc(o.addr.city)} ${esc(o.addr.pin)}${o.addr.state ? ", " + esc(o.addr.state) : ""}</p>` : ""}
  ${o.veh ? `<p class="hint">Vehicle: ${esc(o.veh)}</p>` : ""}
  <h2 style="margin-top:16px">Timeline</h2>
  ${(o.events || []).map(ev => `<div class="ev"><b>${esc(ev.status)}</b> — ${esc(ev.note || "")} <span class="hint">· ${esc(ev.at)}</span></div>`).join("")}
  <div style="margin-top:16px;display:flex;gap:8px">
    <select id="omStatus">${STATUSES.map(s => `<option ${o.status_label === s ? "selected" : ""}>${s}</option>`).join("")}</select>
    <button class="btn" id="omSave">Update status</button>
  </div>`, () => {
    $("#omSave").onclick = async () => {
      try { await api("/admin/orders/" + o.oid, { method: "PUT", body: JSON.stringify({ order_status: $("#omStatus").value }) }); closeModal(); load(TAB); }
      catch (e) { alert(e.message); }
    };
  });
}

/* ---------- products ---------- */
async function viewProducts(f = {}) {
  const q = new URLSearchParams(f).toString();
  const { products } = await api("/admin/products" + (q ? "?" + q : ""));
  $("#main").innerHTML = `
  <div class="toolbar">
    <input id="pq" placeholder="Search id / name / brand / OEM" value="${esc(f.q || "")}" style="flex:1;min-width:200px">
    <button class="btn" id="pGo">Search</button>
    <button class="btn" id="pNew" style="background:var(--ok)">+ New product</button>
  </div>
  <div class="panel"><table><thead><tr><th>ID</th><th>Name</th><th>Brand</th><th>Category</th><th>From</th><th>Stock</th><th>Offers</th><th>Active</th><th></th></tr></thead><tbody>
  ${products.map(p => `<tr>
    <td class="mono">${esc(p.id)}</td><td>${esc(p.name)}<br><span class="mono hint">${esc(p.oem || "")}</span></td>
    <td>${esc(p.brand || "")}</td><td>${esc(p.cat || "")}</td>
    <td>${p.from_price != null ? inr(p.from_price) : "—"}</td>
    <td>${p.stock_total ?? 0}</td><td>${p.offers_count ?? 0}</td>
    <td>${+p.is_active ? '<span class="pill confirmed">yes</span>' : '<span class="pill failed">no</span>'}</td>
    <td style="white-space:nowrap"><button class="btn ghost sm" data-edit='${esc(JSON.stringify({ id: p.id, name: p.name, brand: p.brand, cat: p.cat, oem: p.oem, price: p.from_price, mrp: p.mrp, descr: p.descr, img: p.img, warranty: p.warranty, deal: p.deal, is_active: p.is_active }))}'>Edit</button>
    <button class="btn bad sm" data-del="${esc(p.id)}">✕</button></td>
  </tr>`).join("") || '<tr><td colspan="9" class="hint">No products.</td></tr>'}
  </tbody></table></div>`;
  $("#pGo").onclick = () => viewProducts($("#pq").value ? { q: $("#pq").value } : {});
  $("#pq").addEventListener("keydown", e => { if (e.key === "Enter") $("#pGo").click(); });
  $("#pNew").onclick = () => productModal(null);
  $$("[data-edit]").forEach(b => b.addEventListener("click", () => productModal(JSON.parse(b.dataset.edit))));
  $$("[data-del]").forEach(b => b.addEventListener("click", async () => {
    if (!confirm("Deactivate " + b.dataset.del + " (hides it from the store)?")) return;
    try { await api("/admin/products/" + b.dataset.del, { method: "DELETE" }); load(TAB); } catch (e) { alert(e.message); }
  }));
}

function productModal(p) {
  const isNew = !p;
  p = p || { id: "", name: "", brand: "", cat: "", oem: "", price: "", mrp: "", descr: "", img: "", warranty: "", deal: "", is_active: 1 };
  modal(`
  <h3>${isNew ? "New product" : "Edit " + esc(p.id)}</h3>
  ${isNew ? `<label><span>ID (e.g. P200)</span><input id="pmId" value="${esc(p.id)}"></label>` : ""}
  <label><span>Name *</span><input id="pmName" value="${esc(p.name)}"></label>
  <div class="row">
    <label><span>Part brand</span><input id="pmBrand" value="${esc(p.brand)}"></label>
    <label><span>Category id</span><input id="pmCat" value="${esc(p.cat)}" placeholder="brakes, filters, engine…"></label>
  </div>
  <div class="row">
    <label><span>Price (₹) *</span><input id="pmPrice" type="number" value="${esc(p.price)}"></label>
    <label><span>MRP (₹)</span><input id="pmMrp" type="number" value="${esc(p.mrp)}"></label>
  </div>
  <div class="row">
    <label><span>OEM number</span><input id="pmOem" value="${esc(p.oem)}"></label>
    <label><span>Image code (img/….jpg)</span><input id="pmImg" value="${esc(p.img)}"></label>
  </div>
  <div class="row">
    <label><span>Warranty</span><input id="pmWty" value="${esc(p.warranty)}" placeholder="6 months"></label>
    <label><span>Deal % (blank = none)</span><input id="pmDeal" type="number" value="${esc(p.deal)}"></label>
  </div>
  <label><span>Description</span><textarea id="pmDesc" rows="3">${esc(p.descr)}</textarea></label>
  ${isNew ? `<div class="row">
    <label><span>First offer — seller id</span><input id="pmSeller" value="s1"></label>
    <label><span>Offer stock</span><input id="pmStock" type="number" value="10"></label>
  </div>` : ""}
  <label class="hint" style="display:flex;gap:8px;align-items:center"><input type="checkbox" id="pmActive" style="width:auto" ${+p.is_active ? "checked" : ""}> Active (visible in store)</label>
  <div class="err" id="pmErr"></div>
  <button class="btn" id="pmSave">Save</button>`, () => {
    $("#pmSave").onclick = async () => {
      const body = {
        id: $("#pmId") ? $("#pmId").value.trim() : p.id,
        name: $("#pmName").value, brand: $("#pmBrand").value, cat: $("#pmCat").value,
        oem: $("#pmOem").value, price: +$("#pmPrice").value || 0, mrp: +$("#pmMrp").value || 0,
        descr: $("#pmDesc").value, img: $("#pmImg").value, warranty: $("#pmWty").value,
        deal: $("#pmDeal").value, is_active: $("#pmActive").checked ? 1 : 0,
      };
      if (isNew && $("#pmSeller")) body.offer = { seller: $("#pmSeller").value.trim() || "s1", cond: "OES", price: body.price, stock: +$("#pmStock").value || 0 };
      if (!body.name || !body.price) { $("#pmErr").textContent = "Name and price are required."; return; }
      try {
        await api(isNew ? "/admin/products" : "/admin/products/" + encodeURIComponent(p.id), { method: isNew ? "POST" : "PUT", body: JSON.stringify(body) });
        closeModal(); load(TAB);
      } catch (e) { $("#pmErr").textContent = e.message; }
    };
  });
}

/* ---------- sellers ---------- */
async function viewSellers() {
  const { sellers } = await api("/admin/sellers");
  $("#main").innerHTML = `<div class="panel"><h2>Marketplace sellers</h2>
  <table><thead><tr><th>ID</th><th>Name</th><th>City</th><th>Type</th><th>Rating</th><th>Plan</th><th>Verified</th><th></th></tr></thead><tbody>
  ${sellers.map(s => `<tr><td class="mono">${esc(s.id)}</td><td>${esc(s.name)}</td><td>${esc(s.city || "")}</td><td class="hint">${esc(s.type || "")}</td>
    <td>${s.rating}★</td><td>${esc(s.plan || "")}</td>
    <td>${+s.verified ? '<span class="pill confirmed">verified</span>' : '<span class="pill failed">unverified</span>'}</td>
    <td><button class="btn ghost sm" data-sid="${esc(s.id)}" data-v="${+s.verified ? 0 : 1}">${+s.verified ? "Unverify" : "Verify"}</button></td></tr>`).join("")}
  </tbody></table></div>`;
  $$("[data-sid]").forEach(b => b.addEventListener("click", async () => {
    try { await api("/admin/sellers/" + b.dataset.sid, { method: "PUT", body: JSON.stringify({ verified: b.dataset.v === "1" }) }); load(TAB); } catch (e) { alert(e.message); }
  }));
}

/* ---------- coupons ---------- */
async function viewCoupons() {
  const { coupons } = await api("/admin/coupons");
  $("#main").innerHTML = `
  <div class="panel"><h2>Create coupon</h2>
  <div class="row">
    <label><span>Code *</span><input id="cCode" placeholder="DIWALI25"></label>
    <label><span>Type</span><select id="cType"><option value="pct">% off</option><option value="flat">₹ flat off</option><option value="ship">Free shipping</option></select></label>
  </div>
  <div class="row">
    <label><span>Value (10 = 10%)</span><input id="cVal" type="number" placeholder="10"></label>
    <label><span>Max discount ₹ (for %)</span><input id="cCap" type="number" placeholder="300"></label>
  </div>
  <div class="row">
    <label><span>Min order ₹</span><input id="cMin" type="number" value="0"></label>
    <label><span>Label (EN)</span><input id="cLbl" placeholder="10% off above ₹999"></label>
  </div>
  <div class="err" id="cErr"></div>
  <button class="btn" id="cSave">Create</button></div>
  <div class="panel"><h2>Active coupons</h2><table><thead><tr><th>Code</th><th>Discount</th><th>Min order</th><th>Used</th><th>Active</th></tr></thead><tbody>
  ${coupons.map(c => `<tr><td class="mono"><b>${esc(c.code)}</b></td>
    <td>${c.pct ? c.pct + "% (max " + inr(c.cap) + ")" : c.flat ? inr(c.flat) + " flat" : "Free shipping"}</td>
    <td>${inr(c.min_order)}</td><td>${c.used_count}${c.usage_limit ? "/" + c.usage_limit : ""}</td>
    <td>${+c.is_active ? '<span class="pill confirmed">yes</span>' : '<span class="pill failed">no</span>'}</td></tr>`).join("")}
  </tbody></table></div>`;
  $("#cSave").onclick = async () => {
    const t = $("#cType").value;
    const body = { code: $("#cCode").value.trim().toUpperCase(), min_order: +$("#cMin").value || 0, label_en: $("#cLbl").value, is_active: 1 };
    if (t === "pct") { body.pct = +$("#cVal").value; body.cap = +$("#cCap").value || null; }
    if (t === "flat") body.flat = +$("#cVal").value;
    if (t === "ship") body.free_ship = 1;
    try { await api("/admin/coupons", { method: "POST", body: JSON.stringify(body) }); load(TAB); }
    catch (e) { $("#cErr").textContent = e.message; }
  };
}

/* ---------- customers ---------- */
async function viewCustomers() {
  const { customers } = await api("/admin/customers");
  $("#main").innerHTML = `<div class="panel"><h2>Customers</h2>
  <table><thead><tr><th>Name</th><th>Contact</th><th>Orders</th><th>Spent (paid)</th><th>Joined</th><th>Role</th></tr></thead><tbody>
  ${customers.map(c => `<tr><td>${esc(c.name)}</td><td>${esc(c.email || "")}<br><span class="hint">${esc(c.phone || "")}</span></td>
    <td>${c.orders_count}</td><td>${inr(c.spent)}</td><td class="hint">${esc(c.created_at)}</td>
    <td>${c.role === "admin" ? '<span class="pill shipped">admin</span>' : '<span class="pill cod">customer</span>'}</td></tr>`).join("")}
  </tbody></table></div>`;
}

/* ---------- modal ---------- */
function modal(html, wire) {
  $("#modalRoot").innerHTML = `<div class="modal-bk" id="mbk"><div class="modal">${html}</div></div>`;
  $("#mbk").addEventListener("click", e => { if (e.target.id === "mbk") closeModal(); });
  if (wire) wire();
}
function closeModal() { $("#modalRoot").innerHTML = ""; }
document.addEventListener("keydown", e => { if (e.key === "Escape") closeModal(); });

/* ---------- boot ---------- */
(async function boot() {
  if (TOKEN) {
    try { const j = await api("/me"); if (j.user.role === "admin") { ME = j.user; enter(); return; } } catch (e) {}
    logout();
  }
})();
