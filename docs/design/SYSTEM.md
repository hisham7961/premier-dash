# The Premier design system

What the product looks like from here on, on the web and on the phone. It replaces `docs/DESIGN_SYSTEM.md` where the two differ; that file is brought in line when the last page has moved.

## What the owner decided

| When | What |
|---|---|
| 27 December 2026 | **The Control Room** is the identity of the whole product (`directions/b`). From **the Ledger** (`directions/a`) come statements, registers and papers. From **the Current** (`directions/c`) come the drawing of a flow and the headline that says the finding. |
| the same day | A figure runs from the value that stood there to the new one in 240 ms or less. Never up from zero. |
| the same day | No map. Countries are compared by columns. |

**Deep, and everywhere.** By the order of 28 December 2026 every surface is rethought by itself: order of the content, what leads, the way through it, how data are shown and handled. `COVERAGE.md` says when one is finished.

What stays as it was, without exception: calculations, definitions of figures, permissions, the walls between companies, Odoo, addresses and their answers, every function. A page may show the same things in another order and folded; it may not drop one. What is unknown, estimated, forecast or old is told as before, only more quietly.

## One source

`design/tokens.json` holds every size, space, corner, time and colour. `node design/build.mjs` writes `backend/resources/css/tokens.css` and `mobile/lib/theme/tokens.dart`; `--check` fails when they differ or when a contrast is too low. No page writes a size, a space, a corner, a time or a colour by itself: a test counts them and the count may only fall.

## Four grounds

1. **Page.** Most things lie on it: headings, lists that belong to the page.
2. **Tile** (corner 26). One matter that leads or that opens. At most six in the first screen, never two of equal size beside a third of equal size: a tile has a rank. The tile that leads keeps graphite in the light theme (`.ink`). A tile that opens into a page has its corner cut out for the round button.
3. **Sheet** (corner 26 outside, ruled inside). Registers, statements, records and papers: one large tile whose inside is the Ledger: hairlines, columns, no box in the box. A statement is table and waterfall in one; a row opens in its place.
4. **Float.** Dialog, menu, tooltip, side panel, sheet of the phone. Only these have a shadow.

## Colour says something or is not there

- **Signal** (citron): one thing in a screen, what needs you now or the one act of the page. Never decoration, never a series.
- **Bone**: the chosen thing (tab, period, column under the finger).
- **In and out** (blue, clay): money in and out, better and worse, the first two series. Better and worse always carry ▲ ▼ and a sign.
- **Good, watch, critical**: states, always with their icon and their word. The usual state has no colour and no chip: plain text.
- Text in a link is text with a line under it. Identity of a center is its composition, not a coat of colour.

**Solid happened. Hatched did not: plan, forecast, estimate, not known.** One rule in every drawing of the product.

## Type

Alexandria for both scripts, served by ourselves, tabular digits. Figures that lead: 72 or 44, weight 300, the places after the point and the currency in `text-3`. Headline of a page or tile 20 or 15, weight 500. Text 15, dense tables 13, notes 12, papers to be read 17 with leading 1.85. No size under 12, no capitals, no spaced letters.

**The headline says the finding** where the answer of the server holds what it takes ("Of every 100 dinars 15.8 were left"). It is a sentence out of the translations with figures in it, for each case one, and where a figure is missing it says that. Where there is no finding, the name of the page stands.

## Figures

One part, `Figure` (web `components/ui/FigureText.vue`, phone `ui/kit/figure.dart`): digits isolated and left to right, decimal points on one line in both directions, currency quiet, unknown in words, estimate with its mark, the note one touch away. Label and figure share an edge.

## The frame

**Web.** A floating dock at the inline start: the centers as icons, names on hover and focus, the chosen one bone, its mark slides. The last button opens the **map**: every center and every page the person may see, with search. No second column of navigation. On top the command bar: name of the page, search (Ctrl K), company and period where they act, state of the data in one word (the banner only when a figure must not be trusted), notices, person (theme and language live there). Under it at most one row of the pages of the center; what does not fit is under "more".

**Phone.** A floating tab bar with five places and the company under the thumb; a head of one row; lists with swipe acts; sheets with stops; the figure follows the finger on a chart; haptics on confirming. From 720 wide: list and detail beside each other and the dock instead of the tab bar.

## Drawings

Thick pill columns with a cap; the chosen one bone with grooves; stepped lines (no curve that invents a value); a balance over its daily in and out; waterfall with a magnified second half that says by how much; half gauges against a marked goal, their scale written; dot fields for countable pieces of work; bands of a flow as thick as what they carry; small multiples on one scale; heat calendar; treemap; funnel; radar only for up to six measures on one scale; range of a forecast hatched. Never a donut over three parts, never two scales, never a map.

Each has: a title that says the finding, period and currency beside it, a legend only when names cannot stand at the marks, a figure under the pointer or finger, a way to the records where the server has one, a table for the screen reader and by a button for everybody, and its words when there is nothing.

## Movement

180 for an answer to a touch, 240 for a change of value or place, 320 for a page or sheet; one spring without bounce. Only `transform` and `opacity` on every frame. A tile grows into its page; the mark slides; a decided matter leaves and the next steps up; columns go from old to new; a list keeps its rows and moves them. Nothing runs for ever, nothing enters section by section. All stops under reduced motion.

## The states

Loading (in the shape of what comes), empty (what would fill it, and the next act), wrong (what and again), old, forbidden, invented, partly known. Small, middle and full page have one part for all three.

## Who works in the office

The people of the AI workforce have a face (their portrait of today stays), a state as word and shape, work now, done of given as dots, quality on a gauge against its goal. Who hands what to whom is the drawing of the flow, drawn only from what is recorded. The Virtual Office keeps its light and rooms and takes type, frame and panels from here.

## Character of the centers

| Center | Leads with | Rhythm |
|---|---|---|
| Dashboard | the figure of the day and what needs you | bento |
| Finance, treasury | statement and waterfall, water line of cash | two great instruments, then sheets |
| Sales, customers, stock, supply, marketing | the drawing of its flow or ages, then the register | drawing over sheet |
| Strategy | options side by side, ranges | wide tiles, few words |
| Legal | paper and margin, dates | sheets, calendar, no gauges |
| Enterprise | flows between systems, what is reconciled | bands, matrices |
| Workforce | the fleet and what waits | gauges, dots, the office |
| Settings | what is on and whether it is well | one sheet with sections |
