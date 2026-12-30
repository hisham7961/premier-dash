# Drawings and movements

Every drawing of the product, the question it answers and what it takes. They are one family in three folders of
`backend/resources/js/components/`:

- **`charts/`** has a frame: a name, an axis, a key, a table by a button, and the states loading, empty and wrong. It stands on a page.
- **`marks/`** has none: it stands inside a piece or a block of colour that has its own words, and takes the ink of what it stands on.
- **`current/`** is the water: what came in, what left on the way and what is left, and bodies in it.

No library: HTML and SVG, coloured by the tokens, so they follow the theme and the block they stand in by themselves.

## Which drawing for which question

One question, one drawing. Where two stand in a row the first is for a page and the second for a piece.

| The question | The drawing |
|---|---|
| How much in each period; against the plan, the period before, or a second measure | `Columns` / `Posts` |
| How did the sum come together | `Climb`: every step stands on the ones before it |
| Where is it going; two or three things over time; a forecast with its range | `Course` / `marks/Course` |
| What made up each period | `Stacks`; `Streams` where the shape over time is the matter and every part is known and not under nought |
| How long does the money last | `Balance`: the water line of the cash, with what came in above and what went out below |
| Of what was sold, where did it go and what was left | `River` where the shares matter, `Falls` where the order of the costs does, `Statement` where every amount is read, `Waterfall` for the steps alone |
| Who hands what to whom, both ends known | `Flow` where the amounts matter, `Network` where the ways do |
| Every matter from its question to how it stands | `Weave` |
| What presses round one figure | `Orbit` |
| What is ours above the line and owed below it | `Blocks` |
| Who or what is largest | `Bars` (`ranked`), `Bubbles` for the feeling of many |
| What each brought and how much of it was left | `Twin` |
| Who went up and who fell over some periods | `Ranks` |
| Parts of one whole | `Ring` or `Split`; `Hundred` with `parts` for "of every hundred"; `Hills` for four parts of very unlike size; `Treemap` for many |
| How many, one by one | `DotField` over periods, `Dots` for work, `Hundred` for a share, `Seal` for how many of a few named things are held, begun or not there (a field of a ring for each, or a row of them in a line of a list) |
| Is it on plan | `Bullet` for several, `Gauge` / `Dial` for one with a goal cut across, `Units` for one far beyond it, `Laps` where a ring has gone round more than once, `Reaches` for a few shares of a hundred, `TaskArc` where the goal is a set of tasks and each is right, wrong or not judged |
| Who stands near us | `NearField`, with a band of its own for whoever is not worked out |
| What it was at each visit, and since when nobody looked | `ValueCourse`, hatched from the last visit to today |
| How one thing stands, before its name | `StandMark` for what is followed, `VisitMark` for the last visit to a place |
| Whether an office is open | `DoorMark`: open with the light on, shut, barred while it rests, a plan where none was opened; two leaves for a group. The state stands in words beside it |
| How far each of these is in each of those | `Capsules` |
| How strong is each part of one score, and how heavy | `Rose` |
| How old is what is owed | `Ages` |
| Now and before, small | `Pair`, `Tiny`, `Spark` |
| Where do they drop out | `Funnel` |
| The shape of one or two things over three to six measures of one scale | `Radar` |
| Between what and what will it lie | `Range` |
| Which days, which hours, who with whom | `HeatCalendar`, `HeatGrid`; with `dots` where the when matters more than the amount |
| When does what run; where does it stand on its way | `Timeline`; `Stations` |
| Do two measures go together; who are the many customers | `Points`; `Shoal`, by days, balance and worth |
| The same course for many | `SmallMultiples` |

One figure is a figure and not a drawing. Exact amounts beside each other are a table. No map, no second scale, and no ring whose
parts have no figures beside it.

## Colour

A hue is a matter, and the same on every page. What a page hands over is the name of the hue; no drawing and no page writes a colour.

| Hue | What it is |
|---|---|
| `lime` | now, chosen, what is left at the end of a river. One lime block in a window: where one stands beside a river, `goal.hue` is `violet` |
| `violet` | sold, earned, profit |
| `azure` | money in hand, collected |
| `coral` | owed, late, spent, at risk, less than nothing |
| `amber` | goods, their cost, what is to be watched |
| `teal`, `aqua` | in order, what runs |
| `orchid` | people |
| `sky` | the world outside |
| `graphite`, `petrol` | the measure and the rest |

