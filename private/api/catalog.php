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
                      'plan' => $s['plan'], 'spec' => $s['spec']];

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
    $stO = $pdo->prepare('SELECT o.*, s.name AS seller_name FROM offers o LEFT JOIN sellers s ON s.id = o.seller_id WHERE o.part_id = ? ORDER BY o.paused, o.price');
    $stF = $pdo->prepare('SELECT brand, model FROM fitment WHERE part_id = ?');
    foreach ($pdo->query('SELECT * FROM parts WHERE is_active = 1 ORDER BY id') as $p) {
        $stO->execute([$p['id']]);
        $offers = []; $from = null;
        foreach ($stO->fetchAll() as $o) {
            if ((int)$o['paused']) { $o['stock']=0; $o['preorder']=0; }
            if (!(int)$o['paused'] && ($from === null || (float)$o['price'] < $from)) $from = (float)$o['price'];
            $offers[] = ['seller' => $o['seller_id'], 'cond' => $o['cond'], 'price' => (float)$o['price'],
                         'stock' => $o['paused'] ? 0 : (int)$o['stock'], 'low' => (int)$o['stock'] <= 5, 'eta' => (int)$o['eta'],
                         'wty' => $o['wty'], 'preorder' => !$o['paused'] && (bool)$o['preorder'], 'insp' => null];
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

    ok_out(['catalog' => ['cats' => $cats, 'carDB' => $carDB, 'sellers' => $sellers,
                          'parts' => $parts, 'coupons' => $coupons],
            'store' => $GLOBALS['SH_CFG']['store'], 'otp_debug' => (bool)$GLOBALS['SH_CFG']['otp_debug']]);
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
    $stO = $pdo->prepare('SELECT o.*, s.name AS seller_name, s.rating AS seller_rating FROM offers o LEFT JOIN sellers s ON s.id = o.seller_id WHERE o.part_id = ? ORDER BY o.paused, o.price');
    $stO->execute([$id]);
    foreach ($stO->fetchAll() as $o)
        $offers[] = ['seller' => $o['seller_id'], 'seller_name' => $o['seller_name'], 'cond' => $o['cond'],
                     'price' => (float)$o['price'], 'stock' => $o['paused'] ? 0 : (int)$o['stock'], 'eta' => (int)$o['eta'],
                     'wty' => $o['wty'], 'preorder' => !$o['paused'] && (bool)$o['preorder']];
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
