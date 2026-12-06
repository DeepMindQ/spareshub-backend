<?php
/* Auth endpoints: phone OTP login, register, email/password login, profile. */
declare(strict_types=1);

/* POST /api/auth/otp  {phone} */
function api_auth_otp(): void {
    require_method('POST');
    $in = json_in();
    $phone = preg_replace('/\D+/', '', (string)($in['phone'] ?? ''));
    if (!preg_match('/^[6-9]\d{9}$/', $phone)) fail('invalid_phone');

    $pdo = db(); $now = now_utc();
    /* rate limit: max 3 codes / 10 min per phone */
    $cutoff = gmdate('Y-m-d H:i:s', time() - 600);
    $st = $pdo->prepare('SELECT COUNT(*) FROM otp_codes WHERE dest = ? AND created_at > ?');
    $st->execute([$phone, $cutoff]);
    if ((int)$st->fetchColumn() >= 3) fail('too_many_otp', 429);

    $digits = (int)($GLOBALS['SH_CFG']['otp_digits'] ?? 4);
    $code = sprintf("%0{$digits}d", random_int(0, (10 ** $digits) - 1));
    $ttl = (int)($GLOBALS['SH_CFG']['otp_ttl_minutes'] ?? 5);
    $hash = hash('sha256', $code);
    if (($GLOBALS['SH_CFG']['db']['driver'] ?? 'mysql') === 'sqlite') {
        $pdo->prepare("INSERT INTO otp_codes (dest, code_hash, expires_at) VALUES (?,?,datetime(?, '+' || ? || ' minutes'))")
            ->execute([$phone, $hash, $now, $ttl]);
    } else {
        $pdo->prepare('INSERT INTO otp_codes (dest, code_hash, expires_at) VALUES (?,?, DATE_ADD(?, INTERVAL ? MINUTE))')
            ->execute([$phone, $hash, $now, $ttl]);
    }

    $sent = false; $debug_code = null;
    $msg = $GLOBALS['SH_CFG']['store']['name'] . ' login code: ' . $code . ' (valid ' . $ttl . ' min)';
    if (is_callable($GLOBALS['SH_CFG']['sms_sender'] ?? null)) {
        $sent = (bool)($GLOBALS['SH_CFG']['sms_sender'])($phone, $msg);
    }
    if (!$sent && !empty($GLOBALS['SH_CFG']['otp_debug'])) $debug_code = $code;
    if (!$sent && $debug_code === null) fail('sms_not_configured', 500);

    ok_out(['phone' => $phone, 'sent' => $sent, 'debug_code' => $debug_code]);
}

/* POST /api/auth/verify  {phone, code} -> {token, user} */
function api_auth_verify(): void {
    require_method('POST');
    $in = json_in();
    $phone = preg_replace('/\D+/', '', (string)($in['phone'] ?? ''));
    $code = preg_replace('/\D+/', '', (string)($in['code'] ?? ''));
    if (!$phone || !$code) fail('bad_request');

    $pdo = db(); $now = now_utc();
    $st = $pdo->prepare("SELECT * FROM otp_codes WHERE dest = ? AND used = 0 ORDER BY id DESC LIMIT 1");
    $st->execute([$phone]);
    $otp = $st->fetch();
    if (!$otp) fail('otp_not_found', 401);
    if ((int)$otp['attempts'] >= 5) fail('otp_locked', 429);
    $stU = $pdo->prepare('UPDATE otp_codes SET attempts = attempts + 1 WHERE id = ?');
    $stU->execute([$otp['id']]);
    if ($otp['expires_at'] < $now) fail('otp_expired', 401);
    if (!hash_equals($otp['code_hash'], hash('sha256', $code))) fail('otp_wrong', 401);
    $pdo->prepare('UPDATE otp_codes SET used = 1 WHERE id = ?')->execute([$otp['id']]);

    /* find or create the customer by phone */
    $st = $pdo->prepare('SELECT * FROM users WHERE phone = ?');
    $st->execute([$phone]);
    $user = $st->fetch();
    if (!$user) {
        $pdo->prepare('INSERT INTO users (name, phone) VALUES (?,?)')->execute(['Customer ' . substr($phone, -4), $phone]);
        $st->execute([$phone]);
        $user = $st->fetch();
    }
    if (!(int)$user['is_active']) fail('account_disabled', 403);
    if ((int)($user['is_blocked'] ?? 0)) fail('account_blocked', 403);
    touch_last_login($user);
    ok_out(['token' => jwt_sign(['uid' => (int)$user['id'], 'role' => $user['role']]),
            'user' => public_user($user)]);
}

