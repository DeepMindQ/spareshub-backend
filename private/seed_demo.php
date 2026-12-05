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

$pdo = db();
$driver = $GLOBALS['SH_CFG']['db']['driver'] ?? 'mysql';
$prefix = $GLOBALS['SH_CFG']['order_prefix'] ?? 'FDX';
$store  = $GLOBALS['SH_CFG']['store'];

echo $is_web ? '<pre style="font:13px/1.5 monospace;background:#0A1220;color:#9fe3b0;padding:20px;border-radius:8px">' : '';
echo "Fixit Drive DEMO seeder\n=======================\n";

/* ---- wipe commerce tables + previous demo customers ---- */
$pdo->beginTransaction();
foreach (['order_events', 'order_items', 'orders'] as $t) {
    $pdo->exec("DELETE FROM $t");
    if ($driver === 'mysql') { try { $pdo->exec("ALTER TABLE $t AUTO_INCREMENT = 1"); } catch (Throwable $e) {} }
}
$pdo->prepare("DELETE FROM users WHERE email LIKE '%@fixitdemo.local'")->execute();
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
$stD = $pdo->prepare('UPDATE offers SET stock = MAX(0, stock - ?) WHERE part_id = ? AND seller_id = ? AND cond = ?');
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
        if ($status !== 'cancelled') $stD->execute([$l['qty'], $of['part_id'], $of['seller_id'], $of['cond']]);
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
echo "DONE. Demo data ready — open /admin/ and sign in as the admin.\n";
echo $is_web ? '</pre>' : '';
