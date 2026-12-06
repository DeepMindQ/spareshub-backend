/* Fixit Drive Admin v2 — core: i18n, helpers, shell, router. Vanilla JS. */
"use strict";

/* ================= i18n ================= */
const I18N = {
en: {
  app: "Admin",
  nav_over: "Overview", nav_manage: "Manage", nav_system: "System",
  nav_dash: "Dashboard", nav_orders: "Orders", nav_products: "Products", nav_sellers: "Sellers",
  nav_coupons: "Coupons", nav_customers: "Customers", nav_settings: "Settings", nav_log: "Activity log",
  storefront: "Storefront", signout: "Sign out",
  lg_sub: "Store management console — sign in with your admin account.",
  lg_email: "Email", lg_pass: "Password", lg_btn: "Sign in",
  lg_notadmin: "This account is not an admin.", lg_creds: "Wrong email or password.", lg_failed: "Sign-in failed: ",
  sub_dash: "Today at a glance", sub_orders: "Search, update status, track shipments",
  sub_products: "Catalog and multi-seller offers", sub_sellers: "Marketplace partners",
  sub_coupons: "Discount campaigns", sub_customers: "People who buy", sub_settings: "Fees and store behavior",
  sub_log: "Who changed what, and when",
  kpi_rev: "Revenue", kpi_orders: "Orders", kpi_aov: "Avg order", kpi_newcust: "New customers · 7d",
  kpi_cod: "COD to collect", kpi_oos: "Out of stock", kpi_7: "7 days", kpi_30: "30 days", kpi_90: "90 days",
  todo: "Needs attention", todo_confirm: "To confirm", todo_cod: "COD to collect", todo_oos: "Out of stock",
  todo_low: "Low stock (≤5)", todo_exp: "Coupons expiring", todo_none: "All clear — nothing pending",
  chart_rev: "Revenue", chart_orders: "Orders", cat_mix: "Category mix (period revenue)", top_parts: "Top selling parts",
  recent: "Recent orders", low_stock: "Low stock", sold: "Sold", part: "Part", revenue: "Revenue",
  no_data: "No data yet", all_time: "All time",
  orders_t: "Orders", search_ph: "Search order / name / phone", status: "Status", pay_method: "Payment method",
  pay_status: "Payment status", from: "From", to: "To", apply: "Apply", reset: "Reset", export_csv: "Export CSV",
  order: "Order", customer: "Customer", items: "Items", total: "Total", payment: "Payment", placed_on: "Placed",
  actions: "Actions", view: "View", update: "Update", prev: "Previous", next: "Next", page_of: "Page {p} of {n}",
  order_detail: "Order", ship_to: "Ship to", vehicle: "Vehicle", timeline: "Timeline", coupon: "Coupon",
  subtotal: "Subtotal", discount: "Discount", shipping: "Shipping", grand_total: "Total",
  mark_paid: "Mark paid", mark_refunded: "Mark refunded", save_note: "Save note", note_ph: "Internal note (visible in timeline)",
  courier: "Courier", tracking: "Tracking no.", save_tracking: "Save tracking", print_invoice: "Print invoice",
  cancel_order: "Cancel order", cancel_ph: "Reason for cancelling (required)", confirm_cancel: "Cancel this order? Stock will be restored.",
  group_seller: "By seller", no_tracking: "Not yet shipped",
  products_t: "Products", new_product: "New product", add_product: "Add product", edit_product: "Edit product",
  pid: "ID", name: "Name", brand: "Brand", category: "Category", oem: "OEM no.", price: "Price", mrp: "MRP",
  warranty: "Warranty", deal: "Deal %", image: "Image", descr: "Description", active: "Active", inactive: "Inactive",
  bulky: "Bulky item", hazmat: "Hazardous", sponsored: "Sponsored", stock: "Stock", offers: "Offers",
  offers_t: "Offers manager", offers_for: "Offers for {p}", add_offer: "Add offer", seller: "Seller",
  cond: "Condition", eta: "ETA (days)", stock_qty: "Stock", preorder: "Preorder", remove: "Remove",
  choose_image: "Choose image", pick_hint: "Pick an image from the store library",
  deactivate: "Deactivate", activate: "Activate", confirm_deact: "Hide {p} from the store?",
  required_fields: "Name and price are required.", id_ph: "e.g. P200 (blank = auto)",
  cond_OES: "OES (original eq.)", cond_OEA: "OEA (aftermarket)", cond_OEM: "OEM (genuine)", cond_N: "New",
  sellers_t: "Sellers", add_seller: "Add seller", edit_seller: "Edit seller", city: "City", type: "Type",
  rating: "Rating", plan: "Plan", verified: "Verified", unverified: "Unverified", verify: "Verify",
  unverify: "Unverify", parts_cnt: "Parts", since: "Since", resp: "Response %", ret: "Return %", spec: "Speciality",
  coupons_t: "Coupons", new_coupon: "New coupon", edit_coupon: "Edit coupon", code: "Code",
  type: "Type", off_pct: "% off", off_flat: "₹ flat off", off_ship: "Free shipping", value: "Value",
  cap: "Max discount ₹", min_order: "Min order ₹", label_en: "Label (EN)", label_hi: "Label (HI)",
  label_mr: "Label (MR)", valid_from: "Valid from", valid_to: "Valid to", usage_limit: "Usage limit",
  used: "Used", save: "Save", close: "Close", delete: "Delete",
  customers_t: "Customers", joined: "Joined", role: "Role", blocked: "Blocked", block: "Block",
  unblock: "Unblock", detail: "Detail", addresses: "Saved addresses", no_addr: "No saved addresses",
  confirm_block: "Block {n}? They will not be able to sign in or order.",
  confirm_unblock: "Unblock {n}?",
  settings_t: "Settings", settings_hint: "Fees apply to new checkouts immediately. Values from config.php are the defaults.",
  s_flat: "Shipping fee ₹ (below free-above)", s_free: "Free shipping above ₹", s_bulky: "Bulky item fee ₹",
  s_remote: "Non-metro fee ₹", s_cod: "Cash on delivery", enabled: "Enabled", disabled: "Disabled",
  s_cod_down: "When the payment gateway is down", s_cod_down_allow: "Offer cash on delivery", s_cod_down_deny: "Retry only (no COD)",
  s_phone: "Support phone", s_email: "Support email", s_notice: "Store notice (shown to staff)",
  settings_saved: "Settings saved.",
  log_t: "Activity log", time: "Time", admin: "Admin", action: "Action", entity: "Entity", detail: "Detail",
  log_empty: "No activity recorded yet.",
  saved: "Saved", updated: "Updated", deleted: "Deleted", error_occurred: "Error: ",
  yes: "Yes", no: "No", all: "All", none: "—",
  st_placed: "Placed", st_confirmed: "Confirmed", st_packed: "Packed", st_shipped: "Shipped",
  st_delivered: "Delivered", st_partially_delivered: "Partially delivered", st_cancelled: "Cancelled",
  pay_pending: "Pending", pay_paid: "Paid", pay_failed: "Failed", pay_refunded: "Refunded", pay_part_refunded: "Partially refunded",
  pm_cod: "COD", pm_razorpay: "Online",
  a_order_update: "Order updated", a_product_create: "Product created", a_product_update: "Product updated",
  a_product_deactivate: "Product deactivated", a_offer_create: "Offer added", a_offer_update: "Offer updated",
  a_offer_delete: "Offer removed", a_seller_create: "Seller added", a_seller_update: "Seller updated",
  a_coupon_create: "Coupon created", a_coupon_update: "Coupon updated", a_customer_block: "Customer blocked",
  a_customer_unblock: "Customer unblocked", a_settings_update: "Settings changed", a_other: "Action",
  ent_order: "Order", ent_part: "Product", ent_seller: "Seller", ent_coupon: "Coupon", ent_user: "Customer",
  ent_settings: "Settings", invoice_title: "TAX INVOICE", inv_order: "Order", inv_date: "Date",
  inv_pay: "Payment", inv_sold_by: "Sold by", inv_note: "Prices are inclusive of all applicable taxes.",
  inv_thanks: "Thank you for shopping with Fixit Drive!",
  qty: "Qty", unit_price: "Unit price", amount: "Amount", inv_status: "Status",
  products_exports: "Products", confirm_bulk: "Apply {a} to {n} selected products?",
  no_offers: "No offers yet — add the first seller offer.", all_cond: "All conditions",
  /* ---- v5: operations console ---- */
  nav_ops: "Operations", nav_fin: "Finance", nav_cat: "Catalog", nav_part: "Partners", nav_gro: "Growth",
  nav_returns: "Returns", nav_risk: "Risk", nav_moderation: "Moderation", nav_finance: "Payouts & Commission",
  nav_announcements: "Announcements",
  sub_returns: "Returns & RTO arbitration across sellers", sub_risk: "Fraud and anomaly triage",
  sub_moderation: "Flagged reviews, questions and listings", sub_finance: "Settlement queue, payout runs, commission ledger",
  sub_announcements: "Broadcast to dealers and customers",
  kpi_comm: "Commission", kpi_take: "Take rate", kpi_due: "Payable to sellers", kpi_gmv: "Delivered GMV",
  kpi_payouts: "Payouts in flight", custom: "Custom", apply_range: "Apply",
  todo_kyc: "KYC pending", todo_returns: "Returns open", todo_risk: "Risk flags", todo_flags: "Flagged content",
  top_sellers: "Top sellers (period)", vs_prev: "vs prev period",
  ret_t: "Returns & RTO", ret_open: "Open", ret_value: "Open value", ret_kind: "Type", ret_reason: "Reason",
  ret_requested: "Requested", ret_approved: "Approved", ret_received: "Received", ret_refund_initiated: "Refund requested", ret_refunded: "Refunded",
  ret_rejected: "Rejected", ret_closed: "Closed", ret_arbitrate: "Arbitrate", ret_note: "Admin note",
  ret_note_ph: "Note for the timeline and the dealer", ret_refund_amt: "Refund amount ₹",
  ret_approve: "Approve", ret_reject: "Reject", ret_receive: "Mark received", ret_refund: "Refund", ret_close: "Close",
  ret_return: "Return", ret_rto: "RTO", ret_customer: "Buyer",
  risk_t: "Risk & fraud", risk_open: "Open", risk_reviewing: "Reviewing", risk_confirmed: "Confirmed",
  risk_dismissed: "Dismissed", risk_severity: "Severity", risk_reason: "Reason", risk_flag_new: "Flag", kind: "Type",
  risk_order: "Order", risk_seller: "Seller", risk_customer: "Customer", risk_review: "Review", risk_part: "Q&A", risk_offer: "Listing",
  risk_start: "Start review", risk_confirm: "Confirm", risk_dismiss: "Dismiss", risk_note: "Note",
  risk_entity: "Entity", risk_by: "Raised by", risk_when: "Raised", risk_none: "No open flags — all clear",
  mod_t: "Moderation", mod_reviews: "Reviews", mod_qa: "Questions", mod_listings: "Listings",
  mod_flagged_only: "Flagged only", mod_hide: "Hide", mod_restore: "Restore", mod_remove: "Remove",
  mod_unflag: "Unflag", mod_flag: "Flag", mod_reason: "Reason", mod_flagged: "Flagged",
  mod_visible: "Visible", mod_hidden: "Hidden", mod_confirm_remove: "Remove this permanently?",
  fin_t: "Payouts & commission", fin_queue: "Settlement queue", fin_runs: "Payout runs", fin_ledger: "Commission ledger",
  fin_create_payout: "Create payout", fin_pay: "Mark paid", fin_cancel: "Cancel", fin_utr: "Bank UTR / reference",
  fin_utr_ph: "UTR from the bank statement", fin_oldest: "Oldest", fin_bank_ready: "Bank details", fin_ready: "Ready",
  fin_missing: "Missing", fin_items: "Items", fin_gross: "Gross", fin_commission: "Commission",
  fin_gateway: "Gateway fee", fin_net: "Net payable", fin_rate: "Rate", fin_status: "Status",
  fin_payout_no: "Payout #", fin_paid_on: "Paid on", fin_created: "Created", fin_processing: "Processing",
  fin_paid: "Paid", fin_cancelled: "Cancelled", fin_accrued: "Accrued", fin_reversed: "Reversed",
  fin_month: "Month", fin_all_sellers: "All sellers", fin_backfill: "Backfill ledger", fin_backfill_hint:
    "Materializes commission rows for delivered orders that pre-date the ledger (idempotent).",
  fin_queue_empty: "Nothing eligible — settlements appear here 7 days after delivery",
  fin_confirm_pay: "Mark this payout as paid?", fin_confirm_cancel: "Cancel this payout? Ledger rows return to the queue.",
  kyc_t: "KYC review", kyc_verified: "Verified", kyc_pending: "Pending", kyc_rejected: "Rejected",
  kyc_verify: "Verify KYC", kyc_reject: "Reject", kyc_repend: "Set pending", kyc_note: "Review note",
  kyc_gstin: "GSTIN", kyc_pan: "PAN", kyc_bank: "Bank", kyc_acct: "Account", kyc_ifsc: "IFSC", kyc_upi: "UPI",
  kyc_masked: "masked", kyc_ok_gstin: "GSTIN format valid", kyc_bad_gstin: "GSTIN format invalid",
  kyc_ok_pan: "PAN format valid", kyc_bad_pan: "PAN format invalid", kyc_ok_ifsc: "IFSC format valid", kyc_bad_ifsc: "IFSC format invalid",
  kyc_no_docs: "No business details submitted yet", kyc_hint: "Verification also lifts the storefront “verified” badge.",
  comm_rate: "Commission %", comm_rate_ph: "blank = platform default", comm_override: "Override",
  suspend: "Suspend", unsuspend: "Activate", suspended: "Suspended",
  confirm_suspend: "Suspend this seller? Listings hide, orders block, login disabled.",
  msg_dealer: "Message dealer", msg_title: "Subject", msg_body: "Message", msg_sent: "Message sent to the dealer.",
  an_t: "Announcements", an_new: "New announcement", an_title: "Title", an_body: "Message",
  an_audience: "Audience", an_customers: "Customers", an_dealers: "Dealers", an_all: "Everyone",
  an_active: "Active", an_inactive: "Inactive", an_broadcast: "Broadcast", an_delivered: "Delivered to dealers",
  an_expires: "Expires (optional)", an_created: "Created",
  an_confirm_off: "Deactivate this announcement? Customers stop seeing the banner.",
  s_commission: "Platform commission %", s_gateway: "Gateway fee % (prepaid)", s_cod_flag: "Flag COD orders above ₹",
  s_velocity: "Velocity flag: orders / 24h", s_gouge: "Price review threshold (× MRP)", s_econ_hint:
    "Marketplace economics — commission drives the settlement ledger; risk thresholds power auto-flags.",
  a_return_approve: "Return approved", a_return_reject: "Return rejected", a_return_receive: "Return received",
  a_return_refund: "Return refunded", a_return_close: "Return closed", a_review_hide: "Review hidden",
  a_review_restore: "Review restored", a_review_delete: "Review deleted", a_review_flag: "Review flagged",
  a_review_unflag: "Review unflagged", a_qa_remove: "Question removed", a_qa_flag: "Question flagged",
  a_offer_flag: "Listing flagged", a_offer_unflag: "Listing unflagged", a_risk_flag: "Risk flag raised",
  a_risk_reviewing: "Risk under review", a_risk_dismissed: "Risk dismissed", a_risk_confirmed: "Risk confirmed",
  a_payout_create: "Payout created", a_payout_pay: "Payout paid", a_payout_cancel: "Payout cancelled",
  a_seller_kyc_verified: "KYC verified", a_seller_kyc_rejected: "KYC rejected", a_seller_kyc_pending: "KYC reset",
  a_seller_suspend: "Seller suspended", a_seller_activate: "Seller activated",
  a_seller_commission: "Commission override", a_dealer_message: "Dealer messaged",
  a_announcement_create: "Announcement created", a_announcement_activate: "Announcement on",
  a_announcement_deactivate: "Announcement off", a_announcement_delete: "Announcement deleted",
  a_commission_backfill: "Ledger backfilled",
  ent_return: "Return", ent_payout: "Payout", ent_risk: "Risk", ent_announcement: "Announcement",
  ent_qa: "Q&A", ent_commission: "Commission", ent_review: "Review",
},
hi: {
  app: "एडमिन",
  nav_over: "अवलोकन", nav_manage: "प्रबंधन", nav_system: "सिस्टम",
  nav_dash: "डैशबोर्ड", nav_orders: "ऑर्डर", nav_products: "उत्पाद", nav_sellers: "विक्रेता",
  nav_coupons: "कूपन", nav_customers: "ग्राहक", nav_settings: "सेटिंग्स", nav_log: "गतिविधि लॉग",
  storefront: "स्टोरफ्रंट", signout: "साइन आउट",
  lg_sub: "स्टोर प्रबंधन कंसोल — एडमिन खाते से साइन इन करें।",
  lg_email: "ईमेल", lg_pass: "पासवर्ड", lg_btn: "साइन इन",
  lg_notadmin: "यह खाता एडमिन नहीं है।", lg_creds: "ईमेल या पासवर्ड गलत है।", lg_failed: "साइन इन विफल: ",
  sub_dash: "आज की एक नज़र में", sub_orders: "खोजें, स्थिति अपडेट करें, शिपमेंट ट्रैक करें",
  sub_products: "कैटलॉग और मल्टी-सेलर ऑफ़र", sub_sellers: "मार्केटप्लेस साझेदार",
  sub_coupons: "डिस्काउट अभियान", sub_customers: "खरीदने वाले ग्राहक", sub_settings: "शुल्क और स्टोर व्यवहार",
  sub_log: "किसने क्या और कब बदला",
  kpi_rev: "राजस्व", kpi_orders: "ऑर्डर", kpi_aov: "औसत ऑर्डर", kpi_newcust: "नए ग्राहक · 7 दि",
  kpi_cod: "COD बकाया", kpi_oos: "स्टॉक खत्म", kpi_7: "7 दिन", kpi_30: "30 दिन", kpi_90: "90 दिन",
  todo: "ध्यान देने योग्य", todo_confirm: "पुष्टि बाकी", todo_cod: "COD वसूली", todo_oos: "स्टॉक खत्म",
  todo_low: "कम स्टॉक (≤5)", todo_exp: "कूपन समाप्त हो रहे", todo_none: "सब ठीक — कुछ लंबित नहीं",
  chart_rev: "राजस्व", chart_orders: "ऑर्डर", cat_mix: "श्रेणी अनुपात (अवधि राजस्व)", top_parts: "सबसे ज़्यादा बिकने वाले पार्ट्स",
  recent: "हाल के ऑर्डर", low_stock: "कम स्टॉक", sold: "बिके", part: "पार्ट", revenue: "राजस्व",
  no_data: "अभी कोई डेटा नहीं", all_time: "कुल मिलाकर",
  orders_t: "ऑर्डर", search_ph: "ऑर्डर / नाम / फ़ोन खोजें", status: "स्थिति", pay_method: "भुगतान माध्यम",
  pay_status: "भुगतान स्थिति", from: "से", to: "तक", apply: "लागू करें", reset: "रीसेट", export_csv: "CSV निर्यात",
  order: "ऑर्डर", customer: "ग्राहक", items: "आइटम", total: "कुल", payment: "भुगतान", placed_on: "ऑर्डर दिनांक",
  actions: "कार्य", view: "देखें", update: "अपडेट", prev: "पिछला", next: "अगला", page_of: "पृष्ठ {p} / {n}",
  order_detail: "ऑर्डर", ship_to: "शिप करें", vehicle: "वाहन", timeline: "टाइमलाइन", coupon: "कूपन",
  subtotal: "उप-योग", discount: "छूट", shipping: "शिपिंग", grand_total: "कुल",
  mark_paid: "भुगतान हुआ", mark_refunded: "रिफंड", save_note: "नोट सहेजें", note_ph: "आंतरिक नोट (टाइमलाइन में दिखेगा)",
  courier: "कूरियर", tracking: "ट्रैकिंग नं.", save_tracking: "ट्रैकिंग सहेजें", print_invoice: "इनवॉइस प्रिंट",
  cancel_order: "ऑर्डर रद्द करें", cancel_ph: "रद्द करने का कारण (आवश्यक)", confirm_cancel: "यह ऑर्डर रद्द करें? स्टॉक वापस जोड़ा जाएगा।",
  group_seller: "विक्रेता अनुसार", no_tracking: "अभी शिप नहीं हुआ",
  products_t: "उत्पाद", new_product: "नया उत्पाद", add_product: "उत्पाद जोड़ें", edit_product: "उत्पाद संपादित करें",
  pid: "ID", name: "नाम", brand: "ब्रांड", category: "श्रेणी", oem: "OEM नं.", price: "कीमत", mrp: "MRP",
  warranty: "वारंटी", deal: "डील %", image: "इमेज", descr: "विवरण", active: "सक्रिय", inactive: "निष्क्रिय",
  bulky: "भारी सामान", hazmat: "खतरनाक", sponsored: "प्रायोजित", stock: "स्टॉक", offers: "ऑफ़र",
  offers_t: "ऑफ़र प्रबंधक", offers_for: "{p} के ऑफ़र", add_offer: "ऑफ़र जोड़ें", seller: "विक्रेता",
  cond: "स्थिति", eta: "ETA (दिन)", stock_qty: "स्टॉक", preorder: "प्रीऑर्डर", remove: "हटाएं",
  choose_image: "इमेज चुनें", pick_hint: "स्टोर लाइब्रेरी से इमेज चुनें",
  deactivate: "निष्क्रिय करें", activate: "सक्रिय करें", confirm_deact: "{p} को स्टोर से हटाएं?",
  required_fields: "नाम और कीमत आवश्यक हैं।", id_ph: "जैसे P200 (खाली = अपने आप)",
  cond_OES: "OES (ओरिजिनल)", cond_OEA: "OEA (आफ्टरमार्केट)", cond_OEM: "OEM (असली)", cond_N: "नया",
  sellers_t: "विक्रेता", add_seller: "विक्रेता जोड़ें", edit_seller: "विक्रेता संपादित करें", city: "शहर", type: "प्रकार",
  rating: "रेटिंग", plan: "प्लान", verified: "सत्यापित", unverified: "असत्यापित", verify: "सत्यापित करें",
  unverify: "असत्यापित करें", parts_cnt: "पार्ट्स", since: "से", resp: "जवाबी %", ret: "रिटर्न %", spec: "विशेषता",
  coupons_t: "कूपन", new_coupon: "नया कूपन", edit_coupon: "कूपन संपादित करें", code: "कोड",
  type: "प्रकार", off_pct: "% छूट", off_flat: "₹ सपाट छूट", off_ship: "फ्री शिपिंग", value: "मान",
  cap: "अधिकतम छूट ₹", min_order: "न्यूनतम ऑर्डर ₹", label_en: "लेबल (EN)", label_hi: "लेबल (HI)",
  label_mr: "लेबल (MR)", valid_from: "से मान्य", valid_to: "तक मान्य", usage_limit: "उपयोग सीमा",
  used: "उपयोग", save: "सहेजें", close: "बंद करें", delete: "हटाएं",
  customers_t: "ग्राहक", joined: "जुड़े", role: "भूमिका", blocked: "ब्लॉक", block: "ब्लॉक करें",
  unblock: "अनब्लॉक", detail: "विवरण", addresses: "सहेजे गए पते", no_addr: "कोई पता नहीं",
  confirm_block: "{n} को ब्लॉक करें? वे साइन इन या ऑर्डर नहीं कर पाएंगे।",
  confirm_unblock: "{n} को अनब्लॉक करें?",
  settings_t: "सेटिंग्स", settings_hint: "शुल्क नए चेकआउट पर तुरंत लागू होते हैं। config.php के मान डिफ़ॉल्ट हैं।",
  s_flat: "शिपिंग शुल्क ₹ (फ्री-से-नीचे)", s_free: "इससे ऊपर फ्री शिपिंग ₹", s_bulky: "भारी सामान शुल्क ₹",
  s_remote: "नॉन-मेट्रो शुल्क ₹", s_cod: "कैश ऑन डिलीवरी", enabled: "चालू", disabled: "बंद",
  s_cod_down: "पेमेंट गेटवे डाउन होने पर", s_cod_down_allow: "कैश ऑन डिलीवरी दें", s_cod_down_deny: "केवल पुनः प्रयास (COD नहीं)",
  s_phone: "सपोर्ट फ़ोन", s_email: "सपोर्ट ईमेल", s_notice: "स्टोर सूचना (स्टाफ के लिए)",
  settings_saved: "सेटिंग्स सहेजी गईं।",
  log_t: "गतिविधि लॉग", time: "समय", admin: "एडमिन", action: "कार्य", entity: "वस्तु", detail: "विवरण",
  log_empty: "अभी कोई गतिविधि नहीं।",
  saved: "सहेजा गया", updated: "अपडेट हुआ", deleted: "हटाया गया", error_occurred: "त्रुटि: ",
  yes: "हाँ", no: "नहीं", all: "सभी", none: "—",
  st_placed: "प्लेस्ड", st_confirmed: "कन्फर्म्ड", st_packed: "पैक्ड", st_shipped: "शिप्ड",
  st_delivered: "डिलीवर्ड", st_partially_delivered: "आंशिक डिलीवर", st_cancelled: "रद्द",
  pay_pending: "लंबित", pay_paid: "भुगतान", pay_failed: "विफल", pay_refunded: "रिफंड", pay_part_refunded: "आंशिक रिफंड",
  pm_cod: "COD", pm_razorpay: "ऑनलाइन",
  a_order_update: "ऑर्डर अपडेट", a_product_create: "उत्पाद बनाया", a_product_update: "उत्पाद अपडेट",
  a_product_deactivate: "उत्पाद निष्क्रिय", a_offer_create: "ऑफ़र जोड़ा", a_offer_update: "ऑफ़र अपडेट",
  a_offer_delete: "ऑफ़र हटाया", a_seller_create: "विक्रेता जोड़ा", a_seller_update: "विक्रेता अपडेट",
  a_coupon_create: "कूपन बनाया", a_coupon_update: "कूपन अपडेट", a_customer_block: "ग्राहक ब्लॉक",
  a_customer_unblock: "ग्राहक अनब्लॉक", a_settings_update: "सेटिंग्स बदलीं", a_other: "कार्य",
  ent_order: "ऑर्डर", ent_part: "उत्पाद", ent_seller: "विक्रेता", ent_coupon: "कूपन", ent_user: "ग्राहक",
  ent_settings: "सेटिंग्स", invoice_title: "टैक्स इनवॉइस", inv_order: "ऑर्डर", inv_date: "दिनांक",
  inv_pay: "भुगतान", inv_sold_by: "विक्रेता", inv_note: "कीमतों में सभी लागू कर शामिल हैं।",
  inv_thanks: "Fixit Drive में खरीदारी के लिए धन्यवाद!",
  qty: "मात्रा", unit_price: "दर", amount: "राशि", inv_status: "स्थिति",
  products_exports: "उत्पाद", confirm_bulk: "{n} चयनित उत्पादों पर {a} लागू करें?",
  no_offers: "अभी कोई ऑफ़र नहीं — पहला विक्रेता ऑफ़र जोड़ें।", all_cond: "सभी स्थितियाँ",
  /* ---- v5: operations console ---- */
  nav_ops: "संचालन", nav_fin: "वित्त", nav_cat: "कैटलॉग", nav_part: "साझेदार", nav_gro: "ग्रोथ",
  nav_returns: "रिटर्न", nav_risk: "जोखिम", nav_moderation: "मॉडरेशन", nav_finance: "पेआउट व कमीशन",
  nav_announcements: "घोषणाएँ",
  sub_returns: "सभी विक्रेताओं के रिटर्न व RTO निर्णय", sub_risk: "फ्रॉड व असामान्यता जाँच",
  sub_moderation: "फ़्लैग की गई समीक्षाएँ, प्रश्न और लिस्टिंग", sub_finance: "सेटलमेंट कतार, पेआउट, कमीशन बही",
  sub_announcements: "विक्रेताओं और ग्राहकों को संदेश भेजें",
  kpi_comm: "कमीशन", kpi_take: "टेक रेट", kpi_due: "विक्रेताओं को देय", kpi_gmv: "डिलीवरी GMV",
  kpi_payouts: "प्रोसेसिंग पेआउट", custom: "कस्टम", apply_range: "लागू करें",
  todo_kyc: "KYC लंबित", todo_returns: "रिटर्न खुले", todo_risk: "जोखिम फ़्लैग", todo_flags: "फ़्लैग सामग्री",
  top_sellers: "टॉप विक्रेता (अवधि)", vs_prev: "पिछली अवधि से",
  ret_t: "रिटर्न व RTO", ret_open: "खुले", ret_value: "खुला मूल्य", ret_kind: "प्रकार", ret_reason: "कारण",
  ret_requested: "अनुरोधित", ret_approved: "स्वीकृत", ret_received: "प्राप्त", ret_refund_initiated: "रिफंड अनुरोधित", ret_refunded: "रिफंड हुआ",
  ret_rejected: "अस्वीकृत", ret_closed: "बंद", ret_arbitrate: "निर्णय", ret_note: "एडमिन टिप्पणी",
  ret_note_ph: "टाइमलाइन और विक्रेता के लिए टिप्पणी", ret_refund_amt: "रिफंड राशि ₹",
  ret_approve: "स्वीकृत करें", ret_reject: "अस्वीकारें", ret_receive: "प्राप्त चिह्नित", ret_refund: "रिफंड", ret_close: "बंद करें",
  ret_return: "रिटर्न", ret_rto: "RTO", ret_customer: "खरीदार",
  risk_t: "जोखिम व फ्रॉड", risk_open: "खुला", risk_reviewing: "समीक्षा रत", risk_confirmed: "पुष्ट",
  risk_dismissed: "खारिज", risk_severity: "गंभीरता", risk_reason: "कारण", risk_flag_new: "फ़्लैग", kind: "प्रकार",
  risk_order: "ऑर्डर", risk_seller: "विक्रेता", risk_customer: "ग्राहक", risk_review: "समीक्षा", risk_part: "प्रश्न", risk_offer: "लिस्टिंग",
  risk_start: "समीक्षा शुरू", risk_confirm: "पुष्टि", risk_dismiss: "खारिज", risk_note: "टिप्पणी",
  risk_entity: "वस्तु", risk_by: "किसने", risk_when: "कब", risk_none: "कोई खुला फ़्लैग नहीं — सब ठीक",
  mod_t: "मॉडरेशन", mod_reviews: "समीक्षाएँ", mod_qa: "प्रश्न", mod_listings: "लिस्टिंग",
  mod_flagged_only: "केवल फ़्लैग किए", mod_hide: "छिपाएँ", mod_restore: "पुनर्स्थापित", mod_remove: "हटाएँ",
  mod_unflag: "अनफ़्लैग", mod_flag: "फ़्लैग", mod_reason: "कारण", mod_flagged: "फ़्लैग",
  mod_visible: "दृश्य", mod_hidden: "छिपा हुआ", mod_confirm_remove: "इसे स्थायी रूप से हटाएँ?",
  fin_t: "पेआउट व कमीशन", fin_queue: "सेटलमेंट कतार", fin_runs: "पेआउट रन", fin_ledger: "कमीशन बही",
  fin_create_payout: "पेआउट बनाएँ", fin_pay: "भुगतान चिह्नित", fin_cancel: "रद्द", fin_utr: "बैंक UTR / संदर्भ",
  fin_utr_ph: "बैंक स्टेटमेंट से UTR", fin_oldest: "सबसे पुराना", fin_bank_ready: "बैंक विवरण", fin_ready: "तैयार",
  fin_missing: "अनुपलब्ध", fin_items: "मदें", fin_gross: "सकल", fin_commission: "कमीशन",
  fin_gateway: "गेटवे शुल्क", fin_net: "शुद्ध देय", fin_rate: "दर", fin_status: "स्थिति",
  fin_payout_no: "पेआउट #", fin_paid_on: "भुगतान तिथि", fin_created: "बनाया", fin_processing: "प्रोसेसिंग",
  fin_paid: "भुगतान", fin_cancelled: "रद्द", fin_accrued: "जमा", fin_reversed: "पलटा",
  fin_month: "माह", fin_all_sellers: "सभी विक्रेता", fin_backfill: "बही बैकफ़िल", fin_backfill_hint:
    "बही से पहले डिलीवर ऑर्डरों की कमीशन पंक्तियाँ बनाता है (दोहराने योग्य)।",
  fin_queue_empty: "कुछ योग्य नहीं — डिलीवरी के 7 दिन बाद सेटलमेंट यहाँ आते हैं",
  fin_confirm_pay: "यह पेआउट भुगतान चिह्नित करें?", fin_confirm_cancel: "यह पेआउट रद्द करें? पंक्तियाँ कतार में लौटेंगी।",
  kyc_t: "KYC समीक्षा", kyc_verified: "सत्यापित", kyc_pending: "लंबित", kyc_rejected: "अस्वीकृत",
  kyc_verify: "KYC सत्यापित", kyc_reject: "अस्वीकार", kyc_repend: "लंबित करें", kyc_note: "समीक्षा टिप्पणी",
  kyc_gstin: "GSTIN", kyc_pan: "PAN", kyc_bank: "बैंक", kyc_acct: "खाता", kyc_ifsc: "IFSC", kyc_upi: "UPI",
  kyc_masked: "छिपा हुआ", kyc_ok_gstin: "GSTIN प्रारूप मान्य", kyc_bad_gstin: "GSTIN प्रारूप अमान्य",
  kyc_ok_pan: "PAN प्रारूप मान्य", kyc_bad_pan: "PAN प्रारूप अमान्य", kyc_ok_ifsc: "IFSC प्रारूप मान्य", kyc_bad_ifsc: "IFSC प्रारूप अमान्य",
  kyc_no_docs: "अभी कोई व्यावसायिक विवरण जमा नहीं", kyc_hint: "सत्यापन से स्टोरफ्रंट “verified” बैज भी लगता है।",
  comm_rate: "कमीशन %", comm_rate_ph: "रिक्त = प्लेटफ़ॉर्म डिफ़ॉल्ट", comm_override: "ओवरराइड",
  suspend: "निलंबित", unsuspend: "सक्रिय", suspended: "निलंबित",
  confirm_suspend: "विक्रेता निलंबित करें? लिस्टिंग छिपेंगी, ऑर्डर रुकेंगे, लॉगिन बंद।",
  msg_dealer: "विक्रेता को संदेश", msg_title: "विषय", msg_body: "संदेश", msg_sent: "संदेश विक्रेता को भेजा गया।",
  an_t: "घोषणाएँ", an_new: "नई घोषणा", an_title: "शीर्षक", an_body: "संदेश",
  an_audience: "श्रोता", an_customers: "ग्राहक", an_dealers: "विक्रेता", an_all: "सभी",
  an_active: "सक्रिय", an_inactive: "निष्क्रिय", an_broadcast: "प्रसारण", an_delivered: "विक्रेताओं तक पहुँचा",
  an_expires: "समाप्ति (वैकल्पिक)", an_created: "बनाई",
  an_confirm_off: "घोषणा निष्क्रिय करें? ग्राहक बैनर देखना बंद करेंगे।",
  s_commission: "प्लेटफ़ॉर्म कमीशन %", s_gateway: "गेटवे शुल्क % (प्रीपेड)", s_cod_flag: "COD ऑर्डर फ़्लैग सीमा ₹",
  s_velocity: "वेग फ़्लैग: ऑर्डर / 24 घंटे", s_gouge: "मूल्य समीक्षा सीमा (× MRP)", s_econ_hint:
    "मार्केटप्लेस अर्थशास्त्र — कमीशन सेटलमेंट बही बनाता है; जोखिम सीमाएँ ऑटो-फ़्लैग चलाती हैं।",
  a_return_approve: "रिटर्न स्वीकृत", a_return_reject: "रिटर्न अस्वीकृत", a_return_receive: "रिटर्न प्राप्त",
  a_return_refund: "रिटर्न रिफंड", a_return_close: "रिटर्न बंद", a_review_hide: "समीक्षा छिपाई",
  a_review_restore: "समीक्षा पुनर्स्थापित", a_review_delete: "समीक्षा हटाई", a_review_flag: "समीक्षा फ़्लैग",
  a_review_unflag: "समीक्षा अनफ़्लैग", a_qa_remove: "प्रश्न हटाया", a_qa_flag: "प्रश्न फ़्लैग",
  a_offer_flag: "लिस्टिंग फ़्लैग", a_offer_unflag: "लिस्टिंग अनफ़्लैग", a_risk_flag: "जोखिम फ़्लैग",
  a_risk_reviewing: "जोखिम समीक्षा रत", a_risk_dismissed: "जोखिम खारिज", a_risk_confirmed: "जोखिम पुष्ट",
  a_payout_create: "पेआउट बना", a_payout_pay: "पेआउट भुगतान", a_payout_cancel: "पेआउट रद्द",
  a_seller_kyc_verified: "KYC सत्यापित", a_seller_kyc_rejected: "KYC अस्वीकृत", a_seller_kyc_pending: "KYC लंबित",
  a_seller_suspend: "विक्रेता निलंबित", a_seller_activate: "विक्रेता सक्रिय",
  a_seller_commission: "कमीशन ओवरराइड", a_dealer_message: "विक्रेता संदेश",
  a_announcement_create: "घोषणा बनी", a_announcement_activate: "घोषणा चालू",
  a_announcement_deactivate: "घोषणा बंद", a_announcement_delete: "घोषणा हटाई",
  a_commission_backfill: "बही बैकफ़िल",
  ent_return: "रिटर्न", ent_payout: "पेआउट", ent_risk: "जोखिम", ent_announcement: "घोषणा",
  ent_qa: "प्रश्न", ent_commission: "कमीशन", ent_review: "समीक्षा",
},
mr: {
  app: "अ‍ॅडमिन",
  nav_over: "आढावा", nav_manage: "व्यवस्थापन", nav_system: "प्रणाली",
  nav_dash: "डॅशबोर्ड", nav_orders: "ऑर्डर", nav_products: "उत्पादने", nav_sellers: "विक्रेते",
  nav_coupons: "कूपन", nav_customers: "ग्राहक", nav_settings: "सेटिंग्ज", nav_log: "क्रियाकलाप लॉग",
  storefront: "स्टोअरफ्रंट", signout: "साइन आउट",
  lg_sub: "स्टोअर व्यवस्थापन कन्सोल — अ‍ॅडमिन खात्याने साइन इन करा.",
  lg_email: "ईमेल", lg_pass: "पासवर्ड", lg_btn: "साइन इन",
  lg_notadmin: "हे खाते अ‍ॅडमिन नाही.", lg_creds: "ईमेल किंवा पासवर्ड चुकीचा आहे.", lg_failed: "साइन इन अयशस्वी: ",
  sub_dash: "आजचा एका दृष्टिक्षेपात", sub_orders: "शोधा, स्थिती अपडेट करा, वाहतूक पाठवणे पहा",
  sub_products: "कॅटलॉग आणि मल्टी-सेलर ऑफर", sub_sellers: "मार्केटप्लेस भागीदार",
  sub_coupons: "सवलत मोहिमा", sub_customers: "खरेदी करणारे ग्राहक", sub_settings: "शुल्क आणि स्टोअर वर्तन",
  sub_log: "कोणी काय आणि कधी बदलले",
  kpi_rev: "महसूल", kpi_orders: "ऑर्डर", kpi_aov: "सरासरी ऑर्डर", kpi_newcust: "नवीन ग्राहक · 7 दि",
  kpi_cod: "COD बाकी", kpi_oos: "साठा संपला", kpi_7: "7 दिवस", kpi_30: "30 दिवस", kpi_90: "90 दिवस",
  todo: "लक्ष देण्याची बाब", todo_confirm: "पुष्टी बाकी", todo_cod: "COD वसुली", todo_oos: "साठा संपला",
  todo_low: "कमी साठा (≤5)", todo_exp: "कूपन मुदत संपत आहे", todo_none: "सर्व व्यवस्थित — काही बाकी नाही",
  chart_rev: "महसूल", chart_orders: "ऑर्डर", cat_mix: "श्रेणी प्रमाण (मुदत महसूल)", top_parts: "सर्वाधिक विक्री पार्ट्स",
  recent: "अलीकडील ऑर्डर", low_stock: "कमी साठा", sold: "विकले", part: "पार्ट", revenue: "महसूल",
  no_data: "अजून डेटा नाही", all_time: "एकूण",
  orders_t: "ऑर्डर", search_ph: "ऑर्डर / नाव / फोन शोधा", status: "स्थिती", pay_method: "पेमेंट माध्यम",
  pay_status: "पेमेंट स्थिती", from: "पासून", to: "पर्यंत", apply: "लागू करा", reset: "रीसेट", export_csv: "CSV निर्यात",
  order: "ऑर्डर", customer: "ग्राहक", items: "आयटम", total: "एकूण", payment: "पेमेंट", placed_on: "ऑर्डर दिनांक",
  actions: "कृती", view: "पहा", update: "अपडेट", prev: "मागील", next: "पुढील", page_of: "पान {p} / {n}",
  order_detail: "ऑर्डर", ship_to: "पाठवण्याचे पत्ते", vehicle: "वाहन", timeline: "टाइमलाइन", coupon: "कूपन",
  subtotal: "उप-एकूण", discount: "सवलत", shipping: "शिपिंग", grand_total: "एकूण",
  mark_paid: "पेमेंट झाले", mark_refunded: "परतावा", save_note: "नोट जतन करा", note_ph: "अंतर्गत नोट (टाइमलाइनमध्ये दिसेल)",
  courier: "कुरिअर", tracking: "ट्रॅकिंग नं.", save_tracking: "ट्रॅकिंग जतन करा", print_invoice: "बिल प्रिंट",
  cancel_order: "ऑर्डर रद्द करा", cancel_ph: "रद्द करण्याचे कारण (आवश्यक)", confirm_cancel: "हा ऑर्डर रद्द करायचा? साठा पुन्हा जोडला जाईल.",
  group_seller: "विक्रेतानुसार", no_tracking: "अजून पाठवले नाही",
  products_t: "उत्पादने", new_product: "नवीन उत्पादन", add_product: "उत्पादन जोडा", edit_product: "उत्पादन संपादित करा",
  pid: "ID", name: "नाव", brand: "ब्रँड", category: "श्रेणी", oem: "OEM नं.", price: "किंमत", mrp: "MRP",
  warranty: "वॉरंटी", deal: "डील %", image: "इमेज", descr: "वर्णन", active: "सक्रिय", inactive: "निष्क्रिय",
  bulky: "जड वस्तू", hazmat: "धोकादायक", sponsored: "प्रायोजित", stock: "साठा", offers: "ऑफर",
  offers_t: "ऑफर व्यवस्थापन", offers_for: "{p} च्या ऑफर", add_offer: "ऑफर जोडा", seller: "विक्रेता",
  cond: "स्थिती", eta: "ETA (दिवस)", stock_qty: "साठा", preorder: "प्रीऑर्डर", remove: "काढा",
  choose_image: "इमेज निवडा", pick_hint: "स्टोअर लायब्ररीमधून इमेज निवडा",
  deactivate: "निष्क्रिय करा", activate: "सक्रिय करा", confirm_deact: "{p} स्टोअरमधून लपवायचे?",
  required_fields: "नाव आणि किंमत आवश्यक आहे.", id_ph: "उदा. P200 (रिकामे = आपोआप)",
  cond_OES: "OES (ओरिजिनल)", cond_OEA: "OEA (आफ्टरमार्केट)", cond_OEM: "OEM (खरे)", cond_N: "नवीन",
  sellers_t: "विक्रेते", add_seller: "विक्रेता जोडा", edit_seller: "विक्रेता संपादित करा", city: "शहर", type: "प्रकार",
  rating: "रेटिंग", plan: "प्लॅन", verified: "सत्यापित", unverified: "असत्यापित", verify: "सत्यापित करा",
  unverify: "असत्यापित करा", parts_cnt: "पार्ट्स", since: "पासून", resp: "प्रतिसाद %", ret: "रिटर्न %", spec: "विशेषता",
  coupons_t: "कूपन", new_coupon: "नवीन कूपन", edit_coupon: "कूपन संपादित करा", code: "कोड",
  type: "प्रकार", off_pct: "% सवलत", off_flat: "₹ सपाट सवलत", off_ship: "मोफत शिपिंग", value: "मूल्य",
  cap: "कमाल सवलत ₹", min_order: "किमान ऑर्डर ₹", label_en: "लेबल (EN)", label_hi: "लेबल (HI)",
  label_mr: "लेबल (MR)", valid_from: "पासून वैध", valid_to: "पर्यंत वैध", usage_limit: "वापर मर्यादा",
  used: "वापर", save: "जतन करा", close: "बंद करा", delete: "काढा",
  customers_t: "ग्राहक", joined: "सामील", role: "भूमिका", blocked: "ब्लॉक", block: "ब्लॉक करा",
  unblock: "अनब्लॉक", detail: "तपशील", addresses: "जतन केलेले पत्ते", no_addr: "पत्ते नाहीत",
  confirm_block: "{n} ला ब्लॉक करायचे? ते साइन इन किंवा ऑर्डर करू शकणार नाहीत.",
  confirm_unblock: "{n} ला अनब्लॉक करायचे?",
  settings_t: "सेटिंग्ज", settings_hint: "शुल्क नवीन चेकआउटवर लगेच लागू होते. config.php मधील मूल्ये डीफॉल्ट आहेत.",
  s_flat: "शिपिंग शुल्क ₹ (मोफत-च्या-खाली)", s_free: "यापेक्षा जास्तील तर मोफत शिपिंग ₹", s_bulky: "जड वस्तू शुल्क ₹",
  s_remote: "नॉन-मेट्रो शुल्क ₹", s_cod: "कॅश ऑन डिलिव्हरी", enabled: "चालू", disabled: "बंद",
  s_cod_down: "पेमेंट गेटवे डाउन असताना", s_cod_down_allow: "कॅश ऑन डिलिव्हरी द्या", s_cod_down_deny: "फक्त पुन्हा प्रयत्न (COD नाही)",
  s_phone: "सपोर्ट फोन", s_email: "सपोर्ट ईमेल", s_notice: "स्टोअर सूचना (कर्मचाऱ्यांसाठी)",
  settings_saved: "सेटिंग्ज जतन झाल्या.",
  log_t: "क्रियाकलाप लॉग", time: "वेळ", admin: "अ‍ॅडमिन", action: "कृती", entity: "वस्तू", detail: "तपशील",
  log_empty: "अजून क्रियाकलाप नाही.",
  saved: "जतन झाले", updated: "अपडेट झाले", deleted: "काढले", error_occurred: "त्रुटी: ",
  yes: "हो", no: "नाही", all: "सर्व", none: "—",
  st_placed: "प्लेस", st_confirmed: "कन्फर्म", st_packed: "पॅक", st_shipped: "शिप",
  st_delivered: "डिलिव्हर", st_partially_delivered: "अंशतः डिलिव्हर", st_cancelled: "रद्द",
  pay_pending: "प्रलंबित", pay_paid: "पेमेंट", pay_failed: "अयशस्वी", pay_refunded: "परतावा", pay_part_refunded: "अंशतः परतावा",
  pm_cod: "COD", pm_razorpay: "ऑनलाइन",
  a_order_update: "ऑर्डर अपडेट", a_product_create: "उत्पादन तयार", a_product_update: "उत्पादन अपडेट",
  a_product_deactivate: "उत्पादन निष्क्रिय", a_offer_create: "ऑफर जोडली", a_offer_update: "ऑफर अपडेट",
  a_offer_delete: "ऑफर काढली", a_seller_create: "विक्रेता जोडला", a_seller_update: "विक्रेता अपडेट",
  a_coupon_create: "कूपन तयार", a_coupon_update: "कूपन अपडेट", a_customer_block: "ग्राहक ब्लॉक",
  a_customer_unblock: "ग्राहक अनब्लॉक", a_settings_update: "सेटिंग्ज बदलल्या", a_other: "कृती",
  ent_order: "ऑर्डर", ent_part: "उत्पादन", ent_seller: "विक्रेता", ent_coupon: "कूपन", ent_user: "ग्राहक",
  ent_settings: "सेटिंग्ज", invoice_title: "टॅक्स बिल", inv_order: "ऑर्डर", inv_date: "दिनांक",
  inv_pay: "पेमेंट", inv_sold_by: "विक्रेता", inv_note: "किमतींमध्ये सर्व लागू कर समाविष्ट आहे.",
  inv_thanks: "Fixit Drive वर खरेदीबद्दल धन्यवाद!",
  qty: "प्रमाण", unit_price: "दर", amount: "रक्कम", inv_status: "स्थिती",
  products_exports: "उत्पादने", confirm_bulk: "{n} निवडलेल्या उत्पादनांवर {a} लागू करायचे?",
  no_offers: "अजून ऑफर नाही — पहिली विक्रेता ऑफर जोडा.", all_cond: "सर्व स्थिती",
  /* ---- v5: operations console ---- */
  nav_ops: "कारभार", nav_fin: "वित्त", nav_cat: "कॅटलॉग", nav_part: "भागीदार", nav_gro: "ग्रोथ",
  nav_returns: "रिटर्न", nav_risk: "धोका", nav_moderation: "मॉडरेशन", nav_finance: "पेआउट व कमिशन",
  nav_announcements: "घोषणा",
  sub_returns: "सर्व विक्रेत्यांचे रिटर्न व RTO निर्णय", sub_risk: "फ्रॉड व असामान्यता तपासणी",
  sub_moderation: "फ्लॅग केलेल्या समीक्षा, प्रश्न व लिस्टिंग", sub_finance: "सेटलमेंट रांग, पेआउट रन, कमिशन खाते",
  sub_announcements: "विक्रेते व ग्राहकांना संदेश पाठवा",
  kpi_comm: "कमिशन", kpi_take: "टेक रेट", kpi_due: "विक्रेत्यांना देय", kpi_gmv: "डिलिव्हरी GMV",
  kpi_payouts: "प्रोसेसिंग पेआउट", custom: "कस्टम", apply_range: "लागू करा",
  todo_kyc: "KYC प्रलंबित", todo_returns: "रिटर्न खुले", todo_risk: "धोका फ्लॅग", todo_flags: "फ्लॅग सामग्री",
  top_sellers: "टॉप विक्रेते (कालावधी)", vs_prev: "आधीच्या कालावधीशी",
  ret_t: "रिटर्न व RTO", ret_open: "खुले", ret_value: "खुली रक्कम", ret_kind: "प्रकार", ret_reason: "कारण",
  ret_requested: "विनंतीकृत", ret_approved: "मंजूर", ret_received: "प्राप्त", ret_refund_initiated: "रिफंड विनंतीकृत", ret_refunded: "परतावा",
  ret_rejected: "नाकारले", ret_closed: "बंद", ret_arbitrate: "निर्णय", ret_note: "अ‍ॅडमिन टिप्पणी",
  ret_note_ph: "टाइमलाइन आणि विक्रेत्यासाठी टिप्पणी", ret_refund_amt: "परतावा रक्कम ₹",
  ret_approve: "मंजूर करा", ret_reject: "नकारा", ret_receive: "प्राप्त चिन्हित", ret_refund: "परतावा", ret_close: "बंद करा",
  ret_return: "रिटर्न", ret_rto: "RTO", ret_customer: "खरेदीदार",
  risk_t: "धोका व फ्रॉड", risk_open: "खुला", risk_reviewing: "तपासणीत", risk_confirmed: "पुष्ट",
  risk_dismissed: "रद्द", risk_severity: "तीव्रता", risk_reason: "कारण", risk_flag_new: "फ्लॅग", kind: "प्रकार",
  risk_order: "ऑर्डर", risk_seller: "विक्रेता", risk_customer: "ग्राहक", risk_review: "समीक्षा", risk_part: "प्रश्न", risk_offer: "लिस्टिंग",
  risk_start: "तपासणी सुरू", risk_confirm: "पुष्टी", risk_dismiss: "रद्द", risk_note: "टिप्पणी",
  risk_entity: "घटक", risk_by: "कोणी", risk_when: "केव्हा", risk_none: "कोणताही फ्लॅग नाही — सर्व ठीक",
  mod_t: "मॉडरेशन", mod_reviews: "समीक्षा", mod_qa: "प्रश्न", mod_listings: "लिस्टिंग",
  mod_flagged_only: "फक्त फ्लॅग केलेले", mod_hide: "लपवा", mod_restore: "पुनर्स्थापित", mod_remove: "काढा",
  mod_unflag: "अनफ्लॅग", mod_flag: "फ्लॅग", mod_reason: "कारण", mod_flagged: "फ्लॅग",
  mod_visible: "दिसते", mod_hidden: "लपवले", mod_confirm_remove: "हे कायमचे काढून टाकायचे?",
  fin_t: "पेआउट व कमिशन", fin_queue: "सेटलमेंट रांग", fin_runs: "पेआउट रन", fin_ledger: "कमिशन खाते",
  fin_create_payout: "पेआउट तयार करा", fin_pay: "भरले चिन्हित", fin_cancel: "रद्द", fin_utr: "बँक UTR / संदर्भ",
  fin_utr_ph: "बँक स्टेटमेंटमधील UTR", fin_oldest: "सर्वात जुने", fin_bank_ready: "बँक तपशील", fin_ready: "तयार",
  fin_missing: "गहाळ", fin_items: "घटक", fin_gross: "एकूण", fin_commission: "कमिशन",
  fin_gateway: "गेटवे शुल्क", fin_net: "शुद्ध देय", fin_rate: "दर", fin_status: "स्थिती",
  fin_payout_no: "पेआउट #", fin_paid_on: "भरल्याची तारीख", fin_created: "तयार", fin_processing: "प्रोसेसिंग",
  fin_paid: "भरले", fin_cancelled: "रद्द", fin_accrued: "जमा", fin_reversed: "उलट",
  fin_month: "महिना", fin_all_sellers: "सर्व विक्रेते", fin_backfill: "खाते बॅकफिल", fin_backfill_hint:
    "खात्यापूर्वी डिलिव्हर झालेल्या ऑर्डरच्या कमिशन ओळी तयार करते (पुन्हा चालवण्यायोग्य).",
  fin_queue_empty: "काहीही पात्र नाही — डिलिव्हरीनंतर ७ दिवसांनी सेटलमेंट इथे येतात",
  fin_confirm_pay: "हा पेआउट भरला चिन्हित करायचा?", fin_confirm_cancel: "हा पेआउट रद्द करायचा? ओळी रांगेत परत येतील.",
  kyc_t: "KYC तपासणी", kyc_verified: "सत्यापित", kyc_pending: "प्रलंबित", kyc_rejected: "नाकारले",
  kyc_verify: "KYC सत्यापित", kyc_reject: "नकार", kyc_repend: "प्रलंबित करा", kyc_note: "तपासणी टिप्पणी",
  kyc_gstin: "GSTIN", kyc_pan: "PAN", kyc_bank: "बँक", kyc_acct: "खाते", kyc_ifsc: "IFSC", kyc_upi: "UPI",
  kyc_masked: "लपवलेले", kyc_ok_gstin: "GSTIN स्वरूप वैध", kyc_bad_gstin: "GSTIN स्वरूप अवैध",
  kyc_ok_pan: "PAN स्वरूप वैध", kyc_bad_pan: "PAN स्वरूप अवैध", kyc_ok_ifsc: "IFSC स्वरूप वैध", kyc_bad_ifsc: "IFSC स्वरूप अवैध",
  kyc_no_docs: "अजून व्यवसाय तपशील जमा नाहीत", kyc_hint: "सत्यापनाने स्टोरफ्रंट “verified” बॅजही लागतो.",
  comm_rate: "कमिशन %", comm_rate_ph: "रिकामे = प्लॅटफॉर्म डिफॉल्ट", comm_override: "ओव्हरराइड",
  suspend: "निलंबित", unsuspend: "सक्रिय", suspended: "निलंबित",
  confirm_suspend: "विक्रेता निलंबित करायचा? लिस्टिंग लपतील, ऑर्डर थांबतील, लॉगिन बंद.",
  msg_dealer: "विक्रेत्याला संदेश", msg_title: "विषय", msg_body: "संदेश", msg_sent: "संदेश विक्रेत्याकडे पाठवला.",
  an_t: "घोषणा", an_new: "नवीन घोषणा", an_title: "शीर्षक", an_body: "संदेश",
  an_audience: "श्रोते", an_customers: "ग्राहक", an_dealers: "विक्रेते", an_all: "सर्वांना",
  an_active: "सक्रिय", an_inactive: "निष्क्रिय", an_broadcast: "प्रसारण", an_delivered: "विक्रेत्यांपर्यंत पोहोचले",
  an_expires: "समाप्ती (ऐच्छिक)", an_created: "तयार केली",
  an_confirm_off: "घोषणा निष्क्रिय करायची? ग्राहक बॅनर बघणे बंद करतील.",
  s_commission: "प्लॅटफॉर्म कमिशन %", s_gateway: "गेटवे शुल्क % (प्रीपेड)", s_cod_flag: "COD ऑर्डर फ्लॅग मर्यादा ₹",
  s_velocity: "वेग फ्लॅग: ऑर्डर / २४ तास", s_gouge: "किंमत तपासणी मर्यादा (× MRP)", s_econ_hint:
    "मार्केटप्लेस अर्थशास्त्र — कमिशन सेटलमेंट खाते तयार करते; धोका मर्यादा ऑटो-फ्लॅग चालवतात.",
  a_return_approve: "रिटर्न मंजूर", a_return_reject: "रिटर्न नाकारला", a_return_receive: "रिटर्न प्राप्त",
  a_return_refund: "रिटर्न परतावा", a_return_close: "रिटर्न बंद", a_review_hide: "समीक्षा लपवली",
  a_review_restore: "समीक्षा पुनर्स्थापित", a_review_delete: "समीक्षा काढली", a_review_flag: "समीक्षा फ्लॅग",
  a_review_unflag: "समीक्षा अनफ्लॅग", a_qa_remove: "प्रश्न काढला", a_qa_flag: "प्रश्न फ्लॅग",
  a_offer_flag: "लिस्टिंग फ्लॅग", a_offer_unflag: "लिस्टिंग अनफ्लॅग", a_risk_flag: "धोका फ्लॅग",
  a_risk_reviewing: "धोका तपासणीत", a_risk_dismissed: "धोका रद्द", a_risk_confirmed: "धोका पुष्ट",
  a_payout_create: "पेआउट तयार", a_payout_pay: "पेआउट भरला", a_payout_cancel: "पेआउट रद्द",
  a_seller_kyc_verified: "KYC सत्यापित", a_seller_kyc_rejected: "KYC नाकारले", a_seller_kyc_pending: "KYC प्रलंबित",
  a_seller_suspend: "विक्रेता निलंबित", a_seller_activate: "विक्रेता सक्रिय",
  a_seller_commission: "कमिशन ओव्हरराइड", a_dealer_message: "विक्रेत्याला संदेश",
  a_announcement_create: "घोषणा तयार", a_announcement_activate: "घोषणा सुरू",
  a_announcement_deactivate: "घोषणा बंद", a_announcement_delete: "घोषणा काढली",
  a_commission_backfill: "खाते बॅकफिल",
  ent_return: "रिटर्न", ent_payout: "पेआउट", ent_risk: "धोका", ent_announcement: "घोषणा",
  ent_qa: "प्रश्न", ent_commission: "कमिशन", ent_review: "समीक्षा",
}
};

