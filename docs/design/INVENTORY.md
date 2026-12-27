# Every page of Premier Dash

Written by `node docs/design/inventory.mjs`. Do not edit by hand: a page is ticked by writing its name into `docs/design/progress.json` (`{"done": ["sales", "SalesScreen"]}`).

A page type is a proposal the script makes from the name and the parts of a page. "Shared" are the parts the page itself brings in that another file uses as well; charts are counted through everything the page brings in.

428 web pages, 409 page files, 452 phone screens and 36 phone sheets. Done: 0 of the web, 0 of the phone.

| Center | Web pages | Phone screens and sheets |
|---|--:|--:|
| Entrance | 5 | 11 |
| Dashboard and analysis | 12 | 24 |
| Forecasts and planning | 4 | 4 |
| Finance | 19 | 13 |
| Treasury | 3 | 1 |
| Sales | 3 | 0 |
| Customers | 2 | 2 |
| Stock and products | 4 | 0 |
| Supply | 6 | 7 |
| AI assistant and notices | 2 | 5 |
| Legal: audit and closing | 8 | 19 |
| Legal and compliance | 129 | 152 |
| Strategy | 73 | 91 |
| AI workforce and virtual office | 72 | 81 |
| Enterprise center (V7) | 66 | 60 |
| Settings and administration | 20 | 18 |

| Page type | Web pages |
|---|--:|
| T1 Command view | 6 |
| T2 Analysis | 29 |
| T3 Register | 146 |
| T4 Work queue | 24 |
| T5 Record | 110 |
| T6 Paper | 18 |
| T7 Form and steps | 9 |
| T8 Workbench | 15 |
| T9 Settings | 21 |
| T10 Comparison | 5 |
| T11 Conversation | 11 |
| T12 Calendar and timeline | 8 |
| T13 Structure | 9 |
| T14 Virtual office | 3 |
| T15 Gate | 14 |

| Chart (web) | Pages |
|---|--:|
| ProgressBar (progress) | 35 |
| Sparkline (sparkline) | 17 |
| TrendChart (line) | 15 |
| StepGraph (steps) | 14 |
| ScatterPlot (scatter) | 13 |
| WaterfallChart (waterfall) | 13 |
| CourseChart (course against plan) | 12 |
| ScoreCard (score) | 10 |
| ForecastChart (forecast) | 7 |
| AnalysisChart (line and bars) | 6 |
| StageBar (stages) | 5 |
| drawn by hand | 5 |
| 3D model | 4 |
| BarList (bars) | 2 |
| TargetCard (target) | 1 |
| RankingPanel (ranking bars) | 1 |
| CalendarHeatmap (calendar heat) | 1 |

| Chart (phone) | Screens |
|---|--:|
| ProgressBar | 11 |
| TrendChart | 9 |
| ForecastChart | 4 |
| CustomPaint | 3 |
| RankingPanel | 1 |
| TradingCalendar | 1 |

# Web

## Entrance (5)

| | Page | Route | File | Type | Frame | Shared parts | Charts |
|---|---|---|---|---|---|---|---|
|   | login | `/login` | pages/LoginPage.vue | T15 Gate | none | UiButton, UiField, UiInput | - |
|   | password | `/password` | pages/ForcePasswordPage.vue | T15 Gate | none | UiButton, UiField, UiInput | - |
|   | unreached | `/unreached` | pages/UnreachedPage.vue | T15 Gate | none | StateBlock, UiButton | - |
|   | forbidden | `/forbidden` | pages/ForbiddenPage.vue | T15 Gate | none | StateBlock | - |
|   | not-found | `/:pathMatch(.*)*` | pages/NotFoundPage.vue | T15 Gate | none | StateBlock | - |

## Dashboard and analysis (12)

| | Page | Route | File | Type | Frame | Shared parts | Charts |
|---|---|---|---|---|---|---|---|
|   | decisions | `/insights/decisions` | pages/DecisionsPage.vue | T4 Work queue | plain | PageHeader, StateBlock, StatusChip, UiButton, UiCard | - |
|   | dashboard | `/` | pages/DashboardPage.vue | T1 Command view | none | AskButton, ChangeBadge, DateFilterSheet, DateRangePill, FreshnessBanners, FreshnessLine, MetricGrid, MetricNotes, MetricTile, MoneyText, ScopePill, StateBlock, StatusChip, TrendChart, UiCard | TargetCard, ProgressBar, TrendChart |
|   | statistics | `/statistics` | pages/StatisticsPage.vue | T2 Analysis | plain | AskButton, DateFilterSheet, PageHeader, SegmentedTabs, StateBlock | AnalysisChart, Sparkline |
|   | explorer | `/explorer` | pages/ExplorerPage.vue | T8 Workbench | plain | AnalysisView, DateFilterSheet, PageHeader, StateBlock, UiButton, UiCard, UiField, UiInput, UiModal, UiSelect | AnalysisChart, Sparkline |
|   | insights | `/insights` | pages/InsightsPage.vue | T4 Work queue | plain | DateFilterSheet, FirstFew, PageHeader, StateBlock, StatusChip, UiButton, UiCard | - |
|   | abc | `/abc` | pages/AbcPage.vue | T2 Analysis | plain | DateFilterSheet, MoneyText, PageHeader, StateBlock, StatusChip, UiCard, UiField, UiSelect | drawn by hand |
|   | subscriptions | `/subscriptions` | pages/SubscriptionsPage.vue | T2 Analysis | plain | DataTable, DateFilterSheet, MoneyText, PageHeader, SegmentedTabs, StateBlock, StatusChip, TrendChart, UiCard, WaterfallChart | WaterfallChart, TrendChart |
|   | reports | `/reports` | pages/ReportsPage.vue | T6 Paper | plain | AlertBanner, AnalysisView, AskButton, ClosedPart, DataTable, DateFilterSheet, FileNeeds, MoneyText, PageHeader, ScheduleFields, StateBlock, StatementTable, StatusChip, TablePager, UiButton, UiCard, UiField, UiInput, UiModal, UiSelect | AnalysisChart, Sparkline |
|   | targets | `/targets` | pages/TargetsPage.vue | T3 Register | plain | DataTable, MoneyText, PageHeader, StatusChip, UiButton, UiCard, UiField, UiInput, UiModal, UiSelect | - |
|   | exports | `/exports` | pages/ExportsPage.vue | T3 Register | plain | DataTable, PageHeader, StatusChip, UiButton, UiCard, UiField, UiInput, UiSelect | - |
|   | definitions | `/definitions` | pages/DefinitionsPage.vue | T3 Register | plain | AlertBanner, OpeningRows, PageHeader, StateBlock, UiInput | - |
|   | dashboards | `/dashboards` | pages/DashboardBuilderPage.vue | T8 Workbench | plain | AlertBanner, DateFilterSheet, PageHeader, StateBlock, StatusChip, UiButton, UiCard, UiField, UiIcon, UiInput, UiModal, UiSelect, UiSwitch | AnalysisChart, Sparkline, StepGraph, CourseChart, WaterfallChart, ScatterPlot |

## Forecasts and planning (4)

| | Page | Route | File | Type | Frame | Shared parts | Charts |
|---|---|---|---|---|---|---|---|
|   | outlook | `/outlook` | pages/OutlookPage.vue | T2 Analysis | plain | DataTable, DateFilterSheet, ForecastChart, PageHeader, StateBlock, UiCard, UiField, UiSelect | ForecastChart |
|   | budgets | `/budgets` | pages/BudgetsPage.vue | T2 Analysis | plain | DateFilterSheet, MoneyText, PageHeader, ProgressBar, StateBlock, StatusChip, UiCard | ProgressBar |
|   | what-if | `/what-if` | pages/WhatIfPage.vue | T8 Workbench | plain | DateFilterSheet, MoneyText, PageHeader, StateBlock, StatusChip, UiButton, UiCard | Sparkline, StepGraph, CourseChart, WaterfallChart, ScatterPlot |
|   | reorder | `/reorder` | pages/ReorderPage.vue | T2 Analysis | plain | CompanyChip, LegalDialog, MetricNotes, MoneyText, PageHeader, ResourceState, SegmentedTabs, StateBlock, StatusChip, UiButton, UiCard | - |

## Finance (19)

| | Page | Route | File | Type | Frame | Shared parts | Charts |
|---|---|---|---|---|---|---|---|
|   | consolidation.line | `/finance/consolidation/:group/reports/:report/lines/:line` | pages/consolidation/GroupLinePage.vue | T5 Record | consolidation | AlertBanner, AmountCell, DataTable, FigureStrip, FilterBar, GroupRecord, LeadFigure, TablePager, UiField, UiSelect | - |
|   | consolidation.part | `/finance/consolidation/:group/reports/:report/parts/:part` | pages/consolidation/GroupPartPage.vue | T5 Record | consolidation | DataTable, FactList, GroupRecord, LeadFigure, MoneyText, OpenableName, StateBlock, TablePager | - |
|   | consolidation.report | `/finance/consolidation/:group/reports/:report` | pages/consolidation/GroupReportPage.vue | T6 Paper | consolidation | AlertBanner, ExplainNotes, FactList, FigureStrip, GroupReasons, GroupRecord, LeadFigure, LegalDialog, RefusalNote, SegmentedTabs, UiButton | - |
|   | consolidation.entry | `/finance/consolidation/:group/entries/:paper` | pages/consolidation/PaperPage.vue | T5 Record | consolidation | ChartPaper, FactList, GroupReasons, GroupRecord, LegalDialog, PageSection, PolicyFacts, StandingLead, StructurePaper, UiButton | - |
|   | consolidation.structure | `/finance/consolidation/:group/structures/:paper` | pages/consolidation/PaperPage.vue | T13 Structure | consolidation | ChartPaper, FactList, GroupReasons, GroupRecord, LegalDialog, PageSection, PolicyFacts, StandingLead, StructurePaper, UiButton | - |
|   | consolidation.policy | `/finance/consolidation/:group/policies/:paper` | pages/consolidation/PaperPage.vue | T9 Settings | consolidation | ChartPaper, FactList, GroupReasons, GroupRecord, LegalDialog, PageSection, PolicyFacts, StandingLead, StructurePaper, UiButton | - |
|   | consolidation.chart | `/finance/consolidation/:group/charts/:paper` | pages/consolidation/PaperPage.vue | T13 Structure | consolidation | ChartPaper, FactList, GroupReasons, GroupRecord, LegalDialog, PageSection, PolicyFacts, StandingLead, StructurePaper, UiButton | - |
|   | consolidation.reports | `/finance/consolidation/:group/reports` | pages/consolidation/GroupReportsPage.vue | T6 Paper | consolidation | ClosedPart, LegalDialog, NothingYet, ReportsTable, ResourceState, SegmentedTabs, TablePager, UiButton | - |
|   | consolidation.matches | `/finance/consolidation/:group/matches` | pages/consolidation/GroupMatchesPage.vue | T3 Register | consolidation | AmountCell, DataTable, FilterBar, LegalDialog, NothingYet, RefusalNote, ResourceState, SegmentedTabs, StatusChip, TablePager, UiButton, UiField, UiInput, UiSelect | - |
|   | consolidation.entries | `/finance/consolidation/:group/entries` | pages/consolidation/GroupEntriesPage.vue | T3 Register | consolidation | AmountCell, DataTable, LegalDialog, NothingYet, ResourceState, StatusChip, TablePager, UiButton | - |
|   | consolidation.structures | `/finance/consolidation/:group/structures` | pages/consolidation/VersionsPage.vue | T13 Structure | consolidation | ChartPaper, DataTable, LegalDialog, NothingYet, PageSection, PolicyFacts, ResourceState, RowList, StatusChip, StructurePaper, TablePager, UiButton | - |
|   | consolidation.policies | `/finance/consolidation/:group/policies` | pages/consolidation/VersionsPage.vue | T9 Settings | consolidation | ChartPaper, DataTable, LegalDialog, NothingYet, PageSection, PolicyFacts, ResourceState, RowList, StatusChip, StructurePaper, TablePager, UiButton | - |
|   | consolidation.charts | `/finance/consolidation/:group/charts` | pages/consolidation/VersionsPage.vue | T13 Structure | consolidation | ChartPaper, DataTable, LegalDialog, NothingYet, PageSection, PolicyFacts, ResourceState, RowList, StatusChip, StructurePaper, TablePager, UiButton | - |
|   | consolidation.group | `/finance/consolidation/:group` | pages/consolidation/GroupOverviewPage.vue | T1 Command view | consolidation | AlertBanner, GroupReasons, LeadFigure, LegalDialog, NothingYet, PageSection, ReportsTable, RowList, UiButton | - |
|   | account-kinds | `/finance/account-kinds` | pages/AccountKindsPage.vue | T9 Settings | plain | CompanyChip, LegalDialog, MoneyText, PageHeader, PageSection, ResourceState, RowList, StateBlock, UiButton, UiCard, WaitingRequest | - |
|   | consolidation | `/finance/consolidation` | pages/consolidation/GroupsPage.vue | T3 Register | plain | LegalDialog, NothingYet, PageHeader, ResourceState, RowList, UiButton | - |
|   | invoice | `/invoices/:id` | pages/InvoiceDetailPage.vue | T5 Record | plain | AlertBanner, AskButton, DataTable, ListNotes, MoneyText, PageHeader, StateBlock, StatusChip, UiCard | - |
|   | finance | `/finance` | pages/FinancePage.vue | T2 Analysis | plain | ClosedPart, DataTable, DateFilterSheet, FreshnessBanners, FreshnessLine, MetricGrid, MetricNotes, MetricTile, MoneyText, OpenableLink, PageHeader, ProgressBar, StateBlock, StatusChip, UiCard | ProgressBar |
|   | invoices | `/invoices` | pages/InvoicesPage.vue | T3 Register | plain | CompanyChip, DataTable, MoneyText, PageHeader, StatusChip, TablePager, UiCard, UiInput, UiSelect, UiSwitch | - |

## Treasury (3)

| | Page | Route | File | Type | Frame | Shared parts | Charts |
|---|---|---|---|---|---|---|---|
|   | payment | `/payments/:id` | pages/PaymentDetailPage.vue | T5 Record | plain | AlertBanner, DataTable, MoneyText, PageHeader, StateBlock, StatusChip, UiCard | - |
|   | cash-flow | `/cash-flow` | pages/CashFlowPage.vue | T2 Analysis | plain | AlertBanner, DataTable, MoneyText, PageHeader, ResourceState, SegmentedTabs, StatusChip, TrendChart, UiButton, UiCard | TrendChart |
|   | payments | `/payments` | pages/PaymentsPage.vue | T3 Register | plain | CompanyChip, DataTable, MoneyText, PageHeader, StatusChip, TablePager, UiCard, UiInput, UiSelect, UiSwitch | - |

## Sales (3)

| | Page | Route | File | Type | Frame | Shared parts | Charts |
|---|---|---|---|---|---|---|---|
|   | order | `/orders/:id` | pages/OrderDetailPage.vue | T5 Record | plain | AskButton, DataTable, ListNotes, MoneyText, PageHeader, StateBlock, StatusChip, UiCard | - |
|   | sales | `/sales` | pages/SalesPage.vue | T2 Analysis | plain | ChangeBadge, ClosedPart, DateFilterSheet, FreshnessBanners, FreshnessLine, MetricNotes, MoneyText, PageHeader, StateBlock, TrendChart, UiCard | RankingPanel, TrendChart, CalendarHeatmap |
|   | orders | `/orders` | pages/OrdersPage.vue | T3 Register | plain | CompanyChip, DataTable, MoneyText, PageHeader, StatusChip, TablePager, UiCard, UiInput, UiSelect | - |

## Customers (2)

| | Page | Route | File | Type | Frame | Shared parts | Charts |
|---|---|---|---|---|---|---|---|
|   | customer | `/customers/:id` | pages/CustomerDetailPage.vue | T5 Record | plain | AskButton, DataTable, DateFilterSheet, MetricGrid, MetricTile, MoneyText, PageHeader, SegmentedTabs, StateBlock, StatusChip, UiCard | - |
|   | customers | `/customers` | pages/CustomersPage.vue | T3 Register | plain | DataTable, DateFilterSheet, MoneyText, PageHeader, SegmentedTabs, TablePager, UiCard, UiInput, UiSelect | - |

## Stock and products (4)

| | Page | Route | File | Type | Frame | Shared parts | Charts |
|---|---|---|---|---|---|---|---|
|   | product | `/products/:id` | pages/ProductDetailPage.vue | T5 Record | plain | AskButton, BarList, ChangeBadge, CompanyChip, DateFilterSheet, EstimateMark, MoneyText, OpenableLink, PageHeader, RowNotes, StateBlock, StatusChip, TrendChart, UiCard | BarList, TrendChart |
|   | inventory | `/inventory` | pages/InventoryPage.vue | T2 Analysis | plain | AlertBanner, CompanyChip, DateFilterSheet, FreshnessBanners, FreshnessLine, MetricGrid, MetricNotes, MetricTile, PageHeader, StateBlock, StatusChip, UiButton, UiCard | - |
|   | products | `/products` | pages/ProductsPage.vue | T3 Register | plain | CompanyChip, DataTable, MoneyText, PageHeader, StatusChip, TablePager, UiCard, UiInput, UiSwitch | - |
|   | stock | `/stock` | pages/StockPage.vue | T3 Register | plain | CompanyChip, DataTable, MetricNotes, MoneyText, PageHeader, SegmentedTabs, StateBlock, StatusChip, TablePager, UiCard, UiInput, UiSelect, UiSwitch | ProgressBar |

## Supply (6)

| | Page | Route | File | Type | Frame | Shared parts | Charts |
|---|---|---|---|---|---|---|---|
|   | purchase-order | `/purchase-orders/:id` | pages/PurchaseOrderDetailPage.vue | T5 Record | plain | CompanyChip, DataTable, MoneyText, PageHeader, StateBlock, StatusChip, UiCard | - |
|   | supplier | `/suppliers/:id` | pages/SupplierDetailPage.vue | T5 Record | plain | AskButton, CompanyChip, DataTable, DateFilterSheet, MetricGrid, MetricTile, MoneyText, PageHeader, SegmentedTabs, StateBlock, StatusChip, UiCard | - |
|   | delivery | `/deliveries/:id` | pages/DeliveryDetailPage.vue | T5 Record | plain | AlertBanner, CompanyChip, DataTable, PageHeader, StateBlock, StatusChip, UiCard | - |
|   | purchase-orders | `/purchase-orders` | pages/PurchaseOrdersPage.vue | T3 Register | plain | CompanyChip, DataTable, MoneyText, PageHeader, StatusChip, TablePager, UiCard, UiInput, UiSelect | - |
|   | suppliers | `/suppliers` | pages/SuppliersPage.vue | T3 Register | plain | CompanyChip, DataTable, DateFilterSheet, MoneyText, PageHeader, TablePager, UiCard, UiInput | - |
|   | deliveries | `/deliveries` | pages/DeliveriesPage.vue | T3 Register | plain | CompanyChip, DataTable, PageHeader, StatusChip, TablePager, UiCard, UiInput, UiSelect, UiSwitch | - |

## AI assistant and notices (2)

| | Page | Route | File | Type | Frame | Shared parts | Charts |
|---|---|---|---|---|---|---|---|
|   | assistant | `/assistant` | pages/AssistantPage.vue | T11 Conversation | plain | AlertBanner, AnswerTurn, DictationNote, OpenableLink, PageCertainty, StateBlock, StatusChip, UiButton, UiIcon, WhoWorksOn | - |
|   | notifications | `/notifications` | pages/NotificationsPage.vue | T4 Work queue | plain | NoticeRow, PageHeader, PageSection, ResourceState, SegmentedTabs, StateBlock, StatusChip, TablePager, UiButton | - |

## Legal: audit and closing (8)

| | Page | Route | File | Type | Frame | Shared parts | Charts |
|---|---|---|---|---|---|---|---|
|   | legal.audit.finding | `/legal/audit/findings/:finding` | pages/legal/AuditFindingPage.vue | T5 Record | legal | ActDialog, AskDialog, ExplainNotes, FactValue, FinishRequest, MoneyText, PageSection, RecordLink, RecordState, RefusalNote, RequestList, StatusChip, UiButton, UiField, UiTextArea | - |
|   | legal.audit.year | `/legal/audit/years/:year(\d{4})` | pages/legal/AuditYearPage.vue | T5 Record | legal | AuditOutcomes, RecordState, RunProgress, StateBlock | ProgressBar |
|   | legal.audit.comparison | `/legal/audit/periods/:run` | pages/legal/AuditComparisonPage.vue | T10 Comparison | legal | AskDialog, DataTable, ExplainNotes, FigureStrip, FinishRequest, LeadFigure, ListNotes, MoneyText, NothingFound, PageSection, ReasonList, RecordState, RefusalNote, StillGoing, UiButton | ProgressBar |
|   | legal.audit.check | `/legal/audit/checks/:check` | pages/legal/AuditCheckPage.vue | T5 Record | legal | DataTable, ExplainNotes, MoneyText, NothingFound, PageSection, RecordState, SegmentedTabs, StatusChip, TablePager | - |
|   | legal.closing.people | `/legal/closing/people` | pages/legal/ClosingPeoplePage.vue | T3 Register | legal | ClosingTabs, DataTable, LegalDialog, NothingYet, PageSection, ResourceState, RowList, StandingLead, UiButton | - |
|   | legal.closing.period | `/legal/closing/:period` | pages/legal/ClosingPeriodPage.vue | T5 Record | legal | LegalDialog, ResourceState, SegmentedTabs, StateBlock | - |
|   | legal.audit | `/legal/audit` | pages/legal/AuditPage.vue | T12 Calendar and timeline | legal | SegmentedTabs | ProgressBar |
|   | legal.closing | `/legal/closing` | pages/legal/ClosingPage.vue | T3 Register | legal | ClosingTabs, DataTable, DaysAway, FactList, LeadFigure, LegalDialog, NothingYet, PageSection, ResourceState, StatusChip, UiButton | - |

## Legal and compliance (129)

