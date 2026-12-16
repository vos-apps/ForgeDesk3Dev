# ForgeDesk Summary: 15 Nov to 15 Dec 2026

About 118 changes on the `develop` branch. This covers what was built, not what is live on production.

## Highlights

- **Shipping** gained a request and approval process, partial loads, jobsite pickups and signed delivery records.
- **Configurator** can pre-release doors, import door schedules and handle unequal pairs and Kawneer systems.
- **Labels:** door, frame and box labels now print from ForgeDesk, the shop floor and the field app.
- **Permissions** were overhauled, and pricing is now hidden by the server as well as on screen.
- **Boxes now count as stock** at their storage location.

## Features added

### Shipping and field app
- Ship-date changes by office staff go to a manager for approval, with email notices. Shipments added on the field app also arrive as requests.
- Crews can mark a partial load, which creates a second trip. Elevations left behind carry over to a follow-up shipment.
- Pickups by others, jobsite pickups, a shipping address book, and manual ordering of shipments within a day.
- The field app captures the receiver's signature and photos of the signed ticket.
- Shipping requests can list "Other" material, described in the notes.

### Configurator and hardware library
- Doors can be pre-released to the shop before their work order is issued, then attached to it later.
- A door schedule CSV can be imported into hardware sets and draft configurations.
- Added unequal pairs, Kawneer support, a frame series editor and automatic backer selection.
- The hardware library and the configurator admin page were rebuilt.
- Door and frame sheets were redesigned for the shop. A warning shows when a parts list is out of date.

### Shop floor and CutFlow
- Cut steps start and complete on their own as pieces are cut.
- The shop floor tablet gained undo and step progress.
- Cut lists can be archived, have add-on lists, and appear on the work order.
- Work orders and cut lists print as PDFs.
- Added a Project Engineer Review step and an "Unreleased" figure on the programming queue.
- The work queue and company calendar account for holidays.

### Labels and printing
- Any number of label printers, with defaults per user and per tablet.
- Door and frame labels, plus box labels that can be printed from a phone on the shop wifi.

### Inventory, purchasing and quality
- Parts in a box are stocked at that box's storage location, and picks, transfers and counts keep the box up to date.
- Cycle counting reports when each item was last counted, with its ABC class.
- Purchase orders include the supplier's sales tax.
- Quality reports use a fixed list of problem types matching the paper form.

### Across the app
- One search behaves the same way throughout, and tolerates typos and punctuation.
- Menus and pages show only what each role can use.
- Admins can send password reset emails from Admin > People.

## Major bug fixes

- **Saw safety (TigerStop):** after a Dec 10 crash caused by garbled commands, the bridge stops bad moves at once and moves only from a standstill.
- **CutFlow:** fixed stick and recut errors. Only the saw's own tablet can now move it.
- **Field sync:** an interrupted sync blocked all syncing from Dec 13 to 14. Locks now clear after 10 minutes and at startup.
- **Maintenance:** edits and deletes of tasks and service records reported success but never saved. Dates also showed a day early.
- **Job completion:** some jobs stayed active after their work was done, and others could count as done too early. Status now follows the work orders.
- **Pre-release work orders:** closing one could hide doors still waiting for their real work order.
- **Reports:** several reports and exports came up blank or failed, and some usage totals missed transactions.
- **Quality report PDFs:** descriptions were lost on pages with photos. Missing ones are filled in from the stored PDFs.
- **Pair openings:** left and right leaves were counted as two openings.
- **Tool installs:** fixed a crash for tools with no set life.

## Behind the scenes

- Dev can be refreshed nightly from the latest production backup.
- The full test suite runs automatically after Claude Code changes.
- Fixed the release workflow and setting up the dev stack on a new machine.

## Check before deploying

- **Pricing access:** the permissions update gives `pricing.view` only to admins and managers. Confirm Office Staff has it, or they lose reservation cost summaries.
- **Saw bridge:** ForgeDesk now requires tiger-bridge 0.7.0, so update the bridge at the same time.
- **"Other" material hotfix:** don't re-apply the Dec 15 live patch once this release is installed.
