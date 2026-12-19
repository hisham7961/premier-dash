# V3 Requirements Traceability

One row per section of `docs/specifications/MASTER_V3.md`, which is the authoritative
requirement text. This document does not restate requirements — it says where each one
is implemented, what proves it, and whether anything about it is still open.

**How to read the state column.**

| State | Meaning |
|---|---|
| Met | Implemented and covered by a test that fails if the behaviour is removed. |
| Met, limited | Implemented; a named limitation is recorded in the last column and in the linked document. |
| Owner | The software is in place but the remaining step needs the owner — a credential, a paid service, or a decision only they can make. Never used to disguise a software defect (§54). |

Test counts quoted here were taken on 2026-12-19, at commit `456cee4`: 3,381 backend tests
(40,586 assertions, one skipped), 330 web tests, 999 handset tests. `php artisan test`,
`npm test`, `flutter test`.

---

## §1–§8 Mission and isolation

| § | Requirement | Where | Proved by | State |
|---|---|---|---|---|
| 1 | Adaptive enterprise intelligence platform | whole repository | — | Met |
| 2 | Build on existing work; never publish credentials or business records | `.gitignore`, `DemoDatasetGenerator` | repository holds demo data only; `sync_runs` empty; `.env` untracked | Met |
| 3 | Finish V2.1 before V3 | `docs/v2.1/VERIFICATION_GAP_REGISTER.md` | the register names every finding, its verdict and its state, row by row | Met, limited — the register's own totals are being revised in this cycle and are read there rather than copied here. What this document stands behind is the sixteen open items it expands on under "What is still open", each with the reason it is still open |
| 4 | Absolute data isolation as the first architectural priority | `app/Domain/Access/CompanyContext.php`, `ScopeSelection.php` | `tests/Feature/Access/IsolationGateTest.php` | Met |
| 5 | Database-level isolation | every analytics query takes `company_ids`; `connection_id` on every mirrored table | `tests/Feature/Access/CompanyIsolationTest.php`, `ConnectionIsolationTest.php` | Met |
| 6 | Universal business context engine | `app/Domain/Access/CompanyContext.php` | `tests/Architecture/LayeringTest.php` forbids a query that bypasses it | Met |
| 7 | Global company and connection switcher | `resources/js/stores/filters.js` with `components/DateFilterSheet.vue`; `mobile/lib/state/app_state.dart` with `ui/screens/filter_sheet.dart` | `tests/Feature/Access/ScopeSelectionTest.php`; screens 01–04 | Met |
| 8 | Combined management reporting | `app/Domain/Money/MoneySum.php`, `CombinedScopeNotPermitted.php` | `tests/Feature/Money/KeyedFoldEquivalenceTest.php` | Met — combination is never the default and is refused without the permission |

## §9–§14 Multiple Odoo connections

