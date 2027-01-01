# The connectivity centre

Said before each surface is built: what question it answers, what leads it, what moves, and why.
Where the order was already right it stays, and the line says why. Everything a surface said or
did is still there or moved on purpose; the moves are written down under "What moved where".

Its character (`SYSTEM.md`): flows between systems, what is reconciled; bands and matrices. Its
one rule above the others: **a centre that is off or empty must say what it would show and what
the next act is.** A reader comes here to find out whether connecting anything is worth it.

## The shape every area shares

Nine areas are one page, `pages/enterprise/AreaPage.vue`, whose content is a set of views the
server names, each of blocks the server names. The blocks, their figures and their words are the
server's. Where each of them stands is decided in one place, `lib/enterprise/composition.js`, and
drawn by `components/enterprise/opening/`; what a single view needs besides is one line in
`lib/enterprise/matters.js`.

### The first window of a view

**The question.** What is the answer, what is it made of, and does it want anything of me?

**What leads.** The one figure that answers the view, large on the piece that leads, and under it,
on the same piece, the drawing of what makes it up: the way money falls from what was sold to what
is left, its days, the steps somebody goes through, its parts, or the same measure of several
things beside each other. A drawing takes the place of the block it draws, with its figures one
press away to the last digit; the rows of a table stay under it.

**What stands beside it.** One block of lime, and only where somebody is needed: the sentence the
server says of it, or a number of things of which fewer is better. One to three figures are blocks
in the colour of their matter: violet what is sold and kept, azure money in hand, coral what is
owed, late or lost, orchid people, teal what works and is whole, amber goods, sky what is outside.
The others stand in a strip. No figure is told twice in the window and none is left out.

| Where | What leads |
|---|---|
| a figure is known | that figure and its drawing (`ViewOpening`) |
| no figure is known yet | the names of the figures over empty places, why, once, and on lime what would make them known (`UnknownOpening`) |
| the same figures in several currencies | each currency by itself, on a scale of its own, never one sum (`CurrenciesOpening`) |
| a table comes first | how many rows and how they stand, or how much each is; the gravest of them on lime; the rows whole under it (`RegisterOpening`) |
| there is no answer | what is so and why, large, and beside it the ways on (`NoAnswer`) |
| the answer is on its way | the same pieces, empty, and after six seconds a word that it takes longer (`WaitingOpening`) |

**What moved.** The order of figures, warnings and drawings one under the other was the order of
an answer in a file. A warning stood in a box as large as the figure, a drawing far from the figure
it explains. What the view is asked and what its area answers are one line beside the choices. The
state of the data keeps its place in the command bar, and the file stays at the foot.

### A register (`TableBlock`)

**What leads.** The names of the rows, and one bar under the first main figure, on one scale.

- What every row agrees on, what nobody knows of any row, and that a whole column is an estimate
  are each said once under the table and leave the grid. What is not known in one cell is a dash,
  read aloud in words. A nought is quieter than a figure.
- **Rows that are worked through one by one** (alerts, findings, the kinds of data, the meanings of
  the figures) are a list and, beside it, everything of the one that is open, with its name in
  display size (`RowsAndReading`). The order is chosen over the list, for every column the server
  can sort. On a phone the row opens under itself.
- A table of nothing but names, or of names to choose from with one figure each, is a wall of names
  and not a column down an empty page.
- A sentence is still not a column: it is the reading under the name of its row.
- A column orders the rows where the server lists that order for the view. On a phone a row is its
  name and one figure, so the order is chosen over the rows, as it is over a list read one by one.
- In a table of many columns a name of more than a line keeps the width of a line; the table runs
  sideways inside its tile, and the page never does.
- A note is read sentence by sentence: four lines stand under the table, and the rest opens behind
  "more" with each note as a paragraph of its own (`NoteLine`, `lib/sentences.js`).

## The pages

### `/enterprise` — the tower

**The question.** What wants a hand now, and how well is it known?

**What moved.** The areas and the companies stood under every one of its eleven views. The areas
stand with the view about them, the companies with theirs, and both under the tower where it has
no view to show. Companies that were never turned on are one line of names.

