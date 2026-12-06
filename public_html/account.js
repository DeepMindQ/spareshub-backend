/* Fixit Drive v6 — customer accounts: sign-in, profile, saved addresses,
   saved vehicles (cross-device), wishlist link, order tracking per dealer
   shipment, return cases, and clear payment outcomes (success / failure /
   cancelled / service unavailable) through the simulated gateway.
   Live-mode features degrade gracefully on the static demo. */
"use strict";

/* ---------------- i18n (self-contained so data.js stays untouched) ---------------- */
const A_I18N = {
  en: {
    acc_title: "My Account", acc_signin: "Sign in", acc_signin_d: "Sign in with your mobile number to sync your orders, addresses and garage across devices.",
    acc_profile: "Profile", acc_name: "Full name", acc_email: "Email", acc_phone: "Mobile", acc_save: "Save changes", acc_saved: "Saved",
    acc_pass: "Change password", acc_pass_cur: "Current password", acc_pass_new: "New password (min 8)", acc_pass_save: "Update password",
    acc_addr: "Saved addresses", acc_addr_add: "Add address", acc_addr_edit: "Edit", acc_del: "Delete", acc_default: "Default", acc_set_default: "Set default",
    acc_veh: "Saved vehicles", acc_veh_note: "Synced to your account — available on every device you sign in from.",
    acc_quick: "Quick links", acc_orders: "Order history", acc_returns: "Returns & cases", acc_wish: "Wishlist", acc_garage: "My Garage",
    acc_demo: "Demo mode — account features need the live store.", acc_last: "Signed in as",
    pay_title: "Complete payment", pay_for: "Payment for order", pay_amount: "Amount payable", pay_now: "Pay now", pay_fail_sim: "Simulate failure",
    pay_cancel: "Cancel payment", pay_processing: "Processing payment…", pay_success_t: "Payment successful", pay_success_d: "Your order is confirmed and the dealers have been notified.",
    pay_fail_t: "Payment failed", pay_fail_d: "The bank declined the transaction. No money was debited. You can retry or switch to cash on delivery.",
    pay_cancel_t: "Payment cancelled", pay_cancel_d: "Your order is saved as pending. Complete the payment anytime from your orders.",
    pay_unavail_t: "Payment service unavailable", pay_unavail_d: "We could not reach the payment gateway. Please try again in a few minutes — your order is safe.",
    pay_retry: "Retry payment", pay_pod: "Pay on delivery instead", pay_view_order: "View order", pay_sec: "This is a simulated gateway for the demo — real stores use Razorpay (UPI / cards / net banking).",
    ret_title: "Returns & cases", ret_open: "Open a return", ret_none: "No return cases yet.", ret_case: "Case", ret_reason: "Reason",
    ret_status: "Status", ret_refund: "Refund", ret_timeline: "Case history", ret_pick_item: "Select the item", ret_pick_dealer: "Supplying dealer",
    ret_reason_ph: "Tell us what went wrong", ret_comment: "Additional comments (optional)", ret_submit: "Submit return request",
    ret_requested: "Return requested", ret_approved: "Approved — send it back", ret_received: "Part received", ret_refunded: "Refund completed",
    ret_refund_init: "Refund requested — awaiting finance", ret_rejected: "Rejected", ret_closed: "Closed", ret_refund_note: "Refund shows here only after the platform confirms it.",
    ord_partial: "Partially delivered", pay_unavail_sim: "Simulate gateway down", pay_pod_deny: "Cash on delivery is not available for this store right now.",
    ord_shipments: "Dealer shipments", ord_track: "Track", ord_invoice: "Invoice", ord_return: "Return", ord_awaiting: "Awaiting dispatch",
    ord_packed: "Packed", ord_dispatched: "Dispatched", ord_in_transit: "In transit", ord_delivered: "Delivered", ord_cancelled: "Cancelled",
    ord_no_tracking: "Tracking number will appear once dispatched", ord_invoice_d: "Tax invoice per dealer",
    addr_modal_t: "Saved address", addr_use: "Use this address", addr_save_new: "Save to my addresses",
    co_saved_addr: "Saved addresses", co_line_from: "from", co_wty: "Warranty", co_delivery_by: "Delivery",
  },
  hi: {
    acc_title: "मेरा खाता", acc_signin: "साइन इन", acc_signin_d: "अपने मोबाइल नंबर से साइन इन करें — ऑर्डर, पते और गैराज हर डिवाइस पर सिंक होंगे।",
    acc_profile: "प्रोफ़ाइल", acc_name: "पूरा नाम", acc_email: "ईमेल", acc_phone: "मोबाइल", acc_save: "सेव करें", acc_saved: "सेव हो गया",
    acc_pass: "पासवर्ड बदलें", acc_pass_cur: "वर्तमान पासवर्ड", acc_pass_new: "नया पासवर्ड (8+)", acc_pass_save: "पासवर्ड अपडेट करें",
    acc_addr: "सेव किए पते", acc_addr_add: "पता जोड़ें", acc_addr_edit: "बदलें", acc_del: "हटाएं", acc_default: "डिफ़ॉल्ट", acc_set_default: "डिफ़ॉल्ट बनाएं",
    acc_veh: "सेव किए वाहन", acc_veh_note: "आपके खाते में सिंक — हर डिवाइस से उपलब्ध।",
    acc_quick: "शॉर्टकट", acc_orders: "ऑर्डर इतिहास", acc_returns: "रिटर्न और केस", acc_wish: "विशलिस्ट", acc_garage: "मेरा गैराज",
    acc_demo: "डेमो मोड — खाता सुविधाओं के लिए लाइव स्टोर चाहिए।", acc_last: "साइन इन as",
    pay_title: "भुगतान पूरा करें", pay_for: "ऑर्डर का भुगतान", pay_amount: "देय राशि", pay_now: "अभी भुगतान करें", pay_fail_sim: "विफलता दिखाएं",
    pay_cancel: "भुगतान रद्द करें", pay_processing: "भुगतान हो रहा है…", pay_success_t: "भुगतान सफल", pay_success_d: "आपका ऑर्डर कन्फर्म हो गया है। डीलरों को सूचना दे दी गई है।",
    pay_fail_t: "भुगतान विफल", pay_fail_d: "बैंक ने लेन-देन अस्वीकार कर दिया। पैसे नहीं कटे। दोबारा कोशिश करें या कैश ऑन डिलीवरी चुनें।",
    pay_cancel_t: "भुगतान रद्द", pay_cancel_d: "आपका ऑर्डर पेंडिंग सेव है। कभी भी भुगतान पूरा करें।",
    pay_unavail_t: "भुगतान सेवा उपलब्ध नहीं", pay_unavail_d: "पेमेंट गेटवे तक नहीं पहुंच पाए। कुछ मिनट बाद कोशिश करें — आपका ऑर्डर सुरक्षित है।",
    pay_retry: "फिर से कोशिश करें", pay_pod: "इसके बजाय डिलीवरी पर भुगतान", pay_view_order: "ऑर्डर देखें", pay_sec: "यह डेमो के लिए सिम्युलेटेड गेटवे है — असली स्टोर Razorpay उपयोग करते हैं।",
    ret_title: "रिटर्न और केस", ret_open: "रिटर्न खोलें", ret_none: "अभी कोई केस नहीं।", ret_case: "केस", ret_reason: "कारण",
    ret_status: "स्थिति", ret_refund: "रिफंड", ret_timeline: "केस इतिहास", ret_pick_item: "आइटम चुनें", ret_pick_dealer: "डीलर",
    ret_reason_ph: "बताएं क्या गड़बड़ हुई", ret_comment: "अतिरिक्त टिप्पणी (वैकल्पिक)", ret_submit: "रिटर्न अनुरोध भेजें",
    ret_requested: "रिटर्न मांगा गया", ret_approved: "स्वीकृत — वापस भेजें", ret_received: "पार्ट मिला", ret_refunded: "रिफंड पूरा",
    ret_refund_init: "रिफंड का अनुरोध — वित्त की पुष्टि बाकी", ret_rejected: "अस्वीकृत", ret_closed: "बंद", ret_refund_note: "रिफंड यहां तभी दिखेगा जब प्लेटफॉर्म पुष्टि करे।",
    ord_partial: "आंशिक डिलीवर", pay_unavail_sim: "गेटवे डाउन दिखाएं", pay_pod_deny: "इस स्टोर पर अभी कैश ऑन डिलीवरी उपलब्ध नहीं है।",
    ord_shipments: "डीलर शिपमेंट", ord_track: "ट्रैक", ord_invoice: "इनवॉइस", ord_return: "रिटर्न", ord_awaiting: "डिस्पैच बाकी",
    ord_packed: "पैक हो गया", ord_dispatched: "भेज दिया गया", ord_in_transit: "रास्ते में", ord_delivered: "डिलीवर हो गया", ord_cancelled: "रद्द",
    ord_no_tracking: "डिस्पैच के बाद ट्रैकिंग नंबर दिखेगा", ord_invoice_d: "प्रति डीलर टैक्स इनवॉइस",
    addr_modal_t: "सेव किया पता", addr_use: "यह पता उपयोग करें", addr_save_new: "मेरे पतों में सेव करें",
    co_saved_addr: "सेव किए पते", co_line_from: "से", co_wty: "वारंटी", co_delivery_by: "डिलीवरी",
  },
  mr: {
    acc_title: "माझे खाते", acc_signin: "साइन इन", acc_signin_d: "मोबाईल क्रमांकाने साइन इन करा — ऑर्डर, पत्ते आणि गॅरेज प्रत्येक डिव्हाइसवर सिंक होतील.",
    acc_profile: "प्रोफाइल", acc_name: "पूर्ण नाव", acc_email: "ईमेल", acc_phone: "मोबाईल", acc_save: "जतन करा", acc_saved: "जतन झाले",
    acc_pass: "पासवर्ड बदला", acc_pass_cur: "सध्याचा पासवर्ड", acc_pass_new: "नवीन पासवर्ड (8+)", acc_pass_save: "पासवर्ड अपडेट करा",
    acc_addr: "जतन केलेले पत्ते", acc_addr_add: "पत्ता जोडा", acc_addr_edit: "बदला", acc_del: "काढा", acc_default: "डीफॉल्ट", acc_set_default: "डीफॉल्ट करा",
    acc_veh: "जतन केलेली वाहने", acc_veh_note: "तुमच्या खात्यात सिंक — प्रत्येक डिव्हाइसवर उपलब्ध.",
    acc_quick: "शॉर्टकट", acc_orders: "ऑर्डर इतिहास", acc_returns: "रिटर्न व केस", acc_wish: "विशलिस्ट", acc_garage: "माझे गॅरेज",
    acc_demo: "डेमो मोड — खाते सुविधांसाठी लाइव्ह स्टोर आवश्यक.", acc_last: "साइन इन as",
    pay_title: "पेमेंट पूर्ण करा", pay_for: "ऑर्डरचे पेमेंट", pay_amount: "देय रक्कम", pay_now: "आता पे करा", pay_fail_sim: "अयशस्वी दाखवा",
    pay_cancel: "पेमेंट रद्द करा", pay_processing: "पेमेंट सुरू आहे…", pay_success_t: "पेमेंट यशस्वी", pay_success_d: "तुमचा ऑर्डर कन्फर्म झाला आहे. डीलरना कळवले आहे.",
    pay_fail_t: "पेमेंट अयशस्वी", pay_fail_d: "बँकेने व्यवहार नाकारला. पैसे कापले नाहीत. पुन्हा प्रयत्न करा किंवा COD निवडा.",
    pay_cancel_t: "पेमेंट रद्द", pay_cancel_d: "तुमचा ऑर्डर पेंडिंग जतन आहे. कधीही पेमेंट पूर्ण करा.",
    pay_unavail_t: "पेमेंट सेवा अनुपलब्ध", pay_unavail_d: "पेमेंट गेटवेपर्यंत पोहोचू शकलो नाही. काही मिनिटांनी प्रयत्न करा — ऑर्डर सुरक्षित आहे.",
    pay_retry: "पुन्हा प्रयत्न करा", pay_pod: "ऐवजी डिलिव्हरीवर पेमेंट", pay_view_order: "ऑर्डर पहा", pay_sec: "हे डेमोसाठी सिम्युलेटेड गेटवे आहे — खरे स्टोर Razorpay वापरतात.",
    ret_title: "रिटर्न व केस", ret_open: "रिटर्न उघडा", ret_none: "अधीक केस नाहीत.", ret_case: "केस", ret_reason: "कारण",
    ret_status: "स्थिती", ret_refund: "रिफंड", ret_timeline: "केस इतिहास", ret_pick_item: "आयटम निवडा", ret_pick_dealer: "डीलर",
    ret_reason_ph: "काय चुकले ते सांगा", ret_comment: "अधिक माहिती (ऐच्छिक)", ret_submit: "रिटर्न विनंती पाठवा",
    ret_requested: "रिटर्न मागितले", ret_approved: "मंजूर — परत पाठवा", ret_received: "पार्ट मिळाले", ret_refunded: "रिफंड पूर्ण",
    ret_refund_init: "रिफंड विनंती — वित्ताची पुष्टी बाकी", ret_rejected: "नाकारले", ret_closed: "बंद", ret_refund_note: "प्लॅटफॉर्म निश्चित केल्यावरच रिफंड इथे दिसेल.",
    ord_partial: "अंशतः डिलिव्हर", pay_unavail_sim: "गेटवे डाउन दाखवा", pay_pod_deny: "या स्टोरवर सध्या कॅश ऑन डिलिव्हरी उपलब्ध नाही.",
    ord_shipments: "डीलर शिपमेंट", ord_track: "ट्रॅक", ord_invoice: "इनव्हॉइस", ord_return: "रिटर्न", ord_awaiting: "डिस्पॅच बाकी",
    ord_packed: "पॅक झाले", ord_dispatched: "पाठवले", ord_in_transit: "वाटेत", ord_delivered: "डिलिव्हर झाले", ord_cancelled: "रद्द",
    ord_no_tracking: "डिस्पॅचनंतर ट्रॅकिंग क्रमांक दिसेल", ord_invoice_d: "प्रति डीलर टॅक्स इनव्हॉइस",
    addr_modal_t: "जतन केलेला पत्ता", addr_use: "हा पत्ता वापरा", addr_save_new: "माझ्या पत्त्यांत जतन करा",
    co_saved_addr: "जतन केलेले पत्ते", co_line_from: "कडून", co_wty: "वॉरंटी", co_delivery_by: "डिलिव्हरी",
  },
};
function at(k) {
  const L = A_I18N[S.lang] || A_I18N.en;
  return L[k] || A_I18N.en[k] || k;
}
const ALIVE = () => typeof SH_API !== "undefined" && window.SH_API && SH_API.on;
const ASIGNED = () => ALIVE() && !!SH_API.token;
/* v7: store policy — may the customer fall back to COD when the payment gateway
   is unreachable? (pay.cod_when_down from /api/bootstrap; default allow) */
