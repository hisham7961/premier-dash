# References for the redesign: what is worth taking, and what is not

Studied on 27 December 2026 for `OWNER_DIRECTIVE.md` section 2. The libraries that follow from this study are in
`LIBRARIES.md`. Pictures of others are described here and never copied into this repository, which is public. Names of
products seen in the pictures are given only so that the owner knows which picture is meant.

How each source was read is stated beside it, in these words:

- **code read**: the source files named were read;
- **page read**: the public page opened and its text was read, without running its scripts, so motion was not *seen*;
- **not opened**: nothing useful came back. Nothing below is claimed about its content.

Settling times marked *computed* were worked out here from the spring values in the code (time until the value stays
within 0.5% of its end). They are not published by the authors.

---

## 1. What the sources agree on

1. **A neutral page and one accent.** In the better pictures (1, 2 and 6) the ground is quiet and colour belongs to data
   and state. In the weaker ones (5 and 7) the glow competes with the figures.
2. **Solid for what happened, dashed or hatched for the rest.** Pictures 1, 2, 3, 4 and 6 all separate two kinds of data
   by *texture* and not only by colour. This fits our rule that actual, forecast and unavailable must look different.
3. **The control sits on the thing it controls.** Period and grain are chosen in the header of the panel (2, 3, 5, 6).
4. **Movement explains a change of place.** The useful examples (one moving tab mark, a card that grows into its page, a
   new item that pushes the others down) all answer "where did this go?". The rest is ornament.
5. **Short.** Good product motion lies at 150 to 300 ms. The showpieces take 1 to 5 seconds and are made for landing pages.

## 2. Two of our own rules the references break

They are settled in this repository and the references do not outweigh them.

| Our rule | Where | What the references do |
|---|---|---|
| A figure never counts up, because every number in between is a false statement about the business | V3 §45 ("Do not animate misleading intermediate financial values"), `backend/resources/js/lib/motion.js`, `mobile/lib/ui/widgets/motion.dart` | React Bits, Magic UI and Motion Primitives count through the numbers between |
| A chart draws itself once and does not morph when its data change | the same files, `docs/DESIGN_SYSTEM.md` §5 | The bar race, and the defaults of ECharts, morph from one set of values to the next |

The directive of 27 December asks for "Animated KPI Counters" and "Smooth Data Transitions". Both can be given without
breaking the rules:

- **Digit turn.** Each digit that changed slides out while its *final* successor slides in, once. No number in between is
  ever drawn, and the accessible text is the final value from the first frame.
- **Movement of place, not of value.** Rows may change order, a pressed bar may open into its parts, a panel may grow. A
  length that stands for money does not pass through lengths that were never true.

**For the owner to decide:** if a real count-up from nought is wanted, it changes the earlier rule and needs a clear yes.

---

## 3. The seven pictures

### Picture 1: "Dora", an enterprise command centre (desktop, light, dark navy side)

**Take**
- The order of reading: five headline figures, then three panels that explain them, then three lists of what needs a
  person (alerts, activity, system health). Overview, reason, action.
- *This period* solid against *last period* dashed in the same hue: a comparison that survives printing.
- Ranked bars on a pale track with the amount at the end of the row. This is our `BarList`.
- Agents drawn *outside* the frame and joined to the part of the system they serve. A good idea for the agents' centre,
  provided each line stands for a real link in our data.
- Status as a word in a chip ("Healthy", "Warning"), not a dot alone.

**Leave**
- Five equal cards of one weight: nothing says which figure is the answer.
- A ring of four regions, two of them the same blue in the legend. Sorted bars are better.
- Star ratings, tinted icon squares, an arrow after every link.

### Picture 2: "Finlytics", a finance workspace (desktop, light, green and yellow)

**Take**
- **Cash in above the line, cash out below, a mark for net and hatching for the running balance**, one column a day. The
  best single chart of the seven for our cash flow page, once its scale is honest.
