# Quality Control: Fabrication Inspections (First Article + Finished Elevation)

> **Status (2026-12-18):** built on `feature/digital-door-inspections` (develop merged in), not merged yet. The answers to the open questions at the bottom are applied, plus two later decisions:
> - **On the shop floor display, QC-picked elevations show only to a fab user signed in with the admin role.** That covers the due list, the line chips and the "inspect now" prompt; only those users can record QC there, and the API enforces it. First articles are open to every fab user.
> - **Only admins can see which lines were picked until each one is complete.** Office, shipping, field app and floor see a picked line only once it is complete; the floor is then prompted to inspect it. Shipment holds name a picked line that is not complete yet only as "an elevation not yet complete" to non-admins.
> - **Sampling applies retroactively to open work orders.** Migration `2026_12_18_100004` draws every line of a non-archived, not-complete work order that wasn't previously delivered or already shipped in full. Lines already complete are due immediately. It can be re-run with `php artisan quality:inspections-backfill [--dry-run]`.
>
> - **(Later change) The selection lives on the shop floor; shipping only flags it.** Admins see each picked line's QC inspection as a step on the line (shop floor display and Work Orders). Anyone else who completes a picked line's last step (kiosk or office) is asked to inspect it first, or can complete it without the inspection, which then stays due (`QcCompletionGuard`, a 409 `qc_before_complete`, repeated with `qc_ack`). Packet door/frame lines are asked right after the packet sign-off, because their QC re-checks the signed-off points. Shipping no longer holds loads by default (`QC_ENFORCE_SHIPPING` now defaults to false): shipment rows and queue cards with a pending QC get orange hash marks.
>
> - **(2026-12-28) Rates are set per type in Admin → Elevation Types ("Random QC").** Any whole percentage comes out exact (75% = 3 of 4). 0 turns random QC off for new lines, and someone with the override permission is asked whether to clear the picks not inspected yet (kept as `voided`; failed ones stay open). Lines created while a type is off are not drawn when it is turned back on. No rate affects the digital door inspections or the packet on the shop floor.
>
> - **(2026-12-28) Review fixes.** A sheet with nothing checked is refused; unfinished picks can no longer be found through the check sheet; reopening a line hides its pick again; lines marked previously delivered owe no QC; a held Inspection step blocks sign-off; completing lines from a shipment or the Programming Queue asks for QC; the audit lists lines inspected, released or cleared only after they shipped.
>
> **What changed from the plan:**
> - There is no go-live date config.
> - The FAI is keyed on program + revision + **job**: a reusable program is inspected on its first run on each job.
> - Admin fab users record QC from the kiosk with their PIN, and any fab user can record an FAI. When the inspector worked on the line, the record is flagged `self_inspected`, and the compliance report shows it.
> - A door/frame QC inspection on a configured line re-checks the packet points (`source = packet`) after the fabricator signs off.
> - The field app gets the QC hold as a note at the top of the shipment's notes, so no field DB schema change was needed.
> - A fourth shipping path is gated: the field app's "ship" action (`FieldSync::ingestShipmentShip`).
> - The hold can be switched off with `QC_ENFORCE_SHIPPING=false`.
>
> Tests: `tests/Feature/FabricationInspectionTest.php` plus one in `DoorInspectionTest`.


## Context

The Quality section today only covers **quality reports**: PDF issue reports that are uploaded, matched to an elevation, and verified (`QualityReport`, `fabrication/quality.blade.php`, `QualityAnalyticsController`). Nothing records inspections the shop does itself. Nothing stops an uninspected elevation from shipping.

Requested scope:

1. **First Article Inspection (FAI) check sheet.** Checks the first part cut from a unique program, and is recorded in ForgeDesk so compliance can be audited.
2. **Random finished-elevation inspection.** Selected when the work order is uploaded. **Shipping is blocked** until the inspection is done.
   - Storefront: 25% of elevations
   - Curtain wall: 100%
   - Door and frame units: 25%
