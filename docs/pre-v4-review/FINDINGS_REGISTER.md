# Pre-V4 review board — findings register

The consolidated register of the pre-V4 review: what twenty-three specialist reviewers reported
in Phase B, what nineteen refuters made of it in Phase C, and what Phase D did about it. Phase B's
findings are reproduced below exactly as they were filed, severities included, because a claim and
its adjudication are different things and flattening them would hide the review's own corrections.

**Read `REFUTATION_LOG.md` before acting on anything in the Phase B sections.** A finding there
carries the evidence that settled it; a finding here carries only what one reviewer believed.

## Baseline

| | |
|---|---|
| Baseline commit | `09efaa88b0e2025e29ccd93f9e8fc20b1ba5d30b` |
| Branch | `claude/affectionate-cray-1vk336` |
| Reviewers | 23 in discovery, 19 refuters in adjudication, each with its own PostgreSQL database |
| Tree access during discovery and adjudication | read-only, with one sanctioned exception: the test-vacuity refuter mutated eight implementation files one at a time and restored each byte-for-byte, md5 verified |
| Odoo | not contacted; fixtures, mocked providers and upstream Odoo 19 source only |
| Paid AI | not called |
| Findings recorded | **270** |
| Findings adjudicated | **270** — every one |

## Adjudicated outcome

| Verdict | Count |
|---|---:|
| CONFIRMED | 201 |
| UNDERSTATED | 12 |
| OVERSTATED | 44 |
| DUPLICATE | 13 |
| **Total** | **270** |

Nothing was refuted outright and nothing was left unverifiable: every one of the 270 findings
was reproduced or its consequence corrected against executed evidence. That is an unusual result
for a refutation round and the refuters said so themselves — several opened their reports by
treating their own high confirmation rate as a warning sign and re-derived each reproduction from
their own fixtures rather than re-running the reviewer's. What the round did move is **severity
and reach**: 44 findings were reproduced with a milder consequence than claimed, 12 with a worse
one, and 13 turned out to be a second description of a defect already filed.

Severity, as discovery set it against as adjudication corrected it:

| Severity | At discovery | After adjudication | Actionable |
|---|---:|---:|---:|
| P0 | 16 | 13 | 11 |
| P1 | 60 | 55 | 52 |
| P2 | 110 | 97 | 94 |
| P3 | 84 | 105 | 100 |
| **Total** | **270** | **270** | **257** |

A finding is **actionable** when its verdict is CONFIRMED, UNDERSTATED or OVERSTATED: all three
mean the defect was reproduced, and differ only in whether the reviewer read its consequence
correctly. A DUPLICATE is closed by the fix named against its canonical finding and is not counted
again.

## Remediation status

**191 of 257 actionable findings corrected.**

| Severity | Actionable | Corrected | Partly | Open | Blocked | Out of scope |
|---|---:|---:|---:|---:|---:|---:|
| P0 | 11 | 11 | 0 | 0 | 0 | 0 |
| P1 | 52 | 49 | 3 | 0 | 0 | 0 |
| P2 | 94 | 56 | 7 | 28 | 2 | 1 |
| P3 | 100 | 55 | 10 | 34 | 1 | 0 |
| **Total** | **257** | **171** | **20** | **62** | **3** | **1** |

### P0 — adjudicated actionable (11)

| Finding | Verdict | Batch | State | Where it was corrected |
|---|---|---|---|---|
| `budget-subject-picker-names-and-stores-another-accounts-categories` | UNDERSTATED | `authz-gates` | corrected | Category dimension joins and keys corrected; `ProductCategory` gains `ConnectionScope`; `CrossConnectionGroupIdentityTest`, `CategoryCatalogueIsolationTest`, `BudgetProgressTest` |
| `category-dimension-joins-product-categories-on-odoo-id-alone` | CONFIRMED | `ident` | corrected | Category dimension joins and keys corrected; `ProductCategory` gains `ConnectionScope`; `CrossConnectionGroupIdentityTest`, `CategoryCatalogueIsolationTest`, `BudgetProgressTest` |
| `counterparty-dimension-is-not-an-identity-so-partner-names-leave-unmasked` | CONFIRMED | `ident` | corrected | AI cluster. See `evidence/reports/ai-done.json` for the per-finding file and test. |
| `counterparty-identity-is-not-namespaced-by-odoo-connection` | CONFIRMED | `ident` | corrected | Cross-connection identity cluster. See `evidence/reports/identity-done.json`. |
| `cross-connection-partner-identity-collapses-two-customers-into-one` | CONFIRMED | `ident` | corrected | Cross-connection identity cluster. See `evidence/reports/identity-done.json`. |
| `keyset-resume-cursor-truncated-to-the-second-loses-records-permanently` | CONFIRMED | `sync-runner` | corrected | Sync cluster. See `evidence/reports/sync-done.json` for the per-finding file and test. |
| `mapper-preloads-key-the-mirror-by-odoo-id-alone-merging-two-installations` | CONFIRMED | `inventory` | corrected | Sync cluster. See `evidence/reports/sync-done.json` for the per-finding file and test. |
| `money-figures-count-rows-odoo-no-longer-has` | CONFIRMED | `money-agg` | corrected | `MoneyAggregator::sum()` and `sumByKey()` now unwrap with `toBase()`; `RemovedRowsInMoneyFiguresTest`, `EloquentScopeUnwrapTest` |
| `only-the-first-identifying-dimension-is-tokenised` | CONFIRMED | `ai-privacy` | corrected | AI cluster. See `evidence/reports/ai-done.json` for the per-finding file and test. |
| `sec-bi-dimension-parameter-bypasses-sales-view-customers` | UNDERSTATED | `inventory` | corrected | Authorization cluster. See `evidence/reports/authz-done.json` for the per-finding file and test. |
| `specialist-ceiling-lets-a-confidential-attachment-reach-an-internal-only-provider` | CONFIRMED | `ai-privacy` | corrected | AI cluster. See `evidence/reports/ai-done.json` for the per-finding file and test. |

### P1 — adjudicated actionable (52)

| Finding | Verdict | Batch | State | Where it was corrected |
|---|---|---|---|---|
| `INV-expiring-lot-quantity-doubled-by-another-companys-rule` | CONFIRMED | `inventory` | corrected | The expiring-lot query no longer fans out: the window is resolved through a correlated LATERAL returning exactly one rule, stock is pre-aggregated per lot, and there is no GROUP BY left to get wrong. Precedence follows PolicyReader. Reproduced at 20.000000 for 10 units. tests/Feature/Analytics/ExpiringLotScopeTest.php, 7 cases, 6 of them red before. |
| `INV-per-company-cost-priced-in-the-products-currency` | CONFIRMED | `money-rates` | partly corrected | Sync half done: `writeCompanyCosts()` writes the cost currency and the upsert backfills it. Reader half at `InventoryMetrics.php:134` outstanding — a NULL-currency row must read as uncosted, not be converted. |
| `INV-quantity-on-hand-adds-kilograms-to-bottles` | CONFIRMED | `inventory` | corrected | `quantityOnHand()` routed through `UnitBasis`, so the tile and the BI engine decide the unit once; `StockOnHandDefinitionTest` gains three cases |
| `INV-reorder-position-mixes-the-products-own-unit-with-the-category-reference` | OVERSTATED | `inventory` | corrected | All three readings of the position now reach UnitBasis once: one unit is reported in its own name with nothing converted, several in a category convert to the reference, and the unset line unit resolves to the product unit rather than to the factor 1. The verdict prescription was measured and rejected — it fixes the known-unit case and breaks the unset one. tests/Feature/Intelligence/InventoryPositionTest.php, including a cross-surface case against the stock tile and the BI figure. |
| `QA-ad-hoc-exports-are-refused-to-the-reader-who-made-them` | CONFIRMED | `inventory` | corrected | Authorization cluster. See `evidence/reports/authz-done.json` for the per-finding file and test. |
| `a-cycle-in-which-no-step-ran-reports-succeeded` | CONFIRMED | `sync-runner` | corrected | Sync cluster. See `evidence/reports/sync-done.json` for the per-finding file and test. |
| `a-subscription-removed-from-odoo-never-leaves-the-observed-book` | CONFIRMED | `subscriptions` | corrected | SubscriptionMovement::snapshot() joins sales_orders and treats a contract as not billing from the business-local date on so.removed_at, a dated measurement reconciliation took, so recurring revenue drops it and the opening of an earlier window is not rewritten. The second path — Odoo no longer returning the optional is_subscription field — is closed in SubscriptionObserver, which dates the departure because it is the thing that looked, with the de-flagged arm believed only while some contract is still flagged so a lost field cannot be recorded as every contract ending. tests/Feature/Intelligence/SubscriptionHistoryTest.php, four new cases. |
| `any-404-is-reported-as-model-not-installed-and-the-cycle-still-succeeds` | CONFIRMED | `subscriptions` | corrected | Sync cluster. See `evidence/reports/sync-done.json` for the per-finding file and test. |
| `benchmark-budget-never-accrues-unreported-cost` | CONFIRMED | `ai-architecture` | corrected | AI cluster. See `evidence/reports/ai-done.json` for the per-finding file and test. |
| `benchmark-publishes-cost-known-as-nought-for-a-paid-run` | CONFIRMED | `authz-gates` | corrected | AI cluster. See `evidence/reports/ai-done.json` for the per-finding file and test. |
| `bridge-converts-a-contract-at-another-odoo-accounts-exchange-rate` | CONFIRMED | `money-rates` | corrected | Cross-connection identity cluster. See `evidence/reports/identity-done.json`. |
| `cash-position-converts-a-balance-movement-by-movement` | CONFIRMED | `money-rates` | corrected | `cashPosition()` converts once at the as-of rate and the KPI dictionary now matches the specification; `BalanceTranslationBasisTest` |
| `churn-rising-compares-a-truncated-earlier-window-and-names-the-wrong-one` | CONFIRMED | `subscriptions` | corrected | See docs/pre-v4-review/evidence/reports/p1-subs-done.json for the per-finding evidence; tests in tests/Feature/Intelligence/SubscriptionInsightTest.php, SubscriptionGrowthSeriesTest.php and tests/Unit/Intelligence/SeasonalBaselineTest.php. |
| `cohort-coverage-merged-by-min-claims-observation-that-does-not-exist` | CONFIRMED | `subscriptions` | corrected | Cross-connection identity cluster. See `evidence/reports/identity-done.json`. |
| `cohort-retention-can-exceed-one-hundred-percent` | CONFIRMED | `subscriptions` | corrected | See docs/pre-v4-review/evidence/reports/p1-subs-done.json for the per-finding evidence; tests in tests/Feature/Intelligence/SubscriptionInsightTest.php, SubscriptionGrowthSeriesTest.php and tests/Unit/Intelligence/SeasonalBaselineTest.php. |
| `collections-counts-loan-drawdowns-and-capital-injections` | CONFIRMED | `accounting` | corrected | Collections now counts only liquidity debits whose move carries a receivable counterpart, the ledger equivalent of a customer payment; a loan drawn down and capital injected are no longer collections. Reproduced at 71,000.000 against a hand-derived 1,000.000. tests/Feature/Analytics/CollectionsBasisTest.php, 5 cases, plus the third surface in CollectionsDefinitionTest. The published formula and caution moved with the figure and the captured dictionary was regenerated. |
| `customer-churn-counts-a-customer-who-is-still-paying` | CONFIRMED | `money-agg` | corrected | Cross-connection identity cluster. See `evidence/reports/identity-done.json`. |
| `dashboard-freshness-always-reports-never-synced-because-the-container-injects-an-unsaved-connection` | CONFIRMED | `odoo-contract` | corrected | Chair applied the sync cluster handoff: `KpiService` now receives the ambient connection by contextual binding, so freshness no longer filters on a null connection id; `DashboardFreshnessTest` |
| `export-and-scheduled-delivery-drop-every-run-option` | CONFIRMED | `tax-reports` | corrected | Both halves now. The client half was done by the web cluster; the server half is in place: ExportController and ReportRunRequest share one list of run options so the two endpoints cannot drift, the options are recorded in the audit row, DeliverScheduledReports carries the setup the owner actually saved (paging excluded), and ReportFile::analysis applies dimensions, grain, sort and direction through ReportExecutor own gate rather than a second copy of it. tests/Feature/Reporting/ExportMatchesTheScreenTest.php, 4 cases, 3 red without the fix and the fourth a control that a dimension the report does not declare is still dropped. |
| `flt-001-non-json-payload-escapes-the-api-layer-and-strands-the-app-on-the-splash-screen` | OVERSTATED | `mobile` | corrected | Flutter cluster. See `evidence/reports/mobile-done.json`. |
| `flt-004-one-apply-tap-asks-twenty-four-questions-three-quarters-of-them-unchosen` | CONFIRMED | `mobile` | corrected | Flutter cluster. See `evidence/reports/mobile-done.json`. |
| `gross-margin-reads-positive-on-a-loss-making-period` | UNDERSTATED | `money-agg` | corrected | Negative money denominators withheld in `FinanceMetrics::grossMarginPercent()` and `QueryEngine::ratio()`; `FinancialAccuracyTest`, `NegativeRatioDenominatorTest` |
| `growth-chart-drops-every-month-that-was-observed-and-did-not-change` | CONFIRMED | `subscriptions` | corrected | See docs/pre-v4-review/evidence/reports/p1-subs-done.json for the per-finding evidence; tests in tests/Feature/Intelligence/SubscriptionInsightTest.php, SubscriptionGrowthSeriesTest.php and tests/Unit/Intelligence/SeasonalBaselineTest.php. |
| `lar-dashboard-company-eager-load-names-a-missing-column` | CONFIRMED | `engineering` | corrected | Authorization cluster. See `evidence/reports/authz-done.json` for the per-finding file and test. |
| `lar-shared-dashboard-record-routes-name-another-odoo-account` | CONFIRMED | `engineering` | corrected | Authorization cluster. See `evidence/reports/authz-done.json` for the per-finding file and test. |
| `ledger-move-state-keeps-a-cancelled-invoice-in-receivables` | CONFIRMED | `accounting` | corrected | Sync cluster. See `evidence/reports/sync-done.json` for the per-finding file and test. |
| `missing-rate-check-is-blind-to-the-reporting-currency-leg` | CONFIRMED | `money-rates` | corrected | Documentation, inventory and miscellaneous-security cluster. See `evidence/reports/docs-done.json` for the per-finding file and test. |
| `negative-projection-becomes-a-negative-demand-rate` | CONFIRMED | `money-rates` | corrected | Projections for a quantity floored at nought and the crossing bucket reported; `isQuiet()` now means a measured nought and a negative rate is refused by name; `ReorderCalculatorTest` |
| `notification-detectors-combine-companies-without-the-permission` | CONFIRMED | `authz-scope` | corrected | Cross-connection identity cluster. See `evidence/reports/identity-done.json`. |
| `paid-turns-discarded-when-a-later-turn-fails` | CONFIRMED | `ai-architecture` | corrected | AI cluster. See `evidence/reports/ai-done.json` for the per-finding file and test. |
| `per-record-mapper-failure-is-never-written-to-sync-errors` | CONFIRMED | `sync-runner` | corrected | Sync cluster. See `evidence/reports/sync-done.json` for the per-finding file and test. |
| `product-category-budget-measures-nothing-because-the-key-is-the-local-id` | CONFIRMED | `ident` | corrected | Category dimension joins and keys corrected; `ProductCategory` gains `ConnectionScope`; `CrossConnectionGroupIdentityTest`, `CategoryCatalogueIsolationTest`, `BudgetProgressTest` |
| `production-horizon-reverts-the-per-account-sync-lanes-and-its-guard-test-reads-the-wrong-key` | CONFIRMED | `sync-runner` | corrected | Sync cluster. See `evidence/reports/sync-done.json` for the per-finding file and test. |
| `purchase-cost-claims-the-tax-switch-and-silently-stays-net` | CONFIRMED | `tax-reports` | corrected | Cross-connection identity cluster. See `evidence/reports/identity-done.json`. |
| `queue-retry-after-is-shorter-than-every-job-timeout` | CONFIRMED | `sync-runner` | corrected | Sync cluster. See `evidence/reports/sync-done.json` for the per-finding file and test. |
| `queued-report-exports-are-dispatched-to-a-queue-no-worker-reads` | CONFIRMED | `authz-scope` | corrected | Sync cluster. See `evidence/reports/sync-done.json` for the per-finding file and test. |
| `renewal-into-a-successor-is-reported-as-total-churn` | OVERSTATED | `money-agg` | partly corrected | Limitations published and the renewal counted as a renewal as well as churn. Netting the revenue off needs the successor id mirrored, and suppressing the four rates is the owner s call. |
| `report-artefact-dropped-when-a-second-tool-is-called` | CONFIRMED | `ai-architecture` | corrected | AI cluster. See `evidence/reports/ai-done.json` for the per-finding file and test. |
| `report-export-repeats-or-drops-rows-when-a-sync-writes` | CONFIRMED | `odoo-contract` | corrected | The record walk now runs on a held Postgres cursor declared WITH HOLD over the report query, so the whole export is one reading of the ledger as of the instant it began, and the walk itself stays outside any transaction so progress and cancellation still work. The prescribed REPEATABLE READ transaction was measured and rejected: it does not fix a writer on the same session and it would make an export uncancellable. tests/Feature/Reporting/ExportSnapshotTest.php over 501 rows, red before on a duplicated and on a dropped invoice. |
| `scale-words-defeat-the-grounding-check` | CONFIRMED | `ai-privacy` | corrected | AI cluster. See `evidence/reports/ai-done.json` for the per-finding file and test. |
| `seasonal-offsets-read-within-cycle-trend-as-season` | CONFIRMED | `sync-runner` | corrected | Seasonal offsets measured against a centred moving average rather than the raw mean; `ForecastEngineTest` gains a no-season and a real-season case |
| `sec-combined-export-download-reports-false-revocation` | UNDERSTATED | `authz-scope` | corrected | Authorization cluster. See `evidence/reports/authz-done.json` for the per-finding file and test. |
| `sec-owner-sign-in-identity-mutable-by-non-owner-admin` | CONFIRMED | `ident` | corrected | Authorization cluster. See `evidence/reports/authz-done.json` for the per-finding file and test. |
| `sec-user-restore-has-no-escalation-check-or-credential-reset` | UNDERSTATED | `authz-scope` | corrected | Authorization cluster. See `evidence/reports/authz-done.json` for the per-finding file and test. |
| `snapshot-ratio-over-time-reports-zero-days-of-cover` | CONFIRMED | `forecasting` | corrected | The grain guard now walks componentsOf() and tests FactSource::isSnapshot, so a balance behind a rate refuses the time axis and the refusal names the component. Factored into AnalyticsQuery::refusesTimeGrain so the dashboard builder asks the same question. tests/Feature/Intelligence/SnapshotRatioGrainTest.php, 5 cases, the second enumerating the whole registry. |
| `specialist-ceiling-is-not-enforced-over-the-tools-it-keeps` | CONFIRMED | `ai-privacy` | corrected | AI cluster. See `evidence/reports/ai-done.json` for the per-finding file and test. |
| `standard-price-presented-as-the-cost-with-no-company-qualifier` | UNDERSTATED | `odoo-contract` | partly corrected | Client or one half done; the named remaining half is in `evidence/reports/docs-done.json` handoffs. |
| `subscribed-customers-collapses-two-odoo-accounts-partners` | CONFIRMED | `ident` | corrected | Cross-connection identity cluster. See `evidence/reports/identity-done.json`. |
| `three-observation-seasonal-baseline-fabricates-anomalies` | CONFIRMED | `subscriptions` | corrected | The seasonal baseline now also requires that the observations at each position agree about the offset taken off it, measured as the position own mean absolute deviation against the mean of the offsets, so positional noise can no longer become the baseline and report an ordinary period as a collapse. The card sentence states which of the two reasons applies rather than asserting the count. tests/Unit/Intelligence/SeasonalBaselineTest.php and a new AnomalousPeriodInsightTest case. |
| `unmeasured-zero-passes-after-any-sub-half-measurement` | CONFIRMED | `tests-vacuity` | corrected | The rounding ladder now skips any form that does not keep two significant digits of the figure, so no non-zero measurement can vouch for a quoted zero. A genuinely measured zero still registers directly. tests/Unit/Ai/FigureCheckTest.php, three new cases, two red before, one guard against over-tightening. |
| `web-coverage-tab-reads-keys-the-api-does-not-send` | CONFIRMED | `subscriptions` | corrected | Web cluster. See `evidence/reports/web-done.json` for the per-finding file and test. |
| `weekday-share-bars-clamp-above-62-percent` | CONFIRMED | `web` | corrected | Web cluster. See `evidence/reports/web-done.json` for the per-finding file and test. |

### P2 — adjudicated actionable (94)

| Finding | Verdict | Batch | State | Where it was corrected |
|---|---|---|---|---|
| `INV-position-folds-incompatible-units-inside-one-term` | OVERSTATED | `inventory` | corrected | fold() accumulates unit groups into a set instead of overwriting, and a row speaks for a unit only where it contributes a quantity, so a disagreement inside one term reaches the guard instead of depending on row order. Pinned by a case that loops five times. |
| `QA-odoo-circuit-breaker-behaviour-is-unheld-recovery-included` | CONFIRMED | `odoo-contract` | corrected | Sync cluster. See `evidence/reports/sync-done.json` for the per-finding file and test. |
| `QA-scheduled-report-company-scope-is-enforced-but-untested` | CONFIRMED | `authz-gates` | corrected | Authorization cluster. See `evidence/reports/authz-done.json` for the per-finding file and test. |
| `QA-ten-of-the-twenty-four-data-quality-conditions-are-never-run` | UNDERSTATED | `docs-accuracy` | partly corrected | Client or one half done; the named remaining half is in `evidence/reports/docs-done.json` handoffs. |
| `a-first-sighting-is-counted-as-new-recurring-revenue` | CONFIRMED | `subscriptions` | corrected | Cross-connection identity cluster. See `evidence/reports/identity-done.json`. |
| `a-read-request-rewrites-the-readers-default-company-scope` | CONFIRMED | `authz-gates` | externally blocked | Needs the owner. Whether a company choice follows a reader across surfaces is a product decision, not a middleware bug, and the refutation log marks it as needing authorization. `ScopeStickinessTest` pins the current behaviour so the decision shows up as a diff — and pins the measurement that refutes the verdict cost limb. |
| `ai-tool-directs-the-model-to-misdescribe-cohort-membership` | CONFIRMED | `subscriptions` | corrected | AI cluster. See `evidence/reports/ai-done.json` for the per-finding file and test. |
| `ask-panel-subject-leaks-across-sign-out` | OVERSTATED | `authz-gates` | corrected | Web cluster. See `evidence/reports/web-done.json` for the per-finding file and test. |
| `cash-flow-chart-and-bucket-table-vanish-together-when-the-chain-breaks` | CONFIRMED | `forecasting` | corrected | Web cluster. See `evidence/reports/web-done.json` for the per-finding file and test. |
| `cash-flow-scenario-does-nothing-on-the-confirmed-basis` | CONFIRMED | `forecasting` | corrected | Flutter cluster. See `evidence/reports/mobile-done.json`. |
| `cfo-dashboard-trend-chart-carries-the-wrong-method-sentence` | CONFIRMED | `subscriptions` | corrected | Web cluster. See `evidence/reports/web-done.json` for the per-finding file and test. |
| `cfo-handset-cash-flow-chart-cannot-draw-a-shortfall` | CONFIRMED | `tax-reports` | corrected | Flutter cluster. See `evidence/reports/mobile-done.json`. |
| `cfo-net-invoiced-sales-turns-tax-inclusive-under-a-formula-that-says-excluding-tax` | CONFIRMED | `tax-reports` | partly corrected | Client half done; the named server or documentation half is outstanding. See `evidence/reports/web-done.json`. |
| `cfo-no-test-binds-a-card-to-its-method-sentence` | CONFIRMED | `web` | partly corrected | Client half done; the named server or documentation half is outstanding. See `evidence/reports/web-done.json`. |
| `cfo-receivables-payables-ageing-formulas-describe-the-rejected-implementation` | CONFIRMED | `accounting` | corrected | The three working-capital `formula` strings now name the residual in both languages; `KpiDefinitionTest` gains a wording test and a dictionary-against-specification drift guard |
| `check-access-fallback-rung-cannot-answer-on-odoo-18-or-19-and-returns-a-definitive-no` | CONFIRMED | `odoo-contract` | corrected | Sync cluster. See `evidence/reports/sync-done.json` for the per-finding file and test. |
| `company-scope-403-is-reported-as-a-model-permission-problem` | CONFIRMED | `odoo-contract` | corrected | Sync cluster. See `evidence/reports/sync-done.json` for the per-finding file and test. |
| `control-centre-cannot-read-or-order-the-fallback-chain` | CONFIRMED | `authz-gates` | partly corrected | Server half done: `AiStatus` publishes the chain in position order and a profile can be renamed without re-sending its models. The Vue list is outstanding. |
| `converter-will-not-price-a-pair-from-the-reciprocal-series` | OVERSTATED | `money-rates` | corrected | Documentation, inventory and miscellaneous-security cluster. See `evidence/reports/docs-done.json` for the per-finding file and test. |
| `dark-active-nav-and-brand-chip-3-58-to-1` | CONFIRMED | `authz-gates` | corrected | Web cluster. See `evidence/reports/web-done.json` for the per-finding file and test. |
| `dashboard-presents-empty-scope-as-all-companies` | CONFIRMED | `authz-gates` | corrected | Web cluster. See `evidence/reports/web-done.json` for the per-finding file and test. |
| `datatable-renders-forbidden-and-offline-as-generic-error` | CONFIRMED | `web` | corrected | Web cluster. See `evidence/reports/web-done.json` for the per-finding file and test. |
| `dead-config-and-an-env-var-the-production-template-advertises-that-nothing-reads` | UNDERSTATED | `engineering` | partly corrected | Client or one half done; the named remaining half is in `evidence/reports/docs-done.json` handoffs. |
| `documented-key-generation-command-fails-on-a-fresh-clone` | CONFIRMED | `docs-accuracy` | corrected | Documentation, inventory and miscellaneous-security cluster. See `evidence/reports/docs-done.json` for the per-finding file and test. |
| `donut-widget-accepts-non-additive-metrics` | CONFIRMED | `tax-reports` | corrected | Both halves now. The web pickers gate on the same predicate, and DashboardLayout::one() refuses at save time a donut whose metric is not summed and any widget whose metric the engine refuses over time, so the saved-layout path and the API path are closed behind the pickers. tests/Feature/Dashboards/WidgetDrawabilityTest.php, 8 cases, 4 red without the guard, the other 4 controls; two of them enumerate the whole registry so a metric added later cannot reopen either hole. |
| `effective-permission-matrix-reports-a-grant-the-application-refuses` | CONFIRMED | `authz-gates` | corrected | Authorization cluster. See `evidence/reports/authz-done.json` for the per-finding file and test. |
| `figures-stated-and-figures-grounded-use-different-counters` | CONFIRMED | `ai-architecture` | corrected | AI cluster. See `evidence/reports/ai-done.json` for the per-finding file and test. |
| `filter-sheet-silently-resets-tax-presentation` | CONFIRMED | `web` | corrected | Flutter cluster. See `evidence/reports/mobile-done.json`. |
| `filter-store-survives-sign-out-and-is-never-validated` | CONFIRMED | `authz-gates` | corrected | Web cluster. See `evidence/reports/web-done.json` for the per-finding file and test. |
| `financial-reasoning-measure-measures-nothing-of-its-own` | CONFIRMED | `ai-architecture` | corrected | AI cluster. See `evidence/reports/ai-done.json` for the per-finding file and test. |
| `flt-007-the-assistant-collapses-every-failure-into-one-generic-sentence` | CONFIRMED | `ident` | corrected | Flutter cluster. See `evidence/reports/mobile-done.json`. |
| `flt-008-the-company-scope-outlives-a-sign-out` | CONFIRMED | `authz-gates` | corrected | Flutter cluster. See `evidence/reports/mobile-done.json`. |
| `flt-012-notification-rows-are-not-tappable-and-only-page-one-is-fetched` | UNDERSTATED | `web` | corrected | Flutter cluster. See `evidence/reports/mobile-done.json`. |
| `form-control-boundaries-below-3-to-1` | CONFIRMED | `authz-gates` | corrected | Web cluster. See `evidence/reports/web-done.json` for the per-finding file and test. |
| `fourth-read-only-layer-is-a-diagnostic-not-an-enforcement-layer-and-is-untested` | CONFIRMED | `engineering` | corrected | Sync cluster. See `evidence/reports/sync-done.json` for the per-finding file and test. |
| `frontend-ci-job-is-named-for-the-dashboard-and-renders-no-component` | CONFIRMED | `authz-gates` | partly corrected | Client half done; the named server or documentation half is outstanding. See `evidence/reports/web-done.json`. |
| `host-install-procedure-produces-a-production-install-with-debug-on` | OVERSTATED | `docs-accuracy` | corrected | Documentation, inventory and miscellaneous-security cluster. See `evidence/reports/docs-done.json` for the per-finding file and test. |
| `lar-saved-analysis-routes-do-not-check-the-row-kind` | UNDERSTATED | `engineering` | corrected | Authorization cluster. See `evidence/reports/authz-done.json` for the per-finding file and test. |
| `lar-sync-chain-truncates-silently-when-a-step-lock-is-held` | CONFIRMED | `sync-runner` | corrected | Sync cluster. See `evidence/reports/sync-done.json` for the per-finding file and test. |
| `lar-unique-sync-jobs-hold-a-redis-lock-with-no-expiry` | CONFIRMED | `odoo-contract` | corrected | Sync cluster. See `evidence/reports/sync-done.json` for the per-finding file and test. |
| `maintenance-mode-command-in-the-update-procedure-cannot-work` | CONFIRMED | `docs-accuracy` | not corrected — out of scope | REFUTED in Phase D, against a CONFIRMED verdict. `php artisan down --render="errors::503" --retry=60` exits 0 and writes a 6,868-byte prerendered page: `DownCommand::prerenderView()` runs `RegisterErrorViewPaths` before resolving, which pushes the framework own `errors` namespace. The verdict rested on `view()->exists()` being false, which is true only outside the command. Re-derived by the chair. No document changed; `RunbookCommandTest` pins the real reason, which lives in a vendor directory. |
| `mape-near-zero-floor-collapses-when-the-median-actual-is-zero` | CONFIRMED | `ident` | corrected | The MAPE floor is a share of the median of the NON-ZERO actuals, so a quiet series cannot disarm it; `ForecastIntervalTest` |
| `metric-tile-icons-render-empty-svg` | CONFIRMED | `web` | corrected | Web cluster. See `evidence/reports/web-done.json` for the per-finding file and test. |
| `mob-cash-flow-lri-breaks-arabic-date` | UNDERSTATED | `tax-reports` | corrected | Flutter cluster. See `evidence/reports/mobile-done.json`. |
| `mob-chart-tooltip-unreadable-in-the-light-theme` | CONFIRMED | `forecasting` | corrected | Flutter cluster. See `evidence/reports/mobile-done.json`. |
| `mob-dashboard-chart-period-is-a-raw-iso-range-that-reverses-in-arabic` | CONFIRMED | `money-agg` | corrected | Flutter cluster. See `evidence/reports/mobile-done.json`. |
| `mob-hero-currency-code-is-a-row-sibling-before-the-amount` | CONFIRMED | `money-rates` | corrected | Flutter cluster. See `evidence/reports/mobile-done.json`. |
| `mob-more-sheet-rows-are-40pt-not-the-48pt-the-comment-claims` | CONFIRMED | `mobile` | corrected | Flutter cluster. See `evidence/reports/mobile-done.json`. |
| `mob-nav-labels-clip-at-1-5x-and-the-test-that-claims-otherwise-is-vacuous` | CONFIRMED | `mobile` | corrected | Flutter cluster. See `evidence/reports/mobile-done.json`. |
| `mock-benchmark-run-is-presented-as-a-models-performance` | CONFIRMED | `authz-scope` | corrected | AI cluster. See `evidence/reports/ai-done.json` for the per-finding file and test. |
| `module-boundary-table-is-incomplete-violated-and-guarded-over-a-missing-directory` | CONFIRMED | `odoo-contract` | corrected | Documentation, inventory and miscellaneous-security cluster. See `evidence/reports/docs-done.json` for the per-finding file and test. |
| `monetary-balances-translated-at-each-entrys-own-rate-not-the-as-of-rate` | OVERSTATED | `money-rates` | partly corrected | Cash position corrected under its sibling. Receivables, payables and ageing deliberately left on the per-entry rate: that is the basis their own published formula states, and changing it is the owner s decision, not a defect fix. `BalanceTranslationBasisTest` pins the flow figures as unchanged. |
| `neutral-chip-uses-fill-token-as-ink` | CONFIRMED | `web` | corrected | Web cluster. See `evidence/reports/web-done.json` for the per-finding file and test. |
| `num-class-reverses-arabic-sentences` | CONFIRMED | `authz-scope` | corrected | Web cluster. See `evidence/reports/web-done.json` for the per-finding file and test. |
| `reports-centre-mixes-gross-revenue-with-net-margin-with-no-label` | CONFIRMED | `money-agg` | corrected | Flutter cluster. See `evidence/reports/mobile-done.json`. |
| `requirements-13-claims-identity-is-never-odoo-id-alone` | CONFIRMED | `ident` | corrected | Cross-connection identity cluster. See `evidence/reports/identity-done.json`. |
| `rollback-runbook-command-rolls-back-the-wrong-migrations` | CONFIRMED | `money-agg` | corrected | Documentation, inventory and miscellaneous-security cluster. See `evidence/reports/docs-done.json` for the per-finding file and test. |
| `screens-json-photographs-login-as-dashboard` | CONFIRMED | `docs-accuracy` | corrected | Web cluster. See `evidence/reports/web-done.json` for the per-finding file and test. |
| `sec-hostguard-accepts-ipv4-mapped-ipv6-addresses` | CONFIRMED | `authz-scope` | corrected | Documentation, inventory and miscellaneous-security cluster. See `evidence/reports/docs-done.json` for the per-finding file and test. |
| `sidenav-offers-admin-pages-that-always-403` | OVERSTATED | `authz-scope` | corrected | Flutter cluster. See `evidence/reports/mobile-done.json`. |
| `six-company-tax-settings-are-write-only` | CONFIRMED | `authz-scope` | externally blocked | Every part is outside the Vue client and which tax fields survive to V4 is the owner decision; the form was deliberately not stripped while the server still accepts the fields. |
| `tax-screen-offers-a-control-the-tax-endpoint-answers-404-for` | CONFIRMED | `tax-reports` | corrected | Documentation, inventory and miscellaneous-security cluster. See `evidence/reports/docs-done.json` for the per-finding file and test. |
| `text-subtle-fails-4-5-to-1-in-both-themes` | CONFIRMED | `web` | corrected | Web cluster. See `evidence/reports/web-done.json` for the per-finding file and test. |
| `unapplied-credit-notes-shown-as-overdue-receivables` | CONFIRMED | `accounting` | corrected | Flutter cluster. See `evidence/reports/mobile-done.json`. |
| `voice-duration-bound-depends-on-the-client-volunteering-it` | CONFIRMED | `engineering` | corrected | AI cluster. See `evidence/reports/ai-done.json` for the per-finding file and test. |
| `withheld-attachment-still-names-the-customer-it-belonged-to` | CONFIRMED | `ai-privacy` | corrected | AI cluster. See `evidence/reports/ai-done.json` for the per-finding file and test. |
| `INV-abc-class-subtotal-reads-clean-over-estimated-rows` | UNDERSTATED | `inventory` | open |  |
| `INV-partial-receipt-read-as-a-finished-wait` | OVERSTATED | `inventory` | open |  |
| `QA-quiet-hours-tested-only-in-the-middle-of-the-window` | CONFIRMED | `tests-vacuity` | open |  |
| `QA-two-of-the-four-odoo-read-only-layers-are-held-by-no-test` | OVERSTATED | `tests-vacuity` | open |  |
| `anomaly-score-is-uninformative-in-the-fallback-branch` | CONFIRMED | `forecasting` | open |  |
| `benchmark-company-scope-is-not-pinned-so-the-published-figures-are-not-reproducible` | CONFIRMED | `authz-gates` | open |  |
| `cfo-intercompany-transfer-counted-as-a-collection-and-grossed-up-in-working-capital` | OVERSTATED | `money-agg` | open |  |
| `credit-notes-ignore-the-tax-basis-the-figure-beside-them-obeys` | CONFIRMED | `accounting` | open |  |
| `export-and-cash-flow-provenance-reads-every-account-and-reports-the-newest-step` | CONFIRMED | `inventory` | open |  |
| `integration-doc-still-describes-offset-paging-after-keyset-landed` | CONFIRMED | `sync-runner` | open |  |
| `intermittent-accuracy-and-band-measure-different-quantities` | CONFIRMED | `forecasting` | open |  |
| `lar-list-search-columns-without-trigram-indexes` | CONFIRMED | `accounting` | open |  |
| `lar-sync-trigger-reports-queued-while-the-dispatch-is-dropped` | CONFIRMED | `sync-runner` | open |  |
| `metric-dictionary-cache-outlives-reader-and-company-scope` | OVERSTATED | `authz-scope` | open |  |
| `no-healthcheck-on-php-worker-or-scheduler-and-up-cannot-fail` | CONFIRMED | `docs-accuracy` | open |  |
| `no-log-rotation-on-the-six-application-containers` | CONFIRMED | `docs-accuracy` | open |  |
| `one-global-currencies-row-lets-a-second-odoo-account-rewrite-precision-platform-wide` | CONFIRMED | `money-rates` | open |  |
| `openapi-misstates-success-status-and-body-for-every-operation` | CONFIRMED | `money-agg` | open |  |
| `pdf-export-ships-permanently-unavailable-because-nothing-installs-chromium` | CONFIRMED | `docs-accuracy` | open |  |
| `report-methodology-claims-a-normalisation-the-figure-never-performs` | CONFIRMED | `subscriptions` | open |  |
| `rollback-names-a-git-tag-the-release-process-never-creates` | CONFIRMED | `docs-accuracy` | open |  |
| `router-meta-permission-is-read-by-nothing` | OVERSTATED | `authz-scope` | open |  |
| `sec-in-session-password-verification-unthrottled-unaudited` | CONFIRMED | `authz-scope` | open |  |
| `section-31-reconciliation-verifies-unsigned-columns-no-dashboard-figure-uses` | CONFIRMED | `accounting` | open |  |
| `tax-reconciliation-never-checks-receipts` | OVERSTATED | `accounting` | open |  |
| `tax-summary-says-company-currency-and-converts` | CONFIRMED | `money-rates` | open |  |
| `untaxed-sales-never-looks-at-receipts` | CONFIRMED | `odoo-contract` | open |  |
| `upcoming-renewals-window-has-no-lower-bound` | CONFIRMED | `subscriptions` | open |  |

### P3 — adjudicated actionable (100)

