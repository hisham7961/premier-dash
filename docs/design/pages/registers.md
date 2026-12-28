# Registers and records

The two kinds of page most of Premier Dash is made of: the **register** (T3, 146 pages) and the
**record** (T5, 110 pages) — 256 of 428 web pages. Settled here once and carried through the
sales, customers, stock, supply and commerce centres, so that the next 230 are a fitting and not
a redesign.

Said before each page is built: what question it answers, what leads it, what moves, and why.
Where the old order was right it stays, and the line says why. Everything a page said or did is
still there or moved on purpose; the moves are written down under "What moved where".

---

## 1. The register

**What it is for.** A register answers one question: *of all of these, which ones want me?* Not
"show me the first twenty-five by date", which is what every one of them did.

### What leads

**The count, and beside it the exception.**

The count is how many rows stand under the present narrowing, as the **server** counted them —
`meta.total`, never the length of the page in hand. It is the largest figure on the screen
(`--type-6`, weight 300), under the word for what one row is.

The exception is the rows somebody has to do something about: invoices **overdue**, purchase
orders **part arrived**, movements **late**, payments **not matched**, customers **owing**. It
stands on the signal (`.on-signal`) while it holds anything, and it is the press that turns the
register into those rows.

Three rules hold the exception honest:

1. **Its count is the server's own.** It is asked for at the same address, under a filter the
   endpoint already takes, with `per_page: 1`, so only the count comes back. A count worked out
   from the twenty-five rows in hand would speak for the page and not for the register — 134 of
   686 orders are waiting to be billed, and four of them are on the first page.
2. **It names the filter it asked for, not a question it did not ask.** Odoo keeps three receipt
   states and the endpoint takes one at a time; the purchases register says "part arrived"
   because that is what it asked, and does not add two counts into a figure nobody served.
3. **Where there is none, there is none.** Products and suppliers carry no exception: everything
   in a catalogue is ordinary, and the suppliers endpoint offers no filter that would make one.
   A figure put there to fill the place would be the opposite of what the signal is for.

While the count is on its way the place is **held open and says nothing**. "Not available" is
reserved for a figure the server itself refused; printing it over every register for the second
a request takes would teach the reader to disbelieve it.

Under the count stand the **notes**: what changes how the rows are read — which states are in the
list, what the amounts are in — in one line, the rest behind "more". They are the server's own
sentences, in the reader's own language, or ours saying the same thing where the server writes
only English.

### Where the narrowings stand

One row, in the same place on every register, between the lead and the rows:

- **Lenses** first: the three or four narrowings worth a press, as pressable words. Each one is a
  filter the endpoint already takes, and the first is the whole register. A lens carries **no
  count**, because a count nobody served honestly is a guess, and the one count that can be
  stated is stated once, above, in the largest type.
- **The bar** after them: search, and the pickers for everything the lenses do not cover.

A narrowing that was a switch becomes a lens. Two switches on the products register were labelled
with the name of the thing they filter rather than with what they do, so the one that let archived
products in read "Active" and the one that kept only products without a brand read "Brands".

### How a row reads

**A line, not seven columns** (`layout/RowLine`):

```
Medora Distribution                                    154,995.22 AED
S0100461   27 December 2026                              To be invoiced
```

The name and the figure share the first line, so the eye runs down one edge for the names and the
other for the amounts. Under them: the mark the document is filed by (tabular, direction-isolated),
the day it bears, and what is **not ordinary** about it.

The two figures that matter are **the name and the money**. Everything a column used to carry that
is the same on every row is gone from the row and is in the record.

**The row's standing is at most one word, and an ordinary row says nothing.** The orders register
used to draw a state chip that read "Confirmed" on all twenty-five rows; a word repeated on every
row hides the one that differs. Now four rows of twenty-five carry a word. Delivery is not among
them: it is ordinary for a recent order not to have shipped, and it stands in the record's
progression and on `/deliveries`.

The one exception is **payments**, where which way the money went is the single thing that differs
between any two rows, so it is said on every one. The server sends a magnitude either way and
nothing turns it into a signed figure.

**A register whose rows have no figure leaves the place empty.** A movement of goods has no money
on it; `/deliveries` draws no figure rather than an invented one.

**Twenty-five rows**, as the server pages them. A row is 52–59px on a desktop and 56px on a
handset, where it is the only control there is.

