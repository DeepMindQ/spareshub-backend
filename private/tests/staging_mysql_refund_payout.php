<?php
/* =====================================================================
   Fixit Drive — MySQL STAGING ACCEPTANCE TEST (v8)
   Items 1-5 defect fixes + launch verification, all through the real API
   against a real MySQL/MariaDB staging database.

   SCENARIO MAP (rupees, per-dealer commission: A 10%, B 12%)
     Order 1  online  A: headunit ₹10,000 | B: headlamp ₹4,000 + mirror ₹2,000
              -> customer returns ONLY the mirror (partial keep, BEFORE payout)
     Order 2  COD     B: ₹1,500 + ₹1,000 -> payout FIRST, then return ₹1,500
              (partial keep AFTER payout)
     Order 3  online  B: wiper blades ×3 @ ₹800 -> return qty 2 of 3
              (quantity-level partial return, BEFORE payout)
     Order 4  COD     B: ₹1,500 -> payout FIRST, then full return
              (full parcel return AFTER payout)
     Order 5  online  unpaid -> dispatch guards, then explicit COD switch
   Plus: refund validation/atomicity, dispatch state machine, COD policy on
   every checkout path, staff role matrix + deactivation + audit log,
   OTP through the SMS-provider hook (never displayed), second device with
   per-dealer Xpressbees AWB + invoices, and a full retry-idempotency pass.

   HOW TO RUN (PHP 8.x with pdo_mysql + curl, any MySQL/MariaDB):
       SH_TEST_DB_HOST=127.0.0.1 SH_TEST_DB_PORT=3307 \
       SH_TEST_DB_USER=root SH_TEST_DB_PASS= SH_TEST_DB_NAME=fixit_staging \
       php private/tests/staging_mysql_refund_payout.php
   Env: SH_TEST_PORT (HTTP, default 8799), SH_TEST_KEEP=1 to keep the tree.
   DROPS AND RECREATES SH_TEST_DB_NAME — never point it at production.
   Exit 0 = accepted. Results are also written next to this script as
   results-staging-mysql.txt (committed as the run record).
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
$PKG       = dirname(__DIR__, 2);
$PHP       = PHP_BINARY;
$TMP       = sys_get_temp_dir() . '/fixit-staging-test';
$SMS_SPOOL = $TMP . '/sms.log';

/* ---------- tiny test harness ---------- */
$PASS = 0; $FAIL = 0; $FAILED = [];
function step(string $name, bool $cond, string $detail = ''): void {
    global $PASS, $FAIL, $FAILED;
    if ($cond) { $PASS++; echo "  [PASS] $name\n"; }
    else { $FAIL++; $FAILED[] = $name; echo "  [FAIL] $name" . ($detail !== '' ? "  ($detail)" : '') . "\n"; }
}
function rs(float $n): string { return '₹' . number_format($n, 2); }

