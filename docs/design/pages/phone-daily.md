# The phone's daily screens: home, finance, treasury

What each screen the owner opens every day answers in its first view, what leads it, and
where what it used to say has gone. The parts named in capitals are the kit's;
`docs/design/PHONE.md` says what each is, and its section "What the daily screens settled"
holds the five shapes these screens fixed for the rest of the app.

Every screen here was read at 390 points in Arabic and English, light and dark, at 360
points with letters one and a half times their size, and at 1024 points.

## Home and what hangs on it

| Screen | The question | What leads | Where the rest went |
| --- | --- | --- | --- |
| `DashboardScreen` | How is the business today, and what wants me | confirmed orders of the period on the black piece over their days; the one matter that waits grips into it on lime, whose it is under the sentence, answered over the bar of places in the first window | net profit and collections are two blocks of their colour; the money is a river; the target is capsules; what holds the figures back is one line that opens |
| `InsightsScreen` | What should I look at first | how many checks ran, as dots of their weight; the gravest finding on lime with three of its figures and its answers | the other figures of a finding come with how it was decided; names of the code (a measure, a scope, a basis) are not printed; the other findings are rows that open under themselves |
| `DecisionsScreen` | What did I keep to come back to | the kept finding whose day comes first, one at a time, with the way to it; where nothing is kept, that and the way to the findings | the other dated ones are rows with their day, then those without a day and those merely saved |
| `StatisticsScreen` | How does this subject look in figures | the first panel of the subject as a figure over its days, opening to all its rows | over months and years the axis carries the year; which subject and with or without tax are two picks in the line over it; how it was counted takes one line under it |
| `PanelScreen` | All rows of this one panel | the same figure and drawing as on the statistics page | then every row, and the picks that ask it differently |
| `ExplorerScreen` | A question of my own, from what the data supports | the question as three steps on the black piece: the figures, the grouping, how it is shown and ordered | each step is a sheet of choices; keeping the question is an act |
| `DefinitionsScreen` | How is this figure counted | how many figures there are, with the search for one | where the figures come from is one line that opens; the figures lie in tiles by their matter (sales, customers, money, stock), each a row that opens to source, formula, date and care |
| `ConcentrationScreen` | How few carry how much | one sentence in figures over a drawing of two bands: how many they are, how much they carry | the ones that carry it are ranked rows under it |
| `SubscriptionsScreen` | What renews soon, and is it kept | what falls due in the chosen span as one figure with how many renewals and customers; where nothing does, those words beside the nought | the span is chosen on the same piece; what cannot be measured yet says why in the sentence of the server; the list of renewals stands only where there are any |
| `TargetsScreen` | What did I set for this period | the period that runs now with its days as dots and how many are left, and the targets set for it | setting one is three steps on a page of its own, the day on the system's picker |
| `DashboardsScreen` | My own dashboards, or how to begin one | the first figure of the chosen dashboard over its days; where there is none, that there is none and what to begin from | a part of a view is a tile of the kit |
| `ReportsScreen` | Which report do I want | the search over all reports on the black piece | the shelves of all subjects are in sight with how many reports each holds and open in place; kept settings and regular sendings are two rows; a regular sending is asked on one sheet under the report's name |
| `ExportsScreen` | Is my file ready | the newest file with its state, how far it is and the act that fits | older ones are rows |
| `SearchScreen` | Where is the thing I have in mind | the field with the keyboard up | what is found takes the place of what was offered |
| `RecordDetailScreen` | What is this document, and is anything wrong with it | the counterparty, what is news and the amount on the black piece | a bill names its supplier; lines, then the money as a statement, then the facts, then what other centres know; a document without lines says so in one line |
| the filter sheet | For whom and for which days | the two groups in one sheet, the chosen ones black | a range of days is the system's own picker; one press applies both |

## Finance

| Screen | The question | What leads | Where the rest went |
| --- | --- | --- | --- |
| `FinanceScreen` | What did we earn, and is the cash there | net profit over its days; the steps from revenue to it grip into its foot | in large letters a step is named over its bar; the statement keeps every figure as a ruled list |
| `InvoicesScreen` | Who owes us, how much and how late | what is owed as one figure over its five ages | the one pick (overdue alone) stands in the head of the rows it narrows; a paid invoice wears no mark |
| `AccountKindsScreen` | Which expense has no kind, and what waits for my word | the amount without a kind as a share of all expenses; the proposal that waits on lime | what the page is for is one line at its foot |
| `GroupsScreen` | Which groups are there, and does one want me | the first group: its head, its latest report, what waits | what a consolidation is no longer stands in the piece |
| `GroupScreen` | What does the group come to, and what must be settled | the latest result over revenue and expenses, with asking for a report on it | the three governing papers say once what they agree on (version, day, approver) |
| `GroupReportScreen` | What did the group come to, and can I rely on it | the doubt first, then the result with its bars | whose the result is: one violet block whose second part is fainter; the statement is walked, the group's column still at the end of the line |
| `GroupReportsScreen` | Which reports were worked out, and which do I open | the latest result again as the piece that leads | the reports by their days, with only what is wrong with one marked |
| `GroupLineScreen` | What is this line of the report added up from | the line and its amount, over the sides it is made of as bars on one scale | its parts are rows; those of Odoo open to their entries |
| `GroupPartScreen` | Which entries of Odoo stand behind this part | the part and its amount in the currency of its company, with whose entries and the share taken | the entries are rows with debit or credit said under the amount |
| `GroupMatchesScreen` | Are these two documents one dealing | how many pairs wait with all five lists in sight; the first pair on lime with its reason, its difference and both answers | what the page is for is one line that opens at its end; looking for new pairs is an act on the piece |
| `GroupEntriesScreen` | What did the group itself enter, and does one wait | how many are not decided, with the new entry on the same piece | that none of them reaches Odoo: one line that opens |
| a paper of the group, its versions | Which version governs, and what came before it | the version in force with its day and who approved it, and the button that begins the next one | the others are rows; a paper leads with its state and the one act it waits for |

## Treasury

| Screen | The question | What leads | Where the rest went |
| --- | --- | --- | --- |
| `CashFlowScreen` | When does the cash go under, and how low | the lowest balance of the horizon with its week, over the stepped balance; the first week under nought grips into it on coral | horizon, basis and scenario are one line that opens one sheet; what the balance leaves out is one line; where nothing is planned, one paragraph says what can be |
| `PaymentsScreen` | What came in and what went out | what was collected over its days | the server's sentences are one line and showing internal transfers one pick, both in the head of the rows |

## What is not as strong as the rest

- `InvoicesScreen` and `PaymentsScreen` put the pick, and `PaymentsScreen` also the line
  that opens, above the black piece. That is the register's settled shape, kept here.
- A supplier's bill names its counterparty with the word for a customer.
- The invented world holds no subscription, no dashboard of the owner's and no kept
  decision, so those three were seen as their empty state and read in the source.
