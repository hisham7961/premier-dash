# What-If Analysis — V3 §36

> Status: **built and verified** for the five assumptions this ledger can honestly answer, with the
> other eight §36 names declared and refused by name. Routes, engine, 39 tests and this document
> ship together. Saving, comparing and exporting scenarios is the next commit; see §11.

`GET|POST /api/v1/analytics/what-if` · `GET /api/v1/analytics/what-if/levers`

---

## 1. What §36 asks for, and where each part is

§36 lists thirteen things an owner should be able to model, and nine things the answer should
provide. This is the whole list, with no entry left out of the table because it was inconvenient.

| §36 asks for | State |
|---|---|
| Selling price changes | **Done** — §3 |
| Discount changes | **Done** — §3, and it runs backwards |
| Sales volume changes | **Done** — §3, and §4's rule makes it compulsory beside a price |
| Purchase cost changes | **Done** — §3 |
| Exchange-rate assumptions | **Declared, not modelled** — §5 |
| Operating expense changes | **Done** — §3, as one block, which §9 warns about |
| Tax assumptions | **Declared, not modelled** — §5 |
| Inventory purchasing changes | **Declared, not modelled** — §5 |
| Subscription price changes | **Declared, not modelled** — §5 |
| Subscription growth | **Declared, not modelled** — §5 |
| Subscription churn | **Declared, not modelled** — §5 |
| Customer payment delays | **Declared, not modelled here** — §5, §8; §35 answers it from measurement |
| Supplier payment changes | **Declared, not modelled** — §5, §8 |
| Company-specific scenarios | **Done** — the context is the usual company scope; §11 |
| Deterministic calculation services | **Done** — exact decimals throughout; §3 |
| Baseline | **Done** — §2 |
| User-defined assumptions | **Done** — §3, published back on every answer |
| Modified scenario | **Done** — §3 |
| Revenue impact | **Done** — §6 |
| Gross profit impact | **Done** — §6 |
| Margin impact | **Done** — §6, in percentage points |
| Net profit impact *where supported* | **Done** — §6, and withheld by name where it is not |
| Cash flow impact | **Done as an undated magnitude** — §8 |
| Break-even estimates *where supported* | **Done** — §7 |
| Clearly identify assumptions | **Done** — §2, §9; every simulated figure is `estimated` |
| Saving, comparing, editing, exporting | **Done** — §10 |
| Sensitivity ranges | **Done** — §6 |
| Do not modify historical data | **Done** — nothing writes a figure; §11 |
| Do not modify Odoo | **Done** — the same |
| No simulated number beside an actual one unlabelled | **Done** — §2 |

---

## 2. The baseline is the dashboard's own figures

Every simulation starts from `FinanceMetrics` — the same six figures the finance screen shows, read
through the same permission guards, against the same ledger:

```
revenue              ledgerRevenue          posted income, credit − debit
cost of sales        costOfSales            posted cost of revenue
gross profit         grossProfit            revenue − cost of sales
gross margin         grossMarginPercent     gross ÷ revenue, two decimal places
operating expenses   operatingExpenses      posted expense, cost of revenue excluded
net profit           netProfit              posted income less every posted expense
```

Where a company has expenses of a kind not known, a line of their amount stands between the last two. No assumption
moves it, because nobody has said whether it is running cost or the cost of what was sold. It is taken off the net
profit of both columns, and break-even is an estimate that names it.

Nothing in this module recomputes revenue its own way. That is not tidiness: an owner who opens the
simulator and sees a baseline disagreeing with their dashboard has learnt only that one of the two
is wrong, and will not trust either again. The test
`the_baseline_is_the_same_six_figures_the_finance_screen_shows` calls `FinanceMetrics` directly and
compares figure for figure, so the two cannot drift apart silently.

It follows that **every hole propagates**. A reader without `finance.view_profit` gets a withheld
profit in both columns. A company with no cost-of-revenue account posted gets `no_cost_basis` in
both. The simulator cannot see further than the dashboard can, and stands in no zeros to fill a gap:
§58's *"Never treat missing data as zero"* applies to a supposed figure exactly as it applies to a
measured one. The withheld figure keeps its own reason through the scenario, the impact, the
break-even and the cash answer, rather than turning into `data_not_available` on the way.

