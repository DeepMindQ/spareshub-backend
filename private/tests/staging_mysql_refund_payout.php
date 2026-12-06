<?php
/* =====================================================================
   Fixit Drive — MySQL STAGING ACCEPTANCE TEST (v7.1)
   Refund / retained-earnings / payout idempotency + dispatch & COD guards.

   WHAT IT PROVES (one two-dealer order, real money math in rupees):
     1. Dealer A supplies one item (₹10,000, commission 10%).
        Dealer B supplies two items (₹2,000 kept + ₹3,000 returned,
        commission 12%). The customer keeps one of B's items.
     2. Finance confirms a ₹3,000 customer refund against a payment
        reference. Dealer B keeps EXACTLY the retained item's earnings
        (₹2,000 − 12% = ₹1,760); the parcel stays delivered (partial keep).
     3. Balances are shown BEFORE payout and AFTER payout for both dealers.
     4. Every event is then RETRIED (payout pay, payout create, finance
        refund, delivery/reconcile, duplicate return request): every
        balance must be unchanged to the paisa.
     5. Guard: an UNPAID online order cannot be dispatched — neither from
        the dispatch queue nor from the dealer portal — until payment lands.
     6. Guard: with COD disabled (cod_enabled=0) an online checkout can
        never silently become COD — the gateway-outage path refuses with
        502 payment_gateway_error + cod_allowed=false and no order row is
        created; an explicit COD checkout is refused with 409 cod_disabled.

   HOW TO RUN (needs PHP 8.x with pdo_mysql + curl, and any MySQL/MariaDB):
       mysql -e "CREATE DATABASE fixit_staging"          # or let the test do it
       SH_TEST_DB_HOST=127.0.0.1 SH_TEST_DB_PORT=3306 \
       SH_TEST_DB_USER=root SH_TEST_DB_PASS=secret \
       SH_TEST_DB_NAME=fixit_staging \
       php private/tests/staging_mysql_refund_payout.php
   Environment: SH_TEST_DB_* (above), SH_TEST_PORT (HTTP, default 8799),
   SH_TEST_KEEP=1 to keep the staging tree + server for debugging.
   The test DROPS AND RECREATES SH_TEST_DB_NAME — never point it at production.

   Exit code 0 = every check passed; 1 = at least one failure (details printed).
   ===================================================================== */
declare(strict_types=1);

/* ---------- configuration ---------- */
$DB = [
    'host' => getenv('SH_TEST_DB_HOST') ?: '127.0.0.1',
    'port' => (int)(getenv('SH_TEST_DB_PORT') ?: '3307'),
    'user' => getenv('SH_TEST_DB_USER') ?: 'root',
    'pass' => (string)(getenv('SH_TEST_DB_PASS') ?: ''),
    'name' => getenv('SH_TEST_DB_NAME') ?: 'fixit_staging',
];
$HTTP_PORT = (int)(getenv('SH_TEST_PORT') ?: '8799');
$KEEP      = getenv('SH_TEST_KEEP') === '1';
$BASE      = "http://127.0.0.1:{$HTTP_PORT}";
$PKG       = dirname(__DIR__, 2);          /* package root (private/ + public_html/) */
$PHP       = PHP_BINARY;
$TMP       = sys_get_temp_dir() . '/fixit-staging-test';

/* ---------- tiny test harness ---------- */
$PASS = 0; $FAIL = 0; $FAILED = [];
function step(string $name, bool $cond, string $detail = ''): void {
    global $PASS, $FAIL, $FAILED;
    if ($cond) { $PASS++; echo "  [PASS] $name\n"; }
    else { $FAIL++; $FAILED[] = $name; echo "  [FAIL] $name" . ($detail !== '' ? "  ($detail)" : '') . "\n"; }
}
function rs(float $n): string { return '₹' . number_format($n, 2); }

/* ---------- HTTP client (curl) ---------- */
/* returns [body, code]; code 0 = connection failure (server not up yet) */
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
    $err = curl_error($ch);
    curl_close($ch);
    if ($raw === false) return [[], 0];          /* connection refused: caller decides */
    $j = json_decode((string)$raw, true);
    return [is_array($j) ? $j : ['_raw' => (string)$raw], $code];
}
function jget(array $j, ...$keys) {
    $d = $j;
    foreach ($keys as $k) { if (!is_array($d) || !array_key_exists($k, $d)) return null; $d = $d[$k]; }
    return $d;
}