let LANG = localStorage.getItem("fd_admin_lang") || "en";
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
const STATUSES = ["placed", "confirmed", "packed", "shipped", "delivered", "partially_delivered", "cancelled"];
const PAY_STATUSES = ["pending", "paid", "failed", "refunded"];
const CONDS = ["OES", "OEA", "OEM", "N"];
const stT = s => t("st_" + s);
const payT = s => t("pay_" + s);
const pmT = s => s === "razorpay" ? t("pm_razorpay") : t("pm_cod");
const imgSrc = code => "../img/" + encodeURIComponent(String(code || "")) + ".jpg";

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
/* safe variant that returns null instead of throwing */
async function apiSoft(path, opts = {}) { try { return await api(path, opts); } catch (e) { return null; } }

function toast(msg, type = "ok") {
  const box = document.createElement("div");
  box.className = "toast " + type;
  box.textContent = msg;
  $("#toasts").appendChild(box);
  setTimeout(() => box.remove(), 3800);
}
const terr = e => toast(t("error_occurred") + (e && e.message ? e.message : e), "bad");

function confirmDlg(msg) {
  return new Promise(resolve => {
    modal(`
      <h3>${esc(t("actions"))}</h3>
      <p style="font-size:13.5px;color:var(--tx);margin:10px 0 18px">${esc(msg)}</p>
      <div style="display:flex;gap:8px;justify-content:flex-end">
        <button class="btn ghost" id="cfNo">${esc(t("close"))}</button>
        <button class="btn bad" id="cfYes">${esc(t("yes"))}, ${esc(t("update"))}</button>
      </div>`, () => {
      $("#cfNo").onclick = () => { closeModal(); resolve(false); };
      $("#cfYes").onclick = () => { closeModal(); resolve(true); };
    });
  });
}