**Labelling.** Baseline figures are `ok`. Every figure in the scenario column is `estimated` and
carries this basis, in both languages:

> Simulated: this period's measured figures with the stated assumptions applied. Not an accounting
> figure, and not a forecast of a future period.

Both clients already badge an estimated metric, so §36's *"do not combine simulated numbers with
actual business metrics without clear labeling"* is enforced by the type rather than by a convention
a screen could forget. `meta.is_simulated` is `true` on every answer, and the first warning says the
same thing in a sentence before any figure is read.

---

## 3. The arithmetic

```
revenue′ = revenue × price × discount × volume
cost′    = cost    × volume × purchase_cost
gross′   = revenue′ − cost′
margin′  = gross′ ÷ revenue′ × 100
opex′    = opex × operating_expenses
net′     = gross′ − opex′ − expenses of a kind not known
```

Each lever is a percentage change, turned into a factor in one place — `Assumption::factor()` — so
no caller has to remember which way a lever points:

| Lever | Factor | Multiplies |
|---|---|---|
| `selling_price` | 1 + p/100 | revenue |
| `discount` | **1 − d/100** | revenue |
| `sales_volume` | 1 + v/100 | revenue **and** cost of sales |
| `purchase_cost` | 1 + c/100 | cost of sales |
| `operating_expenses` | 1 + e/100 | operating expenses |

Volume multiplies both sides because selling a tenth more means buying a tenth more; this is the one
piece of the model most likely to be got wrong, and
`volume_moves_both_sides_together_so_the_margin_does_not_move` is the test that catches it — a
volume-only scenario must leave the margin exactly where it was.

The discount is the only inverted lever: giving away five per cent more of the price leaves
ninety-five per cent of the revenue. It is defined as a share of revenue rather than a change in an
average discount rate, because this ledger publishes no discount figure: Odoo records a discount as
a lower price on a line, not as an account. The definition is stated here rather than implied by a
label.

**Why percentages and not amounts.** An absolute lever — "sell 400 more units" — needs a unit price
to become money, and a period's revenue divided by its quantity is an average that hides the mix. A
percentage means the same thing against any mix.

**Why exact decimals.** §36 asks for *deterministic calculation services*. Every step above is
`brick/math` arithmetic on decimal strings. A simulation that rounded its own inputs would answer two
owners differently about the same question, and `a_fractional_assumption_is_exact` holds it to 2.5%
of 100,000 being 2,500 exactly. No float appears anywhere below the HTTP boundary; the architecture
test `money_never_passes_through_a_float` covers the whole module.

**The limit** is 500 per cent either way on a single assumption. A simulation is a tool for judging a
decision, not for generating a number large enough to impress somebody.

---

## 4. A price assumption must say what it supposes about volume

§36: *"Do not assume sales volume remains unchanged unless explicitly selected."*

Read plainly, that forbids the oldest fantasy in business planning — raise the price a tenth, keep
every customer, book the difference as profit. So the server **refuses** a `selling_price` or
`discount` assumption that arrives without a `sales_volume` assumption beside it, and the refusal
says what to send instead:

> A change to selling price needs an assumption about the volume of sales beside it. The simulation does
> not suppose that customers buy the same amount at a different price unless somebody says so. If that is
> what you mean, add the volume of sales with a change of 0.

Nought is a perfectly good answer. The point is that it is now a *stated* one, published in the
assumptions the answer carries, rather than a silence the arithmetic filled in.

`purchase_cost` and `operating_expenses` are not on that list. What a business pays its suppliers is
invisible to its customers, so holding volume there supposes nothing, and the rule is not a tax on
every lever. `a_cost_assumption_needs_no_volume_assumption` keeps it that way.

One lever may be supposed once. Two selling-price assumptions in one request is a client bug, and
keeping the last of them silently would hide it.

---

## 5. The eight that are declared and not modelled

§58: *"Never invent unsupported Odoo capabilities."* An assumption this platform cannot honour has
three possible fates, and the worst by a distance is the middle one: refuse it, accept and ignore
it, or model it. A dropped assumption comes back looking exactly like an answer.

