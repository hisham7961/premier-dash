# Budgets and annual plans — V3 §37

§37 asks for local budgets over seven subjects, seven figures to read them by, recurring
monthly budgets and annual plans, overspending alerts, and two hard boundaries: management
budgets stay separate from the authoritative accounting records, and company and
sensitive-financial permissions are enforced.

This document records what was built, the figure behind each published number, and the one
named subject that is declared and refused rather than quietly dropped.

---

## 1. What §37 asks for, and where each part is

| §37 asks for | Where it is | State |
|---|---|---|
| Budget by company | `BudgetScope::COMPANY` | done |
| Budget by period | `budgets.period_type` — month, quarter, year | done |
| Budget by expense category | `BudgetScope::EXPENSE_CATEGORY`, over §26's classification | done |
| Budget by revenue category | `BudgetScope::REVENUE_CATEGORY`, over the income classification built with it | done — §5 and [`REVENUE_CATEGORIES.md`](REVENUE_CATEGORIES.md) |
| Budget by brand | `BudgetScope::BRAND` | done |
| Budget by product category | `BudgetScope::PRODUCT_CATEGORY` | done |
| Budget by business activity | `BudgetScope::BUSINESS_ACTIVITY`, over §15's profile | done, exact for a single-activity company and refused by name for a mixed one |
| Actual versus budget | `BudgetProgress::period()` → `budget`, `actual` | done |
| Variance | `variance`, `variance_percent` | done |
| Percentage achievement | `achievement_percent`, on an earning budget | done |
| Budget consumption | `consumption_percent`, on a spending budget | done |
| Remaining budget | `remaining` | done |
| Forecast year-end performance | `BudgetProgress::year()` → `forecast`, `forecast_variance` | done, as a straight-line run rate that says so |
| Overspending alerts | `BudgetDetector`, notification type `budget_overspent` | done |
| Recurring monthly budgets | `BudgetPlan` with `cadence = monthly` | done |
| Annual plans | `BudgetPlan` with `cadence = annual`, split across twelve months | done |
| Separate from accounting records | Two local tables, no mirror column, nothing written to Odoo | done |
| Company and sensitive-financial permissions | `CompanyScoped` + two permission layers — §11 | done |

Ten routes under `/api/v1/budgets`, all behind `dashboard.view` and then `targets.view` to
read or `targets.manage` to change, with the export additionally behind `reports.export`:

```
GET    /api/v1/budgets                 the budgets in scope, measured
GET    /api/v1/budgets/measures        what can be budgeted, for this reader
GET    /api/v1/budgets/plans           the recurring plans
POST   /api/v1/budgets                 set one budget
PATCH  /api/v1/budgets/{budget}        change its amount, currency, alert share or note
DELETE /api/v1/budgets/{budget}
POST   /api/v1/budgets/plans           create a plan and generate its twelve months
PATCH  /api/v1/budgets/plans/{plan}    change the plan and regenerate
DELETE /api/v1/budgets/plans/{plan}
POST   /api/v1/budgets/export          csv, xlsx or pdf
```

§37 says *extend existing target management*, so the screen permissions are the ones targets
already used rather than a new pair. No permission was added for §37.

---

## 2. Two tables, because a plan and a period are not the same thing

`budget_plans` holds the owner's intention — *marketing should cost 6,000 KWD a year* — and
`budgets` holds the twelve rows that intention becomes. They are separate tables because they
answer different questions and are edited at different moments: an annual figure is revised
once, a single month is revised when something happens in that month.

Every row in both tables names exactly one company. `company_id` is `NOT NULL` with a
cascading foreign key, and both models are `CompanyScoped`, so a budget belonging to another
company is not hidden from a reader — it is not in the result set at all, and its id resolves
to a 404 rather than a 403. That is the isolation V3 §5 asks for: structural, not filtered.

Neither table has a mirror column, an Odoo id or a sync checkpoint. Nothing in §37 is
mirrored and nothing is written to Odoo. Every answer carries the warning
`a_budget_is_a_plan_and_not_a_record` — *"Budget figures are this platform's own management
plan. They are never written to Odoo and are never added to an accounting figure."* — on
every response, including the ones that are entirely refused, because the sentence is about
what the table is, not about whether this particular answer worked.

### `plan_amount`, and why it exists

`budgets.plan_amount` records what the plan last wrote into that month. It exists because the
first attempt at regeneration tried to *infer* which months the owner had touched, by
comparing each month against the plan's current monthly figure. That works until the annual
figure changes — then every month the plan had ever written stops matching, every month reads
as hand-edited, and raising the annual budget updates nothing. Recording is not inference: a
month is the owner's exactly when `amount` differs from `plan_amount`, and a regeneration
leaves those alone with a reason the response carries.