| | Page | Route | File | Type | Frame | Shared parts | Charts |
|---|---|---|---|---|---|---|---|
|   | legal.by-country-records | `/legal/cross-border/by-country/records` | pages/legal/DealingRecordsPage.vue | T3 Register | legal | DataTable, ListNotes, MoneyText, ResourceState, TablePager | - |
|   | legal.rule.write | `/legal/rules/packs/:pack/write` | pages/legal/WriteRulePage.vue | T7 Form and steps | legal | ActForm, FormFields, NothingYet, PageSection, RefusalNote, ResourceState, RowList, StateBlock, UiButton | - |
|   | legal.guardrail-policy-write | `/legal/guardrails/policies/:policy(\d+\|new)/write` | pages/legal/GuardrailPolicyForm.vue | T7 Form and steps | legal | ChoiceList, FactList, PageSection, RefusalNote, ResourceState, StateBlock, TryPolicy, TwoLanguages, UiButton, UiField, UiSelect, UiTextArea | - |
|   | legal.pack | `/legal/rules/packs/:pack` | pages/legal/PackPage.vue | T5 Record | legal | ActForm, ExplainNotes, FormsTable, LeadFigure, NothingYet, PageSection, PathSteps, ResourceState, StateBlock, StatusChip, UiButton | - |
|   | legal.rule | `/legal/rules/versions/:version` | pages/legal/RuleVersionPage.vue | T5 Record | legal | ActForm, CaseRows, ConditionTree, DataTable, Differences, FactList, LeadFigure, NothingYet, OpenableLink, OpenableName, PageSection, PathSteps, ResourceState, RowList, StateBlock, StatusChip, UiButton | - |
|   | legal.change | `/legal/sources/changes/:change` | pages/legal/ChangePage.vue | T5 Record | legal | AlertBanner, FactList, LeadFigure, OpenableLink, PageSection, ReadWords, ResourceState, StateBlock, StatusChip, TextComparison, UiButton, WorkOn | - |
|   | legal.taxWorking | `/legal/tax-position/workings/:working` | pages/legal/TaxWorkingPage.vue | T5 Record | legal | FactList, FileNeeds, LeadFigure, RecordState, UiButton, WorkingBody | - |
|   | legal.scenarioCompare | `/legal/simulator/compare/:scenarios([\d,]+)` | pages/legal/ScenarioComparePage.vue | T8 Workbench | legal | FigureValue, ListNotes, RecordState, StateBlock | - |
|   | legal.review | `/legal/workspace/reviews/:review` | pages/legal/ReviewPage.vue | T5 Record | legal | FactList, ListNotes, PageSection, RecordState, StandingLead | - |
|   | legal.officerRun | `/legal/officer/runs/:run` | pages/legal/OfficerRunPage.vue | T11 Conversation | legal | FactList, ListNotes, PageSection, ResourceState, StandingLead, StateBlock | - |
|   | legal.guardrail-decision | `/legal/guardrails/decisions/:decision` | pages/legal/GuardrailDecisionPage.vue | T5 Record | legal | ActDialog, AnswerDialog, FactList, HowReached, OutcomeChip, PageSection, ResourceState, StateBlock, StatusChip, UiButton, UiField, UiTextArea, WorkOn | - |
|   | legal.guardrail-policy | `/legal/guardrails/policies/:policy` | pages/legal/GuardrailPolicyPage.vue | T9 Settings | legal | ActDialog, AlertBanner, DataTable, FactList, OutcomeChip, PageSection, ResourceState, StateBlock, TryPolicy, UiButton, UiField, UiInput, UiTextArea | - |
|   | legal.contractText | `/legal/documents/contracts/:text` | pages/legal/ContractTextPage.vue | T6 Paper | legal | AlertBanner, ApprovalDialog, LegalDialog, OfficerMark, PageSection, RecordState, RefusalNote, ResourceState, UiButton | - |
|   | legal.product-file | `/legal/products/files/:file` | pages/legal/ProductFilePage.vue | T5 Record | legal | CaseWork, LegalDialog, ProductTabs, RecordState, UiButton | - |
|   | legal.product-recall | `/legal/products/recalls/:recall` | pages/legal/ProductRecallPage.vue | T5 Record | legal | ApprovalStep, CaseFollows, CaseWork, FactList, LegalDialog, NothingYet, PageSection, ProductTabs, RecordState, StandingLead, StatusChip, UiButton | - |
|   | legal.product-report | `/legal/products/reports/:report` | pages/legal/ProductReportPage.vue | T6 Paper | legal | CaseFollows, CaseWork, FactList, LegalDialog, NothingYet, PageSection, ProductTabs, RecordState, RecordTrail, StandingLead, StatusChip, UiButton | - |
|   | legal.crossing-document | `/legal/cross-border/documents/:id` | pages/legal/CrossingPage.vue | T5 Record | legal | BoxedRegion, CrossBorderTabs, DatedRecords, DutyList, FactList, FindingRows, LegalDialog, MoneyText, NothingYet, PageSection, RecordState, StandingLead, UiButton | - |
|   | legal.crossing-class | `/legal/cross-border/classes/:id` | pages/legal/CrossingPage.vue | T5 Record | legal | BoxedRegion, CrossBorderTabs, DatedRecords, DutyList, FactList, FindingRows, LegalDialog, MoneyText, NothingYet, PageSection, RecordState, StandingLead, UiButton | - |
|   | legal.related-party | `/legal/cross-border/related-parties/:id` | pages/legal/RelatedPartyPage.vue | T5 Record | legal | BoxedRegion, CrossBorderTabs, DatedRecords, LeadFigure, LegalDialog, ListNotes, NothingYet, PageSection, RecordState, ResourceState, UiButton | - |
|   | legal.agreement | `/legal/cross-border/agreements/:id` | pages/legal/AgreementPage.vue | T5 Record | legal | BoxedRegion, CrossBorderTabs, DataTable, FactList, FigureStrip, LegalDialog, ListNotes, MoneyText, NothingYet, PageSection, RecordState, StandingLead, UiButton | - |
|   | legal.pricing-file | `/legal/cross-border/transfer-pricing/:id` | pages/legal/PricingFilePage.vue | T5 Record | legal | ApprovalStep, BoxedRegion, CrossBorderTabs, DataTable, FactList, LegalDialog, ListNotes, MoneyText, NothingYet, PageSection, RecordState, StandingLead, UiButton | - |
|   | legal.portal.review | `/legal/portal/reviews/:review` | pages/legal/PortalReviewPage.vue | T15 Gate | legal | AlertBanner, ChoiceList, DaysAway, FactList, LegalDialog, PageSection, RefusalNote, StandingLead, StateBlock, UiButton, UiField, UiTextArea | - |
|   | legal.portal.room | `/legal/portal/rooms/:room` | pages/legal/PortalRoomPage.vue | T15 Gate | legal | AlertBanner, FactList, NothingYet, PageSection, RowList, UiButton | - |
|   | legal.filing.report | `/legal/filings/reports/:report` | pages/legal/CustomReportPage.vue | T6 Paper | legal | CustomReportForm, DataTable, EstimateMark, FactList, FileNeeds, LeadFigure, LegalDialog, ListNotes, NothingYet, PageSection, ResourceState, StateBlock, UiButton | - |
|   | legal.filing.form | `/legal/filings/forms/:form` | pages/legal/FilingFormPage.vue | T5 Record | legal | LegalDialog, PublishedStanding, ResourceState, StateBlock | - |
|   | legal.filing.layout | `/legal/filings/layouts/:layout` | pages/legal/FilingLayoutPage.vue | T5 Record | legal | LegalDialog, OpenableLink, PublishedFiles, PublishedStanding, ResourceState, StateBlock | - |
|   | legal.filing.taxonomy | `/legal/filings/taxonomies/:taxonomy` | pages/legal/FilingTaxonomyPage.vue | T5 Record | legal | LegalDialog, PublishedFiles, PublishedStanding, ResourceState, StateBlock | - |
|   | legal.discovery.duties | `/legal/discovery/duties` | pages/legal/WhatAppliesPage.vue | T3 Register | legal | AddDuty, DiscoveryTabs, ExplainNotes, FigureStrip, FilterBar, LeadFigure, PageSection, ResourceState, StateBlock, TablePager, UiField, UiSelect, UncoveredSubjects | - |
|   | legal.inbox.everybody | `/legal/inbox/everybody` | pages/legal/EverybodysWorkPage.vue | T4 Work queue | legal | FilterBar, FirstFew, LeadFigure, ListNotes, ResourceState, StateBlock, TablePager, UiField, UiSelect, WorkRow, WorkTabs | - |
|   | legal.taxReconciliation | `/legal/tax-position/reconciliation` | pages/legal/TaxReconciliationPage.vue | T6 Paper | legal | DataTable, ExplainNotes, FactList, FigureValue, LeadFigure, MoneyText, NothingYet, OpenableLink, PageSection, ResourceState, TaxPositionTabs | - |
|   | legal.taxWorkings | `/legal/tax-position/workings` | pages/legal/TaxWorkingsPage.vue | T6 Paper | legal | BookPicker, FactList, LeadFigure, LegalDialog, NothingYet, OptionalSection, ResourceState, RowList, StandingLead, TaxPositionTabs, UiButton, UiField, UiSelect, WorkingBody | - |
|   | legal.taxAlternatives | `/legal/tax-position/alternatives` | pages/legal/TaxAlternativesPage.vue | T8 Workbench | legal | BookPicker, ExplainNotes, FactList, FigureValue, NothingYet, PageSection, ResourceState, StandingLead, StatusChip, TaxPositionTabs | - |
|   | legal.withholding | `/legal/other-taxes/withholding` | pages/legal/TaxWithholdingPage.vue | T3 Register | legal | BookPicker, DataTable, ExplainNotes, FactList, FigureStrip, FigureValue, LeadFigure, LegalDialog, NothingYet, OpenableLink, OtherTaxTabs, PageSection, ResourceState, StatusChip, TablePager, UiButton, UiField, UiSelect | - |
|   | legal.taxStanding | `/legal/tax-registrations/standing` | pages/legal/TaxStandingPage.vue | T2 Analysis | legal | AnswerBlock, ApprovalStep, FactList, LegalDialog, NothingYet, OpenableLink, PageSection, RegisterAtRest, ResourceState, StandingLead, TaxRegisterTabs, UiButton | - |
|   | legal.taxMatters | `/legal/tax-registrations/matters` | pages/legal/TaxMattersPage.vue | T3 Register | legal | FactList, NothingYet, OpenableLink, PageSection, RegisterAtRest, ResourceState, RowList, StandingLead, TaxRegisterTabs | - |
|   | legal.outside | `/legal/approvals/outside` | pages/legal/OutsidePage.vue | T3 Register | legal | ActDialog, ActForm, ApprovalTabs, LeadFigure, ListNotes, PageSection, ResourceState, RowList, StateBlock, UiButton, WorkOn | - |
|   | legal.reviews | `/legal/workspace/reviews` | pages/legal/ReviewsPage.vue | T3 Register | legal | ActForm, DataTable, PageSection, ResourceState, StateBlock, StatusChip, TablePager, UiButton, WorkspaceTabs | - |
|   | legal.legalHistory | `/legal/workspace/history` | pages/legal/HistoryPage.vue | T12 Calendar and timeline | legal | DataTable, FilterBar, ListNotes, PageSection, ResourceState, StateBlock, TablePager, UiButton, UiField, UiInput, UiSelect, WorkspaceTabs | - |
|   | legal.contractTexts | `/legal/documents/contracts` | pages/legal/ContractTextsPage.vue | T6 Paper | legal | HiddenByOpening, LegalDialog, NothingYet, PageSection, ResourceState, TablePager, UiButton | - |
|   | legal.product-recalls | `/legal/products/recalls` | pages/legal/ProductRecallsPage.vue | T3 Register | legal | CaseList, LegalDialog, ProductTabs, StatusChip, UiButton | - |
|   | legal.product-reports | `/legal/products/reports` | pages/legal/ProductReportsPage.vue | T6 Paper | legal | CaseList, LegalDialog, ProductTabs, StatusChip, UiButton | - |
|   | legal.product-parties | `/legal/products/parties` | pages/legal/ProductPartiesPage.vue | T3 Register | legal | FactList, FilterBar, LegalDialog, ListNotes, NothingYet, ProductTabs, ResourceState, SearchField, StatusChip, TablePager, UiButton | - |
|   | legal.industry-coverage | `/legal/industries/coverage` | pages/legal/IndustryCoveragePage.vue | T3 Register | legal | FindingRows, IndustryTabs, LeadFigure, NothingYet, OpeningRows, PageSection, ResourceState, StatusChip, TablePager | - |
|   | legal.supply-kinds | `/legal/cross-border/classifications` | pages/legal/SupplyKindsPage.vue | T3 Register | legal | CrossBorderTabs, DataTable, FilterBar, LeadFigure, LegalDialog, PageSection, ResourceState, SearchField, StatusChip, TablePager, UiButton, UiField, UiSelect | - |
|   | legal.by-country | `/legal/cross-border/by-country` | pages/legal/DealingsPage.vue | T3 Register | legal | CrossBorderTabs, DataTable, FigureStrip, FigureValue, FilterBar, LeadFigure, ListNotes, NothingYet, PageSection, ResourceState, UiField, UiSelect | - |
|   | legal.presence | `/legal/cross-border/presence` | pages/legal/PresencePage.vue | T2 Analysis | legal | AnswerBlock, ApprovalStep, BoxedRegion, CrossBorderTabs, DatedRecords, DutyList, LeadFigure, LegalDialog, NothingYet, PageSection, ResourceState, UiButton | - |
|   | legal.related-parties | `/legal/cross-border/related-parties` | pages/legal/RelatedPartiesPage.vue | T3 Register | legal | BoxedRegion, CrossBorderTabs, DataTable, DatedRecords, FilterBar, LeadFigure, LegalDialog, ListNotes, MoneyText, NothingYet, PageSection, ResourceState, StatusChip, TablePager, UiButton, UiField, UiSelect | - |
|   | legal.agreements | `/legal/cross-border/agreements` | pages/legal/AgreementsPage.vue | T3 Register | legal | CrossBorderTabs, DataTable, EachCompany, LeadFigure, LegalDialog, ListNotes, NothingYet, PageSection, ResourceState, StatusChip, TablePager, UiButton | - |
|   | legal.transfer-pricing | `/legal/cross-border/transfer-pricing` | pages/legal/PricingFilesPage.vue | T3 Register | legal | CrossBorderTabs, DataTable, LeadFigure, LegalDialog, NothingYet, PageSection, ResourceState, StatusChip, UiButton | - |
|   | legal.entities-compared | `/legal/cross-border/entities` | pages/legal/GroupComparisonPage.vue | T10 Comparison | legal | CrossBorderTabs, FactList, FoldedRow, ListNotes, NothingYet, PageSection, ResourceState, TablePager | - |
|   | legal.treaties | `/legal/cross-border/treaties` | pages/legal/TreatiesPage.vue | T3 Register | legal | CrossBorderTabs, FilterBar, FindingRows, LeadFigure, LegalDialog, NothingYet, OpeningRows, PageSection, ResourceState, UiButton, UiField, UiSelect | - |
|   | legal.engagements | `/legal/advisors/engagements` | pages/legal/EngagementsPage.vue | T3 Register | legal | AdvisorTabs, ApprovalDialog, DataTable, DaysAway, EachCompany, FoldedPart, NothingYet, PageSection, ResourceState, RowList, StatusChip, TablePager, UiButton | - |
|   | legal.portal.reviews | `/legal/portal/reviews` | pages/legal/PortalReviewsPage.vue | T15 Gate | legal | NothingYet, PageSection, ReviewRows | - |
|   | legal.portal.requests | `/legal/portal/requests` | pages/legal/PortalRequestsPage.vue | T15 Gate | legal | LegalDialog, NothingYet, PageSection, RefusalNote, RequestRows, UiButton | - |
|   | legal.portal.notes | `/legal/portal/notes` | pages/legal/PortalNotesPage.vue | T15 Gate | legal | NotesPart | - |
|   | legal.portal.papers | `/legal/portal/papers` | pages/legal/PortalPapersPage.vue | T15 Gate | legal | LegalDialog, NothingYet, PageSection, RowList, UiButton | - |
|   | legal.portal.reports | `/legal/portal/reports` | pages/legal/PortalReportsPage.vue | T15 Gate | legal | NothingYet, ReportsPanel | - |
|   | legal.portal.log | `/legal/portal/log` | pages/legal/PortalLogPage.vue | T15 Gate | legal | ActivityList | - |
|   | legal.filing.reports | `/legal/filings/reports` | pages/legal/FilingReportsPage.vue | T6 Paper | legal | BookPicker, FilingsTabs, NothingYet, OpenableLink, PageSection, ResourceState, RowList | - |
|   | legal.filing.adjustments | `/legal/filings/adjustments` | pages/legal/FilingAdjustmentsPage.vue | T3 Register | legal | BookPicker, FactList, FilingsTabs, LegalDialog, MoneyText, NothingYet, OpenableLink, PageSection, RegisterAtRest, ResourceState, RowList, StandingLead, UiButton | - |
|   | legal.filing.forms | `/legal/filings/forms` | pages/legal/FilingFormsPage.vue | T3 Register | legal | PublishedLibrary | - |
|   | legal.filing.taxonomies | `/legal/filings/taxonomies` | pages/legal/FilingTaxonomiesPage.vue | T3 Register | legal | PublishedLibrary | - |
|   | legal.filing.connections | `/legal/filings/connections` | pages/legal/FilingConnectionsPage.vue | T3 Register | legal | FilingsTabs, LegalDialog, NothingYet, PageSection, ResourceState, RowList, StandingLead, UiButton | - |
|   | legal.engagement | `/legal/advisors/:entity/engagements/:engagement` | pages/legal/EngagementPage.vue | T5 Record | legal | ActivityList, AlertBanner, DaysAway, DocumentRows, EngagementScope, FactList, FoldedPart, LegalDialog, NotesPart, NothingYet, PageSection, RecordState, RequestRows, ReviewRows, StandingLead, UiButton | - |
|   | legal.entity-file | `/legal/entities/:entity/from-file/:holds(facts\|evidence\|duties)?` | pages/legal/EntityFilePage.vue | T3 Register | legal | CompanyHere, DataTable, FactList, LeadFigure, ModuleTabs, OpeningRows, PageSection, PlainForm, RefusalNote, ResourceState, StateBlock, UiButton | - |
|   | legal.entity-day | `/legal/entities/:entity/on/:day(\d{4}-\d{2}-\d{2})?` | pages/legal/EntityDayPage.vue | T12 Calendar and timeline | legal | AuthorityRows, CompanyHere, FactList, FirstFew, HoldingBar, ListNotes, OpeningRows, PageSection, ResourceState, StateBlock, UiField, UiInput | - |
|   | legal.entity-access | `/legal/entities/:entity/access` | pages/legal/EntityAccessPage.vue | T3 Register | legal | ActDialog, ChoiceList, DataTable, PageSection, ResourceState, StateBlock, UiButton, UiField, UiInput, UiTextArea | - |
|   | legal.redacted-copy | `/legal/documents/:document/redacted-copy` | pages/legal/RedactedCopyPage.vue | T7 Form and steps | legal | AlertBanner, NothingYet, PageSection, RecordState, RefusalNote, StateBlock, TwoLanguages, UiButton, UiField, UiInput, UiSelect, UiTextArea | - |
|   | legal.entity | `/legal/entities/:entity/:part?` | pages/legal/EntityPage.vue | T3 Register | legal | AskButton, CompanyHere, LegalDialog, ModuleTabs, OpenableLink, ResourceState, StatusChip | - |
|   | legal.onboarding.steps | `/legal/onboarding/:entity/:step?` | pages/legal/OnboardingStepsPage.vue | T7 Form and steps | legal | CompaniesSection, CompanyHere, FactSection, LackList, LegalDialog, PageSection, ParticularsSection, PlaceSection, RegistrationSection, ResourceState, StateBlock, UiButton, UiField, UiIcon, UiSelect | - |
|   | legal.duty | `/legal/status/:duty` | pages/legal/DutyPage.vue | T5 Record | legal | ExplainNotes, LeadFigure, MissingPieces, OfficerMark, PageSection, RecordState, ResourceState, StatusChip | - |
|   | legal.jurisdiction | `/legal/jurisdictions/:place` | pages/legal/JurisdictionPage.vue | T5 Record | legal | ActForm, AlertBanner, ExplainNotes, FactList, LeadFigure, NothingYet, OpenableLink, OpenableName, PageSection, ResourceState, RowList, StateBlock, StatusChip, UiButton | - |
|   | legal.source | `/legal/sources/:source` | pages/legal/SourcePage.vue | T5 Record | legal | ActForm, ChangeRows, FactList, LeadFigure, OptionalSection, PageSection, ResourceState, StateBlock, StatusChip, UiButton | - |
|   | legal.taxLedger.register | `/legal/tax-ledger/:register(credits\|provisions\|results)` | pages/legal/TaxLedgerRegisterPage.vue | T5 Record | legal | ApprovalStep, ExplainNotes, FactList, LeadFigure, LegalDialog, MoneyText, NothingYet, PageSection, RegisterAtRest, ResourceState, RowList, StandingLead, TaxLedgerTabs, UiButton, UiField, UiSelect | - |
|   | legal.risk | `/legal/risks/:risk` | pages/legal/RiskPage.vue | T5 Record | legal | DataTable, FactList, FigureValue, LeadFigure, LegalDialog, OpenableName, PageSection, RecordState, RecordTrail, RefusalNote, ResourceState, RiskForm, RiskMarks, UiButton, UiSelect | - |
|   | legal.case | `/legal/cases/:case` | pages/legal/CasePage.vue | T5 Record | legal | ActForm, CaseForm, FactList, FineList, LeadFigure, LegalDialog, PageSection, RecordState, RecordTrail, ResourceState, RowList, StatusChip, UiButton | - |
|   | legal.expansionStudy | `/legal/expansion/:study` | pages/legal/ExpansionStudyPage.vue | T5 Record | legal | AlertBanner, FactList, LeadFigure, ListNotes, NextSteps, PageSection, RecordState, ResourceState, StudyForm, UiButton, UiField, UiInput | - |
|   | legal.scenario | `/legal/simulator/:scenario` | pages/legal/ScenarioPage.vue | T8 Workbench | legal | AlertBanner, ContestedRules, ExplainNotes, FactList, FigureStrip, FigureTable, LeadFigure, ListNotes, PageSection, RecordState, RefusalNote, ResourceState, ScenarioForm, StatusChip, UiButton | - |
|   | legal.decision | `/legal/governance/:act` | pages/legal/DecisionPage.vue | T5 Record | legal | ApprovalsLink, FactList, LegalDialog, OpenableName, PageSection, RecordState, StatusChip, UiButton | - |
|   | legal.document | `/legal/documents/:document` | pages/legal/DocumentPage.vue | T5 Record | legal | AlertBanner, AskButton, OpenableLink, RecordState, RefusalNote, UiButton, UploadDialog | - |
|   | legal.letter | `/legal/correspondence/:letter` | pages/legal/LetterPage.vue | T6 Paper | legal | ActForm, AlertBanner, ApprovalDialog, OfficerMark, RecordState, RefusalNote, UiButton | - |
|   | legal.product | `/legal/products/:id` | pages/legal/ProductMarketsPage.vue | T5 Record | legal | DataTable, LegalDialog, ListNotes, NothingYet, PageSection, ProductQuantity, ProductTabs, RecordState, ResourceState, SoldWithoutAFile, StatusChip, UiButton | - |
|   | legal.advisor | `/legal/advisors/:advisor` | pages/legal/AdvisorPage.vue | T5 Record | legal | AlertBanner, DataTable, FactList, LegalDialog, LinkOnce, NothingYet, PageSection, RecordState, RefusalNote, RowList, StatusChip, UiButton | - |
|   | legal.data-room | `/legal/data-room/:room` | pages/legal/DataRoomPage.vue | T5 Record | legal | AlertBanner, ApprovalDialog, DaysAway, FactList, LegalDialog, LinkOnce, NothingYet, PageSection, RecordState, RefusalNote, RowList, StandingLead, UiButton | - |
|   | legal.filing | `/legal/filings/:filing` | pages/legal/FilingPage.vue | T5 Record | legal | LegalDialog, OfficerMark, RegisterAtRest, ResourceState, SegmentedTabs, StateBlock | - |
|   | legal.controls.record | `/legal/controls/:module/records/:record` | pages/legal/ComplianceRecordPage.vue | T5 Record | legal | DeclaredForm, EntryDates, EvidenceList, ListedMark, PageSection, QuoteText, RecordState, RequirementGroups, RunRows, StatusChip, UiButton, WorkOn | - |
|   | legal.controls.requirement | `/legal/controls/:module/requirements/:requirement` | pages/legal/ComplianceRequirementPage.vue | T5 Record | legal | DateDue, DeclaredForm, EvidenceList, PageSection, RecordState, RunRows, StatusChip, UiButton, WorkOn | - |
|   | legal.technology.record | `/legal/technology/:module/records/:record` | pages/legal/ComplianceRecordPage.vue | T5 Record | legal | DeclaredForm, EntryDates, EvidenceList, ListedMark, PageSection, QuoteText, RecordState, RequirementGroups, RunRows, StatusChip, UiButton, WorkOn | - |
|   | legal.technology.requirement | `/legal/technology/:module/requirements/:requirement` | pages/legal/ComplianceRequirementPage.vue | T5 Record | legal | DateDue, DeclaredForm, EvidenceList, PageSection, RecordState, RunRows, StatusChip, UiButton, WorkOn | - |
|   | legal.controls.module | `/legal/controls/:module` | pages/legal/ComplianceModulePage.vue | T5 Record | legal | DeclaredForm, DueTable, ExplainNotes, LeftOut, ListNotes, PageSection, RecordState, RegisterSection, ReportsPanel, RequirementGroups, ResourceState, StateBlock, UiButton, UiField, UiSelect | ProgressBar |
|   | legal.technology.module | `/legal/technology/:module` | pages/legal/ComplianceModulePage.vue | T5 Record | legal | DeclaredForm, DueTable, ExplainNotes, LeftOut, ListNotes, PageSection, RecordState, RegisterSection, ReportsPanel, RequirementGroups, ResourceState, StateBlock, UiButton, UiField, UiSelect | ProgressBar |
|   | legal.status | `/legal/status` | pages/legal/StatusPage.vue | T3 Register | legal | AddDuty, ConfirmedFindings, DataTable, ExplainNotes, FigureStrip, FilterBar, LeadFigure, ListNotes, MissingPieces, OpenableName, PageSection, ReportLink, ResourceState, StateBlock, StatusChip, TablePager, UiField, UiSelect, UncoveredSubjects | - |
|   | legal.discovery | `/legal/discovery` | pages/legal/DiscoveryPage.vue | T3 Register | legal | DataTable, DiscoveryTabs, ExplainNotes, FigureStrip, LeadFigure, PageSection, ResourceState, StateBlock, StatusChip | - |
|   | legal.calendar | `/legal/calendar` | pages/legal/CalendarPage.vue | T12 Calendar and timeline | legal | DatedItem, ExplainNotes, FilterBar, FirstFew, LeadFigure, ListNotes, PageSection, ResourceState, StateBlock, UiField, UiInput, UiSelect, UiSwitch | - |
|   | legal.inbox | `/legal/inbox` | pages/legal/InboxPage.vue | T4 Work queue | legal | ActForm, ExplainNotes, FilterBar, FinishWork, FirstFew, HandOver, LeadFigure, ListNotes, ResourceState, StateBlock, UiField, UiSelect, WorkBehind, WorkRow, WorkTabs | - |
|   | legal.monitoring | `/legal/monitoring` | pages/legal/MonitoringPage.vue | T3 Register | legal | ExplainNotes, ResourceState, StateBlock | - |
|   | legal.settings | `/legal/settings` | pages/legal/SettingsPage.vue | T9 Settings | legal | PageSection, RefusalNote, ResourceState, UiButton, UiSwitch | - |
|   | legal.jurisdictions | `/legal/jurisdictions` | pages/legal/JurisdictionsPage.vue | T3 Register | legal | ActForm, DataTable, ExplainNotes, LeadFigure, PageSection, RefusalNote, ResourceState, SearchField, StateBlock, StatusChip, UiButton | - |
|   | legal.rules | `/legal/rules` | pages/legal/RulesPage.vue | T3 Register | legal | DataTable, ExplainNotes, LeadFigure, ListNotes, NothingYet, OpenableLink, OpenableName, PageSection, ReportLink, ResourceState, StatusChip, UiButton | - |
|   | legal.sources | `/legal/sources` | pages/legal/SourcesPage.vue | T3 Register | legal | ActForm, ExplainNotes, LeadFigure, PageSection, ResourceState, SegmentedTabs, StateBlock, UiButton | - |
|   | legal.tax | `/legal/tax` | pages/legal/TaxPage.vue | T3 Register | legal | AlertBanner, ClosedPart, DataTable, DateRangePill, EarlierRegistrations, FactList, FindingRows, LegalDialog, PageSection, ResourceState, SegmentedTabs, StateBlock, StatusChip, UiButton, WaitingChanges | - |
|   | legal.taxPosition | `/legal/tax-position` | pages/legal/TaxPositionPage.vue | T2 Analysis | legal | ContestedRules, CreditsTaken, DataTable, ExplainNotes, FigureStrip, FigureValue, LeadFigure, OpenableLink, PageSection, RatesTable, ResourceState, StateBlock, StatusChip, TaxPositionTabs | - |
|   | legal.otherTaxes | `/legal/other-taxes` | pages/legal/OtherTaxesPage.vue | T2 Analysis | legal | ContestedRules, CreditsTaken, DataTable, ExplainNotes, FigureStrip, FigureValue, LeadFigure, OpenableLink, OtherTaxTabs, PageSection, RatesTable, ResourceState, StateBlock | - |
|   | legal.taxLedger | `/legal/tax-ledger` | pages/legal/TaxLedgerPage.vue | T3 Register | legal | BookPicker, DataTable, DaysAway, ExplainNotes, FactList, FigureValue, LegalDialog, MoneyText, NothingYet, OpenableLink, OpenableName, OptionalSection, PageSection, RegisterAtRest, ResourceState, RowList, StandingLead, StatusChip, TaxLedgerTabs, UiButton | - |
|   | legal.taxRegistrations | `/legal/tax-registrations` | pages/legal/TaxRegistrationsPage.vue | T3 Register | legal | EachCompany, EarlierRegistrations, FactList, NothingYet, PageSection, RegisterAtRest, ResourceState, RowList, StandingLead, TablePager, TaxRegisterTabs | - |
|   | legal.entities | `/legal/entities` | pages/legal/EntitiesPage.vue | T3 Register | legal | DataTable, OnboardingList, PageSection, ResourceState, SearchField, StatusChip, UiButton | - |
|   | legal.onboarding | `/legal/onboarding` | pages/legal/OnboardingPage.vue | T7 Form and steps | legal | OnboardingList, PageSection, PlainForm, ResourceState | - |
|   | legal.risks | `/legal/risks` | pages/legal/RisksPage.vue | T3 Register | legal | DataTable, EachCompany, ExplainNotes, FigureStrip, FigureValue, FilterBar, HiddenByOpening, LeadFigure, OpenableName, PageSection, ResourceState, RiskForm, StateBlock, TablePager, UiButton, UiField, UiSelect | ForecastChart |
|   | legal.cases | `/legal/cases` | pages/legal/CasesPage.vue | T4 Work queue | legal | CaseForm, DataTable, EachCompany, FigureStrip, FilterBar, HiddenByOpening, LeadFigure, OpenableName, PageSection, ReportLink, ResourceState, StateBlock, StatusChip, TablePager, UiButton, UiField, UiSelect | - |
|   | legal.expansion | `/legal/expansion` | pages/legal/ExpansionPage.vue | T3 Register | legal | DataTable, PageSection, ResourceState, StateBlock, StudyForm, UiButton | - |
|   | legal.simulator | `/legal/simulator` | pages/legal/SimulatorPage.vue | T8 Workbench | legal | DataTable, PageSection, ResourceState, ScenarioForm, StateBlock, StatusChip, UiButton | - |
|   | legal.approvals | `/legal/approvals` | pages/legal/ApprovalsPage.vue | T4 Work queue | legal | ApprovalDialog, ApprovalTabs, ListNotes, PageSection, ResourceState, StateBlock, UiField, UiSelect | - |
|   | legal.workspace | `/legal/workspace` | pages/legal/WorkspacePage.vue | T4 Work queue | legal | AlertBanner, AskingTalk, OpenableLink, PageSection, ResourceState, RowList, WorkspaceTabs | - |
|   | legal.officer | `/legal/officer` | pages/legal/OfficerPage.vue | T11 Conversation | legal | ListNotes, ResourceState, WhoWorksOn | - |
|   | legal.thresholds | `/legal/thresholds` | pages/legal/ThresholdsPage.vue | T9 Settings | legal | ClosedPart, ContestedRules, DataTable, ExplainNotes, FigureValue, LeadFigure, ListNotes, MoneyText, PageSection, ProgressBar, ResourceState, StateBlock, StatusChip | ProgressBar |
|   | legal.governance | `/legal/governance` | pages/legal/GovernancePage.vue | T3 Register | legal | ActRegister, AuthorityRows, LegalDialog, PageSection, StandingSection, UiButton | - |
|   | legal.guardrails | `/legal/guardrails` | pages/legal/GuardrailsPage.vue | T3 Register | legal | AlertBanner, AnswerDialog, DataTable, ExplainNotes, FilterBar, HowReached, LeadFigure, OutcomeChip, PageSection, ResourceState, StateBlock, TablePager, UiButton, UiField, UiInput, UiModal, UiSelect | - |
|   | legal.documents | `/legal/documents` | pages/legal/DocumentsPage.vue | T3 Register | legal | DocumentRows, EachCompany, FigureStrip, FilterBar, LegalDialog, ListNotes, OpenableLink, PageSection, ResourceState, SearchField, StateBlock, TablePager, UiButton, UiField, UiInput, UiSelect, UploadDialog | - |
|   | legal.correspondence | `/legal/correspondence` | pages/legal/CorrespondencePage.vue | T3 Register | legal | EachCompany, FigureStrip, FilterBar, LeadFigure, ListNotes, OpenableName, PageSection, ResourceState, SearchField, StateBlock, StatusChip, TablePager, UiButton, UiField, UiInput, UiSelect | - |
|   | legal.controls | `/legal/controls` | pages/legal/ComplianceWorkspacePage.vue | T3 Register | legal | DueTable, ExplainNotes, LeadFigure, LeftOut, ListNotes, PageSection, RequirementGroups, RequirementsOfEvery, ResourceState | - |
|   | legal.technology | `/legal/technology` | pages/legal/ComplianceWorkspacePage.vue | T3 Register | legal | DueTable, ExplainNotes, LeadFigure, LeftOut, ListNotes, PageSection, RequirementGroups, RequirementsOfEvery, ResourceState | - |
|   | legal.products | `/legal/products` | pages/legal/ProductsPage.vue | T3 Register | legal | DataTable, FigureStrip, FilterBar, LeadFigure, ListNotes, NothingYet, PageSection, ProductTabs, ResourceState, SearchField, SeeToFirst, StatusChip, TablePager, UiSwitch | - |
|   | legal.industries | `/legal/industries` | pages/legal/IndustriesPage.vue | T3 Register | legal | BoxedRegion, DataTable, DatedRecords, FigureStrip, IndustryTabs, LeadFigure, LegalDialog, NothingYet, PageSection, ResourceState, SeeToFirst, UiButton | - |
|   | legal.cross-border | `/legal/cross-border` | pages/legal/CrossingsPage.vue | T3 Register | legal | CrossBorderTabs, DataTable, FigureStrip, FilterBar, FindingRows, LeadFigure, LegalDialog, ListNotes, MoneyText, NothingYet, PageSection, ResourceState, SearchField, StatusChip, TablePager, UiButton, UiField, UiSelect | - |
|   | legal.advisors | `/legal/advisors` | pages/legal/AdvisorsPage.vue | T3 Register | legal | AdvisorTabs, DataTable, FactList, LeadFigure, LegalDialog, LinkOnce, NothingYet, PageSection, ResourceState, StatusChip, UiButton | - |
|   | legal.data-rooms | `/legal/data-room` | pages/legal/DataRoomsPage.vue | T3 Register | legal | AlertBanner, DataTable, DaysAway, EachCompany, LegalDialog, NothingYet, ResourceState, StatusChip, TablePager, UiButton | - |
|   | legal.portal | `/legal/portal` | pages/legal/PortalPage.vue | T15 Gate | legal | AlertBanner, AssignedRows, DaysAway, EngagementScope, FactList, LegalDialog, NothingYet, PageSection, RefusalNote, RequestRows, ReviewRows, StandingLead, UiButton | - |
|   | legal.filings | `/legal/filings` | pages/legal/FilingsPage.vue | T3 Register | legal | DataTable, DaysAway, EachCompany, FactList, FilingsTabs, LeadFigure, ListNotes, NothingYet, OpenableLink, OpenableName, PageSection, RegisterAtRest, ReportLink, ResourceState, StatusChip, TablePager, UiButton, UiSelect | - |
|   | legal.overview | `/legal` | pages/legal/ControlTowerPage.vue | T1 Command view | legal | ConfirmedFindings, ExplainNotes, FigureStrip, PageSection, ResourceState, StateBlock | - |