- Three figures stacked beside one wide chart: the figures and their cause in one glance.
- Each figure names the page it opens ("Analytics", "P & L"). Drill-down is visible and not hidden behind a press.
- The side list grouped by job, about 18 entries, with a search field and its key shown.
- Report currency and report date stand in words beside the page title.
- A crosshair with one label per series and the time on the axis.
- A flow drawn on a dotted ground with jointed connectors: a model for workflow maps.

**Leave**
- The vertical scale is not even (58000, 48000, −16000), and the three headline figures do not add up. A picture may do
  that; we may not.
- Acid green and yellow as large areas; a gradient around the whole page; a frame around every icon.
- The greeting takes the place of the most important figure.
- Uppercase group titles: Arabic has none. Use weight and space.

### Picture 3: a dark portfolio application (three phones, lime accent)

**Take**
- One accent for *the chosen thing only*: the selected bar, the active tab, the pointed value. The others stay grey.
- The chosen bar carries a **pattern** as well as the colour, a dashed guide to the axis and its value on top.
- The period is chosen beside the figure it changes (1W, 1M, 3M, 1Y).
- A corner button on the panel that always means "open this".
- Three questions, three screens: how am I, what is it made of, what should I do.

**Leave**
- Curved lines between monthly points draw values nobody measured. We keep straight segments.
- Uneven axis steps ($0, $10k, $50k, $80k, $100k), and a withdrawal shown as a green plus.
- Nested arcs for shares: three arcs of different radius cannot be compared.
- Radii of 28 and more everywhere, a floating bar that covers the list, grey text too faint for 4.5:1.

### Picture 4: "Main statistics" (three phones, dark, lime, violet and blue)

**Take**
- **One bar divided in two**, spent against received, with both totals above it at the point where each part starts. The
  most compact comparison of the seven and very good on a phone.
- Solid above the line, hatched below it, in the *same* hue: one thing with two sides.
- A large title over two lines, then the figure. The page says its subject before its data.
- Rows of transactions with the amount aligned at the end.

**Leave**
- Columns of dots: they look exact and cannot be read.
- A ring with "28%" in its middle and no word for what the 28% is.
- Blocks with corners so round that the height of the bar is unclear.
- Four strong hues at once with no meaning attached.

### Picture 5: a dark financial assistant (three phones, navy and cyan)

**Take**
- **Spent against limit** as one row: name, amount, limit, bar, words ("90% utilised", "near limit"). For our budgets,
  risk limits and targets.
- A suggestion of the assistant in one closable strip *between* the figures, with the amount in bold. It is a proposal
  and does not look like a measured figure.
- A segmented control for week, month and year, and a second one for the account.

**Leave**
- Light around the borders, light under the text, gradients in every corner. Section 9 of the directive forbids it.
- "Execute optimisation" as one large button. With us an action of an agent passes through approval.
- Tracked capitals; a curve over five points; a fall in *expenses* shown in red. The sign and the judgement are two things.

### Picture 6: "PerformX Finance" (desktop, light, navy side)

The closest to our work in density and in tone.

**Take**
- Twelve panels on one page, readable because the type is small, the borders are thin and the ground is quiet. Density is
  not the enemy; decoration is.
- **"Data as of 26 May 2025, 10:45" with "Refresh" fixed at the foot of the side list.** Freshness always has a place.
- The compared period written out under every figure ("vs Apr 1 – Apr 26, 2025").
- Points for a margin (+2.0pp) and per cent for an amount.
- Actual solid, budget dashed; a table beside the chart that states the same thing exactly.
- Alerts written as sentences with a time and a form of mark for each level.

**Leave**
- Six equal cards with six coloured circles.
- Profit and margin on two axes in one chart. Two small charts, one under the other, sharing the months, say it honestly.
- Three stacked series and a line in the cash flow panel: too much for its size.
- Two rings of four and five parts.

### Picture 7: "Agent Command Center" (desktop, dark)

