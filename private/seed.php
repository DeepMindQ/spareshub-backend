<?php
/* Fixit Drive — database seeder / upgrader.
   Usage:
     CLI : php seed.php              (upgrade — the SAFE default)
           php seed.php upgrade      (same as above)
           php seed.php demo         (reload the 127-part demo catalogue — WIPES catalog tables)
           php seed.php catalog      (refresh car DB + generate the 10,000+ part catalogue)
     Web : /api/seed?token=<seed_token>&mode=upgrade|demo|catalog   (default: upgrade)

   P1 (catalogue-preserving upgrades): `upgrade` ONLY ensures the schema
   (v2..v9 self-upgrade DDL, idempotent) plus the admin/dealer bootstrap
   accounts when missing. It NEVER deletes sellers, parts, offers, stock,
   coupons, orders, shipments or commission_ledger rows — running it twice
   must leave every dealer edit and balance untouched. `demo` (the old
   behaviour) and `catalog` are explicit, destructive-for-their-scope demo
   loaders and refuse to run once config.php has 'demo' => false. */
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

$is_web = PHP_SAPI !== 'cli';
$mode = 'upgrade';
if ($is_web) {
    cors();
    if (!hash_equals((string)$GLOBALS['SH_CFG']['seed_token'], qp('token'))) fail('bad_seed_token', 403);
    $m = strtolower(qp('mode', 'upgrade'));
    if (in_array($m, ['upgrade', 'demo', 'catalog'], true)) $mode = $m;
} else {
    foreach (array_slice($GLOBALS['argv'] ?? [], 1) as $arg) {
        $a = strtolower(ltrim($arg, '-'));
        if (in_array($a, ['demo', 'catalog', 'catalogue', 'upgrade'], true)) {
            $mode = $a === 'catalogue' ? 'catalog' : $a;
        }
    }
}

/* destructive demo loaders are refused on a live store */
if ($mode !== 'upgrade' && ($GLOBALS['SH_CFG']['demo'] ?? true) === false) {
    $msg = "REFUSED: '$mode' seeder is disabled (config.php 'demo' => false) — this store holds real data.\n";
    if ($is_web) fail('demo_disabled', 403);
    fwrite(STDERR, $msg);
    exit(1);
}

echo $is_web ? '<pre style="font:13px/1.5 monospace;background:#0A1220;color:#9fe3b0;padding:20px;border-radius:8px">' : '';
echo "Fixit Drive seeder (mode: $mode)\n================================\n";

$pdo = db();
$driver = $GLOBALS['SH_CFG']['db']['driver'] ?? 'mysql';
$schemaFile = __DIR__ . '/schema.' . ($driver === 'sqlite' ? 'sqlite' : 'mysql') . '.sql';
$sql = file_get_contents($schemaFile);
foreach (array_filter(array_map('trim', preg_split('/;\s*[\r\n]+/', $sql))) as $stmt) {
    if ($stmt !== '') $pdo->exec($stmt);
}
echo "[1] schema ensured ($driver)\n";

/* ---- self-upgrade: v2 columns/tables (safe to re-run; duplicates ignored) ---- */
$upgrades = [
    'ALTER TABLE users  ADD COLUMN is_blocked INTEGER NOT NULL DEFAULT 0',
    'ALTER TABLE orders ADD COLUMN courier TEXT',
    'ALTER TABLE orders ADD COLUMN tracking_no TEXT',
];
if ($driver === 'mysql') $upgrades = [
    'ALTER TABLE users  ADD COLUMN is_blocked TINYINT(1) NOT NULL DEFAULT 0',
    'ALTER TABLE orders ADD COLUMN courier VARCHAR(60) NULL',
    'ALTER TABLE orders ADD COLUMN tracking_no VARCHAR(60) NULL',
];
foreach ($upgrades as $u) { try { $pdo->exec($u); } catch (Throwable $e) { /* already there */ } }
echo "[1b] v2 columns ensured (users.is_blocked, orders.courier/tracking_no)\n";

/* ---- self-upgrade: v3 dealer login columns (sellers.email/password_hash) ---- */
$up3 = $driver === 'mysql' ? [
    'ALTER TABLE sellers ADD COLUMN email VARCHAR(190) NULL',
    'ALTER TABLE sellers ADD COLUMN password_hash VARCHAR(255) NULL',
] : [
    'ALTER TABLE sellers ADD COLUMN email TEXT',
    'ALTER TABLE sellers ADD COLUMN password_hash TEXT',
];
foreach ($up3 as $u) { try { $pdo->exec($u); } catch (Throwable $e) { /* already there */ } }
/* unique index on email (duplicates from older data would break it -> best effort) */
try {
    if ($driver === 'mysql') $pdo->exec('ALTER TABLE sellers ADD UNIQUE KEY idx_sellers_email (email)');
    else $pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS idx_sellers_email ON sellers(email)');
} catch (Throwable $e) { /* index already exists or dup emails present */ }
echo "[1c] v3 columns ensured (sellers.email/password_hash — dealer portal login)\n";

