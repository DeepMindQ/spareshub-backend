<?php
/* Admin endpoints (role = admin). */
declare(strict_types=1);

/* GET /api/admin/stats */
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
    ok_out(['stats' => $stats]);
}

/* GET /api/admin/orders?status=&q= */
function api_admin_orders(): void {
    require_method('GET');
    require_admin();
    $pdo = db();
    $w = ['1=1']; $args = [];
    if (($s = qp('status')) !== '') { $w[] = 'order_status = ?'; $args[] = $s; }
    if (($q = qp('q')) !== '') { $w[] = '(order_no LIKE ? OR customer_name LIKE ? OR phone LIKE ?)'; $like = "%$q%"; array_push($args, $like, $like, $like); }
    $st = $pdo->prepare('SELECT * FROM orders WHERE ' . implode(' AND ', $w) . ' ORDER BY id DESC LIMIT 100');
    $st->execute($args);
    $out = [];
    foreach ($st->fetchAll() as $o) $out[] = order_to_api($o);
    ok_out(['orders' => $out]);
}

/* PUT /api/admin/orders/{id}  {order_status} or {payment_status} */
function api_admin_order_update(string $id): void {
    require_method('PUT', 'POST');
    require_admin();
    $in = json_in();
    $pdo = db(); $now = now_utc();
    $st = $pdo->prepare('SELECT * FROM orders WHERE id = ? OR order_no = ?');
    $st->execute([(int)$id, $id]);
    $o = $st->fetch();
    if (!$o) fail('not_found', 404);
    $newStatus = $in['order_status'] ?? null;
    $newPay = $in['payment_status'] ?? null;
    if ($newPay !== null) fail('payment_managed_by_provider', 422);
    $allowed = ['placed'=>['cancelled'], 'confirmed'=>['packed'], 'packed'=>['shipped'], 'shipped'=>['delivered']];
    if (!in_array($newStatus,$allowed[$o['order_status']] ?? [],true)) fail('invalid_transition',409);
    if ($newStatus !== 'cancelled' && $o['payment_status'] !== 'paid') fail('payment_required',409);
    $pdo->beginTransaction();
    try {
        $update=$pdo->prepare('UPDATE orders SET order_status=?,updated_at=? WHERE id=? AND order_status=? AND payment_status=?');
        $update->execute([$newStatus,$now,$o['id'],$o['order_status'],$o['payment_status']]);
        if (!$update->rowCount()) { $pdo->rollBack(); fail('order_changed',409); }
        if ($newStatus === 'cancelled') {
            $items=$pdo->prepare('SELECT * FROM order_items WHERE order_id=?');$items->execute([$o['id']]);
            $restore=$pdo->prepare('UPDATE offers SET stock=stock+? WHERE part_id=? AND seller_id=? AND cond=?');
            foreach($items as $it) $restore->execute([$it['qty'],$it['part_id'],$it['seller_id'],$it['cond']]);
        }
        $pdo->prepare('INSERT INTO order_events(order_id,status,note,created_at) VALUES(?,?,?,?)')->execute([$o['id'],$newStatus,'Status updated by admin',$now]);
        $pdo->commit();
    } catch(Throwable $e) { $pdo->rollBack(); throw $e; }
    $st = $pdo->prepare('SELECT * FROM orders WHERE id = ?'); $st->execute([$o['id']]);
    ok_out(['order' => order_to_api($st->fetch())]);
}

/* GET /api/admin/products?q= */
function api_admin_products(): void {
    require_method('GET');
    require_admin();
    $pdo = db();
    $w = ['1=1']; $args = [];
    if (($q = qp('q')) !== '') { $w[] = '(id LIKE ? OR name LIKE ? OR brand LIKE ? OR oem LIKE ?)'; $like = "%$q%"; array_push($args, $like, $like, $like, $like); }
    if (qp('cat') !== '') { $w[] = 'cat = ?'; $args[] = qp('cat'); }
    $st = $pdo->prepare('SELECT p.*, (SELECT MIN(price) FROM offers o WHERE o.part_id = p.id) AS from_price,
                         (SELECT SUM(stock) FROM offers o WHERE o.part_id = p.id) AS stock_total,
                         (SELECT COUNT(*) FROM offers o WHERE o.part_id = p.id) AS offers_count
                         FROM parts p WHERE ' . implode(' AND ', $w) . ' ORDER BY p.id LIMIT 300');
    $st->execute($args);
    ok_out(['products' => $st->fetchAll()]);
}

/* POST /api/admin/products  {id?, name, brand, cat, price, mrp, oem, descr, img, warranty, is_active, deal} */
function api_admin_product_save(?string $id = null): void {
    require_method('POST', 'PUT');
    require_admin();
    $in = json_in();
    $pdo = db();
    $pid = $id ?? ($in['id'] ?? null);
    /* existence check + partial-update fallback FIRST */
    $existing = null;
    if ($pid) {
        $chk = $pdo->prepare('SELECT * FROM parts WHERE id = ?'); $chk->execute([$pid]);
        $existing = $chk->fetch() ?: null;
    }
    if ($existing) {
        foreach (['name', 'brand', 'cat', 'oem', 'descr', 'img', 'warranty'] as $k)
            if (!isset($in[$k]) && $existing[$k] !== null) $in[$k] = $existing[$k];
        foreach (['price', 'mrp', 'is_active'] as $k)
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
        'is_active' => (int)($in['is_active'] ?? 1),
    ];
    if ($existing) {
        $set = []; $args = [];
        foreach ($fields as $k => $v) { $set[] = "$k = ?"; $args[] = $v; }
        $args[] = $pid;
        $pdo->prepare('UPDATE parts SET ' . implode(', ', $set) . ' WHERE id = ?')->execute($args);
        ok_out(['id' => $pid, 'updated' => true]);
    } else {
        $pid = preg_replace('/[^A-Za-z0-9]/', '', (string)($pid ?? '')) ?: ('N' . strtoupper(rand_token(5)));
        $pdo->prepare('INSERT INTO parts (id, name, brand, cat, oem, price, mrp, descr, img, warranty, deal, is_active) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$pid, $fields['name'], $fields['brand'], $fields['cat'], $fields['oem'], $fields['price'],
                       $fields['mrp'], $fields['descr'], $fields['img'], $fields['warranty'], $fields['deal'], $fields['is_active']]);
        /* optional first offer */
        if (!empty($in['offer'])) {
            $o = $in['offer'];
            $pdo->prepare('INSERT INTO offers (part_id, seller_id, cond, price, stock, eta, wty) VALUES (?,?,?,?,?,?,?)')
                ->execute([$pid, (string)($o['seller'] ?? 's1'), (string)($o['cond'] ?? 'OES'), (float)($o['price'] ?? $fields['price']),
                           (int)($o['stock'] ?? 0), (int)($o['eta'] ?? 3), (string)($o['wty'] ?? $fields['warranty'])]);
        }
        ok_out(['id' => $pid, 'created' => true]);
    }
}