So all thirteen levers are declared on `GET /what-if/levers` and on every simulation's `meta`, each
with the figure it touches and — where it is not modelled — the reason, in English and Arabic. A
request naming one is refused with that reason as the validation message, not with "invalid".

| Lever | Why not |
|---|---|
| `exchange_rate` | A rate assumption changes only the part of a period invoiced in another currency, and no figure here publishes that split yet. Applying it to the whole period would move money that never left this currency. |
| `tax` | Tax is not a line in this profit chain — revenue, cost of sales and operating expenses are — and is reported separately because what is recoverable depends on each company's registration. A tax lever here would change a figure that is not in the answer. |
| `inventory_purchasing` | Buying more stock changes cash and the warehouse, not the profit of a period that has already happened: cost of sales follows what was sold. The cash side belongs to §35 and what to buy belongs to §34. |
| `subscription_price` | Needs a subscription source in Odoo. Where none is installed there is nothing to re-price, and §17 forbids inferring a subscription from repeated invoices. Those invoices are already in the revenue above. |
| `subscription_growth` | The same source, and a count of active subscriptions to grow. |
| `subscription_churn` | Churn is a rate of subscriptions ending, and a ledger that does not record a subscription cannot record one ending. |
| `customer_payment_delay` | A timing assumption moves cash between dates and leaves profit where it was. §35 already answers it, and answers it better: its expected basis and its optimistic and conservative scenarios are **measured** from each company's own settled invoices rather than supposed. |
| `supplier_payment_delay` | Also timing, and this platform does not measure when the business pays its own bills. §35 dates every outflow on the day it falls due and says so, which is the prudent direction. |

Three of these are a capability gap that could be closed and two are not. The exchange-rate lever
needs the currency mix of a period's revenue — a figure that could be published, and the reason it
is listed first among the gaps. The three subscription levers need a source most Odoo deployments do
not install, which is §17's finding and not this module's to overturn. The two timing levers are
not gaps at all: they are answered elsewhere, from measurement, and duplicating them here as
suppositions would be a worse answer wearing the same name.

---

## 6. The impact, and what the answer rests on

For each of the six figures the answer publishes the change in money and the change as a share of
itself:

| Figure | Change | Share |
|---|---|---|
| revenue, cost of sales, gross profit, operating expenses, net profit | money | per cent of the measured figure, two decimal places |
| gross margin | **percentage points** | refused by name |

A margin that moves from 40.00% to 45.45% has moved 5.45 percentage points. Reporting that as "up
13.6 per cent" would be true of the number and misleading about the business, so the percentage of a
percentage is refused with a sentence rather than published. Where a measured figure is zero, the
share is refused too: nought to something is not a percentage rise, it is a start, and the money
column already says how much.

**Sensitivity.** §36 asks for sensitivity ranges. For each assumption supplied, the answer moves
that one lever to either side of what was asked — holding every other lever where the owner put it —
and reports revenue and net profit at each point. The step is half the requested change, or five
percentage points, whichever is wider, because half of nothing is nothing and a lever explicitly
held at nought is exactly the one worth testing.

```
selling_price asked at +10, volume held at 0

   +5    revenue 105,000.000   net 20,000.000
  +10    revenue 110,000.000   net 25,000.000   ← the assumption
  +15    revenue 115,000.000   net 30,000.000
```

A row that barely moves is an assumption the answer does not rest on; a row that swings is where an
owner should spend their doubt. Holding the other levers steady across a row is what makes it
readable: a row that moved everything at once would answer a different question at every point.

---

## 7. Break-even

Break-even revenue is the operating expenses divided by the contribution margin, and this chain has
one sensible reading of each: **operating expenses are the fixed costs, cost of sales is wholly
variable with revenue**. With the fixture's 25,000 of expenses at a 40% margin that is 62,500 — and
the month sold 100,000, so `distance` is +37,500, read as revenue above break-even; a negative
distance is the shortfall. It is worked out in one division from the amounts themselves, never from a
margin that was rounded to be shown. Where no cost of sales is posted the whole of the revenue is there to
carry the expenses, so break-even is the expenses themselves, and the answer says what that rests on.

