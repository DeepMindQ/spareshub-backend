/* Fixit Drive Dealer v4 — core: i18n (EN/हिंदी/मराठी), helpers, shell, bell, router, login. Vanilla JS. */
"use strict";

/* ================= i18n ================= */
const I18N = {
en: {
  app: "Dealer",
  nav_over: "Overview", nav_cat: "Catalogue", nav_ord: "Orders", nav_fin: "Finance",
  nav_cus: "Customers", nav_acc: "Account",
  nav_dash: "Dashboard", nav_listings: "Listings", nav_orders: "Orders", nav_returns: "Returns & RTO",
  nav_payouts: "Payouts", nav_promos: "Promotions", nav_reviews: "Reviews", nav_qa: "Q&A inbox", nav_store: "Store",
  storefront: "Storefront", signout: "Sign out",
  lg_sub: "Dealer portal — manage your listings, orders and payouts.",
  lg_email: "Email", lg_pass: "Password", lg_btn: "Sign in",
  lg_creds: "Wrong email or password.", lg_failed: "Sign-in failed: ",
  sub_dash: "Your store at a glance", sub_listings: "Your catalogue offers — price, stock, ETA",
  sub_orders: "Accept, pack and dispatch", sub_returns: "Return requests and courier RTOs",
  sub_payouts: "Settlements, TCS and payout account", sub_promos: "Your own coupon codes for customers",
  sub_reviews: "Customer reviews — read and reply", sub_qa: "Fitment questions from buyers",
  sub_store: "Store profile, business details and password",
  kpi_rev: "Revenue", kpi_orders: "Orders", kpi_aov: "Avg order", kpi_7: "7 days", kpi_30: "30 days", kpi_90: "90 days",
  kpi_accept: "To accept", kpi_ship: "To ship", kpi_low: "Low stock", kpi_oos: "Out of stock",
  kpi_next: "Next payout", kpi_rating: "Rating", kpi_buybox: "Buy-box win rate", kpi_returns: "Open returns",
  todo: "Action centre", todo_accept: "Awaiting your acceptance", todo_ship: "Ready to ship",
  todo_low: "Low stock", todo_oos: "Out of stock", todo_none: "All clear — nothing pending",
  chart_rev: "Revenue", chart_orders: "Orders", cat_mix: "Category mix (your revenue)", top_parts: "Your best sellers",
  no_data: "No data yet", all_time: "All time",
  dsh_range: "Custom", dsh_apply: "Apply", dsh_vs_prev: "vs previous period",
  an_title: "Sales analytics", an_funnel: "Listing funnel — most viewed", an_views: "Views", an_enq: "Questions",
  an_sold: "Sold", an_cvr: "CVR", an_car_mix: "Revenue by car make", an_stockout: "Stock-out impact (estimate)",
  an_potential: "Potential ₹/day", an_stockout_note: "Estimated from your average daily units sold (last 90 days) — restock these first.",
  an_buybox: "Buy-box performance", an_buybox_note: "Listings where other dealers sell the same part — how often you hold the lowest price.",
  an_contested: "Contested listings", an_held: "Buy-box held", an_contested_rev: "Contested revenue",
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
  st_requested: "Requested", st_approved: "Approved", st_received: "Received", st_refund_initiated: "Refund requested — finance to confirm", st_refunded: "Refunded",
  st_rejected: "Rejected", st_closed: "Closed",
  pay_pending: "Pending", pay_paid: "Paid", pay_failed: "Failed", pay_refunded: "Refunded", pay_part_refunded: "Partially refunded",
  pm_cod: "COD", pm_razorpay: "Online",
  ord_bulk_accept: "Accept selected", ord_selected: "{n} selected", ord_select_all: "Select all",
  ord_print_all: "Print invoices", ord_label: "Label", ord_invoice: "Invoice", ord_msg: "Message buyer",
  ord_msg_ph: "Type a message to the buyer…", ord_msg_send: "Send", ord_thread: "Buyer messages",
  ord_bulk_ok: "{n} accepted · {s} skipped",
  lbl_ship: "Shipping label", print: "Print", qty: "Qty",
  inv_title: "TAX INVOICE", inv_order: "Order", inv_date: "Date", inv_pay: "Payment", inv_sold_by: "Sold by",
  inv_note: "All applicable taxes are included in the prices. Prices are exclusive of platform commission.",
  inv_thanks: "Thank you for selling on Fixit Drive!", inv_hsn: "HSN", inv_gstin: "GSTIN",
  inv_bill_to: "Billed to", unit_price: "Rate", amount: "Amount", inv_status: "Status",
  print_invoice: "Print invoice", po_comm_line: "Commission (platform)",
  listings_t: "Listings", add_listing: "Add listing", edit_listing: "Edit listing",
  part: "Part", cond: "Condition", price: "Price", stock: "Stock", eta: "ETA (days)", preorder: "Pre-order",
  market_low: "Market lowest", cheapest: "Cheapest", cond_OES: "OES (original)", cond_OEA: "OEA (aftermarket)",
  cond_OEM: "OEM (genuine)", cond_N: "New",
  pick_part: "Find a part", pick_ph: "Type a part name, OEM number or id…", chosen: "Selected part",
  save: "Save", close: "Close", delete: "Delete", edit: "Edit", confirm_del: "Remove this listing from the marketplace?",
  saved: "Saved", updated: "Updated", deleted: "Deleted", required: "Price and stock are required.",
  error_occurred: "Error: ", yes: "Yes", no: "No",
  lst_bulk_edit: "Bulk edit", lst_upload: "Upload CSV", lst_template: "Download template",
  lst_inline_hint: "Click a price or stock cell to edit it, then save all changes at once.",
  lst_save_all: "Save {n} change(s)", lst_cancel_edit: "Cancel", lst_threshold: "Alert threshold",
  lst_quality: "Quality", lst_views: "Views", lst_upload_title: "Bulk upload listings",
  lst_upload_hint: "CSV columns: part_id, cond, price, stock, eta, preorder, low_th — up to 500 rows.",
  lst_browse: "Choose a CSV file or drop it here", lst_report: "Import report",
  lst_created: "created", lst_updated: "updated", lst_errors: "rows with errors",
  lst_threshold_ph: "alert when stock ≤", lst_bulk_saved: "{n} listings updated",
  payouts_t: "Payouts", po_gross: "Gross", po_comm: "Commission", po_gw: "Gateway fee", po_net: "Net",
  po_date: "Expected payout", po_status: "Status",
  po_note: "Settlements are released T+7 days after delivery. Commission and gateway fees are deducted from your gross.",
  po_next: "Processing (T+7)", po_transit: "In transit", po_paid: "Paid out", export_csv: "Export CSV",
  st_processing: "Processing", st_in_transit: "In transit", st_paidout: "Paid",
  po_tabs_settle: "Settlements", po_tabs_tcs: "TCS statement", po_tabs_bank: "Payout account",
  po_tcs_month: "Month", po_tcs_net: "Net taxable value", po_tcs_tcs: "TCS collected",
  po_tcs_supply: "Supply type", po_tcs_inter: "Inter-state (IGST 1%)", po_tcs_intra: "Intra-state (CGST+SGST 0.5%+0.5%)",
  po_tcs_total: "Total TCS this month", po_tcs_orders: "orders",
  po_tcs_note: "TCS u/s 52 of the CGST Act, collected by Fixit Drive as the e-commerce operator on your net earnings and deposited against your PAN.",
  po_bank: "Bank / UPI payout details", bank_name: "Bank", bank_acct: "Account number", bank_ifsc: "IFSC", upi: "UPI ID",
  po_bank_hint: "Update these any time from Store → Business & GST.",
  pr_title: "Your promotions", pr_new: "New promotion", pr_code: "Code", pr_kind: "Type", pr_value: "Value",
  pr_min: "Min order (₹)", pr_cap: "Max discount (₹)", pr_max_uses: "Usage limit", pr_until: "Valid until",
  pr_used_times: "Used {n} times", pr_active: "Active", pr_inactive: "Paused", pr_unlimited: "unlimited",
  pr_pct: "% off my parts", pr_flat: "₹ flat off my parts", pr_save: "Save promotion",
  pr_hint: "Codes work in the customer's cart and apply only to YOUR listings. Platform cap: 60% or the flat value.",
  pr_confirm_del: "Delete this promotion?", pr_scope: "Applies to your listings only",
  rv_title: "Customer reviews", rv_pending: "Awaiting your reply", rv_all: "All reviews",
  rv_reply: "Reply", rv_reply_ph: "Thank the buyer or clarify fitment…", rv_send: "Post reply",
  rv_avg: "Average rating", rv_no: "No reviews yet", rv_replied: "You replied", rv_on: "on",
  rv_reply_ok: "Reply posted",
  qa_title: "Fitment questions", qa_pending: "Unanswered", qa_all: "All questions",
  qa_answer: "Answer", qa_ans_ph: "Type the answer for the buyer…", qa_send: "Post answer",
  qa_no: "No questions yet", qa_answered: "Answered", qa_about: "about", qa_answer_ok: "Answer posted",
  ret_title: "Returns & RTO", ret_open: "Open requests", ret_value: "Value at risk", ret_none: "No requests in this view",
  ret_approve: "Approve pickup", ret_reject: "Reject", ret_receive: "Mark received", ret_refund: "Confirm & request refund",
  ret_close_btn: "Close", ret_requested_on: "Requested", ret_reason: "Reason", ret_amount: "Amount",
  ret_confirm_reject: "Reject this request? The buyer will be notified.",
  ret_ok_approve: "Pickup approved", ret_ok_reject: "Request rejected", ret_ok_receive: "Marked as received",
  ret_ok_refund: "Refund requested — finance will confirm", ret_ok_close: "Request closed", ret_refund_amt: "Refund amount (₹)", ret_refund_note: "Finance confirms the refund against a payment reference; the customer sees it only after that.",
  kind_return: "Return", kind_rto: "RTO", filter_pending: "Needs action", filter_all: "All",
  store_t: "Store profile", st_name: "Store name", st_city: "City", st_type: "Business type",
  st_spec: "Specialisation", st_plan: "Plan", st_verified: "Verified dealer", st_since: "Selling since",
  st_rating: "Rating", st_ret: "Return rate", st_orders_cnt: "Orders shipped",
  st_tabs_shop: "Store profile", st_tabs_biz: "Business & GST",
  st_vacation: "Vacation mode", st_vac_note: "While on vacation your listings are paused on the marketplace and cannot be ordered. Flip the switch to resume selling instantly.",
  st_vac_on: "You are on vacation — listings paused", st_vac_off: "Selling normally",
  st_biz: "Business details", gstin: "GSTIN", pan: "PAN", pickup_addr: "Pickup address",
  shop_tag: "Shop tagline (shown on your public shop page)", biz_save: "Save business details",
  biz_hint: "Used on GST invoices, TCS statement and payout KYC.",
  st_shop_page: "View public shop page", biz_saved: "Business details saved",
  st_invalid_gstin: "Invalid GSTIN (15 chars, e.g. 27AAKCS4821M1ZX)", st_invalid_pan: "Invalid PAN (e.g. AAKCS4821M)",
  st_invalid_ifsc: "Invalid IFSC (e.g. SBIN0004211)",
  change_pass: "Change password", cur_pass: "Current password", new_pass: "New password",
  page_of: "Page {p} / {n}", prev: "Previous", next: "Next",
  no_offers: "No listings yet — add your first offer.", sort_name: "Name", sort_price: "Price", sort_stock: "Stock",
  ntf_title: "Notifications", ntf_mark_all: "Mark all read", ntf_empty: "No notifications yet",
  ntf_of: "of", download: "Download",
},
hi: {
  app: "डीलर",
  nav_over: "ओवरव्यू", nav_cat: "कैटलॉग", nav_ord: "ऑर्डर", nav_fin: "वित्त",
  nav_cus: "ग्राहक", nav_acc: "खाता",
  nav_dash: "डैशबोर्ड", nav_listings: "लिस्टिंग", nav_orders: "ऑर्डर", nav_returns: "रिटर्न और RTO",
  nav_payouts: "पेआउट", nav_promos: "प्रोमोशन", nav_reviews: "समीक्षाएँ", nav_qa: "प्रश्न-उत्तर", nav_store: "स्टोर",
  storefront: "स्टोरफ्रंट", signout: "साइन आउट",
  lg_sub: "डीलर पोर्टल — अपनी लिस्टिंग, ऑर्डर और पेआउट प्रबंधित करें।",
  lg_email: "ईमेल", lg_pass: "पासवर्ड", lg_btn: "साइन इन",
  lg_creds: "गलत ईमेल या पासवर्ड।", lg_failed: "साइन-इन विफल: ",
  sub_dash: "आपकी दुकान एक नज़र में", sub_listings: "आपकी कैटलॉग ऑफर — कीमत, स्टॉक, ETA",
  sub_orders: "स्वीकारें, पैक करें और भेजें", sub_returns: "रिटर्न अनुरोध और कूरियर RTO",
  sub_payouts: "सेटलमेंट, TCS और पेआउट खाता", sub_promos: "ग्राहकों के लिए आपके अपने कूपन कोड",
  sub_reviews: "ग्राहक समीक्षाएँ — पढ़ें और जवाब दें", sub_qa: "खरीदारों के फिटमेंट प्रश्न",
  sub_store: "स्टोर प्रोफ़ाइल, व्यावसायिक विवरण और पासवर्ड",
  kpi_rev: "आमदनी", kpi_orders: "ऑर्डर", kpi_aov: "औसत ऑर्डर", kpi_7: "7 दिन", kpi_30: "30 दिन", kpi_90: "90 दिन",
  kpi_accept: "स्वीकारना है", kpi_ship: "भेजना है", kpi_low: "कम स्टॉक", kpi_oos: "स्टॉक खत्म",
  kpi_next: "अगला पेआउट", kpi_rating: "रेटिंग", kpi_buybox: "बॉय-बॉक्स जीत दर", kpi_returns: "खुले रिटर्न",
  todo: "एक्शन सेंटर", todo_accept: "आपकी स्वीकृति की प्रतीक्षा", todo_ship: "शिपिंग के लिए तैयार",
  todo_low: "कम स्टॉक", todo_oos: "स्टॉक खत्म", todo_none: "सब ठीक है — कुछ भी लंबित नहीं",
  chart_rev: "आमदनी", chart_orders: "ऑर्डर", cat_mix: "श्रेणी मिश्रण (आपकी आमदनी)", top_parts: "आपके टॉप पार्ट्स",
  no_data: "अभी डेटा नहीं", all_time: "कुल",
  dsh_range: "कस्टम", dsh_apply: "लागू करें", dsh_vs_prev: "पिछली अवधि से",
  an_title: "बिक्री विश्लेषण", an_funnel: "लिस्टिंग फ़नल — सबसे ज़्यादा देखी गई", an_views: "व्यूज़", an_enq: "प्रश्न",
  an_sold: "बिके", an_cvr: "CVR", an_car_mix: "कार ब्रांड अनुसार आमदनी", an_stockout: "स्टॉक-आउट असर (अनुमान)",
  an_potential: "संभावित ₹/दिन", an_stockout_note: "पिछले 90 दिनों की औसत दैनिक बिक्री से अनुमान — इन्हें पहले रीस्टॉक करें।",
  an_buybox: "बॉय-बॉक्स प्रदर्शन", an_buybox_note: "जहाँ अन्य डीलर वही पार्ट बेचते हैं — कितनी बार आपकी कीमत सबसे कम है।",
  an_contested: "प्रतिस्पर्धी लिस्टिंग", an_held: "बॉय-बॉक्स हासिल", an_contested_rev: "प्रतिस्पर्धी आमदनी",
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
  st_requested: "अनुरोधित", st_approved: "स्वीकृत", st_received: "प्राप्त", st_refund_initiated: "रिफंड अनुरोध — वित्त पुष्टि करेगा", st_refunded: "रिफंड",
  st_rejected: "अस्वीकृत", st_closed: "बंद",
  pay_pending: "प्रलंबित", pay_paid: "पेड", pay_failed: "विफल", pay_refunded: "रिफंड", pay_part_refunded: "आंशिक रिफंड",
  pm_cod: "COD", pm_razorpay: "ऑनलाइन",
  ord_bulk_accept: "चयनित स्वीकारें", ord_selected: "{n} चयनित", ord_select_all: "सभी चुनें",
  ord_print_all: "इनवॉइस प्रिंट", ord_label: "लेबल", ord_invoice: "इनवॉइस", ord_msg: "ग्राहक को संदेश",
  ord_msg_ph: "ग्राहक को संदेश लिखें…", ord_msg_send: "भेजें", ord_thread: "ग्राहक संदेश",
  ord_bulk_ok: "{n} स्वीकृत · {s} छोड़े",
  lbl_ship: "शिपिंग लेबल", print: "प्रिंट", qty: "मात्रा",
  inv_title: "टैक्स इनवॉइस", inv_order: "ऑर्डर", inv_date: "तारीख", inv_pay: "भुगतान", inv_sold_by: "विक्रेता",
  inv_note: "सभी लागू कर कीमतों में शामिल हैं। कीमतें प्लेटफ़ॉर्म कमीशन को छोड़कर हैं।",
  inv_thanks: "Fixit Drive पर बिक्री के लिए धन्यवाद!", inv_hsn: "HSN", inv_gstin: "GSTIN",
  inv_bill_to: "बिली को", unit_price: "दर", amount: "राशि", inv_status: "स्थिति",
  print_invoice: "इनवॉइस प्रिंट", po_comm_line: "कमीशन (प्लेटफ़ॉर्म)",
  listings_t: "लिस्टिंग", add_listing: "लिस्टिंग जोड़ें", edit_listing: "लिस्टिंग संपादित करें",
  part: "पार्ट", cond: "स्थिति", price: "कीमत", stock: "स्टॉक", eta: "ETA (दिन)", preorder: "प्री-ऑर्डर",
  market_low: "बाज़ार में सबसे कम", cheapest: "सबसे सस्ती", cond_OES: "OES (ओरिजिनल)", cond_OEA: "OEA (आफ्टरमार्केट)",
  cond_OEM: "OEM (जेन्यूइन)", cond_N: "नया",
  pick_part: "पार्ट खोजें", pick_ph: "पार्ट का नाम, OEM नंबर या id लिखें…", chosen: "चयनित पार्ट",
  save: "सेव", close: "बंद करें", delete: "हटाएं", edit: "संपादित करें", confirm_del: "यह लिस्टिंग मार्केटप्लेस से हटाएं?",
  saved: "सेव हो गया", updated: "अपडेट हो गया", deleted: "हटा दिया गया", required: "कीमत और स्टॉक ज़रूरी हैं।",
  error_occurred: "त्रुटि: ", yes: "हाँ", no: "नहीं",
  lst_bulk_edit: "बल्क एडिट", lst_upload: "CSV अपलोड", lst_template: "टेम्पलेट डाउनलोड",
  lst_inline_hint: "कीमत या स्टॉक सेल पर क्लिक करके बदलें, फिर सारे बदलाव एक साथ सेव करें।",
  lst_save_all: "{n} बदलाव सेव करें", lst_cancel_edit: "रद्द करें", lst_threshold: "अलर्ट सीमा",
  lst_quality: "गुणवत्ता", lst_views: "व्यूज़", lst_upload_title: "बल्क लिस्टिंग अपलोड",
  lst_upload_hint: "CSV कॉलम: part_id, cond, price, stock, eta, preorder, low_th — अधिकतम 500 पंक्तियाँ।",
  lst_browse: "CSV फ़ाइल चुनें या यहाँ छोड़ें", lst_report: "इंपोर्ट रिपोर्ट",
  lst_created: "बनीं", lst_updated: "अपडेट हुईं", lst_errors: "पंक्तियों में त्रुटि",
  lst_threshold_ph: "जब स्टॉक ≤ हो तो अलर्ट", lst_bulk_saved: "{n} लिस्टिंग अपडेट हुईं",
  payouts_t: "पेआउट", po_gross: "ग्रॉस", po_comm: "कमीशन", po_gw: "गेटवे शुल्क", po_net: "नेट",
  po_date: "संभावित पेआउट", po_status: "स्थिति",
  po_note: "डिलीवरी के T+7 दिन बाद सेटलमेंट जारी होता है। कमीशन और गेटवे शुल्क ग्रॉस से काटे जाते हैं।",
  po_next: "प्रोसेसिंग (T+7)", po_transit: "ट्रांज़िट में", po_paid: "भुगतान हुआ", export_csv: "CSV निर्यात",
  st_processing: "प्रोसेसिंग", st_in_transit: "ट्रांज़िट में", st_paidout: "पेड",
  po_tabs_settle: "सेटलमेंट", po_tabs_tcs: "TCS स्टेटमेंट", po_tabs_bank: "पेआउट खाता",
  po_tcs_month: "महीना", po_tcs_net: "नेट टैक्सेबल मूल्य", po_tcs_tcs: "TCS कटा",
  po_tcs_supply: "सप्लाई प्रकार", po_tcs_inter: "इंटर-स्टेट (IGST 1%)", po_tcs_intra: "इंट्रा-स्टेट (CGST+SGST 0.5%+0.5%)",
  po_tcs_total: "इस महीने कुल TCS", po_tcs_orders: "ऑर्डर",
  po_tcs_note: "CGST अधिनियम की धारा 52 के तहत TCS, ई-कॉमर्स ऑपरेटर के रूप में Fixit Drive आपकी नेट कमाई पर काटकर आपके PAN के विरुद्ध जमा करता है।",
  po_bank: "बैंक / UPI पेआउट विवरण", bank_name: "बैंक", bank_acct: "खाता संख्या", bank_ifsc: "IFSC", upi: "UPI ID",
  po_bank_hint: "इन्हें कभी भी स्टोर → व्यावसायिक विवरण से अपडेट करें।",
  pr_title: "आपके प्रोमोशन", pr_new: "नया प्रोमोशन", pr_code: "कोड", pr_kind: "प्रकार", pr_value: "मूल्य",
  pr_min: "न्यूनतम ऑर्डर (₹)", pr_cap: "अधिकतम छूट (₹)", pr_max_uses: "उपयोग सीमा", pr_until: "वैध तक",
  pr_used_times: "{n} बार उपयोग", pr_active: "सक्रिय", pr_inactive: "रुका हुआ", pr_unlimited: "असीमित",
  pr_pct: "% छूट मेरे पार्ट्स पर", pr_flat: "₹ फ्लैट छूट मेरे पार्ट्स पर", pr_save: "प्रोमोशन सेव करें",
  pr_hint: "कोड ग्राहक की कार्ट में लागू होते हैं और केवल आपकी लिस्टिंग पर लागू होते हैं। सीमा: 60% या फ्लैट मूल्य।",
  pr_confirm_del: "यह प्रोमोशन हटाएँ?", pr_scope: "केवल आपकी लिस्टिंग पर लागू",
  rv_title: "ग्राहक समीक्षाएँ", rv_pending: "आपके जवाब की प्रतीक्षा", rv_all: "सभी समीक्षाएँ",
  rv_reply: "जवाब दें", rv_reply_ph: "ग्राहक को धन्यवाद दें या फिटमेंट स्पष्ट करें…", rv_send: "जवाब पोस्ट करें",
  rv_avg: "औसत रेटिंग", rv_no: "अभी कोई समीक्षा नहीं", rv_replied: "आपने जवाब दिया", rv_on: "—",
  rv_reply_ok: "जवाब पोस्ट हुआ",
  qa_title: "फिटमेंट प्रश्न", qa_pending: "अनुत्तरित", qa_all: "सभी प्रश्न",
  qa_answer: "उत्तर दें", qa_ans_ph: "ग्राहक के लिए उत्तर लिखें…", qa_send: "उत्तर पोस्ट करें",
  qa_no: "अभी कोई प्रश्न नहीं", qa_answered: "उत्तर दिया", qa_about: "के बारे में", qa_answer_ok: "उत्तर पोस्ट हुआ",
  ret_title: "रिटर्न और RTO", ret_open: "खुले अनुरोध", ret_value: "जोखिम मूल्य", ret_none: "इस व्यू में कोई अनुरोध नहीं",
  ret_approve: "पिकअप स्वीकारें", ret_reject: "अस्वीकारें", ret_receive: "प्राप्त चिह्नित करें", ret_refund: "पुष्टि करें व रिफंड मांगें",
  ret_close_btn: "बंद करें", ret_requested_on: "अनुरोध तिथि", ret_reason: "कारण", ret_amount: "राशि",
  ret_confirm_reject: "यह अनुरोध अस्वीकारें? ग्राहक को सूचना मिलेगी।",
  ret_ok_approve: "पिकअप स्वीकृत", ret_ok_reject: "अनुरोध अस्वीकृत", ret_ok_receive: "प्राप्त चिह्नित",
  ret_ok_refund: "रिफंड अनुरोधित — वित्त पुष्टि करेगा", ret_ok_close: "अनुरोध बंद", ret_refund_amt: "रिफंड राशि (₹)", ret_refund_note: "वित्त रिफंड की पुष्टि करता है; ग्राहक को तभी दिखेगा।",
  kind_return: "रिटर्न", kind_rto: "RTO", filter_pending: "कार्रवाई ज़रूरी", filter_all: "सभी",
  store_t: "स्टोर प्रोफ़ाइल", st_name: "स्टोर का नाम", st_city: "शहर", st_type: "व्यवसाय प्रकार",
  st_spec: "विशेषज्ञता", st_plan: "प्लान", st_verified: "सत्यापित डीलर", st_since: "से बिक्री",
  st_rating: "रेटिंग", st_ret: "रिटर्न दर", st_orders_cnt: "ऑर्डर शिप किए",
  st_tabs_shop: "स्टोर प्रोफ़ाइल", st_tabs_biz: "व्यावसायिक और GST",
  st_vacation: "छुट्टी मोड", st_vac_note: "छुट्टी मोड में आपकी लिस्टिंग मार्केटप्लेस पर रुक जाती है और ऑर्डर नहीं हो सकते। बेचना शुरू करने के लिए स्विच बंद करें।",
  st_vac_on: "आप छुट्टी पर हैं — लिस्टिंग रुकी हैं", st_vac_off: "सामान्य बिक्री चालू",
  st_biz: "व्यावसायिक विवरण", gstin: "GSTIN", pan: "PAN", pickup_addr: "पिकअप पता",
  shop_tag: "शॉप टैगलाइन (आपके सार्वजनिक शॉप पेज पर)", biz_save: "व्यावसायिक विवरण सेव करें",
  biz_hint: "GST इनवॉइस, TCS स्टेटमेंट और पेआउट KYC में उपयोग होता है।",
  st_shop_page: "सार्वजनिक शॉप पेज देखें", biz_saved: "व्यावसायिक विवरण सेव हुआ",
  st_invalid_gstin: "अमान्य GSTIN (15 अक्षर, जैसे 27AAKCS4821M1ZX)", st_invalid_pan: "अमान्य PAN (जैसे AAKCS4821M)",
  st_invalid_ifsc: "अमान्य IFSC (जैसे SBIN0004211)",
  change_pass: "पासवर्ड बदलें", cur_pass: "वर्तमान पासवर्ड", new_pass: "नया पासवर्ड",
  page_of: "पेज {p} / {n}", prev: "पिछला", next: "अगला",
  no_offers: "अभी कोई लिस्टिंग नहीं — पहली ऑफर जोड़ें।", sort_name: "नाम", sort_price: "कीमत", sort_stock: "स्टॉक",
  ntf_title: "सूचनाएँ", ntf_mark_all: "सभी पढ़ा हुआ करें", ntf_empty: "अभी कोई सूचना नहीं",
  ntf_of: "/", download: "डाउनलोड",
},
mr: {
  app: "डीलर",
  nav_over: "ओव्ह्हरव्ह्यू", nav_cat: "कॅटलॉग", nav_ord: "ऑर्डर", nav_fin: "वित्त",
  nav_cus: "ग्राहक", nav_acc: "खाते",
  nav_dash: "डॅशबोर्ड", nav_listings: "लिस्टिंग", nav_orders: "ऑर्डर", nav_returns: "रिटर्न आणि RTO",
  nav_payouts: "पेआउट", nav_promos: "प्रोमोशन", nav_reviews: "रिव्ह्यू", nav_qa: "प्रश्न-उत्तर", nav_store: "स्टोअर",
  storefront: "स्टोअरफ्रंट", signout: "साइन आउट",
  lg_sub: "डीलर पोर्टल — तुमच्या लिस्टिंग, ऑर्डर आणि पेआउट व्यवस्थापित करा.",
  lg_email: "ईमेल", lg_pass: "पासवर्ड", lg_btn: "साइन इन",
  lg_creds: "चुकीचा ईमेल किंवा पासवर्ड.", lg_failed: "साइन-इन अयशस्वी: ",
  sub_dash: "तुमचे स्टोअर एका दृष्टीत", sub_listings: "तुमच्या कॅटलॉग ऑफर — किंमत, साठा, ETA",
  sub_orders: "स्वीकारा, पॅक करा आणि पाठवा", sub_returns: "रिटर्न विनंत्या आणि कुरिअर RTO",
  sub_payouts: "सेटलमेंट, TCS आणि पेआउट खाते", sub_promos: "ग्राहकांसाठी तुमचे स्वतःचे कूपन कोड",
  sub_reviews: "ग्राहक रिव्ह्यू — वाचा आणि उत्तर द्या", sub_qa: "खरेदीदारांचे फिटमेंट प्रश्न",
  sub_store: "स्टोअर प्रोफाइल, व्यवसाय तपशील आणि पासवर्ड",
  kpi_rev: "उत्पन्न", kpi_orders: "ऑर्डर", kpi_aov: "सरासरी ऑर्डर", kpi_7: "7 दिवस", kpi_30: "30 दिवस", kpi_90: "90 दिवस",
  kpi_accept: "स्वीकारायचे", kpi_ship: "पाठवायचे", kpi_low: "कमी साठा", kpi_oos: "साठा संपला",
  kpi_next: "पुढील पेआउट", kpi_rating: "रेटिंग", kpi_buybox: "बाय-बॉक्स जिंकण्याचा दर", kpi_returns: "खुले रिटर्न",
  todo: "ॲक्शन सेंटर", todo_accept: "तुमच्या स्वीकृतीची प्रतीक्षा", todo_ship: "पाठवण्यास तयार",
  todo_low: "कमी साठा", todo_oos: "साठा संपला", todo_none: "सर्व ठीक — काहीही प्रलंबित नाही",
  chart_rev: "उत्पन्न", chart_orders: "ऑर्डर", cat_mix: "श्रेणी मिश्रण (तुमचे उत्पन्न)", top_parts: "तुमचे टॉप पार्ट्स",
  no_data: "अजून डेटा नाही", all_time: "एकूण",
  dsh_range: "कस्टम", dsh_apply: "लागू करा", dsh_vs_prev: "आधीच्या कालावधीशी",
  an_title: "विक्री विश्लेषण", an_funnel: "लिस्टिंग फ़नल — सर्वाधिक पाहिलेल्या", an_views: "व्ह्यूज़", an_enq: "प्रश्न",
  an_sold: "विकल्या", an_cvr: "CVR", an_car_mix: "कार ब्रँडनुसार उत्पन्न", an_stockout: "साठा संपल्याचा परिणाम (अंदाज)",
  an_potential: "संभाव्य ₹/दिवस", an_stockout_note: "गेल्या 90 दिवसांच्या सरासरी दैनिक विक्रीवरून अंदाज — यांना आधी रीस्टॉक करा.",
  an_buybox: "बाय-बॉक्स कामगिरी", an_buybox_note: "जिथे इतर डीलर तेच पार्ट विकतात — किती वेळा तुमची किंमत सर्वात कमी आहे.",
  an_contested: "स्पर्धात्मक लिस्टिंग", an_held: "बाय-बॉक्स मिळाला", an_contested_rev: "स्पर्धात्मक उत्पन्न",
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
  st_requested: "विनंटी", st_approved: "मंजूर", st_received: "प्राप्त", st_refund_initiated: "रिफंड विनंती — वित्ताची पुष्टी बाकी", st_refunded: "रिफंड",
  st_rejected: "नाकारले", st_closed: "बंद",
  pay_pending: "प्रलंबित", pay_paid: "पेड", pay_failed: "अयशस्वी", pay_refunded: "परतावा", pay_part_refunded: "अंशतः परतावा",
  pm_cod: "COD", pm_razorpay: "ऑनलाइन",
  ord_bulk_accept: "निवडलेले स्वीकारा", ord_selected: "{n} निवडले", ord_select_all: "सर्व निवडा",
  ord_print_all: "इनव्हॉइस प्रिंट", ord_label: "लेबल", ord_invoice: "इनव्हॉइस", ord_msg: "ग्राहकाला संदेश",
  ord_msg_ph: "ग्राहकाला संदेश लिहा…", ord_msg_send: "पाठवा", ord_thread: "ग्राहक संदेश",
  ord_bulk_ok: "{n} स्वीकारले · {s} वगळले",
  lbl_ship: "शिपिंग लेबल", print: "प्रिंट", qty: "प्रमाण",
  inv_title: "टॅक्स बिल", inv_order: "ऑर्डर", inv_date: "दिनांक", inv_pay: "पेमेंट", inv_sold_by: "विक्रेता",
  inv_note: "सर्व लागू कर किंमतींमध्ये समाविष्ट आहेत. किंमती प्लॅटफॉर्म कमिशन वगळून आहेत.",
  inv_thanks: "Fixit Drive वर विक्रीबद्दल धन्यवाद!", inv_hsn: "HSN", inv_gstin: "GSTIN",
  inv_bill_to: "बिल प्राप्तकर्ता", unit_price: "दर", amount: "रक्कम", inv_status: "स्थिती",
  print_invoice: "इनव्हॉइस प्रिंट", po_comm_line: "कमिशन (प्लॅटफॉर्म)",
  listings_t: "लिस्टिंग", add_listing: "लिस्टिंग जोडा", edit_listing: "लिस्टिंग संपादित करा",
  part: "पार्ट", cond: "स्थिती", price: "किंमत", stock: "साठा", eta: "ETA (दिवस)", preorder: "प्री-ऑर्डर",
  market_low: "बाजारात सर्वात कमी", cheapest: "सर्वात स्वस्त", cond_OES: "OES (ओरिजिनल)", cond_OEA: "OEA (आफ्टरमार्केट)",
  cond_OEM: "OEM (खरे)", cond_N: "नवीन",
  pick_part: "पार्ट शोधा", pick_ph: "पार्टचे नाव, OEM क्रमांक किंवा id टाइप करा…", chosen: "निवडलेला पार्ट",
  save: "जतन करा", close: "बंद करा", delete: "काढा", edit: "संपादित करा", confirm_del: "ही लिस्टिंग मार्केटप्लेसमधून काढायची?",
  saved: "जतन झाले", updated: "अपडेट झाले", deleted: "काढले", required: "किंमत आणि साठा आवश्यक आहेत.",
  error_occurred: "त्रुटी: ", yes: "हो", no: "नाही",
  lst_bulk_edit: "बल्क एडिट", lst_upload: "CSV अपलोड", lst_template: "टेम्पलेट डाउनलोड",
  lst_inline_hint: "किंमत किंवा साठा सेलवर क्लिक करून बदला आणि सर्व बदल एकत्र जतन करा.",
  lst_save_all: "{n} बदल जतन करा", lst_cancel_edit: "रद्द", lst_threshold: "अलर्ट मर्यादा",
  lst_quality: "गुणवत्ता", lst_views: "व्ह्यूज़", lst_upload_title: "बल्क लिस्टिंग अपलोड",
  lst_upload_hint: "CSV स्तंभ: part_id, cond, price, stock, eta, preorder, low_th — जास्तीत जास्त 500 ओळी.",
  lst_browse: "CSV फाइल निवडा किंवा येथे टाका", lst_report: "इंपोर्ट अहवाल",
  lst_created: "तयार", lst_updated: "अपडेट", lst_errors: "ओळींमध्ये त्रुटी",
  lst_threshold_ph: "साठा ≤ असताना अलर्ट", lst_bulk_saved: "{n} लिस्टिंग अपडेट झाल्या",
  payouts_t: "पेआउट", po_gross: "ग्रॉस", po_comm: "कमिशन", po_gw: "गेटवे शुल्क", po_net: "नेट",
  po_date: "संभाव्य पेआउट", po_status: "स्थिती",
  po_note: "डिलिव्हरीनंतर T+7 दिवसांनी सेटलमेंट सोडले जाते. कमिशन आणि गेटवे शुल्क ग्रॉसमधून कपातले जाते.",
  po_next: "प्रोसेसिंग (T+7)", po_transit: "ट्रान्झिटमध्ये", po_paid: "पेआउट झाले", export_csv: "CSV निर्यात",
  st_processing: "प्रोसेसिंग", st_in_transit: "ट्रान्झिटमध्ये", st_paidout: "पेड",
  po_tabs_settle: "सेटलमेंट", po_tabs_tcs: "TCS स्टेटमेंट", po_tabs_bank: "पेआउट खाते",
  po_tcs_month: "महिना", po_tcs_net: "नेट करक्षम मूल्य", po_tcs_tcs: "TCS कापले",
  po_tcs_supply: "पुरवठा प्रकार", po_tcs_inter: "आंतर-राज्य (IGST 1%)", po_tcs_intra: "अंतर-राज्य (CGST+SGST 0.5%+0.5%)",
  po_tcs_total: "या महिन्याचे एकूण TCS", po_tcs_orders: "ऑर्डर",
  po_tcs_note: "CGST कायद्याच्या कलम 52 नुसार TCS, ई-कॉमर्स ऑपरेटर म्हणून Fixit Drive तुमच्या नेट कमाईवर कापून तुमच्या PAN विरुद्ध जमा करते.",
  po_bank: "बँक / UPI पेआउट तपशील", bank_name: "बँक", bank_acct: "खाते क्रमांक", bank_ifsc: "IFSC", upi: "UPI ID",
  po_bank_hint: "हे कधीही स्टोअर → व्यवसाय तपशील मधून अपडेट करा.",
  pr_title: "तुमचे प्रोमोशन", pr_new: "नवीन प्रोमोशन", pr_code: "कोड", pr_kind: "प्रकार", pr_value: "मूल्य",
  pr_min: "किमान ऑर्डर (₹)", pr_cap: "कमाल सूट (₹)", pr_max_uses: "वापर मर्यादा", pr_until: "वैध तोपर्यंत",
  pr_used_times: "{n} वेळा वापरले", pr_active: "सक्रिय", pr_inactive: "थांबले", pr_unlimited: "अमर्यादित",
  pr_pct: "% सूट माझ्या पार्ट्सवर", pr_flat: "₹ फ्लॅट सूट माझ्या पार्ट्सवर", pr_save: "प्रोमोशन जतन करा",
  pr_hint: "कोड ग्राहकाच्या कार्टमध्ये वापरता येतात आणि फक्त तुमच्या लिस्टिंगवर लागू होतात. मर्यादा: 60% किंवा फ्लॅट मूल्य.",
  pr_confirm_del: "हे प्रोमोशन काढायचे?", pr_scope: "फक्त तुमच्या लिस्टिंगवर लागू",
  rv_title: "ग्राहक रिव्ह्यू", rv_pending: "तुमच्या उत्तराची प्रतीक्षा", rv_all: "सर्व रिव्ह्यू",
  rv_reply: "उत्तर द्या", rv_reply_ph: "ग्राहकाला धन्यवाद द्या किंवा फिटमेंट स्पष्ट करा…", rv_send: "उत्तर पोस्ट करा",
  rv_avg: "सरासरी रेटिंग", rv_no: "अजून रिव्ह्यू नाही", rv_replied: "तुम्ही उत्तर दिले", rv_on: "—",
  rv_reply_ok: "उत्तर पोस्ट झाले",
  qa_title: "फिटमेंट प्रश्न", qa_pending: "उत्तर न दिलेले", qa_all: "सर्व प्रश्न",
  qa_answer: "उत्तर द्या", qa_ans_ph: "ग्राहकासाठी उत्तर लिहा…", qa_send: "उत्तर पोस्ट करा",
  qa_no: "अजून प्रश्न नाही", qa_answered: "उत्तर दिले", qa_about: "बद्दल", qa_answer_ok: "उत्तर पोस्ट झाले",
  ret_title: "रिटर्न आणि RTO", ret_open: "खुल्या विनंत्या", ret_value: "धोक्यातील मूल्य", ret_none: "या व्ह्यूमध्ये विनंत्या नाहीत",
  ret_approve: "पिकअप मंजूर करा", ret_reject: "नकारा", ret_receive: "प्राप्त चिन्हांकित करा", ret_refund: "पुष्टी करा व रिफंड मागा",
  ret_close_btn: "बंद करा", ret_requested_on: "विनंती दिनांक", ret_reason: "कारण", ret_amount: "रक्कम",
  ret_confirm_reject: "ही विनंती नकारायची? ग्राहकाला कळवले जाईल.",
  ret_ok_approve: "पिकअप मंजूर", ret_ok_reject: "विनंती नाकारली", ret_ok_receive: "प्राप्त चिन्हांकित",
  ret_ok_refund: "रिफंड विनंती — वित्त पुष्टी करेल", ret_ok_close: "विनंती बंद", ret_refund_amt: "रिफंड रक्कम (₹)", ret_refund_note: "वित्त रिफंडची पुष्टी करते; ग्राहकाला त्यानंतरच दिसेल.",
  kind_return: "रिटर्न", kind_rto: "RTO", filter_pending: "कृती आवश्यक", filter_all: "सर्व",
  store_t: "स्टोअर प्रोफाइल", st_name: "स्टोअरचे नाव", st_city: "शहर", st_type: "व्यवसाय प्रकार",
  st_spec: "विशेषता", st_plan: "प्लॅन", st_verified: "सत्यापित डीलर", st_since: "पासून विक्री",
  st_rating: "रेटिंग", st_ret: "रिटर्न दर", st_orders_cnt: "ऑर्डर पाठवले",
  st_tabs_shop: "स्टोअर प्रोफाइल", st_tabs_biz: "व्यवसाय आणि GST",
  st_vacation: "सुट्टी मोड", st_vac_note: "सुट्टी मोडमध्ये तुमच्या लिस्टिंग मार्केटप्लेसवर थांबतात आणि ऑर्डर होऊ शकत नाही. विक्री सुरू करण्यासाठी स्विच बंद करा.",
  st_vac_on: "तुम्ही सुट्टीवर आहात — लिस्टिंग थांबल्या", st_vac_off: "सामान्य विक्री सुरू",
  st_biz: "व्यवसाय तपशील", gstin: "GSTIN", pan: "PAN", pickup_addr: "पिकअप पत्ता",
  shop_tag: "शॉप टॅगलाइन (तुमच्या सार्वजनिक शॉप पेजवर)", biz_save: "व्यवसाय तपशील जतन करा",
  biz_hint: "GST इनव्हॉइस, TCS स्टेटमेंट आणि पेआउट KYC मध्ये वापरले जाते.",
  st_shop_page: "सार्वजनिक शॉप पेज पहा", biz_saved: "व्यवसाय तपशील जतन झाले",
  st_invalid_gstin: "अवैध GSTIN (15 अक्षरे, उदा. 27AAKCS4821M1ZX)", st_invalid_pan: "अवैध PAN (उदा. AAKCS4821M)",
  st_invalid_ifsc: "अवैध IFSC (उदा. SBIN0004211)",
  change_pass: "पासवर्ड बदला", cur_pass: "सध्याचा पासवर्ड", new_pass: "नवीन पासवर्ड",
  page_of: "पान {p} / {n}", prev: "मागील", next: "पुढील",
  no_offers: "अजून लिस्टिंग नाही — पहिली ऑफर जोडा.", sort_name: "नाव", sort_price: "किंमत", sort_stock: "साठा",
  ntf_title: "सूचना", ntf_mark_all: "सर्व वाचले म्हणून दाखवा", ntf_empty: "अजून सूचना नाही",
  ntf_of: "/", download: "डाउनलोड",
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
const starsHtml = r => { r = Math.max(0, Math.min(5, Math.round(+r || 0)));
  return `<span class="stars">${"★".repeat(r)}<i>${"★".repeat(5 - r)}</i></span>`; };
const dPct = (now, prev) => prev > 0 ? Math.round((now - prev) / prev * 100) : (now > 0 ? 100 : 0);
const deltaHtml = d => d > 0 ? `<span class="d up">▲ ${d}%</span>` : d < 0 ? `<span class="d down">▼ ${Math.abs(d)}%</span>` : `<span class="d flat">—</span>`;
const NTF_ICON = { order: "🧾", return: "↩", stock: "📦", price: "₹", qa: "❓", review: "★", payout: "🏦", system: "ℹ" };

let TOKEN = localStorage.getItem("fd_dealer_token") || "";
let ME = null;            // dealer object from /dealer/login
let TODO = {};            // action-centre counts + badges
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
document.addEventListener("keydown", e => { if (e.key === "Escape") { closeModal(); closeModal("#modalRoot2"); hideNotif(); } });

const SKELETON = `<div class="sk sk-p"></div><div class="sk sk-t"></div>`;
function dShort(s) { const d = new Date(String(s).replace(" ", "T") + (String(s).includes("Z") ? "" : "Z")); return isNaN(d) ? esc(s) : d.toLocaleDateString("en-IN", { day: "2-digit", month: "short" }); }
function dFull(s)  { const d = new Date(String(s).replace(" ", "T") + (String(s).includes("Z") ? "" : "Z")); return isNaN(d) ? esc(s) : d.toLocaleString("en-IN", { day: "2-digit", month: "short", hour: "2-digit", minute: "2-digit" }); }

/* ================= shell ================= */
const NAV = [
  { group: "nav_over" },
  { id: "dash",     icon: '<rect x="3" y="3" width="7" height="9" rx="2"/><rect x="14" y="3" width="7" height="5" rx="2"/><rect x="14" y="12" width="7" height="9" rx="2"/><rect x="3" y="16" width="7" height="5" rx="2"/>' },
  { group: "nav_cat" },
  { id: "listings", icon: '<path d="M21 8 12 3 3 8v8l9 5 9-5Z"/><path d="m3 8 9 5 9-5M12 21v-8"/>' },
  { group: "nav_ord" },
  { id: "orders",   icon: '<path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18M16 10a4 4 0 0 1-8 0"/>' },
  { id: "returns",  icon: '<path d="M9 14 4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 0 1 0 11H11"/>' },
  { group: "nav_fin" },
  { id: "payouts",  icon: '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 12h.01M18 12h.01"/>' },
  { id: "promos",   icon: '<path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0l-7.2-7.2a2 2 0 0 1-.6-1.4V4a2 2 0 0 1 2-2h7.9a2 2 0 0 1 1.4.6l6.5 6.5a2 2 0 0 1 0 2.9Z"/><circle cx="7.5" cy="7.5" r=".8"/>' },
  { group: "nav_cus" },
  { id: "reviews",  icon: '<path d="M12 2l3 6.5 7 .9-5 4.7 1.2 6.9L12 17.6 5.8 21l1.2-6.9-5-4.7 7-.9Z"/>' },
  { id: "qa",       icon: '<circle cx="12" cy="12" r="10"/><path d="M9.1 9a3 3 0 0 1 5.8 1c0 2-3 2.4-3 4"/><path d="M12 17.5h.01"/>' },
  { group: "nav_acc" },
  { id: "store",    icon: '<path d="M3 9 4.5 4h15L21 9"/><path d="M4 9v11h16V9"/><path d="M9 20v-6h6v6"/><path d="M3 9h18"/>' },
];
const SUBS = { dash: "sub_dash", listings: "sub_listings", orders: "sub_orders", returns: "sub_returns",
               payouts: "sub_payouts", promos: "sub_promos", reviews: "sub_reviews", qa: "sub_qa", store: "sub_store" };
const VIEWS = {};

function renderSidebar() {
  let h = "";
  for (const n of NAV) {
    if (n.group) { h += `<div class="sb-group">${esc(t(n.group))}</div>`; continue; }
    let cnt = "";
    if (n.id === "orders" && TODO.pending_accept) cnt = `<span class="cnt">${TODO.pending_accept}</span>`;
    if (n.id === "returns" && TODO.returns_open) cnt = `<span class="cnt">${TODO.returns_open}</span>`;
    if (n.id === "listings" && TODO.low_stock) cnt = `<span class="cnt">${TODO.low_stock}</span>`;
    if (n.id === "qa" && TODO.qa_pending) cnt = `<span class="cnt">${TODO.qa_pending}</span>`;
    if (n.id === "reviews" && TODO.reply_pending) cnt = `<span class="cnt">${TODO.reply_pending}</span>`;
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
      ${ME.vacation ? `<span class="vac">${esc(t("st_vacation")).toUpperCase()}</span>` : ""}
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
  $("#whoName").textContent = ME ? (ME.email || t("app")) : "—";
  $("#whoMail").textContent = ME ? (t("app") + " · " + ME.id) : "—";
}

let ROUTE = "dash";
function load(tab) {
  ROUTE = tab;
  renderSidebar(); renderTop();
  $("#main").innerHTML = SKELETON;
  const fn = VIEWS[tab];
  if (!fn) { location.hash = "#/dash"; return; }
  Promise.resolve().then(fn).catch(e => { $("#main").innerHTML = `<div class="card panel"><div class="err">${esc(t("error_occurred"))}${esc(e.message)}</div></div>`; });
}
window.addEventListener("hashchange", () => {
  const r = (location.hash || "#/dash").replace(/^#\//, "") || "dash";
  if (r !== ROUTE) load(r);
});
function openSb() { $("#sidebar").classList.add("open"); $("#sbBack").classList.add("show"); }
function closeSb() { $("#sidebar").classList.remove("open"); $("#sbBack").classList.remove("show"); }

/* ---------- notification centre ---------- */
let NTF_POLL = null;
async function refreshBell() {
  const j = await apiSoft("/dealer/notifications");
  if (!j) return;
  const dot = $("#bellDot");
  if (j.unread > 0) { dot.style.display = "block"; dot.textContent = j.unread > 99 ? "99+" : j.unread; }
  else dot.style.display = "none";
  renderNotifPanel(j.notifications || []);
}
function renderNotifPanel(list) {
  const p = $("#notifPanel");
  const rows = list.slice(0, 25).map(n => `
    <div class="ntf ${n.read ? "" : "unread"}" data-id="${n.id}" data-link="${esc(n.link || "")}">
      <div class="ic ${esc(n.kind)}">${NTF_ICON[n.kind] || "ℹ"}</div>
      <div class="bd"><b>${esc(n.title)}</b><span>${esc(n.body || "")}</span><time>${dFull(n.at)}</time></div>
      ${n.read ? "" : '<span class="unread-dot"></span>'}
    </div>`).join("");
  p.innerHTML = `<div class="np-h"><b>${esc(t("ntf_title"))}</b><button id="ntfAll">${esc(t("ntf_mark_all"))}</button></div>
    ${rows || `<div style="padding:26px;text-align:center" class="hint">${esc(t("ntf_empty"))}</div>`}`;
  $("#ntfAll").onclick = async () => {
    await apiSoft("/dealer/notifications_read", { method: "POST", body: "{}" });
    refreshBell();
  };
  $$(".ntf").forEach(el => el.addEventListener("click", async () => {
    apiSoft("/dealer/notifications_read", { method: "POST", body: JSON.stringify({ id: +el.dataset.id }) });
    hideNotif(); refreshBell();
    const link = el.dataset.link.replace(/^#\/?/, "");
    if (link && link !== ROUTE) location.hash = "#/" + link;
    else if (link) load(ROUTE);
  }));
}
function hideNotif() { $("#notifPanel").classList.remove("open"); }
document.addEventListener("click", e => {
  const panel = $("#notifPanel");
  if (!panel.classList.contains("open")) return;
  if (!panel.contains(e.target) && !e.target.closest("#btnBell")) hideNotif();
});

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
  refreshBell();
  if (NTF_POLL) clearInterval(NTF_POLL);
  NTF_POLL = setInterval(refreshBell, 60000);
  load(r);
}
function logout() {
  TOKEN = ""; ME = null;
  if (NTF_POLL) { clearInterval(NTF_POLL); NTF_POLL = null; }
  localStorage.removeItem("fd_dealer_token");
  renderLogin();
}
$("#btnLogout").addEventListener("click", logout);
$("#burger").addEventListener("click", openSb);
$("#sbBack").addEventListener("click", closeSb);
$("#btnBell").addEventListener("click", () => { $("#notifPanel").classList.toggle("open"); refreshBell(); });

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
function readFileText(file) {
  return new Promise((res, rej) => {
    const fr = new FileReader();
    fr.onload = () => res(String(fr.result));
    fr.onerror = rej;
    fr.readAsText(file);
  });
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