---

## 3. The actual is never recomputed

This is the rule the whole of §37 is built on. A budget's actual is read by asking
`QueryEngine` for the measure's own metric, over the scope's own dimension, for the budget's
own period:

```php
AnalyticsQuery::fromArray([
    'metrics'    => [$subject->measure],
    'dimensions' => [],
    'grain'      => $periodType,        // month, quarter or year
    'filters'    => $subject->filters(), // always company, plus the scope's dimension
    'limit'      => AnalyticsQuery::MAX_LIMIT,
    'totals'     => false,
], $user, $range)
```

One grained query per group of budgets, not one per budget, and the rows come back keyed by
bucket. A marketing budget's actual is therefore the same figure the expense breakdown screen
publishes for marketing, to the fils, because it is the same query. There is no second
aggregation path to drift from the first.

It also means the engine's refusals arrive intact rather than being flattened into a nought.
A month before the imported history carries `before_coverage`; a company the reader cannot see
carries `no_company_in_scope`; a measure the reader cannot read carries `not_permitted`. Each
one travels to the period row, the year row, the export cell and the alert, keeping its own
reason. **Nothing missing is ever nought** — V3 §58's rule, and the reason a zero budget
yields `no_target_set` instead of a division.

A kind of expense only an owner can sort — every one of them but cost of revenue and depreciation,
which Odoo types itself — is measured once an account was given to it. Until then its actual is
`accounts_not_classified` and so is everything worked out from it: the engine would find no line and
answer nought, and nobody has said that nothing was spent.

### The budget for legal and compliance costs

`legal_and_compliance` is a kind of expense like the others. Its budget is set, read and changed
where those costs are read, on `/legal/controls/legal_cost_forecast` of the web and the phone, each
set of books with its own (`GET /api/v1/legal/entities/{entity}/cost-budget`). Beside what was spent
stands what is still to be paid until the end of the year: the costs that were agreed and the fines
that were imposed, as the cash statement reads them from the legal register, each on its day. The two
are not added, because the bill for an agreed cost may be in the books already and nothing ties them.
What fell due earlier with no payment recorded, and a fine without a last day, are counted and named
as left out.

---

## 4. Measures are derived from the registry, and that found a defect

`BudgetMeasure::all()` is not a list. It is every metric in `MetricRegistry` where
`isMoney() && aggregation === Aggregation::ADDITIVE` — **28 measures**, 19 of them things to
earn and 9 things to spend. A second list beside the registry eventually disagrees with it;
the §36 mutation run had already shown what that costs.

The rule excludes what it should without naming anything: balances (`inventory_value`,
`outstanding_balance`) are semi-additive and cannot be budgeted by month, ratios
(`margin_percent`) are not money, and counts are not money either.

**Direction is read, not restated.** Whether a measure is something to reach or something to
contain comes from the registry's own `higherIsBetter`. Asking that question of all 28
measures exposed a real defect in shipped code: `purchase_cost`, `purchase_cost_incl_tax` and
`purchase_total` had never been marked, so they inherited the default and a 40% rise in
supplier commitments drew a green arrow on the purchasing screen. All three are now
`higherIsBetter: false`, which also moved `tools/screens/fixtures/analytics-metrics.json` by
exactly three lines.

A limitation that follows from the same rule and is not fixed: a money metric the registry has
not marked as a cost reads as something to reach. `tax_paid` is the clearest case — it is
budgetable, and it is classed as an earning budget, which is wrong in meaning if right in
mechanism. The fix belongs in the registry, where the flag lives, not in a list inside §37.

---

## 5. The six scopes, and the one that had to be built before it worked

`BudgetScope` declares all six of §37's subjects, and all six can now be measured.

`revenue_category` shipped in the first half of this work **declared and refused by name**, with
its reason in both languages — *"Income accounts are not classified yet, so there is nothing to
measure a revenue-category budget against."* §26 had built an expense-account classification and
nothing equivalent for income, and with no fact source over income lines the explorer could not
group ledger revenue at all, so a revenue-category budget had nothing to be compared against.

Declaring and refusing was the §36 pattern for the eight unmodelled levers: a subject the
specification names is listed and refused by name, because a reader who cannot find
`revenue_category` in the catalogue cannot tell whether it was considered. It was also a promise,
and the second half of this work kept it. `RevenueCategory`, `revenue_account_categories`,
`RevenueClassification`, `FactSource::INCOME_LINES`, the `ledger_revenue` metric and the
`revenue_category` dimension are documented in [`REVENUE_CATEGORIES.md`](REVENUE_CATEGORIES.md);
`UNSUPPORTED` is now empty, and lifting the refusal was emptying it.