- Where the parts are categories and no matter of their own, they take the hues in the order of `ORDER` (`lib/designTokens.js`): violet, teal,
  azure, coral, orchid, amber, sky. Any two that follow each other stay apart for whoever sees no red or no green. After seven comes "others".
- A thing keeps its hue when the filter changes; its place in the ranking does not give it another.
- **Solid happened. Hatched did not**: plan, forecast, estimate, a period that is not over, a part nobody knows. The waves are for the one that is now.
- A better or a worse has its ▲ or ▼ and its sign. Colour never says it alone: every part has its name and figure beside it, or is told by pointing.
- In a block of colour a drawing is drawn in the one ink of the block, stronger and weaker, and the lime stays for what is left.
- A hue is called by the name in this table and by no former one (`gold`, `ember`, `sand`, `mute`): only these take the light of a black piece in the light theme.
- A text is never in the hue of its mark. On a mark it takes `--{hue}-on`.

## What the framed ones take

```vue
<Columns title="December was the best month" period="2026" currency="KWD" :decimals="3" :items="items"
         :records="{ name: 'sales.orders' }" :state="state" :again="reload" />
```

- **Words**: `title` (what is drawn; a finding is a sentence of the page or of `notes`), `period`, `notes` (sentences under it), `partly` (what is not known in it),
  `label` (for whoever cannot see it, where there is no title), `level` of the heading. A drawing in a tile that has its own
  heading takes `label` and no `title`.
- **Figures**: `currency` and `decimals` make money; `kind` `number` or `percent` otherwise; `write(value)` where a page writes its own way.
- **States**: `state` `ready`, `loading`, `empty`, `wrong`, with `words` for the last two and `again` to ask once more.
  An empty one tall enough says its sentence over an outline of its own shape; a small one says it alone.
- **Said once**: `:says-end="false"` on `Course` and `ForecastChart` where the page already leads with the figure at the end.
- **Ways on**: `records` for all of it; `to` on an item for its own. An address the reader may not open is not drawn as a link.
- **Table**: always there for a screen reader and by a button for everybody. `table: { head, rows: [{ key, cells }] }` where the page has a better one.
- **Chosen**: `v-model:at` holds the period or thing that is chosen. Pointer, finger and arrow keys move it, Home and End go to the
  ends, Enter opens its records. Without it the last period with a figure is chosen. `bare` leaves out frame and table for a page that has both.

Values are what the server sent: decimal strings or `null`. **`null` is a gap, hatched or left out and said in words; never write `?? 0`.**
Time runs from left to right in both languages, everything else with the reading direction.

## The drawings

