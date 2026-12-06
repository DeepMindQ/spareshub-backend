-- Fixit Drive — v8 upgrade: tie every ledger reversal to its origin.
-- Run when upgrading from v7 (or import via phpMyAdmin; safe to re-run).
--   commission_ledger.return_id    -> the dealer_returns case behind a refund clawback
--   commission_ledger.src_ledger_id-> the original 'order' earning row being adjusted
-- Semantics enforced by the v8 commission engine:
--   * a clawback is booked ONLY against a real earning (accrued or paid) —
--     a dealer who never earned a credit gets no reversal for it
--   * one clawback row per return case (return_id is the dedup key)
--   * a full-parcel return sizes the clawback so the dealer's position for
--     the order lands at exactly 0; a partial keep claws back refund - commission
ALTER TABLE commission_ledger ADD COLUMN return_id INT NULL;
ALTER TABLE commission_ledger ADD COLUMN src_ledger_id INT NULL;
CREATE INDEX idx_cl_return ON commission_ledger (return_id);
