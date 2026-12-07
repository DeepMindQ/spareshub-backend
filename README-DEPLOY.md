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

`seed.php` has three modes (P1 — catalogue-preserving upgrades):

| command | what it does | wipes? |
|---|---|---|
| `php seed.php` (or `php seed.php upgrade`, or `/api/seed?token=…&mode=upgrade`) | **the safe default** — ensures the schema (v2…v9 self-upgrade DDL, idempotent) + bootstrap admin/dealer accounts when missing | **nothing** — dealers, listings, stock edits, coupons, orders, payouts, ledger all survive |
| `php seed.php demo` (`&mode=demo`) | reloads the 127-part curated demo catalogue | catalogue tables (refuses once `demo = false`) |
| `php seed.php catalog` (`&mode=catalog`) | refreshes the Indian car DB and (re)generates the 10,200-part catalogue — touches only its own generated range (P1001+) | only generated parts |

First install (cPanel → **Terminal** on most GoDaddy plans):

```
cd ~/private && php seed.php demo && php seed.php catalog
```
- or visit once in a browser:
```
https://yourdomain.com/api/seed?token=YOUR_SEED_TOKEN&mode=demo
https://yourdomain.com/api/seed?token=YOUR_SEED_TOKEN&mode=catalog
```

You should see counts: 18 categories, 15 sellers, 29+ car brands, 300+ models,
**10,327 parts, ~19,800 offers, ~42,000 fitment rows**, 3 coupons — plus the
seeded admin login **and the seeded demo dealer login** (seller s3 — Pune
Genuine Parts Co.). Upgrades apply automatically (v2…v9, safe to re-run on an
existing install); manual migration SQL: `private/upgrade-v2.sql` …
`private/upgrade-v9.sql`.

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

## Step 5c — Acceptance tests on your staging database (recommended)

Three committed suites live in `private/tests/` (each DROPS AND RECREATES the
database it is pointed at — never point them at production; results from the
release run are committed in `private/tests/results/`):

**1. The two-dealer acceptance test** — `staging_mysql_refund_payout.php`
(170 checks): five orders through the real HTTP API in rupees — a partial
return before payout (customer keeps the headlamp, returns the mirror),
a partial return after payout, a quantity-level return (2 of 3 blades),
a full parcel return after payout, and an RTO refund where the dealer never
earned. Asserts the customer refunds (₹ + payment reference), each dealer's
exact kept earnings, opening/closing balances before and after payout,
ledger linkage (every clawback tied to its return case and earning row),
retry idempotency (₹0.00 delta), dispatch guards (unpaid online orders,
AWB-less dispatch, state-machine jumps), the COD policy on every checkout
path, staff role matrix + deactivation + audit log, OTP through the SMS hook
(never displayed), and the second-device view with per-dealer Xpressbees AWB
and invoices.

**2. Razorpay test-mode** — `razorpay_testmode.php` (16 checks): gateway
outage with keys configured, checkout-callback signature verification
(valid + forged), webhook signature verification (valid + forged + replay
idempotency), and the settlement model.

**3. Upgrade from the previous release** — `upgrade_v7_to_v8.php` (24 checks):
clones the v7 release, seeds it with data, deploys the current package over
it, verifies orders/staff/returns/dealer balances survive, runs a fresh order
on the upgraded build, then demonstrates mysqldump backup -> drop -> restore.

**4. P1–P4 + v9 acceptance** — `staging_mysql_p1_p4.php` (88 checks) and
`storefront_outage_test.mjs` (12 checks, node):
P1 catalogue-preserving upgrades (dealer + listing + coupon + price/stock
edit + orders + paid ledger survive two upgrade runs), P2 outage-safe
checkout (no demo fallback in production, basket kept, exactly one server
order on recovery), P3 per-dealer tracking (two dealers, different AWBs on
the same order, AWB correction leaves the other parcel intact), P4 atomic
payouts (two simultaneous pays → one outcome, retry no-ops) and the
payment-vs-expiry race (one winner, consistent order/payment/stock, no
double restore, late payments recorded + flagged for refund), plus the
v9 catalogue (10,327 listings with photo/price/stock/OEM-OES/warranty/
fitment), the complete Indian car DB and the OEM VIN/chassis decoder.