3. **Reporting.** Log the results and produce a compliance audit report.

## Prerequisite: merge `feature/digital-door-inspections` first

There is one unmerged commit on that branch: `5a813df`, "Digital door inspections on the shop floor display", dated 2026-12-07. `git merge-tree` shows it merges into `develop` with **no conflicts**. It already covers most of the door/frame side of this request, so this plan builds on it rather than in parallel:

- **Tables** (`door_inspections`, `door_inspection_items`, `door_inspection_logs`):
  - One inspection per **configured** Door/Frame line (`door_frame_configuration_id` set), so one per door leaf or frame
  - Items are a snapshot of the packet sheet's "Inspection Sign-Off" points
  - Each point is Pass / Fail / N/A with an `ever_failed` flag, plus a full action log
- **Workflow:**
  - Door and Frame tiers get a last **"Inspection"** step (`FdWoStage::isInspection()`), and open lines get it backfilled.
  - The PIN-signed-in fabricator marks every point on the shop floor display and signs off. Sign-off is final and freezes the record.
  - `StageGateService::blockingInspectionReasonFor()` blocks completing the step any other way. Managers can override.
  - An **optional supervisor check** (`verify_result` ok/issue + note, by a kiosk manager or an office user) can be added after sign-off.
- **Office side:**
  - A **Door Inspections tab** on `fabrication/quality.blade.php` with filters and point-by-point detail
  - CSV export, and PDF reports per door, work order and job (`DoorInspectionController`, `pdfs/door-inspection-report.blade.php`)
  - Tests in `tests/Feature/DoorInspectionTest.php`

**How the two fit together:**
- That branch is a **100% self-inspection by the fabricator** that gates the *step*.
- This plan adds a **25% independent QC inspection** that gates the *shipment*.
- They are layered, not duplicated:
  - On a **configured** Door/Frame line, the sampled QC inspection = the supervisor check from the branch, upgraded from "optional OK/issue" to **required point-by-point re-check on selected lines**. The QC inspector re-confirms the same packet points, so the check sheet is already built and kept in sync with the configuration.
  - **Unconfigured** Door/Frame lines (no packet) and SF/CW lines use the generic `elevation` check sheet in this plan.
  - The compliance report reads from both `door_inspections` and `quality_inspections`.

Before Phase 1, rebase or merge the branch onto current `develop`, run `DoorInspectionTest`, and merge it. Its migration is dated `2026_12_07`, earlier than some migrations already on `develop`. Laravel still runs it as pending, but check that the "add Inspection step to open lines" backfill still targets the right lines now that more work orders exist.

## Domain grounding (existing code to build on)

- **Elevations.** `FdWoElevation` (`fd_wo_elevations`) has an `elevation_type_id` that points to `FdElevationType`. The seeded type names are `SF`, `CW`, `Door` and `Frame`, with aliases such as "Storefront" and "Curtain Wall" (`2026_09_09_000001_add_aliases_to_fd_elevation_types_table.php`). Elevations are created in two places: `ElevationController::store` (the WO import posts each row there after `WorkOrderController::parseExcel` → `store`) and `ElevationConfigurationMatcher::createElevationRow` (Door/Frame from the configurator). Both end up in `FdWoElevation::booted()` → `static::created`, which already attaches the elevation to a draft shipment. **That hook is the single point where every new elevation can be selected for inspection.**
- **Completion.** `FdWoElevation::closeIfFinished()` sets `date_completed` when the last step finishes. Shipments can also complete elevations (`WorkOrderShipmentService::completeFromShipment`).
- **Programming.** `ProgrammingQueueController` (and `FdWoStage::isProgramming()`) treats any `fd_wo_stages` row whose name contains "program" as the line's programming step. **There is no program identity anywhere** (no program number, file or revision column). FAI therefore needs a small "program" record of its own; see Phase 1.
- **There are three ways a shipment goes out.** Each one needs the gate:
  1. `ShipmentController::ship()`: `pre_check_done` → `shipped`
  2. `ShipmentInspectionService::applyOutcome()`, pre phase: a non-failed pre-check **auto-ships**. It is reached from both `ShipmentController::recordInspection` (office) and `FieldSync` L627 (field app outbox).
  3. `ShipmentController` mark-picked-up (~L430): `draft|pre_check_done` → `picked_up`
