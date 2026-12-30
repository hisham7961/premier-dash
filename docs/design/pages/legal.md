# Law and compliance

How a page of this centre is built, and what its front rooms answer now. A person who opens the law asks one of three
things: **what binds me next, what is wrong, and what does the paper say.** So the centre leads with the weight of a
date and with what is said beside a clause. It is drawn in panels and in days on a calendar; it has no gauge, no score
drawn as a dial, and no ruled paper.

The parts are in `components/legal/` unless a folder is named. Look here before drawing anything: what is missing in
this list was not needed by the first eighteen pages.

## The six kinds of page

### 1. A register: many of one thing, narrowed and opened

```vue
<LegalPage :title :subtitle entity>
  <DayLead … />   or   <LeadArea … />          the one answer, where the list has one
  <LegalRegister :list="list" :noun :nothing :exception :lenses report="…">
    <template #acts>…</template>
    <template #bar><FilterBar>…</FilterBar></template>
    <template #default="{ rows }"><DataTable … /><ListNotes :notes="[...usual, ...same]" /></template>
  </LegalRegister>
</LegalPage>
```

- **What leads.** `DayLead` where the list is read for its next day (cases, the calendar): the day as a figure, how far
  off it is, what is due on it. `layout/LeadArea` where it is read for a sum or a share (risks, the state of the law). A
  list that is itself the work (the inbox, requests) has no figure over it: the register's own head is enough.
- **What is confirmed wrong stands on the signal**, beside the leading figure (`ConfirmedFindings`, `CriticalBreaches`)
  or in the register's head (`:exception`), and never both. Over a share or a sum it is read first: `beside-first` on
  `LeadArea` puts it before the figure for whoever hears the page, and above it on a phone. While something stands on the signal, the page's own act is
  `secondary`. Where nothing is wrong the one act is `primary`.
- **`LegalRegister`** draws the count, the exception, the lenses, the bar, the rows, the pager and the way to the report.
  It takes what `useLegalList` gives. A list over every company (`useAcrossEntities`) uses `layout/Register` itself.
- **Lenses** are the two to five narrowings worth a press, the opening first. A menu that only repeats a lens is left out.
  Everything asked for rarely stands behind the button of `FilterBar` (`#more`, `:hidden`), and
  `:clear` gives the bar the one press that lets go of all of it.
- **The row.** First column `NameCell`: the name, which opens the row, and one quiet line under it for what tells two of
  the same name apart. Then what differs. Last the day (`DueDay`) or the figure, at the end edge;
  in a table of five columns the day comes second, so that a tablet does not leave it outside the window.
  `figure: true` on that column keeps it beside the name when the row folds on a phone.
- **What every row agrees on is not a column.** `useQuietColumns` takes such a column out and says it in a line under the
  rows, and with `usual` it also empties the cells of a value most rows share; `useUsualState` does the same for a state. A page of several short lists provides `USUAL_OF_THE_PAGE` with `usualOfAll(rows)`, says that state once at its foot, and every list under it leaves it off its rows.
  A reason two rows give is said once with the state it belongs to. A row in the colour of danger always keeps its word.
- **Companies with nothing** of what a table counts are named together under it (`NoneIn`); a table a company
  (`EachCompany`) does this by itself.

### 2. A record: one thing, read and acted on

```vue
<LegalPage :title="name" :record="t('…')" :under :figure-label whose>
  <template #figure><DueDay :on /></template>     the day, or the amount, that decides
  <template #standing>…</template>                where it stands and why, in one line
  <template #actions>…</template>
  <RecordState :resource>
    <Sheet>
      <template #margin><FactList :facts /></template>
      <SheetPart :title>…</SheetPart>
    </Sheet>
  </RecordState>
</LegalPage>
```

- **A record opens with one piece.** `RecordLead` inside `LegalPage record` draws the head with the name and kind of the page, the
  answer (`metric` or `statement`), one drawing of its days or stations, and on its corner (`#standing`) the next step or nothing.
  The name is then not said over the page again. The particulars stand at the side, what was read or exchanged in the wide column.
- **The company of a record does not change under it.** A page of a record asks through `useRecordResource` (or `useRecordOwner`);
  whoever chooses another company beside it comes to the register of that company, not to "not found".
- **One sheet, not a stack of boxes.** The parts come in the order of the questions: what it is, what was decided, what
  has to be done about it, what shows it, what rule it rests on, and last its history (`RecordTrail`).
