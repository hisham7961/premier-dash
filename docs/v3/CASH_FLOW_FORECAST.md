# Cash flow forecast

> V3 §35. This document grows with the module; §1 says what is built and what is not, and every row
> of that table is a claim a test holds or a gap named out loud.

---

## 1. What §35 asks for, and where each part is

| §35 asks for | Where it is | State |
|---|---|---|
| Company-specific forecasting | `CashFlowEngine`, over `MetricContext::$companyIds` | Done — §7 |
| Start from verified available cash and bank balances where authorized | `FinanceMetrics::cashPosition()`, behind `finance.view_bank_balances` | Done — §2 |
| Open customer receivables | `OpenItemSchedule::receivables()` | Done — §3 |
| Expected customer payment dates | The `expected` basis — due dates shifted by the measured delay | Done — §4 |
| Historical collection delays | `PaymentBehaviour::delayByCompany()`, quartiles of settled invoices | Done — §4 |
| Supplier payables, due dates | `OpenItemSchedule::payables()` | Done — §3 |
| Confirmed commitments | `CommitmentSchedule::outflows()`, unbilled part of confirmed purchase orders | Done — §5 |
| Expected purchasing obligations where available | The same, which is as far as the records reach | Done — §5 |
| Recurring expenses | Nothing identifies a recurring cost anywhere in this platform | **Not built — §8** |
| Local approved planning assumptions | There is nowhere to enter one | **Not built — §8** |
| Subscription collections | `SubscriptionReader` where Odoo exposes a source; its invoices are already on the receivables schedule | Counted as invoices — §8 |
| Distinguish actual, confirmed, expected and assumed | `Stratum`, carried on every bucket and on the statement | Done — §2 |
| Prevent double counting invoices, payments and commitments | Residual as at the as-of date; unbilled fraction of a purchase order | Done — §3, §5 |
| Daily, weekly and monthly forecasts | `Horizon::grains()` | Done — §2 |
| 30-, 60- and 90-day horizons, longer where data quality permits | `Horizon::PRESETS`, `Horizon::MAX_DAYS` of 365 | Done — §2 |
| Opening cash, expected inflows, expected outflows, closing cash | `CashFlowStatement::walk()` | Done — §6 |
| Minimum expected cash, shortfall dates, liquidity warnings | `minimum_cash`, `minimum_on`, `shortfalls`, `warnings` | Done — §6 |
| Scenario ranges; optimistic, base and conservative | `Scenario`, the measured quartiles of the delay distribution | Done — §4 |
| Expose assumptions and underlying records | `inputs` on every statement, and seven warning codes | Done — §6 |
| Never present projected cash as actual cash | `stratum` on every bucket; `not_actual_cash` on every payload | Holds — §2 |
| Do not use current exchange rates for historical accounting values | Every amount converted at the date its own debt was raised | Holds — §3 |

One route, `GET|POST /api/v1/analytics/cash-flow`, behind `finance.view` and `throttle:analytics`.
Nothing on it writes anything, here or in Odoo.

---

## 2. What the statement claims, and how strongly

§35's central demand is a vocabulary one: *"Distinguish: actual cash balance; confirmed future cash
obligation; expected cash flow; assumed cash flow."* `Stratum` is those four words as constants, in
that order, strongest first, and `Stratum::weakest()` is how a figure made of several of them gets
named.

| Stratum | What it is | What it is not |
|---|---|---|
| `actual` | Money in a bank or cash account per the posted ledger | A bank statement balance — the two differ while anything is unreconciled |
| `confirmed` | An amount on a document already recorded, on that document's own date | A promise that the money moves on that day |
| `expected` | A confirmed amount on a date moved by something measured | A forecast of the amount, which is never projected |
| `assumed` | A figure resting on an assumption nobody measured | Anything currently in this module — see §8 |

Nothing published today is `assumed`. The stratum exists because the two §35 inputs that would
produce one — recurring expenses and local planning assumptions — are named in §8 as not built, and
the word has to be in the vocabulary before the figure arrives rather than after.

The weakest stratum travels **on each bucket and on the statement**, not in a legend beside them. A
closing balance is opening cash (`actual`) plus flows that may be `expected`, and the whole point of
§35's demand is that the reader of that one number knows which. `meta.not_actual_cash` says the same
thing in a sentence, in both languages, on every response.

### The horizon