## Strategy (73)

| | Page | Route | File | Type | Frame | Shared parts | Charts |
|---|---|---|---|---|---|---|---|
|   | strategy.site | `/strategy/sources/sites/:host` | pages/strategy/fetch/SitePage.vue | T5 Record | strategy | ActForm, DataTable, FactList, NothingYet, PageSection, RecordState, RefusalNote, RowList, StatusChip, UiButton | - |
|   | strategy.readPage | `/strategy/sources/pages/:page` | pages/strategy/fetch/ReadPage.vue | T5 Record | strategy | AlertBanner, DataTable, FactList, FirstFew, NothingYet, PageSection, RecordState, RefusalNote, StatusChip, UiButton | - |
|   | strategy.run | `/strategy/research/runs/:run` | pages/strategy/look/ResearchRunPage.vue | T5 Record | strategy | CenterRegion, DecisionBar, FactList, FirstFew, GapsNote, OpenableLink, RecordState, RowList, StatusChip, WhoWorksOn | - |
|   | strategy.portfolioRecord | `/strategy/portfolio/records/:record` | pages/strategy/group/RecordPage.vue | T5 Record | strategy | DecisionBar, FactList, LegalDialog, PageSection, RecordState, StatusChip, UiButton | ScoreCard, ProgressBar |
|   | strategy.request | `/strategy/decisions/requests/:request` | pages/strategy/board/RequestPage.vue | T5 Record | strategy | AlertBanner, CenterRegion, DecisionBar, FactList, FoldedPart, NothingYet, OpenableLink, RecordState, RequestSummary, RowList, SaidLines, StatusChip | - |
|   | strategy.portfolioCompare | `/strategy/portfolio/compare` | pages/strategy/group/ComparePage.vue | T10 Comparison | strategy | CenterRegion, FilterBar, GroupHead, NothingYet, PageSection, PlainForm, UiField, UiSelect | ForecastChart, BarList |
|   | strategy.portfolioCapital | `/strategy/portfolio/capital` | pages/strategy/group/CapitalPage.vue | T3 Register | strategy | CenterRegion, GroupHead, LaidOptions, LegalDialog, NothingYet, OptionRows, PageSection, TablePager, UiButton | ScoreCard, ProgressBar |
|   | strategy.portfolioRecords | `/strategy/portfolio/records` | pages/strategy/group/RecordsPage.vue | T3 Register | strategy | CenterRegion, FilterBar, GroupHead, LegalDialog, NothingHere, RowList, TablePager, UiButton, UiField, UiSelect | - |
|   | strategy.brand | `/strategy/brands/:brand` | pages/strategy/know/BrandPage.vue | T5 Record | strategy | ChangeHistory, DataTable, DecisionBar, EvidenceList, FactList, LegalDialog, NothingYet, OpenableLink, OpenedRecord, PageSection, RecordHead, ResourceState, RowList, StatusChip, UiButton | - |
|   | strategy.find | `/strategy/finds/:find` | pages/strategy/look/FindPage.vue | T5 Record | strategy | CenterRegion, DecisionBar, EvidenceList, FactList, LegalDialog, RecordState, RowList, SaidLines, ScoreCard, StatusChip, UiButton, WatchedRows | ScoreCard, ProgressBar |
|   | strategy.watchlist | `/strategy/watchlists/:watchlist` | pages/strategy/look/WatchlistPage.vue | T5 Record | strategy | CenterRegion, ChangeRows, DecisionBar, FactList, FirstFew, FoldedPart, LegalDialog, NothingYet, RecordState, RefusalNote, StatusChip, UiButton, WatchedRows | - |
|   | strategy.watched | `/strategy/watched/:item` | pages/strategy/look/WatchedPage.vue | T5 Record | strategy | CenterRegion, ChangeRows, DecisionBar, FactList, FirstFew, LegalDialog, OpenableLink, RecordState, RowList, SaidLines, StatusChip, TheRest, UiButton | - |
|   | strategy.presenceSite | `/strategy/presence/:site` | pages/strategy/presence/SitePage.vue | T5 Record | strategy | CenterRegion, FindingList, LookNow, OpenableLink, RecordState, WebLink | - |
|   | strategy.rival | `/strategy/competitors/:party` | pages/strategy/rivals/CompetitorPage.vue | T5 Record | strategy | ChangeList, OpenableLink, OutlookList, RecordState, RefusalNote, SegmentedTabs, UiButton | AnalysisChart, Sparkline, TrendChart, ScoreCard, ProgressBar |
|   | strategy.entry | `/strategy/expansion/:entry` | pages/strategy/markets/EntryPage.vue | T5 Record | strategy | CenterRegion, DecisionBar, FormerAnswers, LawCard, LegalDialog, ProjectFigures, RecordState, RowList, SaidLines, StatusChip, UiButton | ForecastChart |
|   | strategy.market | `/strategy/markets/:market` | pages/strategy/markets/MarketPage.vue | T5 Record | strategy | CenterRegion, DecisionBar, FactList, FormerAnswers, LawCard, LegalDialog, MarketEntryList, NothingYet, OpenableLink, RecordState, RowList, SaidLines, StatusChip, UiButton | ForecastChart |
|   | strategy.partner | `/strategy/partners/:party` | pages/strategy/markets/PartnerPage.vue | T5 Record | strategy | BroughtPapers, CenterRegion, ConfidenceNote, DecisionBar, FactList, LegalDialog, RecordState, RowList, SaidLines, ScoreCard, StatusChip, UiButton | ScoreCard, ProgressBar |
|   | strategy.opportunity | `/strategy/pipeline/:opportunity` | pages/strategy/chances/OpportunityPage.vue | T5 Record | strategy | LegalDialog, RecordState, SegmentedTabs, WhoWorksOn | ScoreCard, ProgressBar, StageBar |
|   | strategy.paper | `/strategy/papers/:paper` | pages/strategy/chances/PaperPage.vue | T6 Paper | strategy | LegalDialog, OpenableLink, RecordState, UiButton | ForecastChart |
|   | strategy.guardian | `/strategy/guardians/:guardian([a-z]+)` | pages/strategy/guard/GuardianPage.vue | T5 Record | strategy | AlertBanner, CenterRegion, DecisionBar, FactList, LegalDialog, OpenableLink, ResourceState, SourceTable, StateBlock, UiButton | - |
|   | strategy.incident | `/strategy/incidents/:incident` | pages/strategy/guard/IncidentPage.vue | T5 Record | strategy | ResourceState, StateBlock | TrendChart, StageBar |
|   | strategy.plan | `/strategy/plans/:plan` | pages/strategy/plans/PlanPage.vue | T5 Record | strategy | LegalDialog, ResourceState, SegmentedTabs, StateBlock, WhoWorksOn | - |
|   | strategy.analysis | `/strategy/analyses/:analysis` | pages/strategy/plans/AnalysisPage.vue | T5 Record | strategy | CenterRegion, DecisionBar, FoldedPart, LegalDialog, OpenableLink, PointList, RecordState, SaidLines, StatusChip, UiButton | ScatterPlot |
|   | strategy.capitalOption | `/strategy/capital-options/:option` | pages/strategy/group/OptionPage.vue | T5 Record | strategy | CenterFigure, DecisionBar, EvidenceList, FactList, LegalDialog, NothingYet, PageSection, ProjectFigures, RecordState, StatusChip, UiButton | - |
|   | strategy.boardSession | `/strategy/war-room/:session` | pages/strategy/board/SessionPage.vue | T5 Record | strategy | AlertBanner, CenterRegion, DecisionBar, DecisionContent, FactList, RecordState, SegmentedTabs, StatusChip | - |
|   | strategy.decision | `/strategy/decisions/:decision` | pages/strategy/board/DecisionPage.vue | T5 Record | strategy | DecisionContent, LegalDialog, RecordState, SegmentedTabs, WhoWorksOn | StageBar |
|   | strategy.brief | `/strategy/briefings/:brief` | pages/strategy/office/BriefPage.vue | T6 Paper | strategy | BriefBody, BriefHead, ResourceState, StateBlock | TrendChart |
|   | strategy.settings | `/strategy/settings` | pages/strategy/SettingsPage.vue | T9 Settings | strategy | CenterSwitch, OpenableLink, PageSection, ResourceState, StatusChip | - |
|   | strategy.sources | `/strategy/sources` | pages/strategy/fetch/SourcesPage.vue | T3 Register | strategy | AlertBanner, ClosedPart, PageSection, RefusalNote, ResourceState, StatusChip, UiButton | - |
|   | strategy.budget | `/strategy/budget` | pages/strategy/spend/BudgetPage.vue | T3 Register | strategy | FigureStrip, LeadFigure, PageSection, ResourceState, TrendChart | TrendChart |
|   | strategy.onboarding | `/strategy/onboarding` | pages/strategy/know/OnboardingPage.vue | T7 Form and steps | strategy | FoldedPart, PageSection, ProgressBar, ResourceState, RowList, UiButton, UiField, UiSelect | ProgressBar |
|   | strategy.knowledge | `/strategy/knowledge` | pages/strategy/know/KnowledgePage.vue | T3 Register | strategy | BroughtPapers, LegalDialog, PageSection, ResourceState, SectionStatements, SegmentedTabs, UiButton | - |
|   | strategy.assets | `/strategy/assets` | pages/strategy/know/AssetsPage.vue | T3 Register | strategy | LegalDialog, ResourceState, UiButton | - |
|   | strategy.brands | `/strategy/brands` | pages/strategy/know/BrandsPage.vue | T3 Register | strategy | LegalDialog, ResourceState, SegmentedTabs, UiButton | - |
|   | strategy.coverage | `/strategy/coverage` | pages/strategy/look/CoveragePage.vue | T3 Register | strategy | CenterRegion, DataTable, FactList, FilterBar, OpenableLink, StatusChip, UiField, UiSelect | - |
|   | strategy.research | `/strategy/research` | pages/strategy/look/ResearchPage.vue | T3 Register | strategy | CenterRegion, FilterBar, GapsNote, OpenableLink, RowList, TablePager, UiField, UiSelect, WaysOut | - |
|   | strategy.finds | `/strategy/finds` | pages/strategy/look/FindsPage.vue | T4 Work queue | strategy | CenterRegion, FilterBar, OpenableLink, RefusalNote, RowList, SearchField, SegmentedTabs, TablePager, UiButton, UiField, UiSelect | - |
|   | strategy.exclusions | `/strategy/exclusions` | pages/strategy/look/ExclusionsPage.vue | T3 Register | strategy | CenterRegion, DataTable, FoldedPart, LegalDialog, OpenableLink, RefusalNote, RowList, TheRest, UiButton | - |
|   | strategy.watchlists | `/strategy/watchlists` | pages/strategy/look/WatchlistsPage.vue | T3 Register | strategy | CenterRegion, ChangeRows, FilterBar, LegalDialog, NothingHere, NothingYet, OpenableLink, RowList, TablePager, UiButton, UiField, UiSelect | - |
|   | strategy.presence | `/strategy/presence` | pages/strategy/presence/PresencePage.vue | T3 Register | strategy | CenterRegion, DataTable, FactList, FindingList, GapsNote, NothingYet, OpenableLink, ResourceState, RowList, SeverityChip | - |
|   | strategy.channels | `/strategy/channels` | pages/strategy/presence/ChannelsPage.vue | T3 Register | strategy | CenterRegion, OpenableLink, RowList | - |
|   | strategy.reputation | `/strategy/reputation` | pages/strategy/presence/ReputationPage.vue | T2 Analysis | strategy | CenterRegion, DataTable, FoldedPart, LegalDialog, UiButton | - |
|   | strategy.brandScore | `/strategy/brand-score` | pages/strategy/presence/BrandScorePage.vue | T2 Analysis | strategy | CenterRegion, EvidenceDialog, ScoreCard, SegmentedTabs, UiButton | ScoreCard, ProgressBar, TrendChart |
|   | strategy.presenceAdvice | `/strategy/presence-advice` | pages/strategy/presence/PresenceAdvicePage.vue | T3 Register | strategy | - | - |
|   | strategy.rivals | `/strategy/competitors` | pages/strategy/rivals/CompetitorsPage.vue | T3 Register | strategy | CenterRegion, DataTable, FilterBar, FoldedPart, GapsNote, LegalDialog, NothingHere, OpenableLink, RowList, SearchField, SegmentedTabs, StatusChip, TablePager, UiButton, UiField, UiSelect | - |
|   | strategy.rivalsCompare | `/strategy/comparisons` | pages/strategy/rivals/ComparisonsPage.vue | T10 Comparison | strategy | CenterRegion, CompareTable, FoldedPart, GapsNote, NothingYet, OpenableLink, PickSeveral, SaidLines, SegmentedTabs, UiButton, UiField | AnalysisChart, Sparkline, TrendChart |
|   | strategy.rivalsChanges | `/strategy/changes` | pages/strategy/rivals/ChangesPage.vue | T3 Register | strategy | ChangeList, OpenableLink, OutlookList, SegmentedTabs | ForecastChart, StageBar |
|   | strategy.expansion | `/strategy/expansion` | pages/strategy/markets/ExpansionPage.vue | T3 Register | strategy | CenterRegion, FilterBar, LegalDialog, MarketEntryList, NothingYet, OpenableLink, TablePager, UiButton, UiField, UiSelect | ScoreCard, ProgressBar |
|   | strategy.markets | `/strategy/markets` | pages/strategy/markets/MarketsPage.vue | T3 Register | strategy | CenterRegion, DataTable, FilterBar, FirstFew, FoldedPart, LegalDialog, NothingYet, OpenableLink, OpenableName, RefusalNote, RowList, SearchField, TablePager, UiButton, UiField, UiSelect | - |
|   | strategy.gaps | `/strategy/gaps` | pages/strategy/markets/GapsPage.vue | T3 Register | strategy | CenterRegion, DataTable, FilterBar, LegalDialog, NothingYet, OpenableName, OpenedRecord, SearchField, StatusChip, TablePager, UiButton, UiField, UiSelect | - |
|   | strategy.partners | `/strategy/partners` | pages/strategy/markets/PartnersPage.vue | T3 Register | strategy | CenterRegion, DataTable, FilterBar, LegalDialog, NothingYet, OpenableLink, OpenableName, SearchField, StatusChip, TablePager, UiButton, UiField, UiSelect | - |
|   | strategy.opportunities | `/strategy/pipeline` | pages/strategy/chances/PipelinePage.vue | T3 Register | strategy | LegalDialog, OpenableLink, SegmentedTabs, UiButton | - |
|   | strategy.papers | `/strategy/papers` | pages/strategy/chances/PapersPage.vue | T6 Paper | strategy | CenterRegion, NothingYet, OpenableLink, PaperList, SegmentedTabs, TablePager | - |
|   | strategy.guard | `/strategy/guardians` | pages/strategy/guard/GuardiansPage.vue | T3 Register | strategy | AlertBanner, CenterRegion, DataTable, FactList, OpenCounts, OpenableLink, PageSection, SeverityChip, SourceTable, StatusChip | - |
|   | strategy.incidents | `/strategy/incidents` | pages/strategy/guard/IncidentsPage.vue | T4 Work queue | strategy | CenterRegion, DataTable, FilterBar, NothingHere, OpenableLink, SeverityChip, StatusChip, TablePager, UiField, UiSelect | - |
|   | strategy.forecasts | `/strategy/forecasts` | pages/strategy/guard/ForecastsPage.vue | T3 Register | strategy | CenterRegion, DataTable, ExplainNotes, FigureValue, StatusChip | - |
|   | strategy.remedies | `/strategy/remediation` | pages/strategy/guard/RemediesPage.vue | T3 Register | strategy | CenterRegion, DataTable, FilterBar, NothingHere, OpenableLink, StatusChip, TablePager, UiField, UiSelect | - |
|   | strategy.health | `/strategy/health` | pages/strategy/plans/HealthPage.vue | T3 Register | strategy | CenterRegion, NothingYet, ScoreCard, TrendChart | ScoreCard, ProgressBar, TrendChart |
|   | strategy.plans | `/strategy/plans` | pages/strategy/plans/PlansPage.vue | T3 Register | strategy | CenterRegion, FilterBar, LegalDialog, NothingYet, SearchField, TablePager, UiButton, UiField, UiSelect | - |
|   | strategy.objectives | `/strategy/objectives` | pages/strategy/plans/ObjectivesPage.vue | T3 Register | strategy | CenterRegion, GoalLines, NothingYet, OpenableLink | - |
|   | strategy.initiatives | `/strategy/initiatives` | pages/strategy/plans/InitiativesPage.vue | T3 Register | strategy | CenterRegion, NothingYet, OpenableLink, RoadmapBars, SegmentedTabs, WorkLines | - |
|   | strategy.analyses | `/strategy/analyses` | pages/strategy/plans/AnalysesPage.vue | T3 Register | strategy | CenterRegion, FilterBar, LegalDialog, NothingHere, RowList, TablePager, UiButton, UiField, UiSelect | - |
|   | strategy.capitalOptions | `/strategy/capital-options` | pages/strategy/group/OptionsPage.vue | T3 Register | strategy | CenterRegion, FilterBar, LegalDialog, NothingHere, OpenableLink, OptionRows, TablePager, UiButton, UiField, UiSelect | - |
|   | strategy.portfolio | `/strategy/portfolio` | pages/strategy/group/PortfolioPage.vue | T2 Analysis | strategy | CenterRegion, GroupHead, LegalDialog, UiButton | - |
|   | strategy.warRoom | `/strategy/war-room` | pages/strategy/board/WarRoomPage.vue | T4 Work queue | strategy | CenterRegion, DataTable, FilterBar, LegalDialog, NothingYet, OpenableLink, StatusChip, TablePager, UiButton, UiField, UiSelect | - |
|   | strategy.decisions | `/strategy/decisions` | pages/strategy/board/DecisionsPage.vue | T4 Work queue | strategy | LegalDialog, OpenableLink, SegmentedTabs, UiButton | - |
|   | strategy.accountability | `/strategy/accountability` | pages/strategy/board/AccountabilityPage.vue | T4 Work queue | strategy | CenterRegion, DataTable, FactList, LessonRows, NothingYet, RowList, SaidLines, StatusChip | - |
|   | strategy.briefing | `/strategy/briefing` | pages/strategy/office/BriefingPage.vue | T6 Paper | strategy | SegmentedTabs | TrendChart |
|   | strategy.office | `/strategy/office` | pages/strategy/office/OfficePage.vue | T3 Register | strategy | CenterRegion, RefusalNote, ResourceState, RowList, UiButton, UiField, UiSelect, WriteBrief | - |
|   | strategy.briefings | `/strategy/briefings` | pages/strategy/office/BriefingsPage.vue | T6 Paper | strategy | CenterRegion, DataTable, FilterBar, NothingYet, SeverityChip, TablePager, UiButton, UiField, UiInput, UiSelect, WriteBrief | - |
|   | strategy.workspace | `/strategy/workspace` | pages/strategy/cso/WorkspacePage.vue | T4 Work queue | strategy | AlertBanner, AskingTalk, CenterRegion, OpenableLink, ResourceState, RowList | - |
|   | strategy.officer | `/strategy/officer` | pages/strategy/cso/OfficerPage.vue | T11 Conversation | strategy | CenterRegion, NothingYet, OpenableLink, ResourceState, UiButton, WhoWorksOn | - |
|   | strategy.tower | `/strategy` | pages/strategy/office/TowerPage.vue | T1 Command view | strategy | SegmentedTabs | TrendChart, ProgressBar |

