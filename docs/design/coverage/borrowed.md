# What is left of the other two directions

Written by `node docs/design/coverage.mjs`. The design is the Control Room alone (`SYSTEM.md`, 28 December): a surface that still has one of these three is not finished, whatever else is written about it, and no exception closes it. `node docs/design/coverage.mjs --borrowed=CENTER` says for each surface every place.

| What | Places in the source | Lines of the register that have it | Of these, built of the new parts already |
|---|--:|--:|--:|
| Ruled paper (`paper`) | 387 | 1578 | 118 |
| A flow in bands (`flow`) | 5 | 45 | 4 |
| A heading that states the finding (`finding`) | 15 | 51 | 3 |
| Any of the three | 407 | 1581 of 2819 | 119 |

## Where mending reaches furthest

A place in a shared part goes from every surface at once.

- paper, `kit/said.dart:225`: a line between one row and the next (564 lines)
- paper, `components/DateFilterSheet.vue:406`: .group--titled has a line of its own (523 lines)
- paper, `components/legal/RowsField.vue:43`: .rows__one has a line of its own (445 lines)
- paper, `screens/legal/compliance_pieces.dart:851`: a line over each row (434 lines)
- paper, `components/DataTable.vue:307`: .table td has a line of its own (413 lines)
- paper, `components/DataTable.vue:407`: .table tr + tr has a line of its own (413 lines)
- paper, `screens/legal/compliance_pieces.dart:520`: a line over each row (280 lines)
- paper, `screens/legal/searched_list.dart:567`: a line over each row (192 lines)
- paper, `screens/legal/paper_pieces.dart:550`: a line over each row (178 lines)
- paper, `components/charts/ChartFrame.vue:124`: .drawn__table :is(th, td) has a line of its own (111 lines)
- paper, `components/legal/RequestSummary.vue:54`: .about__row has a line of its own (80 lines)
- paper, `components/legal/letters/LetterRequest.vue:68`: .pair has a line of its own (72 lines)
- paper, `components/FigureStrip.vue:81`: .strip__figure has a line of its own (69 lines)
- paper, `screens/legal/paper_pieces.dart:629`: a line between one row and the next (61 lines)
- paper, `components/strategy/CompareTable.vue:64`: tbody tr + tr > * has a line of its own (57 lines)
- paper, `components/strategy/CompareTable.vue:80`: tbody tr > td + td has a line of its own (57 lines)
- paper, `components/layout/SheetPart.vue:37`: .part + .part has a line of its own (53 lines)
- paper, `components/strategy/EvidenceList.vue:106`: .evidence li has a line of its own (52 lines)
- flow, `components/charts/Network.vue:109`: a shape with edges that curve (43 lines)
- flow, `components/charts/Network.vue:119`: a shape with edges that curve (43 lines)
- paper, `components/workforce/shared/ChooseWho.vue:71`: .choose__one + .choose__one has a line of its own (40 lines)
- paper, `widgets/figures.dart:412`: a line between one row and the next (39 lines)
- paper, `components/legal/LegalBasis.vue:140`: .reading__field has a line of its own (35 lines)
- paper, `components/AnswerTurn.vue:503`: .block-table td has a line of its own (34 lines)
- paper, `components/charts/Bars.vue:139`: .is-parts .bars__row + .bars__row has a line of its own (33 lines)
- paper, `components/workforce/studio/SkillsEditor.vue:76`: .skills__held li has a line of its own (30 lines)
- paper, `components/workforce/memory/KnowledgeRow.vue:56`: .kept + .kept has a line of its own (28 lines)
- paper, `components/workforce/shared/CheckRows.vue:55`: .checks li has a line of its own (28 lines)
- paper, `components/workforce/shared/MoveChanges.vue:58`: .move__changes > div + div has a line of its own (28 lines)
- finding, `components/workforce/arrange/ProblemList.vue:25`: "{n} things cannot be built like this" (27 lines)
- paper, `components/workforce/plan/MissingPart.vue:55`: .gaps li has a line of its own (26 lines)
- paper, `components/workforce/studio/StepsBoard.vue:129`: .all__one has a line of its own (26 lines)
- paper, `components/workforce/quality/WayOfResult.vue:55`: .way__reviews > * + * has a line of its own (25 lines)
- paper, `components/workforce/studio/ApproversPart.vue:60`: .fields > li has a line of its own (25 lines)
- paper, `components/workforce/studio/ProposalsPart.vue:85`: .proposal has a line of its own (25 lines)
- paper, `components/legal/OpeningRows.vue:50`: .opening > li + li has a line of its own (23 lines)
- paper, `components/workforce/arrange/RoomSetsPart.vue:62`: li + li has a line of its own (23 lines)
- paper, `components/workforce/memory/KnownRow.vue:50`: .known + .known has a line of its own (23 lines)
- paper, `components/workforce/memory/LayerStrip.vue:63`: .layer + .layer has a line of its own (23 lines)
- paper, `components/workforce/ops/ComingPart.vue:48`: .days__one has a line of its own (23 lines)