| § | Requirement | Where | Proved by | State |
|---|---|---|---|---|
| 9 | Multi-Odoo connection manager | `app/Http/Controllers/Api/V1/Admin/OdooConnectionController.php` | `tests/Feature/Odoo/ConnectionRetentionTest.php`, `ServerIdentityTest.php` | Met, limited — authentication is API key only, because that is what Odoo's JSON-2 accepts; there is no company-mapping layer, which is a narrower safety than it was once recorded as. The sentence here used to read "with no mapping nothing can be merged across connections"; that was false. No *company* was mapped across accounts, but every figure keyed on a bare Odoo id merged two accounts' records in a scope spanning both — partner identities, salespeople, teams, subscription plans, journals and product categories alike. Those keys are now pairs (`(odoo_connection_id, odoo_id)`), which is what makes the claim true; the absence of a mapping layer never did |
| 10 | Odoo version and edition compatibility | `app/Domain/Odoo/CapabilityDiscovery.php`, `docs/v3/ODOO_COMPATIBILITY_MATRIX.md` | `tests/Feature/Odoo/Odoo19SyncCompatibilityTest.php` | Met, limited — version awareness is built and per-version adapters are not: a capability that a version does not expose is reported absent rather than worked around. The matrix records what each probe returned against the one server reachable from here; other editions are inferred from the probe contract, not observed |
| 11 | Intelligent connection setup wizard | `OdooConnectionController::probe()`, `resources/js/pages/admin/OdooPage.vue` | `tests/Feature/Odoo/ConnectionTestEndpointTest.php` | Met, limited — the probe, the connection test and the diagnostic messages exist as endpoints and as a plain admin form. The guided step-by-step flow §11 describes is not built |
| 12 | Secure custom domain support | `app/Domain/Odoo/Support/HostGuard.php`, `HostApprovals.php` | `tests/Feature/Odoo/HostApprovalTest.php`, `tests/Unit/Odoo/HostGuardIpRangeTest.php` | Met — SSRF defences are not relaxed for a local server, and no runtime AI path can choose a URL (`tests/Feature/Ai/ToolRegistryTest.php`). The address check judges every encoding, including the IPv4-mapped and NAT64 forms, which it did not until the pre-V4 review |
| 13 | Canonical business data model | `database/migrations/`, `app/Domain/Sync/MapperRegistry.php` | `tests/Feature/Access/PartnerIdentityIsolationTest.php` (read path, grouping key), `tests/Feature/Intelligence/CrossConnectionGroupIdentityTest.php` (read path, engine keys), `tests/Feature/Access/CrossConnectionLinkTest.php` (read path, document-link resolution) | Met, limited — identity is `(connection_id, odoo_id)` and never `odoo_id` alone on the **read** path: the row filters, the document-link resolution, the grouping keys in `PartnerIdentity` and the engine's dimension and count keys. This row read "Met" on `SyncDomainTest.php` and `CrossConnectionLinkTest.php`, neither of which asserted the identity rule — the first is an architecture test over the mapper registry and the second covers document-link resolution only — while the grouping keys were the bare Odoo id and every partner identity in the owner's benchmark dataset collided across the two connections. The **write** path is not covered by these three: see §9 and the mapper findings for what remains |
| 14 | Multi-connection synchronisation engine | `app/Domain/Sync/SyncRunner.php`, `SyncLane.php`, `ConnectionConcurrency.php` | `tests/Architecture/SyncLaneTest.php`, `tests/Feature/Sync/` | Met |

## §15–§19 Business profiles

| § | Requirement | Where | Proved by | State |
|---|---|---|---|---|
| 15 | Adaptive company business profiles | `app/Domain/Business/Profiles/`, `resources/js/stores/terminology.js`, `mobile/lib/state/terminology.dart` | `tests/Feature/Business/BusinessProfileTest.php`, `resources/js/pages/terminologyCoverage.test.mjs`, `mobile/test/terminology_test.dart` | Met on both clients — coverage derived from the tree in `docs/v3/BUSINESS_PROFILES.md` §8, and widened in this cycle: eight further web call sites plus `customers.orders`, and `SearchBox.vue` now draws its group headings through `terminology.term(...)` over `{ order: 'orders', product: 'products' }` (`SearchBox.vue:32-33`). `search.groups.customer` is excluded on purpose, because the registry has no plural for a customer. The store is reset on sign-out and on both token-expiry paths, on both clients. Two stated exceptions remain, and neither is closed: **the AI layer does not apply the terminology** — nothing under `backend/app/Domain/Ai` reads it, so the assistant's prose says "orders" where a retail install's screens say "عمليات البيع" — and **Arabic plurals keep the default word**, because the registry names a customer in the singular only |
| 16 | Product and trading profile | `docs/v3/TRADING_ANALYTICS.md` | `tests/Feature/Analytics/` | Met |
| 17 | SaaS and subscription intelligence | `app/Domain/Business/Subscriptions/`, `app/Domain/Odoo/SubscriptionSource.php` | `tests/Feature/Intelligence/SubscriptionHistoryTest.php`, `RecurringRevenueQueryTest.php`, `tests/Feature/Odoo/SubscriptionMirrorTest.php` | Met, limited — recurring revenue, churn, expansion, contraction, retention and cohorts are computed from mirrored subscription state plus observations recorded from the first sync onward. Odoo does not expose a subscription's earlier history, so `app/Domain/Business/Subscriptions/SubscriptionCoverage.php` marks every figure with the date observation began — per connection and per range, raised as a §30 finding by `app/Domain/Quality/Checks/MissingHistoricalPeriods.php` — and no figure is extrapolated backwards. `HistoricalCoverage` publishes the same boundary for the FLOW sources and deliberately skips this one (it continues on `FactSource::isSnapshot`), so it is not the class that answers for subscriptions. See `docs/v3/SUBSCRIPTION_INTELLIGENCE.md` §4 |
| 18 | Service and software profiles | `docs/v3/SERVICE_AND_COMMERCE.md` | `tests/Feature/Intelligence/ProfileDimensionsQueryTest.php` | Met |
| 19 | E-commerce intelligence | `docs/v3/SERVICE_AND_COMMERCE.md` §3 | as above | Met, limited — channel attribution exists only where the mirrored order carries a sales-team or website field; orders without one are reported as unattributed rather than assigned |

