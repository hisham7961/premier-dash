# V2 requirements — what is built, what is not, and how each claim is checked

Premier Dashboard · branch `claude/affectionate-cray-1vk336` · 2026-12-14

This is the compliance matrix for the V2 brief. One row per requirement cluster, with the
state of that cluster and where the evidence is. It exists so that a claim in any other
document can be checked against one place, and so that "done" never means "the endpoint
exists".

## The six words

The V2 brief asks for a clear distinction between these, and nothing in this file uses
"done", "complete" or a score.

| | Means |
|---|---|
| **Verified** | Built, covered by a test that fails on the old code, and *looked at* — rendered interfaces inspected, or figures re-derived by hand |
| **Tested** | Built and covered by an executed test, but not visually or manually re-derived |
| **Implemented** | Built, and the code is exercised, but without a test written for this requirement specifically |
| **Partial** | Some of the cluster is built; the row says which part is not |
| **Blocked** | Cannot be done from this repository; the row names what unblocks it |
| **Not started** | Belongs to a phase that has not begun |

A figure, a chart or a build is never **Verified** on the strength of a passing unit test
alone.

---

## 1. The original Master Prompt (§4) — the first priority

The V2 brief required the original prompt's completion to be independently re-checked before
new work, and named seven items as incomplete.

| § | Requirement | State | Evidence |
|---|---|---|---|
| 4 | Payments list and payment details | **Verified** | `Api/V1/PaymentController` serves the list and the detail, scoped by `finance.view_receivables` / `finance.view_payables` — a reader with neither gets 403, a reader asking for the type they lack gets 403 on the list and 404 on the detail. Internal transfers are excluded by default and the exclusion is named on screen. `Domain/Business/PaymentAllocations` answers "what did this settle" by walking the reconciliation ledger, and distinguishes verified-zero (on account) from unavailable-with-a-reason. Web: `PaymentsPage.vue`, `PaymentDetailPage.vue`. Phone: `PaymentsScreen`, `RecordDetailScreen.payment`. Tests: `tests/Feature/Finance/PaymentTest.php` (14), `mobile/test/logistics_test.dart`. Raised `FIN-05` |
| 4 | Warehouse filtering and warehouse-level stock | **Verified** | `GET /inventory/warehouses` offers only warehouses that hold a position, so no choice comes back empty. Web: a picker on `StockPage.vue`, driven in a browser and checked both ways — choosing one sends `warehouse_id=35`, and a pasted `/stock?warehouse_id=35&search=mask` reopens filtered. Phone: `StockScreen`, which did not exist at all before this pass — the app had inventory analytics and no stock balances. Tests: `tests/Feature/Inventory/WarehouseLookupTest.php` (5), `backend/resources/js/lib/listState.test.mjs` (6), `mobile/test/logistics_test.dart` |
| 4 | Delivery and shipment information | **Verified** | `Api/V1/DeliveryController` serves the list and the detail over the 440 synced shipments: kind gated by `sales.view` / `purchases.view` / `inventory.view`, lateness compared between calendar days in the business timezone, and a date basis (scheduled or completed) that the response names in both languages so the dates on screen and the dates the list was built from are never two different things. The detail carries the movement lines with ordered against moved, and flags both short and over. Web: `DeliveriesPage.vue`, `DeliveryDetailPage.vue`. Phone: `DeliveriesScreen`, `RecordDetailScreen.delivery`. Tests: `tests/Feature/Logistics/DeliveryTest.php` (10), `mobile/test/logistics_test.dart`. Limitation (§9): `inventory_movements` holds `product_uom_qty` — the quantity in the product's own unit — but no column saying *which* unit, so a line quantity is shown as a bare number |
| 4 | Mobile Firebase messaging | **Blocked** | `REL-02` → `OWN-07`. Server side built and tested; the device cannot obtain a token |
| 4 | Live Odoo validation | **Blocked** | `OWN-01`–`OWN-04`. Every figure in this repository is computed from fixtures |
| 4 | Actual iOS build verification | **Blocked** | `OWN-08`. Nothing here has ever compiled for iOS, and a source review is not a build |
| 4 | Release preparation | Partial | Icon and privacy policy built (`REL-01`); store screenshots and signing keys need a device and a secret |
| 4 | Re-check the sixteen open P2/P3 findings | Verified | `docs/audit/REMEDIATION_TRACKER.md` — eleven fixed, three accepted with a reopening condition, one blocked, one open |

