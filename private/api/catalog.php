<?php
/* Catalog endpoints: bootstrap, categories, product search, product detail. */
declare(strict_types=1);

/* GET /api/bootstrap — full catalog, shaped exactly like the frontend's data.js DB
   so api.js can hydrate it as a drop-in replacement. */
function api_bootstrap(): void {
    $pdo = db();
    $cats = [];
    foreach ($pdo->query('SELECT id, name_en, img, note FROM categories ORDER BY sort, id') as $r)
        $cats[] = ['id' => $r['id'], 'en' => $r['name_en'], 'img' => $r['img'], 'note' => $r['note']];

    $carDB = [];
    foreach ($pdo->query('SELECT brand, name, year_from, year_to, fuels, variants FROM car_models ORDER BY brand, name') as $m)
        $carDB[$m['brand']][] = ['m' => $m['name'], 'y' => [(int)$m['year_from'], (int)$m['year_to']],
                                 'f' => json_decode($m['fuels'] ?: '[]', true), 'v' => json_decode($m['variants'] ?: '[]', true)];

    $sellers = [];
    foreach ($pdo->query('SELECT * FROM sellers ORDER BY name') as $s)
        $sellers[] = ['id' => $s['id'], 'name' => $s['name'], 'type' => $s['type'], 'city' => $s['city'],
                      'rating' => (float)$s['rating'], 'orders' => $s['orders_count'], 'ret' => (float)$s['ret'],
                      'verified' => (bool)$s['verified'], 'since' => (int)$s['since_year'], 'resp' => (int)$s['resp'],
                      'plan' => $s['plan'], 'spec' => $s['spec'],
                      'vacation' => (bool)$s['vacation'], 'shop_tag' => $s['shop_tag'],
                      'suspended' => (bool)($s['suspended'] ?? 0),
                      'kyc_verified' => ((string)($s['kyc_status'] ?? '')) === 'verified'];

    $coupons = [];
    foreach ($pdo->query('SELECT * FROM coupons WHERE is_active = 1') as $c) {
        if (!coupon_active_now($c)) continue;
        $coupons[] = ['code' => $c['code'],
                      'pct' => $c['pct'] !== null ? (float)$c['pct'] : null,
                      'flat' => $c['flat'] !== null ? (float)$c['flat'] : null,
                      'ship' => (bool)$c['free_ship'],
                      'cap' => $c['cap'] !== null ? (float)$c['cap'] : null,
                      'min' => (float)$c['min_order'],
                      'l_en' => $c['label_en'], 'l_hi' => $c['label_hi'], 'l_mr' => $c['label_mr']];
    }

    $parts = [];
    $stO = $pdo->prepare('SELECT o.*, s.name AS seller_name FROM offers o LEFT JOIN sellers s ON s.id = o.seller_id
                          WHERE o.part_id = ? AND COALESCE(o.paused, 0) = 0 AND COALESCE(s.suspended, 0) = 0 ORDER BY o.price');
    $stF = $pdo->prepare('SELECT brand, model FROM fitment WHERE part_id = ?');
    foreach ($pdo->query('SELECT * FROM parts WHERE is_active = 1 ORDER BY id') as $p) {
        $stO->execute([$p['id']]);
        $offers = []; $from = null;
        foreach ($stO->fetchAll() as $o) {
            if ($from === null || (float)$o['price'] < $from) $from = (float)$o['price'];
            $offers[] = ['seller' => $o['seller_id'], 'cond' => $o['cond'], 'price' => (float)$o['price'],
                         'stock' => (int)$o['stock'], 'low' => (int)$o['stock'] <= 5, 'eta' => (int)$o['eta'],
                         'wty' => $o['wty'], 'preorder' => (bool)$o['preorder'], 'insp' => null];
        }
        $stF->execute([$p['id']]);
        $fits = [];
        foreach ($stF->fetchAll() as $f) $fits[] = $f['brand'] . '|' . $f['model'];
        if (!$fits) $fits = ['*'];   // no fitment rows = universal part
        $parts[] = ['id' => $p['id'], 'name' => $p['name'], 'brand' => $p['brand'], 'oem' => $p['oem'],
                    'oes' => json_decode($p['oes'] ?: '[]', true), 'cat' => $p['cat'],
                    'price' => (float)$p['price'], 'mrp' => (float)$p['mrp'],
                    'rating' => (float)$p['rating'], 'rc' => (int)$p['rc'], 'fits' => $fits,
                    'conds' => json_decode($p['conds'] ?: '[]', true), 'warranty' => $p['warranty'],
                    'origin' => $p['origin'], 'weight' => $p['weight'], 'desc' => $p['descr'],
                    'img' => $p['img'],
                    'opts' => ['deal' => $p['deal'] !== null ? (int)$p['deal'] : null,
                               'sponsored' => (bool)$p['sponsored'], 'bulky' => (bool)$p['bulky'],
                               'hazmat' => (bool)$p['hazmat']],
                    'offers' => $offers, 'from' => $from ?? (float)$p['price'], 'nOffers' => count($offers)];
    }

    /* v7: payment policy for the storefront — cod = COD enabled at checkout;
       cod_when_down = COD offered when the gateway is unreachable */
    $payPolicy = [
        'cod' => setting('cod_enabled', '1') !== '0',
        'cod_when_down' => setting('cod_enabled', '1') !== '0' && setting('pay_when_gateway_down', 'allow') === 'allow',
        'sim' => setting('pay_sim', '1') !== '0',
    ];
    ok_out(['catalog' => ['cats' => $cats, 'carDB' => $carDB, 'sellers' => $sellers,
                          'parts' => $parts, 'coupons' => $coupons],
            'store' => $GLOBALS['SH_CFG']['store'], 'otp_debug' => (bool)$GLOBALS['SH_CFG']['otp_debug'],
            'pay' => $payPolicy]);
}

function coupon_active_now(array $c): bool {
    $now = now_utc();
    if (!empty($c['valid_from']) && $c['valid_from'] > $now) return false;
    if (!empty($c['valid_to']) && $c['valid_to'] < $now) return false;
    if ($c['usage_limit'] !== null && $c['used_count'] !== null && (int)$c['used_count'] >= (int)$c['usage_limit']) return false;
    return true;
}

/* GET /api/products — server-side search (future native apps / pagination) */
function api_products(): void {
    $pdo = db();
    $w = ['p.is_active = 1']; $args = [];
    if (($q = qp('q')) !== '') { $w[] = '(p.name LIKE ? OR p.brand LIKE ? OR p.oem LIKE ? OR p.oes LIKE ?)'; $like = "%$q%"; array_push($args, $like, $like, $like, $like); }
    if (($cat = qp('cat')) !== '') { $w[] = 'p.cat = ?'; $args[] = $cat; }
    if (($brand = qp('brand')) !== '') { $w[] = 'p.brand = ?'; $args[] = $brand; }
    if (qp('min') !== '') { $w[] = 'p.price >= ?'; $args[] = (float)qp('min'); }
    if (qp('max') !== '') { $w[] = 'p.price <= ?'; $args[] = (float)qp('max'); }
    if (qp('deal') === '1') { $w[] = 'p.deal IS NOT NULL'; }
    $sort = qp('sort', 'feat');
    $order = ['price_l' => 'p.price ASC', 'price_h' => 'p.price DESC', 'rating' => 'p.rating DESC',
              'new' => 'p.created_at DESC', 'feat' => 'p.sponsored DESC, p.rating DESC'][$sort] ?? 'p.rating DESC';

    if (($model = qp('model')) !== '') { $w[] = 'EXISTS (SELECT 1 FROM fitment f WHERE f.part_id = p.id AND f.model = ?)'; $args[] = $model; }

    $page = max(1, (int)qp('page', '1')); $lim = min(48, max(6, (int)qp('limit', '24')));
    $off = ($page - 1) * $lim;
    $sql = "SELECT p.* FROM parts p WHERE " . implode(' AND ', $w) . " ORDER BY $order LIMIT $lim OFFSET $off";
    $st = $pdo->prepare($sql); $st->execute($args);
    $rows = $st->fetchAll();
    $cSt = $pdo->prepare('SELECT COUNT(*) FROM parts p WHERE ' . implode(' AND ', $w));
    $cSt->execute($args);
    $total = (int)$cSt->fetchColumn();

    $out = [];
    foreach ($rows as $p) {
        $out[] = ['id' => $p['id'], 'name' => $p['name'], 'brand' => $p['brand'], 'cat' => $p['cat'],
                  'price' => (float)$p['price'], 'mrp' => (float)$p['mrp'], 'rating' => (float)$p['rating'],
                  'rc' => (int)$p['rc'], 'img' => $p['img'], 'deal' => $p['deal']];
    }
    ok_out(['products' => $out, 'total' => $total, 'page' => $page, 'limit' => $lim]);
}

/* GET /api/products/{id} */
function api_product_detail(string $id): void {
    $pdo = db();
    $st = $pdo->prepare('SELECT * FROM parts WHERE id = ? AND is_active = 1');
    $st->execute([$id]);
    $p = $st->fetch();
    if (!$p) fail('not_found', 404);
    $offers = [];
    $stO = $pdo->prepare('SELECT o.*, s.name AS seller_name, s.rating AS seller_rating FROM offers o LEFT JOIN sellers s ON s.id = o.seller_id
                          WHERE o.part_id = ? AND COALESCE(o.paused, 0) = 0 AND COALESCE(s.suspended, 0) = 0 ORDER BY o.price');
    $stO->execute([$id]);
    foreach ($stO->fetchAll() as $o)
        $offers[] = ['seller' => $o['seller_id'], 'seller_name' => $o['seller_name'], 'cond' => $o['cond'],
                     'price' => (float)$o['price'], 'stock' => (int)$o['stock'], 'eta' => (int)$o['eta'],
                     'wty' => $o['wty'], 'preorder' => (bool)$o['preorder']];
    $fits = [];
    $stF = $pdo->prepare('SELECT brand, model FROM fitment WHERE part_id = ?');
    $stF->execute([$id]);
    foreach ($stF->fetchAll() as $f) $fits[] = $f['brand'] . '|' . $f['model'];
    ok_out(['product' => ['id' => $p['id'], 'name' => $p['name'], 'brand' => $p['brand'], 'oem' => $p['oem'],
                          'oes' => json_decode($p['oes'] ?: '[]', true), 'cat' => $p['cat'],
                          'price' => (float)$p['price'], 'mrp' => (float)$p['mrp'], 'rating' => (float)$p['rating'],
                          'rc' => (int)$p['rc'], 'fits' => $fits ?: ['*'],
                          'conds' => json_decode($p['conds'] ?: '[]', true), 'warranty' => $p['warranty'],
                          'origin' => $p['origin'], 'weight' => $p['weight'], 'desc' => $p['descr'], 'img' => $p['img'],
                          'opts' => ['deal' => $p['deal'], 'sponsored' => (bool)$p['sponsored'], 'bulky' => (bool)$p['bulky'], 'hazmat' => (bool)$p['hazmat']],
                          'offers' => $offers]]);
}

/* =====================================================================
   v4 — public storefront: dealer shop, product reviews, Q&A, view counter
   ===================================================================== */

/* ---------- GET /api/shop/{seller_id} — public dealer shop page ---------- */
function api_shop(string $sid): void {
    require_method('GET');
    $pdo = db();
    $st = $pdo->prepare('SELECT id, name, type, city, rating, orders_count, ret, verified, since_year, resp, plan, spec, vacation, shop_tag, kyc_status, suspended FROM sellers WHERE id = ?');
    $st->execute([trim($sid)]);
    $s = $st->fetch();
    if (!$s) fail('not_found', 404);
    if (!empty($s['suspended']) && (int)$s['suspended']) fail('not_found', 404);   /* v5: suspended shops are unreachable */
    $of = $pdo->prepare("SELECT f.part_id, f.cond, f.price, f.stock, f.eta, f.preorder, p.name, p.img, p.cat, p.rating
                         FROM offers f JOIN parts p ON p.id = f.part_id
                         WHERE f.seller_id = ? AND p.is_active = 1 AND COALESCE(f.paused, 0) = 0
                         ORDER BY p.name LIMIT 300");
    $of->execute([$s['id']]);
    $offers = [];
    foreach ($of->fetchAll() as $r) {
        $offers[] = ['part_id' => $r['part_id'], 'name' => $r['name'], 'img' => $r['img'], 'cat' => $r['cat'],
                     'cond' => $r['cond'], 'price' => (float)$r['price'], 'stock' => (int)$r['stock'],
                     'eta' => (int)$r['eta'], 'preorder' => (int)$r['preorder'] ? true : false,
                     'rating' => (float)$r['rating'], 'unavailable' => (int)$s['vacation'] ? true : false];
    }
    $revCount = (int)qval($pdo, "SELECT COUNT(*) FROM part_reviews WHERE seller_id = ? AND status = 'visible'", [$s['id']]);
    $revAvg = (float)qval($pdo, "SELECT COALESCE(AVG(rating),0) FROM part_reviews WHERE seller_id = ? AND status = 'visible'", [$s['id']]);
    ok_out(['shop' => [
        'id' => $s['id'], 'name' => $s['name'], 'type' => $s['type'], 'city' => $s['city'],
        'rating' => (float)$s['rating'], 'orders_count' => $s['orders_count'],
        'ret' => $s['ret'] !== null ? (float)$s['ret'] : null,
        'verified' => (int)$s['verified'] ? true : false, 'since' => $s['since_year'],
        'resp' => $s['resp'], 'plan' => $s['plan'], 'spec' => $s['spec'],
        'vacation' => (int)$s['vacation'] ? true : false, 'shop_tag' => $s['shop_tag'],
        'kyc_verified' => ((string)($s['kyc_status'] ?? '')) === 'verified',
        'reviews_count' => $revCount, 'reviews_avg' => round($revAvg, 1),
        'listings_count' => count($offers),
    ], 'offers' => $offers]);
}

/* ---------- GET /api/announcements — public active announcements (v5) ---------- */
function api_announcements(): void {
    require_method('GET');
    $pdo = db();
    try {
        $st = $pdo->query("SELECT id, title, body, audience, created_at, expires_at FROM announcements
                           WHERE active = 1 AND audience IN ('customers','all')
                             AND (expires_at IS NULL OR expires_at = '' OR expires_at > '" . now_utc() . "')
                           ORDER BY id DESC LIMIT 5");
        $rows = [];
        foreach ($st->fetchAll() as $a)
            $rows[] = ['id' => (int)$a['id'], 'title' => $a['title'], 'body' => $a['body'], 'at' => $a['created_at']];
        ok_out(['announcements' => $rows]);
    } catch (Throwable $e) {
        ok_out(['announcements' => []]);   /* pre-v5 database: no banner */
    }
}

/* ---------- GET /api/reviews/{part_id} — public visible reviews ---------- */
function api_reviews_public(string $pid): void {
    require_method('GET');
    $st = db()->prepare("SELECT r.rating, r.title, r.body, r.reply, r.author, r.created_at, s.name AS seller_name
                         FROM part_reviews r LEFT JOIN sellers s ON s.id = r.seller_id
                         WHERE r.part_id = ? AND r.status = 'visible' ORDER BY r.id DESC LIMIT 30");
    $st->execute([trim($pid)]);
    $rows = array_map(fn($r) => ['rating' => (int)$r['rating'], 'title' => $r['title'], 'body' => $r['body'],
        'reply' => $r['reply'], 'author' => $r['author'], 'seller' => $r['seller_name'], 'at' => $r['created_at']], $st->fetchAll());
    $avg = count($rows) ? round(array_sum(array_column($rows, 'rating')) / count($rows), 1) : null;
    ok_out(['reviews' => $rows, 'count' => count($rows), 'avg' => $avg]);
}

/* ---------- GET /api/qa/{part_id} — public answered Q&A ---------- */
function api_qa_public(string $pid): void {
    require_method('GET');
    $st = db()->prepare("SELECT q.question, q.answer, q.answered_at, q.author, s.name AS seller_name
                         FROM part_qa q LEFT JOIN sellers s ON s.id = q.seller_id
                         WHERE q.part_id = ? AND q.answer IS NOT NULL ORDER BY q.id DESC LIMIT 20");
    $st->execute([trim($pid)]);
    $rows = array_map(fn($r) => ['question' => $r['question'], 'answer' => $r['answer'],
        'at' => $r['answered_at'], 'author' => $r['author'], 'seller' => $r['seller_name']], $st->fetchAll());
    ok_out(['qa' => $rows, 'count' => count($rows)]);
}

/* ---------- POST /api/reviews  (auth)  {part_id, seller_id, rating, title?, body} ---------- */
function api_review_create(): void {
    require_method('POST');
    $u = require_user();
    $in = json_in();
    $pid = trim((string)($in['part_id'] ?? ''));
    $sid = trim((string)($in['seller_id'] ?? ''));
    $rating = (int)($in['rating'] ?? 0);
    if ($pid === '' || $sid === '') fail('bad_request');
    if ($rating < 1 || $rating > 5) fail('bad_rating', 422);
    $body = trim((string)($in['body'] ?? ''));
    $title = trim((string)($in['title'] ?? ''));
    if (mb_strlen($body) < 4) fail('body_required', 422);
    if (mb_strlen($body) > 800 || mb_strlen($title) > 120) fail('too_long', 422);
    $pdo = db();
    $st = $pdo->prepare('SELECT id FROM offers WHERE part_id = ? AND seller_id = ?');
    $st->execute([$pid, $sid]);
    if (!$st->fetch()) fail('not_listed', 404);
    /* one review per user+part+seller */
    $dup = $pdo->prepare('SELECT id FROM part_reviews WHERE part_id = ? AND seller_id = ? AND user_id = ?');
    $dup->execute([$pid, $sid, $u['id']]);
    if ($dup->fetch()) fail('already_reviewed', 409);
    $pdo->prepare('INSERT INTO part_reviews (part_id, seller_id, user_id, author, order_no, rating, title, body, status, created_at) VALUES (?,?,?,?,?,?,?,?,"visible",?)')
        ->execute([$pid, $sid, $u['id'], $u['name'], ($in['order_no'] ?? null), $rating, $title ?: null, $body, now_utc()]);
    /* update part rating aggregate */
    $avg = (float)qval($pdo, 'SELECT COALESCE(AVG(rating),4.5) FROM part_reviews WHERE part_id = ?', [$pid]);
    $cnt = (int)qval($pdo, 'SELECT COUNT(*) FROM part_reviews WHERE part_id = ?', [$pid]);
    $pdo->prepare('UPDATE parts SET rating = ?, rc = ? WHERE id = ?')->execute([round($avg, 1), $cnt, $pid]);
    dealer_notify($sid, 'review', 'New ' . $rating . '★ review on ' . $pid, mb_substr($body, 0, 120), '#/reviews');
    ok_out(['posted' => true]);
}

/* ---------- POST /api/qa  (auth)  {part_id, seller_id, question} ---------- */
function api_qa_create(): void {
    require_method('POST');
    $u = require_user();
    $in = json_in();
    $pid = trim((string)($in['part_id'] ?? ''));
    $sid = trim((string)($in['seller_id'] ?? ''));
    $question = trim((string)($in['question'] ?? ''));
    if ($pid === '' || $sid === '') fail('bad_request');
    if (mb_strlen($question) < 8) fail('question_required', 422);
    if (mb_strlen($question) > 400) fail('too_long', 422);
    $pdo = db();
    $st = $pdo->prepare('SELECT id FROM offers WHERE part_id = ? AND seller_id = ?');
    $st->execute([$pid, $sid]);
    if (!$st->fetch()) fail('not_listed', 404);
    $pdo->prepare('INSERT INTO part_qa (part_id, seller_id, user_id, author, question, created_at) VALUES (?,?,?,?,?,?)')
        ->execute([$pid, $sid, $u['id'], $u['name'], $question, now_utc()]);
    dealer_notify($sid, 'qa', 'New fitment question on ' . $pid, mb_substr($question, 0, 120), '#/qa');
    ok_out(['asked' => true]);
}

/* ---------- POST /api/part_view  {part_id, seller_id?} — view counter ---------- */
function api_part_view(): void {
    require_method('POST');
    $in = json_in();
    $pid = trim((string)($in['part_id'] ?? ''));
    if ($pid === '') fail('bad_request');
    $sid = trim((string)($in['seller_id'] ?? ''));
    $pdo = db();
    if ($sid !== '') {
        $pdo->prepare('UPDATE offers SET views = views + 1 WHERE part_id = ? AND seller_id = ?')->execute([$pid, $sid]);
    } else {
        $pdo->prepare('UPDATE offers SET views = views + 1 WHERE part_id = ?')->execute([$pid]);
    }
    ok_out(['counted' => true]);
}