/* ---- self-upgrade: v4 dealer suite columns + tables (idempotent, best effort) ---- */
$up4_cols = $driver === 'mysql' ? [
    'ALTER TABLE sellers ADD COLUMN gstin VARCHAR(24) NULL',
    'ALTER TABLE sellers ADD COLUMN pan VARCHAR(16) NULL',
    'ALTER TABLE sellers ADD COLUMN phone VARCHAR(20) NULL',
    'ALTER TABLE sellers ADD COLUMN addr VARCHAR(255) NULL',
    'ALTER TABLE sellers ADD COLUMN bank_name VARCHAR(120) NULL',
    'ALTER TABLE sellers ADD COLUMN bank_acct VARCHAR(34) NULL',
    'ALTER TABLE sellers ADD COLUMN bank_ifsc VARCHAR(16) NULL',
    'ALTER TABLE sellers ADD COLUMN upi_id VARCHAR(80) NULL',
    'ALTER TABLE sellers ADD COLUMN vacation INT NOT NULL DEFAULT 0',
    'ALTER TABLE sellers ADD COLUMN shop_tag VARCHAR(160) NULL',
    'ALTER TABLE parts ADD COLUMN hsn VARCHAR(12) NULL',
    'ALTER TABLE offers ADD COLUMN views INT NOT NULL DEFAULT 0',
    'ALTER TABLE offers ADD COLUMN low_th INT NOT NULL DEFAULT 5',
] : [
    'ALTER TABLE sellers ADD COLUMN gstin TEXT',
    'ALTER TABLE sellers ADD COLUMN pan TEXT',
    'ALTER TABLE sellers ADD COLUMN phone TEXT',
    'ALTER TABLE sellers ADD COLUMN addr TEXT',
    'ALTER TABLE sellers ADD COLUMN bank_name TEXT',
    'ALTER TABLE sellers ADD COLUMN bank_acct TEXT',
    'ALTER TABLE sellers ADD COLUMN bank_ifsc TEXT',
    'ALTER TABLE sellers ADD COLUMN upi_id TEXT',
    'ALTER TABLE sellers ADD COLUMN vacation INTEGER NOT NULL DEFAULT 0',
    'ALTER TABLE sellers ADD COLUMN shop_tag TEXT',
    'ALTER TABLE parts ADD COLUMN hsn TEXT',
    'ALTER TABLE offers ADD COLUMN views INTEGER NOT NULL DEFAULT 0',
    'ALTER TABLE offers ADD COLUMN low_th INTEGER NOT NULL DEFAULT 5',
];
foreach ($up4_cols as $u) { try { $pdo->exec($u); } catch (Throwable $e) { /* already there */ } }

/* v4 tables (dual-driver DDL) */
$v4_tables = ['dealer_returns', 'part_reviews', 'part_qa', 'dealer_notes', 'dealer_notifications', 'seller_promos'];
$mysql_ddl = [
 'CREATE TABLE IF NOT EXISTS dealer_returns (
  id INT AUTO_INCREMENT PRIMARY KEY, order_id INT NOT NULL, order_no VARCHAR(40) NULL,
  seller_id VARCHAR(20) NOT NULL, user_id INT NULL, customer_name VARCHAR(150) NULL,
  part_id VARCHAR(30) NULL, part_name VARCHAR(200) NULL, cond VARCHAR(8) NULL, qty INT NOT NULL DEFAULT 1,
  amount DOUBLE NOT NULL DEFAULT 0, kind VARCHAR(8) NOT NULL DEFAULT \'return\',
  reason VARCHAR(255) NULL, comment TEXT NULL, status VARCHAR(12) NOT NULL DEFAULT \'requested\',
  refund DOUBLE NULL, created_at DATETIME NULL, resolved_at DATETIME NULL,
  KEY idx_dr_seller (seller_id, status), KEY idx_dr_order (order_id))',
 'CREATE TABLE IF NOT EXISTS part_reviews (
  id INT AUTO_INCREMENT PRIMARY KEY, part_id VARCHAR(30) NOT NULL, seller_id VARCHAR(20) NOT NULL,
  user_id INT NULL, author VARCHAR(150) NULL, order_no VARCHAR(40) NULL, rating INT NOT NULL DEFAULT 5,
  title VARCHAR(180) NULL, body TEXT NULL, reply TEXT NULL, reply_at DATETIME NULL,
  status VARCHAR(10) NOT NULL DEFAULT \'visible\', created_at DATETIME NULL,
  KEY idx_pr_part (part_id, status), KEY idx_pr_seller (seller_id, status))',
 'CREATE TABLE IF NOT EXISTS part_qa (
  id INT AUTO_INCREMENT PRIMARY KEY, part_id VARCHAR(30) NOT NULL, seller_id VARCHAR(20) NOT NULL,
  user_id INT NULL, author VARCHAR(150) NULL, question TEXT NOT NULL,
  answer TEXT NULL, answered_at DATETIME NULL, created_at DATETIME NULL,
  KEY idx_pq_part (part_id), KEY idx_pq_seller (seller_id, answered_at))',
 'CREATE TABLE IF NOT EXISTS dealer_notes (
  id INT AUTO_INCREMENT PRIMARY KEY, order_id INT NOT NULL, seller_id VARCHAR(20) NOT NULL,
  author_kind VARCHAR(8) NOT NULL DEFAULT \'dealer\', author VARCHAR(150) NULL, body TEXT NOT NULL,
  created_at DATETIME NULL, KEY idx_dn_order (order_id))',
 'CREATE TABLE IF NOT EXISTS dealer_notifications (
  id INT AUTO_INCREMENT PRIMARY KEY, seller_id VARCHAR(20) NOT NULL, kind VARCHAR(24) NOT NULL,
  title VARCHAR(180) NOT NULL, body VARCHAR(255) NULL, link VARCHAR(80) NULL,
  is_read INT NOT NULL DEFAULT 0, created_at DATETIME NULL, KEY idx_dn (seller_id, is_read, id))',
 'CREATE TABLE IF NOT EXISTS seller_promos (
  id INT AUTO_INCREMENT PRIMARY KEY, seller_id VARCHAR(20) NOT NULL, code VARCHAR(24) NOT NULL,
  kind VARCHAR(6) NOT NULL DEFAULT \'pct\', value DOUBLE NOT NULL, min_order DOUBLE NOT NULL DEFAULT 0,
  max_discount DOUBLE NULL, used_count INT NOT NULL DEFAULT 0, max_uses INT NULL,
  active INT NOT NULL DEFAULT 1, starts_on DATE NULL, ends_on DATE NULL, created_at DATETIME NULL,
  UNIQUE KEY idx_sp_code (seller_id, code))',
];
$sqlite_ddl = [
 'CREATE TABLE IF NOT EXISTS dealer_returns (
  id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INTEGER NOT NULL, order_no TEXT,
  seller_id TEXT NOT NULL, user_id INTEGER, customer_name TEXT,
  part_id TEXT, part_name TEXT, cond TEXT, qty INTEGER NOT NULL DEFAULT 1,
  amount REAL NOT NULL DEFAULT 0, kind TEXT NOT NULL DEFAULT \'return\',
  reason TEXT, comment TEXT, status TEXT NOT NULL DEFAULT \'requested\',
  refund REAL, created_at TEXT, resolved_at TEXT)',
 'CREATE INDEX IF NOT EXISTS idx_dr_seller ON dealer_returns(seller_id, status)',
 'CREATE TABLE IF NOT EXISTS part_reviews (
  id INTEGER PRIMARY KEY AUTOINCREMENT, part_id TEXT NOT NULL, seller_id TEXT NOT NULL,
  user_id INTEGER, author TEXT, order_no TEXT, rating INTEGER NOT NULL DEFAULT 5,
  title TEXT, body TEXT, reply TEXT, reply_at TEXT,
  status TEXT NOT NULL DEFAULT \'visible\', created_at TEXT)',
 'CREATE INDEX IF NOT EXISTS idx_pr_part ON part_reviews(part_id, status)',
 'CREATE INDEX IF NOT EXISTS idx_pr_seller ON part_reviews(seller_id, status)',
 'CREATE TABLE IF NOT EXISTS part_qa (
  id INTEGER PRIMARY KEY AUTOINCREMENT, part_id TEXT NOT NULL, seller_id TEXT NOT NULL,
  user_id INTEGER, author TEXT, question TEXT NOT NULL,
  answer TEXT, answered_at TEXT, created_at TEXT)',
 'CREATE INDEX IF NOT EXISTS idx_pq_part ON part_qa(part_id)',
 'CREATE INDEX IF NOT EXISTS idx_pq_seller ON part_qa(seller_id, answered_at)',
 'CREATE TABLE IF NOT EXISTS dealer_notes (
  id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INTEGER NOT NULL, seller_id TEXT NOT NULL,
  author_kind TEXT NOT NULL DEFAULT \'dealer\', author TEXT, body TEXT NOT NULL, created_at TEXT)',
 'CREATE INDEX IF NOT EXISTS idx_dn_order ON dealer_notes(order_id)',
 'CREATE TABLE IF NOT EXISTS dealer_notifications (
  id INTEGER PRIMARY KEY AUTOINCREMENT, seller_id TEXT NOT NULL, kind TEXT NOT NULL,
  title TEXT NOT NULL, body TEXT, link TEXT,
  is_read INTEGER NOT NULL DEFAULT 0, created_at TEXT)',
 'CREATE INDEX IF NOT EXISTS idx_dn ON dealer_notifications(seller_id, is_read, id)',
 'CREATE TABLE IF NOT EXISTS seller_promos (
  id INTEGER PRIMARY KEY AUTOINCREMENT, seller_id TEXT NOT NULL, code TEXT NOT NULL,
  kind TEXT NOT NULL DEFAULT \'pct\', value REAL NOT NULL, min_order REAL NOT NULL DEFAULT 0,
  max_discount REAL, used_count INTEGER NOT NULL DEFAULT 0, max_uses INTEGER,
  active INTEGER NOT NULL DEFAULT 1, starts_on TEXT, ends_on TEXT, created_at TEXT,
  UNIQUE (seller_id, code))',
];
foreach (($driver === 'mysql' ? $mysql_ddl : $sqlite_ddl) as $u) { try { $pdo->exec($u); } catch (Throwable $e) { /* already there */ } }
echo "[1d] v4 dealer suite ensured (business fields, returns, reviews, Q&A, notifications, promos)\n";

