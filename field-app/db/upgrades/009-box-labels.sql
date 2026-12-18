-- Upgrade an EXISTING field database to contract v10 (box labels on the admin-only Boxes tab).
-- Fresh installs get this from db/init and don't need it. Run once as the superuser, BEFORE deploying this
-- field app release (the app reads these tables). ForgeDesk works either way: until the tables exist it skips
-- publishing boxes and logs a warning.
--   docker compose exec -T db psql -U fieldadmin -d fieldapp -v ON_ERROR_STOP=1 < db/upgrades/009-box-labels.sql
BEGIN;

CREATE TABLE IF NOT EXISTS fa_box_labels (
  box_number      text PRIMARY KEY,
  name            text,
  notes           text,
  location_id     bigint,
  location_label  text,
  shipment_number text,
  items           text NOT NULL DEFAULT '[]',
  created_at      timestamp,
  is_active       boolean NOT NULL DEFAULT true,
  synced_at       timestamp
);
CREATE TABLE IF NOT EXISTS fa_products (
  sku         text PRIMARY KEY,
  description text NOT NULL DEFAULT '',
  is_active   boolean NOT NULL DEFAULT true,
  synced_at   timestamp
);
CREATE TABLE IF NOT EXISTS fa_storage_locations (
  location_id bigint PRIMARY KEY,
  code        text,
  path        text NOT NULL DEFAULT '',
  is_active   boolean NOT NULL DEFAULT true,
  synced_at   timestamp
);

REVOKE ALL ON fa_box_labels, fa_products, fa_storage_locations FROM PUBLIC;
GRANT SELECT                 ON fa_box_labels, fa_products, fa_storage_locations TO field_app;
GRANT SELECT, INSERT, UPDATE ON fa_box_labels, fa_products, fa_storage_locations TO forgedesk_sync;

COMMIT;
