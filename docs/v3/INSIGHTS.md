# The Insights Center as a decision workspace — V3 §39

> §39: *"Create or enhance the existing Insights Center into an executive decision workspace.
> Provide evidence-based observations concerning: revenue changes; margin compression; unusual
> expenses; customer inactivity; overdue collections; supplier price increases; inventory
> shortages; excess inventory; upcoming subscription renewals; increasing churn; declining
> recurring revenue; forecast cash shortages; budget variance; data quality issues. Each insight
> must include: company; connection; relevant period; measured evidence; severity; possible
> management action; linked source report; data quality limitations. The assistant may interpret
> verified signals. Do not invent causes. Allow owners to dismiss, save, or mark insights for
> follow-up. Provide an optional daily executive brief inside the application. Respect permissions,
> budgets, and data scope during scheduled generation."*

This document covers the part that is built: the shape every finding now publishes, and the
workspace an owner files decisions in. The observations §39 names that no detector produces yet are
listed at the end, by name, with what each needs. Nothing here is an estimate of when.

---

## 1. Why the findings are computed and not written

Every insight on this platform comes from a detector that did arithmetic on figures the metric
registry measured. No model decides what is notable. Three properties follow, and all three are
the reason the engine was built this way:

- **Reproducible.** The same data produces the same findings in the same order. An owner who asks
  twice gets the same answer, and a finding that disappears means the figures moved.
- **Checkable.** `figures` carries the numbers the sentence is built from and `method` names how
  they were compared, so a reader who disbelieves a card can go and look.
- **Arithmetic, not opinion.** The assistant may read these findings and write them as sentences.
  It may not add findings of its own, and the tool it reads them through says so in its own
  description.

§39 permits the assistant to *interpret verified signals* and forbids it to *invent causes*. That
boundary is enforced by what the tool is handed, not by asking it nicely: the payload carries the
finding, the figures, the method, the possible action and the limitations — every element of a
careful answer — so a model has no gap it needs to fill with a plausible cause.

---

## 2. §39's eight fields, and where each comes from

| § 39 asks for | Where it comes from |
|---|---|
| Company | `Insight::$companyIds`, resolved to names by `InsightPresenter` from the request's own scope |
| Connection | Derived from those companies' `odoo_connection_id`, named from `odoo_connections` |
| Relevant period | `Insight::$period` where the detector carries one, otherwise the requested range |
| Measured evidence | `Insight::$figures` and `Insight::$method`, the detector's own |
| Severity | `Insight::$severity` — urgent, notable, informational |
| Possible management action | `Insight::$action`, bilingual, a next step and never a cause |
| Linked source report | `Insight::$report`, a `ReportCatalogue` id resolved to the report's own label |
| Data quality limitations | `Insight::$limitations`, bilingual, stated by the detector that knows |

Six are the detector's own. Two — the company and connection *names* — are resolved once per
request by `InsightPresenter` rather than inside each detector, because a dozen detectors each
loading the same two tables is a dozen queries to print one name.

### Why the connection is not a formality

A platform that reads several Odoo databases can hold two companies of the same name on two
installations, and they are two businesses. A combined figure that does not say which installations
it spans is a figure a reader cannot check, so the connection travels beside the company on every
card rather than being inferred from a company picker the reader may have changed since.

### The action is a next step, never a cause

`action` says what to look at. It never says why the figure moved, because the detector does not
know why and §39 forbids guessing. The difference in practice:

- *"Open sales over time for both periods and look at which customers and products moved, before
  reading a cause into the change."* — a next step.
- *"Revenue fell because your largest customer stopped ordering."* — a cause, and not something the
  comparison measured.

Margin compression is the clearest case. A fall of 3.6 points can be a price change, a cost change,
or a shift of mix with neither moving, and one figure cannot tell them apart. The action says so
and sends the reader to margin by product, where the three look different.

### The limitations are written by the detector, not by the screen

A single sentence about data quality at the top of a page is a disclaimer. A limitation attached to
a finding is information, and only the detector knows which ones apply. The ones shipped today:

| Detector | What it says it cannot tell you |
|---|---|
| `revenue_shift` | Measured on confirmed orders, not invoices; compared against the preceding period of the same length, which is not a seasonal comparison |
| `margin_compression` | Orders at ordered quantities rather than the ledger; lines with no recorded cost sit outside both halves of the ratio |
| `receivables_growth` | A balance read on two dates, so an invoice raised and settled between them leaves no trace; growth says the balance rose, not who owes it; the settled share is a cohort figure |
| `customer_concentration` | A share of order revenue, which says nothing about whether that customer pays; branches Odoo does not link to a parent read as separate customers |
| `anomalous_period` | A short or irregular series makes a weaker claim; the mirror cannot tell a closed day from a day with no trade |
| `stale_data` | Every figure is at most as fresh as the last read; a checkpoint records the last successful read and not whether Odoo changed since |
| `budget_variance` | A budget is a management plan and never an accounting figure; it is measured over the whole budget period, which may run past the dates on screen; pace is a straight line and not a forecast |
| `forecast_cash_shortage` | A forecast of records and not of trading — nothing yet to invoice is in it; settlement dates come from how each customer has paid before, and nobody has promised anything |

The receivables list is built at runtime: the cohort sentence is appended only when the body
carries the cohort figure, because a limitation about a figure that is not shown is noise.

### Why some findings link no report

`report` is nullable and two findings use that. A stale mirror is a fact about the synchronisation
log, and inventing a report link for it would be worse than leaving it empty — a reader who follows
it learns nothing. What is guaranteed is narrower and more useful: a link that *is* declared
resolves. `InsightContractTest` asserts every declared id exists in the catalogue, and
`InsightPresenter::report()` drops an unresolvable one at runtime, so a renamed report cannot leave
a card pointing at nothing.

