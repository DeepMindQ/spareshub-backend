<?php
/* Commerce endpoints: coupon check, cart validation, orders, Razorpay, wishlist. */
declare(strict_types=1);

/* POST /api/coupon/check  {code, subtotal, items?} — platform coupons first, dealer promos fallback */
function api_coupon_check(): void {
    require_method('POST');
    $in = json_in();
    $code = strtoupper(trim((string)($in['code'] ?? '')));
    $sub = (float)($in['subtotal'] ?? 0);
    $items = $in['items'] ?? [];
    $st = db()->prepare('SELECT * FROM coupons WHERE code = ? AND is_active = 1');
    $st->execute([$code]);
    $c = $st->fetch();
    if (!$c) {
        /* v4: dealer promo fallback (seller-scoped discount) */
        $r = dealer_promo_pricing($code, is_array($items) ? $items : [], $sub);
        if (isset($r['error'])) fail($r['error'], $r['error'] === 'invalid_coupon' ? 404 : 422, $r['extra'] ?? []);
        $p = $r['promo'];
        ok_out(['code' => $code, 'discount' => $r['discount'], 'free_ship' => false,
                'dealer_promo' => true, 'seller_id' => $r['seller_id'], 'seller_name' => $r['seller_name'],
                'pct' => $p['kind'] === 'pct' ? (float)$p['value'] : null,
                'flat' => $p['kind'] === 'flat' ? (float)$p['value'] : null,
                'cap' => $p['max_discount'] !== null ? (float)$p['max_discount'] : null,
                'min' => (float)$p['min_order'],
                'label_en' => $r['label'], 'label_hi' => $r['label'], 'label_mr' => $r['label']]);
        return;
    }
    if (!coupon_active_now($c)) fail('coupon_expired', 410);
    if ($sub < (float)$c['min_order']) fail('coupon_min_order', 422, ['min_order' => (float)$c['min_order']]);
    $disc = 0.0; $free_ship = false;
    if ($c['pct'] !== null && (float)$c['pct'] > 0)
        $disc = min(round($sub * (float)$c['pct'] / 100), $c['cap'] !== null ? (float)$c['cap'] : 1e9);
    elseif ($c['flat'] !== null && (float)$c['flat'] > 0) $disc = min((float)$c['flat'], $sub);
    elseif ((int)$c['free_ship']) $free_ship = true;
    ok_out(['code' => $code, 'discount' => $disc, 'free_ship' => $free_ship,
            'label_en' => $c['label_en'], 'label_hi' => $c['label_hi'], 'label_mr' => $c['label_mr']]);
}

/* POST /api/cart/validate  {items:[{pid,seller,cond,qty}], coupon, pin} */
function api_cart_validate(): void {
    require_method('POST');
    $in = json_in();
    $items = normalize_items($in['items'] ?? []);
    if (!$items) fail('empty_cart');
    $r = cart_pricing($items, $in['coupon'] ?? null, (string)($in['pin'] ?? ''));
    if (isset($r['error'])) fail($r['error'], 409, ['part' => $r['part'] ?? null]);
    unset($r['coupon']);
    ok_out(['pricing' => $r]);
}