- **Patterns to copy:**
  - Configurable checklist: `ShipmentCriterion` (`label`, `input_type`, `unit`, `options`, `required`, `photo_required`, `critical`, tag scoping, `sort_order`).
  - Inspection record with items, photos and signature: `ShipmentInspection` / `ShipmentInspectionItem` / `ShipmentInspectionPhoto` and `ShipmentInspectionService::record()`, including `ImageSanitizer` for photos and `attachSignature()`.
  - Verify/reject: `QualityReport::verify()/reject()`.
  - Reports: `QualityReportController::exportCsv/exportPdf` and `pdfs/quality-reports.blade.php`; dashboard tile via `WidgetRegistry` and `DashboardWidgetController::quality`.
  - Permissions migration: `2026_09_16_000003_add_quality_permissions.php`.

## Design decisions (proposed; confirm the open questions below)

- **The sampling unit is one elevation line**, whatever its `quantity`. An inspector checks one representative unit of a selected line.
- **Rates live on the elevation type.** A new `fd_elevation_types.inspection_rate` (0–100) column is seeded SF=25, CW=100, Door=25, Frame=25 and everything else 0. It can be edited on the existing elevation-type settings screen, and changes are logged. Nothing is hardcoded to type names.
- **Selection uses block randomization, not a coin flip per line.** With 25%, a plain `rand() < 0.25` can go weeks over or under target, which an auditor will notice. Instead, each type keeps a running block of `round(100 / rate)` slots, and one random slot in each block is selected. That gives exactly 25% over every 4 elevations while staying unpredictable on the floor. At 100% every line is selected. The block state is stored per type (`inspection_sampling_blocks`).
- **Selection happens once, at creation, and is never re-rolled.** Editing a line's type afterwards keeps the original selection and logs the type change. Deleting a line voids its requirement.
- **Requirements are not created retroactively.** Elevations that exist before the go-live date get none. A config value `quality.inspections_start_date` sets the go-live date.
- **The shipping gate is strict by default, with an audited override.** A selected elevation on a load without a `partial` flag must have a **passed** inspection before the shipment can leave. A user with `quality.inspections.override` can release it with a required reason. Overrides show up on the compliance report.
- **Inspection records cannot be edited.** Once submitted, an inspection can't be changed. A correction is a new inspection that points to the one it replaces. Every record stores inspector, time, signature, photos and a snapshot of the checklist as it was asked.

## Plan

### Phase 1: Schema and models

Migrations (`laravel/database/migrations/`):

1. **`add_inspection_rate_to_fd_elevation_types`**: `inspection_rate` unsignedTinyInteger default 0. Seed SF 25, CW 100, Door 25, Frame 25, matched by name and aliases.
2. **`create_inspection_criteria_table`**: the configurable check-sheet lines, shaped like `ShipmentCriterion`:
   - `kind` enum `fai|elevation`, `label`, `input_type` (`pass_fail|measurement|text|select|photo`), `unit`, `nominal`, `tol_plus`, `tol_minus` (a measurement passes or fails automatically), `options`, `required`, `photo_required`, `critical`
   - `elevation_type_ids` json (null = all types), `is_active`, `sort_order`
3. **`create_fab_programs_table`**: the "unique program" FAI is keyed on.
   - `program_number` (unique together with `revision`), `revision`, `machine_id` nullable FK → `machines`, `description`
   - `first_elevation_id` nullable FK, `created_by`, timestamps
   - `fai_status` enum `required|passed|failed|waived`