const codWhenDown = () => !ALIVE() || !SH_API.pay || SH_API.pay.cod_when_down !== false;
const SHIP_LBL = { awaiting: "ord_awaiting", packed: "ord_packed", dispatched: "ord_dispatched", in_transit: "ord_in_transit", delivered: "ord_delivered", cancelled: "ord_cancelled", returned: "ord_return" };
const RET_LBL = { requested: "ret_requested", approved: "ret_approved", received: "ret_received", refund_initiated: "ret_refund_init", refunded: "ret_refunded", rejected: "ret_rejected", closed: "ret_closed" };
const RET_CLR = { requested: "c-oes", approved: "c-oem", received: "c-oem", refunded: "c-oem", rejected: "c-refb", closed: "c-sal" };
const shipPill = st => `<span class="chip ${st === "delivered" ? "c-oem" : st === "cancelled" || st === "returned" ? "c-refb" : "c-oes"}">${at(SHIP_LBL[st] || st)}</span>`;

/* v8: courier-aware tracking links — the agreed Xpressbees workflow deep-links
   the courier's own tracking page; unknown couriers fall back to AfterShip. */
const TRACK_URLS = {
  xpressbees: awb => `https://www.xpressbees.com/track?waybill=${encodeURIComponent(awb)}`,
  delhivery: awb => `https://www.delhivery.com/track/${encodeURIComponent(awb)}`,
  bluedart: awb => `https://www.bluedart.com/trackdartresults?pTrackNo=${encodeURIComponent(awb)}`,
  dtdc: awb => `https://www.dtdc.in/tracking.asp?TNo=${encodeURIComponent(awb)}`,
  ekart: awb => `https://ekartlogistics.com/shipmenttrack/${encodeURIComponent(awb)}`,
};
const trackUrl = (courier, awb) => {
  const key = (courier || "").toLowerCase().replace(/[^a-z]/g, "");
  const fn = TRACK_URLS[key];
  return fn ? fn(awb) : `https://track.aftership.com/${encodeURIComponent(awb)}`;
};