---

## 2. Architecture and the Business Intelligence Engine (§8–§10)

| § | Requirement | State | Evidence |
|---|---|---|---|
| 8 | One engine, not per-screen calculations | Partially verified | `docs/v2/BI_ENGINE.md`. This row said the evidence was that "`tests/Architecture/` fails if a controller computes money". **That test did not exist when the row was written**; it does now — `tests/Architecture/FinancialEngineTest.php`, which fails if a money column is aggregated outside the five declared engine directories, and which also took over the float rule from `LayeringTest` so it covers `Domain/Intelligence` rather than only the two layers the older file named. What stays *partial*, and is the honest part of this row, is that a structural test cannot tell whether two engines compute the same business quantity by different arithmetic. Gross profit does: see `docs/v2/PROFIT.md` |
| 8 | Metric Registry with the full declaration per metric | Verified | `docs/v2/METRIC_REGISTRY.md` is generated from the registry, so it cannot drift |
| 8 | Additive / semi-additive / non-additive / ratio distinction | Verified | `Aggregation`, declared per metric in `MetricRegistry`; `tests/Feature/Intelligence/QueryEngineTest.php` asserts a ratio is recomputed from totals and that an inventory snapshot is not summed across dates |
| 8 | Dimension, filter and query registries; server-side validated definitions | Verified | `GET /analytics/dimensions`; an unknown metric, dimension or filter is a 422, never a passthrough. No SQL reaches the client |
| 9 | Metric switching across the mandatory list | Partial | The registry carries the metrics; the switchers are on the dashboard, Statistics Centre, Explorer and now the Reports Centre, where each report declares the groupings, sorts and drawings it offers. What is still partial is the mandatory list itself, not the switching |
| 9 | Sorting across the whole filtered set, not the page | Tested | `meta.sort`, `meta.sortable`, `sort_fallback`; `QueryEngineTest::sorting_ascending_returns_the_other_end_of_the_same_ranking` and `a_ranking_sorted_by_revenue_follows_the_tax_switch` |
| 9 | Units of measure read from Odoo, converted only when compatible | Tested | `UnitBasis`, called by the engine's ten quantity metrics and by the dashboard's `units_sold`. V2.1 mirrors `uom.uom` into `units_of_measure` — category, both halves of Odoo's ratio, derived reference unit — and carries `uom_id` on every quantity-bearing line, so the unit is read from the **line** as Odoo records it. Several units of one category are converted with Odoo's own `factor_inv`; more than one category is `unavailable` with reason `units_do_not_convert`; a partly-placed group is `estimated` naming the shortfall. `UnitOfMeasureSyncTest` and five cases in `QueryEngineTest`. The earlier entry here claimed the mirror carried each *line's* unit name; it carried the *product's*, and that is the defect V2.1 fixed |
| 10 | Global Filter Engine V2 — the full time and dimension list | Partial | Time presets, companies, and the dimensions the mirror actually holds. Unavailable dimensions are marked unavailable with a reason rather than offered — see `DimensionRegistry`'s note on warehouse — and `GET /analytics/coverage` says how far back each reaches |
| 10 | One definition of a calendar range everywhere | Verified | `ARC-05`, fixed `b8df342`; `BusinessDayBoundaryTest` holds the list and figure paths equal |
| 10 | Shareable links with server-side authorisation | Tested | A saved setup is a link (`?report=…&saved=…`) that carries no grant: `POST /reports/saved/{id}/run` resolves the report's permission and the reader's companies again on every execution |

---

## 3. Tax, Statistics, Comparison, Explorer (§11–§15)

