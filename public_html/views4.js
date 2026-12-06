/* Fixit Drive v4 — dealer shop page (#/shop/{id}) + live product social
   (reviews with dealer replies, fitment Q&A, part-view counters).
   Works on the live PHP build (API) and the static demo (DB fallback). */
"use strict";

/* ---------------- dealer shop page ---------------- */
VIEWS.shop = function (r) {
  const sl = sellerById(r.id);
  if (!sl) return `<div class="wrap empty-state rv"><div class="es-ic">🏪</div>
    <h2>${t("shop_notfound")}</h2><a class="btn btn-acc" href="#/home">Fixit Drive</a></div>`;
  const parts = DB.parts.filter(p => p.offers.some(o => o.seller === sl.id));
  const vac = !!sl.vacation;
  const initials = String(sl.name || "?").split(/\s+/).map(w => w[0]).join("").slice(0, 2).toUpperCase();
  return `
  <div class="shop-hero rv">
    <div class="sh-bnr"></div>
    <div class="wrap sh-body">
      <div class="sh-logo">${esc(initials)}</div>
      <div class="sh-id">
        <h1>${esc(sl.name)} ${sl.verified ? '<i class="vbadge" title="Verified">✓</i>' : ""}</h1>
        <p>${esc(sl.type || "")} · ${esc(sl.city || "")} · ${t("shop_since")} ${sl.since || "—"}</p>
        <div class="sh-meta">
          ${stars(sl.rating, 1)} <b>${sl.rating}</b>
          <span class="dot">•</span> ${t("shop_orders")}: <b>${esc(sl.orders || "—")}</b>
          <span class="dot">•</span> ${t("shop_ret")}: <b>${sl.ret != null ? sl.ret + "%" : "—"}</b>
          <span class="dot">•</span> ${t("shop_resp").replace("{n}", sl.resp || 2)}
          ${sl.plan ? `<span class="chip c-sal">${esc(sl.plan)}</span>` : ""}
          ${sl.kyc_verified ? `<span class="chip c-oes">🛡 ${t("kyc_v")}</span>` : ""}
        </div>
        ${sl.spec ? `<p class="sh-spec">${esc(sl.spec)}</p>` : ""}
        ${sl.shop_tag ? `<p class="sh-spec">“${esc(sl.shop_tag)}”</p>` : ""}
      </div>
      ${vac ? `<div class="sh-vac">🏖 <span><b>${t("shop_vac")}</b> — ${t("shop_vac_d")}</span></div>` : ""}
    </div>
  </div>
  <div class="wrap">
    <h1 class="pg-title rv">${t("shop_title")} <span class="pg-note">${t("shop_listings").replace("{n}", parts.length)}</span></h1>
    <div class="pgrid pg-grid">
      ${parts.map((p, i) => card(p, { i })).join("") || `<p class="pg-note">${t("no_results_t")}</p>`}
    </div>
  </div>`;
};

/* ---------------- live product social: reviews + Q&A ---------------- */
const LIVE = () => window.SH_API && window.SH_API.on;

