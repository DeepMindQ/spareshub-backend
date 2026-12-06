-- Fixit Drive — v7 upgrade for EXISTING installs (run in phpMyAdmin if you
-- prefer manual migration; seed.php also applies these automatically).
-- Safe to run once. Do NOT run twice (ALTERs will error on duplicate columns).
-- v7 = production hardening: finance-confirmed refunds with payment
--      reference, per-dealer order outcomes, COD fallback policy.

/* ---- dealer_returns: finance payment reference for every confirmed refund.
   A dealer may only REQUEST a refund; finance confirms it against this
   reference (Razorpay payment id / UTR / bank ref). NULL until confirmed. */
ALTER TABLE dealer_returns ADD COLUMN refund_ref VARCHAR(80) NULL;

/* ---- order_shipments: link a returned parcel to its return case ---- */
ALTER TABLE order_shipments ADD COLUMN return_id INT NULL;

/* ---- COD fallback policy (gateway unavailable) ----
   pay_when_gateway_down: allow = offer cash-on-delivery when the payment
   gateway cannot be reached; deny = retry only. Read via the settings table
   (key/value) — no schema change needed:
   INSERT INTO settings (k, v) VALUES ('pay_when_gateway_down', 'allow');
   on hosts without the settings table default is 'allow'. */

/* ---- no new order_status value needs a schema change: orders.order_status
   gains 'partially_delivered' (some dealers delivered, others cancelled or
   returned). Existing rows are untouched; the status is computed from
   order_shipments on every shipment update. ---- */