/* ---------- modal (stackable: pass a different root for overlay-on-overlay) ---------- */
function modal(html, wire, wide, root = "#modalRoot") {
  $(root).innerHTML = `<div class="modal-bk" id="mbk${root.slice(-1)}"><div class="modal${wide ? " wide" : ""}">${html}</div></div>`;
  $(root).querySelector(".modal-bk").addEventListener("click", e => { if (e.target.classList.contains("modal-bk")) closeModal(root); });
  if (wire) wire();
  const first = $(root).querySelector("input,select,textarea,button.btn");
  if (first) setTimeout(() => first.focus(), 30);
}
function closeModal(root = "#modalRoot") { if (typeof root !== "string") root = "#modalRoot"; $(root).innerHTML = ""; }
document.addEventListener("keydown", e => { if (e.key === "Escape") { closeModal(); closeModal("#modalRoot2"); } });

/* ---------- skeleton ---------- */
const SKELETON = `<div class="sk sk-p"></div><div class="sk sk-t"></div>`;

/* ---------- date helpers ---------- */
function dShort(s) { const d = new Date(String(s).replace(" ", "T") + (String(s).includes("Z") ? "" : "Z")); return isNaN(d) ? esc(s) : d.toLocaleDateString("en-IN", { day: "2-digit", month: "short" }); }
function dFull(s)  { const d = new Date(String(s).replace(" ", "T") + (String(s).includes("Z") ? "" : "Z")); return isNaN(d) ? esc(s) : d.toLocaleString("en-IN", { day: "2-digit", month: "short", year: "numeric", hour: "2-digit", minute: "2-digit" }); }

