<?php
declare(strict_types=1);

function order_shipments(int $orderId): array {
    $query = db()->prepare('SELECT seller_id, courier, tracking_no, shipped_at FROM order_shipments WHERE order_id = ? ORDER BY seller_id');
    $query->execute([$orderId]);
    return $query->fetchAll();
}

/* Acquire the order write lock before reading shipment or payment state.
   Both the admin and dealer entry points use this transaction. */
function dispatch_shipment(int $orderId, string $seller, string $courier, string $tracking): array {
    $courier = trim($courier);
    $tracking = trim($tracking);
    if (!$courier || !$tracking || mb_strlen($courier) > 60 || mb_strlen($tracking) > 60) fail('invalid_tracking', 422);
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('UPDATE orders SET id = id WHERE id = ?')->execute([$orderId]);
        $q = $pdo->prepare('SELECT * FROM orders WHERE id = ?');
        $q->execute([$orderId]);
        $order = $q->fetch();
        if (!$order) fail('not_found', 404);
        $q = $pdo->prepare('SELECT DISTINCT seller_id FROM order_items WHERE order_id = ?');
        $q->execute([$orderId]);
        $sellers = $q->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array($seller, $sellers, true)) fail('seller_not_on_order', 422);
        $existing = order_shipments($orderId);
        foreach ($existing as $row) {
            if ($row['seller_id'] !== $seller) continue;
            if ($row['courier'] !== $courier || $row['tracking_no'] !== $tracking) fail('already_shipped', 409);
            $pdo->commit();
            return ['shipped' => true, 'courier' => $courier, 'tracking_no' => $tracking, 'order_status' => $order['order_status']];
        }
        if ($order['payment_status'] !== 'paid') fail('payment_required', 409);
        if (!in_array($order['order_status'], ['placed','confirmed','packed'], true)) fail('order_not_dispatchable', 409);
        $now = now_utc();
        $pdo->prepare('INSERT INTO order_shipments (order_id,seller_id,courier,tracking_no,shipped_at) VALUES (?,?,?,?,?)')
            ->execute([$orderId,$seller,$courier,$tracking,$now]);
        $complete = count($existing) + 1 === count($sellers);
        $status = $complete ? 'shipped' : $order['order_status'];
        $pdo->prepare('UPDATE orders SET order_status = ?, updated_at = ? WHERE id = ?')->execute([$status,$now,$orderId]);
        if (count($sellers) === 1) {
            $pdo->prepare('UPDATE orders SET courier = ?, tracking_no = ? WHERE id = ?')->execute([$courier,$tracking,$orderId]);
        }
        $pdo->prepare('INSERT INTO order_events (order_id,status,note,created_at) VALUES (?,?,?,?)')
            ->execute([$orderId,$complete ? 'shipped' : 'dispatched',"Seller $seller — $courier $tracking",$now]);
        $pdo->commit();
        return ['shipped' => true, 'courier' => $courier, 'tracking_no' => $tracking, 'order_status' => $status];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function api_admin_dispatch(int $id): void {
    require_method('POST');
    require_admin('dispatch');
    $in = json_in();
    $result = dispatch_shipment($id, (string)($in['seller_id'] ?? ''), (string)($in['courier'] ?? ''), (string)($in['tracking_no'] ?? ''));
    admin_log('dispatch', 'order', (string)$id, (string)$in['seller_id']);
    ok_out($result);
}