Both halves of that reading are approximations. Rent and sales commission sit in the same operating
expenses and only one of them is fixed; some cost of sales is a fixed purchase. So the assumption
travels with the figure, in both languages, in `break_even.assumes`, rather than being documented
once somewhere an owner will not look.

Break-even follows the **scenario**, not the measured month: expenses up a fifth at the same margin
move it to 75,000. Where the simulated margin is nought or negative there is no break-even revenue
at all — every further sale widens the loss — and the answer says exactly that rather than returning
a blank or a very large number.

---

## 8. The cash answer has no date in it, on purpose

§36 asks for cash flow impact. The honest answer is a magnitude and not a schedule.

A supposed sale writes no invoice. There is no document, no due date, and therefore nothing for the
cash flow forecast to schedule — and inventing a date would be exactly the fabricated forecast §58
forbids. What can be said is the size of the effect: once every supposed sale is collected and every
supposed cost is paid, the cash the period produces moves by the change in net profit. So the answer
publishes:

```json
"cash_flow_impact": {
  "eventual_cash_change": { "state": "estimated", "value": "10000.000", "basis": "Undated: …" },
  "is_dated": false,
  "why": "A simulated sale produces no invoice, so there is no due date to schedule it on. …"
}
```

`is_dated` is `false` on every answer, including the withheld ones. For dated cash there is §35,
whose expected basis and scenarios are measured from each company's own settled invoices — which is
also why the two payment-timing levers live there and not here.

---

## 9. The warnings

Carried on every answer rather than in a manual, because a limit an owner can read is worth more
than a sophistication they cannot check.

| Code | When | Says |
|---|---|---|
| `these_figures_are_simulated` | always | Every figure in the scenario column is supposed, not recorded; nothing is written to Odoo and no historical record has changed. |
| `operating_expenses_are_moved_as_one_block` | an expense or volume assumption | Rent does not rise with sales and commission does, and this chain cannot tell them apart: a volume assumption leaves every expense where it was, and an expense assumption moves them all together. |
| `volume_assumes_the_same_mix` | a volume assumption | Scaling revenue and cost by the same share supposes the mix of what sells does not change. A tenth more of the cheapest line is not a tenth more of everything. |
| `a_measured_figure_is_missing_so_its_scenario_is_too` | per withheld baseline figure | Names the figure and its reason. A simulation cannot see further than the figures it starts from. |

---

## 10. Saving, comparing, editing and exporting

`GET|POST|PATCH|DELETE /api/v1/analytics/what-if/scenarios` · `…/{id}/run` · `…/compare` · `…/export`

### A saved scenario holds a question and never an answer

The row holds the levers, the period it was saved about and the reporting currency. It holds **no
figure, no company list and no permission**, and that is the whole of the isolation argument rather
than a space saving. A row holding last month's simulated profit would be a financial amount sitting
in a table with no permission attached to it, readable by whoever could read the row. Instead a
replay resolves the companies and the guards against whoever is running it, so a shared scenario
shares the supposition and never the money:

```
author, with every grant        net profit, simulated   25,000.000
reader, with finance.view only  net profit, simulated   withheld — not_permitted
```

Both read the same saved row. `a_shared_scenario_shares_the_question_and_never_the_money` is the
test, and `a_saved_scenario_holds_a_question_and_no_part_of_an_answer` reads the stored JSON and
asserts there is no amount, no company and no permission anywhere in it.

The pattern is `SavedAnalysis`'s, which solved the same problem for saved questions a milestone
earlier. A name is a slot: saving again under a name you have used overwrites that scenario, because
the alternative is a library of "margin test", "margin test 2" and "margin test final" that nobody
can tell apart a month later. Visible is not owned: a reader may run their own scenarios and any
somebody shared, and only the author may rename, redefine, share or delete one.

### The period is stored as it was asked for

A scenario saved about `last_month` stores the preset and follows the calendar; one saved about
explicit dates stores the dates and does not. Both are legitimate and the difference is visible in
what is stored rather than inferred. A replay always uses the scenario's own period, never the one
in the query string, because replaying a supposition under whatever period somebody happens to be
looking at now would answer a question nobody saved.