/* ================= shell ================= */
const NAV = [
  { group: "nav_over" },
  { id: "dash",     icon: '<rect x="3" y="3" width="7" height="9" rx="2"/><rect x="14" y="3" width="7" height="5" rx="2"/><rect x="14" y="12" width="7" height="9" rx="2"/><rect x="3" y="16" width="7" height="5" rx="2"/>' },
  { group: "nav_ops" },
  { id: "orders",   icon: '<path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18M16 10a4 4 0 0 1-8 0"/>' },
  { id: "dispatch", icon: '<path d="M5 18h13"/><path d="M5 18a2 2 0 1 1 0-.01"/><circle cx="7.5" cy="18" r="2"/><circle cx="16.5" cy="18" r="2"/><path d="M9 18h6"/><path d="m8 5 6 2-1 6H8l-1-5 1-3Z"/>' },
  { id: "returns",  icon: '<path d="M3 7v13a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V7"/><path d="M1 4h9l2 3h11"/><path d="m10 12 2 2 4-4"/>' },
  { id: "risk",     icon: '<path d="M12 2 3 7v6c0 5 4 8 9 9 5-1 9-4 9-9V7Z"/><path d="M12 8v4M12 15.5h.01"/>' },
  { id: "moderation", icon: '<path d="M4 20h16M6 16V9M12 16V5M18 16v-5"/>' },
  { group: "nav_fin" },
  { id: "finance",  icon: '<path d="M3 7h18v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2Z"/><path d="M16 7V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2M3 13h18"/>' },
  { group: "nav_cat" },
  { id: "products", icon: '<path d="M21 8 12 3 3 8v8l9 5 9-5Z"/><path d="m3 8 9 5 9-5M12 21v-8"/>' },
  { group: "nav_part" },
  { id: "sellers",  icon: '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>' },
  { id: "customers",icon: '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>' },
  { group: "nav_gro" },
  { id: "coupons",  icon: '<path d="M3 9V7a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v2a2 2 0 0 0 0 6v2a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-2a2 2 0 0 0 0-6Z"/><path d="M13 5v14" stroke-dasharray="2 2"/>' },
  { id: "announcements", icon: '<path d="m3 11 18-6v14L3 13Z"/><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"/>' },
  { group: "nav_system" },
  { id: "team",     icon: '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>' },
  { id: "settings", icon: '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1Z"/>' },
  { id: "log",      icon: '<path d="M12 8v4l3 3"/><circle cx="12" cy="12" r="9"/>' },
];

