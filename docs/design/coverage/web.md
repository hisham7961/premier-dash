# Every surface of the web

Written by `node docs/design/coverage.mjs`; nothing here is typed by hand. The marks of a line: r rethought, s seen, w whole, k works, j judged by another; a dot is open. What stands under a line is seen only there and is spoken of in it.

| Kind | Web | Phone | A line of its own | Done |
|---|--:|--:|--:|--:|
| Pages | 428 | 0 | 428 | 0 |
| Rows of tabs | 94 | 29 | 66 | 0 |
| Dialogs and forms over a page | 719 | 0 | 345 | 1 |
| Questions before an act | 155 | 3 | 80 | 0 |
| Forms in a page | 56 | 20 | 36 | 4 |
| Filters and searches | 144 | 2 | 91 | 0 |
| Side panels | 38 | 0 | 32 | 0 |
| Steps and wizards | 38 | 0 | 20 | 0 |
| Outside pages | 23 | 0 | 23 | 20 |
| Pages of an error | 1 | 0 | 1 | 1 |
| Files made by an act | 35 | 0 | 35 | 11 |
| Kinds of file | 9 | 0 | 9 | 0 |
| Letters and notices | 4 | 0 | 4 | 0 |
| Phone screens | 0 | 455 | 455 | 3 |
| Phone sheets | 0 | 257 | 131 | 0 |
| Phone pickers | 0 | 11 | 7 | 0 |
| Parts | 1745 | 1569 | 2166 | 5 |
| Tables | 33 | 0 | 21 | 0 |
| Drawings | 13 | 10 | 21 | 0 |
| All | 3535 | 2356 | 3971 | 53 |

19 that the release before had and this one has not.

| Center | Web | Phone | Parts | Open lines |
|---|--:|--:|--:|--:|
| Entrance (`entrance`) | 37 | 16 | 17 | 27 |
| Dashboard and analysis (`dashboard`) | 36 | 51 | 201 | 210 |
| Forecasts and planning (`forecasts`) | 14 | 4 | 13 | 8 |
| Finance (`finance`) | 57 | 21 | 51 | 74 |
| Treasury (`treasury`) | 10 | 3 | 12 | 5 |
| Sales (`sales`) | 7 | 2 | 6 | 6 |
| Customers (`customers`) | 8 | 3 | 3 | 5 |
| Stock and products (`stock`) | 7 | 3 | 4 | 7 |
| Supply (`supply`) | 10 | 10 | 2 | 18 |
| AI assistant and notices (`assistant`) | 12 | 11 | 16 | 24 |
| Legal: audit and closing (`closing`) | 42 | 24 | 83 | 72 |
| Legal and compliance (`legal`) | 579 | 268 | 901 | 852 |
| Strategy (`strategy`) | 77 | 137 | 379 | 489 |
| AI workforce and virtual office (`workforce`) | 72 | 108 | 313 | 314 |
| Enterprise center (V7) (`enterprise`) | 233 | 74 | 298 | 295 |
| Settings and administration (`settings`) | 79 | 38 | 65 | 56 |
| Between the centers (`shared`) | 464 | 4 | 1006 | 1475 |

## Entrance (34 lines, 4 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| r···j | `web:login` | T15 Gate | `/login`, not reached: it led to dashboard | sending, refused, waiting |
| | `form:LoginPage`*, `form:LoginPage~2`* | form | in it | |
| r···j | `web:password` | T15 Gate | `/password`, not reached: it led to dashboard | sending, done, refused, waiting |
| | `form:ForcePasswordPage`* | form | in it | |
| r···j | `web:unreached` | T15 Gate | `/unreached`, not reached: it led to dashboard | sending, done, waiting |
| r···j | `web:forbidden` | T15 Gate | `/forbidden` | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| r···j | `web:not-found` | T15 Gate | `/:pathMatch(.*)*` | loading, error, forbidden, offline, old, missing, empty, sending, done, refused, waiting |
| | `part:strategy/FirstPage`* | part | in it | |
| rswkj | `form:InvitationPage` | form | outside/InvitationPage.vue, not reached: it is no part of a page |  |
| rswkj | `form:RecoverPage` | form | outside/RecoverPage.vue, not reached: it is no part of a page |  |
| rswkj | `form:RecoverPage~2` | form | outside/RecoverPage.vue, not reached: it is no part of a page |  |
| rswkj | `form:StopRecoveryPage` | form | outside/StopRecoveryPage.vue, not reached: it is no part of a page |  |
| rswkj | `outside:InvitationPage` | outside | outside/InvitationPage.vue | loading, error, ended, done |
| rswkj | `outside:RecoverPage` | outside | outside/RecoverPage.vue | loading, error, ended, done |
| rswkj | `outside:RoomPage` | outside | outside/RoomPage.vue | loading, error, ended, done |
| rswkj | `outside:StopRecoveryPage` | outside | outside/StopRecoveryPage.vue | loading, error, ended, done |
| rswkj | `view:app` | outside | backend/resources/views/app.blade.php |  |
| rswkj | `view:403` | outside | backend/resources/views/errors/403.blade.php |  |
| rswkj | `view:404` | outside | backend/resources/views/errors/404.blade.php |  |
| rswkj | `view:419` | outside | backend/resources/views/errors/419.blade.php |  |
| rswkj | `view:429` | outside | backend/resources/views/errors/429.blade.php |  |
| rswkj | `view:4xx` | outside | backend/resources/views/errors/4xx.blade.php |  |
| rswkj | `view:500` | outside | backend/resources/views/errors/500.blade.php |  |
| rswkj | `view:503` | outside | backend/resources/views/errors/503.blade.php |  |
| rswkj | `view:5xx` | outside | backend/resources/views/errors/5xx.blade.php |  |
| rswkj | `view:layout` | outside | backend/resources/views/errors/layout.blade.php |  |
| rswkj | `view:current` | outside | backend/resources/views/house/current.blade.php |  |
| rswkj | `view:mark` | outside | backend/resources/views/house/mark.blade.php |  |
| rswkj | `view:noscript` | outside | backend/resources/views/house/noscript.blade.php |  |
| rswkj | `view:plain` | outside | backend/resources/views/house/plain.blade.php |  |
| rswkj | `view:legal` | outside | backend/resources/views/legal.blade.php |  |
| ····· | `view:notice` | outside | backend/resources/views/letters/notice.blade.php |  |
| rswkj | `view:outside` | outside | backend/resources/views/outside.blade.php |  |
| ····· | `view:letters` | outside | backend/resources/views/paper/letters.blade.php |  |
| ····· | `view:report` | outside | backend/resources/views/paper/report.blade.php |  |
| rswkj | `error:server` | error | backend/bootstrap/app.php | 404, 403, 419, 429, 500, 503 |
| rswkj | `file:GuestRoom.take` | file | `/api/v1/outside/room/documents/{document}/copy` |  |

## Dashboard and analysis (16 lines, 43 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| r···j | `web:decisions` | T4 Work queue | `/insights/decisions` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `part:insights/DecisionRows`* | part | in it | |
| r···j | `web:dashboard` | T1 Command view | `/` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `part:current/River`, `part:marks/DotField`, `part:marks/Hills`, `part:marks/Twin`* | part | in it | |
| r···j | `web:statistics` | T2 Analysis | `/statistics` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:StatisticsPage.section` | tabs | in it | |
| | `dialog:records.filters` | dialog | in it | |
| | `part:StatisticsPanelCard`, `part:layout/Wall`* | part | in it | |
| r···j | `web:explorer` | T8 Workbench | `/explorer` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:explorer.saveTitle` | dialog | in it | |
| r···j | `web:insights` | T4 Work queue | `/insights` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `form:FindingReading` | form | in it | |
| | `part:marks/Orbit` | part | in it | |
| r···j | `web:abc` | T2 Analysis | `/abc` | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| | `filter:AbcPage` | filter | in it | |
| | `part:abc/FewAndMuch` | part | in it | |
| r···j | `web:subscriptions` | T2 Analysis | `/subscriptions` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:SubscriptionsPage.view` | tabs | in it | |
| | `part:charts/HeatGrid`* | table | in it | |
| | `part:marks/Reaches`* | part | in it | |
| r···j | `web:reports` | T6 Paper | `/reports` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:reports.saveTitle`, `dialog:reports.scheduleTitle@ReportsPage` | dialog | in it | |
| | `filter:Library` | filter | in it | |
| | `part:LedgerTable` | table | in it | |
| | `part:UiCard`, `part:records/Against`, `part:reports/Deliveries`*, `part:reports/ReportHead` | part | in it | |
| r···j | `web:targets` | T3 Register | `/targets` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:app.delete@TargetsPage`, `dialog:targets.editTarget` | dialog | in it | |
| r···j | `web:exports` | T3 Register | `/exports` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `filter:ExportsPage` | filter | in it | |
| r·wkj | `web:definitions` | T3 Register | `/definitions` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `filter:DefinitionsPage` | filter | in it | |
| r···j | `web:dashboards` | T8 Workbench | `/dashboards` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:builder.settings`*, `dialog:builder.reset`*, `dialog:builder.create` | dialog | in it | |
| | `filter:SizePicker`*, `filter:WidgetSettings`*, `filter:WhichPart`* | filter | in it | |
| | `panel:Workbench`* | panel | in it | |
| | `part:DashboardWidget`*, `part:builder/KindSketch`*, `part:builder/PlanCells`, `part:enterprise/dashboard/PartOfAView`*, `part:insights/WaitingInShort`*, `part:legal/LegalBrief`*, `part:strategy/office/TowerInShort`* | part | in it | |
| rswkj | `file:Analytics.export` | file | `/api/v1/analytics/query/export` |  |
| rswkj | `file:Export.index` | file | `/api/v1/exports` |  |
| rswkj | `file:Export.store` | file | `/api/v1/exports` |  |
| rswkj | `file:Export.download` | file | `/api/v1/exports/download/{token}` |  |

## Forecasts and planning (7 lines, 17 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| r···j | `web:outlook` | T2 Analysis | `/outlook` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `filter:OutlookAsk`* | filter | in it | |
| r···j | `web:budgets` | T2 Analysis | `/budgets` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `part:VarianceText`, `part:planning/PlanPeriods`* | part | in it | |
| r···· | `web:what-if` | T8 Workbench | `/what-if` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:AskTheBusiness.choice.value` | tabs | in it | |
| | `dialog:enterprise.whatif.keepTitle`*, `dialog:enterprise.whatif.board`* | dialog | in it | |
| | `dialog:enterprise.whatif.forget` | question | in it | |
| | `filter:BusinessQuestions` | filter | in it | |
| | `part:enterprise/whatif/AskTheBusiness`, `part:enterprise/whatif/CaseBlocks`*, `part:enterprise/whatif/CasesDrawn`*, `part:enterprise/whatif/KeptScenario`*, `part:enterprise/whatif/KeptScenarios`, `part:enterprise/whatif/LeverRows` | part | in it | |
| r···j | `web:reorder` | T2 Analysis | `/reorder` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:reorder.record.*`* | dialog | in it | |
| | `part:planning/BuyingDecision`*, `part:planning/ReorderLimits`* | part | in it | |
| rswkj | `file:Reorder.export` | file | `/api/v1/analytics/reorder/export` |  |
| rswkj | `file:WhatIf.export` | file | `/api/v1/analytics/what-if/scenarios/export` |  |
| rswkj | `file:Budget.export` | file | `/api/v1/budgets/export` |  |

## Finance (38 lines, 34 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| r···j | `web:consolidation.line` | T5 Record | `/finance/consolidation/:group/reports/:report/lines/:line` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `filter:GroupLinePage` | filter | in it | |
| r···j | `web:consolidation.part` | T5 Record | `/finance/consolidation/:group/reports/:report/parts/:part` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:consolidation.report` | T6 Paper | `/finance/consolidation/:group/reports/:report` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:ReportStatement.shown`, `tabs:GroupReportPage.view` | tabs | in it | |
| | `dialog:consolidation.report.save` | dialog | in it | |
| | `part:consolidation/LineParts`, `part:consolidation/ReportAgreement`, `part:consolidation/ReportBasis`, `part:consolidation/ReportCompanies`, `part:consolidation/ReportLead`, `part:consolidation/ReportStatement` | part | in it | |
| r·w·j | `web:consolidation.entry` | T5 Record | `/finance/consolidation/:group/entries/:paper` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r·wkj | `web:consolidation.structure` | T13 Structure | `/finance/consolidation/:group/structures/:paper` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r·wkj | `web:consolidation.policy` | T9 Settings | `/finance/consolidation/:group/policies/:paper` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r·wkj | `web:consolidation.chart` | T13 Structure | `/finance/consolidation/:group/charts/:paper` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····j | `web:consolidation.reports` | T6 Paper | `/finance/consolidation/:group/reports` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:GroupReportsPage.filters.kind@GroupReportsPage`, `tabs:GroupReportsPage.filters.kind@GroupReportsPage~2`, `tabs:GroupReportsPage.filters.kind@GroupReportsPage~3` | tabs | in it | |
| r···j | `web:consolidation.matches` | T3 Register | `/finance/consolidation/:group/matches` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:GroupMatchesPage.state` | tabs | in it | |
| | `dialog:consolidation.contacts.settleTitle`, `dialog:consolidation.matches.verifyTitle`*, `dialog:consolidation.matches.refuseTitle`*, `dialog:consolidation.matches.findTitle` | dialog | in it | |
| | `part:consolidation/GroupContacts`, `part:consolidation/LoneDocuments`, `part:consolidation/MatchReading` | part | in it | |
| r···j | `web:consolidation.entries` | T3 Register | `/finance/consolidation/:group/entries` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:consolidation.structures` | T13 Structure | `/finance/consolidation/:group/structures` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:consolidation.policies` | T9 Settings | `/finance/consolidation/:group/policies` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:consolidation.charts` | T13 Structure | `/finance/consolidation/:group/charts` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:consolidation.group` | T1 Command view | `/finance/consolidation/:group` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:consolidation.overview.add`, `dialog:consolidation.overview.rename` | dialog | in it | |
| | `dialog:consolidation.overview.removeTitle`, `dialog:consolidation.overview.putAwayTitle` | question | in it | |
| | `part:consolidation/GroupGoverns` | part | in it | |
| r···j | `web:account-kinds` | T9 Settings | `/finance/account-kinds` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:accountKinds.propose` | dialog | in it | |
| | `part:accounts/KindLead` | part | in it | |
| r···j | `web:consolidation` | T3 Register | `/finance/consolidation` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:consolidation.groups.new` | dialog | in it | |
| | `part:consolidation/GroupResult` | part | in it | |
| r·wkj | `web:invoice` | T5 Record | `/invoices/:id` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| rs··j | `web:finance` | T2 Analysis | `/finance` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `part:charts/Statement`, `part:marks/Ages`, `part:marks/Course` | part | in it | |
| r···j | `web:invoices` | T3 Register | `/invoices` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `filter:InvoicesPage`* | filter | in it | |
| rsw·j | `dialog:consolidation.chart.changeTitle` | dialog | components/consolidation/ChartPaper.vue, on 7 pages |  |
| rsw·j | `dialog:consolidation.chart.removeTitle` | question | components/consolidation/ChartPaper.vue, on 7 pages |  |
| rsw·j | `dialog:consolidation.structure.stateTitle` | dialog | components/consolidation/StructurePaper.vue, on 7 pages, not reached: its page has more to press than one visit presses |  |
| rsw·j | `dialog:consolidation.structure.newPair` | dialog | components/consolidation/StructurePaper.vue, on 7 pages, not reached: its page has more to press than one visit presses |  |
| rsw·j | `dialog:consolidation.structure.forgetTitle` | question | components/consolidation/StructurePaper.vue, on 7 pages, not reached: its page has more to press than one visit presses |  |
| rsw·j | `dialog:consolidation.drafting.changePolicy` | dialog | composables/usePaperDrafting.js, on 8 pages |  |
| rsw·j | `dialog:consolidation.drafting.changeDay` | dialog | composables/usePaperDrafting.js, on 8 pages, not reached: its page has more to press than one visit presses |  |
| rsw·j | `dialog:consolidation.drafting.new.entries` | question | composables/usePaperDrafting.js, on 8 pages |  |
| rsw·j | `dialog:consolidation.drafting.changeEntry@usePaperDrafting` | dialog | composables/usePaperDrafting.js, on 8 pages |  |
| rsw·j | `dialog:consolidation.drafting.changeEntry@usePaperDrafting~2` | question | composables/usePaperDrafting.js, on 8 pages |  |
| rsw·j | `dialog:consolidation.drafting.reverse` | dialog | composables/usePaperDrafting.js, on 8 pages |  |
| rswkj | `dialog:consolidation.ask.title` | dialog | composables/useReportAsking.js, on 2 pages |  |
| rsw·j | `dialog:consolidation.paper.putUpTitle` | dialog | pages/consolidation/PaperPage.vue, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rsw·j | `dialog:consolidation.paper.takeBackTitle` | dialog | pages/consolidation/PaperPage.vue, on 4 pages |  |
| rsw·j | `dialog:consolidation.paper.approveTitle` | dialog | pages/consolidation/PaperPage.vue, on 4 pages |  |
| rsw·j | `dialog:consolidation.paper.refuseTitle` | dialog | pages/consolidation/PaperPage.vue, on 4 pages |  |
| rsw·j | `dialog:consolidation.paper.dropTitle` | question | pages/consolidation/PaperPage.vue, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rsw·j | `filter:ChartPlacings` | filter | components/consolidation/ChartPlacings.vue, on 7 pages |  |
| rs··j | `file:Report.export` | file | `/api/v1/finance/consolidation/groups/{group}/reports/{run}/export` |  |

## Treasury (3 lines, 13 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| r·wkj | `web:payment` | T5 Record | `/payments/:id` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:cash-flow` | T2 Analysis | `/cash-flow` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:CashFlowPage.horizon`, `tabs:CashFlowPage.basis`, `tabs:CashFlowPage.scenario`, `tabs:CashFlowPage.every` | tabs | in it | |
| | `dialog:cashFlow.planned.takeOut`* | question | in it | |
| | `dialog:cashFlow.planned.add` | dialog | in it | |
| | `part:charts/Balance`, `part:legal/LegalPayments`, `part:legal/scenario/ScenarioPayments`*, `part:legal/tax/TaxPayments`, `part:planning/PlannedCash` | part | in it | |
| r···j | `web:payments` | T3 Register | `/payments` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `filter:PaymentsPage` | filter | in it | |
| | `part:records/Counted` | part | in it | |

## Sales (3 lines, 9 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| r···j | `web:order` | T5 Record | `/orders/:id` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:sales` | T2 Analysis | `/sales` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:HeatCalendar.told`* | question | in it | |
| | `filter:RankingPanel` | filter | in it | |
| | `panel:RankingPanel` | panel | in it | |
| | `part:CalendarHeatmap`, `part:RankingPanel` | drawing | in it | |
| | `part:WeekShares`*, `part:charts/HeatCalendar` | part | in it | |
| r···j | `web:orders` | T3 Register | `/orders` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `filter:OrdersPage`* | filter | in it | |
| | `part:records/Horizon`* | part | in it | |

## Customers (2 lines, 9 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| r···j | `web:customer` | T5 Record | `/customers/:id` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:CustomerDetailPage.tab` | tabs | in it | |
| | `filter:CustomerProductsPanel` | filter | in it | |
| | `panel:CustomerProductsPanel` | panel | in it | |
| | `part:CustomerStanding` | part | in it | |
| r···j | `web:customers` | T3 Register | `/customers` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:CustomersPage.view@CustomersPage`, `tabs:CustomersPage.view@CustomersPage~2` | tabs | in it | |
| | `filter:CustomersPage` | filter | in it | |
| | `part:CustomerSegments`, `part:current/Shoal`* | part | in it | |

## Stock and products (4 lines, 7 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| r···j | `web:product` | T5 Record | `/products/:id` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `part:legal/products/ProductMarketsCard`, `part:legal/products/SoldWithoutAFile` | part | in it | |
| r···j | `web:inventory` | T2 Analysis | `/inventory` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:products` | T3 Register | `/products` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `filter:ProductsPage` | filter | in it | |
| r···j | `web:stock` | T3 Register | `/stock` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:StockPage.tab` | tabs | in it | |
| | `filter:StockPage` | filter | in it | |
| | `part:inventory/ItemPlaces`, `part:inventory/StockItemRow` | part | in it | |

## Supply (6 lines, 4 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| r···j | `web:purchase-order` | T5 Record | `/purchase-orders/:id` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:supplier` | T5 Record | `/suppliers/:id` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:SupplierDetailPage.tab` | tabs | in it | |
| r···j | `web:delivery` | T5 Record | `/deliveries/:id` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:purchase-orders` | T3 Register | `/purchase-orders` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `filter:PurchaseOrdersPage` | filter | in it | |
| r···j | `web:suppliers` | T3 Register | `/suppliers` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `filter:SuppliersPage` | filter | in it | |
| r···j | `web:deliveries` | T3 Register | `/deliveries` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `filter:DeliveriesPage` | filter | in it | |

