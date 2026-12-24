# Cash flow forecast

> V3 §35. This document grows with the module; §1 says what is built and what is not, and every row
> of that table is a claim a test holds or a gap named out loud.

---

## 1. What §35 asks for, and where each part is

| §35 asks for | Where it is | State |
|---|---|---|
| Company-specific forecasting | `CashFlowEngine`, over `MetricContext::$companyIds` | Done — §8 |
| Start from verified available cash and bank balances where authorized | `FinanceMetrics::cashPosition()`, behind `finance.view_bank_balances` | Done — §2 |
| Open customer receivables | `OpenItemSchedule::receivables()` | Done — §3 |
| Expected customer payment dates | The `expected` basis — due dates shifted by the measured delay | Done — §4 |
| Historical collection delays | `PaymentBehaviour::delayByCompany()`, quartiles of settled invoices | Done — §4 |
| Supplier payables, due dates | `OpenItemSchedule::payables()` | Done — §3 |
| Confirmed commitments | `CommitmentSchedule::outflows()`, unbilled part of confirmed purchase orders | Done — §5 |
| Expected purchasing obligations where available | The same, which is as far as the records reach | Done — §5 |
| Recurring expenses | `RecurringCostReader`, `Cadence` — inferred from the ledger, in a chain of its own | Done — §6 |
| Local approved planning assumptions | `PlanningAssumptionLog` to enter and decide, `PlannedCashSchedule` to lay them out, in the assumed chain | Done — §6 |
| Subscription collections | `SubscriptionReader` where Odoo exposes a source; its invoices are already on the receivables schedule | Counted as invoices — §9 |
| Distinguish actual, confirmed, expected and assumed | `Stratum` on every bucket, and two balance chains rather than one | Done — §2, §6 |
| Prevent double counting invoices, payments and commitments | Residual as at the as-of date; unbilled fraction of a purchase order; a projection that begins where the records end | Done — §3, §5, §6 |
| Daily, weekly and monthly forecasts | `Horizon::grains()` | Done — §2 |
| 30-, 60- and 90-day horizons, longer where data quality permits | `Horizon::PRESETS`, `Horizon::MAX_DAYS` of 365 | Done — §2 |
| Opening cash, expected inflows, expected outflows, closing cash | `CashFlowStatement::walk()`, over two `BalanceChain`s | Done — §7 |
| Minimum expected cash, shortfall dates, liquidity warnings | `minimum_cash`, `minimum_on`, `shortfalls`, `warnings` | Done — §7 |
| Scenario ranges; optimistic, base and conservative | `Scenario`, the measured quartiles of the delay distribution | Done — §4 |
| Expose assumptions and underlying records | `inputs` on every statement, fifteen warning codes, and every approved plan published with the names that are its evidence | Done — §6, §7 |
| Never present projected cash as actual cash | `stratum` on every bucket; `not_actual_cash` on every payload; assumptions in a chain of their own | Holds — §2, §6 |
| Do not use current exchange rates for historical accounting values | Every amount converted at the date its own debt was raised | Holds — §3 |

One route for the statement, `GET|POST /api/v1/analytics/cash-flow`, behind `finance.view` and
`throttle:analytics`, which writes nothing at all. Three beside it for the planning assumptions —
`GET` and `POST /api/v1/analytics/cash-flow/assumptions` and
`PATCH /api/v1/analytics/cash-flow/assumptions/{id}` — which write to this platform's own table and
to nothing else. Nothing anywhere here writes to Odoo.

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
| `assumed` | A figure on no document: inferred from a history, or entered by a person | A figure anybody measured, and never part of `closing_cash` |

Two things are published as `assumed`, both of them in §6 and both in a balance chain of their own
rather than added to the rest: the recurring costs this platform infers from the ledger, and the
planning assumptions somebody entered and approved. They are published as separate figures because
an inference and a person's word are different kinds of claim, and together rather than beside the
records because neither is a record.

A statement whose flows are all on documents is `confirmed` or `expected` even when a plan exists
beside it, because the stratum names what the *recorded* chain rests on; where anything assumed is
counted, the statement's own stratum weakens to `assumed` so that no reader takes the pair of
columns for one.