/* ---------- direct DB access (fixture setup + ledger audit) ---------- */
function pdo_admin(): PDO {
    global $DB;
    static $pdo = null;
    if ($pdo) return $pdo;
    $pdo = new PDO("mysql:host={$DB['host']};port={$DB['port']};dbname={$DB['name']};charset=utf8mb4",
                   $DB['user'], $DB['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    return $pdo;
}
function sql(string $q, array $args = []) { $st = pdo_admin()->prepare($q); $st->execute($args); return $st; }

/* ledger snapshot: every row that carries money, exact to the paisa */
function ledger_snapshot(): array {
    $rows = sql("SELECT id, seller_id, order_id, kind, status, payout_id, ROUND(gross,2) gross, ROUND(commission,2) commission, ROUND(gateway,2) gateway, ROUND(net,2) net, note
                 FROM commission_ledger ORDER BY id")->fetchAll();
    return $rows;
}
function ledger_diff(array $a, array $b): array {
    $fmt = fn($r) => sprintf('#%d %s o%d %s %s p%s %s', $r['id'], $r['seller_id'], $r['order_id'], $r['kind'], $r['status'], $r['payout_id'] ?? '-', $r['note'] ?? '');
    $ma = array_map($fmt, $a); $mb = array_map($fmt, $b);
    return [array_values(array_diff($ma, $mb)), array_values(array_diff($mb, $ma))];   /* [onlyBefore, onlyAfter] */
}
function position(string $seller, int $orderId): float {
    return round((float)sql("SELECT COALESCE(SUM(net),0) FROM commission_ledger WHERE seller_id = ? AND order_id = ? AND status IN ('accrued','paid')", [$seller, $orderId])->fetchColumn(), 2);
}
function payable(string $seller): float {
    return round((float)sql("SELECT COALESCE(SUM(net),0) FROM commission_ledger WHERE seller_id = ? AND status = 'accrued' AND payout_id IS NULL", [$seller])->fetchColumn(), 2);
}
function paid_out(string $seller): float {
    return round((float)sql("SELECT COALESCE(SUM(net),0) FROM commission_ledger WHERE seller_id = ? AND status = 'paid'", [$seller])->fetchColumn(), 2);
}

/* =====================================================================
   0. BOOT — fresh MySQL staging database + seeded package + API server
   ===================================================================== */
echo "== 0. boot: MySQL staging database ==\n";
echo 'DB: ' . $DB['user'] . '@' . $DB['host'] . ':' . $DB['port'] . '/' . $DB['name'] . "\n";

$boot = new PDO("mysql:host={$DB['host']};port={$DB['port']};charset=utf8mb4", $DB['user'], $DB['pass'],
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$boot->exec("DROP DATABASE IF EXISTS `{$DB['name']}`");
$boot->exec("CREATE DATABASE `{$DB['name']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
step('staging database recreated', true);

/* staging copy of the package (never touch the working tree) */
if (is_dir($TMP)) { shell_exec("rm -rf " . escapeshellarg($TMP)); }
mkdir($TMP, 0775, true);
foreach (['public_html', 'private'] as $d) {
    exec('cp -a ' . escapeshellarg($PKG . '/' . $d) . ' ' . escapeshellarg($TMP . '/' . $d), $o, $rc);
    if ($rc !== 0) { fwrite(STDERR, "cannot copy $d\n"); exit(1); }
}
copy(__DIR__ . '/dev-router.php', $TMP . '/public_html/dev-router.php');
file_put_contents($TMP . '/private/config.local.php', '<?php
return [
  "db" => ["driver" => "mysql", "host" => ' . var_export($DB['host'], true) . ', "port" => ' . (int)$DB['port'] . ',
            "name" => ' . var_export($DB['name'], true) . ', "user" => ' . var_export($DB['user'], true) . ', "pass" => ' . var_export($DB['pass'], true) . '],
  "store" => ["send_emails" => false],
];' . "\n");
step('staging copy of the package prepared', true);

/* seed (schema + catalog + admin + dealer login, self-upgrading to v7) */
exec(sprintf('cd %s && %s seed.php 2>&1', escapeshellarg($TMP . '/private'), escapeshellarg($PHP)), $out, $rc);
$seedLog = implode("\n", $out);
step('seed.php on MySQL (schema v2..v7 ensured)', $rc === 0 && strpos($seedLog, '[1g] v7 ensured') !== false, substr($seedLog, -200));

/* boot the API server — first clear any stale listener from an earlier run */
@shell_exec("pkill -f 'php -S 127.0.0.1:{$HTTP_PORT}' 2>/dev/null");
usleep(300000);
$server = proc_open(sprintf('%s -S 127.0.0.1:%d dev-router.php', escapeshellarg($PHP), $HTTP_PORT),
                    [0 => ['pipe', 'r'], 1 => ['file', $TMP . '/server.log', 'a'], 2 => ['file', $TMP . '/server.log', 'a']],
                    $pipes, $TMP . '/public_html');
$up = false;
for ($i = 0; $i < 80; $i++) {
    [$j, $code] = req('GET', '/api/');
    if ($code === 200 && ($j['ok'] ?? false)) { $up = true; break; }
    usleep(250000);
}
step("API server up on 127.0.0.1:{$HTTP_PORT}", $up, $up ? '' : (string)@file_get_contents($TMP . '/server.log'));

$cleanup = function () use ($server, $TMP, $KEEP, $HTTP_PORT) {
    /* NB: never proc_close() the built-in server — it ignores SIGTERM and
       proc_close would block forever; pkill by command line is reliable */
    if (is_resource($server)) proc_terminate($server, 15);
    usleep(300000);
    @shell_exec("pkill -f 'php -S 127.0.0.1:{$HTTP_PORT}' 2>/dev/null");
    usleep(200000);
    if (!$KEEP) shell_exec('rm -rf ' . escapeshellarg($TMP));
};
if (!$up) { $cleanup(); exit(1); }

/* =====================================================================
   1. FIXTURE — staff, commission rates, parts & offers
   ===================================================================== */
echo "== 1. fixture: staff roles, per-dealer commission, catalog ==\n";
[$own, $c] = req('POST', '/api/auth/login', ['login' => 'admin@fixitdrive.local', 'password' => 'Fixit@12345']);
$TOK = jget($own, 'token');
step('owner login', $c === 200 && (bool)$TOK);

$staff = [];
foreach ([['dispatch', 'Dispatch Test', 'dispatch@fixitdrive.local'],
          ['finance',  'Finance Test',  'finance@fixitdrive.local']] as [$role, $name, $email]) {
    [$j, $c] = req('POST', '/api/admin/employee_save',
                   ['name' => $name, 'email' => $email, 'password' => 'Staff@12345', 'staff_role' => $role], $TOK);
    [$j, $c] = req('POST', '/api/auth/login', ['login' => $email, 'password' => 'Staff@12345']);
    $staff[$role] = jget($j, 'token');
    step("$role staff created + login", (bool)$staff[$role]);
}

/* per-dealer commission: A (s1) 10%, B (s3) 12% — distinct so per-seller
   rates are provably applied; rates are a sellers-table concern (fixture) */
sql("UPDATE sellers SET commission_pct = 10 WHERE id = 's1'");
sql("UPDATE sellers SET commission_pct = 12 WHERE id = 's3'");
step('commission rates: dealer A 10%, dealer B 12%', true);

/* fixture parts via the real admin API (product + first offer in one call) */
$parts = [
    ['id' => 'STGA1', 'name' => 'Staging AC Compressor',  'price' => 10000.0, 'seller' => 's1', 'cond' => 'OEM'],
    ['id' => 'STGB1', 'name' => 'Staging Brake Pad Set',  'price' =>  2000.0, 'seller' => 's3', 'cond' => 'OES'],
    ['id' => 'STGB2', 'name' => 'Staging Brake Disc',     'price' =>  3000.0, 'seller' => 's3', 'cond' => 'OES'],
    ['id' => 'STGC1', 'name' => 'Staging Cabin Filter',   'price' =>  1500.0, 'seller' => 's3', 'cond' => 'OES'],
];
foreach ($parts as $p) {
    [$j, $c] = req('POST', '/api/admin/products',
                   ['id' => $p['id'], 'name' => $p['name'], 'brand' => 'StagingBrand', 'cat' => 'brakes',
                    'price' => $p['price'], 'offer' => ['seller' => $p['seller'], 'cond' => $p['cond'], 'price' => $p['price'], 'stock' => 5]], $TOK);
    step("fixture part {$p['id']} ({$p['seller']} " . rs($p['price']) . ')', $c === 200 && jget($j, 'id') === $p['id'], substr(json_encode($j), 0, 120));
}

/* customer */
[$j, $c] = req('POST', '/api/auth/otp', ['phone' => '9820011234']);
[$j, $c] = req('POST', '/api/auth/verify', ['phone' => '9820011234', 'code' => jget($j, 'debug_code')]);
$CTOK = jget($j, 'token');
step('customer OTP login', (bool)$CTOK);

/* =====================================================================
   2. THE TWO-DEALER ORDER (paid online) — A: 1 item, B: 2 items
   ===================================================================== */
echo "== 2. two-dealer order: dealer A 1 item, dealer B 2 items (paid online) ==\n";
$addr = ['name' => 'Asha Kumar', 'phone' => '9820011234', 'pin' => '110001', 'addr' => '7 Connaught Place', 'city' => 'New Delhi', 'state' => 'Delhi'];
[$j, $c] = req('POST', '/api/orders', [
    'items' => [
        ['pid' => 'STGA1', 'seller' => 's1', 'cond' => 'OEM', 'qty' => 1],
        ['pid' => 'STGB1', 'seller' => 's3', 'cond' => 'OES', 'qty' => 1],
        ['pid' => 'STGB2', 'seller' => 's3', 'cond' => 'OES', 'qty' => 1],
    ],
    'addr' => $addr, 'pay' => 'upi', 'vehicle' => 'Maruti Suzuki Swift 2019', 'wa' => false,
], $CTOK);
$ONO = jget($j, 'order', 'id'); $OID = (int)jget($j, 'order', 'oid');
step('order placed online (₹15,000, 2 dealer parcels)', $c === 200 && $ONO !== null && count(jget($j, 'order', 'shipments') ?: []) === 2, substr(json_encode($j), 0, 150));
step('order total exactly ₹15,000', (float)jget($j, 'order', 'total') === 15000.0);

[$j, $c] = req('POST', '/api/pay/simulate', ['order_no' => $ONO, 'outcome' => 'success'], $CTOK);
step('payment captured (simulated UPI)', $c === 200 && jget($j, 'order', 'payment_status') === 'paid');

/* dispatch + deliver both parcels */
foreach ([['s1', 'DLV-AWB-A1'], ['s3', 'DLV-AWB-B1']] as [$seller, $awb]) {
    [$j, $c] = req('POST', '/api/admin/shipment_save',
                   ['order_id' => $OID, 'seller_id' => $seller, 'courier' => 'Delhivery', 'tracking_no' => $awb, 'status' => 'dispatched'], $staff['dispatch']);
    step("dispatch: $seller parcel out with $awb", $c === 200, substr(json_encode($j), 0, 120));
    [$j, $c] = req('POST', '/api/admin/shipment_save', ['order_id' => $OID, 'seller_id' => $seller, 'status' => 'delivered'], $staff['dispatch']);
    step("dispatch: $seller parcel delivered", $c === 200 && jget($j, 'shipment', 'status') === 'delivered');
}
[$j, $c] = req('GET', "/api/orders/{$ONO}", null, $CTOK);
step('order delivered (both parcels kept so far)', jget($j, 'order', 'status_label') === 'delivered', (string)jget($j, 'order', 'status_label'));

/* commission accrued per dealer */
$ledA = sql("SELECT * FROM commission_ledger WHERE order_id = ? AND seller_id = 's1' AND kind = 'order'", [$OID])->fetch();
$ledB = sql("SELECT * FROM commission_ledger WHERE order_id = ? AND seller_id = 's3' AND kind = 'order'", [$OID])->fetch();
step('dealer A accrued: gross ₹10,000 · commission 10% ₹1,000 · net ₹9,000',
     $ledA && (float)$ledA['gross'] === 10000.0 && (float)$ledA['rate'] === 10.0 && (float)$ledA['commission'] === 1000.0 && (float)$ledA['net'] === 9000.0,
     json_encode($ledA));
step('dealer B accrued: gross ₹5,000 · commission 12% ₹600 · net ₹4,400',
     $ledB && (float)$ledB['gross'] === 5000.0 && (float)$ledB['rate'] === 12.0 && (float)$ledB['commission'] === 600.0 && (float)$ledB['net'] === 4400.0,
     json_encode($ledB));

/* =====================================================================
   3. THE RETURN — customer keeps one of dealer B's two items
   ===================================================================== */
echo "== 3. return: customer keeps B's ₹2,000 item, returns the ₹3,000 item ==\n";
[$j, $c] = req('POST', '/api/returns', ['order_no' => $ONO, 'part_id' => 'STGB2', 'seller_id' => 's3', 'kind' => 'return',
                                        'reason' => 'Wrong size for my variant', 'comment' => 'Keeping the pads though'], $CTOK);
$RID = (int)jget($j, 'return_id');
step('customer opens the return case', $c === 200 && $RID > 0);

[$j, $c] = req('POST', '/api/dealer/login', ['email' => 'dealer@fixitdrive.local', 'password' => 'Dealer@12345']);
$DTOK = jget($j, 'token');
step('dealer B portal login', (bool)$DTOK);
foreach ([['approve', null], ['receive', null], ['refund', 3000.0]] as [$act, $amt]) {
    $body = ['id' => $RID, 'action' => $act];
    if ($amt !== null) $body['refund'] = $amt;
    [$j, $c] = req('POST', '/api/dealer/return_action', $body, $DTOK);
    step("dealer B $act" . ($act === 'refund' ? ' (requests ₹3,000, finance must confirm)' : ''), $c === 200);
}
[$j, $c] = req('GET', '/api/my/returns', null, $CTOK);
$case = null;
foreach ((jget($j, 'returns') ?: []) as $r) if ((int)$r['id'] === $RID) $case = $r;
step('customer sees refund REQUESTED, not confirmed', $case && $case['status'] === 'refund_initiated' && empty($case['refund_ref']));

[$j, $c] = req('POST', '/api/admin/return_action', ['id' => $RID, 'action' => 'refund'], $staff['finance']);
step('finance refund without a payment reference is refused', $c === 422 && jget($j, 'error') === 'refund_ref_required');
[$j, $c] = req('POST', '/api/admin/return_action', ['id' => $RID, 'action' => 'refund', 'refund_ref' => 'UTR-REFUND-0001', 'note' => 'Bank UTR verified'], $staff['finance']);
step('finance confirms ₹3,000 refund against UTR-REFUND-0001', $c === 200 && jget($j, 'status') === 'refunded' && jget($j, 'refund_ref') === 'UTR-REFUND-0001', substr(json_encode($j), 0, 150));

/* the acceptance core: partial keep must NOT close the parcel or reverse earnings */
$shB = sql("SELECT * FROM order_shipments WHERE order_id = ? AND seller_id = 's3'", [$OID])->fetch();
step("dealer B's parcel STAYS delivered (customer kept one item)", (string)$shB['status'] === 'delivered', (string)$shB['status']);
$ledB2 = sql("SELECT * FROM commission_ledger WHERE order_id = ? AND seller_id = 's3'", [$OID])->fetchAll();
$orderRowB = null; $adjRowB = null;
foreach ($ledB2 as $r2) { if ($r2['kind'] === 'order') $orderRowB = $r2; if ($r2['kind'] === 'return_adj') $adjRowB = $r2; }
step("dealer B's earned commission STAYS accrued", $orderRowB && $orderRowB['status'] === 'accrued', json_encode($orderRowB));
step('one refund clawback row: -(₹3,000 − 12% ₹360) = −₹2,640',
     $adjRowB && (float)$adjRowB['net'] === -2640.0 && (float)$adjRowB['commission'] === -360.0, json_encode($adjRowB));
step('customer refund recorded: ₹3,000 with reference',
     (float)sql("SELECT refund FROM dealer_returns WHERE id = ?", [$RID])->fetchColumn() === 3000.0
     && sql("SELECT refund_ref FROM dealer_returns WHERE id = ?", [$RID])->fetchColumn() === 'UTR-REFUND-0001');

/* customer-facing view */
[$j, $c] = req('GET', "/api/orders/{$ONO}", null, $CTOK);
$shipB = null;
foreach ((jget($j, 'order', 'shipments') ?: []) as $s2) if ($s2['seller'] === 's3') $shipB = $s2;
step('customer sees B parcel delivered + PARTIALLY refunded', $shipB && $shipB['status'] === 'delivered' && $shipB['pay_status'] === 'part_refunded',
     json_encode([$shipB['status'] ?? null, $shipB['pay_status'] ?? null]));

/* ---------------- PHASE 1: BEFORE PAYOUT ---------------- */
echo "\n-------- PHASE 1: BEFORE PAYOUT --------\n";
$posA = position('s1', $OID); $posB = position('s3', $OID);
$openA = payable('s1'); $openB = payable('s3');
echo "  Customer refund           : " . rs(3000.0) . "  (UTR-REFUND-0001, finance-confirmed)\n";
echo "  Dealer A payable (opening): " . rs($openA) . "   [₹10,000 − 10% ₹1,000]\n";
echo "  Dealer B payable (opening): " . rs($openB) . "   [retained item ₹2,000 − 12% ₹240 = exact kept earnings]\n";
step('PHASE 1: dealer A opening balance ₹9,000.00', $openA === 9000.0, rs($openA));
step('PHASE 1: dealer B opening balance ₹1,760.00 (retained earnings, to the paisa)', $openB === 1760.0, rs($openB));
step('PHASE 1: retained earnings equal kept gross × (1 − commission)', abs($posB - 2000.0 * (1 - 0.12)) < 0.005, rs($posB));
$SNAP1 = ledger_snapshot();

/* =====================================================================
   4. PAYOUT — finance settles both dealers (T+7 aged)
   ===================================================================== */
echo "\n== 4. payout run (settlement rows aged past the 7-day cutoff) ==\n";
sql("UPDATE commission_ledger SET created_at = DATE_SUB(created_at, INTERVAL 8 DAY) WHERE order_id = ?", [$OID]);
[$j, $c] = req('GET', '/api/admin/payouts/queue', null, $staff['finance']);
$qA = $qB = null;
foreach ((jget($j, 'queue') ?: []) as $q) { if ($q['seller_id'] === 's1') $qA = $q; if ($q['seller_id'] === 's3') $qB = $q; }
step('payout queue: dealer A ₹9,000', $qA && (float)$qA['net'] === 9000.0, json_encode($qA));
step('payout queue: dealer B ₹1,760 (order ₹4,400 + clawback −₹2,640)', $qB && (float)$qB['net'] === 1760.0 && (int)$qB['items'] === 2, json_encode($qB));

$payoutIds = [];
foreach ([['s1', 'UTR-PAY-A-0001', 9000.0], ['s3', 'UTR-PAY-B-0002', 1760.0]] as [$seller, $utr, $net]) {
    [$j, $c] = req('POST', '/api/admin/payout_create', ['seller_id' => $seller], $staff['finance']);
    $pid = (int)jget($j, 'payout', 'id');
    step("payout created for $seller (" . rs($net) . ')', $c === 200 && abs((float)jget($j, 'payout', 'net') - $net) < 0.005, substr(json_encode($j), 0, 150));
    [$j, $c] = req('POST', '/api/admin/payout_action', ['id' => $pid, 'action' => 'pay', 'utr' => $utr], $staff['finance']);
    step("payout $utr released", $c === 200 && jget($j, 'status') === 'paid');
    $payoutIds[$seller] = $pid;
}

/* ---------------- PHASE 2: AFTER PAYOUT ---------------- */
echo "\n-------- PHASE 2: AFTER PAYOUT --------\n";
$paidA = paid_out('s1'); $paidB = paid_out('s3');
$openA2 = payable('s1'); $openB2 = payable('s3');
echo "  Dealer A closing: paid " . rs($paidA) . " · still payable " . rs($openA2) . "\n";
echo "  Dealer B closing: paid " . rs($paidB) . " · still payable " . rs($openB2) . "\n";
echo "  Customer refund  : " . rs(3000.0) . " (money left the platform, ref UTR-REFUND-0001)\n";
step('PHASE 2: dealer A received exactly ₹9,000.00', $paidA === 9000.0 && $openA2 === 0.0, rs($paidA) . ' / ' . rs($openA2));
step('PHASE 2: dealer B received exactly ₹1,760.00', $paidB === 1760.0 && $openB2 === 0.0, rs($paidB) . ' / ' . rs($openB2));
$SNAP2 = ledger_snapshot();

/* =====================================================================
   5. RETRY THE SAME EVENTS — every balance must be unchanged
   ===================================================================== */
echo "\n== 5. RETRY SAFETY — re-fire every event of this transaction ==\n";

/* 5a. re-post the payout 'pay' action (network retry / double click) */
[$j, $c] = req('POST', '/api/admin/payout_action', ['id' => $payoutIds['s1'], 'action' => 'pay', 'utr' => 'UTR-PAY-A-0001'], $staff['finance']);
step('retry payout pay (dealer A) -> 409 not_processing', $c === 409 && jget($j, 'error') === 'not_processing', "$c " . substr(json_encode($j), 0, 100));
/* 5b. re-create the payout (double click) */
[$j, $c] = req('POST', '/api/admin/payout_create', ['seller_id' => 's1'], $staff['finance']);
step('retry payout create (dealer A) -> 422 nothing_eligible', $c === 422 && jget($j, 'error') === 'nothing_eligible', "$c " . substr(json_encode($j), 0, 100));
/* 5c. re-confirm the same refund */
[$j, $c] = req('POST', '/api/admin/return_action', ['id' => $RID, 'action' => 'refund', 'refund_ref' => 'UTR-REFUND-0001'], $staff['finance']);
step('retry finance refund -> 409 already_resolved', $c === 409 && jget($j, 'error') === 'already_resolved', "$c " . substr(json_encode($j), 0, 100));
/* 5d. duplicate return case for the same line */
[$j, $c] = req('POST', '/api/returns', ['order_no' => $ONO, 'part_id' => 'STGB2', 'seller_id' => 's3', 'kind' => 'return', 'reason' => 'Trying twice'], $CTOK);
step('duplicate return request -> 409 return_exists', $c === 409 && jget($j, 'error') === 'return_exists', "$c " . substr(json_encode($j), 0, 100));
/* 5e. re-fire delivery + reconcile on both parcels (re-runs the ledger engine) */
foreach (['s1', 's3'] as $seller) {
    [$j, $c] = req('POST', '/api/admin/shipment_save', ['order_id' => $OID, 'seller_id' => $seller, 'status' => 'delivered', 'note' => 'retry probe'], $staff['dispatch']);
    step("re-fire delivery event ($seller) accepted", $c === 200);
}
/* also re-fire the FULL-refund path on a *new* single-item order to prove the
   ledger engine cannot double-book there either: order 2 = COD, one s3 item,
   delivered -> paid out -> fully returned -> refund retried twice. */
echo "  -- side case: full parcel return after payout (COD single item) --\n";
[$j, $c] = req('POST', '/api/orders', ['items' => [['pid' => 'STGC1', 'seller' => 's3', 'cond' => 'OES', 'qty' => 1]],
                                       'addr' => $addr, 'pay' => 'cod'], $CTOK);
$ONO2 = jget($j, 'order', 'id'); $OID2 = (int)jget($j, 'order', 'oid');
step('order 2 placed COD (₹1,500, dealer B only)', $c === 200 && $OID2 > 0);
[$j, $c] = req('POST', '/api/admin/shipment_save', ['order_id' => $OID2, 'seller_id' => 's3', 'courier' => 'Delhivery', 'tracking_no' => 'DLV-AWB-C1', 'status' => 'dispatched'], $staff['dispatch']);
step('order 2: COD parcel dispatches without prepayment (correct)', $c === 200, substr(json_encode($j), 0, 120));
[$j, $c] = req('POST', '/api/admin/shipment_save', ['order_id' => $OID2, 'seller_id' => 's3', 'status' => 'delivered'], $staff['dispatch']);
step('order 2: delivered', $c === 200);
sql("UPDATE commission_ledger SET created_at = DATE_SUB(created_at, INTERVAL 8 DAY) WHERE order_id = ? AND status = 'accrued'", [$OID2]);
[$j, $c] = req('POST', '/api/admin/payout_create', ['seller_id' => 's3'], $staff['finance']);
$pid2 = (int)jget($j, 'payout', 'id');
step('order 2: payout created (₹1,320 = ₹1,500 − 12%)', $c === 200 && abs((float)jget($j, 'payout', 'net') - 1320.0) < 0.005, substr(json_encode($j), 0, 150));
[$j, $c] = req('POST', '/api/admin/payout_action', ['id' => $pid2, 'action' => 'pay', 'utr' => 'UTR-PAY-B-0003'], $staff['finance']);
step('order 2: payout released', $c === 200);
$paidB3 = paid_out('s3');
step('dealer B paid so far ₹3,080 (₹1,760 + ₹1,320)', $paidB3 === 3080.0, rs($paidB3));

[$j, $c] = req('POST', '/api/returns', ['order_no' => $ONO2, 'part_id' => 'STGC1', 'seller_id' => 's3', 'kind' => 'return', 'reason' => 'Changed my mind'], $CTOK);
$RID2 = (int)jget($j, 'return_id');
step('order 2: customer returns the whole parcel', $RID2 > 0);
[$j, $c] = req('POST', '/api/dealer/return_action', ['id' => $RID2, 'action' => 'approve'], $DTOK);
[$j, $c] = req('POST', '/api/dealer/return_action', ['id' => $RID2, 'action' => 'receive'], $DTOK);
[$j, $c] = req('POST', '/api/dealer/return_action', ['id' => $RID2, 'action' => 'refund', 'refund' => 1500.0], $DTOK);
step('order 2: dealer requests ₹1,500 refund', $c === 200);
[$j, $c] = req('POST', '/api/admin/return_action', ['id' => $RID2, 'action' => 'refund', 'refund_ref' => 'UTR-REFUND-0002'], $staff['finance']);
step('order 2: finance confirms refund', $c === 200);
$shC = sql("SELECT status FROM order_shipments WHERE order_id = ? AND seller_id = 's3'", [$OID2])->fetchColumn();
step('order 2: FULL return closes the parcel as returned', $shC === 'returned', (string)$shC);
$ledO2 = sql("SELECT kind, status, ROUND(net,2) net FROM commission_ledger WHERE order_id = ? AND seller_id = 's3' ORDER BY id", [$OID2])->fetchAll();
$orderRow2 = null; $adj2 = null;
foreach ($ledO2 as $r2) { if ($r2['kind'] === 'order') $orderRow2 = $r2; if ($r2['kind'] === 'return_adj' && (float)$r2['net'] !== -2640.0) $adj2 = $r2; }
step('order 2: paid order row kept as history (never rewritten)', $orderRow2 && $orderRow2['status'] === 'paid', json_encode($orderRow2));
step('order 2: exactly ONE clawback −₹1,320 (refund ₹1,500 − 12% ₹180)',
     $adj2 && (float)$adj2['net'] === -1320.0 && (int)sql("SELECT COUNT(*) FROM commission_ledger WHERE order_id = ? AND kind = 'return_adj'", [$OID2])->fetchColumn() === 1,
     json_encode($ledO2));
$SNAP3 = ledger_snapshot();

/* 5f. THE RETRY: re-fire shipment events on BOTH orders + re-post the refund */
[$j, $c] = req('POST', '/api/admin/shipment_save', ['order_id' => $OID2, 'seller_id' => 's3', 'status' => 'returned', 'note' => 'retry probe'], $staff['dispatch']);
step('re-fire return event on order 2 (re-runs reconcile)', $c === 200);
[$j, $c] = req('POST', '/api/admin/return_action', ['id' => $RID2, 'action' => 'refund', 'refund_ref' => 'UTR-REFUND-0002'], $staff['finance']);
step('retry finance refund on order 2 -> 409', $c === 409);
[$j, $c] = req('POST', '/api/admin/shipment_save', ['order_id' => $OID, 'seller_id' => 's1', 'status' => 'delivered', 'note' => 'retry probe 2'], $staff['dispatch']);
step('re-fire delivery event on order 1 again', $c === 200);

/* ---------------- PHASE 3: AFTER RETRIES ---------------- */
echo "\n-------- PHASE 3: AFTER RETRYING THE SAME EVENTS --------\n";
$SNAP4 = ledger_snapshot();
[$onlyBefore, $onlyAfter] = ledger_diff($SNAP3, $SNAP4);
$diffDetail = 'before[' . implode('; ', $onlyBefore) . '] after[' . implode('; ', $onlyAfter) . ']';
step('ledger rows after retries: byte-for-byte identical (no row added, dropped or mutated)',
     count($SNAP3) === count($SNAP4) && !$onlyBefore && !$onlyAfter, $diffDetail);
step('dealer A balance unchanged: ₹9,000 paid / ₹0 payable', paid_out('s1') === 9000.0 && payable('s1') === 0.0, rs(paid_out('s1')) . ' / ' . rs(payable('s1')));
$pb3 = payable('s3');
step('dealer B balance unchanged: ₹3,080 paid / −₹1,320 carried (next payout reduced)',
     paid_out('s3') === 3080.0 && abs($pb3 - (-1320.0)) < 0.005, rs(paid_out('s3')) . ' / ' . rs($pb3));
step('customer refunds unchanged: ₹3,000 + ₹1,500, both with references',
     (float)sql("SELECT COALESCE(SUM(refund),0) FROM dealer_returns WHERE status = 'refunded'")->fetchColumn() === 4500.0
     && (int)sql("SELECT COUNT(*) FROM dealer_returns WHERE status = 'refunded' AND refund_ref IS NOT NULL")->fetchColumn() === 2);
echo "  Dealer A : paid " . rs(paid_out('s1')) . " · payable " . rs(payable('s1')) . "  (delta ₹0.00)\n";
echo "  Dealer B : paid " . rs(paid_out('s3')) . " · payable " . rs(payable('s3')) . "  (delta ₹0.00; owes ₹1,320 on the fully returned parcel)\n";
echo "  Customer : refunded " . rs(4500.0) . " total (₹3,000 partial-keep + ₹1,500 full return)\n";

/* =====================================================================
   6. GUARD 1 — an unpaid online parcel cannot be dispatched
   ===================================================================== */
echo "\n== 6. guard: unpaid online parcels cannot be dispatched ==\n";
[$j, $c] = req('POST', '/api/orders', ['items' => [['pid' => 'STGC1', 'seller' => 's3', 'cond' => 'OES', 'qty' => 1]],
                                       'addr' => $addr, 'pay' => 'upi'], $CTOK);
$ONO3 = jget($j, 'order', 'id'); $OID3 = (int)jget($j, 'order', 'oid');
step('order 3 placed online (dealer B single-seller), payment left pending', $c === 200 && jget($j, 'order', 'payment_status') === 'pending');
[$j, $c] = req('POST', '/api/dealer/order_action', ['oid' => $ONO3, 'action' => 'ship', 'courier' => 'Delhivery', 'tracking' => 'AWB-EARLY'], $DTOK);
step('dealer portal ship BEFORE payment -> 409 payment_pending', $c === 409 && jget($j, 'error') === 'payment_pending', "$c " . substr(json_encode($j), 0, 100));
[$j, $c] = req('POST', '/api/admin/shipment_save', ['order_id' => $OID3, 'seller_id' => 's3', 'courier' => 'Delhivery', 'tracking_no' => 'AWB-EARLY', 'status' => 'dispatched'], $staff['dispatch']);
step('dispatch queue BEFORE payment -> 409 payment_pending', $c === 409 && jget($j, 'error') === 'payment_pending', "$c " . substr(json_encode($j), 0, 100));
[$j, $c] = req('POST', '/api/admin/shipment_save', ['order_id' => $OID3, 'seller_id' => 's3', 'status' => 'delivered'], $staff['dispatch']);
step('delivered write BEFORE payment -> 409 payment_pending', $c === 409 && jget($j, 'error') === 'payment_pending');
[$j, $c] = req('POST', '/api/admin/shipment_save', ['order_id' => $OID3, 'seller_id' => 's3', 'status' => 'packed'], $staff['dispatch']);
step('packing while awaiting payment is allowed (prepare, do not ship)', $c === 200);
[$j, $c] = req('POST', '/api/pay/simulate', ['order_no' => $ONO3, 'outcome' => 'success'], $CTOK);
step('payment lands', $c === 200 && jget($j, 'order', 'payment_status') === 'paid');
[$j, $c] = req('POST', '/api/admin/shipment_save', ['order_id' => $OID3, 'seller_id' => 's3', 'courier' => 'Delhivery', 'tracking_no' => 'AWB-ONTIME', 'status' => 'dispatched'], $staff['dispatch']);
step('dispatch queue AFTER payment -> allowed', $c === 200 && jget($j, 'shipment', 'status') === 'dispatched');

/* =====================================================================
   7. GUARD 2 — disabling COD prevents an online checkout becoming COD
   ===================================================================== */
echo "\n== 7. guard: COD off => online checkout can never silently become COD ==\n";
sql("INSERT INTO settings (k, v) VALUES ('pay_sim', '0') ON DUPLICATE KEY UPDATE v = '0'");   /* simulator off = gateway down */
[$j, $c] = req('PUT', '/api/admin/settings', ['cod_enabled' => '0'], $TOK);
step('owner disables COD (cod_enabled=0)', $c === 200 && jget($j, 'saved', 'cod_enabled') === '0', substr(json_encode($j), 0, 120));
$ordersBefore = (int)sql("SELECT COUNT(*) FROM orders")->fetchColumn();
[$j, $c] = req('POST', '/api/orders', ['items' => [['pid' => 'STGA1', 'seller' => 's1', 'cond' => 'OEM', 'qty' => 1]],
                                       'addr' => $addr, 'pay' => 'upi'], $CTOK);
step('online checkout with gateway down + COD off -> 502 payment_gateway_error',
     $c === 502 && jget($j, 'error') === 'payment_gateway_error', "$c " . substr(json_encode($j), 0, 120));
step('cod_allowed=false surfaced to the storefront', jget($j, 'cod_allowed') === false, json_encode($j));
$ordersAfter = (int)sql("SELECT COUNT(*) FROM orders")->fetchColumn();
step('NO order row was created (no silent COD conversion)', $ordersAfter === $ordersBefore, "$ordersBefore -> $ordersAfter");
[$j, $c] = req('POST', '/api/orders', ['items' => [['pid' => 'STGA1', 'seller' => 's1', 'cond' => 'OEM', 'qty' => 1]],
                                       'addr' => $addr, 'pay' => 'cod'], $CTOK);
step('explicit COD re-placement -> 409 cod_disabled', $c === 409 && jget($j, 'error') === 'cod_disabled', "$c " . substr(json_encode($j), 0, 100));

/* policy variant: COD on but pay_when_gateway_down=deny — still no fallback */
[$j, $c] = req('PUT', '/api/admin/settings', ['cod_enabled' => '1', 'pay_when_gateway_down' => 'deny'], $TOK);
[$j, $c] = req('POST', '/api/orders', ['items' => [['pid' => 'STGA1', 'seller' => 's1', 'cond' => 'OEM', 'qty' => 1]],
                                       'addr' => $addr, 'pay' => 'upi'], $CTOK);
step('COD on but outage policy deny -> 502, cod_allowed=false', $c === 502 && jget($j, 'cod_allowed') === false, "$c " . substr(json_encode($j), 0, 120));
/* policy variant: outage allow — storefront MAY re-place as COD, still no silent conversion */
[$j, $c] = req('PUT', '/api/admin/settings', ['pay_when_gateway_down' => 'allow'], $TOK);
[$j, $c] = req('POST', '/api/orders', ['items' => [['pid' => 'STGA1', 'seller' => 's1', 'cond' => 'OEM', 'qty' => 1]],
                                       'addr' => $addr, 'pay' => 'upi'], $CTOK);
step('outage policy allow -> 502 outage surfaces, cod_allowed=true (re-place allowed)', $c === 502 && jget($j, 'cod_allowed') === true, "$c " . substr(json_encode($j), 0, 120));
$ordersAfter2 = (int)sql("SELECT COUNT(*) FROM orders")->fetchColumn();
step('still no order row created from the online attempt', $ordersAfter2 === $ordersBefore, "$ordersBefore -> $ordersAfter2");
/* restore */
sql("INSERT INTO settings (k, v) VALUES ('pay_sim', '1') ON DUPLICATE KEY UPDATE v = '1'");
[$j, $c] = req('PUT', '/api/admin/settings', ['pay_when_gateway_down' => 'allow'], $TOK);
step('settings restored (COD on, simulator on)', $c === 200);

/* =====================================================================
   8. VERDICT
   ===================================================================== */
echo "\n============================================================\n";
echo "ACCEPTANCE — customer refund correct, each dealer receives exactly\n";
echo "what they earned, and the same transaction can be retried safely.\n";
echo "============================================================\n";
echo "  Customer refund (order 1)     : " . rs(3000.0) . "  ref UTR-REFUND-0001\n";
echo "  Retained item earnings (B)   : " . rs(1760.0) . "  (₹2,000 − 12%)\n";
echo "  Dealer A opening → closing   : " . rs(9000.0) . " → paid " . rs(9000.0) . "\n";
echo "  Dealer B opening → closing   : " . rs(1760.0) . " → paid " . rs(1760.0) . "\n";
echo "  Retry deltas                 : ₹0.00 on every balance\n";
echo "------------------------------------------------------------\n";
echo "RESULT: {$PASS} passed, {$FAIL} failed" . ($FAIL ? " — " . implode('; ', $FAILED) : '') . "\n";
$cleanup();
exit($FAIL ? 1 : 0);