`Horizon` is a start date, a number of days and a grain. The start is always today: see §8 for why
there is no as-of parameter. The grain is `day`, `week` or `month`, defaulting to what a statement of
that length is read in — daily to 31 days, weekly to 92, monthly beyond — and a client may override
it with any grain it likes up to 120 buckets, past which the request is refused with the grain that
would work rather than quietly widened. Widening it would answer a different question and return the
answer under the asked-for name.

`MAX_DAYS` is 365. §35 asks for *"longer horizons where data quality permits"*, and the honest
reading of that clause is not a bigger cap: it is that a ninety-day statement over a ledger whose
last dated obligation falls in three weeks is flat for the remaining ten, and **a flat line in a cash
chart reads as stability rather than as the absence of data**. So the horizon is allowed to be long
and the statement reports where the evidence stops — `due_beyond_horizon` on each schedule,
`no_sales_are_forecast` on every statement.

Every bucket the horizon has is a row, whether or not anything fell in it. A week in which nothing is
due is an answer; a week missing from the table is a hole a reader fills in from memory, and the
memory is usually optimistic.

---

## 3. Open receivables and payables

Read from `accounting_entry_lines`, not from `invoices`, for two reasons that each change the answer.

**Instalments.** An invoice with a payment term has one `invoice_date_due` and several receivable
lines, each with its own `date_maturity`. A schedule built on the document's due date puts the whole
balance on one day; the ledger puts each instalment on the day it is actually due, which is the
question a cash forecast is asking. This is a deliberate departure from `SupplierDirectory`, whose
supplier ageing buckets on `invoices.invoice_date_due` — that is a per-supplier summary and the
document date is the right grain for it.

**What is still open.** The amount is `AccountingEntryLine::residualAsOfSql()` — the line's own
balance less whatever had been reconciled against it by the as-of date — and never `debit - credit`.
A payment posts its own credit line to the same receivable account, so summing the raw balance counts
the invoice on its due date and the payment on the payment's date: **two entries for one piece of
money, on two different dates**, which is the form of §35's forbidden double count that nobody
notices, because neither figure looks wrong on its own. The residual makes a settled line contribute
nought to whichever bucket it falls in, so a paid invoice simply is not in the forecast and a
part-paid one is in it for exactly what is still owed.

What makes a line *open* is that same as-at-date residual, not Odoo's `amount_residual` column. The
column is the residual **today**; using it as a cheaper pre-filter would have filter and figure
answering as at two different dates.

### Three details that each cost a figure if got wrong

**Overdue money is in the first bucket, not before it.** `Horizon::bucketSql()` wraps the truncated
due date in `GREATEST(..., firstBucket)`. An invoice that was due last month is money the business is
still waiting for, and dropping it because its due date is in the past would understate the forecast
by exactly the amount most at risk. It is also reported separately as `already_overdue`, with a
warning, because a reader who cannot see it reads the first bucket as this period's billing.

**A line with no maturity is due on its own date.** Odoo leaves `date_maturity` empty when an invoice
has no payment term, which means due on receipt. Reading the field alone would drop the line out of
the schedule entirely, and money with no due date is not money nobody is owed.

**A payable is published as a positive magnitude.** A payable's residual is a credit balance and
comes out negative; `OpenItemSchedule` negates it so that every figure in the module is a positive
amount with its direction named by the field it sits in. No reader should have to work out whether an
outflow of 500 is 500 or −500.

### The rate

Every amount is converted at the rate for the date the debt was **raised**, not the date it falls
due. §35 forbids repricing a historical accounting value at a current rate, and there is no rate for
a future date at all: `CurrencyConverter` refuses a conversion outside `premier.fx_rate_tolerance_days`
rather than falling back to 1.0. An open invoice is a historical value with a future due date, and
the honest rate is the one that governed when it was recorded.

---

## 4. The two bases, and the three scenarios

### Why there are two bases and never a sum of them

`confirmed` puts every amount on the date its own record gives. `expected` moves each company's
receivables by how late that company's customers have actually paid. **The amounts are identical in
both; only the dates differ.** They are alternative readings of the same money and are never added,
which is the structural answer to §35's *"prevent double counting"* for this part: there is one
schedule and two ways of dating it, and no request can ask for both at once.

`expected` is the default. A due date that nobody's customers have ever met is a worse starting point
for a cash decision than a measured one, and the confirmed basis is one parameter away for a reader
who wants the dates the documents actually say.

### The scenarios are measurements, not multipliers

