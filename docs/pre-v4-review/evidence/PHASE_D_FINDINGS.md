# Defects found during remediation that no discovery finding names

Phase D was not a second discovery round, and none of these was looked for. Each was found by
fixing something else, running something, or rebuilding the container, and each is recorded here
rather than in `FINDINGS_REGISTER.md` because that register is the adjudicated outcome of Phase B
and must keep saying what the board was asked to judge.

Where one of these was fixed, it is named in the commit that fixed it. Where it was not, this file
is the whole of the record and the final report carries it as a residual risk.

---

## D1 — `composer.json` declares no `ext-bcmath` and the application calls it directly

**Fixed.** Full evidence in `RESUMED_ENVIRONMENT.md`: the suite opened with 46 failures on a
container without the extension, across ten files, while `composer.json` named no `ext-` entry at
all and CI's own comment said the application does not need it. `OdooReconciliationDiscrepancies`
calls `bccomp`, `bcmul` and `bcdiv` itself at five lines. `infrastructure/Dockerfile:44` installs
it, so the shipped image was never at risk; a host built any other way fatals inside the Data
Quality Center.

---

## D2 — the captured KPI dictionary had drifted from the dictionary it mirrors

**Fixed.** `tools/screens/fixtures/definitions.json` is the recorded response of
`/kpis/definitions`, and nothing kept it in step with `KpiDefinitions`. Four entries had been
renamed in the source — `Cost of sales` to `Cost of sales (books)` and three like it — and the
fixture still carried the old names, so every photographed card showed a title the application had
stopped using. Its sibling `analytics-metrics.json` was guarded by `ScreenFixtureDriftTest`; this
one was not, and now is. Found while applying a web-cluster handoff that needed two entries added
to the dictionary.

---

## D3 — two export workers on one host can answer 500 on a PDF export

**Not fixed. Pre-existing, reproduces at the review baseline, and recorded as a residual risk.**

`ReportWriter::render()` asks headless chromium for a PDF. Chromium exits 0 having printed
nothing, `pdf()` throws at `ReportWriter.php:202`, and `POST /api/v1/exports` answers **500**.

Observed on `sales_over_time.pdf`, `tax_by_category.pdf` and `tax_by_supplier.pdf` on different
runs. It passes when the export is run alone and fails inside longer runs, and it reproduces
against the **committed** `ReportWriter` — so it is not anything Phase D introduced. It is also not
the sandbox fallback: `/opt/pw-browsers/chromium` exits 1 under root and the fallback fires
correctly.

The mechanism: no `--user-data-dir` is passed, so every render shares chromium's default profile.
Chromium's singleton lock makes a second instance forward its command line to the first and exit 0
— successfully, having written nothing. In this container the two instances are two tests; in
production they are **two export workers on one host, which is the ordinary state of the `exports`
supervisor**.

The obvious fix was tried and reverted: a throwaway profile per render did not reliably clear it
and took the PDF loop from about 1 second to about 17. `ReportWriter.php` is at `HEAD` byte for
byte.

The shape of a fix, for whoever takes it: `render()` already retries, and the retry loop treats
only a thrown exception as a failed attempt. "The process succeeded and the file is absent" is also
a failed attempt, and should re-enter the loop rather than escape it; only an attempt-exhausted
render should throw. That is a change to a loop that already exists, needs no new profile per
render, and does not touch the hot path.

Until then: a PDF export can intermittently answer 500 under concurrency. No figure is wrong and
nothing is disclosed — the request fails and the owner retries — but a 500 on a surface the owner
uses is a release-relevant fault and it is not corrected in this branch.

---

## D4 — `counterparty` discloses customer names to a tax reader

**Open by decision, not by omission.** The new `DimensionPermissions` table classifies
`counterparty` as deliberately open, with the reasoning written into the file: it is carried by the
tax sources only, and gating it on `sales.view_customers` would remove a column the tax reports are
documented to carry. The consequence is that a holder of `finance.view_tax` without
`sales.view_customers` sees customer and supplier names in a tax breakdown.

Whether that is the right trade is the owner's call, not the board's. It is named here so the
decision is a decision rather than an accident, and the classification test means a dimension added
later cannot inherit the same silence.

---

## D5 — the host-install procedure names an nginx too old for the configuration it ships

**Not fixed.** `DEPLOYMENT.md:22` says nginx 1.24 or newer. `infrastructure/nginx/premier.conf:24`
uses `http2 on;`, which is nginx 1.25.1 syntax — 1.24 rejects it as an unknown directive and will
not start. Found by running `nginx -t` while fixing the healthcheck, not by reading.

The shipped image is `nginx:1.27-alpine`, so no release is affected. A host install that follows
§3 on 1.24 does not come up.

