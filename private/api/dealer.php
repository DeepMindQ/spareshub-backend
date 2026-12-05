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
    return $d;
}
function dealer_public(array $s): array {
    return ['id' => $s['id'], 'name' => $s['name'], 'type' => $s['type'], 'city' => $s['city'],
            'rating' => (float)$s['rating'], 'orders_count' => $s['orders_count'], 'ret' => $s['ret'] !== null ? (float)$s['ret'] : null,
            'verified' => (int)$s['verified'] ? true : false, 'since' => $s['since_year'], 'resp' => $s['resp'],
            'plan' => $s['plan'], 'spec' => $s['spec'], 'email' => $s['email'] ?? null];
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
    $st = $pdo->prepare("SELECT f.id, f.part_id, f.cond, f.price, f.stock, f.eta, f.wty, f.preorder,
                                p.name, p.oem, p.cat, p.img, p.mrp, p.is_active,
                                (SELECT MIN(f2.price) FROM offers f2 WHERE f2.part_id = f.part_id AND f2.cond = f.cond) lowest_price,
                                (SELECT COUNT(*) FROM offers f3 WHERE f3.part_id = f.part_id AND f3.cond = f.cond) offer_count
                         FROM offers f JOIN parts p ON p.id = f.part_id
                         WHERE f.seller_id = ? ORDER BY p.name, f.cond");
    $st->execute([$sid]);
    $offers = array_map(function ($r) {
        return ['id' => (int)$r['id'], 'part_id' => $r['part_id'], 'name' => $r['name'], 'oem' => $r['oem'],
                'cat' => $r['cat'], 'img' => $r['img'], 'mrp' => (float)$r['mrp'],
                'cond' => $r['cond'], 'price' => (float)$r['price'], 'stock' => (int)$r['stock'],
                'eta' => (int)$r['eta'], 'wty' => $r['wty'], 'preorder' => (int)$r['preorder'] ? true : false,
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
        $pdo->prepare('UPDATE offers SET price = ?, stock = ?, eta = ?, preorder = ?, wty = COALESCE(?, wty) WHERE id = ?')
            ->execute([$price, $stock, $eta, $preorder, $wty, (int)$ex['id']]);
        dealer_log('dealer_offer_update', 'part', $pid, "$cond → ₹$price, stock $stock");
        ok_out(['offer_id' => (int)$ex['id'], 'updated' => true]);
    } else {
        $pdo->prepare('INSERT INTO offers (part_id, seller_id, cond, price, stock, eta, wty, preorder) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([$pid, $sid, $cond, $price, $stock, $eta, $wty, $preorder]);
        $newId = (int)$pdo->lastInsertId();   // capture BEFORE dealer_log() inserts admin_log rows
        dealer_log('dealer_offer_create', 'part', $pid, "$cond @ ₹$price");
        ok_out(['offer_id' => $newId, 'created' => true]);
    }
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
    $out = [];
    foreach ($st->fetchAll() as $o) {
        $itQ->execute([$o['id']]);   $all = $itQ->fetchAll();
        $myQ->execute([$o['id'], $sid]); $mine = $myQ->fetchAll();
        $gross = 0.0; foreach ($mine as $m) $gross += (float)$m['price'] * (int)$m['qty'];
        $sellers = array_unique(array_column($all, 'seller_id'));
        $evQ->execute([$o['id']]);
        $events = $evQ->fetchAll();
        $accepted = false;
        foreach ($events as $e) if ($e['status'] === 'seller_accepted' && $e['note'] === $sid) $accepted = true;
        $deliveredAt = null;
        foreach ($events as $e) if ($e['status'] === 'delivered') $deliveredAt = $e['created_at'];
        $out[] = [
            'oid' => (int)$o['id'], 'order_no' => $o['order_no'], 'created_at' => $o['created_at'],
            'customer' => $o['customer_name'], 'pay' => $o['payment_method'], 'pay_status' => $o['payment_status'],
            'status' => $o['order_status'], 'courier' => $o['courier'] ?? '', 'tracking_no' => $o['tracking_no'] ?? '',
            'my_gross' => round($gross, 2),
            'my_items' => array_map(fn($m) => ['part_id' => $m['part_id'], 'name' => $m['part_name'], 'cond' => $m['cond'],
                                               'price' => (float)$m['price'], 'qty' => (int)$m['qty']], $mine),
            'multi_seller' => count($sellers) > 1,
            'accepted' => $accepted,
            'needs_accept' => $o['order_status'] === 'placed' && !$accepted,
            'can_ship' => in_array($o['order_status'], ['placed', 'confirmed', 'packed'], true) && count($sellers) === 1,
            'delivered_at' => $deliveredAt,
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
        if (in_array($o['order_status'], ['delivered', 'shipped'], true) && !empty($o['tracking_no'])) fail('already_shipped', 409);
        $courier = trim((string)($in['courier'] ?? ''));
        $tracking = trim((string)($in['tracking'] ?? ''));
        if ($courier === '' || $tracking === '') fail('courier_required', 422);
        if (mb_strlen($courier) > 60 || mb_strlen($tracking) > 60) fail('too_long', 422);
        $pdo->prepare('UPDATE orders SET courier = ?, tracking_no = ?, updated_at = ? WHERE id = ?')
            ->execute([$courier, $tracking, now_utc(), $o['id']]);
        if ($single && in_array($o['order_status'], ['placed', 'confirmed', 'packed'], true)) {
            $pdo->prepare("UPDATE orders SET order_status = 'shipped', updated_at = ? WHERE id = ?")->execute([now_utc(), $o['id']]);
            $pdo->prepare("INSERT INTO order_events (order_id, status, note, created_at) VALUES (?,?,?,?)")
                ->execute([$o['id'], 'shipped', "by seller $sid — $courier $tracking", now_utc()]);
            $newStatus = 'shipped';
        } else {
            $pdo->prepare("INSERT INTO order_events (order_id, status, note, created_at) VALUES (?,?,?,?)")
                ->execute([$o['id'], 'dispatched', "seller $sid — $courier $tracking (multi-seller order)", now_utc()]);
            $newStatus = $o['order_status'];
        }
        dealer_log('dealer_ship', 'order', (string)$o['order_no'], "$courier $tracking");
        ok_out(['shipped' => true, 'courier' => $courier, 'tracking_no' => $tracking, 'order_status' => $newStatus]);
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