### A scenario is validated again on the way out

The vocabulary can move between a save and a replay. A lever can stop being modelled, the rule about
volume can tighten, a currency can leave the platform. When any of that has happened the scenario is
reported as **unrunnable with the reason named**, and its stored assumptions come back unchanged so
it can be edited rather than guessed at. It is never run with the offending assumption quietly
dropped: a figure returned under a scenario's name with one of its assumptions missing is the worst
failure available in this module, because it looks exactly like an answer to the question that was
asked.

| Problem | Reported as |
|---|---|
| names a lever this platform no longer declares | `a_lever_is_no_longer_declared` |
| names a lever this platform does not model | `a_lever_is_not_modelled`, with that lever's own reason |
| the same lever twice | `a_lever_is_supposed_twice` |
| a change that is not a number | `a_change_is_not_a_number` |
| a change wider than 500 per cent | `a_change_is_wider_than_the_limit` |
| supposes nothing at all | `there_are_no_assumptions` |
| changes a price and says nothing about volume | `a_price_change_says_nothing_about_volume` |
| reports in a currency the platform no longer holds | `the_reporting_currency_is_gone` |

Saving is held to the same rules, so a library cannot fill with questions that refuse to answer —
each of those would look exactly like a question somebody could ask again.

### Comparing

The hard part of a comparison is that two scenarios can look comparable and not be. One saved about
May and one about July are each correct and their profits have nothing to say to one another; two in
different reporting currencies are worse, because the figures line up to the same number of digits.
So the comparison does three things rather than one:

* **Each scenario runs against its own saved period and currency.**
* **One measured baseline is published per distinct period and currency**, keyed, with every column
  naming the baseline it was measured against. That makes "these two are about different months" a
  fact in the shape of the answer rather than a sentence a client might not render — and it is also
  why two scenarios about one month produce one baseline and not two, since the measured figures do
  not depend on what anybody supposed about them.
* **The answer says whether the set is comparable at all**, naming what the columns disagree about.
  A reader told the columns are not like for like can still read each one; a reader not told will
  subtract one from another.

Nothing converts one column's currency into another's. A scenario that cannot be run is a column
with its reason and no figures; one asked for that this reader cannot see is reported as not found
rather than silently absent. At most five scenarios in one comparison — each runs the whole profit
chain, and a dozen columns is a wall rather than a comparison.

### Exporting

Behind `finance.view` **and** `reports.export`, as every file this platform writes is: reading the
figures and taking them out of the building are two decisions. The file is built from a fresh run
rather than from anything the client sent, so it cannot disagree with the comparison it came from.

Every figure appears twice, measured and simulated, with the change beside them. A file carrying
only the supposition is a number with no argument behind it, and whoever opens the spreadsheet three
weeks from now has no screen to go back to. A figure this reader was not permitted, or that the
ledger could not produce, leaves its cells **empty** — never a nought — with its reason in the notes
column, because dropping the refusals would turn "the profit could not be read" into a file that
looks complete. The notes carry the comparison's warnings too, and where the columns are not like
for like, the plain instruction not to subtract one from another: a file travels much further from
its label than a screen ever does.

---

## 11. Permissions, isolation and writes

Both routes sit behind `finance.view`, and that is the only grant on them. The profit chain guards
itself figure by figure inside `FinanceMetrics`, so:

| Reader holds | Gets |
|---|---|
| `finance.view` | simulated revenue; cost, profit, margin, expenses and net withheld as `not_permitted` |
| `+ finance.view_profit` | the gross chain and net profit, where expenses are also permitted |
| `+ finance.view_expenses` | operating expenses, and net profit with them |

Gating the route on `finance.view_profit` would hide the revenue simulation from somebody entitled
to revenue; gating it on nothing would hand profit to everybody. The answer reports which of the two
narrower grants the reader holds, so a client can show why a column is empty.

Company scope is the platform's usual resolved scope, intersected with the reader's granted
companies before any figure is read, and `a_ledger_in_another_company_is_not_in_this_simulation`
tests it where it is easiest to lose — on a figure that is multiplied before anybody looks at it.