| View | What leads it | What asks for a hand |
|---|---|---|
| `ahead` | that no figure is known yet, why, and what would make it known |  |
| `alerts` | Open, drawn from the same measure beside each other | Critical |
| `areas` | Selling: Ordered in stores, drawn from the same measure beside each other |  |
| `chances` | Opportunities, drawn from the rows it is made of |  |
| `companies` | what is so and why, large, and the way on |  |
| `decisions` | Waits for a decision, by how they stand |  |
| `health` | The score of the company, drawn from the rows it is made of |  |
| `report` | First of all, by how they stand |  |
| `risks` | Where the risks are, drawn from the rows it is made of |  |
| `targets` | On track or reached, drawn from the same measure beside each other | Behind or missed |
| `today` | what wants a hand: a list with how long each has been open, and the one that is read, on a line where the others are beads without a name | Connected systems |

### `/enterprise/integrations` — the integration centre

**The question.** What is connected, is it read well, and what is waiting for me?

| View | What leads it | What asks for a hand |
|---|---|---|
| `connected` | Read well, drawn from the same measure beside each other | Need you |
| `sources_today` | Behind or stopped, drawn from the same measure beside each other | Never answered |

### `/enterprise/cases` — the register of cases

**The question.** Where do two systems disagree about money, by how much, and whose move is it?

**What leads.** Open cases and what they come to, in each currency, never summed.

**What moves.** `Expected` and `Seen` were two columns of which exactly one is ever filled, so
the words "Nothing yet" printed twenty-five times; the empty side is now empty and one line
under the table says what an empty side means — which makes **which side is short readable at a
glance**, as two columns of words were not. The state chip stood on twenty-two of twenty-five
rows; the usual state is said once under the table and only the rows that differ carry a word.
The reason a case is open was grey subtext under the name and is now the readable line.

**What stays.** Every case, every figure, both currencies apart, "each currency stands by
itself, nothing is converted or added", and both ways on.

### `/enterprise/data` — data intelligence and trust

**The question.** Can I believe this figure, and what would make it whole?

| View | What leads it | What asks for a hand |
|---|---|---|
| `figure_origin` | Choose a figure |  |
| `figures` | What the figures mean, a list and the one that is read |  |
| `report_made` | nothing to tell in the invented business: why, and the way on |  |
| `trust` | Need attention, drawn from the same measure beside each other | Waits for somebody |

### `/enterprise/marketing`

**The question.** What is the advertising worth?

| View | What leads it | What asks for a hand |
|---|---|---|
| `ahead` | that no figure is known yet, why, and what would make it known |  |
| `budget` | Spent so far, drawn from its days |  |
| `campaigns` | All campaigns, by how they stand |  |
| `claims` | Ordered in stores, drawn from the same measure beside each other |  |
| `creatives` | By format, drawn from the rows it is made of |  |
| `customers` | New customers, drawn from the rows it is made of |  |
| `experiments` | what is so and why, large, and the way on |  |
| `funnel` | On the site, drawn from its steps |  |
| `overview` | Left after advertising, drawn from the way the money falls | What to look at first |
| `scaling` | Where another amount would bring most |  |
| `seasons` | The season that comes first and how far off it is, all of them along the days |  |

### `/enterprise/commerce`

**The question.** What do we earn on what we sell, and where does it leak?

| View | What leads it | What asks for a hand |
|---|---|---|
| `agreements` | what is so and why, large, and the way on |  |
| `ahead` | that no figure is known yet, why, and what would make it known |  |
| `audit` | Open findings, drawn from the same measure beside each other | Cannot be meant |
| `catalogue` | Complete, drawn from its parts |  |
| `channels` | Beside each other, drawn from the same measure beside each other |  |
| `customer_360` | Choose a customer |  |
| `customers` | Customers, drawn from the rows it is made of |  |
| `leaks` | Not billed |  |
| `marketplaces` | Ordered, with tax, drawn from the same measure beside each other |  |
| `order_360` | Choose an order |  |
| `orders` | What is left, drawn from the way the money falls |  |
| `prices` | Articles with a price, drawn from the same measure beside each other | Prices without a known cost |
| `product_360` | Choose a product |  |
| `products` | Sold, without tax, drawn from the rows it is made of |  |
| `returns` | Returns, drawn from its days |  |
| `selling` | Ordered, with tax, drawn from its days |  |