- A part of a record that belongs to it alone draws its own `SheetPart`, so the page is a list of parts.
- A table within a part is `flush`. A short part whose name fits beside it is `beside`.
- The facts nobody decides by stand in the margin (`FactList`), and drop under the sheet in a narrow place.
- A record whose first answer is a standing and not a figure (a review, a run of the officer) opens with that word at the size of a figure on a `Tile` of its hue
  over the sheet, and what it could not find out is the first part under it.

### 3. A paper to be read

`ReadList` with a `ReadRow` a clause. The clause has the wide column and is set to be read; before it stands what it was
read as, how sure anybody is, and what may be done. In a narrow place the saying comes first and the clause under it.
What a paper is about, its versions and its marks are parts of the same sheet. Words of a person are quoted with
`QuoteText` or a `q`; words of the platform never are.

### 4. A dated obligation

A day is never a column of dates alone. `DueDay` prints the day with its year and how far off it is; it is coloured when it is close
and again when it has passed and is still open (`over` for what is finished, `left` where the server counted the days
itself). In a register it is the last cell, in a record it is the figure of the head, over a list it is `DayLead`.
Where no day is known the slot says so in words. Many days together are an agenda with its months in the margin
(`calendar/AgendaDays`, `calendar/MonthsAhead`).

### 5. A form

- `PlainForm` for a page that is a form, `ActForm` for a dialog that is one, `FormFields` for the fields of either. A page
  passes the fields as a list, in the order somebody thinks: what it is, whose, when, how much.
- **The few that decide come first.** A long form folds the fields nobody has to fill behind one line that names them; `rest: true` sends a field there and `rest: false` keeps it in sight. A fold with something filled in it, or wrong in it, stands open.
- What is wrong is said at its field. What will happen is said beside the button and not in a paragraph over the form.
- `RowsField` holds rows that repeat, `PickField` and `PickSeveral` a record looked up, `UiField` with a control the rest.

### 6. A dialog

- `ActDialog` for one act with a question before it, `ActForm` where the act needs words, `ApprovalDialog` for a
  decision, `LegalDialog` for something read. All stand on one window.
- The title is the act. The effect is one line beside the button (`body` of `ActDialog`), so that both are read together.
- An act that cannot be taken back has `danger`, and only such an act has it.
- A request shows what is being approved before who asked for it (`RequestSummary`).

## What to use for what

| Need | Part |
|---|---|
| The page and its head | `LegalPage` (`record` for a record), `LegalNav` round it, `LegalTrail` within it |
| The day that comes next, over a list | `DayLead` |
| A figure over a list, with what it is made of | `layout/LeadArea`; its facts take `to` and `tone` |
| A standing in words over a page | `Tile` in the hue of the standing |
| A list with a count, lenses and a bar | `LegalRegister`, `FilterBar`; over every company `layout/Register` |
| The first cell of a row | `NameCell` |
| The papers something rests on | `compliance/EvidenceList`; no ground and no line of their own |
| A small table of figures with why one is missing | `scenario/FigureTable`; it stands on the ground of its part |
| A day anywhere | `DueDay`; the distance alone `DaysAway` |
| Things done or read one by one | `RowList` (`bare` within a sheet), `DatedRecords`, `FindingRows` |
| Rows that open where they stand | `OpeningRows`, `FoldedPart`, `compliance/FoldedRow` |
| Facts of a record | `FactList` in the margin of the sheet |
| A clause and what is said beside it | `ReadList`, `ReadRow`, `QuoteText` |
| Rates and rules in force | `LegalBasis` |
| A record that is on its way, missing or closed to the reader | `RecordState`, `ResourceState` |
| Nothing here yet, and what to do first | `NothingYet` in a page, `StateBlock` in a list |
| What is said once under a list | `ListNotes`, `useUsualState`, `useQuietColumns`, `NoneIn` |
| Every company with its own counts | `EachCompany` |
| Work about a record | `work/WorkOn`, `work/HandOver` |
| Work by the day it is due | `work/DueGroups` with `work/WorkRow` |
| What happened to a record | `RecordTrail` |
| Who came into a room and who saw which paper | `rooms/WhoSaw`: a paper a line, a guest a column; a list by paper on a phone |
| The open work of a company, with the step it waits at | `entity/CaseSection` with `leads` |
| A period | `PeriodPicker` |