## AI workforce and virtual office (72)

| | Page | Route | File | Type | Frame | Shared parts | Charts |
|---|---|---|---|---|---|---|---|
|   | workforce.studio.preview | `/workforce/studio/versions/:version/preview` | pages/workforce/studio/PreviewPage.vue | T8 Workbench | workforce | DataTable, FactList, FoldedPart, OpenableLink, OpenableName, RecordState, SaysPart, StateMark, UiIcon, WaysOut, WorkforceRegion | - |
|   | workforce.studio.compare | `/workforce/studio/versions/:version/compare` | pages/workforce/studio/ComparePage.vue | T8 Workbench | workforce | OpenableLink, RecordState, StateMark, UiField, UiSelect, WorkforceRegion | - |
|   | workforce.studio.template | `/workforce/studio/templates/:template` | pages/workforce/studio/TemplatePage.vue | T8 Workbench | workforce | LegalDialog, OpenableLink, RecordState, ResourceState, RoleStands, StepsBoard, UiButton, WhoLine, WorkforceRegion | - |
|   | workforce.studio.version | `/workforce/studio/versions/:version` | pages/workforce/studio/VersionPage.vue | T8 Workbench | workforce | LegalDialog, OpenableLink, RecordState, ResourceState, RoleStands, SaysPart, StepsBoard, UiButton, WhoFace, WorkforceRegion | - |
|   | workforce.academyEmployee | `/workforce/academy/employees/:deployment` | pages/workforce/academy/AcademyEmployeePage.vue | T5 Record | workforce | AdviceReasons, FactList, FoldedPart, HoldsNow, OpenableLink, RecordState, RefusalNote, UiButton, WhoLine, WorkforceRegion | - |
|   | workforce.trial | `/workforce/academy/trials/:trial` | pages/workforce/academy/TrialPage.vue | T8 Workbench | workforce | FoldedPart, HoldsNow, OpenableLink, RecordState, StateMark, WhoLine, WorkforceRegion | - |
|   | workforce.material | `/workforce/academy/materials/:material` | pages/workforce/academy/MaterialPage.vue | T5 Record | workforce | AlertBanner, FactList, LegalDialog, OpenableLink, RecordState, StateMark, UiButton, WorkforceRegion | - |
|   | workforce.quality.item | `/workforce/quality/reviews/:review` | pages/workforce/quality/ReviewPage.vue | T5 Record | workforce | CheckRows, FoldedPart, LegalDialog, OpenableLink, RecordState, ResultInWhole, ReviewList, ReviewSaid, SaidLines, SinceWhen, UiButton, WhoLine, WorkforceRegion | - |
|   | workforce.studio.new | `/workforce/studio/new` | pages/workforce/studio/NewEmployeePage.vue | T8 Workbench | workforce | AdviceReasons, ResourceState, RoleStands, SaysPart, StepForm, UiButton, WhoFace | - |
|   | workforce.studio.templates | `/workforce/studio/templates` | pages/workforce/studio/TemplatesPage.vue | T8 Workbench | workforce | LegalDialog, OpenableLink, OpenableName, SegmentedTabs, UiButton, WorkforceRegion | - |
|   | workforce.skillReviews | `/workforce/skills/review` | pages/workforce/skills/SkillReviewsPage.vue | T3 Register | workforce | LegalDialog, UiButton, WorkforceRegion | - |
|   | workforce.materials | `/workforce/academy/materials` | pages/workforce/academy/MaterialsPage.vue | T3 Register | workforce | AcademyTabs, LegalDialog, NarrowBy, TablePager, UiButton, WorkforceRegion | - |
|   | workforce.exercises | `/workforce/academy/exercises` | pages/workforce/academy/ExercisesPage.vue | T3 Register | workforce | AcademyTabs, ExerciseForm, LegalDialog, RefusalNote, TablePager, UiButton, WorkforceRegion | - |
|   | workforce.feedback | `/workforce/academy/feedback` | pages/workforce/academy/FeedbackPage.vue | T3 Register | workforce | AcademyTabs, ExerciseForm, LegalDialog, NarrowBy, TablePager, UiButton, WorkforceRegion | - |
|   | workforce.rooms.arrange | `/workforce/rooms/arrange` | pages/workforce/arrange/ArrangePage.vue | T14 Virtual office | workforce | RefusalNote, StateBlock, UiButton, WorkforceRegion | StageBar, 3D model, drawn by hand |
|   | workforce.rooms.versions | `/workforce/rooms/versions` | pages/workforce/arrange/VersionsPage.vue | T13 Structure | workforce | HousePlan, LegalDialog, TablePager, UiButton, UiField, UiSelect, WorkforceRegion | drawn by hand |
|   | workforce.costs.budgets | `/workforce/costs/budgets` | pages/workforce/cost/BudgetsPage.vue | T3 Register | workforce | ActForm, CostTabs, FoldedPart, ResourceState, UiButton, WorkforceRegion | ProgressBar |
|   | workforce.costs.lines | `/workforce/costs/lines` | pages/workforce/cost/LinesPage.vue | T3 Register | workforce | CostTabs, DataTable, LegalDialog, MoneyText, MonthPicker, OpenableName, StatusChip, TablePager, UiButton, UiField, UiSelect, WorkforceRegion | - |
|   | workforce.costs.load | `/workforce/costs/load` | pages/workforce/cost/LoadPage.vue | T3 Register | workforce | CostTabs, DataTable, DueDay, FigureStrip, LeadFigure, OpenableName, ResourceState, StateMark, WorkforceRegion | - |
|   | workforce.quality.reviews | `/workforce/quality/reviews` | pages/workforce/quality/ReviewsPage.vue | T3 Register | workforce | QualityTabs, ReviewList, TablePager, UiButton, UiField, UiSelect, WorkforceRegion | - |
|   | workforce.quality.rules | `/workforce/quality/rules` | pages/workforce/quality/RulesPage.vue | T3 Register | workforce | DataTable, FactList, FoldedPart, LegalDialog, QualityTabs, ResourceState, SinceWhen, StateMark, UiButton, WhoLine, WorkforceRegion | - |
|   | workforce.performance.advice | `/workforce/performance/advice` | pages/workforce/quality/AdvicePage.vue | T3 Register | workforce | OpenableLink, QualityTabs, SaidLines, StateMark, WhoLine, WorkforceRegion | - |
|   | workforce.employee.look | `/workforce/employees/:deployment/look` | pages/workforce/arrange/EmployeeLookPage.vue | T3 Register | workforce | LookForm, RecordState | 3D model |
|   | workforce.employee | `/workforce/employees/:deployment` | pages/workforce/people/EmployeePage.vue | T5 Record | workforce | GiveWork, LegalDialog, MoveDialog, RecordState, SegmentedTabs, UiButton | - |
|   | workforce.person | `/workforce/people/:person` | pages/workforce/people/PersonPage.vue | T5 Record | workforce | FactList, GiveWork, LegalDialog, PageSection, RecordState, StandingMark, UiButton, WhoFace, WhoLine | ProgressBar |
|   | workforce.skill | `/workforce/skills/:skill([a-z_]+)` | pages/workforce/skills/SkillPage.vue | T5 Record | workforce | LegalDialog, OpenableLink, RecordState, SkillTerms, SkillVersions, StateMark, UiButton, WhoLine, WorkforceRegion | - |
|   | workforce.work.item | `/workforce/work/:order` | pages/workforce/work/OrderPage.vue | T5 Record | workforce | CostOf, EventLine, FoldedPart, GiveWork, LegalDialog, MessagesAbout, OpenableLink, RecordState, ResultRow, StopDialog, WorkQuality, WorkforceRegion | ProgressBar |
|   | workforce.results.item | `/workforce/results/:result` | pages/workforce/work/ResultPage.vue | T5 Record | workforce | LegalDialog, OpenableLink, RecordState, ResultAnswer, ResultBasis, ResultFigures, SinceWhen, StateMark, UiButton, WhoLine, WorkQuality, WorkforceRegion | - |
|   | workforce.tower.count | `/workforce/tower/:count([a-z]+\.[a-z_]+)` | pages/workforce/ops/CountPage.vue | T5 Record | workforce | ApprovalRow, OpenableName, OrderRow, RecordState, ScheduleRow, SinceWhen, StateMark, TablePager, WhoLine, WorkforceRegion | ProgressBar |
|   | workforce.schedules.item | `/workforce/schedules/:schedule` | pages/workforce/ops/SchedulePage.vue | T12 Calendar and timeline | workforce | DataTable, LastTime, OpenableLink, RecordState, ScheduleForm, StateMark, UiButton, WaysOut, WhoLine, WorkforceRegion | - |
|   | workforce.meetings.one | `/workforce/meetings/:meeting` | pages/workforce/talk/MeetingPage.vue | T11 Conversation | workforce | LegalDialog, MessagesAbout, RecordState, RefList, UiButton, WorkforceRegion | - |
|   | workforce.messages.one | `/workforce/messages/:message` | pages/workforce/talk/MessagePage.vue | T11 Conversation | workforce | LegalDialog, OpenableName, RecordState, UiButton, WorkforceRegion | - |
|   | workforce.lesson | `/workforce/lessons/:lesson` | pages/workforce/academy/LessonPage.vue | T5 Record | workforce | FactList, LegalDialog, LessonTold, OpenableLink, RecordState, StateMark, UiButton, WhoLine, WorkforceRegion | - |
|   | workforce.memoryItem | `/workforce/memory/:knowledge` | pages/workforce/memory/MemoryItemPage.vue | T5 Record | workforce | FactList, KnowledgeRow, LegalDialog, NothingYet, OpenableLink, OpenableName, PageSection, RecordState, UiButton | - |
|   | workforce.projects.item | `/workforce/projects/:project` | pages/workforce/chief/ProjectPage.vue | T5 Record | workforce | CostOf, EventLine, FoldedPart, LegalDialog, MessagesAbout, OpenableLink, PlanPart, PlanSteps, QuestionPart, RecordState, ResultAnswer, ResultBasis, ResultRow, WorkforceRegion | ProgressBar, StepGraph |
|   | workforce.approvals.one | `/workforce/approvals/:approval` | pages/workforce/gov/ApprovalPage.vue | T5 Record | workforce | CostOf, FactList, LegalDialog, LessonTold, OpenableLink, PageSection, RecordState, RequestSummary, StateMark, UiButton, WhoLine | ProgressBar |
|   | workforce.performance.item | `/workforce/performance/:deployment` | pages/workforce/quality/EmployeePage.vue | T5 Record | workforce | DataTable, FactList, OpenableLink, RecordState, ReviewList, UiField, UiSelect, WhoLine, WorkforceRegion | TrendChart |
|   | workforce.settings | `/workforce/settings` | pages/workforce/shell/SettingsPage.vue | T9 Settings | workforce | DataTable, LegalDialog, OpenableLink, PageSection, StateMark, UiButton, WorkforceRegion | - |
|   | workforce.office | `/workforce/office` | pages/workforce/office/OfficePage.vue | T14 Virtual office | plain | NothingYet, OpenableLink, ResourceState, SideCard, SinceWhen | ProgressBar, 3D model, drawn by hand |
|   | workforce.organisation | `/workforce/organisation` | pages/workforce/people/OrganisationPage.vue | T13 Structure | workforce | MoveDialog, NothingYet, SegmentedTabs, UiButton, WorkforceRegion | - |
|   | workforce.employees | `/workforce/employees` | pages/workforce/people/EmployeesPage.vue | T3 Register | workforce | DataTable, LevelNote, OpenableLink, SearchField, StateMark, TablePager, UiField, UiSelect, WhoLine, WorkforceRegion | - |
|   | workforce.people | `/workforce/people` | pages/workforce/people/PeoplePage.vue | T3 Register | workforce | DataTable, LegalDialog, StandingMark, UiButton, WhoLine, WorkforceRegion | - |
|   | workforce.mine | `/workforce/my-work` | pages/workforce/people/MyWorkPage.vue | T4 Work queue | workforce | LegalDialog, SegmentedTabs, UiButton, WorkforceRegion | ProgressBar |
|   | workforce.studio | `/workforce/studio` | pages/workforce/studio/StudioPage.vue | T8 Workbench | workforce | LegalDialog, NothingYet, OpenableLink, SegmentedTabs, UiButton, WorkforceRegion | - |
|   | workforce.skills | `/workforce/skills` | pages/workforce/skills/SkillsPage.vue | T3 Register | workforce | DataTable, FilterBar, OpenableLink, SearchField, SegmentedTabs, StateMark, UiButton, UiField, UiSelect, WorkforceRegion | - |
|   | workforce.work | `/workforce/work` | pages/workforce/work/WorkPage.vue | T4 Work queue | workforce | GiveWork, SegmentedTabs, UiButton, WorkforceRegion | ProgressBar |
|   | workforce.results | `/workforce/results` | pages/workforce/work/ResultsPage.vue | T3 Register | workforce | FilterBar, ResultRow, SearchField, TablePager, UiButton, UiField, UiInput, UiSelect, WorkforceRegion | - |
|   | workforce.tower | `/workforce/tower` | pages/workforce/ops/TowerPage.vue | T1 Command view | workforce | SegmentedTabs | - |
|   | workforce.day | `/workforce/day` | pages/workforce/ops/DayPage.vue | T4 Work queue | workforce | DueDay, NextTimes, OpenableLink, ResourceState, SinceWhen, StateMark, UiButton, UiField, UiInput, WorkforceRegion | - |
|   | workforce.schedules | `/workforce/schedules` | pages/workforce/ops/SchedulesPage.vue | T12 Calendar and timeline | workforce | ScheduleForm, ScheduleRow, SegmentedTabs, TablePager, UiButton, UiField, UiSelect, WorkforceRegion | - |
|   | workforce.health | `/workforce/health` | pages/workforce/ops/HealthPage.vue | T3 Register | workforce | ResourceState, SegmentedTabs | - |
|   | workforce.meetings | `/workforce/meetings` | pages/workforce/talk/MeetingsPage.vue | T11 Conversation | workforce | FilterBar, OpenableLink, SearchField, SegmentedTabs, TablePager, UiButton, WorkforceRegion | - |
|   | workforce.assistant | `/workforce/assistant` | pages/workforce/talk/AssistantPage.vue | T11 Conversation | workforce | AlertBanner, OpenableName, RefusalNote, ResourceState, StateMark, TickList, UiButton, WhoLine, WorkforceRegion | - |
|   | workforce.messages | `/workforce/messages` | pages/workforce/talk/MessagesPage.vue | T11 Conversation | workforce | FilterBar, LegalDialog, MessageRow, SegmentedTabs, TablePager, UiButton, UiField, UiSelect, WorkforceRegion | - |
|   | workforce.academy | `/workforce/academy` | pages/workforce/academy/AcademyPage.vue | T3 Register | workforce | AcademyTabs, OpenableLink, WorkforceRegion | - |
|   | workforce.lessons | `/workforce/lessons` | pages/workforce/academy/LessonsPage.vue | T3 Register | workforce | LegalDialog, NarrowBy, OpenableName, StateMark, TablePager, UiButton, WhatCame, WhoLine, WorkforceRegion | - |
|   | workforce.memory | `/workforce/memory` | pages/workforce/memory/MemoryPage.vue | T3 Register | workforce | LegalDialog, ResourceState, SegmentedTabs, UiButton | - |
|   | workforce.preferences | `/workforce/preferences` | pages/workforce/memory/PreferencesPage.vue | T9 Settings | workforce | LegalDialog, NothingYet, PageSection, RowList, UiButton, WorkforceRegion | - |
|   | workforce.publicKnowledge | `/workforce/public-knowledge` | pages/workforce/memory/PublicKnowledgePage.vue | T3 Register | workforce | FilterBar, LegalDialog, SearchField, SegmentedTabs, StateMark, TablePager, UiButton, UiField, UiSelect, WorkforceRegion | - |
|   | workforce.ask | `/workforce/ask` | pages/workforce/chief/AskPage.vue | T11 Conversation | workforce | FoldedPart, LegalDialog, PlanPart, QuestionPart, RefusalNote, SaidLines, StateBlock, UiButton, UiField, UiTextArea, WorkforceRegion | StepGraph |
|   | workforce.projects | `/workforce/projects` | pages/workforce/chief/ProjectsPage.vue | T3 Register | workforce | FilterBar, SearchField, SegmentedTabs, TablePager, UiButton, UiField, UiSelect, WorkforceRegion | ProgressBar |
|   | workforce.rooms | `/workforce/rooms` | pages/workforce/arrange/RoomsPage.vue | T13 Structure | workforce | HousePlan, OpenableLink, RefusalNote, StateBlock, UiButton, WorkforceRegion | drawn by hand |
|   | workforce.look | `/workforce/my-look` | pages/workforce/arrange/MyLookPage.vue | T3 Register | workforce | LookForm, WorkforceRegion | 3D model |
|   | workforce.costs | `/workforce/costs` | pages/workforce/cost/CostPage.vue | T2 Analysis | workforce | AlertBanner, CostTabs, LeadFigure, LegalDialog, LimitRows, MonthPicker, OpenableLink, PartsOfCost, ResourceState, SaidLines, UiButton, UsedLine, WorkforceRegion | ProgressBar |
|   | workforce.approvals | `/workforce/approvals` | pages/workforce/gov/ApprovalsPage.vue | T4 Work queue | workforce | ApprovalRow, TablePager, UiField, UiSelect, WorkforceRegion | - |
|   | workforce.governance | `/workforce/governance` | pages/workforce/gov/GovernancePage.vue | T3 Register | workforce | FoldedPart, LegalDialog, ResourceState, UiButton, WorkforceRegion | - |
|   | workforce.emergency | `/workforce/emergency` | pages/workforce/gov/EmergencyPage.vue | T4 Work queue | workforce | FoldedPart, LegalDialog, PageSection, ResourceState, RestDialog, UiButton, WorkforceRegion | - |
|   | workforce.trail | `/workforce/trail` | pages/workforce/gov/TrailPage.vue | T12 Calendar and timeline | workforce | DataTable, OpenableName, TablePager, UiField, UiInput, UiSelect, WorkforceRegion | - |
|   | workforce.quality | `/workforce/quality` | pages/workforce/quality/QualityPage.vue | T2 Analysis | workforce | DataTable, FigureStrip, LeadFigure, OpenableLink, QualityTabs, ResourceState, ReviewList, WorkforceRegion | - |
|   | workforce.performance | `/workforce/performance` | pages/workforce/quality/PerformancePage.vue | T2 Analysis | workforce | QualityTabs, UiField, UiSelect, WorkforceRegion | - |
|   | workforce.models | `/workforce/models` | pages/workforce/quality/ModelsPage.vue | T3 Register | workforce | DataTable, SegmentedTabs, StateMark, WorkforceRegion | - |
|   | workforce | `/workforce` | pages/workforce/FirstPage.vue | T14 Virtual office | plain | StateBlock | - |