/* POST /api/auth/register  {name, email, phone, password} */
function api_auth_register(): void {
    require_method('POST');
    $in = json_in();
    $name = trim((string)($in['name'] ?? ''));
    $email = strtolower(trim((string)($in['email'] ?? '')));
    $phone = preg_replace('/\D+/', '', (string)($in['phone'] ?? ''));
    $pass = (string)($in['password'] ?? '');
    if (mb_strlen($name) < 2) fail('invalid_name');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail('invalid_email');
    if (!preg_match('/^[6-9]\d{9}$/', $phone)) fail('invalid_phone');
    if (strlen($pass) < 8) fail('weak_password');

    $pdo = db();
    foreach ([['email', $email], ['phone', $phone]] as [$col, $val]) {
        $st = $pdo->prepare("SELECT id FROM users WHERE $col = ?");
        $st->execute([$val]);
        if ($st->fetch()) fail("{$col}_taken", 409);
    }
    $pdo->prepare('INSERT INTO users (name, email, phone, password_hash) VALUES (?,?,?,?)')
        ->execute([$name, $email, $phone, password_hash($pass, PASSWORD_DEFAULT)]);
    $st = $pdo->prepare('SELECT * FROM users WHERE email = ?'); $st->execute([$email]);
    $user = $st->fetch();
    ok_out(['token' => jwt_sign(['uid' => (int)$user['id'], 'role' => $user['role']]),
            'user' => public_user($user)]);
}

/* POST /api/auth/login  {login, password}  (login = email or phone) */
function api_auth_login(): void {
    require_method('POST');
    $in = json_in();
    $login = strtolower(trim((string)($in['login'] ?? '')));
    $pass = (string)($in['password'] ?? '');
    if ($login === '' || $pass === '') fail('bad_request');
    $pdo = db();
    $st = $pdo->prepare('SELECT * FROM users WHERE email = ? OR phone = ?');
    $st->execute([$login, preg_replace('/\D+/', '', $login) ?: $login]);
    $user = $st->fetch();
    if (!$user || !password_verify($pass, (string)$user['password_hash'])) fail('bad_credentials', 401);
    if (!(int)$user['is_active']) fail('account_disabled', 403);
    if ((int)($user['is_blocked'] ?? 0)) fail('account_blocked', 403);
    touch_last_login($user);
    ok_out(['token' => jwt_sign(['uid' => (int)$user['id'], 'role' => $user['role']]),
            'user' => public_user($user)]);
}

/* GET /api/me */
function api_me(): void {
    require_method('GET');
    $u = require_user();
    ok_out(['user' => public_user($u), 'orders' => user_orders((int)$u['id']),
            'addresses' => user_addresses((int)$u['id']), 'vehicles' => user_vehicles((int)$u['id'])]);
}

/* PUT /api/me  {name?, email?, password?, current_password} */
function api_me_update(): void {
    require_method('PUT', 'POST');
    $u = require_user();
    $in = json_in();
    $pdo = db();
    $name = trim((string)($in['name'] ?? $u['name']));
    $email = strtolower(trim((string)($in['email'] ?? $u['email'] ?? '')));
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) fail('invalid_email');
    $pdo->prepare('UPDATE users SET name = ?, email = ? WHERE id = ?')->execute([$name, $email ?: null, $u['id']]);
    if (!empty($in['password'])) {
        if (strlen((string)$in['password']) < 8) fail('weak_password');
        if ($u['password_hash'] && !password_verify((string)($in['current_password'] ?? ''), $u['password_hash']))
            fail('current_password_required', 403);
        $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash((string)$in['password'], PASSWORD_DEFAULT), $u['id']]);
    }
    $st = $pdo->prepare('SELECT * FROM users WHERE id = ?'); $st->execute([$u['id']]);
    ok_out(['user' => public_user($st->fetch())]);
}