## §20–§25 Drilldown and the 360s

| § | Requirement | Where | Proved by | State |
|---|---|---|---|---|
| 20 | Deep drilldown architecture | `app/Domain/Navigation/`, `docs/v3/DRILLDOWN_ARCHITECTURE.md` | `tests/Architecture/DrilldownRegistryTest.php` | Met — every registered drilldown target is reachable and scope-checked |
| 21 | Customer 360 | `CustomerController`, `resources/js/pages/CustomerDetailPage.vue`, `mobile/lib/ui/screens/record_detail_screens.dart` | `tests/Feature/Analytics/CustomerDirectoryTest.php` | Met, limited — the document history is capped at the most recent page; a customer with thousands of documents does not page past it |
| 22 | Order 360 | `OrderController`, `OrderDetailPage.vue`, `app/Http/Resources/RecordSourceResource.php` | `tests/Feature/Logistics/`, `tests/Feature/Navigation/RecordSourceTest.php` | Met — the source company and source Odoo account are named on the order, the invoice, the payment, the product, the two identities, the purchase order and the transfer, on all three surfaces |
| 23 | Invoice 360 | `InvoiceController`, `InvoiceDetailPage.vue` | `tests/Feature/Finance/` | Met |
| 24 | Payment 360 | `PaymentController`, `app/Domain/Business/PaymentAllocations.php` | `tests/Feature/Finance/PaymentTest.php` | Met |
| 25 | Product 360 and Supplier 360 | `ProductController`, `SupplierController`, `app/Http/Resources/RecordSourceResource.php` | `tests/Feature/Analytics/`, `tests/Feature/Purchasing/`, `tests/Feature/Navigation/RecordSourceTest.php` | Met — "selling companies" is derived from the order lines rather than from the company Odoo pinned the product to, which for a product shared across a database is none; withheld and "none yet" are kept apart. Drawn on both surfaces — `ProductDetailPage.vue` on the web, and on the handset by `sellingCompanyRow()` (`mobile/lib/ui/screens/record_detail_screens.dart:1109`, called at `:1099`), which is what closed the surface this cycle: the three states read `details.soldBy`, `details.soldByNone` and `details.soldByWithheld`, present in both dictionaries as three consecutive entries (`mobile/lib/l10n/strings.dart:1114-1116` English, `:3166-3168` Arabic). The source company and Odoo account rows are a separate claim, carried by `recordSourceRows` with five cases in `mobile/test/record_source_test.dart` |

## §26–§29 Expenses, permissions, metric dictionary