**Nothing in this module writes.** §36's *"do not modify historical data"* and *"do not modify
Odoo"* are kept by there being no write path at all: a simulation reads six figures, multiplies
them and answers, and lives exactly as long as the request that asked for it.
`a_simulation_writes_nothing` snapshots the ledger rows and compares them afterwards.

---

## 12. What is not built

* **The exchange-rate lever**, which needs the currency mix of a period's revenue published first.
  This is the one declared lever that is a capability gap rather than a question answered elsewhere,
  and it is the next thing worth building here.
* **Expenses split into fixed and variable**, which would make both the volume lever and the
  break-even figure sharper. Odoo does not classify an expense account that way, so this needs a
  local classification an owner maintains — §37's budgets are the natural place for it.
* **A demand response to a price change.** The volume rule in §4 makes the owner state one; it does
  not estimate one. Estimating elasticity from this ledger would need price history per product and
  a model nobody here could check.
* **A scenario that spans periods.** A saved scenario is about one period. Asking "what would a
  tenth more volume have done over each of the last six months" is a different question, and the
  honest place for it is a trend rather than a simulation.
* **Any screen.** All nine endpoints are API-only; the simulator screen is M8's work, and the
  comparison is the part of it that needs a designer rather than an engineer.

---

## 13. Verification

`php artisan test --filter=WhatIf` → **68 passed, 438 assertions**, in two files: `WhatIfSimulationTest` (41) for the arithmetic and `WhatIfScenarioTest` (27) for the library.

| What is proved | Test |
|---|---|
| The baseline is `FinanceMetrics`, figure for figure | `the_baseline_is_the_same_six_figures_the_finance_screen_shows` |
| Measured is `ok`, simulated is `estimated`, in both languages | `a_measured_baseline_figure_is_ok_and_every_simulated_one_is_estimated` |
| The answer says it is simulated before any figure is read | `the_answer_says_it_is_simulated_before_any_figure_is_read` |
| No row is written | `a_simulation_writes_nothing` |
| Price lifts revenue and leaves cost alone | `a_price_rise_lifts_revenue_and_leaves_cost_where_it_was` |
| Volume moves both sides, so the margin holds | `volume_moves_both_sides_together_so_the_margin_does_not_move` |
| The discount is inverted | `a_discount_runs_the_other_way` |
| Purchase cost moves cost alone | `a_purchase_cost_rise_moves_cost_alone` |
| Expenses move net profit and nothing above it | `an_expense_rise_leaves_the_gross_chain_alone` |
| Four assumptions compound correctly | `several_assumptions_compound_in_one_scenario` |
| 2.5% of 100,000 is exactly 2,500 | `a_fractional_assumption_is_exact` |
| Impact in money and in share of itself | `the_impact_is_the_money_and_the_share_of_itself` |
| Margin impact is in percentage points, and the percentage of a percentage is refused | `a_margin_moves_in_percentage_points_and_not_in_per_cent` |
| Break-even is expenses over margin, with its assumption attached | `break_even_is_the_expenses_over_the_margin_with_its_assumption_beside_it` |
| Break-even follows the scenario | `break_even_follows_the_scenario_rather_than_the_measured_month` |
| At a negative margin there is none, and it says so | `at_a_negative_margin_there_is_no_break_even_and_it_says_so` |
| Cash is undated and points at §35 | `the_cash_effect_is_published_without_a_date_and_says_why` |
| Sensitivity runs either side of the assumption | `each_assumption_gets_a_row_showing_what_the_answer_rests_on` |
| A lever held at nought is still tested | `a_lever_held_at_nothing_is_tested_five_points_either_side` |
| A sensitivity row holds the other assumptions | `a_sensitivity_row_holds_the_other_assumptions_where_the_owner_put_them` |
| An unmodelled lever is refused with its reason | `an_assumption_this_platform_cannot_model_is_refused_with_its_reason` |
| A subscription lever is refused for want of a source | `a_subscription_assumption_is_refused_because_nothing_records_a_subscription` |
| A timing lever is refused and points at §35 | `a_timing_assumption_is_refused_and_points_at_the_cash_flow_forecast` |
| A price assumption needs a volume assumption | `a_price_assumption_may_not_arrive_without_a_volume_assumption` |
| So does a discount, and nought is an answer | `a_discount_assumption_needs_one_too_and_nought_is_an_answer` |
| A cost assumption does not | `a_cost_assumption_needs_no_volume_assumption` |
| One lever, once | `one_lever_may_be_supposed_once` |
| The limit holds at 500 and refuses 501 | `an_assumption_wider_than_the_limit_is_refused` |
| A simulation needs an assumption | `a_simulation_needs_at_least_one_assumption` |
| Thirteen declared, five modelled, reasons in both languages | `the_lever_list_declares_all_thirteen_and_marks_the_five_that_are_modelled` |
| No profit grant: revenue simulated, profit withheld by name, through impact, break-even and cash | `a_reader_without_the_profit_grant_gets_a_simulated_revenue_and_no_profit` |
| No expenses grant: the gross chain survives | `a_reader_without_the_expenses_grant_keeps_the_gross_chain` |
| A withheld figure is named in the warnings | `a_withheld_measured_figure_is_named_in_the_warnings` |
| No cost posted: no simulated cost, and no stand-in zero | `a_company_with_no_cost_posted_gets_no_simulated_cost_and_no_stand_in_zero` |
| A month that sold nothing has no margin | `a_month_that_sold_nothing_has_no_margin_to_simulate` |
| `finance.view` is required on both routes | `the_route_is_closed_to_a_reader_without_the_finance_grant` |
| Another company's ledger is not in the figures | `a_ledger_in_another_company_is_not_in_this_simulation` |
| GET and POST answer the same question | `the_same_question_may_be_asked_by_get_or_by_post` |
| The answer carries its period, companies and currency | `the_answer_carries_the_period_the_companies_and_the_currency_it_used` |
| At a margin of exactly nothing there is no break-even either | `at_a_margin_of_exactly_nothing_there_is_no_break_even_either` |
| What is modelled is said in one place, not two | `a_lever_is_modelled_exactly_when_it_carries_no_reason_not_to_be` |

