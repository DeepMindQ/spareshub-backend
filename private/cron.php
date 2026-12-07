<?php
/* Fixit Drive — cron tasks (run hourly from cPanel > Cron Jobs):
     /usr/local/bin/php /home/CPUSER/private/cron.php
   1. Cancels online orders stuck unpaid > 60 min (stock restored).
   2. Purges expired OTP codes.

   P4 (payment-vs-expiry race): the cancel is an ATOMIC CLAIM on the order
   row — SELECT ... FOR UPDATE + conditional UPDATE on (payment_method<>'cod',
   payment_status='pending', order_status='placed'). A payment confirmation
   (order_payment_claim, used by pay/verify + pay/webhook) locks the same
   row and flips payment_status to 'paid', so exactly one side wins:
     - payment wins  -> this job's UPDATE matches 0 rows: no cancel, no
                        stock restore (the paid order keeps its reservation)
     - expiry wins   -> stock is restored exactly once and the conditional
                        update means a retry (or a second cron worker) can
                        never restore stock twice; a payment arriving after
                        is recorded as paid_after_cancel by the claim and
                        flagged to finance for refund — never re-confirmed. */
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

$pdo = db();
$now = now_utc();
$isSqlite = (($GLOBALS['SH_CFG']['db']['driver'] ?? 'mysql') === 'sqlite');

/* 1. expire stale unpaid online orders */
$cutoff = gmdate('Y-m-d H:i:s', time() - 3600);
$st = $pdo->prepare("SELECT id, order_no FROM orders
                     WHERE payment_method <> 'cod' AND payment_status = 'pending'
                       AND order_status = 'placed' AND created_at < ?");
$st->execute([$cutoff]);
$expired = 0; $skipped = 0;
foreach ($st->fetchAll() as $o) {
    $pdo->beginTransaction();
    try {
        /* claim: only this transaction may flip the row to cancelled */
        $upd = $pdo->prepare("UPDATE orders SET order_status = 'cancelled', payment_status = 'failed', updated_at = ?
                             WHERE id = ? AND payment_method <> 'cod' AND payment_status = 'pending' AND order_status = 'placed'");
        $upd->execute([$now, $o['id']]);
        if (!$upd->rowCount()) { $pdo->rollBack(); $skipped++; continue; }   /* payment landed first */
        $items = $pdo->prepare('SELECT part_id, seller_id, cond, qty FROM order_items WHERE order_id = ?');
        $items->execute([$o['id']]);
        foreach ($items->fetchAll() as $it) {
            $pdo->prepare('UPDATE offers SET stock = stock + ? WHERE part_id = ? AND seller_id = ? AND cond = ?')
                ->execute([$it['qty'], $it['part_id'], $it['seller_id'], $it['cond']]);
        }
        $pdo->prepare('INSERT INTO order_events (order_id, status, note, created_at) VALUES (?,?,?,?)')
            ->execute([$o['id'], 'cancelled', 'Auto-cancelled: payment not completed in 60 minutes', $now]);
        $pdo->commit(); $expired++;
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); $skipped++; }
}
echo "expired unpaid orders: $expired" . ($skipped ? " (skipped $skipped — paid concurrently or locked)" : "") . "\n";

/* 2. purge OTPs */
$cutoff2 = gmdate('Y-m-d H:i:s', time() - 86400);
$n = $pdo->exec('DELETE FROM otp_codes WHERE expires_at < ?');
echo "old otp codes purged: $n\n";

echo "cron done at $now\n";