## Enterprise center (V7) (66)

| | Page | Route | File | Type | Frame | Shared parts | Charts |
|---|---|---|---|---|---|---|---|
|   | enterprise.improvement.new | `/enterprise/excellence/improvements/new` | pages/enterprise/assure/BeginImprovementPage.vue | T7 Form and steps | enterprise | PlainForm, ResourceState | - |
|   | enterprise.procedure.new | `/enterprise/excellence/procedures/new` | pages/enterprise/keep/WriteProcedurePage.vue | T7 Form and steps | enterprise | PlainForm, ResourceState | - |
|   | enterprise.connect | `/enterprise/integrations/accounts/:account/connect` | pages/enterprise/connect/ConnectPage.vue | T3 Register | enterprise | LegalDialog, OpenableLink, PlainForm, PreviewResult, ResourceState, SourcesFound, StatusChip, StreamList, UiButton, WhatItAsks | - |
|   | enterprise.procedure.writing | `/enterprise/excellence/procedures/:procedure/writing` | pages/enterprise/keep/WriteProcedurePage.vue | T7 Form and steps | enterprise | PlainForm, ResourceState | - |
|   | enterprise.improvement | `/enterprise/excellence/improvements/:improvement` | pages/enterprise/assure/ImprovementPage.vue | T5 Record | enterprise | AlertBanner, FactsOf, FoldedPart, LegalDialog, NothingYet, OpenableLink, PageSection, ResourceState, RowList, UiButton | - |
|   | enterprise.connector.writing | `/enterprise/connectors/writing/:proposal` | pages/enterprise/builder/WritingPage.vue | T5 Record | enterprise | AlertBanner, LegalDialog, PageSection, ResourceState, RowList, StatusChip, UiButton | - |
|   | enterprise.connector.version | `/enterprise/connectors/written/:version` | pages/enterprise/builder/VersionPage.vue | T5 Record | enterprise | AlertBanner, ApprovalsLink, LegalDialog, NothingYet, PageSection, ResourceState, RowList, StatusChip, UiButton | - |
|   | enterprise.provider | `/enterprise/integrations/catalogue/:provider([a-z][a-z0-9_]*)` | pages/enterprise/connect/ProviderPage.vue | T5 Record | enterprise | AlertBanner, DataTable, OpenableLink, PageSection, PlainForm, ResourceState, RowList, StatusChip, WhatItAsks | - |
|   | enterprise.account | `/enterprise/integrations/accounts/:account` | pages/enterprise/connect/AccountPage.vue | T5 Record | enterprise | AlertBanner, FactList, LegalDialog, OpenableLink, PageSection, PreviewResult, RefusedList, ResourceState, RowList, RunList, SegmentedTabs, SourcesFound, StatusChip, StreamList, UiButton | - |
|   | enterprise.source | `/enterprise/integrations/sources/:source` | pages/enterprise/connect/SourcePage.vue | T5 Record | enterprise | FactList, PageSection, RefusedList, ResourceState, RunList, StreamList | - |
|   | enterprise.plan | `/enterprise/excellence/plans/:plan` | pages/enterprise/keep/PlanPage.vue | T5 Record | enterprise | AlertBanner, ApprovalsLink, FactsOf, FoldedPart, LegalDialog, NothingYet, PageSection, ResourceState, RowList, StepsOf, UiButton | - |
|   | enterprise.procedure | `/enterprise/excellence/procedures/:procedure` | pages/enterprise/keep/ProcedurePage.vue | T5 Record | enterprise | AlertBanner, ApprovalsLink, FactsOf, FoldedPart, LegalDialog, NothingYet, PageSection, ResourceState, RowList, UiButton, UiField, UiInput | - |
|   | enterprise.experiment | `/enterprise/marketing/experiments/:experiment` | pages/enterprise/marketing/ExperimentPage.vue | T5 Record | enterprise | DataTable, FactList, LegalDialog, OpenableLink, PageSection, ResourceState, StatusChip, UiButton | - |
|   | enterprise.project_plan | `/enterprise/technology/plans/:plan` | pages/enterprise/tech/PlanPage.vue | T5 Record | enterprise | ApprovalsLink, LegalDialog, PageSection, ResourceState, RowList, StatusChip, UiButton, ViewFigure | - |
|   | enterprise.alert | `/enterprise/tower/alerts/:alert([a-z][a-z._]*-\d+)` | pages/enterprise/tower/AlertPage.vue | T5 Record | enterprise | AlertBanner, FactsOf, LegalDialog, OpenableLink, PageSection, ResourceState, RowList, SaidLines, ScoreCard, StateBlock, StatusChip, UiButton, ViewFigure | ScoreCard, ProgressBar |
|   | enterprise.request | `/enterprise/tower/requests/:request` | pages/enterprise/tower/RequestPage.vue | T5 Record | enterprise | OpenableLink, ResourceState, StateBlock, WaitingChanges | - |
|   | enterprise.conflict | `/enterprise/questions/conflicts/:conflict` | pages/enterprise/trust/ConflictPage.vue | T5 Record | enterprise | CompareTable, FactList, LegalDialog, PageSection, ResourceState, StatusChip, UiButton | - |
|   | enterprise.file | `/enterprise/integrations/files/:id` | pages/enterprise/files/FilePage.vue | T5 Record | enterprise | AlertBanner, DataTable, LegalDialog, PageSection, ResourceState, StatusChip, UiButton, UiField, UiInput, UiSelect, UiTextArea | - |
|   | enterprise.connectors | `/enterprise/connectors/written` | pages/enterprise/builder/ConnectorsPage.vue | T3 Register | enterprise | ApprovalsLink, FoldedPart, LegalDialog, NothingYet, PageSection, ResourceState, RowList, UiButton | - |
|   | enterprise.catalogue | `/enterprise/integrations/catalogue` | pages/enterprise/connect/CataloguePage.vue | T3 Register | enterprise | DataTable, FilterBar, NothingYet, OpenableLink, PageSection, ResourceState, SearchField, StatusChip, UiButton, UiField, UiSelect | - |
|   | enterprise.consent | `/enterprise/connect/back` | pages/enterprise/connect/BackPage.vue | T3 Register | enterprise | OpenableLink, StateBlock | - |
|   | enterprise.hosts | `/enterprise/integrations/hosts` | pages/enterprise/connect/HostsPage.vue | T13 Structure | enterprise | LegalDialog, NothingYet, ResourceState, RowList, UiButton | - |
|   | enterprise.stops | `/enterprise/settings/stops` | pages/enterprise/connect/StopsPage.vue | T4 Work queue | enterprise | AlertBanner, LegalDialog, NothingYet, PageSection, ResourceState, RowList, UiButton | - |
|   | enterprise.keeping | `/enterprise/settings/keeping` | pages/enterprise/connect/KeepingPage.vue | T3 Register | enterprise | DataTable, LegalDialog, PageSection, ResourceState, UiButton | - |
|   | enterprise.holders | `/enterprise/settings/holders` | pages/enterprise/connect/HoldersPage.vue | T3 Register | enterprise | DataTable, OpenableLink, PageSection, ResourceState, StatusChip | - |
|   | enterprise.price_rules | `/enterprise/commerce/price-rules` | pages/enterprise/commerce/PriceRulesPage.vue | T3 Register | enterprise | ApprovalsLink, LegalDialog, NothingYet, OpenableLink, PageSection, ResourceState, RowList, UiButton, ViewFigure | - |
|   | enterprise.files | `/enterprise/integrations/files` | pages/enterprise/files/FilesPage.vue | T3 Register | enterprise | DataTable, LegalDialog, PageSection, ResourceState, StateBlock, StatusChip, UiButton, UiField, UiSelect | - |
|   | enterprise.follows | `/enterprise/events/follows` | pages/enterprise/hub/FollowsPage.vue | T3 Register | enterprise | DataTable, LegalDialog, ResourceState, UiButton | - |
|   | enterprise.things_we_need | `/enterprise/excellence/hangs-on` | pages/enterprise/keep/HangsOnPage.vue | T4 Work queue | enterprise | LegalDialog, NothingYet, OpenableLink, PageSection, ResourceState, RowList, UiButton, ViewFigure | - |
|   | enterprise.plans | `/enterprise/excellence/plans` | pages/enterprise/keep/PlansPage.vue | T3 Register | enterprise | LegalDialog, NothingYet, OpenableLink, ResourceState, RowList, UiButton | - |
|   | enterprise.experiments | `/enterprise/marketing/experiments` | pages/enterprise/marketing/ExperimentsPage.vue | T3 Register | enterprise | DataTable, FilterBar, LegalDialog, NothingYet, OpenableLink, ResourceState, StatusChip, TablePager, UiButton, UiField, UiSelect | - |
|   | enterprise.creative_themes | `/enterprise/marketing/themes` | pages/enterprise/marketing/ThemesPage.vue | T3 Register | enterprise | DataTable, FilterBar, LegalDialog, NothingYet, ResourceState, SearchField, TablePager, UiButton, UiField, UiSelect | - |
|   | enterprise.processes | `/enterprise/excellence/processes` | pages/enterprise/ops/ProcessesPage.vue | T3 Register | enterprise | FilterBar, FoldedPart, LegalDialog, NothingYet, OpenableLink, PageSection, ResourceState, UiButton, UiField, UiSelect | - |
|   | enterprise.supply_rules | `/enterprise/supply/rules` | pages/enterprise/supply/SupplyRulesPage.vue | T3 Register | enterprise | ApprovalsLink, LegalDialog, NothingYet, OpenableLink, PageSection, ResourceState, RowList, UiButton | - |
|   | enterprise.project_plans | `/enterprise/technology/plans` | pages/enterprise/tech/PlansPage.vue | T3 Register | enterprise | ApprovalsLink, LegalDialog, NothingYet, OpenableLink, PageSection, ResourceState, RowList, UiButton, ViewFigure | - |
|   | enterprise.cost_rules | `/enterprise/technology/cost-rules` | pages/enterprise/tech/CostRulesPage.vue | T3 Register | enterprise | ApprovalsLink, LegalDialog, NothingYet, OpenableLink, PageSection, ResourceState, RowList, UiButton | - |
|   | enterprise.tolerances | `/enterprise/cases/tolerances` | pages/enterprise/ties/TolerancesPage.vue | T3 Register | enterprise | DataTable, LegalDialog, OpenableLink, PageSection, RequestCard, ResourceState, UiButton, ViewFigure | - |
|   | enterprise.weights | `/enterprise/tower/weights` | pages/enterprise/tower/WeightsPage.vue | T3 Register | enterprise | AlertBanner, LegalDialog, OpenableLink, PageSection, ResourceState, RowList, StateBlock, UiButton | - |
|   | enterprise.accounts | `/enterprise/treasury/accounts` | pages/enterprise/treasury/AccountsPage.vue | T3 Register | enterprise | FilterBar, LegalDialog, NothingYet, OpenableLink, PageSection, ResourceState, RowList, TablePager, UiButton, UiField, UiSelect, ViewFigure | - |
|   | enterprise.money.way | `/enterprise/money/:kind([a-z]+)/:origin/:key` | pages/enterprise/ties/WayPage.vue | T5 Record | enterprise | CaseTable, NothingYet, PageSection, ResourceState, SideLine, TieList, ViewFigure | - |
|   | enterprise.leak | `/enterprise/leaks/:leak` | pages/enterprise/assure/LeakPage.vue | T5 Record | enterprise | AlertBanner, FactsOf, LegalDialog, OpenableLink, PageSection, ResourceState, RowList, StatusChip, UiButton, ViewFigure | - |
|   | enterprise.event | `/enterprise/events/:event` | pages/enterprise/hub/EventPage.vue | T5 Record | enterprise | FactList, LegalDialog, PageSection, ResourceState, StatusChip, UiButton | - |
|   | enterprise.match | `/enterprise/matches/:match` | pages/enterprise/links/MatchPage.vue | T5 Record | enterprise | EvidenceLines, LegalDialog, OpenableLink, PageSection, ResourceState, StatusChip, UiButton | - |
|   | enterprise.thing | `/enterprise/things/:thing` | pages/enterprise/links/ThingPage.vue | T5 Record | enterprise | LegalDialog, NothingYet, OpenableLink, PageSection, ResourceState, RowList, StatusChip, UiButton | - |
|   | enterprise.budget | `/enterprise/budgets/:version` | pages/enterprise/plan/BudgetPage.vue | T5 Record | enterprise | ApprovalsLink, DataTable, FactList, LegalDialog, PageSection, ResourceState, RowList, StatusChip, UiButton | Sparkline, StepGraph, CourseChart, WaterfallChart, ScatterPlot |
|   | enterprise.case | `/enterprise/cases/:case` | pages/enterprise/ties/CasePage.vue | T5 Record | enterprise | LegalDialog, NothingYet, PageSection, RequestCard, ResourceState, SideLine, StatusChip, TieList, UiButton, ViewFigure | - |
|   | enterprise.agreement | `/enterprise/agreements/:term` | pages/enterprise/terms/AgreementPage.vue | T5 Record | enterprise | AlertBanner, ApprovalsLink, FactsOf, LegalDialog, NothingYet, OpenableLink, PageSection, ResourceState, RowList, UiButton, ViewFigure | - |
|   | enterprise.integrations | `/enterprise/integrations` | pages/enterprise/AreaPage.vue | T2 Analysis | enterprise | OpenableLink, ResourceState, StateBlock, UiButton | Sparkline, StepGraph, CourseChart, WaterfallChart, ScatterPlot |
|   | enterprise.data | `/enterprise/data` | pages/enterprise/AreaPage.vue | T2 Analysis | enterprise | OpenableLink, ResourceState, StateBlock, UiButton | Sparkline, StepGraph, CourseChart, WaterfallChart, ScatterPlot |
|   | enterprise.marketing | `/enterprise/marketing` | pages/enterprise/AreaPage.vue | T2 Analysis | enterprise | OpenableLink, ResourceState, StateBlock, UiButton | Sparkline, StepGraph, CourseChart, WaterfallChart, ScatterPlot |
|   | enterprise.commerce | `/enterprise/commerce` | pages/enterprise/AreaPage.vue | T2 Analysis | enterprise | OpenableLink, ResourceState, StateBlock, UiButton | Sparkline, StepGraph, CourseChart, WaterfallChart, ScatterPlot |
|   | enterprise.treasury | `/enterprise/treasury` | pages/enterprise/AreaPage.vue | T2 Analysis | enterprise | OpenableLink, ResourceState, StateBlock, UiButton | Sparkline, StepGraph, CourseChart, WaterfallChart, ScatterPlot |
|   | enterprise.supply | `/enterprise/supply` | pages/enterprise/AreaPage.vue | T2 Analysis | enterprise | OpenableLink, ResourceState, StateBlock, UiButton | Sparkline, StepGraph, CourseChart, WaterfallChart, ScatterPlot |
|   | enterprise.technology | `/enterprise/technology` | pages/enterprise/AreaPage.vue | T2 Analysis | enterprise | OpenableLink, ResourceState, StateBlock, UiButton | Sparkline, StepGraph, CourseChart, WaterfallChart, ScatterPlot |
|   | enterprise.excellence | `/enterprise/excellence` | pages/enterprise/AreaPage.vue | T2 Analysis | enterprise | OpenableLink, ResourceState, StateBlock, UiButton | Sparkline, StepGraph, CourseChart, WaterfallChart, ScatterPlot |
|   | enterprise.settings | `/enterprise/settings` | pages/enterprise/SettingsPage.vue | T9 Settings | enterprise | CenterSwitch, OpenableLink, PageSection, ResourceState, RowList | - |
|   | enterprise.events | `/enterprise/events` | pages/enterprise/hub/EventsPage.vue | T3 Register | enterprise | DataTable, FilterBar, LegalDialog, NothingYet, ResourceState, StatusChip, TablePager, UiButton, UiField, UiInput, UiSelect | - |
|   | enterprise.messages | `/enterprise/messages` | pages/enterprise/hub/MessagesPage.vue | T11 Conversation | enterprise | DataTable, FilterBar, LegalDialog, NothingYet, PageSection, ResourceState, StatusChip, TablePager, UiButton, UiField, UiSelect | - |
|   | enterprise.matches | `/enterprise/matches` | pages/enterprise/links/MatchesPage.vue | T4 Work queue | enterprise | FilterBar, LegalDialog, NothingYet, ResourceState, TablePager, UiButton, UiField, UiSelect | - |
|   | enterprise.budgets | `/enterprise/budgets` | pages/enterprise/plan/BudgetsPage.vue | T2 Analysis | enterprise | ApprovalsLink, LegalDialog, MoneyText, NothingYet, OpenableLink, PageSection, ResourceState, RowList, UiButton | - |
|   | enterprise.agreements | `/enterprise/agreements` | pages/enterprise/terms/AgreementsPage.vue | T3 Register | enterprise | AlertBanner, ApprovalsLink, FoldedPart, LegalDialog, NothingYet, OpenableLink, PageSection, ResourceState, RowList, UiButton, UiField, UiSelect | - |
|   | enterprise.cases | `/enterprise/cases` | pages/enterprise/ties/CasesPage.vue | T4 Work queue | enterprise | CaseTable, FilterBar, NothingYet, OpenableLink, ResourceState, TablePager, UiButton, UiField, UiSelect, ViewFigure | - |
|   | enterprise.money | `/enterprise/money` | pages/enterprise/ties/MoneyPage.vue | T3 Register | enterprise | DataTable, NothingYet, PageSection, ResourceState, SideLine, UiButton, UiField, UiInput, ViewFigure | - |
|   | enterprise.questions | `/enterprise/questions` | pages/enterprise/trust/QuestionsPage.vue | T4 Work queue | enterprise | FilterBar, LegalDialog, NothingYet, PageSection, ResourceState, RowList, TablePager, UiButton, UiField, UiSelect | - |
|   | enterprise.authority | `/enterprise/authority` | pages/enterprise/trust/AuthorityPage.vue | T13 Structure | enterprise | FoldedPart, LegalDialog, NothingYet, PageSection, ResourceState, RowList, UiButton | - |
|   | enterprise | `/enterprise` | pages/enterprise/AreaPage.vue | T1 Command view | enterprise | OpenableLink, ResourceState, StateBlock, UiButton | Sparkline, StepGraph, CourseChart, WaterfallChart, ScatterPlot |