## Held to on every page

- The signal colour is used once in a screen: for the exception, or for the one act.
- A heading names its part in two or three words. It carries no figure and states no finding.
- No line between two rows and no box in a box. Room holds rows apart; one hairline may stand under the head of a table.
- An empty cell is empty. A state that is usual has no word and no colour.
- A sentence stands under a name, not in a column.
- At 375 the page is laid out for that width: the count and the exception side by side, the lenses in a row that is drawn
  along, a row folded to name, line and day. Every press is 44 high.

## What the front rooms answer now

| Page | Its question | What leads now | What moved where |
|---|---|---|---|
| `/legal` the tower | Does the law stand well with us today, and where does it not? | The share of duties shown to be met, with the duties by standing beside it; on the signal, what is confirmed wrong | What waits for the reader and what is pressing among the companies are two panels side by side. Shares, amounts, work and what nobody measured are parts of one sheet. Companies that owe nothing are named under the table |
| `/legal/status` | Which duties are shown to be met, and which are not? | The share met, each standing a press away; confirmed breaches on the signal | The days are lenses. Who holds a duty and what it rests on are said once where nearly all say the same, and so is a reason that three duties share. Missing pieces, earlier periods and subjects without a rule are one sheet |
| `/legal/status/:duty` | When is this due, and what shows that it was met? | Its day, and its standing with the reason | Evidence comes first in the sheet, then who does it, whether it applies, somebody's judgement and how it came to stand so. What the date was worked out from is the margin |
| `/legal/calendar` | What binds us next, and what passed with nothing done? | The next date with the weight of a figure; on the signal, how many passed | How far off a day is stands with the day, once for all that falls on it. The months are the margin of the agenda, each day darker the more falls on it, and are drawn along by a finger on a phone |
| `/legal/inbox` | What do I do first? | The list itself, the late first, with their number on the signal | When it is due is a row of lenses; state and company are behind the button. How far along most of it is stands once under the list |
| `/legal/inbox/everybody` | Who has the work, and what has nobody? | The list; on the signal, what nobody has | Nobody, late, next and stopped are lenses |
| `/legal/approvals` | What waits for my decision? | The requests that are the reader's, counted on the signal | The states are lenses. Only a request that is the reader's to decide has a button; any other opens by its name |
| `/legal/approvals/outside` | What was approved and is still to be done outside? | How many wait to be done, with what waits for a word and what ran out beside it | What is open, done, tried and possible are parts of one sheet |
| `/legal/workspace` | What do I want to ask about this company? | The question and its answers | What was asked before stands beside it and not under it; a new question is the act of the panel |
| `/legal/workspace/reviews` | What did the last review conclude? | The register, the conclusion beside each day | Why it was made stands under its day. An ended review has no word |
| `/legal/workspace/reviews/:review` | What does it conclude, and what could it not find out? | The conclusion in words | What it could not find out and what it found open come before the steps. When, by whom and over which days are the margin |
| `/legal/workspace/history` | What happened to this company, and when? | The days, latest first | What kind of thing it was stands under its name; who and how it stands are columns only where they differ |
| `/legal/officer` | Does it work for us by itself, and on whose word? | Whether it has leave, and until when | What it put forward, what it did, and one sheet for what it may do alone and what takes a person |
| `/legal/officer/runs/:run` | What did this run leave behind, and what could it not do? | How it ended | What could not be done comes before the steps; the facts of the run are the margin |
| `/legal/risks` | What could this cost us, and what is confirmed? | The penalties that could be imposed, from the least to the most; on the signal, what is grave and confirmed | How grave against how likely is a panel of cells that narrow the list. Of penalties only one of which can fall, both are named beside it. Late is a lens |
| `/legal/risks/:risk` | How much, by when, and what is being done? | The amount, with its day under it | One sheet: what is wrong, the fine, the work, what shows it, the rule, the closing, the history |
| `/legal/cases` | Which hearing or answer comes next? | The next day of any case | Stage and who is responsible are the only columns between the name and the day |
| `/legal/cases/:case` | Where does it stand, and what comes next? | The next day, over what was decided | What was decided comes before what it is about; claims, papers, costs and hearings are parts of one sheet |

## What the pages of taxes and filings answer now

