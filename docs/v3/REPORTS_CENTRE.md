# Reports Centre

> V3 §47. Fifty-four reports in nine sections, the nineteen V3 added among them, and the three
> rules none of them is allowed to break: a report is not a way around the company boundary, a
> figure in a report is the engine's figure, and a report an Arabic reader opens is in Arabic to
> the last cell.

---

## 1. What §47 asks for, and where each part is

| §47 asks for | Where it is | State |
|---|---|---|
| Multi-connection overview | `connection_overview`, on the new `connection` dimension | Done — §3 |
| Company comparison | `company_comparison` | Done — §3 |
| Company-specific sales | Every sales report, narrowed by the scope selector | Done — V2.1 |
| Company-specific financial statements where supported | `financial_summary`, per company in scope | Done — V2.1 |
| Expense reports | `expenses_over_time`, `expenses_by_category` | Done — §4 |
| Budget variance | `budget_variance`, from `BudgetProgress` | Done — §5 |
| Subscription revenue | `subscription_revenue` | Done — §4 |
| Subscription renewals | `subscription_renewals`, from `RenewalSchedule` | Done — §5 |
| Churn | `subscription_movement`, the bridge's churn rows | Done — §5 |
| Retention | `subscription_retention`, from `SubscriptionCohorts` | Done — §5 |
| ABC analysis | `abc_analysis`, from `AbcEngine` | Done — §5 |
| Demand forecasts | `demand_forecast`, from `Outlook` | Done — §5 |
| Smart Reorder | `smart_reorder`, from `ReorderEngine` | Done — §5 |
| Supplier performance | `supplier_performance` | Done — §4 |
| Cash flow forecasts | `cash_flow_forecast`, from `CashFlowEngine` | Done — §5 |
| Scenario comparisons | `scenario_comparison`, from `ScenarioComparison` | Done — §5 |
| Data quality | `data_quality`, from `QualityCenter` | Done — §5 |
| Synchronisation completeness | `sync_completeness` | Done — §5 |
| Odoo reconciliation | `odoo_reconciliation` | Done — §5 |
| AI benchmark results | `ai_benchmark` | Done — §5 |
| Dynamic report selection | `ReportDefinition::jsonSerialize()` carries filters, metrics, columns, charts and sorting | Done — V2.1 |
| Drilldown links | `DrilldownRegistry`, from an analysis row | Done — V2.1 |
| PDF, XLSX and CSV where appropriate | `ReportFile`, every report in every format | Done — §7 |
| Exports preserve the actual scope and filters | The export runs the same executor with the same context | Done — §2 |
| Forecasts and simulations labelled clearly | `basis`, `method`, and the methodology on each | Done — §6 |

---

## 2. The boundary, stated once

A report is a **named question**, not a grant. Three things happen before a row is built, in
this order, and each of them can refuse:

1. **The scope selector.** `ScopeSelection` resolves which companies this request is about.
   Naming more than one, or `all`, needs `reports.view_combined`, and a reader without it who
   names several is **refused** — 403, `combined_scope_forbidden` — rather than quietly narrowed
   to the companies they may see. A report asked for two companies and built from one would be
   labelled with both, so an error is the kinder answer. A request that names nothing lands on
   the selection the reader last made, re-validated on the way out: the companies they chose, if
   they may still see all of them and — where that is more than one — still hold
   `reports.view_combined`, and otherwise the first company they may see. So a reader without the
   permission is never on more than one company, while a reader who has it stays on the
   combination they chose until the access or the permission goes, and then falls back to a
   single company rather than to whichever part of the combination is still allowed. §7 asks for
   two things here: *default* to one company, and remember the reader's previous valid selection.
   A combination the reader chose for themselves is the second of those, not a breach of the
   first. A queued export re-resolves the scope stored with it when it runs, so a combination
   whose permission has since been withdrawn fails with a sentence saying so instead of arriving
   narrowed. `ScopeSelectionTest` pins all four — the silent request that lands on one company,
   the named combination refused, `companies=all` refused, and
   `a_remembered_combination_stops_working_when_the_permission_is_revoked` for the fallback — and
   `QueuedScopeTest` pins the export and the scheduled delivery.
2. **The report's own permission.** `ReportDefinition::permits()`. A reader who does not hold it
   gets **404, not 403** — which reports exist is itself information about a business, so a report
   they may not run is one that, as far as they can tell, is not there. It is absent from the
   catalogue too, not merely refused at the door.
3. **The figure's permission, again, inside the engine.** Every metric re-authorises per reader.
   A report cannot smuggle a figure past the registry by naming it in a list.

