# Every surface of the web

Written by `node docs/design/coverage.mjs`; nothing here is typed by hand. The marks of a line: r rethought, s seen, w whole, k works, j judged by another; a dot is open. What stands under a line is seen only there and is spoken of in it.

| Kind | Web | Phone | A line of its own | Done |
|---|--:|--:|--:|--:|
| Pages | 428 | 0 | 428 | 0 |
| Rows of tabs | 88 | 36 | 47 | 0 |
| Dialogs and forms over a page | 702 | 0 | 285 | 0 |
| Questions before an act | 170 | 10 | 77 | 0 |
| Forms in a page | 53 | 32 | 41 | 0 |
| Filters and searches | 138 | 53 | 81 | 0 |
| Side panels | 41 | 0 | 34 | 0 |
| Steps and wizards | 26 | 0 | 12 | 0 |
| Outside pages | 7 | 0 | 7 | 0 |
| Pages of an error | 1 | 0 | 1 | 0 |
| Files made by an act | 37 | 0 | 37 | 0 |
| Kinds of file | 9 | 0 | 9 | 0 |
| Letters and notices | 4 | 0 | 4 | 0 |
| Phone screens | 0 | 454 | 454 | 0 |
| Phone sheets | 0 | 220 | 116 | 0 |
| Phone pickers | 0 | 5 | 3 | 0 |
| Parts | 1062 | 733 | 1087 | 0 |
| Tables | 33 | 0 | 19 | 0 |
| Drawings | 16 | 9 | 23 | 0 |
| All | 2815 | 1552 | 2765 | 0 |

| Center | Web | Phone | Parts | Open lines |
|---|--:|--:|--:|--:|
| Entrance (`entrance`) | 22 | 17 | 5 | 36 |
| Dashboard and analysis (`dashboard`) | 34 | 49 | 32 | 62 |
| Forecasts and planning (`forecasts`) | 15 | 4 | 8 | 11 |
| Finance (`finance`) | 54 | 26 | 37 | 73 |
| Treasury (`treasury`) | 9 | 2 | 10 | 5 |
| Sales (`sales`) | 7 | 2 | 4 | 5 |
| Customers (`customers`) | 7 | 3 | 2 | 5 |
| Stock and products (`stock`) | 7 | 3 | 3 | 7 |
| Supply (`supply`) | 10 | 8 | 0 | 14 |
| AI assistant and notices (`assistant`) | 13 | 11 | 12 | 24 |
| Legal: audit and closing (`closing`) | 43 | 32 | 71 | 79 |
| Legal and compliance (`legal`) | 581 | 300 | 605 | 767 |
| Strategy (`strategy`) | 258 | 124 | 342 | 414 |
| AI workforce and virtual office (`workforce`) | 289 | 108 | 340 | 660 |
| Enterprise center (V7) (`enterprise`) | 207 | 72 | 84 | 212 |
| Settings and administration (`settings`) | 84 | 44 | 24 | 48 |
| Between the centers (`shared`) | 64 | 5 | 274 | 343 |

## Entrance (18 lines, 4 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| ····· | `web:login` | T15 Gate | `/login`, not reached: no address is known that leads to it | sending, refused, waiting |
| | `form:LoginPage`*, `form:LoginPage~2`* | form | in it | |
| | `panel:LoginPage`* | panel | in it | |
| ····· | `web:password` | T15 Gate | `/password`, not reached: no address is known that leads to it | sending, done, refused, waiting |
| | `form:ForcePasswordPage`* | form | in it | |
| ····· | `web:unreached` | T15 Gate | `/unreached`, not reached: no address is known that leads to it | sending, done, waiting |
| ····· | `web:forbidden` | T15 Gate | `/forbidden`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| ····· | `web:not-found` | T15 Gate | `/:pathMatch(.*)*`, not reached: no address is known that leads to it | empty, sending, done, waiting |
| ····· | `form:InvitationPage` | form | outside/InvitationPage.vue, not reached: it is no part of a page |  |
| ····· | `form:RecoverPage` | form | outside/RecoverPage.vue, not reached: it is no part of a page |  |
| ····· | `form:RecoverPage~2` | form | outside/RecoverPage.vue, not reached: it is no part of a page |  |
| ····· | `form:StopRecoveryPage` | form | outside/StopRecoveryPage.vue, not reached: it is no part of a page |  |
| ····· | `outside:InvitationPage` | outside | outside/InvitationPage.vue | loading, error, ended, done |
| ····· | `outside:RecoverPage` | outside | outside/RecoverPage.vue | loading, error, ended, done |
| ····· | `outside:RoomPage` | outside | outside/RoomPage.vue | loading, error, ended, done |
| ····· | `outside:StopRecoveryPage` | outside | outside/StopRecoveryPage.vue | loading, error, ended, done |
| ····· | `view:app` | outside | backend/resources/views/app.blade.php |  |
| ····· | `view:legal` | outside | backend/resources/views/legal.blade.php |  |
| ····· | `view:outside` | outside | backend/resources/views/outside.blade.php |  |
| ····· | `error:server` | error | backend/bootstrap/app.php | 404, 403, 419, 429, 500, 503 |
| ····· | `file:GuestRoom.take` | file | `/api/v1/outside/room/documents/{document}/copy` |  |

## Dashboard and analysis (16 lines, 25 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| ····· | `web:decisions` | T4 Work queue | `/insights/decisions` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:dashboard` | T1 Command view | `/`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `part:layout/TileGrid`* | table | in it | |
| ····· | `web:statistics` | T2 Analysis | `/statistics`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:StatisticsPage.section`* | tabs | in it | |
| | `filter:StatisticsPage`* | filter | in it | |
| | `part:StatisticsPanelCard`* | part | in it | |
| ····· | `web:explorer` | T8 Workbench | `/explorer`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:explorer.saveTitle`* | dialog | in it | |
| ····· | `web:insights` | T4 Work queue | `/insights`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:abc` | T2 Analysis | `/abc`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `filter:AbcPage`* | filter | in it | |
| ····· | `web:subscriptions` | T2 Analysis | `/subscriptions`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:SubscriptionsPage.view`* | tabs | in it | |
| | `filter:SubscriptionsPage`* | filter | in it | |
| ····· | `web:reports` | T6 Paper | `/reports`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:reports.saveTitle`*, `dialog:reports.scheduleTitle@ReportsPage`* | dialog | in it | |
| | `part:LedgerTable`* | table | in it | |
| ····· | `web:targets` | T3 Register | `/targets`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:targets.editTarget`* | dialog | in it | |
| | `question:app.delete@TargetsPage`* | question | in it | |
| ····· | `web:exports` | T3 Register | `/exports`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `filter:ExportsPage`* | filter | in it | |
| ····· | `web:definitions` | T3 Register | `/definitions`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:dashboards` | T8 Workbench | `/dashboards`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:builder.addTitle`*, `dialog:DashboardBuilderPage`*, `dialog:builder.settings`*, `dialog:builder.create`* | dialog | in it | |
| | `question:builder.resetConfirm`*, `question:builder.deleteConfirm`* | question | in it | |
| | `filter:WhichPart`* | filter | in it | |
| | `part:DashboardWidget`*, `part:enterprise/dashboard/PartOfAView`*, `part:legal/LegalBrief`*, `part:strategy/office/TowerInShort`* | part | in it | |
| ····· | `file:Analytics.export` | file | `/api/v1/analytics/query/export` |  |
| ····· | `file:Export.index` | file | `/api/v1/exports` |  |
| ····· | `file:Export.store` | file | `/api/v1/exports` |  |
| ····· | `file:Export.download` | file | `/api/v1/exports/download/{token}` |  |

## Forecasts and planning (7 lines, 14 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| ····· | `web:outlook` | T2 Analysis | `/outlook`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `filter:OutlookPage`* | filter | in it | |
| ····· | `web:budgets` | T2 Analysis | `/budgets`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `part:VarianceText`* | part | in it | |
| ····· | `web:what-if` | T8 Workbench | `/what-if`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:AskTheBusiness.choice.value`* | tabs | in it | |
| | `dialog:enterprise.whatif.keepTitle`*, `dialog:enterprise.whatif.board`* | dialog | in it | |
| | `dialog:enterprise.whatif.forget`* | question | in it | |
| | `filter:BusinessQuestions`* | filter | in it | |
| | `part:enterprise/whatif/AskTheBusiness`*, `part:enterprise/whatif/KeptScenario`*, `part:enterprise/whatif/KeptScenarios`*, `part:enterprise/whatif/LeverRows`* | part | in it | |
| ····· | `web:reorder` | T2 Analysis | `/reorder`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:ReorderPage.risk`* | tabs | in it | |
| | `dialog:reorder.record.*`* | dialog | in it | |
| | `part:planning/BuyingDecision`* | part | in it | |
| ····· | `file:Reorder.export` | file | `/api/v1/analytics/reorder/export` |  |
| ····· | `file:WhatIf.export` | file | `/api/v1/analytics/what-if/scenarios/export` |  |
| ····· | `file:Budget.export` | file | `/api/v1/budgets/export` |  |

## Finance (38 lines, 25 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| ····· | `web:consolidation.line` | T5 Record | `/finance/consolidation/:group/reports/:report/lines/:line`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `filter:GroupLinePage`* | filter | in it | |
| ····· | `web:consolidation.part` | T5 Record | `/finance/consolidation/:group/reports/:report/parts/:part`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:consolidation.report` | T6 Paper | `/finance/consolidation/:group/reports/:report`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:GroupReportPage.view`* | tabs | in it | |
| | `dialog:consolidation.report.save`* | dialog | in it | |
| | `part:consolidation/ReportAgreement`*, `part:consolidation/ReportBasis`*, `part:consolidation/ReportCompanies`*, `part:consolidation/ReportStatement`* | part | in it | |
| ····· | `web:consolidation.entry` | T5 Record | `/finance/consolidation/:group/entries/:paper`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:consolidation.structure` | T13 Structure | `/finance/consolidation/:group/structures/:paper`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:consolidation.policy` | T9 Settings | `/finance/consolidation/:group/policies/:paper`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:consolidation.chart` | T13 Structure | `/finance/consolidation/:group/charts/:paper`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:consolidation.reports` | T6 Paper | `/finance/consolidation/:group/reports`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:GroupReportsPage.filters.kind`* | tabs | in it | |
| ····· | `web:consolidation.matches` | T3 Register | `/finance/consolidation/:group/matches`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:GroupMatchesPage.state`* | tabs | in it | |
| | `dialog:consolidation.contacts.settleTitle`*, `dialog:consolidation.matches.verifyTitle`*, `dialog:consolidation.matches.refuseTitle`*, `dialog:consolidation.matches.findTitle`* | dialog | in it | |
| | `part:consolidation/DocumentCell`*, `part:consolidation/GroupContacts`*, `part:consolidation/LoneDocuments`* | part | in it | |
| ····· | `web:consolidation.entries` | T3 Register | `/finance/consolidation/:group/entries`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:consolidation.structures` | T13 Structure | `/finance/consolidation/:group/structures`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:consolidation.policies` | T9 Settings | `/finance/consolidation/:group/policies`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:consolidation.charts` | T13 Structure | `/finance/consolidation/:group/charts`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:consolidation.group` | T1 Command view | `/finance/consolidation/:group`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:consolidation.overview.add`, `dialog:consolidation.overview.rename`* | dialog | in it | |
| | `dialog:consolidation.overview.removeTitle`*, `dialog:consolidation.overview.putAwayTitle`* | question | in it | |
| ····· | `web:account-kinds` | T9 Settings | `/finance/account-kinds` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:accountKinds.propose` | dialog | in it | |
| ····· | `web:consolidation` | T3 Register | `/finance/consolidation` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:consolidation.groups.new` | dialog | in it | |
| ····· | `web:invoice` | T5 Record | `/invoices/:id`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `part:legal/crossBorder/CrossingLink`* | part | in it | |
| ····· | `web:finance` | T2 Analysis | `/finance`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `part:charts/Statement`* | part | in it | |
| ····· | `web:invoices` | T3 Register | `/invoices`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `filter:InvoicesPage`* | filter | in it | |
| ····· | `dialog:consolidation.chart.changeTitle` | dialog | components/consolidation/ChartPaper.vue, on 7 pages |  |
| ····· | `dialog:consolidation.chart.removeTitle` | question | components/consolidation/ChartPaper.vue, on 7 pages |  |
| ····· | `dialog:consolidation.structure.stateTitle` | dialog | components/consolidation/StructurePaper.vue, on 7 pages, not reached: its page was not opened |  |
| ····· | `dialog:consolidation.structure.newPair` | dialog | components/consolidation/StructurePaper.vue, on 7 pages, not reached: its page was not opened |  |
| ····· | `dialog:consolidation.structure.forgetTitle` | question | components/consolidation/StructurePaper.vue, on 7 pages, not reached: its page was not opened |  |
| ····· | `dialog:consolidation.drafting.changePolicy` | dialog | composables/usePaperDrafting.js, on 8 pages, not reached: its page was not opened |  |
| ····· | `dialog:consolidation.drafting.changeDay` | dialog | composables/usePaperDrafting.js, on 8 pages, not reached: its page was not opened |  |
| ····· | `dialog:consolidation.drafting.new.entries` | question | composables/usePaperDrafting.js, on 8 pages, not reached: its page was not opened |  |
| ····· | `dialog:consolidation.drafting.changeEntry@usePaperDrafting` | dialog | composables/usePaperDrafting.js, on 8 pages, not reached: its page was not opened |  |
| ····· | `dialog:consolidation.drafting.changeEntry@usePaperDrafting~2` | question | composables/usePaperDrafting.js, on 8 pages, not reached: its page was not opened |  |
| ····· | `dialog:consolidation.drafting.reverse` | dialog | composables/usePaperDrafting.js, on 8 pages, not reached: its page was not opened |  |
| ····· | `dialog:consolidation.ask.title` | dialog | composables/useReportAsking.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:consolidation.paper.putUpTitle` | dialog | pages/consolidation/PaperPage.vue, on 4 pages, not reached: its page was not opened |  |
| ····· | `dialog:consolidation.paper.takeBackTitle` | dialog | pages/consolidation/PaperPage.vue, on 4 pages |  |
| ····· | `dialog:consolidation.paper.approveTitle` | dialog | pages/consolidation/PaperPage.vue, on 4 pages |  |
| ····· | `dialog:consolidation.paper.refuseTitle` | dialog | pages/consolidation/PaperPage.vue, on 4 pages |  |
| ····· | `dialog:consolidation.paper.dropTitle` | question | pages/consolidation/PaperPage.vue, on 4 pages, not reached: its page was not opened |  |
| ····· | `filter:ChartPlacings` | filter | components/consolidation/ChartPlacings.vue, on 7 pages, not reached: its page was not opened |  |
| ····· | `file:Report.export` | file | `/api/v1/finance/consolidation/groups/{group}/reports/{run}/export` |  |

## Treasury (3 lines, 11 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| ··wk· | `web:payment` | T5 Record | `/payments/:id` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:cash-flow` | T2 Analysis | `/cash-flow` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:CashFlowPage.horizon`, `tabs:CashFlowPage.basis`, `tabs:CashFlowPage.scenario` | tabs | in it | |
| | `dialog:cashFlow.planned.takeOut`* | question | in it | |
| | `dialog:cashFlow.planned.add` | dialog | in it | |
| | `part:charts/CashRiver`*, `part:legal/LegalPayments`, `part:legal/scenario/ScenarioPayments`*, `part:legal/tax/TaxPayments`, `part:planning/PlannedCash` | part | in it | |
| ····· | `web:payments` | T3 Register | `/payments` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `filter:PaymentsPage` | filter | in it | |

## Sales (3 lines, 8 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| ····· | `web:order` | T5 Record | `/orders/:id` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:sales` | T2 Analysis | `/sales` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:HeatCalendar.told`* | question | in it | |
| | `filter:RankingPanel` | filter | in it | |
| | `panel:RankingPanel` | panel | in it | |
| | `part:CalendarHeatmap`, `part:RankingPanel` | drawing | in it | |
| | `part:charts/HeatCalendar`*, `part:charts/HeatScale`* | part | in it | |
| ····· | `web:orders` | T3 Register | `/orders` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `filter:OrdersPage` | filter | in it | |

## Customers (2 lines, 7 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| ····· | `web:customer` | T5 Record | `/customers/:id`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:CustomerDetailPage.tab`* | tabs | in it | |
| | `filter:CustomerProductsPanel`* | filter | in it | |
| | `panel:CustomerProductsPanel`* | panel | in it | |
| | `part:CustomerStanding`* | part | in it | |
| ····· | `web:customers` | T3 Register | `/customers`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:CustomersPage.view`* | tabs | in it | |
| | `filter:CustomersPage`* | filter | in it | |
| | `part:CustomerSegments`* | part | in it | |

## Stock and products (4 lines, 6 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| ····· | `web:product` | T5 Record | `/products/:id`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `part:legal/products/ProductMarketsCard`* | part | in it | |
| ····· | `web:inventory` | T2 Analysis | `/inventory`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| ····· | `web:products` | T3 Register | `/products`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `filter:ProductsPage`* | filter | in it | |
| ····· | `web:stock` | T3 Register | `/stock`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:StockPage.tab`* | tabs | in it | |
| | `filter:StockPage`* | filter | in it | |
| | `part:inventory/ItemPlaces`*, `part:inventory/StockItemRow`* | part | in it | |

## Supply (6 lines, 4 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| ····· | `web:purchase-order` | T5 Record | `/purchase-orders/:id`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:supplier` | T5 Record | `/suppliers/:id`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:SupplierDetailPage.tab`* | tabs | in it | |
| ····· | `web:delivery` | T5 Record | `/deliveries/:id`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:purchase-orders` | T3 Register | `/purchase-orders`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `filter:PurchaseOrdersPage`* | filter | in it | |
| ····· | `web:suppliers` | T3 Register | `/suppliers`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `filter:SuppliersPage`* | filter | in it | |
| ····· | `web:deliveries` | T3 Register | `/deliveries`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `filter:DeliveriesPage`* | filter | in it | |

## AI assistant and notices (7 lines, 8 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| ····· | `web:assistant` | T11 Conversation | `/assistant`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `question:assistant.removeFileAsk`*, `question:assistant.deleteAsk`* | question | in it | |
| | `form:AssistantPage@AssistantPage`* | form | in it | |
| | `panel:AssistantPage`* | panel | in it | |
| ····· | `web:notifications` | T4 Work queue | `/notifications`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:NotificationsPage.tab`* | tabs | in it | |
| | `form:AlertRule`* | form | in it | |
| | `part:notices/WaitingAlerts`*, `part:notices/WaysToArrive`* | part | in it | |
| ····· | `file:AiChat.download` | file | `/api/v1/ai/conversations/attachments/{attachment}/download` |  |
| ····· | `letter:email` | letter | backend/app/Domain/Notifications/Channels/EmailChannel.php | 49 kinds |
| ····· | `letter:inapp` | letter | backend/app/Domain/Notifications/Channels/InAppChannel.php | 49 kinds |
| ····· | `letter:push` | letter | backend/app/Domain/Notifications/Channels/PushChannel.php | 49 kinds |
| ····· | `letter:whatsapp` | letter | backend/app/Domain/Notifications/Channels/WhatsAppChannel.php | 49 kinds |

## Legal: audit and closing (12 lines, 57 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| ····· | `web:legal.audit.finding` | T5 Record | `/legal/audit/findings/:finding`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `dialog:legal.audit.finding.explain`* | dialog | in it | |
| ····· | `web:legal.audit.year` | T5 Record | `/legal/audit/years/:year(\d{4})` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| ····· | `web:legal.audit.comparison` | T10 Comparison | `/legal/audit/periods/:run`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `part:legal/audit/DutiesByYear`*, `part:legal/audit/PeriodFinding`* | part | in it | |
| ····· | `web:legal.audit.check` | T5 Record | `/legal/audit/checks/:check`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `tabs:AuditCheckPage.state`* | tabs | in it | |
| | `form:CheckAgain`* | form | in it | |
| | `part:legal/audit/FigureRows`*, `part:legal/audit/LastRun`* | part | in it | |
| ····· | `web:legal.closing.people` | T3 Register | `/legal/closing/people` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.closing.people.give` | dialog | in it | |
| ····· | `web:legal.closing.period` | T5 Record | `/legal/closing/:period`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `tabs:ClosingPeriodPage.view`* | tabs | in it | |
| | `dialog:legal.closing.advice.add`*, `dialog:legal.closing.checks.explainTitle`*, `dialog:legal.closing.documents.attach`*, `dialog:legal.closing.exceptions.ask`*, `dialog:legal.closing.exceptions.accept`*, `dialog:legal.closing.exceptions.refuse`*, `dialog:legal.closing.missing.ask`*, `dialog:ClosingMissing.subject`*, `dialog:legal.closing.signing.nameOne`*, `dialog:legal.closing.signing.reopen`*, `dialog:ClosingWork.complete`*, `dialog:useClosingActs.sign`*, `dialog:useClosingActs.turnDown`*, `dialog:legal.closing.signing.takeBack`* | dialog | in it | |
| | `dialog:ClosingAdvice.untie`*, `dialog:legal.closing.checks.withdrawTitle`*, `dialog:legal.closing.documents.removeTitle`*, `dialog:legal.closing.versions.make`*, `dialog:ClosingStanding.ask`*, `dialog:legal.closing.work.undoTitle`* | question | in it | |
| | `part:legal/closing/ClosingAdvice`*, `part:legal/closing/ClosingChecks`*, `part:legal/closing/ClosingDocuments`*, `part:legal/closing/ClosingExceptions`*, `part:legal/closing/ClosingFigures`*, `part:legal/closing/ClosingMissing`*, `part:legal/closing/ClosingPackages`*, `part:legal/closing/ClosingParts`*, `part:legal/closing/ClosingPast`*, `part:legal/closing/ClosingSigning`*, `part:legal/closing/ClosingStanding`*, `part:legal/closing/ClosingStatements`*, `part:legal/closing/ClosingWork`*, `part:legal/closing/SignedOn`* | part | in it | |
| ····· | `web:legal.audit` | T12 Calendar and timeline | `/legal/audit` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `tabs:AuditPage.view`* | tabs | in it | |
| | `dialog:legal.audit.file.title`*, `dialog:legal.audit.years.lookBackTitle`*, `dialog:legal.audit.law.compare` | dialog | in it | |
| | `filter:AuditBar`* | filter | in it | |
| | `part:legal/audit/AuditBooks`*, `part:legal/audit/AuditFile`*, `part:legal/audit/AuditNow`*, `part:legal/audit/AuditPeriods`, `part:legal/audit/AuditYears`*, `part:legal/audit/LookBack`*, `part:legal/audit/OwnChecks`, `part:legal/audit/StartComparison`* | part | in it | |
| ····· | `web:legal.closing` | T3 Register | `/legal/closing` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.closing.open.title` | dialog | in it | |
| ····· | `dialog:legal.audit.finding.ask` | dialog | components/legal/audit/AskDialog.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `file:ClosingDocument.download` | file | `/api/v1/legal/closing/documents/{document}/download` |  |
| ····· | `file:ClosingPackage.download` | file | `/api/v1/legal/closing/packages/{package}/download` |  |
| ····· | `file:ClosingFigures.taxWorkingPaper` | file | `/api/v1/legal/closing/periods/{period}/tax-working-paper` |  |