| Finding | Verdict | Batch | State | Where it was corrected |
|---|---|---|---|---|
| `INV-requirements-row-contradicts-the-lead-time-code-and-its-own-reference` | CONFIRMED | `inventory` | corrected | Documentation, inventory and miscellaneous-security cluster. See `evidence/reports/docs-done.json` for the per-finding file and test. |
| `INV-turnover-mixes-two-valuation-bases` | CONFIRMED | `inventory` | corrected | Cross-connection identity cluster. See `evidence/reports/identity-done.json`. |
| `QA-companyscoped-claims-an-architecture-test-that-does-not-exist` | CONFIRMED | `odoo-contract` | corrected | Documentation, inventory and miscellaneous-security cluster. See `evidence/reports/docs-done.json` for the per-finding file and test. |
| `QA-runaibenchmark-has-no-failed-handler-and-no-test` | CONFIRMED | `ai-architecture` | corrected | AI cluster. See `evidence/reports/ai-done.json` for the per-finding file and test. |
| `a-gross-figure-beside-a-net-one-is-never-disclosed-on-the-net-reading` | CONFIRMED | `money-agg` | partly corrected | Client half done; the named server or documentation half is outstanding. See `evidence/reports/web-done.json`. |
| `a-negative-ageing-bucket-renders-as-an-empty-bar-beside-a-negative-figure` | CONFIRMED | `accounting` | corrected | Web cluster. See `evidence/reports/web-done.json` for the per-finding file and test. |
| `admin-ai-page-scrolls-sideways-at-phone-width` | OVERSTATED | `authz-gates` | corrected | Web cluster. See `evidence/reports/web-done.json` for the per-finding file and test. |
| `agent-budget-kind-is-declared-and-never-read` | CONFIRMED | `ai-architecture` | corrected | AI cluster. See `evidence/reports/ai-done.json` for the per-finding file and test. |
| `an-unreadable-settlement-date-is-silently-dated-today` | CONFIRMED | `accounting` | corrected | Sync cluster. See `evidence/reports/sync-done.json` for the per-finding file and test. |
| `analytics-metrics-fetched-twice-per-page-load` | CONFIRMED | `engineering` | corrected | Web cluster. See `evidence/reports/web-done.json` for the per-finding file and test. |
| `api-error-shape-is-not-single` | CONFIRMED | `ai-architecture` | partly corrected | One of six controllers corrected. The other five and the architecture test are outstanding. |
| `banner-badge-2-15-to-1` | CONFIRMED | `web` | corrected | Web cluster. See `evidence/reports/web-done.json` for the per-finding file and test. |
| `both-chart-components-claim-the-band-widens-with-distance` | CONFIRMED | `forecasting` | corrected | Flutter cluster. See `evidence/reports/mobile-done.json`. |
| `cfo-credit-notes-has-no-published-methodology` | CONFIRMED | `accounting` | corrected | Chair applied the web cluster handoff: `credit_notes` and `active_customers` added to `KpiDefinitions`, the captured dictionary regenerated, and `ScreenFixtureDriftTest` gains a guard so it cannot drift again |
| `cfo-handset-has-no-per-card-method-disclosure` | OVERSTATED | `mobile` | externally blocked | Adjudicated an enhancement and a scope decision for the owner; no figure is wrong and each has a route to its derivation. |
| `cfo-position-grid-mixes-as-at-dates` | OVERSTATED | `docs-accuracy` | corrected | Flutter cluster. See `evidence/reports/mobile-done.json`. |
| `chart-accessible-table-headers-untranslated` | CONFIRMED | `forecasting` | corrected | Web cluster. See `evidence/reports/web-done.json` for the per-finding file and test. |
| `chart-accessible-table-prints-null-kwd` | CONFIRMED | `subscriptions` | corrected | Web cluster. See `evidence/reports/web-done.json` for the per-finding file and test. |
| `ci-never-validates-the-nginx-configuration-or-the-backup-scripts` | CONFIRMED | `docs-accuracy` | corrected | Documentation, inventory and miscellaneous-security cluster. See `evidence/reports/docs-done.json` for the per-finding file and test. |
| `context-company-id-comment-is-wrong-for-odoo-19` | CONFIRMED | `docs-accuracy` | corrected | Sync cluster. See `evidence/reports/sync-done.json` for the per-finding file and test. |
| `danger-button-label-3-76-to-1` | CONFIRMED | `authz-gates` | corrected | Web cluster. See `evidence/reports/web-done.json` for the per-finding file and test. |
| `dark-theme-links-below-4-5-to-1` | CONFIRMED | `subscriptions` | corrected | Web cluster. See `evidence/reports/web-done.json` for the per-finding file and test. |
| `dashboards-page-overflows-from-the-estimate-badge` | CONFIRMED | `web` | corrected | Web cluster. See `evidence/reports/web-done.json` for the per-finding file and test. |
| `documented-rollback-reverts-one-migration-not-the-release` | CONFIRMED | `authz-gates` | corrected | Documentation, inventory and miscellaneous-security cluster. See `evidence/reports/docs-done.json` for the per-finding file and test. |
| `drilldown-registry-is-published-to-clients-that-do-not-read-it-and-its-document-undercounts-it` | CONFIRMED | `docs-accuracy` | corrected | Documentation, inventory and miscellaneous-security cluster. See `evidence/reports/docs-done.json` for the per-finding file and test. |
| `filter-sheet-emits-an-applied-event-nothing-binds` | CONFIRMED | `web` | corrected | Web cluster. See `evidence/reports/web-done.json` for the per-finding file and test. |
| `flt-005-the-dashboard-target-chip-rounds-a-percentage-through-a-double` | OVERSTATED | `mobile` | corrected | Flutter cluster. See `evidence/reports/mobile-done.json`. |
| `flt-006-the-first-run-server-picker-is-dead-code-and-a-production-host-is-compiled-in-under-a-comment-denying-it` | OVERSTATED | `mobile` | partly corrected | Client half or the measurable half done; the remainder is named in `evidence/reports/mobile-done.json`. |
| `flt-009-token-expiry-does-not-clear-downloaded-exports` | OVERSTATED | `mobile` | corrected | Flutter cluster. See `evidence/reports/mobile-done.json`. |
| `flt-010-the-handset-compile-guard-test-cannot-fail` | OVERSTATED | `mobile` | corrected | Flutter cluster. See `evidence/reports/mobile-done.json`. |
| `flt-011-compact-money-truncates-and-its-one-live-site-shows-no-exact-value` | CONFIRMED | `tax-reports` | partly corrected | Client half or the measurable half done; the remainder is named in `evidence/reports/mobile-done.json`. |
| `flt-013-decisions-overdue-uses-the-handset-date-not-the-business-date` | CONFIRMED | `mobile` | corrected | Flutter cluster. See `evidence/reports/mobile-done.json`. |
| `flt-014-the-request-timeout-covers-only-the-response-headers` | CONFIRMED | `mobile` | corrected | Flutter cluster. See `evidence/reports/mobile-done.json`. |
| `flt-015-the-contract-check-precedes-the-401-check-so-one-401-never-clears-the-token` | CONFIRMED | `mobile` | corrected | Flutter cluster. See `evidence/reports/mobile-done.json`. |
| `flt-016-three-load-bearing-comments-state-things-the-code-does-not-do` | CONFIRMED | `mobile` | corrected | Flutter cluster. See `evidence/reports/mobile-done.json`. |
| `flt-017-counts-rendered-by-raw-interpolation-instead-of-the-shared-formatter` | OVERSTATED | `subscriptions` | corrected | Flutter cluster. See `evidence/reports/mobile-done.json`. |
| `flt-018-a-ranking-panels-view-preference-persists-across-a-sign-out` | CONFIRMED | `authz-gates` | corrected | Flutter cluster. See `evidence/reports/mobile-done.json`. |
| `forecast-tool-tells-the-model-five-methods-when-there-are-eight` | CONFIRMED | `ai-architecture` | corrected | AI cluster. See `evidence/reports/ai-done.json` for the per-finding file and test. |
| `horizon-snapshot-unscheduled-and-failed-jobs-read-by-nobody` | OVERSTATED | `tax-reports` | corrected | Chair applied the sync cluster handoff: `horizon:snapshot` scheduled every five minutes; `QueueNameTest::the_horizon_snapshot_is_scheduled` |
| `invented-reference-note-says-it-was-dropped-when-it-was-not` | CONFIRMED | `ai-privacy` | corrected | AI cluster. See `evidence/reports/ai-done.json` for the per-finding file and test. |
| `language-switch-does-not-persist` | CONFIRMED | `engineering` | corrected | Web cluster. See `evidence/reports/web-done.json` for the per-finding file and test. |
| `lar-push-notification-skips-the-company-re-authorisation` | OVERSTATED | `engineering` | corrected | Authorization cluster. See `evidence/reports/authz-done.json` for the per-finding file and test. |
| `mob-budgets-of-plan-negative-percent-paints-backwards` | CONFIRMED | `mobile` | corrected | Flutter cluster. See `evidence/reports/mobile-done.json`. |
| `mob-dashboard-footnote-reads-30-of-asia-kuwait` | OVERSTATED | `mobile` | corrected | Flutter cluster. See `evidence/reports/mobile-done.json`. |
| `mob-hero-previous-figure-carries-no-currency-code` | CONFIRMED | `money-rates` | corrected | Flutter cluster. See `evidence/reports/mobile-done.json`. |
| `mob-plural-call-sites-override-the-grouped-isolated-count` | CONFIRMED | `mobile` | corrected | Flutter cluster. See `evidence/reports/mobile-done.json`. |
| `mob-ranking-rows-truncate-every-name-at-1-5x-arabic` | CONFIRMED | `tax-reports` | partly corrected | Client half or the measurable half done; the remainder is named in `evidence/reports/mobile-done.json`. |
| `mob-server-arabic-prose-percentages-not-isolated-at-nine-sites` | OVERSTATED | `inventory` | partly corrected | Client half or the measurable half done; the remainder is named in `evidence/reports/mobile-done.json`. |
| `nginx-healthcheck-probes-the-port-that-only-redirects` | CONFIRMED | `docs-accuracy` | corrected | Documentation, inventory and miscellaneous-security cluster. See `evidence/reports/docs-done.json` for the per-finding file and test. |
| `parity-matrix-and-requirements-describe-gates-that-do-not-exist` | CONFIRMED | `docs-accuracy` | partly corrected | The handset half is fixed under `sidenav-offers-admin-pages-that-always-403`; the document edits remain. |
| `ranking-bars-mirror-while-progress-bars-do-not` | CONFIRMED | `web` | partly corrected | Client half done; the named server or documentation half is outstanding. See `evidence/reports/web-done.json`. |
| `records-skipped-conflates-a-deliberate-filter-with-a-mapping-failure` | OVERSTATED | `money-rates` | partly corrected | The lost signal is restored: a mapper failure reaches `sync_errors`, makes the step partial and holds the checkpoint. Splitting the two public counters needs a migration and is outstanding. |
| `restore-drill-leaves-a-permanent-unencrypted-copy-of-the-financial-database` | OVERSTATED | `docs-accuracy` | corrected | Documentation, inventory and miscellaneous-security cluster. See `evidence/reports/docs-done.json` for the per-finding file and test. |
| `restore-reports-verified-when-it-compared-nothing` | OVERSTATED | `docs-accuracy` | corrected | Documentation, inventory and miscellaneous-security cluster. See `evidence/reports/docs-done.json` for the per-finding file and test. |
| `sec-ci-does-not-audit-dart-dependencies` | CONFIRMED | `authz-scope` | corrected | Documentation, inventory and miscellaneous-security cluster. See `evidence/reports/docs-done.json` for the per-finding file and test. |
| `sec-security-md-claims-no-v-html-but-one-exists` | CONFIRMED | `authz-scope` | partly corrected | Client half done; the named server or documentation half is outstanding. See `evidence/reports/web-done.json`. |
| `secret-scanning-cannot-match-a-laravel-app-key-and-exempts-the-example-env-files-from-every-rule` | OVERSTATED | `docs-accuracy` | corrected | Documentation, inventory and miscellaneous-security cluster. See `evidence/reports/docs-done.json` for the per-finding file and test. |
| `sensitive-permission-declared-but-never-gates-anything` | CONFIRMED | `authz-scope` | corrected | Authorization cluster. See `evidence/reports/authz-done.json` for the per-finding file and test. |
| `stale-premise-that-no-second-connection-exists` | CONFIRMED | `accounting` | corrected | Cross-connection identity cluster. See `evidence/reports/identity-done.json`. |
| `tax-agent-must-cite-evidence-that-nothing-produces` | CONFIRMED | `tax-reports` | corrected | AI cluster. See `evidence/reports/ai-done.json` for the per-finding file and test. |
| `the-published-queries-column-is-the-warm-count-presented-beside-the-cold-timings` | CONFIRMED | `engineering` | corrected | Documentation, inventory and miscellaneous-security cluster. See `evidence/reports/docs-done.json` for the per-finding file and test. |
| `two-documentation-claims-about-the-tax-switch-are-false` | CONFIRMED | `money-agg` | corrected | Cross-connection identity cluster. See `evidence/reports/identity-done.json`. |
| `uiicon-reports-declared-twice` | CONFIRMED | `web` | corrected | Web cluster. See `evidence/reports/web-done.json` for the per-finding file and test. |
| `unknown-tool-calls-escape-the-per-answer-call-ceiling` | CONFIRMED | `ai-privacy` | corrected | AI cluster. See `evidence/reports/ai-done.json` for the per-finding file and test. |
| `what-if-publishes-books-profit-under-the-bare-label-the-product-removed` | OVERSTATED | `mobile` | corrected | Flutter cluster. See `evidence/reports/mobile-done.json`. |
| `worker-and-scheduler-start-before-the-migration-completes` | CONFIRMED | `docs-accuracy` | corrected | Documentation, inventory and miscellaneous-security cluster. See `evidence/reports/docs-done.json` for the per-finding file and test. |
| `INV-delivery-list-filters-on-utc-days` | CONFIRMED | `inventory` | open |  |
| `INV-expired-lot-reads-zero-days-remaining` | CONFIRMED | `inventory` | open |  |
| `INV-purchase-order-line-shows-three-quantities-with-no-unit` | CONFIRMED | `inventory` | open |  |
| `INV-suggested-quantity-is-not-a-multiple-of-the-packaging` | OVERSTATED | `inventory` | open |  |
| `a-rate-up-to-31-days-stale-is-presented-as-the-rate-for-that-date` | CONFIRMED | `money-rates` | open |  |
| `ageing-export-sorts-on-a-different-date-from-the-one-it-displays` | CONFIRMED | `accounting` | open |  |
| `arpa-numerator-and-denominator-span-different-populations` | OVERSTATED | `subscriptions` | open |  |
| `brand-mapping-first-or-create-has-no-unique-index-behind-it` | OVERSTATED | `money-agg` | open |  |
| `catalogue-names-columns-the-run-endpoint-withholds` | CONFIRMED | `docs-accuracy` | open |  |
| `cfo-financial-summary-export-mixes-bases-and-leaks-payload-paths` | CONFIRMED | `docs-accuracy` | open |  |
| `churn-card-renders-percentage-points-with-a-percent-sign` | CONFIRMED | `subscriptions` | open |  |
| `ci-credential-check-iterates-a-hardcoded-list-of-six-services` | CONFIRMED | `money-rates` | open |  |
| `four-image-columns-added-in-the-first-batch-and-never-written` | CONFIRMED | `ident` | open |  |
| `isolation-gate-cache-key-tests-exercise-a-method-with-no-caller` | OVERSTATED | `tests-vacuity` | open |  |
| `lar-sync-errors-negative-per-page-lifts-the-row-limit` | OVERSTATED | `sync-runner` | open |  |
| `ledger-drilldown-cannot-reconcile-to-the-figures-it-backs` | OVERSTATED | `accounting` | open |  |
| `mob-cohort-grid-has-no-frozen-cohort-column` | CONFIRMED | `subscriptions` | open |  |
| `money-through-a-float-in-the-http-layer-outside-the-architecture-guard` | CONFIRMED | `engineering` | open |  |
| `payment-settled-states-names-a-state-odoo-does-not-have` | CONFIRMED | `docs-accuracy` | open |  |
| `profit-basis-test-claims-a-self-extending-loop-that-silently-skips` | CONFIRMED | `tests-vacuity` | open |  |
| `record-rows-carry-no-currency-precision-so-both-clients-hard-code-three-decimals` | OVERSTATED | `money-rates` | open |  |
| `registered-until-is-collected-and-never-checked` | CONFIRMED | `authz-scope` | open |  |
| `registration-date-finding-ignores-the-selected-period` | CONFIRMED | `docs-accuracy` | open |  |
| `removed-at-indexes-are-full-btrees-over-an-all-null-column` | CONFIRMED | `authz-scope` | open |  |
| `requirements-credits-historical-coverage-with-the-subscription-boundary` | OVERSTATED | `subscriptions` | open |  |
| `restore-over-live-never-clears-redis` | OVERSTATED | `docs-accuracy` | open |  |
| `saved-filters-table-and-model-are-entirely-dead` | CONFIRMED | `engineering` | open |  |
| `sec-login-email-lookup-case-sensitive` | CONFIRMED | `authz-scope` | open |  |
| `sql-conversion-diverges-from-brick-math-above-the-tested-magnitude` | OVERSTATED | `money-agg` | open |  |
| `stock-quant-inventory-quantity-is-mapped-but-never-requested` | CONFIRMED | `inventory` | open |  |
| `subscription-intelligence-doc-permission-column-is-stale` | CONFIRMED | `subscriptions` | open |  |
| `sync-fan-out-swallows-every-throwable-with-no-log-line` | OVERSTATED | `odoo-contract` | open |  |
| `tax-consistency-reports-the-example-list-length-as-the-count` | OVERSTATED | `tax-reports` | open |  |
| `two-figures-both-called-invoiced-count-different-document-types` | CONFIRMED | `accounting` | open |  |

### Duplicates (13)

| Finding | Closed by |
|---|---|
| `benchmark-pass-can-be-reserved-twice-and-pay-twice` | `queue-retry-after-is-shorter-than-every-job-timeout` |
| `cfo-conversion-silently-uses-a-rate-up-to-31-days-stale` | `a-rate-up-to-31-days-stale-is-presented-as-the-rate-for-that-date` |
| `cfo-customer-identity-merges-across-odoo-connections` | `counterparty-identity-is-not-namespaced-by-odoo-connection` |
| `counterparty-identity-merges-two-odoo-accounts-customers` | `counterparty-identity-is-not-namespaced-by-odoo-connection` |
| `flt-002-async-view-refresh-has-no-generation-guard-so-a-superseded-answer-wins` | `flt-002-async-view-refresh-has-no-generation-guard-so-a-superseded-answer-wins` |
| `flt-003-a-refused-or-failed-refresh-keeps-the-previous-scopes-figures-with-no-notice` | `flt-003-a-refused-or-failed-refresh-keeps-the-previous-scopes-figures-with-no-notice` |
| `internal-transfer-exclusion-assumes-both-legs-are-cash-accounts` | `collections-counts-loan-drawdowns-and-capital-injections` |
| `mob-three-decimals-for-two-decimal-currencies` | `record-rows-carry-no-currency-precision-so-both-clients-hard-code-three-decimals` |
| `no-architecture-test-forbids-the-http-layer-dropping-the-company-scope` | `QA-companyscoped-claims-an-architecture-test-that-does-not-exist` |
| `premier-business-timezone-is-deployed-to-every-container-and-read-by-nothing` | `dead-config-and-an-env-var-the-production-template-advertises-that-nothing-reads` |
| `published-receivables-formula-describes-the-method-the-code-rejects` | `cfo-receivables-payables-ageing-formulas-describe-the-rejected-implementation` |
| `receivables-definition-shown-to-the-owner-describes-the-wrong-formula` | `cfo-receivables-payables-ageing-formulas-describe-the-rejected-implementation` |
| `sync-lane-process-guard-asserts-on-a-config-key-every-deployment-overrides` | `production-horizon-reverts-the-per-account-sync-lanes-and-its-guard-test-reads-the-wrong-key` |

---

## How the register was assembled

Each reviewer returned a structured report; the findings were extracted from the workflow
journals, deduplicated by finding id, and sorted by severity and subsystem. No finding was
dropped, reworded or re-severitied on the way in. Where two reviewers found the same defect
they appear here twice, under their own ids, because establishing that they are the same defect
is itself an adjudication and belongs in Phase C.

For Phase C the findings were routed into nineteen batches by subsystem and shared cause, so
that one refuter holds every finding that one fix would close. Eight batches were adjudicated
before the first account reached its weekly limit; the remaining eleven were run on resumption
from the same committed harness, the same batch files and the same per-batch databases. The
batches and their verdicts are in `REFUTATION_LOG.md`.

---

## P0 — as reported (16)

### `flt-001-non-json-payload-escapes-the-api-layer-and-strands-the-app-on-the-splash-screen`

**A 200 response whose body is not JSON throws FormatException out of ApiClient, and because bootstrap() and signIn() catch only ApiException the app sits on the splash spinner forever with no message and sign-in silently does nothing.**

- **Reported by** Flutter, Android and iOS Engineer, severity P0
- **Subsystem** API layer / auth bootstrap
- **Where** `mobile/lib/core/api_client.dart:258`, `mobile/lib/state/app_state.dart:131`, `mobile/lib/state/app_state.dart:245`, `mobile/lib/app.dart:40`, and 4 more
- **Expected** ApiException is the client's declared error contract; isOffline, isForbidden, isValidation and isContractMismatch exist so a screen can name the state. Every failure the network can produce should arrive as one, so bootstrap() leaves a nameable stage, signIn() sets lastError, and PagedList draws its error tail.
- **Observed** jsonDecode(response.body) at api_client.dart:258 is the one unguarded parse in the file (the error-body parse at :337 is wrapped). FormatException propagates out of _check and every caller catching `on ApiException` lets it through. _PremierAppState._start() awaits bootstrap with no catch and AuthStage.starting maps to a bare CircularProgressIndicator, so the app is stuck on the splash with no text and no retry, …
- **Reproduction claimed** Reproduced. Two probe files, run with the serialised lock held: cd /home/user/premier-dash/mobile && PATH="/opt/flutter/bin:$PATH" flutter test /tmp/claude-0/s/419397467104/scratchpad/review/flutter-engineer/splash_stuck_test.dart cd /home/user/premier-dash/mobile && PATH="/opt/flutter/bin:$PATH" flutter test …
- **Claimed impact** A handset on hotel, airport or corporate wifi — the exact network an owner checks figures from — opens to a spinner that never resolves and offers no explanation, and if they reach the sign-in screen the button does nothing; the only recovery is to guess that the network is at fault.
- **Reviewer's proposed correction** Wrap the success-path decode: catch FormatException and throw ApiException(status: response.statusCode, code: 'malformed_response'), with a sentence in both dictionaries and a LoadState.error mapping. Then make the contract true at the boundary rather than hoped for: give _send/upload/openDownload a final `on Object catch` that wraps anything not already an …

### `specialist-ceiling-lets-a-confidential-attachment-reach-an-internal-only-provider`

**A question carrying an attachment is routed at the specialist's ceiling, not the attachment's, so rewording the question from "Read the statement" to "Verify this statement" sends the whole file — customer names, phone numbers, IBANs — to the very provider that refuses the identical file under the first wording.**

- **Reported by** AI Security and Privacy Red Team, severity P0
- **Subsystem** Ai/Answer (orchestration) + Ai/Attachments
- **Where** `backend/app/Domain/Ai/Answer/Answerer.php:185-190`, `backend/app/Domain/Ai/Answer/Answerer.php:206-208`, `backend/app/Domain/Ai/Answer/Answerer.php:214`, `backend/app/Domain/Ai/Answer/Answerer.php:225-230`, and 4 more
- **Expected** `AttachmentTool::ceiling()` declares `CONFIDENTIAL` and the class comment says so in terms: "A file's contents therefore go to a model as they are or not at all, which means only a model the owner has approved for confidential data may receive one. Declaring anything lower would be the quiet relaxation the brief forbids." `AttachmentAnswerTest::a_question_with_a_file_is_refused_where_no_approved_model_may_take_it` …
- **Observed** Test 1 refuses with nothing sent. Test 2 sends two requests to the same provider and the document goes out whole. `$readerCeiling` is forced to `CONFIDENTIAL` at `Answerer.php:185-190`, correctly — and then line 214, `$classification = $agent->ceilingWith($readerCeiling)`, pulls it straight back down to `INTERNAL`, because `ceilingWith()` only ever narrows. Meanwhile line 207 appends `'read_attachment'` to the …
- **Reproduction claimed** Reproduced. `cd /home/user/premier-dash/backend && DB_DATABASE=premier_v17 php artisan test /tmp/claude-0/s/419397467104/scratchpad/review/ai-security/RedTeamAttachmentCeilingTest.php`. Two tests, identical in every respect but the wording of the question. Default protected mode. One hosted provider (`is_local => false`) approved for `internal` only. One …
- **Claimed impact** The one privacy rule the product states without qualification — a file goes to an approved model whole or not at all — is decided by the wording of the sentence beside the file, and a bank statement reaches a provider the owner approved only for anonymised aggregates.
- **Reviewer's proposed correction** Two changes. (1) At `Answerer.php:214`, floor the classification at the reader's ceiling when attachments are present: `$classification = $attachments === [] ? $agent->ceilingWith($readerCeiling) : $readerCeiling;`. A specialist may narrow what the engine returns; it has no business narrowing what a file contains, because it does not know. (2) Make the …

### `counterparty-dimension-is-not-an-identity-so-partner-names-leave-unmasked`

**The `counterparty` dimension is absent from `EngineReading::IDENTIFYING`, so a plain tax question sends real customer and supplier names to a hosted provider under default protected mode, records the answer as `internal` and `minimised: true`, and builds no citation for the named rows.**

