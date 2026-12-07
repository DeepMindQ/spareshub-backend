<?php
/* Admin endpoints v2 (role = admin).
   Adds: pagination + rich filters, series/analytics, offers list/delete,
   seller save, customer detail/block, settings, activity log, CSV export.
   v5: marketplace operations console — commission engine + payout runs,
   returns arbitration, risk flags, moderation queues, seller KYC/suspension,
   announcements broadcast. */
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

/* =====================================================================
   v5 ENGINE — commission ledger, risk flags, price-gouging detection
   ===================================================================== */

/* effective commission % for a seller: override > setting > config */
function seller_commission_rate(PDO $pdo, string $sid): float {
    $st = $pdo->prepare('SELECT commission_pct FROM sellers WHERE id = ?');
    $st->execute([$sid]);
    $ov = $st->fetchColumn();
    if ($ov !== null && $ov !== false && $ov !== '') return max(0.0, min(50.0, (float)$ov));
    return max(0.0, (float)setting('commission_pct', (string)($GLOBALS['SH_CFG']['commission_pct'] ?? 12)));
}

/* Materialize commission ledger rows for a DELIVERED order — one row per
   seller WHOSE SHIPMENT WAS DELIVERED (v7: a cancelled/returned dealer never
   accrues). Legacy orders without shipment rows keep the whole-order rule.
   Idempotent: existing rows are never duplicated.
   net = gross - commission - gateway  (mirrors dealer payout rows). */
function commission_materialize(int $orderId, ?string $at = null): int {
    $pdo = db();
    $st = $pdo->prepare('SELECT * FROM orders WHERE id = ?');
    $st->execute([$orderId]);
    $o = $st->fetch();
    if (!$o) return 0;
    /* v7: per-dealer eligibility — if the order has shipment rows, only sellers
       with a DELIVERED shipment accrue commission */
    $eligible = null;                                  /* null = no shipment rows (legacy) */
    try {
        $shQ = $pdo->prepare('SELECT seller_id, status FROM order_shipments WHERE order_id = ?');
        $shQ->execute([$orderId]);
        $rows = $shQ->fetchAll();
        if ($rows) {
            $eligible = [];
            foreach ($rows as $r) if ((string)$r['status'] === 'delivered') $eligible[(string)$r['seller_id']] = true;
        }
    } catch (Throwable $e) { /* pre-v6 DB: fall back to whole-order rule */ }
    if ($eligible !== null && !$eligible) return 0;    /* nothing delivered yet */
    $when = $at ?? now_utc();
    $itQ = $pdo->prepare('SELECT seller_id, SUM(price * qty) gross FROM order_items WHERE order_id = ? GROUP BY seller_id');
    $itQ->execute([$orderId]);
    $created = 0;
    $ins = $pdo->prepare('INSERT INTO commission_ledger (seller_id, order_id, order_no, kind, gross, rate, commission, gateway, tcs, net, status, note, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,\'accrued\',\'\',?)');
    foreach ($itQ->fetchAll() as $row) {
        $sid = (string)$row['seller_id'];
        if ($eligible !== null && !isset($eligible[$sid])) continue;   /* v7: not delivered -> no commission */
        $dup = $pdo->prepare("SELECT id FROM commission_ledger WHERE order_id = ? AND seller_id = ? AND kind = 'order'");
        $dup->execute([$orderId, $sid]);
        if ($dup->fetch()) continue;
        $gross = round((float)$row['gross'], 2);
        $rate  = seller_commission_rate($pdo, $sid);
        $comm  = round($gross * $rate / 100, 2);
        $gw    = $o['payment_method'] === 'razorpay' ? round($gross * (float)setting('gateway_fee_pct', (string)($GLOBALS['SH_CFG']['gateway_fee_pct'] ?? 2)) / 100, 2) : 0.0;
        $net   = round($gross - $comm - $gw, 2);
        $ins->execute([$sid, $orderId, (string)$o['order_no'], 'order', $gross, $rate, $comm, $gw, 0.0, $net, $when]);
        $created++;
    }
    return $created;
}

/* v7.1: reconcile the ledger with the CURRENT per-dealer shipment states.
   delivered seller  -> ensure an accrued 'order' row exists
   cancelled/returned seller -> reverse any ACCRUED 'order' row and neutralise
   that seller's return adjustments for the order (nothing was ever paid out,
   so no clawback may remain; refund money leaves the platform's holdings).

   PAID rows are NEVER rewritten and never receive a second reversal here: a
   payout that already left is history, and refund clawbacks are booked
   exclusively by commission_return_adjust() (one deduped row per return
   case). Re-running this function any number of times changes nothing.

   Money model (one line of truth):
     accrued 'order' row     net = gross - commission - gateway      (payable)
     'return_adj' row        net = -(refund - commission on refund)  (clawback)
     position(seller, order) = sum of both                           (rupees)
   A dealer whose parcel is fully returned before payout ends at exactly 0;
   after payout the refund clawback is -(refund - commission), i.e. the
   dealer keeps what was paid and owes the refunded amount minus commission. */
function commission_reconcile_order(int $orderId): void {
    $pdo = db();
    try {
        $shQ = $pdo->prepare('SELECT seller_id, status FROM order_shipments WHERE order_id = ?');
        $shQ->execute([$orderId]);
        $rows = $shQ->fetchAll();
        if (!$rows) { commission_materialize($orderId); return; }   /* legacy: whole-order */
        foreach ($rows as $r) {
            $sid = (string)$r['seller_id'];
            if ((string)$r['status'] === 'delivered') {
                commission_materialize($orderId);   /* idempotent; skips non-delivered sellers */
            } else {
                /* accrued earnings never settled: drop them from the payable queue */
                $rev = $pdo->prepare("UPDATE commission_ledger SET status = 'reversed', note = 'shipment " . (string)$r['status'] . " — commission reversed' WHERE order_id = ? AND seller_id = ? AND kind = 'order' AND status = 'accrued'");
                $rev->execute([$orderId, $sid]);
                if ($rev->rowCount()) {
                    /* v7.1: the payout never happened, so any refund clawback
                       already booked against this order+seller is void too —
                       reverse it instead of leaving the dealer negative */
                    $pdo->prepare("UPDATE commission_ledger SET status = 'reversed', note = 'payout never happened — refund adjustment void' WHERE order_id = ? AND seller_id = ? AND kind = 'return_adj' AND status = 'accrued'")
                        ->execute([$orderId, $sid]);
                }
                /* paid rows: intentionally untouched — the clawback lives in
                   commission_return_adjust() and must never be booked twice */
            }
        }
    } catch (Throwable $e) { /* the ledger must never block shipment updates */ }
}

/* Reverse the ledger of an order (admin cancel — finance action).
   v7.1 idempotency: accrued rows flip to 'reversed' (re-runs find nothing),
   their return adjustments are voided with them, and each PAID row gets at
   most ONE 'cancel reversal' adjustment (deduped by note) sized so the
   seller's total position for the order lands at exactly ₹0. Cancelling the
   same order twice therefore changes nothing. */
function commission_reverse_order(int $orderId, string $note = ''): int {
    $pdo = db();
    /* 1) accrued earnings flip out of the payable queue */
    $st = $pdo->prepare("UPDATE commission_ledger SET status = 'reversed', note = ? WHERE order_id = ? AND status = 'accrued' AND kind = 'order'");
    $st->execute([$note ?: 'order cancelled', $orderId]);
    $n = $st->rowCount();
    /* 2) their payout never happens, so pending refund clawbacks are void */
    $void = $pdo->prepare("UPDATE commission_ledger SET status = 'reversed', note = 'order cancelled — refund adjustment void' WHERE order_id = ? AND kind = 'return_adj' AND status = 'accrued'");
    $void->execute([$orderId]);
    $n += $void->rowCount();
    /* 3) sellers with money already paid out get ONE deduped adjustment that
          brings their position for this order to exactly ₹0 (retried cancels
          are caught by the note dedup and change nothing) */
    $paid = $pdo->prepare("SELECT DISTINCT seller_id, order_no FROM commission_ledger WHERE order_id = ? AND status = 'paid' LIMIT 50");
    $paid->execute([$orderId]);
    $ins = $pdo->prepare('INSERT INTO commission_ledger (seller_id, order_id, order_no, kind, gross, rate, commission, gateway, tcs, net, status, note, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,\'accrued\',?,?)');
    $dup = $pdo->prepare('SELECT id FROM commission_ledger WHERE order_id = ? AND seller_id = ? AND note = ?');
    $openQ = $pdo->prepare("SELECT COALESCE(SUM(net), 0) FROM commission_ledger WHERE order_id = ? AND seller_id = ? AND status IN ('paid','accrued')");
    foreach ($paid->fetchAll() as $p) {
        $sid = (string)$p['seller_id'];
        $dupNote = 'cancel reversal #' . $orderId . '/' . $sid;
        $dup->execute([$orderId, $sid, $dupNote]);
        if ($dup->fetch()) continue;                        /* retried cancel: already booked */
        $openQ->execute([$orderId, $sid]);
        $amount = round(-(float)$openQ->fetchColumn(), 2);  /* negate whatever is still open */
        if (abs($amount) < 0.005) continue;                 /* already at zero */
        $ins->execute([$sid, $orderId, (string)$p['order_no'], 'return_adj', 0.0, 0.0, 0.0, 0.0, 0.0, $amount, $dupNote, now_utc()]);
        $n++;
    }
    return $n;
}

/* v8: negative ledger adjustment when a return is refunded — every reversal
   is TIED to its origin: return_id = the dealer_returns case, src_ledger_id =
   the original 'order' earning row it adjusts.

   Rules (the anti-double-deduction contract):
   1. Dedup by return case: one clawback row per return, ever. Retrying the
      same refund (or re-running this function) is a no-op.
   2. A clawback is booked ONLY against a real earning (accrued or paid order
      row for this seller+order). A dealer who never earned a credit — parcel
      returned before delivery, earning already reversed — gets NO reversal.
   3. Sizing: a PARTIAL keep claws back refund − commission (the platform
      refunds the item but keeps its commission). A refund that completes the
      whole parcel's return sizes the clawback to the dealer's CURRENT
      position, landing it at exactly ₹0 — the dealer keeps nothing and owes
      nothing beyond what they were paid. */
function commission_return_adjust(array $ret): void {
    $pdo = db();
    $sid = (string)$ret['seller_id'];
    $orderId = (int)$ret['order_id'];
    /* 1) dedup: return_id column (v8), falling back to the note for pre-v8 rows */
    try {
        $dup = $pdo->prepare("SELECT id FROM commission_ledger WHERE kind = 'return_adj' AND return_id = ?");
        $dup->execute([(int)$ret['id']]);
        if ($dup->fetch()) return;
    } catch (Throwable $e) { /* pre-v8 schema */ }
    $dup = $pdo->prepare("SELECT id FROM commission_ledger WHERE order_id = ? AND seller_id = ? AND kind = 'return_adj' AND note = ?");
    $dup->execute([$orderId, $sid, 'return #' . $ret['id']]);
    if ($dup->fetch()) return;

    /* 2) the earning this clawback adjusts must exist and be live */
    $earn = $pdo->prepare("SELECT id FROM commission_ledger WHERE order_id = ? AND seller_id = ? AND kind = 'order' AND status IN ('accrued','paid') ORDER BY id LIMIT 1");
    $earn->execute([$orderId, $sid]);
    $src = $earn->fetch();
    if (!$src) return;                       /* never earned -> no reversal for it */

    $refund = round((float)($ret['refund'] !== null ? $ret['refund'] : $ret['amount']), 2);
    $rate = seller_commission_rate($pdo, $sid);
    $comm = round($refund * $rate / 100, 2);

    /* 3) sizing: does this refund complete the whole parcel's return?
       NB: the case row is already status='refunded' at this point (the caller
       updates it first, inside the same transaction), so the SUM below already
       includes this refund — never add it twice. */
    $parcelQ = $pdo->prepare('SELECT COALESCE(SUM(price * qty), 0) FROM order_items WHERE order_id = ? AND seller_id = ?');
    $parcelQ->execute([$orderId, $sid]);
    $parcelGross = (float)$parcelQ->fetchColumn();
    $refundedQ = $pdo->prepare("SELECT COALESCE(SUM(COALESCE(refund, amount)), 0) FROM dealer_returns WHERE order_id = ? AND seller_id = ? AND status = 'refunded'");
    $refundedQ->execute([$orderId, $sid]);
    $refundedSum = (float)$refundedQ->fetchColumn();
    if ($refundedSum < $refund) $refundedSum = $refund;          /* defensive minimum */
    $posQ = $pdo->prepare("SELECT COALESCE(SUM(net), 0) FROM commission_ledger WHERE order_id = ? AND seller_id = ? AND status IN ('accrued','paid')");
    $posQ->execute([$orderId, $sid]);
    $position = round((float)$posQ->fetchColumn(), 2);

    $fullReturn = $parcelGross > 0 && $refundedSum + 0.005 >= $parcelGross;
    if ($fullReturn) {
        $clawback = $position;               /* land the position at exactly ₹0 */
    } else {
        $clawback = round($refund - $comm, 2);
        if ($clawback > $position && $position >= 0) $clawback = $position;   /* never claw more than is open */
    }
    if ($clawback <= 0) return;              /* nothing to deduct (already at zero) */

    $ins = 'INSERT INTO commission_ledger (seller_id, order_id, order_no, kind, gross, rate, commission, gateway, tcs, net, status, note, created_at'
         . ', return_id, src_ledger_id) VALUES (?,?,?,?,?,?,?,?,?,?,\'accrued\',?,?,?,?)';
    try {
        $pdo->prepare($ins)->execute([$sid, $orderId, (string)$ret['order_no'], 'return_adj', -$refund, $rate, -$comm, 0.0, 0.0, -$clawback,
                                      'return #' . $ret['id'], now_utc(), (int)$ret['id'], (int)$src['id']]);
    } catch (Throwable $e) {
        /* pre-v8 schema: insert without the linkage columns */
        $pdo->prepare('INSERT INTO commission_ledger (seller_id, order_id, order_no, kind, gross, rate, commission, gateway, tcs, net, status, note, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,\'accrued\',?,?)')
            ->execute([$sid, $orderId, (string)$ret['order_no'], 'return_adj', -$refund, $rate, -$comm, 0.0, 0.0, -$clawback,
                       'return #' . $ret['id'], now_utc()]);
    }
}

