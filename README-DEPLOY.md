# Fixit Drive — GoDaddy Deployment Guide

Turn the Fixit Drive storefront into a **fully functional e-commerce website** on GoDaddy
Linux hosting (Web Hosting / Business Hosting — any plan with cPanel + PHP + MySQL).
Total setup time: about 30 minutes.

**Stack:** PHP 8.x + MySQL (no Composer, no Node, no frameworks — works on any cPanel
shared host). The existing storefront (HTML/JS) is kept 1:1 and becomes live through
`api.js`: catalog, login, cart, coupons, orders, stock and payments all move to the
database.

---

## What's in the package

```
spareshub-godaddy/
├── public_html/          ← upload the CONTENTS into public_html (or www)
│   ├── index.html …      storefront (demo + api.js integration + guard.js)
│   ├── img/              product images
│   ├── api/              REST API (single entry, .htaccess router)
│   ├── admin/            admin console (yourdomain.com/admin/)
│   ├── dealer/           dealer portal (yourdomain.com/dealer/)
│   ├── api.js            storefront ↔ API bridge (live mode)
│   └── guard.js          brand-dropdown safety net
├── private/              ← upload NEXT TO public_html (same level), never web-accessible
│   ├── config.php        ← EDIT: database, secrets, Razorpay keys, dealer login
│   ├── bootstrap.php     core library (db, auth, pricing)
│   ├── schema.mysql.sql  database structure
│   ├── seed.php          imports catalog (127 parts, 175 models, 15 sellers)
│   ├── seed.json         catalog data
│   ├── cron.php          hourly housekeeping
│   └── api/              endpoint modules (catalog, auth, orders, admin, dealer)
└── README-DEPLOY.md      this file
```

---

## Step 1 — Buy / confirm hosting

- GoDaddy **Web Hosting (Linux)** — Deluxe or Ultimate recommended, or **Business
  Hosting** if you expect heavy traffic. Economy works for testing.
- Domain: point it to the hosting plan (automatic when bought together).
- cPanel is required (all GoDaddy Linux shared plans have it).

## Step 2 — Create the MySQL database

1. cPanel → **MySQL Database Wizard**.
2. Database name: `spareshub` (cPanel prefixes it, e.g. `fixituser_spareshub`).
3. User + password: create and note them down. Grant **ALL PRIVILEGES**.
4. Leave host = `localhost` (GoDaddy default).

## Step 3 — Upload the files

1. cPanel → **File Manager** → open your home directory (one level ABOVE `public_html`).
2. Upload `spareshub-godaddy.zip` there → right-click → **Extract**.
   You should end up with:
   - `/home/CPUSER/private/…`
   - `/home/CPUSER/public_html/…`
   (If your host only exposes `public_html`, upload the whole `private/` folder INTO
   `public_html` — the API finds it there too and `private/.htaccess` blocks web access.)
3. Make sure the site opens: `https://yourdomain.com` (storefront loads, still in demo
   mode until Steps 4–5).

## Step 4 — Configure

cPanel → File Manager → `private/config.php` → **Edit**:

| Setting | What to put |
|---|---|
| `db.name / user / pass` | from Step 2 (include the cPanel prefix) |
| `app_url` | `https://yourdomain.com` |
| `cors_origins` | `['https://yourdomain.com']` |
| `jwt_secret` | any long random string (use Password Generator) |
| `seed_token` | any random string (used once in Step 5) |
| `store.*` | support phone/email, sender email |
| `razorpay.*` | leave empty for now (COD mode) — see Step 8 |

Also set PHP version: cPanel → **MultiPHP Manager** → select domain → **PHP 8.1 or newer**.

## Step 5 — Import the catalog (seed)

Either:
- cPanel → **Terminal** (available on most GoDaddy plans):
  ```
  cd ~/private && php seed.php
  ```
- or visit once in a browser:
  ```
  https://yourdomain.com/api/seed?token=YOUR_SEED_TOKEN
  ```

