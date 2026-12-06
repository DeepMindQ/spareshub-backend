/* Fixit Drive Dealer v6 — catalogue submissions: propose NEW parts for
   platform review, and track each proposal (pending → approved / rejected
   with reason). Price/stock edits to existing listings stay instant. */
"use strict";

/* i18n additions */
Object.assign(I18N.en, {
  d6_propose: "Propose new part", d6_propose_d: "Part not in the catalogue yet? Propose it — the platform catalogue team reviews part numbers and vehicle fitment before it goes live.",
  d6_submissions: "My part proposals", d6_pending: "Under review", d6_approved: "Approved — live", d6_rejected: "Rejected",
  d6_reason: "Reason", d6_submit: "Submit for review", d6_submitted: "Proposal submitted — the catalogue team will review it",
  d6_fits: "Vehicle fitment", d6_fits_ph: "e.g. Maruti Suzuki|Swift", d6_add_fit: "Add fitment",
  d6_wty: "Warranty", d6_cat: "Category", d6_oem_no: "OEM part number", d6_eta_lbl: "Dispatch ETA (days)",
});
Object.assign(I18N.hi, {
  d6_propose: "नया पार्ट प्रस्तावित करें", d6_propose_d: "पार्ट कैटलॉग में नहीं है? प्रस्ताव भेजें — प्लेटफॉर्म की कैटलॉग टीम पार्ट नंबर और वाहन फिटमेंट जांच कर ही उसे लाइव करती है।",
  d6_submissions: "मेरे पार्ट प्रस्ताव", d6_pending: "समीक्षा में", d6_approved: "स्वीकृत — लाइव", d6_rejected: "अस्वीकृत",
  d6_reason: "कारण", d6_submit: "समीक्षा के लिए भेजें", d6_submitted: "प्रस्ताव भेजा गया — कैटलॉग टीम समीक्षा करेगी",
  d6_fits: "वाहन फिटमेंट", d6_fits_ph: "जैसे Maruti Suzuki|Swift", d6_add_fit: "फिटमेंट जोड़ें",
  d6_wty: "वारंटी", d6_cat: "श्रेणी", d6_oem_no: "OEM पार्ट नंबर", d6_eta_lbl: "डिस्पैच ETA (दिन)",
});
Object.assign(I18N.mr, {
  d6_propose: "नवीन पार्ट सुचवा", d6_propose_d: "पार्ट कॅटलॉगमध्ये नाही? सुचवा — प्लॅटफॉर्मची कॅटलॉग टीम पार्ट क्रमांक आणि वाहन फिटमेंट तपासून लाइव करते.",
  d6_submissions: "माझे पार्ट प्रस्ताव", d6_pending: "तपासणीत", d6_approved: "मंजूर — लाइव्ह", d6_rejected: "नाकारले",
  d6_reason: "कारण", d6_submit: "तपासणीसाठी पाठवा", d6_submitted: "प्रस्ताव पाठवला — कॅटलॉग टीम तपासणी करेल",
  d6_fits: "वाहन फिटमेंट", d6_fits_ph: "उदा. Maruti Suzuki|Swift", d6_add_fit: "फिटमेंट जोडा",
  d6_wty: "वॉरंटी", d6_cat: "श्रेणी", d6_oem_no: "OEM पार्ट क्रमांक", d6_eta_lbl: "डिस्पॅच ETA (दिवस)",
});

const D6_FITS = [];

/* wrap the listings view: add the Propose button + proposals panel */
const _viewListingsPrev6 = viewListings;
viewListings = async function () {   /* eslint-disable-line */
  await _viewListingsPrev6();
  try { await decorateListingsV6(); } catch (e) { /* never block listings */ }
};
VIEWS.listings = viewListings;

async function decorateListingsV6() {
  const bar = document.querySelector("#main .toolbar");
  if (!bar || document.getElementById("lPropose")) return;
  const btn = document.createElement("button");
  btn.className = "btn ghost";
  btn.id = "lPropose";
  btn.innerHTML = "🧩 " + esc(t("d6_propose"));
  const addBtn = document.getElementById("lAdd");
  if (addBtn && addBtn.parentNode) addBtn.parentNode.insertBefore(btn, addBtn);
  else bar.appendChild(btn);
  btn.addEventListener("click", () => proposeModal());

  /* proposals panel above the listings card */
  const j = await apiSoft("/dealer/submissions");
  if (!j || !j.submissions) return;
  const host = document.createElement("div");
  host.className = "card panel";
  host.style.marginBottom = "14px";
  const pill = s => s === "pending"
    ? `<span class="pill warnp">${esc(t("d6_pending"))}</span>`
    : s === "approved" ? `<span class="pill on">${esc(t("d6_approved"))}</span>`
    : `<span class="pill cancelled">${esc(t("d6_rejected"))}</span>`;
  host.innerHTML = `
    <h2 style="font-size:14px;font-weight:800;display:flex;gap:8px;align-items:center;margin-bottom:10px">
      🧩 ${esc(t("d6_submissions"))} <span class="pill off">${j.submissions.length}</span></h2>
    ${j.submissions.length ? `<div class="tbl-wrap"><table style="min-width:560px"><thead><tr>
      <th>${esc(t("part"))}</th><th>${esc(t("cond"))}</th><th>${esc(t("price"))}</th>
      <th>${esc(t("status"))}</th><th>${esc(t("d6_reason"))}</th></tr></thead><tbody>
      ${j.submissions.map(s => `<tr>
        <td><b>${esc(s.name)}</b><br><span class="mono hint">${esc(s.oem || "")} · ${esc(s.cat || "")}</span></td>
        <td>${esc(s.cond)}</td>
        <td><b>${inr(s.price)}</b></td>
        <td>${pill(s.status)}${s.part_id && s.status === "approved" ? `<br><span class="mono hint">${esc(s.part_id)}</span>` : ""}</td>
        <td class="hint" style="max-width:280px">${esc(s.reason || "—")}</td>
      </tr>`).join("")}
      </tbody></table></div>` : `<p class="hint">${esc(t("d6_propose_d"))}</p>`}
  `;
  const firstCard = document.querySelector("#main .card.panel");
  if (firstCard && firstCard.parentNode) firstCard.parentNode.insertBefore(host, firstCard);
}

