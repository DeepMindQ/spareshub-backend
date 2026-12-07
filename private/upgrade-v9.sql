-- Fixit Drive — v9 upgrade: OEM VIN/chassis decoder patterns.
-- Run when upgrading from v8 (or import via phpMyAdmin; safe to re-run).
--   vin_patterns  -> maps a chassis WMI prefix (+ optional VDS model code)
--                     to a car_models row; read by /api/vin/decode (beta).
-- Seeded by private/seed.php from private/vin_db.php (idempotent upsert);
-- rows are never deleted, so admin-added patterns survive re-seeding.
CREATE TABLE IF NOT EXISTS vin_patterns (
  id INT AUTO_INCREMENT PRIMARY KEY,
  wmi VARCHAR(8) NOT NULL,               -- first 3 characters of the chassis number
  brand VARCHAR(120) NOT NULL,           -- car_brands.name
  model VARCHAR(120) NULL,               -- car_models.name (when the VDS code identifies it)
  code VARCHAR(24) NULL,                 -- model-code segment matched at chassis position 4-9
  year_from INT NULL,
  year_to INT NULL,
  fuel VARCHAR(20) NULL,
  src VARCHAR(255) NULL,                 -- provenance note for the pattern
  sort INT NOT NULL DEFAULT 0,
  KEY idx_vp_wmi (wmi, sort),
  KEY idx_vp_model (brand, model)
);
