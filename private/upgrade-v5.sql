CREATE TABLE IF NOT EXISTS order_shipments (
  order_id INT NOT NULL,
  seller_id VARCHAR(20) NOT NULL,
  courier VARCHAR(60) NOT NULL,
  tracking_no VARCHAR(60) NOT NULL,
  shipped_at DATETIME NOT NULL,
  PRIMARY KEY (order_id, seller_id),
  FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
);
