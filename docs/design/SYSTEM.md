# The Premier design system

How the product looks and moves, on the web and on the phone. It stands above `docs/DESIGN_SYSTEM.md`, which holds the former names of the tokens. The parts by name are in `COMPONENTS.md`, the drawings in `CHARTS.md`, the phone in `PHONE.md`; all of them stand live in the gallery (`design/gallery`).

## What the owner decided

| When | What |
|---|---|
| 27 December 2026 | The Control Room is the identity of the whole product. |
| 28 December 2026 | The Control Room alone: a panel is named for what it holds and the figure leads. No heading states a finding, no ruled paper, no map. |
| the same day | A figure runs from the value that stood there to the new one in 240 ms. Never up from nought. |
| the same day, evening | The look was not beautiful enough. Four looks were drawn on real pages. |
| **the same day, 21:43 UTC** | **"الاثنين بالوسط مع المجرى الحي / خذ من كل تصميم مزايا واشكال وطبقها لتكون اكثر توسعا / انطلق وانجز التصميم"**: black, chalk and colour, joined with the living current, widened with the best shapes of the other two. |

The last line binds over those before it. The current of the money is drawn (`River`, `Falls`); a drawing is asked for and no longer kept small; a whole block may be a colour. What stays of the first ones: a panel is named for what it holds, a figure never runs up from nought, no map.

Never changed by a design: a calculation, a definition, a permission, the wall between companies, Odoo, an address or its answer, a function, a word that carries meaning. No figure is shown that the server did not send. What is unknown, estimated, forecast or old is said.

## One source

`design/tokens.json` holds every size, space, corner, time, weight and colour. `node design/build.mjs` writes `tokens.css` and `tokens.dart`; `--check` fails when they differ, when a contrast is too low, or when two neighbours in the order of hues are too alike. No page writes a number of its own: `node design/rewrite.mjs` turns them into tokens, and a test counts what is left.

## Ground and light

| | Dark | Light |
|---|---|---|
| Page | true black | cool chalk |
| Piece | charcoal, lit from above | white |
| **The piece that leads** | charcoal | **black** (`.ink`): one a window |
| Block | a hue, whole | the same hue |
| Rail | black | black |
| Float: dialog, menu, tooltip | lifted charcoal | white |

A piece has an edge that catches the light above and loses it below. Only a float has a shadow. In the depth of the page stands a breath of petrol, barely seen. Corners: 28 for a piece, 20 inside one, round for a button. No box in a box.

## Colour is a matter

| Hue | Is always |
|---|---|
| **lime** | now, chosen, needs you. **One block of it in a window** |
| violet | sold, earned, profit |
| azure | money in hand, collected |
| coral | owed and late, money out, at risk |
| orchid | people |
| teal, aqua | in order, what runs, what passes between systems |
| amber | goods, and what is to be watched |
| sky | the world outside, places |
| chalk, graphite, petrol | the measure and the rest |

In a ranking of categories the hues are an order (`ORDER`: violet, teal, azure, coral, orchid, amber, sky), the key names each, and a category keeps its hue on every page. Better and worse carry ▲ ▼ and a sign; a state has its icon and its word. Colour never says anything alone.

**Texture.** Wave: now. Hatch: did not happen, plan, forecast, estimate, unknown. Dots: things one can count. Water lines: the brand, and nothing else.

A hue has six steps, `--lit --hue --deep --ink --on --fill`: `ink` is the one text may take on a tile, `on` is what is written on a block. On a block everything takes `--on`.

## The centers

`data-center` on the page (`lib/centerOf.js`) gives two hues and a pattern of light to the rail, the map and the heads. They tint; they do not replace a matter: money owed is coral in every center.