/* ---- self-upgrade: v5 admin ops console (idempotent, best effort) ---- */
$up5_cols = $driver === 'mysql' ? [
    'ALTER TABLE sellers ADD COLUMN kyc_status VARCHAR(12) NOT NULL DEFAULT \'pending\'',
    'ALTER TABLE sellers ADD COLUMN kyc_note VARCHAR(255) NULL',
    'ALTER TABLE sellers ADD COLUMN commission_pct DOUBLE NULL',
    'ALTER TABLE sellers ADD COLUMN suspended INT NOT NULL DEFAULT 0',
    'ALTER TABLE part_reviews ADD COLUMN flagged INT NOT NULL DEFAULT 0',
    'ALTER TABLE part_reviews ADD COLUMN flag_reason VARCHAR(255) NULL',
    'ALTER TABLE part_qa ADD COLUMN flagged INT NOT NULL DEFAULT 0',
    'ALTER TABLE part_qa ADD COLUMN flag_reason VARCHAR(255) NULL',
    'ALTER TABLE offers ADD COLUMN flagged INT NOT NULL DEFAULT 0',
    'ALTER TABLE offers ADD COLUMN flag_reason VARCHAR(255) NULL',
] : [
    'ALTER TABLE sellers ADD COLUMN kyc_status TEXT NOT NULL DEFAULT \'pending\'',
    'ALTER TABLE sellers ADD COLUMN kyc_note TEXT',
    'ALTER TABLE sellers ADD COLUMN commission_pct REAL',
    'ALTER TABLE sellers ADD COLUMN suspended INTEGER NOT NULL DEFAULT 0',
    'ALTER TABLE part_reviews ADD COLUMN flagged INTEGER NOT NULL DEFAULT 0',
    'ALTER TABLE part_reviews ADD COLUMN flag_reason TEXT',
    'ALTER TABLE part_qa ADD COLUMN flagged INTEGER NOT NULL DEFAULT 0',
    'ALTER TABLE part_qa ADD COLUMN flag_reason TEXT',
    'ALTER TABLE offers ADD COLUMN flagged INTEGER NOT NULL DEFAULT 0',
    'ALTER TABLE offers ADD COLUMN flag_reason TEXT',
];
foreach ($up5_cols as $u) { try { $pdo->exec($u); } catch (Throwable $e) { /* already there */ } }

