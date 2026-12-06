-- Fixit Drive — v5 upgrade for EXISTING installs (run in phpMyAdmin if you
-- prefer manual migration; seed.php also applies these automatically).
-- Safe to run once. Do NOT run twice (ALTERs will error on duplicate columns).
-- v5 = admin operations console: commission ledger + payout runs, returns
--      arbitration, risk flags, announcements, seller KYC / commission
--      override / suspension, review-Q&A-offer moderation flags.

/* ---- sellers: KYC workflow, per-seller commission override, suspension ---- */
ALTER TABLE sellers ADD COLUMN kyc_status VARCHAR(12) NOT NULL DEFAULT 'pending';  -- pending|verified|rejected
ALTER TABLE sellers ADD COLUMN kyc_note VARCHAR(255) NULL;
ALTER TABLE sellers ADD COLUMN commission_pct DOUBLE NULL;                         -- NULL = platform default
ALTER TABLE sellers ADD COLUMN suspended INT NOT NULL DEFAULT 0;

/* ---- moderation flags on user-generated content + listings ---- */
ALTER TABLE part_reviews ADD COLUMN flagged INT NOT NULL DEFAULT 0;
ALTER TABLE part_reviews ADD COLUMN flag_reason VARCHAR(255) NULL;
ALTER TABLE part_qa ADD COLUMN flagged INT NOT NULL DEFAULT 0;
ALTER TABLE part_qa ADD COLUMN flag_reason VARCHAR(255) NULL;
ALTER TABLE offers ADD COLUMN flagged INT NOT NULL DEFAULT 0;
ALTER TABLE offers ADD COLUMN flag_reason VARCHAR(255) NULL;

/* ---- commission ledger: materialized per order x seller on delivery ---- */
CREATE TABLE IF NOT EXISTS commission_ledger (
  id INT AUTO_INCREMENT PRIMARY KEY,
  seller_id VARCHAR(20) NOT NULL,
  order_id INT NOT NULL,
  order_no VARCHAR(40) NULL,
  kind VARCHAR(10) NOT NULL DEFAULT 'order',          -- order | return_adj
  gross DOUBLE NOT NULL DEFAULT 0,
  rate DOUBLE NOT NULL DEFAULT 0,                     -- commission % applied
  commission DOUBLE NOT NULL DEFAULT 0,
  gateway DOUBLE NOT NULL DEFAULT 0,
  tcs DOUBLE NOT NULL DEFAULT 0,
  net DOUBLE NOT NULL DEFAULT 0,
  status VARCHAR(10) NOT NULL DEFAULT 'accrued',      -- accrued | paid | reversed
  payout_id INT NULL,
  note VARCHAR(255) NULL,
  created_at DATETIME NULL,
  paid_at DATETIME NULL,
  KEY idx_cl_seller (seller_id, status),
  KEY idx_cl_order (order_id),
  KEY idx_cl_payout (payout_id)
);

/* ---- payout runs created by admin (settlement of accrued ledger rows) ---- */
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

/* ---- risk & fraud flags (auto rules + manual) ---- */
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

/* ---- platform announcements (broadcast to dealers / customers) ---- */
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
