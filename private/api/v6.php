<?php
/* =====================================================================
   Fixit Drive v6 — staff & permissions, per-dealer shipments, catalogue
   review, customer accounts (addresses / vehicles / returns), payment
   outcome simulation. Loaded by api/index.php after the other modules.
   ===================================================================== */
declare(strict_types=1);

/* =====================================================================
   1) CUSTOMER ACCOUNT — saved addresses, saved vehicles, return cases
   ===================================================================== */

/* ---------- GET /api/addresses — saved address book ---------- */
function api_addresses_list(): void {
    require_method('GET');
    $u = require_user();
    ok_out(['addresses' => user_addresses((int)$u['id'])]);
}

/* ---------- POST /api/addresses  {name, phone, pin, addr, city, state, landmark?, is_default?} ---------- */
function api_address_save(?string $id = null): void {
    require_method('POST', 'PUT');
    $u = require_user();
    $in = json_in();
    $pdo = db();
    $name = trim((string)($in['name'] ?? ''));
    $phone = preg_replace('/\D+/', '', (string)($in['phone'] ?? $u['phone'] ?? ''));
    $pin = preg_replace('/\D+/', '', (string)($in['pin'] ?? ''));
    $addr = trim((string)($in['addr'] ?? ''));
    $city = trim((string)($in['city'] ?? ''));
    $state = trim((string)($in['state'] ?? ''));
    $landmark = trim((string)($in['landmark'] ?? ''));
    $isDefault = !empty($in['is_default']);
    if (mb_strlen($name) < 2) fail('invalid_name');
    if (!preg_match('/^[6-9]\d{9}$/', $phone)) fail('invalid_phone');
    if (!preg_match('/^\d{6}$/', $pin)) fail('invalid_pin');
    if ($addr === '' || $city === '') fail('invalid_addr');
    if (mb_strlen($landmark) > 120) fail('too_long', 422);

    if ($id !== null) {   /* update — must own it */
        $st = $pdo->prepare('SELECT id FROM addresses WHERE id = ? AND user_id = ?');
        $st->execute([(int)$id, $u['id']]);
        if (!$st->fetch()) fail('not_found', 404);
        $pdo->prepare('UPDATE addresses SET name = ?, phone = ?, pin = ?, addr = ?, city = ?, state = ?, landmark = ? WHERE id = ?')
            ->execute([$name, $phone, $pin, $addr, $city, $state, $landmark, (int)$id]);
        $aid = (int)$id;
    } else {
        $pdo->prepare('INSERT INTO addresses (user_id, name, phone, pin, addr, city, state, landmark, is_default) VALUES (?,?,?,?,?,?,?,?,?)')
            ->execute([$u['id'], $name, $phone, $pin, $addr, $city, $state, $landmark, $isDefault ? 1 : 0]);
        $aid = (int)$pdo->lastInsertId();
    }
    if ($isDefault) {
        $pdo->prepare('UPDATE addresses SET is_default = 0 WHERE user_id = ? AND id <> ?')->execute([$u['id'], $aid]);
        $pdo->prepare('UPDATE addresses SET is_default = 1 WHERE id = ?')->execute([$aid]);
    }
    ok_out(['id' => $aid, 'addresses' => user_addresses((int)$u['id'])]);
}

/* ---------- DELETE /api/addresses/{id} ---------- */
function api_address_delete(string $id): void {
    require_method('DELETE', 'POST');
    $u = require_user();
    $pdo = db();
    $st = $pdo->prepare('SELECT id, is_default FROM addresses WHERE id = ? AND user_id = ?');
    $st->execute([(int)$id, $u['id']]);
    $a = $st->fetch();
    if (!$a) fail('not_found', 404);
    $pdo->prepare('DELETE FROM addresses WHERE id = ?')->execute([(int)$id]);
    if ((int)$a['is_default']) {   /* promote the most recent remaining address */
        $pdo->prepare('UPDATE addresses SET is_default = 1 WHERE id = (SELECT id FROM addresses WHERE user_id = ? ORDER BY id DESC LIMIT 1)')
            ->execute([$u['id']]);
    }
    ok_out(['deleted' => true, 'addresses' => user_addresses((int)$u['id'])]);
}

/* ---------- GET /api/vehicles — saved garage (cross-device) ---------- */
function api_vehicles_list(): void {
    require_method('GET');
    $u = require_user();
    ok_out(['vehicles' => user_vehicles((int)$u['id'])]);
}

