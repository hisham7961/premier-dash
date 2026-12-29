# Registers, records and statements

Which part stands for which list, and with what. The language is that of `SYSTEM.md`; the parts are listed in `COMPONENTS.md`. Every
part says in its first lines what it is for and how it is called.

## What holds for all of them

- **Nothing is worked out in the browser.** A drawing takes the figures the server sent for the list, for its views or for its totals. A
  bar in a cell is measured against the largest row in front of the reader (`lib/share.js`, `inView`), in one currency only, and never
  written as a percentage.
- **A drawing in a head is a way to the rows.** What is drawn is also a view or a filter of the list: pressing it writes the same address
  as the tab or the filter does. Pressed again it lets go.
- **One block of lime a window**: what wants somebody. What is owed and late is coral. The leading piece has the colour of its matter, or
  is black in both themes.
- **Solid happened; hatched did not, not yet, not wholly, or nobody knows.** An unknown figure has no bar and says why.
- **Each figure has its name beside it**, and a drawing whose names would not fit gives them at its foot.
- **A sentence of ours is read whole** at every width: a note wraps, and a search says what it looks in with words that fit in it.
- On a phone the figures of the head stand in one line and its drawing with the notes behind one press, the filters behind another, a list
  is cards with the two figures that decide, and nothing runs wider than the window. The rows begin in the first window.

## A register: `components/layout/Register.vue`

```vue
<Register :label :noun :held :notes :exception="{ key, label, held, lens, hue }" :lenses="[{ key, label, held }]" :on
          opening="corner" hue="ink" second-hue="azure" :coming :drawn="what the drawing is of" @lens>
  <template #drawing>  Horizon, Lanes, Beads, Slabs or Bubbles </template>
  <template #second>   HeadFigure: what the list comes to </template>
  <template #acts />   <!-- what makes a new row -->
  <template #views />  <!-- SegmentedTabs: other ways of telling the same list, before the lenses -->
  <template #bar>      FilterBar, SortField </template>
  the rows
  <template #foot>     TablePager </template>
</Register>
```

- `opening` is how the head is laid out. `corner`: count, drawing and second figure beside each other, the exception in the corner under
  them. `across`: the figures in a line, the drawing over the whole width under them, the exception in the corner above. `blocks`: the
  second figure, the count and the exception as three pieces of their own, of which the first has `secondHue`.
- With a drawing the head is a tall piece, without one a low piece. Narrowed to nothing it is low as well: no drawing speaks of rows that
  are not there. Give no exception where nothing waits and no view asks for it: the leading piece then takes the whole width.
- `coming` (`useComing(…)`) keeps the places of the head while its answers are on their way, so that nothing moves when they come.
- What is now or chosen in a drawing of a register is bone; lime belongs to the exception alone.
- `--bar-least` on `.reg` is the width under which the filters take a line of their own.

| List | Opening | Leading piece | Drawing and what it narrows | Second figure | Exception | Rows |
|---|---|---|---|---|---|---|
| Orders | corner | black, violet columns | `Horizon`: months, the period | sold this year | to be invoiced | `ListAndReading` of `RowLine` |
| Invoices | across | black | `PartsBand`: what is owed by its age, as the finance page counts it | owed in all | late | `ListAndReading` of `RowLine` |
| Payments | blocks | azure, then black | `Counted`: in and out, the direction | collected this year | not matched | `ListAndReading` of `RowLine` |
| Deliveries | corner | black, teal | `Beads`: kinds, the late ones coral, the kind | done | late | `ListAndReading` of `RowLine` |
| Purchases | across | black, amber | `Slabs`: received, in part, not yet, the receipt | to bill | come in part | `ListAndReading` of `RowLine` |
| Products | corner | amber, lanes of ink | `Lanes`: sold most, the product | on the shelf | without a brand | `DataTable`, bars in cells |
| Stock | across | black | `Shelves`: each warehouse with its lines of stock, the warehouse | value | batches past their date | `StockItemRow`, `DataTable` |
| Customers | corner | orchid | `Bubbles`: a customer, as large as what they brought | dormant | who has an open invoice, coral | `DataTable`, `Party`, `Tally` |
| Suppliers | corner | black, amber lanes | `Lanes`: ordered from most, the supplier | owed to them | late in | `DataTable`, `Party` |
| Documents of the legal center | corner | black, sky | `Beads`: the views of the papers, the view | none | lapsed (coral), or to check; none where nothing waits | `DocumentRows` |

### The drawings of a head: `components/records/`

| Part | For | Props |
|---|---|---|
| `Horizon` | months, or few short names | `label, items [{ key, name, short, value, hue, isNow, to }], say, hue, picks`, `v-model` |
| `Lanes` | long names, few of them | `label, items [{ key, name, value, held, hue, to, second }], say, hue, picks, thin`, `v-model`, slot `say` |
| `Beads` | countable things | `label, groups [{ key, name, held, hue, isOpen, part { held, hue, name } }], picks, always, most, deep, each`, `v-model`. Twenty-four and fewer are drawn large |
| `Slabs` | one whole in two to four parts | `label, parts [{ key, name, held, hue, at: done, part or none }], picks`, `v-model` |
| `PartsBand` | one whole in parts across the width, each part with its figure under it | `label, items [{ key, name, value, hue }], say, of` |
| `Shelves` | warehouses as shelves, a box for each line of stock | `label, places [{ key, name, held }], each, most`, `v-model` |
| `Counted` | two or three counts that are pressed | `label, parts, picks`, `v-model` |
| `Sides` | what is owned against what is owed, on one scale | `label, sides [{ key, name, total, items }], say` |
| `Against` | the totals of a statement and those of the period before | `label, items [{ key, name, now, before }], nowName, beforeName, hue` |
| `HeadFigure` | the figure at the end of the head | `label, metric, kind, movement` |