---

## 3. The decision workspace

§39: *"Allow owners to dismiss, save, or mark insights for follow-up."*

Insights are computed on every request and stored nowhere. That is what makes them reproducible,
and it is what makes a decision about one awkward: there is no row to attach a dismissal to.

So the decision attaches to the finding's **identity**, and `Insight::fingerprint()` is what makes
one. Four parts, each there for a reason:

| Part | Why |
|---|---|
| `kind` | Dismissing a margin finding says nothing about a receivables finding |
| `subject` | Dismissing one customer's concentration does not dismiss the next customer's |
| companies, sorted | A decision taken while looking at one company is not applied to another's identical finding |
| the period | Dismissing this month's finding does not silence next month's |

The period is the one people are surprised by, and it is the point. A dismissal is *"I have seen
this"*, not *"never tell me this again"*. A fall in revenue that an owner acknowledged in June is
reported again in July, because it is a different fall.

The four parts are hashed into one `sha256` column, so the stored key holds no business data, and
the readable parts are stored beside it anyway — a row can be read without the hash function.

### Subjects, where a kind can have several findings

`customer_concentration` carries the customer id; `anomalous_period` carries the bucket. Everything
else is about the business as a whole for a period and carries none. Without a subject, filing one
unusual day would file every unusual day, which is a quiet way of hiding data.

### A decision belongs to a reader, not to a company

`insight_decisions` is keyed on `user_id` and is deliberately **not** `CompanyScoped`. Two reasons:

- **A dismissal is a reading, not a fact about the business.** The finance manager who has seen a
  receivables finding has not seen it on the owner's behalf.
- **The row carries no figures.** Kind, subject, period, company ids, a note. There is nothing in
  it to leak between companies, and reads are narrowed by `user_id` rather than by scope.

The company ids are validated against the reader's resolved scope all the same, so a decision
cannot name a company the reader was never shown. It changes nothing they can see either way —
which is exactly why it would be the check nobody adds until a stored company id turns up in a log.

One reader's decisions are invisible to another, including the fact that they exist: undoing
someone else's decision answers **404**, not 403, because confirming that the row exists is itself
a disclosure about what a colleague has filed.

### What is not stored: the figures

A saved finding keeps its identity and not its numbers. Opening it measures the period again. The
workspace says so in its own response rather than leaving a reader to assume the figures were frozen
when they filed it — a saved card showing October's receivables under a December heading is the
kind of error nobody notices and everybody acts on.

### Dismissed, but still counted

A dismissed finding leaves `data` and is counted in `meta.dismissed`, and `meta.found` keeps the
unfiltered totals. A screen can therefore say *"3 findings, 2 acknowledged"* and offer a way back
to them; `include_dismissed=1` returns them with the decision attached. Hiding a finding and
forgetting it are different things, and only one of them is a workspace.

---

## 3a. Two findings read from engines that already existed

§39 names fourteen observations. Two of them had their arithmetic built already, in §37 and §35, and
the detectors for them do not repeat it — they ask the same engine the same question the screen asks
and turn its answer into a card. That is the whole design: a figure announced on the insights page
and the same figure on its own screen are one measurement, to the fils, including every refusal.

### `budget_variance`

Reads {@see BudgetProgress}, which answers each budget with one grained query per subject in the
reader's own reporting currency. What it reports:

- **`over`** on a spending budget — urgent. The plan has been passed.
- **`at_risk`** on either kind — notable. A spending budget has reached the share of itself the owner
  asked to be warned at; an earning one is more than ten points behind an even pace past the
  half-way mark.

`met` and `on_track` are the screen's business. An insight list that carries good news about every
budget is a list nobody reads to the bottom of.

Three choices worth stating:

- **The period is the budget's, not the reader's.** A monthly budget seen through a ten-day window is
  a fact about the month, so that is what the card carries and what a dismissal is filed against.
- **The subject is what the budget is about** — `measure/scope/member_key` — and deliberately not the
  budget row's id. Editing a budget would otherwise unfile a decision an owner had already taken
  about the same plan.
- **At most five findings per request, worst first**, with the full count in `figures.budgets_found`
  and in the method sentence. Twelve months of one crossed budget is an archive, not an insight.

Permission is §37's own, twice over: `targets.view` to run at all, and `BudgetMeasure::readableBy()`
narrowing the query before it runs, so a budget on a figure this reader's role does not open is
absent rather than withheld. A withheld row still says a budget exists and what it is about. A
reader with `targets.view` and no readable measure gets `not_permitted` rather than silence.

### `forecast_cash_shortage`

Reads {@see CashFlowEngine}, which walks today's cash position forward through open receivables and
payables on each customer's own measured payment behaviour, and already names the buckets where the
balance goes below nothing.

- It runs over the **next 90 days from today** whatever range is selected, because a forecast of a
  period that has closed is a contradiction. The window travels in the insight's own `period`, which
  is what the presenter publishes and what the dismissal is filed against — so a shortage dismissed
  in October is reported again in November, being a forecast of a different month.
- **The second chain is a second finding.** §35 publishes one balance chain over records and another
  that also carries recurring costs and the owner's approved planning assumptions. A statement that
  holds up on records and fails once the rent keeps coming is reported as notable, and the body says
  which chain it came from: "you will run short" and "you will run short if these assumptions hold"
  are a fact and a plan.