### The library

| What is proved | Test |
|---|---|
| A saved row holds no figure, no company and no permission | `a_saved_scenario_holds_a_question_and_no_part_of_an_answer` |
| A name is a slot, not a log | `saving_again_under_a_name_already_used_overwrites_it` |
| A scenario cannot be saved in a shape that will not run | `a_scenario_cannot_be_saved_in_a_shape_that_will_not_run` |
| A preset is stored as a preset and resolved afresh | `a_preset_period_is_stored_as_the_preset_and_resolved_afresh` |
| A saved run answers exactly as the same question asked directly | `running_a_saved_scenario_answers_exactly_as_the_same_question_asked_directly` |
| The run uses the saved period, not the one in the query string | `the_run_uses_the_period_the_scenario_was_saved_about_and_not_the_one_asked_for` |
| Running one is recorded | `running_one_records_that_it_was_run` |
| A scenario saved in a shape no longer run is refused with its reason, assumptions intact | `a_scenario_saved_in_a_shape_this_platform_no_longer_runs_is_refused_with_the_reason` |
| The volume rule is applied again on the way out | `the_rule_about_volume_is_applied_again_on_the_way_out` |
| Every unreadable stored shape is reported, by code | `a_stored_definition_that_cannot_be_read_is_reported_rather_than_run` |
| Another reader's scenario is invisible until shared | `another_readers_scenario_is_invisible_until_they_share_it` |
| **A shared scenario shares the question and never the money** | `a_shared_scenario_shares_the_question_and_never_the_money` |
| The library says it holds no figures | `the_library_says_it_holds_no_figures` |
| Only the author may change or remove one | `only_the_author_may_change_or_remove_one` |
| A rename does not blank what it did not mention | `a_rename_does_not_blank_what_it_did_not_mention` |
| Editing is held to the rules saving is | `editing_the_assumptions_is_held_to_the_rules_that_saving_is` |
| Removing one removes a question and nothing else | `removing_one_removes_a_question_and_nothing_else` |
| Two scenarios about one period share one baseline | `two_scenarios_about_one_period_share_one_baseline_and_compare` |
| Two about different periods are not a comparison and say so | `two_scenarios_about_different_periods_are_not_a_comparison_and_say_so` |
| Two in different currencies are never lined up as one | `scenarios_in_different_currencies_are_never_lined_up_as_if_they_were_one` |
| An unrunnable scenario is a column with its reason and no figures | `a_scenario_that_cannot_be_run_is_a_column_with_its_reason_and_no_figures` |
| An id this reader cannot see is reported, not silently dropped | `a_scenario_asked_for_and_not_visible_is_reported_rather_than_silently_missing` |
| At most five in a comparison | `a_comparison_holds_at_most_five_scenarios` |
| The file carries both columns, the warnings and the instruction not to subtract | `the_comparison_leaves_the_building_with_both_columns_and_its_warnings` |
| The export needs `reports.export` on top of `finance.view` | `the_export_needs_the_permission_to_take_a_file_out_of_the_building` |
| A withheld figure is an empty cell and a reason, never a nought | `a_withheld_figure_leaves_its_cells_empty_and_its_reason_in_the_file` |
| Every scenario route is closed without `finance.view` | `every_scenario_route_is_closed_without_the_finance_grant` |

