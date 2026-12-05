/* Fixit Drive Dealer v3 — core: i18n, helpers, shell, router, login. Vanilla JS. */
"use strict";

/* ================= i18n ================= */
const I18N = {
en: {
  app: "Dealer",
  nav_over: "Overview", nav_manage: "Manage",
  nav_dash: "Dashboard", nav_listings: "Listings", nav_orders: "Orders", nav_payouts: "Payouts", nav_store: "Store",
  storefront: "Storefront", signout: "Sign out",
  lg_sub: "Dealer portal — manage your listings, orders and payouts.",
  lg_email: "Email", lg_pass: "Password", lg_btn: "Sign in",
  lg_creds: "Wrong email or password.", lg_failed: "Sign-in failed: ",
  sub_dash: "Your store at a glance", sub_listings: "Your catalogue offers — price, stock, ETA",
  sub_orders: "Accept, pack and dispatch", sub_payouts: "Settlements and payout schedule",
  sub_store: "Store profile and password",
  kpi_rev: "Revenue", kpi_orders: "Orders", kpi_aov: "Avg order", kpi_7: "7 days", kpi_30: "30 days", kpi_90: "90 days",
  kpi_accept: "To accept", kpi_ship: "To ship", kpi_low: "Low stock", kpi_oos: "Out of stock",
  kpi_next: "Next payout", kpi_rating: "Rating",
  todo: "Action centre", todo_accept: "Awaiting your acceptance", todo_ship: "Ready to ship",
  todo_low: "Low stock (≤5)", todo_oos: "Out of stock", todo_none: "All clear — nothing pending",
  chart_rev: "Revenue", chart_orders: "Orders", cat_mix: "Category mix (your revenue)", top_parts: "Your best sellers",
  no_data: "No data yet", all_time: "All time",
  orders_t: "Orders", search_ph: "Order no / customer", status: "Status", all: "All", pay_method: "Payment",
  order: "Order", customer: "Customer", items: "Items", my_value: "My value", my_items: "My items",
  payment: "Payment", placed_on: "Placed on", actions: "Actions", view: "View",
  accept: "Accept", ship: "Ship", accepted: "Accepted", shipped: "Shipped",
  courier: "Courier", tracking: "Tracking no.", courier_ph: "Delhivery / BlueDart / DTDC…", tracking_ph: "AWB / tracking number",
  save_tracking: "Save & ship", multi_note: "Multi-seller order — your part is dispatched separately; Fixit Drive consolidates the delivery.",
  no_tracking: "Not shipped yet", already_accepted: "You already accepted this order.",
  timeline: "Timeline", group_items: "Items sold by you",
  st_placed: "Placed", st_confirmed: "Confirmed", st_packed: "Packed", st_shipped: "Shipped",
  st_delivered: "Delivered", st_cancelled: "Cancelled",
  pay_pending: "Pending", pay_paid: "Paid", pay_failed: "Failed", pay_refunded: "Refunded",
  pm_cod: "COD", pm_razorpay: "Online",
  listings_t: "Listings", add_listing: "Add listing", edit_listing: "Edit listing",
  part: "Part", cond: "Condition", price: "Price", stock: "Stock", eta: "ETA (days)", preorder: "Pre-order",
  market_low: "Market lowest", cheapest: "Cheapest", cond_OES: "OES (original)", cond_OEA: "OEA (aftermarket)",
  cond_OEM: "OEM (genuine)", cond_N: "New",
  pick_part: "Find a part", pick_ph: "Type a part name, OEM number or id…", chosen: "Selected part",
  save: "Save", close: "Close", delete: "Delete", edit: "Edit", confirm_del: "Remove this listing from the marketplace?",
  saved: "Saved", updated: "Updated", deleted: "Deleted", required: "Price and stock are required.",
  error_occurred: "Error: ", yes: "Yes", no: "No",
  payouts_t: "Payouts", po_gross: "Gross", po_comm: "Commission", po_gw: "Gateway fee", po_net: "Net",
  po_date: "Expected payout", po_status: "Status", po_note: "Settlements are released T+7 days after delivery. Commission and gateway fees are deducted from your gross.",
  po_next: "Processing (T+7)", po_transit: "In transit", po_paid: "Paid out", export_csv: "Export CSV",
  st_processing: "Processing", st_in_transit: "In transit", st_paidout: "Paid",
  store_t: "Store profile", st_name: "Store name", st_city: "City", st_type: "Business type",
  st_spec: "Specialisation", st_plan: "Plan", st_verified: "Verified dealer", st_since: "Selling since",
  st_rating: "Rating", st_ret: "Return rate", st_orders_cnt: "Orders shipped",
  change_pass: "Change password", cur_pass: "Current password", new_pass: "New password",
  page_of: "Page {p} / {n}", prev: "Previous", next: "Next",
  inv_title: "TAX INVOICE", inv_order: "Order", inv_date: "Date", inv_pay: "Payment", inv_sold_by: "Sold by",
  inv_note: "All applicable taxes are included in the prices.", inv_thanks: "Thank you for selling on Fixit Drive!",
  qty: "Qty", unit_price: "Rate", amount: "Amount", inv_status: "Status", print_invoice: "Print invoice",
  no_offers: "No listings yet — add your first offer.", sort_name: "Name", sort_price: "Price", sort_stock: "Stock",
},
hi: {
  app: "डीलर",
  nav_over: "ओवरव्यू", nav_manage: "प्रबंधन",
  nav_dash: "डैशबोर्ड", nav_listings: "लिस्टिंग", nav_orders: "ऑर्डर", nav_payouts: "पेआउट", nav_store: "स्टोर",
  storefront: "स्टोरफ्रंट", signout: "साइन आउट",
  lg_sub: "डीलर पोर्टल — अपनी लिस्टिंग, ऑर्डर और पेआउट प्रबंधित करें।",
  lg_email: "ईमेल", lg_pass: "पासवर्ड", lg_btn: "साइन इन",
  lg_creds: "गलत ईमेल या पासवर्ड।", lg_failed: "साइन-इन विफल: ",
  sub_dash: "आपकी दुकान एक नज़र में", sub_listings: "आपकी कैटलॉग ऑफर — कीमत, स्टॉक, ETA",
  sub_orders: "स्वीकारें, पैक करें और भेजें", sub_payouts: "सेटलमेंट और पेआउट शेड्यूल",
  sub_store: "स्टोर प्रोफ़ाइल और पासवर्ड",
  kpi_rev: "आमदनी", kpi_orders: "ऑर्डर", kpi_aov: "औसत ऑर्डर", kpi_7: "7 दिन", kpi_30: "30 दिन", kpi_90: "90 दिन",
  kpi_accept: "स्वीकारना है", kpi_ship: "भेजना है", kpi_low: "कम स्टॉक", kpi_oos: "स्टॉक खत्म",
  kpi_next: "अगला पेआउट", kpi_rating: "रेटिंग",
  todo: "एक्शन सेंटर", todo_accept: "आपकी स्वीकृति की प्रतीक्षा", todo_ship: "शिपिंग के लिए तैयार",
  todo_low: "कम स्टॉक (≤5)", todo_oos: "स्टॉक खत्म", todo_none: "सब ठीक है — कुछ भी लंबित नहीं",
  chart_rev: "आमदनी", chart_orders: "ऑर्डर", cat_mix: "श्रेणी मिश्रण (आपकी आमदनी)", top_parts: "आपके टॉप पार्ट्स",
  no_data: "अभी डेटा नहीं", all_time: "कुल",
  orders_t: "ऑर्डर", search_ph: "ऑर्डर नं / ग्राहक", status: "स्थिति", all: "सभी", pay_method: "भुगतान",
  order: "ऑर्डर", customer: "ग्राहक", items: "आइटम", my_value: "मेरा मूल्य", my_items: "मेरे आइटम",
  payment: "भुगतान", placed_on: "ऑर्डर तारीख", actions: "कार्य", view: "देखें",
  accept: "स्वीकारें", ship: "भेजें", accepted: "स्वीकृत", shipped: "भेज दिया",
  courier: "कूरियर", tracking: "ट्रैकिंग नं.", courier_ph: "Delhivery / BlueDart / DTDC…", tracking_ph: "AWB / ट्रैकिंग नंबर",
  save_tracking: "सेव करें और भेजें", multi_note: "मल्टी-सेलर ऑर्डर — आपका पार्ट अलग से भेजा जाता है; Fixit Drive डिलीवरी संभालता है।",
  no_tracking: "अभी नहीं भेजा गया", already_accepted: "आपने यह ऑर्डर पहले ही स्वीकार कर लिया है।",
  timeline: "टाइमलाइन", group_items: "आपके बेचे गए आइटम",
  st_placed: "प्लेस्ड", st_confirmed: "कन्फर्म", st_packed: "पैक", st_shipped: "शिप",
  st_delivered: "डिलीवर", st_cancelled: "रद्द",
  pay_pending: "प्रलंबित", pay_paid: "पेड", pay_failed: "विफल", pay_refunded: "रिफंड",
  pm_cod: "COD", pm_razorpay: "ऑनलाइन",
  listings_t: "लिस्टिंग", add_listing: "लिस्टिंग जोड़ें", edit_listing: "लिस्टिंग संपादित करें",
  part: "पार्ट", cond: "स्थिति", price: "कीमत", stock: "स्टॉक", eta: "ETA (दिन)", preorder: "प्री-ऑर्डर",
  market_low: "बाज़ार में सबसे कम", cheapest: "सबसे सस्ती", cond_OES: "OES (ओरिजिनल)", cond_OEA: "OEA (आफ्टरमार्केट)",
  cond_OEM: "OEM (जेन्यूइन)", cond_N: "नया",
  pick_part: "पार्ट खोजें", pick_ph: "पार्ट का नाम, OEM नंबर या id लिखें…", chosen: "चयनित पार्ट",
  save: "सेव", close: "बंद करें", delete: "हटाएं", edit: "संपादित करें", confirm_del: "यह लिस्टिंग मार्केटप्लेस से हटाएं?",
  saved: "सेव हो गया", updated: "अपडेट हो गया", deleted: "हटा दिया गया", required: "कीमत और स्टॉक ज़रूरी हैं।",
  error_occurred: "त्रुटि: ", yes: "हाँ", no: "नहीं",
  payouts_t: "पेआउट", po_gross: "ग्रॉस", po_comm: "कमीशन", po_gw: "गेटवे शुल्क", po_net: "नेट",
  po_date: "संभावित पेआउट", po_status: "स्थिति", po_note: "डिलीवरी के T+7 दिन बाद सेटलमेंट जारी होता है। कमीशन और गेटवे शुल्क ग्रॉस से काटे जाते हैं।",
  po_next: "प्रोसेसिंग (T+7)", po_transit: "ट्रांज़िट में", po_paid: "भुगतान हुआ", export_csv: "CSV निर्यात",
  st_processing: "प्रोसेसिंग", st_in_transit: "ट्रांज़िट में", st_paidout: "पेड",
  store_t: "स्टोर प्रोफ़ाइल", st_name: "स्टोर का नाम", st_city: "शहर", st_type: "व्यवसाय प्रकार",
  st_spec: "विशेषज्ञता", st_plan: "प्लान", st_verified: "सत्यापित डीलर", st_since: "से बिक्री",
  st_rating: "रेटिंग", st_ret: "रिटर्न दर", st_orders_cnt: "ऑर्डर शिप किए",
  change_pass: "पासवर्ड बदलें", cur_pass: "वर्तमान पासवर्ड", new_pass: "नया पासवर्ड",
  page_of: "पेज {p} / {n}", prev: "पिछला", next: "अगला",
  inv_title: "टैक्स इनवॉइस", inv_order: "ऑर्डर", inv_date: "तारीख", inv_pay: "भुगतान", inv_sold_by: "विक्रेता",
  inv_note: "सभी लागू कर कीमतों में शामिल हैं।", inv_thanks: "Fixit Drive पर बिक्री के लिए धन्यवाद!",
  qty: "मात्रा", unit_price: "दर", amount: "राशि", inv_status: "स्थिति", print_invoice: "इनवॉइस प्रिंट",
  no_offers: "अभी कोई लिस्टिंग नहीं — पहली ऑफर जोड़ें।", sort_name: "नाम", sort_price: "कीमत", sort_stock: "स्टॉक",
},
mr: {
  app: "डीलर",
  nav_over: "ओव्ह्हरव्ह्यू", nav_manage: "व्यवस्थापन",
  nav_dash: "डॅशबोर्ड", nav_listings: "लिस्टिंग", nav_orders: "ऑर्डर", nav_payouts: "पेआउट", nav_store: "स्टोअर",
  storefront: "स्टोअरफ्रंट", signout: "साइन आउट",
  lg_sub: "डीलर पोर्टल — तुमच्या लिस्टिंग, ऑर्डर आणि पेआउट व्यवस्थापित करा.",
  lg_email: "ईमेल", lg_pass: "पासवर्ड", lg_btn: "साइन इन",
  lg_creds: "चुकीचा ईमेल किंवा पासवर्ड.", lg_failed: "साइन-इन अयशस्वी: ",
  sub_dash: "तुमचे स्टोअर एका दृष्टीत", sub_listings: "तुमच्या कॅटलॉग ऑफर — किंमत, साठा, ETA",
  sub_orders: "स्वीकारा, पॅक करा आणि पाठवा", sub_payouts: "सेटलमेंट आणि पेआउट वेळापत्रक",
  sub_store: "स्टोअर प्रोफाइल आणि पासवर्ड",
  kpi_rev: "उत्पन्न", kpi_orders: "ऑर्डर", kpi_aov: "सरासरी ऑर्डर", kpi_7: "7 दिवस", kpi_30: "30 दिवस", kpi_90: "90 दिवस",
  kpi_accept: "स्वीकारायचे", kpi_ship: "पाठवायचे", kpi_low: "कमी साठा", kpi_oos: "साठा संपला",
  kpi_next: "पुढील पेआउट", kpi_rating: "रेटिंग",
  todo: "ॲक्शन सेंटर", todo_accept: "तुमच्या स्वीकृतीची प्रतीक्षा", todo_ship: "पाठवण्यास तयार",
  todo_low: "कमी साठा (≤5)", todo_oos: "साठा संपला", todo_none: "सर्व ठीक — काहीही प्रलंबित नाही",
  chart_rev: "उत्पन्न", chart_orders: "ऑर्डर", cat_mix: "श्रेणी मिश्रण (तुमचे उत्पन्न)", top_parts: "तुमचे टॉप पार्ट्स",
  no_data: "अजून डेटा नाही", all_time: "एकूण",
  orders_t: "ऑर्डर", search_ph: "ऑर्डर नं / ग्राहक", status: "स्थिती", all: "सर्व", pay_method: "पेमेंट",
  order: "ऑर्डर", customer: "ग्राहक", items: "आयटम", my_value: "माझे मूल्य", my_items: "माझे आयटम",
  payment: "पेमेंट", placed_on: "ऑर्डर दिनांक", actions: "कृती", view: "पहा",
  accept: "स्वीकारा", ship: "पाठवा", accepted: "स्वीकारले", shipped: "पाठवले",
  courier: "कुरिअर", tracking: "ट्रॅकिंग नं.", courier_ph: "Delhivery / BlueDart / DTDC…", tracking_ph: "AWB / ट्रॅकिंग क्रमांक",
  save_tracking: "सेव्ह करा आणि पाठवा", multi_note: "मल्टी-सेलर ऑर्डर — तुमचा भाग वेगळा पाठवला जातो; Fixit Drive डिलिव्हरी सांभाळते.",
  no_tracking: "अजून पाठवले नाही", already_accepted: "तुम्ही हा ऑर्डर आधीच स्वीकारला आहे.",
  timeline: "टाइमलाइन", group_items: "तुम्ही विकलेले आयटम",
  st_placed: "प्लेस", st_confirmed: "कन्फर्म", st_packed: "पॅक", st_shipped: "शिप",
  st_delivered: "डिलिव्हर", st_cancelled: "रद्द",
  pay_pending: "प्रलंबित", pay_paid: "पेड", pay_failed: "अयशस्वी", pay_refunded: "परतावा",
  pm_cod: "COD", pm_razorpay: "ऑनलाइन",
  listings_t: "लिस्टिंग", add_listing: "लिस्टिंग जोडा", edit_listing: "लिस्टिंग संपादित करा",
  part: "पार्ट", cond: "स्थिती", price: "किंमत", stock: "साठा", eta: "ETA (दिवस)", preorder: "प्री-ऑर्डर",
  market_low: "बाजारात सर्वात कमी", cheapest: "सर्वात स्वस्त", cond_OES: "OES (ओरिजिनल)", cond_OEA: "OEA (आफ्टरमार्केट)",
  cond_OEM: "OEM (खरे)", cond_N: "नवीन",
  pick_part: "पार्ट शोधा", pick_ph: "पार्टचे नाव, OEM क्रमांक किंवा id टाइप करा…", chosen: "निवडलेला पार्ट",
  save: "जतन करा", close: "बंद करा", delete: "काढा", edit: "संपादित करा", confirm_del: "ही लिस्टिंग मार्केटप्लेसमधून काढायची?",
  saved: "जतन झाले", updated: "अपडेट झाले", deleted: "काढले", required: "किंमत आणि साठा आवश्यक आहेत.",
  error_occurred: "त्रुटी: ", yes: "हो", no: "नाही",
  payouts_t: "पेआउट", po_gross: "ग्रॉस", po_comm: "कमिशन", po_gw: "गेटवे शुल्क", po_net: "नेट",
  po_date: "संभाव्य पेआउट", po_status: "स्थिती", po_note: "डिलिव्हरीनंतर T+7 दिवसांनी सेटलमेंट सोडले जाते. कमिशन आणि गेटवे शुल्क ग्रॉसमधून कपातले जाते.",
  po_next: "प्रोसेसिंग (T+7)", po_transit: "ट्रान्झिटमध्ये", po_paid: "पेआउट झाले", export_csv: "CSV निर्यात",
  st_processing: "प्रोसेसिंग", st_in_transit: "ट्रान्झिटमध्ये", st_paidout: "पेड",
  store_t: "स्टोअर प्रोफाइल", st_name: "स्टोअरचे नाव", st_city: "शहर", st_type: "व्यवसाय प्रकार",
  st_spec: "विशेषता", st_plan: "प्लॅन", st_verified: "सत्यापित डीलर", st_since: "पासून विक्री",
  st_rating: "रेटिंग", st_ret: "रिटर्न दर", st_orders_cnt: "ऑर्डर पाठवले",
  change_pass: "पासवर्ड बदला", cur_pass: "सध्याचा पासवर्ड", new_pass: "नवीन पासवर्ड",
  page_of: "पान {p} / {n}", prev: "मागील", next: "पुढील",
  inv_title: "टॅक्स बिल", inv_order: "ऑर्डर", inv_date: "दिनांक", inv_pay: "पेमेंट", inv_sold_by: "विक्रेता",
  inv_note: "सर्व लागू कर किंमतींमध्ये समाविष्ट आहेत.", inv_thanks: "Fixit Drive वर विक्रीबद्दल धन्यवाद!",
  qty: "प्रमाण", unit_price: "दर", amount: "रक्कम", inv_status: "स्थिती", print_invoice: "बिल प्रिंट",
  no_offers: "अजून लिस्टिंग नाही — पहिली ऑफर जोडा.", sort_name: "नाव", sort_price: "किंमत", sort_stock: "साठा",
}
};