Then the rows are narrowed by `company_id IN (...)`, in SQL, on the fact table. Not in the
interface, not in a scope the client sends, not by a filter the export could drop.

`V3ReportFamiliesTest` holds each of these against the families V3 added: a reader holding one
company gets one row from `company_comparison` and not the other's; a reconciliation check or a
completeness check filed against a company out of scope is not a row; a benchmark run that
exercised a company out of scope is unreadable, because a benchmark answer is built out of
figures and an out-of-scope figure does not become readable by being in an answer about a model.

---

## 3. The two kinds, and why the new families are split between them

**Analysis reports** (`KIND_ANALYSIS`) name metrics and dimensions, and the intelligence engine
computes them. `company_comparison` and `connection_overview` are these: six figures, cut by
company or by connection. Their `source:` is advisory — each metric resolves its own fact source,
so a report may mix sources, which is how one row can carry revenue from the sales lines and
collections from the payments in the same breath.

`connection` is a dimension added for §47, mirroring `company` across all fifteen fact sources.
It groups rows the company filter has **already** narrowed: a connection the reader holds no
company in has no row, because the filter runs before the grouping does. That ordering is what
makes the dimension safe to offer at all, and `ReturnedGoodsQueryTest` asserts the two
dimensions this platform still refuses on a returns report — `location` and `supplier` — have not
joined it.

**Record reports** (`KIND_RECORDS`) read rows: either a query `RecordSource` builds, or a closure
that asks an engine and shapes its answer into rows. The engine-backed ones — ABC, Smart Reorder,
the outlook, cash flow, scenarios, the bridge, cohorts, budgets, quality — never recompute
anything. They ask the same engine the screen asks and print its answer. A report that added up
its own revenue would be a second definition of revenue, and the business would have two.

---

## 4. Availability: a report that cannot be answered says so

`ReportAvailability` resolves each report's declared requirements against what has actually been
mirrored for the companies in scope. Six requirements were added for §47 — `expenses`,
`subscriptions`, `budgets`, `reconciliation`, `completeness`, `benchmarks` — each with a bilingual
reason, and `resolve()` throws on a requirement nobody declared, so a new report cannot be added
without saying what it needs.

An unanswerable report stays **in the catalogue**, marked unavailable with the reason. It does not
vanish: a report that disappears leaves the owner wondering where it went, and a report that
answers an empty table where it has no data is worse — an empty table reads as nought, and nought
is a figure. `subscription_revenue` on a database with no mirrored subscriptions returns
`available: false` with `missing_requirements: ["subscriptions"]`, in both languages.

---

## 5. The §17 families, and what they will not invent

| Report | Engine | What it refuses to make up |
|---|---|---|
| `subscription_renewals` | `RenewalSchedule` | Only contracts Odoo marks as billing, with a `next_invoice_date` it wrote. No contract is projected forward. |
| `subscription_movement` | `SubscriptionMovement` | Six amounts that must add up, and four rates. A window this platform did not observe reports **every** figure as unavailable with the reason — never as nought. |
| `subscription_retention` | `SubscriptionCohorts` | A month before observation began is `unobserved`, with no figure, not a retention of nought. The two look nothing alike to a business and are never printed alike. |
| `demand_forecast` | `Outlook` | Measured points are marked `measured`, projected ones `projected`, with the method named. A band is drawn only where the method had errors to measure one from. |
| `cash_flow_forecast` | `CashFlowEngine` | The closing balance with and without the owner's own assumptions, in separate columns. |
| `scenario_comparison` | `ScenarioComparison` | Baseline and simulated side by side, never the simulation alone. |

---

## 6. Every cell in the reader's own language

A report is read in Arabic more often than in English here, and a cell has three ways of carrying
a word. §47 made all three work on all three surfaces — the web table, the handset table, and the
export files, which have no app to translate anything for them.

**A code with a vocabulary.** `ReportColumn::status($id, …, $set)`. The row carries Odoo's own code
— `sale`, `partial`, `unobserved` — and each surface looks it up: `StatusLabels::sets()` for the
files, `status.<set>.<code>` in the two web dictionaries and the handset's two maps. Seven
vocabularies were added for §47 (`figure_state`, `bridge_figure`, `cohort_state`,
`forecast_basis`, `forecast_method`, `quality_certainty`, `budget_status`), two of them read from
the classes that already own those words — `ForecastMethod::label()` and `SubscriptionState` —
rather than restated, because a second copy is a second place for a word to drift.

**Prose this platform wrote.** `ReportColumn::localisedText()`. The row carries `<id>` and
`<id>_ar`, and every surface picks by language, falling back to the English rather than printing
a blank: a finding in the wrong language can still be read, and an empty cell reads as a finding
nobody made. The quality report's title, detail and remediation go this way, as do the metric
names in `affected_metrics` and the figure names in the scenario comparison.