/* v5 tables (dual-driver DDL) */
$v5_mysql = [
 'CREATE TABLE IF NOT EXISTS commission_ledger (
  id INT AUTO_INCREMENT PRIMARY KEY, seller_id VARCHAR(20) NOT NULL, order_id INT NOT NULL, order_no VARCHAR(40) NULL,
  kind VARCHAR(10) NOT NULL DEFAULT \'order\', gross DOUBLE NOT NULL DEFAULT 0, rate DOUBLE NOT NULL DEFAULT 0,
  commission DOUBLE NOT NULL DEFAULT 0, gateway DOUBLE NOT NULL DEFAULT 0, tcs DOUBLE NOT NULL DEFAULT 0,
  net DOUBLE NOT NULL DEFAULT 0, status VARCHAR(10) NOT NULL DEFAULT \'accrued\', payout_id INT NULL,
  note VARCHAR(255) NULL, created_at DATETIME NULL, paid_at DATETIME NULL,
  KEY idx_cl_seller (seller_id, status), KEY idx_cl_order (order_id), KEY idx_cl_payout (payout_id))',
 'CREATE TABLE IF NOT EXISTS payouts (
  id INT AUTO_INCREMENT PRIMARY KEY, payout_no VARCHAR(40) NOT NULL, seller_id VARCHAR(20) NOT NULL,
  items INT NOT NULL DEFAULT 0, gross DOUBLE NOT NULL DEFAULT 0, commission DOUBLE NOT NULL DEFAULT 0,
  gateway DOUBLE NOT NULL DEFAULT 0, tcs DOUBLE NOT NULL DEFAULT 0, net DOUBLE NOT NULL DEFAULT 0,
  utr VARCHAR(40) NULL, status VARCHAR(12) NOT NULL DEFAULT \'processing\', note VARCHAR(255) NULL,
  created_by VARCHAR(150) NULL, created_at DATETIME NULL, paid_at DATETIME NULL, KEY idx_po_seller (seller_id, status))',
 'CREATE TABLE IF NOT EXISTS risk_flags (
  id INT AUTO_INCREMENT PRIMARY KEY, kind VARCHAR(10) NOT NULL, entity_id VARCHAR(40) NOT NULL,
  seller_id VARCHAR(20) NULL, reason VARCHAR(255) NOT NULL, severity VARCHAR(8) NOT NULL DEFAULT \'medium\',
  status VARCHAR(10) NOT NULL DEFAULT \'open\', note VARCHAR(255) NULL, created_by VARCHAR(150) NULL,
  created_at DATETIME NULL, resolved_at DATETIME NULL, KEY idx_rf_status (status, severity), KEY idx_rf_entity (kind, entity_id))',
 'CREATE TABLE IF NOT EXISTS announcements (
  id INT AUTO_INCREMENT PRIMARY KEY, title VARCHAR(180) NOT NULL, body TEXT NOT NULL,
  audience VARCHAR(10) NOT NULL DEFAULT \'all\', active INT NOT NULL DEFAULT 1, created_by VARCHAR(150) NULL,
  created_at DATETIME NULL, expires_at DATETIME NULL, KEY idx_an_active (active, audience))',
];
$v5_sqlite = [
 'CREATE TABLE IF NOT EXISTS commission_ledger (
  id INTEGER PRIMARY KEY AUTOINCREMENT, seller_id TEXT NOT NULL, order_id INTEGER NOT NULL, order_no TEXT,
  kind TEXT NOT NULL DEFAULT \'order\', gross REAL NOT NULL DEFAULT 0, rate REAL NOT NULL DEFAULT 0,
  commission REAL NOT NULL DEFAULT 0, gateway REAL NOT NULL DEFAULT 0, tcs REAL NOT NULL DEFAULT 0,
  net REAL NOT NULL DEFAULT 0, status TEXT NOT NULL DEFAULT \'accrued\', payout_id INTEGER,
  note TEXT, created_at TEXT, paid_at TEXT)',
 'CREATE INDEX IF NOT EXISTS idx_cl_seller ON commission_ledger(seller_id, status)',
 'CREATE INDEX IF NOT EXISTS idx_cl_order ON commission_ledger(order_id)',
 'CREATE INDEX IF NOT EXISTS idx_cl_payout ON commission_ledger(payout_id)',
 'CREATE TABLE IF NOT EXISTS payouts (
  id INTEGER PRIMARY KEY AUTOINCREMENT, payout_no TEXT NOT NULL, seller_id TEXT NOT NULL,
  items INTEGER NOT NULL DEFAULT 0, gross REAL NOT NULL DEFAULT 0, commission REAL NOT NULL DEFAULT 0,
  gateway REAL NOT NULL DEFAULT 0, tcs REAL NOT NULL DEFAULT 0, net REAL NOT NULL DEFAULT 0,
  utr TEXT, status TEXT NOT NULL DEFAULT \'processing\', note TEXT, created_by TEXT, created_at TEXT, paid_at TEXT)',
 'CREATE INDEX IF NOT EXISTS idx_po_seller ON payouts(seller_id, status)',
 'CREATE TABLE IF NOT EXISTS risk_flags (
  id INTEGER PRIMARY KEY AUTOINCREMENT, kind TEXT NOT NULL, entity_id TEXT NOT NULL, seller_id TEXT,
  reason TEXT NOT NULL, severity TEXT NOT NULL DEFAULT \'medium\', status TEXT NOT NULL DEFAULT \'open\',
  note TEXT, created_by TEXT, created_at TEXT, resolved_at TEXT)',
 'CREATE INDEX IF NOT EXISTS idx_rf_status ON risk_flags(status, severity)',
 'CREATE INDEX IF NOT EXISTS idx_rf_entity ON risk_flags(kind, entity_id)',
 'CREATE TABLE IF NOT EXISTS announcements (
  id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT NOT NULL, body TEXT NOT NULL,
  audience TEXT NOT NULL DEFAULT \'all\', active INTEGER NOT NULL DEFAULT 1, created_by TEXT,
  created_at TEXT, expires_at TEXT)',
 'CREATE INDEX IF NOT EXISTS idx_an_active ON announcements(active, audience)',
];
foreach (($driver === 'mysql' ? $v5_mysql : $v5_sqlite) as $u) { try { $pdo->exec($u); } catch (Throwable $e) { /* already there */ } }
echo "[1e] v5 admin ops ensured (KYC/commission/suspension, moderation flags, ledger, payouts, risk, announcements)\n";