You should see counts: 18 categories, 15 sellers, 21 car brands, 175 models,
127 parts, 293 offers, 580 fitment rows, 3 coupons — plus the seeded admin login
**and the seeded demo dealer login** (seller s3 — Pune Genuine Parts Co.).
The seeder also applies the **v2 schema upgrade** (users.is_blocked,
orders.courier/tracking_no, admin_log) and the **v3 upgrade**
(sellers.email/password_hash — dealer portal logins) automatically — safe to
re-run on an existing install. Manual migration SQL: `private/upgrade-v2.sql`,
`private/upgrade-v3.sql`.

**Then change `seed_token` in config.php** (prevents re-running).

### Step 5b — Demo transactions (optional, pre-launch only)

To make the admin console show meaningful numbers before you have real orders:

```
cd ~/private && php seed_demo.php
```
or `https://yourdomain.com/api/seed_demo?token=YOUR_SEED_TOKEN`

Creates 15 demo customers and ~42 orders spread over the last 45 days (all
statuses, COD/online mix, coupons, courier tracking, backdated timelines).
It **wipes all existing orders** — run it only before go-live, never after
real orders exist.

## Step 6 — SSL

1. cPanel → **SSL/TLS Status** → **Run AutoSSL** (free Let's Encrypt).
2. Edit `public_html/.htaccess`, uncomment the two `force HTTPS` lines.

## Step 7 — First test drive

- Open `https://yourdomain.com` — the demo ribbon disappears = **live mode active**.
- Add a part to cart → checkout → enter your phone → the OTP appears in a toast
  (debug mode) → address → place order.
- Open `https://yourdomain.com/admin/` → sign in with the seeded admin
  (email + password printed by the seeder) → your order appears on the dashboard.
  **Change the admin password immediately** (top-right → Password).
- Open `https://yourdomain.com/dealer/` → sign in with the seeded demo dealer
  (`dealer@fixitdrive.local` / `Dealer@12345`) → the order appears under
  **Orders → awaiting acceptance** → Accept → Ship with courier + tracking.
  **Change the dealer password immediately** (Store → Change password).

## Step 8 — Real payments (Razorpay)

1. Create an account at dashboard.razorpay.com → complete KYC (business documents +
   GSTIN; 2–5 working days).
2. Settings → API Keys → Generate → copy **Key ID** and **Key Secret** into
   `private/config.php`.
3. Settings → Webhooks → add `https://yourdomain.com/api/pay/webhook`,
   event `payment.captured`, and set the same **webhook secret** in config.php.
4. UPI / cards / net banking are now live at checkout (Razorpay popup).

Until keys are added, all orders simply record as cash-on-delivery — nothing breaks.

## Step 9 — Real SMS OTP (replace debug mode)

1. Create an account at MSG91 / Fast2SMS / Twilio (all work from India).
2. In `private/config.php`, fill the `sms_sender` callback:

```php
'sms_sender' => function (string $phone, string $text): bool {
    // example with MSG91's send API — adapt to your provider
    $ch = curl_init('https://api.msg91.com/api/v2/sendsms');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['authkey: YOUR_MSG91_AUTH_KEY', 'Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode([
            'sender' => 'FIXDRV', 'route' => '4', 'country' => '91',
            'sms' => [['message' => $text, 'to' => [$phone]]],
        ]),
        CURLOPT_TIMEOUT => 15,
    ]);
    return curl_exec($ch) !== false;
},
```

3. Set `'otp_debug' => false` — codes now go only by SMS.

## Step 10 — Cron (housekeeping)

cPanel → **Cron Jobs** → add, once per hour:

```
/usr/local/bin/php /home/CPUSER/private/cron.php
```

(asks GoDaddy support for the exact PHP path if that one fails: `which php` in Terminal)

It cancels online orders unpaid for 60+ minutes (restores stock) and cleans old OTPs.

---

## Go-live checklist

- [ ] `seed_token` and `jwt_secret` changed from defaults
- [ ] Admin password changed
- [ ] `otp_debug` = false (SMS configured)
- [ ] HTTPS forced
- [ ] Razorpay keys + webhook set
- [ ] Test order placed end-to-end and visible in Admin → Orders
- [ ] Store email addresses in config point to a real mailbox (cPanel → Email Accounts)
- [ ] Legal pages (Privacy, Terms, Returns) added to the storefront footer

## Cost summary (indicative)

| Item | Typical cost |
|---|---|
| GoDaddy hosting (Linux shared) | ~₹150–400/month |
| Domain (.in / .com) | ~₹400–1,200/year |
| Razorpay | ~2% per transaction (check current pricing) |
| SMS OTP (MSG91 etc.) | ~₹0.15–0.30 per SMS |
| MySQL, PHP, SSL, cron | included with hosting |

## Troubleshooting

| Symptom | Fix |
|---|---|
| Storefront loads but stays in demo mode (ribbon visible) | `/api/bootstrap` failing — open it directly; check DB settings in config.php and that Step 5 ran |
| `private_dir_not_found` error | `private/` must sit next to `public_html/` (or inside it) |
| Admin login "not an admin" | the seeded admin email is in config.php — re-run seed.php if changed |
| 500 error, blank page | check cPanel → Errors; confirm PHP 8.1+ in MultiPHP Manager |
| Clean URLs 404 | ensure `.htaccess` uploaded (File Manager → Settings → show hidden files) |
| Razorpay popup doesn't open | check keys in config.php and browser console for errors |

## Daily operations (Admin console v2)

Sign in at `https://yourdomain.com/admin/`. UI language: EN / हिंदी / मराठी (sidebar toggle).

- **Dashboard** — KPI cards for 7/30/90-day windows with deltas, revenue + orders
  chart (SVG), category mix, top sellers, and a "needs attention" panel
  (orders to confirm, COD to collect, out-of-stock, expiring coupons).
- **Orders** — search + status/payment/date filters + pagination; order drawer with
  per-seller item groups, timeline; update status (cancel restores stock), mark COD
  paid/refunded, add courier + tracking number, internal notes, print tax invoice,
  export CSV.
- **Products** — thumbnails, category/status filters, pagination, bulk
  activate/deactivate, image picker from the store library, and a per-product
  **offers manager** (multiple sellers × condition × price × stock × ETA).
- **Sellers** — full add/edit (city, rating, plan, verification) with marketplace
  stats (offers, parts, revenue share).
- **Coupons** — create **and edit** percentage / flat / free-shipping coupons with
  validity windows, usage limits and EN/HI/MR labels; one-click deactivate.
- **Customers** — search, order history + saved addresses, block/unblock
  (blocked users cannot log in).
- **Settings** — shipping/bulky/remote fees, free-shipping threshold, COD
  on/off, support contacts — applied to new checkouts immediately.
- **Activity log** — who changed what and when (orders, products, offers,
  sellers, coupons, customers, settings).

An upgrade SQL for manual phpMyAdmin migration is at `private/upgrade-v2.sql`
and `private/upgrade-v3.sql` (only needed if you do NOT re-run seed.php after
uploading this version).

## Daily operations (Dealer portal v4)

Sign in at `https://yourdomain.com/dealer/`. UI language: EN / हिंदी / मराठी.
Each seller/dealer sees ONLY their own data (separate seller-scope tokens;
dealer logins cannot reach admin or customer APIs).

- **Dashboard** — revenue / orders / AOV / buy-box win-rate KPIs, 7/30/90-day
  windows **or a custom date range with previous-period comparison**, revenue +
  orders chart, action centre (accept / ship / low stock / open returns),
  listing funnel (views → questions → sold, CVR), revenue by car make,
  stock-out impact estimate, category mix and best sellers.
- **Listings** — offers with quality score, view counters, low-stock thresholds
  and "cheapest / market lowest" comparison. Single edit, **inline bulk edit**
  (price / stock / threshold, save all at once) and **bulk CSV upload**
  (template with your own part IDs downloads from the portal; per-row error
  report). Competing dealers are notified automatically when you undercut them.
- **Orders** — bulk accept with one tap, bulk invoice printing, per-order buyer
  messaging thread, print-ready **shipping label with order barcode** and
  **GST tax invoice** (GSTIN, HSN per part, commission line).
- **Returns & RTO** — return/RTO queue with a full lifecycle
  (requested → approved → received → refunded / rejected / closed), value-at-
  risk KPIs and automatic notifications when buyers open requests.
- **Payouts** — settlements (gross − commission − gateway = net, T+7),
  **TCS u/s 52 statement** per month (inter/intra-state split) and payout
  account summary.
- **Promotions** — dealer-run coupon codes (percent or ₹ flat, min order, cap,
  usage limit, validity window). Codes apply to YOUR items in the customer's
  cart and are validated server-side at checkout.
- **Reviews / Q&A** — reply to customer reviews; answer fitment questions
  ("will this fit my i20?"); replies and answers appear on the storefront
  product page.
- **Store** — profile, **business & GST details** (GSTIN / PAN / pickup
  address / bank / UPI — validated, used on invoices and TCS), public shop
  page link, **vacation mode** (pauses your listings marketplace-wide), and
  password change.
- **Notifications** — bell centre: new orders, low stock, price undercuts,
  returns, questions, reviews, payout releases (polled every 60 s).

Storefront side: every product page links to the dealer's **public shop page**
(`/#/shop/{id}`) from "Sold by"; product pages show live reviews + Q&A; buyers
can ask questions, write reviews and open return requests.

Schema for the v4 tables ships in `private/upgrade-v4.sql` (also applied
automatically by `seed.php`): returns, reviews, Q&A, order messages,
notifications, promotions, seller business/GST/bank fields, part HSN codes,
offer view counters and low-stock thresholds.

Dealer economics live in `private/config.php` (`commission_pct`,
`gateway_fee_pct`); a row with the same key in the `settings` table overrides
the config value. To give a REAL seller a login: Admin → Sellers → add the
seller, then set `sellers.email` + `sellers.password_hash` (or reuse the
seeder pattern).

## Security notes

- All SQL through PDO prepared statements; all output escaped in the admin UI.
- Passwords hashed with `password_hash()`; tokens are HS256 JWTs with 30-day expiry.
- OTP rate-limited (3 per 10 min per number, 5 wrong attempts, 5-minute expiry).
- Stock is decremented atomically at order time (overselling impossible).
- `private/` is outside the web root + denied by `.htaccess`.
- Recommended extras before scale: cPanel backup schedule, Cloudflare in front
  (free CDN + DDoS protection), and fail2ban-style rate limiting on /api/auth.

### Admin employee access and dealer shipments

Apply `private/upgrade-v5.sql` before deploying these PHP changes to an existing database. Fresh databases include the shipment table in both schema files. Existing order-level tracking remains available as historical information. Historical multi-dealer tracking must be matched to a dealer using fulfilment records.

Sign in at `/admin/` as an existing administrator and open Employees to create a staff login, assign a role or deactivate an employee. Dispatch staff can read orders and dispatch paid seller parcels. Support and finance staff have order lookup access. Catalogue staff can maintain parts and offers. The owner retains employee management and configuration permissions. The authenticated order response includes a `shipments` array keyed by each entry's `seller_id`.

### Catalogue review

On an existing v5 database apply `private/upgrade-v6.sql` once before deploying this revision. Verify that the database user can create views. Existing offers retain approved status. Only offers from verified dealers are published. Check current dealer verification in Admin → Sellers before switching traffic. New dealer offers, including CSV uploads, enter Catalogue review. Owners and catalogue employees can approve, reject with a reason, pause or restore individual offers. Price and stock updates on an existing offer preserve its review status.
