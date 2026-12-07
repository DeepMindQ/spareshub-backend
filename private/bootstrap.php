<?php
/* Fixit Drive backend — bootstrap: config, DB, HTTP helpers, auth.
   Zero external dependencies; PHP 8.x + PDO (MySQL or SQLite). */
declare(strict_types=1);

if (!defined('SH_PRV')) {
    foreach ([dirname(__DIR__, 2) . '/private', dirname(__DIR__) . '/private', __DIR__] as $cand) {
        if (is_file($cand . '/config.php')) { define('SH_PRV', $cand); break; }
    }
    if (!defined('SH_PRV')) { http_response_code(500); header('Content-Type: application/json'); echo json_encode(['error' => 'private_dir_not_found']); exit; }
}

$SH_CFG = require SH_PRV . '/config.php';
$GLOBALS['SH_CFG'] = $SH_CFG;

/* ---------- errors -> JSON (API context only) ---------- */
$SH_IS_CLI = PHP_SAPI === 'cli';
/* web context: NEVER let warnings/notices corrupt a JSON response — they go to the
   server error log (cPanel > Errors) instead of the output stream */
if (!$SH_IS_CLI) { ini_set('display_errors', '0'); ini_set('log_errors', '1'); }
set_exception_handler(function (Throwable $e) use ($SH_IS_CLI) {
    if ($SH_IS_CLI) { fwrite(STDERR, 'EXCEPTION: ' . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n"); exit(1); }
    if (!headers_sent()) { http_response_code(500); header('Content-Type: application/json; charset=utf-8'); }
    echo json_encode(['error' => 'server_error', 'message' => $e->getMessage()]);
    exit;
});

/* ---------- database ---------- */
function db(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $cfg = $GLOBALS['SH_CFG']['db'];
    if (($cfg['driver'] ?? 'mysql') === 'sqlite') {
        $file = $cfg['sqlite'];
        $dir = dirname($file);
        if (!is_dir($dir)) mkdir($dir, 0775, true);
        $pdo = new PDO('sqlite:' . $file, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON');
    } else {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $cfg['host'], (int)($cfg['port'] ?? 3306), $cfg['name'], $cfg['charset'] ?? 'utf8mb4');
        $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }
    return $pdo;
}

/* ---------- HTTP helpers ---------- */
function json_out($data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function fail(string $error, int $code = 400, array $extra = []): void {
    json_out(array_merge(['ok' => false, 'error' => $error], $extra), $code);
}
function ok_out(array $data = []): void {
    json_out(array_merge(['ok' => true], $data));
}
function json_in(): array {
    $raw = file_get_contents('php://input');
    if ($raw !== null && $raw !== '') {
        $j = json_decode($raw, true);
        if (is_array($j)) return $j;
    }
    return is_array($_POST) ? $_POST : [];
}
function cors(): void {
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    $allowed = $GLOBALS['SH_CFG']['cors_origins'] ?? [];
    if ($origin && in_array($origin, $allowed, true)) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Vary: Origin');
        header('Access-Control-Allow-Headers: Content-Type, Authorization');
        header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
        header('Access-Control-Max-Age: 86400');
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') { http_response_code(204); exit; }
}
function require_method(string ...$methods): void {
    $m = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!in_array($m, $methods, true)) fail('method_not_allowed', 405);
}
function qp(string $k, string $def = ''): string {
    $v = $_GET[$k] ?? $def;
    return is_string($v) ? trim($v) : $def;
}

/* ---------- settings (key/value store) ---------- */
function setting(string $k, ?string $def = null): ?string {
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try { foreach (db()->query('SELECT k, v FROM settings') as $r) $cache[$r['k']] = $r['v']; } catch (Throwable $e) {}
    }
    return $cache[$k] ?? $def;
}
function setting_set(string $k, string $v): void {
    $st = db()->prepare('SELECT k FROM settings WHERE k = ?'); $st->execute([$k]);
    if ($st->fetch()) { db()->prepare('UPDATE settings SET v = ? WHERE k = ?')->execute([$v, $k]); }
    else { db()->prepare('INSERT INTO settings (k, v) VALUES (?, ?)')->execute([$k, $v]); }
}

/* fee helpers: DB setting wins, config.php value is the fallback */
function fee_setting(string $k): float {
    $def = (string)($GLOBALS['SH_CFG']['store'][$k] ?? 0);
    return (float)setting($k, $def);
}

/* admin activity log */
function admin_log(string $action, string $entity = '', string $entity_id = '', string $detail = ''): void {
    try {
        $u = function_exists('current_user') ? current_user() : null;
        db()->prepare('INSERT INTO admin_log (admin_id, admin_name, action, entity, entity_id, detail, created_at) VALUES (?,?,?,?,?,?,?)')
            ->execute([$u['id'] ?? null, $u['name'] ?? 'admin', $action, $entity, $entity_id, substr($detail, 0, 250), now_utc()]);
    } catch (Throwable $e) { /* logging must never break an operation */ }
}

/* ---------- JWT (HS256, no dependencies) ---------- */
function b64url(string $bin): string { return rtrim(strtr(base64_encode($bin), '+/', '-_'), '='); }
function b64url_dec(string $s): string|false {
    $pad = strlen($s) % 4; if ($pad) $s .= str_repeat('=', 4 - $pad);
    return base64_decode(strtr($s, '-_', '+/'));
}
function jwt_sign(array $claims): string {
    $secret = $GLOBALS['SH_CFG']['jwt_secret'];
    $claims['iat'] = time();
    $claims['exp'] = time() + 60 * 60 * 24 * 30;   // 30 days
    $head = b64url(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
    $body = b64url(json_encode($claims));
    $sig  = b64url(hash_hmac('sha256', "$head.$body", $secret, true));
    return "$head.$body.$sig";
}
function jwt_verify(?string $tok): ?array {
    if (!$tok) return null;
    $parts = explode('.', $tok);
    if (count($parts) !== 3) return null;
    [$h, $b, $s] = $parts;
    $expect = b64url(hash_hmac('sha256', "$h.$b", $GLOBALS['SH_CFG']['jwt_secret'], true));
    if (!hash_equals($expect, $s)) return null;
    $claims = json_decode((string)b64url_dec($b), true);
    if (!is_array($claims)) return null;
    if (($claims['exp'] ?? 0) < time()) return null;
    return $claims;
}
function bearer_token(): ?string {
    $hdr = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if (strpos($hdr, 'Bearer ') === 0) return trim(substr($hdr, 7));
    if (isset($_GET['token']) && is_string($_GET['token'])) return trim($_GET['token']);
    return null;
}
function current_user(): ?array {
    static $u = false;
    if ($u !== false) return $u;
    $claims = jwt_verify(bearer_token());
    if (!$claims || empty($claims['uid'])) return $u = null;
    $st = db()->prepare('SELECT id, name, email, phone, role, is_active, is_blocked, staff_role, last_login, created_at FROM users WHERE id = ?');
    $row = null;
    try { $st->execute([(int)$claims['uid']]); $row = $st->fetch(); }
    catch (Throwable $e) { /* pre-upgrade DB without staff_role */
        $st = db()->prepare('SELECT id, name, email, phone, role, is_active, is_blocked, created_at FROM users WHERE id = ?');
        $st->execute([(int)$claims['uid']]); $row = $st->fetch();
    }
    if (!$row || !(int)$row['is_active'] || (int)($row['is_blocked'] ?? 0)) return $u = null;
    return $u = $row;
}
function require_user(): array {
    $u = current_user();
    if (!$u) fail('unauthorized', 401);
    return $u;
}
function require_admin(): array {
    $u = require_user();
    if ($u['role'] !== 'admin') fail('forbidden', 403);
    return $u;
}

/* ---------- v6: staff roles & permissions ----------
   staff_role: owner (or legacy NULL admin) = full access;
   catalogue = product/offer/submission review; dispatch = tracking & shipment ops;
   support = returns queue & customer contact; finance = refunds, payouts, payment status.
   v7 owner-only perms (no staff role carries these — enforced in the API, not just the UI):
   settings.manage = store economics & settings; governance.manage = sellers, KYC,
   coupons, announcements, moderation, risk, audit log. */
const SH_PERMS = [
    'owner'     => ['*'],
    'catalogue' => ['orders.view', 'catalogue.view', 'catalogue.edit', 'submissions.review'],
    'dispatch'  => ['orders.view', 'dispatch.tracking'],
    'support'   => ['orders.view', 'customers.view', 'returns.view', 'returns.support'],
    'finance'   => ['orders.view', 'finance.view', 'finance.refund', 'finance.payout', 'finance.paystatus', 'returns.view'],
];
function staff_perms(?string $role): array {
    if ($role === null || $role === '' || $role === 'owner') return ['*'];
    return SH_PERMS[$role] ?? [];
}
function has_perm(array $user, string $perm): bool {
    $perms = staff_perms(isset($user['staff_role']) ? (string)$user['staff_role'] : null);
    return in_array('*', $perms, true) || in_array($perm, $perms, true);
}
function require_perm(string $perm): array {
    $u = require_admin();
    if (!has_perm($u, $perm)) fail('forbidden', 403, ['need_perm' => $perm]);
    return $u;
}
function touch_last_login(array $u): void {
    try { db()->prepare('UPDATE users SET last_login = ? WHERE id = ?')->execute([now_utc(), $u['id']]); } catch (Throwable $e) {}
}

/* ---------- v7: order status is DERIVED from the per-dealer shipments ----------
   A multi-dealer order must never show "delivered" while one dealer's parcel
   is still open — and a cancelled/returned parcel must not earn commission.
   Rules (open = awaiting|packed|dispatched|in_transit):
     - any open shipment            -> shipped if any parcel is moving, else unchanged
     - all delivered                -> delivered
     - all terminal, some delivered -> partially_delivered  (new status)
     - all terminal, none delivered -> cancelled
   Never touches orders already cancelled. Returns the new status or null. */
function recompute_order_status(int $orderId): ?string {
    $pdo = db();
    $st = $pdo->prepare('SELECT order_status FROM orders WHERE id = ?');
    $st->execute([$orderId]);
    $o = $st->fetch();
    if (!$o || $o['order_status'] === 'cancelled') return null;
    $sh = $pdo->prepare('SELECT status FROM order_shipments WHERE order_id = ?');
    $sh->execute([$orderId]);
    $rows = $sh->fetchAll();
    if (!$rows) return null;                       /* legacy order without shipment rows */
    $total = count($rows);
    $delivered = 0; $terminal = 0; $moving = 0;
    foreach ($rows as $r) {
        $s = (string)$r['status'];
        if ($s === 'delivered') { $delivered++; $terminal++; }
        elseif ($s === 'cancelled' || $s === 'returned') { $terminal++; }
        elseif ($s === 'dispatched' || $s === 'in_transit') { $moving++; }
    }
    $new = null;
    if ($terminal === $total) {
        if ($delivered === $total) $new = 'delivered';
        elseif ($delivered > 0) $new = 'partially_delivered';
        else $new = 'cancelled';
    } elseif ($moving > 0) {
        $new = 'shipped';
    }
    if ($new === null || $new === $o['order_status']) return null;
    $now = now_utc();
    $pdo->prepare('UPDATE orders SET order_status = ?, updated_at = ? WHERE id = ?')->execute([$new, $now, $orderId]);
    $pdo->prepare('INSERT INTO order_events (order_id, status, note, created_at) VALUES (?,?,?,?)')
        ->execute([$orderId, $new, 'Order ' . str_replace('_', ' ', $new) . ' (per-dealer shipments: ' . $delivered . '/' . $total . ' delivered)', $now]);
    return $new;
}

/* ---------- v6: per-dealer shipments ----------
   Every order x seller gets one shipment row (lazily backfilled for legacy
   orders). Statuses: awaiting|packed|dispatched|in_transit|delivered|cancelled|returned */
const SHIP_STATUSES = ['awaiting', 'packed', 'dispatched', 'in_transit', 'delivered', 'cancelled', 'returned'];
function ensure_shipments(array $o): array {
    $pdo = db();
    $st = $pdo->prepare('SELECT * FROM order_shipments WHERE order_id = ? ORDER BY id');
    $st->execute([(int)$o['id']]);
    $rows = $st->fetchAll();
    if ($rows) return $rows;
    /* backfill: one row per distinct seller among the order items */
    $it = $pdo->prepare('SELECT seller_id, seller_name FROM order_items WHERE order_id = ?');
    $it->execute([(int)$o['id']]);
    $sellers = [];
    foreach ($it->fetchAll() as $r) $sellers[$r['seller_id']] = $r['seller_name'];
    if (!$sellers) return [];
    $now = now_utc();
    $ins = $pdo->prepare('INSERT INTO order_shipments (order_id, seller_id, seller_name, status, courier, tracking_no, dispatched_at, delivered_at, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?)');
    /* legacy order-level tracking (pre-v6 data) maps onto the first seller's shipment */
    $legacyTrk = !empty($o['tracking_no']) || !empty($o['courier']);
    $legacyStatus = $o['order_status'] === 'shipped' ? 'dispatched' : ($o['order_status'] === 'delivered' ? 'delivered' : 'awaiting');
    $i = 0;
    foreach ($sellers as $sid => $sname) {
        $useLegacy = $legacyTrk && $i === 0 && in_array($o['order_status'], ['shipped', 'delivered'], true);
        $ins->execute([(int)$o['id'], (string)$sid, $sname, $useLegacy ? $legacyStatus : 'awaiting',
                       $useLegacy ? $o['courier'] : null, $useLegacy ? $o['tracking_no'] : null,
                       $useLegacy && $o['order_status'] !== 'awaiting' ? $now : null,
                       $useLegacy && $o['order_status'] === 'delivered' ? $now : null, $now, $now]);
        $i++;
    }
    $st->execute([(int)$o['id']]);
    return $st->fetchAll();
}
function shipments_to_api(array $o, array $items): array {
    $rows = ensure_shipments($o);
    /* v8: per-item return tracking — how many units of each part in this
       dealer's parcel are refunded (money moved) or in an open return case */
    $retByPart = [];
    try {
        $rq = db()->prepare("SELECT part_id,
                                    SUM(CASE WHEN status = 'refunded' THEN qty ELSE 0 END) done,
                                    SUM(CASE WHEN status IN ('requested','approved','received','refund_initiated') THEN qty ELSE 0 END) open
                             FROM dealer_returns WHERE order_id = ? AND seller_id = ? GROUP BY part_id");
        foreach ($rows as $s) {
            $rq->execute([(int)$o['id'], (string)$s['seller_id']]);
            foreach ($rq->fetchAll() as $rr) $retByPart[(string)$s['seller_id'] . '|' . (string)$rr['part_id']] = [(int)$rr['done'], (int)$rr['open']];
        }
    } catch (Throwable $e) {}
    $out = [];
    foreach ($rows as $s) {
        $mine = array_values(array_filter($items, fn($it) => (string)$it['seller'] === (string)$s['seller_id']));
        $amount = 0.0; $refundedAmt = 0.0;
        foreach ($mine as $it) {
            $amount += (float)$it['price'] * (int)$it['q'];
            $rk = (string)$s['seller_id'] . '|' . (string)($it['p'] ?? '');
            if (isset($retByPart[$rk]) && $retByPart[$rk][0] > 0) $refundedAmt += (float)$it['price'] * min((int)$it['q'], $retByPart[$rk][0]);
        }
        /* per-dealer payment view: 'refunded' when the whole parcel value was
           refunded, 'part_refunded' when the customer kept part of it (v7.1) */
        $pay = $o['payment_status'];
        if ($refundedAmt > 0) $pay = ($amount > 0 && $refundedAmt + 0.005 >= $amount) ? 'refunded' : 'part_refunded';
        $out[] = ['seller' => (string)$s['seller_id'], 'seller_name' => $s['seller_name'],
                  'status' => (string)$s['status'], 'courier' => $s['courier'], 'tracking_no' => $s['tracking_no'],
                  'dispatched_at' => $s['dispatched_at'], 'delivered_at' => $s['delivered_at'],
                  'return_id' => isset($s['return_id']) ? (int)$s['return_id'] : null,
                  'items' => array_map(function ($it) use ($s, $retByPart) {
                      $rk = (string)$s['seller_id'] . '|' . (string)($it['p'] ?? '');
                      $it['ret'] = isset($retByPart[$rk]) ? (int)$retByPart[$rk][0] : 0;      /* units refunded */
                      $it['ret_open'] = isset($retByPart[$rk]) ? (int)$retByPart[$rk][1] : 0; /* units in an open case */
                      return $it;
                  }, $mine),
                  'amount' => round($amount, 2), 'pay_status' => $pay];
    }
    return $out;
}

/* ---------- v9 (P4): atomic payment claim ----------
   Exactly one winner between a payment confirmation (pay/verify or the
   Razorpay webhook) and the unpaid-order expiry job (cron.php). Both sides
   claim the SAME order row inside a transaction with SELECT ... FOR UPDATE
   and a conditional UPDATE, so no interleaving can double-write.

   Returns one of:
     'paid'            — this call confirmed the payment (fresh transition)
     'already_paid'    — idempotent retry: the order was already paid
     'paid_after_cancel' — the expiry job won first; the captured payment is
                           recorded (payment_status='paid', order stays
                           cancelled) and a finance risk flag is raised for
                           the refund. Stock is NOT touched again.
   Locking note: MariaDB/InnoDB row-lock; SQLite serialises writers, and
   the conditional UPDATE guard keeps the claim correct there too. */
function order_payment_claim(int $orderId, string $gatewayPaymentId, string $note): string {
    $pdo = db();
    $now = now_utc();
    $pdo->beginTransaction();
    try {
        /* row-lock on MySQL/MariaDB (SQLite has no FOR UPDATE — writers serialise) */
        $isSqlite = (($GLOBALS['SH_CFG']['db']['driver'] ?? 'mysql') === 'sqlite');
        $st = $pdo->prepare('SELECT * FROM orders WHERE id = ?' . ($isSqlite ? '' : ' FOR UPDATE'));
        $st->execute([$orderId]);
        $o = $st->fetch();
        if (!$o) { $pdo->rollBack(); return 'not_found'; }

        if ((string)$o['payment_status'] === 'paid') {          /* idempotent retry */
            $pdo->commit();
            return 'already_paid';
        }
        if ($o['order_status'] === 'cancelled') {               /* expiry won the race */
            $pdo->prepare("UPDATE orders SET payment_status = 'paid', razorpay_payment_id = COALESCE(razorpay_payment_id, ?), updated_at = ? WHERE id = ?")
                ->execute([$gatewayPaymentId !== '' ? $gatewayPaymentId : null, $now, $orderId]);
            $pdo->prepare('INSERT INTO order_events (order_id, status, note, created_at) VALUES (?,?,?,?)')
                ->execute([$orderId, 'payment_after_cancel',
                           'Payment captured AFTER auto-cancel (' . $note . ') — money taken for a cancelled order; refund due to the customer', $now]);
            /* finance must see it: open a risk flag on the order */
            try {
                $pdo->prepare("INSERT INTO risk_flags (kind, entity_id, seller_id, reason, severity, status, created_by, created_at)
                               VALUES ('order', ?, NULL, CONCAT('Payment captured after auto-cancel — refund due: Rs ', ?), 'high', 'open', 'system', ?)")
                    ->execute([$o['order_no'], number_format((float)$o['total'], 2, '.', ''), $now]);
            } catch (Throwable $e) { /* risk flag never blocks the claim */ }
            $pdo->commit();
            return 'paid_after_cancel';
        }

        /* fresh transition: pending -> paid, placed/confirmed -> confirmed */
        $upd = $pdo->prepare("UPDATE orders SET payment_status = 'paid', order_status = 'confirmed', razorpay_payment_id = ?, updated_at = ?
                              WHERE id = ? AND payment_status <> 'paid'");
        $upd->execute([$gatewayPaymentId !== '' ? $gatewayPaymentId : null, $now, $orderId]);
        if (!$upd->rowCount()) { $pdo->rollBack(); return 'already_paid'; }
        $pdo->prepare('INSERT INTO order_events (order_id, status, note, created_at) VALUES (?,?,?,?)')
            ->execute([$orderId, 'confirmed', $note, $now]);
        $pdo->commit();
        return 'paid';
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/* ---------- misc ---------- */
function now_utc(): string { return gmdate('Y-m-d H:i:s'); }
function rand_token(int $len = 8): string { return substr(bin2hex(random_bytes(intdiv($len, 2) + 2)), 0, $len); }
function h(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function send_mail(string $to, string $subject, string $html): bool {
    $cfg = $GLOBALS['SH_CFG']['store'];
    if (!empty($cfg['send_emails']) && $to && filter_var($to, FILTER_VALIDATE_EMAIL)) {
        $from = $cfg['from_email'] ?? 'no-reply@localhost';
        $headers = "MIME-Version: 1.0\r\nContent-type: text/html; charset=utf-8\r\n" .
                   "From: " . $cfg['name'] . " <$from>\r\n";
        @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $html, $headers);
    }
    return true; // best-effort: never block checkout on mail failures
}

/* ---------- dealer promo pricing (v4) — seller-scoped discount ---------- */
function dealer_promo_pricing(string $code, array $items, float $subFull): array {
    if ($code === '') return ['error' => 'invalid_coupon'];
    $pdo = db();
    $st = $pdo->prepare('SELECT sp.*, s.name AS seller_name FROM seller_promos sp
                         JOIN sellers s ON s.id = sp.seller_id WHERE sp.code = ?');
    $st->execute([$code]);
    $p = $st->fetch();
    if (!$p || !(int)$p['active']) return ['error' => 'invalid_coupon'];
    $today = gmdate('Y-m-d');
    if ($p['starts_on'] !== null && $p['starts_on'] > $today) return ['error' => 'coupon_expired'];
    if ($p['ends_on'] !== null && $p['ends_on'] < $today) return ['error' => 'coupon_expired'];
    if ($p['max_uses'] !== null && (int)$p['used_count'] >= (int)$p['max_uses']) return ['error' => 'coupon_expired'];

    /* seller scope: sum only that seller's lines */
    $sellerSub = 0.0;
    if ($items) {
        $q = $pdo->prepare('SELECT price FROM offers WHERE part_id = ? AND seller_id = ? AND cond = ?');
        foreach ($items as $it) {
            $pid = (string)($it['pid'] ?? ''); $qty = max(1, min(9, (int)($it['qty'] ?? 1)));
            $q->execute([$pid, $p['seller_id'], (string)($it['cond'] ?? '')]);
            $row = $q->fetch();
            if ($row) $sellerSub += (float)$row['price'] * $qty;
        }
    } else {
        $sellerSub = $subFull;   /* no cart context: assume whole basket qualifies */
    }
    if ($sellerSub <= 0) return ['error' => 'promo_not_applicable', 'extra' => ['seller' => $p['seller_name']]];
    if ($sellerSub < (float)$p['min_order']) return ['error' => 'coupon_min_order', 'extra' => ['min_order' => (float)$p['min_order'], 'seller' => $p['seller_name']]];
    $disc = $p['kind'] === 'flat'
        ? min((float)$p['value'], $sellerSub)
        : round($sellerSub * (float)$p['value'] / 100, 2);
    if ($p['max_discount'] !== null) $disc = min($disc, (float)$p['max_discount']);
    $label = $p['kind'] === 'flat'
        ? $p['seller_name'] . ': ₹' . number_format((float)$p['value'], 0) . ' off their parts'
        : $p['seller_name'] . ': ' . rtrim(rtrim(number_format((float)$p['value'], 1), '0'), '.') . '% off their parts';
    return ['discount' => round($disc, 2), 'seller_id' => $p['seller_id'], 'seller_name' => $p['seller_name'],
            'label' => $label, 'promo' => $p];
}

/* ---------- cart pricing (mirrors the frontend cartTotals) ---------- */
function cart_pricing(array $items, ?string $coupon_code, string $pin): array {
    /* items: [{pid, seller, cond, qty}] — prices always re-read from DB */
    $pdo = db();
    $lines = []; $sub = 0.0; $mrp = 0.0; $bulky = false; $hazmat = false; $err = null;
    foreach ($items as $it) {
        $pid = (string)($it['pid'] ?? ''); $qty = max(1, min(9, (int)($it['qty'] ?? 1)));
        $seller = (string)($it['seller'] ?? ''); $cond = (string)($it['cond'] ?? '');
        $st = $pdo->prepare('SELECT p.id, p.name, p.mrp, p.img, p.bulky, p.hazmat, p.is_active, o.price, o.stock, o.preorder, o.paused, s.vacation, s.suspended
                             FROM parts p JOIN offers o ON o.part_id = p.id AND o.seller_id = ? AND o.cond = ?
                             JOIN sellers s ON s.id = o.seller_id
                             WHERE p.id = ?');
        $st->execute([$seller, $cond, $pid]);
        $row = $st->fetch();
        if (!$row) { $err = ['part_unavailable', $pid]; break; }              /* v5: missing listing also blocks */
        if (!(int)$row['is_active'] || (int)($row['vacation'] ?? 0)) { $err = ['part_unavailable', $pid]; break; }
        if ((int)($row['suspended'] ?? 0)) { $err = ['part_unavailable', $pid]; break; }   /* v5: suspended seller */
        if ((int)($row['paused'] ?? 0)) { $err = ['part_unavailable', $pid]; break; }       /* v6: listing paused by catalogue team */
        if ((int)$row['stock'] < $qty && !(int)$row['preorder']) { $err = ['out_of_stock', $pid]; break; }
        $sub += (float)$row['price'] * $qty;
        $mrp += (float)$row['mrp'] * $qty;
        if ((int)$row['bulky']) $bulky = true;
        if ((int)$row['hazmat']) $hazmat = true;
        $lines[] = ['pid' => $pid, 'name' => $row['name'], 'img' => $row['img'], 'seller' => $seller, 'cond' => $cond,
                    'price' => (float)$row['price'], 'qty' => $qty, 'stock' => (int)$row['stock']];
    }
    if ($err) return ['error' => $err[0], 'part' => $err[1]];

    $st = $GLOBALS['SH_CFG']['store'];
    $fee = 0.0; $remote_fee = 0.0; $disc = 0.0; $free_ship = false; $coupon = null;
    if ($bulky) $fee += fee_setting('bulky_fee');
    elseif ($sub > 0 && $sub < fee_setting('shipping_free_above')) $fee += fee_setting('shipping_flat');
    if ($pin !== '' && !preg_match('/^(11|40|41|60|56)/', $pin)) $remote_fee = fee_setting('remote_fee');

    if ($coupon_code) {
        $c = db()->prepare('SELECT * FROM coupons WHERE code = ? AND is_active = 1');
        $c->execute([strtoupper($coupon_code)]);
        $cp = $c->fetch();
        if ($cp && $sub >= (float)$cp['min_order']) {
            $coupon = $cp;
            if ($cp['pct'] !== null && (float)$cp['pct'] > 0) {
                $disc = min(round($sub * (float)$cp['pct'] / 100), $cp['cap'] !== null ? (float)$cp['cap'] : 1e9);
            } elseif ($cp['flat'] !== null && (float)$cp['flat'] > 0) {
                $disc = min((float)$cp['flat'], $sub);
            } elseif ((int)$cp['free_ship']) { $fee = 0; $free_ship = true; }
        } else {
            /* v4: dealer promo fallback (scoped to one seller's lines) */
            $pr = dealer_promo_pricing(strtoupper((string)$coupon_code), $items, $sub);
            if (!isset($pr['error'])) {
                $disc = $pr['discount'];
                $coupon = ['code' => strtoupper((string)$coupon_code), 'dealer' => 1];
                $promoSeller = $pr['seller_id'];
            }
        }
    }
    $total = max(0.0, $sub - $disc + $fee + $remote_fee);
    return ['lines' => $lines, 'sub' => $sub, 'mrp' => $mrp, 'fee' => $fee, 'remote_fee' => $remote_fee,
            'disc' => $disc, 'free_ship' => $free_ship, 'coupon' => $coupon ? $coupon['code'] : null,
            'promo_seller' => $promoSeller ?? null,
            'total' => $total, 'bulky' => $bulky, 'hazmat' => $hazmat, 'savings' => $mrp - $sub];
}