/* POST /api/orders  (auth)  {items, addr:{name,phone,pin,addr,city,state,landmark} | addr_id, pay, coupon, vehicle, wa} */
function api_order_create(): void {
    require_method('POST');
    $u = require_user();
    $in = json_in();
    $items = normalize_items($in['items'] ?? []);
    if (!$items) fail('empty_cart');
    $addr = $in['addr'] ?? [];
    /* v6: saved address book — addr_id wins when present */
    if (!empty($in['addr_id'])) {
        $sa = db()->prepare('SELECT * FROM addresses WHERE id = ? AND user_id = ?');
        $sa->execute([(int)$in['addr_id'], $u['id']]);
        $row = $sa->fetch();
        if (!$row) fail('address_not_found', 404);
        $addr = ['name' => $row['name'], 'phone' => $row['phone'], 'pin' => $row['pin'],
                 'addr' => $row['addr'], 'city' => $row['city'], 'state' => $row['state'],
                 'landmark' => $row['landmark'], 'addr_id' => (int)$row['id']];
    }
    $pay = in_array($in['pay'] ?? 'cod', ['cod', 'upi', 'card', 'nb'], true) ? ($in['pay'] ?? 'cod') : 'cod';
    if ($pay === 'cod' && setting('cod_enabled', '1') === '0') fail('cod_disabled', 409);
    /* v7: policy consulted when the gateway cannot be reached — surfaced so the
       storefront can offer (or refuse) a COD fallback without guessing */
    $codAllowedOnOutage = setting('cod_enabled', '1') !== '0' && setting('pay_when_gateway_down', 'allow') === 'allow';
    $pin = preg_replace('/\D+/', '', (string)($addr['pin'] ?? ''));

    $name = trim((string)($addr['name'] ?? ''));
    $phone = preg_replace('/\D+/', '', (string)($addr['phone'] ?? $u['phone'] ?? ''));
    if (mb_strlen($name) < 2) fail('invalid_name');
    if (!preg_match('/^[6-9]\d{9}$/', $phone)) fail('invalid_phone');
    if (!preg_match('/^\d{6}$/', $pin)) fail('invalid_pin');
    foreach (['addr', 'city'] as $k) if (trim((string)($addr[$k] ?? '')) === '') fail("invalid_$k");

    $r = cart_pricing($items, $in['coupon'] ?? null, $pin);
    if (isset($r['error'])) fail($r['error'], 409, ['part' => $r['part'] ?? null]);

    $pdo = db(); $now = now_utc();
    $rzpCfg = $GLOBALS['SH_CFG']['razorpay'] ?? [];
    $online = $pay !== 'cod';
    $payMethod = 'cod';
    $rzpOrder = null;
    $simPay = false;
    if ($online && !empty($rzpCfg['key_id']) && !empty($rzpCfg['key_secret'])) {
        $payMethod = 'razorpay';
        /* NB: (int) cast — round() returns float and the function is typed int;
           without it a REAL Razorpay checkout fatals (found by the Razorpay
           test-mode suite, private/tests/razorpay_testmode.php) */
        $rzpOrder = razorpay_create_order((int) round($r['total'] * 100), $u['email'] ?? null, $phone);
        if (!$rzpOrder) fail('payment_gateway_error', 502, ['cod_allowed' => $codAllowedOnOutage]);   /* v7: storefront may re-place as COD only when policy allows */
    } elseif ($online) {
        /* gateway not configured: v6 simulated gateway (so success/failure/cancel
           outcomes are demonstrable). Disable via setting pay_sim=0. */
        if (setting('pay_sim', '1') !== '0') { $payMethod = 'online'; $simPay = true; }
        else {
            /* v7.1: with the simulator off and no real gateway configured, the
               gateway is effectively DOWN. Never silently convert an online
               checkout to COD — that would bypass cod_enabled and the
               pay_when_gateway_down policy. Surface the outage exactly like a
               real gateway failure; the storefront may re-place as COD only
               when the store policy allows it (and that path re-checks
               cod_enabled server-side above). */
            fail('payment_gateway_error', 502, ['cod_allowed' => $codAllowedOnOutage]);
        }
    }

    $pdo->beginTransaction();
    try {
        /* reserve stock atomically */
        foreach ($r['lines'] as $l) {
            $st = $pdo->prepare('UPDATE offers SET stock = stock - ? WHERE part_id = ? AND seller_id = ? AND cond = ? AND stock >= ?');
            $st->execute([$l['qty'], $l['pid'], $l['seller'], $l['cond'], $l['qty']]);
            if (!$st->rowCount()) throw new RuntimeException('out_of_stock:' . $l['pid']);
        }
        $orderNo = $GLOBALS['SH_CFG']['order_prefix'] . '-' . date('ymd') . '-' . strtoupper(rand_token(4));
        $pdo->prepare('INSERT INTO orders (order_no, user_id, customer_name, phone, email, addr, vehicle, subtotal, discount, fee, remote_fee, total, coupon_code, payment_method, payment_status, razorpay_order_id, order_status, wa_optin, created_at, updated_at)
                       VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$orderNo, $u['id'], $name, $phone, $u['email'], json_encode($addr, JSON_UNESCAPED_UNICODE),
                       (string)($in['vehicle'] ?? ''), $r['sub'], $r['disc'], $r['fee'], $r['remote_fee'], $r['total'],
                       $r['coupon'], $payMethod, 'pending', $rzpOrder['id'] ?? null, 'placed', (int)!empty($in['wa']), $now, $now]);
        $oid = (int)$pdo->lastInsertId();
        $stI = $pdo->prepare('INSERT INTO order_items (order_id, part_id, part_name, oem, seller_id, seller_name, cond, price, qty) VALUES (?,?,?,?,?,?,?,?,?)');
        $stS = $pdo->prepare('SELECT name FROM sellers WHERE id = ?');
        $stP = $pdo->prepare('SELECT name, oem FROM parts WHERE id = ?');
        foreach ($r['lines'] as $l) {
            $stP->execute([$l['pid']]); $p = $stP->fetch();
            $stS->execute([$l['seller']]); $s = $stS->fetch();
            $stI->execute([$oid, $l['pid'], $p ? $p['name'] : $l['name'], $p ? $p['oem'] : '', $l['seller'], $s ? $s['name'] : '', $l['cond'], $l['price'], $l['qty']]);
        }
        /* v6: one shipment row per dealer in the order (dispatch worklist) */
        $shIns = $pdo->prepare('INSERT INTO order_shipments (order_id, seller_id, seller_name, status, created_at, updated_at) VALUES (?,?,?,?,?,?)');
        $seenSellers = [];
        foreach ($r['lines'] as $l) {
            if (isset($seenSellers[$l['seller']])) continue;
            $seenSellers[$l['seller']] = true;
            $stS->execute([$l['seller']]);
            $sn = $stS->fetch();
            $shIns->execute([$oid, $l['seller'], $sn ? $sn['name'] : $l['seller'], 'awaiting', $now, $now]);
        }
        $pdo->prepare('INSERT INTO order_events (order_id, status, note, created_at) VALUES (?,?,?,?)')
            ->execute([$oid, 'placed', 'Order placed' . ($payMethod !== 'cod' ? ' — awaiting online payment' : ' (cash on delivery)') . ' · ' . count($seenSellers) . ' dealer shipment' . (count($seenSellers) > 1 ? 's' : ''), $now]);
        if (!empty($r['coupon'])) {
            $pdo->prepare('UPDATE coupons SET used_count = used_count + 1 WHERE code = ?')->execute([$r['coupon']]);
            if (!empty($r['promo_seller'])) {
                $pdo->prepare('UPDATE seller_promos SET used_count = used_count + 1 WHERE seller_id = ? AND code = ?')
                    ->execute([$r['promo_seller'], $r['coupon']]);
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        $msg = $e->getMessage();
        fail(strpos($msg, 'out_of_stock') === 0 ? 'out_of_stock' : 'order_failed', 409);
    }

    $st = $pdo->prepare('SELECT * FROM orders WHERE id = ?'); $st->execute([$oid]);
    $order = order_to_api($st->fetch());

    send_mail((string)($u['email'] ?? ''), "Order {$orderNo} received — " . $GLOBALS['SH_CFG']['store']['name'],
        "<p>Hi " . h($name) . ",</p><p>Your order <b>{$orderNo}</b> for ₹" . number_format($r['total'], 2) .
        " has been received. Payment: " . strtoupper($payMethod) . ".</p><p>We will keep you updated on WhatsApp/SMS.</p>");

    /* v4: notify each seller in the order + low-stock warnings (best-effort) */
    try {
        $perSeller = [];
        foreach ($r['lines'] as $l) $perSeller[$l['seller']] = ($perSeller[$l['seller']] ?? 0) + $l['price'] * $l['qty'];
        $stV = $pdo->prepare('SELECT vacation FROM sellers WHERE id = ?');
        foreach ($perSeller as $sl => $amount) {
            dealer_notify((string)$sl, 'order', 'New order ' . $orderNo,
                '₹' . number_format($amount, 0) . ' of your parts were ordered. Accept it in Orders.', '#/orders');
        }
        foreach ($r['lines'] as $l) {
            $stV->execute([$l['seller']]);
            $sv = $stV->fetch();
            if ($sv && (int)$sv['vacation']) continue;               /* vacation seller: stock untouched */
            $stL = $pdo->prepare('SELECT stock, low_th FROM offers WHERE part_id = ? AND seller_id = ? AND cond = ?');
            $stL->execute([$l['pid'], $l['seller'], $l['cond']]);
            $o = $stL->fetch();
            if ($o && (int)$o['stock'] <= (int)$o['low_th']) {
                dealer_notify((string)$l['seller'], 'stock', ((int)$o['stock'] === 0 ? 'Out of stock: ' : 'Low stock: ') . $l['pid'],
                    'Stock is now ' . (int)$o['stock'] . ' (threshold ' . (int)$o['low_th'] . '). Restock soon.', '#/listings');
            }
        }
    } catch (Throwable $e) { /* notifications never break checkout */ }

    /* v5: auto risk rules (high-value COD, order velocity) — best-effort */
    try { if (function_exists('risk_auto_order')) {
        $stR = $pdo->prepare('SELECT order_no, user_id, payment_method, total FROM orders WHERE id = ?');
        $stR->execute([$oid]);
        risk_auto_order($stR->fetch() ?: []);
    } } catch (Throwable $e) { /* risk flags never break checkout */ }

    ok_out(['order' => $order,
            'pay' => $simPay ? ['sim' => true, 'order_no' => $orderNo, 'amount' => round($r['total'] * 100), 'currency' => 'INR'] :
                   ($payMethod === 'razorpay' ? ['key' => $rzpCfg['key_id'], 'order_id' => $rzpOrder['id'],
                                                  'amount' => round($r['total'] * 100), 'currency' => 'INR'] : null)]);
}

/* POST /api/pay/verify  {order_no, razorpay_order_id, razorpay_payment_id, razorpay_signature} */
function api_pay_verify(): void {
    require_method('POST');
    $in = json_in();
    $rzp = $GLOBALS['SH_CFG']['razorpay'] ?? [];
    if (empty($rzp['key_secret'])) fail('payments_not_configured', 503);
    $sig = (string)($in['razorpay_signature'] ?? '');
    $expect = hash_hmac('sha256', ($in['razorpay_order_id'] ?? '') . '|' . ($in['razorpay_payment_id'] ?? ''), $rzp['key_secret']);
    if (!hash_equals($expect, $sig)) fail('bad_signature', 400);

    $pdo = db(); $now = now_utc();
    $st = $pdo->prepare("SELECT * FROM orders WHERE order_no = ? AND razorpay_order_id = ?");
    $st->execute([(string)($in['order_no'] ?? ''), (string)($in['razorpay_order_id'] ?? '')]);
    $o = $st->fetch();
    if (!$o) fail('order_not_found', 404);
    if ($o['payment_status'] !== 'paid') {
        $pdo->prepare("UPDATE orders SET payment_status = 'paid', order_status = 'confirmed', razorpay_payment_id = ?, updated_at = ? WHERE id = ?")
            ->execute([(string)($in['razorpay_payment_id'] ?? ''), $now, $o['id']]);
        $pdo->prepare('INSERT INTO order_events (order_id, status, note, created_at) VALUES (?,?,?,?)')
            ->execute([$o['id'], 'confirmed', 'Payment received online (Razorpay)', $now]);
    }
    $st = $pdo->prepare('SELECT * FROM orders WHERE id = ?'); $st->execute([$o['id']]);
    ok_out(['order' => order_to_api($st->fetch())]);
}

/* POST /api/pay/webhook — Razorpay webhook (configure in dashboard: /api/pay/webhook) */
function api_pay_webhook(): void {
    require_method('POST');
    $raw = file_get_contents('php://input') ?? '';
    $sig = $_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ?? '';
    $secret = $GLOBALS['SH_CFG']['razorpay']['webhook_secret'] ?? '';
    if ($secret === '') fail('webhook_not_configured', 503);
    if (!hash_equals(hash_hmac('sha256', $raw, $secret), $sig)) fail('bad_signature', 400);
    $ev = json_decode($raw, true);
    $type = $ev['event'] ?? '';
    if ($type !== 'payment.captured' && $type !== 'order.paid') ok_out(['ignored' => $type]);

    $pdo = db(); $now = now_utc();
    $rzo = $ev['payload']['payment']['entity']['order_id'] ?? $ev['payload']['order']['entity']['id'] ?? '';
    $rzp = $ev['payload']['payment']['entity']['id'] ?? null;
    $st = $pdo->prepare('SELECT * FROM orders WHERE razorpay_order_id = ?');
    $st->execute([$rzo]);
    $o = $st->fetch();
    if ($o && $o['payment_status'] !== 'paid') {
        $pdo->prepare("UPDATE orders SET payment_status = 'paid', order_status = 'confirmed', razorpay_payment_id = ?, updated_at = ? WHERE id = ?")
            ->execute([$rzp, $now, $o['id']]);
        $pdo->prepare('INSERT INTO order_events (order_id, status, note, created_at) VALUES (?,?,?,?)')
            ->execute([$o['id'], 'confirmed', 'Payment captured (webhook)', $now]);
    }
    ok_out(['processed' => true]);
}

/* GET /api/orders/{order_no} — owner or guest with order_no */
function api_order_view(string $orderNo): void {
    require_method('GET');
    $pdo = db();
    $st = $pdo->prepare('SELECT * FROM orders WHERE order_no = ?');
    $st->execute([$orderNo]);
    $o = $st->fetch();
    if (!$o) fail('not_found', 404);
    $u = current_user();
    $isOwner = $u && ((int)$o['user_id'] === (int)$u['id'] || $u['role'] === 'admin');
    if (!$isOwner) fail('forbidden', 403);
    ok_out(['order' => order_to_api($o)]);
}

/* ---- wishlist ---- */
function api_wishlist_get(): void {
    require_method('GET');
    $u = require_user();
    $st = db()->prepare('SELECT part_id FROM wishlist WHERE user_id = ?');
    $st->execute([$u['id']]);
    ok_out(['wishlist' => array_column($st->fetchAll(), 'part_id')]);
}
function api_wishlist_toggle(string $pid): void {
    require_method('POST', 'DELETE');
    $u = require_user();
    $pdo = db();
    $st = $pdo->prepare('SELECT id FROM wishlist WHERE user_id = ? AND part_id = ?');
    $st->execute([$u['id'], $pid]);
    if ($st->fetch()) {
        $pdo->prepare('DELETE FROM wishlist WHERE user_id = ? AND part_id = ?')->execute([$u['id'], $pid]);
        ok_out(['wishlist' => false]);
    } else {
        $pdo->prepare('INSERT INTO wishlist (user_id, part_id) VALUES (?,?)')->execute([$u['id'], $pid]);
        ok_out(['wishlist' => true]);
    }
}

/* ---- helpers ---- */
function normalize_items($items): array {
    if (!is_array($items)) return [];
    $out = [];
    foreach ($items as $it) {
        if (!is_array($it) || empty($it['pid'])) continue;
        $out[] = ['pid' => (string)$it['pid'], 'seller' => (string)($it['seller'] ?? ''),
                  'cond' => (string)($it['cond'] ?? ''), 'qty' => (int)($it['qty'] ?? 1)];
    }
    return $out;
}

function razorpay_create_order(int $paise, ?string $email, string $phone): ?array {
    $paise = max(100, $paise);   /* Razorpay minimum ₹1.00 */
    $cfg = $GLOBALS['SH_CFG']['razorpay'];
    $ch = curl_init('https://api.razorpay.com/v1/orders');
    $body = json_encode(['amount' => $paise, 'currency' => 'INR', 'receipt' => 'rcpt_' . rand_token(10),
                         'notes' => ['email' => $email, 'phone' => $phone]]);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_USERPWD => $cfg['key_id'] . ':' . $cfg['key_secret'],
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_TIMEOUT => 20,
    ]);
    $res = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($code >= 200 && $code < 300) {
        $j = json_decode((string)$res, true);
        return is_array($j) && isset($j['id']) ? $j : null;
    }
    return null;
}