/* ================================================================
   ACCOUNT VIEW
   ================================================================ */
VIEWS.account = function () {
  if (!ALIVE()) return `<div class="wrap empty-state rv"><div class="es-ic">👤</div>
    <h2>${at("acc_title")}</h2><p>${at("acc_demo")}</p>
    <a class="btn btn-acc" href="#/home">Fixit Drive</a></div>`;
  if (!ASIGNED()) return accountSignin();
  const me = S.accMe || {};
  return `<div class="wrap acc-page">
    <h1 class="pg-title rv">${at("acc_title")} <span class="pg-note">${at("acc_last")} +91 ${esc(S.co.phone || "")}</span></h1>
    <div class="acc-grid">
      <div class="acc-l">
        <div class="acc-card rv" id="accProfileCard">
          <h3>👤 ${at("acc_profile")}</h3>
          <div class="acc-form">
            <label><span>${at("acc_name")}</span><input id="acName" value="${esc(me.name || "")}" placeholder="Vinod Singh"></label>
            <label><span>${at("acc_email")}</span><input id="acEmail" type="email" value="${esc(me.email || "")}" placeholder="you@example.com"></label>
            <label><span>${at("acc_phone")}</span><input value="+91 ${esc(S.co.phone || "")}" disabled></label>
            <button class="btn btn-acc" data-action="acc-profile-save">${at("acc_save")}</button>
          </div>
        </div>
        <div class="acc-card rv" style="--d:60ms">
          <h3>🔒 ${at("acc_pass")}</h3>
          <div class="acc-form">
            <label><span>${at("acc_pass_cur")}</span><input id="acPassCur" type="password" autocomplete="current-password"></label>
            <label><span>${at("acc_pass_new")}</span><input id="acPassNew" type="password" autocomplete="new-password"></label>
            <button class="btn btn-ghost" data-action="acc-pass-save">${at("acc_pass_save")}</button>
          </div>
        </div>
        <div class="acc-card rv" style="--d:100ms" id="accAddrCard">
          <h3>📍 ${at("acc_addr")} <button class="btn btn-acc btn-xs" data-action="acc-addr-add">＋ ${at("acc_addr_add")}</button></h3>
          <div id="accAddrList" class="acc-addr-list"><div class="sk-line"></div><div class="sk-line"></div></div>
        </div>
        <div class="acc-card rv" style="--d:140ms" id="accVehCard">
          <h3>🚗 ${at("acc_veh")} <a class="btn btn-ghost btn-xs" href="#/garage">＋ ${t("add_vehicle")}</a></h3>
          <p class="pg-note">${at("acc_veh_note")}</p>
          <div id="accVehList" class="acc-veh-list"></div>
        </div>
      </div>
      <aside class="acc-r">
        <div class="acc-card rv" style="--d:60ms">
          <h3>⚡ ${at("acc_quick")}</h3>
          <a class="acc-link" href="#/orders">📦 ${at("acc_orders")}</a>
          <a class="acc-link" href="#/returns">↩️ ${at("acc_returns")}</a>
          <a class="acc-link" href="#/wishlist">❤️ ${at("acc_wish")}</a>
          <a class="acc-link" href="#/garage">🚗 ${at("acc_garage")}</a>
        </div>
        <div class="acc-card rv" style="--d:100ms">
          <h3>↩️ ${at("acc_returns")}</h3>
          <div id="accRetMini"><div class="sk-line"></div></div>
          <a class="btn btn-ghost btn-sm" href="#/returns" style="margin-top:10px">${at("ret_title")} →</a>
        </div>
      </aside>
    </div>
  </div>`;
};

function accountSignin() {
  return `<div class="wrap acc-page acc-signin-wrap">
    <div class="acc-card rv" style="max-width:430px;margin:40px auto">
      <h3>📱 ${at("acc_signin")}</h3>
      <p class="pg-note">${at("acc_signin_d")}</p>
      <div class="acc-form">
        <div class="co-phone"><span>+91</span><input id="accPhone" type="tel" maxlength="10" placeholder="98220 30002" value="${esc(S.co.phone || "")}" oninput="var b=document.querySelector('[data-action=acc-otp-send]'); if(b) b.disabled=!/^\\d{10}$/.test(this.value)"></div>
        ${S.accOtpSent ? `
        <div class="co-otp">
          <p class="pg-note">${t("otp_sent_to")} +91 ${esc(S.accPhone || "")}</p>
          <input id="accOtp" class="otp-in" maxlength="4" inputmode="numeric" placeholder="••••">
          <button class="btn btn-acc" data-action="acc-otp-verify">${t("verify")}</button>
        </div>` : ""}
        <button class="btn btn-acc btn-block" data-action="acc-otp-send" ${/^\d{10}$/.test(S.co.phone || "") ? "" : "disabled"}>${t("next")}</button>
      </div>
    </div>
  </div>`;
}

/* ---------------- account mounts (async fills) ---------------- */
async function mountAccount() {
  if (!ASIGNED()) return;
  /* profile */
  try {
    const me = await SH_API.call("/me");
    if (me.ok) { S.accMe = me.user; renderAccountBits(me.user); }
  } catch (e) {}
  /* addresses */
  try {
    const j = await SH_API.call("/addresses");
    if (j.ok) { S.addresses = j.addresses; paintAddresses(); }
  } catch (e) {}
  /* vehicles */
  try {
    const j = await SH_API.call("/vehicles");
    if (j.ok) { paintAccVehicles(j.vehicles); }
  } catch (e) {}
  /* returns mini */
  try {
    const j = await SH_API.call("/my/returns");
    if (j.ok) paintRetMini(j.returns);
  } catch (e) {}
}
function renderAccountBits(me) {
  const n = document.getElementById("acName"); if (n && !n.value) n.value = me.name || "";
  const e = document.getElementById("acEmail"); if (e && !e.value) e.value = me.email || "";
}
function paintAddresses() {
  const host = document.getElementById("accAddrList");
  if (!host) return;
  const list = S.addresses || [];
  host.innerHTML = list.length ? list.map(a => `
    <div class="acc-addr ${a.is_default ? "on" : ""}">
      <div class="aa-main">
        <b>${esc(a.name)} ${a.is_default ? `<span class="chip c-oem">${at("acc_default")}</span>` : ""}</b>
        <span>${esc(a.addr)}, ${esc(a.city)} — ${esc(a.pin)}</span>
        <em>${esc(a.phone)}${a.landmark ? " · " + esc(a.landmark) : ""}</em>
      </div>
      <div class="aa-acts">
        ${!a.is_default ? `<button class="btn btn-ghost btn-xs" data-action="acc-addr-default" data-id="${a.id}">${at("acc_set_default")}</button>` : ""}
        <button class="btn btn-ghost btn-xs" data-action="acc-addr-edit" data-id="${a.id}">✏️ ${at("acc_addr_edit")}</button>
        <button class="btn btn-ghost btn-xs" data-action="acc-addr-del" data-id="${a.id}">🗑 ${at("acc_del")}</button>
      </div>
    </div>`).join("") : `<p class="pg-note">${t("cart_empty_d")}</p>`;
}
function paintAccVehicles(vehs) {
  const host = document.getElementById("accVehList");
  if (!host) return;
  host.innerHTML = vehs.length ? vehs.map(v => `
    <div class="acc-veh">
      <div><b>${esc(v.make)} ${esc(v.model)}</b><span>${v.year} · ${esc(v.fuel || "")}${v.variant ? " · " + esc(v.variant) : ""}</span></div>
      <div class="aa-acts">${v.plate ? `<em class="mono">${esc(v.plate)}</em>` : ""}
        <button class="btn btn-ghost btn-xs" data-action="acc-veh-del" data-id="${v.id}">🗑 ${at("acc_del")}</button></div>
    </div>`).join("") : `<p class="pg-note">${t("cart_empty_d")}</p>`;
}
function paintRetMini(rets) {
  const host = document.getElementById("accRetMini");
  if (!host) return;
  host.innerHTML = rets.length ? rets.slice(0, 3).map(r => `
    <div class="acc-ret-mini">
      <div><b>${esc(r.part_name || r.part_id)}</b><span>${esc(r.order_no || "")} · ${esc(r.seller_name || "")}</span></div>
      <span class="chip ${RET_CLR[r.status] || "c-oes"}">${at(RET_LBL[r.status] || r.status)}</span>
    </div>`).join("") : `<p class="pg-note">${at("ret_none")}</p>`;
}