## A flow, or a heading that states the finding

- flow, `components/charts/flow.js:136`: a shape with edges that curve (1 lines)
- flow, `components/charts/Network.vue:109`: a shape with edges that curve (43 lines)
- flow, `components/charts/Network.vue:119`: a shape with edges that curve (43 lines)
- finding, `components/enterprise/builder/PreviewResult.vue:38`: "{n} rows refused" (4 lines)
- finding, `components/enterprise/builder/ProposedLines.vue:48`: "Filled in by themselves: {n}. Look at them." (1 lines)
- finding, `components/legal/law/TriedOut.vue:50`: "{n} cases came out wrong" (1 lines)
- finding, `components/workforce/arrange/ProblemList.vue:25`: "{n} things cannot be built like this" (27 lines)
- finding, `components/workforce/ops/HealthOf.vue:57`: "{n} things need a look." (21 lines)
- flow, `kit/draw/flow.dart:209`: a shape with edges that curve (1 lines)
- flow, `kit/draw/flow.dart:211`: a shape with edges that curve (1 lines)
- finding, `pages/admin/ErrorsPage.vue:343`: "The last {count} occurrences" (1 lines)
- finding, `pages/admin/ReconciliationPage.vue:513`: "{n} periods" (1 lines)
- finding, `pages/AssistantPage.vue:714`: "Tick the ones this question is about — up to {n}." (1 lines)
- finding, `pages/FinancePage.vue:394`: "{share} of what is owed is over 90 days old" (1 lines)
- finding, `pages/strategy/markets/MarketsPage.vue:125`: "{n} markets" (17 lines)
- finding, `screens/legal/approvals_screen.dart:181`: "{n} waiting" (1 lines)
- finding, `screens/legal/company_books.dart:313`: "{n} entries" (1 lines)
- finding, `screens/legal/company_months.dart:275`: "{n} entries" (2 lines)
- finding, `screens/legal/cost_of_change.dart:112`: "No amount is worked out for these" (3 lines)
- finding, `screens/legal/risks_screen.dart:603`: "Only one of these can be charged" (1 lines)

## Entrance (4 of 36 lines)

4 that wait for their redesign.

## Dashboard and analysis (42 of 125 lines)

Built of the new parts, and not finished:

- `web:dashboard`: paper ×8; first pages/DashboardPage.vue:383
- `web:abc`: paper ×5; first components/DateFilterSheet.vue:406
- `web:subscriptions`: paper ×6; first components/DateFilterSheet.vue:406
- `phone:LongSheet`: paper ×2; first kit/page/frame.dart:119
- `phone:RowSheet`: paper ×2; first kit/rows.dart:152
- `phone:DashboardScreen`: paper ×4; first kit/said.dart:225
- `phone:FinancePage`: paper ×4; first screens/finance_page.dart:283
- `phone:RecordDetailScreen`: paper ×5; first screens/legal/product_markets_card.dart:80
- `phonesheet:legal.letter.write.leave@steps`: paper ×2; first kit/rows.dart:152
- `phonepart:FlowDown`: flow ×2; first kit/draw/flow.dart:209
- `phonepart:MoreRows`: paper ×1; first kit/said.dart:225
- `phonepart:StepForm`: paper ×2; first kit/rows.dart:152
- `phonepart:Shape`: paper ×1; first kit/said.dart:225
- `phonepart:screens/PagedList`: paper ×2; first screens/list_screens.dart:338

And 28 that wait for their redesign.

## Forecasts and planning (8 of 11 lines)

Built of the new parts, and not finished:

- `web:budgets`: paper ×3; first components/DateFilterSheet.vue:406
- `web:what-if`: paper ×18, flow ×2; first pages/WhatIfPage.vue:378
- `web:reorder`: paper ×4; first components/MetricNotes.vue:58

And 5 that wait for their redesign.

## Finance (55 of 75 lines)

Built of the new parts, and not finished:

- `web:finance`: finding ×1, paper ×12; first pages/FinancePage.vue:394
- `web:invoices`: paper ×6; first components/records/InvoiceRecord.vue:367
- `part:records/InvoiceRecord`: paper ×5; first components/records/InvoiceRecord.vue:367
- `phone:InvoicesScreen`: paper ×2; first screens/list_screens.dart:338

And 51 that wait for their redesign.

## Treasury (6 of 6 lines)

Built of the new parts, and not finished:

- `web:cash-flow`: paper ×9; first components/layout/LeadArea.vue:82
- `web:payments`: paper ×4; first components/DataTable.vue:307
- `part:records/PaymentRecord`: paper ×3; first components/DataTable.vue:307
- `phone:PaymentsScreen`: paper ×3; first screens/list_screens.dart:338

And 2 that wait for their redesign.

## Sales (6 of 6 lines)

Built of the new parts, and not finished:

- `web:orders`: paper ×6; first components/records/OrderRecord.vue:259
- `part:records/OrderRecord`: paper ×5; first components/records/OrderRecord.vue:259
- `phone:OrdersScreen`: paper ×2; first screens/list_screens.dart:338

And 3 that wait for their redesign.

## Customers (4 of 4 lines)

Built of the new parts, and not finished:

- `web:customer`: paper ×5; first pages/CustomerDetailPage.vue:397
- `web:customers`: paper ×5; first components/DateFilterSheet.vue:406
- `phone:CustomersScreen`: paper ×3; first screens/list_screens.dart:338
- `phone:CustomerDetailScreen`: paper ×2; first widgets/metrics.dart:392

## Stock and products (7 of 7 lines)

Built of the new parts, and not finished:

- `web:product`: paper ×8; first pages/ProductDetailPage.vue:733
- `web:products`: paper ×3; first components/DataTable.vue:307
- `web:stock`: paper ×4; first components/DataTable.vue:307
- `phone:screens/ProductsScreen`: paper ×2; first screens/list_screens.dart:338
- `phone:StockScreen`: paper ×3; first screens/list_screens.dart:338

And 2 that wait for their redesign.

## Supply (13 of 13 lines)

Built of the new parts, and not finished:

- `web:supplier`: paper ×4; first components/DateFilterSheet.vue:406
- `web:purchase-orders`: paper ×6; first components/records/PurchaseOrderRecord.vue:202
- `web:suppliers`: paper ×3; first components/DateFilterSheet.vue:406
- `web:deliveries`: paper ×4; first components/DataTable.vue:307
- `part:records/DeliveryRecord`: paper ×3; first components/DataTable.vue:307
- `part:records/PurchaseOrderRecord`: paper ×5; first components/records/PurchaseOrderRecord.vue:202
- `phone:DeliveriesScreen`: paper ×3; first screens/list_screens.dart:338
- `phone:PurchaseOrdersScreen`: paper ×3; first screens/list_screens.dart:338
- `phone:PurchaseOrderDetailScreen`: paper ×1; first kit/said.dart:225
- `phone:SuppliersScreen`: paper ×3; first screens/list_screens.dart:338
- `phone:SupplierDetailScreen`: paper ×2; first widgets/metrics.dart:392