4. **`create_quality_inspections_table`**: one table for both kinds, so reporting and the shipping gate use the same data.
   - `kind` `fai|elevation`, `fab_program_id` nullable FK, `elevation_id` nullable FK, `work_order_id` FK (denormalized for filters)
   - `result` `pass|fail|conditional`, `notes`
   - `inspected_by_user_id` nullable FK → `users`, `inspected_by_fd_user_id` nullable FK → `fd_users` (shop-floor tablet)
   - `inspected_at`, `signature_path`, `signed_by_name`
   - `supersedes_id` nullable self-FK
   - `quality_report_id` nullable FK (set when a failure raises an issue)
   - `checklist_snapshot` json, timestamps; indexes on `kind`, `elevation_id`, `fab_program_id`, `inspected_at`
5. **`create_quality_inspection_items_table`** and **`create_quality_inspection_photos_table`**: copy the `shipment_inspection_items/photos` tables (criterion id, value, measured value, auto result, comment).
6. **`create_elevation_inspection_requirements_table`**:
   - `elevation_id` unique FK, `elevation_type_id`, `rate_at_selection`, `block_key`
   - `status` `required|passed|failed|overridden|voided`
   - `satisfied_by_inspection_id`, `override_by`, `override_reason`, `override_at`, `selected_at`
   - Only selected lines get a row. Lines that weren't selected are counted through the type's sampling blocks, so the report can show "4 eligible, 1 selected".
7. **`create_inspection_sampling_blocks_table`**: `elevation_type_id`, `block_size`, `position`, `selected_slot`.
8. **`add_quality_inspection_permissions`**: `quality.inspections.view`, `.perform`, `.override`, `.configure`, granted to admin explicitly. `quality.view` keeps the page visible.

Models:
- `InspectionCriterion`, `FabProgram`, `QualityInspection` (plus `Item` and `Photo`), `ElevationInspectionRequirement`
- Additions to existing models: `FdWoElevation::inspectionRequirement()` and `inspections()`, `Shipment` helper `inspectionBlockers()`

### Phase 2: Selection at work order upload

- **`App\Services\Quality\InspectionSampler`**
  - `selectFor(FdWoElevation $e)`: skips lines when the rate is 0, before go-live, for previously delivered lines, or when the type is missing. It uses the type's block (`lockForUpdate`, so two lines imported at once can't take the same slot), creates the requirement when selected, and moves the block forward.
  - `void(FdWoElevation $e)` is called from the elevation delete path.
- Called from `FdWoElevation::booted()` → `created`, wrapped in try/catch and logged like the shipment attach. Elevation creation is the critical path, so a sampler error must not block it. A nightly `quality:inspections-reconcile` command picks up any line the hook missed.
- **Import UX.** After `parseExcel` → `store` → elevation posts, the import result in `work-orders.blade.php` shows "QC inspection required" badges on the selected lines. Work-order detail and the shop-floor elevation card show the badge too. *(Open question 3: should operators see it?)*

### Phase 3: Shipping gate

- **`App\Services\Quality\ShipmentInspectionGate::blockers(Shipment $s): Collection`**. It returns the elevations on the shipment (pivot `partial = false`) whose requirement is `required` or `failed`.
- Enforced in all three paths:
  1. **`ShipmentController::ship()`**: returns 422 with the list of blocked elevations ("Elevation A3 (CW) needs a passed QC inspection").
  2. **Mark picked up**: the same 422.
  3. **`ShipmentInspectionService::applyOutcome()`, pre phase.** **Don't reject the inspection**: the field app outbox must keep strict send order (#73). The pre-check is still recorded, but when there are blockers the shipment goes to `pre_check_done` instead of auto-shipping, and a `shipment_qc_hold` alert is sent through the existing `notify()`. When the last blocker passes, the shipment *does not* auto-ship. Someone ships it from the office as usual.
- **Shipment UI** (`shipments/show.blade.php` and the shipping queue): a "QC hold" chip, the blocked elevations with links to inspect them, and an override button for `quality.inspections.override` (reason required).
- **Field app:** the shipment payload gets `qc_hold: true` plus the reason, so the driver sees why the truck can't leave. This is an additive field and needs a note in `docs/fleet-field-sync-contract.md`.
- Partial loads: elevations flagged `partial` on the load are exempt, and the gate applies on the load that completes them. *(Open question 4.)*

