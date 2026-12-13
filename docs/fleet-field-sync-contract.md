# Field app ⇄ ForgeDesk sync contract (v14)

`schema_version: 3`. Two codebases depend on this; change it deliberately.

**v3 (additive):** shipment post-delivery inspections. ForgeDesk publishes shipments awaiting a delivery check into
`fa_shipments`; the field app submits kind `shipment_inspection` (shipment number in `fa_submissions.asset_number`).
Existing field databases are upgraded with `field-app/db/upgrades/003-shipments.sql` (run it **before** ForgeDesk's
next `fleet:sync-out`, which fails loudly until `fa_shipments` exists). See "Shipments (v3)" below.

**v2 (additive):** ForgeDesk now also publishes crew logins into `fa_users` (see below). Payloads and the
other tables are unchanged. Existing field databases are upgraded with `field-app/db/upgrades/002-forgedesk-users.sql`
(it drops the v1 local user tables). ForgeDesk's `fleet:sync-out` fails loudly until the field DB has `fa_users`.

## Principles

- **ForgeDesk is local-network only and always initiates.** It connects *out* to the field app's database (Laravel connection `fieldsync`, env `FIELDSYNC_*`, config `config/fleet.php`). Nothing public ever connects to the ForgeDesk database.
- The field app owns a **separate database** (separate host / DMZ). Do not share the ForgeDesk DB with it, even through a restricted role.
- The field app is **untrusted input**. ForgeDesk validates every submission; anything invalid is rejected or held for review in ForgeDesk (`field_sync_log`, Fleet → Field Inbox), never applied blindly.
- Sync is enabled with `FIELDSYNC_ENABLED=true`. Scheduler runs `fleet:sync-out` and `fleet:sync-in` every 2 minutes; both are no-ops when disabled and fail soft (logged, retried) if the field DB is unreachable.

## Field-side tables (PostgreSQL)

```sql
-- Published by ForgeDesk (read-only for the field app). Upserted by asset_number.
CREATE TABLE fa_assets (
  asset_number      text PRIMARY KEY,         -- also the QR payload on asset labels
  name              text NOT NULL,
  type_name         text NOT NULL,            -- joins to fa_checklists.type_name
  meter_type        text,                     -- odometer_miles | engine_hours | none
  status            text NOT NULL,            -- active | in_service_job | out_of_service | in_repair
  current_meter     numeric(12,1),
  current_job_label text,                     -- job name/number or free-text location
  is_active         boolean NOT NULL DEFAULT true,  -- false = hide (retired/sold); rows are never deleted
  synced_at         timestamp
);

-- Inspection checklists per asset type. Published by ForgeDesk. NOTE: no "critical" flag is
-- published; ForgeDesk decides criticality itself when ingesting.
CREATE TABLE fa_checklists (
  type_name     text PRIMARY KEY,
  template_name text NOT NULL,
  items         text NOT NULL,                -- JSON: [{"label": "Brakes"}, ...]
  updated_at    timestamp
);

-- Append-only inbox written by the field app, drained by ForgeDesk.
CREATE TABLE fa_submissions (
  id              bigserial PRIMARY KEY,
  submission_uuid text NOT NULL UNIQUE,       -- client-generated; idempotency key (UUID v4)
  kind            text NOT NULL,              -- inspection | meter | defect
  asset_number    text NOT NULL,
  submitted_by    text,                       -- field user's display name/id (free text; shown in ForgeDesk)
  submitted_at    timestamp,                  -- device time (UTC). Clamped to "now" if >1 day ahead or older than 14 days
  payload         text NOT NULL,              -- JSON, see below
  ingested_at     timestamp                   -- set by ForgeDesk once handled (ingested, rejected or held)
);

-- Crew logins, published by ForgeDesk (read-only for the field app). One row per ForgeDesk user who an
-- administrator ticked "Allow mobile app" for; rows are never deleted. Users sign in with their ForgeDesk
-- email and password.
CREATE TABLE fa_users (
  forgedesk_user_id bigint PRIMARY KEY,
  login             text NOT NULL,            -- ForgeDesk email, lowercased (unique, case-insensitive)
  display_name      text NOT NULL,            -- becomes fa_submissions.submitted_by
  password_hash     text NOT NULL DEFAULT '', -- ForgeDesk's bcrypt hash; '' = cannot sign in right now
  is_active         boolean NOT NULL DEFAULT true,
  synced_at         timestamp
);

-- Photos for a submission, as base64 text (ForgeDesk verifies real image type, re-encodes, stores privately).
CREATE TABLE fa_photos (
  id              bigserial PRIMARY KEY,
  submission_uuid text NOT NULL,
  filename        text NOT NULL,
  mime            text,                       -- informational only; ForgeDesk sniffs the bytes
  data_b64        text NOT NULL               -- JPEG/PNG/WebP, max 10 MB decoded, max 10 per submission
);
```