/* ---------------- account actions ---------------- */
ACT["acc-otp-send"] = async function () {
  const ph = (document.getElementById("accPhone").value || "").trim();
  if (!/^\d{10}$/.test(ph)) { toast("📱 10-digit " + t("mobile_lbl"), "bad"); return; }
  const j = await SH_API.call("/auth/otp", { method: "POST", body: JSON.stringify({ phone: ph }) });
  if (!j.ok) { toast("✕ " + (j.error === "too_many_otp" ? "Too many attempts — try again in 10 minutes" : j.error), "bad"); return; }
  S.accPhone = ph; S.accOtpSent = true; S.accLastOtp = j.debug_code || null; S.co.phone = ph; save(); render();
  toast(j.debug_code ? "📩 OTP (demo): " + j.debug_code : "📩 " + t("otp_sent_to") + " +91 " + ph);
};
ACT["acc-otp-verify"] = async function () {
  const code = (document.getElementById("accOtp").value || "").trim();
  const j = await SH_API.call("/auth/verify", { method: "POST", body: JSON.stringify({ phone: S.accPhone, code }) });
  if (j.ok && j.token) {
    SH_API.token = j.token; localStorage.setItem("fd_token", j.token);
    S.co.otpOk = true; S.co.phone = S.accPhone; S.accOtpSent = false; save();
    toast("✅ " + t("verify") + " — +91 " + S.accPhone);
    hydrateAccount(); render();
  } else toast("✕ " + t("otp_bad"), "bad");
};
ACT["acc-profile-save"] = async function () {
  const body = { name: document.getElementById("acName").value.trim(), email: document.getElementById("acEmail").value.trim() };
  if (body.name.length < 2) { toast("✕ " + at("acc_name"), "bad"); return; }
  const j = await SH_API.call("/me", { method: "PUT", body: JSON.stringify(body) });
  if (j.ok) { S.accMe = j.user; toast("✅ " + at("acc_saved")); } else toast("✕ " + (j.error || ""), "bad");
};
ACT["acc-pass-save"] = async function () {
  const body = { current_password: document.getElementById("acPassCur").value, password: document.getElementById("acPassNew").value };
  if ((body.password || "").length < 8) { toast("✕ min 8", "bad"); return; }
  const j = await SH_API.call("/me", { method: "PUT", body: JSON.stringify(body) });
  if (j.ok) { toast("✅ " + at("acc_saved")); document.getElementById("acPassCur").value = ""; document.getElementById("acPassNew").value = ""; }
  else toast("✕ " + (j.error === "current_password_required" ? at("acc_pass_cur") : j.error), "bad");
};
ACT["acc-addr-del"] = async function (el) {
  const j = await SH_API.call("/addresses/" + el.dataset.id, { method: "DELETE" });
  if (j.ok) { S.addresses = j.addresses; paintAddresses(); toast("🗑 " + at("acc_del")); } else toast("✕ " + j.error, "bad");
};
ACT["acc-addr-default"] = async function (el) {
  const a = (S.addresses || []).find(x => x.id === +el.dataset.id);
  if (!a) return;
  const j = await SH_API.call("/addresses/" + a.id, { method: "PUT", body: JSON.stringify({
    name: a.name, phone: a.phone, pin: a.pin, addr: a.addr, city: a.city, state: a.state,
    landmark: a.landmark || "", is_default: true }) });
  if (j.ok) { S.addresses = j.addresses; paintAddresses(); } else toast("✕ " + j.error, "bad");
};
ACT["acc-addr-add"] = function () { addrModal(null); };
ACT["acc-addr-edit"] = function (el) { addrModal((S.addresses || []).find(x => x.id === +el.dataset.id) || null); };
ACT["acc-veh-del"] = async function (el) {
  const j = await SH_API.call("/vehicles/" + el.dataset.id, { method: "DELETE" });
  if (j.ok) { paintAccVehicles(j.vehicles); toast("🗑 " + at("acc_del")); } else toast("✕ " + j.error, "bad");
};
function addrModal(a) {
  modal(`
  <div class="modal-h"><b>${at("addr_modal_t")}</b><button class="modal-x" data-action="modal-close">✕</button></div>
  <div class="acc-form">
    <div class="grid2">
      <label><span>${t("name_lbl")} *</span><input id="amName" value="${esc(a ? a.name : (S.accMe || {}).name || "")}"></label>
      <label><span>${t("pin_lbl")} *</span><input id="amPin" maxlength="6" inputmode="numeric" value="${esc(a ? a.pin : "411001")}"></label>
    </div>
    <label><span>${t("addr_lbl")} *</span><input id="amAddr" value="${esc(a ? a.addr : "")}" placeholder="Flat 12, Shreeji Residency, MG Road"></label>
    <div class="grid2">
      <label><span>${t("city_lbl")} *</span><input id="amCity" value="${esc(a ? a.city : "Pune")}"></label>
      <label><span>${t("state_lbl")}</span><input id="amState" value="${esc(a ? (a.state || "") : "Maharashtra")}"></label>
    </div>
    <label><span>${t("landmark_lbl")}</span><input id="amLandmark" value="${esc(a ? (a.landmark || "") : "")}"></label>
    <label class="co-check"><input type="checkbox" id="amDefault" ${a && a.is_default ? "checked" : ""}><span>${at("acc_default")}</span></label>
    <div class="err" id="amErr"></div>
    <button class="btn btn-acc btn-block" id="amSave">${t("save")}</button>
  </div>`, "acc-modal");
  document.getElementById("amSave").onclick = async () => {
    const body = {
      name: document.getElementById("amName").value.trim(),
      phone: S.co.phone, pin: document.getElementById("amPin").value.trim(),
      addr: document.getElementById("amAddr").value.trim(), city: document.getElementById("amCity").value.trim(),
      state: document.getElementById("amState").value.trim(), landmark: document.getElementById("amLandmark").value.trim(),
      is_default: document.getElementById("amDefault").checked,
    };
    if (body.name.length < 2 || !/^\d{6}$/.test(body.pin) || !body.addr || !body.city) {
      document.getElementById("amErr").textContent = "✕ " + t("invalid_pin"); return;
    }
    const j = a
      ? await SH_API.call("/addresses/" + a.id, { method: "PUT", body: JSON.stringify(body) })
      : await SH_API.call("/addresses", { method: "POST", body: JSON.stringify(body) });
    if (j.ok) { S.addresses = j.addresses; closeModal(); paintAddresses(); toast("✅ " + at("acc_saved")); }
    else document.getElementById("amErr").textContent = "✕ " + (j.error || "");
  };
}