And 2 that wait for their redesign.

## AI assistant and notices (11 of 23 lines)

11 that wait for their redesign.

## Legal: audit and closing (43 of 78 lines)

43 that wait for their redesign.

## Legal and compliance (460 of 760 lines)

Built of the new parts, and not finished:

- `phone:ComplianceRecordPage`: paper ×3; first kit/said.dart:225
- `phone:LoadedSheet`: paper ×1; first kit/said.dart:225
- `phone:RecordPage`: paper ×4; first kit/said.dart:225
- `phone:RisksScreen`: paper ×10, finding ×1; first screens/legal/risks_screen.dart:455
- `phonesheet:filters.title@searched_list`: paper ×3; first widgets/figures.dart:412
- `phonepart:WhereDecided`: paper ×1; first kit/said.dart:225
- `phonepart:RowsCard`: paper ×2; first screens/legal/compliance_pieces.dart:520
- `phonepart:FewRows`: paper ×1; first screens/legal/compliance_pieces.dart:851
- `phonepart:ConfirmedFindings`: paper ×2; first screens/legal/duty_pieces.dart:89
- `phonepart:MissingPieces`: paper ×2; first screens/legal/paper_pieces.dart:550
- `phonepart:UncoveredSubjects`: paper ×1; first screens/legal/paper_pieces.dart:629
- `phonepart:Panel`: paper ×2; first screens/legal/paper_pieces.dart:550
- `phonepart:FoldedParts`: paper ×1; first screens/legal/paper_pieces.dart:629
- `phonepart:SearchedList`: paper ×3; first widgets/figures.dart:412
- `phonepart:legal/PagedList`: paper ×1; first screens/legal/searched_list.dart:567
- `phonepart:PagedRows`: paper ×1; first screens/legal/searched_list.dart:567

And 444 that wait for their redesign.

## Strategy (248 of 414 lines)

248 that wait for their redesign.

## AI workforce and virtual office (362 of 660 lines)

362 that wait for their redesign.

## Enterprise center (V7) (159 of 212 lines)

Built of the new parts, and not finished:

- `web:enterprise.provider`: paper ×6; first components/DataTable.vue:307
- `web:enterprise.account`: finding ×1, paper ×6; first components/enterprise/builder/PreviewResult.vue:38
- `web:enterprise.source`: paper ×6; first components/layout/SheetPart.vue:37
- `web:enterprise.experiment`: paper ×5; first components/DataTable.vue:307
- `web:enterprise.catalogue`: paper ×5; first components/DataTable.vue:307
- `web:enterprise.keeping`: paper ×6; first components/DataTable.vue:307
- `web:enterprise.holders`: paper ×5; first components/DataTable.vue:307
- `web:enterprise.price_rules`: paper ×2; first components/DateFilterSheet.vue:406
- `web:enterprise.follows`: paper ×6; first components/DataTable.vue:307
- `web:enterprise.experiments`: paper ×2; first components/DateFilterSheet.vue:406
- `web:enterprise.creative_themes`: paper ×4; first components/DataTable.vue:307
- `web:enterprise.supply_rules`: paper ×3; first components/layout/SheetPart.vue:37
- `web:enterprise.tolerances`: paper ×6; first components/DataTable.vue:307
- `web:enterprise.settings`: paper ×4; first components/layout/SheetPart.vue:37
- `web:enterprise.events`: paper ×5; first components/DataTable.vue:307
- `web:enterprise.matches`: paper ×4; first components/layout/LeadArea.vue:82
- `web:enterprise.money`: paper ×6; first pages/enterprise/ties/MoneyPage.vue:123
- `web:enterprise.questions`: paper ×4; first components/layout/LeadArea.vue:82
- `web:enterprise.authority`: paper ×6; first components/layout/LeadArea.vue:82
- `part:enterprise/AreasOfTheCenter`: paper ×2; first components/enterprise/AreasOfTheCenter.vue:61
- `part:enterprise/CompaniesOfTheCenter`: paper ×3; first components/DataTable.vue:307
- `phonepart:ViewBlockCard`: paper ×2; first screens/legal/compliance_pieces.dart:520