| Page | Its question | What leads now | What moved where |
|---|---|---|---|
| `/legal/tax-position` | What does this period owe, by the books and by the rules, and what is not known? | The net tax on record, or the estimate of the rules where the books recorded none, over two bars on one scale with the gap open between them; on the signal, what is missing | The figures of the books and of the rules were two rows of one weight; they are one drawing now. The rates in force are the margin of the sales by kind. Sales taxed abroad and registrations abroad stand side by side, by country. Reports that cannot be shown are named together with the reason once. A company that is not on Odoo has its sentence and its two ways in place of figures nobody has. The kinds of sale stand under their rate, each a line with its size, and what all under one rate share is said once beside it |
| `/legal/tax-position/reconciliation` | By how much do the books and the rules differ, and what makes the difference? | The difference, over the way from what the books hold to what the rules come to; what is still owed rises into its foot | The table of six measures in five columns is gone. The liability, what was paid and what is still owed are pieces of the first window; the other measures have both sides as bars on one scale, the difference at the end of the row. With one side missing there is no difference, so the figure of the books leads with the reason under it. The net tax has a piece of its own only where there is a difference to it |
| `/legal/tax-position/workings` | How was this tax worked out, and may I hold on to it as it stands? | The result over the steps that make it, or over so many of a hundred where one rate does it all; keeping it is the act on the signal | The statement of equal lines became parts with their total at the head and their steps by size, each with what it was charged on, its rate and the records read. Which tax and where are choices of the command bar. The workings that were kept stand in the first window. Converted amounts stand in the step that converted them, and the rules are the margin. A total that is not known is said so in the place of the figure, over a drawing of what is settled and what holds it up |
| `/legal/tax-position/workings/:working` | What did we work out then, and does it still come out the same? | The figure it was kept with, and beside it whether its own steps still come to it | The answer of doing it again was a small line under the figure and is a piece of its own now, coral where it differs. The workpaper is the act on the signal with what it is for. The rest is the paper of the page before |
| `/legal/tax-position/alternatives` | What may I choose between, what is each worth, and what is missing before I may? | How many reliefs wait for a review, with a row of pieces for each: what its rule reads, full where the record holds it and empty where not; on the signal the conditions no record shows | What a relief takes off is the large figure of its piece, solid where the record holds and hatched where it only would. The conditions carry the mark of the record. What the reliefs rest on came up from the notes at the foot to the first window |
| `/legal/other-taxes` | Which other taxes are there, what does the one we can work out come to, and what do the others lack? | The withholding of the period over the rate it was taken at; on the signal, what waits for a word from somebody here or which suppliers were left out | Five tables of rates under one another became pieces, each with the reason it has no figure and its rates large. A tax that waits for the reader stands on the signal and is not listed again. The way to the sales tax and to the ledger stands beside the lead where nothing waits |
| `/legal/other-taxes/withholding` | What do I hold back from suppliers abroad, from whom, and may one of them claim less? | The tax to hold back, on one scale with what was billed and what the documents took off already; on the signal, the first supplier whose treaty nobody has asked about | The table with six remarks in every row became a list with the document beside it: whom it is from and what is held back in the row, the rate, the amount, the reason and the question of the treaty in the reading. How many documents stand where is a piece of the first window |
| `/legal/tax-ledger` | What do I owe, to whom, by which day, and what has been paid of it? | What is left of the tax whose day comes first, over what is due and what was paid of it; its day on the signal, with the payment to record; what being late could cost in coral | Six sections under one another became one list with the tax beside it: its payments, what changed it, what was asked back and what being late could cost are read under the tax they are of, and what nobody recorded takes no room. What belongs to a tax without a row stands by itself under the list. Over every company the one whose day comes first leads. There the lead is that day, and each company has its taxes under its name, those without a day or an amount in one line. Where the tax that leads has no day, the next day on record stands beside it with the name of its tax |
| `/legal/tax-ledger/credits` | Which credits, provisions and losses count now, which wait for somebody, and what does each rest on? | What the register comes to, with every entry on one scale: solid where it counts, hatched where it waits; for the results, the way from each loss through what every year used of it to what is left; on the signal the entry that waits for approval | Three lists by standing became one, with the entry beside it, its reason, its proof and its acts. The choice of the tax a schedule is about went into the bar of the page. A register with nothing in it says so once and offers the first entry. How many count and how many wait is a row of marks |
| `/legal/tax-registrations` | Where is the company registered for tax, under which number, and does Odoo hold the same? | Each registration as a plate with its number large; on the signal, what does not agree with Odoo | The rows of sentences became plates, the comparison with Odoo went from the foot of the page onto the signal, and in force has no word because it is the usual. The counts of places and of differences lead the block of the record |
| `/legal/tax-registrations/standing` | Where may the company owe tax or be resident, and which of it has an adviser concluded? | The countries with a mark for each question: solid once concluded, hatched where a rule indicates it, open where none does; on the signal, the question the reader can take further | Long blocks country under country became a list with the answer beside it. The marks open their question |
| `/legal/tax-registrations/matters` | Which tax matters do our approved rules answer, and which does nobody answer? | A band of all matters by where they stand, over how many each part has; on the signal, what cannot be answered because a record is missing | Five long lists became one board in columns that is seen at once. Pressing a part of the band keeps its matters and lets the others step back. The forms stand in the same columns |
| `/legal/thresholds` | How near is the company to a limit at which it has to register, and by which day? | The nearest limit as the way gone towards it, solid up to where the business stands and hatched where some of it is not known; on the signal, how it stands and the way to the duty | The other limits left their table and stand on the same drawing, a row each with its figure, its limit and why it was or was not compared. The days that hang on the limit stand with it |
| `/legal/tax` | What did we say about each company’s tax, and which taxes has nobody decided about? | How the company is registered, over the lines of its return with the taxes that fall on each; on the signal, the taxes with no line, or the registration nobody has stated | The company is chosen in the bar of the page. What is on record about its tax became figures in the first window, and the declaration stands beside the taxes it is about. The act that changes what was said stands where the question is asked |
| `/legal/filings` | Which return has to be handed in next, by which day, and how far has each one come? | The day of the next return over the five steps it has to take; on the signal, how far away the day is and the way into it | How many stand where became the block of the record. In the register the same five steps are marks before the word of each return |
| `/legal/filings/:filing` | Is this return ready, what is missing, and what was handed in and answered? | How it stands over the steps it took, with who took each and when; on the signal, its day and the one thing to do next, and once it was handed in the number the authority gave it | What it still needs stands beside the form instead of above it. The facts of the return left the head for a block of their own |
| `/legal/filings/adjustments` | What makes the taxed profit differ from the books, by how much, and what is not settled? | Whether everything is settled, over the books as a post with what is put back on one side of it and what is left out on the other, hatched where it is not settled; on the signal, the first thing nobody has settled | The act that records one stands under its side of the drawing. The two lists of nothing are gone where nothing is recorded, and the other periods with adjustments are a block of their own |
| `/legal/filings/connections` | Which authority can this platform hand a filing to by itself, and what does the next one still need? | How many are connected, over every authority as a socket with a pin for each step taken; on the signal, the one that waits for its next step | The authorities with an address stand by themselves with where they are; the many without one are names under their place with the act that begins |
| `/legal/filings/reports` | Which paper can these books be printed as for an authority, and what is each of them worth? | The drafts of returns as sheets with a hatched band, because making one files nothing; the statements and the working papers beside them by name | Three lists under one another became one window. What people here put together stands under it |
| `/legal/filings/reports/:report` | What does this report say for its days, and may I take the file? | The days over the amounts by their size; on the signal, the file in the format it was made for | The file and its description for a program left the head for the signal. Where nothing is on record the lead says so and no empty table stands under it |
| `/legal/filings/forms` | Which version of an authority's form is for which periods, and may filings use it? | How many versions filings may use, over every version on the days it is for, hatched where nobody approved it; on the signal, the first that waits | The table of versions stands under the drawing, and the authorities are a block of their own. The authorities say by marks how many of their versions are in use |
| `/legal/filings/forms/:form` | May filings use this form, and what fills each of its boxes? | How it stands over the whole form as numbered boxes by what fills them, hatched where nothing does; on the signal, the periods it is for and the request to approve it | The facts left the head for the block of its authority |
| `/legal/filings/layouts/:layout` | What does the file this authority takes look like, and may documents be made in it? | How it stands over one line of the file as a strip, each place as long as the characters it takes; on the signal, the periods and the request to approve it | What the file looks like comes before the description that makes it |
| `/legal/filings/taxonomies` | Which version of a taxonomy is for which periods, and may documents be written in it? | How many versions filings may use, over every version on the days it is for; on the signal, the first that waits | The table of versions stands under the drawing. The authorities say by marks how many of their versions are in use |
| `/legal/filings/taxonomies/:taxonomy` | What does the authority call each of our figures, and may documents be written in it? | How it stands over the figures joined to the names they are reported under | The facts of the version left the head for the block of its authority |
| `/legal/cross-border/treaties` | With which countries is there a treaty in force on record, and which has nobody looked at? | How many, over a line from the country to each one it has a treaty with, hatched where the treaty is not in force, and the countries nobody looked at without a line; on the signal, the version that waits and its next step | The country it is seen from stands in the bar, and the list of pairs became the drawing |
| `/legal/cross-border/classifications` | Of what is sold, what has nobody said the kind of for tax and customs? | How many have a kind, over a dot for each thing sold, filled where somebody said what it is; on the signal, the first that waits with its act | The search and the choice of what is shown stand with the list they narrow. What nearly every row agrees on is said once under the list, and a phone has the act beside the name |
| `/legal/cross-border/transfer-pricing` | Which files on prices between related parties has nobody approved, and where do their results stand? | How many, over each file as the range that was found with a post at its own result; on the signal, the first draft | The act that draws up a file stands with the list of files |
| `/legal/cross-border/transfer-pricing/:id` | Where does this price stand in the range of others, and what keeps the file from being approved? | The result that was tested, large, over the range with a post where it stands; on the signal, how the file stands, what it lacks and the next step of its approval | The totals of what was sold and bought come before the documents, drawn by size. The conclusion is read under the result |