| § | Requirement | State | Evidence |
|---|---|---|---|
| 11 | Tax Intelligence — recorded tax as the source of truth, no fixed rate | Verified | The mirror reads `account.tax`, `account.tax.group`, `account.fiscal.position` and the posted tax lines; no rate is ever applied to history. `TaxQueryTest`, `TaxReportsTest`; the Centre rendered in both languages and both themes on web and phone |
| 11 | The fourteen named tax reports | Verified | `docs/v2/TAX.md`; `ReportCatalogue`: ten analysis reports and four record lists in the `tax` category. The bilingual "not a return" caveat is written once at `ReportDefinition::TAX_CAVEAT` and attached to all fourteen by `methodologyFor()`, which the payload, the PDF footer and the spreadsheet footer all read — corrected under TAX-01, where thirteen of the fourteen carried no caveat at all. `TaxReportsTest` (15 tests, four of them on the caveat); `tax-summary-ar`, `tax-summary-en-dark`, `reports-tax-*` |
| 11 | Company tax settings that never overrule the books | Verified | `TaxSettingsTest`; declaring a company unregistered does not erase recorded tax — the figure is still reported and the disagreement is listed by `TaxConsistency` in the *Tax settings review* report. Edited at `/admin/tax` (`TaxPage.vue`, `admin.manage_settings`, web-only under §41's administration exception), added under TAX-02 after the four `tax.*` routes were found to have no caller on either client; `tax-settings-ar`, `tax-settings-en`, `tax-settings-ar-dark`, `tax-settings-en-dark`, `tax-settings-phone` |
| 11 | Classifications kept apart from what Odoo recorded | Tested | `tax_classification` is evidence (`rated`, `zero_or_exempt`, `fixed`, `group`, `unknown`); `tax_category` is the owner's own mapping and defaults to `unknown`, never to standard. A zero amount is not read as exempt |
| 11 | Tax figures reconcile with their own workings | Verified | `tax_net` is declared as a difference of the two figures beside it, each rounded to the presented scale first. `TaxQueryTest` pins the multi-currency pair where summing in SQL reads 40.816 against the 40.817 the columns give |
| 11 | Tax presentation switch (`excluding`/`including`/`tax_only`/`breakdown`) | Verified | `App\Domain\Intelligence\TaxPresentation`. Three figures have a gross sibling recorded in Odoo and move — `revenue`, `invoiced_total` and `purchase_cost`; this row said *two* until the pre-V4 review, because `purchase_cost` carried the flag and no family and the switch therefore did nothing for it under any presentation while the disclosures said otherwise (`QueryEngineTest::a_metric_that_responds_to_the_tax_switch_has_a_gross_form_to_switch_to` now refuses that shape over the whole registry, and `premier:metrics-doc` fails rather than printing a sentence with empty names); a tax figure never moves (`TaxQueryTest`, all four presentations, same answer); every other money figure declares in `tax_basis` which side of tax it is already on and says so where it is read — the Data Explorer on web and phone, and an exported file's footer. A stored report definition naming a presentation the report ignores is **refused**; a live request carrying the owner's global switch is coerced to net and **disclosed**, because refusing a report over a setting made elsewhere would be hostile. `QueryEngineTest`, `TaxPresentationNoteTest`, `analysis.test.mjs`, `statistics_test.dart` |
| 12 | Statistics Centre | Verified | `GET /statistics`, `/statistics/panels/{panel}`; web and phone; photographed in both languages and themes |
| 12 | Historical inventory reconstructed, not today's balance | Tested | The snapshot metric refuses an as-of date it has no movement data for, rather than answering with today |
| 13 | Comparison Engine | Tested | `App\Domain\Intelligence\ComparisonEngine`: row alignment with `present_in`, comparable elapsed windows, `meta.comparable_length`, a withheld percentage from a negative baseline |
| 14 | Data Explorer with saved analyses | Verified | `GET /statistics/explore`, `saved-analyses` routes; definitions stored as versioned structured configuration, never SQL |
| 15 | Deterministic forecasting, backtested | Verified | `GET /analytics/forecast`; five methods in `app/Domain/Intelligence/Forecast/`, chosen by rolling-origin backtest on the reader's own series; `docs/v2/FORECASTING.md`; `ForecastEngineTest`, `ForecastApiTest`, `GrainTest`, `mobile/test/outlook_test.dart` |
| 15 | Minimum data, error measurement, insufficient-data states | Verified | Below four measured buckets nothing is projected: `available: false` with `observations_needed` and `observations_available` in both languages. MAE, MAPE and RMSE are reported for every candidate, not only the winner |
| 15 | Confidence ranges where methodologically valid | Verified | ±1.96·RMSE·√step from the backtest's own errors, widening with distance; withheld entirely where no error was measured, because a ribbon of zero width reads as certainty |
| 15 | Anomaly detection | Verified | Median-and-MAD modified z-score against a deseasonalised baseline, with a mean-absolute-deviation fallback where the MAD is zero; `AnomalyDetectorTest`. Reports the gap and never a cause |
| 15 | No forecast is presented as a guaranteed outcome | Verified | `Projection::caveat` travels with every answer in both languages and both clients print it under the chart; the band is described as the spread of past errors, not a probability |

---

## 4. Reports, AI, parity, delivery (§16–§43)

| § | Requirement | State |
|---|---|---|
| 18 | Explainable RFM segmentation with configurable thresholds | Verified — `docs/v2/CUSTOMERS.md`. Ten published rules, first match wins; `SegmentRulesTest` walks all 125 score combinations and proves every one matches and no rule is unreachable. Thresholds persist through `AppSetting`, are validated strictly ascending and refused 422 by field otherwise, and take effect on the next read because nothing is stored per customer |
| 18 | Rules and evidence shown, not just a label | Verified — every scored customer carries the rule that fired in both languages, the three scores, and the measurement and band behind each score. Both clients print the rule under the label and one evidence line per dimension. The rule table and the band table ship to the client, so neither client hard-codes a boundary |
| 18 | Payment delay from accounting and reconciliation records | Verified — settlement date reconstructed as `MAX(r.max_date)` over `invoices → accounting_entry_lines → accounting_reconciliations → counterpart`, counted only where a counterpart sits in a bank or cash journal. `PaymentBehaviourTest` pins a hand-computed seven-invoice ledger: 3 measured, average 6.7, median 10.0, best −5, worst 15 |
| 18 | No creditworthiness inferred without sufficient evidence | Verified — below three settled invoices no average or median is published, and the card says why. Open invoices are never counted late; invoices closed by a credit note are counted apart; the four unmeasured categories are each reported. Every answer carries the caveat as a field, in both languages: ledger dates, not a credit assessment |
| 18 | Shared customer identities not duplicated | Verified — every query groups on `COALESCE(commercial_partner_odoo_id, partner_odoo_id)`. `RfmSegmentationTest` gives one hospital five orders on the parent and four on a contact and requires one customer with nine orders |
| 17 | Never present current cost as verified historical cost | Verified — no second cost calculation was written. The BI engine's `gross_profit` filters `purchase_price IS NOT NULL` (Odoo's margin-module cost recorded at order time) and reports `lines_with_cost` / `lines_without_cost` beside the figure; customer intelligence reuses it |
| 17 | Product Intelligence: how one product sells, earns and is returned | Verified — `docs/v2/PRODUCTS.md`. `ProductStanding` assembles eleven registry metrics, the comparison, a trend at a suggested grain, the five largest buyers and the stock by warehouse from the BI engine with one filter; it writes no SQL of its own. `ProductStandingTest` pins twelve cases. Web page and phone screen both photographed in Arabic and English, light and dark |
| 17 | A period that cuts a bucket short must not read as a collapse | Verified — `ProductStanding::partialBuckets()` compares each bucket's end against the range's last day; both clients dash the short tail on the chart and name the months in words. Two tests pin it: a whole month leaves no bucket half drawn, a range that starts and ends mid-month names both |
| 16 | Sales Intelligence: rankings, drilldowns, heatmaps | Verified — `docs/v2/SALES.md`. The sales page is a lede, a trend, one ranking panel and a calendar; the five fixed top-five lists are gone. The panel offers eleven breakdowns and eleven figures in seven orders at five page sizes, always with the comparison, and drills without leaving the page. `ComparisonRankingTest` (11), `AdHocExportTest` (19) and `ranking_test.dart` (25) pin it. Both clients rendered and looked at in Arabic and English, light and dark; the drill driven in a real browser |
| 16 | Sorting across the whole filtered set, not the page | Verified — `ComparisonEngine::run` pairs both periods over the whole set before ranking and paging, so a group below one period's cut is never reported as new or as lost. The three controllers report `total_groups` from the paired count. `QueryEngine` refuses a `change:` sort outright, because one period cannot answer it |
| 16 | Export of the exact displayed view | Verified — `POST /analytics/query/export` takes the query body the panel already sends, plus a format and a scope, and re-runs it through the same registries rather than re-specifying it, so the file cannot disagree with the screen. Each figure brings its earlier period, its change and its percentage; `scope=all` walks every group behind the page. The file states its period, currency, order, page of how many, comparison window and filters. `reports.export` on top of `dashboard.view`, the same export history, token and expiry as a declared report, and the question itself on the audit row. `AdHocExportTest` (19) opens every produced file and reads it; `ranking_test.dart` pins the five mobile cases. Both clients rendered and looked at |
| 16 | Heatmap: when the business trades | Verified — a daily question of the same engine, drawn as one square a day with a quantile scale, the busiest and quietest trading days named in words, and the share each weekday carries. Withheld below 28 days, refused past 400, and a day with no trade drawn as an outline so it can never read as busier than a day of some |
| 19–22 | Reports Centre, saved setups, scheduled reports, Export Engine V2 | Verified — `docs/v2/REPORTS.md`. 34 declared reports in five categories; the page redraws on a report change without a reload; setups store configuration, never SQL and never an answer, and are re-authorised on every run; one delivery per slot, each revalidating the owner; csv, xlsx and Arabic pdf with formula injection neutralised, and each PDF cell declaring its own direction so a minus sign and a Latin full stop stay where they belong in an Arabic file. Web and phone both photographed |
| 23–40 | Premier AI Core: gateway, contract, registry, privacy, tools, budgets, Control Center | Partial — `docs/v2/AI_CORE.md`. The foundation and the product on top of it are both built and tested; file attachments (§34) and voice (§33) are built on all three clients — voice input through Premier's own gateway rather than any device recogniser, and voice output on the device so the answer is not disclosed twice. A LiteLLM gateway of Premier's own, pinned by tag and index digest, behind a compose profile with no `depends_on` from the business stack, so the dashboard runs with it stopped. Four setup states kept apart and each bound to an HMAC fingerprint of the configuration it was earned against. Providers approved for nothing until the owner says otherwise; three classification ceilings and the lowest wins; fallbacks are ordinary ordered steps so the ceiling binds them structurally. A typed tool registry with no SQL, no shell, no Odoo credential and no company argument, re-authorised per invocation and capped at twelve calls. Budgets held under a row lock before the request leaves, settling at the estimate with `cost_known` false when the gateway priced nothing. 514 tests across 26 files, 5,237 assertions as of 2026-12-18; every one runs against a mock or a faked HTTP client, and **no real model has ever been called**. Asking, the answer as blocks, the evidence behind every figure and conversation memory re-checked against today's permissions are on the web and on both handsets. §33's contextual assistant is built: **Ask about this** on product, customer, supplier, order, invoice, dashboard, Statistics Centre and report, opening a side panel on the web (§42) and a sheet on the handset (§43). The client sends `{kind, id, range, currency, tax}` and an intent key — never a label, a question or a company list — and the server resolves the record under the reader's own scope, writes the question in their language, and stores the resolved subject on the turn. A record in another company, a module the role cannot open and a record that does not exist return one identical sentence, so the panel is no existence oracle. 18 further tests, 175 assertions |
| 23–40 | Intelligent business insights | Verified — `docs/v2/INSIGHTS.md`. Six detectors, each with its threshold in the code and its arithmetic in the sentence the reader can open. No model is called. What could not be checked is listed with its reason, and a role that does not open a detector is told which one, so *nothing is wrong* and *we did not look* are never drawn the same way. `GET /insights`, `/insights` on the web, the More sheet on the handsets |
| 23–40 | Never fabricate, never silently substitute | Verified — absent is unknown throughout: tokens, costs, prices, context windows and capabilities are nullable and null never reads as zero or as no. An unpriced model is refused under a budget rather than treated as free; a capability nobody established fails a question that needs it. `MockChat` labels every answer `[Mock answer — no model was called.]` in its own text, and is a routed provider rather than a branch, so a mock answer cannot be produced by a system configured for a real one |
| 23–40 | Explicit owner authorisation before a paid generation test | Verified — `POST /ai/models/{id}/verify` needs `authorised: true` and the model's own gateway name typed back; it reserves against the budget like any other call, asks for sixteen tokens, and records who authorised it. A mock provider is verified without the ceremony and the reply says nothing was sent. `AiAdministrationTest` pins the refusals, including that nothing leaves the process when the confirmation is wrong |
| 41 | Web / iOS / Android parity | Partial — `docs/v2/PARITY_MATRIX.md`; administrative secrets stay web-only, which is the brief's own exception |
| 42–43 | Navigation restructure and redesign | Verified — `docs/v2/NAVIGATION_AND_DESIGN.md`. Both clients present the same destinations under the same three groups in the same order; a destination the role cannot open is absent rather than disabled, and an emptied group takes its heading with it. The assistant has a persistent entry point on every signed-in page of the web and in the app bar of every main tab on the handset (§43). The bottom bar's height follows the reader's text size, after a picture at 1.5× showed a label drawn below the bar. An icon that Flutter mirrors in Arabic was turning the Sales tab's rising line into a falling one; two such icons now draw upright and `icons_test.dart` reads the SDK's own table to catch the next. A filter sitting on its default said so nowhere: the web drew an empty select and the handset lit no chip, and a reader who had chosen a currency had no way back — fixed on both. Ten tests in `mobile/test/navigation_test.dart`, seven reading the real components in `layout.test.mjs`, three in `mobile/test/icons_test.dart`, four driving the sheet in `mobile/test/filter_sheet_test.dart` |
| 49 | Visual verification across viewports, languages, themes and states | Verified — `docs/v2/NAVIGATION_AND_DESIGN.md` §4. 300 web renders (42 routes × two languages × two themes at 1440, and the 33 non-administrative routes × two languages at 834 and 390), every capture full-page rather than cropped, **no console errors**, and no capture wider than its viewport. 204 handset pictures with real fonts loaded. Twelve defects came out of it that no reading of the source had found — a menu nobody had photographed, a bar that broke at 1.5× text, a hidden table widening every charted page, an Arabic label splitting mid-phrase, a hero drawn around a figure that never arrived, a trend icon that fell in Arabic, a ten-billion figure that pushed a 390px page to 463, a seven-column table that hid its own figures behind a sideways scroll, a report catalogue that left the chosen report a screen below the fold, a currency filter that drew as an empty box when it was sitting on its default, and — in the fix for that seven-column table — an Arabic label drawn in a monospace face that has no cursive, so «الفاتورة» came out with its joins broken. All are fixed. The four failure states, a narrower role, long names, very large values, dynamic report switching and the filter sheet were rendered separately in twenty-nine further captures, because a sweep answered from fixtures only ever renders success and never opens a sheet |