/* ---- self-upgrade: v6 staff & shipments & catalogue review (idempotent, best effort) ---- */
$up6_cols = $driver === 'mysql' ? [
    'ALTER TABLE users ADD COLUMN staff_role VARCHAR(16) NULL',
    'ALTER TABLE users ADD COLUMN last_login DATETIME NULL',
    'ALTER TABLE offers ADD COLUMN paused INT NOT NULL DEFAULT 0',
    'ALTER TABLE offers ADD COLUMN pause_reason VARCHAR(255) NULL',
] : [
    'ALTER TABLE users ADD COLUMN staff_role TEXT',
    'ALTER TABLE users ADD COLUMN last_login TEXT',
    'ALTER TABLE offers ADD COLUMN paused INTEGER NOT NULL DEFAULT 0',
    'ALTER TABLE offers ADD COLUMN pause_reason TEXT',
];
foreach ($up6_cols as $u) { try { $pdo->exec($u); } catch (Throwable $e) { /* already there */ } }

/* v6 tables (dual-driver DDL) */
$v6_mysql = [
 'CREATE TABLE IF NOT EXISTS order_shipments (
  id INT AUTO_INCREMENT PRIMARY KEY, order_id INT NOT NULL, seller_id VARCHAR(20) NOT NULL,
  seller_name VARCHAR(150) NULL, status VARCHAR(12) NOT NULL DEFAULT \'awaiting\',
  courier VARCHAR(60) NULL, tracking_no VARCHAR(60) NULL,
  dispatched_at DATETIME NULL, delivered_at DATETIME NULL,
  updated_by VARCHAR(150) NULL, note VARCHAR(255) NULL, created_at DATETIME NULL, updated_at DATETIME NULL,
  KEY idx_os_order (order_id), KEY idx_os_status (status), KEY idx_os_trk (tracking_no))',
 'CREATE TABLE IF NOT EXISTS catalogue_submissions (
  id INT AUTO_INCREMENT PRIMARY KEY, seller_id VARCHAR(20) NOT NULL, part_id VARCHAR(30) NULL,
  kind VARCHAR(8) NOT NULL DEFAULT \'new\', payload TEXT NOT NULL,
  status VARCHAR(10) NOT NULL DEFAULT \'pending\', reason VARCHAR(255) NULL, reviewer VARCHAR(150) NULL,
  created_at DATETIME NULL, decided_at DATETIME NULL,
  KEY idx_cs_status (status, id), KEY idx_cs_seller (seller_id, status))',
 'CREATE TABLE IF NOT EXISTS return_events (
  id INT AUTO_INCREMENT PRIMARY KEY, return_id INT NOT NULL,
  actor_kind VARCHAR(8) NOT NULL DEFAULT \'system\', actor VARCHAR(150) NULL,
  kind VARCHAR(8) NOT NULL DEFAULT \'status\', body TEXT NOT NULL, created_at DATETIME NULL,
  KEY idx_re_return (return_id, id))',
 'CREATE TABLE IF NOT EXISTS customer_vehicles (
  id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL,
  make VARCHAR(40) NOT NULL, model VARCHAR(60) NOT NULL, year INT NOT NULL,
  fuel VARCHAR(20) NULL, variant VARCHAR(60) NULL, vin VARCHAR(20) NULL, plate VARCHAR(20) NULL,
  created_at DATETIME NULL, KEY idx_cv_user (user_id))',
];
$v6_sqlite = [
 'CREATE TABLE IF NOT EXISTS order_shipments (
  id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INTEGER NOT NULL, seller_id TEXT NOT NULL,
  seller_name TEXT, status TEXT NOT NULL DEFAULT \'awaiting\',
  courier TEXT, tracking_no TEXT, dispatched_at TEXT, delivered_at TEXT,
  updated_by TEXT, note TEXT, created_at TEXT, updated_at TEXT)',
 'CREATE INDEX IF NOT EXISTS idx_os_order ON order_shipments(order_id)',
 'CREATE INDEX IF NOT EXISTS idx_os_status ON order_shipments(status)',
 'CREATE INDEX IF NOT EXISTS idx_os_trk ON order_shipments(tracking_no)',
 'CREATE TABLE IF NOT EXISTS catalogue_submissions (
  id INTEGER PRIMARY KEY AUTOINCREMENT, seller_id TEXT NOT NULL, part_id TEXT,
  kind TEXT NOT NULL DEFAULT \'new\', payload TEXT NOT NULL,
  status TEXT NOT NULL DEFAULT \'pending\', reason TEXT, reviewer TEXT,
  created_at TEXT, decided_at TEXT)',
 'CREATE INDEX IF NOT EXISTS idx_cs_status ON catalogue_submissions(status, id)',
 'CREATE INDEX IF NOT EXISTS idx_cs_seller ON catalogue_submissions(seller_id, status)',
 'CREATE TABLE IF NOT EXISTS return_events (
  id INTEGER PRIMARY KEY AUTOINCREMENT, return_id INTEGER NOT NULL,
  actor_kind TEXT NOT NULL DEFAULT \'system\', actor TEXT,
  kind TEXT NOT NULL DEFAULT \'status\', body TEXT NOT NULL, created_at TEXT)',
 'CREATE INDEX IF NOT EXISTS idx_re_return ON return_events(return_id, id)',
 'CREATE TABLE IF NOT EXISTS customer_vehicles (
  id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL,
  make TEXT NOT NULL, model TEXT NOT NULL, year INTEGER NOT NULL,
  fuel TEXT, variant TEXT, vin TEXT, plate TEXT, created_at TEXT)',
 'CREATE INDEX IF NOT EXISTS idx_cv_user ON customer_vehicles(user_id)',
];
foreach (($driver === 'mysql' ? $v6_mysql : $v6_sqlite) as $u) { try { $pdo->exec($u); } catch (Throwable $e) { /* already there */ } }
echo "[1f] v6 ensured (staff roles, per-dealer shipments, catalogue submissions, return events, customer vehicles)\n";

