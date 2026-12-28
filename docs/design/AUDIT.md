# Audit of the design, before anything is changed

27 December 2026, tree at `eabc9b7b5`. Seen with an invented business: 68 web pictures and the phone pictures listed in `BEFORE.md`, all looked at, and the running pages measured in the browser. What each part reaches is counted in `COMPONENTS.md`, every page is in `coverage/web.md`: **428 web pages, 452 phone screens, 36 phone sheets.**

## In one paragraph

The house is honest, complete in two languages, and well disciplined in colour. It is also grey, equal and slow to come to the point. Every page is made of the same white box with a 16px corner, every figure has the same weight, and the answer stands under a stack of navigation, pills, banners and explanations. It says everything and stresses nothing. That is not cured page by page: twelve shared files carry nine pages in ten, so most of the change can be made once.

## The faults, by how many pages one mend improves

Reach: web pages of 428. Severity: P1 hurts reading or work, P2 weakens, P3 polish.

| ID | Fault | Sev | Reach | Evidence | Mend | Proved when |
|---|---|---|--:|---|---|---|
| WEB-01 | **No scale for type, space or corner size is in force.** The house looks approximate: neighbours differ by half a pixel, nothing lines up between two pages. | P1 | 428 | `font-size` written 3,215 times with 56 sizes; 134 `gap`, 199 `padding`, 53 breakpoints; no size or space token in `app.css`; a page shows 8 to 20 sizes at once | Tokens: 9 type steps, 8 space steps, 3 corner steps, 4 breakpoints; rewrite by script; a guard test that refuses literals | A count of literals outside the tokens is 0, by test |
| WEB-02 | **The figure comes late.** At 1440x900 in a center the first figure is at 727 to 1,308 px, often under the fold. On a small screen at up to 2,432 px. | P1 | 360 | `/legal` 1,308 and 2,432; `/strategy` 955 and 1,697; `/enterprise/marketing` 892 and 1,147; `/sales` 330 and 566 | One page head of two rows at most: name, one row of scope, days and acts. Banners become one line. Notes go below | First figure above 420px at 1440 and above 480px at 375 on every T1 and T2 page |
| WEB-03 | **Two side navigations and a tab wall.** The global one holds 54 entries in 9 groups and is 2,476px tall in a window of 838: 39 entries are out of sight. A center adds a second one of 224px, then up to 18 tabs in four rows. The page keeps 968 of 1,440px. | P1 | 360 | `SideNav.vue`, `CenterNav.vue`, `ModuleTabs.vue`; `/enterprise/treasury` offers 40 links in its page before a figure | One rail with the centers, one panel with the pages of the open center; tabs of one row that roll up the rest; a palette on Ctrl K | One navigation column; no tab bar over one row; content at least 1,120px at 1440 |
| WEB-04 | **Everything is one white box.** Sections, figures, lists, notes and warnings share a surface, a 16px corner and a hairline; 26 boxes on the strategy tower, 18 on finance. Nothing leads. | P1 | 340+ | `--radius-lg` 348 uses; 377 boxes written by hand in 338 files; `CenterRegion` and `WorkforceRegion` have the same style | Four levels of surface: the page itself, a ruled group, a panel, a critical panel. Most sections lose their box | No more than 6 boxes in the first screen; no surface written by hand |
| WEB-05 | **Money in Arabic does not line up.** Amounts in an Arabic table stand at the left edge, so their first digits line up and their decimal points do not; KWD with three decimals beside AED with two makes a ragged column. | P1 | 255 | `DataTable.vue:346` (`text-align: left` for RTL); visible on orders, customer, cash flow | A figure cell with its currency in a fixed place and the amounts aligned on the decimal point, in both directions | Same magnitude has its decimal point on one vertical line, in AR and EN |
| WEB-06 | **A figure leaves its label.** In Arabic blocks the label is at the right and the value jumps to the left edge, on some parts and not on others. | P1 | 200+ | `app.css:401` `.num` sets `direction: ltr` on whole blocks; seen on sales at 375, supplier, permissions | Isolate the run of digits, never the block; one Figure part used by all | Label and value share an edge in every pair |
| WEB-07 | **Explanations drown the figures.** Grey paragraphs above, beside and under everything; "what these figures mean" five times on the dashboard; notes longer than the figures under marketing. A reader learns to skip them, and then skips the one that counts. | P1 | 300+ | `ExplainNotes` reaches 164 pages, `ListNotes` 70, `ConfidenceNote`, `CoverageNote`, `GapsNote` | One note behind its figure: a mark, opened on demand. Only what changes the meaning of the number stays in sight, in one line | No more than two lines of explanation in the first screen, and nothing said is lost |
| WEB-08 | **Whose and when are asked three times.** A company pill, a company field and a tab of countries or companies; also on pages where a company means nothing. Pills carry pictures out of the emoji font. | P1 | 420 | `ScopePill.vue:103` (a house), `DateRangePill.vue:36` (a calendar), `PageHeader.vue:52`; name cut to "Cedarline Medic..." | One scope bar, shown only where it acts, with the whole name | One company control on a page, none where it has no effect |
| WEB-09 | **Emoji and font characters as icons**, against the owner's order; they differ by device. | P2 | 426 | `StateBlock.vue:49-53`, `TopBar.vue:47`, the sun and moon, carets in five files | Icons of one set | A test finds no such character in a template |
| WEB-10 | **Everything is still.** Tabs, rows, sheets, filters and pages change without a movement that says what became what. | P2 | 428 | 13 transitions and 8 animations in 1,621 files; tokens unused | Five movements in shared parts: page, tab line, opening, list change, figure change | Each at 60 frames, each absent under reduced motion |
| WEB-11 | **The usual state shouts.** A chip on every row for what is normal ("confirmed" 25 times) hides the one that is not. | P2 | 355 | `StatusChip` 387 files; orders, deliveries, purchase orders | The normal state is plain text; colour and icon are for exceptions | At most a fifth of the rows of an ordinary list carry colour |
| WEB-12 | **Charts are few, small and cannot be asked.** One thin violet line for nearly everything; no zoom, no comparison, no way to the records. 352 pages have nothing drawn, the strategy forecasts among them. A line joins days that have nothing to do with each other. | P1 | 38 now, about 120 later | `TrendChart` and five others; only `ScatterPlot` opens a point; an all negative cash flow is a filled wall; an all zero product shows an empty axis | A chart kit: one frame (title says the finding, legend, table, open), bars for daily sums, shared crosshair, range select, comparison, drill | Every point leads to its records; every chart has its table; axis in the product's font |
| WEB-13 | **Tiles without a lead.** Dashboard 12 equal tiles, finance 14, stock, customer, supplier, strategy tower the same: a tinted round icon in each corner, half empty, one long note stretching a whole row. This is the look the owner refuses by name. | P1 | about 30, the most seen | `MetricGrid`, `MetricTile` | One lead with its course, a strip of four or five without boxes, the rest as a table of figures with change and small course | One figure is found in a second; no tinted icons on figures |
| WEB-14 | **All five centers look the same.** Only the Virtual Office has a face. | P2 | 340 | pictures of legal, strategy and commerce | A character for each in rhythm, density and lead drawing and not in a coat of colour: see below | Shown without its title, a center is still known |
| WEB-15 | **Work queues are read, not worked.** An insight takes 350px, its three acts are text links; 294 notices in one tint, no order of urgency, nothing by keyboard, nothing for many at once. | P1 | 24 | `/insights`, `/notifications`, `/legal/inbox` | A list and a reading pane; urgent first; act by key, by swipe, for many | Ten matters in the first screen; one act without leaving the list |
| WEB-16 | **Filters differ from page to page**, and native controls break the picture: dates as mm/dd/yyyy in Arabic, two carets on one row. Each filter takes a line for itself on a small screen. | P2 | 93 | `FilterBar.vue`, `UiSelect`, native date inputs | One bar: search, the chosen ones as removable chips, the rest in a sheet; own date and list controls | Same place and order on all registers |
| WEB-17 | **The dark theme is flat.** Ground, panel and raised panel are nearly one value; hairlines vanish; the chosen entry is a muddy violet. | P2 | 428 | tax position, permissions, entity | Three clear steps of ground, light on top edges, a cooler choice colour | Neighbouring grounds differ visibly on a cheap screen |
| WEB-18 | **The top bar serves settings.** Theme (three buttons) and both languages stand there for good; at 375 they make a second row, and head, pills and banners take 40 per cent of the screen. | P2 | 414 | `TopBar.vue` | Search, notices, person; theme and language in the person's menu | One row of 56px at 375 |
| WEB-19 | **Two banners before every figure**, and "older than expected, 3 minutes ago" contradicts itself. Invented data is said twice. | P2 | 396 | `FreshnessBanners.vue` | One state line in the head, a banner only when a figure must not be trusted | No full-width banner on a healthy day |
| WEB-20 | **Pages without end.** Explorer 9,179px at 375 with 130 chips before a result; marketing 8,530; legal tower 8,067; finance 7,289. Tables become label and value, seven lines for a row. | P1 | about 60 | measured | Sections by tabs or folding; a row on a small screen is two lines and opens | Six screens at most at 375, except for papers |
| WEB-21 | **Fonts come from a stranger's server.** Until they arrive, and where they are blocked, the product has another face; charts drawn on canvas never wait for them. | P2 | 428 | `app.blade.php:10-12`, `outside.blade.php:14-16` | Serve the three families ourselves, load before the first chart | No request leaves for a font |
| WEB-22 | **An empty page looks broken.** A grey ring in the middle, or a dashed box; the reports center opens half empty; the entrance is a small card on a large void. | P3 | 275 | `StateBlock`, `NothingYet` 252 files | One part with three depths, a drawing of our own where a page is new, always the next act | Every empty state names the next act |