| Center | Hues | Pattern | Leads with |
|---|---|---|---|
| Overview | violet, lime | current | the figure of the day, and the river from the countries to what is left |
| Finance | azure, violet | falls | the profit seen from the side, the cash beside it |
| Sales | violet, orchid | columns | the columns of its days, what waits |
| Customers | orchid, azure | weave | who they are, how they pay |
| Stock, supply | amber, teal | crates | what runs out, along its days |
| Strategy | teal, violet | threads | the options beside each other, the matters |
| Legal | graphite, sky; coral only on what is late | seal | the weight of a date |
| Enterprise | teal, azure | circuit | what passes between systems, what wants a hand |
| Workforce | sky, lime | swarm | who works, on what, at what quality |
| Plans | violet, amber | branches | what is expected, hatched, between its bounds |
| Tools, administration | graphite, teal | grid | whether it is on and well |

## Type

Alexandria for Arabic, Geist for Latin and for figures, served by ourselves, digits of one width. Sizes 12, 13, 15, 17, 21, 30, 46, 68. A name 600, a figure 660, what leads 700, text 400. Places after the point and the currency are quiet and stand beside the figure. No size under 12, no capitals, no spaced letters: they break Arabic. A heading is two or three words and carries no figure.

A figure is written by one part (`ui/FigureText.vue`, `ui/kit/figure.dart`): its digits run left to right in both languages, the unknown is a word, an estimate has its mark. A cell that is a sentence with a figure in it is `sentence` and not `numeric`, so that its words keep their order.

## The measure of one window

One leading piece with **one great drawing**. **One** block of lime. **One to three** blocks of other hues. The rest charcoal or white. No two pieces drawn alike. **At least one pair that grips** in the first window; under 1080 of room they come apart, each whole, in the order they are written.

A drawing fills its piece. Where a block is half empty the drawing is too small or the block too tall. Nothing is drawn under a cut corner. A name is never cut off where there is room for a second line. Where one of many is looked at, the drawing of the others steps back and their words stay to be read, in the third ink.

## Pieces

| Piece | By | For |
|---|---|---|
| Lead | `Tile rank="lead"`, `LeadArea` | the one matter of the page; black in light |
| Need | `NeedsYou`, `Tile rank="signal"` | what waits, on lime, where it can be decided. To a reader who may only look at a center the same words stand on graphite (`useMayAct`); a step that wants one right among several is asked for by its page (`onSignal(can(…))`) |
| Block | `Tile hue="violet"` | one figure of one matter with its drawing |
| Plain | `Tile` | a matter among others; `tint` gives its sign a hue |
| Quiet | `Tile rank="quiet"` | what belongs to the page and wants no ground |
| Glass | `Tile rank="glass"` | what lies over a drawing |
| With a way | `to="/…"` | the corner is cut and the round button stands in it. Where the reader may not go the piece is whole |
| A strip | `Strip` | three to six figures over a register, a record or a form |
| A pair | `Gripping`, `LeadArea form` | what leads and what waits, or two that belong together |

**States of a piece.** Pointed at: the round button turns, the edge lights, what belongs to it elsewhere stays and the rest steps back; let go, all of it comes back. At rest nothing is dimmed. Focus: a ring of 2 in `--signal-ink`. Pressed: 0.98. Loading: the shape of what comes (`PageComing` for a page), dark where the lead will be dark.

## Compositions

| Composition | When | By | See |
|---|---|---|---|
| **Instrument leads** | a page about one course: sales, cash | `LeadArea form="bay"` | `/sales`, `/finance` |
| **Step** | one figure leads and one thing waits | `Gripping form="step"` | `/`, `/legal/calendar` |
| **Register** | many rows are worked through; the drawing over them is of the same rows, and the row that is pointed at lights in it | `LeadArea` over `DataTable` or `Register` | `/inventory` |
| **Band** | a register with nothing to draw: the count and what narrows the rows stand on one low black piece, and the rows begin under it. A band 1,320 px wide never holds a count alone | `Register opening="band"` | `/workforce/results`, `/strategy/plans` |
| **Split** | a list is read one by one: the chosen one in full beside it | `SplitView`, `ListAndReading` | `/enterprise` |
| **Story** | one paper or one time read from top to foot | `Story`, `StoryPart` | `/legal/calendar` |
| **Bench** | the reader asks and the answer changes beside the question | `LeadArea beside-first`, `Workbench` | `/outlook` |
| **Wall** | many answers of one weight | `Wall` | `/statistics` |