The weakest stratum travels **on each bucket and on the statement**, not in a legend beside them. A
closing balance is opening cash (`actual`) plus flows that may be `expected`, and the whole point of
§35's demand is that the reader of that one number knows which. `meta.not_actual_cash` says the same
thing in a sentence, in both languages, on every response.

### The horizon

`Horizon` is a start date, a number of days and a grain. The start is always today: see §9 for why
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

## 6. What is on no document: recurring costs and planning assumptions

Two of §35's inputs are on no document at all, and both are in the statement's second balance chain
rather than beside the records: a **recurring expense**, which this platform infers, and a **planning
assumption**, which a person enters. Everything else in the module is a document with a residual, a
quantity or a date on it. These two are not, and the whole of this section is about keeping that
difference visible.

§35 asks for recurring expenses and this platform has no record of one. Nothing in Odoo's accounting
models says "this is the rent", and §26's expense classification maps accounts to categories without
saying anything about cadence. So a recurring cost here is **inferred from the ledger's own history**
and labelled `assumed` for exactly that reason.

### What a series is

One company, one expense account, one partner. The amounts on each date are summed first, so a rent
split across two lines is one occurrence rather than two, and a series is then the sequence of those
dates. A null partner is its own series rather than being folded in with the named ones: a utility
bill posted without a partner is a real recurring cost, and merging it with the rent on the same
account would produce a sequence that is regular in neither. A date whose lines net to nought or less
is not an occurrence at all — a reversal is not a cost — and the series is then judged on the
intervals that remain, gap included.

Cost of sales is excluded, as it is from `operatingExpenses`. It moves with what was sold rather than
on a cadence, and a pharmacy buying stock every month would otherwise have its whole cost of goods
projected forward as though it were rent.

An expense of a kind nobody has said may be either. A series of it is projected, because the money does go out, and
its row, the figure it adds to and a warning on the statement say that its kind is not known and how much it is.

### Four conditions, all of them required

| Condition | Why |
|---|---|
| At least `MIN_OCCURRENCES`, which is four | Four dates are three intervals. Two intervals is a coincidence and one is a pair of dates |
| **Every** interval inside one of `Cadence`'s bands | Not the average of them. An average hides the series that arrived monthly for a year and then twice in a week, and "most of them" has no honest threshold |
| The last occurrence no more than `Cadence::staleAfterDays()` ago — half a period of grace | A monthly cost last seen 40 days ago has a bill that is late or not yet mirrored; one last seen 70 days ago has stopped, and projecting it would put money in the statement for a contract that may well have ended |
| A successful conversion into the reporting currency, dated at the last occurrence | No rate, no figure, and never a fallback of 1.0. One series nobody can value makes the whole assumed layer unavailable rather than smaller |

The bands do not touch: nine days apart is not weekly and it is not fortnightly, and a cost arriving
at nine-day intervals is not recurring in any sense a cash statement can use. A series that repeats
but not steadily is counted as `irregular_series` and projected nowhere — it is a cost somebody
should look at, not one a date can be put on.

### The amount

The median of what was actually charged, in the company's own currency, converted once at the rate
that governed the most recent occurrence. The median rather than the latest because one unusual month
would otherwise propagate across the whole horizon; the latest is published beside it as
`last_amount` so a reader can see a rent that has gone up. Where the two differ by more than
`VARIES_BY_PERCENT` the series is flagged as `varies`, with a warning, because a "monthly cost" whose
amount moves by half is a cadence somebody can rely on and a figure nobody can.

### The double count, solved by where the projection starts

A projection steps forward from the **most recent record**, so its first date is always after the
last recorded occurrence. No projected date can coincide with a bill already on the payables
schedule. That is the whole of this part's defence against counting a recurring cost twice, and it is
structural rather than a tolerance window to tune: there is nothing to reconcile, because the
projection begins where the records end.

### What is deliberately not projected

