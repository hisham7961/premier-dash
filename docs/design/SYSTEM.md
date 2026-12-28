# The Premier design system

What the product looks like from here on, on the web and on the phone. It replaces `docs/DESIGN_SYSTEM.md` where the two differ; that file is brought in line when the last page has moved.

## What the owner decided

| When | What |
|---|---|
| 27 December 2026 | **The Control Room** is the identity of the whole product (`directions/b`). |
| 28 December 2026 | **The Control Room alone**, in the owner's words: ب. غرفة القيادة اعتمده وحده. Nothing is taken from the other two directions: no ruled paper inside a sheet, no drawing of a flow, and no headline that states the finding. A panel is named for what it holds, and the figure leads. |
| the same day | A figure runs from the value that stood there to the new one in 240 ms or less. Never up from zero. |
| the same day | No map. Countries are compared by columns. |

**Deep, and everywhere.** By the order of 28 December 2026 every surface is rethought by itself: order of the content, what leads, the way through it, how data are shown and handled. `COVERAGE.md` says when one is finished.

What stays as it was, without exception: calculations, definitions of figures, permissions, the walls between companies, Odoo, addresses and their answers, every function. A page may show the same things in another order and folded; it may not drop one. What is unknown, estimated, forecast or old is told as before, only more quietly.

## One source

`design/tokens.json` holds every size, space, corner, time and colour. `node design/build.mjs` writes `backend/resources/css/tokens.css` and `mobile/lib/theme/tokens.dart`; `--check` fails when they differ or when a contrast is too low. No page writes a size, a space, a corner, a time or a colour by itself: a test counts them and the count may only fall.

## Four grounds

1. **Page.** Most things lie on it: headings, lists that belong to the page.
2. **Tile** (corner 26). One matter that leads or that opens. At most six in the first screen, never two of equal size beside a third of equal size: a tile has a rank. The tile that leads keeps graphite in the light theme (`.ink`). A tile that opens into a page has its corner cut out for the round button.
3. **Panel** (corner 26). Registers, statements, records and papers: one large tile holding a reading of the instrument.
   Inside it there is no paper and no ruling: rows stand apart by space and by alignment, one hairline under the head that
   stays while the rows run under it, figures aligned at the point, the naming column keeping the start. No box inside a box.
   A statement is the panel's table with its total at the foot; a row opens in its place.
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

**A panel is named for what it holds**, in two or three words, and the figure under the name leads. What the figure means
stands under it as a reading in `text-3`, never as the heading, and where a figure is missing the reading says so. No
heading is a sentence, and no heading carries a figure in it.

## Figures

One part, `Figure` (web `components/ui/FigureText.vue`, phone `ui/kit/figure.dart`): digits isolated and left to right, decimal points on one line in both directions, currency quiet, unknown in words, estimate with its mark, the note one touch away. Label and figure share an edge.

## The frame

**Web.** A floating dock at the inline start: the centers as icons, names on hover and focus, the chosen one bone, its mark slides. The last button opens the **map**: every center and every page the person may see, with search. No second column of navigation. On top the command bar: name of the page, search (Ctrl K), company and period where they act, state of the data in one word (the banner only when a figure must not be trusted), notices, person (theme and language live there). Under it at most one row of the pages of the center; what does not fit is under "more".

**Phone.** A floating tab bar with five places and the company under the thumb; a head of one row; lists with swipe acts; sheets with stops; the figure follows the finger on a chart; haptics on confirming. From 720 wide: list and detail beside each other and the dock instead of the tab bar.

## Drawings

Thick pill columns with a cap; the chosen one bone with grooves; stepped lines (no curve that invents a value); a balance drawn as the columns of its days with the running total stepped over them; waterfall with a magnified second half that says by how much; half gauges against a marked goal, their scale written; dot fields for countable pieces of work; small multiples on one scale; heat calendar; treemap; funnel; radar only for up to six measures on one scale; range of a forecast hatched. Never a donut over three parts, never two scales, never a map.

Each has: a title that names what is drawn, period and currency beside it, a legend only when names cannot stand at the marks, a figure under the pointer or finger, a way to the records where the server has one, a table for the screen reader and by a button for everybody, and its words when there is nothing.