### Rows

- **A list beside its record** (`ListAndReading`, `RowLine`) for documents that are read one after another. The chosen row is in the
  address, the arrows of the keyboard go through the list, and the record opens in full by itself.
- **A table** (`DataTable`) for what is compared. The naming column and the head stay while it runs. A column may say `share(row)`, from 0
  to 1 or null, and `hue`. `rowTo` makes the row a way to its record and lets the record know what comes before and after.
- **A row says where it stands in a word**, with the mark of that word beside it (`gone: [{ word, at, hue, waits }]`): solid is done, hatched
  in part, faint not yet. The leaf shows the day the list is in the order of, and every other day has its name (`also`).
- **The lines of a document on a phone** keep quantity and subtotal in sight: a column says `figure: true` for what stands beside the name
  and `beside: true` for what stands under it.
- **Columns**: `useShownColumns(list, columns, sort)` with `records/ColumnsMenu.vue` at the end of the filters. The naming column and the one
  the rows are ordered by stay; how many are away stands on the button; the choice is kept in this browser for each list. How close the rows
  stand is chosen in the pager and holds for every table. A place that shows one list after another (stock, reports) gives the name of the list
  as a getter, and each has its own choice. A statement and a ledger are read whole and have none.
- **A list that scrolls by itself** is a `records/FadedEnds.vue`: it fades at the end it goes on behind.
- **A word of a row** has a lime mark where it wants somebody, and an empty ring where it only says what the row is
  (`:standing="[{ word, rests: true }]"`).
- The amounts of a `RowLine` have one width and keep to the side of the figures, so that the points stand under each other in both
  languages. The chosen row is black on white and light on black.
- **`TablePager`** has the page, how many a page, and with `rows` the button that brings the rows of a table closer; the choice is kept.
- **In a cell**: `Party` for whose it is (round for a person), `Share` for a bar under a figure, `Tally` for a count of a few.

### States

Loading keeps the shape of the piece and of the rows. `records/NothingFound.vue` (`narrowed, nothing`, event `all`) says that nothing is
here yet, or that nothing matches with a press that lets everything in again; `isNarrowed` and `letAll` come from `useListQuery`, and a
`DataTable` takes it in its slot `nothing`. Wrong and forbidden are said by `StateBlock`; forbidden stands in place of the page.

**The filters** (`components/legal/FilterBar.vue`) are one line. Where they do not fit beside the search, or the search could no longer say
what it looks in, they fold all together behind one button, and what is set in them stands as a chip.

`records/RecordAway.vue` (`kind, state, error, page, back, list`, events `retry, back`) stands where a record is missing or closed to the
reader: it names the kind and has one way, back to its list.

## A record: `components/layout/RecordHead.vue` and `components/layout/Sheet.vue`

```vue
<RecordHead :kind :name :under hue="violet" :figure-label :told="[{ key, label, value | metric, kind, change }]" :back-to :back-label :alone :level>
  <template #figure />   <template #says />   <template #standing> Way, Passage or what is in stock </template>   <template #acts />
</RecordHead>
<Sheet apart>
  <SheetPart :title flush> … </SheetPart>
  <div class="papers"> Related, Related </div>
  <template #margin> Sums, dates, who </template>
</Sheet>
```

- The head is a block of the colour of the matter: an order violet, an invoice coral while it is owed, a payment azure, a delivery teal, a
  purchase and a product amber, a customer orchid. In its corner stands `Way` for what goes from step to step, `Passage` for whom one
  trades with. The round button leads back to the list, or to the record on a page of its own (`alone`).
- `Way`: `label, steps [{ key, label, at: done, here, late, part, none or off, when, icon, to }], hue`. `label` is the server's word. Where the
  record is now (`here`) has a ring; where it is late (`late`) that step alone is coral, and what is done rests. What is late is also said at
  its day in the head (`told[].late`).
- `Passage`: `title, period, items [{ key, name, metric, hue }]`.
- `Sums`: `lines [{ key, label, value, leads, isOther }], parts [{ key, value, hue, isOpen }], whole, restHue, currency, decimals`. It adds
  nothing up.
- **The margin of a record** (sums, dates, who) stands beside its papers where the lines of the document keep all their columns next to it, and
  under them otherwise.
- `Related`: `title, told, items, nothing, icon, hue`. Where the server would not tell, its own sentence stands there.

## A statement: `components/StatementTable.vue`

- Read like a paper: the name of the owner and the currency, a heading over its lines, every total on a band, the last one on black (on
  chalk in the dark theme). The figures stand at the point.
- **Each line has a bar beside the largest line under its heading**, on one scale for the whole heading and in coral where it is below
  nought, with a stroke where it stood in the period before if the server states one. A heading of one line has no bar. The heading of the
  column says so.
- **Totals have three weights**: a part of a heading is a quiet line, a heading ends on a band, and what the statement comes to is black (on
  chalk in the dark theme). What the books lack stands last with the mark of a warning, in coral; `lib/reportShape.js` knows it, the sides
  and the passage by the sentences the server writes, and a test holds them to the server's source.
- **A heading with a total folds**: its lines go and the total stays. Nothing is folded at first, and what is folded is kept in this browser.
- A sentence about a figure stands under the name it belongs to, once.
- Over it stands `components/reports/ReportHead.vue` (`name, says, drawn`, slots `drawing, acts`), with `Sides` for a balance
  sheet, the waterfall from the start to the end for a cash statement, and `Against` for the totals of any other, for one owner in one
  currency. The ages of what is owed have the band of the finance page over their five largest. Above a register of records with one column of money the five largest stand there instead, asked
  of the same report by the order it already takes.
- A ledger with a running balance is `LedgerTable`; the ages of what is owed are a register of records.