A series whose next expected date has already passed without a record is **not** put in the first
bucket, which is where this module puts an overdue receivable. The two look alike and are not. An
overdue receivable is a recorded debt whose residual proves it unpaid; a missing occurrence is not
recorded at all, and whether it was paid in cash, recorded differently or simply not synced yet is
something the mirror cannot say. Putting money in a bucket on that guess would stack a second
assumption on top of the first. The date and the amount are reported instead, as
`expected_before_the_as_of_date` with a warning, so a reader who believes the bill is coming can add
it themselves.

**Depreciation is never projected.** It is an expense and no payment, whether Odoo gives the account that
type or somebody here filed it under depreciation. A posting whose kind is not known stays in the
projection, and the figure is marked with how many there are.

### Why there are two chains and not a switch

§35 asks for assumed cash flow to be **distinguished** from the confirmed and expected kind, not
merely labelled. A request parameter that folded the assumptions into the outflows would satisfy the
letter of that and not the point: a reader comparing two statements would see different outflow
figures with only a stratum word to explain the difference.

So `CashFlowStatement` keeps two `BalanceChain`s over the same buckets. `closing` counts only what is
on a document. `closing_with_assumptions` adds the recurring costs. Both appear in every bucket and
in the statement's summary. A balance that rests on an assumption, on one it carries from an earlier
bucket as well, is an **estimate** and names it. `has_assumptions` says outright whether they can differ, so a client
never has to infer it from two figures happening to match.

The one comparison worth making between them has a field of its own:
`shortfall_only_with_assumptions`. *"You are fine unless the rent keeps coming"* is a different
answer from either chain alone, and it is the answer an owner most needs.

### The other kind: a plan somebody typed

A recurring cost is inferred from a history. A **planning assumption** has no history and no
document either: it is an owner saying *"the loan instalment leaves on the fifth"* about money no
system has heard of. §35 asks for them by name — *local approved planning assumptions* — and they
ride in the same second chain as the inferred costs, published as a figure of their own beside them.

Two figures rather than one total, because they are not worth the same. An inferred cost rests on
four occurrences at a steady interval; a plan rests on two people's names. A reader weighing a
closing balance against them is entitled to see which is which, and `assumed_outflow`,
`planned_outflow` and `planned_inflow` are in every bucket for that reason.

| Rule | Why |
|---|---|
| Only `approved` rows are counted | §35 says *approved*. A proposal nobody has decided on is not an assumption, and the count of those waiting travels with the statement as a warning so nobody wonders where their entry went |
| The money cannot be amended, only the status | Approving is the act of putting a figure into a forecast, so the figure has to stay the one the approver saw. A different amount is a withdrawal and a new row, which keeps each approval attached permanently to what it was about |
| A plan is entered for one company | The same rule as every other row in the platform. A request body naming a company id is a request and not an authority, and the check is made against the resolved scope in `PlanningAssumptionLog`, not in the controller |
| Entering, approving, rejecting and withdrawing need `finance.plan_cash` | Reading a cash statement and adding money to one are different acts. The grant sits on no system role but the owner's, exactly as `inventory.decide_reorder` does |
| An approved plan may be withdrawn; a rejected one may not be revived | Withdrawal is how a plan that has happened, or has changed, leaves the forecast without its figure being edited. Reviving a rejection would overwrite whose rejection it was |
| From version 4 on a plan is decided at the one approval gate, as `finance.planned_cash.approve` | It is asked for the moment it is entered, and what is asked is all of it: company, direction, name, amount, currency, day and note, held by a fingerprint. An answer to anything else is refused with both fingerprints. Deciding asks for the password again |
| One person still enters and approves, unless the business asks for two | A second person is asked for under Legal, Settings. Then whoever entered the plan can take it back and not approve it |
| Plans from before the gate stand as they did | One that was approved stays counted. For one that still waited the upgrade raised the request, in the name of whoever entered it and at the time they did |

### The rate for a day that has not come

A plan is dated in the future, and no exchange rate exists for a future date. §35's rule — never use
current rates for *historical accounting values* — is about history, and a plan is not history: it is
a figure somebody typed this morning. So an amount in another currency is converted at the **as-of
date's** rate, the only rate that exists, and `converted_on` says which date that was. Where even
that rate is missing the whole planned layer is withheld rather than published smaller, as the
recurring costs are.

### What a plan is not allowed to do

