<?php
/* Fixit Drive backend — bootstrap: config, DB, HTTP helpers, auth.
   Zero external dependencies; PHP 8.x + PDO (MySQL or SQLite). */
declare(strict_types=1);

if (!defined('SH_PRV')) {
    foreach ([dirname(__DIR__, 2) . '/private', dirname(__DIR__) . '/private', __DIR__] as $cand) {
        if (is_file($cand . '/config.php')) { define('SH_PRV', $cand); break; }
    }
    if (!defined('SH_PRV')) { http_response_code(500); header('Content-Type: application/json'); echo json_encode(['error' => 'private_dir_not_found']); exit; }
}

$SH_CFG = require SH_PRV . '/config.php';
$GLOBALS['SH_CFG'] = $SH_CFG;

/* ---------- errors -> JSON (API context only) ---------- */
$SH_IS_CLI = PHP_SAPI === 'cli';
/* web context: NEVER let warnings/notices corrupt a JSON response — they go to the
   server error log (cPanel > Errors) instead of the output stream */
if (!$SH_IS_CLI) { ini_set('display_errors', '0'); ini_set('log_errors', '1'); }
set_exception_handler(function (Throwable $e) use ($SH_IS_CLI) {
    if ($SH_IS_CLI) { fwrite(STDERR, 'EXCEPTION: ' . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n"); exit(1); }
    if (!headers_sent()) { http_response_code(500); header('Content-Type: application/json; charset=utf-8'); }
    echo json_encode(['error' => 'server_error', 'message' => $e->getMessage()]);
    exit;
});

/* ---------- database ---------- */
function db(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $cfg = $GLOBALS['SH_CFG']['db'];
    if (($cfg['driver'] ?? 'mysql') === 'sqlite') {
        $file = $cfg['sqlite'];
        $dir = dirname($file);
        if (!is_dir($dir)) mkdir($dir, 0775, true);
        $pdo = new PDO('sqlite:' . $file, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON');
    } else {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $cfg['host'], (int)($cfg['port'] ?? 3306), $cfg['name'], $cfg['charset'] ?? 'utf8mb4');
        $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }
    return $pdo;
}

/* ---------- HTTP helpers ---------- */
function json_out($data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function fail(string $error, int $code = 400, array $extra = []): void {
    json_out(array_merge(['ok' => false, 'error' => $error], $extra), $code);
}
function ok_out(array $data = []): void {
    json_out(array_merge(['ok' => true], $data));
}
function json_in(): array {
    $raw = file_get_contents('php://input');
    if ($raw !== null && $raw !== '') {
        $j = json_decode($raw, true);
        if (is_array($j)) return $j;
    }
    return is_array($_POST) ? $_POST : [];
}
function cors(): void {
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    $allowed = $GLOBALS['SH_CFG']['cors_origins'] ?? [];
    if ($origin && in_array($origin, $allowed, true)) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Vary: Origin');
        header('Access-Control-Allow-Headers: Content-Type, Authorization');
        header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
        header('Access-Control-Max-Age: 86400');
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') { http_response_code(204); exit; }
}
function require_method(string ...$methods): void {
    $m = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!in_array($m, $methods, true)) fail('method_not_allowed', 405);
}
function qp(string $k, string $def = ''): string {
    $v = $_GET[$k] ?? $def;
    return is_string($v) ? trim($v) : $def;
}

/* ---------- settings (key/value store) ---------- */
function setting(string $k, ?string $def = null): ?string {
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try { foreach (db()->query('SELECT k, v FROM settings') as $r) $cache[$r['k']] = $r['v']; } catch (Throwable $e) {}
    }
    return $cache[$k] ?? $def;
}
function setting_set(string $k, string $v): void {
    $st = db()->prepare('SELECT k FROM settings WHERE k = ?'); $st->execute([$k]);
    if ($st->fetch()) { db()->prepare('UPDATE settings SET v = ? WHERE k = ?')->execute([$v, $k]); }
    else { db()->prepare('INSERT INTO settings (k, v) VALUES (?, ?)')->execute([$k, $v]); }
}

/* fee helpers: DB setting wins, config.php value is the fallback */
function fee_setting(string $k): float {
    $def = (string)($GLOBALS['SH_CFG']['store'][$k] ?? 0);
    return (float)setting($k, $def);
}

/* admin activity log */
function admin_log(string $action, string $entity = '', string $entity_id = '', string $detail = ''): void {
    try {
        $u = function_exists('current_user') ? current_user() : null;
        db()->prepare('INSERT INTO admin_log (admin_id, admin_name, action, entity, entity_id, detail, created_at) VALUES (?,?,?,?,?,?,?)')
            ->execute([$u['id'] ?? null, $u['name'] ?? 'admin', $action, $entity, $entity_id, substr($detail, 0, 250), now_utc()]);
    } catch (Throwable $e) { /* logging must never break an operation */ }
}

/* ---------- JWT (HS256, no dependencies) ---------- */
function b64url(string $bin): string { return rtrim(strtr(base64_encode($bin), '+/', '-_'), '='); }
function b64url_dec(string $s): string|false {
    $pad = strlen($s) % 4; if ($pad) $s .= str_repeat('=', 4 - $pad);
    return base64_decode(strtr($s, '-_', '+/'));
}
function jwt_sign(array $claims): string {
    $secret = $GLOBALS['SH_CFG']['jwt_secret'];
    $claims['iat'] = time();
    $claims['exp'] = time() + 60 * 60 * 24 * 30;   // 30 days
    $head = b64url(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
    $body = b64url(json_encode($claims));
    $sig  = b64url(hash_hmac('sha256', "$head.$body", $secret, true));
    return "$head.$body.$sig";
}
function jwt_verify(?string $tok): ?array {
    if (!$tok) return null;
    $parts = explode('.', $tok);
    if (count($parts) !== 3) return null;
    [$h, $b, $s] = $parts;
    $expect = b64url(hash_hmac('sha256', "$h.$b", $GLOBALS['SH_CFG']['jwt_secret'], true));
    if (!hash_equals($expect, $s)) return null;
    $claims = json_decode((string)b64url_dec($b), true);
    if (!is_array($claims)) return null;
    if (($claims['exp'] ?? 0) < time()) return null;
    return $claims;
}
function bearer_token(): ?string {
    $hdr = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if (strpos($hdr, 'Bearer ') === 0) return trim(substr($hdr, 7));
    if (isset($_GET['token']) && is_string($_GET['token'])) return trim($_GET['token']);
    return null;
}
function current_user(): ?array {
    static $u = false;
    if ($u !== false) return $u;
    $claims = jwt_verify(bearer_token());
    if (!$claims || empty($claims['uid'])) return $u = null;
    $st = db()->prepare('SELECT id, name, email, phone, role, is_active, is_blocked, created_at FROM users WHERE id = ?');
    $row = null;
    try { $st->execute([(int)$claims['uid']]); $row = $st->fetch(); }
    catch (Throwable $e) { /* pre-upgrade DB without is_blocked */
        $st = db()->prepare('SELECT id, name, email, phone, role, is_active, created_at FROM users WHERE id = ?');
        $st->execute([(int)$claims['uid']]); $row = $st->fetch();
    }
    if (!$row || !(int)$row['is_active'] || (int)($row['is_blocked'] ?? 0)) return $u = null;
    return $u = $row;
}
function require_user(): array {
    $u = current_user();
    if (!$u) fail('unauthorized', 401);
    return $u;
}
function require_admin(): array {
    $u = require_user();
    if ($u['role'] !== 'admin') fail('forbidden', 403);
    return $u;
}

/* ---------- misc ---------- */
function now_utc(): string { return gmdate('Y-m-d H:i:s'); }
function rand_token(int $len = 8): string { return substr(bin2hex(random_bytes(intdiv($len, 2) + 2)), 0, $len); }
function h(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function send_mail(string $to, string $subject, string $html): bool {
    $cfg = $GLOBALS['SH_CFG']['store'];
    if (!empty($cfg['send_emails']) && $to && filter_var($to, FILTER_VALIDATE_EMAIL)) {
        $from = $cfg['from_email'] ?? 'no-reply@localhost';
        $headers = "MIME-Version: 1.0\r\nContent-type: text/html; charset=utf-8\r\n" .
                   "From: " . $cfg['name'] . " <$from>\r\n";
        @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $html, $headers);
    }
    return true; // best-effort: never block checkout on mail failures
}

/* ---------- cart pricing (mirrors the frontend cartTotals) ---------- */
function cart_pricing(array $items, ?string $coupon_code, string $pin): array {
    /* items: [{pid, seller, cond, qty}] — prices always re-read from DB */
    $pdo = db();
    $lines = []; $sub = 0.0; $mrp = 0.0; $bulky = false; $hazmat = false; $err = null;
    foreach ($items as $it) {
        $pid = (string)($it['pid'] ?? ''); $qty = max(1, min(9, (int)($it['qty'] ?? 1)));
        $seller = (string)($it['seller'] ?? ''); $cond = (string)($it['cond'] ?? '');
        $st = $pdo->prepare('SELECT p.id, p.name, p.mrp, p.img, p.bulky, p.hazmat, p.is_active, o.price, o.stock, o.preorder
                             FROM parts p JOIN offers o ON o.part_id = p.id
                             WHERE p.id = ? AND o.seller_id = ? AND o.cond = ?');
        $st->execute([$pid, $seller, $cond]);
        $row = $st->fetch();
        if (!$row || !(int)$row['is_active']) { $err = ['part_unavailable', $pid]; break; }
        if ((int)$row['stock'] < $qty && !(int)$row['preorder']) { $err = ['out_of_stock', $pid]; break; }
        $sub += (float)$row['price'] * $qty;
        $mrp += (float)$row['mrp'] * $qty;
        if ((int)$row['bulky']) $bulky = true;
        if ((int)$row['hazmat']) $hazmat = true;
        $lines[] = ['pid' => $pid, 'name' => $row['name'], 'img' => $row['img'], 'seller' => $seller, 'cond' => $cond,
                    'price' => (float)$row['price'], 'qty' => $qty, 'stock' => (int)$row['stock']];
    }
    if ($err) return ['error' => $err[0], 'part' => $err[1]];

    $st = $GLOBALS['SH_CFG']['store'];
    $fee = 0.0; $remote_fee = 0.0; $disc = 0.0; $free_ship = false; $coupon = null;
    if ($bulky) $fee += fee_setting('bulky_fee');
    elseif ($sub > 0 && $sub < fee_setting('shipping_free_above')) $fee += fee_setting('shipping_flat');
    if ($pin !== '' && !preg_match('/^(11|40|41|60|56)/', $pin)) $remote_fee = fee_setting('remote_fee');

    if ($coupon_code) {
        $c = db()->prepare('SELECT * FROM coupons WHERE code = ? AND is_active = 1');
        $c->execute([strtoupper($coupon_code)]);
        $cp = $c->fetch();
        if ($cp && $sub >= (float)$cp['min_order']) {
            $coupon = $cp;
            if ($cp['pct'] !== null && (float)$cp['pct'] > 0) {
                $disc = min(round($sub * (float)$cp['pct'] / 100), $cp['cap'] !== null ? (float)$cp['cap'] : 1e9);
            } elseif ($cp['flat'] !== null && (float)$cp['flat'] > 0) {
                $disc = min((float)$cp['flat'], $sub);
            } elseif ((int)$cp['free_ship']) { $fee = 0; $free_ship = true; }
        }
    }
    $total = max(0.0, $sub - $disc + $fee + $remote_fee);
    return ['lines' => $lines, 'sub' => $sub, 'mrp' => $mrp, 'fee' => $fee, 'remote_fee' => $remote_fee,
            'disc' => $disc, 'free_ship' => $free_ship, 'coupon' => $coupon ? $coupon['code'] : null,
            'total' => $total, 'bulky' => $bulky, 'hazmat' => $hazmat, 'savings' => $mrp - $sub];
}