A center does not use one of them for all its pages. A register, a record and a form are beautiful without a great drawing: a strip, a head with one mark, room.

## Which drawing for which question

| Question | Drawing |
|---|---|
| Where did the money come from and where did it go | `River`; seen from the side, by account, `Falls`; line by line `Statement` |
| How much in each period | `Posts` for up to a year, `Columns` with a table and the period before, `Tiny` in a block |
| How did the sum come together | `Climb` |
| Where is it going | `Course`; the cash over nought and under it `WaterLine` |
| What is it made of | `Ring` for three to six parts, `Split` as one band, `Strata` with what runs the other way |
| Who is largest | `Bars`; `Bubbles` where much hangs on few; `Hills` for up to five |
| Each with its share left | `Twin` |
| Who went up and who fell | `Ranks` |
| How far of a hundred | `Dial`, `Hundred`; many beside each other `Reaches`, `Capsules` |
| How many times the goal | `Units`, `Laps` |
| How old is what is owed | `Ages` |
| What is ours and what is owed | `Blocks` |
| How many are there | `DotField` over time, `DotCount` for those that wait |
| What ends when | `DayLine`; as squares `MonthsAhead`, `HeatCalendar` |
| Where does it stand on its way | `Stations` |
| What presses | `Orbit` |
| What is a score made of | `Rose` |
| Who owes, since when, how much | `Shoal` |
| From where to what state | `Weave` |
| Several courses over the same days | `Landscape` |
| Now against before | `Pair` |

One figure is a figure and no drawing. Never two scales, never a map, never a ring without its figures. The lines in a river run where something enters and leaves and are gone in the trunk, because nobody knows which money went where. Every drawing has its figure under pointer and key, a table for whoever cannot see it, and its words when there is nothing.

## The frame

**Rail.** Black, 76 wide, round buttons: a center each, the open one lime, a coral bead for what waits. Opened (256) and kept open by whoever wants it, it shows whole names, the count of what waits and the pages of the center on a thread. Its foot opens the **map**.

**Map and search** (Ctrl K) are one place: the field over everything, a coloured piece for each center, and on a black piece the pages of the chosen one. What is found takes the place of the map.

**Head.** The name of the page and, in capsules, whose figures and which days, the state of the data, search, notices, the person. What a page puts there comes after the bar and takes its room from beside the name, so that what is the same on every page never moves. Under it one row with the pages of the center; what has no room is under "more". From 900 to 1240 the search, the state of the data and the way to several companies are their signs alone, and a long name gives way before anything leaves the first row. Whose figures, for which company and over which days stand together in that row on a desk; a fourth choice, or a third in a window under 1240, takes a line of its own. Under 900 the rail gives way to one button that opens the map, where every center is in sight before any page. A control keeps its mark: a name that needs more room goes on in a second line, and never runs under it. What a page is there for stands behind one mark at the end of the row of its pages, and not over its first figure. `PageHeader` takes it as `purpose`; its `subtitle` is what is told of a record, its kind, its days or whose it is, and stays in sight. Beside that mark stand the views somebody kept (`KeptMark`) and, last, **what can be done on the page**: the `actions` of a page that tells nothing under its name stand there on every page, stay in reach all the way down and take no row of their own; a record keeps them beside what is told of it. So a page with nothing to tell begins right under the two rows of the bar, and no row of buttons, no choice of the office and no name of a view stands over its first figure (`InBar place="acts | kept | scope"`). In a small window the row of whose figures these are holds the companies and the days: a page with more to choose has a row of its own over its lead (`/cash-flow`).

## Movement

180 for an answer to a touch, 240 for a change of value or place, 320 for a page or sheet, one spring without a bounce. Only `transform` and `opacity` move on every frame. A chosen mark slides; a tile grows into its page; columns go from old to new; the theme and the language change in one breath. A drawing enters once and lets go: `backwards`, never `both`, which keeps hold of every part for as long as the page stands. What comes in many (a hundred dots, a field) comes by its columns, not one by one. Nothing runs for ever. Under reduced motion all of it stands still at its end.

