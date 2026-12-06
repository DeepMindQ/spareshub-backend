/* Fixit Drive v3 — core engine: state, router, i18n, search, fitment, cart, animations. */
"use strict";

/* ---------------- state ---------------- */
const LS_KEY = "fixitdrive_v3";
const DEFAULT_STATE = {
  lang: "en", role: "buyer",
  veh: null, vehicles: [],
  cart: [], wish: [], cmp: [],
  orders: [], rfqs: [], tickets: [], reviews: {},
  fitFails: [], pin: "411001",
  co: { step: 1, phone: "", otpOk: false, addr: null, pay: "upi", wa: true, notif: true },
  coupon: null, chat: [], ribbon: true,
  sellerPlan: "pro", ads: { budget: 500, cpc: 12 }, wsExGst: true,
  adminTab: "daily", sellerTab: "dash",
};
let S = loadState();
function loadState() {
  try {
    const raw = JSON.parse(localStorage.getItem(LS_KEY) || "null");
    if (raw && raw.v3) return Object.assign({}, DEFAULT_STATE, raw.s, { co: Object.assign({}, DEFAULT_STATE.co, raw.s.co || {}) });
  } catch (e) {}
  const s = JSON.parse(JSON.stringify(DEFAULT_STATE));
  // seed orders
  DB.seeds.orders.forEach(o => s.orders.push(o));
  return s;
}
function save() {
  try { localStorage.setItem(LS_KEY, JSON.stringify({ v3: true, s: S })); } catch (e) {}
}
function resetDemo() { localStorage.removeItem(LS_KEY); location.hash = "#/home"; location.reload(); }

/* ---------------- i18n ---------------- */
function t(k) {
  const L = DB.i18n[S.lang] || DB.i18n.en;
  return L[k] || DB.i18n.en[k] || k;
}
function applyI18n() {
  document.querySelectorAll("[data-i18n]").forEach(el => { el.textContent = t(el.dataset.i18n); });
  document.querySelectorAll("[data-i18n-aria]").forEach(el => { el.setAttribute("aria-label", t(el.dataset.i18nAria)); });
  /* mobile: the full header search placeholder overflows the narrow input —
     use a short variant (search_ph_m) on small screens */
  const mobPh = window.matchMedia && window.matchMedia("(max-width: 560px)").matches;
  document.querySelectorAll("[data-i18n-ph]").forEach(el => {
    const k = el.dataset.i18nPh;
    el.placeholder = (mobPh && k === "search_ph")
      ? (DB.i18n[S.lang] && DB.i18n[S.lang].search_ph_m) || DB.i18n.en.search_ph_m || t(k)
      : t(el.dataset.i18nPh);
  });
  document.documentElement.lang = S.lang;
  document.querySelectorAll("#langSwitch button").forEach(b => b.classList.toggle("on", b.dataset.lang === S.lang));
}

