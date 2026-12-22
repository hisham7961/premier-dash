# The Reports Centre

مركز التقارير — the workspace where the owner asks for a report, reads it on screen, keeps
the setup, has it delivered on a cadence, and takes the file away.

This file is the authoritative description of how a report is declared, executed, saved,
scheduled and exported. It does not restate how a figure is calculated: that is
[`METRIC_REGISTRY.md`](METRIC_REGISTRY.md), and the engine behind it is
[`BI_ENGINE.md`](BI_ENGINE.md). The rule those two files exist to enforce applies here too —
**a report owns no arithmetic of its own**, so a figure in a report equals the same figure on
the dashboard rather than merely resembling it.

---

## 1. A report is a declaration, not a screen

`App\Domain\Reporting\Definition\ReportDefinition` is a readonly object with **27 declared
properties**. Everything the interface needs in order to redraw itself for a different report
is one of them, in both languages, because the owner reads Arabic.

| What it declares | Properties |
|---|---|
| Identity | `id`, `category`, `label`, `labelAr`, `description`, `descriptionAr` |
| Where the numbers come from | `kind`, `source` |
| Who may see it | `permission`, `sensitivePermission` |
| The question (analysis kind) | `metrics`, `dimensions`, `optionalDimensions`, `grain` |
| The rows (record kind) | `columns` |
| What the reader may change | `filters`, `sort`, `direction`, `visualisation` |
| What the reader may *not* change | `fixedFilters` |
| What it needs to exist | `requires` |
| How it may leave | `formats` |
| How it behaves under the switches | `respondsToTaxSwitch`, `respondsToCurrency` |
| How to read it | `methodology`, `methodologyAr`, `drilldown` |

Because the catalogue is data, **the page adapts on a report change without a reload**. Both
clients hold the whole catalogue after one `GET /api/v1/reports` and redraw from it.

### The two kinds

**`analysis`** — a question for the Business Intelligence engine: a list of metric identifiers
and the dimensions they are cut by. `ReportDefinition::definition()` turns it into the very
same `AnalysisDefinition` a saved analysis uses, which is why a report can be opened in the
Data Explorer and taken further without changing engine. The reader's own period and tax
presentation win over the declaration; the figures and the grouping come from it.

**`records`** — rows of the local mirror: an order register, a stock position, a delivery log.
There is no aggregation to get wrong, but there are columns a reader may not be allowed to
see, so **each column declares its own permission** and is dropped from the header as well as
the body when the reader lacks it.

`dateBasis()` names the date a report measures on — order date, invoice date, payment date —
so the reader is never left guessing which day a figure belongs to.

---

## 2. The catalogue

Thirty-four reports in five categories, declared in `ReportCatalogue`. This is the V2 catalogue;
what V3 and V4 added is in [`../v3/REPORTS_CENTRE.md`](../v3/REPORTS_CENTRE.md).

| Category | Reports |
|---|---|
| `sales` (7) | `sales_over_time`, `sales_by_customer`, `sales_by_product`, `sales_by_brand`, `sales_by_category`, `sales_by_salesperson`, `sales_orders` |
| `finance` (7) | `invoiced_over_time`, `invoices`, `receivables_ageing`, `collections_over_time`, `payments`, `returns_and_credits`, `financial_summary` |
| `tax` (14) | `tax_summary`, `tax_over_time`, `tax_by_rate`, `tax_by_group`, `tax_by_category`, `tax_as_recorded`, `tax_by_customer`, `tax_by_supplier`, `tax_by_fiscal_position`, `zero_rated_sales`, `untaxed_sales`, `tax_documents`, `tax_reconciliation`, `tax_settings_review` |
| `inventory` (4) | `inventory_balances`, `stock_by_warehouse`, `expiring_lots`, `deliveries` |
| `catalogue` (2) | `products`, `purchase_orders` |

The tax section is described in full in [`TAX.md`](TAX.md), including why none of its reports
is a tax return.

