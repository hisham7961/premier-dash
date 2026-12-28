# What is left of the other two directions

Written by `node docs/design/coverage.mjs`. The design is the Control Room alone (`SYSTEM.md`, 28 December): a surface that still has one of these three is not finished, whatever else is written about it, and no exception closes it. `node docs/design/coverage.mjs --borrowed=CENTER` says for each surface every place.

| What | Places in the source | Lines of the register that have it | Of these, built of the new parts already |
|---|--:|--:|--:|
| Ruled paper (`paper`) | 356 | 1260 | 94 |
| A flow in bands (`flow`) | 5 | 43 | 4 |
| A heading that states the finding (`finding`) | 14 | 48 | 3 |
| Any of the three | 375 | 1279 of 3100 | 95 |

## Where mending reaches furthest

A place in a shared part goes from every surface at once.

- paper, `screens/legal/compliance_pieces.dart:858`: a line over each row (432 lines)
- paper, `screens/legal/compliance_pieces.dart:520`: a line over each row (278 lines)
- paper, `screens/legal/searched_list.dart:678`: a line over each row (192 lines)
- paper, `screens/legal/paper_pieces.dart:550`: a line over each row (178 lines)
- paper, `components/legal/RequestSummary.vue:54`: .about__row has a line of its own (146 lines)
- paper, `components/legal/letters/LetterRequest.vue:68`: .pair has a line of its own (138 lines)
- paper, `components/charts/ChartFrame.vue:125`: .drawn__table :is(th, td) has a line of its own (134 lines)
- paper, `components/strategy/EvidenceList.vue:106`: .evidence li has a line of its own (98 lines)
- paper, `components/strategy/CompareTable.vue:64`: tbody tr + tr > * has a line of its own (92 lines)
- paper, `components/strategy/CompareTable.vue:80`: tbody tr > td + td has a line of its own (92 lines)
- paper, `components/FigureStrip.vue:81`: .strip__figure has a line of its own (68 lines)
- paper, `screens/legal/paper_pieces.dart:629`: a line between one row and the next (61 lines)
- paper, `components/layout/SheetPart.vue:37`: .part + .part has a line of its own (53 lines)
- flow, `components/charts/Network.vue:109`: a shape with edges that curve (41 lines)
- flow, `components/charts/Network.vue:119`: a shape with edges that curve (41 lines)
- paper, `widgets/figures.dart:412`: a line between one row and the next (39 lines)
- paper, `components/workforce/shared/ChooseWho.vue:71`: .choose__one + .choose__one has a line of its own (38 lines)
- paper, `components/workforce/studio/SkillsEditor.vue:76`: .skills__held li has a line of its own (28 lines)
- paper, `components/workforce/memory/KnowledgeRow.vue:56`: .kept + .kept has a line of its own (26 lines)
- paper, `components/workforce/shared/CheckRows.vue:55`: .checks li has a line of its own (26 lines)
- paper, `components/workforce/shared/MoveChanges.vue:58`: .move__changes > div + div has a line of its own (26 lines)
- finding, `components/workforce/arrange/ProblemList.vue:25`: "{n} things cannot be built like this" (25 lines)
- paper, `components/workforce/plan/MissingPart.vue:55`: .gaps li has a line of its own (24 lines)
- paper, `components/workforce/studio/ProposalsPart.vue:87`: .proposal has a line of its own (24 lines)
- paper, `components/workforce/studio/StepsBoard.vue:129`: .all__one has a line of its own (24 lines)
- paper, `components/legal/OpeningRows.vue:50`: .opening > li + li has a line of its own (23 lines)
- paper, `components/workforce/quality/WayOfResult.vue:55`: .way__reviews > * + * has a line of its own (23 lines)
- paper, `components/workforce/studio/ApproversPart.vue:60`: .fields > li has a line of its own (23 lines)
- paper, `screens/legal/audit_pieces.dart:323`: a line over each row (23 lines)
- paper, `components/workforce/shared/WorkBehind.vue:50`: .behind li has a line of its own (22 lines)
- paper, `components/workforce/arrange/RoomSetsPart.vue:62`: li + li has a line of its own (21 lines)
- paper, `components/workforce/memory/KnownRow.vue:50`: .known + .known has a line of its own (21 lines)
- paper, `components/workforce/memory/LayerStrip.vue:63`: .layer + .layer has a line of its own (21 lines)
- paper, `components/workforce/ops/ComingPart.vue:48`: .days__one has a line of its own (21 lines)
- paper, `components/workforce/ops/NextTimes.vue:37`: .next li has a line of its own (21 lines)
- paper, `components/workforce/studio/StageRows.vue:46`: .stage li has a line of its own (21 lines)
- paper, `components/workforce/gov/PutToRest.vue:52`: .scopes > li has a line of its own (20 lines)
- paper, `components/workforce/gov/SwitchList.vue:36`: .switches > li has a line of its own (20 lines)
- paper, `components/workforce/ops/FitsPart.vue:42`: .fits__one has a line of its own (20 lines)
- paper, `components/workforce/ops/HeardPart.vue:56`: .heard > li has a line of its own (20 lines)