async function mountProductSocial(pid, sellerId) {
  const host = document.getElementById("pdSocial");
  if (!host || !LIVE()) return;
  const [rj, qj] = await Promise.all([
    SH_API.call("/reviews/" + encodeURIComponent(pid)).catch(() => null),
    SH_API.call("/qa/" + encodeURIComponent(pid)).catch(() => null),
  ]);
  if (!host.isConnected) return;                       /* user navigated away */
  const revs = (rj && rj.reviews) || [];
  const qa = (qj && qj.qa) || [];
  const avg = rj && rj.avg ? rj.avg : null;
  const logged = !!(SH_API.token && S.co.otpOk);
  const bars = (() => {
    const c = [0, 0, 0, 0, 0];
    revs.forEach(x => c[5 - x.rating]++);
    const tot = Math.max(1, revs.length);
    return c.map(x => Math.round(x / tot * 100));
  })();

  host.innerHTML = `
  <div class="rev-sum">
    <div class="rev-big"><b>${avg || "—"}</b>${stars(avg || 5)}<span>${revs.length} ${t("reviews_t").toLowerCase()}</span></div>
    <div class="rev-bars">${bars.map((v, i) => `<div class="rb-row"><span>${5 - i}★</span><div class="rb-bar"><i style="width:${v}%"></i></div><em>${v}%</em></div>`).join("")}</div>
  </div>
  <div class="rev-list">
    ${revs.map(x => `<div class="rev">
      <div class="rev-h"><span class="t-ava sm">${esc(String(x.author || "?").split(/\s+/).map(w => w[0]).slice(0, 2).join("").toUpperCase())}</span><b>${esc(x.author || "")}</b>${stars(x.rating, 1)}${x.seller ? `<em class="rev-via">${esc(x.seller)}</em>` : ""}</div>
      ${x.title ? `<b>${esc(x.title)}</b>` : ""}
      <p>${esc(x.body || "")}</p>
      ${x.reply ? `<div class="rev-reply"><b>${esc(x.seller || "")} · ${t("rv_reply")}:</b> ${esc(x.reply)}</div>` : ""}
    </div>`).join("") || `<p class="pg-note">${t("rv_none")}</p>`}
  </div>

  <div class="qa-block">
    <h3>❓ ${t("qa_t")}</h3>
    <div class="qa-list">
      ${qa.map(x => `<div class="qa-it">
        <div class="qa-q"><b>Q.</b> ${esc(x.question)}</div>
        <div class="qa-a"><b>${esc(x.seller || "")}:</b> ${esc(x.answer)}</div>
      </div>`).join("") || `<p class="pg-note">${t("qa_none")}</p>`}
    </div>
    ${logged ? `
    <div class="qa-form">
      <textarea id="qaText" rows="2" placeholder="${esc(t("qa_ph"))}"></textarea>
      <button class="btn btn-acc btn-sm" data-action="qa-ask" data-id="${esc(pid)}" data-seller="${esc(sellerId || "")}">${t("qa_send")}</button>
    </div>` : `<p class="pg-note">🔐 <a href="#/home">${t("qa_login")}</a></p>`}
  </div>

  ${logged ? `
  <div class="rev-form">
    <b>${t("write_review")}</b>
    <div class="rf-stars" id="rfStars">${[1, 2, 3, 4, 5].map(i => `<button data-action="rf-star" data-v="${i}">★</button>`).join("")}</div>
    <textarea id="rfText" rows="2" placeholder="${esc(t("rfq_note"))}"></textarea>
    <button class="btn btn-acc btn-sm" data-action="review-add" data-id="${esc(pid)}">${esc(t("rv_send"))}</button>
  </div>` : ""}`;
}
window.mountProductSocial = mountProductSocial;

/* customer asks a fitment question (live) */
if (typeof ACT !== "undefined") {
  ACT["qa-ask"] = el => {
    if (!LIVE() || !SH_API.token) { toast("🔐 " + t("qa_login"), "bad"); return; }
    const txt = ($("#qaText").value || "").trim();
    if (txt.length < 8) { toast("✍️ " + t("qa_ph"), "bad"); return; }
    SH_API.call("/qa", { method: "POST", body: JSON.stringify({
      part_id: el.dataset.id, seller_id: el.dataset.seller, question: txt }) })
      .then(j => {
        if (j.ok) { toast("✅ " + t("qa_posted")); mountProductSocial(el.dataset.id, el.dataset.seller); }
        else toast("✕ " + (j.error || ""), "bad");
      });
  };
}

/* on product render: ping view counter + mount social */
document.addEventListener("view:rendered", e => {
  const r = e.detail || {};
  if (r.name !== "product" || !r.id || !LIVE()) return;
  const p = partById(r.id);
  if (!p) return;
  const oi = (S.pdSel && S.pdSel.pid === p.id) ? S.pdSel.oi : 0;
  const of = p.offers[Math.min(oi, p.offers.length - 1)] || p.offers[0];
  if (!of) return;
  SH_API.call("/part_view", { method: "POST", body: JSON.stringify({ part_id: p.id, seller_id: of.seller }) }).catch(() => {});
  mountProductSocial(p.id, of.seller);
});
