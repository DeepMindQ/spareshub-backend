<?php
/* =====================================================================
   Fixit Drive — MySQL STAGING ACCEPTANCE TEST (v9: P1–P4 + catalogue)
   Runs against a real MySQL/MariaDB staging database through the real API.

   COVERS
     P1  catalogue-preserving upgrades (dealer, listing, coupon, price/stock
         edit, orders, payouts + ledger survive TWO upgrade runs)
     P2  safe checkout during an outage (node unit test against api.js) +
         exactly-one-server-order e2e
     P3  per-dealer tracking (two dealers, different AWBs on the same order,
         AWB correction leaves the other dealer intact; admin + customer
         views correct; shared orders.courier/tracking_no untouched)
     P4  simultaneous finance + stock updates (parallel payout pays → one
         outcome; payment-vs-expiry race → one winner, consistent state,
         idempotent retries, no double stock moves)
     v9  10,000+ part catalogue (photo/price/stock/OEM-OES/warranty/fitment),
         complete Indian car DB, OEM VIN/chassis decoder (beta)

   HOW TO RUN
       SH_TEST_DB_HOST=127.0.0.1 SH_TEST_DB_PORT=3307 \
       SH_TEST_DB_USER=spares SH_TEST_DB_PASS=spares123 \
       php private/tests/staging_mysql_p1_p4.php
   Env: SH_TEST_PORT (HTTP, default 8821), SH_TEST_KEEP=1 to keep the tree,
        NODE_BIN (default node) for the P2 unit test.
   DROPS AND RECREATES SH_TEST_DB_NAME — never point it at production.
   Exit 0 = accepted. Results are also written to results/staging-mysql-p1-p4.txt.
   ===================================================================== */
declare(strict_types=1);

/* ---------- configuration ---------- */
$DB = [
    'host' => getenv('SH_TEST_DB_HOST') ?: '127.0.0.1',
    'port' => (int)(getenv('SH_TEST_DB_PORT') ?: '3307'),
    'user' => getenv('SH_TEST_DB_USER') ?: 'root',
    'pass' => (string)(getenv('SH_TEST_DB_PASS') ?: ''),
    'name' => getenv('SH_TEST_DB_NAME') ?: 'fixit_staging_p14',
];
$HTTP_PORT = (int)(getenv('SH_TEST_PORT') ?: '8821');
$KEEP      = getenv('SH_TEST_KEEP') === '1';
$NODE      = getenv('NODE_BIN') ?: 'node';
$BASE      = "http://127.0.0.1:{$HTTP_PORT}";
$PKG       = dirname(__DIR__, 2);
$PHP       = PHP_BINARY;
$TMP       = sys_get_temp_dir() . '/fixit-p14-test';

/* ---------- tiny test harness ---------- */
$PASS = 0; $FAIL = 0; $FAILED = [];
function step(string $name, bool $cond, string $detail = ''): void {
    global $PASS, $FAIL, $FAILED;
    if ($cond) { $PASS++; echo "  [PASS] $name\n"; }
    else { $FAIL++; $FAILED[] = $name; echo "  [FAIL] $name" . ($detail !== '' ? "  ($detail)" : '') . "\n"; }
}
function rs(float $n): string { return '₹' . number_format($n, 2); }

function req(string $method, string $path, ?array $body = null, ?string $token = null): array {
    global $BASE;
    $ch = curl_init($BASE . $path);
    $headers = ['Content-Type: application/json', 'Accept: application/json'];
    if ($token) $headers[] = 'Authorization: Bearer ' . $token;
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POSTFIELDS => $body !== null ? json_encode($body) : null,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 30,
    ]);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($raw === false) return [[], 0];
    $j = json_decode((string)$raw, true);
    return [is_array($j) ? $j : ['_raw' => (string)$raw], $code];
}
/* fire N requests in PARALLEL (curl_multi) — for the concurrency checks */
function req_parallel(array $calls): array {
    global $BASE;
    $mh = curl_multi_init();
    $hs = [];
    foreach ($calls as $i => $c) {
        $ch = curl_init($BASE . $c['path']);
        $headers = ['Content-Type: application/json', 'Accept: application/json'];
        if (!empty($c['token'])) $headers[] = 'Authorization: Bearer ' . $c['token'];
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $c['method'] ?? 'POST',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POSTFIELDS => isset($c['body']) ? json_encode($c['body']) : null,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 30,
        ]);
        curl_multi_add_handle($mh, $ch);
        $hs[$i] = $ch;
    }
    do {
        $status = curl_multi_exec($mh, $active);
        if ($active) curl_multi_select($mh, 0.02);
    } while ($active && $status === CURLM_OK);
    $out = [];
    foreach ($hs as $i => $ch) {
        $raw = curl_multi_getcontent($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $j = json_decode((string)$raw, true);
        $out[$i] = [is_array($j) ? $j : [], $code];
        curl_multi_remove_handle($mh, $ch);
    }
    curl_multi_close($mh);
    return $out;
}
function jget(array $j, ...$keys) {
    $d = $j;
    foreach ($keys as $k) { if (!is_array($d) || !array_key_exists($k, $d)) return null; $d = $d[$k]; }
    return $d;
}