## A flow, or a heading that states the finding

- flow, `components/charts/flow.js:136`: a shape with edges that curve (1 lines)
- flow, `components/charts/Network.vue:109`: a shape with edges that curve (41 lines)
- flow, `components/charts/Network.vue:119`: a shape with edges that curve (41 lines)
- finding, `components/enterprise/builder/PreviewResult.vue:38`: "{n} rows refused" (4 lines)
- finding, `components/enterprise/builder/ProposedLines.vue:48`: "Filled in by themselves: {n}. Look at them." (1 lines)
- finding, `components/legal/law/TriedOut.vue:50`: "{n} cases came out wrong" (1 lines)
- finding, `components/workforce/arrange/ProblemList.vue:25`: "{n} things cannot be built like this" (25 lines)
- finding, `components/workforce/ops/HealthOf.vue:57`: "{n} things need a look." (19 lines)
- flow, `kit/draw/flow.dart:209`: a shape with edges that curve (1 lines)
- flow, `kit/draw/flow.dart:211`: a shape with edges that curve (1 lines)
- finding, `pages/admin/ErrorsPage.vue:343`: "The last {count} occurrences" (1 lines)
- finding, `pages/admin/ReconciliationPage.vue:513`: "{n} periods" (1 lines)
- finding, `pages/strategy/markets/MarketsPage.vue:125`: "{n} markets" (15 lines)
- finding, `screens/enterprise/treasury/accounts_screen.dart:215`: "{n} that ended" (1 lines)
- finding, `screens/legal/approvals_screen.dart:181`: "{n} waiting" (1 lines)
- finding, `screens/legal/company_books.dart:313`: "{n} entries" (1 lines)
- finding, `screens/legal/company_months.dart:275`: "{n} entries" (2 lines)
- finding, `screens/legal/cost_of_change.dart:112`: "No amount is worked out for these" (3 lines)
- finding, `screens/legal/risks_screen.dart:603`: "Only one of these can be charged" (1 lines)

## Entrance (2 of 51 lines)

2 that wait for their redesign.

## Dashboard and analysis (20 of 128 lines)

Built of the new parts, and not finished:

- `web:dashboard`: paper ×4; first components/layout/SheetPart.vue:37
- `web:abc`: paper ×2; first components/layout/SheetPart.vue:37
- `web:subscriptions`: paper ×1; first components/charts/ChartFrame.vue:125
- `phone:RowSheet`: paper ×1; first kit/rows.dart:159
- `phone:DashboardScreen`: paper ×2; first screens/dashboard_screen.dart:415
- `phone:FinancePage`: paper ×2; first screens/finance_page.dart:283
- `phone:RecordDetailScreen`: paper ×4; first screens/legal/product_markets_card.dart:80
- `phonesheet:legal.letter.write.leave@steps`: paper ×1; first kit/rows.dart:159
- `phonepart:FlowDown`: flow ×2; first kit/draw/flow.dart:209
- `phonepart:StepForm`: paper ×1; first kit/rows.dart:159

And 10 that wait for their redesign.

## Forecasts and planning (5 of 11 lines)

Built of the new parts, and not finished:

- `web:budgets`: paper ×2; first components/layout/SheetPart.vue:37
- `web:what-if`: paper ×12, flow ×2; first components/layout/SheetPart.vue:37
- `web:reorder`: paper ×2; first components/MetricNotes.vue:58

And 2 that wait for their redesign.

## Finance (22 of 75 lines)

Built of the new parts, and not finished:

- `web:finance`: paper ×4; first components/layout/SheetPart.vue:37
- `web:invoices`: paper ×2; first components/records/InvoiceRecord.vue:369
- `part:records/InvoiceRecord`: paper ×2; first components/records/InvoiceRecord.vue:369