### The phone

| ID | Fault | Sev | Reach | Mend |
|---|---|---|--:|---|
| WEB-23 | **It is the web made narrow**: 1,343 cards, one below another; no swipe, no haptics, no gesture on a chart. | P1 | 452 | Lists with swipe acts, sheets with stops, touch along a chart, haptics at confirming |
| WEB-24 | **Its face is another one.** No Inter, no Plex Arabic, six colours off by a shade, and a lavender for chosen things that is in no token. | P1 | 452 | Tokens for both out of one file; fonts in the package |
| WEB-25 | **Two banners and long notes** push the figures to the lower half; the same note about unknown expenses stands under tile after tile of finance and budgets. | P1 | about 40 | As WEB-07 and WEB-19 |
| WEB-26 | **Centers open with three or four lists to choose from** (area, view, company, page, filter) before anything is said. | P1 | 330 | One switcher for the area, one line of scope |
| WEB-27 | The line chart has no values on its axis; 16 screens of 452 have a chart. | P2 | 16 | The chart kit, touch first |
| WEB-28 | Names in Latin letters jump to the left edge while their details stay right (customers, orders). | P2 | lists | The name follows the edge of the page |
| WEB-29 | No layout for a tablet: 11 files ask for the width. | P2 | 452 | List and detail side by side from 720 |