```vue
<!-- kind: forecast, plan, estimate (hatched) or part (still running). isTime=false for things. v-model:compare shows `before`. -->
<Columns :items="[{ key: '2026-11', name: 'November 2026', short: 'Nov', value: '231940.250', plan: '240000', before: '210500', kind: 'part', to }]" />

<!-- shape step or straight; area for one line only; fromNought=false says so under it; band, goals, marks, flags, partFrom -->
<Course :steps="[{ key, name, short }]" :lines="[{ key: 'net', name: 'Net profit', values: ['19200', null, '21600'], before: [], unsure: [2] }]"
        :ahead="[{ key, name, short, low: '18000', middle: '22000', high: '26000' }]" area />

<!-- add: the parts make a whole. sum(index) and tell(part, index) where the page says more than the size. isRest for "others" -->
<Stacks :steps="steps" :parts="[{ key: 'skin', name: 'Skin care', values, unsure: [] }]" add />

<Balance :days="[{ key, name, short, balance: '2980000', in: '41000', out: '38500', to }]" :ahead="[{ key, name, short, low, middle, high }]" />

<!-- sign 1 or -1 for a step, 0 for a total; the value has no sign. The small half is magnified and says by how much; glass=false leaves that out.
     A step down is coral, as what went out is everywhere; the cost of goods takes colour: 'amber', a step that is no money out its own hue -->
<Waterfall :steps="[{ key: 'rev', name: 'Revenue', value: '1744916.709', sign: 0 }, { key: 'cogs', name: 'Cost of goods', value: '935303.300', sign: -1 }]" />

<!-- parts open under a line, v-model:opened holds their keys; change in per cent, isBetter says whether that is good -->
<Statement :rows="[{ key: 'rent', name: 'Rent', value: '118250.500', sign: -1, change: '4.1', isBetter: false, parts: [] }]" against="on 2025" share-of="rev" share-name="of revenue" />

<!-- only where the server sent both ends of every link; tone in, out, end or the name of a hue; a link without a figure is named under it -->
<Flow :nodes="[{ key: 'shop', name: 'Online store' }]" :links="[{ from: 'shop', to: 'revenue', value: '812000', tone: 'in' }]" hue="teal" />
<Network :nodes="[{ key: 'sara', name: 'Sara', note: 'Purchasing', to }]" :links="[{ from: 'sara', to: 'omar', count: 12 }]" />

<!-- shares only where these are all; whole for parts of a whole; first=8 puts the others behind a button; slots mark, name, figure, note -->
<Bars :items="[{ key, name: 'Sidra', note: 'CR-1041', value: '288110.500', before: '301000', to }]" ranked shares />

<!-- each row in per cent of its own plan; amounts puts them on one scale of amounts -->
<Bullet :items="[{ key, name: 'Nakheel', value: '82000', plan: '90000', expected: '96000' }]" />
<Gauge name="Quality" value="91.4" goal="95" low="80" high="100" kind="percent" />   <!-- is-limit: more than the goal is worse -->
<Dots name="Tasks" :done="14" :all="21" :late="3" late-name="late" />                 <!-- beyond 60 a dot stands for several, and says so -->

<Funnel :steps="[{ key, name: 'Visits', value: 41200 }]" />
<Treemap :items="[{ key, name, value, isRest, to }]" />
<Radar :measures="[{ key, name: 'Speed' }]" :lines="[{ key, name: 'Sidra', values: ['80', '92', null] }]" :low="0" :high="100" kind="percent" />
<Range :rows="[{ key, name: 'As now', low: '210000', middle: '248000', high: '290000', actual: '262000', isChosen: true }]" :goals="[{ value: '200000', name: 'Least' }]" />

<!-- a day left out is a day nobody has a figure for -->
<HeatCalendar :days="[{ date: '2026-12-01', value: '5306.289', to }]" />
<HeatGrid :rows="[{ key, name }]" :columns="[{ key, name }]" :values="[['50', null]]" :to="(row, column) => address" is-time />

<Timeline :items="[{ key, name: 'Open the shop', start: '2026-09-01', end: '2027-02-15', done: 0.45, state: 'late', to }]" today="2026-12-22" />
<Points :items="[{ key, name, across: '84', up: '27.5', group: 'ours', to }]" :across="{ name: 'Orders' }" :up="{ name: 'Margin', kind: 'percent', line: 20, lineName: 'Goal' }" :groups="[{ key: 'ours', name: 'Ours' }]" />
<SmallMultiples :steps="steps" :items="[{ key, name, values, to }]" />                <!-- one scale for all of them -->
<Spark :values="['4', null, '6']" label="Orders over twelve weeks" />
```

### Without a frame

A mark takes `label` (what it shows, for whoever cannot see it), `currency` and `decimals` for money, and `to` on an item for its records.
Pointer, finger and arrow keys move over it, Enter opens. `v-model:near` ties a `Ring`, `Split`, `Hundred` or `Ranks` to the `Legend` beside it.

