-- Upgrade an EXISTING field database to contract v7 (work orders and their elevations on shipments).
-- Fresh installs get this from db/init and don't need it. Run once as the superuser, BEFORE deploying this
-- field app release (the app reads the column). ForgeDesk works either way and starts filling it on its next sync-out:
--   docker compose exec -T db psql -U fieldadmin -d fieldapp -v ON_ERROR_STOP=1 < db/upgrades/006-shipment-work-orders.sql
BEGIN;

ALTER TABLE fa_shipments ADD COLUMN IF NOT EXISTS work_orders text NOT NULL DEFAULT '[]';

COMMIT;