And 137 that wait for their redesign.

## Settings and administration (34 of 45 lines)

34 that wait for their redesign.

## Between the centers (119 of 344 lines)

Built of the new parts, and not finished:

- `dialog:Stacks.read@Stacks`: paper ×1; first components/charts/ChartFrame.vue:124
- `dialog:Stacks.read@Stacks~2`: paper ×1; first components/charts/ChartFrame.vue:124
- `steps:Funnel`: paper ×1; first components/charts/ChartFrame.vue:124
- `steps:Waterfall`: paper ×2; first components/charts/Waterfall.vue:162
- `part:charts/Bars`: paper ×2; first components/charts/Bars.vue:139
- `part:charts/Bullet`: paper ×1; first components/charts/ChartFrame.vue:124
- `part:charts/ChartFrame`: paper ×1; first components/charts/ChartFrame.vue:124
- `part:charts/Columns`: paper ×1; first components/charts/ChartFrame.vue:124
- `part:charts/Course`: paper ×1; first components/charts/ChartFrame.vue:124
- `part:charts/Dots`: paper ×1; first components/charts/ChartFrame.vue:124
- `part:charts/Flow`: paper ×1, flow ×1; first components/charts/ChartFrame.vue:124
- `part:charts/Gauge`: paper ×1; first components/charts/ChartFrame.vue:124
- `part:charts/HeatGrid`: paper ×1; first components/charts/ChartFrame.vue:124
- `part:charts/Network`: flow ×2, paper ×1; first components/charts/Network.vue:109
- `part:charts/Points`: paper ×1; first components/charts/ChartFrame.vue:124
- `part:charts/Radar`: paper ×2; first components/charts/Bars.vue:139
- `part:charts/Range`: paper ×1; first components/charts/ChartFrame.vue:124
- `part:charts/SmallMultiples`: paper ×1; first components/charts/ChartFrame.vue:124
- `part:charts/Stacks`: paper ×1; first components/charts/ChartFrame.vue:124
- `part:charts/Timeline`: paper ×1; first components/charts/ChartFrame.vue:124
- `part:charts/Treemap`: paper ×1; first components/charts/ChartFrame.vue:124
- `part:layout/LeadArea`: paper ×1; first components/layout/LeadArea.vue:82
- `part:layout/NeedsYou`: paper ×1; first components/layout/NeedsYou.vue:63
- `part:layout/Related`: paper ×1; first components/layout/Related.vue:57
- `part:layout/SheetPart`: paper ×1; first components/layout/SheetPart.vue:37
- `phonepart:FigureStrip`: paper ×1; first widgets/figures.dart:412
- `phonepart:MetricGrid`: paper ×1; first widgets/metrics.dart:392
- `phonepart:RankingPanel`: paper ×1; first kit/said.dart:225
- `phonepart:AsyncView`: paper ×1; first kit/said.dart:225
- `phonepart:SectionedPage`: paper ×1; first kit/said.dart:225
- `phonepart:AsyncSection`: paper ×1; first kit/said.dart:225
- `phonepart:PanelSkeleton`: paper ×1; first kit/said.dart:225
- `phonepart:Skeleton`: paper ×1; first kit/said.dart:225

And 86 that wait for their redesign.