/* =====================================================================
   v4 — POST /api/returns  (auth)  {order_no, part_id, seller_id, kind: return|rto, qty?, reason, comment?}
   Customer opens a return / RTO request against one seller's line — one ITEM
   at a time (v8: qty defaults to the full line, capped so the total returned
   units for the line can never exceed the quantity ordered). */
function api_return_request(): void {
    require_method('POST');
    $u = require_user();
    $in = json_in();
    $orderNo = trim((string)($in['order_no'] ?? ''));
    $pid = trim((string)($in['part_id'] ?? ''));
    $sid = trim((string)($in['seller_id'] ?? ''));
    $kind = ($in['kind'] ?? 'return') === 'rto' ? 'rto' : 'return';
    $reason = trim((string)($in['reason'] ?? ''));
    $comment = trim((string)($in['comment'] ?? ''));
    if ($orderNo === '' || $pid === '' || $sid === '') fail('bad_request');
    if (mb_strlen($reason) < 3) fail('reason_required', 422);
    if (mb_strlen($reason) > 120 || mb_strlen($comment) > 500) fail('too_long', 422);

    $pdo = db();
    $st = $pdo->prepare('SELECT * FROM orders WHERE order_no = ? AND user_id = ?');
    $st->execute([$orderNo, $u['id']]);
    $o = $st->fetch();
    if (!$o) fail('not_found', 404);
    if (!in_array($o['order_status'], ['shipped', 'delivered'], true)) fail('not_returnable', 422);

    $itQ = $pdo->prepare('SELECT * FROM order_items WHERE order_id = ? AND part_id = ? AND seller_id = ?');
    $itQ->execute([$o['id'], $pid, $sid]);
    $it = $itQ->fetch();
    if (!$it) fail('not_in_order', 404);

    /* v8: the return tracks the ITEM and its QUANTITY — a customer can return
       2 of 3 filters, or the mirror but not the headlamp. The total returned
       quantity for a line can never exceed the quantity ordered (open cases
       count against the remaining allowance), which is what makes duplicate
       refund cases harmless: every case refunds its own slice. */
    $lineQty = (int)$it['qty'];
    $qty = (int)($in['qty'] ?? $lineQty);
    if ($qty < 1 || $qty > $lineQty) fail('bad_return_qty', 422, ['ordered' => $lineQty]);
    $alreadyQ = $pdo->prepare("SELECT COALESCE(SUM(qty), 0) FROM dealer_returns WHERE order_id = ? AND part_id = ? AND seller_id = ? AND status IN ('requested','approved','received','refund_initiated','refunded')");
    $alreadyQ->execute([$o['id'], $pid, $sid]);
    $already = (int)$alreadyQ->fetchColumn();
    if ($qty + $already > $lineQty) fail('return_qty_exceeded', 409, ['ordered' => $lineQty, 'already_returned' => $already]);

    $pdo->prepare('INSERT INTO dealer_returns (order_id, order_no, seller_id, user_id, customer_name, part_id, part_name, cond, qty, amount, kind, reason, comment, status, created_at)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([$o['id'], $orderNo, $sid, $u['id'], $u['name'], $pid, $it['part_name'], $it['cond'], $qty,
                   round((float)$it['price'] * $qty, 2), $kind, $reason, $comment ?: null, 'requested', now_utc()]);
    $rid = (int)$pdo->lastInsertId();
    /* v6: open the case timeline — first entry written by the customer */
    $pdo->prepare('INSERT INTO return_events (return_id, actor_kind, actor, kind, body, created_at) VALUES (?,?,?,?,?,?)')
        ->execute([$rid, 'customer', $u['name'], 'status',
                   ($kind === 'rto' ? 'RTO requested' : 'Return requested') . ' — ' . $reason . ($comment ? ' ("' . $comment . '")' : ''), now_utc()]);
    dealer_notify($sid, 'return', ($kind === 'rto' ? 'RTO raised: ' : 'Return requested: ') . $orderNo,
        $it['part_name'] . ' — ' . $reason, '#/returns');
    ok_out(['requested' => true, 'return_id' => $rid]);
}