- **A broken chain is not a clean bill.** Where a component is withheld or a figure cannot be valued,
  every balance after the hole is unknown and the shortfall list is empty — empty for want of an
  answer, not for want of a problem. The minimum balance is checked for availability first, so
  silence never reads as solvency. A reader with `finance.view` and no receivables permission gets
  `metric_unavailable`, not an all-clear.

The report it links is `receivables_ageing`: a forecast has no report of its own, and that is where
the open items the inflow half is built from are listed.

### A defect this work found

Writing the second of these turned up a shipped bug in §35 itself. `Horizon::bucketSql()` bucketed
rows with PostgreSQL's `date_trunc('week', …)`, which always floors to Monday, while
`Horizon::buckets()` built its axis from `Grain::bucketStart()`, which floors to the business week
start — Saturday here. The two never met: every row landed on a key no bucket carried and was
dropped from the walk.

The damage was silent and total. A weekly statement showed nothing due in any bucket past the first
(everything already overdue is clamped into the first, which is what made it look plausible), the
closing balance equalled the opening, and the totals printed beside it were correct throughout. And
`Horizon::suggestGrain()` asks for weeks between 31 and 92 days, so two of §35's own three presets —
60 and 90 days — used the broken grain.

The fix is one expression in one place: `Grain::truncSql()` now holds the week shift that
`QueryEngine` had always applied correctly, and both callers use it. `CashFlowStatementTest` carries
a regression test that checks each document lands in its own week, against the fixture's own figures.

## 3b. One statistic, two figures

§39 asks for unusual revenue and unusual expenses, and they are the same statistical question asked
of two different numbers. Writing the second one by copying the first would have produced two sets
of judgements about what counts as a measurement, what counts as a baseline and which bucket is
worst — and they would have drifted, because each is subtle enough to be re-decided by whoever next
reads one of them.

So the judgements live in one place, `Insights/SeriesScan.php`, and each detector keeps only its own
figure and its own prose. The scan knows arithmetic and nothing about the business; the detector
knows what the figure is, what it cannot tell you, and what to do about it.

### `unusual_expense`

Reads `cash_operating_expenses` — operating expenses with the depreciation charge taken out — from
the same registry entry the finance screen reads, so a cost flagged here and a cost shown there are
one measurement. Depreciation is excluded deliberately: it is a periodic charge against assets
bought in an earlier period, and leaving it in makes a detector that mostly reports the month the
accountant posted the annual schedule. True, dull, and nothing an owner can act on.

**A high period and a low period are not the same finding, and the low one is the careful sentence.**
A cost spike is read straight — something was bought, and the ledger lines say what — and marked
urgent. A trough is marked notable, because it is as likely to be a period whose bills are not all
entered as a period that was cheap. Saying which of those it is would be inventing a cause, which
§39 forbids. Naming both and sending the reader to the books is not, and that is what the card does.

### A second defect this work found

Extracting the scan exposed something both detectors had been doing: **a bucket the range cuts short
was in the series as though it were a whole one.** Seventeen days of a June, sitting among whole
months, is seventeen days — not a cheap June. Left in, it did two things at once: it dragged the
median down and widened the spread for every other bucket, and then it reported *itself* as the
finding. Every scan of a to-date range at month or week grain therefore ended in "unusually low",
about the one period the owner already knows is incomplete.

Both edges can be short, not only the trailing one, and §33 already trims the same bucket out of a
demand rate for the same reason — so the rule was not new, only missing here. `SeriesScan` now drops
any bucket the range does not cover in full, and both detectors say so in their method sentence.

The regression test is a pair: the same ledger read over two ranges thirteen days apart. With June
half-covered the answer is nothing; with June whole the answer is a finding, at the figures the
fixture posted. Verified against the code with the trim removed, where exactly the first of the pair
fails. Day-grain ranges are unaffected — a day bucket is never short — which is why
`AnomalousPeriodInsightTest` passes either way, and why this was a quiet bug rather than a loud one.

## 3c. The price paid, and the three ways a price comparison lies

`supplier_price_increase` compares cost divided by quantity ordered on confirmed purchase orders,
this period against the one before. Three decisions make it a price comparison rather than a
plausible-looking one.

**Per supplier and per product, never per supplier alone.** A supplier's average price across
everything it sells is a mix. Buy more of its dear line this period and the average rises without a
single price moving. This was measured, not supposed: the fixture in `SupplierPriceInsightTest`
seeds a supplier whose two products did not move a fils and changes only the proportions bought, and
a version grouped by supplier alone reports an **urgent** card reading *"the price paid is up 86.4%
… 380.100 KWD more than the old price would have cost"*.

**A product bought in two units of measure is not compared at all.** The mirror records
`uom_odoo_id` on the purchase line but holds no conversion between units, so 100 boxes at 1.000
followed by 10 cartons at 12.000 reads as an 1,100% rise when the real move is 20%.
`units_do_not_convert` has been a declared reason since V2 for exactly this, and nothing had ever
produced it. The pair is dropped rather than shown under a caveat: a wrong figure with a footnote is
still a wrong figure. The guard's test comes with its control — the identical price move in one unit
throughout, which *is* reported — so the silence is shown to be the guard's doing.

**Ranked by what the rise cost, not by how big it looks.** A 100% rise on something bought twice is
a smaller problem than 25% on the main line, and an owner reading five cards wants the expensive one
first. The figure is this period's own quantity at last period's price — arithmetic on two measured
numbers, labelled as such, with the quantity on the card so it can be checked by hand.

And the title says **the price paid** moved, not that the supplier raised it. A lapsed volume
discount, a different pack size, freight folded into the unit price: the purchase line records none
of them. §39 allows interpreting verified signals and forbids inventing causes, and that is the line.

### A direction that was wrong in the registry