`isSupported()` is derived from the one `UNSUPPORTED` map rather than restated, and
`catalogue()` derives both the flag and the sentence from the same place, so a scope cannot be
listed as supported in one response and refused in another. The map is kept rather than deleted:
the next scope §37's successors ask for will need the same treatment, and a table with no arms is
easier to read than a mechanism that has to be rebuilt.

One consequence worth stating. A revenue-category budget can only be set on `ledger_revenue`,
because that is the only measure the `revenue_category` dimension reaches — an invoice carries no
account, so `invoiced_total` cannot be cut that way. A reader who asks for one is told which
scopes their measure does support, by the same rule that governs every other measure and scope
pair (`supportsDimension()`, asked of the registry). Nothing about that is special to revenue.

Each scope names an explorer dimension, and a measure may only be budgeted by a scope whose
dimension that measure actually supports — `supportsDimension()`, asked of the registry, not
assumed. A reader asking for a brand budget on a measure with no brand dimension is told which
scopes that measure does support.

`business_activity` is a whole-company budget headed by the activity. It is exact for a
company recorded as doing one kind of business and refused by name for a company recorded as
doing several, because no imported record says which activity a sale or a journal line belongs
to. Guessing would be the fabrication V3 §58 forbids.

Scope members are read from real records, never invented: companies by `displayName()`,
expense categories from §26's catalogue, active brands in their own sort order, active product
categories by `complete_name`, and activities from the company's own profile filtered through
`ActivityRegistry`.

---

## 6. The arithmetic

Every figure below is `App\Domain\Money` — exact decimals through `brick/math`, six places
internally, published at the currency's own decimals (three for KWD). `Domain/Budgeting` is on
`FinancialEngineTest`'s engine list, so a float cannot reach any of it.

| Published as | Is |
|---|---|
| `budget` | the stored amount, converted to the reporting currency at the period start |
| `actual` | the engine's own figure for that bucket |
| `variance` | actual − budget, always in that order. Whether a positive variance is good news is a separate published field, because a sign that changes meaning with the measure is a sign a reader has to decode |
| `variance_percent` | variance ÷ budget |
| `achievement_percent` | actual ÷ budget, on an earning budget only |
| `consumption_percent` | actual ÷ budget, on a spending budget only |
| `remaining` | budget − actual. An overspend leaves a negative remaining rather than nought, because nought would read as a budget exactly used up |
| `expected_to_date` | the straight-line share of the budget for the days elapsed — §7 |
| `favourable` | whether the variance is in the good direction, read from the measure's own direction |
| `status` | `on_track`, `at_risk`, `over`, `met`, or `unknown` — §8 |

`achievement_percent` and `consumption_percent` are the same division read in opposite
directions. §37 names both, and publishing both keys on every budget would be two names for
one number: each budget publishes the one that means something for its direction, and names
which. A reader who wants the other reads the same ratio the other way.

The stored amount is converted through `MoneySum` at the period start, not at today's rate, so
a budget set in AED for March is read against March. When a rate is missing the whole period
is withheld with `missing_exchange_rate` rather than compared at a guessed rate.

---

## 7. Expected-to-date is an estimate, and says so

A budget for September, read on the 17th, is not yet due in full. `expected_to_date` is the
straight-line share — 17 of 30 days — published as `Metric::estimated` with its basis in both
languages: *"Straight-line: 17 of 30 days of this period have passed."*

It is not an estimate in two cases, and does not pretend to be one. A period entirely in the
future carries `no_activity` rather than a figure. A period that has finished is `Metric::ok`
with basis `whole_period`, because by then the expectation is the whole budget and there is
nothing being apportioned.

No weighting by trading day, season or month length is applied. Straight-line is a stated basis
a reader can check, not a model of the business; a weighting would be a forecast wearing an
expectation's clothes.

---

## 8. Status, and what counts as an alert

A spending budget:

- `over` at 100% or more of the budget consumed,
- `at_risk` at or past the budget's own alert share,
- `on_track` otherwise.

The boundary at 100 is `>=` on purpose. The default alert share is 100%, and with a strict
`>` a fully consumed budget would be `at_risk` and never `over` — the default would describe
a budget that is spent as a budget that is nearly spent. An owner who wants a warning earlier
sets `alert_at_percent` to 80, which is what the column is for.

An earning budget is `met` at 100% or more. Below that it is only `at_risk` past the half-way
point of the period *and* more than ten points behind the even run-rate: a revenue budget is
not behind on the second day of the month, and saying so would train the owner to ignore the
word. That is the same threshold and the same half-way rule `TargetDetector` already applies
to sales targets — two different answers to *is this behind* would be worse than either.