## Legal and compliance (268 lines, 539 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| ····· | `web:legal.by-country-records` | T3 Register | `/legal/cross-border/by-country/records` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| ····· | `web:legal.rule.write` | T7 Form and steps | `/legal/rules/packs/:pack/write`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `tabs:ConditionEditor.node.op`* | tabs | in it | |
| | `dialog:legal.law.caseOf`*, `dialog:legal.law.lookAt`* | dialog | in it | |
| | `form:WriteRulePage`* | form | in it | |
| | `part:legal/law/CasesEditor`*, `part:legal/law/ConditionEditor`* | part | in it | |
| ····· | `web:legal.guardrail-policy-write` | T7 Form and steps | `/legal/guardrails/policies/:policy(\d+\|new)/write`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `form:GuardrailPolicyForm`* | form | in it | |
| ····· | `web:legal.pack` | T5 Record | `/legal/rules/packs/:pack`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.law.raisePair`*, `dialog:legal.law.mergeThem`*, `dialog:legal.law.keepApart`*, `dialog:legal.law.takeBack`*, `dialog:legal.law.newVersion`*, `dialog:legal.law.newFrom`*, `dialog:legal.source.correctOf@PackPage`, `dialog:legal.law.withdrawOf` | dialog | in it | |
| | `filter:PackChanges`* | filter | in it | |
| | `part:legal/law/PackEffect`*, `part:legal/law/PackInForce`*, `part:legal/law/PackRules`*, `part:legal/law/RulePairs`*, `part:legal/law/TriedOut`*, `part:legal/law/VersionList`* | part | in it | |
| ····· | `web:legal.rule` | T5 Record | `/legal/rules/versions/:version`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.law.cite`*, `dialog:legal.law.answerFor`* | dialog | in it | |
| | `dialog:legal.law.unciteOf`* | question | in it | |
| | `part:legal/law/TextsBehind`*, `part:legal/law/TryRule`* | part | in it | |
| ····· | `web:legal.change` | T5 Record | `/legal/sources/changes/:change`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.change.correct`*, `dialog:legal.change.ask`*, `dialog:legal.change.accept`*, `dialog:legal.change.refuse`*, `dialog:legal.change.recordNew`*, `dialog:legal.change.propose`*, `dialog:legal.change.followOf`*, `dialog:legal.change.leaveOf`* | dialog | in it | |
| | `panel:ChangePage`* | panel | in it | |
| | `part:legal/source/ChangeReading`*, `part:legal/source/WhatToDo`*, `part:legal/source/WhomItConcerns`* | part | in it | |
| ····· | `web:legal.taxWorking` | T5 Record | `/legal/tax-position/workings/:working`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| ····· | `web:legal.scenarioCompare` | T8 Workbench | `/legal/simulator/compare/:scenarios([\d,]+)`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| ····· | `web:legal.review` | T5 Record | `/legal/workspace/reviews/:review`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `steps:ReviewPage`* | steps | in it | |
| | `part:legal/workspace/ReviewStep`* | part | in it | |
| ····· | `web:legal.officerRun` | T11 Conversation | `/legal/officer/runs/:run`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `steps:OfficerRunPage`* | steps | in it | |
| | `part:legal/officer/OfficerStep`* | part | in it | |
| ····· | `web:legal.guardrail-decision` | T5 Record | `/legal/guardrails/decisions/:decision`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.guardrail.takeBack`* | dialog | in it | |
| ····· | `web:legal.guardrail-policy` | T9 Settings | `/legal/guardrails/policies/:policy`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.guardrail.acts.*.act`* | dialog | in it | |
| | `steps:GuardrailPolicyPage`* | steps | in it | |
| | `part:legal/guardrails/PolicyWords`* | part | in it | |
| ····· | `web:legal.contractText` | T6 Paper | `/legal/documents/contracts/:text`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `dialog:legal.contractText.fill.do`*, `dialog:legal.letter.approval.ask@ContractTextPage`*, `dialog:legal.contractText.end.signed`*, `dialog:legal.contractText.end.aside`*, `dialog:legal.contractText.model.ask`* | dialog | in it | |
| | `form:ClauseWriting`* | form | in it | |
| | `part:legal/contracts/ClauseWords`*, `part:legal/contracts/ContractAside`*, `part:legal/contracts/ContractStanding`* | part | in it | |
| ····· | `web:legal.product-file` | T5 Record | `/legal/products/files/:file`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `dialog:legal.products.file.addClass`*, `dialog:legal.products.file.correctClass`*, `dialog:legal.products.file.endClass`*, `dialog:legal.products.file.updateResearch`*, `dialog:legal.products.file.addPaper`*, `dialog:legal.products.file.paperKind.*`*, `dialog:legal.products.file.addParty`*, `dialog:legal.products.file.endRole`*, `dialog:legal.products.file.coverCertificate`, `dialog:legal.products.file.addLabel`*, `dialog:legal.products.file.addSafety`*, `dialog:legal.products.file.addLimit`*, `dialog:legal.products.file.suggest`*, `dialog:legal.products.file.rejectTitle`* | dialog | in it | |
| | `part:legal/products/FileStanding`*, `part:legal/products/MarketAsks`*, `part:legal/products/MarketClaims`*, `part:legal/products/MarketClasses`*, `part:legal/products/MarketLabel`*, `part:legal/products/MarketLimits`*, `part:legal/products/MarketPapers`*, `part:legal/products/MarketPeople`*, `part:legal/products/MarketSafety`* | part | in it | |
| ····· | `web:legal.product-recall` | T5 Record | `/legal/products/recalls/:recall`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `dialog:legal.products.recalls.move`*, `dialog:legal.products.recalls.widen`*, `dialog:legal.products.recalls.addText`* | dialog | in it | |
| | `dialog:legal.shared.askApproval@ProductRecallPage`*, `dialog:legal.products.recalls.useApproval`*, `dialog:legal.products.recalls.withdrawText` | question | in it | |
| ····· | `web:legal.product-report` | T6 Paper | `/legal/products/reports/:report`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `dialog:legal.products.reports.move`*, `dialog:legal.products.reports.correct`* | dialog | in it | |
| ····· | `web:legal.crossing-document` | T5 Record | `/legal/cross-border/documents/:id`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| ····· | `web:legal.crossing-class` | T5 Record | `/legal/cross-border/classes/:id`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| ····· | `web:legal.related-party` | T5 Record | `/legal/cross-border/related-parties/:id`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `part:legal/crossBorder/LedgerTable`* | table | in it | |
| | `part:legal/crossBorder/LedgerTotals`*, `part:legal/crossBorder/PairRows`* | part | in it | |
| ····· | `web:legal.agreement` | T5 Record | `/legal/cross-border/agreements/:id`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `part:legal/crossBorder/EvidenceTable`* | table | in it | |
| | `part:legal/crossBorder/ReliefHere`*, `part:legal/crossBorder/WithholdingAnswer`* | part | in it | |
| ····· | `web:legal.pricing-file` | T5 Record | `/legal/cross-border/transfer-pricing/:id`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| ····· | `web:legal.portal.review` | T15 Gate | `/legal/portal/reviews/:review`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `form:PortalReviewPage`* | form | in it | |
| ····· | `web:legal.portal.room` | T15 Gate | `/legal/portal/rooms/:room`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| ····· | `web:legal.filing.report` | T6 Paper | `/legal/filings/reports/:report`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.filing.reports.remove`* | question | in it | |
| ····· | `web:legal.filing.form` | T5 Record | `/legal/filings/forms/:form`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.filing.forms.add`*, `dialog:legal.filing.forms.removeField`* | dialog | in it | |
| | `part:legal/filings/FormDescription`*, `part:legal/filings/FormLayouts`* | part | in it | |
| ····· | `web:legal.filing.layout` | T5 Record | `/legal/filings/layouts/:layout`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.filing.layouts.file`*, `dialog:legal.filing.layouts.addRecord`*, `dialog:legal.filing.layouts.add`* | dialog | in it | |
| | `dialog:legal.filing.layouts.removeRecord`*, `dialog:legal.filing.layouts.removePlace`* | question | in it | |
| | `part:legal/filings/LayoutFile`*, `part:legal/filings/LayoutPlaces`*, `part:legal/filings/LayoutPreview`* | part | in it | |
| ····· | `web:legal.filing.taxonomy` | T5 Record | `/legal/filings/taxonomies/:taxonomy`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.filing.taxonomies.changeName`* | dialog | in it | |
| | `dialog:legal.filing.taxonomies.removeName`* | question | in it | |
| | `filter:ConceptPicker`* | filter | in it | |
| | `part:legal/filings/ConceptForm`*, `part:legal/filings/TaxonomyNames`* | part | in it | |
| ····· | `web:legal.discovery.duties` | T3 Register | `/legal/discovery/duties` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `filter:WhatAppliesPage` | filter | in it | |
| | `part:legal/duty/AnsweredDuties`, `part:legal/duty/DutyRuleLine` | part | in it | |
| ····· | `web:legal.inbox.everybody` | T4 Work queue | `/legal/inbox/everybody` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `filter:EverybodysWorkPage` | filter | in it | |
| ····· | `web:legal.taxReconciliation` | T6 Paper | `/legal/tax-position/reconciliation` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| ····· | `web:legal.taxWorkings` | T6 Paper | `/legal/tax-position/workings` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `dialog:legal.taxWork.working.keep`* | question | in it | |
| ····· | `web:legal.taxAlternatives` | T8 Workbench | `/legal/tax-position/alternatives` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| ····· | `web:legal.withholding` | T3 Register | `/legal/other-taxes/withholding` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| ····· | `web:legal.taxStanding` | T2 Analysis | `/legal/tax-registrations/standing` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| ····· | `web:legal.taxMatters` | T3 Register | `/legal/tax-registrations/matters` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| ····· | `web:legal.outside` | T3 Register | `/legal/approvals/outside` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.outside.ask`, `dialog:legal.outside.recordTitle`*, `dialog:legal.outside.doItTitle`* | dialog | in it | |
| ····· | `web:legal.reviews` | T3 Register | `/legal/workspace/reviews` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.workspace.reviews.askTitle` | dialog | in it | |
| ····· | `web:legal.legalHistory` | T12 Calendar and timeline | `/legal/workspace/history` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `filter:HistoryPage` | filter | in it | |
| ····· | `web:legal.contractTexts` | T6 Paper | `/legal/documents/contracts` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `part:legal/contracts/ContractRows`* | part | in it | |
| ····· | `web:legal.product-recalls` | T3 Register | `/legal/products/recalls` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| ····· | `web:legal.product-reports` | T6 Paper | `/legal/products/reports` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| ····· | `web:legal.product-parties` | T3 Register | `/legal/products/parties` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `dialog:legal.products.parties.add`, `dialog:legal.products.parties.addSite`, `dialog:legal.products.parties.addCertificate`, `dialog:legal.products.parties.withdrawTitle` | dialog | in it | |
| ····· | `web:legal.industry-coverage` | T3 Register | `/legal/industries/coverage` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| ····· | `web:legal.supply-kinds` | T3 Register | `/legal/cross-border/classifications` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| ····· | `web:legal.by-country` | T3 Register | `/legal/cross-border/by-country` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `filter:DealingsPage` | filter | in it | |
| | `part:legal/crossBorder/WhatIsTraded` | part | in it | |
| ····· | `web:legal.presence` | T2 Analysis | `/legal/cross-border/presence` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `dialog:legal.crossBorder.presence.correct`, `dialog:legal.crossBorder.presence.askConclusion@usePresenceActs`* | dialog | in it | |
| | `dialog:legal.crossBorder.presence.conclude@usePresenceActs`* | question | in it | |
| ····· | `web:legal.related-parties` | T3 Register | `/legal/cross-border/related-parties` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `part:legal/crossBorder/LinkRows`* | part | in it | |
| ····· | `web:legal.agreements` | T3 Register | `/legal/cross-border/agreements` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| ····· | `web:legal.transfer-pricing` | T3 Register | `/legal/cross-border/transfer-pricing` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| ····· | `web:legal.entities-compared` | T10 Comparison | `/legal/cross-border/entities` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `part:legal/crossBorder/EntityColumns` | part | in it | |
| ····· | `web:legal.treaties` | T3 Register | `/legal/cross-border/treaties` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `dialog:legal.crossBorder.treaty.record`, `dialog:legal.crossBorder.treaty.addVersion`, `dialog:legal.crossBorder.treaty.changeVersion`, `dialog:legal.crossBorder.treaty.withdraw` | dialog | in it | |
| | `part:legal/crossBorder/TreatyVersions` | part | in it | |
| ····· | `web:legal.engagements` | T3 Register | `/legal/advisors/engagements` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.adviser.engage.title` | dialog | in it | |
| | `part:legal/advisors/EngageDialog` | part | in it | |
| ····· | `web:legal.portal.reviews` | T15 Gate | `/legal/portal/reviews`, not reached: it led to legal.engagements | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| ····· | `web:legal.portal.requests` | T15 Gate | `/legal/portal/requests`, not reached: it led to legal.engagements | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| ····· | `web:legal.portal.notes` | T15 Gate | `/legal/portal/notes`, not reached: it led to legal.engagements | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| ····· | `web:legal.portal.papers` | T15 Gate | `/legal/portal/papers`, not reached: it led to legal.engagements | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.portal.papers.bring` | dialog | in it | |
| ····· | `web:legal.portal.reports` | T15 Gate | `/legal/portal/reports`, not reached: it led to legal.engagements | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| ····· | `web:legal.portal.log` | T15 Gate | `/legal/portal/log`, not reached: it led to legal.engagements | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| ····· | `web:legal.filing.reports` | T6 Paper | `/legal/filings/reports` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `part:legal/filings/CustomReports`* | part | in it | |
| ····· | `web:legal.filing.adjustments` | T3 Register | `/legal/filings/adjustments` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `dialog:legal.filing.adjustments.places.recordOf`*, `dialog:legal.filing.adjustments.places.correctOf`*, `dialog:legal.filing.adjustments.places.takeOutOf`*, `dialog:legal.filing.adjustments.*.record`*, `dialog:legal.filing.adjustments.takeOut`* | dialog | in it | |
| | `part:legal/filings/PlacesOfProfit`* | part | in it | |
| ····· | `web:legal.filing.forms` | T3 Register | `/legal/filings/forms` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| ····· | `web:legal.filing.taxonomies` | T3 Register | `/legal/filings/taxonomies` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| ····· | `web:legal.filing.connections` | T3 Register | `/legal/filings/connections` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `dialog:legal.filing.connections.add`, `dialog:legal.filing.connections.verify`* | dialog | in it | |
| | `dialog:legal.filing.connections.allow`, `dialog:legal.filing.connections.remove` | question | in it | |
| ····· | `web:legal.engagement` | T5 Record | `/legal/advisors/:entity/engagements/:engagement`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `dialog:legal.adviser.assign.act`*, `dialog:legal.adviser.assign.takeBack`, `dialog:legal.adviser.ask.title`*, `dialog:legal.adviser.answer.title`*, `dialog:EngagementPage.answer`*, `dialog:legal.adviser.end.title`*, `dialog:legal.adviser.pack.title`* | dialog | in it | |
| | `dialog:legal.adviser.ask.takeBack`* | question | in it | |
| | `part:legal/advisors/AssignedPart`* | part | in it | |
| ····· | `web:legal.entity-file` | T3 Register | `/legal/entities/:entity/from-file/:holds(facts\|evidence\|duties)?`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `form:FileColumns`* | form | in it | |
| ····· | `web:legal.entity-day` | T12 Calendar and timeline | `/legal/entities/:entity/on/:day(\d{4}-\d{2}-\d{2})?`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| ····· | `web:legal.entity-access` | T3 Register | `/legal/entities/:entity/access`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.access.give`*, `dialog:legal.access.takeBack`* | dialog | in it | |
| ····· | `web:legal.redacted-copy` | T7 Form and steps | `/legal/documents/:document/redacted-copy`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `form:RedactedCopyPage`*, `form:RedactedCopyPage~2`* | form | in it | |
| | `filter:RedactedCopyPage`* | filter | in it | |
| ····· | `web:legal.entity` | T3 Register | `/legal/entities/:entity/:part?`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `tabs:StatementsSection.which`* | tabs | in it | |
| | `dialog:legal.bank.ask`*, `dialog:legal.bank.papers`*, `dialog:legal.bank.answer`*, `dialog:legal.books.rights.give`, `dialog:legal.books.rights.takeBack`, `dialog:legal.books.rights.rule`*, `dialog:legal.books.complete.expect`*, `dialog:legal.books.complete.noLonger`*, `dialog:legal.books.add`*, `dialog:legal.books.close.*`*, `dialog:legal.books.complete.*`*, `dialog:legal.books.entry.add`*, `dialog:legal.books.entry.reverse`*, `dialog:legal.books.months.quiet`*, `dialog:legal.books.months.takeBack`*, `dialog:legal.owners.transfer.title@OwnershipPart~2`*, `dialog:useLifecycleActs.open`*, `dialog:legal.lifecycle.giveUp`*, `dialog:useLifecycleActs.isBlocked`*, `dialog:useLifecycleActs.saysWhy`*, `dialog:legal.lifecycle.promote.title`*, `dialog:legal.succession.add@useLifecycleActs~2`*, `dialog:legal.record.never.title@useLifecycleActs`* | dialog | in it | |
| | `dialog:legal.books.hand.*`*, `dialog:legal.books.hand.hand-in`*, `dialog:legal.owners.transfer.title@OwnershipPart`*, `dialog:legal.succession.add@useLifecycleActs`* | question | in it | |
| | `filter:BooksComplete`*, `filter:ChangesSection`*, `filter:MonthsSection`* | filter | in it | |
| | `part:legal/entity/ActivitiesPart`*, `part:legal/entity/BankRequests`*, `part:legal/entity/BookLines`*, `part:legal/entity/BookRights`*, `part:legal/entity/BooksInHand`*, `part:legal/entity/BooksSection`*, `part:legal/entity/CaseSection`*, `part:legal/entity/DecisionsPart`*, `part:legal/entity/EntryLines`*, `part:legal/entity/LifecyclePart`*, `part:legal/entity/MoneyPart`*, `part:legal/entity/MonthEntries`*, `part:legal/entity/MonthEvidence`*, `part:legal/entity/OwnBooks`*, `part:legal/entity/OwnershipPart`*, `part:legal/entity/PeoplePart`*, `part:legal/entity/RecordKinds`*, `part:legal/entity/StandingPart`*, `part:legal/entity/StatementsSection`*, `part:legal/entity/TimelineSection`*, `part:legal/entity/WhoPart`* | part | in it | |
| ····· | `web:legal.onboarding.steps` | T7 Form and steps | `/legal/onboarding/:entity/:step?`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.onboarding.done`*, `dialog:legal.onboarding.finish` | question | in it | |
| | `dialog:legal.onboarding.later` | dialog | in it | |
| | `steps:OnboardingStepsPage`* | steps | in it | |
| ····· | `web:legal.duty` | T5 Record | `/legal/status/:duty`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `dialog:legal.duty.evidence.replace`*, `dialog:DutyEvidence`*, `dialog:legal.duty.judgement.ask`*, `dialog:legal.duty.judgement.*`*, `dialog:legal.duty.work.*`* | dialog | in it | |
| | `part:legal/duty/DutyEvidence`*, `part:legal/duty/DutyHistory`*, `part:legal/duty/DutyJudgement`*, `part:legal/duty/DutyRules`*, `part:legal/duty/DutyWork`*, `part:legal/duty/EvidencePiece`* | part | in it | |
| ····· | `web:legal.jurisdiction` | T5 Record | `/legal/jurisdictions/:place`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.place.addAuthority`*, `dialog:legal.source.correctOf@Authorities`, `dialog:legal.drafting.ask`*, `dialog:legal.law.writeRule`*, `dialog:legal.place.rates.record`*, `dialog:legal.source.correctOf@PublishedRates`, `dialog:legal.place.rates.approveOf`*, `dialog:legal.place.rates.refuseOf`*, `dialog:legal.place.rates.withdrawOf`*, `dialog:legal.lookedFor.ask`*, `dialog:legal.lookedFor.makeSource`*, `dialog:legal.lookedFor.makeAuthority`*, `dialog:legal.lookedFor.asideOf`, `dialog:legal.lawSearch.walks.ask`*, `dialog:legal.source.correctOf@JurisdictionPage`, `dialog:legal.place.off.of` | dialog | in it | |
| | `dialog:legal.place.removeOf@Authorities`, `dialog:legal.place.on.of`, `dialog:legal.place.removeOf@JurisdictionPage` | question | in it | |
| | `part:legal/law/Authorities`*, `part:legal/law/DraftsFromTexts`*, `part:legal/law/FormsOfPlace`*, `part:legal/law/PublishedRates`*, `part:legal/law/RulesOfPlace`*, `part:legal/law/SourcesLookedFor`*, `part:legal/law/UntouchedSubjects`*, `part:legal/search/BesideTheLaw`*, `part:legal/search/PlaceWalks`* | part | in it | |
| | `part:legal/law/SubjectTable`* | table | in it | |
| ····· | `web:legal.source` | T5 Record | `/legal/sources/:source`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.lawSearch.one.takeUp`*, `dialog:legal.lawSearch.one.setAside`*, `dialog:legal.source.nameReader`*, `dialog:legal.source.review.*`*, `dialog:legal.source.recordText`*, `dialog:legal.source.compareOf`*, `dialog:legal.source.*Of`*, `dialog:legal.source.correctOf@SourcePage` | dialog | in it | |
| | `dialog:legal.source.*`* | question | in it | |
| | `part:legal/search/FoundSource`*, `part:legal/source/Copies`*, `part:legal/source/Looks`*, `part:legal/source/SourceCare`*, `part:legal/source/TextsOnRecord`* | part | in it | |
| ····· | `web:legal.taxLedger.register` | T5 Record | `/legal/tax-ledger/:register(credits\|provisions\|results)` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `dialog:legal.taxEntry.credits.abroad.putIn`*, `dialog:useEntryActs.because`*, `dialog:legal.taxEntry.propose`*, `dialog:legal.taxEntry.reviseTitle`* | dialog | in it | |
| | `dialog:useEntryActs.carryOut`*, `dialog:legal.shared.askApproval@useEntryActs`* | question | in it | |
| | `part:legal/tax/CreditProof`*, `part:legal/tax/HeldBackAbroad`, `part:legal/tax/LossSchedule`* | part | in it | |
| ····· | `web:legal.risk` | T5 Record | `/legal/risks/:risk`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.risk.work.add`*, `dialog:legal.risk.work.change`*, `dialog:legal.risk.closingWords.ask`*, `dialog:legal.risk.closingWords.refuse`*, `dialog:legal.risk.estimate.title`*, `dialog:legal.risk.evidence.add`*, `dialog:legal.risk.confirm.*`*, `dialog:legal.risk.rule.name`* | dialog | in it | |
| | `part:legal/ConditionTree`*, `part:legal/risk/RiskActions`*, `part:legal/risk/RiskClosing`*, `part:legal/risk/RiskConditions`*, `part:legal/risk/RiskEstimate`*, `part:legal/risk/RiskEvidence`*, `part:legal/risk/RiskFine`*, `part:legal/risk/RiskRule`* | part | in it | |
| ····· | `web:legal.case` | T5 Record | `/legal/cases/:case`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `dialog:legal.case.move.title`*, `dialog:legal.case.papers.mark`*, `dialog:legal.case.papers.liftTitle`*, `dialog:legal.case.correct.title`*, `dialog:legal.case.link.title`*, `dialog:legal.case.contest.title`* | dialog | in it | |
| | `steps:CaseChain`* | steps | in it | |
| | `part:legal/case/CaseMove`*, `part:legal/case/CasePapers`* | part | in it | |
| ····· | `web:legal.expansionStudy` | T5 Record | `/legal/expansion/:study`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `dialog:legal.expansion.form.correctTitle`* | dialog | in it | |
| | `steps:NextSteps`*, `steps:PlaceAnswer`* | steps | in it | |
| | `part:legal/expansion/ComparisonTable`* | table | in it | |
| | `part:legal/expansion/FindingForm`*, `part:legal/expansion/RestsOn`*, `part:legal/expansion/RulesOnFile`*, `part:legal/expansion/WhatFollows`* | part | in it | |
| ····· | `web:legal.scenario` | T8 Workbench | `/legal/simulator/:scenario`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `dialog:legal.scenario.answer.form`*, `dialog:legal.scenario.plan.remove`* | dialog | in it | |
| | `part:legal/scenario/AnswerForm`*, `part:legal/scenario/ClosedList`*, `part:legal/scenario/CostsAndDates`*, `part:legal/scenario/DutiesAsked`*, `part:legal/scenario/IfDifferent`*, `part:legal/scenario/PlanStanding`*, `part:legal/scenario/ReliefsAndFindings`*, `part:legal/scenario/ScenarioRuns`*, `part:legal/scenario/WhatCouldGoWrong`*, `part:legal/scenario/WhatDiffers`*, `part:legal/scenario/WhatItDoes`* | part | in it | |
| ····· | `web:legal.decision` | T5 Record | `/legal/governance/:act`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `dialog:legal.dividend.payment.add`*, `dialog:legal.dividend.payment.back`* | dialog | in it | |
| | `part:legal/governance/DividendSection`*, `part:legal/governance/MeetingSection`*, `part:legal/governance/ProofSection`* | part | in it | |
| ····· | `web:legal.document` | T5 Record | `/legal/documents/:document`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `dialog:legal.document.values.correctTitle`*, `dialog:legal.document.edit`*, `dialog:DocumentKeeping`*, `dialog:legal.document.links.add`*, `dialog:legal.document.values.rejectTitle`* | dialog | in it | |
| | `part:legal/documents/CorrectDialog`*, `part:legal/documents/DocumentClauses`*, `part:legal/documents/DocumentCopies`*, `part:legal/documents/DocumentDetails`*, `part:legal/documents/DocumentFile`*, `part:legal/documents/DocumentHistory`*, `part:legal/documents/DocumentKeeping`*, `part:legal/documents/DocumentLinks`*, `part:legal/documents/DocumentStanding`*, `part:legal/documents/DocumentUses`*, `part:legal/documents/DocumentValues`*, `part:legal/documents/DocumentVersions`* | part | in it | |
| ····· | `web:legal.letter` | T6 Paper | `/legal/correspondence/:letter`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `tabs:LetterReply.language`* | tabs | in it | |
| | `dialog:legal.letter.checklist.choose`*, `dialog:legal.letter.checklist.add`*, `dialog:legal.letter.demand.edit`*, `dialog:legal.letter.form.edit`*, `dialog:legal.letter.tasks.add`*, `dialog:legal.letter.send.record`*, `dialog:legal.letter.write.addSource`*, `dialog:legal.letter.approval.ask@LetterPage`*, `dialog:legal.letter.reply.revise`* | dialog | in it | |
| | `form:ReplyComposer`* | form | in it | |
| | `part:legal/letters/LetterAmounts`*, `part:legal/letters/LetterApproval`*, `part:legal/letters/LetterChecklist`*, `part:legal/letters/LetterDeadline`*, `part:legal/letters/LetterDemand`*, `part:legal/letters/LetterDetails`*, `part:legal/letters/LetterExchange`*, `part:legal/letters/LetterPapers`*, `part:legal/letters/LetterReply`*, `part:legal/letters/LetterStanding`*, `part:legal/letters/LetterTasks`*, `part:legal/letters/LetterTimeline`*, `part:legal/letters/MoveDialog`*, `part:legal/letters/ReplyWords`*, `part:legal/letters/SourceDialog`*, `part:legal/letters/SourceList`* | part | in it | |
| ····· | `web:legal.product` | T5 Record | `/legal/products/:id`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| ····· | `web:legal.advisor` | T5 Record | `/legal/advisors/:advisor`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.adviser.invite.takeBack`* | question | in it | |
| | `dialog:legal.adviser.licence.record`*, `dialog:legal.adviser.licence.takeOff`*, `dialog:legal.adviser.vouch.act`*, `dialog:legal.adviser.vouch.takeBack`* | dialog | in it | |
| ····· | `web:legal.data-room` | T5 Record | `/legal/data-room/:room`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `dialog:legal.room.paper.putIn`*, `dialog:legal.room.change`*, `dialog:legal.room.extend.title`*, `dialog:legal.room.end.title`*, `dialog:legal.room.link.make`* | dialog | in it | |
| | `dialog:DataRoomPage.release`*, `dialog:legal.room.link.takeBack`* | question | in it | |
| | `form:RoomProof`* | form | in it | |
| | `part:legal/rooms/PutInDialog`*, `part:legal/rooms/RoomLog`*, `part:legal/rooms/RoomPapers`* | part | in it | |
| ····· | `web:legal.filing` | T5 Record | `/legal/filings/:filing`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `tabs:FilingPage.view`* | tabs | in it | |
| | `dialog:legal.filing.versions.amend`*, `dialog:legal.filing.lines.chooseForm`*, `dialog:legal.filing.documents.make`*, `dialog:PaperForm`*, `dialog:legal.filing.lines.fill`*, `dialog:legal.filing.signing.do`*, `dialog:legal.filing.signing.sendBack`*, `dialog:legal.filing.authorityPart.handIn`*, `dialog:legal.filing.authorityPart.outcome.record`* | dialog | in it | |
| | `dialog:legal.filing.signing.ask`*, `dialog:legal.filing.authorityPart.addReceipt`* | question | in it | |
| | `part:legal/filings/FilingAuthority`*, `part:legal/filings/FilingDocuments`*, `part:legal/filings/FilingLines`*, `part:legal/filings/FilingNeeds`*, `part:legal/filings/FilingSigning`*, `part:legal/filings/FilingStanding`*, `part:legal/filings/MakeDocument`*, `part:legal/filings/PaperForm`* | part | in it | |
| ····· | `web:legal.controls.record` | T5 Record | `/legal/controls/:module/records/:record`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| ····· | `web:legal.controls.requirement` | T5 Record | `/legal/controls/:module/requirements/:requirement`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| ····· | `web:legal.technology.record` | T5 Record | `/legal/technology/:module/records/:record`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| ····· | `web:legal.technology.requirement` | T5 Record | `/legal/technology/:module/requirements/:requirement`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| ····· | `web:legal.controls.module` | T5 Record | `/legal/controls/:module`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| ····· | `web:legal.technology.module` | T5 Record | `/legal/technology/:module`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| ····· | `web:legal.status` | T3 Register | `/legal/status` | loading, error, forbidden, offline, old, empty, unknown, off, sending, done, refused, waiting |
| | `filter:StatusPage` | filter | in it | |
| | `part:legal/duty/DutiesOfEach`, `part:legal/duty/EarlierPeriods`, `part:legal/duty/RestsOn` | part | in it | |
| ····· | `web:legal.discovery` | T3 Register | `/legal/discovery` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `part:legal/duty/DutiesByActivity` | part | in it | |
| ····· | `web:legal.calendar` | T12 Calendar and timeline | `/legal/calendar` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.calendar.weekendTitle`, `dialog:legal.calendar.holidaysTitle`, `dialog:WorkingDays` | dialog | in it | |
| | `filter:CalendarPage` | filter | in it | |
| | `part:legal/calendar/AgendaDays`, `part:legal/calendar/DatedItem`, `part:legal/calendar/MonthsAhead`, `part:legal/calendar/WorkingDays` | part | in it | |
| ····· | `web:legal.inbox` | T4 Work queue | `/legal/inbox` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.inbox.recurring.changeOf`, `dialog:legal.inbox.recurring.removeTitle`, `dialog:legal.inbox.stopTitle`* | dialog | in it | |
| | `part:legal/work/CenterAlerts`, `part:legal/work/RecurringWork` | part | in it | |
| ····· | `web:legal.monitoring` | T3 Register | `/legal/monitoring` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `part:legal/monitoring/LookResult`, `part:legal/monitoring/OneLook`*, `part:legal/monitoring/OneSubject`, `part:legal/monitoring/WatchedSubjects` | part | in it | |
| ····· | `web:legal.settings` | T9 Settings | `/legal/settings` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `dialog:PartsOfTheCenter` | dialog | in it | |
| | `filter:HowOften` | filter | in it | |
| | `part:legal/settings/NeededFromOutside`*, `part:legal/settings/PartsOfTheCenter`, `part:legal/settings/TwoPeople`, `part:legal/settings/WhatStaysOwed`* | part | in it | |
| ····· | `web:legal.jurisdictions` | T3 Register | `/legal/jurisdictions` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.place.add` | dialog | in it | |
| ····· | `web:legal.rules` | T3 Register | `/legal/rules` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.law.bringIn` | dialog | in it | |
| | `part:legal/law/BringPack` | part | in it | |
| ····· | `web:legal.sources` | T3 Register | `/legal/sources` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `tabs:FoundPages.state`, `tabs:ChangeFeed.shown`, `tabs:SourcesPage.part` | tabs | in it | |
| | `dialog:legal.lawSearch.company.form`, `dialog:legal.lawSearch.company.ask`, `dialog:legal.lawSearch.rules.form`, `dialog:legal.lawSearch.sites.add`, `dialog:legal.lawSearch.sites.removeOf`, `dialog:legal.source.signFor`, `dialog:legal.source.askToSignFor`, `dialog:SettledEarlier.versions`*, `dialog:legal.source.add` | dialog | in it | |
| | `filter:FoundPages`, `filter:SourceTable` | filter | in it | |
| | `part:legal/search/CompanySearch`, `part:legal/search/SearchRules`, `part:legal/source/ChangeFeed`, `part:legal/source/DisagreeingRules`, `part:legal/source/PlacesSigned`, `part:legal/source/SettledEarlier`*, `part:legal/source/TextsAskedFor`*, `part:legal/source/UncomparedTexts` | part | in it | |
| | `part:legal/source/SourceTable` | table | in it | |
| ····· | `web:legal.tax` | T3 Register | `/legal/tax` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `tabs:TaxPage.tab` | tabs | in it | |
| | `dialog:admin.tax.title`, `dialog:admin.tax.assignTitle` | dialog | in it | |
| ····· | `web:legal.taxPosition` | T2 Analysis | `/legal/tax-position` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `part:legal/tax/MissingData`*, `part:legal/tax/SalesTaxedAbroad`*, `part:legal/tax/TaxAbroad`*, `part:legal/tax/TaxReports`* | part | in it | |
| ····· | `web:legal.otherTaxes` | T2 Analysis | `/legal/other-taxes` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| ····· | `web:legal.taxLedger` | T3 Register | `/legal/tax-ledger` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.taxLedger.pay.recordOf`, `dialog:legal.taxLedger.pay.takeBack`*, `dialog:legal.taxLedger.pay.addProof`*, `dialog:legal.taxLedger.event.recordOf`, `dialog:legal.taxLedger.event.takeBack`*, `dialog:legal.taxLedger.refund.record`, `dialog:legal.taxLedger.refund.step`*, `dialog:legal.taxLedger.entry.name`*, `dialog:legal.taxLedger.entry.addPaper`*, `dialog:legal.taxLedger.entry.forget`* | dialog | in it | |
| | `steps:TaxLedgerPage` | steps | in it | |
| | `part:legal/tax/BalancesOfEvery`*, `part:legal/tax/LatenessList`*, `part:legal/tax/TaxEvents`* | part | in it | |
| ····· | `web:legal.taxRegistrations` | T3 Register | `/legal/tax-registrations` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| ····· | `web:legal.entities` | T3 Register | `/legal/entities` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| ····· | `web:legal.onboarding` | T7 Form and steps | `/legal/onboarding` | loading, error, forbidden, offline, old, off, sending, done, refused, waiting |
| | `part:legal/entity/AlikeCompanies`* | part | in it | |
| ····· | `web:legal.risks` | T3 Register | `/legal/risks` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `tabs:PenaltyForecast.ahead` | tabs | in it | |
| | `filter:RisksPage` | filter | in it | |
| | `part:legal/risk/CriticalBreaches`, `part:legal/risk/PenaltyForecast` | part | in it | |
| | `part:legal/risk/RiskGrid`, `part:legal/risk/RiskTable` | table | in it | |
| ····· | `web:legal.cases` | T4 Work queue | `/legal/cases` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `filter:CasesPage@CasesPage~2` | filter | in it | |
| ····· | `web:legal.expansion` | T3 Register | `/legal/expansion` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| ····· | `web:legal.simulator` | T8 Workbench | `/legal/simulator` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| ····· | `web:legal.approvals` | T4 Work queue | `/legal/approvals` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `filter:ApprovalsPage@ApprovalsPage` | filter | in it | |
| | `part:legal/approvals/RequestList` | part | in it | |
| ····· | `web:legal.workspace` | T4 Work queue | `/legal/workspace` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| ····· | `web:legal.officer` | T11 Conversation | `/legal/officer` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| | `dialog:legal.officer.leave.changeTitle`, `dialog:legal.officer.leave.nowTitle`*, `dialog:legal.officer.leave.endTitle`*, `dialog:legal.officer.suggestions.riskTitle`*, `dialog:legal.officer.suggestions.declineTitle`* | dialog | in it | |
| | `part:legal/officer/OfficerLeave`, `part:legal/officer/OfficerMayDo`, `part:legal/officer/OfficerRuns`*, `part:legal/officer/OfficerSuggestions`* | part | in it | |
| ····· | `web:legal.thresholds` | T9 Settings | `/legal/thresholds` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `part:legal/tax/LimitsLeftOut`* | part | in it | |
| ····· | `web:legal.governance` | T3 Register | `/legal/governance` | loading, error, forbidden, offline, old, off, sending, done, refused, waiting |
| ····· | `web:legal.guardrails` | T3 Register | `/legal/guardrails` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:GuardrailsPage` | dialog | in it | |
| | `part:legal/guardrails/WaitingList` | part | in it | |
| ····· | `web:legal.documents` | T3 Register | `/legal/documents` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| ····· | `web:legal.correspondence` | T3 Register | `/legal/correspondence` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.letter.record`, `dialog:legal.letter.mailbox.authorise` | dialog | in it | |
| | `panel:MailboxPanel` | panel | in it | |
| | `filter:CorrespondencePage` | filter | in it | |
| | `part:legal/letters/LetterDialog`, `part:legal/letters/LetterRows`* | part | in it | |
| ····· | `web:legal.controls` | T3 Register | `/legal/controls` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| ····· | `web:legal.technology` | T3 Register | `/legal/technology` | loading, error, forbidden, offline, old, off, empty, sending, done, refused, waiting |
| ····· | `web:legal.products` | T3 Register | `/legal/products` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| ····· | `web:legal.industries` | T3 Register | `/legal/industries` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.industries.form.recordTitle`, `dialog:legal.industries.form.placeTitle` | dialog | in it | |
| | `part:legal/industries/ActivityRows`*, `part:legal/industries/RequirementRows` | part | in it | |
| ····· | `web:legal.cross-border` | T3 Register | `/legal/cross-border` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| ····· | `web:legal.advisors` | T3 Register | `/legal/advisors` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.adviser.invite.title` | dialog | in it | |
| ····· | `web:legal.data-rooms` | T3 Register | `/legal/data-room` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.room.make.title` | dialog | in it | |
| ····· | `web:legal.portal` | T15 Gate | `/legal/portal`, not reached: it led to legal.engagements | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| ····· | `web:legal.filings` | T3 Register | `/legal/filings` | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `dialog:legal.filing.open.title` | dialog | in it | |
| | `filter:FilingsPage` | filter | in it | |
| | `part:legal/filings/OpenFiling` | part | in it | |
| ····· | `web:legal.overview` | T1 Command view | `/legal`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, off, sending, done, refused, waiting |
| | `part:legal/tower/AmountParts`*, `part:legal/tower/AmountRows`*, `part:legal/tower/CompaniesOwing`*, `part:legal/tower/CountedList`*, `part:legal/tower/NeedsYou`*, `part:legal/tower/PlacesInScope`*, `part:legal/tower/ScoreLead`*, `part:legal/tower/ShareRow`*, `part:legal/tower/WorkRows`* | part | in it | |
| ····· | `tabs:TryPolicy.days` | tabs | components/legal/guardrails/TryPolicy.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `tabs:CaseList.query.show` | tabs | components/legal/products/CaseList.vue, on 2 pages |  |
| ····· | `tabs:BringText.as` | tabs | components/legal/source/BringText.vue, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:legal.case.form.revise` | dialog | components/legal/case/CaseForm.vue, on 2 pages |  |
| ····· | `dialog:legal.crossBorder.agreement.record` | dialog | components/legal/crossBorder/useAgreementActs.js, on 2 pages |  |
| ····· | `dialog:legal.crossBorder.agreement.change` | dialog | components/legal/crossBorder/useAgreementActs.js, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:legal.crossBorder.agreement.enter` | dialog | components/legal/crossBorder/useAgreementActs.js, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:legal.crossBorder.agreement.removeTitle` | question | components/legal/crossBorder/useAgreementActs.js, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:legal.crossBorder.agreement.attach` | dialog | components/legal/crossBorder/useAgreementActs.js, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:legal.crossBorder.agreement.detachTitle` | question | components/legal/crossBorder/useAgreementActs.js, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:legal.crossBorder.withhold.work` | dialog | components/legal/crossBorder/useAgreementActs.js, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:legal.crossBorder.party.correct` | dialog | components/legal/crossBorder/usePartyActs.js, on 2 pages |  |
| ····· | `dialog:legal.crossBorder.party.addFact` | dialog | components/legal/crossBorder/usePartyActs.js, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:legal.crossBorder.ledger.pairTitle` | dialog | components/legal/crossBorder/usePartyActs.js, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:legal.crossBorder.ledger.unpair` | question | components/legal/crossBorder/usePartyActs.js, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:legal.crossBorder.link.ask` | dialog | components/legal/crossBorder/usePartyActs.js, on 2 pages |  |
| ····· | `dialog:legal.crossBorder.link.approve` | question | components/legal/crossBorder/usePartyActs.js, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:legal.crossBorder.link.revoke` | dialog | components/legal/crossBorder/usePartyActs.js, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:legal.crossBorder.pricing.draft` | dialog | components/legal/crossBorder/usePricingActs.js, on 2 pages |  |
| ····· | `dialog:legal.crossBorder.pricing.change` | dialog | components/legal/crossBorder/usePricingActs.js, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:legal.shared.askApproval@usePricingActs` | question | components/legal/crossBorder/usePricingActs.js, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:legal.crossBorder.pricing.approve` | question | components/legal/crossBorder/usePricingActs.js, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:legal.crossBorder.pricing.file` | dialog | components/legal/crossBorder/usePricingActs.js, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:legal.crossBorder.supply.correct` | dialog | components/legal/crossBorder/useSupplyActs.js, on 4 pages, not reached: no press led to it |  |
| ····· | `dialog:legal.crossBorder.supply.describeClass` | dialog | components/legal/crossBorder/useSupplyActs.js, on 4 pages |  |
| ····· | `dialog:legal.crossBorder.kinds.classifyTitle` | dialog | components/legal/crossBorder/useSupplyActs.js, on 4 pages, not reached: no press led to it |  |
| ····· | `dialog:legal.document.upload.newer` | dialog | components/legal/documents/UploadDialog.vue, on 2 pages |  |
| ····· | `dialog:legal.duty.add.open` | dialog | components/legal/duty/AddDuty.vue, on 2 pages |  |
| ····· | `dialog:legal.record.companies.link` | dialog | components/legal/entity/CompaniesSection.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:legal.record.companies.confirm` | question | components/legal/entity/CompaniesSection.vue, on 2 pages |  |
| ····· | `dialog:legal.record.companies.undo` | dialog | components/legal/entity/CompaniesSection.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:legal.expansion.form.change` | dialog | components/legal/expansion/StudyForm.vue, on 2 pages |  |
| ····· | `dialog:legal.filing.reports.change` | dialog | components/legal/filings/CustomReportForm.vue, on 2 pages |  |
| ····· | `dialog:legal.filing.published.removeFile` | question | components/legal/filings/PublishedFiles.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:legal.filing.published.addFiles` | dialog | components/legal/filings/PublishedFiles.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:legal.guardrail.answerTitle` | dialog | components/legal/guardrails/AnswerDialog.vue, on 2 pages |  |
| ····· | `dialog:legal.portal.ask.title` | dialog | components/legal/portal/raising.js, on 3 pages, not reached: its page was not opened |  |
| ····· | `dialog:legal.products.reports.add` | dialog | components/legal/products/useCaseActs.js, on 6 pages |  |
| ····· | `dialog:legal.products.recalls.add` | dialog | components/legal/products/useCaseActs.js, on 6 pages |  |
| ····· | `dialog:legal.products.recalls.addTask` | dialog | components/legal/products/useCaseActs.js, on 6 pages, not reached: no press led to it |  |
| ····· | `dialog:legal.products.one.openFile` | dialog | components/legal/products/useProductActs.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:legal.products.one.recordVersion` | dialog | components/legal/products/useProductActs.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:legal.products.one.recordClaim` | dialog | components/legal/products/useProductActs.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:legal.products.one.retire` | question | components/legal/products/useProductActs.js, on 2 pages |  |
| ····· | `dialog:legal.risk.correct` | dialog | components/legal/risk/RiskForm.vue, on 2 pages |  |
| ····· | `dialog:legal.risk.fine.record` | dialog | components/legal/risk/useFineActs.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:legal.risk.fine.putOnTax` | dialog | components/legal/risk/useFineActs.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:legal.risk.fine.pay` | dialog | components/legal/risk/useFineActs.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:legal.risk.fine.loosen` | question | components/legal/risk/useFineActs.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:legal.scenario.form.which` | dialog | components/legal/scenario/ScenarioForm.vue, on 2 pages |  |
| ····· | `dialog:legal.source.bringOf` | dialog | components/legal/source/BringText.vue, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:ReadWords` | dialog | components/legal/source/ReadWords.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:legal.taxRegister.standing.ask` | dialog | components/legal/tax/useStandingActs.js, on 2 pages |  |
| ····· | `dialog:legal.taxWork.withholding.ask` | dialog | components/legal/tax/useStandingActs.js, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:legal.crossBorder.presence.askConclusion@useStandingActs` | dialog | components/legal/tax/useStandingActs.js, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:legal.crossBorder.presence.conclude@useStandingActs` | question | components/legal/tax/useStandingActs.js, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:legal.contractText.begin.template` | dialog | composables/useContractBeginning.js, on 5 pages |  |
| ····· | `dialog:legal.contractText.begin.draft` | dialog | composables/useContractBeginning.js, on 5 pages, not reached: no press led to it |  |
| ····· | `dialog:legal.shared.confirmTitle` | dialog | composables/useDatedRecordActs.js, on 8 pages, not reached: no press led to it |  |
| ····· | `dialog:legal.shared.endTitle` | dialog | composables/useDatedRecordActs.js, on 8 pages, not reached: no press led to it |  |
| ····· | `dialog:legal.shared.refuseTitle` | question | composables/useDatedRecordActs.js, on 8 pages, not reached: no press led to it |  |
| ····· | `dialog:legal.decision.write` | dialog | composables/useDecisionActs.js, on 4 pages |  |
| ····· | `dialog:legal.governance.kind.*` | dialog | composables/useDecisionActs.js, on 4 pages, not reached: no press led to it |  |
| ····· | `dialog:legal.decision.discard` | question | composables/useDecisionActs.js, on 4 pages, not reached: no press led to it |  |
| ····· | `dialog:legal.decision.askTitle` | question | composables/useDecisionActs.js, on 4 pages, not reached: no press led to it |  |
| ····· | `dialog:legal.decision.recordTitle` | question | composables/useDecisionActs.js, on 4 pages, not reached: no press led to it |  |
| ····· | `dialog:legal.decision.proof.title` | dialog | composables/useDecisionActs.js, on 4 pages, not reached: no press led to it |  |
| ····· | `dialog:legal.decision.back.title` | dialog | composables/useDecisionActs.js, on 4 pages, not reached: no press led to it |  |
| ····· | `dialog:legal.decision.back.proof` | dialog | composables/useDecisionActs.js, on 4 pages, not reached: no press led to it |  |
| ····· | `dialog:legal.decision.request.*` | question | composables/useDecisionActs.js, on 4 pages, not reached: no press led to it |  |
| ····· | `dialog:legal.decision.replaced.title` | dialog | composables/useDecisionActs.js, on 4 pages, not reached: no press led to it |  |
| ····· | `dialog:legal.decision.led.title` | dialog | composables/useDecisionActs.js, on 4 pages, not reached: no press led to it |  |
| ····· | `dialog:useDecisionActs.noticed` | question | composables/useDecisionActs.js, on 4 pages, not reached: it is called by a name the source does not say |  |
| ····· | `dialog:legal.filing.published.another` | dialog | composables/usePublishedActs.js, on 5 pages, not reached: no press led to it |  |
| ····· | `dialog:legal.filing.describe@usePublishedActs` | dialog | composables/usePublishedActs.js, on 5 pages, not reached: no press led to it |  |
| ····· | `dialog:legal.filing.describe@usePublishedActs~2` | dialog | composables/usePublishedActs.js, on 5 pages, not reached: no press led to it |  |
| ····· | `dialog:legal.filing.published.change` | dialog | composables/usePublishedActs.js, on 5 pages, not reached: no press led to it |  |
| ····· | `dialog:legal.filing.published.ask` | question | composables/usePublishedActs.js, on 5 pages, not reached: no press led to it |  |
| ····· | `dialog:legal.filing.published.withdraw` | question | composables/usePublishedActs.js, on 5 pages, not reached: no press led to it |  |
| ····· | `dialog:legal.filing.published.discard` | question | composables/usePublishedActs.js, on 5 pages, not reached: no press led to it |  |
| ····· | `dialog:useRecordActs.addFact` | dialog | composables/useRecordActs.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:useRecordActs.changeFact` | dialog | composables/useRecordActs.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:legal.record.end.title` | dialog | composables/useRecordActs.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:legal.record.never.title@useRecordActs` | dialog | composables/useRecordActs.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:legal.record.place.title` | dialog | composables/useRecordActs.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:useRecordActs.changePlace` | dialog | composables/useRecordActs.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:legal.record.place.close` | dialog | composables/useRecordActs.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:legal.record.registration.title` | dialog | composables/useRecordActs.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:useRecordActs.changeRegistration` | dialog | composables/useRecordActs.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:legal.record.particulars.fillIn` | dialog | composables/useRecordActs.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:legal.record.particulars.change` | dialog | composables/useRecordActs.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:legal.law.mark` | dialog | lib/legalLaw.js, on 9 pages, not reached: no press led to it |  |
| ····· | `form:NotesPart` | form | components/legal/advisors/NotesPart.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `filter:DeclaredField` | filter | components/legal/compliance/DeclaredField.vue, on 7 pages, not reached: its page was not opened |  |
| ····· | `filter:RegisterSection` | filter | components/legal/compliance/RegisterSection.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `filter:RequirementsOfEvery` | filter | components/legal/compliance/RequirementsOfEvery.vue, on 4 pages, not reached: no press led to it |  |
| ····· | `filter:StepsInput` | filter | components/legal/compliance/StepsInput.vue, on 7 pages, not reached: its page was not opened |  |
| ····· | `steps:StepsInput` | steps | components/legal/compliance/StepsInput.vue, on 7 pages, not reached: its page was not opened |  |
| ····· | `steps:WorkflowRun` | steps | components/legal/compliance/WorkflowRun.vue, on 6 pages, not reached: its page was not opened |  |
| ····· | `panel:CasesPanel` | panel | components/legal/compliance/panels/CasesPanel.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `panel:ChangesPanel` | panel | components/legal/compliance/panels/ChangesPanel.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `panel:ControlsPanel` | panel | components/legal/compliance/panels/ControlsPanel.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `filter:CostBudget` | filter | components/legal/compliance/panels/CostBudget.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `panel:CostPanel` | panel | components/legal/compliance/panels/CostPanel.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `panel:EvidencePanel` | panel | components/legal/compliance/panels/EvidencePanel.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `panel:HeldPanel` | panel | components/legal/compliance/panels/HeldPanel.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `panel:InvoicePanel` | panel | components/legal/compliance/panels/InvoicePanel.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `form:KnowledgePanel` | form | components/legal/compliance/panels/KnowledgePanel.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `filter:KnowledgePanel` | filter | components/legal/compliance/panels/KnowledgePanel.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `panel:KnowledgePanel` | panel | components/legal/compliance/panels/KnowledgePanel.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `panel:MarketsPanel` | panel | components/legal/compliance/panels/MarketsPanel.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `panel:PartiesPanel` | panel | components/legal/compliance/panels/PartiesPanel.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `panel:RegimePanel` | panel | components/legal/compliance/panels/RegimePanel.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `panel:RegistrationsPanel` | panel | components/legal/compliance/panels/RegistrationsPanel.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `filter:ReportsPanel` | filter | components/legal/compliance/panels/ReportsPanel.vue, on 3 pages, not reached: its page was not opened |  |
| ····· | `panel:ReportsPanel` | panel | components/legal/compliance/panels/ReportsPanel.vue, on 3 pages, not reached: its page was not opened |  |
| ····· | `panel:ScreeningPanel` | panel | components/legal/compliance/panels/ScreeningPanel.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `panel:WorkflowsPanel` | panel | components/legal/compliance/panels/WorkflowsPanel.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `filter:DocumentFields` | filter | components/legal/documents/DocumentFields.vue, on 2 pages |  |
| ····· | `filter:BookPicker` | filter | components/legal/filings/BookPicker.vue, on 8 pages, not reached: no press led to it |  |
| ····· | `filter:ActRegister` | filter | components/legal/governance/ActRegister.vue, on 2 pages |  |
| ····· | `steps:PathSteps` | steps | components/legal/law/PathSteps.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `filter:PortalFrame` | filter | components/legal/portal/PortalFrame.vue, on 9 pages, not reached: its page was not opened |  |
| ····· | `filter:ComplianceModulePage` | filter | pages/legal/ComplianceModulePage.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `file:ComplianceReport.exportAcross` | file | `/api/v1/legal/compliance-reports/exports` |  |
| ····· | `file:CustomReport.export` | file | `/api/v1/legal/custom-reports/{report}/export` |  |
| ····· | `file:BooksAudit.export` | file | `/api/v1/legal/entities/{entity}/books-audit/export` |  |
| ····· | `file:EntityStatements.export` | file | `/api/v1/legal/entities/{entity}/books/statements/{statement}/export` |  |
| ····· | `file:ComplianceReport.export` | file | `/api/v1/legal/entities/{entity}/compliance-reports/exports` |  |
| ····· | `file:LegalCorrespondence.evidence` | file | `/api/v1/legal/entities/{entity}/correspondence/{correspondence}/evidence/{document}/download` |  |
| ····· | `file:LegalDocument.download` | file | `/api/v1/legal/entities/{entity}/documents/{document}/download` |  |
| ····· | `file:LegalTransferPricing.export` | file | `/api/v1/legal/entities/{entity}/transfer-pricing/{workpaper}/export` |  |
| ····· | `file:FilingDocument.download` | file | `/api/v1/legal/filings/documents/{document}/download` |  |
| ····· | `file:PackVersion.file` | file | `/api/v1/legal/packs/{pack}/versions/{version}/file` |  |
| ····· | `file:AdviserPortal.download` | file | `/api/v1/legal/portal/entities/{entity}/documents/{document}/download` |  |
| ····· | `file:AdviserAssigned.report` | file | `/api/v1/legal/portal/entities/{entity}/reports/{report}/file` |  |
| ····· | `file:AdviserPortal.reviewFile` | file | `/api/v1/legal/portal/entities/{entity}/reviews/{review}/file` |  |
| ····· | `file:AdviserAssigned.take` | file | `/api/v1/legal/portal/entities/{entity}/rooms/{room}/documents/{paper}/copy` |  |
| ····· | `file:LegalTaxWorking.workpaper` | file | `/api/v1/legal/tax-workings/{working}/workpaper` |  |