### Suggested database roles

| Role | Grants |
|---|---|
| `field_app` (public-facing app) | `SELECT` on `fa_assets`, `fa_checklists`, `fa_users`; `SELECT`, `INSERT` on `fa_submissions`; `INSERT` on `fa_photos`. **No UPDATE/DELETE** on the inbox or `fa_users`. |
| `forgedesk_sync` (ForgeDesk) | `SELECT/INSERT/UPDATE` on `fa_assets`, `fa_checklists`, `fa_users`; `SELECT/UPDATE(ingested_at)` on `fa_submissions`; `SELECT/DELETE` on `fa_photos`. |

### Logins (v2)

Accounts are managed in ForgeDesk (Users → *Allow mobile app*, administrators only). The field app keeps no
user management of its own, only sessions (`fa_sessions`, field-app private; ForgeDesk never sees them).

**Security trade-off, accepted deliberately:** signing in with the *same* password means ForgeDesk's password
hash for these users sits on the internet-facing server. Anyone who breaches the field database could try to
crack those hashes offline, and a cracked password may be reused elsewhere. Mitigations built in:

- Only users explicitly opted in are ever published, and only admins can opt a user in.
- A hash is present **only while the account can sign in**: inactive, disabled, deleted, access removed, or still
  on a temporary password (`must_change_password`) all publish `password_hash = ''` (and `is_active = false`).
  Removing access therefore removes the credential from the field side on the next sync (≤ 2 min), and the
  field app rejects existing sessions at once.
- Hashes are bcrypt (cost 12). The field app can never write `fa_users`.
- Treat opted-in accounts as exposed: give them least-privilege ForgeDesk roles, and prefer people who don't
  hold admin roles. An admin who opts in puts an admin hash on the public server.

## Payloads (`fa_submissions.payload`, version 1)

All strings are length-capped by ForgeDesk; unknown keys are ignored.

**`inspection`**
```json
{
  "template_name": "Truck inspection",
  "meter": 48210.0,
  "notes": "optional, ≤5000 chars",
  "items": [
    {"label": "Brakes", "result": "pass|fail|na", "comment": "optional, ≤1000 chars"}
  ]
}
```
`items[].label` should match a published checklist label. Criticality is looked up by label in ForgeDesk (client-sent `critical` is ignored). Any failure opens an `inspection_defect` work order and raises an in-app alert; a failed *critical* item makes the result `fail`, and if the asset type has "auto out-of-service" enabled the asset is set `out_of_service`.

**`meter`**
```json
{ "reading": 48250.0 }
```
A reading below the asset's current meter is *held for review* (Field Inbox), not applied.

**`defect`**
```json
{ "title": "Hydraulic leak", "description": "optional", "severity": "low|medium|high|critical" }
```
Opens a `repair` work order flagged as coming from the field app.

## ForgeDesk behaviour

