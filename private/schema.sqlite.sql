-- Fixit Drive — SQLite schema (local testing only; GoDaddy uses schema.mysql.sql)
PRAGMA foreign_keys = ON;

CREATE TABLE IF NOT EXISTS users (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  email TEXT UNIQUE,
  phone TEXT UNIQUE,
  password_hash TEXT,
  role TEXT NOT NULL DEFAULT 'customer',
  is_active INTEGER NOT NULL DEFAULT 1,
  is_blocked INTEGER NOT NULL DEFAULT 0,
  staff_role TEXT,
  last_login TEXT,
  created_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE TABLE IF NOT EXISTS otp_codes (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  dest TEXT NOT NULL,
  code_hash TEXT NOT NULL,
  attempts INTEGER NOT NULL DEFAULT 0,
  used INTEGER NOT NULL DEFAULT 0,
  expires_at TEXT NOT NULL,
  created_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_otp_dest ON otp_codes(dest);
CREATE TABLE IF NOT EXISTS categories (
  id TEXT PRIMARY KEY, name_en TEXT NOT NULL, img TEXT, note TEXT, sort INTEGER NOT NULL DEFAULT 0);
CREATE TABLE IF NOT EXISTS sellers (
  id TEXT PRIMARY KEY, name TEXT NOT NULL, type TEXT, city TEXT, rating REAL DEFAULT 4.5,
  orders_count TEXT, ret REAL, verified INTEGER NOT NULL DEFAULT 0, since_year INTEGER,
  resp INTEGER, plan TEXT, spec TEXT,
  email TEXT UNIQUE, password_hash TEXT,
  gstin TEXT, pan TEXT, phone TEXT, addr TEXT,
  bank_name TEXT, bank_acct TEXT, bank_ifsc TEXT, upi_id TEXT,
  vacation INTEGER NOT NULL DEFAULT 0, shop_tag TEXT,
  kyc_status TEXT NOT NULL DEFAULT 'pending', kyc_note TEXT,
  commission_pct REAL, suspended INTEGER NOT NULL DEFAULT 0);
CREATE TABLE IF NOT EXISTS car_brands (name TEXT PRIMARY KEY);
CREATE TABLE IF NOT EXISTS car_models (
  id INTEGER PRIMARY KEY AUTOINCREMENT, brand TEXT NOT NULL, name TEXT NOT NULL,
  year_from INTEGER, year_to INTEGER, fuels TEXT, variants TEXT);
CREATE INDEX IF NOT EXISTS idx_cm_brand ON car_models(brand);
CREATE TABLE IF NOT EXISTS parts (
  id TEXT PRIMARY KEY, name TEXT NOT NULL, brand TEXT, oem TEXT, oes TEXT, cat TEXT,
  price REAL NOT NULL DEFAULT 0, mrp REAL, rating REAL DEFAULT 4.5, rc INTEGER DEFAULT 0,
  conds TEXT, warranty TEXT, origin TEXT, weight TEXT, descr TEXT, img TEXT,
  deal INTEGER, sponsored INTEGER NOT NULL DEFAULT 0, bulky INTEGER NOT NULL DEFAULT 0,
  hazmat INTEGER NOT NULL DEFAULT 0, is_active INTEGER NOT NULL DEFAULT 1,
  hsn TEXT,
  created_at TEXT NOT NULL DEFAULT (datetime('now')));
CREATE INDEX IF NOT EXISTS idx_parts_cat ON parts(cat);
CREATE INDEX IF NOT EXISTS idx_parts_brand ON parts(brand);
CREATE TABLE IF NOT EXISTS offers (
  id INTEGER PRIMARY KEY AUTOINCREMENT, part_id TEXT NOT NULL, seller_id TEXT NOT NULL,
  cond TEXT NOT NULL, price REAL NOT NULL, stock INTEGER NOT NULL DEFAULT 0,
  eta INTEGER DEFAULT 3, wty TEXT, preorder INTEGER NOT NULL DEFAULT 0,
  views INTEGER NOT NULL DEFAULT 0, low_th INTEGER NOT NULL DEFAULT 5,
  flagged INTEGER NOT NULL DEFAULT 0, flag_reason TEXT,
  paused INTEGER NOT NULL DEFAULT 0, pause_reason TEXT,
  UNIQUE (part_id, seller_id, cond),
  FOREIGN KEY (part_id) REFERENCES parts(id) ON DELETE CASCADE);
CREATE TABLE IF NOT EXISTS fitment (
  id INTEGER PRIMARY KEY AUTOINCREMENT, part_id TEXT NOT NULL, brand TEXT NOT NULL,
  model TEXT NOT NULL, UNIQUE (part_id, model),
  FOREIGN KEY (part_id) REFERENCES parts(id) ON DELETE CASCADE);
CREATE INDEX IF NOT EXISTS idx_fit_model ON fitment(brand, model);
CREATE TABLE IF NOT EXISTS coupons (
  code TEXT PRIMARY KEY, pct REAL, flat REAL, free_ship INTEGER NOT NULL DEFAULT 0, cap REAL,
  min_order REAL NOT NULL DEFAULT 0, label_en TEXT, label_hi TEXT, label_mr TEXT,
  valid_from TEXT, valid_to TEXT, usage_limit INTEGER, used_count INTEGER NOT NULL DEFAULT 0,
  is_active INTEGER NOT NULL DEFAULT 1);
CREATE TABLE IF NOT EXISTS addresses (
  id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, name TEXT, phone TEXT,
  pin TEXT, addr TEXT, city TEXT, state TEXT, landmark TEXT, is_default INTEGER NOT NULL DEFAULT 0,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE);
CREATE TABLE IF NOT EXISTS orders (
  id INTEGER PRIMARY KEY AUTOINCREMENT, order_no TEXT UNIQUE, user_id INTEGER,
  customer_name TEXT, phone TEXT, email TEXT, addr TEXT, vehicle TEXT,
  subtotal REAL NOT NULL DEFAULT 0, discount REAL NOT NULL DEFAULT 0, fee REAL NOT NULL DEFAULT 0,
  remote_fee REAL NOT NULL DEFAULT 0, total REAL NOT NULL DEFAULT 0, coupon_code TEXT,
  payment_method TEXT NOT NULL DEFAULT 'cod', payment_status TEXT NOT NULL DEFAULT 'pending',
  razorpay_order_id TEXT, razorpay_payment_id TEXT, order_status TEXT NOT NULL DEFAULT 'placed',
  wa_optin INTEGER NOT NULL DEFAULT 1,
  courier TEXT, tracking_no TEXT,
  created_at TEXT NOT NULL DEFAULT (datetime('now')), updated_at TEXT NOT NULL DEFAULT (datetime('now')));
CREATE INDEX IF NOT EXISTS idx_orders_user ON orders(user_id);
CREATE INDEX IF NOT EXISTS idx_orders_status ON orders(order_status);
CREATE TABLE IF NOT EXISTS order_items (
  id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INTEGER NOT NULL, part_id TEXT, part_name TEXT,
  oem TEXT, seller_id TEXT, seller_name TEXT, cond TEXT, price REAL NOT NULL, qty INTEGER NOT NULL DEFAULT 1,
  FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE);
CREATE TABLE IF NOT EXISTS order_events (
  id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INTEGER NOT NULL, status TEXT, note TEXT,
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE);
CREATE TABLE IF NOT EXISTS wishlist (
  id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, part_id TEXT NOT NULL,
  added_at TEXT NOT NULL DEFAULT (datetime('now')), UNIQUE (user_id, part_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE);
CREATE TABLE IF NOT EXISTS settings (k TEXT PRIMARY KEY, v TEXT);
CREATE TABLE IF NOT EXISTS admin_log (
  id INTEGER PRIMARY KEY AUTOINCREMENT, admin_id INTEGER, admin_name TEXT,
  action TEXT NOT NULL, entity TEXT, entity_id TEXT, detail TEXT,
  created_at TEXT NOT NULL DEFAULT (datetime('now')));
CREATE INDEX IF NOT EXISTS idx_admin_log_time ON admin_log(created_at);

/* ============ v4: dealer portal suite ============ */
CREATE TABLE IF NOT EXISTS dealer_returns (
  id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INTEGER NOT NULL, order_no TEXT,
  seller_id TEXT NOT NULL, user_id INTEGER, customer_name TEXT,
  part_id TEXT, part_name TEXT, cond TEXT, qty INTEGER NOT NULL DEFAULT 1,
  amount REAL NOT NULL DEFAULT 0, kind TEXT NOT NULL DEFAULT 'return',
  reason TEXT, comment TEXT, status TEXT NOT NULL DEFAULT 'requested',
  refund REAL, refund_ref TEXT, created_at TEXT, resolved_at TEXT);
CREATE INDEX IF NOT EXISTS idx_dr_seller ON dealer_returns(seller_id, status);
CREATE TABLE IF NOT EXISTS part_reviews (
  id INTEGER PRIMARY KEY AUTOINCREMENT, part_id TEXT NOT NULL, seller_id TEXT NOT NULL,
  user_id INTEGER, author TEXT, order_no TEXT, rating INTEGER NOT NULL DEFAULT 5,
  title TEXT, body TEXT, reply TEXT, reply_at TEXT,
  status TEXT NOT NULL DEFAULT 'visible', created_at TEXT,
  flagged INTEGER NOT NULL DEFAULT 0, flag_reason TEXT);
CREATE INDEX IF NOT EXISTS idx_pr_part ON part_reviews(part_id, status);
CREATE INDEX IF NOT EXISTS idx_pr_seller ON part_reviews(seller_id, status);
CREATE TABLE IF NOT EXISTS part_qa (
  id INTEGER PRIMARY KEY AUTOINCREMENT, part_id TEXT NOT NULL, seller_id TEXT NOT NULL,
  user_id INTEGER, author TEXT, question TEXT NOT NULL,
  answer TEXT, answered_at TEXT, created_at TEXT,
  flagged INTEGER NOT NULL DEFAULT 0, flag_reason TEXT);
CREATE INDEX IF NOT EXISTS idx_pq_part ON part_qa(part_id);
CREATE INDEX IF NOT EXISTS idx_pq_seller ON part_qa(seller_id, answered_at);
CREATE TABLE IF NOT EXISTS dealer_notes (
  id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INTEGER NOT NULL, seller_id TEXT NOT NULL,
  author_kind TEXT NOT NULL DEFAULT 'dealer', author TEXT, body TEXT NOT NULL, created_at TEXT);
CREATE INDEX IF NOT EXISTS idx_dn_order ON dealer_notes(order_id);
CREATE TABLE IF NOT EXISTS dealer_notifications (
  id INTEGER PRIMARY KEY AUTOINCREMENT, seller_id TEXT NOT NULL, kind TEXT NOT NULL,
  title TEXT NOT NULL, body TEXT, link TEXT,
  is_read INTEGER NOT NULL DEFAULT 0, created_at TEXT);
CREATE INDEX IF NOT EXISTS idx_dn ON dealer_notifications(seller_id, is_read, id);
CREATE TABLE IF NOT EXISTS seller_promos (
  id INTEGER PRIMARY KEY AUTOINCREMENT, seller_id TEXT NOT NULL, code TEXT NOT NULL,
  kind TEXT NOT NULL DEFAULT 'pct', value REAL NOT NULL, min_order REAL NOT NULL DEFAULT 0,
  max_discount REAL, used_count INTEGER NOT NULL DEFAULT 0, max_uses INTEGER,
  active INTEGER NOT NULL DEFAULT 1, starts_on TEXT, ends_on TEXT, created_at TEXT,
  UNIQUE (seller_id, code));

/* ============ v5: admin operations console ============ */
CREATE TABLE IF NOT EXISTS commission_ledger (
  id INTEGER PRIMARY KEY AUTOINCREMENT, seller_id TEXT NOT NULL,
  order_id INTEGER NOT NULL, order_no TEXT,
  kind TEXT NOT NULL DEFAULT 'order',
  gross REAL NOT NULL DEFAULT 0, rate REAL NOT NULL DEFAULT 0,
  commission REAL NOT NULL DEFAULT 0, gateway REAL NOT NULL DEFAULT 0,
  tcs REAL NOT NULL DEFAULT 0, net REAL NOT NULL DEFAULT 0,
  status TEXT NOT NULL DEFAULT 'accrued', payout_id INTEGER,
  return_id INTEGER,             /* v8: return case behind a clawback */
  src_ledger_id INTEGER,         /* v8: original earning row being adjusted */
  note TEXT, created_at TEXT, paid_at TEXT);
CREATE INDEX IF NOT EXISTS idx_cl_seller ON commission_ledger(seller_id, status);
CREATE INDEX IF NOT EXISTS idx_cl_order ON commission_ledger(order_id);
CREATE INDEX IF NOT EXISTS idx_cl_payout ON commission_ledger(payout_id);
CREATE INDEX IF NOT EXISTS idx_cl_return ON commission_ledger(return_id);
CREATE TABLE IF NOT EXISTS payouts (
  id INTEGER PRIMARY KEY AUTOINCREMENT, payout_no TEXT NOT NULL, seller_id TEXT NOT NULL,
  items INTEGER NOT NULL DEFAULT 0, gross REAL NOT NULL DEFAULT 0,
  commission REAL NOT NULL DEFAULT 0, gateway REAL NOT NULL DEFAULT 0,
  tcs REAL NOT NULL DEFAULT 0, net REAL NOT NULL DEFAULT 0,
  utr TEXT, status TEXT NOT NULL DEFAULT 'processing', note TEXT,
  created_by TEXT, created_at TEXT, paid_at TEXT);
CREATE INDEX IF NOT EXISTS idx_po_seller ON payouts(seller_id, status);
CREATE TABLE IF NOT EXISTS risk_flags (
  id INTEGER PRIMARY KEY AUTOINCREMENT, kind TEXT NOT NULL, entity_id TEXT NOT NULL,
  seller_id TEXT, reason TEXT NOT NULL, severity TEXT NOT NULL DEFAULT 'medium',
  status TEXT NOT NULL DEFAULT 'open', note TEXT, created_by TEXT,
  created_at TEXT, resolved_at TEXT);
CREATE INDEX IF NOT EXISTS idx_rf_status ON risk_flags(status, severity);
CREATE INDEX IF NOT EXISTS idx_rf_entity ON risk_flags(kind, entity_id);
CREATE TABLE IF NOT EXISTS announcements (
  id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT NOT NULL, body TEXT NOT NULL,
  audience TEXT NOT NULL DEFAULT 'all', active INTEGER NOT NULL DEFAULT 1,
  created_by TEXT, created_at TEXT, expires_at TEXT);
CREATE INDEX IF NOT EXISTS idx_an_active ON announcements(active, audience);

/* ============ v6: staff & permissions, shipments, catalogue review, returns, garage ============ */
CREATE TABLE IF NOT EXISTS order_shipments (
  id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INTEGER NOT NULL,
  seller_id TEXT NOT NULL, seller_name TEXT,
  status TEXT NOT NULL DEFAULT 'awaiting',
  courier TEXT, tracking_no TEXT,
  dispatched_at TEXT, delivered_at TEXT,
  updated_by TEXT, note TEXT, return_id INTEGER,
  created_at TEXT, updated_at TEXT);
CREATE INDEX IF NOT EXISTS idx_os_order ON order_shipments(order_id);
CREATE INDEX IF NOT EXISTS idx_os_status ON order_shipments(status);
CREATE INDEX IF NOT EXISTS idx_os_trk ON order_shipments(tracking_no);
CREATE TABLE IF NOT EXISTS catalogue_submissions (
  id INTEGER PRIMARY KEY AUTOINCREMENT, seller_id TEXT NOT NULL,
  part_id TEXT, kind TEXT NOT NULL DEFAULT 'new',
  payload TEXT NOT NULL, status TEXT NOT NULL DEFAULT 'pending',
  reason TEXT, reviewer TEXT,
  created_at TEXT, decided_at TEXT);
CREATE INDEX IF NOT EXISTS idx_cs_status ON catalogue_submissions(status, id);
CREATE INDEX IF NOT EXISTS idx_cs_seller ON catalogue_submissions(seller_id, status);
CREATE TABLE IF NOT EXISTS return_events (
  id INTEGER PRIMARY KEY AUTOINCREMENT, return_id INTEGER NOT NULL,
  actor_kind TEXT NOT NULL DEFAULT 'system', actor TEXT,
  kind TEXT NOT NULL DEFAULT 'status', body TEXT NOT NULL, created_at TEXT);
CREATE INDEX IF NOT EXISTS idx_re_return ON return_events(return_id, id);
CREATE TABLE IF NOT EXISTS customer_vehicles (
  id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL,
  make TEXT NOT NULL, model TEXT NOT NULL, year INTEGER NOT NULL,
  fuel TEXT, variant TEXT, vin TEXT, plate TEXT, created_at TEXT);
CREATE INDEX IF NOT EXISTS idx_cv_user ON customer_vehicles(user_id);