**No hairline runs between two rows.** A register is a **panel** (`SYSTEM.md`, 28 December): the
room above and below a row is plainly greater than the room between its own two lines, so the row
reads as one thing, and the names down one edge and the figures at the point down the other hold
one row apart from the next. The one line a register keeps is the hairline **under its head**, which
stays while the rows run under it, and the stronger rule over a total. Ruling every row is a
ledger's paper and the owner struck it out.

### How a row opens

`layout/ListAndReading`: the list keeps its place and the record stands beside it, at
`?open=<id>`, so the address is the thing being read and a reader can hand it to somebody.

- One page, one scrollbar. The record is sticky, not a scrolling box of its own: a record taller
  than the window scrolls with the page until its foot, instead of asking the reader to find out
  which of two boxes their wheel is over.
- Nothing is thrown away when the list stops naming a row (a filter being typed, a window being
  measured again): what is in hand is replaced only when another row has answered, and the record
  compares its own id with the row's before drawing (`composables/useOpened`).
- `?open=` is kept out of the list query (`useListQuery({ aside: ['open'] })`), so it is neither
  sent to the server as a filter nor written back stale.
- Below 900px the list and the record take turns, with a way back to the list.

**Which registers open beside the list, and which keep a table.** A register of **papers** is
worked through one at a time — orders, invoices, purchase orders, movements, payments — so it is
read as lines with the matter beside it. A register of **parties or things** is compared down a
column — customers, suppliers, products, stock balances — so it keeps its table: the reader is
there to weigh one customer's open balance against another's, and a list of two-line rows cannot
be read down a column. Those take the lead and the lens row and nothing else.

### What the acts on a row are, and where they live

There are none on the row. Every act of a document is in the record beside it, where the reader
can see what they are acting on. The register's own acts, where it has any, stand in the lead
(`#acts`), opposite the count.

### A long register

The pager stays at the foot, inside the register, under a hairline — the foot's own line, which
closes the rows off from the way out of them, not a line between two rows. The count above says how
many there are in all, so "25 of 686" is not a thing the pager has to teach.

### At 375

`RowLine` is already two lines and no cell of it is a column of its own, so the same part draws
the row. The lead stacks, the lens row wraps, the record takes the place of the list when a row
is opened. Nothing is a narrow desktop.

### Every state it has

| State | What stands there |
|---|---|
| loading | the count's place held open, the lens row and bar live, six skeleton rows |
| empty | the count reads 0, the register's own empty sentence in the rows' place, the lenses still pressable |
| wrong | `StateBlock` over the whole register, with "try again" |
| forbidden | `StateBlock` with the server's own refusal; the register is not drawn at all |
| old / offline | `useResource`'s own marks, unchanged |
| partly known | a figure the server refused reads the server's word, never a dash with no reason |
| the exception not yet counted | the block is not drawn; it appears when its count arrives |

---

## 2. The record

**What it is for.** A record answers: *what is this, where does it stand, and what do I do?*

### The first screen

`layout/RecordHead` — three things and no more:

```
Order                                                  Amount (AED)
S0100461                                               154,995.22
Medora Distribution
● Confirmed  ● Invoiced  ● Delivered      [Ask about this]  Open on its own
```

- **What it is**: the kind, quietly, over the name. The name is the mark the thing is filed by,
  at `--type-5` weight 500.
- **What it comes to**: the one figure the reader opened it for, on the far edge — an order's
  amount, an invoice's **outstanding**, a customer's **open balance**. Not the first of six.
- **Where it stands**: `ui/Progression` — the document's own steps in Odoo's own words, each
  filled, half-filled or open. Deliberately not a bar: a bar would have to say what share of the
  way is behind, and nobody measured that.
- **What to do**: the acts, beside the standing. The act that leads is first.

A record whose register is one of the pages of its centre draws **no back link**: the pages row
above it already leads back, and the command bar falls back to the register's name. Three copies
of "Orders" in the frame was the old answer.

### One sheet, in parts

`layout/Sheet` with `layout/SheetPart`s — not box under box, and no box inside a box. A part is
told from the one above it by the room between them and by its own name, never by a frame of its
own. The order of the parts is the order of the questions:

1. **Its lines** — flush to the edges, as a table.
2. **What they come to** — each figure the server's own, never added up here.
3. **The papers related to it** — one part each.
4. **The ledger entry behind it**, where there is one.
5. **The margin** — where it is filed: company, Odoo connection, dates, references, last read
   from Odoo. The margin is the record's facts list, and the source company and connection
   (V3 §21–§25) stand in it.