function proposeModal() {
  D6_FITS.length = 0;
  const conds = ["OEM", "OES", "REFA", "REFB", "SAL", "RPR"];
  modal(`
  <h3>🧩 ${esc(t("d6_propose"))}</h3>
  <div class="mh">${esc(t("d6_propose_d"))}</div>
  <div class="grid2">
    <label><span>${esc(t("part"))} *</span><input id="ppName" placeholder="Front Brake Pad Set — Bremsi Pro"></label>
    <label><span>${esc(t("brand")) || "Brand"}</span><input id="ppBrand" placeholder="Bosch"></label>
  </div>
  <div class="grid2">
    <label><span>${esc(t("d6_cat"))} *</span><input id="ppCat" placeholder="brakes / filters / electrical…"></label>
    <label><span>${esc(t("d6_oem_no"))}</span><input id="ppOem" placeholder="BP-9090-XR"></label>
  </div>
  <div class="grid2">
    <label><span>${esc(t("cond"))}</span><select id="ppCond">${conds.map(c => `<option>${c}</option>`).join("")}</select></label>
    <label><span>${esc(t("d6_wty"))}</span><input id="ppWty" placeholder="12 months"></label>
  </div>
  <div class="grid2">
    <label><span>${esc(t("price"))} (₹) *</span><input id="ppPrice" type="number" min="1" step="0.5"></label>
    <label><span>${esc(t("stock"))}</span><input id="ppStock" type="number" min="0" value="10"></label>
  </div>
  <div class="grid2">
    <label><span>${esc(t("d6_eta_lbl"))}</span><input id="ppEta" type="number" min="0" max="30" value="3"></label>
    <label><span>${esc(t("descr")) || "Description"}</span><input id="ppDescr" placeholder="Ceramic compound, low dust"></label>
  </div>
  <label><span>${esc(t("d6_fits"))} — <em>${esc(t("d6_fits_ph"))}</em></span>
    <div style="display:flex;gap:8px">
      <input id="ppFit" placeholder="Maruti Suzuki|Swift">
      <button class="btn ghost" id="ppFitAdd" style="flex:0 0 auto">${esc(t("d6_add_fit"))}</button>
    </div>
    <div id="ppFits" style="display:flex;gap:6px;flex-wrap:wrap;margin-top:8px"></div>
  </label>
  <div class="err" id="ppErr"></div>
  <div style="display:flex;gap:8px;justify-content:flex-end">
    <button class="btn ghost" id="ppCancel">${esc(t("close"))}</button>
    <button class="btn" id="ppSubmit">${esc(t("d6_submit"))}</button>
  </div>`, () => {
    const paintFits = () => {
      $("#ppFits").innerHTML = D6_FITS.map((f, i) =>
        `<span class="pill placed">${esc(f)} <b data-rmfit="${i}" style="cursor:pointer">✕</b></span>`).join("");
      $$("[data-rmfit]").forEach(b => b.addEventListener("click", () => {
        D6_FITS.splice(+b.dataset.rmfit, 1); paintFits();
      }));
    };
    $("#ppFitAdd").onclick = () => {
      const v = $("#ppFit").value.trim();
      if (v.includes("|") && v.split("|").length === 2 && !D6_FITS.includes(v)) { D6_FITS.push(v); $("#ppFit").value = ""; paintFits(); }
    };
    $("#ppCancel").onclick = () => closeModal();
    $("#ppSubmit").onclick = async () => {
      const body = {
        name: $("#ppName").value.trim(), brand: $("#ppBrand").value.trim(), cat: $("#ppCat").value.trim(),
        oem: $("#ppOem").value.trim(), cond: $("#ppCond").value, wty: $("#ppWty").value.trim(),
        price: +$("#ppPrice").value || 0, stock: +$("#ppStock").value || 0, eta: +$("#ppEta").value || 3,
        descr: $("#ppDescr").value.trim(), fits: D6_FITS.slice(),
      };
      if (body.name.length < 3) { $("#ppErr").textContent = t("name_ph") || "Name required"; return; }
      if (body.price <= 0) { $("#ppErr").textContent = t("price"); return; }
      try {
        await api("/dealer/part_submit", { method: "POST", body: JSON.stringify(body) });
        toast(t("d6_submitted")); closeModal(); viewListings();
      } catch (e) { $("#ppErr").textContent = e.message; }
    };
  });
}