Writing this turned up that `average_purchase_price` carried no `higherIsBetter`, so it took the
default of `true`. `Delta` reads that flag to decide which way is good news, so a unit price that
rose 14% drew the favourable arrow in green beside the figure; `BudgetMeasure` reads it to decide
whether exceeding a budget is good, so a purchasing budget set on this figure congratulated the
buyer for breaching it.

Same family as the three purchasing metrics §37 corrected, and missed for a reason worth recording:
the others were costs and totals, and this one has a denominator — it does not look like a cost.
`purchase_qty_outstanding` was wrong the same way and is corrected with it, since more goods a
supplier has not delivered is not better news, and `purchase_receipt_rate` reads the same lines from
the other side.

`average_purchase_order_value` is left alone and named here instead: a larger average order can mean
better consolidation or simply more spending, and the flag has no third value for "it depends". That
is a question for the owner, not a default to pick quietly.

## 3d. Quiet, by whose standard

`customer_inactivity` is the detector that exists because the obvious rule is wrong. "Nothing for
ninety days" is what every dashboard ships, and on the same six customers it gets three of them
wrong in one direction and one in the other:

| | orders | last order | silent | own gap | gaps missed | 90-day rule |
|---|---|---|---|---|---|---|
| Weekly Hospital | 13 | 2026-03-29 | 93 d | 7 d | 13.3 | reported ✓ |
| Fortnightly Lab | 8 | 2026-04-10 | 81 d | 14 d | 5.8 | **not** ✗ |
| Yearly Clinic | 3 | 2026-02-01 | 149 d | 365 d | 0.4 | **reported** ✗ |
| Daily Pharmacy | 14 | 2026-06-27 | 3 d | 1 d | 3.0 | not ✓ |
| Twice-ordering Shop | 2 | 2026-01-05 | 176 d | — | — | **reported** ✗ |
| One-day Bulk | 3 | 2026-01-10 | 171 d | 0 d | — | **reported** ✗ |

The measure is `CustomerDirectory::gaps()`: the span from a customer's first order to their last,
over the gaps it contains, against the days since. A customer is reported at three of their own
gaps and at least a fortnight, so the daily pharmacy's three days never qualifies however many of
its gaps that is.

Two of the rows are not quiet customers but uncomputable ones. Two orders are one interval, and
one interval is not a rhythm; three orders on a single day are no interval at all. A dashboard that
reports those has turned "I cannot tell" into "they have left", and the method says so instead.

**Measured to the end of the period being read, not to today.** An owner reading last quarter is
asking who was quiet then, and `now()` would answer about a period they are not looking at — and
answer differently every morning. There is a test for it: a customer who came back in July is still
silent through a June the owner is reading.

**Nothing from this detector is urgent.** A quiet customer is a telephone call. The severity band is
a claim on attention, and a page where five of these sit above a forecast cash shortage has
mis-sorted the morning.

**And it says they stopped ordering, not that they left.** An order in draft, a branch buying
through a company this reader cannot see, a contract renegotiated into one annual delivery: the
mirror tells none of those apart from a lost account. The card reports the silence, names what the
silence cannot distinguish, and sends the reader to the customer's own documents.

## 3e. A shortage, and where the reorder screen's job begins

`inventory_shortage` reads two engines and rebuilds neither.
`InventoryMetrics::lowStock()` says which products are at or below the threshold the owner set for
them; `ReorderEngine::recommend()` says what that means — whether the free stock is already gone,
when it runs out at the measured demand rate, and the date by which an order had to be placed.

**Only two of the five risks are a shortage.** `out_of_stock` is nothing available now; `critical`
is stock that will be gone before a delivery ordered today could land, which an owner can still act
on by expediting. `at_risk` means an order is due and the wait is survivable — that is the
replenishment list's business, and reporting it would put the whole reorder screen on the insights
page. `adequate` is not a shortage, and `not_assessable` is a different observation: §30's data
quality, not this.

The fixture draws the boundary in one table. On 15 July 2026, four products:

| | on hand | threshold | runs out | risk | card |
|---|---|---|---|---|---|
| Amoxicillin | 0 | 20 | already | `out_of_stock` | yes, first |
| Saline | 50 | 100 | 6 days | `critical` | yes, second |
| Bandage | 500 | 600 | over a year | `adequate` | **no** |
| Gauze | 0 | — | already | `out_of_stock` | **no** |

The bandage is under the threshold its owner set and has well over a year of cover: the
replenishment screen will suggest an order and there is nothing to tell anyone this morning. The
gauze is empty and nobody asked to be warned about it — a low-stock threshold is a local setting,
and the card says the candidates came from it rather than implying a sweep of the catalogue. A
business with no thresholds at all gets silence, not an unavailable card: that card would otherwise
appear on every screen of every business on its first day.

Both reported risks are urgent, because the distinction between them is not how bad it is but what
can be done — one is losing sales now, the other cannot be prevented by ordering today. The cards
are ranked by how soon the stock runs out, and each carries only the company whose shelf it
measured, not the whole scope.

## 3f. Too much stock, and against whose idea of too much

`excess_inventory` is the companion to the shortage and reads the same two engines from the other
end. The figure it needs is not the one next door, and reading the wrong one would have reported
the entire catalogue: `ReorderRecommendation::coverDays` sounds like days of cover and is the
*window an order has to cover* — the supplier wait plus the review interval. How long the shelf
actually lasts is `DemandRate::daysToConsume()`, walked a day at a time through the projected
buckets.

**Three shapes, and they are not the same observation.**