## Strategy (152 lines, 266 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| ····· | `web:strategy.site` | T5 Record | `/strategy/sources/sites/:host`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:strategy.fetch.site.change`*, `dialog:exclude`* | dialog | in it | |
| ····· | `web:strategy.readPage` | T5 Record | `/strategy/sources/pages/:page`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:strategy.run` | T5 Record | `/strategy/research/runs/:run`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:strategy.portfolioRecord` | T5 Record | `/strategy/portfolio/records/:record`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `part:strategy/group/CollaborationRecord`*, `part:strategy/group/ComparisonRecord`*, `part:strategy/group/RecordVersions`*, `part:strategy/group/ScenarioRecord`* | part | in it | |
| ····· | `web:strategy.request` | T5 Record | `/strategy/decisions/requests/:request`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:strategy.portfolioCompare` | T10 Comparison | `/strategy/portfolio/compare` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `filter:PerformanceBeside`, `filter:ComparePage@ComparePage` | filter | in it | |
| | `part:strategy/group/AheadBeside`, `part:strategy/group/RegionsBeside`, `part:strategy/group/ReportsOfTheGroup` | part | in it | |
| ····· | `web:strategy.portfolioCapital` | T3 Register | `/strategy/portfolio/capital` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:strategy.portfolioRecords` | T3 Register | `/strategy/portfolio/records` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:strategy.brand` | T5 Record | `/strategy/brands/:brand`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:strategy.find` | T5 Record | `/strategy/finds/:find`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:strategy.look.find.sameTitle`*, `dialog:strategy.look.find.correctTitle`* | dialog | in it | |
| | `part:strategy/look/FoundClaims`* | part | in it | |
| ····· | `web:strategy.watchlist` | T5 Record | `/strategy/watchlists/:watchlist`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:strategy.look.watch.changeList`*, `dialog:strategy.look.watch.add`* | dialog | in it | |
| ····· | `web:strategy.watched` | T5 Record | `/strategy/watched/:item`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:strategy.look.item.change` | dialog | in it | |
| | `part:strategy/look/ValueBeside`* | part | in it | |
| ····· | `web:strategy.presenceSite` | T5 Record | `/strategy/presence/:site`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `filter:SitePages`* | filter | in it | |
| | `part:strategy/presence/FindingRecord`*, `part:strategy/presence/SiteBeside`*, `part:strategy/presence/SiteStanding`* | part | in it | |
| ····· | `web:strategy.rival` | T5 Record | `/strategy/competitors/:party`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:CompetitorPage.tab`* | tabs | in it | |
| | `dialog:strategy.rivals.item.enterPrice`*, `dialog:strategy.rivals.item.match`*, `dialog:strategy.rivals.items.add`*, `dialog:strategy.rivals.overview.changeKind`*, `dialog:strategy.rivals.overview.changeTerms`*, `dialog:strategy.rivals.read.add`*, `dialog:strategy.rivals.seen.add`* | dialog | in it | |
| | `part:strategy/rivals/RivalItem`*, `part:strategy/rivals/RivalItems`*, `part:strategy/rivals/RivalOverview`*, `part:strategy/rivals/RivalPages`*, `part:strategy/rivals/RivalSightings`*, `part:strategy/rivals/RivalStanding`* | part | in it | |
| ····· | `web:strategy.entry` | T5 Record | `/strategy/expansion/:entry`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:strategy.markets.entry.giveTitle`* | dialog | in it | |
| | `part:strategy/markets/EntryAsks`*, `part:strategy/markets/EntryPaper`* | part | in it | |
| ····· | `web:strategy.market` | T5 Record | `/strategy/markets/:market`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `filter:MarketSeries`*, `filter:MarketWords`* | filter | in it | |
| | `part:strategy/markets/MarketNumbers`*, `part:strategy/markets/MarketOffers`*, `part:strategy/markets/OfferStock`* | part | in it | |
| ····· | `web:strategy.partner` | T5 Record | `/strategy/partners/:party`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:strategy.opportunity` | T5 Record | `/strategy/pipeline/:opportunity`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:OpportunityPage.tab`* | tabs | in it | |
| | `part:strategy/chances/ChanceBasis`*, `part:strategy/chances/ChanceHistory`*, `part:strategy/chances/ChancePapers`*, `part:strategy/chances/ChancePicture`*, `part:strategy/chances/ChanceStanding`*, `part:strategy/chances/ChanceWaits`*, `part:strategy/chances/ChanceWork`* | part | in it | |
| ····· | `web:strategy.paper` | T6 Paper | `/strategy/papers/:paper`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:PaperMoney.way.key`* | tabs | in it | |
| | `dialog:strategy.chances.paper.leaveOut`* | question | in it | |
| | `part:strategy/chances/PaperMoney`*, `part:strategy/chances/PaperOutcome`*, `part:strategy/chances/PaperVersions`*, `part:strategy/chances/PaperWays`*, `part:strategy/chances/PaperWork`*, `part:strategy/chances/PaperWriting`* | part | in it | |
| ····· | `web:strategy.guardian` | T5 Record | `/strategy/guardians/:guardian([a-z]+)`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:strategy.guard.guardian.settings`*, `dialog:strategy.guard.guardian.limits`* | dialog | in it | |
| | `part:strategy/guard/GuardianHistory`*, `part:strategy/guard/GuardianLearned`*, `part:strategy/guard/GuardianQuestions`* | part | in it | |
| ····· | `web:strategy.incident` | T5 Record | `/strategy/incidents/:incident`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:strategy.guard.ways.chooseTitle` | dialog | in it | |
| | `part:strategy/HangsOnPlans`*, `part:strategy/guard/IncidentCourse`*, `part:strategy/guard/IncidentFacts`*, `part:strategy/guard/IncidentFindings`*, `part:strategy/guard/IncidentHistory`*, `part:strategy/guard/IncidentParts`*, `part:strategy/guard/IncidentWays`*, `part:strategy/guard/IncidentWhy`*, `part:strategy/guard/RemedyResult`*, `part:strategy/guard/RemedyWork`* | part | in it | |
| ····· | `web:strategy.plan` | T5 Record | `/strategy/plans/:plan`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:PlanPage.tab`* | tabs | in it | |
| | `part:strategy/StepMatrix`* | table | in it | |
| | `part:strategy/plans/DifferenceLines`*, `part:strategy/plans/PlanDoubts`*, `part:strategy/plans/PlanFrame`*, `part:strategy/plans/PlanGoals`*, `part:strategy/plans/PlanLinks`*, `part:strategy/plans/PlanReviews`*, `part:strategy/plans/PlanTop`*, `part:strategy/plans/PlanVersions`*, `part:strategy/plans/PlanWork`* | part | in it | |
| ····· | `web:strategy.analysis` | T5 Record | `/strategy/analyses/:analysis`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `part:strategy/plans/CapitalOptions`*, `part:strategy/plans/MarketFields`*, `part:strategy/plans/PlaceMap`*, `part:strategy/plans/PlacedPoints`*, `part:strategy/plans/PointList`*, `part:strategy/plans/ScenarioCases`* | part | in it | |
| ····· | `web:strategy.capitalOption` | T5 Record | `/strategy/capital-options/:option`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:strategy.boardSession` | T5 Record | `/strategy/war-room/:session`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:SessionPage.tab`* | tabs | in it | |
| | `part:strategy/board/BoardAnswer`*, `part:strategy/board/BoardFacts`*, `part:strategy/board/BoardMarks`*, `part:strategy/board/BoardOpenPoints`*, `part:strategy/board/BoardTurns`*, `part:strategy/board/BoardVoices`*, `part:strategy/board/BoardWords`* | part | in it | |
| | `part:strategy/board/BoardMatrix`* | table | in it | |
| ····· | `web:strategy.decision` | T5 Record | `/strategy/decisions/:decision`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:DecisionPage.tab`* | tabs | in it | |
| | `filter:DecisionVersions`* | filter | in it | |
| | `part:strategy/board/DecisionHearings`*, `part:strategy/board/DecisionHistory`*, `part:strategy/board/DecisionStanding`*, `part:strategy/board/DecisionWork`*, `part:strategy/board/HearingInShort`*, `part:strategy/board/OutcomeFacts`*, `part:strategy/board/VersionDifferences`* | part | in it | |
| ····· | `web:strategy.brief` | T6 Paper | `/strategy/briefings/:brief`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:strategy.settings` | T9 Settings | `/strategy/settings` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:strategy.sources` | T3 Register | `/strategy/sources` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:strategy.fetch.lists.add`, `dialog:strategy.fetch.lists.removeOne`, `dialog:strategy.fetch.sites.close`*, `dialog:strategy.fetch.ways.*.name`* | dialog | in it | |
| | `part:strategy/fetch/PublicLists`, `part:strategy/fetch/ReadSites`, `part:strategy/fetch/WaysToTheWeb` | part | in it | |
| ····· | `web:strategy.budget` | T3 Register | `/strategy/budget` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:strategy.spend.everybody.limits`, `dialog:strategy.spend.still.pauseAll`, `dialog:strategy.spend.everybody.formTitle`, `dialog:EveryCompany`*, `dialog:strategy.spend.advice.acceptTitle`*, `dialog:strategy.spend.budgets.*`*, `dialog:strategy.spend.budgets.*Title`*, `dialog:strategy.spend.still.pauseTitle` | dialog | in it | |
| | `part:strategy/spend/BudgetRow`, `part:strategy/spend/CompaniesBeside`*, `part:strategy/spend/EveryCompany`*, `part:strategy/spend/ModelAdvice`, `part:strategy/spend/ResearchBudgets`, `part:strategy/spend/ResearchUse`, `part:strategy/spend/StandsStill` | part | in it | |
| ····· | `web:strategy.onboarding` | T7 Form and steps | `/strategy/onboarding` | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| | `panel:QuestionPanel` | panel | in it | |
| | `filter:OnboardingPage` | filter | in it | |
| | `part:strategy/know/AskTheBooks`, `part:strategy/know/ProposalList` | part | in it | |
| ····· | `web:strategy.knowledge` | T3 Register | `/strategy/knowledge` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:ImportRecord.state`*, `tabs:KnowledgePage.tab` | tabs | in it | |
| | `dialog:strategy.know.imports.bringTitle`, `dialog:strategy.parts.evidence.openOf@ConflictPairs`, `dialog:strategy.know.fact.askTitle`, `dialog:strategy.know.versions.makeTitle` | dialog | in it | |
| | `filter:FactTable`, `filter:VersionRecord`* | filter | in it | |
| | `form:ImportRecord`* | form | in it | |
| | `part:strategy/StatementList`, `part:strategy/know/ConflictPairs`*, `part:strategy/know/DifferenceList`, `part:strategy/know/FactRecord`, `part:strategy/know/PaperRecord`*, `part:strategy/know/ProfileStanding`, `part:strategy/know/ProfileVersions`, `part:strategy/know/SectionStatements` | part | in it | |
| | `part:strategy/know/BroughtTables`, `part:strategy/know/FactTable` | table | in it | |
| ····· | `web:strategy.assets` | T3 Register | `/strategy/assets` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `filter:AssetList` | filter | in it | |
| | `part:strategy/know/AssetRecord` | part | in it | |
| ····· | `web:strategy.brands` | T3 Register | `/strategy/brands` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:BrandsPage.tab` | tabs | in it | |
| | `filter:BrandList`, `filter:OfferList` | filter | in it | |
| | `part:strategy/know/OfferRecord`* | part | in it | |
| ····· | `web:strategy.coverage` | T3 Register | `/strategy/coverage` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `filter:CoveragePage` | filter | in it | |
| ····· | `web:strategy.research` | T3 Register | `/strategy/research` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:strategy.board.report.title` | dialog | in it | |
| | `filter:ResearchPage` | filter | in it | |
| | `part:strategy/board/ResearchReport`*, `part:strategy/look/ResearchAsk`*, `part:strategy/look/ResearchPlanned`*, `part:strategy/look/SearchesThatLeft` | part | in it | |
| ····· | `web:strategy.finds` | T4 Work queue | `/strategy/finds` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:FindsPage.filters.strength` | tabs | in it | |
| | `filter:FindsPage` | filter | in it | |
| ····· | `web:strategy.exclusions` | T3 Register | `/strategy/exclusions` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:strategy.look.exclusions.add` | dialog | in it | |
| ····· | `web:strategy.watchlists` | T3 Register | `/strategy/watchlists` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:strategy.look.watch.newList` | dialog | in it | |
| ····· | `web:strategy.presence` | T3 Register | `/strategy/presence` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:strategy.channels` | T3 Register | `/strategy/channels` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:strategy.presence.channels.bringTitle`* | dialog | in it | |
| | `part:strategy/presence/ChannelBeside`*, `part:strategy/presence/ChannelPosts`*, `part:strategy/presence/ChannelRecord`*, `part:strategy/presence/ChannelStatistics`*, `part:strategy/presence/ChannelVoices`* | part | in it | |
| ····· | `web:strategy.reputation` | T2 Analysis | `/strategy/reputation` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:strategy.presence.mentions.addTitle` | dialog | in it | |
| | `part:strategy/presence/MentionList`*, `part:strategy/presence/MentionRecord`* | part | in it | |
| ····· | `web:strategy.brandScore` | T2 Analysis | `/strategy/brand-score` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:BrandScorePage.days` | tabs | in it | |
| | `part:strategy/presence/ScoreCourse`, `part:strategy/presence/ScoreParts` | part | in it | |
| ····· | `web:strategy.presenceAdvice` | T3 Register | `/strategy/presence-advice` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:strategy.presence.advice.edit`*, `dialog:strategy.presence.advice.word`*, `dialog:strategy.presence.advice.giveTitle`* | dialog | in it | |
| | `steps:AdviceRecord`* | steps | in it | |
| | `part:strategy/presence/AdviceDraft`*, `part:strategy/presence/AdviceList` | part | in it | |
| ····· | `web:strategy.rivals` | T3 Register | `/strategy/competitors` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:CompetitorsPage.filters.state` | tabs | in it | |
| | `dialog:strategy.rivals.directory.name` | dialog | in it | |
| ····· | `web:strategy.rivalsCompare` | T10 Comparison | `/strategy/comparisons` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:ComparisonsPage.view`, `tabs:ComparisonsPage.asked.price` | tabs | in it | |
| | `filter:MatchList` | filter | in it | |
| | `part:strategy/rivals/CompareCell`, `part:strategy/rivals/OfferBeside`*, `part:strategy/rivals/OursCell` | part | in it | |
| ····· | `web:strategy.rivalsChanges` | T3 Register | `/strategy/changes` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:ChangesPage.view` | tabs | in it | |
| | `dialog:ResponseChoices.actsOn@ResponseChoices`*, `dialog:ResponseChoices.actsOn@ResponseChoices~2`* | dialog | in it | |
| | `filter:ResponseList` | filter | in it | |
| | `part:strategy/rivals/EffectFigures`*, `part:strategy/rivals/EffectRecord`*, `part:strategy/rivals/ResponseChoices`*, `part:strategy/rivals/ResponseRecord`* | part | in it | |
| ····· | `web:strategy.expansion` | T3 Register | `/strategy/expansion` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:strategy.markets.expansion.choose` | dialog | in it | |
| | `part:strategy/markets/MarketRanking`, `part:strategy/markets/RawBeside` | part | in it | |
| ····· | `web:strategy.markets` | T3 Register | `/strategy/markets` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:strategy.markets.market.setAsideTitle` | dialog | in it | |
| ····· | `web:strategy.gaps` | T3 Register | `/strategy/gaps` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `part:strategy/markets/GapRecord`* | part | in it | |
| ····· | `web:strategy.partners` | T3 Register | `/strategy/partners` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:strategy.opportunities` | T3 Register | `/strategy/pipeline` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:PipelinePage.view` | tabs | in it | |
| | `filter:ChanceFilters` | filter | in it | |
| | `part:strategy/chances/ChanceBoard`, `part:strategy/chances/ChanceCard`, `part:strategy/chances/ChanceLessons`*, `part:strategy/chances/ChanceList`, `part:strategy/chances/ChanceLook` | part | in it | |
| ····· | `web:strategy.papers` | T6 Paper | `/strategy/papers` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:PapersPage.filters.state` | tabs | in it | |
| ····· | `web:strategy.guard` | T3 Register | `/strategy/guardians` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:strategy.incidents` | T4 Work queue | `/strategy/incidents` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `filter:IncidentsPage` | filter | in it | |
| ····· | `web:strategy.forecasts` | T3 Register | `/strategy/forecasts` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:strategy.remedies` | T3 Register | `/strategy/remediation` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `filter:RemediesPage` | filter | in it | |
| ····· | `web:strategy.health` | T3 Register | `/strategy/health` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:strategy.plans` | T3 Register | `/strategy/plans` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:strategy.plans.list.compareTitle` | dialog | in it | |
| | `part:strategy/plans/PlanRows`, `part:strategy/plans/PlansCompared`* | part | in it | |
| ····· | `web:strategy.objectives` | T3 Register | `/strategy/objectives` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:strategy.initiatives` | T3 Register | `/strategy/initiatives` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:InitiativesPage.which` | tabs | in it | |
| ····· | `web:strategy.analyses` | T3 Register | `/strategy/analyses` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:strategy.capitalOptions` | T3 Register | `/strategy/capital-options` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:strategy.portfolio` | T2 Analysis | `/strategy/portfolio` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:strategy.group.portfolio.fileTitle` | dialog | in it | |
| | `part:strategy/group/CommonGround`, `part:strategy/group/CompaniesBeside`, `part:strategy/group/FactCell`, `part:strategy/group/WhatPlanningLacks` | part | in it | |
| ····· | `web:strategy.warRoom` | T4 Work queue | `/strategy/war-room` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:strategy.decisions` | T4 Work queue | `/strategy/decisions` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:DecisionsPage.view` | tabs | in it | |
| | `dialog:strategy.board.inbox.putOff`, `dialog:strategy.board.inbox.bring` | dialog | in it | |
| | `dialog:strategy.board.inbox.acts.*`*, `dialog:BoardInbox.doIt`* | question | in it | |
| | `filter:DecisionList`, `filter:RequestList` | filter | in it | |
| | `part:strategy/board/BoardInbox` | part | in it | |
| ····· | `web:strategy.accountability` | T4 Work queue | `/strategy/accountability` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:strategy.board.calibration.take`* | dialog | in it | |
| | `part:strategy/board/CalibrationRows`* | part | in it | |
| ····· | `web:strategy.briefing` | T6 Paper | `/strategy/briefing` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:BriefingPage.show`* | tabs | in it | |
| | `filter:BriefRhythms` | filter | in it | |
| | `part:strategy/office/BriefingSettings`, `part:strategy/office/GraveEvents`, `part:strategy/office/TodaysBrief` | part | in it | |
| ····· | `web:strategy.office` | T3 Register | `/strategy/office` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:strategy.office.office.addReport` | dialog | in it | |
| | `form:OfficePage` | form | in it | |
| | `part:strategy/office/MeetingAnswers`, `part:strategy/office/MeetingReports`, `part:strategy/office/MeetingRoom`, `part:strategy/office/MeetingTalk` | part | in it | |
| ····· | `web:strategy.briefings` | T6 Paper | `/strategy/briefings` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `filter:BriefingsPage` | filter | in it | |
| | `part:strategy/office/SentToMe` | part | in it | |
| ····· | `web:strategy.workspace` | T4 Work queue | `/strategy/workspace`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:strategy.officer` | T11 Conversation | `/strategy/officer` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:strategy.cso.officer.mandate.write`* | dialog | in it | |
| | `part:strategy/officer/MandateWaiting`, `part:strategy/officer/OfficerDay`, `part:strategy/officer/OfficerDays`*, `part:strategy/officer/OfficerLists`, `part:strategy/officer/OfficerMandate`, `part:strategy/officer/OfficerStands`, `part:strategy/officer/WorkLines` | part | in it | |
| ····· | `web:strategy.tower` | T1 Command view | `/strategy`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:TowerPage.days`* | tabs | in it | |
| | `part:strategy/TowerCard`*, `part:strategy/office/CompanyTower`*, `part:strategy/office/GroupTower`* | part | in it | |
| ····· | `tabs:LaidOptions.by` | tabs | components/strategy/group/LaidOptions.vue, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:DecisionBar.press` | dialog | components/strategy/DecisionBar.vue, on 32 pages, not reached: it is called by a name the source does not say |  |
| ····· | `dialog:strategy.parts.evidence.openOf@EvidenceDialog` | dialog | components/strategy/EvidenceDialog.vue, on 13 pages |  |
| ····· | `dialog:strategy.parts.lawLink.noteTitle` | dialog | components/strategy/LawLink.vue, on 3 pages, not reached: no press led to it |  |
| ····· | `dialog:strategy.parts.lawLink.away` | question | components/strategy/LawLink.vue, on 3 pages, not reached: no press led to it |  |
| ····· | `dialog:LessonRows.review` | dialog | components/strategy/board/LessonRows.vue, on 2 pages, not reached: it is called by a name the source does not say |  |
| ····· | `dialog:strategy.know.papers.bringTitle` | dialog | components/strategy/know/BroughtPapers.vue, on 2 pages |  |
| ····· | `dialog:strategy.office.write.title` | dialog | components/strategy/office/WriteBrief.vue, on 3 pages |  |
| ····· | `dialog:strategy.plans.points.form.openTitle` | dialog | composables/useAnalysisForms.js, on 2 pages |  |
| ····· | `dialog:strategy.plans.points.form.changeTitle` | dialog | composables/useAnalysisForms.js, on 2 pages |  |
| ····· | `dialog:strategy.board.form.begin` | dialog | composables/useBoardForms.js, on 4 pages |  |
| ····· | `dialog:strategy.board.form.change` | dialog | composables/useBoardForms.js, on 4 pages, not reached: its page has more to press than one visit presses |  |
| ····· | `dialog:strategy.board.form.wording` | dialog | composables/useBoardForms.js, on 4 pages, not reached: its page has more to press than one visit presses |  |
| ····· | `dialog:strategy.board.form.optionChange` | dialog | composables/useBoardForms.js, on 4 pages, not reached: its page has more to press than one visit presses |  |
| ····· | `dialog:strategy.board.form.money` | dialog | composables/useBoardForms.js, on 4 pages, not reached: its page has more to press than one visit presses |  |
| ····· | `dialog:strategy.board.form.drop` | question | composables/useBoardForms.js, on 4 pages, not reached: its page has more to press than one visit presses |  |
| ····· | `dialog:strategy.board.form.assumptions` | dialog | composables/useBoardForms.js, on 4 pages, not reached: its page has more to press than one visit presses |  |
| ····· | `dialog:strategy.board.form.weights` | dialog | composables/useBoardForms.js, on 4 pages, not reached: its page has more to press than one visit presses |  |
| ····· | `dialog:strategy.board.form.choice` | dialog | composables/useBoardForms.js, on 4 pages, not reached: its page has more to press than one visit presses |  |
| ····· | `dialog:strategy.board.form.task` | dialog | composables/useBoardForms.js, on 4 pages, not reached: its page has more to press than one visit presses |  |
| ····· | `dialog:strategy.board.form.outcome@useBoardForms` | dialog | composables/useBoardForms.js, on 4 pages, not reached: its page has more to press than one visit presses |  |
| ····· | `dialog:strategy.board.form.outcome@useBoardForms~2` | question | composables/useBoardForms.js, on 4 pages, not reached: its page has more to press than one visit presses |  |
| ····· | `dialog:strategy.board.form.lesson` | dialog | composables/useBoardForms.js, on 4 pages |  |
| ····· | `dialog:strategy.office.acts.followUpTitle` | dialog | composables/useBriefWork.js, on 3 pages |  |
| ····· | `dialog:strategy.group.form.changeTitle` | dialog | composables/useCapitalForms.js, on 2 pages |  |
| ····· | `dialog:strategy.chances.form.begin` | dialog | composables/useChanceForms.js, on 3 pages |  |
| ····· | `dialog:strategy.chances.form.plan` | dialog | composables/useChanceForms.js, on 3 pages, not reached: no press led to it |  |
| ····· | `dialog:strategy.chances.form.sayMoney` | dialog | composables/useChanceForms.js, on 3 pages, not reached: no press led to it |  |
| ····· | `dialog:strategy.chances.form.evidence` | dialog | composables/useChanceForms.js, on 3 pages, not reached: no press led to it |  |
| ····· | `dialog:strategy.chances.form.task` | dialog | composables/useChanceForms.js, on 3 pages, not reached: no press led to it |  |
| ····· | `dialog:strategy.chances.form.join` | dialog | composables/useChanceForms.js, on 3 pages, not reached: no press led to it |  |
| ····· | `dialog:strategy.chances.form.countedNote` | dialog | composables/useChanceForms.js, on 3 pages, not reached: no press led to it |  |
| ····· | `dialog:strategy.chances.form.outcome` | dialog | composables/useChanceForms.js, on 3 pages, not reached: no press led to it |  |
| ····· | `dialog:strategy.group.write.changeTitle` | dialog | composables/useGroupForms.js, on 4 pages |  |
| ····· | `dialog:strategy.group.write.orderTitle` | dialog | composables/useGroupForms.js, on 4 pages |  |
| ····· | `dialog:strategy.group.write.tieTitle` | dialog | composables/useGroupForms.js, on 4 pages, not reached: no press led to it |  |
| ····· | `dialog:strategy.group.write.untieTitle` | dialog | composables/useGroupForms.js, on 4 pages, not reached: no press led to it |  |
| ····· | `dialog:strategy.markets.form.nameMarket` | dialog | composables/useMarketForms.js, on 7 pages |  |
| ····· | `dialog:strategy.markets.form.changeMarket` | dialog | composables/useMarketForms.js, on 7 pages, not reached: no press led to it |  |
| ····· | `dialog:strategy.markets.form.replaceFact` | dialog | composables/useMarketForms.js, on 7 pages, not reached: no press led to it |  |
| ····· | `dialog:strategy.markets.form.tryPrices` | dialog | composables/useMarketForms.js, on 7 pages, not reached: no press led to it |  |
| ····· | `dialog:strategy.markets.form.enterGap` | dialog | composables/useMarketForms.js, on 7 pages |  |
| ····· | `dialog:strategy.markets.form.namePartner` | dialog | composables/useMarketForms.js, on 7 pages |  |
| ····· | `dialog:strategy.markets.form.describePartner` | dialog | composables/useMarketForms.js, on 7 pages, not reached: no press led to it |  |
| ····· | `dialog:useMarketForms.answerCheck` | dialog | composables/useMarketForms.js, on 7 pages, not reached: it is called by a name the source does not say |  |
| ····· | `dialog:strategy.markets.form.reviseEntry` | dialog | composables/useMarketForms.js, on 7 pages |  |
| ····· | `dialog:strategy.markets.form.tryPlan` | dialog | composables/useMarketForms.js, on 7 pages, not reached: no press led to it |  |
| ····· | `dialog:strategy.chances.write.first` | dialog | composables/usePaperForms.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:strategy.plans.form.dropTitle` | question | composables/usePlanForms.js, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:strategy.plans.form.beginTitle` | dialog | composables/usePlanForms.js, on 2 pages |  |
| ····· | `dialog:strategy.plans.form.questionTitle` | dialog | composables/usePlanForms.js, on 2 pages |  |
| ····· | `dialog:strategy.plans.form.frameTitle` | dialog | composables/usePlanForms.js, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:strategy.plans.form.themesTitle` | dialog | composables/usePlanForms.js, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:strategy.plans.form.objectiveChange` | dialog | composables/usePlanForms.js, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:strategy.plans.form.resultChange` | dialog | composables/usePlanForms.js, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:strategy.plans.form.workChange` | dialog | composables/usePlanForms.js, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:strategy.plans.form.projectTitle` | dialog | composables/usePlanForms.js, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:strategy.plans.form.assumptionChange` | dialog | composables/usePlanForms.js, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:strategy.plans.form.riskChange` | dialog | composables/usePlanForms.js, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:strategy.plans.form.stepTitle` | dialog | composables/usePlanForms.js, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:strategy.plans.form.countTitle` | dialog | composables/usePlanForms.js, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:strategy.plans.form.taskTitle` | dialog | composables/usePlanForms.js, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:strategy.plans.form.linkTitle` | dialog | composables/usePlanForms.js, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:useRegisterForms.changing` | dialog | composables/useRegisterForms.js, on 4 pages, not reached: it is called by a name the source does not say |  |
| ····· | `dialog:strategy.know.form.addBrand` | dialog | composables/useRegisterForms.js, on 4 pages |  |
| ····· | `dialog:strategy.know.form.addOffer` | dialog | composables/useRegisterForms.js, on 4 pages |  |
| ····· | `dialog:strategy.know.form.changePrice` | dialog | composables/useRegisterForms.js, on 4 pages, not reached: no press led to it |  |
| ····· | `dialog:strategy.know.form.addAsset` | dialog | composables/useRegisterForms.js, on 4 pages |  |
| ····· | `dialog:strategy.know.form.giveRole` | dialog | composables/useRegisterForms.js, on 4 pages, not reached: no press led to it |  |
| ····· | `dialog:strategy.know.form.changeRole` | dialog | composables/useRegisterForms.js, on 4 pages, not reached: no press led to it |  |
| ····· | `dialog:strategy.know.form.endRole` | dialog | composables/useRegisterForms.js, on 4 pages, not reached: no press led to it |  |
| ····· | `steps:StageBar` | steps | components/strategy/StageBar.vue, on 4 pages, not reached: no press led to it |  |
| ····· | `filter:PresenceList` | filter | components/strategy/presence/PresenceList.vue, on 5 pages |  |
| ····· | `filter:ChangeList` | filter | components/strategy/rivals/ChangeList.vue, on 2 pages |  |
| ····· | `filter:OutlookList` | filter | components/strategy/rivals/OutlookList.vue, on 2 pages |  |
| ····· | `file:Paper.export` | file | `/api/v1/strategy/companies/{entity}/opportunities/papers/{paper}/versions/{version}/export` |  |
| ····· | `file:Channel.exports` | file | `/api/v1/strategy/companies/{entity}/presence/channels/{place}/exports` |  |
| ····· | `file:Channel.bring` | file | `/api/v1/strategy/companies/{entity}/presence/channels/{place}/exports` |  |
| ····· | `file:Portfolio.export` | file | `/api/v1/strategy/group/export` |  |

## AI workforce and virtual office (289 lines, 0 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| ····· | `web:workforce.studio.preview` | T8 Workbench | `/workforce/studio/versions/:version/preview`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.studio.compare` | T8 Workbench | `/workforce/studio/versions/:version/compare`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.studio.template` | T8 Workbench | `/workforce/studio/templates/:template`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.studio.version` | T8 Workbench | `/workforce/studio/versions/:version`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.academyEmployee` | T5 Record | `/workforce/academy/employees/:deployment`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.trial` | T8 Workbench | `/workforce/academy/trials/:trial`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.material` | T5 Record | `/workforce/academy/materials/:material`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.quality.item` | T5 Record | `/workforce/quality/reviews/:review`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.studio.new` | T8 Workbench | `/workforce/studio/new` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.studio.templates` | T8 Workbench | `/workforce/studio/templates` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.skillReviews` | T3 Register | `/workforce/skills/review` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.materials` | T3 Register | `/workforce/academy/materials` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.exercises` | T3 Register | `/workforce/academy/exercises` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.feedback` | T3 Register | `/workforce/academy/feedback` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.rooms.arrange` | T14 Virtual office | `/workforce/rooms/arrange` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.rooms.versions` | T13 Structure | `/workforce/rooms/versions` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.costs.budgets` | T3 Register | `/workforce/costs/budgets` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.costs.lines` | T3 Register | `/workforce/costs/lines` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.costs.load` | T3 Register | `/workforce/costs/load` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.quality.reviews` | T3 Register | `/workforce/quality/reviews` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.quality.rules` | T3 Register | `/workforce/quality/rules` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.performance.advice` | T3 Register | `/workforce/performance/advice` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.employee.look` | T3 Register | `/workforce/employees/:deployment/look`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.employee` | T5 Record | `/workforce/employees/:deployment`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.person` | T5 Record | `/workforce/people/:person`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.skill` | T5 Record | `/workforce/skills/:skill([a-z_]+)`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.work.item` | T5 Record | `/workforce/work/:order`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.results.item` | T5 Record | `/workforce/results/:result`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.tower.count` | T5 Record | `/workforce/tower/:count([a-z]+\.[a-z_]+)`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.schedules.item` | T12 Calendar and timeline | `/workforce/schedules/:schedule`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.meetings.one` | T11 Conversation | `/workforce/meetings/:meeting`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.messages.one` | T11 Conversation | `/workforce/messages/:message`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.lesson` | T5 Record | `/workforce/lessons/:lesson`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.memoryItem` | T5 Record | `/workforce/memory/:knowledge`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.projects.item` | T5 Record | `/workforce/projects/:project`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.approvals.one` | T5 Record | `/workforce/approvals/:approval`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.performance.item` | T5 Record | `/workforce/performance/:deployment`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.settings` | T9 Settings | `/workforce/settings` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.office` | T14 Virtual office | `/workforce/office`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.organisation` | T13 Structure | `/workforce/organisation` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.employees` | T3 Register | `/workforce/employees` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.people` | T3 Register | `/workforce/people` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.mine` | T4 Work queue | `/workforce/my-work` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.studio` | T8 Workbench | `/workforce/studio` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.skills` | T3 Register | `/workforce/skills` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.work` | T4 Work queue | `/workforce/work` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.results` | T3 Register | `/workforce/results` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.tower` | T1 Command view | `/workforce/tower` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.day` | T4 Work queue | `/workforce/day` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.schedules` | T12 Calendar and timeline | `/workforce/schedules` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.health` | T3 Register | `/workforce/health` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.meetings` | T11 Conversation | `/workforce/meetings` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.assistant` | T11 Conversation | `/workforce/assistant` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.messages` | T11 Conversation | `/workforce/messages` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.academy` | T3 Register | `/workforce/academy` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.lessons` | T3 Register | `/workforce/lessons` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.memory` | T3 Register | `/workforce/memory` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.preferences` | T9 Settings | `/workforce/preferences` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.publicKnowledge` | T3 Register | `/workforce/public-knowledge`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.ask` | T11 Conversation | `/workforce/ask`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.projects` | T3 Register | `/workforce/projects`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.rooms` | T13 Structure | `/workforce/rooms`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.look` | T3 Register | `/workforce/my-look` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.costs` | T2 Analysis | `/workforce/costs` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.approvals` | T4 Work queue | `/workforce/approvals` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.governance` | T3 Register | `/workforce/governance` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.emergency` | T4 Work queue | `/workforce/emergency`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.trail` | T12 Calendar and timeline | `/workforce/trail`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.quality` | T2 Analysis | `/workforce/quality`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.performance` | T2 Analysis | `/workforce/performance`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce.models` | T3 Register | `/workforce/models`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:workforce` | T14 Virtual office | `/workforce`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `tabs:CataloguePart.group` | tabs | components/workforce/arrange/CataloguePart.vue, on 2 pages |  |
| ····· | `tabs:HousePlan.floor.id` | tabs | components/workforce/arrange/HousePlan.vue, on 3 pages |  |
| ····· | `tabs:StageBar.as` | tabs | components/workforce/arrange/StageBar.vue, on 2 pages |  |
| ····· | `tabs:StageBar.wide` | tabs | components/workforce/arrange/StageBar.vue, on 2 pages |  |
| ····· | `tabs:Workshop.place.floor` | tabs | components/workforce/arrange/Workshop.vue, on 2 pages |  |
| ····· | `tabs:Workshop.tab` | tabs | components/workforce/arrange/Workshop.vue, on 2 pages |  |
| ····· | `tabs:KeptPart.stand` | tabs | components/workforce/memory/KeptPart.vue, on 2 pages |  |
| ····· | `tabs:StageTools.drawing` | tabs | components/workforce/office/StageTools.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `tabs:ComingPart.days` | tabs | components/workforce/ops/ComingPart.vue, on 2 pages |  |
| ····· | `tabs:ChooseWho.being` | tabs | components/workforce/shared/ChooseWho.vue, on 9 pages |  |
| ····· | `tabs:BeginWith.way` | tabs | components/workforce/studio/BeginWith.vue, on 2 pages |  |
| ····· | `tabs:WritePoint.kind` | tabs | components/workforce/talk/WritePoint.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `tabs:ProjectsPage.isOver` | tabs | pages/workforce/chief/ProjectsPage.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `tabs:MemoryPage.part` | tabs | pages/workforce/memory/MemoryPage.vue, on 2 pages |  |
| ····· | `tabs:PublicKnowledgePage.state` | tabs | pages/workforce/memory/PublicKnowledgePage.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `tabs:HealthPage.whose` | tabs | pages/workforce/ops/HealthPage.vue, on 2 pages, not reached: no press led to it |  |
| ····· | `tabs:SchedulesPage.tab` | tabs | pages/workforce/ops/SchedulesPage.vue, on 2 pages |  |
| ····· | `tabs:TowerPage.view` | tabs | pages/workforce/ops/TowerPage.vue, on 2 pages, not reached: no press led to it |  |
| ····· | `tabs:EmployeePage.tab` | tabs | pages/workforce/people/EmployeePage.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `tabs:MyWorkPage.group.what` | tabs | pages/workforce/people/MyWorkPage.vue, on 2 pages |  |
| ····· | `tabs:OrganisationPage.way` | tabs | pages/workforce/people/OrganisationPage.vue, on 2 pages |  |
| ····· | `tabs:ModelsPage.shown.id` | tabs | pages/workforce/quality/ModelsPage.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `tabs:SkillsPage.filters.stands` | tabs | pages/workforce/skills/SkillsPage.vue, on 2 pages |  |
| ····· | `tabs:StudioPage.at` | tabs | pages/workforce/studio/StudioPage.vue, on 2 pages |  |
| ····· | `tabs:TemplatesPage.which` | tabs | pages/workforce/studio/TemplatesPage.vue, on 2 pages |  |
| ····· | `tabs:MeetingsPage.part` | tabs | pages/workforce/talk/MeetingsPage.vue, on 2 pages |  |
| ····· | `tabs:MessagesPage.box` | tabs | pages/workforce/talk/MessagesPage.vue, on 2 pages |  |
| ····· | `tabs:WorkPage.shown` | tabs | pages/workforce/work/WorkPage.vue, on 2 pages |  |
| ····· | `dialog:workforce.arrange.hand.giveBackTitle@ModesPart` | question | components/workforce/arrange/ModesPart.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:workforce.arrange.publish.title` | dialog | components/workforce/arrange/PublishDialog.vue, on 2 pages, not reached: its page has more to press than one visit presses |  |
| ····· | `dialog:workforce.arrange.sets.rename` | question | components/workforce/arrange/RoomSetsPart.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:workforce.arrange.sets.removeTitle` | question | components/workforce/arrange/RoomSetsPart.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:workforce.arrange.sets.copyTitle` | dialog | components/workforce/arrange/RoomSetsPart.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:workforce.arrange.seats.title` | dialog | components/workforce/arrange/SeatsPart.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:workforce.arrange.workshop.removeTitle` | question | components/workforce/arrange/Workshop.vue, on 2 pages |  |
| ····· | `dialog:workforce.arrange.hand.giveBackTitle@Workshop` | question | components/workforce/arrange/Workshop.vue, on 2 pages, not reached: its page has more to press than one visit presses |  |
| ····· | `dialog:workforce.arrange.workshop.keepTitle` | dialog | components/workforce/arrange/Workshop.vue, on 2 pages, not reached: its page has more to press than one visit presses |  |
| ····· | `dialog:workforce.arrange.workshop.dropTitle` | question | components/workforce/arrange/Workshop.vue, on 2 pages, not reached: its page has more to press than one visit presses |  |
| ····· | `dialog:workforce.cost.division.change` | dialog | components/workforce/cost/DivisionPart.vue, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:workforce.memory.terms.title` | dialog | components/workforce/memory/TermsPart.vue, on 2 pages |  |
| ····· | `dialog:workforce.office.legend.title` | dialog | components/workforce/office/CountsBar.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:workforce.chief.project.older` | dialog | components/workforce/plan/VersionsPart.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:workforce.parts.move.title.*` | dialog | components/workforce/shared/MoveDialog.vue, on 4 pages, not reached: no press led to it |  |
| ····· | `dialog:workforce.parts.rest.title.*` | dialog | components/workforce/shared/RestDialog.vue, on 3 pages, not reached: its page was not opened |  |
| ····· | `dialog:StopDialog` | dialog | components/workforce/shared/StopDialog.vue, on 3 pages, not reached: its page was not opened |  |
| ····· | `dialog:workforce.quality.way.lookTitle` | question | components/workforce/shared/WorkQuality.vue, on 3 pages, not reached: its page was not opened |  |
| ····· | `dialog:workforce.quality.way.outcomeTitle` | dialog | components/workforce/shared/WorkQuality.vue, on 3 pages, not reached: its page was not opened |  |
| ····· | `dialog:workforce.studio.approvers.nameTitle` | dialog | components/workforce/studio/ApproversPart.vue, on 2 pages |  |
| ····· | `dialog:workforce.studio.approvers.endTitle` | question | components/workforce/studio/ApproversPart.vue, on 2 pages |  |
| ····· | `dialog:workforce.studio.new.whose` | dialog | components/workforce/studio/BeginWith.vue, on 2 pages, not reached: its page has more to press than one visit presses |  |
| ····· | `dialog:workforce.studio.department.title` | dialog | components/workforce/studio/OpenDepartment.vue, on 4 pages |  |
| ····· | `dialog:workforce.studio.proposals.asideTitle` | dialog | components/workforce/studio/ProposalsPart.vue, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:workforce.studio.proposals.backTitle` | question | components/workforce/studio/ProposalsPart.vue, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:workforce.talk.call.inviteTitle` | dialog | components/workforce/talk/InviteMore.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:workforce.people.department.addTitle` | dialog | composables/useDepartmentForms.js, on 2 pages |  |
| ····· | `dialog:workforce.people.department.changeTitle` | dialog | composables/useDepartmentForms.js, on 2 pages |  |
| ····· | `dialog:workforce.people.department.closeTitle` | dialog | composables/useDepartmentForms.js, on 2 pages |  |
| ····· | `dialog:workforce.people.department.reopen` | question | composables/useDepartmentForms.js, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:useExerciseActs.describe` | question | composables/useExerciseActs.js, on 3 pages, not reached: it is called by a name the source does not say |  |
| ····· | `dialog:useExerciseActs.box` | question | composables/useExerciseActs.js, on 3 pages, not reached: it is called by a name the source does not say |  |
| ····· | `dialog:workforce.academy.exercises.act.skillTitle` | dialog | composables/useExerciseActs.js, on 3 pages, not reached: no press led to it |  |
| ····· | `dialog:workforce.academy.exercises.act.changeTitle` | question | composables/useExerciseActs.js, on 3 pages |  |
| ····· | `dialog:workforce.academy.exercises.act.approveCurriculumTitle` | question | composables/useExerciseActs.js, on 3 pages |  |
| ····· | `dialog:workforce.academy.exercises.act.endTitle` | dialog | composables/useExerciseActs.js, on 3 pages |  |
| ····· | `dialog:workforce.academy.exercises.act.curriculumTitle` | dialog | composables/useExerciseActs.js, on 3 pages |  |
| ····· | `dialog:workforce.gov.acts.policyTitle` | dialog | composables/useGovernanceActs.js, on 2 pages |  |
| ····· | `dialog:workforce.gov.acts.endTitle` | dialog | composables/useGovernanceActs.js, on 2 pages |  |
| ····· | `dialog:workforce.gov.acts.grantTitle` | dialog | composables/useGovernanceActs.js, on 2 pages |  |
| ····· | `dialog:workforce.gov.acts.withdrawTitle` | question | composables/useGovernanceActs.js, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:workforce.gov.acts.takeBackTitle` | dialog | composables/useGovernanceActs.js, on 2 pages |  |
| ····· | `dialog:workforce.memory.act.addTitle` | dialog | composables/useKnowledgeActs.js, on 3 pages |  |
| ····· | `dialog:workforce.memory.act.approveTitle` | dialog | composables/useKnowledgeActs.js, on 3 pages |  |
| ····· | `dialog:workforce.memory.act.refuseTitle` | dialog | composables/useKnowledgeActs.js, on 3 pages |  |
| ····· | `dialog:workforce.memory.act.correctTitle` | dialog | composables/useKnowledgeActs.js, on 3 pages |  |
| ····· | `dialog:workforce.memory.act.endTitle` | dialog | composables/useKnowledgeActs.js, on 3 pages |  |
| ····· | `dialog:workforce.memory.act.forgetTitle` | dialog | composables/useKnowledgeActs.js, on 3 pages, not reached: no press led to it |  |
| ····· | `dialog:workforce.memory.act.holdTitle` | dialog | composables/useKnowledgeActs.js, on 3 pages, not reached: no press led to it |  |
| ····· | `dialog:workforce.memory.act.releaseTitle` | question | composables/useKnowledgeActs.js, on 3 pages, not reached: no press led to it |  |
| ····· | `dialog:workforce.academy.lessons.act.change` | dialog | composables/useLessonActs.js, on 3 pages |  |
| ····· | `dialog:workforce.academy.lessons.act.reviewTitle` | dialog | composables/useLessonActs.js, on 3 pages, not reached: no press led to it |  |
| ····· | `dialog:workforce.academy.lessons.act.proposeTitle` | dialog | composables/useLessonActs.js, on 3 pages, not reached: no press led to it |  |
| ····· | `dialog:workforce.academy.lessons.act.endTitle` | dialog | composables/useLessonActs.js, on 3 pages, not reached: no press led to it |  |
| ····· | `dialog:workforce.academy.lessons.act.offerTitle` | dialog | composables/useLessonActs.js, on 3 pages, not reached: no press led to it |  |
| ····· | `dialog:useMeetingActs.asks` | question | composables/useMeetingActs.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:workforce.work.acts.redirectTitle` | dialog | composables/useOrderActs.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:workforce.work.acts.reassignTitle` | dialog | composables/useOrderActs.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:workforce.work.acts.finishTitle` | dialog | composables/useOrderActs.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:workforce.work.acts.reopenTitle` | dialog | composables/useOrderActs.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:workforce.work.acts.closeTitle` | question | composables/useOrderActs.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:workforce.work.acts.sendBackTitle` | question | composables/useOrderActs.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:workforce.work.acts.needsTitle` | dialog | composables/useOrderActs.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:workforce.academy.papers.act.replaceTitle` | dialog | composables/usePaperActs.js, on 3 pages, not reached: no press led to it |  |
| ····· | `dialog:workforce.academy.papers.act.readTitle` | dialog | composables/usePaperActs.js, on 3 pages, not reached: no press led to it |  |
| ····· | `dialog:workforce.academy.papers.act.approveTitle` | dialog | composables/usePaperActs.js, on 3 pages |  |
| ····· | `dialog:workforce.academy.papers.act.endTitle` | dialog | composables/usePaperActs.js, on 3 pages |  |
| ····· | `dialog:workforce.people.people.takeInTitle` | dialog | composables/usePeopleActs.js, on 4 pages |  |
| ····· | `dialog:workforce.people.person.change` | dialog | composables/usePeopleActs.js, on 4 pages, not reached: no press led to it |  |
| ····· | `dialog:workforce.people.person.stand` | dialog | composables/usePeopleActs.js, on 4 pages, not reached: no press led to it |  |
| ····· | `dialog:workforce.people.person.leaveTitle` | dialog | composables/usePeopleActs.js, on 4 pages, not reached: no press led to it |  |
| ····· | `dialog:workforce.people.person.handTitle` | dialog | composables/usePeopleActs.js, on 4 pages, not reached: no press led to it |  |
| ····· | `dialog:workforce.people.person.leftOver` | question | composables/usePeopleActs.js, on 4 pages, not reached: no press led to it |  |
| ····· | `dialog:workforce.chief.acts.acceptTitle` | question | composables/useProjectActs.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:workforce.chief.acts.ask_for_yes` | dialog | composables/useProjectActs.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:workforce.chief.acts.refuse` | dialog | composables/useProjectActs.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:workforce.chief.acts.change` | dialog | composables/useProjectActs.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:workforce.chief.acts.without` | dialog | composables/useProjectActs.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:workforce.chief.acts.decide_yes` | dialog | composables/useProjectActs.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:workforce.chief.acts.decide_no` | dialog | composables/useProjectActs.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:workforce.chief.acts.outcome` | dialog | composables/useProjectActs.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:workforce.chief.acts.cancel` | dialog | composables/useProjectActs.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:form.addTitle` | dialog | composables/useScheduleActs.js, on 3 pages, not reached: no press led to it |  |
| ····· | `dialog:fits.takeTitle` | dialog | composables/useScheduleActs.js, on 3 pages, not reached: no press led to it |  |
| ····· | `dialog:form.changeTitle` | dialog | composables/useScheduleActs.js, on 3 pages, not reached: no press led to it |  |
| ····· | `dialog:acts.*Title` | dialog | composables/useScheduleActs.js, on 3 pages, not reached: no press led to it |  |
| ····· | `dialog:form.quietTitle` | dialog | composables/useScheduleActs.js, on 3 pages, not reached: no press led to it |  |
| ····· | `dialog:workforce.skills.acts.putOnOne` | dialog | composables/useSkillActs.js, on 3 pages, not reached: no press led to it |  |
| ····· | `dialog:workforce.skills.acts.turnOffOne` | dialog | composables/useSkillActs.js, on 3 pages |  |
| ····· | `dialog:workforce.people.employee.renameTitle` | dialog | composables/useStaffActs.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:useStudioActs.version` | dialog | composables/useStudioActs.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:workforce.studio.acts.discard.title` | question | composables/useStudioActs.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:workforce.studio.acts.next_version.title` | question | composables/useStudioActs.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:workforce.talk.write.title` | dialog | composables/useTalk.js, on 7 pages |  |
| ····· | `dialog:workforce.people.act.declineTitle` | dialog | composables/useWorkActs.js, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:workforce.people.act.askTitle` | dialog | composables/useWorkActs.js, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:workforce.people.act.answerTitle` | dialog | composables/useWorkActs.js, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:workforce.people.act.attachTitle` | dialog | composables/useWorkActs.js, on 2 pages |  |
| ····· | `dialog:workforce.people.act.outsideTitle` | dialog | composables/useWorkActs.js, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:workforce.people.act.finishTitle` | dialog | composables/useWorkActs.js, on 2 pages |  |
| ····· | `dialog:workforce.people.act.closeTitle` | question | composables/useWorkActs.js, on 2 pages |  |
| ····· | `dialog:workforce.people.act.reassignTitle` | dialog | composables/useWorkActs.js, on 2 pages |  |
| ····· | `dialog:workforce.academy.remarks.act.title` | dialog | pages/workforce/academy/FeedbackPage.vue, on 2 pages |  |
| ····· | `dialog:workforce.academy.exercises.add` | question | pages/workforce/academy/FeedbackPage.vue, on 2 pages |  |
| ····· | `dialog:VersionsPage.backTitle` | dialog | pages/workforce/arrange/VersionsPage.vue, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:workforce.chief.understood.correct` | dialog | pages/workforce/chief/AskPage.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:workforce.cost.budgets.changeTitle` | dialog | pages/workforce/cost/BudgetsPage.vue, on 2 pages |  |
| ····· | `dialog:BudgetsPage.act` | dialog | pages/workforce/cost/BudgetsPage.vue, on 2 pages, not reached: it is called by a name the source does not say |  |
| ····· | `dialog:file.title` | dialog | pages/workforce/cost/CostPage.vue, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:workforce.cost.lines.billTitle` | dialog | pages/workforce/cost/LinesPage.vue, on 2 pages |  |
| ····· | `dialog:ApprovalPage.act` | dialog | pages/workforce/gov/ApprovalPage.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:workforce.gov.emergency.liftTitle` | dialog | pages/workforce/gov/EmergencyPage.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:workforce.gov.emergency.turnOnTitle` | dialog | pages/workforce/gov/EmergencyPage.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:workforce.memory.preferences.changeTitle` | dialog | pages/workforce/memory/PreferencesPage.vue, on 2 pages |  |
| ····· | `dialog:workforce.memory.preferences.removeTitle` | question | pages/workforce/memory/PreferencesPage.vue, on 2 pages |  |
| ····· | `dialog:workforce.memory.common.formTitle` | dialog | pages/workforce/memory/PublicKnowledgePage.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:PublicKnowledgePage.act` | question | pages/workforce/memory/PublicKnowledgePage.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:workforce.quality.review.asideTitle` | dialog | pages/workforce/quality/ReviewPage.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:workforce.quality.rules.changeTitle` | dialog | pages/workforce/quality/RulesPage.vue, on 2 pages |  |
| ····· | `dialog:SettingsPage.turnCenter` | dialog | pages/workforce/shell/SettingsPage.vue, on 2 pages, not reached: it is called by a name the source does not say |  |
| ····· | `dialog:SettingsPage.turn` | dialog | pages/workforce/shell/SettingsPage.vue, on 2 pages, not reached: it is called by a name the source does not say |  |
| ····· | `dialog:workforce.shell.settings.openFor` | question | pages/workforce/shell/SettingsPage.vue, on 2 pages |  |
| ····· | `dialog:workforce.shell.settings.openGroup` | dialog | pages/workforce/shell/SettingsPage.vue, on 2 pages |  |
| ····· | `dialog:workforce.studio.change.title@StudioPage` | dialog | pages/workforce/studio/StudioPage.vue, on 2 pages |  |
| ····· | `dialog:workforce.studio.change.title@StudioPage~2` | question | pages/workforce/studio/StudioPage.vue, on 2 pages |  |
| ····· | `dialog:workforce.studio.templates.rename` | dialog | pages/workforce/studio/TemplatePage.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:workforce.studio.templates.title` | question | pages/workforce/studio/TemplatePage.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:workforce.studio.templates.make` | dialog | pages/workforce/studio/TemplatesPage.vue, on 2 pages |  |
| ····· | `dialog:workforce.work.result.file.title` | dialog | pages/workforce/work/ResultPage.vue, on 2 pages |  |
| ····· | `filter:NarrowBy` | filter | components/workforce/academy/NarrowBy.vue, on 4 pages |  |
| ····· | `filter:BuildingPart` | filter | components/workforce/arrange/BuildingPart.vue, on 2 pages, not reached: its page has more to press than one visit presses |  |
| ····· | `filter:ChosenPanel` | filter | components/workforce/arrange/ChosenPanel.vue, on 2 pages, not reached: its page has more to press than one visit presses |  |
| ····· | `panel:ChosenPanel` | panel | components/workforce/arrange/ChosenPanel.vue, on 2 pages, not reached: its page has more to press than one visit presses |  |
| ····· | `form:LookForm` | form | components/workforce/arrange/LookForm.vue, on 3 pages, not reached: no press led to it |  |
| ····· | `filter:PieceFields` | filter | components/workforce/arrange/PieceFields.vue, on 2 pages, not reached: its page has more to press than one visit presses |  |
| ····· | `filter:RoomFields` | filter | components/workforce/arrange/RoomFields.vue, on 2 pages, not reached: its page has more to press than one visit presses |  |
| ····· | `panel:Workshop` | panel | components/workforce/arrange/Workshop.vue, on 2 pages |  |
| ····· | `filter:MonthPicker` | filter | components/workforce/cost/MonthPicker.vue, on 3 pages |  |
| ····· | `filter:WhereItWent` | filter | components/workforce/cost/WhereItWent.vue, on 2 pages |  |
| ····· | `steps:StepsTaken` | steps | components/workforce/gov/StepsTaken.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `filter:KeptPart` | filter | components/workforce/memory/KeptPart.vue, on 2 pages |  |
| ····· | `filter:KnownPart` | filter | components/workforce/memory/KnownPart.vue, on 2 pages |  |
| ····· | `filter:PreviewPart` | filter | components/workforce/memory/PreviewPart.vue, on 2 pages |  |
| ····· | `form:QuestionForm` | form | components/workforce/memory/QuestionForm.vue, on 2 pages |  |
| ····· | `filter:QuestionForm` | filter | components/workforce/memory/QuestionForm.vue, on 2 pages |  |
| ····· | `filter:ReadsPart` | filter | components/workforce/memory/ReadsPart.vue, on 2 pages |  |
| ····· | `panel:FigurePanel` | panel | components/workforce/office/FigurePanel.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `panel:RoomPanel` | panel | components/workforce/office/RoomPanel.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `steps:StepsOf@StepsOf~2` | steps | components/workforce/office/StepsOf.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `filter:HeardPart` | filter | components/workforce/ops/HeardPart.vue, on 2 pages |  |
| ····· | `form:KeepPart` | form | components/workforce/plan/KeepPart.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `steps:PlanSteps` | steps | components/workforce/plan/PlanSteps.vue, on 3 pages, not reached: its page was not opened |  |
| ····· | `panel:AdviceReasons` | panel | components/workforce/quality/AdviceReasons.vue, on 6 pages, not reached: its page has more to press than one visit presses |  |
| ····· | `filter:MonthsPart` | filter | components/workforce/quality/MonthsPart.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `form:GiveFeedback` | form | components/workforce/shared/GiveFeedback.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `filter:LookChoice` | filter | components/workforce/shared/LookChoice.vue, on 6 pages |  |
| ····· | `panel:TalkWith` | panel | components/workforce/shared/TalkWith.vue, on 3 pages, not reached: no press led to it |  |
| ····· | `filter:LinesEditor` | filter | components/workforce/studio/LinesEditor.vue, on 4 pages, not reached: its page has more to press than one visit presses |  |
| ····· | `filter:RoleChoice` | filter | components/workforce/studio/RoleChoice.vue, on 2 pages |  |
| ····· | `filter:SkillsEditor` | filter | components/workforce/studio/SkillsEditor.vue, on 4 pages, not reached: its page has more to press than one visit presses |  |
| ····· | `form:StepForm@StepForm~2` | form | components/workforce/studio/StepForm.vue, on 4 pages |  |
| ····· | `filter:StepsBoard` | filter | components/workforce/studio/StepsBoard.vue, on 3 pages, not reached: its page was not opened |  |
| ····· | `steps:StepsBoard` | steps | components/workforce/studio/StepsBoard.vue, on 3 pages, not reached: its page was not opened |  |
| ····· | `form:WritePoint` | form | components/workforce/talk/WritePoint.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `form:AnswerForm` | form | components/workforce/work/AnswerForm.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `steps:RunSteps` | steps | components/workforce/work/RunSteps.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `filter:WorkList` | filter | components/workforce/work/WorkList.vue, on 2 pages |  |
| ····· | `panel:AcademyEmployeePage` | panel | pages/workforce/academy/AcademyEmployeePage.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `panel:LessonPage` | panel | pages/workforce/academy/LessonPage.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `form:AskPage` | form | pages/workforce/chief/AskPage.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `filter:ProjectsPage` | filter | pages/workforce/chief/ProjectsPage.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `panel:ApprovalPage` | panel | pages/workforce/gov/ApprovalPage.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `filter:ApprovalsPage@ApprovalsPage~2` | filter | pages/workforce/gov/ApprovalsPage.vue, on 2 pages |  |
| ····· | `filter:TrailPage` | filter | pages/workforce/gov/TrailPage.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `panel:MemoryItemPage` | panel | pages/workforce/memory/MemoryItemPage.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `panel:OfficePage` | panel | pages/workforce/office/OfficePage.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `filter:SchedulesPage` | filter | pages/workforce/ops/SchedulesPage.vue, on 2 pages |  |
| ····· | `filter:EmployeesPage` | filter | pages/workforce/people/EmployeesPage.vue, on 2 pages |  |
| ····· | `filter:EmployeePage` | filter | pages/workforce/quality/EmployeePage.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `filter:PerformancePage` | filter | pages/workforce/quality/PerformancePage.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `filter:ReviewsPage` | filter | pages/workforce/quality/ReviewsPage.vue, on 2 pages |  |
| ····· | `filter:SkillsPage` | filter | pages/workforce/skills/SkillsPage.vue, on 2 pages |  |
| ····· | `filter:ComparePage@ComparePage~2` | filter | pages/workforce/studio/ComparePage.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `panel:NewEmployeePage` | panel | pages/workforce/studio/NewEmployeePage.vue, on 2 pages |  |
| ····· | `panel:TemplatePage` | panel | pages/workforce/studio/TemplatePage.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `panel:VersionPage` | panel | pages/workforce/studio/VersionPage.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `form:AssistantPage@AssistantPage~2` | form | pages/workforce/talk/AssistantPage.vue, on 2 pages |  |
| ····· | `filter:ResultsPage` | filter | pages/workforce/work/ResultsPage.vue, on 2 pages |  |
| ····· | `file:RoomSets.copy` | file | `/api/v1/workforce/offices/{office}/room-sets/{set}/copy` |  |

## Enterprise center (V7) (103 lines, 131 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| ····· | `web:enterprise.improvement.new` | T7 Form and steps | `/enterprise/excellence/improvements/new` | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| ····· | `web:enterprise.procedure.new` | T7 Form and steps | `/enterprise/excellence/procedures/new` | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| ····· | `web:enterprise.connect` | T3 Register | `/enterprise/integrations/accounts/:account/connect`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `steps:ConnectPage`* | steps | in it | |
| ····· | `web:enterprise.procedure.writing` | T7 Form and steps | `/enterprise/excellence/procedures/:procedure/writing`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| ····· | `web:enterprise.improvement` | T5 Record | `/enterprise/excellence/improvements/:improvement`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:enterprise.assure.acts.*`* | question | in it | |
| | `part:enterprise/assure/WorthTable`* | table | in it | |
| ····· | `web:enterprise.connector.writing` | T5 Record | `/enterprise/connectors/writing/:proposal`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:enterprise.builder.try.askTitle`*, `dialog:enterprise.builder.writing.describe`*, `dialog:enterprise.builder.writing.pages`*, `dialog:enterprise.builder.writing.handIn`* | dialog | in it | |
| | `dialog:enterprise.builder.writing.drop`* | question | in it | |
| | `filter:FieldRows`* | filter | in it | |
| | `form:StepForm@StepForm`* | form | in it | |
| | `steps:WritingPage`* | steps | in it | |
| | `part:enterprise/builder/ProposedLines`*, `part:enterprise/builder/TryOut`*, `part:enterprise/builder/WhatWouldChange`* | part | in it | |
| ····· | `web:enterprise.connector.version` | T5 Record | `/enterprise/connectors/written/:version`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:VersionPage.sure`* | question | in it | |
| ····· | `web:enterprise.provider` | T5 Record | `/enterprise/integrations/catalogue/:provider([a-z][a-z0-9_]*)`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:enterprise.account` | T5 Record | `/enterprise/integrations/accounts/:account`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:AccountPage.part`* | tabs | in it | |
| | `dialog:StorageOfAnAccount.decide`*, `dialog:enterprise.center.account.resumeTitle`*, `dialog:enterprise.center.right.takeBackTitle`*, `dialog:enterprise.center.right.allowTitle`*, `dialog:enterprise.center.right.moveTitle`*, `dialog:enterprise.center.right.backTitle`*, `dialog:enterprise.center.account.act.find_sources`*, `dialog:enterprise.center.steps.on`* | question | in it | |
| | `dialog:enterprise.center.right.*Title`*, `dialog:enterprise.center.account.changeTitle`*, `dialog:enterprise.center.account.pauseTitle`*, `dialog:enterprise.center.account.leaveTitle`*, `dialog:enterprise.center.account.retireTitle`*, `dialog:enterprise.center.right.budgetTitle`*, `dialog:enterprise.center.steps.tryIt`*, `dialog:enterprise.center.stops.stopTitle@useConnectedAccountActs` | dialog | in it | |
| | `part:enterprise/connect/RightAndLimits`*, `part:enterprise/connect/StorageOfAnAccount`* | part | in it | |
| ····· | `web:enterprise.source` | T5 Record | `/enterprise/integrations/sources/:source`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:enterprise.plan` | T5 Record | `/enterprise/excellence/plans/:plan`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:enterprise.keep.trialTitle`*, `dialog:enterprise.keep.decideTitle`*, `dialog:enterprise.keep.handTitle`*, `dialog:enterprise.keep.endTitle`* | dialog | in it | |
| | `part:enterprise/keep/PapersOf`* | part | in it | |
| ····· | `web:enterprise.procedure` | T5 Record | `/enterprise/excellence/procedures/:procedure`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:enterprise.keep.aboutTitle`*, `dialog:enterprise.keep.endProcedureTitle`* | dialog | in it | |
| | `part:enterprise/keep/HowFollowed`*, `part:enterprise/keep/WhatItSays`* | part | in it | |
| ····· | `web:enterprise.experiment` | T5 Record | `/enterprise/marketing/experiments/:experiment`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:enterprise.project_plan` | T5 Record | `/enterprise/technology/plans/:plan`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| | `dialog:PlanPage.endTitle`* | question | in it | |
| | `dialog:PlanPage.seenTitle`* | dialog | in it | |
| ····· | `web:enterprise.alert` | T5 Record | `/enterprise/tower/alerts/:alert([a-z][a-z._]*-\d+)`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:enterprise.tower.putOff`, `dialog:enterprise.tower.close`* | dialog | in it | |
| ····· | `web:enterprise.request` | T5 Record | `/enterprise/tower/requests/:request`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:enterprise.conflict` | T5 Record | `/enterprise/questions/conflicts/:conflict`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| | `dialog:enterprise.trust.answerTitle`* | dialog | in it | |
| ····· | `web:enterprise.file` | T5 Record | `/enterprise/integrations/files/:id`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:enterprise.files.file.undoTitle`* | dialog | in it | |
| | `form:FileShape`*, `form:FilePage`* | form | in it | |
| | `filter:FileShape`* | filter | in it | |
| ····· | `web:enterprise.connectors` | T3 Register | `/enterprise/connectors/written` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:enterprise.builder.list.begin` | dialog | in it | |
| ····· | `web:enterprise.catalogue` | T3 Register | `/enterprise/integrations/catalogue` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `filter:CataloguePage` | filter | in it | |
| ····· | `web:enterprise.consent` | T3 Register | `/enterprise/connect/back` | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| ····· | `web:enterprise.hosts` | T13 Structure | `/enterprise/integrations/hosts` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:enterprise.center.hosts.nameTitle` | dialog | in it | |
| | `dialog:enterprise.center.hosts.approveSays`*, `dialog:enterprise.center.hosts.dropTitle` | question | in it | |
| ····· | `web:enterprise.stops` | T4 Work queue | `/enterprise/settings/stops` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:enterprise.center.stops.stopTitle@StopsPage`, `dialog:enterprise.center.stops.goOnTitle`* | dialog | in it | |
| ····· | `web:enterprise.keeping` | T3 Register | `/enterprise/settings/keeping` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:enterprise.center.keeping.changeTitle`, `dialog:enterprise.center.keeping.forgetTitle` | dialog | in it | |
| ····· | `web:enterprise.holders` | T3 Register | `/enterprise/settings/holders` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:enterprise.price_rules` | T3 Register | `/enterprise/commerce/price-rules` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:PriceRulesPage.propose`* | dialog | in it | |
| | `dialog:enterprise.commerce.endTitle`* | question | in it | |
| ····· | `web:enterprise.files` | T3 Register | `/enterprise/integrations/files` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:enterprise.files.shapes.endTitle`* | question | in it | |
| | `dialog:enterprise.files.source.open`, `dialog:enterprise.files.bring.title` | dialog | in it | |
| | `part:enterprise/files/KnownShapes` | part | in it | |
| ····· | `web:enterprise.follows` | T3 Register | `/enterprise/events/follows` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:enterprise.hub.rules.title@FollowsPage` | dialog | in it | |
| | `dialog:enterprise.hub.rules.title@FollowsPage~2` | question | in it | |
| ····· | `web:enterprise.things_we_need` | T4 Work queue | `/enterprise/excellence/hangs-on` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:enterprise.keep.addTitle`, `dialog:enterprise.keep.changeTitle`, `dialog:enterprise.keep.tieTitle`*, `dialog:enterprise.keep.riskTitle`* | dialog | in it | |
| ····· | `web:enterprise.plans` | T3 Register | `/enterprise/excellence/plans` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:enterprise.experiments` | T3 Register | `/enterprise/marketing/experiments` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:enterprise.creative_themes` | T3 Register | `/enterprise/marketing/themes` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:enterprise.marketing.themes.say` | dialog | in it | |
| ····· | `web:enterprise.processes` | T3 Register | `/enterprise/excellence/processes` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `part:enterprise/ops/AgreedVersion`*, `part:enterprise/ops/ProcessTargets`, `part:enterprise/ops/ThoughtRows` | part | in it | |
| ····· | `web:enterprise.supply_rules` | T3 Register | `/enterprise/supply/rules` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:enterprise.supply.store.title`, `dialog:enterprise.supply.bill.title`, `dialog:enterprise.supply.score.title`, `dialog:enterprise.supply.shares.title`, `dialog:enterprise.supply.shares.shareTitle`*, `dialog:enterprise.supply.look.title`* | dialog | in it | |
| | `dialog:enterprise.supply.end.title` | question | in it | |
| ····· | `web:enterprise.project_plans` | T3 Register | `/enterprise/technology/plans` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:PlansPage.writeTitle`* | dialog | in it | |
| ····· | `web:enterprise.cost_rules` | T3 Register | `/enterprise/technology/cost-rules` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:CostRulesPage.propose`* | dialog | in it | |
| | `dialog:CostRulesPage.endTitle`* | question | in it | |
| ····· | `web:enterprise.tolerances` | T3 Register | `/enterprise/cases/tolerances` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:enterprise.weights` | T3 Register | `/enterprise/tower/weights` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:enterprise.tower.propose` | dialog | in it | |
| ····· | `web:enterprise.accounts` | T3 Register | `/enterprise/treasury/accounts` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `part:enterprise/treasury/AccountCard` | part | in it | |
| ····· | `web:enterprise.money.way` | T5 Record | `/enterprise/money/:kind([a-z]+)/:origin/:key`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:enterprise.leak` | T5 Record | `/enterprise/leaks/:leak`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| | `dialog:enterprise.assure.followDo@LeakPage`* | question | in it | |
| | `dialog:enterprise.assure.acceptDo`* | dialog | in it | |
| ····· | `web:enterprise.event` | T5 Record | `/enterprise/events/:event`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| | `part:enterprise/hub/TurnLines`* | part | in it | |
| ····· | `web:enterprise.match` | T5 Record | `/enterprise/matches/:match`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| | `part:enterprise/links/BothSides`*, `part:enterprise/links/SaidValue`*, `part:enterprise/links/WhatMoves`* | part | in it | |
| ····· | `web:enterprise.thing` | T5 Record | `/enterprise/things/:thing`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:enterprise.budget` | T5 Record | `/enterprise/budgets/:version`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:BudgetPage.askTitle`*, `dialog:BudgetPage.throwTitle`* | question | in it | |
| | `dialog:WhereItGoes.keepTitle`* | dialog | in it | |
| | `part:enterprise/plan/WhereItGoes`* | part | in it | |
| ····· | `web:enterprise.case` | T5 Record | `/enterprise/cases/:case`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:enterprise.assure.followDo@CasePage`* | question | in it | |
| | `steps:CasePage`* | steps | in it | |
| ····· | `web:enterprise.agreement` | T5 Record | `/enterprise/agreements/:term`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:AgreementPage.askTitle`*, `dialog:AgreementPage.dropTitle`*, `dialog:AgreementPage.takeUp`*, `dialog:AgreementPage.takeBackTitle`* | question | in it | |
| | `dialog:AgreementPage.endTitle`*, `dialog:AgreementPage.creditTitle@AgreementPage`*, `dialog:AgreementPage.creditTitle@AgreementPage~2`* | dialog | in it | |
| | `part:enterprise/terms/OnePeriod`*, `part:enterprise/terms/ThePassage`*, `part:enterprise/terms/WhatItSaysInNumbers`* | part | in it | |
| ····· | `web:enterprise.integrations` | T2 Analysis | `/enterprise/integrations`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, missing, empty, unknown, sending, done, refused, waiting |
| ····· | `web:enterprise.data` | T2 Analysis | `/enterprise/data`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, missing, empty, unknown, sending, done, refused, waiting |
| ····· | `web:enterprise.marketing` | T2 Analysis | `/enterprise/marketing`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, missing, empty, unknown, sending, done, refused, waiting |
| ····· | `web:enterprise.commerce` | T2 Analysis | `/enterprise/commerce`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, missing, empty, unknown, sending, done, refused, waiting |
| ····· | `web:enterprise.treasury` | T2 Analysis | `/enterprise/treasury`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, missing, empty, unknown, sending, done, refused, waiting |
| ····· | `web:enterprise.supply` | T2 Analysis | `/enterprise/supply`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, missing, empty, unknown, sending, done, refused, waiting |
| ····· | `web:enterprise.technology` | T2 Analysis | `/enterprise/technology`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, missing, empty, unknown, sending, done, refused, waiting |
| ····· | `web:enterprise.excellence` | T2 Analysis | `/enterprise/excellence`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, missing, empty, unknown, sending, done, refused, waiting |
| ····· | `web:enterprise.settings` | T9 Settings | `/enterprise/settings`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:enterprise.events` | T3 Register | `/enterprise/events`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `part:enterprise/hub/HubHealth`* | part | in it | |
| ····· | `web:enterprise.messages` | T11 Conversation | `/enterprise/messages`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:enterprise.hub.messages.makeTitle`*, `dialog:DoorList.move`* | question | in it | |
| | `dialog:enterprise.hub.messages.secretTitle`*, `dialog:enterprise.hub.messages.once.title`*, `dialog:enterprise.hub.messages.againTitle`* | dialog | in it | |
| | `part:enterprise/hub/DoorList`*, `part:enterprise/hub/EnterThere`* | part | in it | |
| ····· | `web:enterprise.matches` | T4 Work queue | `/enterprise/matches`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:MatchesPage.yesTo`* | dialog | in it | |
| | `part:enterprise/links/MatchRow`* | part | in it | |
| ····· | `web:enterprise.budgets` | T2 Analysis | `/enterprise/budgets`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| ····· | `web:enterprise.agreements` | T3 Register | `/enterprise/agreements`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:AgreementsPage.readTitle@AgreementsPage`*, `dialog:AgreementsPage.writeTitle`* | dialog | in it | |
| | `dialog:AgreementsPage.readTitle@AgreementsPage~2`* | question | in it | |
| ····· | `web:enterprise.cases` | T4 Work queue | `/enterprise/cases`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `filter:CasesPage@CasesPage`* | filter | in it | |
| ····· | `web:enterprise.money` | T3 Register | `/enterprise/money`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `form:MoneyPage`* | form | in it | |
| ····· | `web:enterprise.questions` | T4 Work queue | `/enterprise/questions`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:enterprise.trust.lookTitle`* | dialog | in it | |
| ····· | `web:enterprise.authority` | T13 Structure | `/enterprise/authority`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:enterprise.trust.changeTitle`*, `dialog:enterprise.trust.askTitle`*, `dialog:enterprise.trust.expect`* | dialog | in it | |
| | `part:enterprise/trust/BeforeAfter`* | part | in it | |
| ····· | `web:enterprise` | T1 Command view | `/enterprise`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, missing, empty, unknown, sending, done, refused, waiting |
| ····· | `dialog:reports.scheduleTitle@PlanAView` | dialog | components/enterprise/PlanAView.vue, on 9 pages, not reached: its page was not opened |  |
| ····· | `dialog:enterprise.center.refused.play` | question | components/enterprise/connect/RefusedList.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:enterprise.center.refused.leaveTitle` | dialog | components/enterprise/connect/RefusedList.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:enterprise.center.runs.stopTitle` | question | components/enterprise/connect/RunList.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:enterprise.center.runs.goOn` | question | components/enterprise/connect/RunList.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:enterprise.center.steps.whoseTitle` | dialog | components/enterprise/connect/SourcesFound.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:enterprise.center.steps.takeBackTitle` | question | components/enterprise/connect/SourcesFound.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:enterprise.center.reading.chooseTitle` | dialog | components/enterprise/connect/StreamList.vue, on 3 pages, not reached: its page was not opened |  |
| ····· | `dialog:enterprise.center.reading.now` | question | components/enterprise/connect/StreamList.vue, on 3 pages, not reached: its page was not opened |  |
| ····· | `dialog:enterprise.center.reading.daysTitle@StreamList` | dialog | components/enterprise/connect/StreamList.vue, on 3 pages, not reached: its page was not opened |  |
| ····· | `dialog:enterprise.center.reading.daysTitle@StreamList~2` | dialog | components/enterprise/connect/StreamList.vue, on 3 pages, not reached: its page was not opened |  |
| ····· | `dialog:enterprise.center.reading.compareTitle` | dialog | components/enterprise/connect/StreamList.vue, on 3 pages, not reached: its page was not opened |  |
| ····· | `dialog:enterprise.center.reading.againTitle` | dialog | components/enterprise/connect/StreamList.vue, on 3 pages, not reached: its page was not opened |  |
| ····· | `dialog:enterprise.keep.askTitle` | dialog | components/enterprise/keep/useApprovalForm.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:enterprise.keep.planTitle` | dialog | components/enterprise/keep/usePlanForm.js, on 2 pages |  |
| ····· | `dialog:enterprise.keep.changeDraft` | dialog | components/enterprise/keep/usePlanForm.js, on 2 pages |  |
| ····· | `dialog:enterprise.terms.changeTitle` | dialog | components/enterprise/terms/useTermForm.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:useExperimentActs.step` | dialog | composables/useExperimentActs.js, on 2 pages, not reached: it is called by a name the source does not say |  |
| ····· | `dialog:enterprise.marketing.write.title` | dialog | composables/useExperimentActs.js, on 2 pages |  |
| ····· | `dialog:enterprise.marketing.change.title` | dialog | composables/useExperimentActs.js, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:useMoneyActs.ask` | dialog | composables/useMoneyActs.js, on 2 pages, not reached: it is called by a name the source does not say |  |
| ····· | `dialog:useMoneyActs.answer` | dialog | composables/useMoneyActs.js, on 2 pages, not reached: it is called by a name the source does not say |  |
| ····· | `dialog:useMoneyActs.propose@useMoneyActs` | dialog | composables/useMoneyActs.js, on 2 pages, not reached: it is called by a name the source does not say |  |
| ····· | `dialog:useMoneyActs.propose@useMoneyActs~2` | dialog | composables/useMoneyActs.js, on 2 pages, not reached: it is called by a name the source does not say |  |
| ····· | `dialog:usePlayAgain.play` | dialog | composables/usePlayAgain.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:useThingActs.ask` | dialog | composables/useThingActs.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:useBudgetForms.amounts` | dialog | pages/enterprise/plan/useBudgetForms.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:useBudgetForms.reviseTitle` | question | pages/enterprise/plan/useBudgetForms.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:useBudgetForms.writeTitle` | dialog | pages/enterprise/plan/useBudgetForms.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:useBudgetForms.after` | question | pages/enterprise/plan/useBudgetForms.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `dialog:useBudgetForms.changeTitle` | question | pages/enterprise/plan/useBudgetForms.js, on 2 pages, not reached: its page was not opened |  |
| ····· | `filter:ViewFile` | filter | components/enterprise/ViewFile.vue, on 9 pages, not reached: its page was not opened |  |
| ····· | `filter:ViewFilters` | filter | components/enterprise/ViewFilters.vue, on 9 pages, not reached: its page was not opened |  |
| ····· | `steps:StepsOf@StepsOf` | steps | components/enterprise/keep/StepsOf.vue, on 2 pages, not reached: its page was not opened |  |
| ····· | `file:Diagnosis.file` | file | `/api/v1/enterprise/companies/{entity}/accounts/{account}/diagnosis/file` |  |
| ····· | `file:File.template` | file | `/api/v1/enterprise/companies/{entity}/files/kinds/{kind}/template` |  |
| ····· | `file:View.file` | file | `/api/v1/enterprise/views/{view}/file` |  |

## Settings and administration (21 lines, 79 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| ····· | `web:admin.recovery` | T5 Record | `/admin/recoveries/:recovery`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:RecoveryPage.agree@RecoveryPage`*, `dialog:RecoveryPage.agree@RecoveryPage~2`* | question | in it | |
| | `dialog:RecoveryPage`* | dialog | in it | |
| ····· | `web:admin.users` | T3 Register | `/admin/users` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:app.edit@UsersPage`, `dialog:admin.users.setPasswordTitle`, `dialog:admin.users.restoredTitle`* | dialog | in it | |
| | `question:admin.users.remove` | question | in it | |
| ····· | `web:admin.permissions` | T9 Settings | `/admin/permissions` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:PermissionCenterPage.filter` | tabs | in it | |
| | `dialog:permissions.byCompany.give` | dialog | in it | |
| | `filter:PermissionCenterPage` | filter | in it | |
| | `part:access/CompanyGrants`, `part:access/WhoDecides`* | part | in it | |
| ····· | `web:admin.recoveries` | T3 Register | `/admin/recoveries` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:recovery.open`*, `dialog:recovery.terms.change` | dialog | in it | |
| | `part:recovery/OpenRecovery`* | part | in it | |
| ····· | `web:admin.files` | T3 Register | `/admin/files` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:filesAside.destroyTitle` | dialog | in it | |
| ····· | `web:admin.roles` | T9 Settings | `/admin/roles` | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| | `dialog:app.edit@RolesPage` | dialog | in it | |
| | `question:app.delete@RolesPage`* | question | in it | |
| ····· | `web:admin.companies` | T9 Settings | `/admin/companies` | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| | `question:admin.companies.takeOutConfirm`* | question | in it | |
| ····· | `web:admin.odoo` | T9 Settings | `/admin/odoo` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:admin.odoo.addAccount`, `dialog:admin.odoo.keyEndTitle`, `dialog:admin.odoo.removeAccount`, `dialog:admin.odoo.clearKey`, `dialog:admin.odoo.setup.act.goLive`* | dialog | in it | |
| | `question:AuthorizedHosts.takeBack`*, `question:admin.odoo.hosts.takeOverConfirm`*, `question:admin.odoo.inside.closeConfirm`*, `question:admin.odoo.setup.authoriseConfirm`*, `question:admin.odoo.testConfirmFor`*, `question:admin.odoo.approval.confirm`*, `question:admin.odoo.approval.revokeConfirm`* | question | in it | |
| | `form:AuthorizedHosts`, `form:KeyDialog`, `form:PrivateDestination`, `form:ProtocolCard` | form | in it | |
| | `steps:PrivateDestination`, `steps:SetupGuide` | steps | in it | |
| | `part:odoo/AddConnectionDialog`, `part:odoo/ConnectionCompanies`, `part:odoo/ConnectionList`, `part:odoo/ReleaseDifferences`, `part:odoo/RemoveConnectionDialog` | part | in it | |
| ····· | `web:admin.sync` | T9 Settings | `/admin/sync` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `question:admin.sync.invoiceLines.readAgainConfirm`*, `question:admin.sync.invoiceLines.allowConfirm`*, `question:admin.sync.control.*`* | question | in it | |
| | `filter:SyncPage` | filter | in it | |
| | `part:odoo/FirstReading`, `part:odoo/InvoiceLines` | part | in it | |
| ····· | `web:admin.brands` | T9 Settings | `/admin/brands` | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| | `dialog:app.edit@BrandsPage`, `dialog:admin.brands.addMapping` | dialog | in it | |
| | `question:app.delete@BrandsPage`* | question | in it | |
| ····· | `web:admin.thresholds` | T9 Settings | `/admin/thresholds` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:app.edit@ThresholdsPage` | dialog | in it | |
| | `question:app.confirm` | question | in it | |
| ····· | `web:admin.ai` | T9 Settings | `/admin/ai` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `dialog:AiPage`, `dialog:ai.models.verifyTitle` | dialog | in it | |
| | `form:ConversationsKept`, `form:AiPage`, `form:AiPage~2` | form | in it | |
| ····· | `web:admin.benchmarks` | T10 Comparison | `/admin/benchmarks` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:BenchmarksPage.tab` | tabs | in it | |
| ····· | `web:admin.dataQuality` | T3 Register | `/admin/data-quality` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:DataQualityPage.group` | tabs | in it | |
| ····· | `web:admin.reconciliation` | T6 Paper | `/admin/reconciliation` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `question:reconciliation.runConfirm`* | question | in it | |
| | `filter:ReconciliationPage` | filter | in it | |
| ····· | `web:admin.accounts` | T9 Settings | `/admin/accounts` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `tabs:AccountCategoriesPage.side` | tabs | in it | |
| | `question:AccountCategoriesPage.classify`* | question | in it | |
| | `filter:AccountCategoriesPage` | filter | in it | |
| | `part:AccountRoleSheet` | part | in it | |
| ····· | `web:admin.audit` | T12 Calendar and timeline | `/admin/audit` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `filter:AuditLogPage` | filter | in it | |
| ····· | `web:admin.errors` | T3 Register | `/admin/errors` | loading, error, forbidden, offline, old, empty, sending, done, refused, waiting |
| | `filter:ErrorsPage` | filter | in it | |
| | `part:legal/work/LegalWorkHealth` | part | in it | |
| ····· | `web:admin.integrations` | T9 Settings | `/admin/integrations` | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| ····· | `web:settings` | T9 Settings | `/settings`, not reached: no address is known that leads to it | loading, error, forbidden, offline, old, sending, done, refused, waiting |
| | `dialog:settings.enableTwoFactor`*, `dialog:settings.regenerate`*, `dialog:settings.secondFactor.offTitle`*, `dialog:settings.federated.removeOf`*, `dialog:settings.revokeOf`*, `dialog:settings.revokeAll`* | dialog | in it | |
| | `part:access/AuthenticatorSetup`*, `part:access/QrPicture`*, `part:access/RecoveryCodes`*, `part:access/SecondFactor`* | part | in it | |
| ····· | `file:Reconciliation.export` | file | `/api/v1/admin/reconciliation/export` |  |