/* ---------- POST /api/vehicles  {make, model, year, fuel?, variant?, vin?, plate?} ---------- */
function api_vehicle_save(?string $id = null): void {
    require_method('POST', 'PUT');
    $u = require_user();
    $in = json_in();
    $make = trim((string)($in['make'] ?? ''));
    $model = trim((string)($in['model'] ?? ''));
    $year = (int)($in['year'] ?? 0);
    $fuel = trim((string)($in['fuel'] ?? '')) ?: null;
    $variant = trim((string)($in['variant'] ?? '')) ?: null;
    $vin = strtoupper(trim((string)($in['vin'] ?? ''))) ?: null;
    $plate = strtoupper(trim((string)($in['plate'] ?? '')) ?: '') ?: null;
    if ($make === '' || $model === '') fail('invalid_vehicle', 422);
    if ($year < 1980 || $year > (int)date('Y') + 1) fail('invalid_year', 422);
    if ($vin !== null && !preg_match('/^[A-HJ-NPR-Z0-9]{0,17}$/', $vin)) fail('invalid_vin', 422);

    $pdo = db();
    if ($id !== null) {
        $st = $pdo->prepare('SELECT id FROM customer_vehicles WHERE id = ? AND user_id = ?');
        $st->execute([(int)$id, $u['id']]);
        if (!$st->fetch()) fail('not_found', 404);
        $pdo->prepare('UPDATE customer_vehicles SET make = ?, model = ?, year = ?, fuel = ?, variant = ?, vin = ?, plate = ? WHERE id = ?')
            ->execute([$make, $model, $year, $fuel, $variant, $vin, $plate, (int)$id]);
        $vid = (int)$id;
    } else {
        /* dedupe: same make+model+year for this user */
        $dup = $pdo->prepare('SELECT id FROM customer_vehicles WHERE user_id = ? AND make = ? AND model = ? AND year = ?');
        $dup->execute([$u['id'], $make, $model, $year]);
        if ($dup->fetch()) fail('vehicle_exists', 409);
        $pdo->prepare('INSERT INTO customer_vehicles (user_id, make, model, year, fuel, variant, vin, plate, created_at) VALUES (?,?,?,?,?,?,?,?,?)')
            ->execute([$u['id'], $make, $model, $year, $fuel, $variant, $vin, $plate, now_utc()]);
        $vid = (int)$pdo->lastInsertId();
    }
    ok_out(['id' => $vid, 'vehicles' => user_vehicles((int)$u['id'])]);
}

/* ---------- DELETE /api/vehicles/{id} ---------- */
function api_vehicle_delete(string $id): void {
    require_method('DELETE', 'POST');
    $u = require_user();
    $pdo = db();
    $st = $pdo->prepare('SELECT id FROM customer_vehicles WHERE id = ? AND user_id = ?');
    $st->execute([(int)$id, $u['id']]);
    if (!$st->fetch()) fail('not_found', 404);
    $pdo->prepare('DELETE FROM customer_vehicles WHERE id = ?')->execute([(int)$id]);
    ok_out(['deleted' => true, 'vehicles' => user_vehicles((int)$u['id'])]);
}

