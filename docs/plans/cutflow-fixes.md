# CutFlow: bug fixes and lighter refresh

Status: **not started** (written 2026-12-04). Every bug below was reproduced with a fake saw. The code is in
`laravel/app/Livewire/CutFlow/Dashboard.php` unless noted.

## Before anything else: saw access

`/cut-station` opens without signing in, Manual Override works there, and an empty tablet allowlist lets any device
move the saw. Set `CUTFLOW_TABLET_ALLOWED_IPS` to the tablet's address on every server that can reach a TigerStop.
Consider refusing saw commands when the list is empty, instead of allowing them all.

## Bugs

1. **Signing in on another device cancels the running stick.** The first sign-in of a browser session calls
   `endActiveSticks()`, which ends every active stick. It should end only this station's stick.
   Needed for [two stations](cutflow-multi-station.md).
2. **Tapping a part in the cut list mid-stick.** `switchProfile()` changes the working profile while a stick is
   loaded. Collapsing the current part makes `advanceStick()` pass null to `unassignedPieces()` (TypeError, after the
   cut is logged). Opening another part makes the next stick prompt ask for that part.
   Fix: `advanceStick()` should use the stick's own `part_name` and `finish`, and looking at a part should not change it.
3. **Recut ignores the loaded stick.** `recutEntry()` adds the piece to the active stick without checking the profile
   or remaining length, and can be tapped repeatedly (`qty_remaining` goes above `qty_original`). Stick 217 ended up
   with 344" of parts on 288". Fix: add it only if the profile matches and it fits (and re-plan the drop); otherwise
   return it to the cut list. Cap the quantity as `recutPart()` does.
4. **Failed manual moves still count.** `confirmModal()` logs a cut and prints a label even when the move failed.
5. **A stick too short for any piece shows "Stick complete".** `buildStick()` in `CutPlanner` saves an active stick with
   no pieces, which is loaded again when the page reloads. Fix: don't create it; say nothing fits.
6. **Stop Stick and Recut (from the cut log) don't check for a sign-in.**

Each fix gets a regression test using the fake bridge (see `CutStationJobPickerTest`).

## Lighter refresh

The TigerStop badge polls every 3 seconds, and each poll rebuilds the whole page (48 queries, about 250 ms on the idle
screen). In `refreshTigerBridgeStatus()`, call `$this->skipRender()` when none of these changed: connection, position,
travel limits, bridge version, poll interval. Still do a full refresh every 30 seconds, so imports and cuts made
elsewhere appear without a tap. Only skip for the poll itself: the method is also called from `mount()` and `doMove()`,
which must render.