1. **Out:** upserts `fa_assets` (in-service assets only; others flagged `is_active=false`), `fa_checklists`, and `fa_users` (opted-in users; everyone else previously published is blanked, never deleted). Nothing else leaves ForgeDesk: no costs, purchase info, VIN/plate, notes, or documents.
2. **In:** reads up to 100 rows with `ingested_at IS NULL`, ordered by `id`. For each: skip if `submission_uuid` already in `field_sync_log`; otherwise validate + apply inside a transaction; write a `field_sync_log` row (`ingested` | `rejected` | `needs_review`, with reason and original payload); set `ingested_at` on the remote row. Photos are pulled from `fa_photos`, verified by content sniffing (JPEG/PNG/WebP only), JPEG/PNG re-encoded to strip EXIF/GPS, stored on ForgeDesk's private disk, and removed from the field DB.
3. Replaying a submission (same `submission_uuid`) is always safe.
4. Dashboard shows a warning if the last successful pull/publish is older than 15 minutes.

## Field app responsibilities

- Queue submissions locally while offline and replay them with the **same `submission_uuid`**.
- Resolve a scanned QR code (`asset_number`) against `fa_assets`; show only `is_active` assets.
- Build the inspection form from `fa_checklists.items`.
- Authenticate against `fa_users` only (`is_active AND password_hash <> ''`), keep your own sessions, and take `submitted_by` from the signed-in user's `display_name`, never from the request.
- Re-check `fa_users` on every request so a revoked account stops working as soon as the sync lands.


## Shipments (v3)

```sql
-- Published by ForgeDesk (read-only for the field app). Only shipments with status `shipped` are active;
-- once a delivery is inspected (or cancelled) the row is flagged is_active=false, never deleted.
CREATE TABLE fa_shipments (
  shipment_number text PRIMARY KEY,   -- SHP-00001
  job_label       text,
  destination     text,
  ship_date       date,
  checklist       text NOT NULL,      -- JSON, post-delivery items for the shipment's load types (below)
  is_active       boolean NOT NULL DEFAULT true,
  synced_at       timestamp
);
```
`checklist`: `[{"type_id":1,"type_name":"Glass","items":[{"id":7,"label":"...","input_type":"pass_fail|number|text|choice","unit":null,"options":null,"required":true,"photo_required":false}]}]`.
As with fleet checklists, no `critical` flag is published; ForgeDesk decides criticality from its own definitions.

**`shipment_inspection`** (`fa_submissions.asset_number` = shipment number)
```json
{ "notes": "optional, ≤5000", "items": [ {"item_id": 7, "value": "pass|fail|na | number | text | choice", "comment": "≤1000", "photos": [0, 2]} ] }
```
`photos` are zero-based indexes into this submission's `fa_photos` rows in insertion (`id`) order; max 30 photos.
ForgeDesk validates every answer against the item definition by id, ignores anything unknown, and **does not reject for a
missing required photo** (the phone enforces it; a lost photo must not cost us a damage report). Outcomes:
unknown shipment => `rejected`; shipment not `shipped` (e.g. already inspected) => `needs_review`; invalid answers => `rejected`;
otherwise the shipment becomes `delivered` (all pass) or `delivered_issues` (any failure) and an alert is raised on failures.
`fa_shipments` grants: `field_app` SELECT; `forgedesk_sync` SELECT/INSERT/UPDATE.


## Pickup / drop-off locations (v5)

Upgrade an existing field DB with `field-app/db/upgrades/005-shipment-locations.sql` **before** ForgeDesk publishes (sync-out fails loudly until the columns exist).

`fa_shipments` gains, all nullable and published by ForgeDesk (read-only for the field app): `pickup_name`, `pickup_address`, `pickup_lat`, `pickup_lng`, `dropoff_name`, `dropoff_address`, `dropoff_lat`, `dropoff_lng`. The phone shows each stop with a **Navigate** link that opens the maps app (coordinates when present, else the address). Shipments created from the phone carry no locations.

## Shipping queue, pre-checks and new shipments (v4)

