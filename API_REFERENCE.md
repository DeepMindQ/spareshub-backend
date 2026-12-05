# Fixit Drive API — Reference (v1.0)

Base URL: `https://yourdomain.com/api`
All responses are JSON. `ok: true` on success; errors look like
`{"ok":false,"error":"code"}` with HTTP 4xx/5xx.

Authentication: send `Authorization: Bearer <token>` (from OTP verify / login).

## Public

| Method | Path | Body / Query | Returns |
|---|---|---|---|
| GET | `/bootstrap` | — | full catalog in the storefront's data shape (cats, carDB, sellers, parts, coupons) + store settings |
| GET | `/products` | `?q=&cat=&brand=&min=&max=&model=&deal=1&sort=feat\|price_l\|price_h\|rating\|new&page=&limit=` | paged product list |
| GET | `/products/{id}` | — | product + offers (per seller/condition) + fitment |

## Auth

| Method | Path | Body | Returns |
|---|---|---|---|
| POST | `/auth/otp` | `{phone}` | `{sent, debug_code?}` — code valid 5 min, 3 requests / 10 min |
| POST | `/auth/verify` | `{phone, code}` | `{token, user}` — creates the customer on first login |
| POST | `/auth/register` | `{name, email, phone, password}` | `{token, user}` |
| POST | `/auth/login` | `{login, password}` | `{token, user}` (login = email or phone) |
| GET | `/me` 🔒 | — | profile + order history |
| PUT | `/me` 🔒 | `{name?, email?, current_password?, password?}` | updated profile |

## Commerce

| Method | Path | Body | Returns |
|---|---|---|---|
| POST | `/coupon/check` | `{code, subtotal}` | `{discount, free_ship, labels}` |
| POST | `/cart/validate` | `{items:[{pid,seller,cond,qty}], coupon, pin}` | server-priced cart + stock check |
| POST | `/orders` 🔒 | `{items, addr:{name,phone,pin,addr,city,state}, pay: cod\|upi\|card\|nb, coupon?, vehicle?}` | `{order, pay?}` — when Razorpay is configured, `pay` contains `{key, order_id, amount}` for the checkout popup |
| GET | `/orders/{order_no}` 🔒 | — | order detail + timeline (owner or admin) |
| POST | `/pay/verify` | `{order_no, razorpay_order_id, razorpay_payment_id, razorpay_signature}` | marks the order paid after HMAC verification |
| POST | `/pay/webhook` | Razorpay webhook (signature header) | idempotent payment capture |
| GET | `/wishlist` 🔒 | — | part ids |
| POST/DELETE | `/wishlist/{pid}` 🔒 | — | toggle |

🔒 = requires Bearer token.

## Admin (role = admin)

| Method | Path | Notes |
|---|---|---|
| GET | `/admin/stats` | revenue, orders by status, low stock, top parts, recent orders |
| GET | `/admin/orders?status=&q=` | order list |
| PUT | `/admin/orders/{id}` | `{order_status}` or `{payment_status}` — cancel restores stock |
| GET | `/admin/products?q=&cat=` | product list with stock/offer counts |
| POST | `/admin/products` | create (`{id?, name, brand, cat, price, mrp, oem, descr, img, warranty, deal?, is_active, offer?{seller,cond,price,stock}}`) |
| PUT | `/admin/products/{id}` | partial update (missing fields keep current values) |
| DELETE | `/admin/products/{id}` | soft delete (is_active = 0) |
| POST | `/admin/offers` | `{part_id, seller_id, cond, price, stock, eta, wty}` upsert |
| GET | `/admin/sellers` · PUT `/admin/sellers/{id}` | list / verify `{verified}` |
| GET | `/admin/coupons` · POST `/admin/coupons` | list / create-or-update |
| GET | `/admin/customers` | customers with order counts and spend |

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
`payments_not_configured` `bad_signature`