## Settings and administration (20)

| | Page | Route | File | Type | Frame | Shared parts | Charts |
|---|---|---|---|---|---|---|---|
|   | admin.recovery | `/admin/recoveries/:recovery` | pages/admin/RecoveryPage.vue | T5 Record | plain | ActDialog, AskedOfYou, FactList, PageHeader, PageSection, RecoveryLink, RefusalNote, ResourceState, RowList, StateBlock, StatusChip, UiButton | - |
|   | admin.users | `/admin/users` | pages/admin/UsersPage.vue | T3 Register | plain | AlertBanner, CopyButton, DataTable, PageHeader, StatusChip, UiButton, UiCard, UiField, UiInput, UiModal, UiSelect, UiSwitch | - |
|   | admin.permissions | `/admin/permissions` | pages/admin/PermissionCenterPage.vue | T9 Settings | plain | AlertBanner, PageHeader, SegmentedTabs, StateBlock, StatusChip, UiButton, UiCard, UiField, UiSelect | - |
|   | admin.recoveries | `/admin/recoveries` | pages/admin/RecoveriesPage.vue | T3 Register | plain | ActForm, AlertBanner, DataTable, PageHeader, RecoveryLink, ResourceState, StatusChip, TablePager, UiButton, UiCard | - |
|   | admin.files | `/admin/files` | pages/admin/FilesSetAsidePage.vue | T3 Register | plain | ActForm, AlertBanner, DataTable, FactList, PageHeader, PageSection, ResourceState, StatusChip, TablePager, UiButton | - |
|   | admin.roles | `/admin/roles` | pages/admin/RolesPage.vue | T9 Settings | plain | AlertBanner, PageHeader, StateBlock, StatusChip, UiButton, UiCard, UiField, UiInput, UiModal, UiSwitch | - |
|   | admin.companies | `/admin/companies` | pages/admin/CompaniesPage.vue | T9 Settings | plain | AlertBanner, PageHeader, StateBlock, StatusChip, UiButton, UiCard, UiField, UiInput, UiSwitch | - |
|   | admin.odoo | `/admin/odoo` | pages/admin/OdooPage.vue | T9 Settings | plain | AccountHealth, AlertBanner, PageHeader, StateBlock, StatusChip, UiButton, UiCard, UiField, UiInput, UiModal, UiSwitch | - |
|   | admin.sync | `/admin/sync` | pages/admin/SyncPage.vue | T9 Settings | plain | AccountHealth, AlertBanner, DataTable, FirstFew, PageHeader, StateBlock, StatusChip, UiButton, UiCard, UiSelect | - |
|   | admin.brands | `/admin/brands` | pages/admin/BrandsPage.vue | T9 Settings | plain | PageHeader, StateBlock, StatusChip, UiButton, UiCard, UiField, UiInput, UiModal, UiSelect | - |
|   | admin.thresholds | `/admin/thresholds` | pages/admin/ThresholdsPage.vue | T9 Settings | plain | AlertBanner, ClosedPart, DataTable, PageHeader, StateBlock, StatusChip, UiButton, UiCard, UiField, UiInput, UiModal, UiSelect, UiSwitch | - |
|   | admin.ai | `/admin/ai` | pages/admin/AiPage.vue | T9 Settings | plain | AlertBanner, PageHeader, ProgressBar, StateBlock, StatusChip, UiButton, UiCard, UiField, UiInput, UiModal, UiSelect, UiSwitch | ProgressBar |
|   | admin.benchmarks | `/admin/benchmarks` | pages/admin/BenchmarksPage.vue | T10 Comparison | plain | AlertBanner, DataTable, PageHeader, SegmentedTabs, StateBlock, StatusChip, UiButton, UiCard, UiField | - |
|   | admin.dataQuality | `/admin/data-quality` | pages/admin/DataQualityPage.vue | T3 Register | plain | OpenableLink, PageHeader, SegmentedTabs, StateBlock, StatusChip, UiButton, UiCard | - |
|   | admin.reconciliation | `/admin/reconciliation` | pages/admin/ReconciliationPage.vue | T6 Paper | plain | AlertBanner, DataTable, MoneyText, PageHeader, ProgressBar, StateBlock, StatusChip, UiButton, UiCard, UiSelect | ProgressBar |
|   | admin.accounts | `/admin/accounts` | pages/admin/AccountCategoriesPage.vue | T9 Settings | plain | AlertBanner, PageHeader, SegmentedTabs, StateBlock, StatusChip, UiButton, UiCard, UiField, UiSelect | - |
|   | admin.audit | `/admin/audit` | pages/admin/AuditLogPage.vue | T12 Calendar and timeline | plain | AlertBanner, DataTable, PageHeader, StatusChip, TablePager, UiCard, UiField, UiInput, UiSelect | - |
|   | admin.errors | `/admin/errors` | pages/admin/ErrorsPage.vue | T3 Register | plain | AlertBanner, DataTable, PageHeader, StateBlock, StatusChip, UiButton, UiCard, UiField, UiInput, UiSelect | - |
|   | admin.integrations | `/admin/integrations` | pages/admin/IntegrationsPage.vue | T9 Settings | plain | AlertBanner, PageHeader, StateBlock, StatusChip, UiButton, UiCard, UiField, UiInput, UiSwitch | - |
|   | settings | `/settings` | pages/SettingsPage.vue | T9 Settings | plain | ActDialog, FirstFew, PageHeader, PlainForm, StateBlock, StatusChip, UiButton, UiCard | - |

# Phone

## Entrance (11)

| | Screen | File | Shared parts | Charts |
|---|---|---|---|---|
|   | LockScreen | screens/lock_screen.dart | - | - |
|   | LoginScreen | screens/login_screen.dart | - | - |
|   | TwoFactorScreen | screens/login_screen.dart | - | - |
|   | ForcePasswordScreen | screens/password_screen.dart | - | - |
|   | SecondFactorScreen | screens/second_factor_screen.dart | SectionedPage, SectionCard, StatusChip, ScreenTitle | - |
|   | SetupScreen | screens/setup_screen.dart | - | - |
|   | ShellScreen | screens/shell_screen.dart | OwnPage | - |
|   | UnreachedScreen | screens/unreached_screen.dart | - | - |
|   | UpdateScreen | screens/update_screen.dart | - | - |
|   | WayBackScreen | screens/way_back_screens.dart | StateBlock, PanelSkeleton | - |
|   | StopRecoveryScreen | screens/way_back_screens.dart | - | - |

## Dashboard and analysis (24)

| | Screen | File | Shared parts | Charts |
|---|---|---|---|---|
|   | SalesScreen | screens/analytics_screens.dart | SectionCard, MetricGrid, MetricTile | TrendChart, RankingPanel, TradingCalendar |
|   | FinanceScreen | screens/analytics_screens.dart | SectionCard, StatusChip, MetricGrid, MetricTile, MoneyText | - |
|   | InventoryScreen | screens/analytics_screens.dart | SectionCard, StatusChip, MetricGrid, MetricTile | - |
|   | ConcentrationScreen | screens/concentration_screen.dart | AsyncView, SectionCard, FigureRow, StateBlock, PanelSkeleton, ScreenTitle | ProgressBar, CustomPaint |
|   | DashboardScreen | screens/dashboard_screen.dart | SectionCard, StatusChip, MetricGrid, MetricTile, StateBlock, ScreenTitle, MoneyText, FactsLine | TrendChart, ProgressBar |
|   | DashboardsScreen | screens/dashboards_screen.dart | AsyncView, ScreenTitle | - |
|   | DecisionsScreen | screens/decisions_screen.dart | AsyncView, SectionCard, FigureRow, StatusChip, StateBlock | - |
|   | DefinitionsScreen | screens/definitions_screen.dart | AsyncView, StateBlock | - |
|   | ExplorerScreen | screens/explorer_screen.dart | AsyncView, SectionCard, StateBlock, PanelSkeleton, ScreenTitle, FactsLine | - |
|   | ExportsScreen | screens/exports_screen.dart | AsyncView, SectionCard, StatusChip, StateBlock | - |
|   | _FilterSheet | screens/filter_sheet.dart | - | - |
|   | InsightsScreen | screens/insights_screen.dart | AsyncView, SectionCard, StatusChip, StateBlock, ScreenTitle | - |
|   | OrdersScreen | screens/list_screens.dart | FigureRow, StatusChip, MoneyText | - |
|   | InvoicesScreen | screens/list_screens.dart | FigureRow, StatusChip, MoneyText | - |
|   | ProductsScreen | screens/list_screens.dart | StatusChip, MoneyText | - |
|   | ReauthSheet | screens/reauth_sheet.dart | - | - |
|   | RecordDetailScreen | screens/record_detail_screens.dart | OwnPage, SectionCard, StatusChip, StateBlock, ScreenTitle, MoneyText, FactsLine | - |
|   | ReportsScreen | screens/reports_screen.dart | AsyncView, SectionCard, StatusChip, StateBlock, PanelSkeleton, ScreenTitle, MoneyText, FactsLine | - |
|   | SearchScreen | screens/search_screen.dart | StateBlock, PanelSkeleton | - |
|   | StatisticsScreen | screens/statistics_screen.dart | AsyncView, SectionCard, StateBlock, ScreenTitle | - |
|   | PanelScreen | screens/statistics_screen.dart | AsyncView, SectionCard, StateBlock, ScreenTitle | - |
|   | SubscriptionsScreen | screens/subscriptions_screen.dart | AsyncView, SectionCard, StateBlock, ScreenTitle, MoneyText, FactsLine | TrendChart |
|   | TargetsScreen | screens/targets_screen.dart | AsyncView, StatusChip, StateBlock, MoneyText | - |
|   | _TargetSheet | screens/targets_screen.dart | - | - |

## Forecasts and planning (4)

| | Screen | File | Shared parts | Charts |
|---|---|---|---|---|
|   | BudgetsScreen | screens/budgets_screen.dart | AsyncView, SectionCard, StatusChip, MetricGrid, MetricTile, StateBlock | ProgressBar |
|   | OutlookScreen | screens/outlook_screen.dart | AsyncView, SectionCard, ScreenTitle, FactsLine | ForecastChart |
|   | ReorderScreen | screens/reorder_screen.dart | AsyncView, SectionCard, StatusChip, StateBlock, ScreenTitle | - |
|   | WhatIfScreen | screens/what_if_screen.dart | SectionCard, StatusChip, MetricGrid, MetricTile, StateBlock, PanelSkeleton | CustomPaint |

## Finance (13)

| | Screen | File | Shared parts | Charts |
|---|---|---|---|---|
|   | AccountKindsScreen | screens/account_kinds_screen.dart | AsyncView, FigureRow, StatusChip, StateBlock, ScreenTitle, MoneyText | - |
|   | GroupEntriesScreen | screens/consolidation/entries_screen.dart | - | - |
|   | GroupPage | screens/consolidation/group_pieces.dart | SectionedPage, FigureRow, ScreenTitle | - |
|   | GroupScreen | screens/consolidation/group_screen.dart | - | - |
|   | GroupsScreen | screens/consolidation/groups_screen.dart | SectionedPage, ScreenTitle | - |
|   | GroupLineScreen | screens/consolidation/line_screen.dart | SectionCard, FigureRow, LeadFigure | - |
|   | GroupMatchesScreen | screens/consolidation/matches_screen.dart | - | - |
|   | PaperScreen | screens/consolidation/paper_screen.dart | - | - |
|   | GroupPartScreen | screens/consolidation/part_screen.dart | LeadFigure | - |
|   | _AskSheet | screens/consolidation/report_asking.dart | - | - |
|   | GroupReportScreen | screens/consolidation/report_screen.dart | LeadFigure, FigureStrip | - |
|   | GroupReportsScreen | screens/consolidation/reports_screen.dart | - | - |
|   | VersionsScreen | screens/consolidation/versions_screen.dart | - | - |

## Treasury (1)

| | Screen | File | Shared parts | Charts |
|---|---|---|---|---|
|   | CashFlowScreen | screens/cash_flow_screen.dart | AsyncView, SectionCard, FigureRow, StatusChip, ScreenTitle | TrendChart |

## Customers (2)

| | Screen | File | Shared parts | Charts |
|---|---|---|---|---|
|   | CustomersScreen | screens/customers_screen.dart | AsyncView, SectionCard, FigureRow, StateBlock, ScreenTitle, MoneyText | - |
|   | CustomerDetailScreen | screens/customers_screen.dart | OwnPage, SectionCard, MetricGrid, MetricTile, StateBlock, MoneyText | - |

## Supply (7)

| | Screen | File | Shared parts | Charts |
|---|---|---|---|---|
|   | PaymentsScreen | screens/logistics_screens.dart | FigureRow, StatusChip, MoneyText | - |
|   | DeliveriesScreen | screens/logistics_screens.dart | FigureRow, StatusChip | - |
|   | StockScreen | screens/logistics_screens.dart | StatusChip, MoneyText | - |
|   | PurchaseOrdersScreen | screens/purchase_orders_screen.dart | FigureRow, StatusChip, ScreenTitle, MoneyText | - |
|   | PurchaseOrderDetailScreen | screens/purchase_orders_screen.dart | OwnPage, SectionCard, StatusChip, StateBlock, MoneyText | - |
|   | SuppliersScreen | screens/suppliers_screen.dart | FigureRow, ScreenTitle | - |
|   | SupplierDetailScreen | screens/suppliers_screen.dart | OwnPage, SectionCard, MetricGrid, MetricTile, StateBlock, MoneyText | - |

## AI assistant and notices (5)

| | Screen | File | Shared parts | Charts |
|---|---|---|---|---|
|   | _AskSheet | screens/ask_sheet.dart | StateBlock | - |
|   | AttachmentSheet | screens/assistant_files.dart | - | - |
|   | AssistantScreen | screens/assistant_screen.dart | AsyncView, SectionCard, StateBlock | - |
|   | ConversationScreen | screens/assistant_screen.dart | StatusChip, StateBlock, PanelSkeleton, ScreenTitle, FactsLine | - |
|   | NotificationsScreen | screens/notifications_screen.dart | ScreenTitle | - |

## Legal: audit and closing (19)

| | Screen | File | Shared parts | Charts |
|---|---|---|---|---|
|   | AuditCheckScreen | screens/legal/audit_check_screen.dart | FigureRow, StatusChip, MoneyText | - |
|   | _StartSheet | screens/legal/audit_comparison_screen.dart | - | - |
|   | AuditComparisonScreen | screens/legal/audit_comparison_screen.dart | FigureStrip | - |
|   | AuditDutiesScreen | screens/legal/audit_duties_screen.dart | SectionCard, StatusChip | - |
|   | AuditFindingScreen | screens/legal/audit_finding_screen.dart | SectionCard, StatusChip, MoneyText | - |
|   | CorrectionSheet | screens/legal/audit_finding_screen.dart | - | - |
|   | _ExplainSheet | screens/legal/audit_finding_screen.dart | - | - |
|   | AuditPage | screens/legal/audit_pieces.dart | SectionedPage, ScreenTitle | - |
|   | AuditRecordPage | screens/legal/audit_pieces.dart | FigureRow, StatusChip, LeadFigure, StateBlock, MoneyText | ProgressBar |
|   | AuditScreen | screens/legal/audit_screen.dart | LegalPage, StateBlock | - |
|   | _FileSheet | screens/legal/audit_screen.dart | - | - |
|   | AuditYearScreen | screens/legal/audit_year_screen.dart | - | - |
|   | _LookBackSheet | screens/legal/audit_year_screen.dart | - | - |
|   | OwnFindingScreen | screens/legal/closing_finding_screen.dart | - | - |
|   | ClosingFindingScreen | screens/legal/closing_finding_screen.dart | FigureRow, StateBlock, MoneyText | - |
|   | ClosingCleanChecksScreen | screens/legal/closing_finding_screen.dart | - | - |
|   | ClosingPeopleScreen | screens/legal/closing_people_screen.dart | LegalPage | - |
|   | ClosingPeriodScreen | screens/legal/closing_period_screen.dart | - | - |
|   | ClosingScreen | screens/legal/closing_screen.dart | LegalPage, LeadFigure, StateBlock | - |

## Legal and compliance (152)