A period whose budget or actual is withheld is `unknown`, and every figure that would have
been derived from them carries the reason the withholding came with. It is not `on_track`.
A budget nobody can measure is not a budget that is going well.

---

## 9. The year-end figure is a run rate, not a forecast

**The year is the year.** `year` and `forecast` are worked out from every budget of the same subject in
that year, whichever month, quarter or list is on the screen. A figure worked out from an estimate is an
estimate, and the screen, the report, the export and the alert each say so.

`forecast` is the year to date scaled to the whole year by elapsed days. It is
`Metric::estimated` with its basis stated twice over:

> Straight-line run rate: the year to date, scaled to the whole year. Not a forecast of future
> trading, and not an accounting figure.

Three states, because a run rate is not always honest:

- fewer than **28 elapsed days** of the year → `insufficient_history`, with the detail *"Only
  N of M days of the year have passed. A run rate needs at least 28."* Scaling eleven days to
  365 is a number with no information in it.
- the year complete → `Metric::ok` with basis `whole_year`. There is nothing to extrapolate.
- otherwise → the estimate, with `forecast_variance` beside it against the year's budget.

The year row also carries the days elapsed, the days in the year and how many periods were
actually budgeted, so a reader can see that a "year" built from four budgeted months is four
budgeted months.

---

## 10. Recurring monthly budgets and annual plans

One table, one flag. `cadence = monthly` means the amount is per month and twelve identical
months are generated. `cadence = annual` means the amount is for the year, divided by twelve
with the remainder on the last month, so the twelve months sum to the annual figure exactly —
`BigDecimal`, rounded down eleven times with the difference carried, never twelve roundings
that miss by a fil.

Regeneration runs in one transaction and reports `created`, `updated` and `kept`. A month is
kept — not overwritten — when the owner has edited it by hand, which `plan_amount` makes a
recorded fact rather than a guess (§2), and the response says so in both languages: *"This
month was set by hand and has been left as it is."*

A budget may also exist with no plan at all. A single month set directly has
`budget_plan_id = null` and `plan_amount = null`, and no plan will ever touch it.

---

## 11. Permissions, isolation and writes

Two layers, and they do different jobs.

**The screen.** `targets.view` to read, `targets.manage` to change — the permissions target
management already used, because §37 says to extend it.

**Each budget.** The measure's own metric permission decides whether that budget may be read at
all, and an expense-category budget on payroll needs `finance.view_payroll_expenses` besides,
exactly as the expense screens do. A budget whose measure the reader cannot read is **removed
from the query** rather than withheld, because a withheld row still discloses that a budget on
that measure exists, and V3 §27 lists aggregates and saved views among the paths that must not
leak. `BudgetProgress::refusal()` keeps the withholding path as well, and it is tested
directly, because the engine is also called by the alert detector where the query is built
elsewhere.

**Writes.** Setting a budget checks the measure permission, every `BudgetSubject::problems()`
sentence, the extra permission for a sensitive category, and that `company_id` is one of the
companies the request resolved. A clash on the unique subject key is a 422 naming
`budget_exists`, not a silent overwrite. Every create, change and delete is written to the
audit log as `budget_created`, `budget_updated`, `budget_deleted`, `budget_plan_created`,
`budget_plan_updated`, `budget_plan_deleted`.

Nothing in §37 writes to Odoo, and no budget figure is added to an accounting figure anywhere.

---

## 12. Alerts

`BudgetDetector` answers §37's *overspending alerts*. It is per-user, like `TargetDetector`:
for each active user holding `targets.view` it resolves that user's own company context,
narrows to the spending measures that user can read, loads the budgets whose period contains
today, measures them through the same `BudgetProgress`, and raises a candidate for each period
whose status is `over` or `at_risk`.

- `over` → severity `warning`, *"Budget spent"*
- `at_risk` → severity `info`, *"Budget nearly spent"*

Both bodies name the percentage and the days left, in both languages. The dedupe key is
`budget_over:<id>:<start>` or `budget_at_risk:<id>:<start>`, so a budget raises each state once
per period rather than once a day, and an escalation from nearly-spent to spent is a new alert
rather than a silent change. Every alert's data carries
`the_budget_is_not_an_accounting_figure: true`.

The notification type `budget_overspent` sits behind `targets.view` and is configurable, with
no thresholds of its own — the threshold is the budget's `alert_at_percent`, which is where the
owner already set it.

---

## 13. The export

