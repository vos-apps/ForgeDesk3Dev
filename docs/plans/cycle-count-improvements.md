# Cycle count improvements: what's left

From the 2026-12-16 review of cycle counting. Labeled boxes (sealed / contents / missing, QR scanning) and the
approval fixes are done; see `docs/archive/cycle-count-workflow.md` for how counting works now. Figures are from the
dev database on that date.

## Fix first

1. **Counting by category finds nothing.** Session creation filters on the old `products.category_id`, which is empty
   on all 797 active products. Use the `category_product` links (`categories()`). Only 20 links exist, so products
   also need categorizing before this is useful.
2. **The same stock can be in two open sessions.** Warn or block when a line's bin is already in a planned or
   in-progress session.
3. **Editing or deleting a session returns a 500.** The routes exist (`apiResource`), but the controller has no
   `update` or `destroy`. Add them, or drop the routes.
4. **Some choices make an empty session.** Specific products plus a location none of them are stocked at creates a
   session with no lines. Refuse it, as already happens when no products match.
5. **Duplicate rows in Default Storage.** 8 products have two loose rows there (P1135-0R: 2000 and 225), so each is
   counted twice. Merge them, and stop new ones.

## Then improve

6. **Blind counts.** Hide the expected quantity from the counter, and ask for a recount on a big difference.
7. **Better review limits.** The limit is 5 units for everything, so 5 packs of 100 passes as "within tolerance".
   Use a percentage or dollar value, perhaps tighter for A items.
8. **Reason codes.** 1,385 of 1,405 variances have no note. A short required list (miscount, unrecorded pick, damaged,
   wrong bin, receiving error) would show why stock drifts.
9. **"Found here" button.** Add a product to the count that's in the bin but not on the list. Boxes already have this
   through scanning; loose stock doesn't.
10. **Suggested sessions.** Build them from the ABC and Last Counted report, e.g. A items monthly, B quarterly, C yearly.
11. **Second-person approval.** For large variances, require someone other than the counter. They are usually the same
    login today.

## Suggested order

1 to 5 as one batch, then 6 to 8 together (all three change the count and review screens), then 9 to 11.

## Open questions

- Two open sessions with the same stock: warn, or block?
- Review limit: percentage, dollars, or both, and what numbers?
- Who may approve large variances?
