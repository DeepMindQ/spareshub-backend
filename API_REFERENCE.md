# Fixit Drive API — Reference (v1.0 + v5 ops console + v6 staff/accounts)

Base URL: `https://yourdomain.com/api`
All responses are JSON. `ok: true` on success; errors look like
`{"ok":false,"error":"code"}` with HTTP 4xx/5xx.

Authentication: send `Authorization: Bearer <token>` (from OTP verify / login).

## Public

| Method | Path | Body / Query | Returns |
|---|---|---|---|
| GET | `/bootstrap` | — | full catalog in the storefront's data shape (cats, carDB, sellers, parts, coupons) + store settings. v5: sellers carry `suspended` + `kyc_verified`; suspended sellers' offers are excluded |
| GET | `/products` | `?q=&cat=&brand=&min=&max=&model=&deal=1&sort=feat\|price_l\|price_h\|rating\|new&page=&limit=` | paged product list |
| GET | `/products/{id}` | — | product + offers (per seller/condition) + fitment |
| GET | `/announcements` | — | v5: active customer-facing announcements `[{id,title,body,at}]` (powers the storefront banner) |
| POST | `/vin/decode` | `{vin}` | **v9 (beta)** OEM chassis decoder: `{brand, wmi, year?, confidence, candidates:[{model, year_from, year_to, fuels, parts_ready}]}`. Brand from the WMI prefix (verified SAE/WMI list — MA3 Maruti Suzuki, MAT Tata, MA1 Mahindra, MAL Hyundai, MZB Kia, MBJ Toyota, MAK Honda, MEE Renault, MZ7 MG, MEX VW/Skoda, MDH Nissan, MCA Jeep/Citroën, MAJ Ford, MAH Fiat, MA6/MCB GM India…), year from the standard position-10 code on 17-char VINs; candidates are the brand's models of that year with live parts counts — the storefront activates exact-fit parts for the chosen model. `422 vin_unknown_make` / `vin_too_short` degrade gracefully |
| GET | `/vin/patterns` | — | **v9** the decoder's pattern table (admin/debug helper) |

## Auth

| Method | Path | Body | Returns |
|---|---|---|---|
| POST | `/auth/otp` | `{phone}` | `{sent, debug_code?}` — code valid 5 min, 3 requests / 10 min |
| POST | `/auth/verify` | `{phone, code}` | `{token, user}` — creates the customer on first login |
| POST | `/auth/register` | `{name, email, phone, password}` | `{token, user}` |
| POST | `/auth/login` | `{login, password}` | `{token, user}` (login = email or phone) |
| GET | `/me` 🔒 | — | profile + order history (with per-dealer shipments) + saved addresses + saved vehicles |
| PUT | `/me` 🔒 | `{name?, email?, current_password?, password?}` | updated profile |

## Commerce

| Method | Path | Body | Returns |
|---|---|---|---|
| POST | `/coupon/check` | `{code, subtotal}` | `{discount, free_ship, labels}` |
| POST | `/cart/validate` | `{items:[{pid,seller,cond,qty}], coupon, pin}` | server-priced cart + stock check |
| POST | `/orders` 🔒 | `{items, addr:{...} \| addr_id, pay: cod\|upi\|card\|nb, coupon?, vehicle?}` | `{order, pay?}` — `addr_id` uses a saved address; one shipment row per dealer is created. When Razorpay is configured `pay={key, order_id, amount}`; without keys `pay={sim:true, order_no, amount}` for the simulated gateway (outcome screens) |
| GET | `/orders/{order_no}` 🔒 | — | order detail + timeline (owner or admin) |
| POST | `/pay/verify` | `{order_no, razorpay_order_id, razorpay_payment_id, razorpay_signature}` | marks the order paid after HMAC verification — **v9 (P4)** through the atomic `order_payment_claim`: idempotent (`claim: already_paid` on retry), and a payment landing after auto-cancel is recorded as `payment_after_cancel` (order stays cancelled, `payment_status=paid`, high-severity risk flag for the refund) instead of re-confirming a cancelled order |
| POST | `/pay/webhook` | Razorpay webhook (signature header) | idempotent payment capture (same atomic claim as pay/verify) |
| GET | `/wishlist` 🔒 | — | part ids |
| POST/DELETE | `/wishlist/{pid}` 🔒 | — | toggle |
| POST | `/returns` 🔒 | `{order_no, part_id, seller_id, kind: return\|rto, qty?, reason, comment?}` | opens a return case for ONE item of one dealer's line. **v8**: `qty` (default = full line) is capped so total returned units never exceed the quantity ordered (`409 return_qty_exceeded`); the case tracks item + quantity, `amount = price × qty`; per-item return status rides on each shipment's items (`ret`, `ret_open`) |