## What the pages of rules, of what keeps them and of what-if answer now

| Page | Its question | What leads now | What moved where |
|---|---|---|---|
| `/legal/rules` | Which law is in force where, and what is being written? | One sheet of subjects and places: every version in force stands where it belongs, what is not in force is hatched, and an empty place is a subject nobody recorded there. What is being prepared grips into it on lime with how many of its rules are ready. | The table of packs and the list of what is in hand are one sheet and one block; the days nearly all of them hold for are said once. |
| `/legal/jurisdictions` | For which places is any law held, and how much of it? | An atlas: each country with law is a piece with a ring of the subjects held for it and the places inside it; the fullest is the block of sky. | The table of places became the pieces of their countries. Places nobody wrote about are names, in their country or after all of them; how far most are supported is said once. |
| `/legal/jurisdictions/:place` | What does the law of this place consist of, and what is missing? | The seal of the place, a field for each subject, with what it is worth in words; beside it what nobody recorded. | The table of subjects and the table of all rules are one list whose rules open beside it, each rule a clause with what it says. What was looked for and what is drafted stand on one side, the authorities and what they publish on the other; pages that were not kept are folded with their number. |
| `/legal/rules/versions/:version` | What does this rule lay down and on whom, does it bind yet, and what keeps it from binding? | The rule as a clause: on whom it falls, a stem, what it lays down as the large figure; under it its standing, its days and the way to force as a bar of steps. On the signal the next step with its act; in force, the day it has held since; replaced, the version that holds now. | The list of eleven steps and five boxes of a sentence each became one clause and one sheet. The next step left the list for the signal. That a model wrote it is a block of its own. What it reads and its other versions are the margin; the whole way stands in the sheet as stations. |
| `/legal/sources` | Is the law being read where it is published, and what changed there that nobody has decided on? | How many sources were read in time, over a lane for each from its last reading to today with a post where the next was due. On the signal the texts that changed and wait. | The counts of states and the table of changes became the lanes and the block of what waits; a line of the lead narrows the list. What was found by itself and where it is looked for stay behind the tabs of the page as they were. |
| `/legal/sources/:source` | Is this source read in time, has it changed, and what of it is on record? | How its reading stands in words, over one lane of days with every reading under it. On the signal the change that waits; else what the source is. | Five boxes became a first window and one sheet: what waits is on the signal, what was settled a part of the sheet; last read and how often are the captions of the lane; what the source is stands on a block of sky with the act that corrects it. |
| `/legal/sources/changes/:change` | What does the text say now that it did not, what does that mean, and what do I decide? | The two texts as one paper: how much differs, then each passage with what went out struck and what came in marked. On the signal how the change is read and the act of this reader. | What it means was the third box down and is the signal now, its standing the largest word. Where it was found and with whom it lies is a block of sky. What to do about it comes first in the sheet, before whom it concerns. |
| `/legal/controls`, `/legal/technology` | What among what this company owes is past its day or comes soon, and in which area does something want a hand? | The days as one line with today on it, each date on a stem with its name. Beside it the count of what is past with each by name, and under that the next three to come. | The dates left their table for the line and two blocks. The areas left theirs: they stand under what is known of them, ranked by what wants a hand; "not known" is said once over its areas and hatched. What is asked is one line with a bar for each who asks. The tools are the margin. Over every company a table company by company leads, and what is asked stands under it by company. Without a date the first piece is one low line. |
| `/legal/controls/:module`, `/legal/technology/:module` | Does this area reach the company, and what in it is past its day or comes soon? | Whether it applies as one word with the sentence that decided it, over the days of the area as one line. Beside it what is past by name, or else what comes next. | The figures and tables of an area became its line of days and one sheet of registers. A panel that is the work of its area (names to decide, tests, runs, costs, a search) leads the page itself. |
| `/legal/simulator/compare/:scenarios` | Where do these scenarios differ, and what is the same whichever is chosen? | The lines on which they differ as one table, each scenario a column; under it on a block of sky every line that reads the same in all of them, said once. | The table listed every line, most of them the same twice. Only what differs lies side by side now; known for one and not for another counts as differing. Nothing is ranked. |