/* ---------- GET /api/my/returns — the customer's return cases + timeline ---------- */
function api_my_returns(): void {
    require_method('GET');
    $u = require_user();
    $pdo = db();
    $st = $pdo->prepare('SELECT r.*, s.name AS seller_name FROM dealer_returns r
                         LEFT JOIN sellers s ON s.id = r.seller_id
                         WHERE r.user_id = ? ORDER BY r.id DESC LIMIT 50');
    $st->execute([$u['id']]);
    $evQ = $pdo->prepare('SELECT actor_kind, actor, kind, body, created_at FROM return_events WHERE return_id = ? ORDER BY id');
    $out = [];
    foreach ($st->fetchAll() as $r) {
        $evQ->execute([$r['id']]);
        $events = [];
        foreach ($evQ->fetchAll() as $e)
            $events[] = ['who' => $e['actor_kind'], 'actor' => $e['actor'], 'kind' => $e['kind'],
                         'body' => $e['body'], 'at' => $e['created_at']];
        $out[] = ['id' => (int)$r['id'], 'order_no' => $r['order_no'], 'kind' => $r['kind'],
                  'part_id' => $r['part_id'], 'part_name' => $r['part_name'], 'cond' => $r['cond'],
                  'qty' => (int)$r['qty'], 'amount' => (float)$r['amount'],
                  'seller' => $r['seller_id'], 'seller_name' => $r['seller_name'],
                  'reason' => $r['reason'], 'comment' => $r['comment'],
                  'status' => $r['status'], 'refund' => $r['refund'] !== null ? (float)$r['refund'] : null,
                  'refund_ref' => isset($r['refund_ref']) ? $r['refund_ref'] : null,
                  'created_at' => $r['created_at'], 'resolved_at' => $r['resolved_at'],
                  'events' => $events];
    }
    ok_out(['returns' => $out]);
}

/* ---------- GET /api/invoice/{order_no} — tax invoice data per dealer shipment ---------- */
function api_invoice(string $orderNo): void {
    require_method('GET');
    $pdo = db();
    $st = $pdo->prepare('SELECT * FROM orders WHERE order_no = ?');
    $st->execute([trim($orderNo)]);
    $o = $st->fetch();
    if (!$o) fail('not_found', 404);
    $u = current_user();
    if (!$u || ((int)$o['user_id'] !== (int)$u['id'] && $u['role'] !== 'admin')) fail('forbidden', 403);

    ensure_shipments($o);
    $shQ = $pdo->prepare('SELECT * FROM order_shipments WHERE order_id = ? ORDER BY id');
    $shQ->execute([$o['id']]);
    $itQ = $pdo->prepare('SELECT oi.*, p.hsn, p.img FROM order_items oi LEFT JOIN parts p ON p.id = oi.part_id WHERE oi.order_id = ? AND oi.seller_id = ?');
    $slQ = $pdo->prepare('SELECT gstin, city, state_name FROM (SELECT id, gstin, city, city AS state_name FROM sellers) s WHERE s.id = ?');
    $slQ2 = $pdo->prepare('SELECT id, gstin, city FROM sellers WHERE id = ?');
    $invoices = [];
    foreach ($shQ->fetchAll() as $sh) {
        $itQ->execute([$o['id'], $sh['seller_id']]);
        $items = [];
        $sub = 0.0;
        foreach ($itQ->fetchAll() as $it) {
            $line = (float)$it['price'] * (int)$it['qty'];
            $sub += $line;
            $items[] = ['part_id' => $it['part_id'], 'name' => $it['part_name'], 'oem' => $it['oem'],
                        'cond' => $it['cond'], 'qty' => (int)$it['qty'], 'price' => (float)$it['price'],
                        'line' => round($line, 2), 'hsn' => $it['hsn']];
        }
        $slQ2->execute([$sh['seller_id']]);
        $sl = $slQ2->fetch();
        $invoices[] = ['seller' => $sh['seller_id'], 'seller_name' => $sh['seller_name'],
                       'seller_gstin' => $sl ? $sl['gstin'] : null, 'seller_city' => $sl ? $sl['city'] : null,
                       'invoice_no' => $o['order_no'] . '-' . strtoupper((string)$sh['seller_id']),
                       'courier' => $sh['courier'], 'tracking_no' => $sh['tracking_no'],
                       'shipment_status' => $sh['status'],
                       'items' => $items, 'subtotal' => round($sub, 2)];
    }
    ok_out(['invoice' => [
        'order_no' => $o['order_no'], 'date' => $o['created_at'],
        'customer' => ['name' => $o['customer_name'], 'phone' => $o['phone'], 'email' => $o['email'],
                       'addr' => json_decode($o['addr'] ?: 'null', true)],
        'vehicle' => $o['vehicle'],
        'payment_method' => $o['payment_method'], 'payment_status' => $o['payment_status'],
        'order_status' => $o['order_status'],
        'totals' => ['subtotal' => (float)$o['subtotal'], 'discount' => (float)$o['discount'],
                     'fee' => (float)$o['fee'], 'remote_fee' => (float)$o['remote_fee'], 'total' => (float)$o['total'],
                     'coupon' => $o['coupon_code']],
        'invoices' => $invoices]]);   /* one tax invoice per dealer shipment */
}

/* =====================================================================
   2) PAYMENT OUTCOMES — simulated gateway (no Razorpay keys configured)
      Real gateway flows live in orders.php (pay/verify + pay/webhook).
   ===================================================================== */

/* ---------- POST /api/pay/simulate  {order_no, outcome: success|failure|cancel|unavailable|pod} ----------
   v7: 'unavailable' models a gateway outage — the order stays pending and the
   response carries cod_allowed, the store's configured COD policy for that
   situation (cod_enabled AND pay_when_gateway_down=allow). 'pod' (manual
   switch to cash on delivery) requires COD to be enabled for the store. */
function api_pay_simulate(): void {
    require_method('POST');
    $u = require_user();
    $in = json_in();
    $orderNo = trim((string)($in['order_no'] ?? ''));
    $outcome = (string)($in['outcome'] ?? '');
    if (!in_array($outcome, ['success', 'failure', 'cancel', 'unavailable', 'pod'], true)) fail('bad_outcome', 422);

    $rzp = $GLOBALS['SH_CFG']['razorpay'] ?? [];
    $keysConfigured = !empty($rzp['key_id']) && !empty($rzp['key_secret']);
    $simAllowed = $keysConfigured ? (setting('pay_sim', '0') === '1') : (setting('pay_sim', '1') !== '0');
    if (!$simAllowed) fail('sim_disabled', 403);

    $codEnabled = setting('cod_enabled', '1') !== '0';
    $codFallback = setting('pay_when_gateway_down', 'allow');   /* v7 policy */
    $codAllowed = $codEnabled && $codFallback === 'allow';
    if ($outcome === 'pod' && !$codEnabled) fail('cod_disabled', 403, ['cod_allowed' => false]);

    $pdo = db();
    $st = $pdo->prepare('SELECT * FROM orders WHERE order_no = ? AND user_id = ?');
    $st->execute([$orderNo, $u['id']]);
    $o = $st->fetch();
    if (!$o) fail('not_found', 404);
    if ($o['payment_method'] !== 'online') fail('not_sim_order', 422);
    if ($o['payment_status'] === 'paid') fail('already_paid', 409);

    $now = now_utc();
    if ($outcome === 'success') {
        /* P4: the simulator confirms through the same atomic claim as
           pay/verify + webhook — one winner vs the expiry job, idempotent */
        $claim = order_payment_claim((int)$o['id'], 'sim_' . rand_token(10), 'Payment received (simulated gateway)');
        if ($claim === 'paid_after_cancel') fail('order_cancelled', 409, ['claim' => $claim,
            'hint' => 'the order was auto-cancelled while the payment window was open; the captured payment is recorded and flagged for refund']);
        /* claim 'already_paid' is a safe retry — fall through to the response */
    } elseif ($outcome === 'failure') {
        $pdo->prepare("UPDATE orders SET payment_status = 'failed', updated_at = ? WHERE id = ?")->execute([$now, $o['id']]);
        $pdo->prepare('INSERT INTO order_events (order_id, status, note, created_at) VALUES (?,?,?,?)')
            ->execute([$o['id'], $o['order_status'], 'Payment failed — bank declined the transaction. Retry or switch to cash on delivery.', $now]);
    } elseif ($outcome === 'cancel') {
        $pdo->prepare("UPDATE orders SET payment_status = 'pending', updated_at = ? WHERE id = ?")->execute([$now, $o['id']]);
        $pdo->prepare('INSERT INTO order_events (order_id, status, note, created_at) VALUES (?,?,?,?)')
            ->execute([$o['id'], $o['order_status'], 'Payment window closed by customer — order kept as pending. Complete payment anytime.', $now]);
    } elseif ($outcome === 'unavailable') {
        /* gateway unreachable: nothing changes hands, the order stays pending */
        $pdo->prepare("UPDATE orders SET payment_status = 'pending', updated_at = ? WHERE id = ?")->execute([$now, $o['id']]);
        $pdo->prepare('INSERT INTO order_events (order_id, status, note, created_at) VALUES (?,?,?,?)')
            ->execute([$o['id'], $o['order_status'], 'Payment service unavailable — gateway could not be reached. Nothing was charged.', $now]);
    } else { /* pod — convert pending/failed online order to cash on delivery */
        $pdo->prepare("UPDATE orders SET payment_method = 'cod', payment_status = 'pending', order_status = 'confirmed', updated_at = ? WHERE id = ?")
            ->execute([$now, $o['id']]);
        $pdo->prepare('INSERT INTO order_events (order_id, status, note, created_at) VALUES (?,?,?,?)')
            ->execute([$o['id'], 'confirmed', 'Converted to cash on delivery at customer request', $now]);
    }
    $st = $pdo->prepare('SELECT * FROM orders WHERE id = ?'); $st->execute([$o['id']]);
    ok_out(['outcome' => $outcome, 'cod_allowed' => $codAllowed, 'order' => order_to_api($st->fetch())]);
}

/* =====================================================================
   3) ADMIN — employees & roles (owner only)
   ===================================================================== */

/* ---------- GET /api/admin/employees — team list + role matrix ---------- */
function api_admin_employees(): void {
    require_method('GET');
    require_perm('employees.manage');
    $pdo = db();
    $rows = [];
    foreach ($pdo->query("SELECT id, name, email, phone, staff_role, is_active, last_login, created_at FROM users WHERE role = 'admin' ORDER BY id") as $r) {
        $rows[] = ['id' => (int)$r['id'], 'name' => $r['name'], 'email' => $r['email'], 'phone' => $r['phone'],
                   'staff_role' => $r['staff_role'] ?: 'owner', 'is_active' => (bool)$r['is_active'],
                   'last_login' => $r['last_login'], 'created_at' => $r['created_at']];
    }
    /* permission matrix for the UI */
    $matrix = [];
    foreach (['owner', 'catalogue', 'dispatch', 'support', 'finance'] as $role)
        $matrix[$role] = staff_perms($role === 'owner' ? null : $role);
    ok_out(['employees' => $rows, 'roles' => $matrix]);
}

/* ---------- POST /api/admin/employee_save  {id?, name, email, password?, staff_role, is_active?} ---------- */
function api_admin_employee_save(): void {
    require_method('POST', 'PUT');
    $me = require_perm('employees.manage');
    $in = json_in();
    $pdo = db();
    $id = (int)($in['id'] ?? 0);
    $name = trim((string)($in['name'] ?? ''));
    $email = strtolower(trim((string)($in['email'] ?? '')));
    $role = (string)($in['staff_role'] ?? '');
    $pass = (string)($in['password'] ?? '');
    $active = isset($in['is_active']) ? (int)!empty($in['is_active']) : 1;
    if (mb_strlen($name) < 2) fail('invalid_name');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail('invalid_email');
    if (!in_array($role, ['owner', 'catalogue', 'dispatch', 'support', 'finance'], true)) fail('bad_staff_role', 422);

    $dup = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id <> ?');
    $dup->execute([$email, $id]);
    if ($dup->fetch()) fail('email_taken', 409);

    if ($id) {
        $st = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'admin'");
        $st->execute([$id]);
        if (!$st->fetch()) fail('not_found', 404);
        if ($id === (int)$me['id'] && ($role !== 'owner' || !$active)) fail('cannot_lock_self', 422);
        $pdo->prepare('UPDATE users SET name = ?, email = ?, staff_role = ?, is_active = ? WHERE id = ?')
            ->execute([$name, $email, $role === 'owner' ? null : $role, $active, $id]);
        if ($pass !== '') {
            if (strlen($pass) < 8) fail('weak_password', 422);
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                ->execute([password_hash($pass, PASSWORD_DEFAULT), $id]);
        }
        admin_log('employee_update', 'employee', (string)$id, "$name ($role)");
        ok_out(['id' => $id, 'updated' => true]);
    } else {
        if (strlen($pass) < 8) fail('weak_password', 422);
        $pdo->prepare("INSERT INTO users (name, email, password_hash, role, staff_role, is_active) VALUES (?,?,?,'admin',?,?)")
            ->execute([$name, $email, password_hash($pass, PASSWORD_DEFAULT), $role === 'owner' ? null : $role, $active]);
        $nid = (int)$pdo->lastInsertId();
        admin_log('employee_create', 'employee', (string)$nid, "$name ($role)");
        ok_out(['id' => $nid, 'created' => true]);
    }
}

/* =====================================================================
   4) ADMIN — dispatch queue & per-dealer shipment tracking
   ===================================================================== */

/* ---------- GET /api/admin/shipments?status=&q=&page= — dispatch worklist ---------- */
function api_admin_shipments(): void {
    require_method('GET');
    require_perm('dispatch.tracking');   /* v6: the dispatch queue belongs to the dispatch team */
    [$page, $per, $off] = page_params(100);
    $pdo = db();
    $w = ['1=1']; $args = [];
    if (($s = qp('status')) !== '') { $w[] = 'sh.status = ?'; $args[] = $s; }
    else { $w[] = "sh.status NOT IN ('delivered','cancelled','returned')"; }   /* default: open work */
    if (($q = qp('q')) !== '') {
        $w[] = '(sh.tracking_no LIKE ? OR sh.seller_name LIKE ? OR o.order_no LIKE ? OR o.customer_name LIKE ? OR o.phone LIKE ?)';
        $like = "%$q%"; array_push($args, $like, $like, $like, $like, $like);
    }
    $where = 'WHERE ' . implode(' AND ', $w);
    $total = (int)qval($pdo, "SELECT COUNT(*) FROM order_shipments sh JOIN orders o ON o.id = sh.order_id $where", $args);
    $st = $pdo->prepare("SELECT sh.*, o.order_no, o.customer_name, o.phone, o.payment_method, o.payment_status, o.order_status, o.addr
                         FROM order_shipments sh JOIN orders o ON o.id = sh.order_id
                         $where ORDER BY sh.id DESC LIMIT $per OFFSET $off");
    $st->execute($args);
    $itQ = $pdo->prepare('SELECT part_name, cond, qty, price FROM order_items WHERE order_id = ? AND seller_id = ?');
    $out = [];
    foreach ($st->fetchAll() as $r) {
        $itQ->execute([$r['order_id'], $r['seller_id']]);
        $items = [];
        $amount = 0.0;
        foreach ($itQ->fetchAll() as $it) { $items[] = $it; $amount += (float)$it['price'] * (int)$it['qty']; }
        $out[] = ['id' => (int)$r['id'], 'order_id' => (int)$r['order_id'], 'order_no' => $r['order_no'],
                  'seller' => $r['seller_id'], 'seller_name' => $r['seller_name'], 'status' => $r['status'],
                  'courier' => $r['courier'], 'tracking_no' => $r['tracking_no'],
                  'dispatched_at' => $r['dispatched_at'], 'delivered_at' => $r['delivered_at'], 'note' => $r['note'],
                  'customer' => $r['customer_name'], 'phone' => $r['phone'],
                  'payment_method' => $r['payment_method'], 'payment_status' => $r['payment_status'],
                  'order_status' => $r['order_status'], 'items' => $items, 'amount' => round($amount, 2),
                  'addr' => json_decode($r['addr'] ?: 'null', true)];
    }
    $counts = [];
    foreach ($pdo->query("SELECT status, COUNT(*) c FROM order_shipments GROUP BY status") as $c) $counts[$c['status']] = (int)$c['c'];
    ok_out(['shipments' => $out, 'counts' => $counts, 'total' => $total, 'page' => $page,
            'pages' => max(1, (int)ceil($total / $per))]);
}

/* ---------- POST /api/admin/shipment_save  {order_id, seller_id, courier?, tracking_no?, status?, note?} ----------
   Dispatch staff enter courier + AWB and move the per-dealer shipment forward. */
function api_admin_shipment_save(): void {
    require_method('POST');
    $me = require_perm('dispatch.tracking');
    $in = json_in();
    $pdo = db();
    $orderId = (int)($in['order_id'] ?? 0);
    $sellerId = trim((string)($in['seller_id'] ?? ''));
    if (!$orderId || $sellerId === '') fail('bad_request');
    $st = $pdo->prepare('SELECT * FROM orders WHERE id = ?');
    $st->execute([$orderId]);
    $o = $st->fetch();
    if (!$o) fail('not_found', 404);
    ensure_shipments($o);
    $shQ = $pdo->prepare('SELECT * FROM order_shipments WHERE order_id = ? AND seller_id = ?');
    $shQ->execute([$orderId, $sellerId]);
    $sh = $shQ->fetch();
    if (!$sh) fail('shipment_not_found', 404);

    $newStatus = isset($in['status']) ? (string)$in['status'] : null;
    if ($newStatus !== null && !in_array($newStatus, SHIP_STATUSES, true)) fail('bad_shipment_status', 422);
    $courier = isset($in['courier']) ? trim((string)$in['courier']) : null;
    $tracking = isset($in['tracking_no']) ? trim((string)$in['tracking_no']) : null;
    $note = isset($in['note']) ? trim((string)$in['note']) : null;

    /* v8: dispatch state machine — a parcel moves only forward, only through
       the real world. Re-firing the CURRENT status is always allowed (safe
       retries); any other transition must be a legal step:
         awaiting -> packed | dispatched | cancelled
         packed   -> dispatched | cancelled
         dispatched -> in_transit | delivered | cancelled | returned
         in_transit -> delivered | cancelled | returned
         delivered  -> returned (finance refund flow)   [no un-delivering]
         cancelled / returned are terminal
       In particular: no awaiting -> delivered jumps, and a delivered/returned
       parcel is never resurrected. */
    $curStatus = (string)$sh['status'];
    if ($newStatus !== null && $newStatus !== $curStatus) {
        $flow = [
            'awaiting'   => ['packed', 'dispatched', 'cancelled'],
            'packed'     => ['dispatched', 'cancelled'],
            'dispatched' => ['in_transit', 'delivered', 'cancelled', 'returned'],
            'in_transit' => ['delivered', 'cancelled', 'returned'],
            'delivered'  => ['returned'],
            'cancelled'  => [],
            'returned'   => [],
        ];
        if (!in_array($newStatus, $flow[$curStatus] ?? [], true))
            fail('bad_shipment_transition', 409, ['from' => $curStatus, 'to' => $newStatus,
                                                  'hint' => 'a parcel cannot jump states — move it one step at a time']);
    }

    /* v8: handing a parcel to a courier requires BOTH courier and AWB — from
       this request or already on the shipment row. No AWB, no dispatch. */
    if ($newStatus === 'dispatched') {
        $effCourier = $courier ?? (string)$sh['courier'];
        $effTrk = $tracking ?? (string)$sh['tracking_no'];
        if ($effCourier === '' || $effTrk === '')
            fail('courier_and_tracking_required', 422,
                 ['hint' => 'dispatch needs the courier and the AWB before the parcel can leave']);
    }

    /* v7.1: an online order that has NOT been paid must never leave the building
       — dispatch is refused until payment lands (COD parcels dispatch freely,
       the courier collects the money). Covers dispatched / in_transit /
       delivered, i.e. every state that implies the parcel moved. */
    if (in_array($newStatus, ['dispatched', 'in_transit', 'delivered'], true)
        && (string)$o['payment_method'] !== 'cod' && (string)$o['payment_status'] !== 'paid')
        fail('payment_pending', 409, ['payment_status' => $o['payment_status'], 'payment_method' => $o['payment_method'],
                                      'hint' => 'online order is unpaid — mark the payment received first']);

    $now = now_utc();
    $sets = ['updated_at = ?', 'updated_by = ?']; $args = [$now, $me['name']];
    if ($courier !== null) { $sets[] = 'courier = ?'; $args[] = substr($courier, 0, 60); }
    if ($tracking !== null) { $sets[] = 'tracking_no = ?'; $args[] = substr($tracking, 0, 60); }
    if ($note !== null && $note !== '') { $sets[] = 'note = ?'; $args[] = substr($note, 0, 250); }
    if ($newStatus) {
        $sets[] = 'status = ?'; $args[] = $newStatus;
        if ($newStatus === 'dispatched' && $sh['dispatched_at'] === null) { $sets[] = 'dispatched_at = ?'; $args[] = $now; }
        if ($newStatus === 'delivered' && $sh['delivered_at'] === null) { $sets[] = 'delivered_at = ?'; $args[] = $now; }
    }
    $args[] = (int)$sh['id'];
    $pdo->prepare('UPDATE order_shipments SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($args);

    /* order-level mirror: keep legacy fields + roll order status forward */
    $label = $sh['seller_name'] ?: $sellerId;
    $evNote = 'Shipment (' . $label . '): ' . ($newStatus ? $newStatus : 'updated') .
              (($courier !== null && $courier !== '') ? ' via ' . $courier : '') .
              (($tracking !== null && $tracking !== '') ? ' · AWB ' . $tracking : '');
    $pdo->prepare('INSERT INTO order_events (order_id, status, note, created_at) VALUES (?,?,?,?)')
        ->execute([$orderId, $newStatus === 'delivered' ? 'delivered' : ($newStatus === 'dispatched' ? 'shipped' : $o['order_status']), $evNote, $now]);

    /* roll the ORDER status from ALL per-dealer shipments (v7: a mixed outcome —
       one dealer delivered, another cancelled/returned — is 'partially_delivered',
       never 'delivered'), and keep the commission ledger in step: only dealers
       whose parcel was delivered accrue, cancelled/returned dealers are reversed. */
    try { commission_reconcile_order($orderId); } catch (Throwable $e) {}
    $newOrderStatus = null;
    try { $newOrderStatus = recompute_order_status($orderId); } catch (Throwable $e) {}
    $stO = $pdo->prepare('SELECT order_status FROM orders WHERE id = ?');
    $stO->execute([$orderId]);
    $orderStatus = $newOrderStatus ?? (string)$stO->fetchColumn();
    /* legacy mirror on the order row (first seller wins) for old clients */
    if ($tracking !== null && $tracking !== '' && $o['tracking_no'] === null) {
        $pdo->prepare('UPDATE orders SET courier = COALESCE(courier, ?), tracking_no = ?, updated_at = ? WHERE id = ?')
            ->execute([$courier !== null && $courier !== '' ? $courier : $o['courier'], $tracking, $now, $orderId]);
    }
    dealer_notify($sellerId, 'order', 'Shipment ' . ($newStatus ?: 'updated') . ' — ' . $o['order_no'],
        'Platform dispatch updated your shipment' . ($tracking ? ' (AWB ' . $tracking . ')' : '') . '.', '#/orders');
    admin_log('shipment_update', 'shipment', (string)$o['order_no'], $evNote);
    $shQ->execute([$orderId, $sellerId]);
    ok_out(['shipment' => $shQ->fetch(), 'order_status' => $orderStatus]);
}

/* =====================================================================
   5) ADMIN — catalogue review queue (dealer submissions)
   ===================================================================== */

/* ---------- GET /api/admin/submissions?status=&seller=&q=&page= ---------- */
function api_admin_submissions(): void {
    require_method('GET');
    require_perm('submissions.review');
    [$page, $per, $off] = page_params(100);
    $pdo = db();
    $w = ['1=1']; $args = [];
    if (($s = qp('status')) !== '') { $w[] = 'c.status = ?'; $args[] = $s; }
    if (($sl = qp('seller')) !== '') { $w[] = 'c.seller_id = ?'; $args[] = $sl; }
    if (($q = qp('q')) !== '') {
        $w[] = '(c.payload LIKE ? OR s.name LIKE ? OR c.part_id LIKE ?)';
        $like = "%$q%"; array_push($args, $like, $like, $like);
    }
    $where = 'WHERE ' . implode(' AND ', $w);
    $total = (int)qval($pdo, "SELECT COUNT(*) FROM catalogue_submissions c LEFT JOIN sellers s ON s.id = c.seller_id $where", $args);
    $st = $pdo->prepare("SELECT c.*, s.name AS seller_name FROM catalogue_submissions c
                         LEFT JOIN sellers s ON s.id = c.seller_id
                         $where ORDER BY (c.status = 'pending') DESC, c.id DESC LIMIT $per OFFSET $off");
    $st->execute($args);
    $rows = [];
    foreach ($st->fetchAll() as $r) {
        $r['id'] = (int)$r['id'];
        $r['payload'] = json_decode((string)$r['payload'], true) ?: [];
        $rows[] = $r;
    }
    $pending = (int)qval($pdo, "SELECT COUNT(*) FROM catalogue_submissions WHERE status = 'pending'", []);
    ok_out(['submissions' => $rows, 'total' => $total, 'page' => $page,
            'pages' => max(1, (int)ceil($total / $per)), 'pending' => $pending]);
}

/* ---------- POST /api/admin/submission_action  {id, action: approve|reject, reason?} ----------
   Approve -> the proposed part is created ACTIVE with the dealer's offer and
   fitment rows, so it immediately appears in customer search & product page. */
function api_admin_submission_action(): void {
    require_method('POST');
    $me = require_perm('submissions.review');
    $in = json_in();
    $pdo = db();
    $st = $pdo->prepare('SELECT c.*, s.name AS seller_name FROM catalogue_submissions c LEFT JOIN sellers s ON s.id = c.seller_id WHERE c.id = ?');
    $st->execute([(int)($in['id'] ?? 0)]);
    $c = $st->fetch();
    if (!$c) fail('not_found', 404);
    if ($c['status'] !== 'pending') fail('already_decided', 409);
    $action = (string)($in['action'] ?? '');
    $reason = trim((string)($in['reason'] ?? ''));
    if (!in_array($action, ['approve', 'reject'], true)) fail('bad_action', 422);
    if ($action === 'reject' && $reason === '') fail('reason_required', 422);
    $p = json_decode((string)$c['payload'], true) ?: [];
    $now = now_utc();

    if ($action === 'approve') {
        $pid = trim((string)($c['part_id'] ?? ''));
        if ($pid === '') {
            /* brand-new part: allocate an id and insert it ACTIVE */
            $pid = 'D' . strtoupper(rand_token(5));
            $img = trim((string)($p['img'] ?? '')) ?: 'P03';
            $pdo->prepare('INSERT INTO parts (id, name, brand, oem, oes, cat, price, mrp, rating, rc, conds, warranty, origin, weight, descr, img, is_active, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([$pid, (string)($p['name'] ?? 'Proposed part'), (string)($p['brand'] ?? ''), (string)($p['oem'] ?? ''),
                           '[]', (string)($p['cat'] ?? 'other'), (float)($p['price'] ?? 0), (float)($p['mrp'] ?? ($p['price'] ?? 0)),
                           4.5, 0, json_encode([(string)($p['cond'] ?? 'OES')]), (string)($p['wty'] ?? ''),
                           (string)($p['origin'] ?? ''), (string)($p['weight'] ?? ''), (string)($p['descr'] ?? ''), $img, 1, $now]);
            foreach ((array)($p['fits'] ?? []) as $f) {
                $bits = explode('|', (string)$f);
                if (count($bits) === 2) {
                    try { $pdo->prepare('INSERT INTO fitment (part_id, brand, model) VALUES (?,?,?)')->execute([$pid, $bits[0], $bits[1]]); }
                    catch (Throwable $e) { /* dup row */ }
                }
            }
        } else {
            $pdo->prepare('UPDATE parts SET is_active = 1 WHERE id = ?')->execute([$pid]);
        }
        /* dealer's offer for the approved part */
        $cond = strtoupper((string)($p['cond'] ?? 'OES'));
        $ex = $pdo->prepare('SELECT id FROM offers WHERE part_id = ? AND seller_id = ? AND cond = ?');
        $ex->execute([$pid, $c['seller_id'], $cond]);
        if ($ex->fetch()) {
            $pdo->prepare('UPDATE offers SET price = ?, stock = ?, eta = ?, wty = COALESCE(?, wty), paused = 0, pause_reason = NULL WHERE part_id = ? AND seller_id = ? AND cond = ?')
                ->execute([(float)($p['price'] ?? 0), (int)($p['stock'] ?? 0), (int)($p['eta'] ?? 3),
                           (string)($p['wty'] ?? '') ?: null, $pid, $c['seller_id'], $cond]);
        } else {
            $pdo->prepare('INSERT INTO offers (part_id, seller_id, cond, price, stock, eta, wty) VALUES (?,?,?,?,?,?,?)')
                ->execute([$pid, $c['seller_id'], $cond, (float)($p['price'] ?? 0), (int)($p['stock'] ?? 0),
                           (int)($p['eta'] ?? 3), (string)($p['wty'] ?? '') ?: null]);
        }
        $pdo->prepare("UPDATE catalogue_submissions SET status = 'approved', reviewer = ?, decided_at = ?, part_id = ? WHERE id = ?")
            ->execute([$me['name'], $now, $pid, $c['id']]);
        dealer_notify((string)$c['seller_id'], 'catalogue', 'Listing approved: ' . ($p['name'] ?? $pid),
            'Your part is now live in customer search' . ($reason ? ' — ' . $reason : '') . '.', '#/listings');
        admin_log('submission_approve', 'submission', (string)$c['id'], ($p['name'] ?? '') . ' -> ' . $pid);
        ok_out(['approved' => true, 'part_id' => $pid]);
    } else {
        $pdo->prepare("UPDATE catalogue_submissions SET status = 'rejected', reason = ?, reviewer = ?, decided_at = ? WHERE id = ?")
            ->execute([substr($reason, 0, 250), $me['name'], $now, $c['id']]);
        dealer_notify((string)$c['seller_id'], 'catalogue', 'Listing rejected: ' . ($p['name'] ?? ($c['part_id'] ?: 'proposal')),
            'Reason: ' . $reason, '#/listings');
        admin_log('submission_reject', 'submission', (string)$c['id'], $reason);
        ok_out(['rejected' => true]);
    }
}

/* ---------- POST /api/admin/offer_pause  {offer_id | part_id+seller_id+cond, paused: 0|1, reason} ----------
   Pause an incorrect listing until the dealer fixes it; paused offers are
   hidden from search and rejected at cart validation. */
function api_admin_offer_pause(): void {
    require_method('POST');
    $me = require_perm('catalogue.edit');
    $in = json_in();
    $pdo = db();
    $offerId = (int)($in['offer_id'] ?? 0);
    if ($offerId) {
        $st = $pdo->prepare('SELECT * FROM offers WHERE id = ?');
        $st->execute([$offerId]);
    } else {
        $st = $pdo->prepare('SELECT * FROM offers WHERE part_id = ? AND seller_id = ? AND cond = ?');
        $st->execute([(string)($in['part_id'] ?? ''), (string)($in['seller_id'] ?? ''), (string)($in['cond'] ?? '')]);
    }
    $o = $st->fetch();
    if (!$o) fail('not_found', 404);
    $paused = !empty($in['paused']) ? 1 : 0;
    $reason = trim((string)($in['reason'] ?? ''));
    if ($paused && $reason === '') fail('reason_required', 422);
    $pdo->prepare('UPDATE offers SET paused = ?, pause_reason = ? WHERE id = ?')
        ->execute([$paused, $paused ? substr($reason, 0, 250) : null, (int)$o['id']]);
    dealer_notify((string)$o['seller_id'], 'catalogue', ($paused ? 'Listing paused: ' : 'Listing restored: ') . $o['part_id'],
        $paused ? 'Paused by catalogue team — ' . $reason . '. Fix the listing and resubmit.' : 'Your listing is live again.',
        '#/listings');
    admin_log($paused ? 'offer_pause' : 'offer_unpause', 'offer', (string)$o['id'], $o['part_id'] . ' ' . $o['cond'] . ($reason ? ' — ' . $reason : ''));
    ok_out(['id' => (int)$o['id'], 'paused' => (bool)$paused]);
}

/* =====================================================================
   6) ADMIN — returns: case detail (timeline) + support messages
   ===================================================================== */

/* ---------- GET /api/admin/return_case/{id} — full case file with events ---------- */
function api_admin_return_case(string $id): void {
    require_method('GET');
    require_perm('returns.view');
    $pdo = db();
    $st = $pdo->prepare('SELECT r.*, s.name AS seller_name FROM dealer_returns r LEFT JOIN sellers s ON s.id = r.seller_id WHERE r.id = ?');
    $st->execute([(int)$id]);
    $r = $st->fetch();
    if (!$r) fail('not_found', 404);
    $evQ = $pdo->prepare('SELECT actor_kind, actor, kind, body, created_at FROM return_events WHERE return_id = ? ORDER BY id');
    $evQ->execute([$r['id']]);
    $events = [];
    foreach ($evQ->fetchAll() as $e)
        $events[] = ['who' => $e['actor_kind'], 'actor' => $e['actor'], 'kind' => $e['kind'], 'body' => $e['body'], 'at' => $e['created_at']];
    /* the order line this case is about (for context) */
    $itQ = $pdo->prepare('SELECT part_name, cond, qty, price FROM order_items WHERE order_id = ? AND part_id = ? AND seller_id = ?');
    $itQ->execute([$r['order_id'], $r['part_id'], $r['seller_id']]);
    $r['order_line'] = $itQ->fetch() ?: null;
    if ($r['order_line']) { $r['order_line']['qty'] = (int)$r['order_line']['qty']; $r['order_line']['price'] = (float)$r['order_line']['price']; }
    $r['id'] = (int)$r['id']; $r['qty'] = (int)$r['qty']; $r['amount'] = (float)$r['amount'];
    $r['refund'] = $r['refund'] !== null ? (float)$r['refund'] : null;
    $r['refund_ref'] = isset($r['refund_ref']) ? $r['refund_ref'] : null;   /* v7: finance payment reference */
    $r['events'] = $events;
    ok_out(['case' => $r]);
}

/* ---------- POST /api/admin/return_message  {id, body} — message visible to customer + dealer ---------- */
function api_admin_return_message(): void {
    require_method('POST');
    $me = require_perm('returns.support');
    $in = json_in();
    $body = trim((string)($in['body'] ?? ''));
    if (mb_strlen($body) < 2) fail('message_required', 422);
    if (mb_strlen($body) > 800) fail('too_long', 422);
    $pdo = db();
    $st = $pdo->prepare('SELECT * FROM dealer_returns WHERE id = ?');
    $st->execute([(int)($in['id'] ?? 0)]);
    $r = $st->fetch();
    if (!$r) fail('not_found', 404);
    $pdo->prepare('INSERT INTO return_events (return_id, actor_kind, actor, kind, body, created_at) VALUES (?,?,?,?,?,?)')
        ->execute([$r['id'], 'admin', $me['name'], 'message', $body, now_utc()]);
    dealer_notify((string)$r['seller_id'], 'return', 'Support message on return ' . $r['order_no'],
        mb_substr($body, 0, 160), '#/returns');
    admin_log('return_message', 'return', (string)$r['order_no'], mb_substr($body, 0, 120));
    ok_out(['sent' => true]);
}