## AI assistant and notices (7 lines, 11 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| ····j | `web:assistant` | T11 Conversation | `/assistant` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:assistant.fileRemove`, `dialog:assistant.delete`* | question | in it | |
| | `form:AssistantPage` | form | in it | |
| | `part:assistant/EarlierTalks`, `part:assistant/FilesAsked`*, `part:assistant/ThinkingStream`* | part | in it | |
| r···j | `web:notifications` | T4 Work queue | `/notifications` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:NotificationsPage.only` | tabs | in it | |
| | `form:AlertRule` | form | in it | |
| | `part:notices/DaysAndHours`*, `part:notices/WaitingAlerts`*, `part:notices/WaysToArrive` | part | in it | |
| rswkj | `file:AiChat.download` | file | `/api/v1/ai/conversations/attachments/{attachment}/download` |  |
| rs··j | `letter:email` | letter | backend/app/Domain/Notifications/Channels/EmailChannel.php | 49 kinds |
| rs··j | `letter:inapp` | letter | backend/app/Domain/Notifications/Channels/InAppChannel.php | 49 kinds |
| rs··j | `letter:push` | letter | backend/app/Domain/Notifications/Channels/PushChannel.php | 49 kinds |
| rs··j | `letter:whatsapp` | letter | backend/app/Domain/Notifications/Channels/WhatsAppChannel.php | 49 kinds |

## Legal: audit and closing (11 lines, 62 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| r···j | `web:legal.audit.finding` | T5 Record | `/legal/audit/findings/:finding` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `dialog:legal.audit.finding.explain` | dialog | in it | |
| r···j | `web:legal.audit.year` | T5 Record | `/legal/audit/years/:year(\d{4})` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| r···j | `web:legal.audit.comparison` | T10 Comparison | `/legal/audit/periods/:run` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `part:legal/audit/DutiesByYear`*, `part:legal/audit/DutyYears`*, `part:legal/audit/PeriodFinding`, `part:legal/audit/RecordBesideRule`* | part | in it | |
| r···j | `web:legal.audit.check` | T5 Record | `/legal/audit/checks/:check` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `tabs:AuditCheckPage.state` | tabs | in it | |
| | `form:CheckAgain` | form | in it | |
| | `part:legal/audit/FigureRows`*, `part:legal/audit/LastRun` | part | in it | |
| r···j | `web:legal.closing.people` | T3 Register | `/legal/closing/people` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `dialog:legal.closing.people.give` | dialog | in it | |
| | `part:legal/closing/PartsOfPeople`* | part | in it | |
| r···j | `web:legal.closing.period` | T5 Record | `/legal/closing/:period` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `tabs:ClosingPeriodPage.view` | tabs | in it | |
| | `dialog:legal.closing.advice.add`, `dialog:legal.closing.checks.explainTitle`, `dialog:legal.closing.documents.attach`, `dialog:legal.closing.exceptions.ask`, `dialog:legal.closing.exceptions.accept`*, `dialog:legal.closing.exceptions.refuse`, `dialog:legal.closing.missing.ask`, `dialog:ClosingMissing.subject`*, `dialog:legal.closing.signing.nameOne`, `dialog:legal.closing.signing.reopen`, `dialog:ClosingWork.complete`*, `dialog:useClosingActs.sign`*, `dialog:useClosingActs.turnDown`*, `dialog:legal.closing.signing.takeBack` | dialog | in it | |
| | `dialog:ClosingAdvice.untie`*, `dialog:legal.closing.checks.withdrawTitle`*, `dialog:legal.closing.documents.removeTitle`, `dialog:legal.closing.versions.make`, `dialog:ClosingStanding.ask`*, `dialog:legal.closing.work.undoTitle`* | question | in it | |
| | `part:legal/closing/ClosingAdvice`*, `part:legal/closing/ClosingChecks`, `part:legal/closing/ClosingDocuments`*, `part:legal/closing/ClosingExceptions`*, `part:legal/closing/ClosingFigures`, `part:legal/closing/ClosingMissing`*, `part:legal/closing/ClosingPackages`, `part:legal/closing/ClosingParts`*, `part:legal/closing/ClosingPast`, `part:legal/closing/ClosingSigning`*, `part:legal/closing/ClosingStanding`, `part:legal/closing/ClosingStatements`, `part:legal/closing/ClosingWork`, `part:legal/closing/SignedOn`, `part:legal/closing/TheWay`* | part | in it | |
| r···j | `web:legal.audit` | T12 Calendar and timeline | `/legal/audit` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `tabs:AuditPage.view`* | tabs | in it | |
| | `dialog:legal.audit.file.title`, `dialog:legal.audit.years.lookBackTitle`, `dialog:legal.audit.law.compare` | dialog | in it | |
| | `filter:AuditBar` | filter | in it | |
| | `part:legal/audit/AuditBooks`*, `part:legal/audit/AuditFile`*, `part:legal/audit/AuditNow`, `part:legal/audit/AuditPeriods`, `part:legal/audit/AuditYears`, `part:legal/audit/LookBack`*, `part:legal/audit/OwnChecks`, `part:legal/audit/StartComparison`* | part | in it | |
| r···j | `web:legal.closing` | T3 Register | `/legal/closing` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `dialog:legal.closing.open.title` | dialog | in it | |
| | `part:legal/closing/YearOfBooks`* | part | in it | |
| rs··j | `dialog:legal.audit.finding.ask` | dialog | components/legal/audit/AskDialog.vue, on 2 pages |  |
| rswkj | `file:ClosingDocument.download` | file | `/api/v1/legal/closing/documents/{document}/download` |  |
| rswkj | `file:ClosingPackage.download` | file | `/api/v1/legal/closing/packages/{package}/download` |  |

## Legal and compliance (267 lines, 641 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| r···j | `web:legal.by-country-records` | T3 Register | `/legal/cross-border/by-country/records` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `part:legal/crossBorder/DealingLedger`* | part | in it | |
| r···j | `web:legal.rule.write` | T7 Form and steps | `/legal/rules/packs/:pack/write`, not reached: it led to legal.pack | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `tabs:ConditionEditor.node.op`* | tabs | in it | |
| | `dialog:legal.law.caseOf`*, `dialog:legal.law.lookAt`* | dialog | in it | |
| | `form:WriteRulePage`* | form | in it | |
| | `part:legal/law/CasesEditor`*, `part:legal/law/ConditionEditor`*, `part:legal/law/RuleSoFar`*, `part:legal/law/SaidConditions`* | part | in it | |
| r···j | `web:legal.guardrail-policy-write` | T7 Form and steps | `/legal/guardrails/policies/:policy(\d+\|new)/write` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `filter:GuardrailPolicyForm` | filter | in it | |
| r···j | `web:legal.pack` | T5 Record | `/legal/rules/packs/:pack` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.law.raisePair`, `dialog:legal.law.mergeThem`*, `dialog:legal.law.keepApart`*, `dialog:legal.law.takeBack`, `dialog:legal.law.newVersion`, `dialog:legal.law.newFrom`, `dialog:legal.source.correctOf@PackPage`, `dialog:legal.law.withdrawOf` | dialog | in it | |
| | `filter:PackChanges` | filter | in it | |
| | `part:legal/law/NextStep`*, `part:legal/law/PackEffect`, `part:legal/law/PackInForce`*, `part:legal/law/PackRules`, `part:legal/law/RulePairs`*, `part:legal/law/TriedOut`, `part:legal/law/VersionsAlong`* | part | in it | |
| r···j | `web:legal.rule` | T5 Record | `/legal/rules/versions/:version` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.law.cite`, `dialog:legal.law.answerFor` | dialog | in it | |
| | `dialog:legal.law.unciteOf`* | question | in it | |
| | `steps:RuleLead`* | steps | in it | |
| | `part:legal/law/TextsBehind`, `part:legal/law/TryRule` | part | in it | |
| r···j | `web:legal.change` | T5 Record | `/legal/sources/changes/:change` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.change.correct`, `dialog:legal.change.ask`*, `dialog:legal.change.accept`*, `dialog:legal.change.refuse`*, `dialog:legal.change.recordNew`, `dialog:legal.change.propose`, `dialog:legal.change.followOf`, `dialog:legal.change.leaveOf` | dialog | in it | |
| | `panel:ChangePage` | panel | in it | |
| | `part:legal/source/ChangeReading`, `part:legal/source/WhatToDo`, `part:legal/source/WhomItConcerns` | part | in it | |
| r···j | `web:legal.taxWorking` | T5 Record | `/legal/tax-position/workings/:working`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| r···j | `web:legal.scenarioCompare` | T8 Workbench | `/legal/simulator/compare/:scenarios([\d,]+)` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| r···j | `web:legal.review` | T5 Record | `/legal/workspace/reviews/:review` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `steps:ReviewPage` | steps | in it | |
| | `part:legal/workspace/ReviewStep` | part | in it | |
| r···j | `web:legal.officerRun` | T11 Conversation | `/legal/officer/runs/:run` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `steps:OfficerRunPage` | steps | in it | |
| | `part:legal/officer/OfficerStep` | part | in it | |
| r···j | `web:legal.guardrail-decision` | T5 Record | `/legal/guardrails/decisions/:decision` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.guardrail.takeBack` | dialog | in it | |
| | `part:legal/guardrails/SinceThen`* | part | in it | |
| r···j | `web:legal.guardrail-policy` | T9 Settings | `/legal/guardrails/policies/:policy` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.guardrail.acts.*.act`* | dialog | in it | |
| | `part:legal/guardrails/PolicyWords` | part | in it | |
| r···j | `web:legal.contractText` | T6 Paper | `/legal/documents/contracts/:text` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `dialog:legal.contractText.fill.do`*, `dialog:legal.letter.approval.ask@ContractTextPage`, `dialog:legal.contractText.end.signed`*, `dialog:legal.contractText.end.aside`, `dialog:legal.contractText.model.ask`* | dialog | in it | |
| | `form:ClauseWriting`* | form | in it | |
| | `part:legal/contracts/ClauseWords`, `part:legal/contracts/ContractAside`, `part:legal/contracts/ContractStanding` | part | in it | |
| r···j | `web:legal.product-file` | T5 Record | `/legal/products/files/:file` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `dialog:legal.products.file.addClass`, `dialog:legal.products.file.correctClass`, `dialog:legal.products.file.endClass`, `dialog:legal.products.file.updateResearch`, `dialog:legal.products.file.addPaper`, `dialog:legal.products.file.paperKind.*`*, `dialog:legal.products.file.addParty`, `dialog:legal.products.file.endRole`, `dialog:legal.products.file.coverCertificate`, `dialog:legal.products.file.addLabel`, `dialog:legal.products.file.addSafety`, `dialog:legal.products.file.addLimit`, `dialog:legal.products.file.suggest`, `dialog:legal.products.file.rejectTitle`* | dialog | in it | |
| | `part:legal/products/FileBeside`*, `part:legal/products/FileStanding`, `part:legal/products/MarketAskRows`*, `part:legal/products/MarketAsks`*, `part:legal/products/MarketClaims`, `part:legal/products/MarketLabel`, `part:legal/products/MarketPapers`, `part:legal/products/MarketPeople`, `part:legal/products/MarketReads`* | part | in it | |
| r···j | `web:legal.product-recall` | T5 Record | `/legal/products/recalls/:recall` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.products.recalls.move`, `dialog:legal.products.recalls.widen`, `dialog:legal.products.recalls.addText` | dialog | in it | |
| | `dialog:legal.shared.askApproval@ProductRecallPage`, `dialog:legal.products.recalls.useApproval`*, `dialog:legal.products.recalls.withdrawText` | question | in it | |
| | `part:legal/products/CaseBatches`*, `part:legal/products/CaseTexts`* | part | in it | |
| r···j | `web:legal.product-report` | T6 Paper | `/legal/products/reports/:report` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.products.reports.move`, `dialog:legal.products.reports.correct` | dialog | in it | |
| r···j | `web:legal.crossing-document` | T5 Record | `/legal/cross-border/documents/:id` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| r···j | `web:legal.crossing-class` | T5 Record | `/legal/cross-border/classes/:id` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| ····j | `web:legal.related-party` | T5 Record | `/legal/cross-border/related-parties/:id` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `part:legal/crossBorder/LedgerTable` | table | in it | |
| | `part:legal/crossBorder/LedgerTotals`, `part:legal/crossBorder/PairRows`, `part:legal/crossBorder/PartyFacts`* | part | in it | |
| r···j | `web:legal.agreement` | T5 Record | `/legal/cross-border/agreements/:id` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `part:legal/crossBorder/EvidenceTable` | table | in it | |
| | `part:legal/crossBorder/ReliefHere`*, `part:legal/crossBorder/WithholdingAnswer` | part | in it | |
| r···j | `web:legal.pricing-file` | T5 Record | `/legal/cross-border/transfer-pricing/:id` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `part:legal/crossBorder/SoldAndBought`* | part | in it | |
| r···j | `web:legal.portal.review` | T15 Gate | `/legal/portal/reviews/:review` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `form:PortalReviewPage` | form | in it | |
| r···j | `web:legal.portal.room` | T15 Gate | `/legal/portal/rooms/:room` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| r···j | `web:legal.filing.report` | T6 Paper | `/legal/filings/reports/:report` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.filing.reports.remove` | question | in it | |
| r···j | `web:legal.filing.form` | T5 Record | `/legal/filings/forms/:form` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.filing.forms.add`, `dialog:legal.filing.forms.removeField` | dialog | in it | |
| | `part:legal/filings/FormDescription`, `part:legal/filings/FormLayouts`*, `part:legal/filings/FormMap`* | part | in it | |
| r···j | `web:legal.filing.layout` | T5 Record | `/legal/filings/layouts/:layout` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.filing.layouts.file`, `dialog:legal.filing.layouts.addRecord`, `dialog:legal.filing.layouts.add` | dialog | in it | |
| | `dialog:legal.filing.layouts.removeRecord`, `dialog:legal.filing.layouts.removePlace`* | question | in it | |
| | `part:legal/filings/FileStrip`*, `part:legal/filings/LayoutFile`, `part:legal/filings/LayoutPlaces`*, `part:legal/filings/LayoutPreview` | part | in it | |
| r···j | `web:legal.filing.taxonomy` | T5 Record | `/legal/filings/taxonomies/:taxonomy` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.filing.taxonomies.changeName` | dialog | in it | |
| | `dialog:legal.filing.taxonomies.removeName`* | question | in it | |
| | `filter:ConceptPicker` | filter | in it | |
| | `part:legal/filings/ConceptForm`, `part:legal/filings/NamesJoined`*, `part:legal/filings/TaxonomyNames` | part | in it | |
| r···j | `web:legal.discovery.duties` | T3 Register | `/legal/discovery/duties` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `filter:WhatAppliesPage` | filter | in it | |
| | `part:legal/duty/AnsweredDuties`, `part:legal/duty/DutyRuleLine`, `part:legal/duty/WhatWouldSettle`* | part | in it | |
| r···j | `web:legal.inbox.everybody` | T4 Work queue | `/legal/inbox/everybody` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `filter:EverybodysWorkPage`* | filter | in it | |
| r···j | `web:legal.taxReconciliation` | T6 Paper | `/legal/tax-position/reconciliation` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `part:legal/tax/MeasureTile`*, `part:legal/tax/MeasuresBeside`* | part | in it | |
| r···j | `web:legal.taxWorkings` | T6 Paper | `/legal/tax-position/workings` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.taxWork.working.keep`* | question | in it | |
| | `part:legal/tax/KeptWorkings`*, `part:legal/tax/WorkingHeld`* | part | in it | |
| r···j | `web:legal.taxAlternatives` | T8 Workbench | `/legal/tax-position/alternatives` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `part:legal/tax/ReliefOffer`* | part | in it | |
| r···j | `web:legal.withholding` | T3 Register | `/legal/other-taxes/withholding` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| r···j | `web:legal.taxStanding` | T2 Analysis | `/legal/tax-registrations/standing` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `part:legal/tax/QuestionsAsked`* | part | in it | |
| r···j | `web:legal.taxMatters` | T3 Register | `/legal/tax-registrations/matters` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `part:legal/tax/MatterStates`* | part | in it | |
| r···j | `web:legal.outside` | T3 Register | `/legal/approvals/outside` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.outside.ask`, `dialog:legal.outside.recordTitle`*, `dialog:legal.outside.doItTitle`* | dialog | in it | |
| r···j | `web:legal.reviews` | T3 Register | `/legal/workspace/reviews` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.workspace.reviews.askTitle` | dialog | in it | |
| r···j | `web:legal.legalHistory` | T12 Calendar and timeline | `/legal/workspace/history` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `filter:HistoryPage` | filter | in it | |
| r···j | `web:legal.contractTexts` | T6 Paper | `/legal/documents/contracts` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `part:legal/contracts/ContractRows`*, `part:legal/contracts/DraftLead`*, `part:legal/contracts/DraftWays`*, `part:legal/contracts/TextList`* | part | in it | |
| r···j | `web:legal.product-recalls` | T3 Register | `/legal/products/recalls` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `part:legal/products/RecallBatches`*, `part:legal/products/RecallWays`* | part | in it | |
| r···j | `web:legal.product-reports` | T6 Paper | `/legal/products/reports` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `part:legal/products/HarmDays`* | part | in it | |
| r···j | `web:legal.product-parties` | T3 Register | `/legal/products/parties` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.products.parties.add`, `dialog:legal.products.parties.addSite`, `dialog:legal.products.parties.addCertificate`, `dialog:legal.products.parties.withdrawTitle` | dialog | in it | |
| | `part:legal/products/SitesWhere`* | part | in it | |
| r···j | `web:legal.industry-coverage` | T3 Register | `/legal/industries/coverage` | loading, error, forbidden, offline, old, off, sending, done, refused, waiting |
| | `part:legal/industries/CoverageBoard`* | part | in it | |
| r···j | `web:legal.supply-kinds` | T3 Register | `/legal/cross-border/classifications` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `part:legal/crossBorder/KindsSaid`* | part | in it | |
| r···j | `web:legal.by-country` | T3 Register | `/legal/cross-border/by-country` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `filter:DealingsPage` | filter | in it | |
| | `part:legal/crossBorder/AmountBar`*, `part:legal/crossBorder/CountryLanes`*, `part:legal/crossBorder/SoldTo`*, `part:legal/crossBorder/TradedLines`*, `part:legal/crossBorder/WhatIsTraded` | part | in it | |
| r···j | `web:legal.presence` | T2 Analysis | `/legal/cross-border/presence` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.crossBorder.presence.correct`, `dialog:legal.crossBorder.presence.askConclusion@usePresenceActs`* | dialog | in it | |
| | `dialog:legal.crossBorder.presence.conclude@usePresenceActs`* | question | in it | |
| | `part:legal/crossBorder/PresenceRows`* | part | in it | |
| r···j | `web:legal.related-parties` | T3 Register | `/legal/cross-border/related-parties` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `part:legal/crossBorder/LinkRows`*, `part:legal/crossBorder/PartyPlates`* | part | in it | |
| r···j | `web:legal.agreements` | T3 Register | `/legal/cross-border/agreements` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `part:legal/crossBorder/AgreementPlates`*, `part:legal/crossBorder/LacksBars`* | part | in it | |
| r···j | `web:legal.transfer-pricing` | T3 Register | `/legal/cross-border/transfer-pricing` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| r···j | `web:legal.entities-compared` | T10 Comparison | `/legal/cross-border/entities` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `part:legal/crossBorder/EntityColumns`, `part:legal/crossBorder/OpenByEntity`* | part | in it | |
| r···j | `web:legal.treaties` | T3 Register | `/legal/cross-border/treaties` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.crossBorder.treaty.record`, `dialog:legal.crossBorder.treaty.addVersion`, `dialog:legal.crossBorder.treaty.changeVersion`, `dialog:legal.crossBorder.treaty.withdraw` | dialog | in it | |
| | `part:legal/crossBorder/TreatyVersions`, `part:legal/crossBorder/TreatyWays`* | part | in it | |
| r···j | `web:legal.engagements` | T3 Register | `/legal/advisors/engagements` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.adviser.engage.title` | dialog | in it | |
| | `part:legal/advisors/EngageDialog`, `part:legal/advisors/MayBeGiven`*, `part:legal/advisors/WaitsUnder`* | part | in it | |
| r···j | `web:legal.portal.reviews` | T15 Gate | `/legal/portal/reviews` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `part:legal/portal/AnswersGiven`* | part | in it | |
| r···j | `web:legal.portal.requests` | T15 Gate | `/legal/portal/requests` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| r···j | `web:legal.portal.notes` | T15 Gate | `/legal/portal/notes` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| r···j | `web:legal.portal.papers` | T15 Gate | `/legal/portal/papers` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.portal.papers.bring` | dialog | in it | |
| r···j | `web:legal.portal.reports` | T15 Gate | `/legal/portal/reports` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| r···j | `web:legal.portal.log` | T15 Gate | `/legal/portal/log` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `part:legal/portal/LoggedDays`* | part | in it | |
| r···j | `web:legal.filing.reports` | T6 Paper | `/legal/filings/reports` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `part:legal/filings/CustomReports`*, `part:legal/filings/PaperShelf`*, `part:legal/filings/ReportNames`* | part | in it | |
| r···j | `web:legal.filing.adjustments` | T3 Register | `/legal/filings/adjustments` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.filing.adjustments.places.recordOf`*, `dialog:legal.filing.adjustments.places.correctOf`*, `dialog:legal.filing.adjustments.places.takeOutOf`*, `dialog:legal.filing.adjustments.*.record`*, `dialog:legal.filing.adjustments.takeOut`* | dialog | in it | |
| | `part:legal/filings/EitherWay`*, `part:legal/filings/PlacesOfProfit`* | part | in it | |
| r···j | `web:legal.filing.forms` | T3 Register | `/legal/filings/forms` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| r···j | `web:legal.filing.taxonomies` | T3 Register | `/legal/filings/taxonomies` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| r···j | `web:legal.filing.connections` | T3 Register | `/legal/filings/connections` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.filing.connections.add`, `dialog:legal.filing.connections.verify`* | dialog | in it | |
| | `dialog:legal.filing.connections.allow`, `dialog:legal.filing.connections.remove` | question | in it | |
| | `part:legal/filings/Sockets`* | part | in it | |
| r···j | `web:legal.engagement` | T5 Record | `/legal/advisors/:entity/engagements/:engagement` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.adviser.assign.act`, `dialog:legal.adviser.assign.takeBack`, `dialog:legal.adviser.ask.title`, `dialog:legal.adviser.answer.title`, `dialog:EngagementPage.answer`*, `dialog:legal.adviser.end.title`, `dialog:legal.adviser.pack.title` | dialog | in it | |
| | `dialog:legal.adviser.ask.takeBack` | question | in it | |
| | `part:legal/advisors/ActivityList`, `part:legal/advisors/AssignedPart`*, `part:legal/advisors/EngagedBeside`*, `part:legal/advisors/NotesPart`, `part:legal/advisors/RequestRows`, `part:legal/advisors/WorkFile`* | part | in it | |
| r···j | `web:legal.entity-file` | T3 Register | `/legal/entities/:entity/from-file/:holds(facts\|evidence\|duties)?` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `form:FileColumns`* | form | in it | |
| r···j | `web:legal.entity-day` | T12 Calendar and timeline | `/legal/entities/:entity/on/:day(\d{4}-\d{2}-\d{2})?` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `part:legal/entity/TurningDays`* | part | in it | |
| r···j | `web:legal.entity-access` | T3 Register | `/legal/entities/:entity/access` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.access.give`, `dialog:legal.access.takeBack` | dialog | in it | |
| r···j | `web:legal.redacted-copy` | T7 Form and steps | `/legal/documents/:document/redacted-copy` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `form:RedactedCopyPage`, `form:RedactedCopyPage~2` | form | in it | |
| | `filter:RedactedCopyPage` | filter | in it | |
| r···j | `web:legal.entity` | T3 Register | `/legal/entities/:entity/:part?` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `tabs:StatementsSection.which` | tabs | in it | |
| | `dialog:legal.bank.ask`, `dialog:legal.bank.papers`*, `dialog:legal.bank.answer`*, `dialog:legal.books.rights.give`, `dialog:legal.books.rights.takeBack`, `dialog:legal.books.rights.rule`*, `dialog:legal.books.complete.expect`, `dialog:legal.books.complete.noLonger`, `dialog:legal.books.add`, `dialog:legal.books.close.*`*, `dialog:legal.books.complete.*`*, `dialog:legal.books.entry.add`, `dialog:legal.books.entry.reverse`, `dialog:legal.books.months.quiet`, `dialog:legal.books.months.takeBack`*, `dialog:legal.owners.transfer.title@OwnershipPart~2`*, `dialog:useLifecycleActs.open`*, `dialog:legal.lifecycle.giveUp`, `dialog:useLifecycleActs.isBlocked`*, `dialog:useLifecycleActs.saysWhy`*, `dialog:legal.lifecycle.promote.title`*, `dialog:legal.succession.add@useLifecycleActs~2`, `dialog:legal.record.never.title@useLifecycleActs` | dialog | in it | |
| | `dialog:legal.books.hand.*`*, `dialog:legal.books.hand.hand-in`, `dialog:legal.owners.transfer.title@OwnershipPart`*, `dialog:legal.succession.add@useLifecycleActs` | question | in it | |
| | `filter:BooksComplete`, `filter:ChangesSection`, `filter:MonthsSection` | filter | in it | |
| | `part:legal/entity/ActivitiesPart`*, `part:legal/entity/BankRequests`*, `part:legal/entity/BookLines`, `part:legal/entity/BookRights`, `part:legal/entity/BooksInHand`, `part:legal/entity/BooksSection`, `part:legal/entity/CaseSection`, `part:legal/entity/DecisionsPart`*, `part:legal/entity/EndsFirst`*, `part:legal/entity/EntryLines`*, `part:legal/entity/LifecyclePart`, `part:legal/entity/MoneyPart`, `part:legal/entity/MonthEntries`, `part:legal/entity/MonthEvidence`, `part:legal/entity/OwnBooks`*, `part:legal/entity/OwnershipPart`*, `part:legal/entity/PeoplePart`*, `part:legal/entity/RecordBoard`*, `part:legal/entity/RecordKinds`, `part:legal/entity/SignersTile`*, `part:legal/entity/StandingPart`, `part:legal/entity/StatementsSection`, `part:legal/entity/TimelineSection`, `part:legal/entity/WhoPart`*, `part:legal/entity/YearOfMonths`* | part | in it | |
| r···j | `web:legal.onboarding.steps` | T7 Form and steps | `/legal/onboarding/:entity/:step?` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.onboarding.done`*, `dialog:legal.onboarding.finish` | question | in it | |
| | `dialog:legal.onboarding.later` | dialog | in it | |
| | `steps:OnboardingStepsPage` | steps | in it | |
| r···j | `web:legal.duty` | T5 Record | `/legal/status/:duty` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `dialog:legal.duty.evidence.replace`, `dialog:DutyEvidence`, `dialog:legal.duty.judgement.ask`, `dialog:legal.duty.judgement.*`*, `dialog:legal.duty.work.*`* | dialog | in it | |
| | `part:legal/duty/DutyEvidence`, `part:legal/duty/DutyHistory`, `part:legal/duty/DutyJudgement`*, `part:legal/duty/DutyRules`, `part:legal/duty/DutyWork`, `part:legal/duty/EvidencePiece` | part | in it | |
| r···j | `web:legal.jurisdiction` | T5 Record | `/legal/jurisdictions/:place` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.place.addAuthority`, `dialog:legal.source.correctOf@Authorities`, `dialog:legal.drafting.ask`, `dialog:legal.law.writeRule`, `dialog:legal.place.rates.record`, `dialog:legal.source.correctOf@PublishedRates`, `dialog:legal.place.rates.approveOf`*, `dialog:legal.place.rates.refuseOf`*, `dialog:legal.place.rates.withdrawOf`*, `dialog:legal.lookedFor.ask`*, `dialog:legal.lookedFor.makeSource`*, `dialog:legal.lookedFor.makeAuthority`*, `dialog:legal.lookedFor.asideOf`, `dialog:legal.lawSearch.walks.ask`, `dialog:legal.source.correctOf@JurisdictionPage`, `dialog:legal.place.off.of` | dialog | in it | |
| | `dialog:legal.place.removeOf@Authorities`, `dialog:legal.place.on.of`, `dialog:legal.place.removeOf@JurisdictionPage` | question | in it | |
| | `part:legal/law/Authorities`, `part:legal/law/DraftsFromTexts`, `part:legal/law/FormsOfPlace`*, `part:legal/law/LawAround`*, `part:legal/law/LawOfPlace`*, `part:legal/law/PublishedRates`, `part:legal/law/RuleLines`*, `part:legal/law/SourcesLookedFor`, `part:legal/law/UntouchedSubjects`, `part:legal/search/BesideTheLaw`*, `part:legal/search/PlaceWalks` | part | in it | |
| r···j | `web:legal.source` | T5 Record | `/legal/sources/:source` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.lawSearch.one.takeUp`*, `dialog:legal.lawSearch.one.setAside`, `dialog:legal.source.nameReader`, `dialog:legal.source.review.*`*, `dialog:legal.source.recordText`, `dialog:legal.source.compareOf`, `dialog:legal.source.*Of`*, `dialog:legal.source.correctOf@SourcePage` | dialog | in it | |
| | `dialog:legal.source.*`* | question | in it | |
| | `part:legal/search/FoundSource`*, `part:legal/source/Copies`, `part:legal/source/Looks`, `part:legal/source/ReadingLane`*, `part:legal/source/SourceCare`, `part:legal/source/TextsOnRecord` | part | in it | |
| r···j | `web:legal.taxLedger.register` | T5 Record | `/legal/tax-ledger/:register(credits\|provisions\|results)` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.taxEntry.credits.abroad.putIn`*, `dialog:useEntryActs.because`*, `dialog:legal.taxEntry.propose`*, `dialog:legal.taxEntry.reviseTitle`* | dialog | in it | |
| | `dialog:useEntryActs.carryOut`*, `dialog:legal.shared.askApproval@useEntryActs` | question | in it | |
| | `part:legal/tax/CreditProof`*, `part:legal/tax/HeldBackAbroad`, `part:legal/tax/LossSchedule`* | part | in it | |
| r···j | `web:legal.risk` | T5 Record | `/legal/risks/:risk` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.risk.work.add`, `dialog:legal.risk.work.change`, `dialog:legal.risk.closingWords.ask`, `dialog:legal.risk.closingWords.refuse`*, `dialog:legal.risk.estimate.title`*, `dialog:legal.risk.evidence.add`, `dialog:legal.risk.confirm.*`*, `dialog:legal.risk.rule.name`* | dialog | in it | |
| | `part:legal/ConditionTree`*, `part:legal/risk/RiskActions`, `part:legal/risk/RiskClosing`, `part:legal/risk/RiskConditions`, `part:legal/risk/RiskEstimate`*, `part:legal/risk/RiskEvidence`, `part:legal/risk/RiskFine`*, `part:legal/risk/RiskRule`* | part | in it | |
| r···j | `web:legal.case` | T5 Record | `/legal/cases/:case` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `dialog:legal.case.move.title`, `dialog:legal.case.papers.mark`, `dialog:legal.case.papers.liftTitle`*, `dialog:legal.case.correct.title`*, `dialog:legal.case.link.title`, `dialog:legal.case.contest.title` | dialog | in it | |
| | `steps:CaseChain` | steps | in it | |
| | `part:legal/case/CaseMove`*, `part:legal/case/CasePapers` | part | in it | |
| r···j | `web:legal.expansionStudy` | T5 Record | `/legal/expansion/:study` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `dialog:legal.expansion.form.correctTitle` | dialog | in it | |
| | `steps:NextSteps`, `steps:PlaceAnswer` | steps | in it | |
| | `part:legal/expansion/ComparisonTable` | table | in it | |
| | `part:legal/expansion/FindingForm`*, `part:legal/expansion/FirstToFind`*, `part:legal/expansion/PlacesBoard`*, `part:legal/expansion/RestsOn`, `part:legal/expansion/RulesOnFile`, `part:legal/expansion/WhatFollows` | part | in it | |
| r···j | `web:legal.scenario` | T8 Workbench | `/legal/simulator/:scenario` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.scenario.answer.form`, `dialog:legal.scenario.plan.remove` | dialog | in it | |
| | `part:legal/scenario/AnswerForm`*, `part:legal/scenario/ClosedList`, `part:legal/scenario/CostsAndDates`, `part:legal/scenario/DutiesAsked`*, `part:legal/scenario/IfDifferent`, `part:legal/scenario/PlanStanding`, `part:legal/scenario/ReliefsAndFindings`, `part:legal/scenario/ScenarioAnswer`*, `part:legal/scenario/ScenarioPieces`*, `part:legal/scenario/ScenarioRuns`, `part:legal/scenario/WhatCouldGoWrong`, `part:legal/scenario/WhatDiffers`*, `part:legal/scenario/WhatItDoes`* | part | in it | |
| r···j | `web:legal.decision` | T5 Record | `/legal/governance/:act` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `dialog:legal.dividend.payment.add`*, `dialog:legal.dividend.payment.back`* | dialog | in it | |
| | `part:legal/governance/DividendSection`*, `part:legal/governance/MeetingSection`*, `part:legal/governance/ProofSection` | part | in it | |
| r···j | `web:legal.document` | T5 Record | `/legal/documents/:document` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `dialog:legal.document.values.correctTitle`, `dialog:legal.document.edit`, `dialog:DocumentKeeping`, `dialog:legal.document.links.add`, `dialog:legal.document.values.rejectTitle` | dialog | in it | |
| | `part:legal/documents/CorrectDialog`, `part:legal/documents/DocumentClauses`*, `part:legal/documents/DocumentCopies`, `part:legal/documents/DocumentDetails`, `part:legal/documents/DocumentFile`, `part:legal/documents/DocumentHistory`, `part:legal/documents/DocumentKeeping`, `part:legal/documents/DocumentLinks`, `part:legal/documents/DocumentStanding`, `part:legal/documents/DocumentUses`*, `part:legal/documents/DocumentValues`, `part:legal/documents/DocumentVersions`* | part | in it | |
| r···j | `web:legal.letter` | T6 Paper | `/legal/correspondence/:letter` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `tabs:LetterReply.language`* | tabs | in it | |
| | `dialog:legal.letter.checklist.choose`, `dialog:legal.folder.removeAsked`*, `dialog:legal.letter.checklist.add`, `dialog:legal.letter.demand.edit`, `dialog:legal.letter.form.edit`, `dialog:legal.letter.tasks.add`, `dialog:legal.letter.send.record`, `dialog:legal.letter.write.addSource`*, `dialog:legal.letter.approval.ask@LetterPage`, `dialog:legal.letter.reply.revise`* | dialog | in it | |
| | `form:ReplyComposer`* | form | in it | |
| | `part:legal/letters/LetterAmounts`*, `part:legal/letters/LetterApproval`*, `part:legal/letters/LetterChecklist`, `part:legal/letters/LetterDeadline`, `part:legal/letters/LetterDemand`, `part:legal/letters/LetterDetails`, `part:legal/letters/LetterExchange`, `part:legal/letters/LetterPapers`, `part:legal/letters/LetterReply`*, `part:legal/letters/LetterStanding`*, `part:legal/letters/LetterTasks`, `part:legal/letters/LetterTimeline`, `part:legal/letters/MoveDialog`, `part:legal/letters/ReplyWords`*, `part:legal/letters/SourceDialog`*, `part:legal/letters/SourceList`* | part | in it | |
| r···j | `web:legal.product` | T5 Record | `/legal/products/:id` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `part:legal/products/HappenedRows`*, `part:legal/products/MadeOf`*, `part:legal/products/SellsWhere`*, `part:legal/products/WaitsBeside`* | part | in it | |
| r···j | `web:legal.advisor` | T5 Record | `/legal/advisors/:advisor` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.adviser.invite.takeBack` | question | in it | |
| | `dialog:legal.adviser.licence.record`, `dialog:legal.adviser.licence.takeOff`*, `dialog:legal.adviser.vouch.act`*, `dialog:legal.adviser.vouch.takeBack`* | dialog | in it | |
| | `part:legal/advisors/WhoseAccount`* | part | in it | |
| r···j | `web:legal.data-room` | T5 Record | `/legal/data-room/:room` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `dialog:legal.room.paper.putIn`, `dialog:legal.room.change`*, `dialog:legal.room.extend.title`*, `dialog:legal.room.end.title`, `dialog:legal.room.link.make`* | dialog | in it | |
| | `dialog:DataRoomPage.release`*, `dialog:legal.room.link.takeBack`* | question | in it | |
| | `form:RoomProof` | form | in it | |
| | `part:legal/rooms/PutInDialog`*, `part:legal/rooms/RoomLog`, `part:legal/rooms/RoomPapers`*, `part:legal/rooms/WhoSaw`* | part | in it | |
| r···j | `web:legal.filing` | T5 Record | `/legal/filings/:filing` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `tabs:FilingPage.view` | tabs | in it | |
| | `dialog:legal.filing.versions.amend`, `dialog:legal.filing.lines.chooseForm`, `dialog:legal.filing.documents.make`, `dialog:PaperForm`, `dialog:legal.filing.lines.fill`, `dialog:legal.filing.signing.do`*, `dialog:legal.filing.signing.sendBack`, `dialog:legal.filing.authorityPart.handIn`*, `dialog:legal.filing.authorityPart.outcome.record`* | dialog | in it | |
| | `dialog:legal.filing.signing.ask`*, `dialog:legal.filing.authorityPart.addReceipt` | question | in it | |
| | `part:legal/filings/FilingAuthority`, `part:legal/filings/FilingDocuments`*, `part:legal/filings/FilingLines`, `part:legal/filings/FilingNeeds`, `part:legal/filings/FilingSigning`*, `part:legal/filings/FilingStanding`, `part:legal/filings/MakeDocument`, `part:legal/filings/PaperForm` | part | in it | |
| r···j | `web:legal.controls.record` | T5 Record | `/legal/controls/:module/records/:record` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| r···j | `web:legal.controls.requirement` | T5 Record | `/legal/controls/:module/requirements/:requirement` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| r···j | `web:legal.technology.record` | T5 Record | `/legal/technology/:module/records/:record` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| r···j | `web:legal.technology.requirement` | T5 Record | `/legal/technology/:module/requirements/:requirement` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| r···j | `web:legal.controls.module` | T5 Record | `/legal/controls/:module` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| r···j | `web:legal.technology.module` | T5 Record | `/legal/technology/:module` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| r···j | `web:legal.status` | T3 Register | `/legal/status` | loading, error, forbidden, offline, old, empty, unknown, off, sending, done, refused, waiting |
| | `filter:StatusPage` | filter | in it | |
| | `part:legal/duty/DutiesOfEach`, `part:legal/duty/EarlierPeriods`, `part:legal/duty/RestsOn` | part | in it | |
| r···j | `web:legal.discovery` | T3 Register | `/legal/discovery` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `part:legal/duty/AnswerRows`*, `part:legal/duty/DutiesByActivity` | part | in it | |
| r···j | `web:legal.calendar` | T12 Calendar and timeline | `/legal/calendar` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.calendar.weekendTitle`, `dialog:legal.calendar.holidaysTitle`, `dialog:WorkingDays` | dialog | in it | |
| | `filter:CalendarPage` | filter | in it | |
| | `part:legal/calendar/AgendaDays`, `part:legal/calendar/DatedItem`, `part:legal/calendar/MonthsAhead`, `part:legal/calendar/WorkingDays` | part | in it | |
| r···j | `web:legal.inbox` | T4 Work queue | `/legal/inbox` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.inbox.recurring.changeOf`, `dialog:legal.inbox.recurring.removeTitle`, `dialog:legal.inbox.stopTitle`* | dialog | in it | |
| | `part:legal/work/CenterAlerts`, `part:legal/work/RecurringWork` | part | in it | |
| r···j | `web:legal.monitoring` | T3 Register | `/legal/monitoring` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `part:legal/monitoring/LastLook`*, `part:legal/monitoring/LookFacts`*, `part:legal/monitoring/LookFindings`*, `part:legal/monitoring/LookResult`, `part:legal/monitoring/NextLooks`*, `part:legal/monitoring/OneLook`*, `part:legal/monitoring/OneSubject`, `part:legal/monitoring/Rounds`*, `part:legal/monitoring/WatchedSubjects`, `part:marks/OpenRing`* | part | in it | |
| r···j | `web:legal.settings` | T9 Settings | `/legal/settings` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `dialog:PartsOfTheCenter` | dialog | in it | |
| | `filter:HowOften` | filter | in it | |
| | `part:legal/settings/NeededFromOutside`*, `part:legal/settings/PartsOfTheCenter`, `part:legal/settings/TwoPeople`, `part:legal/settings/WhatStaysOwed`* | part | in it | |
| r···j | `web:legal.jurisdictions` | T3 Register | `/legal/jurisdictions` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.place.add` | dialog | in it | |
| ····j | `web:legal.rules` | T3 Register | `/legal/rules` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.law.bringIn` | dialog | in it | |
| | `part:legal/law/BringPack`, `part:legal/law/PacksInHand`* | part | in it | |
| | `part:legal/law/LawGrid`* | table | in it | |
| r···j | `web:legal.sources` | T3 Register | `/legal/sources` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `tabs:FoundPages.state`, `tabs:ChangeFeed.shown`, `tabs:SourcesPage.part` | tabs | in it | |
| | `dialog:legal.lawSearch.company.form`, `dialog:legal.lawSearch.company.ask`, `dialog:legal.lawSearch.rules.form`, `dialog:legal.lawSearch.sites.add`*, `dialog:legal.lawSearch.sites.removeOf`, `dialog:legal.source.signFor`, `dialog:legal.source.askToSignFor`, `dialog:SettledEarlier.versions`*, `dialog:legal.source.add` | dialog | in it | |
| | `filter:FoundPages`, `filter:SourceTable` | filter | in it | |
| | `part:legal/search/CompanySearch`, `part:legal/search/SearchRules`, `part:legal/source/ChangeFeed`, `part:legal/source/DisagreeingRules`, `part:legal/source/PlacesSigned`, `part:legal/source/SettledEarlier`*, `part:legal/source/TextsAskedFor`*, `part:legal/source/UncomparedTexts`, `part:legal/source/WatchLanes`* | part | in it | |
| | `part:legal/source/SourceTable` | table | in it | |
| r···j | `web:legal.tax` | T3 Register | `/legal/tax` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:admin.tax.title`, `dialog:admin.tax.assignTitle` | dialog | in it | |
| | `part:legal/tax/ReturnLines`* | part | in it | |
| r···j | `web:legal.taxPosition` | T2 Analysis | `/legal/tax-position` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `part:layout/Strip`*, `part:legal/tax/SalesByKind`*, `part:legal/tax/SalesTaxedAbroad`, `part:legal/tax/TaxAbroad`, `part:legal/tax/TaxReports`, `part:legal/tax/WhatIsMissing`* | part | in it | |
| r···j | `web:legal.otherTaxes` | T2 Analysis | `/legal/other-taxes` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| r···j | `web:legal.taxLedger` | T3 Register | `/legal/tax-ledger` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.taxLedger.pay.recordOf`, `dialog:legal.taxLedger.pay.takeBack`*, `dialog:legal.taxLedger.pay.addProof`, `dialog:legal.taxLedger.event.recordOf`, `dialog:legal.taxLedger.event.takeBack`, `dialog:legal.taxLedger.refund.record`, `dialog:legal.taxLedger.refund.step`, `dialog:legal.taxLedger.entry.name`*, `dialog:legal.taxLedger.entry.addPaper`*, `dialog:legal.taxLedger.entry.forget`* | dialog | in it | |
| | `steps:TaxAskedBack`* | steps | in it | |
| | `part:legal/tax/BalancesOfEvery`*, `part:legal/tax/LatenessList`*, `part:legal/tax/TaxEvents`*, `part:legal/tax/TaxInLedger`*, `part:legal/tax/TaxPaid`* | part | in it | |
| r···j | `web:legal.taxRegistrations` | T3 Register | `/legal/tax-registrations` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `part:legal/tax/RegistrationPlates`* | part | in it | |
| r···j | `web:legal.entities` | T3 Register | `/legal/entities` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `part:legal/entity/CompanyPlates`*, `part:legal/entity/PlannedCompanies`* | part | in it | |
| r···j | `web:legal.onboarding` | T7 Form and steps | `/legal/onboarding` | loading, error, forbidden, offline, old, off, sending, done, refused, waiting |
| | `part:legal/entity/AlikeCompanies`* | part | in it | |
| r···j | `web:legal.risks` | T3 Register | `/legal/risks` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `tabs:PenaltyForecast.ahead` | tabs | in it | |
| | `filter:RisksPage` | filter | in it | |
| | `part:legal/risk/CriticalBreaches`, `part:legal/risk/PenaltyForecast` | part | in it | |
| | `part:legal/risk/RiskGrid`, `part:legal/risk/RiskTable` | table | in it | |
| ····j | `web:legal.cases` | T4 Work queue | `/legal/cases` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `filter:CasesPage` | filter | in it | |
| r···j | `web:legal.expansion` | T3 Register | `/legal/expansion` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `part:legal/expansion/PlaceWanted`*, `part:legal/expansion/StudyPlaces`* | part | in it | |
| r···j | `web:legal.simulator` | T8 Workbench | `/legal/simulator` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `part:legal/scenario/ScenarioRoads`* | part | in it | |
| r···j | `web:legal.approvals` | T4 Work queue | `/legal/approvals` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `part:legal/approvals/RequestList` | part | in it | |
| r···j | `web:legal.workspace` | T4 Work queue | `/legal/workspace` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `part:legal/workspace/OpenMatters`* | part | in it | |
| r···j | `web:legal.officer` | T11 Conversation | `/legal/officer` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `dialog:legal.officer.leave.changeTitle`, `dialog:legal.officer.leave.nowTitle`, `dialog:legal.officer.leave.endTitle`, `dialog:legal.officer.suggestions.riskTitle`, `dialog:legal.officer.suggestions.declineTitle` | dialog | in it | |
| | `part:legal/officer/OfficerLeave`, `part:legal/officer/OfficerMayDo`, `part:legal/officer/OfficerRuns`, `part:legal/officer/OfficerSuggestions` | part | in it | |
| r···j | `web:legal.thresholds` | T9 Settings | `/legal/thresholds` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `part:legal/tax/LimitReach`*, `part:legal/tax/LimitsLeftOut`* | part | in it | |
| r···j | `web:legal.governance` | T3 Register | `/legal/governance` | loading, error, forbidden, offline, old, off, sending, done, refused, waiting |
| | `part:legal/governance/DecisionsInTime`* | part | in it | |
| r···j | `web:legal.guardrails` | T3 Register | `/legal/guardrails` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:GuardrailsPage` | dialog | in it | |
| | `part:legal/guardrails/FirstWaiting`*, `part:legal/guardrails/WaitingList` | part | in it | |
| r···j | `web:legal.documents` | T3 Register | `/legal/documents` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| r···j | `web:legal.correspondence` | T3 Register | `/legal/correspondence` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.letter.record`, `dialog:legal.letter.mailbox.authorise` | dialog | in it | |
| | `panel:MailboxPanel` | panel | in it | |
| | `filter:CorrespondencePage` | filter | in it | |
| | `part:legal/letters/LetterDialog`, `part:legal/letters/LetterRows`* | part | in it | |
| r···j | `web:legal.controls` | T3 Register | `/legal/controls` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| r···j | `web:legal.technology` | T3 Register | `/legal/technology` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| r···j | `web:legal.products` | T3 Register | `/legal/products` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| r···j | `web:legal.industries` | T3 Register | `/legal/industries` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `dialog:legal.industries.form.recordTitle`, `dialog:legal.industries.form.placeTitle` | dialog | in it | |
| | `part:legal/industries/ActivityLine`*, `part:legal/industries/ActivityRows`*, `part:legal/industries/PlaceAsks`*, `part:legal/industries/RequirementRows` | part | in it | |
| r···j | `web:legal.cross-border` | T3 Register | `/legal/cross-border` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `part:legal/crossBorder/BorderGate`*, `part:legal/crossBorder/KindsDescribed`*, `part:legal/crossBorder/NextToDescribe`*, `part:legal/crossBorder/WayMark`* | part | in it | |
| r···j | `web:legal.advisors` | T3 Register | `/legal/advisors` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.adviser.invite.title` | dialog | in it | |
| r···j | `web:legal.data-rooms` | T3 Register | `/legal/data-room` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `dialog:legal.room.make.title` | dialog | in it | |
| | `part:legal/rooms/RoomSpans`* | part | in it | |
| r···j | `web:legal.portal` | T15 Gate | `/legal/portal` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `part:legal/portal/HouseLead`* | part | in it | |
| r···j | `web:legal.filings` | T3 Register | `/legal/filings` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.filing.open.title` | dialog | in it | |
| | `filter:FilingsPage` | filter | in it | |
| | `part:legal/filings/OpenFiling` | part | in it | |
| r···j | `web:legal.overview` | T1 Command view | `/legal` | loading, error, forbidden, offline, old, empty, off, unknown, sending, done, refused, waiting |
| | `part:legal/tower/AmountParts`, `part:legal/tower/AmountRows`, `part:legal/tower/CompaniesOwing`, `part:legal/tower/CountedList`, `part:legal/tower/NeedsYou`, `part:legal/tower/PlacesInScope`, `part:legal/tower/ScoreLead`, `part:legal/tower/ShareRow`, `part:legal/tower/Waits`*, `part:legal/tower/WorkRows` | part | in it | |
| rs··j | `tabs:TryPolicy.days` | tabs | components/legal/guardrails/TryPolicy.vue, on 2 pages |  |
| rs··j | `tabs:CaseList.query.show` | tabs | components/legal/products/CaseList.vue, on 2 pages |  |
| rs··j | `tabs:BringText.as` | tabs | components/legal/source/BringText.vue, on 2 pages |  |
| rs·kj | `dialog:legal.case.form.revise` | dialog | components/legal/case/CaseForm.vue, on 2 pages |  |
| rs··j | `dialog:legal.crossBorder.agreement.record` | dialog | components/legal/crossBorder/useAgreementActs.js, on 2 pages |  |
| rs··j | `dialog:legal.crossBorder.agreement.change` | dialog | components/legal/crossBorder/useAgreementActs.js, on 2 pages |  |
| rs··j | `dialog:legal.crossBorder.agreement.enter` | dialog | components/legal/crossBorder/useAgreementActs.js, on 2 pages |  |
| rs··j | `dialog:legal.crossBorder.agreement.removeTitle` | question | components/legal/crossBorder/useAgreementActs.js, on 2 pages |  |
| rs··j | `dialog:legal.crossBorder.agreement.attach` | dialog | components/legal/crossBorder/useAgreementActs.js, on 2 pages |  |
| rs··j | `dialog:legal.crossBorder.agreement.detachTitle` | question | components/legal/crossBorder/useAgreementActs.js, on 2 pages |  |
| rs··j | `dialog:legal.crossBorder.withhold.work` | dialog | components/legal/crossBorder/useAgreementActs.js, on 2 pages |  |
| rs··j | `dialog:legal.crossBorder.party.correct` | dialog | components/legal/crossBorder/usePartyActs.js, on 2 pages |  |
| rs··j | `dialog:legal.crossBorder.party.addFact` | dialog | components/legal/crossBorder/usePartyActs.js, on 2 pages |  |
| rs··j | `dialog:legal.crossBorder.ledger.pairTitle` | dialog | components/legal/crossBorder/usePartyActs.js, on 2 pages, not reached: no press led to it |  |
| rs··j | `dialog:legal.crossBorder.ledger.unpair` | question | components/legal/crossBorder/usePartyActs.js, on 2 pages, not reached: no press led to it |  |
| rs··j | `dialog:legal.crossBorder.link.ask` | dialog | components/legal/crossBorder/usePartyActs.js, on 2 pages |  |
| rs··j | `dialog:legal.crossBorder.link.approve` | question | components/legal/crossBorder/usePartyActs.js, on 2 pages, not reached: no press led to it |  |
| rs··j | `dialog:legal.crossBorder.link.revoke` | dialog | components/legal/crossBorder/usePartyActs.js, on 2 pages |  |
| rs··j | `dialog:legal.crossBorder.pricing.draft` | dialog | components/legal/crossBorder/usePricingActs.js, on 2 pages |  |
| rs··j | `dialog:legal.crossBorder.pricing.change` | dialog | components/legal/crossBorder/usePricingActs.js, on 2 pages |  |
| rs··j | `dialog:legal.shared.askApproval@usePricingActs` | question | components/legal/crossBorder/usePricingActs.js, on 2 pages |  |
| rs··j | `dialog:legal.crossBorder.pricing.approve` | question | components/legal/crossBorder/usePricingActs.js, on 2 pages, not reached: no press led to it |  |
| rs··j | `dialog:legal.crossBorder.pricing.file` | dialog | components/legal/crossBorder/usePricingActs.js, on 2 pages |  |
| rs··j | `dialog:legal.crossBorder.supply.correct` | dialog | components/legal/crossBorder/useSupplyActs.js, on 4 pages |  |
| rs··j | `dialog:legal.crossBorder.supply.describeClass` | dialog | components/legal/crossBorder/useSupplyActs.js, on 4 pages |  |
| rs··j | `dialog:legal.crossBorder.kinds.classifyTitle` | dialog | components/legal/crossBorder/useSupplyActs.js, on 4 pages, not reached: no press led to it |  |
| rs··j | `dialog:legal.document.upload.newer` | dialog | components/legal/documents/UploadDialog.vue, on 2 pages |  |
| rs·kj | `dialog:legal.duty.add.open` | dialog | components/legal/duty/AddDuty.vue, on 2 pages |  |
| rs··j | `dialog:legal.record.companies.link` | dialog | components/legal/entity/CompaniesSection.vue, on 2 pages |  |
| rs··j | `dialog:legal.record.companies.confirm` | question | components/legal/entity/CompaniesSection.vue, on 2 pages |  |
| rs··j | `dialog:legal.record.companies.undo` | dialog | components/legal/entity/CompaniesSection.vue, on 2 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `dialog:legal.expansion.form.change` | dialog | components/legal/expansion/StudyForm.vue, on 2 pages |  |
| rs··j | `dialog:legal.filing.reports.change` | dialog | components/legal/filings/CustomReportForm.vue, on 2 pages |  |
| rs··j | `dialog:legal.filing.published.removeFile` | question | components/legal/filings/PublishedFiles.vue, on 2 pages |  |
| rs··j | `dialog:legal.filing.published.addFiles` | dialog | components/legal/filings/PublishedFiles.vue, on 2 pages |  |
| rs··j | `dialog:legal.guardrail.answerTitle` | dialog | components/legal/guardrails/AnswerDialog.vue, on 2 pages |  |
| rs··j | `dialog:legal.portal.ask.title` | dialog | components/legal/portal/raising.js, on 3 pages |  |
| rs··j | `dialog:legal.products.reports.add` | dialog | components/legal/products/useCaseActs.js, on 6 pages |  |
| rs··j | `dialog:legal.products.recalls.add` | dialog | components/legal/products/useCaseActs.js, on 6 pages |  |
| rs··j | `dialog:legal.products.recalls.addTask` | dialog | components/legal/products/useCaseActs.js, on 6 pages |  |
| rs··j | `dialog:legal.products.one.openFile` | dialog | components/legal/products/useProductActs.js, on 2 pages |  |
| rs··j | `dialog:legal.products.one.recordVersion` | dialog | components/legal/products/useProductActs.js, on 2 pages |  |
| rs··j | `dialog:legal.products.one.recordClaim` | dialog | components/legal/products/useProductActs.js, on 2 pages |  |
| rs··j | `dialog:legal.products.one.retire` | question | components/legal/products/useProductActs.js, on 2 pages |  |
| rs·kj | `dialog:legal.risk.correct` | dialog | components/legal/risk/RiskForm.vue, on 2 pages |  |
| rs·kj | `dialog:legal.risk.fine.record` | dialog | components/legal/risk/useFineActs.js, on 2 pages |  |
| rs·kj | `dialog:legal.risk.fine.putOnTax` | dialog | components/legal/risk/useFineActs.js, on 2 pages, not reached: no press led to it |  |
| rs·kj | `dialog:legal.risk.fine.pay` | dialog | components/legal/risk/useFineActs.js, on 2 pages, not reached: no press led to it |  |
| rs·kj | `dialog:legal.risk.fine.loosen` | question | components/legal/risk/useFineActs.js, on 2 pages, not reached: no press led to it |  |
| rs··j | `dialog:legal.scenario.form.which` | dialog | components/legal/scenario/ScenarioForm.vue, on 2 pages |  |
| rs··j | `dialog:legal.source.bringOf` | dialog | components/legal/source/BringText.vue, on 2 pages |  |
| rs··j | `dialog:ReadWords` | dialog | components/legal/source/ReadWords.vue, on 2 pages |  |
| rs··j | `dialog:legal.taxRegister.standing.ask` | dialog | components/legal/tax/useStandingActs.js, on 2 pages |  |
| rs··j | `dialog:legal.taxWork.withholding.ask` | dialog | components/legal/tax/useStandingActs.js, on 2 pages |  |
| rs··j | `dialog:legal.crossBorder.presence.askConclusion@useStandingActs` | dialog | components/legal/tax/useStandingActs.js, on 2 pages, not reached: no press led to it |  |
| rs··j | `dialog:legal.crossBorder.presence.conclude@useStandingActs` | question | components/legal/tax/useStandingActs.js, on 2 pages, not reached: no press led to it |  |
| rs··j | `dialog:legal.contractText.begin.template` | dialog | composables/useContractBeginning.js, on 5 pages |  |
| rs··j | `dialog:legal.contractText.begin.draft` | dialog | composables/useContractBeginning.js, on 5 pages |  |
| rs··j | `dialog:legal.shared.confirmTitle` | dialog | composables/useDatedRecordActs.js, on 8 pages |  |
| rs··j | `dialog:legal.shared.endTitle` | dialog | composables/useDatedRecordActs.js, on 8 pages |  |
| rs··j | `dialog:legal.shared.refuseTitle` | question | composables/useDatedRecordActs.js, on 8 pages, not reached: no press led to it |  |
| rs··j | `dialog:legal.decision.write` | dialog | composables/useDecisionActs.js, on 4 pages |  |
| rs··j | `dialog:legal.governance.kind.*` | dialog | composables/useDecisionActs.js, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `dialog:legal.decision.discard` | question | composables/useDecisionActs.js, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `dialog:legal.decision.askTitle` | question | composables/useDecisionActs.js, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `dialog:legal.decision.recordTitle` | question | composables/useDecisionActs.js, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `dialog:legal.decision.proof.title` | dialog | composables/useDecisionActs.js, on 4 pages |  |
| rs··j | `dialog:legal.decision.back.title` | dialog | composables/useDecisionActs.js, on 4 pages |  |
| rs··j | `dialog:legal.decision.back.proof` | dialog | composables/useDecisionActs.js, on 4 pages |  |
| rs··j | `dialog:legal.decision.request.*` | question | composables/useDecisionActs.js, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `dialog:legal.decision.replaced.title` | dialog | composables/useDecisionActs.js, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `dialog:legal.decision.led.title` | dialog | composables/useDecisionActs.js, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `dialog:useDecisionActs.noticed` | question | composables/useDecisionActs.js, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `dialog:legal.filing.published.another` | dialog | composables/usePublishedActs.js, on 5 pages |  |
| rs··j | `dialog:legal.filing.describe@usePublishedActs` | dialog | composables/usePublishedActs.js, on 5 pages, not reached: no press led to it |  |
| rs··j | `dialog:legal.filing.describe@usePublishedActs~2` | dialog | composables/usePublishedActs.js, on 5 pages, not reached: no press led to it |  |
| rs··j | `dialog:legal.filing.published.change` | dialog | composables/usePublishedActs.js, on 5 pages |  |
| rs··j | `dialog:legal.filing.published.ask` | question | composables/usePublishedActs.js, on 5 pages |  |
| rs··j | `dialog:legal.filing.published.withdraw` | question | composables/usePublishedActs.js, on 5 pages |  |
| rs··j | `dialog:legal.filing.published.discard` | question | composables/usePublishedActs.js, on 5 pages |  |
| rs··j | `dialog:useRecordActs.addFact` | dialog | composables/useRecordActs.js, on 2 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `dialog:useRecordActs.changeFact` | dialog | composables/useRecordActs.js, on 2 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `dialog:legal.record.end.title` | dialog | composables/useRecordActs.js, on 2 pages |  |
| rs··j | `dialog:legal.record.never.title@useRecordActs` | dialog | composables/useRecordActs.js, on 2 pages |  |
| rs··j | `dialog:legal.record.place.title` | dialog | composables/useRecordActs.js, on 2 pages |  |
| rs··j | `dialog:useRecordActs.changePlace` | dialog | composables/useRecordActs.js, on 2 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `dialog:legal.record.place.close` | dialog | composables/useRecordActs.js, on 2 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `dialog:legal.record.registration.title` | dialog | composables/useRecordActs.js, on 2 pages |  |
| rs··j | `dialog:useRecordActs.changeRegistration` | dialog | composables/useRecordActs.js, on 2 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `dialog:legal.record.particulars.fillIn` | dialog | composables/useRecordActs.js, on 2 pages |  |
| rs··j | `dialog:legal.record.particulars.change` | dialog | composables/useRecordActs.js, on 2 pages |  |
| rs·kj | `dialog:legal.law.mark` | dialog | lib/legalLaw.js, on 9 pages |  |
| rs··j | `form:NoteForm` | form | components/legal/advisors/NoteForm.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `filter:DeclaredField` | filter | components/legal/compliance/DeclaredField.vue, on 7 pages |  |
| rs··j | `filter:RegisterSection` | filter | components/legal/compliance/RegisterSection.vue, on 2 pages |  |
| rs··j | `filter:RequirementsOfEvery` | filter | components/legal/compliance/RequirementsOfEvery.vue, on 4 pages, not reached: no press led to it |  |
| rs··j | `filter:StepsInput` | filter | components/legal/compliance/StepsInput.vue, on 7 pages, not reached: no press led to it |  |
| rs··j | `steps:StepsInput` | steps | components/legal/compliance/StepsInput.vue, on 7 pages, not reached: no press led to it |  |
| rs··j | `panel:CasesPanel` | panel | components/legal/compliance/panels/CasesPanel.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `panel:ChangesPanel` | panel | components/legal/compliance/panels/ChangesPanel.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `panel:ControlsPanel` | panel | components/legal/compliance/panels/ControlsPanel.vue, on 2 pages |  |
| rs··j | `filter:CostBudget` | filter | components/legal/compliance/panels/CostBudget.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `panel:CostPanel` | panel | components/legal/compliance/panels/CostPanel.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `panel:EvidencePanel` | panel | components/legal/compliance/panels/EvidencePanel.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `panel:HeldPanel` | panel | components/legal/compliance/panels/HeldPanel.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `panel:InvoicePanel` | panel | components/legal/compliance/panels/InvoicePanel.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `form:KnowledgePanel` | form | components/legal/compliance/panels/KnowledgePanel.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `filter:KnowledgePanel` | filter | components/legal/compliance/panels/KnowledgePanel.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `panel:KnowledgePanel` | panel | components/legal/compliance/panels/KnowledgePanel.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `panel:MarketsPanel` | panel | components/legal/compliance/panels/MarketsPanel.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `panel:PartiesPanel` | panel | components/legal/compliance/panels/PartiesPanel.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `panel:RegimePanel` | panel | components/legal/compliance/panels/RegimePanel.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `panel:RegistrationsPanel` | panel | components/legal/compliance/panels/RegistrationsPanel.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `filter:ReportsPanel` | filter | components/legal/compliance/panels/ReportsPanel.vue, on 3 pages, not reached: no press led to it |  |
| rs··j | `panel:ReportsPanel` | panel | components/legal/compliance/panels/ReportsPanel.vue, on 3 pages, not reached: no press led to it |  |
| rs··j | `panel:ScreeningPanel` | panel | components/legal/compliance/panels/ScreeningPanel.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `panel:WorkflowsPanel` | panel | components/legal/compliance/panels/WorkflowsPanel.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `filter:DocumentFields` | filter | components/legal/documents/DocumentFields.vue, on 2 pages |  |
| rs··j | `filter:BookPicker` | filter | components/legal/filings/BookPicker.vue, on 8 pages, not reached: no press led to it |  |
| rs··j | `filter:ActRegister` | filter | components/legal/governance/ActRegister.vue, on 2 pages |  |
| rs··j | `filter:PortalFrame` | filter | components/legal/portal/PortalFrame.vue, on 9 pages |  |
| rs··j | `steps:WorkingBody` | steps | components/legal/tax/WorkingBody.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `filter:ComplianceModulePage` | filter | pages/legal/ComplianceModulePage.vue, on 2 pages |  |
| rs··j | `file:ComplianceReport.exportAcross` | file | `/api/v1/legal/compliance-reports/exports` |  |
| rs··j | `file:CustomReport.export` | file | `/api/v1/legal/custom-reports/{report}/export` |  |
| rs··j | `file:BooksAudit.export` | file | `/api/v1/legal/entities/{entity}/books-audit/export` |  |
| rs··j | `file:EntityStatements.export` | file | `/api/v1/legal/entities/{entity}/books/statements/{statement}/export` |  |
| rs··j | `file:ComplianceReport.export` | file | `/api/v1/legal/entities/{entity}/compliance-reports/exports` |  |
| rs··j | `file:LegalCorrespondence.evidence` | file | `/api/v1/legal/entities/{entity}/correspondence/{correspondence}/evidence/{document}/download` |  |
| rs··j | `file:LegalDocument.download` | file | `/api/v1/legal/entities/{entity}/documents/{document}/download` |  |
| rs··j | `file:LegalTransferPricing.export` | file | `/api/v1/legal/entities/{entity}/transfer-pricing/{workpaper}/export` |  |
| rs··j | `file:FilingDocument.download` | file | `/api/v1/legal/filings/documents/{document}/download` |  |
| rs··j | `file:PackVersion.file` | file | `/api/v1/legal/packs/{pack}/versions/{version}/file` |  |
| rs··j | `file:AdviserPortal.download` | file | `/api/v1/legal/portal/entities/{entity}/documents/{document}/download` |  |
| rs··j | `file:AdviserAssigned.report` | file | `/api/v1/legal/portal/entities/{entity}/reports/{report}/file` |  |
| rs··j | `file:AdviserPortal.reviewFile` | file | `/api/v1/legal/portal/entities/{entity}/reviews/{review}/file` |  |
| rs··j | `file:AdviserAssigned.take` | file | `/api/v1/legal/portal/entities/{entity}/rooms/{room}/documents/{paper}/copy` |  |
| rs··j | `file:LegalTaxWorking.workpaper` | file | `/api/v1/legal/tax-workings/{working}/workpaper` |  |

## Strategy (77 lines, 0 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| r···j | `web:strategy.site` | T5 Record | `/strategy/sources/sites/:host` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.readPage` | T5 Record | `/strategy/sources/pages/:page` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.run` | T5 Record | `/strategy/research/runs/:run` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.portfolioRecord` | T5 Record | `/strategy/portfolio/records/:record` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.request` | T5 Record | `/strategy/decisions/requests/:request` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.portfolioCompare` | T10 Comparison | `/strategy/portfolio/compare` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.portfolioCapital` | T3 Register | `/strategy/portfolio/capital` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.portfolioRecords` | T3 Register | `/strategy/portfolio/records` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.brand` | T5 Record | `/strategy/brands/:brand` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.find` | T5 Record | `/strategy/finds/:find` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.watchlist` | T5 Record | `/strategy/watchlists/:watchlist` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.watched` | T5 Record | `/strategy/watched/:item` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| rs··j | `web:strategy.presenceSite` | T5 Record | `/strategy/presence/:site` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| rs··j | `web:strategy.rival` | T5 Record | `/strategy/competitors/:party` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.entry` | T5 Record | `/strategy/expansion/:entry` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.market` | T5 Record | `/strategy/markets/:market` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.partner` | T5 Record | `/strategy/partners/:party` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.opportunity` | T5 Record | `/strategy/pipeline/:opportunity` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.paper` | T6 Paper | `/strategy/papers/:paper` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.guardian` | T5 Record | `/strategy/guardians/:guardian([a-z]+)` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.incident` | T5 Record | `/strategy/incidents/:incident` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| rs··j | `web:strategy.plan` | T5 Record | `/strategy/plans/:plan` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.analysis` | T5 Record | `/strategy/analyses/:analysis` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.capitalOption` | T5 Record | `/strategy/capital-options/:option` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| rs··j | `web:strategy.boardSession` | T5 Record | `/strategy/war-room/:session` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| rs··j | `web:strategy.decision` | T5 Record | `/strategy/decisions/:decision` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| rs··j | `web:strategy.brief` | T6 Paper | `/strategy/briefings/:brief` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.settings` | T9 Settings | `/strategy/settings` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.sources` | T3 Register | `/strategy/sources` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.budget` | T3 Register | `/strategy/budget` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.onboarding` | T7 Form and steps | `/strategy/onboarding` | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| rs··j | `web:strategy.knowledge` | T3 Register | `/strategy/knowledge` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.assets` | T3 Register | `/strategy/assets` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| rs··j | `web:strategy.brands` | T3 Register | `/strategy/brands` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.coverage` | T3 Register | `/strategy/coverage` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.research` | T3 Register | `/strategy/research` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.finds` | T4 Work queue | `/strategy/finds` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.exclusions` | T3 Register | `/strategy/exclusions` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.watchlists` | T3 Register | `/strategy/watchlists` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.presence` | T3 Register | `/strategy/presence` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| rs··j | `web:strategy.channels` | T3 Register | `/strategy/channels` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| rs··j | `web:strategy.reputation` | T2 Analysis | `/strategy/reputation` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.brandScore` | T2 Analysis | `/strategy/brand-score` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r·w·j | `web:strategy.presenceAdvice` | T3 Register | `/strategy/presence-advice` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| rs··j | `web:strategy.rivals` | T3 Register | `/strategy/competitors` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| rs··j | `web:strategy.rivalsCompare` | T10 Comparison | `/strategy/comparisons` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| rs··j | `web:strategy.rivalsChanges` | T3 Register | `/strategy/changes` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.expansion` | T3 Register | `/strategy/expansion` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.markets` | T3 Register | `/strategy/markets` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.gaps` | T3 Register | `/strategy/gaps` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.partners` | T3 Register | `/strategy/partners` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.opportunities` | T3 Register | `/strategy/pipeline` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.papers` | T6 Paper | `/strategy/papers` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.guard` | T3 Register | `/strategy/guardians` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.incidents` | T4 Work queue | `/strategy/incidents` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.forecasts` | T3 Register | `/strategy/forecasts` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.remedies` | T3 Register | `/strategy/remediation` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| rs··j | `web:strategy.health` | T3 Register | `/strategy/health` | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| rs··j | `web:strategy.plans` | T3 Register | `/strategy/plans` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| rs·kj | `web:strategy.objectives` | T3 Register | `/strategy/objectives` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.initiatives` | T3 Register | `/strategy/initiatives` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.analyses` | T3 Register | `/strategy/analyses` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.capitalOptions` | T3 Register | `/strategy/capital-options` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.portfolio` | T2 Analysis | `/strategy/portfolio` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.warRoom` | T4 Work queue | `/strategy/war-room` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| rs·kj | `web:strategy.decisions` | T4 Work queue | `/strategy/decisions` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.accountability` | T4 Work queue | `/strategy/accountability` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| rs·kj | `web:strategy.briefing` | T6 Paper | `/strategy/briefing` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| rs··j | `web:strategy.office` | T3 Register | `/strategy/office` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.briefings` | T6 Paper | `/strategy/briefings` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:strategy.workspace` | T4 Work queue | `/strategy/workspace` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| rs·kj | `web:strategy.officer` | T11 Conversation | `/strategy/officer` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| rs·kj | `web:strategy.tower` | T1 Command view | `/strategy` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| rs··j | `file:Paper.export` | file | `/api/v1/strategy/companies/{entity}/opportunities/papers/{paper}/versions/{version}/export` |  |
| rs··j | `file:Channel.exports` | file | `/api/v1/strategy/companies/{entity}/presence/channels/{place}/exports` |  |
| rs··j | `file:Channel.bring` | file | `/api/v1/strategy/companies/{entity}/presence/channels/{place}/exports` |  |
| rs··j | `file:Portfolio.export` | file | `/api/v1/strategy/group/export` |  |

## AI workforce and virtual office (72 lines, 0 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| r···j | `web:workforce.studio.preview` | T8 Workbench | `/workforce/studio/versions/:version/preview` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.studio.compare` | T8 Workbench | `/workforce/studio/versions/:version/compare` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.studio.template` | T8 Workbench | `/workforce/studio/templates/:template` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.studio.version` | T8 Workbench | `/workforce/studio/versions/:version` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| rs··j | `web:workforce.academyEmployee` | T5 Record | `/workforce/academy/employees/:deployment` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.trial` | T8 Workbench | `/workforce/academy/trials/:trial` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r·wkj | `web:workforce.material` | T5 Record | `/workforce/academy/materials/:material` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.quality.item` | T5 Record | `/workforce/quality/reviews/:review` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.studio.new` | T8 Workbench | `/workforce/studio/new` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.studio.templates` | T8 Workbench | `/workforce/studio/templates` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.skillReviews` | T3 Register | `/workforce/skills/review` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.materials` | T3 Register | `/workforce/academy/materials` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.exercises` | T3 Register | `/workforce/academy/exercises` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.feedback` | T3 Register | `/workforce/academy/feedback` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.rooms.arrange` | T14 Virtual office | `/workforce/rooms/arrange` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.rooms.versions` | T13 Structure | `/workforce/rooms/versions` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.costs.budgets` | T3 Register | `/workforce/costs/budgets` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.costs.lines` | T3 Register | `/workforce/costs/lines` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.costs.load` | T3 Register | `/workforce/costs/load` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.quality.reviews` | T3 Register | `/workforce/quality/reviews` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.quality.rules` | T3 Register | `/workforce/quality/rules` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.performance.advice` | T3 Register | `/workforce/performance/advice` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.employee.look` | T3 Register | `/workforce/employees/:deployment/look` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.employee` | T5 Record | `/workforce/employees/:deployment` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.person` | T5 Record | `/workforce/people/:person` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.skill` | T5 Record | `/workforce/skills/:skill([a-z_]+)` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.work.item` | T5 Record | `/workforce/work/:order` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.results.item` | T5 Record | `/workforce/results/:result` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.tower.count` | T5 Record | `/workforce/tower/:count([a-z]+\.[a-z_]+)` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.schedules.item` | T12 Calendar and timeline | `/workforce/schedules/:schedule` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.meetings.one` | T11 Conversation | `/workforce/meetings/:meeting` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.messages.one` | T11 Conversation | `/workforce/messages/:message` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r·wkj | `web:workforce.lesson` | T5 Record | `/workforce/lessons/:lesson` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.memoryItem` | T5 Record | `/workforce/memory/:knowledge` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.projects.item` | T5 Record | `/workforce/projects/:project` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.approvals.one` | T5 Record | `/workforce/approvals/:approval` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.performance.item` | T5 Record | `/workforce/performance/:deployment` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.settings` | T9 Settings | `/workforce/settings` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.office` | T14 Virtual office | `/workforce/office` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.organisation` | T13 Structure | `/workforce/organisation` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.employees` | T3 Register | `/workforce/employees` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.people` | T3 Register | `/workforce/people` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.mine` | T4 Work queue | `/workforce/my-work` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.studio` | T8 Workbench | `/workforce/studio` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.skills` | T3 Register | `/workforce/skills` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.work` | T4 Work queue | `/workforce/work` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.results` | T3 Register | `/workforce/results` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.tower` | T1 Command view | `/workforce/tower` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.day` | T4 Work queue | `/workforce/day` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.schedules` | T12 Calendar and timeline | `/workforce/schedules` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.health` | T3 Register | `/workforce/health` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.meetings` | T11 Conversation | `/workforce/meetings` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.assistant` | T11 Conversation | `/workforce/assistant` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.messages` | T11 Conversation | `/workforce/messages` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.academy` | T3 Register | `/workforce/academy` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.lessons` | T3 Register | `/workforce/lessons` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.memory` | T3 Register | `/workforce/memory` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.preferences` | T9 Settings | `/workforce/preferences` | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| r···j | `web:workforce.publicKnowledge` | T3 Register | `/workforce/public-knowledge` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.ask` | T11 Conversation | `/workforce/ask` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.projects` | T3 Register | `/workforce/projects` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.rooms` | T13 Structure | `/workforce/rooms` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.look` | T3 Register | `/workforce/my-look` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.costs` | T2 Analysis | `/workforce/costs` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.approvals` | T4 Work queue | `/workforce/approvals` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.governance` | T3 Register | `/workforce/governance` | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| r···j | `web:workforce.emergency` | T4 Work queue | `/workforce/emergency` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.trail` | T12 Calendar and timeline | `/workforce/trail` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.quality` | T2 Analysis | `/workforce/quality` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.performance` | T2 Analysis | `/workforce/performance` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:workforce.models` | T3 Register | `/workforce/models` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r··kj | `web:workforce` | T14 Virtual office | `/workforce`, not reached: it led to workforce.office | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |

## Enterprise center (V7) (116 lines, 216 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| r···j | `web:enterprise.improvement.new` | T7 Form and steps | `/enterprise/excellence/improvements/new` | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| | `part:enterprise/assure/BeginForm`* | part | in it | |
| r···j | `web:enterprise.procedure.new` | T7 Form and steps | `/enterprise/excellence/procedures/new` | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| r···j | `web:enterprise.connect` | T3 Register | `/enterprise/integrations/accounts/:account/connect`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `steps:ConnectPage`* | steps | in it | |
| r···j | `web:enterprise.procedure.writing` | T7 Form and steps | `/enterprise/excellence/procedures/:procedure/writing`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| r···j | `web:enterprise.improvement` | T5 Record | `/enterprise/excellence/improvements/:improvement`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:enterprise.assure.acts.*`*, `dialog:useImprovementActs.form`* | question | in it | |
| | `part:enterprise/assure/FoundOut`*, `part:enterprise/assure/NextStep`* | part | in it | |
| | `part:enterprise/assure/WorthTable`* | table | in it | |
| r···j | `web:enterprise.connector.writing` | T5 Record | `/enterprise/connectors/writing/:proposal`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:StepForm.shownSet`* | tabs | in it | |
| | `dialog:enterprise.builder.try.askTitle`*, `dialog:enterprise.builder.writing.describe`*, `dialog:enterprise.builder.writing.pages`*, `dialog:enterprise.builder.writing.handIn` | dialog | in it | |
| | `dialog:enterprise.builder.writing.drop` | question | in it | |
| | `filter:FieldRows`* | filter | in it | |
| | `form:StepForm@StepForm`* | form | in it | |
| | `steps:StepPins`* | steps | in it | |
| | `part:enterprise/builder/LineRead`*, `part:enterprise/builder/ProposedLines`*, `part:enterprise/builder/TryOut`*, `part:enterprise/builder/WhatWouldChange`* | part | in it | |
| r···j | `web:enterprise.connector.version` | T5 Record | `/enterprise/connectors/written/:version`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:VersionPage.sure`* | question | in it | |
| | `part:enterprise/builder/WhatDiffers`* | part | in it | |
| r···j | `web:enterprise.provider` | T5 Record | `/enterprise/integrations/catalogue/:provider([a-z][a-z0-9_]*)` | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| r···j | `web:enterprise.account` | T5 Record | `/enterprise/integrations/accounts/:account` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:AccountPage.part` | tabs | in it | |
| | `dialog:StorageOfAnAccount.decide`*, `dialog:enterprise.center.account.resumeTitle`*, `dialog:enterprise.center.right.takeBackTitle`*, `dialog:enterprise.center.right.allowTitle`*, `dialog:enterprise.center.right.moveTitle`*, `dialog:enterprise.center.right.backTitle`*, `dialog:enterprise.center.account.act.find_sources`*, `dialog:enterprise.center.steps.on`* | question | in it | |
| | `dialog:enterprise.center.words.meansTitle`*, `dialog:enterprise.center.right.*Title`*, `dialog:enterprise.center.account.changeTitle`*, `dialog:enterprise.center.account.pauseTitle`, `dialog:enterprise.center.account.leaveTitle`*, `dialog:enterprise.center.account.retireTitle`, `dialog:enterprise.center.right.budgetTitle`*, `dialog:enterprise.center.steps.tryIt`*, `dialog:enterprise.center.stops.stopTitle@useConnectedAccountActs` | dialog | in it | |
| | `steps:StepsDone`* | steps | in it | |
| | `part:enterprise/connect/ChangesOfAnAccount`*, `part:enterprise/connect/KeyOfAnAccount`*, `part:enterprise/connect/RightAndLimits`, `part:enterprise/connect/StorageOfAnAccount`*, `part:enterprise/connect/WhatPasses`*, `part:enterprise/connect/WordsNobodyKnows`* | part | in it | |
| r···j | `web:enterprise.source` | T5 Record | `/enterprise/integrations/sources/:source` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:SourcePage.part` | tabs | in it | |
| r···j | `web:enterprise.plan` | T5 Record | `/enterprise/excellence/plans/:plan`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:enterprise.keep.trialTitle`*, `dialog:enterprise.keep.decideTitle`*, `dialog:enterprise.keep.handTitle`*, `dialog:enterprise.keep.endTitle`* | dialog | in it | |
| | `steps:WhatIsDone`* | steps | in it | |
| | `part:enterprise/keep/FirstHours`*, `part:enterprise/keep/PapersOf`*, `part:enterprise/keep/TrialsOf`*, `part:enterprise/keep/VersionAgainst`* | part | in it | |
| r···j | `web:enterprise.procedure` | T5 Record | `/enterprise/excellence/procedures/:procedure`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| | `dialog:ProcedurePage.change`*, `dialog:enterprise.keep.aboutTitle`*, `dialog:ProcedurePage.end`*, `dialog:enterprise.keep.endProcedureTitle`* | dialog | in it | |
| | `part:enterprise/keep/HowFollowed`*, `part:enterprise/keep/WhenItHeld`* | part | in it | |
| r···j | `web:enterprise.experiment` | T5 Record | `/enterprise/marketing/experiments/:experiment`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| | `part:enterprise/marketing/GroupsOfTrial`* | part | in it | |
| r···j | `web:enterprise.project_plan` | T5 Record | `/enterprise/technology/plans/:plan`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| | `dialog:PlanPage.endTitle`* | question | in it | |
| | `dialog:PlanPage.seenTitle`* | dialog | in it | |
| | `part:marks/Skyline`* | part | in it | |
| r···j | `web:enterprise.alert` | T5 Record | `/enterprise/tower/alerts/:alert([a-z][a-z._]*-\d+)` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:enterprise.tower.putOff`, `dialog:enterprise.tower.close`* | dialog | in it | |
| r···j | `web:enterprise.request` | T5 Record | `/enterprise/tower/requests/:request`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:enterprise.conflict` | T5 Record | `/enterprise/questions/conflicts/:conflict`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| | `part:enterprise/trust/BothRecords`*, `part:enterprise/trust/ConflictAnswer`* | part | in it | |
| r···j | `web:enterprise.file` | T5 Record | `/enterprise/integrations/files/:id`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:enterprise.files.file.letGoTitle`* | question | in it | |
| | `dialog:enterprise.files.file.undoTitle` | dialog | in it | |
| | `form:FileDecision`* | form | in it | |
| | `filter:FileShape`* | filter | in it | |
| | `part:enterprise/files/FileLines`*, `part:enterprise/files/FileStatements`*, `part:enterprise/files/FirstLines`*, `part:marks/Strokes`* | part | in it | |
| r···j | `web:enterprise.connectors` | T3 Register | `/enterprise/connectors/written` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:enterprise.builder.list.begin` | dialog | in it | |
| | `part:enterprise/builder/BeingWritten`* | part | in it | |
| r···j | `web:enterprise.catalogue` | T3 Register | `/enterprise/integrations/catalogue` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `filter:CataloguePage` | filter | in it | |
| r···j | `web:enterprise.consent` | T3 Register | `/enterprise/connect/back` | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| r···j | `web:enterprise.hosts` | T13 Structure | `/enterprise/integrations/hosts` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:enterprise.center.hosts.nameTitle`* | dialog | in it | |
| | `dialog:enterprise.center.hosts.approveSays`*, `dialog:enterprise.center.hosts.dropTitle` | question | in it | |
| r···j | `web:enterprise.stops` | T4 Work queue | `/enterprise/settings/stops` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:enterprise.center.stops.stopTitle@StopsPage`, `dialog:enterprise.center.stops.stopEveryTitle`*, `dialog:enterprise.center.stops.goOnTitle`* | dialog | in it | |
| | `dialog:enterprise.center.stops.goOnEveryTitle`* | question | in it | |
| r···j | `web:enterprise.keeping` | T3 Register | `/enterprise/settings/keeping` | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| | `dialog:enterprise.center.keeping.changeTitle`, `dialog:enterprise.center.keeping.forgetTitle` | dialog | in it | |
| r···j | `web:enterprise.holders` | T3 Register | `/enterprise/settings/holders` | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| | `part:enterprise/connect/SensitiveRights`* | part | in it | |
| r···j | `web:enterprise.price_rules` | T3 Register | `/enterprise/commerce/price-rules` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:PriceRulesPage.propose`* | dialog | in it | |
| | `dialog:enterprise.commerce.endTitle`* | question | in it | |
| | `part:enterprise/commerce/RuleList`*, `part:enterprise/commerce/RuleWaits`*, `part:enterprise/commerce/StoresOfRules`* | part | in it | |
| r···j | `web:enterprise.files` | T3 Register | `/enterprise/integrations/files` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:enterprise.files.shapes.endTitle`* | question | in it | |
| | `dialog:enterprise.files.source.open`, `dialog:enterprise.files.bring.title` | dialog | in it | |
| | `part:enterprise/files/FilesReach`*, `part:enterprise/files/KnownShapes`, `part:enterprise/files/NextFile`* | part | in it | |
| r···j | `web:enterprise.follows` | T3 Register | `/enterprise/events/follows` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:enterprise.hub.rules.title@FollowsPage` | dialog | in it | |
| | `dialog:enterprise.hub.rules.title@FollowsPage~2` | question | in it | |
| r···j | `web:enterprise.things_we_need` | T4 Work queue | `/enterprise/excellence/hangs-on` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:enterprise.keep.addTitle`*, `dialog:enterprise.keep.changeThing`*, `dialog:enterprise.keep.tieThing`*, `dialog:enterprise.keep.riskDo`* | dialog | in it | |
| | `part:enterprise/keep/ThingRow`*, `part:enterprise/keep/WithoutIt`* | part | in it | |
| r···j | `web:enterprise.plans` | T3 Register | `/enterprise/excellence/plans` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `part:enterprise/keep/BackInTime`*, `part:enterprise/keep/PlanSoFar`* | part | in it | |
| r···j | `web:enterprise.experiments` | T3 Register | `/enterprise/marketing/experiments` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| r···j | `web:enterprise.creative_themes` | T3 Register | `/enterprise/marketing/themes` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:enterprise.marketing.themes.say` | dialog | in it | |
| | `part:enterprise/marketing/WordsOfCreatives`* | part | in it | |
| r···j | `web:enterprise.processes` | T3 Register | `/enterprise/excellence/processes` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `steps:AgreedWay`* | steps | in it | |
| | `part:enterprise/ops/AgreedVersion`*, `part:enterprise/ops/EveryProcess`*, `part:enterprise/ops/EvidenceSides`*, `part:enterprise/ops/ProcessNext`*, `part:enterprise/ops/ProcessTargets`, `part:enterprise/ops/ThoughtRows` | part | in it | |
| r···j | `web:enterprise.supply_rules` | T3 Register | `/enterprise/supply/rules` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:enterprise.supply.store.title`, `dialog:enterprise.supply.bill.title`, `dialog:enterprise.supply.score.title`, `dialog:enterprise.supply.shares.title`, `dialog:enterprise.supply.shares.shareTitle`*, `dialog:enterprise.supply.look.title`* | dialog | in it | |
| | `dialog:enterprise.supply.end.title` | question | in it | |
| | `part:enterprise/supply/BillsShared`*, `part:enterprise/supply/CountsApart`*, `part:enterprise/supply/ScoreWeights`* | part | in it | |
| r···j | `web:enterprise.project_plans` | T3 Register | `/enterprise/technology/plans` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:PlansPage.writeTitle`* | dialog | in it | |
| | `part:enterprise/tech/HowFar`*, `part:enterprise/tech/WithoutPlan`* | part | in it | |
| r···j | `web:enterprise.cost_rules` | T3 Register | `/enterprise/technology/cost-rules` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:CostRulesPage.propose`* | dialog | in it | |
| | `dialog:CostRulesPage.endTitle`* | question | in it | |
| | `part:marks/Streams`* | part | in it | |
| r···j | `web:enterprise.tolerances` | T3 Register | `/enterprise/cases/tolerances` | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| | `part:enterprise/ties/AloneOrTwo`*, `part:marks/Gates`* | part | in it | |
| r···j | `web:enterprise.weights` | T3 Register | `/enterprise/tower/weights` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:enterprise.tower.propose` | dialog | in it | |
| r···j | `web:enterprise.accounts` | T3 Register | `/enterprise/treasury/accounts` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `part:enterprise/treasury/AccountCard` | part | in it | |
| r···j | `web:enterprise.money.way` | T5 Record | `/enterprise/money/:kind([a-z]+)/:origin/:key` | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| | `part:enterprise/ties/SaleWords`*, `part:enterprise/ties/WayStations`* | part | in it | |
| r···j | `web:enterprise.leak` | T5 Record | `/enterprise/leaks/:leak`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| | `dialog:enterprise.assure.followDo@LeakPage` | question | in it | |
| | `dialog:enterprise.assure.acceptDo`* | dialog | in it | |
| | `part:enterprise/assure/LeakAnswer`*, `part:enterprise/assure/WhatIsMissing`* | part | in it | |
| r···j | `web:enterprise.event` | T5 Record | `/enterprise/events/:event` | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| | `part:enterprise/hub/HowItCame`*, `part:enterprise/hub/TurnLines` | part | in it | |
| r···j | `web:enterprise.match` | T5 Record | `/enterprise/matches/:match` | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| | `part:enterprise/links/BothSides`, `part:enterprise/links/MatchDecision`*, `part:enterprise/links/WhatMoves` | part | in it | |
| r···j | `web:enterprise.thing` | T5 Record | `/enterprise/things/:thing` | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| | `part:enterprise/links/DecisionsMade`* | part | in it | |
| r···j | `web:enterprise.budget` | T5 Record | `/enterprise/budgets/:version`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:BudgetPage.askTitle`*, `dialog:BudgetPage.throwTitle`* | question | in it | |
| | `dialog:WhereItGoes.keepTitle`* | dialog | in it | |
| | `part:enterprise/plan/AmountBars`*, `part:enterprise/plan/PeriodColumns`*, `part:enterprise/plan/WhereItGoes`* | part | in it | |
| r···j | `web:enterprise.case` | T5 Record | `/enterprise/cases/:case` | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| | `dialog:enterprise.assure.followDo@CasePage` | question | in it | |
| | `steps:CaseSteps`* | steps | in it | |
| | `part:enterprise/ties/CaseDecision`*, `part:enterprise/ties/CaseGap`*, `part:enterprise/ties/CouldBe`*, `part:enterprise/ties/KeptBack`* | part | in it | |
| r···j | `web:enterprise.agreement` | T5 Record | `/enterprise/agreements/:term`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:AgreementPage.askTitle`*, `dialog:AgreementPage.dropTitle`*, `dialog:AgreementPage.takeUp`*, `dialog:AgreementPage.takeBackTitle`* | question | in it | |
| | `dialog:AgreementPage.endTitle`*, `dialog:AgreementPage.creditTitle@AgreementPage`*, `dialog:AgreementPage.creditTitle@AgreementPage~2`* | dialog | in it | |
| | `part:enterprise/terms/OnePeriod`*, `part:enterprise/terms/TermDays`*, `part:enterprise/terms/ThePassage`*, `part:enterprise/terms/WhatItSaysInNumbers`* | part | in it | |
| r···j | `web:enterprise.integrations` | T2 Analysis | `/enterprise/integrations` | loading, error, forbidden, offline, old, missing, empty, unknown, sending, done, refused, waiting |
| r···j | `web:enterprise.data` | T2 Analysis | `/enterprise/data` | loading, error, forbidden, offline, old, missing, empty, unknown, sending, done, refused, waiting |
| r···j | `web:enterprise.marketing` | T2 Analysis | `/enterprise/marketing` | loading, error, forbidden, offline, old, missing, empty, unknown, sending, done, refused, waiting |
| r···j | `web:enterprise.commerce` | T2 Analysis | `/enterprise/commerce` | loading, error, forbidden, offline, old, missing, empty, unknown, sending, done, refused, waiting |
| r···j | `web:enterprise.treasury` | T2 Analysis | `/enterprise/treasury` | loading, error, forbidden, offline, old, missing, empty, unknown, sending, done, refused, waiting |
| r···j | `web:enterprise.supply` | T2 Analysis | `/enterprise/supply` | loading, error, forbidden, offline, old, missing, empty, unknown, sending, done, refused, waiting |
| r···j | `web:enterprise.technology` | T2 Analysis | `/enterprise/technology` | loading, error, forbidden, offline, old, missing, empty, unknown, sending, done, refused, waiting |
| r···j | `web:enterprise.excellence` | T2 Analysis | `/enterprise/excellence` | loading, error, forbidden, offline, old, missing, empty, unknown, sending, done, refused, waiting |
| r···j | `web:enterprise.settings` | T9 Settings | `/enterprise/settings` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····j | `web:enterprise.events` | T3 Register | `/enterprise/events` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `filter:EventFilters`* | filter | in it | |
| | `part:enterprise/hub/HubHealth`, `part:enterprise/hub/WhoHeard`* | part | in it | |
| ····j | `web:enterprise.messages` | T11 Conversation | `/enterprise/messages` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:enterprise.hub.messages.once.title`*, `dialog:enterprise.hub.messages.secretFirstTitle`*, `dialog:enterprise.hub.messages.againTitle`* | dialog | in it | |
| | `dialog:enterprise.hub.messages.makeTitle`*, `dialog:useDoors.move`* | question | in it | |
| | `filter:MessageFilters`* | filter | in it | |
| | `part:enterprise/hub/DoorList`, `part:enterprise/hub/EnterThere`*, `part:enterprise/hub/NextAtDoors`* | part | in it | |
| r···j | `web:enterprise.matches` | T4 Work queue | `/enterprise/matches` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:MatchesPage.yesTo`* | dialog | in it | |
| | `part:enterprise/links/MatchRow`, `part:enterprise/links/QuestionLanes`* | part | in it | |
| r···j | `web:enterprise.budgets` | T2 Analysis | `/enterprise/budgets` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `part:enterprise/plan/BudgetYears`* | part | in it | |
| r···j | `web:enterprise.agreements` | T3 Register | `/enterprise/agreements` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:AgreementsPage.readTitle@AgreementsPage`*, `dialog:AgreementsPage.writeTitle`* | dialog | in it | |
| | `dialog:AgreementsPage.readTitle@AgreementsPage~2`* | question | in it | |
| | `part:enterprise/terms/HoldingStairs`*, `part:enterprise/terms/TermRows`* | part | in it | |
| ····j | `web:enterprise.cases` | T4 Work queue | `/enterprise/cases` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `filter:CaseFilters`* | filter | in it | |
| | `part:enterprise/ties/CaseTable` | table | in it | |
| | `part:enterprise/ties/FacingRows`*, `part:enterprise/ties/FirstCase`*, `part:marks/Reflection`* | part | in it | |
| r···j | `web:enterprise.money` | T3 Register | `/enterprise/money` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `form:FollowNumber`* | form | in it | |
| | `steps:MoneyChain`* | steps | in it | |
| | `part:enterprise/ties/TiedCell`* | part | in it | |
| r···j | `web:enterprise.questions` | T4 Work queue | `/enterprise/questions` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:enterprise.trust.lookTitle` | dialog | in it | |
| | `part:enterprise/trust/ChangesLead`*, `part:enterprise/trust/FirstQuestion`*, `part:enterprise/trust/SourceChanges`*, `part:marks/AgainstUsual`* | part | in it | |
| r···j | `web:enterprise.authority` | T13 Structure | `/enterprise/authority` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:enterprise.trust.changeTitle`, `dialog:enterprise.trust.askTitle`, `dialog:enterprise.trust.expect` | dialog | in it | |
| | `part:enterprise/trust/BeforeAfter`*, `part:enterprise/trust/ChosenFact`* | part | in it | |
| r···j | `web:enterprise` | T1 Command view | `/enterprise` | loading, error, forbidden, offline, old, missing, empty, unknown, sending, done, refused, waiting |
| rs··j | `dialog:strategy.web.several.title` | dialog | components/center/SeveralCompanies.vue, on 9 pages |  |
| rs··j | `dialog:reports.scheduleTitle@PlanAView` | dialog | components/enterprise/PlanAView.vue, on 9 pages |  |
| rs··j | `dialog:enterprise.center.refused.play` | question | components/enterprise/connect/RefusedList.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `dialog:enterprise.center.refused.leaveTitle` | dialog | components/enterprise/connect/RefusedList.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `dialog:enterprise.center.runs.stopTitle` | question | components/enterprise/connect/RunList.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `dialog:enterprise.center.runs.goOn` | question | components/enterprise/connect/RunList.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `dialog:enterprise.center.reading.chooseTitle@StreamList` | dialog | components/enterprise/connect/StreamList.vue, on 3 pages, not reached: no press led to it |  |
| rs··j | `dialog:enterprise.center.reading.chooseTitle@StreamList~2` | question | components/enterprise/connect/StreamList.vue, on 3 pages, not reached: no press led to it |  |
| rs··j | `dialog:enterprise.center.reading.now` | question | components/enterprise/connect/StreamList.vue, on 3 pages, not reached: no press led to it |  |
| rs··j | `dialog:enterprise.center.reading.daysTitle@StreamList` | dialog | components/enterprise/connect/StreamList.vue, on 3 pages, not reached: no press led to it |  |
| rs··j | `dialog:enterprise.center.reading.daysTitle@StreamList~2` | dialog | components/enterprise/connect/StreamList.vue, on 3 pages, not reached: no press led to it |  |
| rs··j | `dialog:enterprise.center.reading.compareTitle` | dialog | components/enterprise/connect/StreamList.vue, on 3 pages, not reached: no press led to it |  |
| rs··j | `dialog:enterprise.center.reading.againTitle` | dialog | components/enterprise/connect/StreamList.vue, on 3 pages, not reached: no press led to it |  |
| rs··j | `dialog:enterprise.keep.askTitle` | dialog | components/enterprise/keep/useApprovalForm.js, on 2 pages |  |
| rs··j | `dialog:enterprise.keep.planTitle` | dialog | components/enterprise/keep/usePlanForm.js, on 2 pages |  |
| rs··j | `dialog:enterprise.keep.changeDraft` | dialog | components/enterprise/keep/usePlanForm.js, on 2 pages |  |
| rs··j | `dialog:enterprise.terms.changeTitle` | dialog | components/enterprise/terms/useTermForm.js, on 2 pages, not reached: no press led to it |  |
| rs··j | `dialog:useExperimentActs.step@useExperimentActs` | dialog | composables/useExperimentActs.js, on 2 pages, not reached: it is called by a name the source does not say |  |
| rs··j | `dialog:useExperimentActs.step@useExperimentActs~2` | dialog | composables/useExperimentActs.js, on 2 pages, not reached: it is called by a name the source does not say |  |
| rs··j | `dialog:enterprise.marketing.write.title` | dialog | composables/useExperimentActs.js, on 2 pages |  |
| rs··j | `dialog:enterprise.marketing.change.title` | dialog | composables/useExperimentActs.js, on 2 pages, not reached: no press led to it |  |
| rs··j | `dialog:useExperimentActs.change` | dialog | composables/useExperimentActs.js, on 2 pages, not reached: it is called by a name the source does not say |  |
| rs··j | `dialog:useMoneyActs.ask` | dialog | composables/useMoneyActs.js, on 3 pages, not reached: it is called by a name the source does not say |  |
| rs··j | `dialog:useMoneyActs.answer@useMoneyActs` | dialog | composables/useMoneyActs.js, on 3 pages, not reached: it is called by a name the source does not say |  |
| rs··j | `dialog:useMoneyActs.answer@useMoneyActs~2` | dialog | composables/useMoneyActs.js, on 3 pages, not reached: it is called by a name the source does not say |  |
| rs··j | `dialog:useMoneyActs.propose@useMoneyActs` | dialog | composables/useMoneyActs.js, on 3 pages, not reached: it is called by a name the source does not say |  |
| rs··j | `dialog:useMoneyActs.propose@useMoneyActs~2` | dialog | composables/useMoneyActs.js, on 3 pages, not reached: it is called by a name the source does not say |  |
| rs··j | `dialog:usePlayAgain.play` | dialog | composables/usePlayAgain.js, on 2 pages, not reached: it is called by a name the source does not say |  |
| rs··j | `dialog:useThingActs.ask` | dialog | composables/useThingActs.js, on 3 pages, not reached: it is called by a name the source does not say |  |
| rs··j | `dialog:enterprise.center.steps.whoseTitle` | dialog | composables/useWhoseSource.js, on 2 pages, not reached: no press led to it |  |
| rs··j | `dialog:enterprise.center.steps.takeBackTitle` | question | composables/useWhoseSource.js, on 2 pages |  |
| rs··j | `dialog:useBudgetForms.amounts` | dialog | pages/enterprise/plan/useBudgetForms.js, on 2 pages, not reached: it is called by a name the source does not say |  |
| rs··j | `dialog:useBudgetForms.reviseTitle` | question | pages/enterprise/plan/useBudgetForms.js, on 2 pages, not reached: no press led to it |  |
| rs··j | `dialog:useBudgetForms.revising` | question | pages/enterprise/plan/useBudgetForms.js, on 2 pages, not reached: it is called by a name the source does not say |  |
| rs··j | `dialog:useBudgetForms.writeTitle` | dialog | pages/enterprise/plan/useBudgetForms.js, on 2 pages, not reached: no press led to it |  |
| rs··j | `dialog:useBudgetForms.write` | question | pages/enterprise/plan/useBudgetForms.js, on 2 pages, not reached: no press led to it |  |
| rs··j | `dialog:useBudgetForms.after` | question | pages/enterprise/plan/useBudgetForms.js, on 2 pages, not reached: it is called by a name the source does not say |  |
| rs··j | `dialog:useBudgetForms.changeTitle` | question | pages/enterprise/plan/useBudgetForms.js, on 2 pages, not reached: no press led to it |  |
| rs··j | `filter:ViewFile` | filter | components/enterprise/ViewFile.vue, on 9 pages |  |
| rs··j | `filter:ViewFilters` | filter | components/enterprise/ViewFilters.vue, on 9 pages |  |
| rs··j | `steps:WhatItAsks` | steps | components/enterprise/connect/WhatItAsks.vue, on 2 pages |  |
| rs··j | `steps:RoadOfSteps` | steps | components/enterprise/keep/RoadOfSteps.vue, on 3 pages, not reached: no press led to it |  |
| rs··j | `steps:StepsAgainst` | steps | components/enterprise/keep/StepsAgainst.vue, on 4 pages, not reached: no press led to it |  |
| ·s··j | `steps:IdeasOpening` | steps | components/enterprise/opening/IdeasOpening.vue, on 9 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `steps:PromiseDrawing` | steps | components/enterprise/terms/PromiseDrawing.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `form:FormAndEffect` | form | components/layout/FormAndEffect.vue, on 4 pages, not reached: no press led to it |  |
| rs··j | `panel:FormAndEffect` | panel | components/layout/FormAndEffect.vue, on 4 pages, not reached: no press led to it |  |
| rs··j | `file:Diagnosis.file` | file | `/api/v1/enterprise/companies/{entity}/accounts/{account}/diagnosis/file` |  |
| rs··j | `file:File.template` | file | `/api/v1/enterprise/companies/{entity}/files/kinds/{kind}/template` |  |
| rs··j | `file:View.file` | file | `/api/v1/enterprise/views/{view}/file` |  |