🔒 = requires Bearer token.

## Admin (role = admin)

| Method | Path | Notes |
|---|---|---|
| GET | `/admin/stats` | revenue, orders by status, low stock, top parts, recent orders. **v5**: `finance` (commission accrued/paid, seller dues, take rate, GMV), `governance` (KYC pending, open returns, risk flags, flagged content), `top_sellers` (30-day GMV leaderboard) |
| GET | `/admin/series?days=` or `?from=&to=` | **v5**: custom date range, per-day `commission`, previous-period `cmp` totals, `top_sellers` |
| GET | `/admin/orders?status=&q=` | order list |
| PUT | `/admin/orders/{id}` | `{order_status}` or `{payment_status}` — cancel restores stock (finance-only). **v7**: order status is DERIVED from the per-dealer shipments — `delivered` only when every parcel is delivered, `partially_delivered` when some were cancelled/returned; an order-level `delivered` with open parcels is reverted (use the dispatch queue). Commission materializes per DELIVERED dealer only |
| GET | `/admin/products?q=&cat=` | product list with stock/offer counts |
| POST | `/admin/products` | create (`{id?, name, brand, cat, price, mrp, oem, descr, img, warranty, deal?, is_active, offer?{seller,cond,price,stock}}`) |
| PUT | `/admin/products/{id}` | partial update (missing fields keep current values) |
| DELETE | `/admin/products/{id}` | soft delete (is_active = 0) |
| POST | `/admin/offers` | `{part_id, seller_id, cond, price, stock, eta, wty}` upsert. **v5**: auto price-gouging check (flags > `gouge_multiple`×MRP or < 30% MRP) |
| GET | `/admin/offers?part_id=` or `?flagged=1` | offers of one product, **v5** or the flagged-price review queue |
| GET | `/admin/sellers` · PUT `/admin/sellers/{id}` | list (v5: + `kyc_status`, `returns_open`, `ledger_due`, `commission_pct`, `suspended`) / partial update |
| POST | `/admin/seller_kyc` | **v5** `{id, status: pending\|verified\|rejected, note?}` — verification also lifts the storefront verified badge |
| POST | `/admin/seller_action` | **v5** `{id, action: suspend\|activate\|commission, commission_pct?}` — suspension hides listings, blocks cart + dealer login |
| POST | `/admin/dealer_message` | **v5** `{id, title, body}` — direct message into the dealer notification centre |
| GET | `/admin/coupons` · POST `/admin/coupons` | list / create-or-update |
| GET | `/admin/customers` | customers with order counts and spend |
| GET | `/admin/returns?status=&kind=&seller=&q=` | **v5** all returns & RTO across sellers + open counts |
| POST | `/admin/return_action` | **v5** arbitration `{id, action: approve\|reject\|receive\|refund\|close, refund?, note?}` — **v7**: refund (finance-only) additionally requires `refund_ref` (Razorpay payment id / UTR); completing it books the deduped negative ledger adjustment and stores the reference on the case. **v7.1**: the dealer's shipment is marked `returned` ONLY when the refund covers the whole parcel value — a partial keep leaves the parcel delivered and the dealer keeps the retained items' earnings; retries hit `409 already_resolved` and never touch the ledger twice. **v8**: the finance refund is ATOMIC (case + ledger + shipment + timeline in ONE transaction — any failure leaves the case pending with nothing booked), validates `0 < refund ≤ case amount` (`422 refund_exceeds_case`) and refuses refunds on orders whose payment was never received (`409 order_not_paid`); the payment reference is normalized to upper case and stored with the case. Every clawback is tied to its origin (`return_id` + `src_ledger_id` on the ledger row); a dealer who never earned a credit gets no reversal |