### Phase 4: Check sheets and inspection entry

- **FAI check sheet** (default criteria seeded with `kind = fai`, editable):
  - **Header:** program number and revision, machine, job/WO/elevation, part/profile and finish, operator, inspector, date and time
  - **Material:** correct profile/part number, finish/color, stock length
  - **Dimensions:** cut length, miter/angle, notch, hole/prep locations, each with nominal ± tolerance and actual (auto pass/fail)
  - **Machining:** burrs/deburr, tool marks, chip/scratch on finish surfaces, correct handing (LH/RH)
  - **Fit:** test fit with the mating part where applicable
  - **Disposition:** pass, fail (fix the program and run a new first article) or conditional; then signature and photos
- **Elevation inspection sheet** (`kind = elevation`, scoped by type):
  - **Common:** overall dimensions (W×H, diagonal squareness), joint sealant/fasteners, finish damage, labeling/tags, matches drawing
  - **CW:** anchors/clips, pressure plate prep, weep/drainage
  - **SF:** glazing pocket, setting-block prep
  - **Door/Frame, unconfigured lines only:** hardware preps, hinge locations, swing/handing, reinforcement, door undercut, frame squareness and depth. **Configured** lines reuse the packet's inspection points from `feature/digital-door-inspections` instead.
- **Door/Frame QC on configured lines** (extends the merged branch):
  - Add `required_qc` (from the sampler) and `qc_*` result fields to `door_inspections`, or link the requirement to the door inspection.
  - The QC inspector re-marks each packet point, with their own result per point stored beside the fabricator's (`qc_result`, `qc_checked_by`, `qc_checked_at` on `door_inspection_items`).
  - **QC can't start until the fabricator has signed off. The inspector must not be the fabricator who signed off.**
  - A passed QC re-check satisfies the elevation's `elevation_inspection_requirements` row. Lines that weren't selected keep the optional supervisor check exactly as built.
- **Where FAI is triggered:**
  - Finishing a line's programming step (`ShopFloorController`/`ElevationController` step completion where `name ILIKE '%program%'`) asks for the program number and revision.
  - A new number/revision creates a `FabProgram` with `fai_status = required` and puts it on an **"FAI due"** list.
  - A repeated program that has already passed needs no FAI, and the reuse is recorded.
  - *(Open question 1: is "unique program" per elevation, or per CNC program file reused across jobs?)*
  - Soft gate: the line's CNC step shows "FAI pending" until the FAI passes. A hard gate on CNC step completion is optional; see open question 2.
- **Entry UIs:**
  - **Office:** a new **Inspections** tab on `fabrication/quality.blade.php`, next to the branch's Door Inspections tab, with "Due" (FAI due, elevations awaiting inspection, ordered by completion and ship date), "Log" and "Check sheets" (criteria editor for `quality.inspections.configure`)
  - **Shop floor:** an inspection form in `shop-floor.blade.php` for `fd_users` flagged as inspectors, with photo capture and a signature pad. Reuse the packet and inspection-point UI and the PIN/kiosk-token write pattern the door branch added (`/shop/elevations/{id}/packet`, `/shop/inspection-items/{id}`). Fall back to the shipment inspection form code for photos and signature.
- **Printable blank sheets** (`pdfs/fai-check-sheet.blade.php`, `pdfs/elevation-inspection-sheet.blade.php`): a paper backup, prefilled with job/elevation/program, to be entered afterwards.
- **Failures:**
  - A failed elevation inspection keeps the gate shut and offers "Raise quality report", which creates a linked `QualityReport` so the existing issue/analytics flow counts it.
  - A failed FAI sets `fai_status = failed`. A new FAI record is required after the program is corrected.

### Phase 5: Reporting and compliance audit

