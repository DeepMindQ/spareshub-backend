<?php
/* Fixit Drive API — single front controller.
   All requests under /api/* are rewritten here by .htaccess.
   Routes are also reachable directly: /api/index.php?r=products/123 */
declare(strict_types=1);

/* locate private/ (works with public_html/private or private next to public_html) */
foreach ([dirname(__DIR__, 2) . '/private', dirname(__DIR__) . '/private'] as $cand) {
    if (is_file($cand . '/bootstrap.php')) { require $cand . '/bootstrap.php'; break; }
}
if (!defined('SH_PRV')) { http_response_code(500); header('Content-Type: application/json'); echo json_encode(['error' => 'private_dir_not_found']); exit; }

require SH_PRV . '/api/catalog.php';
require SH_PRV . '/api/auth.php';
require SH_PRV . '/api/orders.php';
require SH_PRV . '/api/admin.php';
require SH_PRV . '/api/dealer.php';

cors();

/* ---- route parsing ---- */
$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';
$base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/api')), '/');
if ($base === '/' || $base === '.') $base = '';
$route = $uri;
if ($base !== '' && strpos($route, $base) === 0) $route = substr($route, strlen($base));
$route = trim(str_replace('index.php', '', $route), '/');
if (isset($_GET['r'])) $route = trim((string)$_GET['r'], '/');   // no-mod_rewrite fallback
$seg = $route === '' ? [] : preg_split('#/#', $route);
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if (!$seg) json_out(['ok' => true, 'name' => 'Fixit Drive API', 'version' => '1.0',
                     'endpoints' => ['bootstrap', 'products', 'products/{id}', 'categories',
                                     'auth/otp', 'auth/verify', 'auth/register', 'auth/login', 'me',
                                     'coupon/check', 'cart/validate', 'orders', 'pay/verify', 'pay/webhook']]);

[$a, $b, $c] = [$seg[0] ?? '', $seg[1] ?? '', $seg[2] ?? ''];

try {
    switch (true) {
        /* public catalog */
        case $route === 'bootstrap' && $method === 'GET':     api_bootstrap(); break;
        case $route === 'categories' && $method === 'GET':    /* handled by bootstrap */ api_bootstrap(); break;
        case $a === 'products' && $b === '' :                 api_products(); break;
        case $a === 'products' && $b !== '':                  api_product_detail($b); break;
        case $a === 'seed':                                   require SH_PRV . '/seed.php'; break;
        case $a === 'seed_demo':                              require SH_PRV . '/seed_demo.php'; break;

        /* auth */
        case $route === 'auth/otp' && $method === 'POST':     api_auth_otp(); break;
        case $route === 'auth/verify' && $method === 'POST':  api_auth_verify(); break;
        case $route === 'auth/register' && $method === 'POST':api_auth_register(); break;
        case $route === 'auth/login' && $method === 'POST':   api_auth_login(); break;
        case $route === 'me' && $method === 'GET':            api_me(); break;
        case $route === 'me' && ($method === 'PUT' || $method === 'POST'): api_me_update(); break;

        /* commerce */
        case $route === 'coupon/check' && $method === 'POST': api_coupon_check(); break;
        case $route === 'cart/validate' && $method === 'POST':api_cart_validate(); break;
        case $route === 'orders' && $method === 'POST':       api_order_create(); break;
        case $a === 'orders' && $b !== '' && $method === 'GET': api_order_view($b); break;
        case $route === 'pay/verify' && $method === 'POST':   api_pay_verify(); break;
        case $route === 'pay/webhook' && $method === 'POST':  api_pay_webhook(); break;

        /* wishlist */
        case $route === 'wishlist' && $method === 'GET':      api_wishlist_get(); break;
        case $a === 'wishlist' && $b !== '' :                 api_wishlist_toggle($b); break;

        /* admin */
        case $route === 'admin/stats':                        api_admin_stats(); break;
        case $route === 'admin/series':                       api_admin_series(); break;
        case $route === 'admin/orders' && $method === 'GET':  api_admin_orders(); break;
        case $a === 'admin' && $b === 'orders' && $c !== '':  api_admin_order_update($c); break;
        case $route === 'admin/products' && $method === 'GET':api_admin_products(); break;
        case $route === 'admin/products' && $method === 'POST': api_admin_product_save(null); break;
        case $a === 'admin' && $b === 'products' && $c !== '' && $method === 'DELETE': api_admin_product_delete($c); break;
        case $a === 'admin' && $b === 'products' && $c !== '': api_admin_product_save($c); break;
        case $route === 'admin/offers' && $method === 'GET':  api_admin_offers_list(); break;
        case $route === 'admin/offers' && $method === 'DELETE': api_admin_offer_delete(); break;
        case $route === 'admin/offers':                       api_admin_offer_save(); break;
        case $route === 'admin/sellers' && $method === 'GET': api_admin_sellers(); break;
        case $route === 'admin/sellers' && ($method === 'POST' || $method === 'PUT'): api_admin_seller_save(); break;
        case $a === 'admin' && $b === 'sellers' && $c !== '': api_admin_seller_update($c); break;
        case $route === 'admin/coupons' && $method === 'GET': api_admin_coupons(); break;
        case $route === 'admin/coupons' && $method === 'POST':api_admin_coupon_save(); break;
        case $route === 'admin/customers' && $method === 'GET': api_admin_customers(); break;
        case $a === 'admin' && $b === 'customers' && $c !== '' && $method === 'GET': api_admin_customer($c); break;
        case $a === 'admin' && $b === 'customers' && $c !== '': api_admin_customer_update($c); break;
        case $route === 'admin/settings':                     api_admin_settings(); break;
        case $route === 'admin/log':                          api_admin_log(); break;
        case $route === 'admin/export':                       api_admin_export(); break;
        case $route === 'admin/imgs':                         api_admin_imgs(); break;

        /* dealer portal (seller-scope tokens: {sid, scope:'dealer'}) */
        case $route === 'dealer/login' && $method === 'POST': api_dealer_login(); break;
        case $route === 'dealer/me' && $method === 'GET':     api_dealer_me(); break;
        case $route === 'dealer/stats':                       api_dealer_stats(); break;
        case $route === 'dealer/series':                      api_dealer_series(); break;
        case $route === 'dealer/offers' && $method === 'GET': api_dealer_offers(); break;
        case $route === 'dealer/offers' && $method === 'POST': api_dealer_offer_save(); break;
        case $a === 'dealer' && $b === 'offers' && $c !== '' && $method === 'DELETE': api_dealer_offer_delete($c); break;
        case $route === 'dealer/parts':                       api_dealer_parts(); break;
        case $route === 'dealer/orders' && $method === 'GET': api_dealer_orders(); break;
        case $route === 'dealer/order_action' && $method === 'POST': api_dealer_order_action(); break;
        case $route === 'dealer/payouts':                     api_dealer_payouts(); break;
        case $route === 'dealer/export':                      api_dealer_export(); break;
        case $route === 'dealer/profile':                     api_dealer_profile_update(); break;
        case $route === 'dealer/password' && $method === 'POST': api_dealer_password(); break;

        default: fail('not_found', 404);
    }
} catch (PDOException $e) {
    fail('database_error', 500, ['message' => $e->getMessage()]);
}