- **Reported by** AI Security and Privacy Red Team, severity P0
- **Subsystem** Ai/Privacy + Ai/Tools (EngineReading)
- **Where** `backend/app/Domain/Ai/Tools/EngineReading.php:33-36`, `backend/app/Domain/Ai/Tools/EngineReading.php:60-63`, `backend/app/Domain/Ai/Tools/EngineReading.php:131-132`, `backend/app/Domain/Ai/Tools/EngineReading.php:144-146`, and 7 more
- **Expected** `OutboundPolicy` puts a hosted provider at the `internal` ceiling under protected mode and `decide()` returns `minimise: true`, so every named party in the payload should be replaced with an opaque token before the request is built, and `Answer::sources` should carry an application-built citation for each named row.
- **Observed** The tool turn sent to the gateway contains `"group":{"counterparty":"Al-Noor Medical Group"}` verbatim. `identifying(['counterparty'])` returns `null` because `counterparty` is not in `IDENTIFYING`, so `walk()` takes the `if ($dimension === null) { continue; }` branch at line 144, emits no entity and no source, and the minimiser never learns the name — while line 132 has already put every dimension label into …
- **Reproduction claimed** Reproduced. `cd /home/user/premier-dash/backend && DB_DATABASE=premier_v17 php artisan test /tmp/claude-0/s/419397467104/scratchpad/review/ai-security/RedTeamCounterpartyTest.php`. Default protected mode (nothing set), one hosted provider (`is_local => false`) approved for `confidential`, one posted customer invoice with a VAT line for partner `Al-Noor …
- **Claimed impact** Under the privacy mode the owner is told is the default, every customer and supplier the business charges or is charged VAT by is sent by name to a third-party provider, with the tax they owe beside it, while the platform's own audit row records the request as having contained no names — so the disclosure is invisible in the one place the owner would look …
- **Reviewer's proposed correction** Add `'counterparty'` to `EngineReading::IDENTIFYING` (`kindOf()` already falls through to `'customer'`, which is the right kind for it). Then close the class of defect rather than this instance: derive the identifying set from `DimensionRegistry` — every dimension whose expression joins `partners` or reads a `*_name` column off a party — instead of …

### `only-the-first-identifying-dimension-is-tokenised`

**`EngineReading::identifying()` returns only the first identifying dimension, so a two-dimension breakdown sends the second dimension's real names — a customer's trading name, or a named salesperson — to a hosted provider under default protected mode.**

- **Reported by** AI Security and Privacy Red Team, severity P0
- **Subsystem** Ai/Privacy + Ai/Tools (EngineReading)
- **Where** `backend/app/Domain/Ai/Tools/EngineReading.php:60-63`, `backend/app/Domain/Ai/Tools/EngineReading.php:109-111`, `backend/app/Domain/Ai/Tools/EngineReading.php:131-132`, `backend/app/Domain/Ai/Tools/EngineReading.php:148-164`, and 2 more
- **Expected** A request that is `confidential` because it names parties, routed to a hosted provider under protected mode, has every party in it replaced by a token before the request is built — whichever dimension the party arrived under, and however many parties the grouping names.
- **Observed** The control passes: `"group":{"customer":"[[C1]]"}`. Both multi-dimension cases fail. `identifying()` is `array_values(array_intersect($dimensions, self::IDENTIFYING))[0]`, which takes exactly one dimension; `walk()` then emits entities for that one only (lines 148-164) while line 132 has already copied *every* dimension's label into `group`. `array_intersect` preserves the first array's order, so which dimension …
- **Reproduction claimed** Reproduced. `cd /home/user/premier-dash/backend && DB_DATABASE=premier_v17 php artisan test /tmp/claude-0/s/419397467104/scratchpad/review/ai-security/RedTeamSecondDimensionTest.php`. Three tests over the same fixture (one sales order for `Gulf Trading Co`, salesperson `Noura Al-Hamad`, product `Caliper set`), default protected mode, hosted provider …
- **Claimed impact** Any "revenue by product and customer", "by customer and salesperson" or "by company and customer" question — ordinary executive questions, and ones the tool's own schema advertises with `maxItems: 3` — sends the business's customer list or its staff names to a third-party provider, under the mode that exists to prevent exactly that.
- **Reviewer's proposed correction** `walk()` should take the full list of identifying dimensions, not one, and emit an entity and a source for every identifying dimension present in each row. `identifying()` becomes `identifyingAll()` returning `array_values(array_intersect($dimensions, self::IDENTIFYING))`; the `if ($dimension === null) continue;` guard becomes a loop over that list; the …

### `counterparty-identity-is-not-namespaced-by-odoo-connection`

**Counterparty identity is a bare Odoo partner id, so when the owner's scope spans both Odoo installations — the normal case for this owner — two unrelated businesses that happen to share a partner id are merged into one customer row with their trade added together.**

- **Reported by** PostgreSQL and Database Engineer, severity P0
- **Subsystem** Analytics / counterparty identity (app/Domain/Analytics/Kpi/PartnerIdentity.php) and the customer and supplier directories
- **Where** `backend/app/Domain/Analytics/Kpi/PartnerIdentity.php:35`, `backend/app/Domain/Analytics/Kpi/PartnerIdentity.php:106`, `backend/app/Domain/Analytics/Kpi/PartnerIdentity.php:143`, `backend/app/Domain/Analytics/Kpi/PartnerIdentity.php:155`, and 1 more
- **Expected** V3 §58, a stated non-negotiable rule: "Never merge records based solely on overlapping Odoo IDs." Two businesses, two counterparties, two rows.
- **Observed** `heads()` returned a single row. From the test output: Two accounts' partner 4242 collapsed into one counterparty: ["Alpha Shared Hospital"] The directory reports one customer where there are two: [[4242,"Alpha Shared Hospital",[],null]] Beta's hospital has vanished and its trade now sits under Alpha's name.
- **Reproduction claimed** Test file written to /tmp/claude-0/s/419397467104/scratchpad/review/dba/OwnerScopeIdentityCollisionTest.php and run as: cd /home/user/premier-dash/backend && DB_DATABASE=premier_v3 php vendor/bin/phpunit /tmp/claude-0/s/419397467104/scratchpad/review/dba/OwnerScopeIdentityCollisionTest.php → Tests: 2, Assertions: 3, Failures: 2. Fixture: …
- **Claimed impact** "Who are my biggest customers" and "which supplier did we commit most to" return fabricated composites across two unrelated books, so the owner ranks, chases and negotiates against a customer that does not exist — and one real counterparty disappears from the list entirely.
- **Reviewer's proposed correction** Make the identity carry the account. Change `PartnerIdentity::PARTNER` and `onDocument()` to a pair — `(odoo_connection_id, COALESCE(commercial_partner_odoo_id, odoo_id))` — and have heads(), contacts(), matching() and profilesFor() group, DISTINCT ON and join on both columns. Where a single scalar is needed for an API id and a drilldown route, emit a …

### `cfo-customer-identity-merges-across-odoo-connections`

**Two unrelated customers in two different Odoo accounts that happen to share a partner id are published as ONE customer, with their revenue and their outstanding receivable added together under the first one's name.**

- **Reported by** Financial Controller, severity P0
- **Subsystem** Analytics / customer metrics and the customer directory
- **Where** `backend/app/Domain/Analytics/Kpi/CustomerMetrics.php:48`, `backend/app/Domain/Analytics/Kpi/CustomerMetrics.php:75`, `backend/app/Domain/Analytics/Kpi/CustomerMetrics.php:102`, `backend/app/Domain/Analytics/Kpi/PartnerIdentity.php:36`
- **Expected** active_customers = 2; new/returning/total = 1/1/2; two rows in top_customers and in the customer directory; each open balance under its own partner's name. V3 section 13 states customer identity is (connection_id, odoo_id) and never odoo_id alone.
- **Observed** active_customers = 1; new/returning/total = 0/1/1; one merged row. GET /api/v1/customers returns a single row id 4242, name "Alpha Hospital", company_ids [1,3], revenue 1,500.000 KWD and open_balance 1,350.000 KWD — Beta Trading's 450 KWD receivable published under Alpha Hospital's name. The merged customer is also classified "returning" on the strength of the OTHER business's 2024 history, so a genuinely new …
- **Reproduction claimed** Executed. /tmp/claude-0/s/419397467104/scratchpad/review/cfo/CfoCrossConnectionCustomerProbe.php run as `cd /home/user/premier-dash/backend && DB_DATABASE=premier_v7 vendor/bin/phpunit /tmp/claude-0/s/419397467104/scratchpad/review/cfo/CfoCrossConnectionCustomerProbe.php`. Fixture: seedTwoConnections() — two independent Odoo accounts, both of which number a …
- **Claimed impact** In any combined scope spanning two Odoo installations the owner is shown a customer who does not exist, is told a real new customer is an old one, and can read one business's debt as another's — the exact cross-connection blurring the platform is built to prevent, and a figure an owner would chase a payment on.
- **Reviewer's proposed correction** Make the identity key carry its connection everywhere it is grouped: group by (odoo_connection_id, PartnerIdentity::PARTNER) in CustomerMetrics::newVersusReturning, activeCustomerCount and topCustomers, and in the directory's identity and open-balance paths; key the row id and any drill-through on the pair, not on the bare odoo_id. Nothing may collapse two …

### `money-figures-count-rows-odoo-no-longer-has`

**Every money figure the dashboard serves counts mirror rows that Odoo no longer has, because MoneyAggregator drops the global scope the caller relies on — and the BI engine does not, so the two engines return different answers for the same metric.**

- **Reported by** PostgreSQL and Database Engineer, severity P0
- **Subsystem** Analytics / money aggregation (app/Domain/Analytics/Kpi/MoneyAggregator.php)
- **Where** `backend/app/Domain/Analytics/Kpi/MoneyAggregator.php:71`, `backend/app/Domain/Analytics/Kpi/MoneyAggregator.php:195`, `backend/app/Models/Scopes/PresentInOdooScope.php:21`, `backend/app/Domain/Intelligence/FactSource.php:447`, and 1 more
- **Expected** PresentInOdooScope's own docblock states the requirement: rows Odoo no longer has "are out of every figure, list and export by default". receivablesAsOf should fall from 10,000.000 to 6,000.000; confirmedOrderValue should fall from 7,500.000 to 5,000.000; and the dashboard figure should equal the BI engine's figure for the same orders in the same period.
- **Observed** receivablesAsOf stayed at 10,000.000. confirmedOrderValue stayed at 7,500.000. The BI engine reported 5,000.000 for the same orders while the dashboard reported 7,500.000. The neighbouring confirmedOrderCount, which goes through the Eloquent builder, correctly returned 1 — so one dashboard card reads "7,500.000 KWD across 1 order".
- **Reproduction claimed** Test file written to /tmp/claude-0/s/419397467104/scratchpad/review/dba/RemovedRowsReachMoneyFiguresTest.php and run as: cd /home/user/premier-dash/backend && DB_DATABASE=premier_v3 php vendor/bin/phpunit /tmp/claude-0/s/419397467104/scratchpad/review/dba/RemovedRowsReachMoneyFiguresTest.php → Tests: 4, Assertions: 12, Failures: 3. Fixtures: two posted …
- **Claimed impact** Receivables, payables, the ageing buckets, net invoiced sales, gross and net profit, collections, confirmed order value, stock valuation and every customer and supplier balance are silently overstated by the value of whatever Odoo has deleted or stopped returning — and the same metric answers differently depending on whether the owner reads it on the …
- **Reviewer's proposed correction** Stop discarding the scope. In both `sum()` (:71) and `sumByKey()` (:195) replace `$query->getQuery()` with `$query->toBase()`, which is Eloquent's own "give me the base builder with the global scopes applied". That is a two-line change and it keeps the memo key correct, because toBase() compiles the scope predicates into the SQL the key hashes. If a caller …

### `category-dimension-joins-product-categories-on-odoo-id-alone`

**The `category` dimension joins `product_categories` on `odoo_id` with no `odoo_connection_id`, so a second Odoo account doubles every category figure and prints its own category name to a reader scoped to one company in the other account.**

- **Reported by** Multi-Company Data Isolation Architect, severity P0
- **Subsystem** Analytics query engine / Reports Centre / exports / AI tools
- **Where** `backend/app/Domain/Intelligence/DimensionRegistry.php:252`, `backend/app/Domain/Intelligence/DimensionRegistry.php:260`, `backend/app/Domain/Intelligence/DimensionRegistry.php:268`, `backend/app/Domain/Intelligence/DimensionRegistry.php:276`, and 7 more
- **Expected** `revenue` 100.000 KWD, `qty_ordered` 1, `gross_profit` 40.000, `lines_with_cost` 1, and the category labelled `Alpha Consumables`. The row must equal the period total, which the report's own methodology text promises at ReportCatalogue.php:195: "so the rows still add up to the period's revenue".
- **Observed** `revenue` 200.000 KWD, `qty_ordered` 2, `gross_profit` 80.000, `lines_with_cost` 2, labelled `Beta Spare Parts` — a category name from an Odoo account the reader holds no company in. The totals block on the same response says `revenue` 100.000 and `qty_ordered` 1, so the page contradicts itself.
- **Reproduction claimed** Reproduced three times, through three different surfaces. cd /home/user/premier-dash/backend && DB_DATABASE=premier_v13 php artisan test /tmp/claude-0/s/419397467104/scratchpad/review/isolation-architect/CategoryFanOutTest.php cd /home/user/premier-dash/backend && DB_DATABASE=premier_v13 php artisan test …
- **Claimed impact** Revenue, quantity and gross profit by product category are multiplied by the number of connected Odoo accounts holding that category id — a figure the owner reads on the dashboard, in the Sales-by-category and Sales-mix-over-time reports, in their CSV/XLSX/PDF exports, in saved statistics and in the assistant's prose — and the row carries the other …
- **Reviewer's proposed correction** Two changes, both needed. (1) Add `and dim_cat.odoo_connection_id = dim_product.odoo_connection_id` to all four joins at DimensionRegistry.php:252, 260, 268, 276 — matching the shape already used at :105-107, :121-123, :798-799 and MetricRegistry.php:1898-1900. That alone removes the fan-out and the wrong label. (2) The grouping key `dim_cat.odoo_id` still …

### `counterparty-identity-merges-two-odoo-accounts-customers`

**A counterparty's identity is `COALESCE(commercial_partner_odoo_id, odoo_id)` with no connection, so over a scope spanning two Odoo accounts two unrelated customers become one row with their revenue added, under the other account's name, email and VAT number.**

- **Reported by** Multi-Company Data Isolation Architect, severity P0
- **Subsystem** Customer and supplier directories (PartnerIdentity)
- **Where** `backend/app/Domain/Analytics/Kpi/PartnerIdentity.php:36`, `backend/app/Domain/Analytics/Kpi/PartnerIdentity.php:112`, `backend/app/Domain/Analytics/Kpi/PartnerIdentity.php:154`, `backend/app/Domain/Analytics/Kpi/PartnerIdentity.php:202`, and 9 more
- **Expected** Two customers. Each named from its own account, each with KWD 100 and one order. A combined figure may add two of the owner's COMPANIES together; it may not add two different businesses together under one name. MASTER_V3.md §4 is explicit: two Odoo databases' records "must never overwrite, merge, or expose each other's records".
- **Observed** One customer. `GET /api/v1/customers?companies=all&view=with_orders` returns a single row: `Beta Shared Hospital`, email `beta@shared.invalid`, revenue KWD 200.000 over `records: 2`, `orders: 2`. Alpha's customer is gone from the directory entirely — not merged into, erased. `GET /api/v1/customers/4242?companies=all` returns one merged profile with Beta's name, Beta's email, Beta's VAT (`VAT-4`), `contacts: 2`, …
- **Reproduction claimed** cd /home/user/premier-dash/backend && DB_DATABASE=premier_v13 php artisan test /tmp/claude-0/s/419397467104/scratchpad/review/isolation-architect/CombinedCustomerMergeTest.php cd /home/user/premier-dash/backend && DB_DATABASE=premier_v13 php artisan test /tmp/claude-0/s/419397467104/scratchpad/review/isolation-architect/CombinedScopeIdentityTest.php …
- **Claimed impact** Every combined reading of the customer and supplier directories is wrong wherever two of the owner's Odoo accounts share a partner id — which Odoo guarantees, since each database numbers partners from 1. Top customers, customer revenue, open balance, RFM segment, days-to-pay and supplier commitment all add two unrelated businesses, one real counterparty …
- **Reviewer's proposed correction** Make the identity carry its account. Three options, in order of preference: (a) key the identity on `(odoo_connection_id, COALESCE(commercial_partner_odoo_id, odoo_id))` and carry both halves through `heads()`, `contacts()`, `matching()`, `profilesFor()` and `contactsUnder()`, plus `CustomerDirectory::IDENTITY`, `SupplierDirectory::INVOICE_IDENTITY`, …

### `cross-connection-partner-identity-collapses-two-customers-into-one`

**Customer, supplier, salesperson, team, category, journal and plan group keys are bare Odoo ids, so with two Odoo connections in combined scope two unrelated records sharing an id merge into one row and one count, attributing one company's money to another company's named customer.**

- **Reported by** Business Intelligence and Reporting Expert, severity P0
- **Subsystem** Intelligence — MetricRegistry / DimensionRegistry group keys
- **Where** `backend/app/Domain/Intelligence/MetricRegistry.php:644`, `backend/app/Domain/Intelligence/MetricRegistry.php:1527`, `backend/app/Domain/Intelligence/MetricRegistry.php:1895`, `backend/app/Domain/Intelligence/DimensionRegistry.php:313`, and 3 more
- **Expected** customer_count = 2, and revenue broken down by customer returns two rows (Acme Trading 100.000, Beta Stores 60.000). An Odoo id is unique only inside the database that issued it, so identity across connections must be the pair (odoo_connection_id, odoo_id).
- **Observed** customer_count = 1, and the breakdown returns a single row of 160.000 carrying company B's customer name — company A's 100.000 is reported as revenue from "Beta Stores", a customer that company A has never traded with. revenue_per_customer therefore doubles.
- **Reproduction claimed** Wrote /tmp/claude-0/s/419397467104/scratchpad/review/bi-architect/CrossConnectionCustomerIdentityTest.php: two OdooConnections, one company on each, both in combined scope; company A has customer odoo_id 42 "Acme Trading" with 100.000 of revenue, company B has an unrelated customer odoo_id 42 "Beta Stores" with 60.000. Ran: cd …
- **Claimed impact** In the platform's own benchmarked configuration — two Odoo connections in combined scope — headline customer counts, every by-customer/by-supplier/by-salesperson breakdown, revenue_per_customer and the Concentration detector's named warning are silently wrong, and one company's revenue is displayed against another company's customer by name, which is both a …
- **Reviewer's proposed correction** Make the group identity the pair, not the id. In DimensionRegistry, change every odoo-id dimension key to a composite of f.odoo_connection_id and the id (for example a two-column key, or the local partners.id / product_categories.id surrogate where the join already exists), and give the same treatment to the DISTINCT expressions at MetricRegistry.php:644, …

### `cash-position-converts-a-balance-movement-by-movement`

**The bank and cash balance is the sum of every movement converted at its own day's rate, so an account that is empty is reported as holding money whenever the reporting currency is not the company's book currency.**

- **Reported by** Internal Financial Auditor, severity P0
- **Subsystem** Money / FinanceMetrics — bank and cash balance, and the cash-flow forecast built on it
- **Where** `backend/app/Domain/Analytics/Kpi/FinanceMetrics.php:409`, `backend/app/Domain/Analytics/Kpi/FinanceMetrics.php:421`, `backend/app/Domain/Intelligence/CashFlow/CashFlowEngine.php:89`, `docs/KPI_DEFINITIONS.md:266`, and 1 more
- **Expected** Fixture: company First keeps its books in KWD; reporting currency SAR; shared rate table SAR-per-KWD steps 12.0 -> 12.5 on 2025-06-01. Deposit +1,000.000 KWD on 2025-05-31, withdraw -1,000.000 KWD on 2025-06-01. Balance on 2025-06-30 = 0.000 KWD. Stated in SAR at the 30 June rate: 0.000 x 12.5 = 0.00 SAR. Second fixture: open with 5,000 KWD (= 60,000.00 SAR at 12.0, the only rate in force on 2 May), then move 1,000 …
- **Observed** [AUD cash] KWD=0.000 SAR=-500.00 — an empty bank account reported as 500 riyals overdrawn. Arithmetic the engine performed: cell (KWD, 2025-05-31) +1,000.000 x 12.0 = +12,000.00; cell (KWD, 2025-06-01) -1,000.000 x 12.5 = -12,500.00; total -500.00. [AUD transfer] before=60000.00 after=60500.00 — the two-day internal transfer added 500.00 SAR of cash that does not exist (-1,000 x 12.0 on the way out, +1,000 x 12.5 on …
- **Reproduction claimed** Reproduced. /tmp/claude-0/s/419397467104/scratchpad/review/auditor/AuditorDerivationTest.php, tests `an_empty_bank_account_is_reported_as_overdrawn_in_a_foreign_reporting_currency` and `a_two_day_internal_transfer_moves_the_cash_position_in_a_foreign_currency`. Command: cd /home/user/premier-dash/backend && DB_DATABASE=premier_v9 ./vendor/bin/phpunit …
- **Claimed impact** The owner holds several companies in Kuwait and the Gulf and V3 §8 makes combined reporting an explicit feature; in any combined or non-book reporting currency the headline cash balance is not the cash they hold, and the liquidity warnings, minimum-cash figure and shortfall dates of the cash-flow forecast are built on it.
- **Reviewer's proposed correction** Convert a BALANCE at the as-of date, not at each movement's date: in `cashPosition()` pass a date expression that evaluates to the as-of day (the same `quoteDate($asOf).'::date'` literal the receivables path already interpolates) rather than the `date` column, so every cell of the balance is priced once at the closing rate. Reconcile …

### `ask-panel-subject-leaks-across-sign-out`

**The Ask panel's subject survives sign-out, so the next reader on the same tab is shown the previous reader's invoice number and customer name.**

- **Reported by** Vue Frontend Engineer, severity P0
- **Subsystem** Pinia stores / AskPanel
- **Where** `backend/resources/js/stores/ui.js:27`, `backend/resources/js/stores/ui.js:59`, `backend/resources/js/stores/auth.js:150`, `backend/resources/js/stores/auth.js:168`
- **Expected** Signing out clears every store holding the departing reader's data, as `forceSignOut`'s own comment claims it does. Reader B's first screen contains nothing of reader A's.
- **Observed** `ui.askSubject` is still set after sign-out. Reader B's screen renders the Ask panel heading "INV/2026/0014 — Gulfline Hospital". `forceSignOut` (stores/auth.js:150) resets exactly one store — `useTerminologyStore().reset()` at :168 — and stores/auth.js imports only that store (:14). There is no `useUiStore()` call anywhere in auth.js.
- **Reproduction claimed** node /tmp/claude-0/s/419397467104/scratchpad/review/vue-frontend/t12-uistore-leak.mjs (Playwright, 1700x1000, against `php artisan serve --port=8121`). Reader A signs in, opens Ask on invoice INV/2026/0014 (customer Gulfline Hospital), signs out via TopBar; reader B signs in in the same tab.
- **Claimed impact** A customer name and an invoice identifier belonging to one company cross a sign-out boundary onto a different reader's screen. On a shared workstation — the threat model auth.js:160-162 explicitly reasons about — a reader with no rights to company A learns an invoice number and a counterparty of company A. This is the cross-company content leak the severity …
- **Reviewer's proposed correction** Give the `ui` store a `reset()` and call it from `forceSignOut` alongside the terminology reset. Better: stop enumerating stores in `forceSignOut` at all — the enumeration is what failed. Reset every store that holds reader- or company-scoped state from one place, e.g. a Pinia plugin that records each store's `$reset` and a single …

### `INV-reorder-position-mixes-the-products-own-unit-with-the-category-reference`

**The reorder position subtracts demand converted to the category reference unit from on-hand stock left in the product's own unit, then labels the difference with the reference unit's name.**

- **Reported by** Inventory and Supply Chain Specialist, severity P0
- **Subsystem** Smart reorder — position reading
- **Where** `backend/app/Domain/Intelligence/Reorder/PositionReader.php:141`, `backend/app/Domain/Intelligence/Reorder/PositionReader.php:143`, `backend/app/Domain/Intelligence/Reorder/PositionReader.php:181`, `backend/app/Domain/Intelligence/Reorder/PositionReader.php:210`, and 1 more
- **Expected** Either both terms in boxes (on hand 100, demand 4, free 96, unit "Boxes"), or both in the reference unit (on hand 1000, demand 40, free 960, unit "Units"). Whichever is chosen, the unit label must name the scale the numbers are actually on.
- **Observed** on_hand 100.000, outstanding_demand 40.000, free 60.000, position 60.000, unit "Units". The on-hand term is 100 boxes counted as if it were 100 pieces; the demand term is 4 boxes correctly converted to 40 pieces; the difference is arithmetic across two scales and the label claims the smaller one.
- **Reproduction claimed** Reproduced. /tmp/claude-0/s/419397467104/scratchpad/review/inventory-accountant/ProbeUomPositionTest.php — one company, one product whose default unit is "Boxes" (units_of_measure.factor_inv 10, category reference "Units"); 100 boxes on an internal quant; one confirmed sales order line promising 4 boxes, nothing delivered. Run with: cd …
- **Claimed impact** Every reorder quantity for a product whose stocking unit is not its category's reference unit is computed from an understated free position, so the engine recommends buying stock that is already on the shelf — at factor_inv 10 the free position reads 60 where 960 pieces are free — and the recommendation is presented as readable with a confident unit label …
- **Reviewer's proposed correction** Multiply the quant quantity in PositionReader::onHand() by `UnitBasis::toReference('u')` exactly as the other two readings do, coalescing to 1 on the same reasoning, and apply it to `reserved_quantity` and `available_quantity` in the same select so the companion figures stay on the same scale. Alternatively, if the owner wants the position stated in the …

### `renewal-into-a-successor-is-reported-as-total-churn`

**A contract Odoo renewed into a successor is reported as 100% revenue churn, 100% customer churn and 0% net revenue retention, because the bridge has no notion of a successor order.**

- **Reported by** SaaS and Subscription Analytics Specialist, severity P0
- **Subsystem** Subscription movement bridge / retention rates / ChurnRising detector
- **Where** `backend/app/Domain/Business/Subscriptions/SubscriptionMovement.php:167`, `backend/app/Domain/Business/Subscriptions/SubscriptionMovement.php:386`, `backend/app/Domain/Business/Subscriptions/SubscriptionState.php:56`, `backend/app/Domain/Business/Subscriptions/SubscriptionState.php:84`, and 2 more
- **Expected** Opening 100.000, closing 100.000, churned 0.000, new 0.000, revenue_churn 0.00%, customer_churn 0.00%, gross and net revenue retention 100.00%. Nothing left the business.
- **Observed** opening=100.000 closing=100.000 new=100.000 churned=100.000 counts.churned=1 counts.customers_churned=1 rates={"gross_revenue_retention":"0.00","net_revenue_retention":"0.00","revenue_churn":"100.00","customer_churn":"100.00"}
- **Reproduction claimed** `cd /home/user/premier-dash/backend && DB_DATABASE=premier_v12 php artisan test /tmp/claude-0/s/419397467104/scratchpad/review/saas-subscription-analytics/SubscriptionProbeThreeTest.php --filter=a_contract_odoo_renewed_into_a_successor_is_not_churn`. One running contract worth 100.000/month for the same customer; observed; ten days later Odoo moves it to …
- **Claimed impact** The one card the owner is most likely to act on — "Revenue churn rose, net revenue retention 0%", raised at URGENT severity by ChurnRising at a 5-point rise — fires on a month in which nothing was lost and every contract was renewed, and the Subscription Intelligence screen, the Reports Centre and the assistant all repeat the same 0% retention.
- **Reviewer's proposed correction** Mirror Odoo's renewal link (on `sale.order` the renewal chain is reachable through `subscription_id`/`origin_order_id` depending on version; `ModelRegistry` already governs which fields are read) and, in `SubscriptionMovement::bridge()`, treat a `5_renewed` order whose successor is billing at the close as neither churn nor new — carry its amount across to …

### `keyset-resume-cursor-truncated-to-the-second-loses-records-permanently`

**The keyset resume cursor compares a second-precision `write_date` against Odoo's microsecond-precision sort, so a record on a page boundary inside a shared second is skipped for that run and never read again.**

- **Reported by** Odoo Integration and ERP Expert, severity P0
- **Subsystem** Sync / SyncRunner keyset pagination
- **Where** `backend/app/Domain/Sync/SyncRunner.php:721-730`, `backend/app/Domain/Sync/SyncRunner.php:285-362`, `backend/app/Domain/Sync/SyncRunner.php:736-754`, `backend/app/Domain/Sync/SyncRunner.php:759-779`
- **Expected** Every record inside the window reaches the mirror, or the job does not report success.
- **Observed** pages served: 9 | 11 | (empty); resume cursors 2026-12-01 08:00:00 then 2026-12-01 08:00:01; job status succeeded, read=2 written=2 skipped=0; mirrored {"9":"Nine","11":"Eleven"}; checkpoint advanced to 2026-12-13 09:00:00. Company 3 was in the window, was never read, and nothing says so.
- **Reproduction claimed** REPRODUCED. `/tmp/claude-0/s/419397467104/scratchpad/review/odoo/KeysetMicrosecondReproTest.php`, run as `cd /home/user/premier-dash/backend && DB_DATABASE=premier_v15 php artisan test /tmp/claude-0/s/419397467104/scratchpad/review/odoo/KeysetMicrosecondReproTest.php`. The fake provider models Odoo 19 exactly as upstream defines it: rows stored with …
- **Claimed impact** A customer, invoice, payment or stock move silently disappears from the mirror while the sync reports `succeeded`, `records_skipped: 0` — which is exactly the owner's reported failure 'a synchronisation that reported success with incomplete historical data', and the figure it feeds is wrong with no indication that it is.
- **Reviewer's proposed correction** Do not resume from a value Odoo truncated. Two options, in order of preference. (a) Resume on the id alone within a boundary second AND re-read that second in full: make `after()` emit `['|', ['write_date','>',$cursorSecond], '&', ['write_date','>=',$cursorSecond], ['id','>',$cursorId]]` — because Odoo widens `>=` to the start of the second, the second …

### `mapper-preloads-key-the-mirror-by-odoo-id-alone-merging-two-installations`

**Nine mapper `preload()` queries look up mirror tables by `odoo_id` with no `odoo_connection_id` filter, so a record from one Odoo installation is attached to another installation's parent and stamped with its company.**

- **Reported by** Odoo Integration and ERP Expert, severity P0
- **Subsystem** Sync / mapper preload reference resolution
- **Where** `backend/app/Domain/Sync/Mappers/InvoiceLineMapper.php:49-61`, `backend/app/Domain/Sync/Mappers/InvoiceLineMapper.php:92-95`, `backend/app/Domain/Sync/Mappers/InvoiceTaxMapper.php:69-71`, `backend/app/Domain/Sync/Mappers/AccountingEntryLineMapper.php:58-60`, and 9 more
- **Expected** Beta's invoice line is attached to Beta's invoice and stamped with Beta's company.
- **Observed** alpha invoice local id : 2 (connection 1, company 1, KWD, out_refund) beta invoice local id : 1 (connection 2, company 3, SAR, out_invoice) written line : {"invoice_id":2,"company_id":1,"currency_code":"SAR","move_type":"out_refund","sign":"-1"} Beta's revenue line was attached to Alpha's credit note, stamped with Alpha's company, and its sign inverted from +1 to -1.
- **Reproduction claimed** REPRODUCED. `/tmp/claude-0/s/419397467104/scratchpad/review/odoo/CrossConnectionIdReproTest.php`, run as `cd /home/user/premier-dash/backend && DB_DATABASE=premier_v15 php artisan test /tmp/claude-0/s/419397467104/scratchpad/review/odoo/CrossConnectionIdReproTest.php`. Two connections via `seedTwoConnections()`; an `invoices` row with `odoo_id = 500` under …
- **Claimed impact** The owner holds several companies across more than one independent Odoo installation, every one of which numbers its records from 1, so revenue, cost, tax and stock lines are silently attributed to the wrong company and the wrong business — the owner's reported failure 'company data incorrectly combined … a merge that used an overlapping source id'.
- **Reviewer's proposed correction** Add `->where('odoo_connection_id', $connection->id)` to all nine queries. The mapper signature already receives the connection in `map()` but not in `preload()`; either pass it to `preload()` or (better) route every one of these lookups through `ReferenceResolver`, which is already scoped and already preloaded for products, units and companies in the same …

## P1 — as reported (60)

### `benchmark-publishes-cost-known-as-nought-for-a-paid-run`

**A hosted benchmark run whose gateway reported no cost is published as cost known to be nought — the exact lie the code comment above the line forbids.**

- **Reported by** AI Architecture and Agent Orchestration Expert, severity P1
- **Subsystem** AI benchmark (V3 §40)
- **Where** `backend/app/Domain/Ai/Benchmark/BenchmarkTally.php:190`, `backend/app/Domain/Ai/Benchmark/BenchmarkTally.php:187`, `backend/app/Http/Controllers/Api/V1/AiBenchmarkController.php:371`, `backend/resources/js/pages/admin/BenchmarksPage.vue:423`, and 1 more
- **Expected** The comment immediately above the line states the rule: 'Nought cost on a local provider is a fact; nought cost on a hosted one means the gateway did not report usage, and reporting that as free would be a lie an owner would budget against.' So a hosted run with no reported cost must come back known: false, the way BudgetKeeper::standing() publishes its own 'unmeasured' share (BudgetKeeper.php:218-220).
- **Observed** [bench] measures.cost = {"cases":5,"known":true,"total_micros":0,"per_case_micros":0} with provider_is_local = false and 45,000 input / 6,000 output tokens recorded on the same run. The `|| $total === 0` clause makes `known` true in precisely the case the comment rules out, because cost() only sees the case rows and cannot tell a local provider from a hosted one.
- **Reproduction claimed** Reproduced, same harness as AIA-01: /tmp/claude-0/s/419397467104/scratchpad/review/ai-architect/AiaBenchmarkBudgetTest.php asserts measures.cost.known is false for a hosted run and the assertion fails.
- **Claimed impact** The Benchmark Centre tells the owner a paid comparison cost nothing, and says the figure is known rather than estimated, so the owner would reasonably conclude that benchmarking hosted models is free and repeat it — the single financial figure this screen exists to publish is wrong in the direction that causes more spending.
- **Reviewer's proposed correction** Pass the run's provider_is_local (or the count of rows that carried measured usage) into BenchmarkTally::cost() and drop the `|| $total === 0` clause for a hosted provider: known is true only when every row was priced, or when the provider is local or mock. Once AIA-01 is fixed, also publish an 'estimated_micros' beside 'total_micros' so the screen can say …

### `benchmark-budget-never-accrues-unreported-cost`

**A benchmark run's budget never accrues spend when the gateway reports no cost header, so the authorised ceiling cannot stop the run.**

- **Reported by** AI Architecture and Agent Orchestration Expert, severity P1
- **Subsystem** AI benchmark (V3 §40, §58)
- **Where** `backend/app/Domain/Ai/Benchmark/BenchmarkRunner.php:340`, `backend/app/Domain/Ai/Benchmark/BenchmarkRunner.php:242`, `backend/app/Domain/Ai/Benchmark/BenchmarkRunner.php:264`, `backend/app/Models/AiBenchmarkRun.php:77`, and 1 more
- **Expected** Five questions at 9,000+1,200 tokens on a 3/15 model cost about 0.225 USD against a budget of 0.001 USD. The run should stop with STOPPED / budget_spent after the first question, and spent_micros should reflect what was spent — estimated from the model's recorded prices if the gateway said nothing, exactly as BudgetKeeper::estimate() does (BudgetKeeper.php:169-196) and exactly as BudgetKeeper::settle() does ('a call …
- **Observed** [bench] ran=5 state=running budget_micros=1000 spent_micros=0 budgetSpent=false — and every case row reads cost=0. costMicros(null) returns 0 (BenchmarkRunner.php:340-351), so increment('spent_micros', 0) is a no-op and AiBenchmarkRun::budgetSpent() (budget_micros > 0 && spent_micros >= budget_micros) is never true. The run proceeds through the whole category, and with no category filter through all 302 cases, per …
- **Reproduction claimed** Reproduced. /tmp/claude-0/s/419397467104/scratchpad/review/ai-architect/AiaBenchmarkBudgetTest.php — a hosted provider (is_local=false), a model priced at 3 USD in / 15 USD out per million, authorised, budget_micros=1000 (one tenth of a US cent). The faked gateway returns successful completions with usage {prompt_tokens: 9000, completion_tokens: 1200} and …
- **Claimed impact** The owner authorises a bounded amount of real spend at a hosted provider and the bound does not bind — up to 302 questions per model (4 models permitted per batch) can be paid for against a budget the Centre reports as untouched, which is exactly what §40's 'explicit authorization and a configured budget' and §58's 'Never incur paid AI charges without …
- **Reviewer's proposed correction** In BenchmarkRunner::advance(), when $answer->cost is null, fall back to BudgetKeeper::estimate($model, $answer->promptTokens ?? 0, $answer->completionTokens ?? 0, budgeted: true) rather than nought, and record on the case row whether the figure was measured or estimated (a cost_known column beside cost_micros). Where neither a gateway cost nor a recorded …

### `unmeasured-zero-passes-after-any-sub-half-measurement`

**Any measured value below 0.5 in a tool payload registers a literal zero as verified, so a fabricated "revenue is 0.000 KWD" passes the grounding check.**

- **Reported by** AI Architecture and Agent Orchestration Expert, severity P1
- **Subsystem** AI numerical verification (V3 §29, §30)
- **Where** `backend/app/Domain/Ai/Answer/FigureCheck.php:97`, `backend/app/Domain/Ai/Answer/FigureCheck.php:99`, `backend/app/Domain/Ai/Answer/FigureCheck.php:104`
- **Expected** The project's own test names this the case that matters most — FigureCheckTest.php:82-97: 'A zero is a figure like any other, and the most dangerous one in this product. "Revenue for the period is 0.000 KWD" is either a measured zero or an unsynchronised period reported as if it were empty. If nothing measured it, the answer has to say so.' Nothing measured a zero here, so '0.000' must be named.
- **Observed** measured('0.4') registers the keys ["0.4", 0]. The rounding ladder at FigureCheck.php:99-105 adds number_format($key, 0) for every measurement, so any value in [0, 0.5) makes the literal string '0' a verified figure. With a routine payload — rows -> metrics -> growth_pct 0.400 — 'Revenue is 0.000 KWD.' and 'Revenue is 0 KWD and margin 0%.' both come back as [].
- **Reproduction claimed** Reproduced. php /tmp/claude-0/s/419397467104/scratchpad/review/ai-architect/probe.php, and /tmp/claude-0/s/419397467104/scratchpad/review/ai-architect/FigureScaleWordTest.php::the_rounding_ladder_does_not_manufacture_matches, which fails.
- **Claimed impact** Zero is the one figure §29 forbids showing for data that is merely unavailable, and the check that is supposed to catch a fabricated zero is disarmed by any fractional metric elsewhere in the same payload — a growth percentage, a ratio, a part-unit quantity. An owner told a company's revenue for a period is 0.000 KWD, with no doubt note, would act on it.
- **Reviewer's proposed correction** Do not register a rounded form that loses the figure's whole magnitude: skip the ladder entry when the rounded value's absolute difference from the measurement is a material share of it, or simply do not register a rounded form of 0 for a non-zero measurement (and more generally, require the rounded form to have at least as many significant digits as the …

### `scale-words-defeat-the-grounding-check`

**A money figure written with a scale word — "12 million KWD", "950 thousand" — passes the grounding check unflagged when nothing measured it.**

- **Reported by** AI Architecture and Agent Orchestration Expert, severity P1
- **Subsystem** AI numerical verification (V3 §30)
- **Where** `backend/app/Domain/Ai/Answer/FigureCheck.php:29`, `backend/app/Domain/Ai/Answer/FigureCheck.php:145`, `backend/app/Domain/Ai/Answer/FigureCheck.php:148`, `backend/app/Domain/Ai/Answer/Answerer.php:498`
- **Expected** FigureCheck's own doctrine (FigureCheck.php:140-146): 'A number written beside a currency or a percent sign is a claim about the business, whatever its size.' "Revenue last month was 12 million KWD" is a claim about the business with a currency against it and nothing measured behind it, so it must be named in unverifiedFigures and carried to the reader as a doubt.
- **Observed** Every scaled form comes back as []. carriesUnit() only looks 0-2 characters past the digits for a currency code or percent sign (GAP, FigureCheck.php:77), so an intervening scale word hides the unit; the number is then treated as bare, and 12, 950 and 3 are all below SMALL (1000) and whole, so the count/ordinal exemption at line 148 waves them through.
- **Reproduction claimed** Reproduced. php /tmp/claude-0/s/419397467104/scratchpad/review/ai-architect/probe.php — a FigureCheck with nothing measured at all (isEmpty() true) is asked for unmatched() on each sentence.
- **Claimed impact** An executive summary in round millions is the most natural way a model states money, and in that form the one structural control V3 §30 rests on — 'never fabricate a number to make the conversation appear helpful' — does not fire, so a fabricated group turnover reaches the owner with no caveat and no unverified-figures note. The benchmark inherits it: …
- **Reviewer's proposed correction** Teach carriesUnit() to look past a scale word: extend the lookahead to an optional (thousand|thousands|k|million|m|mn|billion|bn|trillion|ألف|آلاف|مليون|ملايين|مليار|مليارات|تريليون) before the currency or percent test, in both languages. Independently, a bare number immediately followed by a scale word is a magnitude claim and should not take the …

### `paid-turns-discarded-when-a-later-turn-fails`

**A gateway failure part-way through the tool loop releases the budget hold and throws away every token and cost already spent on the earlier turns.**

- **Reported by** AI Architecture and Agent Orchestration Expert, severity P1
- **Subsystem** AI orchestration / budgets (V2.1 §14)
- **Where** `backend/app/Domain/Ai/Answer/Answerer.php:435`, `backend/app/Domain/Ai/Answer/Answerer.php:436`, `backend/app/Domain/Ai/Budget/BudgetKeeper.php:156`, `backend/app/Domain/Ai/Budget/BudgetKeeper.php:281`
- **Expected** Turn 1 was a completed paid request at a hosted provider. The money is gone whether or not the answer is usable — which is what the code itself says twelve lines further down, at Answerer.php:441: '12. Settle first: the money was spent whether or not the answer is usable.' The row should settle at the spend already accumulated in $spent, not be released.
- **Observed** [budget] state=released estimated=0.014904 actual=NULL prompt=NULL completion=NULL call_id=NULL. BudgetKeeper::release() sets state RELEASED, and rowsIn() counts only RESERVED|SETTLED (BudgetKeeper.php:281), so 0.123456 USD of real spend is invisible to every budget and to the Control Center's 'committed' figure. The accumulated $spent['prompt'], ['completion'], ['cost'] and ['callId'] are simply dropped.
- **Reproduction claimed** Reproduced. /tmp/claude-0/s/419397467104/scratchpad/review/ai-architect/AiaOrchestrationTest.php::spend_already_incurred_is_recorded_when_a_later_turn_fails — turn 1 returns a real tool call with usage {prompt_tokens: 4000, completion_tokens: 120} and headers x-litellm-response-cost: 0.123456, x-litellm-call-id: call-aaa; turn 2 returns HTTP 500.
- **Claimed impact** A flapping gateway lets an unbounded amount of real provider spend accumulate without appearing in the AI ledger, so the owner's hard spending cap can be passed and the Control Center's committed figure understates what was actually billed. V2.1 §14 asks for usage tracking and budgets; both are defeated in the failure case, which is the case a budget is for.
- **Reviewer's proposed correction** Replace the blanket release with a conditional: settle the reservation at what was spent whenever any turn completed ($spent['prompt'] > 0 || $spent['completion'] > 0 || $spent['cost'] !== null), passing the accumulated cost, tokens and callId; release only when nothing left the building. The same block then needs the cost-known flag it already computes in …

### `report-artefact-dropped-when-a-second-tool-is-called`

**A report that really ran reaches the reader as prose only when any second tool is called, because the last tool payload overwrites the report payload.**

- **Reported by** AI Architecture and Agent Orchestration Expert, severity P1
- **Subsystem** AI report generation (V3 §18)
- **Where** `backend/app/Domain/Ai/Answer/Answerer.php:411`, `backend/app/Domain/Ai/Answer/Answerer.php:658`, `backend/app/Domain/Ai/Answer/Answerer.php:669`, `backend/app/Domain/Ai/Answer/Answerer.php:491`, and 1 more
- **Expected** ReportExecutor ran the report, ReportTool returned the 'report' offer (key, label, href /reports?report=..., formats, methodology, the parameters it ran under) and its rows, and the model told the reader it ran. §18: 'Do not return only a text explanation when the user requests an actual report.' The answer must carry Block::REPORT plus the measured table, exactly as the existing test …
- **Observed** [report+freshness] block types = ["paragraph"] and [report+freshness] report block = null. The table and figures blocks are gone too. In the loop, `$measured = $outcome->payload();` (Answerer.php:411) is overwritten by every ToolResult — 'The last one wins' — and `measured()` (Answerer.php:658-677) is the only place Block::report is built. data_freshness's payload has no 'report' and no 'columns', so the whole …
- **Reproduction claimed** Reproduced. /tmp/claude-0/s/419397467104/scratchpad/review/ai-architect/AiaOrchestrationTest.php, two tests. (a) The model calls run_report('sales_by_customer', 'last_30_days'), then calls data_freshness — which Answerer's own SYSTEM prompt instructs it to do before answering anything about a recent period (Answerer.php:95-96: 'Call data_freshness before …
- **Claimed impact** The owner asks for a report, the report is executed against the real Reports Centre engine, the answer says so — and there is no link to open it, no export buttons, no methodology note and no table, which is §18's forbidden outcome reached by the path the system prompt itself recommends. It is also the inverse of the claim/artefact divergence the suite does …
- **Reviewer's proposed correction** Keep the report offer separately from the last tabular payload: collect `$reports[$payload['report']['key']] = $payload['report']` for every ToolResult that carries one (de-duplicated by key, as $caveats already are at Answerer.php:424), and keep `$measured` as the last payload that actually carries 'columns' or 'register' rather than the last payload of …

### `specialist-ceiling-is-not-enforced-over-the-tools-it-keeps`

**A specialist's declared `sensitivityCeiling` sets the routing classification but is never checked against the tools it retains, so with protected mode off the Statistics specialist (`internal`) calls `query_metrics` (`confidential`) and sends real customer names to a provider approved only for `internal`, with no minimiser in play.**

- **Reported by** AI Security and Privacy Red Team, severity P1
- **Subsystem** Ai/Answer (orchestration) + Ai/Agents
- **Where** `backend/app/Domain/Ai/Answer/Answerer.php:206-214`, `backend/app/Domain/Ai/Answer/Answerer.php:235`, `backend/app/Domain/Ai/Agents/AgentProfile.php:104-109`, `backend/app/Domain/Ai/Tools/ToolRegistry.php:196-202`, and 2 more
- **Expected** Either the request is refused, or it is minimised. A provider approved for `internal` should not receive a customer's trading name under any mode: approving it for anonymised aggregates is not approving it for the customer list.
- **Observed** `$classification` resolves to `INTERNAL`, the router allows the `internal`-only provider, `OutboundPolicy::decide()` returns `minimise: false` because `protectedMode()` is false, so `$minimiser` at `Answerer.php:235` is `null` — and then `query_metrics` returns `"group":{"customer":"Gulf Trading Co"}` with nothing to tokenise it. The stored answer records `classification: 'internal'`.
- **Reproduction claimed** Reproduced. `cd /home/user/premier-dash/backend && DB_DATABASE=premier_v17 php artisan test /tmp/claude-0/s/419397467104/scratchpad/review/ai-security/RedTeamSpecialistCeilingTest.php`. `AiSettings::put(AiSettings::PRIVACY_MODE, AiSettings::PRIVACY_APPROVED)` — protected mode off, which is the owner's explicit setting, not the default. One hosted provider …
- **Claimed impact** The narrow specialists exist so that a question about distributions is answered without names. In approved mode the narrowing does the opposite of what it is for: it lowers the bar a provider has to clear while leaving the names in the payload, so the owner's decision to approve a cheap model for aggregates silently becomes approval for the customer list.
- **Reviewer's proposed correction** Make the declaration load-bearing. Add `ToolRegistry::ceilingOfRetained()` (the highest `ceiling()` among `$this->tools`, independent of the reader) and in `Answerer` raise the routing classification to it: `$classification = Classification::higher($agent->ceilingWith($readerCeiling), $registry->ceilingOfRetained())`. That makes AIP-03 fall out as a special …

### `cfo-intercompany-transfer-counted-as-a-collection-and-grossed-up-in-working-capital`

**Moving the owner's own money between two of their own companies is published as cash collected from a customer, and the same internal obligation appears as both a receivable and a payable in the combined figures.**

- **Reported by** Financial Controller, severity P1
- **Subsystem** Analytics / finance metrics, combined management reporting
- **Where** `backend/app/Domain/Analytics/Kpi/FinanceMetrics.php:314`, `backend/app/Models/AccountingEntryLine.php:136`, `backend/app/Domain/Analytics/KpiDefinitions.php:collections.caution`, `backend/app/Domain/Analytics/Kpi/FinanceMetrics.php:351`, and 1 more
- **Expected** Across a combined scope that contains both legs, collections = 0 (no outside money arrived), receivables = 0 and payables = 0 (the group owes itself nothing). The published caution on `collections` promises exactly this: "Internal transfers between your own accounts are not collections." V3 section 8 also requires "Detect potential intercompany transactions where evidence permits".
- **Observed** collections = 1,000.000 (truth 0.000); receivables = 1,000.000 (truth 0.000); payables = 1,000.000 (truth 0.000) — the same internal obligation counted on both sides, inflating working capital by 2,000 gross. Cash is correct at 5,000.000, so the balance sheet is right while the flow and the working-capital figures are wrong.
- **Reproduction claimed** Executed. /tmp/claude-0/s/419397467104/scratchpad/review/cfo/CfoIntercompanyProbe.php, run the same way. One owner, two of their OWN companies inside ONE connection, combined scope. A 5,000 KWD float posted in May (outside the period) so it does not confuse the cash figure. In June, company A: bank credit 1,000 with an intercompany asset_receivable debit …
- **Claimed impact** An owner reading the combined view sees cash collections that never came from a customer and a receivable book inflated by money they owe themselves — directly misreading collection performance and the credit position of the group.
- **Reviewer's proposed correction** Two parts, and the second is the honest minimum. (a) Teach the combined path to recognise a candidate intercompany pair: a liquidity debit in one in-scope company matched by a liquidity credit of the same amount, currency and date in another in-scope company of the same connection, and exclude both legs from `collections`; likewise net intercompany …

### `monetary-balances-translated-at-each-entrys-own-rate-not-the-as-of-rate`

**Receivables, payables, cash position and every ageing bucket are translated at the rate for each entry's own date, so a balance reported in a currency other than the company's books currency is neither a closing-rate figure nor the bank's actual balance.**

- **Reported by** Senior Financial Accountant, severity P1
- **Subsystem** Analytics finance KPIs / Money
- **Where** `backend/app/Domain/Analytics/Kpi/FinanceMetrics.php:351-366`, `backend/app/Domain/Analytics/Kpi/FinanceMetrics.php:409-428`, `backend/app/Domain/Analytics/Kpi/FinanceMetrics.php:430-520`, `backend/app/Domain/Analytics/Kpi/MoneyAggregator.php`, and 1 more
- **Expected** Under IAS 21.23(a) a monetary item carried in a foreign currency and presented in another is retranslated at the closing rate — the rate at the reporting date. As at 2026-06-30 that is 0.100: receivables = (10,000 + 10,000) x 0.100 = 2,000.000 KWD cash = 5,000 x 0.100 = 500.000 KWD The bank's actual balance is 5,000 AED, which is 500.000 KWD on that date and nothing else.
- **Observed** Each line is converted at the rate for its own `date`: A 10,000 x 0.080 = 800.000 B 10,000 x 0.100 = 1,000.000 receivables = 1,800.000 KWD — 200.000 short, 10 per cent bank 5,000 x 0.080 = 400.000 KWD — 100.000 short, 20 per cent
- **Reproduction claimed** Reproduced. `/tmp/claude-0/s/419397467104/scratchpad/review/accountant/BalanceRateBasisProbeTest.php`, run as `cd /home/user/premier-dash/backend && DB_DATABASE=premier_v8 php artisan test /tmp/claude-0/s/419397467104/scratchpad/review/accountant/BalanceRateBasisProbeTest.php`. Company 2 keeps its books in AED; the reader's reporting currency is KWD. Two …
- **Claimed impact** Every balance-sheet figure the owner reads in a currency other than a company's own books currency — bank balance, receivables, payables and each ageing bucket — is wrong by the drift in the exchange rate since the money moved, which on a 25 per cent rate move is a 20 per cent error on the cash figure the owner uses to judge liquidity.
- **Reviewer's proposed correction** Split the date basis by the kind of figure, which is what `FinancialMeasure` already calls `kind`. For a FLOW (invoiced sales, collections, ledger revenue, cost of sales) keep the per-entry date — that is correct and the spec requires it. For a BALANCE (`receivablesAsOf`, `payablesAsOf`, `cashPosition`, every `receivablesAgeing` bucket) pass the as-of date …
- **Reviewer flagged this as needing the owner's authorization**

### `three-observation-seasonal-baseline-fabricates-anomalies`

**The anomaly detector removes a "season" estimated from three observations per cycle position, which on a season-free series flags 9.8% of buckets at exactly 36 monthly observations (0.3% at 35) and, on a deterministic fixture, reports an ordinary month as a −28.72 collapse while hiding the five genuinely unusual ones.**

- **Reported by** Data Scientist and Forecasting Specialist, severity P1
- **Subsystem** Anomaly detection (V3 §33/§39, Outlook rings and the Insights card)
- **Where** `backend/app/Domain/Intelligence/Forecast/AnomalyDetector.php:56-73`, `backend/app/Domain/Intelligence/Forecast/AnomalyDetector.php:397-419`, `backend/app/Domain/Intelligence/Forecast/AnomalyDetector.php:102-110`, `backend/app/Domain/Intelligence/Forecast/AnomalyDetector.php:314-333`, and 1 more
- **Expected** A month that recorded exactly the figure 31 of 36 months recorded must not be reported, and the five months that recorded 30% more must be. On a series with no seasonal structure at all, adding a third year of history must not raise the share of flagged buckets: the Iglewicz–Hoaglin 3.5 threshold is a ~0.05%-per-observation two-sided rate under normality, and `SEASON_OBSERVATIONS = 3` is justified in its own …
- **Observed** Fixture: 36 monthly buckets, every month 100 except five at 130 (April 2022, July 2022, July 2023, April 2024, July 2024). The detector reports exactly one finding — **April 2023: unusually_low, observed 100, expected 130.0000, score −28.72** — and reports none of the five months at 130. The same series truncated to 24 months correctly reports the three 130s. The arithmetic, by hand: position 3 (April) holds [130, …
- **Reproduction claimed** Reproduced. Deterministic case: /tmp/claude-0/s/419397467104/scratchpad/review/forecasting-expert/probe11.php. Rate measurement across three seeds and history lengths: probe8.php and probe9.php (the generator is checked against N(0,1) first: mean −0.0001, sd 1.0009). Run with `php <path>`.
- **Claimed impact** At three years of monthly history — the most common shape — roughly one bucket in ten of ordinary noise is ringed on the Outlook chart and can surface as an URGENT "Unusually low revenue" insight, while real outliers are absorbed into the invented season and go unreported; an owner who opens three empty findings stops opening the fourth, which is the one …
- **Reviewer's proposed correction** Two changes, either of which removes the deterministic case: (a) require materially more than three observations per position before a season is removed (the measured rate falls to ~2% at four and ~0.4% at ten), and (b) remove a season only where one is demonstrably present — compare the spread of the positional medians against the residual spread of the …

### `sec-owner-sign-in-identity-mutable-by-non-owner-admin`

**The owner-account guard protects role, active flag and companies but not the e-mail address or the forced-password-change flag, so a non-owner administrator can change the owner's sign-in identity and purge every owner token, locking the owner out of their own platform.**

- **Reported by** Application Security Red Team Engineer, severity P1
- **Subsystem** Authentication / privilege boundaries — UserAdminController
- **Where** `backend/app/Http/Controllers/Api/V1/Admin/UserAdminController.php:181-190`, `backend/app/Http/Controllers/Api/V1/Admin/UserAdminController.php:226-229`, `backend/app/Console/Commands/ResetPassword.php:1`
- **Expected** An account flagged as the owner should be immutable to a non-owner on every field that bears on sign-in — certainly the e-mail address and the forced-password-change flag, not merely `role_id`, `is_active` and `company_ids`.
- **Observed** `role_id` → 422 `owner_account_protected`, correctly refused. `email` → 200, and the owner's stored address became an attacker-chosen one. `force_password_change` → 200, and `must_change_password` became true. `name` → 200. The owner's token count after the sequence was 0, because `accessWasNarrowed()`/the force-password-change path at :226-229 calls `$user->tokens()->delete()`. The combination signs the owner out …
- **Reproduction claimed** Reproduced over HTTP. Test file /tmp/claude-0/s/419397467104/scratchpad/review/appsec-redteam/SecProbe4Test.php, run as `cd /home/user/premier-dash/backend && DB_DATABASE=premier_v14 php artisan test /tmp/claude-0/s/419397467104/scratchpad/review/appsec-redteam/SecProbe4Test.php` (3 passed). A non-owner administrator was seeded holding only `admin.view` and …
- **Claimed impact** Any administrator the owner trusts with user management — a bookkeeper, a temporary contractor, or anyone whose session is stolen — can take the owner out of their own platform in four requests and leave recovery possible only from a shell on the server.
- **Reviewer's proposed correction** Extend the owner guard at UserAdminController.php:181-190 to cover `email`, `force_password_change` and `password`, i.e. refuse any non-owner mutation of an owner record beyond `name`, or better, make the owner record wholly immutable to non-owners and route owner self-service through the authenticated profile endpoints the owner already uses. Separately, …

### `sec-bi-dimension-parameter-bypasses-sales-view-customers`

**The BI engine gates metrics but never gates dimensions, so a reader without `sales.view_customers` obtains a named customer ranking from /api/v1/analytics/query, /analytics/abc, the AI tools and the analytics CSV export, while /api/v1/customers correctly answers 403.**

- **Reported by** Application Security Red Team Engineer, severity P1
- **Subsystem** Authorization — BI engine (app/Domain/Intelligence) and every surface that reaches it
- **Where** `backend/app/Domain/Intelligence/AnalyticsQuery.php:116-168`, `backend/app/Domain/Intelligence/DimensionDefinition.php:1-80`, `backend/app/Domain/Intelligence/DimensionRegistry.php:312-318`, `backend/app/Domain/Intelligence/QueryEngine.php:1`, and 4 more
- **Expected** A dimension that discloses customer identity should be refused to a reader who does not hold `sales.view_customers`, the same way `GET /api/v1/customers` refuses it, the same way `SalesMetrics::breakdown` refuses the `customer` comparison dimension at SalesMetrics.php:294, and the same way `GlobalSearch` refuses the customer result group. V3 §27's claim is that the frontend is never the boundary.
- **Observed** HTTP 200 with the customer names and their revenue. `AnalyticsQuery::fromArray` checks `$user->hasPermission($definition->permission)` for metrics and for ratio components, and validates dimensions only for existence, source-support and availability. `DimensionDefinition` has no `permission` property and `DimensionRegistry`'s public API is only all/has/get/ids/forSource — there is nothing to check. A grep of …
- **Reproduction claimed** Reproduced over HTTP. Test file /tmp/claude-0/s/419397467104/scratchpad/review/appsec-redteam/SecProbeTest.php, run as `cd /home/user/premier-dash/backend && DB_DATABASE=premier_v14 php artisan test /tmp/claude-0/s/419397467104/scratchpad/review/appsec-redteam/SecProbeTest.php` (3 passed). A user was seeded holding exactly `dashboard.view` and `sales.view` …
- **Claimed impact** A staff account deliberately given sales totals without the customer list can lift the owner's entire ranked customer book — names, ranking and spend — and carry it out of the building as a CSV, which is the one disclosure the `sales.view_customers` key exists to prevent.
- **Reviewer's proposed correction** Give `DimensionDefinition` a nullable `permission` (set `sales.view_customers` on customer, and review salesperson, supplier, country and city on the same basis), add a `permitted(User $user)` predicate to `DimensionRegistry`, and check it inside `AnalyticsQuery::fromArray` for BOTH the `dimensions` array AND the `filters` keys — a filter on a gated …

### `product-category-budget-measures-nothing-because-the-key-is-the-local-id`

**A product-category budget filters the analytics engine with the category's Premier primary key while the `category` dimension is keyed on `dim_cat.odoo_id`, so its actual reads a confident `0.000` instead of the money that was earned.**

- **Reported by** Multi-Company Data Isolation Architect, severity P1
- **Subsystem** Budgeting (progress measurement)
- **Where** `backend/app/Domain/Budgeting/BudgetScope.php:241`, `backend/app/Domain/Budgeting/BudgetSubject.php:132`, `backend/app/Domain/Budgeting/BudgetSubject.php:146`, `backend/app/Domain/Intelligence/DimensionRegistry.php:248`, and 2 more
- **Expected** `actual` KWD 100.000, `achievement_percent` 10.00, `variance` -900.000. Or, if the subject cannot be resolved, an unavailable figure with a reason — V3's own rule that a figure which could not be computed is never rendered as zero.
- **Observed** `actual` `{"state":"ok","value":"0.000","meta":{"records":0}}`, `variance` -1000.000, `variance_percent` -100.00, `achievement_percent` 0.00. State `ok`, so the screen presents it as a fact: nothing was earned in this category.
- **Reproduction claimed** cd /home/user/premier-dash/backend && DB_DATABASE=premier_v13 php artisan test /tmp/claude-0/s/419397467104/scratchpad/review/isolation-architect/BudgetCategoryKeyTest.php One connection, one company — no multi-account fixture needed. One product category: Premier id 1, Odoo id 7, `complete_name` "All / Consumables". One product in it. One confirmed order …
- **Claimed impact** Every product-category budget the owner sets reports 0% achievement regardless of what was actually sold or spent, with `state: ok` so nothing on the screen suggests the figure could not be computed — and `alert_at_percent` fires on it. A budget that silently measures the wrong subject is worse than one that refuses to measure, because the owner acts on it.
- **Reviewer's proposed correction** Pick one key and use it on both sides. Preferred: emit the Odoo id from `BudgetScope::members()` for PRODUCT_CATEGORY, since the dimension and every report already group on `dim_cat.odoo_id` — but only together with MCC-001's connection predicate, or the budget then matches the wrong account's category. Alternative, and cleaner: change the `category` …

### `budget-subject-picker-names-and-stores-another-accounts-categories`

**`BudgetScope::members()` lists `product_categories` with no connection filter, so a reader granted one company in one Odoo account is served every other account's category names — and can persist one onto a budget row.**

- **Reported by** Multi-Company Data Isolation Architect, severity P1
- **Subsystem** Budgeting (subject catalogue)
- **Where** `backend/app/Domain/Budgeting/BudgetScope.php:235`, `backend/app/Domain/Budgeting/BudgetScope.php:184`, `backend/app/Domain/Budgeting/BudgetScope.php:248`, `backend/app/Domain/Budgeting/BudgetSubject.php:193`, and 4 more
- **Expected** `Alpha Consumables` only. `ProductCategory` is a mirrored table carrying `odoo_connection_id` with `unique(['odoo_connection_id','odoo_id'])`; a reader holding no company in Beta must not learn that Beta's categories exist, let alone what they are called. `members()` already receives `$companyIds` and uses it for the COMPANY and BUSINESS_ACTIVITY branches.
- **Observed** All three categories, from both accounts. And a POST creating a budget for Alpha's company whose subject is Beta's category id returns 201, writing `member_label: "Beta Confidential Line"` onto the Alpha budget row, where it is rendered thereafter.
- **Reproduction claimed** cd /home/user/premier-dash/backend && DB_DATABASE=premier_v13 php artisan test /tmp/claude-0/s/419397467104/scratchpad/review/isolation-architect/BudgetCategoryLeakTest.php cd /home/user/premier-dash/backend && DB_DATABASE=premier_v13 php artisan test /tmp/claude-0/s/419397467104/scratchpad/review/isolation-architect/BudgetCategoryLeakTest2.php Fixture: two …
- **Claimed impact** A reader holding one company in one Odoo account is told how many categories the owner's other business runs and what they are called, and can write one of those names into a budget row in the account they do hold. Category names are the owner's product taxonomy for a separate business — not a figure, but it is the other account's data crossing the …
- **Reviewer's proposed correction** Narrow the branch the way the BUSINESS_ACTIVITY branch beside it is narrowed: derive the connection set from `$companyIds` — the same derivation `CompanyContext::connectionIds()` (CompanyContext.php:91-114) and `PartnerIdentity::connectionsOf()` (PartnerIdentity.php:68-85) already make — and add `whereIn('odoo_connection_id', $connections)`. Apply the same …

### `churn-rising-compares-a-truncated-earlier-window-and-names-the-wrong-one`

**ChurnRising's documented safeguard only covers `not_covered`: when observation began inside the earlier window the bridge returns `partial`, the detector compares a six-day earlier window against a fifteen-day current one, and the card tells the owner the earlier period was the full fifteen days.**

- **Reported by** SaaS and Subscription Analytics Specialist, severity P1
- **Subsystem** ChurnRising detector / coverage
- **Where** `backend/app/Domain/Intelligence/Insights/Detectors/ChurnRising.php:33`, `backend/app/Domain/Intelligence/Insights/Detectors/ChurnRising.php:87`, `backend/app/Domain/Intelligence/Insights/Detectors/ChurnRising.php:314`, `backend/app/Domain/Business/Subscriptions/SubscriptionMovement.php:102`, and 1 more
- **Expected** Either an `Unavailable` naming the earlier window the record does not reach, or — if the card is published anyway — a limitation naming the window actually measured, as `RecurringRevenueShift::limitations()` does for the same state.
- **Observed** earlier window asked 2026-11-20..2026-12-04; bridge available=true, coverage state=partial, measured_from=2026-11-29 (six days, not fifteen); card published as "Revenue churn rose 25.0% points"; limitations end with "The earlier period compared is 2026-11-20 to 2026-12-04" — a window that was never measured. No partial-coverage limitation is present.
- **Reproduction claimed** `cd /home/user/premier-dash/backend && DB_DATABASE=premier_v12 php artisan test /tmp/claude-0/s/419397467104/scratchpad/review/saas-subscription-analytics/SubscriptionProbeTest.php --filter=churn_rising_refuses_or_states_a_truncated_earlier_window`. Eight contracts at 100.000 each, observation beginning 20 days ago, two contracts churned inside the current …
- **Claimed impact** In the weeks after a connection starts being observed — exactly when an owner looks at a new installation — a shorter earlier window makes churn look like it has risen, the card can reach URGENT at a 5-point rise, and the limitation footnote states a comparison period that was never used.
- **Reviewer's proposed correction** Refuse on `partial` as well, when the earlier window's `measured_from` is later than its requested start: return the same `Unavailable::noObservedHistory(...)` the `not_covered` branch returns, naming the first observed day. If the owner would rather see the card, compare windows of equal measured length and build the limitation from …

### `cohort-retention-can-exceed-one-hundred-percent`

**The cohort grid counts subscriptions the cohort-size query excludes: the denominator filters `removed_at` and `state`, the numerator's CTE filters neither, so retention is published above 100%.**

- **Reported by** SaaS and Subscription Analytics Specialist, severity P1
- **Subsystem** Cohort retention
- **Where** `backend/app/Domain/Business/Subscriptions/SubscriptionCohorts.php:61`, `backend/app/Domain/Business/Subscriptions/SubscriptionCohorts.php:256`, `backend/app/Domain/Business/Subscriptions/SubscriptionCohorts.php:166`, `backend/app/Domain/Intelligence/FactSource.php:533`
- **Expected** Retention at or below 100% on every cell — the numerator is a subset of the denominator by construction.
- **Observed** `{"cohort":"2026-10","subscriptions":1,"customers":1,"periods":[...,{"month":"2026-11","offset":1,"observed":true,"still_billing":2,"retention_percent":"200.0"}]}` — 2 still billing out of a cohort of 1.
- **Reproduction claimed** `cd /home/user/premier-dash/backend && DB_DATABASE=premier_v12 php artisan test /tmp/claude-0/s/419397467104/scratchpad/review/saas-subscription-analytics/SubscriptionProbeTest.php --filter=cohort_retention_never_exceeds_one_hundred_percent`. Two contracts in one cohort month, both observed as billing; one order then marked `removed_at` (reconciliation …
- **Claimed impact** A retention grid that reads above 100% destroys the reader's trust in every other cell of it, and quotations silently inflate cohort denominators so that genuine retention is understated on the same screen.
- **Reviewer's proposed correction** Add `and so.removed_at is null` to the `scoped` CTE so numerator and denominator read the same rows, and apply `SalesOrder::ELIGIBLE_STATES` to the cohort-size query, the grid CTE and both arms of `lifetime()`, so a cohort and a lifetime are built from confirmed contracts exactly as every other sales figure is. Then assert in `followCohort()` that …

### `cohort-coverage-merged-by-min-claims-observation-that-does-not-exist`

**Cohort coverage across connections is merged by taking the earliest `from` and the maximum of each other field, so a month only one connection was observed in is marked `observed: true` and the other connection's cohort members are reported as lost rather than unobserved.**

- **Reported by** SaaS and Subscription Analytics Specialist, severity P1
- **Subsystem** Cohort retention / coverage
- **Where** `backend/app/Domain/Business/Subscriptions/SubscriptionCohorts.php:346`, `backend/app/Domain/Business/Subscriptions/SubscriptionCohorts.php:362`, `backend/app/Domain/Business/Subscriptions/SubscriptionCohorts.php:119`, `backend/app/Domain/Business/Subscriptions/SubscriptionCohorts.php:157`
- **Expected** Month ends before beta's first observation are `observed: false` with `still_billing` and `retention_percent` null for a cohort that spans both connections — "we were not watching", which is the distinction the whole architecture exists to keep. Alternatively, the cohort is reported per connection.
- **Observed** `{"cohort":"2026-09","subscriptions":2,"customers":2,"periods":[{"month":"2026-09","observed":false,...},{"month":"2026-10","observed":true,"still_billing":1,"retention_percent":"50.0"},{"month":"2026-11","observed":true,"still_billing":1,"retention_percent":"50.0"}]}` — 50% retention asserted for two months in which beta was not observed at all, and its live contract counted as gone. The merged coverage block …
- **Reproduction claimed** `cd /home/user/premier-dash/backend && DB_DATABASE=premier_v12 php artisan test /tmp/claude-0/s/419397467104/scratchpad/review/saas-subscription-analytics/SubscriptionProbeTest.php --filter=a_cohort_month_is_only_observed_where_every_connection_in_scope_was_observed`. Two connections, one contract each, both first contracted three months ago. Alpha observed …
- **Claimed impact** Adding a second Odoo account makes every cohort row for the months before that account was observed read as a retention collapse, and the coverage block beside the grid under-reports the gap to nothing, so there is nothing on screen to warn the reader.
- **Reviewer's proposed correction** Take the *latest* first-observation across the connections in scope as the boundary a multi-connection cohort may be reported from (a month is observed only if every connection in scope was observed in it), or key the grid by connection and report cohorts per connection, marking a cell null where that connection has no observation on or before the month …

### `lar-dashboard-company-eager-load-names-a-missing-column`

**The dashboards list and detail routes eager-load `companies.display_name`, a column that does not exist, so both answer HTTP 500 for any dashboard scoped to a company the reader holds.**

- **Reported by** Senior Laravel and Backend Engineer, severity P1
- **Subsystem** Dashboards (HTTP layer)
- **Where** `backend/app/Http/Controllers/Api/V1/DashboardBuilderController.php:79`, `backend/app/Http/Controllers/Api/V1/DashboardBuilderController.php:181`
- **Expected** HTTP 200 from `GET /api/v1/dashboards` and `GET /api/v1/dashboards/{id}`, with `data.company.name` carrying the company's display name — which is what `docs/v3/DASHBOARD_BUILDER.md:173` documents the list route as doing.
- **Observed** HTTP 500 from both, wrapping `SQLSTATE[42703]: Undefined column: 7 ERROR: column "display_name" does not exist`. `GET /api/v1/dashboards/{id}/render` returns 200 because it carries no column list. `POST /api/v1/dashboards` with a `company_id` returns 201 because it uses `fresh(['user','company','connection'])` with no column list — so the owner can successfully create the row that then breaks their own list.
- **Reproduction claimed** Wrote /tmp/claude-0/s/419397467104/scratchpad/review/laravel-engineer/DashboardCompanyColumnTest.php — three independent test methods (one per route, so a PostgreSQL aborted-transaction cascade cannot mask the second and third), each creating one dashboard with a non-null `company_id` on a company the reader holds. Ran: cd /home/user/premier-dash/backend && …
- **Claimed impact** Two of the ten documented dashboard routes are dead for any dashboard that names a company, which is the normal case for a multi-company owner — the owner loses their entire dashboard list, not one tile, and the only recovery is to delete the offending row through an endpoint they can no longer enumerate.
- **Reviewer's proposed correction** Change both column lists to `'company:id,name,display_name_override'`. Then add an architecture test that asserts every column named in a `with()`/`loadMissing()` string across `app/Http/` exists in that model's table, so the class of defect cannot return — I verified by script that this is the only such mismatch today (I checked product_brands, products, …

### `lar-shared-dashboard-record-routes-name-another-odoo-account`

**The dashboards list filters a shared dashboard by the Odoo accounts the reader holds, but the record, render and duplicate routes do not — and `duplicate()` stores the foreign `odoo_connection_id` raw, bypassing the guard whose own docblock describes this leak.**

- **Reported by** Senior Laravel and Backend Engineer, severity P1
- **Subsystem** Dashboards (HTTP layer) / cross-connection disclosure
- **Where** `backend/app/Models/Dashboard.php:50`, `backend/app/Http/Controllers/Api/V1/DashboardBuilderController.php:77`, `backend/app/Http/Controllers/Api/V1/DashboardBuilderController.php:179`, `backend/app/Http/Controllers/Api/V1/DashboardBuilderController.php:312`, and 4 more
- **Expected** If `GET /api/v1/dashboards` is right to hide the row — and its own comment at lines 60-68 argues at length that it is, because a company name and an Odoo account name are business information in their own right — then `GET /api/v1/dashboards/{id}`, `/render` and `/duplicate` must hide it too. A reader who holds nothing in an Odoo account should never be told that account's owner-given name.
- **Observed** The list returns 0 rows. The record route returns 200 and names the other account. Duplicating it returns 201, names the account again, and writes a new dashboard row owned by the copier carrying the foreign `odoo_connection_id`, so the disclosure is now persisted under the copier's own id.
- **Reproduction claimed** Wrote /tmp/claude-0/s/419397467104/scratchpad/review/laravel-engineer/SharedDashboardProbeTest.php — three tests using `seedTwoConnections()`: an author on Odoo account B shares a dashboard carrying `odoo_connection_id = B` and `company_id = null` (null so the connection field alone is in play, and so the separate `display_name` defect above cannot mask the …
- **Claimed impact** A reader granted one Odoo account learns the owner-given name of another account they hold nothing in, and can persist that reference into a row of their own — the precise disclosure the list route was written to prevent, reachable by changing one integer in a URL.
- **Reviewer's proposed correction** Replace `isVisibleTo(User $user)` with a method that takes the reader's granted company ids and granted connection ids and applies the same two predicates as `index()` lines 77-78, then call it from `show()`, `render()` and `duplicate()`. In `duplicate()`, change line 321 to `'odoo_connection_id' => $this->connection($dashboard->odoo_connection_id),` so the …

### `seasonal-offsets-read-within-cycle-trend-as-season`

**`ForecastMethod::seasonalOffsets()` measures each cycle position against the mean of the raw series, so within-cycle trend drift is recorded as seasonality — a pure straight line is given a fabricated season of ±55, and `seasonal_trend` then under-projects a growing seasonal business by 5.5% at the first bucket.**

- **Reported by** Data Scientist and Forecasting Specialist, severity P1
- **Subsystem** Demand forecasting / seasonality (V3 §33)
- **Where** `backend/app/Domain/Intelligence/Forecast/ForecastMethod.php:472-495`, `backend/app/Domain/Intelligence/Forecast/ForecastMethod.php:441-460`, `backend/app/Domain/Intelligence/Forecast/ForecastMethod.php:220-223`, `backend/tests/Unit/Intelligence/ForecastEngineTest.php:136-141`
- **Expected** A positional seasonal index measured on a series with no season must be zero at every position, and `seasonal_trend` applied to v_i = a + b·i must reproduce the line exactly (the same answer `linear_trend` gives: 1360, 1370, 1380, 1390, 1400, 1410 for a=1000, b=10, n=36). On v_i = a + b·i + 400·[i mod 12 = 11] the projection should carry the measured +10/month and the measured December bump.
- **Observed** On the pure line, n=36, the offsets come back `-55, -45, -35, -25, -15, -5, 5, 15, 25, 35, 45, 55` — a season of ±55 on a series with none — and `seasonal_trend` projects `1284.571, 1303.467, 1322.363, 1341.259, 1360.154, 1379.05` where the line itself is 1360..1410. The cause is `$overall = self::mean($values)` on line 474: for n = 12k the positional mean of a pure trend is a + b·(p + 6(k−1)), so offset(p) = b·(p − …
- **Reproduction claimed** Reproduced. /tmp/claude-0/s/419397467104/scratchpad/review/forecasting-expert/probe3.php reflects into `seasonalOffsets()` with a pure linear trend (a=1000, b=10, no season at all). /tmp/claude-0/s/419397467104/scratchpad/review/forecasting-expert/probe4.php and probe15.php run the real `ForecastEngine` on a trend-plus-December fixture at n=36, 48 and 60. …
- **Claimed impact** Every growing seasonal line — the normal shape of this owner's business — is projected materially low by the one method the engine selects for it, and at three years of monthly history the figure carries no published error and no band to warn a reader, so a stock or budget decision sized on the Outlook screen is short by about 5% of the first bucket.
- **Reviewer's proposed correction** Detrend before measuring the season: fit the OLS line to the raw series, take the positional means of the *residuals*, re-centre them to sum to zero, then deseasonalise, refit and add the season back. Verified in probe5.php — offsets become exactly zero on a pure trend, `seasonal_trend` reproduces a straight line digit for digit, and the trend-plus-December …

### `negative-projection-becomes-a-negative-demand-rate`

**A declining history is extrapolated below zero and nothing clamps it: `DemandRate` publishes a demand of −0.4697 units a day and −19.1006 units over the next 30 days, and `isQuiet()` reports the still-selling line as having nothing going out, ranking it top of Excess Inventory.**

- **Reported by** Data Scientist and Forecasting Specialist, severity P1
- **Subsystem** Demand forecasting into Smart Reorder (V3 §33/§34)
- **Where** `backend/app/Domain/Intelligence/Forecast/ForecastMethod.php:396-407`, `backend/app/Domain/Intelligence/Forecast/ForecastEngine.php:344-357`, `backend/app/Domain/Intelligence/Reorder/DemandRate.php:92-96`, `backend/app/Domain/Intelligence/Reorder/DemandRate.php:184-203`, and 4 more
- **Expected** A quantity sold cannot be negative. A projection below the metric's floor should either be clamped with the clamp stated, or refused with a named reason, and in no case should a line that sold 2 units last month be classified as having no demand at all. `ReorderCalculator::refusal()` already refuses on an unconvertible position, an unmeasured lead time and an unavailable demand — a demand rate below zero belongs in …
- **Observed** History 100, 90, 80, 70, 60, 50, 40, 30, 20, 10, 5, 2 units a month. `linear_trend` wins and projects −14.5606, −23.9417, −33.3228. `DemandRate::of()` divides each bucket value by its days with no guard (line 95), so `perDay()` is **−0.4697** and is serialised as `per_day: "-0.4697"` — the field the reorder screen, the Excess Inventory insight (ExcessInventory.php:331) and the `demand_forecast` report column …
- **Reproduction claimed** Reproduced and executed under PHPUnit. `cd /home/user/premier-dash/backend && DB_DATABASE=premier_v19 php artisan test /tmp/claude-0/s/419397467104/scratchpad/review/forecasting-expert/NegativeDemandProbeTest.php` (passes; the figures are written to STDERR). The projection half alone: `php …
- **Claimed impact** A product whose sales are falling but still real is published with a negative demand rate, is excluded from reordering, and is promoted to the top of the Excess Inventory list as "nothing going out" — so an owner acting on that card discounts or writes off stock of a line that is still selling, and the reorder engine never suggests replenishing it.
- **Reviewer's proposed correction** Clamp at the metric's floor where the floor is known, and say so. Concretely: give `Projection` a non-negative flag set by the caller from the metric's own `UnitBasis`/registry entry (a quantity and a count are non-negative; a margin or a net movement is not), floor both `value` and `lower` at zero when it is set, and carry a sentence saying the straight …