/* ---------- v6: staff roles & permissions (mirror of the backend SH_PERMS) ---------- */
const ROLE_PERMS = {
  owner: ["*"],
  catalogue: ["orders.view", "catalogue.view", "catalogue.edit", "submissions.review"],
  dispatch: ["orders.view", "dispatch.tracking"],
  support: ["orders.view", "customers.view", "returns.view", "returns.support"],
  finance: ["orders.view", "finance.view", "finance.refund", "finance.payout", "finance.paystatus", "returns.view"],
};
const NAV_PERM = {
  dash: "orders.view", orders: "orders.view", dispatch: "dispatch.tracking", returns: "returns.view",
  finance: "finance.view", products: "catalogue.view", customers: "customers.view", team: "employees.manage",
  /* owner-only surfaces (no staff role carries these perms) */
  risk: "governance.manage", moderation: "governance.manage", sellers: "governance.manage",
  coupons: "governance.manage", announcements: "governance.manage", settings: "governance.manage", log: "governance.manage",
};
function can(perm) {
  if (!ME) return false;
  const ps = ROLE_PERMS[ME.staff_role || "owner"] || [];
  return ps.includes("*") || ps.includes(perm);
}
const SUBS = { dash: "sub_dash", orders: "sub_orders", dispatch: "sub_dispatch", returns: "sub_returns", risk: "sub_risk",
               moderation: "sub_moderation", finance: "sub_finance", products: "sub_products",
               sellers: "sub_sellers", coupons: "sub_coupons", customers: "sub_customers",
               announcements: "sub_announcements", settings: "sub_settings", log: "sub_log", team: "sub_team" };