/* ---- self-upgrade: v7 production hardening (idempotent, best effort) ----
   refund_ref: finance payment reference on confirmed refunds (dealer can only request)
   order_shipments.return_id: links a returned parcel to its return case */
$up7_cols = $driver === 'mysql' ? [
    'ALTER TABLE dealer_returns ADD COLUMN refund_ref VARCHAR(80) NULL',
    'ALTER TABLE order_shipments ADD COLUMN return_id INT NULL',
    "ALTER TABLE dealer_returns MODIFY COLUMN status VARCHAR(16) NOT NULL DEFAULT 'requested'",
    "ALTER TABLE order_shipments MODIFY COLUMN status VARCHAR(16) NOT NULL DEFAULT 'awaiting'",
] : [
    'ALTER TABLE dealer_returns ADD COLUMN refund_ref TEXT',
    'ALTER TABLE order_shipments ADD COLUMN return_id INTEGER',
];
foreach ($up7_cols as $u) { try { $pdo->exec($u); } catch (Throwable $e) { /* already there */ } }
echo "[1g] v7 ensured (finance refund references, shipment-return links, partially_delivered order status)\n";

/* ---- self-upgrade: v8 ledger linkage (idempotent, best effort) ----
   return_id / src_ledger_id tie every reversal to the return case and the
   original earning row (a dealer who never earned gets no reversal; one
   clawback per return case — see admin.php commission_return_adjust) */
$up8_cols = $driver === 'mysql' ? [
    'ALTER TABLE commission_ledger ADD COLUMN return_id INT NULL',
    'ALTER TABLE commission_ledger ADD COLUMN src_ledger_id INT NULL',
] : [
    'ALTER TABLE commission_ledger ADD COLUMN return_id INTEGER',
    'ALTER TABLE commission_ledger ADD COLUMN src_ledger_id INTEGER',
];
foreach ($up8_cols as $u) { try { $pdo->exec($u); } catch (Throwable $e) { /* already there */ } }
if ($driver === 'mysql') { try { $pdo->exec('ALTER TABLE commission_ledger ADD INDEX idx_cl_return (return_id)'); } catch (Throwable $e) {} }
else { try { $pdo->exec('CREATE INDEX IF NOT EXISTS idx_cl_return ON commission_ledger(return_id)'); } catch (Throwable $e) {} }
echo "[1h] v8 ensured (ledger return_id + src_ledger_id — reversals tied to their origin)\n";

/* ---- self-upgrade: v9 OEM VIN/chassis decoder patterns (idempotent) ----
   vin_patterns maps a chassis WMI prefix (+ optional VDS model-code regex)
   to a car_models row; /api/vin/decode reads this table. Seeded from
   private/vin_db.php by the v9 block below — the table itself is additive. */
$v9_mysql = [
 'CREATE TABLE IF NOT EXISTS vin_patterns (
  id INT AUTO_INCREMENT PRIMARY KEY, wmi VARCHAR(8) NOT NULL,
  brand VARCHAR(120) NOT NULL, model VARCHAR(120) NULL,
  code VARCHAR(24) NULL, year_from INT NULL, year_to INT NULL, fuel VARCHAR(20) NULL,
  src VARCHAR(255) NULL, sort INT NOT NULL DEFAULT 0,
  KEY idx_vp_wmi (wmi, sort), KEY idx_vp_model (brand, model))',
];
$v9_sqlite = [
 'CREATE TABLE IF NOT EXISTS vin_patterns (
  id INTEGER PRIMARY KEY AUTOINCREMENT, wmi TEXT NOT NULL,
  brand TEXT NOT NULL, model TEXT,
  code TEXT, year_from INTEGER, year_to INTEGER, fuel TEXT,
  src TEXT, sort INTEGER NOT NULL DEFAULT 0)',
 'CREATE INDEX IF NOT EXISTS idx_vp_wmi ON vin_patterns(wmi, sort)',
 'CREATE INDEX IF NOT EXISTS idx_vp_model ON vin_patterns(brand, model)',
];
foreach (($driver === 'mysql' ? $v9_mysql : $v9_sqlite) as $u) { try { $pdo->exec($u); } catch (Throwable $e) { /* already there */ } }
echo "[1i] v9 ensured (vin_patterns — OEM chassis decoder table)\n";

/* ---- v9: refresh the VIN pattern seed (idempotent upsert, never deletes) ---- */
{
    $vinSeedFile = __DIR__ . '/vin_db.php';
    if (is_file($vinSeedFile)) {
        $vinSeed = require $vinSeedFile;
        $nPat = 0; $nNew = 0;
        $stV = $pdo->prepare('INSERT INTO vin_patterns (wmi, brand, model, code, year_from, year_to, fuel, src, sort) VALUES (?,?,?,?,?,?,?,?,?)');
        $stE = $pdo->prepare('SELECT id FROM vin_patterns WHERE wmi = ? AND brand = ? AND ((model IS NULL AND ? IS NULL) OR model = ?) AND ((code IS NULL AND ? IS NULL) OR code = ?)');
        foreach ($vinSeed['patterns'] as $i => $p) {
            $model = $p['model'] ?? null; $code = $p['code'] ?? null;
            $stE->execute([$p['wmi'], $p['brand'], $model, $model, $code, $code]);
            if ($stE->fetch()) { $nPat++; continue; }          /* already seeded — keep the row (and any admin edits) */
            $stV->execute([$p['wmi'], $p['brand'], $model, $code,
                           $p['year_from'] ?? null, $p['year_to'] ?? null, $p['fuel'] ?? null,
                           $p['src'] ?? null, $i]);
            $nNew++; $nPat++;
        }
        echo "[1j] v9 vin_patterns ensured: $nPat rows ($nNew newly seeded — duplicates never inserted)\n";
    }
}

