# Unused code and data: cleanup candidates

Found on 2026-12-14 by checking a restore of the prod database (backup `forgedesk_2026-12-14_17-00-01`)
for empty tables and columns, and the code for anything marked deprecated or legacy. "Empty" means
no rows (or no values) on prod at that date. Re-check the data before removing anything.

## 1. Unused: safe to remove

No data on prod, and nothing in the app writes to them.

### Sales orders

- Tables: `orders`, `order_items`, `committed_inventory`. All empty since they were created (2026-01-04).
- Code: `OrderController`, the `/api/v1/orders` routes (`apiResource` plus `commit`, `release`, `ship`),
  the `CommittedInventory` model, and the `orders.*` permissions.
- No page calls the routes.
- `Product::recalculateCommittedQuantity()` adds order commitments into every product's committed figure,
  which is always 0. Removing the feature simplifies that to reservations only.
- It also makes a known bug moot: `JobReservation::syncAllProductCommittedQuantities()` sets committed from
  reservations alone, dropping order commitments.

### Columns that never hold data

| Table | Columns | Note |
|---|---|---|
| `products` | `category_id` | Always empty. Categories go through the `category_product` link table. `ProductController` store/update still accept `category_id` "for backward compatibility" and turn it into the primary category. Check no page or import still sends it before dropping. |
| `products` | `dimension_depth`, `dimension_height`, `supplier_contact` | Empty. `dimension_width` has values on only 3 products. |
| `purchase_orders` | `contact_name`, `contact_email`, `contact_phone`, `ship_to`, `cost_code` | Never filled in on any of the 23 POs. Check whether the PO form still shows these fields. |
| `purchase_order_items` | `destination_location` | Empty. |
| `storage_locations` | `aisle`, `bay`, `level`, `position`, `capacity`, `capacity_unit` | Empty on all 235 locations. `storage-locations.blade.php` still has code to show the address ones. Keep `notes`: dev item 63 asks to mark a location in use with a note (e.g. "Fab D 4 is stock touch-up paint"), which is what it's for. |
| `inventory_locations` | `notes` | Empty on all bins. |
| `inventory_locations` | `quantity_committed` | Kept at 0 since 2026-12-14 (migration `2026_12_14_000002_clear_per_bin_committed_quantities`). Nothing sets it; commitments are the product's. A few readers remain (job reservation `show` payload, `StorageLocationController` stats), so remove them along with the column. |

### CLAUDE.md is out of date

- It says the deprecated `Product::adjustQuantity()` is still used in `OrderController` and
  `MachineToolingController`. The method no longer exists and nothing calls it.
- It calls `Product::category()` (singular) deprecated. That method no longer exists either.
- Fix: delete both notes.

## 2. Built but never used

These have screens or routes but no data on prod. Keep or remove is a product decision, and some are recent.

| Feature | Tables | Added | Note |
|---|---|---|---|
| Required parts (BOM tab in the product modal) | `required_parts` | 2026-01-06 | 0 rows. The oldest unused feature. |
| Job reservation notify list | `job_reservation_notify_users` | 2026-10-25 | Never used. `job_reservations.special_received_notified_at` has never been set either. |
| Fabrication document revisions | `fabrication_document_revisions` | 2026-10-23 | None yet; only 5 documents exist. |
| Field assets | `field_assets`, `field_asset_*` (10 tables) | 2026-10-25 | All empty. |
| Configurator / cut-list rules | `configurator_rules`, `cutlist_rules`, `cutlist_rule_settings` | 2026-11-12 | Empty; may just not be set up yet. |
| Hardware-library functions | `configurator_hwlib_functions`, `configurator_hwlib_*_functions` | 2026-09-22 | Empty. |
| Sanctum API tokens | `personal_access_tokens` | 2026-01-05 | Empty: the app uses session-cookie auth. Harmless; leave it unless API tokens are ruled out for good. |

## 3. Marked deprecated or legacy, but still in use: leave

- `GET /job-reservations/search-product` (`JobReservationController::searchProduct`) is labelled
  deprecated but is still called by `jobs.blade.php` and `fulfillment/job-reservations.blade.php`. Move
  both to `searchProducts` first if you want to remove it.
- `shop` / `office` label printer names (`LabelPrinter::LEGACY_KEYS`): the field app still sends them.
- Work-order stage `assigned_to_id` fallback (`WorkQueueController`, `ProgrammingQueueController`,
  `WorkOrderStageController`), for stages that have no row in the newer assignee table.
- Cycle counts with no location (`CycleCountItem`): "should not happen going forward" but still handled.

## 4. Odd, but not dead

- `products.product_type` is `active` on all 799 products, so it doesn't distinguish anything.
  Find out what it was meant for before relying on it.
