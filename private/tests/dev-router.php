<?php
/* dev-router.php — router for PHP's built-in server (NOT for production).
   Used by private/tests/staging_mysql_refund_payout.php; the test copies this
   file into the staging copy of public_html/ and boots:
       php -S 127.0.0.1:<port> dev-router.php
   - real files (img/*, *.css, *.js) served as-is
   - /api/*  -> api/index.php (front controller)
   - everything else -> index.html (SPA) */
declare(strict_types=1);
$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';
$file = __DIR__ . $uri;
if ($uri !== '/' && $uri !== '' && is_file($file)) {
    return false; // serve the static file
}
/* directory index (e.g. /admin/ -> admin/index.html) */
if (is_dir($file) && is_file($file . '/index.html')) {
    $_SERVER['SCRIPT_NAME'] = rtrim($uri, '/') . '/index.html';
    require $file . '/index.html';
    return true;
}
if (strpos($uri, '/api') === 0) {
    $_SERVER['SCRIPT_NAME'] = '/api/index.php';
    require __DIR__ . '/api/index.php';
    return true;
}
$_SERVER['SCRIPT_NAME'] = '/index.html';
require __DIR__ . '/index.html';
return true;