```bash
export SH_TEST_DB_HOST=localhost SH_TEST_DB_PORT=3306
export SH_TEST_DB_USER=YOURUSER SH_TEST_DB_PASS=YOURPASS
php private/tests/staging_mysql_refund_payout.php          # SH_TEST_DB_NAME=fixit_staging_test
SH_TEST_DB_NAME=fixit_razorpay_test SH_TEST_PORT=8801 php private/tests/razorpay_testmode.php
GH_TOKEN=... SH_TEST_DB_NAME=fixit_upgrade_test SH_TEST_PORT=8802 php private/tests/upgrade_v7_to_v8.php
SH_TEST_DB_NAME=fixit_staging_p14 SH_TEST_PORT=8821 php private/tests/staging_mysql_p1_p4.php
node private/tests/storefront_outage_test.mjs              # P2 unit test (needs node 18+)
```
Exit code 0 = accepted. (Needs PHP with pdo_mysql + curl, mysqldump for the
upgrade suite, node for the P2 unit test.)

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

## Dealer settlement (how each dealer's share moves)

At launch Fixit Drive settles dealers **manually through the payout ledger**
(bookkeeping of record):

1. A dealer's parcel is delivered -> the commission engine accrues one ledger
   row per dealer order (`gross - commission - gateway = net`), per-dealer
   commission rates supported.
2. Seven days after delivery (T+7) the row becomes eligible; finance creates
   the payout run from Admin > Finance — rows are claimed **atomically**, so a
   double click or a concurrent run can never pay twice.
3. The bank transfer (RTGS/IMPS) is executed from the store account; finance
   records the **UTR** against the payout run — rows flip to `paid`, the
   dealer is notified with the reference.
4. Refunds claw back against the ledger: one deduped adjustment per return
   case, tied (`return_id`, `src_ledger_id`) to the case and the original
   earning. A dealer who never earned gets no reversal; a full parcel return
   lands the dealer at exactly ₹0; a partial keep claws back only the
   refunded item minus commission.

Razorpay Route (automatic split settlement at capture) can replace steps 2–3
later without schema changes — the `payouts` table already carries
gateway-agnostic references. Until then the payout ledger + UTR entries are
the bookkeeping of record for every dealer payment.

## Upgrading from a previous release

1. Back up first: `mysqldump -u USER -p DBNAME > backup-$(date +%F).sql`
   (restore = drop + recreate the database + `mysql DBNAME < backup.sql` —
   demonstrated in `private/tests/upgrade_v7_to_v8.php`).
2. Upload the new `public_html/` and `private/` over the old files
   (config.local.php holds your credentials — re-check it after the upload).
3. Run `php private/seed.php` once from `private/` — it self-upgrades the
   schema (idempotent ALTERs; `upgrade-v8.sql` is provided for manual import
   via phpMyAdmin instead) and refreshes only catalog tables. Orders, staff
   accounts, return cases, payouts and dealer ledger balances are untouched.
4. Smoke-test: sign in as admin, place a test order, dispatch it with a
   courier + AWB, confirm the ledger accrues.

## Go-live checklist (production release)

- [ ] Domain pointed at the hosting; HTTPS certificate active (cPanel > SSL/TLS)
- [ ] `config.php`: every CHANGE_ME replaced (DB, jwt_secret, app_url, CORS,
      Razorpay keys, seed_token rotated) — credentials never committed to git
- [ ] `private/config.local.php` deleted from production (it is a local override)
- [ ] `otp_debug = false` + `sms_sender` configured (MSG91 example in config.php)
      — OTP codes must never be displayed
- [ ] Razorpay live keys + `webhook_secret` set; webhook URL
      `https://YOURDOMAIN/api/pay/webhook` configured in the Razorpay dashboard
- [ ] Payment simulation off: Admin > Settings has no simulator once real keys
      are set (the API also refuses the simulator when keys are configured
      unless `pay_sim=1` is set explicitly)
