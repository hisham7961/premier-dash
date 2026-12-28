# The connectivity centre

Said before each surface is built: what question it answers, what leads it, what moves, and why.
Where the order was already right it stays, and the line says why. Everything a surface said or
did is still there or moved on purpose; the moves are written down under "What moved where".

This centre is the newest part of the product and its pages were built last, so **its order is
mostly right**: the server itself puts what wants a hand before what merely is. What was wrong
was the form — a band of equal boxes where a statement belonged, a paragraph of prose standing
between the reader and the first figure, and registers that printed the same word on every row.

Its character (`SYSTEM.md`): flows between systems, what is reconciled; bands and matrices. Its
one rule above the others: **a centre that is off or empty must say what it would show and what
the next act is.** A reader comes here to find out whether connecting anything is worth it.

## The shape every area shares

Nine areas are one page, `pages/enterprise/AreaPage.vue`, whose content is a set of views the
server names, each of blocks the server names. Order and content are the server's. So the work
is in the shell and in the blocks, and it lands on every area at once.

### `ViewPage` — the shell of a view

**The question.** What is this view asked, how far can its answer be believed, and what are its
parts?

**What leads.** The first part the server gives, and beside it the second where both are short.

**What moves.**

- The **paragraph about the view** was a block of prose above the first figure, pushing every
  answer out of the first screen. It becomes one `ui/NoteLine` — one line, the rest a press
  away — and stands with the choices rather than over them.
- The **state of the data** was a wide bar between the title and the figures. It goes to its own
  place in the command bar through `frame/InBar`, as on every other page of the product: a word,
  and beside it how many things there are to know, which is what decides whether anybody opens
  it. What it rests on, how old it is, which sources answered, the gaps, what was left out and
  the method are the menu behind that word — every sentence kept.
- The **file and the regular file** stood over the first figure. Taking the answer away is a way
  out of the page, so they stand at its foot.
- The parts stood one to a row, so a view of five short parts filled three screens. **Two short
  neighbours now share a row**, read across and then down, in the server's order. A register, a
  drawing or a paged table keeps the full width and stands alone.

**What stays.** The order of the parts, which is the server's and is right. The question asked,
the days, the currency, the tax rule, what is withheld: said exactly as before.

### `FiguresBlock` — the figures of a view

**The question.** What are this view's figures, and which is the one?

**What leads.** The figure the server puts first, at page-figure size.

**What moves.** A band of equal bordered boxes becomes **one leading figure and a line for each
of the rest** — name, course, movement, figure, the figures aligned in one column at the end.
Nothing is dropped: the note, the drawing of its course, what it was before, how it changed and
where it opens are on every line. What is gained is a first figure instead of five, and a list
that can hold nine figures in the room four boxes took.

The order in the markup is name, figure, movement, course, so that whoever hears the page hears
"Contribution, 4.95%, up 0.51 points"; the grid puts them where the eye wants them.

### `TableBlock` — a register

**The question.** Which rows are these, and how do they differ?

**What leads.** The names of the rows, in the server's order.

**What moves.** Three rules, all of them about saying a thing once (`lib/sameForAll.js`):

- **A column every row agrees on leaves the grid** and is said once under the table: "Read at:
  21 Dec 2026, 03:00, on every row here." A column most rows agree on stays, and only the rows
  that differ print theirs: "State: Paid, where a row does not say otherwise." The naming column
  never leaves, nor does the column the rows are sorted by. A cell that does not print still
  carries its value for whoever hears the page, so no row is heard with a hole in it.
- **A sentence is not a column.** Where the cells of a column of words average more than a line,
  the column leaves the grid and its text becomes a note under the name of its row, one line
  with the rest behind "more". A column the server marks as a main one has to be a whole reading
  before it moves, since main columns are what the rows are told apart by.
- A reading under a name **never widens the table**: it keeps to the width a sentence wants, so
  a glossary of 25 readings cannot push its own sheet sideways.