The usual way to build three scenarios is to pick a number and move it: revenue up a tenth, revenue
down a tenth. In a cash forecast that is worse than useless, because **the amounts are not in
question at all**. An open invoice is for what it is for. What is in question is when it arrives.

So the three cases are three points of one measured distribution — the quartiles of how late this
company's own customers have settled, from `PaymentBehaviour::delayByCompany()`:

| Case | Quartile | Reading |
|---|---|---|
| `optimistic` | 0.25 | A quarter of this company's settled invoices arrived that quickly or quicker |
| `base` | 0.50 | Half arrived by then |
| `conservative` | 0.75 | A quarter took longer still |

Measured over the whole settlement history, not over a chosen window: a habit measured over the last
thirty days is not a habit. Only invoices with a due date, fully settled, and closed by a **bank or
cash** counterpart — an invoice closed by a credit note was not paid, and is no evidence of how fast
anyone pays.

A part of a day is always a whole day of waiting: `wholeDays()` uses `ceil`. Rounding a wait down is
the one direction that flatters a cash forecast, because it has the money arriving before anybody has
ever actually paid that fast. A negative delay — settled early — is kept as it is.

### Three refusals in the shift

**Below `PaymentBehaviour::MIN_INVOICES`, which is three, no delay is published at all.** The count
is still reported, because "we have two" is an answer; the quartiles are withheld, because a delay
read off two settlements is precise about nothing.

**A company with no measurable delay is shifted by nothing, not by a default and not by its
neighbour's figure.** Its receivables sit on their own due dates inside an expected statement, and
`collection_delay_not_measured` names which companies those are. An unshifted company inside an
expected basis is the one figure a reader would otherwise misread as measured.

**Where the measured spread is under a day the three cases coincide, and the statement says so.**
Three identical columns headed optimistic, base and conservative would be a confident claim about a
range nobody measured.

### Outflows never move

No scenario shifts an outflow. This platform measures when customers pay and does not measure when
the business pays its own bills, so a bill sits on its due date in all three cases. That is the
prudent direction — paying later than assumed can only improve the figures — and it is stated on
every statement as `bills_are_dated_when_due` rather than quietly chosen.

---

## 5. Confirmed purchase commitments

A confirmed purchase order is money the company has agreed to spend. `PurchaseOrder::ELIGIBLE_STATES`
is `purchase` and `done`; a draft or a cancellation is not a commitment.

### The double count this class exists to avoid

A purchase order becomes a supplier bill when the goods are received and the invoice arrives. At that
moment the obligation is on the payables schedule. Counting the order as well counts the same money
twice, and because the two sit on different dates — the order's planned date and the bill's due
date — **the duplicate appears as two separate outflows rather than as one obviously doubled
figure**.

So only the unbilled part is counted, line by line:

```
price_subtotal × (product_qty − qty_invoiced) / product_qty
```

Not the order's state, which is too coarse: a part-invoiced order has `invoice_status = 'to invoice'`
and some of it already on the payables schedule. Not the order total either: that includes the part
already billed. A line fully invoiced contributes nought; a line not invoiced at all contributes its
whole subtotal.

### Before tax, and said so

Deliberately `price_subtotal`, not `price_total`. Whether the tax on a purchase is recoverable
depends on the company's registration, which a purchase order line does not say. The outflow is
therefore understated by that tax, and `purchase_tax_not_included` reports it rather than leaving a
reader to find out.

### The date, and the one fallback that is not taken

`purchase_order_items.date_planned`, falling back to the order's. That is when Odoo expects the
goods — not when the bill falls due, which does not exist yet because the bill does not. The gap
between receiving goods and paying for them is the supplier's payment term, which this module does
not know for an order that has not been billed. A commitment is therefore dated earlier than the
money actually leaves, which is the prudent direction, and the statement says so.

`date_order` is **not** a third fallback, even though the column is never null. The day an order was
agreed is in the past, often months in the past, and falling back to it would push every commitment
Odoo has no planned date for into the first bucket — asserting that the money leaves immediately, in
a figure indistinguishable from a planned one. It is used as the rate date, where the day the amount
was fixed is exactly the right day, and nowhere else. A commitment with no planned date is reported
beside the statement as `no_planned_date`, with a warning, and is in no bucket.

---

## 6. The statement

Each bucket's closing balance is the next bucket's opening balance. Two things about that walk are
not obvious.

### A hole stops the chain