| Shape | What was measured | What the card says |
|---|---|---|
| `nothing_going_out` | Demand was measured over the trailing history and came to nothing | No day count at all — naming one would be a claim about a rate of nought |
| `beyond_horizon` | A positive rate that does not consume the shelf inside ten years | "over 10 years of stock", and no finer figure |
| `measured` | A cover in days, beyond the ceiling | The day count, the ceiling, and which of the two the ceiling came from |

A product whose demand could not be measured **at all** is not reported. It looks identical to dead
stock on a stock screen and is the opposite answer here: measured months that came to nothing are a
rate, and no measured months are silence. Reading the second as the first would report every
product whose history the mirror has not finished importing — §30's question, not this one.

**The ceiling is the owner's where there is one.** §34 lets a maximum coverage be set per product,
brand or company, and where it exists it is the business's own answer to how much is too much;
nothing here improves on it. Where it does not, the comparison is four times the window an order has
to cover, which is measured rather than invented — a business whose supplier takes ten days has no
use for two years of stock. The card carries `ceiling_basis`, because `configured` and
`supply_window` are different claims.

Where **neither** exists — no ceiling set and no supplier wait ever measured — the window is nought,
four times nought is nought, and every product with any cover at all clears a ceiling of a single
day. So a cover in days is not reported in that case: there is nothing to call it excessive
against, and choosing a number of days would be this detector deciding how much stock a business it
has never measured ought to hold. The other two shapes need no ceiling and stand on their own, with
a limitation saying the comparison is missing rather than borrowing a figure for it. This was found
by probing the engine rather than by reading it: the first version wrote `max(1, 4 × targetDays)`
and would have reported a one-day ceiling as though it meant something.

**No money on the card.** Capital tied up is what makes excess matter, and stock value sits behind
`inventory.view_valuation` while this detector is behind `inventory.view`. Rather than show a figure
to some readers and not others, the card gives the quantity and the days, and the linked report
shows the money to whoever may see it. Candidates are therefore the 25 products with the most *units*
on hand — which is not the most capital, and the first limitation says so.

**Nothing here is urgent.** Stock already bought cannot be un-bought this morning, and marking it
urgent would push aside the findings an owner can still act on today. The action says what to read
before buying more of it — the lots, their expiry dates, and whether any of it is held for a
contract, which looks exactly like stock nobody wants.

**A cover figure past the forecast says so.** §33 projects six monthly buckets and the rate of the
last one is carried forward beyond them, so a cover of twenty months is three months of forecast and
seventeen of extrapolation. The card carries `beyond_forecast` and adds a limitation naming it,
because "608 days" offered without that is a precision the evidence does not have.

The fixture draws every boundary in one table. On 15 July 2026, seven products:

| | on hand | demand/month | ceiling set | cover | card |
|---|---|---|---|---|---|
| Dead stock | 400 | measured nought | — | none exists | yes, first |
| Reagent kit | 100,000 | 3 | — | beyond ten years | yes, second |
| Lozenge pack | 900 | 30 | 90 days | ~912 days | yes, against the 90 |
| Vitamin C | 600 | 30 | — | ~608 days | yes, against 40 derived |
| Cough syrup | 300 | 300 | — | ~30 days | **no** — inside the window |
| Gauze pad | 400 | no history | — | — | **no** — nothing measured |
| Amoxicillin | 0 | 30 | — | — | **no** — nothing on the shelf |

The cough syrup is the boundary this detector exists to draw. Three hundred units is a month of
stock, and a business whose supplier takes ten days holding a month of stock is a business doing its
job; a detector that reported it would be reporting inventory for existing.

## 3f-bis. The three subscription observations, and the history two of them need

§39 names three subscription findings — *upcoming subscription renewals*, *increasing churn* and
*declining recurring revenue* — and they divide on one line: whether they need a past.

### `upcoming_renewals` — needs no history at all

Read from `sale.order.next_invoice_date` as Odoo maintains it. No renewal date is computed from a
start date and a cycle length, because Odoo's own scheduler moves that field for pauses, manual
postponements and plan changes, and a date this platform worked out for itself would disagree with
the one the customer is actually invoiced on.

It is not a metric, and that is a statement about the registry rather than about the question:
`FactSource::SUBSCRIPTIONS` is a snapshot and takes no date filter, so the engine cannot ask "which
renew in the next thirty days" at all. The dashboard's selected period is ignored for the same
reason the reorder list ignores it — a renewal due next week is due next week whichever month is on
screen.

Two cards, deliberately separate. A window of renewals is a **workload**: thirty contracts billing
this month is a fact about the month, not a problem. A single large renewal is a **risk on one
date**. Reporting them together buries the second in the first, so the block gets one card and each
renewal worth at least a tenth of the window gets its own. The floor is a share of a measured total
rather than an amount in a config file, so it moves with the business. Where the window holds one
renewal and nothing else, the block already *is* that card and no second is produced.

Three things the card says about itself rather than leaving to be inferred:

- **A billing date is not a promise.** A customer can cancel the day before, and nothing here says
  a renewal will happen.
- **The amount is not the invoice.** It is what the contract is worth *per month*; a contract billed
  yearly renews once for twelve times that figure. A non-monthly cycle adds a limitation saying so
  rather than the figure being multiplied up, because the amount Odoo will actually invoice is on
  the invoice and not in this field.
- **A term ending is not a renewal.** Where `subscription_end_date` falls inside the window the
  contract is finishing, and the card says that in its title.

Only Odoo's running stage is counted. A contract already moved to a renewal quotation, to churn or
to a pause is not something coming up. A date Odoo has left in the past is reported with a negative
`days_until` and counted in `overdue` rather than hidden.

