<?php
/* Dealer (seller) portal endpoints v3.
   Auth: JWT with claims {sid: <seller_id>, scope: 'dealer'} — completely
   separate from customer/admin tokens (no uid claim -> current_user() rejects).
   Scope: ONLY the dealer's own offers, order items, settlements and profile. */
declare(strict_types=1);

/* ---------- auth ---------- */
function current_dealer(): ?array {
    static $d = false;
    if ($d !== false) return $d;
    $claims = jwt_verify(bearer_token());
    if (!$claims || ($claims['scope'] ?? '') !== 'dealer' || empty($claims['sid'])) return $d = null;
    try {
        $st = db()->prepare('SELECT * FROM sellers WHERE id = ?');
        $st->execute([(string)$claims['sid']]);
        $row = $st->fetch();
    } catch (Throwable $e) { $row = null; }
    return $d = $row ?: null;
}
function require_dealer(): array {
    $d = current_dealer();
    if (!$d) fail('unauthorized', 401);
    if (!empty($d['suspended']) && (int)$d['suspended']) fail('account_suspended', 403);   /* v5 */
    return $d;
}
function dealer_public(array $s): array {
    return ['id' => $s['id'], 'name' => $s['name'], 'type' => $s['type'], 'city' => $s['city'],
            'rating' => (float)$s['rating'], 'orders_count' => $s['orders_count'], 'ret' => $s['ret'] !== null ? (float)$s['ret'] : null,
            'verified' => (int)$s['verified'] ? true : false, 'since' => $s['since_year'], 'resp' => $s['resp'],
            'plan' => $s['plan'], 'spec' => $s['spec'], 'email' => $s['email'] ?? null,
            'phone' => $s['phone'] ?? null, 'addr' => $s['addr'] ?? null,
            'gstin' => $s['gstin'] ?? null, 'pan' => $s['pan'] ?? null,
            'bank_name' => $s['bank_name'] ?? null, 'bank_acct' => $s['bank_acct'] ?? null,
            'bank_ifsc' => $s['bank_ifsc'] ?? null, 'upi_id' => $s['upi_id'] ?? null,
            'vacation' => (int)($s['vacation'] ?? 0) ? true : false, 'shop_tag' => $s['shop_tag'] ?? null,
            'kyc_status' => (string)($s['kyc_status'] ?? 'pending'), 'kyc_note' => $s['kyc_note'] ?? null];
}

/* dealer notification (never blocks the calling operation) */
function dealer_notify(string $sid, string $kind, string $title, string $body = '', string $link = ''): void {
    try {
        db()->prepare('INSERT INTO dealer_notifications (seller_id, kind, title, body, link, is_read, created_at) VALUES (?,?,?,?,?,0,?)')
            ->execute([$sid, $kind, $title, $body, $link, now_utc()]);
    } catch (Throwable $e) { /* best-effort */ }
}
function dealer_log(string $action, string $entity, string $entity_id, string $detail = ''): void {
    try {
        $d = function_exists('current_dealer') ? current_dealer() : null;
        db()->prepare('INSERT INTO admin_log (admin_id, admin_name, action, entity, entity_id, detail, created_at) VALUES (?,?,?,?,?,?,?)')
            ->execute([null, $d['name'] ?? 'dealer', $action, $entity, $entity_id, substr($detail, 0, 250), now_utc()]);
    } catch (Throwable $e) { /* never break the operation */ }
}
function dealer_payout_pct(string $k): float {
    return (float)setting($k, (string)($GLOBALS['SH_CFG'][$k] ?? 0));
}

/* ---------- POST /api/dealer/login  {email, password} ---------- */
function api_dealer_login(): void {
    require_method('POST');
    $in = json_in();
    $email = strtolower(trim((string)($in['email'] ?? '')));
    $pass = (string)($in['password'] ?? '');
    if ($email === '' || $pass === '') fail('bad_request');
    $st = db()->prepare('SELECT * FROM sellers WHERE email = ?');
    $st->execute([$email]);
    $s = $st->fetch();
    if (!$s || empty($s['password_hash']) || !password_verify($pass, (string)$s['password_hash'])) fail('bad_credentials', 401);
    if (!empty($s['suspended']) && (int)$s['suspended']) fail('account_suspended', 403);   /* v5 */
    ok_out(['token' => jwt_sign(['sid' => (string)$s['id'], 'scope' => 'dealer']),
            'dealer' => dealer_public($s)]);
}

/* ---------- GET /api/dealer/me ---------- */
function api_dealer_me(): void {
    require_method('GET');
    $d = require_dealer();
    ok_out(['dealer' => dealer_public($d)]);
}