| GET | `/admin/reviews?flagged=1&status=&seller=` | **v5** review moderation queue |
| POST | `/admin/review_moderate` | **v5** `{id, action: hide\|restore\|flag\|unflag\|delete, reason?}` — hide/restore/delete recompute the part's public rating |
| GET | `/admin/qa?flagged=1&pending=1` | **v5** question moderation queue |
| POST | `/admin/qa_moderate` | **v5** `{id, action: remove\|flag\|unflag, reason?}` |
| POST | `/admin/offer_moderate` | **v5** `{part_id, seller_id, cond, action: flag\|unflag, reason?}` |
| GET | `/admin/risk?status=&severity=&kind=` | **v5** risk & fraud flags with status counts |
| POST | `/admin/risk_flag` | **v5** manual flag `{kind: order\|seller\|customer\|review\|part\|offer, entity_id, reason, severity?, seller_id?}` |
| POST | `/admin/risk_action` | **v5** `{id, status: reviewing\|dismissed\|confirmed, note?}` — confirming an order flag annotates the order timeline |
| GET | `/admin/payouts/queue` | **v5** T+7 settlement queue per seller (items, gross, commission, net, oldest, KYC + bank readiness) |
| POST | `/admin/payout_create` | **v5** `{seller_id, ledger_ids?[]}` — creates a payout run (status `processing`), attaches ledger rows, notifies the dealer. **v7.1**: rows are claimed inside a transaction (a concurrent/duplicate run gets `409 payout_conflict`) |
| GET | `/admin/payouts?status=&seller=` | **v5** payout run history + processing/paid sums |
| POST | `/admin/payout_action` | **v5** `{id, action: pay, utr}` marks paid (ledger rows → paid, dealer notified) or `{action: cancel, note?}` releases rows back to the queue |
| GET | `/admin/commission?month=&seller=&status=&kind=` | **v5** commission-ledger browser + summary + per-seller rollup; **v8**: rows carry `return_id` + `src_ledger_id` — every reversal tied to its return case and original earning |
| POST | `/admin/commission_backfill` | **v5** materializes ledger rows for delivered orders that pre-date the ledger (idempotent) |
| GET/POST | `/admin/announcements` | **v5** list / create `{title, body, audience: dealers\|customers\|all, expires_at?}` (dealer audiences are broadcast into the notification centre) / toggle `{id, active}` |
| GET/PUT | `/admin/settings` | fees + **v5** marketplace economics (`commission_pct`, `gateway_fee_pct`, `cod_flag_above`, `velocity_orders`, `gouge_multiple`) + **v7** `pay_when_gateway_down` (`allow`\|`deny`). Owner-only (`settings.manage`) |
| GET | `/admin/export?type=` | orders / products / customers + **v5** `commission`, `payouts`, `returns` CSVs |

### v5 business rules (enforced server-side)

- **Commission ledger** — one row per delivered order × seller, at the seller's
  effective rate (seller override → `commission_pct` setting → config default).
  `net = gross − commission − gateway` exactly matches the dealer payout view.
- **Payouts** — admin creates runs from the T+7 eligible queue; paying with a UTR
  marks the ledger rows paid and the dealer's payout view reflects the real date.
- **Seller suspension** — a suspended seller's offers vanish from the catalog and
  cart (`part_unavailable`), the shop page 404s and dealer login returns
  `account_suspended` (403).
- **KYC** — editing GSTIN/PAN/bank details after verification re-opens KYC
  automatically (`kyc_reopened: true`).
- **Auto risk flags** — COD orders above `cod_flag_above` (₹15,000) and customer
  velocity ≥ `velocity_orders` (3/24h) raise flags on checkout; price-gouging
  detection flags listings above `gouge_multiple`×MRP (1.5) or below 30% MRP.

## Dealer portal (seller scope)

Authentication is separate from customers/admins: `POST /dealer/login`
`{email, password}` (accounts live in the `sellers` table) returns a token with
claims `{sid, scope:'dealer'}`. Dealer tokens work ONLY on `/dealer/*` routes —
they are rejected by `/me` and `/admin/*`; customer/admin tokens are rejected
by `/dealer/*`.