/* ---------------- utils ---------------- */
const $ = s => document.querySelector(s);
const $$ = s => Array.from(document.querySelectorAll(s));
function esc(s) { return String(s == null ? "" : s).replace(/[&<>"']/g, c => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c])); }
function fmt(n) { return "₹" + Math.round(n).toLocaleString("en-IN"); }
function stars(r, sm) {
  let h = "";
  for (let i = 1; i <= 5; i++) h += `<i class="st${i <= Math.round(r) ? " on" : ""}"></i>`;
  return `<span class="stars${sm ? " sm" : ""}">${h}</span>`;
}
function partById(id) { return DB.parts.find(p => p.id === id); }
function sellerById(id) { return DB.sellers.find(s => s.id === id); }
function catById(id) { return DB.cats.find(c => c.id === id); }
function catName(id) { return t("cat_" + id); }
function condLabel(c) { return t("cond_" + c.toLowerCase()); }
function condCls(c) { return { OEM: "c-oem", OES: "c-oes", REFA: "c-refa", REFB: "c-refb", SAL: "c-sal", RPR: "c-rpr" }[c] || "c-oes"; }
function hashInt(str) { let h = 0; for (let i = 0; i < str.length; i++) { h = (h * 31 + str.charCodeAt(i)) >>> 0; } return h; }
function etaLabel(eta) { return eta <= 1 ? "24 " + t("hrs") : eta + "–" + (eta + 1) + " " + t("days"); }

/* pincode serviceability (mock) — metro pins serviceable, remote shows surcharge (Q125) */
const METRO_PINS = { "11": "Delhi NCR", "40": "Mumbai", "41": "Pune", "60": "Chennai", "56": "Bengaluru" };
function pinZone(pin) {
  if (!/^\d{6}$/.test(pin)) return null;
  const pre = pin.slice(0, 2);
  if (METRO_PINS[pre]) return { zone: "metro", city: METRO_PINS[pre], fee: 0, remote: false };
  return { zone: "remote", city: "Serviceable — remote", fee: 150, remote: true };
}

/* ---------------- fitment ---------------- */
function activeVeh() {
  if (S.veh) return S.veh;
  return S.vehicles && S.vehicles[0] ? S.vehicles[0] : null;
}
function vehLabel(v) { return v ? `${v.make} ${v.model} ${v.year}` : ""; }
function fitsPart(part, veh) {
  if (!veh) return null; // unknown
  if (part.fits.includes("*")) return true;
  return part.fits.includes(veh.make + "|" + veh.model);
}
function vehMatchesForFit(fit) { // list of vehicle labels for "fits ..." chips
  if (fit.includes("*")) return null;
  return fit.map(f => { const [mk, md] = f.split("|"); return md; }).slice(0, 4);
}

/* ---------------- search ---------------- */
function norm(s) { return String(s || "").toLowerCase().replace(/[^a-z0-9]+/g, ""); }
function lev(a, b) {
  const m = a.length, n = b.length;
  if (!m) return n; if (!n) return m;
  let prev = Array.from({ length: n + 1 }, (_, i) => i);
  for (let i = 1; i <= m; i++) {
    const cur = [i];
    for (let j = 1; j <= n; j++) cur[j] = Math.min(prev[j] + 1, cur[j - 1] + 1, prev[j - 1] + (a[i - 1] === b[j - 1] ? 0 : 1));
    prev = cur;
  }
  return prev[n];
}
function searchParts(q, o) {
  o = o || {};
  let list = DB.parts.slice();
  const nq = norm(q);
  if (nq) {
    list = list.filter(p =>
      norm(p.name).includes(nq) || norm(p.brand).includes(nq) ||
      norm(p.oem).includes(nq) || p.oes.some(x => norm(x).includes(nq)) ||
      norm(catName(p.cat)).includes(nq) ||
      (o.veh && p.fits.includes(o.veh.make + "|" + o.veh.model) && norm(p.name).includes(nq))
    );
  }
  // condition filter
  if (o.cond) list = list.filter(p => p.conds.includes(o.cond));
  // category
  if (o.cat) list = list.filter(p => p.cat === o.cat);
  // part brand
  if (o.brand) list = list.filter(p => p.brand === o.brand);
  // price
  if (o.min) list = list.filter(p => p.from >= +o.min);
  if (o.max) list = list.filter(p => p.from <= +o.max);
  // rating
  if (o.rating) list = list.filter(p => p.rating >= +o.rating);
  // warranty filter (Q383): has any offer with warranty ≥ 12 months wording
  if (o.wty === "1") list = list.filter(p => p.conds.some(c => c === "OEM" || c === "OES"));
  if (o.wty === "0") list = list.filter(p => p.conds.some(c => c !== "OEM" && c !== "OES"));
  // delivery (Q183): min eta ≤ N
  if (o.eta) list = list.filter(p => Math.min(...p.offers.map(x => x.eta)) <= +o.eta);
  // discount
  if (o.deal) list = list.filter(p => p.opts.deal);
  // fitment: hide incompatible when vehicle selected (Q028)
  if (o.veh && o.fitOnly) {
    list = list.filter(p => fitsPart(p, o.veh) !== false);
  }
  // sort
  switch (o.sort) {
    case "price_l": list.sort((a, b) => a.from - b.from); break;
    case "price_h": list.sort((a, b) => b.from - a.from); break;
    case "rating": list.sort((a, b) => b.rating - a.rating || b.rc - a.rc); break;
    case "new": list.sort((a, b) => (b.id > a.id ? 1 : -1)); break;
    case "fast": list.sort((a, b) => Math.min(...a.offers.map(x => x.eta)) - Math.min(...b.offers.map(x => x.eta))); break;
    case "deal": list.sort((a, b) => (b.opts.deal || 0) - (a.opts.deal || 0)); break;
    default: // featured: sponsored first, then rating
      list.sort((a, b) => (b.opts.sponsored ? 1 : 0) - (a.opts.sponsored ? 1 : 0) || b.rating - a.rating);
  }
  // did-you-mean (Q176)
  let corrected = null;
  if (nq && list.length === 0) {
    const words = new Set();
    DB.parts.forEach(p => { norm(p.name).split(/(?<=filter|brake|clutch|belt|sensor|battery|tyre|lamp|shock|pad|disc|coil|pump|radiator|alternator|starter|engine|oil|cover|mat|horn|plug|motor|mirror|glass|arm|bearing|kit|set|pair)/).forEach(() => {}); p.name.toLowerCase().split(/[\s—,\/]+/).forEach(w => { if (w.length > 3) words.add(w); }); });
    for (const w of words) {
      if (lev(nq, norm(w)) <= (nq.length > 5 ? 2 : 1)) { corrected = w; break; }
    }
  }
  return { list, corrected };
}

/* ---------------- cart ---------------- */
function cartCount() { return S.cart.reduce((a, c) => a + c.q, 0); }
function cartItem(pid, oi) { return S.cart.find(c => c.pid === pid && c.oi === oi); }
function cartAdd(pid, oi, q) {
  const p = partById(pid); if (!p) return false;
  const it = cartItem(pid, oi);
  if (it) it.q += (q || 1); else S.cart.push({ pid, oi, q: q || 1 });
  save(); updateChrome(); return true;
}
function cartGroups() {
  const groups = [];
  S.cart.forEach(c => {
    const p = partById(c.pid); if (!p) return;
    const of = p.offers[c.oi]; if (!of) return;
    const sl = sellerById(of.seller);
    let g = groups.find(x => x.seller === of.seller);
    if (!g) { g = { seller: of.seller, sl, items: [] }; groups.push(g); }
    g.items.push({ c, p, of });
  });
  return groups;
}
function cartTotals() {
  let sub = 0, mrp = 0, bulky = false, hazmat = false;
  cartGroups().forEach(g => g.items.forEach(({ c, p, of }) => {
    sub += of.price * c.q; mrp += p.mrp * c.q;
    if (p.opts.bulky) bulky = true;
    if (p.opts.hazmat) hazmat = true;
  }));
  let fee = 0, remoteFee = 0;
  const z = pinZone(S.pin);
  if (z && z.remote) remoteFee = 150;
  if (bulky) fee += 499; else if (sub < 499 && sub > 0) fee += 79;
  let disc = 0;
  if (S.coupon) {
    const cp = DB.coupons.find(c => c.code === S.coupon);
    if (cp && sub >= (cp.min || 0)) {
      if (cp.pct) disc = Math.min(Math.round(sub * cp.pct / 100), cp.cap || 1e9);
      else if (cp.flat) disc = cp.flat;
      else if (cp.ship) fee = 0;
    } else if (S.couponInfo && S.couponInfo.dealer) {
      /* dealer promotion: discount applies only to that seller's lines */
      let ssub = 0;
      cartGroups().forEach(g => { if (g.seller === S.couponInfo.seller) g.items.forEach(({ c, of }) => { ssub += of.price * c.q; }); });
      if (ssub >= (S.couponInfo.min || 0)) {
        if (S.couponInfo.pct) disc = Math.min(Math.round(ssub * S.couponInfo.pct / 100), S.couponInfo.cap || 1e9);
        else if (S.couponInfo.flat) disc = Math.min(S.couponInfo.flat, ssub);
      }
    }
  }
  const total = Math.max(0, sub - disc + fee + remoteFee);
  return { sub, mrp, fee, remoteFee, disc, total, bulky, hazmat, save: mrp - sub };
}

/* ---------------- orders ---------------- */
function newOrderId() { return "FDX-" + (20900 + S.orders.length + hashInt(String(Date.now())) % 900); }
function orderStage(o) { return o.status || 1; }
function placeOrder(payment) {
  const totals = cartTotals();
  const groups = cartGroups();
  const items = [];
  groups.forEach(g => g.items.forEach(({ c, p, of }) => items.push({ p: p.id, q: c.q, seller: of.seller, cond: of.cond, price: of.price })));
  const o = {
    id: newOrderId(), date: new Date().toLocaleDateString("en-IN", { day: "2-digit", month: "short", year: "numeric" }),
    items, status: 1, total: totals.total, wa: S.co.wa, pay: payment || S.co.pay,
    addr: S.co.addr, veh: activeVeh() ? vehLabel(activeVeh()) : null,
    otp: String(1000 + hashInt(String(Date.now())) % 8999),
  };
  S.orders.unshift(o);
  S.cart = []; S.coupon = null; S.co.step = 1; S.co.otpOk = false;
  save(); return o;
}

/* ---------------- router ---------------- */
function route() {
  const h = location.hash.replace(/^#\/?/, "");
  const [path, qs] = h.split("?");
  const seg = path.split("/").filter(Boolean);
  const params = {};
  if (qs) qs.split("&").forEach(kv => { const [k, v] = kv.split("="); params[decodeURIComponent(k)] = decodeURIComponent(v || ""); });
  return { name: seg[0] || "home", id: seg[1] || null, params };
}
function go(hash) { if (location.hash === hash) render(); else location.hash = hash; }
function render() {
  const r = route();
  const view = $("#view");
  const fn = VIEWS[r.name] || VIEWS.home;
  view.innerHTML = fn(r);
  view.classList.remove("page-in"); void view.offsetWidth; view.classList.add("page-in");
  updateChrome(); applyI18n();
  revealInit(); countUpInit(); startTickers();
  if (r.name !== "search") window.scrollTo({ top: 0, behavior: "instant" in window ? "instant" : "auto" });
  else window.scrollTo({ top: 0 });
  document.dispatchEvent(new CustomEvent("view:rendered", { detail: r }));
}
function updateChrome() {
  const cc = cartCount();
  const el = $("#cartCount"); if (el) { el.textContent = cc; el.hidden = cc === 0; }
  const wc = $("#wishCount"); if (wc) { wc.textContent = S.wish.length; wc.hidden = S.wish.length === 0; }
  const rl = $("#roleLbl"); if (rl) rl.textContent = t("role_lbl") + " · " + S.role.charAt(0).toUpperCase() + S.role.slice(1);
  const gc = $("#locCity"); if (gc) { const z = pinZone(S.pin); gc.textContent = z ? (z.city.split(" ")[0] + " " + S.pin) : S.pin; }
  buildCatNav();
}
function buildCatNav() {
  const el = $("#catNav"); if (!el) return;
  el.innerHTML = DB.cats.map(c =>
    `<a href="#/search?cat=${c.id}" class="cn-item"><img src="img/${c.img}.jpg" alt="" loading="lazy"><span>${esc(catName(c.id))}</span></a>`
  ).join("");
  catnavFit();
}
/* edge-fade mask ONLY when the strip actually overflows — otherwise the rightmost
   category looks clipped/distorted on wide screens */
function catnavFit() {
  const el = $("#catNav"); if (!el) return;
  el.classList.toggle("scr", el.scrollWidth > el.clientWidth + 2);
}
window.addEventListener("resize", catnavFit);

/* ---------------- toast / modal ---------------- */
function toast(msg, type) {
  const wrap = $("#toasts");
  while (wrap.children.length >= 3) wrap.firstChild.remove();
  const el = document.createElement("div");
  el.className = "toast " + (type || "ok");
  el.innerHTML = `<span>${msg}</span>`;
  wrap.appendChild(el);
  setTimeout(() => { el.classList.add("out"); setTimeout(() => el.remove(), 320); }, 2600);
}
function modal(html, cls) {
  const root = $("#modalRoot");
  root.innerHTML = `<div class="modal-bk" data-action="modal-close"></div><div class="modal ${cls || ""}" role="dialog" aria-modal="true">${html}</div>`;
  document.body.style.overflow = "hidden";
  const m = root.querySelector(".modal");
  requestAnimationFrame(() => m.classList.add("in"));
}
function closeModal() { $("#modalRoot").innerHTML = ""; document.body.style.overflow = ""; }

/* ---------------- animations ---------------- */
let _obs = null;
function revealInit() {
  if (_obs) _obs.disconnect();
  const els = $$(".rv");
  if (!("IntersectionObserver" in window)) { els.forEach(e => e.classList.add("in")); return; }
  _obs = new IntersectionObserver(entries => {
    entries.forEach(en => { if (en.isIntersecting) { en.target.classList.add("in"); _obs.unobserve(en.target); } });
  }, { threshold: 0.08, rootMargin: "0px 0px -30px 0px" });
  els.forEach(e => _obs.observe(e));
}
function countUpInit() {
  $$("[data-count]").forEach(el => {
    const target = +el.dataset.count, dur = 1300, t0 = performance.now();
    const suf = el.dataset.suffix || "";
    const dec = el.dataset.dec ? +el.dataset.dec : 0;
    function step(now) {
      const k = Math.min(1, (now - t0) / dur);
      const e = 1 - Math.pow(1 - k, 3);
      const v = target * e;
      el.textContent = (dec ? (v / dec).toFixed(1) : Math.round(v).toLocaleString("en-IN")) + suf;
      if (k < 1) requestAnimationFrame(step);
    }
    requestAnimationFrame(step);
  });
}
function flyToCart(fromEl) {
  const cartEl = $(".nav-cart") || $(".to-top");
  if (!fromEl || !cartEl) return;
  const a = fromEl.getBoundingClientRect(), b = cartEl.getBoundingClientRect();
  const dot = document.createElement("div");
  dot.className = "fly-dot";
  dot.style.left = (a.left + a.width / 2) + "px"; dot.style.top = (a.top + a.height / 2) + "px";
  document.body.appendChild(dot);
  requestAnimationFrame(() => {
    dot.style.transform = `translate(${b.left - a.left - a.width / 2}px, ${b.top - a.top - a.height / 2}px) scale(.25)`;
    dot.style.opacity = "0.2";
  });
  setTimeout(() => { dot.remove(); cartEl.classList.add("bump"); setTimeout(() => cartEl.classList.remove("bump"), 350); }, 620);
}
let _tickers = [];
function startTickers() {
  _tickers.forEach(clearInterval); _tickers = [];
  $$("[data-deadline]").forEach(el => {
    const end = new Date(); end.setHours(23, 59, 59, 0);
    const iv = setInterval(() => {
      const s = Math.max(0, Math.floor((end - Date.now()) / 1000));
      const h = String(Math.floor(s / 3600)).padStart(2, "0"), m = String(Math.floor(s % 3600 / 60)).padStart(2, "0"), ss = String(s % 60).padStart(2, "0");
      el.textContent = `${h}:${m}:${ss}`;
    }, 1000);
    _tickers.push(iv);
  });
}

/* scroll chrome */
window.addEventListener("scroll", () => {
  const y = window.scrollY;
  const tb = $("#topbar"); if (tb) tb.classList.toggle("scrolled", y > 24);
  const tt = $("#toTop"); if (tt) tt.classList.toggle("show", y > 500);
  const sp = $("#scrollProg");
  if (sp) { const d = document.documentElement; sp.style.width = (y / (d.scrollHeight - d.clientHeight) * 100) + "%"; }
  /* tuck the compare tray away once the footer is in view (never cover footer links) */
  const tray = $("#cmpTray");
  if (tray && !tray.hidden) {
    const foot = document.querySelector(".foot");
    if (foot) {
      const fr = foot.getBoundingClientRect();
      tray.classList.toggle("tuck", fr.top < window.innerHeight - 8);
    }
  } else if (tray) { tray.classList.remove("tuck"); }
}, { passive: true });

/* ---------------- VIN (mock, Q026/Q168) ---------------- */
const VIN_DB = {
  "MA3EYKD1S00421sample": null,
};
function decodeVin(v) {
  const vin = (v || "").trim().toUpperCase();
  if (!/^[A-HJ-NPR-Z0-9]{17}$/.test(vin)) return { ok: false, msg: "vin_bad" };
  // deterministic demo decode from characters
  const makes = Object.keys(DB.carDB);
  const mi = hashInt(vin.slice(0, 6)) % makes.length;
  const make = makes[mi];
  const models = DB.carDB[make];
  const mo = models[hashInt(vin.slice(6, 11)) % models.length];
  const year = 2006 + hashInt(vin.slice(11, 14)) % 20;
  const fuel = mo.f[hashInt(vin.slice(14, 17)) % mo.f.length];
  const variant = mo.v[hashInt(vin.slice(8, 12)) % mo.v.length];
  return { ok: true, veh: { make, model: mo.m, year, fuel, variant, vin } };
}