| | Screen | File | Shared parts | Charts |
|---|---|---|---|---|
|   | AccountRolesScreen | screens/legal/account_roles_screen.dart | SectionedPage, ScreenTitle | - |
|   | ActSheet | screens/legal/act_sheet.dart | FigureRow | - |
|   | FormSheet | screens/legal/act_sheet.dart | - | - |
|   | ActivityScreen | screens/legal/activity_screen.dart | FigureRow | - |
|   | ReviewScreen | screens/legal/advice_screens.dart | - | - |
|   | RequestScreen | screens/legal/advice_screens.dart | - | - |
|   | AdviserScreen | screens/legal/adviser_screen.dart | - | - |
|   | AdvisersScreen | screens/legal/advisers_screen.dart | LegalPage | - |
|   | AgreementScreen | screens/legal/agreement_screen.dart | FigureRow, FigureStrip | - |
|   | AgreementsScreen | screens/legal/agreements_screen.dart | LegalPage, LeadFigure | - |
|   | AmountPartsScreen | screens/legal/amount_parts_screen.dart | SectionedPage, FigureRow, LeadFigure, ScreenTitle | - |
|   | ApprovalSheet | screens/legal/approval_sheet.dart | StatusChip | - |
|   | ApprovalsScreen | screens/legal/approvals_screen.dart | LegalPage, StateBlock | - |
|   | PortalRoomScreen | screens/legal/assigned_pieces.dart | SectionedPage, ScreenTitle | - |
|   | CalendarScreen | screens/legal/calendar_screen.dart | LegalPage, LeadFigure, StateBlock | - |
|   | CaseScreen | screens/legal/case_screen.dart | StatusChip, LeadFigure | - |
|   | CasesScreen | screens/legal/cases_screen.dart | LegalPage, StatusChip, LeadFigure, FigureStrip, StateBlock | - |
|   | CenterSettingsScreen | screens/legal/center_settings_screen.dart | LegalPage | - |
|   | ChangeScreen | screens/legal/change_screen.dart | StatusChip, LeadFigure | - |
|   | AskSheet | screens/legal/choosing.dart | - | - |
|   | _ChooseSheet | screens/legal/choosing.dart | - | - |
|   | CompaniesScreen | screens/legal/companies_screen.dart | LegalPage, FigureRow, StateBlock | - |
|   | BookScreen | screens/legal/company_books.dart | SectionCard, FigureRow | - |
|   | CompanyDayScreen | screens/legal/company_day_screen.dart | SectionedPage, StateBlock, ScreenTitle | - |
|   | BoxSheet | screens/legal/company_forms.dart | - | - |
|   | _ChoiceSheet | screens/legal/company_forms.dart | - | - |
|   | CompanyLawSearchScreen | screens/legal/company_law_search_screen.dart | LegalPage, StatusChip, StateBlock | - |
|   | CompanyLifeScreen | screens/legal/company_life_screen.dart | FigureRow | - |
|   | MonthScreen | screens/legal/company_months.dart | - | - |
|   | EntrySheet | screens/legal/company_months.dart | SectionCard, FigureRow | - |
|   | CompanyPartScreen | screens/legal/company_part_screen.dart | SectionCard, FigureRow | - |
|   | ComplianceAreaScreen | screens/legal/compliance_area_screen.dart | LegalPage | - |
|   | QuestionSheet | screens/legal/compliance_form.dart | Loadable, StateBlock, PanelSkeleton | - |
|   | _PickSheet | screens/legal/compliance_form.dart | - | - |
|   | ComplianceRecordPage | screens/legal/compliance_pieces.dart | SectionedPage, FigureRow, StateBlock, ScreenTitle | - |
|   | ComplianceEntryScreen | screens/legal/compliance_record_screen.dart | SectionCard, MoneyText | - |
|   | ComplianceRequirementScreen | screens/legal/compliance_requirement_screen.dart | SectionCard | - |
|   | ComplianceScreen | screens/legal/compliance_screen.dart | LegalPage, LeadFigure | - |
|   | ComplianceRunScreen | screens/legal/compliance_workflows.dart | SectionCard | - |
|   | ContractTextScreen | screens/legal/contract_text_screen.dart | FigureRow, LeadFigure | - |
|   | ContractTextsScreen | screens/legal/contract_texts_screen.dart | LegalPage | - |
|   | ContractWritingScreen | screens/legal/contract_writing.dart | ScreenTitle | - |
|   | ControlTowerScreen | screens/legal/control_tower_screen.dart | LegalPage, LeadFigure, FigureStrip, StateBlock | - |
|   | CorrespondenceScreen | screens/legal/correspondence_screen.dart | LegalPage, LeadFigure, StateBlock | - |
|   | CrossBorderScreen | screens/legal/cross_border_screen.dart | LegalPage, FigureRow, LeadFigure, FigureStrip | - |
|   | CrossingScreen | screens/legal/crossing_screen.dart | - | - |
|   | CustomReportScreen | screens/legal/custom_report_screen.dart | FigureRow, StatusChip, LeadFigure | - |
|   | DataRoomScreen | screens/legal/data_room_screen.dart | - | - |
|   | DataRoomsScreen | screens/legal/data_rooms_screen.dart | LegalPage, StateBlock | - |
|   | DealingsScreen | screens/legal/dealings_screen.dart | LegalPage, FigureRow, LeadFigure, FigureStrip | - |
|   | DealingRecordsScreen | screens/legal/dealings_screen.dart | SectionedPage | - |
|   | DecisionScreen | screens/legal/decision_screen.dart | SectionCard, FigureRow | - |
|   | DiscoveryScreen | screens/legal/discovery_screen.dart | LegalPage, LeadFigure, FigureStrip, StateBlock | - |
|   | LinkSheet | screens/legal/document_acts.dart | - | - |
|   | DocumentScreen | screens/legal/document_screen.dart | StatusChip, LeadFigure | - |
|   | DocumentsScreen | screens/legal/documents_screen.dart | LegalPage, StateBlock | - |
|   | DutyScreen | screens/legal/duty_screen.dart | StatusChip | - |
|   | EngagementScreen | screens/legal/engagement_screen.dart | - | - |
|   | EntitiesComparedScreen | screens/legal/entities_compared_screen.dart | LegalPage, SectionCard, FigureStrip | - |
|   | EntitiesScreen | screens/legal/entities_screen.dart | LegalPage, SectionCard, FigureRow, FigureStrip | - |
|   | EntityAccessScreen | screens/legal/entity_access_screen.dart | FigureRow, StatusChip | - |
|   | EntityFileScreen | screens/legal/entity_file_screen.dart | SectionedPage, SectionCard, LeadFigure, StateBlock, ScreenTitle | - |
|   | EverybodysWorkScreen | screens/legal/everybodys_work_screen.dart | LegalPage, LeadFigure, StateBlock | - |
|   | ExecutiveReviewScreen | screens/legal/executive_review_screen.dart | FigureRow | - |
|   | ExecutiveReviewsScreen | screens/legal/executive_reviews_screen.dart | LegalPage, StateBlock | - |
|   | ExpansionScreen | screens/legal/expansion_screen.dart | LegalPage, StateBlock | - |
|   | ExpansionStudyScreen | screens/legal/expansion_study_screen.dart | FigureRow, StatusChip, LeadFigure | - |
|   | ExpansionSubjectScreen | screens/legal/expansion_subject_screen.dart | SectionedPage, FigureRow, ScreenTitle | - |
|   | FilingAdjustmentsScreen | screens/legal/filing_adjustments_screen.dart | LegalPage, StateBlock, MoneyText | - |
|   | FilingReportsScreen | screens/legal/filing_reports_screen.dart | LegalPage | - |
|   | FilingScreen | screens/legal/filing_screen.dart | FigureRow | - |
|   | FilingsScreen | screens/legal/filings_screen.dart | LegalPage, LeadFigure, StateBlock | - |
|   | PickSheet | screens/legal/form_asks.dart | - | - |
|   | FoundPagesScreen | screens/legal/found_pages_screen.dart | LegalPage, StatusChip, StateBlock | - |
|   | GovernanceScreen | screens/legal/governance_screen.dart | LegalPage, FigureRow | - |
|   | GuardrailDecisionScreen | screens/legal/guardrail_decision_screen.dart | FigureRow, StatusChip | - |
|   | WhyScreen | screens/legal/guardrail_pieces.dart | SectionedPage, ScreenTitle | - |
|   | AnswerSheet | screens/legal/guardrail_pieces.dart | - | - |
|   | GuardrailPolicyScreen | screens/legal/guardrail_policy_screen.dart | SectionCard, FigureRow, StatusChip | - |
|   | GuardrailsScreen | screens/legal/guardrails_screen.dart | LegalPage, LeadFigure | - |
|   | InboxScreen | screens/legal/inbox_screen.dart | LegalPage, StatusChip, LeadFigure, StateBlock | - |
|   | IndustriesScreen | screens/legal/industries_screen.dart | LegalPage, FigureRow, LeadFigure, FigureStrip | - |
|   | IndustryCoverageScreen | screens/legal/industry_coverage_screen.dart | FigureRow, LeadFigure | - |
|   | JurisdictionScreen | screens/legal/jurisdiction_screen.dart | LegalPage, StatusChip, LeadFigure, StateBlock | - |
|   | JurisdictionsScreen | screens/legal/jurisdictions_screen.dart | LegalPage, StatusChip, LeadFigure, StateBlock | - |
|   | LawSearchScreen | screens/legal/law_search_screen.dart | LegalPage, StatusChip, StateBlock | - |
|   | LegalHistoryScreen | screens/legal/legal_history_screen.dart | LegalPage | - |
|   | LegalPage | screens/legal/legal_page.dart | CenterFrame, LegalPage, StateBlock | - |
|   | LetterScreen | screens/legal/letter_screen.dart | - | - |
|   | WritingScreen | screens/legal/letter_writing.dart | ScreenTitle | - |
|   | SourceSheet | screens/legal/letter_writing.dart | - | - |
|   | PlainPage | screens/legal/market_pieces.dart | SectionedPage, SectionCard, FigureRow, StatusChip, ScreenTitle | - |
|   | MonitoringScreen | screens/legal/monitoring_screen.dart | LegalPage, LeadFigure, StateBlock | - |
|   | SubjectScreen | screens/legal/monitoring_screen.dart | FigureStrip, StateBlock | - |
|   | OfficerRunScreen | screens/legal/officer_run_screen.dart | FigureRow, StatusChip | - |
|   | OfficerScreen | screens/legal/officer_screen.dart | LegalPage, FigureRow | - |
|   | OnboardingScreen | screens/legal/onboarding_screen.dart | LegalPage, SectionCard | - |
|   | OnboardingStepsScreen | screens/legal/onboarding_steps_screen.dart | SectionedPage, SectionCard, StateBlock, ScreenTitle | ProgressBar |
|   | OtherTaxesScreen | screens/legal/other_taxes_screen.dart | LegalPage, SectionCard, FigureRow, LeadFigure | - |
|   | OutsideScreen | screens/legal/outside_screen.dart | LegalPage, FigureRow, LeadFigure, StateBlock | - |
|   | PackScreen | screens/legal/pack_screen.dart | FigureRow, StatusChip, LeadFigure, FigureStrip | - |
|   | _PlaceSheet | screens/legal/place_acts.dart | - | - |
|   | PortalScreen | screens/legal/portal_screen.dart | SectionedPage, StateBlock, ScreenTitle | - |
|   | PortalReportsScreen | screens/legal/portal_screen.dart | SectionedPage, ScreenTitle | - |
|   | PortalPartScreen | screens/legal/portal_screen.dart | SectionedPage, StateBlock, ScreenTitle | - |
|   | PresenceScreen | screens/legal/presence_screen.dart | LegalPage, LeadFigure | - |
|   | PricingFileScreen | screens/legal/pricing_file_screen.dart | FigureRow | - |
|   | PricingFilesScreen | screens/legal/pricing_files_screen.dart | LegalPage, LeadFigure | - |
|   | ProductRecallsScreen | screens/legal/product_cases_screen.dart | - | - |
|   | ProductReportsScreen | screens/legal/product_cases_screen.dart | - | - |
|   | ProductRecallScreen | screens/legal/product_cases_screen.dart | FigureRow | - |
|   | ProductReportScreen | screens/legal/product_cases_screen.dart | - | - |
|   | ProductFileScreen | screens/legal/product_file_screen.dart | FigureRow | - |
|   | ProductMakersScreen | screens/legal/product_makers_screen.dart | FigureRow | - |
|   | ProductMarketsScreen | screens/legal/product_markets_screen.dart | FigureRow | - |
|   | ProductsScreen | screens/legal/products_screen.dart | LegalPage, LeadFigure, FigureStrip | - |
|   | RedactedCopyScreen | screens/legal/redacted_copy_screen.dart | AsyncView, SectionCard, StateBlock, ScreenTitle | - |
|   | RelatedPartiesScreen | screens/legal/related_parties_screen.dart | LegalPage, FigureRow, LeadFigure | - |
|   | RelatedPartyScreen | screens/legal/related_party_screen.dart | FigureRow, LeadFigure | - |
|   | EstimateSheet | screens/legal/risk_acts.dart | - | - |
|   | RuleSheet | screens/legal/risk_rule.dart | - | - |
|   | RiskScreen | screens/legal/risk_screen.dart | FigureRow, StatusChip, LeadFigure | - |
|   | RisksScreen | screens/legal/risks_screen.dart | LegalPage, FigureRow, LeadFigure, FigureStrip, StateBlock | - |
|   | RuleVersionScreen | screens/legal/rule_version_screen.dart | StatusChip, LeadFigure | - |
|   | RulesScreen | screens/legal/rules_screen.dart | LegalPage, StatusChip, LeadFigure | - |
|   | ScenarioCompareScreen | screens/legal/scenario_compare_screen.dart | FigureRow | - |
|   | KindSheet | screens/legal/scenario_forms.dart | - | - |
|   | ScenarioScreen | screens/legal/scenario_screen.dart | StatusChip, LeadFigure, FigureStrip | - |
|   | SimulatorScreen | screens/legal/simulator_screen.dart | LegalPage, FigureRow, StateBlock | - |
|   | TextScreen | screens/legal/source_pieces.dart | AsyncView, ScreenTitle | - |
|   | SourceScreen | screens/legal/source_screen.dart | FigureRow, StatusChip | - |
|   | SourcesScreen | screens/legal/sources_screen.dart | LegalPage, FigureRow, StatusChip, LeadFigure, StateBlock | - |
|   | StatusScreen | screens/legal/status_screen.dart | LegalPage, SectionCard, LeadFigure, FigureStrip, StateBlock | - |
|   | SupplyKindsScreen | screens/legal/supply_kinds_screen.dart | LegalPage, LeadFigure | - |
|   | TaxAlternativesScreen | screens/legal/tax_alternatives_screen.dart | LegalPage | - |
|   | TaxLedgerScreen | screens/legal/tax_ledger_screen.dart | LegalPage, SectionCard, MoneyText | - |
|   | TaxMattersScreen | screens/legal/tax_matters_screen.dart | LegalPage | - |
|   | TaxPositionScreen | screens/legal/tax_position_screen.dart | LegalPage, SectionCard, FigureRow, StatusChip, LeadFigure, FigureStrip | - |
|   | TaxReconciliationScreen | screens/legal/tax_reconciliation_screen.dart | LegalPage, FigureRow, LeadFigure, MoneyText | - |
|   | TaxRegisterScreen | screens/legal/tax_register_screen.dart | LegalPage, StatusChip, LeadFigure, MoneyText | - |
|   | TaxRegistrationsScreen | screens/legal/tax_registrations_screen.dart | LegalPage | - |
|   | TaxSettingsScreen | screens/legal/tax_settings_screen.dart | LegalPage, StateBlock | - |
|   | TaxStandingScreen | screens/legal/tax_standing_screen.dart | LegalPage | - |
|   | TaxWithholdingScreen | screens/legal/tax_withholding_screen.dart | LegalPage, FigureRow, LeadFigure, FigureStrip | - |
|   | TaxWorkingScreen | screens/legal/tax_working_screen.dart | LeadFigure | - |
|   | TaxWorkingsScreen | screens/legal/tax_workings_screen.dart | LegalPage, LeadFigure | - |
|   | ThresholdsScreen | screens/legal/thresholds_screen.dart | LegalPage, SectionCard, FigureRow, StatusChip, LeadFigure, StateBlock | ProgressBar |
|   | TreatiesScreen | screens/legal/treaties_screen.dart | LegalPage, LeadFigure | - |
|   | TreatyScreen | screens/legal/treaty_screen.dart | - | - |
|   | WhatAppliesScreen | screens/legal/what_applies_screen.dart | LegalPage, LeadFigure, FigureStrip, StateBlock | - |
|   | WorkspaceScreen | screens/legal/workspace_screen.dart | LegalPage, StateBlock, PanelSkeleton | - |
|   | WriteRuleScreen | screens/legal/write_rule_screen.dart | ScreenTitle | - |

## Strategy (91)

| | Screen | File | Shared parts | Charts |
|---|---|---|---|---|
|   | AccountabilityScreen | screens/strategy/board/accountability_screen.dart | StrategyPage | - |
|   | DecisionScreen | screens/strategy/board/decision_screen.dart | StrategyPage, SectionCard | - |
|   | DecisionsScreen | screens/strategy/board/decisions_screens.dart | StrategyPage, StatusChip | - |
|   | RequestScreen | screens/strategy/board/decisions_screens.dart | StrategyPage, SectionCard | - |
|   | WarRoomScreen | screens/strategy/board/war_room_screens.dart | StrategyPage | - |
|   | SessionScreen | screens/strategy/board/war_room_screens.dart | StrategyPage, SectionCard | - |
|   | OpportunityScreen | screens/strategy/chances/opportunity_screen.dart | StrategyPage, SectionCard | - |
|   | PapersScreen | screens/strategy/chances/papers_screens.dart | StrategyPage | - |
|   | PaperScreen | screens/strategy/chances/papers_screens.dart | StrategyPage, SectionCard | - |
|   | PipelineScreen | screens/strategy/chances/pipeline_screen.dart | StrategyPage, SectionCard | - |
|   | OfficerScreen | screens/strategy/cso/officer_screen.dart | StrategyPage, SectionCard, LeadFigure | - |
|   | WorkspaceScreen | screens/strategy/cso/workspace_screen.dart | StrategyPage, SectionCard | - |
|   | SourcesScreen | screens/strategy/fetch/sources_screens.dart | StrategyPage, SectionCard | - |
|   | SiteScreen | screens/strategy/fetch/sources_screens.dart | StrategyPage, SectionCard | - |
|   | ReadPageScreen | screens/strategy/fetch/sources_screens.dart | StrategyPage, SectionCard | - |
|   | CapitalScreen | screens/strategy/group/capital_screens.dart | StrategyPage | - |
|   | CapitalOptionsScreen | screens/strategy/group/capital_screens.dart | StrategyPage | - |
|   | CapitalOptionScreen | screens/strategy/group/capital_screens.dart | StrategyPage, SectionCard | - |
|   | CompareScreen | screens/strategy/group/compare_screen.dart | StrategyPage, SectionCard, FigureRow | ForecastChart, ProgressBar |
|   | _RecordSheet | screens/strategy/group/group_forms.dart | - | - |
|   | PortfolioScreen | screens/strategy/group/portfolio_screen.dart | StrategyPage | - |
|   | _FileSheet | screens/strategy/group/portfolio_screen.dart | SectionCard | - |
|   | PortfolioRecordsScreen | screens/strategy/group/records_screens.dart | StrategyPage | - |
|   | PortfolioRecordScreen | screens/strategy/group/records_screens.dart | StrategyPage, SectionCard, StatusChip | - |
|   | ForecastsScreen | screens/strategy/guard/forecasts_screen.dart | StrategyPage, FigureRow | - |
|   | GuardiansScreen | screens/strategy/guard/guardians_screens.dart | StrategyPage, SectionCard | - |
|   | GuardianScreen | screens/strategy/guard/guardians_screens.dart | StrategyPage, SectionCard | - |
|   | IncidentScreen | screens/strategy/guard/incident_screen.dart | StrategyPage, SectionCard, FigureRow | TrendChart |
|   | IncidentsScreen | screens/strategy/guard/incidents_screen.dart | StrategyPage | - |
|   | RemediesScreen | screens/strategy/guard/incidents_screen.dart | StrategyPage | - |
|   | FactScreen | screens/strategy/know/fact_screen.dart | SectionCard | - |
|   | KnowPage | screens/strategy/know/know_parts.dart | StrategyPage, SectionCard | - |
|   | KnowledgeScreen | screens/strategy/know/knowledge_screen.dart | SectionCard | - |
|   | VersionScreen | screens/strategy/know/knowledge_screen.dart | - | - |
|   | OnboardingScreen | screens/strategy/know/onboarding_screen.dart | SectionCard | ProgressBar |
|   | BrandsScreen | screens/strategy/know/registers_screens.dart | - | - |
|   | BrandScreen | screens/strategy/know/registers_screens.dart | - | - |
|   | OfferScreen | screens/strategy/know/registers_screens.dart | SectionCard | - |
|   | AssetsScreen | screens/strategy/know/registers_screens.dart | - | - |
|   | AssetScreen | screens/strategy/know/registers_screens.dart | SectionCard | - |
|   | FindsScreen | screens/strategy/look/finds_screens.dart | StrategyPage | - |
|   | FindScreen | screens/strategy/look/finds_screens.dart | StrategyPage, SectionCard | - |
|   | ExclusionsScreen | screens/strategy/look/finds_screens.dart | StrategyPage | - |
|   | ResearchScreen | screens/strategy/look/research_screens.dart | StrategyPage, SectionCard | - |
|   | ResearchRunScreen | screens/strategy/look/research_screens.dart | StrategyPage, SectionCard | - |
|   | WatchlistsScreen | screens/strategy/look/watch_screens.dart | StrategyPage | - |
|   | WatchlistScreen | screens/strategy/look/watch_screens.dart | StrategyPage, SectionCard | - |
|   | WatchedScreen | screens/strategy/look/watch_screens.dart | StrategyPage, SectionCard | - |
|   | CoverageScreen | screens/strategy/look/watch_screens.dart | StrategyPage, SectionCard, FigureRow | - |
|   | ExpansionScreen | screens/strategy/markets/expansion_screens.dart | SectionCard | - |
|   | EntryScreen | screens/strategy/markets/expansion_screens.dart | SectionCard | - |
|   | GapsScreen | screens/strategy/markets/gaps_screens.dart | - | - |
|   | GapScreen | screens/strategy/markets/gaps_screens.dart | SectionCard | - |
|   | MarketListsPage | screens/strategy/markets/market_desk.dart | StrategyPage | - |
|   | MarketRecordPage | screens/strategy/markets/market_desk.dart | StrategyPage | - |
|   | MarketsScreen | screens/strategy/markets/markets_screens.dart | - | - |
|   | MarketScreen | screens/strategy/markets/markets_screens.dart | SectionCard, FigureRow | ForecastChart |
|   | PartnersScreen | screens/strategy/markets/partners_screens.dart | - | - |
|   | PartnerScreen | screens/strategy/markets/partners_screens.dart | SectionCard | - |
|   | BriefingScreen | screens/strategy/office/briefing_screen.dart | StrategyPage, SectionCard | - |
|   | BriefingsScreen | screens/strategy/office/briefings_screens.dart | StrategyPage | - |
|   | BriefScreen | screens/strategy/office/briefings_screens.dart | StrategyPage | - |
|   | OfficeScreen | screens/strategy/office/meeting_screen.dart | StrategyPage, SectionCard | - |
|   | TowerScreen | screens/strategy/office/tower_screen.dart | StrategyPage, SectionCard | - |
|   | AnalysesScreen | screens/strategy/plans/analyses_screen.dart | StrategyPage | - |
|   | AnalysisScreen | screens/strategy/plans/analysis_screen.dart | StrategyPage, SectionCard | - |
|   | ObjectivesScreen | screens/strategy/plans/goals_part.dart | StrategyPage, SectionCard | - |
|   | HealthScreen | screens/strategy/plans/health_screen.dart | StrategyPage, SectionCard | TrendChart |
|   | PlanScreen | screens/strategy/plans/plan_screen.dart | StrategyPage, SectionCard | - |
|   | PlansScreen | screens/strategy/plans/plans_screen.dart | StrategyPage, SectionCard | - |
|   | InitiativesScreen | screens/strategy/plans/work_part.dart | StrategyPage | - |
|   | AdviceScreen | screens/strategy/presence/advice_screens.dart | StrategyPage | - |
|   | OneAdviceScreen | screens/strategy/presence/advice_screens.dart | StrategyPage, SectionCard | - |
|   | ChannelsScreen | screens/strategy/presence/channel_screens.dart | StrategyPage | - |
|   | ChannelScreen | screens/strategy/presence/channel_screens.dart | StrategyPage, SectionCard | - |
|   | FindingScreen | screens/strategy/presence/finding_pieces.dart | StrategyPage, SectionCard | - |
|   | ReputationScreen | screens/strategy/presence/reputation_screens.dart | StrategyPage | - |
|   | MentionScreen | screens/strategy/presence/reputation_screens.dart | StrategyPage, SectionCard | - |
|   | BrandScoreScreen | screens/strategy/presence/score_screen.dart | StrategyPage, SectionCard | TrendChart |
|   | PresenceScreen | screens/strategy/presence/site_screens.dart | StrategyPage | - |
|   | SiteScreen | screens/strategy/presence/site_screens.dart | StrategyPage, SectionCard | - |
|   | RivalChangesScreen | screens/strategy/rivals/ahead_screens.dart | StrategyPage | - |
|   | EffectScreen | screens/strategy/rivals/ahead_screens.dart | StrategyPage, SectionCard, FigureRow | ForecastChart |
|   | RivalAnswerScreen | screens/strategy/rivals/ahead_screens.dart | StrategyPage, SectionCard | - |
|   | CompareScreen | screens/strategy/rivals/compare_screen.dart | StrategyPage, SectionCard | - |
|   | RivalScreen | screens/strategy/rivals/rival_screens.dart | StrategyPage, SectionCard | - |
|   | RivalItemScreen | screens/strategy/rivals/rival_screens.dart | StrategyPage, SectionCard | - |
|   | RivalsScreen | screens/strategy/rivals/rivals_screen.dart | StrategyPage | - |
|   | StrategySettingsScreen | screens/strategy/settings_screen.dart | StrategyPage, SectionCard | - |
|   | BudgetScreen | screens/strategy/spend/budget_screen.dart | StrategyPage, SectionCard, LeadFigure, FigureStrip | TrendChart, ProgressBar |
|   | StrategyPage | screens/strategy/strategy_page.dart | CenterFrame, StrategyPage | - |