| § | Requirement | Where | Proved by | State |
|---|---|---|---|---|
| 26 | Expense management and financial intelligence | `app/Domain/Business/ExpenseClassification.php`, `docs/v3/EXPENSE_CENTER.md` | `tests/Unit/Business/ExpenseClassificationTest.php`, `tests/Feature/Intelligence/ExpenseBreakdownQueryTest.php` | Met |
| 27 | Advanced permission management | `app/Domain/Access/Permissions.php`, `EffectivePermissions.php`, `Roles.php` | `tests/Feature/Access/EffectivePermissionTest.php`, `RouteGroupPermissionTest.php`, `NamedPermissionGateTest.php`, `NarrowedGrantTest.php`, `tests/Architecture/RegisterGateConsistencyTest.php` | Met, limited — 44 keys read from the catalogue, 11 of them sensitive, in 11 groups, with six narrowing a parent they may not be held without (`ai.use_attachments` and `ai.use_voice` under `ai.use`; `sales.view_subscriptions` under `sales.view`; `dashboard.view_forecasts` under `dashboard.view`; `finance.view_simulations` and `finance.view_tax` under `finance.view`), and five system roles — owner, manager 25, accountant 28, sales_viewer 9, inventory_viewer 6. The narrowing is now a mechanism rather than a convention: `User::grantedPermissionKeys()` filters the stored grant down to the keys whose parent is also held, it is `Permissions::refines()`'s only caller, and every gate reads it — `hasPermission()`, `ReportDefinition::permits()` and `columnsFor()`, `Escalation::beyond()`, `ReadScope::for()`, `UserAdminController`'s grantable list, `LoginController`'s token abilities, `KpiDefinitionController` and `UserResource`. `QualityCache`, `KpiService` and `InsightCache` still read `permissionKeys()` on purpose, each with a comment saying why: a cache key is not a gate. Before this, `permits()` read the stored grant, so a reader holding a narrowed key without its parent was served the records-kind definitions behind it anyway — four on `finance.view_tax` (`untaxed_sales`, `tax_documents`, `tax_reconciliation`, `tax_settings_review`) and three on `sales.view_subscriptions` (`subscription_renewals`, `subscription_movement`, `subscription_retention`). Seven is the figure for a reader holding both children and neither parent, which is the combination `NarrowedGrantTest::a_refinement_without_its_parent_opens_no_report` builds and not something one revoked key could do on its own; it is written out that way here because an earlier draft credited all seven to `finance.view_tax` alone. The eleven analysis reports behind the same two keys were already refused, because an analysis report also needs one figure its reader may see and `MetricRegistry::readableBy()` asks `hasPermission()`, which has filtered a parentless refinement all along — the escape was the records kind, where the definition's own permission is the whole gate. A report may also demand a second key through `ReportDefinition::$alsoRequires` — `demand_forecast` carries `dashboard.view_forecasts` (`ReportCatalogue.php:1422`) and `scenario_comparison` carries `finance.view_simulations` (`:1483`); `cash_flow_forecast` carries none, on purpose. Ten metric gates moved to the narrower key in `MetricRegistry` — the seven `TAX_LINES` metrics to `finance.view_tax`, and `recurring_revenue`, `annual_recurring_revenue` and `active_subscriptions` to `sales.view_subscriptions` — while `subscribed_customers` and `revenue_per_subscribed_customer` stay on `sales.view_customers`, deliberately. The three subscription insight detectors moved with them. Every route group is covered and the frontend is never the boundary. **The limitation is the screen, not the boundary:** neither client knows the six narrowed keys — see "What is still open" |
| 28 | Permission Center user experience | `resources/js/pages/admin/PermissionCenterPage.vue` | `tests/Feature/Access/PermissionCatalogueTest.php`; screens 41–44 | Met, limited — the centre does not surface refinements: a refinement is offered to the owner as an ordinary row with no sign that it needs its parent. `PermissionCenterPage.vue` holds no reference to a refinement at all, so the one screen whose job is to explain the permission model is the one screen that does not show the six keys' shape |
| 29 | Universal metric explanations and KPI dictionary | `app/Domain/Intelligence/MetricRegistry.php`, `docs/v2/METRIC_REGISTRY.md` | `tests/Architecture/MetricVocabularyCoverageTest.php` | Met, limited — `active_customers` is served but has no dictionary entry; `average_purchase_order_value` has no direction of improvement because the owner has not said which way is better |