/* DELETE /api/admin/products/{id}  (soft delete: is_active = 0) */
function api_admin_product_delete(string $id): void {
    require_method('DELETE', 'POST');
    require_admin();
    db()->prepare('UPDATE parts SET is_active = 0 WHERE id = ?')->execute([$id]);
    ok_out(['id' => $id, 'deactivated' => true]);
}

/* offers management: PUT /api/admin/offers  {part_id, seller_id, cond, price, stock, eta} */
function api_admin_offer_save(): void {
    require_method('POST', 'PUT');
    require_admin();
    $in = json_in();
    $pdo = db();
    $part = (string)($in['part_id'] ?? ''); $seller = (string)($in['seller_id'] ?? ''); $cond = (string)($in['cond'] ?? '');
    if (!$part || !$seller || !$cond) fail('bad_request');
    $st = $pdo->prepare('SELECT id FROM offers WHERE part_id = ? AND seller_id = ? AND cond = ?');
    $st->execute([$part, $seller, $cond]);
    if ($st->fetch()) {
        $pdo->prepare('UPDATE offers SET price = ?, stock = ?, eta = ?, wty = ? WHERE part_id = ? AND seller_id = ? AND cond = ?')
            ->execute([(float)($in['price'] ?? 0), (int)($in['stock'] ?? 0), (int)($in['eta'] ?? 3), (string)($in['wty'] ?? ''), $part, $seller, $cond]);
        ok_out(['updated' => true]);
    } else {
        $pdo->prepare('INSERT INTO offers (part_id, seller_id, cond, price, stock, eta, wty) VALUES (?,?,?,?,?,?,?)')
            ->execute([$part, $seller, $cond, (float)($in['price'] ?? 0), (int)($in['stock'] ?? 0), (int)($in['eta'] ?? 3), (string)($in['wty'] ?? '')]);
        ok_out(['created' => true]);
    }
}

/* GET /api/admin/sellers */
function api_admin_sellers(): void {
    require_method('GET');
    require_admin();
    ok_out(['sellers' => db()->query('SELECT * FROM sellers ORDER BY name')->fetchAll()]);
}
/* PUT /api/admin/sellers/{id} {verified} */
function api_admin_seller_update(string $id): void {
    require_method('PUT', 'POST');
    require_admin();
    $in = json_in();
    db()->prepare('UPDATE sellers SET verified = ? WHERE id = ?')->execute([(int)!empty($in['verified']), $id]);
    ok_out(['updated' => true]);
}

/* GET/POST /api/admin/coupons */
function api_admin_coupons(): void {
    require_method('GET');
    require_admin();
    ok_out(['coupons' => db()->query('SELECT * FROM coupons ORDER BY code')->fetchAll()]);
}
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
        ok_out(['code' => $code, 'updated' => true]);
    } else {
        $pdo->prepare('INSERT INTO coupons (code, pct, flat, free_ship, cap, min_order, label_en, label_hi, label_mr, valid_from, valid_to, usage_limit, is_active) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute($vals);
        ok_out(['code' => $code, 'created' => true]);
    }
}

/* GET /api/admin/customers */
function api_admin_customers(): void {
    require_method('GET');
    require_admin();
    $rows = db()->query("SELECT u.id, u.name, u.email, u.phone, u.created_at, u.role,
                         (SELECT COUNT(*) FROM orders o WHERE o.user_id = u.id) AS orders_count,
                         (SELECT COALESCE(SUM(total),0) FROM orders o WHERE o.user_id = u.id AND o.payment_status = 'paid') AS spent
                         FROM users u ORDER BY u.id DESC LIMIT 300")->fetchAll();
    ok_out(['customers' => $rows]);
}