/* ---------- GET /api/dealer/stats ---------- */
function api_dealer_stats(): void {
    require_method('GET');
    $d = require_dealer();
    $sid = $d['id'];
    $pdo = db();

    /* my revenue = my order lines, in non-cancelled orders */
    $rev30 = (float)qval($pdo, "SELECT COALESCE(SUM(oi.price*oi.qty),0) FROM order_items oi
              JOIN orders o ON o.id = oi.order_id
              WHERE oi.seller_id = ? AND o.order_status <> 'cancelled' AND o.created_at >= ?", [$sid, days_back(30)]);
    $rev30prev = (float)qval($pdo, "SELECT COALESCE(SUM(oi.price*oi.qty),0) FROM order_items oi
              JOIN orders o ON o.id = oi.order_id
              WHERE oi.seller_id = ? AND o.order_status <> 'cancelled' AND o.created_at >= ? AND o.created_at < ?", [$sid, days_back(60), days_back(30)]);
    $ord30 = (int)qval($pdo, "SELECT COUNT(DISTINCT o.id) FROM order_items oi
              JOIN orders o ON o.id = oi.order_id
              WHERE oi.seller_id = ? AND o.created_at >= ?", [$sid, days_back(30)]);
    $ord30prev = (int)qval($pdo, "SELECT COUNT(DISTINCT o.id) FROM order_items oi
              JOIN orders o ON o.id = oi.order_id
              WHERE oi.seller_id = ? AND o.created_at >= ? AND o.created_at < ?", [$sid, days_back(60), days_back(30)]);
    $revAll = (float)qval($pdo, "SELECT COALESCE(SUM(oi.price*oi.qty),0) FROM order_items oi
              JOIN orders o ON o.id = oi.order_id
              WHERE oi.seller_id = ? AND o.order_status <> 'cancelled'", [$sid]);

    /* pipeline: my orders awaiting acceptance (placed, no seller_accepted event yet) */
    $pending = (int)qval($pdo, "SELECT COUNT(DISTINCT o.id) FROM order_items oi
              JOIN orders o ON o.id = oi.order_id
              WHERE oi.seller_id = ? AND o.order_status = 'placed'
                AND NOT EXISTS (SELECT 1 FROM order_events ev WHERE ev.order_id = o.id AND ev.status = 'seller_accepted' AND ev.note = ?)", [$sid, $sid]);
    $to_ship = (int)qval($pdo, "SELECT COUNT(DISTINCT o.id) FROM order_items oi
              JOIN orders o ON o.id = oi.order_id
              WHERE oi.seller_id = ? AND o.order_status IN ('confirmed','packed')", [$sid]);

    /* stock */
    $low = $pdo->prepare('SELECT f.id, f.part_id, p.name, p.img, f.cond, f.stock, f.price
                          FROM offers f JOIN parts p ON p.id = f.part_id
                          WHERE f.seller_id = ? AND f.stock > 0 AND f.stock <= 5 ORDER BY f.stock ASC LIMIT 8');
    $low->execute([$sid]);
    $low_list = $low->fetchAll();
    $oos = (int)qval($pdo, 'SELECT COUNT(*) FROM offers WHERE seller_id = ? AND stock = 0', [$sid]);
    $listings = (int)qval($pdo, 'SELECT COUNT(*) FROM offers WHERE seller_id = ?', [$sid]);

    /* settlement snapshot */
    $pay = dealer_payout_rows($pdo, $sid);
    $next_payout = 0.0; $paid_total = 0.0; $processing = 0.0; $in_transit = 0.0;
    foreach ($pay['rows'] as $r) {
        if ($r['status'] === 'processing') { $processing += $r['net']; $next_payout += $r['net']; }
        elseif ($r['status'] === 'in_transit') { $in_transit += $r['net']; }
        else { $paid_total += $r['net']; }
    }

    /* v4: engagement + ops counters */
    $returns_open = (int)qval($pdo, "SELECT COUNT(*) FROM dealer_returns WHERE seller_id = ? AND status IN ('requested','approved')", [$sid]);
    $unread = (int)qval($pdo, 'SELECT COUNT(*) FROM dealer_notifications WHERE seller_id = ? AND is_read = 0', [$sid]);
    $qa_pending = (int)qval($pdo, 'SELECT COUNT(*) FROM part_qa WHERE seller_id = ? AND answer IS NULL', [$sid]);
    $reply_pending = (int)qval($pdo, 'SELECT COUNT(*) FROM part_reviews WHERE seller_id = ? AND status = \'visible\' AND reply IS NULL', [$sid]);

    /* v4: buy-box quick stat (contested = same part+cond sold by others too) */
    $contested = (int)qval($pdo, 'SELECT COUNT(*) FROM offers f WHERE f.seller_id = ?
        AND EXISTS (SELECT 1 FROM offers f2 WHERE f2.part_id = f.part_id AND f2.cond = f.cond AND f2.seller_id <> f.seller_id)', [$sid]);
    $held = (int)qval($pdo, 'SELECT COUNT(*) FROM offers f WHERE f.seller_id = ?
        AND EXISTS (SELECT 1 FROM offers f2 WHERE f2.part_id = f.part_id AND f2.cond = f.cond AND f2.seller_id <> f.seller_id)
        AND f.price <= COALESCE((SELECT MIN(f3.price) FROM offers f3 WHERE f3.part_id = f.part_id AND f3.cond = f.cond), f.price)', [$sid]);

    $stats = [
        'rev30' => round($rev30, 2), 'rev30_delta' => $rev30prev > 0 ? round(($rev30 - $rev30prev) / $rev30prev * 100, 1) : ($rev30 > 0 ? 100.0 : 0.0),
        'orders30' => $ord30, 'orders30_delta' => $ord30prev > 0 ? round(($ord30 - $ord30prev) / $ord30prev * 100, 1) : ($ord30 > 0 ? 100.0 : 0.0),
        'aov30' => $ord30 > 0 ? round($rev30 / $ord30, 2) : 0.0,
        'revenue_all' => round($revAll, 2),
        'pending_accept' => $pending, 'to_ship' => $to_ship,
        'listings' => $listings, 'low_stock' => count($low_list) + 0, 'out_of_stock' => $oos,
        'low_list' => $low_list,
        'rating' => (float)$d['rating'], 'ret' => $d['ret'] !== null ? (float)$d['ret'] : null,
        'plan' => $d['plan'], 'verified' => (int)$d['verified'] ? true : false,
        'vacation' => (int)($d['vacation'] ?? 0) ? true : false,
        'returns_open' => $returns_open, 'unread' => $unread,
        'qa_pending' => $qa_pending, 'reply_pending' => $reply_pending,
        'buybox' => ['contested' => $contested, 'held' => $held,
                     'rate' => $contested > 0 ? round($held / $contested * 100, 0) : 100],
        'payouts' => ['next' => round($next_payout, 2), 'processing' => round($processing, 2),
                      'in_transit' => round($in_transit, 2), 'paid' => round($paid_total, 2)],
    ];
    ok_out(['stats' => $stats]);
}

/* ---------- GET /api/dealer/series?days=30 — my chart data ---------- */
function api_dealer_series(): void {
    require_method('GET');
    $d = require_dealer();
    $sid = $d['id'];
    $pdo = db();
    $days = min(90, max(7, (int)qp('days', '30')));
    $since = days_back($days);

    $st = $pdo->prepare("SELECT DATE(o.created_at) d, COALESCE(SUM(oi.price*oi.qty),0) revenue, COUNT(DISTINCT o.id) orders
                         FROM order_items oi JOIN orders o ON o.id = oi.order_id
                         WHERE oi.seller_id = ? AND o.created_at >= ? AND o.order_status <> 'cancelled'
                         GROUP BY DATE(o.created_at)");
    $st->execute([$sid, $since]);
    $byDay = [];
    foreach ($st->fetchAll() as $r) $byDay[$r['d']] = ['revenue' => (float)$r['revenue'], 'orders' => (int)$r['orders']];
    $series = [];
    for ($i = $days - 1; $i >= 0; $i--) {
        $dt = gmdate('Y-m-d', time() - $i * 86400);
        $series[] = ['d' => $dt, 'revenue' => $byDay[$dt]['revenue'] ?? 0.0, 'orders' => $byDay[$dt]['orders'] ?? 0];
    }
    $cm = $pdo->prepare("SELECT COALESCE(NULLIF(p.cat,''),'other') cat, SUM(oi.price*oi.qty) revenue, SUM(oi.qty) qty
                         FROM order_items oi
                         JOIN orders o ON o.id = oi.order_id AND o.order_status <> 'cancelled'
                         LEFT JOIN parts p ON p.id = oi.part_id
                         WHERE oi.seller_id = ? AND o.created_at >= ?
                         GROUP BY COALESCE(NULLIF(p.cat,''),'other') ORDER BY revenue DESC LIMIT 8");
    $cm->execute([$sid, $since]);
    $cat_mix = array_map(fn($r) => ['cat' => $r['cat'], 'revenue' => (float)$r['revenue'], 'qty' => (int)$r['qty']], $cm->fetchAll());
    $tp = $pdo->prepare("SELECT oi.part_id, oi.part_name, SUM(oi.qty) sold, SUM(oi.price*oi.qty) revenue
                         FROM order_items oi JOIN orders o ON o.id = oi.order_id AND o.order_status <> 'cancelled'
                         WHERE oi.seller_id = ? AND o.created_at >= ? GROUP BY oi.part_id ORDER BY sold DESC LIMIT 8");
    $tp->execute([$sid, $since]);
    $top_parts = array_map(fn($r) => ['part_id' => $r['part_id'], 'part_name' => $r['part_name'], 'sold' => (int)$r['sold'], 'revenue' => (float)$r['revenue']], $tp->fetchAll());

    $rev = array_sum(array_column($series, 'revenue'));
    $ords = array_sum(array_column($series, 'orders'));
    ok_out(['days' => $days, 'series' => $series, 'cat_mix' => $cat_mix, 'top_parts' => $top_parts,
            'revenue_total' => round($rev, 2), 'orders_total' => $ords,
            'aov' => $ords > 0 ? round($rev / $ords, 2) : 0.0]);
}

/* ---------- GET /api/dealer/offers — my listings ---------- */
function api_dealer_offers(): void {
    require_method('GET');
    $d = require_dealer();
    $sid = $d['id'];
    $pdo = db();
    $st = $pdo->prepare("SELECT f.id, f.part_id, f.cond, f.price, f.stock, f.eta, f.wty, f.preorder, f.views, f.low_th,
                                p.name, p.oem, p.cat, p.img, p.mrp, p.is_active,
                                (SELECT MIN(f2.price) FROM offers f2 WHERE f2.part_id = f.part_id AND f2.cond = f.cond) lowest_price,
                                (SELECT COUNT(*) FROM offers f3 WHERE f3.part_id = f.part_id AND f3.cond = f.cond) offer_count
                         FROM offers f JOIN parts p ON p.id = f.part_id
                         WHERE f.seller_id = ? ORDER BY p.name, f.cond");
    $st->execute([$sid]);
    $offers = array_map(function ($r) {
        $quality = 100;
        if ((int)$r['stock'] === 0) $quality -= 35;
        elseif ((int)$r['stock'] <= (int)$r['low_th']) $quality -= 10;
        if ((int)$r['eta'] > 7) $quality -= 10;
        if ((float)$r['price'] > (float)$r['lowest_price'] * 1.25) $quality -= 15;
        if ((int)$r['preorder']) $quality -= 10;
        if (mb_strlen((string)$r['oem']) < 4) $quality -= 10;
        return ['id' => (int)$r['id'], 'part_id' => $r['part_id'], 'name' => $r['name'], 'oem' => $r['oem'],
                'cat' => $r['cat'], 'img' => $r['img'], 'mrp' => (float)$r['mrp'],
                'cond' => $r['cond'], 'price' => (float)$r['price'], 'stock' => (int)$r['stock'],
                'eta' => (int)$r['eta'], 'wty' => $r['wty'], 'preorder' => (int)$r['preorder'] ? true : false,
                'views' => (int)$r['views'], 'low_th' => (int)$r['low_th'], 'quality' => max(20, $quality),
                'part_active' => (int)$r['is_active'] ? true : false,
                'lowest_price' => (float)$r['lowest_price'], 'offer_count' => (int)$r['offer_count'],
                'cheapest' => abs((float)$r['price'] - (float)$r['lowest_price']) < 0.001];
    }, $st->fetchAll());
    ok_out(['offers' => $offers, 'count' => count($offers)]);
}

/* ---------- POST /api/dealer/offers — upsert my listing ---------- */
function api_dealer_offer_save(): void {
    require_method('POST');
    $d = require_dealer();
    $sid = $d['id'];
    $in = json_in();
    $pdo = db();

    $pid = trim((string)($in['part_id'] ?? ''));
    $cond = strtoupper(trim((string)($in['cond'] ?? '')));
    $price = (float)($in['price'] ?? 0);
    $stock = (int)($in['stock'] ?? -1);
    $eta = (int)($in['eta'] ?? 3);
    $preorder = !empty($in['preorder']) ? 1 : 0;
    $low_th = min(50, max(0, (int)($in['low_th'] ?? 5)));
    $wty = trim((string)($in['wty'] ?? '')) ?: null;
    if ($pid === '' || $cond === '') fail('bad_request');
    if ($price <= 0) fail('invalid_price', 422);
    if ($stock < 0) fail('invalid_stock', 422);
    if ($eta < 0 || $eta > 30) fail('invalid_eta', 422);

    $st = $pdo->prepare('SELECT id, conds, is_active FROM parts WHERE id = ?');
    $st->execute([$pid]);
    $p = $st->fetch();
    if (!$p) fail('part_not_found', 404);
    if (!(int)$p['is_active']) fail('part_inactive', 422);
    $allowed = json_decode((string)$p['conds'], true);
    if (is_array($allowed) && $allowed && !in_array($cond, $allowed, true)) fail('cond_not_offered', 422);

    $st = $pdo->prepare('SELECT id FROM offers WHERE part_id = ? AND seller_id = ? AND cond = ?');
    $st->execute([$pid, $sid, $cond]);
    $ex = $st->fetch();
    if ($ex) {
        $pdo->prepare('UPDATE offers SET price = ?, stock = ?, eta = ?, preorder = ?, low_th = ?, wty = COALESCE(?, wty) WHERE id = ?')
            ->execute([$price, $stock, $eta, $preorder, $low_th, $wty, (int)$ex['id']]);
        dealer_log('dealer_offer_update', 'part', $pid, "$cond → ₹$price, stock $stock");
        dealer_check_undercut($pid, $cond, $sid, $price);
        $gouge = function_exists('gouge_check_offer') ? gouge_check_offer($pid, $sid, $cond) : null;
        ok_out(['offer_id' => (int)$ex['id'], 'updated' => true, 'flagged' => $gouge !== null, 'flag_reason' => $gouge]);
    } else {
        $pdo->prepare('INSERT INTO offers (part_id, seller_id, cond, price, stock, eta, wty, preorder, low_th) VALUES (?,?,?,?,?,?,?,?,?)')
            ->execute([$pid, $sid, $cond, $price, $stock, $eta, $wty, $preorder, $low_th]);
        $newId = (int)$pdo->lastInsertId();   // capture BEFORE dealer_log() inserts admin_log rows
        dealer_log('dealer_offer_create', 'part', $pid, "$cond @ ₹$price");
        dealer_check_undercut($pid, $cond, $sid, $price);
        $gouge = function_exists('gouge_check_offer') ? gouge_check_offer($pid, $sid, $cond) : null;
        ok_out(['offer_id' => $newId, 'created' => true, 'flagged' => $gouge !== null, 'flag_reason' => $gouge]);
    }
}

/* notify competitors when this save makes them no longer the cheapest */
function dealer_check_undercut(string $pid, string $cond, string $mySid, float $myPrice): void {
    try {
        $st = db()->prepare("SELECT f.seller_id, f.price, s.name FROM offers f JOIN sellers s ON s.id = f.seller_id
                             WHERE f.part_id = ? AND f.cond = ? AND f.seller_id <> ? AND f.price > ?");
        $st->execute([$pid, $cond, $mySid, $myPrice]);
        foreach ($st->fetchAll() as $row) {
            dealer_notify((string)$row['seller_id'], 'price', 'Price undercut',
                'A competing offer undercuts you on this part+condition. You were ₹' . number_format((float)$row['price'], 0) .
                ', the new lowest is ₹' . number_format($myPrice, 0) . '.', '#/listings');
        }
    } catch (Throwable $e) { /* best-effort */ }
}

/* ---------- DELETE /api/dealer/offers/{id} ---------- */
function api_dealer_offer_delete(string $id): void {
    require_method('DELETE');
    $d = require_dealer();
    $st = db()->prepare('SELECT id, part_id, cond FROM offers WHERE id = ? AND seller_id = ?');
    $st->execute([(int)$id, $d['id']]);
    $o = $st->fetch();
    if (!$o) fail('not_found', 404);
    db()->prepare('DELETE FROM offers WHERE id = ?')->execute([(int)$o['id']]);
    dealer_log('dealer_offer_delete', 'part', (string)$o['part_id'], (string)$o['cond']);
    ok_out(['deleted' => true]);
}

/* ---------- GET /api/dealer/parts?q= — part search for "add listing" ---------- */
function api_dealer_parts(): void {
    require_method('GET');
    require_dealer();
    $q = qp('q');
    $pdo = db();
    $sql = "SELECT p.id, p.name, p.oem, p.img, p.cat, p.mrp, p.conds
            FROM parts p WHERE p.is_active = 1";
    $args = [];
    if ($q !== '') {
        $sql .= ' AND (p.name LIKE ? OR p.oem LIKE ? OR p.id LIKE ?)';
        $like = "%$q%"; $args = [$like, $like, $like];
    }
    $sql .= ' ORDER BY p.name LIMIT 12';
    $st = $pdo->prepare($sql); $st->execute($args);
    $out = array_map(function ($r) use ($pdo, $q) {
        return ['id' => $r['id'], 'name' => $r['name'], 'oem' => $r['oem'], 'img' => $r['img'],
                'cat' => $r['cat'], 'mrp' => (float)$r['mrp'],
                'conds' => json_decode((string)$r['conds'], true) ?: []];
    }, $st->fetchAll());
    ok_out(['parts' => $out]);
}

/* ---------- GET /api/dealer/orders?page=&status= — orders containing my items ---------- */
function api_dealer_orders(): void {
    require_method('GET');
    $d = require_dealer();
    $sid = $d['id'];
    [$page, $per, $off] = page_params(50);
    $pdo = db();

    $w = ["EXISTS (SELECT 1 FROM order_items oi WHERE oi.order_id = o.id AND oi.seller_id = ?)"]; $args = [$sid];
    if (($s = qp('status')) !== '') { $w[] = 'o.order_status = ?'; $args[] = $s; }
    if (($p = qp('pay')) !== '') { $w[] = 'o.payment_method = ?'; $args[] = $p; }
    if (($q = qp('q')) !== '') { $w[] = '(o.order_no LIKE ? OR o.customer_name LIKE ?)'; $like = "%$q%"; $args[] = $like; $args[] = $like; }
    $where = 'WHERE ' . implode(' AND ', $w);

    $total = (int)qval($pdo, "SELECT COUNT(*) FROM orders o $where", $args);
    $st = $pdo->prepare("SELECT o.* FROM orders o $where ORDER BY o.id DESC LIMIT $per OFFSET $off");
    $st->execute($args);

    $itQ = $pdo->prepare('SELECT * FROM order_items WHERE order_id = ?');
    $myQ = $pdo->prepare('SELECT * FROM order_items WHERE order_id = ? AND seller_id = ?');
    $evQ = $pdo->prepare("SELECT status, note, created_at FROM order_events WHERE order_id = ? ORDER BY id");
    $ntQ = $pdo->prepare("SELECT id, author_kind, author, body, created_at FROM dealer_notes WHERE order_id = ? AND seller_id = ? ORDER BY id");
    /* P3: my parcel's own tracking (order_shipments), falling back to the
       legacy order-level columns for pre-v6 orders that never had rows */
    $myShQ = $pdo->prepare('SELECT * FROM order_shipments WHERE order_id = ? AND seller_id = ?');
    /* v8: per-item return tracking for MY items (units refunded / in open cases) */
    $retQ = $pdo->prepare("SELECT part_id,
                                  SUM(CASE WHEN status = 'refunded' THEN qty ELSE 0 END) done,
                                  SUM(CASE WHEN status IN ('requested','approved','received','refund_initiated') THEN qty ELSE 0 END) open
                           FROM dealer_returns WHERE order_id = ? AND seller_id = ? GROUP BY part_id");
    $out = [];
    foreach ($st->fetchAll() as $o) {
        $itQ->execute([$o['id']]);   $all = $itQ->fetchAll();
        $myQ->execute([$o['id'], $sid]); $mine = $myQ->fetchAll();
        $retQ->execute([$o['id'], $sid]);
        $retByPart = [];
        foreach ($retQ->fetchAll() as $rr) $retByPart[(string)$rr['part_id']] = [(int)$rr['done'], (int)$rr['open']];
        $gross = 0.0; foreach ($mine as $m) $gross += (float)$m['price'] * (int)$m['qty'];
        $sellers = array_unique(array_column($all, 'seller_id'));
        $evQ->execute([$o['id']]);
        $events = $evQ->fetchAll();
        /* P3: my parcel's courier/AWB (own order_shipments row; legacy fallback) */
        $myShQ->execute([$o['id'], $sid]);
        $mySh = $myShQ->fetch();
        $myCourier = $mySh ? $mySh['courier'] : $o['courier'];
        $myTracking = $mySh ? $mySh['tracking_no'] : $o['tracking_no'];
        $myShStatus = $mySh ? (string)$mySh['status'] : null;
        $ntQ->execute([$o['id'], $sid]);
        $notes = $ntQ->fetchAll();
        $accepted = false;
        foreach ($events as $e) if ($e['status'] === 'seller_accepted' && $e['note'] === $sid) $accepted = true;
        $deliveredAt = null;
        foreach ($events as $e) if ($e['status'] === 'delivered') $deliveredAt = $e['created_at'];
        $out[] = [
            'oid' => (int)$o['id'], 'order_no' => $o['order_no'], 'created_at' => $o['created_at'],
            'customer' => $o['customer_name'], 'phone' => $o['phone'] ?? '', 'addr' => $o['addr'] ?? '',
            'pay' => $o['payment_method'], 'pay_status' => $o['payment_status'],
            'status' => $o['order_status'], 'courier' => $myCourier ?? '', 'tracking_no' => $myTracking ?? '',
            'my_shipment_status' => $myShStatus,
            'my_gross' => round($gross, 2),
            'my_items' => array_map(fn($m) => ['part_id' => $m['part_id'], 'name' => $m['part_name'], 'cond' => $m['cond'],
                                               'price' => (float)$m['price'], 'qty' => (int)$m['qty'],
                                               'ret' => $retByPart[(string)$m['part_id']][0] ?? 0,
                                               'ret_open' => $retByPart[(string)$m['part_id']][1] ?? 0], $mine),
            'multi_seller' => count($sellers) > 1,
            'accepted' => $accepted,
            'needs_accept' => $o['order_status'] === 'placed' && !$accepted,
            /* P3: each dealer ships their OWN parcel — also in multi-seller orders */
            'can_ship' => $myShStatus !== null && !in_array($myShStatus, ['delivered', 'returned', 'cancelled'], true)
                          && $o['order_status'] !== 'cancelled'
                          && ((string)$o['payment_method'] === 'cod' || (string)$o['payment_status'] === 'paid'),
            'delivered_at' => $deliveredAt,
            'notes' => array_map(fn($n) => ['id' => (int)$n['id'], 'kind' => $n['author_kind'], 'author' => $n['author'],
                                             'body' => $n['body'], 'at' => $n['created_at']], $notes),
            'events' => array_map(fn($e) => ['status' => $e['status'], 'note' => $e['note'], 'at' => $e['created_at']], $events),
        ];
    }
    ok_out(['orders' => $out, 'total' => $total, 'page' => $page, 'pages' => max(1, (int)ceil($total / $per)), 'per_page' => $per]);
}

/* ---------- POST /api/dealer/order_action  {oid, action: accept|ship, courier?, tracking?} ---------- */
function api_dealer_order_action(): void {
    require_method('POST');
    $d = require_dealer();
    $sid = $d['id'];
    $in = json_in();
    $pdo = db();

    $oid = (int)($in['oid'] ?? 0);
    $action = (string)($in['action'] ?? '');
    $st = $pdo->prepare('SELECT * FROM orders WHERE id = ? OR order_no = ?');
    $st->execute([$oid, (string)($in['oid'] ?? '')]);
    $o = $st->fetch();
    if (!$o) fail('not_found', 404);

    $myQ = $pdo->prepare('SELECT COUNT(*) FROM order_items WHERE order_id = ? AND seller_id = ?');
    $myQ->execute([$o['id'], $sid]);
    if (!(int)$myQ->fetchColumn()) fail('not_your_order', 403);

    $allQ = $pdo->prepare('SELECT DISTINCT seller_id FROM order_items WHERE order_id = ?');
    $allQ->execute([$o['id']]);
    $sellers = array_column($allQ->fetchAll(), 'seller_id');
    $single = count($sellers) === 1 && $sellers[0] === $sid;

    if ($action === 'accept') {
        $chk = $pdo->prepare("SELECT id FROM order_events WHERE order_id = ? AND status = 'seller_accepted' AND note = ?");
        $chk->execute([$o['id'], $sid]);
        if ($chk->fetch()) fail('already_accepted', 409);
        if ($o['order_status'] === 'cancelled') fail('order_cancelled', 422);
        $pdo->prepare("INSERT INTO order_events (order_id, status, note, created_at) VALUES (?,?,?,?)")
            ->execute([$o['id'], 'seller_accepted', $sid, now_utc()]);
        /* auto-confirm single-seller orders: dealer accepted = order confirmed */
        if ($single && $o['order_status'] === 'placed') {
            $pdo->prepare("UPDATE orders SET order_status = 'confirmed', updated_at = ? WHERE id = ?")->execute([now_utc(), $o['id']]);
            $pdo->prepare("INSERT INTO order_events (order_id, status, note, created_at) VALUES (?,?,?,?)")
                ->execute([$o['id'], 'confirmed', 'seller_accepted:' . $sid, now_utc()]);
        }
        dealer_log('dealer_accept', 'order', (string)$o['order_no'], 'seller ' . $sid);
        ok_out(['accepted' => true, 'order_status' => $single && $o['order_status'] === 'placed' ? 'confirmed' : $o['order_status']]);
    }

    if ($action === 'ship') {
        if ($o['order_status'] === 'cancelled') fail('order_cancelled', 422);
        /* v7.1: an unpaid online order cannot be handed to the courier — the
           dealer portal gets the same gate as the dispatch queue */
        if ((string)$o['payment_method'] !== 'cod' && (string)$o['payment_status'] !== 'paid')
            fail('payment_pending', 409, ['payment_status' => $o['payment_status'], 'payment_method' => $o['payment_method'],
                                          'hint' => 'online order is unpaid — dispatch is blocked until payment lands']);
        $courier = trim((string)($in['courier'] ?? ''));
        $tracking = trim((string)($in['tracking'] ?? ''));
        if ($courier === '' || $tracking === '') fail('courier_required', 422);
        if (mb_strlen($courier) > 60 || mb_strlen($tracking) > 60) fail('too_long', 422);

        /* P3 (per-dealer tracking): courier + AWB live on THIS dealer's own
           order_shipments row — never on the shared orders.courier/tracking_no
           columns (a second dealer used to silently overwrite the first).
           Mirrors the v8 dispatch queue rules: a parcel moves only forward,
           re-firing the current status is a safe AWB correction. */
        $shipments = ensure_shipments($o);
        $sh = null;
        foreach ($shipments as $s) if ((string)$s['seller_id'] === (string)$sid) { $sh = $s; break; }
        if (!$sh) fail('shipment_not_found', 404);
        $cur = (string)$sh['status'];
        if (in_array($cur, ['delivered', 'returned', 'cancelled'], true))
            fail('shipment_closed', 409, ['status' => $cur,
                                          'hint' => 'your parcel for this order is already ' . $cur . ' — tracking can no longer change']);
        $now = now_utc();
        $dispatching = in_array($cur, ['awaiting', 'packed'], true);
        if ($dispatching) {
            $pdo->prepare("UPDATE order_shipments SET status = 'dispatched', courier = ?, tracking_no = ?, dispatched_at = COALESCE(dispatched_at, ?), updated_at = ?, updated_by = ? WHERE id = ?")
                ->execute([$courier, $tracking, $now, $now, $d['name'], $sh['id']]);
        } else {
            /* dispatched / in_transit: AWB correction on my own parcel only */
            $pdo->prepare('UPDATE order_shipments SET courier = ?, tracking_no = ?, updated_at = ?, updated_by = ? WHERE id = ?')
                ->execute([$courier, $tracking, $now, $d['name'], $sh['id']]);
        }
        $pdo->prepare('INSERT INTO order_events (order_id, status, note, created_at) VALUES (?,?,?,?)')
            ->execute([$o['id'], $dispatching ? 'shipped' : $o['order_status'],
                       'Shipment (' . ($sh['seller_name'] ?: $sid) . '): dispatched via ' . $courier . ' · AWB ' . $tracking . ($dispatching ? '' : ' (updated)'), $now]);
        /* roll the ORDER status from ALL per-dealer parcels + keep the ledger in step (v7/v8 rules) */
        try { commission_reconcile_order((int)$o['id']); } catch (Throwable $e) {}
        $newStatus = null;
        try { $newStatus = recompute_order_status((int)$o['id']); } catch (Throwable $e) {}
        if ($newStatus === null) { $stO = $pdo->prepare('SELECT order_status FROM orders WHERE id = ?'); $stO->execute([$o['id']]); $newStatus = (string)$stO->fetchColumn(); }
        dealer_log('dealer_ship', 'order', (string)$o['order_no'], "$courier $tracking");
        $shQ = $pdo->prepare('SELECT * FROM order_shipments WHERE id = ?'); $shQ->execute([$sh['id']]);
        ok_out(['shipped' => true, 'courier' => $courier, 'tracking_no' => $tracking,
                'order_status' => $newStatus, 'shipment' => $shQ->fetch(),
                'per_dealer' => true]);
    }

    if ($action === 'bulk_accept') {
        $oids = $in['oids'] ?? [];
        if (!is_array($oids) || !$oids) fail('bad_request');
        $done = 0; $skipped = 0;
        foreach (array_slice($oids, 0, 50) as $oidRaw) {
            $st2 = $pdo->prepare('SELECT * FROM orders WHERE id = ? OR order_no = ?');
            $st2->execute([(int)$oidRaw, (string)$oidRaw]);
            $o2 = $st2->fetch();
            if (!$o2) { $skipped++; continue; }
            $myQ2 = $pdo->prepare('SELECT COUNT(*) FROM order_items WHERE order_id = ? AND seller_id = ?');
            $myQ2->execute([$o2['id'], $sid]);
            if (!(int)$myQ2->fetchColumn()) { $skipped++; continue; }
            $chk2 = $pdo->prepare("SELECT id FROM order_events WHERE order_id = ? AND status = 'seller_accepted' AND note = ?");
            $chk2->execute([$o2['id'], $sid]);
            if ($chk2->fetch() || $o2['order_status'] === 'cancelled') { $skipped++; continue; }
            $pdo->prepare("INSERT INTO order_events (order_id, status, note, created_at) VALUES (?,?,?,?)")
                ->execute([$o2['id'], 'seller_accepted', $sid, now_utc()]);
            $allQ2 = $pdo->prepare('SELECT DISTINCT seller_id FROM order_items WHERE order_id = ?');
            $allQ2->execute([$o2['id']]);
            $sellers2 = array_column($allQ2->fetchAll(), 'seller_id');
            if (count($sellers2) === 1 && $sellers2[0] === $sid && $o2['order_status'] === 'placed') {
                $pdo->prepare("UPDATE orders SET order_status = 'confirmed', updated_at = ? WHERE id = ?")->execute([now_utc(), $o2['id']]);
                $pdo->prepare("INSERT INTO order_events (order_id, status, note, created_at) VALUES (?,?,?,?)")
                    ->execute([$o2['id'], 'confirmed', 'seller_accepted:' . $sid, now_utc()]);
            }
            $done++;
        }
        dealer_log('dealer_bulk_accept', 'order', (string)$done, "accepted $done, skipped $skipped");
        ok_out(['accepted' => $done, 'skipped' => $skipped]);
    }

    fail('bad_action', 422);
}

/* ---------- payouts (computed; T+7 after delivery) ---------- */
function dealer_payout_rows(PDO $pdo, string $sid): array {
    $comm = dealer_payout_pct('commission_pct');
    $gw = dealer_payout_pct('gateway_fee_pct');
    $st = $pdo->prepare("SELECT o.* FROM orders o
                         WHERE o.order_status IN ('shipped','delivered')
                           AND EXISTS (SELECT 1 FROM order_items oi WHERE oi.order_id = o.id AND oi.seller_id = ?)
                         ORDER BY o.id DESC LIMIT 200");
    $st->execute([$sid]);
    $myQ = $pdo->prepare('SELECT price, qty FROM order_items WHERE order_id = ? AND seller_id = ?');
    $evQ = $pdo->prepare("SELECT status, created_at FROM order_events WHERE order_id = ? ORDER BY id");
    /* v5: ledger-backed truth — orders already settled through a payout run show
       the real payout date instead of the computed T+7 estimate */
    $ledger = [];
    try {
        $lq = $pdo->prepare("SELECT order_id, status, paid_at, payout_id FROM commission_ledger WHERE seller_id = ? AND kind = 'order'");
        $lq->execute([$sid]);
        foreach ($lq->fetchAll() as $l) $ledger[(int)$l['order_id']] = $l;
    } catch (Throwable $e) { /* pre-v5 DB */ }
    $rows = [];
    foreach ($st->fetchAll() as $o) {
        $myQ->execute([$o['id'], $sid]);
        $gross = 0.0;
        foreach ($myQ->fetchAll() as $m) $gross += (float)$m['price'] * (int)$m['qty'];
        $evQ->execute([$o['id']]);
        $deliveredAt = null; $shippedAt = null;
        foreach ($evQ->fetchAll() as $e) {
            if ($e['status'] === 'delivered' && $deliveredAt === null) $deliveredAt = $e['created_at'];
            if ($e['status'] === 'shipped' && $shippedAt === null) $shippedAt = $e['created_at'];
        }
        $commission = round($gross * $comm / 100, 2);
        $gateway = $o['payment_method'] === 'razorpay' ? round($gross * $gw / 100, 2) : 0.0;
        $net = round($gross - $commission - $gateway, 2);
        if ($o['order_status'] === 'delivered') {
            $due = $deliveredAt ? strtotime((string)$deliveredAt . ' UTC') + 7 * 86400 : 0;
            $status = $due && $due <= time() ? 'paid' : 'processing';
            $date = $due ? gmdate('d M Y', $due) : '—';
        } else {
            $status = 'in_transit';
            $date = $shippedAt ? gmdate('d M Y', strtotime((string)$shippedAt . ' UTC') + 10 * 86400) : '—';
        }
        $led = $ledger[(int)$o['id']] ?? null;
        if ($led && (string)$led['status'] === 'paid') {
            $status = 'paid';
            $date = $led['paid_at'] ? gmdate('d M Y', strtotime((string)$led['paid_at'] . ' UTC')) : $date;
        } elseif ($led && (string)$led['status'] === 'accrued') {
            $status = $o['order_status'] === 'delivered' ? 'processing' : $status;
        }
        $rows[] = ['payout_no' => 'S-' . $o['id'], 'order_no' => $o['order_no'], 'order_status' => $o['order_status'],
                   'date' => $o['created_at'], 'pay' => $o['payment_method'], 'gross' => round($gross, 2),
                   'commission' => $commission, 'gateway' => $gateway, 'net' => $net,
                   'status' => $status, 'payout_date' => $date];
    }
    return ['rows' => $rows, 'commission_pct' => $comm, 'gateway_pct' => $gw];
}

/* ---------- GET /api/dealer/payouts ---------- */
function api_dealer_payouts(): void {
    require_method('GET');
    $d = require_dealer();
    $pay = dealer_payout_rows(db(), $d['id']);
    $next = 0.0; $paid = 0.0; $processing = 0.0; $transit = 0.0;
    foreach ($pay['rows'] as $r) {
        if ($r['status'] === 'processing') { $processing += $r['net']; $next += $r['net']; }
        elseif ($r['status'] === 'in_transit') $transit += $r['net'];
        else $paid += $r['net'];
    }
    ok_out(['rows' => $pay['rows'], 'commission_pct' => $pay['commission_pct'], 'gateway_pct' => $pay['gateway_pct'],
            'summary' => ['next' => round($next, 2), 'processing' => round($processing, 2),
                          'in_transit' => round($transit, 2), 'paid' => round($paid, 2)]]);
}

/* ---------- GET /api/dealer/export?type=settlements — CSV ---------- */
function api_dealer_export(): void {
    require_method('GET');
    $d = require_dealer();
    $type = qp('type', 'settlements');
    if ($type !== 'settlements') fail('not_found', 404);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="fixitdrive-settlements-' . gmdate('Ymd-Hi') . '.csv"');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
    fputcsv($out, ['payout_no', 'order_no', 'order_status', 'payment', 'gross', 'commission', 'gateway_fee', 'net', 'status', 'expected_payout_date']);
    foreach (dealer_payout_rows(db(), $d['id'])['rows'] as $r)
        fputcsv($out, [$r['payout_no'], $r['order_no'], $r['order_status'], $r['pay'], $r['gross'], $r['commission'], $r['gateway'], $r['net'], $r['status'], $r['payout_date']]);
    fclose($out);
    exit;
}

/* ---------- PUT /api/dealer/profile {name?, city?, type?, spec?} ---------- */
function api_dealer_profile_update(): void {
    require_method('PUT', 'POST');
    $d = require_dealer();
    $in = json_in();
    $pdo = db();
    $name = trim((string)($in['name'] ?? $d['name']));
    $city = trim((string)($in['city'] ?? $d['city']));
    $type = trim((string)($in['type'] ?? $d['type']));
    $spec = trim((string)($in['spec'] ?? $d['spec']));
    if (mb_strlen($name) < 2) fail('invalid_name', 422);
    if (mb_strlen($name) > 150 || mb_strlen($city) > 120 || mb_strlen($type) > 120 || mb_strlen($spec) > 255) fail('too_long', 422);
    $pdo->prepare('UPDATE sellers SET name = ?, city = ?, type = ?, spec = ? WHERE id = ?')
        ->execute([$name, $city ?: null, $type ?: null, $spec ?: null, $d['id']]);
    dealer_log('dealer_profile_update', 'seller', $d['id'], $name);
    $st = $pdo->prepare('SELECT * FROM sellers WHERE id = ?'); $st->execute([$d['id']]);
    ok_out(['dealer' => dealer_public($st->fetch())]);
}

/* ---------- POST /api/dealer/password {current, new} ---------- */
function api_dealer_password(): void {
    require_method('POST');
    $d = require_dealer();
    $in = json_in();
    $cur = (string)($in['current'] ?? '');
    $new = (string)($in['new'] ?? '');
    if (strlen($new) < 8) fail('weak_password', 422);
    if (empty($d['password_hash']) || !password_verify($cur, (string)$d['password_hash'])) fail('current_password_required', 403);
    db()->prepare('UPDATE sellers SET password_hash = ? WHERE id = ?')
        ->execute([password_hash($new, PASSWORD_DEFAULT), $d['id']]);
    dealer_log('dealer_password', 'seller', $d['id'], 'password changed');
    ok_out(['changed' => true]);
}

/* =====================================================================
   v4 ENDPOINTS — notifications, returns, reviews, Q&A, analytics,
   bulk CSV, business/GST/bank, vacation, promotions, TCS, GST invoice
   ===================================================================== */

/* ---------- GET /api/dealer/notifications ---------- */
function api_dealer_notifications(): void {
    require_method('GET');
    $d = require_dealer();
    $pdo = db();
    $st = $pdo->prepare('SELECT * FROM dealer_notifications WHERE seller_id = ? ORDER BY id DESC LIMIT 60');
    $st->execute([$d['id']]);
    $rows = array_map(fn($r) => ['id' => (int)$r['id'], 'kind' => $r['kind'], 'title' => $r['title'],
        'body' => $r['body'], 'link' => $r['link'], 'read' => (int)$r['is_read'] ? true : false,
        'at' => $r['created_at']], $st->fetchAll());
    $unread = (int)qval($pdo, 'SELECT COUNT(*) FROM dealer_notifications WHERE seller_id = ? AND is_read = 0', [$d['id']]);
    ok_out(['notifications' => $rows, 'unread' => $unread]);
}

/* ---------- POST /api/dealer/notifications_read  {id?}  (all when omitted) ---------- */
function api_dealer_notifications_read(): void {
    require_method('POST');
    $d = require_dealer();
    $in = json_in();
    if (!empty($in['id'])) {
        db()->prepare('UPDATE dealer_notifications SET is_read = 1 WHERE id = ? AND seller_id = ?')
            ->execute([(int)$in['id'], $d['id']]);
    } else {
        db()->prepare('UPDATE dealer_notifications SET is_read = 1 WHERE seller_id = ?')->execute([$d['id']]);
    }
    ok_out(['read' => true]);
}

/* ---------- GET /api/dealer/returns?status= ---------- */
function api_dealer_returns(): void {
    require_method('GET');
    $d = require_dealer();
    $sid = $d['id'];
    $pdo = db();
    $w = ['seller_id = ?']; $args = [$sid];
    if (($s = qp('status')) !== '') { $w[] = 'status = ?'; $args[] = $s; }
    if (($k = qp('kind')) !== '') { $w[] = 'kind = ?'; $args[] = $k; }
    $st = $pdo->prepare('SELECT * FROM dealer_returns WHERE ' . implode(' AND ', $w) . ' ORDER BY id DESC LIMIT 200');
    $st->execute($args);
    $rows = array_map(fn($r) => ['id' => (int)$r['id'], 'order_id' => (int)$r['order_id'], 'order_no' => $r['order_no'],
        'customer' => $r['customer_name'], 'part_id' => $r['part_id'], 'part_name' => $r['part_name'],
        'cond' => $r['cond'], 'qty' => (int)$r['qty'], 'amount' => (float)$r['amount'],
        'kind' => $r['kind'], 'reason' => $r['reason'], 'comment' => $r['comment'],
        'status' => $r['status'], 'refund' => $r['refund'] !== null ? (float)$r['refund'] : null,
        'created_at' => $r['created_at'], 'resolved_at' => $r['resolved_at']], $st->fetchAll());
    $open = (int)qval($pdo, "SELECT COUNT(*) FROM dealer_returns WHERE seller_id = ? AND status IN ('requested','approved')", [$sid]);
    $value_open = (float)qval($pdo, "SELECT COALESCE(SUM(amount),0) FROM dealer_returns WHERE seller_id = ? AND status IN ('requested','approved')", [$sid]);
    ok_out(['returns' => $rows, 'open' => $open, 'open_value' => round($value_open, 2)]);
}

/* ---------- POST /api/dealer/return_action  {id, action: approve|reject|receive|refund|close, comment?, refund?} ----------
   v7: the dealer's 'refund' action CONFIRMS the part is back and REQUESTS the
   refund — the case moves to 'refund_initiated'. Only FINANCE can complete a
   refund (admin/return_action with a payment reference); the customer sees
   "refunded" only after that backend confirmation. */
function api_dealer_return_action(): void {
    require_method('POST');
    $d = require_dealer();
    $in = json_in();
    $pdo = db();
    $st = $pdo->prepare('SELECT * FROM dealer_returns WHERE id = ? AND seller_id = ?');
    $st->execute([(int)($in['id'] ?? 0), $d['id']]);
    $r = $st->fetch();
    if (!$r) fail('not_found', 404);
    $action = (string)($in['action'] ?? '');
    $now = now_utc();
    $comment = trim((string)($in['comment'] ?? ''));

    $allowed = [
        'requested'        => ['approve', 'reject'],
        'approved'         => ['receive', 'reject'],
        'received'         => ['refund', 'close'],
        'refund_initiated' => [],                        /* v7: in finance's hands now */
        'refunded'         => [],
        'rejected'         => [],
        'closed'           => [],
    ];
    $cur = (string)$r['status'];
    if (!isset($allowed[$cur]) || !in_array($action, $allowed[$cur], true)) fail('invalid_transition', 409);

    if ($action === 'approve') {
        $pdo->prepare("UPDATE dealer_returns SET status = 'approved', resolved_at = ? WHERE id = ?")->execute([$now, $r['id']]);
    } elseif ($action === 'reject') {
        $pdo->prepare("UPDATE dealer_returns SET status = 'rejected', comment = COALESCE(NULLIF(?, ''), comment), resolved_at = ? WHERE id = ?")
            ->execute([$comment, $now, $r['id']]);
    } elseif ($action === 'receive') {
        $pdo->prepare("UPDATE dealer_returns SET status = 'received', resolved_at = ? WHERE id = ?")->execute([$now, $r['id']]);
    } elseif ($action === 'refund') {
        /* v7: dealer requests the refund — finance confirms it against a
           payment reference before the customer ever sees 'refunded' */
        $refund = (float)($in['refund'] ?? $r['amount']);
        $pdo->prepare("UPDATE dealer_returns SET status = 'refund_initiated', refund = ? WHERE id = ?")
            ->execute([$refund, $r['id']]);
        $pdo->prepare("INSERT INTO order_events (order_id, status, note, created_at) VALUES (?,?,?,?)")
            ->execute([$r['order_id'], 'refund', 'seller ' . $d['id'] . ' confirmed part received — refund ₹' . number_format($refund, 0) . ' requested, awaiting finance confirmation', $now]);
    } elseif ($action === 'close') {
        $pdo->prepare("UPDATE dealer_returns SET status = 'closed', resolved_at = ? WHERE id = ?")->execute([$now, $r['id']]);
    }
    /* v6: every dealer action lands in the shared case timeline */
    $labels = ['approve' => 'Approved by dealer — send the part back', 'reject' => 'Rejected by dealer',
               'receive' => 'Part received by dealer',
               'refund' => 'Refund requested by dealer — awaiting finance confirmation',
               'close' => 'Case closed by dealer'];
    try {
        $pdo->prepare('INSERT INTO return_events (return_id, actor_kind, actor, kind, body, created_at) VALUES (?,?,?,?,?,?)')
            ->execute([$r['id'], 'dealer', $d['name'] ?? $d['id'], 'status',
                       $labels[$action] . ($comment ? ' — ' . $comment : ''), $now]);
    } catch (Throwable $e) { /* timeline must never block the action */ }
    dealer_log('dealer_return_' . $action, 'return', (string)$r['order_no'], (string)$r['part_name']);
    ok_out(['id' => (int)$r['id'], 'status' => $action === 'refund' ? 'refund_initiated' : $action]);
}

/* ---------- GET /api/dealer/reviews?filter=pending|all ---------- */
function api_dealer_reviews(): void {
    require_method('GET');
    $d = require_dealer();
    $pdo = db();
    $w = ['r.seller_id = ?']; $args = [$d['id']];
    if (qp('filter') === 'pending') $w[] = 'r.reply IS NULL';
    $st = $pdo->prepare('SELECT r.*, p.name AS part_name, p.img FROM part_reviews r
                         LEFT JOIN parts p ON p.id = r.part_id
                         WHERE ' . implode(' AND ', $w) . ' ORDER BY r.id DESC LIMIT 200');
    $st->execute($args);
    $rows = array_map(fn($x) => ['id' => (int)$x['id'], 'part_id' => $x['part_id'], 'part_name' => $x['part_name'] ?? $x['part_id'],
        'img' => $x['img'], 'author' => $x['author'], 'order_no' => $x['order_no'], 'rating' => (int)$x['rating'],
        'title' => $x['title'], 'body' => $x['body'], 'reply' => $x['reply'], 'reply_at' => $x['reply_at'],
        'at' => $x['created_at']], $st->fetchAll());
    $avg = (float)qval($pdo, "SELECT COALESCE(AVG(rating),0) FROM part_reviews WHERE seller_id = ? AND status = 'visible'", [$d['id']]);
    $pending = (int)qval($pdo, 'SELECT COUNT(*) FROM part_reviews WHERE seller_id = ? AND reply IS NULL', [$d['id']]);
    ok_out(['reviews' => $rows, 'avg' => round($avg, 1), 'pending' => $pending]);
}

/* ---------- POST /api/dealer/review_reply  {id, reply} ---------- */
function api_dealer_review_reply(): void {
    require_method('POST');
    $d = require_dealer();
    $in = json_in();
    $reply = trim((string)($in['reply'] ?? ''));
    if (mb_strlen($reply) < 2) fail('reply_required', 422);
    if (mb_strlen($reply) > 600) fail('too_long', 422);
    $st = db()->prepare('SELECT id FROM part_reviews WHERE id = ? AND seller_id = ?');
    $st->execute([(int)($in['id'] ?? 0), $d['id']]);
    if (!$st->fetch()) fail('not_found', 404);
    db()->prepare('UPDATE part_reviews SET reply = ?, reply_at = ? WHERE id = ?')
        ->execute([$reply, now_utc(), (int)$in['id']]);
    dealer_log('dealer_review_reply', 'review', (string)$in['id'], mb_substr($reply, 0, 60));
    ok_out(['replied' => true]);
}

/* ---------- GET /api/dealer/enquiries?filter=pending|all ---------- */
function api_dealer_enquiries(): void {
    require_method('GET');
    $d = require_dealer();
    $pdo = db();
    $w = ['q.seller_id = ?']; $args = [$d['id']];
    if (qp('filter') === 'pending') $w[] = 'q.answer IS NULL';
    $st = $pdo->prepare('SELECT q.*, p.name AS part_name, p.img FROM part_qa q
                         LEFT JOIN parts p ON p.id = q.part_id
                         WHERE ' . implode(' AND ', $w) . ' ORDER BY q.id DESC LIMIT 200');
    $st->execute($args);
    $rows = array_map(fn($x) => ['id' => (int)$x['id'], 'part_id' => $x['part_id'], 'part_name' => $x['part_name'] ?? $x['part_id'],
        'img' => $x['img'], 'author' => $x['author'], 'question' => $x['question'],
        'answer' => $x['answer'], 'answered_at' => $x['answered_at'], 'at' => $x['created_at']], $st->fetchAll());
    $pending = (int)qval($pdo, 'SELECT COUNT(*) FROM part_qa WHERE seller_id = ? AND answer IS NULL', [$d['id']]);
    ok_out(['enquiries' => $rows, 'pending' => $pending]);
}

/* ---------- POST /api/dealer/enquiry_answer  {id, answer} ---------- */
function api_dealer_enquiry_answer(): void {
    require_method('POST');
    $d = require_dealer();
    $in = json_in();
    $answer = trim((string)($in['answer'] ?? ''));
    if (mb_strlen($answer) < 2) fail('answer_required', 422);
    if (mb_strlen($answer) > 600) fail('too_long', 422);
    $st = db()->prepare('SELECT id, user_id FROM part_qa WHERE id = ? AND seller_id = ?');
    $st->execute([(int)($in['id'] ?? 0), $d['id']]);
    $q = $st->fetch();
    if (!$q) fail('not_found', 404);
    db()->prepare('UPDATE part_qa SET answer = ?, answered_at = ? WHERE id = ?')
        ->execute([$answer, now_utc(), (int)$in['id']]);
    dealer_log('dealer_qa_answer', 'qa', (string)$in['id'], mb_substr($answer, 0, 60));
    ok_out(['answered' => true]);
}

/* ---------- POST /api/dealer/order_note  {oid, body} — message the buyer ---------- */
function api_dealer_order_note(): void {
    require_method('POST');
    $d = require_dealer();
    $in = json_in();
    $body = trim((string)($in['body'] ?? ''));
    if (mb_strlen($body) < 2) fail('note_required', 422);
    if (mb_strlen($body) > 500) fail('too_long', 422);
    $pdo = db();
    $st = $pdo->prepare('SELECT id, order_no FROM orders WHERE id = ? OR order_no = ?');
    $st->execute([(int)($in['oid'] ?? 0), (string)($in['oid'] ?? '')]);
    $o = $st->fetch();
    if (!$o) fail('not_found', 404);
    $myQ = $pdo->prepare('SELECT COUNT(*) FROM order_items WHERE order_id = ? AND seller_id = ?');
    $myQ->execute([$o['id'], $d['id']]);
    if (!(int)$myQ->fetchColumn()) fail('not_your_order', 403);
    $pdo->prepare('INSERT INTO dealer_notes (order_id, seller_id, author_kind, author, body, created_at) VALUES (?,?,?,?,?,?)')
        ->execute([$o['id'], $d['id'], 'dealer', $d['name'], $body, now_utc()]);
    dealer_log('dealer_note', 'order', (string)$o['order_no'], mb_substr($body, 0, 60));
    ok_out(['posted' => true]);
}

/* ---------- GET /api/dealer/analytics?from=YYYY-MM-DD&to=YYYY-MM-DD ---------- */
function api_dealer_analytics(): void {
    require_method('GET');
    $d = require_dealer();
    $sid = $d['id'];
    $pdo = db();
    $to = qp('to', gmdate('Y-m-d'));
    $from = qp('from', gmdate('Y-m-d', time() - 29 * 86400));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) || $from > $to) fail('bad_range', 422);
    $fromTs = strtotime($from . ' UTC');
    $toTs = strtotime($to . ' UTC') + 86399;
    if ($toTs - $fromTs > 366 * 86400) fail('range_too_long', 422);
    $days = (int)(($toTs - $fromTs) / 86400) + 1;
    $fromDt = $from . ' 00:00:00'; $toDt = $to . ' 23:59:59';
    $prevToDt = gmdate('Y-m-d 23:59:59', $fromTs - 1);
    $prevFromDt = gmdate('Y-m-d 00:00:00', $fromTs - $days * 86400);

    /* series in range */
    $st = $pdo->prepare("SELECT DATE(o.created_at) d, COALESCE(SUM(oi.price*oi.qty),0) revenue, COUNT(DISTINCT o.id) orders
                         FROM order_items oi JOIN orders o ON o.id = oi.order_id
                         WHERE oi.seller_id = ? AND o.created_at >= ? AND o.created_at <= ? AND o.order_status <> 'cancelled'
                         GROUP BY DATE(o.created_at)");
    $st->execute([$sid, $fromDt, $toDt]);
    $byDay = [];
    foreach ($st->fetchAll() as $r) $byDay[$r['d']] = ['revenue' => (float)$r['revenue'], 'orders' => (int)$r['orders']];
    $series = [];
    for ($i = 0; $i < $days; $i++) {
        $dt = gmdate('Y-m-d', $fromTs + $i * 86400);
        $series[] = ['d' => $dt, 'revenue' => $byDay[$dt]['revenue'] ?? 0.0, 'orders' => $byDay[$dt]['orders'] ?? 0];
    }
    $rev = array_sum(array_column($series, 'revenue'));
    $ords = array_sum(array_column($series, 'orders'));

    /* previous period comparison */
    $st = $pdo->prepare("SELECT COALESCE(SUM(oi.price*oi.qty),0) revenue, COUNT(DISTINCT o.id) orders
                         FROM order_items oi JOIN orders o ON o.id = oi.order_id
                         WHERE oi.seller_id = ? AND o.created_at >= ? AND o.created_at <= ? AND o.order_status <> 'cancelled'");
    $st->execute([$sid, $prevFromDt, $prevToDt]);
    $pv = $st->fetch() ?: ['revenue' => 0, 'orders' => 0];

    /* buy-box in range: contested listings where I am cheapest + contested revenue */
    $bb = $pdo->prepare("SELECT f.part_id, f.cond, f.price,
                            (SELECT COUNT(*) FROM offers f2 WHERE f2.part_id = f.part_id AND f2.cond = f.cond AND f2.seller_id <> f.seller_id) others,
                            (SELECT MIN(f3.price) FROM offers f3 WHERE f3.part_id = f.part_id AND f3.cond = f.cond) lowest
                         FROM offers f WHERE f.seller_id = ?");
    $bb->execute([$sid]);
    $contested = 0; $held = 0;
    foreach ($bb->fetchAll() as $row) {
        if ((int)$row['others'] === 0) continue;
        $contested++;
        if ((float)$row['price'] <= (float)$row['lowest'] + 0.001) $held++;
    }
    $contestedRev = (float)qval($pdo, "SELECT COALESCE(SUM(oi.price*oi.qty),0) FROM order_items oi
        JOIN orders o ON o.id = oi.order_id AND o.order_status <> 'cancelled' AND o.created_at >= ? AND o.created_at <= ?
        WHERE oi.seller_id = ? AND EXISTS (SELECT 1 FROM offers f2 WHERE f2.part_id = oi.part_id AND f2.cond = oi.cond AND f2.seller_id <> ?)",
        [$fromDt, $toDt, $sid, $sid]);

    /* car make mix via fitment */
    $cm = $pdo->prepare("SELECT fi.brand, COALESCE(SUM(oi.price*oi.qty),0) revenue
                         FROM order_items oi
                         JOIN orders o ON o.id = oi.order_id AND o.order_status <> 'cancelled'
                            AND o.created_at >= ? AND o.created_at <= ?
                         JOIN fitment fi ON fi.part_id = oi.part_id
                         WHERE oi.seller_id = ?
                         GROUP BY fi.brand ORDER BY revenue DESC LIMIT 8");
    $cm->execute([$fromDt, $toDt, $sid]);
    $car_mix = array_map(fn($r) => ['brand' => $r['brand'], 'revenue' => (float)$r['revenue']], $cm->fetchAll());

    /* funnel per listing (top by views) */
    $fn = $pdo->prepare("SELECT f.part_id, p.name, f.cond, f.views, f.price,
                            (SELECT COUNT(*) FROM part_qa q WHERE q.part_id = f.part_id AND q.seller_id = f.seller_id) enquiries,
                            (SELECT COALESCE(SUM(oi.qty),0) FROM order_items oi JOIN orders o ON o.id = oi.order_id
                                AND o.order_status <> 'cancelled' AND o.created_at >= ? AND o.created_at <= ?
                             WHERE oi.part_id = f.part_id AND oi.seller_id = f.seller_id AND oi.cond = f.cond) sold
                         FROM offers f JOIN parts p ON p.id = f.part_id
                         WHERE f.seller_id = ? ORDER BY f.views DESC LIMIT 10");
    $fn->execute([$fromDt, $toDt, $sid]);
    $funnel = array_map(function ($r) {
        $views = max(1, (int)$r['views']);
        return ['part_id' => $r['part_id'], 'name' => $r['name'], 'cond' => $r['cond'],
                'views' => (int)$r['views'], 'enquiries' => (int)$r['enquiries'], 'sold' => (int)$r['sold'],
                'cvr' => round((int)$r['sold'] / $views * 100, 1)];
    }, $fn->fetchAll());

    /* stock-out impact: OOS listings with estimated daily potential (avg units last 90d × price) */
    $so = $pdo->prepare("SELECT f.part_id, p.name, f.cond, f.price, f.low_th,
                            (SELECT COALESCE(AVG(oi.qty),0) FROM order_items oi JOIN orders o ON o.id = oi.order_id
                                AND o.order_status <> 'cancelled' AND o.created_at >= ?
                             WHERE oi.part_id = f.part_id AND oi.seller_id = f.seller_id AND oi.cond = f.cond) avg_qty
                         FROM offers f JOIN parts p ON p.id = f.part_id
                         WHERE f.seller_id = ? AND f.stock = 0 ORDER BY f.price DESC LIMIT 12");
    $so->execute([days_back(90), $sid]);
    $stockout = []; $lostDaily = 0.0;
    foreach ($so->fetchAll() as $r) {
        $pot = round((float)$r['price'] * (float)$r['avg_qty'], 2);
        if ($pot <= 0) continue;
        $lostDaily += $pot;
        $stockout[] = ['part_id' => $r['part_id'], 'name' => $r['name'], 'cond' => $r['cond'],
                       'price' => (float)$r['price'], 'avg_qty' => round((float)$r['avg_qty'], 2), 'potential_day' => $pot];
    }

    ok_out(['from' => $from, 'to' => $to, 'days' => $days, 'series' => $series,
            'revenue' => round($rev, 2), 'orders' => $ords, 'aov' => $ords > 0 ? round($rev / $ords, 2) : 0,
            'prev' => ['revenue' => round((float)$pv['revenue'], 2), 'orders' => (int)$pv['orders']],
            'buybox' => ['contested' => $contested, 'held' => $held,
                         'rate' => $contested > 0 ? round($held / $contested * 100, 0) : 100,
                         'contested_revenue' => round($contestedRev, 2)],
            'car_mix' => $car_mix, 'funnel' => $funnel,
            'stockout' => ['listings' => $stockout, 'potential_day' => round($lostDaily, 2)]]);
}

/* ---------- GET /api/dealer/bulk_template — CSV template ---------- */
function api_dealer_bulk_template(): void {
    require_method('GET');
    require_dealer();
    /* example rows reference REAL catalog parts so a first upload always succeeds */
    $ex = db()->query("SELECT p.id, p.conds FROM parts p JOIN offers f ON f.part_id = p.id
                       WHERE p.is_active = 1 AND f.seller_id = " . db()->quote((string)require_dealer()['id']) . "
                       ORDER BY f.views DESC LIMIT 2")->fetchAll();
    $rows = [];
    foreach ($ex as $i => $p) {
        $conds = json_decode((string)$p['conds'], true) ?: ['OES'];
        $rows[] = [$p['id'], $conds[0], '1240', '24', '3', '0', '5'];
        unset($conds); /* one condition per example */
    }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="fixitdrive-bulk-template.csv"');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
    fputcsv($out, ['part_id', 'cond', 'price', 'stock', 'eta', 'preorder', 'low_th']);
    if ($rows) {
        foreach ($rows as $rr) fputcsv($out, $rr);
    } else {
        fputcsv($out, ['P001', 'OES', '1240', '24', '3', '0', '5']);
    }
    fputcsv($out, ['# cond must be one of OES/OEA/OEM/N (see the part page)', '', '', '', '', '', '']);
    fputcsv($out, ['# price in ₹, stock units, eta days 0-30, preorder 0/1, low_th = low-stock alert', '', '', '', '', '', '']);
    fclose($out);
    exit;
}

/* ---------- POST /api/dealer/bulk_upload  {csv} ---------- */
function api_dealer_bulk_upload(): void {
    require_method('POST');
    $d = require_dealer();
    $sid = $d['id'];
    $in = json_in();
    $csv = (string)($in['csv'] ?? '');
    if ($csv === '') fail('csv_required', 422);
    $lines = preg_split('/\r\n|\r|\n/', trim($csv));
    if (count($lines) < 2) fail('csv_empty', 422);
    $pdo = db();
    $head = array_map(fn($h) => strtolower(trim(str_replace("\xEF\xBB\xBF", '', (string)$h))), str_getcsv((string)array_shift($lines)));
    $need = ['part_id', 'cond', 'price', 'stock'];
    foreach ($need as $col) if (!in_array($col, $head, true)) fail('bad_header', 422, ['expected' => $need]);
    $ix = fn($k) => array_search($k, $head, true);

    $created = 0; $updated = 0; $errors = []; $rowN = 1;
    $allowedConds = ['OES', 'OEA', 'OEM', 'N'];
    foreach (array_slice($lines, 0, 500) as $line) {
        $rowN++;
        $line = trim((string)$line);
        if ($line === '' || $line[0] === '#') continue;
        $c = str_getcsv($line);
        if (strpos((string)($c[0] ?? ''), '#') === 0) continue;   /* quoted comment row */
        $pid = strtoupper(trim((string)($c[$ix('part_id')] ?? '')));
        $cond = strtoupper(trim((string)($c[$ix('cond')] ?? '')));
        $price = (float)($c[$ix('price')] ?? 0);
        $stock = $c[$ix('stock')] ?? '';
        $eta = (int)($c[$ix('eta')] ?? 3);
        $preorder = (int)(bool)(int)($c[$ix('preorder')] ?? 0);
        $low_th = (int)($c[$ix('low_th')] ?? 5);
        if ($pid === '' || $cond === '') { $errors[] = "row $rowN: part_id and cond required"; continue; }
        if (!in_array($cond, $allowedConds, true)) { $errors[] = "row $rowN: cond must be OES/OEA/OEM/N"; continue; }
        if ($price <= 0) { $errors[] = "row $rowN: invalid price '$price'"; continue; }
        if ($stock === '' || (int)$stock < 0) { $errors[] = "row $rowN: invalid stock"; continue; }
        if ($eta < 0 || $eta > 30) $eta = 3;
        $stP = $pdo->prepare('SELECT id, conds, is_active FROM parts WHERE id = ?');
        $stP->execute([$pid]);
        $p = $stP->fetch();
        if (!$p) { $errors[] = "row $rowN: unknown part_id $pid"; continue; }
        if (!(int)$p['is_active']) { $errors[] = "row $rowN: part $pid is inactive"; continue; }
        $allowed = json_decode((string)$p['conds'], true);
        if (is_array($allowed) && $allowed && !in_array($cond, $allowed, true)) { $errors[] = "row $rowN: $pid not offered in $cond"; continue; }
        $stE = $pdo->prepare('SELECT id FROM offers WHERE part_id = ? AND seller_id = ? AND cond = ?');
        $stE->execute([$pid, $sid, $cond]);
        $ex = $stE->fetch();
        if ($ex) {
            $pdo->prepare('UPDATE offers SET price = ?, stock = ?, eta = ?, preorder = ?, low_th = ? WHERE id = ?')
                ->execute([$price, (int)$stock, $eta, $preorder, max(0, min(50, $low_th)), (int)$ex['id']]);
            $updated++;
        } else {
            $pdo->prepare('INSERT INTO offers (part_id, seller_id, cond, price, stock, eta, preorder, low_th) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([$pid, $sid, $cond, $price, (int)$stock, $eta, $preorder, max(0, min(50, $low_th))]);
            $created++;
        }
    }
    dealer_log('dealer_bulk_upload', 'offers', "$created+$updated", count($errors) . ' errors');
    ok_out(['created' => $created, 'updated' => $updated, 'errors' => array_slice($errors, 0, 25), 'error_count' => count($errors)]);
}

/* ---------- POST /api/dealer/bulk_update  {updates:[{id, price?, stock?, low_th?}]} ---------- */
function api_dealer_bulk_update(): void {
    require_method('POST');
    $d = require_dealer();
    $in = json_in();
    $updates = $in['updates'] ?? [];
    if (!is_array($updates) || !$updates) fail('bad_request');
    if (count($updates) > 300) fail('too_many', 422);
    $pdo = db();
    $stO = $pdo->prepare('SELECT id FROM offers WHERE id = ? AND seller_id = ?');
    $up = $pdo->prepare('UPDATE offers SET price = ?, stock = ?, low_th = ? WHERE id = ?');
    $done = 0;
    foreach ($updates as $u) {
        $id = (int)($u['id'] ?? 0);
        $stO->execute([$id, $d['id']]);
        if (!$stO->fetch()) continue;
        $price = isset($u['price']) ? (float)$u['price'] : null;
        $stock = isset($u['stock']) ? (int)$u['stock'] : null;
        $low_th = isset($u['low_th']) ? max(0, min(50, (int)$u['low_th'])) : null;
        if ($price !== null && $price <= 0) continue;
        if ($stock !== null && $stock < 0) continue;
        $stC = $pdo->prepare('SELECT price, stock, low_th FROM offers WHERE id = ?');
        $stC->execute([$id]);
        $cur = $stC->fetch();
        $up->execute([$price ?? $cur['price'], $stock ?? $cur['stock'], $low_th ?? $cur['low_th'], $id]);
        $done++;
    }
    dealer_log('dealer_bulk_update', 'offers', (string)$done, 'inline edit');
    ok_out(['updated' => $done]);
}

/* ---------- GET/PUT /api/dealer/business — GST / bank / pickup ---------- */
function api_dealer_business(): void {
    $d = require_dealer();
    $pdo = db();
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        ok_out(['business' => [
            'gstin' => $d['gstin'] ?? null, 'pan' => $d['pan'] ?? null,
            'phone' => $d['phone'] ?? null, 'addr' => $d['addr'] ?? null,
            'bank_name' => $d['bank_name'] ?? null, 'bank_acct' => $d['bank_acct'] ?? null,
            'bank_ifsc' => $d['bank_ifsc'] ?? null, 'upi_id' => $d['upi_id'] ?? null,
            'shop_tag' => $d['shop_tag'] ?? null,
            'kyc_status' => (string)($d['kyc_status'] ?? 'pending'), 'kyc_note' => $d['kyc_note'] ?? null,
        ]]);
        return;
    }
    require_method('PUT', 'POST');
    $in = json_in();
    $gstin = strtoupper(trim((string)($in['gstin'] ?? '')));
    $pan = strtoupper(trim((string)($in['pan'] ?? '')));
    if ($gstin !== '' && !preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][0-9A-Z]{3}$/', $gstin)) fail('invalid_gstin', 422);
    if ($pan !== '' && !preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/', $pan)) fail('invalid_pan', 422);
    $ifsc = strtoupper(trim((string)($in['bank_ifsc'] ?? '')));
    if ($ifsc !== '' && !preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/', $ifsc)) fail('invalid_ifsc', 422);
    $fields = ['gstin' => $gstin, 'pan' => $pan, 'phone' => trim((string)($in['phone'] ?? '')),
               'addr' => trim((string)($in['addr'] ?? '')), 'bank_name' => trim((string)($in['bank_name'] ?? '')),
               'bank_acct' => trim((string)($in['bank_acct'] ?? '')), 'bank_ifsc' => $ifsc,
               'upi_id' => trim((string)($in['upi_id'] ?? '')), 'shop_tag' => trim((string)($in['shop_tag'] ?? ''))];
    foreach (['phone' => 20, 'addr' => 255, 'bank_name' => 120, 'bank_acct' => 34, 'upi_id' => 80, 'shop_tag' => 160] as $k => $max)
        if (mb_strlen((string)$fields[$k]) > $max) fail('too_long', 422);
    /* v5: changing GST/PAN/bank details after verification re-opens KYC */
    $kycReset = false;
    if ((string)($d['kyc_status'] ?? '') === 'verified') {
        foreach (['gstin', 'pan', 'bank_name', 'bank_acct', 'bank_ifsc', 'upi_id'] as $k)
            if (($fields[$k] ?: null) !== ($d[$k] ?? null)) { $kycReset = true; break; }
        if ($kycReset) {
            $pdo->prepare("UPDATE sellers SET kyc_status = 'pending', kyc_note = ? WHERE id = ?")
                ->execute(['Business details changed on ' . now_utc() . ' — re-verification required', $d['id']]);
        }
    }
    $pdo->prepare('UPDATE sellers SET gstin = ?, pan = ?, phone = ?, addr = ?, bank_name = ?, bank_acct = ?, bank_ifsc = ?, upi_id = ?, shop_tag = ? WHERE id = ?')
        ->execute([$fields['gstin'] ?: null, $fields['pan'] ?: null, $fields['phone'] ?: null, $fields['addr'] ?: null,
                   $fields['bank_name'] ?: null, $fields['bank_acct'] ?: null, $fields['bank_ifsc'] ?: null,
                   $fields['upi_id'] ?: null, $fields['shop_tag'] ?: null, $d['id']]);
    dealer_log('dealer_business_update', 'seller', $d['id'], 'GST/bank profile' . ($kycReset ? ' (KYC re-opened)' : ''));
    $st = $pdo->prepare('SELECT * FROM sellers WHERE id = ?'); $st->execute([$d['id']]);
    ok_out(['dealer' => dealer_public($st->fetch()), 'kyc_reopened' => $kycReset]);
}

/* ---------- POST /api/dealer/vacation  {on: bool} ---------- */
function api_dealer_vacation(): void {
    require_method('POST');
    $d = require_dealer();
    $in = json_in();
    $on = !empty($in['on']) ? 1 : 0;
    db()->prepare('UPDATE sellers SET vacation = ? WHERE id = ?')->execute([$on, $d['id']]);
    dealer_log($on ? 'dealer_vacation_on' : 'dealer_vacation_off', 'seller', $d['id'], '');
    ok_out(['vacation' => (bool)$on]);
}

/* ---------- GET /api/dealer/promos ---------- */
function api_dealer_promos(): void {
    require_method('GET');
    $d = require_dealer();
    $st = db()->prepare('SELECT * FROM seller_promos WHERE seller_id = ? ORDER BY id DESC');
    $st->execute([$d['id']]);
    $rows = array_map(fn($r) => ['id' => (int)$r['id'], 'code' => $r['code'], 'kind' => $r['kind'],
        'value' => (float)$r['value'], 'min_order' => (float)$r['min_order'],
        'max_discount' => $r['max_discount'] !== null ? (float)$r['max_discount'] : null,
        'used_count' => (int)$r['used_count'], 'max_uses' => $r['max_uses'] !== null ? (int)$r['max_uses'] : null,
        'active' => (int)$r['active'] ? true : false, 'starts_on' => $r['starts_on'], 'ends_on' => $r['ends_on']],
        $st->fetchAll());
    ok_out(['promos' => $rows]);
}

/* ---------- POST /api/dealer/promos  {id?, code, kind, value, min_order?, max_discount?, max_uses?, active?, starts_on?, ends_on?} ---------- */
function api_dealer_promo_save(): void {
    require_method('POST');
    $d = require_dealer();
    $in = json_in();
    $pdo = db();
    $code = strtoupper(preg_replace('/[^A-Z0-9]/i', '', (string)($in['code'] ?? '')));
    $kind = ($in['kind'] ?? 'pct') === 'flat' ? 'flat' : 'pct';
    $value = (float)($in['value'] ?? 0);
    if (strlen($code) < 4 || strlen($code) > 20) fail('bad_code', 422);
    if ($value <= 0) fail('bad_value', 422);
    if ($kind === 'pct' && $value > 60) fail('bad_value', 422);
    $min_order = max(0.0, (float)($in['min_order'] ?? 0));
    $max_discount = isset($in['max_discount']) && (float)$in['max_discount'] > 0 ? (float)$in['max_discount'] : null;
    $max_uses = isset($in['max_uses']) && (int)$in['max_uses'] > 0 ? (int)$in['max_uses'] : null;
    $active = empty($in['active']) ? 0 : 1;
    $starts = trim((string)($in['starts_on'] ?? '')) ?: null;
    $ends = trim((string)($in['ends_on'] ?? '')) ?: null;
    foreach ([$starts, $ends] as $dt) if ($dt !== null && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dt)) fail('bad_date', 422);

    if (!empty($in['id'])) {
        $st = $pdo->prepare('SELECT id FROM seller_promos WHERE id = ? AND seller_id = ?');
        $st->execute([(int)$in['id'], $d['id']]);
        if (!$st->fetch()) fail('not_found', 404);
        $pdo->prepare('UPDATE seller_promos SET code = ?, kind = ?, value = ?, min_order = ?, max_discount = ?, max_uses = ?, active = ?, starts_on = ?, ends_on = ? WHERE id = ?')
            ->execute([$code, $kind, $value, $min_order, $max_discount, $max_uses, $active, $starts, $ends, (int)$in['id']]);
        dealer_log('dealer_promo_update', 'promo', $code, '');
        ok_out(['updated' => true]);
    }
    $dup = $pdo->prepare('SELECT id FROM seller_promos WHERE seller_id = ? AND code = ?');
    $dup->execute([$d['id'], $code]);
    if ($dup->fetch()) fail('code_exists', 409);
    $pdo->prepare('INSERT INTO seller_promos (seller_id, code, kind, value, min_order, max_discount, max_uses, active, starts_on, ends_on, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([$d['id'], $code, $kind, $value, $min_order, $max_discount, $max_uses, $active, $starts, $ends, now_utc()]);
    dealer_log('dealer_promo_create', 'promo', $code, "$kind $value");
    ok_out(['created' => true]);
}

/* ---------- DELETE /api/dealer/promos/{id} ---------- */
function api_dealer_promo_delete(string $id): void {
    require_method('DELETE');
    $d = require_dealer();
    $st = db()->prepare('SELECT id, code FROM seller_promos WHERE id = ? AND seller_id = ?');
    $st->execute([(int)$id, $d['id']]);
    $p = $st->fetch();
    if (!$p) fail('not_found', 404);
    db()->prepare('DELETE FROM seller_promos WHERE id = ?')->execute([(int)$id]);
    dealer_log('dealer_promo_delete', 'promo', (string)$p['code'], '');
    ok_out(['deleted' => true]);
}

/* ---------- GET /api/dealer/tcs?month=YYYY-MM — TCS u/s 52 statement ---------- */
function api_dealer_tcs(): void {
    require_method('GET');
    $d = require_dealer();
    $sid = $d['id'];
    $month = qp('month', gmdate('Y-m'));
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) fail('bad_month', 422);
    $pdo = db();
    $from = $month . '-01 00:00:00';
    $to = gmdate('Y-m-t 23:59:59', strtotime($month . '-01 UTC'));

    /* my delivered order lines in month (taxable value approximated by net after commission) */
    $st = $pdo->prepare("SELECT o.order_no, o.addr, o.created_at,
                            COALESCE(SUM(oi.price*oi.qty),0) gross
                         FROM order_items oi JOIN orders o ON o.id = oi.order_id
                         WHERE oi.seller_id = ? AND o.order_status <> 'cancelled'
                           AND o.created_at >= ? AND o.created_at <= ?
                         GROUP BY o.id ORDER BY o.id");
    $st->execute([$sid, $from, $to]);
    $comm = dealer_payout_pct('commission_pct');
    $rows = []; $totGross = 0.0; $totNet = 0.0; $totTcs = 0.0;
    $myState = 'Maharashtra';   /* seller HQ state; intra-state when customer also MH */
    foreach ($st->fetchAll() as $r) {
        $gross = (float)$r['gross'];
        if ($gross <= 0) continue;
        $net = round($gross * (100 - $comm) / 100, 2);
        $addr = (string)$r['addr'];
        $inter = true;
        foreach (['maharashtra' => false, 'goa' => true, 'gujarat' => true, 'karnataka' => true, 'delhi' => true,
                  'tamil nadu' => true, 'telangana' => true, 'up' => true, 'uttar pradesh' => true, 'rajasthan' => true] as $stName => $isInter) {
            if (stripos($addr, $stName) !== false) { $inter = $isInter; break; }
        }
        $tcs = round($net * ($inter ? 0.01 : 0.01) / 2 * 2, 2);  /* 1% IGST inter; 0.5+0.5 CGST/SGST intra */
        $totGross += $gross; $totNet += $net; $totTcs += $tcs;
        $rows[] = ['order_no' => $r['order_no'], 'date' => $r['created_at'], 'gross' => round($gross, 2),
                   'net' => $net, 'tcs' => $tcs, 'supply' => $inter ? 'inter' : 'intra'];
    }
    ok_out(['month' => $month, 'commission_pct' => $comm, 'gstin' => $d['gstin'] ?? null,
            'rows' => $rows, 'summary' => ['gross' => round($totGross, 2), 'net' => round($totNet, 2), 'tcs' => round($totTcs, 2), 'orders' => count($rows)]]);
}

/* ---------- GET /api/dealer/invoice?id=<oid> — GST tax invoice payload ---------- */
function api_dealer_invoice(): void {
    require_method('GET');
    $d = require_dealer();
    $sid = $d['id'];
    $pdo = db();
    $st = $pdo->prepare('SELECT * FROM orders WHERE id = ? OR order_no = ?');
    $st->execute([(int)qp('id', '0'), qp('id')]);
    $o = $st->fetch();
    if (!$o) fail('not_found', 404);
    $myQ = $pdo->prepare('SELECT oi.*, p.hsn, p.img FROM order_items oi LEFT JOIN parts p ON p.id = oi.part_id WHERE oi.order_id = ? AND oi.seller_id = ?');
    $myQ->execute([$o['id'], $sid]);
    $mine = $myQ->fetchAll();
    if (!$mine) fail('not_your_order', 403);
    $gross = 0.0;
    $items = [];
    foreach ($mine as $m) {
        $gross += (float)$m['price'] * (int)$m['qty'];
        $items[] = ['part_id' => $m['part_id'], 'name' => $m['part_name'], 'cond' => $m['cond'],
                    'hsn' => $m['hsn'] ?? '8708', 'price' => (float)$m['price'], 'qty' => (int)$m['qty'],
                    'amount' => round((float)$m['price'] * (int)$m['qty'], 2)];
    }
    $comm = dealer_payout_pct('commission_pct');
    $commission = round($gross * $comm / 100, 2);
    ok_out(['invoice' => [
        'order_no' => $o['order_no'], 'date' => $o['created_at'],
        'pay' => $o['payment_method'], 'pay_status' => $o['payment_status'], 'status' => $o['order_status'],
        'customer' => ['name' => $o['customer_name'], 'phone' => $o['phone'], 'addr' => $o['addr']],
        'seller' => ['name' => $d['name'], 'gstin' => $d['gstin'] ?? null, 'addr' => $d['addr'] ?? ($d['city'] ?? ''),
                     'city' => $d['city'], 'phone' => $d['phone'] ?? null],
        'items' => $items, 'gross' => round($gross, 2), 'commission_pct' => $comm, 'commission' => $commission,
        'net' => round($gross - $commission, 2),
    ]]);
}

/* =====================================================================
   v6 — catalogue submissions: dealers propose NEW parts for review
   ===================================================================== */

/* ---------- POST /api/dealer/part_submit  {name, brand, cat, oem, cond, price, stock, eta, wty, fits?[], descr?, img?}
   New part proposals wait for catalogue-team approval before going live. */
function api_dealer_part_submit(): void {
    require_method('POST');
    $d = require_dealer();
    $in = json_in();
    $name = trim((string)($in['name'] ?? ''));
    $brand = trim((string)($in['brand'] ?? ''));
    $cat = trim((string)($in['cat'] ?? ''));
    $oem = strtoupper(trim((string)($in['oem'] ?? '')));
    $cond = strtoupper(trim((string)($in['cond'] ?? 'OES')));
    $price = (float)($in['price'] ?? 0);
    $stock = (int)($in['stock'] ?? -1);
    $eta = (int)($in['eta'] ?? 3);
    $wty = trim((string)($in['wty'] ?? ''));
    $descr = trim((string)($in['descr'] ?? ''));
    $img = trim((string)($in['img'] ?? ''));
    $fits = $in['fits'] ?? [];
    if (mb_strlen($name) < 3) fail('invalid_name', 422);
    if ($price <= 0) fail('invalid_price', 422);
    if ($stock < 0) fail('invalid_stock', 422);
    if ($eta < 0 || $eta > 30) fail('invalid_eta', 422);
    if (!in_array($cond, ['OEM', 'OES', 'REFA', 'REFB', 'SAL', 'RPR'], true)) fail('bad_cond', 422);
    if (!is_array($fits)) $fits = [];
    if (count($fits) > 30) fail('too_many_fits', 422);
    if ($oem !== '' && mb_strlen($oem) > 24) fail('too_long', 422);

    /* duplicate pending proposal for the same OEM + name from this dealer? */
    $pdo = db();
    $dup = $pdo->prepare("SELECT id FROM catalogue_submissions WHERE seller_id = ? AND status = 'pending' AND part_id IS NULL AND payload LIKE ? LIMIT 1");
    $dup->execute([$d['id'], '%' . $oem . '%']);
    if ($oem !== '' && $dup->fetch()) fail('submission_exists', 409);

    $payload = json_encode(['name' => $name, 'brand' => $brand, 'cat' => $cat, 'oem' => $oem, 'cond' => $cond,
                            'price' => round($price, 2), 'stock' => $stock, 'eta' => $eta, 'wty' => $wty,
                            'descr' => mb_substr($descr, 0, 800), 'img' => $img, 'fits' => $fits,
                            'mrp' => (float)($in['mrp'] ?? 0) ?: round($price, 2)], JSON_UNESCAPED_UNICODE);
    $pdo->prepare("INSERT INTO catalogue_submissions (seller_id, part_id, kind, payload, status, created_at) VALUES (?,NULL,'new',?,'pending',?)")
        ->execute([$d['id'], $payload, now_utc()]);
    $sid = (int)$pdo->lastInsertId();
    dealer_log('dealer_part_submit', 'submission', (string)$sid, $name . " ($cond ₹$price)");
    ok_out(['id' => $sid, 'status' => 'pending']);
}

/* ---------- GET /api/dealer/submissions?status= — my proposals with review outcome ---------- */
function api_dealer_submissions(): void {
    require_method('GET');
    $d = require_dealer();
    $pdo = db();
    $w = ['seller_id = ?']; $args = [$d['id']];
    if (($s = qp('status')) !== '') { $w[] = 'status = ?'; $args[] = $s; }
    $st = $pdo->prepare('SELECT * FROM catalogue_submissions WHERE ' . implode(' AND ', $w) . ' ORDER BY id DESC LIMIT 100');
    $st->execute($args);
    $rows = [];
    foreach ($st->fetchAll() as $r) {
        $p = json_decode((string)$r['payload'], true) ?: [];
        $rows[] = ['id' => (int)$r['id'], 'part_id' => $r['part_id'], 'kind' => $r['kind'],
                   'name' => $p['name'] ?? '', 'brand' => $p['brand'] ?? '', 'oem' => $p['oem'] ?? '',
                   'cat' => $p['cat'] ?? '', 'cond' => $p['cond'] ?? '', 'price' => (float)($p['price'] ?? 0),
                   'stock' => (int)($p['stock'] ?? 0), 'fits' => count((array)($p['fits'] ?? [])),
                   'status' => $r['status'], 'reason' => $r['reason'], 'reviewer' => $r['reviewer'],
                   'created_at' => $r['created_at'], 'decided_at' => $r['decided_at']];
    }
    $pending = (int)qval($pdo, "SELECT COUNT(*) FROM catalogue_submissions WHERE seller_id = ? AND status = 'pending'", [$d['id']]);
    ok_out(['submissions' => $rows, 'pending' => $pending]);
}