A sheet and its parts now answer to **their own width** (`container-type: inline-size`), not the
window's. The same record stands on a page of its own and beside a register, where its column is
a good deal narrower; a margin held open by a window measurement took 300px off a column that had
500 to give, and the lines of the document were cut.

**Line columns that are the same on every line are not drawn.** A purchase order shows what
arrived only while something is still arriving; an order shows what was delivered and invoiced
only while either is outstanding. Once everything has gone out and been billed, both columns
repeat the ordered quantity on every row and are noise where figures should be few.

### Its papers and its related things

`layout/Related`, one part each. The server says whether it may tell — `{ state, reason,
reason_ar, documents }` — and where it would not, **its own sentence stands in the place of the
list**: an empty list would read as "there were none", which is a different fact and sometimes
the opposite one. A withheld document is counted in a note rather than dropped.

Three sets of related papers the server has always served and the pages never drew now stand in
the record. They are most of why a document is opened at all.

### Its history

The margin carries when it was read from Odoo. The mirror holds no edit history for these
documents, so the record claims none.

### The act that leads

"Ask about this" where the record has it. Where the record stands beside a register, "open it on
its own" is a link like any other: drawn only for a reader whose places include that page, and a
line of text for anybody else.

---

## 3. What moved where

### `/orders` and `/orders/:id` — sales orders

| It was | It is now |
|---|---|
| a 7-column table led by the first page of rows | the count (686) and, on the signal, the 134 waiting to be billed — the server's own count under `invoice_status=to invoice` |
| a `State` column reading "Confirmed" on all 25 rows | one word on the ~4 rows that are not ordinary; the state is in the record's progression |
| `invoice_status` and `delivery_status`, served per row and drawn nowhere | invoice status is the row's word where it is "to invoice"; both are steps of the record's progression |
| no narrowings but two selects | four lenses (confirmed and completed, to invoice, quotations, cancelled), each a real server filter |
| the record a page away | the record beside the list at `?open=`, and the same part at `/orders/:id` |
| `invoices` and `shipments`, served with every order and drawn nowhere | two parts of the record, each row opening at its own address |
| per-line `delivered`, `invoiced`, `discount_percent`, `unit`, `total`, served and drawn nowhere | columns of the lines, the two quantity columns drawn only while they differ from the order |
| `customer_reference`, `synced_at`, served and drawn nowhere | the record's margin |
| the customer column's heading, which the business profile renames | the row's name, with that same word said to a screen reader |
| a figure total for the register | **not added**: the endpoint refuses converted totals, and the register states none |

### `/invoices` and `/invoices/:id`

| It was | It is now |
|---|---|
| an 8-column table | the count (576) and, on the signal, the 236 overdue (`overdue=1`) |
| the overdue days as a chip beside a date column | the row's one word; the record's second step |
| `payment_state` on every row | in the record's progression; on the row only for a credit note |
| `settlements`, `reversals`, `source_documents` — served with every invoice, drawn nowhere | three parts of the record: what settled it, the credit notes against it, the order it was raised from |
| the signed company-currency total as a card with a banner over it | a line of the same statement, under a rule, with the one sentence that has to be said beside it |
| the ledger entry as a card with two banners | a part of the sheet; the server's refusal and its "partial" note as the part's own lines |
| 8 line columns in every place | 8 at the document's own address; beside the register, the two that are a step on the way to a figure already shown (price before discount, line before tax) stand one press away |
| a switch labelled "Overdue only" | the overdue lens, and the exception that leads |

### `/purchase-orders` and `/purchase-orders/:id`

| It was | It is now |
|---|---|
| an 8-column table with two central chips | the count (161) and, on the signal, the 80 part arrived |
| receipt and billing status as two rows of a facts grid | the record's three steps: agreed, arrived, billed |
| `receipts` and `bills`, served and drawn nowhere | two parts of the record |
| "a purchase order is a commitment" above the table | the sheet's own note, said once |
| `approved_at`, served and drawn nowhere | the record's margin |

### `/deliveries` and `/deliveries/:id`

| It was | It is now |
|---|---|
| a 7-column table | the count (220) and, on the signal, the 75 late (`late=1`) |
| lateness as a banner over the record | the record's second step, and the row's one word |
| the two dates as two columns | the scheduled date on the row; both in the margin, with the server's sentence about which the filter applies to kept where it was |
| the kind as a central chip column | a quiet word under the name, and the record's first step |
| a switch labelled "Late only" | the late lens, and the exception that leads |

