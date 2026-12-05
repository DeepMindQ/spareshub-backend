<?php
/* ============================================================
   FIXIT DRIVE / SPARESHUB — backend configuration
   EDIT THIS FILE after uploading to GoDaddy (cPanel > File Manager).
   Everything marked CHANGE_ME must be set before go-live.
   ============================================================ */

$cfg = [

  /* ---- Database (cPanel > MySQL Databases) ----------------
     On GoDaddy names get a prefix: e.g. db user "fixituser" -> "fixit_spareshub" */
  'db' => [
    'driver'  => 'mysql',              // 'mysql' = GoDaddy production | 'sqlite' = local testing
    'host'    => 'localhost',
    'port'    => 3306,
    'name'    => 'CHANGE_ME_spareshub',
    'user'    => 'CHANGE_ME_user',
    'pass'    => 'CHANGE_ME_password',
    'charset' => 'utf8mb4',
    'sqlite'  => __DIR__ . '/data/spareshub.sqlite',   // used when driver=sqlite
  ],

  /* ---- Public site URL (no trailing slash) --------------- */
  'app_url' => 'https://CHANGE_ME.example.com',

  /* ---- Frontend origins allowed to call this API (CORS) -- */
  'cors_origins' => ['https://CHANGE_ME.example.com', 'http://localhost:8899'],

  /* ---- Secret for login tokens ----------------------------
     CHANGE THIS to any long random string before going live. */
  'jwt_secret' => 'CHANGE_ME_LONG_RANDOM_SECRET_9f3k2x8q7w',

  /* ---- OTP (login codes) ----------------------------------
     otp_debug = true  -> the code is returned by the API and shown in the
                          UI (no SMS needed). Fine for testing.
     otp_debug = false -> code is only delivered through sms_sender below. */
  'otp_debug' => true,
  'otp_digits' => 4,
  'otp_ttl_minutes' => 5,
  /* Plug your SMS gateway here (MSG91, Twilio, Fast2SMS...).
     Signature: function(string $phone, string $text): bool  */
  'sms_sender' => null,

  /* ---- Razorpay (online payments: UPI / cards / net banking)
     Create an account at dashboard.razorpay.com, complete KYC,
     generate API keys and paste them here. Leave EMPTY to run in
     cash-on-delivery mode (checkout still works).            */
  'razorpay' => [
    'key_id'         => '',
    'key_secret'     => '',
    'webhook_secret' => '',
  ],

  /* ---- Storefront ---------------------------------------- */
  'store' => [
    'name'            => 'Fixit Drive',
    'support_phone'   => '+91 90000 00000',
    'support_email'   => 'support@CHANGE_ME.example.com',
    'from_email'      => 'orders@CHANGE_ME.example.com',
    'send_emails'     => true,        // order confirmations via PHP mail()
    'shipping_flat'   => 79,          // fee when subtotal is below free-above
    'shipping_free_above' => 499,
    'bulky_fee'       => 499,
    'remote_fee'      => 150,         // non-metro pincode surcharge
  ],

  /* ---- Seeded admin account (created by seed.php) ---------
     CHANGE THE PASSWORD after first login (Admin > top-right menu). */
  'admin_email'        => 'admin@fixitdrive.local',
  'admin_seed_password'=> 'Fixit@12345',

  /* ---- Seeded DEMO DEALER account (dealer portal login) ----
     Attached to seller id s3 (Pune Genuine Parts Co.) by seed.php.
     CHANGE THE PASSWORD after first login (Dealer > Store > Password). */
  'dealer_email'        => 'dealer@fixitdrive.local',
  'dealer_seed_password'=> 'Dealer@12345',

  /* ---- Marketplace payout economics (dealer settlements) ---
     commission_pct : platform commission on the seller's gross
     gateway_fee_pct: payment-gateway fee on prepaid (online) orders */
  'commission_pct' => 12.0,
  'gateway_fee_pct' => 2.0,

  /* ---- One-time seeding token ------------------------------
     Visit  /api/seed?token=...  once after upload, then CHANGE this. */
  'seed_token' => 'CHANGE_ME_SEED_TOKEN',

  /* ---- Order prefix --------------------------------------- */
  'order_prefix' => 'FDX',
];

/* optional local override: private/config.local.php (keep credentials out of git) */
if (is_file(__DIR__ . '/config.local.php')) {
  $local = require __DIR__ . '/config.local.php';
  if (is_array($local)) $cfg = array_replace_recursive($cfg, $local);
}
return $cfg;