let TODO_COUNTS = {};
function renderSidebar() {
  let h = "";
  let lastGroupShown = "";
  for (const n of NAV) {
    if (n.group) { lastGroupShown = ""; h += `<div class="sb-group" data-g="${n.group}">${esc(t(n.group))}</div>`; continue; }
    /* v6: hide nav items this staff role cannot open */
    if (NAV_PERM[n.id] && !can(NAV_PERM[n.id])) { $(`#sbnav [data-g="${lastGroupShown}"]`)?.remove(); continue; }
    lastGroupShown = "";
    const cntOf = { orders: TODO_COUNTS.placed, returns: TODO_COUNTS.returns_open, risk: TODO_COUNTS.risk_open,
                    sellers: TODO_COUNTS.kyc_pending, moderation: TODO_COUNTS.flagged_content,
                    dispatch: (TODO_COUNTS.ops && TODO_COUNTS.ops.shipments_open) || 0,
                    products: (TODO_COUNTS.ops && TODO_COUNTS.ops.submissions_pending) || 0 }[n.id] || 0;
    const cnt = cntOf ? `<span class="cnt">${cntOf > 99 ? "99+" : cntOf}</span>` : "";
    h += `<button class="sb-item${ROUTE === n.id ? " on" : ""}" data-r="${n.id}">
      <svg viewBox="0 0 24 24">${n.icon}</svg><span>${esc(t("nav_" + n.id))}</span>${cnt}</button>`;
  }
  $("#sbnav").innerHTML = h;
  $$("#sbnav .sb-item").forEach(b => b.addEventListener("click", () => { location.hash = "#/" + b.dataset.r; closeSb(); }));
}
function renderLang() {
  const mk = where => `<button data-l="en" class="${LANG === "en" ? "on" : ""}">EN</button>
    <button data-l="hi" class="${LANG === "hi" ? "on" : ""}">हिंदी</button>
    <button data-l="mr" class="${LANG === "mr" ? "on" : ""}">मराठी</button>`;
  $("#topLang").innerHTML = mk();
  $("#lgLang").innerHTML = mk();
  $$("[data-l]").forEach(b => b.addEventListener("click", () => {
    LANG = b.dataset.l; localStorage.setItem("fd_admin_lang", LANG);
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
  $("#whoName").textContent = ME ? ME.name + (ME.staff_role && ME.staff_role !== "owner" ? ` (${t("role_" + ME.staff_role)})` : "") : "—";
  $("#whoMail").textContent = ME ? ME.email : "—";
  const badge = $("#sbBadge");
  if (badge && ME && ME.staff_role && ME.staff_role !== "owner") badge.textContent = ME.staff_role.toUpperCase();
}

let ROUTE = "dash";
function load(tab) {
  ROUTE = tab;
  renderSidebar(); renderTop();
  $("#main").innerHTML = SKELETON;
  const fn = { dash: viewDash, orders: viewOrders, dispatch: viewDispatch, returns: viewReturns, risk: viewRisk,
               moderation: viewModeration, finance: viewFinance, products: viewProducts,
               sellers: viewSellers, coupons: viewCoupons, customers: viewCustomers,
               announcements: viewAnnouncements, settings: viewSettings, log: viewLog, team: viewTeam }[tab];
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
    const s = await apiSoft("/admin/stats");
    if (s && s.stats) {
      TODO_COUNTS = Object.assign({}, s.stats.todo || {});
      const g = s.stats.governance || {};
      TODO_COUNTS.returns_open = g.returns_open || 0;
      TODO_COUNTS.risk_open = g.risk_open || 0;
      TODO_COUNTS.kyc_pending = g.kyc_pending || 0;
      TODO_COUNTS.flagged_content = (g.reviews_flagged || 0) + (g.qa_flagged || 0) + (g.offers_flagged || 0);
      if (s.stats.ops) TODO_COUNTS.ops = s.stats.ops;
      renderSidebar();
    }
  } catch (e) { /* non-fatal */ }
  load(r);
}
function logout() {
  TOKEN = ""; ME = null;
  localStorage.removeItem("fd_admin_token");
  renderLogin();
}
$("#btnLogout").addEventListener("click", logout);
$("#burger").addEventListener("click", openSb);
$("#sbBack").addEventListener("click", closeSb);

$("#loginForm").addEventListener("submit", async e => {
  e.preventDefault();
  $("#liErr").textContent = "";
  try {
    const j = await api("/auth/login", { method: "POST", body: JSON.stringify({ login: $("#liEmail").value.trim(), password: $("#liPass").value }) });
    if (j.user.role !== "admin") { $("#liErr").textContent = t("lg_notadmin"); return; }
    TOKEN = j.token; ME = j.user;
    localStorage.setItem("fd_admin_token", TOKEN);
    enter();
  } catch (err) {
    $("#liErr").textContent = err.message === "bad_credentials" ? t("lg_creds") : t("lg_failed") + err.message;
  }
});

$("#btnPass").addEventListener("click", () => modal(`
  <h3>${esc(t("lg_pass"))}</h3>
  <label><span>${esc(t("lg_pass"))} (${esc(t("lg_email"))})</span><input id="pwCur" type="password"></label>
  <label><span>ⓘ min 8</span><input id="pwNew" type="password"></label>
  <div class="err" id="pwErr"></div>
  <div style="display:flex;gap:8px;justify-content:flex-end"><button class="btn" id="pwSave">${esc(t("save"))}</button></div>`, () => {
  $("#pwSave").onclick = async () => {
    try {
      await api("/me", { method: "PUT", body: JSON.stringify({ current_password: $("#pwCur").value, password: $("#pwNew").value }) });
      closeModal(); toast(t("saved"));
    } catch (e) { $("#pwErr").textContent = e.message; }
  };
}));

/* ---------- shared: pagination ---------- */
function pagerHtml(p, pages) {
  return `<div class="pager">
    <span>${esc(t("page_of", { p, n: pages }))}</span>
    <button id="pgPrev" ${p <= 1 ? "disabled" : ""}>${esc(t("prev"))}</button>
    <button id="pgNext" ${p >= pages ? "disabled" : ""}>${esc(t("next"))}</button>
  </div>`;
}

/* ---------- CSV download ---------- */
async function dlCsv(type, qs = "") {
  try {
    const res = await fetch(`${API}/admin/export?type=${type}${qs}`, { headers: { Authorization: "Bearer " + TOKEN } });
    const blob = await res.blob();
    const a = document.createElement("a");
    a.href = URL.createObjectURL(blob);
    a.download = `fixitdrive-${type}.csv`;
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
      const j = await api("/me");
      if (j.user.role === "admin") { ME = j.user; enter(); return; }
    } catch (e) { if (e.message === "unauthorized") { /* already logged out */ } }
    logout();
  } else renderLogin();
})();

