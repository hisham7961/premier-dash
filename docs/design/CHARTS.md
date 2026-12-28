# Drawings and movements

The parts of `backend/resources/js/components/charts/`, what each is for and what it takes. The rules behind them stand in
`SYSTEM.md` ("Drawings", "Movement"). No library: HTML and SVG, coloured by `tokens.css`, so they follow the theme by themselves.

## Which drawing for which question

| The question | The drawing |
|---|---|
| How much in each period; against the plan or the period before | `Columns` |
| Where is it going; two or three things over time; a forecast | `Course` |
| What made up each period | `Stacks` |
| How long does the money last | `Balance`: the columns of the days with the running total stepped over them |
| Of so much, what was left, and what took the rest | `Waterfall`; with shares, changes and parts of a line `Statement` |
| Who hands to whom | `Network`. No page draws a flow: a river of money, or bands as thick as what they carry, is not of this product (`SYSTEM.md`, 28 December). `Flow` stands unused, and a page that wants the way from one total to another takes `Waterfall` or `Statement`. |
| Who or what is largest; parts of one whole | `Bars` (`ranked`, `whole`) |
| Is it on plan | `Bullet` for several, `Gauge` for one with a goal, `Dots` for work one can count |
| Where do they drop out | `Funnel` |
| Many parts of very different size | `Treemap` |
| The shape of one or two things over three to six measures of one scale | `Radar` |
| Between what and what will it lie | `Range` |
| Which days, which hours, who with whom | `HeatCalendar`, `HeatGrid` |
| When does what run | `Timeline` |
| Do two measures go together | `Points` |
| The same course for many | `SmallMultiples` |
| The course in one word of a table | `Spark` |

One figure is a figure and not a drawing. Exact amounts beside each other are a table. No ring, no map, no second scale.

## What all of them take

```vue
<Columns title="December was the best month" period="2026" currency="KWD" :decimals="3" :items="items"
         :records="{ name: 'sales.orders' }" :state="state" :again="reload" />
```

- **Words**: `title` (the finding, else the name), `period`, `notes` (sentences under it), `partly` (what is not known in it),
  `label` (for whoever cannot see it, where there is no title), `level` of the heading. A drawing in a tile that has its own
  heading takes `label` and no `title`.
- **Figures**: `currency` and `decimals` make money; `kind` `number` or `percent` otherwise; `write(value)` where a page writes its own way.
- **States**: `state` `ready`, `loading`, `empty`, `wrong`, with `words` for the last two and `again` to ask once more.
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

<!-- sign 1 or -1 for a step, 0 for a total; the value has no sign. The small half is magnified and says by how much; glass=false leaves that out -->
<Waterfall :steps="[{ key: 'rev', name: 'Revenue', value: '1744916.709', sign: 0 }, { key: 'cogs', name: 'Cost of goods', value: '935303.300', sign: -1 }]" />

<!-- parts open under a line, v-model:opened holds their keys; change in per cent, isBetter says whether that is good -->
<Statement :rows="[{ key: 'rent', name: 'Rent', value: '118250.500', sign: -1, change: '4.1', isBetter: false, parts: [] }]" against="on 2025" share-of="rev" share-name="of revenue" />

<!-- `Flow` draws bands as thick as what they carry and no page may use it; it is kept here, unused, and nothing new takes it -->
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

`ChartFrame` alone holds a drawing the kit does not have; `Plot` in it gives the axis, the names below and the figure over the chosen place.

The charts of before (`TrendChart`, `AnalysisChart`, `ForecastChart`, `WaterfallChart`, `CalendarHeatmap`, `BarList`, `RankingPanel`,
`Sparkline`, `StepGraph`, `CourseChart`, `ScatterPlot`) take what they took and are drawn by these. New pages take these.

## Movement

`lib/motion.js` holds the times and the spring of the tokens. Everything moves by `transform` and `opacity`, ends, and does not begin where the reader asked for less movement.

| What | How |
|---|---|
| A tile grows into its page | `movePages(router)` once, `data-page` on the page's `<main>`, `data-grows` on the tile around the link |
| A mark slides to what is chosen | `<SlidingMark :at="chosen" />` first in the row of the choices |
| A list sorts, filters, loses a row and the next steps up | `<MovingRows tag="ul"><li v-for="one in rows" :key="one.id">` with lasting keys |
| A row opens | `<OpensUnder :id="id" :open="isOpen">` after its button with `aria-expanded` and `aria-controls` |
| A figure runs from the old to the new one | `runs(from, to, (value, isLast) => …)`; nothing runs from nothing |
| A mark goes from where it stood | `goesFrom(el, { at, length }, { at, length }, { axis, way })` |

## The gallery

Every drawing with hard figures, the charts of before and the movements, for ourselves only and never in the product's build.

```bash
node backend/node_modules/vite/bin/vite.js --config design/gallery/vite.config.mjs   # look: http://localhost:5199/#ar-dark&columns,course
node design/gallery/shoot.mjs /tmp/pictures                                          # photograph; prints what is wrong or too wide
node design/gallery/frames.mjs                                                       # how even the frames run
```

Tests: `components/charts/*.test.mjs`, `components/covers.test.mjs`, `lib/motion.test.mjs`, `lib/pageMotion.test.mjs`. A new drawing has to stand in `DRAWINGS` there.