let LANG = localStorage.getItem("fd_dealer_lang") || "en";
const t = (k, vars) => {
  let s = (I18N[LANG] && I18N[LANG][k]) || I18N.en[k] || k;
  if (vars) for (const [a, b] of Object.entries(vars)) s = s.replace("{" + a + "}", b);
  return s;
};

/* ================= helpers ================= */
const $  = s => document.querySelector(s);
const $$ = s => Array.from(document.querySelectorAll(s));
const esc = s => String(s == null ? "" : s).replace(/[&<>"']/g, c => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
const inr = n => "₹" + Math.round(+n || 0).toLocaleString("en-IN");
const inrK = n => n >= 100000 ? "₹" + (n / 100000).toFixed(n >= 1000000 ? 0 : 1) + "L" : n >= 1000 ? "₹" + (n / 1000).toFixed(1) + "k" : "₹" + Math.round(n);
const STATUSES = ["placed", "confirmed", "packed", "shipped", "delivered", "cancelled"];
const stT = s => t("st_" + s);
const payT = s => t("pay_" + s);
const pmT = s => s === "razorpay" ? t("pm_razorpay") : t("pm_cod");
const condT = c => t("cond_" + c);
const imgSrc = code => "../img/" + encodeURIComponent(String(code || "")) + ".jpg";
const initials = n => String(n || "?").split(/\s+/).map(w => w[0]).join("").slice(0, 2).toUpperCase();

let TOKEN = localStorage.getItem("fd_dealer_token") || "";
let ME = null;            // dealer object from /dealer/login
let TODO = {};            // action-centre counts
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
async function apiSoft(path, opts = {}) { try { return await api(path, opts); } catch (e) { return null; } }

function toast(msg, type = "ok") {
  const box = document.createElement("div");
  box.className = "toast " + type;
  box.textContent = msg;
  $("#toasts").appendChild(box);
  setTimeout(() => box.remove(), 3800);
}
const terr = e => toast(t("error_occurred") + (e && e.message ? e.message : e), "bad");

function modal(html, wire, wide, root = "#modalRoot") {
  $(root).innerHTML = `<div class="modal-bk"><div class="modal${wide ? " wide" : ""}">${html}</div></div>`;
  $(root).querySelector(".modal-bk").addEventListener("click", e => { if (e.target.classList.contains("modal-bk")) closeModal(root); });
  if (wire) wire();
  const first = $(root).querySelector("input,select,textarea,button.btn");
  if (first) setTimeout(() => first.focus(), 30);
}
function closeModal(root = "#modalRoot") { if (typeof root !== "string") root = "#modalRoot"; $(root).innerHTML = ""; }
document.addEventListener("keydown", e => { if (e.key === "Escape") { closeModal(); closeModal("#modalRoot2"); } });

const SKELETON = `<div class="sk sk-p"></div><div class="sk sk-t"></div>`;
function dShort(s) { const d = new Date(String(s).replace(" ", "T") + (String(s).includes("Z") ? "" : "Z")); return isNaN(d) ? esc(s) : d.toLocaleDateString("en-IN", { day: "2-digit", month: "short" }); }
function dFull(s)  { const d = new Date(String(s).replace(" ", "T") + (String(s).includes("Z") ? "" : "Z")); return isNaN(d) ? esc(s) : d.toLocaleString("en-IN", { day: "2-digit", month: "short", year: "numeric", hour: "2-digit", minute: "2-digit" }); }

/* ================= shell ================= */
const NAV = [
  { group: "nav_over" },
  { id: "dash",     icon: '<rect x="3" y="3" width="7" height="9" rx="2"/><rect x="14" y="3" width="7" height="5" rx="2"/><rect x="14" y="12" width="7" height="9" rx="2"/><rect x="3" y="16" width="7" height="5" rx="2"/>' },
  { group: "nav_manage" },
  { id: "listings", icon: '<path d="M21 8 12 3 3 8v8l9 5 9-5Z"/><path d="m3 8 9 5 9-5M12 21v-8"/>' },
  { id: "orders",   icon: '<path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18M16 10a4 4 0 0 1-8 0"/>' },
  { id: "payouts",  icon: '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 12h.01M18 12h.01"/>' },
  { id: "store",    icon: '<path d="M3 9 4.5 4h15L21 9"/><path d="M4 9v11h16V9"/><path d="M9 20v-6h6v6"/><path d="M3 9h18"/>' },
];
const SUBS = { dash: "sub_dash", listings: "sub_listings", orders: "sub_orders", payouts: "sub_payouts", store: "sub_store" };

function renderSidebar() {
  let h = "";
  for (const n of NAV) {
    if (n.group) { h += `<div class="sb-group">${esc(t(n.group))}</div>`; continue; }
    let cnt = "";
    if (n.id === "orders" && TODO.pending_accept) cnt = `<span class="cnt">${TODO.pending_accept}</span>`;
    if (n.id === "listings" && TODO.low_stock) cnt = `<span class="cnt">${TODO.low_stock}</span>`;
    h += `<button class="sb-item${ROUTE === n.id ? " on" : ""}" data-r="${n.id}">
      <svg viewBox="0 0 24 24">${n.icon}</svg><span>${esc(t("nav_" + n.id))}</span>${cnt}</button>`;
  }
  $("#sbnav").innerHTML = h;
  $$("#sbnav .sb-item").forEach(b => b.addEventListener("click", () => { location.hash = "#/" + b.dataset.r; closeSb(); }));
  if (ME) $("#sbStore").innerHTML = `
    <div class="n" title="${esc(ME.name)}">${esc(ME.name)}</div>
    <div class="m">
      ${ME.plan ? `<span class="plan">${esc(String(ME.plan).toUpperCase())}</span>` : ""}
      <span class="rt">★ ${ME.rating != null ? ME.rating : "—"}</span>
      ${ME.verified ? `<span style="color:#5BD99A;font-size:11px">✓</span>` : ""}
      <span>${esc(ME.city || "")}</span>
    </div>`;
}
function renderLang() {
  const mk = () => `<button data-l="en" class="${LANG === "en" ? "on" : ""}">EN</button>
    <button data-l="hi" class="${LANG === "hi" ? "on" : ""}">हिंदी</button>
    <button data-l="mr" class="${LANG === "mr" ? "on" : ""}">मराठी</button>`;
  $("#topLang").innerHTML = mk();
  $("#lgLang").innerHTML = mk();
  $$("[data-l]").forEach(b => b.addEventListener("click", () => {
    LANG = b.dataset.l; localStorage.setItem("fd_dealer_lang", LANG);
    renderLang(); renderSidebar();
    if (ME) { renderTop(); load(ROUTE); }
    else renderLoginI18n();
  }));
}
function renderLoginI18n() {
  $("#lgSub").textContent = t("lg_sub");
  $("#lgEmailL").textContent = t("lg_email");
  $("#lgPassL").textContent = t("lg_pass");
  $("#lgBtn").textContent = t("lg_btn");
}
function renderTop() {
  $("#pgTitle").textContent = t("nav_" + ROUTE);
  $("#pgSub").textContent = t(SUBS[ROUTE] || "");
  /* the store NAME lives in the sidebar store card — here show the account */
  $("#whoName").textContent = ME ? (ME.email || t("app")) : "—";
  $("#whoMail").textContent = ME ? (t("app") + " · " + ME.id) : "—";
}

let ROUTE = "dash";
function load(tab) {
  ROUTE = tab;
  renderSidebar(); renderTop();
  $("#main").innerHTML = SKELETON;
  const fn = { dash: viewDash, listings: viewListings, orders: viewOrders, payouts: viewPayouts, store: viewStore }[tab];
  if (!fn) { location.hash = "#/dash"; return; }
  Promise.resolve().then(fn).catch(e => { $("#main").innerHTML = `<div class="card panel"><div class="err">${esc(t("error_occurred"))}${esc(e.message)}</div></div>`; });
}
window.addEventListener("hashchange", () => {
  const r = (location.hash || "#/dash").replace(/^#\//, "") || "dash";
  if (r !== ROUTE) load(r);
});
function openSb() { $("#sidebar").classList.add("open"); $("#sbBack").classList.add("show"); }
function closeSb() { $("#sidebar").classList.remove("open"); $("#sbBack").classList.remove("show"); }

/* ---------- login / logout ---------- */
function renderLogin() {
  $("#login").style.display = "flex";
  $("#app").style.display = "none";
  renderLoginI18n();
}
async function enter() {
  $("#login").style.display = "none";
  $("#app").style.display = "block";
  renderSidebar();
  const r = (location.hash || "#/dash").replace(/^#\//, "") || "dash";
  try {
    const s = await apiSoft("/dealer/stats");
    TODO = (s && s.stats) || {};
    renderSidebar();
  } catch (e) { /* non-fatal */ }
  load(r);
}
function logout() {
  TOKEN = ""; ME = null;
  localStorage.removeItem("fd_dealer_token");
  renderLogin();
}
$("#btnLogout").addEventListener("click", logout);
$("#burger").addEventListener("click", openSb);
$("#sbBack").addEventListener("click", closeSb);

$("#loginForm").addEventListener("submit", async e => {
  e.preventDefault();
  $("#liErr").textContent = "";
  try {
    const j = await api("/dealer/login", { method: "POST", body: JSON.stringify({ email: $("#liEmail").value.trim(), password: $("#liPass").value }) });
    TOKEN = j.token; ME = j.dealer;
    localStorage.setItem("fd_dealer_token", TOKEN);
    enter();
  } catch (err) {
    $("#liErr").textContent = err.message === "bad_credentials" ? t("lg_creds") : t("lg_failed") + err.message;
  }
});

$("#btnPass").addEventListener("click", () => modal(`
  <h3>${esc(t("change_pass"))}</h3>
  <label><span>${esc(t("cur_pass"))}</span><input id="pwCur" type="password"></label>
  <label><span>${esc(t("new_pass"))} (min 8)</span><input id="pwNew" type="password"></label>
  <div class="err" id="pwErr"></div>
  <div style="display:flex;gap:8px;justify-content:flex-end"><button class="btn" id="pwSave">${esc(t("save"))}</button></div>`, () => {
  $("#pwSave").onclick = async () => {
    try {
      await api("/dealer/password", { method: "POST", body: JSON.stringify({ current: $("#pwCur").value, new: $("#pwNew").value }) });
      closeModal(); toast(t("saved"));
    } catch (e) { $("#pwErr").textContent = e.message; }
  };
}));

/* ---------- pagination + CSV ---------- */
function pagerHtml(p, pages) {
  return `<div class="pager">
    <span>${esc(t("page_of", { p, n: pages }))}</span>
    <button id="pgPrev" ${p <= 1 ? "disabled" : ""}>${esc(t("prev"))}</button>
    <button id="pgNext" ${p >= pages ? "disabled" : ""}>${esc(t("next"))}</button>
  </div>`;
}
async function dlSettlements() {
  try {
    const res = await fetch(`${API}/dealer/export?type=settlements`, { headers: { Authorization: "Bearer " + TOKEN } });
    const blob = await res.blob();
    const a = document.createElement("a");
    a.href = URL.createObjectURL(blob);
    a.download = "fixitdrive-settlements.csv";
    a.click();
    URL.revokeObjectURL(a.href);
    toast(t("export_csv") + " OK");
  } catch (e) { terr(e); }
}

/* ---------- boot ---------- */
renderLang();
(async function boot() {
  if (TOKEN) {
    try {
      const j = await api("/dealer/me");
      ME = j.dealer; enter(); return;
    } catch (e) { if (e.message === "unauthorized") { /* already logged out */ } }
    logout();
  } else renderLogin();
})();