## What a page costs

A page is a few hundred parts and is styled often, so a rule says whom it is about: `.words > :not(:first-child)` and not `* + *`, a class and not whatever stands after a summary. The hues and hatchings of the drawings stand once in the document and only as they are asked for (`fillOf('hatch', 'teal')`). `node tools/screens/speed.mjs` measures the slowest pages of both releases.

**A page comes from its head down, and stands still while it comes.** What it asks first is what its lead waits for, and what lies under the first window comes after it (`layout/Later`). A piece has its place and its height from the first moment, whether its figures are there or not: the first window in the shape it will have (`PageComing`), a lead of its own answer (`form="lead"`), the head of a register (`stands`), a tile (`:loading="308"`). What stands under something that is still coming has its place too and is seen once that has come (`useFillsDown`). A drawing with a file of its own is fetched while its figures are on their way (`lib/ahead.js`). Whatever moves on a page while it opens stays under 0.05 of the browsers' own measure.

## The states

Waiting (in the shape of what comes), nothing (what would fill it, and the next act), wrong (what, and again), old, not allowed, partly known: one part, `StateBlock`, in three depths. A lime piece says that nothing waits only when everybody asked has answered.

**All there is on a page.** Whatever it was asked for as, a state with nothing beside it and next to nothing under it takes the rest of the window: its first sentence at the size of a lead, the threads in the two hues of the center parting round a free place beside it, the one act that begins the page in black or white under the sentence, and at the foot, in outline and without a figure, the shape of what will stand there (`shape`: rows, days, columns, matrix, cards, paper, links, reading, rooms; the address says which where the page does not). It measures this itself (`useFirstWindow`), so a page asks for `StateBlock` or `NothingYet` as before and gives it three things: a first sentence that is short and says what is not there yet, a second that says what fills it, and the act in its slot. Where the slot is empty, what the head of the page offers comes to the sentence for as long. Beside other pieces it stays small. So a page with nothing on it does not say so twice: no count of nought over it, no panels each with its own "none", no field that searches nothing; whichever of them has to come first speaks for all. Who may not begin it is told whom to ask. A list of the strategy or the offices knows by itself that nothing was ever written in it (`list.isFirst`), and `CenterRegister` then leaves its head and its filters out. What the page has besides, and is worth reading before the first step, stands under a sentence that `leads`. In an office nobody works in the first step is the first employee. Among figures that are there, those that are nought are named together in one line and take no row each. Where all of them are nought the rows lead, and with no rows either the page says it once. A pair that is all there is takes the window with its drawing (`Gripping fills`). One matter alone is read across the page and stands in no list.

## Both directions, both themes, every width

Everything is written with start and end, never with left and right. Time runs from left to right in both languages, everything else with the reading; digits never turn. A page is looked at in Arabic and English, dark and light, at 1440, 1180, 834 and 390. Text 4.5 to 1, marks 3 to 1. Everything a pointer can do a key can.

## What goes wrong most often

- Half of a block is empty, or two blocks beside each other hold the same drawing.
- Two pieces of lime in one window; or lime for what is merely good.
- The highest column marked as if it were now. The wave is for now alone.
- Everything dimmed at rest because something is chosen from the start.
- One question with two answers on a page, each on its own basis. The basis stands beside the figure: of net invoiced, of ledger revenue, by orders.
- A tag that floats. It is joined to its mark by a stem.
- A figure said twice in one window.
- A drawing under the round button. In a cut corner nothing stands but the button.
- A class of a page that is called like the root of a part in it: a scoped style of the page dresses that root too, without a word.
- A column that is withheld in every row. It leaves the table and its reason stands once over it (`Untold`); one that is known in part stays.
- A hue taken because it is pretty. Ask what the matter is.
- Hatching for decoration. It says: this did not happen, or is not known.
- A name cut off beside empty room; two names on each other at 390.
- A figure written into a heading, a finding made a title.
- `?? 0` for what is not known.
- A number of one's own in a stylesheet; a class called like one of `charts/marks.css`.
- A page made only for Arabic or only for dark.