```vue
<Posts :items="[{ key, name, short, value, to }]" :line="{ name, values }" hue="violet" :height="250" />   <!-- :axis="false" in a small block -->
<Climb :items="[{ key, name, short, value, isOpen }]" total="2451032.750" :before="runningSumsOfLastYear" />
<Blocks :items="[{ key, name, value, hue, down }]" />                              <!-- down: owed, under the line. Up to 6 -->
<Twin :items="[{ key, name, first, second, share }]" :names="['Sold', 'Profit']" hue="violet" inner="azure" />   <!-- up to 7 stand, more lie -->
<Ranks :items="[{ key, name, places: [2, 1, null, 3], say }]" :periods="[{ key, name, short }]" />             <!-- up to 8 -->
<Capsules :rows="[{ key, name }]" :columns="[{ key, name, hue }]" :cells="{ [row]: { [column]: { share: 92, say: '92%' } } }" />  <!-- up to 6 columns, 4 on a phone -->
<Stations :items="[{ key, name, when, state: 'done', stateName, note, to }]" hue="teal" />    <!-- done, now, late, ahead, unknown. Runs down where narrow -->
<Orbit :groups="[{ key, name, items: [{ key, name, state, count, say, to }] }]" :states="[{ key, name, hue }]"><Dial … /></Orbit>  <!-- 2 to 5 groups of about 8 -->
<Ring :parts="[{ key, name, value, hue, open }]"><b>5</b></Ring> <Split :parts="parts" /> <Hills :items="parts" /> <Legend :items="parts" />   <!-- open: hatched -->
<Hundred :parts="parts" /> <Hundred value="88.3" open />                            <!-- the dot that is over goes to the largest rest -->
<DotField :items="[{ key, name, short, value }]" />                                 <!-- counts to about 60; above it a dot stands for several -->
<Bubbles :items="[{ key, name, value, kind: 'best' }]" />                           <!-- best, open, rest. 100 bodies; a name stands whole or is told by pointing -->
<Ages :items="[{ key, name, value }]" /> <Course :points="[{ key, name, value }]" /> <Dial :value="72" :goal="80" /> <Units percent="403.2" />
<Reaches :items="[{ key, name, value }]" /> <Pair now="12.2" before="11.2" /> <Tiny :values="['4', null, '6']" />
```

### The water

```vue
<River label="Where the money went" :sources="[{ key, name, value, hue, say }]" :branches="[{ key, name, value, hue, say, isUnsure }]"
       :gates="[{ key, name, say }]" :goal="{ key, name, value, say, share, nameIn, hue }" total="1744916.709" />
<Falls label="Where the revenue went" :sources="sources" :drops="branches" :marks="[{ after: 'goods', name, say }]" :goal="goal" total="1744916.709" />
<Weave label="What presses" :groups="[{ key, name, hue, rows: [{ key, name, held, state, says, to }] }]" :states="[{ key, name, hue, isUnsure }]" />
<Shoal label="The customers" :bodies="[{ key, name, along, up, worth, hue, to }]" :say="short" :say-along="days" />
<Rose label="The score" :parts="[{ key, name, weight, value }]">63.7</Rose>          <!-- the width of a petal is its weight, its length its value -->
<Laps label="Of the goal" :share="4.23">423%</Laps>
<Streams label="Made of" :steps="[{ key, name, short }]" :parts="[{ key, name, hue, values, isRest }]" :open="1" currency="KWD" :totals="asSent" />   <!-- open: periods at the end that still run -->
```

- `say` and `share` are what the server said, written by the page. The water computes no figure but its own thickness.
- **The server says the sums, not which money went where.** So the lines run along the edges and are gone in the trunk, and no source has a line to a cost.
- What has no figure is a dashed way without a thickness, with its name and the word for it. What is an estimate has its thickness and is hatched, with
  `isUnsure` and the word in `note`; `goal.of` says what the share is a share of, wherever the share is written.
- In a pile of `Streams` a period with a part nobody knows leaves its place hatched: a height with a hole in it would say a sum that is not so.
- A `Weave` narrower than 560 is a list for each state, the first one open. The threads and the ends have the hue of the state, the questions none.
- A river needs 520 pixels for its block with the share in it; narrower it stands slim and the share stands at the name. Falls set their names in two
  rows, and in a list on a phone. Up to six sources and eight costs.
- `Shoal` names the largest: in the body, beside it, or further off and tied to it by a line; never on another body or on the surface.
- River, Falls and Rose are one stop of the tab key each. The arrows go from part to part (`current/parts.js`), Escape lets go.

### What holds in all of them

- **Nought has no length.** Its place, its name and its 0 stand. What nobody knows is hatched and says so, so the two are never taken for each other.
- Every named thing says its name. Where the names of columns have no room beneath them, the one that is read has its name beside its figure; a
  name at the edge grows inwards and never leaves the drawing.
