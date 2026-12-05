<?php
declare(strict_types=1);

function inventory_overview(array $user, $application): array {
    $reviewer = in_array($user['role'], ['admin','catalog'], true);
    if (!$reviewer && (!$application || $application['state'] !== 'approved')) return [];
    $scope = $reviewer ? '' : ' WHERE r.seller_id = ?';
    $args = $reviewer ? [] : [$application['seller_id']];
    $out['changes'] = ws_query("SELECT r.*,a.business,p.name AS offer_name FROM catalogue_requests r JOIN dealer_applications a ON a.seller_id=r.seller_id LEFT JOIN offers o ON o.id=r.offer_id LEFT JOIN parts p ON p.id=o.part_id".$scope." ORDER BY r.created_at DESC,r.id DESC", $args)->fetchAll();
    if (!$reviewer) {
        $out['inventory'] = ws_query('SELECT o.id,o.price,o.stock,o.paused,o.cond,p.name,p.oem FROM offers o JOIN parts p ON p.id=o.part_id WHERE o.seller_id=? ORDER BY p.name', $args)->fetchAll();
        $out['activity'] = ws_query('SELECT e.action,e.amount,e.created_at,p.name FROM inventory_activity e JOIN offers o ON o.id=e.offer_id JOIN parts p ON p.id=o.part_id WHERE e.seller_id=? ORDER BY e.created_at DESC,e.id DESC LIMIT 50', $args)->fetchAll();
    }
    return $out;
}

function inventory_change(string $op, array $in, array $u, $app): void {
    if ($op === 'review_change') {
        ws_role($u,['catalog','admin']);
        $id = ws_text($in,'id',32);
        $state = $in['decision'] ?? '';
        if (!in_array($state,['approved','rejected'],true)) fail('invalid_decision',422);
        db()->beginTransaction();
        $claim = ws_query("UPDATE catalogue_requests SET state=?,reviewed_by=? WHERE id=? AND state='pending'",[$state,$u['id'],$id]);
        if (!$claim->rowCount()) {db()->rollBack();fail('already_reviewed',409);}
        $r = ws_query('SELECT * FROM catalogue_requests WHERE id=?',[$id])->fetch();
        if ($state==='approved' && $r['kind']==='price') {
            $update=ws_query('UPDATE offers SET price=? WHERE id=? AND seller_id=? AND price=?',[$r['new_price'],$r['offer_id'],$r['seller_id'],$r['old_price']]);
            if (!$update->rowCount()) {db()->rollBack();fail('price_changed_review_again',409);}
        }
        if ($state==='approved' && $r['kind']==='master') {
            $part=trim((string)($in['linked_part']??''));
            if (!ws_query('SELECT id FROM parts WHERE id=? AND is_active=1',[$part])->fetch()) {db()->rollBack();fail('choose_active_master_part',422);}
            ws_query('UPDATE catalogue_requests SET linked_part=? WHERE id=?',[$part,$id]);
        }
        db()->commit();ok_out(['state'=>$state]);
    }
    ws_role($u,['dealer']);
    if (!$app || $app['state']!=='approved') fail('approval_required',403);
    $seller=$app['seller_id'];
    if ($op==='request_master') {
        $id=bin2hex(random_bytes(16));
        ws_query("INSERT INTO catalogue_requests(id,seller_id,kind,part_name,oem,fitment) VALUES(?,?,'master',?,?,?)",
            [$id,$seller,ws_text($in,'part_name',150),ws_text($in,'oem',60),ws_text($in,'fitment',240)]);
        ok_out(['id'=>$id]);
    }
    $offer=ws_query('SELECT id,price FROM offers WHERE id=? AND seller_id=?',[(int)($in['offer_id']??0),$seller])->fetch();
    if (!$offer) fail('offer_not_found',404);
    if ($op==='request_price') {
        $price=$in['price']??'';
        if (!is_scalar($price) || !preg_match('/^\d{1,7}(\.\d{1,2})?$/D',(string)$price) || (float)$price<=0 || (float)$price===(float)$offer['price']) fail('invalid_new_price',422);
        $id=bin2hex(random_bytes(16));
        ws_query("INSERT INTO catalogue_requests(id,seller_id,kind,offer_id,old_price,new_price) VALUES(?,?,'price',?,?,?)",[$id,$seller,$offer['id'],$offer['price'],$price]);
        ok_out(['id'=>$id]);
    }
    $action=$in['action']??'';
    if (!in_array($action,['replenish','pause','resume'],true)) fail('invalid_action',422);
    $qty=$action==='replenish'?filter_var($in['quantity']??null,FILTER_VALIDATE_INT):0;
    if ($action==='replenish' && ($qty===false || $qty<1 || $qty>100000)) fail('invalid_quantity',422);
    $key=ws_text($in,'request_id',32);
    if (!preg_match('/^[a-f0-9]{32}$/D',$key)) fail('invalid_request_id',422);
    db()->beginTransaction();
    try {
        ws_query('INSERT INTO inventory_activity(id,offer_id,seller_id,actor,action,amount) VALUES(?,?,?,?,?,?)',[$key,$offer['id'],$seller,$u['id'],$action,$qty]);
    } catch(PDOException $e) {
        db()->rollBack();if ($e->getCode()!=='23000') throw $e;
        $prior=ws_query('SELECT * FROM inventory_activity WHERE id=? AND seller_id=?',[$key,$seller])->fetch();
        if (!$prior || $prior['action']!==$action || (int)$prior['offer_id']!==(int)$offer['id'] || (int)$prior['amount']!==$qty) fail('request_conflict',409);
        ok_out(['saved'=>true]);
    }
    if ($action==='replenish') ws_query('UPDATE offers SET stock=stock+? WHERE id=? AND seller_id=?',[$qty,$offer['id'],$seller]);
    else ws_query('UPDATE offers SET paused=? WHERE id=? AND seller_id=?',[(int)($action==='pause'),$offer['id'],$seller]);
    db()->commit();ok_out(['saved'=>true]);
}