## §30–§39 Quality, forecasting, decisions

| § | Requirement | Where | Proved by | State |
|---|---|---|---|---|
| 30 | Data Quality Center | `app/Domain/Quality/` | `tests/Architecture/DataQualityCoverageTest.php`, `tests/Feature/Quality/` | Met, with a known test gap: **thirteen of the twenty-four conditions are exercised against a seeded mirror; eleven are only inspected.** `DataQualityCoverageTest` holds every check's shape, its place in §30's list and its finding contract, and by construction never calls `run()` — so an inverted predicate in one of the eleven would pass every test here. The eleven are named in that file's `UNEXERCISED` list, which fails if the set moves in either direction. One category error also corrected in this cycle: `QualityCenter::howThisWasMeasured()` counted *findings* that reached no verdict where it should have counted *conditions*, so a screen on which all twenty-four conditions ran and two findings reached no verdict read "24 of 24 conditions evaluated" over "2 of 24 could not be evaluated" — one condition can report several rows it cannot settle, which is why the findings number was free to exceed the catalogue it was printed against. It now counts distinct conditions (`QualityCenter.php:231-259`, where the two arguments are named apart so the sentence cannot be built from the wrong one), and `DataQualityTool` and the `DataQualityIssues` detector, which repeated the same error, are fixed with it. The label reads "{run} of {total} conditions ran" on both clients |
| 31 | Odoo Reconciliation Center | `app/Domain/Reconciliation/` | `tests/Feature/Reconciliation/` | Met, limited — `ReconciliationController::show()` serves the latest run only; an earlier run cannot be reopened |
| 32 | ABC analysis | `app/Domain/Intelligence/Abc/`, `docs/v3/ABC_ANALYSIS.md` | `tests/Feature/Intelligence/AbcAnalysisTest.php` | Met |
| 33 | Advanced demand forecasting | `app/Domain/Intelligence/Forecast/`, `docs/v3/DEMAND_FORECASTING.md` | `tests/Feature/Intelligence/ForecastApiTest.php`, `tests/Unit/Intelligence/` backtests | Met — method selection is backtested, and a series too short to backtest is refused rather than forecast |
| 34 | Smart Reorder engine | `app/Domain/Intelligence/Reorder/`, `docs/v3/SMART_REORDER.md` | `tests/Feature/Intelligence/ReorderEngineTest.php`, `ReorderPolicyTest.php`, `LeadTimeTest.php` | Met, limited — never creates a purchase order. **A measured wait beats an entered one**: `LeadTimeReader` returns a measured lead time as soon as a product has enough paired observations and reaches the entered figure only when both measured sets come back empty, which is what `SMART_REORDER.md` §3 states and what `LeadTimeTest::a_measured_wait_beats_an_entered_one()` pins. This row used to claim the reverse, on the grounds that the owner had not said which should win — describing a state the code had already left, while the document it cited for authority said the opposite, so neither sentence could be trusted as the answer. `ReorderDocumentConsistencyTest` now pins all three together |
| 35 | Cash flow forecasting centre | `app/Domain/Intelligence/CashFlow/` | `tests/Feature/Intelligence/CashFlowStatementTest.php`, `CashFlowPlanningAssumptionTest.php` | Met — actual and expected are separate series and are labelled as such |
| 36 | What-if analysis and scenario planning | `app/Domain/Intelligence/WhatIf/` | `tests/Feature/Intelligence/WhatIfScenarioTest.php`, `WhatIfSimulationTest.php` | Met — a scenario never writes to the mirror and is visibly separated from actuals |
| 37 | Budget and target management | `app/Domain/Budgeting/` | `tests/Feature/Budgeting/` | Met |
| 38 | Dashboard Builder | `app/Domain/Dashboards/`, `resources/js/pages/DashboardBuilderPage.vue`, `mobile/lib/ui/screens/dashboards_screen.dart` | `tests/Feature/Dashboards/DashboardBuilderTest.php` | Met — on both clients |
| 39 | Executive Decision Center | `app/Domain/Intelligence/Insights/` | `tests/Architecture/InsightContractTest.php`, `tests/Feature/Intelligence/` | Met — includes the upcoming-renewals detector |