### Small errors met on the way (for whoever owns the page)

- A sentence with both plural forms is shown raw on a case of the Enterprise Center: "{1} One order rests on it.|[2,*] 152 orders rest on it." (`backend/lang/en/enterprise_ties.php:50`).
- The same page runs words together: "OpenedIt cannot be told yet".
- An Arabic "and" is drawn on the wrong side of a Latin name in the settings and on the closing page.
- A range of two amounts breaks in the middle, so that the dash looks like a minus (`pages/strategy/guard/ForecastsPage.vue:53`).
- The list of integrations shows technical names. A goal at 403 per cent is a full bar without a mark of the goal.
- "KWD" falls on a line of its own under the figure at 375.

## What is good, and must be kept

- Colour out of tokens: 5 literals in 1,621 files. Contrast is tested (`contrast.test`, `chartPalette.test`).
- Honesty: "not available" with its reason, estimates marked, zero never in the place of the unknown. The new design may make this quieter and never remove it.
- Tabular digits, one currency to a figure, logical properties for both directions, no page wider than its window at 375.
- The sales page (one lead, five beside it, then bars): the best page, and the pattern for T2. The ranking bars.
- The workforce tower with its three questions; the consolidation page; the legal calendar; the way of a record (trail, facts, acts).
- The Virtual Office: its own light, plan, faces and motion. It proves the house can have a face.
- `DataTable`, `ResourceState`, `RefusalNote`: sound inside. They need a new skin and not a new life.
- Reduced motion and tables for screen readers. The waterfall.