### `/enterprise/treasury`

**The question.** Is the money that was promised here?

| View | What leads it | What asks for a hand |
|---|---|---|
| `ahead` | Cash in the books, drawn from its days |  |
| `cod` | To be taken at the door, drawn from the same measure beside each other |  |
| `committed` | What is bound, counted |  |
| `currencies` | By currency, each currency by itself |  |
| `due` | At a glance, each currency by itself |  |
| `fees` | What money cost, drawn from the rows it is made of | Worth a look |
| `gateways` | Taken, drawn from the same measure beside each other | Worth a look |
| `leaks` | Not handed over, drawn from the rows it is made of |  |
| `movements` | Came in, drawn from the same measure beside each other | Worth a look |
| `outlook` | nothing to tell in the invented business: why, and the way on |  |
| `payment_360` | Choose a payment, drawn from the rows it is made of |  |
| `payouts` | Expected for payments in no payout yet, drawn from the same measure beside each other | Look at this first |
| `plan` | What happened, drawn from the same measure beside each other |  |
| `position` | Free to use, each currency by itself |  |
| `refunds` | Given back, drawn from the same measure beside each other | Look at this first |
| `working_capital` | Tied up, drawn from the rows it is made of |  |

### `/enterprise/supply`

**The question.** What will run out, and what is on its way?

| View | What leads it | What asks for a hand |
|---|---|---|
| `agreements` | nothing to tell in the invented business: why, and the way on |  |
| `ahead` | that no figure is known yet, why, and what would make it known |  |
| `buying` | Dearer than before, drawn from the same measure beside each other | What can be asked for |
| `consignments` | Cost of the way, drawn from its parts |  |
| `delivery` | Parcels sent, drawn from the rows it is made of |  |
| `landed` | Cost once here, drawn from the way the money falls |  |
| `lots` | Not sold in time, drawn from its parts | What needs somebody |
| `overview` | Late orders, drawn from the same measure beside each other | What needs somebody |
| `returns` | Returns, drawn from its parts | What needs somebody |
| `stores` | Pieces, drawn from the rows it is made of |  |
| `suppliers` | Whole by the promised day, drawn from a reach of a hundred | What to look at |

### `/enterprise/technology`

**The question.** What costs more than it should, and does it work?

| View | What leads it | What asks for a hand |
|---|---|---|
| `ahead` | that no figure is known yet, why, and what would make it known |  |
| `clouds` | Cost of services, drawn from its days |  |
| `interfaces` | Calls, drawn from the rows it is made of | Failed or refused |
| `licences` | Seats paid, drawn from the same measure beside each other | Look at these |
| `models` | Own ledger |  |
| `plans` | Costs that come anyway |  |
| `product` | that no figure is known yet, why, and what would make it known |  |
| `projects` | Up while watched, drawn from a reach of a hundred | Look at these |
| `recurring` | nothing to tell in the invented business: why, and the way on |  |
| `risks` | that no figure is known yet, why, and what would make it known | Look at these |
| `services` | Up while watched, drawn from a reach of a hundred | Down, minutes |
| `staying` | that no figure is known yet, why, and what would make it known |  |
| `work` | Changes merged, drawn from the same measure beside each other |  |

### `/enterprise/excellence`

**The question.** Where does work wait, and what is paid for and not used?