## §40–§42 AI

| § | Requirement | Where | Proved by | State |
|---|---|---|---|---|
| 40 | AI Model Benchmark Center | `AiBenchmarkController`, `docs/v3/AI_MODEL_BENCHMARK.md` | `tests/Architecture/AiBenchmarkCoverageTest.php` | Owner — the harness, the 302-case corpus and the scoring are implemented and run against the mock provider; comparing real models needs paid API keys, which §58 forbids activating without authorisation |
| 41 | AI Core V3 integration | `app/Domain/Ai/`, `docs/v2/AI_CORE.md` | 599 tests, 5,368 assertions in `tests/Feature/Ai/` | Met, limited — multi-step reasoning is a bounded tool loop, not a planner; there is no answer export and no document comparison |
| 42 | AI isolation and memory security | `app/Domain/Ai/Privacy/`, `docs/v3/AI_ISOLATION.md` | `tests/Feature/Ai/ToolRegistryTest.php`, `AiMemoryIsolationTest.php` | Met — scope cannot be widened through AI, and gateway message logging is held off by `tests/Architecture/GatewayPrivacyConfigTest.php` |

## §43–§48 Experience and performance

| § | Requirement | Where | Proved by | State |
|---|---|---|---|---|
| 43 | Professional web and mobile design system | `docs/DESIGN_SYSTEM.md`, `resources/css/app.css`, `mobile/lib/theme/app_theme.dart` | `tools/screens/` renders 57 screens with no console error | Met |
| 44 | Light, dark and system themes | as above | `ThemeTest` (three themes resolve and persist per reader); 57 screens rendered with no console error | Met, limited — the three themes are built and tested, but the committed shot list (`tools/screens/screens.json`) carries no theme or locale variant: `shoot.mjs` defaults to light and Arabic, so the 57 shots are one theme and one language. Dark and English were looked at during development; they are not photographed in the repository |
| 45 | Graphics, charts and motion | `resources/js/components/TrendChart.vue`, `resources/js/lib/motion.js`, `mobile/lib/ui/widgets/metrics.dart` | `resources/js/lib/motion.test.mjs` — the scale matches the design system, the stylesheet and the canvas agree on every duration, a chart animates on arrival and not on a filter change, and `prefers-reduced-motion` is honoured; `mobile/test/trend_grain_test.dart` for the chart's buckets | Met — one scale on both surfaces; charts animate once on mount and not on a filter change; `prefers-reduced-motion` honoured |
| 46 | Mobile experience V3 | `mobile/lib/` | 999 handset tests; `flutter analyze --no-pub` reports no issues; `dart format --set-exit-if-changed lib test` reads 146 files and changes none | Met, limited — credential and connection management is deliberately web-only, as §46 permits. **Data quality is no longer a §46 gap:** `mobile/lib/ui/screens/data_quality_screen.dart` exists and is reached from the More sheet's Tools group, gated on `admin.view_sync_health` (`mobile/lib/ui/screens/shell_screen.dart:386-387`), which closes the one web-only screen §46 named by name. Inventory threshold editing is still web-only, which §46 does not exempt: that remains recorded as a gap, not a design choice, and it is now the only one. `mobile/test/navigation_test.dart` and the handset data-quality gate test scroll before asserting absence, because both passed with the permission removed before |
| 47 | Reports Center V3 | `app/Domain/Reporting/`, `docs/v3/REPORTS_CENTRE.md` | `tests/Feature/Reporting/` | Met |
| 48 | Performance and reliability | `docs/v3/PERFORMANCE_RESULTS.md` | 90 cases, 25 runs each, across two Odoo connections and four companies | Met, limited — results are from this container, not production hardware, and **29 of the 90 cases are over target warm**, each named in §7 of that document with what is slow in it. Caching covers the four KPI views, the detector sweep and the mirror-quality report — three caches, each keyed by the permissions and scope that decide who may see what. Panels, analytics queries and reports still fold in PHP on each request |