| Method | Path | Notes |
|---|---|---|
| POST | `/dealer/login` | `{email, password}` → `{token, dealer}` |
| GET | `/dealer/me` 🔑 | profile (name, city, type, rating, plan, verified…) |
| GET | `/dealer/stats` 🔑 | rev30 + delta, orders30, aov, pending_accept, to_ship, low stock, payout snapshot |
| GET | `/dealer/series?days=30` 🔑 | daily revenue/orders series + category mix + top parts (dealer's items only) |
| GET | `/dealer/offers` 🔑 | own listings with `lowest_price` / `cheapest` flags |
| POST | `/dealer/offers` 🔑 | upsert `{part_id, cond, price, stock, eta, preorder?}` (cond must be offered for the part) |
| DELETE | `/dealer/offers/{id}` 🔑 | remove own listing |
| GET | `/dealer/parts?q=` 🔑 | part search for "add listing" (id, name, oem, conds, mrp) |
| GET | `/dealer/orders?status=&q=&page=` 🔑 | orders containing own items: `my_items`, `my_gross`, `needs_accept`, `can_ship`, `multi_seller` |
| POST | `/dealer/order_action` 🔑 | `{oid, action:'accept'}` → event + auto-confirm for single-seller orders; `{oid, action:'ship', courier, tracking}` → courier/tracking stored, single-seller orders become `shipped` |
| GET | `/dealer/payouts` 🔑 | computed settlements: gross − commission (`commission_pct`, default 12%) − gateway fee (`gateway_fee_pct`, 2% prepaid only) = net, released T+7 after delivery |
| GET | `/dealer/export?type=settlements` 🔑 | settlements CSV (UTF-8 BOM) |
| PUT | `/dealer/profile` 🔑 | `{name?, city?, type?, spec?}` |
| POST | `/dealer/password` 🔑 | `{current, new}` (min 8 chars) |
| GET | `/dealer/notifications` 🔑 | notification centre (list + unread count) |
| POST | `/dealer/notifications_read` 🔑 | `{id?}` — mark one / all as read |
| GET | `/dealer/returns?status=` 🔑 | returns & RTO queue + open / open_value summary |
| POST | `/dealer/return_action` 🔑 | `{id, action: approve\|reject\|receive\|refund\|close, refund?, comment?}` (state machine enforced). **v7**: `refund` = dealer confirms the part is back and REQUESTS the refund → status `refund_initiated`; only finance can complete it against a payment reference |
| GET | `/dealer/reviews?filter=pending` 🔑 | reviews on own listings (+avg, pending) |
| POST | `/dealer/review_reply` 🔑 | `{id, reply}` |
| GET | `/dealer/enquiries?filter=pending` 🔑 | fitment questions (+pending count) |
| POST | `/dealer/enquiry_answer` 🔑 | `{id, answer}` |
| POST | `/dealer/order_note` 🔑 | `{oid, body}` — message the buyer on an order |
| GET | `/dealer/analytics?from=&to=` 🔑 | custom-range series + previous-period compare + buy-box + funnel + car-make mix + stock-out impact (≤ 366 days) |
| GET | `/dealer/bulk_template` 🔑 | CSV template with YOUR part IDs as examples |
| POST | `/dealer/bulk_upload` 🔑 | `{csv}` — up to 500 rows, per-row error report |
| POST | `/dealer/bulk_update` 🔑 | `{updates:[{id, price?, stock?, low_th?}]}` — inline bulk edit |
| GET/PUT | `/dealer/business` 🔑 | GSTIN / PAN / phone / pickup address / bank / UPI / shop tagline (validated). **v5**: changing GST/bank after verification re-opens KYC |
| POST | `/dealer/vacation` 🔑 | `{on:bool}` — pause/resume listings marketplace-wide |
| GET | `/dealer/promos` 🔑 | own promotion codes |
| POST | `/dealer/promos` 🔑 | create/update `{code, kind:pct\|flat, value, min_order?, max_discount?, max_uses?, active?, starts_on?, ends_on?}` (≤ 60%) |
| DELETE | `/dealer/promos/{id}` 🔑 | remove own promotion |
| GET | `/dealer/tcs?month=YYYY-MM` 🔑 | TCS u/s 52 statement (inter/intra split, GSTIN) |
| GET | `/dealer/invoice?id=` 🔑 | GST tax invoice payload (HSN per item, GSTIN, commission) |

**Public storefront v4** (no token):

| Method | Path | Notes |
|---|---|---|
| GET | `/shop/{seller_id}` | dealer public shop page: info, vacation flag, listings, review stats. **v5**: `kyc_verified` badge flag; suspended shops 404 |
| GET | `/reviews/{part_id}` | visible reviews incl. dealer replies |
| GET | `/qa/{part_id}` | answered fitment questions |
| POST | `/reviews` 🔒 | customer writes a review `{part_id, seller_id, rating, title?, body}` |
| POST | `/qa` 🔒 | customer asks a question `{part_id, seller_id, question}` |
| POST | `/part_view` | view counter `{part_id, seller_id?}` |
| POST | `/returns` 🔒 | customer return/RTO request `{order_no, part_id, seller_id, kind:return\|rto, reason, comment?}` |

🔒 = requires customer Bearer token. `POST /coupon/check` now also resolves
**dealer promotion codes** (seller-scoped discount) when the code is not a
platform coupon.

🔑 = requires dealer Bearer token.

## v6 — Customer accounts, payments, staff & operations

### Customer account (mobile-OTP session)

| Method | Path | Body | Returns |
|---|---|---|---|
| GET | `/addresses` 🔒 | — | saved address book |
| POST | `/addresses` 🔒 | `{name, phone, pin, addr, city, state, landmark?, is_default?}` | created/updated book |
| PUT | `/addresses/{id}` 🔒 | same fields | updated book (is_default demotes others) |
| DELETE | `/addresses/{id}` 🔒 | — | book after removal (default auto-promoted) |
| GET | `/vehicles` 🔒 | — | saved garage (cross-device) |
| POST | `/vehicles` 🔒 | `{make, model, year, fuel?, variant?, vin?, plate?}` | garage (dupes per make+model+year are 409) |
| PUT | `/vehicles/{id}` 🔒 | same fields | updated garage |
| DELETE | `/vehicles/{id}` 🔒 | — | garage after removal |
| GET | `/my/returns` 🔒 | — | return cases with full event timeline |
| GET | `/invoice/{order_no}` 🔒 | — | tax-invoice data — one invoice per dealer shipment (seller GSTIN, HSN lines, AWB) |
| POST | `/pay/simulate` 🔒 | `{order_no, outcome: success\|failure\|cancel\|unavailable\|pod}` | simulated-gateway outcome: paid / failed / kept-pending / gateway-unreachable / converted to COD. **v7**: the response carries `cod_allowed` (the store's `cod_enabled` + `pay_when_gateway_down` policy); `pod` is refused when COD is disabled. Active only while no Razorpay keys are configured (disable via setting `pay_sim=0`) |

`POST /returns` (v4) now returns `{return_id}` and opens the case timeline with the customer's entry.

### Staff roles & permissions (users.staff_role)

| Role | Permissions (enforced by the API on every call) |
|---|---|
| `owner` (or any legacy admin) | everything (`*`) |
| `catalogue` | orders.view, catalogue.view, catalogue.edit, submissions.review |
| `dispatch` | orders.view, **dispatch.tracking** (per-dealer courier + AWB + shipment status) |
| `support` | orders.view, customers.view, returns.view, returns.support (case handling & messages) |
| `finance` | orders.view, finance.view, **finance.refund**, finance.payout, finance.paystatus, returns.view |

Refunds/payouts require finance; tracking entry requires dispatch; catalogue edits require catalogue; employees management is owner-only. Every action lands in the admin activity log with the staff member's name.

### Admin v6 endpoints

| Method | Path | Perm | Returns / action |
|---|---|---|---|
| GET | `/admin/employees` | owner | team list + role/permission matrix |
| POST | `/admin/employee_save` | owner | `{id?, name, email, password?, staff_role, is_active}` — create/update/deactivate (self lockout blocked) |
| GET | `/admin/shipments?status=&q=&page=` | dispatch | dispatch queue (open shipments joined with order/customer/items) |
| POST | `/admin/shipment_save` | dispatch | `{order_id, seller_id, courier?, tracking_no?, status?, note?}` — per-dealer AWB entry; rolls order status (all delivered → delivered, any dispatched → shipped), materializes commission on delivery, notifies the dealer. **v7.1**: moving an ONLINE order's parcel to `dispatched`/`in_transit`/`delivered` while its payment is still pending is refused with `409 payment_pending` (COD dispatches freely); `packed` is allowed while awaiting payment. **v8**: dispatch state machine — `awaiting→delivered` jumps and backward transitions are refused (`409 bad_shipment_transition`), and `dispatched` requires BOTH courier and AWB (request or row, `422 courier_and_tracking_required`); re-firing the current status is always allowed (safe retries) |
| GET | `/admin/submissions?status=&seller=&q=` | catalogue | dealer part proposals with payload |
| POST | `/admin/submission_action` | catalogue | `{id, action: approve\|reject, reason?}` — approve creates the part ACTIVE + offer + fitment (live in search immediately); reject requires a reason shown to the dealer |
| POST | `/admin/offer_pause` | catalogue | `{offer_id \| part_id+seller_id+cond, paused, reason}` — paused offers disappear from search/product/shop and are rejected at cart validation |
| GET | `/admin/return_case/{id}` | returns.view | full case file: order line + event timeline |
| POST | `/admin/return_message` | returns.support | message visible to customer + dealer in the case timeline |

`GET /admin/orders?q=` now also matches courier + AWB tracking numbers (order-level and per-dealer). `PUT /admin/orders/{id}` enforces the permission matrix (status/tracking → dispatch, payment_status → finance, **v7**: cancel → finance only) and mirrors changes onto the per-dealer shipments. `POST /admin/return_action` refund requires **finance** (support can approve/reject/receive/close + message). **v7 additions**: `GET /api/bootstrap` publishes `pay` policy (`cod`, `cod_when_down`, `sim`); owner-only surfaces (settings, sellers/KYC, coupons, announcements, moderation, risk, log) are enforced in the API via `settings.manage` / `governance.manage`; `dealer_returns` gains `refund_ref`; `my/returns` + `admin/return_case/{id}` expose it.

### Dealer v6 endpoints

| Method | Path | Body | Returns |
|---|---|---|---|
| POST | `/dealer/part_submit` 🔒 | `{name, brand, cat, oem?, cond, price, stock, eta, wty?, descr?, fits?:["Make\|Model"]}` | `{id, status:"pending"}` — new parts wait for catalogue review |
| GET | `/dealer/submissions` 🔒 | `?status=` | own proposals with status + reviewer reason |

### Database (upgrade-v6.sql / seed.php self-upgrade)

New tables: `order_shipments` (per order × seller), `catalogue_submissions`, `return_events`, `customer_vehicles`.
New columns: `users.staff_role` + `users.last_login`, `offers.paused` + `offers.pause_reason`.
Legacy orders are backfilled with per-dealer shipment rows lazily on first read (`ensure_shipments`).

## Pricing model (server-side, mirrors the storefront)

```
subtotal   = Σ offer.price × qty          (prices always re-read from DB)
discount   = coupon (percent capped / flat / free shipping)
shipping   = ₹79 if subtotal < ₹499, ₹499 bulky surcharge, free above threshold
remote fee = ₹150 for non-metro pincodes
total      = subtotal − discount + shipping + remote fee
```

## Order lifecycle

`placed → confirmed → packed → shipped → delivered` (+ `cancelled`).
Online orders are auto-cancelled by cron after 60 min without payment.
Every transition is appended to `order_events` (visible in Admin → order view).

## Error codes (selection)

`unauthorized` `forbidden` `invalid_phone` `too_many_otp` `otp_expired` `otp_wrong`
`invalid_coupon` `coupon_min_order` `out_of_stock` `part_unavailable`
`payments_not_configured` `bad_signature` `bad_credentials` `not_your_order`
`already_accepted` `already_shipped` `courier_required` `cond_not_offered`
`account_suspended` (dealer login while suspended) · `already_resolved`
(return arbitration) · `nothing_eligible` / `not_processing` (payouts) ·
`utr_required` · `flag_exists` (duplicate open risk flag)
