# `fin`: the engines of money

Classes are in `App\Domain\` unless they begin otherwise.

## 1. A figure: `Analytics\Support\Metric`, `Unavailable`
- Four states: `ok`, `estimated`, `range`, `unavailable`. Made with `Metric::ok(Money|BigDecimal|int)`, `::summed(MoneySum)`, `::estimated($v, $en, $meta, $ar)`, `::range($low, $high, $en, $meta, $ar)`, `::missing(Unavailable::X, $en, $ar)`, `::missingAs($other)`.
- Read with `isAvailable()`, `money()`, `decimal()`, `lowDecimal()`, `highDecimal()`, `explained()`, `basisIn($locale)`. Weakened with `doubted($en, $ar)`.
- **Every figure worked out from others ends with `->asSureAs(...$parts)`**, or it says it is sure when a part was not.
- Look for a reason before adding one: NO_COST_BASIS, INSUFFICIENT_HISTORY, NOT_PERMITTED, NEVER_SYNCED, BEFORE_COVERAGE, WORKED_OUT_FROM_AN_UNKNOWN, NOBODY_RECORDED_IT, BOOKS_IN_SEVERAL_ACCOUNTS, MONTHS_WITHOUT_ENTRIES. A new one stands in six places: constant and `describe()`, `en.js`, `ar.js`, `i18n.test.mjs`, both tables of `strings.dart` (`UnavailableReasonCoverageTest`).

## 2. Money, sums, rates: `Money`
- `Money::of|zero|fromDatabase`, `plus, minus, multipliedBy, dividedBy`; two currencies throw.
- `(new MoneySum($currency, CurrencyConverter::make()))->add($amount, $currency, $onDate, $companyId)`, closed with `Metric::summed()`.
- `CurrencyConverter::convert(Money, $to, $onDate, $companyId)`, `rateOn`, `rateAgeOn`. No rate within 31 days of the day throws `MissingExchangeRateException`. A day to come is converted at today's rate, and says so.
- `FinancialEngineTest`: money is added only in Money, Analytics, Intelligence, Reporting, Tax, Budgeting and a few named places, never with a float. New arithmetic of money goes into `Intelligence`, which imports neither `Legal` nor `Consolidation`.

## 3. Who asks, over which days
- `MetricContext::from(CompanyContext, DateRange, ?$currency)`, then `withCompanies([$ids])`, `withRange`, `withCurrency`, `can($permission)`, `fingerprint()`. `DateRange::of($start, $end)`, `->previous()`.
- **Budgets, plans and targets count January to December.** `Legal\Closing\FiscalAnchor` knows an entity's own year; nothing joins the two yet.

## 4. The figures of a period: `Analytics\Kpi\FinanceMetrics`
Each takes a `MetricContext`, asks its permission itself and gives a `Metric` over posted entries.

| Method | Permission | Not known |
|---|---|---|
| `netInvoicedSales`, `creditNotes`, `ledgerRevenue`, `collections` | finance.view | never synced; no rate |
| `costOfSales`, `grossProfit`, `grossMarginPercent` | finance.view_profit | no cost of sales posted; no margin where revenue is not positive |
| `operatingExpenses`, `unclassifiedExpenses` | finance.view_expenses | the unknown amount stands beside |
| `operatingProfit` | finance.view_profit | no cost of sales posted |
| `netProfit`: income less all expenses | finance.view_profit | stated without a cost of sales, doubted where goods were invoiced |
| `receivablesAsOf`, `receivablesAgeing`, `payablesAsOf`, `cashPosition` | each its own | |

- An expense whose kind the source does not say is **unclassified**: it stays in total expenses and net profit, and every figure it could change names the amount (`Analytics\Support\ExpenseBasis`). The kind is asked only by `AccountingEntryLine::kind()`, `kindSql()`, `whereKindIsNot()`, never by `account_type`. People settle it at `finance/account-kinds`.
- Operating expenses contain depreciation; for cash use the metric `cash_operating_expenses`.

## 5. Any figure by any dimension: `Intelligence\QueryEngine`
- `run(AnalyticsQuery $q, MetricContext $c): QueryResult`; `AnalyticsQuery::fromArray(['metrics' =>, 'dimensions' =>, 'grain' =>, 'filters' =>, 'limit' =>], $user, $range)`. At most 12 metrics, 3 dimensions, 500 rows. A row has `keys`, `labels`, `bucket`, `metrics[id] => Metric`.
- `MetricRegistry::ids()`, `permitted($user)`: some ninety, `operating_profit` among them. **`net_profit`, ageing, payables and bank balances are not**: those are methods of §4. Never put an order metric and a ledger metric into one ratio.
- `ComparisonEngine::run($q, $c, $mode)`.

## 6. Forecast of a series: `Intelligence\Forecast`
- `Outlook::project(AnalyticsQuery, MetricContext, $grain, $horizon, ?$method, ?$threshold)`: `history, projection, anomalies, meta`.
- `ForecastEngine::project(Series, $grain, $horizon, ?$force, $nonNegative): Projection` for any series; it checks itself on earlier points and refuses under four. Permission `dashboard.view_forecasts`.

## 7. Cash to come: `Intelligence\CashFlow\CashFlowEngine`
- `statement(MetricContext, Horizon, $basis, $scenario, ?SupposedOutflows): CashFlowStatement`: opening, buckets, closing, lowest and its day, shortfalls, a second chain with assumptions. `Horizon::of($from, $days, day|week|month)`, **at most 365 days**.
- In it: open invoices and bills, purchases committed, recurring costs (no depreciation), plans approved with `finance.plan_cash`. **No sales to come, no subscriptions.** `SupposedOutflows`: "and if we also paid this", kept nowhere.
- A missing permission breaks the chain and says which.

## 8. What-if: `Intelligence\WhatIf`
- `SimulationEngine::run(MetricContext, list<Assumption>)`, `under($baseline, …)`, `baseline($c)`: baseline, scenario, difference, break-even, sensitivity, all `estimated`. `Assumption::of($lever, $percent)`. Five levers are worked out: selling price, discount, sales volume, purchase cost, operating expenses; the others are refused. A price needs a volume beside it.
- One measured period changed once: no months, growth or investment.
- `ScenarioLibrary`, `ScenarioComparison::compare()` over `what_if_scenarios`: a scenario belongs to a **person**, sharing gives the question and never the figures. `what_if_scenario_runs` keeps inputs with a digest: the model for a paper that can be worked out again.

## 9. Budgets and targets
- `Budgeting\BudgetProgress::measure(list<Budget>, MetricContext, User)`: `groups {subject, periods, year}`, `warnings`; `toDate(BudgetSubject, $year, …): Metric`. `BudgetPlanner::generate(BudgetPlan)`. No version, approval or scenario on a budget.
- `TargetMetrics::progress($c, month|quarter|year)`: `confirmed_orders`, `net_invoiced_sales`, `gross_profit`, one progress each in `by_metric`; companies without a target in `without_target`.

## 10. Statements
- `Reporting\Statements\FinancialStatements::of($kind, Company, $from, $to): Statement`: `trial_balance, balance_sheet, profit_and_loss, cash_flow_statement`, one company, in the currency of its books. `isDrawn()`, `line($key)`, else `withheldBecause`. The caller asks the right: `ReportCatalogue::get($id)->whatIsMissing($user)`.
- **Books kept by hand**: `App\Providers\Legal\OwnStatements::of($kind, LegalEntity, $from, $to)`, `::figure($statement, $line): Metric`. No cash flow, no cost of sales. `Legal\Derived\OwnBooks::over($entity, $from, $to): ?EntriesRead`: `turnover()`, `profit()`, `state()`, `isVerified()`, `isKnownToBeShort()`, `saidOfTheState($locale)`.
- Completeness of such a month (`Legal\Books\MonthStanding`): `no_data, partial, unverified, reconciled, approved`. Only entries approved by another person count. Over unverified months a figure is an estimate; over months known to be short there is none. Right: `books.view_statements`, by company or entity.
- Never add the two kinds of books.

## 11. Groups: `Consolidation`
- `RunDesk::ask($group, $user, $kind, $reach, $ids, $from, $to)` queues a run; it ends COMPLETED or WITHHELD with `is_complete`, `is_reconciled`. `Governing::structure|policy|chart($groupId, $on)`: what is approved for a day. Permission `finance.view_consolidation`.
- **V5 reads finished runs.** A figure over several companies by `MetricContext` takes out internal transfers only, no other elimination and no minority share, and says so.

## 12. Subscriptions: `Business\Subscriptions`
- Now: metrics `recurring_revenue`, `annual_recurring_revenue`, `active_subscriptions`, `revenue_per_subscribed_customer`.
- `SubscriptionMovement::make()->bridge($c, $range)`, `->series($c, $range, 'month')`; `SubscriptionCohorts::retention($companies, $months)`, `::lifetime($companies)`; `RenewalSchedule::make()->dueWithin($companies, $days, $currency)`: a month's worth.
- **These give arrays, not `Metric`**, and take company ids on trust. Read `is_complete` and `incomplete` before a figure. Nothing is known before the first observation (`SubscriptionCoverage`, `SubscriptionSources::absenceReason($ids)`).

## 13. Who may see which account
`Business\LedgerDisclosure`: every line of the ledger is of one kind of ten (owners and loans, tax, stock, payroll, cost of sales, other expenses, income, receivables, payables, bank), or of none, and then it opens for whoever holds the permission of every kind. The permission is asked for **the company of the line**; `kindOf($alias)` and `permissionsFor($kind)` say which.
- `visibleByCompany($user, $companyIds)` → `narrowByCompany($query, $byCompany)`; what stays out: `withheldOf($query, $byCompany)`, in words `saidOfWithheld(…)`. A list or a sum that left something out says so and shows no balance.
- A whole ledger needs every kind (`ReportDefinition::journalPermissions()`); a file asks again when it is taken.
- A figure of the centre that rests on such lines carries their permissions, and says what is missing where they are not held. It is never summed over what the reader may see.

## 14. What V5 needs and nobody works out yet
Cash of a project by month beyond 365 days, break-even in time, payback, ROI, NPV, IRR, contribution (nobody records which costs vary), cost of acquisition, scenarios over months. Outlay, residual value and rate to discount are assumptions with who, when and source, never a silent default. Place: `Intelligence\Feasibility`, amounts in, `Metric` out; the records stand in `Strategy`.