/* pull account data after sign-in (also used by api.js hydrate) */
async function hydrateAccount() {
  if (!ASIGNED()) return;
  try {
    const me = await SH_API.call("/me");
    if (!me.ok) return;
    S.accMe = me.user;
    S.addresses = me.addresses || [];
    /* merge live orders (with per-dealer shipments) into local history */
    if (Array.isArray(me.orders) && me.orders.length) {
      const byId = {}; S.orders.forEach(o => byId[o.id] = o);
      me.orders.forEach(o => { byId[o.id] = o; });
      S.orders = Object.values(byId).sort((a, b) => (a.date < b.date ? 1 : -1));
      save();
    }
    /* merge server vehicles into the local garage (server wins on duplicates) */
    if (me.vehicles && me.vehicles.length) {
      const byKey = v => v.make + "|" + v.model + "|" + v.year;
      const serverKeys = new Set(me.vehicles.map(byKey));
      const local = (S.vehicles || []).filter(v => !serverKeys.has(byKey(v)));
      S.vehicles = local.concat(me.vehicles.map(v => ({ make: v.make, model: v.model, year: v.year,
        fuel: v.fuel || "", variant: v.variant || "", plate: v.plate || "", _id: v.id })));
      save();
    }
  } catch (e) {}
}

/* ================================================================
   PAYMENT OUTCOME VIEW  (#/pay/{order_no})
   ================================================================ */
VIEWS.pay = function (r) {
  if (!ALIVE() || !ASIGNED()) return VIEWS.orders();
  const o = S.orders.find(x => x.id === r.id);
  const state = r.params.state || "";
  const amount = o ? o.total : null;
  const confetti = state === "success" ? `<div class="confetti">${Array.from({ length: 26 }, (_, i) => `<i style="--x:${Math.random() * 100}%;--d:${i * 60}ms;--c:${["#FF6B1A", "#0E7CFF", "#12A150", "#F5B301", "#E23D28"][i % 5]}"></i>`).join("")}</div>` : "";
  const card = (icon, cls, title, desc, actions) => `
    <div class="pay-hero ${cls} rv">${confetti}
      <div class="ph-ic">${icon}</div>
      <h1>${title}</h1><p>${desc}</p>
      <div class="ph-meta"><span>${at("pay_for")}</span><b class="mono">${esc(r.id || "")}</b>${amount != null ? `<span>${at("pay_amount")}</span><b>${fmt(amount)}</b>` : ""}</div>
      <div class="ph-acts">${actions}</div>
    </div>`;
  if (state === "success")
    return `<div class="wrap pay-page">${card("✓", "ok", at("pay_success_t"), at("pay_success_d"),
      `<a class="btn btn-acc btn-lg" href="#/order/${esc(r.id)}?new=1">${at("pay_view_order")} →</a>`)}</div>`;
  if (state === "failure")
    return `<div class="wrap pay-page">${card("✕", "bad", at("pay_fail_t"), at("pay_fail_d"),
      `<button class="btn btn-acc btn-lg" data-action="pay-retry" data-id="${esc(r.id)}">${at("pay_retry")}</button>
       <button class="btn btn-ghost" data-action="pay-pod" data-id="${esc(r.id)}">${at("pay_pod")}</button>
       <a class="btn btn-ghost" href="#/orders">${at("acc_orders")}</a>`)}</div>`;
  if (state === "cancelled")
    return `<div class="wrap pay-page">${card("⏸", "warn", at("pay_cancel_t"), at("pay_cancel_d"),
      `<button class="btn btn-acc btn-lg" data-action="pay-retry" data-id="${esc(r.id)}">${at("pay_retry")}</button>
       <a class="btn btn-ghost" href="#/order/${esc(r.id)}">${at("pay_view_order")}</a>`)}</div>`;
  if (state === "unavailable")
    /* v7: the COD fallback on a gateway outage respects the store policy
       (pay.cod_when_down from /api/bootstrap); when denied, retry is the only option */
    return `<div class="wrap pay-page">${card("⚠", "warn", at("pay_unavail_t"), at("pay_unavail_d"),
      `<button class="btn btn-acc btn-lg" data-action="pay-retry" data-id="${esc(r.id)}">${at("pay_retry")}</button>
       ${codWhenDown() ? `<button class="btn btn-ghost" data-action="pay-pod" data-id="${esc(r.id)}">${at("pay_pod")}</button>` : `<span class="hint" style="align-self:center">${at("pay_pod_deny")}</span>`}
       <a class="btn btn-ghost" href="#/orders">${at("acc_orders")}</a>`)}</div>`;
  /* the simulated gateway screen */
  return `<div class="wrap pay-page">
    <div class="pay-gw rv">
      <div class="pgw-head"><b>🔒 UPI / Card / NetBanking</b><span class="chip c-oem">DEMO</span></div>
      <div class="pgw-body">
        <div class="pgw-row"><span>${at("pay_for")}</span><b class="mono">${esc(r.id || "")}</b></div>
        ${amount != null ? `<div class="pgw-row"><span>${at("pay_amount")}</span><b>${fmt(amount)}</b></div>` : ""}
        <div class="pgw-mock">
          <div class="pgw-vpa"><span>vinod@upi</span><button class="btn btn-acc" data-action="pay-sim" data-id="${esc(r.id)}" data-outcome="success">${at("pay_now")}</button></div>
        </div>
        <p class="pg-note">${at("pay_sec")}</p>
        <div class="ph-acts">
          <button class="btn btn-ghost" data-action="pay-sim" data-id="${esc(r.id)}" data-outcome="failure">${at("pay_fail_sim")}</button>
          <button class="btn btn-ghost" data-action="pay-sim" data-id="${esc(r.id)}" data-outcome="cancel">${at("pay_cancel")}</button>
          <button class="btn btn-ghost" data-action="pay-sim" data-id="${esc(r.id)}" data-outcome="unavailable">${at("pay_unavail_sim")}</button>
        </div>
      </div>
    </div>
  </div>`;
};
ACT["pay-sim"] = async function (el) {
  const outcome = el.dataset.outcome;
  const id = el.dataset.id;
  el.disabled = true; el.textContent = at("pay_processing");
  const j = await SH_API.call("/pay/simulate", { method: "POST", body: JSON.stringify({ order_no: id, outcome }) });
  if (j.ok) {
    const o = S.orders.find(x => x.id === id);
    if (o && j.order) {
      o.status = j.order.status; o.payment_status = j.order.payment_status; o.pay = j.order.pay === "online" ? "upi" : (j.order.pay || o.pay);
      if (j.order.status_label) o.status_label = j.order.status_label;
      save();
    }
    go("#/pay/" + id + "?state=" + (outcome === "success" ? "success" : outcome === "failure" ? "failure" : outcome === "unavailable" ? "unavailable" : "cancelled"));
    if (outcome === "success") toast("🎉 " + at("pay_success_t"));
    render();
  } else {
    el.disabled = false;
    if (j.error === "already_paid") { go("#/pay/" + id + "?state=success"); render(); return; }
    toast("✕ " + (j.error === "cod_disabled" ? at("pay_pod_deny") : (j.error || "")), "bad");
  }
};
ACT["pay-retry"] = function (el) { go("#/pay/" + el.dataset.id); render(); };
ACT["pay-pod"] = async function (el) {
  const id = el.dataset.id;
  const j = await SH_API.call("/pay/simulate", { method: "POST", body: JSON.stringify({ order_no: id, outcome: "pod" }) });
  if (j.ok) {
    const o = S.orders.find(x => x.id === id);
    if (o) { o.pay = "cod"; o.status = 2; save(); }
    toast("✅ " + at("pay_pod"));
    go("#/order/" + id); render();
  } else toast("✕ " + (j.error || ""), "bad");
};

/* ================================================================
   ORDER VIEW OVERRIDE — per-dealer shipment cards (live orders)
   ================================================================ */