**What stays.** Every figure keeps its column: an amount is read against the amounts beside it,
and a sum below it must have one. Paging, sorting, the total row, what a figure rests on and
what is not known are untouched.

## The pages

### `/enterprise` — the tower

**The question.** What wants a hand now, and how well is it known?

**What leads.** What wants a hand: the server's own first block, and it is right.

**What moves.** The form, not the order. "Why it is here" was a column restating the three
columns beside it; it becomes the note under each matter's name. "Who has it" said "Nobody yet"
on six of seven rows and is now said once under the table. Seven rows of seven were coloured;
now only what is not the usual state carries a word, so the eye lands on the one row that
differs. "What the centre covers" repeated the row of areas with a chip saying "Open" on each:
`ready` is the usual state of an area and is said by the area answering, so the chips go and the
areas that are **empty or closed rank first**. "Companies in the centre" led with six rows of
"off"; the companies the centre is on for now come first.

**What stays.** The block order. Every alert, every decision that waits, every area, every
company, every figure and every link.

### `/enterprise/integrations` — the integration centre

**The question.** What is connected, is it read well, and what is waiting for me?

**What leads.** How many sources are read well, out of how many; beside it, the three that want
a hand, each with what is wrong and the next step.

**What moves.** The band of five equal tiles becomes the leading figure and its lines. Of the
register's six columns, four said the same thing on nearly every row (area, what is missing,
when it starts, how far it is complete) and are now four lines under the table. "Stop reading"
was unanchored at the foot; it stands in the sheet it belongs to.

**What stays.** Every source, its state, its account, its company, its reading window and all
its acts.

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

**The question.** Which source is believed, where do two disagree, and where does a figure come
from?

**What leads.** The glossary of every figure of the centre.

**What moves.** Twenty-five definitions, each with a meaning of about 180 letters and a formula
of about 150, were five columns of wrapped prose, ten screens long. The meaning and the formula
become the reading under each name, one line with the rest a press away; what the figure is
counted by and what it is of stay as columns. The page is **2,355px where it was 10,469px**,
with nothing lost.

### `/enterprise/marketing`, `/treasury`, `/commerce`, `/supply`, `/technology`, `/excellence`

**The question.** Each is the server's own and is said at the head of its page.

**What leads.** The figures of the first view, and beside them what the view warns of.

**What moves.** Nothing of their own: they take the shell and the blocks, and that is the point
of doing the work there. Marketing gains the most — its warnings now stand beside its figures
instead of above them, so the first screen both answers and warns.

**What stays.** Their order, their drawings, their currencies and their estimates. The treasury
accounts page keeps the order `finance.md` already found right for it.

### An area with nothing in it

**The question.** Is it worth connecting anything here?

**What leads.** What the area would answer.

**What moves.** "Nothing here yet" alone tells a reader nothing about whether to act. The state
now says **what the area would answer** — the server's own sentence for it — then why it cannot
answer for each company it is true of, each on its own line, and then the one step that changes
it, which where this is the place systems are connected is connecting one, and not a way back to
the page the reader is already on. The area's sentence is said once, by the state that explains
why, and not twice 150px apart.

### A page that is not the reader's

**The question.** Why can I not see this, and who can give it to me?

**What stays.** All of it. It names the permission, names who can give it, keeps the address and
offers a way out. Its form is the product's shared state block, not this centre's; what is wrong
with it is written in the findings, not changed here.

## What moved where

| It was | It is |
|---|---|
| the view's paragraph, above the first figure | one line with the choices, the rest behind "more" |
| the coverage bar, between title and figures | the state of the data in the command bar, with what it rests on behind it |
| the file buttons, over the first figure | the foot of the view |
| each part of a view on its own row | two short parts to a row, in the server's order |
| a band of equal figure boxes | one leading figure and a line for each of the rest |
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

## The settings of the centre

**The question.** Is the centre on, and for which companies?

**What moved.** Where nearly every company stands is said once over the table, so a chip beside a
company means that company is not like the rest. What is set on its own pages and what is set
elsewhere were two boxes under the switch; they are the later parts of one sheet.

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