## AI workforce and virtual office (81)

| | Screen | File | Shared parts | Charts |
|---|---|---|---|---|
|   | AcademyScreen | screens/workforce/academy/academy_screen.dart | WorkforcePage, SectionCard | - |
|   | AddPaperScreen | screens/workforce/academy/add_paper.dart | - | - |
|   | ExercisesScreen | screens/workforce/academy/exercises_screen.dart | WorkforcePage | - |
|   | FeedbackScreen | screens/workforce/academy/feedback_screen.dart | WorkforcePage | - |
|   | LearnerScreen | screens/workforce/academy/learner_screen.dart | WorkforcePage, SectionCard | - |
|   | LessonScreen | screens/workforce/academy/lesson_screen.dart | WorkforcePage, SectionCard | - |
|   | LessonsScreen | screens/workforce/academy/lessons_screen.dart | WorkforcePage | - |
|   | PaperScreen | screens/workforce/academy/paper_screen.dart | WorkforcePage, SectionCard | - |
|   | PapersScreen | screens/workforce/academy/papers_screen.dart | WorkforcePage | - |
|   | TrialScreen | screens/workforce/academy/trial_screen.dart | WorkforcePage, SectionCard | - |
|   | BudgetsScreen | screens/workforce/cost/budgets_screen.dart | WorkforcePage | - |
|   | CostScreen | screens/workforce/cost/cost_screen.dart | WorkforcePage, SectionCard, LeadFigure, MoneyText | - |
|   | CostLinesScreen | screens/workforce/cost/lines_screen.dart | WorkforcePage | - |
|   | LoadScreen | screens/workforce/cost/load_screen.dart | WorkforcePage, SectionCard, FigureRow | - |
|   | OfficeApprovalScreen | screens/workforce/gov/approval_screen.dart | WorkforcePage, SectionCard | - |
|   | OfficeApprovalsScreen | screens/workforce/gov/approvals_screen.dart | WorkforcePage | - |
|   | EmergencyScreen | screens/workforce/gov/emergency_screen.dart | WorkforcePage, SectionCard | - |
|   | GovernanceScreen | screens/workforce/gov/governance_screen.dart | WorkforcePage | - |
|   | TrailScreen | screens/workforce/gov/trail_screen.dart | WorkforcePage | - |
|   | MemoryItemScreen | screens/workforce/memory/item_screen.dart | WorkforcePage, SectionCard | - |
|   | MemoryScreen | screens/workforce/memory/memory_screen.dart | WorkforcePage | - |
|   | PreferencesScreen | screens/workforce/memory/preferences_screen.dart | WorkforcePage, StateBlock | - |
|   | PublicKnowledgeScreen | screens/workforce/memory/public_screen.dart | WorkforcePage | - |
|   | EmployeeLookScreen | screens/workforce/office/look_screens.dart | WorkforcePage, SectionCard | - |
|   | MyLookScreen | screens/workforce/office/look_screens.dart | WorkforcePage, SectionCard | - |
|   | _Sheet | screens/workforce/office/office_plan.dart | - | CustomPaint |
|   | OfficeScreen | screens/workforce/office/office_screen.dart | WorkforcePage, SectionCard | - |
|   | RoomsScreen | screens/workforce/office/rooms_screen.dart | WorkforcePage, SectionCard, StateBlock | - |
|   | VersionsScreen | screens/workforce/office/versions_screen.dart | WorkforcePage, SectionCard | - |
|   | CountScreen | screens/workforce/ops/count_screen.dart | WorkforcePage | - |
|   | DayScreen | screens/workforce/ops/day_screen.dart | WorkforcePage, SectionCard | - |
|   | HealthScreen | screens/workforce/ops/health_screen.dart | WorkforcePage, SectionCard | - |
|   | ScheduleScreen | screens/workforce/ops/schedule_screen.dart | WorkforcePage, SectionCard | - |
|   | SchedulesScreen | screens/workforce/ops/schedules_screen.dart | WorkforcePage, SectionCard | - |
|   | SetScheduleScreen | screens/workforce/ops/set_schedule.dart | WorkforcePage, SectionCard | - |
|   | TowerScreen | screens/workforce/ops/tower_screen.dart | WorkforcePage, SectionCard | - |
|   | QuestionsScreen | screens/workforce/parts/questions.dart | WorkforcePage, SectionCard | - |
|   | EmployeeScreen | screens/workforce/people/employee_screen.dart | WorkforcePage, SectionCard, MoneyText | - |
|   | EmployeesScreen | screens/workforce/people/employees_screen.dart | WorkforcePage | - |
|   | MoveSheet | screens/workforce/people/move_sheet.dart | - | - |
|   | OrganisationScreen | screens/workforce/people/organisation_screen.dart | WorkforcePage | - |
|   | DepartmentScreen | screens/workforce/people/organisation_screen.dart | WorkforcePage, SectionCard | - |
|   | PeopleScreen | screens/workforce/people/people_screen.dart | WorkforcePage | - |
|   | PersonScreen | screens/workforce/people/person_screen.dart | WorkforcePage, SectionCard | - |
|   | AskScreen | screens/workforce/plan/ask_screen.dart | WorkforcePage, SectionCard | - |
|   | ProjectScreen | screens/workforce/plan/project_screen.dart | WorkforcePage, SectionCard | - |
|   | PlanVersionScreen | screens/workforce/plan/project_screen.dart | WorkforcePage | - |
|   | ProjectsScreen | screens/workforce/plan/projects_screen.dart | WorkforcePage | - |
|   | AdviceScreen | screens/workforce/quality/advice_screen.dart | WorkforcePage | - |
|   | ModelsScreen | screens/workforce/quality/models_screen.dart | WorkforcePage, StateBlock | - |
|   | PerformanceOfScreen | screens/workforce/quality/performance_of_screen.dart | WorkforcePage, SectionCard, FigureRow | TrendChart |
|   | PerformanceScreen | screens/workforce/quality/performance_screen.dart | WorkforcePage, StateBlock | - |
|   | QualityScreen | screens/workforce/quality/quality_screen.dart | WorkforcePage, SectionCard, LeadFigure, FigureStrip | - |
|   | ReviewScreen | screens/workforce/quality/review_screen.dart | WorkforcePage, SectionCard | - |
|   | ReviewsScreen | screens/workforce/quality/reviews_screen.dart | WorkforcePage | - |
|   | QualityRulesScreen | screens/workforce/quality/rules_screen.dart | WorkforcePage, SectionCard | - |
|   | OfficeSettingsScreen | screens/workforce/shell/settings_screen.dart | WorkforcePage, SectionCard | - |
|   | SkillReviewsScreen | screens/workforce/skills/reviews_screen.dart | WorkforcePage | - |
|   | SkillScreen | screens/workforce/skills/skill_screen.dart | WorkforcePage | - |
|   | SkillsScreen | screens/workforce/skills/skills_screen.dart | WorkforcePage, StateBlock | - |
|   | CompareScreen | screens/workforce/studio/compare_screen.dart | WorkforcePage | - |
|   | NewEmployeeScreen | screens/workforce/studio/new_employee_screen.dart | WorkforcePage, SectionCard | - |
|   | PreviewScreen | screens/workforce/studio/preview_screen.dart | WorkforcePage | - |
|   | StepScreen | screens/workforce/studio/steps.dart | WorkforcePage, SectionCard | - |
|   | StudioScreen | screens/workforce/studio/studio_screen.dart | WorkforcePage | - |
|   | TemplatesScreen | screens/workforce/studio/templates_screen.dart | WorkforcePage | - |
|   | TemplateScreen | screens/workforce/studio/templates_screen.dart | WorkforcePage | - |
|   | VersionScreen | screens/workforce/studio/version_screen.dart | WorkforcePage, SectionCard | - |
|   | CallMeetingScreen | screens/workforce/talk/call_meeting.dart | WorkforcePage, SectionCard | - |
|   | MeetingScreen | screens/workforce/talk/meeting_screen.dart | WorkforcePage, SectionCard | - |
|   | MeetingsScreen | screens/workforce/talk/meetings_screen.dart | WorkforcePage, SectionCard | - |
|   | MessageScreen | screens/workforce/talk/message_screen.dart | WorkforcePage, SectionCard | - |
|   | MessagesScreen | screens/workforce/talk/messages_screen.dart | WorkforcePage | - |
|   | MyAssistantScreen | screens/workforce/talk/my_assistant_screen.dart | WorkforcePage, SectionCard | - |
|   | GiveWorkScreen | screens/workforce/work/give_work.dart | WorkforcePage, SectionCard | - |
|   | MineScreen | screens/workforce/work/mine_screen.dart | WorkforcePage, StateBlock | - |
|   | OrderScreen | screens/workforce/work/order_screen.dart | WorkforcePage, SectionCard | - |
|   | ResultScreen | screens/workforce/work/result_screen.dart | WorkforcePage, SectionCard | - |
|   | ResultsScreen | screens/workforce/work/results_screen.dart | WorkforcePage | - |
|   | WorkScreen | screens/workforce/work/work_screen.dart | WorkforcePage, SectionCard, StateBlock | - |
|   | WorkforcePage | screens/workforce/workforce_page.dart | CenterFrame, WorkforcePage | - |

## Enterprise center (V7) (60)

| | Screen | File | Shared parts | Charts |
|---|---|---|---|---|
|   | AreaScreen | screens/enterprise/area_screen.dart | EnterprisePage, StateBlock | - |
|   | BeginImprovementScreen | screens/enterprise/assure/begin_improvement_screen.dart | EnterprisePage | - |
|   | ImprovementScreen | screens/enterprise/assure/improvement_screen.dart | EnterprisePage | - |
|   | LeakScreen | screens/enterprise/assure/leak_screen.dart | EnterprisePage | - |
|   | ConnectorsScreen | screens/enterprise/builder/connectors_screen.dart | EnterprisePage | - |
|   | VersionScreen | screens/enterprise/builder/version_screen.dart | EnterprisePage | - |
|   | PriceRulesScreen | screens/enterprise/commerce/price_rules_screen.dart | EnterprisePage | - |
|   | AccountScreen | screens/enterprise/connect/account_screen.dart | EnterprisePage, Notice | - |
|   | CatalogueScreen | screens/enterprise/connect/catalogue_screen.dart | EnterprisePage | - |
|   | SeenPage | screens/enterprise/connect/connect_parts.dart | - | - |
|   | ConnectScreen | screens/enterprise/connect/connect_screen.dart | EnterprisePage | - |
|   | HoldersScreen | screens/enterprise/connect/holders_screen.dart | EnterprisePage | - |
|   | HostsScreen | screens/enterprise/connect/hosts_screen.dart | EnterprisePage | - |
|   | KeepingScreen | screens/enterprise/connect/keeping_screen.dart | EnterprisePage | - |
|   | ProviderScreen | screens/enterprise/connect/provider_screen.dart | EnterprisePage | - |
|   | SourceScreen | screens/enterprise/connect/source_screen.dart | EnterprisePage | - |
|   | StopsScreen | screens/enterprise/connect/stops_screen.dart | EnterprisePage | - |
|   | EnterprisePage | screens/enterprise/enterprise_page.dart | CenterFrame, EnterprisePage, Notice | - |
|   | FileScreen | screens/enterprise/files/file_screen.dart | EnterprisePage, SectionCard | - |
|   | FilesScreen | screens/enterprise/files/files_screen.dart | EnterprisePage | - |
|   | EventScreen | screens/enterprise/hub/event_screen.dart | EnterprisePage | - |
|   | EventsScreen | screens/enterprise/hub/events_screen.dart | EnterprisePage | - |
|   | FollowsScreen | screens/enterprise/hub/follows_screen.dart | EnterprisePage | - |
|   | MessagesScreen | screens/enterprise/hub/messages_screen.dart | EnterprisePage | - |
|   | HangsOnScreen | screens/enterprise/keep/hangs_on_screen.dart | EnterprisePage | - |
|   | PlanScreen | screens/enterprise/keep/plan_screen.dart | EnterprisePage | - |
|   | PlansScreen | screens/enterprise/keep/plans_screen.dart | EnterprisePage | - |
|   | ProcedureScreen | screens/enterprise/keep/procedure_screen.dart | EnterprisePage | - |
|   | WriteProcedureScreen | screens/enterprise/keep/write_procedure_screen.dart | EnterprisePage | - |
|   | MatchScreen | screens/enterprise/links/match_screen.dart | EnterprisePage | - |
|   | MatchesScreen | screens/enterprise/links/matches_screen.dart | EnterprisePage | - |
|   | ThingScreen | screens/enterprise/links/thing_screen.dart | EnterprisePage | - |
|   | ExperimentScreen | screens/enterprise/marketing/experiment_screen.dart | EnterprisePage | - |
|   | ExperimentsScreen | screens/enterprise/marketing/experiments_screen.dart | EnterprisePage | - |
|   | ThemesScreen | screens/enterprise/marketing/themes_screen.dart | EnterprisePage | - |
|   | ProcessesScreen | screens/enterprise/ops/processes_screen.dart | EnterprisePage | - |
|   | BudgetScreen | screens/enterprise/plan/budget_screen.dart | EnterprisePage | - |
|   | BudgetsOfCompanyScreen | screens/enterprise/plan/budgets_of_company_screen.dart | EnterprisePage | - |
|   | EnterpriseSettingsScreen | screens/enterprise/settings_screen.dart | EnterprisePage, SectionCard | - |
|   | SupplyRulesScreen | screens/enterprise/supply/supply_rules_screen.dart | EnterprisePage | - |
|   | CostRulesScreen | screens/enterprise/tech/cost_rules_screen.dart | EnterprisePage | - |
|   | PlanScreen | screens/enterprise/tech/plan_screen.dart | EnterprisePage | - |
|   | PlansScreen | screens/enterprise/tech/plans_screen.dart | EnterprisePage | - |
|   | AgreementScreen | screens/enterprise/terms/agreement_screen.dart | EnterprisePage | - |
|   | AgreementsScreen | screens/enterprise/terms/agreements_screen.dart | EnterprisePage | - |
|   | CaseScreen | screens/enterprise/ties/case_screen.dart | EnterprisePage | - |
|   | CasesScreen | screens/enterprise/ties/cases_screen.dart | EnterprisePage | - |
|   | MoneyScreen | screens/enterprise/ties/money_screen.dart | EnterprisePage | - |
|   | TolerancesScreen | screens/enterprise/ties/tolerances_screen.dart | EnterprisePage | - |
|   | WayScreen | screens/enterprise/ties/way_screen.dart | EnterprisePage | - |
|   | AlertScreen | screens/enterprise/tower/alert_screen.dart | EnterprisePage | - |
|   | RequestScreen | screens/enterprise/tower/request_screen.dart | EnterprisePage | - |
|   | WeightsScreen | screens/enterprise/tower/weights_screen.dart | EnterprisePage | - |
|   | AccountsScreen | screens/enterprise/treasury/accounts_screen.dart | EnterprisePage | - |
|   | AuthorityScreen | screens/enterprise/trust/authority_screen.dart | EnterprisePage | - |
|   | ConflictScreen | screens/enterprise/trust/conflict_screen.dart | EnterprisePage | - |
|   | QuestionsScreen | screens/enterprise/trust/questions_screen.dart | EnterprisePage | - |
|   | ViewPage | screens/enterprise/views/view_page.dart | StateBlock | - |
|   | KeptScenarioScreen | screens/enterprise/whatif/kept_screen.dart | - | - |
|   | QuestionScreen | screens/enterprise/whatif/question_screen.dart | StateBlock, PanelSkeleton | - |

## Settings and administration (18)

| | Screen | File | Shared parts | Charts |
|---|---|---|---|---|
|   | AccountSyncScreen | screens/account_sync_screen.dart | SectionedPage, SectionCard, StatusChip, ScreenTitle | ProgressBar |
|   | AlertRulesScreen | screens/alert_rules_screen.dart | SectionedPage | - |
|   | BrandsScreen | screens/brands_screen.dart | AsyncView, SectionCard, StatusChip, StateBlock | - |
|   | _BrandSheet | screens/brands_screen.dart | - | - |
|   | _RuleSheet | screens/brands_screen.dart | - | - |
|   | ComparisonScreen | screens/comparison_screen.dart | SectionedPage, SectionCard, FigureRow, StatusChip, StateBlock, ScreenTitle, MoneyText | ProgressBar |
|   | DataQualityScreen | screens/data_quality_screen.dart | SectionCard, FigureRow, StatusChip, StateBlock, PanelSkeleton | - |
|   | _FilterSheet | screens/data_quality_screen.dart | - | - |
|   | ErrorsScreen | screens/errors_screen.dart | AsyncView, SectionCard, FigureRow, StatusChip, StateBlock, ScreenTitle | - |
|   | FilesSetAsideScreen | screens/files_set_aside_screen.dart | SectionedPage, SectionCard, StateBlock, ScreenTitle | - |
|   | OdooAccountsScreen | screens/odoo_accounts_screen.dart | SectionCard, FigureRow, StatusChip, StateBlock, PanelSkeleton, ScreenTitle | - |
|   | PersonPermissionsScreen | screens/person_permissions_screen.dart | SectionedPage, FigureStrip, ScreenTitle | - |
|   | RecoveriesScreen | screens/recoveries_screen.dart | SectionedPage, StateBlock, ScreenTitle | - |
|   | RecoveryScreen | screens/recovery_screen.dart | - | - |
|   | SettingsScreen | screens/settings_screen.dart | SectionCard, FigureRow, StatusChip | - |
|   | UserFormScreen | screens/user_form_screen.dart | SectionCard, ScreenTitle | - |
|   | SetPasswordScreen | screens/user_form_screen.dart | ScreenTitle | - |
|   | UsersScreen | screens/users_screen.dart | AsyncView, StatusChip, StateBlock, ScreenTitle, FactsLine | - |