**Take**
- **"Attention required" with its number, directly under the headline figures**, with one button to the matter itself.
- One card per agent with a *business* outcome against a target, a mark on the bar where the target stands, and the state
  in a word ("On track", "At risk", "Behind").
- The company is switched at the top and stays in sight on every page.
- The side list follows the life of the thing: define, design, deploy, monitor.
- "4 of 8 agents on track": a summary before the cards.

**Leave**
- A coloured glow around each card. The state is already in the chip.
- A gauge *and* a bar *and* a chip that say one thing three times. The gauge also cannot show 143%.
- Floating buttons that cover the last row; flags for languages; tracked capitals.

---

## 4. The links

### 4.1 Components and motion

**React Bits** (`reactbits.dev`, repository `DavidHDev/react-bits`): *page read, code read.* The GitHub web page was
refused by the network of this session (403); the files were read from the public raw host.

- `CountUp`: 2 s, ease-out `cubic-bezier(.33,1,.68,1)`, waits until it is in view, respects reduced motion.
- `Counter`: a duration and a bounce instead of stiffness (0.7 s, bounce 0.2). **The idea to take**: designers can discuss
  "0.3 s, no bounce", which nobody can do with "stiffness 439".
- `AnimatedList`: moves with a spring written as a CSS `linear()` curve (620 ms), fades in 300 ms with
  `cubic-bezier(.22,1,.36,1)`. It shows that springs need no library in the browser.
- `Stepper`: the panel moves for 560 ms, the old one leaves in 140 to 200 ms; under reduced motion a plain fade of 200 ms.
  **Leaving is much faster than arriving**: taken as a rule.
- `Dock`: mass 0.1, stiffness 150, damping 12 (settles in about 385 ms, *computed*).
- `FadeContent` needs GSAP; `SpotlightCard` follows the pointer with a light. Neither suits us.
- **Licence:** MIT with a Commons Clause condition. Use inside a product is allowed, also commercially. It is *not* allowed
  to "sell, sublicense, or redistribute the components themselves", and the text names "a ported version". Our repository
  is public, so a Vue port kept in it would come very close to redistributing one. **We copy and port nothing from it.**
  Ideas and timings are not code, and we write our own.

**Magic UI** (`magicui.design`): *page read, code read.* MIT.

