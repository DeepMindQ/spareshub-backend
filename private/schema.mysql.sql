-- Fixit Drive — MySQL schema (GoDaddy cPanel > phpMyAdmin > Import)
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) UNIQUE,
  phone VARCHAR(20) UNIQUE,
  password_hash VARCHAR(255),
  role VARCHAR(20) NOT NULL DEFAULT 'customer',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  is_blocked TINYINT(1) NOT NULL DEFAULT 0,
  staff_role VARCHAR(16) NULL,
  last_login DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS otp_codes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  dest VARCHAR(190) NOT NULL,
  code_hash VARCHAR(64) NOT NULL,
  attempts TINYINT NOT NULL DEFAULT 0,
  used TINYINT(1) NOT NULL DEFAULT 0,
  expires_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_otp_dest (dest)
);

CREATE TABLE IF NOT EXISTS categories (
  id VARCHAR(60) PRIMARY KEY,
  name_en VARCHAR(120) NOT NULL,
  img VARCHAR(30),
  note VARCHAR(190),
  sort INT NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS sellers (
  id VARCHAR(20) PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  type VARCHAR(120),
  city VARCHAR(120),
  rating DECIMAL(2,1) DEFAULT 4.5,
  orders_count VARCHAR(30),
  ret DECIMAL(4,1),
  verified TINYINT(1) NOT NULL DEFAULT 0,
  since_year INT,
  resp INT,
  plan VARCHAR(30),
  spec VARCHAR(255),
  email VARCHAR(190) UNIQUE,
  password_hash VARCHAR(255),
  gstin VARCHAR(24) NULL,
  pan VARCHAR(16) NULL,
  phone VARCHAR(20) NULL,
  addr VARCHAR(255) NULL,
  bank_name VARCHAR(120) NULL,
  bank_acct VARCHAR(34) NULL,
  bank_ifsc VARCHAR(16) NULL,
  upi_id VARCHAR(80) NULL,
  vacation INT NOT NULL DEFAULT 0,
  shop_tag VARCHAR(160) NULL,
  kyc_status VARCHAR(12) NOT NULL DEFAULT 'pending',
  kyc_note VARCHAR(255) NULL,
  commission_pct DOUBLE NULL,
  suspended INT NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS car_brands (
  name VARCHAR(120) PRIMARY KEY
);

CREATE TABLE IF NOT EXISTS car_models (
  id INT AUTO_INCREMENT PRIMARY KEY,
  brand VARCHAR(120) NOT NULL,
  name VARCHAR(120) NOT NULL,
  year_from INT,
  year_to INT,
  fuels TEXT,
  variants TEXT,
  INDEX idx_cm_brand (brand)
);

CREATE TABLE IF NOT EXISTS parts (
  id VARCHAR(20) PRIMARY KEY,
  name VARCHAR(220) NOT NULL,
  brand VARCHAR(120),
  oem VARCHAR(60),
  oes TEXT,
  cat VARCHAR(60),
  price DECIMAL(10,2) NOT NULL DEFAULT 0,
  mrp DECIMAL(10,2),
  rating DECIMAL(2,1) DEFAULT 4.5,
  rc INT DEFAULT 0,
  conds TEXT,
  warranty VARCHAR(120),
  origin VARCHAR(80),
  weight VARCHAR(40),
  descr TEXT,
  img VARCHAR(30),
  deal INT,
  sponsored TINYINT(1) NOT NULL DEFAULT 0,
  bulky TINYINT(1) NOT NULL DEFAULT 0,
  hazmat TINYINT(1) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  hsn VARCHAR(12) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_parts_cat (cat),
  INDEX idx_parts_brand (brand)
);

CREATE TABLE IF NOT EXISTS offers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  part_id VARCHAR(20) NOT NULL,
  seller_id VARCHAR(20) NOT NULL,
  cond VARCHAR(10) NOT NULL,
  price DECIMAL(10,2) NOT NULL,
  stock INT NOT NULL DEFAULT 0,
  eta INT DEFAULT 3,
  wty VARCHAR(120),
  preorder TINYINT(1) NOT NULL DEFAULT 0,
  views INT NOT NULL DEFAULT 0,
  low_th INT NOT NULL DEFAULT 5,
  flagged INT NOT NULL DEFAULT 0,
  flag_reason VARCHAR(255) NULL,
  paused INT NOT NULL DEFAULT 0,
  pause_reason VARCHAR(255) NULL,
  UNIQUE KEY uq_offer (part_id, seller_id, cond),
  FOREIGN KEY (part_id) REFERENCES parts(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS fitment (
  id INT AUTO_INCREMENT PRIMARY KEY,
  part_id VARCHAR(20) NOT NULL,
  brand VARCHAR(120) NOT NULL,
  model VARCHAR(120) NOT NULL,
  UNIQUE KEY uq_fit (part_id, model),
  FOREIGN KEY (part_id) REFERENCES parts(id) ON DELETE CASCADE,
  INDEX idx_fit_model (brand, model)
);

CREATE TABLE IF NOT EXISTS coupons (
  code VARCHAR(40) PRIMARY KEY,
  pct DECIMAL(5,2),
  flat DECIMAL(10,2),
  free_ship TINYINT(1) NOT NULL DEFAULT 0,
  cap DECIMAL(10,2),
  min_order DECIMAL(10,2) NOT NULL DEFAULT 0,
  label_en VARCHAR(255),
  label_hi VARCHAR(255),
  label_mr VARCHAR(255),
  valid_from DATETIME,
  valid_to DATETIME,
  usage_limit INT,
  used_count INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1
);

CREATE TABLE IF NOT EXISTS addresses (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  name VARCHAR(120),
  phone VARCHAR(20),
  pin VARCHAR(10),
  addr VARCHAR(255),
  city VARCHAR(120),
  state VARCHAR(120),
  landmark VARCHAR(190),
  is_default TINYINT(1) NOT NULL DEFAULT 0,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS orders (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_no VARCHAR(30) UNIQUE,
  user_id INT,
  customer_name VARCHAR(120),
  phone VARCHAR(20),
  email VARCHAR(190),
  addr TEXT,
  vehicle VARCHAR(190),
  subtotal DECIMAL(10,2) NOT NULL DEFAULT 0,
  discount DECIMAL(10,2) NOT NULL DEFAULT 0,
  fee DECIMAL(10,2) NOT NULL DEFAULT 0,
  remote_fee DECIMAL(10,2) NOT NULL DEFAULT 0,
  total DECIMAL(10,2) NOT NULL DEFAULT 0,
  coupon_code VARCHAR(40),
  payment_method VARCHAR(20) NOT NULL DEFAULT 'cod',
  payment_status VARCHAR(20) NOT NULL DEFAULT 'pending',
  razorpay_order_id VARCHAR(60),
  razorpay_payment_id VARCHAR(60),
  order_status VARCHAR(20) NOT NULL DEFAULT 'placed',
  wa_optin TINYINT(1) NOT NULL DEFAULT 1,
  courier VARCHAR(60),
  tracking_no VARCHAR(60),
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_orders_user (user_id),
  INDEX idx_orders_status (order_status)
);

CREATE TABLE IF NOT EXISTS order_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_id INT NOT NULL,
  part_id VARCHAR(20),
  part_name VARCHAR(220),
  oem VARCHAR(60),
  seller_id VARCHAR(20),
  seller_name VARCHAR(150),
  cond VARCHAR(10),
  price DECIMAL(10,2) NOT NULL,
  qty INT NOT NULL DEFAULT 1,
  FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS order_events (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_id INT NOT NULL,
  status VARCHAR(20),
  note VARCHAR(255),
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS wishlist (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  part_id VARCHAR(20) NOT NULL,
  added_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_wish (user_id, part_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS settings (
  k VARCHAR(64) PRIMARY KEY,
  v TEXT
);

CREATE TABLE IF NOT EXISTS admin_log (
  id INT AUTO_INCREMENT PRIMARY KEY,
  admin_id INT,
  admin_name VARCHAR(120),
  action VARCHAR(40) NOT NULL,
  entity VARCHAR(30),
  entity_id VARCHAR(60),
  detail VARCHAR(255),
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_admin_log_time (created_at)
);

/* ============ v4: dealer portal suite ============ */
/* ---- returns / RTO requests (customer -> dealer) ---- */
CREATE TABLE IF NOT EXISTS dealer_returns (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_id INT NOT NULL,
  order_no VARCHAR(40) NULL,
  seller_id VARCHAR(20) NOT NULL,
  user_id INT NULL,
  customer_name VARCHAR(150) NULL,
  part_id VARCHAR(30) NULL,
  part_name VARCHAR(200) NULL,
  cond VARCHAR(8) NULL,
  qty INT NOT NULL DEFAULT 1,
  amount DOUBLE NOT NULL DEFAULT 0,
  kind VARCHAR(8) NOT NULL DEFAULT 'return',          -- return | rto
  reason VARCHAR(255) NULL,
  comment TEXT NULL,
  status VARCHAR(16) NOT NULL DEFAULT 'requested',    -- requested|approved|rejected|received|refund_initiated|refunded|closed
  refund DOUBLE NULL,
  refund_ref VARCHAR(80) NULL,                        -- v7: finance payment reference (set when finance confirms)
  created_at DATETIME NULL,
  resolved_at DATETIME NULL,
  KEY idx_dr_seller (seller_id, status),
  KEY idx_dr_order (order_id)
);

/* ---- product reviews with dealer reply ---- */
CREATE TABLE IF NOT EXISTS part_reviews (
  id INT AUTO_INCREMENT PRIMARY KEY,
  part_id VARCHAR(30) NOT NULL,
  seller_id VARCHAR(20) NOT NULL,
  user_id INT NULL,
  author VARCHAR(150) NULL,
  order_no VARCHAR(40) NULL,
  rating INT NOT NULL DEFAULT 5,
  title VARCHAR(180) NULL,
  body TEXT NULL,
  reply TEXT NULL,
  reply_at DATETIME NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'visible',      -- visible | hidden
  created_at DATETIME NULL,
  flagged INT NOT NULL DEFAULT 0,
  flag_reason VARCHAR(255) NULL,
  KEY idx_pr_part (part_id, status),
  KEY idx_pr_seller (seller_id, status)
);

/* ---- customer fitment questions + dealer answer ---- */
CREATE TABLE IF NOT EXISTS part_qa (
  id INT AUTO_INCREMENT PRIMARY KEY,
  part_id VARCHAR(30) NOT NULL,
  seller_id VARCHAR(20) NOT NULL,
  user_id INT NULL,
  author VARCHAR(150) NULL,
  question TEXT NOT NULL,
  answer TEXT NULL,
  answered_at DATETIME NULL,
  created_at DATETIME NULL,
  flagged INT NOT NULL DEFAULT 0,
  flag_reason VARCHAR(255) NULL,
  KEY idx_pq_part (part_id),
  KEY idx_pq_seller (seller_id, answered_at)
);

/* ---- buyer <-> dealer messages on an order ---- */
CREATE TABLE IF NOT EXISTS dealer_notes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_id INT NOT NULL,
  seller_id VARCHAR(20) NOT NULL,
  author_kind VARCHAR(8) NOT NULL DEFAULT 'dealer',   -- dealer | customer
  author VARCHAR(150) NULL,
  body TEXT NOT NULL,
  created_at DATETIME NULL,
  KEY idx_dn_order (order_id)
);

/* ---- dealer notification centre ---- */
CREATE TABLE IF NOT EXISTS dealer_notifications (
  id INT AUTO_INCREMENT PRIMARY KEY,
  seller_id VARCHAR(20) NOT NULL,
  kind VARCHAR(24) NOT NULL,                          -- order|return|stock|price|payout|qa|review|system
  title VARCHAR(180) NOT NULL,
  body VARCHAR(255) NULL,
  link VARCHAR(80) NULL,
  is_read INT NOT NULL DEFAULT 0,
  created_at DATETIME NULL,
  KEY idx_dn (seller_id, is_read, id)
);

/* ---- dealer-run promotions (seller-scoped coupon codes) ---- */
CREATE TABLE IF NOT EXISTS seller_promos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  seller_id VARCHAR(20) NOT NULL,
  code VARCHAR(24) NOT NULL,
  kind VARCHAR(6) NOT NULL DEFAULT 'pct',             -- pct | flat
  value DOUBLE NOT NULL,
  min_order DOUBLE NOT NULL DEFAULT 0,
  max_discount DOUBLE NULL,
  used_count INT NOT NULL DEFAULT 0,
  max_uses INT NULL,
  active INT NOT NULL DEFAULT 1,
  starts_on DATE NULL,
  ends_on DATE NULL,
  created_at DATETIME NULL,
  UNIQUE KEY idx_sp_code (seller_id, code)
);

/* ============ v5: admin operations console ============ */
CREATE TABLE IF NOT EXISTS commission_ledger (
  id INT AUTO_INCREMENT PRIMARY KEY,
  seller_id VARCHAR(20) NOT NULL,
  order_id INT NOT NULL,
  order_no VARCHAR(40) NULL,
  kind VARCHAR(10) NOT NULL DEFAULT 'order',          -- order | return_adj
  gross DOUBLE NOT NULL DEFAULT 0,
  rate DOUBLE NOT NULL DEFAULT 0,
  commission DOUBLE NOT NULL DEFAULT 0,
  gateway DOUBLE NOT NULL DEFAULT 0,
  tcs DOUBLE NOT NULL DEFAULT 0,
  net DOUBLE NOT NULL DEFAULT 0,
  status VARCHAR(10) NOT NULL DEFAULT 'accrued',      -- accrued | paid | reversed
  payout_id INT NULL,
  return_id INT NULL,                                 -- v8: return case behind a clawback
  src_ledger_id INT NULL,                             -- v8: original earning row being adjusted
  note VARCHAR(255) NULL,
  created_at DATETIME NULL,
  paid_at DATETIME NULL,
  KEY idx_cl_seller (seller_id, status),
  KEY idx_cl_order (order_id),
  KEY idx_cl_payout (payout_id),
  KEY idx_cl_return (return_id)
);
CREATE TABLE IF NOT EXISTS payouts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  payout_no VARCHAR(40) NOT NULL,
  seller_id VARCHAR(20) NOT NULL,
  items INT NOT NULL DEFAULT 0,
  gross DOUBLE NOT NULL DEFAULT 0,
  commission DOUBLE NOT NULL DEFAULT 0,
  gateway DOUBLE NOT NULL DEFAULT 0,
  tcs DOUBLE NOT NULL DEFAULT 0,
  net DOUBLE NOT NULL DEFAULT 0,
  utr VARCHAR(40) NULL,                               -- bank UTR / reference once paid
  status VARCHAR(12) NOT NULL DEFAULT 'processing',   -- processing | paid | cancelled
  note VARCHAR(255) NULL,
  created_by VARCHAR(150) NULL,
  created_at DATETIME NULL,
  paid_at DATETIME NULL,
  KEY idx_po_seller (seller_id, status)
);
CREATE TABLE IF NOT EXISTS risk_flags (
  id INT AUTO_INCREMENT PRIMARY KEY,
  kind VARCHAR(10) NOT NULL,                          -- order|seller|customer|review|part|offer
  entity_id VARCHAR(40) NOT NULL,
  seller_id VARCHAR(20) NULL,
  reason VARCHAR(255) NOT NULL,
  severity VARCHAR(8) NOT NULL DEFAULT 'medium',      -- low | medium | high
  status VARCHAR(10) NOT NULL DEFAULT 'open',         -- open | reviewing | dismissed | confirmed
  note VARCHAR(255) NULL,
  created_by VARCHAR(150) NULL,                       -- 'system' or admin name
  created_at DATETIME NULL,
  resolved_at DATETIME NULL,
  KEY idx_rf_status (status, severity),
  KEY idx_rf_entity (kind, entity_id)
);
CREATE TABLE IF NOT EXISTS announcements (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(180) NOT NULL,
  body TEXT NOT NULL,
  audience VARCHAR(10) NOT NULL DEFAULT 'all',        -- dealers | customers | all
  active INT NOT NULL DEFAULT 1,
  created_by VARCHAR(150) NULL,
  created_at DATETIME NULL,
  expires_at DATETIME NULL,
  KEY idx_an_active (active, audience)
);

/* ============ v6: staff & permissions, shipments, catalogue review, returns, garage ============ */
CREATE TABLE IF NOT EXISTS order_shipments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_id INT NOT NULL,
  seller_id VARCHAR(20) NOT NULL,
  seller_name VARCHAR(150) NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'awaiting',
  courier VARCHAR(60) NULL,
  tracking_no VARCHAR(60) NULL,
  dispatched_at DATETIME NULL,
  delivered_at DATETIME NULL,
  updated_by VARCHAR(150) NULL,
  note VARCHAR(255) NULL,
  return_id INT NULL,                                 -- v7: linked return case when returned
  created_at DATETIME NULL,
  updated_at DATETIME NULL,
  KEY idx_os_order (order_id),
  KEY idx_os_status (status),
  KEY idx_os_trk (tracking_no)
);
CREATE TABLE IF NOT EXISTS catalogue_submissions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  seller_id VARCHAR(20) NOT NULL,
  part_id VARCHAR(30) NULL,
  kind VARCHAR(8) NOT NULL DEFAULT 'new',
  payload TEXT NOT NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'pending',
  reason VARCHAR(255) NULL,
  reviewer VARCHAR(150) NULL,
  created_at DATETIME NULL,
  decided_at DATETIME NULL,
  KEY idx_cs_status (status, id),
  KEY idx_cs_seller (seller_id, status)
);
CREATE TABLE IF NOT EXISTS return_events (
  id INT AUTO_INCREMENT PRIMARY KEY,
  return_id INT NOT NULL,
  actor_kind VARCHAR(8) NOT NULL DEFAULT 'system',
  actor VARCHAR(150) NULL,
  kind VARCHAR(8) NOT NULL DEFAULT 'status',
  body TEXT NOT NULL,
  created_at DATETIME NULL,
  KEY idx_re_return (return_id, id)
);
CREATE TABLE IF NOT EXISTS customer_vehicles (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  make VARCHAR(40) NOT NULL,
  model VARCHAR(60) NOT NULL,
  year INT NOT NULL,
  fuel VARCHAR(20) NULL,
  variant VARCHAR(60) NULL,
  vin VARCHAR(20) NULL,
  plate VARCHAR(20) NULL,
  created_at DATETIME NULL,
  KEY idx_cv_user (user_id)
);