A report the reader's role does not permit is **absent from the catalogue and answers 404, not
403**: which reports exist is itself information.

---

## 3. Availability — the honest unavailable

`ReportAvailability` resolves each report's `requires` list against what has actually been
imported, memoised per request and cached for 300 seconds, so a catalogue of thirty-four cards
asks once and still notices a sync.

A report whose source data is not in the mirror is **still listed**, because hiding it would
leave the owner wondering where it went. It is listed as unavailable, with the reason in both
languages, and it cannot be run. This is section 19 of the brief: *reports with insufficient
or unsupported source data must clearly state their availability limitations; do not create
fake working reports.*

An unavailable report is not an error and it is not a zero. The distinction between **verified
zero** and **not imported** is the registry's, and the Reports Centre inherits it unchanged.

---

## 4. Running one

The reader may change, within what the report declares:

* **the grouping** — `dimensions` plus any of `optionalDimensions`;
* **the bucket** — `grain`, or `auto`, where the server chooses the bucket from the period and
  says which it chose, and **only on a report that offers `grain` among its `filters`**;
* **the sort column and direction** — applied **across the whole filtered dataset, not the
  page in hand** (section 9). A record report's sort map is `RecordSource`'s, and an entry in
  it orders **what the column shows**, not the raw storage behind it. Where the two differ the
  entry is an expression: the tax register's `rate` column displays either a recorded
  percentage or one of three named absences, so it sorts on
  `case when taxes.amount_type in ('percent', 'division') and taxes.amount is not null then
  taxes.amount end` — ordering only the rows that show a percentage and leaving the absences
  together at one end, instead of ordering a group tax's stored `0.0000` among the zero rates
  and a fixed 2.5 per unit between 0% and 5%;
* **the page size** — server-side pagination throughout;
* **the drawing** — one of `table`, `bar`, `line`, `area`, `donut`, starting from the report's
  own `visualisation`;
* **the global filters** — period, companies, currency and tax presentation, from the same
  filter engine every other screen uses. A report that cannot honour a filter does not offer
  it: an ignored filter reads as a filter that found nothing.

**Within what the report declares** is enforced, not merely documented. `ReportRunRequest`
checks the *shape* of every override once — `grain` against `Grain::all()`, `dimensions` as
strings — and it has no per-report rules, so the enforcement is `ReportExecutor`'s:
`chosenDimensions()` drops a grouping the report never declared, and `chosenGrain()` drops a
bucket the report does not offer. Both fall back to the report's own declaration rather than
refusing, because an override nobody declared is not a reader's mistake to be punished with a
422. Before `chosenGrain()` existed, `stock_by_warehouse` — four semi-additive figures, no
`grain` filter — answered 200 and the same request with `grain=month` appended answered 422.

The two write paths answer differently, and deliberately: `SavedReport::fromInput()` **refuses**
a grain the report does not offer, with *"This report does not offer a bucket size"*, because
storing a setup is a deliberate act of configuration and a silent drop would save something
other than what was asked for. Measured on `stock_by_warehouse` with `grain=month`: the save
422s, the schedule 422s, the ad-hoc run answers 200.

The property behind that, and the reason the engine was right to refuse: **a balance is never
bucketed over time**, because the same unpaid invoice or the same stock on hand would be
counted again in every bucket it survives into. `ReportCentreTest::no_report_can_be_asked_to_bucket_a_balance_over_time`
holds the whole rule — for every analysis report, if any declared metric's aggregation forbids
a time grain the report must neither fix a grain nor offer one, **and must still answer 200
when sent one anyway**. A ratio is checked through its components too: a percentage computed
over a balance is a balance wearing a percentage sign, and the engine cannot see that from the
ratio's own `RATIO` aggregation.

