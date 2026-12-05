<?php
declare(strict_types=1);
require_once __DIR__.'/inventory.php';
function ws_query(string $query, array $params = []): PDOStatement {
    $st = db()->prepare($query);
    $st->execute($params);
    return $st;
}
function ws_text(array $in, string $key, int $limit): string {
    $value = $in[$key] ?? null;
    if (!is_string($value) || trim($value) === '' || strlen($value) > $limit) fail('invalid_'.$key,422);
    return trim($value);
}
function ws_role(array $user, array $roles): void {
    if (!in_array($user['role'],$roles,true)) fail('forbidden',403);
}
function ws_staff_role(array $in): string {
    $role = $in['role'] ?? '';
    if (!in_array($role,['catalog','dispatch','finance'],true)) fail('invalid_employee_role',422);
    return $role;
}
function ws_account(array $in, string $role): int {
    $email = strtolower(ws_text($in,'email',190));
    $password = $in['password'] ?? null;
    if (!filter_var($email,FILTER_VALIDATE_EMAIL) || !is_string($password) || strlen($password)<12 || strlen($password)>72) fail('invalid_account_details',422);
    try {
        ws_query('INSERT INTO users(name,email,password_hash,role) VALUES(?,?,?,?)',
            [ws_text($in,'name',120),$email,password_hash($password,PASSWORD_DEFAULT),$role]);
    } catch (PDOException $e) {
        if ($e->getCode()==='23000') fail('account_unavailable',409);
        throw $e;
    }
    return (int)db()->lastInsertId();
}
function api_workspace(string $op): void {
    require_method($op==='overview'?'GET':'POST');
    $in = $op==='overview'?[]:json_in();
    if ($op==='apply') {
        $name=ws_text($in,'name',120); $city=ws_text($in,'city',100); $pickup=ws_text($in,'pickup',480);
        db()->beginTransaction();
        $id=ws_account($in,'dealer');
        ws_query('INSERT INTO dealer_applications(user_id,seller_id,business,city,pickup) VALUES(?,?,?,?,?)',
            [$id,'d'.bin2hex(random_bytes(8)),$name,$city,$pickup]);
        db()->commit();
        ok_out(['state'=>'pending']);
    }
    $u=require_user(); $role=$u['role'];
    ws_role($u,['admin','dealer','catalog','finance','dispatch']);
    $app=$role==='dealer'?ws_query('SELECT * FROM dealer_applications WHERE user_id=?',[$u['id']])->fetch():null;
    if (in_array($op,['inventory','request_price','request_master','review_change'],true)) inventory_change($op,$in,$u,$app);
    if ($op==='overview') {
        $out=['role'=>$role,'application'=>$app];
        if ($role==='admin') {
            $out['team']=ws_query("SELECT id,name,email,role,is_active FROM users WHERE role IN ('catalog','finance','dispatch') ORDER BY name")->fetchAll();
            $out['applications']=ws_query("SELECT * FROM dealer_applications WHERE state='pending' ORDER BY business")->fetchAll();
        }
        if (in_array($role,['admin','catalog'],true)) $out['reviews']=ws_query("SELECT r.*,a.business,p.name AS part FROM listing_reviews r JOIN dealer_applications a ON a.seller_id=r.seller_id JOIN parts p ON p.id=r.part_id WHERE r.state='pending'")->fetchAll();
        if ($app && $app['state']==='approved') {
            $out['parts']=ws_query('SELECT id,name,oem FROM parts WHERE is_active=1 ORDER BY name')->fetchAll();
            $out['reviews']=ws_query('SELECT r.*,p.name AS part FROM listing_reviews r JOIN parts p ON p.id=r.part_id WHERE seller_id=?',[$app['seller_id']])->fetchAll();
        }
        if ($role==='dispatch') $out['queue']=ws_query("SELECT order_no,order_status FROM orders WHERE payment_status='paid' AND order_status IN ('confirmed','packed') ORDER BY id DESC LIMIT 100")->fetchAll();
        if ($role==='finance') $out['payments']=ws_query("SELECT order_no,total,payment_method,payment_status FROM orders ORDER BY id DESC LIMIT 100")->fetchAll();
        ok_out($out + inventory_overview($u,$app));
    }
    if ($op==='employee' || $op==='access') {
        ws_role($u,['admin']); $next=ws_staff_role($in);
        if ($op==='employee') ok_out(['id'=>ws_account($in,$next)]);
        $id=(int)($in['id']??0);
        if (!ws_query("SELECT id FROM users WHERE id=? AND role IN ('catalog','finance','dispatch')",[$id])->fetch()) fail('employee_not_found',404);
        $active=$in['active']??null;
        if (!in_array($active,['0','1',0,1],true)) fail('invalid_access',422);
        ws_query("UPDATE users SET role=?,is_active=? WHERE id=? AND role IN ('catalog','finance','dispatch')",[$next,(int)$active,$id]);
        ok_out(['id'=>$id]);
    }
    if ($op==='dealer_review') {
        ws_role($u,['admin']); $id=(int)($in['id']??0);
        $decision=$in['decision']??'';
        if (!in_array($decision,['approved','rejected'],true)) fail('invalid_decision',422);
        db()->beginTransaction();
        if (!ws_query("UPDATE dealer_applications SET state=? WHERE user_id=? AND state='pending'",[$decision,$id])->rowCount()) {db()->rollBack();fail('already_reviewed',409);}
        if ($decision==='approved') ws_query("INSERT INTO sellers(id,name,city,verified) SELECT seller_id,business,city,1 FROM dealer_applications WHERE user_id=?",[$id]);
        db()->commit();ok_out(['state'=>$decision]);
    }
    if ($op==='submit') {
        ws_role($u,['dealer']);if (!$app || $app['state']!=='approved') fail('approval_required',403);
        $part=ws_text($in,'part_id',20);$cond=ws_text($in,'cond',10);$price=(string)($in['price']??'');
        $stock=filter_var($in['stock']??null,FILTER_VALIDATE_INT);
        if (!in_array($cond,['OEM','OES','REFA','REFB','RPR','SAL'],true) || !preg_match('/^\d{1,7}(\.\d{1,2})?$/D',$price) || (float)$price<=0 || $stock===false || $stock<1 || $stock>100000) fail('invalid_offer',422);
        if (!ws_query('SELECT id FROM parts WHERE id=? AND is_active=1',[$part])->fetch()) fail('part_unavailable',404);
        $id=bin2hex(random_bytes(16));
        ws_query('INSERT INTO listing_reviews(id,seller_id,part_id,cond,price,stock) VALUES(?,?,?,?,?,?)',[$id,$app['seller_id'],$part,$cond,$price,$stock]);
        ok_out(['id'=>$id]);
    }
    if ($op==='listing_review') {
        ws_role($u,['admin','catalog']); $id=ws_text($in,'id',32);$decision=$in['decision']??'';
        if (!in_array($decision,['approved','rejected'],true)) fail('invalid_decision',422);
        db()->beginTransaction();
        if (!ws_query("UPDATE listing_reviews SET state=?,reviewed_by=? WHERE id=? AND state='pending'",[$decision,$u['id'],$id])->rowCount()) {db()->rollBack();fail('already_reviewed',409);}
        if ($decision==='approved') {
            try {
                $added=ws_query("INSERT INTO offers(part_id,seller_id,cond,price,stock) SELECT r.part_id,r.seller_id,r.cond,r.price,r.stock FROM listing_reviews r JOIN parts p ON p.id=r.part_id AND p.is_active=1 WHERE r.id=?",[$id]);
                if (!$added->rowCount()){db()->rollBack();fail('part_unavailable',409);}
            } catch(PDOException $e) {
                db()->rollBack();if ($e->getCode()==='23000') fail('offer_already_exists',409);throw $e;
            }
        }
        db()->commit();ok_out(['state'=>$decision]);
    }
    fail('not_found',404);
}