### `/payments` and `/payments/:id`

| It was | It is now |
|---|---|
| a 6-column table | the count (392) and, on the signal, the payments Odoo has not matched |
| the direction as a chip in a central column | a word at the end of the row's second line — the one register whose standing is said on every row |
| transfer and unclassified-transfer chips | the same words, beside the direction, where they hold |
| "what this payment settled" as a card, with two banners above it | a part of the sheet; the server's refusal in the part's place |
| the three notes under the filters | the register's notes, unchanged in wording |
| a filter whose label printed the raw key `payments.state` | the word for it, in both languages |

### `/customers` and `/customers/:id`

| It was | It is now |
|---|---|
| a dropdown of seven views nobody opened | seven lenses, with the server's own sentence about the chosen one under the count |
| the first page of rows | the count (57) and, on the signal, those with an open balance |
| the table | **unchanged**: a register of parties is compared down a column |
| a card of facts, then six tiles in a grid, then two more cards, then a card of tabs | one sheet: what they are worth, the open balance by age, how they stand, what they have done lately — and the facts in the margin |
| the open balance as the fifth of six tiles | the figure the record leads with, beside the name |
| the aging bands as a card with a progress bar | a part of the sheet; a band in credit keeps its sign and its colour |

### `/products/:id`

| It was | It is now |
|---|---|
| the lead figure with its three facts, and what it earns | **unchanged**: the page already led with one figure set alone, with the facts that qualify it beside it |
| four cards under it — the trend, who buys it, stock by warehouse, the catalogue | one sheet of three parts, with the catalogue in the margin: nobody opens a product to read its unit of measure |
| the server's sentence about what the warehouse quantities are, in a card's footer | a line of that part, because it carries the way to the same figures by location |

### `/suppliers`, `/suppliers/:id` and `/products`

| It was | It is now |
|---|---|
| the first page of rows | the count, and the register's notes under it |
| the suppliers table | **unchanged**, and **no exception and no lenses**: the endpoint offers neither a view nor a filter that would make one honestly. Where the server grows one, it belongs here. |
| two switches labelled with the thing they filter | four lenses that say what they do |
| an "Active" column reading "Yes" on every row | drawn only while archived products are in the list |
| a supplier's card of facts, six tiles in a grid and three more cards | one sheet: what is open, what we have put through them, what is owed by age, what they have done lately — and where it is filed in the margin |
| the open payable as the fifth of six tiles | the figure the record leads with, beside the name: of the two questions an owner opens a supplier for, it is the one with a date on it |
| the two open-commitment figures, each under a label | the same two, with the count of orders behind each on the same line |
| the company marks in the header | the margin's own line, which names the same companies in words beside the Odoo account |

---

## 4. What this pass covered

The **Records** group of the menu is nine registers and the eight records behind them —
`/orders`, `/customers`, `/purchase-orders`, `/suppliers`, `/invoices`, `/payments`, `/products`,
`/stock`, `/deliveries`. Sixteen of those seventeen surfaces are carried through here.

### Not touched, and why

| Page | Why it is right as it is |
|---|---|
| `/stock` | a nested table of warehouses under items, with its own expanding rows: it is not a T3 register, and a lead would have to state one quantity across units it cannot add |
| `/sales` (T2) | an analytical centre, not a register: it leads with its flow already |
| `/inventory` (T2) | leads with its own drawing of ages, as `SYSTEM.md` asks |
| `/products/:id`, its lead | the page already set one figure alone with the facts that qualify it beside it; only the four cards under it moved |
| `/customers` segments view | a view of the same list, and already one instrument |
| `CustomerProductsPanel` | the body of the activity part while its tab is on it; it carries no card of its own |

### Registers of the same kind still to carry it through

Named rather than claimed: `/subscriptions`, `/reorder`, `/abc`, and the rules pages of the
commerce and supply centres. Each is a T3 register that this pass did not reach; the lead, the
lenses and `RowLine` are what they want.

---

## 5. The parts this settled

