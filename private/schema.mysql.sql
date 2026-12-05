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
  spec VARCHAR(255)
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
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_parts_cat (cat),
  INDEX idx_parts_brand (brand)
);

CREATE TABLE IF NOT EXISTS offers (
  paused INTEGER NOT NULL DEFAULT 0,
  id INT AUTO_INCREMENT PRIMARY KEY,
  part_id VARCHAR(20) NOT NULL,
  seller_id VARCHAR(20) NOT NULL,
  cond VARCHAR(10) NOT NULL,
  price DECIMAL(10,2) NOT NULL,
  stock INT NOT NULL DEFAULT 0,
  eta INT DEFAULT 3,
  wty VARCHAR(120),
  preorder TINYINT(1) NOT NULL DEFAULT 0,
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
  payment_method VARCHAR(20) NOT NULL DEFAULT 'razorpay',
  payment_status VARCHAR(20) NOT NULL DEFAULT 'pending',
  razorpay_order_id VARCHAR(60),
  razorpay_payment_id VARCHAR(60),
  order_status VARCHAR(20) NOT NULL DEFAULT 'placed',
  wa_optin TINYINT(1) NOT NULL DEFAULT 1,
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
