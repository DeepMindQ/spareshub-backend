-- Fixit Drive — v3 upgrade for EXISTING installs (run in phpMyAdmin if you
-- prefer manual migration; seed.php also applies these automatically).
-- Safe to run once. Do NOT run twice (ALTERs will error on duplicate columns).
-- v3 = dealer portal: sellers get their own login (email + password).
ALTER TABLE sellers ADD COLUMN email VARCHAR(190) NULL UNIQUE;
ALTER TABLE sellers ADD COLUMN password_hash VARCHAR(255) NULL;