## Settings and administration (22 lines, 98 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| r···j | `web:admin.recovery` | T5 Record | `/admin/recoveries/:recovery` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:RecoveryPage.agree@RecoveryPage`*, `dialog:RecoveryPage.agree@RecoveryPage~2`* | question | in it | |
| | `dialog:RecoveryPage` | dialog | in it | |
| r···j | `web:admin.users` | T3 Register | `/admin/users` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:UsersPage.lens` | tabs | in it | |
| | `dialog:app.edit@UsersPage`, `dialog:admin.users.setPasswordTitle`, `dialog:admin.users.remove`, `dialog:admin.users.restoredTitle`* | dialog | in it | |
| | `form:UsersPage`, `form:UsersPage~2` | form | in it | |
| | `part:access/PeopleByRole`*, `part:access/PersonRecord` | part | in it | |
| r···j | `web:admin.permissions` | T9 Settings | `/admin/permissions` | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| | `tabs:PermissionCenterPage.filter` | tabs | in it | |
| | `dialog:permissions.byCompany.give` | dialog | in it | |
| | `filter:PermissionCenterPage` | filter | in it | |
| | `panel:PermissionCenterPage` | panel | in it | |
| | `part:access/CompanyGrants`, `part:access/PermissionDots`*, `part:access/WhoDecides`* | part | in it | |
| r···j | `web:admin.recoveries` | T3 Register | `/admin/recoveries` | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| | `dialog:recovery.open`*, `dialog:recovery.one.withdrawTitle`, `dialog:recovery.terms.change` | dialog | in it | |
| | `part:recovery/OpenRecovery`*, `part:recovery/WaitGate`* | part | in it | |
| r···j | `web:admin.files` | T3 Register | `/admin/files` | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| | `dialog:filesAside.destroyTitle` | dialog | in it | |
| | `part:access/Sieve`* | part | in it | |
| r···j | `web:admin.roles` | T9 Settings | `/admin/roles` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:app.edit@RolesPage`, `dialog:app.delete@RolesPage` | dialog | in it | |
| | `form:RolesPage` | form | in it | |
| | `part:access/RoleMatrix`* | table | in it | |
| | `part:access/RoleRecord`, `part:access/RoleStrip`* | part | in it | |
| r···j | `web:admin.companies` | T9 Settings | `/admin/companies` | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| | `dialog:app.edit@CompaniesPage` | dialog | in it | |
| r···j | `web:admin.odoo` | T9 Settings | `/admin/odoo` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:admin.odoo.addAccount`, `dialog:admin.odoo.keyEndTitle`, `dialog:admin.odoo.removeAccount`, `dialog:admin.odoo.clearKey`, `dialog:admin.odoo.setup.act.goLive`* | dialog | in it | |
| | `form:AuthorizedHosts`, `form:KeyDialog`, `form:PrivateDestination`, `form:ProtocolCard`, `form:OdooPage`, `form:OdooPage~2` | form | in it | |
| | `steps:PrivateDestination`, `steps:SetupGuide` | steps | in it | |
| | `part:odoo/AddConnectionDialog`, `part:odoo/ConnectionCompanies`, `part:odoo/ReleaseDifferences`, `part:odoo/RemoveConnectionDialog` | part | in it | |
| r···j | `web:admin.sync` | T9 Settings | `/admin/sync` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `filter:SyncPage` | filter | in it | |
| | `part:access/DataLoom`*, `part:odoo/FirstReading`, `part:odoo/InvoiceLines` | part | in it | |
| r···j | `web:admin.brands` | T9 Settings | `/admin/brands` | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| | `dialog:app.edit@BrandsPage`, `dialog:admin.brands.addMapping` | dialog | in it | |
| | `part:access/WhatBelongs`* | part | in it | |
| r···j | `web:admin.thresholds` | T9 Settings | `/admin/thresholds` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:app.edit@ThresholdsPage` | dialog | in it | |
| | `part:access/WhoIsAsked`* | part | in it | |
| r···j | `web:admin.ai` | T9 Settings | `/admin/ai` | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| | `dialog:AiPage`, `dialog:ai.models.verify`* | dialog | in it | |
| | `form:ConversationsKept`, `form:AiPage` | form | in it | |
| | `part:access/WayThrough`*, `part:access/WhoAnswers`* | part | in it | |
| r···j | `web:admin.benchmarks` | T10 Comparison | `/admin/benchmarks` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `part:access/QuestionField`* | part | in it | |
| r···j | `web:admin.dataQuality` | T3 Register | `/admin/data-quality` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `part:access/FiguresTouched`*, `part:access/FoundHeaps`* | part | in it | |
| r···j | `web:admin.reconciliation` | T6 Paper | `/admin/reconciliation` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `filter:ReconciliationPage` | filter | in it | |
| | `part:access/MeasureField`*, `part:access/TwoBooks`* | part | in it | |
| r···j | `web:admin.accounts` | T9 Settings | `/admin/accounts` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:AccountCategoriesPage.side` | tabs | in it | |
| | `filter:AccountCategoriesPage` | filter | in it | |
| | `part:AccountRoleSheet`, `part:access/MeaningDrawers`* | part | in it | |
| r···j | `web:admin.audit` | T12 Calendar and timeline | `/admin/audit` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `filter:AuditLogPage` | filter | in it | |
| | `part:access/SealedRope`* | part | in it | |
| r···j | `web:admin.errors` | T3 Register | `/admin/errors` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `filter:ErrorsPage` | filter | in it | |
| | `part:access/FaultLives`*, `part:legal/work/LegalWorkHealth` | part | in it | |
| r···j | `web:admin.integrations` | T9 Settings | `/admin/integrations` | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| | `dialog:IntegrationsPage.label`* | dialog | in it | |
| | `steps:ServiceTracks`* | steps | in it | |
| | `part:access/ServiceHeld`*, `part:access/ServiceNext`* | part | in it | |
| r···j | `web:settings` | T9 Settings | `/settings` | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| | `dialog:settings.enableTwoFactor`, `dialog:settings.regenerate`*, `dialog:settings.secondFactor.offTitle`*, `dialog:auth.changePassword`*, `dialog:settings.federated.removeOf`*, `dialog:settings.revokeOf`, `dialog:settings.revokeAll` | dialog | in it | |
| | `part:access/AuthenticatorSetup`*, `part:access/QrPicture`*, `part:access/RecoveryCodes`*, `part:access/SecondFactor`, `part:access/SignedInDevices`, `part:access/TwoGates`*, `part:access/WordsAndTheme` | part | in it | |
| rs··j | `dialog:AskOnce` | dialog | components/legal/AskOnce.vue, on 8 pages, not reached: it is called by a name the source does not say |  |
| rs··j | `file:Reconciliation.export` | file | `/api/v1/admin/reconciliation/export` |  |

## Between the centers (464 lines, 0 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| rs··j | `tabs:DateFilterSheet.taxBasis` | tabs | components/DateFilterSheet.vue, on 423 pages |  |
| rs·kj | `tabs:ProofFields.modelValue.from` | tabs | components/legal/letters/ProofFields.vue, on 5 pages |  |
| rs··j | `tabs:PaperMoney.way.key` | tabs | components/strategy/chances/PaperMoney.vue, on 2 pages |  |
| rs··j | `tabs:LaidOptions.by` | tabs | components/strategy/group/LaidOptions.vue, on 3 pages, not reached: no press led to it |  |
| rs··j | `tabs:ImportRecord.state` | tabs | components/strategy/know/ImportRecord.vue, on 2 pages |  |
| rs··j | `tabs:OfficeBar.store.view` | tabs | components/workforce/OfficeBar.vue |  |
| rs·kj | `tabs:CataloguePart.group` | tabs | components/workforce/arrange/CataloguePart.vue, on 3 pages |  |
| rs·kj | `tabs:HousePlan.floor` | tabs | components/workforce/arrange/HousePlan.vue, on 4 pages |  |
| rs·kj | `tabs:StageBar.as` | tabs | components/workforce/arrange/StageBar.vue, on 3 pages |  |
| rs·kj | `tabs:StageBar.wide` | tabs | components/workforce/arrange/StageBar.vue, on 3 pages |  |
| rs·kj | `tabs:Workshop.place.floor` | tabs | components/workforce/arrange/Workshop.vue, on 3 pages |  |
| rs·kj | `tabs:Workshop.tab` | tabs | components/workforce/arrange/Workshop.vue, on 3 pages |  |
| rs·kj | `tabs:KeptPart.stand` | tabs | components/workforce/memory/KeptPart.vue, on 3 pages |  |
| rs·kj | `tabs:StageTools.drawing` | tabs | components/workforce/office/StageTools.vue, on 3 pages |  |
| ···k· | `tabs:ComingPart.days@ComingPart` | tabs | components/workforce/ops/ComingPart.vue, on 3 pages |  |
| ···k· | `tabs:ComingPart.days@ComingPart~2` | tabs | components/workforce/ops/ComingPart.vue, on 3 pages |  |
| rs·kj | `tabs:ChooseWho.being` | tabs | components/workforce/shared/ChooseWho.vue, on 10 pages |  |
| ···k· | `tabs:MessagesNarrow.box` | tabs | components/workforce/talk/MessagesNarrow.vue, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `tabs:WritePoint.kind` | tabs | components/workforce/talk/WritePoint.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `tabs:ResultPart.table.id` | tabs | components/workforce/work/ResultPart.vue, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `tabs:ResultRest.shown.key` | tabs | components/workforce/work/ResultRest.vue, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `tabs:DecisionPage.tab` | tabs | pages/strategy/board/DecisionPage.vue, on 2 pages |  |
| rs·kj | `tabs:DecisionsPage.view` | tabs | pages/strategy/board/DecisionsPage.vue, on 2 pages |  |
| rs··j | `tabs:SessionPage.tab` | tabs | pages/strategy/board/SessionPage.vue, on 2 pages |  |
| rs··j | `tabs:OpportunityPage.tab` | tabs | pages/strategy/chances/OpportunityPage.vue, on 2 pages |  |
| rs··j | `tabs:PipelinePage.view` | tabs | pages/strategy/chances/PipelinePage.vue, on 2 pages |  |
| rs··j | `tabs:ForecastsPage.which` | tabs | pages/strategy/guard/ForecastsPage.vue, on 2 pages |  |
| rs··j | `tabs:BrandsPage.tab` | tabs | pages/strategy/know/BrandsPage.vue, on 2 pages |  |
| rs··j | `tabs:KnowledgePage.tab` | tabs | pages/strategy/know/KnowledgePage.vue, on 2 pages |  |
| rs··j | `tabs:FindsPage.filters.strength` | tabs | pages/strategy/look/FindsPage.vue, on 2 pages |  |
| rs·kj | `tabs:BriefingPage.show` | tabs | pages/strategy/office/BriefingPage.vue, on 2 pages, not reached: no press led to it |  |
| rs·kj | `tabs:TowerPage.days@TowerPage` | tabs | pages/strategy/office/TowerPage.vue, on 2 pages, not reached: no press led to it |  |
| rs·kj | `tabs:TowerPage.days@TowerPage~2` | tabs | pages/strategy/office/TowerPage.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `tabs:PlanPage.tab` | tabs | pages/strategy/plans/PlanPage.vue, on 2 pages, not reached: its page has more to press than one visit presses |  |
| rsw·j | `tabs:BrandScorePage.days` | tabs | pages/strategy/presence/BrandScorePage.vue, on 2 pages |  |
| rs··j | `tabs:ChangesPage.view` | tabs | pages/strategy/rivals/ChangesPage.vue, on 2 pages |  |
| rs··j | `tabs:ComparisonsPage.view` | tabs | pages/strategy/rivals/ComparisonsPage.vue, on 2 pages |  |
| rs··j | `tabs:ComparisonsPage.asked.price` | tabs | pages/strategy/rivals/ComparisonsPage.vue, on 2 pages |  |
| rs··j | `tabs:CompetitorPage.tab` | tabs | pages/strategy/rivals/CompetitorPage.vue, on 2 pages |  |
| rs·kj | `tabs:VersionsPage.floor` | tabs | pages/workforce/arrange/VersionsPage.vue, on 3 pages |  |
| rs·kj | `tabs:ProjectsPage.isOver` | tabs | pages/workforce/chief/ProjectsPage.vue, on 3 pages |  |
| rs·kj | `tabs:ApprovalsPage.view` | tabs | pages/workforce/gov/ApprovalsPage.vue, on 3 pages |  |
| rs·kj | `tabs:MemoryPage.part` | tabs | pages/workforce/memory/MemoryPage.vue, on 3 pages |  |
| rs·kj | `tabs:PublicKnowledgePage.state` | tabs | pages/workforce/memory/PublicKnowledgePage.vue, on 3 pages |  |
| rs·kj | `tabs:HealthPage.whose` | tabs | pages/workforce/ops/HealthPage.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `tabs:SchedulesPage.tab` | tabs | pages/workforce/ops/SchedulesPage.vue, on 3 pages |  |
| rs·kj | `tabs:TowerPage.view` | tabs | pages/workforce/ops/TowerPage.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `tabs:EmployeePage.tab` | tabs | pages/workforce/people/EmployeePage.vue, on 3 pages |  |
| rs·kj | `tabs:OrganisationPage.way` | tabs | pages/workforce/people/OrganisationPage.vue, on 3 pages |  |
| rs·kj | `tabs:SkillsPage.filters.stands` | tabs | pages/workforce/skills/SkillsPage.vue, on 3 pages |  |
| rs··j | `tabs:TemplatesPage.which` | tabs | pages/workforce/studio/TemplatesPage.vue, on 3 pages |  |
| rs·kj | `tabs:MeetingsPage.part@MeetingsPage` | tabs | pages/workforce/talk/MeetingsPage.vue, on 3 pages |  |
| rs·kj | `tabs:MeetingsPage.part@MeetingsPage~2` | tabs | pages/workforce/talk/MeetingsPage.vue, on 3 pages |  |
| rs·kj | `tabs:MessagesPage.box` | tabs | pages/workforce/talk/MessagesPage.vue, on 4 pages |  |
| rs·kj | `tabs:WorkPage.shown` | tabs | pages/workforce/work/WorkPage.vue, on 3 pages |  |
| rs··j | `dialog:app.leaving.title` | dialog | components/LeaveSheet.vue, not reached: it is no part of a page |  |
| rs··j | `dialog:reauth.title` | dialog | components/ReauthDialog.vue |  |
| rs··j | `dialog:CenterNavSheet` | dialog | components/center/CenterNavSheet.vue |  |
| rs·kj | `dialog:CenterSwitch` | dialog | components/center/CenterSwitch.vue, on 3 pages |  |
| rs··j | `dialog:strategy.web.view.shownFor` | dialog | components/center/ViewSheet.vue |  |
| ····· | `dialog:Stacks.read@Stacks` | question | components/charts/Stacks.vue, on 7 pages, not reached: its page has more to press than one visit presses |  |
| ····· | `dialog:Stacks.read@Stacks~2` | question | components/charts/Stacks.vue, on 7 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `dialog:nav.map` | dialog | components/frame/PageMap.vue |  |
| rs··j | `dialog:legal.letter.approval.title` | dialog | components/legal/ApprovalDialog.vue, on 47 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `dialog:legal.books.rights.close` | dialog | components/legal/entity/ClosedAccounts.vue, on 2 pages |  |
| rs··j | `dialog:legal.books.rights.open` | question | components/legal/entity/ClosedAccounts.vue, on 2 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `dialog:legal.handOver.title` | dialog | components/legal/work/HandOver.vue, on 19 pages |  |
| rsw·· | `dialog:planning.refuse` | dialog | components/planning/WaitingRequest.vue, on 3 pages |  |
| rs··j | `dialog:DecisionBar.press` | dialog | components/strategy/DecisionBar.vue, on 35 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `dialog:strategy.parts.evidence.openOf@EvidenceDialog` | dialog | components/strategy/EvidenceDialog.vue, on 14 pages |  |
| rs··j | `dialog:strategy.parts.lawLink.noteTitle` | dialog | components/strategy/LawLink.vue, on 4 pages |  |
| rs··j | `dialog:strategy.parts.lawLink.away` | question | components/strategy/LawLink.vue, on 4 pages, not reached: no press led to it |  |
| rs··j | `dialog:strategy.web.saved.title` | dialog | components/strategy/SavedViews.vue |  |
| rs·kj | `dialog:strategy.board.inbox.putOff` | dialog | components/strategy/board/BoardInbox.vue, on 2 pages |  |
| ···k· | `dialog:BoardInbox.putOff` | dialog | components/strategy/board/BoardInbox.vue, on 2 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `dialog:strategy.board.inbox.bring` | dialog | components/strategy/board/BoardInbox.vue, on 2 pages |  |
| ···k· | `dialog:BoardInbox.bring` | dialog | components/strategy/board/BoardInbox.vue, on 2 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `dialog:strategy.board.inbox.acts.*` | question | components/strategy/board/BoardInbox.vue, on 2 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `dialog:BoardInbox.doIt` | question | components/strategy/board/BoardInbox.vue, on 2 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `dialog:strategy.board.calibration.take` | dialog | components/strategy/board/CalibrationRows.vue, on 2 pages, not reached: no press led to it |  |
| rs·kj | `dialog:LessonRows.review` | dialog | components/strategy/board/LessonRows.vue, on 3 pages, not reached: it is called by a name the source does not say |  |
| rs··j | `dialog:strategy.board.report.title` | dialog | components/strategy/board/ResearchReport.vue, on 2 pages |  |
| rs··j | `dialog:strategy.fetch.lists.add` | dialog | components/strategy/fetch/PublicLists.vue, on 2 pages |  |
| rs··j | `dialog:strategy.fetch.lists.removeOne` | dialog | components/strategy/fetch/PublicLists.vue, on 2 pages |  |
| rs··j | `dialog:strategy.fetch.sites.close` | dialog | components/strategy/fetch/ReadSites.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `dialog:strategy.fetch.ways.*.name` | dialog | components/strategy/fetch/WaysToTheWeb.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `dialog:strategy.know.papers.bringTitle` | dialog | components/strategy/know/BroughtPapers.vue, on 3 pages |  |
| rs··j | `dialog:strategy.know.imports.bringTitle` | dialog | components/strategy/know/BroughtTables.vue, on 2 pages |  |
| rs··j | `dialog:strategy.parts.evidence.openOf@ConflictPairs` | dialog | components/strategy/know/ConflictPairs.vue, on 2 pages |  |
| rs··j | `dialog:strategy.know.fact.askTitle` | dialog | components/strategy/know/FactRecord.vue, on 2 pages |  |
| rs··j | `dialog:strategy.know.versions.makeTitle` | dialog | components/strategy/know/ProfileVersions.vue, on 2 pages |  |
| rs··j | `dialog:strategy.markets.entry.giveTitle` | dialog | components/strategy/markets/EntryAsks.vue, on 2 pages, not reached: no press led to it |  |
| rs·kj | `dialog:strategy.office.office.addReport` | dialog | components/strategy/office/MeetingReports.vue, on 2 pages |  |
| rs·kj | `dialog:strategy.office.write.title` | dialog | components/strategy/office/WriteBrief.vue, on 4 pages |  |
| rs·kj | `dialog:strategy.cso.officer.mandate.write` | dialog | components/strategy/officer/OfficerMandate.vue, on 2 pages, not reached: no press led to it |  |
| rsw·j | `dialog:strategy.presence.advice.edit` | dialog | components/strategy/presence/AdviceDraft.vue, on 2 pages |  |
| rsw·j | `dialog:strategy.presence.advice.word` | dialog | components/strategy/presence/AdviceDraft.vue, on 2 pages |  |
| rsw·j | `dialog:strategy.presence.advice.giveTitle` | dialog | components/strategy/presence/AdviceRecord.vue, on 2 pages |  |
| rs··j | `dialog:strategy.presence.channels.bringTitle` | dialog | components/strategy/presence/ChannelStatistics.vue, on 2 pages |  |
| rs··j | `dialog:ResponseChoices.actsOn@ResponseChoices` | dialog | components/strategy/rivals/ResponseChoices.vue, on 2 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `dialog:ResponseChoices.actsOn@ResponseChoices~2` | dialog | components/strategy/rivals/ResponseChoices.vue, on 2 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `dialog:strategy.rivals.item.enterPrice` | dialog | components/strategy/rivals/RivalItem.vue, on 2 pages |  |
| rs··j | `dialog:strategy.rivals.item.match` | dialog | components/strategy/rivals/RivalItem.vue, on 2 pages |  |
| rs··j | `dialog:strategy.rivals.items.add` | dialog | components/strategy/rivals/RivalItems.vue, on 2 pages |  |
| rs··j | `dialog:strategy.rivals.overview.changeKind` | dialog | components/strategy/rivals/RivalOverview.vue, on 2 pages |  |
| rs··j | `dialog:strategy.rivals.overview.changeTerms` | dialog | components/strategy/rivals/RivalOverview.vue, on 2 pages |  |
| rs··j | `dialog:strategy.rivals.read.add` | dialog | components/strategy/rivals/RivalPages.vue, on 2 pages |  |
| rs··j | `dialog:strategy.rivals.seen.add` | dialog | components/strategy/rivals/RivalSightings.vue, on 2 pages |  |
| rs··j | `dialog:strategy.spend.everybody.limits` | dialog | components/strategy/spend/EveryCompany.vue, on 2 pages |  |
| rs··j | `dialog:strategy.spend.still.pauseAll` | dialog | components/strategy/spend/EveryCompany.vue, on 2 pages |  |
| rs··j | `dialog:strategy.spend.everybody.formTitle` | dialog | components/strategy/spend/EveryCompany.vue, on 2 pages |  |
| rs··j | `dialog:EveryCompany` | dialog | components/strategy/spend/EveryCompany.vue, on 2 pages, not reached: it is called by a name the source does not say |  |
| rs··j | `dialog:strategy.spend.advice.acceptTitle` | dialog | components/strategy/spend/ModelAdvice.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `dialog:strategy.spend.budgets.*` | dialog | components/strategy/spend/ResearchBudgets.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `dialog:strategy.spend.budgets.*Title` | dialog | components/strategy/spend/ResearchBudgets.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `dialog:strategy.spend.still.pauseTitle` | dialog | components/strategy/spend/SpendSignal.vue, on 2 pages |  |
| rs··j | `dialog:workforce.shell.saved.title` | dialog | components/workforce/KeptViews.vue |  |
| rs··j | `dialog:workforce.shell.bar.shownFor` | dialog | components/workforce/OfficeSheet.vue |  |
| rs·kj | `dialog:workforce.arrange.hand.giveBackTitle@ModesPart` | question | components/workforce/arrange/ModesPart.vue, on 3 pages |  |
| rs·kj | `dialog:workforce.arrange.publish.title` | dialog | components/workforce/arrange/PublishDialog.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `dialog:workforce.arrange.sets.rename` | question | components/workforce/arrange/RoomSetsPart.vue, on 3 pages |  |
| rs·kj | `dialog:workforce.arrange.sets.removeTitle` | question | components/workforce/arrange/RoomSetsPart.vue, on 3 pages |  |
| rs·kj | `dialog:workforce.arrange.sets.copyTitle` | dialog | components/workforce/arrange/RoomSetsPart.vue, on 3 pages |  |
| rs·kj | `dialog:workforce.arrange.seats.title` | dialog | components/workforce/arrange/SeatsPart.vue, on 3 pages |  |
| rs·kj | `dialog:workforce.arrange.workshop.removeTitle` | question | components/workforce/arrange/Workshop.vue, on 3 pages |  |
| rs·kj | `dialog:workforce.arrange.hand.giveBackTitle@Workshop` | question | components/workforce/arrange/Workshop.vue, on 3 pages |  |
| rs·kj | `dialog:workforce.arrange.workshop.keepTitle` | dialog | components/workforce/arrange/Workshop.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `dialog:workforce.arrange.workshop.dropTitle` | question | components/workforce/arrange/Workshop.vue, on 3 pages |  |
| rs·kj | `dialog:workforce.cost.division.change` | dialog | components/workforce/cost/DivisionPart.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `dialog:workforce.memory.terms.title` | dialog | components/workforce/memory/TermsPart.vue, on 3 pages |  |
| rs·kj | `dialog:workforce.office.legend.title` | dialog | components/workforce/office/StandingLegend.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `dialog:workforce.chief.project.older` | dialog | components/workforce/plan/VersionsPart.vue, on 3 pages |  |
| rs·kj | `dialog:workforce.parts.rest.title.*` | dialog | components/workforce/shared/RestDialog.vue, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `dialog:StopDialog` | dialog | components/workforce/shared/StopDialog.vue, on 4 pages |  |
| rs·kj | `dialog:workforce.quality.way.lookTitle` | question | components/workforce/shared/WorkQuality.vue, on 4 pages |  |
| rs·kj | `dialog:workforce.quality.way.outcomeTitle` | dialog | components/workforce/shared/WorkQuality.vue, on 4 pages |  |
| rs··j | `dialog:workforce.studio.approvers.nameTitle` | dialog | components/workforce/studio/ApproversPart.vue, on 3 pages |  |
| rs··j | `dialog:workforce.studio.approvers.endTitle` | question | components/workforce/studio/ApproversPart.vue, on 3 pages |  |
| rs··j | `dialog:workforce.studio.new.whose` | dialog | components/workforce/studio/BeginWith.vue, on 3 pages |  |
| rs··j | `dialog:workforce.studio.department.title` | dialog | components/workforce/studio/OpenDepartment.vue, on 5 pages |  |
| rs··j | `dialog:workforce.studio.proposals.asideTitle` | dialog | components/workforce/studio/ProposalsPart.vue, on 3 pages |  |
| rs··j | `dialog:workforce.studio.proposals.renewTitle` | question | components/workforce/studio/ProposalsPart.vue, on 3 pages |  |
| rs··j | `dialog:workforce.studio.proposals.backTitle` | question | components/workforce/studio/ProposalsPart.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `dialog:workforce.talk.call.inviteTitle` | dialog | components/workforce/talk/InviteMore.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `dialog:strategy.plans.points.form.openTitle` | dialog | composables/useAnalysisForms.js, on 3 pages |  |
| rs··j | `dialog:strategy.plans.points.form.changeTitle` | dialog | composables/useAnalysisForms.js, on 3 pages |  |
| rs··j | `dialog:strategy.board.form.begin` | dialog | composables/useBoardForms.js, on 5 pages |  |
| rs··j | `dialog:strategy.board.form.change` | dialog | composables/useBoardForms.js, on 5 pages |  |
| rs··j | `dialog:strategy.board.form.wording` | dialog | composables/useBoardForms.js, on 5 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `dialog:strategy.board.form.optionChange` | dialog | composables/useBoardForms.js, on 5 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `dialog:strategy.board.form.money` | dialog | composables/useBoardForms.js, on 5 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `dialog:strategy.board.form.drop` | question | composables/useBoardForms.js, on 5 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `dialog:strategy.board.form.assumptions` | dialog | composables/useBoardForms.js, on 5 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `dialog:strategy.board.form.weights` | dialog | composables/useBoardForms.js, on 5 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `dialog:strategy.board.form.choice` | dialog | composables/useBoardForms.js, on 5 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `dialog:strategy.board.form.task` | dialog | composables/useBoardForms.js, on 5 pages |  |
| rs··j | `dialog:strategy.board.form.outcome@useBoardForms` | dialog | composables/useBoardForms.js, on 5 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `dialog:strategy.board.form.outcome@useBoardForms~2` | question | composables/useBoardForms.js, on 5 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `dialog:strategy.board.form.lesson` | dialog | composables/useBoardForms.js, on 5 pages |  |
| rs·kj | `dialog:strategy.office.acts.followUpTitle` | dialog | composables/useBriefWork.js, on 4 pages |  |
| rs··j | `dialog:strategy.group.form.changeTitle` | dialog | composables/useCapitalForms.js, on 3 pages |  |
| rs··j | `dialog:strategy.chances.form.begin` | dialog | composables/useChanceForms.js, on 4 pages |  |
| rs··j | `dialog:strategy.chances.form.plan` | dialog | composables/useChanceForms.js, on 4 pages |  |
| rs··j | `dialog:strategy.chances.form.sayMoney` | dialog | composables/useChanceForms.js, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `dialog:strategy.chances.form.evidence` | dialog | composables/useChanceForms.js, on 4 pages |  |
| rs··j | `dialog:strategy.chances.form.task` | dialog | composables/useChanceForms.js, on 4 pages |  |
| rs··j | `dialog:strategy.chances.form.join` | dialog | composables/useChanceForms.js, on 4 pages |  |
| rs··j | `dialog:strategy.chances.form.countedNote` | dialog | composables/useChanceForms.js, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `dialog:strategy.chances.form.outcome` | dialog | composables/useChanceForms.js, on 4 pages |  |
| ····· | `dialog:legal.closing.people.takeBack` | dialog | composables/useCompanyGrants.js, on 2 pages |  |
| rs·kj | `dialog:workforce.people.department.addTitle` | dialog | composables/useDepartmentForms.js, on 3 pages |  |
| rs·kj | `dialog:workforce.people.department.changeTitle` | dialog | composables/useDepartmentForms.js, on 3 pages |  |
| rs·kj | `dialog:workforce.people.department.fillTitle` | dialog | composables/useDepartmentForms.js, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `dialog:workforce.people.department.closeTitle` | dialog | composables/useDepartmentForms.js, on 3 pages |  |
| rs·kj | `dialog:workforce.people.department.reopen` | question | composables/useDepartmentForms.js, on 3 pages |  |
| rs··j | `dialog:useExerciseActs.describe` | question | composables/useExerciseActs.js, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `dialog:useExerciseActs.box` | question | composables/useExerciseActs.js, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `dialog:workforce.academy.exercises.act.skillTitle` | dialog | composables/useExerciseActs.js, on 4 pages |  |
| rs··j | `dialog:workforce.academy.exercises.act.changeTitle` | question | composables/useExerciseActs.js, on 4 pages |  |
| rs··j | `dialog:workforce.academy.exercises.act.approveCurriculumTitle` | question | composables/useExerciseActs.js, on 4 pages |  |
| rs··j | `dialog:workforce.academy.exercises.act.endTitle` | dialog | composables/useExerciseActs.js, on 4 pages |  |
| rs··j | `dialog:workforce.academy.exercises.act.curriculumTitle` | dialog | composables/useExerciseActs.js, on 4 pages |  |
| rs·kj | `dialog:workforce.gov.acts.policyTitle` | dialog | composables/useGovernanceActs.js, on 3 pages |  |
| rs·kj | `dialog:workforce.gov.acts.endTitle` | dialog | composables/useGovernanceActs.js, on 3 pages |  |
| rs·kj | `dialog:workforce.gov.acts.grantTitle` | dialog | composables/useGovernanceActs.js, on 3 pages |  |
| rs·kj | `dialog:workforce.gov.acts.withdrawTitle` | question | composables/useGovernanceActs.js, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `dialog:workforce.gov.acts.takeBackTitle` | dialog | composables/useGovernanceActs.js, on 3 pages |  |
| rs··j | `dialog:strategy.group.write.changeTitle` | dialog | composables/useGroupForms.js, on 5 pages |  |
| rs··j | `dialog:strategy.group.write.orderTitle` | dialog | composables/useGroupForms.js, on 5 pages |  |
| rs··j | `dialog:strategy.group.write.tieTitle` | dialog | composables/useGroupForms.js, on 5 pages, not reached: no press led to it |  |
| rs··j | `dialog:strategy.group.write.untieTitle` | dialog | composables/useGroupForms.js, on 5 pages, not reached: no press led to it |  |
| rs··j | `dialog:strategy.guard.ways.chooseTitle` | dialog | composables/useIncidentActs.js, on 2 pages |  |
| rs·kj | `dialog:workforce.memory.act.addTitle` | dialog | composables/useKnowledgeActs.js, on 4 pages |  |
| rs·kj | `dialog:workforce.memory.act.approveTitle` | dialog | composables/useKnowledgeActs.js, on 4 pages |  |
| rs·kj | `dialog:workforce.memory.act.refuseTitle` | dialog | composables/useKnowledgeActs.js, on 4 pages |  |
| rs·kj | `dialog:workforce.memory.act.correctTitle` | dialog | composables/useKnowledgeActs.js, on 4 pages |  |
| rs·kj | `dialog:workforce.memory.act.endTitle` | dialog | composables/useKnowledgeActs.js, on 4 pages |  |
| rs·kj | `dialog:workforce.memory.act.forgetTitle` | dialog | composables/useKnowledgeActs.js, on 4 pages |  |
| rs·kj | `dialog:workforce.memory.act.holdTitle` | dialog | composables/useKnowledgeActs.js, on 4 pages |  |
| rs·kj | `dialog:workforce.memory.act.releaseTitle` | question | composables/useKnowledgeActs.js, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `dialog:workforce.academy.lessons.act.changeTitle` | dialog | composables/useLessonActs.js, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `dialog:workforce.academy.lessons.act.reviewTitle` | dialog | composables/useLessonActs.js, on 4 pages |  |
| rs·kj | `dialog:workforce.academy.lessons.act.proposeTitle` | dialog | composables/useLessonActs.js, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `dialog:workforce.academy.lessons.act.endTitle` | dialog | composables/useLessonActs.js, on 4 pages |  |
| rs·kj | `dialog:workforce.academy.lessons.act.offerTitle` | dialog | composables/useLessonActs.js, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `dialog:strategy.markets.form.nameMarket` | dialog | composables/useMarketForms.js, on 8 pages |  |
| rs··j | `dialog:strategy.markets.form.changeMarket` | dialog | composables/useMarketForms.js, on 8 pages |  |
| rs··j | `dialog:strategy.markets.form.replaceFact` | dialog | composables/useMarketForms.js, on 8 pages |  |
| rs··j | `dialog:strategy.markets.form.tryPrices` | dialog | composables/useMarketForms.js, on 8 pages |  |
| rs··j | `dialog:strategy.markets.form.enterGap` | dialog | composables/useMarketForms.js, on 8 pages |  |
| rs··j | `dialog:strategy.markets.form.namePartner` | dialog | composables/useMarketForms.js, on 8 pages |  |
| rs··j | `dialog:strategy.markets.form.describePartner` | dialog | composables/useMarketForms.js, on 8 pages |  |
| rs··j | `dialog:useMarketForms.answerCheck` | dialog | composables/useMarketForms.js, on 8 pages, not reached: it is called by a name the source does not say |  |
| rs··j | `dialog:strategy.markets.form.reviseEntry` | dialog | composables/useMarketForms.js, on 8 pages |  |
| rs··j | `dialog:strategy.markets.form.tryPlan` | dialog | composables/useMarketForms.js, on 8 pages |  |
| rs·kj | `dialog:useMeetingActs.asks` | question | composables/useMeetingActs.js, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `dialog:workforce.work.acts.redirectTitle` | dialog | composables/useOrderActs.js, on 3 pages |  |
| rs·kj | `dialog:workforce.work.acts.reassignTitle` | dialog | composables/useOrderActs.js, on 3 pages |  |
| rs·kj | `dialog:workforce.work.acts.finishTitle` | dialog | composables/useOrderActs.js, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `dialog:workforce.work.acts.reopenTitle` | dialog | composables/useOrderActs.js, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `dialog:workforce.work.acts.closeTitle` | question | composables/useOrderActs.js, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `dialog:workforce.work.acts.sendBackTitle` | question | composables/useOrderActs.js, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `dialog:workforce.work.acts.needsTitle` | dialog | composables/useOrderActs.js, on 3 pages |  |
| rs·kj | `dialog:workforce.academy.papers.act.replaceTitle` | dialog | composables/usePaperActs.js, on 4 pages |  |
| rs·kj | `dialog:workforce.academy.papers.act.readTitle` | dialog | composables/usePaperActs.js, on 4 pages |  |
| rs·kj | `dialog:workforce.academy.papers.act.approveTitle` | dialog | composables/usePaperActs.js, on 4 pages |  |
| rs·kj | `dialog:workforce.academy.papers.act.endTitle` | dialog | composables/usePaperActs.js, on 4 pages |  |
| rs··j | `dialog:strategy.chances.write.first` | dialog | composables/usePaperForms.js, on 3 pages |  |
| rs·kj | `dialog:workforce.people.people.takeInTitle` | dialog | composables/usePeopleActs.js, on 5 pages |  |
| rs·kj | `dialog:workforce.people.person.change` | dialog | composables/usePeopleActs.js, on 5 pages |  |
| rs·kj | `dialog:workforce.people.person.stand` | dialog | composables/usePeopleActs.js, on 5 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `dialog:workforce.people.person.leaveTitle` | dialog | composables/usePeopleActs.js, on 5 pages |  |
| rs·kj | `dialog:workforce.people.person.handTitle` | dialog | composables/usePeopleActs.js, on 5 pages |  |
| rs·kj | `dialog:workforce.people.person.leftOver` | question | composables/usePeopleActs.js, on 5 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `dialog:strategy.plans.form.dropTitle` | question | composables/usePlanForms.js, on 3 pages |  |
| rs··j | `dialog:strategy.plans.form.beginTitle` | dialog | composables/usePlanForms.js, on 3 pages |  |
| rs··j | `dialog:strategy.plans.form.questionTitle` | dialog | composables/usePlanForms.js, on 3 pages |  |
| rs··j | `dialog:strategy.plans.form.frameTitle` | dialog | composables/usePlanForms.js, on 3 pages |  |
| rs··j | `dialog:strategy.plans.form.themesTitle` | dialog | composables/usePlanForms.js, on 3 pages |  |
| rs··j | `dialog:strategy.plans.form.objectiveChange` | dialog | composables/usePlanForms.js, on 3 pages |  |
| rs··j | `dialog:strategy.plans.form.resultChange` | dialog | composables/usePlanForms.js, on 3 pages |  |
| rs··j | `dialog:strategy.plans.form.workChange` | dialog | composables/usePlanForms.js, on 3 pages |  |
| rs··j | `dialog:strategy.plans.form.projectTitle` | dialog | composables/usePlanForms.js, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `dialog:strategy.plans.form.assumptionChange` | dialog | composables/usePlanForms.js, on 3 pages |  |
| rs··j | `dialog:strategy.plans.form.riskChange` | dialog | composables/usePlanForms.js, on 3 pages |  |
| rs··j | `dialog:strategy.plans.form.stepTitle` | dialog | composables/usePlanForms.js, on 3 pages |  |
| rs··j | `dialog:strategy.plans.form.countTitle` | dialog | composables/usePlanForms.js, on 3 pages |  |
| rs··j | `dialog:strategy.plans.form.taskTitle` | dialog | composables/usePlanForms.js, on 3 pages |  |
| rs··j | `dialog:strategy.plans.form.linkTitle` | dialog | composables/usePlanForms.js, on 3 pages |  |
| rs·kj | `dialog:workforce.chief.acts.acceptTitle` | question | composables/useProjectActs.js, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `dialog:workforce.chief.acts.ask_for_yes` | dialog | composables/useProjectActs.js, on 3 pages |  |
| rs·kj | `dialog:workforce.chief.acts.refuse` | dialog | composables/useProjectActs.js, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `dialog:workforce.chief.acts.change` | dialog | composables/useProjectActs.js, on 3 pages |  |
| rs·kj | `dialog:workforce.chief.acts.without` | dialog | composables/useProjectActs.js, on 3 pages |  |
| rs·kj | `dialog:workforce.chief.acts.decide_yes` | dialog | composables/useProjectActs.js, on 3 pages |  |
| rs·kj | `dialog:workforce.chief.acts.decide_no` | dialog | composables/useProjectActs.js, on 3 pages |  |
| rs·kj | `dialog:workforce.chief.acts.outcome` | dialog | composables/useProjectActs.js, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `dialog:workforce.chief.acts.cancel` | dialog | composables/useProjectActs.js, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `dialog:strategy.know.form.change` | dialog | composables/useRegisterForms.js, on 5 pages |  |
| rs··j | `dialog:strategy.know.form.addBrand` | dialog | composables/useRegisterForms.js, on 5 pages |  |
| rs··j | `dialog:strategy.know.form.addOffer` | dialog | composables/useRegisterForms.js, on 5 pages |  |
| rs··j | `dialog:strategy.know.form.changePrice` | dialog | composables/useRegisterForms.js, on 5 pages |  |
| rs··j | `dialog:strategy.know.form.addAsset` | dialog | composables/useRegisterForms.js, on 5 pages |  |
| rs··j | `dialog:strategy.know.form.giveRole` | dialog | composables/useRegisterForms.js, on 5 pages |  |
| rs··j | `dialog:strategy.know.form.changeRole` | dialog | composables/useRegisterForms.js, on 5 pages |  |
| rs··j | `dialog:strategy.know.form.endRole` | dialog | composables/useRegisterForms.js, on 5 pages |  |
| rs·kj | `dialog:form.addTitle` | dialog | composables/useScheduleActs.js, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `dialog:fits.takeTitle` | dialog | composables/useScheduleActs.js, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `dialog:form.changeTitle` | dialog | composables/useScheduleActs.js, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `dialog:acts.*Title` | dialog | composables/useScheduleActs.js, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `dialog:form.quietTitle` | dialog | composables/useScheduleActs.js, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `dialog:workforce.skills.acts.putOnOne` | dialog | composables/useSkillActs.js, on 4 pages |  |
| rs·kj | `dialog:workforce.skills.acts.turnOffOne` | dialog | composables/useSkillActs.js, on 4 pages |  |
| rs·kj | `dialog:workforce.people.employee.renameTitle` | dialog | composables/useStaffActs.js, on 3 pages |  |
| rs··j | `dialog:useStudioActs.version` | dialog | composables/useStudioActs.js, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `dialog:workforce.studio.acts.discard.title` | question | composables/useStudioActs.js, on 3 pages |  |
| rs··j | `dialog:workforce.studio.acts.next_version.title` | question | composables/useStudioActs.js, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `dialog:workforce.talk.write.title` | dialog | composables/useTalk.js, on 8 pages |  |
| rs·kj | `dialog:workforce.people.act.declineTitle` | dialog | composables/useWorkActs.js, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `dialog:workforce.people.act.askTitle` | dialog | composables/useWorkActs.js, on 3 pages |  |
| rs·kj | `dialog:workforce.people.act.answerTitle` | dialog | composables/useWorkActs.js, on 3 pages |  |
| rs·kj | `dialog:workforce.people.act.attachTitle` | dialog | composables/useWorkActs.js, on 3 pages |  |
| rs·kj | `dialog:workforce.people.act.outsideTitle` | dialog | composables/useWorkActs.js, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `dialog:workforce.people.act.finishTitle` | dialog | composables/useWorkActs.js, on 3 pages |  |
| rs·kj | `dialog:workforce.people.act.closeTitle` | question | composables/useWorkActs.js, on 3 pages |  |
| rs·kj | `dialog:workforce.people.act.reassignTitle` | dialog | composables/useWorkActs.js, on 3 pages |  |
| rs··j | `dialog:strategy.chances.paper.leaveOut` | question | pages/strategy/chances/PaperPage.vue, on 2 pages |  |
| rs··j | `dialog:strategy.fetch.site.change` | dialog | pages/strategy/fetch/SitePage.vue, on 2 pages |  |
| rs··j | `dialog:exclude` | dialog | pages/strategy/fetch/SitePage.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `dialog:strategy.group.portfolio.fileTitle` | dialog | pages/strategy/group/PortfolioPage.vue, on 2 pages |  |
| rs··j | `dialog:strategy.guard.guardian.settings` | dialog | pages/strategy/guard/GuardianPage.vue, on 2 pages |  |
| rs··j | `dialog:strategy.guard.guardian.limits` | dialog | pages/strategy/guard/GuardianPage.vue, on 2 pages |  |
| rs··j | `dialog:strategy.look.exclusions.add` | dialog | pages/strategy/look/ExclusionsPage.vue, on 2 pages |  |
| rs··j | `dialog:strategy.look.find.sameTitle` | dialog | pages/strategy/look/FindPage.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `dialog:strategy.look.find.correctTitle` | dialog | pages/strategy/look/FindPage.vue, on 2 pages |  |
| rs··j | `dialog:strategy.look.item.change` | dialog | pages/strategy/look/WatchedPage.vue, on 2 pages |  |
| rs··j | `dialog:strategy.look.watch.changeList` | dialog | pages/strategy/look/WatchlistPage.vue, on 2 pages |  |
| rs··j | `dialog:strategy.look.watch.add` | dialog | pages/strategy/look/WatchlistPage.vue, on 2 pages |  |
| rs··j | `dialog:strategy.look.watch.newList` | dialog | pages/strategy/look/WatchlistsPage.vue, on 2 pages |  |
| rs··j | `dialog:strategy.markets.expansion.choose` | dialog | pages/strategy/markets/ExpansionPage.vue, on 2 pages |  |
| rs··j | `dialog:strategy.markets.market.setAsideTitle` | dialog | pages/strategy/markets/MarketsPage.vue, on 2 pages |  |
| rs·kj | `dialog:strategy.plans.list.compareTitle` | dialog | pages/strategy/plans/PlansPage.vue, on 2 pages |  |
| rs··j | `dialog:strategy.presence.mentions.addTitle` | dialog | pages/strategy/presence/ReputationPage.vue, on 2 pages |  |
| rs··j | `dialog:strategy.rivals.directory.name` | dialog | pages/strategy/rivals/CompetitorsPage.vue, on 2 pages |  |
| rs·kj | `dialog:workforce.academy.remarks.act.title` | dialog | pages/workforce/academy/FeedbackPage.vue, on 3 pages |  |
| rs·kj | `dialog:workforce.academy.exercises.add` | question | pages/workforce/academy/FeedbackPage.vue, on 3 pages |  |
| rs·kj | `dialog:VersionsPage.backTitle` | dialog | pages/workforce/arrange/VersionsPage.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `dialog:workforce.chief.understood.correct` | dialog | pages/workforce/chief/AskPage.vue, on 3 pages |  |
| rs·kj | `dialog:workforce.cost.budgets.changeThis` | dialog | pages/workforce/cost/BudgetsPage.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `dialog:BudgetsPage.act` | dialog | pages/workforce/cost/BudgetsPage.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `dialog:file.title` | dialog | pages/workforce/cost/CostPage.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `dialog:workforce.cost.lines.billTitle` | dialog | pages/workforce/cost/LinesPage.vue, on 3 pages |  |
| rs·kj | `dialog:ApprovalPage.act` | dialog | pages/workforce/gov/ApprovalPage.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `dialog:workforce.gov.emergency.liftTitle` | dialog | pages/workforce/gov/EmergencyPage.vue, on 3 pages |  |
| rs·kj | `dialog:workforce.gov.emergency.turnOnTitle` | dialog | pages/workforce/gov/EmergencyPage.vue, on 3 pages |  |
| rs·kj | `dialog:workforce.memory.preferences.changeTitle` | dialog | pages/workforce/memory/PreferencesPage.vue, on 3 pages |  |
| rs·kj | `dialog:workforce.memory.preferences.removeTitle` | question | pages/workforce/memory/PreferencesPage.vue, on 3 pages |  |
| rs·kj | `dialog:workforce.memory.common.formTitle` | dialog | pages/workforce/memory/PublicKnowledgePage.vue, on 3 pages |  |
| rs·kj | `dialog:PublicKnowledgePage.act` | question | pages/workforce/memory/PublicKnowledgePage.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `dialog:workforce.quality.review.asideTitle` | dialog | pages/workforce/quality/ReviewPage.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `dialog:workforce.quality.rules.changeTitle` | dialog | pages/workforce/quality/RulesPage.vue, on 3 pages |  |
| rs·kj | `dialog:SettingsPage.turnCenter` | dialog | pages/workforce/shell/SettingsPage.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `dialog:SettingsPage.turn` | dialog | pages/workforce/shell/SettingsPage.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `dialog:workforce.shell.settings.openFor` | question | pages/workforce/shell/SettingsPage.vue, on 3 pages |  |
| rs·kj | `dialog:workforce.shell.settings.openGroup` | dialog | pages/workforce/shell/SettingsPage.vue, on 3 pages |  |
| rs··j | `dialog:workforce.studio.change.title@StudioPage` | dialog | pages/workforce/studio/StudioPage.vue, on 3 pages |  |
| rs··j | `dialog:workforce.studio.change.title@StudioPage~2` | question | pages/workforce/studio/StudioPage.vue, on 3 pages |  |
| rs··j | `dialog:workforce.studio.templates.rename` | dialog | pages/workforce/studio/TemplatePage.vue, on 3 pages |  |
| rs··j | `dialog:workforce.studio.templates.title` | question | pages/workforce/studio/TemplatePage.vue, on 3 pages |  |
| rs··j | `dialog:workforce.studio.templates.make` | dialog | pages/workforce/studio/TemplatesPage.vue, on 3 pages |  |
| rs·kj | `dialog:workforce.work.result.file.title` | dialog | pages/workforce/work/ResultPage.vue, on 3 pages |  |
| rs·kj | `panel:AnswerTurn` | panel | components/AnswerTurn.vue, on 8 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `form:AskPanel` | form | components/AskPanel.vue |  |
| rs··j | `panel:AskPanel` | panel | components/AskPanel.vue |  |
| rs·kj | `form:AskingTalk` | form | components/AskingTalk.vue, on 7 pages |  |
| rs··j | `form:ReauthDialog` | form | components/ReauthDialog.vue |  |
| rs··j | `filter:ScheduleFields` | filter | components/ScheduleFields.vue, on 10 pages |  |
| rs··j | `filter:SearchBox` | filter | components/SearchBox.vue |  |
| rs··j | `filter:SortField` | filter | components/SortField.vue, on 8 pages |  |
| rs··j | `filter:TablePager` | filter | components/TablePager.vue, on 145 pages |  |
| rs··j | `filter:ViewBar` | filter | components/center/ViewBar.vue |  |
| rs··j | `form:ViewSheet` | form | components/center/ViewSheet.vue |  |
| rs··j | `steps:Waterfall` | steps | components/charts/Waterfall.vue, on 20 pages |  |
| rs··j | `filter:RowsAndReading` | filter | components/enterprise/blocks/RowsAndReading.vue, on 12 pages |  |
| rs··j | `filter:TableBlock` | filter | components/enterprise/blocks/TableBlock.vue, on 12 pages |  |
| rs··j | `panel:Sheet` | panel | components/layout/Sheet.vue, on 231 pages |  |
| rs··j | `form:ActDialog` | form | components/legal/ActDialog.vue, on 287 pages |  |
| rs··j | `panel:ActForm` | panel | components/legal/ActForm.vue, on 253 pages |  |
| rs··j | `filter:EntityPicker` | filter | components/legal/EntityPicker.vue, on 137 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `filter:PeriodPicker` | filter | components/legal/PeriodPicker.vue, on 137 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `filter:PickField` | filter | components/legal/PickField.vue, on 266 pages |  |
| rs··j | `filter:PickSeveral` | filter | components/legal/PickSeveral.vue, on 272 pages |  |
| rs··j | `form:PlainForm` | form | components/legal/PlainForm.vue, on 18 pages |  |
| rs··j | `filter:SearchField` | filter | components/legal/SearchField.vue, on 62 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `filter:ViewChoices` | filter | components/legal/ViewChoices.vue, on 423 pages |  |
| rs··j | `filter:ViewPicker` | filter | components/legal/ViewPicker.vue, on 137 pages |  |
| rs·kj | `filter:FilePicker` | filter | components/legal/documents/FilePicker.vue, on 7 pages |  |
| rs··j | `steps:Stations` | steps | components/marks/Stations.vue, on 22 pages |  |
| rs··j | `form:SavedViews` | form | components/strategy/SavedViews.vue |  |
| rs··j | `steps:StageBar` | steps | components/strategy/StageBar.vue, on 5 pages |  |
| rs·kj | `filter:DecisionList` | filter | components/strategy/board/DecisionList.vue, on 2 pages |  |
| rs·kj | `filter:DecisionVersions` | filter | components/strategy/board/DecisionVersions.vue, on 2 pages |  |
| rs·kj | `filter:RequestList` | filter | components/strategy/board/RequestList.vue, on 2 pages |  |
| rs··j | `filter:ChanceFilters` | filter | components/strategy/chances/ChanceFilters.vue, on 2 pages |  |
| rs··j | `steps:ChanceHistory` | steps | components/strategy/chances/ChanceHistory.vue, on 2 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `steps:PaperWork` | steps | components/strategy/chances/PaperWork.vue, on 2 pages |  |
| rs··j | `filter:AheadFilters` | filter | components/strategy/group/AheadFilters.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `steps:IncidentNext` | steps | components/strategy/guard/IncidentNext.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `filter:AssetList` | filter | components/strategy/know/AssetList.vue, on 2 pages |  |
| rs··j | `filter:BrandList` | filter | components/strategy/know/BrandList.vue, on 2 pages |  |
| rs··j | `filter:FactTable` | filter | components/strategy/know/FactTable.vue, on 2 pages |  |
| rs··j | `form:ImportRecord` | form | components/strategy/know/ImportRecord.vue, on 2 pages |  |
| rs··j | `filter:OfferList` | filter | components/strategy/know/OfferList.vue, on 2 pages |  |
| rs·kj | `steps:QuestionList` | steps | components/strategy/know/QuestionList.vue, on 2 pages |  |
| rs·kj | `panel:QuestionPanel` | panel | components/strategy/know/QuestionPanel.vue, on 2 pages |  |
| rs··j | `filter:VersionRecord` | filter | components/strategy/know/VersionRecord.vue, on 2 pages |  |
| rs··j | `filter:MarketWords` | filter | components/strategy/markets/MarketWords.vue, on 2 pages |  |
| rs·kj | `filter:BriefRhythms` | filter | components/strategy/office/BriefRhythms.vue, on 2 pages |  |
| rsw·j | `steps:AdviceRecord` | steps | components/strategy/presence/AdviceRecord.vue, on 2 pages |  |
| rs··j | `filter:PresenceList` | filter | components/strategy/presence/PresenceList.vue, on 6 pages |  |
| rs··j | `filter:SitePages` | filter | components/strategy/presence/SitePages.vue, on 2 pages |  |
| rs··j | `filter:ChangeList` | filter | components/strategy/rivals/ChangeList.vue, on 3 pages |  |
| rs··j | `filter:MatchList` | filter | components/strategy/rivals/MatchList.vue, on 2 pages |  |
| rs··j | `filter:OutlookList` | filter | components/strategy/rivals/OutlookList.vue, on 3 pages |  |
| rs··j | `filter:ResponseList` | filter | components/strategy/rivals/ResponseList.vue, on 2 pages |  |
| rs··j | `steps:FormSteps` | steps | components/ui/FormSteps.vue, not reached: it is no part of a page |  |
| rs··j | `filter:MoneyInput` | filter | components/ui/MoneyInput.vue, on 266 pages |  |
| rs··j | `form:KeptViews` | form | components/workforce/KeptViews.vue |  |
| rs··j | `filter:OfficeBar` | filter | components/workforce/OfficeBar.vue |  |
| rs··j | `form:OfficeSheet` | form | components/workforce/OfficeSheet.vue |  |
| rs·kj | `filter:NarrowBy` | filter | components/workforce/academy/NarrowBy.vue, on 5 pages |  |
| rs·kj | `filter:BuildingPart` | filter | components/workforce/arrange/BuildingPart.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `filter:ChosenPanel` | filter | components/workforce/arrange/ChosenPanel.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `panel:ChosenPanel` | panel | components/workforce/arrange/ChosenPanel.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `form:LookForm` | form | components/workforce/arrange/LookForm.vue, on 4 pages |  |
| rs·kj | `filter:PieceFields` | filter | components/workforce/arrange/PieceFields.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `filter:RoomFields` | filter | components/workforce/arrange/RoomFields.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `panel:Workshop` | panel | components/workforce/arrange/Workshop.vue, on 3 pages |  |
| rs·kj | `filter:MonthPicker` | filter | components/workforce/cost/MonthPicker.vue, on 4 pages |  |
| rs·kj | `filter:WhereItWent` | filter | components/workforce/cost/WhereItWent.vue, on 3 pages |  |
| rs·kj | `steps:StepsTaken` | steps | components/workforce/gov/StepsTaken.vue, on 3 pages |  |
| rs·kj | `filter:KeptPart` | filter | components/workforce/memory/KeptPart.vue, on 3 pages |  |
| rs·kj | `filter:KnownPart` | filter | components/workforce/memory/KnownPart.vue, on 3 pages |  |
| rs·kj | `filter:PreviewPart` | filter | components/workforce/memory/PreviewPart.vue, on 3 pages |  |
| rs·kj | `form:QuestionForm` | form | components/workforce/memory/QuestionForm.vue, on 3 pages |  |
| rs·kj | `filter:QuestionForm` | filter | components/workforce/memory/QuestionForm.vue, on 3 pages |  |
| rs·kj | `filter:ReadsPart` | filter | components/workforce/memory/ReadsPart.vue, on 3 pages |  |
| rs·kj | `panel:FigurePanel` | panel | components/workforce/office/FigurePanel.vue, on 3 pages |  |
| rs·kj | `panel:RoomPanel` | panel | components/workforce/office/RoomPanel.vue, on 3 pages |  |
| rs·kj | `steps:StepsOf` | steps | components/workforce/office/StepsOf.vue, on 3 pages |  |
| rs·kj | `filter:HeardPart` | filter | components/workforce/ops/HeardPart.vue, on 3 pages |  |
| rs·kj | `form:KeepPart` | form | components/workforce/plan/KeepPart.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `steps:PlanSteps` | steps | components/workforce/plan/PlanSteps.vue, on 4 pages |  |
| rs··j | `panel:AdviceReasons` | panel | components/workforce/quality/AdviceReasons.vue, on 7 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `filter:MonthsPart` | filter | components/workforce/quality/MonthsPart.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `form:GiveFeedback` | form | components/workforce/shared/GiveFeedback.vue, on 3 pages |  |
| rs·kj | `panel:TalkWith` | panel | components/workforce/shared/TalkWith.vue, on 4 pages |  |
| rs··j | `filter:LinesEditor` | filter | components/workforce/studio/LinesEditor.vue, on 5 pages |  |
| rs··j | `filter:RoleChoice` | filter | components/workforce/studio/RoleChoice.vue, on 3 pages |  |
| rs··j | `filter:SkillsEditor` | filter | components/workforce/studio/SkillsEditor.vue, on 5 pages |  |
| rs··j | `form:StepForm@StepForm~2` | form | components/workforce/studio/StepForm.vue, on 5 pages |  |
| ···k· | `filter:MessagesNarrow` | filter | components/workforce/talk/MessagesNarrow.vue, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `form:WhatItMaySee` | form | components/workforce/talk/WhatItMaySee.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `form:WritePoint` | form | components/workforce/talk/WritePoint.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `form:AnswerForm` | form | components/workforce/work/AnswerForm.vue, on 3 pages |  |
| rs·kj | `steps:RunSteps` | steps | components/workforce/work/RunSteps.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `filter:WorkList` | filter | components/workforce/work/WorkList.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `filter:PapersPage` | filter | pages/strategy/chances/PapersPage.vue, on 2 pages |  |
| rs··j | `filter:ComparePage@ComparePage` | filter | pages/strategy/group/ComparePage.vue, on 2 pages |  |
| rs··j | `filter:IncidentsPage` | filter | pages/strategy/guard/IncidentsPage.vue, on 2 pages |  |
| rs··j | `filter:RemediesPage` | filter | pages/strategy/guard/RemediesPage.vue, on 2 pages |  |
| rs·kj | `filter:OnboardingPage` | filter | pages/strategy/know/OnboardingPage.vue, on 2 pages |  |
| rs··j | `filter:FindsPage` | filter | pages/strategy/look/FindsPage.vue, on 2 pages |  |
| rs··j | `filter:ResearchPage` | filter | pages/strategy/look/ResearchPage.vue, on 2 pages |  |
| rs·kj | `filter:BriefingsPage` | filter | pages/strategy/office/BriefingsPage.vue, on 2 pages |  |
| rs·kj | `form:OfficePage` | form | pages/strategy/office/OfficePage.vue, on 2 pages |  |
| rs··j | `filter:InitiativesPage` | filter | pages/strategy/plans/InitiativesPage.vue, on 2 pages |  |
| rs··j | `filter:ComparisonsPage` | filter | pages/strategy/rivals/ComparisonsPage.vue, on 2 pages |  |
| rs·kj | `form:AskPage` | form | pages/workforce/chief/AskPage.vue, on 3 pages |  |
| rs·kj | `filter:ProjectsPage` | filter | pages/workforce/chief/ProjectsPage.vue, on 3 pages |  |
| rs·kj | `filter:ApprovalsPage` | filter | pages/workforce/gov/ApprovalsPage.vue, on 3 pages |  |
| rs·kj | `filter:TrailPage` | filter | pages/workforce/gov/TrailPage.vue, on 3 pages |  |
| rs·kj | `panel:OfficePage` | panel | pages/workforce/office/OfficePage.vue, on 3 pages |  |
| rs·kj | `filter:SchedulesPage` | filter | pages/workforce/ops/SchedulesPage.vue, on 3 pages |  |
| rs·kj | `filter:EmployeesPage` | filter | pages/workforce/people/EmployeesPage.vue, on 3 pages |  |
| rs·kj | `filter:EmployeePage` | filter | pages/workforce/quality/EmployeePage.vue, on 3 pages |  |
| rs·kj | `filter:PerformancePage` | filter | pages/workforce/quality/PerformancePage.vue, on 3 pages |  |
| rs·kj | `filter:ReviewsPage` | filter | pages/workforce/quality/ReviewsPage.vue, on 3 pages |  |
| rs·kj | `filter:SkillsPage` | filter | pages/workforce/skills/SkillsPage.vue, on 3 pages |  |
| rs··j | `filter:ComparePage@ComparePage~2` | filter | pages/workforce/studio/ComparePage.vue, on 3 pages |  |
| rs··j | `panel:NewEmployeePage` | panel | pages/workforce/studio/NewEmployeePage.vue, on 3 pages |  |
| rs··j | `panel:PreviewPage` | panel | pages/workforce/studio/PreviewPage.vue, on 3 pages |  |
| rs··j | `panel:TemplatePage` | panel | pages/workforce/studio/TemplatePage.vue, on 3 pages |  |
| rs··j | `panel:VersionPage` | panel | pages/workforce/studio/VersionPage.vue, on 3 pages |  |
| rs·kj | `filter:ResultsPage` | filter | pages/workforce/work/ResultsPage.vue, on 3 pages |  |
| rs··j | `paper:csv` | paper | backend/app/Domain/Reporting/ReportWriter.php | Arabic, English, many rows, nothing in it |
| rs··j | `paper:xlsx` | paper | backend/app/Domain/Reporting/ReportWriter.php | Arabic, English, many rows, nothing in it |
| rs··j | `paper:pdf` | paper | backend/app/Domain/Reporting/ReportWriter.php | Arabic, English, many rows, nothing in it |
| rs··j | `paper:xml` | paper | backend/app/Domain/Reporting/ReportWriter.php | Arabic, English, many rows, nothing in it |
| rs··j | `paper:json` | paper | backend/app/Domain/Reporting/ReportWriter.php | Arabic, English, many rows, nothing in it |
| rs··j | `paper:zip` | paper | backend/app/Domain/Reporting/ReportWriter.php | Arabic, English, many rows, nothing in it |
| rs··j | `paper:xbrl` | paper | backend/app/Domain/Reporting/ReportWriter.php | Arabic, English, many rows, nothing in it |
| rs··j | `paper:ixbrl` | paper | backend/app/Domain/Reporting/ReportWriter.php | Arabic, English, many rows, nothing in it |
| rs··j | `paper:about` | paper | backend/app/Domain/Reporting/ReportWriter.php | Arabic, English, many rows, nothing in it |