function public_user(array $u): array {
    return ['id' => (int)$u['id'], 'name' => $u['name'], 'email' => $u['email'], 'phone' => $u['phone'],
            'role' => $u['role'], 'staff_role' => $u['staff_role'] ?? null];
}

function user_addresses(int $uid): array {
    try {
        $st = db()->prepare('SELECT id, name, phone, pin, addr, city, state, landmark, is_default FROM addresses WHERE user_id = ? ORDER BY is_default DESC, id');
        $st->execute([$uid]);
        $out = [];
        foreach ($st->fetchAll() as $a)
            $out[] = ['id' => (int)$a['id'], 'name' => $a['name'], 'phone' => $a['phone'], 'pin' => $a['pin'],
                      'addr' => $a['addr'], 'city' => $a['city'], 'state' => $a['state'],
                      'landmark' => $a['landmark'], 'is_default' => (bool)$a['is_default']];
        return $out;
    } catch (Throwable $e) { return []; }
}

function user_vehicles(int $uid): array {
    try {
        $st = db()->prepare('SELECT id, make, model, year, fuel, variant, vin, plate FROM customer_vehicles WHERE user_id = ? ORDER BY id');
        $st->execute([$uid]);
        $out = [];
        foreach ($st->fetchAll() as $v)
            $out[] = ['id' => (int)$v['id'], 'make' => $v['make'], 'model' => $v['model'], 'year' => (int)$v['year'],
                      'fuel' => $v['fuel'], 'variant' => $v['variant'], 'vin' => $v['vin'], 'plate' => $v['plate']];
        return $out;
    } catch (Throwable $e) { return []; }
}

function user_orders(int $uid): array {
    $pdo = db();
    $st = $pdo->prepare('SELECT * FROM orders WHERE user_id = ? ORDER BY id DESC LIMIT 50');
    $st->execute([$uid]);
    $out = [];
    foreach ($st->fetchAll() as $o) $out[] = order_to_api($o);
    return $out;
}

function order_to_api(array $o): array {
    $pdo = db();
    $st = $pdo->prepare('SELECT * FROM order_items WHERE order_id = ?');
    $st->execute([$o['id']]);
    $items = [];
    foreach ($st->fetchAll() as $it)
        $items[] = ['p' => $it['part_id'], 'name' => $it['part_name'], 'oem' => $it['oem'],
                    'q' => (int)$it['qty'], 'seller' => $it['seller_id'], 'seller_name' => $it['seller_name'],
                    'cond' => $it['cond'], 'price' => (float)$it['price']];
    $ev = $pdo->prepare('SELECT status, note, created_at FROM order_events WHERE order_id = ? ORDER BY id');
    $ev->execute([$o['id']]);
    $events = [];
    foreach ($ev->fetchAll() as $e) $events[] = ['status' => $e['status'], 'note' => $e['note'], 'at' => $e['created_at']];
    $statusMap = ['placed' => 1, 'confirmed' => 2, 'packed' => 2, 'shipped' => 3, 'delivered' => 5, 'partially_delivered' => 4, 'cancelled' => 0];
    return ['id' => $o['order_no'], 'oid' => (int)$o['id'],
            'date' => date('d M Y', strtotime($o['created_at'] . ' UTC')),
            'items' => $items, 'status' => $statusMap[$o['order_status']] ?? 1,
            'status_label' => $o['order_status'], 'payment_status' => $o['payment_status'],
            'total' => (float)$o['total'], 'subtotal' => (float)$o['subtotal'], 'discount' => (float)$o['discount'],
            'fee' => (float)$o['fee'], 'remote_fee' => (float)$o['remote_fee'],
            'coupon' => $o['coupon_code'], 'pay' => $o['payment_method'],
            'addr' => json_decode($o['addr'] ?: 'null', true), 'veh' => $o['vehicle'],
            'courier' => $o['courier'] ?? '', 'tracking_no' => $o['tracking_no'] ?? '',
            'created_raw' => $o['created_at'],
            'shipments' => shipments_to_api($o, $items),
            'events' => $events, 'pay_url' => $o['payment_status'] === 'pending' && $o['payment_method'] !== 'cod' ? 'pay' : null];
}