New `App\Http\Controllers\Api\QualityInspectionReportController` under `quality.inspections.view`, each endpoint with CSV and PDF exports like `QualityReportController`:

- **Inspection log:** every inspection, from both `quality_inspections` and `door_inspections`. The branch's `DoorInspectionController` report and CSV stay as they are for the door-specific detail, and the compliance report links to them. with filters for date, kind, type, job/WO, inspector and result. A drill-down shows items, photos and signature.
- **Elevation sampling compliance**, per period and per type:
  - Lines created (eligible), lines selected, actual selection % vs target
  - Inspected, passed first time, failed, overridden, voided
  - **Shipped without a passed inspection** (should be 0 apart from overrides, which are listed with reason and approver)
  - Average time from completion to inspection
- **FAI compliance:**
  - New programs, FAIs passed/failed/waived, and **programs that went to CNC without a passed FAI**
  - First-pass FAI yield by machine and program
- **PDF audit packet** (`pdfs/quality-inspection-audit.blade.php`): one document for a date range with the compliance summary tables, the override register, the list of nonconformances, and the configured rates and check-sheet versions in effect during that period.
- Added to the reports registry, plus a dashboard widget in `WidgetRegistry` ("QC holds" count, "FAI due" count, 30-day compliance %).

### Phase 6: Tests (Feature, SQLite)

- The sampler gives exactly 1 per block of 4 at 25%, all lines at 100% and none at 0%. Concurrent imports never double-select a slot. Lines before go-live are skipped.
- Each of the three shipping paths is blocked while a requirement is open. `applyOutcome` holds at `pre_check_done` instead of rejecting. An override releases the shipment and is recorded. A `partial` line doesn't block.
- An inspection cannot be updated after submit. A superseding inspection replaces the result.
- Measurement tolerance auto pass/fail.
- FAI: a new program number/revision creates a requirement, and reusing a passed program doesn't.
- Report counts against a seeded data set.

(Per memory: run tests in the container with the cached config bypassed. Use the tar-pipe, never `docker cp`.)

## Rollout

1. Phases 1–2 ship first, with the gate behind `quality.inspections_enforce_shipping=false`. Selection and the Due list run for a week or two, so the shop can practice with no risk of stopping a truck.
2. Turn on enforcement (Phase 3). Office users get a "QC hold" explainer.
3. Phases 4–5 can be built in parallel with 2, but the check-sheet content must be reviewed by QC before go-live.

## Open questions for you

1. **"Unique program."** Is it per elevation (each line's CNC programming is new), or a CNC program file/number that can be reused across jobs? This decides whether repeats skip FAI. The plan assumes a reusable program number plus revision. A: CNC Program that can be reused across jobs. We will want to validate each time we run it first per job.
2. **FAI gate strength.** Should a missing FAI *block* the CNC step (hard), or only flag it and appear on the report (soft, as planned)? A: soft as planned.
3. **Visibility.** Should operators see that a line was selected, or should only QC and office see it, to avoid "inspection-quality" work on selected lines only? It should not be visible until the unit is marked complete, at which point it should prompt for inspection.
4. **Partials.** Is it right that a selected elevation sent as a partial isn't blocked until its final load? At this time, that is correct.
5. **Door and frame units.** Sample Door and Frame types separately (25% each, as planned), or treat a configured opening (door plus frame) as one unit? separately
6. **Who inspects.** Office users only, or shop-floor `fd_users` too (needs an inspector flag)? And may the person who built the elevation inspect it? fd_users, any of them (should make inspector flag unnecessary), fabricator may also be inspector but only occasionally.
7. **Override authority.** Which role gets `quality.inspections.override`? Admin
8. **Door branch.** Is `feature/digital-door-inspections` ready to merge as it is (QC'd on the floor yet)? And is turning its optional supervisor check into the **required 25% QC re-check** on selected lines the right way to tie the two together, or should door QC be a separate, independent sheet? not yet. lets develop it in a separate branch for now, tie in is fine