It cannot reach the recorded chain. `closing_cash` counts documents, whatever anybody has approved,
and a plan that would take the business under appears only in `closing_cash_with_assumptions` and
`shortfall_only_with_assumptions`. It is also not reconciled against any document, and that
has a consequence worth stating plainly: if an owner plans a payment for a supplier bill that is
already on the payables schedule, the bill is in **both** chains and the plan is in the assumed one,
so the assumed balance counts that money twice. Nothing in a typed plan names the document it refers
to, and matching one on an amount and a date would be a guess with somebody's cash forecast resting
on it. The warning on every statement that carries a plan says so, and the owner who entered it is
better placed to see the overlap than any rule here would be.

A plan whose day has passed with no document is reported and put in no bucket, exactly as a missing
recurring occurrence is, and for the same reason: nothing records whether it happened. An overdue
invoice is a recorded debt whose residual proves it unpaid. A plan proves nothing.

Every approved plan up to the end of the window is published in `inputs.planning_assumptions`, with
the amount as entered, the amount as converted, where it landed and who decided on it. The ones
dated past the window are a figure and a count — `due_beyond_horizon`, `beyond_count` — and not a
list, the same treatment receivables and commitments get, so an install that has been planning for
years does not carry its whole future in every statement.

The assumed chain inherits every hole the recorded chain has, plus its own. A balance that could not
be computed without an assumption cannot be computed with it either. As both chains are handed the
same inflows and outflows today, that inheritance is also implied — the assumed chain would fall into
the same hole unaided — and §10 says so rather than claiming a test proves it. It is written down
anyway, because the day the two chains are fed different figures is the day it stops being implied.

---

## 7. The statement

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
stratum, the delay applied per company, the delay measured per company, the minimum invoice count
behind it, every inferred cost series with its cadence and its evidence, and every approved planning
assumption with the amount as entered, the amount as converted, where it landed and who decided on
it.

### The fifteen warnings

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
| `recurring_costs_are_inferred` | When any cost was found to recur: it is inferred, and it is in no figure headed closing cash |
| `no_recurring_cost_was_found` | When none was, so a rent inside the window is here only if a bill for it exists |
| `irregular_costs_not_projected` | When a cost repeats but not steadily, with how many |
| `recurring_cost_due_before_the_statement_begins` | When an expected occurrence has passed with no record, with the figure |
| `recurring_cost_amount_varies` | When the latest charge is more than `VARIES_BY_PERCENT` from the typical one |
| `planning_assumptions_are_entered_by_hand` | When any approved plan is counted: no record contains it, and its evidence is the names on the row |
| `planning_assumptions_await_approval` | When plans are entered and undecided, with how many, so nobody wonders where their entry went |
| `planned_cash_due_before_the_statement_begins` | When an approved plan's day has passed with no document, with how many |

Each carries `en` and `ar`, and a test holds that it does.

### Two balance figures per bucket

Every bucket publishes `opening`, `inflow`, `outflow`, `closing` — the records — and beside them
`assumed_outflow` (inferred), `planned_outflow` and `planned_inflow` (entered),
`opening_with_assumptions` and `closing_with_assumptions`. The statement publishes
`closing_cash`, `minimum_cash`, `minimum_on`, `shortfalls` and `first_shortfall` for the first chain
and the `_with_assumptions` equivalents for the second, plus `has_assumptions` and
`shortfall_only_with_assumptions`. See §6 for why.

---

## 8. Permissions

`finance.view` on the route, and nothing narrower. Five separate grants reach into one statement:

| Component | Grant | Withheld how |
|---|---|---|
| Opening cash | `finance.view_bank_balances` | `FinanceMetrics::cashPosition()`'s own guard |
| Inflows | `finance.view_receivables` | `CashFlowEngine::withheld()`, every bucket |
| Supplier bills | `finance.view_payables` | The same |
| Purchase commitments | `purchases.view` | `CommitmentSchedule::outflows()`'s own guard |
| Inferred recurring costs | `finance.view_expenses` | `RecurringCostReader`'s own guard |

A planning assumption is in none of that table: it is not read from the ledger, so no ledger
authority is bypassed by publishing it, and it is visible to anybody who may see the statement. What
it takes to *create* one is a grant of its own:

| Act | Grant |
|---|---|
| Read the list of plans | `finance.view` — the same grant the statement needs |
| Enter, approve, reject or withdraw a plan | `finance.plan_cash`, on no system role but the owner's |

Adding money to a forecast on nobody's evidence but a person's word is not the same act as reading
one, which is why it is not folded into `finance.view`; and handing it to Accountant or Manager by
default would give every existing holder of those roles a say over the cash forecast on the morning
this ships. §27's "deny unless authorized", read as written. The grant is not marked sensitive,
because it creates figures rather than revealing any.

Adding it turned up a gap that had nothing to do with §35. A permission is declared in
`Permissions::catalogue()` and reaches the `permissions` table only when `RolePermissionSeeder` runs,
and the production entrypoint runs `php artisan migrate --force` and no seeder. So on a database that
is already live, a permission added in code arrived nowhere: the owner could use it, because
`User::hasPermission()` short-circuits for an owner, and nobody could be *granted* it.
`inventory.decide_reorder` had shipped that way with §34.
`2026_12_18_040000_bring_the_permission_catalogue_into_a_deployed_database` closes it for both and
for every future one — insert-missing only, nothing updated, nothing in `permission_role` touched,
and a `down()` that deliberately does nothing, because revoking a grant is not what a code rollback
is for.

§27 forbids reading one grant as implying another. Requiring all four on the route would hide the
receivables half of the statement from a credit controller entitled to it; requiring the widest would
hand a bank balance to a reader holding only `finance.view`. So the route opens and the engine
withholds component by component, naming the permission each missing part needed — and wherever
anything is withheld **the balance chain stops rather than treating the withheld part as nought**.
`meta.permissions` reports which of them the reader holds, `finance.plan_cash` included, so a client
can label the gaps rather than render them as empty and can offer the form only where it would be
accepted.

Company isolation is `MetricContext::$companyIds` throughout, which `ResolveCompanyContext` has
already intersected with the reader's grants. Every query in the module filters on it explicitly and
`OpenItemSchedule` drops `CompanyScope` only after doing so. A reader with no company in scope gets
`NO_COMPANY_IN_SCOPE` on the opening balance **and on the flows** — an empty scope published as
`0.000` would be §58's "treat missing data as zero" in the one place a reader is least able to tell
the difference.

---

## 9. What is not built

**A cost that has never been billed is not detected as recurring.** §6's inference works from
history, so a contract signed last week with its first payment due next month is in no statement
until that payment has happened four times. That is the deliberate direction of the trade: the
alternative is a detector that calls three charges a pattern, and a confident wrong outflow is worse
than a named absent one. A reader who knows about the new cost is not stuck with that, though —
entering it as a planning assumption is exactly what §6's second half is for, and the statement then
shows it as somebody's word rather than as a measured cadence, which is what it is.

**A plan is not matched against a document.** If a payment is both planned by hand and already on
the payables schedule as a supplier bill, both are counted, in different chains. Nothing in a typed
plan names the document it refers to, and inventing a match on an amount and a date would be a guess
with somebody's cash forecast resting on it. The statement warns, and the owner who entered the plan
is better placed to see the overlap than any rule here.

**A planning assumption does not repeat.** One row is one dated amount. A monthly plan is entered as
several, deliberately: a recurring *plan* beside an inferred recurring *cost* on the same rent is the
easiest double count in the module to create and the hardest to see, and there is no record either
side to reconcile it against.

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

## 9a. A defect found later, and what it cost

Found in December 2026 while building §39's `forecast_cash_shortage` detector, which asks this
engine for a 90-day statement.

`Horizon::bucketSql()` put each row into a bucket with PostgreSQL's `date_trunc('week', …)`, which
always floors to **Monday** — the function takes no week-start option. `Horizon::buckets()` built the
statement's own axis from `Grain::bucketStart()`, which floors to the **business** week start, a
Saturday here. So the two disagreed by two days and never met: every row landed on a key no bucket
carried, and was dropped from the walk.

What a reader saw:

- the first bucket correct, because everything already due on the as-of date is clamped into it;
- every bucket after it showing nothing in and nothing out;
- a closing balance equal to the opening;
- and the totals in `inputs` — receivables in window, payables in window, commitments — all correct,
  because those are sums and never touched the bucket expression.

A quarter in which the business neither received nor paid anything, printed beside a correct figure
for everything it was owed. `Horizon::suggestGrain()` asks for weeks from 31 to 92 days, so the 60-
and 90-day presets of §35's own three used the broken grain; only the 30-day preset, which the
tests in `CashFlowStatementTest` were all written against, ran by day and was right.

The fix is that the week shift now lives in `Grain::truncSql()`, which both this engine and
`QueryEngine` call. `QueryEngine` had always done it correctly and carried the explanation in a
comment beside its own copy; a comment in one caller is not a guarantee for the next one.
`CashFlowStatementTest::a_weekly_statement_puts_each_document_in_its_own_week` now checks each
document against the fixture's own figures, bucket by bucket, and the closing balance under them.

Worth recording for its own sake: this was caught by a feature that *read* the engine rather than by
a test of the engine. A detector asking for 90 days is a different caller from a test asking for 30,
and it found in one run what forty-one passing tests had not.

## 10. Verification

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

`tests/Feature/Intelligence/CashFlowRecurringCostTest.php` adds a monthly cost to that same ledger
and checks the inference and the second chain. Both files share the fixture through
`tests/Support/BuildsACashLedger.php`, so a change to the ledger changes both at once.

| What is checked | Test |
|---|---|
| A cost repeated monthly is expected to repeat again | `a_cost_that_has_repeated_monthly_is_expected_to_repeat_again` |
| The assumed cost is in a chain of its own and in no recorded closing | `the_assumed_cost_is_in_a_chain_of_its_own_and_in_no_closing_balance` |
| With nothing recurring the two chains are the same, and say so | `with_nothing_recurring_the_two_chains_are_the_same_and_say_so` |
| A series is never projected onto a date a bill already covers | `a_series_is_never_projected_onto_a_date_a_bill_already_covers` |
| Three occurrences are not yet a habit | `three_occurrences_are_not_yet_a_habit` |
| A skipped month is irregular, and is projected nowhere | `a_cost_that_skipped_a_month_is_reported_as_irregular_and_projected_nowhere` |
| A cost that has stopped is not expected again | `a_cost_that_has_stopped_is_not_expected_again` |
| A cost still inside its grace period is expected again | `a_cost_still_inside_its_grace_period_is_expected_again` |
| The figure is the typical charge, with the latest published beside it | `the_figure_used_is_the_typical_charge_and_the_latest_is_published_beside_it` |
| A cost that has gone up is flagged as varying | `a_cost_that_has_gone_up_is_flagged_as_varying` |
| A date that nets to nothing is not an occurrence | `a_date_that_nets_to_nothing_is_not_an_occurrence` |
| A draft entry is not part of the history | `a_draft_entry_is_not_part_of_the_history` |
| Money outside the expense group is not a recurring cost | `money_outside_the_expense_group_is_not_a_recurring_cost` |
| Two partners on one account are two series | `two_partners_on_one_account_are_two_series` |
| A cost with no partner is its own series | `a_cost_with_no_partner_is_its_own_series` |
| Cost of sales is not a recurring cost | `cost_of_sales_is_not_a_recurring_cost` |
| Another company's recurring costs are not here | `another_companys_recurring_costs_are_not_in_this_statement` |
| No expenses grant: the assumed chain is refused, the recorded one is not | `without_the_expenses_permission_the_assumed_chain_is_refused_and_the_other_is_not` |
| A hole in the recorded chain is a hole in the assumed one too | `a_hole_in_the_recorded_chain_is_a_hole_in_the_assumed_one_too` |
| The payload says whether the reader holds the expenses grant | `the_payload_says_whether_the_reader_holds_the_expenses_grant` |
| A statement that holds on records but not on assumptions says so | `a_statement_that_holds_up_on_records_and_not_on_assumptions_says_so` |
| Every recurring warning is bilingual | `every_recurring_warning_is_written_in_both_languages` |