One figure does read a balance alongside a time series, deliberately and with it said out
loud. `invoiced_over_time` declares `collection_rate`, whose numerator `settled_amount` is
invoiced value less what is **still** unpaid today. So the collected share of a past period is
a *recovery rate for that period's invoices as they stand now* — it rises when a payment lands
years later, without any past date changing — and not that period's collection performance.
The report's `methodology` and `methodologyAr` say exactly that; `ReportCentreTest::the_collected_share_is_a_recovery_rate_as_at_today_and_the_report_says_so`
pins both the movement and the disclosure.

`AnalyticsQuery::MAX_LIMIT` caps one question at 500 rows. Longer answers are paged, never
truncated silently.

---

## 5. Saved setups

`GET|POST /api/v1/reports/saved` and friends. A saved report stores **a question, never an
answer and never a grant**.

* The stored `definition` is validated structured configuration: report id, groupings, bucket,
  sort, direction, page size, drawing, period. **No page number. No SQL. No user code.**
* `backend/resources/js/lib/savedReport.js` is the single place the web decides that shape;
  `mobile/lib/models/reports.dart` mirrors it. A node test and a Flutter test each assert
  that a page number and an `sql` key are never part of a setup.
* **The report's permission and the reader's companies are resolved again on every execution**
  (`POST /reports/saved/{id}/run`), which is what makes a saved setup safe to keep and safe to
  share. A setup saved while a reader could see a company does not survive that access being
  withdrawn.
* A setup saved before a report's default drawing was recorded opens as that report is drawn
  today, rather than as a table.

---

## 6. Standing deliveries

`ReportSchedule` — a local row holding a question and a cadence, never an answer and never an
authority. Nothing is ever written to Odoo.

* Cadences: `daily`, `weekly`, `monthly`. A monthly day is capped at **28** (`LAST_SAFE_DAY`)
  so every month has one. The hour is the owner's own hour, in Asia/Kuwait.
* `premier:deliver-scheduled-reports` runs on the scheduler. For each due schedule it computes
  a **slot** and claims it with a single conditional `UPDATE` on `last_slot`. A second worker,
  a retry or an overlapping run claims nothing and delivers nothing: **one file per slot**.
* Before anything is written, the delivery revalidates the owner from scratch — account still
  active, still permitted to export, still permitted to see the figures in this report, still
  has company access, and the server can still write the format asked for. Each failure is
  recorded against the schedule in words the owner can act on, not as a silent skip.
* A delivery that throws keeps its slot claimed and records one failure. An hourly scheduler
  that retried a bad report would otherwise produce a failure every hour until somebody
  looked.
* Failure reasons pass through `Redactor::string` before they are stored or printed, so no raw
  exception text reaches a stored row, the console or the owner's screen. A test
  (`ReadOnlyGuaranteeTest`) enforces that for every exception message in the codebase.
* The schedule list shows the real outcome of the last run — `delivered`, `skipped`, `failed`,
  or never run — on both clients.

---

## 7. Exports

A report offers `csv`, `xlsx` and `pdf`, or fewer, and some also `xml` and `json`. Both clients
default a *delivery* to PDF where it is offered, because a file that arrives on a cadence is
read rather than re-sorted.

* The file corresponds **exactly** to the selected report, filters, currency, tax presentation
  and visible columns — including a sensitive column the reader may not see, which is absent
  from the header as well as the rows.
* Every file carries its period, its generated date, the sync date behind the figures, the
  currency, the tax presentation, the methodology and any availability warning. The tax
  presentation is named rather than coded — *Tax only*, not `tax_only`, and الضريبة فقط in
  Arabic. Where the report does not follow the switch the footer says that too, instead of
  leaving a reader to wonder which of the two readings they are holding; and where the report
  does follow it, the footer names the figures that could not, because only revenue and the
  invoiced total have a gross basis recorded against them.
* Arabic PDFs are rendered through a real headless browser, so Arabic shapes and joins
  correctly rather than arriving as disconnected glyphs. A server with no browser available
  says so (`MissingPdfBrowser`) instead of writing a broken file.