## Between the centers (64 lines, 0 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| ····· | `tabs:DateFilterSheet.taxBasis` | tabs | components/DateFilterSheet.vue, on 421 pages |  |
| ····· | `tabs:ProofFields.modelValue.from` | tabs | components/legal/letters/ProofFields.vue, on 5 pages |  |
| ····· | `tabs:OfficeBar.store.view` | tabs | components/workforce/OfficeBar.vue |  |
| ····· | `dialog:legal.view.title` | dialog | components/DateFilterSheet.vue, on 421 pages |  |
| ····· | `dialog:reauth.title` | dialog | components/ReauthDialog.vue, not reached: it is no part of a page |  |
| ····· | `dialog:CenterNavSheet` | dialog | components/center/CenterNavSheet.vue, not reached: it is no part of a page |  |
| ····· | `dialog:CenterSwitch` | dialog | components/center/CenterSwitch.vue, on 2 pages |  |
| ····· | `dialog:strategy.web.several.title` | dialog | components/center/SeveralCompanies.vue |  |
| ····· | `dialog:strategy.web.view.shownFor` | dialog | components/center/ViewSheet.vue |  |
| ····· | `dialog:Stacks.read@Stacks` | question | components/charts/Stacks.vue, on 6 pages, not reached: it is called by a name the source does not say |  |
| ····· | `dialog:Stacks.read@Stacks~2` | question | components/charts/Stacks.vue, on 6 pages, not reached: it is called by a name the source does not say |  |
| ····· | `dialog:nav.map` | dialog | components/frame/PageMap.vue, not reached: it is no part of a page |  |
| ····· | `dialog:legal.letter.approval.title` | dialog | components/legal/ApprovalDialog.vue, on 44 pages, not reached: no press led to it |  |
| ····· | `dialog:legal.books.rights.close` | dialog | components/legal/entity/ClosedAccounts.vue, on 2 pages |  |
| ····· | `dialog:legal.books.rights.open` | question | components/legal/entity/ClosedAccounts.vue, on 2 pages, not reached: no press led to it |  |
| ····· | `dialog:legal.handOver.title` | dialog | components/legal/work/HandOver.vue, on 21 pages |  |
| ····· | `dialog:planning.refuse` | dialog | components/planning/WaitingRequest.vue, on 3 pages |  |
| ····· | `dialog:strategy.web.saved.title` | dialog | components/strategy/SavedViews.vue |  |
| ····· | `dialog:workforce.shell.saved.title` | dialog | components/workforce/KeptViews.vue |  |
| ····· | `dialog:workforce.shell.bar.shownFor` | dialog | components/workforce/OfficeSheet.vue |  |
| ····· | `dialog:legal.closing.people.takeBack` | dialog | composables/useCompanyGrants.js, on 2 pages, not reached: no press led to it |  |
| ····· | `question:legal.letter.write.leave@UiModal` | question | components/UiModal.vue, on 422 pages, not reached: its page has more to press than one visit presses |  |
| ····· | `question:legal.letter.write.leave@useUnsaved` | question | composables/useUnsaved.js, on 13 pages, not reached: its page has more to press than one visit presses |  |
| ····· | `form:AskPanel` | form | components/AskPanel.vue |  |
| ····· | `panel:AskPanel` | panel | components/AskPanel.vue |  |
| ····· | `form:AskingTalk` | form | components/AskingTalk.vue, on 6 pages |  |
| ····· | `panel:HeroPanel` | panel | components/HeroPanel.vue, not reached: it is no part of a page |  |
| ····· | `form:ReauthDialog` | form | components/ReauthDialog.vue, not reached: it is no part of a page |  |
| ····· | `filter:ScheduleFields` | filter | components/ScheduleFields.vue, on 10 pages, not reached: its page was not opened |  |
| ····· | `filter:SearchBox` | filter | components/SearchBox.vue |  |
| ····· | `filter:TablePager` | filter | components/TablePager.vue, on 143 pages |  |
| ····· | `filter:TopBar` | filter | components/TopBar.vue |  |
| ····· | `filter:ViewBar` | filter | components/center/ViewBar.vue |  |
| ····· | `form:ViewSheet` | form | components/center/ViewSheet.vue |  |
| ····· | `steps:Funnel` | steps | components/charts/Funnel.vue, not reached: it is no part of a page |  |
| ····· | `steps:Waterfall` | steps | components/charts/Waterfall.vue, on 13 pages, not reached: its page was not opened |  |
| ····· | `form:FormAndEffect` | form | components/layout/FormAndEffect.vue, not reached: it is no part of a page |  |
| ····· | `panel:FormAndEffect` | panel | components/layout/FormAndEffect.vue, not reached: it is no part of a page |  |
| ····· | `panel:Sheet` | panel | components/layout/Sheet.vue, on 5 pages, not reached: no press led to it |  |
| ····· | `panel:Workbench` | panel | components/layout/Workbench.vue, not reached: it is no part of a page |  |
| ····· | `form:ActDialog` | form | components/legal/ActDialog.vue, on 274 pages |  |
| ····· | `filter:EntityPicker` | filter | components/legal/EntityPicker.vue, on 137 pages, not reached: its page has more to press than one visit presses |  |
| ····· | `filter:PeriodPicker` | filter | components/legal/PeriodPicker.vue, on 137 pages, not reached: its page has more to press than one visit presses |  |
| ····· | `filter:PickField` | filter | components/legal/PickField.vue, on 262 pages |  |
| ····· | `filter:PickSeveral` | filter | components/legal/PickSeveral.vue, on 268 pages |  |
| ····· | `form:PlainForm` | form | components/legal/PlainForm.vue, on 19 pages |  |
| ····· | `filter:SearchField` | filter | components/legal/SearchField.vue, on 59 pages, not reached: its page has more to press than one visit presses |  |
| ····· | `filter:ViewChoices` | filter | components/legal/ViewChoices.vue, on 421 pages |  |
| ····· | `filter:ViewPicker` | filter | components/legal/ViewPicker.vue, on 137 pages |  |
| ····· | `filter:DocumentChoice` | filter | components/legal/documents/DocumentChoice.vue, on 5 pages |  |
| ····· | `filter:FilePicker` | filter | components/legal/documents/FilePicker.vue, on 7 pages |  |
| ····· | `form:SavedViews` | form | components/strategy/SavedViews.vue |  |
| ····· | `form:KeptViews` | form | components/workforce/KeptViews.vue |  |
| ····· | `filter:OfficeBar` | filter | components/workforce/OfficeBar.vue |  |
| ····· | `form:OfficeSheet` | form | components/workforce/OfficeSheet.vue |  |
| ····· | `paper:csv` | paper | backend/app/Domain/Reporting/ReportWriter.php | Arabic, English, many rows, nothing in it |
| ····· | `paper:xlsx` | paper | backend/app/Domain/Reporting/ReportWriter.php | Arabic, English, many rows, nothing in it |
| ····· | `paper:pdf` | paper | backend/app/Domain/Reporting/ReportWriter.php | Arabic, English, many rows, nothing in it |
| ····· | `paper:xml` | paper | backend/app/Domain/Reporting/ReportWriter.php | Arabic, English, many rows, nothing in it |
| ····· | `paper:json` | paper | backend/app/Domain/Reporting/ReportWriter.php | Arabic, English, many rows, nothing in it |
| ····· | `paper:zip` | paper | backend/app/Domain/Reporting/ReportWriter.php | Arabic, English, many rows, nothing in it |
| ····· | `paper:xbrl` | paper | backend/app/Domain/Reporting/ReportWriter.php | Arabic, English, many rows, nothing in it |
| ····· | `paper:ixbrl` | paper | backend/app/Domain/Reporting/ReportWriter.php | Arabic, English, many rows, nothing in it |
| ····· | `paper:about` | paper | backend/app/Domain/Reporting/ReportWriter.php | Arabic, English, many rows, nothing in it |