**A value out of the mirror** — a customer's name, a document number — which is in whatever
language Odoo holds it, and is printed as it stands.

Each of the three falls back to printing the raw code or the English, silently. So
`StatusVocabularyCoverageTest` holds the three surfaces to the PHP vocabulary: every status column
names a set that exists, and every code in every used set is worded in both web dictionaries and
in both handset maps. Writing it found **thirteen vocabularies missing from the web dictionaries
and the same thirteen from the handset's** — the seven §47 added, and six that were already in
`StatusLabels` and on a declared column but had never reached a client: `tax_rate`,
`reconciliation_status`, `completeness_status`, `benchmark_case_state`, `quality_severity` and
`subscription_state`. Those cells had been printing `agrees` and `2_renewal` at readers in both
languages, on both clients, while the exported file said the words. They are filled, and the test
fails now rather than the next reader noticing.

---

## 7. Formats

`ExportTest::every_report_can_be_produced_in_every_format` runs all 54 reports in CSV, XLSX and
PDF — three formats against `ReportCatalogue::ids()`, so 162 export requests in one test, which is
why it sets the six-a-minute limiter aside rather than waiting on it. Each document is held to
four things: the export completes, it has a file, the file is not empty, and it begins with its own
format's signature — the byte-order mark a spreadsheet needs to read Arabic CSV, `PK` for a
workbook, `%PDF` for a PDF — so a writer that quietly produced CSV under an `.xlsx` name would be
caught. This paragraph read *159 documents* for a while, which was fifty-three reports in three
formats: the fifty-fourth was added to the catalogue without the multiplication being redone, which
is the way a count goes wrong in a document that is otherwise right. The PDF path needs a browser;
where none is installed the endpoint answers `pdf_unavailable` rather than a broken file.

A money cell in a file needs two things from its row: a raw numeric string, and a currency code
under the key the column names in `currencyFrom`. A file with two currencies in one column and no
way to tell which is which is how a total gets added across them.

---

## 8. What is not here

- **`ReconciliationController::show()` cannot show an earlier run.** The report lists checks from
  every run in scope, newest first; the screen that drills into one run shows the latest only.
- **`ai_benchmark` reports cases that have already been run.** Running a paid benchmark is §40's
  own authorised flow and no report starts one. Nothing in the Centre can incur a charge.
- **No report writes to Odoo, and none can.** Every source is the local mirror.

---

## 9. What V4 added

The Centre is still one catalogue, one runner, one writer and one row per file. V4 put these into it.

**Twelve reports.** Five statements in `finance`: `trial_balance`, `general_ledger`, `balance_sheet`,
`profit_and_loss` and `cash_flow_statement`. One in `tax`: `tax_working_paper`. And a category of its
own, `returns`: `vat_return`, `sales_tax`, `corporate_tax`, `withholding_tax`, `related_party` and
`transfer_pricing`.

- A statement is one per company, in the currency its books are kept in, and nothing adds two of
  them. Books that do not balance say by how much, and books not read back to a day do not state a
  balance for it (`Reporting/Statements`).
- A return names on every line the approved rule version it was worked out from. With none in force
  it is refused with the reason. No rate ships with the platform.
- The two related party reports hold what somebody declared and nothing guessed from a name.

**A period somebody chose.** A report marked `needsPeriod` answers 422 `period_required` without one.
A statement over a period nobody asked for would look like the answer to a question.

**Two formats for programs.** `xml` and `json`, on the reports that declare a shape. The shape is
published as a schema and the finished file is read back against it. One that departs from it is
thrown away and the row says failed (`Reporting/Files/ReportShape`).

**What a file is.** `ArtifactClass` has five kinds: a management report, an accounting statement, a
workpaper, a draft and an official accepted submission. The kind is on the row and at the head of the
file, and the last of them needs an acceptance on record, which the database checks.

**Reports people put together.** `CustomReport` keeps figures, what they are split by, the days and
the format, and answers for whoever opens it with their own companies and permissions. A figure that
was withdrawn stops it and is named.

**Files something rests on.** A closed period's package and a filing's documents are held: the pruner
passes them over for as long as the period or the filing stands on them. `zip`, `xbrl` and `ixbrl` are
written for those and are not offered by any report.

**Why there is no file.** `StoppedExport` says it in both languages. The row keeps what was recorded,
for whoever runs the server, and a fault's own text is not repeated to a reader.

**How it is drawn.** Both clients read the columns and draw a statement as a statement, a ledger
account by account and anything else as a list (`lib/reportShape.js`, `lib/models/reports.dart`).
