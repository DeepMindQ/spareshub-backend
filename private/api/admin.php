<?php
/* Admin endpoints v2 (role = admin).
   Adds: pagination + rich filters, series/analytics, offers list/delete,
   seller save, customer detail/block, settings, activity log, CSV export. */
declare(strict_types=1);

/* ---------- shared helpers ---------- */
function page_params(int $maxPer = 100): array {
    $page = max(1, (int)qp('page', '1'));
    $per  = (int)qp('per_page', '25');
    if ($per < 1) $per = 25;
    if ($per > $maxPer) $per = $maxPer;
    return [$page, $per, ($page - 1) * $per];
}
function days_back(int $n): string { return gmdate('Y-m-d H:i:s', time() - $n * 86400); }

/* ---------- GET /api/admin/stats ---------- */
function api_admin_stats(): void {
    require_method('GET');
    require_admin();
    $pdo = db();
    $stats = [];
    $stats['orders_total'] = (int)$pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn();
    $stats['orders_pending'] = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE order_status IN ('placed','confirmed','packed')")->fetchColumn();
    $stats['orders_shipped'] = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE order_status = 'shipped'")->fetchColumn();
    $stats['orders_delivered'] = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE order_status = 'delivered'")->fetchColumn();
    $stats['orders_cancelled'] = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE order_status = 'cancelled'")->fetchColumn();
    $stats['revenue_paid'] = (float)$pdo->query("SELECT COALESCE(SUM(total),0) FROM orders WHERE payment_status = 'paid'")->fetchColumn();
    $stats['revenue_cod'] = (float)$pdo->query("SELECT COALESCE(SUM(total),0) FROM orders WHERE payment_method = 'cod' AND order_status <> 'cancelled'")->fetchColumn();
    $stats['customers'] = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'customer'")->fetchColumn();
    $stats['parts_active'] = (int)$pdo->query('SELECT COUNT(*) FROM parts WHERE is_active = 1')->fetchColumn();
    $stats['parts_out_of_stock'] = (int)$pdo->query('SELECT COUNT(DISTINCT part_id) FROM offers WHERE stock = 0')->fetchColumn();
    $stats['low_stock'] = $pdo->query('SELECT f.part_id, p.name, f.seller_id, s.name AS seller_name, f.cond, f.stock
                                       FROM offers f JOIN parts p ON p.id = f.part_id
                                       LEFT JOIN sellers s ON s.id = f.seller_id
                                       WHERE f.stock <= 5 ORDER BY f.stock ASC LIMIT 12')->fetchAll();
    $stats['recent_orders'] = [];
    foreach ($pdo->query('SELECT order_no, customer_name, total, order_status, payment_status, payment_method, created_at FROM orders ORDER BY id DESC LIMIT 10') as $o)
        $stats['recent_orders'][] = $o;
    $stats['top_parts'] = $pdo->query('SELECT part_id, part_name, SUM(qty) AS sold, SUM(price * qty) AS revenue
                                       FROM order_items GROUP BY part_id ORDER BY sold DESC LIMIT 8')->fetchAll();

    /* v2: today, 7-day deltas, to-do panel */
    $today = gmdate('Y-m-d');
    $stats['revenue_today'] = (float)qval($pdo, "SELECT COALESCE(SUM(total),0) FROM orders WHERE DATE(created_at) = ? AND order_status <> 'cancelled'", [$today]);
    $stats['orders_today'] = (int)qval($pdo, 'SELECT COUNT(*) FROM orders WHERE DATE(created_at) = ?', [$today]);
    $rev7     = (float)qval($pdo, "SELECT COALESCE(SUM(total),0) FROM orders WHERE created_at >= ? AND order_status <> 'cancelled'", [days_back(7)]);
    $rev7prev = (float)qval($pdo, "SELECT COALESCE(SUM(total),0) FROM orders WHERE created_at >= ? AND created_at < ? AND order_status <> 'cancelled'", [days_back(14), days_back(7)]);
    $ord7     = (int)qval($pdo, 'SELECT COUNT(*) FROM orders WHERE created_at >= ?', [days_back(7)]);
    $ord7prev = (int)qval($pdo, 'SELECT COUNT(*) FROM orders WHERE created_at >= ? AND created_at < ?', [days_back(14), days_back(7)]);
    $stats['rev7'] = $rev7; $stats['rev7_prev'] = $rev7prev;
    $stats['rev7_delta'] = $rev7prev > 0 ? round(($rev7 - $rev7prev) / $rev7prev * 100, 1) : ($rev7 > 0 ? 100.0 : 0.0);
    $stats['orders7'] = $ord7; $stats['orders7_prev'] = $ord7prev;
    $stats['orders7_delta'] = $ord7prev > 0 ? round(($ord7 - $ord7prev) / $ord7prev * 100, 1) : ($ord7 > 0 ? 100.0 : 0.0);
    $stats['new_customers7'] = (int)qval($pdo, "SELECT COUNT(*) FROM users WHERE role = 'customer' AND created_at >= ?", [days_back(7)]);
    $stats['todo'] = [
        'placed'        => (int)qval($pdo, "SELECT COUNT(*) FROM orders WHERE order_status = 'placed'", []),
        'cod_pending'   => (int)qval($pdo, "SELECT COUNT(*) FROM orders WHERE payment_method = 'cod' AND payment_status = 'pending' AND order_status <> 'cancelled'", []),
        'out_of_stock'  => $stats['parts_out_of_stock'],
        'low_stock'     => (int)qval($pdo, 'SELECT COUNT(*) FROM offers WHERE stock > 0 AND stock <= 5', []),
        'coupons_expiring' => (int)qval($pdo, "SELECT COUNT(*) FROM coupons WHERE is_active = 1 AND valid_to IS NOT NULL AND valid_to <> '' AND DATE(valid_to) <= DATE(?)", [gmdate('Y-m-d', time() + 7 * 86400)]),
    ];
    ok_out(['stats' => $stats]);
}

function qval(PDO $pdo, string $sql, array $args) {
    $st = $pdo->prepare($sql); $st->execute($args);
    return $st->fetchColumn();
}

/* ---------- GET /api/admin/series?days=30 — chart data ---------- */
function api_admin_series(): void {
    require_method('GET');
    require_admin();
    $pdo = db();
    $days = min(90, max(7, (int)qp('days', '30')));
    $since = days_back($days);
    $st = $pdo->prepare("SELECT DATE(created_at) d,
                                COALESCE(SUM(CASE WHEN order_status <> 'cancelled' THEN total ELSE 0 END),0) revenue,
                                COUNT(*) orders
                         FROM orders WHERE created_at >= ? GROUP BY DATE(created_at)");
    $st->execute([$since]);
    $byDay = [];
    foreach ($st->fetchAll() as $r) $byDay[$r['d']] = ['revenue' => (float)$r['revenue'], 'orders' => (int)$r['orders']];
    $series = [];
    for ($i = $days - 1; $i >= 0; $i--) {
        $d = gmdate('Y-m-d', time() - $i * 86400);
        $series[] = ['d' => $d, 'revenue' => $byDay[$d]['revenue'] ?? 0.0, 'orders' => $byDay[$d]['orders'] ?? 0];
    }
    $cm = $pdo->prepare("SELECT COALESCE(NULLIF(p.cat,''),'other') cat, SUM(oi.price*oi.qty) revenue, SUM(oi.qty) qty
                         FROM order_items oi
                         JOIN orders o ON o.id = oi.order_id AND o.order_status <> 'cancelled'
                         LEFT JOIN parts p ON p.id = oi.part_id
                         WHERE o.created_at >= ?
                         GROUP BY COALESCE(NULLIF(p.cat,''),'other')
                         ORDER BY revenue DESC LIMIT 8");
    $cm->execute([$since]);
    $cat_mix = array_map(fn($r) => ['cat' => $r['cat'], 'revenue' => (float)$r['revenue'], 'qty' => (int)$r['qty']], $cm->fetchAll());
    $tp = $pdo->prepare("SELECT oi.part_id, oi.part_name, SUM(oi.qty) sold, SUM(oi.price*oi.qty) revenue
                         FROM order_items oi JOIN orders o ON o.id = oi.order_id AND o.order_status <> 'cancelled'
                         WHERE o.created_at >= ? GROUP BY oi.part_id ORDER BY sold DESC LIMIT 8");
    $tp->execute([$since]);
    $top_parts = array_map(fn($r) => ['part_id' => $r['part_id'], 'part_name' => $r['part_name'], 'sold' => (int)$r['sold'], 'revenue' => (float)$r['revenue']], $tp->fetchAll());
    $rev = array_sum(array_column($series, 'revenue'));
    $ords = array_sum(array_column($series, 'orders'));
    ok_out(['days' => $days, 'series' => $series, 'cat_mix' => $cat_mix, 'top_parts' => $top_parts,
            'revenue_total' => round($rev, 2), 'orders_total' => $ords,
            'aov' => $ords > 0 ? round($rev / $ords, 2) : 0.0]);
}

/* ---------- GET /api/admin/orders?page=&per_page=&q=&status=&pay=&pay_status=&from=&to= ---------- */
function api_admin_orders(): void {
    require_method('GET');
    require_admin('dispatch', 'support', 'finance');
    [$page, $per, $off] = page_params();
    $pdo = db();
    $w = ['1=1']; $args = [];
    if (($s = qp('status')) !== '') { $w[] = 'order_status = ?'; $args[] = $s; }
    if (($p = qp('pay')) !== '') { $w[] = 'payment_method = ?'; $args[] = $p; }
    if (($ps = qp('pay_status')) !== '') { $w[] = 'payment_status = ?'; $args[] = $ps; }
    if (($q = qp('q')) !== '') { $w[] = '(order_no LIKE ? OR customer_name LIKE ? OR phone LIKE ? OR tracking_no LIKE ? OR EXISTS (SELECT 1 FROM order_shipments sh WHERE sh.order_id = orders.id AND sh.tracking_no LIKE ?))'; $like = "%$q%"; array_push($args, $like, $like, $like, $like, $like); }
    if (($f = qp('from')) !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $f)) { $w[] = 'created_at >= ?'; $args[] = $f . ' 00:00:00'; }
    if (($t = qp('to')) !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $t)) { $w[] = 'created_at <= ?'; $args[] = $t . ' 23:59:59'; }
    $where = 'WHERE ' . implode(' AND ', $w);
    $total = (int)qval($pdo, "SELECT COUNT(*) FROM orders $where", $args);
    $st = $pdo->prepare("SELECT * FROM orders $where ORDER BY id DESC LIMIT $per OFFSET $off");
    $st->execute($args);
    $out = [];
    foreach ($st->fetchAll() as $o) $out[] = order_to_api($o);
    ok_out(['orders' => $out, 'total' => $total, 'page' => $page, 'pages' => max(1, (int)ceil($total / $per)), 'per_page' => $per]);
}

/* ---------- PUT /api/admin/orders/{id}  {order_status?, payment_status?, note?, courier?, tracking_no?} ---------- */
function api_admin_order_update(string $id): void {
    require_method('PUT', 'POST');
    require_admin();
    $in = json_in();
    $pdo = db(); $now = now_utc();
    $pdo->beginTransaction();
    $key = ctype_digit($id) ? 'id' : 'order_no';
    $pdo->prepare("UPDATE orders SET id = id WHERE $key = ?")->execute([$id]);
    $st = $pdo->prepare("SELECT * FROM orders WHERE $key = ?");
    $st->execute([$id]);
    $o = $st->fetch();
    if (!$o) fail('not_found', 404);
    $newStatus = $in['order_status'] ?? null;
    $newPay = $in['payment_status'] ?? null;
    if ($newPay && $newPay !== $o['payment_status'] && !($o['payment_method'] === 'cod' && $o['payment_status'] === 'pending' && $newPay === 'paid')) fail('provider_confirmation_required', 409);
    if (isset($in['courier']) || isset($in['tracking_no']) || $newStatus === 'shipped') fail('use_seller_dispatch', 409);
    if ($newStatus && $newStatus !== $o['order_status']) {
        if (in_array($o['order_status'], ['cancelled','delivered'], true)) fail('order_closed', 409);
        if ($o['order_status'] === 'shipped' && $newStatus !== 'delivered') fail('already_shipped', 409);
        if ($newStatus === 'delivered' && $o['order_status'] !== 'shipped') fail('dispatch_required', 409);
        if ($newStatus === 'cancelled' && order_shipments((int)$o['id'])) fail('shipment_in_progress', 409);
        if ($newStatus !== 'cancelled' && $o['payment_status'] !== 'paid') fail('payment_required', 409);
    }
    if ($newStatus && !in_array($newStatus, ['placed', 'confirmed', 'packed', 'shipped', 'delivered', 'cancelled'], true)) fail('bad_status');
    if ($newPay && !in_array($newPay, ['pending', 'paid', 'failed', 'refunded'], true)) fail('bad_payment_status');
    if ($newStatus === 'cancelled' && $o['order_status'] !== 'cancelled') {
        /* restore stock */
        $items = $pdo->prepare('SELECT part_id, seller_id, cond, qty FROM order_items WHERE order_id = ?');
        $items->execute([$o['id']]);
        foreach ($items->fetchAll() as $it)
            $pdo->prepare('UPDATE offers SET stock = stock + ? WHERE part_id = ? AND seller_id = ? AND cond = ?')
                ->execute([$it['qty'], $it['part_id'], $it['seller_id'], $it['cond']]);
    }
    $sets = ['updated_at = ?']; $args = [$now];
    if ($newStatus) { $sets[] = 'order_status = ?'; $args[] = $newStatus; }
    if ($newPay) { $sets[] = 'payment_status = ?'; $args[] = $newPay; }
    $courier = isset($in['courier']) ? trim((string)$in['courier']) : null;
    $tracking = isset($in['tracking_no']) ? trim((string)$in['tracking_no']) : null;
    if ($courier !== null && $courier !== '') { $sets[] = 'courier = ?'; $args[] = substr($courier, 0, 60); }
    if ($tracking !== null && $tracking !== '') { $sets[] = 'tracking_no = ?'; $args[] = substr($tracking, 0, 60); }
    $args[] = $o['id'];
    $pdo->prepare('UPDATE orders SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($args);
    /* events: status change / payment / note / tracking */
    $note = trim((string)($in['note'] ?? ''));
    if ($newStatus)
        $pdo->prepare('INSERT INTO order_events (order_id, status, note, created_at) VALUES (?,?,?,?)')
            ->execute([$o['id'], $newStatus, $note !== '' ? $note : 'Status updated by admin', $now]);
    if ($newPay)
        $pdo->prepare('INSERT INTO order_events (order_id, status, note, created_at) VALUES (?,?,?,?)')
            ->execute([$o['id'], $o['order_status'], 'Payment marked ' . $newPay . ' by admin', $now]);
    if (($courier !== null && $courier !== '') || ($tracking !== null && $tracking !== ''))
        $pdo->prepare('INSERT INTO order_events (order_id, status, note, created_at) VALUES (?,?,?,?)')
            ->execute([$o['id'], 'shipped', 'Tracking: ' . trim($courier . ' ' . $tracking), $now]);
    elseif ($note !== '' && !$newStatus)
        $pdo->prepare('INSERT INTO order_events (order_id, status, note, created_at) VALUES (?,?,?,?)')
            ->execute([$o['id'], $o['order_status'], $note, $now]);
    admin_log('order_update', 'order', (string)$o['order_no'],
        implode(' ', array_filter([$newStatus ? 'status=' . $newStatus : '', $newPay ? 'pay=' . $newPay : '',
                                   $courier ?: '', $tracking ?: '', $note])));
    $st = $pdo->prepare('SELECT * FROM orders WHERE id = ?'); $st->execute([$o['id']]);
    $updated = $st->fetch();
    $pdo->commit();
    ok_out(['order' => order_to_api($updated)]);
}

/* ---------- GET /api/admin/products?page=&per_page=&q=&cat=&active= ---------- */
function api_admin_products(): void {
    require_method('GET');
    require_admin('catalogue');
    [$page, $per, $off] = page_params(200);
    $pdo = db();
    $w = ['1=1']; $args = [];
    if (($q = qp('q')) !== '') { $w[] = '(p.id LIKE ? OR p.name LIKE ? OR p.brand LIKE ? OR p.oem LIKE ?)'; $like = "%$q%"; array_push($args, $like, $like, $like, $like); }
    if (qp('cat') !== '') { $w[] = 'p.cat = ?'; $args[] = qp('cat'); }
    if (($a = qp('active')) !== '' && in_array($a, ['0', '1'], true)) { $w[] = 'p.is_active = ?'; $args[] = (int)$a; }
    $where = 'WHERE ' . implode(' AND ', $w);
    $total = (int)qval($pdo, "SELECT COUNT(*) FROM parts p $where", $args);
    $st = $pdo->prepare("SELECT p.*,
                         (SELECT MIN(price) FROM offers o WHERE o.part_id = p.id) AS from_price,
                         (SELECT SUM(stock) FROM offers o WHERE o.part_id = p.id) AS stock_total,
                         (SELECT COUNT(*) FROM offers o WHERE o.part_id = p.id) AS offers_count
                         FROM parts p $where ORDER BY p.id LIMIT $per OFFSET $off");
    $st->execute($args);
    ok_out(['products' => $st->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => max(1, (int)ceil($total / $per)), 'per_page' => $per]);
}

/* ---------- POST/PUT /api/admin/products[/{id}] ---------- */
function api_admin_product_save(?string $id = null): void {
    require_method('POST', 'PUT');
    require_admin('catalogue');
    $in = json_in();
    $pdo = db();
    $pid = $id ?? ($in['id'] ?? null);
    $existing = null;
    if ($pid) {
        $chk = $pdo->prepare('SELECT * FROM parts WHERE id = ?'); $chk->execute([$pid]);
        $existing = $chk->fetch() ?: null;
    }
    if ($existing) {
        foreach (['name', 'brand', 'cat', 'oem', 'descr', 'img', 'warranty'] as $k)
            if (!isset($in[$k]) && $existing[$k] !== null) $in[$k] = $existing[$k];
        foreach (['price', 'mrp', 'is_active', 'bulky', 'hazmat', 'sponsored'] as $k)
            if (!isset($in[$k]) && $existing[$k] !== null) $in[$k] = $existing[$k];
    }
    $name = trim((string)($in['name'] ?? ''));
    if ($name === '') fail('name_required');
    $fields = [
        'name' => $name,
        'brand' => (string)($in['brand'] ?? ''),
        'cat' => (string)($in['cat'] ?? ''),
        'oem' => (string)($in['oem'] ?? ''),
        'price' => (float)($in['price'] ?? 0),
        'mrp' => (float)($in['mrp'] ?? $in['price'] ?? 0),
        'descr' => (string)($in['descr'] ?? ''),
        'img' => (string)($in['img'] ?? ''),
        'warranty' => (string)($in['warranty'] ?? ''),
        'deal' => isset($in['deal']) && $in['deal'] !== '' ? (int)$in['deal'] : ($existing ? $existing['deal'] : null),
        'bulky' => (int)!empty($in['bulky']),
        'hazmat' => (int)!empty($in['hazmat']),
        'sponsored' => (int)!empty($in['sponsored']),
        'is_active' => (int)($in['is_active'] ?? 1),
    ];
    if ($existing) {
        $set = []; $args = [];
        foreach ($fields as $k => $v) { $set[] = "$k = ?"; $args[] = $v; }
        $args[] = $pid;
        $pdo->prepare('UPDATE parts SET ' . implode(', ', $set) . ' WHERE id = ?')->execute($args);
        admin_log('product_update', 'part', (string)$pid, $name);
        ok_out(['id' => $pid, 'updated' => true]);
    } else {
        $pid = preg_replace('/[^A-Za-z0-9]/', '', (string)($pid ?? '')) ?: ('N' . strtoupper(rand_token(5)));
        $pdo->prepare('INSERT INTO parts (id, name, brand, cat, oem, price, mrp, descr, img, warranty, deal, bulky, hazmat, sponsored, is_active) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$pid, $fields['name'], $fields['brand'], $fields['cat'], $fields['oem'], $fields['price'],
                       $fields['mrp'], $fields['descr'], $fields['img'], $fields['warranty'], $fields['deal'],
                       $fields['bulky'], $fields['hazmat'], $fields['sponsored'], $fields['is_active']]);
        if (!empty($in['offer'])) {
            $o = $in['offer'];
            $pdo->prepare('INSERT INTO offers (part_id, seller_id, cond, price, stock, eta, wty) VALUES (?,?,?,?,?,?,?)')
                ->execute([$pid, (string)($o['seller'] ?? 's1'), (string)($o['cond'] ?? 'OES'), (float)($o['price'] ?? $fields['price']),
                           (int)($o['stock'] ?? 0), (int)($o['eta'] ?? 3), (string)($o['wty'] ?? $fields['warranty'])]);
        }
        admin_log('product_create', 'part', $pid, $name);
        ok_out(['id' => $pid, 'created' => true]);
    }
}

/* ---------- DELETE /api/admin/products/{id} (soft) ---------- */
function api_admin_product_delete(string $id): void {
    require_method('DELETE', 'POST');
    require_admin('catalogue');
    db()->prepare('UPDATE parts SET is_active = 0 WHERE id = ?')->execute([$id]);
    admin_log('product_deactivate', 'part', $id);
    ok_out(['id' => $id, 'deactivated' => true]);
}

/* ---------- GET /api/admin/offers?part_id= — offers of one product ---------- */
function api_admin_offers_list(): void {
    require_method('GET');
    require_admin('catalogue');
    $pid = qp('part_id');
    if ($pid === '') fail('part_id_required');
    $st = db()->prepare('SELECT o.*, s.name AS seller_name FROM offers o
                         LEFT JOIN sellers s ON s.id = o.seller_id
                         WHERE o.part_id = ? ORDER BY o.price');
    $st->execute([$pid]);
    ok_out(['offers' => $st->fetchAll()]);
}

/* ---------- PUT/POST /api/admin/offers  {part_id, seller_id, cond, price, stock, eta, wty, preorder} ---------- */
function api_admin_offer_save(): void {
    require_method('POST', 'PUT');
    require_admin('catalogue');
    $in = json_in();
    $pdo = db();
    $part = (string)($in['part_id'] ?? ''); $seller = (string)($in['seller_id'] ?? ''); $cond = (string)($in['cond'] ?? '');
    if (!$part || !$seller || !$cond) fail('bad_request');
    $st = $pdo->prepare('SELECT id FROM offers WHERE part_id = ? AND seller_id = ? AND cond = ?');
    $st->execute([$part, $seller, $cond]);
    if ($st->fetch()) {
        $pdo->prepare('UPDATE offers SET price = ?, stock = ?, eta = ?, wty = ?, preorder = ? WHERE part_id = ? AND seller_id = ? AND cond = ?')
            ->execute([(float)($in['price'] ?? 0), (int)($in['stock'] ?? 0), (int)($in['eta'] ?? 3),
                       (string)($in['wty'] ?? ''), (int)!empty($in['preorder']), $part, $seller, $cond]);
        admin_log('offer_update', 'part', $part, "$seller/$cond price=" . ($in['price'] ?? '') . " stock=" . ($in['stock'] ?? ''));
        ok_out(['updated' => true]);
    } else {
        $pdo->prepare('INSERT INTO offers (part_id, seller_id, cond, price, stock, eta, wty, preorder) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([$part, $seller, $cond, (float)($in['price'] ?? 0), (int)($in['stock'] ?? 0), (int)($in['eta'] ?? 3),
                       (string)($in['wty'] ?? ''), (int)!empty($in['preorder'])]);
        admin_log('offer_create', 'part', $part, "$seller/$cond price=" . ($in['price'] ?? ''));
        ok_out(['created' => true]);
    }
}

/* ---------- DELETE /api/admin/offers?part_id=&seller_id=&cond= ---------- */
function api_admin_offer_delete(): void {
    require_method('DELETE');
    require_admin('catalogue');
    $part = qp('part_id'); $seller = qp('seller_id'); $cond = qp('cond');
    if (!$part || !$seller || !$cond) fail('bad_request');
    $n = db()->prepare('DELETE FROM offers WHERE part_id = ? AND seller_id = ? AND cond = ?');
    $n->execute([$part, $seller, $cond]);
    admin_log('offer_delete', 'part', $part, "$seller/$cond");
    ok_out(['deleted' => (bool)$n->rowCount()]);
}

/* ---------- GET /api/admin/sellers — with marketplace stats ---------- */
function api_admin_sellers(): void {
    require_method('GET');
    require_admin('catalogue');
    $rows = db()->query('SELECT s.id,s.name,s.type,s.city,s.rating,s.orders_count,s.ret,s.verified,s.since_year,s.resp,s.plan,s.spec,
                         (SELECT COUNT(*) FROM offers o WHERE o.seller_id = s.id) AS offers_count,
                         (SELECT COUNT(DISTINCT o.part_id) FROM offers o WHERE o.seller_id = s.id) AS parts_count,
                         (SELECT COALESCE(SUM(oi.price * oi.qty),0) FROM order_items oi WHERE oi.seller_id = s.id) AS revenue
                         FROM sellers s ORDER BY s.name')->fetchAll();
    ok_out(['sellers' => $rows]);
}

/* ---------- POST /api/admin/sellers — create/update full seller ---------- */
function api_admin_seller_save(): void {
    require_method('POST', 'PUT');
    require_admin();
    $in = json_in();
    $pdo = db();
    $sid = trim((string)($in['id'] ?? ''));
    $name = trim((string)($in['name'] ?? ''));
    if ($name === '') fail('name_required');
    if ($sid === '') {
        $sid = 's' . strtoupper(rand_token(3));
        $chk = $pdo->prepare('SELECT id FROM sellers WHERE id = ?'); $chk->execute([$sid]);
        while ($chk->fetch()) { $sid = 's' . strtoupper(rand_token(3)); $chk->execute([$sid]); }
    }
    $chk = $pdo->prepare('SELECT id FROM sellers WHERE id = ?'); $chk->execute([$sid]);
    $exists = (bool)$chk->fetch();
    $vals = [$sid, $name,
             (string)($in['type'] ?? ($exists ? '' : 'seller')),
             (string)($in['city'] ?? ''),
             (float)($in['rating'] ?? 4.5),
             (string)($in['orders_count'] ?? ($exists ? '' : '0')),
             (float)($in['ret'] ?? 90),
             (int)!empty($in['verified']),
             (int)($in['since_year'] ?? (int)date('Y')),
             (int)($in['resp'] ?? 90),
             (string)($in['plan'] ?? 'free'),
             (string)($in['spec'] ?? '')];
    if ($exists) {
        $pdo->prepare('UPDATE sellers SET name=?, type=?, city=?, rating=?, orders_count=?, ret=?, verified=?, since_year=?, resp=?, plan=?, spec=? WHERE id=?')
            ->execute([...array_slice($vals, 1), $sid]);
        admin_log('seller_update', 'seller', $sid, $name);
        ok_out(['id' => $sid, 'updated' => true]);
    } else {
        $pdo->prepare('INSERT INTO sellers (id, name, type, city, rating, orders_count, ret, verified, since_year, resp, plan, spec) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute($vals);
        admin_log('seller_create', 'seller', $sid, $name);
        ok_out(['id' => $sid, 'created' => true]);
    }
}

/* ---------- PUT /api/admin/sellers/{id}  {verified?, plan?, rating?} ---------- */
function api_admin_seller_update(string $id): void {
    require_method('PUT', 'POST');
    require_admin();
    $in = json_in();
    $sets = []; $args = [];
    foreach ([['verified', 'int'], ['plan', 'str'], ['rating', 'float'], ['city', 'str'], ['type', 'str'], ['name', 'str']] as [$k, $t]) {
        if (!isset($in[$k])) continue;
        $sets[] = "$k = ?";
        $args[] = $t === 'int' ? (int)!empty($in[$k]) : ($t === 'float' ? (float)$in[$k] : (string)$in[$k]);
    }
    if (!$sets) fail('nothing_to_update');
    $args[] = $id;
    db()->prepare('UPDATE sellers SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($args);
    admin_log('seller_update', 'seller', $id, json_encode($in));
    ok_out(['updated' => true]);
}

/* ---------- GET /api/admin/coupons ---------- */
function api_admin_coupons(): void {
    require_method('GET');
    require_admin();
    ok_out(['coupons' => db()->query('SELECT * FROM coupons ORDER BY code')->fetchAll()]);
}

/* ---------- POST/PUT /api/admin/coupons (create or update by code) ---------- */
function api_admin_coupon_save(): void {
    require_method('POST', 'PUT');
    require_admin();
    $in = json_in();
    $code = strtoupper(trim((string)($in['code'] ?? '')));
    if (!preg_match('/^[A-Z0-9]{3,20}$/', $code)) fail('bad_code');
    $pdo = db();
    $vals = [$code,
             isset($in['pct']) && $in['pct'] !== '' ? (float)$in['pct'] : null,
             isset($in['flat']) && $in['flat'] !== '' ? (float)$in['flat'] : null,
             (int)!empty($in['free_ship']),
             isset($in['cap']) && $in['cap'] !== '' ? (float)$in['cap'] : null,
             (float)($in['min_order'] ?? 0),
             (string)($in['label_en'] ?? ''), (string)($in['label_hi'] ?? ''), (string)($in['label_mr'] ?? ''),
             ($in['valid_from'] ?? '') !== '' ? (string)$in['valid_from'] : null,
             ($in['valid_to'] ?? '') !== '' ? (string)$in['valid_to'] : null,
             isset($in['usage_limit']) && $in['usage_limit'] !== '' ? (int)$in['usage_limit'] : null,
             (int)($in['is_active'] ?? 1)];
    $st = $pdo->prepare('SELECT code FROM coupons WHERE code = ?'); $st->execute([$code]);
    if ($st->fetch()) {
        $pdo->prepare('UPDATE coupons SET pct=?, flat=?, free_ship=?, cap=?, min_order=?, label_en=?, label_hi=?, label_mr=?, valid_from=?, valid_to=?, usage_limit=?, is_active=? WHERE code=?')
            ->execute([...array_slice($vals, 1), $code]);
        admin_log('coupon_update', 'coupon', $code, 'active=' . $vals[12]);
        ok_out(['code' => $code, 'updated' => true]);
    } else {
        $pdo->prepare('INSERT INTO coupons (code, pct, flat, free_ship, cap, min_order, label_en, label_hi, label_mr, valid_from, valid_to, usage_limit, is_active) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute($vals);
        admin_log('coupon_create', 'coupon', $code);
        ok_out(['code' => $code, 'created' => true]);
    }
}

/* ---------- GET /api/admin/customers?page=&per_page=&q= ---------- */
function api_admin_customers(): void {
    require_method('GET');
    require_admin();
    [$page, $per, $off] = page_params(200);
    $pdo = db();
    $w = ["u.role <> 'x'"]; $args = [];
    if (($q = qp('q')) !== '') { $w[] = '(u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)'; $like = "%$q%"; array_push($args, $like, $like, $like); }
    $where = 'WHERE ' . implode(' AND ', $w);
    $total = (int)qval($pdo, "SELECT COUNT(*) FROM users u $where", $args);
    $rows = db()->prepare("SELECT u.id, u.name, u.email, u.phone, u.created_at, u.role, u.is_blocked,
                         (SELECT COUNT(*) FROM orders o WHERE o.user_id = u.id) AS orders_count,
                         (SELECT COALESCE(SUM(total),0) FROM orders o WHERE o.user_id = u.id AND o.payment_status = 'paid') AS spent
                         FROM users u $where ORDER BY u.id DESC LIMIT $per OFFSET $off");
    $rows->execute($args);
    ok_out(['customers' => $rows->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => max(1, (int)ceil($total / $per)), 'per_page' => $per]);
}

/* ---------- GET /api/admin/customers/{id} — profile + orders + addresses ---------- */
function api_admin_customer(string $id): void {
    require_method('GET');
    require_admin();
    $pdo = db();
    $st = $pdo->prepare('SELECT id, name, email, phone, role, is_blocked, created_at FROM users WHERE id = ?');
    $st->execute([(int)$id]);
    $u = $st->fetch();
    if (!$u) fail('not_found', 404);
    $oq = $pdo->prepare('SELECT * FROM orders WHERE user_id = ? ORDER BY id DESC LIMIT 50');
    $oq->execute([(int)$id]);
    $orders = [];
    foreach ($oq->fetchAll() as $o)
        $orders[] = ['id' => $o['order_no'], 'date' => date('d M Y', strtotime($o['created_at'] . ' UTC')),
                     'total' => (float)$o['total'], 'status' => $o['order_status'],
                     'payment_status' => $o['payment_status'], 'pay' => $o['payment_method']];
    $aq = $pdo->prepare('SELECT * FROM addresses WHERE user_id = ? ORDER BY is_default DESC');
    $aq->execute([(int)$id]);
    ok_out(['customer' => $u, 'orders' => $orders, 'addresses' => $aq->fetchAll()]);
}

/* ---------- PUT /api/admin/customers/{id}  {is_blocked} ---------- */
function api_admin_customer_update(string $id): void {
    require_method('PUT', 'POST');
    require_admin();
    $in = json_in();
    if (!isset($in['is_blocked'])) fail('nothing_to_update');
    $st = db()->prepare('SELECT role FROM users WHERE id = ?'); $st->execute([(int)$id]);
    $t = $st->fetch();
    if (!$t) fail('not_found', 404);
    if ($t['role'] === 'admin') fail('cannot_block_admin', 422);
    db()->prepare('UPDATE users SET is_blocked = ? WHERE id = ?')->execute([(int)!empty($in['is_blocked']), (int)$id]);
    admin_log((int)$in['is_blocked'] ? 'customer_block' : 'customer_unblock', 'user', $id);
    ok_out(['updated' => true]);
}

/* ---------- GET/PUT /api/admin/settings — fee & store settings ---------- */
const ADMIN_SETTINGS_KEYS = ['shipping_flat', 'shipping_free_above', 'bulky_fee', 'remote_fee', 'cod_enabled', 'support_phone', 'support_email', 'store_notice'];
function api_admin_settings(): void {
    require_method('GET', 'PUT', 'POST');
    require_admin();
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $out = [];
        foreach (ADMIN_SETTINGS_KEYS as $k) $out[$k] = setting($k, (string)($GLOBALS['SH_CFG']['store'][$k] ?? ($k === 'cod_enabled' ? '1' : '')));
        ok_out(['settings' => $out]);
    }
    $in = json_in();
    $saved = [];
    foreach (ADMIN_SETTINGS_KEYS as $k) {
        if (!isset($in[$k])) continue;
        $v = trim((string)$in[$k]);
        setting_set($k, $v);
        $saved[$k] = $v;
    }
    if (!$saved) fail('nothing_to_update');
    admin_log('settings_update', 'settings', '', json_encode($saved));
    ok_out(['saved' => $saved]);
}

/* ---------- GET /api/admin/log?page= — activity log ---------- */
function api_admin_log(): void {
    require_method('GET');
    require_admin();
    [$page, $per, $off] = page_params(100);
    $pdo = db();
    $total = (int)qval($pdo, 'SELECT COUNT(*) FROM admin_log', []);
    $st = $pdo->prepare("SELECT * FROM admin_log ORDER BY id DESC LIMIT $per OFFSET $off");
    $st->execute();
    ok_out(['log' => $st->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => max(1, (int)ceil($total / $per)), 'per_page' => $per]);
}

/* ---------- GET /api/admin/export?type=orders|products|customers — CSV ---------- */
function api_admin_export(): void {
    require_method('GET');
    require_admin();
    $pdo = db();
    $type = qp('type', 'orders');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="fixitdrive-' . $type . '-' . gmdate('Ymd-Hi') . '.csv"');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF)); // UTF-8 BOM for Excel
    if ($type === 'orders') {
        fputcsv($out, ['order_no', 'date', 'customer', 'phone', 'city', 'pin', 'items', 'subtotal', 'discount', 'shipping', 'total', 'pay_method', 'pay_status', 'order_status', 'courier', 'tracking_no']);
        $st = $pdo->query('SELECT * FROM orders ORDER BY id DESC LIMIT 5000');
        foreach ($st->fetchAll() as $o) {
            $addr = json_decode($o['addr'] ?: 'null', true) ?: [];
            $n = qval($pdo, 'SELECT COALESCE(SUM(qty),0) FROM order_items WHERE order_id = ?', [$o['id']]);
            fputcsv($out, [$o['order_no'], $o['created_at'], $o['customer_name'], $o['phone'],
                           $addr['city'] ?? '', $addr['pin'] ?? '', (int)$n, $o['subtotal'], $o['discount'],
                           (float)$o['fee'] + (float)$o['remote_fee'], $o['total'],
                           $o['payment_method'], $o['payment_status'], $o['order_status'], $o['courier'] ?? '', $o['tracking_no'] ?? '']);
        }
    } elseif ($type === 'products') {
        fputcsv($out, ['id', 'name', 'brand', 'category', 'oem', 'from_price', 'mrp', 'stock_total', 'offers', 'active']);
        $st = $pdo->query('SELECT p.*, (SELECT MIN(price) FROM offers o WHERE o.part_id = p.id) from_price,
                           (SELECT SUM(stock) FROM offers o WHERE o.part_id = p.id) stock_total,
                           (SELECT COUNT(*) FROM offers o WHERE o.part_id = p.id) offers_count
                           FROM parts p ORDER BY p.id LIMIT 5000');
        foreach ($st->fetchAll() as $p)
            fputcsv($out, [$p['id'], $p['name'], $p['brand'], $p['cat'], $p['oem'], $p['from_price'], $p['mrp'], (int)$p['stock_total'], (int)$p['offers_count'], (int)$p['is_active']]);
    } elseif ($type === 'customers') {
        fputcsv($out, ['id', 'name', 'email', 'phone', 'orders', 'spent_paid', 'blocked', 'joined']);
        $st = $pdo->query("SELECT u.*, (SELECT COUNT(*) FROM orders o WHERE o.user_id = u.id) orders_count,
                           (SELECT COALESCE(SUM(total),0) FROM orders o WHERE o.user_id = u.id AND o.payment_status = 'paid') spent
                           FROM users u ORDER BY u.id DESC LIMIT 5000");
        foreach ($st->fetchAll() as $u)
            fputcsv($out, [$u['id'], $u['name'], $u['email'], $u['phone'], (int)$u['orders_count'], (float)$u['spent'], (int)($u['is_blocked'] ?? 0), $u['created_at']]);
    } else {
        fputcsv($out, ['error']); fclose($out); exit;
    }
    fclose($out);
    exit;
}

/* ---------- GET /api/admin/imgs — image library for the picker ---------- */
function api_admin_imgs(): void {
    require_method('GET');
    require_admin('catalogue');
    $codes = [];
    $dir = rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), '/') . '/img';
    if (is_dir($dir)) {
        foreach (scandir($dir) ?: [] as $f)
            if (preg_match('/\.(jpe?g|png|webp)$/i', $f)) $codes[] = preg_replace('/\.[a-z]+$/i', '', $f);
    }
    if (!$codes) { /* fallback: images referenced by the catalog */
        foreach (db()->query("SELECT DISTINCT img FROM parts WHERE img IS NOT NULL AND img <> ''") as $r) $codes[] = $r['img'];
    }
    sort($codes, SORT_STRING);
    ok_out(['imgs' => array_values(array_unique($codes))]);
}

/* Case register shared with the dealer return workflow. */
function api_admin_returns(): void {
    require_method('GET');
    require_admin('finance', 'support');
    [$page, $per, $offset] = page_params();
    $args = [];
    $where = '';
    $status = qp('status');
    if ($status !== '') {
        if (!in_array($status, ['requested','approved','received','refunded','rejected','closed'], true)) fail('invalid_status', 422);
        $where = ' WHERE status = ?';
        $args[] = $status;
    }
    $pdo = db();
    $total = (int)qval($pdo, 'SELECT COUNT(*) FROM dealer_returns' . $where, $args);
    $query = $pdo->prepare("SELECT id,order_no,seller_id,part_name,qty,amount,kind,reason,status,refund FROM dealer_returns $where ORDER BY id DESC LIMIT $per OFFSET $offset");
    $query->execute($args);
    ok_out(['cases' => $query->fetchAll(), 'page' => $page, 'pages' => max(1,(int)ceil($total/$per))]);
}

function api_admin_catalogue_review(): void {
    require_method('GET','POST');
    require_admin('catalogue');
    $pdo = db();
    $statuses = ['pending','approved','rejected','paused'];
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        [$page,$per,$offset] = page_params();
        $status = qp('status','pending');
        if (!in_array($status,$statuses,true)) fail('invalid_status',422);
        $from = ' FROM offers o JOIN parts p ON p.id=o.part_id JOIN sellers s ON s.id=o.seller_id WHERE o.review_status=?';
        $total = (int)qval($pdo,'SELECT COUNT(*)'.$from,[$status]);
        $query = $pdo->prepare('SELECT o.id,o.part_id,o.seller_id,o.price,o.stock,o.cond,o.review_status,o.review_reason,p.name,p.oem,s.name AS dealer,s.verified'.$from." ORDER BY o.id LIMIT $per OFFSET $offset");
        $query->execute([$status]);
        $rows = $query->fetchAll();
        $fit = $pdo->prepare('SELECT brand,model FROM fitment WHERE part_id=? ORDER BY brand,model');
        foreach ($rows as &$row) {
            $fit->execute([$row['part_id']]);
            $row['fitment'] = $fit->fetchAll();
        }
        unset($row);
        ok_out(['offers'=>$rows,'page'=>$page,'pages'=>max(1,(int)ceil($total/$per))]);
    }
    $in = json_in();
    $id = (int)($in['id'] ?? 0);
    $previous = (string)($in['previous'] ?? '');
    $next = (string)($in['status'] ?? '');
    $reason = trim((string)($in['reason'] ?? ''));
    $allowed = ['pending'=>['approved','rejected'],'approved'=>['paused'],'paused'=>['approved'],'rejected'=>['approved']];
    if (!in_array($next,$allowed[$previous] ?? [],true)) fail('invalid_transition',422);
    if (($next !== 'approved' && $reason === '') || mb_strlen($reason)>300) fail('review_reason_required',422);
    $update = $pdo->prepare('UPDATE offers SET review_status=?,review_reason=? WHERE id=? AND review_status=?');
    $update->execute([$next,$reason,$id,$previous]);
    if (!$update->rowCount()) fail('refresh_review',409);
    admin_log('offer_review','offer',(string)$id,$previous.' → '.$next.' '.$reason);
    ok_out(['status'=>$next]);
}