* **Each cell in a PDF declares its own direction.** An Arabic page is laid out right to
  left and a cell's text inherits that, so without it the bidirectional algorithm moves a
  minus sign to the far end of a figure — `-30.16` printed as `30.16-`, which a reader takes
  for a different number — and a Latin name's full stop to its front: `.Medora Trading Co`.
  Both were seen in a rendered Arabic file. A figure is now marked left-to-right outright,
  because a number has no strong character to infer a direction from; everything else is
  isolated and reads its direction from its own first strong character, so an Arabic name
  and a Latin one sit correctly in the same column. Pinned by extracting the text back out
  of a rendered Arabic PDF (`AdHocExportTest`).
* **Spreadsheet formula injection is neutralised** in `ReportWriter` — a cell beginning `=`,
  `+`, `-`, `@`, tab or carriage return is written as text, never as a formula, while a real
  number stays a number.
* Authorization is enforced **both when generating and when downloading**: two gates,
  `reports.export` to produce a file at all and then the permission for the figures inside it.
* **And re-authorised on every fetch, not only when the file was written.** A file is kept for
  a retention window — 48 hours by default — and for that window the download asked only
  whether the token was the reader's, whether the status was complete, whether it had expired
  and whether the bytes were still on disk. None of those notice that a company grant was
  withdrawn an hour ago, so the window doubled as a window in which revoked access still paid
  out: *"if company access is revoked, prevent the user from recovering restricted data
  through old conversations, summaries, attachments, embeddings, cached responses, or
  reports."* The row already recorded the companies the file covered and the report it came
  from; both are now checked against the access held now, all-or-nothing on the companies
  because a file cannot be partly handed over, and the answer is 403 with `company_revoked` or
  `not_permitted`. The record of the export stays — the owner ran it, and that is history —
  but `download_url` comes back null with `revoked` naming the reason, so no client draws a
  button the download would refuse. A report key the catalogue has since dropped is treated as
  withdrawn rather than permitted, because nothing left can say who may read it. A view the
  reader assembled themselves has no catalogue entry to ask, so it is judged on the metrics
  recorded on its own audit row — a ratio dragging its components with it — which is the same
  question the engine answered when the file was written.
* Mobile downloads **stream to disk** and are shared natively; nothing large is buffered whole
  in memory.

### Where a long report is built

A report of five years of invoice lines is not work an HTTP request can wait for. Until V2.1
every export was built inside the request that asked for it: the row said `running` until the
process either finished or was killed, the reader could not see whether it was progressing, and
nothing could stop it. Four things changed, and `BoundedExportTest` pins each.

| | How |
|---|---|
| **Where it runs** | `mode` on `POST /exports` — `auto` (the default) builds a range of a quarter or less inside the request and hands anything longer to `RunReportExport` on the `reports` queue; `sync` and `async` are the caller insisting. With the `sync` queue driver there is no worker to hand it to, so `auto` always builds inline. A queued report answers **202** with a row in `queued`, after a few seconds' grace in case a worker picks it up at once; 201 still means the file is ready. |
| **Watching it** | `GET /exports/{id}` and the history both carry `progress_rows`, updated every 500 rows as the file streams. A count that moves is the only thing that distinguishes a report in progress from one that has stalled; both clients show it in the column where the total will land. |
| **Stopping it** | `POST /exports/{id}/cancel` records the request; `BoundedRows` reads it at the next block of 500 rows, which is the only place a streaming aggregate can be interrupted without leaving a partial file behind. So the answer is 202 and `cancel_requested`, never a claim that the work has already ended. The partial file is deleted and the row reads `cancelled` — not `failed`, because nothing went wrong, and an export history that files a stop under failure teaches the owner to distrust the word. |
| **Bounding it** | Three limits, each of which explains itself in the row rather than killing the process: the row ceiling (`exports.max_rows`, enforced at the row that crosses it rather than after writing the whole file and throwing it away), a wall-clock budget (`exports.budget_seconds`, default 600) and the worker's own timeout, set above the budget so the limit that fires is the one that can write a sentence. One retry, for a restarted worker; a refusal is never retried, because it would come back the same. `failed()` catches the case no attempt reached — a killed worker — so no row is left saying `running` for ever. |