/* Raise a risk flag (dedup on kind+entity+reason while open). */
function risk_flag_add(string $kind, string $entityId, string $reason, string $severity = 'medium', ?string $sellerId = null, string $by = 'system'): int {
    try {
        $pdo = db();
        $dup = $pdo->prepare("SELECT id FROM risk_flags WHERE kind = ? AND entity_id = ? AND reason = ? AND status IN ('open','reviewing')");
        $dup->execute([$kind, $entityId, $reason]);
        if ($dup->fetch()) return 0;
        $pdo->prepare('INSERT INTO risk_flags (kind, entity_id, seller_id, reason, severity, status, created_by, created_at) VALUES (?,?,?,?,?,\'open\',?,?)')
            ->execute([$kind, $entityId, $sellerId, mb_substr($reason, 0, 250), in_array($severity, ['low', 'medium', 'high'], true) ? $severity : 'medium', $by, now_utc()]);
        return (int)$pdo->lastInsertId();
    } catch (Throwable $e) { return 0; }
}

/* Auto risk rules for a freshly placed order (never blocks checkout). */
function risk_auto_order(array $order): void {
    try {
        $pdo = db();
        $codLimit = (float)setting('cod_flag_above', '15000');
        if ($order['payment_method'] === 'cod' && $codLimit > 0 && (float)$order['total'] > $codLimit)
            risk_flag_add('order', (string)$order['order_no'],
                'High-value COD order ₹' . number_format((float)$order['total'], 0) . ' (limit ₹' . number_format($codLimit, 0) . ')', 'medium');
        $vel = (int)setting('velocity_orders', '3');
        if ($vel > 0 && !empty($order['user_id'])) {
            $st = $pdo->prepare('SELECT COUNT(*) FROM orders WHERE user_id = ? AND created_at >= ?');
            $st->execute([(int)$order['user_id'], gmdate('Y-m-d H:i:s', time() - 86400)]);
            if ((int)$st->fetchColumn() >= $vel)
                risk_flag_add('customer', (string)$order['user_id'],
                    'Order velocity: ' . $st->fetchColumn() . ' orders in 24h', 'high');
        }
    } catch (Throwable $e) { /* never break checkout */ }
}

/* Price-gouging / suspicious-price detector for one listing.
   Flags the offer + raises a low-severity risk flag. */
function gouge_check_offer(string $partId, string $sellerId, string $cond): ?string {
    try {
        $pdo = db();
        $st = $pdo->prepare('SELECT o.price, o.flagged, p.mrp, p.name FROM offers o JOIN parts p ON p.id = o.part_id WHERE o.part_id = ? AND o.seller_id = ? AND o.cond = ?');
        $st->execute([$partId, $sellerId, $cond]);
        $o = $st->fetch();
        if (!$o) return null;
        $mrp = (float)$o['mrp']; $price = (float)$o['price'];
        if ($mrp <= 0) return null;
        $mult = max(1.1, (float)setting('gouge_multiple', '1.5'));
        $reason = null;
        if ($price > $mrp * $mult) $reason = 'Price ₹' . number_format($price, 0) . ' is ' . round($price / $mrp * 100) . '% of MRP — above the ' . $mult . '× review threshold';
        elseif ($price < $mrp * 0.3) $reason = 'Price ₹' . number_format($price, 0) . ' is only ' . round($price / $mrp * 100) . '% of MRP — possible listing error';
        if ($reason !== null) {
            $pdo->prepare('UPDATE offers SET flagged = 1, flag_reason = ? WHERE part_id = ? AND seller_id = ? AND cond = ?')
                ->execute([$reason, $partId, $sellerId, $cond]);
            risk_flag_add('offer', $partId . '/' . $sellerId . '/' . $cond, $reason, 'low', $sellerId);
        } elseif ((int)$o['flagged']) {
            $pdo->prepare("UPDATE offers SET flagged = 0, flag_reason = NULL WHERE part_id = ? AND seller_id = ? AND cond = ?")
                ->execute([$partId, $sellerId, $cond]);
        }
        return $reason;
    } catch (Throwable $e) { return null; }
}