const VIEWS_ORDER_PREV6 = VIEWS.order;
VIEWS.order = function (r) {
  const o = S.orders.find(x => x.id === r.id) || S.orders[0];
  if (!o) return VIEWS_ORDER_PREV6(r);
  if (!o.shipments || !o.shipments.length) return VIEWS_ORDER_PREV6(r);
  /* live order with per-dealer shipments */
  const stage = orderStage(o);
  const payLbl = { paid: t("verify") + " ✓", pending: "Pending", failed: at("pay_fail_t"), refunded: at("ret_refund") }[o.payment_status] || (o.payment_status || "");
  const confetti = stage >= 1 && r.params.new ? `<div class="confetti">${Array.from({ length: 26 }, (_, i) => `<i style="--x:${Math.random() * 100}%;--d:${i * 60}ms;--c:${["#FF6B1A", "#0E7CFF", "#12A150", "#F5B301", "#E23D28"][i % 5]}"></i>`).join("")}</div>` : "";
  const canReturn = ["shipped", "delivered", "partially_delivered"].includes(o.status_label);
  return `<div class="wrap order-page">
    ${confetti}
    <div class="ord-hero rv">
      <div class="oh-check">${o.payment_status === "failed" ? "✕" : "✓"}</div>
      <div><h1>${o.payment_status === "failed" ? at("pay_fail_t") : stage >= 5 ? t("st5") : t("order_ok_t")}</h1>
      <p>${t("order_ok_d")}</p></div>
      <div class="oh-id"><span>${t("order_no")}</span><b>${esc(o.id)}</b><em>${esc(o.date)}</em></div>
    </div>
    ${o.payment_status === "pending" && o.pay !== "cod" ? `
    <div class="pay-due rv">
      <span>⏳ Payment pending</span>
      <a class="btn btn-acc btn-sm" href="#/pay/${esc(o.id)}">${at("pay_now")} · ${fmt(o.total)}</a>
    </div>` : ""}
    <div class="ord-grid">
      <div class="ord-l">
        ${o.shipments.map((sh, i) => `
        <div class="tl-card ship-card rv" style="--d:${i * 70}ms">
          <div class="ship-head">
            <h3>🚚 ${at("ord_shipments")} · ${esc(sh.seller_name || sh.seller)}</h3>
            ${shipPill(sh.status)}
          </div>
          <div class="ship-items">
            ${(sh.items || []).map(it => { const p = partById(it.p);
              const retQ = it.ret | 0, retOpen = it.ret_open | 0;
              const retTag = retQ >= it.q ? ` <span class="chip c-refb">returned</span>` : retQ > 0 ? ` <span class="chip c-refb">×${retQ} returned</span>` : retOpen > 0 ? ` <span class="chip c-oes">return pending</span>` : "";
              return `
            <div class="mini-item">${p ? `<img src="img/${p.img}.jpg" alt="" loading="lazy">` : ""}
              <div><span>${esc(it.name)}${retTag}</span><em>×${it.q} · ${esc(condLabel(it.cond))}</em></div>
              <b>${fmt(it.price * it.q)}</b></div>`; }).join("")}
          </div>
          <div class="ship-meta">
            <div><em>${t("payment")}</em><b>${esc(payLbl)}${sh.pay_status === "refunded" || sh.pay_status === "part_refunded" ? " · " + (sh.pay_status === "part_refunded" ? "Partially refunded" : at("ret_refund")) : ""}</b></div>
            <div><em>${t("courier")}</em><b>${sh.courier ? esc(sh.courier) : "—"}</b></div>
            <div><em>${t("tracking")}</em><b class="mono">${sh.tracking_no ? esc(sh.tracking_no) : at("ord_no_tracking")}</b></div>
          </div>
          <div class="ship-acts">
            <button class="btn btn-ghost btn-sm" data-action="invoice" data-id="${esc(o.id)}" data-seller="${esc(sh.seller)}">🧾 ${at("ord_invoice")}</button>
            ${canReturn ? `<button class="btn btn-ghost btn-sm" data-action="ret-open" data-id="${esc(o.id)}" data-seller="${esc(sh.seller)}">↩️ ${at("ord_return")}</button>` : ""}
            ${sh.tracking_no ? `<a class="btn btn-ghost btn-sm" target="_blank" rel="noopener" href="${trackUrl(sh.courier, sh.tracking_no)}">📍 ${at("ord_track")}</a>` : ""}
          </div>
        </div>`).join("")}
        <div class="tl-card rv" style="--d:120ms">
          <h3>${t("order_total")} — ${fmt(o.total)}</h3>
          <div class="sum-row"><span>${t("subtotal")}</span><b>${fmt(o.subtotal != null ? o.subtotal : o.total)}</b></div>
          ${o.discount ? `<div class="sum-row ok"><span>${t("discount")}${o.coupon ? " (" + esc(o.coupon) + ")" : ""}</span><b>−${fmt(o.discount)}</b></div>` : ""}
          ${(o.fee || o.remote_fee) ? `<div class="sum-row"><span>${t("delivery_fee")}</span><b>${fmt((o.fee || 0) + (o.remote_fee || 0))}</b></div>` : ""}
          <div class="sum-row total"><span>${t("total")}</span><b>${fmt(o.total)}</b></div>
          <div class="ord-acts">
            <button class="btn btn-ghost btn-sm" data-action="reorder" data-id="${esc(o.id)}">↺ ${t("reorder")}</button>
          </div>
        </div>
      </div>
      <aside class="ord-r">
        <div class="tl-card rv" style="--d:60ms">
          <h4>${t("step2")}</h4>
          ${o.addr ? `<p class="ord-addr">${esc(o.addr.name)}<br>${esc(o.addr.addr)}<br>${esc(o.addr.city)} — ${esc(o.addr.pin)}<br>${esc(o.addr.state || "")}</p>` : `<p class="ord-addr">—</p>`}
          ${o.veh ? `<p class="ord-veh">🚗 ${esc(o.veh)} <small>(packing slip reference)</small></p>` : ""}
        </div>
        <div class="tl-card rv" style="--d:100ms">
          <h4>${t("pay_method")}</h4>
          <p class="ord-pay">${{ upi: t("pm_upi"), card: t("pm_card"), nb: t("pm_nb"), cod: "COD" }[o.pay] || esc(o.pay || "")} · ${fmt(o.total)} · <b>${esc(payLbl)}</b></p>
        </div>
        <div class="tl-card rv" style="--d:140ms">
          <h4>${t("timeline")}</h4>
          <div class="ship-ev">
            ${(o.events || []).slice(-8).map(ev => `<div class="ev"><b>${esc(stLabel(ev.status))}</b> — ${esc(ev.note || "")}<br><span class="hint">${esc(ev.at || "")}</span></div>`).join("") || "—"}
          </div>
        </div>
        <div class="tl-card help-card rv" style="--d:180ms">
          <h4>${t("need_help") || t("sp_title")}</h4>
          <a class="btn btn-ghost btn-sm" href="#/returns">${at("acc_returns")}</a>
        </div>
      </aside>
    </div>
  </div>`;
};
function stLabel(st) {
  const map = { placed: t("st1"), confirmed: t("st2"), packed: t("st2"), shipped: t("st3"), delivered: t("st5"), cancelled: t("cancel_ord"), refund: at("ret_refund") };
  return map[st] || st;
}