- [ ] `demo = false` in config.php — the demo seeder refuses to run
- [ ] `seed.php` / `seed_demo.php` web routes disabled (rotate `seed_token`,
      or delete both files after seeding — CLI still works for reseeding)
- [ ] Cron jobs: hourly `php private/cron.php` + daily
      `mysqldump -u USER -pPASS DBNAME > ~/backups/db-$(date +\%F).sql`
- [ ] Backups: verified a restore on staging (see upgrade test) + rollback
      plan: previous ZIP + last night's dump
- [ ] Staff accounts for Owner/Catalogue/Dispatch/Support/Finance created;
      seeded admin password changed; demo staff removed
- [ ] The three acceptance suites re-run green against the production DB
      credentials on a staging copy
- [ ] Any temporary GitHub token used to deliver the code REVOKED
      (Settings > Developer settings > Personal access tokens)

## Troubleshooting

| Symptom | Fix |
|---|---|
| Storefront loads but stays in demo mode (ribbon visible) | `/api/bootstrap` failing — open it directly; check DB settings in config.php and that Step 5 ran |
| `private_dir_not_found` error | `private/` must sit next to `public_html/` (or inside it) |
| Admin login "not an admin" | the seeded admin email is in config.php — re-run seed.php if changed |
| 500 error, blank page | check cPanel → Errors; confirm PHP 8.1+ in MultiPHP Manager |
| Clean URLs 404 | ensure `.htaccess` uploaded (File Manager → Settings → show hidden files) |
| Razorpay popup doesn't open | check keys in config.php and browser console for errors |

## Daily operations (Admin console v5 — marketplace operations console)

Sign in at `https://yourdomain.com/admin/`. UI language: EN / हिंदी / मराठी (sidebar toggle).

- **Dashboard** — two KPI rows: storefront (revenue / orders / AOV / new
  customers / COD / stock) **and marketplace finance** (commission, take rate,
  payable-to-sellers, delivered GMV, payouts in flight); revenue + orders +
  commission chart; custom date range with previous-period comparison; a
  "needs attention" board that now includes KYC pending, open returns, risk
  flags and flagged content; top-sellers leaderboard with KYC status.
- **Orders** — search + status/payment/date filters + pagination; order drawer with
  per-seller item groups, timeline; update status (cancel restores stock; marking
  delivered materializes the commission ledger), mark COD paid/refunded, add
  courier + tracking number, internal notes, print tax invoice, export CSV.
- **Returns & RTO (new)** — cross-seller arbitration queue: force transitions
  (approve / reject / receive / refund / close) with notes, custom refund amounts
  (books a negative ledger adjustment automatically), dealer notified, export CSV.
- **Risk & fraud (new)** — triage board for auto-raised flags (high-value COD,
  customer order velocity, price gouging) and manual flags on any entity;
  reviewing → confirmed / dismissed workflow; confirming an order flag annotates
  its timeline.
- **Moderation (new)** — flagged reviews / questions / listings queues;
  hide, restore, remove, unflag. Hiding a review instantly recomputes the part's
  public rating.
- **Payouts & Commission (new)** — T+7 settlement queue per seller (with KYC +
  bank readiness), payout runs with bank UTR, cancel/release, and the full
  commission ledger browser (month / seller / status filters, per-seller rollup,
  backfill for historical orders, CSV exports).
- **Sellers** — full add/edit plus **KYC review drawer** (GSTIN/PAN/IFSC format
  checks, masked account numbers, verify / reject / reset with notes),
  **commission override** per seller, **suspend / activate** (suspension hides
  listings marketplace-wide, blocks their cart items and dealer login), and
  **direct dealer messaging**.
- **Products** — thumbnails, filters, image picker, offers manager (now with
  automatic price-gouging flags when a price is > 1.5× MRP or < 30% MRP).
- **Coupons** — create **and edit** percentage / flat / free-shipping coupons.
- **Announcements (new)** — broadcast banners to customers (storefront strip)
  or dealers (notification centre), with expiry dates and one-click deactivate.
