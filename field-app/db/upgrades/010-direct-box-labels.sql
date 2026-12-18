-- Upgrade an EXISTING field database to contract v11 (direct box labels on the shop wifi).
-- Fresh installs get this from db/init and don't need it. Run once as the superuser; the field app and ForgeDesk work
-- with or without it (without it, phones simply always use the sync):
--   docker compose exec -T db psql -U fieldadmin -d fieldapp -v ON_ERROR_STOP=1 < db/upgrades/010-direct-box-labels.sql
BEGIN;

ALTER TABLE fa_users ADD COLUMN IF NOT EXISTS direct_token text;

COMMIT;
