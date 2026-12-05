<?php
/* Commerce endpoints: coupon check, cart validation, orders, Razorpay, wishlist. */
declare(strict_types=1);

/* POST /api/coupon/check  {code, subtotal} */
function api_coupon_check(): void {
    require_method('POST');
    $in = json_in();
    $code = strtoupper(trim((string)($in['code'] ?? '')));
    $sub = (float)($in['subtotal'] ?? 0);
    $st = db()->prepare('SELECT * FROM coupons WHERE code = ? AND is_active = 1');
    $st->execute([$code]);
    $c = $st->fetch();
    if (!$c) fail('invalid_coupon', 404);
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

/* POST /api/orders  (auth)  {items, addr:{name,phone,pin,addr,city,state,landmark}, pay, coupon, vehicle, wa} */
function api_order_create(): void {
    require_method('POST');
    $u = require_user();
    $in = json_in();
    $items = normalize_items($in['items'] ?? []);
    if (!$items) fail('empty_cart');
    $addr = $in['addr'] ?? [];
    $pay = $in['pay'] ?? null;
    if (!in_array($pay, ['upi','card','nb'], true)) fail('prepaid_method_required', 422);
    $rzpCfg = $GLOBALS['SH_CFG']['razorpay'] ?? [];
    if (empty($rzpCfg['key_id']) || empty($rzpCfg['key_secret']) || empty($rzpCfg['webhook_secret'])) {
        fail('online_payments_unavailable', 503);
    }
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
    if (isset($in['expected_total_paise']) && $in['expected_total_paise'] !== (int)round($r['total'] * 100)) {
        fail('quote_changed', 409);
    }
    $payMethod = 'razorpay';
    $rzpOrder = razorpay_create_order((int) round($r['total'] * 100), $u['email'] ?? null, $phone);
    if (empty($rzpOrder['id'])) fail('payment_gateway_error', 502);

    $pdo->beginTransaction();
    try {
        /* reserve stock atomically */
        foreach ($r['lines'] as $l) {
            $st = $pdo->prepare('UPDATE offers SET stock = stock - ? WHERE part_id = ? AND seller_id = ? AND cond = ? AND stock >= ? AND paused = 0 AND price = ?');
            $st->execute([$l['qty'], $l['pid'], $l['seller'], $l['cond'], $l['qty'], $l['price']]);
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
        $pdo->prepare('INSERT INTO order_events (order_id, status, note, created_at) VALUES (?,?,?,?)')
            ->execute([$oid, 'placed', 'Order placed — awaiting online payment', $now]);
        if (!empty($r['coupon'])) {
            $pdo->prepare('UPDATE coupons SET used_count = used_count + 1 WHERE code = ?')->execute([$r['coupon']]);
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

    ok_out(['order' => $order,
            'pay' => $payMethod === 'razorpay' ? ['key' => $rzpCfg['key_id'], 'order_id' => $rzpOrder['id'],
                                                  'amount' => round($r['total'] * 100), 'currency' => 'INR'] : null]);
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
    $u = require_user();
    if ((int)$u['id'] !== (int)$o['user_id']) fail('forbidden', 403);
    // The checkout signature identifies this payment. Capture is confirmed by webhook.
    ok_out(['order' => order_to_api($o), 'captured' => $o['payment_status'] === 'paid']);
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
    if ($o) {
        $payment = $ev['payload']['payment']['entity'] ?? [];
        if (!$rzp || ($payment['status'] ?? '') !== 'captured' || ($payment['currency'] ?? '') !== 'INR'
            || ($payment['amount'] ?? null) !== (int)round((float)$o['total'] * 100)) fail('capture_mismatch', 409);
        $pdo->beginTransaction();
        try {
            $update = $pdo->prepare("UPDATE orders SET payment_status='paid', order_status='confirmed', razorpay_payment_id=?, updated_at=? WHERE id=? AND payment_status='pending' AND order_status='placed'");
            $update->execute([$rzp,$now,$o['id']]);
            if ($update->rowCount()) {
                $pdo->prepare('INSERT INTO order_events (order_id,status,note,created_at) VALUES (?,?,?,?)')->execute([$o['id'],'confirmed','Captured payment verified',$now]);
            } else {
                $review = $pdo->prepare("UPDATE orders SET payment_status='review',razorpay_payment_id=?,updated_at=? WHERE id=? AND order_status='cancelled' AND payment_status IN ('failed','pending')");
                $review->execute([$rzp,$now,$o['id']]);
            }
            $pdo->commit();
        } catch(Throwable $e) { $pdo->rollBack(); throw $e; }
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