/* ================= v6 i18n additions ================= */
Object.assign(I18N.en, {
  nav_dispatch: "Dispatch", nav_team: "Team", sub_dispatch: "Per-dealer shipments & AWB tracking", sub_team: "Employees, roles & permissions",
  role_owner: "Owner", role_catalogue: "Catalogue", role_dispatch: "Dispatch", role_support: "Support", role_finance: "Finance",
  team_member: "Employee", team_role: "Role", team_active: "Active", team_lastlogin: "Last sign-in", team_add: "Add employee",
  team_edit: "Edit employee", team_perm: "Permissions", team_pass: "Password (min 8, blank = keep)", team_deactivate: "Deactivate",
  team_hint: "Roles are enforced by the API: dispatch enters tracking, finance approves refunds & payouts, catalogue reviews listings, support handles returns.",
  dsp_queue: "Dispatch queue", dsp_awaiting: "Awaiting pickup", dsp_transit: "In transit", dsp_done: "Delivered",
  dsp_enter: "Enter tracking", dsp_courier: "Courier", dsp_awb: "AWB / tracking no.", dsp_move: "Move shipment",
  dsp_order: "Order", dsp_dealer: "Dealer", dsp_items: "Items", dsp_shipstat: "Shipment status",
  cat_submissions: "Dealer submissions", cat_review: "Review", cat_payload: "Proposal", cat_fits: "Fitment",
  cat_approve: "Approve & publish", cat_pause: "Pause listing", cat_restore: "Restore listing",
  cat_pause_reason: "Reason (dealer sees this)", cat_sub_approved: "Approved — the part is live in customer search",
  ret_case_t: "Case history", ret_msg: "Message to customer & dealer", ret_send: "Send message", ret_need_finance: "Requires Finance",
  ret_refund_ref: "Payment reference (Razorpay id / UTR)", ret_refund_ref_req: "Payment reference is required to confirm a refund.",
  ord_ship_block: "Dealer shipment", ord_pay_actions: "Payment actions", ord_need_perm: "No permission",
});
Object.assign(I18N.hi, {
  nav_dispatch: "डिस्पैच", nav_team: "टीम", sub_dispatch: "प्रति-डीलर शिपमेंट और AWB ट्रैकिंग", sub_team: "कर्मचारी, भूमिकाएँ और अनुमतियाँ",
  role_owner: "मालिक", role_catalogue: "कैटलॉग", role_dispatch: "डिस्पैच", role_support: "सपोर्ट", role_finance: "फाइनेंस",
  team_member: "कर्मचारी", team_role: "भूमिका", team_active: "सक्रिय", team_lastlogin: "अंतिम लॉगिन", team_add: "कर्मचारी जोड़ें", team_edit: "कर्मचारी बदलें", team_perm: "अनुमतियाँ", team_pass: "पासवर्ड (8+, खाली = नहीं बदलें)", team_deactivate: "निष्क्रिय",
  team_hint: "भूमिकाएँ API में लागू हैं: डिस्पैच ट्रैकिंग भरता है, फाइनेंस रिफंड व पेआउट साँझता है, कैटलॉग लिस्टिंग देखता है, सपोर्ट रिटर्न संभालता है।",
  dsp_queue: "डिस्पैच क्यू", dsp_awaiting: "पिकअप लंबित", dsp_transit: "रास्ते में", dsp_done: "डिलीवर हुई",
  dsp_enter: "ट्रैकिंग भरें", dsp_courier: "कुरियर", dsp_awb: "AWB / ट्रैकिंग नं.", dsp_move: "शिपमेंट आगे बढ़ाएं",
  dsp_order: "ऑर्डर", dsp_dealer: "डीलर", dsp_items: "आइटम", dsp_shipstat: "शिपमेंट स्थिति",
  cat_submissions: "डीलर प्रस्ताव", cat_review: "समीक्षा", cat_payload: "प्रस्ताव", cat_fits: "फिटमेंट",
  cat_approve: "स्वीकार कर प्रकाशित करें", cat_pause: "लिस्टिंग रोकें", cat_restore: "लिस्टिंग पुनर्स्थापित करें",
  cat_pause_reason: "कारण (डीलर देखेगा)", cat_sub_approved: "स्वीकृत — पार्ट ग्राहक खोज में लाइव है",
  ret_case_t: "केस इतिहास", ret_msg: "ग्राहक और डीलर को संदेश", ret_send: "संदेश भेजें", ret_need_finance: "फाइनेंस चाहिए",
  ret_refund_ref: "पेमेंट संदर्भ (Razorpay id / UTR)", ret_refund_ref_req: "रिफंड की पुष्टि के लिए पेमेंट संदर्भ आवश्यक है।",
  ord_ship_block: "डीलर शिपमेंट", ord_pay_actions: "भुगतान कार्रवाईं", ord_need_perm: "अनुमति नहीं",
});
Object.assign(I18N.mr, {
  nav_dispatch: "डिस्पॅच", nav_team: "टीम", sub_dispatch: "प्रति-डीलर शिपमेंट आणि AWB ट्रॅकिंग", sub_team: "कर्मचारी, भूमिका आणि परवानग्‍या",
  role_owner: "मालक", role_catalogue: "कॅटलॉग", role_dispatch: "डिस्पॅच", role_support: "सपोर्ट", role_finance: "फायनन्स",
  team_member: "कर्मचारी", team_role: "भूमिका", team_active: "सक्रिय", team_lastlogin: "शेवटी लॉगिन", team_add: "कर्मचारी जोडा", team_edit: "कर्मचारी बदला", team_perm: "परवानग्‍या", team_pass: "पासवर्ड (8+, रिकामे = नाही बदलले)", team_deactivate: "निष्क्रिय",
  team_hint: "भूमिका API मध्ये लागू आहेत: डिस्पॅच ट्रॅकिंग भरतो, फायनन्स रिफंड आणि पेआउट मंजूर करतो, कॅटलॉग लिस्टिंग तपासतो, सपोर्ट रिटर्न पाहतो.",
  dsp_queue: "डिस्पॅच क्यू", dsp_awaiting: "पिकअप प्रष्‍ट", dsp_transit: "वाटेत", dsp_done: "डिलिव्हर झाली",
  dsp_enter: "ट्रॅकिंग भरा", dsp_courier: "कुरिअर", dsp_awb: "AWB / ट्रॅकिंग क्र.", dsp_move: "शिपमेंट पुढे नेणा",
  dsp_order: "ऑर्डर", dsp_dealer: "डीलर", dsp_items: "आयटम", dsp_shipstat: "शिपमेंट स्थिति",
  cat_submissions: "डीलर प्रस्ताव", cat_review: "तपासणी", cat_payload: "प्रस्ताव", cat_fits: "फिटमेंट",
  cat_approve: "मंजूर करा आणि प्रकाशित करा", cat_pause: "लिस्टिंग थोडा", cat_restore: "लिस्टिंग पुनस्थापित करा",
  cat_pause_reason: "कारण (डीलरला दिसते)", cat_sub_approved: "मंजूर — पार्ट ग्राहक शोध मध्ये लाइव आहे",
  ret_case_t: "केस इतिहास", ret_msg: "ग्राहक आणि डीलरला संदेश", ret_send: "संदेश पाठवा", ret_need_finance: "फायनन्स लागीচ",
  ret_refund_ref: "पेमेंट संदर्भ (Razorpay id / UTR)", ret_refund_ref_req: "रिफंडची पुष्टीसाठी पेमेंट संदर्भ आवश्यक आहे.",
  ord_ship_block: "डीलर शिपमेंट", ord_pay_actions: "पेमेंट कृती", ord_need_perm: "परवानगी नाही",
});