Upgrade an existing field DB with `field-app/db/upgrades/004-shipping-queue.sql` **before** ForgeDesk publishes (sync-out fails loudly until it exists).

**Published by ForgeDesk (read-only for the field app)**
- `fa_shipments` now holds every *open* shipment (`status` = `draft` | `pre_check_done` | `shipped`), not only shipped ones; delivered and cancelled are flagged `is_active=false`, never deleted. New columns: `status`, `carrier`, `loads` (text such as "Glass x4, Metal"), `pre_checklist` (same JSON shape as `checklist`, pre-shipment items). `checklist` stays the post-delivery list. No `critical` flag in either.
- `fa_jobs(job_number PK, job_name, is_active, synced_at)`: jobs not completed/cancelled. Number and name only; nothing else about a job leaves ForgeDesk.
- `fa_shipment_types(type_id PK, name, sort_order, is_active, synced_at)`.
- `fa_users.permissions`: JSON list limited to `shipments.view|manage|inspect`. A UI hint only; ForgeDesk re-checks on ingest.
- `fa_submissions.submitted_by_user_id` is set by the field server from the session (never from the request body).

**New submission kinds** (`fa_submissions.kind`, all ≤ 20 chars)
| kind | `asset_number` | payload | needs (checked by ForgeDesk against `submitted_by_user_id`) |
|---|---|---|---|
| `shipment_precheck` | shipment number | same as `shipment_inspection`, answers keyed by `pre_checklist` item ids | `shipments.inspect` |
| `shipment_create` | `NEW-xxxxxx` (client reference) | `{"job_numbers":["A-1"],"ship_date":"YYYY-MM-DD","carrier":"","destination":"","notes":"","loads":[{"type_id":1,"piece_count":4}]}` | `shipments.manage` |
| `shipment_reschedule` | shipment number | `{"ship_date":"YYYY-MM-DD"|null}` | `shipments.manage` |
| `shipment_ship` | shipment number | `{}` | `shipments.manage` |

Outcomes: a submitter without the permission (or with no `submitted_by_user_id`, or no longer allowed in) => `rejected`. `shipment_precheck` follows the web rules (records a `pre` inspection; passing moves `draft` to `pre_check_done`; a critical failure alerts). `shipment_create` makes a `draft` shipment numbered by ForgeDesk; job numbers that no longer match are noted on the shipment, not guessed; an unknown/inactive load type => `rejected`. `shipment_precheck` / `shipment_reschedule` on a shipment that is no longer `draft`/`pre_check_done` => `needs_review`. The field server also refuses these kinds for shipments not currently published in the right status.

`shipment_ship` = the web "Mark shipped": only from `pre_check_done` (otherwise `needs_review`); sets `shipped`, stamps `shipped_at`, and defaults `ship_date` to today. The field server accepts it only for shipments currently published as `pre_check_done`, and accepts a `shipment_inspection` for a `pre_check_done` shipment while a `shipment_ship` for it is still in the inbox.

## Dev reports (v6)

Administrators can report bugs, request features and add notes from the phone into ForgeDesk's development
tracker (Development page). Additive: no field-DB schema change, no new tables or roles.

- `fa_users.permissions` may now contain the pseudo-permission `dev.report`. ForgeDesk publishes it **only for administrators**; the field app shows its bug button only when it is present.
- New submission kind `dev_report`, `asset_number = 'DEV'`, payload (all strings length-capped, unknown keys ignored):
  `{"type": "bug|feature|note", "title": "≤255", "priority": "low|normal|high|critical", "description": "≤5000", "console_output": "≤20000", "page": "≤200"}`
- ForgeDesk ingest re-checks that `submitted_by_user_id` is an active, mobile-enabled **admin**; anyone else is `rejected` in `field_sync_log`. The field app also refuses non-admins with 403, but that is only a first line of defence.
- Ingested reports become `dev_items` with `source = field_app`. No photos.

## Shipment workflow change (no schema change)

