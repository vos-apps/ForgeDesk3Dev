# CutFlow: multiple cut stations (TigerStop + manual saw)

Status: **on hold until the Saw 1 printer is approved** (written 2026-10-09, updated 2026-12-04). Nothing is built.

## Update 2026-12-04: what is needed first

- **Saw 2** is the existing TigerStop setup, run only from its own tablet, which also runs `tiger-bridge`.
- **Saw 1** has no saw connection: stick planner and label printer. The operator sets the length by hand. Operators use
  their own assigned iPads.
- Both saws share the drop rack and stock pool. Neither can change the cut list the other is using.

- **One page, one ForgeDesk.** Both saws use `/cut-station` and the same database; a second copy of the app is not needed.
  After the PIN, the bridge device can open Saw 2 and every other device gets Saw 1.
- **Proving it is the bridge device:** the page asks the bridge on its own machine (`http://localhost:9111`) for a short-lived
  signed code, and ForgeDesk checks it before allowing a Saw 2 sign-in. Needs a new bridge endpoint limited to ForgeDesk's
  address, and a check that the device's browser allows an HTTPS page to call localhost. Fallback: the IP allowlist, which
  only works if ForgeDesk sees each device's own address.
- **Locking:** a station claims a part (profile + finish) on its selected work orders when it
  starts working on it. The other station sees it as "In use at Saw 2" and can't plan sticks, recut or stop sticks for
  it, but can cut other parts of the same job. Locking whole work orders is simpler, but "Select all open" would then
  shut the other station out. Check the claim on the server when a stick is built, not only in the page.
- **Releasing a claim:** when the operator moves to another part, the last operator signs out, or there are no taps for
  15 minutes with no stick in progress. A stick in progress keeps its lock; a manager can release it.
- **One device per saw:** a second iPad choosing Saw 1 sees who has it and must confirm to take over. The active stick
  carries over. A helper can be added by PIN on the device in control.
- **Saw access:** moving Saw 2, including Manual Override, needs a sign-in on the bridge device.
- **Printing at Saw 1:** Zebra ZT411 on Wi-Fi. ForgeDesk sends ZPL straight to the printer (port 9100), with no print server
  or second bridge. Port the label layouts from `tiger-bridge/server.js` to PHP and scale them to the printer's resolution
  (they are drawn for 203 dpi; the ZT411 also comes in 300 and 600). Needs a printer address setting for Saw 1, a fixed
  address for the printer, and a network route from the ForgeDesk server to it.
- **Already done:** the bugs in [cutflow-fixes.md](cutflow-fixes.md). A stick now belongs to the device cutting it (a cache
  entry); replace that with the station.

## Goal

Run two CutFlow instances side by side:

- **Saw 2** — automated TigerStop: CutFlow moves the stop and prints labels.
- **Saw 1** — manually set saw: CutFlow shows the target length and prints the label; operator sets the stop by hand.
- Later, Saw 1 gets its own TigerStop + controller + printer, so the design must let a station change `kind` without a rewrite.
- Separation of control, and no conflicts when both saws cut the same job.

## What is singleton today

1. **One bridge/printer.** `CutFlowSetting` (single row) holds `bridge_url`, `bridge_token`, `bridge_fake`, `cut_sensor_active`, `tablet_allowed_ips`. `TigerBridgeClient` reads it in its constructor; every move/print/status/sensor call goes to that one URL.
2. **One active stick.** `Dashboard::mount()` (`app/Livewire/CutFlow/Dashboard.php` ~L161) loads `StickSession::where('status','active')->whereNull('cancelled_at')->latest()->first()`. Two tablets would share it.
3. **Tablet IP allowlist** is one global list (`config/cutflow.php`, `CutFlowSetting::tabletAllowedIps()`).
4. Session state (`cutflow_active_job_ids`, crew, operator) is per browser session — already per-device, fine.

## Already safe across two saws

- `CutPlanner` availability = `qty_remaining` minus qty pending on built sticks, globally — Saw B can't be handed a part Saw A has on an open stick.
- `$item->part()->decrement('qty_remaining')` is an atomic SQL decrement.
- Stock consumption (`CutConsumptionService`) is an append-only ledger.

## Plan

1. **`cut_stations` table** (cutflow DB): name, kind (`tigerstop`|`manual`), bridge_url, bridge_token, bridge_fake, cut_sensor_active, tablet_allowed_ips, optional printer endpoint. `CutFlowSetting` keeps only global values (kerf, stock length, optimizer). Migrate current bridge values into a "Saw 2" row.
2. **`station_id`** on `stick_sessions` and `cut_log_entries`; backfill existing rows with station 1. Lets history/labels/reports say which saw cut a piece.
3. **Scope Dashboard by station.** Route like `/cut-station/{station}` (PWA manifest/sw already scoped under `/cut-station`, so each tablet installs its own). Then: active-stick lookup filtered by `station_id`; `TigerBridgeClient` constructed from the station; IP allowlist per station.
4. **Manual mode** (station flag): skip `move()`, position-match and range checks, and the cut-complete sensor; show target length, print label, operator confirms cut. Upgrading to a second TigerStop = change `kind` + set bridge URL + run a second tiger-bridge.
5. **Printing.** Manual saw needs a print endpoint: second tiger-bridge instance doing only `/print`, or a print-only mode. **Check the tiger-bridge repo (separate Node app, not looked at yet)** for multi-instance/multi-printer support. Optionally print the saw name on labels (`DropLabel` / label payloads).

## Conflict avoidance (same job on both saws)

- Splitting a profile's cut list across saws is legitimate and the planner handles it. Optional: soft warning ("Saw 2 has an active <profile> stick for this job"), or hard lock per profile+job. Start with the warning.
- `recutEntry` (`increment qty_remaining`) and `stopStick` (cancel by `activeStickId`) need a station check so one tablet can't recut/cancel the other's work.
- Stale counts: Livewire fetches per interaction, so "remaining" can lag on the other tablet; add a light poll/refresh on the job list.
- Drop rack / `DropPlanner` are stock-wide: if both saws share one rack, two tablets could claim the same drop — needs a claim, or station-scoped sessions/drops.

## Rough size

Migrations/models: small. Station-scoped Dashboard + settings UI: the bulk (Dashboard is ~1450 lines, but changes concentrate in `mount`, bridge construction, and a handful of `StickSession::` queries). Manual mode: small–medium. Hardware/bridge side: depends on bridge repo. Tests: two-station scenarios (active-stick isolation, shared planner, recut/cancel scoping).

## Open questions

- Which resolution is the Saw 1 printer (203, 300 or 600 dpi)?