- **Customers** — search, order history, block/unblock.
- **Settings** — fees, COD toggle, support contacts **plus marketplace
  economics**: platform commission %, gateway fee %, COD flag threshold, order
  velocity threshold, price-review multiple.
- **Activity log** — every action above is audited (admin, entity, detail, time).

Upgrade SQL for manual phpMyAdmin migration: `private/upgrade-v2.sql`,
`upgrade-v3.sql`, `upgrade-v4.sql`, `upgrade-v5.sql` (only needed if you do NOT
re-run seed.php after uploading this version — the seeder self-upgrades).

## What's new in v5 (backend + business logic)

- **Database** — 4 new tables (`commission_ledger`, `payouts`, `risk_flags`,
  `announcements`), seller columns `kyc_status / kyc_note / commission_pct /
  suspended`, moderation flags on reviews / Q&A / listings. `seed.php`
  self-upgrades existing installs (v2 → v5); manual migration SQL at
  `private/upgrade-v5.sql`.
- **Commission engine** — the ledger materializes automatically when an order is
  marked delivered (per seller, at the seller's effective rate: override →
  platform setting → config). Cancelling reverses accrued rows; refunded returns
  book negative adjustments, so seller dues are always exact.
- **Payout operations** — T+7 eligible queue, payout runs with bank UTR, ledger
  marked paid, dealers notified; the dealer portal payout view reflects real
  paid dates.
- **Seller governance** — KYC workflow with format validation and automatic
  re-verification when GST/bank details change; suspension enforced across dealer
  login (403), catalog, cart and public shop page (404).
- **Risk automation** — checkout raises flags for high-value COD and order
  velocity; listing saves run price-gouging detection; everything lands in the
  admin Risk board.
- **Announcements** — public `GET /api/announcements` powers a dismissible
  storefront banner (persisted per browser); dealer audiences are broadcast into
  the notification centre.
- **Storefront** — announcement banner strip, KYC-verified chip on dealer shops,
  suspended sellers disappear from buy-boxes.

## What's new in v6 (staff, customer accounts, dispatch & catalogue ops)

- **Database** — 4 new tables (`order_shipments`, `catalogue_submissions`,
  `return_events`, `customer_vehicles`) and new columns (`users.staff_role`,
  `users.last_login`, `offers.paused`, `offers.pause_reason`). `seed.php`
  self-upgrades existing installs (v2 → v6); manual migration SQL at
  `private/upgrade-v6.sql`. Existing orders are backfilled with per-dealer
  shipment rows automatically on first read.
- **Employees & permissions** — the owner creates staff accounts in Admin →
  Team with one of four roles: **Catalogue**, **Dispatch**, **Support**,
  **Finance**. The API enforces the matrix on every call: dispatch enters
  courier/AWB and moves shipments; finance alone completes refunds and payouts
  and can change payment status; support handles return cases and messages the
  customer; catalogue reviews dealer submissions and can pause incorrect
  listings. The sidebar and every action button are filtered to match. All
  staff actions land in the activity log with the staff member's name.
- **Admin order management** — find orders by order number, customer phone OR
  tracking number. Every order opens as one card per dealer: that dealer's
  items, payment status, courier, AWB and dispatch status separately, each with
  its own tracking form. Moving shipments rolls the order forward (any
  dispatched → shipped, all delivered → delivered + commission booking).
- **Customer accounts** — mobile-OTP sign-in on the storefront with profile,
  saved addresses (usable at checkout with one tap), saved vehicles (synced to
  the account — the same data appears on any device you sign in from),
  wishlist and order history. My Orders shows each dealer shipment with its own
  parts, invoice (one tax invoice per dealer, with seller GSTIN + HSN), AWB and
  tracking.
- **Checkout & payment outcomes** — the selected dealer, condition, warranty,
  price and delivery charge carry through to checkout. When Razorpay keys are
  not configured, a simulated gateway demonstrates the outcomes: success
  (order confirmed), failure (retry or switch to cash on delivery), cancelled
  (order kept as pending, pay anytime) and gateway-unavailable messaging.
  Disable the simulator with setting `pay_sim=0`.