### `recurring_revenue_shift` and `churn_rising` — need the observed history

Both read `SubscriptionMovement`, the five-part bridge over observations this platform records as it
synchronises ([`SUBSCRIPTION_SOURCE.md`](SUBSCRIPTION_SOURCE.md) §8). Odoo keeps no history of what
a subscription was worth, so neither question was answerable before that record existed, and both
**refuse** a period the record does not reach rather than answering it from a shorter history. The
refusal is the point: an empty insight list reads as *recurring revenue is holding steady*, which is
exactly the wrong thing to tell an owner whose history starts after the period they are looking at.

`recurring_revenue_shift` reports a fall in the book past 2% of its opening, and leads the page past
10%. Because the five parts reconcile to the two ends by construction, the card can name which of
churn and contraction did most of it — and that is arithmetic, not attribution. It says what the
movement was **made of** and never **why** it happened, which §39 forbids inventing. Growth produces
no card: §39 asks for *declining* recurring revenue, and a book that grew is on the dashboard where
it belongs.

`churn_rising` is deliberately not the same question. A book can grow while churn rises, because new
subscriptions mask departures, and an owner told only that recurring revenue went up learns nothing
about a retention problem that sales is papering over. It measures the period against the period of
the same length immediately before, both through the same bridge, so the two rates are commensurable
by construction. The **earlier** window is the one the record fails to reach first, and it is checked
first: a window measured from a later start has a shorter denominator and would manufacture a rise,
which is the single most likely way this detector could lie. Both revenue churn and customer churn
are on the card and the title names whichever rose more — they diverge in the way that matters most,
because a month in which one large account and no small ones leave has low customer churn and high
revenue churn. Neither rate is reported over fewer than four subscriptions at the start of a period:
one departure out of three is a swing, not a trend, and that is said as *too little history* rather
than returned as silence.

A paused contract counts as churn in both, because a paused contract bills nothing, and returns as
new if it resumes. Blunt, and honest; the limitation says so on every card.

---

## 3f-ter. Two answers to "can I trust this", and why they are two detectors

§39 lists *data quality issues* among the fourteen observations, and §30 ends with *"The AI must
consume relevant data quality warnings."* Both describe the same failure: a finding that exists, is
correct, and is on a page nobody opens until after they have acted on the figure it explains.

Two detectors answer it, because the questions are genuinely different.

**`stale_data`** answers the one that comes first — *how old are these numbers* — and it answers it
for every reader, with no permission beyond being signed in, and before everything else. It reports
the **oldest** dataset in scope rather than a list, because "can I trust today's figures" is decided
by the worst one. An insight list computed on a three-day-old mirror and presented without that fact
is the most expensive kind of wrong: confident, specific, and about last week.

**`data_quality_issues`** answers the second — *what, specifically, is wrong with the data behind
them* — by reading the Data Quality Center's twenty-four conditions for the companies in scope and
carrying the **confirmed** findings into the same list as the revenue and margin observations, with
the names of the figures they affect and a route to the full page.

Four decisions inside it are worth stating:

- **Only confirmed findings.** Warnings are correct behaviour reported honestly — an optional field
  Odoo does not expose, two customers sharing a name — and putting those in front of somebody reading
  a revenue card teaches them to dismiss the whole list. They stay on the Data Quality Center.
- **Severity follows the worst finding, not the count.** One critical finding outranks twenty low
  ones, because one figure that is wrong matters more than twenty that are slightly incomplete. The
  weight is the severity rank, so the ordering here matches the ordering on the Data Quality Center
  and a reader moving between the two sees the same thing in the same order.
- **The unknown count is a limitation on the card.** If two of the twenty-four conditions could not
  be evaluated, the card says so, because otherwise it reads as "these are the problems" when it
  means "these are the problems we could see".
- **It is gated on `admin.view_sync_health`, and `stale_data` is not.** Every sentence this card can
  produce ends in the same place — open the Data Quality Center, read the evidence, run the step
  again — and that page is `admin.view_sync_health`. A reader without it would be handed a card
  whose only action is a door they cannot open, which is §27's rule read backwards. The gate also
  settles a second thing: the card names the figures a finding spoils, `gross_margin` among them,
  and a reader barred from the margin is not told the margin exists by a card about data quality.
  Nothing a reader of figures needs is lost to the gate, because `stale_data` still answers *how old
  are these numbers* for everyone — age is a property of the figure in front of them rather than of
  the machinery behind it.

Neither detector contacts Odoo. The checks read the mirror and what the synchronisation and the
reconciliation already wrote down, which matters because insight lists are generated on a schedule
as well as on demand: a detector that cost seventy aggregate reads against a production ERP every
morning would be its own incident.

`docs/v3/DATA_QUALITY_CENTER.md` is the full account of what is checked and how.

---

## 3g. The words on the card, and the four dictionaries that hold them

A finding carries two machine codes a person is meant to read as words: its `kind`, which heads the
card, and the keys of its `figures`, which label the rows of evidence underneath. Each client turns
those into a phrase out of its own dictionary — `insights.kind.<kind>` and `insights.figure.<key>` —
and each falls back to the code itself when the dictionary has no entry.