Architecture guards that cover this module: `money_never_passes_through_a_float` (the whole of
`Domain/Intelligence`), `money_is_only_aggregated_inside_the_engine`, `LayeringTest`,
`OpenApiDocumentTest` and `CurrencyMembershipTest`.

### What the mutation run proved

A test that passes against broken code proves nothing, so each claim above was checked by breaking
the code it rests on, in two runs: **36 mutations over the simulator, 34 caught**, and **37 over the
saved scenarios, 37 caught**.

The run found one defect the tests had missed and the reviewer had not: the lever catalogue
published its own `modelled` flag as a literal beside `Lever::MODELLED`, so the two lists could
disagree — and the defect that would eventually follow is the worst kind available here, a lever the
validator accepts and the arithmetic ignores. The catalogue now reads the flag from the one list, and
`a_lever_is_modelled_exactly_when_it_carries_no_reason_not_to_be` holds the other half of the
bargain.

Two mutations survive, both equivalent by construction rather than untested:

| Mutation | Why it changes no result |
|---|---|
| `W13` — drop the check that the measured gross profit is available before simulating one | `FinanceMetrics::costOfSales()` sits behind `finance.view_profit`, the same grant as `grossProfit()`. So whenever the measured gross profit is withheld, the cost it is built from is withheld too, and the subtraction already stops there with the same reason. The check is redundant under today's guards and kept as the statement of intent: if a future guard withholds a composite without withholding its parts, this module should still honour it. |
| `W14` — the same check for net profit | The same, one step down: `netProfit()` is withheld only when `grossProfit()` or `operatingExpenses()` is, and both of those reach this chain as components. |

The scenario run started at 31 of 37 and the six survivors were all gaps in the tests rather than
equivalence, which is the outcome worth recording because four of them were in assertions that read
as thorough:

| Mutation | What the tests had not said |
|---|---|
| `S21` — run every scenario in the currency on screen rather than its own | The comparison asserted each column's currency *label*, which is published from the stored definition, so a column computed in the wrong currency still carried the right heading. It now asserts the figures: the dinar column reads 100,000 and the dirham column, with no rate recorded, is withheld by name. |
| `S29` — write a nought where a figure was withheld | The export test asserted the reason appeared in the file, which it still did; the empty cells beside it were never checked. It now parses the row and asserts each withheld cell is empty rather than nought. |
| `S33` — leave the measured column out of the file | The test asserted the *header* was present and that the simulated figure was somewhere in the file. It now reads the row and asserts measured, simulated and change. |
| `S37` — answer "forbidden" where a scenario is not visible | Both ownership tests used a shared scenario, so nothing covered an unshared one on `PATCH` and `DELETE`, where confirming existence is itself a disclosure. Now covered on all three routes. |
| `S1`, `S11` | Not findings: both mutations were no-ops as first written — `[] ?: X` evaluates to `X`, and a `created_at` added to an `updateOrCreate` match still matches within the same second. Rewritten and caught. |
