<?php
/* Fixit Drive — DEMO transaction seeder (admin-console demo data).
   Creates ~15 demo customers and ~42 realistic orders spread over the last
   45 days: mixed statuses, COD/online payments, coupons, tracking numbers,
   backdated order events, stock deductions.

   Usage:
     CLI : php seed_demo.php
     Web : /api/seed_demo?token=<seed_token from config.php>

   WIPES all orders + demo customers first (catalog is untouched). Safe to
   re-run any time to refresh the demo. NOT for stores with real orders. */
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

$is_web = PHP_SAPI !== 'cli';
if ($is_web) {
    cors();
    if (!hash_equals((string)$GLOBALS['SH_CFG']['seed_token'], qp('token'))) fail('bad_seed_token', 403);
}
/* v8 launch guard: demo seeding is refused outright once the store is live
   (config.php: 'demo' => false). Wipes every order — never run in production. */
if (($GLOBALS['SH_CFG']['demo'] ?? true) === false) {
    fwrite(STDERR, "REFUSED: demo seeder is disabled (config.php 'demo' => false) — this store holds real orders.\n");
    if ($is_web) fail('demo_disabled', 403);
    exit(1);
}

$pdo = db();
$driver = $GLOBALS['SH_CFG']['db']['driver'] ?? 'mysql';
$prefix = $GLOBALS['SH_CFG']['order_prefix'] ?? 'FDX';
$store  = $GLOBALS['SH_CFG']['store'];

echo $is_web ? '<pre style="font:13px/1.5 monospace;background:#0A1220;color:#9fe3b0;padding:20px;border-radius:8px">' : '';
echo "Fixit Drive DEMO seeder\n=======================\n";

/* ---- wipe commerce tables + previous demo customers ---- */
$resetAuto = [];   /* MySQL: ALTER TABLE implicitly commits — deferred past the last commit */
$pdo->beginTransaction();
foreach (['order_events', 'order_items', 'orders'] as $t) {
    $pdo->exec("DELETE FROM $t");
    if ($driver === 'mysql') $resetAuto[] = $t;   /* DDL runs after commit (MySQL implicit-commit rule) */
}
$pdo->prepare("DELETE FROM users WHERE email LIKE '%@fixitdemo.local'")->execute();
foreach (['order_shipments', 'catalogue_submissions', 'return_events', 'customer_vehicles', 'addresses'] as $t) {
    try { $pdo->exec("DELETE FROM $t"); } catch (Throwable $e) { /* pre-v6 database */ }
}
try { $pdo->exec("DELETE FROM users WHERE email IN ('catalogue@fixitdrive.local','dispatch@fixitdrive.local','support@fixitdrive.local','finance@fixitdrive.local')"); } catch (Throwable $e) {}
echo "[1] orders/events cleared, old demo customers removed\n";

/* ---- reset stocks + coupon usage to seed.json baselines ---- */
$seedFile = __DIR__ . '/seed.json';
$seed = is_file($seedFile) ? json_decode((string)file_get_contents($seedFile), true) : null;
if (is_array($seed)) {
    $stR = $pdo->prepare('UPDATE offers SET stock = ? WHERE part_id = ? AND seller_id = ? AND cond = ?');
    foreach ($seed['parts'] as $p) foreach ($p['offers'] as $o)
        $stR->execute([(int)$o['stock'], $p['id'], $o['seller'], $o['cond']]);
    $pdo->exec('UPDATE coupons SET used_count = 0');
    echo "[2] offer stocks + coupon counters reset to baseline\n";
} else echo "[2] seed.json missing — stocks left as-is\n";

/* ---- demo customers ---- */
$names = [
    ['Aarav Sharma', 'aarav.sharma'], ['Priya Patil', 'priya.patil'], ['Rohan Deshmukh', 'rohan.d'],
    ['Sneha Kulkarni', 'sneha.k'], ['Vikram Joshi', 'vikram.joshi'], ['Ananya Iyer', 'ananya.iyer'],
    ['Kartik Nair', 'kartik.nair'], ['Meera Sawant', 'meera.sawant'], ['Aditya Rao', 'aditya.rao'],
    ['Pooja Gawali', 'pooja.g'], ['Rahul Verma', 'rahul.verma'], ['Tanvi Kamble', 'tanvi.k'],
    ['Sameer Shaikh', 'sameer.s'], ['Ishita Banerjee', 'ishita.b'], ['Omkar Jadhav', 'omkar.j'],
];
$stU = $pdo->prepare('INSERT INTO users (name, email, phone, password_hash, role, is_active, is_blocked, created_at) VALUES (?,?,?,?,?,?,?,?)');
$customers = [];
foreach ($names as $i => [$nm, $slug]) {
    $phone = '9' . str_pad((string)(700000000 + $i * 37174913 % 299999999), 9, '0');
    $joined = gmdate('Y-m-d H:i:s', time() - (60 - $i * 3) * 86400 - rand(0, 86400));
    $stU->execute([$nm, $slug . '@fixitdemo.local', $phone,
                   password_hash('demo@1234', PASSWORD_DEFAULT), 'customer', 1, 0, $joined]);
    $customers[] = ['id' => (int)$pdo->lastInsertId(), 'name' => $nm, 'phone' => $phone, 'email' => $slug . '@fixitdemo.local'];
}
echo "[3] demo customers: " . count($customers) . "\n";