/* ORDERS list override — shipment chips per order */
const VIEWS_ORDERS_PREV6 = VIEWS.orders;
VIEWS.orders = function () {
  if (!S.orders.length) return `<div class="wrap empty-state rv"><div class="es-ic">📦</div><h2>${t("no_orders")}</h2><p>${t("cart_empty_d")}</p><a class="btn btn-acc" href="#/search">${t("keep_shopping")}</a></div>`;
  return `<div class="wrap orders-page">
    <h1 class="pg-title rv">${t("my_orders")}</h1>
    <div class="ord-list">
    ${S.orders.map((o, i) => {
      const stage = orderStage(o);
      const stageLbl = o.status_label === "partially_delivered" ? at("ord_partial") : t(["st1", "st2", "st3", "st4", "st5"][Math.max(0, Math.min(4, stage - 1))]);
      const ships = (o.shipments || []).map(sh => `<span class="chip ${sh.status === "delivered" ? "c-oem" : "c-oes"}" title="${esc(sh.seller_name || "")}">${esc((sh.seller_name || sh.seller).slice(0, 14))}: ${at(SHIP_LBL[sh.status] || sh.status)}</span>`).join(" ");
      return `<a class="ord-row rv" href="#/order/${o.id}" style="--d:${i * 60}ms">
        <div class="or-l">
          <span class="or-id">${o.id}</span><em>${o.date}${o.payment_status && o.payment_status !== "paid" ? " · " + esc(o.payment_status) : ""}</em>
          <div class="or-thumbs">${o.items.slice(0, 4).map(it => { const p = partById(it.p); return p ? `<img src="img/${p.img}.jpg" alt="" loading="lazy">` : ""; }).join("")}</div>
        </div>
        <div class="or-mid"><b>${esc(o.items[0] ? (o.items[0].name || "").slice(0, 40) : "")}${o.items.length > 1 ? ` +${o.items.length - 1}` : ""}</b>
          ${ships ? `<div class="or-ships">${ships}</div>` : ""}
          <div class="or-prog"><i style="width:${stage / 5 * 100}%"></i></div><small>${stageLbl}</small></div>
        <div class="or-r"><b>${fmt(o.total)}</b><span class="chip ${stage === 5 ? "c-oem" : "c-oes"}">${stageLbl}</span></div>
      </a>`;
    }).join("")}
    </div>
  </div>`;
};

/* invoice (live): tax invoice per dealer shipment */
const ACT_INVOICE_PREV6 = ACT["invoice"];
ACT["invoice"] = async function (el) {
  const o = S.orders.find(x => x.id === el.dataset.id);
  if (!ALIVE() || !o || !ASIGNED()) return ACT_INVOICE_PREV6(el);
  const j = await SH_API.call("/invoice/" + encodeURIComponent(o.id));
  if (!j.ok) { toast("✕ " + (j.error || ""), "bad"); return; }
  const inv = j.invoice;
  const sellerFilter = el.dataset.seller;
  const list = sellerFilter ? inv.invoices.filter(x => x.seller === sellerFilter) : inv.invoices;
  printInvoices(inv, list);
};
function printInvoices(inv, list) {
  const w = window.open("", "_blank", "width=860,height=940");
  if (!w) { toast("popup blocked", "bad"); return; }
  w.document.write(`<!DOCTYPE html><html><head><meta charset="utf-8"><title>${esc(inv.order_no)}</title>
  <style>
    body{font:13px/1.5 Inter,system-ui,sans-serif;color:#182338;margin:30px}
    .inv{border:1.5px solid #E3E9F2;border-radius:12px;margin-bottom:26px;overflow:hidden}
    .hd{display:flex;justify-content:space-between;background:#FFF1E8;padding:14px 18px}
    .brand{font-size:20px;font-weight:800}.brand b{color:#FF6B1A}
    .meta{font-size:11.5px;color:#5B6B85;text-align:right}
    .body{padding:14px 18px}
    .seller{display:flex;justify-content:space-between;font-size:12px;color:#5B6B85;border-bottom:1px dashed #E3E9F2;padding-bottom:8px;margin-bottom:8px}
    table{width:100%;border-collapse:collapse;font-size:12px}
    th{background:#F2F5FA;text-align:left;padding:6px 8px;border-bottom:1.5px solid #E3E9F2;text-transform:uppercase;font-size:10px;letter-spacing:.05em;color:#5B6B85}
    td{padding:6px 8px;border-bottom:1px solid #EEF2F8}
    .r{text-align:right}.mono{font-family:ui-monospace,Menlo,monospace;font-size:11px}
    .tot td{border:0;padding:3px 8px}
    .trk{font-size:11px;color:#5B6B85;margin-top:8px}
  </style></head><body>
  ${list.map(x => `
  <div class="inv">
    <div class="hd">
      <div><div class="brand">FIXIT<b>DRIVE</b></div><div style="font-size:11px;color:#5B6B85">India · genuine &amp; OEM-quality auto parts</div></div>
      <div class="meta">TAX INVOICE<br><b class="mono">${esc(x.invoice_no)}</b><br>${esc(String(inv.date).slice(0, 10))}<br>${esc(inv.payment_method.toUpperCase())} · ${esc(inv.payment_status)}</div>
    </div>
    <div class="body">
      <div class="seller">
        <div><b>Sold by:</b> ${esc(x.seller_name)}${x.seller_gstin ? " · GSTIN " + esc(x.seller_gstin) : ""}${x.seller_city ? " · " + esc(x.seller_city) : ""}</div>
        <div><b>Ship to:</b> ${esc(inv.customer.name)} · ${esc(inv.customer.phone)}<br>${esc(inv.customer.addr.addr)}, ${esc(inv.customer.addr.city)} ${esc(inv.customer.addr.pin)}</div>
      </div>
      <table><thead><tr><th>Part</th><th>OEM</th><th>HSN</th><th>Cond</th><th class="r">Qty</th><th class="r">Rate</th><th class="r">Amount</th></tr></thead><tbody>
      ${x.items.map(it => `<tr><td>${esc(it.name)}</td><td class="mono">${esc(it.oem || "—")}</td><td class="mono">${esc(it.hsn || "—")}</td><td>${esc(it.cond)}</td><td class="r">${it.qty}</td><td class="r">${fmt(it.price)}</td><td class="r"><b>${fmt(it.line)}</b></td></tr>`).join("")}
      </tbody></table>
      <table class="tot" style="margin-top:6px">
        <tr><td>Shipment subtotal</td><td class="r">${fmt(x.subtotal)}</td></tr>
        ${inv.totals.discount ? `<tr><td>Discount${inv.totals.coupon ? " (" + esc(inv.totals.coupon) + ")" : ""} (order-level)</td><td class="r">−${fmt(inv.totals.discount)}</td></tr>` : ""}
        ${inv.totals.fee || inv.totals.remote_fee ? `<tr><td>Delivery (order-level)</td><td class="r">${fmt((inv.totals.fee || 0) + (inv.totals.remote_fee || 0))}</td></tr>` : ""}
        <tr><td><b>Shipment total</b></td><td class="r"><b>${fmt(x.subtotal)}</b></td></tr>
      </table>
      <div class="trk">${x.courier ? "Courier: <b>" + esc(x.courier) + "</b> · AWB <b class='mono'>" + esc(x.tracking_no || "") + "</b> · " + esc(x.shipment_status) : "Awaiting dispatch"}</div>
    </div>
  </div>`).join("")}
  <p style="font-size:11px;color:#8896AE">Prices inclusive of GST · One tax invoice per dealer shipment — order ${esc(inv.order_no)}${inv.vehicle ? " · vehicle: " + esc(inv.vehicle) : ""}</p>
  </body></html>`);
  w.document.close();
  setTimeout(() => w.print(), 350);
}

/* ================================================================
   RETURNS VIEW + return case flow
   ================================================================ */
VIEWS.returns = function () {
  if (!ALIVE()) return `<div class="wrap empty-state rv"><div class="es-ic">↩️</div><h2>${at("ret_title")}</h2><p>${at("acc_demo")}</p><a class="btn btn-acc" href="#/home">Fixit Drive</a></div>`;
  if (!ASIGNED()) return accountSignin();
  return `<div class="wrap ret-page">
    <h1 class="pg-title rv">${at("ret_title")}</h1>
    <p class="pg-note rv">${at("ret_refund_note")}</p>
    <div id="retList" class="ret-list">
      <div class="tl-card rv"><div class="sk-line"></div><div class="sk-line"></div></div>
    </div>
  </div>`;
};
async function mountReturns() {
  const host = document.getElementById("retList");
  if (!host || !ASIGNED()) return;
  try {
    const j = await SH_API.call("/my/returns");
    const rets = j.ok ? j.returns : [];
    host.innerHTML = rets.length ? rets.map((r, i) => `
      <div class="tl-card ret-case rv" style="--d:${i * 60}ms">
        <div class="ret-head">
          <div>
            <b>${esc(r.part_name || r.part_id)}</b> ×${r.qty}
            <div class="pg-note">${esc(r.order_no)} · ${esc(r.seller_name || r.seller)} · ${esc(r.kind === "rto" ? "RTO" : "Return")} · ${esc(String(r.created_at || "").slice(0, 10))}</div>
          </div>
          <div class="ret-right">
            <span class="chip ${RET_CLR[r.status] || "c-oes"}">${at(RET_LBL[r.status] || r.status)}</span>
            ${r.refund != null ? `<b class="ret-amt">−${fmt(r.refund)}</b>` : `<b class="ret-amt">${fmt(r.amount)}</b>`}
          </div>
        </div>
        <div class="ret-reason">“${esc(r.reason)}”${r.comment ? ` — <span class="pg-note">${esc(r.comment)}</span>` : ""}</div>
        <div class="ret-tl">
          ${(r.events || []).map(e => `
          <div class="ev ${e.kind === "message" ? "msg" : ""}">
            <b>${e.kind === "message" ? "💬" : "•"} ${esc(e.actor || e.who)}</b> — ${esc(e.body)}
            <span class="hint">${esc(String(e.at || "").replace("T", " ").slice(0, 16))}</span>
          </div>`).join("")}
        </div>
      </div>`).join("") : `<div class="empty-mini rv"><p>${at("ret_none")}</p><a class="btn btn-ghost btn-sm" href="#/orders">${at("acc_orders")} →</a></div>`;
  } catch (e) { host.innerHTML = `<p class="pg-note">—</p>`; }
}