- `number-ticker` (one of the owner's examples): spring with stiffness 100 and damping 60, from 0. That is heavily
  overdamped, and it reaches the end after about **3.1 s** (*computed*). For three seconds the reader sees a wrong amount.
  It writes numbers as `en-US`, and has no check for reduced motion. Take only `tabular-nums` and "start when seen".
- `animated-list` (one of the owner's examples): an entry grows from scale 0 with stiffness 350 and damping 40 (about
  460 ms, no overshoot, *computed*); the others make room; a new one every 1000 ms. **Take** the making of room and the
  spring. **Leave** the scale from 0 (use 0.96 with a fade) and the clock: an entry appears when an event really happened.
- `animated-beam`: a light runs along a path between two things for 5 s, `cubic-bezier(.16,1,.3,1)`, and stands still under
  reduced motion. Good for the network of agents, **only while a real task passes between the two**.
- `animated-circular-progress-bar`: 1 s. Too slow; we use 320 ms.
- `blur-fade`: 0.4 s, moves 6 px, blurs 6 px. The 6 px are a good measure. The blur is costly to paint, and Arabic text
  under blur looks like a fault.

**Motion Primitives** (`motion-primitives.com`): *page read, code read.* The README says MIT, but the file it points to does
not exist (404), and the project calls itself beta. We copy nothing; we take ideas.

- `sliding-number`: a column of ten digits per place, stiffness 280, damping 18, mass 0.3 (about 235 ms, *computed*). The
  model for our digit turn, with one difference: ours goes straight from the old digit to the new one.
- `animated-background`: one mark shared by all tabs. Our segmented control and tab bar.
- `morphing-dialog`: card, title and picture each keep their identity while the card becomes a dialog. Our "figure opens
  into its page", built with View Transitions.
- `morphing-popover`: 0.4 s, bounce 0.1. `transition-panel`, `disclosure`: content changes by direction.
- `animated-group` offers springs with damping 8 to 20 that swing. Not for money.
- `text-shimmer`: a 2 s loop. Only as "an answer is being written", never on a figure.

**Motion** (`motion.dev/examples`): *page read, code partly read.*

- `react-shared-layout-animation`: **code read.** One underline with a shared identity moves between tabs; content leaves
  10 px up and enters from 10 px down in 0.2 s, one after the other.
- `react-smooth-tabs`: only the introduction is public. **The code belongs to Motion+, which is paid, and was not read.**
  The introduction says what matters: one indicator, and content that enters from the side of the chosen tab. In Arabic
  that side is reversed, which must be tested.
- From the package itself (MIT): the default spring for movement is stiffness 500 and damping 25, which overshoots by about
  12% (*computed*). Beautiful for a toy, wrong for a bar. Springs may be described by duration and bounce, as in SwiftUI
  and in Flutter: one language for web, iPhone and Android.

**shadcn/ui** (`ui.shadcn.com`): *page read, code read.* MIT, React and Tailwind.

- Side sheet: opens in 500 ms, closes in 300 ms. Dialog: 200 ms, from 95% and transparent. Tooltip: no waiting time, 8 px.
- Side list: 16 rem open, 3 rem as icons, 18 rem on a phone, 200 ms. Good measures.
- Chart tooltip: the key of a series can be a dot, a line or a **dashed** line. We take the dashed key for forecasts.
- **Leave** its look, which is the best known "generated" look of today. Take its discipline: tokens, and every state drawn.

**Lucide** (`lucide.dev`): *page read, licence read.* 2,212 icons at version 1.96.0, on a grid of 24 like ours. ISC, and MIT for the
marks that come from Feather. **Recommended**; see `LIBRARIES.md`.

**Rive marketplace** (`rive.app/marketplace`): *page read in part.* The list needs scripts and an editor. The documentation
says that all files of the marketplace are under **CC BY**: commercial use is allowed *with attribution*.

- `Animated Icon Set - 1 Color` (by drawsgood, October 2021): *page read; the file was not downloaded.* CC BY. Each icon has a resting
  and an active state driven by a state machine. **Take that idea**: an icon has two states and moves between them only when
  something happened.

**LottieFiles** (`lottiefiles.com`): *page and licence read.* The free public files are under the "Lottie Simple License": commercial use
allowed, attribution welcome but not required, and changed files keep the same licence. The *premium* files are sold and
are another matter. Leave the content: stock figures and confetti are exactly the general look the directive refuses.

### 4.2 Charts

**Apache ECharts examples**: *page read, code of ten examples read.* Apache-2.0. It is already ours.

| Example | What the code does | For us |
|---|---|---|
| `bar-race` and the handbook page | `realtimeSort`, rows change place in 300 ms, values run for 3000 ms with a linear curve, `label.valueAnimation` | Take the 300 ms change of **order**. Leave the 3 s running values |
| `bar-drilldown` | `universalTransition` with `divideShape: 'clone'`, `groupId`, 500 ms | A pressed bar opens into its parts. At 320 ms, with labels hidden until it stands still |
| `treemap-drill-down` | `leafDepth: 2`, a path above | Spending by category and account |
| `treemap-sunburst-transition` | the same `id`, 1000 ms | Leave it: a change of form without a change of question |
| `confidence-band` | two stacked lines without stroke, the upper one filled | We already draw this in `ForecastChart.vue` |
| `bar-waterfall` | an invisible bar under the visible one | We already have this in `WaterfallChart.vue`, with connectors |
| `sankey-simple` | `emphasis.focus: 'adjacency'` | From source of money to use. Pointing at one path quietens the rest |
| `graph-force` | nodes find their place by themselves | Leave the free layout, which looks different at every visit. Use fixed places |
| `calendar-heatmap` | steps (`piecewise`), cells of 13 px | Steps read better than a gradient. Our own `CalendarHeatmap.vue` is enough |
| `gauge-progress` | value counts, band of 18 px | A straight bar with a target mark is better in nearly every case |

ECharts has no notion of right-to-left (nothing in its source mentions it). That suits our rule that axes do not mirror,
but titles, legends and tooltips must be placed by us, and figures isolated with the characters of `figureText.js`.

**Recharts** (`recharts.github.io`): *page read, licence read, one file skimmed.* MIT, React only. Nothing ECharts lacks. It keeps `isAnimationActive: 'auto'`:
motion that follows the wish of the reader by default.

**D3** (`d3js.org`): *page read, code of easing and transition read.* ISC. Its default of 250 ms with a cubic in-and-out is a
sound measure. We do not add it: ECharts already contains the layouts we need.

**Nivo** (`nivo.rocks`): *page read, code of motion, calendar and Sankey defaults read.* MIT, React only.
**Take its Sankey measures**: node 12 wide and 12 apart, links at 25% and 60% when pointed at, everything else at 15%. For
days: an empty day has its own colour and is not a zero.

**Tremor** (`tremor.so`): *page read, licence read.* Apache-2.0, React and Tailwind, on top of Recharts. The page says the
project is joining Vercel; the npm package is from January 2025. **Take the measure of its blocks**: a figure, its change
and a small chart as one unit; a row of small states over time for the health of connections.

### 4.3 Visual references

| Link | Result |
|---|---|
| Dribbble 27621400, 23629629, 27072221, 26816540, 26992407, 15133217 and the search page | **Not opened.** All seven answered with status 202 and an empty body, which looks like a check against automatic visitors. It was not gone around |
| Mobbin | Only the public front page. **The library needs an account**, and none was made |
| YouTube `eQz4QqMs0NI` | **The video was not watched.** Its page offered a sign-in here. Title and chapters: "Build a Fully Animated App UI with Rive Icons", with onboarding, tab bar, side bar and dark mode, in Angular and Ionic. Only its subject is of use: a tab bar whose icon answers the press |

If one of these matters to the owner, a screenshot or recording in the conversation is enough. Some of the seven
pictures may come from these very links; that could not be checked.

---

## 5. The list to build from

| Idea | From | Where with us |
|---|---|---|
| Cash in above, cash out below, net marked, balance on its own line | Picture 2 | Cash flow, treasury |
| Solid, dashed, hatched, empty for actual, compared, forecast, unavailable | Pictures 1 to 4 and 6 | Every chart |
| One bar divided with totals above | Picture 4 | Phone: in and out, paid and due |
| Spent against limit in one row with words | Picture 5 | Budgets, risk, targets |
| Freshness and refresh in a fixed place | Picture 6 | Frame of the web, header of the phone |
| "Needs attention" with a number under the headline | Picture 7 | Home, executive, control tower, agents |
| Target mark on the bar instead of a gauge | Picture 7 | Agents, employees, targets |
| Agents joined by lines to what they serve | Picture 1, animated-beam | Agent network, real links only |
| Digit turn without false numbers | sliding-number | Every headline figure |
| One mark that moves between tabs | animated-background, Motion | Segmented control, side list, tab bar |
| A card that opens into its page | morphing-dialog | Figure to detail, web and phone |
| Rows that make room for a real new event | animated-list | Alerts, activity, tasks |
| Leaving faster than arriving | Stepper, shadcn sheet | Every panel |
| A spring said as duration and bounce | Counter, Motion | Motion tokens for web and phone |

What gives each centre its own character is the **form of its main chart and its density**, not a colour: cash is a line with
two sides, quality is a matrix, legal is a calendar, agents are a network, inventory is a ranking.
