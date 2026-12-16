Small and clear: ready to do
- 61, sync can stall for a day. Sync jobs are locked against overlapping, and a stuck lock lasts Laravel's default 24 hours. That's what stopped sync from Dec 13 to 14. The fix is a 10-minute lock plus schedule:clear-cache on container start. Then the hand-added override on the server can come out.
- 36, configurator entry sort. It now sorts by job number then door tag. You asked for status first (draft, reserved, released), then name.
- 59, shop floor printer per station. Per-user printer defaults landed, but the shop-floor tablet has nobody signed in, so it always prints to the company default. It needs a printer choice saved on each tablet (station 1 or 4). The admin printer screen in the left-list/right-details layout isn't done either.
- 63, mark a location in use with a note. "In use" currently only means "has stock". This needs a manual in-use flag plus the empty notes column. As mentioned above, I updated the cleanup doc to keep notes for this.
- 32, shipping role. No shipping role exists yet (roles are admin, manager, fabricator, viewer, retail, office_staff).

Needs a decision or a bigger piece of work
- 62, phones keep running the old field-app version after a deploy. Confirmed in the code: coming back into view only re-fetches data and never checks for a newer build. The item has a sound fix plan (report the build from /healthz, compare, reload when nothing is typed in). It's medium-sized and touches the field app's sync contract.
- 58, shop floor on an older iPad. Likely causes:
  - The stage colours use color-mix(), which needs Safari 16.2 or later; with no fallback, older Safari drops them.
  - If the iPad is older than iOS 13.4, the page's scripts won't run at all.

  The fallbacks are easy to add, but which iOS version is the iPad on?
- 60, "Preserve on edit, auto populate shipment to/from". There's no description. What's being lost on edit?
- 22, manual work order not in schedule (GRCC). Needs a reproduction.
- 21, mortise strike calculation. ML_STRIKE_OFFSET exists in the hardware-library variables but nothing uses it in the strike centreline. This needs your check of the formula.
- Bigger features:
  - 53: calibration tracker.
  - 2: hours database export.
  - 4: push/pull variables.
  - 8: material deductions by stick length.
  - 12, 18, 19: templates and kits.