| Part | What it is |
|---|---|
| `layout/Register` | the T3 shell: count, exception on the signal, lenses, bar, rows, foot |
| `layout/RowLine` | one row read as a line: the name and the figure, the mark and the day under them, what is not ordinary at the end. Held apart from the next row by the room round it, not by a rule |
| `layout/RecordHead` | the T5 first screen: what it is, what it comes to, where it stands, what to do |
| `layout/Related` | the papers behind a record, with the server's refusal in the list's place |
| `ui/Progression` | where a document stands, as named steps, each filled, half-filled or open |
| `composables/useOpened` | which row of a register is open, the record behind it, and the address that holds it |
| `useListQuery({ aside })` | the words of the address that are not filters |
| `components/records/*` | one record part per kind, drawn at its own address and beside its register |

---

## 6. What a record puts in the frame

A record draws its own name on the page, so it leaves the command bar to say which register it
belongs to — the frame's own fallback, and the way back. A head with no name claimed that slot
with an empty heading, which both hid the register's name and left an empty top-level heading on
the page for a screen reader to read.

The window, though, is named after the record and what kind of thing it is
(`composables/useWindowName`): among a row of open windows "Medora Labs, Supplier" is findable and
"Suppliers" five times is not. A movement of goods takes Odoo's own word for its kind rather than
"Reference", which says only that the mark is a mark.

| Page | The bar says | The window is called |
|---|---|---|
| `/orders/:id` | Orders | `S/A/0001`, Order |
| `/invoices/:id` | Invoices | `INV/2026/00665`, Invoice |
| `/deliveries/:id` | Deliveries | `OUT01/00143`, Delivery / Receipt / Internal transfer |
| `/customers/:id` | Customers | the customer's name, Customer |
| `/suppliers/:id` | Suppliers | the supplier's name, Supplier |
| `/products/:id` | the product's name | the product's name |

---

## 7. The five §4 left, and three faults mended

Written after the owner settled the Control Room alone (SYSTEM.md, 28 December). §1–§6 above were
mended to say it themselves, so there is nothing here to read first: a register is a **panel** —
space and alignment hold the rows apart, the one hairline under the head stays while the rows run
under it, figures line up at the point, the naming column keeps the start, no box inside a box. A
page is named for what it holds, in two or three words, and the sentence that states the finding
reads **under** the figure, in the quiet ink. No heading is a sentence and none carries a figure.

§4 called all five "T3 registers". Two of them are not: `/abc`, `/subscriptions` and `/reorder` are
analysis pages in `docs/design/INVENTORY.md`, and only `/stock` and the two rules pages are T3.
`/reorder` is written as a register all the same, because it is worked through row by row.