## What to unify

Named in full in `COMPONENTS.md`: 9 surfaces into 1 with levels; 12 leads and strips into 2; 8 chips into 1; 7 empty states into 1; 28 dialogs onto 1 act dialog; 23 tables into 3; three kinds of tab bar into 1; 8 kinds of note into 1; a dozen pickers into one scope bar and one filter bar. On the phone 7 kinds of row into 2 and 4 surfaces into 1.

## The fifteen kinds of page

| | Template | Pages | Leads with | Today's fault |
|---|---|--:|---|---|
| T1 | Command view | 6 | what needs you now, then the state | equal boxes |
| T2 | Analysis | 29 | one figure and its course, then what moves it | tiles, thin lines |
| T3 | Register | 146 | the rows; exceptions first | filters, chips |
| T4 | Work queue | 24 | the next matter, with its act | cards too tall |
| T5 | Record | 110 | what it is, where it stands, what to do | empty halves, box under box |
| T6 | Paper (statement, report, brief) | 18 | the text or statement, made to print | web boxes around a paper |
| T7 | Form and steps | 9 | the question, with its effect beside it | long, no summary |
| T8 | Workbench (what if, builder, explorer) | 15 | the result, with the dials beside it | dials bury the result |
| T9 | Settings | 21 | what is on, and whether it is healthy | prose |
| T10 | Comparison | 5 | the difference | plain tables |
| T11 | Conversation | 11 | the answer and its evidence | narrow, plain |
| T12 | Calendar and timeline | 8 | today | good; needs months and spans |
| T13 | Structure (group, organisation, network) | 9 | the drawing | lists where a drawing belongs |
| T14 | Virtual Office | 3 | the place | keep |
| T15 | Gate (sign in, connect) | 14 | one act | small on a void |

T3 and T5 are 256 of 428 pages: they decide what people think of the product. The dashboard and T2 decide what they think at first.

**Character of the centers, inside one identity.** Finance and treasury: ruled statements, dense, waterfall and cash course. Legal: paper and margin, dates and evidence. Strategy: options side by side, ranges, few words. Enterprise: flows between systems and maps of reconciliation. Workforce: people and work in the light of the office.

## The order of the work

1. **Tokens and fonts**, one source for web and phone, with the guard test (WEB-01, 17, 21, 24). No page changes its layout.
2. **Figure and money** cell (WEB-05, 06), icons (WEB-09).
3. **Shell**: rail, center panel, top bar, page head, scope bar, state line (WEB-02, 03, 08, 18, 19).
4. **Surfaces, chips, notes, empty states, tabs, dialog** (WEB-04, 07, 11, 22), then `DataTable` and the filter bar (WEB-16). Now every page is already new to a good half.
5. **Movement** in those parts (WEB-10), then the **chart kit** (WEB-12).
6. **Templates**, each proved on one page before it is spread: T2 (sales, finance), T1 (dashboard), T3, T5, T4, then T8, T13, T6, T10, T12, T9, T11, T7, T15.
7. **Centers** by template: finance and dashboard, enterprise, strategy, legal, workforce. The phone follows two steps behind, from its own shell and rows on.

Two rules of today collide with the order of the owner and need a word before step 5: `docs/DESIGN_SYSTEM.md` forbids figures that count up and charts that move again when a filter changes. My advice: a figure may run from its **old** value to its new one in 240 ms or less, never from zero, and never shows a value to a screen reader or a copied text that is not true.

## Where others are at work now

- `wt/crew` (20 commits before `wt/int`): `components/workforce/studio/ProposalsPart.vue`, `i18n/workforce/studio.*`, `i18n/locale-keys.json`; phone `screens/workforce/studio/proposals_part.dart`, `data/workforce/studio_repository.dart`, `l10n/workforce/studio.dart`. **Leave the pages of the workforce studio for last.** `locale-keys.json` is likely to conflict: make it again and do not merge it by hand.
- `wt/upgrade` (8 commits): no file of the interface.
- The other trees show no difference in the interface to `wt/int`. Seen on 27 December; look again before each step.
