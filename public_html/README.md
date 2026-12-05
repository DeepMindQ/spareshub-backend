# Fixit Drive — Marketplace Demo (v3)

Pure front-end prototype for the **India Automobile Spare Parts Marketplace** discovery
(client: **Vinod Singh · Fixit drive**, ref **AMD-2026-1029 v2.0** — 459/480 decisions confirmed).
No backend, no build step: open `index.html` and everything runs in the browser.

**Positioning:** *The most trustworthy parts source* (MKT-101) — promise: **the correct part, the first time** (Q104).

## What's inside (all wired to confirmed discovery answers)

| Area | Highlights | Discovery refs |
| --- | --- | --- |
| Catalogue | **127 parts** across 18 categories; 6 conditions — Genuine OEM, OES, Certified Refurb Grade A, Tested Salvage Grade B, Repaired Grade C, Salvage | Q011 Q012 Q041 |
| Fitment | Brand → model → year → fuel cascade (**21 brands, 175 models**), VIN decode (beta), incompatible parts always hidden, incompatible checkout **blocked** | Q026 Q028 Q118 FIT-101 |
| Offers | Multi-seller buy box — cheapest by default, buyer may override; offers table shows price, condition, stock, delivery, rating, warranty, location, inspection status | CMP-101 CTL-101 Q184 |
| Trust | Independent inspection (A/B/C evidence: 360°, bench video, serial photo, replaced-parts list), provenance checks, serial-photo idea, anti-counterfeit, fitment guarantee | Q042-044 Q216 Q219 Q367 GRD-101/105 |
| Cart & checkout | Multi-seller split shipments, marketplace coupons, GST-inclusive pricing, guest checkout, OTP (demo **4821**), UPI/Card/Net-banking, full-advance on high value | Q240 Q291 Q293 Q116 Q061 Q250 |
| Orders | Timeline (placed → accept ≤24h → dispatch w/ photos → OTP delivery → delivered), invoice + reorder, condition-wise returns, WhatsApp opt-in | Q242 Q264 Q268 Q247 Q245 |
| Garage (B2B) | Dedicated workspace: OEM quick-order pad, ex-GST contract pricing, credit limit, paid priority support | Q339 Q294 Q253 Q307 |
| Seller Center | Listings, 24h accept queue, settlements after return window (PDF), competitor price watch, 4 subscription plans, PPC ads with daily caps | Q256 Q157 Q296-300 SUB-101 |
| Admin | Founder's daily summary (orders/value, new sellers/buyers, **live fitment-search failures**, returns, payouts, catalogue gaps), charts, seller approvals (7-day appeal), refunds, audit log | RPT-101 Q415 Q322/323 Q312 Q314 |
| Support | Phone/WhatsApp/Email/Ticket, 2-hour first response, FAQ, trackable tickets | Q304 SUP-101/102 |
| Languages | **EN / हिंदी / मराठी (true Marathi lipi)** across the whole UI incl. categories, policies, FAQ, plans | Q117 Q341 |

## Pages (hash routes)

`#/home` · `#/search` · `#/product/P01` · `#/cart` · `#/checkout` · `#/order/:id` · `#/orders` ·
`#/garage` · `#/wishlist` · `#/compare` · `#/rfq` · `#/seller` · `#/workspace` · `#/admin` ·
`#/support` · `#/trust` · `#/policy/returns|warranty|privacy`

## Demo affordances

- OTP is always **4821** · "Demo: advance status" pushes an order along its timeline
- Seller Center signs you in as *Pune Genuine Parts Co.*; role switch lives in the header
- Everything persists in `localStorage` (key `fixitdrive_v3`)

## Files

`index.html` · `styles.css` + `styles-x.css` · `data.js` (all data) · `core.js` (state/router/search/fitment) ·
`views.js` (home/search/product) · `views2.js` (cart/checkout/orders/garage/wishlist/compare/rfq) ·
`views3.js` (seller/workspace/admin/support/trust/policies) · `app.js` (actions) · `img/` (136 photos)

*Sample data only — no real transactions. The main questionnaire app at the repo root is untouched.*

## Backend (production build)

A fully functional PHP + MySQL backend for this storefront (catalog, OTP login, cart,
coupons, orders, stock, Razorpay payments, admin console) is available as the
`spareshub-godaddy-package.zip` deliverable — see `README-DEPLOY.md` inside it for
cPanel/GoDaddy setup. This demo remains 100% static and works standalone.