/* =====================================================================
   Mode branches. Everything above is catalogue-preserving (P1).
   ===================================================================== */

/* ---- admin + dealer bootstrap accounts (every mode; never destructive) ---- */
function ensure_accounts(PDO $pdo, bool $forceDemoLogin): void {
    $cfg = $GLOBALS['SH_CFG'];
    $email = $cfg['admin_email']; $pass = $cfg['admin_seed_password'];
    $chk = $pdo->prepare('SELECT id FROM users WHERE email = ?'); $chk->execute([$email]);
    if (!$chk->fetch()) {
        $pdo->prepare('INSERT INTO users (name, email, password_hash, role) VALUES (?,?,?,?)')
            ->execute(['Store Admin', $email, password_hash($pass, PASSWORD_DEFAULT), 'admin']);
        echo "[A] admin created — email: $email  password: $pass  (CHANGE IT after first login)\n";
    } else {
        $pdo->prepare("UPDATE users SET role = 'admin', is_active = 1 WHERE email = ?")->execute([$email]);
        echo "[A] admin already exists (role ensured): $email\n";
    }

    /* demo dealer login on seller s3: in upgrade mode only attach when s3 has
       no login yet (an existing dealer password is NEVER reset by an upgrade) */
    $dEmail = strtolower((string)($cfg['dealer_email'] ?? 'dealer@fixitdrive.local'));
    $dPass  = (string)($cfg['dealer_seed_password'] ?? 'Dealer@12345');
    if ($dEmail !== '' && $dPass !== '') {
        if ($forceDemoLogin) {
            /* demo mode: keep the login unique on s3 (legacy behaviour) */
            $chk = $pdo->prepare('SELECT id FROM sellers WHERE email = ? AND id <> ?'); $chk->execute([$dEmail, 's3']);
            $other = $chk->fetchColumn();
            if ($other) $pdo->prepare('UPDATE sellers SET email = NULL, password_hash = NULL WHERE id = ?')->execute([$other]);
            $pdo->prepare('UPDATE sellers SET email = ?, password_hash = ? WHERE id = ?')
                ->execute([$dEmail, password_hash($dPass, PASSWORD_DEFAULT), 's3']);
            $nm = $pdo->prepare('SELECT name FROM sellers WHERE id = ?'); $nm->execute(['s3']);
            echo '[D] dealer login on s3 (' . ($nm->fetchColumn() ?: 'n/a') . ") — email: $dEmail  password: $dPass  (CHANGE IT after first login)\n";
        } else {
            $chk = $pdo->prepare("SELECT id FROM sellers WHERE id = 's3' AND (email IS NULL OR email = '' OR password_hash IS NULL OR password_hash = '')");
            $chk->execute();
            if ($chk->fetch()) {
                $pdo->prepare('UPDATE sellers SET email = COALESCE(NULLIF(email, \'\'), ?), password_hash = COALESCE(password_hash, ?) WHERE id = ?')
                    ->execute([$dEmail, password_hash($dPass, PASSWORD_DEFAULT), 's3']);
                echo "[D] dealer login bootstrapped on s3 — email: $dEmail  password: $dPass  (CHANGE IT after first login)\n";
            } else {
                echo "[D] dealer login on s3 already present (left untouched)\n";
            }
        }
    }
}

function catalog_stats(PDO $pdo): string {
    $n = fn(string $q) => (int)$pdo->query($q)->fetchColumn();
    return sprintf('sellers %d · parts %d · offers %d · fitment rows %d · coupons %d · car models %d · orders %d · ledger rows %d',
        $n('SELECT COUNT(*) FROM sellers'), $n('SELECT COUNT(*) FROM parts'), $n('SELECT COUNT(*) FROM offers'),
        $n('SELECT COUNT(*) FROM fitment'), $n('SELECT COUNT(*) FROM coupons'), $n('SELECT COUNT(*) FROM car_models'),
        $n('SELECT COUNT(*) FROM orders'), $n('SELECT COUNT(*) FROM commission_ledger'));
}

if ($mode === 'upgrade') {
    ensure_accounts($pdo, false);
    setting_set('upgraded_at', now_utc());
    if (setting('seeded_at') === null) setting_set('seeded_at', now_utc());
    echo "\nUPGRADE DONE — catalogue preserved (nothing was deleted).\n  now: " . catalog_stats($pdo) . "\n";
    echo $is_web ? '</pre>' : "";
    exit(0);
}

if ($mode === 'catalog') {
    /* refresh the Indian car DB + generate the large catalogue (P9 requirement).
       Touches only its own generated id range (P1001+) — dealer listings survive. */
    require __DIR__ . '/catalog_seed.php';
    catalog_seed_run($pdo, $driver);
    ensure_accounts($pdo, false);
    setting_set('catalog_seeded_at', now_utc());
    echo "\nCATALOG DONE — now: " . catalog_stats($pdo) . "\n";
    echo $is_web ? '</pre>' : "";
    exit(0);
}

/* ============================ mode: demo ============================ */

$seedFile = __DIR__ . '/seed.json';
if (!is_file($seedFile)) { echo "ERROR: seed.json not found\n"; exit(1); }
$seed = json_decode(file_get_contents($seedFile), true);
if (!is_array($seed)) { echo "ERROR: seed.json is invalid\n"; exit(1); }

