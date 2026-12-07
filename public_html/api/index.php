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
require SH_PRV . '/api/v6.php';
require SH_PRV . '/api/vin.php';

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

if (!$seg) json_out(['ok' => true, 'name' => 'Fixit Drive API', 'version' => '1.1',
                     'endpoints' => ['bootstrap', 'products', 'products/{id}', 'categories',
                                     'auth/otp', 'auth/verify', 'auth/register', 'auth/login', 'me',
                                     'coupon/check', 'cart/validate', 'orders', 'pay/verify', 'pay/webhook',
                                     'vin/decode (beta)']]);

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

        /* v9: OEM VIN / chassis decoder (beta) */
        case $route === 'vin/decode' && $method === 'POST':   api_vin_decode(); break;
        case $route === 'vin/patterns' && $method === 'GET':  api_vin_patterns(); break;

        /* wishlist */
        case $route === 'wishlist' && $method === 'GET':      api_wishlist_get(); break;
        case $a === 'wishlist' && $b !== '' :                 api_wishlist_toggle($b); break;

        /* v6: customer account - saved addresses & vehicles, return cases, invoices */
        case $route === 'addresses' && $method === 'GET':    api_addresses_list(); break;
        case $route === 'addresses' && $method === 'POST':   api_address_save(null); break;
        case $a === 'addresses' && $b !== '' && ($method === 'PUT' || $method === 'POST'): api_address_save($b); break;
        case $a === 'addresses' && $b !== '' && $method === 'DELETE': api_address_delete($b); break;
        case $route === 'vehicles' && $method === 'GET':     api_vehicles_list(); break;
        case $route === 'vehicles' && $method === 'POST':    api_vehicle_save(null); break;
        case $a === 'vehicles' && $b !== '' && ($method === 'PUT' || $method === 'POST'): api_vehicle_save($b); break;
        case $a === 'vehicles' && $b !== '' && $method === 'DELETE': api_vehicle_delete($b); break;
        case $route === 'my/returns' && $method === 'GET':   api_my_returns(); break;
        case $a === 'invoice' && $b !== '' && $method === 'GET': api_invoice($b); break;
        case $route === 'pay/simulate' && $method === 'POST': api_pay_simulate(); break;

        /* public storefront v4: dealer shop, reviews, Q&A, view counter, returns */
        case $a === 'shop' && $b !== '':                      api_shop($b); break;
        case $a === 'reviews' && $b !== '' && $method === 'GET': api_reviews_public($b); break;
        case $a === 'qa' && $b !== '' && $method === 'GET':   api_qa_public($b); break;
        case $route === 'reviews' && $method === 'POST':      api_review_create(); break;
        case $route === 'qa' && $method === 'POST':           api_qa_create(); break;
        case $route === 'part_view' && $method === 'POST':    api_part_view(); break;
        case $route === 'returns' && $method === 'POST':      api_return_request(); break;
        case $route === 'announcements' && $method === 'GET': api_announcements(); break;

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

        /* admin v5 — marketplace operations console */
        case $route === 'admin/returns':                      api_admin_returns(); break;
        case $route === 'admin/return_action' && $method === 'POST': api_admin_return_action(); break;
        case $route === 'admin/reviews':                      api_admin_reviews(); break;
        case $route === 'admin/review_moderate' && $method === 'POST': api_admin_review_moderate(); break;
        case $route === 'admin/qa':                           api_admin_qa(); break;
        case $route === 'admin/qa_moderate' && $method === 'POST': api_admin_qa_moderate(); break;
        case $route === 'admin/offer_moderate' && $method === 'POST': api_admin_offer_moderate(); break;
        case $route === 'admin/risk':                         api_admin_risk(); break;
        case $route === 'admin/risk_flag' && $method === 'POST': api_admin_risk_flag(); break;
        case $route === 'admin/risk_action' && $method === 'POST': api_admin_risk_action(); break;
        case $route === 'admin/payouts/queue':                api_admin_payout_queue(); break;
        case $route === 'admin/payouts':                      api_admin_payouts(); break;
        case $route === 'admin/payout_create' && $method === 'POST': api_admin_payout_create(); break;
        case $route === 'admin/payout_action' && $method === 'POST': api_admin_payout_action(); break;
        case $route === 'admin/commission':                   api_admin_commission(); break;
        case $route === 'admin/commission_backfill' && $method === 'POST': api_admin_commission_backfill(); break;
        case $route === 'admin/announcements':                api_admin_announcements(); break;
        case $route === 'admin/seller_kyc' && $method === 'POST': api_admin_seller_kyc(); break;
        case $route === 'admin/seller_action' && $method === 'POST': api_admin_seller_action(); break;
        case $route === 'admin/dealer_message' && $method === 'POST': api_admin_dealer_message(); break;

        /* admin v6 - staff & permissions, dispatch queue, catalogue review */
        case $route === 'admin/employees':                   api_admin_employees(); break;
        case $route === 'admin/employee_save' && $method === 'POST': api_admin_employee_save(); break;
        case $route === 'admin/shipments':                   api_admin_shipments(); break;
        case $route === 'admin/shipment_save' && $method === 'POST': api_admin_shipment_save(); break;
        case $route === 'admin/submissions':                 api_admin_submissions(); break;
        case $route === 'admin/submission_action' && $method === 'POST': api_admin_submission_action(); break;
        case $route === 'admin/offer_pause' && $method === 'POST': api_admin_offer_pause(); break;
        case $a === 'admin' && $b === 'return_case' && $c !== '': api_admin_return_case($c); break;
        case $route === 'admin/return_message' && $method === 'POST': api_admin_return_message(); break;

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

        /* dealer portal v4 */
        case $route === 'dealer/notifications':               api_dealer_notifications(); break;
        case $route === 'dealer/notifications_read' && $method === 'POST': api_dealer_notifications_read(); break;
        case $route === 'dealer/returns':                     api_dealer_returns(); break;
        case $route === 'dealer/return_action' && $method === 'POST': api_dealer_return_action(); break;
        case $route === 'dealer/reviews':                     api_dealer_reviews(); break;
        case $route === 'dealer/review_reply' && $method === 'POST': api_dealer_review_reply(); break;
        case $route === 'dealer/enquiries':                   api_dealer_enquiries(); break;
        case $route === 'dealer/enquiry_answer' && $method === 'POST': api_dealer_enquiry_answer(); break;
        case $route === 'dealer/order_note' && $method === 'POST': api_dealer_order_note(); break;
        case $route === 'dealer/analytics':                   api_dealer_analytics(); break;
        case $route === 'dealer/bulk_template':               api_dealer_bulk_template(); break;
        case $route === 'dealer/bulk_upload' && $method === 'POST': api_dealer_bulk_upload(); break;
        case $route === 'dealer/bulk_update' && $method === 'POST': api_dealer_bulk_update(); break;
        case $route === 'dealer/business':                    api_dealer_business(); break;
        case $route === 'dealer/vacation' && $method === 'POST': api_dealer_vacation(); break;
        case $route === 'dealer/promos' && $method === 'GET': api_dealer_promos(); break;
        case $route === 'dealer/promos' && $method === 'POST': api_dealer_promo_save(); break;
        case $a === 'dealer' && $b === 'promos' && $c !== '' && $method === 'DELETE': api_dealer_promo_delete($c); break;
        case $route === 'dealer/tcs':                         api_dealer_tcs(); break;
        case $route === 'dealer/invoice':                     api_dealer_invoice(); break;

        /* dealer portal v6 - catalogue submissions */
        case $route === 'dealer/part_submit' && $method === 'POST': api_dealer_part_submit(); break;
        case $route === 'dealer/submissions':                 api_dealer_submissions(); break;

        default: fail('not_found', 404);
    }
} catch (PDOException $e) {
    fail('database_error', 500, ['message' => $e->getMessage()]);
}