- **Returns & support** — customers pick the exact item and dealer, enter a
  reason and follow the case from request to resolution on a shared timeline;
  support staff see the same case file, can post messages visible to customer
  and dealer, and refunds show to the customer only after finance completes
  them in the backend.
- **Catalogue review** — dealers propose NEW parts from the Listings screen;
  the catalogue team verifies part numbers and fitment, approves (part goes
  live in customer search immediately, with the dealer's offer) or rejects with
  a reason the dealer must see. Incorrect existing listings can be paused (with
  reason) — paused offers vanish from search and are refused at cart
  validation.

Demo staff accounts (created by `seed_demo.php`, change the passwords):
`catalogue@fixitdrive.local`, `dispatch@fixitdrive.local`,
`support@fixitdrive.local`, `finance@fixitdrive.local` — password
`Staff@12345`. The owner remains `admin@fixitdrive.local`.

## What's new in v7 (production hardening — cross-module rules)

No new dashboards: v7 tightens the rules the existing screens run on.

- **Database** — `dealer_returns.refund_ref` (finance payment reference),
  `order_shipments.return_id` (parcel ↔ return-case link). `seed.php`
  self-upgrades v2 → v7; manual SQL at `private/upgrade-v7.sql`. New order
  status value `partially_delivered` (computed, never set by hand).
- **Per-dealer order outcomes** — the order status is now DERIVED from the
  per-dealer shipments: all delivered → `delivered`; some delivered, others
  cancelled/returned → `partially_delivered`; nothing kept → `cancelled`. An
  order-level "delivered" write no longer force-delivers parcels that never
  shipped — close each shipment from the dispatch queue instead.
- **Commission accuracy** — commission accrues per dealer only when THAT
  dealer's parcel is delivered. A cancelled/returned dealer never accrues, and
  a delivered-then-returned dealer's accrued row is reversed (paid rows get a
  negative adjustment so payout history is never rewritten). Finance-confirmed
  refunds book the negative payout adjustment automatically.
- **Refunds are finance-only, with a payment reference** — a dealer's "refund"
  action now means "part received, refund requested" (`refund_initiated`).
  Only finance can complete it, and only against a payment reference
  (Razorpay id / UTR), stored on the case and shown in the timeline. The
  customer sees "Refunded" only after that confirmation.
- **Tighter staff permissions (API-enforced, mirroring the UI)** — store
  settings are owner-only (`settings.manage`); sellers, KYC, coupons,
  announcements, moderation, risk and the audit log are owner-only
  (`governance.manage`); cancelling orders needs finance (dispatch lost that
  right); customer block/unblock belongs to support.
- **Gateway-down COD policy** — new setting `pay_when_gateway_down`
  (`allow` | `deny`, default `allow`) in Admin → Settings. When the payment
  gateway cannot be reached, the storefront offers the COD fallback only when
  the policy (and `cod_enabled`) allow it; `GET /api/bootstrap` publishes the
  policy, and `pay/simulate` exposes `cod_allowed` per outcome.
- **Verified** — automated production-readiness session (two-dealer order,
  dispatch ships parcel A, parcel B returned, commission for A only, support
  records, finance confirms against a reference, second-device customer view,
  permission denials, gateway-down policy): 59/59; full regression: API 88/88,
  139/139, 131/131; UI 54/54, 64/64, 63/63; storefront 12/12; smoke 15/15.

## What's new in v9 (P1–P4 production fixes + the big catalogue)

- **P1 — catalogue-preserving upgrades.** `seed.php` now defaults to a pure
  schema upgrade (v2…v9) that deletes NOTHING: dealer-created listings,
  price/stock edits, coupons, orders, shipments, payouts and commission
  balances survive every run. The old wipe-and-reload behaviour moved behind
  `php seed.php demo`, and the new `php seed.php catalog` regenerates the
  large catalogue touching only its own id range (P1001+). Both demo loaders
  refuse once `config.php` has `'demo' => false`. Verified: dealer + listing
  + coupon + price/stock edit + delivered order + PAID payout + ledger all
  identical after two consecutive upgrade runs.