| View | What leads it | What asks for a hand |
|---|---|---|
| `ahead` | Order to payment in Odoo, drawn from its days |  |
| `beside` | what is so and why, large, and the way on |  |
| `capacity` | Seats, drawn from the same measure beside each other |  |
| `continuity` | Down now |  |
| `hangs_on` | nothing to tell in the invented business: why, and the way on |  |
| `holdups` | Where most time passes, drawn from the rows it is made of | Look at this first |
| `improvements` | Seen, and nobody follows it, counted |  |
| `learned` | what is so and why, large, and the way on |  |
| `plans` | What happened, drawn from the same measure beside each other |  |
| `procedures` | nothing to tell in the invented business: why, and the way on |  |
| `process` | Cases, drawn from the steps in their order |  |
| `recurring` | Renewing soon, drawn from the rows it is made of |  |
| `score` | what is so and why, large, and the way on |  |
| `targets` | what is so and why, large, and the way on |  |
| `today` | Processes, drawn from the rows it is made of | Look at this first |
| `twice` | Times, drawn from the same measure beside each other |  |
| `unused` | Not used, in USD |  |
| `value` | that no figure is known yet, why, and what would make it known |  |

### An area with nothing in it, and a page that is not the reader's

What the area would answer leads: the server's own sentence for it. Then why it cannot, for each
company it is true of, and the one step that changes it. A page that is closed names the right it
needs, who can give it, and a way out.

### `/enterprise/tower/alerts/…` — one matter

**The question.** What is it, how long has it been open, and what may I do with it?

**What leads.** What it is worth, or where nobody can say so the days it has been open, over today
and the day it is due. Who follows it is the block of lime, and the acts stand there, because
taking it changes that name. Who saw it and why it stands where it does are read under it.

### `/enterprise/tower/requests/…` — one request

**The question.** What is asked of me, what would it change, and who asks?

**What leads.** What it would change, in the words that were signed. Why, who asks and the answer
stand beside it on lime, for whoever may give it; for anybody else the block is quiet and says whose
answer it is.

### `/enterprise/tower/weights` — the weights behind the scores

**The question.** What counts how much?

**What leads.** Each score as one band divided by its weights, with the part and its weight in
words under it. Weights that wait for approval are the lime of the page.

### `/enterprise/settings` — the settings of the centre

**The question.** Is the centre on, and for whom?

**What leads.** On or off, large, since when and by whom, with the switch on it; beside it for how
many companies. Each company by itself follows, where a word beside one means that it is not like the
rest, and then what is set on pages of its own.

## What moved where

| It was | It is |
|---|---|
| the view's paragraph, above the first figure | one line with the choices, the rest behind "more" |
| the coverage bar, between title and figures | the state of the data in the command bar, with what it rests on behind it |
| the file buttons, over the first figure | the foot of the view |
| each part of a view on its own row | two short parts to a row, in the server's order |
| a band of equal figure boxes | one figure on the piece that leads, drawn from what makes it up; one to three in the colour of their matter; the rest in a strip |
| a figure of one or two digits small in the corner of its colour block | the figure as loud as the block: display size where the block is wide |
| one basis note of forty sentences under a table | four lines of it, the rest behind "more" |
| the switch of a company, missing from its row on a phone | in the row, when the row is opened |
| a warning in a box of its own over or under the figures | the one block of lime, gripping into the figure that leads |
| the drawing of a figure, in a block further down | on the piece of the figure itself |
| the areas and the companies of the centre, under every view of the tower | with the views `areas` and `companies`, and under the tower where it shows no view |
| the companies that are off, a row each | one line of names |
| the acts of a matter, in the head of its page | on the block that says who follows it |
| "Not available" in every cell of a column | the name of the column, once under the table |
| alerts, findings and definitions as a table of up to eleven columns | a list, and beside it the one that is read |
| a column that says one thing on every row | one line under the table; the cell still read aloud |
| a column of sentences | the reading under the name of its row |
| "Why it is here", a column of restated columns | the note under the matter's name |
| "Who has it: Nobody yet" × 6 | one line under the table |
| "Nothing yet" × 25 in Expected and Seen | an empty side, and one line saying what empty means |
| a state chip on 22 of 25 rows | the usual state said once; a word only where a row differs |
| the reason a case is open, in grey | the readable line of the row |
| 8 areas each with a chip saying "Open" | no chip; empty and closed rank first |
| companies led by six that are off | the companies the centre is on for first |
| "Nothing here yet" | what the area would answer, why it cannot, and the one step |

