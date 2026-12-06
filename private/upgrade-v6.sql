-- Fixit Drive — v6 upgrade for EXISTING installs (run in phpMyAdmin if you
-- prefer manual migration; seed.php also applies these automatically).
-- Safe to run once. Do NOT run twice (ALTERs will error on duplicate columns).
-- v6 = staff & permissions, per-dealer shipments, catalogue review queue,
--      customer accounts (addresses + vehicles), return case timeline.

/* ---- users: staff accounts with granular roles ----
   staff_role: NULL (customer / legacy full admin) | owner | catalogue | dispatch | support | finance
   Legacy admins (role='admin', staff_role NULL) keep FULL access (treated as owner). */
ALTER TABLE users ADD COLUMN staff_role VARCHAR(16) NULL;
ALTER TABLE users ADD COLUMN last_login DATETIME NULL;

/* ---- offers: catalogue pause (pending fix) ---- */
ALTER TABLE offers ADD COLUMN paused INT NOT NULL DEFAULT 0;
ALTER TABLE offers ADD COLUMN pause_reason VARCHAR(255) NULL;

/* ---- per-dealer shipments: one row per (order x seller) ---- */
CREATE TABLE IF NOT EXISTS order_shipments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_id INT NOT NULL,
  seller_id VARCHAR(20) NOT NULL,
  seller_name VARCHAR(150) NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'awaiting',   -- awaiting|packed|dispatched|in_transit|delivered|cancelled|returned
  courier VARCHAR(60) NULL,
  tracking_no VARCHAR(60) NULL,
  dispatched_at DATETIME NULL,
  delivered_at DATETIME NULL,
  updated_by VARCHAR(150) NULL,
  note VARCHAR(255) NULL,
  created_at DATETIME NULL,
  updated_at DATETIME NULL,
  KEY idx_os_order (order_id),
  KEY idx_os_status (status),
  KEY idx_os_trk (tracking_no)
);

/* ---- catalogue review: dealer part proposals ---- */
CREATE TABLE IF NOT EXISTS catalogue_submissions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  seller_id VARCHAR(20) NOT NULL,
  part_id VARCHAR(30) NULL,                          -- NULL = brand-new part proposal
  kind VARCHAR(8) NOT NULL DEFAULT 'new',            -- new | edit
  payload TEXT NOT NULL,                             -- JSON: name, brand, cat, oem, cond, price, stock, eta, wty, fits[]
  status VARCHAR(10) NOT NULL DEFAULT 'pending',     -- pending | approved | rejected
  reason VARCHAR(255) NULL,                          -- rejection / pause reason (shown to dealer)
  reviewer VARCHAR(150) NULL,
  created_at DATETIME NULL,
  decided_at DATETIME NULL,
  KEY idx_cs_status (status, id),
  KEY idx_cs_seller (seller_id, status)
);

/* ---- return case timeline: every actor, every step ---- */
CREATE TABLE IF NOT EXISTS return_events (
  id INT AUTO_INCREMENT PRIMARY KEY,
  return_id INT NOT NULL,
  actor_kind VARCHAR(8) NOT NULL DEFAULT 'system',   -- customer | dealer | admin | system
  actor VARCHAR(150) NULL,
  kind VARCHAR(8) NOT NULL DEFAULT 'status',         -- status | message
  body TEXT NOT NULL,
  created_at DATETIME NULL,
  KEY idx_re_return (return_id, id)
);

/* ---- customer saved vehicles (cross-device garage) ---- */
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