## Movement

180 for an answer to a touch, 240 for a change of value or place, 320 for a page or sheet; one spring without bounce. Only `transform` and `opacity` on every frame. A tile grows into its page; the mark slides; a decided matter leaves and the next steps up; columns go from old to new; a list keeps its rows and moves them. Nothing runs for ever, nothing enters section by section. All stops under reduced motion.

## The states

Loading (in the shape of what comes), empty (what would fill it, and the next act), wrong (what and again), old, forbidden, invented, partly known. Small, middle and full page have one part for all three.

## Who works in the office

The people of the AI workforce have a face (their portrait of today stays), a state as word and shape, work now, done of given as dots, quality on a gauge against its goal. Who hands what to whom is a network -- each worker a point, each handing a line between two of them -- drawn only from what is recorded, and never as a flow. The Virtual Office stays as it was before the redesign, by the owner's word of 28 December 2026 (`OWNER_DIRECTIVE.md`): its building, its panels, its colours and how they are laid out. It takes the typeface and what goes round the page from here, and nothing else.

## Character of the centers

| Center | Leads with | Rhythm |
|---|---|---|
| Dashboard | the figure of the day and what needs you | bento |
| Finance, treasury | statement and waterfall, water line of cash | two great instruments, then sheets |
| Sales, customers, stock, supply, marketing | the columns of its days or of its ages, then the register | drawing over sheet |
| Strategy | options side by side, ranges | wide tiles, few words |
| Legal | the weight of a date, and what is said beside a clause | panels, calendar, no gauges, no ruled paper |
| Enterprise | what passes between systems, what is reconciled | a network, matrices |
| Workforce | the fleet and what waits | gauges, dots, the office |
| Settings | what is on and whether it is well | one sheet with sections |

## The Control Room alone, 28 December

The owner settled the direction a second time, in their own words: **ب. غرفة القيادة اعتمده وحده**. The three things this
work had taken from the other two directions go, wherever they stand:

| What goes | Where it was | What stands instead |
|---|---|---|
| The ruled paper of a ledger inside a sheet | statements, registers, legal papers | a panel: space and alignment hold the rows apart, one hairline under the head that stays |
| The drawing of a flow (a river of money, bands as thick as what they carry) | home, finance, the AI workforce | the columns of the days with the running total stepped over them, or a waterfall that says by how much |
| A heading that states the finding ("Of every 100 dinars 15.8 were left") | every page that leads with a figure | the panel is named for what it holds; the figure leads; the sentence stands under it as a reading |

Nothing else changes: the grounds, the colours, the type, the frame, the movement and the six states are the Control
Room's own and were never borrowed. Whoever redesigns a surface from now on builds only in this language, and whoever
finds one of the three on a surface already done mends it there.

### Where the three end, settled by the lead on 28 December

The register of surfaces counts 1,415 lines that carry one of the three, and three of its counts turned on questions
the owner's words do not answer by themselves. They are answered here, once, so that no engineer answers them again:

* **A network is not a flow, as long as its lines do not swell.** Who hands what to whom is a shape worth drawing:
  each worker or system a point, each handing a line between two. What was struck out is a quantity drawn as
  thickness -- "bands as thick as what they carry" -- and that is as true of a line in a network as of a river. So
  `charts/Network.vue` stays, and its lines are all of one weight; what is handed is read as a figure, on the line or
  in the table under the drawing. Direction is an arrow, not a width.
* **A hairline may part two things of different kinds; never two of the same.** The ruled paper that went is a rule
  under every row of one register. A single hairline between the head and its rows, over a total, or between two
  groups of controls that ask different questions, is structure and stays. Two rows of one register, two readings of
  one panel, two cells of one table: nothing between them but room.
* **A panel may hold parts, and the parts may be parted.** "No box inside a box" forbids a second bordered, raised,
  rounded ground inside a tile. It does not forbid a tile from holding two parts with a hairline between them, which
  is the statement's own shape, and the register's with its head.

An engineer who thinks a surface needs an exception to any of this writes it in `known/borrowed.json` with the reason;
nothing else closes such a line.