# The rest of the centre

The second half of the centre: the catalogue and one provider, the registers of events, matches,
questions and money, what is kept and who holds a right, which source is believed, what difference
may pass, the sources and accounts, and the settings of the centre. The four rules the first half
learned were used rather than found again: a reading every row shares is said once under the table,
a column of sentences becomes the note under its row's name, the usual state carries no word and no
colour, and a cell that is not printed is still read aloud.

## The catalogue of providers

**The question.** How many providers can I connect today, and which of them tells what I need?

**What leads.** How many are known here, and in one sentence how many of those can be connected
now. Beside it: how many are already read here, how many cannot be connected and how many come by
file instead.

**What moved.** Seven framed tables became one sheet with a part per area. Whether a connector is
proven said the same word on 51 of its 66 rows, so it is said once over the table and a provider
carries the word only where it differs. What it costs and why it cannot be connected were two
columns of sentences; they are the reading under the provider's name. The kinds of data a provider
tells were a column that ran to five names; it names two and counts the rest.

**What it cost.** 5,114px to 4,890px at 1440. The page is 66 providers and each must be visible, so
most of what is left is the rows themselves; see the findings for what the server would have to
offer before it can be shorter.

## One provider

**The question.** What can this one tell me, and can I connect it?

**What leads.** How many kinds of data it tells, and whether it can be connected at all.

**What moved.** Seven boxes of one size became one sheet whose parts follow the order the way to
connect it is walked: what you already have of it, what it tells, what it will not tell, what it
asks of you, and the form that begins it. How a kind of data comes, and how far back, is said once
where nearly every kind agrees.

## What is kept, and for how long

**The question.** How long does this company hold what its providers sent?

**What leads.** The statement, not a figure: *without end*, under the finding that all 32 kinds
keep the usual time and none was shortened.

**What moved.** How long, and whose choice it was, were two columns saying the same two words on
every row. Both are one line under the table; the register is the kinds of data and the one act.

## Who holds which right

**The question.** Which of us may do what the providers allow?

**What leads.** How many people hold a right here, and that 20 of 26 rights are held by the same
set of them.

**What moved.** The people were a column of the same four names 20 times; the set is said once and a
right names people only where it differs. What a right means was a column of sentences and is now
the reading under the right's name.

## What an event sets off

**The question.** Does anything here depart from what the centre does by itself?

**What leads.** How many kinds of event there are, and that all 24 follow the usual way.

**What moved.** What follows an event was a block of lines per row and is one line. Whose choice it
is said "as usual" on every row; said once.

## The register of events

**The question.** Is anything wrong, and does anything wait for a hand?

**What leads.** The two health lines stand side by side rather than stacked, so the filter bar and
the first rows are in the first screen.

**What moved.** Severity and what it set off repeated one word down the whole register; both are
said once and a row carries a chip only where it is not the usual one. The filter bar keeps type,
severity and what followed in sight and puts source and dates behind "other choices". Facts about a
row share one line instead of one line each.

## The questions waiting

**The question.** Does anything contradict anything, and did a source change under us?

**What leads.** How many things wait for somebody to look at them, of both kinds together.

**What moved.** What to do about a change at a source is one sentence for every change; it is the
part's own line rather than a paragraph under each row. The half with nothing in it is one line, not
a panel, so the half that has something is in the first screen.

## Which source is believed

**The question.** When two sources disagree about a figure, which one do we take?

**What leads.** How many figures are told of, with how many approved beside it.

**What moved.** Where a figure stands said the same word on nearly every row; said once. The act
that repeats on every row is quiet, not a second button beside the first.

## What difference may pass

**The question.** How much may pass without anybody deciding?

**What leads.** The statement *the smallest coin*, under the finding that no amount is approved for
any of the nine kinds.

**What moved.** What may pass and who approved it said the same two things on nearly every row; both
are one line under the table. What waits for a second person stands first, where what waits stands.

## Following the money

**The question.** How much of our money hangs together with something else?

