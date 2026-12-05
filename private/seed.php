<?php
/* Fixit Drive — database seeder.
   Usage:
     CLI : php seed.php            (from the private/ directory)
     Web : /api/seed?token=<seed_token from config.php>   (one-time, then change the token)
   Loads schema (if tables missing), wipes CATALOG tables only (orders/users kept),
   imports seed.json and creates the admin account. */
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

$is_web = PHP_SAPI !== 'cli';
if ($is_web) {
    cors();
    if (!hash_equals((string)$GLOBALS['SH_CFG']['seed_token'], qp('token'))) fail('bad_seed_token', 403);
}

echo $is_web ? '<pre style="font:13px/1.5 monospace;background:#0A1220;color:#9fe3b0;padding:20px;border-radius:8px">' : '';
echo "Fixit Drive seeder\n==================\n";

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

$seedFile = __DIR__ . '/seed.json';
if (!is_file($seedFile)) { echo "ERROR: seed.json not found\n"; exit(1); }
$seed = json_decode(file_get_contents($seedFile), true);
if (!is_array($seed)) { echo "ERROR: seed.json is invalid\n"; exit(1); }

/* ---- wipe catalog tables (transaction) ---- */
$pdo->beginTransaction();
foreach (['fitment', 'offers', 'parts', 'car_models', 'car_brands', 'sellers', 'categories', 'coupons'] as $t) {
    $pdo->exec("DELETE FROM $t");
    if ($driver === 'mysql') { // reclaim ids
        try { $pdo->exec("ALTER TABLE $t AUTO_INCREMENT = 1"); } catch (Throwable $e) {}
    }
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

/* ---- admin user ---- */
$cfg = $GLOBALS['SH_CFG'];
$email = $cfg['admin_email']; $pass = $cfg['admin_seed_password'];
$chk = $pdo->prepare('SELECT id FROM users WHERE email = ?'); $chk->execute([$email]);
if (!$chk->fetch()) {
    $pdo->prepare('INSERT INTO users (name, email, password_hash, role) VALUES (?,?,?,?)')
        ->execute(['Store Admin', $email, password_hash($pass, PASSWORD_DEFAULT), 'admin']);
    echo "[8] admin created — email: $email  password: $pass  (CHANGE IT after first login)\n";
} else {
    $pdo->prepare("UPDATE users SET role = 'admin', is_active = 1 WHERE email = ?")->execute([$email]);
    echo "[8] admin already exists (role ensured): $email\n";
}

/* ---- v3: demo dealer login on seller s3 (dealer portal) ---- */
$dEmail = strtolower((string)($cfg['dealer_email'] ?? 'dealer@fixitdrive.local'));
$dPass  = (string)($cfg['dealer_seed_password'] ?? 'Dealer@12345');
if ($dEmail !== '' && $dPass !== '') {
    /* move the dealer login to whoever owns the email (keeps it unique), then attach to s3 */
    $chk = $pdo->prepare('SELECT id FROM sellers WHERE email = ? AND id <> ?'); $chk->execute([$dEmail, 's3']);
    $other = $chk->fetchColumn();
    if ($other) $pdo->prepare('UPDATE sellers SET email = NULL, password_hash = NULL WHERE id = ?')->execute([$other]);
    $pdo->prepare('UPDATE sellers SET email = ?, password_hash = ? WHERE id = ?')
        ->execute([$dEmail, password_hash($dPass, PASSWORD_DEFAULT), 's3']);
    $nm = $pdo->prepare('SELECT name FROM sellers WHERE id = ?'); $nm->execute(['s3']);
    echo '[9] dealer login on s3 (' . ($nm->fetchColumn() ?: 'n/a') . ") — email: $dEmail  password: $dPass  (CHANGE IT after first login)\n";
}

setting_set('seeded_at', now_utc());
$pdo->commit();
echo "\nDONE. " . ($is_web ? "DELETE or rename seed.json exposure risk is none; now CHANGE the seed_token in config.php." : "You can now reseed anytime; orders and users are never touched.") . "\n";
echo $is_web ? '</pre>' : "";