And 19 that wait for their redesign.

## Treasury (6 of 6 lines)

Built of the new parts, and not finished:

- `web:cash-flow`: paper ×4; first components/layout/SheetPart.vue:37
- `web:payments`: paper ×1; first components/layout/SheetPart.vue:37
- `part:records/PaymentRecord`: paper ×1; first components/layout/SheetPart.vue:37
- `phone:PaymentsScreen`: paper ×1; first screens/legal/searched_list.dart:678

And 2 that wait for their redesign.

## Sales (4 of 6 lines)

Built of the new parts, and not finished:

- `web:orders`: paper ×2; first components/records/OrderRecord.vue:259
- `part:records/OrderRecord`: paper ×2; first components/records/OrderRecord.vue:259

And 2 that wait for their redesign.

## Customers (3 of 4 lines)

Built of the new parts, and not finished:

- `web:customer`: paper ×2; first pages/CustomerDetailPage.vue:397
- `web:customers`: paper ×2; first components/CustomerSegments.vue:339
- `phone:CustomersScreen`: paper ×1; first screens/legal/searched_list.dart:678

## Stock and products (4 of 7 lines)

Built of the new parts, and not finished:

- `web:product`: paper ×4; first pages/ProductDetailPage.vue:733
- `web:stock`: paper ×1; first components/MetricNotes.vue:58
- `phone:StockScreen`: paper ×1; first screens/legal/searched_list.dart:678

And 1 that wait for their redesign.

## Supply (10 of 13 lines)

Built of the new parts, and not finished:

- `web:supplier`: paper ×1; first components/layout/SheetPart.vue:37
- `web:purchase-orders`: paper ×2; first components/records/PurchaseOrderRecord.vue:202
- `web:deliveries`: paper ×1; first components/layout/SheetPart.vue:37
- `part:records/DeliveryRecord`: paper ×1; first components/layout/SheetPart.vue:37
- `part:records/PurchaseOrderRecord`: paper ×2; first components/records/PurchaseOrderRecord.vue:202
- `phone:DeliveriesScreen`: paper ×1; first screens/legal/searched_list.dart:678
- `phone:PurchaseOrdersScreen`: paper ×1; first screens/legal/searched_list.dart:678
- `phone:SuppliersScreen`: paper ×1; first screens/legal/searched_list.dart:678

And 2 that wait for their redesign.

## AI assistant and notices (8 of 23 lines)

8 that wait for their redesign.

## Legal: audit and closing (39 of 78 lines)

39 that wait for their redesign.

## Legal and compliance (355 of 761 lines)

Built of the new parts, and not finished:

- `phone:ComplianceRecordPage`: paper ×2; first screens/legal/compliance_pieces.dart:520
- `phone:RecordPage`: paper ×3; first screens/legal/paper_pieces.dart:550
- `phone:RisksScreen`: paper ×9, finding ×1; first screens/legal/risks_screen.dart:455
- `phonesheet:filters.title@searched_list`: paper ×2; first widgets/figures.dart:412
- `phonepart:RowsCard`: paper ×2; first screens/legal/compliance_pieces.dart:520
- `phonepart:FewRows`: paper ×1; first screens/legal/compliance_pieces.dart:858
- `phonepart:ConfirmedFindings`: paper ×2; first screens/legal/duty_pieces.dart:89
- `phonepart:MissingPieces`: paper ×2; first screens/legal/paper_pieces.dart:550
- `phonepart:UncoveredSubjects`: paper ×1; first screens/legal/paper_pieces.dart:629
- `phonepart:Panel`: paper ×2; first screens/legal/paper_pieces.dart:550
- `phonepart:FoldedParts`: paper ×1; first screens/legal/paper_pieces.dart:629
- `phonepart:SearchedList`: paper ×2; first widgets/figures.dart:412
- `phonepart:legal/PagedList`: paper ×1; first screens/legal/searched_list.dart:678
- `phonepart:PagedRows`: paper ×1; first screens/legal/searched_list.dart:678

And 341 that wait for their redesign.

## Strategy (180 of 286 lines)

Built of the new parts, and not finished:

- `phonesheet:filters.title@listing`: paper ×1; first screens/legal/searched_list.dart:678
- `phonepart:CenterList`: paper ×1; first screens/legal/searched_list.dart:678

And 178 that wait for their redesign.

## AI workforce and virtual office (131 of 250 lines)

131 that wait for their redesign.