/* ---- wipe catalog tables (transaction) ----
   MySQL note: DDL (ALTER TABLE) IMPLICITLY COMMITS, so the AUTO_INCREMENT
   resets must run AFTER commit() — running them inside would abort the
   transaction wrapper with "There is no active transaction" (found by the
   MySQL staging test, private/tests/staging_mysql_refund_payout.php). */
$resetAuto = [];
$pdo->beginTransaction();
foreach (['fitment', 'offers', 'parts', 'car_models', 'car_brands', 'sellers', 'categories', 'coupons'] as $t) {
    $pdo->exec("DELETE FROM $t");
    if ($driver === 'mysql') $resetAuto[] = $t;   // reclaim ids after commit
}
echo "[2] catalog tables cleared (users & orders kept)\n";

/* ---- categories ---- */
$st = $pdo->prepare('INSERT INTO categories (id, name_en, img, note, sort) VALUES (?,?,?,?,?)');
foreach ($seed['categories'] as $i => $c) $st->execute([$c['id'], $c['name_en'], $c['img'], $c['note'], $i]);
echo "[3] categories: " . count($seed['categories']) . "\n";

/* ---- sellers ---- */
$st = $pdo->prepare('INSERT INTO sellers (id, name, type, city, rating, orders_count, ret, verified, since_year, resp, plan, spec) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
foreach ($seed['sellers'] as $s) $st->execute([$s['id'], $s['name'], $s['type'], $s['city'], $s['rating'], $s['orders'], $s['ret'], (int)$s['verified'], $s['since'], $s['resp'], $s['plan'], $s['spec']]);
echo "[4] sellers: " . count($seed['sellers']) . "\n";

/* ---- car brands + models ---- */
$stB = $pdo->prepare('INSERT INTO car_brands (name) VALUES (?)');
foreach ($seed['car_brands'] as $b) $stB->execute([$b]);
$stM = $pdo->prepare('INSERT INTO car_models (brand, name, year_from, year_to, fuels, variants) VALUES (?,?,?,?,?,?)');
foreach ($seed['car_models'] as $m) $stM->execute([$m['brand'], $m['name'], $m['year_from'], $m['year_to'], json_encode($m['fuels']), json_encode($m['variants'])]);
echo "[5] car brands: " . count($seed['car_brands']) . ", models: " . count($seed['car_models']) . "\n";

/* ---- parts + offers + fitment ---- */
$stP = $pdo->prepare('INSERT INTO parts (id, name, brand, oem, oes, cat, price, mrp, rating, rc, conds, warranty, origin, weight, descr, img, deal, sponsored, bulky, hazmat) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
$stO = $pdo->prepare('INSERT INTO offers (part_id, seller_id, cond, price, stock, eta, wty, preorder) VALUES (?,?,?,?,?,?,?,?)');
$seenOffer = []; // dedupe (part, seller, cond) — data.js contains a few duplicates
$stF = $pdo->prepare('INSERT OR IGNORE INTO fitment (part_id, brand, model) VALUES (?,?,?)');
if ($driver === 'mysql') $stF = $pdo->prepare('INSERT IGNORE INTO fitment (part_id, brand, model) VALUES (?,?,?)');
$nOffers = 0; $nFits = 0; $universal = 0;
foreach ($seed['parts'] as $p) {
    $minPrice = $p['price'];
    foreach ($p['offers'] as $o) if ($o['price'] < $minPrice) $minPrice = $o['price'];
    $stP->execute([$p['id'], $p['name'], $p['brand'], $p['oem'], json_encode($p['oes']), $p['cat'],
                   $minPrice, $p['mrp'], $p['rating'], $p['rc'], json_encode($p['conds']),
                   $p['warranty'], $p['origin'], $p['weight'], $p['desc'], $p['img'],
                   $p['deal'], (int)$p['sponsored'], (int)$p['bulky'], (int)$p['hazmat']]);
    foreach ($p['offers'] as $o) {
        $key = $p['id'] . '|' . $o['seller'] . '|' . $o['cond'];
        if (isset($seenOffer[$key])) continue;
        $seenOffer[$key] = true;
        $stO->execute([$p['id'], $o['seller'], $o['cond'], $o['price'], $o['stock'], $o['eta'], $o['wty'], (int)$o['preorder']]); $nOffers++;
    }
    if (in_array('*', $p['fits'], true)) { $universal++; continue; }
    foreach ($p['fits'] as $f) {
        $bits = explode('|', $f);
        if (count($bits) === 2) { $stF->execute([$p['id'], $bits[0], $bits[1]]); $nFits++; }
    }
}
echo "[6] parts: " . count($seed['parts']) . " (universal-fit: $universal), offers: $nOffers, fitment rows: $nFits\n";

/* ---- coupons ---- */
$st = $pdo->prepare('INSERT INTO coupons (code, pct, flat, free_ship, cap, min_order, label_en, label_hi, label_mr, is_active) VALUES (?,?,?,?,?,?,?,?,?,1)');
foreach ($seed['coupons'] as $c) $st->execute([$c['code'], $c['pct'], $c['flat'], (int)$c['ship'], $c['cap'], $c['min'], $c['label_en'], $c['label_hi'], $c['label_mr']]);
echo "[7] coupons: " . count($seed['coupons']) . "\n";

/* ---- admin + demo dealer login (demo mode: legacy reset behaviour) ---- */
ensure_accounts($pdo, true);

setting_set('seeded_at', now_utc());
$pdo->commit();
/* MySQL: id counters are reclaimed only now — DDL after the transaction */
foreach ($resetAuto as $t) {
    try { $pdo->exec("ALTER TABLE `$t` AUTO_INCREMENT = 1"); } catch (Throwable $e) { /* already at 1 */ }
}
echo "\nDEMO SEED DONE. " . ($is_web ? "Now CHANGE the seed_token in config.php." : "Orders and users were never touched; re-run with 'demo' to reload the catalogue.") . "\n";
echo $is_web ? '</pre>' : "";