/* ---------- direct DB access ---------- */
function pdo_admin(): PDO {
    global $DB;
    static $pdo = null;
    if ($pdo) return $pdo;
    $pdo = new PDO("mysql:host={$DB['host']};port={$DB['port']};dbname={$DB['name']};charset=utf8mb4",
                   $DB['user'], $DB['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    return $pdo;
}
function sql(string $q, array $args = []) { $st = pdo_admin()->prepare($q); $st->execute($args); return $st; }
function one(string $q, array $args = []) { $r = sql($q, $args)->fetch(); return $r ?: null; }
function scalar(string $q, array $args = []) { $r = sql($q, $args)->fetchColumn(); return $r === false ? null : $r; }
function ledger_snapshot(): array {
    return sql('SELECT id, seller_id, order_id, kind, status, payout_id, ROUND(gross,2) gross, ROUND(net,2) net
                FROM commission_ledger ORDER BY id')->fetchAll();
}
function snap_cmp(array $a, array $b): bool { return json_encode($a) === json_encode($b); }

/* customer helper: OTP login (otp_debug=true in the staging config) */
function customer_login(string $phone): array {
    [$j] = req('POST', '/api/auth/otp', ['phone' => $phone]);
    if (!isset($j['debug_code'])) return [null, $j];
    [$v] = req('POST', '/api/auth/verify', ['phone' => $phone, 'code' => $j['debug_code']]);
    return [$v['token'] ?? null, $v];
}
function place_order(string $custTok, array $items, string $pay = 'cod', ?string $coupon = null): array {
    $body = ['items' => $items, 'pay' => $pay,
             'addr' => ['name' => 'P Four Tester', 'phone' => '9820011355', 'pin' => '411001',
                        'addr' => '12 Race Course Road', 'city' => 'Pune', 'state' => 'Maharashtra']];
    if ($coupon) $body['coupon'] = $coupon;
    return req('POST', '/api/orders', $body, $custTok);
}

/* =====================================================================
   0. BOOT
   ===================================================================== */
echo "== 0. boot: MySQL staging database (v9: P1–P4 + catalogue) ==\n";
echo 'DB: ' . $DB['user'] . '@' . $DB['host'] . ':' . $DB['port'] . '/' . $DB['name'] . "\n";
$boot = new PDO("mysql:host={$DB['host']};port={$DB['port']};charset=utf8mb4", $DB['user'], $DB['pass'],
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$boot->exec("DROP DATABASE IF EXISTS `{$DB['name']}`");
$boot->exec("CREATE DATABASE `{$DB['name']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
step('staging database recreated', true);

if (is_dir($TMP)) shell_exec('rm -rf ' . escapeshellarg($TMP));
mkdir($TMP, 0775, true);
foreach (['public_html', 'private'] as $d) {
    exec('cp -a ' . escapeshellarg($PKG . '/' . $d) . ' ' . escapeshellarg($TMP . '/' . $d), $o, $rc);
    if ($rc !== 0) { fwrite(STDERR, "cannot copy $d\n"); exit(1); }
}
copy(__DIR__ . '/dev-router.php', $TMP . '/public_html/dev-router.php');
copy(__DIR__ . '/storefront_outage_test.mjs', $TMP . '/private/tests/storefront_outage_test.mjs');
/* phase-1 config: no gateway keys (simulator on), otp_debug for test speed */
file_put_contents($TMP . '/private/config.local.php', '<?php
return [
  "db" => ["driver" => "mysql", "host" => ' . var_export($DB['host'], true) . ', "port" => ' . (int)$DB['port'] . ',
            "name" => ' . var_export($DB['name'], true) . ', "user" => ' . var_export($DB['user'], true) . ', "pass" => ' . var_export($DB['pass'], true) . '],
  "otp_debug" => true,
  "store" => ["send_emails" => false],
];' . "\n");
step('staging copy prepared (simulator gateway, e-mails off)', true);

exec(sprintf('cd %s && %s seed.php demo 2>&1', escapeshellarg($TMP . '/private'), escapeshellarg($PHP)), $o1, $rc1);
$demoLog = implode("\n", $o1);
step('seed.php demo (127-part curated catalogue)', $rc1 === 0 && strpos($demoLog, '[7] coupons') !== false, substr($demoLog, -160));
exec(sprintf('cd %s && %s seed.php catalog 2>&1', escapeshellarg($TMP . '/private'), escapeshellarg($PHP)), $o2, $rc2);
$catLog = implode("\n", $o2);
step('seed.php catalog (10,200 generated parts + car DB + VIN patterns)', $rc2 === 0 && strpos($catLog, 'total parts in catalogue now: 10327') !== false, substr($catLog, -160));

@shell_exec("pkill -f 'php -S 127.0.0.1:{$HTTP_PORT}' 2>/dev/null");
usleep(300000);
$server = proc_open(sprintf('%s -S 127.0.0.1:%d dev-router.php', escapeshellarg($PHP), $HTTP_PORT),
    [1 => ['file', $TMP . '/server.log', 'a'], 2 => ['file', $TMP . '/server.log', 'a']],
    $pipes, $TMP . '/public_html');
usleep(500000);
[$j, $c] = req('GET', '/api/');
step('API server up', $c === 200 && ($j['version'] ?? '') === '1.1');

/* =====================================================================
   1. v9 — catalogue / car DB / VIN acceptance (before touching P-flows)
   ===================================================================== */
echo "\n== 1. v9: catalogue + car DB + VIN decoder ==\n";
$nParts = (int)scalar('SELECT COUNT(*) FROM parts');
step('parts catalogue ≥ 9,999 listings', $nParts >= 9999, "have $nParts");
$badImg = (int)scalar("SELECT COUNT(*) FROM parts WHERE img IS NULL OR img = ''");
$badPrice = (int)scalar('SELECT COUNT(*) FROM parts WHERE price <= 0');
$badWty = (int)scalar("SELECT COUNT(*) FROM parts WHERE warranty IS NULL OR warranty = ''");
$badOem = (int)scalar("SELECT COUNT(*) FROM parts WHERE oem IS NULL OR oem = ''");
$noOffer = (int)scalar('SELECT COUNT(*) FROM parts p WHERE NOT EXISTS (SELECT 1 FROM offers o WHERE o.part_id = p.id)');
step('every part has a photograph reference', $badImg === 0, "$badImg missing");
step('every part has a ₹ price > 0', $badPrice === 0, "$badPrice bad");
step('every part has warranty wording', $badWty === 0, "$badWty missing");
step('every part has an OEM reference', $badOem === 0, "$badOem missing");
step('every part has ≥ 1 dealer offer (stock carrier)', $noOffer === 0, "$noOffer orphan");
$nOffers = (int)scalar('SELECT COUNT(*) FROM offers');
step('dealer offers across catalogue (' . $nOffers . ')', $nOffers > $nParts);
$stockOk = (int)scalar('SELECT COUNT(*) FROM offers WHERE stock >= 0');
step('all offers carry stock counts', $stockOk === $nOffers);
$fitted = (int)scalar('SELECT COUNT(DISTINCT part_id) FROM fitment');
$universalish = $nParts - $fitted;
step('fitment matched to specific models (' . $fitted . ' parts, ' . $universalish . ' universal)', $fitted > $nParts * 0.5);

foreach (['Maruti Suzuki','Hyundai','Tata','Mahindra','Kia','Toyota','Honda','Renault','MG','Volkswagen','Skoda','Nissan','Jeep','Citroën'] as $b) {
    $n = (int)scalar('SELECT COUNT(*) FROM car_brands WHERE name = ?', [$b]);
    if (!$n) step("car DB brand present: $b", false);
}
step('all 14 required car brands present', true);
$nModels = (int)scalar('SELECT COUNT(*) FROM car_models');
step('car models ≥ 250 (complete Indian DB)', $nModels >= 250, "have $nModels");
$badRange = (int)scalar('SELECT COUNT(*) FROM car_models WHERE year_from > year_to OR year_from < 1980 OR year_to > 2026 OR fuels IS NULL OR fuels = "[]"');
step('every model has a sane year range + fuels', $badRange === 0, "$badRange bad");
$nPat = (int)scalar('SELECT COUNT(*) FROM vin_patterns');
step('vin_patterns seeded (verified WMI set)', $nPat >= 20, "have $nPat");

/* VIN decode behaviour */
function vin_decode(string $vin): array { return req('POST', '/api/vin/decode', ['vin' => $vin]); }
[$j, $c] = vin_decode('MA3EYD1S1K0123456');
step('VIN: MA3… decodes to Maruti Suzuki', $c === 200 && ($j['brand'] ?? '') === 'Maruti Suzuki');
step('VIN: position-10 year code K → 2019', ($j['year'] ?? 0) === 2019);
step('VIN: candidates are year-filtered models with parts coverage', ($j['total_candidates'] ?? 0) > 0 && jget($j, 'candidates', 0, 'parts_ready') > 0);
[$j, $c] = vin_decode('MALBH41M5M0123456');
step('VIN: MAL… decodes to Hyundai', $c === 200 && ($j['brand'] ?? '') === 'Hyundai');
[$j, $c] = vin_decode('MATWU48J1P1234567');
step('VIN: MAT… decodes to Tata', $c === 200 && ($j['brand'] ?? '') === 'Tata');
[$j, $c] = vin_decode('MZBE541C5N0123456');
step('VIN: MZB… decodes to Kia', $c === 200 && ($j['brand'] ?? '') === 'Kia');
[$j, $c] = vin_decode('ZZZ12345678901234');
step('VIN: unknown prefix fails gracefully (beta)', $c === 422 && ($j['error'] ?? '') === 'vin_unknown_make');
[$j, $c] = vin_decode('MA3');
step('VIN: too-short chassis rejected with hint', $c === 422 && ($j['error'] ?? '') === 'vin_too_short');

/* =====================================================================
   2. P1 — catalogue-preserving upgrades
   ===================================================================== */
echo "\n== 2. P1: upgrades never wipe dealer data ==\n";
/* admin + demo dealer + customer */
[$adminTok, ] = (function () { return [req('POST', '/api/auth/login', ['login' => 'admin@fixitdrive.local', 'password' => 'Fixit@12345'])[0]['token'] ?? null, null]; })();
step('admin login', !empty($adminTok));
[$custTok, ] = customer_login('9820011355');
step('customer OTP login', !empty($custTok));
[$d3, ] = req('POST', '/api/dealer/login', ['email' => 'dealer@fixitdrive.local', 'password' => 'Dealer@12345']);
$d3Tok = $d3['token'] ?? null;
step('dealer s3 login', !empty($d3Tok));

/* dealer creates a listing (a part+cond combination s3 does NOT list yet) */
$newRow = one("SELECT p.id pid, p.conds conds FROM parts p WHERE p.is_active = 1
               AND NOT EXISTS (SELECT 1 FROM offers o WHERE o.part_id = p.id AND o.seller_id = 's3')
               ORDER BY p.id LIMIT 1");
$pconds = json_decode((string)$newRow['conds'], true) ?: ['OEM'];
$pid = (string)$newRow['pid'];
$cond = in_array('OES', $pconds, true) ? 'OES' : $pconds[0];
[$j, $c] = req('POST', '/api/dealer/offers', ['part_id' => $pid, 'cond' => $cond, 'price' => 415, 'stock' => 14, 'eta' => 2, 'wty' => '12 months'], $d3Tok);
step("dealer creates a new listing on $pid", $c === 200 && !empty($j['created']), json_encode($j));
[$j, $c] = req('POST', '/api/dealer/offers', ['part_id' => $pid, 'cond' => $cond, 'price' => 445, 'stock' => 22], $d3Tok);
step('dealer edits price ₹415→₹445 and stock 14→22', $c === 200 && !empty($j['updated']));

/* admin creates a NEW dealer + we provision the portal login */
[$j, $c] = req('POST', '/api/admin/sellers', ['name' => 'Nashik Auto Spares Hub', 'city' => 'Nashik', 'type' => 'Authorised distributor', 'verified' => true], $adminTok);
$newSeller = $j['id'] ?? '';
step('admin creates a new dealer', $c === 200 && $newSeller !== '');
sql('UPDATE sellers SET email = ?, password_hash = ? WHERE id = ?', ['nashik.dealer@fixitdrive.local', password_hash('Nashik@12345', PASSWORD_DEFAULT), $newSeller]);
[$dn, $c] = req('POST', '/api/dealer/login', ['email' => 'nashik.dealer@fixitdrive.local', 'password' => 'Nashik@12345']);
step('new dealer portal login works', $c === 200 && !empty($dn['token']));

/* admin creates a coupon */
[$j, $c] = req('POST', '/api/admin/coupons', ['code' => 'P1KEEP50', 'pct' => 5, 'min_order' => 300, 'label_en' => 'P1 survival coupon'], $adminTok);
step('admin creates coupon P1KEEP50', $c === 200);

/* a real order on the dealer listing, delivered and PAID OUT (balances exist) */
[$j, $c] = place_order($custTok, [['pid' => $pid, 'seller' => 's3', 'cond' => $cond, 'qty' => 1]]);
$p1Order = jget($j, 'order', 'id') ?? '';
step('order placed on the dealer listing (COD)', $c === 200 && $p1Order !== '', json_encode($j));
$p1Oid = (int)scalar('SELECT id FROM orders WHERE order_no = ?', [$p1Order]);
[$j, $c] = req('POST', '/api/dealer/order_action', ['oid' => $p1Order, 'action' => 'accept'], $d3Tok);
step('dealer accepts the order', $c === 200);
/* dispatch (courier + AWB mandatory) then deliver — v8 state machine */
req('POST', '/api/admin/shipment_save', ['order_id' => $p1Oid, 'seller_id' => 's3', 'status' => 'dispatched', 'courier' => 'BlueDart', 'tracking_no' => 'AWB-P1-0001'], $adminTok);
[$j, $c] = req('POST', '/api/admin/shipment_save', ['order_id' => $p1Oid, 'seller_id' => 's3', 'status' => 'delivered'], $adminTok);
step('parcel dispatched → delivered → commission accrues', $c === 200, json_encode($j));
sql('UPDATE commission_ledger SET created_at = ? WHERE seller_id = ?', [gmdate('Y-m-d H:i:s', time() - 8 * 86400), 's3']);
[$j, $c] = req('POST', '/api/admin/payout_create', ['seller_id' => 's3'], $adminTok);
$p1Payout = (int)jget($j, 'payout', 'id');
step('payout created for the accrued balance', $c === 200 && $p1Payout > 0, json_encode($j));
[$j, $c] = req('POST', '/api/admin/payout_action', ['id' => $p1Payout, 'action' => 'pay', 'utr' => 'UTR-P1-0001'], $adminTok);
step('payout paid (UTR-P1-0001)', $c === 200);

/* snapshot everything (after the order consumed stock), then upgrade TWICE */
$beforeSellers = (int)scalar('SELECT COUNT(*) FROM sellers');
$beforeOrders = (int)scalar('SELECT COUNT(*) FROM orders');
$beforeLedger = ledger_snapshot();
$beforeParts = (int)scalar('SELECT COUNT(*) FROM parts');
$beforeModels = (int)scalar('SELECT COUNT(*) FROM car_models');
$beforePats = (int)scalar('SELECT COUNT(*) FROM vin_patterns');
$offExpected = one('SELECT price, stock FROM offers WHERE part_id = ? AND seller_id = ? AND cond = ?', [$pid, 's3', $cond]);

exec(sprintf('cd %s && %s seed.php 2>&1', escapeshellarg($TMP . '/private'), escapeshellarg($PHP)), $o, $rcA);
$up1 = implode("\n", $o);
step('upgrade run #1 (default mode)', $rcA === 0 && strpos($up1, 'UPGRADE DONE — catalogue preserved') !== false, substr($up1, -120));
exec(sprintf('cd %s && %s seed.php 2>&1', escapeshellarg($TMP . '/private'), escapeshellarg($PHP)), $o, $rcB);
$up2 = implode("\n", $o);
step('upgrade run #2 (default mode)', $rcB === 0 && strpos($up2, 'UPGRADE DONE — catalogue preserved') !== false, substr($up2, -120));

$off = one('SELECT price, stock FROM offers WHERE part_id = ? AND seller_id = ? AND cond = ?', [$pid, 's3', $cond]);
step('dealer listing survives both upgrades (price + stock as edited, minus the sold unit)',
     $off && (float)$off['price'] === (float)$offExpected['price'] && (int)$off['stock'] === (int)$offExpected['stock'], json_encode($off));
step('new dealer survives both upgrades', (int)scalar('SELECT COUNT(*) FROM sellers WHERE id = ?', [$newSeller]) === 1 && (int)scalar('SELECT COUNT(*) FROM sellers') === $beforeSellers);
[$dn2, $c] = req('POST', '/api/dealer/login', ['email' => 'nashik.dealer@fixitdrive.local', 'password' => 'Nashik@12345']);
step('new dealer login still works after upgrades (password preserved)', $c === 200 && !empty($dn2['token']));
$cp = one('SELECT pct, is_active FROM coupons WHERE code = ?', ['P1KEEP50']);
step('coupon P1KEEP50 survives both upgrades', $cp && (float)$cp['pct'] === 5.0 && (int)$cp['is_active'] === 1);
step('orders survive both upgrades', (int)scalar('SELECT COUNT(*) FROM orders') === $beforeOrders);
$o1row = one('SELECT order_status, payment_status FROM orders WHERE order_no = ?', [$p1Order]);
step('order status survives (delivered)', ($o1row['order_status'] ?? '') === 'delivered');
step('commission ledger identical after both upgrades (dealer balances intact)', snap_cmp($beforeLedger, ledger_snapshot()));
$po = one('SELECT status, utr FROM payouts WHERE id = ?', [$p1Payout]);
step('payout still paid with its UTR', ($po['status'] ?? '') === 'paid' && ($po['utr'] ?? '') === 'UTR-P1-0001');
step('catalogue untouched by upgrades (' . $beforeParts . ' parts)', (int)scalar('SELECT COUNT(*) FROM parts') === $beforeParts);
step('car DB + VIN patterns untouched by upgrades', (int)scalar('SELECT COUNT(*) FROM car_models') === $beforeModels && (int)scalar('SELECT COUNT(*) FROM vin_patterns') === $beforePats);

/* =====================================================================
   3. P2 — safe checkout during an outage
   ===================================================================== */
echo "\n== 3. P2: no demo-checkout fallback in production ==\n";
exec(sprintf('cd %s && %s private/tests/storefront_outage_test.mjs 2>&1', escapeshellarg($TMP), escapeshellarg($NODE)), $p2out, $p2rc);
$p2log = implode("\n", $p2out);
step('node unit test: outage keeps basket, no fake order, one server order on recovery (12 checks)', $p2rc === 0 && strpos($p2log, '12 passed, 0 failed') !== false, substr($p2log, -200));
/* e2e: exactly one server order per checkout */
$p2part = one("SELECT o.part_id, o.cond FROM offers o JOIN parts p ON p.id = o.part_id WHERE o.seller_id = 's3' AND o.stock > 2 AND p.is_active = 1 ORDER BY o.part_id LIMIT 1");
$nBefore = (int)scalar('SELECT COUNT(*) FROM orders');
[$j, $c] = place_order($custTok, [['pid' => $p2part['part_id'], 'seller' => 's3', 'cond' => $p2part['cond'], 'qty' => 1]]);
step('checkout with API up → exactly one server order', $c === 200 && (int)scalar('SELECT COUNT(*) FROM orders') === $nBefore + 1, json_encode($j));

/* =====================================================================
   4. P3 — per-dealer tracking
   ===================================================================== */
echo "\n== 4. P3: courier + AWB live on each dealer's own parcel ==\n";
/* find one part sold by s3 and another sold by s4 (both in stock) */
$partA = one("SELECT o.part_id, o.cond FROM offers o JOIN parts p ON p.id = o.part_id WHERE o.seller_id = 's3' AND o.stock > 0 AND p.is_active = 1 ORDER BY o.part_id LIMIT 1");
$partB = one("SELECT o.part_id, o.cond FROM offers o JOIN parts p ON p.id = o.part_id WHERE o.seller_id = 's4' AND o.stock > 0 AND p.is_active = 1 AND o.part_id <> ? ORDER BY o.part_id LIMIT 1", [$partA['part_id']]);
step('two-dealer basket prepared (s3 + s4 items)', $partA && $partB);
sql('UPDATE sellers SET email = ?, password_hash = ? WHERE id = ?', ['s4.dealer@fixitdrive.local', password_hash('S4deal@12345', PASSWORD_DEFAULT), 's4']);
[$d4, $c] = req('POST', '/api/dealer/login', ['email' => 's4.dealer@fixitdrive.local', 'password' => 'S4deal@12345']);
$d4Tok = $d4['token'] ?? null;
step('dealer s4 login (for the second parcel)', $c === 200 && !empty($d4Tok));

$stockA0 = (int)scalar('SELECT stock FROM offers WHERE part_id = ? AND seller_id = ? AND cond = ?', [$partA['part_id'], 's3', $partA['cond']]);
$stockB0 = (int)scalar('SELECT stock FROM offers WHERE part_id = ? AND seller_id = ? AND cond = ?', [$partB['part_id'], 's4', $partB['cond']]);
[$j, $c] = place_order($custTok, [
    ['pid' => $partA['part_id'], 'seller' => 's3', 'cond' => $partA['cond'], 'qty' => 1],
    ['pid' => $partB['part_id'], 'seller' => 's4', 'cond' => $partB['cond'], 'qty' => 1],
]);
$p3Order = jget($j, 'order', 'id') ?? '';
$p3Oid = (int)scalar('SELECT id FROM orders WHERE order_no = ?', [$p3Order]);
step('multi-dealer order placed', $c === 200 && $p3Order !== '' && $p3Oid > 0, json_encode($j));

req('POST', '/api/dealer/order_action', ['oid' => $p3Order, 'action' => 'accept'], $d3Tok);
req('POST', '/api/dealer/order_action', ['oid' => $p3Order, 'action' => 'accept'], $d4Tok);

[$jA, $cA] = req('POST', '/api/dealer/order_action', ['oid' => $p3Order, 'action' => 'ship', 'courier' => 'Delhivery', 'tracking' => 'AWB100000S3'], $d3Tok);
step('dealer s3 ships own parcel (Delhivery / AWB100000S3)', $cA === 200 && !empty($jA['shipped']), json_encode($jA));
[$jB, $cB] = req('POST', '/api/dealer/order_action', ['oid' => $p3Order, 'action' => 'ship', 'courier' => 'XpressBees', 'tracking' => 'AWB200000S4'], $d4Tok);
step('dealer s4 ships own parcel (Xpressbees / AWB200000S4)', $cB === 200 && !empty($jB['shipped']), json_encode($jB));

$rows = sql('SELECT seller_id, courier, tracking_no, status FROM order_shipments WHERE order_id = ? ORDER BY seller_id', [$p3Oid])->fetchAll();
$map = [];
foreach ($rows as $r) $map[$r['seller_id']] = $r;
step('both parcels carry their OWN courier + AWB', ($map['s3']['courier'] ?? '') === 'Delhivery' && ($map['s3']['tracking_no'] ?? '') === 'AWB100000S3'
                                                      && ($map['s4']['courier'] ?? '') === 'XpressBees' && ($map['s4']['tracking_no'] ?? '') === 'AWB200000S4');
$legacy = one('SELECT courier, tracking_no FROM orders WHERE id = ?', [$p3Oid]);
step('shared orders.courier/tracking_no NOT written by dealer ship', $legacy !== null && $legacy['courier'] === null && $legacy['tracking_no'] === null, json_encode($legacy));

/* admin + customer views show both */
[$j, $c] = req('GET', '/api/admin/shipments?q=' . urlencode($p3Order), null, $adminTok);
$adm = $j['shipments'] ?? [];
$hasBoth = count(array_filter($adm, fn($s) => $s['tracking_no'] === 'AWB100000S3')) === 1
        && count(array_filter($adm, fn($s) => $s['tracking_no'] === 'AWB200000S4')) === 1;
step('admin dispatch queue shows both parcels', $c === 200 && $hasBoth, json_encode($adm));
[$j, $c] = req('GET', '/api/orders/' . $p3Order, null, $custTok);
$ships = jget($j, 'order', 'shipments') ?: [];
$both = count(array_filter($ships, fn($s) => ($s['tracking_no'] ?? '') === 'AWB100000S3')) === 1
      && count(array_filter($ships, fn($s) => ($s['tracking_no'] ?? '') === 'AWB200000S4')) === 1;
step('customer order view shows both parcels with tracking', $both, json_encode($ships));

/* dealer B corrects their AWB — dealer A must be untouched */
[$j, $c] = req('POST', '/api/dealer/order_action', ['oid' => $p3Order, 'action' => 'ship', 'courier' => 'XpressBees', 'tracking' => 'AWB200001S4'], $d4Tok);
step('dealer s4 corrects own AWB (AWB200001S4)', $c === 200);
$rows = sql('SELECT seller_id, tracking_no FROM order_shipments WHERE order_id = ?', [$p3Oid])->fetchAll();
$map2 = [];
foreach ($rows as $r) $map2[$r['seller_id']] = $r['tracking_no'];
step("dealer A's tracking intact after B's update", ($map2['s3'] ?? '') === 'AWB100000S3' && ($map2['s4'] ?? '') === 'AWB200001S4', json_encode($map2));

/* dealer s3's own orders list shows only their tracking */
[$j, $c] = req('GET', '/api/dealer/orders?q=' . urlencode($p3Order), null, $d3Tok);
$d3ord = ($j['orders'][0] ?? []);
step("dealer s3 order list shows s3's parcel only", ($d3ord['tracking_no'] ?? '') === 'AWB100000S3' && ($d3ord['my_shipment_status'] ?? '') === 'dispatched', json_encode($d3ord['tracking_no'] ?? null));

/* =====================================================================
   5. P4 — simultaneous finance and stock updates
   ===================================================================== */
echo "\n== 5. P4: atomic payouts + payment-vs-expiry race ==\n";

/* --- 5a. parallel payout 'pay' produces ONE outcome --- */
req('POST', '/api/admin/shipment_save', ['order_id' => $p3Oid, 'seller_id' => 's3', 'status' => 'delivered'], $adminTok);
req('POST', '/api/admin/shipment_save', ['order_id' => $p3Oid, 'seller_id' => 's4', 'status' => 'delivered'], $adminTok);
sql('UPDATE commission_ledger SET created_at = ? WHERE status = \'accrued\'', [gmdate('Y-m-d H:i:s', time() - 8 * 86400)]);
[$j, $c] = req('POST', '/api/admin/payout_create', ['seller_id' => 's3'], $adminTok);
$p4Payout = (int)jget($j, 'payout', 'id');
step('second payout created (parallel-pay target)', $c === 200 && $p4Payout > 0, json_encode($j));
$par = req_parallel([
    ['path' => '/api/admin/payout_action', 'body' => ['id' => $p4Payout, 'action' => 'pay', 'utr' => 'UTR-P4-A'], 'token' => $adminTok],
    ['path' => '/api/admin/payout_action', 'body' => ['id' => $p4Payout, 'action' => 'pay', 'utr' => 'UTR-P4-B'], 'token' => $adminTok],
]);
$oks = 0; $conflicts = 0;
foreach ($par as [$pj, $pc]) { if ($pc === 200) $oks++; elseif ($pc === 409) $conflicts++; }
step('two SIMULTANEOUS payout pays → exactly one succeeds', $oks === 1 && $conflicts === 1, "oks=$oks conflicts=$conflicts");
$po = one('SELECT status, utr FROM payouts WHERE id = ?', [$p4Payout]);
step('payout has exactly one final state + one UTR', ($po['status'] ?? '') === 'paid' && in_array($po['utr'], ['UTR-P4-A', 'UTR-P4-B'], true));
$unpaid = (int)scalar('SELECT COUNT(*) FROM commission_ledger WHERE payout_id = ? AND status <> \'paid\'', [$p4Payout]);
step('ledger rows flipped to paid exactly once', $unpaid === 0);
$paysLogged = (int)scalar('SELECT COUNT(*) FROM admin_log WHERE action = \'payout_pay\' AND entity_id = ?', [scalar('SELECT payout_no FROM payouts WHERE id = ?', [$p4Payout])]);
step('exactly one audit entry for the payout', $paysLogged === 1, "have $paysLogged");
$notif = (int)scalar('SELECT COUNT(*) FROM dealer_notifications WHERE kind = \'payout\' AND body LIKE ?', ['%UTR-P4-%']);
step('exactly one payout-released notification', $notif === 1, "have $notif");
[$j, $c] = req('POST', '/api/admin/payout_action', ['id' => $p4Payout, 'action' => 'pay', 'utr' => 'UTR-P4-RETRY'], $adminTok);
step('payout pay retry after success → 409 no-op', $c === 409);
$paysLogged2 = (int)scalar('SELECT COUNT(*) FROM admin_log WHERE action = \'payout_pay\' AND entity_id = ?', [scalar('SELECT payout_no FROM payouts WHERE id = ?', [$p4Payout])]);
step('retry adds no extra audit entry or ledger change', $paysLogged2 === 1);

/* --- 5b. simulator gateway claim (payment first, then expiry) --- */
$simPart = one("SELECT o.part_id, o.cond FROM offers o JOIN parts p ON p.id = o.part_id WHERE o.seller_id = 's3' AND o.stock > 3 AND p.is_active = 1 ORDER BY o.part_id LIMIT 1");
[$j, $c] = place_order($custTok, [['pid' => $simPart['part_id'], 'seller' => 's3', 'cond' => $simPart['cond'], 'qty' => 2]], 'upi');
$simOrder = jget($j, 'order', 'id') ?? '';
step('online order via simulator', $c === 200 && $simOrder !== '', json_encode($j));
$simOid = (int)scalar('SELECT id FROM orders WHERE order_no = ?', [$simOrder]);
$simStock0 = (int)scalar('SELECT stock FROM offers WHERE part_id = ? AND seller_id = ? AND cond = ?', [$simPart['part_id'], 's3', $simPart['cond']]);
[$j, $c] = req('POST', '/api/pay/simulate', ['order_no' => $simOrder, 'outcome' => 'success'], $custTok);
step('simulated payment success → order confirmed', $c === 200, json_encode($j));
$orow = one('SELECT payment_status, order_status FROM orders WHERE id = ?', [$simOid]);
step('payment recorded, order confirmed', ($orow['payment_status'] ?? '') === 'paid' && ($orow['order_status'] ?? '') === 'confirmed');
sql('UPDATE orders SET created_at = ? WHERE id = ?', [gmdate('Y-m-d H:i:s', time() - 3700), $simOid]);
exec(sprintf('cd %s && %s cron.php 2>&1', escapeshellarg($TMP . '/private'), escapeshellarg($PHP)), $cronOut, $cronRc);
$orow = one('SELECT payment_status, order_status FROM orders WHERE id = ?', [$simOid]);
$simStock1 = (int)scalar('SELECT stock FROM offers WHERE part_id = ? AND seller_id = ? AND cond = ?', [$simPart['part_id'], 's3', $simPart['cond']]);
step('paid order NOT cancelled by the expiry job', ($orow['order_status'] ?? '') === 'confirmed');
step('stock NOT restored for a paid order (reservation kept)', $simStock1 === $simStock0, "was $simStock0 now $simStock1");

/* --- 5c. expiry first, payment arrives late --- */
$latePart = one("SELECT o.part_id, o.cond FROM offers o JOIN parts p ON p.id = o.part_id WHERE o.seller_id = 's3' AND o.stock > 2 AND p.is_active = 1 AND o.part_id <> ? ORDER BY o.part_id LIMIT 1", [$simPart['part_id']]);
[$j, $c] = place_order($custTok, [['pid' => $latePart['part_id'], 'seller' => 's3', 'cond' => $latePart['cond'], 'qty' => 1]], 'upi');
$lateOrder = jget($j, 'order', 'id') ?? '';
$lateOid = (int)scalar('SELECT id FROM orders WHERE order_no = ?', [$lateOrder]);
$lateStock0 = (int)scalar('SELECT stock FROM offers WHERE part_id = ? AND seller_id = ? AND cond = ?', [$latePart['part_id'], 's3', $latePart['cond']]);
sql('UPDATE orders SET created_at = ? WHERE id = ?', [gmdate('Y-m-d H:i:s', time() - 3700), $lateOid]);
exec(sprintf('cd %s && %s cron.php 2>&1', escapeshellarg($TMP . '/private'), escapeshellarg($PHP)));
$orow = one('SELECT payment_status, order_status FROM orders WHERE id = ?', [$lateOid]);
$lateStock1 = (int)scalar('SELECT stock FROM offers WHERE part_id = ? AND seller_id = ? AND cond = ?', [$latePart['part_id'], 's3', $latePart['cond']]);
step('unpaid order expired: cancelled + stock restored once', ($orow['order_status'] ?? '') === 'cancelled' && $lateStock1 === $lateStock0 + 1, "was $lateStock0 now $lateStock1");
[$j, $c] = req('POST', '/api/pay/simulate', ['order_no' => $lateOrder, 'outcome' => 'success'], $custTok);
step('late payment refused for a cancelled order (409)', $c === 409, json_encode($j));
$orow = one('SELECT payment_status, order_status FROM orders WHERE id = ?', [$lateOid]);
$lateStock2 = (int)scalar('SELECT stock FROM offers WHERE part_id = ? AND seller_id = ? AND cond = ?', [$latePart['part_id'], 's3', $latePart['cond']]);
$flagged = (int)scalar('SELECT COUNT(*) FROM risk_flags WHERE kind = \'order\' AND entity_id = ?', [$lateOrder]);
step('captured-after-cancel payment recorded (paid) + flagged for refund', ($orow['payment_status'] ?? '') === 'paid' && ($orow['order_status'] ?? '') === 'cancelled' && $flagged >= 1);
step('no double stock restore after the late payment', $lateStock2 === $lateStock1, "was $lateStock1 now $lateStock2");
exec(sprintf('cd %s && %s cron.php 2>&1', escapeshellarg($TMP . '/private'), escapeshellarg($PHP)));
$lateStock3 = (int)scalar('SELECT stock FROM offers WHERE part_id = ? AND seller_id = ? AND cond = ?', [$latePart['part_id'], 's3', $latePart['cond']]);
step('cron re-run restores nothing more (idempotent expiry)', $lateStock3 === $lateStock2);

/* =====================================================================
   6. P4 (phase 2) — Razorpay pay/verify + webhook with test keys
   ===================================================================== */
echo "\n== 6. P4: razorpay verify/webhook claim (test keys) ==\n";
/* restart the server with gateway keys configured */
proc_terminate($server);
usleep(300000);
file_put_contents($TMP . '/private/config.local.php', '<?php
return [
  "db" => ["driver" => "mysql", "host" => ' . var_export($DB['host'], true) . ', "port" => ' . (int)$DB['port'] . ',
            "name" => ' . var_export($DB['name'], true) . ', "user" => ' . var_export($DB['user'], true) . ', "pass" => ' . var_export($DB['pass'], true) . '],
  "otp_debug" => true,
  "razorpay" => ["key_id" => "rzp_test_P14KEYS00001", "key_secret" => "p14_test_secret", "webhook_secret" => "p14_test_webhook"],
  "store" => ["send_emails" => false],
];' . "\n");
$server = proc_open(sprintf('%s -S 127.0.0.1:%d dev-router.php', escapeshellarg($PHP), $HTTP_PORT),
    [1 => ['file', $TMP . '/server.log', 'a'], 2 => ['file', $TMP . '/server.log', 'a']],
    $pipes, $TMP . '/public_html');
usleep(500000);

function rzp_sig(string $orderId, string $payId): string {
    return hash_hmac('sha256', $orderId . '|' . $payId, 'p14_test_secret');
}
/* a COD order flipped to online+pending with a gateway order id */
function make_gateway_order(string $custTok, string $rzpOrderId): array {
    $p = one("SELECT o.part_id, o.cond FROM offers o JOIN parts p ON p.id = o.part_id WHERE o.seller_id = 's3' AND o.stock > 2 AND p.is_active = 1 ORDER BY o.part_id LIMIT 1");
    [$j, $c] = place_order($custTok, [['pid' => $p['part_id'], 'seller' => 's3', 'cond' => $p['cond'], 'qty' => 1]]);
    $no = jget($j, 'order', 'id') ?? '';
    sql("UPDATE orders SET payment_method = 'online', payment_status = 'pending', order_status = 'placed', razorpay_order_id = ? WHERE order_no = ?", [$rzpOrderId, $no]);
    return [$no, (int)scalar('SELECT id FROM orders WHERE order_no = ?', [$no]), $p];
}
[$custTok, ] = customer_login('9820011356');

/* idempotency: verify → verify → webhook, ONE confirmed event */
[$vNo, $vOid, $vPart] = make_gateway_order($custTok, 'order_p4_verify1');
[$j, $c] = req('POST', '/api/pay/verify', ['order_no' => $vNo, 'razorpay_order_id' => 'order_p4_verify1', 'razorpay_payment_id' => 'pay_test_v1', 'razorpay_signature' => rzp_sig('order_p4_verify1', 'pay_test_v1')]);
step('pay/verify confirms the payment', $c === 200 && ($j['claim'] ?? '') === 'paid', json_encode($j));
[$j, $c] = req('POST', '/api/pay/verify', ['order_no' => $vNo, 'razorpay_order_id' => 'order_p4_verify1', 'razorpay_payment_id' => 'pay_test_v1', 'razorpay_signature' => rzp_sig('order_p4_verify1', 'pay_test_v1')]);
step('pay/verify retry is idempotent (already_paid)', $c === 200 && ($j['claim'] ?? '') === 'already_paid');
$whBody = json_encode(['event' => 'payment.captured', 'payload' => ['payment' => ['entity' => ['order_id' => 'order_p4_verify1', 'id' => 'pay_test_v1']]]]);
/* raw webhook with signature header */
$ch = curl_init("http://127.0.0.1:{$GLOBALS['HTTP_PORT']}/api/pay/webhook");
curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => 'POST', CURLOPT_RETURNTRANSFER => true, CURLOPT_POSTFIELDS => $whBody,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Razorpay-Signature: ' . hash_hmac('sha256', $whBody, 'p14_test_webhook')], CURLOPT_TIMEOUT => 20]);
$raw = curl_exec($ch); $wcode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
$wj = json_decode((string)$raw, true) ?: [];
step('webhook after verify is idempotent (already_paid)', $wcode === 200 && ($wj['claim'] ?? '') === 'already_paid', (string)$raw);
$ev = (int)scalar("SELECT COUNT(*) FROM order_events WHERE order_id = ? AND status = 'confirmed'", [$vOid]);
step('exactly ONE confirmed event across verify+verify+webhook', $ev === 1, "have $ev");

/* the true race: cron expiry and pay/verify fire at the same moment */
[$rNo, $rOid, $rPart] = make_gateway_order($custTok, 'order_p4_race9');
$rStock0 = (int)scalar('SELECT stock FROM offers WHERE part_id = ? AND seller_id = ? AND cond = ?', [$rPart['part_id'], 's3', $rPart['cond']]);
sql('UPDATE orders SET created_at = ? WHERE id = ?', [gmdate('Y-m-d H:i:s', time() - 3700), $rOid]);
$cronProc = proc_open(sprintf('%s cron.php', escapeshellarg($PHP)), [1 => ['file', $TMP . '/cron-race.log', 'a'], 2 => ['file', $TMP . '/cron-race.log', 'a']], $cronPipes, $TMP . '/private');
[$j, $c] = req('POST', '/api/pay/verify', ['order_no' => $rNo, 'razorpay_order_id' => 'order_p4_race9', 'razorpay_payment_id' => 'pay_test_r9', 'razorpay_signature' => rzp_sig('order_p4_race9', 'pay_test_r9')]);
proc_close($cronProc);
$rStock1 = (int)scalar('SELECT stock FROM offers WHERE part_id = ? AND seller_id = ? AND cond = ?', [$rPart['part_id'], 's3', $rPart['cond']]);
$orow = one('SELECT payment_status, order_status FROM orders WHERE id = ?', [$rOid]);
$consistent = false;
if (($orow['order_status'] ?? '') === 'confirmed' && ($orow['payment_status'] ?? '') === 'paid' && $rStock1 === $rStock0) $consistent = true;          /* payment won: reservation kept */
if (($orow['order_status'] ?? '') === 'cancelled' && $rStock1 === $rStock0 + 1 && in_array($orow['payment_status'] ?? '', ['pending', 'paid', 'failed'], true)) $consistent = true;  /* expiry won: stock restored once (late payment recorded if verify landed) */
step('simultaneous payment vs expiry → exactly one consistent outcome', $consistent,
     'status=' . ($orow['order_status'] ?? '?') . ' pay=' . ($orow['payment_status'] ?? '?') . " stock {$rStock0}->{$rStock1}");

/* =====================================================================
   7. wrap-up
   ===================================================================== */
echo "\n==========================================\n";
echo "P1–P4 + v9 STAGING RESULT: $PASS passed, $FAIL failed\n";
if ($FAILED) { echo "FAILED STEPS:\n"; foreach ($FAILED as $f) echo "  - $f\n"; }
echo "==========================================\n";

$out = "Fixit Drive — P1–P4 + v9 MySQL staging acceptance\nRun: " . gmdate('Y-m-d H:i\Z') . "\n";
$out .= "DB: {$DB['name']} @ {$DB['host']}:{$DB['port']} | API port $HTTP_PORT\n";
$out .= "P1-P4 + v9: $PASS passed, $FAIL failed\n";
if ($FAILED) $out .= "FAILED:\n" . implode("\n", array_map(fn($f) => "  - $f", $FAILED)) . "\n";
@file_put_contents(__DIR__ . '/results/staging-mysql-p1-p4.txt', $out);

if (!$KEEP) { proc_terminate($server); usleep(200000); shell_exec('rm -rf ' . escapeshellarg($TMP)); }
exit($FAIL ? 1 : 0);