- **P2 — safe checkout during an outage.** The storefront no longer falls
  back to demo checkout when the API is expected but unreachable (the old
  `if (!SH.on) return origPlace()` created a fake local order the server
  never saw). With the API down the buyer sees a clear "service unreachable —
  your basket is saved" message and keeps everything; every checkout attempt
  re-tries hydration, so the same button places exactly ONE server order the
  moment service returns, and the confirmation screen appears only after the
  order is saved. Demo behaviour is preserved on pure static hosting
  (github.io). Verified by `storefront_outage_test.mjs` (12 checks, node) +
  e2e in the staging suite.
- **P3 — per-dealer tracking.** `dealer/order_action ship` now writes the
  courier + AWB on the dealer's OWN `order_shipments` row (v8 dispatch state
  machine honoured, AWB corrections allowed while the parcel is in transit)
  instead of the shared `orders.courier/tracking_no` columns — two dealers in
  one order each keep their own tracking, and a correction by one never
  touches the other's parcel. Dealer order lists show the dealer's own
  tracking; admin dispatch queue and the customer order view show every
  parcel. The shared columns are no longer written by dealer ships.
- **P4 — simultaneous finance and stock updates.**
  * Payout completion (`admin/payout_action pay`) is one transaction with a
    row lock and a conditional claim on `status='processing'`: the payouts
    UPDATE and the commission_ledger UPDATE succeed or fail together, and two
    simultaneous pays produce exactly one outcome (the loser gets 409; a
    retry after success is a clean no-op — one audit entry, one notification,
    no double ledger flip).
  * Payment confirmation (pay/verify, pay/webhook and the demo simulator)
    goes through the new atomic `order_payment_claim()`; the cron expiry job
    claims the same row with a conditional UPDATE. A payment arriving during
    expiry leaves order, payment and stock consistent with exactly one
    winner — a late captured payment is recorded (`payment_after_cancel`
    event + `paid` status) and flagged high-severity to finance for refund,
    never re-confirmed; stock is never restored or reserved twice.
- **9,999+ parts catalogue.** `php seed.php catalog` deterministically
  generates 10,200 listings on top of the 127 curated ones — **10,327 parts**,
  each with a photograph (category image pool), ₹ price band, stock, OEM +
  OES references, warranty wording and fitment matched to specific Indian car
  models (~19,800 dealer offers, ~42,000 fitment rows, ~7,550 model-matched +
  ~2,780 universal parts).
- **Complete Indian car DB.** 29 brands / 300+ models with year ranges, fuel
  types (Petrol / Diesel / CNG / Electric / Hybrid) and trim variants — every
  brand from Maruti Suzuki to Citroën, current models plus the 1990s–2010s
  fleet people actually buy spares for.
- **VIN / chassis decoder (beta, OEM-based).** `POST /api/vin/decode` maps
  the chassis WMI prefix to the brand (verified against the public SAE/WMI
  list: MA3 Maruti Suzuki, MAT Tata, MA1 Mahindra, MAL Hyundai, MZB Kia,
  MBJ Toyota, MAK Honda, MEE Renault, MZ7 MG, MEX VW/Skoda, MDH Nissan,
  MCA Jeep, MAJ Ford, MAH Fiat, MA6/MCB GM India…) and the standard
  position-10 year code, then offers the brand's models of that year as
  one-tap candidates with live parts counts; picking a model activates the
  exact-fit catalogue. Patterns live in the `vin_patterns` table (seeded from
  `private/vin_db.php`, admin-extensible, never deleted) and the storefront
  uses the server decoder in live mode.
- **Verified** — v8 suite re-run on the v9 codebase: **170/170**; v7→v8
  upgrade + backup/restore suite: **24/24**; new P1–P4 + v9 staging suite:
  **88/88** (+12 node checks). Run records in `private/tests/results/`.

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
