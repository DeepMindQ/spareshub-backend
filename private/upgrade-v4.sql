-- Fixit Drive — v4 upgrade for EXISTING installs (run in phpMyAdmin if you
-- prefer manual migration; seed.php also applies these automatically).
-- Safe to run once. Do NOT run twice (ALTERs will error on duplicate columns).
-- v4 = dealer portal v4: seller business profile (GST/bank), returns & RTO,
--      product reviews + Q&A, dealer notifications, dealer promotions,
--      listing view counters + low-stock thresholds, part HSN codes.

/* ---- sellers: business, GST, bank & shop fields ---- */
ALTER TABLE sellers ADD COLUMN gstin VARCHAR(24) NULL;
ALTER TABLE sellers ADD COLUMN pan VARCHAR(16) NULL;
ALTER TABLE sellers ADD COLUMN phone VARCHAR(20) NULL;
ALTER TABLE sellers ADD COLUMN addr VARCHAR(255) NULL;
ALTER TABLE sellers ADD COLUMN bank_name VARCHAR(120) NULL;
ALTER TABLE sellers ADD COLUMN bank_acct VARCHAR(34) NULL;
ALTER TABLE sellers ADD COLUMN bank_ifsc VARCHAR(16) NULL;
ALTER TABLE sellers ADD COLUMN upi_id VARCHAR(80) NULL;
ALTER TABLE sellers ADD COLUMN vacation INT NOT NULL DEFAULT 0;
ALTER TABLE sellers ADD COLUMN shop_tag VARCHAR(160) NULL;

/* ---- parts: HSN code for GST invoices ---- */
ALTER TABLE parts ADD COLUMN hsn VARCHAR(12) NULL;

/* ---- offers: view counters + per-listing low-stock threshold ---- */
ALTER TABLE offers ADD COLUMN views INT NOT NULL DEFAULT 0;
ALTER TABLE offers ADD COLUMN low_th INT NOT NULL DEFAULT 5;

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
  status VARCHAR(12) NOT NULL DEFAULT 'requested',    -- requested|approved|rejected|received|refunded|closed
  refund DOUBLE NULL,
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