**Fixed after this file first recorded it as open.** `DEPLOYMENT.md:23` now says 1.25.1 and names
the directive that sets the floor. The CI step validates the configuration against 1.27 and still
would not catch a wrong floor in the document, so the number and the directive are stated together
where a reader provisioning a host will meet them.

---

## D6 — the Integration Center lists every connected account's companies

**Open by justification, not by omission.** `OdooConnectionController::index` bounds its company
list by `odoo_connection_id` rather than by the reader's company grant, so a holder of the
administrative permission sees the companies of every connected Odoo account.

That is plausibly what the Integration Center is for — it exists to administer accounts, including
ones whose companies nobody has been granted yet. It was not changed. What changed is that it is no
longer invisible: it is now an entry in `HttpCompanyScopeTest`'s allowlist with that justification
written beside it, so the next reader of that test meets the decision rather than the silence.

---

## D7 — one test is not perfectly isolated

**Not a defect in the application, and it no longer reproduces.** `DrilldownFilterTest::a_document_
carrying_a_product_twice_is_listed_once` failed once inside a `--filter=Product` run and passed in
its own file and in the full suite. It looked like cross-test state rather than a product fault.

Re-derived after the remediation round: four consecutive `--filter=Product` runs on this container,
95 tests and 11,565 assertions each, all green, with the case itself confirmed present in the
selection on every run. The likeliest cause is one of the fixes rather than chance —
`MoneyAggregator` was reaching past the Eloquent builder with `->getQuery()`, which skips
`applyScopes()`, so a figure in one test could be computed without the company scope that test had
set; a drilldown count is exactly the shape that would disturb. That is a hypothesis, not a
measurement, and it is written as one. It is kept on this list so a future flake in that file is
read as a known shape rather than investigated from scratch.

---

## D8 — what the remediation round found that no reviewer named

Fifteen defects and gaps were found by the remediation clusters themselves, in code they were
already in. Those that were corrected are listed against the finding whose fix uncovered them;
these are the ones left standing, so that they are on a list rather than in a hand-back.

**Corrected in this round, named by no finding.**

- `Metric::withMeta()` passed its arguments positionally into a constructor ordered
  `(…, meta, detailAr, basis, basisAr)`, so `basis` landed in `detailAr`, `basisAr` landed in
  `basis` and `basisAr` was dropped. An unavailable figure lost its Arabic reason and fell back
  to the English sentence; an estimated figure's English basis was replaced by its Arabic one.
  Live through `MetricRegistry::costState()` and its valuation and subscription siblings, and
  through `UnitBasis` and `InventoryMetrics`. Corrected with named arguments.
- `InventoryPosition::fold()` kept one unit group per reading by plain assignment, so a unit
  disagreement *inside* one term was erased before the guard could see it while the quantities
  were added anyway — and which answer you got depended on which row Postgres returned last.
- `MapperFieldContractTest`, written for one finding, caught three more of the same class: a
  mapper reading a field the registry never requests, so a fallback that could never fire.
  `InvoiceLineMapper` on `product_uom` and `product_uom_qty`, `ProductCategoryMapper` on
  `active`. All three added to their models' optional lists.
- The terminology store's scope watcher fired during sign-out — clearing the switcher's
  selection *is* a scope change — so the last act of a session was a request carrying a token
  that had just been thrown away. Guarded, the same way the metric dictionary is.
- `ReportFile::analysis()` dropped every run option, so an exported file answered the report's
  declared default question while the screen it came from answered the reader's. Recorded here
  because the finding named only the controller and the delivery command.

**Left standing, with the reason.**

- `RecordSource::invoices()` — the Reports Centre's own Invoices list — filters `move_type` to
  the literal `['out_invoice', 'out_refund']`, the identical omission to `untaxed_sales`, so a
  sales receipt never appears in it either. It is a sales report rather than a tax one and
  widening it changes what that list shows, so the architecture guard was scoped to the tax
  section and this was left. **Worth filing.**
- `FinancialMeasure::RECEIVABLES` and `PAYABLES` reconcile `accounting_entry_lines.amount_residual`
  while every metric they declare is sourced from `invoices` — and `purchase_total` and
  `purchase_cost` are declared on the payables measure. The same class of defect as the
  section-31 finding, one table over. The new `ReconciledColumnTest` cannot see it: its rule only
  compares a metric read off the measure's own table. **Worth filing.**
- `ReportFile::analysis()` pages an analytical export by re-resolving the definition at a growing
  offset, one engine query per page, so a sync writing between pages can repeat or drop a grouped
  row — the record walk's defect, one level up. The held cursor does not reach it (those are many
  separate aggregates, not one statement) and the only snapshot that would is the transaction
  `BoundedRows` cannot live with. **Worth filing.**
- `FigureCheck::normalise()` formats to six decimals, so a measurement below 5e-7 registers the
  literal key `0` and would verify a prose zero. At or below the platform's own money precision,
  and fixing it means changing a function both sides of the check share.
