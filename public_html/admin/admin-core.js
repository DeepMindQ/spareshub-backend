/* Fixit Drive Admin v2 — core: i18n, helpers, shell, router. Vanilla JS. */
"use strict";

/* ================= i18n ================= */
const I18N = {
en: {
  nav_catalogue_review: "Catalogue review",
  nav_employees: "Employees", nav_returns: "Returns",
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
  s_phone: "Support phone", s_email: "Support email", s_notice: "Store notice (shown to staff)",
  settings_saved: "Settings saved.",
  log_t: "Activity log", time: "Time", admin: "Admin", action: "Action", entity: "Entity", detail: "Detail",
  log_empty: "No activity recorded yet.",
  saved: "Saved", updated: "Updated", deleted: "Deleted", error_occurred: "Error: ",
  yes: "Yes", no: "No", all: "All", none: "—",
  st_placed: "Placed", st_confirmed: "Confirmed", st_packed: "Packed", st_shipped: "Shipped",
  st_delivered: "Delivered", st_cancelled: "Cancelled",
  pay_pending: "Pending", pay_paid: "Paid", pay_failed: "Failed", pay_refunded: "Refunded",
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
},
hi: {
  nav_catalogue_review: "कैटलॉग समीक्षा",
  nav_employees: "कर्मचारी", nav_returns: "रिटर्न",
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
  s_phone: "सपोर्ट फ़ोन", s_email: "सपोर्ट ईमेल", s_notice: "स्टोर सूचना (स्टाफ के लिए)",
  settings_saved: "सेटिंग्स सहेजी गईं।",
  log_t: "गतिविधि लॉग", time: "समय", admin: "एडमिन", action: "कार्य", entity: "वस्तु", detail: "विवरण",
  log_empty: "अभी कोई गतिविधि नहीं।",
  saved: "सहेजा गया", updated: "अपडेट हुआ", deleted: "हटाया गया", error_occurred: "त्रुटि: ",
  yes: "हाँ", no: "नहीं", all: "सभी", none: "—",
  st_placed: "प्लेस्ड", st_confirmed: "कन्फर्म्ड", st_packed: "पैक्ड", st_shipped: "शिप्ड",
  st_delivered: "डिलीवर्ड", st_cancelled: "रद्द",
  pay_pending: "लंबित", pay_paid: "भुगतान", pay_failed: "विफल", pay_refunded: "रिफंड",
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
},
mr: {
  nav_catalogue_review: "कॅटलॉग परीक्षण",
  nav_employees: "कर्मचारी", nav_returns: "परतावा",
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
  s_phone: "सपोर्ट फोन", s_email: "सपोर्ट ईमेल", s_notice: "स्टोअर सूचना (कर्मचाऱ्यांसाठी)",
  settings_saved: "सेटिंग्ज जतन झाल्या.",
  log_t: "क्रियाकलाप लॉग", time: "वेळ", admin: "अ‍ॅडमिन", action: "कृती", entity: "वस्तू", detail: "तपशील",
  log_empty: "अजून क्रियाकलाप नाही.",
  saved: "जतन झाले", updated: "अपडेट झाले", deleted: "काढले", error_occurred: "त्रुटी: ",
  yes: "हो", no: "नाही", all: "सर्व", none: "—",
  st_placed: "प्लेस", st_confirmed: "कन्फर्म", st_packed: "पॅक", st_shipped: "शिप",
  st_delivered: "डिलिव्हर", st_cancelled: "रद्द",
  pay_pending: "प्रलंबित", pay_paid: "पेमेंट", pay_failed: "अयशस्वी", pay_refunded: "परतावा",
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
const STATUSES = ["placed", "confirmed", "packed", "shipped", "delivered", "cancelled"];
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
const STAFF_TABS = { dispatch: ["orders"], catalogue: ["products","catalogue_review"], finance: ["orders","returns"], support: ["orders","returns"] };
function consoleTabs(role) { return role === "admin" ? NAV.filter(n => n.id).map(n => n.id) : (Object.hasOwn(STAFF_TABS, role) ? STAFF_TABS[role] : []); }
const NAV = [
  { group: "nav_over" },
  { id: "dash",     icon: '<rect x="3" y="3" width="7" height="9" rx="2"/><rect x="14" y="3" width="7" height="5" rx="2"/><rect x="14" y="12" width="7" height="9" rx="2"/><rect x="3" y="16" width="7" height="5" rx="2"/>' },
  { group: "nav_manage" },
  { id: "orders",   icon: '<path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18M16 10a4 4 0 0 1-8 0"/>' },
  { id: "products", icon: '<path d="M21 8 12 3 3 8v8l9 5 9-5Z"/><path d="m3 8 9 5 9-5M12 21v-8"/>' },
  { id: "sellers",  icon: '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>' },
  { id: "coupons",  icon: '<path d="M3 9V7a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v2a2 2 0 0 0 0 6v2a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-2a2 2 0 0 0 0-6Z"/><path d="M13 5v14" stroke-dasharray="2 2"/>' },
  { id: "customers",icon: '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>' },
  { group: "nav_system" },
  { id: "returns", icon: '<path d="M8 8H3l4-4M3 8h11a6 6 0 1 1 0 12h-4"/>' },
  { id: "catalogue_review", icon: '<path d="m4 12 5 5L20 6"/>' },
  { id: "employees", icon: '<circle cx="12" cy="7" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/>' },
  { id: "settings", icon: '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1Z"/>' },
  { id: "log",      icon: '<path d="M12 8v4l3 3"/><circle cx="12" cy="12" r="9"/>' },
];
const SUBS = { dash: "sub_dash", orders: "sub_orders", products: "sub_products", sellers: "sub_sellers", coupons: "sub_coupons", customers: "sub_customers", settings: "sub_settings", log: "sub_log" };

let TODO_COUNTS = {};
function renderSidebar() {
  let h = "";
  for (const n of NAV) {
    if (n.group) { h += `<div class="sb-group">${esc(t(n.group))}</div>`; continue; }
    if (!ME || !consoleTabs(ME.role).includes(n.id)) continue;
    const cnt = (n.id === "orders" && TODO_COUNTS.placed) ? `<span class="cnt">${TODO_COUNTS.placed}</span>` : "";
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
  $("#whoName").textContent = ME ? ME.name : "—";
  $("#whoMail").textContent = ME ? ME.email : "—";
}

let ROUTE = "dash";
function load(tab) {
  if (!ME) return;
  const allowed = consoleTabs(ME.role);
  if (!allowed.includes(tab)) tab = allowed[0];
  ROUTE = tab;
  renderSidebar(); renderTop();
  $("#main").innerHTML = SKELETON;
  const fn = { dash: viewDash, orders: viewOrders, products: viewProducts, sellers: viewSellers,
               coupons: viewCoupons, customers: viewCustomers, settings: viewSettings, employees: viewEmployees, returns: viewAdminReturns, catalogue_review: viewCatalogueReview, log: viewLog }[tab];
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
    const s = ME.role === "admin" ? await apiSoft("/admin/stats") : null;
    TODO_COUNTS = (s && s.stats && s.stats.todo) || {};
    renderSidebar();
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
    if (!consoleTabs(j.user.role).length) { $("#liErr").textContent = t("lg_notadmin"); return; }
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
    if (!res.ok) throw new Error(String(res.status));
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
      if (consoleTabs(j.user.role).length) { ME = j.user; enter(); return; }
    } catch (e) { if (e.message === "unauthorized") { /* already logged out */ } }
    logout();
  } else renderLogin();
})();