## Enterprise center (V7) (109 of 214 lines)

Built of the new parts, and not finished:

- `web:enterprise.provider`: paper ×1; first components/layout/SheetPart.vue:37
- `web:enterprise.account`: finding ×1, paper ×1; first components/enterprise/builder/PreviewResult.vue:38
- `web:enterprise.source`: paper ×1; first components/layout/SheetPart.vue:37
- `web:enterprise.experiment`: paper ×1; first components/layout/SheetPart.vue:37
- `web:enterprise.catalogue`: paper ×1; first components/layout/SheetPart.vue:37
- `web:enterprise.keeping`: paper ×1; first components/layout/SheetPart.vue:37
- `web:enterprise.holders`: paper ×1; first components/layout/SheetPart.vue:37
- `web:enterprise.follows`: paper ×1; first components/layout/SheetPart.vue:37
- `web:enterprise.supply_rules`: paper ×1; first components/layout/SheetPart.vue:37
- `web:enterprise.tolerances`: paper ×1; first components/layout/SheetPart.vue:37
- `web:enterprise.settings`: paper ×1; first components/layout/SheetPart.vue:37
- `web:enterprise.events`: paper ×1; first components/layout/SheetPart.vue:37
- `web:enterprise.matches`: paper ×1; first components/layout/SheetPart.vue:37
- `web:enterprise.money`: paper ×2; first pages/enterprise/ties/MoneyPage.vue:120
- `web:enterprise.questions`: paper ×1; first components/layout/SheetPart.vue:37
- `web:enterprise.authority`: paper ×3; first components/layout/SheetPart.vue:37
- `part:enterprise/AreasOfTheCenter`: paper ×1; first components/layout/SheetPart.vue:37
- `part:enterprise/CompaniesOfTheCenter`: paper ×1; first components/layout/SheetPart.vue:37
- `phone:AccountsScreen`: finding ×1, paper ×1; first screens/enterprise/treasury/accounts_screen.dart:215
- `phonepart:ViewBlockCard`: paper ×2; first screens/legal/compliance_pieces.dart:520

And 89 that wait for their redesign.

## Settings and administration (16 of 45 lines)

16 that wait for their redesign.

## Between the centers (365 of 1142 lines)

Built of the new parts, and not finished:

- `dialog:Stacks.read@Stacks`: paper ×1; first components/charts/ChartFrame.vue:125
- `dialog:Stacks.read@Stacks~2`: paper ×1; first components/charts/ChartFrame.vue:125
- `steps:Funnel`: paper ×1; first components/charts/ChartFrame.vue:125
- `steps:Waterfall`: paper ×1; first components/charts/ChartFrame.vue:125
- `part:charts/Bars`: paper ×1; first components/charts/ChartFrame.vue:125
- `part:charts/Bullet`: paper ×1; first components/charts/ChartFrame.vue:125
- `part:charts/ChartFrame`: paper ×1; first components/charts/ChartFrame.vue:125
- `part:charts/Columns`: paper ×1; first components/charts/ChartFrame.vue:125
- `part:charts/Course`: paper ×1; first components/charts/ChartFrame.vue:125
- `part:charts/Dots`: paper ×1; first components/charts/ChartFrame.vue:125
- `part:charts/Flow`: paper ×1, flow ×1; first components/charts/ChartFrame.vue:125
- `part:charts/Gauge`: paper ×1; first components/charts/ChartFrame.vue:125
- `part:charts/HeatGrid`: paper ×1; first components/charts/ChartFrame.vue:125
- `part:charts/Network`: flow ×2, paper ×1; first components/charts/Network.vue:109
- `part:charts/Points`: paper ×1; first components/charts/ChartFrame.vue:125
- `part:charts/Radar`: paper ×1; first components/charts/ChartFrame.vue:125
- `part:charts/Range`: paper ×1; first components/charts/ChartFrame.vue:125
- `part:charts/SmallMultiples`: paper ×1; first components/charts/ChartFrame.vue:125
- `part:charts/Stacks`: paper ×1; first components/charts/ChartFrame.vue:125
- `part:charts/Timeline`: paper ×1; first components/charts/ChartFrame.vue:125
- `part:charts/Treemap`: paper ×1; first components/charts/ChartFrame.vue:125
- `part:layout/SheetPart`: paper ×1; first components/layout/SheetPart.vue:37
- `phonepart:FigureStrip`: paper ×1; first widgets/figures.dart:412

And 342 that wait for their redesign.