/* ---------- GET /api/admin/stats ---------- */
function api_admin_stats(): void {
    require_method('GET');
    require_perm('orders.view');   /* v7: all staff see dashboards */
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

    /* v5: marketplace finance — ledger-backed commission, payout liability
       (wrapped: pre-v5 databases without the ledger simply report zeros) */
    try {
    $stats['finance'] = [
        'commission_accrued'  => (float)qval($pdo, "SELECT COALESCE(SUM(commission),0) FROM commission_ledger WHERE status = 'accrued' AND kind = 'order'", []),
        'commission_paid'     => (float)qval($pdo, "SELECT COALESCE(SUM(commission),0) FROM commission_ledger WHERE status = 'paid'", []),
        'commission_total'    => (float)qval($pdo, "SELECT COALESCE(SUM(commission),0) FROM commission_ledger WHERE kind = 'order'", []),
        'seller_due'          => (float)qval($pdo, "SELECT COALESCE(SUM(net),0) FROM commission_ledger WHERE status = 'accrued'", []),
        'seller_due_eligible' => (float)qval($pdo, "SELECT COALESCE(SUM(net),0) FROM commission_ledger WHERE status = 'accrued' AND payout_id IS NULL AND created_at <= ?", [gmdate('Y-m-d H:i:s', time() - 7 * 86400)]),
        'payouts_processing'  => (float)qval($pdo, "SELECT COALESCE(SUM(net),0) FROM payouts WHERE status = 'processing'", []),
        'payouts_paid'        => (float)qval($pdo, "SELECT COALESCE(SUM(net),0) FROM payouts WHERE status = 'paid'", []),
        'gmv_delivered'       => (float)qval($pdo, "SELECT COALESCE(SUM(l.gross),0) FROM commission_ledger l WHERE l.kind = 'order'", []),
        'take_rate'           => 0.0,
    ];
    if ($stats['finance']['gmv_delivered'] > 0)
        $stats['finance']['take_rate'] = round($stats['finance']['commission_total'] / $stats['finance']['gmv_delivered'] * 100, 2);
    } catch (Throwable $e) { $stats['finance'] = array_fill_keys(
        ['commission_accrued','commission_paid','commission_total','seller_due','seller_due_eligible','payouts_processing','payouts_paid','gmv_delivered','take_rate'], 0.0); }

    /* v5: governance queues */
    try {
    $stats['governance'] = [
        'kyc_pending'    => (int)qval($pdo, "SELECT COUNT(*) FROM sellers WHERE kyc_status = 'pending'", []),
        'sellers_suspended' => (int)qval($pdo, 'SELECT COUNT(*) FROM sellers WHERE suspended = 1', []),
        'returns_open'   => (int)qval($pdo, "SELECT COUNT(*) FROM dealer_returns WHERE status IN ('requested','approved','received')", []),
        'returns_value'  => (float)qval($pdo, "SELECT COALESCE(SUM(amount),0) FROM dealer_returns WHERE status IN ('requested','approved','received')", []),
        'risk_open'      => (int)qval($pdo, "SELECT COUNT(*) FROM risk_flags WHERE status IN ('open','reviewing')", []),
        'risk_high'      => (int)qval($pdo, "SELECT COUNT(*) FROM risk_flags WHERE status IN ('open','reviewing') AND severity = 'high'", []),
        'reviews_flagged' => (int)qval($pdo, 'SELECT COUNT(*) FROM part_reviews WHERE flagged = 1', []),
        'qa_flagged'     => (int)qval($pdo, 'SELECT COUNT(*) FROM part_qa WHERE flagged = 1', []),
        'offers_flagged' => (int)qval($pdo, 'SELECT COUNT(*) FROM offers WHERE flagged = 1', []),
        'announcements_active' => (int)qval($pdo, 'SELECT COUNT(*) FROM announcements WHERE active = 1', []),
    ];
    } catch (Throwable $e) { $stats['governance'] = array_fill_keys(
        ['kyc_pending','sellers_suspended','returns_open','returns_value','risk_open','risk_high','reviews_flagged','qa_flagged','offers_flagged','announcements_active'], 0); }

    /* v6: staff operations counters (dispatch queue, catalogue review, support) */
    try {
    $stats['ops'] = [
        'shipments_open'   => (int)qval($pdo, "SELECT COUNT(*) FROM order_shipments WHERE status IN ('awaiting','packed')", []),
        'shipments_transit' => (int)qval($pdo, "SELECT COUNT(*) FROM order_shipments WHERE status IN ('dispatched','in_transit')", []),
        'submissions_pending' => (int)qval($pdo, "SELECT COUNT(*) FROM catalogue_submissions WHERE status = 'pending'", []),
        'offers_paused'    => (int)qval($pdo, 'SELECT COUNT(*) FROM offers WHERE paused = 1', []),
    ];
    } catch (Throwable $e) { $stats['ops'] = ['shipments_open' => 0, 'shipments_transit' => 0, 'submissions_pending' => 0, 'offers_paused' => 0]; }

    /* v5: seller leaderboard (delivered GMV last 30 days) */
    try {
    $stats['top_sellers'] = $pdo->query("SELECT s.id, s.name, s.city, s.kyc_status,
                                            COALESCE(SUM(oi.price * oi.qty), 0) gmv,
                                            COUNT(DISTINCT o.id) orders
                                         FROM order_items oi
                                         JOIN orders o ON o.id = oi.order_id AND o.order_status <> 'cancelled' AND o.created_at >= '" . days_back(30) . "'
                                         JOIN sellers s ON s.id = oi.seller_id
                                         GROUP BY s.id ORDER BY gmv DESC LIMIT 6")->fetchAll();
    } catch (Throwable $e) { $stats['top_sellers'] = []; }

    ok_out(['stats' => $stats]);
}

function qval(PDO $pdo, string $sql, array $args) {
    $st = $pdo->prepare($sql); $st->execute($args);
    return $st->fetchColumn();
}

/* ---------- GET /api/admin/series?days=30 | ?from=&to= — chart data ----------
   v5: custom range + per-day commission + previous-period comparison + top sellers */
function api_admin_series(): void {
    require_method('GET');
    require_perm('orders.view');
    $pdo = db();
    $from = qp('from'); $to = qp('to');
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
        $tFrom = strtotime($from . ' UTC'); $tTo = strtotime($to . ' UTC');
        if ($tTo < $tFrom) [$tFrom, $tTo] = [$tTo, $tFrom];
        $span = min(120, max(1, (int)(($tTo - $tFrom) / 86400) + 1));
        $since = gmdate('Y-m-d 00:00:00', $tFrom);
        $until = gmdate('Y-m-d 23:59:59', $tTo);
        $days = $span;
    } else {
        $days = min(90, max(7, (int)qp('days', '30')));
        $since = days_back($days);
        $until = now_utc();
    }
    $st = $pdo->prepare("SELECT DATE(created_at) d,
                                COALESCE(SUM(CASE WHEN order_status <> 'cancelled' THEN total ELSE 0 END),0) revenue,
                                COUNT(*) orders
                         FROM orders WHERE created_at >= ? AND created_at <= ? GROUP BY DATE(created_at)");
    $st->execute([$since, $until]);
    $byDay = [];
    foreach ($st->fetchAll() as $r) $byDay[$r['d']] = ['revenue' => (float)$r['revenue'], 'orders' => (int)$r['orders']];

    /* v5: per-day commission (seller effective rates applied to order lines) */
    $rateCache = [];
    $rateQ = $pdo->prepare('SELECT commission_pct FROM sellers WHERE id = ?');
    $defRate = (float)setting('commission_pct', (string)($GLOBALS['SH_CFG']['commission_pct'] ?? 12));
    $commDay = [];
    try {
        $cq = $pdo->prepare("SELECT DATE(o.created_at) d, oi.seller_id sid, SUM(oi.price * oi.qty) gross
                             FROM order_items oi JOIN orders o ON o.id = oi.order_id
                             WHERE o.created_at >= ? AND o.created_at <= ? AND o.order_status <> 'cancelled'
                             GROUP BY DATE(o.created_at), oi.seller_id");
        $cq->execute([$since, $until]);
        foreach ($cq->fetchAll() as $r) {
            $sid = (string)$r['sid'];
            if (!isset($rateCache[$sid])) {
                $rateQ->execute([$sid]);
                $ov = $rateQ->fetchColumn();
                $rateCache[$sid] = ($ov !== null && $ov !== false && $ov !== '') ? (float)$ov : $defRate;
            }
            $commDay[$r['d']] = ($commDay[$r['d']] ?? 0.0) + (float)$r['gross'] * $rateCache[$sid] / 100;
        }
    } catch (Throwable $e) { /* pre-v5 DB: no commission column */ }

    $series = [];
    $startTs = strtotime($since);
    for ($i = 0; $i < $days; $i++) {
        $d = gmdate('Y-m-d', $startTs + $i * 86400);
        $series[] = ['d' => $d, 'revenue' => round($byDay[$d]['revenue'] ?? 0.0, 2),
                     'orders' => $byDay[$d]['orders'] ?? 0,
                     'commission' => round($commDay[$d] ?? 0.0, 2)];
    }
    $cm = $pdo->prepare("SELECT COALESCE(NULLIF(p.cat,''),'other') cat, SUM(oi.price*oi.qty) revenue, SUM(oi.qty) qty
                         FROM order_items oi
                         JOIN orders o ON o.id = oi.order_id AND o.order_status <> 'cancelled'
                         LEFT JOIN parts p ON p.id = oi.part_id
                         WHERE o.created_at >= ? AND o.created_at <= ?
                         GROUP BY COALESCE(NULLIF(p.cat,''),'other')
                         ORDER BY revenue DESC LIMIT 8");
    $cm->execute([$since, $until]);
    $cat_mix = array_map(fn($r) => ['cat' => $r['cat'], 'revenue' => (float)$r['revenue'], 'qty' => (int)$r['qty']], $cm->fetchAll());
    $tp = $pdo->prepare("SELECT oi.part_id, oi.part_name, SUM(oi.qty) sold, SUM(oi.price*oi.qty) revenue
                         FROM order_items oi JOIN orders o ON o.id = oi.order_id AND o.order_status <> 'cancelled'
                         WHERE o.created_at >= ? AND o.created_at <= ? GROUP BY oi.part_id ORDER BY sold DESC LIMIT 8");
    $tp->execute([$since, $until]);
    $top_parts = array_map(fn($r) => ['part_id' => $r['part_id'], 'part_name' => $r['part_name'], 'sold' => (int)$r['sold'], 'revenue' => (float)$r['revenue']], $tp->fetchAll());

    /* v5: top sellers of the period */
    $topSellers = [];
    try {
        $ts = $pdo->prepare("SELECT s.id, s.name, s.city, SUM(oi.price * oi.qty) gmv, COUNT(DISTINCT o.id) orders
                             FROM order_items oi JOIN orders o ON o.id = oi.order_id AND o.order_status <> 'cancelled'
                             JOIN sellers s ON s.id = oi.seller_id
                             WHERE o.created_at >= ? AND o.created_at <= ?
                             GROUP BY s.id ORDER BY gmv DESC LIMIT 6");
        $ts->execute([$since, $until]);
        $topSellers = $ts->fetchAll();
    } catch (Throwable $e) { /* pre-v5 DB */ }

    /* v5: previous equal-length period comparison */
    $len = $days * 86400;
    $cmp = ['revenue' => 0.0, 'orders' => 0, 'commission' => 0.0];
    try {
        $pv = $pdo->prepare("SELECT COALESCE(SUM(CASE WHEN order_status <> 'cancelled' THEN total ELSE 0 END),0) revenue, COUNT(*) orders
                             FROM orders WHERE created_at >= ? AND created_at < ?");
        $pv->execute([gmdate('Y-m-d H:i:s', $startTs - $len), $since]);
        $row = $pv->fetch();
        $cmp['revenue'] = (float)$row['revenue'];
        $cmp['orders'] = (int)$row['orders'];
        $pc = $pdo->prepare("SELECT oi.seller_id sid, SUM(oi.price * oi.qty) gross
                             FROM order_items oi JOIN orders o ON o.id = oi.order_id
                             WHERE o.created_at >= ? AND o.created_at < ? AND o.order_status <> 'cancelled'
                             GROUP BY oi.seller_id");
        $pc->execute([gmdate('Y-m-d H:i:s', $startTs - $len), $since]);
        $c2 = 0.0;
        foreach ($pc->fetchAll() as $r) {
            $sid = (string)$r['sid'];
            if (!isset($rateCache[$sid])) {
                $rateQ->execute([$sid]);
                $ov = $rateQ->fetchColumn();
                $rateCache[$sid] = ($ov !== null && $ov !== false && $ov !== '') ? (float)$ov : $defRate;
            }
            $c2 += (float)$r['gross'] * $rateCache[$sid] / 100;
        }
        $cmp['commission'] = round($c2, 2);
    } catch (Throwable $e) { /* pre-v5 DB */ }

    $rev = array_sum(array_column($series, 'revenue'));
    $ords = array_sum(array_column($series, 'orders'));
    $commTot = array_sum(array_column($series, 'commission'));
    ok_out(['days' => $days, 'from' => gmdate('Y-m-d', $startTs), 'to' => gmdate('Y-m-d', $startTs + ($days - 1) * 86400),
            'series' => $series, 'cat_mix' => $cat_mix, 'top_parts' => $top_parts, 'top_sellers' => $topSellers,
            'revenue_total' => round($rev, 2), 'orders_total' => $ords, 'commission_total' => round($commTot, 2),
            'cmp' => $cmp,
            'aov' => $ords > 0 ? round($rev / $ords, 2) : 0.0]);
}

/* ---------- GET /api/admin/orders?page=&per_page=&q=&status=&pay=&pay_status=&from=&to= ---------- */
function api_admin_orders(): void {
    require_method('GET');
    require_perm('orders.view');
    [$page, $per, $off] = page_params();
    $pdo = db();
    $w = ['1=1']; $args = [];
    if (($s = qp('status')) !== '') { $w[] = 'order_status = ?'; $args[] = $s; }
    if (($p = qp('pay')) !== '') { $w[] = 'payment_method = ?'; $args[] = $p; }
    if (($ps = qp('pay_status')) !== '') { $w[] = 'payment_status = ?'; $args[] = $ps; }
    if (($q = qp('q')) !== '') {
        /* v6: find by order number, customer name/phone OR courier tracking number */
        $w[] = '(order_no LIKE ? OR customer_name LIKE ? OR phone LIKE ? OR tracking_no LIKE ? OR EXISTS (SELECT 1 FROM order_shipments sh WHERE sh.order_id = orders.id AND (sh.tracking_no LIKE ? OR sh.courier LIKE ?)))';
        $like = "%$q%"; array_push($args, $like, $like, $like, $like, $like, $like);
    }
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

/* ---------- PUT /api/admin/orders/{id}  {order_status?, payment_status?, note?, courier?, tracking_no?} ----------
   v6 permission gates: status/tracking need dispatch; payment_status needs finance;
   v7: cancel needs finance (refund implications) — dispatch loses the right to
   cancel whole orders; order-level delivery never force-delivers parcels that
   were never dispatched, and the final order status is recomputed from the
   per-dealer shipments. */
function api_admin_order_update(string $id): void {
    require_method('PUT', 'POST');
    $me = require_perm('orders.view');
    $in = json_in();
    $pdo = db(); $now = now_utc();
    $st = $pdo->prepare('SELECT * FROM orders WHERE id = ? OR order_no = ?');
    $st->execute([(int)$id, $id]);
    $o = $st->fetch();
    if (!$o) fail('not_found', 404);
    $newStatus = $in['order_status'] ?? null;
    $newPay = $in['payment_status'] ?? null;
    if ($newStatus && !in_array($newStatus, ['placed', 'confirmed', 'packed', 'shipped', 'delivered', 'cancelled'], true)) fail('bad_status');
    if ($newPay && !in_array($newPay, ['pending', 'paid', 'failed', 'refunded'], true)) fail('bad_payment_status');
    $courier = isset($in['courier']) ? trim((string)$in['courier']) : null;
    $tracking = isset($in['tracking_no']) ? trim((string)$in['tracking_no']) : null;
    /* v6 permission gates per action */
    if ($newStatus !== null && $newStatus !== 'cancelled' && !has_perm($me, 'dispatch.tracking')) fail('forbidden', 403, ['need_perm' => 'dispatch.tracking']);
    if ($newStatus === 'cancelled' && !has_perm($me, 'finance.refund')) fail('forbidden', 403, ['need_perm' => 'finance.refund']);
    if ($newPay !== null && !has_perm($me, 'finance.paystatus')) fail('forbidden', 403, ['need_perm' => 'finance.paystatus']);
    if (($courier !== null || $tracking !== null) && !has_perm($me, 'dispatch.tracking')) fail('forbidden', 403, ['need_perm' => 'dispatch.tracking']);
    if ($newStatus === 'cancelled' && $o['order_status'] !== 'cancelled') {
        /* restore stock */
        $items = $pdo->prepare('SELECT part_id, seller_id, cond, qty FROM order_items WHERE order_id = ?');
        $items->execute([$o['id']]);
        foreach ($items->fetchAll() as $it)
            $pdo->prepare('UPDATE offers SET stock = stock + ? WHERE part_id = ? AND seller_id = ? AND cond = ?')
                ->execute([$it['qty'], $it['part_id'], $it['seller_id'], $it['cond']]);
    }
    /* v8: the order-level shortcut obeys the same dispatch rules as the queue —
       an unpaid online order must not be marked shipped/delivered */
    if (in_array($newStatus, ['shipped', 'delivered'], true)
        && (string)$o['payment_method'] !== 'cod' && (string)$o['payment_status'] !== 'paid'
        && $newPay !== 'paid')
        fail('payment_pending', 409, ['payment_status' => $o['payment_status'], 'payment_method' => $o['payment_method'],
                                      'hint' => 'online order is unpaid — mark the payment received first']);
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

    /* v5: commission engine hooks — materialize on delivery, reverse on cancel */
    try {
        if ($newStatus === 'delivered' && $o['order_status'] !== 'delivered') commission_materialize((int)$o['id']);
        if ($newStatus === 'cancelled' && $o['order_status'] !== 'cancelled') commission_reverse_order((int)$o['id'], 'order cancelled by admin');
    } catch (Throwable $e) { /* ledger must never block an order update */ }

    /* v6: mirror order-level status/tracking onto the per-dealer shipments.
       v7: "delivered" only closes parcels that actually went out — an
       awaiting/packed parcel is NEVER force-delivered; the order status is
       then recomputed from the shipments (so a partly-shipped order stays
       "shipped" instead of pretending everything arrived).
       v8: tracking lands BEFORE the shipped mirror, and only parcels that
       have a courier + AWB are dispatched — the order-level shortcut cannot
       bypass the dispatch queue's AWB rule. */
    try {
        if (($courier !== null && $courier !== '') || ($tracking !== null && $tracking !== ''))
            $pdo->prepare('UPDATE order_shipments SET courier = COALESCE(NULLIF(?, \'\'), courier), tracking_no = COALESCE(NULLIF(?, \'\'), tracking_no), updated_at = ?, updated_by = ? WHERE order_id = ? AND status IN (\'awaiting\',\'packed\')')
                ->execute([$courier, $tracking, $now, $me['name'], $o['id']]);
        if ($newStatus === 'delivered')
            $pdo->prepare("UPDATE order_shipments SET status = 'delivered', delivered_at = COALESCE(delivered_at, ?), updated_at = ?, updated_by = ? WHERE order_id = ? AND status IN ('dispatched','in_transit')")
                ->execute([$now, $now, $me['name'], $o['id']]);
        elseif ($newStatus === 'shipped')
            $pdo->prepare("UPDATE order_shipments SET status = 'dispatched', dispatched_at = COALESCE(dispatched_at, ?), updated_at = ?, updated_by = ? WHERE order_id = ? AND status IN ('awaiting','packed') AND courier IS NOT NULL AND courier <> '' AND tracking_no IS NOT NULL AND tracking_no <> ''")
                ->execute([$now, $now, $me['name'], $o['id']]);
        elseif ($newStatus === 'cancelled')
            $pdo->prepare("UPDATE order_shipments SET status = 'cancelled', updated_at = ?, updated_by = ? WHERE order_id = ? AND status NOT IN ('delivered','returned')")
                ->execute([$now, $me['name'], $o['id']]);
        if ($newStatus !== null) {
            try { commission_reconcile_order((int)$o['id']); } catch (Throwable $e) {}
            try { recompute_order_status((int)$o['id']); } catch (Throwable $e) {}
            /* v7: an order-level "delivered" cannot stand while dealer parcels
               are still open — the shipment states win (close them from the
               dispatch queue instead). The row is reverted to the honest status. */
            if ($newStatus === 'delivered') {
                $openQ = $pdo->prepare("SELECT COUNT(*) FROM order_shipments WHERE order_id = ? AND status NOT IN ('delivered','cancelled','returned')");
                $openQ->execute([(int)$o['id']]);
                if ((int)$openQ->fetchColumn() > 0) {
                    $back = $o['order_status'] === 'delivered' ? 'shipped' : $o['order_status'];
                    $pdo->prepare('UPDATE orders SET order_status = ?, updated_at = ? WHERE id = ?')->execute([$back, $now, $o['id']]);
                    $pdo->prepare('INSERT INTO order_events (order_id, status, note, created_at) VALUES (?,?,?,?)')
                        ->execute([$o['id'], $back, 'Order-level "delivered" ignored — dealer parcels still open. Use the dispatch queue to close each shipment.', $now]);
                }
            }
        }
    } catch (Throwable $e) { /* shipment mirror is best-effort */ }

    $st = $pdo->prepare('SELECT * FROM orders WHERE id = ?'); $st->execute([$o['id']]);
    ok_out(['order' => order_to_api($st->fetch())]);
}

/* ---------- GET /api/admin/products?page=&per_page=&q=&cat=&active= ---------- */
function api_admin_products(): void {
    require_method('GET');
    require_perm('catalogue.view');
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
    require_perm('catalogue.edit');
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
    require_perm('catalogue.edit');
    db()->prepare('UPDATE parts SET is_active = 0 WHERE id = ?')->execute([$id]);
    admin_log('product_deactivate', 'part', $id);
    ok_out(['id' => $id, 'deactivated' => true]);
}

/* ---------- GET /api/admin/offers?part_id=&flagged=1 — offers of one product ---------- */
function api_admin_offers_list(): void {
    require_method('GET');
    require_perm('catalogue.view');
    $pid = qp('part_id');
    $flagged = qp('flagged') === '1';
    if ($pid === '' && !$flagged) fail('part_id_required');
    $w = ['1=1']; $args = [];
    if ($pid !== '') { $w[] = 'o.part_id = ?'; $args[] = $pid; }
    if ($flagged) $w[] = 'o.flagged = 1';
    $st = db()->prepare('SELECT o.*, p.name AS part_name, s.name AS seller_name FROM offers o
                         LEFT JOIN sellers s ON s.id = o.seller_id
                         LEFT JOIN parts p ON p.id = o.part_id
                         WHERE ' . implode(' AND ', $w) . ' ORDER BY o.price');
    $st->execute($args);
    ok_out(['offers' => $st->fetchAll()]);
}

/* ---------- PUT/POST /api/admin/offers  {part_id, seller_id, cond, price, stock, eta, wty, preorder} ---------- */
function api_admin_offer_save(): void {
    require_method('POST', 'PUT');
    require_perm('catalogue.edit');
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
        $flagReason = gouge_check_offer($part, $seller, $cond);
        admin_log('offer_update', 'part', $part, "$seller/$cond price=" . ($in['price'] ?? '') . " stock=" . ($in['stock'] ?? ''));
        ok_out(['updated' => true, 'flagged' => $flagReason !== null, 'flag_reason' => $flagReason]);
    } else {
        $pdo->prepare('INSERT INTO offers (part_id, seller_id, cond, price, stock, eta, wty, preorder) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([$part, $seller, $cond, (float)($in['price'] ?? 0), (int)($in['stock'] ?? 0), (int)($in['eta'] ?? 3),
                       (string)($in['wty'] ?? ''), (int)!empty($in['preorder'])]);
        $flagReason = gouge_check_offer($part, $seller, $cond);
        admin_log('offer_create', 'part', $part, "$seller/$cond price=" . ($in['price'] ?? ''));
        ok_out(['created' => true, 'flagged' => $flagReason !== null, 'flag_reason' => $flagReason]);
    }
}

/* ---------- DELETE /api/admin/offers?part_id=&seller_id=&cond= ---------- */
function api_admin_offer_delete(): void {
    require_method('DELETE');
    require_perm('catalogue.edit');
    $part = qp('part_id'); $seller = qp('seller_id'); $cond = qp('cond');
    if (!$part || !$seller || !$cond) fail('bad_request');
    $n = db()->prepare('DELETE FROM offers WHERE part_id = ? AND seller_id = ? AND cond = ?');
    $n->execute([$part, $seller, $cond]);
    admin_log('offer_delete', 'part', $part, "$seller/$cond");
    ok_out(['deleted' => (bool)$n->rowCount()]);
}

/* ---------- GET /api/admin/sellers — with marketplace stats (v5: KYC, dues) ---------- */
function api_admin_sellers(): void {
    require_method('GET');
    require_perm('governance.manage');   /* v7: owner-only surface (was: any staff) */
    $rows = db()->query('SELECT s.*,
                         (SELECT COUNT(*) FROM offers o WHERE o.seller_id = s.id) AS offers_count,
                         (SELECT COUNT(DISTINCT o.part_id) FROM offers o WHERE o.seller_id = s.id) AS parts_count,
                         (SELECT COALESCE(SUM(oi.price * oi.qty),0) FROM order_items oi WHERE oi.seller_id = s.id) AS revenue
                         FROM sellers s ORDER BY s.name')->fetchAll();
    /* v5: open returns + accrued dues (tolerant of pre-upgrade DBs) */
    $pdo = db();
    $retQ = null; $dueQ = null;
    try {
        $retQ = $pdo->prepare("SELECT COUNT(*) FROM dealer_returns WHERE seller_id = ? AND status IN ('requested','approved','received')");
        $dueQ = $pdo->prepare("SELECT COALESCE(SUM(net),0) FROM commission_ledger WHERE seller_id = ? AND status = 'accrued'");
    } catch (Throwable $e) {}
    foreach ($rows as &$s) {
        $s['returns_open'] = 0; $s['ledger_due'] = 0.0;
        if ($retQ) { $retQ->execute([$s['id']]); $s['returns_open'] = (int)$retQ->fetchColumn(); }
        if ($dueQ) { $dueQ->execute([$s['id']]); $s['ledger_due'] = round((float)$dueQ->fetchColumn(), 2); }
    }
    unset($s);
    ok_out(['sellers' => $rows]);
}

/* ---------- POST /api/admin/sellers — create/update full seller ---------- */
function api_admin_seller_save(): void {
    require_method('POST', 'PUT');
    require_perm('governance.manage');   /* v7: owner-only surface (was: any staff) */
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
    require_perm('governance.manage');   /* v7: owner-only surface (was: any staff) */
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
    require_perm('governance.manage');   /* v7: owner-only surface (was: any staff) */
    ok_out(['coupons' => db()->query('SELECT * FROM coupons ORDER BY code')->fetchAll()]);
}

/* ---------- POST/PUT /api/admin/coupons (create or update by code) ---------- */
function api_admin_coupon_save(): void {
    require_method('POST', 'PUT');
    require_perm('governance.manage');   /* v7: owner-only surface (was: any staff) */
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
    require_perm('customers.view');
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
    require_perm('customers.view');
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
    require_perm('customers.view');   /* v7: support owns customer contact */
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

/* ---------- GET/PUT /api/admin/settings — fee & store settings (v5: economics) ---------- */
const ADMIN_SETTINGS_KEYS = ['shipping_flat', 'shipping_free_above', 'bulky_fee', 'remote_fee', 'cod_enabled', 'support_phone', 'support_email', 'store_notice',
                             'commission_pct', 'gateway_fee_pct', 'cod_flag_above', 'velocity_orders', 'gouge_multiple',
                             'pay_when_gateway_down'];   /* v7: allow|deny — COD fallback when the gateway is unreachable */
function api_admin_settings(): void {
    require_method('GET', 'PUT', 'POST');
    require_perm('settings.manage');   /* v7: store economics is owner-only (was: any staff) */
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $out = [];
        foreach (ADMIN_SETTINGS_KEYS as $k)
            $out[$k] = setting($k, (string)($GLOBALS['SH_CFG']['store'][$k] ?? $GLOBALS['SH_CFG'][$k] ?? ($k === 'cod_enabled' ? '1' : '')));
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
    require_perm('governance.manage');   /* v7: owner-only surface (was: any staff) */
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
    require_perm('orders.view');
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
    } elseif ($type === 'commission') {
        /* v5: commission ledger export */
        fputcsv($out, ['ledger_id', 'seller_id', 'seller_name', 'order_no', 'kind', 'gross', 'rate_pct', 'commission', 'gateway_fee', 'net', 'status', 'payout_id', 'created_at', 'paid_at']);
        $st = $pdo->query('SELECT l.*, s.name seller_name FROM commission_ledger l LEFT JOIN sellers s ON s.id = l.seller_id ORDER BY l.id DESC LIMIT 5000');
        foreach ($st->fetchAll() as $l)
            fputcsv($out, [$l['id'], $l['seller_id'], $l['seller_name'], $l['order_no'], $l['kind'], $l['gross'], $l['rate'], $l['commission'], $l['gateway'], $l['net'], $l['status'], $l['payout_id'], $l['created_at'], $l['paid_at']]);
    } elseif ($type === 'payouts') {
        /* v5: payout runs export */
        fputcsv($out, ['payout_no', 'seller_id', 'seller_name', 'items', 'gross', 'commission', 'gateway_fee', 'net', 'utr', 'status', 'created_at', 'paid_at']);
        $st = $pdo->query('SELECT p.*, s.name seller_name FROM payouts p LEFT JOIN sellers s ON s.id = p.seller_id ORDER BY p.id DESC LIMIT 5000');
        foreach ($st->fetchAll() as $p)
            fputcsv($out, [$p['payout_no'], $p['seller_id'], $p['seller_name'], (int)$p['items'], $p['gross'], $p['commission'], $p['gateway'], $p['net'], $p['utr'], $p['status'], $p['created_at'], $p['paid_at']]);
    } elseif ($type === 'returns') {
        /* v5: returns / RTO export */
        fputcsv($out, ['id', 'order_no', 'seller_id', 'seller_name', 'customer', 'part_id', 'part_name', 'qty', 'amount', 'kind', 'reason', 'status', 'refund', 'created_at', 'resolved_at']);
        $st = $pdo->query('SELECT r.*, s.name seller_name FROM dealer_returns r LEFT JOIN sellers s ON s.id = r.seller_id ORDER BY r.id DESC LIMIT 5000');
        foreach ($st->fetchAll() as $r)
            fputcsv($out, [$r['id'], $r['order_no'], $r['seller_id'], $r['seller_name'], $r['customer_name'], $r['part_id'], $r['part_name'], (int)$r['qty'], $r['amount'], $r['kind'], $r['reason'], $r['status'], $r['refund'], $r['created_at'], $r['resolved_at']]);
    } else {
        fputcsv($out, ['error']); fclose($out); exit;
    }
    fclose($out);
    exit;
}

/* ---------- GET /api/admin/imgs — image library for the picker ---------- */
function api_admin_imgs(): void {
    require_method('GET');
    require_perm('catalogue.edit');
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

/* =====================================================================
   v5 — MARKETPLACE OPERATIONS ENDPOINTS
   returns arbitration · moderation · risk · payouts & commission ·
   seller KYC/suspension · announcements
   ===================================================================== */

/* recompute a part's public rating aggregate from VISIBLE reviews only */
function recompute_part_rating(string $pid): void {
    try {
        $pdo = db();
        $avg = (float)qval($pdo, "SELECT COALESCE(AVG(rating),4.5) FROM part_reviews WHERE part_id = ? AND status = 'visible'", [$pid]);
        $cnt = (int)qval($pdo, "SELECT COUNT(*) FROM part_reviews WHERE part_id = ? AND status = 'visible'", [$pid]);
        $pdo->prepare('UPDATE parts SET rating = ?, rc = ? WHERE id = ?')->execute([round($avg, 1), $cnt, $pid]);
    } catch (Throwable $e) { /* never block moderation */ }
}

/* ---------- GET /api/admin/returns?status=&kind=&seller=&q=&page= ---------- */
function api_admin_returns(): void {
    require_method('GET');
    require_perm('returns.view');
    [$page, $per, $off] = page_params();
    $pdo = db();
    $w = ['1=1']; $args = [];
    if (($s = qp('status')) !== '') { $w[] = 'r.status = ?'; $args[] = $s; }
    if (($k = qp('kind')) !== '') { $w[] = 'r.kind = ?'; $args[] = $k; }
    if (($sl = qp('seller')) !== '') { $w[] = 'r.seller_id = ?'; $args[] = $sl; }
    if (($q = qp('q')) !== '') { $w[] = '(r.order_no LIKE ? OR r.customer_name LIKE ? OR r.part_name LIKE ? OR r.part_id LIKE ?)'; $like = "%$q%"; array_push($args, $like, $like, $like, $like); }
    $where = 'WHERE ' . implode(' AND ', $w);
    $total = (int)qval($pdo, "SELECT COUNT(*) FROM dealer_returns r $where", $args);
    $st = $pdo->prepare("SELECT r.*, s.name AS seller_name FROM dealer_returns r
                         LEFT JOIN sellers s ON s.id = r.seller_id
                         $where ORDER BY r.id DESC LIMIT $per OFFSET $off");
    $st->execute($args);
    $rows = $st->fetchAll();
    foreach ($rows as &$r) { $r['id'] = (int)$r['id']; $r['qty'] = (int)$r['qty']; $r['amount'] = (float)$r['amount']; $r['refund'] = $r['refund'] !== null ? (float)$r['refund'] : null; }
    unset($r);
    $open = (int)qval($pdo, "SELECT COUNT(*) FROM dealer_returns WHERE status IN ('requested','approved','received')", []);
    $openValue = (float)qval($pdo, "SELECT COALESCE(SUM(amount),0) FROM dealer_returns WHERE status IN ('requested','approved','received')", []);
    ok_out(['returns' => $rows, 'total' => $total, 'page' => $page, 'pages' => max(1, (int)ceil($total / $per)),
            'open' => $open, 'open_value' => round($openValue, 2)]);
}

/* ---------- POST /api/admin/return_action  {id, action: approve|reject|receive|refund|close, note?, refund?, refund_ref?} ----------
   Arbitration: support handles the case; ONLY finance completes a refund,
   v7: against a mandatory payment reference (Razorpay id / UTR / bank ref).
   Completing the refund marks that dealer's shipment returned, recomputes the
   order status and books the ledger adjustment. */
function api_admin_return_action(): void {
    require_method('POST');
    $me = require_admin();
    $in = json_in();
    /* v6: refund completion is a finance action; case handling is support */
    $act = (string)($in['action'] ?? '');
    if ($act === 'refund' && !has_perm($me, 'finance.refund')) fail('forbidden', 403, ['need_perm' => 'finance.refund']);
    if ($act !== 'refund' && !has_perm($me, 'returns.support')) fail('forbidden', 403, ['need_perm' => 'returns.support']);
    $pdo = db();
    $st = $pdo->prepare('SELECT r.*, s.name AS seller_name FROM dealer_returns r LEFT JOIN sellers s ON s.id = r.seller_id WHERE r.id = ?');
    $st->execute([(int)($in['id'] ?? 0)]);
    $r = $st->fetch();
    if (!$r) fail('not_found', 404);
    $action = (string)($in['action'] ?? '');
    $note = trim((string)($in['note'] ?? ''));
    $now = now_utc();
    $map = ['approve' => 'approved', 'reject' => 'rejected', 'receive' => 'received', 'refund' => 'refunded', 'close' => 'closed'];
    if (!isset($map[$action])) fail('bad_action', 422);
    $terminal = ['refunded', 'rejected', 'closed'];
    if (in_array($r['status'], $terminal, true)) fail('already_resolved', 409);
    if ($r['status'] === 'requested' && in_array($action, ['receive', 'refund', 'close'], true) && $note === '') fail('note_required_for_forced_transition', 422);

    if ($action === 'refund') {
        /* v8: finance confirms the refund against a payment reference — the
           Razorpay refund id (rfn_…) or the bank UTR of the reconciled
           transfer. Everything below is ATOMIC: if any write fails the case
           rolls back to its pending state and the customer never sees
           "refunded" for a refund that was not recorded. */
        $refundRef = preg_replace('/[^A-Za-z0-9\-_\.]/', '', strtoupper(trim((string)($in['refund_ref'] ?? ''))));
        if ($refundRef === '') fail('refund_ref_required', 422, ['hint' => 'Razorpay refund id (rfn_…) / payment id, or the bank UTR of the transfer']);
        if (mb_strlen($refundRef) > 80) fail('refund_ref_too_long', 422);
        $refund = isset($in['refund']) && (float)$in['refund'] > 0 ? round((float)$in['refund'], 2) : round((float)$r['amount'], 2);
        /* the refund must match the case: positive and never more than the case value */
        if ($refund <= 0) fail('bad_refund_amount', 422);
        if ($refund > round((float)$r['amount'], 2) + 0.005) fail('refund_exceeds_case', 422, ['case_amount' => (float)$r['amount']]);
        /* and the original payment must have been received — you cannot refund
           money that was never captured (online: Razorpay capture; COD: cash
           collected on delivery and reconciled by finance) */
        $ordQ = $pdo->prepare('SELECT payment_method, payment_status, razorpay_payment_id FROM orders WHERE id = ?');
        $ordQ->execute([(int)$r['order_id']]);
        $ord = $ordQ->fetch();
        if ($ord && (string)$ord['payment_status'] !== 'paid')
            fail('order_not_paid', 409, ['payment_status' => $ord['payment_status'],
                                         'hint' => 'mark the payment received first — a refund may only leave against captured money']);

        $hasRefCol = true;
        $pdo->beginTransaction();
        try {
            try { $pdo->prepare("UPDATE dealer_returns SET status = 'refunded', refund = ?, refund_ref = ?, comment = COALESCE(NULLIF(?, ''), comment), resolved_at = ? WHERE id = ?")
                    ->execute([$refund, $refundRef, $note, $now, $r['id']]); }
            catch (Throwable $e) { $hasRefCol = false; $pdo->prepare("UPDATE dealer_returns SET status = 'refunded', refund = ?, comment = COALESCE(NULLIF(?, ''), comment), resolved_at = ? WHERE id = ?")
                    ->execute([$refund, $note, $now, $r['id']]); }
            $r['refund'] = $refund;
            commission_return_adjust($r);        /* v8: tied, deduped, sized */
            /* v7.1: was the dealer's WHOLE parcel returned, or does the customer
               keep part of it? A partial keep must NOT mark the shipment returned
               and must NOT reverse the dealer's earned commission — the clawback
               already recovers only the refunded item, so the dealer keeps
               exactly the retained item's earnings. */
            $parcelQ = $pdo->prepare('SELECT COALESCE(SUM(price * qty), 0) FROM order_items WHERE order_id = ? AND seller_id = ?');
            $parcelQ->execute([(int)$r['order_id'], (string)$r['seller_id']]);
            $parcelGross = (float)$parcelQ->fetchColumn();
            $refQ = $pdo->prepare("SELECT COALESCE(SUM(COALESCE(refund, amount)), 0) FROM dealer_returns WHERE order_id = ? AND seller_id = ? AND status = 'refunded'");
            $refQ->execute([(int)$r['order_id'], (string)$r['seller_id']]);
            $refundedSum = (float)$refQ->fetchColumn();
            $fullReturn = $parcelGross > 0 && $refundedSum + 0.005 >= $parcelGross;
            if ($fullReturn) {
                /* the whole parcel goes back — link the case, recompute the order
                   from per-dealer shipments and reverse any not-yet-paid commission */
                try {
                    $pdo->prepare("UPDATE order_shipments SET status = 'returned', return_id = ?, updated_at = ?, updated_by = ? WHERE order_id = ? AND seller_id = ? AND status NOT IN ('returned','cancelled')")
                        ->execute([(int)$r['id'], $now, $me['name'], (int)$r['order_id'], (string)$r['seller_id']]);
                } catch (Throwable $e) { /* pre-v7 column */ }
                commission_reconcile_order((int)$r['order_id']);
                recompute_order_status((int)$r['order_id']);
            } else {
                /* partial keep: shipment stays delivered, commission stays earned;
                   the ledger needs no reconcile (nothing about the parcel changed) */
                recompute_order_status((int)$r['order_id']);
            }
            $refSuffix = $hasRefCol ? ' · ref ' . $refundRef : '';
            $pdo->prepare('INSERT INTO order_events (order_id, status, note, created_at) VALUES (?,?,?,?)')
                ->execute([$r['order_id'], 'refund', 'Refund ₹' . number_format($refund, 0) . ' confirmed by finance' . $refSuffix
                           . ($fullReturn ? ' — parcel fully returned' : ' — partial refund, customer keeps the remaining item(s)') . ($note ? ' — ' . $note : ''), $now]);
            $pdo->prepare('INSERT INTO return_events (return_id, actor_kind, actor, kind, body, created_at) VALUES (?,?,?,?,?,?)')
                ->execute([$r['id'], 'admin', $me['name'], 'status',
                           'Platform refund — ₹' . number_format($refund, 0) . ' confirmed against payment ref ' . $refundRef . ($note ? ' — ' . $note : ''), $now]);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            fail('refund_failed', 500, ['hint' => 'case left pending; nothing was booked', 'message' => $e->getMessage()]);
        }
        dealer_notify((string)$r['seller_id'], 'return', 'Return refunded: ' . $r['order_no'],
            'Finance confirmed a ₹' . number_format($refund, 0) . ' refund for ' . $r['part_name'] . ' (ref ' . $refundRef . '). '
            . ($fullReturn ? 'The parcel is closed as returned.' : 'Adjustment booked against your next payout; you keep the earnings on the retained item(s).'), '#/returns');
    } else {
        $sets = ['status = ?', 'resolved_at = ?'];
        $args = [$map[$action], in_array($map[$action], $terminal, true) ? $now : null];
        if ($note !== '') { $sets[] = 'comment = COALESCE(?, comment)'; $args[] = '[' . $map[$action] . '] ' . $note; }
        $args[] = $r['id'];
        $pdo->prepare('UPDATE dealer_returns SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($args);
        dealer_notify((string)$r['seller_id'], 'return', 'Return ' . $map[$action] . ': ' . $r['order_no'],
            'Admin arbitration on ' . $r['part_name'] . ($note ? ' — ' . $note : ''), '#/returns');
    }
    /* v6: arbitration lands in the shared case timeline (refund already wrote
       its reference-carrying entry inside the transaction above) */
    if ($action !== 'refund') {
        try {
            $pdo->prepare('INSERT INTO return_events (return_id, actor_kind, actor, kind, body, created_at) VALUES (?,?,?,?,?,?)')
                ->execute([$r['id'], 'admin', $me['name'], 'status',
                           'Platform ' . $map[$action] . ($note ? ' — ' . $note : ''), $now]);
        } catch (Throwable $e) { /* timeline must never block arbitration */ }
    }
    admin_log('return_' . $action, 'return', (string)$r['order_no'], $r['part_name'] . ($action === 'refund' && !empty($refundRef) ? ' — ref ' . $refundRef : '') . ($note ? ' — ' . $note : ''));
    ok_out(['id' => (int)$r['id'], 'status' => $map[$action], 'refund_ref' => $action === 'refund' ? ($refundRef ?? null) : null]);
}

/* ---------- GET /api/admin/reviews?flagged=1&status=&seller=&q=&page= ---------- */
function api_admin_reviews(): void {
    require_method('GET');
    require_perm('governance.manage');   /* v7: owner-only surface (was: any staff) */
    [$page, $per, $off] = page_params();
    $pdo = db();
    $w = ['1=1']; $args = [];
    if (qp('flagged') === '1') $w[] = 'r.flagged = 1';
    if (($s = qp('status')) !== '') { $w[] = 'r.status = ?'; $args[] = $s; }
    if (($sl = qp('seller')) !== '') { $w[] = 'r.seller_id = ?'; $args[] = $sl; }
    if (($q = qp('q')) !== '') { $w[] = '(r.body LIKE ? OR r.title LIKE ? OR r.author LIKE ? OR r.part_id LIKE ?)'; $like = "%$q%"; array_push($args, $like, $like, $like, $like); }
    $where = 'WHERE ' . implode(' AND ', $w);
    $total = (int)qval($pdo, "SELECT COUNT(*) FROM part_reviews r $where", $args);
    $st = $pdo->prepare("SELECT r.*, p.name AS part_name, s.name AS seller_name FROM part_reviews r
                         LEFT JOIN parts p ON p.id = r.part_id
                         LEFT JOIN sellers s ON s.id = r.seller_id
                         $where ORDER BY r.flagged DESC, r.id DESC LIMIT $per OFFSET $off");
    $st->execute($args);
    ok_out(['reviews' => $st->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => max(1, (int)ceil($total / $per)),
            'flagged' => (int)qval($pdo, 'SELECT COUNT(*) FROM part_reviews WHERE flagged = 1', [])]);
}

/* ---------- POST /api/admin/review_moderate  {id, action: hide|restore|flag|unflag|delete, reason?} ---------- */
function api_admin_review_moderate(): void {
    require_method('POST');
    require_perm('governance.manage');   /* v7: owner-only surface (was: any staff) */
    $in = json_in();
    $pdo = db();
    $st = $pdo->prepare('SELECT * FROM part_reviews WHERE id = ?');
    $st->execute([(int)($in['id'] ?? 0)]);
    $r = $st->fetch();
    if (!$r) fail('not_found', 404);
    $action = (string)($in['action'] ?? '');
    $reason = trim((string)($in['reason'] ?? ''));
    if ($action === 'hide') {
        $pdo->prepare("UPDATE part_reviews SET status = 'hidden', flagged = 0, flag_reason = NULL WHERE id = ?")->execute([$r['id']]);
        recompute_part_rating((string)$r['part_id']);
    } elseif ($action === 'restore') {
        $pdo->prepare("UPDATE part_reviews SET status = 'visible', flagged = 0, flag_reason = NULL WHERE id = ?")->execute([$r['id']]);
        recompute_part_rating((string)$r['part_id']);
    } elseif ($action === 'delete') {
        $pdo->prepare('DELETE FROM part_reviews WHERE id = ?')->execute([$r['id']]);
        recompute_part_rating((string)$r['part_id']);
    } elseif ($action === 'flag') {
        if ($reason === '') fail('reason_required', 422);
        $pdo->prepare('UPDATE part_reviews SET flagged = 1, flag_reason = ? WHERE id = ?')->execute([$reason, $r['id']]);
    } elseif ($action === 'unflag') {
        $pdo->prepare('UPDATE part_reviews SET flagged = 0, flag_reason = NULL WHERE id = ?')->execute([$r['id']]);
    } else fail('bad_action', 422);
    admin_log('review_' . $action, 'review', (string)$r['id'], $r['part_id'] . ($reason ? ' — ' . $reason : ''));
    ok_out(['id' => (int)$r['id'], 'action' => $action]);
}

/* ---------- GET /api/admin/qa?flagged=1&pending=1&seller=&q=&page= ---------- */
function api_admin_qa(): void {
    require_method('GET');
    require_perm('governance.manage');   /* v7: owner-only surface (was: any staff) */
    [$page, $per, $off] = page_params();
    $pdo = db();
    $w = ['1=1']; $args = [];
    if (qp('flagged') === '1') $w[] = 'q.flagged = 1';
    if (qp('pending') === '1') $w[] = 'q.answer IS NULL';
    if (($sl = qp('seller')) !== '') { $w[] = 'q.seller_id = ?'; $args[] = $sl; }
    if (($q = qp('q')) !== '') { $w[] = '(q.question LIKE ? OR q.author LIKE ? OR q.part_id LIKE ?)'; $like = "%$q%"; array_push($args, $like, $like, $like); }
    $where = 'WHERE ' . implode(' AND ', $w);
    $total = (int)qval($pdo, "SELECT COUNT(*) FROM part_qa q $where", $args);
    $st = $pdo->prepare("SELECT q.*, p.name AS part_name, s.name AS seller_name FROM part_qa q
                         LEFT JOIN parts p ON p.id = q.part_id
                         LEFT JOIN sellers s ON s.id = q.seller_id
                         $where ORDER BY q.flagged DESC, q.id DESC LIMIT $per OFFSET $off");
    $st->execute($args);
    ok_out(['qa' => $st->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => max(1, (int)ceil($total / $per)),
            'flagged' => (int)qval($pdo, 'SELECT COUNT(*) FROM part_qa WHERE flagged = 1', [])]);
}

/* ---------- POST /api/admin/qa_moderate  {id, action: remove|flag|unflag, reason?} ---------- */
function api_admin_qa_moderate(): void {
    require_method('POST');
    require_perm('governance.manage');   /* v7: owner-only surface (was: any staff) */
    $in = json_in();
    $pdo = db();
    $st = $pdo->prepare('SELECT * FROM part_qa WHERE id = ?');
    $st->execute([(int)($in['id'] ?? 0)]);
    $q = $st->fetch();
    if (!$q) fail('not_found', 404);
    $action = (string)($in['action'] ?? '');
    $reason = trim((string)($in['reason'] ?? ''));
    if ($action === 'remove') {
        $pdo->prepare('DELETE FROM part_qa WHERE id = ?')->execute([$q['id']]);
    } elseif ($action === 'flag') {
        if ($reason === '') fail('reason_required', 422);
        $pdo->prepare('UPDATE part_qa SET flagged = 1, flag_reason = ? WHERE id = ?')->execute([$reason, $q['id']]);
    } elseif ($action === 'unflag') {
        $pdo->prepare('UPDATE part_qa SET flagged = 0, flag_reason = NULL WHERE id = ?')->execute([$q['id']]);
    } else fail('bad_action', 422);
    admin_log('qa_' . $action, 'qa', (string)$q['id'], $q['part_id'] . ($reason ? ' — ' . $reason : ''));
    ok_out(['id' => (int)$q['id'], 'action' => $action]);
}

/* ---------- POST /api/admin/offer_moderate  {part_id, seller_id, cond, action: flag|unflag, reason?} ---------- */
function api_admin_offer_moderate(): void {
    require_method('POST');
    require_perm('governance.manage');   /* v7: owner-only surface (was: any staff) */
    $in = json_in();
    $pdo = db();
    $part = (string)($in['part_id'] ?? ''); $seller = (string)($in['seller_id'] ?? ''); $cond = (string)($in['cond'] ?? '');
    $action = (string)($in['action'] ?? '');
    if (!$part || !$seller || !$cond) fail('bad_request');
    $st = $pdo->prepare('SELECT * FROM offers WHERE part_id = ? AND seller_id = ? AND cond = ?');
    $st->execute([$part, $seller, $cond]);
    if (!$st->fetch()) fail('not_found', 404);
    if ($action === 'flag') {
        $reason = trim((string)($in['reason'] ?? ''));
        if ($reason === '') fail('reason_required', 422);
        $pdo->prepare('UPDATE offers SET flagged = 1, flag_reason = ? WHERE part_id = ? AND seller_id = ? AND cond = ?')
            ->execute([$reason, $part, $seller, $cond]);
        risk_flag_add('offer', "$part/$seller/$cond", $reason, 'medium', $seller, 'admin');
    } elseif ($action === 'unflag') {
        $pdo->prepare('UPDATE offers SET flagged = 0, flag_reason = NULL WHERE part_id = ? AND seller_id = ? AND cond = ?')
            ->execute([$part, $seller, $cond]);
        $pdo->prepare("UPDATE risk_flags SET status = 'dismissed', resolved_at = ? WHERE kind = 'offer' AND entity_id = ? AND status IN ('open','reviewing')")
            ->execute([now_utc(), "$part/$seller/$cond"]);
    } else fail('bad_action', 422);
    admin_log('offer_' . $action, 'part', $part, "$seller/$cond");
    ok_out(['action' => $action]);
}

/* ---------- GET /api/admin/risk?status=&severity=&kind=&page= ---------- */
function api_admin_risk(): void {
    require_method('GET');
    require_perm('governance.manage');   /* v7: owner-only surface (was: any staff) */
    [$page, $per, $off] = page_params();
    $pdo = db();
    $w = ['1=1']; $args = [];
    if (($s = qp('status')) !== '') { $w[] = 'f.status = ?'; $args[] = $s; }
    if (($sv = qp('severity')) !== '') { $w[] = 'f.severity = ?'; $args[] = $sv; }
    if (($k = qp('kind')) !== '') { $w[] = 'f.kind = ?'; $args[] = $k; }
    $where = 'WHERE ' . implode(' AND ', $w);
    $total = (int)qval($pdo, "SELECT COUNT(*) FROM risk_flags f $where", $args);
    $st = $pdo->prepare("SELECT f.*, s.name AS seller_name FROM risk_flags f
                         LEFT JOIN sellers s ON s.id = f.seller_id
                         $where ORDER BY CASE f.status WHEN 'open' THEN 0 WHEN 'reviewing' THEN 1 ELSE 2 END, f.id DESC LIMIT $per OFFSET $off");
    $st->execute($args);
    $counts = [];
    foreach ($pdo->query("SELECT status, COUNT(*) n FROM risk_flags GROUP BY status") as $c) $counts[$c['status']] = (int)$c['n'];
    ok_out(['flags' => $st->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => max(1, (int)ceil($total / $per)), 'counts' => $counts]);
}

/* ---------- POST /api/admin/risk_flag  {kind, entity_id, reason, severity?, seller_id?} — manual flag ---------- */
function api_admin_risk_flag(): void {
    require_method('POST');
    require_perm('governance.manage');   /* v7: owner-only surface (was: any staff) */
    $in = json_in();
    $kind = (string)($in['kind'] ?? '');
    $entity = trim((string)($in['entity_id'] ?? ''));
    $reason = trim((string)($in['reason'] ?? ''));
    if (!in_array($kind, ['order', 'seller', 'customer', 'review', 'part', 'offer'], true)) fail('bad_kind', 422);
    if ($entity === '' || mb_strlen($reason) < 3) fail('bad_request', 422);
    $id = risk_flag_add($kind, $entity, $reason, (string)($in['severity'] ?? 'medium'), $in['seller_id'] ?? null, 'admin');
    if (!$id) fail('flag_exists', 409);
    admin_log('risk_flag', 'risk', $kind . ':' . $entity, $reason);
    ok_out(['id' => $id]);
}

/* ---------- POST /api/admin/risk_action  {id, status: reviewing|dismissed|confirmed, note?} ---------- */
function api_admin_risk_action(): void {
    require_method('POST');
    require_perm('governance.manage');   /* v7: owner-only surface (was: any staff) */
    $in = json_in();
    $pdo = db();
    $st = $pdo->prepare('SELECT * FROM risk_flags WHERE id = ?');
    $st->execute([(int)($in['id'] ?? 0)]);
    $f = $st->fetch();
    if (!$f) fail('not_found', 404);
    $status = (string)($in['status'] ?? '');
    if (!in_array($status, ['reviewing', 'dismissed', 'confirmed'], true)) fail('bad_status', 422);
    $note = trim((string)($in['note'] ?? ''));
    $pdo->prepare('UPDATE risk_flags SET status = ?, note = COALESCE(NULLIF(?, \'\'), note), resolved_at = ? WHERE id = ?')
        ->execute([$status, $note, in_array($status, ['dismissed', 'confirmed'], true) ? now_utc() : null, $f['id']]);
    if ($status === 'confirmed' && $f['kind'] === 'order') {
        /* confirmed fraud on an order: leave the cancel decision to the admin,
           but annotate the order timeline so the context is never lost */
        $oid = (int)qval($pdo, 'SELECT id FROM orders WHERE order_no = ?', [$f['entity_id']]);
        if ($oid) $pdo->prepare('INSERT INTO order_events (order_id, status, note, created_at) VALUES (?,?,?,?)')
            ->execute([$oid, 'flagged', 'Risk flag #' . $f['id'] . ' confirmed: ' . $f['reason'], now_utc()]);
    }
    admin_log('risk_' . $status, 'risk', (string)$f['id'], $f['kind'] . ':' . $f['entity_id'] . ($note ? ' — ' . $note : ''));
    ok_out(['id' => (int)$f['id'], 'status' => $status]);
}

/* ---------- GET /api/admin/payouts/queue — T+7 eligible settlement per seller ---------- */
function api_admin_payout_queue(): void {
    require_method('GET');
    require_perm('finance.view');
    $pdo = db();
    $cutoff = gmdate('Y-m-d H:i:s', time() - 7 * 86400);
    $st = $pdo->prepare("SELECT l.seller_id, s.name AS seller_name, s.city, s.kyc_status, s.bank_acct, s.upi_id,
                                COUNT(*) items, SUM(l.gross) gross, SUM(l.commission) commission, SUM(l.gateway) gateway, SUM(l.net) net,
                                MIN(l.created_at) oldest
                         FROM commission_ledger l
                         JOIN sellers s ON s.id = l.seller_id
                         WHERE l.status = 'accrued' AND l.payout_id IS NULL AND l.created_at <= ?
                         GROUP BY l.seller_id, s.name, s.city, s.kyc_status, s.bank_acct, s.upi_id
                         ORDER BY net DESC");
    $st->execute([$cutoff]);
    $rows = [];
    foreach ($st->fetchAll() as $r) {
        $r['items'] = (int)$r['items'];
        foreach (['gross', 'commission', 'gateway', 'net'] as $k) $r[$k] = round((float)$r[$k], 2);
        $r['bank_ready'] = !empty($r['bank_acct']) || !empty($r['upi_id']);
        unset($r['bank_acct'], $r['upi_id']);
        $rows[] = $r;
    }
    $total = count($rows);
    $sum = 0.0;
    foreach ($rows as $r) $sum += $r['net'];
    ok_out(['queue' => $rows, 'sellers' => $total, 'total_net' => round($sum, 2), 'cutoff' => $cutoff]);
}

/* ---------- POST /api/admin/payout_create  {seller_id, ledger_ids?[]} — create a payout run ---------- */
function api_admin_payout_create(): void {
    require_method('POST');
    require_perm('finance.payout');
    $u = current_user();
    $in = json_in();
    $pdo = db();
    $sid = trim((string)($in['seller_id'] ?? ''));
    if ($sid === '') fail('seller_id_required', 422);
    $chk = $pdo->prepare('SELECT * FROM sellers WHERE id = ?'); $chk->execute([$sid]);
    if (!$chk->fetch()) fail('seller_not_found', 404);
    $cutoff = gmdate('Y-m-d H:i:s', time() - 7 * 86400);
    $st = $pdo->prepare("SELECT * FROM commission_ledger WHERE seller_id = ? AND status = 'accrued' AND payout_id IS NULL AND created_at <= ?");
    $st->execute([$sid, $cutoff]);
    $eligible = $st->fetchAll();
    if (!$eligible) fail('nothing_eligible', 422);
    $ids = array_map('intval', is_array($in['ledger_ids'] ?? null) ? $in['ledger_ids'] : []);
    if ($ids) {
        $byId = [];
        foreach ($eligible as $e) $byId[(int)$e['id']] = $e;
        $eligible = array_values(array_filter($byId, fn($e) => in_array((int)$e['id'], $ids, true)));
        if (!$eligible) fail('nothing_eligible', 422);
    }
    $gross = $comm = $gw = $net = 0.0;
    foreach ($eligible as $e) { $gross += (float)$e['gross']; $comm += (float)$e['commission']; $gw += (float)$e['gateway']; $net += (float)$e['net']; }
    $payoutNo = 'P-' . date('ymd') . '-' . strtoupper(rand_token(4));
    /* v7.1: claim the rows atomically — two concurrent payout runs (or a
       double-clicked "create") can never both grab the same settlement rows */
    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT INTO payouts (payout_no, seller_id, items, gross, commission, gateway, tcs, net, status, note, created_by, created_at) VALUES (?,?,?,?,?,?,0,?,\'processing\',?,?,?)')
            ->execute([$payoutNo, $sid, count($eligible), round($gross, 2), round($comm, 2), round($gw, 2), round($net, 2),
                       trim((string)($in['note'] ?? '')), $u['name'] ?? 'admin', now_utc()]);
        $pid = (int)$pdo->lastInsertId();
        $claim = $pdo->prepare('UPDATE commission_ledger SET payout_id = ? WHERE id = ? AND seller_id = ? AND status = \'accrued\' AND payout_id IS NULL');
        foreach ($eligible as $e) {
            $claim->execute([$pid, $e['id'], $sid]);
            if (!$claim->rowCount()) throw new RuntimeException('row_claimed_elsewhere:' . $e['id']);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        fail('payout_conflict', 409, ['hint' => 'settlement rows were claimed by another payout run; reload the queue']);
    }
    dealer_notify($sid, 'payout', 'Payout ' . $payoutNo . ' initiated',
        '₹' . number_format($net, 0) . ' for ' . count($eligible) . ' settlements is being processed.', '#/payouts');
    admin_log('payout_create', 'payout', $payoutNo, "$sid items=" . count($eligible) . " net=" . round($net, 2));
    ok_out(['payout' => ['id' => $pid, 'payout_no' => $payoutNo, 'seller_id' => $sid, 'items' => count($eligible),
                         'gross' => round($gross, 2), 'commission' => round($comm, 2), 'gateway' => round($gw, 2),
                         'net' => round($net, 2), 'status' => 'processing', 'created_at' => now_utc()]]);
}

/* ---------- GET /api/admin/payouts?status=&seller=&page= — payout runs ---------- */
function api_admin_payouts(): void {
    require_method('GET');
    require_perm('finance.view');
    [$page, $per, $off] = page_params();
    $pdo = db();
    $w = ['1=1']; $args = [];
    if (($s = qp('status')) !== '') { $w[] = 'p.status = ?'; $args[] = $s; }
    if (($sl = qp('seller')) !== '') { $w[] = 'p.seller_id = ?'; $args[] = $sl; }
    $where = 'WHERE ' . implode(' AND ', $w);
    $total = (int)qval($pdo, "SELECT COUNT(*) FROM payouts p $where", $args);
    $st = $pdo->prepare("SELECT p.*, s.name AS seller_name FROM payouts p
                         LEFT JOIN sellers s ON s.id = p.seller_id
                         $where ORDER BY p.id DESC LIMIT $per OFFSET $off");
    $st->execute($args);
    $rows = $st->fetchAll();
    foreach ($rows as &$p) { $p['id'] = (int)$p['id']; $p['items'] = (int)$p['items']; }
    unset($p);
    $sums = [];
    foreach (['processing', 'paid'] as $s) {
        $sums[$s] = round((float)qval($pdo, "SELECT COALESCE(SUM(net),0) FROM payouts WHERE status = ?", [$s]), 2);
    }
    ok_out(['payouts' => $rows, 'total' => $total, 'page' => $page, 'pages' => max(1, (int)ceil($total / $per)), 'sums' => $sums]);
}

/* ---------- POST /api/admin/payout_action  {id, action: pay|cancel, utr?, note?} ----------
   P4: 'pay' is an ATOMIC CLAIM — one transaction, row lock (SELECT ... FOR
   UPDATE) and a conditional UPDATE on status='processing'. Two admins paying
   the same payout simultaneously (or a double-click) produce exactly one
   outcome: the first flips payouts+commission_ledger together, the second
   gets 409 not_processing. Retrying after success is a clean no-op: no
   second ledger flip, no duplicate notification or audit entry. */
function api_admin_payout_action(): void {
    require_method('POST');
    require_perm('finance.payout');
    $in = json_in();
    $pdo = db();
    $action = (string)($in['action'] ?? '');
    $now = now_utc();

    if ($action === 'pay') {
        $utr = preg_replace('/[^A-Za-z0-9\-]/', '', strtoupper(trim((string)($in['utr'] ?? ''))));
        if ($utr === '') fail('utr_required', 422);
        $isSqlite = (($GLOBALS['SH_CFG']['db']['driver'] ?? 'mysql') === 'sqlite');
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare('SELECT p.*, s.name AS seller_name FROM payouts p LEFT JOIN sellers s ON s.id = p.seller_id WHERE p.id = ?' . ($isSqlite ? '' : ' FOR UPDATE'));
            $st->execute([(int)($in['id'] ?? 0)]);
            $p = $st->fetch();
            if (!$p) { $pdo->rollBack(); fail('not_found', 404); }
            if ($p['status'] !== 'processing') { $pdo->rollBack(); fail('not_processing', 409, ['status' => $p['status']]); }

            /* both flips inside the SAME transaction — all or nothing */
            $upd = $pdo->prepare("UPDATE payouts SET status = 'paid', utr = ?, note = COALESCE(NULLIF(?, ''), note), paid_at = ? WHERE id = ? AND status = 'processing'");
            $upd->execute([$utr, trim((string)($in['note'] ?? '')), $now, $p['id']]);
            if (!$upd->rowCount()) { $pdo->rollBack(); fail('not_processing', 409, ['status' => 'processing-claimed']); }
            $pdo->prepare("UPDATE commission_ledger SET status = 'paid', paid_at = ? WHERE payout_id = ? AND status <> 'paid'")
                ->execute([$now, $p['id']]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
        dealer_notify((string)$p['seller_id'], 'payout', 'Payout ' . $p['payout_no'] . ' released',
            '₹' . number_format((float)$p['net'], 0) . ' paid (UTR ' . $utr . '). It will reflect in your bank within 24-48h.', '#/payouts');
        admin_log('payout_pay', 'payout', (string)$p['payout_no'], 'UTR ' . $utr . ' ₹' . number_format((float)$p['net'], 0));
        ok_out(['id' => (int)$p['id'], 'status' => 'paid', 'utr' => $utr]);
    }

    $st = $pdo->prepare('SELECT p.*, s.name AS seller_name FROM payouts p LEFT JOIN sellers s ON s.id = p.seller_id WHERE p.id = ?');
    $st->execute([(int)($in['id'] ?? 0)]);
    $p = $st->fetch();
    if (!$p) fail('not_found', 404);
    if ($p['status'] !== 'processing') fail('not_processing', 409);

    if ($action === 'cancel') {
        $pdo->prepare("UPDATE payouts SET status = 'cancelled', note = COALESCE(NULLIF(?, ''), note) WHERE id = ?")
            ->execute([trim((string)($in['note'] ?? '')), $p['id']]);
        $pdo->prepare('UPDATE commission_ledger SET payout_id = NULL WHERE payout_id = ?')->execute([$p['id']]);
        dealer_notify((string)$p['seller_id'], 'payout', 'Payout ' . $p['payout_no'] . ' cancelled',
            'The payout run was cancelled by admin. Your settlements return to the queue.', '#/payouts');
        admin_log('payout_cancel', 'payout', (string)$p['payout_no'], (string)($in['note'] ?? ''));
        ok_out(['id' => (int)$p['id'], 'status' => 'cancelled']);
    }
    fail('bad_action', 422);
}

/* ---------- GET /api/admin/commission?month=&seller=&status=&kind=&page= — ledger browser ---------- */
function api_admin_commission(): void {
    require_method('GET');
    require_perm('finance.view');
    [$page, $per, $off] = page_params(200);
    $pdo = db();
    $w = ['1=1']; $args = [];
    $month = qp('month');
    if ($month !== '') {
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) fail('bad_month', 422);
        $w[] = "l.created_at >= ? AND l.created_at <= ?";
        array_push($args, $month . '-01 00:00:00', gmdate('Y-m-t 23:59:59', strtotime($month . '-01 UTC')));
    }
    if (($sl = qp('seller')) !== '') { $w[] = 'l.seller_id = ?'; $args[] = $sl; }
    if (($s = qp('status')) !== '') { $w[] = 'l.status = ?'; $args[] = $s; }
    if (($k = qp('kind')) !== '') { $w[] = 'l.kind = ?'; $args[] = $k; }
    $where = 'WHERE ' . implode(' AND ', $w);
    $total = (int)qval($pdo, "SELECT COUNT(*) FROM commission_ledger l $where", $args);
    $st = $pdo->prepare("SELECT l.*, s.name AS seller_name, p.payout_no FROM commission_ledger l
                         LEFT JOIN sellers s ON s.id = l.seller_id
                         LEFT JOIN payouts p ON p.id = l.payout_id
                         $where ORDER BY l.id DESC LIMIT $per OFFSET $off");
    $st->execute($args);
    $rows = $st->fetchAll();
    foreach ($rows as &$l) {
        $l['id'] = (int)$l['id']; $l['order_id'] = (int)$l['order_id'];
        /* v8: reversal linkage — which return case and which original earning */
        $l['return_id'] = isset($l['return_id']) && $l['return_id'] !== null ? (int)$l['return_id'] : null;
        $l['src_ledger_id'] = isset($l['src_ledger_id']) && $l['src_ledger_id'] !== null ? (int)$l['src_ledger_id'] : null;
    }
    unset($l);
    $sum = $pdo->prepare("SELECT COALESCE(SUM(l.gross),0) gross, COALESCE(SUM(l.commission),0) commission,
                                 COALESCE(SUM(l.gateway),0) gateway, COALESCE(SUM(l.net),0) net,
                                 COALESCE(SUM(CASE WHEN l.status = 'paid' THEN l.commission ELSE 0 END),0) commission_paid
                          FROM commission_ledger l $where");
    $sum->execute($args);
    $summary = $sum->fetch();
    foreach ($summary as &$v) $v = round((float)$v, 2);
    unset($v);
    /* per-seller rollup for the scope */
    $by = $pdo->prepare("SELECT l.seller_id, s.name seller_name, COUNT(*) items, SUM(l.gross) gross, SUM(l.commission) commission, SUM(l.net) net
                         FROM commission_ledger l LEFT JOIN sellers s ON s.id = l.seller_id $where
                         GROUP BY l.seller_id, s.name ORDER BY net DESC LIMIT 50");
    $by->execute($args);
    $by_seller = [];
    foreach ($by->fetchAll() as $b) {
        $b['items'] = (int)$b['items'];
        foreach (['gross', 'commission', 'net'] as $k) $b[$k] = round((float)$b[$k], 2);
        $by_seller[] = $b;
    }
    ok_out(['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => max(1, (int)ceil($total / $per)),
            'summary' => $summary, 'by_seller' => $by_seller, 'month' => $month ?: null]);
}

/* ---------- POST /api/admin/commission_backfill — materialize ledger for delivered orders ---------- */
function api_admin_commission_backfill(): void {
    require_method('POST');
    require_perm('finance.payout');
    $pdo = db();
    $st = $pdo->query("SELECT o.id FROM orders o
                       WHERE o.order_status = 'delivered'
                         AND NOT EXISTS (SELECT 1 FROM commission_ledger l WHERE l.order_id = o.id AND l.kind = 'order')
                       ORDER BY o.id LIMIT 500");
    $created = 0;
    $evQ = $pdo->prepare("SELECT created_at FROM order_events WHERE order_id = ? AND status = 'delivered' ORDER BY id LIMIT 1");
    foreach ($st->fetchAll() as $o) {
        $evQ->execute([$o['id']]);
        $at = $evQ->fetchColumn() ?: null;
        $created += commission_materialize((int)$o['id'], $at ?: null);
    }
    admin_log('commission_backfill', 'commission', (string)$created, 'ledger rows created');
    ok_out(['created' => $created]);
}

/* ---------- GET/POST /api/admin/announcements — platform broadcast ---------- */
function api_admin_announcements(): void {
    require_method('GET', 'POST');
    require_perm('governance.manage');   /* v7: owner-only surface (was: any staff) */
    $u = current_user();
    $pdo = db();
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $rows = $pdo->query('SELECT * FROM announcements ORDER BY id DESC LIMIT 100')->fetchAll();
        /* delivered = dealer notifications carrying this title (computed in PHP: no CONCAT across drivers) */
        $nQ = $pdo->prepare('SELECT COUNT(*) FROM dealer_notifications WHERE title = ?');
        foreach ($rows as &$a) {
            $a['id'] = (int)$a['id'];
            $nQ->execute(['Announcement: ' . $a['title']]);
            $a['delivered'] = (int)$nQ->fetchColumn();
        }
        unset($a);
        ok_out(['announcements' => $rows]);
    }
    $in = json_in();
    /* toggle an existing announcement */
    if (!empty($in['id']) && (isset($in['active']) || isset($in['delete']))) {
        $st = $pdo->prepare('SELECT * FROM announcements WHERE id = ?'); $st->execute([(int)$in['id']]);
        $a = $st->fetch();
        if (!$a) fail('not_found', 404);
        if (!empty($in['delete'])) {
            $pdo->prepare('DELETE FROM announcements WHERE id = ?')->execute([$a['id']]);
            admin_log('announcement_delete', 'announcement', (string)$a['id'], $a['title']);
            ok_out(['deleted' => true]);
        }
        $pdo->prepare('UPDATE announcements SET active = ? WHERE id = ?')->execute([(int)!empty($in['active']), $a['id']]);
        admin_log('announcement_' . (!empty($in['active']) ? 'activate' : 'deactivate'), 'announcement', (string)$a['id'], $a['title']);
        ok_out(['id' => (int)$a['id'], 'active' => (int)!empty($in['active'])]);
    }
    /* create + broadcast */
    $title = trim((string)($in['title'] ?? ''));
    $body = trim((string)($in['body'] ?? ''));
    $audience = in_array($in['audience'] ?? 'all', ['dealers', 'customers', 'all'], true) ? ($in['audience'] ?? 'all') : 'all';
    if (mb_strlen($title) < 3) fail('title_required', 422);
    if (mb_strlen($body) < 3) fail('body_required', 422);
    if (mb_strlen($title) > 180 || mb_strlen($body) > 2000) fail('too_long', 422);
    $expires = null;
    if (!empty($in['expires_at']) && preg_match('/^\d{4}-\d{2}-\d{2}/', (string)$in['expires_at'])) $expires = substr((string)$in['expires_at'], 0, 10) . ' 23:59:59';
    $pdo->prepare('INSERT INTO announcements (title, body, audience, active, created_by, created_at, expires_at) VALUES (?,?,?,1,?,?,?)')
        ->execute([$title, $body, $audience, $u['name'] ?? 'admin', now_utc(), $expires]);
    $aid = (int)$pdo->lastInsertId();
    /* broadcast into the dealer notification centre */
    $delivered = 0;
    if ($audience !== 'customers') {
        foreach ($pdo->query('SELECT id FROM sellers') as $s) {
            dealer_notify((string)$s['id'], 'system', 'Announcement: ' . $title, mb_substr($body, 0, 240), '#/dash');
            $delivered++;
        }
    }
    admin_log('announcement_create', 'announcement', (string)$aid, "$title (audience=$audience, dealers notified=$delivered)");
    ok_out(['id' => $aid, 'created' => true, 'audience' => $audience, 'dealers_notified' => $delivered]);
}

/* ---------- POST /api/admin/seller_kyc  {id, status: pending|verified|rejected, note?} ---------- */
function api_admin_seller_kyc(): void {
    require_method('POST');
    require_perm('governance.manage');   /* v7: owner-only surface (was: any staff) */
    $in = json_in();
    $pdo = db();
    $sid = trim((string)($in['id'] ?? ''));
    $status = (string)($in['status'] ?? '');
    if (!in_array($status, ['pending', 'verified', 'rejected'], true)) fail('bad_status', 422);
    $st = $pdo->prepare('SELECT * FROM sellers WHERE id = ?'); $st->execute([$sid]);
    $s = $st->fetch();
    if (!$s) fail('not_found', 404);
    $note = trim((string)($in['note'] ?? ''));
    $pdo->prepare('UPDATE sellers SET kyc_status = ?, kyc_note = ? WHERE id = ?')->execute([$status, $note ?: null, $sid]);
    /* KYC verification also lifts the storefront "verified" badge */
    if ($status === 'verified') $pdo->prepare('UPDATE sellers SET verified = 1 WHERE id = ?')->execute([$sid]);
    dealer_notify($sid, 'system',
        $status === 'verified' ? 'KYC verified' : ($status === 'rejected' ? 'KYC rejected' : 'KYC reset to pending'),
        $status === 'verified' ? 'Your business KYC is verified. Payouts are now unrestricted.'
            : ($status === 'rejected' ? 'Please correct your GST/bank details and re-submit. ' . ($note ?: '') : 'KYC re-check requested by admin.'),
        '#/store');
    admin_log('seller_kyc_' . $status, 'seller', $sid, $note);
    ok_out(['id' => $sid, 'kyc_status' => $status]);
}

/* ---------- POST /api/admin/seller_action  {id, action: suspend|activate|commission, commission_pct?} ---------- */
function api_admin_seller_action(): void {
    require_method('POST');
    require_perm('governance.manage');   /* v7: owner-only surface (was: any staff) */
    $in = json_in();
    $pdo = db();
    $sid = trim((string)($in['id'] ?? ''));
    $action = (string)($in['action'] ?? '');
    $st = $pdo->prepare('SELECT * FROM sellers WHERE id = ?'); $st->execute([$sid]);
    $s = $st->fetch();
    if (!$s) fail('not_found', 404);
    if ($action === 'suspend') {
        $pdo->prepare('UPDATE sellers SET suspended = 1 WHERE id = ?')->execute([$sid]);
        dealer_notify($sid, 'system', 'Account suspended',
            'Your seller account is suspended. Listings are hidden and orders are blocked until admin re-activation.', '#/store');
        admin_log('seller_suspend', 'seller', $sid, $s['name']);
        ok_out(['id' => $sid, 'suspended' => 1]);
    }
    if ($action === 'activate') {
        $pdo->prepare('UPDATE sellers SET suspended = 0 WHERE id = ?')->execute([$sid]);
        dealer_notify($sid, 'system', 'Account re-activated', 'Your listings are live again. Welcome back!', '#/store');
        admin_log('seller_activate', 'seller', $sid, $s['name']);
        ok_out(['id' => $sid, 'suspended' => 0]);
    }
    if ($action === 'commission') {
        $raw = $in['commission_pct'] ?? null;
        $val = ($raw === null || $raw === '' || (float)$raw < 0) ? null : min(50.0, round((float)$raw, 2));
        $pdo->prepare('UPDATE sellers SET commission_pct = ? WHERE id = ?')->execute([$val, $sid]);
        admin_log('seller_commission', 'seller', $sid, $val === null ? 'reset to platform default' : 'override ' . $val . '%');
        ok_out(['id' => $sid, 'commission_pct' => $val]);
    }
    fail('bad_action', 422);
}

/* ---------- POST /api/admin/dealer_message  {id, title, body} — direct message ---------- */
function api_admin_dealer_message(): void {
    require_method('POST');
    require_perm('governance.manage');   /* v7: owner-only surface (was: any staff) */
    $in = json_in();
    $pdo = db();
    $sid = trim((string)($in['id'] ?? ''));
    $title = trim((string)($in['title'] ?? ''));
    $body = trim((string)($in['body'] ?? ''));
    if (mb_strlen($title) < 3 || mb_strlen($body) < 3) fail('bad_request', 422);
    if (mb_strlen($title) > 150 || mb_strlen($body) > 500) fail('too_long', 422);
    $st = $pdo->prepare('SELECT id, name FROM sellers WHERE id = ?'); $st->execute([$sid]);
    if (!$st->fetch()) fail('not_found', 404);
    dealer_notify($sid, 'system', 'Message from Fixit Drive: ' . $title, $body, '#/dash');
    admin_log('dealer_message', 'seller', $sid, $title);
    ok_out(['sent' => true]);
}