/* ---- pick sellable offers ---- */
$offers = $pdo->query('SELECT o.part_id, o.seller_id, o.cond, o.price, o.stock, p.name, p.mrp, p.bulky, p.hazmat, p.cat
                       FROM offers o JOIN parts p ON p.id = o.part_id
                       WHERE p.is_active = 1 AND o.stock > 0')->fetchAll();
if (!$offers) { echo "ERROR: no active offers — run seed.php first\n"; exit(1); }

$coupons = $pdo->query('SELECT code, pct, flat, free_ship, cap, min_order FROM coupons WHERE is_active = 1')->fetchAll();
$cities = [
    ['Mumbai', '400001', 'MH'], ['Pune', '411001', 'MH'], ['Nashik', '422001', 'MH'],
    ['Nagpur', '440001', 'MH'], ['Delhi', '110001', 'DL'], ['Bengaluru', '560001', 'KA'],
    ['Hyderabad', '500001', 'TG'], ['Chennai', '600001', 'TN'], ['Ahmedabad', '380001', 'GJ'],
    ['Jaipur', '302001', 'RJ'], ['Kolhapur', '416001', 'MH'], ['Aurangabad', '431001', 'MH'],
];
$vehicles = ['Maruti Swift 2019 Petrol', 'Hyundai i20 2020 Diesel', 'Honda City 2018 Petrol',
             'Royal Enfield Classic 350', 'Toyota Innova 2017 Diesel', 'Tata Nexon 2021 Petrol',
             'Bajaj Pulsar 150', 'Mahindra XUV300 2019', 'Maruti Baleno 2020 Petrol', 'Kia Seltos 2021 Diesel'];
$couriers = ['Delhivery', 'BlueDart', 'DTDC', 'Ekart', 'XpressBees'];

/* status mix: delivered 18, shipped 6, packed 3, confirmed 5, placed 7, cancelled 3 */
$plan = array_merge(
    array_fill(0, 18, 'delivered'), array_fill(0, 6, 'shipped'), array_fill(0, 3, 'packed'),
    array_fill(0, 5, 'confirmed'), array_fill(0, 7, 'placed'), array_fill(0, 3, 'cancelled'));
shuffle($plan);

$stO = $pdo->prepare('INSERT INTO orders (order_no, user_id, customer_name, phone, email, addr, vehicle,
                       subtotal, discount, fee, remote_fee, total, coupon_code, payment_method, payment_status,
                       order_status, courier, tracking_no, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
$stI = $pdo->prepare('INSERT INTO order_items (order_id, part_id, part_name, oem, seller_id, seller_name, cond, price, qty) VALUES (?,?,?,?,?,?,?,?,?)');
$stE = $pdo->prepare('INSERT INTO order_events (order_id, status, note, created_at) VALUES (?,?,?,?)');
/* NB: CASE, not MAX(0, …) — MySQL's MAX() is aggregate-only (scalar max is
   GREATEST, which SQLite lacks); CASE is portable across both drivers */
$stD = $pdo->prepare('UPDATE offers SET stock = CASE WHEN stock - ? < 0 THEN 0 ELSE stock - ? END WHERE part_id = ? AND seller_id = ? AND cond = ?');
$stC = $pdo->prepare('UPDATE coupons SET used_count = used_count + 1 WHERE code = ?');

$nOrders = 0; $revPaid = 0.0; $revCod = 0.0;
foreach ($plan as $idx => $status) {
    $cust = $customers[array_rand($customers)];
    $city = $cities[array_rand($cities)];
    $when = time() - rand(0, 45) * 86400 - rand(0, 10) * 3600 - rand(0, 3600);
    if ($status === 'placed') $when = time() - rand(0, 4) * 86400;           /* recent */
    if ($status === 'delivered') $when = time() - rand(5, 45) * 86400;       /* old enough */
    $created = gmdate('Y-m-d H:i:s', $when);
    [$cityName, $pin, $state] = $city;

    /* 1-3 distinct line items */
    $lines = []; $picked = [];
    foreach (array_rand($offers, min(count($offers), rand(1, 3))) !== false ? (array)array_rand($offers, min(count($offers), rand(1, 3))) : [] as $k) {
        $of = $offers[$k];
        $key = $of['part_id'] . '|' . $of['seller_id'] . '|' . $of['cond'];
        if (isset($picked[$key])) continue;
        $picked[$key] = true;
        $lines[] = ['of' => $of, 'qty' => rand(1, 2)];
    }
    if (!$lines) continue;

    $sub = 0.0; $mrp = 0.0; $bulky = false; $hazmat = false;
    foreach ($lines as $l) {
        $sub += (float)$l['of']['price'] * $l['qty'];
        $mrp += (float)$l['of']['mrp'] * $l['qty'];
        if ((int)$l['of']['bulky']) $bulky = true;
        if ((int)$l['of']['hazmat']) $hazmat = true;
    }

    /* coupon on ~30% of orders */
    $coupon = null; $disc = 0.0; $freeShip = false;
    if ($coupons && rand(1, 100) <= 30 && $sub >= 500) {
        $c = $coupons[array_rand($coupons)];
        if ($sub >= (float)$c['min_order']) {
            $coupon = $c['code'];
            if ($c['pct'] !== null && (float)$c['pct'] > 0)
                $disc = min(round($sub * (float)$c['pct'] / 100), $c['cap'] !== null ? (float)$c['cap'] : 1e9);
            elseif ($c['flat'] !== null && (float)$c['flat'] > 0) $disc = min((float)$c['flat'], $sub);
            elseif ((int)$c['free_ship']) $freeShip = true;
        }
    }

    $fee = 0.0; $remoteFee = 0.0;
    if ($bulky) $fee += (float)$store['bulky_fee'];
    elseif ($sub < (float)$store['shipping_free_above']) $fee += (float)$store['shipping_flat'];
    if ($freeShip) $fee = 0.0;
    if (!preg_match('/^(11|40|41|60|56)/', $pin)) $remoteFee = (float)$store['remote_fee'];
    $total = max(0.0, $sub - $disc + $fee + $remoteFee);

    /* payment */
    $online = rand(1, 100) <= 40;
    $payMethod = $online ? 'razorpay' : 'cod';
    $payStatus = $online ? 'paid' : ($status === 'delivered' ? 'paid' : ($status === 'cancelled' ? 'refunded' : 'pending'));
    if ($status === 'cancelled' && $online) $payStatus = 'refunded';
    if ($status === 'cancelled' && !$online) $payStatus = 'refunded';
    if ($status === 'cancelled') { $payMethod = $online ? 'razorpay' : 'cod'; }

    $orderNo = strtoupper($prefix . '-' . date('ymd', $when) . '-' . rand_token(4));
    $addr = ['name' => $cust['name'], 'phone' => $cust['phone'], 'pin' => $pin,
             'addr' => ['Flat 12, Shreeji Residency, MG Road', 'House 7, Shivaji Nagar', 'Plot 34, Sai Colony, Andheri West', '21/A, Kothrud Main Road'][rand(0, 3)],
             'city' => $cityName, 'state' => $state, 'landmark' => 'Near ' . ['Bus Depot', 'Metro Station', 'City Mall', 'DMart'][rand(0, 3)]];

    $courier = ''; $tracking = '';
    if ($status === 'shipped' || $status === 'delivered') {
        $courier = $couriers[array_rand($couriers)];
        $tracking = $courier === 'Delhivery' ? 'DL' : substr($courier, 0, 2);
        $tracking = strtoupper($tracking) . rand(10000000, 99999999);
    }

    $stO->execute([$orderNo, $cust['id'], $cust['name'], $cust['phone'], $cust['email'],
                   json_encode($addr, JSON_UNESCAPED_UNICODE), $vehicles[array_rand($vehicles)],
                   $sub, $disc, $fee, $remoteFee, $total, $coupon, $payMethod, $payStatus,
                   $status, $courier, $tracking, $created, gmdate('Y-m-d H:i:s', $when + 3600)]);
    $oid = (int)$pdo->lastInsertId();

    foreach ($lines as $l) {
        $of = $l['of'];
        $sNm = $pdo->prepare('SELECT name FROM sellers WHERE id = ?'); $sNm->execute([$of['seller_id']]);
        $s = $sNm->fetch();
        $stI->execute([$oid, $of['part_id'], $of['name'], '', $of['seller_id'], $s ? $s['name'] : '', $of['cond'], (float)$of['price'], $l['qty']]);
        if ($status !== 'cancelled') $stD->execute([$l['qty'], $l['qty'], $of['part_id'], $of['seller_id'], $of['cond']]);
    }

    /* backdated event chain */
    $chain = [
        'placed'    => [$created, 'Order placed' . ($payMethod === 'razorpay' ? ' — paid online' : ' (cash on delivery)')],
        'confirmed' => [gmdate('Y-m-d H:i:s', $when + 7200), 'Confirmed by store'],
        'packed'    => [gmdate('Y-m-d H:i:s', $when + 21600), 'Packed at warehouse'],
        'shipped'   => [gmdate('Y-m-d H:i:s', $when + 90000), "Shipped via $courier — $tracking"],
        'delivered' => [gmdate('Y-m-d H:i:s', $when + 259200), 'Delivered' . ($payMethod === 'cod' ? ' — COD collected' : '')],
    ];
    $stE->execute([$oid, 'placed', $chain['placed'][1], $chain['placed'][0]]);
    if ($status === 'cancelled') {
        $stE->execute([$oid, 'cancelled', ['Customer changed mind', 'Part unavailable at seller', 'Address not serviceable'][rand(0, 2)],
                       gmdate('Y-m-d H:i:s', $when + 10800)]);
    } else {
        $order = ['placed', 'confirmed', 'packed', 'shipped', 'delivered'];
        foreach ($order as $step) {
            if ($step === 'placed') continue;
            if (array_search($step, $order) > array_search($status, $order)) break;
            $stE->execute([$oid, $step, $chain[$step][1], $chain[$step][0]]);
        }
    }
    if ($coupon) $stC->execute([$coupon]);

    if ($payStatus === 'paid') $revPaid += $total;
    elseif ($status !== 'cancelled') $revCod += $total;
    $nOrders++;
}
$pdo->commit();
echo "[4] demo orders: $nOrders  (paid ₹" . number_format($revPaid) . " / COD pending ₹" . number_format($revCod) . ")\n";
/* ================= v4: dealer-suite demo data ================= */
$pdo->beginTransaction();
foreach (['dealer_returns', 'part_reviews', 'part_qa', 'dealer_notes', 'dealer_notifications', 'seller_promos'] as $t) {
    $pdo->exec("DELETE FROM $t");
    if ($driver === 'mysql') $resetAuto[] = $t;   /* DDL runs after commit (MySQL implicit-commit rule) */
}
echo "[5] v4 tables cleared\n";

/* ---- seller business / GST / bank / shop ---- */
$biz = [
  's1' => ['07AAECA1234F1Z5', 'AAECA1234F', '9810011122', 'Shop 12, Karol Bagh Auto Market, New Delhi 110005', 'HDFC Bank', '50100234567890', 'HDFC0000123', 'autocare@ybl', 'Genuine spares since 1998'],
  's2' => ['27AABCU9603R1ZJ', 'AABCU9603R', '9820022233', 'Plot 4, Dalal Estate, Dadar West, Mumbai 400028', 'ICICI Bank', '002401234567', 'ICIC0000024', 'mmspares@okaxis', 'Mumbai\'s trusted parts house'],
  's3' => ['27AAKCS4821M1ZX', 'AAKCS4821M', '9822033344', 'Survey 21, Bhosari MIDC, Pune 411026', 'State Bank of India', '38129401562371', 'SBIN0004211', 'punegenuine@ybl', 'OEM & OES parts specialist — 4.9 rated'],
  's4' => ['33AAGCS7788K1Z2', 'AAGCS7788K', '9840044455', '18, GP Road Auto Bazaar, Chennai 600002', 'Axis Bank', '918020045612378', 'UTIB0000123', 'chennaiauto@ybl', 'South India parts hub'],
  's5' => ['29AACCF1122P1Z8', 'AACCF1122P', '9880055566', '46, JC Road Auto Lane, Bengaluru 560002', 'Kotak Mahindra Bank', '77124567891234', 'KKBK0000456', 'bengalurucar@ybl', 'Car care experts'],
];
$stB = $pdo->prepare('UPDATE sellers SET gstin = ?, pan = ?, phone = ?, addr = ?, bank_name = ?, bank_acct = ?, bank_ifsc = ?, upi_id = ?, shop_tag = ? WHERE id = ?');
foreach ($biz as $sid => $b) $stB->execute([$b[0], $b[1], $b[2], $b[3], $b[4], $b[5], $b[6], $b[7], $b[8], $sid]);
/* everyone else: minimal profile — every seller gets a GSTIN so a tax invoice
   can be raised for ANY dealer shipment (v7: per-dealer invoices) */
$pdo->exec("UPDATE sellers SET phone = '9800000000', addr = COALESCE(addr, city) WHERE gstin IS NULL");
$i = 0;
foreach ($pdo->query("SELECT id, city FROM sellers WHERE gstin IS NULL ORDER BY id")->fetchAll() as $row) {
    $gstin = '27AAZCS' . str_pad((string)(7700 + $i), 4, '0', STR_PAD_LEFT) . '1Z' . chr(ord('A') + ($i % 26));
    $pdo->prepare('UPDATE sellers SET gstin = ? WHERE id = ?')->execute([$gstin, $row['id']]);
    $i++;
}
/* vacation demo: one small seller pauses shop */
$pdo->exec('UPDATE sellers SET vacation = 0');
$pdo->exec("UPDATE sellers SET vacation = 1, shop_tag = shop_tag WHERE id = 's7'");
$stB2 = $pdo->prepare("UPDATE sellers SET shop_tag = 'Vacation until 20 Dec — orders resume after' WHERE id = 's7'");
$stB2->execute();
echo "[6] seller business/GST/bank + vacation (s7) set\n";

/* ---- HSN codes by category (GST invoices) ---- */
$hsnMap = [
  'batteries' => '8507', 'tyres' => '4011', 'wheels' => '8708', 'rims' => '8708',
  'oils' => '2710', 'lubricants' => '2710', 'lights' => '8512', 'lamps' => '8512',
  'headlights' => '8512', 'mirrors' => '7007', 'glass' => '7007', 'wipers' => '8512',
  'audio' => '8518', 'speakers' => '8518', 'seats' => '9401', 'covers' => '8708',
  'brakes' => '8708', 'brake' => '8708', 'filters' => '8421', 'filter' => '8421',
  'clutch' => '8708', 'suspension' => '8708', 'shocks' => '8708', 'engine' => '8409',
  'belt' => '8708', 'spark' => '8511', 'plugs' => '8511', 'horns' => '8512',
];
$pdo->exec("UPDATE parts SET hsn = '8708'");
$stH = $pdo->prepare('UPDATE parts SET hsn = ? WHERE LOWER(cat) LIKE ? OR LOWER(name) LIKE ?');
foreach ($hsnMap as $k => $h) $stH->execute([$h, "%$k%", "%$k%"]);
$nSpec = 0; foreach ($pdo->query("SELECT COUNT(*) c FROM parts WHERE hsn <> '8708'") as $rr) $nSpec = (int)$rr['c'];
echo "[7] part HSN codes set ($nSpec specialised)\n";

/* ---- listing views + low-stock thresholds ---- */
$allOffers = $pdo->query('SELECT id FROM offers')->fetchAll();
$stV = $pdo->prepare('UPDATE offers SET views = ?, low_th = ? WHERE id = ?');
foreach ($allOffers as $o) {
    $pop = rand(1, 100);
    $views = $pop > 90 ? rand(900, 2400) : ($pop > 60 ? rand(250, 900) : rand(30, 250));
    $stV->execute([$views, [3, 5, 5, 5, 8, 10][rand(0, 5)], (int)$o['id']]);
}
/* a few dramatic OOS for s3 to power stockout analytics */
/* NB: the extra nesting level works around MariaDB's "LIMIT & IN/ALL/ANY/SOME
   subquery" restriction and stays valid on SQLite */
$pdo->exec("UPDATE offers SET stock = 0, views = views + 400 WHERE seller_id = 's3' AND part_id IN (SELECT part_id FROM (SELECT part_id FROM order_items WHERE seller_id = 's3' GROUP BY part_id ORDER BY SUM(qty) DESC LIMIT 4) top4) AND cond = 'OES'");
echo "[8] offer views + thresholds set (" . count($allOffers) . " listings)\n";

/* ---- product reviews (from delivered demo orders) ---- */
$delivered = $pdo->query("SELECT oi.*, o.user_id, o.customer_name AS buyer, o.created_at AS placed_at, o.order_no
                          FROM order_items oi JOIN orders o ON o.id = oi.order_id
                          WHERE o.order_status = 'delivered' AND o.user_id IN (SELECT id FROM users WHERE email LIKE '%@fixitdemo.local')
                          ORDER BY o.id DESC LIMIT 60")->fetchAll();
shuffle($delivered);
$reviewPool = [
  [5, 'Perfect fit, genuine product', 'Matched my car perfectly. Packaging was sealed and the part had original markings. Fitted at my local garage in 20 minutes.'],
  [5, 'Excellent quality', 'Finish is OEM-grade. Working flawlessly for three weeks now. Seller packed it very carefully with bubble wrap.'],
  [4, 'Good part, slow delivery', 'Product quality is good and it fits well. Delivery took a day longer than the ETA shown, otherwise all fine.'],
  [5, 'Value for money', 'Local shop quoted almost double. Same part, same warranty card inside the box. Very happy.'],
  [4, 'Satisfied', 'Works as expected. The box was slightly dented but the part inside was intact. Would buy from this seller again.'],
  [5, 'Original part confirmed', 'Scanned the QR on the box and it verified as genuine. Installation guide included. Great experience.'],
  [3, 'Average experience', 'Part works but the finish could be better for the price. Customer support responded quickly though.'],
  [4, 'Good but check fitment', 'Works fine on my model. Do confirm fitment with your variant before ordering — the seller answered my question within a few hours.'],
  [5, 'Superb service', 'Ordered at night, delivered in two days to Pune. Bolt-on fit, no modifications needed. Highly recommended seller.'],
  [2, 'Did not fit my variant', 'Part looked well made but did not fit my 2019 model despite the listing. Return pickup was arranged the next day and refund was quick.'],
  [5, 'Genuine and well packed', 'Came with the manufacturer hologram. Perfect match with the old part I replaced.'],
  [4, 'Decent aftermarket option', 'For the price this OEA part is great value. Finish is close to original. Happy with the purchase.'],
];
$replies = [
  'Thank you for the detailed review! We stock only genuine and OES-grade parts. Hope to serve you again. — Team %s',
  'Thanks for ordering from us. Your feedback helps other buyers choose the right part. — %s',
  'We are sorry about the delay — the courier missed the pickup window. Glad the part fit well. — Team %s',
];
$stR = $pdo->prepare('INSERT INTO part_reviews (part_id, seller_id, user_id, author, order_no, rating, title, body, reply, reply_at, status, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
$nRev = 0;
$seen = [];
foreach (array_slice($delivered, 0, 26) as $d) {
    $key = $d['user_id'] . '|' . $d['part_id'] . '|' . $d['seller_id'];
    if (isset($seen[$key])) continue;
    $seen[$key] = 1;
    [$rt, $tt, $bb] = $reviewPool[$nRev % count($reviewPool)];
    $when = strtotime((string)$d['placed_at']) + 4 * 86400 + rand(0, 3 * 86400);
    $at = gmdate('Y-m-d H:i:s', $when);
    $reply = null; $replyAt = null;
    if ($rt >= 3 && $nRev % 5 !== 3) {   /* ~80% of 3★+ get replies */
        $sNm = $pdo->prepare('SELECT name FROM sellers WHERE id = ?'); $sNm->execute([$d['seller_id']]);
        $sn = $sNm->fetchColumn();
        $reply = str_replace('%s', (string)$sn, $replies[$nRev % count($replies)]);
        $replyAt = gmdate('Y-m-d H:i:s', $when + rand(4, 48) * 3600);
    }
    $stR->execute([$d['part_id'], $d['seller_id'], $d['user_id'], $d['buyer'], $d['order_no'], $rt, $tt, $bb, $reply, $replyAt, 'visible', $at]);
    $nRev++;
}
/* deterministic: guarantee enough reviews on the DEMO dealer's listings */
$s3revCount = 0; foreach ($seen as $k2 => $v2) { if (strpos($k2, '|') !== false && substr($k2, strrpos($k2, '|') + 1) === 's3') $s3revCount++; }
if ($s3revCount < 10) {
    $s3pids = $pdo->query("SELECT DISTINCT o.part_id FROM offers o JOIN parts p ON p.id = o.part_id
                           WHERE o.seller_id = 's3' LIMIT 12")->fetchAll();
    foreach ($s3pids as $pi => $pr) {
        if ($s3revCount >= 12) break;
        [$rt, $tt, $bb] = $reviewPool[($nRev + $pi) % count($reviewPool)];
        $asker = $customers[array_rand($customers)];
        $when = time() - rand(3, 25) * 86400;
        $stR->execute([$pr['part_id'], 's3', $asker['id'], $asker['name'], null, $rt, $tt, $bb,
                       $pi % 2 ? 'Thank you for ordering from Pune Genuine Parts Co. — we stock only genuine and OES parts.' : null,
                       $pi % 2 ? gmdate('Y-m-d H:i:s', $when + rand(4, 40) * 3600) : null,
                       'visible', gmdate('Y-m-d H:i:s', $when)]);
        $nRev++; $s3revCount++;
    }
}
echo "[9] product reviews: $nRev (demo dealer: $s3revCount)\n";

/* ---- fitment Q&A (mix answered + pending; pending ones for the demo dealer) ---- */
$qaPool = [
  ['Will this fit a 2019 Maruti Swift VXi petrol?', 'Yes — it fits all Swift 2018-2021 petrol variants including VXi. Bolts on directly, no changes needed.'],
  ['Does it fit Hyundai i20 Asta 2020 diesel?', 'Yes, compatible with the 2020 i20 diesel Asta. Please keep your old bolts for fitting.'],
  ['Is this the original company part or aftermarket?', 'This is the OES (original equipment supplier) part — same company that supplies to the car maker, in their branded box.'],
  ['What is the warranty on this item?', '6 months manufacturing warranty from the date of delivery. Keep the invoice from the box for claims.'],
  ['Can I get this delivered to Nashik 422001?', 'Yes, we ship across Maharashtra with Delhivery. Delivery is typically 2-3 days to Nashik.'],
  ['Does the price include GST?', 'Yes, all prices on Fixit Drive are inclusive of GST. The tax invoice is inside the package.'],
  ['Is installation support available in Pune?', 'Yes — we can suggest a fitting partner near Bhosari. Most buyers install at their local garage in 20 minutes.'],
  ['Will it fit Honda City 2017 VX petrol?', 'It fits the 2017 City VX petrol. Please double-check the variant sticker on your old part before ordering.'],
  ['How long does delivery take to Nagpur?', 'Typically 3 working days via BlueDart. You will get the AWB on WhatsApp once dispatched.'],
];
$stQ = $pdo->prepare('INSERT INTO part_qa (part_id, seller_id, user_id, author, question, answer, answered_at, created_at) VALUES (?,?,?,?,?,?,?,?)');
$askers = $customers;
/* answered ones across sellers */
$nQA = 0;
$partsAll = $pdo->query("SELECT p.id, f.seller_id FROM parts p JOIN offers f ON f.part_id = p.id WHERE f.seller_id IN ('s2','s3','s5','s12') LIMIT 40")->fetchAll();
shuffle($partsAll);
foreach ($qaPool as $i => [$qq, $aa]) {
    $p = $partsAll[$i] ?? null; if (!$p) break;
    $asker = $askers[array_rand($askers)];
    $when = time() - rand(3, 30) * 86400;
    $answered = $i < 6;
    $stQ->execute([$p['id'], $p['seller_id'], $asker['id'], $asker['name'], $qq,
                   $answered ? $aa : null, $answered ? gmdate('Y-m-d H:i:s', $when + rand(2, 20) * 3600) : null,
                   gmdate('Y-m-d H:i:s', $when)]);
    $nQA++;
}
/* guarantee pending questions land on the demo dealer s3 */
$pS3 = $pdo->query("SELECT p.id FROM parts p JOIN offers f ON f.part_id = p.id WHERE f.seller_id = 's3' LIMIT 8")->fetchAll();
$pendingQs = [
  'Will this fit a Tata Nexon XZ+ 2021 petrol?',
  'Is the warranty valid if I install it at my own garage?',
  'Do you provide the fitting kit and bolts with this part?',
];
foreach ($pendingQs as $i => $qq) {
    $p = $pS3[$i] ?? null; if (!$p) break;
    $asker = $askers[array_rand($askers)];
    $stQ->execute([$p['id'], 's3', $asker['id'], $asker['name'], $qq, null, null, gmdate('Y-m-d H:i:s', time() - rand(1, 4) * 86400)]);
    $nQA++;
}
echo "[10] fitment Q&A: $nQA (3+ pending for demo dealer)\n";

/* ---- returns / RTO ---- */
$retSpecHold = $retSpec = [
  ['return', 'requested', 'Wrong part ordered', 'Ordered the rear variant, need the front one.'],
  ['return', 'requested', 'Part did not fit my variant', 'Did not fit my 2019 model. Listing said compatible.'],
  ['rto',    'requested', 'Customer unavailable at address', 'Three delivery attempts failed, courier returning.'],
  ['return', 'approved',  'Changed mind', 'Found a cheaper local option.'],
  ['return', 'received',  'Damaged in transit', 'Box was crushed on one side.'],
  ['return', 'refund_initiated', 'Damaged in transit', 'Dealer confirmed part received; refund ₹2,749 requested — finance to confirm against payment reference.'],
  ['return', 'refunded',  'Did not fit my variant', 'Refund processed to source account.'],
  ['return', 'rejected',  'Changed mind', 'Part was used/installed — not eligible per policy.'],
];
/* v8: return carriers are DELIVERED orders only — a delivered order has a
   commission earning for the seller and a collected payment, so finance
   refunds on the seeded cases always have a real earning to adjust and a
   paid order behind them (the v8 refund validations require both). */
$retRows = $pdo->query("SELECT oi.*, o.order_no, o.customer_name AS buyer, o.created_at AS placed_at
                        FROM order_items oi JOIN orders o ON o.id = oi.order_id
                        WHERE o.order_status = 'delivered' AND oi.seller_id = 's3'
                        ORDER BY o.id DESC LIMIT 10")->fetchAll();
/* deterministic: guarantee enough carrier orders for every return spec */
$needMore = count($retSpecHold) - count($retRows);
if ($needMore > 0) {
    $s3pool = $pdo->query("SELECT o.part_id, o.cond, o.price, o.stock, p.name FROM offers o JOIN parts p ON p.id = o.part_id
                           WHERE o.seller_id = 's3' AND o.stock > 0 LIMIT 12")->fetchAll();
    $stO2 = $pdo->prepare('INSERT INTO orders (order_no, customer_name, phone, email, addr, subtotal, total, payment_method, payment_status, order_status, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
    $stI2 = $pdo->prepare('INSERT INTO order_items (order_id, part_id, part_name, oem, seller_id, seller_name, cond, price, qty) VALUES (?,?,?,?,?,?,?,?,?)');
    for ($k = 0; $k < $needMore && $k < count($s3pool); $k++) {
        $po = $s3pool[$k];
        $cust2 = $customers[array_rand($customers)];
        $when2 = time() - rand(6, 30) * 86400;
        $stO2->execute(['FDX-RET-' . (100 + $k), $cust2['name'], $cust2['phone'], $cust2['email'],
                        json_encode(['city' => 'Pune', 'pin' => '411001'], JSON_UNESCAPED_UNICODE),
                        (float)$po['price'], (float)$po['price'], 'cod', 'paid', 'delivered',
                        gmdate('Y-m-d H:i:s', $when2), gmdate('Y-m-d H:i:s', $when2)]);
        $rid = (int)$pdo->lastInsertId();
        $stI2->execute([$rid, $po['part_id'], $po['name'], '', 's3', 'Pune Genuine Parts Co.', $po['cond'], (float)$po['price'], 1]);
        /* full event chain so the admin timeline is never empty on these orders */
        $pdo->prepare('INSERT INTO order_events (order_id, status, note, created_at) VALUES (?,?,?,?)')
            ->execute([$rid, 'placed', 'Order placed (cash on delivery)', gmdate('Y-m-d H:i:s', $when2)]);
        $pdo->prepare('INSERT INTO order_events (order_id, status, note, created_at) VALUES (?,?,?,?)')
            ->execute([$rid, 'delivered', 'Delivered — COD collected', gmdate('Y-m-d H:i:s', $when2 + 3 * 86400)]);
        $retRows[] = ['order_id' => $rid, 'order_no' => 'FDX-RET-' . (100 + $k), 'buyer' => $cust2['name'],
                      'part_id' => $po['part_id'], 'part_name' => $po['name'], 'cond' => $po['cond'], 'qty' => 1, 'price' => (float)$po['price']];
    }
}
$stRt = $pdo->prepare('INSERT INTO dealer_returns (order_id, order_no, seller_id, user_id, customer_name, part_id, part_name, cond, qty, amount, kind, reason, comment, status, refund, created_at, resolved_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
$nRet = 0;
foreach ($retSpec as $i => $spec) {
    $r = $retRows[$i] ?? null; if (!$r) break;
    [$kind, $status, $reason, $comment] = $spec;
    $when = time() - rand(1, 20) * 86400;
    $resolved = in_array($status, ['approved', 'received', 'refunded', 'rejected'], true) ? gmdate('Y-m-d H:i:s', $when + rand(6, 60) * 3600) : null;
    $refund = $status === 'refunded' ? round((float)$r['price'] * (int)$r['qty'], 2) : null;
    $stRt->execute([$r['order_id'], $r['order_no'], 's3', null, $r['buyer'], $r['part_id'], $r['part_name'], $r['cond'], (int)$r['qty'],
                    round((float)$r['price'] * (int)$r['qty'], 2), $kind, $reason, $comment, $status, $refund,
                    gmdate('Y-m-d H:i:s', $when), $resolved]);
    $nRet++;
}
echo "[11] returns/RTO for demo dealer: $nRet\n";

/* ---- dealer notifications for s3 ---- */
$notes = [
  ['order',  'New order awaits your acceptance', 'Accept or reject within 24h to keep your response score.', '#/orders', 0, 2],
  ['return', 'Return requested on brake pad set', 'Buyer says the part did not fit their variant.', '#/returns', 0, 4],
  ['stock',  'Low stock: cabin air filter', 'Stock is 3 (threshold 5). Restock to stay buyable.', '#/listings', 0, 6],
  ['price',  'Price undercut on clutch plate', 'A competing offer undercuts you. You were ₹2,150, the new lowest is ₹1,980.', '#/listings', 0, 8],
  ['qa',     'New fitment question', 'Buyer asked: Will this fit a Tata Nexon XZ+ 2021 petrol?', '#/qa', 0, 9],
  ['review', 'New 5★ review on your listing', '"Perfect fit, genuine product" — Aarav S.', '#/reviews', 0, 12],
  ['payout', 'Payout of ₹18,340 released', 'T+7 settlement for orders delivered last week.', '#/payouts', 1, 16],
  ['order',  'Order FDX-2210 delivered', 'COD collected. Settlement in T+7 days.', '#/orders', 1, 19],
  ['stock',  'Out of stock: wiper blade set', 'This listing generated ₹4,200 in the last 30 days.', '#/listings', 0, 21],
  ['review', 'New 3★ review awaiting your reply', '"Average experience — finish could be better."', '#/reviews', 0, 24],
  ['qa',     'Fitment question answered', 'You answered a question on clutch plates. It is now live on the product page.', '#/qa', 1, 28],
  ['system', 'Welcome to Dealer v4', 'Bulk CSV upload, returns, GST invoices and promotions are now available.', '#/dash', 1, 44],
];
$stN = $pdo->prepare('INSERT INTO dealer_notifications (seller_id, kind, title, body, link, is_read, created_at) VALUES (?,?,?,?,?,?,?)');
foreach ($notes as $n) $stN->execute(['s3', $n[0], $n[1], $n[2], $n[3], $n[4], gmdate('Y-m-d H:i:s', time() - $n[5] * 3600)]);
echo "[12] dealer notifications: " . count($notes) . "\n";

/* ---- dealer promotions for s3 ---- */
$stP = $pdo->prepare('INSERT INTO seller_promos (seller_id, code, kind, value, min_order, max_discount, used_count, max_uses, active, starts_on, ends_on, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
$stP->execute(['s3', 'PUNEGO5', 'pct', 5, 1500, 300, 24, null, 1, gmdate('Y-m-d', time() - 10 * 86400), gmdate('Y-m-d', time() + 20 * 86400), gmdate('Y-m-d H:i:s', time() - 10 * 86400)]);
$stP->execute(['s3', 'OESFLAT100', 'flat', 100, 2000, null, 9, 200, 1, gmdate('Y-m-d', time() - 5 * 86400), gmdate('Y-m-d', time() + 9 * 86400), gmdate('Y-m-d H:i:s', time() - 5 * 86400)]);
$stP->execute(['s3', 'WINTER10', 'pct', 10, 3000, 500, 31, 100, 1, gmdate('Y-m-d', time() - 2 * 86400), gmdate('Y-m-d', time() + 30 * 86400), gmdate('Y-m-d H:i:s', time() - 2 * 86400)]);
echo "[13] dealer promotions: 3 (PUNEGO5, OESFLAT100, WINTER10)\n";

/* ---- buyer <-> dealer message threads on 3 s3 orders ---- */
$threads = $pdo->query("SELECT o.id, o.order_no, o.customer_name FROM orders o
                        WHERE o.order_status IN ('confirmed','packed','shipped') AND EXISTS (SELECT 1 FROM order_items oi WHERE oi.order_id = o.id AND oi.seller_id = 's3')
                        ORDER BY o.id DESC LIMIT 3")->fetchAll();
$stM = $pdo->prepare('INSERT INTO dealer_notes (order_id, seller_id, author_kind, author, body, created_at) VALUES (?,?,?,?,?,?)');
$nMsg = 0;
foreach ($threads as $i => $t) {
    $when = time() - rand(4, 40) * 3600;
    $stM->execute([$t['id'], 's3', 'customer', $t['customer_name'], 'Hi, can you ship this today? My mechanic is free this weekend.', gmdate('Y-m-d H:i:s', $when)]); $nMsg++;
    $stM->execute([$t['id'], 's3', 'dealer', 'Pune Genuine Parts Co.', 'Yes, packing it now — it will be picked up by Delhivery this evening. You will get the AWB on WhatsApp.', gmdate('Y-m-d H:i:s', $when + 3600)]); $nMsg++;
    if ($i === 0) {
        $stM->execute([$t['id'], 's3', 'customer', $t['customer_name'], 'Perfect, thank you!', gmdate('Y-m-d H:i:s', $when + 5400)]); $nMsg++;
    }
}
echo "[14] order message threads: $nMsg messages\n";

/* ================= v5: admin ops console demo data ================= */
require_once __DIR__ . '/api/admin.php';   /* commission_materialize / seller_commission_rate */
require_once __DIR__ . '/api/dealer.php';  /* dealer_notify */
$pdo->commit();
$pdo->beginTransaction();
foreach (['commission_ledger', 'payouts', 'risk_flags', 'announcements'] as $t) {
    $pdo->exec("DELETE FROM $t");
    if ($driver === 'mysql') $resetAuto[] = $t;   /* DDL runs after commit (MySQL implicit-commit rule) */
}
$pdo->exec('UPDATE sellers SET kyc_status = \'pending\', kyc_note = NULL, commission_pct = NULL, suspended = 0');
$pdo->exec('UPDATE part_reviews SET flagged = 0, flag_reason = NULL');
$pdo->exec('UPDATE part_qa SET flagged = 0, flag_reason = NULL');
$pdo->exec('UPDATE offers SET flagged = 0, flag_reason = NULL');
echo "[15] v5 tables cleared, moderation flags reset\n";

/* ---- seller KYC states + commission override ---- */
$stK = $pdo->prepare('UPDATE sellers SET kyc_status = ?, kyc_note = ? WHERE id = ?');
foreach (['s1', 's2', 's3', 's4', 's5'] as $sid)
    $stK->execute(['verified', 'GSTIN + PAN + bank verified against records', $sid]);
$stK->execute(['pending', 'GST certificate uploaded — awaiting verification', 's6']);
$stK->execute(['pending', 'Bank account proof pending', 's8']);
$stK->execute(['rejected', 'GSTIN failed checksum validation — seller asked to re-submit', 's11']);
$pdo->exec('UPDATE sellers SET commission_pct = 10.0 WHERE id = \'s2\'');   /* negotiated rate */
echo "[16] seller KYC: 5 verified, 2 pending, 1 rejected; s2 commission override 10%\n";

/* ---- commission ledger: backfill every delivered order ---- */
$due = $pdo->query("SELECT o.id FROM orders o
                    WHERE o.order_status = 'delivered'
                      AND NOT EXISTS (SELECT 1 FROM commission_ledger l WHERE l.order_id = o.id AND l.kind = 'order')
                    ORDER BY o.id")->fetchAll();
$evQ = $pdo->prepare("SELECT created_at FROM order_events WHERE order_id = ? AND status = 'delivered' ORDER BY id LIMIT 1");
$nLedger = 0;
foreach ($due as $o) {
    $evQ->execute([$o['id']]);
    $at = $evQ->fetchColumn() ?: null;
    $nLedger += commission_materialize((int)$o['id'], $at ?: null);
}
echo "[17] commission ledger backfilled: $nLedger rows\n";

/* ---- payout history: 2 paid runs (with UTR) + 1 processing ---- */
$cutoff = gmdate('Y-m-d H:i:s', time() - 7 * 86400);
$elig = [];
$q = $pdo->prepare("SELECT * FROM commission_ledger WHERE seller_id = ? AND status = 'accrued' AND payout_id IS NULL AND created_at <= ? ORDER BY id");
foreach (['s3', 's1', 's2'] as $sid) {
    $q->execute([$sid, $cutoff]);
    $rows = $q->fetchAll();
    if ($rows) $elig[$sid] = $rows;
}
$nPayouts = 0;
$mkPayout = function (string $sid, array $rows, string $status, ?string $paidAt, ?string $utr) use ($pdo, &$nPayouts): int {
    $gross = $comm = $gw = $net = 0.0;
    foreach ($rows as $r) { $gross += (float)$r['gross']; $comm += (float)$r['commission']; $gw += (float)$r['gateway']; $net += (float)$r['net']; }
    $no = 'P-' . gmdate('ymd', $paidAt ? strtotime($paidAt . ' UTC') : time()) . '-' . strtoupper(rand_token(4));
    $pdo->prepare('INSERT INTO payouts (payout_no, seller_id, items, gross, commission, gateway, tcs, net, utr, status, note, created_by, created_at, paid_at) VALUES (?,?,?,?,?,?,0,?,?,?,?,?,?,?)')
        ->execute([$no, $sid, count($rows), round($gross, 2), round($comm, 2), round($gw, 2), round($net, 2),
                   $utr, $status, $status === 'paid' ? 'Weekly settlement run' : 'Awaiting bank confirmation',
                   'Store Admin', $paidAt ?: gmdate('Y-m-d H:i:s', time() - 2 * 86400), $paidAt]);
    $pid = (int)$pdo->lastInsertId();
    $stU = $pdo->prepare('UPDATE commission_ledger SET payout_id = ?, status = ?, paid_at = ? WHERE id = ?');
    foreach ($rows as $r) $stU->execute([$pid, $status === 'paid' ? 'paid' : 'accrued', $paidAt, $r['id']]);
    dealer_notify($sid, 'payout', 'Payout ' . $no . ($status === 'paid' ? ' released' : ' initiated'),
        '₹' . number_format($net, 0) . ' for ' . count($rows) . ' settlements.' . ($utr ? ' (UTR ' . $utr . ')' : ''), '#/payouts');
    $nPayouts++;
    return $pid;
};
/* s3: pay out most eligible rows but ALWAYS leave 2 in the settlement queue
   (deterministic for the demo + e2e) */
if (!empty($elig['s3']) && count($elig['s3']) >= 3) {
    $rows = $elig['s3'];
    $take = array_slice($rows, 0, count($rows) - 2);
    $mkPayout('s3', $take, 'paid', gmdate('Y-m-d H:i:s', time() - 3 * 86400), 'UTR' . rand(100000000, 999999999));
}
if (!empty($elig['s1'])) $mkPayout('s1', $elig['s1'], 'paid', gmdate('Y-m-d H:i:s', time() - 5 * 86400), 'UTR' . rand(100000000, 999999999));
if (!empty($elig['s2'])) $mkPayout('s2', $elig['s2'], 'processing', null, null);
echo "[18] payout runs: $nPayouts (paid + processing)\n";

/* ---- risk & fraud flags ---- */
$stF = $pdo->prepare('INSERT INTO risk_flags (kind, entity_id, seller_id, reason, severity, status, note, created_by, created_at, resolved_at) VALUES (?,?,?,?,?,?,?,?,?,?)');
$cod = $pdo->query("SELECT order_no, total FROM orders WHERE payment_method = 'cod' AND order_status IN ('placed','confirmed','packed','shipped') ORDER BY total DESC LIMIT 1")->fetch();
if ($cod) $stF->execute(['order', $cod['order_no'], null,
    'High-value COD ₹' . number_format((float)$cod['total'], 0) . ' — verify before dispatch', 'medium', 'open', null, 'system',
    gmdate('Y-m-d H:i:s', time() - 6 * 3600), null]);
$velo = $pdo->query("SELECT u.id, u.name, COUNT(*) n FROM orders o JOIN users u ON u.id = o.user_id
                     WHERE o.created_at >= '" . gmdate('Y-m-d H:i:s', time() - 30 * 86400) . "'
                     GROUP BY u.id, u.name ORDER BY n DESC LIMIT 1")->fetch();
if ($velo) $stF->execute(['customer', (string)$velo['id'], null,
    'Order velocity: ' . (int)$velo['n'] . ' orders in 30 days by ' . $velo['name'], 'high', 'open', null, 'system',
    gmdate('Y-m-d H:i:s', time() - 26 * 3600), null]);
$stF->execute(['seller', 's6', 's6', 'Return rate above the 8% marketplace threshold this month', 'low', 'reviewing',
    'Requested return breakdown from seller', 'Store Admin', gmdate('Y-m-d H:i:s', time() - 2 * 86400), null]);
$stF->execute(['seller', 's12', 's12', 'Multiple buyer reports: used parts sold as new', 'high', 'open', null, 'Store Admin',
    gmdate('Y-m-d H:i:s', time() - 36 * 3600), null]);
$nRisk = 4;

/* ---- flagged listings (price review queue) ---- */
$stOF = $pdo->prepare("SELECT f.part_id, f.seller_id, f.cond, p.name FROM offers f JOIN parts p ON p.id = f.part_id
                       WHERE f.seller_id = ? AND p.is_active = 1 LIMIT 1");
foreach ([['s9', 'Price 25% of MRP — possible listing error, awaiting seller confirmation'],
          ['s12', 'Manual review: price inconsistent with the condition grade']] as [$sid, $reason]) {
    $stOF->execute([$sid]);
    $of = $stOF->fetch();
    if ($of) {
        $pdo->prepare('UPDATE offers SET flagged = 1, flag_reason = ? WHERE part_id = ? AND seller_id = ? AND cond = ?')
            ->execute([$reason, $of['part_id'], $sid, $of['cond']]);
        $stF->execute(['offer', $of['part_id'] . '/' . $sid . '/' . $of['cond'], $sid, $reason, 'low', 'open', null, 'Store Admin',
            gmdate('Y-m-d H:i:s', time() - 20 * 3600), null]);
        $nRisk++;
    }
}
echo "[19] risk flags: $nRisk (COD, velocity, sellers, listings)\n";

/* ---- flagged reviews + Q&A for the moderation queue ---- */
$rev = $pdo->query('SELECT id FROM part_reviews ORDER BY id DESC LIMIT 2')->fetchAll();
foreach ($rev as $i => $r)
    $pdo->prepare('UPDATE part_reviews SET flagged = 1, flag_reason = ? WHERE id = ?')
        ->execute([$i === 0 ? 'Reported by 2 buyers: promotional links in review' : 'Profanity — auto-detected', $r['id']]);
if ($rev) {
    $stF->execute(['review', (string)$rev[0]['id'], null, 'Reported by 2 buyers: promotional links in review', 'medium', 'open', null, 'system',
        gmdate('Y-m-d H:i:s', time() - 9 * 3600), null]);
    $nRisk++;
}
$qa = $pdo->query('SELECT id FROM part_qa ORDER BY id DESC LIMIT 1')->fetch();
if ($qa) {
    $pdo->prepare('UPDATE part_qa SET flagged = 1, flag_reason = ? WHERE id = ?')
        ->execute(['Spam — competitor promotion in question', $qa['id']]);
    $stF->execute(['part', (string)$qa['id'], null, 'Spam question — competitor promotion', 'low', 'open', null, 'system',
        gmdate('Y-m-d H:i:s', time() - 5 * 3600), null]);
    $nRisk++;
}
echo "[20] moderation queue: 2 reviews + 1 Q&A flagged (risk total: $nRisk)\n";

/* ---- platform announcements ---- */
$stA = $pdo->prepare('INSERT INTO announcements (title, body, audience, active, created_by, created_at, expires_at) VALUES (?,?,?,?,?,?,?)');
$stA->execute(['Monsoon service camp — up to 15% off', 'Wiper blades, bulbs and fog lamps from verified sellers at seasonal prices. Free shipping above ₹499. Offer runs till month end.', 'customers', 1, 'Store Admin', gmdate('Y-m-d H:i:s', time() - 2 * 86400), gmdate('Y-m-d H:i:s', time() + 20 * 86400)]);
$stA->execute(['Payout schedule moves to weekly', 'From next month, settlements run every Tuesday for orders delivered 7+ days earlier. Keep your GST and bank details current to avoid delays.', 'dealers', 1, 'Store Admin', gmdate('Y-m-d H:i:s', time() - 4 * 86400), null]);
$stA->execute(['Fixit Drive now serves Nagpur & Kolhapur', 'Expanded delivery coverage with same-week dispatch from our Pune hub.', 'all', 1, 'Store Admin', gmdate('Y-m-d H:i:s', time() - 8 * 86400), null]);
$stA->execute(['Diwali bumper draw — results announced', 'Thank you for 10,000 orders. Lucky draw winners have been contacted by email.', 'customers', 0, 'Store Admin', gmdate('Y-m-d H:i:s', time() - 40 * 86400), gmdate('Y-m-d H:i:s', time() - 20 * 86400)]);
/* dealer-audience announcement was broadcast to sellers */
$stN2 = $pdo->prepare('INSERT INTO dealer_notifications (seller_id, kind, title, body, link, is_read, created_at) VALUES (?,?,?,?,?,1,?)');
foreach ($pdo->query('SELECT id FROM sellers') as $s)
    $stN2->execute([$s['id'], 'system', 'Announcement: Payout schedule moves to weekly',
        'From next month, settlements run every Tuesday for orders delivered 7+ days earlier.', '#/dash',
        gmdate('Y-m-d H:i:s', time() - 4 * 86400)]);
echo "[21] announcements: 3 active (customers/dealers/all), 1 archived\n";

$pdo->commit();

/* ================= v6: staff, shipments, catalogue review, garage ================= */
$pdo->beginTransaction();

/* ---- staff accounts (owner is the seeded admin) ---- */
try {
    $pdo->prepare("UPDATE users SET staff_role = 'owner' WHERE email = ?")->execute([$GLOBALS['SH_CFG']['admin_email'] ?? 'admin@fixitdrive.local']);
} catch (Throwable $e) {}
$staff = [
    ['Catalogue Team', 'catalogue@fixitdrive.local', 'catalogue'],
    ['Dispatch Desk',  'dispatch@fixitdrive.local',  'dispatch'],
    ['Support Desk',   'support@fixitdrive.local',   'support'],
    ['Finance Desk',   'finance@fixitdrive.local',   'finance'],
];
$stSt = $pdo->prepare("INSERT INTO users (name, email, password_hash, role, staff_role, is_active, last_login, created_at) VALUES (?,?,?,'admin',?,1,?,?)");
foreach ($staff as [$nm, $em, $role]) {
    $stSt->execute([$nm, $em, password_hash('Staff@12345', PASSWORD_DEFAULT), $role,
                    gmdate('Y-m-d H:i:s', time() - rand(1, 72) * 3600), gmdate('Y-m-d H:i:s', time() - 200 * 86400)]);
}
echo "[22] v6 staff: owner + catalogue/dispatch/support/finance (password Staff@12345)\n";

/* ---- per-dealer shipments for every demo order ---- */
$nShip = 0;
$allOrders = $pdo->query('SELECT * FROM orders ORDER BY id')->fetchAll();
$stSH = $pdo->prepare('INSERT INTO order_shipments (order_id, seller_id, seller_name, status, courier, tracking_no, dispatched_at, delivered_at, updated_by, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
foreach ($allOrders as $o) {
    $itQ = $pdo->prepare('SELECT DISTINCT seller_id, seller_name FROM order_items WHERE order_id = ?');
    $itQ->execute([$o['id']]);
    $sellers = $itQ->fetchAll();
    $i = 0;
    foreach ($sellers as $sl) {
        $st = 'awaiting';
        $cr = null; $tk = null; $da = null; $dd = null;
        if ($o['order_status'] === 'packed') $st = 'packed';
        if (in_array($o['order_status'], ['shipped', 'delivered'], true)) $st = 'dispatched';
        if ($o['order_status'] === 'delivered') $st = 'delivered';
        if ($o['order_status'] === 'cancelled') $st = 'cancelled';
        if (in_array($st, ['dispatched', 'delivered'], true)) {
            if ($i === 0 && !empty($o['courier'])) { $cr = $o['courier']; $tk = $o['tracking_no']; }
            else { $cr = $couriers[array_rand($couriers)]; $tk = strtoupper(substr($cr, 0, 2)) . rand(10000000, 99999999); }
            $da = gmdate('Y-m-d H:i:s', strtotime((string)$o['created_at']) + 86400 * rand(1, 2));
            if ($st === 'delivered') $dd = gmdate('Y-m-d H:i:s', strtotime($da) + 86400 * rand(1, 3));
        }
        $stSH->execute([$o['id'], $sl['seller_id'], $sl['seller_name'], $st, $cr, $tk, $da, $dd,
                        'Dispatch Desk', $o['created_at'], gmdate('Y-m-d H:i:s')]);
        $nShip++; $i++;
    }
}
echo "[23] per-dealer shipments backfilled: $nShip\n";

/* ---- deterministic TWO-DEALER order (dispatch demo) ---- */
{
    $two = [];
    foreach ($offers as $of) { if (!isset($two[$of['seller_id']])) { $two[$of['seller_id']] = $of; if (count($two) === 2) break; } }
    if (count($two) === 2) {
        [$sa, $sb] = array_values($two);
        $cust = $customers[0];
        $when = time() - 2 * 86400;
        $sub = (float)$sa['price'] + (float)$sb['price'];
        $fee = $sub < (float)$store['shipping_free_above'] ? (float)$store['shipping_flat'] : 0.0;
        $total = $sub + $fee;
        $addr = ['name' => $cust['name'], 'phone' => $cust['phone'], 'pin' => '411001',
                 'addr' => 'Flat 12, Shreeji Residency, MG Road', 'city' => 'Pune', 'state' => 'Maharashtra', 'landmark' => 'Near Bus Depot'];
        $pdo->prepare('INSERT INTO orders (order_no, user_id, customer_name, phone, email, addr, vehicle, subtotal, discount, fee, remote_fee, total, coupon_code, payment_method, payment_status, order_status, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute(['FDX-TWO-' . strtoupper(rand_token(3)), $cust['id'], $cust['name'], $cust['phone'], $cust['email'],
                       json_encode($addr, JSON_UNESCAPED_UNICODE), 'Maruti Suzuki Swift 2019', $sub, 0, $fee, 0, $total, null,
                       'razorpay', 'paid', 'packed', gmdate('Y-m-d H:i:s', $when), gmdate('Y-m-d H:i:s', $when + 5400)]);
        $oid = (int)$pdo->lastInsertId();
        foreach ([$sa, $sb] as $of)
            $pdo->prepare('INSERT INTO order_items (order_id, part_id, part_name, oem, seller_id, seller_name, cond, price, qty) VALUES (?,?,?,?,?,?,?,?,?)')
                ->execute([$oid, $of['part_id'], $of['name'], '', $of['seller_id'], $of['seller_id'], $of['cond'], (float)$of['price'], 1]);
        foreach ([['placed', 'Order placed — paid online'], ['confirmed', 'Payment received online'], ['packed', 'Packed at warehouse']] as $k => [$stx, $ntx])
            $pdo->prepare('INSERT INTO order_events (order_id, status, note, created_at) VALUES (?,?,?,?)')
                ->execute([$oid, $stx, $ntx, gmdate('Y-m-d H:i:s', $when + $k * 1800)]);
        $pdo->prepare('INSERT INTO order_shipments (order_id, seller_id, seller_name, status, courier, tracking_no, dispatched_at, updated_by, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?)')
            ->execute([$oid, $sa['seller_id'], $sa['seller_id'], 'dispatched', 'Delhivery', 'DL' . rand(10000000, 99999999), gmdate('Y-m-d H:i:s', $when + 7200), 'Dispatch Desk', gmdate('Y-m-d H:i:s', $when), gmdate('Y-m-d H:i:s')]);
        $pdo->prepare('INSERT INTO order_shipments (order_id, seller_id, seller_name, status, created_at, updated_at) VALUES (?,?,?,?,?,?)')
            ->execute([$oid, $sb['seller_id'], $sb['seller_id'], 'awaiting', gmdate('Y-m-d H:i:s', $when), gmdate('Y-m-d H:i:s')]);
        echo "[24] two-dealer demo order created (one dispatched, one awaiting)\n";
    }
}

/* ---- customer garage + address book (cross-device account demo) ---- */
$stV = $pdo->prepare('INSERT INTO customer_vehicles (user_id, make, model, year, fuel, variant, vin, plate, created_at) VALUES (?,?,?,?,?,?,?,?,?)');
$demoVeh = [
    ['Maruti Suzuki', 'Swift', 2019, 'Petrol', 'VXi', null, 'MH12 AB 1234'],
    ['Hyundai', 'i20', 2021, 'Petrol', 'Asta(O)', null, 'MH14 CD 5678'],
    ['Tata', 'Nexon', 2022, 'Diesel', 'XZ+', null, null],
    ['Mahindra', 'XUV300', 2020, 'Diesel', 'W8(O)', null, 'MH15 EF 9012'],
    ['Toyota', 'Innova', 2018, 'Diesel', 'Crysta GX', null, null],
];
foreach (array_slice($customers, 0, 5) as $i => $c)
    $stV->execute([$c['id'], $demoVeh[$i][0], $demoVeh[$i][1], $demoVeh[$i][2], $demoVeh[$i][3], $demoVeh[$i][4], $demoVeh[$i][5], $demoVeh[$i][6], gmdate('Y-m-d H:i:s', time() - (30 - $i) * 86400)]);
$stA2 = $pdo->prepare('INSERT INTO addresses (user_id, name, phone, pin, addr, city, state, landmark, is_default) VALUES (?,?,?,?,?,?,?,?,?)');
$stA2->execute([$customers[0]['id'], $customers[0]['name'], $customers[0]['phone'], '411001', 'Flat 12, Shreeji Residency, MG Road', 'Pune', 'Maharashtra', 'Near Bus Depot', 1]);
$stA2->execute([$customers[0]['id'], 'Aarav S (Office)', $customers[0]['phone'], '411045', 'Tower B, Panchshil TechPark, Baner', 'Pune', 'Maharashtra', 'Gate 2', 0]);
$stA2->execute([$customers[1]['id'], $customers[1]['name'], $customers[1]['phone'], '400001', 'House 7, Shivaji Nagar', 'Mumbai', 'Maharashtra', null, 1]);
echo "[25] customer garage (5 vehicles) + address book (3 saved addresses)\n";

/* ---- catalogue submissions: 3 pending, 1 approved (live part), 1 rejected ---- */
$stC = $pdo->prepare('INSERT INTO catalogue_submissions (seller_id, part_id, kind, payload, status, reason, reviewer, created_at, decided_at) VALUES (?,?,?,?,?,?,?,?,?)');
$pending = [
    ['s3', ['name' => 'Front Brake Pad Set — Bremsi Pro', 'brand' => 'Bremsi', 'cat' => 'brakes', 'oem' => 'BP-9090-XR', 'cond' => 'OES', 'price' => 1450, 'mrp' => 1899, 'stock' => 24, 'eta' => 3, 'wty' => '12 months', 'descr' => 'Low-dust ceramic compound front pad set for compact hatchbacks.', 'fits' => ['Maruti Suzuki|Swift', 'Maruti Suzuki|Baleno'], 'img' => 'P18']],
    ['s1', ['name' => 'Cabin Air Filter — Activated Carbon', 'brand' => 'Mann-Filter', 'cat' => 'filters', 'oem' => 'CUK-2939-2', 'cond' => 'OEM', 'price' => 890, 'mrp' => 1150, 'stock' => 40, 'eta' => 2, 'wty' => '6 months', 'descr' => 'Activated-carbon cabin filter, blocks PM2.5 and odours.', 'fits' => ['Hyundai|i20', 'Hyundai|Creta'], 'img' => 'P45']],
    ['s5', ['name' => 'Wiper Blade Pair 22in/18in — Graphite', 'brand' => 'Bosch', 'cat' => 'wipers', 'oem' => 'WBP-2218G', 'cond' => 'OES', 'price' => 640, 'mrp' => 899, 'stock' => 60, 'eta' => 2, 'wty' => '6 months', 'descr' => 'Graphite-coated silent wiper blades, all-weather natural rubber.', 'fits' => [], 'img' => 'P71']],
];
foreach ($pending as [$sid, $payload])
    $stC->execute([$sid, null, 'new', json_encode($payload, JSON_UNESCAPED_UNICODE), 'pending', null, null, gmdate('Y-m-d H:i:s', time() - rand(2, 72) * 3600), null]);
{
    $ap = ['name' => 'Ignition Coil Pack — 3-Cyl', 'brand' => 'Denso', 'cat' => 'electrical', 'oem' => 'ICP-3C-2270', 'cond' => 'OEM', 'price' => 2350, 'mrp' => 2999, 'stock' => 12, 'eta' => 4, 'wty' => '12 months', 'descr' => 'OEM ignition coil for 3-cylinder turbo-petrol engines.', 'fits' => ['Tata|Nexon', 'Maruti Suzuki|Baleno'], 'img' => 'P52'];
    $pdo->prepare('INSERT INTO parts (id, name, brand, oem, oes, cat, price, mrp, rating, rc, conds, warranty, descr, img, is_active, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,1,?)')
        ->execute(['D' . strtoupper(rand_token(5)), $ap['name'], $ap['brand'], $ap['oem'], '[]', $ap['cat'], $ap['price'], $ap['mrp'], 4.5, 0, json_encode(['OEM']), $ap['wty'], $ap['descr'], $ap['img'], gmdate('Y-m-d H:i:s', time() - 5 * 86400)]);
    $qP = $pdo->prepare('SELECT id FROM parts WHERE oem = ? ORDER BY id DESC LIMIT 1');
    $qP->execute([$ap['oem']]);
    $newPid = $qP->fetchColumn();
    $pdo->prepare('INSERT INTO offers (part_id, seller_id, cond, price, stock, eta, wty) VALUES (?,?,?,?,?,?,?)')
        ->execute([$newPid, 's3', 'OEM', $ap['price'], $ap['stock'], $ap['eta'], $ap['wty']]);
    foreach ($ap['fits'] as $f) { [$b, $m] = explode('|', $f); $pdo->prepare('INSERT INTO fitment (part_id, brand, model) VALUES (?,?,?)')->execute([$newPid, $b, $m]); }
    $stC->execute(['s3', $newPid, 'new', json_encode($ap, JSON_UNESCAPED_UNICODE), 'approved', null, 'Catalogue Team', gmdate('Y-m-d H:i:s', time() - 5 * 86400), gmdate('Y-m-d H:i:s', time() - 4 * 86400)]);
}
$stC->execute(['s7', null, 'new', json_encode(['name' => 'Engine Mount Bush Kit', 'brand' => 'PolyX', 'cat' => 'engine', 'oem' => 'EMK-4455', 'cond' => 'REFB', 'price' => 999, 'mrp' => 1400, 'stock' => 15, 'eta' => 5, 'wty' => '3 months', 'descr' => 'Polyurethane engine mount bush kit.', 'fits' => [], 'img' => 'P33'], JSON_UNESCAPED_UNICODE),
               'rejected', 'OEM number does not match any catalogued vehicle application — please verify and resubmit with the correct part number.', 'Catalogue Team', gmdate('Y-m-d H:i:s', time() - 9 * 86400), gmdate('Y-m-d H:i:s', time() - 8 * 86400)]);
echo "[26] catalogue submissions: 3 pending, 1 approved (live part), 1 rejected with reason\n";

/* ---- one paused listing (pending fix by dealer) ---- */
{
    $pz = $pdo->query("SELECT o.id, o.part_id, o.seller_id FROM offers o JOIN parts p ON p.id = o.part_id WHERE p.is_active = 1 AND o.seller_id = 's5' LIMIT 1")->fetch();
    if ($pz) {
        $pdo->prepare('UPDATE offers SET paused = 1, pause_reason = ? WHERE id = ?')
            ->execute(['Images do not match the listed part number — please upload correct photos and resubmit.', $pz['id']]);
    }
}
echo "[27] one paused listing (image mismatch, dealer must fix)\n";

/* ---- return case timelines (support desk demo) ---- */
{
    $stE2 = $pdo->prepare('INSERT INTO return_events (return_id, actor_kind, actor, kind, body, created_at) VALUES (?,?,?,?,?,?)');
    foreach ($pdo->query('SELECT r.*, u.name AS uname FROM dealer_returns r LEFT JOIN users u ON u.id = r.user_id') as $r) {
        $stE2->execute([$r['id'], 'customer', $r['uname'] ?: $r['customer_name'], 'status',
                        ($r['kind'] === 'rto' ? 'RTO requested' : 'Return requested') . ' — ' . $r['reason'], $r['created_at']]);
        if (in_array($r['status'], ['approved', 'received', 'refunded', 'rejected', 'closed'], true))
            $stE2->execute([$r['id'], 'dealer', $r['seller_id'], 'status', 'Approved by dealer — send the part back', gmdate('Y-m-d H:i:s', strtotime((string)$r['created_at']) + 86400)]);
        if (in_array($r['status'], ['received', 'refunded'], true))
            $stE2->execute([$r['id'], 'dealer', $r['seller_id'], 'status', 'Part received by dealer', gmdate('Y-m-d H:i:s', strtotime((string)$r['created_at']) + 3 * 86400)]);
        if ($r['status'] === 'refunded')
            $stE2->execute([$r['id'], 'dealer', $r['seller_id'], 'status', 'Refund processed by dealer — ₹' . number_format((float)$r['refund'], 0), $r['resolved_at'] ?: gmdate('Y-m-d H:i:s', strtotime((string)$r['created_at']) + 4 * 86400)]);
        if ($r['status'] === 'rejected')
            $stE2->execute([$r['id'], 'dealer', $r['seller_id'], 'status', 'Rejected by dealer — outside return window', $r['resolved_at'] ?: gmdate('Y-m-d H:i:s', strtotime((string)$r['created_at']) + 2 * 86400)]);
    }
    $open = $pdo->query("SELECT r.id FROM dealer_returns r WHERE r.status IN ('requested','approved') ORDER BY r.id DESC LIMIT 1")->fetch();
    if ($open) {
        $stE2->execute([$open['id'], 'admin', 'Support Desk', 'message', 'Pickup arranged with the dealer for tomorrow 11:00\u201313:00. Please keep the part in its original packaging.', gmdate('Y-m-d H:i:s', time() - 26 * 3600)]);
    }
    echo "[28] return case timelines backfilled for all returns\n";
}

$pdo->commit();
/* MySQL: reclaim id counters only now, outside any transaction (DDL commits implicitly) */
foreach (array_unique($resetAuto) as $t) {
    try { $pdo->exec("ALTER TABLE `$t` AUTO_INCREMENT = 1"); } catch (Throwable $e) { /* already at 1 */ }
}
echo "DONE. Demo data ready — open /admin/ and sign in as the admin (or a staff account).\nDealer portal: /dealer/ — sign in with the dealer email from config.php.\n";

echo $is_web ? '</pre>' : '';