`tests/Feature/Intelligence/CashFlowPlanningAssumptionTest.php` covers the plans: entering them,
deciding on them, and what they do to the second chain. It shares the same ledger, in which nothing
recurs, so every assumed figure in that file is one somebody typed.

| What is checked | Test |
|---|---|
| An approved plan is in the assumed chain and in no recorded closing | `an_approved_plan_is_in_the_assumed_chain_and_in_no_recorded_closing` |
| A planned receipt raises the assumed balance and no recorded one | `a_planned_receipt_raises_the_assumed_balance_and_no_recorded_one` |
| An inferred cost and an entered plan are two figures in one chain | `an_inferred_cost_and_an_entered_plan_are_two_figures_and_one_chain` |
| With no plan and nothing recurring the two chains are the same | `with_no_plan_and_nothing_recurring_the_two_chains_are_the_same` |
| A plan can be the difference between a shortfall and none | `a_plan_can_be_the_difference_between_a_shortfall_and_none` |
| A proposal is in no figure, and is counted out loud | `a_proposed_plan_is_in_no_figure_and_is_counted_out_loud` |
| A rejected or withdrawn plan is counted nowhere | `a_rejected_or_withdrawn_plan_is_counted_nowhere_and_waits_for_nothing` |
| A plan beyond the horizon is reported beside the statement | `a_plan_dated_beyond_the_horizon_is_reported_beside_the_statement` |
| A plan whose day has passed is reported and bucketed nowhere | `a_plan_whose_day_has_passed_is_reported_and_put_in_no_bucket` |
| Another company's plans are not in this statement | `another_companys_plans_are_not_in_this_statement` |
| Another currency is converted at the as-of date's rate | `a_plan_in_another_currency_is_converted_at_the_as_of_dates_rate` |
| A plan months out is still valued at that rate, not at one that does not exist | `a_plan_far_in_the_future_is_still_valued_at_the_as_of_dates_rate` |
| No rate at all withholds the whole planned layer | `a_plan_in_a_currency_with_no_rate_withholds_the_whole_planned_layer` |
| The list carries the names that are a plan's evidence | `the_list_holds_every_plan_with_the_names_that_are_its_evidence` |
| The list keeps a decision somebody took rather than hiding it | `the_list_keeps_a_decision_somebody_took_rather_than_hiding_it` |
| Another company's plans are not in the list | `another_companys_plans_are_not_in_the_list` |
| Approving puts a plan in the statement, with the decider's name | `approving_a_plan_puts_it_in_the_statement_with_the_deciders_name_on_it` |
| An approved plan can be withdrawn, and leaves the statement | `an_approved_plan_can_be_withdrawn_and_leaves_the_statement` |
| A decided plan is not decided on again | `a_decided_plan_is_not_decided_on_again` |
| A decision cannot change the money it is about | `a_decision_cannot_change_the_money_it_is_about` |
| A plan in another company cannot be decided on | `a_plan_in_another_company_cannot_be_decided_on` |
| A company outside the reader's scope is not found | `a_plan_for_a_company_outside_the_readers_scope_is_not_found` |
| A day that has gone is refused at the form | `a_plan_about_a_day_that_has_gone_is_refused_at_the_form` |
| An amount that is not plain positive money is refused | `an_amount_that_is_not_plain_positive_money_is_refused` |
| An unknown direction or decision is refused | `an_unknown_direction_or_decision_is_refused` |
| Entering and deciding need the planning grant; reading does not | `entering_or_deciding_needs_the_planning_grant` |
| The list is closed without `finance.view` | `the_list_is_closed_without_finance_view` |
| The payload says whether this reader may plan | `the_payload_says_whether_this_reader_may_plan` |
| An entered plan is never passed off as a record | `an_entered_plan_is_never_passed_off_as_a_record` |
| Every planning warning is bilingual | `every_planning_warning_is_written_in_both_languages` |

### Mutation testing