## What the pages of the companies, their papers and their contracts answer now

| Page | Its question | What leads now | What moved where |
|---|---|---|---|
| `/legal/entities` | Which companies do I have, and which of them has little on record? | How many stand, with a bar for what is on record of each; the company somebody began to enter stands on the signal, and the one only planned under it. | What is planned was a count among the counts of the companies that stand; it is counted with none of them, so it has a place of its own that says so. |
| `/legal/cross-border/entities` | Which of my companies owes what, and with which one do I begin? | Each company that has counts, with its four counts as dots; the one to begin with stands on the signal, and how the page is read beside it. | Companies nothing is known of took a column and a row of missing figures each; they are now named together once, so the table holds only companies with amounts. |
| `/legal/entities/:entity/:part?` | Who is this company, what runs out first, and what does its record lack? | What runs out first on a line of days; what the record lacks on the signal with its act; who owns it and who may sign beside. Each tab has a lead of its own: its particulars, who may sign and up to what, who owns it as one bar, what ends first among its licences, the year that runs as twelve months, the decisions that wait, and the open work of its life with the step that waits. | The record by part is one board in place of a box for each part. The books stand on one drawing of the year and a month opens by a press on it. The life of the company is led by its open work: how far it came with its way in the lead, the step it waits at beside it in coral where it is late, every step a row under them. |
| `/legal/entities/:entity/on/:day(\d{4}-\d{2}-\d{2})?` | Who was this company on that day? | Its standing on that day as a large word with its particulars and the span of its life with the day marked; who owned it and who could sign for it beside. | The day is chosen from the days something happened. Every list of the record of that day is short, so the state most of their rows share is said once at the foot of the page and stands on no row. |
| `/legal/entities/:entity/from-file/:holds(facts|evidence|duties)?` | What does a file have to say to be brought in, and what did this one say? | The choice of the file; beside it on sky what every row of it must carry, and where each of those applies. | What each kind of record needs stands in the row of that kind under one word, and the sentence about the first line stands under the list. |
| `/legal/entities/:entity/access` | Who can open this company, and whose leave runs out first? | How many are let in by name, on a line of days to the ends of their leave; the first leave to end stands on amber, and who reaches the company without a grant on violet. | Whoever was let in for a purpose or until a day is a row with both. Whoever was let in with neither is a name with the act that takes the leave back, under what such names share, said once; those the grant opens nothing for yet stand under that. |
| `/legal/cross-border/related-parties` | Who is related to us, what was done with each, and whom has nobody checked? | Each party with why it is one and what was sold, bought, received and paid with it as bands on one scale; those nobody checked stand on the signal, each with its act. | The lead was a count over dots with the parties as plates under it; the parties are the answer and now stand in it, and a party is confirmed where it is named as not checked. |
| `/legal/cross-border/related-parties/:id` | Do our books and theirs agree about this party? | One head: the party, how many entries do not agree, and the two accounts against each other; who declared the relationship on its corner with the act. | The party was named in a sentence over the page; its name now heads the piece that compares the books, and what is on record of it stands beside its dealings. |
| `/legal/documents` | Which papers does the company keep, and what do they want of me? | The count of papers with a dot for each, and what they want beside it: to check, ending, ended and held, each a way on where it holds something; what has ended stands in coral. | A count of none is not offered as a way on: the views that hold nothing are named in one line under the list. The kind is chosen in the bar, and the other choices are behind one button. |
| `/legal/documents/:document` | What is this paper, does it still hold, and is something in it unchecked? | One head: the paper, the days it still runs on its span, or the day it was issued where it has no end; what waits to be checked on its corner. | Its name, its standing and its particulars were three pieces in a row; the first two are one, and the particulars stand beside what was read from the file. |
| `/legal/governance/:act` | What was decided, from when, and is it proven? | One head: the decision with its kind, the day it takes effect and how it stands; the papers and the decisions near it in the row under it. | The name, the day and the standing were read in three places; one piece holds them, and what the decision changed follows at once. |
| `/legal/correspondence/:letter` | How long do we have to answer, and what is the next step? | One head: the letter, the days left to answer on the span from arrival to the answer day, and the sentence that sets the day; the next step on its corner. | The name stood over the page and the days in a piece under it; one piece now says which letter it is and what it wants, and its papers and the exchange follow in the wide column. |
| `/legal/correspondence` | Which letters wait for an answer, and which is late? | The days late on the next answer with a line of the answer days ahead; how many are not answered stands on the signal, and what else is late, due soon or without a day beside it. | The letters are a list under one bar; what can be added to a new letter stands behind one line that names it. |
| `/legal/cross-border/agreements` | Which agreements between related parties lack something? | How many agreements lack something, with a bar for each thing that is lacking; the one that lacks most stands on the signal. | Each agreement is a plate with its terms and what it lacks. Where none is on record the page says so in one line with the act that records one. |
| `/legal/cross-border/agreements/:id` | What did this agreement come to, and does its file hold? | One head: the agreement and what it came to in the period, or how its file stands where nothing can be worked out; what it lacks on its corner. | The state of the file led with the amount on a block beside it; what a reader opens an agreement for is the amount, so it is said first, and the terms are a paper at the side. |
| `/legal/documents/contracts` | Which contracts are being written, and what holds each of them back? | Each draft on its own way of three steps, written, approved, signed, with what is still open under it; whatever waits for approval stands on the signal beside. | Drafts and templates were two lists of the same rows; now a draft is read by how far it came, and the templates it begins from stand beside, quieter. |
| `/legal/documents/contracts/:text` | How far did this text get, and what does it wait for? | One head: the text, the steps it went through as stations, and who brought it there; the next step on its corner. | What the text belongs to took the place of a missing step on the signal; it has a paper of its own at the side, and the corner holds a step or is not there. |
| `/legal/documents/:document/redacted-copy` | Which words leave the paper, and how will the copy read? | The words read from the document as the copy will read them, with what is taken out; beside it the choice of what to take out and the making of the copy. | What a redacted copy is and is not stands as a sheet under the form. |
| `/legal/data-room` | Which rooms are there, for whom, and until when? | Every room on one line of days, hatched while it waits for agreement; what waits for agreement stands on the signal and what is open now beside it. | A room is opened from its line. |
| `/legal/data-room/:room` | Is the room open, for how long, and who came in? | One head: the room, whether it is open and the days left on its span; its corner holds whoever has to agree, or the release, or who came in. | The span, the state and the next step were three pieces, and the first and last day were also said among the particulars; each is said once. |
| `/legal/onboarding` | How do I enter a company, and which one is not finished? | Where the company stands today, one of three; what that choice asks for next stands beside it, and the company left unfinished in one line above with its way on. | The three choices ran over the whole width and the form began under the window; the choice and what follows from it are now read together. |
| `/legal/onboarding/:entity/:step?` | Which part am I at, and what does it still lack? | The part that is open by its name, with its place among the parts and the marks of how far each came; the next step stands on the signal. | The parts stand as a rail beside the sheet, and what the part still lacks is a sheet under its records. |
| `/legal/settings` | Which decisions take two people, how often is each subject looked at, and which parts are on? | How many kinds of decision take two people, with a dot for each; the parts that are on stand on teal and how often the subjects are looked at on sky. | The switches, the choices of how often, the parts of the centre and what is needed from outside are sheets under the lead; their rows stand without rules between them. |
