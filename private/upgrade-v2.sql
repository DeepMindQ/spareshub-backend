-- Fixit Drive — v2 upgrade for EXISTING installs (run in phpMyAdmin if you
-- prefer manual migration; seed.php also applies these automatically).
-- Safe to run once. Do NOT run twice (ALTERs will error on duplicate columns).
ALTER TABLE users    ADD COLUMN is_blocked TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE orders   ADD COLUMN courier    VARCHAR(60) NULL;
ALTER TABLE orders   ADD COLUMN tracking_no VARCHAR(60) NULL;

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