---

## 5. The standing constraints

These are not phases. They are the rules every phase is checked against, and each has a test
that fails if it is broken.

| Rule | How it is enforced |
|---|---|
| Odoo is read-only | `ReadOnlyGuaranteeTest` — 58 tests; only the approved read methods exist, and no generic RPC proxy is reachable from any client |
| No Odoo credential leaves the backend | The same suite walks the response shapes and the built bundle |
| No exception text escapes unredacted | `no_exception_message_is_kept_without_passing_through_the_redactor` walks `app/` |
| Company isolation fails closed | `CompanyScope`; `AuthorizationTest`, `HardeningTest` |
| No float arithmetic on money | `tests/Architecture/LayeringTest.php::money_never_passes_through_a_float` walks the domain |
| Unavailable is never zero | The `Metric` envelope has `unavailable` as a state with a reason, and the clients render it as a reason |
| Nothing is marked complete on an endpoint alone | This file, and `docs/v2/PARITY_MATRIX.md`. Every file and test named here was opened before it was named: the first draft of this table cited four that do not exist |

---

## 6. What this file does not claim

- No figure here has been reconciled against Odoo's own reports. Every number this product
  computes is computed from fixtures, and will stay that way until `OWN-03` and `OWN-04`.
- No build exists for iOS or Android. "Verified" in the mobile rows means rendered in the
  widget harness and inspected, which checks layout, direction, theme and text, and does not
  check that the application runs on a phone.
- Performance is now measured at production **volume** but not against the owner's data.
  `docs/v2/PERFORMANCE.md` reports 43 cases against a 1,209 MB generated mirror of three
  million rows and names its dataset, environment, cache state and method; twelve cases miss
  their §50 target and three cannot be answered at that volume at all. The cycle-1 figures in
  `docs/audit/DATABASE_PERFORMANCE_AUDIT.md` §2 remain what they say they are — demo
  conditions, and taken on a container without `bcmath`, so the two sets are not drawn from the
  same arithmetic. What is still unmeasured: the owner's real distribution (`OWN-03`,
  `OWN-04`), any deployment topology, and concurrency.
- No human reviewer, external auditor or third-party specialist has taken part. The agent
  definitions under `.claude/agents/` are review roles worked through one at a time, not
  people.
- No model has ever heard a recording. The voice path (§33) is tested end to end against
  `MockTranscribe` and faked clients, and the policy it runs under keeps a recording away
  from every hosted provider by default — so until the owner runs a transcription model on
  their own hardware, `GET /ai/capabilities` reports `voice.input: false` and neither client
  offers a microphone. Reading an answer aloud needs no model and works today.