/* return request modal: exact item + dealer + reason */
const RET_REASONS = ["Wrong part received", "Part does not fit my vehicle", "Damaged in transit", "Quality not as described", "No longer needed"];
ACT["ret-open"] = function (el) {
  const o = S.orders.find(x => x.id === el.dataset.id);
  if (!o) return;
  const seller = el.dataset.seller;
  const items = o.items.filter(it => !seller || it.seller === seller);
  modal(`
  <div class="modal-h"><b>↩️ ${at("ret_open")}</b><button class="modal-x" data-action="modal-close">✕</button></div>
  <div class="acc-form">
    <label><span>${at("ret_pick_item")}</span>
      <select id="rtItem">${items.map(it => `<option value="${esc(it.p)}|${esc(it.seller)}">${esc(it.name)} — ${esc(it.seller_name || it.seller)} (${esc(condLabel(it.cond))}) ×${it.q}</option>`).join("")}</select>
    </label>
    <label><span>${at("ret_reason")} *</span>
      <select id="rtReason">${RET_REASONS.map(r => `<option>${r}</option>`).join("")}</select>
    </label>
    <label><span>${at("ret_comment")}</span><textarea id="rtComment" rows="3" placeholder="${at("ret_reason_ph")}"></textarea></label>
    <div class="err" id="rtErr"></div>
    <button class="btn btn-acc btn-block" id="rtSubmit">${at("ret_submit")}</button>
  </div>`, "acc-modal");
  document.getElementById("rtSubmit").onclick = async () => {
    const [pid, sid] = document.getElementById("rtItem").value.split("|");
    const j = await SH_API.call("/returns", { method: "POST", body: JSON.stringify({
      order_no: o.id, part_id: pid, seller_id: sid, kind: "return",
      reason: document.getElementById("rtReason").value,
      comment: document.getElementById("rtComment").value.trim() }) });
    if (j.ok) { closeModal(); toast("✅ " + at("ret_requested")); go("#/returns"); render(); }
    else document.getElementById("rtErr").textContent = "✕ " + ({
      return_exists: "A return is already open for this item",
      not_returnable: "This order can't be returned yet",
    }[j.error] || j.error);
  };
};

/* ================================================================
   CHECKOUT UPGRADES — saved addresses + per-line carry-through
   ================================================================ */
document.addEventListener("view:rendered", ev => {
  const r = ev.detail || {};
  if (r.name === "account" || (r.name === "checkout" && S.accOtpSent)) mountAccount();
  if (r.name === "account") { /* handled above */ }
  if (r.name === "returns") mountReturns();
  if (r.name === "checkout" && ASIGNED()) mountCheckoutExtras();
  if (r.name === "pay" && ASIGNED()) syncOneOrder(r.id);
});

/* refresh a single order from the server (keeps shipment data fresh) */
async function syncOneOrder(orderNo) {
  try {
    const j = await SH_API.call("/orders/" + encodeURIComponent(orderNo));
    if (j.ok && j.order) {
      const idx = S.orders.findIndex(x => x.id === orderNo);
      if (idx >= 0) { S.orders[idx] = Object.assign(S.orders[idx], j.order); save(); }
      const hero = document.querySelector(".pay-hero, .pay-gw");
      if (hero && j.order.payment_status === "paid" && !location.hash.includes("state=success")) {
        go("#/pay/" + orderNo + "?state=success"); render();
      }
    }
  } catch (e) {}
}

/* saved-address chips + save-this-address checkbox inside checkout step 2 */
function mountCheckoutExtras() {
  const card = document.querySelector(".co-card");
  if (!card || document.getElementById("coSavedAddr")) return;
  const list = S.addresses || [];
  const wrap = document.createElement("div");
  wrap.id = "coSavedAddr";
  wrap.className = "co-saved";
  wrap.innerHTML = `
    <div class="cs-head">📍 ${at("co_saved_addr")}</div>
    <div class="cs-chips">
      ${list.map((a, i) => `<button type="button" class="cs-chip" data-i="${i}">
        <b>${esc(a.name)}</b><span>${esc(a.addr)}, ${esc(a.city)} ${esc(a.pin)}</span></button>`).join("")}
    </div>
    <label class="co-check"><input type="checkbox" id="coSaveAddr" checked><span>${at("addr_save_new")}</span></label>`;
  card.insertBefore(wrap, card.firstChild.nextSibling);
  wrap.querySelectorAll(".cs-chip").forEach(b => b.addEventListener("click", () => {
    const a = list[+b.dataset.i];
    const set = (id, v) => { const el = document.getElementById(id); if (el != null) el.value = v != null ? v : ""; };
    set("adName", a.name); set("adPin", a.pin); set("adAddr", a.addr); set("adCity", a.city);
    set("adState", a.state); set("adLandmark", a.landmark);
    S.co.addrId = a.id;
    wrap.querySelectorAll(".cs-chip").forEach(x => x.classList.remove("on"));
    b.classList.add("on");
    toast("📍 " + at("addr_use"));
  }));
}
/* clear the picked saved address whenever the user edits the form manually */
document.addEventListener("input", ev => {
  if (["adName", "adPin", "adAddr", "adCity"].includes(ev.target.id)) S.co.addrId = null;
});

/* after a successful order, offer to save the address (checkbox above) */
async function maybeSaveAddress(addr) {
  const chk = document.getElementById("coSaveAddr");
  if (!chk || !chk.checked || !addr || !addr.name) return;
  try {
    const j = await SH_API.call("/addresses", { method: "POST", body: JSON.stringify({
      name: addr.name, phone: addr.phone, pin: addr.pin, addr: addr.addr, city: addr.city,
      state: addr.state || "", landmark: addr.landmark || "" }) });
    if (j.ok) S.addresses = j.addresses;
  } catch (e) {}
}

/* ================================================================
   HEADER account chip state
   ================================================================ */
function paintAccountChip() {
  const chip = document.getElementById("navAccount");
  if (!chip) return;
  const lbl = document.getElementById("navAccLbl");
  if (ASIGNED()) {
    chip.classList.add("on");
    if (lbl) lbl.textContent = "+91 " + String(S.co.phone || "").slice(0, 5) + " " + String(S.co.phone || "").slice(5);
  } else {
    chip.classList.remove("on");
    if (lbl) lbl.textContent = at("acc_signin");
  }
}
document.addEventListener("view:rendered", () => paintAccountChip());

/* logout from the account page footer link */
ACT["acc-logout"] = function () {
  SH_API.token = ""; localStorage.removeItem("fd_token");
  S.co.otpOk = false; S.co.step = 1; S.accMe = null; S.addresses = [];
  save(); toast("👋 Signed out"); go("#/home"); render();
};

/* boot-time: if signed in, pull account + fresh order data */
(function () {
  if (ASIGNED()) hydrateAccount();
})();