**What leads.** The count of records — counts may be added across currencies where the amounts
beside them may not, and nothing is converted.

**What moved.** The page opened on an empty search box, which asked the reader a question instead of
telling them one. The box is the first part of the sheet under the finding. "Nothing" in the column
of what cannot be tied is said once.

## The matches

**The question.** How many questions wait, and which of them is worth most?

**What leads.** How many wait, and what each one is.

**What moved.** How sure the machine is said the same word in the same colour on every question;
said once above the register. The line about their order stands with the register rather than under
it, and the cards are parts of one sheet instead of a box of their own.

## A source and an account

**The question.** What is read of this, and how far has it come?

**What moved.** How far each kind of data has come was a chip on every one of them, all saying the
same word in the same colour; said once. The bar of days is drawn in ink rather than in green:
solid is what came through, and the gap keeps its colour, which is the news. A source's three boxes,
and an account's one box per source, became one sheet with a part each.

## The Control Room alone, mended

The order of 28 December arrived while this half was being built. Of the three things that go, this
half had made one: **a heading that states the finding**. Ten pages led with the sentence as the
headline of the panel — the catalogue, one provider, what is kept, who holds a right, what an event
sets off, the questions, which source is believed, what difference may pass, the money and the
matches. All ten are mended: the panel is named for what it holds in two or three words, the figure
under the name leads, and the sentence stands under the figure as a reading in `text-3`. No heading
here is a sentence and none carries a figure.

Ten of them were first mended page by page — each stopped passing `finding` and wrote the sentence
into the `#change` slot with a rule of its own, one engineer calling the class `.reads` and another
`.reading`. `layout/LeadArea` now does it itself, so every one of those pages passes `finding` again
and holds no rule for it. The two readings that stand under a **row's** name inside a table are a
different thing and stay — they are `class="says"` now, so that one name does not mean two things.

No surface of this half draws a flow, and it never did.

The ruling inside a register came from the product's one table, `components/DataTable.vue`, which
this half did not author. That table is mended: no rule between two rows, one hairline under the
head, and the room above and below a row plainly greater than the room between its own two lines.
Three lists of this half ruled their own rows and are mended with it — the matches
(`components/enterprise/links/MatchRow.vue`), the streams of a source or an account
(`connect/StreamList.vue`) and the ties of a case (`ties/TieList.vue`). A match is several lines
tall, so it took `--space-5` above and below rather than `--space-4` to stand clear without a rule.

**Still ruled, on pages this half does not own.** `hub/DoorList.vue:78`, `blocks/LeadsBlock.vue:27`,
`files/FileShape.vue:142,150`, `terms/OnePeriod.vue:54`, `whatif/AskTheBusiness.vue:181`,
`whatif/KeptScenarios.vue:59`, `whatif/LeverRows.vue:59` and `blocks/FoundBlock.vue:41` all draw a
hairline between two rows, on the old `--border` token. Those pages were not redesigned in this
pass; whoever takes them should take the rules with them.

## What moved where

| It was | It is |
|---|---|
| a headline that stated the finding, on ten pages | the panel's name, the figure, the reading under it |
| seven framed tables of providers | one sheet, a part per area |
| "Proven" on 51 of 66 providers | one line over the table; the word only where it differs |
| what a provider costs, a column | the reading under its name |
| a column of five dataset names | two named and the rest counted |
| "Without end" and "as usual" on 32 rows | two readings in one line under the table |
| the same four holders on 20 of 26 rights | the set said once; people named only where they differ |
| severity and what followed, one word per row | said once; a chip only where a row differs |
| two health lines stacked over the filter bar | side by side, so the register is in the first screen |
| what to do about a drift, under every row | the part's own line |
| an empty half of a page as a panel | one line |
| "The smallest coin" and "Not set" on every row | two lines under the table |
| the money page opening on a search box | the finding first, the box under it |
| "Likely" on every question of the register | said once above it |
| a full green bar and a green chip per stream | ink for what came through; the state said once |
| a state chip on six of eight companies | said once; a chip only where one differs |
| "Nothing of them" on three of four kinds | one line under the table |