- A completed (non-failed) `shipment_precheck` now sets the shipment straight to `shipped` in ForgeDesk (no separate "mark shipped" step; `shipment_ship` is still accepted for shipments left in `pre_check_done`). The phone sees `shipped` on the next publish.
- A `shipment_inspection` (delivery) no longer closes the shipment: ForgeDesk sets `awaiting_verification`, which is **not published** to `fa_shipments`, so it drops off the phone. The office verifies it in ForgeDesk (final status `delivered` / `delivered_issues`) and attaches signed tickets there; nothing about verification or tickets reaches the field DB.

## Work orders and elevations on shipments (v7)

Existing field databases are upgraded with `field-app/db/upgrades/006-shipment-work-orders.sql`, run **before** deploying the matching field app release. ForgeDesk checks for the column on each publish, so it can be deployed in either order relative to the database: without the column it publishes everything else and logs a warning.

`fa_shipments` gains `work_orders text NOT NULL DEFAULT '[]'`, published by ForgeDesk (read-only for the field app). It lists the work order the shipment was created for, plus any others with elevations on the load; each carries only the elevations **on that shipment**:

```json
[{"tag":"WO 1B","job_number":"2001","elevations":[{"tag":"E1","type":"Storefront","quantity":2,"partial":false}]}]
```

An elevation without a tag is published as `#<id>`. Partial-delivery notes are not published, only the flag. Submission payloads are unchanged: the phone reports against the shipment number, and ForgeDesk already holds that shipment's work orders and elevations. Shipments created from the phone have `[]`.


## One checklist per shipment (no schema change)

`pre_checklist` and `checklist` keep their JSON shape but now hold **one group**, `{"type_id":0,"type_name":"Checklist","items":[…]}`, or `[]` when nothing applies. Each question appears once. ForgeDesk builds the list from tagged criteria: every-shipment, the shipment's load categories, and each elevation's type plus build (assembled / kitted).

Item `id`s are now `1000000 +` the ForgeDesk criterion id. Smaller ids belong to the retired per-category rows; ForgeDesk still accepts them and translates each to its replacement, so inspections saved on a phone before it picked up the new list are not lost. Where two old rows became one criterion, a `fail` wins and the comments and photos are combined.

## Pre-Trip result on shipments (v8)

Existing field databases are upgraded with `field-app/db/upgrades/007-shipment-pre-trip.sql`, run **before** deploying the matching field app release. As with v7, ForgeDesk checks for the column on each publish.

`fa_shipments` gains `pre_trip text` (nullable, read-only for the field app): the latest pre-shipment inspection as `{"result":"passed|failed","by":"name","at":"ISO 8601","uuid":"submission uuid or null"}`. `failed` means a critical item failed and the shipment stays `draft`. Failed items, comments and photos are not published.

The phone's shipment card runs the steps in order. `status` decides completion: Pre-Trip is complete once the status is `pre_check_done` or `shipped`, and Post-Trip opens only at `shipped`. A Pre-Trip sent from the phone shows as waiting until the status moves or `pre_trip.uuid` shows it failed.

## Job labels without numbers (no schema change)

`fa_shipments.job_label` and `fa_assets.current_job_label` now carry job names only (custom job names are unchanged). The field app also no longer displays shipment numbers or job numbers; `shipment_number` and `job_number` are still published and used to match submissions.

## Shipment notes (v9)

Existing field databases are upgraded with `field-app/db/upgrades/008-shipment-notes.sql`, run **before** deploying the matching field app release. As with v7, ForgeDesk checks for the column on each publish.

`fa_shipments` gains `notes text` (nullable, read-only for the field app): the notes on the shipment's details, shown on the phone's shipment card. Verification notes are not published.

The phone also takes photos in one place per inspection (the load or delivery photos) instead of per question. Payloads keep their shape: those photos are listed on the first `photo` question, if any; other photo-required answers carry no photo indices.

## Box labels (v10)