If one bucket's inflow cannot be valued — a missing rate, a withheld permission — that bucket's
closing balance is unknown, and so is every balance after it. A statement that skipped the
unreadable figure and carried on would publish a closing balance wrong by exactly the amount it could
not read, in a figure that looks no different from a right one. So the chain breaks and says where:
every balance from the hole onward is `unavailable` with the reason, while **the flows themselves are
still shown**, because "we could not value this week's inflow" and "nothing is due this week" are
different statements and a reader needs to tell them apart.

The opening balance of the breaking bucket is still published. It is the previous bucket's closing
and that one was sound; reporting it as unknown would understate the statement by one bucket at
exactly the moment a reader is looking hardest.

### An outflow is refused rather than understated

`CashFlowEngine::add()` sums the bills and the commitments per bucket, and if **either** side is
unavailable the sum is unavailable. An outflow that counts the bills and not the purchase orders is
not a smaller outflow; it is an understated one, and understating an outflow is the direction that
invents cash.

### What comes back

`opening_cash`, `closing_cash`, `minimum_cash`, `minimum_on`, `shortfalls`, `first_shortfall`,
`buckets`, `warnings`, `stratum`, `inputs`. A shortfall is a bucket that closes **below** nothing; a
bucket that closes on exactly nought is not one, because a business with nothing left has not run
short, it has run level, and crying wolf on that figure costs the module the reader's trust in the
figure that matters.

`inputs` is §35's *"expose assumptions and underlying records"*: what each component contributed, its
stratum, the delay applied per company, the delay measured per company, and the minimum invoice count
behind it.

### The seven warnings

| Code | Why it is always or sometimes there |
|---|---|
| `no_sales_are_forecast` | Always. No sale is projected, so a quiet later bucket may mean nothing is due rather than that nothing will come in |
| `opening_cash_is_a_ledger_balance` | Always. The balance recorded in Odoo, not a bank statement balance |
| `bills_are_dated_when_due` | Always. No scenario moves an outflow, and why |
| `purchase_tax_not_included` | Always. The commitment is the untaxed value |
| `collection_delay_not_measured` | When a company in an expected statement has too little history, naming which |
| `scenarios_coincide` | When the measured spread is under a day |
| `overdue_receivables_in_first_bucket` | When part of bucket one was already due, with the figure |
| `commitments_with_no_planned_date` | When a confirmed order has no planned date, with the figure |

Each carries `en` and `ar`, and a test holds that it does.

---

## 7. Permissions

`finance.view` on the route, and nothing narrower. Four separate grants reach into one statement:

| Component | Grant | Withheld how |
|---|---|---|
| Opening cash | `finance.view_bank_balances` | `FinanceMetrics::cashPosition()`'s own guard |
| Inflows | `finance.view_receivables` | `CashFlowEngine::withheld()`, every bucket |
| Supplier bills | `finance.view_payables` | The same |
| Purchase commitments | `purchases.view` | `CommitmentSchedule::outflows()`'s own guard |

§27 forbids reading one grant as implying another. Requiring all four on the route would hide the
receivables half of the statement from a credit controller entitled to it; requiring the widest would
hand a bank balance to a reader holding only `finance.view`. So the route opens and the engine
withholds component by component, naming the permission each missing part needed — and wherever
anything is withheld **the balance chain stops rather than treating the withheld part as nought**.
`meta.permissions` reports which of the four the reader holds, so a client can label the gaps rather
than render them as empty.

Company isolation is `MetricContext::$companyIds` throughout, which `ResolveCompanyContext` has
already intersected with the reader's grants. Every query in the module filters on it explicitly and
`OpenItemSchedule` drops `CompanyScope` only after doing so. A reader with no company in scope gets
`NO_COMPANY_IN_SCOPE` on the opening balance **and on the flows** — an empty scope published as
`0.000` would be §58's "treat missing data as zero" in the one place a reader is least able to tell
the difference.

---

## 8. What is not built

**Recurring expenses.** §35 lists them and nothing in this platform identifies a recurring cost. The
mirror has expense journal lines, classified and grouped by
[`EXPENSE_CENTER.md`](EXPENSE_CENTER.md), and a cadence could be detected over them by account and
partner — that is where such a detector would belong — but none exists yet. Consequence, said on every payload: a rent or a salary that falls
due inside the horizon is in the statement **only if a bill for it has already been recorded**. For a
business that records rent monthly in advance this is close to complete; for one that records it on
payment it is a real gap in the outflows.

