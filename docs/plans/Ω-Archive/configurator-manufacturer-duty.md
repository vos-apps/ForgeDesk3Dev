# Configurator: manufacturer and duty (Tubelite + Kawneer)

Status: phase 1 built 2026-11-27; phase 2 waiting on Kawneer door data.

As built:
- The Backers choice is per configuration (door and frame) with a per-item override.
- Manufacturer and backer choice are stored on `door_frame_opening_specs`; the override on `configurator_hwlib_links`.
- No manual duty override. The hardware series pickers are hidden; `series` is only the fallback when neither a
  door nor a frame has been saved.
- A side with no saved duty borrows the other side's.
- A missing-backer warning needs the item to have a backer on that side for some manufacturer or duty.
- The migrations leave every frame system Tubelite and every series Standard. Tag the others in Configurator Admin.
- Selection logic: `App\Services\Configurator\BackerSelection`.

## Decisions

- Duty is Standard, Heavy Duty or Thermal. The stored value `Monumental` / `MONUMENTAL` means Heavy Duty:
  relabel it in the UI, keep the stored value.
- A frame system has exactly one manufacturer. Each of its series has exactly one duty (corrected 2026-11-27).
- Door and frame manufacturers are never mixed on a configuration.
- Kawneer backers differ from Tubelite only in part numbers and fasteners. They stay tied to the same
  hardware item, by door/frame side. No manufacturer-specific prep values.
- Tubelite backers are regularly used in Kawneer doors (stocked parts), so this must be selectable on the
  door configuration.

## Phase 1: tags, backers, selection

### Data

- `configurator_frame_systems`: add `manufacturer` (default Tubelite);
  `configurator_frame_series`: add `duty` (default Standard).
  Check each existing system after migrating, including "Kawneer Entries".
- `configurator_hwlib_item_backers`: add `manufacturer`; existing rows become Tubelite.
- `configurator_hwlib_backers`: add `manufacturer`; existing rows become Tubelite. It orders the picker.
  PN is currently unique across the library, which stays unless a real collision turns up.
- Door configuration: add `manufacturer` and `backer_manufacturer` (empty = same as manufacturer).
  One value per configuration. With a frame in scope it comes from the frame system; door-only
  configurations choose it.
- Fasteners need no change: they already belong to a backer.

### Choosing backers

- Backer manufacturer: the hardware link's override, else the configuration's backer choice, else the
  configuration's manufacturer.
- Door side duty comes from the door series. Frame side duty comes from the frame series.
  Warn when both are in scope and differ.
- No silent substitution. If an item has backers entered, but none for the chosen
  manufacturer + duty + side, add a parts-list warning.
- A blank cell cannot tell "not needed" from "not entered", so such items will warn.
- The hardware series dropdown (links, sets, job dashboard) stops driving backers once duty is derived.
  Keep the column; decide whether to keep a manual duty override.

### Code touched

- `HwlibBomGenerator` (backer query matches on `series` only today).
- `PackageReportService`: three separate backer queries. Move the selection into one shared method.
- `ConfiguratorHwlibAdminController::setItemBackers` / backer validation.
- Admin: frame system manufacturer (list filter), series duty, Items & Backers workspace
  (manufacturer switch, per-manufacturer missing-duty warning), Backer Library.
- Frame Builder: manufacturer and backer choice, frame system list filtered by manufacturer.
- Series duplicate and the frame catalog importer: keep manufacturer and duty intact.

### Before release

- Existing links and sets are all Standard in dev. Check production for non-Standard ones, and for
  Thermal or Monumental door configurations: regenerating those could select different backers.
- Tests: manufacturer/duty selection, the Tubelite-in-Kawneer override, missing-backer warnings,
  and that package reports agree with the BOM.

## Phase 2: Kawneer door catalog (needs Kawneer door data)

`configurator_door_types` is unique on (series, stile_name) and `configurator_rails` has fixed
std / thermal / mon PN columns, so neither can hold a second manufacturer. Also review glass specs,
setting block kits, tie rods, lugs, and whether `DoorBomGenerator`'s calculations apply to Kawneer.
Until then, a Kawneer configuration must not generate a door BOM from Tubelite catalog data.