## §49–§53 Verification

| § | Requirement | Where | Proved by | State |
|---|---|---|---|---|
| 49 | Mandatory isolation regression suite | `tests/Feature/Access/` (24 files), plus the proofs the matrix names in `tests/Feature/Reporting/`, `tests/Feature/Search/`, `tests/Feature/Ai/`, `tests/Feature/Notifications/`, `tests/Feature/Intelligence/`, `tests/Feature/Business/` and `resources/js/composables/` | `docs/v3/ISOLATION_TEST_MATRIX.md` — twenty of twenty properties proven, each row naming the test | Met — the last two rows closed in this branch's pre-review audit, which found them deferred to M8 and M3 after both milestones had shipped. One caveat is kept: on row 13 a browser can repaint between a scope switch and the abort that follows it, which no test on either side of the wire can reach |
| 50 | Specialized verification | `tests/Architecture/` | 102 tests over 22 files, `php artisan test --filter='Architecture'`, 3,634 assertions | Met, limited — verification is by tests this session wrote, so it is not independent of the implementation |
| 51 | Implementation roadmap | `docs/IMPLEMENTATION_TRACKER.md` | — | Met |
| 52 | Migration and live data protection | `docs/v3/MIGRATION_AND_ROLLBACK.md` | no destructive migration; demo generation refuses to run over a mirror holding synced rows | Met |
| 53 | Version compatibility test matrix | `docs/v3/ODOO_COMPATIBILITY_MATRIX.md` | `tests/Feature/Odoo/Odoo19SyncCompatibilityTest.php` | Owner — the matrix covers the editions reachable from this environment; §53 forbids connecting to the owner's other installations from here without authorisation |

## §54–§58 Delivery

| § | Requirement | Where | State |
|---|---|---|---|
| 54 | Final quality gates | gate evidence is the rows above, collected in `docs/v3/FINAL_OWNER_REPORT_AR.md` | Met — every gate has evidence above, and CI was observed green on all seven jobs at `b3e7be22`, the last SHA carrying code, and again at `4db750e7`. §56 forbids reporting a result that was not observed, so each run is named with its id in the report's §18 and in the tracker. A commit that carries only documentation still triggers the same suite on the same code |
| 55 | Documentation | `docs/v3/` | Met — all 22 named documents exist, checked by name against the specification's own list |
| 56 | GitHub delivery | branch `claude/affectionate-cray-1vk336`, draft PR #1 | Met — repository public, nothing merged to main, no CI result claimed that was not observed |
| 57 | Final Arabic owner report | `docs/v3/FINAL_OWNER_REPORT_AR.md` | Met — every item §57 lists has a section, each marked implemented, tested, verified, partial, externally blocked or not built, with before-and-after figures measured at both ends |
| 58 | Non-negotiable rules | — | Met — Odoo access is read-only (`tests/Feature/Odoo/ReadOnlyGuaranteeTest.php`: 19 test methods, one of them data-provided over `MethodAllowlist::KNOWN_MUTATING`, so 58 cases execute); no paid AI call is made; no live data deleted; missing data is never rendered as zero (`Unavailable` carries the reason instead); and no runtime file names a real Odoo tenant (`tests/Architecture/NoLiveOdooHostTest.php`) |

---

## What is still open

All sixteen are recorded in full, with evidence, in `docs/v2.1/VERIFICATION_GAP_REGISTER.md`.
**No total is copied from that register into this document.** Its rows are being re-stated in
this cycle — a row's state changes as the work closes it — and a total transcribed here would be
stale the moment it was written, which is how three delivery documents came to quote three
different totals for the same register. The sixteen below are what this document has re-derived
against the tree and stands behind; the register's own arithmetic is read there. Three of its
open rows are deliberately not expanded here, because this document has not re-derived them:
`no-connection-selection-in-the-global-switcher`, `metric-unavailable-details-are-english-only`
and `dashboard-store-silently-ignores-shared`. A fourth, the terminology row, is §15's two
remaining exceptions above and is counted there rather than twice.