- A report's `methodology` is printed for every reader, so a sentence there naming a
  permission-gated column tells a reader without the permission that the column exists. One
  instance was caught and moved onto the column's own note, which is dropped with the column.
  **The general rule is unguarded.**
- `POST /api/v1/ai/conversations/voice/transcribe` answers an undocumented 502. Its 409 is now
  declared; the 502 is outside what the per-operation declarations cover and there is no shared
  component for it. **Worth filing.**
- `ProductController::costsFor()` serves a per-company cost as a bare figure with no currency
  named anywhere in the payload — worth a look now that a per-company cost has a currency of its
  own to name.
- `bccomp_safe()` is declared at file scope in `Odoo19SyncCompatibilityTest` and used by
  `SubscriptionMirrorTest`, so the latter cannot be run on its own: two of its cases die with
  "undefined function". Pre-existing, and it will bite whoever next filters that file.
- `UpcomingRenewals`' English title reads "1 subscription bill in the next 30 days" — the verb
  does not agree at a count of one.
- `Company::currency()` is a `belongsTo` on `currency_code → code`, now a non-unique column. It
  has no caller anywhere in `app/`, so nothing is wrong today.
- **The handset labels the product trend and buyers with the product's currency, and those
  figures are stated in the reporting currency.** Found while closing the currency-precision
  condition. `ProductStanding::for()` is built in the metric context, so its figures are
  converted into the reporting currency; the web page reads `meta.currency` for them and falls
  back to the product's, and the handset reads `data['currency']` — the product's — because
  `RecordsRepository.product()` returns `['data']` and throws the `meta` block away. On this
  owner's books both are usually KWD, which is why nothing showed. Fixing it properly means
  changing what that repository returns and every caller of it, so it was left and the
  precision passed was made to match the currency actually printed. **Worth filing.**
- **The mirror holds no link between a company and its `res.partner`.** `companies` has no
  `partner_odoo_id` and `res.company.partner_id` is absent from `ModelRegistry`. That absence is
  exactly why the intercompany elimination has to be a heuristic over the shape of the entries:
  the one fact that would settle whether a receipt came from a sister company is which partner it
  came from. Mirror that single field and `IntercompanyTransfers` could demand partner
  corroboration and stop being a heuristic. One sync field, large payoff. **Worth filing.**
- **`Payment::scopeExternal()` reads Odoo's `is_internal_transfer`, which marks a transfer between
  one company's own journals, not between two companies.** So the payment-register `collections`
  metric carries the same double-count in a combined reading, by the same mechanism, on a
  different table. Not corrected with the ledger figure: that path belongs to the BI engine, and
  the registry's own description already tells the reader it answers a different question from a
  different source. **Worth filing.**
- **`RecordSource::receivablesAgeing()` is not scope-aware**, so over several companies the
  drilldown list now includes a control-account line the headline receivable eliminates, and the
  two can differ by that amount. The methodology says so, which is the honest minimum; making the
  list itself eliminate needs a `MetricContext` the record source does not have.
- **The three tax RECORD registers still publish counterparty names to a tax-only reader.**
  `tax_documents` and `tax_reconciliation` carry an ungated `counterparty` column and
  `untaxed_sales` an ungated `customer`. Gating the *grouping* was the owner's decision of
  2026-12-19 and is done; gating the registers would be consistent only alongside
  `GET /api/v1/invoices`, `/orders`, `/payments` and `/deliveries`, all of which publish a
  counterparty name behind `finance.view` alone. A document register naming its own counterparty
  is the platform's shipped position, so this is a larger decision and deliberately not taken
  here. The exact edit is in `evidence/reports/access-done.json`. **Worth filing.**
- **A seventh tax setting is validated and read by nothing**: `note`. It is exempt in
  `TaxSettingFieldsAreReadTest` with the reason — it is the owner's own sentence shown back
  verbatim, so being displayed is what it does — but the next person to run that grep will see
  seven, not six.
- **`AuthController.analytics` throws from a getter** when no server is configured, so a new call
  site that touches it during `build()` takes the screen down. Nothing documents that; it was
  found by taking all four tab screens down once.
- **`DashboardPage.vue:98` maps the payload key `cash` to the dictionary key `cash_position`** —
  an indirection for exactly one tile. A coverage test that intersects payload keys with the
  catalogue cannot see it, because an unknown key is also what a permission-filtered figure looks
  like. The handset now carries the same alias, each citing the other.
- `tools/bench/api.php` does not check that its own database is migrated. It reported two
  endpoints as `FAILED HTTP 500` when the only fault was that `premier_bench` was a schema
  behind; a harness that says "the endpoint is broken" will be believed. See
  `PERFORMANCE_AFTER_PHASE_D.md`.