- **Solid happened, hatched did not or is not sure**: a plan, a forecast, a period that still runs, an estimate, an unknown.
- **A word lies on a ground it can be read on**, 4.5 to 1. White words on a mark take `groundOf(hue)` of `charts/looks.js` for that mark, words at the foot
  of a column `footOf(hue)`; on hatching and across several bands a word has a plate of the tile behind it.
- The build writes `:dir(rtl)` as the language of the page, and a field over time runs from the left in both languages: a rule that mirrors names such a
  field out, `:where(.plot:not([dir='ltr']))`.
- **The bubble belongs to one mark.** Where it stands higher than its neighbours a stem goes down to the mark it speaks of. The tag at the end of a `Course` as well.
- Nothing is dimmed before somebody points.
- `Posts` takes `ends` where a long row of days names its first, its last and some between them.

- **An axis is written round**: 100K and not 100.0K (`asStep` of `charts/scale.js`). The figure over a mark keeps its place after the point.
- What steps back while something is pointed at is the mark. Its name and its count go to the third ink and stay readable.

### At the edges

Every drawing stands in the gallery with nothing but noughts, one value, all alike, a giant beside dwarfs, less than nothing, missing months, sixty
places, names of forty letters in both languages, and money of three places. A name is never cut: it turns, or it stands where it has room, or it
is told by pointing and read out. A figure that would touch its neighbour gives way to the one that is larger or chosen.

- Nothing but noughts is a low field with one 0: there is no height to compare.
- One period alone in a line has a stem to nought and its own tag. A forecast has the tag of its end in outline.
- Parts beside each other that would be thinner than 6 px are strokes at their height, one over the other in the place of their period.
- A part nobody knows is hatched beside its neighbours, and lies as a hatched cap on a pile.
- In a hand the names of a `HeatGrid` stand over their rows, and long names of columns turn.
- `ProgressBar` with `null` is hatched along all of its way and reads out no figure.

`ChartFrame` alone holds a drawing the kit does not have; `Plot` in it gives the axis, the names below and the figure over the chosen place.

The charts of before (`TrendChart`, `AnalysisChart`, `ForecastChart`, `WaterfallChart`, `CalendarHeatmap`, `BarList`, `RankingPanel`,
`Sparkline`, `StepGraph`, `CourseChart`, `ScatterPlot`) take what they took and are drawn by these. New pages take these.

## Movement

`lib/motion.js` holds the times and the spring of the tokens. Everything moves by `transform` and `opacity`, a few marks by their own path, all of it ends, and does not begin where the reader asked for less movement.

| What | How |
|---|---|
| A tile grows into its page | `movePages(router)` once, `data-page` on the page's `<main>`, `data-grows` on the tile around the link |
| A mark slides to what is chosen | `<SlidingMark :at="chosen" />` first in the row of the choices |
| A list sorts, filters, loses a row and the next steps up | `<MovingRows tag="ul"><li v-for="one in rows" :key="one.id">` with lasting keys |
| A row opens | `<OpensUnder :id="id" :open="isOpen">` after its button with `aria-expanded` and `aria-controls` |
| A figure runs from the old to the new one | `runs(from, to, (value, isLast) => …)`; nothing runs from nothing |
| A mark goes from where it stood | `goesFrom(el, { at, length }, { at, length }, { axis, way })`; the shapes of the marks and the water go over by themselves as long as the keys last |
| The water fills | once, when it comes; a glint runs over it once and stops |

## The gallery

Every drawing with hard figures, the charts of before and the movements, for ourselves only and never in the product's build.

```bash
node backend/node_modules/vite/bin/vite.js --config design/gallery/vite.config.mjs   # look: http://localhost:5199/#ar-dark&columns,course
node design/gallery/shoot.mjs /tmp/pictures                                          # photograph; prints what is wrong or too wide
node design/gallery/frames.mjs                                                       # how even the frames run
```

Tests: `components/charts/*.test.mjs` (`flows.test.mjs` holds the rules of the water), `components/marks/marks.test.mjs`, `components/covers.test.mjs`, `lib/motion.test.mjs`, `lib/pageMotion.test.mjs`. A new drawing has to stand in `DRAWINGS` or `MARKS` there, and in the gallery.