That fallback is why this was invisible. Seven detectors were added after the dictionaries were
written, and **all seven kinds and 51 of their figure keys had no entry in any of the four
dictionaries** (`en.js`, `ar.js` and the handset's two tables). Nothing broke and no test failed: an
Arabic reader was shown `ceiling_days` and `gaps_missed` in a column of otherwise careful prose, and
an English one read a card headed `supplier_price_increase`. Three further entries were wrong rather
than missing — `bucket`, `found` and `anomalous_period` read "Day", "Days flagged" and "Unusual
day", written when the only anomaly scan ran by day, while both scans take their grain from the
range and a year-long range already reported months.

`tests/Architecture/InsightVocabularyCoverageTest.php` is the index that keeps the four honest, in
the shape of `UnavailableReasonCoverageTest` one register further out: it asks the engine for its
registered kinds, reads the figure keys out of the detectors' own source, and demands each appear in
all four dictionaries. It reads the client files as text, so it needs neither Node nor the Dart SDK.

Writing it found a 52nd key. The first version anchored on the sixteen spaces this codebase indents
one key per line with, which made the single-line arrays `StaleData` writes invisible to it —
`never_synchronised` was unlabelled in all four dictionaries while the test passed. A formatting
convention is not a parser; the scan now reads by bracket depth. It also reads only a *literal*
`figures:` argument, because `StaleData` passes its figures on from a private helper and the next
bracket after `figures: $figures` belongs to the `where:` beside it, which is how `route` first
arrived as a figure key. All three mechanisms were negative-verified: removing one entry from
`ar.js` and one from `strings.dart` failed exactly those two tests with the key and the detector
named, and hiding one detector's `figures:` from the scan failed the coverage assertion naming the
file.

What is **not** covered is the figure *values*. `cover_basis` is labelled, and the
`nothing_going_out` it carries still reaches the screen as a code, as do `out_of_stock`,
`unusually_high`, `with_assumptions` and the booleans that render as "true". That needs a vocabulary
per figure and a screen that looks it up, and it is listed in §6 with the rest of the interface work
rather than half-done here.

## 3h. The daily executive brief

§39 asks for an optional daily executive brief inside the application, generated on a schedule that
respects permissions, budgets and data scope. It is a notification type — `executive_brief` — rather
than a screen of its own, which gives it the three things it needs without inventing any of them:
the rules screen can switch it off (that is §39's "optional"), the dedupe key makes it one per
reader per day, and it is delivered where the owner already looks.

**It is a pointer, not a copy.** The brief names the worst three findings in the detectors' own
words, says how many more are on the page, and links there. It does not restate their figures. That
is the same rule the decision workspace keeps: a finding re-measures when it is opened, so nothing
in the channel can present this morning's figure under this afternoon's heading. What the payload
does carry is each named finding's fingerprint, computed by the same `InsightPresenter::periodFor()`
the endpoint uses, so a client can match a line of the brief to the card it came from.

**Generated per reader, not per company and filtered after.** The scope is resolved for that person
exactly as a request resolves it, and the engine is handed a `MetricContext` that cannot be asked
for a company they may not see. Each detector's own permission still governs whether its check runs,
so two readers of one business receive different briefs and neither can learn a figure from the
other's. §37's budgets are respected by being read: the budget finding is one of the checks, with
the budget's own period and its own scope. And no model is called anywhere in the path — every
finding is arithmetic — so a brief for every reader every morning cannot incur an AI charge, which
is the other reading of "respect budgets" and the one that would otherwise be a standing bill
nobody authorised.

**Month to date, not yesterday.** The daily summary beside it reports yesterday, because a closed
day is a fact that will not change. A finding is a comparison, and most of these have nothing to say
about a single day: margin compression, receivables growth and budget variance each read a period
against the one before it, and a one-day window would report an unavailable check rather than a
quiet business. The brief reads the month to date, which is what the dashboard opens on, so the card
a reader taps through to is the card the brief named.

**What it refuses to send.** Nothing found, nothing sent — an empty brief every morning teaches
people to ignore the channel. Checks that *could not run* are counted on the face of any brief that
has something to say ("2 checks could not be run, and the page says why"), because a reader told of
one finding and nothing else would reasonably assume the other twelve checks came back clean. But
they raise no brief of their own: a business with no budgets configured would otherwise be told
every morning, for ever, that the budget check did not run. A check the reader's permissions do not
open is counted separately again, in the payload only — a role does not change daily, and repeating
it each morning is noise the page already carries.

It runs at 07:25 Kuwait time, a quarter of an hour behind the rest of the morning and in a slot of
its own: it is the most expensive scheduled pass in the system, running every detector once per
reader, and it carries `withoutOverlapping` so a slow morning is never joined by the next one.

## 4. The endpoints

| Method | Path | What it does |
|---|---|---|
| `GET` | `/api/v1/insights` | The findings for a period, dismissals removed unless `include_dismissed=1` |
| `GET` | `/api/v1/insights/decisions` | The workspace: saved and follow-up, or one `state` |
| `POST` | `/api/v1/insights/decisions` | Dismiss, save or mark for follow-up |
| `DELETE` | `/api/v1/insights/decisions/{decision}` | Undo a decision |

One finding opens into an endpoint of its own rather than into a report: `upcoming_renewals` links
to `/api/v1/analytics/subscriptions/renewals`, which lists the window the card counts. It sits
behind `sales.view` with the rest of the subscription module.

All four sit behind `dashboard.view`, and each detector's own permission still governs whether its
check runs at all — a reader who may not see margins is told that a margin check exists and nothing
about their margins. The decision endpoints are deliberately outside `throttle:analytics`: filing a
decision measures nothing, and rate-limiting a button that saves a note alongside the queries that
compute a dashboard is a limit that fires on the wrong action.

`POST` replaces rather than appends — one row per reader per finding — so changing your mind is an
edit and not a second opinion. A `follow_up_on` date sent with a dismissal is dropped rather than
refused: the client made a harmless mistake, and what has to be right is the stored row, which
would otherwise surface in a follow-up list the reader just said they were done with.

---

## 5. What is tested

| Test | What it holds to account |
|---|---|
| `tests/Feature/Notifications/ExecutiveBriefTest.php` | The brief's composition against a real engine driven by stub detectors — the worst three named in the engine's own order, the rest counted, an urgent one in the title, a check that could not run on the face of it, the fingerprints matching the endpoint's — and that nothing is sent when nothing is found, that two readers get two different briefs, and one end-to-end pass through the registered engine |
| `tests/Architecture/InsightVocabularyCoverageTest.php` | Every registered kind and every figure key a detector reports is named in all four client dictionaries, read from the registry and from detector source rather than from a hand-written list |
| `tests/Architecture/InsightContractTest.php` | Every `new Insight(...)` under `Detectors/` passes an action and limitations; every declared report id exists in the catalogue; every registered detector lives in the directory the scan covers; `Insight` still carries §39's fields |
| `tests/Feature/Intelligence/InsightDecisionTest.php` | The eight fields on a real finding; dismiss, save, follow-up; per-reader isolation of rows and of their existence; the period and the subject as parts of the identity; the refusals |
| `tests/Feature/Intelligence/InsightApiTest.php` | The three-part response, and the difference between an empty screen and a quiet one |
| `tests/Feature/Intelligence/InsightEngineTest.php` | Permission-first, one failure is not all failures, deterministic order |
| `tests/Feature/Intelligence/BudgetVarianceInsightTest.php` | §37's own fixture: what is reported and what is left to the screen, the budget's period as the identity, the five-finding cap, and a budget on an unreadable figure being absent rather than withheld |
| `tests/Feature/Intelligence/UnusualExpenseInsightTest.php` | The cost spike and the trough, the part-covered month in both directions, depreciation not being what makes a period unusual, the floor counted on months with costs posted, and another company's spending staying out |
| `tests/Feature/Intelligence/InventoryShortageInsightTest.php` | The four products above, the two risks that are not reported, a business with no thresholds being quiet, and a finding carrying one company rather than the scope |
| `tests/Feature/Intelligence/ExcessInventoryInsightTest.php` | The seven products above, the three shapes told apart, measured nought against no measurement at all, the configured ceiling and the derived one, a cover in days withheld where neither exists, and the extrapolation note |
| `tests/Feature/Intelligence/CustomerInactivityInsightTest.php` | The six customers above, the floor, the two uncomputable rhythms, ranking by missed gaps rather than by days, and a return in July not undoing a quiet June |
| `tests/Feature/Intelligence/SupplierPriceInsightTest.php` | The mix that is not a price change, the units that do not convert and its control, ranking by money rather than by percentage, a fall and a small rise staying off the screen, a free-text line having no price, and a first purchase having no baseline |
| `tests/Feature/Intelligence/SubscriptionInsightTest.php` | The three subscription findings: the window and what falls outside it, a contract Odoo has already moved on, a renewal worth a tenth of the window against one that is not, a term ending rather than renewing, conversion at the billing date and a currency with no rate on it, a billing date left in the past, a yearly cycle saying the invoice is not the monthly figure, a fall in the book with churn and with contraction as its larger part, growth and a trivial fall producing nothing, churn measured against the window before it, the earlier window being the one the record must reach, a rate over three subscriptions refused, and the endpoint behind the window |
| `tests/Feature/Intelligence/DataQualityInsightTest.php` | The card itself: confirmed findings only, severity from the worst rather than the count, the unknown count as a limitation, and the engine withholding it from a reader who could not open the page it points at |
| `tests/Feature/Quality/DataQualityCenterTest.php` | The twenty-four conditions behind `data_quality_issues`, each against a mirror seeded to trip it and nothing else, and a check that throws becoming an unknown rather than a clean result |
| `tests/Feature/Intelligence/CashShortageInsightTest.php` | §35's own fixture: credit raises nothing, a bill larger than the cash is dated, the window looks forward, the assumptions chain is its own finding, and a balance that cannot be read is not reported as solvency |

The contract test reads source rather than responses on purpose. A behavioural test can only assert
the fields on findings its fixture manages to trip, and a detector that needs a year of history, a
subscription module or an expiring lot to say anything is precisely the detector whose fields
nobody checks. It was verified against a deliberate break — a report id pointed at a report that
does not exist — and failed with the file and the id named.

---

## 6. What §39 asks for that is not here yet

**Every one of §39's fourteen kinds of observation now has a detector behind it.** Seventeen
detectors exist, because `customer_concentration` was already there and `data_quality_issues` was
added alongside `stale_data` rather than in place of it — the two answer different questions, and
§3f-ter says why both are needed. `upcoming_renewals`, `recurring_revenue_shift` and `churn_rising`
closed the last three kinds. The data gap that blocked two of them — no history of what a
subscription was worth — is closed by observation rather than by inference, and §3f-bis says what
that costs.

What remains is presentational and named in §3g: the figure **values** reach both screens as codes
(`nothing_going_out`, `out_of_stock`, `unusually_high`, and booleans as "true"), because only the
row labels have a vocabulary. The card's own title, body and method say the same thing in prose in
both languages, so nothing is unreadable — but the evidence table beneath them is not yet written in
the reader's language, and that belongs with the interface work rather than with the detectors.

The **daily executive brief** and its **scheduled generation** are built, and §3h describes them.

`customer_concentration` is worth naming for the opposite reason: §39 does not ask for it and it was
already there. It is kept.

The remaining limit is not a missing detector but a permanent property of two of them: for as long
as this platform is younger than the business, `recurring_revenue_shift` and `churn_rising` refuse
periods that predate installation, and they will refuse them for ever. That is the correct answer,
not a gap to be closed.