| Page | What it answers now | What moved where |
|---|---|---|
| `/stock` | How much is held, of how many things, and where | The count of items leads, with a note saying each quantity is in the item's own unit and that they are never added. The switch labelled with the thing it filtered becomes two lenses — and it had been lying, because the server narrows to what is in stock by default and the switch read "off". Rows become lines; the warehouses stay nested under the item they belong to. Free to use is said only where it differs from what is held. The unit keeps a width of its own so the quantities line up at their point. |
| `/abc` | Of all of these, how few carry most of the figure — and which few | The panel is named for what class A carries; the share leads; the sentence ("9 of 24 carry 80.47% of what is measured") is a reading under it. Five equal boxes become one line per class, and a class the engine keeps out of the denominator says so in words instead of printing a bare per-cent sign — it printed `%` with no number before. A hand-drawn curve becomes the product's own ranked bars, each name a way to that entity's record. What the ranking is of and what it is grouped by move into the scope row, beside the company and the days, because they change every figure on the page. Seven paragraphs of prose become two marks. |
| `/subscriptions` | What the recurring book is worth, and which way it moved | The movement view leads with the closing figure and a reading saying which way it went; coverage keeps its place before any figure and its sentence word for word, but the ordinary state ("fully observed") no longer carries a mark or a colour. The bridge, the growth line and the rates are unchanged. |
| `/reorder` | Of everything running down, what is worth ordering now | A register: the count of suggestions, and on the signal how many are worth ordering now (`actionable_only`, a filter the endpoint already takes). Twelve cards, each with a chip, a figure, five labelled pairs, its warnings and a form, become twelve lines with the one chosen read in full beside them (`ListAndReading`). A suggestion in the *adequate* class carries no word: that class is ordinary by what it means, not by how often it turns up, and the word is said once under the count. The three paragraphs at the foot keep every word, under one mark. |
| `/enterprise/commerce/price-rules` | Of everything this company has said about its prices, which of it wants me | Three headed lists become lenses of one list, and the count leads with the ones waiting for a second person on the signal. The state chip that stood on every row inside a list headed with that state is said once under the rows (`lib/sameForAll`'s `theUsual`), and a row carries a word only where it is not the usual one. The count is the page's own, because the endpoint has no `meta.total`: it answers with every rule at once, newest first, up to two hundred, and where it reaches that bound the register says so. |
| `/enterprise/supply/rules` | The same, for supply | The same shape. The counts that differ from the books are a second question and keep a part of their own, under the register. |

Three faults the register engineer left, each mended:

- **The payments register offered direction twice.** The lens row and the `payment_type` select asked
  the same question, and a lens row holds one answer at a time, so pressing *unmatched* in the lead
  silently widened the register back to both directions. Direction is now asked once, in the bar; the
  lens says only whether the payment was matched and leaves `payment_type` where the reader put it.
  The two dead words went out of both dictionaries.
- **The ageing bands printed bare figures while only the total named its currency.** The currency is
  now named once, in the part's heading (`app.inCurrency`), and the total no longer repeats it. On the
  customer's record and the supplier's.
- **A long address broke mid-word in a record's margin.** `components/ui/LongValue.vue` breaks after a
  separator — `@ . / \ _ + , ; : = & ? -` — with `<wbr>`, and keeps `overflow-wrap: break-word` only as
  a last resort for a value with no separator at all. `components/ui/longValue.test.mjs` holds it.

### What the server would have to answer differently

- **`/stock` has no figure it could lead with.** The rows carry units that cannot be added (Units,
  Kilograms, Hours) and `InventoryController::byItem()` publishes no register-wide valuation, only a
  per-row one. A money lead ("what is held is worth X") needs a total in the meta, in the reading
  currency, with the rows it could not value named.
- **`/stock` has no honest exception.** Nothing the endpoint offers answers "which of these wants me":
  there is no "below its reorder point" or "expiring within" filter on `byItem`. The register leads
  with its count alone until there is one.
- **The rules endpoints answer with everything at once.** `PriceRulesController` and the supply one
  return up to two hundred rules with no paging, no filters and no `meta.total`, so the count and
  every lens are worked out in the browser. A `meta.total` and a `state` filter would make the count
  the server's own and the lenses real narrowings.

---

## 8. The Control Room alone, what changed here

Written after the owner settled the Control Room alone a second time (`SYSTEM.md`, 28 December).
§1–§6 were mended to state the panel rule themselves; these are the pages and parts that changed
under them.

| Part | What it was | What it is |
|---|---|---|
| `components/DataTable.vue` | `.table td { border-block-end: 1px solid var(--line) }` — a rule under every row of every register and every table of the connectivity centre | no rule between two rows; `padding: var(--space-4) var(--space-3)`, so the room above and below a row is plainly greater than the room between its own two lines. The hairline under `th` stays while the rows run under it, and the rule over a total stays. Folded at 640px, rows are held apart by `--space-5` |
| `components/charts/Statement.vue` | a class called `paper`, every line ruled | a class called `panel`; the head keeps its one hairline, the total keeps the one stronger rule, nothing else is ruled |
| `components/layout/ListAndReading.vue` | `li + li { border-block-start }` | rows of at least 56px, held apart by the room round them |
| `components/layout/Related.vue` | `li + li { border-block-start }` | `--space-4` between two papers |
| `components/charts/Waterfall.vue`, `Bars.vue` | a rule between the steps of a ladder and between the rows of a stack | room between them; a row of parts is at least 44px |

**An empty cell is left empty.** `DataTable` printed `—` wherever the server sent nothing, which on
the centre's settings was eighteen dashes in one table, read as data; in a column of money a dash on
the left of a figure is read as a minus sign. A cell with nothing in it now renders nothing, and a
column where *not known* differs from *does not apply* says which in its own `cell-` slot, in the
server's words. Folded, where every cell carries its own label, an empty cell is not drawn at all.
The four registers that passed `formatDate(null)` — orders, invoices, deliveries and purchase
orders — pass `null` instead, so the row's date line is simply absent.

**What was not done.** The head's hairline does not follow the window: `.table-wrap` scrolls
sideways, so a head stuck inside it cannot stick vertically, and `TopBar` is itself sticky above it
without a height token to offset against. "The one hairline under the head that stays while the rows
run under it" is read here as *the only rule a panel keeps*, not as a head pinned to the viewport.