Eight of the sixteen are limitations named elsewhere in this document or in the report: the
capped customer document history (§21); three AI shortfalls (§41 — multi-step reasoning is a
tool loop, no answer export, no document comparison); two caching gaps (§48 — panels and reports
still fold in PHP, and an uncached dashboard folds on each request); verification not being
independent of implementation (§50); and the live Odoo host remaining in this repository's git
history (§2 — the runtime half is fixed and tested, the disclosure half is the owner's call,
below).

Two more were opened by this cycle's own work on §27, and both are interface defects rather than
boundary defects — the server refuses correctly in each case:

| Finding | What it is |
|---|---|
| `neither-client-knows-the-six-narrowed-keys` | `router.js`'s `meta.permission`, `SideNav.vue`, `AssistantPage.vue`, `admin/PermissionCenterPage.vue` and `mobile/lib/ui/screens/shell_screen.dart` gate `/subscriptions` on `sales.view` (`router.js:65-68`), `/outlook` on `dashboard.view` (`:35-38`), `/what-if` on `finance.view` (`:90-93`), `/admin/tax` on `admin.manage_settings` (`:159`), and the assistant's attach and microphone controls on `ai.use`. A reader without `ai.use_attachments` or `ai.use_voice` is therefore offered the control and then refused by the server. The boundary holds; the screen is worse than it should be. |
| `permission-centre-does-not-surface-refinements` | A refinement is offered to the owner as an ordinary row with no sign that it needs its parent (§28). |

The other six are:

| Finding | What it is |
|---|---|
| `prompt-names-not-minimised` | Some prompt scaffolding reaches the provider without passing through the minimiser. |
| `askedabout-templates-asserted-only-by-length` | A test checks the template count, not the template contents. |
| `refused-functions-one-cell-from-re-refusal` | One unpriceable cell sends a whole product ranking to the bounded PHP fold. The refusal now gives the true reason; deferring per group rather than per query is left open as a semantics decision. |
| `customer-analysis-not-specialised` | The AI answers customer questions from the general analysis path, not a customer specialist. |
| `product-analysis-not-specialised` | The same, for products. |
| `gross-profit-unit-consistency` | Gross profit mixes quantities whose units are not reconciled. |

None of the sixteen touches company isolation, connection isolation or the read-only Odoo
guarantee — the two §27 defects above are the closest to the boundary, and in both of them the
server refuses correctly while the screen offers what the server will refuse. One of the sixteen,
`gross-profit-unit-consistency`, **does** bear on the correctness of a
financial figure: if `purchase_price` is denominated in the product's stock unit rather than the
line's, gross profit and cost of sales are wrong on any line sold in a non-default unit. That is
stated here rather than smoothed over, because an earlier draft of this document and of the
Arabic report both claimed no open item touched financial correctness while naming this one four
lines later. Each of the sixteen is a defect or a shortfall, recorded as one, and none is presented
as an owner prerequisite — but this one needs an answer from Odoo's documentation or from the
owner before it can be fixed rather than merely described.

## Decisions only the owner can make

1. Does a higher `average_purchase_order_value` read as better or worse? Until answered, the
   metric is shown without a direction.
2. Should supplier lead time be the entered figure or the measured one (`SMART_REORDER.md` §3)?
3. Which of the two returns measures should a screen headed simply "returns" show? **Both are
   built and both are tested** — `returned_qty` and `returned_value` read posted credit notes,
   `returned_goods_qty` and `returned_goods_movements` read completed goods movements Odoo marked
   as customer returns, and `ReturnedGoodsQueryTest::the_two_returns_figures_do_not_claim_to_be_the_same_thing`
   holds them apart. This is a labelling preference, not a missing feature; an earlier draft of
   this document called it the latter.
4. Authorisation to spend on real AI providers, which §40's cross-model comparison needs.
5. Authorisation to reach the owner's own Odoo installations, which §53's remaining matrix
   rows need.
