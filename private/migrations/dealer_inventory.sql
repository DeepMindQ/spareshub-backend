-- Apply once when upgrading an existing database (new schemas include this column).
ALTER TABLE offers ADD COLUMN paused INTEGER NOT NULL DEFAULT 0;
CREATE TABLE IF NOT EXISTS inventory_activity (
 id VARCHAR(32) PRIMARY KEY, offer_id INTEGER NOT NULL, seller_id VARCHAR(20) NOT NULL,
 actor INTEGER NOT NULL, action VARCHAR(20) NOT NULL, amount DECIMAL(10,2) NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS catalogue_requests (
 id VARCHAR(32) PRIMARY KEY, seller_id VARCHAR(20) NOT NULL, kind VARCHAR(16) NOT NULL,
 offer_id INTEGER, part_name VARCHAR(150), oem VARCHAR(60), fitment VARCHAR(240),
 old_price DECIMAL(10,2), new_price DECIMAL(10,2), state VARCHAR(16) NOT NULL DEFAULT 'pending',
 reviewed_by INTEGER, linked_part VARCHAR(20), created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