Two defects this uncovered, both now fixed and both pinned by a test:

* **No export file was ever deleted.** `premier:prune-exports` looked for statuses `ready`,
  `processing` and `queued`; the runner has always written `completed`. The query matched
  nothing, so the 48-hour retention the product promises was not kept and files of financial
  detail stayed on disk indefinitely. The whole vocabulary now lives on `ReportExport` as
  constants — `queued`, `running`, `completed`, `failed`, `cancelled`, `expired` — and the
  table's own column comment, the model's `isDownloadable()` and the pruner all read it.
* **`exports.sync_threshold_rows` said exports above 2,000 rows were queued.** Nothing read it
  and nothing was queued. It is replaced by `exports.inline_days`, which is read.

---

## 8. The API

| Route | What it does |
|---|---|
| `GET /api/v1/reports` | The catalogue the reader may run, with availability and the periods on offer. |
| `GET|POST /api/v1/reports/{report}` | One report's answer, throttled on `analytics`. |
| `GET|POST /api/v1/reports/saved` | List, create. |
| `GET|PUT|DELETE /api/v1/reports/saved/{id}` | Read, replace, remove. |
| `GET|POST /api/v1/reports/saved/{id}/run` | Run a stored setup, re-authorised. |
| `GET|POST /api/v1/reports/schedules` | List, create. |
| `PUT|DELETE /api/v1/reports/schedules/{id}` | Replace, remove. |

The group is behind `permission:reports.view`; schedules add `permission:reports.export`. The
`saved` prefix is registered **before** the `{report}` placeholder, which would otherwise
swallow the word and answer "no such report".

All ten routes carry written descriptions in `docs/openapi.json`; a route without one fails
`OpenApiDocumentTest`.

---

## 9. Web and mobile

The same Centre on both, per section 41 — *do not build a reduced mobile companion*.

| | Web | Flutter |
|---|---|---|
| Catalogue, grouped | rail, grouped by category | chooser sheet, grouped by category |
| Run, re-group, re-bucket, re-sort | ● | ● |
| Table / bar / line / area / donut | ● | ● |
| Pagination | pager | "Load more", accumulating rows |
| Saved setups: list, open, save, delete | ● | ● |
| Standing deliveries: list, create, pause, delete | ● | ● |
| Export csv / xlsx / pdf | ● | ● (streamed to disk, native share) |
| Export an ad-hoc view as displayed | ● | ● (sheet, then native share) |
| Deep link to a saved setup | `?report=…&saved=…` | navigation state |

Both clients name a grouping from the **same eighteen-entry table** (`dimension.*` in the web
i18n files and in `mobile/lib/l10n/strings.dart`), so one grouping reads identically on
either. The mobile Exports screen keeps its place but is now named **Exported files**; the
word *Reports* belongs to the Centre.

---

## 10. What is verified, and what is not

**Verified.** 538 backend tests (15,717 assertions), 43 web node tests, 160 Flutter tests, all
passing. The web Centre was rendered by `tools/screens/shoot.mjs` and the pictures looked at in
Arabic and English, light and dark, including the save and schedule dialogs and a 414 px phone;
the mobile Centre was photographed by `mobile/test/screen_shots.dart` in the same four
combinations and looked at. Two defects were found that way and fixed: a record report with no
totals row threw on the phone, and the grouping chips printed raw dimension ids.

**Not verified.** Every figure in this Centre comes from the local mirror, and the mirror has
never been filled from the owner's real Odoo (OWN-01 … OWN-03). The fixtures behind every
screenshot and every test are realistic, not real. No report in this catalogue has been
reconciled against Odoo's own reports (OWN-04), and **none of the tax reports should be
described as a legally compliant return for any jurisdiction** until it has been independently
validated for that jurisdiction.