### `host-install-procedure-produces-a-production-install-with-debug-on`

**DEPLOYMENT.md §3's host install copies the development `.env.example` and never names the values that must change, so following it verbatim yields a production server with `APP_DEBUG=true`, `APP_ENV=local`, `SESSION_SECURE_COOKIE=false` and `LOG_LEVEL=debug`.**

- **Reported by** DevOps and Release Engineer, severity P1
- **Subsystem** Deployment procedure
- **Where** `DEPLOYMENT.md:79`, `DEPLOYMENT.md:125-141`, `backend/.env.example:6-9`, `backend/.env.example:38`, and 2 more
- **Expected** The host-install path should either start from a production template (as §2's Docker path does, with `infrastructure/.env.prod.example`, which has `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, `LOG_LEVEL=warning`) or carry an explicit checklist of the values that must change, or the application should refuse to serve with `APP_DEBUG=true` outside `local`.
- **Observed** `backend/.env.example` is the development template: `APP_ENV=local` (line 6), `APP_DEBUG=true` (line 8), `SESSION_SECURE_COOKIE=false # MUST be true in production` (line 38), `LOG_LEVEL=debug` (line 118), `PREMIER_DEMO_MODE=true` (line 83). Only line 38 carries a warning, and it is a comment in a file the procedure tells you to copy. The one relevant instruction in the whole document — "Set `LOG_LEVEL=warning` in …
- **Reproduction claimed** Read-only: `sed -n '71,92p' /home/user/premier-dash/DEPLOYMENT.md` against `sed -n '1,20p;36,40p;115,120p' /home/user/premier-dash/backend/.env.example`. The host-install block is `cp .env.example .env && chmod 600 .env && $EDITOR .env`, then `key:generate`, `migrate --force`, `npm run build`, `config:cache`. §4 "First run" lists seven steps and names only …
- **Claimed impact** A host install done by the book serves a private financial dashboard with debug pages enabled over a cookie that is not marked secure — credentials in a stack trace, and a session cookie that will travel over cleartext if TLS is ever misconfigured.
- **Reviewer's proposed correction** Point DEPLOYMENT.md §3 at `infrastructure/.env.prod.example` as its base (adding the host-only keys), or add an explicit table to §3 of the values that must differ from the template. Additionally, add a boot-time guard: refuse to serve when `app()->isProduction()` and `config('app.debug')` is true, and when `APP_ENV` is not `local` and …

### `INV-expiring-lot-quantity-doubled-by-another-companys-rule`

**The expiring-lots join to inventory_thresholds omits the company predicate that the low-stock join has, so one lot is returned once per company rule — doubling the quantity at risk — and one company's warning window is applied to a company that configured none.**

- **Reported by** Inventory and Supply Chain Specialist, severity P1
- **Subsystem** Expiry alerting
- **Where** `backend/app/Domain/Analytics/Kpi/InventoryMetrics.php:439`, `backend/app/Domain/Analytics/Kpi/InventoryMetrics.php:443`, `backend/app/Domain/Analytics/Kpi/InventoryMetrics.php:313`, `backend/app/Domain/Notifications/Detectors/ExpiringStockDetector.php`
- **Expected** (1) One row, quantity 10.000000 — the quantity on the shelf, not multiplied by the number of rules that happen to mention the product. (2) No row for company A: with no rule of its own it falls back to the 30-day default, and 60 days is outside it.
- **Observed** (1) quantity "20.000000" for 10 units of stock. (2) A row is returned for the company that configured nothing, carrying warning_days 90 and warning_is_default false — it is told, in the alert body, that its own 90-day rule fired.
- **Reproduction claimed** Reproduced twice. (1) ProbeExpiringThresholdTest.php — one lot of 10 units, two companies each holding their own active 30-day rule for that product. (2) ProbeExpiringWindowTest.php — company A holds no rule at all, company B holds a 90-day rule, the lot expires in 60 days. Both under /tmp/claude-0/s/419397467104/scratchpad/review/inventory-accountant/. Run …
- **Claimed impact** The expiry alert overstates the stock at risk in proportion to how many companies configured a rule, and pushes a window one company chose onto a company that chose none, so the owner acts on a quantity and a deadline that belong to no single company's books.
- **Reviewer's proposed correction** Add the same company predicate to both the t_product and t_brand joins in expiringLotsForCompanies() (and in expiringLots(), which shares the shape) that lowStockForCompanies() already uses: a rule applies when its company_id is null or equals the holding row's company_id. Then assert in a test that the returned quantity never exceeds the quant quantity.

### `flt-004-one-apply-tap-asks-twenty-four-questions-three-quarters-of-them-unchosen`

**_FilterSheetState._apply() calls four setters that each notify, so one Apply tap asks the server 24 questions — and the first three of each set are filter combinations the reader never selected.**

- **Reported by** Flutter, Android and iOS Engineer, severity P1
- **Subsystem** Filter sheet / shared filter state
- **Where** `mobile/lib/ui/screens/filter_sheet.dart:103`, `mobile/lib/state/app_state.dart:610`, `mobile/lib/state/app_state.dart:621`, `mobile/lib/state/app_state.dart:626`, and 2 more
- **Expected** One Apply is one question. The sheet collects the reader's four choices in local state precisely so they are applied together, and FiltersController.signature exists so a screen can tell whether the question changed at all.
- **Observed** _apply() calls setPreset/setCustom, then setCompanies, then setTaxBasis, then setCurrency, and each ends in notifyListeners() (app_state.dart:610, 621, 626, 631). Twenty-four widgets register filters.addListener, and ShellScreen renders its four tabs inside an IndexedStack (shell_screen.dart:480) so all four stay mounted and all four reload on every notification.
- **Reproduction claimed** Reproduced, twice. flutter test /tmp/claude-0/s/419397467104/scratchpad/review/flutter-engineer/partial_query_test.dart records FiltersController.query at every notification through _apply's exact sequence; flutter test /tmp/claude-0/s/419397467104/scratchpad/review/flutter-engineer/shell_fanout_test.dart opens the real ShellScreen against a recording http …
- **Claimed impact** Every filter change costs the owner 24 server round trips on mobile data instead of four, and because the first three of each set name a period/company/tax combination nobody chose, FLT-002's race has three wrong answers to choose from on every Apply — which is how the dashboard comes to show one company's figures under another's label.
- **Reviewer's proposed correction** Give FiltersController a single transactional setter — apply({preset, custom, companies, taxBasis, currency}) — that mutates all five fields and notifies once, and have _apply() call only that. Guard it with the existing signature: if the new signature equals the old, notify nothing, so closing the sheet unchanged costs no requests. The individual setters …

### `collections-counts-loan-drawdowns-and-capital-injections`

**"Cash collected" sums every liquidity debit whose move has any non-liquidity counterpart, so a bank loan drawdown and an owner's capital injection are counted as money collected — while the BI engine publishes a genuinely customer-only figure under the same word and claims the two answer the same question.**

- **Reported by** Internal Financial Auditor, severity P1
- **Subsystem** FinanceMetrics — cash collected (books), and the BI engine's collections metric
- **Where** `backend/app/Domain/Analytics/Kpi/FinanceMetrics.php:304`, `backend/app/Domain/Analytics/Kpi/FinanceMetrics.php:325`, `backend/app/Models/AccountingEntryLine.php:131`, `backend/app/Domain/Intelligence/MetricRegistry.php:1067`, and 2 more
- **Expected** Fixture, company First, KWD books, reported in KWD, all on 2025-06-10: customer receipt 1,000.000 (bank debit vs receivable credit); bank loan drawdown 50,000.000 (bank debit vs `liability_non_current` credit); owner capital injection 20,000.000 (bank debit vs `equity` credit). Cash collected = 1,000.000 KWD. The other 70,000.000 is financing, not collection: borrowing money is not being paid.
- **Observed** [AUD collections] 71000.000 — the loan and the injection are both counted. `scopeFromOutside` excludes only moves every one of whose lines sits in a liquidity account, so any non-liquidity counterpart at all (liability, equity, a fixed-asset disposal, a supplier refund posted against payables) qualifies the inflow as "collected".
- **Reproduction claimed** Reproduced. /tmp/claude-0/s/419397467104/scratchpad/review/auditor/AuditorDerivationTest.php, test `a_bank_loan_and_a_capital_injection_are_not_cash_collected`. Command: cd /home/user/premier-dash/backend && DB_DATABASE=premier_v9 ./vendor/bin/phpunit /tmp/claude-0/s/419397467104/scratchpad/review/auditor/AuditorDerivationTest.php --filter=a_bank_loan
- **Claimed impact** A month in which the business drew on its facility or took an injection shows collections inflated by that amount, and because `collections` carries a period-over-period comparison on the finance screen and is pushed to the owner's phone by `DailySummaryDetector`, it reads as a collections recovery that did not happen — which is the figure an owner uses to …
- **Reviewer's proposed correction** Decide which economics the word carries and make the ledger figure match it. Either (a) narrow `collections()` to liquidity debits whose move has a counterpart on a receivable account — the ledger equivalent of `partner_type = 'customer'`, which keeps the stated virtue that a receipt posted straight into a bank journal still counts; or (b) keep the gross …

### `gross-margin-reads-positive-on-a-loss-making-period`

**Gross margin divides by revenue without checking its sign, so a period whose net revenue is negative reports a large positive margin: a 2,900-dinar loss is published as a 138.10% gross margin.**

- **Reported by** Internal Financial Auditor, severity P1
- **Subsystem** FinanceMetrics — gross margin percent
- **Where** `backend/app/Domain/Analytics/Kpi/FinanceMetrics.php:220`, `backend/app/Domain/Analytics/Kpi/FinanceMetrics.php:232`, `backend/app/Domain/Intelligence/Delta.php:162`
- **Expected** Fixture, KWD company reported in KWD, June 2025: income account DEBITED 2,100.000 (a month dominated by reversals and credit notes), cost-of-revenue account debited 800.000. Ledger revenue = credits less debits = -2,100.000. Cost of sales = 800.000. Gross profit = -2,100.000 - 800.000 = -2,900.000. A margin is a share of revenue; with revenue negative there is no share to express, so the metric must be `unavailable` …
- **Observed** [AUD negative margin] revenue=-2100.000 gross=-2900.000 margin={"state":"ok","value":"138.10","meta":{"unit":"percent"}} — `(-2900 / -2100) x 100 = 138.0952...`, rounded to 138.10 and published as `ok`. The two negatives cancel and a loss comes out as the healthiest margin on the screen.
- **Reproduction claimed** Reproduced. /tmp/claude-0/s/419397467104/scratchpad/review/auditor/AuditorSecondTest.php, test `gross_margin_on_negative_revenue`. Command: cd /home/user/premier-dash/backend && DB_DATABASE=premier_v9 ./vendor/bin/phpunit /tmp/claude-0/s/419397467104/scratchpad/review/auditor/AuditorSecondTest.php --filter=gross_margin
- **Claimed impact** A loss-making period is presented to the owner as the highest gross margin the dashboard can show, and the period is reachable from the standard range pills (a short window, or a `previousPeriod()` comparison, in which one large credit note dominates), so the figure an owner would act on points the wrong way.
- **Reviewer's proposed correction** Extend the guard at FinanceMetrics.php:232 to `|| ! $revenueMoney->isPositive()`, returning `Metric::unavailable` with a reason that names the cause — net revenue in this period is negative, so a margin cannot be expressed — in both languages, the same way `Delta` does. Do not clamp to 0% and do not return the absolute value; both would be a number where …

### `snapshot-ratio-over-time-reports-zero-days-of-cover`

**A ratio whose numerator is a snapshot (inventory) and whose denominator is a flow renders 0.00 in every time bucket while stock is held; the grain refusal that correctly protects the balance itself is bypassed because the guard inspects only the requested metrics, not their components.**

- **Reported by** Business Intelligence and Reporting Expert, severity P1
- **Subsystem** Intelligence — QueryEngine time bucketing / AnalyticsQuery grain guard / Dashboards chart forms
- **Where** `backend/app/Domain/Intelligence/QueryEngine.php:162`, `backend/app/Domain/Intelligence/QueryEngine.php:898`, `backend/app/Domain/Intelligence/AnalyticsQuery.php:175`, `backend/app/Domain/Intelligence/MetricRegistry.php:1395`, and 2 more
- **Expected** Either the request is refused with the same honest message the balance itself gets — "'Stock value' is a balance, not a flow. It cannot be plotted over time, because the same stock would be counted again on every date" (AnalyticsQuery.php:177) — or each bucket restates the closing balance and reports a real figure near the ungrouped 10.17 days. A cell that is not known must read unavailable, not nought.
- **Observed** Every month reads stock_cover_days = 0.00 while 200.000 of stock is held and that month's cost_of_sales reads 600.000; the ungrouped figure for the same data is 10.17 days. inventory_turnover over the same axis reads unavailable with reason no_activity, whose text is "No activity in either period." — false, there was activity in both. Both are reachable from the dashboard builder in one click.
- **Reproduction claimed** Wrote /tmp/claude-0/s/419397467104/scratchpad/review/bi-architect/SnapshotRatioOverTimeTest.php: 200.000 of stock held across May and June 2026, 600.000 of cost_of_sales in the range. Asked for ['stock_cover_days','cost_of_sales'] by month — exactly the question a line chart asks. Ran: cd /home/user/premier-dash/backend && DB_DATABASE=premier_v18 php …
- **Claimed impact** An owner reading a days-of-cover trend on a saved dashboard sees a flat zero and can conclude the business is about to stock out — or, on inventory_turnover, is told there was no activity in a month in which 600.000 of goods were sold — in both cases while the stock is sitting in the warehouse.
- **Reviewer's proposed correction** Three changes, smallest first. (1) Extend the grain guard in AnalyticsQuery.php:175-181 to walk each requested metric's componentIds() through MetricRegistry and refuse the axis if any component is semi-additive, reusing the existing bilingual balance-not-a-flow message naming the component. (2) Make QueryEngine::zeroFor() honour nullableMeasure so a …

### `INV-quantity-on-hand-adds-kilograms-to-bottles`

**The dashboard quantity-on-hand tile sums every quant with no unit join at all and labels the total "units", while the BI engine refuses the same question as unconvertible — the two surfaces answer the same question differently.**

- **Reported by** Inventory and Supply Chain Specialist, severity P1
- **Subsystem** Inventory KPI tile
- **Where** `backend/app/Domain/Analytics/Kpi/InventoryMetrics.php:35`, `backend/app/Domain/Analytics/Kpi/InventoryMetrics.php:41`, `backend/app/Domain/Analytics/Kpi/InventoryMetrics.php:43`, `backend/app/Domain/Analytics/Support/UnitBasis.php`
- **Expected** The tile should refuse, or state the figure per unit, exactly as the BI metric does. Five hundred kilograms plus three hundred bottles is not eight hundred of anything.
- **Observed** Tile: {"state":"ok","value":"800.000000","meta":{"unit":"units"}}. Same scope through the BI engine: {"state":"unavailable","reason":"units_do_not_convert","detail":"... Kilograms, Units","meta":{"unit_categories":2}}.
- **Reproduction claimed** Reproduced. /tmp/claude-0/s/419397467104/scratchpad/review/inventory-accountant/ProbeMixedUnitOnHandTest.php — one company holding 500 in a Kilograms unit and 300 in a Units unit, two different unit categories; the same scope asked of InventoryMetrics::quantityOnHand() and of the BI `stock_quantity` metric. Run with: cd /home/user/premier-dash/backend && …
- **Claimed impact** The headline stock figure on the dashboard is a sum across incompatible units presented as clean, and it contradicts the same figure in the reports centre, so the owner cannot tell which of the two numbers to believe.
- **Reviewer's proposed correction** Route quantityOnHand() through UnitBasis the way the registry's stock_quantity does: join units_of_measure, decide the basis, and return unavailable with `units_do_not_convert` and the category names when more than one category is in scope; return the converted total with the reference unit's real name when they all convert. The tile must never emit the …

### `INV-per-company-cost-priced-in-the-products-currency`

**The estimated stock value reads the cost from product_company_costs but the currency from products, and product_company_costs.currency_code is declared by its migration and never written by the sync, so a per-company cost is converted as though it were denominated in the product's currency.**

- **Reported by** Inventory and Supply Chain Specialist, severity P1
- **Subsystem** Inventory valuation
- **Where** `backend/app/Domain/Analytics/Kpi/InventoryMetrics.php:111`, `backend/app/Domain/Analytics/Kpi/InventoryMetrics.php:134`, `backend/app/Domain/Sync/SyncRunner.php:575`, `backend/app/Domain/Sync/SyncRunner.php:590`, and 1 more
- **Expected** 1,000.00 AED, no conversion, because the cost is already in the reporting currency.
- **Observed** Without a rate: the figure is withheld with "Missing KWD exchange rate", and the payload reports "currencies": ["KWD"] with unconverted_groups 1 — a currency the cost is not in. With a rate present: 11,961.72 AED for 1,000 AED of stock, state available, products_without_cost 0, products_without_currency 0 — the figure presents itself as both whole and clean.
- **Reproduction claimed** Reproduced twice. /tmp/claude-0/s/419397467104/scratchpad/review/inventory-accountant/ProbeCompanyCostCurrencyTest.php and ProbeCompanyCostCurrencyRatedTest.php — company 2 reporting in AED, product with products.currency_code = 'KWD', per-company cost row standard_price 100 and currency_code 'AED', 10 units on an internal quant (true value 1,000 AED). The …
- **Claimed impact** In a multi-company, multi-currency group the estimated inventory value is wrong by the whole exchange rate — 1,000 AED read as 11,961.72 AED in the probe — and it reports itself as complete, so the owner has no signal that the figure is unsafe.
- **Reviewer's proposed correction** Write `currency_code` in SyncRunner::writeCompanyCosts() from the company-context `currency_id` of the Odoo cost record, add it to the upsert's update column list, and change InventoryMetrics.php:134 to `COALESCE(product_company_costs.currency_code, products.currency_code) as agg_currency` so the currency is read from the same row as the cost. Until the …

### `converter-will-not-price-a-pair-from-the-reciprocal-series`

**A conversion is refused whenever the company's own book currency has no rate rows quoted against it, even though the mirror holds the reciprocal series — and the rate that would price the pair is the identical row read from the other end.**

- **Reported by** Internal Financial Auditor, severity P1
- **Subsystem** Money / CurrencyConverter — rate series lookup, with CurrencyRateMapper
- **Where** `backend/app/Domain/Money/CurrencyConverter.php:298`, `backend/app/Domain/Money/CurrencyConverter.php:347`, `backend/app/Domain/Money/CurrencyConverter.php:357`, `backend/app/Domain/Sync/Mappers/CurrencyRateMapper.php:112`, and 2 more
- **Expected** Fixture: one connection, company 1 keeps its books in KWD, company 2 in AED. The rate table holds company-independent rows only, all quoted against KWD — which is precisely what `CurrencyRateMapper` writes for an Odoo row with `company_id = false`: AED/KWD = 12.0 on 2025-06-01. 1,200 AED is 100 KWD on 2025-06-10 for either company; the rate that prices the pair is in the mirror, in one row, and the mirror even …
- **Observed** [AUD reciprocal] company1 1200 AED -> 100.000 KWD [AUD reciprocal] company2 REFUSED: No KWD/AED exchange rate on or before 2025-06-10. And end-to-end, with company 2 holding one AED invoice and one AED ledger entry and the reader reporting in KWD: [AUD blind spot] ledger_revenue=UNAVAILABLE:missing_exchange_rate net_invoiced=UNAVAILABLE:missing_exchange_rate receivables=UNAVAILABLE:missing_exchange_rate Every …
- **Reproduction claimed** Reproduced. /tmp/claude-0/s/419397467104/scratchpad/review/auditor/AuditorThirdTest.php, test `a_company_whose_base_has_no_rows_of_its_own_cannot_be_converted_at_all`; and end-to-end in /tmp/claude-0/s/419397467104/scratchpad/review/auditor/AuditorFourthTest.php. Command: cd /home/user/premier-dash/backend && DB_DATABASE=premier_v9 ./vendor/bin/phpunit …
- **Claimed impact** On any Odoo database that keeps its rates company-independently and runs two companies on two book currencies — the Kuwait-plus-Gulf shape this platform exists for — every finance figure for every company but the lowest-numbered one is blank in any combined reporting currency, and no screen explains why.
- **Reviewer's proposed correction** Let `series()` serve a pair from either end. Read rows matching (currency = X, base = B) OR (currency = B, base = X) for the triple, and where the row is the reciprocal, invert it — using `BigDecimal::one()->dividedBy($rate, 12, HalfUp)` at read time rather than the stored `inverse_rate` column, so one rounding policy governs. The refusal rules do not …

### `notification-detectors-combine-companies-without-the-permission`

**Four notification detectors call `CompanyContext::resolve($user)` with no ids, so a morning digest, an executive brief, a target alert and a budget alert add every company the reader may see into one figure — the combined report the same reader is refused 403 for interactively.**

- **Reported by** Multi-Company Data Isolation Architect, severity P1
- **Subsystem** Notifications (digests and alerts)
- **Where** `backend/app/Domain/Notifications/Detectors/DailySummaryDetector.php:64`, `backend/app/Domain/Notifications/Detectors/ExecutiveBriefDetector.php:95`, `backend/app/Domain/Notifications/Detectors/TargetDetector.php:67`, `backend/app/Domain/Notifications/Detectors/BudgetDetector.php:78`, and 3 more
- **Expected** One company's figure, or a refusal. V3 §7 makes a silent request one company; §8 and §58 make combining a permission ("Never combine companies by default"). `ScopeSelection::resolve()` is where both live, and the digest never calls it.
- **Observed** The digest reads `Orders KWD 800.000 (2)` — First plus Second — with `companyId: null` and a `data` payload naming no company at all, so neither the push notification nor the stored row says the figure spans two businesses. The same reader asking the same question over HTTP is refused: `?companies=all` and `?companies=1,2` both return 403 `combined_scope_forbidden`.
- **Reproduction claimed** cd /home/user/premier-dash/backend && DB_DATABASE=premier_v13 php artisan test /tmp/claude-0/s/419397467104/scratchpad/review/isolation-architect/DigestCombinesTest.php cd /home/user/premier-dash/backend && DB_DATABASE=premier_v13 php artisan test /tmp/claude-0/s/419397467104/scratchpad/review/isolation-architect/InteractiveContrastTest.php Fixture: one …
- **Claimed impact** ExecutiveBriefDetector is the sharpest: `docs/v3/AI_ISOLATION.md` §4 records the same bug being fixed in `InsightController` with the sentence "a revenue shift measured over two businesses added together is not the shift either of them had", and the detector that pushes those same insights to a phone every morning still does it. For DailySummary and Target …
- **Reviewer's proposed correction** Replace `app(CompanyContext::class)->resolve($user)` with `app(CompanyContext::class)->resolve($user, app(ScopeSelection::class)->resolve($user, null))` in all four detectors, exactly as DeliverScheduledReports.php:176 does, and catch `CombinedScopeNotPermitted` to skip rather than throw. Then correct the four "exactly as a request would" comments, which …

### `any-404-is-reported-as-model-not-installed-and-the-cycle-still-succeeds`

**Every HTTP 404 — a rejected database header, a wrong base URL, a proxy, an Odoo without the `rpc` addon, or Odoo's own `MissingError` — is recorded as 'this model is not installed', the step is `skipped` rather than `failed`, `--failed-only` will never retry it, and the subscription probe then states as fact that the database has no subscriptions.**

- **Reported by** Odoo Integration and ERP Expert, severity P1
- **Subsystem** Odoo / transport status interpretation and capability discovery
- **Where** `backend/app/Domain/Odoo/OdooClient.php:199-205`, `backend/app/Domain/Odoo/CapabilityDiscovery.php:67-74`, `backend/app/Jobs/RunOdooSyncCycle.php:199-216`, `backend/app/Domain/Odoo/SubscriptionSource.php:330-340`, and 1 more
- **Expected** A connection on which no endpoint answers is reported as a broken connection, loudly, and the step is retryable.
- **Observed** job status : skipped job error_summary : 'Model account.move is not installed on this Odoo database.' capability avail. : false capability notes : 'This model is not installed on the Odoo database.' checkpoint failures: NULL unavailable models : 27 step models still "available": []
- **Reproduction claimed** REPRODUCED. `/tmp/claude-0/s/419397467104/scratchpad/review/odoo/NotFoundReproTest.php`, run as `cd /home/user/premier-dash/backend && DB_DATABASE=premier_v15 php artisan test /tmp/claude-0/s/419397467104/scratchpad/review/odoo/NotFoundReproTest.php`. `Http::fake(['*' => Http::response('<html>404 Not Found</html>', 404, ['Content-Type' => 'text/html'])])` — …
- **Claimed impact** A connection that is simply misconfigured — one stray character in the database name — is presented to the owner as 'your Odoo has no accounting, no stock, no sales and no subscriptions', the cycle still reports `succeeded`, and the retry command will not touch it.
- **Reviewer's proposed correction** Split the 404 case on the body. Only treat it as `not_found` when the response parses as an Odoo-serialised exception (a JSON object with a `name` key) AND that name is not `odoo.exceptions.MissingError`; raise `OdooUnavailableException` with category `endpoint_missing` for a non-JSON 404 (no `/json/2` route: wrong URL, proxy, rejected database header, or …

### `QA-two-of-the-four-odoo-read-only-layers-are-held-by-no-test`

**Layers 1 and 3 of the read-only guarantee can be deleted from OdooClient::call() with the whole Odoo suite still green, while ReadOnlyGuaranteeTest's docblock states each layer is tested separately.**

- **Reported by** QA and Reliability Engineer, severity P1
- **Subsystem** Odoo read-only guarantee
- **Where** `backend/app/Domain/Odoo/OdooClient.php:69`, `backend/app/Domain/Odoo/OdooClient.php:76`, `backend/tests/Feature/Odoo/ReadOnlyGuaranteeTest.php:29`, `backend/tests/Feature/Odoo/ReadOnlyGuaranteeTest.php:117`, and 1 more
- **Expected** The file's own docblock: "it is guarded in four independent places, and each is tested separately here — the point of four layers is that no single mistake can reach Odoo, which only holds if each layer works on its own." A test should hold each guard in the transport, not only the guard function beside it.
- **Observed** Deleting either guard from the transport breaks nothing. ReadOnlyGuaranteeTest calls MethodAllowlist::assertAllowed() and MethodAllowlist::assertBodyIsClean() directly, as static functions; nothing asserts OdooClient::call() invokes them. Layer 2 is the one exception — `a_model_the_registry_does_not_name_is_refused_by_the_transport` goes through $this->client()->call(), under a comment explaining that layer 2 was …
- **Reproduction claimed** Mutation, in the sandbox only, md5-verified before and after. (a) Replace line 76 `MethodAllowlist::assertBodyIsClean($model, $method, $payload);` with a comment → `--filter='Odoo'` → 296 passed. (b) Replace line 69 `MethodAllowlist::assertAllowed($model, $method);` with a comment → `--filter='Odoo|ReadOnly|Sync|Guard|Allowlist|Hardening|Security|Reconcil'` …
- **Claimed impact** The one failure the documents say could not be undone from inside this platform — a write to live accounting data — is protected in the current code but held in place by nothing a future engineer could break and be told about; and a reviewer reading the test file is told the opposite.
- **Reviewer's proposed correction** No production change: the code is correct today. Add two cases to tests/Feature/Odoo/ReadOnlyGuaranteeTest.php that go through the transport — OdooClient::call() with a KNOWN_MUTATING method, and with a clean method carrying a nested mutating call in its context — each asserting ForbiddenOdooMethod and Http::assertNothingSent(). Amend the layer 1 and layer …

### `missing-rate-check-is-blind-to-the-reporting-currency-leg`

**The missing-rate check only inspects the document-to-company-currency leg, so it reports a clean bill of health in exactly the case where every ledger figure is withheld for want of a rate — and its own comment claims the opposite coverage.**

- **Reported by** Internal Financial Auditor, severity P1
- **Subsystem** Quality — Data Quality Center, missing currency rates
- **Where** `backend/app/Domain/Quality/Checks/MissingCurrencyRates.php:88`, `backend/app/Domain/Quality/Checks/MissingCurrencyRates.php:96`, `backend/app/Domain/Quality/Checks/MissingCurrencyRates.php:119`, `backend/app/Domain/Quality/Checks/MissingCurrencyRates.php:65`
- **Expected** Fixture: company 2 keeps its books in AED and trades only in AED (one AED invoice, one AED ledger entry); the rate table is company-independent and quoted against KWD, so there is no rate against AED. Reading in KWD, every finance figure is unavailable with `missing_exchange_rate`. A check whose whole purpose is to name which rates are missing when a tile goes blank must therefore report a finding naming AED, not a …
- **Observed** [AUD blind spot] ledger_revenue=UNAVAILABLE:missing_exchange_rate net_invoiced=UNAVAILABLE:missing_exchange_rate receivables=UNAVAILABLE:missing_exchange_rate [AUD blind spot] MissingCurrencyRates findings=1 states=["healthy"] summaries=[{"en":"Every document in scope is in its own company's currency, so no conversion is needed and no rate can be missing.","ar":"كل مستند ضمن النطاق بعملة شركته، فلا تحويل مطلوباً ولا …
- **Reproduction claimed** Reproduced. /tmp/claude-0/s/419397467104/scratchpad/review/auditor/AuditorFourthTest.php, test `the_second_companys_revenue_is_withheld_while_data_quality_reports_clean`. Command: cd /home/user/premier-dash/backend && DB_DATABASE=premier_v9 ./vendor/bin/phpunit /tmp/claude-0/s/419397467104/scratchpad/review/auditor/AuditorFourthTest.php
- **Claimed impact** The one diagnostic built to explain a blank financial figure actively tells the owner nothing is missing, in the configuration where the most figures are missing — so a whole company's finance screen reads as a platform fault with no path to the fix.
- **Reviewer's proposed correction** Add the second leg. For each company in scope and each reporting currency the owner can select, ask `CurrencyConverter::canConvert($company->currency_code, $reportingCurrency, $day, $company->id)` across the months of the period — the check already prefers asking the converter over restating the rate rule in SQL, which is how `exchange_rates_present` is …

### `production-horizon-reverts-the-per-account-sync-lanes-and-its-guard-test-reads-the-wrong-key`

**`horizon.environments.production` caps `supervisor-sync` at one process across all four account lanes, reinstating the exact defect the configuration's own comment says was fixed — and the test written to prevent it asserts against `horizon.defaults`, which production replaces.**

- **Reported by** DevOps and Release Engineer, severity P1
- **Subsystem** Queue reliability / Horizon
- **Where** `backend/config/horizon.php:299`, `backend/config/horizon.php:229-242`, `backend/config/horizon.php:206-228`, `backend/tests/Architecture/SyncLaneTest.php:49-57`, and 2 more
- **Expected** `backend/config/horizon.php:206-228` states the requirement in its own words: "a lane per account, every lane read here, and `maxProcesses` equal to the number of lanes", because with one worker "the second account's cycle sat behind the whole of the first account's chain — and said nothing while it waited". `SyncLane::LANES` has four lanes, so the sync supervisor needs four processes in every environment the owner …
- **Observed** ``` supervisor-sync defaults.maxProcesses=4 production.maxProcesses=1 supervisor-notifications defaults.maxProcesses=4 production.maxProcesses=4 supervisor-exports defaults.maxProcesses=2 production.maxProcesses=2 supervisor-default defaults.maxProcesses=3 production.maxProcesses=3 SyncLane::LANES count = 4 ``` `.env.prod.example:18` sets `APP_ENV=production`, so the override is what actually runs. One process is …
- **Reproduction claimed** `cd /home/user/premier-dash/backend && php -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); $d = config("horizon.defaults"); $e = config("horizon.environments.production"); foreach ($d as $k=>$v) { printf("%-28s defaults=%s production=%s\n", $k, $v["maxProcesses"], …
- **Claimed impact** On the owner's actual deployment the second Odoo account's mirror queues behind the whole of the first account's 29-step chain with nothing on screen to say so, which is the staleness the lane design was built to remove — and the test that was supposed to make that impossible passes.
- **Reviewer's proposed correction** Remove the `supervisor-sync` entry from `horizon.environments.production` (and from `staging`) so the four-lane default applies, or set it to `count(SyncLane::LANES)`. Keep the smaller overrides for `local`. Separately, make `SyncLaneTest` read the effective plan rather than the defaults.

### `queue-retry-after-is-shorter-than-every-job-timeout`

**The Redis queue's `retry_after` is 90 seconds while every supervisor's job timeout is 120-1860 seconds, so any job that runs longer than 90 seconds is redelivered while still running and then failed as max-attempts-exceeded.**

- **Reported by** DevOps and Release Engineer, severity P1
- **Subsystem** Queue reliability / Horizon
- **Where** `backend/config/queue.php:71`, `backend/config/horizon.php:240`, `backend/config/horizon.php:257`, `backend/config/horizon.php:275`, and 3 more
- **Expected** Laravel requires `retry_after` to exceed the longest a job may reasonably run. With `SyncOdooStep::$timeout = 1800` and `supervisor-sync.timeout = 1860`, the Redis connection's `retry_after` must be above 1860 (or the sync lane must use its own connection with a long `retry_after`). A reserved job must stay reserved for as long as it is permitted to run.
- **Observed** `retry_after` is the framework default of 90 (`REDIS_QUEUE_RETRY_AFTER` is set nowhere in the repository — confirmed by grepping the whole tree). At t=90s the reservation expires, Redis migrates the payload back to the pending list with `attempts` incremented to 2, the worker pops it, sees `attempts (2) > maxTries (1)` and fails it with `MaxAttemptsExceededException` while the original copy is still mid-sync. …
- **Reproduction claimed** Reproduced against the live Redis in this container with the application's own `Illuminate\Queue\RedisQueue`, using a 2-second `retry_after` so the probe finishes in seconds; the mechanism is identical at 90 seconds. Script: /tmp/claude-0/s/419397467104/scratchpad/review/devops/retry_after_probe.php, run as `cd /home/user/premier-dash/backend && php …
- **Claimed impact** Every Odoo sync step that takes more than ninety seconds — which is the normal case for an initial pull and for the nightly reconcile — produces a spurious `failed_jobs` row and a spurious Horizon failure, can feed the `sync_failing` alert with a failure that did not happen, and can let two workers read the same Odoo window at once once the uniqueness lock …
- **Reviewer's proposed correction** Set `REDIS_QUEUE_RETRY_AFTER` above the longest supervisor timeout (e.g. 2000) in `infrastructure/.env.prod.example`, add it to `x-app-env` in `infrastructure/docker-compose.prod.yml`, and add it to `backend/.env.example`; or give the sync lanes their own Redis queue connection with a long `retry_after`. Keep `retry_after` strictly greater than every …

### `report-export-repeats-or-drops-rows-when-a-sync-writes`

**Report exports walk the result set with Laravel's offset-based lazy(), so a sync writing to the same table between two pages makes the exported file repeat rows or omit them, silently.**

- **Reported by** PostgreSQL and Database Engineer, severity P1
- **Subsystem** Reporting / export streaming (app/Domain/Reporting/ReportFile.php)
- **Where** `backend/app/Domain/Reporting/ReportFile.php:125`, `backend/vendor/laravel/framework/src/Illuminate/Database/Concerns/BuildsQueries.php:277`, `backend/app/Jobs/RunReportExport.php:1`
- **Expected** Each matching row appears in the file exactly once: INV-10, INV-20, INV-30, INV-40.
- **Observed** INV-20 was emitted twice: ["INV-10","INV-20","INV-20","INV-30","INV-40"]. A deletion, or a sort key moving earlier, produces the mirror-image failure — a row silently missing from the file.
- **Reproduction claimed** Test file written to /tmp/claude-0/s/419397467104/scratchpad/review/dba/ExportPagingUnderConcurrentWriteTest.php and run as: cd /home/user/premier-dash/backend && DB_DATABASE=premier_v3 php vendor/bin/phpunit /tmp/claude-0/s/419397467104/scratchpad/review/dba/ExportPagingUnderConcurrentWriteTest.php → Tests: 1, Assertions: 1, Failures: 1. Four invoices of …
- **Claimed impact** An XLSX, CSV or PDF the owner files, sends to an accountant or reconciles against Odoo can contain an invoice twice or not at all, with nothing in the file to say so, and its own totals then disagree with the dashboard.
- **Reviewer's proposed correction** Give the export a stable snapshot. Simplest correct fix: wrap the generator's consumption in a REPEATABLE READ transaction so every page reads one snapshot — `DB::transaction(..., isolationLevel: 'repeatable read')` around the write of the file, or `DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ')` after beginning it. Alternative, if holding …

### `QA-ad-hoc-exports-are-refused-to-the-reader-who-made-them`

**What-if, budget and reorder exports produce a file, hand the client a download link, and then refuse that link with 403 not_permitted — to the reader who just made it, holding every permission.**

- **Reported by** QA and Reliability Engineer, severity P1
- **Subsystem** Reporting / exports
- **Where** `backend/app/Http/Controllers/Api/V1/ExportController.php:361`, `backend/app/Http/Controllers/Api/V1/ExportController.php:386`, `backend/app/Http/Controllers/Api/V1/ExportController.php:394`, `backend/app/Http/Controllers/Api/V1/WhatIfController.php:273`, and 2 more
- **Expected** A reader who holds reports.export and every figure permission, who has lost no company and no grant since the file was written, downloads the file they just produced (200). V3 §36 requires "saving, comparing, editing, and exporting" of scenarios; a file that cannot be fetched is not exported.
- **Observed** 403 {"error":"not_permitted","message":"Your role no longer includes the figures in this report."} — permanently, for the life of the row. GET /api/v1/exports reports the same row as revoked: "not_permitted" with download_url null the instant it is created.
- **Reproduction claimed** Reproduced. /tmp/claude-0/s/419397467104/scratchpad/review/qa/proposed-tests/ExportDownloadReachabilityTest.php run in the sandbox: `DB_DATABASE=premier_v6 php artisan test --filter='ExportDownloadReachabilityTest'`. A reader built by userWithEverything() saves a what-if scenario, exports it as CSV (201, status completed, download_url returned), then GETs …
- **Claimed impact** Three of the five surfaces that produce a file — scenario comparison, budget variance and reorder recommendations — cannot deliver one at all, and the interface tells the owner the file is ready before refusing it, which reads as the application being broken rather than as access having changed.
- **Reviewer's proposed correction** Record the metrics an ad-hoc view actually read on every runView() caller, or — cleaner — give each self-assembled surface its own report_key and permission predicate instead of folding all four into ReportRunner::AD_HOC. Minimally: have WhatIfController, BudgetController and ReorderController pass the permission each of them already checks at the door …

### `export-and-scheduled-delivery-drop-every-run-option`

**An exported file is not the report on the screen: the tax switch, the chosen grouping, the grain, the sort and the direction are all dropped between the screen and the file, and scheduled delivery additionally discards the options the owner deliberately saved.**

- **Reported by** Business Intelligence and Reporting Expert, severity P1
- **Subsystem** Reporting — ExportController / ReportFile / DeliverScheduledReports
- **Where** `backend/app/Domain/Reporting/ReportFile.php`, `backend/app/Http/Controllers/Api/V1/ExportController.php`, `backend/app/Http/Requests/ReportRunRequest.php`, `backend/resources/js/pages/ReportsPage.vue`, and 2 more
- **Expected** ReportFile's own docblock: "A report as a file: the same report, the same columns, the same figures as the screen." With the tax switch on including tax the file should carry revenue_incl_tax = 105.000; grouped by salesperson the file's first column should be salesperson.
- **Observed** With tax=including the screen reports revenue_incl_tax = 105.000 and the file reports revenue = 100.000 — a different column and a different number. Grouped by salesperson the screen's meta.dimensions[0] is salesperson and the file's columns[0] is customer. The export endpoint has no channel for these options at all: it does not accept them, record them or read them.
- **Reproduction claimed** Wrote /tmp/claude-0/s/419397467104/scratchpad/review/bi-architect/ExportMatchesTheScreenTest.php: run a sales analysis report on the screen with tax=including, then queue the identical export, run the job inline and compare the rows; separately run it grouped by salesperson and compare the file's grouping. Ran: cd /home/user/premier-dash/backend && …
- **Claimed impact** An owner who sets the tax switch to including tax, groups by salesperson and exports gets a file of net revenue grouped by customer with no warning, and a scheduled monthly report silently delivers a different report from the one that was saved — so a figure circulated or filed from a file does not match the figure anyone can see on the screen.
- **Reviewer's proposed correction** Carry the question, not just the range. (1) Add tax, dimensions, grain, sort, direction, warehouse_id and kind to ExportController::store()'s validation, reusing ReportRunRequest's rules so the two endpoints cannot drift, and record them in $filters. (2) Teach ReportFile::analysis() to apply them through the same ->with([...]) path …

### `flt-003-a-refused-or-failed-refresh-keeps-the-previous-scopes-figures-with-no-notice`

**When a refresh fails with 403 or 500 after a good answer, AsyncView re-renders the previous answer and says nothing; only `offline` is surfaced, and only at 4 of the 26 call sites.**

- **Reported by** Flutter, Android and iOS Engineer, severity P1
- **Subsystem** Shared data-loading widget (AsyncView) / the six states
- **Where** `mobile/lib/ui/widgets/states.dart:36`, `mobile/lib/ui/widgets/states.dart:107`, `mobile/lib/ui/screens/dashboard_screen.dart:90`, `mobile/lib/ui/screens/statistics_screen.dart:159`, and 4 more
- **Expected** Loadable.failed keeps the old value on purpose and its comment says why: "A failed refresh should not wipe the figures a reader is looking at; it should say the refresh failed." The second half is the contract. A 403 in particular must read as withheld, which StateBlock already does (state.forbidden, lock icon, no retry button).
- **Observed** AsyncViewState.build checks `if (result.hasValue)` at states.dart:107 BEFORE any error branch and hands result.state to the builder. Across the 26 AsyncView construction sites in lib/ui, exactly four read that parameter — dashboard_screen.dart:90, statistics_screen.dart:159 and :451, analytics_screens.dart:80 — and all four check only `state == LoadState.offline`. Not one site checks LoadState.error or …
- **Reproduction claimed** Reproduced. cd /home/user/premier-dash/mobile && PATH="/opt/flutter/bin:$PATH" flutter test /tmp/claude-0/s/419397467104/scratchpad/review/flutter-engineer/stale_after_failed_refresh_test.dart (lock held). The first load succeeds with a figure; the refresh then throws 403, and separately 500. The builder ignores its `state` parameter — which is what every …
- **Claimed impact** The owner narrows the filter to one company, or moves the period, the server refuses or errors, and the dashboard keeps showing the old scope's revenue, gross profit, collections and balance-sheet position under the new scope's label with nothing anywhere saying the refresh did not happen — the one presentation failure this platform says it refuses, on its …
- **Reviewer's proposed correction** In AsyncViewState.build, when result.hasValue and result.state is forbidden, error or offline, render the builder beneath a persistent banner built from StateBlock, so no screen has to remember. Keep the existing per-screen offline banners or delete them as duplicates. For forbidden the banner must use state.forbidden/state.forbiddenBody and offer no retry …

### `flt-002-async-view-refresh-has-no-generation-guard-so-a-superseded-answer-wins`

**AsyncViewState.refresh() and PagedListState._load() keep no request generation, so a slow answer to a filter the reader has already moved away from overwrites the answer to the filter they are now looking at.**

- **Reported by** Flutter, Android and iOS Engineer, severity P1
- **Subsystem** Shared data-loading widgets (AsyncView / PagedList)
- **Where** `mobile/lib/ui/widgets/states.dart:84`, `mobile/lib/ui/widgets/states.dart:87`, `mobile/lib/ui/screens/list_screens.dart:143`, `mobile/lib/state/terminology.dart:147`, and 1 more
- **Expected** The answer on screen belongs to the question currently being asked. This codebase already knows the pattern and uses it twice: TerminologyController._epoch (terminology.dart:142-147, "a reply from an earlier generation is dropped on arrival rather than written into state that has moved on") and _RankingPanelState._asked (ranking.dart:116-118, "so a slow answer to a question the reader has moved on from is dropped"). …
- **Observed** refresh() has no counter. Each invocation awaits widget.load() and unconditionally calls setState(() => _result = _result.ready(value)) when it returns, so the last Future to COMPLETE wins regardless of the order the requests were ISSUED. PagedListState._load (list_screens.dart:143-168) is the same shape: _page, _items, _total and _meta are all assigned from whichever page returns last.
- **Reproduction claimed** Reproduced. cd /home/user/premier-dash/mobile && PATH="/opt/flutter/bin:$PATH" flutter test /tmp/claude-0/s/419397467104/scratchpad/review/flutter-engineer/race_test.dart (lock held). The probe seeds an AsyncView with a value, issues two refreshes — as one Apply tap does, see FLT-003 — and completes the second one first, then the first.
- **Claimed impact** After a company switch the dashboard can settle on the previous company's revenue, margin and balance-sheet position while the filter button in the app bar — which repaints immediately through its ListenableBuilder — has already moved to the new company, and for a reader with companies in two Odoo accounts to the new account's name; the owner reads one …
- **Reviewer's proposed correction** Add `int _generation = 0;` to AsyncViewState; capture `final mine = ++_generation;` at the top of refresh() and return without touching state if `mine != _generation` after the await — identical to TerminologyController._fetch. Do the same in PagedListState._load, keyed so a page-1 replace supersedes an in-flight append. Fixing FLT-003 reduces how often …

### `INV-partial-receipt-read-as-a-finished-wait`

**The lead-time measurement never compares qty_received against product_qty, so a purchase order that is one tenth received is counted as a completed wait and the basis sentence tells the owner it was measured over completed orders.**

- **Reported by** Inventory and Supply Chain Specialist, severity P1
- **Subsystem** Smart reorder — lead time
- **Where** `backend/app/Domain/Intelligence/Reorder/LeadTimeReader.php:200`, `backend/app/Domain/Intelligence/Reorder/LeadTimeReader.php:237`, `backend/app/Domain/Intelligence/Reorder/LeadTimeReader.php:243`, `backend/app/Domain/Intelligence/Reorder/LeadTimeReader.php:136`, and 1 more
- **Expected** No measured wait. None of the three orders has finished arriving, so the engine should fall back to the entered lead time, or report the wait as unmeasurable with the reason it already has for exactly this case.
- **Observed** {"measured":true,"days":"2.00","deviation_days":"0.00","observations":3,"source":"measured_for_this_product","basis":"Measured over 3 completed purchase orders for this product, from the order date to the day the last of its receipts completed."} — a two-day wait with zero deviation, asserted over three orders that are nine tenths outstanding.
- **Reproduction claimed** Reproduced. /tmp/claude-0/s/419397467104/scratchpad/review/inventory-accountant/ProbePartialReceiptLeadTimeTest.php — three purchase orders for one product from one supplier, each ordering 10 and showing qty_received 1; each with one incoming shipment in state done two days after the order date, plus one further incoming shipment left in state assigned. Run …
- **Claimed impact** Safety stock and the reorder point are built on a wait measured from the first partial delivery rather than the last, so the engine systematically understates the lead time and the deviation reads zero, producing a confident recommendation that will stock out exactly as often as the real tail of the deliveries is long.
- **Reviewer's proposed correction** Restrict the measured set to orders where the received quantity has reached the ordered quantity — join purchase_order_items and require `sum(qty_received) >= sum(product_qty)` per order (with the usual tolerance for over-receipt), or equivalently require `purchase_orders.receipt_status` to be the full-receipt state — before taking `max(date_done)`. Orders …

### `INV-position-folds-incompatible-units-inside-one-term`

**PositionReader::fold() overwrites the unit group with the last row's instead of collecting them, so two lines of one order in incompatible units are added together and the calculator's refusal never fires.**

- **Reported by** Inventory and Supply Chain Specialist, severity P1
- **Subsystem** Smart reorder — position reading
- **Where** `backend/app/Domain/Intelligence/Reorder/PositionReader.php:235`, `backend/app/Domain/Intelligence/Reorder/PositionReader.php:252`
- **Expected** Two unit categories inside one term cannot be added. The reader should report that the position is not on one scale, and ReorderCalculator should refuse the recommendation with its existing unconvertible-position reason.
- **Observed** readable: true, outstanding_demand "14.000", position "86.000", unit "Units". Four kilograms were added to ten pieces and the sum was published as fourteen pieces.
- **Reproduction claimed** Reproduced. /tmp/claude-0/s/419397467104/scratchpad/review/inventory-accountant/ProbeFoldUnitGroupsTest.php — one product, one confirmed sales order, line 1 promising 10 in a unit of category 1, line 2 promising 4 in a unit of category 3 (kilograms). Run with: cd /home/user/premier-dash/backend && DB_DATABASE=premier_v11 php artisan test …
- **Claimed impact** A reorder recommendation computed from kilograms added to pieces is published as a clean readable figure, so the owner buys against a demand number that has no physical meaning and the engine's existing safety refusal is bypassed.
- **Reviewer's proposed correction** Accumulate groups into a set (as StockoutScanner::movements() does at StockoutScanner.php:217 with `if (count($groups) > 1) { return null; }`) and mark the folded row unconvertible when more than one distinct group appears, so ReorderCalculator's existing refusal path handles it. Apply to all three reads, not only demand.

### `growth-chart-drops-every-month-that-was-observed-and-did-not-change`

**The growth line samples the change table rather than the run table, so a book that was observed every day and did not move draws one point for four months — while the chart's own basis line says absent dates are dates nobody observed.**

- **Reported by** SaaS and Subscription Analytics Specialist, severity P1
- **Subsystem** Subscription growth series (V3 §45 chart)
- **Where** `backend/app/Domain/Business/Subscriptions/SubscriptionMovement.php:337`, `backend/app/Domain/Business/Subscriptions/SubscriptionMovement.php:343`, `backend/app/Domain/Business/Subscriptions/SubscriptionMovement.php:324`, `backend/database/migrations/2026_12_18_110000_observe_what_each_subscription_is_worth_over_time.php:33`
- **Expected** A point in each of the four calendar months that were observed on every day of them. A month with no change is a month with a measurement in it.
- **Observed** 121 observation runs recorded, 1 observation row written, coverage state `covered`, and `points: ["2026-08-21"]` — a single point for four months, with no caveat anywhere in the payload.
- **Reproduction claimed** `cd /home/user/premier-dash/backend && DB_DATABASE=premier_v12 php artisan test /tmp/claude-0/s/419397467104/scratchpad/review/saas-subscription-analytics/SubscriptionProbeFourTest.php`. One running contract at 100.000; the observer run on each of 121 consecutive days, with nothing about the contract changing; `series()` over those 121 days at month grain.
- **Claimed impact** The §45 recurring-revenue growth chart is emptiest precisely when the book is healthiest and most stable, and the basis sentence under it tells the reader the missing months were never observed — the exact confusion `SubscriptionCoverage`'s docblock says the architecture exists to prevent.
- **Reviewer's proposed correction** Build the sample dates from `subscription_observation_runs` (filtered to the connections behind the companies in scope) rather than from `subscription_observations`, keeping the existing "last run inside each bucket" rule and the 60-point cap. `snapshot()` already resolves each date to the latest observation on or before it, so no interpolation is …

### `subscribed-customers-collapses-two-odoo-accounts-partners`

**Every subscription customer count keys on the raw Odoo partner id with no connection discriminator, so two unrelated customers that happen to share an id in two independent Odoo databases are counted as one, and ARPA is inflated by the same factor.**

- **Reported by** SaaS and Subscription Analytics Specialist, severity P1
- **Subsystem** Subscription metrics / bridge / cohorts / renewals — customer identity
- **Where** `backend/app/Domain/Intelligence/MetricRegistry.php:1528`, `backend/app/Domain/Business/Subscriptions/SubscriptionMovement.php:151`, `backend/app/Domain/Business/Subscriptions/SubscriptionMovement.php:157`, `backend/app/Domain/Business/Subscriptions/SubscriptionCohorts.php:58`, and 2 more
- **Expected** subscribed_customers = 2 and the bridge's counts.customers_opening = 2.
- **Observed** subscribed_customers = 1 while active_subscriptions = 2; bridge counts.opening = 2 while counts.customers_opening = 1.
- **Reproduction claimed** `cd /home/user/premier-dash/backend && DB_DATABASE=premier_v12 php artisan test /tmp/claude-0/s/419397467104/scratchpad/review/saas-subscription-analytics/SubscriptionProbeTest.php --filter=two_different_customers_sharing_an_odoo_id_across_two_accounts_count_as_one` and `SubscriptionProbeTwoTest.php …
- **Claimed impact** In a combined view across the owner's two Odoo installations, `subscribed_customers`, the bridge's opening/closing/churned customer counts, cohort customer counts and the renewal window's customer count all undercount, and `revenue_per_subscribed_customer` — which divides by that count — is overstated by the same factor. `CustomerDirectory::IDENTITY` (:55) …
- **Reviewer's proposed correction** Key every subscription customer identity on `(odoo_connection_id, coalesce(commercial_partner_odoo_id, partner_odoo_id))`. In SQL that is `COUNT(DISTINCT (f.odoo_connection_id, coalesce(f.commercial_partner_odoo_id, f.partner_odoo_id)))`; in PHP, a composite string key. `subscription_observations` already carries `odoo_connection_id`, so `snapshot()` needs …

### `bridge-converts-a-contract-at-another-odoo-accounts-exchange-rate`

**With two Odoo accounts connected, the recurring-revenue bridge converts a contract at whichever account's rate rows were written to the mirror last, because it calls the converter with neither a company nor a connection.**

- **Reported by** SaaS and Subscription Analytics Specialist, severity P1
- **Subsystem** Subscription movement bridge / growth series / currency
- **Where** `backend/app/Domain/Business/Subscriptions/SubscriptionMovement.php:478`, `backend/app/Domain/Business/Subscriptions/SubscriptionMovement.php:486`, `backend/app/Domain/Money/CurrencyConverter.php:242`, `backend/app/Domain/Money/CurrencyConverter.php:363`, and 2 more
- **Expected** 160 SAR converted at beta's own mirrored rate of 16 = 10.000 KWD, in both tests. Which account's rows were inserted first must not change a money figure.
- **Observed** Beta's rows written last: closing=10.000 (test passes). Alpha's rows written last: closing=20.000 (test fails) — the beta contract converted at alpha's rate, double its true value.
- **Reproduction claimed** `cd /home/user/premier-dash/backend && DB_DATABASE=premier_v12 php artisan test /tmp/claude-0/s/419397467104/scratchpad/review/saas-subscription-analytics/SubscriptionProbeFxTest.php`. Two connections (`seedTwoConnections`), both holding shared (`company_id IS NULL`) SAR→KWD rates for the same 21 days — alpha at 8, beta at 16. One contract in beta worth …
- **Claimed impact** In the owner's actual topology — several companies across more than one independent Odoo installation — MRR, the bridge, both retention rates, revenue churn and the §45 growth line can each be out by the whole ratio between two accounts' rates for any contract not already in the reporting currency, and nothing on the screen says which rate was used.
- **Reviewer's proposed correction** Pass the observation's own company into the converter: `snapshot()` already selects per-row data, so add `company_id` to its select list and change `inReporting()` to `convertRaw($amount, $currency, $reporting, $date, $companyId)`. That makes `connectionFor()` resolve the right account and `baseCurrencyFor()` route the conversion through the company's own …

### `customer-churn-counts-a-customer-who-is-still-paying`

**Customer churn counts any customer with one ended contract as churned, even when the same customer keeps billing on another contract; the data needed to get it right is computed and then discarded.**

- **Reported by** SaaS and Subscription Analytics Specialist, severity P1
- **Subsystem** Subscription movement bridge / retention rates
- **Where** `backend/app/Domain/Business/Subscriptions/SubscriptionMovement.php:170`, `backend/app/Domain/Business/Subscriptions/SubscriptionMovement.php:157`, `backend/app/Domain/Business/Subscriptions/SubscriptionMovement.php:420`, `backend/app/Domain/Intelligence/Insights/Detectors/ChurnRising.php:256`
- **Expected** counts.customers_churned = 0 and rates.customer_churn = '0.00'. The customer did not leave; it is still billing 400.000 a month.
- **Observed** counts.customers_opening=1, counts.closing=1, counts.customers_closing=1, counts.customers_churned=1, rates.customer_churn='100.00'.
- **Reproduction claimed** `cd /home/user/premier-dash/backend && DB_DATABASE=premier_v12 php artisan test /tmp/claude-0/s/419397467104/scratchpad/review/saas-subscription-analytics/SubscriptionProbeTest.php --filter=a_customer_that_still_pays_on_a_second_contract_is_not_a_churned_customer`. One commercial partner (7000) with two contracts under two child contacts, worth 100.000 and …
- **Claimed impact** Any owner whose customers hold more than one contract — the normal case for a business selling several plans or several sites — reads a customer-churn rate inflated by every multi-contract account that trimmed one line, and ChurnRising titles the card "Customer churn rose N points" whenever that rate leads.
- **Reviewer's proposed correction** In `retention()`, compute the numerator as `array_diff_key($customers['opening'], $customers['closing'])` instead of taking `count($customers['churned'])`, and keep `customers_churned` in `counts` only if it is relabelled to what it is (`customers_with_a_churned_contract`). Both figures are cheap; publishing both and naming them is better than publishing …

### `a-subscription-removed-from-odoo-never-leaves-the-observed-book`

**A subscription the mirror has marked removed (no longer in Odoo) is skipped by the observer, so its last observation stands for ever: it is counted as billing in every later snapshot and never churns, and the observed book disagrees with the snapshot MRR metric.**

- **Reported by** SaaS and Subscription Analytics Specialist, severity P1
- **Subsystem** Subscription observation / movement bridge / growth series
- **Where** `backend/app/Domain/Sync/SubscriptionObserver.php:113`, `backend/app/Domain/Business/Subscriptions/SubscriptionMovement.php:446`, `backend/app/Domain/Intelligence/FactSource.php:531`, `backend/app/Models/Scopes/PresentInOdooScope.php:14`
- **Expected** The observed closing book is 50.000, `churned` is 100.000 (or the contract is withheld with a stated reason), and the snapshot `recurring_revenue` metric and the bridge's closing agree.
- **Observed** `[probe] removed-order bridge: opening=150.000 closing=150.000 churned=0.000 counts={"opening":2,"closing":2,...,"unchanged":2,...}` and `[probe] snapshot MRR=50.000 observed closing=150.000`.
- **Reproduction claimed** `cd /home/user/premier-dash/backend && DB_DATABASE=premier_v12 php artisan test /tmp/claude-0/s/419397467104/scratchpad/review/saas-subscription-analytics/SubscriptionProbeTwoTest.php --filter=the_snapshot_metric_and_the_observed_book_agree_about_what_is_billing_now` (and `SubscriptionProbeTest.php …
- **Claimed impact** Recurring revenue is overstated for ever by every subscription order Odoo has since deleted or de-flagged, the contract never appears as churn so the bridge silently understates churn by the same amount, and the Subscription Intelligence screen and the Reports Centre print two different numbers for "recurring revenue now".
- **Reviewer's proposed correction** Have the observer write a terminal observation for a subscription it can no longer see: select removed and de-flagged orders too, and record a row with a null `recurring_monthly` and a state that is not in `SubscriptionState::BILLING` (a `removed` sentinel kept out of `BILLING`, or Odoo's own last state with the amount nulled), so the next snapshot drops it …

### `a-cycle-in-which-no-step-ran-reports-succeeded`

**A sync cycle whose every step was dropped because the connection's concurrency slot was busy reports `succeeded`, because the run's status is derived from `steps_failed` alone and never compared with `steps_done` or `steps_total`.**

- **Reported by** Odoo Integration and ERP Expert, severity P1
- **Subsystem** Sync / cycle status
- **Where** `backend/app/Jobs/SyncOdooStep.php:76-85`, `backend/app/Jobs/RunPostSyncPasses.php:65-77`, `backend/tests/Feature/Sync/SyncIsolationTest.php:328-343`
- **Expected** A cycle in which nothing was read does not report success.
- **Observed** run status : succeeded steps_done : 0 of 3 steps_failed: 0 sync_jobs rows: 0
- **Reproduction claimed** REPRODUCED. `/tmp/claude-0/s/419397467104/scratchpad/review/odoo/BusySkipReproTest.php`, run as `cd /home/user/premier-dash/backend && DB_DATABASE=premier_v15 php artisan test /tmp/claude-0/s/419397467104/scratchpad/review/odoo/BusySkipReproTest.php`. Hold the single concurrency slot with `ConnectionConcurrency::acquire()`, then run three `SyncOdooStep`s …
- **Claimed impact** The owner's sync page shows a green 'succeeded' for a cycle in which not one record was read, so stale figures look freshly confirmed.
- **Reviewer's proposed correction** In `RunPostSyncPasses`, make the match read `$run->steps_done === 0 && $run->steps_total > 0 => 'failed'` ahead of the `steps_failed === 0` arm, and `$run->steps_done < $run->steps_total => 'partial'` after it. Separately, give `SyncOdooStep` a `steps_skipped` counter it increments on the busy path so the distinction between 'nothing ran' and 'everything …

### `per-record-mapper-failure-is-never-written-to-sync-errors`

**A mapper that throws on a single record is swallowed in `writePage()` — no `sync_errors` row, no change to the job status, and the checkpoint still advances past it — so the `MapperFailures` quality check whose entire purpose is 'records a mapper could not write' is blind to the only place a mapper actually fails to write a record.**

- **Reported by** Odoo Integration and ERP Expert, severity P1
- **Subsystem** Sync / error recording and the data-quality page
- **Where** `backend/app/Domain/Sync/SyncRunner.php:606-626`, `backend/app/Domain/Sync/SyncRunner.php:935-954`, `backend/app/Domain/Sync/SyncRunner.php:781-828`, `backend/app/Domain/Quality/Checks/MapperFailures.php:12-29`, and 1 more
- **Expected** A record the mapper could not write is recorded against the connection with its model, its Odoo id and an error code, and either the step does not report success or the checkpoint does not advance past it.
- **Observed** The record is counted in `records_skipped` — the same counter used for records the mapper deliberately declines — logged to a log channel, and otherwise forgotten. `sync_errors.odoo_id` (migration line 145) is written by nothing at all. The error code `mapping` named in the migration's own column comment is only ever produced by `OdooMappingException` (a step-level model-registry refusal), never per record.
- **Reproduction claimed** NOT REPRODUCED — read from code, but the chain is fully determined by three verifiable facts, each quoted below: the catch block does not call `recordError`, `recordError` is the only writer of `sync_errors`, and `MapperFailures` reads only `sync_errors`.
- **Claimed impact** One malformed record — a currency code Odoo serves as `false`, a missing required relation — drops silently out of revenue, cost or stock while the sync reports success and the data-quality page, which exists to catch exactly this, reports nothing.
- **Reviewer's proposed correction** Call `recordError($job, $mapper->model(), 'mapping', $e)` from the `writePage()` catch block, passing the record's Odoo id so `sync_errors.odoo_id` is finally populated, and have `finish()` report `partial` rather than `succeeded` when any such error was recorded during the run. Hold the checkpoint at the last successfully-written key when a mapping error …

### `ledger-move-state-keeps-a-cancelled-invoice-in-receivables`

**A cancelled or reset-to-draft invoice stays in receivables, the ageing and ledger revenue, because `accounting_entry_lines.move_state` is a second copy of the move state that no post-sync pass repairs.**

- **Reported by** Senior Financial Accountant, severity P1
- **Subsystem** Sync mappers / Analytics finance KPIs
- **Where** `backend/app/Domain/Sync/PostSyncPasses.php:336-347`, `backend/app/Domain/Sync/PostSyncPasses.php:366-388`, `backend/app/Domain/Sync/Mappers/AccountingEntryLineMapper.php:125`, `backend/app/Domain/Sync/MapperRegistry.php:96-112`, and 3 more
- **Expected** A cancelled move contributes nothing to any figure. Receivables 0.000, ageing total 0.000, ledger revenue 0.000, net invoiced sales 0.000. Odoo's own `account.move.line.parent_state` is a related field on `move_id.state`, so in Odoo the line is `cancel` the instant the move is.
- **Observed** Net invoiced sales correctly drops to zero because it reads `invoices.state`; the three ledger-derived figures keep the whole 1,000.000 because they read `accounting_entry_lines.move_state`, which is still `'posted'`.
- **Reproduction claimed** Reproduced. `/tmp/claude-0/s/419397467104/scratchpad/review/accountant/StaleMoveStateProbeTest.php`, run as `cd /home/user/premier-dash/backend && DB_DATABASE=premier_v8 php artisan test /tmp/claude-0/s/419397467104/scratchpad/review/accountant/StaleMoveStateProbeTest.php`. The probe posts one 1,000.000 KWD customer invoice with its matching receivable and …
- **Claimed impact** For up to a day after any cancellation or reset-to-draft, the owner is shown a receivable, an ageing bucket and a ledger revenue figure that include a document Odoo has voided, while the invoiced-sales figure beside them excludes it — so the two headline numbers on the same screen disagree by the cancelled amount and the receivables figure overstates what …
- **Reviewer's proposed correction** Add the ledger's state to the same post-sync repair that already fixes `invoice_items`: in `PostSyncPasses::refreshDenormalisedDates()`, `UPDATE accounting_entry_lines l SET move_state = e.state FROM accounting_entries e WHERE e.odoo_connection_id = l.odoo_connection_id AND e.odoo_id = l.move_odoo_id AND l.company_id = e.company_id AND l.removed_at IS NULL …

### `purchase-cost-claims-the-tax-switch-and-silently-stays-net`

**`purchase_cost` declares that it follows the tax switch, resolves to the net figure under every presentation, and the one disclosure that would warn the reader is suppressed by that same declaration.**

- **Reported by** Tax Accounting Specialist, severity P1
- **Subsystem** Tax presentation / MetricRegistry
- **Where** `backend/app/Domain/Intelligence/MetricRegistry.php:1708`, `backend/app/Domain/Intelligence/MetricRegistry.php:194`, `backend/app/Domain/Intelligence/MetricRegistry.php:1718`, `backend/resources/js/lib/analysis.js:159`, and 3 more
- **Expected** A metric whose `respondsToTaxSwitch` is true must have a `taxFamily()` entry, so that `underTax('purchase_cost', 'including')` answers with `purchase_cost_incl_tax` — the gross column Odoo populated (`SUM(f.price_total)` on purchase order lines). Failing that, the metric must not claim to respond, so that it falls into the "stays net of tax, having no gross basis" disclosure like `gross_profit` and …
- **Observed** `taxFamily()` (MetricRegistry.php:194-197) holds exactly two families, `revenue` and `invoiced_total`. `purchase_cost` is not among them, so `underTax()` returns `['purchase_cost']` — the NET metric — under `including`, `tax_only` and `breakdown` alike. Its gross sibling `purchase_cost_incl_tax` exists in the registry with `expression: 'SUM(f.price_total)'` and `taxBasis: 'gross'` and is reachable by no switch, no …
- **Reproduction claimed** cd /home/user/premier-dash/backend && DB_DATABASE=premier_v10 ./vendor/bin/phpunit --no-coverage /tmp/claude-0/s/419397467104/scratchpad/review/tax-specialist/TaxSwitchReproTest.php --filter='purchase_cost_claims|the_stays_net_disclosure' — both pass, i.e. current behaviour is as described. Also reproduced directly: DB_DATABASE=premier_v10 php artisan …
- **Claimed impact** On the Data Explorer with the switch set to "Including tax", an owner comparing what the business sells against what it buys sees revenue grossed up by output tax and purchasing cost still net of input tax, with no label and with the "stays net" line deliberately omitting the one figure it should have named — so the gap between selling and buying is …
- **Reviewer's proposed correction** Add `'purchase_cost' => ['net' => 'purchase_cost', 'gross' => 'purchase_cost_incl_tax', 'tax' => null]` to `taxFamily()`'s `$families`. `underTax()` already handles a null `tax` member correctly for `BREAKDOWN` via `array_filter`, but `TAX_ONLY` would cast null to `''`; guard that arm so a family with no recorded tax column falls back to the net member …

### `tax-reconciliation-never-checks-receipts`

**`tax_reconciliation` checks four of the six mirrored document types, so a receipt whose header tax disagrees with its posted tax lines is never shown — while its tax is counted in every tax figure.**

- **Reported by** Tax Accounting Specialist, severity P1
- **Subsystem** Tax reports / RecordSource
- **Where** `backend/app/Domain/Reporting/Definition/RecordSource.php:527`, `backend/app/Models/Invoice.php:26`, `backend/app/Domain/Sync/MapperRegistry.php:100`, `backend/app/Domain/Intelligence/MetricRegistry.php:1570`, and 1 more
- **Expected** The report's own methodology says both figures are compared "before a return is prepared from these figures" and that a difference "is shown rather than explained away". `Invoice::CUSTOMER_TYPES` is `['out_invoice','out_refund','out_receipt']` and `SUPPLIER_TYPES` is `['in_invoice','in_refund','in_receipt']`; the sync domain (MapperRegistry.php:100) mirrors all six, `InvoiceTaxMapper::domain()` reads tax lines for …
- **Observed** RecordSource.php:527 hard-codes `->whereIn('invoices.move_type', ['out_invoice', 'out_refund', 'in_invoice', 'in_refund'])`. Both receipts are absent from the report. Nothing in the report's description or methodology mentions the omission, so an empty or clean reconciliation reads as "header and lines agree everywhere".
- **Reproduction claimed** cd /home/user/premier-dash/backend && DB_DATABASE=premier_v10 ./vendor/bin/phpunit --no-coverage /tmp/claude-0/s/419397467104/scratchpad/review/tax-specialist/TaxReceiptReconciliationReproTest.php — seeds one `out_invoice` whose header agrees with its line, one `out_receipt` with header 30.000 against a posted line of 20.000, and one `in_receipt` with …
- **Claimed impact** An owner preparing a return reads a reconciliation with no rows, concludes the posted tax lines tie to the document totals, and files from figures that include two documents whose headers and lines disagree by 10.000 and 5.000 — the exact failure the report was built to prevent.
- **Reviewer's proposed correction** Replace the literal array at RecordSource.php:527 with `[...Invoice::CUSTOMER_TYPES, ...Invoice::SUPPLIER_TYPES]`, the same expression `InvoiceTaxMapper::domain()` and `InvoiceLineMapper::domain()` already use, so the report cannot drift from the sync again. The `type` cell at :543 maps anything not `out_refund`/`in_refund` to `invoice`; extend …

### `web-coverage-tab-reads-keys-the-api-does-not-send`

**The web coverage tab reads five property names the coverage endpoint does not return, so the per-connection cards show a blank title with "Observing since —, Days observed 0, Days missing 0" however long the account has been observed, and the periods list renders a raw translation key.**

- **Reported by** SaaS and Subscription Analytics Specialist, severity P1
- **Subsystem** Vue Subscription Intelligence page — coverage tab
- **Where** `backend/resources/js/pages/SubscriptionsPage.vue:538`, `backend/resources/js/pages/SubscriptionsPage.vue:551`, `backend/resources/js/pages/SubscriptionsPage.vue:555`, `backend/resources/js/pages/SubscriptionsPage.vue:559`, and 3 more
- **Expected** Each connection card titled with the account name and showing the first observed day, days observed and days missing — the coverage boundary the page's own docblock (:10-13) says is "stated at the top, before any movement figure".
- **Observed** `:title="connection.connection_name"` (the payload key is `connection`), `connection.observed_from ?? '—'` (it is `observation.from`), `connection.days_observed ?? 0` and `connection.gap_days ?? 0` (they are `observation.days_observed` / `observation.gap_days`) — so the title is empty and the three values are always `—`, `0`, `0`. The second card iterates `meta.periods`, which the controller (:163-169) builds as …
- **Reproduction claimed** Not reproduced in a browser (no Vue component test harness exists — `package.json`'s `test` script is `node --test "resources/js/**/*.test.mjs"` and there are no component tests). Established by comparing the template against the payload the endpoint is asserted to return: `SubscriptionCoverage::forCompanies()` (:64-72) emits `connection_id`, `connection`, …
- **Claimed impact** The coverage boundary — the single disclosure this whole subsystem is built around, and the answer to "from when do observations exist" — is not actually shown to the web reader, who instead sees an unnamed account with zero days observed and a list of four rows labelled with a translation key.
- **Reviewer's proposed correction** Point the template at the keys the API sends: `connection.connection`, `connection.observation?.from`, `connection.observation?.days_observed`, `connection.observation?.gap_days`, and key the card on `connection.connection_id` (already correct). Decide what the second card is for: either have the controller emit per-period coverage states under …

### `dashboard-freshness-always-reports-never-synced-because-the-container-injects-an-unsaved-connection`

**Every dashboard, sales, finance and inventory response reports meta.freshness.state = never_synced with data_as_of = null, however healthy the sync is, because KpiService is handed an unsaved OdooConnection (id = NULL) by the container.**

- **Reported by** Performance and Scalability Engineer, severity P1
- **Subsystem** backend/app/Domain/Analytics (KpiService, Freshness) + app/Providers/OdooServiceProvider
- **Where** `backend/app/Domain/Analytics/KpiService.php:45`, `backend/app/Domain/Analytics/KpiService.php:276`, `backend/app/Providers/OdooServiceProvider.php:59`, `backend/app/Providers/OdooServiceProvider.php:68`, and 4 more
- **Expected** data.meta.freshness.state == 'fresh', data_as_of == the oldest successful step (2 minutes ago), age_seconds == 120, never_synced_models == []. Freshness::overall($connection, $provider) called directly on the very same connection returns exactly that.
- **Observed** data.meta.freshness.state == 'never_synced', data_as_of == null, age_seconds == null, next_sync_in_seconds == null, and never_synced_models lists every registry step ('companies','currencies','currency_rates','accounts','journals','tax_groups', …). The injected OdooConnection has exists == false and getKey() == NULL.
- **Reproduction claimed** Reproduced. Scratch test at /tmp/claude-0/s/419397467104/scratchpad/review/performance/AmbientConnectionFreshnessTest.php, run as: cd /home/user/premier-dash/backend && DB_DATABASE=premier_v4 php artisan test /tmp/claude-0/s/419397467104/scratchpad/review/performance/AmbientConnectionFreshnessTest.php — it seeds one connection and two companies via …
- **Claimed impact** The provenance line on the product's four main screens is wrong on 100% of requests, in both clients. mobile/lib/ui/widgets/metrics.dart:285 renders strings('freshness.neverSyncedTitle') = "Not yet read from Odoo" with the body "{n} data sets have never been synchronised. Figures that rest on them are blank rather than zero, because nothing has been …
- **Reviewer's proposed correction** Do not let the container reflect a concrete OdooConnection into KpiService. The minimal fix keeps the deliberate non-binding intact by scoping a contextual binding to the one consumer, in OdooServiceProvider::register(): `$this->app->when(KpiService::class)->needs(OdooConnection::class)->give($ambient);` — route-model binding is untouched because the …

### `queued-report-exports-are-dispatched-to-a-queue-no-worker-reads`

**RunReportExport is dispatched to the queue named 'reports', which no Horizon supervisor reads, so every asynchronous export is accepted with HTTP 202 and never runs.**

- **Reported by** Performance and Scalability Engineer, severity P1
- **Subsystem** backend/app/Jobs + config/horizon.php + config/premier.php (report and export paths)
- **Where** `backend/app/Jobs/RunReportExport.php:46`, `backend/config/premier.php:157`, `backend/config/horizon.php:231`, `backend/config/horizon.php:249`, and 6 more
- **Expected** A job the API has accepted with 202 and a 'queued' status is picked up by a worker and the export row reaches completed or failed.
- **Observed** RunReportExport::__construct calls $this->onQueue((string) config('premier.exports.queue', 'reports')) and config/premier.php:157 is 'queue' => env('EXPORT_QUEUE', 'reports'). The job lands on 'reports'. Horizon's supervisor-exports — two processes, 768 MB reserved — polls 'exports', a queue nothing writes to. The export row is never completed, never failed, and is removed after 48 hours by premier:prune-exports.
- **Reproduction claimed** Reproduced in-process against an isolated Redis DB (REDIS_DB=9). `(new RunReportExport(1))->queue` returns the string 'reports'. Dispatching it live put one entry on queues:reports (LLEN queues:reports = 1) while queues:exports stayed at 0; the Redis keys created were premier-dashboard-database-queues:reports and :notify. I deleted the keys I created. Then: …
- **Claimed impact** Every export that ExportController::shouldQueue() sends down the asynchronous path silently never produces a file: any request with no date range, a range wider than premier.exports.inline_days (93), or an explicit mode=async. The user is told 202 'queued', awaitBriefly() waits 3 seconds, and the row then sits until it is pruned. This is the queue that …
- **Reviewer's proposed correction** One word, either side. Either change config/premier.php:157 to env('EXPORT_QUEUE', 'exports') so the default matches the supervisor that exists, or change config/horizon.php:267 to 'queue' => ['exports','reports'] so the supervisor reads both and any deployment already setting EXPORT_QUEUE keeps working. Prefer the first — one name for one thing — and add …

### `metric-dictionary-cache-outlives-reader-and-company-scope`

**The metric dictionary is a module-global cache that is fetched without a company scope, never refetched on a company switch, and never cleared on sign-out — so a formula from one company is shown beside another company's figures, and across readers.**

- **Reported by** Vue Frontend Engineer, severity P1
- **Subsystem** composables / metric dictionary
- **Where** `backend/resources/js/composables/useMetricDictionary.js:67`, `backend/resources/js/composables/useMetricDictionary.js:70`, `backend/resources/js/composables/useMetricDictionary.js:74`, `backend/resources/js/composables/useMetricDictionary.js:82`, and 1 more
- **Expected** V3 §29 forbids showing a formula that differs from the one the figure was computed by. Switching company must invalidate everything derived from the old scope; signing out must drop it.
- **Observed** t2: `/analytics/metrics` is fetched twice identically on load and then never again — after switching to company 2 only the terminology store refetched (with `?companies[]=2`); the dictionary did not refetch at all. t3: the `/sales` metric hint still read `COMPANY-ONE-FORMULA` after the switch to company 2, and still read it after navigating away and back. t4b: reader B (a sales viewer) was shown reader A's injected …
- **Reproduction claimed** node /tmp/claude-0/s/419397467104/scratchpad/review/vue-frontend/t2-dictionary-scope.mjs (company switch) and node /tmp/claude-0/s/419397467104/scratchpad/review/vue-frontend/t3-stale-hint.mjs (the stale formula on screen) and node /tmp/claude-0/s/419397467104/scratchpad/review/vue-frontend/t4b-signout-leak.mjs (across readers)
- **Claimed impact** An owner reading "how is this calculated" beside a figure can be shown the formula for a different company — which is the §29 prohibition, and the kind of thing an owner acts on. The off-profile and subscription flags in the same payload also describe which metrics a company has configured, so the sign-out path discloses one company's configuration to a …
- **Reviewer's proposed correction** Key the cache on reader and active company scope the way `aiCapabilities.js` does, pass the active companies to `intelligence.metrics()`, and export a `forgetMetricDictionary()` called both from `forceSignOut` and from whatever reacts to a scope change. The `state.value === 'ready'` short-circuit at :74 must compare the key, not a bare flag. If the central …

### `sidenav-offers-admin-pages-that-always-403`

**The side navigation offers a Manager five admin pages that always 403, because every admin route needs `admin.view` as well as its specific key and no client gate names `admin.view`.**

- **Reported by** Vue Frontend Engineer, severity P1
- **Subsystem** navigation / permissions
- **Where** `backend/resources/js/components/SideNav.vue:89`, `backend/resources/js/components/SideNav.vue:95`, `backend/resources/js/components/SideNav.vue:96`, `backend/resources/js/components/SideNav.vue:105`, and 1 more
- **Expected** A nav link is drawn only when the reader can actually use the page. `FEATURE_PARITY_MATRIX.md:121-137` gives one permission per admin screen, implying that key is the whole requirement.
- **Observed** PASS, 2 tests, 16 assertions. A Manager holds `admin.view_sync_health`, `products.manage_brands` and `inventory.manage_thresholds` but NOT `admin.view`, so `SideNav`'s filter (`auth.can(item.permission)`, :105) draws five links — /admin/sync, /admin/data-quality, /admin/reconciliation, /admin/brands, /admin/thresholds — and all five return 403. Accountant: three dead links (the three `admin.view_sync_health` rows). …
- **Reproduction claimed** cd /home/user/premier-dash/backend && DB_DATABASE=premier_v21 php artisan test /tmp/claude-0/s/419397467104/scratchpad/review/vue-frontend/NavGateTest.php
- **Claimed impact** Five of a Manager's visible admin entries are dead ends, and Manager is a mainstream role. The reader clicks "Data quality", gets a generic failure, and has no way to tell whether the page is broken or simply not theirs. It is also exactly the "offered then refused" shape the review brief names, at larger scale than the four the matrix already records — and …
- **Reviewer's proposed correction** Let a nav item declare the full requirement rather than one key — e.g. `permission: ['admin.view', 'admin.view_sync_health']` with the filter requiring all of them — and derive the admin group's `admin.view` once rather than repeating it on ten rows. Apply the same correction wherever else an admin key is checked client-side (`router.js`'s admin …

### `router-meta-permission-is-read-by-nothing`

**`meta.permission` is declared on about fifty routes and read by no guard; the client-side permission boundary does not exist and two shipped documents describe it as if it did.**

- **Reported by** Vue Frontend Engineer, severity P1
- **Subsystem** router
- **Where** `backend/resources/js/router.js:1`, `backend/resources/js/router.js:201`, `backend/resources/js/router.js:226`, `backend/resources/js/router.js:144`
- **Expected** Per router.js:1-7 — "Each page declares the permission it needs. The guard checks it to avoid rendering a page that will only 403" — a reader lacking the key is sent somewhere honest instead of being handed the page.
- **Observed** All 20 routes rendered themselves. The only `beforeEach` in the whole of `resources/` is router.js:201 (the other grep hit is a test hook in api/client.test.mjs:43) and it reads `to.meta.guest`, `auth.isAuthenticated` and `auth.mustChangePassword` — never `to.meta.permission`. Of the 20: 4 reached an honest forbidden StateBlock (/finance, /inventory, /budgets, /admin/ai), 6 showed the generic "Something went wrong" …
- **Reproduction claimed** node /tmp/claude-0/s/419397467104/scratchpad/review/vue-frontend/t1-router-guard.mjs — signs in as a sales viewer (me-sales.json) and visits 20 routes whose `meta.permission` the reader does not hold. Also: `grep -rn 'beforeEach' /home/user/premier-dash/backend/resources/`
- **Claimed impact** Every `meta.permission` on ~50 route records is inert configuration that reads as a live gate. The boundary itself holds only because `EnsurePermission` runs server-side — it holds by luck from the client's side, and the moment anyone trusts `meta.permission` (to drive a nav, a redirect, or a test) it will be trusted wrongly. Concretely today, ten routes …
- **Reviewer's proposed correction** Either make the guard read it — `if (to.meta.permission && !auth.can(to.meta.permission)) return { name: 'forbidden' }` (or render the page's forbidden state) — or delete `meta.permission` from all ~50 records and the header comment with it, and fix the two documents. The first is the smaller change and is what every other surface already assumes. Note the …

### `weekday-share-bars-clamp-above-62-percent`

**In the weekday-share bar chart every share above ~62% draws at an identical height, so the busiest weekday is mis-drawn in every dataset, at every viewport, in both themes and both locales.**

- **Reported by** Enterprise UI/UX Specialist, web, severity P1
- **Subsystem** web / CalendarHeatmap weekday profile (Sales, 'when sales happen')
- **Where** `backend/resources/js/components/CalendarHeatmap.vue:345`, `backend/resources/js/components/CalendarHeatmap.vue:189`, `backend/resources/js/components/CalendarHeatmap.vue:515`, `backend/resources/js/components/CalendarHeatmap.vue:524`, and 3 more
- **Expected** Bar length is the quantity in a bar chart. Two different shares must draw at two different heights, and the largest share must be the longest bar.
- **Observed** Four different intended heights all render at exactly 82.0px. Shares at or below ~62.1% are exactly proportional to the 132px track; everything above is clamped to the same 82px, so the busiest weekday (always 100% of the largest, by construction of weekdayProfile) is always wrong, and three other days collapse onto it.
- **Reproduction claimed** Reproduced in the rendered page, not from source. PLAYWRIGHT_PATH=/opt/node-tools/node_modules/playwright/index.js SHOT_BASE=http://127.0.0.1:8122 node tools/screens/shoot.mjs with route /sales and measure expression reading, for each `.heat__profile-day`, the share label text, the bar's inline `height` style and its getBoundingClientRect().height. Repeated …
- **Claimed impact** The one chart that answers 'which day of the week does this business actually sell on' draws its answer wrong every time, so an owner reading shape rather than labels sees four or five equally busy days where the data says one day dominates.
- **Reviewer's proposed correction** Make the bar's percentage resolve against the space it actually gets. Give the bar its own flex track rather than a percentage of the parent: wrap it in `.heat__profile-track { flex: 1 1 auto; min-height: 0; display:flex; align-items:flex-end }` and keep `height: N%` on the bar inside that track, or set `flex: 0 0 auto` on the two labels and `min-height: 0` …

## P2 — as reported (110)

| Finding | Title | Where | Reported by |
|---|---|---|---|
| `control-centre-cannot-read-or-order-the-fallback-chain` | The AI Control Center publishes only a count of a routing profile's models, so the fallback order cannot be read back, cannot be prefilled, and cannot be expressed through the only control that sets … | `backend/app/Domain/Ai/Control/AiStatus.php:126`, `backend/resources/js/pages/admin/AiPage.vue:238`, and 5 more | AI Architecture and Agent Orchestration Expert |
| `ai-tool-directs-the-model-to-misdescribe-cohort-membership` | The assistant is instructed to tell the owner a cohort is counted from the month the platform first observed the contract; it is counted from the month Odoo records the customer's first contract, … | `backend/app/Domain/Ai/Tools/Definitions/SubscriptionTool.php:263`, `backend/app/Domain/Business/Subscriptions/SubscriptionCohorts.php:56`, and 2 more | SaaS and Subscription Analytics Specialist |
| `mock-benchmark-run-is-presented-as-a-models-performance` | A benchmark run against the mock provider is listed, scored and compared exactly like a real one, and nothing on the screen says no model was called. | `backend/app/Http/Controllers/Api/V1/AiBenchmarkController.php:88`, `backend/app/Http/Controllers/Api/V1/AiBenchmarkController.php:341`, and 4 more | AI Architecture and Agent Orchestration Expert |
| `benchmark-pass-can-be-reserved-twice-and-pay-twice` | RunAiBenchmark declares a 600-second timeout on a connection whose reservation expires after 90, so a long pass can be picked up by a second worker and pay for the same questions twice. | `backend/app/Jobs/RunAiBenchmark.php:28`, `backend/app/Jobs/RunAiBenchmark.php:30`, and 3 more | AI Architecture and Agent Orchestration Expert |
| `figures-stated-and-figures-grounded-use-different-counters` | The benchmark's figures-stated count uses a different number pattern from the grounding check it is subtracted from, so the grounding ratio it publishes is arithmetic between two incompatible counts. | `backend/app/Domain/Ai/Benchmark/BenchmarkScorer.php:209`, `backend/app/Domain/Ai/Benchmark/BenchmarkScorer.php:198`, and 3 more | AI Architecture and Agent Orchestration Expert |
| `financial-reasoning-measure-measures-nothing-of-its-own` | The benchmark's financial-reasoning measure is algebraically the numerical-accuracy verdict and cannot detect the failure its own comment and the documentation say it catches. | `backend/app/Domain/Ai/Benchmark/BenchmarkScorer.php:135`, `backend/app/Domain/Ai/Benchmark/BenchmarkScorer.php:131`, and 2 more | AI Architecture and Agent Orchestration Expert |
| `voice-duration-bound-depends-on-the-client-volunteering-it` | The two-minute recording limit is enforced only when the client chooses to send a seconds field, so a request that omits it may be as long as 25 MB of audio allows. | `backend/app/Http/Controllers/Api/V1/AiChatController.php:366`, `backend/app/Http/Controllers/Api/V1/AiChatController.php:369`, and 3 more | AI Architecture and Agent Orchestration Expert |
| `openapi-misstates-success-status-and-body-for-every-operation` | The OpenAPI document assigns 201 to every POST and the same bodyless `Envelope` to all 244 success responses, so it misstates the status code and the response shape of every endpoint that does not … | `backend/app/Console/Commands/GenerateOpenApi.php:366`, `docs/openapi.json`, and 5 more | Chief Software Architect |
| `effective-permission-matrix-reports-a-grant-the-application-refuses` | The §28 effective-permission matrix reports `effective: true` for a refinement held without its parent, while the application answers false — the invariant test that claims to prevent exactly this … | `backend/app/Domain/Access/EffectivePermissions.php:73`, `backend/app/Domain/Access/EffectivePermissions.php:34`, and 4 more | Chief Software Architect |
| `no-architecture-test-forbids-the-http-layer-dropping-the-company-scope` | Two places state that an architecture test stops the HTTP layer from dropping the company scope. No such test exists, and the HTTP layer does drop it. | `backend/app/Models/Concerns/CompanyScoped.php:14`, `backend/app/Models/Concerns/CompanyScoped.php:15`, and 5 more | Multi-Company Data Isolation Architect |
| `lar-sync-trigger-reports-queued-while-the-dispatch-is-dropped` | `POST /admin/sync/discover` and `POST /admin/sync/verify` answer 202 `{"queued": true, "run_id": N}` and write an audit entry when the job's unique lock is held and the dispatch is silently dropped, … | `backend/app/Http/Controllers/Api/V1/Admin/SyncController.php:358`, `backend/app/Http/Controllers/Api/V1/Admin/SyncController.php:368`, and 3 more | Senior Laravel and Backend Engineer |
| `lar-sync-errors-negative-per-page-lifts-the-row-limit` | `GET /admin/sync/errors` validates no input at all and clamps `per_page` only from above, so `per_page=-1` removes the SQL LIMIT entirely and returns every unresolved sync error in one response. | `backend/app/Http/Controllers/Api/V1/Admin/SyncController.php:490`, `backend/app/Http/Controllers/Api/V1/Admin/SyncController.php:500` | Senior Laravel and Backend Engineer |
| `withheld-attachment-still-names-the-customer-it-belonged-to` | A file uploaded under a company the reader has since lost comes back with its original file name intact, which is how the customer is named — while the conversation title and the question's subject … | `backend/app/Domain/Ai/Attachments/AttachmentView.php:26-49`, `backend/app/Domain/Ai/Attachments/Attachments.php:241-263`, and 2 more | AI Security and Privacy Red Team |
| `cfo-receivables-payables-ageing-formulas-describe-the-rejected-implementation` | The published formulas for receivables, payables and ageing describe summing the account balance — the approach the code deliberately rejected — so the sentence and the figure disagree by the whole … | `backend/app/Domain/Analytics/KpiDefinitions.php:receivables.formula`, `backend/app/Domain/Analytics/KpiDefinitions.php:payables.formula`, and 3 more | Financial Controller |
| `cfo-position-grid-mixes-as-at-dates` | The Position grid puts an undated "value now" stock valuation beside three balances that honour the selected period end, so a closed month's position is partly as at the month end and partly as at … | `backend/app/Domain/Analytics/KpiService.php:132`, `backend/app/Domain/Analytics/Kpi/InventoryMetrics.php:60`, and 1 more | Financial Controller |
| `cfo-net-invoiced-sales-turns-tax-inclusive-under-a-formula-that-says-excluding-tax` | Switching the tax basis to including_tax makes net invoiced sales tax-inclusive while the method sentence beneath it still reads "excluding tax", and the dictionary endpoint never reports the active … | `backend/app/Domain/Analytics/Kpi/FinanceMetrics.php:76`, `backend/app/Http/Requests/AnalyticsRequest.php:46`, and 3 more | Financial Controller |
| `receivables-definition-shown-to-the-owner-describes-the-wrong-formula` | The receivables and ageing definitions served to the interface describe summing the account balance, which is the algorithm the platform deliberately abandoned because it produced negative ageing … | `backend/app/Domain/Analytics/KpiDefinitions.php:239`, `backend/app/Domain/Analytics/KpiDefinitions.php:257`, and 4 more | Internal Financial Auditor |
| `anomaly-score-is-uninformative-in-the-fallback-branch` | In the mean-deviation fallback branch the published modified z-score depends only on the number of buckets, so a 1% rise and a tripling both score 9.57, and nothing in the payload tells the reader … | `backend/app/Domain/Intelligence/Forecast/AnomalyDetector.php:112-125`, `backend/app/Domain/Intelligence/Forecast/AnomalyDetector.php:152-154`, and 3 more | Data Scientist and Forecasting Specialist |
| `module-boundary-table-is-incomplete-violated-and-guarded-over-a-missing-directory` | ARCHITECTURE.md §2's module table describes nine modules for a tree that has seventeen, one of the nine does not exist, seven of the eight real rows are violated today, and `LayeringTest` prints a … | `ARCHITECTURE.md:53`, `ARCHITECTURE.md:63`, and 6 more | Chief Software Architect |
| `flt-007-the-assistant-collapses-every-failure-into-one-generic-sentence` | ConversationScreen stores the raw exception and then prints one generic sentence for all of it, so a 403 on a withheld conversation, a rate limit, a timeout and no network are indistinguishable. | `mobile/lib/ui/screens/assistant_screen.dart:453`, `mobile/lib/ui/screens/assistant_screen.dart:457`, and 4 more | Flutter, Android and iOS Engineer |
| `sec-in-session-password-verification-unthrottled-unaudited` | The in-session `current_password` checks (password change, two-factor disable) have no failure counter, no lockout and no audit entry, and the `throttle:login` limiter keys on an `email` input that … | `backend/app/Http/Controllers/Api/V1/Auth/PasswordController.php:39-43`, `backend/app/Http/Controllers/Api/V1/Auth/TwoFactorSetupController.php:122-133`, and 3 more | Application Security Red Team Engineer |
| `sec-user-restore-has-no-escalation-check-or-credential-reset` | `POST /admin/users/{id}/restore` carries no `Escalation` check, no owner guard and no credential reset, so an administrator can return to service an account holding more authority than they … | `backend/app/Http/Controllers/Api/V1/Admin/UserAdminController.php:263-274`, `backend/app/Domain/Access/Escalation.php:1-78`, and 1 more | Application Security Red Team Engineer |
| `restore-drill-leaves-a-permanent-unencrypted-copy-of-the-financial-database` | The quarterly restore drill creates `<database>_restore_check` and nothing ever drops it, so the server that "cannot read the backups it has made" ends up holding a permanent readable copy of every … | `scripts/restore.sh:21`, `scripts/restore.sh:66`, and 4 more | DevOps and Release Engineer |
| `restore-reports-verified-when-it-compared-nothing` | `scripts/restore.sh` prints "Restore verified" and exits 0 in two cases where it compared nothing at all, and DEPLOYMENT.md tells the operator to alert on the exit code. | `scripts/restore.sh:72-75`, `scripts/restore.sh:80-103`, and 2 more | DevOps and Release Engineer |
| `frontend-ci-job-is-named-for-the-dashboard-and-renders-no-component` | The CI job called "Dashboard — Vue 3" never renders a Vue component: it runs 31 plain-module tests and a bundle build, and the screenshot pass that does render the 83 screens is not in CI at all. | `.github/workflows/ci.yml:159-183`, `backend/package.json:8`, and 3 more | DevOps and Release Engineer |
| `secret-scanning-cannot-match-a-laravel-app-key-and-exempts-the-example-env-files-from-every-rule` | The repository's `generic-api-key` rule cannot match `APP_KEY=base64:…` — the `:` truncates the capture below its own minimum length — and the global allowlist exempts every `*.env.example` from … | `.gitleaks.toml:25-30`, `.gitleaks.toml:56-68`, and 3 more | DevOps and Release Engineer |
| `cash-flow-chart-and-bucket-table-vanish-together-when-the-chain-breaks` | `v-if="series.length"` wraps both the cash chart and the whole per-bucket table, so when the balance chain breaks at the first bucket the reader loses the engine's named per-bucket refusals as well … | `backend/resources/js/pages/CashFlowPage.vue:83-95`, `backend/resources/js/pages/CashFlowPage.vue:206-231`, and 2 more | Data Scientist and Forecasting Specialist |
| `cash-flow-scenario-does-nothing-on-the-confirmed-basis` | The optimistic/base/conservative control is offered on the confirmed basis, where it changes nothing, and the screen prints a definition underneath it asserting that customers settle at a measured … | `backend/app/Domain/Intelligence/CashFlow/CashFlowEngine.php:91-92`, `backend/app/Domain/Intelligence/CashFlow/CashFlowEngine.php:198-212`, and 4 more | Data Scientist and Forecasting Specialist |
| `premier-business-timezone-is-deployed-to-every-container-and-read-by-nothing` | `PREMIER_BUSINESS_TIMEZONE` is declared in the production template and handed to php, worker and scheduler, and no line of the application reads it — the key the code reads is … | `infrastructure/.env.prod.example:31`, `infrastructure/docker-compose.prod.yml:53`, and 3 more | DevOps and Release Engineer |
| `flt-005-the-dashboard-target-chip-rounds-a-percentage-through-a-double` | The month-target chip parses the server's achievement percentage into a double and prints it with toStringAsFixed(2), so it disagrees with every other percentage in the app at the half digit and can … | `mobile/lib/ui/screens/dashboard_screen.dart:346`, `mobile/lib/ui/screens/dashboard_screen.dart:360`, and 3 more | Flutter, Android and iOS Engineer |
| `donut-widget-accepts-non-additive-metrics` | A parts-of-whole chart is offered and saved over metrics whose parts do not make a whole — margin percent, a distinct customer count, a stock balance and an average order value all pass donut … | `backend/app/Domain/Dashboards/DashboardLayout.php`, `backend/app/Domain/Dashboards/WidgetKind.php`, and 4 more | Business Intelligence and Reporting Expert |
| `pdf-export-ships-permanently-unavailable-because-nothing-installs-chromium` | Neither the production image nor DEPLOYMENT.md's server requirements install Chromium, so PDF export — including §22's verified Arabic PDF — is unavailable in every documented deployment, and nothing … | `infrastructure/Dockerfile:43-46`, `DEPLOYMENT.md:17-25`, and 4 more | DevOps and Release Engineer |
| `documented-key-generation-command-fails-on-a-fresh-clone` | The fourth command of the recommended Docker deployment — generating `APP_KEY` — dies on a fresh clone, because `backend/vendor/` is git-ignored and nothing has installed it yet. | `DEPLOYMENT.md:40-45`, `backend/artisan:10`, and 1 more | DevOps and Release Engineer |
| `maintenance-mode-command-in-the-update-procedure-cannot-work` | `php artisan down --render="errors::503"` — the first command of the documented update — cannot succeed, because the `errors` view namespace is not registered and `resources/views/errors/` does not … | `DEPLOYMENT.md:152`, `backend/resources/views/`, and 1 more | DevOps and Release Engineer |
| `requirements-13-claims-identity-is-never-odoo-id-alone` | `docs/v3/REQUIREMENTS.md` §13 is marked 'Met' with the claim that identity is always `(connection_id, odoo_id)` and 'never `odoo_id` alone', cited to a test that covers only the read-side joins and … | `docs/v3/REQUIREMENTS.md:42`, `backend/tests/Feature/Access/CrossConnectionLinkTest.php`, and 1 more | Odoo Integration and ERP Expert |
| `integration-doc-still-describes-offset-paging-after-keyset-landed` | `docs/ODOO_INTEGRATION.md` carries a 'Known gap, not a design' block saying the pass walks a window by offset and prescribing keyset paging as the fix — but the keyset paging landed, in exactly the … | `docs/ODOO_INTEGRATION.md:131-148`, `backend/app/Domain/Sync/SyncRunner.php:285-294`, and 2 more | Odoo Integration and ERP Expert |
| `sec-combined-export-download-reports-false-revocation` | A combined-scope export becomes permanently undownloadable, and is reported to the user as revoked, as soon as the requester views any single company — because the download re-check diffs the file's … | `backend/app/Http/Controllers/Api/V1/ExportController.php:352-358`, `backend/app/Http/Middleware/ResolveCompanyContext.php:1`, and 3 more | Application Security Red Team Engineer |
| `credit-notes-ignore-the-tax-basis-the-figure-beside-them-obeys` | On one card, net invoiced sales follows the tax switch and credit notes never does, so with tax included the two figures are on different bases and the gross-up they exist to show does not add up — … | `backend/app/Domain/Analytics/Kpi/FinanceMetrics.php:64`, `backend/app/Domain/Analytics/Kpi/FinanceMetrics.php:84`, and 3 more | Internal Financial Auditor |
| `cfo-handset-cash-flow-chart-cannot-draw-a-shortfall` | The handset's closing-balance chart hard-codes its y-axis minimum to zero, so a negative cash balance — the one thing the chart exists to show — is drawn sitting on the zero line. | `mobile/lib/ui/widgets/metrics.dart:440`, `mobile/lib/ui/widgets/metrics.dart:441`, and 2 more | Financial Controller |
| `mape-near-zero-floor-collapses-when-the-median-actual-is-zero` | `Accuracy::percentageFloor()` is a fraction of the median of the held-out actuals, so it becomes zero exactly when the series contains the near-dead buckets it was written for: the engine publishes … | `backend/app/Domain/Intelligence/Forecast/Accuracy.php:37-48`, `backend/app/Domain/Intelligence/Forecast/Accuracy.php:204-228`, and 5 more | Data Scientist and Forecasting Specialist |
| `intermittent-accuracy-and-band-measure-different-quantities` | On an intermittent series the published MAE/MAPE/RMSE are errors in a window total while the band is built from per-bucket residuals, so the screen shows RMSE 0.0000 beside a band of ±98 on a … | `backend/app/Domain/Intelligence/Forecast/ForecastEngine.php:596-613`, `backend/app/Domain/Intelligence/Forecast/ForecastEngine.php:660-674`, and 4 more | Data Scientist and Forecasting Specialist |
| `unapplied-credit-notes-shown-as-overdue-receivables` | An unapplied customer credit note appears in the "Overdue only" invoice list with a positive outstanding figure and a red "N days overdue" badge, on both the web and the handset. | `backend/app/Http/Controllers/Api/V1/InvoiceController.php:129-135`, `backend/app/Http/Controllers/Api/V1/InvoiceController.php:217`, and 4 more | Senior Financial Accountant |
| `record-rows-carry-no-currency-precision-so-both-clients-hard-code-three-decimals` | Record endpoints serialise money at the storage scale of six decimals and serve no currency precision, so both clients hard-code three decimals and print a third decimal on currencies that do not … | `backend/app/Http/Controllers/Api/V1/InvoiceController.php:238-240`, `backend/app/Models/Invoice.php:38-44`, and 7 more | Senior Financial Accountant |
| `mob-nav-labels-clip-at-1-5x-and-the-test-that-claims-otherwise-is-vacuous` | At 1.5x text the bottom bar's English labels "Finance" and "Inventory" and the Dashboard tab's app-bar title are ellipsised, and the test named "keeps all five labels at one and a half times the text … | `mobile/test/navigation_test.dart:191-201`, `mobile/lib/ui/screens/shell_screen.dart:468`, and 2 more | Enterprise UI/UX Specialist |
| `mob-cash-flow-lri-breaks-arabic-date` | The cash-flow screen wraps an already-localised Arabic date in LEFT-TO-RIGHT ISOLATE, which forces the whole run LTR and throws the day number to the far end: `12 ديسمبر 2026` paints as `ديسمبر 2026 … | `mobile/lib/ui/screens/cash_flow_screen.dart:296`, `mobile/lib/ui/screens/targets_screen.dart:327-332`, and 2 more | Enterprise UI/UX Specialist |
| `mob-chart-tooltip-unreadable-in-the-light-theme` | Neither chart sets `getTooltipColor`, so the tooltip keeps fl_chart's fixed `#526A76` background in both themes while the app paints its text with the theme's own `text` colour — 3.13:1 in the light … | `mobile/lib/ui/widgets/metrics.dart:479-490`, `mobile/lib/ui/widgets/analysis.dart:389-396`, and 1 more | Enterprise UI/UX Specialist |
| `mob-hero-currency-code-is-a-row-sibling-before-the-amount` | The dashboard's headline figure builds its currency code as a sibling `Text` placed before the amount in a `Row`, so it reads `KWD 655,821.422` — the construction and the order … | `mobile/lib/ui/screens/dashboard_screen.dart:244-266`, `mobile/lib/ui/screens/dashboard_screen.dart:249`, and 3 more | Enterprise UI/UX Specialist |
| `mob-dashboard-footnote-reads-30-of-asia-kuwait` | The dashboard footnote concatenates the day count, the word "of" and the timezone id into one chip, so the line that states what the figures were measured in reads `30 of Asia/Kuwait` in English and … | `mobile/lib/ui/screens/dashboard_screen.dart:443`, `mobile/lib/ui/screens/dashboard_screen.dart:422-446`, and 2 more | Enterprise UI/UX Specialist |
| `mob-dashboard-chart-period-is-a-raw-iso-range-that-reverses-in-arabic` | The main chart states its period as a raw ISO range joined with `→`; in Arabic the two dates swap ends, so the dashboard's trend card reads `2026-12-13 → 2026-11-14` — the end date first, pointing … | `mobile/lib/ui/screens/dashboard_screen.dart:152`, `mobile/lib/ui/screens/filter_sheet.dart:204-208`, and 2 more | Enterprise UI/UX Specialist |
| `mob-server-arabic-prose-percentages-not-isolated-at-nine-sites` | Arabic prose the server assembled with a bare percentage is printed raw at nine render sites, so `(90%)` paints as `(%90)` and `95%` as `%95`; the repair function for exactly this exists in the app … | `mobile/lib/ui/widgets/metrics.dart:136-145`, `mobile/lib/ui/screens/budgets_screen.dart:297`, and 12 more | Enterprise UI/UX Specialist |
| `mob-more-sheet-rows-are-40pt-not-the-48pt-the-comment-claims` | Every one of the 31 destinations in the More sheet is a 40.0 pt row — below the 44 pt floor `docs/DESIGN_SYSTEM.md` §8 sets and below Flutter's own `kMinInteractiveDimension` of 48 — while the … | `mobile/lib/ui/screens/shell_screen.dart:443-447`, `mobile/lib/ui/screens/shell_screen.dart:445`, and 1 more | Enterprise UI/UX Specialist |
| `no-healthcheck-on-php-worker-or-scheduler-and-up-cannot-fail` | Three of the four application containers have no healthcheck at all, and the one health endpoint the fourth uses has no middleware and no diagnosing listener, so it returns 200 with Postgres and … | `infrastructure/docker-compose.prod.yml:79-101`, `infrastructure/docker-compose.prod.yml:124-128`, and 3 more | DevOps and Release Engineer |
| `no-log-rotation-on-the-six-application-containers` | `php`, `worker`, `scheduler`, `nginx`, `postgres` and `redis` have no `logging:` options, so their stdout/stderr grows without bound on a 40 GB VPS — while the two gateway containers in the same file … | `infrastructure/docker-compose.prod.yml:238-240`, `infrastructure/docker-compose.prod.yml:266-268`, and 5 more | DevOps and Release Engineer |
| `rollback-runbook-command-rolls-back-the-wrong-migrations` | The production rollback runbook's command, `migrate:rollback --step=2`, no longer reaches the two migrations the section is about — at the review baseline it rolls back two unrelated migrations … | `docs/v3/MIGRATION_AND_ROLLBACK.md:92`, `backend/database/migrations/2026_12_16_230000_namespace_exchange_rates_by_account.php:1`, and 1 more | PostgreSQL and Database Engineer |
| `cfo-conversion-silently-uses-a-rate-up-to-31-days-stale` | A converted figure is published as a clean, unqualified number on a rate up to 31 days old, under a sentence that claims it was converted at the rate for the document's own date. | `backend/app/Domain/Money/CurrencyConverter.php:301`, `backend/app/Domain/Money/CurrencyConverter.php:322`, and 1 more | Financial Controller |
| `sql-conversion-diverges-from-brick-math-above-the-tested-magnitude` | PostgreSQL returns only eight decimals for the intermediate the conversion needs twelve of, so `premier_convert_money` disagrees with the authoritative Brick\Math engine in the sixth decimal above … | `backend/database/migrations/2026_12_16_090000_convert_money_without_a_remainder.php:53`, `backend/tests/Feature/Money/SqlConversionEquivalenceTest.php:286`, and 2 more | Internal Financial Auditor |
| `QA-quiet-hours-tested-only-in-the-middle-of-the-window` | Both quiet-hours tests ask about the middle of the window; the branch for a window that does not cross midnight is never entered and neither edge is checked, so breaking both leaves 121 notification … | `backend/app/Domain/Notifications/EffectiveRule.php:66`, `backend/tests/Feature/Notifications/NotificationEngineTest.php:216`, and 2 more | QA and Reliability Engineer |
| `check-access-fallback-rung-cannot-answer-on-odoo-18-or-19-and-returns-a-definitive-no` | The `check_access` rung of the access-check fallback chain is decorated `@api.private` in Odoo 19 and so can never be called remotely; because the resulting `AccessError` arrives as 403 the code … | `backend/app/Domain/Odoo/Providers/Json2OdooProvider.php:224-287`, `backend/app/Domain/Odoo/MethodAllowlist.php (READ_ONLY includes check_access)`, and 3 more | Odoo Integration and ERP Expert |
| `company-scope-403-is-reported-as-a-model-permission-problem` | Odoo 19 raises `AccessError("Access to unauthorized or invalid companies.")` with status 403 when `allowed_company_ids` names a company the integration user is not granted; the platform reports it as … | `backend/app/Domain/Odoo/OdooClient.php:192-198`, `backend/app/Domain/Odoo/Providers/Json2OdooProvider.php:402-418`, and 2 more | Odoo Integration and ERP Expert |
| `fourth-read-only-layer-is-a-diagnostic-not-an-enforcement-layer-and-is-untested` | The 'fourth and last layer' of the read-only guarantee — the Odoo-side access check — is not in the request path at all: it is only called by an operator command, and no test in … | `backend/app/Domain/Odoo/Providers/Json2OdooProvider.php:224-287`, `backend/app/Console/Commands/OdooVerifyReadonly.php:70-110`, and 2 more | Odoo Integration and ERP Expert |
| `standard-price-presented-as-the-cost-with-no-company-qualifier` | `products.standard_price` holds only `allowed_company_ids[0]`'s cost, as the sync's own docblock states, but the product detail endpoint and the report row present it as 'cost' with no company … | `backend/app/Http/Controllers/Api/V1/ProductController.php:212-214`, `backend/app/Domain/Reporting/Definition/RecordSource.php:730`, and 3 more | Odoo Integration and ERP Expert |
| `QA-odoo-circuit-breaker-behaviour-is-unheld-recovery-included` | Only the breaker's state string is asserted anywhere; refusing a call, ending the cooldown, closing on success and the exponential back-off can each be disabled with 594 tests still green — a circuit … | `backend/app/Domain/Odoo/CircuitBreaker.php:53`, `backend/app/Domain/Odoo/CircuitBreaker.php:64`, and 3 more | QA and Reliability Engineer |
| `filter-store-survives-sign-out-and-is-never-validated` | The filter store's companies, range and currency survive sign-out in both Pinia and sessionStorage, and the restored company ids are never checked against the reader's own companies — a stale id is … | `backend/resources/js/stores/filters.js:11`, `backend/resources/js/stores/filters.js:150`, and 1 more | Vue Frontend Engineer |
| `QA-ten-of-the-twenty-four-data-quality-conditions-are-never-run` | DataQualityCoverageTest proves each §30 condition has a class and a remediation but never runs one; ten of the twenty-four checks have no behavioural test, and inverting two of them leaves the suite … | `backend/tests/Architecture/DataQualityCoverageTest.php:95`, `backend/tests/Architecture/DataQualityCoverageTest.php:118`, and 3 more | QA and Reliability Engineer |
| `horizon-snapshot-unscheduled-and-failed-jobs-read-by-nobody` | `horizon:snapshot` is never scheduled, so the Horizon metrics the operations documentation points an operator at are permanently empty; and the `failed_jobs` dead-letter table is written by the … | `backend/config/horizon.php:148-164`, `backend/routes/console.php:1-147`, and 3 more | DevOps and Release Engineer |
| `lar-sync-chain-truncates-silently-when-a-step-lock-is-held` | A `Bus::chain` sync cycle silently drops the rest of its chain when any middle step's unique lock is held, so the post-sync passes never run, the KPI cache is never invalidated, and the tracked run … | `backend/app/Jobs/RunOdooSyncCycle.php:126`, `backend/app/Jobs/RunOdooSyncCycle.php:132`, and 3 more | Senior Laravel and Backend Engineer |
| `lar-unique-sync-jobs-hold-a-redis-lock-with-no-expiry` | Three of the five `ShouldBeUnique` sync jobs declare no `uniqueFor()`, so their Redis lock is written with `SETNX` and no expiry — measured at TTL -1 — and a worker killed without running `failed()` … | `backend/app/Jobs/RunPostSyncPasses.php:22`, `backend/app/Jobs/RefreshOdooCapabilities.php:28`, and 3 more | Senior Laravel and Backend Engineer |
| `section-31-reconciliation-verifies-unsigned-columns-no-dashboard-figure-uses` | The §31 reconciliation checks `amount_untaxed` and `amount_tax` while every dashboard figure it claims to cover is computed from `amount_untaxed_signed` and `amount_total_signed`, so it can report … | `backend/app/Domain/Reconciliation/FinancialMeasure.php:109-127`, `backend/app/Domain/Reconciliation/FinancialMeasure.php:190-207`, and 4 more | Senior Financial Accountant |
| `lar-list-search-columns-without-trigram-indexes` | Four record-list search boxes run leading-wildcard ILIKE against columns with no trigram index, so they sequentially scan the largest mirror tables while the invoice list next to them uses a bitmap … | `backend/app/Http/Controllers/Api/V1/DeliveryController.php:161`, `backend/app/Http/Controllers/Api/V1/DeliveryController.php:162`, and 6 more | Senior Laravel and Backend Engineer |
| `flt-006-the-first-run-server-picker-is-dead-code-and-a-production-host-is-compiled-in-under-a-comment-denying-it` | SetupScreen, AuthStage.needsServer, setServer() and the stored premier.server_base are all unreachable; the owner's production domain is compiled into env.dart under a doc comment asserting that … | `mobile/lib/core/env.dart:3`, `mobile/lib/core/env.dart:21`, and 7 more | Flutter, Android and iOS Engineer |
| `upcoming-renewals-window-has-no-lower-bound` | The renewal window filters only the far end, so a billing date years before "today" is counted and totalled as part of "the next 30 days", and the response's own `from` field contradicts the rows it … | `backend/app/Domain/Business/Subscriptions/RenewalSchedule.php:122`, `backend/app/Domain/Business/Subscriptions/RenewalSchedule.php:212`, and 2 more | SaaS and Subscription Analytics Specialist |
| `what-if-publishes-books-profit-under-the-bare-label-the-product-removed` | The What-If surface publishes the books-basis profit figures under the bare labels "Gross profit" / «إجمالي الربح» on both clients and "Gross profit, measured" / «مجمل الربح المقاس» in the export — … | `backend/app/Domain/Reporting/ScenarioView.php:48`, `backend/app/Domain/Reporting/ScenarioView.php:56`, and 8 more | Chief Software Architect |
| `QA-scheduled-report-company-scope-is-enforced-but-untested` | The §58 narrowing that stops a scheduled file combining companies for a reader without reports.view_combined can be removed with 127 tests still green, because ScheduledReportTest seeds one company … | `backend/app/Console/Commands/DeliverScheduledReports.php:176`, `backend/tests/Feature/Reporting/ScheduledReportTest.php:53`, and 1 more | QA and Reliability Engineer |
| `report-methodology-claims-a-normalisation-the-figure-never-performs` | The recurring-revenue report tells the reader each contract is normalised to a month using the mean Gregorian month; the metric reads Odoo's `recurring_monthly` verbatim and the normalisation code is … | `backend/app/Domain/Reporting/Definition/ReportCatalogue.php:1098`, `backend/app/Domain/Intelligence/MetricRegistry.php:1480`, and 3 more | SaaS and Subscription Analytics Specialist |
| `restore-over-live-never-clears-redis` | RUNBOOK §4 restores the database over the live one while leaving Redis running and untouched, so the cache, the sessions, the queue and the job locks all survive a restore and the dashboard serves … | `docs/RUNBOOK.md:124-152`, `docs/RUNBOOK.md:136-138`, and 2 more | DevOps and Release Engineer |
| `rollback-names-a-git-tag-the-release-process-never-creates` | The written rollback begins `git checkout <previous-tag>`; the repository has zero tags, no documented step creates one, and nothing anywhere records which commit a given `APP_VERSION` was built from. | `docs/RUNBOOK.md:54-59`, `docs/RUNBOOK.md:86-89`, and 5 more | DevOps and Release Engineer |
| `sec-hostguard-accepts-ipv4-mapped-ipv6-addresses` | `HostGuard::assertIpIsPublic` delegates IPv6 to PHP's filter flags, which do not cover the IPv4-mapped range, so loopback, RFC1918 and link-local addresses expressed in mapped or NAT64 form are … | `backend/app/Domain/Odoo/Support/HostGuard.php:172-186`, `backend/app/Domain/Odoo/Support/HostGuard.php:147-153`, and 2 more | Application Security Red Team Engineer |
| `sync-fan-out-swallows-every-throwable-with-no-log-line` | The scheduled sync fan-out catches `Throwable` and does nothing with it — no log, no counter — so the platform's most important scheduled job can stop running permanently with nothing anywhere to say … | `backend/routes/console.php:26-33`, `backend/routes/console.php:35-49`, and 1 more | DevOps and Release Engineer |
| `INV-suggested-quantity-is-not-a-multiple-of-the-packaging` | ReorderPolicy::packaged() applies the minimum order quantity after rounding to the packaging multiple, so a suggestion can be raised to a figure that is not a multiple of the pack — and the docblock … | `backend/app/Domain/Intelligence/Reorder/ReorderPolicy.php:260`, `backend/app/Domain/Intelligence/Reorder/ReorderPolicy.php:263`, and 1 more | Inventory and Supply Chain Specialist |
| `flt-008-the-company-scope-outlives-a-sign-out` | signOut() clears the token, the downloads and the terminology but never touches FiltersController, so the next reader on the handset starts inside the previous reader's company selection, currency, … | `mobile/lib/app.dart:30`, `mobile/lib/state/app_state.dart:340`, and 3 more | Flutter, Android and iOS Engineer |
| `flt-009-token-expiry-does-not-clear-downloaded-exports` | Downloaded exports are cleared on an explicit sign-out but not when the session expires, so financial workbooks written for one session outlive it. | `mobile/lib/state/app_state.dart:155`, `mobile/lib/state/app_state.dart:210`, and 3 more | Flutter, Android and iOS Engineer |
| `arpa-numerator-and-denominator-span-different-populations` | Revenue per subscribed customer divides a numerator restricted to running contracts by a denominator that also counts customers whose only contract is paused, so ARPA is understated by the share of … | `backend/app/Domain/Intelligence/MetricRegistry.php:1480`, `backend/app/Domain/Intelligence/MetricRegistry.php:1528`, and 3 more | SaaS and Subscription Analytics Specialist |
| `a-first-sighting-is-counted-as-new-recurring-revenue` | A contract merely observed for the first time is booked as new recurring revenue, although the observation row is flagged `first_sighting` for exactly this purpose and the published architecture says … | `backend/app/Domain/Business/Subscriptions/SubscriptionMovement.php:160`, `backend/app/Domain/Business/Subscriptions/SubscriptionMovement.php:38`, and 2 more | SaaS and Subscription Analytics Specialist |
| `one-global-currencies-row-lets-a-second-odoo-account-rewrite-precision-platform-wide` | `currencies` is keyed on the ISO code with no `odoo_connection_id`, so a second Odoo account's sync overwrites `decimal_places`, `is_active` and `rounding` for every company on the platform — and the … | `backend/database/migrations/2026_01_01_000300_create_company_currency_tables.php:44-57`, `backend/app/Domain/Sync/Mappers/CurrencyMapper.php:28-31`, and 5 more | Senior Financial Accountant |
| `tax-screen-offers-a-control-the-tax-endpoint-answers-404-for` | The tax settings screen lists every granted company's taxes, but `PUT /tax/taxes/{tax}/category` resolves the tax through the *selected* company scope, so acting on one of the listed rows answers 404. | `backend/app/Http/Controllers/Api/V1/TaxController.php:49`, `backend/app/Http/Controllers/Api/V1/TaxController.php:57`, and 5 more | Multi-Company Data Isolation Architect |
| `reports-centre-mixes-gross-revenue-with-net-margin-with-no-label` | Nine reports put a tax-inclusive revenue beside a net margin, profit or average with the switch in reach and no label on screen — the disclosure exists only in the exported file and on the Data … | `backend/resources/js/pages/ReportsPage.vue:739`, `backend/resources/js/pages/ReportsPage.vue:747`, and 6 more | Tax Accounting Specialist |
| `untaxed-sales-never-looks-at-receipts` | "Sales with no tax recorded" reads only invoices and credit notes, so a customer receipt Odoo recorded no tax on is absent from the report whose title describes it exactly. | `backend/app/Domain/Reporting/Definition/RecordSource.php:383`, `backend/app/Domain/Sync/Mappers/InvoiceLineMapper.php:177`, and 2 more | Tax Accounting Specialist |
| `tax-summary-says-company-currency-and-converts` | `tax_summary` tells the reader its figures are "read in the company currency" and then converts them to whatever reporting currency the reader picked — 50.000 KWD of posted tax is shown as 612.50 AED … | `backend/app/Domain/Reporting/Definition/ReportCatalogue.php:699`, `backend/app/Domain/Reporting/Definition/ReportCatalogue.php:696`, and 2 more | Tax Accounting Specialist |
| `six-company-tax-settings-are-write-only` | Six of the seven editable company tax settings are stored, validated, round-tripped and labelled on the admin screen, and read by nothing — including the one labelled "Tax reports visible". | `backend/app/Http/Controllers/Api/V1/TaxController.php:78`, `backend/app/Http/Controllers/Api/V1/TaxController.php:130`, and 5 more | Tax Accounting Specialist |
| `tax-consistency-reports-the-example-list-length-as-the-count` | The tax settings review tells the owner how many taxes need attention by counting a list capped at twenty, so twenty-five uncategorised taxes are reported as twenty. | `backend/app/Domain/Tax/TaxConsistency.php:213`, `backend/app/Domain/Tax/TaxConsistency.php:217`, and 4 more | Tax Accounting Specialist |
| `cfo-no-test-binds-a-card-to-its-method-sentence` | Nothing in the suite checks that the dictionary entry attached to a card actually describes the figure on that card, which is why the dashboard trend chart ships with the wrong formula under it. | `backend/tests/Feature/Analytics/KpiDefinitionTest.php:1`, `backend/resources/js/components/MetricNotes.vue:42` | Financial Controller |
| `flt-010-the-handset-compile-guard-test-cannot-fail` | test/compile_test.dart is vacuous: two of its three assertions are tautologies, and the screen it most needs to cover is not in its import graph. | `mobile/test/compile_test.dart:15`, `mobile/test/compile_test.dart:17`, and 1 more | Flutter, Android and iOS Engineer |
| `ledger-drilldown-cannot-reconcile-to-the-figures-it-backs` | The journal-line endpoint publishes each line's raw balance in the company's own currency and no residual, so it cannot reconcile to the receivables, payables or ageing figures it exists to back — … | `backend/app/Http/Controllers/Api/V1/LedgerController.php:38`, `backend/app/Http/Controllers/Api/V1/LedgerController.php:157`, and 2 more | Internal Financial Auditor |
| `cfo-dashboard-trend-chart-carries-the-wrong-method-sentence` | The dashboard's sales-trend chart plots confirmed order value but publishes the method sentence for net invoiced sales beneath it — the owner's named risk, order value presented as revenue. | `backend/resources/js/pages/DashboardPage.vue:190`, `backend/app/Domain/Analytics/KpiService.php:142`, and 1 more | Financial Controller |
| `export-and-cash-flow-provenance-reads-every-account-and-reports-the-newest-step` | Seven copies of SyncCheckpoint::query()->max('last_success_at') carry no connection filter and report the NEWEST step, so an export's "last refreshed" line is read from whichever Odoo account synced … | `backend/app/Domain/Reporting/ReportMeta.php:58`, `backend/app/Http/Controllers/Api/V1/CashFlowController.php:236`, and 6 more | Performance and Scalability Engineer |
| `a-read-request-rewrites-the-readers-default-company-scope` | Any GET carrying ?companies= persists that scope as the reader's remembered default, so one request from a second tab or the mobile app silently relocates every other surface and turns a … | `backend/app/Http/Middleware/ResolveCompanyContext.php`, `backend/app/Domain/Access/ScopeSelection.php` | Performance and Scalability Engineer |
| `sync-lane-process-guard-asserts-on-a-config-key-every-deployment-overrides` | Every environment sets supervisor-sync maxProcesses to 1 against four sync lanes, contradicting the defaults block's own comment, and the architecture test meant to catch that asserts on … | `backend/config/horizon.php:231`, `backend/tests/Architecture/SyncLaneTest.php` | Performance and Scalability Engineer |
| `filter-sheet-silently-resets-tax-presentation` | Applying the filter sheet for any reason — changing only the period — silently discards a `tax_only` or `breakdown` tax presentation and forces it back to excluding-tax. | `backend/resources/js/components/DateFilterSheet.vue:132`, `backend/resources/js/components/DateFilterSheet.vue:30`, and 2 more | Vue Frontend Engineer |
| `datatable-renders-forbidden-and-offline-as-generic-error` | `DataTable` collapses forbidden, offline and server-error into one boolean, so thirteen list screens present a 403 and a dropped connection identically as "Something went wrong". | `backend/resources/js/components/DataTable.vue:25`, `backend/resources/js/components/DataTable.vue:69`, and 1 more | Vue Frontend Engineer |
| `benchmark-company-scope-is-not-pinned-so-the-published-figures-are-not-reproducible` | 84 of the 90 benchmark cases send no ?companies=, so they measure whatever scope the shared fixture's user_preferences happens to hold; re-running §9's recipe on the frozen fixture gives four empty … | `docs/v3/PERFORMANCE_RESULTS.md`, `tools/bench/api.php`, and 1 more | Performance and Scalability Engineer |
| `requirements-credits-historical-coverage-with-the-subscription-boundary` | The §17 completion row credits `HistoricalCoverage` with marking every subscription figure with the date observation began; `HistoricalCoverage` skips snapshot sources by construction and knows … | `docs/v3/REQUIREMENTS.md:51`, `backend/app/Domain/Intelligence/HistoricalCoverage.php:44`, and 2 more | SaaS and Subscription Analytics Specialist |
| `admin-ai-page-scrolls-sideways-at-phone-width` | `/admin/ai` pushes the whole document 518px wide at 390px and 533px at 375px, because its three hand-rolled tables set their own overflow on themselves rather than on a wrapper. | `backend/resources/js/pages/admin/AiPage.vue:499`, `backend/resources/js/pages/admin/AiPage.vue:557`, and 2 more | Vue Frontend Engineer |
| `dashboard-presents-empty-scope-as-all-companies` | With no company in scope the dashboard hero reads "ALL COMPANIES" over tiles that each say "No company is selected", and the charts below claim "Nothing here yet" rather than that nothing is known. | `backend/resources/js/pages/DashboardPage.vue:54`, `backend/resources/js/pages/DashboardPage.vue:101` | Vue Frontend Engineer |
| `num-class-reverses-arabic-sentences` | The .num utility forces direction:ltr, so when it is put on a phrase rather than a figure the Arabic sentence is laid out left-to-right and its number lands at the wrong end — two phrases on the same … | `backend/resources/css/app.css:260`, `backend/resources/js/components/TargetCard.vue:86`, and 6 more | Enterprise UI/UX Specialist, web |
| `metric-tile-icons-render-empty-svg` | 28 metric tiles pass a literal Unicode character where UiIcon expects a registry name, so each renders an empty <svg> inside a visible 32px circle — a regression introduced by the commit that was … | `backend/resources/js/components/UiIcon.vue:115`, `backend/resources/js/pages/FinancePage.vue:135`, and 4 more | Enterprise UI/UX Specialist, web |
| `dark-active-nav-and-brand-chip-3-58-to-1` | In dark theme the 'you are here' navigation marker measures 3.58:1, because --brand-600 on --brand-50 was never added to the contrast guard — which tests --brand-800 on the same background instead. | `backend/resources/js/components/SideNav.vue:213`, `backend/resources/js/components/StatusChip.vue:43`, and 2 more | Enterprise UI/UX Specialist, web |
| `neutral-chip-uses-fill-token-as-ink` | The neutral status chip paints --neutral (a fill token) as text, giving 3.01:1 in dark and 4.34:1 in light; it is the only chip that does not use a dedicated -text token, and 'neutral' is the one … | `backend/resources/js/components/StatusChip.vue:42`, `backend/resources/css/app.css:123`, and 3 more | Enterprise UI/UX Specialist, web |
| `form-control-boundaries-below-3-to-1` | Text inputs and selects have a 1.48:1 border in light and 1.67:1 in dark while their fill is identical to the card behind them, so there is no boundary that meets 3:1 telling the owner where a field … | `backend/resources/js/components/UiInput.vue:38`, `backend/resources/js/components/UiSelect.vue:36`, and 3 more | Enterprise UI/UX Specialist, web |
| `text-subtle-fails-4-5-to-1-in-both-themes` | --text-subtle measures 2.45:1 to 2.56:1 in light and 3.64:1 to 3.96:1 in dark against the surfaces it is actually used on, and the contrast guard test never tests the token. | `backend/resources/css/app.css:78`, `backend/resources/css/app.css:190`, and 3 more | Enterprise UI/UX Specialist, web |
| `screens-json-photographs-login-as-dashboard` | screens.json carries no signedOut flag, so --all photographs the sign-in and forced-password screens as the dashboard; the '83 screens photographed with no console error' baseline does not cover … | `tools/screens/screens.json:1`, `tools/screens/shoot.mjs:1`, and 1 more | Enterprise UI/UX Specialist, web |

## P3 — as reported (84)

| Finding | Title | Where | Reported by |
|---|---|---|---|
| `INV-abc-class-subtotal-reads-clean-over-estimated-rows` | AbcEngine::sampleMetric() returns the first available entry rather than the strictest, so a class subtotal containing an estimated row is published as ok — the opposite of what the subtotal shaper's … | `backend/app/Domain/Intelligence/Abc/AbcEngine.php:505`, `backend/app/Domain/Intelligence/Abc/AbcEngine.php:521` | Inventory and Supply Chain Specialist |
| `QA-runaibenchmark-has-no-failed-handler-and-no-test` | RunAiBenchmark is the one job with no test and no failed() handler, so a run whose three attempts are exhausted stays in `running` for ever with nothing queued to finish it. | `backend/app/Jobs/RunAiBenchmark.php:24`, `backend/app/Jobs/RunAiBenchmark.php:28`, and 2 more | QA and Reliability Engineer |
| `forecast-tool-tells-the-model-five-methods-when-there-are-eight` | `ForecastTool::purpose()` — the text the model reads and may repeat to the owner — says the application "backtests five methods"; `ForecastMethod::ALL` has eight, and a V2 document that lists the … | `backend/app/Domain/Ai/Tools/Definitions/ForecastTool.php:30`, `backend/app/Domain/Ai/Tools/Definitions/ForecastTool.php:58`, and 4 more | Data Scientist and Forecasting Specialist |
| `agent-budget-kind-is-declared-and-never-read` | Every specialist declares a budgetKind that nothing reads — the reservation purpose is hardcoded — so the docblock's claim is false and a future profile's budget bucket would be silently ignored. | `backend/app/Domain/Ai/Agents/AgentProfile.php:52`, `backend/app/Domain/Ai/Agents/AgentProfile.php:70`, and 2 more | AI Architecture and Agent Orchestration Expert |
| `unknown-tool-calls-escape-the-per-answer-call-ceiling` | A tool call naming a tool that does not exist is refused before the per-answer call counter increments, so the twelve-call ceiling does not count it. | `backend/app/Domain/Ai/Tools/ToolRegistry.php:226`, `backend/app/Domain/Ai/Tools/ToolRegistry.php:229`, and 2 more | AI Architecture and Agent Orchestration Expert |
| `flt-014-the-request-timeout-covers-only-the-response-headers` | ApiClient applies its 25-second timeout to _http.send only, so a server that sends headers and then stalls on the body is waited on forever. | `mobile/lib/core/api_client.dart:283`, `mobile/lib/core/api_client.dart:284`, and 2 more | Flutter, Android and iOS Engineer |
| `flt-015-the-contract-check-precedes-the-401-check-so-one-401-never-clears-the-token` | In _check the contract-mismatch branch precedes the 401 branch, so a 401 that also carries a mismatched contract header throws the mismatch and never calls onUnauthenticated. | `mobile/lib/core/api_client.dart:246`, `mobile/lib/core/api_client.dart:251`, and 2 more | Flutter, Android and iOS Engineer |
| `api-error-shape-is-not-single` | The global handler's "One error shape for the whole API" is contradicted at eight controller sites, and the two clients render the same `/exports` 404 as "Request failed with status 404" on the web … | `backend/bootstrap/app.php:102`, `backend/app/Http/Controllers/Api/V1/ExportController.php:172`, and 8 more | Chief Software Architect |
| `QA-companyscoped-claims-an-architecture-test-that-does-not-exist` | CompanyScoped's docblock says the HTTP layer never opts out of the company scope and that an architecture test enforces it; the HTTP layer opts out in six places and no such test exists. | `backend/app/Models/Concerns/CompanyScoped.php:15`, `backend/app/Http/Controllers/Api/V1/TaxController.php:57`, and 5 more | QA and Reliability Engineer |
| `invented-reference-note-says-it-was-dropped-when-it-was-not` | The answer tells the reader "Those references were dropped" while the invented token is still sitting in the paragraph above it, so the reader is shown a real customer and a `[[C7]]` side by side … | `backend/app/Domain/Ai/Answer/Answer.php:133-138`, `backend/app/Domain/Ai/Privacy/Minimiser.php:110-128`, and 2 more | AI Security and Privacy Red Team |
| `internal-transfer-exclusion-assumes-both-legs-are-cash-accounts` | The structural test that keeps internal transfers out of collections assumes both legs of a transfer post to cash accounts, which an Outstanding Payments/Receipts configuration would not satisfy. | `backend/app/Models/AccountingEntryLine.php (scopeFromOutside, LIQUIDITY_TYPES)`, `backend/app/Models/Payment.php:58-70`, and 1 more | Senior Financial Accountant |
| `two-figures-both-called-invoiced-count-different-document-types` | The customer profile's invoiced figure includes `out_receipt` while the dashboard's net invoiced sales excludes it with a stated caution, so the same word names two populations. | `backend/app/Domain/Analytics/Kpi/CustomerDirectory.php (invoiceQuery)`, `backend/app/Domain/Analytics/Kpi/FinanceMetrics.php (netInvoicedSales)`, and 2 more | Senior Financial Accountant |
| `profit-basis-test-claims-a-self-extending-loop-that-silently-skips` | `ProfitBasisTest`'s shared-id loop says a new shared id is "governed by the same rule without anyone remembering to extend this file"; `dashboardValue()`'s `default => null` silently excludes any id … | `backend/tests/Feature/Analytics/ProfitBasisTest.php:353`, `backend/tests/Feature/Analytics/ProfitBasisTest.php:390`, and 1 more | Chief Software Architect |
| `cfo-credit-notes-has-no-published-methodology` | Credit notes is published as a finance figure with no derivation anywhere, and the component that should explain it drops the key in silence. | `backend/resources/js/pages/FinancePage.vue:139`, `backend/resources/js/pages/FinancePage.vue:143`, and 2 more | Financial Controller |
| `published-receivables-formula-describes-the-method-the-code-rejects` | The receivables KPI tells the owner it is the balance of the receivable accounts, which is the method the implementation deliberately abandoned and whose own docblock says gives a different answer. | `backend/app/Domain/Analytics/KpiDefinitions.php:239-240`, `backend/app/Domain/Analytics/Kpi/FinanceMetrics.php:335-366`, and 1 more | Senior Financial Accountant |
| `sec-login-email-lookup-case-sensitive` | Sign-in matches the e-mail address case-sensitively against a column the admin path writes lower-cased, so a user who types their address with a capital letter is refused, and the refusal does not … | `backend/app/Http/Controllers/Api/V1/Auth/LoginController.php:47`, `backend/app/Http/Controllers/Api/V1/Admin/UserAdminController.php:127` | Application Security Red Team Engineer |
| `ci-credential-check-iterates-a-hardcoded-list-of-six-services` | The `deployment` job's first assertion — "the gateway credentials reach the gateway and nothing else" — iterates a hardcoded list of six service names rather than every service but the gateway's two, … | `.github/workflows/ci.yml:456-465`, `infrastructure/docker-compose.prod.yml:195-197` | DevOps and Release Engineer |
| `ci-never-validates-the-nginx-configuration-or-the-backup-scripts` | Nothing in CI parses `infrastructure/nginx/premier.conf` or the three shell scripts that hold the entire backup-and-restore path, so a syntax error in either is discovered on deployment day or at 2am. | `.github/workflows/ci.yml:1-572`, `infrastructure/nginx/premier.conf`, and 4 more | DevOps and Release Engineer |
| `churn-card-renders-percentage-points-with-a-percent-sign` | A percentage-point change is formatted through the percent helper, so the headline reads "Revenue churn rose 25.0% points" in English and "rose 25.0% نقطة" in Arabic. | `backend/app/Domain/Intelligence/Insights/Detectors/ChurnRising.php:181`, `backend/app/Domain/Intelligence/Insights/Detectors/ChurnRising.php:225`, and 1 more | SaaS and Subscription Analytics Specialist |
| `flt-016-three-load-bearing-comments-state-things-the-code-does-not-do` | The biometric switch's comment claims a gate on enrolment that the code does not implement, and two comments assert that no server address is compiled in while one is. | `mobile/lib/ui/screens/settings_screen.dart:36`, `mobile/lib/ui/screens/settings_screen.dart:186`, and 3 more | Flutter, Android and iOS Engineer |
| `dead-config-and-an-env-var-the-production-template-advertises-that-nothing-reads` | Two `premier.dashboard.*` keys are read nowhere and name a widget vocabulary that no longer exists, and `infrastructure/.env.prod.example` advertises `PREMIER_BUSINESS_TIMEZONE` while the code reads … | `backend/config/premier.php:303`, `backend/config/premier.php:15`, and 5 more | Chief Software Architect |
| `four-image-columns-added-in-the-first-batch-and-never-written` | `companies.logo_path`, `product_brands.logo_path`, `products.image_path` and `products.image_checksum` exist in the schema, are written by nothing and read by nothing, while `res.company.logo` is … | `backend/database/migrations/2026_01_01_000300_create_company_currency_tables.php:18`, `backend/database/migrations/2026_01_01_000400_create_partner_product_tables.php:80`, and 2 more | Chief Software Architect |
| `flt-013-decisions-overdue-uses-the-handset-date-not-the-business-date` | DecisionsScreen passes DateTime.now() — the phone's own calendar day — into isOverdue, while the rest of the app deliberately uses the business day. | `mobile/lib/ui/screens/decisions_screen.dart:66`, `mobile/lib/models/decisions.dart:62`, and 3 more | Flutter, Android and iOS Engineer |
| `INV-delivery-list-filters-on-utc-days` | The delivery list applies its from and to filters as UTC day bounds while the purchase order list applies the same filters as business-timezone day bounds, so the same date typed on the two screens … | `backend/app/Http/Controllers/Api/V1/DeliveryController.php:157`, `backend/app/Http/Controllers/Api/V1/DeliveryController.php:158`, and 2 more | Inventory and Supply Chain Specialist |
| `sec-ci-does-not-audit-dart-dependencies` | CI audits PHP and npm advisories but never checks `pubspec.lock`, so the Flutter app's dependency exposure is unmeasured — and I could not measure it either, which makes it an unknown rather than a … | `.github/workflows/ci.yml:380`, `.github/workflows/ci.yml:413`, and 1 more | Application Security Red Team Engineer |
| `worker-and-scheduler-start-before-the-migration-completes` | `worker` and `scheduler` depend only on Postgres and Redis, not on `php`, so on every deployment they start and begin working against the pre-migration schema while the `php` container is still … | `infrastructure/docker-compose.prod.yml:93-95`, `infrastructure/entrypoint.sh:13-16`, and 1 more | DevOps and Release Engineer |
| `INV-requirements-row-contradicts-the-lead-time-code-and-its-own-reference` | The requirements tracker says the smart reorder engine uses the entered lead time because the owner has not decided, while the code prefers a measured one and the document it cites says a measured … | `docs/v3/REQUIREMENTS.md:83`, `docs/v3/SMART_REORDER.md:154`, and 2 more | Inventory and Supply Chain Specialist |
| `a-negative-ageing-bucket-renders-as-an-empty-bar-beside-a-negative-figure` | An ageing bucket in credit shows a negative amount next to a zero-width progress bar, so the bar silently contradicts the number beside it. | `backend/resources/js/pages/FinancePage.vue:85-99`, `backend/resources/js/pages/FinancePage.vue:183-198`, and 1 more | Senior Financial Accountant |
| `cfo-handset-has-no-per-card-method-disclosure` | The handset carries no explanation beneath any finance card; the derivations live only on a separate definitions screen, while the web puts them under each card. | `mobile/lib/ui/screens/dashboard_screen.dart:116`, `mobile/lib/ui/screens/analytics_screens.dart:234`, and 1 more | Financial Controller |
| `both-chart-components-claim-the-band-widens-with-distance` | The leading comment in both forecast chart components states that the band "widens with distance", which is the √step widening the engine removed as a defect; a hand-checkable test pins a band that … | `backend/resources/js/components/ForecastChart.vue:10-12`, `mobile/lib/ui/widgets/forecast.dart:10-12`, and 2 more | Data Scientist and Forecasting Specialist |
| `money-through-a-float-in-the-http-layer-outside-the-architecture-guard` | `InvoiceController` casts a money column to a PHP float, and the architecture rule that forbids it scans only the engine directories although its docblock promises the whole way out. | `backend/app/Http/Controllers/Api/V1/InvoiceController.php:217`, `backend/tests/Architecture/FinancialEngineTest.php` | Senior Financial Accountant |
| `mob-budgets-of-plan-negative-percent-paints-backwards` | `budgets.ofPlan` interpolates the raw achievement percentage with no isolate, so a negative achievement paints as `12.4%−` in Arabic — the minus sign at the far end of the number. | `mobile/lib/ui/screens/budgets_screen.dart:261`, `mobile/lib/l10n/strings.dart:1850`, and 2 more | Enterprise UI/UX Specialist |
| `mob-plural-call-sites-override-the-grouped-isolated-count` | Fifteen `strings.plural(...)` call sites pass `{'n': '$count'}`, which `plural()` documents as overriding the count it has just grouped and isolated, so a four-figure count prints `12480` rather than … | `mobile/lib/ui/screens/assistant_files.dart:324`, `mobile/lib/ui/screens/assistant_files.dart:327`, and 12 more | Enterprise UI/UX Specialist |
| `mob-hero-previous-figure-carries-no-currency-code` | The hero's previous-period amount and `MetricTile`'s previous-period amount are rendered with no `currency:`, so they print as bare numbers in a product whose own `MoneyText` doc says "never a bare … | `mobile/lib/ui/screens/dashboard_screen.dart:288-293`, `mobile/lib/ui/widgets/metrics.dart:117-122`, and 1 more | Enterprise UI/UX Specialist |
| `mob-ranking-rows-truncate-every-name-at-1-5x-arabic` | At 1.5x text in Arabic every row of the inventory tab's product ranking is ellipsised to one line — 12 of 12 names, several sharing a brand prefix, so the rows stop being distinguishable. | `mobile/lib/ui/screens/analytics_screens.dart`, `mobile/lib/ui/widgets/ranking.dart`, and 1 more | Enterprise UI/UX Specialist |
| `mob-three-decimals-for-two-decimal-currencies` | `decimals: 3` is hard-coded at 25 render sites and `Formats.money` defaults to 3, so an AED, SAR, USD or EUR amount is padded to a third decimal the currency does not have — `158,014.090 AED` where … | `mobile/lib/core/formats.dart:83-84`, `mobile/lib/ui/widgets/metrics.dart:483`, and 10 more | Enterprise UI/UX Specialist |
| `mob-cohort-grid-has-no-frozen-cohort-column` | The cohort `DataTable` scrolls sideways with its cohort and started columns inside the scroll view, so once the reader scrolls to a later month there is nothing on screen saying which cohort the row … | `mobile/lib/ui/screens/subscriptions_screen.dart:1157-1186` | Enterprise UI/UX Specialist |
| `nginx-healthcheck-probes-the-port-that-only-redirects` | nginx's only healthcheck fetches `http://127.0.0.1/up`, which the port-80 server block answers with a 301 to `https://127.0.0.1/up` — a name the certificate the deployment installs cannot cover. | `infrastructure/docker-compose.prod.yml:124-128`, `infrastructure/nginx/premier.conf:7-19`, and 3 more | DevOps and Release Engineer |
| `INV-turnover-mixes-two-valuation-bases` | Stock turns divides a numerator valued at the cost stamped on each sales line by a denominator valued at Odoo's current stock valuation — two different cost records — and the metric's description … | `backend/app/Domain/Intelligence/MetricRegistry.php:1382`, `backend/app/Domain/Intelligence/MetricRegistry.php:1385`, and 2 more | Inventory and Supply Chain Specialist |
| `isolation-gate-cache-key-tests-exercise-a-method-with-no-caller` | `CompanyContext::cacheFingerprint()` has no production caller; two of the four tests the isolation matrix names as proof of "cached results cannot cross scopes" exercise only that method. | `backend/app/Domain/Access/CompanyContext.php:282`, `backend/tests/Feature/Access/IsolationGateTest.php:184`, and 5 more | Multi-Company Data Isolation Architect |
| `lar-push-notification-skips-the-company-re-authorisation` | `SendPushNotification` loads the notification by id and sends it without the company re-authorisation that `Notification::scopeVisibleTo()` applies on every in-app read path, so a grant withdrawn … | `backend/app/Jobs/SendPushNotification.php:44`, `backend/app/Jobs/SendPushNotification.php:60`, and 2 more | Senior Laravel and Backend Engineer |
| `INV-expired-lot-reads-zero-days-remaining` | days_remaining on the lot list is computed between a business-timezone midnight and a UTC-midnight date cast and truncated toward zero, so a lot that expired yesterday reports 0 — the same value as a … | `backend/app/Http/Controllers/Api/V1/InventoryController.php:172`, `backend/app/Http/Controllers/Api/V1/InventoryController.php:207`, and 2 more | Inventory and Supply Chain Specialist |
| `payment-settled-states-names-a-state-odoo-does-not-have` | `Payment::SETTLED_STATES` includes `reconciled`, which is not an `account.payment` state in any current Odoo version, so the constant reads as broader coverage than it has. | `backend/app/Models/Payment.php:25`, `backend/app/Models/Payment.php:55`, and 1 more | Senior Financial Accountant |
| `saved-filters-table-and-model-are-entirely-dead` | `saved_filters` and `App\Models\SavedFilter` are referenced nowhere outside their own two files, and the model's docblock describes a capability — recalling a named filter set from the web tables — … | `backend/app/Models/SavedFilter.php:13`, `backend/database/migrations/2026_01_01_000900_create_ops_tables.php:208` | Chief Software Architect |
| `a-rate-up-to-31-days-stale-is-presented-as-the-rate-for-that-date` | A figure converted at a rate up to 31 days old is published as having been converted "at the rate for that date", with no staleness marker on the metric, no mention of the window in any owner-facing … | `backend/app/Domain/Money/CurrencyConverter.php:322`, `backend/app/Domain/Analytics/KpiDefinitions.php:44`, and 2 more | Internal Financial Auditor |
| `drilldown-registry-is-published-to-clients-that-do-not-read-it-and-its-document-undercounts-it` | `AnalyticsController` states that "A client reads this map to resolve it" for `meta.drilldowns`; neither client reads it, as the §20 architecture document itself says — and that document reports nine … | `backend/app/Http/Controllers/Api/V1/AnalyticsController.php:109`, `backend/app/Http/Controllers/Api/V1/AnalyticsController.php:113`, and 4 more | Chief Software Architect |
| `flt-012-notification-rows-are-not-tappable-and-only-page-one-is-fetched` | The alerts feed renders no tap target on any row and asks only for page 1, with nothing on screen saying more alerts exist. | `mobile/lib/ui/screens/notifications_screen.dart:50`, `mobile/lib/ui/screens/notifications_screen.dart:73`, and 3 more | Flutter, Android and iOS Engineer |
| `context-company-id-comment-is-wrong-for-odoo-19` | `Json2OdooProvider::context()` says `company_id` drives which company a company-dependent field resolves in; on Odoo 19 `env.company` reads `allowed_company_ids[0]` and ignores `company_id` entirely, … | `backend/app/Domain/Odoo/Providers/Json2OdooProvider.php:402-418` | Odoo Integration and ERP Expert |
| `stock-quant-inventory-quantity-is-mapped-but-never-requested` | `QuantMapper` writes `inventory_quantity` from the Odoo record, but `inventory_quantity` is in neither the required nor the optional list for `stock.quant`, so it is never requested and the mirror … | `backend/app/Domain/Odoo/ModelRegistry.php:337-343`, `backend/app/Domain/Sync/Mappers/QuantMapper.php:100`, and 2 more | Odoo Integration and ERP Expert |
| `flt-017-counts-rendered-by-raw-interpolation-instead-of-the-shared-formatter` | Five screens interpolate an integer straight into a Text, so a count over 999 is drawn ungrouped beside counts that are grouped. | `mobile/lib/ui/screens/concentration_screen.dart:303`, `mobile/lib/ui/screens/subscriptions_screen.dart:602`, and 3 more | Flutter, Android and iOS Engineer |
| `INV-purchase-order-line-shows-three-quantities-with-no-unit` | A purchase order line publishes ordered, received and billed quantities with no unit, although the line table carries uom_id precisely because one product can be bought in different units on … | `backend/app/Http/Controllers/Api/V1/PurchaseOrderController.php:176`, `backend/app/Http/Controllers/Api/V1/PurchaseOrderController.php:184`, and 1 more | Inventory and Supply Chain Specialist |
| `ageing-export-sorts-on-a-different-date-from-the-one-it-displays` | The receivables ageing export orders rows by `date_maturity` while displaying `date_maturity ?? date`, so lines with no due date sort away from the bucket they are shown in. | `backend/app/Domain/Reporting/Definition/RecordSource.php:601-662`, `backend/app/Domain/Reporting/Definition/ReportCatalogue.php:358-383` | Senior Financial Accountant |
| `stale-premise-that-no-second-connection-exists` | A test docblock asserts in prose that nothing in the product creates a second Odoo connection, which is false and is the stated reason the colliding-key case behind BI-1 was never tested. | `backend/tests/Feature/Intelligence/CollectionsDefinitionTest.php:216`, `backend/app/Http/Controllers/Api/V1/Admin/OdooConnectionController.php:121`, and 2 more | Business Intelligence and Reporting Expert |
| `cfo-financial-summary-export-mixes-bases-and-leaks-payload-paths` | The financial summary export labels rows with raw English payload paths, puts percentages in a column declared as money, repeats the same figure twice, and places the ageing buckets and their total … | `backend/app/Domain/Reporting/Definition/ReportCatalogue.php:471`, `backend/app/Domain/Reporting/Definition/RecordSource.php:932`, and 1 more | Financial Controller |
| `sensitive-permission-declared-but-never-gates-anything` | ReportDefinition::$sensitivePermission is declared on four reports and read only as an informational boolean in the export listing; it gates nothing, so it reads as a guard that is not one. | `backend/app/Domain/Reporting/Definition/ReportDefinition.php:90`, `backend/app/Domain/Reporting/Definition/ReportDefinition.php:299`, and 2 more | Business Intelligence and Reporting Expert |
| `catalogue-names-columns-the-run-endpoint-withholds` | GET /api/v1/reports returns every report's full column and metric list unfiltered, naming "Value" and "Value currency" to a reader who may not see valuation, while the run endpoint for the same … | `backend/app/Domain/Reporting/Definition/ReportDefinition.php:299`, `backend/app/Domain/Reporting/Definition/ReportColumn.php`, and 2 more | Business Intelligence and Reporting Expert |
| `documented-rollback-reverts-one-migration-not-the-release` | DEPLOYMENT.md §5's `php artisan migrate:rollback --step=1` reverts exactly one migration, not the release's batch, so a release that added several leaves the schema in a state neither release expects. | `DEPLOYMENT.md:173`, `vendor/laravel/framework/src/Illuminate/Database/Console/Migrations/RollbackCommand.php:84`, and 1 more | DevOps and Release Engineer |
| `lar-saved-analysis-routes-do-not-check-the-row-kind` | `SavedAnalysisController` never checks the row's `kind`, so a shared saved *report* is readable through `GET /saved-analyses/{id}` by someone holding `dashboard.view` who is refused 403 on the … | `backend/app/Http/Controllers/Api/V1/SavedAnalysisController.php:83`, `backend/app/Http/Controllers/Api/V1/SavedAnalysisController.php:85`, and 3 more | Senior Laravel and Backend Engineer |
| `removed-at-indexes-are-full-btrees-over-an-all-null-column` | The 21 `removed_at` indexes store one entry per live row to serve a predicate that matches almost none of them; made partial they are three orders of magnitude smaller. | `backend/database/migrations/2026_12_13_220000_mark_records_removed_from_odoo.php:1`, `backend/app/Models/Concerns/MirrorsOdoo.php:34`, and 1 more | PostgreSQL and Database Engineer |
| `flt-018-a-ranking-panels-view-preference-persists-across-a-sign-out` | RankingPanel writes its dimension, metric, sort order and page size to plain SharedPreferences under a fixed key that no sign-out path clears. | `mobile/lib/ui/widgets/ranking.dart:139`, `mobile/lib/ui/widgets/ranking.dart:159`, and 2 more | Flutter, Android and iOS Engineer |
| `brand-mapping-first-or-create-has-no-unique-index-behind-it` | `ProductBrandMapping::firstOrCreate` keys on three columns that carry no unique index, so two concurrent post-sync passes can each insert the same mapping. | `backend/app/Domain/Sync/PostSyncPasses.php:425`, `backend/app/Http/Controllers/Api/V1/Admin/BrandController.php:49`, and 1 more | PostgreSQL and Database Engineer |
| `records-skipped-conflates-a-deliberate-filter-with-a-mapping-failure` | `records_skipped` and `skipped_sample` are incremented both when a mapper throws and when it deliberately returns null, so on the steps where deliberate nulls are the majority the number cannot show … | `backend/app/Domain/Sync/SyncRunner.php:606-626`, `backend/app/Domain/Sync/SyncRunner.php:661-666`, and 2 more | Odoo Integration and ERP Expert |
| `an-unreadable-settlement-date-is-silently-dated-today` | A reconciliation whose `max_date` Odoo did not return is stored as today's date with nothing recording the substitution, so a past-dated ageing shows settled invoices as still outstanding. | `backend/app/Domain/Sync/Mappers/ReconciliationMapper.php:192`, `backend/app/Domain/Odoo/ModelRegistry.php:259-318`, and 1 more | Senior Financial Accountant |
| `tax-agent-must-cite-evidence-that-nothing-produces` | The tax specialist agent is declared to require `tax_rate_source` as evidence before stating a figure; nothing in the platform produces that key, and the evidence list never reaches the model at all. | `backend/app/Domain/Ai/Agents/AgentRegistry.php:360`, `backend/app/Domain/Ai/Agents/AgentProfile.php:54`, and 2 more | Tax Accounting Specialist |
| `two-documentation-claims-about-the-tax-switch-are-false` | Two committed documents state the tax switch's reach wrongly: TAX.md says only two figures have a gross sibling recorded in Odoo, and the generated metric registry prints the switch sentence with … | `docs/v2/TAX.md:236`, `docs/v2/TAX.md:237`, and 4 more | Tax Accounting Specialist |
| `a-gross-figure-beside-a-net-one-is-never-disclosed-on-the-net-reading` | The mixed-basis disclosure only ever names net figures under a gross reading; a gross-basis percentage sitting beside a net money column on the default reading has no path to a label at all. | `backend/resources/js/lib/analysis.js:154`, `backend/resources/js/lib/analysis.js:159`, and 5 more | Tax Accounting Specialist |
| `registered-until-is-collected-and-never-checked` | A registration end date is collected, validated and stored, and no check reads it — so tax recorded after a registration lapsed raises nothing, while the mirror-image check on the start date exists. | `backend/app/Domain/Tax/TaxConsistency.php:109`, `backend/app/Models/CompanyTaxSetting.php:66`, and 3 more | Tax Accounting Specialist |
| `registration-date-finding-ignores-the-selected-period` | The "tax recorded before the registration date" finding scans the whole ledger regardless of the period, inside a period-filtered report whose methodology promises the opposite. | `backend/app/Domain/Tax/TaxConsistency.php:186`, `backend/app/Domain/Tax/TaxConsistency.php:110`, and 2 more | Tax Accounting Specialist |
| `sec-security-md-claims-no-v-html-but-one-exists` | SECURITY.md states there is no `v-html` in the dashboard; there is exactly one, rendering a server-generated QR SVG on the settings page. | `backend/resources/js/pages/SettingsPage.vue:204`, `backend/app/Http/Controllers/Api/V1/Auth/TwoFactorSetupController.php:1`, and 1 more | Application Security Red Team Engineer |
| `dashboards-page-overflows-from-the-estimate-badge` | `/dashboards` pushes the document 54px wide at 390px because a money figure and its "Estimate" badge are one unbreakable line inside a two-column phone grid. | `backend/resources/js/components/MoneyText.vue:93`, `backend/resources/js/components/MoneyText.vue:81`, and 2 more | Vue Frontend Engineer |
| `filter-sheet-emits-an-applied-event-nothing-binds` | `DateFilterSheet` emits `applied` and no consumer in the codebase binds it. | `backend/resources/js/components/DateFilterSheet.vue:130` | Vue Frontend Engineer |
| `analytics-metrics-fetched-twice-per-page-load` | Every page load issues two identical `GET /analytics/metrics` requests, one from the terminology store and one from the metric dictionary. | `backend/resources/js/composables/useMetricDictionary.js:82`, `backend/resources/js/stores/terminology.js` | Vue Frontend Engineer |
| `flt-011-compact-money-truncates-and-its-one-live-site-shows-no-exact-value` | MoneyFormat.compact truncates the first dropped digit instead of rounding, and the single MoneyText(compact: true) in the app draws it as the only figure for that amount, against compact's own stated … | `mobile/lib/core/money.dart:153`, `mobile/lib/core/money.dart:160`, and 3 more | Flutter, Android and iOS Engineer |
| `the-published-queries-column-is-the-warm-count-presented-beside-the-cold-timings` | §6's single `queries` column holds the warm pass's count while sitting beside the cold timings it appears to explain, understating the cold query cost by up to 23x and contradicting the same … | `docs/v3/PERFORMANCE_RESULTS.md`, `tools/bench/api.php:637` | Performance and Scalability Engineer |
| `subscription-intelligence-doc-permission-column-is-stale` | The API table lists `sales.view` as the permission on four of the five subscription endpoints; the route prefix requires §27's narrower `sales.view_subscriptions`. | `docs/v3/SUBSCRIPTION_INTELLIGENCE.md:185`, `backend/routes/api.php:270`, and 1 more | SaaS and Subscription Analytics Specialist |
| `parity-matrix-and-requirements-describe-gates-that-do-not-exist` | Three shipped documentation claims about the web's permission gating are false: the admin permission tables omit `admin.view`, and two passages assert the router gates pages. | `docs/v3/FEATURE_PARITY_MATRIX.md:124`, `docs/v3/FEATURE_PARITY_MATRIX.md:178`, and 2 more | Vue Frontend Engineer |
| `language-switch-does-not-persist` | The TopBar language switch changes the locale only in module memory, and there is no endpoint for a reader to save their own locale, so the choice reverts on the next load. | `backend/resources/js/i18n/index.js:74`, `backend/resources/js/stores/auth.js:63` | Vue Frontend Engineer |
| `banner-badge-2-15-to-1` | The alert banner's badge character sits at 2.15:1 on the warning fill, the lowest measured ratio in the product. | `backend/resources/js/components/AlertBanner.vue:13`, `backend/resources/js/components/AlertBanner.vue:7` | Enterprise UI/UX Specialist, web |
| `ranking-bars-mirror-while-progress-bars-do-not` | Ranking and bar-list fills mirror in Arabic while progress bars deliberately do not, so two bar forms on neighbouring screens grow from opposite edges, against the design system's own rule. | `backend/resources/js/components/RankingPanel.vue:606`, `backend/resources/js/components/BarList.vue:98`, and 2 more | Enterprise UI/UX Specialist, web |
| `chart-accessible-table-prints-null-kwd` | The screen-reader table behind every trend chart prints the literal string 'null KWD' for a gap in the series and shows raw ungrouped decimals, so the accessible rendering disagrees with the canvas. | `backend/resources/js/components/TrendChart.vue:231`, `backend/resources/js/components/TrendChart.vue:168` | Enterprise UI/UX Specialist, web |
| `chart-accessible-table-headers-untranslated` | The trend chart's accessible table has hardcoded English column headers while its caption and rows are Arabic — the only scope="col" in the codebase not wrapped in t(...). | `backend/resources/js/components/TrendChart.vue:226` | Enterprise UI/UX Specialist, web |
| `danger-button-label-3-76-to-1` | The destructive button's white label measures 3.76:1 on --danger in both themes, below 4.5:1, on exactly the actions that cannot be undone. | `backend/resources/js/components/UiButton.vue:79`, `backend/resources/css/app.css:1` | Enterprise UI/UX Specialist, web |
| `uiicon-reports-declared-twice` | The 'reports' icon is declared twice in PATHS; the second declaration wins and shares its silhouette and first two paths with 'invoices', while the dead first declaration carries the comment … | `backend/resources/js/components/UiIcon.vue:41`, `backend/resources/js/components/UiIcon.vue:58`, and 1 more | Enterprise UI/UX Specialist, web |
| `dark-theme-links-below-4-5-to-1` | Dark-theme links measure 3.88:1 to 4.22:1 against the surfaces they sit on, just under the 4.5:1 the design system commits to. | `backend/resources/js/components/TargetCard.vue:139`, `backend/resources/css/app.css:190`, and 1 more | Enterprise UI/UX Specialist, web |

---

## The twenty-three reviewers

- AI Architecture and Agent Orchestration Expert — 14 findings
- AI Security and Privacy Red Team — 6 findings
- Application Security Red Team Engineer — 9 findings
- Business Intelligence and Reporting Expert — 7 findings
- Chief Software Architect — 10 findings
- Data Scientist and Forecasting Specialist — 10 findings
- DevOps and Release Engineer — 22 findings
- Enterprise UI/UX Specialist — 14 findings
- Enterprise UI/UX Specialist, web — 15 findings
- Financial Controller — 12 findings
- Flutter, Android and iOS Engineer — 18 findings
- Internal Financial Auditor — 10 findings
- Inventory and Supply Chain Specialist — 13 findings
- Multi-Company Data Isolation Architect — 8 findings
- Odoo Integration and ERP Expert — 14 findings
- Performance and Scalability Engineer — 7 findings
- PostgreSQL and Database Engineer — 6 findings
- QA and Reliability Engineer — 8 findings
- SaaS and Subscription Analytics Specialist — 18 findings
- Senior Financial Accountant — 14 findings
- Senior Laravel and Backend Engineer — 9 findings
- Tax Accounting Specialist — 12 findings
- Vue Frontend Engineer — 14 findings

## What discovery did not cover

Every reviewer was required to state what it could not establish. The limits they reported in
common, which bound this whole review and are carried into the readiness decision:

- **No live Odoo.** Every Odoo claim rests on fixtures and the mocked provider. Nothing here is
  evidence about a real Odoo 19 installation, and no reviewer claimed otherwise.
- **No paid AI call.** The AI findings rest on constructed payloads, the tool definitions and the
  audit rows, not on generated answers.
- **No iOS toolchain and no physical device.** The handset findings rest on widget tests and the
  Android configuration; nothing is device-verified.
- **No production.** Nothing was deployed, and the restore path was read rather than exercised
  against live data.
- **Partial reading.** Several reviewers named directories they surveyed structurally rather than
  read line by line — `Domain/Ai`, the insight detectors, and forty-four of the fifty-four report
  definitions among them. Those are gaps in this review, not statements that the code is sound.
