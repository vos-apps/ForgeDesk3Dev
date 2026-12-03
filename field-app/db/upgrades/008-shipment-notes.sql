-- Upgrade an EXISTING field database to contract v9 (the shipment's notes).
-- Fresh installs get this from db/init and don't need it. Run once as the superuser, BEFORE deploying this
-- field app release (the app reads the column). ForgeDesk works either way and starts filling it on its next sync-out:
--   docker compose exec -T db psql -U fieldadmin -d fieldapp -v ON_ERROR_STOP=1 < db/upgrades/008-shipment-notes.sql
BEGIN;

ALTER TABLE fa_shipments ADD COLUMN IF NOT EXISTS notes text;

COMMIT;
a