Nineteen columns, behind `reports.export` as well as `targets.view`, through the same
`ReportRunner` every other export uses, and returning 201 with the file recorded.

A withheld figure is an **empty cell**, never a nought, with its reason collected once in the
notes column. A file travels much further from its label than a screen does: dropping the
refusals would turn *"this month is before the imported history"* into a file that looks
complete and reads as a measured nought.

Four fixed notes ride on every export, in both languages: that these are the platform's own
management plan, that they are never written to Odoo, that the run-rate and expected-to-date
figures are straight-line estimates, and that an empty cell is not a nought.

---

## 14. What is not built

- **A revenue-category budget on an invoice figure.** `ledger_revenue` is the only measure that
  can be cut by revenue category (§5). Invoiced revenue would need the classification on the
  invoice line's own account, which the mirror does not carry.
- **The classification screens.** The API for both charts exists; neither has a Vue or Flutter
  surface yet. See [`REVENUE_CATEGORIES.md`](REVENUE_CATEGORIES.md) §8 for what else is not built
  on the income side.
- **A budget screen.** §37's API is complete and has no Vue or Flutter surface yet; that sits
  in M8 with the other §27–§47 screens. Nothing here is `code-only` — the API was exercised
  through HTTP in tests — but nothing here has been seen by an owner either.
- **Weighted expectations.** Straight-line only (§7).
- **Cost direction for unmarked money metrics** — `tax_paid` and its kind read as earning
  budgets (§4). The fix is a registry one.
- **Budgets by quarter and year are stored and measured, but no plan generates them.**
  `BudgetPlan` generates twelve months; a quarterly or annual budget is set directly.

---

## 15. Verification

Every line below is a command run in this repository with its output read.

| Check | Result |
|---|---|
| `php artisan migrate --force` | `2026_12_18_060000_let_the_owner_plan_what_each_company_should_earn_and_spend` migrated |
| `php artisan route:list --path=budgets` | 10 budget routes registered |
| `php artisan premier:openapi` | 160 paths, 210 operations |
| `php artisan premier:openapi --check` | up to date |
| `php artisan test --filter=BudgetProgressTest` | 26 passed, 209 assertions |
| `php artisan test --filter=BudgetApiTest` | 29 passed, 192 assertions |
| `php artisan test --filter=BudgetAlertTest` | 10 passed, 46 assertions |
| `php artisan test --filter=Architecture` | 55 passed, 1001 assertions |
| `php artisan test` | **2684 passed, 1 skipped, 31,788 assertions** (421.57 s) |
| `vendor/bin/pint` | clean |

Then, with the revenue-category half (see [`REVENUE_CATEGORIES.md`](REVENUE_CATEGORIES.md) §9 for
its own checks):

| Check | Result |
|---|---|
| `php artisan test --filter=Budget` | 102 passed, 611 assertions |
| `php artisan test --filter="Architecture\|ExpenseBreakdown\|Intelligence"` | 950 passed, 8,464 assertions |
| `php artisan test` | **2726 passed, 1 skipped, 32,250 assertions** (405.44 s) |

**65 tests for §37's first half, and 42 more for the revenue-category half — 107 in all.** The fixture (`BuildsABudgetLedger`) freezes time at 17 September 2026 in
Kuwait and posts a real ledger: rent 1,000, salaries 3,000 and marketing 500 a month for nine
months (marketing 900 in September), customer invoices of 20,000 a month (11,000 in
September), and a second company with 8,000 of rent and a 50,000 invoice. The documented
figures the tests assert against are September operating expenses **4,900**, nine months
**40,900**, and nine months invoiced **171,000** — each one checkable by hand from the fixture.

What the tests cover beyond the happy path:

- a budget's actual equals the explorer's own figure for the same question,
- a month before the imported history is `before_coverage` and not a nought,
- a zero budget is `no_target_set` and not a division,
- a missing exchange rate withholds the period rather than comparing at today's rate,
- fewer than 28 elapsed days withholds the run rate,
- a payroll expense-category budget is invisible without `finance.view_payroll_expenses`,
- another company's budget id is a 404 and not a 403,
- a mixed-activity company's activity budget is refused with its reason,
- raising an annual plan updates the eleven months it wrote and keeps the one the owner
  edited,
- the export leaves a withheld figure empty and names the reason in the notes.

### Corrections this work made to shipped code

- Three purchasing metrics were unmarked and read as good news when they rose (§4), with
  `tools/screens/fixtures/analytics-metrics.json` regenerated to match.
- `Domain/Budgeting` added to `FinancialEngineTest`'s engine list, so §37's variance,
  remaining, consumption and run-rate arithmetic is held to the no-floats rule like the rest of
  the engine.
