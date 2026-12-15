# Quality reports: problem type changes for review

Prepared 2026-12-15 (dev items 13 and 54). Checked against a copy of the prod data from 2026-12-14.
Nothing changes on prod until this is approved and deployed.

## The list

A report's problem type can now only be one of these:

- Framing Assembly Issue
- Hardware Fitment Issue
- Hardware Function Issue
- Length/Size Issue
- Extrusion Defect
- Missing Hardware
- Missing Extrusion
- Missing Vinyl
- Missing Accessories (Setting blocks, screws, ect)
- Missing Stops
- Other

How to choose between the two "Missing" types:

- **Missing Hardware** is door hardware only: hinges, locks, closers, pivots.
- **Missing Accessories** covers missing screws, bolts, shear clips, brackets and setting blocks.

The picker shows this rule as a hint, and "Other" no longer takes a typed-in type; details go in the description.

## Changes to all existing reports

| Change | Reports |
|---|---|
| "Fitment Issue" (the paper form's wording) renamed to "Hardware Fitment Issue" | 23 |
| "Workmanship" (not on the list) changed to "Other" first, then recategorised below (#137). Its description now starts with `[Problem type: Workmanship]` so the original label is kept. | 1 |

## Individual reports recategorised

| # | Date | Job | Elevation | Description | Was | Now |
|---|---|---|---|---|---|---|
| 7 | 2025-11-13 | Consumers Credit Union Rockford | Storefront Elev | Tubelite front set style, every vertical is missing vinyl only on the male snap in side | Framing Assembly Issue | Missing Vinyl |
| 13 | 2025-12-04 | LCC Gannon | ALL | One screw missing on E4500 horizontals | Framing Assembly Issue | Missing Accessories |
| 43 | 2026-02-24 | Country Folk Dairy | FR 2 | 8 hinge screws in bag. I need 12 | Missing Hardware | Missing Accessories |
| 44 | 2026-02-24 | 5002 Plainfield | 120A | No hinge screws were sent with door | Missing Hardware | Missing Accessories |
| 52 | 2026-03-31 | Frattalone | 18E | missing a screw that does to door header. and 2 lose screws | Missing Hardware | Missing Accessories |
| 58 | 2026-05-08 | Corewell Greenvile CT | Interior Door | No hinge screws for continuous hinge | Missing Hardware | Missing Accessories |
| 88 | 2026-07-20 | Division Fire Station | SF 13 | Crash stop was not notched the amount required/door latch would not work properly | Hardware Function Issue | Hardware Fitment Issue |
| 89 | 2026-07-22 | MSU PESB | E4 | Holes punched in left jam are in wrong location | Length/Size Issue | Framing Assembly Issue |
| 134 | 2026-10-28 | 4250404 Howell SW | 36 | Missing the 4" cap for this frame | Missing Stops | Missing Extrusion |
| 136 | 2026-11-10 | 4250402 MSU PESB | 34e | Need all bolts installed in brackets | Missing Hardware | Missing Accessories |
| 137 | 2026-11-10 | (none) | (none) | Exterior bead on vents needs cut out and reseal | Workmanship | Framing Assembly Issue |
| 125 | 2026-10-12 | Kent company | Door transom 3-e2 | Missing shear clip. One hole was drilled | Missing Hardware | Missing Accessories |
| 140 | 2026-11-30 | 4250404 Howell SW | 7 | Missing fab screws for head on one side | Missing Hardware | Missing Accessories |

Missing Accessories now also covers #29 (Jiffy Lube 1-E1, "I was given 9 out of 19 hinge screws"), which was already filed there.

## Reviewed and left as they are

- **#65**, "frame was built out of square": stays Length/Size Issue.
- **Borderline cases**, left as filed:

  | # | Description | Filed as | Could also be |
  |---|---|---|---|
  | 60 | factory end not cut off | Extrusion Defect | Length/Size |
  | 105 | factory end not cut off | Extrusion Defect | Length/Size |
  | 74 | back vinyl cut too short | Framing Assembly | Length/Size |
  | 135 | sub-sill corner cut the wrong way | Length/Size | Framing Assembly |

## Descriptions recovered from the PDFs

Four reports imported from PDF had no description. Each was on a page with photos, which the parser
dropped (now fixed). Each description is read again from the stored PDF:

| # | Description | Type |
|---|---|---|
| 120 | Horizontal cut too short | Length/Size Issue (unchanged) |
| 125 | Missing shear clip. One hole was drilled | moved to Missing Accessories (above) |
| 129 | Head cut at 35.5 instead of 35.75 | Length/Size Issue (unchanged) |
| 131 | Horz are offset of vert | Framing Assembly Issue (unchanged) |

Only empty descriptions are filled; nothing typed in is replaced.

## Totals after the changes

| Problem type | Before | After |
|---|---|---|
| Framing Assembly Issue | 41 | 41 |
| Length/Size Issue | 34 | 33 |
| Hardware Fitment Issue | 23 | 24 |
| Extrusion Defect | 12 | 12 |
| Missing Accessories (Setting blocks, screws, ect) | 3 | 11 |
| Missing Extrusion | 5 | 6 |
| Hardware Function Issue | 5 | 4 |
| Other | 3 | 3 |
| Missing Stops | 3 | 2 |
| Missing Vinyl | 1 | 2 |
| Missing Hardware | 7 | 0 |
| Workmanship (not on the list) | 1 | 0 |
| **Total** | **138** | **138** |

"Before" counts "Fitment Issue" as Hardware Fitment Issue.

## How it's applied

Two migrations, run on deploy:

- `2026_12_15_000001_restrict_quality_problem_types_to_the_list`: the rename, plus "Other" for anything not on the list.
- `2026_12_15_000002_recategorize_reviewed_quality_reports`: the individual changes above.
- `2026_12_15_000003_fill_quality_descriptions_from_their_pdfs`: the recovered descriptions.

Each individual change only applies if the report still has the type shown under "Was". A report
recategorised by hand before the deploy keeps its new type.