Existing field databases are upgraded with `field-app/db/upgrades/009-box-labels.sql`, run **before** deploying the matching field app release. ForgeDesk checks for `fa_box_labels` on each publish and, without it, publishes everything else and logs a warning.

Administrators get an extra **Boxes** tab: list recent boxes, see a box's contents, make or edit one, and print its label on the office or shop label printer. Printing happens in ForgeDesk when the submission is ingested (≤ 2 min).

**Published by ForgeDesk (read-only for the field app)**
- `fa_users.permissions` may contain the pseudo-permission `box.labels`, published **only for administrators** (like `dev.report`). The field server returns the three tables below in `/bootstrap` only to users holding it.
- `fa_box_labels(box_number PK, name, notes, location_id, location_label, shipment_number, items, created_at, is_active, synced_at)`: boxes updated in the last 120 days or on an open shipment (max 500). `items` is JSON `[{"sku":"E9-2217"|null,"description":"...","quantity":4}]`; `sku` null is a free-text line. Deleted or aged-out boxes are flagged `is_active=false`, never deleted.
- `fa_products(sku PK, description, is_active, synced_at)`: active products, part number and description only (no stock, costs or suppliers).
- `fa_storage_locations(location_id PK, code, path, is_active, synced_at)`: active storage locations, code and path only.

Grants: `field_app` SELECT; `forgedesk_sync` SELECT/INSERT/UPDATE.

**New submission kinds** (administrators only: the field server answers 403 to anyone else, and ForgeDesk re-checks that `submitted_by_user_id` is an active, mobile-enabled admin and otherwise `rejected`s)

| kind | `asset_number` | payload |
|---|---|---|
| `box_label_save` | box number to edit, or `NEW-xxxxxxxx` (client reference) to create | `{"items":[{"sku":"A-1","quantity":2},{"description":"Shims","quantity":10}],"name":"","notes":"","location_id":4,"shipment_number":"SHP-00001","print":"office|shop"}` (all but `items` optional; no `print` = save only) |
| `box_label_print` | box number | `{"printer":"office|shop"}` |

Outcomes: a SKU that no longer matches a product becomes a free-text line; an unknown location or shipment is left off and noted in `field_sync_log.error`; a print failure still ingests the box and is noted the same way. An unknown box number => `rejected`. An edit replaces the box's lines with the payload's. Nothing touches inventory quantities.