Seventy-eight deliberate defects were introduced into `Horizon`, `OpenItemSchedule`,
`CommitmentSchedule`, `CashFlowStatement`, `BalanceChain`, `CashFlowEngine`, `Scenario`,
`RecurringCostReader`, `PlannedCashSchedule`, `PlanningAssumptionLog` and the part of
`PaymentBehaviour` this module depends on, one at a time, and the suite was run against each.
**Seventy-three were caught, and the five that survive are equivalent by construction.**

The first pass over the schedule and the statement caught twenty-five of thirty-nine; eleven of the
fourteen survivors were real gaps in the fixture rather than equivalent code — a boundary the ledger
never reached, a case the ledger never contained. Those eleven produced eleven further tests: a
part-paid invoice, money due on the window's last day, money due on the as-of date, a line with no
maturity, an unposted entry, a document dated after the as-of date, an order agreed after it,
another company's purchase commitments, a bucket closing on exactly nought, a measured company
beside an unmeasured one, and the three direct tests of `delayByCompany()`.

The pass over the recurring costs found three more of the same kind, and all three were the fixture
agreeing with the code by accident. Removing the cost-of-sales exclusion changed nothing, because
the test ledger filed every expense line under one internal group and `scopeExpense()` was throwing
the line out anyway. Removing the expense filter altogether changed nothing either, because every
balanced entry in that ledger put both of its legs on the same empty account, so each date summed to
nought and the `> 0` clause removed it before the filter mattered. Dropping `posted()` changed
nothing because no draft expense existed anywhere in the fixture. The ledger now carries real
account codes and partners on its receivable and payable legs and a pair of draft costs on
irregular days, which is what `money_outside_the_expense_group_is_not_a_recurring_cost`,
`cost_of_sales_is_not_a_recurring_cost` and `a_draft_entry_is_not_part_of_the_history` exist to
prove. A fixture that cannot tell a right filter from a missing one is not a test of the filter.

The fifteen aimed at the planning assumptions were all caught first time, which says more about what
they are than about the tests: a plan is a row somebody wrote, so there is no inference to get
subtly wrong and every rule about it — only approved rows count, a decided row is not decided on
again, a withdrawn one leaves the statement, another company's are not here, the rate is the as-of
date's and not the expected date's, a plan past the window is a figure and not a list — is a
statement about one row that a test can put in front of it. The one that mattered most was
**PL6**, which valued a plan at its own expected date: with a rate on file for today and a plan two
months out, the conversion fails outside the tolerance the converter allows, and
`a_plan_far_in_the_future_is_still_valued_at_the_as_of_dates_rate` exists to make that the
difference between a figure and a refusal rather than a comment in the code.

The most useful of them was **O1**, which replaced the as-at-date residual with the raw ledger
balance — the exact double count §3 exists to prevent — and survived the first pass. It survived
because the fixture's only settled invoice was *fully* settled, so the `residual <> 0` filter
removed it before the amount expression mattered. Filter and figure are two independent
protections and the tests could not tell which was doing the work. A part-paid invoice distinguishes
them, and that is now in the fixture.

Five survive by design, and each is noted here rather than patched:

| Mutation | Why it changes nothing |
|---|---|
| `Horizon::buckets()` loops `while ($cursor < $end)` | `$cursor` is always a bucket start at midnight and `$end` is an end-of-day, so the two can never be equal |
| `CommitmentSchedule` keeps fully invoiced lines (`<=` for `<`) | A fully invoiced line contributes `subtotal × 0 / qty`, which is nought; the comparison is a pre-filter, not a guard |
| `CashFlowEngine::shiftFor()` ignores `sufficient` | `delayByCompany()` has already withheld the day figures below the minimum, so there is no figure to shift by. The real guard is one layer down and is tested there |
| `RecurringCostReader` keys a series on `partner_odoo_id` rather than `COALESCE(partner_odoo_id, 0)` | Postgres groups nulls together, and neither a null nor a nought matches a partner row in the left join. The coalesce makes the intent legible; it changes no result |
| `BalanceChain` does not inherit the other chain's hole | Both chains are handed the same inflows and outflows, and the assumed chain is handed one figure more, so it already breaks wherever the recorded chain breaks. `a_hole_in_the_recorded_chain_is_a_hole_in_the_assumed_one_too` pins the published behaviour; no test can pin which line produces it until the two chains are fed different figures |
