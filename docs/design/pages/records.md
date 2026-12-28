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
- On a phone the head is one column, a list is cards with the two figures that decide, the filters stand in a sheet, and nothing runs
  wider than the window.

## A register: `components/layout/Register.vue`

```vue
<Register :label :noun :held :notes :exception="{ key, label, held, lens, hue }" :lenses="[{ key, label, held }]" :on
          hue="ink" :drawn="what the drawing is of" @lens>
  <template #drawing>  Horizon, Lanes, Beads, Slabs or Bubbles </template>
  <template #second>   HeadFigure: what the list comes to </template>
  <template #acts />   <!-- what makes a new row -->
  <template #views />  <!-- SegmentedTabs: other ways of telling the same list, before the lenses -->
  <template #bar>      FilterBar, SortField </template>
  the rows
  <template #foot>     TablePager </template>
</Register>
```

- With a drawing the head is a tall piece, without one a low piece. `exception` grips into its corner where a `second` figure stands over
  it. Give no exception where nothing waits and no view asks for it: the leading piece then takes the whole width.
- `--bar-least` on `.reg` is the width under which the filters take a line of their own.

| List | Leading piece | Drawing and what it narrows | Second figure | Exception | Rows |
|---|---|---|---|---|---|
| Orders | black, violet columns | `Horizon`: months, the period | sold this year | to be invoiced | `ListAndReading` of `RowLine` |
| Invoices | black, coral lanes | `Lanes`: ages of what is owed, the age | owed in all | late | `ListAndReading` of `RowLine` |
| Payments | black, azure and coral | `Beads`: in and out, the direction | collected this year | not matched | `ListAndReading` of `RowLine` |
| Deliveries | black, teal | `Beads`: kinds, the late ones coral, the kind | done | late | `ListAndReading` of `RowLine` |
| Purchases | black, amber | `Slabs`: received, in part, not yet, the receipt | to bill | come in part | `ListAndReading` of `RowLine` |
| Products | black, amber lanes | `Lanes`: sold most, the product | on the shelf | without a brand | `DataTable`, bars in cells |
| Stock | black, one bead a line | `Beads always`: item, place, batch, the view | value | batches past their date | `StockItemRow`, `DataTable` |
| Customers | orchid | `Bubbles`: a customer, as large as what they brought | dormant | who owes, coral | `DataTable`, `Party`, `Tally` |
| Suppliers | black, amber lanes | `Lanes`: ordered from most, the supplier | owed to them | late in | `DataTable`, `Party` |
| Documents of the legal center | black, sky | `Beads`: the views of the papers, the view | none | lapsed (coral), or to check; none where nothing waits | `DocumentRows` |

### The drawings of a head: `components/records/`

| Part | For | Props |
|---|---|---|
| `Horizon` | months, or few short names | `label, items [{ key, name, short, value, hue, isNow, to }], say, hue, picks`, `v-model` |
| `Lanes` | long names, few of them | `label, items [{ key, name, value, held, hue, to, second }], say, hue, picks, thin`, `v-model`, slot `say` |
| `Beads` | countable things | `label, groups [{ key, name, held, hue, isOpen, part { held, hue, name } }], picks, always, most, deep, each`, `v-model`. Twenty-four and fewer are drawn large |
| `Slabs` | one whole in two to four parts | `label, parts [{ key, name, held, hue, at: done, part or none }], picks`, `v-model` |
| `Against` | the totals of a statement and those of the period before | `label, items [{ key, name, now, before }], nowName, beforeName, hue` |
| `HeadFigure` | the figure at the end of the head | `label, metric, kind, movement` |

### Rows

- **A list beside its record** (`ListAndReading`, `RowLine`) for documents that are read one after another. The chosen row is in the
  address, the arrows of the keyboard go through the list, and the record opens in full by itself.
- **A table** (`DataTable`) for what is compared. The naming column and the head stay while it runs. A column may say `share(row)`, from 0
  to 1 or null, and `hue`. `rowTo` makes the row a way to its record and lets the record know what comes before and after.
- **Columns**: `useShownColumns(list, columns, sort)` with `records/ColumnsMenu.vue` at the end of the filters. The naming column and the one
  the rows are ordered by stay; how many are away stands on the button; the choice is kept in this browser for each list. How close the rows
  stand is chosen in the pager and holds for every table.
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
- `Way`: `label, steps [{ key, label, at: done, part, none or off, when, icon, to }], hue`. `label` is the server's word.
- `Passage`: `title, period, items [{ key, name, metric, hue }]`.
- `Sums`: `lines [{ key, label, value, leads, isOther }], parts [{ key, value, hue, isOpen }], whole, restHue, currency, decimals`. It adds
  nothing up.
- `Related`: `title, told, items, nothing, icon, hue`. Where the server would not tell, its own sentence stands there.

## A statement: `components/StatementTable.vue`

- Read like a paper: the name of the owner and the currency, a heading over its lines, every total on a band, the last one on black (on
  chalk in the dark theme). The figures stand at the point.
- **Each line has its share** of the total its section comes to, as a bar, with a stroke where it stood in the period before if the server
  states one. A section of one line has no bar. The heading of the column says so.
- **A heading with a total folds**: its lines go and the total stays. Nothing is folded at first.
- A sentence about a figure stands under the name it belongs to, once.
- Over it stands `components/reports/ReportHead.vue` (`name, says, drawn`, slots `drawing, acts`), with `Against` for the totals of one
  owner in one currency, seven at most. Above a register of records with one column of money the five largest stand there instead, asked
  of the same report by the order it already takes.
- A ledger with a running balance is `LedgerTable`; the ages of what is owed are a register of records.