**Local approved planning assumptions.** §35 lists them and there is nowhere to enter one. Nothing in
a statement today is an assumption anybody here typed, which is why nothing is in the `assumed`
stratum. The table for them would follow `reorder_decisions`: append-only, local, and never written
to Odoo.

**No as-of parameter.** A statement starts from the money that is there now. A back-dated one would
be only half back-dated: a residual can be computed as at any date, but how much of a purchase order
has since been billed cannot, because `qty_invoiced` is a current figure with no history behind it. A
statement that read receivables as at March and commitments as at today would be internally
inconsistent in a way no reader could see. §36's what-if is where a hypothetical belongs.

**Subscription collections are counted as invoices, not as subscriptions.** Where Odoo exposes a
subscription source, the invoices it raises are on the receivables schedule like any other. What is
not here is a projection of *future* subscription invoices not yet raised — that would be a revenue
forecast, and see below.

**No revenue forecast feeds this module, on purpose.** §35's input list is records only.
`ForecastEngine` exists and is not called here. A cash forecast built on projected revenue would
double count the moment a forecast month overlapped an invoice already raised, and the duplicate
would be invisible: the invoice on the receivables schedule and the same sale in the revenue
projection, on different dates, each looking perfectly reasonable.

**Per company and not per warehouse or per customer.** The same limit as §34: the statement answers
for a scope of companies.

---

## 9. Verification

`tests/Feature/Intelligence/CashFlowStatementTest.php` builds a ledger small enough to add up by
hand — the one in that file's docblock — and checks the statement against it.

| What is checked | Test |
|---|---|
| Opening cash walks forward through every bucket to the closing balance | `the_statement_walks_opening_cash_forward_through_every_bucket` |
| Each bucket opens on the previous one's closing | `each_buckets_opening_balance_is_the_one_before_it_closing` |
| The minimum is the lowest closing balance and names its bucket | `the_minimum_is_the_lowest_closing_balance_and_names_its_bucket` |
| A bucket with no movement is still a row | `a_horizon_with_no_movement_in_it_still_has_a_row_for_every_bucket` |
| Overdue money is in the first bucket and reported apart | `money_already_overdue_lands_in_the_first_bucket_and_is_reported_apart` |
| Money due after the horizon is beside the statement, not in it | `money_due_after_the_horizon_is_reported_beside_the_statement_not_inside_it` |
| A settled invoice is in no bucket, and its cash is in the opening once | `a_settled_invoice_is_not_in_the_forecast_at_all` |
| A part-paid invoice is in the forecast for what is still owed | `a_part_paid_invoice_is_in_the_forecast_for_what_is_still_owed` |
| Money due on the window's last day is inside it | `money_due_on_the_very_last_day_of_the_window_is_inside_it` |
| Money due on the as-of date is expected, not overdue | `money_due_on_the_as_of_date_itself_is_expected_not_overdue` |
| A line with no maturity is due on its own date | `a_line_with_no_maturity_is_due_on_its_own_date` |
| An unposted entry is in nothing | `an_unposted_entry_is_not_in_the_statement` |
| A document dated after the as-of date is in nothing | `a_document_dated_after_the_as_of_date_is_not_in_this_statement` |
| Only the unbilled part of a purchase order is committed | `only_the_unbilled_part_of_a_purchase_order_is_a_commitment` |
| A commitment is counted before tax, and the statement says so | `a_commitment_is_counted_before_tax_and_the_statement_says_so` |
| A commitment with no planned date is reported, not guessed at | `a_commitment_with_no_planned_date_is_reported_rather_than_guessed_at` |
| A draft order is not a commitment | `a_draft_purchase_order_is_not_a_commitment` |
| Another company's receivables are not here | `another_companys_money_is_not_in_this_statement` |
| Another company's commitments are not here | `another_companys_purchase_commitments_are_not_in_this_statement` |
| The confirmed basis uses the dates the records give | `the_confirmed_basis_puts_every_amount_on_the_date_its_record_gives` |
| The expected basis moves receivables by the measured delay | `the_expected_basis_moves_receivables_by_the_measured_collection_delay` |
| The three scenarios are the measured quartiles and differ | `the_three_scenarios_are_the_measured_quartiles_and_differ_from_one_another` |
| Too little history is shifted by nothing | `a_company_with_too_little_history_is_not_shifted_by_somebody_elses_habit` |
| A measured company and an unmeasured one in one statement | `a_measured_company_is_shifted_and_the_one_beside_it_is_not` |
| Identical quartiles are reported as coinciding | `identical_quartiles_are_reported_as_coinciding_rather_than_as_three_cases` |
| A credit-note closure is not evidence of payment speed | `an_invoice_closed_by_a_credit_note_is_not_evidence_of_how_fast_anyone_pays` |
| The route is closed without `finance.view` | `the_route_is_closed_without_finance_view` |
| No bank-balance grant: the opening is refused, the flows are not | `without_the_bank_balance_permission_the_opening_figure_is_refused_by_name` |
| No receivables grant: the inflows are refused and the chain stops | `without_the_receivables_permission_the_inflows_are_refused_and_the_chain_stops` |
| No purchases grant: the outflow is refused, not understated | `without_the_purchases_permission_the_outflow_is_refused_rather_than_understated` |
| The payload names which of the four grants the reader holds | `the_payload_says_which_of_the_four_grants_the_reader_holds` |
| A bucket closing below nothing is a shortfall | `a_bucket_that_closes_below_nothing_is_named_as_a_shortfall` |
| A bucket closing on exactly nothing is not | `a_bucket_that_closes_on_exactly_nothing_is_not_a_shortfall` |
| Every statement says no sale is forecast in it | `every_statement_says_that_no_sale_is_forecast_in_it` |
| Every warning is bilingual | `every_warning_is_written_in_both_languages` |
| The payload names the two §35 inputs that are not built | `the_payload_names_the_two_inputs_of_section_35_that_are_not_built` |
| The opening balance carries the ledger caveat | `the_opening_balance_carries_the_ledger_caveat_with_it` |
| An unreadable number of columns is refused with a suggestion | `a_grain_that_would_produce_an_unreadable_number_of_columns_is_refused_with_a_suggestion` |
| An unknown basis, scenario, grain or horizon is refused | `an_unknown_basis_or_scenario_is_refused` |
| The grain defaults to what that length is read in | `the_grain_defaults_to_what_a_statement_of_that_length_is_read_in` |
| No company in scope is a named refusal, not a zero | `a_reader_with_no_company_in_scope_gets_a_named_refusal_not_a_zero` |