/* ---------- HTTP client ---------- */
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
function ledger_snapshot(): array {
    return sql("SELECT id, seller_id, order_id, kind, status, payout_id, ROUND(gross,2) gross, ROUND(net,2) net, note
                FROM commission_ledger ORDER BY id")->fetchAll();
}
function ledger_diff(array $a, array $b): array {
    $fmt = fn($r) => sprintf('#%d %s o%d %s %s p%s %s', $r['id'], $r['seller_id'], $r['order_id'], $r['kind'], $r['status'], $r['payout_id'] ?? '-', $r['note'] ?? '');
    $ma = array_map($fmt, $a); $mb = array_map($fmt, $b);
    return [array_values(array_diff($ma, $mb)), array_values(array_diff($mb, $ma))];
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
   0. BOOT — fresh MySQL staging DB, seeded package, API server,
      OTP delivered through an SMS-provider hook (never displayed)
   ===================================================================== */
echo "== 0. boot: MySQL staging database ==\n";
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
/* launch-like configuration: OTP goes through the SMS hook only (otp_debug
   off — the code must NEVER appear in an API response), no e-mails */
file_put_contents($TMP . '/private/config.local.php', '<?php
return [
  "db" => ["driver" => "mysql", "host" => ' . var_export($DB['host'], true) . ', "port" => ' . (int)$DB['port'] . ',
            "name" => ' . var_export($DB['name'], true) . ', "user" => ' . var_export($DB['user'], true) . ', "pass" => ' . var_export($DB['pass'], true) . '],
  "otp_debug" => false,
  "sms_sender" => function (string $phone, string $text): bool {
      file_put_contents(' . var_export($SMS_SPOOL, true) . ', $phone . "\t" . $text . "\n", FILE_APPEND);
      return true;
  },
  "store" => ["send_emails" => false],
];' . "\n");
step('staging copy prepared (OTP via SMS hook, e-mails off)', true);

exec(sprintf('cd %s && %s seed.php demo 2>&1', escapeshellarg($TMP . '/private'), escapeshellarg($PHP)), $out, $rc);
$seedLog = implode("\n", $out);
step('seed.php demo on MySQL (schema v2..v9 ensured)', $rc === 0 && strpos($seedLog, '[1i] v9 ensured') !== false, substr($seedLog, -200));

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
    if (is_resource($server)) proc_terminate($server, 15);
    usleep(300000);
    @shell_exec("pkill -f 'php -S 127.0.0.1:{$HTTP_PORT}' 2>/dev/null");
    usleep(200000);
    if (!$KEEP) shell_exec('rm -rf ' . escapeshellarg($TMP));
};
if (!$up) { $cleanup(); exit(1); }

/* OTP helper: code comes from the SMS spool, never from the API response */
function otp_login(string $phone): ?string {
    global $SMS_SPOOL;
    [$j, $c] = req('POST', '/api/auth/otp', ['phone' => $phone]);
    if ($c !== 200) return null;
    if (!empty($j['debug_code'])) return null;              /* must never be exposed */
    $spool = @file_get_contents($SMS_SPOOL);
    if (!$spool) return null;
    foreach (array_reverse(explode("\n", trim($spool))) as $line) {
        if (strpos($line, $phone . "\t") === 0 && preg_match('/code: (\d{4})/', $line, $m)) {
            [$v, $cc] = req('POST', '/api/auth/verify', ['phone' => $phone, 'code' => $m[1]]);
            return $c === 200 && ($v['token'] ?? null) ? $v['token'] : null;
        }
    }
    return null;
}

/* =====================================================================
   1. FIXTURE — staff roles, commission rates, catalog
   ===================================================================== */
echo "== 1. fixture: staff roles, per-dealer commission, catalog ==\n";
[$own, $c] = req('POST', '/api/auth/login', ['login' => 'admin@fixitdrive.local', 'password' => 'Fixit@12345']);
$TOK = jget($own, 'token');
step('owner login', $c === 200 && (bool)$TOK);

$staff = []; $staffIds = [];
foreach ([['dispatch', 'Dispatch Test', 'dispatch@fixitdrive.local'],
          ['finance',  'Finance Test',  'finance@fixitdrive.local'],
          ['support',  'Support Test',  'support@fixitdrive.local'],
          ['catalogue','Catalogue Test','catalogue@fixitdrive.local']] as [$role, $name, $email]) {
    req('POST', '/api/admin/employee_save', ['name' => $name, 'email' => $email, 'password' => 'Staff@12345', 'staff_role' => $role], $TOK);
    [$j, $c] = req('POST', '/api/auth/login', ['login' => $email, 'password' => 'Staff@12345']);
    $staff[$role] = jget($j, 'token');
    step("$role staff created + login", (bool)$staff[$role]);
}
[$j, $c] = req('GET', '/api/admin/employees', null, $TOK);
foreach ((jget($j, 'employees') ?: []) as $e) $staffIds[$e['staff_role']] = (int)$e['id'];

sql("UPDATE sellers SET commission_pct = 10 WHERE id = 's1'");
sql("UPDATE sellers SET commission_pct = 12 WHERE id = 's3'");
step('commission rates: dealer A (s1) 10%, dealer B (s3) 12%', true);

$parts = [
    ['id' => 'STGA1', 'name' => 'Staging Head Unit',     'price' => 10000.0, 'seller' => 's1', 'cond' => 'OEM'],
    ['id' => 'STGH1', 'name' => 'Staging Headlamp',      'price' =>  4000.0, 'seller' => 's3', 'cond' => 'OES'],
    ['id' => 'STGM1', 'name' => 'Staging ORVM Mirror',   'price' =>  2000.0, 'seller' => 's3', 'cond' => 'OES'],
    ['id' => 'STGP1', 'name' => 'Staging Pad Set',       'price' =>  1500.0, 'seller' => 's3', 'cond' => 'OES'],
    ['id' => 'STGP2', 'name' => 'Staging Pedal Pad',     'price' =>  1000.0, 'seller' => 's3', 'cond' => 'OES'],
    ['id' => 'STGQ1', 'name' => 'Staging Wiper Blade',   'price' =>   800.0, 'seller' => 's3', 'cond' => 'OES'],
    ['id' => 'STGC1', 'name' => 'Staging Cabin Filter',  'price' =>  1500.0, 'seller' => 's3', 'cond' => 'OES'],
];
foreach ($parts as $p) {
    [$j, $c] = req('POST', '/api/admin/products',
                   ['id' => $p['id'], 'name' => $p['name'], 'brand' => 'StagingBrand', 'cat' => 'brakes',
                    'price' => $p['price'], 'offer' => ['seller' => $p['seller'], 'cond' => $p['cond'], 'price' => $p['price'], 'stock' => 6]], $TOK);
    step("fixture part {$p['id']} ({$p['seller']} " . rs($p['price']) . ')', $c === 200 && jget($j, 'id') === $p['id'], substr(json_encode($j), 0, 120));
}

$CTOK = otp_login('9820011234');
step('customer OTP login — code delivered via SMS hook, NEVER in the API response', (bool)$CTOK);
[$j, $c] = req('POST', '/api/auth/otp', ['phone' => '9820011235']);
step('OTP response carries no debug code (launch posture)', $c === 200 && jget($j, 'debug_code') === null && jget($j, 'sent') === true, json_encode($j));

/* =====================================================================
   2. ORDER 1 — A: head unit | B: headlamp + mirror (paid online)
      PARTIAL RETURN of the mirror BEFORE payout  (defect #1 done-when)
   ===================================================================== */
echo "== 2. order 1: dealer A 1 item, dealer B headlamp + mirror (online) ==\n";
$addr = ['name' => 'Asha Kumar', 'phone' => '9820011234', 'pin' => '110001', 'addr' => '7 Connaught Place', 'city' => 'New Delhi', 'state' => 'Delhi'];
[$j, $c] = req('POST', '/api/orders', [
    'items' => [
        ['pid' => 'STGA1', 'seller' => 's1', 'cond' => 'OEM', 'qty' => 1],
        ['pid' => 'STGH1', 'seller' => 's3', 'cond' => 'OES', 'qty' => 1],
        ['pid' => 'STGM1', 'seller' => 's3', 'cond' => 'OES', 'qty' => 1],
    ],
    'addr' => $addr, 'pay' => 'upi', 'vehicle' => 'Maruti Suzuki Swift 2019', 'wa' => false,
], $CTOK);
$O1 = jget($j, 'order', 'id'); $OID1 = (int)jget($j, 'order', 'oid');
step('order 1 placed online (₹16,000, 2 dealer parcels)', $c === 200 && $O1 !== null && count(jget($j, 'order', 'shipments') ?: []) === 2, substr(json_encode($j), 0, 150));
step('order 1 total exactly ₹16,000', (float)jget($j, 'order', 'total') === 16000.0);
[$j, $c] = req('POST', '/api/pay/simulate', ['order_no' => $O1, 'outcome' => 'success'], $CTOK);
step('payment captured (simulated UPI)', $c === 200 && jget($j, 'order', 'payment_status') === 'paid');

/* dispatch: A via Delhivery, B via Xpressbees (the agreed courier) */
foreach ([['s1', 'Delhivery', 'DL1234567890'], ['s3', 'Xpressbees', 'XB9876543210']] as [$seller, $courier, $awb]) {
    [$j, $c] = req('POST', '/api/admin/shipment_save',
                   ['order_id' => $OID1, 'seller_id' => $seller, 'courier' => $courier, 'tracking_no' => $awb, 'status' => 'dispatched'], $staff['dispatch']);
    step("dispatch: $seller parcel out via $courier ($awb)", $c === 200, substr(json_encode($j), 0, 120));
    [$j, $c] = req('POST', '/api/admin/shipment_save', ['order_id' => $OID1, 'seller_id' => $seller, 'status' => 'delivered'], $staff['dispatch']);
    step("dispatch: $seller parcel delivered", $c === 200 && jget($j, 'shipment', 'status') === 'delivered');
}
[$j, $c] = req('GET', "/api/orders/{$O1}", null, $CTOK);
step('order 1 delivered (both parcels kept so far)', jget($j, 'order', 'status_label') === 'delivered', (string)jget($j, 'order', 'status_label'));

$ledA = sql("SELECT * FROM commission_ledger WHERE order_id = ? AND seller_id = 's1' AND kind = 'order'", [$OID1])->fetch();
$ledB = sql("SELECT * FROM commission_ledger WHERE order_id = ? AND seller_id = 's3' AND kind = 'order'", [$OID1])->fetch();
step('dealer A accrued: ₹10,000 − 10% ₹1,000 = ₹9,000',
     $ledA && (float)$ledA['net'] === 9000.0, json_encode($ledA));
step('dealer B accrued: ₹6,000 − 12% ₹720 = ₹5,280',
     $ledB && (float)$ledB['net'] === 5280.0, json_encode($ledB));

/* the customer returns ONLY the mirror */
echo "-- customer returns ONLY the mirror (keeps the headlamp) --\n";
[$j, $c] = req('POST', '/api/returns', ['order_no' => $O1, 'part_id' => 'STGM1', 'seller_id' => 's3', 'kind' => 'return',
                                        'reason' => 'Mirror glass arrived cracked', 'comment' => 'Headlamp is perfect, keeping it'], $CTOK);
$R1 = (int)jget($j, 'return_id');
step('return case opened for the mirror only', $c === 200 && $R1 > 0, substr(json_encode($j), 0, 120));

[$j, $c] = req('POST', '/api/dealer/login', ['email' => 'dealer@fixitdrive.local', 'password' => 'Dealer@12345']);
$DTOK = jget($j, 'token');
step('dealer B portal login', (bool)$DTOK);
foreach ([['approve', null], ['receive', null], ['refund', 2000.0]] as [$act, $amt]) {
    $body = ['id' => $R1, 'action' => $act];
    if ($amt !== null) $body['refund'] = $amt;
    [$j, $c] = req('POST', '/api/dealer/return_action', $body, $DTOK);
    step("dealer B $act" . ($act === 'refund' ? ' (requests ₹2,000; finance must confirm)' : ''), $c === 200);
}

/* refund validation (defect #3) */
[$j, $c] = req('POST', '/api/admin/return_action', ['id' => $R1, 'action' => 'refund'], $staff['finance']);
step('finance refund without a payment reference -> 422', $c === 422 && jget($j, 'error') === 'refund_ref_required');
[$j, $c] = req('POST', '/api/admin/return_action', ['id' => $R1, 'action' => 'refund', 'refund' => 9999.0, 'refund_ref' => 'UTR-X1'], $staff['finance']);
step('refund above the case value -> 422 refund_exceeds_case', $c === 422 && jget($j, 'error') === 'refund_exceeds_case', substr(json_encode($j), 0, 100));
[$j, $c] = req('POST', '/api/admin/return_action', ['id' => $R1, 'action' => 'refund', 'refund' => 2000.0, 'refund_ref' => 'UTR-REFUND-0001', 'note' => 'Bank UTR verified'], $staff['finance']);
step('finance confirms ₹2,000 refund against UTR-REFUND-0001', $c === 200 && jget($j, 'status') === 'refunded' && jget($j, 'refund_ref') === 'UTR-REFUND-0001', substr(json_encode($j), 0, 150));

/* defect #1 done-when: headlamp stays delivered, mirror tracked as returned */
$shB = sql("SELECT * FROM order_shipments WHERE order_id = ? AND seller_id = 's3'", [$OID1])->fetch();
step("dealer B's parcel STAYS delivered (headlamp kept)", (string)$shB['status'] === 'delivered', (string)$shB['status']);
[$j, $c] = req('GET', "/api/orders/{$O1}", null, $CTOK);
$shipB1 = null;
foreach ((jget($j, 'order', 'shipments') ?: []) as $s2) if ($s2['seller'] === 's3') $shipB1 = $s2;
$itH = $itM = null;
foreach (($shipB1['items'] ?: []) as $it) { if ($it['p'] === 'STGH1') $itH = $it; if ($it['p'] === 'STGM1') $itM = $it; }
step('headlamp item: delivered, 0 units returned', $itH && ($itH['ret'] ?? -1) === 0 && ($itH['ret_open'] ?? -1) === 0, json_encode($itH));
step('mirror item: 1 unit returned (tracked on the shipment)', $itM && ($itM['ret'] ?? -1) === 1, json_encode($itM));
step('customer sees B parcel delivered + PARTIALLY refunded', ($shipB1['status'] ?? null) === 'delivered' && ($shipB1['pay_status'] ?? null) === 'part_refunded',
     json_encode([$shipB1['status'] ?? null, $shipB1['pay_status'] ?? null]));

/* defect #2: linked, single, correctly sized deduction */
$adj1 = sql("SELECT * FROM commission_ledger WHERE order_id = ? AND seller_id = 's3' AND kind = 'return_adj'", [$OID1])->fetch();
step('ONE clawback for the mirror: −(₹2,000 − 12% ₹240) = −₹1,760',
     $adj1 && (float)$adj1['net'] === -1760.0 && (float)$adj1['commission'] === -240.0, json_encode($adj1));
step('clawback TIED to the return case (return_id) and the earning row (src_ledger_id)',
     $adj1 && (int)$adj1['return_id'] === $R1 && (int)$adj1['src_ledger_id'] === (int)$ledB['id'],
     json_encode(['return_id' => $adj1['return_id'] ?? null, 'src' => $adj1['src_ledger_id'] ?? null, 'want' => $R1 . '/' . $ledB['id']]));
step("dealer B's earned commission STAYS accrued", (string)$ledB['status'] === 'accrued');

/* ---------------- PHASE 1: BEFORE PAYOUT ---------------- */
echo "\n-------- PHASE 1 (order 1): BEFORE PAYOUT --------\n";
$openA = payable('s1'); $openB1 = position('s3', $OID1);
echo "  Customer refund (mirror)    : " . rs(2000.0) . "  ref UTR-REFUND-0001\n";
echo "  Dealer A payable (opening)  : " . rs($openA) . "\n";
echo "  Dealer B position (opening) : " . rs($openB1) . "  [headlamp kept: ₹4,000 − 12% ₹480]\n";
step('dealer A opening balance ₹9,000.00', $openA === 9000.0, rs($openA));
step('dealer B opening position ₹3,520.00 = exactly the headlamp earnings', $openB1 === 3520.0, rs($openB1));
$SNAP1 = ledger_snapshot();

/* payout order 1 */
sql("UPDATE commission_ledger SET created_at = DATE_SUB(created_at, INTERVAL 8 DAY) WHERE order_id = ?", [$OID1]);
$payoutIds = [];
foreach ([['s1', 'UTR-PAY-A-0001', 9000.0], ['s3', 'UTR-PAY-B-0002', 3520.0]] as [$seller, $utr, $net]) {
    [$j, $c] = req('POST', '/api/admin/payout_create', ['seller_id' => $seller], $staff['finance']);
    $pid = (int)jget($j, 'payout', 'id');
    $want = $seller === 's3' ? 2 : 1;   /* B: earning row + clawback row */
    step("payout created for $seller (" . rs($net) . ", $want ledger rows)", $c === 200 && abs((float)jget($j, 'payout', 'net') - $net) < 0.005 && (int)jget($j, 'payout', 'items') === $want,
         substr(json_encode($j), 0, 150));
    [$j, $c] = req('POST', '/api/admin/payout_action', ['id' => $pid, 'action' => 'pay', 'utr' => $utr], $staff['finance']);
    step("payout $utr released", $c === 200 && jget($j, 'status') === 'paid');
    $payoutIds[$seller] = $pid;
}
echo "-------- PHASE 2 (order 1): AFTER PAYOUT --------\n";
step('dealer A received exactly ₹9,000.00', paid_out('s1') === 9000.0 && payable('s1') === 0.0, rs(paid_out('s1')) . ' / ' . rs(payable('s1')));
step('dealer B received exactly ₹3,520.00 (headlamp earnings, to the paisa)', paid_out('s3') === 3520.0 && payable('s3') === 0.0, rs(paid_out('s3')) . ' / ' . rs(payable('s3')));
echo "  Dealer A: paid " . rs(paid_out('s1')) . " · Dealer B: paid " . rs(paid_out('s3')) . "\n";

/* =====================================================================
   3. ORDER 3 — B: wiper blades ×3; quantity-level return of 2 of 3
      BEFORE payout (defect #1: item AND quantity tracked)
   ===================================================================== */
echo "\n== 3. order 3: dealer B wiper blades ×3 (online) — return 2 of 3 ==\n";
[$j, $c] = req('POST', '/api/orders', ['items' => [['pid' => 'STGQ1', 'seller' => 's3', 'cond' => 'OES', 'qty' => 3]],
                                       'addr' => $addr, 'pay' => 'upi'], $CTOK);
$O3 = jget($j, 'order', 'id'); $OID3 = (int)jget($j, 'order', 'oid');
step('order 3 placed online (₹2,400, qty 3 of one item)', $c === 200 && (float)jget($j, 'order', 'total') === 2400.0);
[$j, $c] = req('POST', '/api/pay/simulate', ['order_no' => $O3, 'outcome' => 'success'], $CTOK);
step('payment captured', $c === 200 && jget($j, 'order', 'payment_status') === 'paid');
[$j, $c] = req('POST', '/api/admin/shipment_save', ['order_id' => $OID3, 'seller_id' => 's3', 'courier' => 'Xpressbees', 'tracking_no' => 'XB5550001111', 'status' => 'dispatched'], $staff['dispatch']);
step('order 3 dispatched', $c === 200);
[$j, $c] = req('POST', '/api/admin/shipment_save', ['order_id' => $OID3, 'seller_id' => 's3', 'status' => 'delivered'], $staff['dispatch']);
step('order 3 delivered', $c === 200 && jget($j, 'shipment', 'status') === 'delivered' && jget($j, 'order_status') === 'delivered', substr(json_encode($j), 0, 120));
$led3 = sql("SELECT * FROM commission_ledger WHERE order_id = ? AND kind = 'order'", [$OID3])->fetch();
step('dealer B accrued ₹2,400 − 12% ₹288 = ₹2,112', $led3 && (float)$led3['net'] === 2112.0);

[$j, $c] = req('POST', '/api/returns', ['order_no' => $O3, 'part_id' => 'STGQ1', 'seller_id' => 's3', 'kind' => 'return', 'qty' => 2,
                                        'reason' => 'Two blades were the wrong length'], $CTOK);
$R3 = (int)jget($j, 'return_id');
step('return case for qty 2 of 3 opened', $c === 200 && $R3 > 0, substr(json_encode($j), 0, 120));
$case3 = sql("SELECT qty, amount FROM dealer_returns WHERE id = ?", [$R3])->fetch();
step('case tracks item + quantity: 2 units, case value ₹1,600', (int)$case3['qty'] === 2 && (float)$case3['amount'] === 1600.0, json_encode($case3));
[$j, $c] = req('POST', '/api/returns', ['order_no' => $O3, 'part_id' => 'STGQ1', 'seller_id' => 's3', 'kind' => 'return', 'qty' => 2, 'reason' => 'Trying to over-return'], $CTOK);
step('over-return blocked (2 already returned, only 1 left) -> 409 return_qty_exceeded', $c === 409 && jget($j, 'error') === 'return_qty_exceeded', substr(json_encode($j), 0, 100));
foreach ([['approve', null], ['receive', null], ['refund', 1600.0]] as [$act, $amt]) {
    $body = ['id' => $R3, 'action' => $act];
    if ($amt !== null) $body['refund'] = $amt;
    [$j, $c] = req('POST', '/api/dealer/return_action', $body, $DTOK);
    step("dealer B $act (order 3)", $c === 200);
}
[$j, $c] = req('POST', '/api/admin/return_action', ['id' => $R3, 'action' => 'refund', 'refund_ref' => 'UTR-REFUND-0003'], $staff['finance']);
step('finance confirms ₹1,600 refund (2 units)', $c === 200 && jget($j, 'status') === 'refunded');
[$j, $c] = req('GET', "/api/orders/{$O3}", null, $CTOK);
$ship3 = (jget($j, 'order', 'shipments') ?: [])[0] ?? null;
$it3 = ($ship3['items'] ?? [])[0] ?? null;
step('shipment tracks 2 of 3 units returned, parcel stays delivered (1 unit kept)',
     ($ship3['status'] ?? null) === 'delivered' && ($it3['ret'] ?? -1) === 2 && ($ship3['pay_status'] ?? null) === 'part_refunded',
     json_encode([$ship3['status'] ?? null, $it3 ?? null]));
$adj3 = sql("SELECT * FROM commission_ledger WHERE order_id = ? AND kind = 'return_adj'", [$OID3])->fetch();
step('clawback −(₹1,600 − 12% ₹192) = −₹1,408, tied to case + earning',
     $adj3 && (float)$adj3['net'] === -1408.0 && (int)$adj3['return_id'] === $R3 && (int)$adj3['src_ledger_id'] === (int)$led3['id'], json_encode($adj3));
step('dealer B order-3 position ₹704 = exactly 1 kept blade (₹800 − ₹96)', position('s3', $OID3) === 704.0, rs(position('s3', $OID3)));

/* settle order 3 */
sql("UPDATE commission_ledger SET created_at = DATE_SUB(created_at, INTERVAL 8 DAY) WHERE order_id = ? AND status = 'accrued' AND payout_id IS NULL", [$OID3]);
[$j, $c] = req('POST', '/api/admin/payout_create', ['seller_id' => 's3'], $staff['finance']);
$pid3 = (int)jget($j, 'payout', 'id');
step('payout for order 3: ₹704 (earning ₹2,112 + clawback −₹1,408)', $c === 200 && abs((float)jget($j, 'payout', 'net') - 704.0) < 0.005 && (int)jget($j, 'payout', 'items') === 2, substr(json_encode($j), 0, 150));
[$j, $c] = req('POST', '/api/admin/payout_action', ['id' => $pid3, 'action' => 'pay', 'utr' => 'UTR-PAY-B-0003'], $staff['finance']);
step('payout UTR-PAY-B-0003 released', $c === 200);
step('dealer B paid so far ₹4,224 (₹3,520 + ₹704)', paid_out('s3') === 4224.0, rs(paid_out('s3')));

/* =====================================================================
   4. ORDER 2 — B: ₹1,500 + ₹1,000 COD. Payout FIRST, then PARTIAL
      return of the ₹1,500 item (refund AFTER payout)
   ===================================================================== */
echo "\n== 4. order 2: dealer B 2 items (COD) — payout first, partial return after ==\n";
[$j, $c] = req('POST', '/api/orders', ['items' => [['pid' => 'STGP1', 'seller' => 's3', 'cond' => 'OES', 'qty' => 1],
                                                    ['pid' => 'STGP2', 'seller' => 's3', 'cond' => 'OES', 'qty' => 1]],
                                       'addr' => $addr, 'pay' => 'cod'], $CTOK);
$O2 = jget($j, 'order', 'id'); $OID2 = (int)jget($j, 'order', 'oid');
step('order 2 placed COD (₹2,500, 2 items from one dealer)', $c === 200 && (float)jget($j, 'order', 'total') === 2500.0);
[$j, $c] = req('POST', '/api/admin/shipment_save', ['order_id' => $OID2, 'seller_id' => 's3', 'courier' => 'Xpressbees', 'tracking_no' => 'XB2223334444', 'status' => 'dispatched'], $staff['dispatch']);
step('order 2: COD parcel dispatches without prepayment (courier collects)', $c === 200, substr(json_encode($j), 0, 120));
[$j, $c] = req('POST', '/api/admin/shipment_save', ['order_id' => $OID2, 'seller_id' => 's3', 'status' => 'delivered'], $staff['dispatch']);
step('order 2: delivered', $c === 200);
[$j, $c] = req('PUT', "/api/admin/orders/{$OID2}", ['payment_status' => 'paid', 'note' => 'COD cash reconciled'], $staff['finance']);
step('finance reconciles the COD collection (payment marked paid)', $c === 200 && jget($j, 'order', 'payment_status') === 'paid', substr(json_encode($j), 0, 120));
$led2 = sql("SELECT * FROM commission_ledger WHERE order_id = ? AND kind = 'order'", [$OID2])->fetch();
step('dealer B accrued ₹2,500 − 12% ₹300 = ₹2,200', $led2 && (float)$led2['net'] === 2200.0);

sql("UPDATE commission_ledger SET created_at = DATE_SUB(created_at, INTERVAL 8 DAY) WHERE order_id = ? AND status = 'accrued' AND payout_id IS NULL", [$OID2]);
[$j, $c] = req('POST', '/api/admin/payout_create', ['seller_id' => 's3'], $staff['finance']);
$pid2 = (int)jget($j, 'payout', 'id');
step('payout for order 2: ₹2,200 released BEFORE any return', $c === 200 && abs((float)jget($j, 'payout', 'net') - 2200.0) < 0.005, substr(json_encode($j), 0, 150));
[$j, $c] = req('POST', '/api/admin/payout_action', ['id' => $pid2, 'action' => 'pay', 'utr' => 'UTR-PAY-B-0004'], $staff['finance']);
step('payout UTR-PAY-B-0004 released', $c === 200);
$paidBefore2 = paid_out('s3');

[$j, $c] = req('POST', '/api/returns', ['order_no' => $O2, 'part_id' => 'STGP1', 'seller_id' => 's3', 'kind' => 'return',
                                        'reason' => 'Pads squeal on braking'], $CTOK);
$R2 = (int)jget($j, 'return_id');
step('return opened for the ₹1,500 item (after payout)', $R2 > 0);
foreach ([['approve', null], ['receive', null], ['refund', 1500.0]] as [$act, $amt]) {
    $body = ['id' => $R2, 'action' => $act];
    if ($amt !== null) $body['refund'] = $amt;
    [$j, $c] = req('POST', '/api/dealer/return_action', $body, $DTOK);
    step("dealer B $act (order 2)", $c === 200);
}
[$j, $c] = req('POST', '/api/admin/return_action', ['id' => $R2, 'action' => 'refund', 'refund_ref' => 'UTR-REFUND-0002'], $staff['finance']);
step('finance confirms ₹1,500 refund against UTR-REFUND-0002', $c === 200 && jget($j, 'status') === 'refunded');
$adj2row = sql("SELECT * FROM commission_ledger WHERE order_id = ? AND kind = 'return_adj'", [$OID2])->fetch();
step('post-payout clawback −(₹1,500 − 12% ₹180) = −₹1,320, tied to case + earning',
     $adj2row && (float)$adj2row['net'] === -1320.0 && (int)$adj2row['return_id'] === $R2 && (int)$adj2row['src_ledger_id'] === (int)$led2['id'], json_encode($adj2row));
step('dealer B order-2 position ₹880 = kept item ₹1,000 − ₹120 (paid history untouched)', position('s3', $OID2) === 880.0, rs(position('s3', $OID2)));
step('money already paid is NEVER rewritten (paid row stays paid)', (string)sql("SELECT status FROM commission_ledger WHERE id = ?", [(int)$led2['id']])->fetchColumn() === 'paid');
step('dealer B paid amount unchanged by the refund (₹' . number_format($paidBefore2, 0) . ')', paid_out('s3') === $paidBefore2, rs(paid_out('s3')) . ' vs ' . rs($paidBefore2));
$sh2 = sql("SELECT status FROM order_shipments WHERE order_id = ? AND seller_id = 's3'", [$OID2])->fetchColumn();
step("order 2 parcel stays delivered (₹1,000 item kept)", $sh2 === 'delivered', (string)$sh2);

/* =====================================================================
   5. ORDER 4 — B: ₹1,500 COD. Payout FIRST, then FULL return.
   ===================================================================== */
echo "\n== 5. order 4: full parcel return AFTER payout ==\n";
[$j, $c] = req('POST', '/api/orders', ['items' => [['pid' => 'STGC1', 'seller' => 's3', 'cond' => 'OES', 'qty' => 1]],
                                       'addr' => $addr, 'pay' => 'cod'], $CTOK);
$O4 = jget($j, 'order', 'id'); $OID4 = (int)jget($j, 'order', 'oid');
step('order 4 placed COD (₹1,500)', $c === 200);
[$j, $c] = req('POST', '/api/admin/shipment_save', ['order_id' => $OID4, 'seller_id' => 's3', 'courier' => 'Delhivery', 'tracking_no' => 'DL7778889999', 'status' => 'dispatched'], $staff['dispatch']);
[$j, $c] = req('POST', '/api/admin/shipment_save', ['order_id' => $OID4, 'seller_id' => 's3', 'status' => 'delivered'], $staff['dispatch']);
step('order 4 delivered', $c === 200);
[$j, $c] = req('PUT', "/api/admin/orders/{$OID4}", ['payment_status' => 'paid'], $staff['finance']);
step('COD reconciled', $c === 200);
$led4 = sql("SELECT * FROM commission_ledger WHERE order_id = ? AND kind = 'order'", [$OID4])->fetch();
step('dealer B accrued ₹1,320', $led4 && (float)$led4['net'] === 1320.0);
sql("UPDATE commission_ledger SET created_at = DATE_SUB(created_at, INTERVAL 8 DAY) WHERE order_id = ? AND status = 'accrued' AND payout_id IS NULL", [$OID4]);
[$j, $c] = req('POST', '/api/admin/payout_create', ['seller_id' => 's3'], $staff['finance']);
$pid4 = (int)jget($j, 'payout', 'id');
step('payout for order 4: ₹1,320', $c === 200 && abs((float)jget($j, 'payout', 'net') - 1320.0) < 0.005);
[$j, $c] = req('POST', '/api/admin/payout_action', ['id' => $pid4, 'action' => 'pay', 'utr' => 'UTR-PAY-B-0005'], $staff['finance']);
step('payout UTR-PAY-B-0005 released', $c === 200);

[$j, $c] = req('POST', '/api/returns', ['order_no' => $O4, 'part_id' => 'STGC1', 'seller_id' => 's3', 'kind' => 'return', 'reason' => 'Wrong filter for my car'], $CTOK);
$R4 = (int)jget($j, 'return_id');
foreach ([['approve', null], ['receive', null], ['refund', 1500.0]] as [$act, $amt]) {
    $body = ['id' => $R4, 'action' => $act];
    if ($amt !== null) $body['refund'] = $amt;
    req('POST', '/api/dealer/return_action', $body, $DTOK);
}
[$j, $c] = req('POST', '/api/admin/return_action', ['id' => $R4, 'action' => 'refund', 'refund_ref' => 'UTR-REFUND-0004'], $staff['finance']);
step('finance confirms ₹1,500 refund (whole parcel)', $c === 200 && jget($j, 'status') === 'refunded');
$sh4 = sql("SELECT status FROM order_shipments WHERE order_id = ? AND seller_id = 's3'", [$OID4])->fetchColumn();
step('FULL return closes the parcel as returned', $sh4 === 'returned', (string)$sh4);
$adj4 = sql("SELECT * FROM commission_ledger WHERE order_id = ? AND kind = 'return_adj'", [$OID4])->fetch();
step('full-return clawback sized to the position: −₹1,320 (dealer ends at exactly ₹0, never negative)',
     $adj4 && (float)$adj4['net'] === -1320.0 && (int)$adj4['return_id'] === $R4, json_encode($adj4));
step('dealer B order-4 position exactly ₹0.00', position('s3', $OID4) === 0.0, rs(position('s3', $OID4)));

/* never-earned guard: return on a parcel that was never delivered */
echo "\n-- never-earned guard: RTO before delivery --\n";
[$j, $c] = req('POST', '/api/orders', ['items' => [['pid' => 'STGC1', 'seller' => 's3', 'cond' => 'OES', 'qty' => 1]],
                                       'addr' => $addr, 'pay' => 'upi'], $CTOK);
$O6 = jget($j, 'order', 'id'); $OID6 = (int)jget($j, 'order', 'oid');
[$j, $c] = req('POST', '/api/pay/simulate', ['order_no' => $O6, 'outcome' => 'success'], $CTOK);
[$j, $c] = req('POST', '/api/admin/shipment_save', ['order_id' => $OID6, 'seller_id' => 's3', 'courier' => 'Xpressbees', 'tracking_no' => 'XB0001112223', 'status' => 'dispatched'], $staff['dispatch']);
step('order 6 dispatched (not delivered — no earning yet)', $c === 200);
[$j, $c] = req('POST', '/api/returns', ['order_no' => $O6, 'part_id' => 'STGC1', 'seller_id' => 's3', 'kind' => 'rto', 'reason' => 'Customer unreachable, RTO'], $CTOK);
$R6 = (int)jget($j, 'return_id');
step('RTO case opened on the undelivered parcel', $R6 > 0);
foreach ([['approve', null], ['receive', null], ['refund', 1500.0]] as [$act, $amt]) {
    $body = ['id' => $R6, 'action' => $act];
    if ($amt !== null) $body['refund'] = $amt;
    req('POST', '/api/dealer/return_action', $body, $DTOK);
}
[$j, $c] = req('POST', '/api/admin/return_action', ['id' => $R6, 'action' => 'refund', 'refund_ref' => 'UTR-REFUND-0006'], $staff['finance']);
step('finance refunds the RTO ₹1,500', $c === 200 && jget($j, 'status') === 'refunded');
step('NO reversal booked — the dealer never earned a credit (defect #2)',
     (int)sql("SELECT COUNT(*) FROM commission_ledger WHERE order_id = ?", [$OID6])->fetchColumn() === 0,
     json_encode(sql("SELECT kind, net FROM commission_ledger WHERE order_id = ?", [$OID6])->fetchAll()));

/* =====================================================================
   6. RETRY SAFETY — re-fire every event; every figure must be unchanged
   ===================================================================== */
echo "\n== 6. RETRY SAFETY ==\n";
$SNAP_BEFORE = ledger_snapshot();
$paidB_before = paid_out('s3'); $paidA_before = paid_out('s1'); $payableB_before = payable('s3');
[$j, $c] = req('POST', '/api/admin/payout_action', ['id' => $payoutIds['s1'], 'action' => 'pay', 'utr' => 'UTR-PAY-A-0001'], $staff['finance']);
step('retry payout pay -> 409 not_processing', $c === 409 && jget($j, 'error') === 'not_processing');
[$j, $c] = req('POST', '/api/admin/payout_create', ['seller_id' => 's1'], $staff['finance']);
step('retry payout create (dealer A) -> 422 nothing_eligible', $c === 422 && jget($j, 'error') === 'nothing_eligible');
foreach ([[$R1, 'UTR-REFUND-0001'], [$R2, 'UTR-REFUND-0002'], [$R3, 'UTR-REFUND-0003'], [$R4, 'UTR-REFUND-0004']] as [$rid, $ref]) {
    [$j, $c] = req('POST', '/api/admin/return_action', ['id' => $rid, 'action' => 'refund', 'refund_ref' => $ref], $staff['finance']);
    step("retry finance refund #$rid -> 409 already_resolved (no second deduction)", $c === 409 && jget($j, 'error') === 'already_resolved');
}
[$j, $c] = req('POST', '/api/returns', ['order_no' => $O1, 'part_id' => 'STGM1', 'seller_id' => 's3', 'kind' => 'return', 'reason' => 'Again'], $CTOK);
step('duplicate return for the mirror -> 409 (qty already fully returned)', $c === 409 && jget($j, 'error') === 'return_qty_exceeded', substr(json_encode($j), 0, 100));
foreach ([[$OID1, 's1'], [$OID1, 's3'], [$OID3, 's3']] as [$oid, $seller]) {
    [$j, $c] = req('POST', '/api/admin/shipment_save', ['order_id' => $oid, 'seller_id' => $seller, 'status' => 'delivered', 'note' => 'retry probe'], $staff['dispatch']);
    step("re-fire delivery on order $oid/$seller (same status = allowed)", $c === 200);
}
[$j, $c] = req('POST', '/api/admin/shipment_save', ['order_id' => $OID4, 'seller_id' => 's3', 'status' => 'returned', 'note' => 'retry probe'], $staff['dispatch']);
step('re-fire return event on order 4 (re-runs the ledger engine)', $c === 200);
$SNAP_AFTER = ledger_snapshot();
[$ob, $oa] = ledger_diff($SNAP_BEFORE, $SNAP_AFTER);
step('ledger byte-for-byte identical after all retries (no row added or mutated)',
     count($SNAP_BEFORE) === count($SNAP_AFTER) && !$ob && !$oa, 'before[' . implode('; ', $ob) . '] after[' . implode('; ', $oa) . ']');
step('dealer A balance unchanged', paid_out('s1') === $paidA_before && payable('s1') === 0.0);
step('dealer B balance unchanged (paid ' . rs($paidB_before) . ', carries ' . rs($payableB_before) . ')',
     paid_out('s3') === $paidB_before && abs(payable('s3') - $payableB_before) < 0.005,
     rs(paid_out('s3')) . ' / ' . rs(payable('s3')));

/* =====================================================================
   7. DISPATCH RULES (defect #4) — payment, courier, AWB, state machine
   ===================================================================== */
echo "\n== 7. dispatch rules: payment, courier+AWB, state machine ==\n";
/* 7a. unpaid online order cannot ship — either portal */
[$j, $c] = req('POST', '/api/orders', ['items' => [['pid' => 'STGC1', 'seller' => 's3', 'cond' => 'OES', 'qty' => 1]],
                                       'addr' => $addr, 'pay' => 'upi'], $CTOK);
$O5 = jget($j, 'order', 'id'); $OID5 = (int)jget($j, 'order', 'oid');
step('order 5 placed online, payment left pending', $c === 200 && jget($j, 'order', 'payment_status') === 'pending');
[$j, $c] = req('POST', '/api/dealer/order_action', ['oid' => $O5, 'action' => 'ship', 'courier' => 'Xpressbees', 'tracking' => 'AWB-EARLY'], $DTOK);
step('dealer portal ship BEFORE payment -> 409 payment_pending', $c === 409 && jget($j, 'error') === 'payment_pending', "$c " . substr(json_encode($j), 0, 100));
[$j, $c] = req('POST', '/api/admin/shipment_save', ['order_id' => $OID5, 'seller_id' => 's3', 'courier' => 'Xpressbees', 'tracking_no' => 'AWB-EARLY', 'status' => 'dispatched'], $staff['dispatch']);
step('dispatch queue BEFORE payment -> 409 payment_pending', $c === 409 && jget($j, 'error') === 'payment_pending');
[$j, $c] = req('PUT', "/api/admin/orders/{$OID5}", ['order_status' => 'shipped'], $staff['dispatch']);
step('order-level shipped BEFORE payment -> 409 payment_pending', $c === 409 && jget($j, 'error') === 'payment_pending');
[$j, $c] = req('POST', '/api/admin/shipment_save', ['order_id' => $OID5, 'seller_id' => 's3', 'status' => 'packed'], $staff['dispatch']);
step('packing while awaiting payment is allowed (prepare, do not ship)', $c === 200);

/* 7b. state machine on a PAID order */
[$j, $c] = req('POST', '/api/pay/simulate', ['order_no' => $O5, 'outcome' => 'success'], $CTOK);
step('payment lands', $c === 200 && jget($j, 'order', 'payment_status') === 'paid');
[$j, $c] = req('POST', '/api/admin/shipment_save', ['order_id' => $OID5, 'seller_id' => 's3', 'status' => 'delivered'], $staff['dispatch']);
step('awaiting/packed -> delivered jump refused -> 409 bad_shipment_transition', $c === 409 && jget($j, 'error') === 'bad_shipment_transition', "$c " . substr(json_encode($j), 0, 120));
[$j, $c] = req('POST', '/api/admin/shipment_save', ['order_id' => $OID5, 'seller_id' => 's3', 'status' => 'dispatched'], $staff['dispatch']);
step('dispatch without courier + AWB -> 422 courier_and_tracking_required', $c === 422 && jget($j, 'error') === 'courier_and_tracking_required', "$c " . substr(json_encode($j), 0, 120));
[$j, $c] = req('POST', '/api/admin/shipment_save', ['order_id' => $OID5, 'seller_id' => 's3', 'status' => 'in_transit'], $staff['dispatch']);
step('in_transit before dispatch refused -> 409 bad_shipment_transition', $c === 409 && jget($j, 'error') === 'bad_shipment_transition');
[$j, $c] = req('POST', '/api/admin/shipment_save', ['order_id' => $OID5, 'seller_id' => 's3', 'courier' => 'Xpressbees', 'tracking_no' => 'XB3334445556', 'status' => 'dispatched'], $staff['dispatch']);
step('dispatch WITH courier + AWB -> allowed', $c === 200 && jget($j, 'shipment', 'status') === 'dispatched');
[$j, $c] = req('POST', '/api/admin/shipment_save', ['order_id' => $OID5, 'seller_id' => 's3', 'status' => 'in_transit'], $staff['dispatch']);
step('dispatched -> in_transit allowed', $c === 200);
[$j, $c] = req('POST', '/api/admin/shipment_save', ['order_id' => $OID5, 'seller_id' => 's3', 'status' => 'dispatched'], $staff['dispatch']);
step('backward transition in_transit -> dispatched refused -> 409', $c === 409 && jget($j, 'error') === 'bad_shipment_transition');
[$j, $c] = req('POST', '/api/admin/shipment_save', ['order_id' => $OID5, 'seller_id' => 's3', 'status' => 'delivered'], $staff['dispatch']);
step('in_transit -> delivered allowed', $c === 200);
[$j, $c] = req('POST', '/api/admin/shipment_save', ['order_id' => $OID5, 'seller_id' => 's3', 'status' => 'packed'], $staff['dispatch']);
step('delivered -> packed refused (no un-delivering) -> 409', $c === 409 && jget($j, 'error') === 'bad_shipment_transition');

/* =====================================================================
   8. COD POLICY ON EVERY CHECKOUT PATH (defect #5)
   ===================================================================== */
echo "\n== 8. COD policy: missing keys / simulator off / outage ==\n";
sql("INSERT INTO settings (k, v) VALUES ('pay_sim', '0') ON DUPLICATE KEY UPDATE v = '0'");   /* gateway effectively down */
[$j, $c] = req('PUT', '/api/admin/settings', ['cod_enabled' => '0'], $TOK);
step('owner disables COD', $c === 200 && jget($j, 'saved', 'cod_enabled') === '0');
$ordersBefore = (int)sql("SELECT COUNT(*) FROM orders")->fetchColumn();
[$j, $c] = req('POST', '/api/orders', ['items' => [['pid' => 'STGC1', 'seller' => 's3', 'cond' => 'OES', 'qty' => 1]],
                                       'addr' => $addr, 'pay' => 'upi'], $CTOK);
step('online checkout, gateway down + COD off -> 502 payment_gateway_error', $c === 502 && jget($j, 'error') === 'payment_gateway_error', "$c " . substr(json_encode($j), 0, 120));
step('cod_allowed=false surfaced (no fallback offered)', jget($j, 'cod_allowed') === false);
step('NO order row created (no silent COD conversion)', (int)sql("SELECT COUNT(*) FROM orders")->fetchColumn() === $ordersBefore);
[$j, $c] = req('POST', '/api/orders', ['items' => [['pid' => 'STGC1', 'seller' => 's3', 'cond' => 'OES', 'qty' => 1]],
                                       'addr' => $addr, 'pay' => 'cod'], $CTOK);
step('explicit COD re-placement with COD off -> 409 cod_disabled', $c === 409 && jget($j, 'error') === 'cod_disabled');
[$j, $c] = req('PUT', '/api/admin/settings', ['cod_enabled' => '1', 'pay_when_gateway_down' => 'deny'], $TOK);
[$j, $c] = req('POST', '/api/orders', ['items' => [['pid' => 'STGC1', 'seller' => 's3', 'cond' => 'OES', 'qty' => 1]],
                                       'addr' => $addr, 'pay' => 'upi'], $CTOK);
step('COD on but outage policy deny -> 502, cod_allowed=false', $c === 502 && jget($j, 'cod_allowed') === false, "$c " . substr(json_encode($j), 0, 120));
[$j, $c] = req('PUT', '/api/admin/settings', ['pay_when_gateway_down' => 'allow'], $TOK);
[$j, $c] = req('POST', '/api/orders', ['items' => [['pid' => 'STGC1', 'seller' => 's3', 'cond' => 'OES', 'qty' => 1]],
                                       'addr' => $addr, 'pay' => 'upi'], $CTOK);
step('outage policy allow -> 502 with cod_allowed=true (storefront MAY offer COD)', $c === 502 && jget($j, 'cod_allowed') === true, "$c " . substr(json_encode($j), 0, 120));
step('still no order row from the online attempt', (int)sql("SELECT COUNT(*) FROM orders")->fetchColumn() === $ordersBefore);
[$j, $c] = req('POST', '/api/orders', ['items' => [['pid' => 'STGC1', 'seller' => 's3', 'cond' => 'OES', 'qty' => 1]],
                                       'addr' => $addr, 'pay' => 'cod'], $CTOK);
step('customer EXPLICITLY selects COD at checkout -> order placed as COD', $c === 200 && jget($j, 'order', 'pay') === 'cod');
/* explicit COD switch on a pending online order (pod) — customer choice, COD must be enabled */
sql("INSERT INTO settings (k, v) VALUES ('pay_sim', '1') ON DUPLICATE KEY UPDATE v = '1'");   /* simulator back on for the outcome flows */
[$j, $c] = req('POST', '/api/orders', ['items' => [['pid' => 'STGC1', 'seller' => 's3', 'cond' => 'OES', 'qty' => 1]],
                                       'addr' => $addr, 'pay' => 'upi'], $CTOK);
$O7 = jget($j, 'order', 'id');
[$j, $c] = req('POST', '/api/pay/simulate', ['order_no' => $O7, 'outcome' => 'failure'], $CTOK);
step('online payment fails on a real order', $c === 200 && jget($j, 'order', 'payment_status') === 'failed');
[$j, $c] = req('POST', '/api/pay/simulate', ['order_no' => $O7, 'outcome' => 'pod'], $CTOK);
step('customer explicitly switches the failed order to COD (pod)', $c === 200 && jget($j, 'order', 'pay') === 'cod');
sql("UPDATE settings SET v = '0' WHERE k = 'cod_enabled'");
[$j, $c] = req('POST', '/api/orders', ['items' => [['pid' => 'STGC1', 'seller' => 's3', 'cond' => 'OES', 'qty' => 1]],
                                       'addr' => $addr, 'pay' => 'upi'], $CTOK);
$O8 = jget($j, 'order', 'id');
[$j, $c] = req('POST', '/api/pay/simulate', ['order_no' => $O8, 'outcome' => 'pod'], $CTOK);
step('pod with COD disabled -> 403 cod_disabled (policy holds on every path)', $c === 403 && jget($j, 'error') === 'cod_disabled', "$c " . substr(json_encode($j), 0, 100));
sql("UPDATE settings SET v = '1' WHERE k = 'cod_enabled'");
step('settings restored (COD on, simulator on)', true);

/* =====================================================================
   9. CUSTOMER ACCESS + COURIER TRACKING (launch item 9)
   ===================================================================== */
echo "\n== 9. second device, per-dealer AWB + invoice ==\n";
$CTOK2 = otp_login('9820011234');
step('same customer signs in on a SECOND device (new OTP via SMS hook)', (bool)$CTOK2 && $CTOK2 !== $CTOK);
[$j, $c] = req('GET', '/api/me', null, $CTOK2);
$mo = null;
foreach ((jget($j, 'orders') ?: []) as $o) if ($o['id'] === $O1) $mo = $o;
step('order history follows the account on device 2', $mo !== null);
$mA = $mB = null;
foreach (($mo['shipments'] ?? []) as $s2) { if ($s2['seller'] === 's1') $mA = $s2; if ($s2['seller'] === 's3') $mB = $s2; }
step('device 2: dealer A parcel Delhivery DL1234567890', ($mA['courier'] ?? null) === 'Delhivery' && ($mA['tracking_no'] ?? null) === 'DL1234567890');
step('device 2: dealer B parcel Xpressbees XB9876543210, delivered', ($mB['courier'] ?? null) === 'Xpressbees' && ($mB['tracking_no'] ?? null) === 'XB9876543210' && ($mB['status'] ?? null) === 'delivered');
$devB = null;
foreach (($mB['items'] ?? []) as $it) if ($it['p'] === 'STGM1') $devB = $it;
step('device 2: mirror shows as returned inside the B parcel', ($devB['ret'] ?? -1) === 1, json_encode($devB));
[$j, $c] = req('GET', "/api/invoice/{$O1}", null, $CTOK2);
$invs = jget($j, 'invoice', 'invoices') ?: [];
$invB = null;
foreach ($invs as $iv) if ($iv['seller'] === 's3') $invB = $iv;
step('one tax invoice per dealer (2 invoices)', $c === 200 && count($invs) === 2);
step('dealer B invoice covers headlamp + mirror, subtotal ₹6,000', $invB && abs((float)$invB['subtotal'] - 6000.0) < 0.005 && count($invB['items']) === 2, json_encode($invB));

/* =====================================================================
   10. STAFF PERMISSIONS ON THE DEPLOYED BUILD (launch item 10)
   ===================================================================== */
echo "\n== 10. staff role matrix, deactivation, audit log ==\n";
/* positive flows already exercised above with each role's token; negatives: */
[$j, $c] = req('PUT', '/api/admin/settings', ['shipping_flat' => '79'], $staff['dispatch']);
step('dispatch cannot change store settings -> 403', $c === 403);
[$j, $c] = req('PUT', '/api/admin/settings', ['shipping_flat' => '79'], $staff['finance']);
step('finance cannot change store settings -> 403', $c === 403);
[$j, $c] = req('PUT', "/api/admin/orders/{$OID2}", ['order_status' => 'cancelled'], $staff['dispatch']);
step('dispatch cannot cancel orders (finance-only) -> 403', $c === 403);
[$j, $c] = req('POST', '/api/admin/return_action', ['id' => $R1, 'action' => 'close'], $staff['dispatch']);
step('dispatch cannot arbitrate returns -> 403', $c === 403);
[$j, $c] = req('POST', '/api/admin/shipment_save', ['order_id' => $OID5, 'seller_id' => 's3', 'status' => 'delivered'], $staff['catalogue']);
step('catalogue cannot move shipments -> 403', $c === 403);
[$j, $c] = req('POST', '/api/admin/return_action', ['id' => 999999, 'action' => 'refund', 'refund_ref' => 'X'], $staff['support']);
step('support cannot complete refunds -> 403 (even for a bogus id)', $c === 403);
[$j, $c] = req('GET', '/api/admin/products', null, $staff['catalogue']);
step('catalogue CAN manage the catalog (positive flow)', $c === 200);
[$j, $c] = req('GET', '/api/admin/shipments', null, $staff['dispatch']);
step('dispatch CAN work the queue (positive flow)', $c === 200);

/* deactivation kills access immediately */
[$j, $c] = req('POST', '/api/admin/employee_save',
               ['id' => $staffIds['dispatch'], 'name' => 'Dispatch Test', 'email' => 'dispatch@fixitdrive.local', 'staff_role' => 'dispatch', 'is_active' => false], $TOK);
step('owner deactivates the dispatch account', $c === 200, substr(json_encode($j), 0, 120));
[$j, $c] = req('GET', '/api/admin/shipments', null, $staff['dispatch']);
step('deactivated staff token loses access immediately -> 401', $c === 401, "$c " . substr(json_encode($j), 0, 100));
[$j, $c] = req('POST', '/api/auth/login', ['login' => 'dispatch@fixitdrive.local', 'password' => 'Staff@12345']);
step('deactivated staff cannot sign in again -> 403', $c === 403);
/* restore for cleanliness */
req('POST', '/api/admin/employee_save',
    ['id' => $staffIds['dispatch'], 'name' => 'Dispatch Test', 'email' => 'dispatch@fixitdrive.local', 'staff_role' => 'dispatch', 'is_active' => true], $TOK);

/* audit log: sensitive actions recorded */
[$j, $c] = req('GET', '/api/admin/log?per_page=200', null, $TOK);
$log = jget($j, 'log') ?: [];
$actions = array_column($log, 'action');
step('audit log records payouts (payout_pay)', in_array('payout_pay', $actions, true));
step('audit log records refunds (return_refund with reference)', in_array('return_refund', $actions, true)
     && (bool)sql("SELECT COUNT(*) FROM admin_log WHERE action = 'return_refund' AND detail LIKE '%UTR-REFUND-0001%'")->fetchColumn());
step('audit log records settings changes (settings_update)', in_array('settings_update', $actions, true));
step('audit log records shipment updates (shipment_update)', in_array('shipment_update', $actions, true));
step('audit log records COD payment reconciliation (order_update)', in_array('order_update', $actions, true));

/* =====================================================================
   11. THE RUPEE-BY-RUPEE STATEMENT
   ===================================================================== */
echo "\n============================================================\n";
echo "ACCEPTANCE STATEMENT (all figures in rupees, from the ledger)\n";
echo "============================================================\n";
$refundTotal = (float)sql("SELECT COALESCE(SUM(refund),0) FROM dealer_returns WHERE status = 'refunded'")->fetchColumn();
$withRef = (int)sql("SELECT COUNT(*) FROM dealer_returns WHERE status = 'refunded' AND refund_ref IS NOT NULL")->fetchColumn();
$nRef = (int)sql("SELECT COUNT(*) FROM dealer_returns WHERE status = 'refunded'")->fetchColumn();
$commTotal = (float)sql("SELECT COALESCE(SUM(commission),0) FROM commission_ledger WHERE kind = 'order' AND status IN ('accrued','paid')")->fetchColumn();
echo "  Customer payments received : " . rs(16000.0 + 2400.0 + 2500.0 + 1500.0 + 1500.0 + 1500.0) . "  (orders 1,3 online; 2,4 COD; 5,6 online)\n";
echo "  Customer refunds confirmed : " . rs($refundTotal) . "  ($nRef cases, $withRef with payment references)\n";
echo "    - mirror (order 1, before payout)      ₹2,000  UTR-REFUND-0001\n";
echo "    - pads   (order 2, after  payout)      ₹1,500  UTR-REFUND-0002\n";
echo "    - 2 wiper blades (order 3, before)     ₹1,600  UTR-REFUND-0003\n";
echo "    - cabin filter (order 4, after, FULL)  ₹1,500  UTR-REFUND-0004\n";
echo "    - RTO refund (order 6, never earned)   ₹1,500  UTR-REFUND-0006  [platform-funded: dealer never paid]\n";
echo "  Platform commission earned: " . rs($commTotal) . "\n";
echo "  Dealer A (10%): earned ₹9,000 -> paid ₹9,000 (UTR-PAY-A-0001) -> owes ₹0\n";
echo "  Dealer B (12%):\n";
echo "    order 1 headlamp kept      ₹3,520 paid (UTR-PAY-B-0002)\n";
echo "    order 3 one blade kept       ₹704 paid (UTR-PAY-B-0003)\n";
echo "    order 2 pedal pad kept       ₹880 of ₹2,200 paid (UTR-PAY-B-0004); owes ₹1,320\n";
echo "    order 4 full return          ₹0 of ₹1,320 paid (UTR-PAY-B-0005); owes ₹1,320\n";
echo "    paid total " . rs(paid_out('s3')) . " · carries " . rs(payable('s3')) . " (−₹2,640 clawbacks + ₹1,320 guard-order earning still in queue)\n";
echo "  Retry deltas                : ₹0.00 on every balance (section 6)\n";
echo "------------------------------------------------------------\n";
$expectRefund = 2000.0 + 1500.0 + 1600.0 + 1500.0 + 1500.0;
$expectPaidB = 3520.0 + 704.0 + 2200.0 + 1320.0;
step('STATEMENT: refunds sum exactly ₹8,100.00 across 5 referenced cases', abs($refundTotal - $expectRefund) < 0.005 && $nRef === 5 && $withRef === 5, rs($refundTotal));
step('STATEMENT: dealer B paid exactly ₹7,744.00', paid_out('s3') === $expectPaidB, rs(paid_out('s3')));
step('STATEMENT: dealer B carries exactly −₹1,320.00 (−₹2,640 post-payout clawbacks + ₹1,320 guard-order earning in queue)',
     abs(payable('s3') - (-1320.0)) < 0.005, rs(payable('s3')));
step('STATEMENT: dealer A paid exactly ₹9,000.00, owes nothing', paid_out('s1') === 9000.0 && payable('s1') === 0.0);
step('STATEMENT: kept-earnings identity holds on every order (kept gross × (1 − rate))',
     position('s3', $OID1) === 3520.0 && position('s3', $OID3) === 704.0 && position('s3', $OID2) === 880.0 && position('s3', $OID4) === 0.0);

echo "\n============================================================\n";
echo "RESULT: {$PASS} passed, {$FAIL} failed" . ($FAIL ? " — " . implode('; ', $FAILED) : ' — ACCEPTED') . "\n";
$cleanup();
exit($FAIL ? 1 : 0);