Printers: since label printers became a list in Admin > System Settings (Dec 2026), `office` and `shop` mean the two printers that existed then (renaming them doesn't change that), and a printer id also works. A `box_label_print` with no printer, or a printer that no longer exists, goes to the submitter's default box-label printer (their own pick, else the company default).

## Direct box labels (v11)

The one exception to "ForgeDesk always initiates": when an administrator's phone can reach ForgeDesk (in practice, on the shop wifi), it sends box-label submissions straight to ForgeDesk so the label prints at once instead of after the next sync. The phone can't print by itself: the label printers speak plain IPP with no cross-site access, and ForgeDesk draws the label.

Turn it on at both ends:
- ForgeDesk: `FIELDSYNC_DIRECT_ENABLED=true`. sync-out then publishes `fa_users.direct_token` for administrators who can sign in (null for everyone else, and for all when off). The token is an HMAC of the user id and password hash under ForgeDesk's app key, so a password change replaces it.
- Field app: `FORGEDESK_DIRECT_URL` = the HTTPS address phones reach ForgeDesk at (added to the CSP's `connect-src`). The server gives `{url, token}` only to the signed-in user, and only with `box.labels`.
- Existing field DBs: `field-app/db/upgrades/010-direct-box-labels.sql` adds the column. Without it, everything works through the sync as before.

ForgeDesk endpoints (outside the web/api middleware: no session, cookies or CSRF; any origin; `Access-Control-Allow-Private-Network: true` on the preflight; 60 requests a minute; 404 while off):
- `GET /field-direct/ping` → `{"ok": true}`. The phone calls it with a 1.5 s timeout to decide whether ForgeDesk is reachable.
- `POST /field-direct/submissions` with headers `X-Field-User` (ForgeDesk user id) and `X-Field-Token`, and body `{submission_uuid, kind, asset_number, submitted_at, payload}`. Only `box_label_save` and `box_label_print` are accepted, from active, mobile-enabled administrators (otherwise 403). Answer: `{"status": "ingested|rejected|needs_review", "duplicate": bool, "error": "...", "box": {fa_box_labels row, items as an array} | null}`.

The phone still puts the same submission (same `submission_uuid`) in its outbox and sends it through the field app. Both paths are recorded in `field_sync_log` by `submission_uuid`, so whichever arrives second is skipped: no second box and no second label. A bad token is refused before logging, so the sync copy is still processed. If ForgeDesk can't be reached or doesn't answer, nothing changes: the sync delivers it.

## Partial loads (v12, no schema change)

When a work order won't fit on one truck, the crew marks the load partial from the phone's shipment page, and ForgeDesk adds another trip for the rest so each load gets its own Pre-Trip and Post-Trip.

| kind | `asset_number` | payload | permission |
|---|---|---|---|
| `shipment_partial` | shipment number | `{"note":"what's left"}` (`note` optional, ≤ 500 chars) | `shipments.inspect` or `shipments.manage` |

The field server accepts it only for shipments published as `draft`, `pre_check_done` or `shipped`. ForgeDesk makes a new `draft` shipment with the same work order, jobs, custom job names, destination, pickup/drop-off, carrier, notes, pickup-by-others flag and load categories (with their descriptions; piece counts are not copied). It goes on the same ship date (today if the shipment had none) and directly after the original in that day's queue order. Every elevation on the original is tagged partial there (note: the crew's note plus "the rest is on SHP-…") and also put on the new trip, so delivery tracking keeps it owed until the later trip arrives; the office takes off the new trip whatever went entirely on the first. A shipment that is no longer open, or whose elevations are all already partial (a second phone marking the same load), => `needs_review` and nothing is created. The new trip reaches the phone on the next publish.

## Box labels for more roles, and boxes on the shipment page (v13, no schema change)

Two pseudo-permissions in `fa_users.permissions` now split what v10 gave administrators:
- `box.tab`: the Boxes tab (every box, search, new box from the tab). Administrators only, like `dev.report`.
- `box.labels`: making, editing and printing boxes, and the v11 direct token. Users whose ForgeDesk role is `admin`, `manager`, `office_staff` or `fabricator` (`User::BOX_LABEL_ROLES`). ForgeDesk re-checks the role on ingest and on direct sends.

`/bootstrap` now always returns `boxes`: every active box plus `products` and `locations` for `box.labels` holders; for everyone else only the boxes on active shipments, with empty `products` and `locations`.

On a shipment's page every user sees the boxes tied to it (from `fa_box_labels.shipment_number`, plus new boxes still waiting to send) and can open one read-only. `box.labels` holders also get **New box** (it starts on that shipment), Edit and Print. Box pages show the shipment by job name and date instead of its number.

## Receiver's signature at Post-Trip (v14, no schema change)

The Post-Trip form always has a **Signature** card: the person receiving the delivery signs on the phone and the driver prints their name. Submitting without a signature asks for confirmation.

`shipment_inspection` payload gains two optional fields, sent together:
```json
{ "signature_photo": 5, "signed_by": "printed name, ≤120" }
```
`signature_photo` is the zero-based index of the signature in the submission's `fa_photos` (a PNG, after the load and ticket photos; it counts toward the 30). The field server refuses a `signature_photo` without `signed_by`, and drops both from a `shipment_precheck`. ForgeDesk stores the image on the delivery inspection (`shipment_inspections.signature_path`, `signed_by_name`), not as an inspection photo or a ticket document, and shows it on the shipment's post-delivery inspection card. A signature that isn't a valid image is dropped; the inspection is still recorded.