`tests/Feature/Intelligence/PaymentBehaviourTest.php` holds the delay measurement the expected basis
rests on: `the_whole_companys_collection_delay_is_the_quartiles_of_its_settled_invoices`,
`a_part_of_a_day_is_always_a_whole_day_of_waiting`, and
`a_company_with_too_few_settled_invoices_carries_no_day_figures`.

### Mutation testing

Forty-two deliberate defects were introduced into `Horizon`, `OpenItemSchedule`,
`CommitmentSchedule`, `CashFlowStatement`, `CashFlowEngine`, `Scenario` and the part of
`PaymentBehaviour` this module depends on, one at a time, and the suite was run against each.
**Thirty-nine were caught.** The first pass caught twenty-five of thirty-nine; the fourteen
survivors were each examined, and eleven of them were real gaps in the fixture rather than
equivalent code — a boundary the ledger never reached, a case the ledger never contained. Those
eleven produced eleven further tests: a part-paid invoice, money due on the window's last day, money
due on the as-of date, a line with no maturity, an unposted entry, a document dated after the as-of
date, an order agreed after it, another company's purchase commitments, a bucket closing on exactly
nought, a measured company beside an unmeasured one, and the three direct tests of
`delayByCompany()`.

The most useful of them was **O1**, which replaced the as-at-date residual with the raw ledger
balance — the exact double count §3 exists to prevent — and survived the first pass. It survived
because the fixture's only settled invoice was *fully* settled, so the `residual <> 0` filter
removed it before the amount expression mattered. Filter and figure are two independent
protections and the tests could not tell which was doing the work. A part-paid invoice distinguishes
them, and that is now in the fixture.

Three survive by design, and each is noted here rather than patched:

| Mutation | Why it changes nothing |
|---|---|
| `Horizon::buckets()` loops `while ($cursor < $end)` | `$cursor` is always a bucket start at midnight and `$end` is an end-of-day, so the two can never be equal |
| `CommitmentSchedule` keeps fully invoiced lines (`<=` for `<`) | A fully invoiced line contributes `subtotal × 0 / qty`, which is nought; the comparison is a pre-filter, not a guard |
| `CashFlowEngine::shiftFor()` ignores `sufficient` | `delayByCompany()` has already withheld the day figures below the minimum, so there is no figure to shift by. The real guard is one layer down and is tested there |
